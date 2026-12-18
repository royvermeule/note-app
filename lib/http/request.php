<?php

['ok' => $ok] = require __DIR__ . '/../result.php';
$decodeBody = require __DIR__ . '/request-body.php';

/**
 * @param array<string, mixed> $server
 * @param array<array-key, mixed> $queryValues
 * @return array{ok: true, value: array{method: string, path: string, host: string, remote_addr: string, query_str: string, body: mixed, query: array<array-key, mixed>, is_htmx: bool, session: array}}|array{ok: false, error: array{status: int, message: string}}
 */
return static function (array $server, string $rawBody, array $queryValues = []) use ($ok, $decodeBody): array {
    $uri = $server['REQUEST_URI'] ?? '/';
    [$path, $query] = array_pad(explode('?', $uri, 2), 2, '');

    $body = $decodeBody($server['CONTENT_TYPE'] ?? '', $rawBody);
    if (!$body['ok']) {
        return $body;
    }

    return $ok([
        'method' => $server['REQUEST_METHOD'] ?? 'GET',
        'path' => $path,
        'host' => $server['HTTP_HOST'] ?? '',
        'remote_addr' => $server['REMOTE_ADDR'] ?? '',
        'query_str' => $server['QUERY_STRING'] ?? $query,
        'body' => $body['value'],
        'query' => $queryValues,
        'is_htmx' => ($server['HTTP_HX_REQUEST'] ?? '') === 'true',
        'session' => [],
    ]);
};
