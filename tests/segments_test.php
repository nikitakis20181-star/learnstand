<?php
// Запуск: php tests/segments_test.php
require __DIR__ . '/../plugin/watchproof/segments.php';
$fail = 0;
function check($name, $got, $want) {
    global $fail;
    $ok = $got == $want;
    $fail += !$ok;
    echo $ok ? 'OK   ' : 'FAIL ', $name, PHP_EOL;
}
check('пересечения объединяются', wp_merge([[5, 10], [0, 6]]), [[0, 10]]);
check('повторный просмотр не удваивается', wp_total(wp_add([[0, 5]], 0, 5, 5, 30)), 5);
check('перемотка в конец не засчитывается', wp_add([], 0, 30, 1, 30), []);
check('честный отрезок засчитывается', wp_add([], 0, 5, 5, 30), [[0, 5]]);
check('выход за длину обрезается', wp_add([], 28, 99, 5, 30), [[28, 30]]);
check('запрос без прошедшего времени отклоняется', wp_add([], 0, 1, 0, 30), []);
check('процент', wp_percent([[0, 27]], 30), 90);
check('длительность MP4', round(wp_mp4_duration(file_get_contents(__DIR__ . '/../stand/lecture.mp4'))), 30);
check('пропуски', wp_gaps([[0, 5], [10, 20]], 30), [[5, 10], [20, 30]]);
check('всё просмотрено - пропусков нет', wp_gaps([[0, 30]], 30), []);
check('карта внимания: половина группы', wp_heat([[[0, 30]], []], 30, 3), [0.5, 0.5, 0.5]);
check('карта внимания: начало смотрят, конец нет', wp_heat([[[0, 10]]], 30, 3), [1, 0, 0]);
check('время м:сс', wp_clock(75), '1:15');
exit($fail ? 1 : 0);
