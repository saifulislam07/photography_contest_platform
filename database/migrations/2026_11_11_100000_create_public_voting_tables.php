<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 22: People's Choice public voting. A round has a pool of entries (snapshot
 * when it opens); votes count only once confirmed by email. Voters are known by
 * salted hashes only — no plain email or IP address is ever stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_voting_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prize_id')->nullable()->constrained()->nullOnDelete(); // the People's Choice prize decided by this vote
            $table->json('name');
            $table->string('slug', 120)->unique();
            $table->json('description')->nullable();
            $table->string('pool', 20); // shortlisted | finalists | manual
            $table->string('status', 20)->default('draft'); // draft | open | closed
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->unsignedTinyInteger('votes_per_voter')->default(1); // per category
            $table->boolean('show_live_counts')->default(false);
            $table->boolean('show_photographers')->default(false); // before the edition's results are published
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('entrants_notified_at')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'opens_at']);
        });

        Schema::create('public_voting_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('public_voting_rounds')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('votes_count')->default(0); // confirmed, not voided (kept after votes are purged)
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['round_id', 'entry_id']);
            $table->index(['round_id', 'category_id', 'votes_count']);
        });

        Schema::create('public_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('public_voting_rounds')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            // HMAC-SHA256 with VOTING_HASH_KEY, scoped to the round: unlinkable across rounds.
            $table->char('email_hash', 64);
            $table->string('email_domain', 190);
            $table->char('ip_hash', 64);
            $table->char('subnet_hash', 64); // /24 (IPv4) or /48 (IPv6)
            $table->char('user_agent_hash', 64)->nullable(); // null: no user agent sent
            $table->char('confirm_ip_hash', 64)->nullable();
            $table->char('token_hash', 64)->nullable()->unique(); // sha256 of the emailed token; cleared on confirmation
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedTinyInteger('slot')->nullable(); // 1..votes_per_voter once confirmed
            $table->json('flags')->nullable();
            $table->timestamp('flagged_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            // One vote per email per entry; at most votes_per_voter confirmed votes per category.
            $table->unique(['round_id', 'entry_id', 'email_hash']);
            $table->unique(['round_id', 'category_id', 'email_hash', 'slot']);
            $table->index(['round_id', 'entry_id', 'confirmed_at']);
            $table->index(['round_id', 'ip_hash']);
            $table->index(['round_id', 'subnet_hash']);
            $table->index(['round_id', 'flagged_at']);
            $table->index('token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_votes');
        Schema::dropIfExists('public_voting_entries');
        Schema::dropIfExists('public_voting_rounds');
    }
};
