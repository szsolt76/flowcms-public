<?php
declare(strict_types=1);

namespace Flow\I18n\Mt;

/**
 * MyMemory (mymemory.translated.net): kulcs nélkül napi ~5000 karakter, megadott e-mail címmel ~50 000.
 * Egy kérés legfeljebb 500 bájt; a HTML-t nem kezeli, ezért a BlockTranslator csak sima szöveget küld neki.
 */
final class MyMemory implements Provider
{
    public const MAX_BYTES = 480;

    public function __construct(private readonly string $email = '') {}

    public function name(): string
    {
        return 'MyMemory';
    }

    public function translate(array $texts, string $from, string $to, bool $html): array
    {
        $out = [];
        foreach ($texts as $t) $out[] = $this->one($t, $from, $to);
        return $out;
    }

    private function one(string $text, string $from, string $to): string
    {
        if (trim($text) === '') return $text;
        $parts = [];
        foreach (self::chunks($text) as $chunk) {
            $q = ['q' => $chunk, 'langpair' => self::code($from) . '|' . self::code($to)];
            if ($this->email !== '') $q['de'] = $this->email;
            [$code, $body] = Http::request('GET', 'https://api.mymemory.translated.net/get?' . http_build_query($q));
            $j = json_decode($body, true);
            $res = is_array($j) ? (string)($j['responseData']['translatedText'] ?? '') : '';
            $status = is_array($j) ? (int)($j['responseStatus'] ?? $code) : $code;
            if ($status === 429 || !empty($j['quotaFinished']) || str_starts_with($res, 'MYMEMORY WARNING')) {
                throw new TranslateError('Elfogyott a MyMemory mai ingyenes kerete. Add meg az e-mail címedet a fordító beállításainál (napi ~50 000 karakter), használj DeepL kulcsot, vagy próbáld újra holnap.');
            }
            if ($code !== 200 || $status !== 200 || $res === '') {
                throw new TranslateError('A MyMemory hibát adott' . ($res !== '' ? ': ' . mb_substr($res, 0, 200) : ' (' . $status . ')') . '.');
            }
            $parts[] = html_entity_decode($res, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return implode(' ', $parts);
    }

    /** Nyelvkód a MyMemory alakjában (de-at → de-AT). */
    public static function code(string $lang): string
    {
        return preg_replace_callback('/-([a-z]{2})$/', static fn($m) => '-' . strtoupper($m[1]), $lang) ?? $lang;
    }

    /** Hosszú szöveg darabolása mondathatáron (végső esetben szóhatáron) a bájtkorlát alá. @return list<string> */
    public static function chunks(string $text, int $max = self::MAX_BYTES): array
    {
        if (strlen($text) <= $max) return [$text];
        $out = []; $cur = '';
        foreach (preg_split('/(?<=[.!?…])\s+|\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            // az eredeti elválasztót nem tudjuk visszaállítani, a szóköz megfelel
            while (strlen($piece) > $max) { // nagyon hosszú „szó” (pl. webcím)
                $cut = mb_strcut($piece, 0, $max, 'UTF-8');
                if ($cur !== '') { $out[] = $cur; $cur = ''; }
                $out[] = $cut;
                $piece = substr($piece, strlen($cut));
            }
            if ($cur !== '' && strlen($cur) + 1 + strlen($piece) > $max) { $out[] = $cur; $cur = ''; }
            $cur = $cur === '' ? $piece : $cur . ' ' . $piece;
        }
        if ($cur !== '') $out[] = $cur;
        return $out;
    }
}
