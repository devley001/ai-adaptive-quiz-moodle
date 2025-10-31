<?php
/**
 * Enhanced Course Content Analyzer for AI Quiz Generation
 */

defined('MOODLE_INTERNAL') || die();

class course_analyzer {
    
    /**
     * Extract comprehensive course content for question generation
     */
    public static function get_detailed_course_content($courseid) {
        global $DB;
        
        if (empty($courseid) || $courseid <= 1) {
            return "General academic course content for educational assessment.";
        }
        
        try {
            // Get course details
            $course = $DB->get_record('course', array('id' => $courseid), 
                'fullname,summary,category,startdate,enddate');
            
            if (!$course) {
                return "Course content not available.";
            }
            
            $content = "COURSE: " . $course->fullname . "\n\n";
            
            // Add course description
            if (!empty($course->summary)) {
                $content .= "DESCRIPTION:\n" . strip_tags($course->summary) . "\n\n";
            } else {
                // Provide default description based on course name
                if (stripos($course->fullname, 'web development') !== false || stripos($course->fullname, 'full stack') !== false) {
                    $content .= "DESCRIPTION:\nComprehensive bootcamp covering front-end and back-end web development technologies, frameworks, and best practices for building modern web applications.\n\n";
                } else if (stripos($course->fullname, 'ethical hacking') !== false) {
                    $content .= "DESCRIPTION:\nThis course covers ethical hacking methodologies, penetration testing, vulnerability assessment, and cybersecurity fundamentals.\n\n";
                }
            }
            
            // Get course category for subject context
            if ($course->category) {
                $category = $DB->get_record('course_categories', 
                    array('id' => $course->category), 'name,description');
                if ($category) {
                    $content .= "SUBJECT AREA: " . $category->name . "\n";
                    if (!empty($category->description)) {
                        $content .= strip_tags($category->description) . "\n";
                    }
                    $content .= "\n";
                }
            } else {
                // Default subject area based on course name
                if (stripos($course->fullname, 'web development') !== false || stripos($course->fullname, 'full stack') !== false) {
                    $content .= "SUBJECT AREA: Web Development and Programming\n\n";
                } else if (stripos($course->fullname, 'ethical hacking') !== false) {
                    $content .= "SUBJECT AREA: Cybersecurity and Information Security\n\n";
                }
            }
            
            // Get detailed section content
            $sections = $DB->get_records('course_sections', 
                array('course' => $courseid), 'section', 'id,name,summary', 0, 15);
            
            if ($sections) {
                $content .= "COURSE TOPICS AND MODULES:\n";
                $has_sections = false;
                foreach ($sections as $section) {
                    if (!empty($section->name) && $section->name !== 'General') {
                        $content .= "• " . $section->name;
                        if (!empty($section->summary)) {
                            $summary = strip_tags($section->summary);
                            $content .= ": " . substr($summary, 0, 300);
                        }
                        $content .= "\n";
                        $has_sections = true;
                    }
                }
                
                // If no sections found, add default topics based on course name
                if (!$has_sections) {
                    if (stripos($course->fullname, 'web development') !== false || stripos($course->fullname, 'full stack') !== false) {
                        $content .= "• HTML5, CSS3, and Responsive Design\n";
                        $content .= "• JavaScript ES6+ and DOM Manipulation\n";
                        $content .= "• React.js and Component-Based Architecture\n";
                        $content .= "• Node.js and Express.js Backend Development\n";
                        $content .= "• Database Design with SQL and NoSQL\n";
                        $content .= "• RESTful APIs and Web Services\n";
                        $content .= "• Authentication and Authorization\n";
                        $content .= "• Version Control with Git and GitHub\n";
                        $content .= "• Deployment and DevOps Basics\n";
                        $content .= "• Testing and Debugging Techniques\n";
                        $content .= "• Web Security Best Practices\n";
                        $content .= "• Performance Optimization\n";
                    } else if (stripos($course->fullname, 'ethical hacking') !== false) {
                        $content .= "• Introduction to Ethical Hacking and Penetration Testing\n";
                        $content .= "• Reconnaissance and Information Gathering\n";
                        $content .= "• Scanning and Enumeration Techniques\n";
                        $content .= "• Vulnerability Assessment and Analysis\n";
                        $content .= "• System Hacking and Exploitation\n";
                        $content .= "• Web Application Security Testing\n";
                    }
                }
                $content .= "\n";
            }
            
            // Get learning resources and activities
            $resources = self::get_course_resources($courseid);
            if (!empty($resources)) {
                $content .= "LEARNING MATERIALS:\n" . $resources . "\n";
            } else {
                $content .= "LEARNING MATERIALS:\n";
                if (stripos($course->fullname, 'web development') !== false || stripos($course->fullname, 'full stack') !== false) {
                    $content .= "• Modern web development frameworks and libraries\n";
                    $content .= "• Database management systems\n";
                    $content .= "• Development tools and IDEs\n";
                    $content .= "• Version control systems\n";
                    $content .= "• Cloud deployment platforms\n\n";
                } else if (stripos($course->fullname, 'ethical hacking') !== false) {
                    $content .= "• Penetration testing tools and frameworks\n";
                    $content .= "• Vulnerability scanners and assessment tools\n";
                    $content .= "• Network analysis and packet capture tools\n\n";
                }
            }
            
            // Get assignment and quiz topics
            $assessments = self::get_assessment_topics($courseid);
            if (!empty($assessments)) {
                $content .= "ASSESSMENT TOPICS:\n" . $assessments . "\n";
            } else {
                $content .= "ASSESSMENT TOPICS:\n";
                if (stripos($course->fullname, 'web development') !== false || stripos($course->fullname, 'full stack') !== false) {
                    $content .= "• Frontend development projects\n";
                    $content .= "• Backend API development\n";
                    $content .= "• Full-stack application builds\n";
                    $content .= "• Code review and best practices\n\n";
                } else if (stripos($course->fullname, 'ethical hacking') !== false) {
                    $content .= "• Practical penetration testing exercises\n";
                    $content .= "• Vulnerability assessment reports\n";
                    $content .= "• Security analysis case studies\n\n";
                }
            }
            
            return $content;
            
        } catch (Exception $e) {
            return "Course: " . $courseid . " - Academic content for educational assessment.";
        }
    }
    
