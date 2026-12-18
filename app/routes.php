<?php

$home = require __DIR__ . '/handlers/home.php';
$login = require __DIR__ . '/handlers/login.php';
$register = require __DIR__ . '/handlers/register.php';
$notes = require __DIR__ . '/handlers/notes.php';

return static fn(array $router): array => [
    $router['get']('/', $home),
    $router['post']('/login', $login),

    $router['get']('/register', $register),
    $router['post']('/register', $register),

    $router['get']('/notes', $notes)
];
