<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_analyses', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 64)->index();
            $table->foreignId('cv_document_id')->constrained('user_cv_documents')->cascadeOnDelete();
            $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
            $table->foreignId('job_requirement_id')->nullable()->constrained('job_requirements')->nullOnDelete();
            $table->string('status', 30)->default('completed');
            $table->decimal('compatibility_score', 5, 2)->default(0);
            $table->json('score_breakdown')->nullable();
            $table->json('scoring_weights')->nullable();
            $table->text('summary')->nullable();
            $table->json('gap_summary')->nullable();
            $table->string('model_used', 80)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_analyses');
    }
};
