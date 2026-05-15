<?php

namespace App\Services\WebSocket;

use App\Models\CodeSubmission;
use Illuminate\Support\Facades\Redis;
use Pusher\Pusher;

class RealTimeService
{
    private $pusher = null;

    public function __construct()
    {
        try {
            if (class_exists('Pusher\Pusher')) {
                $this->pusher = new \Pusher\Pusher(
                    config('broadcasting.connections.pusher.key'),
                    config('broadcasting.connections.pusher.secret'),
                    config('broadcasting.connections.pusher.app_id'),
                    [
                        'cluster' => config('broadcasting.connections.pusher.options.cluster'),
                        'useTLS' => true
                    ]
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Pusher not initialized: ' . $e->getMessage());
        }
    }

    public function broadcastAnalysisUpdate(CodeSubmission $submission, string $status, array $data = [])
    {
        $channel = 'user.' . $submission->user_id;
        $event = 'analysis.update';

        $payload = array_merge([
            'submission_id' => $submission->id,
            'status' => $status,
            'project_id' => $submission->project_id,
            'timestamp' => now()->toISOString(),
        ], $data);

        try {
            if ($this->pusher) {
                $this->pusher->trigger($channel, $event, $payload);
            }
            
            // Try Redis if available
            if (class_exists('Illuminate\Support\Facades\Redis')) {
                \Illuminate\Support\Facades\Redis::publish('analysis-updates', json_encode($payload));
            }
        } catch (\Throwable $e) {
            // Skip real-time broadcast if it fails
        }
    }

    public function broadcastNotification(int $userId, string $type, string $message, array $data = [])
    {
        $channel = 'user.' . $userId;
        $event = 'notification';

        $payload = array_merge([
            'type' => $type,
            'message' => $message,
            'timestamp' => now()->toISOString(),
        ], $data);

        try {
            if ($this->pusher) {
                $this->pusher->trigger($channel, $event, $payload);
            }
        } catch (\Throwable $e) {
            // Skip
        }
    }

    public function broadcastProjectActivity(int $userId, int $projectId, string $activity)
    {
        $this->broadcastNotification($userId, 'project_activity', $activity, [
            'project_id' => $projectId
        ]);
    }
}
