<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Append-only record of what admins changed: verify/suspend businesses, trade map switches, catalog additions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_user_id')->constrained('users');
            $t->text('action');          // org.status | trade.set | medicine.create
            $t->text('target_type');     // organization | trade_relationship | medicine
            $t->text('target_id');       // id, or "seller>buyer" for trade relationships
            $t->jsonb('details');        // before/after values
            $t->timestamp('created_at', 0)->default(DB::raw("(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')"));
            $t->index('created_at', 'idx_admin_audit_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_log');
    }
};
