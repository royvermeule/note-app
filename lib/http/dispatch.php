<?php

$result = require __DIR__ . '/../result.php';

/**
 * @param (Closure(array, Closure): array)|null $prepareRequest Runs after route resolution and can respond before dispatch.
 */
return static fn(
    Closure $router,
    Closure $connect,
    Closure $handlerDefinition,
    ?Closure $prepareRequest = null,
): Closure =>
    static fn(array $request): array =>
        $result['fold'](
            onOk: static function (Closure $factory) use (
                $connect, $handlerDefinition, $prepareRequest, $request
            ): array {
                $handler = static fn(array $prepared): array =>
                    $factory($connect, $handlerDefinition)($prepared);

                return $prepareRequest === null
                    ? $handler($request)
                    : $prepareRequest($request, $handler);
            },
            onErr: $handlerDefinition(
                response: 'json',
                handler: static fn(Closure $json, array $error): array =>
                    $json($error['status'], ['error' => $error['message']], $error['headers'] ?? []),
            ),
        )($router($request));
