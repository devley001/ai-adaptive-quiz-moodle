<?php


// --- Added helper: safe single-record fetch with LIMIT 1 to avoid mdb->get_record() duplicates ---
if (!function_exists('aiquizgen_get_single_record')) {
    function aiquizgen_get_single_record($table, $conditions) {
        global $DB;
        if (empty($conditions) || !is_array($conditions)) {
            return null;
        }
        $clauses = array();
        $params = array();
        foreach ($conditions as $k => $v) {
            $placeholder = preg_replace('/[^a-z0-9_]/i', '', $k);
            $clauses[] = $k . ' = :' . $placeholder;
            $params[$placeholder] = $v;
        }
        if (empty($clauses)) {
            return null;
        }
        $sql = "SELECT * FROM {" . $table . "} WHERE " . implode(' AND ', $clauses) . " LIMIT 1";
        return $DB->get_record_sql($sql, $params);
    }
}

// --- Added helper: insert only if questiontext doesn't already exist (prevent duplicate inserts) ---
if (!function_exists('aiquizgen_insert_unique_record')) {
    function aiquizgen_insert_unique_record($table, $record) {
        global $DB;
        $questiontext = null;
        if (is_object($record) && isset($record->questiontext)) {
            $questiontext = $record->questiontext;
        } elseif (is_array($record) && isset($record['questiontext'])) {
            $questiontext = $record['questiontext'];
        }
        if ($questiontext !== null) {
            if (!$DB->record_exists($table, array('questiontext' => $questiontext))) {
                return $DB->insert_record($table, $record);
            } else {
                return false; // already exists
            }
        } else {
            return $DB->insert_record($table, $record);
        }
    }
}
// --- end helpers ---


defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/externallib.php');
require_once(__DIR__ . '/classes/irt.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');
require_once(__DIR__ . '/config_api.php');
require_once(__DIR__ . '/course_analyzer.php');

use block_aiquizgen\classes\irt;
use block_aiquizgen\classes\pedagogical_engine;

// Expose as local_generative_pa_external class name to match services
class local_generative_pa_external extends external_api {

    public static function get_adaptive_question_parameters() {
        return new external_function_parameters(
            array('userid' => new external_value(PARAM_INT, 'User id'),
                  'topic' => new external_value(PARAM_TEXT, 'Topic/Course', VALUE_DEFAULT, ''),
                  'courseid' => new external_value(PARAM_INT, 'Course ID', VALUE_DEFAULT, 0),
                  'section' => new external_value(PARAM_INT, 'Section ID', VALUE_DEFAULT, 0),
                  'count' => new external_value(PARAM_INT, 'Number of questions', VALUE_DEFAULT, 1))
        );
    }

    public static function get_adaptive_question($userid, $topic = '', $courseid = 0, $section = 0, $count = 1) {
        global $DB, $SESSION;
        $params = self::validate_parameters(self::get_adaptive_question_parameters(), array('userid'=>$userid, 'topic'=>$topic, 'courseid'=>$courseid, 'section'=>$section, 'count'=>$count));
        $userid = intval($params['userid']);
        $topic = $params['topic'];
        $courseid = intval($courseid);
        $section = intval($params['section']);
        $count = intval($params['count']);

        // Clear cached questions for this section to force fresh generation
        if ($section > 0) {
            $DB->delete_records('aiq_question', ['sectionid' => $section, 'createdby' => $userid]);
        }

        // Initialize session tracking for current quiz
        if (!isset($SESSION->aiq_current_quiz_questions)) {
            $SESSION->aiq_current_quiz_questions = array();
        }

        $student = aiquizgen_get_single_record('aiq_student', array('userid'=>$userid), '*', IGNORE_MISSING);
        if (!$student) {
            $student = new stdClass();
            $student->userid = $userid;
            $student->ability = 0.0;
            $student->lastupdate = time();
            $student->id = aiquizgen_insert_unique_record('aiq_student', $student);
        }

        // Get recent questions to avoid duplicates
        $recent_questions = $DB->get_records_sql(
            "SELECT questiontext FROM {aiq_question} q 
             LEFT JOIN {aiq_log} l ON q.id = l.questionid AND l.userid = ?
             WHERE (q.createdby = ? OR l.userid = ?) AND q.id > (SELECT COALESCE(MAX(id), 0) - 50 FROM {aiq_question})
             ORDER BY q.id DESC LIMIT 10",
            array($userid, $userid, $userid)
        );
        $used_questions = array_merge(
            array_column($recent_questions, 'questiontext'),
            $SESSION->aiq_current_quiz_questions
        );

        $q = null;
        $attempts = 0;
        $max_attempts = 3;
        
        // Try to generate fresh questions
        while (!$q && $attempts < $max_attempts) {
            $attempts++;
            try {
                $course_content = course_analyzer::get_detailed_course_content($courseid);
                $section_content = '';
                
                if ($section > 0) {
                    $section_content = course_analyzer::get_section_content($courseid, $section);
                    
                    // Get current section name for better context - use SQL with LIMIT to avoid duplicate errors
                    $sql = "SELECT name, summary FROM {course_sections} WHERE course = :courseid AND section = :section LIMIT 1";
                    $section_record = $DB->get_record_sql($sql, array('courseid' => $courseid, 'section' => $section));
                    if ($section_record && !empty($section_record->name)) {
                        $section_content = $section_record->name . "\n" . $section_content;
                    }
                }
                
                if (!empty($section_content) && $courseid > 1) {
                    $q = self::generate_question_via_chatgpt($userid, $student->ability, $section_content, $course_content, $used_questions);
                } else if (!empty($course_content) && $courseid > 1) {
                    $q = self::generate_question_via_chatgpt($userid, $student->ability, $course_content, $course_content, $used_questions);
                }
            } catch (Exception $e) {
                error_log('AI Quiz Gen: Course question generation failed: ' . $e->getMessage());
            }
            
            // Check if question is duplicate
            if ($q && self::is_duplicate_question($q->questiontext, $used_questions)) {
                $q = null;
            }
        }
        
        // Fall back to seeded questions if AI fails
        if (!$q) {
            $q = self::get_seeded_question($userid, $student->ability, $topic, $courseid, $used_questions);
        }
        
        if (!$q) {
            // Last resort - create a basic fallback question
            $q = new stdClass();
            $q->questiontext = 'What is the primary purpose of learning?';
            $q->options = json_encode(['To gain knowledge and skills', 'To pass exams only', 'To memorize facts', 'To compete with others']);
            $q->correct_option = 0;
            $q->explanation = 'Learning helps us gain knowledge and develop skills for personal and professional growth.';
            $q->bloom_level = 2;
            $q->difficulty = 0.0;
            $q->topic = 'general';
            $q->assessment_type = 'diagnostic';
            $q->createdby = 0;
            $q->answer_key = 'To gain knowledge and skills';
        }
        
        // Track this question in current session
        $SESSION->aiq_current_quiz_questions[] = $q->questiontext;
        
        // Only insert if not already in DB - check for duplicates first
        if (!isset($q->id)) {
            $existing = $DB->get_record_sql(
                "SELECT id FROM {aiq_question} WHERE questiontext = :questiontext LIMIT 1",
                array('questiontext' => $q->questiontext)
            );
            if ($existing) {
                $q->id = $existing->id;
            } else {
                $q->id = aiquizgen_insert_unique_record('aiq_question', $q);
            }
        }

        $response = array(
            'id'=>intval($q->id),
            'questiontext'=>$q->questiontext,
            'bloom_level'=>intval($q->bloom_level),
            'difficulty'=>floatval($q->difficulty)
        );
        
        if (!empty($q->options)) {
            $response['options'] = json_decode($q->options, true);
            $response['correct_option'] = intval($q->correct_option);
        }
        if (!empty($q->answer_key)) {
            $response['answer_key'] = $q->answer_key;
        }
        if (!empty($q->explanation)) {
            $response['explanation'] = $q->explanation;
        }
        
        return $response;
    }

