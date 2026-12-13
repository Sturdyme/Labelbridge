<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('label_reports', function (Blueprint $table) {

            $table->foreignId('reporter_id')
                ->after('id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('label_user_id')
                ->after('reporter_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('reason');

            $table->text('description');

            $table->string('evidence_url', 2048)->nullable();

            $table->string('status')->default('pending');

            $table->text('admin_notes')->nullable();

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable();

            $table->index(
                ['label_user_id', 'status'],
                'label_reports_label_status_index'
            );

            $table->index(
                ['reporter_id', 'created_at'],
                'label_reports_reporter_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('label_reports', function (Blueprint $table) {

            $table->dropIndex('label_reports_label_status_index');

            $table->dropIndex('label_reports_reporter_created_index');

            $table->dropConstrainedForeignId('reporter_id');

            $table->dropConstrainedForeignId('label_user_id');

            $table->dropConstrainedForeignId('reviewed_by');

            $table->dropColumn([
                'reason',
                'description',
                'evidence_url',
                'status',
                'admin_notes',
                'reviewed_at',
            ]);
        });
    }
};
