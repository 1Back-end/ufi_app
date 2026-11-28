<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->foreignId('special_regulation_id')
                ->nullable()
                ->after('regulated_at')
                ->constrained('special_regulations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['special_regulation_id']);
            $table->dropColumn('special_regulation_id');
        });
    }
};