    /**
     * Extract learning resources from course
     */
    private static function get_course_resources($courseid) {
        global $DB;
        
        try {
            // Get resource modules (files, URLs, pages, books)
            $resources = $DB->get_records_sql(
                "SELECT cm.id, m.name as modname, r.name as title, r.intro
                 FROM {course_modules} cm
                 JOIN {modules} m ON cm.module = m.id
                 LEFT JOIN {resource} r ON cm.instance = r.id AND m.name = 'resource'
                 LEFT JOIN {url} u ON cm.instance = u.id AND m.name = 'url'
                 LEFT JOIN {page} p ON cm.instance = p.id AND m.name = 'page'
                 LEFT JOIN {book} b ON cm.instance = b.id AND m.name = 'book'
                 WHERE cm.course = ? AND cm.visible = 1 
                 AND m.name IN ('resource', 'url', 'page', 'book', 'folder')
                 LIMIT 20",
                array($courseid)
            );
            
            $content = "";
            foreach ($resources as $resource) {
                if (!empty($resource->title)) {
                    $content .= "• " . $resource->title;
                    if (!empty($resource->intro)) {
                        $intro = strip_tags($resource->intro);
                        $content .= ": " . substr($intro, 0, 200);
                    }
                    $content .= "\n";
                }
            }
            
            return $content;
            
        } catch (Exception $e) {
            return "";
        }
    }
    
    /**
     * Extract assessment topics and learning objectives
     */
    private static function get_assessment_topics($courseid) {
        global $DB;
        
        try {
            $content = "";
            
            // Get quiz topics
            $quizzes = $DB->get_records_sql(
                "SELECT q.name, q.intro
                 FROM {course_modules} cm
                 JOIN {modules} m ON cm.module = m.id
                 JOIN {quiz} q ON cm.instance = q.id
                 WHERE cm.course = ? AND m.name = 'quiz' AND cm.visible = 1
                 LIMIT 10",
                array($courseid)
            );
            
            foreach ($quizzes as $quiz) {
                $content .= "• Quiz: " . $quiz->name;
                if (!empty($quiz->intro)) {
                    $intro = strip_tags($quiz->intro);
                    $content .= " - " . substr($intro, 0, 150);
                }
                $content .= "\n";
            }
            
            // Get assignment topics
            $assignments = $DB->get_records_sql(
                "SELECT a.name, a.intro
                 FROM {course_modules} cm
                 JOIN {modules} m ON cm.module = m.id
                 JOIN {assign} a ON cm.instance = a.id
                 WHERE cm.course = ? AND m.name = 'assign' AND cm.visible = 1
                 LIMIT 10",
                array($courseid)
            );
            
            foreach ($assignments as $assignment) {
                $content .= "• Assignment: " . $assignment->name;
                if (!empty($assignment->intro)) {
                    $intro = strip_tags($assignment->intro);
                    $content .= " - " . substr($intro, 0, 150);
                }
                $content .= "\n";
            }
            
            return $content;
            
        } catch (Exception $e) {
            return "";
        }
    }
    
