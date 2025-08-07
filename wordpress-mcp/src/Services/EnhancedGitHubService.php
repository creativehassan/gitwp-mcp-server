<?php

namespace WordPressMCP\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class EnhancedGitHubService
{
    private Client $client;
    private string $apiUrl = 'https://api.github.com';
    private WordPressApiService $wpApiService;
    private SvnService $svnService;

    public function __construct(WordPressApiService $wpApiService = null, SvnService $svnService = null)
    {
        $this->client = new Client([
            'timeout' => 30,
            'verify' => config('wordpress-mcp.ssl.verify', false),
            'headers' => [
                'User-Agent' => 'WordPress MCP Server/2.0.0',
                'Accept' => 'application/vnd.github.v3+json',
                'X-GitHub-Api-Version' => '2022-11-28'
            ]
        ]);
        
        $this->wpApiService = $wpApiService ?: new WordPressApiService();
        $this->svnService = $svnService ?: new SvnService();
    }

    /**
     * Enhanced search repositories with GitMVP-like functionality
     */
    public function searchRepositories(array $params): array
    {
        try {
            $query = $this->buildAdvancedSearchQuery($params);
            
            $queryParams = [
                'q' => $query,
                'sort' => $params['sort'] ?? 'stars',
                'order' => $params['order'] ?? 'desc',
                'per_page' => min($params['per_page'] ?? 30, 100),
                'page' => $params['page'] ?? 1
            ];

            $response = $this->client->get($this->apiUrl . '/search/repositories', [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            // Enhanced response with WordPress detection and cross-referencing
            return $this->formatEnhancedSearchResponse($data, $params);

        } catch (GuzzleException $e) {
            return $this->formatError('search_repositories execution failed', $e->getMessage());
        }
    }

    /**
     * Get enhanced file tree with GitMVP-like structure
     */
    public function getFileTree(array $params): array
    {
        try {
            $owner = $params['owner'];
            $repo = $params['repo'];
            $branch = $params['branch'] ?? 'main';
            $format = $params['format'] ?? 'tree';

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
                    
                    // Check if this is a WordPress plugin/theme and cross-reference
                    $wpDetection = $this->detectWordPressType($owner, $repo, $data['tree'] ?? []);
                    
                    $result = [
                        'repository' => "{$owner}/{$repo}",
                        'branch' => $currentBranch,
                        'totalItems' => count($data['tree'] ?? []),
                        'truncated' => $data['truncated'] ?? false,
                        'format' => $format
                    ];

                    if ($format === 'tree') {
                        $result['directoryStructure'] = $this->formatTreeStructure($data['tree'] ?? [], $owner, $repo);
                    } else {
                        $result['tree'] = $this->formatFileTreeDetailed($data['tree'] ?? []);
                    }

                    // Add WordPress cross-reference if detected
                    if ($wpDetection['detected']) {
                        $result['wordpress'] = $wpDetection;
                    }

                    return $result;

                } catch (GuzzleException $e) {
                    if ($currentBranch === end($branches)) {
                        return $this->formatError('get_file_tree execution failed', "Repository {$owner}/{$repo} or branch {$currentBranch} not found");
                    }
                    continue;
                }
            }

            // If we get here, all branches failed
            return $this->formatError('get_file_tree execution failed', "Repository {$owner}/{$repo} not found or no accessible branches");

        } catch (GuzzleException $e) {
            return $this->formatError('get_file_tree execution failed', $e->getMessage());
        }
    }

    /**
     * Enhanced repository file reading with WordPress detection
     */
    public function readRepository(array $params): array
    {
        try {
            $owner = $params['owner'];
            $repo = $params['repo'];
            $paths = is_array($params['path']) ? $params['path'] : [$params['path']];
            $branch = $params['branch'] ?? 'main';

            // Try main first, then master if main fails
            $branches = [$branch];
            if ($branch === 'main') {
                $branches[] = 'master';
            }

            $files = [];
            $actualBranch = $branch;

            foreach ($branches as $currentBranch) {
                try {
                    foreach ($paths as $path) {
                        $response = $this->client->get($this->apiUrl . "/repos/{$owner}/{$repo}/contents/{$path}", [
                            'query' => ['ref' => $currentBranch]
                        ]);

                        $data = json_decode($response->getBody(), true);
                        
                        $content = '';
                        if (isset($data['content']) && $data['encoding'] === 'base64') {
                            $content = base64_decode($data['content']);
                        } else {
                            $content = $data['content'] ?? '';
                        }

                        $files[$path] = [
                            'name' => basename($path),
                            'path' => $path,
                            'size' => $data['size'] ?? strlen($content),
                            'url' => $data['html_url'] ?? "https://github.com/{$owner}/{$repo}/blob/{$currentBranch}/{$path}",
                            'content' => $content,
                            'encoding' => 'utf-8'
                        ];
                    }
                    
                    $actualBranch = $currentBranch;
                    break; // Success, exit loop

                } catch (GuzzleException $e) {
                    if ($currentBranch === end($branches)) {
                        throw $e; // Re-throw if this was the last branch to try
                    }
                    continue; // Try next branch
                }
            }

            // Detect WordPress plugin/theme from file contents
            $wpDetection = $this->detectWordPressFromFiles($files);

            $result = [
                'repository' => "{$owner}/{$repo}",
                'branch' => $actualBranch,
                'files' => $files
            ];

            // Add rate limit info (simulated)
            $result['rateLimit'] = [
                'remaining' => 4999,
                'limit' => 5000
            ];

            // Add WordPress cross-reference if detected
            if ($wpDetection['detected']) {
                $result['wordpress'] = $wpDetection;
            }

            return $result;

        } catch (GuzzleException $e) {
            return $this->formatError('read_repository execution failed', $e->getMessage());
        }
    }

