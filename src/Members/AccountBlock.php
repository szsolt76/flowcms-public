<?php
declare(strict_types=1);

namespace Flow\Members;

use Flow\Content\BlockRenderer;
use Flow\Forms\FormBlock;
use Flow\Security\Escaper;

/**
 * „Belépés” és „Regisztráció” elemek. Ugyanazokkal a megjelenés-beállításokkal, mint az Űrlap elem.
 * Az oldalak statikusan gyorsítótárazottak, ezért a bejelentkezett állapotot a böngésző kéri le (/_account/me).
 */
final class AccountBlock
{
    private static int $seq = 0;

    public function __construct(private readonly MemberSettings $settings, private readonly BlockRenderer $r) {}

    /** @param array<string,mixed> $d */
    public function login(array $d): string
    {
        $uid = 'acc' . (++self::$seq);
        $labels = $this->labels($d);
        $cls = FormBlock::wrapperClass($this->r, $d);
        $e = Escaper::html(...);
        $title = trim((string)($d['title'] ?? ''));
        $redirect = $this->url((string)($d['redirect'] ?? ''));
        $reg = $this->url((string)($d['regUrl'] ?? ''));
        $head = $title !== '' ? '<h3 class="b-acc-title">' . $e($title) . '</h3>' : '';
        $email = FormBlock::field(['id' => 'email', 'type' => 'email', 'label' => 'E-mail cím', 'ph' => '', 'help' => '', 'required' => true, 'width' => 'full'], $uid, $labels);
        $pass = self::password('password', 'Jelszó', $uid, $labels, 'current-password');
        $out = '<div class="b-acc" data-flow-login' . ($redirect !== '' ? ' data-redirect="' . Escaper::attr($redirect) . '"' : '') . '>';
        $out .= '<form class="' . $cls . ' b-acc-form" id="' . $uid . '" action="/_account/login" method="post" novalidate data-flow-account="login">' . $head
            . '<div class="b-form-grid">' . $email . $pass . '</div>'
            . '<p class="b-acc-links"><a href="#" data-acc-show="forgot">Elfelejtetted a jelszavad?</a></p>'
            . '<div class="b-form-actions"><button type="submit" class="b-button b-button--primary b-form-submit">' . $e(trim((string)($d['button'] ?? '')) ?: 'Belépés') . '</button></div>'
            . '<div class="b-form-msg" role="status" aria-live="polite" hidden></div>'
            . ($reg !== '' ? '<p class="b-acc-alt">Még nincs fiókod? <a href="' . Escaper::attr($reg) . '">Regisztrálj</a></p>' : '')
            . $this->noscript() . '</form>';
        $out .= '<form class="' . $cls . ' b-acc-form" id="' . $uid . '-f" action="/_account/forgot" method="post" novalidate data-flow-account="forgot" hidden>'
            . '<h3 class="b-acc-title">Új jelszó kérése</h3><p class="b-acc-text">Add meg a fiókod e-mail címét, és küldünk egy linket, amellyel új jelszót állíthatsz be.</p>'
            . '<div class="b-form-grid">' . FormBlock::field(['id' => 'email', 'type' => 'email', 'label' => 'E-mail cím', 'ph' => '', 'help' => '', 'required' => true, 'width' => 'full'], $uid . '-f', $labels) . '</div>'
            . '<div class="b-form-actions"><button type="submit" class="b-button b-button--primary b-form-submit">Levél küldése</button></div>'
            . '<div class="b-form-msg" role="status" aria-live="polite" hidden></div>'
            . '<p class="b-acc-links"><a href="#" data-acc-show="login">← Vissza a belépéshez</a></p></form>';
        $out .= '<div class="' . $cls . ' b-acc-in" hidden><p class="b-acc-hello">Be vagy jelentkezve: <b data-acc-name></b></p>'
            . '<p class="b-acc-actions"><a class="b-button b-button--secondary" data-acc-admin hidden href="/">Admin felület</a>'
            . '<button type="button" class="b-button b-button--primary" data-acc-logout>Kilépés</button></p></div>';
        return $out . '</div>';
    }

