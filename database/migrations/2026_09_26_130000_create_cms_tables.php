<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->json('title'); // translatable
            $table->string('slug')->unique();
            $table->json('body')->nullable(); // translatable, sanitized HTML
            $table->string('template', 20)->default('default');
            $table->json('meta_title')->nullable(); // translatable
            $table->json('meta_description')->nullable(); // translatable
            $table->string('og_image')->nullable(); // path on the public disk
            $table->boolean('is_published')->default(false);
            $table->boolean('show_in_footer')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'show_in_footer', 'sort_order']);
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->json('title'); // translatable
            $table->string('slug')->unique();
            $table->json('excerpt')->nullable(); // translatable, plain text
            $table->json('body')->nullable(); // translatable, sanitized HTML
            $table->timestamp('published_at')->nullable()->index(); // null = draft, future = scheduled
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->json('question'); // translatable
            $table->json('answer'); // translatable, sanitized HTML
            $table->json('group')->nullable(); // translatable heading, e.g. "Payments"
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        // Images inserted through the rich text editor (medialibrary holder).
        Schema::create('content_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_images');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('pages');
    }
};