    /**
     * Get estimated tokens for repository files (GitMVP-like)
     */
    public function getEstimatedTokens(array $params): array
    {
        try {
            $owner = $params['owner'];
            $repo = $params['repo'];
            $branch = $params['branch'] ?? 'main';
            $maxFiles = $params['max_files'] ?? 100;

            // Get file tree first
            $treeResponse = $this->getFileTree(['owner' => $owner, 'repo' => $repo, 'branch' => $branch, 'format' => 'json']);
            
            if (isset($treeResponse['error'])) {
                return $treeResponse;
            }

            $files = array_slice($treeResponse['tree'] ?? [], 0, $maxFiles);
            
            $totalSize = 0;
            $totalFiles = count($files);
            $breakdown = [];

            foreach ($files as $file) {
                if ($file['type'] === 'blob') {
                    $ext = $this->getFileExtension($file['path']);
                    $size = $file['size'] ?? 0;
                    $totalSize += $size;

                    if (!isset($breakdown[$ext])) {
                        $breakdown[$ext] = ['count' => 0, 'size' => 0, 'tokens' => 0];
                    }
                    
                    $breakdown[$ext]['count']++;
                    $breakdown[$ext]['size'] += $size;
                    $breakdown[$ext]['tokens'] += $this->estimateTokensFromSize($size, $ext);
                }
            }

            $estimatedTokens = array_sum(array_column($breakdown, 'tokens'));

            return [
                'repository' => "{$owner}/{$repo}",
                'branch' => $branch,
                'estimate' => [
                    'totalFiles' => $totalFiles,
                    'totalSize' => $totalSize,
                    'estimatedTokens' => $estimatedTokens,
                    'breakdown' => $breakdown
                ]
            ];

        } catch (\Exception $e) {
            return $this->formatError('get_estimated_tokens execution failed', $e->getMessage());
        }
    }

    /**
     * Build advanced search query like GitMVP
     */
    private function buildAdvancedSearchQuery(array $params): string
    {
        $query = $params['query'] ?? '';
        
        // If query already contains GitHub search syntax, use as-is
        if (strpos($query, ':') !== false || strpos($query, '>') !== false) {
            return $query;
        }

        // Otherwise, build WordPress-focused query
        $searchTerms = [];
        
        if ($query) {
            $searchTerms[] = $query;
        }

        // Add WordPress context if not already present
        if (stripos($query, 'wordpress') === false && stripos($query, 'wp-') === false) {
            $searchTerms[] = 'wordpress OR wp-plugin OR wp-theme';
        }

        return implode(' ', $searchTerms);
    }

    /**
     * Format enhanced search response with WordPress detection
     */
    private function formatEnhancedSearchResponse(array $data, array $params): array
    {
        if (isset($data['message'])) {
            return $this->formatError('search_repositories execution failed', $data['message']);
        }

        $repositories = [];
        foreach ($data['items'] ?? [] as $repo) {
            $formattedRepo = $this->formatEnhancedRepoInfo($repo);
            
            // Detect WordPress type and cross-reference
            $wpDetection = $this->detectWordPressFromRepoData($repo);
            if ($wpDetection['detected']) {
                $formattedRepo['wordpress'] = $wpDetection;
            }
            
            $repositories[] = $formattedRepo;
        }

        return [
            'query' => $params['query'] ?? '',
            'totalCount' => $data['total_count'] ?? 0,
            'resultsShown' => count($repositories),
            'incompleteResults' => $data['incomplete_results'] ?? false,
            'repositories' => $repositories
        ];
    }

