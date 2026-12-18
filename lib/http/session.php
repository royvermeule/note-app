<?php

// Session changes are data attached to a successful HTTP response Result.
$withChange = static function (array $result, array $change): array {
    if ($result['ok']) {
        $result['value']['session_change'] = $change;
    }

    return $result;
};

$idleTimeout = 30 * 60;
$absoluteTimeout = 8 * 60 * 60;

// Refresh authentication timestamps and expire old sessions using an explicit clock.
$refresh = static function (array $session, int $now) use ($idleTimeout, $absoluteTimeout): array {
    if (empty($session['user_id'])) {
        return $session;
    }

    // Sessions created before timestamp tracking receive their timestamps on first use.
    $authenticatedAt = $session['_authenticated_at'] ?? $now;
    $lastActivityAt = $session['_last_activity_at'] ?? $now;
    if ($now - $authenticatedAt >= $absoluteTimeout || $now - $lastActivityAt >= $idleTimeout) {
        return [];
    }

    return array_replace($session, [
        '_authenticated_at' => $authenticatedAt,
        '_last_activity_at' => $now,
    ]);
};

// PHP can emit a warning when a session write fails even if the function returns true.
$run = static function (Closure $operation, string $failure): void {
    set_error_handler(static function (int $severity, string $message): never {
        throw new RuntimeException($message);
    }, E_WARNING);

    try {
        if (!$operation()) {
            throw new RuntimeException($failure);
        }
    } finally {
        restore_error_handler();
    }
};

$start = static function (bool $secure, int $now) use ($run, $refresh, $absoluteTimeout): array {
    $run(static fn(): bool => session_start([
        'use_strict_mode' => 1,
        'use_cookies' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'cookie_lifetime' => 0,
        'cookie_path' => '/',
        'cookie_secure' => $secure,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'gc_maxlifetime' => $absoluteTimeout,
    ]), 'Could not start the session');

    $_SESSION = $refresh($_SESSION, $now);
    return $_SESSION;
};

$rotate = static function () use ($run): void {
    // Preserve an anonymous old session for concurrent requests, then rotate the ID
    // before putting authenticated data into the new session.
    $_SESSION = [];
    $run(static fn(): bool => session_regenerate_id(false), 'Could not rotate the session ID');
};

$commit = static function (?array $change, int $now) use ($run, $rotate): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if ($change !== null) {
            throw new LogicException('A session change requires an active session');
        }
        return;
    }

    if ($change !== null) {
        switch ($change['type'] ?? null) {
            case 'login':
                $userId = $change['user_id'] ?? null;
                if (!is_int($userId) || $userId <= 0) {
                    throw new InvalidArgumentException('Login requires a valid user ID');
                }

                $rotate();
                $_SESSION = [
                    'user_id' => $userId,
                    '_authenticated_at' => $now,
                    '_last_activity_at' => $now,
                ];
                break;
            case 'logout':
                $rotate();
                break;
            default:
                throw new InvalidArgumentException('Unknown session change');
        }
    }

    $run(session_write_close(...), 'Could not close the session');
};

$abort = static function () use ($run): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $run(session_abort(...), 'Could not abort the session');
    }
};

return [
    'withChange' => $withChange,
    'refresh' => $refresh,
    'start' => $start,
    'commit' => $commit,
    'abort' => $abort,
];
