<?php

namespace WordPressMCP\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use WordPressMCP\WordPressMCPServer;
use Illuminate\Support\Facades\Log;

class WordPressMCPController extends Controller
{
    private WordPressMCPServer $mcpServer;

    public function __construct(WordPressMCPServer $mcpServer)
    {
        $this->mcpServer = $mcpServer;
    }

    public function handle(Request $request): JsonResponse
    {
        try {
            // Log the request if logging is enabled
            if (config('wordpress-mcp.logging.enabled', true)) {
                Log::info('WordPress MCP Request', [
                    'method' => $request->json('method'),
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            $response = $this->mcpServer->handleRequest($request);

            // Add CORS headers
            $response->headers->set('Access-Control-Allow-Origin', config('wordpress-mcp.cors.allowed_origins', '*'));
            $response->headers->set('Access-Control-Allow-Methods', implode(', ', config('wordpress-mcp.cors.allowed_methods', ['GET', 'POST', 'OPTIONS'])));
            $response->headers->set('Access-Control-Allow-Headers', implode(', ', config('wordpress-mcp.cors.allowed_headers', ['Content-Type', 'Authorization', 'X-Requested-With'])));

            return $response;

        } catch (\Exception $e) {
            Log::error('WordPress MCP Error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'jsonrpc' => '2.0',
                'error' => [
                    'code' => -32603,
                    'message' => 'Internal server error',
                    'data' => config('app.debug') ? $e->getMessage() : 'An error occurred'
                ],
                'id' => $request->json('id')
            ], 500);
        }
    }

    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'healthy',
            'server' => config('wordpress-mcp.server.name', 'WordPress MCP Server'),
            'version' => config('wordpress-mcp.server.version', '1.0.0'),
            'timestamp' => now()->toISOString(),
            'services' => [
                'wordpress_api' => $this->checkWordPressApi(),
                'github_api' => $this->checkGitHubApi(),
                'svn_access' => $this->checkSvnAccess(),
            ]
        ]);
    }

    public function info(): JsonResponse
    {
        return response()->json([
            'server' => config('wordpress-mcp.server'),
            'endpoints' => [
                'mcp' => url('/wp-mcp'),
                'health' => url('/wp-mcp/health'),
                'info' => url('/wp-mcp/info'),
            ],
            'tools' => $this->mcpServer->listTools(),
            'configuration' => [
                'cache_enabled' => config('wordpress-mcp.cache.enabled', true),
                'rate_limit_enabled' => config('wordpress-mcp.rate_limit.enabled', true),
                'logging_enabled' => config('wordpress-mcp.logging.enabled', true),
            ]
        ]);
    }

    private function checkWordPressApi(): array
    {
        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 5,
                'verify' => config('wordpress-mcp.ssl.verify', false)
            ]);
            $response = $client->get(config('wordpress-mcp.api.wordpress.plugin_url') . '?action=query_plugins&per_page=1');
            
            return [
                'status' => 'healthy',
                'response_time' => $response->getHeader('X-Response-Time')[0] ?? 'unknown',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'error' => $e->getMessage(),
            ];
        }
    }

    private function checkGitHubApi(): array
    {
        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 5,
                'verify' => config('wordpress-mcp.ssl.verify', false)
            ]);
            $response = $client->get(config('wordpress-mcp.api.github.api_url') . '/zen');
            
            return [
                'status' => 'healthy',
                'rate_limit' => $response->getHeader('X-RateLimit-Remaining')[0] ?? 'unknown',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'error' => $e->getMessage(),
            ];
        }
    }

    private function checkSvnAccess(): array
    {
        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 5,
                'verify' => config('wordpress-mcp.ssl.verify', false)
            ]);
            $response = $client->head(config('wordpress-mcp.api.svn.plugin_url') . '/hello-dolly/trunk/hello.php');
            
            return [
                'status' => 'healthy',
                'accessible' => $response->getStatusCode() === 200,
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'error' => $e->getMessage(),
            ];
        }
    }
}