<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->json('name'); // translatable
            $table->string('slug');
            $table->string('type', 20); // single | series
            $table->json('description')->nullable(); // translatable, sanitized HTML
            $table->json('rules')->nullable(); // translatable, sanitized HTML
            $table->unsignedSmallInteger('max_entries_per_user');
            $table->unsignedTinyInteger('series_min_images')->nullable();
            $table->unsignedTinyInteger('series_max_images')->nullable();
            $table->json('allowed_mimes');
            $table->unsignedInteger('min_long_edge_px');
            $table->unsignedInteger('max_long_edge_px')->nullable();
            $table->unsignedSmallInteger('max_file_mb');
            $table->string('color_mode', 20)->default('any');
            $table->boolean('allows_ai_assisted')->default(false);
            $table->boolean('is_youth')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['edition_id', 'slug']);
            $table->index(['edition_id', 'is_active', 'sort_order']);
        });

        Schema::create('prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            // null = overall / grand prize
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('title'); // translatable
            $table->unsignedSmallInteger('rank');
            $table->unsignedBigInteger('cash_amount')->nullable(); // minor units
            $table->char('currency', 3)->nullable();
            $table->json('description')->nullable(); // translatable, sanitized HTML
            // Phase 19 adds the foreign key to sponsors.
            $table->unsignedBigInteger('sponsor_id')->nullable()->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['edition_id', 'category_id', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prizes');
        Schema::dropIfExists('categories');
    }
};
