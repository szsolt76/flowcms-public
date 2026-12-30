<?php
declare(strict_types=1);

namespace Flow\Forms;

use Flow\Content\BlockRenderer;
use Flow\Security\Escaper;

/**
 * Az „Űrlap” elem megjelenítése és a beküldött adatok ellenőrzése.
 * Beküldés: theme.js (FlowForms) JSON-ként a /_form/{id} címre; a szerver itt ellenőriz mindent újra.
 */
final class FormBlock
{
    public const STYLES = ['default', 'filled', 'underline', 'rounded', 'minimal'];
    private static int $seq = 0;

    public function __construct(private readonly FormRepository $forms, private readonly BlockRenderer $r) {}

    /** @param array<string,mixed> $d */
    public function render(array $d): string
    {
        $form = $this->forms->find((int)($d['form'] ?? 0));
        if (!$form) return '';
        return $this->html($form, $d);
    }

    /** @param array<string,mixed> $form @param array<string,mixed> $d */
    public function html(array $form, array $d): string
    {
        $labels = in_array((string)($d['labels'] ?? ''), ['top', 'inside', 'left'], true) ? (string)$d['labels'] : 'top';
        $cls = self::wrapperClass($this->r, $d);
        $uid = 'ff' . (int)$form['id'] . '-' . (++self::$seq);
        $out = '';
        foreach ($form['fields'] as $f) $out .= self::field($f, $uid, $labels);
        $hp = '<div class="b-form-hp" aria-hidden="true"><label>Weboldalad<input type="text" name="_hp" tabindex="-1" autocomplete="off"></label></div>';
        $submit = Escaper::html((string)$form['settings']['submit']);
        return '<form class="' . $cls . '" id="' . $uid . '" action="/_form/' . (int)$form['id'] . '" method="post" novalidate data-flow-form="' . (int)$form['id'] . '">'
            . '<div class="b-form-grid">' . $out . '</div>' . $hp
            . '<div class="b-form-actions"><button type="submit" class="b-button b-button--primary b-form-submit">' . $submit . '</button></div>'
            . '<div class="b-form-msg" role="status" aria-live="polite" hidden></div>'
            . '<noscript><p class="b-form-noscript">Az űrlap elküldéséhez engedélyezd a JavaScriptet a böngésződben.</p></noscript></form>';
    }

    /** A közös megjelenés-beállítások (stílus, feliratok, méret, gomb, kártya, színek) osztályai. @param array<string,mixed> $d */
    public static function wrapperClass(BlockRenderer $r, array $d): string
    {
        $pick = static fn(string $k, array $list) => in_array((string)($d[$k] ?? ''), $list, true) ? (string)$d[$k] : $list[0];
        $style = $pick('style', self::STYLES);
        $labels = $pick('labels', ['top', 'inside', 'left']);
        $size = $pick('size', ['m', 's', 'l']);
        $btn = $pick('btnAlign', ['left', 'center', 'right', 'full']);
        $cls = "b-form b-form--{$style} b-form-lab-{$labels} b-form-{$size} b-form-btn-{$btn}" . (!empty($d['card']) ? ' b-form--card' : '');
        return $cls . $r->scoped('s-frm', $r->colorVars(['--frm-ac' => $d['accent'] ?? '', '--frm-bg' => $d['bg'] ?? '', '--frm-fg' => $d['fg'] ?? '', '--frm-field' => $d['fieldBg'] ?? '']));
    }

