<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 24: newsletter campaigns, referrals, ambassadors and share cards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120); // internal
            $table->string('subject', 255);
            $table->text('body'); // Markdown, same syntax as email templates
            $table->string('segment', 30);
            $table->json('segment_options')->nullable(); // countries, categories, editions
            $table->string('status', 20)->default('draft'); // draft | scheduled | sending | sent | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('recipients')->default(0); // queued after opt-outs and suppression
            $table->unsignedInteger('unsubscribes')->default(0); // via this campaign's link
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('campaign_id')->nullable()->after('template_key')->constrained()->nullOnDelete();
        });

        // A personal coupon only its owner can use (referral discounts and rewards).
        Schema::table('coupons', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('edition_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
            // HMAC hashes, only to spot self-referrals; never the address itself.
            $table->char('signup_ip_hash', 64)->nullable();
            $table->char('last_login_ip_hash', 64)->nullable();
        });

        Schema::create('ambassadors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 40)->unique();
            $table->string('headline', 160)->nullable();
            $table->text('quote')->nullable();
            $table->string('photo_path')->nullable(); // public disk
            $table->unsignedTinyInteger('discount_percent')->nullable(); // for people signing up through the page
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('ambassador_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('edition_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending | rewarded | blocked
            $table->string('blocked_reason', 40)->nullable();
            $table->foreignId('discount_coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->foreignId('reward_coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->foreignId('paid_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status']);
            $table->index(['ambassador_id', 'paid_at']);
        });

        Schema::create('share_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // entered | shortlisted | winner
            $table->string('format', 20); // square (1080×1080) | landscape (1200×630)
            $table->string('path'); // public disk, unguessable
            $table->timestamps();

            $table->unique(['entry_id', 'type', 'format']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_cards');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('ambassadors');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'signup_ip_hash', 'last_login_ip_hash']);
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
        });

        Schema::dropIfExists('campaigns');
    }
};
