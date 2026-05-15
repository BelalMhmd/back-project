<?php

namespace App\Providers;

use App\Services\Events\EventBus;
use App\Services\WebSocket\RealTimeService;
use App\Services\Monitoring\MonitoringService;
use Illuminate\Support\ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EventBus::class, function ($app) {
            return new EventBus();
        });

        $this->app->singleton(RealTimeService::class, function ($app) {
            return new RealTimeService();
        });

        $this->app->singleton(MonitoringService::class, function ($app) {
            return new MonitoringService();
        });
    }

    public function boot(): void
    {
        $eventBus = $this->app->make(EventBus::class);
        $realTimeService = $this->app->make(RealTimeService::class);
        $monitoringService = $this->app->make(MonitoringService::class);

        // Subscribe to events and handle them
        $eventBus->subscribe('code_submitted', function ($event) use ($monitoringService) {
            $monitoringService->incrementCounter('code_submissions');
        });

        $eventBus->subscribe('analysis_completed', function ($event) use ($monitoringService, $realTimeService) {
            $monitoringService->incrementCounter('analysis_completed');
            
            // Send real-time notification
            $realTimeService->broadcastNotification(
                $event['data']['user_id'],
                'analysis_completed',
                'Your code analysis is ready!',
                $event['data']
            );
        });

        $eventBus->subscribe('user_registered', function ($event) use ($monitoringService) {
            $monitoringService->incrementCounter('user_registrations');
        });

        $eventBus->subscribe('high_error_rate', function ($event) use ($monitoringService) {
            $monitoringService->createAlert(
                'high_error_rate',
                function ($metric) {
                    return $metric['value'] > 10; // 10% error rate
                },
                ['severity' => 'critical', 'threshold' => 10]
            );
        });
    }
}
