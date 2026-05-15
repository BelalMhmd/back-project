<?php

namespace App\Services\GraphQL;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use App\Models\Project;
use App\Models\CodeSubmission;
use App\Models\User;

class GraphQLService
{
    private array $types = [];

    public function __construct()
    {
        $this->initializeTypes();
    }

    public function getSchema(): Schema
    {
        return new Schema([
            'query' => $this->getQueryType(),
            'mutation' => $this->getMutationType(),
        ]);
    }

    private function initializeTypes(): void
    {
        $this->types['user'] = new ObjectType([
            'name' => 'User',
            'fields' => [
                'id' => Type::nonNull(Type::int()),
                'name' => Type::nonNull(Type::string()),
                'email' => Type::nonNull(Type::string()),
                'projects' => [
                    'type' => Type::listOf($this->types['project']),
                    'resolve' => function ($user) {
                        return Project::where('user_id', $user['id'])->get();
                    }
                ],
                'submissions' => [
                    'type' => Type::listOf($this->types['submission']),
                    'resolve' => function ($user) {
                        return CodeSubmission::where('user_id', $user['id'])->get();
                    }
                ]
            ]
        ]);

        $this->types['project'] = new ObjectType([
            'name' => 'Project',
            'fields' => [
                'id' => Type::nonNull(Type::int()),
                'name' => Type::nonNull(Type::string()),
                'description' => Type::string(),
                'status' => Type::nonNull(Type::string()),
                'files_count' => Type::int(),
                'submissions' => [
                    'type' => Type::listOf($this->types['submission']),
                    'resolve' => function ($project) {
                        return CodeSubmission::where('project_id', $project['id'])->get();
                    }
                ]
            ]
        ]);

        $this->types['submission'] = new ObjectType([
            'name' => 'Submission',
            'fields' => [
                'id' => Type::nonNull(Type::int()),
                'code_content' => Type::nonNull(Type::string()),
                'language' => Type::nonNull(Type::string()),
                'status' => Type::nonNull(Type::string()),
                'efficiency_score' => Type::float(),
                'project' => $this->types['project'],
                'analysis_result' => [
                    'type' => $this->types['analysisResult'],
                    'resolve' => function ($submission) {
                        return $submission->analysisResult;
                    }
                ]
            ]
        ]);

        $this->types['analysisResult'] = new ObjectType([
            'name' => 'AnalysisResult',
            'fields' => [
                'id' => Type::nonNull(Type::int()),
                'efficiency_score' => Type::nonNull(Type::float()),
                'issues_found' => Type::listOf(Type::string()),
                'suggestions' => Type::listOf(Type::string()),
                'optimized_code' => Type::string()
            ]
        ]);
    }

    private function getQueryType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Query',
            'fields' => [
                'user' => [
                    'type' => $this->types['user'],
                    'args' => [
                        'id' => Type::nonNull(Type::int())
                    ],
                    'resolve' => function ($root, $args) {
                        return User::find($args['id']);
                    }
                ],
                'projects' => [
                    'type' => Type::listOf($this->types['project']),
                    'args' => [
                        'status' => Type::string(),
                        'limit' => Type::int(),
                        'offset' => Type::int()
                    ],
                    'resolve' => function ($root, $args) {
                        $query = Project::where('user_id', auth()->id());
                        
                        if (isset($args['status'])) {
                            $query->where('status', $args['status']);
                        }
                        
                        if (isset($args['limit'])) {
                            $query->limit($args['limit']);
                        }
                        
                        if (isset($args['offset'])) {
                            $query->offset($args['offset']);
                        }
                        
                        return $query->get();
                    }
                ],
                'submissions' => [
                    'type' => Type::listOf($this->types['submission']),
                    'args' => [
                        'project_id' => Type::int(),
                        'language' => Type::string(),
                        'status' => Type::string()
                    ],
                    'resolve' => function ($root, $args) {
                        $query = CodeSubmission::where('user_id', auth()->id());
                        
                        if (isset($args['project_id'])) {
                            $query->where('project_id', $args['project_id']);
                        }
                        
                        if (isset($args['language'])) {
                            $query->where('language', $args['language']);
                        }
                        
                        if (isset($args['status'])) {
                            $query->where('status', $args['status']);
                        }
                        
                        return $query->get();
                    }
                ],
                'analytics' => [
                    'type' => new ObjectType([
                        'name' => 'Analytics',
                        'fields' => [
                            'total_projects' => Type::int(),
                            'total_submissions' => Type::int(),
                            'average_score' => Type::float(),
                            'language_distribution' => Type::listOf(new ObjectType([
                                'name' => 'LanguageStat',
                                'fields' => [
                                    'language' => Type::string(),
                                    'count' => Type::int()
                                ]
                            ]))
                        ]
                    ]),
                    'resolve' => function () {
                        $userId = auth()->id();
                        
                        return [
                            'total_projects' => Project::where('user_id', $userId)->count(),
                            'total_submissions' => CodeSubmission::where('user_id', $userId)->count(),
                            'average_score' => CodeSubmission::where('user_id', $userId)
                                ->join('analysis_results', 'code_submissions.id', '=', 'analysis_results.code_submission_id')
                                ->avg('analysis_results.efficiency_score'),
                            'language_distribution' => CodeSubmission::where('user_id', $userId)
                                ->selectRaw('language, COUNT(*) as count')
                                ->groupBy('language')
                                ->get()
                        ];
                    }
                ]
            ]
        ]);
    }

    private function getMutationType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Mutation',
            'fields' => [
                'createProject' => [
                    'type' => $this->types['project'],
                    'args' => [
                        'name' => Type::nonNull(Type::string()),
                        'description' => Type::string()
                    ],
                    'resolve' => function ($root, $args) {
                        return Project::create([
                            'user_id' => auth()->id(),
                            'name' => $args['name'],
                            'description' => $args['description'] ?? null,
                            'status' => 'active'
                        ]);
                    }
                ],
                'updateProject' => [
                    'type' => $this->types['project'],
                    'args' => [
                        'id' => Type::nonNull(Type::int()),
                        'name' => Type::string(),
                        'description' => Type::string(),
                        'status' => Type::string()
                    ],
                    'resolve' => function ($root, $args) {
                        $project = Project::where('id', $args['id'])
                            ->where('user_id', auth()->id())
                            ->first();
                        
                        if (!$project) {
                            throw new \Exception('Project not found');
                        }
                        
                        $project->update(array_filter([
                            'name' => $args['name'] ?? null,
                            'description' => $args['description'] ?? null,
                            'status' => $args['status'] ?? null
                        ]));
                        
                        return $project;
                    }
                ],
                'deleteProject' => [
                    'type' => Type::boolean(),
                    'args' => [
                        'id' => Type::nonNull(Type::int())
                    ],
                    'resolve' => function ($root, $args) {
                        $project = Project::where('id', $args['id'])
                            ->where('user_id', auth()->id())
                            ->first();
                        
                        if (!$project) {
                            return false;
                        }
                        
                        return $project->delete();
                    }
                ],
                'submitCode' => [
                    'type' => $this->types['submission'],
                    'args' => [
                        'project_id' => Type::int(),
                        'code_content' => Type::nonNull(Type::string()),
                        'language' => Type::nonNull(Type::string())
                    ],
                    'resolve' => function ($root, $args) {
                        return CodeSubmission::create([
                            'user_id' => auth()->id(),
                            'project_id' => $args['project_id'] ?? null,
                            'code_content' => $args['code_content'],
                            'language' => $args['language'],
                            'status' => 'pending'
                        ]);
                    }
                ]
            ]
        ]);
    }
}
