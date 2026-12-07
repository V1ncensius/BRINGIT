<?php
// Bootstrap pengujian: memuat seluruh kelas dan mengarahkan Database ke basis data uji
// (TEST_DB, default bringit_test) agar data asli tidak tersentuh.
date_default_timezone_set('Asia/Jakarta');
foreach (glob(__DIR__ . '/../src/Core/*.php') as $f) require_once $f;
foreach (glob(__DIR__ . '/../src/Support/*.php') as $f) require_once $f;
foreach (glob(__DIR__ . '/../src/Controllers/*.php') as $f) require_once $f;

function test_pdo()
{
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST') ?: '127.0.0.1', getenv('TEST_DB_PORT') ?: '3306', getenv('TEST_DB') ?: 'bringit_test');
    $pdo = new PDO($dsn, getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    $prop = new ReflectionProperty('Database', 'pdo');
    $prop->setAccessible(true);
    $prop->setValue(null, $pdo);
    return $pdo;
}

/** Pemanggil method private/protected untuk pengujian white box. */
function call_private($class, $method, ...$args)
{
    $m = new ReflectionMethod($class, $method);
    $m->setAccessible(true);
    return $m->invoke(null, ...$args);
}

function set_static($class, $prop, $value)
{
    $p = new ReflectionProperty($class, $prop);
    $p->setAccessible(true);
    $p->setValue(null, $value);
}
