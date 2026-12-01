<?php
declare(strict_types=1);

class AeonResolver
{
    /**
     * Default 18-row schedule used as fallback if DB lookup fails or is empty.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultSchedule(): array
    {
        return [
            ['aeon_num' => 1, 'aeon_roman' => 'I',   'age' => 1, 'start_minute' =>    0, 'duration_minutes' => 120, 'end_minute' =>  119, 'start_time' => '00:00', 'end_time' => '01:59', 'label' => 'Dawn Opening'],
            ['aeon_num' => 1, 'aeon_roman' => 'I',   'age' => 2, 'start_minute' =>  120, 'duration_minutes' => 120, 'end_minute' =>  239, 'start_time' => '02:00', 'end_time' => '03:59', 'label' => 'Early Watch'],
            ['aeon_num' => 1, 'aeon_roman' => 'I',   'age' => 3, 'start_minute' =>  240, 'duration_minutes' => 120, 'end_minute' =>  359, 'start_time' => '04:00', 'end_time' => '05:59', 'label' => 'Pre-Morning Tide'],
            ['aeon_num' => 2, 'aeon_roman' => 'II',  'age' => 1, 'start_minute' =>  360, 'duration_minutes' => 120, 'end_minute' =>  479, 'start_time' => '06:00', 'end_time' => '07:59', 'label' => 'First Light'],
            ['aeon_num' => 2, 'aeon_roman' => 'II',  'age' => 2, 'start_minute' =>  480, 'duration_minutes' => 120, 'end_minute' =>  599, 'start_time' => '08:00', 'end_time' => '09:59', 'label' => 'Morning Ascent'],
            ['aeon_num' => 2, 'aeon_roman' => 'II',  'age' => 3, 'start_minute' =>  600, 'duration_minutes' => 120, 'end_minute' =>  719, 'start_time' => '10:00', 'end_time' => '11:59', 'label' => 'High Forenoon'],
            ['aeon_num' => 3, 'aeon_roman' => 'III', 'age' => 1, 'start_minute' =>  720, 'duration_minutes' => 120, 'end_minute' =>  839, 'start_time' => '12:00', 'end_time' => '13:59', 'label' => 'Zenith Drift'],
            ['aeon_num' => 3, 'aeon_roman' => 'III', 'age' => 2, 'start_minute' =>  840, 'duration_minutes' => 120, 'end_minute' =>  959, 'start_time' => '14:00', 'end_time' => '15:59', 'label' => 'Afternoon Surge'],
            ['aeon_num' => 4, 'aeon_roman' => 'IV',  'age' => 1, 'start_minute' =>  960, 'duration_minutes' =>  60, 'end_minute' => 1019, 'start_time' => '16:00', 'end_time' => '16:59', 'label' => 'First Shift'],
            ['aeon_num' => 4, 'aeon_roman' => 'IV',  'age' => 2, 'start_minute' => 1020, 'duration_minutes' =>  60, 'end_minute' => 1079, 'start_time' => '17:00', 'end_time' => '17:59', 'label' => 'Second Shift'],
            ['aeon_num' => 4, 'aeon_roman' => 'IV',  'age' => 3, 'start_minute' => 1080, 'duration_minutes' =>  60, 'end_minute' => 1139, 'start_time' => '18:00', 'end_time' => '18:59', 'label' => 'Third Shift'],
            ['aeon_num' => 4, 'aeon_roman' => 'IV',  'age' => 4, 'start_minute' => 1140, 'duration_minutes' =>  60, 'end_minute' => 1199, 'start_time' => '19:00', 'end_time' => '19:59', 'label' => 'Fourth Shift'],
            ['aeon_num' => 5, 'aeon_roman' => 'V',   'age' => 1, 'start_minute' => 1200, 'duration_minutes' =>  60, 'end_minute' => 1259, 'start_time' => '20:00', 'end_time' => '20:59', 'label' => 'Dusk Convergence'],
            ['aeon_num' => 5, 'aeon_roman' => 'V',   'age' => 2, 'start_minute' => 1260, 'duration_minutes' =>  60, 'end_minute' => 1319, 'start_time' => '21:00', 'end_time' => '21:59', 'label' => 'Twilight Pressure'],
            ['aeon_num' => 6, 'aeon_roman' => 'VI',  'age' => 1, 'start_minute' => 1320, 'duration_minutes' =>  30, 'end_minute' => 1349, 'start_time' => '22:00', 'end_time' => '22:29', 'label' => 'Final Sprint I'],
            ['aeon_num' => 6, 'aeon_roman' => 'VI',  'age' => 2, 'start_minute' => 1350, 'duration_minutes' =>  30, 'end_minute' => 1379, 'start_time' => '22:30', 'end_time' => '22:59', 'label' => 'Final Sprint II'],
            ['aeon_num' => 6, 'aeon_roman' => 'VI',  'age' => 3, 'start_minute' => 1380, 'duration_minutes' =>  30, 'end_minute' => 1409, 'start_time' => '23:00', 'end_time' => '23:29', 'label' => 'Final Sprint III'],
            ['aeon_num' => 6, 'aeon_roman' => 'VI',  'age' => 4, 'start_minute' => 1410, 'duration_minutes' =>  30, 'end_minute' => 1439, 'start_time' => '23:30', 'end_time' => '23:59', 'label' => 'Midnight Reckoning'],
        ];
    }

    /**
     * Fetches ordered schedule rows from `hxgrd_aeons` via PDO, falling back cleanly if needed.
     *
     * @return array{schedule: array<int, array<string, mixed>>, source: string}
     */
    public static function loadSchedule(?PDO $pdo): array
    {
        if ($pdo instanceof PDO) {
            try {
                $stmt = $pdo->query(
                    'SELECT aeon_num, aeon_roman, age, start_minute, duration_minutes, end_minute, start_time, end_time, label
                     FROM hxgrd_aeons
                     ORDER BY start_minute ASC, aeon_num ASC, age ASC'
                );
                $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

                if (!empty($rows)) {
                    $normalized = [];
                    foreach ($rows as $r) {
                        $normalized[] = [
                            'aeon_num'         => (int) $r['aeon_num'],
                            'aeon_roman'       => (string) $r['aeon_roman'],
                            'age'              => (int) $r['age'],
                            'start_minute'     => (int) $r['start_minute'],
                            'duration_minutes' => (int) $r['duration_minutes'],
                            'end_minute'       => (int) $r['end_minute'],
                            'start_time'       => (string) $r['start_time'],
                            'end_time'         => (string) $r['end_time'],
                            'label'            => $r['label'] !== null ? (string) $r['label'] : null,
                        ];
                    }
                    return ['schedule' => $normalized, 'source' => 'database'];
                }
            } catch (Throwable $e) {
                // Fall back to default schedule below
            }
        }

        return ['schedule' => self::defaultSchedule(), 'source' => 'default-fallback'];
    }

