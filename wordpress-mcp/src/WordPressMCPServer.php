<?php

namespace WordPressMCP;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use WordPressMCP\Services\WordPressApiService;
use WordPressMCP\Services\GitHubService;
use WordPressMCP\Services\EnhancedGitHubService;
use WordPressMCP\Services\SvnService;

class WordPressMCPServer
{
    private WordPressApiService $wordpressApi;
    private GitHubService $githubService;
    private EnhancedGitHubService $enhancedGithubService;
    private SvnService $svnService;

    public function __construct(
        WordPressApiService $wordpressApi = null,
        GitHubService $githubService = null,
        SvnService $svnService = null
    ) {
        $this->wordpressApi = $wordpressApi ?: new WordPressApiService();
        $this->githubService = $githubService ?: new GitHubService();
        $this->svnService = $svnService ?: new SvnService();
        $this->enhancedGithubService = new EnhancedGitHubService($this->wordpressApi, $this->svnService);
    }

    public function handleRequest(Request $request): JsonResponse
    {
        try {
            $payload = $request->json()->all();
            
            if (!isset($payload['jsonrpc']) || $payload['jsonrpc'] !== '2.0') {
                return $this->errorResponse(-32600, 'Invalid Request');
            }

            $method = $payload['method'] ?? '';
            $params = $payload['params'] ?? [];
            $id = $payload['id'] ?? null;

            $result = $this->dispatch($method, $params);
            
            return response()->json([
                'jsonrpc' => '2.0',
                'result' => $result,
                'id' => $id
            ]);

        } catch (\Exception $e) {
            return $this->errorResponse(-32603, 'Internal error', $e->getMessage());
        }
    }

    private function dispatch(string $method, array $params)
    {
        return match ($method) {
            'initialize' => $this->initialize($params),
            'tools/list' => $this->listTools(),
            'tools/call' => $this->callTool($params),
            default => throw new \Exception("Unknown method: {$method}")
        };
    }

    private function initialize(array $params): array
    {
        return [
            'protocolVersion' => '2024-11-05',
            'capabilities' => [
                'tools' => []
            ],
            'serverInfo' => [
                'name' => 'WordPress MCP Server',
                'version' => '1.0.0'
            ]
        ];
    }

