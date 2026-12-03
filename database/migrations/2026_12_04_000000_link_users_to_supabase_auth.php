<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Accounts move to Supabase Auth. users.supabase_uid links a CaafiHub user to its Supabase account (auth.users.id).
 * Passwords are no longer stored here: new users get NULL, existing users keep their hash only until their first
 * login after this deploy, when the account is created in Supabase and the local hash is cleared.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN supabase_uid uuid NULL UNIQUE');
        DB::statement('ALTER TABLE users ALTER COLUMN password_hash DROP NOT NULL');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_has_login_check
            CHECK (supabase_uid IS NOT NULL OR password_hash IS NOT NULL)');
    }

    public function down(): void
    {
        // Only safe while every user still has a local hash (i.e. nobody has been migrated yet).
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_has_login_check');
        DB::statement('ALTER TABLE users ALTER COLUMN password_hash SET NOT NULL');
        DB::statement('ALTER TABLE users DROP COLUMN supabase_uid');
    }
};
