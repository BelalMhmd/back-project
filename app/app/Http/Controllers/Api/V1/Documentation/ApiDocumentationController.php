<?php

namespace App\Http\Controllers\Api\V1\Documentation;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class ApiDocumentationController extends Controller
{
    public function index(Request $request)
    {
        $routes = Route::getRoutes();
        $apiRoutes = [];

        foreach ($routes as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $apiRoutes[] = [
                    'method' => implode('|', $route->methods()),
                    'uri' => '/' . $route->uri(),
                    'name' => $route->getName(),
                    'action' => $route->getActionName(),
                    'middleware' => $route->middleware(),
                ];
            }
        }

        return response()->json([
            'title' => 'Code Efficiency Optimization System API',
            'version' => 'v1.0.0',
            'description' => 'Advanced Laravel API for code analysis and optimization',
            'base_url' => config('app.url') . '/api',
            'authentication' => [
                'type' => 'Bearer Token (Sanctum)',
                'header' => 'Authorization: Bearer {token}',
            ],
            'endpoints' => $this->categorizeEndpoints($apiRoutes),
            'status_codes' => [
                200 => 'Success',
                201 => 'Created',
                202 => 'Accepted',
                400 => 'Bad Request',
                401 => 'Unauthorized',
                403 => 'Forbidden',
                404 => 'Not Found',
                422 => 'Validation Error',
                429 => 'Too Many Requests',
                500 => 'Internal Server Error',
            ],
            'rate_limits' => [
                'default' => '60 requests per minute',
                'analytics' => '30 requests per minute',
                'insights' => '10 requests per minute',
                'recommendations' => '5 requests per minute',
                'benchmark' => '3 requests per minute',
            ],
        ]);
    }

    private function categorizeEndpoints(array $routes): array
    {
        $categories = [
            'Authentication' => [],
            'Projects' => [],
            'Files' => [],
            'Code Submissions' => [],
            'Analysis' => [],
            'Analytics' => [],
            'Advanced Features' => [],
            'Chat & Conversations' => [],
        ];

        foreach ($routes as $route) {
            $uri = $route['uri'];
            
            if (str_contains($uri, '/register') || str_contains($uri, '/login') || str_contains($uri, '/logout') || str_contains($uri, '/auth/')) {
                $categories['Authentication'][] = $route;
            } elseif (str_contains($uri, '/project')) {
                $categories['Projects'][] = $route;
            } elseif (str_contains($uri, '/file')) {
                $categories['Files'][] = $route;
            } elseif (str_contains($uri, '/submit') || str_contains($uri, '/submission')) {
                $categories['Code Submissions'][] = $route;
            } elseif (str_contains($uri, '/analyze') || str_contains($uri, '/result')) {
                $categories['Analysis'][] = $route;
            } elseif (str_contains($uri, '/analytics')) {
                $categories['Analytics'][] = $route;
            } elseif (str_contains($uri, '/insights')) {
                $categories['Advanced Features'][] = $route;
            } elseif (str_contains($uri, '/conversation') || str_contains($uri, '/message')) {
                $categories['Chat & Conversations'][] = $route;
            }
        }

        return array_filter($categories);
    }

    public function postman(Request $request)
    {
        return response()->json([
            'info' => [
                'name' => 'Code Efficiency Optimization System',
                'description' => 'Advanced Laravel API for code analysis and optimization',
                'version' => 'v1.0.0',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => [
                'type' => 'bearer',
                'bearer' => [
                    'type' => 'api_key',
                    'key' => 'Authorization',
                    'value' => '{{auth_token}}',
                    'in' => 'header'
                ]
            ],
            'variable' => [
                [
                    'key' => 'base_url',
                    'value' => config('app.url') . '/api',
                    'type' => 'string'
                ],
                [
                    'key' => 'auth_token',
                    'value' => '',
                    'type' => 'string'
                ]
            ],
            'item' => $this->generatePostmanCollection(),
        ]);
    }

    private function generatePostmanCollection(): array
    {
        return [
            [
                'name' => 'Authentication',
                'item' => [
                    [
                        'name' => 'Register',
                        'request' => [
                            'method' => 'POST',
                            'header' => [
                                ['key' => 'Content-Type', 'value' => 'application/json']
                            ],
                            'body' => [
                                'mode' => 'raw',
                                'raw' => json_encode([
                                    'name' => 'John Doe',
                                    'email' => 'john@example.com',
                                    'password' => 'password',
                                    'password_confirmation' => 'password'
                                ], JSON_PRETTY_PRINT)
                            ],
                            'url' => '{{base_url}}/register'
                        ]
                    ],
                    [
                        'name' => 'Login',
                        'request' => [
                            'method' => 'POST',
                            'header' => [
                                ['key' => 'Content-Type', 'value' => 'application/json']
                            ],
                            'body' => [
                                'mode' => 'raw',
                                'raw' => json_encode([
                                    'email' => 'john@example.com',
                                    'password' => 'password'
                                ], JSON_PRETTY_PRINT)
                            ],
                            'url' => '{{base_url}}/login'
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Projects',
                'item' => [
                    [
                        'name' => 'Create Project',
                        'request' => [
                            'method' => 'POST',
                            'header' => [
                                ['key' => 'Content-Type', 'value' => 'application/json'],
                                ['key' => 'Authorization', 'value' => 'Bearer {{auth_token}}']
                            ],
                            'body' => [
                                'mode' => 'raw',
                                'raw' => json_encode([
                                    'name' => 'My Project',
                                    'description' => 'Project description'
                                ], JSON_PRETTY_PRINT)
                            ],
                            'url' => '{{base_url}}/create-project'
                        ]
                    ],
                    [
                        'name' => 'Get My Projects',
                        'request' => [
                            'method' => 'GET',
                            'header' => [
                                ['key' => 'Authorization', 'value' => 'Bearer {{auth_token}}']
                            ],
                            'url' => '{{base_url}}/my-projects'
                        ]
                    ]
                ]
            ]
        ];
    }
}
