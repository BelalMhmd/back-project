<?php

namespace App\Http\Controllers\Api\V1\Analytics;

use App\Http\Controllers\Controller;
use App\Models\CodeSubmission;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function dashboard(Request $request)
    {
        $userId = auth()->id();

        $stats = [
            'total_projects' => Project::where('user_id', $userId)->count(),
            'total_submissions' => CodeSubmission::where('user_id', $userId)->count(),
            'completed_analyses' => CodeSubmission::where('user_id', $userId)
                ->where('status', 'completed')->count(),
            'avg_efficiency_score' => DB::table('analysis_results')
                ->join('code_submissions', 'analysis_results.code_submission_id', '=', 'code_submissions.id')
                ->where('code_submissions.user_id', $userId)
                ->avg('analysis_results.efficiency_score') ?? 0,
            'recent_activity' => CodeSubmission::where('user_id', $userId)
                ->with(['project', 'analysisResult'])
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(),
            'language_distribution' => CodeSubmission::where('user_id', $userId)
                ->select('language', DB::raw('count(*) as count'))
                ->groupBy('language')
                ->orderByDesc('count')
                ->get(),
        ];

        return response()->json($stats);
    }

    public function performanceMetrics(Request $request)
    {
        $userId = auth()->id();
        $days = $request->get('days', 30);

        $metrics = CodeSubmission::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('DATE(created_at) as date, COUNT(*) as submissions')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return response()->json($metrics);
    }
}
