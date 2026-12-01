<?php
declare(strict_types=1);

require_once __DIR__ . '/DailySeedSolver.php';

final class FactionSolver
{
    private readonly PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /**
     * Deterministically select one political archetype for RED and one for CYAN
     * from `hxgrd_factions` using `factions_seed`, persisting to `hxgrd_daily_factions`.
     *
     * @return array{
     *   seed_date_utc: string,
     *   factions_seed: int,
     *   red: array{id: int, faction: string, structure: string, flavor: string, designation: string},
     *   cyan: array{id: int, faction: string, structure: string, flavor: string, designation: string}
     * }
     */
    public function getOrCreateDailyFactions(string $seedDateUtc, int $factionsSeed): array
    {
        $existing = $this->findDailyFactions($seedDateUtc);
        if ($existing !== null) {
            return $existing;
        }

        $redArchetypes = $this->loadArchetypesForFaction('RED');
        $cyanArchetypes = $this->loadArchetypesForFaction('CYAN');

        if (count($redArchetypes) === 0 || count($cyanArchetypes) === 0) {
            throw new RuntimeException('hxgrd_factions catalog is empty for RED or CYAN.');
        }

        $nextRand = $this->createMulberry32($factionsSeed);
        $redPick = $redArchetypes[(int) floor($nextRand() * count($redArchetypes))];
        $cyanPick = $cyanArchetypes[(int) floor($nextRand() * count($cyanArchetypes))];
        $resolvedAtUtc = gmdate('Y-m-d H:i:s.v');

        $sql = <<<'SQL'
            INSERT INTO hxgrd_daily_factions (
                seed_date_utc,
                factions_seed,
                red_faction_id,
                cyan_faction_id,
                resolved_at_utc
            ) VALUES (
                :seed_date_utc,
                :factions_seed,
                :red_faction_id,
                :cyan_faction_id,
                :resolved_at_utc
            )
            ON DUPLICATE KEY UPDATE
                factions_seed = VALUES(factions_seed),
                red_faction_id = VALUES(red_faction_id),
                cyan_faction_id = VALUES(cyan_faction_id),
                resolved_at_utc = VALUES(resolved_at_utc)
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':seed_date_utc' => $seedDateUtc,
            ':factions_seed' => $factionsSeed & 0xffffffff,
            ':red_faction_id' => (int) $redPick['id'],
            ':cyan_faction_id' => (int) $cyanPick['id'],
            ':resolved_at_utc' => $resolvedAtUtc,
        ]);

        return $this->findDailyFactions($seedDateUtc) ?? [
            'seed_date_utc' => $seedDateUtc,
            'factions_seed' => $factionsSeed & 0xffffffff,
            'red' => $redPick,
            'cyan' => $cyanPick,
        ];
    }

    /**
     * @return array<int, array{id: int, faction: string, structure: string, flavor: string, designation: string}>
     */
    private function loadArchetypesForFaction(string $faction): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, faction, structure, flavor, designation
             FROM hxgrd_factions
             WHERE faction = :faction
             ORDER BY id ASC'
        );
        $stmt->execute([':faction' => $faction]);
        $rows = $stmt->fetchAll();

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'faction' => (string) $r['faction'],
            'structure' => (string) $r['structure'],
            'flavor' => (string) $r['flavor'],
            'designation' => (string) $r['designation'],
        ], $rows);
    }

    private function findDailyFactions(string $seedDateUtc): ?array
    {
        $sql = <<<'SQL'
            SELECT
                df.seed_date_utc,
                df.factions_seed,
                r.id AS red_id, r.faction AS red_faction, r.structure AS red_structure, r.flavor AS red_flavor, r.designation AS red_designation,
                c.id AS cyan_id, c.faction AS cyan_faction, c.structure AS cyan_structure, c.flavor AS cyan_flavor, c.designation AS cyan_designation
            FROM hxgrd_daily_factions df
            INNER JOIN hxgrd_factions r ON r.id = df.red_faction_id
            INNER JOIN hxgrd_factions c ON c.id = df.cyan_faction_id
            WHERE df.seed_date_utc = :seed_date_utc
            LIMIT 1
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':seed_date_utc' => $seedDateUtc]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'seed_date_utc' => (string) $row['seed_date_utc'],
            'factions_seed' => (int) $row['factions_seed'],
            'red' => [
                'id' => (int) $row['red_id'],
                'faction' => (string) $row['red_faction'],
                'structure' => (string) $row['red_structure'],
                'flavor' => (string) $row['red_flavor'],
                'designation' => (string) $row['red_designation'],
            ],
            'cyan' => [
                'id' => (int) $row['cyan_id'],
                'faction' => (string) $row['cyan_faction'],
                'structure' => (string) $row['cyan_structure'],
                'flavor' => (string) $row['cyan_flavor'],
                'designation' => (string) $row['cyan_designation'],
            ],
        ];
    }

    private function createMulberry32(int $seed32): callable
    {
        $state = $seed32 & 0xffffffff;
        return static function () use (&$state): float {
            $state = ($state + 0x6D2B79F5) & 0xffffffff;
            $t = $state ^ (($state >> 15) & 0x0001ffff);
            $t = ($t + ((($t ^ (($t >> 7) & 0x01ffffff)) * 61) & 0xffffffff)) & 0xffffffff;
            $out = ($t ^ (($t >> 14) & 0x0003ffff)) & 0xffffffff;
            return ($out < 0 ? $out + 4294967296.0 : (float) $out) / 4294967296.0;
        };
    }
}

// Standalone JSON endpoint when executed directly as `/php/FactionSolver.php`
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');

    try {
        $pdo = resolveLaniakeaPdo();
        $seedSolver = new DailySeedSolver($pdo);
        $factionSolver = new FactionSolver($pdo);

        $requestedDate = isset($_GET['date']) && is_string($_GET['date']) && $_GET['date'] !== ''
            ? $_GET['date']
            : gmdate('Y-m-d');

        $seed = $seedSolver->getOrCreateDailySeed($requestedDate);
        $factions = $factionSolver->getOrCreateDailyFactions(
            $seed['seed_date_utc'],
            (int) $seed['factions_seed']
        );

        echo json_encode([
            'ok' => true,
            'seed_date_utc' => $seed['seed_date_utc'],
            'factions_seed' => $seed['factions_seed'],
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
            'error' => 'Database error while resolving daily factions.',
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