    /**
     * Resolves the active Aeon & Age for a given UTC second-of-day (0..86399).
     *
     * @param array<int, array<string, mixed>> $schedule
     * @return array<string, mixed>
     */
    public static function resolveActiveForSecondOfDay(array $schedule, int $secondOfDay): array
    {
        $sec = max(0, min(86399, $secondOfDay));
        $minuteOfDay = intdiv($sec, 60);
        $secondInMinute = $sec % 60;

        $active = $schedule[0];
        $slotIndex = 0;

        foreach ($schedule as $idx => $slot) {
            $startMin = (int) $slot['start_minute'];
            $endMin = (int) $slot['end_minute'];
            if ($minuteOfDay >= $startMin && $minuteOfDay <= $endMin) {
                $active = $slot;
                $slotIndex = $idx;
                break;
            }
        }

        $startMin = (int) $active['start_minute'];
        $durationMin = max(1, (int) $active['duration_minutes']);
        $startSec = $startMin * 60;
        $durationSec = $durationMin * 60;
        $elapsedSec = max(0, min($durationSec, $sec - $startSec));
        $remainingSec = max(0, $durationSec - $elapsedSec);
        $elapsedMinutes = intdiv($elapsedSec, 60);
        $remainingMinutes = intdiv($remainingSec + 59, 60);

        return [
            'slot_index'        => $slotIndex,
            'total_slots'       => count($schedule),
            'aeon_num'          => (int) $active['aeon_num'],
            'aeon_roman'        => (string) $active['aeon_roman'],
            'age'               => (int) $active['age'],
            'code'              => sprintf('%s.%d', (string) $active['aeon_roman'], (int) $active['age']),
            'label'             => $active['label'],
            'start_minute'      => $startMin,
            'duration_minutes'  => $durationMin,
            'end_minute'        => (int) $active['end_minute'],
            'start_time'        => (string) $active['start_time'],
            'end_time'          => (string) $active['end_time'],
            'minute_of_day'     => $minuteOfDay,
            'second_in_minute'  => $secondInMinute,
            'elapsed_seconds'   => $elapsedSec,
            'remaining_seconds' => $remainingSec,
            'elapsed_minutes'   => $elapsedMinutes,
            'remaining_minutes' => $remainingMinutes,
            'progress'          => round($elapsedSec / $durationSec, 4),
        ];
    }
}