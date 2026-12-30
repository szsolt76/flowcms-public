<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Events\EventFeeds;
use Flow\Events\EventRepository;
use Flow\Security\Session;

/** Admin → Tartalom → Események: saját események és külső (iCal) naptárak. */
final class EventController
{
    private EventRepository $events;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->events = new EventRepository($app->db());
    }

    private function feedSvc(): EventFeeds
    {
        return new EventFeeds($this->app->db(), new Settings($this->app->db()));
    }

    public function index(Request $r): Response
    {
        $filter = $r->query('show', '') === 'past' ? 'past' : 'upcoming';
        $feeds = $this->feedSvc()->get();
        $imported = [];
        foreach ($feeds['feeds'] as $f) $imported[$f['id']] = (int)$this->app->db()->value('SELECT COUNT(*) FROM events WHERE feed = ?', [$f['id']]);
        return $this->page('admin-events', [
            'events' => $this->events->adminList($filter), 'filter' => $filter, 'feeds' => $feeds, 'imported' => $imported,
            'feedEvents' => ($fid = (string)$r->query('feed', '')) !== '' ? $this->events->adminList('upcoming', $fid) : null, 'feedId' => $fid,
        ]);
    }

    public function edit(Request $r, array $a): Response
    {
        $ev = isset($a['id']) ? $this->events->find((int)$a['id']) : null;
        if (isset($a['id']) && (!$ev || $ev['feed'] !== '')) return Response::redirect($this->admin . '/events');
        $old = Session::get('event_form');
        Session::forget('event_form');
        return $this->page('admin-event-edit', [
            'ev' => $ev, 'old' => is_array($old) ? $old : null, 'categories' => $this->events->categories(),
            'mediaConfig' => (new MediaController($this->app, $this->admin))->config(),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        if ($id && (!($cur = $this->events->find($id)) || $cur['feed'] !== '')) return Response::redirect($this->admin . '/events');
        $in = [];
        foreach (['title', 'description', 'location', 'url', 'image', 'color', 'category', 'startDate', 'startTime', 'endDate', 'endTime', 'allDay', 'repeat', 'interval', 'until', 'status', 'lang'] as $k) {
            $in[$k] = (string)$r->input($k, '');
        }
        // sima szöveg (címkék nélkül): a sortörések megmaradnak
        if ($in['description'] !== '' && !preg_match('/<[a-z]/i', $in['description'])) $in['description'] = nl2br(htmlspecialchars($in['description'], ENT_QUOTES, 'UTF-8'), false);
        try {
            $id = $this->events->save($id ?: null, EventRepository::sanitize($in));
        } catch (\InvalidArgumentException $e) {
            Session::set('event_form', $in);
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
            return Response::redirect($this->admin . ($id ? '/events/edit/' . $id : '/events/new'));
        }
        $this->done('Esemény mentve.');
        return Response::redirect($this->admin . '/events/edit/' . $id);
    }

    public function delete(Request $r): Response
    {
        $ev = $this->events->find((int)$r->input('id', '0'));
        if ($ev && $ev['feed'] === '') {
            $this->events->delete((int)$ev['id']);
            $this->done('„' . $ev['title'] . '” törölve.');
        }
        return Response::redirect($this->admin . '/events');
    }

    public function duplicate(Request $r): Response
    {
        $id = $this->events->duplicate((int)$r->input('id', '0'));
        if ($id === null) return Response::redirect($this->admin . '/events');
        Session::set('flash', ['kind' => 'success', 'msg' => 'Másolat készült (piszkozatként). Állítsd be az időpontját, és tedd közzé.']);
        return Response::redirect($this->admin . '/events/edit/' . $id);
    }

    public function feeds(Request $r): Response
    {
        $rows = [];
        foreach ((array)($_POST['feeds'] ?? []) as $f) if (is_array($f) && trim((string)($f['url'] ?? '')) !== '') $rows[] = $f;
        $this->feedSvc()->saveFeeds($rows);
        $res = $rows ? $this->feedSvc()->sync() : [];
        $bad = array_filter($res, static fn($m) => str_starts_with($m, 'Hiba'));
        $this->done($bad ? 'Naptárak mentve, de nem minden sikerült: ' . implode(' ', $bad) : 'Naptárak mentve' . ($res ? ' és szinkronizálva.' : '.'), $bad ? 'error' : 'success');
        return Response::redirect($this->admin . '/events#naptarak');
    }

    public function sync(Request $r): Response
    {
        $res = $this->feedSvc()->sync();
        $this->done($res ? 'Szinkronizálás kész: ' . implode(' · ', $res) : 'Nincs beállított külső naptár.');
        return Response::redirect($this->admin . '/events#naptarak');
    }

    private function done(string $msg, string $kind = 'success'): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data): Response
    {
        $data += [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => Session::get('flash'),
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'freqs' => EventRepository::FREQS,
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render($template, $data));
    }
}
