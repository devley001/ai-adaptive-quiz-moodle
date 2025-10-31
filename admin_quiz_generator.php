<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/course_quiz_generator.php');

require_login();
require_capability('moodle/site:config', context_system::instance());

$courseid = optional_param('courseid', 0, PARAM_INT);
$action = optional_param('action', 'select', PARAM_ALPHA);

$PAGE->set_url('/blocks/aiquizgen/admin_quiz_generator.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title('AI Quiz Generator - Admin');
$PAGE->set_heading('AI Quiz Generator Administration');

echo $OUTPUT->header();

if ($action === 'generate' && $courseid > 0) {
    // Generate quizzes for all course sections
    $course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);
    $sections = $DB->get_records('course_sections', array('course' => $courseid), 'section');
    
    echo '<h3>Generating Quizzes for: ' . format_string($course->fullname) . '</h3>';
    echo '<div class="generation-progress">';
    
    $generated_count = 0;
    foreach ($sections as $section) {
        if (!empty($section->name) && $section->name !== 'General') {
            // Check if quiz already exists
            $existing = $DB->get_record('block_aiq_course_quiz', 
                array('courseid' => $courseid, 'sectionid' => $section->id, 'is_active' => 1));
            
            if (!$existing) {
                try {
                    $quiz_id = course_quiz_generator::generate_section_quiz($courseid, $section->id, $section->name, 5);
                    echo '<p class="text-success">✓ Generated quiz for: ' . format_string($section->name) . '</p>';
                    $generated_count++;
                } catch (Exception $e) {
                    echo '<p class="text-danger">✗ Failed to generate quiz for: ' . format_string($section->name) . ' - ' . $e->getMessage() . '</p>';
                }
            } else {
                echo '<p class="text-info">- Quiz already exists for: ' . format_string($section->name) . '</p>';
            }
        }
    }
    
    echo '</div>';
    echo '<div class="alert alert-success">Generation complete! Created ' . $generated_count . ' new quizzes.</div>';
    echo '<a href="' . new moodle_url('/blocks/aiquizgen/course_quiz_interface.php', array('courseid' => $courseid)) . '" class="btn btn-primary">View Course Quizzes</a>';
    
} else {
    // Show course selection
    echo '<h3>Select Course for Quiz Generation</h3>';
    echo '<p>This will generate AI-powered quizzes for all sections in the selected course.</p>';
    
    // Get all courses
    $courses = $DB->get_records_sql(
        "SELECT c.id, c.fullname, c.shortname, COUNT(cs.id) as section_count
         FROM {course} c 
         LEFT JOIN {course_sections} cs ON c.id = cs.course AND cs.name IS NOT NULL AND cs.name != 'General'
         WHERE c.id > 1 
         GROUP BY c.id, c.fullname, c.shortname
         HAVING COUNT(cs.id) > 0
         ORDER BY c.fullname"
    );
    
    if (empty($courses)) {
        echo '<div class="alert alert-info">No courses with named sections found.</div>';
    } else {
        echo '<div class="course-selection">';
        echo '<table class="table table-striped">';
        echo '<thead><tr><th>Course</th><th>Sections</th><th>Existing Quizzes</th><th>Action</th></tr></thead>';
        echo '<tbody>';
        
        foreach ($courses as $course) {
            $existing_quizzes = $DB->count_records('block_aiq_course_quiz', 
                array('courseid' => $course->id, 'is_active' => 1));
            
            $generate_url = new moodle_url('/blocks/aiquizgen/admin_quiz_generator.php', 
                array('courseid' => $course->id, 'action' => 'generate'));
            
            echo '<tr>';
            echo '<td><strong>' . format_string($course->fullname) . '</strong><br><small>' . $course->shortname . '</small></td>';
            echo '<td>' . $course->section_count . '</td>';
            echo '<td>' . $existing_quizzes . '</td>';
            echo '<td><a href="' . $generate_url . '" class="btn btn-primary btn-sm">Generate Quizzes</a></td>';
            echo '</tr>';
        }
        
        echo '</tbody></table>';
        echo '</div>';
    }
}

// Add CSS
echo '<style>
.course-selection { margin: 20px 0; }
.generation-progress { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
.btn { display: inline-block; padding: 8px 16px; margin: 5px; text-decoration: none; border-radius: 4px; font-weight: bold; }
.btn-primary { background: #007bff; color: white; }
.btn-sm { padding: 5px 10px; font-size: 0.875rem; }
.text-success { color: #28a745; }
.text-danger { color: #dc3545; }
.text-info { color: #17a2b8; }
.alert { padding: 15px; margin: 20px 0; border-radius: 4px; }
.alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
.alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
</style>';

echo $OUTPUT->footer();
