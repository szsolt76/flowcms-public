<?php
declare(strict_types=1);

namespace Flow\I18n\Mt;

/** DeepL API (ingyenes kulcs: …:fx → api-free.deepl.com, különben api.deepl.com). HTML-t is kezel. */
final class DeepL implements Provider
{
    public function __construct(private readonly string $key) {}

    public function name(): string
    {
        return 'DeepL';
    }

    public function translate(array $texts, string $from, string $to, bool $html): array
    {
        $out = [];
        // a kérés legfeljebb 128 KiB: kb. 100 KB-os csomagokban küldjük
        $batch = []; $size = 0;
        $flush = function () use (&$batch, &$size, &$out, $from, $to, $html): void {
            if (!$batch) return;
            array_push($out, ...$this->send($batch, $from, $to, $html));
            $batch = []; $size = 0;
        };
        foreach ($texts as $t) {
            if ($size + strlen($t) > 100_000) $flush();
            $batch[] = $t; $size += strlen($t);
        }
        $flush();
        return $out;
    }

    /** @param list<string> $texts @return list<string> */
    private function send(array $texts, string $from, string $to, bool $html): array
    {
        $host = str_ends_with($this->key, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
        $body = ['text' => $texts, 'source_lang' => self::source($from), 'target_lang' => self::target($to)];
        if ($html) $body['tag_handling'] = 'html';
        [$code, $resp] = Http::request('POST', $host . '/v2/translate',
            ['Authorization: DeepL-Auth-Key ' . $this->key, 'Content-Type: application/json'], (string)json_encode($body, JSON_UNESCAPED_UNICODE));
        $j = json_decode($resp, true);
        $msg = match ($code) {
            200 => null,
            403 => 'A DeepL nem fogadta el a kulcsot. Ellenőrizd a fordító beállításainál.',
            456 => 'Elfogyott a DeepL havi karakterkerete.',
            429 => 'A DeepL most túl sok kérést kapott; próbáld újra pár másodperc múlva.',
            400 => 'A DeepL nem támogatja ezt a nyelvpárt, vagy hibás a kérés' . (is_array($j) && isset($j['message']) ? ': ' . mb_substr((string)$j['message'], 0, 200) : '') . '.',
            default => 'A DeepL hibát adott (' . $code . ').',
        };
        if ($msg !== null) throw new TranslateError($msg);
        $list = is_array($j) && is_array($j['translations'] ?? null) ? $j['translations'] : [];
        if (count($list) !== count($texts)) throw new TranslateError('A DeepL váratlan választ adott.');
        return array_map(static fn($t) => (string)($t['text'] ?? ''), $list);
    }

    /** Forrásnyelv: csak az alapkód (EN, PT, DE). */
    public static function source(string $lang): string
    {
        return strtoupper(explode('-', $lang)[0]);
    }

    /** Célnyelv: angolnál és portugálnál változat kell (EN-GB, PT-PT), a kínai egyszerűsített. */
    public static function target(string $lang): string
    {
        $l = strtolower($lang);
        return match (true) {
            $l === 'en' => 'EN-GB', $l === 'pt' => 'PT-PT', $l === 'zh' => 'ZH-HANS',
            in_array($l, ['en-us', 'en-gb', 'pt-br', 'pt-pt'], true) => strtoupper($l),
            default => strtoupper(explode('-', $l)[0]),
        };
    }
}
