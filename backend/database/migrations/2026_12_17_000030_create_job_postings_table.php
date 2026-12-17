<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 64)->index();
            $table->string('input_method', 20)->default('manual')->index();
            $table->string('source_url', 1000)->nullable();
            $table->string('source_domain', 180)->nullable();
            $table->string('job_title', 200);
            $table->string('company_name', 180)->nullable();
            $table->string('location', 180)->nullable();
            $table->string('employment_type', 80)->nullable();
            $table->longText('job_description');
            $table->longText('job_responsibilities')->nullable();
            $table->json('required_skills')->nullable();
            $table->json('preferred_skills')->nullable();
            $table->longText('qualifications')->nullable();
            $table->string('work_experience_requirements', 255)->nullable();
            $table->string('education_requirements', 255)->nullable();
            $table->string('extraction_status', 30)->default('manual');
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_postings');
    }
};
