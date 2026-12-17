<?php

/**
 * @template T
 * @param T $value
 * @return array{ok: true, value: T}
 */
$ok = static fn(mixed $value): array => [
    'ok' => true,
    'value' => $value,
];

/**
 * @template E
 * @param E $error
 * @return array{ok: false, error: E}
 */
$err = static fn(mixed $error): array => [
    'ok' => false,
    'error' => $error,
];

$fold = static fn(
    Closure $onOk,
    Closure $onErr
): Closure =>
    static fn(array $result): mixed =>
        $result['ok']
            ? $onOk($result['value'])
            : $onErr($result['error']);

return [
    'ok' => $ok,
    'err' => $err,
    'fold' => $fold,
];
