<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Forms\FormBlock;
use Flow\Forms\FormRepository;
use Flow\Mail\MailException;
use Flow\Security\RateLimiter;

/**
 * Nyilvános űrlap-beküldés (/_form/{id}). Az oldalak gyorsítótárazottak (nincs munkamenet), ezért CSRF-token helyett:
 * csak JSON (más oldalról a böngésző CORS-előkérése megakadályozza), saját Origin, csapda mező, minimális kitöltési idő
 * és IP-alapú korlát (az IP csak kivonatként, átmenetileg tárolódik).
 */
final class FormSubmitController
{
    public function __construct(private readonly App $app) {}

    public function submit(Request $r, array $a): Response
    {
        $host = (string)($r->header('Host') ?? '');
        $origin = (string)($r->header('Origin') ?? '');
        if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== strtolower(explode(':', $host)[0])) return $this->fail('Érvénytelen kérés.', 403);
        if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) return $this->fail('Érvénytelen kérés.', 415);
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        if (!is_array($in)) return $this->fail('Érvénytelen kérés.', 400);

        $repo = new FormRepository($this->app->db());
        $form = $repo->find((int)$a['id']);
        if (!$form) return $this->fail('Ez az űrlap már nem létezik.', 404);
        // robotok: a csapda mezőt csak ők töltik ki; az emberi kitöltés néhány másodperc
        if (trim((string)($in['hp'] ?? '')) !== '') return Response::json(['ok' => true, 'message' => $form['settings']['success']]);
        if ((int)($in['t'] ?? 0) < 2500) return $this->fail('Túl gyors beküldés. Várj egy pillanatot, és próbáld újra.', 429);
        $limiter = new RateLimiter($this->app->db());
        $key = 'form:' . $r->ip();
        if ($limiter->tooManyAttempts($key, 8, 600)) return $this->fail('Túl sok beküldés rövid idő alatt. Próbáld újra pár perc múlva.', 429);
        $limiter->hit($key);

        [$data, $errors] = FormBlock::validate($form['fields'], is_array($in['data'] ?? null) ? $in['data'] : []);
        if ($errors) return Response::json(['ok' => false, 'error' => 'Kérjük, javítsd a jelölt mezőket.', 'errors' => $errors], 422);

        $page = (string)($in['page'] ?? '');
        $page = preg_match('#^/[^\s<>"]{0,250}$#', $page) ? $page : '';
        $s = $form['settings'];
        if ($s['store']) $repo->addEntry($form['id'], $data, $page);
        if ($s['notify'] !== '') {
            $lines = [];
            foreach ($form['fields'] as $f) if ($f['type'] !== 'heading') $lines[] = $f['label'] . ":\n" . (($data[$f['id']] ?? '') !== '' ? $data[$f['id']] : '–') . "\n";
            $body = 'Új kitöltés érkezett: ' . $form['name'] . "\n" . ($page !== '' ? 'Oldal: ' . $page . "\n" : '') . 'Időpont: ' . date('Y-m-d H:i') . "\n\n" . implode("\n", $lines);
            $reply = $s['replyTo'] !== '' ? ($data[$s['replyTo']] ?? null) : null;
            if ($reply === null) foreach ($form['fields'] as $f) if ($f['type'] === 'email' && ($data[$f['id']] ?? '') !== '') { $reply = $data[$f['id']]; break; }
            try {
                $this->app->mailer()->send(preg_split('/\s*,\s*/', $s['notify']) ?: [], $s['subject'] !== '' ? $s['subject'] : 'Új üzenet: ' . $form['name'], $body, $reply);
            } catch (MailException $e) {
                error_log('[FlowCMS] űrlap-értesítés: ' . $e->getMessage());
                if (!$s['store']) return $this->fail('Az üzenetet most nem sikerült elküldeni. Kérjük, próbáld újra később.', 500);
            }
        }
        return Response::json(['ok' => true, 'message' => $s['success'], 'redirect' => $s['redirect']]);
    }

    private function fail(string $msg, int $status): Response
    {
        return Response::json(['ok' => false, 'error' => $msg], $status);
    }
}
