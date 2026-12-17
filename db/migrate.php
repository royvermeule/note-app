<?php

return static function (PDO $conn): void {
    $createNotes = <<<'SQL'
    CREATE TABLE IF NOT EXISTS notes (
        id INTEGER PRIMARY KEY,
        user_id INTEGER REFERENCES users(id),
        note_name TEXT NOT NULL UNIQUE,
        note_description TEXT NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )
    SQL;
    $createUsers = <<<'SQL'
    CREATE TABLE %s (
        id INTEGER PRIMARY KEY,
        username TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        reset_token TEXT NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )
    SQL;
    if ($conn->inTransaction()) {
        throw new LogicException('Run SQLite migrations outside an existing transaction');
    }

    $foreignKeysEnabled = (bool) $conn->query('PRAGMA foreign_keys')->fetchColumn();
    $conn->exec('PRAGMA foreign_keys = OFF');

    try {
        $conn->beginTransaction();
        $version = (int) $conn->query('PRAGMA user_version')->fetchColumn();
        if ($version < 0 || $version > 1) {
            throw new RuntimeException("Unsupported SQLite schema version $version");
        }

        if ($version === 0) {
            // Version zero covers fresh databases and unversioned bundled schemas.
            $id = $conn->query("SELECT type, pk FROM pragma_table_info('users') WHERE name = 'id'")
                ->fetch(PDO::FETCH_ASSOC);

            if ($id === false) {
                $conn->exec(sprintf($createUsers, 'users'));
            } elseif (strtoupper($id['type']) !== 'INTEGER' || (int) $id['pk'] !== 1) {
                $conn->exec(sprintf($createUsers, 'users_new'));
                // Copy assigned IDs first so generated IDs cannot collide with them.
                $conn->exec(
                    'INSERT INTO users_new (id, username, created_at, updated_at)
                     SELECT id, username, created_at, updated_at FROM users WHERE id IS NOT NULL'
                );
                $conn->exec(
                    'INSERT INTO users_new (username, created_at, updated_at)
                     SELECT username, created_at, updated_at FROM users WHERE id IS NULL ORDER BY rowid'
                );
                $conn->exec('DROP TABLE users');
                $conn->exec('ALTER TABLE users_new RENAME TO users');
            }

            $conn->exec($createNotes);
            $conn->exec('PRAGMA user_version = 1');
        }

        $violation = $conn->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC);
        if ($violation !== false) {
            throw new RuntimeException("SQLite foreign-key violation in {$violation['table']} at row {$violation['rowid']}");
        }

        $conn->commit();
    } finally {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        if ($foreignKeysEnabled) {
            $conn->exec('PRAGMA foreign_keys = ON');
        }
    }
};
