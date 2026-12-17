<?php
$base = require __DIR__ . '/base.php';

return static function (
    string $pageDir,
    string $title,
    array  $data = [],
) use ($base): string {
    $page = require $pageDir;

    return $base($title, $page($data));
};
