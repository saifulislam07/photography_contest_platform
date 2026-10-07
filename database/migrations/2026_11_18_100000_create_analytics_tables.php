<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 23: aggregate tables for the analytics dashboard (built nightly by
 * `stats:build`, so dashboards never scan raw tables) and first-touch marketing
 * attribution of new accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Additive daily figures per edition, by dimension (total, country, category, coupon,
        // gateway, source, campaign). Days are in the edition's timezone. Money-bearing figures
        // (orders, paid entries, revenue, refunds) are on rows with a currency; registrations,
        // created entries and visitors on rows with currency ''.
        Schema::create('daily_edition_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('dimension', 20);
            $table->string('value', 100)->default('');
            $table->char('currency', 3)->default('');
            $table->unsignedInteger('registrations')->default(0);
            $table->unsignedInteger('visitors')->default(0);
            $table->unsignedInteger('entries_created')->default(0);
            $table->unsignedInteger('entries_paid')->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->unsignedBigInteger('revenue')->default(0); // minor units of `currency`
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedInteger('refunds')->default(0);
            $table->unsignedBigInteger('refunded')->default(0);

            $table->unique(['edition_id', 'dimension', 'value', 'currency', 'date'], 'daily_edition_stats_unique');
            $table->index(['edition_id', 'dimension', 'date']);
        });

        // Per-edition figures that cannot be added up from days (distinct users).
        Schema::create('edition_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('season_starts_on')->nullable();
            $table->date('deadline_on')->nullable();
            // Funnel of the accounts registered during the season.
            $table->unsignedInteger('funnel_registered')->default(0);
            $table->unsignedInteger('funnel_verified')->default(0);
            $table->unsignedInteger('funnel_drafted')->default(0);
            $table->unsignedInteger('funnel_carted')->default(0);
            $table->unsignedInteger('funnel_paid')->default(0);
            // Every entrant of the edition, new or returning.
            $table->unsignedInteger('entrants')->default(0);
            $table->unsignedInteger('paying_users')->default(0);
            $table->unsignedInteger('returning_users')->default(0);
            $table->unsignedInteger('entries_paid')->default(0);
            $table->unsignedInteger('entries_submitted')->default(0);
            $table->unsignedInteger('countries')->default(0);
            $table->unsignedInteger('visitors')->default(0);
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
        });

        // Unique visitors per day (site-wide), moved here nightly from the cache counter.
        Schema::create('daily_visitors', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->unsignedInteger('visitors')->default(0);
        });

        // Where an account came from (first visit), only with analytics consent.
        Schema::create('user_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 100);
            $table->string('medium', 100);
            $table->string('campaign', 100)->nullable();
            $table->string('term', 100)->nullable();
            $table->string('content', 100)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->string('landing_path', 255)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamps();

            $table->index(['source', 'campaign']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_attributions');
        Schema::dropIfExists('daily_visitors');
        Schema::dropIfExists('edition_stats');
        Schema::dropIfExists('daily_edition_stats');
    }
};
