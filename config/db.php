<?php

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$resolvePath = static function (string $path): string {
    if ($path === '' || $path === ':memory:' || str_starts_with($path, 'file:')
        || str_starts_with($path, '/') || str_starts_with($path, '\\')
        || preg_match('~^[a-z]:[/\\\\\\\\]~i', $path)
    ) {
        return $path;
    }

    return dirname(__DIR__) . '/' . $path;
};

return static function (string $path, bool $mustExist = false) use ($resolvePath, $options): PDO {
    $path = $resolvePath($path);
    if ($mustExist && !is_file($path)) {
        throw new RuntimeException('DB_DEV must point to an existing SQLite file');
    }

    $connection = new PDO('sqlite:' . $path, options: $options);
    $connection->exec('PRAGMA foreign_keys = ON');
    if ((int) $connection->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
        throw new RuntimeException('SQLite foreign-key enforcement is unavailable');
    }

    return $connection;
};
