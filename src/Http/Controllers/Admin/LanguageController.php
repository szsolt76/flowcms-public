<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\I18n\Languages;
use Flow\Security\Session;

/** Admin → Beállítások → Nyelvek: többnyelvűség be/ki, nyelvek listája, alapnyelv. */
final class LanguageController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function page(Request $r): Response
    {
        $flash = Session::get('flash');
        Session::forget('flash');
        $counts = [];
        foreach ($this->app->db()->all('SELECT lang, COUNT(*) AS n FROM content GROUP BY lang') as $row) $counts[Languages::code((string)$row['lang'])] = (int)$row['n'];
        return Response::html($this->app->view()->render('admin-languages', [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => $flash,
            'user' => ['name' => $this->app->user()?->name], 'nonce' => \Flow\Security\Headers::nonce(),
            'cfg' => Languages::config(), 'counts' => $counts, 'presets' => Languages::PRESETS, 'flagNames' => \Flow\I18n\Flags::NAMES, 'mt' => \Flow\I18n\MachineTranslator::config(new Settings($this->app->db())),
        ]));
    }

    public function save(Request $r): Response
    {
        $db = $this->app->db();
        $settings = new Settings($db);
        $old = Languages::config();
        $codes = $r->inputList('code');
        $names = $r->inputList('name');
        $flagIn = $r->inputList('flag');
        $list = [];
        $flags = [];
        foreach ($codes as $i => $code) {
            $code = strtolower(trim($code));
            if ($code === '') continue;
            if (!preg_match(Languages::CODE, $code)) return $this->back('error', "Érvénytelen nyelvkód: „{$code}”. Két betű (pl. en), vagy régióval (pl. pt-br).");
            $list[$code] = (string)($names[$i] ?? '');
            if (($flagIn[$i] ?? '') !== '') $flags[$code] = (string)$flagIn[$i];
        }
        $default = strtolower((string)$r->input('default', $old['default']));
        if (!isset($list[$default])) return $this->back('error', 'Az alapnyelvnek a listában kell lennie.');
        $new = Languages::sanitize(['enabled' => $r->input('enabled') === '1', 'default' => $default, 'list' => $list, 'flags' => $flags]);

        // eltávolított nyelv: csak ha nincs rajta tartalom
        foreach (array_diff(array_keys($old['list']), array_keys($new['list'])) as $gone) {
            $stored = $gone === $old['default'] ? '' : $gone;
            $n = (int)$db->value('SELECT COUNT(*) FROM content WHERE lang = ?', [$stored]);
            if ($n > 0) return $this->back('error', "A(z) {$gone} nyelven {$n} tartalom van. Előbb töröld vagy állítsd át őket, utána vehető ki a nyelv.");
        }
        if ($new['default'] !== $old['default']) {
            // az alapnyelvet az üres kód jelöli: csere a régi és az új alapnyelv között
            $db->transaction(function ($db) use ($old, $new): void {
                $db->run("UPDATE content SET lang = '#tmp' WHERE lang = ''");
                $db->run("UPDATE content SET lang = '' WHERE lang = ?", [$new['default']]);
                $db->run("UPDATE content SET lang = ? WHERE lang = '#tmp'", [$old['default']]);
                foreach (['parts', 'menus'] as $t) {
                    if ($db->value("SELECT COUNT(*) FROM {$t} WHERE lang = ?", [$new['default']]) > 0) {
                        $db->run("UPDATE {$t} SET lang = '#tmp' WHERE lang = ''");
                        $db->run("UPDATE {$t} SET lang = '' WHERE lang = ?", [$new['default']]);
                        $db->run("UPDATE {$t} SET lang = ? WHERE lang = '#tmp'", [$old['default']]);
                    }
                }
            });
        }
        $settings->set(Languages::KEY, (string)json_encode($new, JSON_UNESCAPED_UNICODE));
        Languages::load($settings, $db);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        $msg = $new['enabled'] ? 'Nyelvek mentve. A többnyelvűség be van kapcsolva.' : (count($new['list']) > 1 ? 'Nyelvek mentve (a többnyelvűség ki van kapcsolva).' : 'Nyelvek mentve. Egy nyelvvel a többnyelvűség nem kapcsolható be.');
        return $this->back('success', $msg);
    }

    private function back(string $kind, string $msg): Response
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . '/languages');
    }
}
