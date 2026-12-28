<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/gradelib.php');
require_once(__DIR__ . '/segments.php');

$cmid = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'page');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);

$files = get_file_storage()->get_area_files($context->id, 'mod_page', 'content', 0, 'id', false);
$video = null;
foreach ($files as $f) {
    if ($f->get_mimetype() === 'video/mp4') { $video = $f; break; }
}
if (!$video) { throw new moodle_exception('novideo', 'local_watchproof'); }
$duration = wp_mp4_duration($video->get_content());
// Порог зачёта в процентах; меняется настройкой threshold.
$threshold = (int)(get_config('local_watchproof', 'threshold') ?: 90);

$row = $DB->get_record('local_watchproof', ['userid' => $USER->id, 'cmid' => $cm->id]);
if (!$row) {
    $row = (object)['userid' => $USER->id, 'cmid' => $cm->id, 'segments' => '[]', 'lastping' => time()];
    $row->id = $DB->insert_record('local_watchproof', $row);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    // Замок: параллельные запросы не должны использовать одно и то же прошедшее время.
    $lock = \core\lock\lock_config::get_lock_factory('local_watchproof')->get_lock($USER->id . '_' . $cm->id, 10);
    if (!$lock) { http_response_code(429); die; }
    $row = $DB->get_record('local_watchproof', ['id' => $row->id], '*', MUST_EXIST);
    $now = time();
    $segments = json_decode($row->segments, true);
    $from = required_param('from', PARAM_FLOAT);
    $to = required_param('to', PARAM_FLOAT);
    // from = -1: начало воспроизведения, только запускаем отсчёт времени.
    if ($from >= 0) {
        $segments = wp_add($segments, $from, $to, $now - $row->lastping, $duration);
    }
    $row->segments = json_encode($segments);
    $row->lastping = $now;
    $DB->update_record('local_watchproof', $row);
    $lock->release();
    $percent = wp_percent($segments, $duration);

    // Процент пишется в отдельную колонку журнала оценок.
    $key = ['courseid' => $course->id, 'itemtype' => 'manual', 'idnumber' => 'watchproof_' . $cm->id];
    $item = grade_item::fetch($key);
    if (!$item) {
        $item = new grade_item($key + ['itemname' => get_string('gradename', 'local_watchproof', $cm->name),
            'gradetype' => GRADE_TYPE_VALUE, 'grademin' => 0, 'grademax' => 100], false);
        $item->insert('local_watchproof');
    }
    $item->update_final_grade($USER->id, $percent, 'local_watchproof');
    header('Content-Type: application/json');
    echo json_encode(['percent' => $percent, 'segments' => $segments]);
    die;
}

$PAGE->set_url('/local/watchproof/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($cm->name));
$PAGE->set_heading(format_string($course->fullname));
$src = moodle_url::make_pluginfile_url($context->id, 'mod_page', 'content', 0, '/', $video->get_filename());
$segments = json_decode($row->segments, true);
$percent = wp_percent($segments, $duration);
echo $OUTPUT->header();
echo html_writer::tag('video', '', ['id' => 'wp', 'controls' => 'controls', 'width' => '100%', 'src' => $src->out(false),
    'style' => 'max-height:60vh;background:#000']);
// Карта просмотра: зелёное просмотрено, серое пропущено.
echo html_writer::div('', '', ['id' => 'wpbar', 'title' => get_string('barhelp', 'local_watchproof'),
    'style' => 'position:relative;height:14px;background:#d9d9d9;margin:8px 0;cursor:pointer']);
echo html_writer::tag('p', get_string('watched', 'local_watchproof') . ' ' . html_writer::tag('b', $percent . '%', ['id' => 'wpp'])
    . ' ' . html_writer::span('', '', ['id' => 'wpstate']));
echo html_writer::tag('button', get_string('next', 'local_watchproof'), ['id' => 'wpnext', 'class' => 'btn btn-primary']);
if (has_capability('moodle/grade:viewall', context_course::instance($course->id))) {
    echo ' ' . html_writer::link(new moodle_url('/local/watchproof/report.php', ['id' => $cm->id]),
        get_string('report', 'local_watchproof'), ['class' => 'btn btn-secondary']);
}
$config = json_encode(['url' => $PAGE->url->out(false), 'key' => sesskey(), 'duration' => $duration,
    'threshold' => $threshold, 'segments' => $segments, 'passed' => get_string('passed', 'local_watchproof'),
    'left' => get_string('left', 'local_watchproof')]);
echo html_writer::script("
const c = $config, v = document.getElementById('wp'), bar = document.getElementById('wpbar');
let from = null, last = 0, segments = c.segments;
function draw(percent) {
  bar.replaceChildren(...segments.map(([a, b]) => {
    const d = document.createElement('div');
    d.style.cssText = 'position:absolute;top:0;bottom:0;background:#2e8b57';
    d.style.left = a / c.duration * 100 + '%';
    d.style.width = (b - a) / c.duration * 100 + '%';
    return d;
  }));
  document.getElementById('wpp').textContent = percent + '%';
  document.getElementById('wpstate').textContent = percent >= c.threshold ? c.passed : c.left + ' ' + (c.threshold - percent) + '%';
}
function firstGap() {
  let at = 0;
  for (const [a, b] of segments) { if (a - at > 1) break; at = Math.max(at, b); }
  return c.duration - at > 1 ? at : 0;
}
function send(a, b) {
  fetch(c.url, {method: 'POST', body: new URLSearchParams({sesskey: c.key, from: a, to: b})})
    .then(r => r.json()).then(d => { segments = d.segments; draw(d.percent); });
}
function flush() { if (from !== null && last > from) send(from, last); from = null; }
v.addEventListener('playing', () => { if (from === null) { from = last = v.currentTime; send(-1, 0); } });
v.addEventListener('timeupdate', () => {
  if (v.seeking || v.paused || from === null) return;
  last = v.currentTime;
  if (last - from >= 5) { send(from, last); from = last; }
});
v.addEventListener('seeking', flush);
v.addEventListener('pause', flush);
bar.addEventListener('click', e => { const r = bar.getBoundingClientRect(); v.currentTime = (e.clientX - r.left) / r.width * c.duration; });
document.getElementById('wpnext').addEventListener('click', () => { v.currentTime = firstGap(); v.play(); });
draw($percent);
");
echo $OUTPUT->footer();