    /** @param array<string,mixed> $d */
    public function register(array $d): string
    {
        $cfg = $this->settings->get();
        $uid = 'reg' . (++self::$seq);
        $labels = $this->labels($d);
        $cls = FormBlock::wrapperClass($this->r, $d);
        $e = Escaper::html(...);
        if (!$cfg['register']) {
            return '<div class="' . $cls . ' b-acc-off"><p>A regisztráció jelenleg nem elérhető.</p></div>';
        }
        $title = trim((string)($d['title'] ?? ''));
        $login = $this->url((string)($d['loginUrl'] ?? ''));
        $f = static fn(string $id, string $type, string $label, string $width = 'full') => ['id' => $id, 'type' => $type, 'label' => $label, 'ph' => '', 'help' => '', 'required' => true, 'width' => $width];
        $fields = FormBlock::field($f('name', 'text', 'Név'), $uid, $labels)
            . FormBlock::field($f('email', 'email', 'E-mail cím'), $uid, $labels)
            . self::password('password', 'Jelszó', $uid, $labels, 'new-password', 'Legalább 12 karakter. Egy könnyen megjegyezhető mondat is jó.')
            . self::password('password2', 'Jelszó még egyszer', $uid, $labels, 'new-password');
        if ($cfg['terms'] !== '') {
            $text = $e($cfg['terms']);
            if ($cfg['termsUrl'] !== '') $text = '<a href="' . Escaper::attr($cfg['termsUrl']) . '" target="_blank" rel="noopener">' . $text . '</a>';
            $fields .= '<div class="b-ff b-ff--checkbox b-ff--full" data-field="terms"><label class="b-ff-opt b-ff-single"><input type="checkbox" name="terms" value="1" required aria-describedby="' . $uid . '-terms-e"><span>'
                . $text . ' <span class="b-ff-req" aria-hidden="true">*</span></span></label><div class="b-ff-err" id="' . $uid . '-terms-e"></div></div>';
        }
        $hp = '<div class="b-form-hp" aria-hidden="true"><label>Weboldalad<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></div>';
        return '<div class="b-acc" data-flow-login data-acc-register><form class="' . $cls . ' b-acc-form" id="' . $uid . '" action="/_account/register" method="post" novalidate data-flow-account="register">'
            . ($title !== '' ? '<h3 class="b-acc-title">' . $e($title) . '</h3>' : '')
            . '<div class="b-form-grid">' . $fields . '</div>' . $hp
            . '<div class="b-form-actions"><button type="submit" class="b-button b-button--primary b-form-submit">' . $e(trim((string)($d['button'] ?? '')) ?: 'Regisztráció') . '</button></div>'
            . '<div class="b-form-msg" role="status" aria-live="polite" hidden></div>'
            . ($login !== '' ? '<p class="b-acc-alt">Már van fiókod? <a href="' . Escaper::attr($login) . '">Lépj be</a></p>' : '')
            . $this->noscript() . '</form>'
            . '<div class="' . $cls . ' b-acc-in" hidden><p class="b-acc-hello">Már be vagy jelentkezve: <b data-acc-name></b></p>'
            . '<p class="b-acc-actions"><button type="button" class="b-button b-button--secondary" data-acc-logout>Kilépés</button></p></div></div>';
    }

    /** Új jelszó beállítása (a levélben kapott linkről): egy egyszerű oldal tartalma. */
    public static function resetForm(string $token): string
    {
        $uid = 'rst' . (++self::$seq);
        $fields = self::password('password', 'Új jelszó', $uid, 'top', 'new-password', 'Legalább 12 karakter.') . self::password('password2', 'Új jelszó még egyszer', $uid, 'top', 'new-password');
        return '<div class="b-acc b-acc-page"><form class="b-form b-form--default b-form-lab-top b-form-m b-form-btn-full b-form--card b-acc-form" id="' . $uid . '" action="/_account/reset" method="post" novalidate data-flow-account="reset">'
            . '<h1 class="b-acc-title">Új jelszó beállítása</h1><input type="hidden" name="token" value="' . Escaper::attr($token) . '">'
            . '<div class="b-form-grid">' . $fields . '</div>'
            . '<div class="b-form-actions"><button type="submit" class="b-button b-button--primary b-form-submit">Jelszó mentése</button></div>'
            . '<div class="b-form-msg" role="status" aria-live="polite" hidden></div></form></div>';
    }

    private static function password(string $id, string $label, string $uid, string $labels, string $ac, string $help = ''): string
    {
        $html = FormBlock::field(['id' => $id, 'type' => 'text', 'label' => $label, 'ph' => '', 'help' => $help, 'required' => true, 'width' => 'full'], $uid, $labels);
        $html = str_replace('<input type="text"', '<input type="password" autocomplete="' . $ac . '"', $html);
        return str_replace(' maxlength="500"', ' maxlength="4096"', $html);
    }

    private function labels(array $d): string
    {
        return in_array((string)($d['labels'] ?? ''), ['top', 'inside', 'left'], true) ? (string)$d['labels'] : 'top';
    }

    private function url(string $u): string
    {
        $u = trim($u);
        return preg_match('@^(/[A-Za-z0-9/_.~%#-]*|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/_.~%?=&#-]*)?)$@', $u) ? $u : '';
    }

    private function noscript(): string
    {
        return '<noscript><p class="b-form-noscript">A belépéshez engedélyezd a JavaScriptet a böngésződben.</p></noscript>';
    }
}
