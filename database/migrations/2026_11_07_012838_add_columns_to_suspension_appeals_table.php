<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suspension_appeals', function (Blueprint $table) {
            $table->foreignId('label_user_id')
                ->after('id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->text('suspension_reason')->nullable()->after('label_user_id');

            $table->text('appeal_message')->after('suspension_reason');

            $table->string('evidence_url', 2048)->nullable();

            $table->enum('status', [
                'pending',
                'reviewing',
                'more_information_required',
                'approved',
                'rejected',
            ])->default('pending');

            $table->text('admin_notes')->nullable();

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable();

            $table->index(['label_user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('suspension_appeals', function (Blueprint $table) {
            $table->dropForeign(['label_user_id']);
            $table->dropForeign(['reviewed_by']);

            $table->dropIndex(['label_user_id', 'status']);
            $table->dropIndex(['status', 'created_at']);

            $table->dropColumn([
                'label_user_id',
                'suspension_reason',
                'appeal_message',
                'evidence_url',
                'status',
                'admin_notes',
                'reviewed_by',
                'reviewed_at',
            ]);
        });
    }
};
