<?php
defined('MOODLE_INTERNAL') || die();

class block_aiquizgen extends block_base {
    
    public function init() {
        $this->title = get_string('pluginname', 'block_aiquizgen');
    }
    
    public function get_content() {
        global $CFG, $USER, $COURSE, $DB, $PAGE;
        
        if ($this->content !== null) {
            return $this->content;
        }
        
        $this->content = new stdClass;
        $this->content->text = '';
        $this->content->footer = '';
        
        if (!isloggedin() || isguestuser()) {
            $this->content->text = get_string('notloggedin', 'block_aiquizgen');
            return $this->content;
        }
        
        $ability = $this->get_user_ability();
        
        // Get current section info - improved detection
        $current_section = 0;
        $section_name = 'Course Content';
        
        // Try multiple methods to get current section
        if (isset($PAGE->cm) && $PAGE->cm->sectionnum > 0) {
            $current_section = $PAGE->cm->sectionnum;
        } else if (isset($_GET['section']) && $_GET['section'] > 0) {
            $current_section = intval($_GET['section']);
        } else if (strpos($PAGE->url->get_path(), '/course/view.php') !== false) {
            // Check URL parameters for section
            $section_param = optional_param('section', 0, PARAM_INT);
            if ($section_param > 0) {
                $current_section = $section_param;
            }
        }
        
        // Get section name from database
        if ($current_section > 0) {
            $section_record = $DB->get_record('course_sections', ['course' => $COURSE->id, 'section' => $current_section]);
            if ($section_record && !empty($section_record->name)) {
                $section_name = $section_record->name;
            } else {
                $section_name = "Section $current_section";
            }
        }
        
        // Check if user is teacher/admin
        $context = context_course::instance($COURSE->id);
        $is_teacher = has_capability('moodle/course:manageactivities', $context);
        
        if ($is_teacher) {
            // Teacher interface
            $this->content->text = '
            <div class="aiq-container" data-section="' . $current_section . '" data-course="' . $COURSE->id . '">
                <div class="aiq-header">
                    <h4>' . get_string('pluginname', 'block_aiquizgen') . ' - Teacher</h4>
                </div>
                
                <div class="aiq-controls">
                    <div class="aiq-course-info">
                        <p><strong>Course:</strong> ' . format_string($COURSE->fullname) . '</p>
                        <p><strong>Current Section:</strong> ' . htmlspecialchars($section_name) . '</p>
                    </div>
                    
                    <div class="teacher-actions">
                        <a href="' . new moodle_url('/blocks/aiquizgen/teacher_quiz_generator.php', array('courseid' => $COURSE->id)) . '" class="btn btn-primary btn-block">
                            📝 Generate Quiz for Students
                        </a>
                        
                        <a href="' . new moodle_url('/blocks/aiquizgen/educator_dashboard.php', array('courseid' => $COURSE->id)) . '" class="btn btn-info btn-block" style="margin-top: 10px;">
                            📊 Educator Dashboard
                        </a>
                    </div>
                </div>
            </div>';
        } else {
            // Student interface
            $this->content->text = '
            <div class="aiq-container" data-section="' . $current_section . '" data-course="' . $COURSE->id . '">
                <div class="aiq-header">
                    <h4>' . get_string('pluginname', 'block_aiquizgen') . '</h4>
                    <div class="aiq-ability">
                        <small>' . get_string('current_ability', 'block_aiquizgen') . ': <strong>' . number_format($ability, 2) . '</strong></small>
                    </div>
                </div>
                
                <div class="aiq-controls">
                    <div class="aiq-course-info">
                        <p><strong>Course:</strong> ' . format_string($COURSE->fullname) . '</p>
                        <p><strong>Current Section:</strong> ' . htmlspecialchars($section_name) . '</p>
                    </div>
                    
                    <div class="student-actions">
                        <a href="' . new moodle_url('/blocks/aiquizgen/student_quiz_interface.php', array('courseid' => $COURSE->id)) . '" class="btn btn-primary btn-block">
                            📝 Take Available Quizzes
                        </a>
                    </div>
                </div>
            </div>';
        }
        
        return $this->content;
    }
    
    public function applicable_formats() {
        return array('course-view' => true, 'mod' => true);
    }
    
    public function has_config() {
        return false;
    }
    
    private function get_user_ability() {
        global $DB, $USER;
        
        $record = $DB->get_record('aiq_student', array('userid' => $USER->id));
        return $record ? $record->ability : 0.0;
    }
    
    private function get_css() {
        $cssUrl = new moodle_url('/blocks/aiquizgen/styles.css');
        return '<link rel="stylesheet" type="text/css" href="' . $cssUrl . '">' . 
        '<style>
        .aiq-container { max-width: 400px; margin: 0 auto; padding: 15px; background: #f8f9fa; border-radius: 8px; }
        .aiq-header h4 { margin: 0 0 15px 0; color: #007bff; text-align: center; }
        .aiq-ability { text-align: center; margin-bottom: 15px; }
        .aiq-course-info { margin-bottom: 15px; padding: 10px; background: white; border-radius: 5px; }
        .aiq-course-info p { margin: 5px 0; font-size: 0.9em; }
        .teacher-actions, .student-actions { text-align: center; }
        .btn { display: block; width: 100%; padding: 12px; margin: 8px 0; text-decoration: none; border-radius: 5px; font-weight: bold; text-align: center; }
        .btn-primary { background: #007bff; color: white; }
        .btn-info { background: #17a2b8; color: white; }
        .btn:hover { opacity: 0.9; }
        </style>';
    }
}
