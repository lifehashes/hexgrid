<?php
declare(strict_types=1);

$dailySeedSolverPath = __DIR__ . '/DailySeedSolver.php';
if (file_exists($dailySeedSolverPath)) {
    try {
        require_once $dailySeedSolverPath;
    } catch (Throwable $e) {
        // Ignore external solver load issues; ResolveMinute has deterministic fallbacks
    }
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

const HXGRD_GRID_COLS = 48;
const HXGRD_GRID_ROWS = 30;
const HXGRD_GRID_HEXES = 1440;
const HXGRD_TORUS_SIZE = 16;
const HXGRD_TORUS_CELLS = 256;
const HXGRD_MAX_GENS = 10000;

const HXGRD_AEON_ROMAN_RANK = [
    'I'   => 1,
    'II'  => 2,
    'III' => 3,
    'IV'  => 4,
    'V'   => 5,
    'VI'  => 6,
];

const HXGRD_TERRAIN_ID_TO_NAME = [
    0 => 'OPEN',
    1 => 'ROUGH',
    2 => 'DENSE',
    3 => 'INACCESSIBLE',
];

/**
 * Minimum (aeon, age) required for each terrain type to become available.
 */
const HXGRD_LOOKUP_TERRAIN_UNLOCK = [
    'OPEN'         => ['aeon' => 'I',   'age' => 1],
    'ROUGH'        => ['aeon' => 'III', 'age' => 1],
    'DENSE'        => ['aeon' => 'IV',  'age' => 1],
    'INACCESSIBLE' => ['aeon' => 'V',   'age' => 2],
];

$dbConfigPath = __DIR__ . '/../../../priv/db_conf_laniakea.php';
if (file_exists($dbConfigPath)) {
    require_once $dbConfigPath;
}

function resolveMinuteBuildPdo(): ?PDO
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

function resolveMinuteFnv1a32(string $input): int
{
    $hash = 0x811c9dc5;
    $len = strlen($input);
    for ($i = 0; $i < $len; $i++) {
        $hash ^= ord($input[$i]);
        $hash = ($hash * 0x01000193) & 0xffffffff;
    }
    return $hash;
}

/**
 * Mirrors createMulberry32(seed32) in seeds.js.
 */
function resolveMinuteImul32(int $a, int $b): int
{
    $a &= 0xffffffff;
    $b &= 0xffffffff;
    if ($a >= 0x80000000) {
        $a -= 0x100000000;
    }
    if ($b >= 0x80000000) {
        $b -= 0x100000000;
    }
    return ($a * $b) & 0xffffffff;
}

/**
 * Mirrors createMulberry32(seed32) in seeds.js.
 */
function resolveMinuteMulberry32(int $seed32): callable
{
    $s = $seed32 & 0xffffffff;
    return static function () use (&$s): float {
        $s = ($s + 0x6D2B79F5) & 0xffffffff;
        $t = resolveMinuteImul32($s ^ (($s >> 15) & 0x7fffffff), 1 | $s);
        $t = (($t + resolveMinuteImul32($t ^ (($t >> 7) & 0x7fffffff), 61 | $t)) ^ $t) & 0xffffffff;
        $out = ($t ^ (($t >> 14) & 0x7fffffff)) & 0xffffffff;
        return $out / 4294967296.0;
    };
}

/**
 * Mirrors getUtcDatePatterns(utcDateStr) in seeds.js.
 *
 * @return array<int, array{suite: int, token: string}>
 */
function resolveMinuteUtcDatePatterns(string $utcDate): array
{
    [$yyyy, $mm, $dd] = explode('-', $utcDate);
    $yy = substr($yyyy, -2);

    return [
        ['suite' => 8, 'token' => "{$mm}{$dd}{$yyyy}"],
        ['suite' => 6, 'token' => "{$mm}{$dd}{$yy}"],
        ['suite' => 4, 'token' => "{$mm}{$dd}"],
    ];
}

/**
 * Mirrors matchDateSuites(hashHex, utcDateStr) in hashminer.js.
 *
 * @return array{suite: int, token: string, index: int}|null
 */
function resolveMinuteMatchDateSuites(string $hashHex, string $utcDate): ?array
{
    $best = null;
    foreach (resolveMinuteUtcDatePatterns($utcDate) as $item) {
        $idx = strpos($hashHex, $item['token']);
        if ($idx !== false) {
            $pos = (int) $idx;
            if (
                $best === null ||
                $item['suite'] > $best['suite'] ||
                ($item['suite'] === $best['suite'] && $pos > $best['index'])
            ) {
                $best = [
                    'suite' => $item['suite'],
                    'token' => $item['token'],
                    'index' => $pos,
                ];
            }
        }
    }
    return $best;
}

function resolveMinuteLookupSalt(PDO $pdo, string $utcDate): string
{
    $stmt = $pdo->prepare(
        'SELECT salt_value FROM hxgrd_seeds WHERE seed_date_utc = :seed_date_utc LIMIT 1'
    );
    $stmt->execute([':seed_date_utc' => $utcDate]);
    $row = $stmt->fetch();

    if (is_array($row) && isset($row['salt_value']) && (string) $row['salt_value'] !== '') {
        return (string) $row['salt_value'];
    }

    if (class_exists('DailySeedSolver')) {
        try {
            $solver = new DailySeedSolver($pdo);
            $seed = $solver->getOrCreateDailySeed($utcDate);
            if (!empty($seed['salt_value'])) {
                return (string) $seed['salt_value'];
            }
        } catch (Throwable $e) {
            // Fall through to deterministic fallback salt
        }
    }

    return "local-fallback:{$utcDate}";
}

function hxgrdIsTerrainUnlockedForAeonAge(string $terrainName, string $aeonRoman, int $age): bool
{
    $key = strtoupper(trim($terrainName));
    $req = HXGRD_LOOKUP_TERRAIN_UNLOCK[$key] ?? null;
    if ($req === null) {
        return false;
    }

    $reqAeon = HXGRD_AEON_ROMAN_RANK[$req['aeon']] ?? PHP_INT_MAX;
    $curAeon = HXGRD_AEON_ROMAN_RANK[strtoupper(trim($aeonRoman))] ?? 0;

    if ($curAeon !== $reqAeon) {
        return $curAeon > $reqAeon;
    }

    return $age >= (int) $req['age'];
}

/**
 * @return array{aeon_roman: string, age: int, code: string}
 */
function hxgrdResolveAeonAgeForMinute(PDO $pdo, int $minuteOfDay): array
{
    $m = max(0, min(1439, $minuteOfDay));
    $secOfDay = $m * 60;

    $aeonResolverPath = __DIR__ . '/AeonResolver.php';
    if (!class_exists('AeonResolver') && file_exists($aeonResolverPath)) {
        require_once $aeonResolverPath;
    }

    if (class_exists('AeonResolver')) {
        $loaded = AeonResolver::loadSchedule($pdo);
        $active = AeonResolver::resolveActiveForSecondOfDay($loaded['schedule'] ?? [], $secOfDay);
        if (is_array($active)) {
            return [
                'aeon_roman' => (string) ($active['aeon_roman'] ?? 'I'),
                'age'        => (int) ($active['age'] ?? 1),
                'code'       => (string) ($active['code'] ?? 'I.1'),
            ];
        }
    }

    // Fallback aligned with DEFAULT_AEON_SCHEDULE in eon.js
    $fallback = [
        ['I',   1,    0,  119], ['I',   2,  120,  239], ['I',   3,  240,  359],
        ['II',  1,  360,  479], ['II',  2,  480,  599], ['II',  3,  600,  719],
        ['III', 1,  720,  839], ['III', 2,  840,  959],
        ['IV',  1,  960, 1019], ['IV',  2, 1020, 1079], ['IV',  3, 1080, 1139], ['IV',  4, 1140, 1199],
        ['V',   1, 1200, 1259], ['V',   2, 1260, 1319],
        ['VI',  1, 1320, 1349], ['VI',  2, 1350, 1379], ['VI',  3, 1380, 1409], ['VI',  4, 1410, 1439],
    ];
    foreach ($fallback as [$roman, $age, $startMin, $endMin]) {
        if ($m >= $startMin && $m <= $endMin) {
            return ['aeon_roman' => $roman, 'age' => $age, 'code' => "{$roman}.{$age}"];
        }
    }

    return ['aeon_roman' => 'I', 'age' => 1, 'code' => 'I.1'];
}

/**
 * Mirrors terrainMap generation in populateWorldFromSeeds() (world.js).
 */
function hxgrdResolveHexTerrainName(PDO $pdo, string $utcDate, int $hexIndex): string
{
    $stmt = $pdo->prepare('SELECT terrain_seed, salt_value FROM hxgrd_seeds WHERE seed_date_utc = :d LIMIT 1');
    $stmt->execute([':d' => $utcDate]);
    $seedRow = $stmt->fetch();

    $salt = is_array($seedRow) && !empty($seedRow['salt_value'])
        ? (string) $seedRow['salt_value']
        : "local-fallback:{$utcDate}";
    $terrainSeed = is_array($seedRow) && isset($seedRow['terrain_seed'])
        ? (int) $seedRow['terrain_seed']
        : resolveMinuteFnv1a32("hxgrd:v1:terrain:{$salt}");

    $terrainRand = resolveMinuteMulberry32($terrainSeed);
    $phase1 = $terrainRand() * M_PI * 2.0;
    $phase2 = $terrainRand() * M_PI * 2.0;
    $jitter1 = ($terrainRand() - 0.5) * 0.08;
    $jitter2 = ($terrainRand() - 0.5) * 0.08;

    $cols = HXGRD_GRID_COLS;
    $r = intdiv($hexIndex, $cols);
    $c = $hexIndex % $cols;

    $n1 = sin($c * (0.23 + $jitter1) + cos($r * 0.19 + $phase1) * 1.7);
    $n2 = cos($r * (0.29 + $jitter2) - sin($c * 0.17 + $phase2) * 1.4);
    $field = ($n1 + $n2) * 0.5;

    $tType = 0;
    if ($field > 0.62) {
        $tType = 3;
    } elseif ($field > 0.34) {
        $tType = 2;
    } elseif ($field > 0.08) {
        $tType = 1;
    }

    return HXGRD_TERRAIN_ID_TO_NAME[$tType] ?? 'OPEN';
}

/**
 * Maps winning bid suite to Sphere of Influence radius:
 * Suite 4 -> radius 1, Suite 6 -> radius 2, Suite 8 -> radius 3.
 */
function resolveSoiRadiusForSuite(int $suite): int
{
    return match ($suite) {
        4 => 1,
        6 => 2,
        8 => 3,
        default => 0,
    };
}

/**
 * Odd-r row-major index -> axial {q, r}, matching world.js.
 *
 * @return array{q: int, r: int}
 */
function resolveIndexToAxial(int $index, int $cols = HXGRD_GRID_COLS): array
{
    $row = intdiv($index, $cols);
    $col = $index % $cols;
    $q = $col - (($row - ($row & 1)) >> 1);
    return ['q' => $q, 'r' => $row];
}

/**
 * Axial {q, r} -> odd-r row-major index (or -1 if out of bounds), matching world.js.
 */
function resolveAxialToIndex(int $q, int $row, int $cols = HXGRD_GRID_COLS, int $rows = HXGRD_GRID_ROWS): int
{
    $col = $q + (($row - ($row & 1)) >> 1);
    if ($col < 0 || $col >= $cols || $row < 0 || $row >= $rows) {
        return -1;
    }
    return $row * $cols + $col;
}

/**
 * Direct hex neighbors on the 48x30 odd-r grid, matching world.js.
 *
 * @return int[]
 */
function resolveHexNeighbors(int $index, int $cols = HXGRD_GRID_COLS, int $rows = HXGRD_GRID_ROWS): array
{
    $ax = resolveIndexToAxial($index, $cols);
    $q = $ax['q'];
    $row = $ax['r'];

    $directionsEven = [
        ['dq' => 1, 'dr' => 0], ['dq' => 0, 'dr' => 1], ['dq' => -1, 'dr' => 1],
        ['dq' => -1, 'dr' => 0], ['dq' => -1, 'dr' => -1], ['dq' => 0, 'dr' => -1],
    ];
    $directionsOdd = [
        ['dq' => 1, 'dr' => 0], ['dq' => 1, 'dr' => 1], ['dq' => 0, 'dr' => 1],
        ['dq' => -1, 'dr' => 0], ['dq' => 0, 'dr' => -1], ['dq' => 1, 'dr' => -1],
    ];

    $dirs = ($row & 1) ? $directionsOdd : $directionsEven;
    $neighbors = [];
    foreach ($dirs as $d) {
        $nIdx = resolveAxialToIndex($q + $d['dq'], $row + $d['dr'], $cols, $rows);
        if ($nIdx !== -1) {
            $neighbors[] = $nIdx;
        }
    }
    return $neighbors;
}

/**
 * Collects [affected_hex_index => soi_distance] for target hex (dist 0)
 * and all reachable hexes within $radius steps (dist 1..$radius).
 *
 * @return array<int, int>
 */
function resolveSoiHexDistances(int $targetHexIndex, int $radius): array
{
    $distances = [$targetHexIndex => 0];
    if ($radius <= 0) {
        return $distances;
    }

    $queue = [['idx' => $targetHexIndex, 'dist' => 0]];
    $head = 0;

    while ($head < count($queue)) {
        $curr = $queue[$head++];
        $idx = $curr['idx'];
        $dist = $curr['dist'];

        if ($dist >= $radius) {
            continue;
        }

        foreach (resolveHexNeighbors($idx) as $nIdx) {
            if (!isset($distances[$nIdx])) {
                $nextDist = $dist + 1;
                $distances[$nIdx] = $nextDist;
                $queue[] = ['idx' => $nIdx, 'dist' => $nextDist];
            }
        }
    }

    return $distances;
}

/**
 * Deterministic mapping from (seed_date_utc, terrain_seed, minute_of_day) -> 0..1439,
 * matching inverseRandomMapping[minuteOfDay] in world.js and main.js.
 */
function resolveMinuteDeterministicHex(PDO $pdo, string $utcDate, int $minuteOfDay): int
{
    $stmt = $pdo->prepare('SELECT terrain_seed, salt_value FROM hxgrd_seeds WHERE seed_date_utc = :d LIMIT 1');
    $stmt->execute([':d' => $utcDate]);
    $seedRow = $stmt->fetch();

    $salt = is_array($seedRow) && !empty($seedRow['salt_value'])
        ? (string) $seedRow['salt_value']
        : "local-fallback:{$utcDate}";
    $terrainSeed = is_array($seedRow) && isset($seedRow['terrain_seed'])
        ? (int) $seedRow['terrain_seed']
        : resolveMinuteFnv1a32("hxgrd:v1:terrain:{$salt}");

    $nextRand = resolveMinuteMulberry32($terrainSeed);
    $randMapping = range(0, HXGRD_GRID_HEXES - 1);
    for ($i = HXGRD_GRID_HEXES - 1; $i > 0; $i--) {
        $j = (int) floor($nextRand() * ($i + 1));
        if ($j > $i) {
            $j = $i;
        }
        $tmp = $randMapping[$i];
        $randMapping[$i] = $randMapping[$j];
        $randMapping[$j] = $tmp;
    }

    $invMapping = array_fill(0, HXGRD_GRID_HEXES, 0);
    for ($gridIdx = 0; $gridIdx < HXGRD_GRID_HEXES; $gridIdx++) {
        $invMapping[$randMapping[$gridIdx]] = $gridIdx;
    }

    return (int) $invMapping[$minuteOfDay];
}

function resolveMinuteEnsureContentionRow(PDO $pdo, string $utcDate, int $minuteOfDay): array
{
    $selectSql = <<<'SQL'
        SELECT *
        FROM hxgrd_minute_contention
        WHERE seed_date_utc = :seed_date_utc AND minute_of_day = :minute_of_day
        FOR UPDATE
    SQL;

    $stmt = $pdo->prepare($selectSql);
    $stmt->execute([
        ':seed_date_utc' => $utcDate,
        ':minute_of_day' => $minuteOfDay,
    ]);
    $row = $stmt->fetch();

    if (is_array($row)) {
        return $row;
    }

    $targetHex = resolveMinuteDeterministicHex($pdo, $utcDate, $minuteOfDay);

    $insertSql = <<<'SQL'
        INSERT IGNORE INTO hxgrd_minute_contention (
            seed_date_utc,
            minute_of_day,
            target_hex_index,
            status
        ) VALUES (
            :seed_date_utc,
            :minute_of_day,
            :target_hex_index,
            'OPEN'
        )
    SQL;
    $ins = $pdo->prepare($insertSql);
    $ins->execute([
        ':seed_date_utc' => $utcDate,
        ':minute_of_day' => $minuteOfDay,
        ':target_hex_index' => $targetHex,
    ]);

    $stmt->execute([
        ':seed_date_utc' => $utcDate,
        ':minute_of_day' => $minuteOfDay,
    ]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        throw new RuntimeException('Unable to lock or create hxgrd_minute_contention row.');
    }
    return $row;
}

$rawBody = file_get_contents('php://input');
$input = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($input)) {
    $input = $_POST ?: $_GET;
}