    public static function get_multiple_questions($userid, $topic = '', $courseid = 0, $section = 0, $count = 10, $quiz_description = '') {
        global $DB, $SESSION;
        
        $userid = intval($userid);
        $courseid = intval($courseid);
        $section = intval($section);
        $count = intval($count);
        
        // Get student ability
        $student = aiquizgen_get_single_record('aiq_student', array('userid'=>$userid), '*', IGNORE_MISSING);
        if (!$student) {
            $student = new stdClass();
            $student->userid = $userid;
            $student->ability = 0.0;
            $student->lastupdate = time();
            $student->id = aiquizgen_insert_unique_record('aiq_student', $student);
        }
        
        // Get section content for better context
        $section_content = '';
        if ($section > 0) {
            // Get section by section number, not ID - use SQL with LIMIT to avoid duplicate errors
            $sql = "SELECT name, summary FROM {course_sections} WHERE course = :courseid AND section = :section LIMIT 1";
            $section_record = $DB->get_record_sql($sql, array('courseid' => $courseid, 'section' => $section));
            if ($section_record) {
                $section_content = $section_record->name;
                if (!empty($section_record->summary)) {
                    $section_content .= ': ' . strip_tags($section_record->summary);
                }
            }
        }
        
        // Use section content if available, otherwise use topic
        $content_focus = !empty($section_content) ? $section_content : $topic;
        
        // Add quiz description to content focus if provided
        if (!empty($quiz_description)) {
            $content_focus .= "\n\nQuiz Description: " . $quiz_description;
        }
        
        $questions = [];
        $apikey = 'YOUR_API_KEY_HERE';
        
        if (!empty($apikey)) {
            try {
                $course_content = course_analyzer::get_detailed_course_content($courseid);
                $questions = self::generate_multiple_questions_via_chatgpt($userid, $student->ability, $content_focus, $course_content, $count, $quiz_description);
            } catch (Exception $e) {
                error_log('AI Quiz Gen: Multiple questions generation failed: ' . $e->getMessage());
            }
        }
        
        // Fallback to seeded questions if AI fails
        if (empty($questions)) {
            $questions = self::get_multiple_seeded_questions($userid, $student->ability, $content_focus, $courseid, $count);
        }
        
        // Format questions for response
        $formatted_questions = [];
        foreach ($questions as $q) {
            // Store question in database - check for duplicates first
            if (!isset($q->id)) {
                $existing = $DB->get_record_sql(
                    "SELECT id FROM {aiq_question} WHERE questiontext = :questiontext LIMIT 1",
                    array('questiontext' => $q->questiontext)
                );
                if ($existing) {
                    $q->id = $existing->id;
                } else {
                    $q->id = aiquizgen_insert_unique_record('aiq_question', $q);
                }
            }
            
            $formatted_questions[] = [
                'id' => intval($q->id),
                'questiontext' => $q->questiontext,
                'options' => json_decode($q->options, true),
                'correct_option' => intval($q->correct_option),
                'explanation' => $q->explanation ?? '',
                'bloom_level' => intval($q->bloom_level),
                'difficulty' => floatval($q->difficulty)
            ];
        }
        
        return ['questions' => $formatted_questions];
    }
    
    private static function get_multiple_seeded_questions($userid, $ability, $topic, $courseid, $count) {
        // Determine question type based on topic
        $topic_lower = strtolower($topic);
        
        if (strpos($topic_lower, 'database') !== false || strpos($topic_lower, 'mongodb') !== false || strpos($topic_lower, 'mysql') !== false) {
            $questions_data = self::get_database_seeded_questions();
        } elseif (strpos($topic_lower, 'html') !== false || strpos($topic_lower, 'css') !== false || strpos($topic_lower, 'frontend') !== false) {
            $questions_data = self::get_html_css_seeded_questions();
        } elseif (strpos($topic_lower, 'javascript') !== false || strpos($topic_lower, 'js') !== false) {
            $questions_data = self::get_javascript_seeded_questions();
        } elseif (strpos($topic_lower, 'react') !== false) {
            $questions_data = self::get_react_seeded_questions();
        } else {
            $questions_data = self::get_web_development_questions();
        }
        
        // Convert to objects and repeat questions if needed to reach count
        $questions = [];
        $questions_needed = $count;
        
        while ($questions_needed > 0 && !empty($questions_data)) {
            $batch_size = min($questions_needed, count($questions_data));
            $selected_questions = array_slice($questions_data, 0, $batch_size);
            
            foreach ($selected_questions as $q_data) {
                $q = new stdClass();
                $q->questiontext = $q_data['questiontext'];
                $q->options = $q_data['options'];
                $q->correct_option = $q_data['correct_option'];
                $q->explanation = $q_data['explanation'];
                $q->topic = $q_data['topic'];
                $q->bloom_level = $q_data['bloom_level'];
                $q->difficulty = $q_data['difficulty'];
                $q->assessment_type = 'formative';
                $q->createdby = $userid;
                $q->answer_key = json_decode($q_data['options'])[$q_data['correct_option']];
                
                $questions[] = $q;
                $questions_needed--;
                
                if ($questions_needed <= 0) break;
            }
        }
        
        return $questions;
    }
    
