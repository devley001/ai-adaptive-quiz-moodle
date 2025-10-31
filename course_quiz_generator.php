<?php
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/config_api.php');
require_once(__DIR__ . '/course_analyzer.php');
require_once(__DIR__ . '/classes/irt.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');

use block_aiquizgen\classes\irt;
use block_aiquizgen\classes\pedagogical_engine;

class course_quiz_generator {
    
    /**
     * Generate quiz for specific course section
     */
    public static function generate_section_quiz($courseid, $sectionid, $section_name, $question_count = 20, $difficulty = 'medium') {
        global $DB, $USER;
        
        // Get course content for the specific section
        $course_content = course_analyzer::get_detailed_course_content($courseid);
        $section_content = self::get_section_specific_content($courseid, $sectionid, $section_name);
        
        $questions = [];
        $apikey = 'YOUR_API_KEY_HERE';
        
        if (!empty($apikey)) {
            try {
                $questions = self::generate_ai_questions($section_name, $section_content, $question_count, $courseid, $sectionid, $difficulty);
            } catch (Exception $e) {
                error_log('AI Quiz Gen: Section quiz generation failed: ' . $e->getMessage());
            }
        }
        
        // Fallback to seeded questions if AI fails
        if (empty($questions)) {
            $questions = self::get_section_seeded_questions($section_name, $question_count, $courseid, $sectionid);
        }
        
        // Store quiz in database
        $quiz_id = self::store_course_quiz($courseid, $sectionid, $section_name, $questions);
        
        return $quiz_id;
    }
    
    /**
     * Generate AI questions for specific section
     */
    private static function generate_ai_questions($section_name, $section_content, $count, $courseid, $sectionid, $difficulty = 'medium') {
        $apikey = 'YOUR_API_KEY_HERE';
        
        // Determine the main technology focus
        $tech_focus = '';
        $section_lower = strtolower($section_name);
        if (strpos($section_lower, 'html') !== false || strpos($section_lower, 'css') !== false || strpos($section_lower, 'frontend') !== false) {
            $tech_focus = 'HTML and CSS';
        } elseif (strpos($section_lower, 'javascript') !== false || strpos($section_lower, 'js') !== false) {
            $tech_focus = 'JavaScript';
        } elseif (strpos($section_lower, 'react') !== false) {
            $tech_focus = 'React';
        } elseif (strpos($section_lower, 'node') !== false || strpos($section_lower, 'backend') !== false) {
            $tech_focus = 'Backend Development';
        } else {
            $tech_focus = $section_name;
        }
        
        $difficulty_prompt = self::get_difficulty_prompt($difficulty);
        
        $prompt = "Generate {$count} multiple choice questions EXCLUSIVELY about: {$tech_focus}\n\n"
                . "SECTION: {$section_name}\n"
                . "CONTENT: {$section_content}\n\n"
                . "DIFFICULTY LEVEL: {$difficulty_prompt}\n\n"
                . "CRITICAL REQUIREMENTS:\n"
                . "- ALL questions MUST be about {$tech_focus} ONLY\n"
                . "- If {$tech_focus} is 'HTML and CSS': Ask about HTML elements, CSS properties, selectors, layouts, responsive design\n"
                . "- If {$tech_focus} is 'JavaScript': Ask about JS syntax, functions, DOM manipulation, events, ES6+ features\n"
                . "- If {$tech_focus} is 'React': Ask about components, JSX, props, state, hooks, lifecycle methods\n"
                . "- NEVER ask about unrelated technologies or programming languages\n"
                . "- Focus on practical, real-world applications\n"
                . "- Use varied Bloom's taxonomy levels (1-6)\n"
                . "- {$difficulty_prompt}\n"
                . "- Provide 4 realistic and distinct answer options\n"
                . "- Include detailed explanations that teach the concept\n\n"
                . "Return ONLY valid JSON array: [{\"questiontext\":\"\",\"options\":[\"\",\"\",\"\",\"\"],\"correct_option\":0,\"explanation\":\"\",\"bloom_level\":3,\"difficulty\":0.0}]";

        $data = [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => 'You are an expert web development educator. Create quiz questions that are STRICTLY focused on the specific technology mentioned. If asked about HTML/CSS, create ONLY HTML and CSS questions. If asked about JavaScript, create ONLY JavaScript questions. Never mix technologies.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'max_tokens' => 2000,
            'temperature' => 0.6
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
            throw new Exception('OpenAI API request failed');
        }
        
        $obj = json_decode($res);
        if (!isset($obj->choices[0]->message->content)) {
            throw new Exception('Invalid API response');
        }
        
        $content = trim($obj->choices[0]->message->content);
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        
        $questions_data = json_decode($content, true);
        if (!is_array($questions_data)) {
            throw new Exception('Failed to parse questions JSON');
        }
        
        $questions = [];
        foreach ($questions_data as $qdata) {
            if (isset($qdata['questiontext'])) {
                $q = new stdClass();
                $q->questiontext = $qdata['questiontext'];
                $q->bloom_level = $qdata['bloom_level'] ?? 3;
                $q->difficulty = $qdata['difficulty'] ?? 0.0;
                $q->topic = $section_name;
                $q->assessment_type = 'formative';
                $q->createdby = 0;
                $q->courseid = $courseid;
                $q->sectionid = $sectionid;
                $q->section_name = $section_name;
                $q->options = json_encode($qdata['options']);
                $q->correct_option = intval($qdata['correct_option']);
                $q->explanation = $qdata['explanation'] ?? '';
                $q->answer_key = $qdata['options'][$q->correct_option] ?? '';
                
                $questions[] = $q;
            }
        }
        
        return $questions;
    }
    
