<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Delivery details on every order (address + phone).
 * Columns are nullable only because orders placed before this change have none; the API requires both on every
 * new order (OrderController::store). No CHECK constraint: it would also block status updates on those old orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->text('delivery_address')->nullable();
            $t->text('delivery_phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn(['delivery_address', 'delivery_phone']);
        });
    }
};
