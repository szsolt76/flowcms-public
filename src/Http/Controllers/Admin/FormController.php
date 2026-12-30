<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Forms\FormRepository;
use Flow\Mail\MailException;
use Flow\Mail\Mailer;
use Flow\Core\Settings;
use Flow\Security\Secrets;
use Flow\Security\Session;

/** Admin → Tartalom → Űrlapok: űrlapszerkesztő, beérkezett kitöltések, CSV; Beállítások → E-mail küldés. */
final class FormController
{
    private FormRepository $forms;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->forms = new FormRepository($app->db());
    }

    public function index(Request $r): Response
    {
        return $this->page('admin-forms', ['forms' => $this->forms->all(), 'mailCfg' => Mailer::config(new Settings($this->app->db()))]);
    }

    public function create(Request $r): Response
    {
        try {
            $id = $this->forms->create((string)$r->input('name', ''));
            return Response::redirect($this->admin . '/forms/edit/' . $id);
        } catch (\RuntimeException $e) {
            return $this->back('error', $e->getMessage(), '/forms');
        }
    }

    public function edit(Request $r, array $a): Response
    {
        $form = $this->forms->find((int)$a['id']);
        if (!$form) return Response::html('Nem található', 404);
        return $this->page('admin-form-edit', ['form' => $form, 'types' => FormRepository::TYPES]);
    }

    public function save(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        if (!$this->forms->find($id)) return Response::html('Nem található', 404);
        $fields = json_decode((string)$r->input('fields', '[]'), true);
        $settings = [
            'submit' => (string)$r->input('submit', ''), 'success' => (string)$r->input('success', ''), 'notify' => (string)$r->input('notify', ''),
            'subject' => (string)$r->input('subject', ''), 'store' => $r->input('store') === '1', 'redirect' => (string)$r->input('redirect', ''),
            'replyTo' => (string)$r->input('replyTo', ''),
        ];
        $this->forms->save($id, (string)$r->input('name', ''), is_array($fields) ? $fields : [], $settings);
        (new \Flow\Content\StaticCache($this->app->root . '/public/static'))->flush();
        return $this->back('success', 'Űrlap mentve. Bármelyik oldalra kiteheted az „Űrlap” elemmel.', '/forms/edit/' . $id);
    }

    public function duplicate(Request $r): Response
    {
        try {
            $id = $this->forms->duplicate((int)$r->input('id', '0'));
            return $this->back('success', 'Másolat elkészült.', '/forms/edit/' . $id);
        } catch (\InvalidArgumentException $e) {
            return $this->back('error', $e->getMessage(), '/forms');
        }
    }

    public function delete(Request $r): Response
    {
        $this->forms->delete((int)$r->input('id', '0'));
        (new \Flow\Content\StaticCache($this->app->root . '/public/static'))->flush();
        return $this->back('success', 'Az űrlap és a kitöltései törölve.', '/forms');
    }

    public function entries(Request $r, array $a): Response
    {
        $form = $this->forms->find((int)$a['id']);
        if (!$form) return Response::html('Nem található', 404);
        $page = max(1, (int)$r->query('p', '1'));
        $per = 50;
        $total = $this->forms->countEntries($form['id']);
        $list = $this->forms->entries($form['id'], $per, ($page - 1) * $per);
        $this->forms->markRead($form['id']);
        return $this->page('admin-form-entries', ['form' => $form, 'entries' => $list, 'total' => $total, 'pageNo' => $page, 'pages' => max(1, (int)ceil($total / $per))]);
    }

    public function deleteEntry(Request $r): Response
    {
        $fid = (int)$r->input('form', '0');
        if ($r->input('all') === '1') $this->forms->deleteAllEntries($fid);
        else $this->forms->deleteEntry($fid, (int)$r->input('id', '0'));
        return $this->back('success', $r->input('all') === '1' ? 'Minden kitöltés törölve.' : 'Kitöltés törölve.', '/forms/entries/' . $fid);
    }

    public function export(Request $r, array $a): Response
    {
        $form = $this->forms->find((int)$a['id']);
        if (!$form) return Response::html('Nem található', 404);
        $name = FormRepository::slug($form['name']) ?: 'urlap';
        return (new Response($this->forms->csv($form), 200, ['Content-Type' => 'text/csv; charset=UTF-8']))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '-' . date('Ymd') . '.csv"');
    }

    // ------------------------------------------------------------------ e-mail beállítások

    public function mailPage(Request $r): Response
    {
        return $this->page('admin-mail', ['cfg' => Mailer::config(new Settings($this->app->db()))]);
    }

    public function mailSave(Request $r): Response
    {
        try {
            Mailer::save(new Settings($this->app->db()), new Secrets($this->app->root), [
                'transport' => $r->input('transport', 'mail'), 'from' => $r->input('from', ''), 'fromName' => $r->input('fromName', ''),
                'host' => $r->input('host', ''), 'port' => $r->input('port', '587'), 'secure' => $r->input('secure', 'tls'),
                'user' => $r->input('user', ''), 'pass' => $r->input('pass', ''), 'clear_pass' => $r->input('clear_pass') === '1',
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->back('error', $e->getMessage(), '/mail');
        }
        if ($r->input('test') === '1') {
            $to = (string)$r->input('test_to', '');
            try {
                $this->app->mailer()->send([$to], 'FlowCMS próbalevél', "Ez egy próbalevél a FlowCMS-ből.\nHa megkaptad, a levélküldés működik.");
                return $this->back('success', 'Beállítások mentve, a próbalevél elment: ' . $to . '. (Nézd meg a levélszemét mappát is.)', '/mail');
            } catch (MailException $e) {
                return $this->back('error', 'Beállítások mentve, de a próbalevél nem ment el: ' . $e->getMessage(), '/mail');
            }
        }
        return $this->back('success', 'Az e-mail beállítások mentve.', '/mail');
    }

    /** @param array<string,mixed> $data */
    private function page(string $tpl, array $data): Response
    {
        $data += [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => Session::get('flash'),
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render($tpl, $data));
    }

    private function back(string $kind, string $msg, string $to): Response
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . $to);
    }
}