    /**
     * Enhanced repository info formatting (GitMVP-like)
     */
    private function formatEnhancedRepoInfo(array $repo): array
    {
        return [
            'name' => $repo['name'] ?? '',
            'fullName' => $repo['full_name'] ?? '',
            'description' => $repo['description'] ?? '',
            'url' => $repo['html_url'] ?? '',
            'stars' => $repo['stargazers_count'] ?? 0,
            'forks' => $repo['forks_count'] ?? 0,
            'language' => $repo['language'] ?? '',
            'lastUpdated' => $repo['updated_at'] ?? '',
            'isPrivate' => $repo['private'] ?? false,
            'topics' => $repo['topics'] ?? [],
            'license' => $repo['license']['name'] ?? null,
            'defaultBranch' => $repo['default_branch'] ?? 'main',
            'size' => $repo['size'] ?? 0,
            'openIssues' => $repo['open_issues_count'] ?? 0
        ];
    }

    /**
     * Detect WordPress plugin/theme from repository data
     */
    private function detectWordPressFromRepoData(array $repo): array
    {
        $detected = false;
        $type = null;
        $confidence = 0;
        $indicators = [];

        $description = strtolower($repo['description'] ?? '');
        $name = strtolower($repo['name'] ?? '');
        $topics = array_map('strtolower', $repo['topics'] ?? []);

        // Check description
        if (strpos($description, 'wordpress plugin') !== false) {
            $detected = true;
            $type = 'plugin';
            $confidence += 80;
            $indicators[] = 'description contains "wordpress plugin"';
        } elseif (strpos($description, 'wordpress theme') !== false) {
            $detected = true;
            $type = 'theme';
            $confidence += 80;
            $indicators[] = 'description contains "wordpress theme"';
        } elseif (strpos($description, 'wordpress') !== false) {
            $detected = true;
            $type = 'unknown';
            $confidence += 40;
            $indicators[] = 'description contains "wordpress"';
        }

        // Check topics
        if (in_array('wordpress-plugin', $topics)) {
            $detected = true;
            $type = 'plugin';
            $confidence += 60;
            $indicators[] = 'topic: wordpress-plugin';
        } elseif (in_array('wordpress-theme', $topics)) {
            $detected = true;
            $type = 'theme';
            $confidence += 60;
            $indicators[] = 'topic: wordpress-theme';
        } elseif (in_array('wordpress', $topics)) {
            $detected = true;
            $type = $type ?: 'unknown';
            $confidence += 30;
            $indicators[] = 'topic: wordpress';
        }

        // Check repository name patterns
        if (strpos($name, 'wp-') === 0 || strpos($name, 'wordpress-') === 0) {
            $detected = true;
            $type = $type ?: 'unknown';
            $confidence += 30;
            $indicators[] = 'repository name pattern suggests WordPress';
        }

        $result = [
            'detected' => $detected,
            'confidence' => min($confidence, 100)
        ];

        if ($detected) {
            $result['type'] = $type;
            $result['indicators'] = $indicators;
            
            // Try to find corresponding WordPress.org entry
            $wpOrgData = $this->findWordPressOrgEntry($repo['name'], $type);
            if ($wpOrgData) {
                $result['wordpressOrg'] = $wpOrgData;
            }
        }

        return $result;
    }

    /**
     * Detect WordPress type from file tree
     */
    private function detectWordPressType(string $owner, string $repo, array $tree): array
    {
        $detected = false;
        $type = null;
        $confidence = 0;
        $indicators = [];

        foreach ($tree as $item) {
            $path = $item['path'] ?? '';
            
            // Look for WordPress plugin header
            if (preg_match('/\.php$/', $path) && strpos($path, '/') === false) {
                // Root PHP file - likely main plugin file
                $detected = true;
                $type = 'plugin';
                $confidence += 70;
                $indicators[] = "root PHP file: {$path}";
                break;
            }
            
            // Look for style.css with WordPress theme header
            if ($path === 'style.css') {
                $detected = true;
                $type = 'theme';
                $confidence += 90;
                $indicators[] = 'root style.css file (theme indicator)';
                break;
            }

            // Check for common WordPress patterns
            if (strpos($path, 'wp-') === 0 || strpos($path, 'includes/') === 0 || strpos($path, 'admin/') === 0) {
                $detected = true;
                $type = $type ?: 'plugin';
                $confidence += 20;
                $indicators[] = "WordPress directory pattern: {$path}";
            }
        }

        $result = [
            'detected' => $detected,
            'confidence' => min($confidence, 100)
        ];

        if ($detected) {
            $result['type'] = $type;
            $result['indicators'] = $indicators;
            
            // Try to find corresponding WordPress.org entry
            $wpOrgData = $this->findWordPressOrgEntry($repo, $type);
            if ($wpOrgData) {
                $result['wordpressOrg'] = $wpOrgData;
            }
        }

        return $result;
    }