    private static function get_html_css_seeded_questions() {
        return [
            [
                'questiontext' => 'Which HTML5 element is used for the main content of a document?',
                'options' => json_encode(['<main>', '<content>', '<article>', '<section>']),
                'correct_option' => 0,
                'explanation' => 'The <main> element represents the main content of the document body, excluding headers, footers, and sidebars.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What CSS property is used to create flexible layouts?',
                'options' => json_encode(['display: flex', 'layout: flex', 'flex: true', 'flexible: yes']),
                'correct_option' => 0,
                'explanation' => 'The display: flex property creates a flexible container that can arrange its children in flexible ways.',
                'topic' => 'html_css',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which CSS property controls the text color of an element?',
                'options' => json_encode(['color', 'text-color', 'font-color', 'background-color']),
                'correct_option' => 0,
                'explanation' => 'The color property in CSS is used to set the color of text content.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What does the CSS box model consist of?',
                'options' => json_encode(['Content, padding, border, margin', 'Width, height, color', 'Text, images, links', 'HTML, CSS, JavaScript']),
                'correct_option' => 0,
                'explanation' => 'The CSS box model consists of content, padding, border, and margin areas that surround every HTML element.',
                'topic' => 'html_css',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which HTML attribute is used to provide alternative text for images?',
                'options' => json_encode(['alt', 'title', 'description', 'text']),
                'correct_option' => 0,
                'explanation' => 'The alt attribute provides alternative text for images, which is important for accessibility and SEO.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is the purpose of CSS Grid?',
                'options' => json_encode(['Create two-dimensional layouts', 'Style text only', 'Add animations', 'Handle JavaScript events']),
                'correct_option' => 0,
                'explanation' => 'CSS Grid is a powerful layout system that allows you to create complex two-dimensional layouts with rows and columns.',
                'topic' => 'html_css',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which HTML element is used to create a hyperlink?',
                'options' => json_encode(['<a>', '<link>', '<href>', '<url>']),
                'correct_option' => 0,
                'explanation' => 'The <a> (anchor) element is used to create hyperlinks to other pages, files, or locations.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What CSS property is used to make text bold?',
                'options' => json_encode(['font-weight', 'text-weight', 'font-style', 'text-decoration']),
                'correct_option' => 0,
                'explanation' => 'The font-weight property controls the thickness of text, with values like bold, normal, or numeric values.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'Which CSS selector targets elements with a specific class?',
                'options' => json_encode(['.classname', '#classname', 'classname', '*classname']),
                'correct_option' => 0,
                'explanation' => 'The dot (.) selector is used to target elements with a specific class attribute.',
                'topic' => 'html_css',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is the difference between margin and padding in CSS?',
                'options' => json_encode(['Margin is outside the element, padding is inside', 'Margin is inside the element, padding is outside', 'They are the same thing', 'Margin affects text, padding affects borders']),
                'correct_option' => 0,
                'explanation' => 'Margin creates space outside an element\'s border, while padding creates space inside the element between the content and border.',
                'topic' => 'html_css',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ]
        ];
    }
    
    private static function get_javascript_seeded_questions() {
        return [
            [
                'questiontext' => 'What is the difference between let and var in JavaScript?',
                'options' => json_encode(['let has block scope, var has function scope', 'let is faster than var', 'var is newer than let', 'There is no difference']),
                'correct_option' => 0,
                'explanation' => 'let has block scope and cannot be redeclared in the same scope, while var has function scope and can be redeclared.',
                'topic' => 'javascript',
                'bloom_level' => 3,
                'difficulty' => 0.5
            ],
            [
                'questiontext' => 'Which method is used to add an element to the end of an array?',
                'options' => json_encode(['push()', 'pop()', 'shift()', 'unshift()']),
                'correct_option' => 0,
                'explanation' => 'The push() method adds one or more elements to the end of an array and returns the new length.',
                'topic' => 'javascript',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What does the === operator do in JavaScript?',
                'options' => json_encode(['Strict equality comparison', 'Assignment', 'Loose equality comparison', 'Not equal comparison']),
                'correct_option' => 0,
                'explanation' => 'The === operator performs strict equality comparison, checking both value and type without type coercion.',
                'topic' => 'javascript',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which JavaScript method is used to select an element by its ID?',
                'options' => json_encode(['getElementById()', 'querySelector()', 'getElementsByClassName()', 'getElementsByTagName()']),
                'correct_option' => 0,
                'explanation' => 'getElementById() is the most direct method to select an element by its ID attribute.',
                'topic' => 'javascript',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is a callback function in JavaScript?',
                'options' => json_encode(['A function passed as an argument to another function', 'A function that calls itself', 'A function that returns a value', 'A function with no parameters']),
                'correct_option' => 0,
                'explanation' => 'A callback function is a function that is passed as an argument to another function and is executed at a later time.',
                'topic' => 'javascript',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ]
        ];
    }
    
    private static function get_react_seeded_questions() {
        return [
            [
                'questiontext' => 'What is JSX in React?',
                'options' => json_encode(['JavaScript XML syntax extension', 'Java Syntax Extension', 'JSON XML', 'JavaScript Extension']),
                'correct_option' => 0,
                'explanation' => 'JSX is a syntax extension for JavaScript that allows writing HTML-like code in React components.',
                'topic' => 'react',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'What are props in React?',
                'options' => json_encode(['Properties passed to components', 'Component state variables', 'CSS styling properties', 'HTML attributes']),
                'correct_option' => 0,
                'explanation' => 'Props (properties) are read-only data passed from parent components to child components in React.',
                'topic' => 'react',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which hook is used to manage state in functional components?',
                'options' => json_encode(['useState', 'useEffect', 'useContext', 'useReducer']),
                'correct_option' => 0,
                'explanation' => 'useState is the React hook used to add state management to functional components.',
                'topic' => 'react',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is the purpose of useEffect hook?',
                'options' => json_encode(['Handle side effects and lifecycle events', 'Manage component state', 'Create new components', 'Style components']),
                'correct_option' => 0,
                'explanation' => 'useEffect is used to perform side effects like API calls, subscriptions, and cleanup in functional components.',
                'topic' => 'react',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'What is a React component?',
                'options' => json_encode(['A reusable piece of UI', 'A CSS stylesheet', 'A JavaScript variable', 'An HTML element']),
                'correct_option' => 0,
                'explanation' => 'A React component is a reusable piece of UI that can accept props and return JSX elements.',
                'topic' => 'react',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ]
        ];
    }
    
