<?php

$home = require __DIR__ . '/handlers/home.php';

return static fn(array $router): array => [
    $router['get']('/', $home),
];
