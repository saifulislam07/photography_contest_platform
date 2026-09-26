<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // ISO 3166-1 alpha-2. Nullable because Google sign-ups don't provide it;
            // Phase 9 requires it before creating entries.
            $table->char('country', 2)->nullable()->after('email')->index();
            // Plain acceptance flag; versioned acceptance arrives in Phase 7.
            $table->timestamp('terms_accepted_at')->nullable()->after('country');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['country', 'terms_accepted_at']);
        });
    }
};
