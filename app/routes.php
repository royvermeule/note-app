<?php

$home = require __DIR__ . '/handlers/home.php';
$login = require __DIR__ . '/handlers/login.php';

return static fn(array $router): array => [
    $router['get']('/', $home),
    $router['post']('/login', $login),
];
