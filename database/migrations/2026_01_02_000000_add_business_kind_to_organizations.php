<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Clinic support WITHOUT touching trade rules.
 * A clinic is a `retailer` organization (same trade map, same rules); `business_kind`
 * is a profile label used only by the UI ('pharmacy' | 'clinic'). NULL for other org types.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->text('business_kind')->nullable();
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_business_kind_check
            CHECK (business_kind IS NULL OR business_kind IN ('pharmacy','clinic'))");
        DB::statement("UPDATE organizations SET business_kind='pharmacy' WHERE org_type='retailer'");
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropColumn('business_kind'); // drops the CHECK with it
        });
    }
};
