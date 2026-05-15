<?php

namespace App\Services\AI;

use App\Models\CodeSubmission;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CodeAnalysisService
{
    private $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.ai.url', 'http://127.0.0.1:8001');
    }

    public function analyzeCode(CodeSubmission $submission): array
    {
        Log::info('AI Analysis Request to Python:', [
            'url' => $this->baseUrl . '/optimize',
            'submission_id' => $submission->id,
            'language' => $submission->language
        ]);

        try {
            $response = Http::timeout(60)->post($this->baseUrl . '/optimize', [
                'code'     => $submission->code_content,
                'language' => $submission->language,
            ]);

            Log::info('Python API Status:', ['status' => $response->status()]);

            // إذا كان هناك خطأ في الكود المرسل (Syntax Error)
            if ($response->status() === 422) {
                $errorData = $response->json();
                return [
                    'efficiency_score' => 0,
                    'issues_found'     => [
                        ['type' => 'error', 'description' => $errorData['detail'] ?? 'Syntax Error', 'line' => null]
                    ],
                    'suggestions'      => [],
                    'optimized_code'   => $submission->code_content,
                    'raw_output'       => $response->body(),
                ];
            }

            if (!$response->successful()) {
                Log::error('Python API Error Response:', ['body' => $response->body()]);
                throw new \Exception('AI service error: ' . $response->body());
            }

            $data = $response->json();
            Log::info('Data received from Python Server:', ['data' => $data]);

            return $this->parseAIResponse($data);

        } catch (\Exception $e) {
            Log::error('Connection to Python API failed:', ['message' => $e->getMessage()]);
            return $this->getFallbackAnalysis($submission);
        }
    }

    public function optimizeCode(CodeSubmission $submission): array
    {
        // هذه الدالة تستخدم نفس المسار /optimize
        return $this->analyzeCode($submission);
    }

    private function parseAIResponse(array $response): array
    {
        // 'loops' from Python can be an integer (loop count), not an array of issues.
        // We normalize it to always be an array here.
        $loopsRaw  = $response['loops'] ?? [];
        $issuesFound = is_array($loopsRaw)
            ? $loopsRaw
            : [['type' => 'info', 'description' => "Loops detected: {$loopsRaw}", 'line' => null]];

        $suggestionsRaw = $response['suggestions'] ?? [];
        $suggestions = is_array($suggestionsRaw) ? $suggestionsRaw : [];

        return [
            'efficiency_score' => $response['complexity'] ?? 70,
            'issues_found'     => $issuesFound,
            'suggestions'      => $suggestions,
            'optimized_code'   => $response['optimized_code'] ?? '',
            'valid'            => $response['valid'] ?? true,
            'raw_output'       => json_encode($response),
        ];
    }

    private function getFallbackAnalysis(CodeSubmission $submission): array
    {
        return [
            'efficiency_score' => 70,
            'issues_found'     => [
                ['type' => 'info', 'description' => 'AI service unavailable', 'line' => null],
            ],
            'suggestions'      => [
                ['title' => 'AI Integration', 'description' => 'Make sure Python API is running'],
            ],
            'optimized_code'   => $submission->code_content,
            'raw_output'       => 'Fallback analysis',
        ];
    }
}