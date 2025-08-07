<?php

namespace WordPressMCP\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class WordPressApiService
{
    private Client $client;
    private string $pluginApiUrl = 'https://api.wordpress.org/plugins/info/1.2/';
    private string $themeApiUrl = 'https://api.wordpress.org/themes/info/1.2/';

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

    public function searchPlugins(array $params): array
    {
        try {
            $queryParams = [
                'action' => 'query_plugins',
                'page' => $params['page'] ?? 1,
                'per_page' => min($params['per_page'] ?? 24, 100),
                'fields' => [
                    'downloaded' => true,
                    'active_installs' => true,
                    'last_updated' => true,
                    'creation_time' => true,
                    'homepage' => true,
                    'description' => true,
                    'short_description' => true,
                    'rating' => true,
                    'ratings' => true,
                    'num_ratings' => true,
                    'support_threads' => true,
                    'support_threads_resolved' => true,
                    'tags' => true,
                    'donate_link' => true,
                    'icons' => true,
                    'screenshots' => true,
                    'versions' => true,
                    'download_link' => true
                ]
            ];

            // Add search or browse parameter based on whether a query is provided
            if (!empty($params['query'])) {
                $queryParams['search'] = $params['query'];
            } else {
                $queryParams['browse'] = $params['browse'] ?? 'popular';
            }

            $response = $this->client->get($this->pluginApiUrl, [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            return $this->formatPluginSearchResponse($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to fetch plugins: ' . $e->getMessage()];
        }
    }

    public function getPluginInfo(string $slug): array
    {
        try {
            $queryParams = [
                'action' => 'plugin_information',
                'slug' => $slug,
                'fields' => [
                    'description' => true,
                    'sections' => true,
                    'tags' => true,
                    'versions' => true,
                    'screenshots' => true,
                    'rating' => true,
                    'ratings' => true,
                    'num_ratings' => true,
                    'support_threads' => true,
                    'support_threads_resolved' => true,
                    'downloaded' => true,
                    'active_installs' => true,
                    'last_updated' => true,
                    'added' => true,
                    'homepage' => true,
                    'download_link' => true,
                    'donate_link' => true,
                    'contributors' => true,
                    'icons' => true,
                    'banners' => true
                ]
            ];

            $response = $this->client->get($this->pluginApiUrl, [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            return $this->formatPluginInfo($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to fetch plugin info: ' . $e->getMessage()];
        }
    }

    public function searchThemes(array $params): array
    {
        try {
            $queryParams = [
                'action' => 'query_themes',
                'page' => $params['page'] ?? 1,
                'per_page' => min($params['per_page'] ?? 24, 100),
                'fields' => [
                    'description' => true,
                    'downloaded' => true,
                    'last_updated' => true,
                    'creation_time' => true,
                    'homepage' => true,
                    'rating' => true,
                    'ratings' => true,
                    'num_ratings' => true,
                    'tags' => true,
                    'screenshot_url' => true,
                    'screenshots' => true,
                    'template' => true,
                    'parent' => true,
                    'versions' => true,
                    'active_installs' => true,
                    'theme_url' => true,
                    'extended_author' => true,
                    'requires' => true,
                    'requires_php' => true
                ]
            ];

            // Add search or browse parameter based on whether a query is provided
            if (!empty($params['query'])) {
                $queryParams['search'] = $params['query'];
            } else {
                $queryParams['browse'] = $params['browse'] ?? 'popular';
            }

            $response = $this->client->get($this->themeApiUrl, [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            return $this->formatThemeSearchResponse($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to fetch themes: ' . $e->getMessage()];
        }
    }

    public function getThemeInfo(string $slug): array
    {
        try {
            $queryParams = [
                'action' => 'theme_information',
                'slug' => $slug,
                'fields' => [
                    'description' => true,
                    'sections' => true,
                    'tags' => true,
                    'versions' => true,
                    'screenshots' => true,
                    'rating' => true,
                    'ratings' => true,
                    'num_ratings' => true,
                    'downloaded' => true,
                    'last_updated' => true,
                    'creation_time' => true,
                    'homepage' => true,
                    'screenshot_url' => true,
                    'template' => true,
                    'parent' => true,
                    'theme_url' => true,
                    'extended_author' => true,
                    'requires' => true,
                    'requires_php' => true,
                    'is_commercial' => true,
                    'external_support_url' => true,
                    'is_community' => true
                ]
            ];

            $response = $this->client->get($this->themeApiUrl, [
                'query' => $queryParams
            ]);

            $data = json_decode($response->getBody(), true);
            
            return $this->formatThemeInfo($data);

        } catch (GuzzleException $e) {
            return ['error' => 'Failed to fetch theme info: ' . $e->getMessage()];
        }
    }

    private function formatPluginSearchResponse(array $data): array
    {
        if (isset($data['error'])) {
            return ['error' => $data['error']];
        }

        return [
            'info' => [
                'page' => $data['info']['page'] ?? 1,
                'pages' => $data['info']['pages'] ?? 1,
                'results' => $data['info']['results'] ?? 0
            ],
            'plugins' => array_map([$this, 'formatPluginInfo'], $data['plugins'] ?? [])
        ];
    }

    private function formatThemeSearchResponse(array $data): array
    {
        if (isset($data['error'])) {
            return ['error' => $data['error']];
        }

        return [
            'info' => [
                'page' => $data['info']['page'] ?? 1,
                'pages' => $data['info']['pages'] ?? 1,
                'results' => $data['info']['results'] ?? 0
            ],
            'themes' => array_map([$this, 'formatThemeInfo'], $data['themes'] ?? [])
        ];
    }

    private function formatPluginInfo(array $plugin): array
    {
        return [
            'name' => $plugin['name'] ?? '',
            'slug' => $plugin['slug'] ?? '',
            'version' => $plugin['version'] ?? '',
            'author' => $plugin['author'] ?? '',
            'author_profile' => $plugin['author_profile'] ?? '',
            'contributors' => $plugin['contributors'] ?? [],
            'requires' => $plugin['requires'] ?? '',
            'tested' => $plugin['tested'] ?? '',
            'requires_php' => $plugin['requires_php'] ?? '',
            'rating' => $plugin['rating'] ?? 0,
            'ratings' => $plugin['ratings'] ?? [],
            'num_ratings' => $plugin['num_ratings'] ?? 0,
            'support_threads' => $plugin['support_threads'] ?? 0,
            'support_threads_resolved' => $plugin['support_threads_resolved'] ?? 0,
            'active_installs' => $plugin['active_installs'] ?? 0,
            'downloaded' => $plugin['downloaded'] ?? 0,
            'last_updated' => $plugin['last_updated'] ?? '',
            'added' => $plugin['added'] ?? '',
            'homepage' => $plugin['homepage'] ?? '',
            'short_description' => $plugin['short_description'] ?? '',
            'description' => $plugin['description'] ?? '',
            'download_link' => $plugin['download_link'] ?? '',
            'tags' => $plugin['tags'] ?? [],
            'versions' => $plugin['versions'] ?? [],
            'sections' => $plugin['sections'] ?? [],
            'screenshots' => $plugin['screenshots'] ?? [],
            'icons' => $plugin['icons'] ?? [],
            'banners' => $plugin['banners'] ?? [],
            'donate_link' => $plugin['donate_link'] ?? ''
        ];
    }

    private function formatThemeInfo(array $theme): array
    {
        return [
            'name' => $theme['name'] ?? '',
            'slug' => $theme['slug'] ?? '',
            'version' => $theme['version'] ?? '',
            'author' => $theme['author'] ?? [],
            'screenshot_url' => $theme['screenshot_url'] ?? '',
            'rating' => $theme['rating'] ?? 0,
            'ratings' => $theme['ratings'] ?? [],
            'num_ratings' => $theme['num_ratings'] ?? 0,
            'homepage' => $theme['homepage'] ?? '',
            'description' => $theme['description'] ?? '',
            'download_link' => $theme['download_link'] ?? '',
            'downloaded' => $theme['downloaded'] ?? 0,
            'last_updated' => $theme['last_updated'] ?? '',
            'creation_time' => $theme['creation_time'] ?? '',
            'tags' => $theme['tags'] ?? [],
            'template' => $theme['template'] ?? '',
            'parent' => $theme['parent'] ?? [],
            'requires' => $theme['requires'] ?? '',
            'requires_php' => $theme['requires_php'] ?? '',
            'screenshots' => $theme['screenshots'] ?? [],
            'sections' => $theme['sections'] ?? [],
            'versions' => $theme['versions'] ?? [],
            'theme_url' => $theme['theme_url'] ?? '',
            'is_commercial' => $theme['is_commercial'] ?? false,
            'external_support_url' => $theme['external_support_url'] ?? '',
            'is_community' => $theme['is_community'] ?? true,
            'active_installs' => $theme['active_installs'] ?? 0
        ];
    }
}