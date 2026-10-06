<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the queries of the heaviest pages (Phase 20 review, EXPLAIN on the demo data;
 * notes in docs/security-review.md → "Performance"). Each was a full scan or a filesort over
 * a table that grows with every entrant, payment, email or logged action.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Finance reports: status IN (paid, partially_refunded, refunded) AND paid_at BETWEEN …
            $table->index('paid_at');
            // Admin dashboard: latest paid orders and revenue of the edition.
            $table->index(['edition_id', 'status', 'paid_at']);
        });

        Schema::table('refunds', function (Blueprint $table) {
            // Finance reports: succeeded refunds in a date range.
            $table->index(['status', 'processed_at']);
        });

        Schema::table('entries', function (Blueprint $table) {
            // Admin entries table and dashboard counts: an edition's entries by status, newest first.
            $table->index(['edition_id', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Dashboard sign-up chart and newest-photographers widget.
            $table->index('created_at');
        });

        Schema::table('activity_log', function (Blueprint $table) {
            // Dashboard "recent activity" (ORDER BY created_at) and the event filter list.
            $table->index('created_at');
            $table->index('event');
        });

        Schema::table('email_logs', function (Blueprint $table) {
            // Email log filter by template.
            $table->index('template_key');
        });
    }

    public function down(): void
    {
        $drop = function (string $table, string $index): void {
            if (Schema::hasIndex($table, $index)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index));
            }
        };

        $drop('email_logs', 'email_logs_template_key_index');
        $drop('activity_log', 'activity_log_event_index');
        $drop('activity_log', 'activity_log_created_at_index');
        $drop('users', 'users_created_at_index');
        $drop('refunds', 'refunds_status_processed_at_index');

        // MySQL drops the implicit foreign-key index on edition_id once a composite index
        // starting with edition_id exists; restore it before removing the composite.
        foreach (['entries' => 'entries_edition_id_status_index', 'orders' => 'orders_edition_id_status_paid_at_index'] as $table => $composite) {
            if (! Schema::hasIndex($table, "{$table}_edition_id_foreign")) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index('edition_id', "{$table}_edition_id_foreign"));
            }
            $drop($table, $composite);
        }

        $drop('orders', 'orders_paid_at_index');
    }
};
