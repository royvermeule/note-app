<?php

['guardDefinition' => $guardDefinition] = require __DIR__ . '/../../lib/http/guard.php';
['html' => $response] = require __DIR__ . '/../../lib/http/response.php';

return $guardDefinition(
    static fn(Closure $err, Closure $next): Closure =>
    static function (array $request) use ($response, $next): array {
        if (empty($_SESSION['user_id'])) {
            return $response(
                status: 200,
                headers: [
                    'HX-Redirect' => '/'
                ]
            );
        }

        return $next($request);
    },
);
