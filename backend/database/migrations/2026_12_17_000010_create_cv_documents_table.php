<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_cv_documents', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 64)->index();
            $table->string('title', 160);
            $table->string('original_filename', 255);
            $table->string('stored_path', 500);
            $table->string('disk', 40)->default('local');
            $table->string('mime_type', 120);
            $table->string('file_extension', 16);
            $table->unsignedBigInteger('file_size');
            $table->string('extraction_status', 30)->default('pending');
            $table->text('extraction_error')->nullable();
            $table->longText('raw_extracted_text')->nullable();
            $table->boolean('is_confirmed')->default(false);
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_cv_documents');
    }
};
