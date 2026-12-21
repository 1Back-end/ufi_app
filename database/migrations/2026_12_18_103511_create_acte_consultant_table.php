<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acte_consultant', function (Blueprint $table) {
            $table->id();

            $table->foreignId('acte_id')
                ->constrained('actes')
                ->cascadeOnDelete();

            $table->foreignId('consultant_id')
                ->constrained('consultants')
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

            $table->unique(['acte_id', 'consultant_id'], 'acte_consultant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acte_consultant');
    }
};
