<?php

$defaultLayout = require __DIR__ . '/../templates/layouts/default.php';

return static fn(Closure $connect, Closure $handlerDefinition): Closure => $handlerDefinition(
    response: 'html',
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
