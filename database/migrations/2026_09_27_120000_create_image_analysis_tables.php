<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One perceptual hash per processed upload, for duplicate search within an edition.
        Schema::create('image_hashes', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('upload_id')->unique()->constrained('uploads')->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('phash'); // 64-bit dHash
            $table->char('sha256', 64);
            $table->timestamps();

            $table->index(['edition_id', 'sha256']);
        });

        // Flags only — admins decide in Phase 13.
        Schema::create('upload_duplicates', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('upload_id')->constrained('uploads')->cascadeOnDelete();
            $table->foreignUuid('matched_upload_id')->constrained('uploads')->cascadeOnDelete();
            $table->unsignedTinyInteger('distance'); // Hamming distance; 0 with identical sha256 = exact copy
            $table->boolean('exact')->default(false);
            $table->boolean('same_user');
            $table->timestamp('reviewed_at')->nullable(); // Phase 13
            $table->timestamps();

            $table->unique(['upload_id', 'matched_upload_id']);
            $table->index(['matched_upload_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_duplicates');
        Schema::dropIfExists('image_hashes');
    }
};