    /** Egy mező HTML-je (a fiókos elemek is ezt használják). @param array<string,mixed> $f */
    public static function field(array $f, string $uid, string $labels): string
    {
        $id = $uid . '-' . $f['id'];
        $name = Escaper::attr((string)$f['id']);
        $label = Escaper::html((string)$f['label']);
        $req = $f['required'] ? ' required aria-required="true"' : '';
        $star = $f['required'] ? ' <span class="b-ff-req" aria-hidden="true">*</span>' : '';
        $ph = (string)$f['ph'] !== '' ? (string)$f['ph'] : ($labels === 'inside' ? (string)$f['label'] . ($f['required'] ? ' *' : '') : '');
        $phAttr = $ph !== '' ? ' placeholder="' . Escaper::attr($ph) . '"' : '';
        $help = (string)$f['help'] !== '' ? '<small class="b-ff-help" id="' . $id . '-h">' . Escaper::html((string)$f['help']) . '</small>' : '';
        $desc = ' aria-describedby="' . $id . '-e' . ($help !== '' ? ' ' . $id . '-h' : '') . '"';
        $err = '<div class="b-ff-err" id="' . $id . '-e"></div>';
        $wrap = static fn(string $inner, string $type) => '<div class="b-ff b-ff--' . $type . ' b-ff--' . $f['width'] . '" data-field="' . $name . '">' . $inner . $help . $err . '</div>';
        $lab = '<label class="b-ff-label" for="' . $id . '">' . $label . $star . '</label>';
        switch ($f['type']) {
            case 'heading':
                return '<div class="b-ff b-ff--heading b-ff--full"><p class="b-ff-title">' . $label . '</p>' . ((string)$f['help'] !== '' ? '<p class="b-ff-text">' . Escaper::html((string)$f['help']) . '</p>' : '') . '</div>';
            case 'textarea':
                return $wrap($lab . '<textarea id="' . $id . '" name="' . $name . '" rows="5" maxlength="5000"' . $req . $phAttr . $desc . '></textarea>', 'textarea');
            case 'select':
                $o = '<option value="">' . Escaper::html($ph !== '' ? $ph : '– Válassz –') . '</option>';
                foreach ($f['options'] as $opt) $o .= '<option>' . Escaper::html((string)$opt) . '</option>';
                return $wrap($lab . '<select id="' . $id . '" name="' . $name . '"' . $req . $desc . '>' . $o . '</select>', 'select');
            case 'radio':
            case 'checkboxes':
                $t = $f['type'] === 'radio' ? 'radio' : 'checkbox';
                $o = '';
                foreach ($f['options'] as $i => $opt) {
                    $o .= '<label class="b-ff-opt"><input type="' . $t . '" name="' . $name . '" value="' . Escaper::attr((string)$opt) . '"' . ($i === 0 && $t === 'radio' ? $req : '') . '><span>' . Escaper::html((string)$opt) . '</span></label>';
                }
                return $wrap('<fieldset class="b-ff-group"' . $desc . '><legend class="b-ff-label">' . $label . $star . '</legend>' . $o . '</fieldset>', $f['type']);
            case 'checkbox':
                return $wrap('<label class="b-ff-opt b-ff-single"><input type="checkbox" id="' . $id . '" name="' . $name . '" value="igen"' . $req . $desc . '><span>' . $label . $star . '</span></label>', 'checkbox');
            default:
                $type = $f['type'];
                $extra = match ($type) {
                    'email' => ' autocomplete="email" maxlength="190"', 'tel' => ' autocomplete="tel" maxlength="30"', 'url' => ' maxlength="500"',
                    'number' => ' inputmode="decimal"', 'date' => '', default => ' maxlength="500"',
                };
                if ($type === 'text' && preg_match('/^(nev|name|teljes-nev)$/', (string)$f['id'])) $extra .= ' autocomplete="name"';
                return $wrap($lab . '<input type="' . $type . '" id="' . $id . '" name="' . $name . '"' . $extra . $req . $phAttr . $desc . '>', $type);
        }
    }

    /**
     * A beküldött értékek ellenőrzése. @param list<array<string,mixed>> $fields @param array<string,mixed> $in
     * @return array{0:array<string,string>,1:array<string,string>} [tisztított adatok, hibák mezőnként]
     */
    public static function validate(array $fields, array $in): array
    {
        $data = []; $err = [];
        foreach ($fields as $f) {
            if ($f['type'] === 'heading') continue;
            $k = (string)$f['id'];
            $raw = $in[$k] ?? '';
            if ($f['type'] === 'checkboxes') {
                $vals = array_values(array_intersect(array_map('strval', is_array($raw) ? array_filter($raw, 'is_scalar') : []), $f['options']));
                $v = implode(', ', $vals);
            } else {
                $v = is_scalar($raw) ? trim(str_replace("\r", '', (string)$raw)) : '';
                $v = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
                if (!mb_check_encoding($v, 'UTF-8')) $v = '';
            }
            if ($v === '') {
                if ($f['required']) $err[$k] = $f['type'] === 'checkbox' ? 'Ezt be kell jelölnöd.' : 'Ezt a mezőt ki kell töltened.';
                $data[$k] = '';
                continue;
            }
            $bad = match ($f['type']) {
                'email' => !filter_var($v, FILTER_VALIDATE_EMAIL) ? 'Adj meg egy érvényes e-mail címet.' : null,
                'url' => !preg_match('#^https?://[^\s<>"]+$#i', $v) ? 'Adj meg egy érvényes webcímet (https://…).' : null,
                'tel' => !preg_match('/^[0-9+()\/\-\s]{5,30}$/', $v) ? 'Adj meg egy érvényes telefonszámot.' : null,
                'number' => !is_numeric(str_replace(',', '.', $v)) ? 'Számot adj meg.' : null,
                'date' => !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? 'Adj meg egy érvényes dátumot.' : null,
                'select', 'radio' => !in_array($v, $f['options'], true) ? 'Válassz a lehetőségek közül.' : null,
                'checkbox' => null,
                default => null,
            };
            if ($bad !== null) { $err[$k] = $bad; continue; }
            if ($f['type'] === 'checkbox') $v = 'igen';
            $data[$k] = mb_substr($v, 0, $f['type'] === 'textarea' ? 5000 : 500);
        }
        return [$data, $err];
    }
}
