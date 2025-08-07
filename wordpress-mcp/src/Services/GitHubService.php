<?php

namespace WordPressMCP\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class GitHubService
{
    private Client $client;
    private string $apiUrl = 'https://api.github.com';

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'verify' => config('wordpress-mcp.ssl.verify', false), // Use config for SSL verification
            'headers' => [
                'User-Agent' => 'WordPress MCP Server/1.0.0',
                'Accept' => 'application/vnd.github.v3+json'
            ]
        ]);
    }

    public function searchWordPressRepos(array $params): array
    {
        try {
            $query = $this->buildWordPressSearchQuery($params);
            
            $queryParams = [
                'q' => $query,
                'sort' => $params['sort'] ?? 'stars',
                'order' => 'desc',
                'per_page' => min($params['per_page'] ?? 30, 100),
                'page' => $params['page'] ?? 1
            ];

            $response = $this->client->get($this->apiUrl . '/search/repositories', [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            return $this->formatSearchResponse($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to search GitHub: ' . $e->getMessage()];
        }
    }

    public function getFileTree(array $params): array
    {
        try {
            $owner = $params['owner'];
            $repo = $params['repo'];
            $branch = $params['branch'] ?? 'main';

            // Try main first, then master if main fails
            $branches = [$branch];
            if ($branch === 'main') {
                $branches[] = 'master';
            }

            foreach ($branches as $currentBranch) {
                try {
                    $response = $this->client->get($this->apiUrl . "/repos/{$owner}/{$repo}/git/trees/{$currentBranch}", [
                        'query' => ['recursive' => 1]
                    ]);

                    $data = json_decode($response->getBody(), true);
                    
                    return [
                        'repository' => "{$owner}/{$repo}",
                        'branch' => $currentBranch,
                        'tree' => $this->formatFileTree($data['tree'] ?? [])
                    ];

                } catch (GuzzleException $e) {
                    if ($currentBranch === end($branches)) {
                        throw $e; // Re-throw if this was the last branch to try
                    }
                    continue; // Try next branch
                }
            }

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to get file tree: ' . $e->getMessage()];
        }
    }

    public function readFile(array $params): string
    {
        try {
            $owner = $params['owner'];
            $repo = $params['repo'];
            $path = $params['path'];
            $branch = $params['branch'] ?? 'main';

            // Try main first, then master if main fails
            $branches = [$branch];
            if ($branch === 'main') {
                $branches[] = 'master';
            }

            foreach ($branches as $currentBranch) {
                try {
                    $response = $this->client->get($this->apiUrl . "/repos/{$owner}/{$repo}/contents/{$path}", [
                        'query' => ['ref' => $currentBranch]
                    ]);

                    $data = json_decode($response->getBody(), true);
                    
                    if (isset($data['content']) && $data['encoding'] === 'base64') {
                        return base64_decode($data['content']);
                    }
                    
                    return $data['content'] ?? '';

                } catch (GuzzleException $e) {
                    if ($currentBranch === end($branches)) {
                        throw $e; // Re-throw if this was the last branch to try
                    }
                    continue; // Try next branch
                }
            }

        } catch (GuzzleException $e) {
            return 'Error reading file: ' . $e->getMessage();
        }
    }

    public function getRepoInfo(string $owner, string $repo): array
    {
        try {
            $response = $this->client->get($this->apiUrl . "/repos/{$owner}/{$repo}");
            $data = json_decode($response->getBody(), true);
            
            return $this->formatRepoInfo($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to get repository info: ' . $e->getMessage()];
        }
    }

    private function buildWordPressSearchQuery(array $params): string
    {
        $query = $params['query'] ?? '';
        $type = $params['type'] ?? '';
        $language = $params['language'] ?? 'PHP';

        // Base WordPress search
        $searchTerms = ['wordpress'];
        
        // Add type-specific terms
        if ($type === 'plugin') {
            $searchTerms[] = 'plugin';
        } elseif ($type === 'theme') {
            $searchTerms[] = 'theme';
        }

        // Add user query
        if ($query) {
            $searchTerms[] = $query;
        }

        $searchQuery = implode(' ', $searchTerms);

        // Add filters
        $filters = [];
        if ($language) {
            $filters[] = "language:{$language}";
        }

        if (!empty($filters)) {
            $searchQuery .= ' ' . implode(' ', $filters);
        }

        return $searchQuery;
    }

    private function formatSearchResponse(array $data): array
    {
        if (isset($data['message'])) {
            return ['error' => $data['message']];
        }

        return [
            'total_count' => $data['total_count'] ?? 0,
            'incomplete_results' => $data['incomplete_results'] ?? false,
            'repositories' => array_map([$this, 'formatRepoInfo'], $data['items'] ?? [])
        ];
    }

    private function formatRepoInfo(array $repo): array
    {
        return [
            'id' => $repo['id'] ?? '',
            'name' => $repo['name'] ?? '',
            'full_name' => $repo['full_name'] ?? '',
            'owner' => [
                'login' => $repo['owner']['login'] ?? '',
                'avatar_url' => $repo['owner']['avatar_url'] ?? '',
                'html_url' => $repo['owner']['html_url'] ?? ''
            ],
            'private' => $repo['private'] ?? false,
            'html_url' => $repo['html_url'] ?? '',
            'description' => $repo['description'] ?? '',
            'fork' => $repo['fork'] ?? false,
            'url' => $repo['url'] ?? '',
            'created_at' => $repo['created_at'] ?? '',
            'updated_at' => $repo['updated_at'] ?? '',
            'pushed_at' => $repo['pushed_at'] ?? '',
            'clone_url' => $repo['clone_url'] ?? '',
            'size' => $repo['size'] ?? 0,
            'stargazers_count' => $repo['stargazers_count'] ?? 0,
            'watchers_count' => $repo['watchers_count'] ?? 0,
            'language' => $repo['language'] ?? '',
            'forks_count' => $repo['forks_count'] ?? 0,
            'open_issues_count' => $repo['open_issues_count'] ?? 0,
            'topics' => $repo['topics'] ?? [],
            'default_branch' => $repo['default_branch'] ?? 'main',
            'license' => [
                'key' => $repo['license']['key'] ?? '',
                'name' => $repo['license']['name'] ?? '',
                'spdx_id' => $repo['license']['spdx_id'] ?? ''
            ]
        ];
    }

    private function formatFileTree(array $tree): array
    {
        return array_map(function ($item) {
            return [
                'path' => $item['path'] ?? '',
                'mode' => $item['mode'] ?? '',
                'type' => $item['type'] ?? '',
                'size' => $item['size'] ?? null,
                'sha' => $item['sha'] ?? '',
                'url' => $item['url'] ?? ''
            ];
        }, $tree);
    }
}