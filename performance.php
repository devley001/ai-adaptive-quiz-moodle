<?php
/**
 * Performance monitoring for AI Quiz Generator
 */

defined('MOODLE_INTERNAL') || die();

class aiq_performance {
    
    public static function log_generation_time($start_time, $method = 'unknown') {
        $duration = microtime(true) - $start_time;
        
        // Log to file for monitoring
        $log_entry = date('Y-m-d H:i:s') . " - Method: {$method}, Duration: " . round($duration, 3) . "s\n";
        file_put_contents(__DIR__ . '/performance.log', $log_entry, FILE_APPEND | LOCK_EX);
        
        return $duration;
    }
    
    public static function get_performance_stats() {
        global $DB;
        
        $stats = array();
        
        // Count cached questions
        $stats['cached_questions'] = $DB->count_records_select('block_aiq_question', "topic LIKE 'cache_%'");
        
        // Count preloaded questions
        $stats['preloaded_questions'] = $DB->count_records_select('block_aiq_question', "topic LIKE 'preload_%'");
        
        // Count seeded questions
        $stats['seeded_questions'] = $DB->count_records('block_aiq_question', array('createdby' => 0));
        
        // Average response time from logs
        $avg_time = $DB->get_field_sql(
            "SELECT AVG(response_time) FROM {block_aiq_log} WHERE timestamp > ?",
            array(time() - (24 * 3600))
        );
        $stats['avg_response_time'] = round($avg_time ?: 0, 2);
        
        return $stats;
    }
}
