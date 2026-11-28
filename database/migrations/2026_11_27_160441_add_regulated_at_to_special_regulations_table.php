<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_regulations', function (Blueprint $table) {
            $table->timestamp('regulated_at')->nullable()->after('date_reception');
        });
    }

    public function down(): void
    {
        Schema::table('special_regulations', function (Blueprint $table) {
            $table->dropColumn('regulated_at');
        });
    }
};
