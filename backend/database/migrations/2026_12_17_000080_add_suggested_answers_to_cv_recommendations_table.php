<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cv_recommendations', function (Blueprint $table) {
            $table->json('suggested_answers')->nullable()->after('confirmation_question');
        });
    }

    public function down(): void
    {
        Schema::table('cv_recommendations', function (Blueprint $table) {
            $table->dropColumn('suggested_answers');
        });
    }
};
