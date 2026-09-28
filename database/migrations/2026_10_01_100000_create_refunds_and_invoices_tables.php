<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount'); // minor units
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending'); // pending | succeeded | failed
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gateway_refund_id', 100)->nullable();
            $table->json('raw_response')->nullable(); // secrets redacted
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });

        // Gap-free numbers per document type and year (INV-2026-000001, CN-2026-000001),
        // taken under a row lock inside the transaction that creates the document.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('prefix', 20)->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('type', 20); // invoice | credit_note
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('disk', 30)->default('local');
            $table->string('path')->nullable(); // PDF, generated on the queue
            $table->timestamp('issued_at');
            $table->timestamps();

            // One invoice per order; credit notes are unique per refund.
            $table->index(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('refunds');
    }
};
