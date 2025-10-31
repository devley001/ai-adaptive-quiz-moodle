<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/course_quiz_generator.php');
require_once(__DIR__ . '/classes/irt.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');

use block_aiquizgen\classes\irt;
use block_aiquizgen\classes\pedagogical_engine;

require_login();

$courseid = required_param('courseid', PARAM_INT);
$sectionid = optional_param('sectionid', 0, PARAM_INT);
$section_name = optional_param('section', '', PARAM_TEXT);
$action = optional_param('action', 'view', PARAM_ALPHA);

$course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);
$context = context_course::instance($courseid);
require_capability('moodle/course:view', $context);

$PAGE->set_url('/blocks/aiquizgen/course_quiz_interface.php', array('courseid' => $courseid));
$PAGE->set_context($context);
$PAGE->set_title('AI Adaptive Quizzes - ' . $course->fullname);
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();

if ($action === 'generate' && !empty($section_name)) {
    // Generate new quiz for section
    try {
        $quiz_id = course_quiz_generator::generate_section_quiz($courseid, $sectionid, $section_name, 5);
        echo $OUTPUT->notification('Quiz generated successfully for ' . $section_name, 'success');
    } catch (Exception $e) {
        echo $OUTPUT->notification('Failed to generate quiz: ' . $e->getMessage(), 'error');
    }
}

// Get course sections
$sections = $DB->get_records('course_sections', array('course' => $courseid), 'section');
$available_quizzes = course_quiz_generator::get_course_quizzes($courseid);

echo '<div class="course-quiz-interface">';
echo '<h3>AI Adaptive Quizzes for ' . format_string($course->fullname) . '</h3>';

// Display available quizzes
if (!empty($available_quizzes)) {
    echo '<div class="available-quizzes">';
    echo '<h4>Available Quizzes</h4>';
    echo '<div class="quiz-grid">';
    
    foreach ($available_quizzes as $quiz) {
        $quiz_url = new moodle_url('/blocks/aiquizgen/take_quiz.php', 
            array('quiz_id' => $quiz->id, 'courseid' => $courseid));
        
        echo '<div class="quiz-card">';
        echo '<h5>' . format_string($quiz->quiz_name) . '</h5>';
        echo '<p>Section: ' . format_string($quiz->section_name) . '</p>';
        echo '<p>Created: ' . date('M j, Y', $quiz->created_at) . '</p>';
        echo '<a href="' . $quiz_url . '" class="btn btn-primary">Take Quiz</a>';
        echo '</div>';
    }
    
    echo '</div></div>';
}

// Display course sections for quiz generation
echo '<div class="section-quiz-generator">';
echo '<h4>Generate Quiz for Course Section</h4>';
echo '<div class="sections-grid">';

foreach ($sections as $section) {
    if (!empty($section->name) && $section->name !== 'General') {
        $generate_url = new moodle_url('/blocks/aiquizgen/course_quiz_interface.php', 
            array('courseid' => $courseid, 'sectionid' => $section->id, 
                  'section' => $section->name, 'action' => 'generate'));
        
        // Check if quiz already exists for this section
        $existing_quiz = $DB->get_record('block_aiq_course_quiz', 
            array('courseid' => $courseid, 'sectionid' => $section->id, 'is_active' => 1));
        
        echo '<div class="section-card">';
        echo '<h6>' . format_string($section->name) . '</h6>';
        
        if ($existing_quiz) {
            $quiz_url = new moodle_url('/blocks/aiquizgen/take_quiz.php', 
                array('quiz_id' => $existing_quiz->id, 'courseid' => $courseid));
            echo '<p class="text-success">✓ Quiz Available</p>';
            echo '<a href="' . $quiz_url . '" class="btn btn-success btn-sm">Take Quiz</a>';
        } else {
            echo '<p class="text-muted">No quiz available</p>';
            echo '<a href="' . $generate_url . '" class="btn btn-primary btn-sm">Generate Quiz</a>';
        }
        
        echo '</div>';
    }
}

echo '</div></div>';

// Student progress summary
$student_progress = self::get_student_course_progress($USER->id, $courseid);
if (!empty($student_progress)) {
    echo '<div class="student-progress">';
    echo '<h4>Your Progress</h4>';
    echo '<div class="progress-summary">';
    echo '<p>Quizzes Completed: ' . $student_progress['completed'] . '</p>';
    echo '<p>Average Score: ' . round($student_progress['avg_score'], 1) . '%</p>';
    echo '<p>Current Ability Level: ' . round($student_progress['ability'], 2) . '</p>';
    echo '</div></div>';
}

echo '</div>';

// Add CSS
echo '<style>
.quiz-grid, .sections-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin: 20px 0; }
.quiz-card, .section-card { border: 1px solid #ddd; padding: 15px; border-radius: 8px; background: #f9f9f9; }
.quiz-card h5, .section-card h6 { margin-top: 0; color: #333; }
.progress-summary { background: #e8f4fd; padding: 15px; border-radius: 8px; margin: 10px 0; }
.btn { display: inline-block; padding: 8px 16px; margin: 5px 0; text-decoration: none; border-radius: 4px; }
.btn-primary { background: #007bff; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-sm { padding: 5px 10px; font-size: 0.875rem; }
</style>';

/**
 * Get student progress for course
 */
function get_student_course_progress($userid, $courseid) {
    global $DB;
    
    $attempts = $DB->get_records('block_aiq_quiz_attempt', 
        array('userid' => $userid, 'courseid' => $courseid));
    
    if (empty($attempts)) {
        return null;
    }
    
    $total_score = 0;
    $completed = count($attempts);
    
    foreach ($attempts as $attempt) {
        $total_score += $attempt->percentage;
    }
    
    $student = $DB->get_record('block_aiq_student', 
        array('userid' => $userid, 'courseid' => $courseid));
    
    return array(
        'completed' => $completed,
        'avg_score' => $completed > 0 ? $total_score / $completed : 0,
        'ability' => $student ? $student->ability : 0.0
    );
}

echo $OUTPUT->footer();
