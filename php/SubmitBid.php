<?php
declare(strict_types=1);

require_once __DIR__ . '/DailySeedSolver.php';
require_once __DIR__ . '/hxgrd_auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

const HXGRD_TORUS_SIZE = 16;
const HXGRD_TORUS_CELLS = 256;
const HXGRD_MAX_GENS = 10000;

$operator = hxgrd_require_session_json();
$playerKey = $operator['username'];

$dbConfigPath = __DIR__ . '/../../../priv/db_conf_laniakea.php';
if (file_exists($dbConfigPath)) {
    require_once $dbConfigPath;
}

function submitBidBuildPdo(): ?PDO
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

/**
 * Mirrors getUtcDatePatterns(utcDateStr) in seeds.js.
 *
 * @return array<int, array{suite: int, token: string}>
 */
function hxgrdUtcDatePatterns(string $utcDate): array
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
function hxgrdMatchDateSuites(string $hashHex, string $utcDate): ?array
{
    $best = null;
    foreach (hxgrdUtcDatePatterns($utcDate) as $item) {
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

/**
 * Mirrors stepConwayTorus() on a 16x16 torus (B3/S23).
 *
 * @param int[] $currCells
 * @param int[] $nextCells
 * @param int[] $aliveSteps
 */
function hxgrdStepTorus(array $currCells, array &$nextCells, array &$aliveSteps): void
{
    $n = HXGRD_TORUS_SIZE;
    for ($r = 0; $r < $n; $r++) {
        $rPrev = ($r + $n - 1) & 15;
        $rNext = ($r + 1) & 15;
        $rowBase = $r << 4;
        $prevBase = $rPrev << 4;
        $nextBase = $rNext << 4;

        for ($c = 0; $c < $n; $c++) {
            $cPrev = ($c + $n - 1) & 15;
            $cNext = ($c + 1) & 15;
            $idx = $rowBase + $c;

            $neighbors =
                $currCells[$prevBase + $cPrev] + $currCells[$prevBase + $c] + $currCells[$prevBase + $cNext] +
                $currCells[$rowBase + $cPrev]  +                             $currCells[$rowBase + $cNext] +
                $currCells[$nextBase + $cPrev] + $currCells[$nextBase + $c] + $currCells[$nextBase + $cNext];

            $isAlive = $currCells[$idx] === 1;
            $bornOrSurvive = ($isAlive && ($neighbors === 2 || $neighbors === 3)) || (!$isAlive && $neighbors === 3);
            $nextAlive = $bornOrSurvive ? 1 : 0;
            $nextCells[$idx] = $nextAlive;
            if ($nextAlive === 1) {
                $aliveSteps[$idx] += 1;
            }
        }
    }
}

/**
 * Mirrors evolveExplorerPattern() in hashminer.js.
 *
 * @return array{generations: int, peak: int, repeated: bool}
 */
function hxgrdEvolvePattern(string $originBinary): array
{
    $curr = [];
    $aliveSteps = [];
    for ($i = 0; $i < HXGRD_TORUS_CELLS; $i++) {
        $bit = $originBinary[$i] === '1' ? 1 : 0;
        $curr[$i] = $bit;
        $aliveSteps[$i] = $bit;
    }

    $seenStates = [$originBinary => true];
    $generations = 0;
    $repeated = false;

    for ($gen = 1; $gen <= HXGRD_MAX_GENS; $gen++) {
        $next = array_fill(0, HXGRD_TORUS_CELLS, 0);
        hxgrdStepTorus($curr, $next, $aliveSteps);
        $packed = implode('', $next);
        $generations = $gen;

        if (isset($seenStates[$packed])) {
            $repeated = true;
            break;
        }

        $seenStates[$packed] = true;
        $curr = $next;
    }

    $peak = 0;
    for ($i = 0; $i < HXGRD_TORUS_CELLS; $i++) {
        if ($aliveSteps[$i] > $peak) {
            $peak = $aliveSteps[$i];
        }
    }

    return [
        'generations' => $generations,
        'peak' => $peak,
        'repeated' => $repeated,
    ];
}

/**
 * Derives a monotonic server-side SGPI score aligned with compareSgpi():
 * higher suite wins, then higher generations, then lower peak (max 10000), then higher index (0..63).
 */
function hxgrdComputeSgpiScore(int $suite, int $generations, int $peak, int $index): string
{
    $clampedGen = max(0, min(HXGRD_MAX_GENS, $generations));
    $clampedPeak = max(0, min(HXGRD_MAX_GENS, $peak));
    $clampedIdx = max(0, min(63, $index));

    // Peak bonus favors lower peak values while remaining strictly bounded
    $peakComponent = (HXGRD_MAX_GENS - $clampedPeak) / (HXGRD_MAX_GENS * 100.0);
    $indexComponent = $clampedIdx / 1000000.0;

    $score = ($suite * 1000000.0)
        + $clampedGen
        + $peakComponent
        + $indexComponent;

    return number_format($score, 6, '.', '');
}

function hxgrdLookupSalt(PDO $pdo, string $utcDate): string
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
            // Fall through to deterministic local fallback salt
        }
    }

    return "local-fallback:{$utcDate}";
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$data = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : $_POST;
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload.']);
    exit;
}

