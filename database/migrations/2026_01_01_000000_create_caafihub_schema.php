<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * CaafiHub V1 schema (PostgreSQL) — direct port of schema.sql.
 * Principle unchanged: every account is an ORGANIZATION; what it may buy/sell is decided
 * by trade_relationships (data), not by hardcoded roles.
 *
 * Notes on the port:
 *  - 0/1 flag columns stay smallint + CHECK so the JSON API still returns 0/1 (not true/false).
 *  - created_at defaults to UTC, like SQLite's CURRENT_TIMESTAMP.
 */
return new class extends Migration
{
    private const UTC_NOW = "(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')";

    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->text('name');
            $t->text('org_type');
            $t->text('status')->default('pending');
            $t->text('license_no')->nullable()->unique(); // required for non-customers (app-level)
            $t->timestamp('created_at', 0)->default(DB::raw(self::UTC_NOW));
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_org_type_check
            CHECK (org_type IN ('customer','retailer','wholesaler','distributor','manufacturer'))");
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check
            CHECK (status IN ('pending','verified','suspended'))");

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->nullable()->constrained('organizations'); // NULL only for platform admins
            $t->text('name');
            $t->text('email')->unique();
            $t->text('password_hash');
            $t->text('role')->default('owner');
            $t->timestamp('created_at', 0)->default(DB::raw(self::UTC_NOW));
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check
            CHECK (role IN ('owner','staff','admin'))");

        // Who may buy from whom: seller_type -> buyer_type.
        Schema::create('trade_relationships', function (Blueprint $t) {
            $t->text('seller_type');
            $t->text('buyer_type');
            $t->smallInteger('enabled')->default(0);
            $t->primary(['seller_type', 'buyer_type']);
        });
        DB::statement("ALTER TABLE trade_relationships ADD CONSTRAINT trade_relationships_enabled_check
            CHECK (enabled IN (0,1))");

        Schema::create('medicines', function (Blueprint $t) {
            $t->id();
            $t->text('name');
            $t->text('generic_name')->nullable();
            $t->text('form')->nullable();      // tablet, syrup, injection ...
            $t->text('strength')->nullable();  // e.g. 500mg
            $t->smallInteger('requires_prescription')->default(0);
            $t->unique(['name', 'strength', 'form']);
        });
        DB::statement("ALTER TABLE medicines ADD CONSTRAINT medicines_rx_check
            CHECK (requires_prescription IN (0,1))");

        Schema::create('listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seller_org_id')->constrained('organizations');
            $t->foreignId('medicine_id')->constrained('medicines');
            $t->bigInteger('unit_price_cents');
            $t->bigInteger('min_order_qty')->default(1);
            $t->smallInteger('active')->default(1);
            $t->unique(['seller_org_id', 'medicine_id']);
        });
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_price_check CHECK (unit_price_cents > 0)");
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_moq_check CHECK (min_order_qty >= 1)");

        // Stock is tracked per batch with expiry (FEFO allocation).
        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('listing_id')->constrained('listings');
            $t->text('batch_no');
            $t->date('expiry_date');
            $t->bigInteger('qty_on_hand');
            $t->unique(['listing_id', 'batch_no']);
            $t->index(['listing_id', 'expiry_date'], 'idx_batches_listing');
        });
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batches_qty_check CHECK (qty_on_hand >= 0)");

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('buyer_org_id')->constrained('organizations');
            $t->foreignId('seller_org_id')->constrained('organizations');
            $t->text('status')->default('placed');
            $t->text('payment_method')->default('cod');
            $t->bigInteger('total_cents');
            $t->timestamp('created_at', 0)->default(DB::raw(self::UTC_NOW));
            $t->index('buyer_org_id', 'idx_orders_buyer');
            $t->index('seller_org_id', 'idx_orders_seller');
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check
            CHECK (status IN ('placed','confirmed','shipped','delivered','cancelled'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_check
            CHECK (payment_method IN ('cod','mobile_money'))");

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders');
            $t->foreignId('listing_id')->constrained('listings');
            $t->foreignId('batch_id')->constrained('batches');
            $t->bigInteger('qty');
            $t->bigInteger('unit_price_cents');
        });
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_qty_check CHECK (qty > 0)");

        // Default trade map. insertOrIgnore => ON CONFLICT DO NOTHING (admin changes survive).
        DB::table('trade_relationships')->insertOrIgnore([
            // V1 (enabled)
            ['seller_type' => 'wholesaler',   'buyer_type' => 'retailer',    'enabled' => 1],
            ['seller_type' => 'distributor',  'buyer_type' => 'retailer',    'enabled' => 1],
            ['seller_type' => 'retailer',     'buyer_type' => 'customer',    'enabled' => 1],
            // V2 (architecture ready, switched off)
            ['seller_type' => 'distributor',  'buyer_type' => 'wholesaler',  'enabled' => 0],
            ['seller_type' => 'manufacturer', 'buyer_type' => 'distributor', 'enabled' => 0],
            ['seller_type' => 'manufacturer', 'buyer_type' => 'wholesaler',  'enabled' => 0],
        ]);
    }

    public function down(): void
    {
        foreach (['order_items', 'orders', 'batches', 'listings', 'medicines',
                  'trade_relationships', 'users', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
