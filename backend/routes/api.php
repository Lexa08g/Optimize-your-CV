<?php

use App\Http\Controllers\Api\AiConfigController;
use App\Http\Controllers\Api\CvAnalysisController;
use App\Http\Controllers\Api\CvDocumentController;
use App\Http\Controllers\Api\JobPostingController;
use App\Http\Controllers\Api\OptimizedCvController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'mode' => 'open-source-byok',
        'service' => config('app.name'),
    ]);
});

// Open-Source BYOK Routes (No Login, No Billing — Scoped by X-Workspace-Id)
Route::middleware('workspace')->group(function () {
    // AI Key Status & Verification
    Route::get('/ai/status', [AiConfigController::class, 'status']);
    Route::post('/ai/verify-key', [AiConfigController::class, 'verifyKey'])
        ->middleware('throttle:ai-actions');

    // CV Management
    Route::get('/cvs', [CvDocumentController::class, 'index']);
    Route::post('/cvs', [CvDocumentController::class, 'store']);
    Route::get('/cvs/{cvDocument}', [CvDocumentController::class, 'show']);
    Route::put('/cvs/{cvDocument}', [CvDocumentController::class, 'update']);
    Route::delete('/cvs/{cvDocument}', [CvDocumentController::class, 'destroy']);
    Route::get('/cvs/{cvDocument}/download', [CvDocumentController::class, 'download']);
    Route::post('/cvs/{cvDocument}/ai-extract', [CvAnalysisController::class, 'extractCvWithAi'])
        ->middleware('throttle:ai-actions');

    // Job Posting Management
    Route::get('/job-postings', [JobPostingController::class, 'index']);
    Route::post('/job-postings/extract-url', [JobPostingController::class, 'extractUrl'])
        ->middleware('throttle:job-extract');
    Route::post('/job-postings', [JobPostingController::class, 'store']);
    Route::get('/job-postings/{jobPosting}', [JobPostingController::class, 'show']);
    Route::put('/job-postings/{jobPosting}', [JobPostingController::class, 'update']);
    Route::delete('/job-postings/{jobPosting}', [JobPostingController::class, 'destroy']);

    // Evidence-Based AI Analysis & Matching
    Route::get('/analyses', [CvAnalysisController::class, 'index']);
    Route::post('/analyses', [CvAnalysisController::class, 'store'])
        ->middleware('throttle:ai-actions');
    Route::get('/analyses/{cvAnalysis}', [CvAnalysisController::class, 'show']);
    Route::delete('/analyses/{cvAnalysis}', [CvAnalysisController::class, 'destroy']);
    Route::post('/analyses/{cvAnalysis}/recommendations/{recommendation}/suggest-answer', [CvAnalysisController::class, 'suggestRecommendationAnswer'])
        ->middleware('throttle:ai-actions');

    // AI CV Optimizer, CV Editor & PDF Export
    Route::post('/analyses/{cvAnalysis}/optimize', [OptimizedCvController::class, 'storeFromAnalysis'])
        ->middleware('throttle:ai-actions');
    Route::get('/optimized-cvs', [OptimizedCvController::class, 'index']);
    Route::get('/optimized-cvs/{optimizedCv}', [OptimizedCvController::class, 'show']);
    Route::put('/optimized-cvs/{optimizedCv}', [OptimizedCvController::class, 'update']);
    Route::delete('/optimized-cvs/{optimizedCv}', [OptimizedCvController::class, 'destroy']);
    Route::get('/optimized-cvs/{optimizedCv}/export-pdf', [OptimizedCvController::class, 'exportPdf']);
});
