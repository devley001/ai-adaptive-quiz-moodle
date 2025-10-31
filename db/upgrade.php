<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade function for mod_aiquizgen
 *
 * @param int $oldversion
 * @return bool true on success
 */
function xmldb_aiquizgen_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    // === 1️⃣ Fresh install / initial tables ===
    if ($oldversion < 2025102950) {
        // Create aiq_question table
        $table = new xmldb_table('aiq_question');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('questiontext', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('bloom_level', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '3');
            $table->add_field('difficulty', XMLDB_TYPE_NUMBER, '10,5', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('topic', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('correct_option', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
            $table->add_field('answer_key', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('explanation', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('assessment_type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'formative');
            $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }

        // Create aiq_student table
        $table = new xmldb_table('aiq_student');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('ability', XMLDB_TYPE_NUMBER, '10,5', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('lastupdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }

        // Create aiq_log table
        $table = new xmldb_table('aiq_log');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('correct', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('response_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timestamp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2025102950, 'aiquizgen');
    }

    // === 2️⃣ Course-based fields (2025103000) ===
    if ($oldversion < 2025103000) {
        // Add new columns if not exist
        $tables = ['aiq_question', 'aiq_student', 'aiq_log'];

        foreach ($tables as $tablename) {
            $table = new xmldb_table($tablename);

            $newfields = [
                'courseid' => [XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'],
                'sectionid' => [XMLDB_TYPE_INTEGER, '10', null, null, null, null],
                'section_name' => [XMLDB_TYPE_CHAR, '255', null, null, null, null]
            ];

            foreach ($newfields as $name => $params) {
                $field = new xmldb_field($name, ...$params);
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }

        // Create aiq_course_quiz table
        $table = new xmldb_table('aiq_course_quiz');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('section_name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('quiz_name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('question_ids', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('created_by', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('created_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('is_active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }

        // Create aiq_quiz_attempt table
        $table = new xmldb_table('aiq_quiz_attempt');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('quiz_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('score', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('max_score', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('percentage', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('time_taken', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('attempt_number', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('completed_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2025103000, 'aiquizgen');
    }

    // === 3️⃣ Add visible_to_students field (2025103038) ===
    if ($oldversion < 2025103038) {
        $table = new xmldb_table('aiquizgen');
        $field = new xmldb_field('visible_to_students', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        
        upgrade_mod_savepoint(true, 2025103038, 'aiquizgen');
    }
    
    // === 4️⃣ Add teacher quiz tables and enhanced quiz attempt tracking (2025103100) ===
    if ($oldversion < 2025103100) {
        // Create aiq_teacher_quiz table
        $table = new xmldb_table('aiq_teacher_quiz');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('section_name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('quiz_name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('quiz_description', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('question_count', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '5');
            $table->add_field('difficulty', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'medium');
            $table->add_field('question_ids', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('created_by', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('created_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('is_active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('due_date', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        
        // Create aiq_quiz_response table
        $table = new xmldb_table('aiq_quiz_response');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('attempt_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('quiz_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('question_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('user_answer', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
            $table->add_field('is_correct', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('response_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timestamp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_table($table);
        }
        
        // Add new fields to aiq_quiz_attempt table
        $table = new xmldb_table('aiq_quiz_attempt');
        
        $newfields = [
            'sectionid' => [XMLDB_TYPE_INTEGER, '10', null, null, null, null],
            'section_name' => [XMLDB_TYPE_CHAR, '255', null, null, null, null],
            'is_submitted' => [XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1'],
            'submitted_late' => [XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0']
        ];
        
        foreach ($newfields as $name => $params) {
            $field = new xmldb_field($name, ...$params);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        
        // Add aiquizgenid field to aiq_log table for better tracking
        $table = new xmldb_table('aiq_log');
        $field = new xmldb_field('aiquizgenid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        
        // Add bloom_strengths and bloom_weaknesses to aiq_student table
        $table = new xmldb_table('aiq_student');
        $newfields = [
            'bloom_strengths' => [XMLDB_TYPE_TEXT, null, null, null, null, null],
            'bloom_weaknesses' => [XMLDB_TYPE_TEXT, null, null, null, null, null]
        ];
        
        foreach ($newfields as $name => $params) {
            $field = new xmldb_field($name, ...$params);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        
        upgrade_mod_savepoint(true, 2025103100, 'aiquizgen');
    }

    return true;
}
