<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('actes', 'consultant_id')) {
            Schema::table('actes', function (Blueprint $table) {
                $table->unsignedBigInteger('consultant_id')
                    ->nullable()
                    ->after('type_acte_id');
            });
        }

        $fkExists = DB::selectOne("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'actes'
              AND COLUMN_NAME = 'consultant_id'
              AND REFERENCED_TABLE_NAME = 'consultants'
            LIMIT 1
        ");

        if (! $fkExists) {
            Schema::table('actes', function (Blueprint $table) {
                $table->foreign('consultant_id', 'actes_consultant_id_foreign')
                    ->references('id')
                    ->on('consultants')
                    ->nullOnDelete();
            });
        }

        $indexExists = DB::selectOne("
            SELECT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'actes'
              AND INDEX_NAME = 'actes_centre_type_consultant_idx'
            LIMIT 1
        ");

        if (! $indexExists && Schema::hasColumn('actes', 'centre_id') && Schema::hasColumn('actes', 'type_acte_id')) {
            Schema::table('actes', function (Blueprint $table) {
                $table->index(
                    ['centre_id', 'type_acte_id', 'consultant_id'],
                    'actes_centre_type_consultant_idx'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::table('actes', function (Blueprint $table) {
            $table->dropForeign('actes_consultant_id_foreign');
        });

        $indexExists = DB::selectOne("
            SELECT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'actes'
              AND INDEX_NAME = 'actes_centre_type_consultant_idx'
            LIMIT 1
        ");

        if ($indexExists) {
            Schema::table('actes', function (Blueprint $table) {
                $table->dropIndex('actes_centre_type_consultant_idx');
            });
        }

        if (Schema::hasColumn('actes', 'consultant_id')) {
            Schema::table('actes', function (Blueprint $table) {
                $table->dropColumn('consultant_id');
            });
        }
    }
};
