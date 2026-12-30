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
        Schema::table('lot_produits', function (Blueprint $table) {
            $table->foreignId('manufacturer_id')
                ->nullable()
                ->constrained('product_manufacturers')
                ->nullOnDelete();

            $table->unsignedInteger('patient_count')->nullable();
            $table->text('notes')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lot_produits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manufacturer_id');
            $table->dropColumn(['patient_count', 'notes']);
        });
    }
};
