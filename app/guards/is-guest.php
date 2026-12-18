<?php

['html' => $response] = require __DIR__ . '/../../lib/http/response.php';
['guardDefinition' => $guardDefinition] = require __DIR__ . '/../../lib/http/guard.php';

return $guardDefinition(
    static fn(Closure $err, Closure $next): Closure =>
    static function (array $request) use ($response, $next): array {
        $isHtmx = ($_SERVER['HTTP_HX_REQUEST'] ?? '') === 'true';

        if (!empty($_SESSION['user_id'])) {
            return $response(
                status: $isHtmx ? 200 : 302,
                headers: [
                    ($isHtmx ? 'HX-Redirect' : 'Location') => '/notes'
                ]
            );
        }

        return $next($request);
    },
);