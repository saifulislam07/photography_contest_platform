<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set when a deletion request kept the account for its financial/results records.
            $table->timestamp('anonymized_at')->nullable()->after('blocked_reason');
        });

        Schema::table('uploads', function (Blueprint $table) {
            // Retention: the original file was deleted; derivatives stay.
            $table->timestamp('original_purged_at')->nullable()->after('attached_at');
        });

        // Data exports and account deletions requested by users.
        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // export | deletion
            $table->string('status', 20); // pending | processing | ready | scheduled | cancelled | completed | failed
            $table->string('outcome', 20)->nullable(); // deletion: deleted | anonymized
            $table->timestamp('scheduled_for')->nullable();
            $table->string('disk', 30)->nullable();
            $table->string('path')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index(['status', 'scheduled_for']);
        });

        // A parent's or guardian's consent for an entrant under 18, per edition.
        Schema::create('guardian_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('guardian_name');
            $table->string('guardian_email');
            $table->char('token', 64)->unique(); // sha256 of the emailed token
            $table->string('requested_ip', 45)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->string('confirmed_ip', 45)->nullable();
            $table->string('confirmed_user_agent', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'edition_id']);
        });

        // Proof of cookie choices (the cookie itself is what the site reads).
        Schema::create('cookie_consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('consent_id')->index();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('categories');
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cookie_consents');
        Schema::dropIfExists('guardian_consents');
        Schema::dropIfExists('privacy_requests');

        Schema::table('uploads', fn (Blueprint $table) => $table->dropColumn('original_purged_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('anonymized_at'));
    }
};
