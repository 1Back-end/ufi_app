<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->string('motif_contentieux', 255)->nullable();
            $table->timestamp('motif_contentieux_at')->nullable();
            $table->foreignId('motif_contentieux_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['motif_contentieux_by']);
            $table->dropColumn([
                'motif_contentieux',
                'motif_contentieux_at',
                'motif_contentieux_by',
            ]);
        });
    }
};
