<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable()->after('remember_token');
            $table->string('blocked_reason', 500)->nullable()->after('blocked_at');
        });

        Schema::table('entries', function (Blueprint $table) {
            // rejection_reason (existing) holds the reason of the latest reject/disqualify.
            $table->timestamp('moderated_at')->nullable()->after('rejection_reason');
            $table->foreignId('moderated_by')->nullable()->after('moderated_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('upload_duplicates', function (Blueprint $table) {
            $table->string('review_outcome', 20)->nullable()->after('reviewed_at'); // not_duplicate | actioned
            $table->foreignId('reviewed_by')->nullable()->after('review_outcome')->constrained('users')->nullOnDelete();
            $table->index(['reviewed_at']);
        });

        // Report and entry exports, generated on the queue.
        Schema::create('exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('format', 10);
            $table->json('filters')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('disk', 30)->nullable();
            $table->string('path')->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');

        Schema::table('upload_duplicates', function (Blueprint $table) {
            $table->dropIndex(['reviewed_at']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn('review_outcome');
        });

        Schema::table('entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn('moderated_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['blocked_at', 'blocked_reason']);
        });
    }
};
