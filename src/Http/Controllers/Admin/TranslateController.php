<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\BlockSchema;
use Flow\Content\ContentRepository;
use Flow\Content\PartRepository;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\I18n\Languages;
use Flow\I18n\MachineTranslator;
use Flow\I18n\Mt\TranslateError;
use Flow\Security\RateLimiter;
use Flow\Security\Secrets;
use Flow\Security\Session;

/**
 * Gépi fordítás: a szerkesztő kéri le egy másik nyelvi változat lefordított szövegeit (JSON).
 * Nem ment semmit: a szerkesztőben látszik, átnézhető, és csak mentéskor kerül az adatbázisba.
 */
final class TranslateController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    /** Admin → Nyelvek: a fordító beállításai. */
    public function saveSettings(Request $r): Response
    {
        try {
            MachineTranslator::save(new Settings($this->app->db()), new Secrets($this->app->root),
                (string)$r->input('provider', 'mymemory'), (string)$r->input('email', ''), (string)$r->input('deepl_key', ''), $r->input('clear_key') === '1');
            Session::set('flash', ['kind' => 'success', 'msg' => 'A fordító beállításai mentve.']);
        } catch (\InvalidArgumentException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
        }
        return Response::redirect($this->admin . '/languages#forditas');
    }

    /** Oldal / bejegyzés: a forrásváltozat (ugyanabból a fordítási csoportból) lefordítva a cél nyelvére. */
    public function content(Request $r): Response
    {
        $repo = new ContentRepository($this->app->db());
        $item = $repo->find((int)$r->input('id', '0'));
        $src = $repo->find((int)$r->input('source', '0'));
        if (!$item || !$src) return $this->fail('A tartalom nem található.', 404);
        $me = $this->app->user();
        $can = $item['type'] === 'page' ? $me?->can('pages.edit') : ($me?->can('posts.edit') || ($me?->can('posts.own') && (int)$item['author_id'] === $me->id));
        if (!$can) return $this->fail('Ehhez nincs jogosultságod.', 403);
        $group = static fn(array $c) => (int)($c['tgroup'] ?? 0) ?: (int)$c['id'];
        if ($group($item) !== $group($src) || (int)$item['id'] === (int)$src['id']) return $this->fail('A forrás nem ennek a tartalomnak egy nyelvi változata.');
        $blocks = BlockSchema::sanitize(json_decode((string)$src['blocks'], true) ?: []);
        return $this->run((string)$src['title'], $blocks, (string)$src['lang'], (string)$item['lang']);
    }

    /** Fejléc / lábléc nyelvi változata: az alapnyelvi változat lefordítva. */
    public function part(Request $r): Response
    {
        $parts = new PartRepository($this->app->db());
        $part = $parts->find((int)$r->input('id', '0'));
        if (!$part || $part['lang'] === '') return $this->fail('Csak nyelvi változat fordítható.');
        $base = $parts->get($part['kind'], '');
        if (!$base) return $this->fail('Nincs alapnyelvi változat.');
        return $this->run((string)$part['name'], $base['blocks'], '', $part['lang'], false);
    }

    /** @param list<array<string,mixed>> $blocks */
    private function run(string $title, array $blocks, string $from, string $to, bool $withTitle = true): Response
    {
        if (!Languages::enabled()) return $this->fail('A többnyelvűség nincs bekapcsolva.');
        $limiter = new RateLimiter($this->app->db());
        $key = 'mt:' . ($this->app->user()?->id ?? 0);
        if ($limiter->tooManyAttempts($key, 40, 3600)) return $this->fail('Túl sok fordítás egy órán belül; próbáld újra később.', 429);
        $limiter->hit($key);
        try {
            $mt = MachineTranslator::fromSettings(new Settings($this->app->db()), new Secrets($this->app->root));
            $res = $mt->translate($title, $blocks, $from, $to);
        } catch (TranslateError $e) {
            return $this->fail($e->getMessage(), 502);
        }
        return Response::json(['ok' => true, 'title' => $withTitle ? $res['title'] : null, 'blocks' => $res['blocks'],
            'chars' => $res['chars'], 'provider' => $mt->providerName()]);
    }

    private function fail(string $msg, int $status = 400): Response
    {
        return Response::json(['ok' => false, 'error' => $msg], $status);
    }
}
