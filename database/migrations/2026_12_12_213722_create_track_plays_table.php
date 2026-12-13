
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('track_plays', function (Blueprint $table) {
            $table->id();

            $table->foreignId('track_id')
                ->constrained('tracks')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->timestamp('played_at');

            $table->timestamps();

            $table->index(
                ['track_id', 'user_id', 'played_at'],
                'track_plays_lookup_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('track_plays');
    }
};
