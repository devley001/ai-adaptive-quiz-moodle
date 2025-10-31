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
    public static function generate_section_quiz($courseid, $sectionid, $section_name, $question_count = 5) {
        global $DB, $USER;
        
        // Clear existing questions for this section to force fresh generation
        $DB->delete_records('block_aiq_question', ['sectionid' => $sectionid, 'courseid' => $courseid]);
        
        // Get course content for the specific section
        $course_content = course_analyzer::get_detailed_course_content($courseid);
        $section_content = self::get_section_specific_content($courseid, $sectionid, $section_name);
        
        $questions = [];
        $apikey = 'YOUR_API_KEY_HERE';
        
        if (!empty($apikey)) {
            try {
                $questions = self::generate_ai_questions($section_name, $section_content, $question_count, $courseid, $sectionid);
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
     * Generate AI questions for specific section with strict topic enforcement
     */
    private static function generate_ai_questions($section_name, $section_content, $count, $courseid, $sectionid) {
        $apikey = 'YOUR_API_KEY_HERE';
        
        $unique_id = uniqid('section_', true);
        $timestamp = date('Y-m-d H:i:s');
        $random_seed = time() + rand(1000, 9999);
        
        $prompt = "Generate {$count} unique and non-repetitive multiple choice questions EXCLUSIVELY for: '{$section_name}'

SECTION CONTENT:
{$section_content}

STRICT REQUIREMENTS:
- Questions MUST be 100% focused on '{$section_name}' topics ONLY
- DO NOT include questions from other programming languages or frameworks
- If section is about HTML/CSS, ask ONLY about HTML/CSS (no JavaScript, React, Node.js, etc.)
- If section is about JavaScript, ask ONLY about JavaScript (no HTML/CSS, React, etc.)
- Use concepts and terminology specific to '{$section_name}'
- Vary Bloom's taxonomy levels (1-6)
- Include beginner to advanced difficulty
- 4 realistic options per question
- Detailed explanations
- Add variation and avoid repeating previous ones
- Reference ID: {$unique_id} | Timestamp: {$timestamp} | Seed: {$random_seed}

EXAMPLES FOR DIFFERENT SECTIONS:
- HTML/CSS: semantic elements, selectors, properties, flexbox, grid, responsive design
- JavaScript: variables, functions, DOM, events, ES6+, async programming
- React: components, JSX, props, state, hooks, lifecycle
- Backend: APIs, databases, server concepts, authentication

Return JSON array: [{\"questiontext\":\"\",\"options\":[\"\",\"\",\"\",\"\"],\"correct_option\":0,\"explanation\":\"\",\"bloom_level\":3,\"difficulty\":0.0}]";

        $data = [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => 'You are an expert educator who creates quiz questions for specific course sections. You MUST stay strictly within the topic boundaries provided. Never mix topics or include content from other sections. Create diverse, unique questions that avoid repetition.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'max_tokens' => 2000,
            'temperature' => 0.7  // Increased for more variety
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
                // Validate question is on topic and not duplicate
                if (!self::validate_question_topic($qdata['questiontext'], $section_name)) {
                    continue; // Skip off-topic questions
                }
                
                // Check for duplicates in current batch
                $is_duplicate = false;
                foreach ($questions as $existing_q) {
                    if (similar_text($qdata['questiontext'], $existing_q->questiontext, $percent) && $percent > 60) {
                        $is_duplicate = true;
                        break;
                    }
                }
                if ($is_duplicate) {
                    continue; // Skip duplicate questions
                }
                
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
     * Validate question is on the correct topic
     */
    private static function validate_question_topic($questiontext, $section_name) {
        $section_lower = strtolower($section_name);
        $question_lower = strtolower($questiontext);
        
        // HTML/CSS section validation
        if (strpos($section_lower, 'html') !== false || strpos($section_lower, 'css') !== false || strpos($section_lower, 'frontend') !== false) {
            // Should contain HTML/CSS keywords
            $html_css_keywords = ['html', 'css', 'element', 'tag', 'selector', 'property', 'style', 'flexbox', 'grid', 'responsive', 'semantic', 'div', 'span', 'class', 'id', 'margin', 'padding', 'border', 'color', 'font', 'display', 'position'];
            
            // Should NOT contain other framework keywords
            $forbidden_keywords = ['react', 'javascript', 'js', 'node', 'express', 'mongodb', 'api', 'function', 'variable', 'array', 'object', 'component', 'props', 'state', 'hook'];
            
            foreach ($forbidden_keywords as $forbidden) {
                if (strpos($question_lower, $forbidden) !== false) {
                    return false;
                }
            }
            
            foreach ($html_css_keywords as $keyword) {
                if (strpos($question_lower, $keyword) !== false) {
                    return true;
                }
            }
            return false;
        }
        
        // JavaScript section validation
        if (strpos($section_lower, 'javascript') !== false || strpos($section_lower, 'js') !== false) {
            $js_keywords = ['javascript', 'variable', 'function', 'array', 'object', 'dom', 'event', 'async', 'promise', 'callback', 'closure', 'scope', 'hoisting', 'prototype'];
            $forbidden_keywords = ['html', 'css', 'react', 'component', 'jsx', 'props', 'state'];
            
            foreach ($forbidden_keywords as $forbidden) {
                if (strpos($question_lower, $forbidden) !== false) {
                    return false;
                }
            }
            
            foreach ($js_keywords as $keyword) {
                if (strpos($question_lower, $keyword) !== false) {
                    return true;
                }
            }
            return false;
        }
        
        // React section validation
        if (strpos($section_lower, 'react') !== false) {
            $react_keywords = ['react', 'component', 'jsx', 'props', 'state', 'hook', 'usestate', 'useeffect', 'render', 'virtual dom'];
            
            foreach ($react_keywords as $keyword) {
                if (strpos($question_lower, $keyword) !== false) {
                    return true;
                }
            }
            return false;
        }
        
        return true; // Default to true for other sections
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
            $question->id = aiquizgen_insert_unique_record('block_aiq_question', $question);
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
        
        return aiquizgen_insert_unique_record('block_aiq_course_quiz', $quiz);
    }
    
    /**
     * Get available quizzes for course
     */
    public static function get_course_quizzes($courseid) {
        global $DB;
        
        return $DB->get_records('block_aiq_course_quiz', 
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
        $attempt_count = $DB->count_records('block_aiq_quiz_attempt', 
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
        
        return aiquizgen_insert_unique_record('block_aiq_quiz_attempt', $attempt);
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
            ],
            [
                'questiontext' => 'Which CSS selector targets elements with a specific class?',
                'options' => json_encode(['.classname', '#classname', 'classname', '*classname']),
                'correct_option' => 0,
                'explanation' => 'The dot (.) selector is used to target elements with a specific CSS class.',
                'bloom_level' => 1,
                'difficulty' => -0.5
            ],
            [
                'questiontext' => 'What does the CSS box model include?',
                'options' => json_encode(['Content, padding, border, margin', 'Width, height, color', 'Font, size, weight', 'Position, display, float']),
                'correct_option' => 0,
                'explanation' => 'The CSS box model consists of content, padding, border, and margin areas.',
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
            ],
            [
                'questiontext' => 'Which method adds an element to the end of a JavaScript array?',
                'options' => json_encode(['push()', 'pop()', 'shift()', 'unshift()']),
                'correct_option' => 0,
                'explanation' => 'The push() method adds elements to the end of an array.',
                'bloom_level' => 1,
                'difficulty' => -0.5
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