    /**
     * Detect WordPress type from file contents
     */
    private function detectWordPressFromFiles(array $files): array
    {
        $detected = false;
        $type = null;
        $confidence = 0;
        $indicators = [];

        foreach ($files as $path => $file) {
            $content = $file['content'] ?? '';
            
            // Check for WordPress plugin header
            if (preg_match('/Plugin Name:\s*(.+)/i', $content, $matches)) {
                $detected = true;
                $type = 'plugin';
                $confidence = 95;
                $indicators[] = "Plugin header found in {$path}: " . trim($matches[1]);
                break;
            }
            
            // Check for WordPress theme header
            if (preg_match('/Theme Name:\s*(.+)/i', $content, $matches)) {
                $detected = true;
                $type = 'theme';
                $confidence = 95;
                $indicators[] = "Theme header found in {$path}: " . trim($matches[1]);
                break;
            }

            // Check for WordPress functions
            if (strpos($content, 'add_action(') !== false || strpos($content, 'add_filter(') !== false) {
                $detected = true;
                $type = $type ?: 'plugin';
                $confidence += 30;
                $indicators[] = "WordPress hooks found in {$path}";
            }
        }

        $result = [
            'detected' => $detected,
            'confidence' => min($confidence, 100)
        ];

        if ($detected) {
            $result['type'] = $type;
            $result['indicators'] = $indicators;
        }

        return $result;
    }

    /**
     * Find corresponding WordPress.org entry
     */
    private function findWordPressOrgEntry(string $repoName, ?string $type): ?array
    {
        if (!$type || $type === 'unknown') {
            return null;
        }

        try {
            // Convert GitHub repo name to potential WordPress.org slug
            $slug = $this->convertToWordPressSlug($repoName);
            
            if ($type === 'plugin') {
                $wpData = $this->wpApiService->getPluginInfo($slug);
                if (!isset($wpData['error'])) {
                    return [
                        'type' => 'plugin',
                        'slug' => $slug,
                        'data' => $wpData,
                        'svnUrl' => "https://plugins.svn.wordpress.org/{$slug}/"
                    ];
                }
            } elseif ($type === 'theme') {
                $wpData = $this->wpApiService->getThemeInfo($slug);
                if (!isset($wpData['error'])) {
                    return [
                        'type' => 'theme',
                        'slug' => $slug,
                        'data' => $wpData,
                        'svnUrl' => "https://themes.svn.wordpress.org/{$slug}/"
                    ];
                }
            }
        } catch (\Exception $e) {
            // Silently fail if WordPress.org lookup fails
        }

        return null;
    }

    /**
     * Convert GitHub repo name to WordPress.org slug
     */
    private function convertToWordPressSlug(string $repoName): string
    {
        // Remove common prefixes
        $slug = preg_replace('/^(wp-|wordpress-)/i', '', $repoName);
        
        // Convert to lowercase and replace hyphens
        $slug = strtolower($slug);
        
        return $slug;
    }

    /**
     * Format tree structure (GitMVP-like)
     */
    private function formatTreeStructure(array $tree, string $owner, string $repo): string
    {
        $structure = "{$owner}/{$repo}/\n";
        $directories = [];
        
        // Group files by directory
        foreach ($tree as $item) {
            if ($item['type'] === 'tree') {
                $directories[$item['path']] = [];
            }
        }
        
        foreach ($tree as $item) {
            if ($item['type'] === 'blob') {
                $dir = dirname($item['path']);
                if ($dir === '.') {
                    $structure .= basename($item['path']) . "\n";
                }
            }
        }
        
        // This is a simplified version - full implementation would build proper tree structure
        return $structure;
    }

    /**
     * Format detailed file tree
     */
    private function formatFileTreeDetailed(array $tree): array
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

    /**
     * Get file extension for token estimation
     */
    private function getFileExtension(string $path): string
    {
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        return $ext ? ".{$ext}" : '.txt';
    }

    /**
     * Estimate tokens from file size and type
     */
    private function estimateTokensFromSize(int $size, string $extension): int
    {
        // Rough token estimation based on file type
        $ratios = [
            '.php' => 0.25,     // PHP is relatively verbose
            '.js' => 0.25,      // JavaScript similar to PHP
            '.css' => 0.2,      // CSS is more compact
            '.json' => 0.3,     // JSON has structure overhead
            '.md' => 0.35,      // Markdown is more verbose
            '.txt' => 0.4,      // Plain text varies
            '.yml' => 0.25,     // YAML similar to PHP
            '.xml' => 0.25      // XML has tag overhead
        ];

        $ratio = $ratios[$extension] ?? 0.25;
        return (int) ($size * $ratio);
    }

    /**
     * Format error response (GitMVP-like)
     */
    private function formatError(string $error, string $message): array
    {
        return [
            'error' => $error,
            'message' => $message,
            'timestamp' => date('c')
        ];
    }
}