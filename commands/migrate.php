<?php

return static function (array $arguments): void {
    if (count($arguments) !== 1) {
        throw new InvalidArgumentException('Migration requires one explicit target.');
    }

    $target = $arguments[0];
    $settings = match ($target) {
        'dev' => ['DB_DEV'],
        'test' => ['DB_TEST'],
        'all' => ['DB_DEV', 'DB_TEST'],
        'production' => ['DB_PATH'],
        default => throw new InvalidArgumentException("Invalid migration target '$target'. Choose dev, test, all, or production."),
    };

    $loadEnvironment = require __DIR__ . '/../config/environment.php';
    $openDatabase = require __DIR__ . '/../config/db.php';
    $migrate = require __DIR__ . '/../db/migrate.php';
    if ($target === 'production') {
        $databasePath = require __DIR__ . '/../config/database-path.php';
        $environment = ['DB_PATH' => $databasePath(getenv('DB_PATH'))];
    } else {
        $environment = $loadEnvironment(getenv());
    }

    foreach ($settings as $setting) {
        if (!isset($environment[$setting]) || $environment[$setting] === '') {
            throw new RuntimeException("$setting is not configured.");
        }
    }

    foreach ($settings as $setting) {
        try {
            $migrate($openDatabase($environment[$setting]));
        } catch (RuntimeException $exception) {
            throw new RuntimeException("$setting migration failed. " . $exception->getMessage(), previous: $exception);
        }

        fwrite(STDOUT, "Migrated $setting.\n");
    }
};
