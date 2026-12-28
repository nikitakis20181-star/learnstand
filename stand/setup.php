<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// LearnStand: настройка платформы одной командой. Повторный запуск ничего не дублирует.
// Использование: php setup.php <папка платформы> <папка с users.csv и lecture.mp4> [smtp host:port]
define('CLI_SCRIPT', true);
$root = rtrim($argv[1] ?? '/var/www/html', '/');
$files = rtrim($argv[2] ?? __DIR__, '/');
$smtp = $argv[3] ?? 'mailpit:1025';
require($root . '/config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/gift/format.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/webservice/lib.php');
\core\session\manager::set_user(get_admin());
function say($s) { echo $s, PHP_EOL; }

// 1. Русский язык (нужен интернет)
try {
    $c = new \tool_langimport\controller();
    $c->install_languagepacks('ru');
    get_string_manager()->reset_caches();
    if (!get_string_manager()->translation_exists('ru', false)) throw new Exception('пакет не скачался');
    set_config('lang', 'ru');
    $DB->set_field('user', 'lang', 'ru', ['username' => 'admin']);
    say('OK    русский язык');
} catch (Throwable $e) { say('SKIP  русский язык: ' . $e->getMessage() . ' (поставьте вручную в настройках языка)'); }

// 2. Почта
set_config('smtphosts', $smtp);
set_config('smtpuser', ''); set_config('smtppass', ''); set_config('smtpsecure', '');
set_config('noreplyaddress', 'noreply@example.com');
say("OK    SMTP $smtp");

// 3. Курс
set_config('enablecompletion', 1);
$course = $DB->get_record('course', ['shortname' => 'COURSE1']);
if (!$course) {
    $course = create_course((object)['fullname' => 'Учебный курс', 'shortname' => 'COURSE1',
        'category' => core_course_category::get_default()->id, 'enablecompletion' => 1, 'numsections' => 1]);
}
say("OK    курс COURSE1 (id {$course->id})");

