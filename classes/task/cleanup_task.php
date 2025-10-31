<?php
/**
 * Scheduled task for AI Quiz Generator cleanup and optimization
 */

namespace block_aiquizgen\task;

defined('MOODLE_INTERNAL') || die();

class cleanup_task extends \core\task\scheduled_task {
    
    public function get_name() {
        return get_string('cleanup_task', 'block_aiquizgen');
    }
    
    public function execute() {
        global $CFG;
        
        require_once($CFG->dirroot . '/blocks/aiquizgen/cleanup.php');
        
        mtrace('Starting AI Quiz Generator cleanup...');
        
        // Clean old cached questions
        \aiq_cleanup::clean_cache();
        mtrace('Cleaned old cached questions');
        
        // Preload questions for active users
        \aiq_cleanup::preload_for_active_users();
        mtrace('Preloaded questions for active users');
        
        mtrace('AI Quiz Generator cleanup completed');
    }
}