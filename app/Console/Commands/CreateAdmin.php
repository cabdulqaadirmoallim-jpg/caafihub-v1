<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
        try {
            DB::table('users')->insert([
                'org_id' => null, 'name' => 'Admin', 'email' => $email,
                'password_hash' => Hash::make($pw), 'role' => 'admin',
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->error('email already registered');
            return self::FAILURE;
        }
        $this->info('admin created');
        return self::SUCCESS;
    }
}
