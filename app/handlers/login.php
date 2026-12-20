<?php

['withChange' => $withSessionChange] = require __DIR__ . '/../../lib/http/session.php';
['fetch_user_by_username' => $fetchUserByUsername] = require __DIR__ . '/../repositories/user-repository.php';

return static fn(Closure $connect, Closure $handlerDefinition): Closure => $handlerDefinition(
    response: 'html',
    handler: static function (Closure $response, array $request) use (
        $connect,
        $withSessionChange,
        $fetchUserByUsername
    ): array {
        $body = $request['body'];
        $username = $body->username ?? null;
        $password = $body->password ?? null;

        if (!is_string($username) || $username === '' || !is_string($password) || $password === '') {
            return $response(200, 'Invalid username or password');
        }

        $result = $fetchUserByUsername(
            conn: $connect(),
            username: $username
        );
        if (!$result['ok']) {
            return $result;
        }

        if ($result['value'] === false || !password_verify($password, $result['value']['password'])) {
            return $response(200, "Invalid username or password");
        }

        return $withSessionChange(
            $response(status: 200, headers: ['HX-Redirect' => '/notes']),
            ['type' => 'login', 'user_id' => (int) $result['value']['id']]
        );
    },
);