// 4. Пользователи из users.csv (teacher получает роль преподавателя, остальные - слушателя)
$fh = fopen("$files/users.csv", 'r') or exit("Нет файла users.csv\n");
$head = fgetcsv($fh, null, ',', '"', '');
$head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
$manual = enrol_get_plugin('manual');
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
    if (count($row) != count($head)) continue;
    $u = array_combine($head, $row);
    $user = $DB->get_record('user', ['username' => $u['username'], 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        $id = user_create_user((object)['username' => $u['username'], 'password' => $u['password'],
            'firstname' => $u['firstname'], 'lastname' => $u['lastname'], 'email' => $u['email'],
            'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id, 'lang' => $CFG->lang], true, false);
    } else { $id = $user->id; }
    $role = $DB->get_field('role', 'id', ['shortname' => $u['username'] === 'teacher' ? 'editingteacher' : 'student']);
    $manual->enrol_user($instance, $id, $role);
    say("OK    пользователь {$u['username']}");
}

// Общие поля для элемента курса
function base($course, $modname, $name) {
    global $DB;
    return (object)['modulename' => $modname, 'module' => $DB->get_field('modules', 'id', ['name' => $modname]),
        'course' => $course->id, 'section' => 1, 'name' => $name, 'visible' => 1, 'visibleoncoursepage' => 1,
        'cmidnumber' => '', 'groupmode' => 0, 'groupingid' => 0, 'intro' => '',
        'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()]];
}

// 5. Страница с видео
if (!$DB->record_exists('page', ['course' => $course->id, 'name' => 'Лекция (видео)'])) {
    $draft = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_pathname(['contextid' => context_user::instance($USER->id)->id,
        'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
        'filename' => 'lecture.mp4'], "$files/lecture.mp4");
    $m = base($course, 'page', 'Лекция (видео)');
    $m->content = '<video controls width="100%"><source src="@@PLUGINFILE@@/lecture.mp4" type="video/mp4"></video>';
    $m->contentformat = FORMAT_HTML;
    $m->display = 5; $m->printintro = 0; $m->printlastmodified = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionview = 1; $m->completionexpected = 0;
    $info = create_module($m);
    file_save_draft_area_files($draft, context_module::instance($info->coursemodule)->id, 'mod_page', 'content', 0);
}
say('OK    страница с видео');

// Зачёт по реально просмотренному: если модуль WatchProof установлен, видео открывается через него.
if (get_config('local_watchproof', 'version')) {
    $page = $DB->get_record('page', ['course' => $course->id, 'name' => 'Лекция (видео)'], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);
    $link = new moodle_url('/local/watchproof/view.php', ['id' => $cm->id]);
    $DB->set_field('page', 'content', html_writer::link($link, 'Смотреть лекцию с учётом просмотра'), ['id' => $page->id]);
    $DB->set_field('course_modules', 'completion', COMPLETION_TRACKING_NONE, ['id' => $cm->id]);
    rebuild_course_cache($course->id, true);
    say('OK    WatchProof подключён');
}

// 6. Тест из 5 вопросов
if (!$DB->record_exists('quiz', ['course' => $course->id, 'name' => 'Тест по лекции'])) {
    $m = base($course, 'quiz', 'Тест по лекции');
    foreach (['timeopen' => 0, 'timeclose' => 0, 'timelimit' => 0, 'overduehandling' => 'autosubmit', 'graceperiod' => 0,
        'preferredbehaviour' => 'deferredfeedback', 'attempts' => 0, 'attemptonlast' => 0, 'grademethod' => 1,
        'decimalpoints' => 2, 'questiondecimalpoints' => -1, 'questionsperpage' => 1, 'navmethod' => 'free',
        'shuffleanswers' => 1, 'sumgrades' => 0, 'grade' => 10, 'quizpassword' => '', 'subnet' => '',
        'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0, 'showblocks' => 0,
        'completion' => 0] as $k => $v) $m->$k = $v;
    foreach (['attempt', 'correctness', 'marks', 'maxmarks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'] as $f)
        foreach (['during', 'immediately', 'open', 'closed'] as $w) $m->{$f . $w} = 1;
    $info = create_module($m);
    $quiz = $DB->get_record('quiz', ['id' => $info->instance], '*', MUST_EXIST);
    $quiz->cmid = $info->coursemodule;
    $context = context_module::instance($quiz->cmid);
    $gift = make_request_directory() . '/q.gift';
    file_put_contents($gift, "::В1:: Какой контейнер хранит данные платформы? {=postgres ~mailpit ~moodle}\n\n"
        . "::В2:: Mailpit отправляет письма в интернет. {F}\n\n"
        . "::В3:: Какой порт mailpit принимает письма по SMTP? {=1025 ~8025 ~8080}\n\n"
        . "::В4:: Внутри контейнера localhost означает сам контейнер. {T}\n\n"
        . "::В5:: Что пропадёт после команды stop? {=Ничего ~Курсы ~Пользователи}\n");
    $cat = question_get_default_category($context->id, true);
    $f = new qformat_gift();
    $f->setCategory($cat); $f->setContexts([$context]); $f->setCourse($course);
    $f->setFilename($gift); $f->setRealfilename('q.gift');
    $f->setMatchgrades('error'); $f->setCatfromfile(false); $f->setContextfromfile(false);
    $f->set_display_progress(false);
    ob_start();
    $ok = $f->importpreprocess() && $f->importprocess() && $f->importpostprocess();
    ob_end_clean();
    if (!$ok) exit("Не удалось импортировать вопросы\n");
    foreach ($f->questionids as $qid) quiz_add_quiz_question($qid, $quiz);
    \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
}
$qid = $DB->get_field('quiz', 'id', ['course' => $course->id, 'name' => 'Тест по лекции']);
say('OK    тест, вопросов: ' . $DB->count_records('quiz_slots', ['quizid' => $qid]));

// 7. Веб-службы: REST, служба, функция, токен
set_config('enablewebservices', 1);
$protocols = array_filter(explode(',', (string)get_config('core', 'webserviceprotocols')));
set_config('webserviceprotocols', implode(',', array_unique(array_merge($protocols, ['rest']))));
$ws = new webservice();
$service = $DB->get_record('external_services', ['shortname' => 'lms_client']);
if (!$service) {
    $ws->add_external_service((object)['name' => 'LMS client', 'shortname' => 'lms_client', 'enabled' => 1,
        'restrictedusers' => 0, 'downloadfiles' => 0, 'uploadfiles' => 0, 'requiredcapability' => '']);
    $service = $DB->get_record('external_services', ['shortname' => 'lms_client'], '*', MUST_EXIST);
}
if (!$ws->service_function_exists('core_course_get_courses', $service->id))
    $ws->add_external_function_to_service('core_course_get_courses', $service->id);
$token = $DB->get_field('external_tokens', 'token', ['userid' => $USER->id, 'externalserviceid' => $service->id])
    ?: \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $USER->id, context_system::instance());
say('OK    веб-служба');

// 8. Проверочное письмо
$anna = $DB->get_record('user', ['username' => 'anna'], '*', MUST_EXIST);
$sent = email_to_user($anna, core_user::get_noreply_user(), 'Проверка почты', 'Письмо из LearnStand.');
say($sent ? 'OK    письмо отправлено на anna@example.com (смотрите mailpit)' : 'FAIL  письмо не отправлено');
purge_all_caches();
say(PHP_EOL . 'Токен для программы (не публикуйте и не вписывайте в код): ' . $token);
