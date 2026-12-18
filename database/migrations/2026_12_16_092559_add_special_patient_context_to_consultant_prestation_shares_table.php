<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultant_prestation_shares', function (Blueprint $table) {
            $table->string('context', 32)
                ->default('standard')
                ->after('prestation_type_id');

            $table->decimal('center_price', 10, 2)
                ->nullable()
                ->after('price');

            $table->decimal('center_share_rate', 5, 2)
                ->nullable()
                ->after('share_rate');

            $table->string('note')
                ->nullable()
                ->after('apply_on_all_clients');

            $table->index(
                ['consultant_id', 'prestation_type_id', 'context', 'deleted_at'],
                'cps_consultant_prestation_context_deleted_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('consultant_prestation_shares', function (Blueprint $table) {
            $table->dropIndex('cps_consultant_prestation_context_deleted_idx');
            $table->dropColumn([
                'context',
                'center_price',
                'center_share_rate',
                'note',
            ]);
        });
    }
};
