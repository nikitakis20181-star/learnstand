<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Отчёт преподавателю: кто сколько посмотрел и какие места пропускают.
require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/segments.php');

$cmid = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'page');
require_login($course, false, $cm);
$coursecontext = context_course::instance($course->id);
require_capability('moodle/grade:viewall', $coursecontext);
$context = context_module::instance($cm->id);

$duration = 0;
foreach (get_file_storage()->get_area_files($context->id, 'mod_page', 'content', 0, 'id', false) as $f) {
    if ($f->get_mimetype() === 'video/mp4') { $duration = wp_mp4_duration($f->get_content()); break; }
}

// Все слушатели курса, в том числе те, кто ещё не открывал видео.
$roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
$students = get_role_users($roleid, $coursecontext);
$rows = $DB->get_records('local_watchproof', ['cmid' => $cm->id], '', 'userid, segments');

$people = [];
$table = new html_table();
$table->head = [get_string('student', 'local_watchproof'), '%', get_string('skipped', 'local_watchproof')];
foreach ($students as $user) {
    $segments = isset($rows[$user->id]) ? json_decode($rows[$user->id]->segments, true) : [];
    $people[] = $segments;
    $gaps = array_map(fn($g) => wp_clock($g[0]) . '-' . wp_clock($g[1]), wp_gaps($segments, $duration));
    $table->data[] = [s(fullname($user)), wp_percent($segments, $duration) . '%', implode(', ', $gaps) ?: '-'];
}

$PAGE->set_url('/local/watchproof/report.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('report', 'local_watchproof'));
$PAGE->set_heading(format_string($course->fullname));
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('heat', 'local_watchproof'), 3);
$bins = '';
foreach (wp_heat($people, $duration) as $i => $share) {
    $label = wp_clock($i * $duration / 20) . ': ' . round($share * 100) . '%';
    $bins .= html_writer::div('', '', ['title' => $label,
        'style' => 'flex:1;background:rgba(46,139,87,' . round(0.08 + 0.92 * $share, 2) . ')']);
}
echo html_writer::div($bins, '', ['style' => 'display:flex;gap:2px;height:40px;margin-bottom:4px']);
echo html_writer::tag('p', get_string('heathelp', 'local_watchproof'));
echo html_writer::table($table);
echo $OUTPUT->footer();