    public function listTools(): array
    {
        return [
            'tools' => [
                // Enhanced GitMVP-style tools
                [
                    'name' => 'search_repositories',
                    'description' => 'Search GitHub repositories with WordPress detection and cross-referencing',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Search query for repositories (e.g., "woocommerce", "language:php wordpress plugin", "created:>2023-01-01")'
                            ],
                            'per_page' => [
                                'type' => 'number',
                                'description' => 'Number of results per page (1-100, default: 30)',
                                'minimum' => 1,
                                'maximum' => 100
                            ],
                            'page' => [
                                'type' => 'number',
                                'description' => 'Page number of results (default: 1)',
                                'minimum' => 1
                            ],
                            'sort' => [
                                'type' => 'string',
                                'description' => 'Sort results by',
                                'enum' => ['stars', 'forks', 'help-wanted-issues', 'updated']
                            ],
                            'order' => [
                                'type' => 'string',
                                'description' => 'Sort order',
                                'enum' => ['asc', 'desc']
                            ]
                        ],
                        'required' => ['query']
                    ]
                ],
                [
                    'name' => 'get_file_tree',
                    'description' => 'Get file tree structure for a GitHub repository with WordPress detection',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'owner' => [
                                'type' => 'string',
                                'description' => 'Repository owner (e.g., "woocommerce")'
                            ],
                            'repo' => [
                                'type' => 'string',
                                'description' => 'Repository name (e.g., "woocommerce")'
                            ],
                            'branch' => [
                                'type' => 'string',
                                'description' => 'Branch name (default: "main")'
                            ],
                            'format' => [
                                'type' => 'string',
                                'enum' => ['tree', 'json'],
                                'description' => 'Output format: "tree" for clean directory structure, "json" for detailed metadata (default: "tree")'
                            ]
                        ],
                        'required' => ['owner', 'repo']
                    ]
                ],
                [
                    'name' => 'read_repository',
                    'description' => 'Read file(s) from GitHub repository with WordPress detection',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'owner' => [
                                'type' => 'string',
                                'description' => 'Repository owner'
                            ],
                            'repo' => [
                                'type' => 'string',
                                'description' => 'Repository name'
                            ],
                            'path' => [
                                'oneOf' => [
                                    ['type' => 'string'],
                                    [
                                        'type' => 'array',
                                        'items' => ['type' => 'string']
                                    ]
                                ],
                                'description' => 'File path(s) to read'
                            ],
                            'branch' => [
                                'type' => 'string',
                                'description' => 'Branch name (default: "main")'
                            ]
                        ],
                        'required' => ['owner', 'repo', 'path']
                    ]
                ],
                [
                    'name' => 'get_estimated_tokens',
                    'description' => 'Estimate token count for repository files',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'owner' => [
                                'type' => 'string',
                                'description' => 'Repository owner (e.g., "woocommerce")'
                            ],
                            'repo' => [
                                'type' => 'string',
                                'description' => 'Repository name (e.g., "woocommerce")'
                            ],
                            'branch' => [
                                'type' => 'string',
                                'description' => 'Branch name (default: "main")'
                            ],
                            'max_files' => [
                                'type' => 'number',
                                'description' => 'Maximum number of files to analyze (default: 100)',
                                'minimum' => 1,
                                'maximum' => 500
                            ]
                        ],
                        'required' => ['owner', 'repo']
                    ]
                ],
                // Original WordPress.org tools
                [
                    'name' => 'wp_search_plugins',
                    'description' => 'Search WordPress.org plugins',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => 'Search query'],
                            'page' => ['type' => 'integer', 'description' => 'Page number'],
                            'per_page' => ['type' => 'integer', 'description' => 'Results per page'],
                            'browse' => ['type' => 'string', 'description' => 'Browse type: popular, new, updated']
                        ]
                    ]
                ],
                [
                    'name' => 'wp_search_themes',
                    'description' => 'Search WordPress.org themes',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => 'Search query'],
                            'page' => ['type' => 'integer', 'description' => 'Page number'],
                            'per_page' => ['type' => 'integer', 'description' => 'Results per page'],
                            'browse' => ['type' => 'string', 'description' => 'Browse type: popular, new, updated, featured']
                        ]
                    ]
                ],
                [
                    'name' => 'wp_get_plugin_info',
                    'description' => 'Get detailed information about a specific WordPress plugin',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'slug' => ['type' => 'string', 'description' => 'Plugin slug']
                        ],
                        'required' => ['slug']
                    ]
                ],
                [
                    'name' => 'wp_get_theme_info',
                    'description' => 'Get detailed information about a specific WordPress theme',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'slug' => ['type' => 'string', 'description' => 'Theme slug']
                        ],
                        'required' => ['slug']
                    ]
                ],
                [
                    'name' => 'wp_read_svn_file',
                    'description' => 'Read a file from WordPress.org SVN repository',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'description' => 'Repository type: plugin or theme'],
                            'slug' => ['type' => 'string', 'description' => 'Plugin/theme slug'],
                            'path' => ['type' => 'string', 'description' => 'File path within repository'],
                            'version' => ['type' => 'string', 'description' => 'Version (default: trunk)']
                        ],
                        'required' => ['type', 'slug', 'path']
                    ]
                ],
                [
                    'name' => 'wp_get_svn_structure',
                    'description' => 'Get directory structure of WordPress.org SVN repository',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'description' => 'Repository type: plugin or theme'],
                            'slug' => ['type' => 'string', 'description' => 'Plugin/theme slug'],
                            'path' => ['type' => 'string', 'description' => 'Directory path (default: trunk)'],
                            'version' => ['type' => 'string', 'description' => 'Version (default: trunk)']
                        ],
                        'required' => ['type', 'slug']
                    ]
                ],
                [
                    'name' => 'github_search_wordpress',
                    'description' => 'Search GitHub for WordPress plugins and themes',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => 'Search query'],
                            'type' => ['type' => 'string', 'description' => 'Type: plugin or theme'],
                            'language' => ['type' => 'string', 'description' => 'Programming language'],
                            'sort' => ['type' => 'string', 'description' => 'Sort by: stars, forks, updated'],
                            'per_page' => ['type' => 'integer', 'description' => 'Results per page']
                        ]
                    ]
                ],
                [
                    'name' => 'github_get_file_tree',
                    'description' => 'Get file tree structure of a GitHub repository',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'owner' => ['type' => 'string', 'description' => 'Repository owner'],
                            'repo' => ['type' => 'string', 'description' => 'Repository name'],
                            'branch' => ['type' => 'string', 'description' => 'Branch name (default: main)']
                        ],
                        'required' => ['owner', 'repo']
                    ]
                ],
                [
                    'name' => 'github_read_file',
                    'description' => 'Read a file from GitHub repository',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'owner' => ['type' => 'string', 'description' => 'Repository owner'],
                            'repo' => ['type' => 'string', 'description' => 'Repository name'],
                            'path' => ['type' => 'string', 'description' => 'File path'],
                            'branch' => ['type' => 'string', 'description' => 'Branch name (default: main)']
                        ],
                        'required' => ['owner', 'repo', 'path']
                    ]
                ]
            ]
        ];
    }

    private function callTool(array $params): array
    {
        $name = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        try {
            $result = match ($name) {
                // Enhanced GitMVP-style tools
                'search_repositories' => $this->formatGitMvpResponse($this->enhancedGithubService->searchRepositories($arguments)),
                'get_file_tree' => $this->formatGitMvpResponse($this->enhancedGithubService->getFileTree($arguments)),
                'read_repository' => $this->formatGitMvpResponse($this->enhancedGithubService->readRepository($arguments)),
                'get_estimated_tokens' => $this->formatGitMvpResponse($this->enhancedGithubService->getEstimatedTokens($arguments)),
                // Original WordPress.org tools
                'wp_search_plugins' => [
                    'content' => [
                        ['type' => 'text', 'text' => json_encode($this->wordpressApi->searchPlugins($arguments), JSON_PRETTY_PRINT)]
                    ]
                ],
            'wp_search_themes' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->wordpressApi->searchThemes($arguments), JSON_PRETTY_PRINT)]
                ]
            ],
            'wp_get_plugin_info' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->wordpressApi->getPluginInfo($arguments['slug']), JSON_PRETTY_PRINT)]
                ]
            ],
            'wp_get_theme_info' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->wordpressApi->getThemeInfo($arguments['slug']), JSON_PRETTY_PRINT)]
                ]
            ],
            'wp_read_svn_file' => [
                'content' => [
                    ['type' => 'text', 'text' => $this->svnService->readFile(
                        $arguments['type'],
                        $arguments['slug'],
                        $arguments['path'],
                        $arguments['version'] ?? 'trunk'
                    )]
                ]
            ],
            'wp_get_svn_structure' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->svnService->getDirectoryStructure(
                        $arguments['type'],
                        $arguments['slug'],
                        $arguments['path'] ?? 'trunk',
                        $arguments['version'] ?? 'trunk'
                    ), JSON_PRETTY_PRINT)]
                ]
            ],
            'github_search_wordpress' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->githubService->searchWordPressRepos($arguments), JSON_PRETTY_PRINT)]
                ]
            ],
            'github_get_file_tree' => [
                'content' => [
                    ['type' => 'text', 'text' => json_encode($this->githubService->getFileTree($arguments), JSON_PRETTY_PRINT)]
                ]
            ],
            'github_read_file' => [
                'content' => [
                    ['type' => 'text', 'text' => $this->githubService->readFile($arguments)]
                ]
            ],
            default => throw new \Exception("Unknown tool: {$name}")
            };

            return $result;
            
        } catch (\Exception $e) {
            // GitMVP-style error handling
            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode([
                            'error' => "{$name} execution failed",
                            'message' => $e->getMessage(),
                            'timestamp' => date('c')
                        ], JSON_PRETTY_PRINT)
                    ]
                ],
                'isError' => true
            ];
        }
    }

    /**
     * Format response in GitMVP style
     */
    private function formatGitMvpResponse(array $data): array
    {
        if (isset($data['error'])) {
            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($data, JSON_PRETTY_PRINT)
                    ]
                ],
                'isError' => true
            ];
        }

        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode($data, JSON_PRETTY_PRINT)
                ]
            ]
        ];
    }

    private function errorResponse(int $code, string $message, string $data = null): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => $message
        ];

        if ($data) {
            $error['data'] = $data;
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'error' => $error,
            'id' => null
        ]);
    }
}