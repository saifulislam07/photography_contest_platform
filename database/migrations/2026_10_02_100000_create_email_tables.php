<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('category', 20);
            $table->json('subject');
            $table->json('body');
            $table->text('description')->nullable();
            $table->json('available_variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('template_key', 80)->nullable();
            $table->string('category', 20)->nullable();
            $table->string('subject')->nullable();
            $table->string('status', 20);
            $table->string('provider_message_id')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('email');
            $table->index('provider_message_id');
            $table->index(['status', 'created_at']);
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 20);
            $table->string('provider', 20)->nullable();
            $table->string('details')->nullable();
            $table->timestamps();
        });

        // One row per reminder actually sent; the unique index makes sending at most once.
        Schema::create('reminder_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('key', 120);
            $table->timestamp('sent_at');

            $table->unique(['email', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_sends');
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
    }
};
