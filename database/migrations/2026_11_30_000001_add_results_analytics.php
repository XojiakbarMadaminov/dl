<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_areas', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('parent_id')->nullable()->constrained('result_areas')->restrictOnDelete();
            $table->string('name');
            $table->string('level');
            $table->string('geometry_id')->nullable();
            $table->jsonb('source')->nullable();
            $table->timestamps();
            $table->index(['parent_id', 'name']);
        });

        Schema::table('participations', function (Blueprint $table) {
            $table->foreignId('region_id')->nullable()->constrained('result_areas')->restrictOnDelete();
            $table->foreignId('local_area_id')->nullable()->constrained('result_areas')->restrictOnDelete();
            foreach (['gender', 'age_group', 'employment', 'income_band', 'device_type', 'channel'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_test')->default(false);
            $table->boolean('analytics_tracking')->default(false);
            $table->index(['survey_id', 'started_at', 'id']);
        });

        Schema::create('participation_question_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('survey_questions')->cascadeOnDelete();
            $table->string('state');
            $table->timestamp('shown_at')->nullable();
            $table->timestamps();
            $table->unique(['participation_id', 'question_id']);
            $table->index(['question_id', 'state']);
        });
        DB::statement("ALTER TABLE participation_question_states ADD CONSTRAINT participation_question_states_state_check CHECK (state IN ('shown', 'skipped', 'not_reached', 'unknown'))");
        DB::statement("ALTER TABLE result_areas ADD CONSTRAINT result_areas_level_check CHECK (level IN ('region', 'local'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('participation_question_states');
        Schema::table('participations', function (Blueprint $table) {
            $table->dropIndex(['survey_id', 'started_at', 'id']);
            $table->dropConstrainedForeignId('local_area_id');
            $table->dropConstrainedForeignId('region_id');
            $table->dropColumn(['gender', 'age_group', 'employment', 'income_band', 'device_type', 'channel', 'is_test', 'analytics_tracking']);
        });
        Schema::dropIfExists('result_areas');
    }
};
