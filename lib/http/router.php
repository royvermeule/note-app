<?php

$result = require __DIR__ . '/../result.php';
$responders = require __DIR__ . '/response.php';
unset($responders['emit']);

['applyGuards' => $applyGuards] = require __DIR__ . '/guard.php';

/** @return array{method: string, path: string, handler: Closure(Closure, Closure): Closure} */
$route = static fn(
    string  $method,
    string  $path,
    Closure $handler
): array => [
    'method' => $method,
    'path' => $path,
    'handler' => $handler,
];

$get = static fn(string $path, Closure $handler): array => $route('GET', $path, $handler);

$post = static fn(string $path, Closure $handler): array => $route('POST', $path, $handler);

$delete = static fn(string $path, Closure $handler): array => $route('DELETE', $path, $handler);

/**
 * @param list<array{method: string, path: string, handler: Closure}> $routes
 * @param array{method: string, path: string} $request
 * @return array{ok: true, value: Closure}|array{ok: false, error: array{status: int, message: string, headers?: array<string, string>}}
 */
$resolve = static function (
    array $routes,
    array $request
) use ($result): array {
    $allowed = [];
    foreach ($routes as $route) {
        if ($route['path'] !== $request['path']) {
            continue;
        }

        if ($route['method'] === $request['method']) {
            return $result['ok']($route['handler']);
        }

        $allowed[$route['method']] = true;
    }

    if ($allowed !== []) {
        return $result['err']([
            'status' => 405,
            'message' => 'Method not allowed',
            'headers' => ['Allow' => implode(', ', array_keys($allowed))],
        ]);
    }

    return $result['err']([
        'status' => 404,
        'message' => 'Not found',
    ]);
};

$router = static fn(array $routes): Closure => static fn(array $request): array => $resolve($routes, $request);

/**
 * Handlers and guards return a successful HTTP response for expected client
 * errors. A failed HTTP Result carries a Throwable for the outer boundary.
 *
 * @param list<Closure(Closure): Closure> $guards
 * @return Closure(array): array{ok: true, value: array{status: int, headers: array<string, string>, body: string, session_change?: array}}|array{ok: false, error: Throwable}
 */
$handlerDefinition = static function (
    string  $response,
    Closure $handler,
    array   $guards = []
) use ($responders, $applyGuards): Closure {
    $respond = $responders[$response]
        ?? throw new InvalidArgumentException("Unknown response type: $response");

    return $applyGuards(
        $guards,
        static fn(array $request): array => $handler($respond, $request)
    );
};

return [
    'get' => $get,
    'post' => $post,
    'delete' => $delete,
    'resolve' => $resolve,
    'router' => $router,
    'handlerDefinition' => $handlerDefinition
];
