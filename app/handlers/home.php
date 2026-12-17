<?php

return static fn(Closure $connect, Closure $handlerDefinition): Closure =>
    $handlerDefinition(
        response: 'json',
        handler: static function (Closure $json): array {
            return $json(200, [
                'message' => 'hello world'
            ]);
        },
    );
