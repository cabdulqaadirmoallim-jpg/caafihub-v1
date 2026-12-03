<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Writes one admin_audit_log row. Call inside the same transaction as the change it records. */
final class AuditLog
{
    public static function record(object $admin, string $action, string $targetType, string $targetId, array $details): void
    {
        DB::table('admin_audit_log')->insert([
            'admin_user_id' => $admin->id,
            'action'        => $action,
            'target_type'   => $targetType,
            'target_id'     => $targetId,
            'details'       => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
