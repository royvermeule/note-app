<?php

[
    'ok' => $ok,
    'err' => $err
] = require __DIR__ . '/../../lib/result.php';

$fetchUserByUsername = static function (PDO $conn, string $username) use (
    $ok,
    $err
) {
    try {
        $stmt = $conn->prepare(
            'SELECT * FROM users WHERE username = :username'
        );
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        return $ok($user);
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

$addUser = static function (
    PDO $conn,
    string $username,
    string $passwordHash
) use (
    $ok,
    $err
) {
    try {
        $sql = <<<SQL
            INSERT INTO users (username, password, reset_token)
                    VALUES (:username, :password, :reset_token)
                    ON CONFLICT(username) DO NOTHING
        SQL;
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            'username' => $username,
            'password' => $passwordHash,
            'reset_token' => ''
        ]);

        return $ok($stmt->rowCount());
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

return [
    'fetch_user_by_username' => $fetchUserByUsername,
    'add_user' => $addUser
];
