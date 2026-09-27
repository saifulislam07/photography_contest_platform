<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 50);
            $table->string('path'); // object key of the original
            $table->string('original_name'); // shown to the owner only; never used in storage keys
            $table->string('declared_mime', 100);
            $table->unsignedBigInteger('declared_size');
            $table->string('status', 20)->default('pending');
            $table->string('s3_upload_id', 1024)->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->json('meta')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            // Set when an entry uses this upload (Phase 9); unattached uploads are cleaned up.
            $table->timestamp('attached_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['edition_id', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
