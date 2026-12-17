<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_matching_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_analysis_id')->constrained('cv_analyses')->cascadeOnDelete();
            $table->string('category', 40)->index();
            $table->string('requirement_name', 255);
            $table->string('match_status', 30)->index();
            $table->text('cv_evidence')->nullable();
            $table->string('cv_section', 100)->nullable();
            $table->text('explanation')->nullable();
            $table->text('recommendation')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('cv_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_analysis_id')->constrained('cv_analyses')->cascadeOnDelete();
            $table->string('category', 60);
            $table->string('priority', 20)->default('medium');
            $table->string('title', 200);
            $table->text('reason');
            $table->text('evidence_reference')->nullable();
            $table->text('suggested_action');
            $table->boolean('needs_user_confirmation')->default(false);
            $table->text('confirmation_question')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_recommendations');
        Schema::dropIfExists('cv_matching_results');
    }
};
