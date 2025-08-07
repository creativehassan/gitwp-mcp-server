<?php

namespace WordPressMCP\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Handle preflight requests
        if ($request->getMethod() === 'OPTIONS') {
            return response()->json(['status' => 'ok'], 200)
                ->header('Access-Control-Allow-Origin', config('wordpress-mcp.cors.allowed_origins', '*'))
                ->header('Access-Control-Allow-Methods', implode(', ', config('wordpress-mcp.cors.allowed_methods', ['GET', 'POST', 'OPTIONS'])))
                ->header('Access-Control-Allow-Headers', implode(', ', config('wordpress-mcp.cors.allowed_headers', ['Content-Type', 'Authorization', 'X-Requested-With'])))
                ->header('Access-Control-Max-Age', '86400');
        }

        $response = $next($request);

        // Add CORS headers to the response
        $response->headers->set('Access-Control-Allow-Origin', config('wordpress-mcp.cors.allowed_origins', '*'));
        $response->headers->set('Access-Control-Allow-Methods', implode(', ', config('wordpress-mcp.cors.allowed_methods', ['GET', 'POST', 'OPTIONS'])));
        $response->headers->set('Access-Control-Allow-Headers', implode(', ', config('wordpress-mcp.cors.allowed_headers', ['Content-Type', 'Authorization', 'X-Requested-With'])));

        return $response;
    }
}