
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artist_social_visibility_subscriptions', function (Blueprint $table) {
            $table->string('status')->default('pending')->after('duration_months');

            $table->unique('reference', 'social_visibility_reference_unique');

            $table->unique(
                'provider_transaction_id',
                'social_visibility_transaction_unique'
            );

            $table->index(
                ['artist_profile_id', 'status'],
                'social_visibility_profile_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('artist_social_visibility_subscriptions', function (Blueprint $table) {
            $table->dropIndex('social_visibility_profile_status_idx');
            $table->dropUnique('social_visibility_reference_unique');
            $table->dropUnique('social_visibility_transaction_unique');
            $table->dropColumn('status');
        });
    }
};
