<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../priv/db_conf_laniakea.php';

final class DailySeedSolver
{
    private const NIST_BEACON_API_BASE = 'https://beacon.nist.gov/beacon/2.0/pulse/time';
    private const FNV1A_32_OFFSET = 0x811c9dc5;
    private const FNV1A_32_PRIME = 0x01000193;

    private readonly PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /**
     * Resolve or create the daily seed record for a given UTC calendar date (YYYY-MM-DD).
     *
     * @return array{
     *   seed_date_utc: string,
     *   nist_pulse_id: int,
     *   salt_value: string,
     *   terrain_seed: int,
     *   resources_seed: int,
     *   factions_seed: int,
     *   fetched_at_utc: string
     * }
     */
    public function getOrCreateDailySeed(string $utcDate): array
    {
        $normalizedDate = $this->normalizeUtcDate($utcDate);

        $existing = $this->findSeedByDate($normalizedDate);
        if ($existing !== null) {
            return $existing;
        }

        $pulse = $this->fetchFirstNistPulseAfterMidnightUtc($normalizedDate);
        $saltValue = (string) ($pulse['outputValue'] ?? '');
        if ($saltValue === '') {
            throw new RuntimeException('NIST beacon pulse did not contain a valid outputValue.');
        }

        $pulseId = (int) ($pulse['pulseIndex'] ?? 0);
        $terrainSeed = $this->fnv1a32("hxgrd:v1:terrain:{$saltValue}");
        $resourcesSeed = $this->fnv1a32("hxgrd:v1:resources:{$saltValue}");
        $factionsSeed = $this->fnv1a32("hxgrd:v1:factions:{$saltValue}");
        $fetchedAtUtc = gmdate('Y-m-d H:i:s.v');

        $sql = <<<'SQL'
            INSERT INTO hxgrd_seeds (
                seed_date_utc,
                nist_pulse_id,
                salt_value,
                terrain_seed,
                resources_seed,
                factions_seed,
                fetched_at_utc
            ) VALUES (
                :seed_date_utc,
                :nist_pulse_id,
                :salt_value,
                :terrain_seed,
                :resources_seed,
                :factions_seed,
                :fetched_at_utc
            )
            ON DUPLICATE KEY UPDATE
                nist_pulse_id = VALUES(nist_pulse_id),
                salt_value = VALUES(salt_value),
                terrain_seed = VALUES(terrain_seed),
                resources_seed = VALUES(resources_seed),
                factions_seed = VALUES(factions_seed),
                fetched_at_utc = VALUES(fetched_at_utc)
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':seed_date_utc' => $normalizedDate,
            ':nist_pulse_id' => $pulseId,
            ':salt_value' => $saltValue,
            ':terrain_seed' => $terrainSeed,
            ':resources_seed' => $resourcesSeed,
            ':factions_seed' => $factionsSeed,
            ':fetched_at_utc' => $fetchedAtUtc,
        ]);

        $persisted = $this->findSeedByDate($normalizedDate);
        if ($persisted !== null) {
            return $persisted;
        }

        return [
            'seed_date_utc' => $normalizedDate,
            'nist_pulse_id' => $pulseId,
            'salt_value' => $saltValue,
            'terrain_seed' => $terrainSeed,
            'resources_seed' => $resourcesSeed,
            'factions_seed' => $factionsSeed,
            'fetched_at_utc' => $fetchedAtUtc,
        ];
    }

    /**
     * Deterministic Fisher-Yates shuffle mapping from minute index [0..1439] to grid cell [0..1439].
     *
     * @return int[]
     */
    public function generateTerrainShuffleMapping(int $terrainSeed, int $cellCount = 1440): array
    {
        if ($cellCount <= 0) {
            throw new InvalidArgumentException('Cell count must be positive.');
        }

        $mapping = range(0, $cellCount - 1);
        $state = $terrainSeed & 0xffffffff;

        $nextRand = static function () use (&$state): float {
            $state = ($state + 0x6D2B79F5) & 0xffffffff;
            $t = $state ^ (($state >> 15) & 0x0001ffff);
            $t = ($t + ((($t ^ (($t >> 7) & 0x01ffffff)) * 61) & 0xffffffff)) & 0xffffffff;
            $out = ($t ^ (($t >> 14) & 0x0003ffff)) & 0xffffffff;
            return ($out < 0 ? $out + 4294967296.0 : (float) $out) / 4294967296.0;
        };

        for ($i = $cellCount - 1; $i > 0; $i--) {
            $j = (int) floor($nextRand() * ($i + 1));
            if ($j < 0) {
                $j = 0;
            } elseif ($j > $i) {
                $j = $i;
            }
            $tmp = $mapping[$i];
            $mapping[$i] = $mapping[$j];
            $mapping[$j] = $tmp;
        }

        return $mapping;
    }

    private function findSeedByDate(string $utcDate): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT seed_date_utc, nist_pulse_id, salt_value, terrain_seed, resources_seed, factions_seed, fetched_at_utc
             FROM hxgrd_seeds
             WHERE seed_date_utc = :seed_date_utc
             LIMIT 1'
        );
        $stmt->execute([':seed_date_utc' => $utcDate]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'seed_date_utc' => (string) $row['seed_date_utc'],
            'nist_pulse_id' => (int) $row['nist_pulse_id'],
            'salt_value' => (string) $row['salt_value'],
            'terrain_seed' => (int) $row['terrain_seed'],
            'resources_seed' => (int) $row['resources_seed'],
            'factions_seed' => (int) $row['factions_seed'],
            'fetched_at_utc' => (string) $row['fetched_at_utc'],
        ];
    }

    /**
     * Query the first NIST Randomness Beacon v2 pulse at or after 00:00:00 UTC on $utcDate.
     *
     * @return array<string, mixed>
     */
    private function fetchFirstNistPulseAfterMidnightUtc(string $utcDate): array
    {
        $midnightUtc = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            "{$utcDate} 00:00:00",
            new DateTimeZone('UTC')
        );
        if ($midnightUtc === false) {
            throw new InvalidArgumentException("Invalid UTC date: {$utcDate}");
        }

        $startMs = ((int) $midnightUtc->format('U')) * 1000;
        $nowMs = (int) floor(microtime(true) * 1000);
        $endMs = min($nowMs, $startMs + 86399999);

        $candidateUrls = [
            self::NIST_BEACON_API_BASE . '/' . $startMs,
            "https://beacon.nist.gov/beacon/2.0/pulse/time/{$startMs}/{$endMs}",
            'https://beacon.nist.gov/beacon/2.0/pulse/last',
        ];

        $lastError = null;
        foreach ($candidateUrls as $url) {
            try {
                $json = $this->httpGetJson($url);
                $pulse = $this->extractPulseFromPayload($json);
                if ($pulse !== null) {
                    return $pulse;
                }
            } catch (Throwable $e) {
                $lastError = $e;
            }
        }

        throw new RuntimeException(
            $lastError ? $lastError->getMessage() : 'Unable to resolve NIST Randomness Beacon pulse.'
        );
    }

    /**
     * @param array<string, mixed> $json
     * @return array<string, mixed>|null
     */
    private function extractPulseFromPayload(array $json): ?array
    {
        if (isset($json['pulse']) && is_array($json['pulse']) && isset($json['pulse']['outputValue'])) {
            return $json['pulse'];
        }
        if (isset($json['outputValue'])) {
            return $json;
        }
        if (isset($json['list']) && is_array($json['list']) && count($json['list']) > 0) {
            $first = $json['list'][0];
            if (is_array($first)) {
                $candidate = $first['pulse'] ?? $first;
                if (is_array($candidate) && isset($candidate['outputValue'])) {
                    return $candidate;
                }
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function httpGetJson(string $url): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('Failed to initialize cURL handle.');
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $raw = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0 || !is_string($raw)) {
                throw new RuntimeException("NIST beacon request failed ({$errno}): {$error}");
            }
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException("NIST beacon returned HTTP {$status}.");
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 10,
                    'header' => "Accept: application/json
",
                ],
            ]);
            $raw = @file_get_contents($url, false, $context);
            if (!is_string($raw)) {
                throw new RuntimeException('NIST beacon request failed via stream wrapper.');
            }
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Failed to decode JSON from NIST beacon.');
        }

        return $decoded;
    }

    private function normalizeUtcDate(string $utcDate): string
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $utcDate, new DateTimeZone('UTC'));
        if ($dt === false || $dt->format('Y-m-d') !== $utcDate) {
            throw new InvalidArgumentException("Invalid UTC date format (expected YYYY-MM-DD): {$utcDate}");
        }
        return $dt->format('Y-m-d');
    }

    private function fnv1a32(string $input): int
    {
        $hash = self::FNV1A_32_OFFSET;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $hash ^= ord($input[$i]);
            $hash = ($hash * self::FNV1A_32_PRIME) & 0xffffffff;
        }

        return $hash < 0 ? $hash + 4294967296 : $hash;
    }
}

