<?php

$defaultLayout = require __DIR__ . '/../templates/layouts/default.php';
$isGuestGuard = require __DIR__ . '/../guards/is-guest.php';

return static fn(Closure $connect, Closure $handlerDefinition): Closure => $handlerDefinition(
    response: 'html',
    guards: [$isGuestGuard],
    handler: static function (Closure $html) use (
        $defaultLayout
    ): array {
        return $html(200, $defaultLayout(
            pageDir: __DIR__ . '/../templates/pages/index.php',
            title: 'Home',
            data: [
                "name" => "Roy"
            ]
        ));
    },
);
