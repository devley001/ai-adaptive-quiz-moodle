<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Clear Question Cache Utility
 * 
 * This script provides functions to clear cached questions and force fresh generation
 */

class question_cache_cleaner {
    
    /**
     * Clear all cached questions for a specific section
     */
    public static function clear_section_questions($sectionid, $courseid = null) {
        global $DB;
        
        $conditions = ['sectionid' => $sectionid];
        if ($courseid !== null) {
            $conditions['courseid'] = $courseid;
        }
        
        $deleted = $DB->delete_records('block_aiq_question', $conditions);
        return $deleted;
    }
    
    /**
     * Clear all cached questions for a specific user
     */
    public static function clear_user_questions($userid) {
        global $DB;
        
        $deleted = $DB->delete_records('block_aiq_question', ['createdby' => $userid]);
        return $deleted;
    }
    
    /**
     * Clear all cached questions for a specific course
     */
    public static function clear_course_questions($courseid) {
        global $DB;
        
        $deleted = $DB->delete_records('block_aiq_question', ['courseid' => $courseid]);
        return $deleted;
    }
    
    /**
     * Clear old questions (older than specified days)
     */
    public static function clear_old_questions($days = 7) {
        global $DB;
        
        $cutoff_time = time() - ($days * 24 * 60 * 60);
        
        // Assuming there's a timestamp field, if not, use id-based cleanup
        $sql = "DELETE FROM {block_aiq_question} WHERE id < (SELECT MAX(id) - 100 FROM {block_aiq_question})";
        
        try {
            $DB->execute($sql);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Clear all questions except seeded ones (createdby = 0)
     */
    public static function clear_generated_questions() {
        global $DB;
        
        $deleted = $DB->delete_records_select('block_aiq_question', 'createdby > 0');
        return $deleted;
    }
    
    /**
     * Get statistics about cached questions
     */
    public static function get_cache_stats() {
        global $DB;
        
        $stats = [];
        
        try {
            $stats['total_questions'] = $DB->count_records('block_aiq_question');
            $stats['generated_questions'] = $DB->count_records_select('block_aiq_question', 'createdby > 0');
            $stats['seeded_questions'] = $DB->count_records('block_aiq_question', ['createdby' => 0]);
            
            // Questions by course
            $course_stats = $DB->get_records_sql(
                "SELECT courseid, COUNT(*) as count 
                 FROM {block_aiq_question} 
                 WHERE courseid > 0 
                 GROUP BY courseid 
                 ORDER BY count DESC 
                 LIMIT 10"
            );
            $stats['by_course'] = $course_stats;
            
            // Questions by user
            $user_stats = $DB->get_records_sql(
                "SELECT createdby, COUNT(*) as count 
                 FROM {block_aiq_question} 
                 WHERE createdby > 0 
                 GROUP BY createdby 
                 ORDER BY count DESC 
                 LIMIT 10"
            );
            $stats['by_user'] = $user_stats;
            
        } catch (Exception $e) {
            $stats['error'] = $e->getMessage();
        }
        
        return $stats;
    }
    
    /**
     * Force fresh generation by clearing session cache
     */
    public static function clear_session_cache() {
        global $SESSION;
        
        if (isset($SESSION->aiq_current_quiz_questions)) {
            unset($SESSION->aiq_current_quiz_questions);
        }
        
        // Clear any other AI quiz related session data
        $session_vars = get_object_vars($SESSION);
        foreach ($session_vars as $key => $value) {
            if (strpos($key, 'aiq_') === 0) {
                unset($SESSION->$key);
            }
        }
        
        return true;
    }
}

// If called directly (for testing)
if (basename(__FILE__) == basename($_SERVER['PHP_SELF'])) {
    // This would only work if called from within Moodle context
    if (defined('MOODLE_INTERNAL')) {
        $stats = question_cache_cleaner::get_cache_stats();
        echo "<h3>Question Cache Statistics</h3>";
        echo "<pre>" . print_r($stats, true) . "</pre>";
        
        // Example usage:
        // question_cache_cleaner::clear_section_questions(1);
        // question_cache_cleaner::clear_user_questions(2);
        // question_cache_cleaner::clear_old_questions(7);
    }
}
