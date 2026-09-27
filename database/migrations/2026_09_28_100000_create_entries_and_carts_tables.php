<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // copied from the category: single | series
            // Anonymous public code (e.g. E27-7K3QX9); never derived from user data.
            $table->string('code', 20)->unique();
            $table->string('title')->nullable();
            $table->text('statement')->nullable(); // series only
            $table->string('status', 20)->default('draft');
            $table->string('ai_declaration', 30)->default('none');
            $table->boolean('editing_declaration_accepted')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'edition_id', 'status']);
            $table->index(['category_id', 'status']);
        });

        Schema::create('entry_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            // An upload can be used in one entry only.
            $table->foreignUuid('upload_id')->unique()->constrained('uploads')->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('title')->nullable();
            $table->string('caption', 1000)->nullable();
            $table->string('location')->nullable();
            $table->date('taken_at')->nullable();
            $table->timestamps();

            $table->index(['entry_id', 'position']);
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('open');
            // 1 while open, NULL otherwise: the unique index allows one open cart per
            // user and edition (NULLs never collide) but any number of closed ones.
            $table->boolean('open_marker')->nullable()->default(true);
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'edition_id', 'open_marker']);
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cart_id', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('entry_images');
        Schema::dropIfExists('entries');
    }
};
