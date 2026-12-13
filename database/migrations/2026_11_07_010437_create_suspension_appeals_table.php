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
        Schema::create('suspension_appeals', function (Blueprint $table) {
            $table->id();

            // The suspended label submitting the appeal.
            $table->foreignId('label_user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Preserve the original reason for suspension.
            $table->text('suspension_reason')->nullable();

            // Label's explanation and appeal.
            $table->text('appeal_message');

            // Optional supporting evidence.
            $table->string('evidence_url', 2048)->nullable();

            // Appeal review status.
            $table->enum('status', [
                'pending',
                'reviewing',
                'more_information_required',
                'approved',
                'rejected',
            ])->default('pending');

            // Administrator's response.
            $table->text('admin_notes')->nullable();

            // Administrator who reviewed the appeal.
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            // Improve filtering and retrieval.
            $table->index(['label_user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suspension_appeals');
    }
};
