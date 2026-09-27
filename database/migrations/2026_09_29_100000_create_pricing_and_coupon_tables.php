<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 20); // early_bird | regular | late
            // NULL = the default for every category without its own tier.
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('pricing_model', 50);
            // {"USD": {"first_entry": 2500, ...}, "BDT": {...}} in minor units
            $table->json('prices');
            $table->timestamps();

            // MySQL allows several NULL category_ids here; the admin form keeps
            // defaults unique per phase (see FeeTierController).
            $table->unique(['edition_id', 'phase', 'category_id']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained()->cascadeOnDelete();
            // Stored upper-case; lookups upper-case the input (case-insensitive).
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 20); // percent | fixed | free_entries
            $table->unsignedInteger('value'); // percent, minor units, or number of entries
            $table->char('currency', 3)->nullable(); // fixed only
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_user')->nullable()->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('min_entries')->default(0);
            $table->json('category_ids')->nullable();
            $table->json('country_codes')->nullable();
            $table->string('audience', 20)->default('anyone');
            $table->boolean('combinable_with_early_bird')->default(true);
            $table->boolean('is_active')->default(true);
            // Codes made together by the bulk generator share a batch id (CSV export).
            $table->string('batch', 40)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Orders arrive in Phase 11 (foreign key added there).
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('amount'); // discount given, minor units
            $table->char('currency', 3);
            $table->timestamps();

            $table->index(['coupon_id', 'user_id']);
        });

        // Holds a use of a coupon while a checkout is pending, so a limited coupon
        // cannot be over-used by parallel checkouts. Expired rows are ignored.
        Schema::create('coupon_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['coupon_id', 'cart_id']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->char('currency', 3)->nullable()->after('status');
            $table->string('coupon_code', 40)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn(['currency', 'coupon_code']);
        });
        Schema::dropIfExists('coupon_reservations');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('fee_tiers');
    }
};
