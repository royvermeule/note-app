<?php

['err' => $err] = require __DIR__ . '/../../lib/result.php';
['withChange' => $withSessionChange] = require __DIR__ . '/../../lib/http/session.php';

return static fn(Closure $connect, Closure $handlerDefinition): Closure => $handlerDefinition(
    response: 'html',
    handler: static function (Closure $response, array $request) use (
        $connect,
        $err,
        $withSessionChange
    ): array {
        $body = $request['body'];
        $username = $body->username ?? null;
        $password = $body->password ?? null;

        if (!is_string($username) || $username === '' || !is_string($password) || $password === '') {
            return $response(200, 'Invalid username or password');
        }

        try {
            /** @var PDO $conn */
            $conn = $connect();
            $stmt = $conn->prepare(
                "SELECT id, password FROM users WHERE username = :username"
            );
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch();

            if ($user === false || !password_verify($password, $user['password'])) {
                return $response(200, "Invalid username or password");
            }

            return $withSessionChange(
                $response(status: 200, headers: ['HX-Redirect' => '/notes']),
                ['type' => 'login', 'user_id' => (int) $user['id']]
            );
        } catch (\PDOException $exception) {
            return $err($exception);
        }
    },
);
