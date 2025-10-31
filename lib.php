<?php
defined('MOODLE_INTERNAL') || die();

function aiquizgen_add_instance($aiquizgen, $mform = null) {
    global $DB;
    
    $aiquizgen->timecreated = time();
    $aiquizgen->timemodified = time();
    
    return aiquizgen_insert_unique_record('aiquizgen', $aiquizgen);
}

function aiquizgen_update_instance($aiquizgen, $mform = null) {
    global $DB;
    
    $aiquizgen->timemodified = time();
    $aiquizgen->id = $aiquizgen->instance;
    
    return $DB->update_record('aiquizgen', $aiquizgen);
}

function aiquizgen_delete_instance($id) {
    global $DB;
    
    if (!$aiquizgen = $DB->get_record('aiquizgen', array('id' => $id))) {
        return false;
    }
    
    // Delete related records
    $DB->delete_records('aiq_quiz_attempt', array('aiquizgenid' => $id));
    $DB->delete_records('aiq_log', array('aiquizgenid' => $id));
    $DB->delete_records('aiquizgen', array('id' => $id));
    
    return true;
}

function aiquizgen_supports($feature) {
    switch($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        default:
            return null;
    }
}
