<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('year')->unique();
            $table->string('slug')->unique();
            $table->string('timezone', 64);
            $table->char('default_currency', 3);
            // Only one edition is active at a time — enforced by App\Actions\Editions\ActivateEdition.
            $table->boolean('is_active')->default(false)->index();
            // Cached effective phase, maintained by `editions:sync-phase`.
            $table->string('current_phase', 20)->default('draft');
            // Manual override by a contest manager; the scheduler never replaces it.
            $table->string('forced_phase', 20)->nullable();
            $table->foreignId('forced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('forced_at')->nullable();
            $table->string('forced_reason', 500)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('edition_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 20);
            $table->timestamp('starts_at'); // UTC
            $table->timestamps();

            $table->unique(['edition_id', 'phase']);
            $table->index(['edition_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edition_phases');
        Schema::dropIfExists('editions');
    }
};
