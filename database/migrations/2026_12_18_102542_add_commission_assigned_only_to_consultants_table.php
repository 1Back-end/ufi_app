<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultants', function (Blueprint $table) {
            if (! Schema::hasColumn('consultants', 'commission_assigned_only')) {
                $table->boolean('commission_assigned_only')
                    ->default(false)
                    ->after('is_used_commission');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consultants', function (Blueprint $table) {
            if (Schema::hasColumn('consultants', 'commission_assigned_only')) {
                $table->dropColumn('commission_assigned_only');
            }
        });
    }
};
