<?php
// Start output buffering to prevent any accidental output
ob_start();

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/config_api.php');
require_once(__DIR__ . '/externallib.php');
require_once(__DIR__ . '/admin_cache_manager.php');

require_login();
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

// Clean any stray output
ob_clean();

// Clear session quiz tracking when starting new quiz
$input_data = json_decode(file_get_contents('php://input'), true);
if ($input_data && $input_data['action'] === 'get_question') {
    // Check if this is a new quiz session
    $current_session_key = $input_data['courseid'] . '_' . date('Y-m-d-H');
    if (!isset($SESSION->aiq_quiz_session) || $SESSION->aiq_quiz_session !== $current_session_key) {
        $SESSION->aiq_current_quiz_questions = array();
        $SESSION->aiq_quiz_session = $current_session_key;
    }
}

// Check if tables exist, if not create them
try {
    $manager = $DB->get_manager();
    if (!$manager->table_exists('aiq_student') ||
        !$manager->table_exists('aiq_question') ||
        !$manager->table_exists('aiq_log')) {

        require_once(__DIR__ . '/db/upgrade.php');
        xmldb_aiquizgen_upgrade(0);
    }
    
    // Ensure course quiz table exists
    if (!$manager->table_exists('aiq_course_quiz')) {
        $table = new xmldb_table('aiq_course_quiz');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('section_name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('quiz_name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('question_ids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('created_by', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('created_at', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('is_active', XMLDB_TYPE_INTEGER, '1', null, null, null, '1');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $manager->create_table($table);
    }
    
    // Ensure quiz attempt table exists
    if (!$manager->table_exists('aiq_quiz_attempt')) {
        $table = new xmldb_table('aiq_quiz_attempt');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('quiz_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('score', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('max_score', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('percentage', XMLDB_TYPE_NUMBER, '5,2', null, null, null, '0');
        $table->add_field('time_taken', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_field('attempt_number', XMLDB_TYPE_INTEGER, '10', null, null, null, '1');
        $table->add_field('completed_at', XMLDB_TYPE_INTEGER, '10', null, null, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $manager->create_table($table);
    }
} catch (Exception $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['error' => 'Database setup failed: ' . $e->getMessage()]);
    exit;
}

// API key check
$apiKey = defined('OPENAI_API_KEY') ? OPENAI_API_KEY : getenv('OPENAI_API_KEY');
if (!$apiKey || strlen($apiKey) < 20) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['error' => 'OpenAI API key not configured. Please update the .env file with a valid API key. The system will use fallback questions.']);
    exit;
}

// Decode request body
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $data['action'] ?? '';

try {
    ob_clean();

    switch ($action) {
        case 'get_questions':
            $topic = $data['topic'] ?? '';
            $courseid = $data['courseid'] ?? 0;
            $section = $data['section'] ?? 0;
            $count = $data['count'] ?? 20;
            $difficulty = $data['difficulty'] ?? 'medium';

            try {
                error_log('AI Quiz Gen: Generating ' . $count . ' questions for course ID: ' . $courseid . ', section: ' . $section . ', topic: ' . $topic);
                
                // Get current course and section information
                $course = $DB->get_record('course', ['id' => $courseid]);
                $section_name = 'Course Content';
                if ($course && $section > 0) {
                    // Get section by section number
                    $section_record = $DB->get_record('course_sections', ['course' => $courseid, 'section' => $section]);
                    if ($section_record && !empty($section_record->name)) {
                        $section_name = $section_record->name;
                    } else {
                        $section_name = "Section $section";
                    }
                }
                
                error_log('AI Quiz Gen: Using section name: ' . $section_name . ' for course: ' . ($course ? $course->fullname : 'Unknown'));
                
                // Use external library for multiple questions generation
                $response = local_generative_pa_external::get_multiple_questions($USER->id, $section_name, $courseid, $section, $count);
                
                if (empty($response['questions'])) {
                    throw new Exception('No questions were generated');
                }
                
                echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (Exception $ex) {
                error_log('AI Quiz Gen: Multiple question generation failed: ' . $ex->getMessage());
                http_response_code(500);
                echo json_encode(['error' => 'Questions fetch failed: ' . $ex->getMessage()]);
            }
            break;
            
        case 'get_question':
            $topic = $data['topic'] ?? '';
            $courseid = $data['courseid'] ?? 0;
            $section = $data['section'] ?? 0;

            try {
                error_log('AI Quiz Gen: Generating single question for course ID: ' . $courseid . ', section: ' . $section . ', topic: ' . $topic);
                
                $response = local_generative_pa_external::get_adaptive_question($USER->id, $topic, $courseid, $section, 1);
                
                error_log('AI Quiz Gen: Single question generated successfully');
                echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (Exception $ex) {
                error_log('AI Quiz Gen: Question generation failed: ' . $ex->getMessage());
                http_response_code(500);
                echo json_encode(['error' => 'Question fetch failed: ' . $ex->getMessage()]);
            }
            break;

        case 'record_performance':
            try {
                $questionid = intval($data['questionid'] ?? 0);
                $correct = intval($data['correct'] ?? 0);
                $response_time = intval($data['response_time'] ?? 0);
                $success = local_generative_pa_external::record_performance($USER->id, $questionid, $correct, $response_time);

                $student = $DB->get_record('aiq_student', ['userid' => $USER->id], '*', IGNORE_MISSING);
                $new_ability = $student ? round($student->ability, 2) : 0.0;

                echo json_encode(['success' => $success, 'new_ability' => $new_ability]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Performance record failed: ' . $ex->getMessage()]);
            }
            break;

        case 'get_analytics':
            try {
                $analytics = local_generative_pa_external::get_student_analytics();
                echo json_encode(['html' => $analytics], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode([
                    'html' => '<div class="alert alert-info">Analytics not available yet. Complete some quizzes first.<br>Error: ' .
                        htmlspecialchars($ex->getMessage()) . '</div>'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            break;

        case 'download_quiz':
            try {
                $quiz_data = $data['quiz_data'] ?? [];
                $topic = $data['topic'] ?? 'quiz';
                $content = local_generative_pa_external::generate_quiz_document($quiz_data, $topic);
                $filename = 'quiz_results_' . date('Y-m-d_H-i-s') . '.rtf';
                echo json_encode(['content' => $content, 'filename' => $filename]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Quiz download failed: ' . $ex->getMessage()]);
            }
            break;

        case 'generate_full_quiz':
            try {
                $courseid = intval($data['courseid'] ?? 0);
                $section = intval($data['section'] ?? 0);
                $section_name = $data['section_name'] ?? 'Course Section';
                $topic = $data['topic'] ?? '';
                $question_count = intval($data['question_count'] ?? 5);
                
                require_once(__DIR__ . '/course_quiz_generator.php');
                $quiz_id = course_quiz_generator::generate_section_quiz($courseid, $section, $section_name, $question_count);
                
                // Get the generated questions
                $quiz = $DB->get_record('aiq_course_quiz', array('id' => $quiz_id));
                if (!$quiz) {
                    throw new Exception('Quiz not found after generation');
                }
                
                $question_ids = json_decode($quiz->question_ids, true);
                if (empty($question_ids)) {
                    throw new Exception('No questions found in quiz');
                }
                
                $questions = $DB->get_records_list('aiq_question', 'id', $question_ids);
                
                $formatted_questions = [];
                foreach ($questions as $question) {
                    $formatted_questions[] = [
                        'id' => $question->id,
                        'questiontext' => $question->questiontext,
                        'options' => json_decode($question->options, true),
                        'correct_option' => $question->correct_option,
                        'explanation' => $question->explanation,
                        'bloom_level' => $question->bloom_level,
                        'difficulty' => $question->difficulty
                    ];
                }
                
                echo json_encode(['questions' => $formatted_questions]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Quiz generation failed: ' . $ex->getMessage()]);
            }
            break;
            
        case 'record_quiz_attempt':
            try {
                $courseid = intval($data['courseid'] ?? 0);
                $section = intval($data['section'] ?? 0);
                $section_name = $data['section_name'] ?? 'Course Section';
                $results = $data['results'] ?? [];
                $score = intval($data['score'] ?? 0);
                $max_score = intval($data['max_score'] ?? 0);
                $time_taken = intval($data['time_taken'] ?? 0);
                
                // Record individual question performances and update IRT
                foreach ($results as $result) {
                    $question = $result['question'];
                    $correct = $result['isCorrect'] ? 1 : 0;
                    
                    // Log performance
                    $log = new stdClass();
                    $log->userid = $USER->id;
                    $log->questionid = $question['id'];
                    $log->correct = $correct;
                    $log->response_time = intval($time_taken / count($results));
                    $log->timestamp = time();
                    $log->courseid = $courseid;
                    $log->sectionid = $section;
                    $log->section_name = $section_name;
                    aiquizgen_insert_unique_record('aiq_log', $log);
                    
                    // Update student ability using IRT
                    $student = $DB->get_record('aiq_student', 
                        array('userid' => $USER->id, 'courseid' => $courseid));
                    
                    if (!$student) {
                        $student = new stdClass();
                        $student->userid = $USER->id;
                        $student->courseid = $courseid;
                        $student->sectionid = $section;
                        $student->section_name = $section_name;
                        $student->ability = 0.0;
                        $student->lastupdate = time();
                        $student->id = aiquizgen_insert_unique_record('aiq_student', $student);
                    }
                    
                    require_once(__DIR__ . '/classes/irt.php');
                    $new_ability = block_aiquizgen\classes\irt::update_ability(
                        $student->ability, $question['difficulty'], $correct);
                    $student->ability = $new_ability;
                    $student->lastupdate = time();
                    $DB->update_record('aiq_student', $student);
                }
                
                // Record overall quiz attempt
                $attempt = new stdClass();
                $attempt->userid = $USER->id;
                $attempt->quiz_id = 0; // Generated quiz, not stored
                $attempt->courseid = $courseid;
                $attempt->score = $score;
                $attempt->max_score = $max_score;
                $attempt->percentage = ($max_score > 0) ? ($score / $max_score) * 100 : 0;
                $attempt->time_taken = $time_taken;
                $attempt->attempt_number = 1;
                $attempt->completed_at = time();
                aiquizgen_insert_unique_record('aiq_quiz_attempt', $attempt);
                
                echo json_encode(['success' => true, 'new_ability' => $new_ability ?? 0]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to record quiz attempt: ' . $ex->getMessage()]);
            }
            break;

        case 'generate_teacher_quiz':
            try {
                require_capability('moodle/course:manageactivities', context_course::instance($data['courseid']));
                
                $courseid = intval($data['courseid']);
                $sectionid = intval($data['sectionid'] ?? 0);
                $section_num = intval($data['section_num'] ?? 0);
                $section_name = $data['section_name'] ?? 'Course Section';
                $quiz_name = $data['quiz_name'] ?? 'Generated Quiz';
                $quiz_description = $data['quiz_description'] ?? '';
                $question_count = intval($data['question_count'] ?? 20);
                $difficulty = $data['difficulty'] ?? 'medium';
                $due_date = !empty($data['due_date']) ? strtotime($data['due_date']) : null;
                
                // Generate questions using the external API
                $response = local_generative_pa_external::get_multiple_questions($USER->id, $section_name, $courseid, $section_num, $question_count, $quiz_description);
                
                if (empty($response['questions'])) {
                    throw new Exception('No questions were generated');
                }
                
                // Store questions in database
                $question_ids = [];
                foreach ($response['questions'] as $q) {
                    $question = new stdClass();
                    $question->questiontext = $q['questiontext'];
                    $question->bloom_level = $q['bloom_level'] ?? 3;
                    $question->difficulty = $q['difficulty'] ?? 0.5;
                    $question->topic = $section_name;
                    $question->options = json_encode($q['options']);
                    $question->correct_option = $q['correct_option'];
                    $question->answer_key = json_encode($q['options']);
                    $question->explanation = $q['explanation'] ?? '';
                    $question->assessment_type = 'teacher_quiz';
                    $question->createdby = $USER->id;
                    $question->courseid = $courseid;
                    $question->sectionid = $sectionid;
                    $question->section_name = $section_name;
                    
                    $question_id = $DB->insert_record('aiq_question', $question);
                    $question_ids[] = $question_id;
                }
                
                // Create teacher quiz record
                $teacher_quiz = new stdClass();
                $teacher_quiz->courseid = $courseid;
                $teacher_quiz->sectionid = $sectionid;
                $teacher_quiz->section_name = $section_name;
                $teacher_quiz->quiz_name = $quiz_name;
                $teacher_quiz->quiz_description = $quiz_description;
                $teacher_quiz->question_count = $question_count;
                $teacher_quiz->difficulty = $difficulty;
                $teacher_quiz->question_ids = json_encode($question_ids);
                $teacher_quiz->created_by = $USER->id;
                $teacher_quiz->created_at = time();
                $teacher_quiz->is_active = 1;
                $teacher_quiz->due_date = $due_date;
                
                $quiz_id = $DB->insert_record('aiq_teacher_quiz', $teacher_quiz);
                
                $preview_html = '<div class="alert alert-success">';
                $preview_html .= '<h5>Quiz Created Successfully!</h5>';
                $preview_html .= '<p><strong>Quiz Name:</strong> ' . htmlspecialchars($quiz_name) . '</p>';
                $preview_html .= '<p><strong>Section:</strong> ' . htmlspecialchars($section_name) . '</p>';
                $preview_html .= '<p><strong>Questions:</strong> ' . $question_count . '</p>';
                $preview_html .= '<p><strong>Difficulty:</strong> ' . ucfirst($difficulty) . '</p>';
                if ($due_date) {
                    $preview_html .= '<p><strong>Due Date:</strong> ' . date('M j, Y g:i A', $due_date) . '</p>';
                }
                $preview_html .= '<p>Students enrolled in this course can now access and take this quiz.</p>';
                $preview_html .= '</div>';
                
                echo json_encode(['success' => true, 'quiz_id' => $quiz_id, 'preview_html' => $preview_html]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Teacher quiz generation failed: ' . $ex->getMessage()]);
            }
            break;
            
        case 'load_teacher_quiz':
            try {
                $quiz_id = intval($data['quiz_id']);
                $quiz = $DB->get_record('aiq_teacher_quiz', array('id' => $quiz_id, 'is_active' => 1));
                
                if (!$quiz) {
                    throw new Exception('Quiz not found or not active');
                }
                
                // Check if user is enrolled in the course
                $context = context_course::instance($quiz->courseid);
                require_capability('moodle/course:view', $context);
                
                // Get quiz questions
                $question_ids = json_decode($quiz->question_ids, true);
                if (empty($question_ids)) {
                    throw new Exception('No questions found for this quiz');
                }
                
                $questions = $DB->get_records_list('aiq_question', 'id', $question_ids);
                $formatted_questions = [];
                
                foreach ($question_ids as $qid) {
                    if (isset($questions[$qid])) {
                        $q = $questions[$qid];
                        $formatted_questions[] = [
                            'id' => $q->id,
                            'questiontext' => $q->questiontext,
                            'options' => json_decode($q->options, true),
                            'correct_option' => $q->correct_option,
                            'explanation' => $q->explanation,
                            'bloom_level' => $q->bloom_level,
                            'difficulty' => $q->difficulty
                        ];
                    }
                }
                
                echo json_encode([
                    'quiz' => [
                        'id' => $quiz->id,
                        'courseid' => $quiz->courseid,
                        'sectionid' => $quiz->sectionid,
                        'section_name' => $quiz->section_name,
                        'quiz_name' => $quiz->quiz_name,
                        'quiz_description' => $quiz->quiz_description,
                        'difficulty' => $quiz->difficulty,
                        'due_date' => $quiz->due_date
                    ],
                    'questions' => $formatted_questions
                ]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to load quiz: ' . $ex->getMessage()]);
            }
            break;
            
        case 'submit_teacher_quiz':
            try {
                $quiz_id = intval($data['quiz_id']);
                $courseid = intval($data['courseid']);
                $sectionid = intval($data['sectionid'] ?? 0);
                $section_name = $data['section_name'] ?? '';
                $results = $data['results'] ?? [];
                $score = intval($data['score']);
                $max_score = intval($data['max_score']);
                $time_taken = intval($data['time_taken']);
                
                // Check if quiz exists and is active
                $quiz = $DB->get_record('aiq_teacher_quiz', array('id' => $quiz_id, 'is_active' => 1));
                if (!$quiz) {
                    throw new Exception('Quiz not found or not active');
                }
                
                // Check if student already submitted this quiz
                $existing_attempt = $DB->get_record('aiq_quiz_attempt', 
                    array('userid' => $USER->id, 'quiz_id' => $quiz_id));
                
                if ($existing_attempt) {
                    throw new Exception('You have already submitted this quiz');
                }
                
                // Check if submission is late
                $is_late = $quiz->due_date && time() > $quiz->due_date;
                
                // Record quiz attempt
                $attempt = new stdClass();
                $attempt->userid = $USER->id;
                $attempt->quiz_id = $quiz_id;
                $attempt->courseid = $courseid;
                $attempt->sectionid = $sectionid;
                $attempt->section_name = $section_name;
                $attempt->score = $score;
                $attempt->max_score = $max_score;
                $attempt->percentage = ($max_score > 0) ? ($score / $max_score) * 100 : 0;
                $attempt->time_taken = $time_taken;
                $attempt->attempt_number = 1;
                $attempt->completed_at = time();
                $attempt->is_submitted = 1;
                $attempt->submitted_late = $is_late ? 1 : 0;
                
                $attempt_id = $DB->insert_record('aiq_quiz_attempt', $attempt);
                
                // Record individual responses and update IRT
                foreach ($results as $result) {
                    $question = $result['question'];
                    $is_correct = $result['isCorrect'] ? 1 : 0;
                    
                    // Record response
                    $response = new stdClass();
                    $response->attempt_id = $attempt_id;
                    $response->quiz_id = $quiz_id;
                    $response->question_id = $question['id'];
                    $response->user_answer = $result['userAnswer'];
                    $response->is_correct = $is_correct;
                    $response->response_time = intval($time_taken / count($results));
                    $response->timestamp = time();
                    
                    $DB->insert_record('aiq_quiz_response', $response);
                    
                    // Log for IRT
                    $log = new stdClass();
                    $log->userid = $USER->id;
                    $log->questionid = $question['id'];
                    $log->correct = $is_correct;
                    $log->response_time = $response->response_time;
                    $log->timestamp = time();
                    $log->courseid = $courseid;
                    $log->sectionid = $sectionid;
                    $log->aiquizgenid = $quiz_id;
                    
                    $DB->insert_record('aiq_log', $log);
                    
                    // Update student ability
                    $student = $DB->get_record('aiq_student', 
                        array('userid' => $USER->id, 'courseid' => $courseid));
                    
                    if (!$student) {
                        $student = new stdClass();
                        $student->userid = $USER->id;
                        $student->courseid = $courseid;
                        $student->ability = 0.0;
                        $student->lastupdate = time();
                        $student->bloom_strengths = '';
                        $student->bloom_weaknesses = '';
                        $student->id = $DB->insert_record('aiq_student', $student);
                    }
                    
                    require_once(__DIR__ . '/classes/irt.php');
                    $new_ability = block_aiquizgen\classes\irt::update_ability(
                        $student->ability, $question['difficulty'], $is_correct);
                    $student->ability = $new_ability;
                    $student->lastupdate = time();
                    
                    // Update Bloom's Taxonomy strengths and weaknesses
                    require_once(__DIR__ . '/classes/pedagogical_engine.php');
                    $analysis = \block_aiquizgen\classes\pedagogical_engine::analyze_student_profile($USER->id);
                    $student->bloom_strengths = json_encode($analysis['strengths']);
                    $student->bloom_weaknesses = json_encode($analysis['weaknesses']);
                    
                    $DB->update_record('aiq_student', $student);
                }
                
                echo json_encode(['success' => true, 'attempt_id' => $attempt_id, 'new_ability' => $new_ability ?? 0]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to submit quiz: ' . $ex->getMessage()]);
            }
            break;
            
        case 'download_quiz_results':
            try {
                $quiz_data = $data['quiz_data'] ?? [];
                $quiz_name = $data['quiz_name'] ?? 'Quiz';
                $course_name = $data['course_name'] ?? 'Course';
                $section_name = $data['section_name'] ?? 'Section';
                
                $content = local_generative_pa_external::generate_quiz_document($quiz_data, $quiz_name, $course_name, $section_name);
                $filename = 'quiz_results_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $quiz_name) . '_' . date('Y-m-d_H-i-s') . '.rtf';
                
                echo json_encode(['content' => $content, 'filename' => $filename]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Quiz download failed: ' . $ex->getMessage()]);
            }
            break;
            
        case 'download_performance_data':
            try {
                require_capability('moodle/course:manageactivities', context_system::instance());
                
                $courseid = intval($data['courseid'] ?? 0);
                
                // Get performance data
                $course_filter = $courseid > 0 ? "AND s.courseid = $courseid" : "";
                $course_filter_qa = $courseid > 0 ? "AND qa.courseid = $courseid" : "";
                $course_filter_l = $courseid > 0 ? "AND l.courseid = $courseid" : "";
                
                $students = $DB->get_records_sql("
                    SELECT s.*, u.firstname, u.lastname, 
                           COUNT(DISTINCT l.id) as total_attempts,
                           COUNT(DISTINCT qa.id) as quiz_attempts,
                           AVG(CAST(l.correct AS FLOAT)) as success_rate,
                           AVG(q.bloom_level) as avg_bloom_level,
                           AVG(l.response_time) as avg_response_time,
                           AVG(qa.percentage) as avg_quiz_score,
                           MAX(qa.completed_at) as last_quiz_time
                    FROM {aiq_student} s 
                    JOIN {user} u ON s.userid = u.id 
                    LEFT JOIN {aiq_log} l ON s.userid = l.userid $course_filter_l
                    LEFT JOIN {aiq_question} q ON l.questionid = q.id
                    LEFT JOIN {aiq_quiz_attempt} qa ON s.userid = qa.userid $course_filter_qa
                    WHERE 1=1 $course_filter
                    GROUP BY s.id, u.firstname, u.lastname
                    ORDER BY s.ability DESC
                ");
                
                // Get quiz data
                $quizzes = array();
                if ($courseid > 0) {
                    $quizzes = $DB->get_records_sql("
                        SELECT tq.*, u.firstname, u.lastname,
                               COUNT(qa.id) as total_attempts,
                               COUNT(CASE WHEN qa.is_submitted = 1 THEN 1 END) as submitted_attempts,
                               AVG(qa.percentage) as avg_score
                        FROM {aiq_teacher_quiz} tq
                        JOIN {user} u ON tq.created_by = u.id
                        LEFT JOIN {aiq_quiz_attempt} qa ON tq.id = qa.quiz_id
                        WHERE tq.courseid = ? AND tq.is_active = 1
                        GROUP BY tq.id, u.firstname, u.lastname
                        ORDER BY tq.created_at DESC
                    ", array($courseid));
                }
                
                $content = self::generate_performance_document($students, $quizzes, $courseid);
                $course_name = $courseid > 0 ? $DB->get_field('course', 'shortname', array('id' => $courseid)) : 'All_Courses';
                $filename = 'performance_data_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $course_name) . '_' . date('Y-m-d_H-i-s') . '.rtf';
                
                echo json_encode(['content' => $content, 'filename' => $filename]);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Performance data download failed: ' . $ex->getMessage()]);
            }
            break;
            
        case 'download_quiz':
            try {
                $quiz_data = $data['quiz_data'] ?? [];
                $topic = $data['topic'] ?? 'quiz';
                $content = local_generative_pa_external::generate_quiz_document($quiz_data, $topic);
                echo json_encode(['content' => $content, 'filename' => 'quiz_results_' . date('Y-m-d_H-i-s') . '.rtf']);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['error' => 'Quiz download failed: ' . $ex->getMessage()]);
            }
            break;

        // Cache management actions
        case 'clear_generated_questions':
        case 'clear_old_questions':
        case 'clear_session_cache':
        case 'clear_course_questions':
            try {
                // Check if user has admin capabilities
                require_capability('moodle/site:config', context_system::instance());
                
                $response = admin_cache_manager::handle_cache_ajax($action, $data);
                echo json_encode($response);
            } catch (Exception $ex) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Cache management failed: ' . $ex->getMessage()]);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action']);
            break;
    }

    ob_end_flush();
} catch (Exception $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['error' => 'Unexpected server error: ' . $e->getMessage()]);
    ob_end_flush();
}
