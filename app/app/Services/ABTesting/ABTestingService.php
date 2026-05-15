<?php

namespace App\Services\ABTesting;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ABTestingService
{
    private array $experiments = [];
    private string $userId;

    public function __construct()
    {
        $this->userId = auth()->id() ?? session()->getId();
        $this->loadExperiments();
    }

    private function loadExperiments(): void
    {
        $this->experiments = [
            'code_analysis_algorithm' => [
                'name' => 'Code Analysis Algorithm',
                'variants' => [
                    'control' => ['weight' => 50, 'algorithm' => 'basic'],
                    'variant_a' => ['weight' => 25, 'algorithm' => 'ml_enhanced'],
                    'variant_b' => ['weight' => 25, 'algorithm' => 'ai_powered'],
                ],
                'traffic_allocation' => 100,
                'status' => 'active',
            ],
            'ui_color_scheme' => [
                'name' => 'UI Color Scheme',
                'variants' => [
                    'control' => ['weight' => 50, 'theme' => 'light'],
                    'variant_a' => ['weight' => 50, 'theme' => 'dark'],
                ],
                'traffic_allocation' => 100,
                'status' => 'active',
            ],
            'recommendation_engine' => [
                'name' => 'Recommendation Engine',
                'variants' => [
                    'control' => ['weight' => 33, 'engine' => 'rule_based'],
                    'variant_a' => ['weight' => 33, 'engine' => 'collaborative_filtering'],
                    'variant_b' => ['weight' => 34, 'engine' => 'hybrid_ml'],
                ],
                'traffic_allocation' => 100,
                'status' => 'active',
            ],
        ];
    }

    public function getVariant(string $experimentName): string
    {
        if (!isset($this->experiments[$experimentName])) {
            return 'control';
        }

        $experiment = $this->experiments[$experimentName];
        
        if ($experiment['status'] !== 'active') {
            return 'control';
        }

        // Check if user is already assigned
        $cacheKey = "ab_test_{$experimentName}_{$this->userId}";
        $assignedVariant = Cache::get($cacheKey);

        if ($assignedVariant) {
            return $assignedVariant;
        }

        // Assign new variant based on weights
        $variant = $this->assignVariant($experiment['variants']);
        
        // Store assignment for consistency
        Cache::put($cacheKey, $variant, now()->addDays(30));

        // Track assignment
        $this->trackAssignment($experimentName, $variant);

        return $variant;
    }

    private function assignVariant(array $variants): string
    {
        $totalWeight = array_sum(array_column($variants, 'weight'));
        $random = random_int(1, $totalWeight);
        
        $currentWeight = 0;
        foreach ($variants as $variantName => $variant) {
            $currentWeight += $variant['weight'];
            if ($random <= $currentWeight) {
                return $variantName;
            }
        }

        return 'control';
    }

    public function getExperimentConfig(string $experimentName): array
    {
        $variant = $this->getVariant($experimentName);
        
        return array_merge(
            $this->experiments[$experimentName]['variants'][$variant],
            ['variant_name' => $variant]
        );
    }

    public function trackConversion(string $experimentName, string $conversionType, mixed $value = null): void
    {
        if (!$this->isUserInExperiment($experimentName)) {
            return;
        }

        $variant = $this->getVariant($experimentName);
        
        $conversion = [
            'experiment' => $experimentName,
            'variant' => $variant,
            'user_id' => $this->userId,
            'conversion_type' => $conversionType,
            'value' => $value,
            'timestamp' => now()->toISOString(),
        ];

        // Store conversion
        $this->storeConversion($conversion);
        
        Log::info('A/B Test Conversion', $conversion);
    }

    public function trackEvent(string $experimentName, string $eventType, array $metadata = []): void
    {
        if (!$this->isUserInExperiment($experimentName)) {
            return;
        }

        $variant = $this->getVariant($experimentName);
        
        $event = [
            'experiment' => $experimentName,
            'variant' => $variant,
            'user_id' => $this->userId,
            'event_type' => $eventType,
            'metadata' => $metadata,
            'timestamp' => now()->toISOString(),
        ];

        // Store event
        $this->storeEvent($event);
    }

    private function isUserInExperiment(string $experimentName): bool
    {
        return Cache::has("ab_test_{$experimentName}_{$this->userId}");
    }

    private function trackAssignment(string $experimentName, string $variant): void
    {
        $assignment = [
            'experiment' => $experimentName,
            'variant' => $variant,
            'user_id' => $this->userId,
            'timestamp' => now()->toISOString(),
        ];

        $this->storeAssignment($assignment);
    }

    private function storeAssignment(array $assignment): void
    {
        $key = "ab_assignments_" . date('Y-m-d');
        $assignments = Cache::get($key, []);
        $assignments[] = $assignment;
        Cache::put($key, $assignments, now()->addDays(7));
    }

