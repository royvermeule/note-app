<?php

return static function (string|false $path, bool $mustExist = false): string {
    if ($path === false || $path === '') {
        throw new RuntimeException('DB_PATH is not configured');
    }

    $windows = DIRECTORY_SEPARATOR === '\\';
    $normalized = $windows ? str_replace('\\', '/', $path) : $path;
    $absolute = $windows
        ? preg_match('~\A(?:[a-z]:/|//[^/?]+/[^/]+/)~i', $normalized) === 1
        : str_starts_with($normalized, '/');
    $filename = basename($normalized);
    if (!$absolute || str_ends_with($normalized, '/') || in_array($filename, ['.', '..'], true)
        || ($windows && (str_contains($filename, ':') || rtrim($filename, ' .') !== $filename))
    ) {
        throw new RuntimeException('DB_PATH must be an absolute SQLite file path');
    }

    $directory = realpath(dirname($normalized));
    if ($directory === false || !is_dir($directory)) {
        throw new RuntimeException('DB_PATH must use an existing directory');
    }

    $candidate = $directory . DIRECTORY_SEPARATOR . $filename;
    $resolved = realpath($candidate);
    if ($resolved === false && ($mustExist || is_link($candidate))) {
        throw new RuntimeException('DB_PATH must point to an existing SQLite file');
    }
    if ($resolved !== false && !is_file($resolved)) {
        throw new RuntimeException('DB_PATH must point to a SQLite file');
    }

    $database = $resolved === false ? $candidate : $resolved;
    $checkout = realpath(dirname(__DIR__));
    $prefix = $checkout . DIRECTORY_SEPARATOR;
    foreach ([$candidate, $database] as $location) {
        if ($windows ? stripos($location, $prefix) === 0 : str_starts_with($location, $prefix)) {
            throw new RuntimeException('DB_PATH must be outside the framework checkout');
        }
    }

    return $database;
};
