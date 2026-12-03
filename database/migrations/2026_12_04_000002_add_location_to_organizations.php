<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Where a business is (city + district), so buyers can find suppliers and pharmacies near them. Free text. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE organizations ADD COLUMN city text NULL, ADD COLUMN district text NULL');
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_location_check CHECK (
            (city IS NULL OR char_length(city) BETWEEN 2 AND 60) AND (district IS NULL OR char_length(district) BETWEEN 2 AND 60))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT organizations_location_check');
        DB::statement('ALTER TABLE organizations DROP COLUMN city, DROP COLUMN district');
    }
};
