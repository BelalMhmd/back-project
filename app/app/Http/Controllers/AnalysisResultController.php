<?php

namespace App\Http\Controllers;

use App\Models\AnalysisResult;
use App\Models\CodeSubmission;
use Illuminate\Http\Request;

class AnalysisResultController extends Controller
{
    // ────────────────────────────────────────────────────────────────
    // POST /submission/{submission}/analyze
    // ────────────────────────────────────────────────────────────────
    public function analyze(CodeSubmission $submission)
    {
        if ($submission->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($submission->analysisResult) {
            return response()->json([
                'message' => 'Analysis already exists',
                'result'  => $submission->analysisResult,
            ]);
        }

        $submission->update(['status' => 'analyzing']);

        try {
            // ── Mock Analysis (AI disabled temporarily) ──────────────
            $mockResult = [
                'efficiency_score' => 75,
                'issues_found'     => [
                    ['type' => 'style', 'description' => 'Code analysis pending AI integration', 'line' => null]
                ],
                'suggestions'      => [
                    ['title' => 'AI Analysis', 'description' => 'Full AI analysis will be available soon']
                ],
                'optimized_code'   => $submission->code_content,
            ];

            $result = AnalysisResult::create([
                'code_submission_id' => $submission->id,
                'issues_found'       => json_encode($mockResult['issues_found']),
                'suggestions'        => json_encode($mockResult['suggestions']),
                'efficiency_score'   => $mockResult['efficiency_score'],
                'optimized_code'     => $mockResult['optimized_code'],
                'raw_output'         => 'Mock analysis - AI integration pending',
            ]);

            $submission->update(['status' => 'completed']);

            return response()->json([
                'message' => 'Analysis completed successfully',
                'result'  => $result,
            ], 201);

        } catch (\Exception $e) {
            $submission->update(['status' => 'failed']);
            return response()->json(['message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ────────────────────────────────────────────────────────────────
    // GET /submission/{submission}/result
    // ────────────────────────────────────────────────────────────────
    public function show(CodeSubmission $submission)
    {
        if ($submission->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!$submission->analysisResult) {
            return response()->json(['message' => 'No analysis result found'], 404);
        }

        return response()->json($submission->analysisResult);
    }
}