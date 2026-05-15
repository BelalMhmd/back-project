<?php

namespace App\Services\Events;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class EventBus
{
    private array $subscribers = [];
    private string $channelPrefix = 'events:';

    public function subscribe(string $eventType, callable $handler): void
    {
        if (!isset($this->subscribers[$eventType])) {
            $this->subscribers[$eventType] = [];
        }
        
        $this->subscribers[$eventType][] = $handler;
    }

    public function publish(string $eventType, array $data): void
    {
        $event = [
            'type' => $eventType,
            'data' => $data,
            'timestamp' => now()->toISOString(),
            'id' => uniqid('event_', true),
        ];

        // Store in Redis for persistence
        Redis::publish($this->channelPrefix . $eventType, json_encode($event));
        
        // Store in event log
        $this->logEvent($event);

        // Trigger local subscribers
        $this->triggerSubscribers($eventType, $event);
    }

    public function createEvent(string $type, array $data, array $metadata = []): array
    {
        return [
            'id' => uniqid('event_', true),
            'type' => $type,
            'data' => $data,
            'metadata' => array_merge([
                'source' => 'laravel_app',
                'version' => '1.0.0',
                'correlation_id' => uniqid('corr_', true),
            ], $metadata),
            'timestamp' => now()->toISOString(),
        ];
    }

    public function publishEvent(array $event): void
    {
        $this->publish($event['type'], $event['data']);
    }

    private function triggerSubscribers(string $eventType, array $event): void
    {
        if (isset($this->subscribers[$eventType])) {
            foreach ($this->subscribers[$eventType] as $handler) {
                try {
                    $handler($event);
                } catch (\Exception $e) {
                    Log::error("Event handler failed for {$eventType}", [
                        'error' => $e->getMessage(),
                        'event' => $event,
                    ]);
                }
            }
        }
    }

    private function logEvent(array $event): void
    {
        Log::info('Event published', [
            'event_id' => $event['id'],
            'event_type' => $event['type'],
            'timestamp' => $event['timestamp'],
        ]);
    }

    public function getEventHistory(string $eventType, int $limit = 100): array
    {
        // In production, this would query a persistent event store
        return [];
    }

    public function replayEvents(string $eventType, callable $handler): void
    {
        $events = $this->getEventHistory($eventType);
        
        foreach ($events as $event) {
            $handler($event);
        }
    }
}