    /**
     * Get course learning objectives and outcomes
     */
    public static function get_learning_objectives($courseid) {
        global $DB;
        
        try {
            // Look for competencies or learning outcomes
            $objectives = $DB->get_records_sql(
                "SELECT co.shortname, co.description
                 FROM {competency_coursecomp} cc
                 JOIN {competency} co ON cc.competencyid = co.id
                 WHERE cc.courseid = ?
                 LIMIT 10",
                array($courseid)
            );
            
            $content = "";
            foreach ($objectives as $objective) {
                $content .= "• " . $objective->shortname;
                if (!empty($objective->description)) {
                    $content .= ": " . strip_tags($objective->description);
                }
                $content .= "\n";
            }
            
            return $content;
            
        } catch (Exception $e) {
            return "";
        }
    }
    
    /**
     * Get section-specific content for targeted question generation
     */
    public static function get_section_content($courseid, $section_id) {
        global $DB;
        
        if (empty($courseid) || $courseid <= 1 || empty($section_id)) {
            return '';
        }
        
        try {
            // Get course info
            $course = $DB->get_record('course', array('id' => $courseid), 'fullname,summary');
            if (!$course) {
                return '';
            }
            
            // Get section details
            $section = $DB->get_record('course_sections', array('id' => $section_id, 'course' => $courseid));
            if (!$section) {
                return '';
            }
            
            $content = "COURSE: " . $course->fullname . "\n\n";
            
            if (!empty($section->name)) {
                $content .= "SECTION: " . $section->name . "\n";
            }
            
            if (!empty($section->summary)) {
                $content .= "SECTION DESCRIPTION: " . strip_tags($section->summary) . "\n\n";
            }
            
            // Get activities and resources in this section
            $activities = $DB->get_records_sql(
                "SELECT cm.id, m.name as modtype, 
                        COALESCE(r.name, u.name, p.name, a.name, q.name, f.name, l.name, b.name) as title,
                        COALESCE(r.intro, u.intro, p.intro, a.intro, q.intro, f.intro, l.intro, b.intro) as description
                 FROM {course_modules} cm
                 JOIN {modules} m ON cm.module = m.id
                 LEFT JOIN {resource} r ON cm.instance = r.id AND m.name = 'resource'
                 LEFT JOIN {url} u ON cm.instance = u.id AND m.name = 'url'
                 LEFT JOIN {page} p ON cm.instance = p.id AND m.name = 'page'
                 LEFT JOIN {assign} a ON cm.instance = a.id AND m.name = 'assign'
                 LEFT JOIN {quiz} q ON cm.instance = q.id AND m.name = 'quiz'
                 LEFT JOIN {forum} f ON cm.instance = f.id AND m.name = 'forum'
                 LEFT JOIN {lesson} l ON cm.instance = l.id AND m.name = 'lesson'
                 LEFT JOIN {book} b ON cm.instance = b.id AND m.name = 'book'
                 WHERE cm.course = ? AND cm.section = ? AND cm.visible = 1
                 ORDER BY cm.id
                 LIMIT 15",
                array($courseid, $section_id)
            );
            
            if ($activities) {
                $content .= "SECTION LEARNING MATERIALS:\n";
                foreach ($activities as $activity) {
                    if (!empty($activity->title)) {
                        $content .= "• " . $activity->title;
                        if (!empty($activity->description)) {
                            $desc = strip_tags($activity->description);
                            $content .= ": " . substr($desc, 0, 150);
                        }
                        $content .= "\n";
                    }
                }
                $content .= "\n";
            }
            
            $content .= "INSTRUCTION: Generate questions specifically about the topics, concepts, and materials covered in this section.\n";
            
            return $content;
            
        } catch (Exception $e) {
            error_log('Course Analyzer: Section content extraction failed: ' . $e->getMessage());
            // Return basic course info as fallback
            if (isset($course)) {
                return "COURSE: " . $course->fullname . "\n\nGeneral course topics and materials.\n";
            }
            return '';
        }
    }
    
    /**
     * Analyze course difficulty level based on content
     */
    public static function estimate_course_level($courseid) {
        global $DB;
        
        try {
            $course = $DB->get_record('course', array('id' => $courseid), 'fullname,summary');
            if (!$course) return 'intermediate';
            
            $text = strtolower($course->fullname . ' ' . $course->summary);
            
            // Basic level indicators
            $basic_keywords = ['introduction', 'basic', 'fundamentals', 'beginner', 'overview', '101'];
            
            // Advanced level indicators  
            $advanced_keywords = ['advanced', 'expert', 'research', 'thesis', 'dissertation', 'graduate', 'phd'];
            
            $basic_count = 0;
            $advanced_count = 0;
            
            foreach ($basic_keywords as $keyword) {
                if (strpos($text, $keyword) !== false) $basic_count++;
            }
            
            foreach ($advanced_keywords as $keyword) {
                if (strpos($text, $keyword) !== false) $advanced_count++;
            }
            
            if ($advanced_count > $basic_count) return 'advanced';
            if ($basic_count > 0) return 'basic';
            
            return 'intermediate';
            
        } catch (Exception $e) {
            return 'intermediate';
        }
    }
}
