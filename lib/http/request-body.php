<?php

['ok' => $ok, 'err' => $err] = require __DIR__ . '/../result.php';

/** @return array{ok: true, value: mixed}|array{ok: false, error: array{status: int, message: string}} */
return static function (string $contentType, string $rawBody, bool $allowForm = false) use ($ok, $err): array {
    if ($rawBody === '') {
        return $ok(null);
    }

    $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
    if ($allowForm && $mediaType === 'application/x-www-form-urlencoded') {
        parse_str($rawBody, $fields);
        return $ok((object) $fields);
    }

    if ($mediaType !== 'application/json'
        && preg_match('~\Aapplication/[a-z0-9!#$%&\x27*+.^_`|\~-]+\+json\z~', $mediaType) !== 1
    ) {
        return $err(['status' => 415, 'message' => 'Unsupported media type']);
    }

    try {
        return $ok(json_decode($rawBody, flags: JSON_THROW_ON_ERROR));
    } catch (JsonException) {
        return $err(['status' => 400, 'message' => 'Malformed JSON body']);
    }
};
