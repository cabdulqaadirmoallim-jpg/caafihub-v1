<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master switch for commission and app fees (owner review, 06 Dec 2026): fees stay OFF after deploy and are turned on
 * only by an explicit Super Admin action with a reason. Append-only: each switch is a new row; the newest row wins.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('fee_activation', function (Blueprint $t) {
            $t->id();
            $t->boolean('active');
            $t->text('reason');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestampTz('created_at')->useCurrent();
        });
        DB::table('fee_activation')->insert(['active' => false, 'reason' => 'Off until the Super Admin approves activation']);
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_activation');
    }
};
