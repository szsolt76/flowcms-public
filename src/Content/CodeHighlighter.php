<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * Egyszerű, függőség nélküli szintaxiskiemelő a Forráskód elemhez.
 * A kód tokenekre bomlik (megjegyzés, szöveg, kulcsszó, szám, …); minden token escape-elve kerül ki,
 * így a bemenet soha nem válhat HTML-lé. Nem teljes nyelvi elemző: olvashatóságot ad, nem fordít.
 */
final class CodeHighlighter
{
    public const LANGS = ['html' => 'HTML', 'css' => 'CSS', 'scss' => 'SCSS', 'js' => 'JavaScript', 'ts' => 'TypeScript', 'json' => 'JSON',
        'php' => 'PHP', 'python' => 'Python', 'sql' => 'SQL', 'bash' => 'Shell', 'plain' => 'Szöveg'];
    public const LANG_KEYS = ['js', 'html', 'css', 'scss', 'ts', 'json', 'php', 'python', 'sql', 'bash', 'plain'];

    private const JS_KW = 'const|let|var|function|return|if|else|for|while|do|switch|case|break|continue|new|class|extends|import|from|export|default|async|await|try|catch|finally|throw|typeof|instanceof|in|of|delete|void|yield|static|get|set|super|this|interface|type|enum|implements|public|private|protected|readonly|as';
    private const PHP_KW = 'abstract|and|array|as|break|callable|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|empty|enum|extends|final|finally|fn|for|foreach|function|global|if|implements|include|include_once|instanceof|interface|isset|list|match|namespace|new|or|print|private|protected|public|readonly|require|require_once|return|static|switch|throw|trait|try|unset|use|while|yield|self|parent|int|string|bool|float|void|mixed|never|null|true|false';
    private const PY_KW = 'and|as|assert|async|await|break|class|continue|def|del|elif|else|except|finally|for|from|global|if|import|in|is|lambda|nonlocal|not|or|pass|raise|return|try|while|with|yield|None|True|False|self|print';
    private const SQL_KW = 'select|from|where|and|or|not|insert|into|values|update|set|delete|create|table|alter|drop|index|primary|key|foreign|references|join|left|right|inner|outer|on|group|by|order|having|limit|offset|as|distinct|union|all|null|is|in|like|between|case|when|then|else|end|default|unique|exists|count|sum|avg|min|max|asc|desc|integer|varchar|text|boolean|date|timestamp';
    private const SH_KW = 'if|then|else|elif|fi|for|while|until|do|done|case|esac|in|function|return|export|local|readonly|echo|cd|ls|cp|mv|rm|mkdir|sudo|apt|npm|git|php|composer|curl|chmod|chown|exit|source';

    /** A nyelv tokenmintái sorrendben: [osztály, minta]. @return list<array{0:string,1:string}> */
    private static function rules(string $lang): array
    {
        $dq = '"(?:\\\\.|[^"\\\\\n])*"';
        $sq = "'(?:\\\\.|[^'\\\\\\n])*'";
        $num = '\b(?:0x[0-9a-fA-F]+|\d+(?:\.\d+)?(?:e[+-]?\d+)?)\b';
        return match ($lang) {
            'js', 'ts' => [
                ['c', '//[^\n]*|/\*[\s\S]*?\*/'], ['s', $dq . '|' . $sq . '|`(?:\\\\.|[^`\\\\])*`'],
                ['k', '\b(?:' . self::JS_KW . ')\b'], ['b', '\b(?:true|false|null|undefined|NaN|Infinity)\b'], ['n', $num],
                ['f', '\b[A-Za-z_$][\w$]*(?=\s*\()'], ['t', '\b[A-Z][\w$]*\b'],
            ],
            'json' => [['p', $dq . '(?=\s*:)'], ['s', $dq], ['b', '\b(?:true|false|null)\b'], ['n', '-?' . $num]],
            'css', 'scss' => [
                ['c', '/\*[\s\S]*?\*/' . ($lang === 'scss' ? '|//[^\n]*' : '')], ['s', $dq . '|' . $sq],
                ['k', '@[\w-]+|!important'], ['v', '\$[\w-]+|--[\w-]+(?=\s*:)'], ['p', '\b[a-z-]+(?=\s*:[^{;]*[;}\n])'],
                ['n', '#[0-9a-fA-F]{3,8}\b|-?\b\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw|s|ms|deg|fr)?\b'],
                ['t', '[.#&][\w-]+|::?[\w-]+'], ['f', '\b[\w-]+(?=\()'],
            ],
            'php' => [
                ['c', '//[^\n]*|#(?!\[)[^\n]*|/\*[\s\S]*?\*/'], ['k', '<\?php|\?>'], ['s', $dq . '|' . $sq], ['v', '\$[A-Za-z_]\w*'],
                ['k', '\b(?:' . self::PHP_KW . ')\b'], ['n', $num], ['f', '\b[A-Za-z_]\w*(?=\s*\()'], ['t', '\b[A-Z]\w*\b'],
            ],
            'python' => [
                ['c', '#[^\n]*'], ['s', '"""[\s\S]*?"""|\'\'\'[\s\S]*?\'\'\'|[rbfu]?(?:' . $dq . '|' . $sq . ')'], ['t', '@[\w.]+'],
                ['k', '\b(?:' . self::PY_KW . ')\b'], ['n', $num], ['f', '\b[A-Za-z_]\w*(?=\s*\()'],
            ],
            'sql' => [['c', '--[^\n]*|/\*[\s\S]*?\*/'], ['s', $sq . '|' . $dq], ['k', '(?i)\b(?:' . self::SQL_KW . ')\b'], ['n', $num]],
            'bash' => [
                ['c', '(?<![\w$])#[^\n]*'], ['s', $dq . '|' . $sq], ['v', '\$\{[^}\n]+\}|\$[\w@#?*!-]+'],
                ['k', '\b(?:' . self::SH_KW . ')\b'], ['p', '(?<=\s)--?[\w-]+'], ['n', $num],
            ],
            default => [],
        };
    }

