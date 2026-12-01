<?php
declare(strict_types=1);

require_once __DIR__ . '/AeonResolver.php';

$dbConfigPath = __DIR__ . '/../../../priv/db_conf_laniakea.php';
if (file_exists($dbConfigPath)) {
    require_once $dbConfigPath;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$requestedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['date'])
    ? (string) $_GET['date']
    : $nowUtc->format('Y-m-d');

$currentSecondOfDay = ((int) $nowUtc->format('H')) * 3600
    + ((int) $nowUtc->format('i')) * 60
    + ((int) $nowUtc->format('s'));

// Optional query overrides for testing specific times/seconds of the UTC day:
// - ?minute=0..1439 (sets exact minute of day, 0s)
// - ?second=0..86399 (sets exact second of day)
if (isset($_GET['second']) && is_numeric($_GET['second'])) {
    $currentSecondOfDay = max(0, min(86399, (int) $_GET['second']));
} elseif (isset($_GET['minute']) && is_numeric($_GET['minute'])) {
    $overrideMin = max(0, min(1439, (int) $_GET['minute']));
    $currentSecondOfDay = $overrideMin * 60;
}

function buildLaniakeaPdo(): ?PDO
{
    $candidates = [
        $GLOBALS['pdo'] ?? null,
        $GLOBALS['db'] ?? null,
        $GLOBALS['conn'] ?? null,
        $GLOBALS['link'] ?? null,
    ];

    foreach ($candidates as $candidate) {
        if ($candidate instanceof PDO) {
            return $candidate;
        }
    }

    foreach (['getPdo', 'getDbConnection', 'dbConnect', 'connectDb'] as $fn) {
        if (function_exists($fn)) {
            $res = $fn();
            if ($res instanceof PDO) {
                return $res;
            }
        }
    }

    $dsn  = $_ENV['HXGRD_DB_DSN']  ?? getenv('HXGRD_DB_DSN')  ?: ($GLOBALS['db_dsn']  ?? $GLOBALS['dsn']  ?? null);
    $user = $_ENV['HXGRD_DB_USER'] ?? getenv('HXGRD_DB_USER') ?: ($GLOBALS['db_user'] ?? $GLOBALS['user'] ?? '');
    $pass = $_ENV['HXGRD_DB_PASS'] ?? getenv('HXGRD_DB_PASS') ?: ($GLOBALS['db_pass'] ?? $GLOBALS['pass'] ?? '');

    if (!is_string($dsn) || $dsn === '') {
        $host    = $GLOBALS['db_host'] ?? $GLOBALS['host'] ?? getenv('DB_HOST') ?: '127.0.0.1';
        $dbname  = $GLOBALS['db_name'] ?? $GLOBALS['dbname'] ?? $GLOBALS['db'] ?? getenv('DB_NAME') ?: '';
        $charset = $GLOBALS['db_charset'] ?? 'utf8mb4';
        if ($dbname !== '') {
            $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
        }
    }

    if (!is_string($dsn) || $dsn === '') {
        return null;
    }

    try {
        return new PDO($dsn, (string) $user, (string) $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Throwable $e) {
        return null;
    }
}

$pdo = buildLaniakeaPdo();
$scheduleResult = AeonResolver::loadSchedule($pdo);
$activeAeon = AeonResolver::resolveActiveForSecondOfDay($scheduleResult['schedule'], $currentSecondOfDay);

echo json_encode([
    'ok'            => true,
    'utc_now'       => $nowUtc->format(DateTimeInterface::ATOM),
    'seed_date_utc' => $requestedDate,
    'aeon'          => $activeAeon,
    'aeons'         => $scheduleResult['schedule'],
    'aeon_source'   => $scheduleResult['source'],
], JSON_UNESCAPED_SLASHES);