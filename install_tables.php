<?php
require_once(__DIR__ . '/../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

echo "<h2>AI Quiz Generator - Database Table Installation</h2>";

$dbman = $DB->get_manager();

// Create block_aiq_question table
if (!$dbman->table_exists('block_aiq_question')) {
    $table = new xmldb_table('block_aiq_question');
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
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_question</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_question</p>";
}

// Create block_aiq_student table
if (!$dbman->table_exists('block_aiq_student')) {
    $table = new xmldb_table('block_aiq_student');
    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('ability', XMLDB_TYPE_NUMBER, '10,5', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('lastupdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_student</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_student</p>";
}

// Create block_aiq_log table
if (!$dbman->table_exists('block_aiq_log')) {
    $table = new xmldb_table('block_aiq_log');
    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('correct', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('response_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
    $table->add_field('timestamp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_log</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_log</p>";
}

echo "<h3>Installation Complete!</h3>";
echo "<p>You can now use the AI Quiz Generator. <a href='" . $CFG->wwwroot . "'>Return to Moodle</a></p>";<?php
require_once(__DIR__ . '/../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

echo "<h2>AI Quiz Generator - Database Table Installation</h2>";

$dbman = $DB->get_manager();

// Create block_aiq_question table
if (!$dbman->table_exists('block_aiq_question')) {
    $table = new xmldb_table('block_aiq_question');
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
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_question</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_question</p>";
}

// Create block_aiq_student table
if (!$dbman->table_exists('block_aiq_student')) {
    $table = new xmldb_table('block_aiq_student');
    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('ability', XMLDB_TYPE_NUMBER, '10,5', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('lastupdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_student</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_student</p>";
}

// Create block_aiq_log table
if (!$dbman->table_exists('block_aiq_log')) {
    $table = new xmldb_table('block_aiq_log');
    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
    $table->add_field('correct', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('response_time', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
    $table->add_field('timestamp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
    
    $dbman->create_table($table);
    echo "<p>✅ Created table: block_aiq_log</p>";
} else {
    echo "<p>⚠️ Table already exists: block_aiq_log</p>";
}

echo "<h3>Installation Complete!</h3>";
echo "<p>You can now use the AI Quiz Generator. <a href='" . $CFG->wwwroot . "'>Return to Moodle</a></p>";