    private static function get_database_seeded_questions() {
        return [
            [
                'questiontext' => 'What does SQL stand for?',
                'options' => json_encode(['Structured Query Language', 'Simple Query Language', 'Standard Query Language', 'System Query Language']),
                'correct_option' => 0,
                'explanation' => 'SQL stands for Structured Query Language, used for managing and querying relational databases.',
                'topic' => 'database',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'Which of the following is a NoSQL database?',
                'options' => json_encode(['MongoDB', 'MySQL', 'PostgreSQL', 'SQLite']),
                'correct_option' => 0,
                'explanation' => 'MongoDB is a NoSQL document database, while MySQL, PostgreSQL, and SQLite are relational databases.',
                'topic' => 'database',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'What is the primary key in a database table?',
                'options' => json_encode(['A unique identifier for each record', 'The first column in a table', 'A foreign key reference', 'An index for faster queries']),
                'correct_option' => 0,
                'explanation' => 'A primary key is a unique identifier for each record in a database table, ensuring no duplicate rows.',
                'topic' => 'database',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which MongoDB operation is used to insert a new document?',
                'options' => json_encode(['insertOne()', 'addDocument()', 'createRecord()', 'newDocument()']),
                'correct_option' => 0,
                'explanation' => 'insertOne() is the MongoDB method used to insert a single document into a collection.',
                'topic' => 'database',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is database normalization?',
                'options' => json_encode(['Organizing data to reduce redundancy', 'Making database faster', 'Adding more tables', 'Backing up data']),
                'correct_option' => 0,
                'explanation' => 'Database normalization is the process of organizing data to minimize redundancy and dependency.',
                'topic' => 'database',
                'bloom_level' => 3,
                'difficulty' => 0.5
            ],
            [
                'questiontext' => 'Which SQL command is used to retrieve data from a database?',
                'options' => json_encode(['SELECT', 'GET', 'RETRIEVE', 'FETCH']),
                'correct_option' => 0,
                'explanation' => 'SELECT is the SQL command used to query and retrieve data from database tables.',
                'topic' => 'database',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is a foreign key in database design?',
                'options' => json_encode(['A field that links to the primary key of another table', 'The main identifier of a table', 'An encrypted key for security', 'A backup key for recovery']),
                'correct_option' => 0,
                'explanation' => 'A foreign key is a field that creates a link between two tables by referencing the primary key of another table.',
                'topic' => 'database',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which of the following is NOT a CRUD operation?',
                'options' => json_encode(['SEARCH', 'CREATE', 'READ', 'UPDATE']),
                'correct_option' => 0,
                'explanation' => 'CRUD stands for Create, Read, Update, Delete. SEARCH is not one of the basic CRUD operations.',
                'topic' => 'database',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'What is the difference between SQL and NoSQL databases?',
                'options' => json_encode(['SQL uses structured tables, NoSQL uses flexible documents', 'SQL is newer than NoSQL', 'NoSQL is faster than SQL', 'SQL is only for small databases']),
                'correct_option' => 0,
                'explanation' => 'SQL databases use structured tables with predefined schemas, while NoSQL databases use flexible document structures.',
                'topic' => 'database',
                'bloom_level' => 3,
                'difficulty' => 0.5
            ],
            [
                'questiontext' => 'Which MongoDB method is used to find documents in a collection?',
                'options' => json_encode(['find()', 'search()', 'get()', 'select()']),
                'correct_option' => 0,
                'explanation' => 'find() is the MongoDB method used to query and retrieve documents from a collection.',
                'topic' => 'database',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ]
        ];
    }

