<?php

namespace App\Services\MachineLearning;

use App\Models\CodeSubmission;
use App\Models\AnalysisResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CodePredictionService
{
    public function predictCodeQuality(string $code, string $language): array
    {
        $features = $this->extractFeatures($code, $language);
        $model = $this->loadModel($language);
        
        return [
            'predicted_score' => $this->predictScore($features, $model),
            'complexity_level' => $this->predictComplexity($features),
            'maintainability' => $this->predictMaintainability($features),
            'security_risk' => $this->predictSecurityRisk($features),
            'performance_impact' => $this->predictPerformance($features),
            'recommendations' => $this->generateRecommendations($features),
        ];
    }

    public function getUserLearningPath(int $userId): array
    {
        $cacheKey = "learning_path_{$userId}";
        
        return Cache::remember($cacheKey, 3600, function () use ($userId) {
            $userHistory = $this->getUserCodeHistory($userId);
            $strengths = $this->analyzeStrengths($userHistory);
            $weaknesses = $this->analyzeWeaknesses($userHistory);
            
            return [
                'current_level' => $this->assessSkillLevel($userHistory),
                'recommended_topics' => $this->generateLearningTopics($weaknesses),
                'next_milestone' => $this->calculateNextMilestone($userHistory),
                'estimated_time_to_mastery' => $this->estimateTimeToMastery($userHistory),
                'personalized_challenges' => $this->generateChallenges($strengths, $weaknesses),
            ];
        });
    }

    public function detectPlagiarism(string $code, int $userId): array
    {
        $codeHash = md5($code);
        $similarSubmissions = $this->findSimilarCode($code);
        
        return [
            'similarity_score' => $this->calculateSimilarity($code, $similarSubmissions),
            'potential_sources' => $similarSubmissions->take(3)->map(function ($submission) {
                return [
                    'submission_id' => $submission->id,
                    'similarity_percentage' => $submission->similarity,
                    'user_id' => $submission->user_id,
                    'submitted_at' => $submission->created_at,
                ];
            }),
            'is_plagiarized' => $this->isPlagiarized($similarSubmissions),
            'confidence' => $this->calculateConfidence($similarSubmissions),
        ];
    }

    private function extractFeatures(string $code, string $language): array
    {
        return [
            'lines_of_code' => substr_count($code, "\n") + 1,
            'cyclomatic_complexity' => $this->calculateCyclomaticComplexity($code),
            'function_count' => $this->countFunctions($code, $language),
            'class_count' => $this->countClasses($code, $language),
            'comment_ratio' => $this->calculateCommentRatio($code),
            'indentation_consistency' => $this->checkIndentationConsistency($code),
            'naming_convention_score' => $this->assessNamingConventions($code, $language),
            'code_smells' => $this->detectCodeSmells($code),
            'design_patterns' => $this->detectDesignPatterns($code, $language),
        ];
    }

    private function calculateCyclomaticComplexity(string $code): int
    {
        $complexity = 1; // Base complexity
        
        // Add complexity for control structures
        $complexity += preg_match_all('/\b(if|else|elif|while|for|foreach|switch|case|catch)\b/', $code);
        $complexity += preg_match_all('/(&&|\|\||\bor\b|\band\b)/', $code);
        
        return $complexity;
    }

    private function countFunctions(string $code, string $language): int
    {
        $patterns = [
            'javascript' => '/function\s+\w+\s*\(/',
            'python' => '/def\s+\w+\s*\(/',
            'php' => '/function\s+\w+\s*\(/',
            'java' => '/(public|private|protected)?\s*(static)?\s*\w+\s+\w+\s*\(/',
        ];
        
        $pattern = $patterns[$language] ?? '/function\s+\w+\s*\(/';
        return preg_match_all($pattern, $code);
    }

    private function countClasses(string $code, string $language): int
    {
        $patterns = [
            'javascript' => '/class\s+\w+/',
            'python' => '/class\s+\w+/',
            'php' => '/class\s+\w+/',
            'java' => '/(public\s+)?class\s+\w+/',
        ];
        
        $pattern = $patterns[$language] ?? '/class\s+\w+/';
        return preg_match_all($pattern, $code);
    }

    private function calculateCommentRatio(string $code): float
    {
        $totalLines = substr_count($code, "\n") + 1;
        $commentLines = 0;
        
        $lines = explode("\n", $code);
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '#') || 
                str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '*')) {
                $commentLines++;
            }
        }
        
        return $totalLines > 0 ? ($commentLines / $totalLines) * 100 : 0;
    }

    private function checkIndentationConsistency(string $code): float
    {
        $lines = explode("\n", $code);
        $indentations = [];
        
        foreach ($lines as $line) {
            if (trim($line)) {
                $indentation = strlen($line) - strlen(ltrim($line));
                if ($indentation > 0) {
                    $indentations[] = $indentation;
                }
            }
        }
        
        if (empty($indentations)) return 100;
        
        $uniqueIndents = array_unique($indentations);
        return count($uniqueIndents) <= 2 ? 100 : max(0, 100 - (count($uniqueIndents) - 2) * 20);
    }

    private function assessNamingConventions(string $code, string $language): float
    {
        $score = 100;
        
        // Check for good naming practices
        if (preg_match_all('/\$[a-z]/', $code) > 5) $score -= 10; // Too many single letter variables
        if (preg_match_all('/[A-Z]{2,}/', $code) > 0) $score -= 5; // All caps variables
        if (preg_match_all('/\b\d\w*\b/', $code) > 2) $score -= 10; // Numbers in names
        
        return max(0, $score);
    }

    private function detectCodeSmells(string $code): array
    {
        $smells = [];
        
        if (strlen($code) > 1000) $smells[] = 'long_method';
        if (substr_count($code, '(') > 10) $smells[] = 'too_many_parameters';
        if (preg_match_all('/if\s*\(/', $code) > 5) $smells[] = 'complex_conditional';
        if (preg_match_all('/catch\s*\(/', $code) > 3) $smells[] = 'exception_handling';
        
        return $smells;
    }

    private function detectDesignPatterns(string $code, string $language): array
    {
        $patterns = [];
        
        // Singleton pattern detection
        if (preg_match('/private\s+static\s+\$instance/', $code)) {
            $patterns[] = 'singleton';
        }
        
        // Factory pattern detection
        if (preg_match('/(create|build|make)\w+\s*\(/', $code)) {
            $patterns[] = 'factory';
        }
        
        // Observer pattern detection
        if (preg_match('/(attach|detach|notify)/', $code)) {
            $patterns[] = 'observer';
        }
        
        return $patterns;
    }

    private function loadModel(string $language): array
    {
        // In production, this would load a trained ML model
        // For now, return a mock model
        return [
            'weights' => [0.3, 0.2, 0.1, 0.15, 0.25],
            'bias' => 0.1,
            'features' => ['complexity', 'length', 'functions', 'classes', 'comments'],
        ];
    }

    private function predictScore(array $features, array $model): float
    {
        // Simple linear regression for demonstration
        $normalizedFeatures = [
            $features['cyclomatic_complexity'] / 10,
            min($features['lines_of_code'] / 500, 1),
            min($features['function_count'] / 10, 1),
            min($features['class_count'] / 5, 1),
            $features['comment_ratio'] / 100,
        ];
        
        $score = $model['bias'];
        foreach ($normalizedFeatures as $i => $feature) {
            $score += $feature * $model['weights'][$i];
        }
        
        return max(0, min(100, 100 - $score * 20));
    }

    private function predictComplexity(array $features): string
    {
        if ($features['cyclomatic_complexity'] <= 5) return 'low';
        if ($features['cyclomatic_complexity'] <= 10) return 'medium';
        return 'high';
    }

    private function predictMaintainability(array $features): float
    {
        $score = 100;
        $score -= min($features['cyclomatic_complexity'] * 2, 30);
        $score -= min($features['lines_of_code'] / 20, 20);
        $score += min($features['comment_ratio'], 20);
        
        return max(0, min(100, $score));
    }

    private function predictSecurityRisk(array $features): string
    {
        $risk = 'low';
        
        if (in_array('sql_injection', $features['code_smells'])) $risk = 'critical';
        elseif (in_array('xss', $features['code_smells'])) $risk = 'high';
        elseif (count($features['code_smells']) > 2) $risk = 'medium';
        
        return $risk;
    }

    private function predictPerformance(array $features): string
    {
        if ($features['cyclomatic_complexity'] > 15) return 'poor';
        if ($features['cyclomatic_complexity'] > 8) return 'average';
        return 'good';
    }

    private function generateRecommendations(array $features): array
    {
        $recommendations = [];
        
        if ($features['cyclomatic_complexity'] > 10) {
            $recommendations[] = 'Consider breaking down complex methods into smaller functions';
        }
        
        if ($features['comment_ratio'] < 10) {
            $recommendations[] = 'Add more comments to improve code documentation';
        }
        
        if ($features['indentation_consistency'] < 80) {
            $recommendations[] = 'Improve code formatting and indentation consistency';
        }
        
        if ($features['naming_convention_score'] < 70) {
            $recommendations[] = 'Use more descriptive variable and function names';
        }
        
        return $recommendations;
    }

    private function getUserCodeHistory(int $userId): \Illuminate\Support\Collection
    {
        return CodeSubmission::where('user_id', $userId)
            ->with('analysisResult')
            ->orderBy('created_at')
            ->get();
    }

    private function analyzeStrengths($history): array
    {
        $strengths = [];
        $avgScore = $history->avg(function ($sub) {
            return $sub->analysisResult->efficiency_score ?? 0;
        });
        
        if ($avgScore > 80) $strengths[] = 'high_code_quality';
        if ($history->count() > 20) $strengths[] = 'consistent_practice';
        if ($history->unique('language')->count() > 2) $strengths[] = 'language_diversity';
        
        return $strengths;
    }

    private function analyzeWeaknesses($history): array
    {
        $weaknesses = [];
        
        $recentScores = $history->take(-10)->map(function ($sub) {
            return $sub->analysisResult->efficiency_score ?? 0;
        });
        
        if ($recentScores->avg() < 60) $weaknesses[] = 'code_quality';
        if ($history->where('status', 'failed')->count() > 3) $weaknesses[] = 'error_handling';
        if ($history->unique('language')->count() == 1) $weaknesses[] = 'language_exploration';
        
        return $weaknesses;
    }

    private function assessSkillLevel($history): string
    {
        $avgScore = $history->avg(function ($sub) {
            return $sub->analysisResult->efficiency_score ?? 0;
        });
        
        if ($avgScore > 90) return 'expert';
        if ($avgScore > 75) return 'advanced';
        if ($avgScore > 60) return 'intermediate';
        return 'beginner';
    }

    private function generateLearningTopics(array $weaknesses): array
    {
        $topics = [];
        
        foreach ($weaknesses as $weakness) {
            switch ($weakness) {
                case 'code_quality':
                    $topics[] = ['topic' => 'Clean Code Principles', 'priority' => 'high'];
                    $topics[] = ['topic' => 'Design Patterns', 'priority' => 'medium'];
                    break;
                case 'error_handling':
                    $topics[] = ['topic' => 'Exception Handling Best Practices', 'priority' => 'high'];
                    break;
                case 'language_exploration':
                    $topics[] = ['topic' => 'New Programming Languages', 'priority' => 'medium'];
                    break;
            }
        }
        
        return $topics;
    }

    private function calculateNextMilestone($history): array
    {
        $currentLevel = $this->assessSkillLevel($history);
        $levels = ['beginner', 'intermediate', 'advanced', 'expert'];
        $currentIndex = array_search($currentLevel, $levels);
        
        if ($currentIndex < count($levels) - 1) {
            return [
                'level' => $levels[$currentIndex + 1],
                'target_score' => $currentIndex == 0 ? 65 : ($currentIndex == 1 ? 80 : 95),
                'estimated_submissions' => 10 + ($currentIndex * 5),
            ];
        }
        
        return ['level' => 'master', 'target_score' => 100, 'estimated_submissions' => 0];
    }

    private function estimateTimeToMastery($history): array
    {
        $submissionRate = $history->count() / max($history->first()?->created_at->diffInDays(now()), 1);
        $nextMilestone = $this->calculateNextMilestone($history);
        
        $daysNeeded = $nextMilestone['estimated_submissions'] / max($submissionRate, 0.1);
        
        return [
            'days' => ceil($daysNeeded),
            'weeks' => ceil($daysNeeded / 7),
            'months' => ceil($daysNeeded / 30),
        ];
    }

    private function generateChallenges(array $strengths, array $weaknesses): array
    {
        $challenges = [];
        
        if (in_array('high_code_quality', $strengths)) {
            $challenges[] = ['type' => 'advanced', 'title' => 'Optimize Legacy Code', 'description' => 'Refactor a complex legacy codebase'];
        }
        
        if (in_array('code_quality', $weaknesses)) {
            $challenges[] = ['type' => 'foundational', 'title' => 'Code Quality Bootcamp', 'description' => 'Complete 5 clean code exercises'];
        }
        
        return $challenges;
    }

    private function findSimilarCode(string $code): \Illuminate\Support\Collection
    {
        // Simplified similarity detection
        $codeHash = md5($code);
        $codeWords = array_unique(str_word_count(strtolower(preg_replace('/[^a-zA-Z]/', ' ', $code)), 1));
        
        return CodeSubmission::where('id', '!=', optional(auth()->user())->id)
            ->get()
            ->map(function ($submission) use ($codeWords) {
                $submissionWords = array_unique(str_word_count(strtolower(preg_replace('/[^a-zA-Z]/', ' ', $submission->code_content)), 1));
                $commonWords = array_intersect($codeWords, $submissionWords);
                $totalWords = array_unique(array_merge($codeWords, $submissionWords));
                
                $submission->similarity = count($totalWords) > 0 ? (count($commonWords) / count($totalWords)) * 100 : 0;
                return $submission;
            })
            ->filter(function ($submission) {
                return $submission->similarity > 70; // Threshold for similarity
            })
            ->sortByDesc('similarity');
    }

    private function calculateSimilarity(string $code, $similarSubmissions): float
    {
        return $similarSubmissions->first()?->similarity ?? 0;
    }

    private function isPlagiarized($similarSubmissions): bool
    {
        return $similarSubmissions->where('similarity', '>', 85)->count() > 0;
    }

    private function calculateConfidence($similarSubmissions): float
    {
        if ($similarSubmissions->isEmpty()) return 0;
        
        $avgSimilarity = $similarSubmissions->avg('similarity');
        return min(100, $avgSimilarity * 1.2);
    }
}
