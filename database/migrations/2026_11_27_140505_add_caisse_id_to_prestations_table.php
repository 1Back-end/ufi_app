<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prestations', function (Blueprint $table) {
            $table->unsignedBigInteger('caisse_id')->nullable()->after('id');
            $table->index('caisse_id');

            // Décommente et adapte le nom de la table si tu as une contrainte FK :
            // $table->foreign('caisse_id')->references('id')->on('caisses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('prestations', function (Blueprint $table) {
            // Si tu as activé la clé étrangère :
            // $table->dropForeign(['caisse_id']);

            $table->dropIndex(['caisse_id']);
            $table->dropColumn('caisse_id');
        });
    }
};
