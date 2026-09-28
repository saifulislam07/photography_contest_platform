<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A user judging one edition (the public profile is optional).
        Schema::create('judges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jury_member_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_chair')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('invited_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'edition_id']);
        });

        Schema::create('judging_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete(); // null = all categories
            $table->string('name');
            $table->string('stage', 20); // screening | longlist | shortlist | final
            $table->unsignedSmallInteger('sequence');
            $table->string('method', 20); // score | yes_no | rank
            $table->unsignedSmallInteger('scale_min')->default(1);
            $table->unsignedSmallInteger('scale_max')->default(10);
            $table->unsignedSmallInteger('judges_per_entry')->nullable(); // null = every judge sees every entry
            $table->boolean('show_titles')->default(true);
            $table->boolean('show_captions')->default(false);
            $table->boolean('show_series_statement')->default(true);
            $table->string('advance_rule', 20)->default('manual'); // top_n | top_percent | min_score | manual
            $table->decimal('advance_value', 8, 2)->nullable();
            $table->string('status', 20)->default('draft'); // draft | open | closed | finalized
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->unsignedInteger('seed'); // makes assignment generation repeatable
            $table->timestamp('assignments_generated_at')->nullable();
            $table->timestamps();

            $table->index(['edition_id', 'category_id', 'sequence']);
        });

        Schema::create('round_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('judging_rounds')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advanced_from_round_id')->nullable()->constrained('judging_rounds')->nullOnDelete();
            // Set by advancement (Phase 17): the entry goes on to the next round.
            $table->timestamp('advanced_at')->nullable();
            $table->timestamps();

            $table->unique(['round_id', 'entry_id']);
        });

        Schema::create('round_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('judging_rounds')->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['round_id', 'judge_id', 'entry_id']);
            $table->index(['round_id', 'entry_id']);
        });

        Schema::create('conflicts_of_interest', function (Blueprint $table) {
            $table->id();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // every entry of this entrant
            $table->foreignId('entry_id')->nullable()->constrained()->cascadeOnDelete(); // or just this entry
            $table->string('reason', 500);
            $table->string('declared_by', 10); // judge | admin
            $table->foreignId('declared_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['judge_id', 'edition_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conflicts_of_interest');
        Schema::dropIfExists('round_assignments');
        Schema::dropIfExists('round_entries');
        Schema::dropIfExists('judging_rounds');
        Schema::dropIfExists('judges');
    }
};
