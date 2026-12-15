<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_caisse', function (Blueprint $table) {
            $table->decimal('amount_account', 15, 2)
                ->default(0)
                ->after('current_sold');
        });
    }

    public function down(): void
    {
        Schema::table('session_caisse', function (Blueprint $table) {
            $table->dropColumn('amount_account');
        });
    }
};
