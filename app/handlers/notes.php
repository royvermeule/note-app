<?php

$defaultLayout = require __DIR__ . '/../templates/layouts/default.php';
$isAuthenticatedGuard = require __DIR__ . '/../guards/is-authenticated.php';

return static fn (Closure $connect, Closure $handlerDefinition) => $handlerDefinition(
    response: 'html',
    guards: [
        $isAuthenticatedGuard
    ],
    handler: static function (Closure $response) use (
        $defaultLayout
    ) {
        return $response(200, $defaultLayout(
            pageDir: __DIR__ . '/../templates/pages/notes.php',
            title: 'Notes'
        ));
    }
);
