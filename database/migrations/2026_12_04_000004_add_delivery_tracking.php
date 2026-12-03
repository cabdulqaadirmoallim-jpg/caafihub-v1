<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Delivery tracking: who is bringing the order (driver name + phone) and when each step happened.
 * order_events is append-only: one row per status change and per driver assignment.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN driver_name text NULL, ADD COLUMN driver_phone text NULL');
        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $t->text('kind');                                   // placed | confirmed | shipped | delivered | cancelled | driver
            $t->foreignId('actor_org_id')->nullable()->constrained('organizations');
            $t->text('note')->nullable();                       // driver: "name · phone"
            $t->timestamp('created_at', 0)->default(DB::raw("(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')"));
            $t->index(['order_id', 'id'], 'idx_order_events_order');
        });
        DB::statement("ALTER TABLE order_events ADD CONSTRAINT order_events_kind_check
            CHECK (kind IN ('placed','confirmed','shipped','delivered','cancelled','driver'))");
        // existing orders: we know when they were placed, not when later steps happened
        DB::statement("INSERT INTO order_events(order_id, kind, actor_org_id, created_at)
            SELECT id, 'placed', buyer_org_id, created_at FROM orders");
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        DB::statement('ALTER TABLE orders DROP COLUMN driver_name, DROP COLUMN driver_phone');
    }
};
