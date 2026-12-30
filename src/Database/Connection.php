<?php
declare(strict_types=1);

namespace Flow\Database;

use PDO;
use PDOStatement;

/**
 * Vékony PDO-réteg. Kizárólag prepared statement-eket használ,
 * az emulált prepare ki van kapcsolva. MySQL/MariaDB és SQLite.
 */
final class Connection
{
    private PDO $pdo;

    /** @param array<string,mixed> $cfg */
    public function __construct(array $cfg)
    {
        $opts = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];
        $driver = (string)($cfg['driver'] ?? 'sqlite');
        if ($driver === 'sqlite') {
            $this->pdo = new PDO('sqlite:' . $cfg['path'], null, null, $opts);
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA journal_mode = WAL');
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        } elseif ($driver === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'], (int)$cfg['port'], $cfg['database'], $cfg['charset'] ?? 'utf8mb4');
            // az UPDATE érintett sorainak száma a feltételnek megfelelő sorokat adja (mint SQLite-nál), ne csak a ténylegesen változókat
            $opts[\defined('Pdo\\Mysql::ATTR_FOUND_ROWS') ? \constant('Pdo\\Mysql::ATTR_FOUND_ROWS') : \constant('PDO::MYSQL_ATTR_FOUND_ROWS')] = true;
            $this->pdo = new PDO($dsn, (string)$cfg['username'], (string)$cfg['password'], $opts);
            $this->pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
        } else {
            throw new \InvalidArgumentException("Nem támogatott adatbázis: {$driver}");
        }
    }

    /** A nyers PDO (pl. soronkénti kiolvasáshoz nagy tábláknál). */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function driver(): string
    {
        return (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** @param list<mixed>|array<string,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public function lastInsertId(): int
    {
        return (int)$this->pdo->lastInsertId();
    }

    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $r = $fn($this);
            $this->pdo->commit();
            return $r;
        } catch (\Throwable $t) {
            $this->pdo->rollBack();
            throw $t;
        }
    }

    /** Csak migrációkhoz: több utasítást tartalmazó, paraméter nélküli DDL. */
    public function exec(string $sql): void
    {
        $this->pdo->exec($sql);
    }
}
