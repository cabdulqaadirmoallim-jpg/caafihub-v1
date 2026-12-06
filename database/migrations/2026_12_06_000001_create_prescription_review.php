<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pharmacist_authorizations', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users');
            $t->foreignId('org_id')->constrained('organizations');
            $t->foreignId('verified_by')->constrained('users');
            $t->string('license_reference', 160);
            $t->date('valid_until');
            $t->timestampTz('revoked_at')->nullable();
            $t->timestampTz('updated_at')->useCurrent();
        });
        Schema::create('prescription_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('buyer_user_id')->constrained('users');
            $t->foreignId('buyer_org_id')->constrained('organizations');
            $t->foreignId('seller_org_id')->constrained('organizations');
            $t->foreignId('listing_id')->constrained('listings');
            $t->bigInteger('requested_qty');
            $t->text('encrypted_document');
            $t->string('document_mime', 32);
            $t->string('status', 16)->default('pending');
            $t->foreignId('reviewed_by')->nullable()->constrained('users');
            $t->text('encrypted_reason')->nullable();
            $t->timestampTz('reviewed_at')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['seller_org_id', 'status']);
            $t->index('buyer_user_id');
        });
        DB::statement("ALTER TABLE prescription_requests ADD CONSTRAINT prescription_review_valid CHECK (requested_qty > 0 AND buyer_org_id <> seller_org_id AND ((status='pending' AND reviewed_by IS NULL AND reviewed_at IS NULL AND encrypted_reason IS NULL) OR (status IN ('approved','rejected') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND encrypted_reason IS NOT NULL)))");
    }

    public function down(): void
    {
        if (DB::table('prescription_requests')->exists() || DB::table('pharmacist_authorizations')->exists()) {
            throw new RuntimeException('Cannot discard prescription or pharmacist records');
        }
        Schema::dropIfExists('prescription_requests');
        Schema::dropIfExists('pharmacist_authorizations');
    }
};
