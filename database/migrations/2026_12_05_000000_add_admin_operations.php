<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (
            role IN ('owner', 'staff', 'admin')
            OR (role IN ('admin_reviewer', 'admin_support') AND org_id IS NULL)
        )");

        // Keep internal moderation notes separate from the organization record returned to members.
        Schema::create('organization_suspensions', function (Blueprint $table) {
            $table->foreignId('organization_id')->primary()->constrained('organizations')->cascadeOnDelete();
            $table->string('reason', 500);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereIn('role', ['admin_reviewer', 'admin_support'])->exists()
            || DB::table('organization_suspensions')->exists()) {
            throw new \RuntimeException('Review and preserve admin roles and suspension records before rolling back.');
        }
        Schema::dropIfExists('organization_suspensions');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner','staff','admin'))");
    }
};