/**
 * Resolve a PDO instance from whatever connection variable or helper
 * `priv/db_conf_laniakea.php` exposes.
 */
function resolveLaniakeaPdo(): PDO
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
        throw new RuntimeException('db_conf_laniakea.php did not expose a PDO instance or DSN configuration.');
    }

    return new PDO($dsn, (string) $user, (string) $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

// Standalone JSON endpoint when executed directly as `/php/DailySeedSolver.php`
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');

    try {
        $pdo = resolveLaniakeaPdo();
        $solver = new DailySeedSolver($pdo);

        $requestedDate = isset($_GET['date']) && is_string($_GET['date']) && $_GET['date'] !== ''
            ? $_GET['date']
            : gmdate('Y-m-d');

        $seed = $solver->getOrCreateDailySeed($requestedDate);

        require_once __DIR__ . '/FactionSolver.php';
        $factionSolver = new FactionSolver($pdo);
        $factions = $factionSolver->getOrCreateDailyFactions(
            $seed['seed_date_utc'],
            (int) $seed['factions_seed']
        );

        echo json_encode([
            'ok' => true,
            'seed' => $seed,
            'factions' => $factions,
        ], JSON_THROW_ON_ERROR);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => $e->getMessage(),
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Database error while resolving daily seed.',
            'detail' => $e->getMessage(),
        ]);
    } catch (Throwable $e) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => $e->getMessage(),
            'type' => get_class($e),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
        ]);
    }
}
