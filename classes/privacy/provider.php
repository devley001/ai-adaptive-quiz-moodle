<?php
namespace block_aiquizgen\privacy;
defined('MOODLE_INTERNAL') || die();
use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for block_aiquizgen.
 */
class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection) : collection {
        $collection->add_database_table('block_aiq_student', [
            'userid' => 'userid',
            'ability' => 'ability',
            'lastupdate' => 'lastupdate'
        ], 'privacy:metadata:block_aiq_student');
        $collection->add_database_table('block_aiq_log', [
            'userid' => 'userid',
            'questionid' => 'questionid',
            'correct' => 'correct',
            'timestamp' => 'timestamp'
        ], 'privacy:metadata:block_aiq_log');
        return $collection;
    }

    public static function _get_users_in_context($context, $useridfield) {
        return array();
    }

    public static function export_user_data(writer $writer, \core_privacy\local\request\user $user) {
        $writer->with_context(\context_system::instance())->export_data([], []);
    }

    public static function delete_data_for_user(\core_privacy\local\request\user $user) {
        global $DB;
        $DB->delete_records('block_aiq_student', array('userid' => $user->id));
        $DB->delete_records('block_aiq_log', array('userid' => $user->id));
    }
}
