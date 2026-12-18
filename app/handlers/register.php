<?php

$registrationPage = static function (
    Closure $defaultLayout,
    Closure $response
) {
    return $response(200, $defaultLayout(
        pageDir: __DIR__ . '/../templates/pages/register.php',
        title: 'Register'
    ));
};

$addUser = static function (
    mixed $body,
    Closure $validateUsername,
    Closure $validatePassword,
    Closure $response,
    Closure $connect,
    Closure $err
): array {
    $username = $validateUsername($body);
    if (!$username['ok']) {
        return $response(200, $username['error']);
    }
    $password = $validatePassword($body);
    if (!$password['ok']) {
        return $response(200, $password['error']);
    }

    $plainPassword = $password['value'];
    if ($plainPassword !== ($body->password_confirm ?? null)) {
        return $response(200, 'Passwords must match');
    }
    if (PASSWORD_DEFAULT === PASSWORD_BCRYPT && (strlen($plainPassword) > 72 || str_contains($plainPassword, "\0"))) {
        return $response(200, 'Password must be at most 72 bytes and contain no null bytes');
    }

    try {
        /** @var PDO $conn */
        $conn = $connect();
        $stmt = $conn->prepare(
            'INSERT INTO users (username, password, reset_token)
                    VALUES (:username, :password, :reset_token)
                    ON CONFLICT(username) DO NOTHING'
        );
        $stmt->execute([
            'username' => $username['value'],
            'password' => password_hash($plainPassword, PASSWORD_DEFAULT),
            'reset_token' => '',
        ]);

        if ($stmt->rowCount() === 0) {
            return $response(200, 'Username already exists');
        }

        return $response(200, 'User registered', [
            'HX-Redirect' => '/'
        ]);
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

['err' => $err] = require __DIR__ . '/../../lib/result.php';
[
    'validateUsername' => $validateUsername,
    'validatePassword' => $validatePassword
] = require __DIR__ . '/../validators/validate-user.php';

$defaultLayout = require  __DIR__ . '/../templates/layouts/default.php';

return static fn(Closure $connect, Closure $handlerDefinition) => $handlerDefinition(
    response: 'html',
    handler: static function (Closure $response, array $request) use (
        $connect,
        $validateUsername,
        $validatePassword,
        $err,
        $registrationPage,
        $defaultLayout,
        $addUser
    ): array {
        if ($request['method'] === 'GET') {
            return $registrationPage(
                defaultLayout: $defaultLayout,
                response: $response
            );
        }

        if ($request['method'] === 'POST') {
            return $addUser(
                body: $request['body'],
                validateUsername: $validateUsername,
                validatePassword: $validatePassword,
                response: $response,
                connect: $connect,
                err: $err
            );
        }

        return $response(400);
    }
);
