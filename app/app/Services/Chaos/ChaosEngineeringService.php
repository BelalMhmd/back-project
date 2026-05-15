<?php

namespace App\Services\Chaos;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Http;

class ChaosEngineeringService
{
    private array $experiments = [];
    private bool $enabled = false;

    public function __construct()
    {
        $this->enabled = config('chaos.enabled', false);
    }

    public function enableChaosMode(): void
    {
        $this->enabled = true;
        Cache::put('chaos_mode_enabled', true, now()->addHours(1));
        Log::warning('Chaos mode enabled');
    }

    public function disableChaosMode(): void
    {
        $this->enabled = false;
        Cache::forget('chaos_mode_enabled');
        Log::info('Chaos mode disabled');
    }

    public function isChaosModeEnabled(): bool
    {
        return $this->enabled || Cache::get('chaos_mode_enabled', false);
    }

    public function injectLatency(string $service, int $milliseconds, float $probability = 0.1): void
    {
        if (!$this->isChaosModeEnabled()) return;

        if (random_int(1, 100) <= ($probability * 100)) {
            Log::info("Injecting {$milliseconds}ms latency into {$service}");
            usleep($milliseconds * 1000);
        }
    }

    public function injectError(string $service, string $errorType, float $probability = 0.05): void
    {
        if (!$this->isChaosModeEnabled()) return;

        if (random_int(1, 100) <= ($probability * 100)) {
            Log::warning("Injecting {$errorType} error into {$service}");
            
            switch ($errorType) {
                case 'database':
                    throw new \Exception('Database connection failed (chaos experiment)');
                case 'cache':
                    Cache::flush();
                    break;
                case 'external_api':
                    throw new \Exception('External API unavailable (chaos experiment)');
                case 'memory':
                    // Simulate memory pressure
                    $largeArray = array_fill(0, 1000000, str_repeat('x', 100));
                    unset($largeArray);
                    break;
            }
        }
    }

    public function simulateCircuitBreaker(string $service): bool
    {
        if (!$this->isChaosModeEnabled()) return true;

        $failureCount = Cache::get("chaos_failures_{$service}", 0);
        
        if ($failureCount > 5) {
            Log::warning("Circuit breaker open for {$service} (chaos experiment)");
            return false;
        }

        if (random_int(1, 100) <= 10) { // 10% failure rate
            Cache::increment("chaos_failures_{$service}");
            Cache::put("chaos_failures_{$service}", $failureCount + 1, now()->addMinutes(5));
            return false;
        }

        // Reset failure count on success
        Cache::forget("chaos_failures_{$service}");
        return true;
    }

    public function simulateRateLimit(string $endpoint, int $limit = 10): bool
    {
        if (!$this->isChaosModeEnabled()) return true;

        $key = "chaos_rate_limit_{$endpoint}";
        $current = Cache::get($key, 0);

        if ($current >= $limit) {
            Log::warning("Rate limit exceeded for {$endpoint} (chaos experiment)");
            return false;
        }

        Cache::put($key, $current + 1, now()->addMinute());
        return true;
    }

    public function simulateResourceExhaustion(string $resource): void
    {
        if (!$this->isChaosModeEnabled()) return;

        switch ($resource) {
            case 'disk':
                $this->simulateDiskFull();
                break;
            case 'memory':
                $this->simulateMemoryExhaustion();
                break;
            case 'connections':
                $this->simulateConnectionExhaustion();
                break;
        }
    }

    private function simulateDiskFull(): void
    {
        Log::warning('Simulating disk full scenario');
        $tempFile = storage_path('app/chaos_disk_fill.tmp');
        
        try {
            // Create a large temporary file
            $file = fopen($tempFile, 'w');
            for ($i = 0; $i < 1000; $i++) {
                fwrite($file, str_repeat('x', 1024 * 1024)); // 1MB chunks
            }
            fclose($file);
            
            // Clean up after 30 seconds
            dispatch(function () use ($tempFile) {
                sleep(30);
                if (file_exists($tempFile)) {
                    unlink($tempFile);
                }
            })->delay(now()->addSeconds(30));
        } catch (\Exception $e) {
            Log::error('Failed to simulate disk full', ['error' => $e->getMessage()]);
        }
    }

