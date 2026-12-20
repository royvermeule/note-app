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

['add_user' => $addUserToDb] = require __DIR__ . '/../repositories/user-repository.php';

$addUser = static function (
    mixed $body,
    Closure $validateUsername,
    Closure $validatePassword,
    Closure $response,
    Closure $connect,
) use (
    $addUserToDb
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

    $result = $addUserToDb(
        conn: $connect(),
        username: $username,
        password: $password
    );

    if (!$result['ok']) {
        return $result;
    }

    if ($result['value'] === 0) {
        return $response(200, 'Username already exists');
    }

    return $response(200, 'User registered', [
        'HX-Redirect' => '/'
    ]);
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
            );
        }

        return $response(400);
    }
);
