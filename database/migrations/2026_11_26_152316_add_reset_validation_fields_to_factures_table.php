<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->string('reset_validation_motif', 255)->nullable();
            $table->timestamp('reset_validation_at')->nullable();
            $table->foreignId('reset_validation_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['reset_validation_by']);
            $table->dropColumn([
                'reset_validation_motif',
                'reset_validation_at',
                'reset_validation_by',
            ]);
        });
    }
};
