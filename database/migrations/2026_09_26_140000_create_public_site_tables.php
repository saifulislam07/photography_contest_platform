<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Public jury profiles (not judge logins — Phase 15 links judges to these).
        Schema::create('jury_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->char('country', 2)->nullable();
            $table->json('title')->nullable(); // translatable, e.g. "Documentary photographer"
            $table->json('bio')->nullable(); // translatable, sanitized HTML
            $table->string('website')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['edition_id', 'is_published', 'sort_order']);
        });

        // "Tell me when entries open" — double opt-in.
        Schema::create('notify_requests', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('locale', 10);
            $table->string('source', 50)->nullable(); // where the form was, e.g. "home"
            $table->string('token', 64)->unique(); // sha256 of the emailed token
            $table->timestamp('confirmed_at')->nullable()->index();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('locale', 10);
            $table->string('source', 50)->nullable();
            $table->string('token', 64)->unique(); // sha256 of the emailed token (confirm + unsubscribe)
            $table->timestamp('confirmed_at')->nullable()->index();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('subject');
            $table->text('message');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('handled_at')->nullable()->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('notify_requests');
        Schema::dropIfExists('jury_members');
    }
};
