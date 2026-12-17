<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_extracted_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_document_id')->unique()->constrained('user_cv_documents')->cascadeOnDelete();
            $table->json('personal_info')->nullable();
            $table->text('professional_summary')->nullable();
            $table->json('skill_groups')->nullable();
            $table->json('education')->nullable();
            $table->json('work_experience')->nullable();
            $table->json('internship_experience')->nullable();
            $table->json('projects')->nullable();
            $table->json('organizations')->nullable();
            $table->json('technical_skills')->nullable();
            $table->json('soft_skills')->nullable();
            $table->json('certifications')->nullable();
            $table->json('currently_learning')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_extracted_data');
    }
};
