<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bilans_patients', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('titre')->nullable();
            $table->text('description');
            $table->foreignId('appointments_id')
                ->constrained('appointments')
                ->cascadeOnDelete();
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

            $table->index(['appointments_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bilans_patients');
    }
};
