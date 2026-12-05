<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('financial_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders');
            $t->foreignId('actor_user_id')->constrained('users');
            $t->string('kind', 20);
            $t->string('currency', 3);
            $t->bigInteger('amount_cents');
            $t->integer('commission_bps');
            $t->string('external_reference', 120)->nullable()->unique();
            $t->string('debit_account', 32);
            $t->string('credit_account', 32);
            $t->timestampTz('created_at')->useCurrent();
            $t->unique(['order_id', 'kind']);
        });
        DB::statement("ALTER TABLE financial_entries ADD CONSTRAINT financial_entries_valid CHECK (amount_cents > 0 AND commission_bps BETWEEN 0 AND 9999 AND currency ~ '^[A-Z]{3}$' AND ((kind='payment' AND debit_account='platform_clearing' AND credit_account='seller_payable') OR (kind IN ('refund','settlement') AND debit_account='seller_payable' AND credit_account='platform_clearing') OR (kind='commission' AND debit_account='seller_payable' AND credit_account='commission_revenue')) AND ((kind='commission' AND external_reference IS NULL) OR (kind<>'commission' AND external_reference IS NOT NULL)))");
    }

    public function down(): void
    {
        // Do not silently destroy financial records during a rollback.
        if (DB::table('financial_entries')->exists()) {
            throw new RuntimeException('Cannot roll back a non-empty financial ledger');
        }
        Schema::dropIfExists('financial_entries');
    }
};
