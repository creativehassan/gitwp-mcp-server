<?php

namespace WordPressMCP\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class SvnService
{
    private Client $client;
    private array $svnUrls = [
        'plugin' => 'https://plugins.svn.wordpress.org',
        'theme' => 'https://themes.svn.wordpress.org'
    ];

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'verify' => config('wordpress-mcp.ssl.verify', false), // Use config for SSL verification
            'headers' => [
                'User-Agent' => 'WordPress MCP Server/1.0.0'
            ]
        ]);
    }

    public function readFile(string $type, string $slug, string $path, string $version = 'trunk'): string
    {
        try {
            if (!isset($this->svnUrls[$type])) {
                return 'Error: Invalid repository type. Use "plugin" or "theme".';
            }

            $url = $this->buildFileUrl($type, $slug, $path, $version);
            
            $response = $this->client->get($url);
            
            return $response->getBody()->getContents();

        } catch (GuzzleException $e) {
            $statusCode = $e->getCode();
            
            if ($statusCode === 404) {
                return 'Error: File not found in repository.';
            }
            
            return 'Error reading file: ' . $e->getMessage();
        }
    }

    public function getDirectoryStructure(string $type, string $slug, string $path = 'trunk', string $version = 'trunk'): array
    {
        try {
            if (!isset($this->svnUrls[$type])) {
                return ['error' => 'Invalid repository type. Use "plugin" or "theme".'];
            }

            $url = $this->buildDirectoryUrl($type, $slug, $path, $version);
            
            $response = $this->client->get($url);
            $html = $response->getBody()->getContents();
            
            return $this->parseDirectoryListing($html, $type, $slug, $path, $version);

        } catch (GuzzleException $e) {
            $statusCode = $e->getCode();
            
            if ($statusCode === 404) {
                return ['error' => 'Repository not found.'];
            }
            
            return ['error' => 'Failed to get directory structure: ' . $e->getMessage()];
        }
    }

    public function getVersions(string $type, string $slug): array
    {
        try {
            if (!isset($this->svnUrls[$type])) {
                return ['error' => 'Invalid repository type. Use "plugin" or "theme".'];
            }

            $url = $this->svnUrls[$type] . "/{$slug}/";
            
            $response = $this->client->get($url);
            $html = $response->getBody()->getContents();
            
            return $this->parseVersions($html);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to get versions: ' . $e->getMessage()];
        }
    }

    public function fileExists(string $type, string $slug, string $path, string $version = 'trunk'): bool
    {
        try {
            if (!isset($this->svnUrls[$type])) {
                return false;
            }

            $url = $this->buildFileUrl($type, $slug, $path, $version);
            
            $response = $this->client->head($url);
            
            return $response->getStatusCode() === 200;

        } catch (GuzzleException $e) {
            return false;
        }
    }

    private function buildFileUrl(string $type, string $slug, string $path, string $version): string
    {
        $baseUrl = $this->svnUrls[$type];
        $cleanPath = ltrim($path, '/');
        
        return "{$baseUrl}/{$slug}/{$version}/{$cleanPath}";
    }

    private function buildDirectoryUrl(string $type, string $slug, string $path, string $version): string
    {
        $baseUrl = $this->svnUrls[$type];
        $cleanPath = rtrim($path, '/');
        
        if ($cleanPath === 'trunk' || $cleanPath === '') {
            return "{$baseUrl}/{$slug}/trunk/";
        }
        
        return "{$baseUrl}/{$slug}/{$version}/{$cleanPath}/";
    }

    private function parseDirectoryListing(string $html, string $type, string $slug, string $path, string $version): array
    {
        $structure = [
            'repository' => "{$type}:{$slug}",
            'path' => $path,
            'version' => $version,
            'items' => []
        ];

        // Parse SVN directory listing HTML
        preg_match_all('/<li><a href="([^"]+)"[^>]*>([^<]+)<\/a>/', $html, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            $href = $match[1];
            $name = $match[2];
            
            // Skip parent directory links
            if ($name === '../' || $name === './') {
                continue;
            }
            
            $isDirectory = substr($href, -1) === '/';
            $cleanName = rtrim($name, '/');
            
            $structure['items'][] = [
                'name' => $cleanName,
                'type' => $isDirectory ? 'directory' : 'file',
                'path' => rtrim($path, '/') . '/' . $cleanName,
                'url' => $this->buildFileUrl($type, $slug, rtrim($path, '/') . '/' . $cleanName, $version)
            ];
        }

        // Sort items: directories first, then files, both alphabetically
        usort($structure['items'], function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'directory' ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });

        return $structure;
    }

    private function parseVersions(string $html): array
    {
        $versions = [
            'trunk' => [
                'name' => 'trunk',
                'type' => 'development',
                'url' => ''
            ],
            'tags' => []
        ];

        // Parse version tags from SVN listing
        preg_match_all('/<li><a href="tags\/([^"\/]+)\/"[^>]*>([^<]+)<\/a>/', $html, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            $version = $match[1];
            $displayName = $match[2];
            
            $versions['tags'][] = [
                'name' => $version,
                'display_name' => $displayName,
                'type' => 'release'
            ];
        }

        // Sort versions (attempt semantic version sorting)
        usort($versions['tags'], function ($a, $b) {
            return version_compare($b['name'], $a['name']);
        });

        return $versions;
    }

    public function getFileContent(string $type, string $slug, array $files, string $version = 'trunk'): array
    {
        $results = [];
        
        foreach ($files as $file) {
            $content = $this->readFile($type, $slug, $file, $version);
            $results[$file] = [
                'path' => $file,
                'content' => $content,
                'exists' => !str_starts_with($content, 'Error:')
            ];
        }
        
        return $results;
    }

    public function searchFiles(string $type, string $slug, string $pattern, string $version = 'trunk'): array
    {
        try {
            // Get directory structure first
            $structure = $this->getDirectoryStructure($type, $slug, 'trunk', $version);
            
            if (isset($structure['error'])) {
                return $structure;
            }

            $matchingFiles = [];
            $this->searchInStructure($structure['items'], $pattern, $matchingFiles);
            
            return [
                'repository' => $structure['repository'],
                'pattern' => $pattern,
                'matches' => $matchingFiles
            ];

        } catch (\Exception $e) {
            return ['error' => 'Search failed: ' . $e->getMessage()];
        }
    }

    private function searchInStructure(array $items, string $pattern, array &$matches): void
    {
        foreach ($items as $item) {
            if ($item['type'] === 'file' && fnmatch($pattern, $item['name'])) {
                $matches[] = $item;
            }
        }
    }
}