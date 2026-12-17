<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
            $table->string('role_category', 80)->nullable();
            $table->json('required_skills')->nullable();
            $table->json('preferred_skills')->nullable();
            $table->json('technical_qualifications')->nullable();
            $table->json('educational_requirements')->nullable();
            $table->json('work_experience_requirements')->nullable();
            $table->json('responsibilities')->nullable();
            $table->json('raw_ai_response')->nullable();
            $table->string('model_used', 80)->nullable();
            $table->timestamps();

            $table->index(['job_posting_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_requirements');
    }
};
