<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 18: results (embargoed until published), awards, certificates and prize payouts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('editions', function (Blueprint $table) {
            // Scheduled publication (UTC); results stay embargoed until results_published_at is set.
            $table->timestamp('results_publish_at')->nullable()->after('forced_reason');
            $table->timestamp('results_published_at')->nullable()->after('results_publish_at');
            $table->foreignId('results_published_by')->nullable()->after('results_published_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('entry_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 20); // ResultStage (after overrides)
            $table->string('computed_stage', 20); // from the rounds reached and awards
            $table->unsignedSmallInteger('rank')->nullable();
            $table->decimal('score', 12, 4)->nullable(); // final score in the last round reached
            $table->string('override_reason', 500)->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overridden_at')->nullable();
            $table->timestamp('notified_at')->nullable(); // personal results email queued
            $table->timestamps();

            $table->index(['edition_id', 'stage']);
        });

        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prize_id')->unique()->constrained()->cascadeOnDelete(); // a prize goes to one entry
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->string('level', 20)->default('winner'); // winner | honorable_mention
            $table->json('citation')->nullable(); // translatable jury statement
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('entry_id');
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // CertificateType
            $table->string('heading', 120);
            $table->text('body');
            $table->string('orientation', 10)->default('landscape');
            $table->string('font', 20)->default('serif');
            $table->char('text_color', 7)->default('#1a1a1a');
            $table->char('accent_color', 7)->default('#9a1b1b');
            $table->string('background_path')->nullable(); // public disk
            $table->json('layout')->nullable(); // positions in mm
            $table->json('signatures')->nullable(); // [{name, title, image_path}]
            $table->timestamps();

            $table->unique(['edition_id', 'type']);
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('code', 16)->unique();
            // Snapshot shown on the public verification page.
            $table->string('recipient_name');
            $table->string('entry_title')->nullable();
            $table->string('award_title')->nullable();
            $table->string('disk', 40);
            $table->string('pdf_path')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['entry_id', 'type']);
        });

        Schema::create('prize_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('award_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20)->nullable(); // PayoutMethod
            $table->text('details')->nullable(); // encrypted JSON
            $table->unsignedBigInteger('amount'); // minor units
            $table->char('currency', 3);
            $table->string('status', 20)->default('awaiting_details');
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('details_submitted_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_payouts');
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('certificate_templates');
        Schema::dropIfExists('awards');
        Schema::dropIfExists('entry_results');

        Schema::table('editions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('results_published_by');
            $table->dropColumn(['results_publish_at', 'results_published_at']);
        });
    }
};
