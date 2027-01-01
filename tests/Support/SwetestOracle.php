<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Tests\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Support\Calendar;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Test-only reader of the swetest CLI built from the same pin as libswe.so. Arguments are given
 * without the leading dash ('b1.1.2024', 'ut12', 'p0', 'fPl', 'head').
 */
final class SwetestOracle
{
    /** The -b value for $date: "d.m.Y", plus "greg" before the reform. */
    public static function dateArgument(CarbonInterface $date): string
    {
        return SwetestCalendar::dateArgument($date);
    }

    /**
     * Rows of "name, v1, v2…" as floats.
     *
     * @param  list<string>  $args
     * @return list<array{name: string, values: list<float>}>
     */
    public static function positions(array $args): array
    {
        $rows = [];
        foreach (self::lines(array_merge($args, ['g,'])) as $line) {
            $row = self::row($line);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * The phenomena columns of swetest (format letters + - * / =), body by body: phase angle,
     * phase, elongation and apparent diameter in degrees (swetest prints the angles as d°m's.ssss),
     * magnitude. Fixed star rows are skipped (swetest prints no phenomena of them).
     *
     * @param  list<string>  $args
     * @return list<array{name: string, values: list<float>}>
     */
    public static function phenomena(array $args): array
    {
        $rows = [];
        foreach (self::lines(array_merge($args, ['fP+-*/=', 'g,'])) as $line) {
            $cells = array_map('trim', explode(',', $line));
            if (count($cells) !== 6 || ! str_ends_with($cells[5], 'm')) {
                continue;
            }
            [$name, $phaseAngle, $phase, $elongation, $diameter, $magnitude] = $cells;
            $rows[] = ['name' => $name, 'values' => [
                self::dms($phaseAngle), (float) $phase, self::dms($elongation), self::dms($diameter), (float) substr($magnitude, 0, -1),
            ]];
        }

        return $rows;
    }

    /** swetest's dms() text ("61°16' 7.0674", "-0° 0' 3.8587") in degrees. */
    public static function dms(string $text): float
    {
        if (preg_match('/^(-?)(\d+)°\s*(\d+)\'\s*(\d+(?:\.\d+)?)$/u', trim($text), $m) !== 1) {
            throw new RuntimeException("Unreadable swetest angle: {$text}");
        }
        $degrees = (int) $m[2] + (int) $m[3] / 60 + (float) $m[4] / 3600;

        return $m[1] === '-' ? -$degrees : $degrees;
    }

    /**
     * The twelve "house N" rows, each as its numeric columns.
     *
     * @param  list<string>  $args
     * @return list<list<float>>
     */
    public static function houses(array $args): array
    {
        $rows = [];
        foreach (self::positions($args) as $row) {
            if (preg_match('/^house\s+\d+$/', $row['name']) === 1) {
                $rows[] = $row['values'];
            }
        }

        return $rows;
    }

    /**
     * Trimmed non-empty output lines.
     *
     * @param  list<string>  $args
     * @return list<string>
     */
    public static function run(array $args): array
    {
        return self::lines($args);
    }

    /**
     * The -p argument selecting $body (swetest reads one letter per body).
     */
    public static function bodyArgument(PlanetBody $body): string
    {
        $letters = '0123456789mtABCDEFGHIcg';
        $letter = match (true) {
            $body->value >= 0 && $body->value <= 22 => $letters[$body->value],
            $body === PlanetBody::PROSERPINA => throw new RuntimeException('swetest has no letter for Proserpina; ask with -pz -xz18 (positions only)'),
            $body->value >= 40 && $body->value <= 58 => 'JKLMNOPQRSTUVWXYZ?w'[$body->value - 40],
            default => throw new RuntimeException("swetest has no letter for {$body->name}"),
        };

        return 'p'.$letter;
    }

    /**
     * The rise/set pairs of swetest -rise (a missing time is null), as UTC instants.
     *
     * @param  list<string>  $args
     * @return list<array{rise: ?Carbon, set: ?Carbon}>
     */
    public static function riseSets(array $args): array
    {
        $pairs = [];
        foreach (self::lines(array_merge(['rise'], $args)) as $line) {
            if (preg_match('/^rise\s+(.+?)\s+set\s+(.+?)(?:\s+dt =.*)?$/', $line, $m) === 1) {
                $pairs[] = ['rise' => self::instant($m[1]), 'set' => self::instant($m[2])];
            }
        }

        return $pairs;
    }

    /**
     * The rises and settings of swetest -rise one by one, in output order.
     *
     * @param  list<string>  $args
     * @return list<array{type: 'rise'|'set', at: Carbon}>
     */
    public static function riseSetEvents(array $args): array
    {
        $events = [];
        foreach (self::riseSets($args) as $pair) {
            foreach (['rise', 'set'] as $type) {
                if ($pair[$type] !== null) {
                    $events[] = ['type' => $type, 'at' => $pair[$type]];
                }
            }
        }

        return $events;
    }

    /**
     * The upper/lower transit pairs of swetest -metr (a missing time is null), as UTC instants.
     *
     * @param  list<string>  $args
     * @return list<array{upper: ?Carbon, lower: ?Carbon}>
     */
    public static function transits(array $args): array
    {
        $pairs = [];
        foreach (self::lines(array_merge(['metr'], $args)) as $line) {
            if (preg_match('/^mtransit\s+(.+?)\s+itransit\s+(.+)$/', $line, $m) === 1) {
                $pairs[] = ['upper' => self::instant($m[1]), 'lower' => self::instant($m[2])];
            }
        }

        return $pairs;
    }

    /**
     * The events swetest -solecl, -lunecl or -occult prints (the mode is one of $args), read from
     * its text with what it prints of each: the type word ("total", "ann-tot", "penumb." …) with
     * the daylight remark of a local occultation and the "non-central" tag, the Julian day (UT)
     * of the maximum, the magnitudes, the saros series and member, the core shadow width (km),
     * the contacts as Julian days (null for "-"; a printed time of day is taken on the day that
     * puts it nearest to the maximum), ΔT (s), the place of maximum (longitude, latitude) and
     * the duration (s).
     *
     * swetest's global searches pass an uninitialised altitude on to *_when_loc() and now and
     * then stop on it ("… m above sea"): such a run is repeated.
     *
     * @param  list<string>  $args
     * @return list<array{type: string, visibility: ?string, nonCentral: bool, jd: float, magnitudes: list<float>, saros: ?array{0: int, 1: int}, coreShadowKm: ?float, contacts: list<?float>, deltaT: float, location: ?array{0: float, 1: float}, duration: ?float}>
     */
    public static function eclipseEvents(array $args, ?string $epheDir = null): array
    {
        for ($try = 1; ; $try++) {
            $lines = self::lines($args, $epheDir);
            if ($try === 20 || ! str_contains(implode("\n", $lines), 'm above sea')) {
                break;
            }
        }

        $records = [];
        foreach ($lines as $line) {
            // a lunar eclipse line may follow the fallback warning swetest prints: "using Moshier eph.; total lunar…"
            $line = (string) preg_replace('/^using \w+ eph\.;\s*/', '', $line);
            if (preg_match('/^(total|annular|partial|ann-tot|penumb\.)(?:\((daytime|sunset|sunrise)\))?(\s+non-central)?\s/', $line, $m) === 1) {
                $records[] = ['head' => $line, 'type' => $m[1], 'visibility' => ($m[2] ?? '') !== '' ? $m[2] : null, 'nonCentral' => ($m[3] ?? '') !== '', 'contacts' => null, 'place' => null];

                continue;
            }
            $last = count($records) - 1;
            if ($last < 0) {
                continue;
            }
            if ($records[$last]['contacts'] === null && str_contains($line, 'dt=')) {
                $records[$last]['contacts'] = $line;
            } elseif ($records[$last]['contacts'] !== null && $records[$last]['place'] === null && str_contains($line, '°')) {
                $records[$last]['place'] = $line;
            }
        }

        return array_map(self::eclipseEvent(...), $records);
    }

    /**
     * @param  array{head: string, type: string, visibility: ?string, nonCentral: bool, contacts: ?string, place: ?string}  $r
     * @return array{type: string, visibility: ?string, nonCentral: bool, jd: float, magnitudes: list<float>, saros: ?array{0: int, 1: int}, coreShadowKm: ?float, contacts: list<?float>, deltaT: float, location: ?array{0: float, 1: float}, duration: ?float}
     */
    private static function eclipseEvent(array $r): array
    {
        if ($r['contacts'] === null) {
            throw new RuntimeException("swetest event without its contact line: {$r['head']}");
        }
        $tokens = preg_split('/\s+/', $r['head']) ?: [];
        $jd = (float) $tokens[count($tokens) - 1];
        $magnitudes = preg_match('#\s(-?\d+\.\d+(?:/-?\d+\.\d+)+)\s#', $r['head'], $m) === 1
            ? array_map('floatval', explode('/', $m[1]))
            : [(float) $tokens[count($tokens) - 2]];
        $saros = preg_match('#saros (-?\d+)/(-?\d+)#', $r['head'], $m) === 1 ? [(int) $m[1], (int) $m[2]] : null;
        $core = preg_match('/(-?\d+\.\d+) km/', $r['head'], $m) === 1 ? (float) $m[1] : null;

        [$beforeDt, $afterDt] = explode('dt=', $r['contacts'], 2);
        $duration = self::duration($beforeDt);
        $contactCells = trim((string) preg_replace('/^.*\bsec\b/', '', $beforeDt));
        $contacts = [];
        foreach (preg_split('/\s+/', $contactCells) ?: [] as $cell) {
            if ($cell === '-') {
                $contacts[] = null;
            } elseif (preg_match('/^(\d+):(\d+):(\d+(?:\.\d+)?)$/', $cell, $m) === 1) {
                $contacts[] = self::nearestJulianDay($jd, (int) $m[1] * 3600 + (int) $m[2] * 60 + (float) $m[3]);
            }
        }

        $location = null;
        if ($r['place'] !== null) {
            preg_match_all('/(-?)(\d+)°\s*(\d+)\'(?:\s*(\d+)")?/u', $r['place'], $angles, PREG_SET_ORDER);
            $degrees = array_map(static function (array $a): float {
                $value = (int) $a[2] + (int) $a[3] / 60 + (int) ($a[4] ?? 0) / 3600;

                return $a[1] === '-' ? -$value : $value;
            }, $angles);
            $location = [$degrees[0], $degrees[1]];
            $duration ??= self::duration($r['place']);
        }

        return [
            'type' => $r['type'],
            'visibility' => $r['visibility'],
            'nonCentral' => $r['nonCentral'],
            'jd' => $jd,
            'magnitudes' => $magnitudes,
            'saros' => $saros,
            'coreShadowKm' => $core,
            'contacts' => $contacts,
            'deltaT' => (float) $afterDt,
            'location' => $location,
            'duration' => $duration,
        ];
    }

    /**
     * What swetest -hev prints (the mode is one of $args): each event line read into the body
     * or star name, the event phrase ("heliacal rising", "morning last" …), the Julian days (UT)
     * of the start, optimum and end of visibility (the optimum and end are printed as times of
     * day: taken on the day nearest to the start) and the duration in minutes; plus the first
     * other line, the library's message, when swetest printed one instead of an event (it stops
     * there).
     *
     * @param  list<string>  $args
     * @return array{events: list<array{name: string, phrase: string, jd: float, optimum: float, end: float, minutes: float}>, error: ?string}
     */
    public static function heliacalEvents(array $args): array
    {
        $time = '(\d{1,2}):(\d{2}):(\d{2}(?:\.\d+)?)';
        $pattern = "#^(.+?)\s*:\s+(-?\d+)/\d{2}/\d{2}\s+{$time}\s+UT\s+\(([\d.]+)\),\s+opt\s+{$time},\s+end\s+{$time},\s+dur\s+(-?[\d.]+)\s+min$#";
        $phrases = ['heliacal rising', 'heliacal setting', 'evening first', 'morning last'];
        $seconds = static fn (array $m, int $i): float => (int) $m[$i] * 3600 + (int) $m[$i + 1] * 60 + (float) $m[$i + 2];

        $events = [];
        foreach (self::lines($args) as $line) {
            if (str_starts_with($line, 'geo. long') || str_starts_with($line, nativeSwetestPath())) {
                continue; // the place, and swetest's echo of its command line
            }
            if (preg_match($pattern, $line, $m) !== 1) {
                return ['events' => $events, 'error' => $line];
            }
            $label = trim($m[1]);
            $phrase = current(array_filter($phrases, static fn (string $p): bool => str_ends_with($label, $p)));
            if ($phrase === false) {
                throw new RuntimeException("Unknown swetest heliacal event: {$line}");
            }
            $printedJd = (float) $m[6];
            $jd = self::nearestJulianDay($printedJd, $seconds($m, 3));
            $events[] = [
                'name' => trim(substr($label, 0, -strlen($phrase))),
                'phrase' => $phrase,
                'jd' => $jd,
                'optimum' => self::nearestJulianDay($jd, $seconds($m, 7)),
                'end' => self::nearestJulianDay($jd, $seconds($m, 10)),
                'minutes' => (float) $m[13],
            ];
        }

        return ['events' => $events, 'error' => null];
    }

    /**
     * What swetest -orbel prints after the body line: each "key\tvalue" element (keys trimmed:
     * "semiaxis", "asc. node", "sid. period (y)" …) as a float, "time pericenter" as its Julian
     * day (TT); or the library's message when swetest printed one instead.
     *
     * @param  list<string>  $args
     * @return array{elements: array<string, float>, error: ?string}
     */
    public static function orbitalElements(array $args): array
    {
        $lines = self::lines(array_merge(['orbel'], $args));
        $elements = [];
        foreach ($lines as $line) {
            $parts = explode("\t", $line, 2);
            if (count($parts) === 2 && preg_match('/^-?\d/', trim($parts[1])) === 1) {
                $elements[trim($parts[0])] = (float) trim($parts[1]);
            }
        }
        if ($elements === []) {
            $errors = array_values(array_filter($lines, static fn (string $l): bool => str_contains($l, 'error')));

            return ['elements' => [], 'error' => $errors[0] ?? implode("\n", $lines)];
        }

        return ['elements' => $elements, 'error' => null];
    }

    /** "N min S.SS sec" in seconds, or null. */
    private static function duration(string $text): ?float
    {
        return preg_match('/(\d+) min\s+(\d+\.\d+) sec/', $text, $m) === 1 ? (int) $m[1] * 60 + (float) $m[2] : null;
    }

    /** The Julian day of a UT time of day (seconds) on the day that puts it nearest to $jd. */
    private static function nearestJulianDay(float $jd, float $seconds): float
    {
        $midnight = floor($jd + 0.5) - 0.5;
        $best = null;
        foreach ([-1, 0, 1] as $day) {
            $candidate = $midnight + $day + $seconds / 86400.0;
            if ($best === null || abs($candidate - $jd) < abs($best - $jd)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /** "19.12.2026\t 06:43:12.3" → UTC Carbon; "-\t-" → null */
    private static function instant(string $cell): ?Carbon
    {
        $parts = preg_split('/\s+/', trim($cell)) ?: [];
        if ($parts === ['-', '-'] || $parts === ['-']) {
            return null;
        }
        if (count($parts) !== 2) {
            throw new RuntimeException("Unreadable swetest time: {$cell}");
        }
        $at = SwetestCalendar::dateTime($parts[0], $parts[1]);
        if ($at === null) {
            throw new RuntimeException("Unreadable swetest time: {$cell}");
        }

        return $at;
    }

    /**
     * Seconds between two instants, through their Julian days (Carbon's timestamps with
     * microseconds are off by up to two seconds before 1970).
     */
    public static function secondsBetween(CarbonInterface $a, CarbonInterface $b): float
    {
        return abs(Calendar::julianDay($a) - Calendar::julianDay($b)) * 86400.0;
    }

    /** Seconds between an instant and a Julian day (UT); 0 when both are null, null when one is. */
    public static function secondsToJulianDay(?CarbonInterface $at, ?float $jd): ?float
    {
        if ($at === null || $jd === null) {
            return $at === null && $jd === null ? 0.0 : null;
        }

        return abs(Calendar::julianDay($at) - $jd) * 86400.0;
    }

    /**
     * A "name, v1, v2…" line as a row; null for a line that is only a label (swetest's own text
     * such as "house  1" or "Ascendant" carries no comma-separated values). A line with values
     * that are not numbers is an error: it must not be dropped quietly.
     *
     * @return array{name: string, values: list<float>}|null
     */
    private static function row(string $line): ?array
    {
        $cells = array_map('trim', explode(',', $line));
        $name = array_shift($cells);
        // "ss" and similar formats print an empty cell after each group: not a value
        $cells = array_values(array_filter($cells, static fn (string $c): bool => $c !== ''));
        // fixed star names carry their nomenclature after a comma ("Spica,alVir")
        while ($name !== null && $cells !== [] && ! is_numeric($cells[0])) {
            $name .= ','.array_shift($cells);
        }
        if ($name === null || $name === '' || $cells === []) {
            return null;
        }
        foreach ($cells as $cell) {
            if (! is_numeric($cell)) {
                throw new RuntimeException("Unreadable swetest cell \"{$cell}\" in: {$line}");
            }
        }

        return ['name' => $name, 'values' => array_map('floatval', $cells)];
    }

    /**
     * @param  list<string>  $args
     * @return list<string>
     */
    private static function lines(array $args, ?string $epheDir = null): array
    {
        $process = new Process(array_merge(
            [nativeSwetestPath(), '-edir'.($epheDir ?? nativeEpheDir())],
            array_map(static fn (string $a): string => '-'.$a, $args),
        ));
        $process->setTimeout(60);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('swetest failed: '.trim($process->getErrorOutput().$process->getOutput()));
        }

        $lines = preg_split('/\R/', $process->getOutput()) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
    }
}