$seedDateUtc = isset($data['seed_date_utc']) ? trim((string) $data['seed_date_utc']) : gmdate('Y-m-d');
$dtCheck = DateTimeImmutable::createFromFormat('Y-m-d', $seedDateUtc, new DateTimeZone('UTC'));
if ($dtCheck === false || $dtCheck->format('Y-m-d') !== $seedDateUtc) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid seed_date_utc (expected YYYY-MM-DD).']);
    exit;
}

$minuteOfDay = isset($data['minute_of_day']) ? (int) $data['minute_of_day'] : -1;
if (!isset($data['minute_of_day']) || !is_numeric($data['minute_of_day']) || $minuteOfDay < 0 || $minuteOfDay > 1439) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid minute_of_day (expected 0..1439).']);
    exit;
}

$originBinary = isset($data['origin_binary']) ? (string) $data['origin_binary'] : '';
if (!preg_match('/^[01]{256}$/', $originBinary)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'origin_binary must be a literal 256-character string of 0s and 1s.']);
    exit;
}

if ($playerKey === '' || strlen($playerKey) > 128) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid operator identity in session.']);
    exit;
}

$factionCode = strtoupper(trim((string) ($data['faction_code'] ?? 'NEUTRAL')));
if (!in_array($factionCode, ['RED', 'CYAN', 'NEUTRAL'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid faction_code.']);
    exit;
}

$submissionMode = strtoupper(trim((string) ($data['submission_mode'] ?? 'MANUAL')));
if (!in_array($submissionMode, ['MANUAL', 'AUTO'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid submission_mode.']);
    exit;
}

try {
    $pdo = submitBidBuildPdo();
    if (!$pdo instanceof PDO) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database connection unavailable.']);
        exit;
    }

    // Reject if this minute is already resolving or resolved
    $contentionStmt = $pdo->prepare(
        'SELECT status FROM hxgrd_minute_contention
         WHERE seed_date_utc = :seed_date_utc AND minute_of_day = :minute_of_day
         LIMIT 1'
    );
    $contentionStmt->execute([
        ':seed_date_utc' => $seedDateUtc,
        ':minute_of_day' => $minuteOfDay,
    ]);
    $contentionRow = $contentionStmt->fetch();
    if (is_array($contentionRow) && strtoupper((string) $contentionRow['status']) !== 'OPEN') {
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'error' => 'Minute contention is already resolving or resolved; bids are immutable.',
        ]);
        exit;
    }

    $saltValue = hxgrdLookupSalt($pdo, $seedDateUtc);
    $originSha256 = hash('sha256', $originBinary);
    $derivedHash = hash('sha256', $originBinary . $saltValue);
    $suiteMatch = hxgrdMatchDateSuites($derivedHash, $seedDateUtc);

    $suite = $suiteMatch['suite'] ?? 0;
    $index = $suiteMatch['index'] ?? 0;
    $evolved = hxgrdEvolvePattern($originBinary);
    $generations = $evolved['generations'];
    $peak = $evolved['peak'];
    $sgpiScore = hxgrdComputeSgpiScore($suite, $generations, $peak, $index);
    $submittedAtUtc = gmdate('Y-m-d H:i:s.v');

    $sql = <<<'SQL'
        INSERT INTO hxgrd_bids (
            seed_date_utc,
            minute_of_day,
            player_key,
            faction_code,
            submission_mode,
            origin_binary,
            origin_sha256,
            derived_hash,
            sgpi_score,
            submitted_at_utc,
            status,
            reject_reason
        ) VALUES (
            :seed_date_utc,
            :minute_of_day,
            :player_key,
            :faction_code,
            :submission_mode,
            :origin_binary,
            :origin_sha256,
            :derived_hash,
            :sgpi_score,
            :submitted_at_utc,
            'QUEUED',
            NULL
        )
        ON DUPLICATE KEY UPDATE
            faction_code = VALUES(faction_code),
            submission_mode = VALUES(submission_mode),
            origin_binary = VALUES(origin_binary),
            origin_sha256 = VALUES(origin_sha256),
            derived_hash = VALUES(derived_hash),
            sgpi_score = VALUES(sgpi_score),
            submitted_at_utc = VALUES(submitted_at_utc),
            status = 'QUEUED',
            reject_reason = NULL
    SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':seed_date_utc' => $seedDateUtc,
        ':minute_of_day' => $minuteOfDay,
        ':player_key' => $playerKey,
        ':faction_code' => $factionCode,
        ':submission_mode' => $submissionMode,
        ':origin_binary' => $originBinary,
        ':origin_sha256' => $originSha256,
        ':derived_hash' => $derivedHash,
        ':sgpi_score' => $sgpiScore,
        ':submitted_at_utc' => $submittedAtUtc,
    ]);

    echo json_encode([
        'ok' => true,
        'seed_date_utc' => $seedDateUtc,
        'minute_of_day' => $minuteOfDay,
        'player_key' => $playerKey,
        'faction_code' => $factionCode,
        'submission_mode' => $submissionMode,
        'origin_sha256' => $originSha256,
        'derived_hash' => $derivedHash,
        'suite' => $suite,
        'matched_token' => $suiteMatch['token'] ?? null,
        'match_index' => $index,
        'generations' => $generations,
        'peak' => $peak,
        'sgpi_score' => $sgpiScore,
        'status' => 'QUEUED',
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Failed to verify and persist bid.',
        'detail' => $e->getMessage(),
    ]);
}