$seedDateUtc = isset($input['seed_date_utc']) ? trim((string) $input['seed_date_utc']) : gmdate('Y-m-d');
$dtCheck = DateTimeImmutable::createFromFormat('Y-m-d', $seedDateUtc, new DateTimeZone('UTC'));
if ($dtCheck === false || $dtCheck->format('Y-m-d') !== $seedDateUtc) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid seed_date_utc (expected YYYY-MM-DD).']);
    exit;
}

if (!isset($input['minute_of_day']) || !is_numeric($input['minute_of_day'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing or invalid minute_of_day (expected 0..1439).']);
    exit;
}
$minuteOfDay = (int) $input['minute_of_day'];
if ($minuteOfDay < 0 || $minuteOfDay > 1439) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'minute_of_day out of range (expected 0..1439).']);
    exit;
}

$bonusUnlock = !empty($input['bonus_unlock']);

try {
    $pdo = resolveMinuteBuildPdo();
    if (!$pdo instanceof PDO) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database connection unavailable.']);
        exit;
    }

    $pdo->beginTransaction();

    $contention = resolveMinuteEnsureContentionRow($pdo, $seedDateUtc, $minuteOfDay);
    $targetHexIndex = (int) $contention['target_hex_index'];
    $currentStatus = strtoupper((string) $contention['status']);

    if ($currentStatus === 'RESOLVED') {
        $winStmt = $pdo->prepare('SELECT * FROM hxgrd_bids WHERE id = :id LIMIT 1');
        $winStmt->execute([':id' => $contention['winning_bid_id']]);
        $winnerRow = $winStmt->fetch() ?: null;

        $soiStmt = $pdo->prepare(
            'SELECT affected_hex_index, soi_distance, previous_owner_faction, new_owner_faction, new_owner_player_key
             FROM hxgrd_soi_assignments
             WHERE seed_date_utc = :seed_date_utc AND minute_of_day = :minute_of_day
             ORDER BY soi_distance ASC, affected_hex_index ASC'
        );
        $soiStmt->execute([
            ':seed_date_utc' => $seedDateUtc,
            ':minute_of_day' => $minuteOfDay,
        ]);
        $soiRows = $soiStmt->fetchAll();

        $pdo->commit();
        echo json_encode([
            'ok' => true,
            'already_resolved' => true,
            'seed_date_utc' => $seedDateUtc,
            'minute_of_day' => $minuteOfDay,
            'target_hex_index' => $targetHexIndex,
            'status' => 'RESOLVED',
            'winner' => $winnerRow ? [
                'bid_id' => (int) $winnerRow['id'],
                'player_key' => $winnerRow['player_key'],
                'faction_code' => $winnerRow['faction_code'],
                'submission_mode' => $winnerRow['submission_mode'],
                'derived_hash' => $winnerRow['derived_hash'],
                'sgpi_score' => $winnerRow['sgpi_score'],
            ] : null,
            'claimed_hexes' => $soiRows,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Lock minute as RESOLVING so incoming bids for this minute are rejected
    $lockStmt = $pdo->prepare(
        "UPDATE hxgrd_minute_contention
         SET status = 'RESOLVING'
         WHERE id = :id"
    );
    $lockStmt->execute([':id' => $contention['id']]);

    $resolvedAtUtc = gmdate('Y-m-d H:i:s.v');
    $aeonAge = hxgrdResolveAeonAgeForMinute($pdo, $minuteOfDay);
    $targetTerrain = hxgrdResolveHexTerrainName($pdo, $seedDateUtc, $targetHexIndex);
    $terrainUnlocked = hxgrdIsTerrainUnlockedForAeonAge(
        $targetTerrain,
        $aeonAge['aeon_roman'],
        $aeonAge['age']
    );

    if (!$terrainUnlocked && !$bonusUnlock) {
        $markLockedLost = $pdo->prepare(
            "UPDATE hxgrd_bids
             SET status = 'LOST',
                 reject_reason = :reason
             WHERE seed_date_utc = :seed_date_utc
               AND minute_of_day = :minute_of_day
               AND status = 'QUEUED'"
        );
        $markLockedLost->execute([
            ':reason'        => "TERRAIN_LOCKED:{$targetTerrain}@{$aeonAge['code']}",
            ':seed_date_utc' => $seedDateUtc,
            ':minute_of_day' => $minuteOfDay,
        ]);

        $updLockedContention = $pdo->prepare(
            "UPDATE hxgrd_minute_contention
             SET status = 'RESOLVED',
                 winning_bid_id = NULL,
                 winning_faction = NULL,
                 winning_sgpi = NULL,
                 resolved_at_utc = :resolved_at_utc
             WHERE id = :id"
        );
        $updLockedContention->execute([
            ':resolved_at_utc' => $resolvedAtUtc,
            ':id'              => $contention['id'],
        ]);

        $pdo->commit();

        echo json_encode([
            'ok'               => true,
            'already_resolved' => false,
            'seed_date_utc'    => $seedDateUtc,
            'minute_of_day'    => $minuteOfDay,
            'target_hex_index' => $targetHexIndex,
            'terrain'          => $targetTerrain,
            'aeon'             => $aeonAge,
            'terrain_unlocked' => false,
            'status'           => 'RESOLVED',
            'resolved_at_utc'  => $resolvedAtUtc,
            'winner'           => null,
            'claimed_hexes'    => [],
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $bidsStmt = $pdo->prepare(
        "SELECT *
         FROM hxgrd_bids
         WHERE seed_date_utc = :seed_date_utc
           AND minute_of_day = :minute_of_day
           AND status = 'QUEUED'
         ORDER BY sgpi_score DESC, submitted_at_utc ASC, id ASC"
    );
    $bidsStmt->execute([
        ':seed_date_utc' => $seedDateUtc,
        ':minute_of_day' => $minuteOfDay,
    ]);
    $queuedBids = $bidsStmt->fetchAll();

    $winner = null;
    $claimedHexes = [];

    if (count($queuedBids) > 0) {
        $winningBid = $queuedBids[0];
        $winningBidId = (int) $winningBid['id'];
        $winningFaction = strtoupper((string) $winningBid['faction_code']);
        $winningPlayerKey = (string) $winningBid['player_key'];
        $winningSgpi = (string) $winningBid['sgpi_score'];

        $saltValue = resolveMinuteLookupSalt($pdo, $seedDateUtc);
        $originBinary = (string) $winningBid['origin_binary'];
        $recomputedHash = hash('sha256', $originBinary . $saltValue);
        $suiteMatch = resolveMinuteMatchDateSuites($recomputedHash, $seedDateUtc);
        $winningSuite = (int) ($suiteMatch['suite'] ?? 0);
        $soiRadius = resolveSoiRadiusForSuite($winningSuite);

        $markWon = $pdo->prepare("UPDATE hxgrd_bids SET status = 'WON' WHERE id = :id");
        $markWon->execute([':id' => $winningBidId]);

        $markLost = $pdo->prepare(
            "UPDATE hxgrd_bids
             SET status = 'LOST'
             WHERE seed_date_utc = :seed_date_utc
               AND minute_of_day = :minute_of_day
               AND status = 'QUEUED'
               AND id <> :win_id"
        );
        $markLost->execute([
            ':seed_date_utc' => $seedDateUtc,
            ':minute_of_day' => $minuteOfDay,
            ':win_id' => $winningBidId,
        ]);

        $hexDistances = resolveSoiHexDistances($targetHexIndex, $soiRadius);

        $prevOwnerStmt = $pdo->prepare(
            'SELECT owner_faction FROM hxgrd_hex_state WHERE seed_date_utc = :seed_date_utc AND hex_index = :hex_index LIMIT 1'
        );

        $hexUpsertSql = <<<'SQL'
            INSERT INTO hxgrd_hex_state (
                seed_date_utc,
                hex_index,
                owner_player_key,
                owner_faction,
                claim_type,
                source_minute,
                last_sgpi,
                updated_at_utc
            ) VALUES (
                :seed_date_utc,
                :hex_index,
                :owner_player_key,
                :owner_faction,
                :claim_type,
                :source_minute,
                :last_sgpi,
                :updated_at_utc
            )
            ON DUPLICATE KEY UPDATE
                owner_player_key = VALUES(owner_player_key),
                owner_faction = VALUES(owner_faction),
                claim_type = VALUES(claim_type),
                source_minute = VALUES(source_minute),
                last_sgpi = VALUES(last_sgpi),
                updated_at_utc = VALUES(updated_at_utc)
        SQL;
        $hexUpsertStmt = $pdo->prepare($hexUpsertSql);

        $soiInsertSql = <<<'SQL'
            INSERT INTO hxgrd_soi_assignments (
                seed_date_utc,
                minute_of_day,
                winning_bid_id,
                target_hex_index,
                affected_hex_index,
                soi_distance,
                previous_owner_faction,
                new_owner_faction,
                new_owner_player_key,
                created_at_utc
            ) VALUES (
                :seed_date_utc,
                :minute_of_day,
                :winning_bid_id,
                :target_hex_index,
                :affected_hex_index,
                :soi_distance,
                :previous_owner_faction,
                :new_owner_faction,
                :new_owner_player_key,
                :created_at_utc
            )
        SQL;
        $soiInsertStmt = $pdo->prepare($soiInsertSql);

        foreach ($hexDistances as $hexIdx => $dist) {
            $prevOwnerStmt->execute([
                ':seed_date_utc' => $seedDateUtc,
                ':hex_index' => $hexIdx,
            ]);
            $prevRow = $prevOwnerStmt->fetch();
            $prevFaction = is_array($prevRow) && !empty($prevRow['owner_faction'])
                ? strtoupper((string) $prevRow['owner_faction'])
                : null;

            $claimType = ($dist === 0) ? 'DIRECT' : 'SOI';

            $hexUpsertStmt->execute([
                ':seed_date_utc' => $seedDateUtc,
                ':hex_index' => $hexIdx,
                ':owner_player_key' => $winningPlayerKey,
                ':owner_faction' => $winningFaction,
                ':claim_type' => $claimType,
                ':source_minute' => $minuteOfDay,
                ':last_sgpi' => $winningSgpi,
                ':updated_at_utc' => $resolvedAtUtc,
            ]);

            $soiInsertStmt->execute([
                ':seed_date_utc' => $seedDateUtc,
                ':minute_of_day' => $minuteOfDay,
                ':winning_bid_id' => $winningBidId,
                ':target_hex_index' => $targetHexIndex,
                ':affected_hex_index' => $hexIdx,
                ':soi_distance' => $dist,
                ':previous_owner_faction' => $prevFaction,
                ':new_owner_faction' => $winningFaction,
                ':new_owner_player_key' => $winningPlayerKey,
                ':created_at_utc' => $resolvedAtUtc,
            ]);

            $claimedHexes[] = [
                'affected_hex_index' => $hexIdx,
                'soi_distance' => $dist,
                'claim_type' => $claimType,
                'previous_owner_faction' => $prevFaction,
                'new_owner_faction' => $winningFaction,
                'new_owner_player_key' => $winningPlayerKey,
            ];
        }

        $updContention = $pdo->prepare(
            "UPDATE hxgrd_minute_contention
             SET status = 'RESOLVED',
                 winning_bid_id = :winning_bid_id,
                 winning_faction = :winning_faction,
                 winning_sgpi = :winning_sgpi,
                 resolved_at_utc = :resolved_at_utc
             WHERE id = :id"
        );
        $updContention->execute([
            ':winning_bid_id' => $winningBidId,
            ':winning_faction' => $winningFaction,
            ':winning_sgpi' => $winningSgpi,
            ':resolved_at_utc' => $resolvedAtUtc,
            ':id' => $contention['id'],
        ]);

        $winner = [
            'bid_id' => $winningBidId,
            'player_key' => $winningPlayerKey,
            'faction_code' => $winningFaction,
            'submission_mode' => $winningBid['submission_mode'],
            'derived_hash' => $winningBid['derived_hash'],
            'sgpi_score' => $winningSgpi,
            'suite' => $winningSuite,
            'soi_radius' => $soiRadius,
            'bid_count' => count($queuedBids),
        ];
    } else {
        $updNoBids = $pdo->prepare(
            "UPDATE hxgrd_minute_contention
             SET status = 'RESOLVED',
                 winning_bid_id = NULL,
                 winning_faction = NULL,
                 winning_sgpi = NULL,
                 resolved_at_utc = :resolved_at_utc
             WHERE id = :id"
        );
        $updNoBids->execute([
            ':resolved_at_utc' => $resolvedAtUtc,
            ':id' => $contention['id'],
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'already_resolved' => false,
        'seed_date_utc' => $seedDateUtc,
        'minute_of_day' => $minuteOfDay,
        'target_hex_index' => $targetHexIndex,
        'terrain' => $targetTerrain,
        'aeon' => $aeonAge,
        'terrain_unlocked' => true,
        'status' => 'RESOLVED',
        'resolved_at_utc' => $resolvedAtUtc,
        'winner' => $winner,
        'claimed_hexes' => $claimedHexes,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Failed to resolve minute contention.',
        'detail' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine(),
    ]);
}