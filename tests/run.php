<?php

$same = static function (mixed $expected, mixed $actual, string $label): void {
    if ($expected !== $actual) {
        throw new RuntimeException($label . "\nExpected " . var_export($expected, true)
            . "\nReceived " . var_export($actual, true));
    }
};

$throws = static function (string $type, Closure $run) use ($same): void {
    try {
        $run();
    } catch (Throwable $exception) {
        $same(true, $exception instanceof $type, "Expected $type, got $exception");
        return;
    }
    throw new RuntimeException("Expected $type to be thrown");
};

$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'funcyphp-' . bin2hex(random_bytes(8));
if (!mkdir($temporary, 0700)) {
    throw new RuntimeException('Could not create the test directory');
}

$exit = 0;
try {
    $availableSuites = ['core', 'sqlite', 'http'];
    $suites = array_slice($argv, 1) ?: $availableSuites;
    foreach ($suites as $suite) {
        if (!in_array($suite, $availableSuites, true)) {
            throw new InvalidArgumentException("Unknown test suite $suite");
        }
        require __DIR__ . "/$suite.php";
        fwrite(STDOUT, "PASS $suite\n");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "$exception\n");
    $exit = 1;
} finally {
    foreach (glob($temporary . '/*') as $file) {
        unlink($file);
    }
    rmdir($temporary);
}
exit($exit);
