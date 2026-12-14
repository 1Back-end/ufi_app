<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assureurs', function (Blueprint $table) {
            if (Schema::hasColumn('assureurs', 'taux_retenu')) {
                $table->string('taux_retenu')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('assureurs', function (Blueprint $table) {
            if (Schema::hasColumn('assureurs', 'taux_retenu')) {
                $table->string('taux_retenu')->nullable(false)->change();
            }
        });
    }
};
