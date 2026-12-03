<?php

declare(strict_types=1);

namespace Core;

use mysqli;
use mysqli_result;

/**
 * Thin mysqli wrapper. Every query goes through a prepared statement; values are always passed
 * as $params and never written into the SQL string.
 *
 *   Db::all('SELECT * FROM products WHERE id > ?', [3]);
 *   Db::one('SELECT * FROM products WHERE slug = ?', [$slug]);
 *   Db::exec('UPDATE products SET name = ? WHERE id = ?', [$name, $id]);
 */
final class Db
{
    private static ?mysqli $conn = null;

    public static function conn(): mysqli
    {
        if (self::$conn === null) {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $conn = new mysqli(
                (string) Config::get('db.host', 'localhost'),
                (string) Config::get('db.user', ''),
                (string) Config::get('db.password', ''),
                (string) Config::get('db.name', ''),
                (int) Config::get('db.port', 3306)
            );
            $conn->set_charset('utf8mb4');
            self::$conn = $conn;
        }
        return self::$conn;
    }

    /** @param list<mixed> $params */
    public static function query(string $sql, array $params = []): mysqli_result|bool
    {
        $stmt = self::conn()->prepare($sql);
        if ($params !== []) {
            $types = '';
            $values = [];
            foreach (array_values($params) as $value) {
                if (is_bool($value)) {
                    $value = (int) $value;
                }
                $types .= match (true) {
                    is_int($value) => 'i',
                    is_float($value) => 'd',
                    default => 's',
                };
                $values[] = $value === null || is_int($value) || is_float($value) ? $value : (string) $value;
            }
            $stmt->bind_param($types, ...$values);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result === false ? true : $result;
    }

    /** @param list<mixed> $params @return list<array<string, mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        $result = self::query($sql, $params);
        return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** @param list<mixed> $params @return array<string, mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $result = self::query($sql, $params);
        if (!$result instanceof mysqli_result) {
            return null;
        }
        $row = $result->fetch_assoc();
        return $row ?: null;
    }

    /** First column of the first row, or null. @param list<mixed> $params */
    public static function value(string $sql, array $params = []): mixed
    {
        $row = self::one($sql, $params);
        return $row === null ? null : reset($row);
    }

    /** Runs an INSERT/UPDATE/DELETE and returns the number of affected rows. @param list<mixed> $params */
    public static function exec(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::conn()->affected_rows;
    }

    public static function insertId(): int
    {
        return (int) self::conn()->insert_id;
    }

    /**
     * Runs $fn inside a transaction; rolls back and rethrows on any exception.
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function transaction(callable $fn): mixed
    {
        $conn = self::conn();
        $conn->begin_transaction();
        try {
            $result = $fn();
            $conn->commit();
            return $result;
        } catch (\Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    /**
     * Runs a trusted multi-statement SQL script (migrations only, never request data).
     */
    public static function script(string $sql): void
    {
        $conn = self::conn();
        $conn->multi_query($sql);
        do {
            $result = $conn->store_result();
            if ($result instanceof mysqli_result) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
    }
}