    /**
     * Get difficulty-specific prompt
     */
    private static function get_difficulty_prompt($difficulty) {
        switch ($difficulty) {
            case 'easy':
                return 'Create EASY questions focusing on basic concepts, definitions, and simple recall (Bloom levels 1-2)';
            case 'medium':
                return 'Create MEDIUM difficulty questions requiring application and analysis (Bloom levels 2-4)';
            case 'hard':
                return 'Create HARD questions requiring synthesis, evaluation, and complex problem-solving (Bloom levels 4-6)';
            case 'irt':
                return 'Create questions with varied difficulty levels for adaptive testing (mix of all Bloom levels 1-6)';
            default:
                return 'Create questions with medium difficulty requiring application and analysis';
        }
    }
    
    /**
     * Get section-specific content
     */
    private static function get_section_specific_content($courseid, $sectionid, $section_name) {
        global $DB;
        
        $content = "SECTION: {$section_name}\n\n";
        
        // Get section summary
        if ($sectionid) {
            $section = $DB->get_record('course_sections', ['id' => $sectionid], 'summary');
            if ($section && !empty($section->summary)) {
                $content .= "DESCRIPTION: " . strip_tags($section->summary) . "\n\n";
            }
        }
        
        // Add section-specific learning content based on name
        $content .= self::get_section_learning_content($section_name);
        
        return $content;
    }
    
    /**
     * Get learning content based on section name
     */
    private static function get_section_learning_content($section_name) {
        $section_lower = strtolower($section_name);
        
        if (strpos($section_lower, 'html') !== false || strpos($section_lower, 'css') !== false || strpos($section_lower, 'frontend') !== false) {
            return "TOPICS:
• HTML5 semantic elements and structure
• CSS3 styling, selectors, and properties
• Responsive design with Flexbox and Grid
• CSS animations and transitions
• Web accessibility standards
• Cross-browser compatibility
• Modern CSS frameworks";
        }
        
        if (strpos($section_lower, 'javascript') !== false || strpos($section_lower, 'js') !== false) {
            return "TOPICS:
• JavaScript syntax and data types
• Functions, scope, and closures
• DOM manipulation and events
• ES6+ features (arrow functions, destructuring, modules)
• Asynchronous programming (Promises, async/await)
• Error handling and debugging
• JavaScript best practices";
        }
        
        if (strpos($section_lower, 'react') !== false) {
            return "TOPICS:
• React components and JSX
• Props and state management
• Event handling in React
• Component lifecycle methods
• React Hooks (useState, useEffect)
• Conditional rendering and lists
• React Router for navigation";
        }
        
        if (strpos($section_lower, 'node') !== false || strpos($section_lower, 'backend') !== false || strpos($section_lower, 'express') !== false) {
            return "TOPICS:
• Node.js runtime and modules
• Express.js framework setup
• RESTful API design and implementation
• Middleware and routing
• Request/response handling
• Authentication and authorization
• Error handling in Node.js";
        }
        
        if (strpos($section_lower, 'database') !== false || strpos($section_lower, 'mongodb') !== false || strpos($section_lower, 'mysql') !== false) {
            return "TOPICS:
• Database design principles
• SQL queries and operations
• NoSQL databases (MongoDB)
• Database relationships and normalization
• CRUD operations
• Database indexing and optimization
• Data modeling best practices";
        }
        
        return "TOPICS: General course content related to {$section_name}";
    }
    
    /**
     * Get seeded questions for section
     */
    private static function get_section_seeded_questions($section_name, $count, $courseid, $sectionid) {
        $section_lower = strtolower($section_name);
        $questions = [];
        
        if (strpos($section_lower, 'html') !== false || strpos($section_lower, 'css') !== false) {
            $questions = self::get_html_css_questions();
        } elseif (strpos($section_lower, 'javascript') !== false) {
            $questions = self::get_javascript_questions();
        } elseif (strpos($section_lower, 'react') !== false) {
            $questions = self::get_react_questions();
        } elseif (strpos($section_lower, 'node') !== false || strpos($section_lower, 'backend') !== false) {
            $questions = self::get_backend_questions();
        } else {
            $questions = self::get_general_web_questions();
        }
        
        // Convert to objects and add metadata
        $question_objects = [];
        foreach (array_slice($questions, 0, $count) as $q) {
            $obj = new stdClass();
            $obj->questiontext = $q['questiontext'];
            $obj->bloom_level = $q['bloom_level'];
            $obj->difficulty = $q['difficulty'];
            $obj->topic = $section_name;
            $obj->assessment_type = 'formative';
            $obj->createdby = 0;
            $obj->courseid = $courseid;
            $obj->sectionid = $sectionid;
            $obj->section_name = $section_name;
            $obj->options = $q['options'];
            $obj->correct_option = $q['correct_option'];
            $obj->explanation = $q['explanation'];
            $obj->answer_key = json_decode($q['options'])[$q['correct_option']];
            
            $question_objects[] = $obj;
        }
        
        return $question_objects;
    }
    
