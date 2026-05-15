<?php

namespace App\Http\Controllers\Api\V1\Analysis;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnalysisResultResource;
use App\Models\AnalysisResult;
use App\Models\CodeSubmission;
use App\Jobs\AnalyzeCodeJob;

class AnalysisResultController extends Controller
{
    public function analyze(CodeSubmission $submission)
    {
        if ($submission->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($submission->analysisResult) {
            return response()->json([
                'message' => 'Analysis already exists',
                'result'  => new AnalysisResultResource($submission->analysisResult),
            ]);
        }

        // Dispatch job for async processing
        AnalyzeCodeJob::dispatch($submission);

        return response()->json([
            'message' => 'Analysis started successfully',
            'submission_id' => $submission->id,
            'status' => 'queued'
        ], 202);
    }

    public function show(CodeSubmission $submission)
    {
        if ($submission->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!$submission->analysisResult) {
            return response()->json(['message' => 'No analysis result found'], 404);
        }

        return new AnalysisResultResource($submission->analysisResult);
    }
}

