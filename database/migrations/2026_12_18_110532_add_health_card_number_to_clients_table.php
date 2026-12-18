<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'health_card_number')) {
                $table->string('health_card_number', 100)
                    ->nullable()
                    ->unique()
                    ->after('email');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'health_card_number')) {
                $table->dropUnique(['health_card_number']);
                $table->dropColumn('health_card_number');
            }
        });
    }
};
