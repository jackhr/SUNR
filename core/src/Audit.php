<?php

declare(strict_types=1);

namespace Core;

/** Writes one admin_audit_log row per admin action: who, what, which record, when, from where. */
final class Audit
{
    /** @param array<string, mixed> $details */
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        $adminId = session_status() === PHP_SESSION_ACTIVE ? Session::get('admin_id') : null;
        Db::exec(
            'INSERT INTO admin_audit_log (admin_id, action, entity_type, entity_id, details, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                is_int($adminId) ? $adminId : null,
                $action,
                $entityType,
                $entityId,
                $details === [] ? null : json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'),
                date('Y-m-d H:i:s'),
            ]
        );
    }
}
