<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use App\Services\SupabaseAuth;

/** Port of `flask create-admin`. */
class CreateAdmin extends Command
{
    protected $signature = 'caafihub:create-admin {email? : Admin email}';

    protected $description = 'Create a platform admin user';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->argument('email') ?: $this->ask('Admin email'))));
        $pw = (string) $this->secret('Password (min 8)');
        if ($pw !== (string) $this->secret('Repeat password')) {
            $this->error('passwords do not match');
            return self::FAILURE;
        }
        if (mb_strlen($pw) < 8) {
            $this->error('password too short');
            return self::FAILURE;
        }
        if (DB::table('users')->where('email', $email)->exists()) {
            $this->error('email already registered');
            return self::FAILURE;
        }
        $sid = SupabaseAuth::createUser($email, $pw); // the password lives in Supabase Auth only
        if ($sid === null) {
            $this->error('this email already has a Supabase account; remove it in Supabase or use another email');
            return self::FAILURE;
        }
        try {
            DB::table('users')->insert([
                'org_id' => null, 'name' => 'Admin', 'email' => $email,
                'supabase_uid' => $sid, 'password_hash' => null, 'role' => 'admin',
            ]);
        } catch (UniqueConstraintViolationException) {
            SupabaseAuth::deleteUser($sid);
            $this->error('email already registered');
            return self::FAILURE;
        }
        $this->info('admin created');
        return self::SUCCESS;
    }
}
