<?php

namespace App\Http\Controllers\Api\V1\Advanced;

use App\Http\Controllers\Controller;
use App\Models\CodeSubmission;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdvancedFeaturesController extends Controller
{
    public function codeInsights(Request $request)
    {
        $userId = auth()->id();
        $days = $request->get('days', 30);

        $insights = Cache::remember("user_insights_{$userId}_{$days}", 3600, function () use ($userId, $days) {
            return [
                'code_quality_trend' => $this->getCodeQualityTrend($userId, $days),
                'language_mastery' => $this->getLanguageMastery($userId),
                'productivity_score' => $this->getProductivityScore($userId, $days),
                'best_practices_adherence' => $this->getBestPracticesAdherence($userId),
                'learning_progress' => $this->getLearningProgress($userId),
            ];
        });

        return response()->json($insights);
    }

    public function smartRecommendations(Request $request)
    {
        $userId = auth()->id();
        $recentSubmissions = CodeSubmission::where('user_id', $userId)
            ->with('analysisResult')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $recommendations = [];

        // Analyze patterns and provide smart recommendations
        foreach ($recentSubmissions as $submission) {
            if ($submission->analysisResult) {
                $score = $submission->analysisResult->efficiency_score;
                
                if ($score < 70) {
                    $recommendations[] = [
                        'type' => 'improvement',
                        'title' => 'Focus on Code Efficiency',
                        'description' => "Your recent {$submission->language} code scored {$score}%. Consider studying optimization techniques.",
                        'priority' => 'high',
                        'language' => $submission->language,
                    ];
                }

                $issues = $submission->analysisResult->issues_found ?? [];
                foreach ($issues as $issue) {
                    if ($issue['type'] === 'security') {
                        $recommendations[] = [
                            'type' => 'security',
                            'title' => 'Security Best Practices',
                            'description' => 'Security issues detected. Study secure coding practices.',
                            'priority' => 'critical',
                            'language' => $submission->language,
                        ];
                    }
                }
            }
        }

        // Remove duplicates and sort by priority
        $uniqueRecommendations = collect($recommendations)
            ->unique('title')
            ->sortByDesc(function ($rec) {
                $priorities = ['critical' => 3, 'high' => 2, 'medium' => 1, 'low' => 0];
                return $priorities[$rec['priority']] ?? 0;
            })
            ->values()
            ->take(5);

        return response()->json([
            'recommendations' => $uniqueRecommendations,
            'total_issues' => $recentSubmissions->sum(function ($sub) {
                return count($sub->analysisResult->issues_found ?? []);
            }),
            'avg_score' => $recentSubmissions->avg(function ($sub) {
                return $sub->analysisResult->efficiency_score ?? 0;
            }),
        ]);
    }

    public function performanceBenchmark(Request $request)
    {
        $userId = auth()->id();
        
        // User's performance
        $userStats = [
            'avg_efficiency' => DB::table('analysis_results')
                ->join('code_submissions', 'analysis_results.code_submission_id', '=', 'code_submissions.id')
                ->where('code_submissions.user_id', $userId)
                ->avg('analysis_results.efficiency_score') ?? 0,
            'total_submissions' => CodeSubmission::where('user_id', $userId)->count(),
            'languages_used' => CodeSubmission::where('user_id', $userId)
                ->distinct('language')
                ->pluck('language')
                ->count(),
        ];

        // Global averages for comparison
        $globalStats = [
            'avg_efficiency' => DB::table('analysis_results')->avg('efficiency_score') ?? 0,
            'total_users' => DB::table('users')->count(),
            'total_submissions' => CodeSubmission::count(),
        ];

        // Calculate percentile
        $percentile = $this->calculatePercentile($userStats['avg_efficiency']);

        return response()->json([
            'user_stats' => $userStats,
            'global_stats' => $globalStats,
            'percentile' => $percentile,
            'rank' => $this->getUserRank($userId),
            'next_milestone' => $this->getNextMilestone($percentile),
        ]);
    }

    private function getCodeQualityTrend($userId, $days)
    {
        return CodeSubmission::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays($days))
            ->join('analysis_results', 'code_submissions.id', '=', 'analysis_results.code_submission_id')
            ->selectRaw('DATE(code_submissions.created_at) as date, AVG(analysis_results.efficiency_score) as avg_score')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
    }

    private function getLanguageMastery($userId)
    {
        return CodeSubmission::where('user_id', $userId)
            ->join('analysis_results', 'code_submissions.id', '=', 'analysis_results.code_submission_id')
            ->selectRaw('language, AVG(analysis_results.efficiency_score) as avg_score, COUNT(*) as submissions')
            ->groupBy('language')
            ->orderByDesc('avg_score')
            ->get();
    }

    private function getProductivityScore($userId, $days)
    {
        $submissions = CodeSubmission::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays($days))
            ->count();

        $avgSubmissions = CodeSubmission::where('created_at', '>=', now()->subDays($days))
            ->count() / max(DB::table('users')->count(), 1);

        return [
            'score' => min(100, ($submissions / max($avgSubmissions, 1)) * 100),
            'submissions_count' => $submissions,
            'average' => $avgSubmissions,
        ];
    }

    private function getBestPracticesAdherence($userId)
    {
        // Analyze common best practices from analysis results
        $issues = DB::table('analysis_results')
            ->join('code_submissions', 'analysis_results.code_submission_id', '=', 'code_submissions.id')
            ->where('code_submissions.user_id', $userId)
            ->selectRaw('JSON_UNQUOTE(JSON_EXTRACT(issues_found, "$[*].type")) as issue_types')
            ->get();

        $totalIssues = 0;
        $bestPracticesIssues = 0;

        foreach ($issues as $issue) {
            $types = json_decode($issue->issue_types, true) ?? [];
            foreach ($types as $type) {
                $totalIssues++;
                if (in_array($type, ['style', 'documentation', 'naming'])) {
                    $bestPracticesIssues++;
                }
            }
        }

        return [
            'adherence_score' => $totalIssues > 0 ? max(0, 100 - ($bestPracticesIssues / $totalIssues * 100)) : 100,
            'total_issues' => $totalIssues,
            'best_practices_issues' => $bestPracticesIssues,
        ];
    }

    private function getLearningProgress($userId)
    {
        $monthlySubmissions = CodeSubmission::where('user_id', $userId)
            ->selectRaw('YEAR(created_at) as year, MONTH(created_at) as month, COUNT(*) as count, AVG(analysis_results.efficiency_score) as avg_score')
            ->leftJoin('analysis_results', 'code_submissions.id', '=', 'analysis_results.code_submission_id')
            ->groupBy('year', 'month')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->limit(6)
            ->get();

        return $monthlySubmissions;
    }

    private function calculatePercentile($userScore)
    {
        $totalUsers = DB::table('users')->count();
        $usersBelow = DB::table('analysis_results')
            ->selectRaw('COUNT(DISTINCT code_submissions.user_id) as count')
            ->join('code_submissions', 'analysis_results.code_submission_id', '=', 'code_submissions.id')
            ->groupBy('code_submissions.user_id')
            ->havingRaw('AVG(analysis_results.efficiency_score) < ?', [$userScore])
            ->value('count') ?? 0;

        return $totalUsers > 0 ? round(($usersBelow / $totalUsers) * 100, 2) : 0;
    }

    private function getUserRank($userId)
    {
        $userAvg = DB::table('analysis_results')
            ->join('code_submissions', 'analysis_results.code_submission_id', '=', 'code_submissions.id')
            ->where('code_submissions.user_id', $userId)
            ->avg('analysis_results.efficiency_score') ?? 0;

        $rank = DB::select("
            SELECT rank FROM (
                SELECT 
                    user_id,
                    AVG(efficiency_score) as avg_score,
                    RANK() OVER (ORDER BY AVG(efficiency_score) DESC) as rank
                FROM analysis_results ar
                JOIN code_submissions cs ON ar.code_submission_id = cs.id
                GROUP BY user_id
            ) ranked WHERE user_id = ?
        ", [$userId]);

        return $rank[0]->rank ?? null;
    }

    private function getNextMilestone($percentile)
    {
        if ($percentile >= 95) return 'Top 1% - Elite Developer';
        if ($percentile >= 90) return 'Top 10% - Expert Developer';
        if ($percentile >= 75) return 'Top 25% - Advanced Developer';
        if ($percentile >= 50) return 'Top 50% - Intermediate Developer';
        return 'Keep improving - Rising Developer';
    }
}
