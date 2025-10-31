<?php
namespace block_aiquizgen\classes;
defined('MOODLE_INTERNAL') || die();

class pedagogical_engine {
    
    /**
     * Determine target Bloom's level based on student ability (IRT integration)
     * Maps IRT ability levels to appropriate Bloom's taxonomy levels
     */
    public static function determine_target_bloom_level($ability) {
        // Map IRT ability (-3 to 3) to Bloom's levels (1-6)
        if ($ability < -2) return 1; // Remember
        if ($ability < -1) return 2; // Understand  
        if ($ability < 0) return 3;  // Apply
        if ($ability < 1) return 4;  // Analyze
        if ($ability < 2) return 5;  // Evaluate
        return 6; // Create
    }
    
    /**
     * Check if question is suitable for student's current Bloom level
     */
    public static function suitable_for_bloom($question, $target_level) {
        return intval($question->bloom_level) <= intval($target_level);
    }
    
    /**
     * Provide detailed feedback based on performance and cognitive level
     */
    public static function generate_feedback($correct, $bloom_level, $difficulty, $ability, $assessment_type = 'formative') {
        $bloom_labels = [
            1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 
            4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'
        ];
        
        $level_name = $bloom_labels[$bloom_level] ?? 'Unknown';
        $type_context = ($assessment_type === 'diagnostic') ? 'diagnostic assessment' : 'learning activity';
        
        if ($correct) {
            if ($difficulty > $ability) {
                return "Excellent! You successfully tackled a {$level_name}-level {$type_context} above your current ability. This demonstrates strong cognitive growth and readiness for advanced challenges.";
            } else {
                return "Good work on this {$level_name}-level {$type_context}. Your mastery indicates readiness for more complex cognitive tasks.";
            }
        } else {
            if ($assessment_type === 'diagnostic') {
                return "This {$level_name}-level diagnostic reveals areas for foundational strengthening. Focus on prerequisite concepts before advancing.";
            } else {
                if ($difficulty > $ability + 1) {
                    return "This {$level_name}-level question was quite challenging. Consider reviewing foundational concepts and practicing similar problems at lower cognitive levels.";
                } else {
                    return "Keep practicing {$level_name}-level skills. Focus on the problem-solving approach and cognitive strategies for this type of question.";
                }
            }
        }
    }
    
    /**
     * Analyze student strengths and weaknesses across Bloom's levels
     */
    public static function analyze_student_profile($userid) {
        global $DB;
        
        $performance_by_bloom = $DB->get_records_sql(
            "SELECT q.bloom_level, q.assessment_type,
                    COUNT(*) as total_attempts,
                    AVG(CAST(l.correct AS FLOAT)) as success_rate,
                    AVG(q.difficulty) as avg_difficulty,
                    AVG(l.response_time) as avg_response_time
             FROM {block_aiq_log} l
             JOIN {block_aiq_question} q ON l.questionid = q.id
             WHERE l.userid = ?
             GROUP BY q.bloom_level, q.assessment_type
             ORDER BY q.bloom_level",
            array($userid)
        );
        
        $analysis = array(
            'strengths' => array(),
            'weaknesses' => array(),
            'recommendations' => array(),
            'diagnostic_insights' => array()
        );
        
        foreach ($performance_by_bloom as $data) {
            $success_rate = $data->success_rate;
            $bloom_labels = [
                1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 
                4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'
            ];
            $level_name = $bloom_labels[$data->bloom_level] ?? "Level {$data->bloom_level}";
            
            if ($data->assessment_type === 'diagnostic') {
                if ($success_rate < 0.6) {
                    $analysis['diagnostic_insights'][] = "Foundational gaps identified in {$level_name} cognitive skills";
                    $analysis['recommendations'][] = "Complete prerequisite learning for {$level_name}-level tasks";
                }
            } else {
                if ($success_rate >= 0.8) {
                    $analysis['strengths'][] = $level_name;
                } elseif ($success_rate < 0.5) {
                    $analysis['weaknesses'][] = $level_name;
                    $analysis['recommendations'][] = "Intensive practice needed for {$level_name}-level cognitive skills";
                }
            }
        }
        
        return $analysis;
    }
}
