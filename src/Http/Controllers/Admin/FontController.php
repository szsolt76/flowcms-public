<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Fonts\FontException;
use Flow\Fonts\FontManager;
use Flow\Security\Session;

/** Betűtípusok: Google Fonts letöltése és helyi kiszolgálása. */
final class FontController
{
    /** Népszerű, magyar ékezeteket (latin-ext) is tartalmazó betűtípusok javaslatként: [név, tartalék]. */
    public const SUGGESTIONS = [
        ['Roboto', 'sans-serif'], ['Open Sans', 'sans-serif'], ['Inter', 'sans-serif'], ['Montserrat', 'sans-serif'], ['Lato', 'sans-serif'],
        ['Poppins', 'sans-serif'], ['Raleway', 'sans-serif'], ['Nunito', 'sans-serif'], ['Work Sans', 'sans-serif'], ['Rubik', 'sans-serif'],
        ['Source Sans 3', 'sans-serif'], ['Noto Sans', 'sans-serif'], ['PT Sans', 'sans-serif'], ['Fira Sans', 'sans-serif'], ['Manrope', 'sans-serif'],
        ['DM Sans', 'sans-serif'], ['Barlow', 'sans-serif'], ['Mulish', 'sans-serif'], ['Quicksand', 'sans-serif'], ['Oswald', 'sans-serif'],
        ['Playfair Display', 'serif'], ['Merriweather', 'serif'], ['Lora', 'serif'], ['PT Serif', 'serif'], ['Noto Serif', 'serif'],
        ['Libre Baskerville', 'serif'], ['EB Garamond', 'serif'], ['Crimson Pro', 'serif'], ['Source Serif 4', 'serif'], ['Cormorant Garamond', 'serif'],
        ['Roboto Mono', 'monospace'], ['Fira Code', 'monospace'], ['JetBrains Mono', 'monospace'], ['Source Code Pro', 'monospace'],
        ['Dancing Script', 'cursive'], ['Caveat', 'cursive'], ['Pacifico', 'cursive'], ['Great Vibes', 'cursive'], ['Lobster', 'cursive'],
    ];

    private FontManager $fonts;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->fonts = new FontManager(new Settings($app->db()), $app->root . '/public');
    }

    public function page(Request $r): Response
    {
        $flash = Session::get('flash');
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-fonts', [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => $flash,
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'fonts' => $this->fonts->installed(),
            'suggestions' => self::SUGGESTIONS,
            'weights' => FontManager::WEIGHTS,
            'fallbacks' => FontManager::FALLBACKS,
            'canDownload' => function_exists('curl_init'),
        ]));
    }

    public function install(Request $r): Response
    {
        $variants = $r->inputList('weights');
        if ($r->input('italic') === '1') foreach ($variants as $w) $variants[] = $w . 'i';
        try {
            $font = $this->fonts->install((string)$r->input('family'), $variants, (string)$r->input('fallback', 'sans-serif'));
            $this->flushCache();
            Session::set('flash', ['kind' => 'success', 'msg' => "„{$font['family']}” letöltve (" . count($font['faces']) . ' fájl). Már választható a szerkesztőben.']);
        } catch (FontException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
        }
        return Response::redirect($this->admin . '/fonts');
    }

    public function remove(Request $r): Response
    {
        $slug = (string)$r->input('slug');
        if ($this->fonts->remove($slug)) {
            $this->flushCache();
            Session::set('flash', ['kind' => 'success', 'msg' => 'Betűtípus törölve. Az ezt használó szövegek a téma betűtípusával jelennek meg.']);
        }
        return Response::redirect($this->admin . '/fonts');
    }

    /** A gyorsítótárazott oldalak a fonts.css új verziójára hivatkozzanak. */
    private function flushCache(): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
    }
}
