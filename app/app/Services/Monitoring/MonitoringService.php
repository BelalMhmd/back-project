<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class MonitoringService
{
    private array $metrics = [];
    private string $metricsPrefix = 'metrics:';

    public function recordMetric(string $name, float $value, array $tags = []): void
    {
        $metric = [
            'name' => $name,
            'value' => $value,
            'tags' => $tags,
            'timestamp' => now()->timestamp,
        ];

        $this->metrics[] = $metric;
        $this->storeMetric($metric);
        $this->checkAlerts($metric);
    }

    public function incrementCounter(string $name, array $tags = []): void
    {
        $key = $this->getMetricKey($name, $tags);
        Redis::incr($key);
        Redis::expire($key, 3600); // 1 hour TTL
    }

    public function recordTiming(string $name, float $duration, array $tags = []): void
    {
        $this->recordMetric($name . '_duration', $duration, $tags);
        
        // Also record histogram data
        $key = $this->getMetricKey($name . '_histogram', $tags);
        Redis::lpush($key, $duration);
        Redis::ltrim($key, 0, 999); // Keep last 1000 values
        Redis::expire($key, 3600);
    }

    public function getMetricsSummary(): array
    {
        return [
            'request_count' => $this->getTotalRequests(),
            'average_response_time' => $this->getAverageResponseTime(),
            'error_rate' => $this->getErrorRate(),
            'active_users' => $this->getActiveUsers(),
            'system_health' => $this->getSystemHealth(),
            'top_endpoints' => $this->getTopEndpoints(),
            'memory_usage' => $this->getMemoryUsage(),
            'cpu_usage' => $this->getCpuUsage(),
        ];
    }

    public function createAlert(string $name, callable $condition, array $config = []): void
    {
        $alert = [
            'name' => $name,
            'condition' => $condition,
            'config' => array_merge([
                'threshold' => null,
                'severity' => 'warning',
                'cooldown' => 300, // 5 minutes
            ], $config),
            'last_triggered' => null,
        ];

        $this->storeAlert($alert);
    }

    public function checkSystemHealth(): array
    {
        $health = [
            'database' => $this->checkDatabaseHealth(),
            'redis' => $this->checkRedisHealth(),
            'queue' => $this->checkQueueHealth(),
            'storage' => $this->checkStorageHealth(),
            'external_services' => $this->checkExternalServicesHealth(),
        ];

        $overallHealth = collect($health)->every(fn ($status) => $status['status'] === 'healthy');
        
        return [
            'overall' => $overallHealth ? 'healthy' : 'degraded',
            'checks' => $health,
            'timestamp' => now()->toISOString(),
        ];
    }

    private function storeMetric(array $metric): void
    {
        $key = $this->metricsPrefix . $metric['name'];
        Redis::lpush($key, json_encode($metric));
        Redis->ltrim($key, 0, 999); // Keep last 1000 metrics
        Redis->expire($key, 86400); // 24 hours TTL
    }

    private function getMetricKey(string $name, array $tags): string
    {
        $tagString = empty($tags) ? '' : ':' . implode(':', array_map(
            fn ($k, $v) => "{$k}:{$v}",
            array_keys($tags),
            $tags
        ));
        
        return $this->metricsPrefix . $name . $tagString;
    }

    private function checkAlerts(array $metric): void
    {
        $alerts = $this->getAlerts();
        
        foreach ($alerts as $alert) {
            if (call_user_func($alert['condition'], $metric)) {
                $this->triggerAlert($alert, $metric);
            }
        }
    }

    private function triggerAlert(array $alert, array $metric): void
    {
        $cooldown = $alert['config']['cooldown'];
        $lastTriggered = $alert['last_triggered'];
        
        if ($lastTriggered && (time() - $lastTriggered) < $cooldown) {
            return; // Still in cooldown
        }

        $alertData = [
            'alert_name' => $alert['name'],
            'metric' => $metric,
            'severity' => $alert['config']['severity'],
            'timestamp' => now()->toISOString(),
        ];

        Log::warning('Alert triggered', $alertData);
        $this->sendNotification($alertData);
        
        // Update last triggered time
        $alert['last_triggered'] = time();
        $this->storeAlert($alert);
    }

    private function sendNotification(array $alertData): void
    {
        // In production, this would send to Slack, email, SMS, etc.
        Log::critical('Monitoring Alert', $alertData);
    }

    private function getTotalRequests(): int
    {
        return (int) Redis::get($this->metricsPrefix . 'total_requests') ?? 0;
    }

    private function getAverageResponseTime(): float
    {
        $key = $this->metricsPrefix . 'request_duration_histogram';
        $durations = Redis::lrange($key, 0, -1);
        
        if (empty($durations)) return 0;
        
        return array_sum($durations) / count($durations);
    }

    private function getErrorRate(): float
    {
        $total = $this->getTotalRequests();
        $errors = (int) Redis->get($this->metricsPrefix . 'error_count') ?? 0;
        
        return $total > 0 ? ($errors / $total) * 100 : 0;
    }

    private function getActiveUsers(): int
    {
        return Redis::scard('active_users');
    }

    private function getSystemHealth(): string
    {
        $health = $this->checkSystemHealth();
        return $health['overall'];
    }

    private function getTopEndpoints(): array
    {
        // This would typically query a time-series database
        return [
            ['endpoint' => '/api/submit-code', 'requests' => 150],
            ['endpoint' => '/api/my-projects', 'requests' => 120],
            ['endpoint' => '/api/analytics/dashboard', 'requests' => 85],
        ];
    }

    private function getMemoryUsage(): array
    {
        return [
            'used' => memory_get_usage(true),
            'peak' => memory_get_peak_usage(true),
            'limit' => ini_get('memory_limit'),
        ];
    }

    private function getCpuUsage(): float
    {
        // Simplified CPU usage calculation
        $load = sys_getloadavg();
        return $load ? $load[0] : 0;
    }

    private function checkDatabaseHealth(): array
    {
        try {
            \DB::select('SELECT 1');
            return ['status' => 'healthy', 'response_time' => 10];
        } catch (\Exception $e) {
            return ['status' => 'unhealthy', 'error' => $e->getMessage()];
        }
    }

    private function checkRedisHealth(): array
    {
        try {
            Redis::ping();
            return ['status' => 'healthy', 'response_time' => 5];
        } catch (\Exception $e) {
            return ['status' => 'unhealthy', 'error' => $e->getMessage()];
        }
    }

    private function checkQueueHealth(): array
    {
        try {
            $failedJobs = \DB::table('failed_jobs')->count();
            $pendingJobs = \DB::table('jobs')->count();
            
            $status = 'healthy';
            if ($failedJobs > 100) $status = 'degraded';
            if ($failedJobs > 500) $status = 'unhealthy';
            
            return [
                'status' => $status,
                'failed_jobs' => $failedJobs,
                'pending_jobs' => $pendingJobs,
            ];
        } catch (\Exception $e) {
            return ['status' => 'unhealthy', 'error' => $e->getMessage()];
        }
    }

    private function checkStorageHealth(): array
    {
        $freeSpace = disk_free_space(storage_path());
        $totalSpace = disk_total_space(storage_path());
        
        $usagePercent = $totalSpace > 0 ? (($totalSpace - $freeSpace) / $totalSpace) * 100 : 0;
        
        $status = 'healthy';
        if ($usagePercent > 80) $status = 'degraded';
        if ($usagePercent > 95) $status = 'unhealthy';
        
        return [
            'status' => $status,
            'usage_percent' => round($usagePercent, 2),
            'free_space' => $freeSpace,
            'total_space' => $totalSpace,
        ];
    }

    private function checkExternalServicesHealth(): array
    {
        $services = [];
        
        // Check OpenAI API
        try {
            $response = \Http::timeout(5)->get('https://api.openai.com/v1/models');
            $services['openai'] = [
                'status' => $response->successful() ? 'healthy' : 'unhealthy',
                'response_time' => $response->handlerStats()['total_time'] ?? null,
            ];
        } catch (\Exception $e) {
            $services['openai'] = ['status' => 'unhealthy', 'error' => $e->getMessage()];
        }
        
        // Check Pusher
        try {
            $response = \Http::timeout(5)->get('https://api.pusherapp.com');
            $services['pusher'] = [
                'status' => $response->successful() ? 'healthy' : 'unhealthy',
                'response_time' => $response->handlerStats()['total_time'] ?? null,
            ];
        } catch (\Exception $e) {
            $services['pusher'] = ['status' => 'unhealthy', 'error' => $e->getMessage()];
        }
        
        return $services;
    }

    private function storeAlert(array $alert): void
    {
        $key = $this->metricsPrefix . 'alerts:' . $alert['name'];
        Redis::setex($key, 86400, json_encode($alert));
    }

    private function getAlerts(): array
    {
        $keys = Redis::keys($this->metricsPrefix . 'alerts:*');
        $alerts = [];
        
        foreach ($keys as $key) {
            $alert = json_decode(Redis::get($key), true);
            if ($alert) {
                $alerts[] = $alert;
            }
        }
        
        return $alerts;
    }
}
