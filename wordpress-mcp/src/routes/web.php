<?php

use Illuminate\Support\Facades\Route;
use WordPressMCP\Http\Controllers\WordPressMCPController;

Route::prefix('wp-mcp')->group(function () {
    // Main MCP endpoint
    Route::post('/', [WordPressMCPController::class, 'handle']);
    
    // Health check endpoint
    Route::get('/health', [WordPressMCPController::class, 'health']);
    
    // Info endpoint for debugging
    Route::get('/info', [WordPressMCPController::class, 'info']);
});