    private function storeConversion(array $conversion): void
    {
        $key = "ab_conversions_" . date('Y-m-d');
        $conversions = Cache::get($key, []);
        $conversions[] = $conversion;
        Cache::put($key, $conversions, now()->addDays(30));
    }

    private function storeEvent(array $event): void
    {
        $key = "ab_events_" . date('Y-m-d');
        $events = Cache::get($key, []);
        $events[] = $event;
        Cache::put($key, $events, now()->addDays(7));
    }

    public function getExperimentResults(string $experimentName, int $days = 30): array
    {
        $results = [
            'experiment' => $experimentName,
            'period' => $days . ' days',
            'variants' => [],
            'total_users' => 0,
            'total_conversions' => 0,
        ];

        $endDate = now();
        $startDate = $endDate->copy()->subDays($days);

        // Collect data for the period
        for ($date = $startDate->copy(); $date <= $endDate; $date->addDay()) {
            $dateKey = $date->format('Y-m-d');
            
            $assignments = Cache::get("ab_assignments_{$dateKey}", []);
            $conversions = Cache::get("ab_conversions_{$dateKey}", []);

            $this->processDailyData($results, $assignments, $conversions);
        }

        // Calculate metrics
        foreach ($results['variants'] as $variantName => &$variantData) {
            $variantData['conversion_rate'] = $variantData['users'] > 0 
                ? ($variantData['conversions'] / $variantData['users']) * 100 
                : 0;
            $variantData['average_value'] = $variantData['conversions'] > 0 
                ? $variantData['total_value'] / $variantData['conversions'] 
                : 0;
        }

        // Determine winner
        $results['winner'] = $this->determineWinner($results['variants']);

        return $results;
    }

    private function processDailyData(array &$results, array $assignments, array $conversions): void
    {
        // Process assignments
        foreach ($assignments as $assignment) {
            if ($assignment['experiment'] !== $results['experiment']) {
                continue;
            }

            $variant = $assignment['variant'];
            if (!isset($results['variants'][$variant])) {
                $results['variants'][$variant] = [
                    'users' => 0,
                    'conversions' => 0,
                    'total_value' => 0,
                ];
            }

            $results['variants'][$variant]['users']++;
            $results['total_users']++;
        }

        // Process conversions
        foreach ($conversions as $conversion) {
            if ($conversion['experiment'] !== $results['experiment']) {
                continue;
            }

            $variant = $conversion['variant'];
            if (isset($results['variants'][$variant])) {
                $results['variants'][$variant]['conversions']++;
                $results['variants'][$variant]['total_value'] += $conversion['value'] ?? 0;
                $results['total_conversions']++;
            }
        }
    }

    private function determineWinner(array $variants): ?string
    {
        $bestVariant = null;
        $bestRate = 0;

        foreach ($variants as $variantName => $variantData) {
            if ($variantData['conversion_rate'] > $bestRate) {
                $bestRate = $variantData['conversion_rate'];
                $bestVariant = $variantName;
            }
        }

        return $bestVariant;
    }

    public function createExperiment(string $name, array $variants, int $trafficAllocation = 100): void
    {
        $this->experiments[$name] = [
            'name' => $name,
            'variants' => $variants,
            'traffic_allocation' => $trafficAllocation,
            'status' => 'active',
            'created_at' => now()->toISOString(),
        ];

        Log::info("A/B Test experiment created: {$name}", [
            'variants' => array_keys($variants),
            'traffic_allocation' => $trafficAllocation,
        ]);
    }

    public function stopExperiment(string $experimentName): void
    {
        if (isset($this->experiments[$experimentName])) {
            $this->experiments[$experimentName]['status'] = 'stopped';
            
            Log::info("A/B Test experiment stopped: {$experimentName}");
        }
    }

    public function getActiveExperiments(): array
    {
        return array_filter($this->experiments, function ($experiment) {
            return $experiment['status'] === 'active';
        });
    }

    public function getUserAssignments(): array
    {
        $assignments = [];
        
        foreach ($this->experiments as $experimentName => $experiment) {
            if ($experiment['status'] === 'active' && $this->isUserInExperiment($experimentName)) {
                $assignments[$experimentName] = [
                    'variant' => $this->getVariant($experimentName),
                    'config' => $this->getExperimentConfig($experimentName),
                ];
            }
        }

        return $assignments;
    }

    public function shouldShowFeature(string $featureName): bool
    {
        return $this->getVariant($featureName) !== 'control';
    }

    public function getFeatureConfig(string $featureName): array
    {
        return $this->getExperimentConfig($featureName);
    }
}
