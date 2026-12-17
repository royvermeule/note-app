<?php

return static function (array $environment): array {
    $path = __DIR__ . '/.env';
    $defaults = is_file($path) ? parse_ini_file($path, false, INI_SCANNER_RAW) : [];

    if ($defaults === false) {
        throw new RuntimeException('Could not read the environment configuration');
    }

    return array_replace($defaults, $environment);
};
