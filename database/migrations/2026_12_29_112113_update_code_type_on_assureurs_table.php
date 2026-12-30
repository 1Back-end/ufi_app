<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            UPDATE `assureurs`
            SET `code_type` = CASE
                WHEN LOWER(TRIM(`code_type`)) IN ('main', 'principal', 'principale', 'primary') THEN 'Principale'
                WHEN LOWER(TRIM(`code_type`)) IN ('aux', 'auxiliaire', 'secondary') THEN 'Auxiliaire'
                ELSE 'Principale'
            END
        ");

        DB::statement("
            ALTER TABLE `assureurs`
            MODIFY COLUMN `code_type` VARCHAR(20) NOT NULL DEFAULT 'Principale'
        ");
    }

    public function down(): void
    {
        DB::statement("
            UPDATE `assureurs`
            SET `code_type` = CASE
                WHEN `code_type` = 'Principale' THEN 'main'
                ELSE 'aux'
            END
        ");

        DB::statement("
            ALTER TABLE `assureurs`
            MODIFY COLUMN `code_type` VARCHAR(20) NOT NULL DEFAULT 'main'
        ");
    }
};
