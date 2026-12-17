<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('optimized_cvs', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 64)->index();
            $table->foreignId('cv_document_id')->constrained('user_cv_documents')->cascadeOnDelete();
            $table->foreignId('cv_analysis_id')->nullable()->constrained('cv_analyses')->nullOnDelete();
            $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
            $table->string('title', 180);
            $table->string('template_name', 40)->default('editorial_serif');
            $table->json('section_order')->nullable();
            $table->json('hidden_sections')->nullable();
            $table->json('original_snapshot')->nullable();
            $table->json('optimized_content')->nullable();
            $table->json('change_highlights')->nullable();
            $table->json('selected_recommendations')->nullable();
            $table->json('clarification_questions')->nullable();
            $table->string('model_used', 80)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('optimized_cvs');
    }
};
