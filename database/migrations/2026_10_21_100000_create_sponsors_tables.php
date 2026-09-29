<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 19: sponsors, their tiers and placements per edition, and aggregated
 * exposure counts (no personal data).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->json('description')->nullable(); // translatable
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->timestamps();
        });

        Schema::create('sponsor_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('rank')->default(1); // 1 = top tier
            $table->json('benefits')->nullable(); // translatable
            $table->timestamps();

            $table->index(['edition_id', 'rank']);
        });

        Schema::create('edition_sponsor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tier_id')->nullable()->constrained('sponsor_tiers')->nullOnDelete();
            $table->json('placements')->nullable(); // SponsorPlacement values
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['edition_id', 'sponsor_id']);
        });

        Schema::create('sponsor_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('placement', 30);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();

            $table->unique(['sponsor_id', 'edition_id', 'date', 'placement'], 'sponsor_stats_unique');
        });

        // Sponsor awards: prizes.sponsor_id (Phase 4) now points at sponsors.
        DB::table('prizes')->whereNotNull('sponsor_id')->update(['sponsor_id' => null]);
        Schema::table('prizes', function (Blueprint $table) {
            $table->foreign('sponsor_id')->references('id')->on('sponsors')->nullOnDelete();
        });

        // A sponsor-viewer login belongs to one sponsor.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('sponsor_id')->nullable()->after('country')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sponsor_id');
        });
        Schema::table('prizes', function (Blueprint $table) {
            $table->dropForeign(['sponsor_id']);
        });
        Schema::dropIfExists('sponsor_stats');
        Schema::dropIfExists('edition_sponsor');
        Schema::dropIfExists('sponsor_tiers');
        Schema::dropIfExists('sponsors');
    }
};
