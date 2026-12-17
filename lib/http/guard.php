<?php

['err' => $err] = require __DIR__ . '/../result.php';

// A guard receives ($err, $next) and returns a request handler.
$guardDefinition = static fn(Closure $guard): Closure =>
    static fn(Closure $next): Closure => $guard($err, $next);

$applyGuards = static fn(array $guards, Closure $handler): Closure =>
    array_reduce(
        array_reverse($guards),
        static fn(Closure $next, Closure $guard): Closure => $guard($next),
        $handler,
    );

return [
    'guardDefinition' => $guardDefinition,
    'applyGuards' => $applyGuards,
];