    private function simulateMemoryExhaustion(): void
    {
        Log::warning('Simulating memory exhaustion');
        
        try {
            // Allocate memory temporarily
            $memoryHog = [];
            for ($i = 0; $i < 100; $i++) {
                $memoryHog[] = str_repeat('x', 1024 * 1024); // 1MB each
            }
            
            // Clean up after 10 seconds
            dispatch(function () use (&$memoryHog) {
                sleep(10);
                unset($memoryHog);
            })->delay(now()->addSeconds(10));
        } catch (\Exception $e) {
            Log::error('Failed to simulate memory exhaustion', ['error' => $e->getMessage()]);
        }
    }

    private function simulateConnectionExhaustion(): void
    {
        Log::warning('Simulating connection pool exhaustion');
        
        try {
            // Create multiple database connections
            $connections = [];
            for ($i = 0; $i < 50; $i++) {
                $connections[] = \DB::connection("chaos_{$i}");
            }
            
            // Clean up after 20 seconds
            dispatch(function () use (&$connections) {
                sleep(20);
                foreach ($connections as $connection) {
                    $connection->disconnect();
                }
            })->delay(now()->addSeconds(20));
        } catch (\Exception $e) {
            Log::error('Failed to simulate connection exhaustion', ['error' => $e->getMessage()]);
        }
    }

    public function runChaosExperiment(string $experimentName, array $config = []): array
    {
        if (!$this->isChaosModeEnabled()) {
            return ['status' => 'skipped', 'reason' => 'Chaos mode not enabled'];
        }

        Log::info("Starting chaos experiment: {$experimentName}", $config);

        $startTime = microtime(true);
        $results = [
            'experiment' => $experimentName,
            'config' => $config,
            'start_time' => $startTime,
            'status' => 'running',
        ];

        try {
            switch ($experimentName) {
                case 'database_latency':
                    $this->injectLatency('database', $config['latency'] ?? 1000, $config['probability'] ?? 0.3);
                    break;
                case 'cache_failure':
                    $this->injectError('cache', 'cache_miss', $config['probability'] ?? 0.5);
                    break;
                case 'api_failure':
                    $this->injectError('external_api', 'api_error', $config['probability'] ?? 0.2);
                    break;
                case 'circuit_breaker':
                    $this->simulateCircuitBreaker($config['service'] ?? 'external_api');
                    break;
                case 'rate_limit':
                    $this->simulateRateLimit($config['endpoint'] ?? '/api/submit-code', $config['limit'] ?? 5);
                    break;
                case 'resource_exhaustion':
                    $this->simulateResourceExhaustion($config['resource'] ?? 'memory');
                    break;
                default:
                    throw new \Exception("Unknown chaos experiment: {$experimentName}");
            }

            $results['status'] = 'completed';
            $results['duration'] = microtime(true) - $startTime;
            $results['message'] = "Chaos experiment {$experimentName} completed successfully";

        } catch (\Exception $e) {
            $results['status'] = 'failed';
            $results['duration'] = microtime(true) - $startTime;
            $results['error'] = $e->getMessage();
            Log::error("Chaos experiment failed: {$experimentName}", ['error' => $e->getMessage()]);
        }

        return $results;
    }

    public function getSystemHealthMetrics(): array
    {
        return [
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true),
            'disk_usage' => [
                'free' => disk_free_space(storage_path()),
                'total' => disk_total_space(storage_path()),
            ],
            'active_connections' => Redis::connection()->info()['connected_clients'] ?? 0,
            'cache_hit_rate' => $this->calculateCacheHitRate(),
            'chaos_mode' => $this->isChaosModeEnabled(),
        ];
    }

    private function calculateCacheHitRate(): float
    {
        try {
            $stats = Redis::connection()->info('stats');
            $hits = $stats['keyspace_hits'] ?? 0;
            $misses = $stats['keyspace_misses'] ?? 0;
            $total = $hits + $misses;
            
            return $total > 0 ? ($hits / $total) * 100 : 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    public function createHypothesis(string $service, string $expectedBehavior, string $chaosScenario): array
    {
        return [
            'id' => uniqid('hypothesis_'),
            'service' => $service,
            'expected_behavior' => $expectedBehavior,
            'chaos_scenario' => $chaosScenario,
            'status' => 'pending',
            'created_at' => now()->toISOString(),
        ];
    }

    public function validateHypothesis(string $hypothesisId, array $results): bool
    {
        // This would contain logic to validate if the system behaved as expected
        // during the chaos experiment
        Log::info("Validating hypothesis {$hypothesisId}", $results);
        
        // For now, return true if the experiment completed
        return $results['status'] === 'completed';
    }
}
