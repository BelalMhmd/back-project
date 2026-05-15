<?php

namespace App\Services\Microservices;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class ServiceRegistry
{
    private array $services = [];
    private array $healthChecks = [];

    public function register(string $serviceName, string $baseUrl, array $options = []): void
    {
        $this->services[$serviceName] = array_merge([
            'base_url' => $baseUrl,
            'timeout' => 30,
            'retries' => 3,
            'circuit_breaker_threshold' => 5,
            'circuit_breaker_timeout' => 60,
        ], $options);

        $this->healthChecks[$serviceName] = [
            'failures' => 0,
            'last_failure' => null,
            'status' => 'healthy',
        ];
    }

    public function call(string $serviceName, string $endpoint, array $data = [], string $method = 'POST'): array
    {
        $service = $this->services[$serviceName] ?? null;
        if (!$service) {
            throw new \Exception("Service {$serviceName} not registered");
        }

        if ($this->isCircuitOpen($serviceName)) {
            throw new \Exception("Circuit breaker open for service {$serviceName}");
        }

        $url = $service['base_url'] . $endpoint;
        $maxRetries = $service['retries'];
        $attempt = 0;

        while ($attempt < $maxRetries) {
            try {
                $response = Http::timeout($service['timeout'])
                    ->withHeaders([
                        'X-Service-Request-ID' => uniqid(),
                        'X-Request-Timestamp' => now()->toISOString(),
                    ])
                    ->{$method}($url, $data);

                if ($response->successful()) {
                    $this->recordSuccess($serviceName);
                    return $response->json();
                }

                throw new \Exception("Service returned status: {$response->status()}");
            } catch (\Exception $e) {
                $attempt++;
                $this->recordFailure($serviceName);

                if ($attempt >= $maxRetries) {
                    throw $e;
                }

                usleep(100000 * $attempt); // Exponential backoff
            }
        }

        throw new \Exception("Failed to call service {$serviceName} after {$maxRetries} attempts");
    }

    private function isCircuitOpen(string $serviceName): bool
    {
        $health = $this->healthChecks[$serviceName];
        
        if ($health['failures'] >= $this->services[$serviceName]['circuit_breaker_threshold']) {
            if ($health['last_failure'] && 
                now()->diffInSeconds($health['last_failure']) < $this->services[$serviceName]['circuit_breaker_timeout']) {
                return true;
            }
            // Reset circuit breaker
            $this->healthChecks[$serviceName]['failures'] = 0;
            $this->healthChecks[$serviceName]['status'] = 'healthy';
        }

        return false;
    }

    private function recordSuccess(string $serviceName): void
    {
        $this->healthChecks[$serviceName]['failures'] = 0;
        $this->healthChecks[$serviceName]['status'] = 'healthy';
    }

    private function recordFailure(string $serviceName): void
    {
        $this->healthChecks[$serviceName]['failures']++;
        $this->healthChecks[$serviceName]['last_failure'] = now();
        
        if ($this->healthChecks[$serviceName]['failures'] >= 
            $this->services[$serviceName]['circuit_breaker_threshold']) {
            $this->healthChecks[$serviceName]['status'] = 'circuit_open';
        }
    }

    public function getServiceHealth(): array
    {
        return $this->healthChecks;
    }

    public function getServices(): array
    {
        return $this->services;
    }
}
