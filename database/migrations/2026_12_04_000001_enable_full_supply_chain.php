<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * One ecosystem: switch on the supply-chain links that were built but off in V1.
 *   manufacturer -> distributor, manufacturer -> wholesaler, distributor -> wholesaler
 * (wholesaler/distributor -> retailer and retailer -> customer were already on.)
 * Admins can still switch any link off again from the admin screen.
 */
return new class extends Migration
{
    private const LINKS = [['manufacturer', 'distributor'], ['manufacturer', 'wholesaler'], ['distributor', 'wholesaler']];

    public function up(): void
    {
        foreach (self::LINKS as [$s, $b]) {
            DB::statement(
                'INSERT INTO trade_relationships(seller_type, buyer_type, enabled) VALUES (?,?,1) '
                . 'ON CONFLICT (seller_type, buyer_type) DO UPDATE SET enabled=1',
                [$s, $b]
            );
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as [$s, $b]) {
            DB::update('UPDATE trade_relationships SET enabled=0 WHERE seller_type=? AND buyer_type=?', [$s, $b]);
        }
    }
};
