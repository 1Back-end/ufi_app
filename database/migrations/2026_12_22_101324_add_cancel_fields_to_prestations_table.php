<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropCancelFieldsIfExist();

        Schema::table('prestations', function (Blueprint $table) {
            $table->text('reason_or_cancel')->nullable()->after('reason_for_delete');
            $table->timestamp('cancelled_at')->nullable()->after('reason_or_cancel');
            $table->foreignId('cancelled_by')
                ->nullable()
                ->after('cancelled_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $this->dropCancelFieldsIfExist();
    }

    private function dropCancelFieldsIfExist(): void
    {
        if (Schema::hasColumn('prestations', 'cancelled_by')) {
            Schema::table('prestations', function (Blueprint $table) {
                try {
                    $table->dropForeign(['cancelled_by']);
                } catch (\Throwable) {
                }
            });
        }

        $columns = array_values(array_filter(
            ['reason_or_cancel', 'cancelled_at', 'cancelled_by'],
            fn (string $column) => Schema::hasColumn('prestations', $column)
        ));

        if (!empty($columns)) {
            Schema::table('prestations', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
