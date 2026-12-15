<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Serve static assets when running under PHP built-in server
if ($uriPath !== '/' && !str_starts_with($uriPath, '/api/')) {
    $candidateFile = realpath(__DIR__ . $uriPath);
    if ($candidateFile !== false && str_starts_with($candidateFile, __DIR__) && is_file($candidateFile)) {
        return false;
    }
}

// Load .env if present
$envPath = $rootDir . '/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv($k . '=' . $v);
        }
    }
}

require_once $rootDir . '/src/DiffEngine.php';
require_once $rootDir . '/src/Presets.php';
require_once $rootDir . '/src/Store.php';

use OpenApiDiffGuard\DiffEngine;
use OpenApiDiffGuard\Presets;
use OpenApiDiffGuard\Store;

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Serve frontend SPA entry
if ($method === 'GET' && ($uriPath === '/' || $uriPath === '/index.html')) {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/index.html');
    exit;
}

$dbUrl = getenv('DATABASE_URL');
$store = new Store($dbUrl !== false ? $dbUrl : null, $rootDir . '/migrations/001_init.sql');

if ($method === 'GET' && $uriPath === '/api/health') {
    jsonResponse([
        'status' => 'ok',
        'storageMode' => $store->storageMode(),
        'schema' => $store->schemaName(),
        'engine' => 'php8-openapi-diff',
    ]);
}

if ($method === 'GET' && $uriPath === '/api/presets') {
    jsonResponse(['presets' => Presets::all()]);
}

if ($method === 'POST' && $uriPath === '/api/diff') {
    $raw = file_get_contents('php://input') ?: '';
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        jsonResponse(['error' => 'Invalid JSON request payload'], 400);
    }

    $baseline = $body['baseline'] ?? null;
    $candidate = $body['candidate'] ?? null;
    if (is_string($baseline)) {
        $baseline = json_decode($baseline, true);
    }
    if (is_string($candidate)) {
        $candidate = json_decode($candidate, true);
    }
    if (!is_array($baseline) || !is_array($candidate)) {
        jsonResponse(['error' => 'Both baseline and candidate must be valid OpenAPI JSON objects'], 422);
    }

    $presetId = (string)($body['presetId'] ?? 'custom');
    $engine = new DiffEngine();
    $result = $engine->compare($baseline, $candidate);
    $store->saveAudit($presetId, $result);

    jsonResponse($result);
}

if ($method === 'GET' && $uriPath === '/api/history') {
    jsonResponse([
        'storageMode' => $store->storageMode(),
        'audits' => $store->listRecentAudits(12),
    ]);
}

jsonResponse(['error' => 'Route not found'], 404);
