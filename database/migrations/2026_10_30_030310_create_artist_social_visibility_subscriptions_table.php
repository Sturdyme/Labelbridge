<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('artist_social_visibility_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_profile_id')
                ->constrained('artist_profiles')
                ->cascadeOnDelete();

            $table->string('reference')->unique();
            $table->unsignedBigInteger('amount_kobo');
            $table->unsignedSmallInteger('duration_months')->default(12);

            $table->string('provider_transaction_id')
                ->nullable()
                ->unique();

            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->index(
                ['artist_profile_id', 'status'],
                'social_visibility_profile_status_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artist_social_visibility_subscriptions');
    }
};