    /**
     * Kód → sorok listája, soronként [osztály|'' , szöveg] darabokkal (a többsoros token soronként külön darab).
     * @return list<list<array{0:string,1:string}>>
     */
    public static function tokens(string $code, string $lang): array
    {
        $code = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $code);
        $flat = $lang === 'html' ? self::html($code) : self::scan($code, self::rules($lang));
        $lines = [[]];
        foreach ($flat as [$cls, $text]) {
            $parts = explode("\n", $text);
            foreach ($parts as $i => $part) {
                if ($i > 0) $lines[] = [];
                if ($part !== '') $lines[count($lines) - 1][] = [$cls, $part];
            }
        }
        return $lines;
    }

    /** @param list<array{0:string,1:string}> $rules @return list<array{0:string,1:string}> */
    private static function scan(string $code, array $rules): array
    {
        if (!$rules) return [['', $code]];
        $alts = [];
        foreach ($rules as $i => [, $re]) $alts[] = '(?<g' . $i . '>' . $re . ')';
        $re = '~' . implode('|', $alts) . '~u';
        $out = [];
        $pos = 0;
        if (!preg_match_all($re, $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return [['', $code]];
        foreach ($m as $hit) {
            [$text, $at] = $hit[0];
            if ($text === '' || $at < $pos) continue;
            if ($at > $pos) $out[] = ['', substr($code, $pos, $at - $pos)];
            $cls = '';
            foreach ($rules as $i => [$c]) {
                if (isset($hit['g' . $i]) && $hit['g' . $i][1] !== -1 && $hit['g' . $i][0] !== '') { $cls = $c; break; }
            }
            $out[] = [$cls, $text];
            $pos = $at + strlen($text);
        }
        if ($pos < strlen($code)) $out[] = ['', substr($code, $pos)];
        return $out;
    }

    /** HTML / XML: megjegyzés, címke (név, attribútum, érték), entitás. @return list<array{0:string,1:string}> */
    private static function html(string $code): array
    {
        $out = [];
        $pos = 0;
        preg_match_all('~<!--[\s\S]*?-->|<!DOCTYPE[^>]*>|</?[A-Za-z][^>]*>|&[#\w]+;~', $code, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$text, $at]) {
            if ($at > $pos) $out[] = ['', substr($code, $pos, $at - $pos)];
            if (str_starts_with($text, '<!--')) $out[] = ['c', $text];
            elseif ($text[0] === '&') $out[] = ['n', $text];
            elseif (stripos($text, '<!DOCTYPE') === 0) $out[] = ['k', $text];
            else {
                foreach (self::scan($text, [['k', '^</?[\w:-]+'], ['s', '"[^"]*"|\'[^\']*\''], ['p', '[\w:@.-]+(?=\s*=)'], ['k', '/?>$']]) as $t) $out[] = $t;
            }
            $pos = $at + strlen($text);
        }
        if ($pos < strlen($code)) $out[] = ['', substr($code, $pos)];
        return $out;
    }
}
