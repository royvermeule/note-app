<?php

['ok' => $ok, 'err' => $err] = require __DIR__ . '/../result.php';

/**
 * @return array{status: int, headers: array<string, string>, body: string}
 */
$response = static fn(int $status, string $type, string $body, array $headers): array => [
    'status' => $status,
    'headers' => ['Content-Type' => $type] + $headers,
    'body' => $body,
];

/**
 * @param array<string, string> $headers
 * @return array{ok: true, value: array{status: int, headers: array<string, string>, body: string}}|array{ok: false, error: JsonException}
 */
$json = static function (int $status, array $body, array $headers = []) use ($response, $ok, $err): array {
    try {
        return $ok($response($status, 'application/json', json_encode($body, JSON_THROW_ON_ERROR), $headers));
    } catch (JsonException $exception) {
        return $err($exception);
    }
};

$text = static fn(string $subtype): Closure =>
    static fn(int $status, string $body = '', array $headers = []): array =>
        $ok($response($status, "text/$subtype", $body, $headers));

/** @param array{status: int, headers: array<string, string>, body: string} $response */
$emit = static function (array $response, bool $sendBody = true): void {
    http_response_code($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header("$name: $value");
    }

    if ($sendBody) {
        echo $response['body'];
    }
};

return [
    'json' => $json,
    'html' => $text('html'),
    'plain' => $text('plain'),
    'css' => $text('css'),
    'emit' => $emit,
];
