<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Chat\ConversationController;
use App\Http\Controllers\Api\V1\Chat\MessageController;
use App\Http\Controllers\Api\V1\Projects\ProjectController;
use App\Http\Controllers\Api\V1\Files\FileController;
use App\Http\Controllers\Api\V1\Submissions\CodeSubmissionController;
use App\Http\Controllers\Api\V1\Analysis\AnalysisResultController;
use App\Http\Controllers\Api\V1\Analytics\AnalyticsController;
use App\Http\Controllers\Api\V1\Advanced\AdvancedFeaturesController;
use App\Http\Controllers\Api\V1\Documentation\ApiDocumentationController;
use App\Http\Controllers\Api\V1\Enterprise\EnterpriseController;

// ─────────────────────────────────────────
// Public routes (no token needed)
// ─────────────────────────────────────────

// API Documentation
Route::get('/docs', [ApiDocumentationController::class, 'index']);
Route::get('/docs/postman', [ApiDocumentationController::class, 'postman']);
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login'])->name('login');

Route::get('/login', function () {
    return response()->json(['message' => 'Unauthenticated.'], 401);
})->name('login');

// ====================== Social Login Routes ======================

Route::get('/auth/{provider}', [SocialAuthController::class, 'redirectToProvider']);
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'handleProviderCallback']);

// ─────────────────────────────────────────
// Protected routes (Sanctum token required)
// ─────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::get('/user', fn(Request $r) => $r->user());
    Route::post('/logout', [AuthController::class, 'logout']);

    // ── Projects ──────────────────────────
    Route::post('/create-project',      [ProjectController::class, 'store']);
    Route::get('/my-projects',          [ProjectController::class, 'index']);
    Route::get('/project/{project}',    [ProjectController::class, 'show']);
    Route::put('/project/{project}',    [ProjectController::class, 'update']);
    Route::delete('/project/{project}', [ProjectController::class, 'destroy']);

    // ── Files ─────────────────────────────
    Route::post('/upload-file',                    [FileController::class, 'upload']);
    Route::get('/project/{project}/files',         [FileController::class, 'index']);
    Route::delete('/file/{file}',                  [FileController::class, 'destroy']);

    // ── Code Submission ───────────────────
    Route::post('/submit-code',                    [CodeSubmissionController::class, 'store']);
    Route::get('/my-submissions',                  [CodeSubmissionController::class, 'index']);
    Route::get('/submission/{submission}',         [CodeSubmissionController::class, 'show']);

    // ── Analysis Results ──────────────────
    Route::post('/submission/{submission}/analyze', [AnalysisResultController::class, 'analyze']);
    Route::get('/submission/{submission}/result',   [AnalysisResultController::class, 'show']);

    // ── Conversations (Chat History) ──────
    Route::get('/conversations',                       [ConversationController::class, 'index']);
    Route::post('/conversations',                      [ConversationController::class, 'store']);
    Route::get('/conversation/{conversation}',         [ConversationController::class, 'show']);
    Route::get('/conversations/{conversation}',        [ConversationController::class, 'show']);
    Route::put('/conversation/{conversation}',         [ConversationController::class, 'update']);
    Route::put('/conversations/{conversation}',        [ConversationController::class, 'update']);
    Route::delete('/conversation/{conversation}',      [ConversationController::class, 'destroy']);
    Route::delete('/conversations/{conversation}',     [ConversationController::class, 'destroy']);

    // ── Messages ──────────────────────────
    Route::get('/conversation/{conversation}/messages',  [MessageController::class, 'index']);
    Route::post('/conversation/{conversation}/messages', [MessageController::class, 'store']);
    Route::get('/conversations/{conversation}/messages',  [MessageController::class, 'index']);
    Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store']);

    // ── Analytics ────────────────────────
    Route::get('/analytics/dashboard',           [AnalyticsController::class, 'dashboard']);
    Route::get('/analytics/performance',        [AnalyticsController::class, 'performanceMetrics'])
        ->middleware('rate.limit:30,1');

    // ── Advanced Features ─────────────────
    Route::get('/insights/code-quality',        [AdvancedFeaturesController::class, 'codeInsights'])
        ->middleware('rate.limit:10,1');
    Route::get('/insights/recommendations',     [AdvancedFeaturesController::class, 'smartRecommendations'])
        ->middleware('rate.limit:5,1');
    Route::get('/insights/benchmark',           [AdvancedFeaturesController::class, 'performanceBenchmark'])
        ->middleware('rate.limit:3,1');

    // ── Enterprise Features ───────────────
    Route::post('/ml/predict-quality',          [EnterpriseController::class, 'predictCodeQuality'])
        ->middleware('rate.limit:20,1');
    Route::get('/ml/learning-path',             [EnterpriseController::class, 'getLearningPath'])
        ->middleware('rate.limit:5,1');
    Route::post('/ml/detect-plagiarism',        [EnterpriseController::class, 'detectPlagiarism'])
        ->middleware('rate.limit:10,1');
    Route::get('/system/metrics',               [EnterpriseController::class, 'getSystemMetrics'])
        ->middleware('rate.limit:2,1');
    Route::get('/events/stream',                [EnterpriseController::class, 'getEventStream']);
    Route::post('/workflows/trigger',           [EnterpriseController::class, 'triggerWorkflow'])
        ->middleware('rate.limit:5,1');
});