    /**
     * Store quiz in database
     */
    private static function store_course_quiz($courseid, $sectionid, $section_name, $questions) {
        global $DB, $USER;
        
        $question_ids = [];
        
        // Store questions
        foreach ($questions as $question) {
            $question->id = aiquizgen_insert_unique_record('aiq_question', $question);
            $question_ids[] = $question->id;
        }
        
        // Store quiz
        $quiz = new stdClass();
        $quiz->courseid = $courseid;
        $quiz->sectionid = $sectionid;
        $quiz->section_name = $section_name;
        $quiz->quiz_name = "AI Quiz: {$section_name}";
        $quiz->question_ids = json_encode($question_ids);
        $quiz->created_by = $USER->id ?? 0;
        $quiz->created_at = time();
        $quiz->is_active = 1;
        
        $quiz_id = aiquizgen_insert_unique_record('aiq_course_quiz', $quiz);
        if (!$quiz_id) {
            throw new Exception('Failed to create quiz record');
        }
        return $quiz_id;
    }
    
    /**
     * Get available quizzes for course
     */
    public static function get_course_quizzes($courseid) {
        global $DB;
        
        return $DB->get_records('aiq_course_quiz', 
            ['courseid' => $courseid, 'is_active' => 1], 
            'created_at DESC'
        );
    }
    
    /**
     * Record quiz attempt
     */
    public static function record_quiz_attempt($userid, $quiz_id, $courseid, $score, $max_score, $time_taken) {
        global $DB;
        
        // Get attempt number
        $attempt_count = $DB->count_records('aiq_quiz_attempt', 
            ['userid' => $userid, 'quiz_id' => $quiz_id]);
        
        $attempt = new stdClass();
        $attempt->userid = $userid;
        $attempt->quiz_id = $quiz_id;
        $attempt->courseid = $courseid;
        $attempt->score = $score;
        $attempt->max_score = $max_score;
        $attempt->percentage = ($max_score > 0) ? ($score / $max_score) * 100 : 0;
        $attempt->time_taken = $time_taken;
        $attempt->attempt_number = $attempt_count + 1;
        $attempt->completed_at = time();
        
        return aiquizgen_insert_unique_record('aiq_quiz_attempt', $attempt);
    }
    
    // Seeded question arrays
    private static function get_html_css_questions() {
        return [
            [
                'questiontext' => 'Which HTML5 element is used for the main content of a document?',
                'options' => json_encode(['<main>', '<content>', '<article>', '<section>']),
                'correct_option' => 0,
                'explanation' => 'The <main> element represents the main content of the document body.',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What CSS property is used to create flexible layouts?',
                'options' => json_encode(['display: flex', 'layout: flex', 'flex: true', 'flexible: yes']),
                'correct_option' => 0,
                'explanation' => 'The display: flex property creates a flexible container for responsive layouts.',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ]
        ];
    }
    
    private static function get_javascript_questions() {
        return [
            [
                'questiontext' => 'What is the difference between let and var in JavaScript?',
                'options' => json_encode(['let has block scope, var has function scope', 'let is faster', 'var is newer', 'No difference']),
                'correct_option' => 0,
                'explanation' => 'let has block scope and cannot be redeclared, while var has function scope.',
                'bloom_level' => 3,
                'difficulty' => 0.5
            ]
        ];
    }
    
    private static function get_react_questions() {
        return [
            [
                'questiontext' => 'What is JSX in React?',
                'options' => json_encode(['JavaScript XML syntax extension', 'Java Syntax Extension', 'JSON XML', 'JavaScript Extension']),
                'correct_option' => 0,
                'explanation' => 'JSX is a syntax extension for JavaScript that allows writing HTML-like code in React.',
                'bloom_level' => 2,
                'difficulty' => 0.0
            ]
        ];
    }
    
    private static function get_backend_questions() {
        return [
            [
                'questiontext' => 'What is Express.js used for?',
                'options' => json_encode(['Web application framework for Node.js', 'Database management', 'Frontend framework', 'Testing tool']),
                'correct_option' => 0,
                'explanation' => 'Express.js is a minimal web application framework for Node.js.',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ]
        ];
    }
    
    private static function get_general_web_questions() {
        return [
            [
                'questiontext' => 'What does HTTP stand for?',
                'options' => json_encode(['HyperText Transfer Protocol', 'High Tech Transfer Protocol', 'HyperText Transport Protocol', 'High Transfer Protocol']),
                'correct_option' => 0,
                'explanation' => 'HTTP stands for HyperText Transfer Protocol, used for web communication.',
                'bloom_level' => 1,
                'difficulty' => -1.0
            ]
        ];
    }
}
