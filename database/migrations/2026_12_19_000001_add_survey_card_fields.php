<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->string('difficulty')->nullable();
            $table->integer('duration_minutes')->nullable();
            $table->bigInteger('reward_uzs')->nullable();
            $table->integer('participant_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn(['difficulty', 'duration_minutes', 'reward_uzs', 'participant_limit']);
        });
    }
};
