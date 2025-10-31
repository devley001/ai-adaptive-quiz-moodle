<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/db/upgrade.php');

require_login();
require_capability('moodle/site:config', context_system::instance());

$PAGE->set_url('/mod/aiquizgen/install_mod.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Install AI Quiz Generator Mod');
$PAGE->set_heading('Install AI Quiz Generator Mod');

echo $OUTPUT->header();

echo '<h2>Installing AI Quiz Generator as Activity Module</h2>';

try {
    // Run the upgrade script to create tables
    xmldb_aiquizgen_upgrade(0);
    
    echo '<div class="alert alert-success">';
    echo '<h4>✅ Installation Successful!</h4>';
    echo '<p>The AI Quiz Generator has been successfully converted to an activity module.</p>';
    echo '<p><strong>Next steps:</strong></p>';
    echo '<ul>';
    echo '<li>Go to Site Administration → Plugins → Activity modules → Manage activities</li>';
    echo '<li>Enable the "AI Adaptive Quiz" module if it\'s not already enabled</li>';
    echo '<li>Add the activity to any course from the "Add an activity or resource" menu</li>';
    echo '</ul>';
    echo '</div>';
    
    echo '<div class="alert alert-info">';
    echo '<h5>📋 Database Tables Created:</h5>';
    echo '<ul>';
    echo '<li><code>aiquizgen</code> - Main activity instances</li>';
    echo '<li><code>aiq_question</code> - Generated questions</li>';
    echo '<li><code>aiq_student</code> - Student ability tracking</li>';
    echo '<li><code>aiq_log</code> - Quiz attempt logs</li>';
    echo '<li><code>aiq_course_quiz</code> - Course-specific quizzes</li>';
    echo '<li><code>aiq_quiz_attempt</code> - Student quiz attempts</li>';
    echo '</ul>';
    echo '</div>';
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger">';
    echo '<h4>❌ Installation Failed</h4>';
    echo '<p>Error: ' . $e->getMessage() . '</p>';
    echo '</div>';
}

echo '<p><a href="' . new moodle_url('/admin/modules.php', ['sesskey' => sesskey()]) . '" class="btn btn-primary">Go to Module Management</a></p>';

echo $OUTPUT->footer();
