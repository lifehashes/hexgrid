<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$dbConfigPath = __DIR__ . '/../../../priv/db_conf_laniakea.php';
if (file_exists($dbConfigPath)) {
    require_once $dbConfigPath;
}

function getHexStateBuildPdo(): ?PDO
{
    $candidates = [
        $GLOBALS['pdo'] ?? null,
        $GLOBALS['db'] ?? null,
        $GLOBALS['conn'] ?? null,
        $GLOBALS['link'] ?? null,
    ];

    foreach ($candidates as $candidate) {
        if ($candidate instanceof PDO) {
            $candidate->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $candidate->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            return $candidate;
        }
    }

    foreach (['getPdo', 'getDbConnection', 'dbConnect', 'connectDb'] as $fn) {
        if (function_exists($fn)) {
            $res = $fn();
            if ($res instanceof PDO) {
                $res->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $res->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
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

    return new PDO($dsn, (string) $user, (string) $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

$seedDateUtc = isset($_GET['date']) ? trim((string) $_GET['date']) : gmdate('Y-m-d');
$dtCheck = DateTimeImmutable::createFromFormat('Y-m-d', $seedDateUtc, new DateTimeZone('UTC'));
if ($dtCheck === false || $dtCheck->format('Y-m-d') !== $seedDateUtc) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid date (expected YYYY-MM-DD).']);
    exit;
}

try {
    $pdo = getHexStateBuildPdo();
    if (!$pdo instanceof PDO) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database connection unavailable.']);
        exit;
    }

    $hexStmt = $pdo->prepare(
        'SELECT hex_index, owner_player_key, owner_faction, claim_type, source_minute, last_sgpi, updated_at_utc
         FROM hxgrd_hex_state
         WHERE seed_date_utc = :seed_date_utc
         ORDER BY hex_index ASC'
    );
    $hexStmt->execute([':seed_date_utc' => $seedDateUtc]);
    $hexes = $hexStmt->fetchAll();

    $playerStatsStmt = $pdo->prepare(
        "SELECT
            b.player_key,
            UPPER(b.faction_code) AS faction_code,
            COUNT(DISTINCT b.minute_of_day) AS bid_count,
            COALESCE(h.won_count, 0) AS won_count,
            COALESCE(h.soi_count, 0) AS soi_count
         FROM hxgrd_bids b
         LEFT JOIN (
             SELECT
                 owner_player_key,
                 UPPER(owner_faction) AS owner_faction,
                 COALESCE(SUM(CASE WHEN claim_type = 'DIRECT' THEN 1 ELSE 0 END), 0) AS won_count,
                 COALESCE(SUM(CASE WHEN claim_type = 'SOI' THEN 1 ELSE 0 END), 0) AS soi_count
             FROM hxgrd_hex_state
             WHERE seed_date_utc = :seed_date_utc_hex
               AND owner_player_key IS NOT NULL
               AND owner_player_key <> ''
             GROUP BY owner_player_key, UPPER(owner_faction)
         ) h
           ON h.owner_player_key = b.player_key
          AND h.owner_faction = UPPER(b.faction_code)
         WHERE b.seed_date_utc = :seed_date_utc_bids
           AND b.player_key IS NOT NULL
           AND b.player_key <> ''
         GROUP BY b.player_key, UPPER(b.faction_code), h.won_count, h.soi_count"
    );
    $playerStatsStmt->execute([
        ':seed_date_utc_bids' => $seedDateUtc,
        ':seed_date_utc_hex'  => $seedDateUtc,
    ]);
    $playerSummary = $playerStatsStmt->fetchAll();

    $latestStmt = $pdo->prepare(
        "SELECT minute_of_day, target_hex_index, winning_bid_id, winning_faction, winning_sgpi, resolved_at_utc
         FROM hxgrd_minute_contention
         WHERE seed_date_utc = :seed_date_utc AND status = 'RESOLVED'
         ORDER BY minute_of_day DESC
         LIMIT 1"
    );
    $latestStmt->execute([':seed_date_utc' => $seedDateUtc]);
    $latestResolved = $latestStmt->fetch() ?: null;

    echo json_encode([
        'ok' => true,
        'seed_date_utc' => $seedDateUtc,
        'hexes' => $hexes,
        'player_summary' => $playerSummary,
        'latest_resolved_minute' => $latestResolved,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Failed to load hex state snapshot.',
        'detail' => $e->getMessage(),
    ]);
}