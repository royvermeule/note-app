<?php

['ok' => $ok, 'err' => $err] = require __DIR__ . '/result.php';

$stringField = static fn(string $field, string $label, int $min, int $max): Closure =>
    static function (mixed $body) use (
            $field, $label, $min, $max, $ok, $err
        ): array {
        $value = $body instanceof stdClass ? ($body->{$field} ?? null) : null;

        if (!is_string($value)) {
            return $err("$label must be a string");
        }

        if (preg_match("/\A.{{$min},{$max}}\z/us", $value) !== 1) {
            return $err("$label must be between $min and $max characters");
        }

        return $ok($value);
    };

$typedField = static fn(Closure $matches, string $expected): Closure =>
    static fn(string $field, string $label): Closure =>
        static function (mixed $body) use (
            $field, $label, $matches, $expected, $ok, $err
        ): array {
            $value = $body instanceof stdClass ? ($body->{$field} ?? null) : null;

            return $matches($value)
                ? $ok($value)
                : $err("$label must be $expected");
        };

return [
    'stringField' => $stringField,
    'integerField' => $typedField(is_int(...), 'an integer'),
    'numberField' => $typedField(
        static fn(mixed $value): bool => is_int($value) || (is_float($value) && is_finite($value)),
        'a finite number',
    ),
    'booleanField' => $typedField(is_bool(...), 'a boolean'),
    'arrayField' => $typedField(is_array(...), 'an array'),
    'objectField' => $typedField(static fn(mixed $value): bool => $value instanceof stdClass, 'an object'),
];
