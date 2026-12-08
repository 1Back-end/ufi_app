<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->default(0)->change();
            $table->decimal('amount_pc', 15, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->bigInteger('amount')->default(0)->change();
            $table->bigInteger('amount_pc')->default(0)->change();
        });
    }
};
