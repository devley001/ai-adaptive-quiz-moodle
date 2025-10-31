<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/course_quiz_generator.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');

use block_aiquizgen\classes\pedagogical_engine;

require_login();

$quiz_id = required_param('quiz_id', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$score = required_param('score', PARAM_INT);
$max_score = required_param('max_score', PARAM_INT);

$quiz = $DB->get_record('block_aiq_course_quiz', array('id' => $quiz_id), '*', MUST_EXIST);
$course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);
$context = context_course::instance($courseid);

require_capability('moodle/course:view', $context);

$PAGE->set_url('/blocks/aiquizgen/quiz_results.php', 
    array('quiz_id' => $quiz_id, 'courseid' => $courseid, 'score' => $score, 'max_score' => $max_score));
$PAGE->set_context($context);
$PAGE->set_title('Quiz Results - ' . $quiz->quiz_name);
$PAGE->set_heading('Quiz Results');

echo $OUTPUT->header();

$percentage = ($max_score > 0) ? round(($score / $max_score) * 100, 1) : 0;

// Get student's updated ability
$student = $DB->get_record('block_aiq_student', 
    array('userid' => $USER->id, 'courseid' => $courseid));
$current_ability = $student ? round($student->ability, 2) : 0.0;

// Performance level
$performance_level = $percentage >= 90 ? 'Excellent! 🌟' : 
                    ($percentage >= 80 ? 'Very Good! 👍' : 
                    ($percentage >= 70 ? 'Good 👌' : 
                    ($percentage >= 60 ? 'Fair 📚' : 'Needs Improvement 📖')));

echo '<div class="quiz-results">';
echo '<div class="results-header">';
echo '<h3>🎉 Quiz Complete!</h3>';
echo '<h4>' . format_string($quiz->quiz_name) . '</h4>';
echo '<p><strong>Section:</strong> ' . format_string($quiz->section_name) . '</p>';
echo '</div>';

echo '<div class="score-summary">';
echo '<div class="score-card">';
echo '<h2>' . $score . '/' . $max_score . '</h2>';
echo '<p class="percentage">' . $percentage . '%</p>';
echo '<p class="performance">' . $performance_level . '</p>';
echo '</div>';
echo '</div>';

echo '<div class="ability-update">';
echo '<h4>Your Learning Progress</h4>';
echo '<p><strong>Current Ability Level:</strong> ' . $current_ability . '</p>';

// Get Bloom's taxonomy performance
if ($student && !empty($student->bloom_strengths)) {
    $bloom_data = json_decode($student->bloom_strengths, true);
    $bloom_labels = [1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'];
    
    echo '<div class="bloom-performance">';
    echo '<h5>Cognitive Skills Performance (Bloom\'s Taxonomy)</h5>';
    echo '<div class="bloom-grid">';
    
    for ($level = 1; $level <= 6; $level++) {
        if (isset($bloom_data[$level]) && $bloom_data[$level]['total'] > 0) {
            $success_rate = round(($bloom_data[$level]['correct'] / $bloom_data[$level]['total']) * 100, 1);
            $level_name = $bloom_labels[$level];
            
            echo '<div class="bloom-item">';
            echo '<h6>' . $level_name . '</h6>';
            echo '<div class="progress-bar">';
            echo '<div class="progress-fill" style="width: ' . $success_rate . '%"></div>';
            echo '</div>';
            echo '<p>' . $success_rate . '% (' . $bloom_data[$level]['correct'] . '/' . $bloom_data[$level]['total'] . ')</p>';
            echo '</div>';
        }
    }
    
    echo '</div></div>';
}

// Personalized feedback
$feedback = pedagogical_engine::generate_feedback(
    $score >= ($max_score * 0.6), 
    3, // Average Bloom level
    0.0, // Average difficulty
    $current_ability,
    'formative'
);

echo '<div class="personalized-feedback">';
echo '<h4>Personalized Feedback</h4>';
echo '<p>' . $feedback . '</p>';
echo '</div>';

echo '</div>';

// Action buttons
echo '<div class="action-buttons">';
echo '<a href="' . new moodle_url('/blocks/aiquizgen/course_quiz_interface.php', array('courseid' => $courseid)) . '" class="btn btn-primary">Back to Quizzes</a>';
echo '<a href="' . new moodle_url('/course/view.php', array('id' => $courseid)) . '" class="btn btn-secondary">Back to Course</a>';

// Suggest next quiz based on performance
if ($percentage < 70) {
    echo '<a href="' . new moodle_url('/blocks/aiquizgen/take_quiz.php', array('quiz_id' => $quiz_id, 'courseid' => $courseid)) . '" class="btn btn-warning">Retake Quiz</a>';
} else {
    // Suggest next section quiz
    $next_section = get_next_section_quiz($courseid, $quiz->sectionid);
    if ($next_section) {
        echo '<a href="' . new moodle_url('/blocks/aiquizgen/course_quiz_interface.php', 
            array('courseid' => $courseid, 'sectionid' => $next_section->id, 'section' => $next_section->name, 'action' => 'generate')) . 
            '" class="btn btn-success">Generate Next Section Quiz</a>';
    }
}

echo '</div>';

// Add CSS
echo '<style>
.quiz-results { max-width: 800px; margin: 0 auto; }
.results-header { text-align: center; margin: 20px 0; }
.score-summary { text-align: center; margin: 30px 0; }
.score-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 15px; display: inline-block; }
.score-card h2 { font-size: 3em; margin: 0; }
.percentage { font-size: 1.5em; margin: 10px 0; }
.performance { font-size: 1.2em; margin: 10px 0; }
.ability-update { background: #f8f9fa; padding: 20px; border-radius: 10px; margin: 20px 0; }
.bloom-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin: 15px 0; }
.bloom-item { background: white; padding: 15px; border-radius: 8px; text-align: center; }
.progress-bar { background: #e9ecef; height: 20px; border-radius: 10px; overflow: hidden; margin: 10px 0; }
.progress-fill { background: linear-gradient(90deg, #28a745, #20c997); height: 100%; transition: width 0.3s ease; }
.personalized-feedback { background: #e8f4fd; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff; }
.action-buttons { text-align: center; margin: 30px 0; }
.btn { display: inline-block; padding: 10px 20px; margin: 5px; text-decoration: none; border-radius: 5px; font-weight: bold; }
.btn-primary { background: #007bff; color: white; }
.btn-secondary { background: #6c757d; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-warning { background: #ffc107; color: #212529; }
</style>';

/**
 * Get next section for quiz generation
 */
function get_next_section_quiz($courseid, $current_sectionid) {
    global $DB;
    
    $sections = $DB->get_records('course_sections', 
        array('course' => $courseid), 'section', 'id,name,section');
    
    $found_current = false;
    foreach ($sections as $section) {
        if ($found_current && !empty($section->name) && $section->name !== 'General') {
            // Check if quiz already exists
            $existing = $DB->get_record('block_aiq_course_quiz', 
                array('courseid' => $courseid, 'sectionid' => $section->id, 'is_active' => 1));
            if (!$existing) {
                return $section;
            }
        }
        if ($section->id == $current_sectionid) {
            $found_current = true;
        }
    }
    
    return null;
}

echo $OUTPUT->footer();
