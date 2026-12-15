<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assureurs', function (Blueprint $table) {
            if (Schema::hasColumn('assureurs', 'bp')) {
                $table->string('bp')->nullable()->change();
            }

            if (Schema::hasColumn('assureurs', 'fax')) {
                $table->string('fax')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('assureurs', function (Blueprint $table) {
            if (Schema::hasColumn('assureurs', 'bp')) {
                $table->string('bp')->nullable(false)->change();
            }

            if (Schema::hasColumn('assureurs', 'fax')) {
                $table->string('fax')->nullable(false)->change();
            }
        });
    }
};
