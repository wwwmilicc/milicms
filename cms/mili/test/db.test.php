<?php
// The database on the SQLite of old hosts (SQLITE_MIN, app/db.php). Whether an old SQLite runs all of the program, only a run of
// the whole suite with a PHP that uses one says; this looks for what it is known not to understand.

test('the SQL of the program is what the SQLite of old hosts runs', function () {
    $new = [
        'ON CONFLICT … DO' => '/\bON\s+CONFLICT\b(\s*\([^)]*\))?\s+DO\b/i', 'VACUUM INTO' => '/\bVACUUM\s+INTO\b/', 'WITHOUT ROWID' => '/\)\s*WITHOUT\s+ROWID\b/',
        'an index with WHERE' => '/\bCREATE\s+(UNIQUE\s+)?INDEX\b[^;]*?\)\s*WHERE\b/', 'WITH … AS' => '/\bWITH\s+(RECURSIVE\s+)?\w+\s*(\([^)]*\)\s*)?AS\s*\(/', 'VALUES as a table' => '/\(\s*VALUES\b/',
        'RETURNING' => '/\bRETURNING\b/', 'OVER' => '/\)\s*OVER\s*\(/', 'FILTER' => '/\)\s*FILTER\s*\(\s*WHERE/', 'a changed column' => '/\b(DROP|RENAME)\s+COLUMN\b/', 'NULLS' => '/\bNULLS\s+(FIRST|LAST)\b/',
        'a function of today' => '/\b(json_\w+|iif|string_agg|unixepoch|pragma_\w+|row_number|total_changes)\s*\(/',
    ];
    $found = [];
    foreach (['app', 'public', 'tools'] as $dir) foreach (list_files(ROOT . "/mili/$dir") as $f) {
        if (!preg_match('/\.(php|sql)$/', $f) || preg_match('#(^|/)(lang/|help\.php|changelog\.php)#', $f)) continue;
        $text = (string) file_get_contents(ROOT . "/mili/$dir/$f");
        // Without the comments, which name these.
        $text = str_ends_with($f, '.sql') ? preg_replace('/--.*/', '', $text) : implode('', array_map(fn ($t) => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, token_get_all($text)));
        foreach ($new as $what => $re) if ($what !== 'a function of today' || str_ends_with($f, '.sql')) if (preg_match($re, $text)) $found[] = "$dir/$f: $what";
    }
    same([], $found);
    // The page that says what a host lacks is read by old PHP, so it names the version itself.
    ok(substr_count((string) file_get_contents(ROOT . '/mili/compat.php'), SQLITE_MIN) === 2, 'mili/compat.php names another version than SQLITE_MIN');
    $db = db_open(scratch('new-db') . '/site.sqlite');
    same([], $db->query("SELECT name FROM sqlite_master WHERE (type = 'index' AND sql LIKE '%WHERE%') OR sql LIKE '%WITHOUT ROWID%'")->fetchAll(PDO::FETCH_COLUMN));
});

test('db_put adds a row or changes the one that is there; db_copy copies a database as it is, nothing half', function () {
    $d = scratch('db-copy');
    $db = new PDO("sqlite:$d/a.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM]);
    $db->exec("CREATE TABLE t (a TEXT NOT NULL, b INTEGER NOT NULL, c TEXT NOT NULL DEFAULT 'new', d TEXT, PRIMARY KEY (a, b));
        CREATE TABLE log (id INTEGER PRIMARY KEY AUTOINCREMENT, what TEXT UNIQUE); CREATE INDEX t_c ON t (c); PRAGMA user_version = 7;
        INSERT INTO log (what) VALUES ('one'), ('two''s'), ('three'); DELETE FROM log WHERE id = 3");
    db_put($db, 't', ['a' => 'x', 'b' => 1], ['d' => 'first']);
    same([['x', 1, 'new', 'first']], $db->query('SELECT * FROM t')->fetchAll());
    db_put($db, 't', ['a' => 'x', 'b' => 1], ['c' => 'changed', 'd' => null]);
    db_put($db, 't', ['a' => 'x', 'b' => 1], ['c' => 'changed']); // the same again: no second row, no error
    db_put($db, 't', ['a' => 'x', 'b' => 2], ['c' => '中文']);
    same([['x', 1, 'changed', null], ['x', 2, '中文', null]], $db->query('SELECT * FROM t ORDER BY b')->fetchAll());
    throws(fn () => db_put($db, 't', ['a' => 'x', 'b' => 3], ['c' => null]), '/NULL/');

    db_copy($db, "$d/b's.sqlite");
    $copy = new PDO("sqlite:$d/b's.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM]);
    foreach (['SELECT type, name, sql FROM sqlite_master ORDER BY name', 'SELECT * FROM t ORDER BY a, b', 'SELECT * FROM log', 'SELECT * FROM sqlite_sequence', 'PRAGMA user_version'] as $q) same($db->query($q)->fetchAll(), $copy->query($q)->fetchAll(), $q);
    same([['ok']], $copy->query('PRAGMA integrity_check')->fetchAll());
    throws(fn () => db_copy($db, "$d/b's.sqlite"), '/exists/');

    // While another request is saving, it copies what was there before; what it cannot finish, it does not leave.
    $other = new PDO("sqlite:$d/a.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $other->exec("BEGIN IMMEDIATE; DELETE FROM t");
    db_copy($db, "$d/c.sqlite");
    $other->exec('ROLLBACK');
    same(2, (int) (new PDO("sqlite:$d/c.sqlite"))->query('SELECT count(*) FROM t')->fetchColumn());
    same([], glob("$d/*-journal"));
    file_put_contents("$d/a.sqlite", str_repeat('x', 5000));
    $broken = new PDO("sqlite:$d/a.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    throws(fn () => db_copy($broken, "$d/d.sqlite"), '/not a database|malformed|encrypted/');
    ok(!is_file("$d/d.sqlite"), 'a copy that failed was left');
});

test('验证码: the table of used codes that 3.12 to 3.15 made is made anew, with what is in it, so the SQLite of old hosts can read the file', function () {
    $b = admin_browser('codes-table');
    $db = inbox($b->admin);
    if (version_compare($db->query('SELECT sqlite_version()')->fetchColumn(), '3.8.2', '<')) return; // it cannot make such a table
    $db->exec("DROP TABLE codes; CREATE TABLE codes (id TEXT PRIMARY KEY, ip TEXT NOT NULL, wrong INTEGER NOT NULL, used INTEGER NOT NULL) WITHOUT ROWID; INSERT INTO codes VALUES ('abc', '10.0.0.1', 1, 1700000000)");
    $db = $b->admin->inbox = null;
    $db = inbox($b->admin);
    same([['id' => 'abc', 'ip' => '10.0.0.1', 'wrong' => 1, 'used' => 1700000000]], $db->query('SELECT * FROM codes')->fetchAll());
    same([], $db->query("SELECT name FROM sqlite_master WHERE sql LIKE '%WITHOUT ROWID%' OR name = 'codes_new'")->fetchAll(PDO::FETCH_COLUMN));
    same('ok', $db->query('PRAGMA integrity_check')->fetchColumn());
});
