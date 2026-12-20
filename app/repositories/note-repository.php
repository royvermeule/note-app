<?php

[
    'ok' => $ok,
    'err' => $err
] = require __DIR__ . '/../../lib/result.php';

$fetchNotesByUserId = static function (PDO $conn, int $userId, ?string $order = null) use (
    $ok,
    $err
) {
    try {
        $allowedOrders = [
            'newest' => 'created_at DESC',
            'oldest' => 'created_at ASC',
            'name_asc'  => 'name ASC',
            'name_desc' => 'name DESC'
        ];

        $orderSql = isset($allowedOrders[$order])
            ? 'ORDER BY ' . $allowedOrders[$order]
            : '';

        $stmt = $conn->prepare(
            'SELECT * FROM notes WHERE user_id = :user_id ' . $orderSql
        );
        $stmt->execute([
            'user_id' => $userId
        ]);
        $notes = $stmt->fetchAll();

        return $ok($notes);
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

$addNote = static function (
    PDO $conn,
    int $userId,
    string $name,
    string $description,
    string $createdAt
) use (
    $ok,
    $err
) {
    try {
        $sql = <<<SQL
            INSERT INTO notes
                   (user_id, note_name, note_description, created_at)
            VALUES (:user_id, :note_name, :note_description, :created_at)
            ON CONFLICT(note_name) DO NOTHING
        SQL;

        $stmt = $conn->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'note_name' => $name,
            'note_description' => $description,
            'created_at' => $createdAt
        ]);
        $noteId = $conn->lastInsertId();

        return $ok([
            'note_id' => $noteId,
            'row_count' => $stmt->rowCount()
        ]);
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

$deleteNote = static function (PDO $conn, int $noteId, int $userId) use (
    $ok,
    $err
) {
    try {
        $stmt = $conn->prepare(
            'DELETE FROM notes WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            'id' => $noteId,
            'user_id' => $userId
        ]);

        return $ok('Note deleted');
    } catch (\PDOException $exception) {
        return $err($exception);
    }
};

return [
    'fetch_notes_by_user_id' => $fetchNotesByUserId,
    'add_note' => $addNote,
    'delete_note' => $deleteNote
];