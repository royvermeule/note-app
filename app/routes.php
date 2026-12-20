<?php

$loadHandler = static fn(string $name): Closure => require __DIR__ . '/handlers/' . $name . '.php';

$index = $loadHandler('index');
$login = $loadHandler('login');
$register = $loadHandler('register');
$notes = $loadHandler('notes');
$getNotes = $loadHandler('get-notes');
$addNote = $loadHandler('add-note');
$deleteNote = $loadHandler('delete-note');

return static fn(array $router): array => [
    $router['get']('/', $index),
    $router['post']('/login', $login),

    $router['get']('/register', $register),
    $router['post']('/register', $register),

    $router['get']('/notes', $notes),
    $router['get']('/get-notes', $getNotes),
    $router['post']('/add-note', $addNote),
    $router['delete']('/delete-note', $deleteNote),
];
