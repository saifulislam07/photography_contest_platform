<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One judge's verdict on one entry in one round.
        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('judging_rounds')->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            // score: the scale value; yes_no: 1 / 0; rank: position (1 = best). Null = not scored yet.
            $table->smallInteger('value')->nullable();
            $table->text('comment')->nullable();
            $table->boolean('flagged')->default(false); // for the chair's review
            // Client clock (ms) of the change: an older offline retry never overwrites a newer save.
            $table->unsignedBigInteger('client_revision')->nullable();
            $table->timestamps();

            $table->unique(['round_id', 'judge_id', 'entry_id']);
            $table->index(['round_id', 'flagged']);
        });

        // Judge API usage per day (counts only — individual image views are not logged).
        Schema::create('judge_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('judging_rounds')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedInteger('scores_saved')->default(0);
            $table->timestamps();

            $table->unique(['judge_id', 'round_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_activity');
        Schema::dropIfExists('scores');
    }
};
