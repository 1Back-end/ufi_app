<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestation_cancellation_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('centre_id')
                ->nullable()
                ->constrained('centres')
                ->nullOnDelete();
            $table->unsignedInteger('cancel_count')->default(0);
            $table->timestamp('last_cancelled_at')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'centre_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prestation_cancellation_counts');
    }
};
