# WordPress MCP Server

A Laravel package that provides WordPress repository access via the Model Context Protocol (MCP).

## Features

🔌 **WordPress.org Plugin Repository**
- Search plugins by query, popularity, or category
- Get detailed plugin information including ratings, downloads, versions
- Access plugin metadata, screenshots, and changelogs

🎨 **WordPress.org Theme Repository**  
- Search and browse WordPress themes
- Get theme details, ratings, and download information
- Access theme screenshots and descriptions

📁 **WordPress.org SVN Repository Access**
- Read files directly from plugin/theme SVN repositories
- Browse directory structures
- Access different versions (trunk, tags)

🐙 **GitHub Integration**
- Search GitHub for WordPress plugins and themes
- Browse repository file structures
- Read files from GitHub repositories

## Installation

1. **Add to composer.json** (already done)
```json
{
    "autoload": {
        "psr-4": {
            "WordPressMCP\\": "packages/wordpress-mcp/src/"
        }
    }
}
```

2. **Register Service Provider** (already done)
```php
// config/app.php
'providers' => [
    WordPressMCP\WordPressMCPServiceProvider::class,
]
```

3. **Start Laravel Server**
```bash
php artisan serve --host=0.0.0.0 --port=8000
```

## Endpoints

- **Main MCP**: `POST /wp-mcp` - MCP JSON-RPC endpoint
- **Health Check**: `GET /wp-mcp/health` - Server health status
- **Info**: `GET /wp-mcp/info` - Server information and available tools

## MCP Tools Available

### WordPress.org Tools

#### `wp_search_plugins`
Search WordPress.org plugins
```json
{
  "name": "wp_search_plugins",
  "arguments": {
    "query": "woocommerce",
    "per_page": 5,
    "browse": "popular"
  }
}
```

#### `wp_search_themes`
Search WordPress.org themes
```json
{
  "name": "wp_search_themes", 
  "arguments": {
    "query": "blog",
    "per_page": 10
  }
}
```

#### `wp_get_plugin_info`
Get detailed plugin information
```json
{
  "name": "wp_get_plugin_info",
  "arguments": {
    "slug": "elementor"
  }
}
```

#### `wp_read_svn_file`
Read files from WordPress.org SVN
```json
{
  "name": "wp_read_svn_file",
  "arguments": {
    "type": "plugin",
    "slug": "elementor", 
    "path": "elementor.php",
    "version": "trunk"
  }
}
```

### GitHub Tools

#### `github_search_wordpress`
Search GitHub for WordPress projects
```json
{
  "name": "github_search_wordpress",
  "arguments": {
    "query": "contact form",
    "type": "plugin",
    "sort": "stars"
  }
}
```

#### `github_read_file`
Read files from GitHub repositories
```json
{
  "name": "github_read_file",
  "arguments": {
    "owner": "elementor",
    "repo": "elementor", 
    "path": "README.md"
  }
}
```

## Usage with MCP Clients

### Configure MCP Client

Add to your MCP client configuration:

```json
{
  "mcpServers": {
    "wordpress-mcp": {
      "url": "http://localhost:8000/wp-mcp",
      "headers": {
        "Content-Type": "application/json"
      }
    }
  }
}
```

### Example MCP Request

```bash
curl -X POST http://localhost:8000/wp-mcp \
  -H "Content-Type: application/json" \
  -d '{
    "jsonrpc": "2.0", 
    "method": "tools/call",
    "params": {
      "name": "wp_search_plugins",
      "arguments": {
        "query": "contact form",
        "per_page": 3
      }
    },
    "id": 1
  }'
```

## Configuration

Configuration file: `config/wordpress-mcp.php`

```php
return [
    'api' => [
        'wordpress' => [
            'timeout' => 30,
        ],
        'github' => [
            'token' => env('GITHUB_TOKEN'), // Optional for higher rate limits
        ],
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 3600, // 1 hour
    ],
];
```

## Health Check

```bash
curl http://localhost:8000/wp-mcp/health
```

Returns:
```json
{
  "status": "healthy",
  "server": "WordPress MCP Server", 
  "version": "1.0.0",
  "services": {
    "wordpress_api": {"status": "healthy"},
    "github_api": {"status": "healthy"}, 
    "svn_access": {"status": "healthy"}
  }
}
```

## Deployment

For production deployment:

1. Set up proper environment variables
2. Configure caching and rate limiting
3. Set up HTTPS
4. Consider using a process manager like Supervisor

## Current Status

✅ **FULLY FUNCTIONAL** - Server is running at `http://localhost:8000/`

Your WordPress MCP server is ready to use! 🚀