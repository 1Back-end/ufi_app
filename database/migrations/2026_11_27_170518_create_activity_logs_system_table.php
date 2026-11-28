<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activity_logs_system', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('centre_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('category')->default('model')->index();
            $table->string('module')->nullable()->index();
            $table->string('event')->index();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('route_or_action')->nullable();
            $table->json('changes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['centre_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs_system');
    }
};
