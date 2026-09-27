<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1:1 photographer profile. Country stays on users (set at registration).
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name')->nullable();
            $table->string('city', 120)->nullable();
            $table->text('bio')->nullable(); // plain text
            $table->string('website')->nullable();
            $table->string('instagram', 60)->nullable(); // handle without @
            $table->date('date_of_birth')->nullable(); // needed for youth / age rules (Phase 14)
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable()->after('terms_accepted_at');
        });

        // Versioned legal texts. A published version is immutable.
        Schema::create('terms_versions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // terms | privacy | rules
            $table->string('version', 30);
            $table->json('body'); // translatable, sanitized HTML
            $table->json('summary')->nullable(); // translatable "what changed"
            $table->boolean('requires_reacceptance')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'version']);
            $table->index(['type', 'published_at']);
        });

        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terms_version_id')->constrained()->restrictOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();

            $table->unique(['user_id', 'terms_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_acceptances');
        Schema::dropIfExists('terms_versions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_preferences'));
        Schema::dropIfExists('profiles');
    }
};
