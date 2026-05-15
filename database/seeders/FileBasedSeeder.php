<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Project;
use App\Models\File;
use App\Models\CodeSubmission;
use App\Models\AnalysisResult;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FileBasedSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'fileuser@test.com'],
            [
                'name' => 'File Test User',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        $project = Project::create([
            'user_id' => $user->id,
            'name' => 'E-commerce Project',
            'description' => 'Project with file upload',
            'status' => 'active',
        ]);

        $file = File::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'name' => 'checkout.py',
            'path' => 'files/checkout.py',
            'mime_type' => 'text/x-python',
            'size' => 28450,
        ]);

        $submission = CodeSubmission::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'file_id' => $file->id,
            'code_content' => '# Original slow code from uploaded file',
            'language' => 'python',
            'status' => 'completed',
        ]);

        AnalysisResult::create([
            'code_submission_id' => $submission->id,
            'efficiency_score' => 79,
            'issues_found' => json_encode([['type' => 'performance', 'description' => 'Inefficient loops']]),
            'suggestions' => json_encode([['title' => 'Optimize loops']]),
            'optimized_code' => '# Optimized version from file',
            'raw_output' => 'File-based AI analysis completed',
        ]);

        $conversation = Conversation::create([
            'user_id' => $user->id,
            'title' => 'File Upload Optimization',
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'I uploaded this file, can you optimize it?',
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Yes, I analyzed the uploaded file and here is the optimized version.',
        ]);
    }
}