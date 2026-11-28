<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regulations', function (Blueprint $table) {
            $table->boolean('is_for_client')->default(false)->after('is_for_assurance');
            $table->boolean('is_for_client_associ')->default(false)->after('is_for_client');
        });
    }

    public function down(): void
    {
        Schema::table('regulations', function (Blueprint $table) {
            $table->dropColumn([
                'is_for_client',
                'is_for_client_associ',
            ]);
        });
    }
};
