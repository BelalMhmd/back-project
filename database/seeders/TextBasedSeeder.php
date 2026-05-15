<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Project;
use App\Models\CodeSubmission;
use App\Models\AnalysisResult;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TextBasedSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'textuser@test.com'],
            [
                'name' => 'Text Test User',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        $project = Project::create([
            'user_id' => $user->id,
            'name' => 'Python Optimization Project',
            'description' => 'Project with pasted code',
            'status' => 'active',
        ]);

        $submission = CodeSubmission::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'code_content' => "def slow_function(data):\n    result = []\n    for i in range(len(data)):\n        for j in range(i+1, len(data)):\n            if data[i] == data[j]:\n                result.append(data[i])\n    return result",
            'language' => 'python',
            'status' => 'completed',
        ]);

        AnalysisResult::create([
            'code_submission_id' => $submission->id,
            'efficiency_score' => 89,
            'issues_found' => json_encode([['type' => 'performance', 'description' => 'O(n²) nested loops']]),
            'suggestions' => json_encode([['title' => 'Use set for deduplication']]),
            'optimized_code' => "def fast_function(data):\n    return list({x for x in data if data.count(x) > 1})",
            'raw_output' => 'Text-based AI analysis completed',
        ]);

        $conversation = Conversation::create([
            'user_id' => $user->id,
            'title' => 'Pasted Code Optimization',
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'I pasted this code, can you optimize it?',
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Yes, I analyzed the pasted code and here is the optimized version.',
        ]);
    }
}