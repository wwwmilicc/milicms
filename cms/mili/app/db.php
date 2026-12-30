<?php
// The SQLite database: open it, and bring its tables up to date with the scripts in migrations/.
declare(strict_types=1);

function db_open(string $file, bool $migrate = true): PDO
{
    $db = new PDO("sqlite:$file", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');
    // No WAL: some virtual hosts keep their files on network storage, where WAL is not reliable.
    if ($migrate) db_migrate($db, dirname($file) . '/backups');
    return $db;
}

// The SQL of this program is what SQLITE_MIN runs: the PHP of many virtual hosts uses the SQLite of CentOS 7, whatever
// PHP version is chosen. So no ON CONFLICT … DO UPDATE (3.24: db_put), no VACUUM INTO (3.27: db_copy), no WITH and no
// VALUES outside INSERT (3.8.3), no WITHOUT ROWID (3.8.2), at most 999 ? in a statement; and no index with WHERE (3.8.0):
// one such index in the file, and that SQLite refuses the whole database.
const SQLITE_MIN = '3.7.17';
// What such an SQLite says of a database from before 3.16, which had these.
const SQLITE_TOO_OLD = '/malformed database schema .* near "(WHERE|WITHOUT)"/';

/** Sets the columns $set of the row whose key has the values $key (column => value, both), or adds that row. */
function db_put(PDO $db, string $table, array $key, array $set): void
{
    $update = function () use ($db, $table, $key, $set): bool {
        $st = $db->prepare("UPDATE $table SET " . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($set)))
            . ' WHERE ' . implode(' AND ', array_map(fn ($c) => "$c = ?", array_keys($key))));
        $st->execute([...array_values($set), ...array_values($key)]);
        return $st->rowCount() > 0;
    };
    if ($update()) return;
    $row = $key + $set;
    try {
        $db->prepare("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    } catch (PDOException $e) {
        if (!$update()) throw $e; // else another request added the row at the same moment
    }
}

/**
 * Writes the database $db to the new file $file, as it is at one moment, whatever others save meanwhile. Not with copy(): on
 * Linux, a process that closes a file loses its locks on it, those of SQLite too.
 */
function db_copy(PDO $db, string $file): void
{
    $from = (string) $db->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file'];
    if (file_exists($file)) throw new RuntimeException("$file exists");
    $new = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    try {
        $new->exec('PRAGMA busy_timeout = 5000');
        $new->exec('PRAGMA synchronous = OFF'); // a copy cut off by a power failure is no copy
        // The name inside the statement: with open_basedir set, PHP lets SQLite open only a file it can read there.
        $new->exec('ATTACH DATABASE ' . $new->quote($from) . ' AS source');
        $new->beginTransaction(); // from the first read on, the source stays as it is for this connection
        $parts = $new->query("SELECT type, name, sql FROM source.sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' ORDER BY type <> 'table', rowid")->fetchAll(PDO::FETCH_NUM);
        foreach ($parts as [$type, $name, $sql]) {
            $new->exec($sql);
            if ($type === 'table') $new->exec("INSERT INTO main.\"$name\" SELECT * FROM source.\"$name\"");
        }
        if ($new->query("SELECT 1 FROM source.sqlite_master WHERE name = 'sqlite_sequence'")->fetchColumn()) {
            $new->exec('DELETE FROM main.sqlite_sequence');
            $new->exec('INSERT INTO main.sqlite_sequence SELECT * FROM source.sqlite_sequence');
        }
        $new->exec('PRAGMA main.user_version = ' . (int) $new->query('PRAGMA source.user_version')->fetchColumn());
        $new->commit();
    } catch (Throwable $e) {
        $new = null; // Windows deletes no open file
        @unlink($file);
        throw $e;
    }
}

/**
 * Runs each migrations/NNN-name.sql numbered above PRAGMA user_version, each in its own transaction. A database that
 * is not new is copied to $backups first, named like the copies made before a build (see backup_db()).
 */
function db_migrate(PDO $db, string $backups): void
{
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    $todo = array_filter(glob(__DIR__ . '/migrations/*.sql'), fn ($file) => (int) basename($file) > $version);
    if ($todo && $version > 0) {
        copy_db($db, $backups);
    }
    foreach ($todo as $file) {
        $n = (int) basename($file);
        $db->beginTransaction();
        try {
            $db->exec(file_get_contents($file));
            $db->exec("PRAGMA user_version = $n");
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
