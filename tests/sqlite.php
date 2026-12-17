<?php

$openDatabase = require $root . '/config/db.php';
$databasePath = require $root . '/config/database-path.php';
$migrate = require $root . '/db/migrate.php';
$throws(RuntimeException::class, static fn() => $databasePath(false));
$throws(RuntimeException::class, static fn() => $databasePath('db/dev.sqlite'));
$throws(RuntimeException::class, static fn() => $databasePath($root . '/db/dev.sqlite'));
$throws(RuntimeException::class, static fn() => $databasePath($temporary . '/missing.sqlite', mustExist: true));

$legacy = $openDatabase(':memory:');
$legacy->exec(
    "CREATE TABLE users (id INT PRIMARY KEY, username TEXT NOT NULL UNIQUE, created_at TEXT, updated_at TEXT);
     CREATE TABLE notes (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id),
         note_name TEXT UNIQUE NOT NULL, note_description TEXT NOT NULL, created_at TEXT, updated_at TEXT);
     INSERT INTO users (id, username) VALUES (7, 'assigned'), (NULL, 'unassigned');
     INSERT INTO notes (user_id, note_name, note_description) VALUES (7, 'saved', 'legacy note');"
);
$same(1, (int) $legacy->query('PRAGMA foreign_keys')->fetchColumn(), 'Adapter enables foreign keys');
$migrate($legacy);
$migrate($legacy);
$same(1, (int) $legacy->query('PRAGMA user_version')->fetchColumn(), 'Migration records the schema version');
$same([7, 8], array_map('intval', $legacy->query('SELECT id FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
    'Legacy migration preserves assigned IDs and fills null IDs');
$same(7, (int) $legacy->query('SELECT user_id FROM notes')->fetchColumn(), 'Legacy migration preserves note references');
$throws(PDOException::class, static fn() => $legacy->exec(
    "INSERT INTO notes (user_id, note_name, note_description) VALUES (99, 'orphan', 'invalid note')"
));

$orphaned = $openDatabase(':memory:');
$orphaned->exec('PRAGMA foreign_keys = OFF');
$orphaned->exec(
    "CREATE TABLE users (id INT PRIMARY KEY, username TEXT NOT NULL UNIQUE, created_at TEXT, updated_at TEXT);
     CREATE TABLE notes (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id));
     INSERT INTO notes VALUES (1, 99);"
);
$orphaned->exec('PRAGMA foreign_keys = ON');
$throws(RuntimeException::class, static fn() => $migrate($orphaned));
$same(0, (int) $orphaned->query('PRAGMA user_version')->fetchColumn(), 'A rejected migration rolls back its version');
$same('INT', $orphaned->query("SELECT type FROM pragma_table_info('users') WHERE name = 'id'")->fetchColumn(),
    'A rejected migration rolls back the rebuild');
$same(1, (int) $orphaned->query('PRAGMA foreign_keys')->fetchColumn(), 'A rejected migration restores enforcement');
$orphaned->exec('PRAGMA user_version = 2');
$throws(RuntimeException::class, static fn() => $migrate($orphaned));

$source = $openDatabase($temporary . '/source.sqlite');
$migrate($source);
$source->exec("INSERT INTO users (id, username) VALUES (1, 'backupuser')");
$source->exec("INSERT INTO notes (user_id, note_name, note_description) VALUES (1, 'saved', 'snapshot note')");
$snapshot = $temporary . '/snapshot.sqlite';
$source->exec('VACUUM INTO ' . $source->quote($snapshot));
$restorePath = $temporary . '/restored.sqlite';
$same(true, copy($snapshot, $restorePath), 'Copy snapshot to a separate restore path');
$restored = $openDatabase($restorePath);
$same('ok', $restored->query('PRAGMA integrity_check')->fetchColumn(), 'Restore integrity');
$same([], $restored->query('PRAGMA foreign_key_check')->fetchAll(), 'Restore foreign-key integrity');
$migrate($restored);
$same('backupuser', $restored->query('SELECT username FROM users WHERE id = 1')->fetchColumn(), 'Restore user');
$same('snapshot note', $restored->query('SELECT note_description FROM notes WHERE user_id = 1')->fetchColumn(), 'Restore note');
$same(1, $restored->exec("INSERT INTO users (username) VALUES ('restoreduser')"), 'Write to the restored database');
unset($source, $restored);
