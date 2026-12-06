<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Commission & fee engine (owner spec, 06 Dec 2026).
 * - commission_rules / platform_fee_rules are append-only versions: a change is a new row with effective_from,
 *   so history is kept and changes can be scheduled. The newest row already in effect wins.
 * - order_fee_breakdowns locks the fees of each order at the moment it is placed ("fee locking").
 * - financial_entries gains kind 'app_fee' (CaafiHub's customer fee revenue).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 10);                 // default | category | seller
            $t->string('channel', 16)->nullable();   // b2c | b2b_pharmacy | b2b_clinic | b2b_other (null for seller)
            $t->string('category', 16)->nullable();  // prescription | otc (category scope only)
            $t->foreignId('seller_org_id')->nullable()->constrained('organizations');
            $t->integer('bps')->nullable();          // null = this category/seller rule is removed from effective_from
            $t->timestampTz('effective_from');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->text('reason');
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['scope', 'channel', 'category', 'seller_org_id', 'effective_from'], 'idx_commission_rules_key');
        });
        DB::statement("ALTER TABLE commission_rules ADD CONSTRAINT commission_rules_valid CHECK (
            (bps IS NULL OR bps BETWEEN 0 AND 5000)
            AND (channel IS NULL OR channel IN ('b2c','b2b_pharmacy','b2b_clinic','b2b_other'))
            AND ((scope = 'default'  AND channel IS NOT NULL AND category IS NULL AND seller_org_id IS NULL AND bps IS NOT NULL)
              OR (scope = 'category' AND channel IS NOT NULL AND category IN ('prescription','otc') AND seller_org_id IS NULL)
              OR (scope = 'seller'   AND channel IS NULL AND category IS NULL AND seller_org_id IS NOT NULL)))");

        Schema::create('platform_fee_rules', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 4);                          // b2c (customers) | b2b (businesses)
            $t->boolean('enabled');
            $t->integer('fixed_cents');
            $t->integer('small_order_below_cents')->nullable(); // no app fee when the goods cost less than this
            $t->boolean('first_order_free')->default(false);
            $t->timestampTz('effective_from');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->text('reason');
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['channel', 'effective_from'], 'idx_platform_fee_rules_key');
        });
        DB::statement("ALTER TABLE platform_fee_rules ADD CONSTRAINT platform_fee_rules_valid CHECK (
            channel IN ('b2c','b2b') AND fixed_cents BETWEEN 0 AND 1000
            AND (small_order_below_cents IS NULL OR small_order_below_cents BETWEEN 1 AND 100000))");

        Schema::create('order_fee_breakdowns', function (Blueprint $t) {
            $t->foreignId('order_id')->primary()->constrained('orders');
            $t->string('channel', 16);
            $t->string('currency', 3);
            $t->bigInteger('subtotal_cents');
            $t->bigInteger('commission_cents');
            $t->integer('app_fee_cents');
            $t->bigInteger('delivery_fee_cents')->default(0);
            $t->bigInteger('buyer_total_cents');
            $t->bigInteger('seller_payout_cents');
            $t->string('app_fee_exemption', 16)->nullable(); // small_order | first_order
            $t->foreignId('platform_fee_rule_id')->nullable()->constrained('platform_fee_rules');
            $t->jsonb('lines');                               // per item: listing_id, amount, bps, source, rule_id
            $t->timestampTz('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE order_fee_breakdowns ADD CONSTRAINT order_fee_breakdowns_math CHECK (
            subtotal_cents > 0 AND commission_cents >= 0 AND commission_cents <= subtotal_cents
            AND app_fee_cents >= 0 AND delivery_fee_cents >= 0
            AND buyer_total_cents = subtotal_cents + app_fee_cents + delivery_fee_cents
            AND seller_payout_cents = subtotal_cents - commission_cents
            AND (app_fee_exemption IS NULL OR app_fee_exemption IN ('small_order','first_order'))
            AND currency ~ '^[A-Z]{3}$')");

        // V1 defaults from the owner's spec. Other B2B buyers (wholesaler/distributor buying) have no rate in the spec: 0%.
        $now = now()->utc();
        $why = 'V1 default (owner spec 06 Dec 2026)';
        foreach (['b2c' => 500, 'b2b_pharmacy' => 200, 'b2b_clinic' => 200, 'b2b_other' => 0] as $ch => $bps) {
            DB::table('commission_rules')->insert(['scope' => 'default', 'channel' => $ch, 'bps' => $bps, 'effective_from' => $now, 'reason' => $why]);
        }
        DB::table('platform_fee_rules')->insert([
            ['channel' => 'b2c', 'enabled' => true, 'fixed_cents' => 20, 'small_order_below_cents' => 300, 'first_order_free' => false, 'effective_from' => $now, 'reason' => $why],
            ['channel' => 'b2b', 'enabled' => false, 'fixed_cents' => 0, 'small_order_below_cents' => null, 'first_order_free' => false, 'effective_from' => $now, 'reason' => $why],
        ]);

        // ledger: CaafiHub's app-fee revenue, taken from the seller-payable balance at payout like the commission
        DB::statement('ALTER TABLE financial_entries DROP CONSTRAINT financial_entries_valid');
        DB::statement("ALTER TABLE financial_entries ADD CONSTRAINT financial_entries_valid CHECK (amount_cents > 0 AND commission_bps BETWEEN 0 AND 9999 AND currency ~ '^[A-Z]{3}$' AND ((kind='payment' AND debit_account='platform_clearing' AND credit_account='seller_payable') OR (kind IN ('refund','settlement') AND debit_account='seller_payable' AND credit_account='platform_clearing') OR (kind='commission' AND debit_account='seller_payable' AND credit_account='commission_revenue') OR (kind='app_fee' AND debit_account='seller_payable' AND credit_account='app_fee_revenue')) AND ((kind IN ('commission','app_fee') AND external_reference IS NULL) OR (kind NOT IN ('commission','app_fee') AND external_reference IS NOT NULL)))");
    }

    public function down(): void
    {
        if (DB::table('financial_entries')->where('kind', 'app_fee')->exists() || DB::table('order_fee_breakdowns')->exists()) {
            throw new RuntimeException('Cannot roll back: orders or ledger entries already use the fee engine');
        }
        DB::statement('ALTER TABLE financial_entries DROP CONSTRAINT financial_entries_valid');
        DB::statement("ALTER TABLE financial_entries ADD CONSTRAINT financial_entries_valid CHECK (amount_cents > 0 AND commission_bps BETWEEN 0 AND 9999 AND currency ~ '^[A-Z]{3}$' AND ((kind='payment' AND debit_account='platform_clearing' AND credit_account='seller_payable') OR (kind IN ('refund','settlement') AND debit_account='seller_payable' AND credit_account='platform_clearing') OR (kind='commission' AND debit_account='seller_payable' AND credit_account='commission_revenue')) AND ((kind='commission' AND external_reference IS NULL) OR (kind<>'commission' AND external_reference IS NOT NULL)))");
        Schema::dropIfExists('order_fee_breakdowns');
        Schema::dropIfExists('platform_fee_rules');
        Schema::dropIfExists('commission_rules');
    }
};
