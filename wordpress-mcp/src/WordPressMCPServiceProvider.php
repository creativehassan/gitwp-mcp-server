<?php

namespace WordPressMCP;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;

class WordPressMCPServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(WordPressMCPServer::class, function ($app) {
            return new WordPressMCPServer();
        });

        $this->app->singleton(Services\WordPressApiService::class, function ($app) {
            return new Services\WordPressApiService();
        });

        $this->app->singleton(Services\GitHubService::class, function ($app) {
            return new Services\GitHubService();
        });

        $this->app->singleton(Services\SvnService::class, function ($app) {
            return new Services\SvnService();
        });

        $this->app->singleton(Services\EnhancedGitHubService::class, function ($app) {
            return new Services\EnhancedGitHubService(
                $app->make(Services\WordPressApiService::class),
                $app->make(Services\SvnService::class)
            );
        });
    }

    public function boot()
    {
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');
        
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/config/wordpress-mcp.php' => config_path('wordpress-mcp.php'),
            ], 'config');
        }
    }
}