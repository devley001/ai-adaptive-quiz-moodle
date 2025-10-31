<?php
/**
 * Seed sample questions for demonstration of the AI Adaptive Quiz system
 * This demonstrates the integration of Bloom's Taxonomy and IRT
 */

require_once(__DIR__ . '/../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

global $DB;

// Sample questions across different Bloom's levels and difficulties
$sample_questions = array(
    // Remember level (Bloom 1) - Easy to Medium difficulty
    array(
        'questiontext' => 'Define a binary tree in computer science.',
        'bloom_level' => 1,
        'difficulty' => -2.0,
        'assessment_type' => 'diagnostic',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'What is the time complexity of accessing an element in an array by index?',
        'bloom_level' => 1,
        'difficulty' => -1.5,
        'assessment_type' => 'diagnostic',
        'createdby' => 2
    ),
    
    // Understand level (Bloom 2) - Easy to Medium difficulty  
    array(
        'questiontext' => 'Explain the difference between a stack and a queue data structure.',
        'bloom_level' => 2,
        'difficulty' => -1.0,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'Describe how a hash table resolves collisions using chaining.',
        'bloom_level' => 2,
        'difficulty' => -0.5,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    
    // Apply level (Bloom 3) - Medium difficulty
    array(
        'questiontext' => 'Implement a function to reverse a linked list iteratively.',
        'bloom_level' => 3,
        'difficulty' => 0.0,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'Write pseudocode for binary search algorithm.',
        'bloom_level' => 3,
        'difficulty' => 0.5,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    
    // Analyze level (Bloom 4) - Medium to Hard difficulty
    array(
        'questiontext' => 'Compare the space-time tradeoffs between merge sort and quicksort algorithms.',
        'bloom_level' => 4,
        'difficulty' => 1.0,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'Analyze why a balanced binary search tree is preferred over an unbalanced one.',
        'bloom_level' => 4,
        'difficulty' => 1.5,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    
    // Evaluate level (Bloom 5) - Hard difficulty
    array(
        'questiontext' => 'Evaluate the effectiveness of different graph traversal algorithms for finding shortest paths.',
        'bloom_level' => 5,
        'difficulty' => 2.0,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'Assess the suitability of different sorting algorithms for large datasets with memory constraints.',
        'bloom_level' => 5,
        'difficulty' => 2.5,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    
    // Create level (Bloom 6) - Hard difficulty
    array(
        'questiontext' => 'Design a new data structure that combines the benefits of arrays and linked lists.',
        'bloom_level' => 6,
        'difficulty' => 2.8,
        'assessment_type' => 'formative',
        'createdby' => 2
    ),
    array(
        'questiontext' => 'Create an algorithm to detect cycles in a directed graph and justify your approach.',
        'bloom_level' => 6,
        'difficulty' => 3.0,
        'assessment_type' => 'formative',
        'createdby' => 2
    )
);

echo "<h2>Seeding AI Adaptive Quiz Questions</h2>";
echo "<p>This will populate the database with sample questions across all Bloom's taxonomy levels.</p>";

$inserted = 0;
foreach ($sample_questions as $question) {
    // Check if question already exists
    $existing = $DB->get_record('block_aiq_question', 
        array('questiontext' => $question['questiontext']), 
        'id', IGNORE_MISSING);
    
    if (!$existing) {
        $question_obj = new stdClass();
        $question_obj->questiontext = $question['questiontext'];
        $question_obj->bloom_level = $question['bloom_level'];
        $question_obj->difficulty = $question['difficulty'];
        $question_obj->assessment_type = $question['assessment_type'];
        $question_obj->createdby = $question['createdby'];
        
        $id = aiquizgen_insert_unique_record('block_aiq_question', $question_obj);
        if ($id) {
            $inserted++;
            echo "<div style='color: green;'>✓ Inserted: " . htmlspecialchars($question['questiontext']) . 
                 " (Bloom: {$question['bloom_level']}, Difficulty: {$question['difficulty']}, Type: {$question['assessment_type']})</div>";
        }
    } else {
        echo "<div style='color: orange;'>- Skipped (exists): " . htmlspecialchars($question['questiontext']) . "</div>";
    }
}

echo "<br><strong>Summary: {$inserted} new questions inserted.</strong>";
echo "<br><a href='" . new moodle_url('/') . "'>Return to Moodle</a>";
