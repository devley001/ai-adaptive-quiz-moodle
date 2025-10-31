<?php
require_once(__DIR__ . '/../../config.php');
require_login();

$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);

require_login($course);
$context = context_course::instance($courseid);

$PAGE->set_url('/blocks/aiquizgen/student_quiz_interface.php', array('courseid' => $courseid));
$PAGE->set_context($context);
$PAGE->set_title('Available Quizzes');
$PAGE->set_heading('Available Quizzes');

echo $OUTPUT->header();

// Get available quizzes for this course
$quizzes = $DB->get_records_sql("
    SELECT tq.*, u.firstname, u.lastname,
           (SELECT COUNT(*) FROM {aiq_quiz_attempt} qa WHERE qa.quiz_id = tq.id AND qa.userid = ?) as attempt_count
    FROM {aiq_teacher_quiz} tq
    JOIN {user} u ON tq.created_by = u.id
    WHERE tq.courseid = ? AND tq.is_active = 1
    ORDER BY tq.created_at DESC
", array($USER->id, $courseid));

echo '<div class="student-quiz-interface">';
echo '<h3>Available Quizzes for: ' . format_string($course->fullname) . '</h3>';

if (empty($quizzes)) {
    echo '<div class="alert alert-info">No quizzes available yet. Your teacher will create quizzes for you to complete.</div>';
} else {
    foreach ($quizzes as $quiz) {
        $teacher_name = fullname($quiz);
        $due_date = $quiz->due_date ? date('M j, Y g:i A', $quiz->due_date) : 'No due date';
        $is_overdue = $quiz->due_date && $quiz->due_date < time();
        $has_attempted = $quiz->attempt_count > 0;
        
        echo '<div class="quiz-card" data-quiz-id="' . $quiz->id . '">';
        echo '<div class="quiz-header">';
        echo '<h4>' . htmlspecialchars($quiz->quiz_name) . '</h4>';
        echo '<div class="quiz-meta">';
        echo '<span class="course-info"><strong>Section:</strong> ' . htmlspecialchars($quiz->section_name ?: 'General') . '</span>';
        echo '<span class="teacher-info"><strong>Created by:</strong> ' . htmlspecialchars($teacher_name) . '</span>';
        echo '<span class="due-date"><strong>Due:</strong> ' . $due_date . '</span>';
        echo '</div>';
        echo '</div>';
        
        echo '<div class="quiz-description">';
        echo '<p>' . nl2br(htmlspecialchars($quiz->quiz_description)) . '</p>';
        echo '</div>';
        
        echo '<div class="quiz-details">';
        echo '<span class="question-count"><strong>Questions:</strong> ' . $quiz->question_count . '</span>';
        echo '<span class="difficulty"><strong>Difficulty:</strong> ' . ucfirst($quiz->difficulty) . '</span>';
        if ($has_attempted) {
            echo '<span class="attempt-status">✅ Completed</span>';
        } else if ($is_overdue) {
            echo '<span class="overdue-status">⏰ Overdue</span>';
        } else {
            echo '<span class="pending-status">📝 Pending</span>';
        }
        echo '</div>';
        
        echo '<div class="quiz-actions">';
        if (!$has_attempted) {
            echo '<button class="btn btn-primary take-quiz-btn" data-quiz-id="' . $quiz->id . '">Take Quiz</button>';
        } else {
            echo '<button class="btn btn-secondary view-results-btn" data-quiz-id="' . $quiz->id . '">View Results</button>';
        }
        echo '</div>';
        
        echo '</div>';
    }
}

echo '</div>';

echo '<div id="quiz-content" style="display:none;"></div>';

$ajaxurl = new moodle_url('/blocks/aiquizgen/ajax.php');

$PAGE->requires->js(new moodle_url('/blocks/aiquizgen/quiz_interface.js'));
$PAGE->requires->js_init_call('M.block_aiquizgen_student_quiz_interface.init', array(
    'ajaxurl' => $ajaxurl->out(false),
    'courseid' => $courseid,
    'coursename' => format_string($course->fullname)
));

echo '<script>
    // This is a placeholder for the Moodle JS module.
    // The actual logic will be in quiz_interface.js
    M = M || {};
    M.block_aiquizgen_student_quiz_interface = M.block_aiquizgen_student_quiz_interface || {};
    M.block_aiquizgen_student_quiz_interface.init = function(cfg) {
        window.AIQ_CONFIG = cfg; // Make config available globally for quiz_interface.js
        
        document.addEventListener("click", function(e) {
            if (e.target.classList.contains("take-quiz-btn")) {
                const quizId = e.target.dataset.quizId;
                takeQuiz(quizId);
            } else if (e.target.classList.contains("view-results-btn")) {
                const quizId = e.target.dataset.quizId;
                viewResults(quizId);
            }
        });
    };
</script>';

echo '<style>
.student-quiz-interface { max-width: 900px; margin: 0 auto; padding: 20px; }
.quiz-card { background: white; border: 1px solid #ddd; border-radius: 8px; margin: 20px 0; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.quiz-header h4 { margin: 0 0 10px 0; color: #007bff; }
.quiz-meta { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 15px; }
.quiz-meta span { font-size: 0.9em; color: #666; }
.quiz-description { margin: 15px 0; padding: 15px; background: #f8f9fa; border-radius: 5px; }
.quiz-details { display: flex; gap: 20px; margin: 15px 0; }
.quiz-details span { padding: 5px 10px; border-radius: 15px; font-size: 0.85em; }
.question-count, .difficulty { background: #e9ecef; color: #495057; }
.attempt-status { background: #d4edda; color: #155724; }
.pending-status { background: #fff3cd; color: #856404; }
.overdue-status { background: #f8d7da; color: #721c24; }
.quiz-actions { text-align: right; margin-top: 15px; }
.btn { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; margin: 0 5px; }
.btn-primary { background: #007bff; color: white; }
.btn-secondary { background: #6c757d; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-lg { padding: 12px 24px; font-size: 1.1em; }
.alert { padding: 12px 20px; border-radius: 5px; margin: 10px 0; }
.alert-info { background-color: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
.alert-success { background-color: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
.alert-danger { background-color: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
.quiz-taking { max-width: 800px; margin: 0 auto; }
.quiz-header-info { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
.quiz-question { background: white; border: 1px solid #ddd; border-radius: 8px; margin: 20px 0; padding: 20px; }
.question-text p { font-size: 1.1em; font-weight: 500; margin-bottom: 15px; }
.question-options .form-check { margin: 10px 0; padding: 10px; border: 1px solid #e9ecef; border-radius: 5px; cursor: pointer; }
.question-options .form-check:hover { background-color: #f0f8ff; }
.quiz-submit-section { text-align: center; margin: 30px 0; padding: 20px; background: #f8f9fa; border-radius: 8px; }
.submission-notice { text-align: center; font-size: 1.1em; }
.results-actions { text-align: center; margin: 20px 0; }
.detailed-results { margin-top: 30px; }
.result-item { margin: 15px 0; }
.options-review { margin: 10px 0; }
.correct-answer { color: #28a745; font-weight: bold; }
.wrong-answer { color: #dc3545; font-weight: bold; }
.explanation { margin-top: 10px; padding: 10px; background: #e8f4fd; border-left: 4px solid #17a2b8; border-radius: 4px; }
</style>';

echo $OUTPUT->footer();
