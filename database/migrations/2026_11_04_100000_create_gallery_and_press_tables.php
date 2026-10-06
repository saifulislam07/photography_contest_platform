<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 21: winners gallery and press area.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The photographer decides whether their name, country and bio appear in the
        // public gallery and press materials. On by default (explained on the profile page).
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('show_in_gallery')->default(true)->after('phone');
        });

        // Free tags on news posts; "press" marks press releases for the press page.
        Schema::table('posts', function (Blueprint $table) {
            $table->json('tags')->nullable()->after('meta_description');
        });

        Schema::create('press_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->nullable()->constrained()->nullOnDelete(); // null = not tied to one edition
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('credit_line', 300)->nullable();
            $table->string('license_note', 500)->nullable();
            $table->string('disk', 50);
            $table->string('path'); // private; downloads only through signed links
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('preview_path')->nullable(); // small public preview for images
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'sort_order']);
        });

        Schema::create('press_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('outlet', 160);
            $table->string('email');
            $table->string('website')->nullable();
            $table->string('message', 1000)->nullable();
            $table->string('status', 20)->default('pending'); // PressRequestStatus
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->unsignedInteger('downloads_count')->default(0);
            $table->timestamp('last_download_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('press_requests');
        Schema::dropIfExists('press_assets');

        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('tags'));
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('show_in_gallery'));
    }
};
