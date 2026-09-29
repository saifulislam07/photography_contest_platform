<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('judging_rounds', function (Blueprint $table) {
            // How scores combine (score method): mean | sum | trimmed_mean; optional per-judge z-scores.
            $table->string('aggregation', 20)->default('mean')->after('scale_max');
            $table->boolean('normalize_scores')->default(false)->after('aggregation');
            $table->timestamp('advanced_at')->nullable()->after('assignments_generated_at');
        });

        Schema::table('round_entries', function (Blueprint $table) {
            // Admin override of the cut line: include | exclude, with the reason.
            $table->string('manual_decision', 10)->nullable()->after('advanced_at');
            $table->string('decision_reason', 500)->nullable()->after('manual_decision');
            $table->foreignId('decided_by')->nullable()->after('decision_reason')->constrained('users')->nullOnDelete();
            // Result of the round, stored when it advances.
            $table->decimal('final_score', 12, 4)->nullable()->after('decided_by');
            $table->unsignedInteger('final_rank')->nullable()->after('final_score');
        });

        Schema::create('verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->json('requested_items'); // original_file | raw_file | unedited_sequence | model_release | other
            $table->text('message')->nullable();
            $table->timestamp('due_at');
            $table->string('status', 20)->default('requested'); // requested | submitted | verified | failed | expired
            $table->text('user_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
        });

        Schema::table('uploads', function (Blueprint $table) {
            // entry: a competition image; verification: a file sent to prove an entry (RAW, release…).
            $table->string('purpose', 20)->default('entry')->after('category_id');
            $table->foreignId('verification_request_id')->nullable()->after('purpose')->constrained()->nullOnDelete();
        });

        Schema::create('appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->unique()->constrained()->cascadeOnDelete(); // one appeal per entry, ever
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending | upheld | rejected
            $table->text('decision')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appeals');

        Schema::table('uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verification_request_id');
            $table->dropColumn('purpose');
        });

        Schema::dropIfExists('verification_requests');

        Schema::table('round_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['manual_decision', 'decision_reason', 'final_score', 'final_rank']);
        });

        Schema::table('judging_rounds', function (Blueprint $table) {
            $table->dropColumn(['aggregation', 'normalize_scores', 'advanced_at']);
        });
    }
};