    public static function get_adaptive_question_returns() {
        return new external_single_structure(array(
            'id' => new external_value(PARAM_INT, 'question id'),
            'questiontext' => new external_value(PARAM_RAW, 'question text'),
            'bloom_level' => new external_value(PARAM_INT, 'bloom level'),
            'difficulty' => new external_value(PARAM_FLOAT, 'difficulty value'),
            'options' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'option text'), 'answer options', VALUE_OPTIONAL
            ),
            'correct_option' => new external_value(PARAM_INT, 'correct option index', VALUE_OPTIONAL),
            'answer_key' => new external_value(PARAM_TEXT, 'answer key for open questions', VALUE_OPTIONAL),
            'explanation' => new external_value(PARAM_TEXT, 'explanation', VALUE_OPTIONAL)
        ));
    }

    public static function record_performance_parameters() {
        return new external_function_parameters(
            array('userid' => new external_value(PARAM_INT, 'User id'),
                  'questionid' => new external_value(PARAM_INT, 'Question id'),
                  'correct' => new external_value(PARAM_INT, '1 or 0'),
                  'response_time' => new external_value(PARAM_INT, 'Response time in seconds', VALUE_DEFAULT, 0))
        );
    }

    public static function record_performance($userid, $questionid, $correct, $response_time = 0) {
        global $DB;
        $params = self::validate_parameters(self::record_performance_parameters(), array('userid'=>$userid,'questionid'=>$questionid,'correct'=>$correct,'response_time'=>$response_time));
        $userid = intval($params['userid']);
        $questionid = intval($params['questionid']);
        $correct = intval($params['correct']) ? 1 : 0;
        $response_time = intval($params['response_time']);

        $log = new stdClass();
        $log->userid = $userid;
        $log->questionid = $questionid;
        $log->correct = $correct;
        $log->response_time = $response_time;
        $log->timestamp = time();
        aiquizgen_insert_unique_record('aiq_log', $log);

        $student = aiquizgen_get_single_record('aiq_student', array('userid'=>$userid), '*', IGNORE_MISSING);
        if (!$student) {
            $student = new stdClass();
            $student->userid = $userid;
            $student->ability = 0.0;
            $student->lastupdate = time();
            $student->id = aiquizgen_insert_unique_record('aiq_student', $student);
        }

        $question = aiquizgen_get_single_record('aiq_question', array('id'=>$questionid), '*', IGNORE_MISSING);
        if (!$question) {
            return false;
        }
        $newability = irt::update_ability(floatval($student->ability), floatval($question->difficulty), $correct, 0.25);
        $student->ability = $newability;
        $student->lastupdate = time();
        $DB->update_record('aiq_student', $student);
        return true;
    }

    public static function get_student_analytics() {
        global $DB;
        
        // Check if tables exist
        if (!$DB->get_manager()->table_exists('aiq_student') || 
            !$DB->get_manager()->table_exists('aiq_log') || 
            !$DB->get_manager()->table_exists('aiq_question')) {
            return '<div class="alert alert-info">Database tables not found. Please complete a quiz first to initialize the system.</div>';
        }
        
        try {
            $students = $DB->get_records_sql(
                "SELECT s.*, u.firstname, u.lastname, 
                        COUNT(l.id) as attempts, 
                        AVG(CAST(l.correct AS FLOAT)) as success_rate,
                        AVG(q.bloom_level) as avg_bloom_level,
                        AVG(l.response_time) as avg_response_time
                 FROM {aiq_student} s 
                 JOIN {user} u ON s.userid = u.id 
                 LEFT JOIN {aiq_log} l ON s.userid = l.userid 
                 LEFT JOIN {aiq_question} q ON l.questionid = q.id
                 GROUP BY s.id, u.firstname, u.lastname
                 ORDER BY s.ability DESC"
            );
        } catch (Exception $e) {
            return '<div class="alert alert-warning">Analytics temporarily unavailable. Error: ' . $e->getMessage() . '</div>';
        }
        
        // Get Bloom's taxonomy performance
        try {
            $bloom_performance = $DB->get_records_sql(
                "SELECT q.bloom_level, 
                        COUNT(*) as total_questions,
                        AVG(CAST(l.correct AS FLOAT)) as success_rate
                 FROM {aiq_log} l
                 JOIN {aiq_question} q ON l.questionid = q.id
                 GROUP BY q.bloom_level
                 ORDER BY q.bloom_level"
            );
        } catch (Exception $e) {
            $bloom_performance = array();
        }
        
        $html = '<div class="aiq-analytics-panel">';
        $html .= '<h6>Student Performance Overview</h6>';
        $html .= '<table class="table table-striped">';
        $html .= '<thead><tr><th>Student</th><th>Ability Level</th><th>Attempts</th><th>Success Rate</th><th>Avg Bloom Level</th><th>Avg Response Time</th><th>Progress Trend</th></tr></thead>';
        $html .= '<tbody>';
        
        if (empty($students)) {
            $html .= '<tr><td colspan="7">No quiz data available yet. Complete some quizzes to see analytics.</td></tr>';
        } else {
            foreach ($students as $student) {
                $trend = self::get_progress_trend($student->userid);
                $success_rate = round(($student->success_rate ?? 0) * 100, 1);
                $avg_bloom = round($student->avg_bloom_level ?? 0, 1);
                $avg_time = round($student->avg_response_time ?? 0);
                
                $html .= '<tr>';
                $html .= '<td>' . fullname($student) . '</td>';
                $html .= '<td><span class="badge badge-info">' . round($student->ability, 2) . '</span></td>';
                $html .= '<td>' . ($student->attempts ?? 0) . '</td>';
                $html .= '<td>' . $success_rate . '%</td>';
                $html .= '<td>' . $avg_bloom . '</td>';
                $html .= '<td>' . $avg_time . 's</td>';
                $html .= '<td>' . $trend . '</td>';
                $html .= '</tr>';
            }
        }
        
        $html .= '</tbody></table>';
        
        // Add Bloom's taxonomy performance
        $html .= '<h6>Performance by Cognitive Level (Bloom\'s Taxonomy)</h6>';
        $html .= '<table class="table table-bordered">';
        $html .= '<thead><tr><th>Bloom Level</th><th>Cognitive Level</th><th>Total Questions</th><th>Success Rate</th></tr></thead>';
        $html .= '<tbody>';
        
        $bloom_labels = [1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'];
        
        if (empty($bloom_performance)) {
            $html .= '<tr><td colspan="4">No Bloom\'s taxonomy data available yet.</td></tr>';
        } else {
            foreach ($bloom_performance as $bloom) {
                $level_name = $bloom_labels[$bloom->bloom_level] ?? 'Unknown';
                $success_rate = round($bloom->success_rate * 100, 1);
                
                $html .= '<tr>';
                $html .= '<td>' . $bloom->bloom_level . '</td>';
                $html .= '<td>' . $level_name . '</td>';
                $html .= '<td>' . $bloom->total_questions . '</td>';
                $html .= '<td>' . $success_rate . '%</td>';
                $html .= '</tr>';
            }
        }
        
        $html .= '</tbody></table></div>';
        return $html;
    }
    

    private static function get_progress_trend($userid) {
        global $DB;
        
        try {
            $recent_logs = $DB->get_records_sql(
                "SELECT correct FROM {aiq_log} 
                 WHERE userid = ? 
                 ORDER BY timestamp DESC 
                 LIMIT 5", 
                array($userid)
            );
        } catch (Exception $e) {
            return '📊 No data';
        }
        
        if (count($recent_logs) < 3) return '📊 Insufficient data';
        
        $correct_count = 0;
        foreach ($recent_logs as $log) {
            if ($log->correct) $correct_count++;
        }
        
        $rate = $correct_count / count($recent_logs);
        if ($rate >= 0.8) return '📈 Improving';
        if ($rate >= 0.4) return '📊 Stable';
        return '📉 Needs attention';
    }

    private static function extract_course_content($courseid, $topic) {
        global $DB;
        
        // Cache course content for faster access
        static $course_cache = array();
        $cache_key = $courseid . '_' . $topic;
        
        if (isset($course_cache[$cache_key])) {
            return $course_cache[$cache_key];
        }
        
        if (empty($courseid) || $courseid <= 1) {
            $content = "General academic content for " . ($topic ?: 'various subjects');
            $course_cache[$cache_key] = $content;
            return $content;
        }
        
        try {
            // Get basic course info only
            $course = aiquizgen_get_single_record('course', array('id' => $courseid), 'fullname,summary');
            if (!$course) {
                $content = "General academic content";
                $course_cache[$cache_key] = $content;
                return $content;
            }
            
            $content = "Course: " . $course->fullname . "\n";
            if (!empty($course->summary)) {
                $content .= "Description: " . substr(strip_tags($course->summary), 0, 200) . "\n";
            }
            
            // Get only section names for faster processing
            $sections = $DB->get_records('course_sections', 
                array('course' => $courseid), 'section', 'name,summary', 0, 5);
            
            if ($sections) {
                $content .= "Topics: ";
                $topics = array();
                foreach ($sections as $section) {
                    if (!empty($section->name)) {
                        $topics[] = $section->name;
                    }
                }
                $content .= implode(', ', array_slice($topics, 0, 5)) . "\n";
            }
            
            $course_cache[$cache_key] = $content;
            return $content;
            
        } catch (Exception $e) {
            $content = "General academic content";
            $course_cache[$cache_key] = $content;
            return $content;
        }
    }
    
    protected static function generate_question_via_chatgpt($userid, $ability, $topic = '', $course_content = '', $used_questions = array()) {
        global $DB;
        
        $apikey = 'YOUR_API_KEY_HERE';
        
        if (empty($apikey)) {
            throw new moodle_exception('noapikey', 'aiquizgen', '', 'OpenAI API key not configured');
        }

        $bloom_level = pedagogical_engine::determine_target_bloom_level($ability);
        $assessment_type = ($bloom_level <= 3 && $ability < 0) ? 'diagnostic' : 'formative';
        
        $difficulty_desc = $ability < -0.5 ? 'basic/introductory' : ($ability > 0.5 ? 'challenging/advanced' : 'moderate');
        
        $course_name = '';
        if (preg_match('/COURSE: (.+?)\n/', $course_content, $matches)) {
            $course_name = trim($matches[1]);
        }
        
        $uniqueness_note = '';
        if (!empty($used_questions)) {
            $uniqueness_note = "\n\nCRITICAL: Create a COMPLETELY UNIQUE question. AVOID these existing questions:\n";
            foreach (array_slice($used_questions, 0, 8) as $existing) {
                $uniqueness_note .= "- " . substr($existing, 0, 100) . "...\n";
            }
            $uniqueness_note .= "\nMake sure your question is DIFFERENT in topic, wording, and focus.\n";
        }
        
        $question_types = [
            'definition' => 'Ask about definitions, meanings, or basic concepts',
            'application' => 'Ask how to apply concepts in practical scenarios', 
            'comparison' => 'Ask to compare different concepts or approaches',
            'analysis' => 'Ask to analyze or break down complex topics',
            'evaluation' => 'Ask to evaluate or judge the effectiveness of something',
            'process' => 'Ask about steps, procedures, or methodologies',
            'tools' => 'Ask about specific tools, software, or techniques',
            'scenario' => 'Present a scenario and ask for the best approach'
        ];
        $random_type = array_rand($question_types);
        $type_instruction = $question_types[$random_type];
        
        $variety_seed = time() + rand(1, 1000);
        $unique_id = uniqid('q_', true);
        $timestamp = date('Y-m-d H:i:s');
        
        $prompt = "Generate 1 unique and non-repetitive quiz question for the course: {$course_name}\n\n"
                . "SPECIFIC SECTION CONTENT:\n{$topic}\n\n"
                . "FULL COURSE CONTEXT:\n{$course_content}\n\n"
                . "QUESTION TYPE: {$type_instruction}\n\n"
                . "STRICT REQUIREMENTS:\n"
                . "- Question MUST be directly related to the CURRENT SECTION content shown above\n"
                . "- Focus specifically on the section topics and materials listed\n"
                . "- Use concepts and materials from the current section\n"
                . "- Ensure question is relevant to '{$course_name}' course\n"
                . "- Difficulty level: {$difficulty_desc}\n"
                . "- Cognitive level: {$bloom_level} (Bloom's taxonomy)\n"
                . "- Provide 4 realistic answer options with only one correct\n"
                . "- Include detailed explanation\n"
                . "- Add variation and avoid repeating previous ones\n"
                . "- Reference ID: {$unique_id} | Timestamp: {$timestamp}\n"
                . $uniqueness_note
                . "\nReturn ONLY valid JSON: {\"questiontext\":\"\",\"options\":[\"\",\"\",\"\",\"\"],\"correct_option\":0,\"explanation\":\"\"}";

        $data = [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => 'You are an expert educator. Create diverse, unique quiz questions that are strictly based on the specific course content provided. Ensure each question is different from previous ones. Never repeat the same question patterns or content.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'max_tokens' => 600,
            'temperature' => 0.8  // Increased for more variety
        ];
        
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apikey
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $res = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpcode !== 200 || !$res) {
            throw new moodle_exception('apierror', 'aiquizgen', '', 'OpenAI API request failed with code: ' . $httpcode);
        }
        
        $obj = json_decode($res);
        if (!isset($obj->choices[0]->message->content)) {
            throw new moodle_exception('invalidresponse', 'aiquizgen', '', 'Invalid API response structure');
        }
        
        $content = trim($obj->choices[0]->message->content);
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        
        $decoded = json_decode($content, true);
        if (!$decoded || !isset($decoded['questiontext']) || !isset($decoded['options'])) {
            throw new moodle_exception('invalidjson', 'aiquizgen', '', 'Failed to parse question JSON: ' . $content);
        }
        
        // Check for duplicate question
        $new_question_text = $decoded['questiontext'];
        if (self::is_duplicate_question($new_question_text, $used_questions)) {
            throw new moodle_exception('duplicate', 'aiquizgen', '', 'Generated question too similar to existing one');
        }
        
        $q = new stdClass();
        $q->questiontext = $decoded['questiontext'];
        $q->bloom_level = $bloom_level;
        $q->difficulty = $ability;
        $q->topic = 'course_content';
        $q->assessment_type = $assessment_type;
        $q->createdby = $userid;
        $q->options = json_encode($decoded['options']);
        $q->correct_option = intval($decoded['correct_option'] ?? 0);
        $q->explanation = $decoded['explanation'] ?? 'No explanation provided';
        $q->answer_key = $decoded['options'][$q->correct_option] ?? '';
        
        return $q;
    }
    
    private static function is_duplicate_question($new_question, $used_questions) {
        foreach ($used_questions as $used) {
            // Stricter similarity checking
            if (similar_text($new_question, $used, $percent) && $percent > 60) {
                return true;
            }
            // Check for key phrase similarity (more strict)
            $new_words = explode(' ', strtolower($new_question));
            $used_words = explode(' ', strtolower($used));
            $common_words = array_intersect($new_words, $used_words);
            if (count($common_words) > 4 && count($common_words) / count($new_words) > 0.5) {
                return true;
            }
        }
        return false;
    }
    
    private static function generate_multiple_questions_via_chatgpt($userid, $ability, $topic, $course_content, $count, $quiz_description = '', $used_questions = array()) {
        global $DB;
        
        $apikey = 'YOUR_API_KEY_HERE';
        
        if (empty($apikey)) {
            throw new moodle_exception('noapikey', 'aiquizgen', '', 'OpenAI API key not configured');
        }

        $bloom_level = pedagogical_engine::determine_target_bloom_level($ability);
        $difficulty_desc = $ability < -0.5 ? 'basic/introductory' : ($ability > 0.5 ? 'challenging/advanced' : 'moderate');
        
        $uniqueness_note = '';
        if (!empty($used_questions)) {
            $uniqueness_note = "\n\nCRITICAL: Create COMPLETELY UNIQUE questions. AVOID these existing questions:\n";
            foreach (array_slice($used_questions, 0, 5) as $existing) {
                $uniqueness_note .= "- " . substr($existing, 0, 80) . "...\n";
            }
        }
        
        // Determine the main topic from the section name
        $main_topic = $topic;
        $specific_instructions = '';
        
        if (stripos($topic, 'html') !== false && stripos($topic, 'css') !== false) {
            $main_topic = 'HTML and CSS';
            $specific_instructions = 'Focus on HTML elements, semantic markup, CSS properties, selectors, layouts, flexbox, grid, responsive design, and styling techniques.';
        } elseif (stripos($topic, 'html') !== false) {
            $main_topic = 'HTML';
            $specific_instructions = 'Focus on HTML elements, semantic markup, document structure, forms, and accessibility.';
        } elseif (stripos($topic, 'css') !== false) {
            $main_topic = 'CSS';
            $specific_instructions = 'Focus on CSS properties, selectors, layouts, flexbox, grid, responsive design, and styling techniques.';
        } elseif (stripos($topic, 'javascript') !== false || stripos($topic, 'js') !== false) {
            $main_topic = 'JavaScript';
            $specific_instructions = 'Focus on JavaScript syntax, variables, functions, DOM manipulation, events, ES6+ features, and programming concepts.';
        } elseif (stripos($topic, 'react') !== false) {
            $main_topic = 'React';
            $specific_instructions = 'Focus on React components, JSX, props, state, hooks, lifecycle methods, and component architecture.';
        } elseif (stripos($topic, 'frontend') !== false || stripos($topic, 'front-end') !== false) {
            $main_topic = 'Frontend Development';
            $specific_instructions = 'Focus on HTML, CSS, JavaScript, responsive design, user interfaces, and frontend frameworks.';
        } elseif (stripos($topic, 'backend') !== false || stripos($topic, 'back-end') !== false) {
            $main_topic = 'Backend Development';
            $specific_instructions = 'Focus on server-side programming, APIs, databases, authentication, and backend frameworks.';
        } elseif (stripos($topic, 'database') !== false || stripos($topic, 'mongodb') !== false || stripos($topic, 'sql') !== false) {
            $main_topic = 'Database';
            $specific_instructions = 'Focus on database design, SQL queries, NoSQL databases, data modeling, and database operations.';
        }
        
        $quiz_desc_instruction = '';
        if (!empty($quiz_description)) {
            $quiz_desc_instruction = "QUIZ DESCRIPTION: {$quiz_description}\n\nIMPORTANT: Use the quiz description above to guide the specific topics and focus areas for the questions.\n\n";
        }
        
        $prompt = "Generate EXACTLY {$count} unique quiz questions about: {$main_topic}\n\n"
                . "CURRENT SECTION: {$topic}\n\n"
                . $quiz_desc_instruction
                . "COURSE CONTEXT: {$course_content}\n\n"
                . "SPECIFIC FOCUS: {$specific_instructions}\n\n"
                . "STRICT REQUIREMENTS:\n"
                . "- Generate EXACTLY {$count} questions, no more, no less\n"
                . "- EVERY question MUST be about {$main_topic} ONLY\n"
                . "- Focus on the specific section content and topics\n"
                . "- Each question needs exactly 4 realistic answer options\n"
                . "- Provide detailed explanations that teach the concept\n"
                . "- Mix difficulty levels: beginner, intermediate, and some advanced\n"
                . "- Make questions practical and applicable to real-world scenarios\n"
                . "- Ensure questions test understanding, not just memorization\n"
                . $uniqueness_note
                . "\nReturn ONLY valid JSON array with EXACTLY {$count} questions: [{\"questiontext\":\"\",\"options\":[\"\",\"\",\"\",\"\"],\"correct_option\":0,\"explanation\":\"\"}]";

        $data = [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => "You are an expert educator specializing in {$main_topic}. Create quiz questions that are STRICTLY focused on the specified topic. Generate EXACTLY the requested number of questions. Focus on practical knowledge and real-world applications. Never mix unrelated technologies or topics."],
                ['role' => 'user', 'content' => $prompt]
            ],
            'max_tokens' => 3000,
            'temperature' => 0.7
        ];
        
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apikey
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $res = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpcode !== 200 || !$res) {
            throw new moodle_exception('apierror', 'aiquizgen', '', 'OpenAI API request failed with code: ' . $httpcode);
        }
        
        $obj = json_decode($res);
        if (!isset($obj->choices[0]->message->content)) {
            throw new moodle_exception('invalidresponse', 'aiquizgen', '', 'Invalid API response structure');
        }
        
        $content = trim($obj->choices[0]->message->content);
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        
        $decoded = json_decode($content, true);
        if (!$decoded || !is_array($decoded)) {
            throw new moodle_exception('invalidjson', 'aiquizgen', '', 'Failed to parse questions JSON: ' . $content);
        }
        
        $questions = array();
        $question_count = 0;
        
        foreach ($decoded as $qdata) {
            if (!isset($qdata['questiontext']) || !isset($qdata['options']) || $question_count >= $count) {
                continue;
            }
            
            // Validate that we have exactly 4 options
            if (!is_array($qdata['options']) || count($qdata['options']) !== 4) {
                continue;
            }
            
            $q = new stdClass();
            $q->questiontext = $qdata['questiontext'];
            $q->bloom_level = $bloom_level;
            $q->difficulty = $ability;
            $q->topic = $main_topic;
            $q->assessment_type = 'formative';
            $q->createdby = $userid;
            $q->options = json_encode($qdata['options']);
            $q->correct_option = intval($qdata['correct_option'] ?? 0);
            $q->explanation = $qdata['explanation'] ?? 'No explanation provided';
            $q->answer_key = $qdata['options'][$q->correct_option] ?? '';
            
            $questions[] = $q;
            $question_count++;
        }
        
        // If we don't have enough questions, pad with fallback questions
        while (count($questions) < $count) {
            $fallback_questions = self::get_multiple_seeded_questions($userid, $ability, $main_topic, 0, $count - count($questions));
            foreach ($fallback_questions as $fallback) {
                if (count($questions) < $count) {
                    $questions[] = $fallback;
                }
            }
            break; // Prevent infinite loop
        }
        
        return array_slice($questions, 0, $count); // Ensure exact count
    }
    
    private static function get_seeded_question($userid, $ability, $topic, $courseid = 0, $used_questions = array()) {
        global $DB;
        
        // Get actual course name to determine question type
        $course_name = '';
        if ($courseid > 1) {
            $course = aiquizgen_get_single_record('course', array('id' => $courseid), 'fullname');
            if ($course) {
                $course_name = strtolower($course->fullname);
            }
        }
        
        // Determine question set based on course name
        if (stripos($course_name, 'web development') !== false || stripos($course_name, 'full stack') !== false) {
            $questions = self::get_web_development_questions();
        } else {
            // Default to general academic questions
            $questions = self::get_general_questions();
        }
        
        // Filter out recently used questions
        $available_questions = array_filter($questions, function($question) use ($used_questions) {
            return !self::is_duplicate_question($question['questiontext'], $used_questions);
        });
        
        // If no unused questions available, use all questions
        if (empty($available_questions)) {
            $available_questions = $questions;
        }
        
        // Return a random question from the available set
        $random_question = $available_questions[array_rand($available_questions)];
        
        $q = new stdClass();
        $q->questiontext = $random_question['questiontext'];
        $q->options = $random_question['options'];
        $q->correct_option = $random_question['correct_option'];
        $q->explanation = $random_question['explanation'];
        $q->topic = $random_question['topic'];
        $q->bloom_level = $random_question['bloom_level'];
        $q->difficulty = $random_question['difficulty'];
        $q->assessment_type = 'diagnostic';
        $q->createdby = 0;
        $q->answer_key = json_decode($random_question['options'])[$random_question['correct_option']];
        
        return $q;
    }
    
    private static function get_web_development_questions() {
        return [
            [
                'questiontext' => 'What does HTML stand for?',
                'options' => json_encode(['HyperText Markup Language', 'High Tech Modern Language', 'Home Tool Markup Language', 'Hyperlink and Text Markup Language']),
                'correct_option' => 0,
                'explanation' => 'HTML stands for HyperText Markup Language, which is the standard markup language for creating web pages.',
                'topic' => 'web_development',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'Which CSS property is used to change the text color of an element?',
                'options' => json_encode(['color', 'text-color', 'font-color', 'background-color']),
                'correct_option' => 0,
                'explanation' => 'The CSS color property is used to set the color of text in an element.',
                'topic' => 'web_development',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is React.js primarily used for?',
                'options' => json_encode(['Building user interfaces', 'Database management', 'Server configuration', 'Network security']),
                'correct_option' => 0,
                'explanation' => 'React.js is a JavaScript library primarily used for building user interfaces, especially for web applications.',
                'topic' => 'web_development',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ],
            [
                'questiontext' => 'Which JavaScript method is used to add an element to the end of an array?',
                'options' => json_encode(['push()', 'pop()', 'shift()', 'unshift()']),
                'correct_option' => 0,
                'explanation' => 'The push() method adds one or more elements to the end of an array and returns the new length of the array.',
                'topic' => 'web_development',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What is the difference between let and var in JavaScript?',
                'options' => json_encode(['let has block scope, var has function scope', 'let is faster than var', 'var is newer than let', 'There is no difference']),
                'correct_option' => 0,
                'explanation' => 'let has block scope and cannot be redeclared in the same scope, while var has function scope and can be redeclared.',
                'topic' => 'web_development',
                'bloom_level' => 3,
                'difficulty' => 0.5
            ]
        ];
    }
    
    private static function get_general_questions() {
        return [
            [
                'questiontext' => 'What is the scientific method?',
                'options' => json_encode(['A systematic approach to research', 'A type of laboratory equipment', 'A mathematical formula', 'A computer program']),
                'correct_option' => 0,
                'explanation' => 'The scientific method is a systematic approach to research that involves observation, hypothesis formation, experimentation, and analysis.',
                'topic' => 'general',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ]
        ];
    }
    
    public static function generate_quiz_document($quiz_data, $topic, $course_name = '', $section_name = '') {
        // Generate Word-compatible RTF format
        $content = "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Times New Roman;}}";
        $content .= "\\f0\\fs24 ";
        
        // Title
        $content .= "\\b\\fs28 AI Generated Course Quiz\\b0\\fs24\\par\\par";
        if (!empty($course_name)) {
            $content .= "\\b Course:\\b0 " . $course_name . "\\par";
        }
        if (!empty($section_name)) {
            $content .= "\\b Section:\\b0 " . $section_name . "\\par";
        }
        $content .= "Generated on: " . date('Y-m-d H:i:s') . "\\par\\par";
        
        // Quiz instructions
        $content .= "\\b Instructions:\\b0\\par";
        $content .= "Choose the best answer for each question. Correct answers are marked with [CORRECT].\\par\\par";
        
        // Calculate score
        $correct_count = 0;
        foreach ($quiz_data as $item) {
            if ($item['isCorrect']) $correct_count++;
        }
        $score = round(($correct_count / count($quiz_data)) * 100, 1);
        
        $content .= "\\b Final Score: {$correct_count}/" . count($quiz_data) . " ({$score}%)\\b0\\par\\par";
        
        // Questions
        foreach ($quiz_data as $index => $item) {
            $question = $item['question'];
            
            $content .= "\\b Question " . ($index + 1) . ":\\b0 " . $question['questiontext'] . "\\par\\par";
            
            if (isset($question['options'])) {
                foreach ($question['options'] as $optIndex => $option) {
                    $marker = $optIndex === $question['correct_option'] ? "\\b [CORRECT]\\b0 " : "";
                    $selected = isset($item['userAnswer']) && $item['userAnswer'] === $optIndex ? "\\i [YOUR ANSWER]\\i0 " : "";
                    $content .= chr(65 + $optIndex) . ". " . $marker . $selected . $option . "\\par";
                }
            }
            
            $content .= "\\par";
            $content .= "\\b Explanation:\\b0 " . ($question['explanation'] ?? "No explanation provided") . "\\par";
            $content .= "\\b Result:\\b0 " . ($item['isCorrect'] ? "\\cf2 Correct\\cf0" : "\\cf1 Incorrect\\cf0") . "\\par\\par";
        }
        
        $content .= "}";
        
        return $content;
    }
    
    private static function generate_performance_document($students, $quizzes, $courseid) {
        global $DB;
        
        // Generate Word-compatible RTF format
        $content = "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Times New Roman;}}";
        $content .= "\\f0\\fs24 ";
        
        // Title
        $content .= "\\b\\fs28 Student Performance Report\\b0\\fs24\\par\\par";
        
        if ($courseid > 0) {
            $course = $DB->get_record('course', array('id' => $courseid));
            if ($course) {
                $content .= "\\b Course:\\b0 " . $course->fullname . "\\par";
            }
        }
        
        $content .= "Generated on: " . date('Y-m-d H:i:s') . "\\par\\par";
        
        // Quiz Summary
        if (!empty($quizzes)) {
            $content .= "\\b\\fs26 Quiz Summary\\b0\\fs24\\par\\par";
            
            foreach ($quizzes as $quiz) {
                $content .= "\\b Quiz:\\b0 " . $quiz->quiz_name . "\\par";
                $content .= "\\b Section:\\b0 " . ($quiz->section_name ?: 'General') . "\\par";
                $content .= "\\b Created:\\b0 " . date('M j, Y', $quiz->created_at) . "\\par";
                $content .= "\\b Total Attempts:\\b0 " . $quiz->total_attempts . "\\par";
                $content .= "\\b Submitted:\\b0 " . $quiz->submitted_attempts . "\\par";
                $content .= "\\b Average Score:\\b0 " . ($quiz->avg_score ? round($quiz->avg_score, 1) . '%' : 'N/A') . "\\par\\par";
            }
        }
        
        // Student Performance
        $content .= "\\b\\fs26 Student Performance\\b0\\fs24\\par\\par";
        
        if (empty($students)) {
            $content .= "No student performance data available.\\par\\par";
        } else {
            $content .= "\\b Student Name\\tab Ability Level\\tab Quiz Attempts\\tab Avg Score\\tab Success Rate\\b0\\par";
            $content .= "\\par";
            
            foreach ($students as $student) {
                $success_rate = round(($student->success_rate ?? 0) * 100, 1);
                $avg_quiz_score = round($student->avg_quiz_score ?? 0, 1);
                
                $content .= fullname($student) . "\\tab ";
                $content .= round($student->ability, 2) . "\\tab ";
                $content .= ($student->quiz_attempts ?? 0) . "\\tab ";
                $content .= $avg_quiz_score . "%\\tab ";
                $content .= $success_rate . "%\\par";
            }
        }
        
        $content .= "\\par\\par";
        
        // Bloom's Taxonomy Performance
        $bloom_performance = $DB->get_records_sql("
            SELECT q.bloom_level, 
                   COUNT(*) as total_questions,
                   AVG(CAST(l.correct AS FLOAT)) as success_rate
            FROM {aiq_log} l
            JOIN {aiq_question} q ON l.questionid = q.id
            " . ($courseid > 0 ? "WHERE l.courseid = $courseid" : "") . "
            GROUP BY q.bloom_level
            ORDER BY q.bloom_level
        ");
        
        if (!empty($bloom_performance)) {
            $content .= "\\b\\fs26 Bloom's Taxonomy Performance\\b0\\fs24\\par\\par";
            
            $bloom_labels = [1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'];
            
            $content .= "\\b Level\\tab Cognitive Level\\tab Questions\\tab Success Rate\\b0\\par";
            $content .= "\\par";
            
            foreach ($bloom_performance as $bloom) {
                $level_name = $bloom_labels[$bloom->bloom_level] ?? 'Unknown';
                $success_rate = round($bloom->success_rate * 100, 1);
                
                $content .= $bloom->bloom_level . "\\tab ";
                $content .= $level_name . "\\tab ";
                $content .= $bloom->total_questions . "\\tab ";
                $content .= $success_rate . "%\\par";
            }
        }
        
        $content .= "}";
        
        return $content;
    }
}
