<?php
/**
 * Cleanup script for AI Quiz Generator
 * Manages cached and preloaded questions for optimal performance
 */

defined('MOODLE_INTERNAL') || die();

class aiq_cleanup {
    
    /**
     * Clean old cached questions (older than 24 hours)
     */
    public static function clean_cache() {
        global $DB;
        
        $cutoff = time() - (24 * 3600); // 24 hours ago
        
        // Clean cached questions
        $DB->delete_records_select('block_aiq_question', 
            "topic LIKE 'cache_%' AND difficulty < ?", array($cutoff));
        
        // Clean old preloaded questions that haven't been used
        $DB->delete_records_select('block_aiq_question', 
            "topic LIKE 'preload_%' AND difficulty < ?", array($cutoff - (7 * 24 * 3600))); // 7 days
    }
    
    /**
     * Preload questions for active users
     */
    public static function preload_for_active_users() {
        global $DB;
        
        // Get users who have been active in the last hour
        $active_users = $DB->get_records_sql(
            "SELECT DISTINCT userid FROM {block_aiq_log} 
             WHERE timestamp > ?", 
            array(time() - 3600)
        );
        
        foreach ($active_users as $user) {
            // Check if user needs more preloaded questions
            $count = $DB->count_records_sql(
                "SELECT COUNT(*) FROM {block_aiq_question} q
                 LEFT JOIN {block_aiq_log} l ON q.id = l.questionid AND l.userid = ?
                 WHERE q.topic LIKE 'preload_%' AND l.id IS NULL",
                array($user->userid)
            );
            
            if ($count < 2) {
                // Generate more questions for this user
                self::generate_preload_questions($user->userid);
            }
        }
    }
    
    private static function generate_preload_questions($userid) {
        global $DB;
        
        // Get user's recent course activity
        $recent_course = $DB->get_record_sql(
            "SELECT courseid FROM {block_aiq_log} l
             JOIN {block_aiq_question} q ON l.questionid = q.id
             WHERE l.userid = ? AND l.timestamp > ?
             ORDER BY l.timestamp DESC LIMIT 1",
            array($userid, time() - (7 * 24 * 3600))
        );
        
        $courseid = $recent_course ? $recent_course->courseid : 1;
        
        // Use the external lib function to generate batch
        require_once(__DIR__ . '/externallib.php');
        local_generative_pa_external::generate_batch_questions($userid, $courseid, 'general', 3);
    }
}
