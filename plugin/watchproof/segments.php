<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Чистая логика учёта просмотра: не зависит от платформы, проверяется тестами.

/** Объединяет пересекающиеся отрезки [начало, конец]. */
function wp_merge(array $segments): array {
    sort($segments);
    $out = [];
    foreach ($segments as [$a, $b]) {
        $n = count($out);
        if ($n && $a <= $out[$n - 1][1]) {
            $out[$n - 1][1] = max($out[$n - 1][1], $b);
        } else {
            $out[] = [$a, $b];
        }
    }
    return $out;
}

function wp_total(array $segments): float {
    return array_sum(array_map(fn($s) => $s[1] - $s[0], $segments));
}

/**
 * Добавляет отрезок, только если он мог быть реально просмотрен:
 * его длина не больше времени, прошедшего с прошлого сигнала (с запасом).
 */
function wp_add(array $segments, float $from, float $to, float $elapsed, float $duration): array {
    $from = max(0, $from);
    $to = min($duration, $to);
    if ($to <= $from || $elapsed < 1 || $to - $from > $elapsed * 1.25 + 1) {
        return $segments;
    }
    $segments[] = [round($from, 2), round($to, 2)];
    return wp_merge($segments);
}

function wp_percent(array $segments, float $duration): int {
    return $duration > 0 ? (int)min(100, floor(wp_total($segments) / $duration * 100 + 0.5)) : 0;
}

/** Длительность MP4 в секундах из блока mvhd (не доверяем браузеру). */
function wp_mp4_duration(string $data): float {
    $p = strpos($data, 'mvhd');
    if ($p === false) {
        return 0;
    }
    $long = ord($data[$p + 4]) === 1;
    $scale = unpack('N', substr($data, $p + ($long ? 24 : 16), 4))[1];
    $length = $long ? unpack('J', substr($data, $p + 28, 8))[1] : unpack('N', substr($data, $p + 20, 4))[1];
    return $scale ? $length / $scale : 0;
}

/** Непросмотренные участки длиннее секунды. */
function wp_gaps(array $segments, float $duration): array {
    $gaps = [];
    $at = 0;
    foreach ($segments as [$a, $b]) {
        if ($a - $at > 1) {
            $gaps[] = [$at, $a];
        }
        $at = max($at, $b);
    }
    if ($duration - $at > 1) {
        $gaps[] = [$at, $duration];
    }
    return $gaps;
}

/**
 * Карта внимания группы: видео делится на $bins частей,
 * для каждой считается доля (0..1), просмотренная в среднем по всем людям.
 */
function wp_heat(array $people, float $duration, int $bins = 20): array {
    $heat = array_fill(0, $bins, 0.0);
    if (!$people || $duration <= 0) {
        return $heat;
    }
    $size = $duration / $bins;
    foreach ($people as $segments) {
        foreach ($segments as [$a, $b]) {
            for ($i = 0; $i < $bins; $i++) {
                $overlap = min($b, ($i + 1) * $size) - max($a, $i * $size);
                if ($overlap > 0) {
                    $heat[$i] += $overlap / $size;
                }
            }
        }
    }
    return array_map(fn($h) => min(1, $h / count($people)), $heat);
}

/** Секунды в вид м:сс. */
function wp_clock(float $seconds): string {
    return sprintf('%d:%02d', intdiv((int)$seconds, 60), (int)$seconds % 60);
}
