<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/course_quiz_generator.php');
require_once(__DIR__ . '/classes/irt.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');

use block_aiquizgen\classes\irt;
use block_aiquizgen\classes\pedagogical_engine;

require_login();

$quiz_id = required_param('quiz_id', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', 'start', PARAM_ALPHA);

$quiz = $DB->get_record('block_aiq_course_quiz', array('id' => $quiz_id), '*', MUST_EXIST);
$course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);
$context = context_course::instance($courseid);

require_capability('moodle/course:view', $context);

$PAGE->set_url('/blocks/aiquizgen/take_quiz.php', array('quiz_id' => $quiz_id, 'courseid' => $courseid));
$PAGE->set_context($context);
$PAGE->set_title($quiz->quiz_name . ' - ' . $course->fullname);
$PAGE->set_heading($quiz->quiz_name);

if ($action === 'submit' || $action === 'download') {
    // Process quiz submission
    $responses = optional_param_array('responses', array(), PARAM_INT);
    $start_time = optional_param('start_time', 0, PARAM_INT);
    $time_taken = time() - $start_time;

    $question_ids = json_decode($quiz->question_ids, true);
    $questions = $DB->get_records_list('block_aiq_question', 'id', $question_ids);

    $score = 0;
    $max_score = count($questions);

    $results_html = '<div class=\"quiz-results\"><h3>Quiz Results</h3>';
    $results_html .= '<p><strong>Score:</strong> %d / %d</p>';

    // Calculate score and update IRT
    ob_start();
    foreach ($questions as $question) {
        $user_answer = isset($responses[$question->id]) ? $responses[$question->id] : -1;
        $correct = ($user_answer == $question->correct_option) ? 1 : 0;

        if ($correct) {
            $score++;
        }

        // Log individual question performance (existing logging table)
        $log = new stdClass();
        $log->userid = $USER->id;
        $log->questionid = $question->id;
        $log->correct = $correct;
        $log->response_time = intval($time_taken / max(1, $max_score));
        $log->timestamp = time();
        aiquizgen_insert_unique_record('block_aiq_log', $log);

        // Ensure student record exists
        $student = $DB->get_record('block_aiq_student', array('userid' => $USER->id), '*', IGNORE_MISSING);
        if (!$student) {
            $student = new stdClass();
            $student->userid = $USER->id;
            $student->ability = 0.0;
            $student->lastupdate = time();
            $student->id = aiquizgen_insert_unique_record('block_aiq_student', $student);
        }

        // Update ability with IRT
        $new_ability = irt::update_ability(floatval($student->ability), floatval($question->difficulty), $correct);
        $student->ability = $new_ability;
        $student->lastupdate = time();
        $DB->update_record('block_aiq_student', $student);

        // Update Bloom strengths
        $bloom_data = json_decode($student->bloom_strengths ?? '{}', true);
        $bloom_level = $question->bloom_level;
        if (!isset($bloom_data[$bloom_level])) {
            $bloom_data[$bloom_level] = ['correct' => 0, 'total' => 0];
        }
        $bloom_data[$bloom_level]['total'] += 1;
        if ($correct) { $bloom_data[$bloom_level]['correct'] += 1; }
        $student->bloom_strengths = json_encode($bloom_data);
        $DB->update_record('block_aiq_student', $student);

        // Build result per question
        $options = json_decode($question->options, true);
        $user_text = isset($options[$user_answer]) ? $options[$user_answer] : 'No answer';
        $correct_text = isset($options[$question->correct_option]) ? $options[$question->correct_option] : 'N/A';
        $explanation = $question->explanation ? $question->explanation : 'No explanation provided.';

        echo '<div class=\"result-question\" style=\"border:1px solid #ddd;padding:12px;margin:12px 0;border-radius:6px;\">';
        echo '<h4>Question: ' . format_text($question->questiontext) . '</h4>';
        echo '<p><strong>Your answer:</strong> ' . format_text($user_text) . '</p>';
        echo '<p><strong>Correct answer:</strong> ' . format_text($correct_text) . '</p>';
        echo '<p><strong>Explanation:</strong> ' . format_text($explanation) . '</p>';
        echo '</div>';
    }
    $results_content = ob_get_clean();

    // Store quiz attempt summary in DB (create table if missing)
    $dbman = $DB->get_manager();
    if (!$dbman->table_exists('block_aiq_quiz_attempt')) {
        $table = new xmldb_table('block_aiq_quiz_attempt');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_field('score', XMLDB_TYPE_INTEGER, '5', null, null, null, 0);
        $table->add_field('maxscore', XMLDB_TYPE_INTEGER, '5', null, null, null, 0);
        $table->add_field('timetaken', XMLDB_TYPE_INTEGER, '10', null, null, null, 0);
        $table->add_field('timestamp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, time());
        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $dbman->create_table($table);
    }

    $attempt = new stdClass();
    $attempt->userid = $USER->id;
    $attempt->quizid = $quiz->id;
    $attempt->score = $score;
    $attempt->maxscore = $max_score;
    $attempt->timetaken = $time_taken;
    $attempt->timestamp = time();
    aiquizgen_insert_unique_record('block_aiq_quiz_attempt', $attempt);

    // Prepare download or display
    $summary = sprintf('<p><strong>Score:</strong> %d / %d (%d%%)</p>', $score, $max_score, ($max_score? intval(($score/$max_score)*100):0));
    if ($action === 'download') {
        // Build downloadable HTML file
        $filename = 'quiz_' . $quiz->id . '_' . $USER->id . '_' . time() . '.html';
        $html = '<!doctype html><html><head><meta charset=\"utf-8\"><title>Quiz Results</title></head><body>';
        $html .= '<h2>' . format_text($quiz->quiz_name) . '</h2>';
        $html .= $summary;
        $html .= $results_content;
        $html .= '</body></html>';
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename=\"' . $filename . '\"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . strlen($html));
        echo $html;
        exit;
    } else {
        echo '<div class=\"quiz-summary\">';
        echo $summary;
        echo $results_content;
        // Download form (resend responses to trigger download)
        echo '<form method=\"post\" action=\"' . $PAGE->url . '\">';
        foreach ($responses as $qid => $val) {
            echo '<input type=\"hidden\" name=\"responses[' . intval($qid) . ']\" value=\"' . intval($val) . '\">';
        }
        echo '<input type=\"hidden\" name=\"start_time\" value=\"' . intval($start_time) . '\">';
        echo '<input type=\"hidden\" name=\"action\" value=\"download\">';
        echo '<button class=\"btn btn-secondary\" type=\"submit\">Download quiz results</button>';
        echo '</form>';
        echo '</div>';
    }
    // end submit/download
    return;
}
// Add CSS
echo '<style>
.quiz-interface { max-width: 800px; margin: 0 auto; }
.question-container { background: #f8f9fa; padding: 20px; margin: 20px 0; border-radius: 8px; border-left: 4px solid #007bff; }
.question-text { font-size: 1.1em; margin: 15px 0; font-weight: 500; }
.question-options { margin: 15px 0; }
.form-check { margin: 10px 0; padding: 8px; }
.form-check-input { margin-right: 10px; }
.form-check-label { cursor: pointer; }
.quiz-submit { text-align: center; margin: 30px 0; }
.btn-lg { padding: 12px 30px; font-size: 1.2em; }
</style>';

echo $OUTPUT->footer();
