<?php

namespace App\Jobs;

use App\Models\CodeSubmission;
use App\Models\AnalysisResult;
use App\Services\AI\CodeAnalysisService;
use App\Services\WebSocket\RealTimeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AnalyzeCodeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [30, 60, 120];

    protected $submission;

    public function __construct(CodeSubmission $submission)
    {
        $this->submission = $submission;
    }

    public function handle(): void
    {
        $this->submission->update(['status' => 'analyzing']);

        // Broadcast real-time update
        $realTimeService = new RealTimeService();
        $realTimeService->broadcastAnalysisUpdate($this->submission, 'analyzing');

        try {
            $aiService = new CodeAnalysisService();
            $analysisResult = $aiService->analyzeCode($this->submission);

            // Ensure issues_found and suggestions are always arrays before saving/counting
            $issuesFound   = is_array($analysisResult['issues_found'])   ? $analysisResult['issues_found']   : [];
            $suggestions   = is_array($analysisResult['suggestions'])     ? $analysisResult['suggestions']     : [];

            $result = AnalysisResult::create([
                'code_submission_id' => $this->submission->id,
                'issues_found'       => $issuesFound,
                'suggestions'        => $suggestions,
                'efficiency_score'   => $analysisResult['efficiency_score'],
                'optimized_code'     => $analysisResult['optimized_code'],
                'raw_output'         => $analysisResult['raw_output'],
            ]);

            $this->submission->update(['status' => 'completed']);

            // Broadcast completion with results
            $realTimeService->broadcastAnalysisUpdate($this->submission, 'completed', [
                'efficiency_score'   => $analysisResult['efficiency_score'],
                'issues_count'       => count($issuesFound),
                'suggestions_count'  => count($suggestions),
            ]);

            // Send notification
            $realTimeService->broadcastNotification(
                $this->submission->user_id,
                'analysis_completed',
                "Code analysis completed with score: {$analysisResult['efficiency_score']}%",
                [
                    'submission_id' => $this->submission->id,
                    'project_id' => $this->submission->project_id
                ]
            );

        } catch (\Exception $e) {
            $this->submission->update(['status' => 'failed']);
            
            // Broadcast failure
            $realTimeService->broadcastAnalysisUpdate($this->submission, 'failed', [
                'error' => $e->getMessage()
            ]);
            
            throw $e;
        }
    }
}
