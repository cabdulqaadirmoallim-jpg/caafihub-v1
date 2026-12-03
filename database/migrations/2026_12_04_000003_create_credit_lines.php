<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Business credit ("pay later"): a seller gives one buyer business a credit limit and payment terms.
 * Orders paid on credit get a due date; the seller marks them paid. Unpaid, non-cancelled credit orders
 * count against the limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seller_org_id')->constrained('organizations');
            $t->foreignId('buyer_org_id')->constrained('organizations');
            $t->bigInteger('limit_cents');
            $t->integer('terms_days');
            $t->smallInteger('active')->default(1);
            $t->timestamp('created_at', 0)->default(DB::raw("(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')"));
            $t->timestamp('updated_at', 0)->default(DB::raw("(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')"));
            $t->unique(['seller_org_id', 'buyer_org_id']);
            $t->index('buyer_org_id', 'idx_credit_buyer');
        });
        DB::statement("ALTER TABLE credit_lines ADD CONSTRAINT credit_lines_check CHECK (
            limit_cents > 0 AND terms_days BETWEEN 7 AND 120 AND active IN (0,1) AND seller_org_id <> buyer_org_id)");

        DB::statement('ALTER TABLE orders ADD COLUMN due_date date NULL, ADD COLUMN paid_at timestamp(0) NULL');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payment_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_check
            CHECK (payment_method IN ('cod','mobile_money','credit'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_credit_due_check
            CHECK (payment_method <> 'credit' OR due_date IS NOT NULL)");
        DB::statement("CREATE INDEX idx_orders_credit_open ON orders (seller_org_id, buyer_org_id)
            WHERE payment_method = 'credit' AND paid_at IS NULL AND status <> 'cancelled'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_orders_credit_open');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_credit_due_check');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payment_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_check CHECK (payment_method IN ('cod','mobile_money'))");
        DB::statement('ALTER TABLE orders DROP COLUMN due_date, DROP COLUMN paid_at');
        Schema::dropIfExists('credit_lines');
    }
};
