<?php
declare(strict_types=1);

namespace Flow\Forms;

use Flow\Database\Connection;

/**
 * Űrlapok és kitöltéseik. A mezők és a beállítások tisztítva, JSON-ban tárolódnak.
 * Mező: {id, type, label, ph, help, required, options[], width: full|half}.
 */
final class FormRepository
{
    public const TYPES = [
        'text' => 'Szöveg', 'email' => 'E-mail cím', 'tel' => 'Telefonszám', 'url' => 'Webcím', 'number' => 'Szám', 'date' => 'Dátum',
        'textarea' => 'Hosszabb szöveg', 'select' => 'Lenyíló lista', 'radio' => 'Választógombok', 'checkboxes' => 'Jelölőnégyzetek (több választható)',
        'checkbox' => 'Egy jelölőnégyzet (pl. adatkezelési hozzájárulás)', 'heading' => 'Címsor / magyarázó szöveg (nem mező)',
    ];
    public const MAX_FIELDS = 40;
    public const MAX_FORMS = 200;

    public function __construct(private readonly Connection $db) {}

    /** @return list<array{id:int,name:string,fields:int,entries:int,unread:int,updated_at:int}> */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT f.id, f.name, f.fields, f.updated_at, (SELECT COUNT(*) FROM form_entries e WHERE e.form_id = f.id) AS n,
                (SELECT COUNT(*) FROM form_entries e WHERE e.form_id = f.id AND e.is_read = 0) AS u FROM forms f ORDER BY f.name') as $r) {
            $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'fields' => count(json_decode((string)$r['fields'], true) ?: []),
                'entries' => (int)$r['n'], 'unread' => (int)$r['u'], 'updated_at' => (int)$r['updated_at']];
        }
        return $out;
    }

    /** @return list<array{0:int,1:string}> */
    public function options(): array
    {
        return array_map(static fn($r) => [(int)$r['id'], (string)$r['name']], $this->db->all('SELECT id, name FROM forms ORDER BY name'));
    }

    /** @return array{id:int,name:string,fields:list<array<string,mixed>>,settings:array<string,mixed>}|null */
    public function find(int $id): ?array
    {
        $r = $this->db->one('SELECT * FROM forms WHERE id = ?', [$id]);
        if (!$r) return null;
        return ['id' => (int)$r['id'], 'name' => (string)$r['name'],
            'fields' => self::sanitizeFields(json_decode((string)$r['fields'], true)),
            'settings' => self::sanitizeSettings(json_decode((string)$r['settings'], true))];
    }

    public function create(string $name, ?array $fields = null): int
    {
        if ((int)$this->db->value('SELECT COUNT(*) FROM forms') >= self::MAX_FORMS) throw new \RuntimeException('Legfeljebb ' . self::MAX_FORMS . ' űrlap hozható létre.');
        $fields ??= [
            ['id' => 'nev', 'type' => 'text', 'label' => 'Név', 'required' => true, 'width' => 'half'],
            ['id' => 'email', 'type' => 'email', 'label' => 'E-mail cím', 'required' => true, 'width' => 'half'],
            ['id' => 'uzenet', 'type' => 'textarea', 'label' => 'Üzenet', 'required' => true],
        ];
        $now = time();
        $this->db->run('INSERT INTO forms (name, fields, settings, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [
            self::name($name), self::json(self::sanitizeFields($fields)), self::json(self::sanitizeSettings([])), $now, $now]);
        return $this->db->lastInsertId();
    }

    public function save(int $id, string $name, mixed $fields, mixed $settings): void
    {
        $this->db->run('UPDATE forms SET name = ?, fields = ?, settings = ?, updated_at = ? WHERE id = ?', [
            self::name($name), self::json(self::sanitizeFields($fields)), self::json(self::sanitizeSettings($settings)), time(), $id]);
    }

    public function duplicate(int $id): int
    {
        $f = $this->find($id) ?? throw new \InvalidArgumentException('Az űrlap nem található.');
        $new = $this->create($f['name'] . ' (másolat)', $f['fields']);
        $this->save($new, $f['name'] . ' (másolat)', $f['fields'], $f['settings']);
        return $new;
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM form_entries WHERE form_id = ?', [$id]);
        $this->db->run('DELETE FROM forms WHERE id = ?', [$id]);
    }

    // ------------------------------------------------------------------ kitöltések

    /** @param array<string,string> $data */
    public function addEntry(int $formId, array $data, string $page): int
    {
        $this->db->run('INSERT INTO form_entries (form_id, data, page, created_at) VALUES (?, ?, ?, ?)',
            [$formId, self::json($data), mb_substr($page, 0, 255), time()]);
        return $this->db->lastInsertId();
    }

    /** @return list<array{id:int,data:array<string,string>,page:string,is_read:bool,created_at:int}> */
    public function entries(int $formId, int $limit = 50, int $offset = 0): array
    {
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'data' => (array)(json_decode((string)$r['data'], true) ?: []), 'page' => (string)$r['page'],
            'is_read' => (bool)$r['is_read'], 'created_at' => (int)$r['created_at']],
            $this->db->all('SELECT * FROM form_entries WHERE form_id = ? ORDER BY id DESC LIMIT ' . max(1, min(5000, $limit)) . ' OFFSET ' . max(0, $offset), [$formId]));
    }

    public function countEntries(int $formId): int
    {
        return (int)$this->db->value('SELECT COUNT(*) FROM form_entries WHERE form_id = ?', [$formId]);
    }

    public function unreadTotal(): int
    {
        return (int)$this->db->value('SELECT COUNT(*) FROM form_entries WHERE is_read = 0');
    }

    public function markRead(int $formId): void
    {
        $this->db->run('UPDATE form_entries SET is_read = 1 WHERE form_id = ? AND is_read = 0', [$formId]);
    }

    public function deleteEntry(int $formId, int $entryId): void
    {
        $this->db->run('DELETE FROM form_entries WHERE id = ? AND form_id = ?', [$entryId, $formId]);
    }

    public function deleteAllEntries(int $formId): void
    {
        $this->db->run('DELETE FROM form_entries WHERE form_id = ?', [$formId]);
    }

    /** CSV (UTF-8 BOM-mal, pontosvesszővel – az Excel így nyitja meg helyesen). */
    public function csv(array $form): string
    {
        $cols = array_values(array_filter($form['fields'], static fn($f) => $f['type'] !== 'heading'));
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $safe = static fn(string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // képletbefecskendezés ellen
        fputcsv($out, array_merge(['Időpont', 'Oldal'], array_map(static fn($f) => $f['label'], $cols)), ';', '"', '');
        foreach ($this->entries((int)$form['id'], 5000) as $e) {
            $row = [date('Y-m-d H:i', $e['created_at']), $e['page']];
            foreach ($cols as $f) $row[] = $safe((string)($e['data'][$f['id']] ?? ''));
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);
        return (string)stream_get_contents($out);
    }

    // ------------------------------------------------------------------ tisztítás

    /** @return list<array<string,mixed>> */
    public static function sanitizeFields(mixed $in): array
    {
        $out = []; $ids = [];
        foreach (is_array($in) ? $in : [] as $f) {
            if (!is_array($f) || count($out) >= self::MAX_FIELDS) continue;
            $type = (string)($f['type'] ?? '');
            if (!isset(self::TYPES[$type])) continue;
            $label = self::text((string)($f['label'] ?? ''), 300);
            $id = self::slug((string)($f['id'] ?? '')) ?: self::slug($label) ?: 'mezo';
            $base = $id; $n = 2;
            while (isset($ids[$id])) $id = $base . '-' . $n++;
            $ids[$id] = true;
            $field = ['id' => $id, 'type' => $type, 'label' => $label !== '' ? $label : self::TYPES[$type],
                'ph' => self::text((string)($f['ph'] ?? ''), 120), 'help' => self::text((string)($f['help'] ?? ''), 500),
                'required' => $type !== 'heading' && !empty($f['required']),
                'width' => ($f['width'] ?? '') === 'half' && !in_array($type, ['heading', 'textarea'], true) ? 'half' : 'full'];
            if (in_array($type, ['select', 'radio', 'checkboxes'], true)) {
                $opts = is_array($f['options'] ?? null) ? $f['options'] : preg_split('/\R/', (string)($f['options'] ?? ''));
                $field['options'] = array_values(array_slice(array_unique(array_filter(array_map(static fn($o) => self::text((string)$o, 120), $opts ?: []), 'strlen')), 0, 50));
                if (!$field['options']) $field['options'] = ['Első lehetőség', 'Második lehetőség'];
            }
            $out[] = $field;
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public static function sanitizeSettings(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $emails = [];
        foreach (preg_split('/[\s,;]+/', (string)($in['notify'] ?? '')) ?: [] as $m) {
            if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && count($emails) < 5) $emails[] = strtolower($m);
        }
        $redirect = trim((string)($in['redirect'] ?? ''));
        if ($redirect !== '' && !preg_match('#^(/[A-Za-z0-9/_.~%-]*|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/_.~%?=&-]*)?)$#', $redirect)) $redirect = '';
        return [
            'submit'  => self::text((string)($in['submit'] ?? ''), 60) ?: 'Küldés',
            'success' => self::text((string)($in['success'] ?? ''), 500) ?: 'Köszönjük, az üzenetedet megkaptuk!',
            'notify'  => implode(', ', $emails),
            'subject' => self::text((string)($in['subject'] ?? ''), 150),
            'store'   => !array_key_exists('store', $in) || !empty($in['store']),
            'redirect' => $redirect,
            'replyTo' => self::slug((string)($in['replyTo'] ?? '')),
        ];
    }

    private static function text(string $s, int $max): string
    {
        return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>]/u', '', $s)), 0, $max);
    }

    public static function slug(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u']);
        $s = trim((string)preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        return substr($s, 0, 40);
    }

    private static function name(string $n): string
    {
        $n = self::text($n, 120);
        return $n !== '' ? $n : 'Névtelen űrlap';
    }

    private static function json(mixed $v): string
    {
        return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
