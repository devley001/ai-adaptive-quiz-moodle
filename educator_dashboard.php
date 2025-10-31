<?php
require_once(__DIR__ . '/../../config.php');
require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);

if ($courseid > 0) {
    $course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);
    require_login($course);
    $context = context_course::instance($courseid);
    require_capability('moodle/course:manageactivities', $context);
    $PAGE->set_context($context);
} else {
    require_capability('moodle/course:manageactivities', context_system::instance());
    $PAGE->set_context(context_system::instance());
}

$PAGE->set_url('/blocks/aiquizgen/educator_dashboard.php', array('courseid' => $courseid));
$PAGE->set_title('AI Adaptive Quiz - Educator Dashboard');
$PAGE->set_heading('Educator Dashboard');

echo $OUTPUT->header();

global $DB;

// Get course-specific or all student analytics
$course_filter = $courseid > 0 ? "AND s.courseid = $courseid" : "";
$course_filter_qa = $courseid > 0 ? "AND qa.courseid = $courseid" : "";
$course_filter_l = $courseid > 0 ? "AND l.courseid = $courseid" : "";

$students = $DB->get_records_sql("
    SELECT s.*, u.firstname, u.lastname, 
           COUNT(DISTINCT l.id) as total_attempts,
           COUNT(DISTINCT qa.id) as quiz_attempts,
           AVG(CAST(l.correct AS FLOAT)) as success_rate,
           AVG(q.bloom_level) as avg_bloom_level,
           AVG(l.response_time) as avg_response_time,
           AVG(qa.percentage) as avg_quiz_score,
           MAX(qa.completed_at) as last_quiz_time
    FROM {aiq_student} s 
    JOIN {user} u ON s.userid = u.id 
    LEFT JOIN {aiq_log} l ON s.userid = l.userid $course_filter_l
    LEFT JOIN {aiq_question} q ON l.questionid = q.id
    LEFT JOIN {aiq_quiz_attempt} qa ON s.userid = qa.userid $course_filter_qa
    WHERE 1=1 $course_filter
    GROUP BY s.id, u.firstname, u.lastname
    ORDER BY s.ability DESC
");

// Performance by Bloom's level
$bloom_performance = $DB->get_records_sql("
    SELECT q.bloom_level, 
           COUNT(*) as total_questions,
           AVG(CAST(l.correct AS FLOAT)) as success_rate
    FROM {aiq_log} l
    JOIN {aiq_question} q ON l.questionid = q.id
    WHERE 1=1 $course_filter_l
    GROUP BY q.bloom_level
    ORDER BY q.bloom_level
");

// Get teacher-generated quizzes for this course
$teacher_quizzes = array();
if ($courseid > 0) {
    $teacher_quizzes = $DB->get_records_sql("
        SELECT tq.*, u.firstname, u.lastname,
               COUNT(qa.id) as total_attempts,
               COUNT(CASE WHEN qa.is_submitted = 1 THEN 1 END) as submitted_attempts,
               AVG(qa.percentage) as avg_score
        FROM {aiq_teacher_quiz} tq
        JOIN {user} u ON tq.created_by = u.id
        LEFT JOIN {aiq_quiz_attempt} qa ON tq.id = qa.quiz_id
        WHERE tq.courseid = ? AND tq.is_active = 1
        GROUP BY tq.id, u.firstname, u.lastname
        ORDER BY tq.created_at DESC
    ", array($courseid));
}

// Get recent quiz results
$recent_quizzes = $DB->get_records_sql("
    SELECT qa.*, u.firstname, u.lastname, tq.quiz_name, tq.section_name
    FROM {aiq_quiz_attempt} qa
    JOIN {user} u ON qa.userid = u.id
    LEFT JOIN {aiq_teacher_quiz} tq ON qa.quiz_id = tq.id
    WHERE 1=1 $course_filter_qa
    ORDER BY qa.completed_at DESC
    LIMIT 20
");

// Get students who haven't submitted quizzes
$missing_submissions = array();
if ($courseid > 0) {
    $missing_submissions = $DB->get_records_sql("
        SELECT DISTINCT u.id, u.firstname, u.lastname, tq.quiz_name, tq.due_date, tq.id as quiz_id
        FROM {user} u
        JOIN {enrol} e ON e.courseid = ?
        JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = u.id
        CROSS JOIN {aiq_teacher_quiz} tq
        LEFT JOIN {aiq_quiz_attempt} qa ON qa.userid = u.id AND qa.quiz_id = tq.id
        WHERE tq.courseid = ? AND tq.is_active = 1 AND qa.id IS NULL
        ORDER BY u.lastname, u.firstname, tq.quiz_name
    ", array($courseid, $courseid));
}

echo '<div class="aiq-educator-dashboard">';
if ($courseid > 0) {
    echo '<h3>Educator Dashboard - ' . format_string($course->fullname) . '</h3>';
} else {
    echo '<h3>Educator Dashboard - All Courses</h3>';
}

// Teacher Quiz Management Section
if ($courseid > 0) {
    echo '<div class="dashboard-section">';
    echo '<h4>Quiz Management</h4>';
    echo '<div class="quiz-actions">';
    echo '<a href="' . new moodle_url('/blocks/aiquizgen/teacher_quiz_generator.php', array('courseid' => $courseid)) . '" class="btn btn-primary">📝 Generate New Quiz</a>';
    echo '<button id="download-performance-btn" class="btn btn-success">📊 Download Performance Data</button>';
    echo '</div>';
    
    // Show teacher-generated quizzes
    if (!empty($teacher_quizzes)) {
        echo '<h5>Your Generated Quizzes</h5>';
        echo '<table class="table table-bordered">';
        echo '<thead><tr><th>Quiz Name</th><th>Section</th><th>Created</th><th>Total Students</th><th>Submitted</th><th>Avg Score</th><th>Actions</th></tr></thead>';
        echo '<tbody>';
        
        foreach ($teacher_quizzes as $quiz) {
            $created_date = date('M j, Y', $quiz->created_at);
            $avg_score = $quiz->avg_score ? round($quiz->avg_score, 1) . '%' : 'N/A';
            
            echo '<tr>';
            echo '<td>' . htmlspecialchars($quiz->quiz_name) . '</td>';
            echo '<td>' . htmlspecialchars($quiz->section_name ?: 'General') . '</td>';
            echo '<td>' . $created_date . '</td>';
            echo '<td>' . $quiz->total_attempts . '</td>';
            echo '<td>' . $quiz->submitted_attempts . '</td>';
            echo '<td>' . $avg_score . '</td>';
            echo '<td><button class="btn btn-sm btn-info view-quiz-details" data-quiz-id="' . $quiz->id . '">View Details</button></td>';
            echo '</tr>';
        }
        
        echo '</tbody></table>';
    }
    echo '</div>';
    
    // Missing Submissions Section
    if (!empty($missing_submissions)) {
        echo '<div class="dashboard-section alert alert-warning">';
        echo '<h5>⚠️ Students Who Haven\'t Submitted Quizzes</h5>';
        echo '<table class="table table-sm">';
        echo '<thead><tr><th>Student</th><th>Quiz</th><th>Due Date</th><th>Status</th></tr></thead>';
        echo '<tbody>';
        
        foreach ($missing_submissions as $missing) {
            $due_status = 'Pending';
            if ($missing->due_date && $missing->due_date < time()) {
                $due_status = '<span class="text-danger">Overdue</span>';
            }
            $due_date = $missing->due_date ? date('M j, Y', $missing->due_date) : 'No due date';
            
            echo '<tr>';
            echo '<td>' . fullname($missing) . '</td>';
            echo '<td>' . htmlspecialchars($missing->quiz_name) . '</td>';
            echo '<td>' . $due_date . '</td>';
            echo '<td>' . $due_status . '</td>';
            echo '</tr>';
        }
        
        echo '</tbody></table>';
        echo '</div>';
    }
}

echo '<div class="dashboard-section">';
echo '<h4>Student Performance Overview</h4>';

// Student performance table
echo '<table class="table table-striped">';
echo '<thead><tr><th>Student</th><th>Ability Level</th><th>Quiz Attempts</th><th>Avg Quiz Score</th><th>Question Attempts</th><th>Success Rate</th><th>Avg Bloom Level</th><th>Progress Trend</th><th>Bloom\'s Profile</th></tr></thead>';
echo '<tbody>';

foreach ($students as $student) {
    $trend = get_progress_trend($student->userid);
    $success_rate = round(($student->success_rate ?? 0) * 100, 1);
    $avg_bloom = round($student->avg_bloom_level ?? 0, 1);
    $avg_quiz_score = round($student->avg_quiz_score ?? 0, 1);
    $last_activity = $student->last_quiz_time ? date('M j, Y', $student->last_quiz_time) : 'Never';
    
    echo '<tr>';
    $bloom_strengths = json_decode($student->bloom_strengths, true) ?? [];
    $bloom_weaknesses = json_decode($student->bloom_weaknesses, true) ?? [];
    
    echo '<tr>';
    echo '<td>' . fullname($student) . '</td>';
    echo '<td><span class="badge badge-info">' . round($student->ability, 2) . '</span></td>';
    echo '<td>' . ($student->quiz_attempts ?? 0) . '</td>';
    echo '<td>' . $avg_quiz_score . '%</td>';
    echo '<td>' . ($student->total_attempts ?? 0) . '</td>';
    echo '<td>' . $success_rate . '%</td>';
    echo '<td>' . $avg_bloom . '</td>';
    echo '<td>' . $trend . '</td>';
    echo '<td>';
    if (!empty($bloom_strengths)) {
        echo '<strong>Strengths:</strong> ' . implode(', ', $bloom_strengths) . '<br>';
    }
    if (!empty($bloom_weaknesses)) {
        echo '<strong>Weaknesses:</strong> ' . implode(', ', $bloom_weaknesses);
    }
    echo '</td>';
    echo '</tr>';
}

echo '</tbody></table>';
echo '</div>';

// Bloom's taxonomy performance chart
echo '<div class="dashboard-section">';
echo '<h4>Performance by Cognitive Level (Bloom\'s Taxonomy)</h4>';
echo '<table class="table table-bordered">';
echo '<thead><tr><th>Bloom Level</th><th>Cognitive Level</th><th>Total Questions</th><th>Success Rate</th></tr></thead>';
echo '<tbody>';

$bloom_labels = [1 => 'Remember', 2 => 'Understand', 3 => 'Apply', 4 => 'Analyze', 5 => 'Evaluate', 6 => 'Create'];

foreach ($bloom_performance as $bloom) {
    $level_name = $bloom_labels[$bloom->bloom_level] ?? 'Unknown';
    $success_rate = round($bloom->success_rate * 100, 1);
    
    echo '<tr>';
    echo '<td>' . $bloom->bloom_level . '</td>';
    echo '<td>' . $level_name . '</td>';
    echo '<td>' . $bloom->total_questions . '</td>';
    echo '<td>' . $success_rate . '%</td>';
    echo '</tr>';
}

echo '</tbody></table>';
echo '</div>';

// Recent Quiz Results
echo '<div class="dashboard-section">';
echo '<h4>Recent Quiz Results</h4>';
echo '<table class="table table-bordered">';
echo '<thead><tr><th>Student</th><th>Quiz</th><th>Section</th><th>Score</th><th>Percentage</th><th>Time Taken</th><th>Completed</th></tr></thead>';
echo '<tbody>';

foreach ($recent_quizzes as $quiz) {
    $student_name = fullname($quiz);
    $quiz_name = $quiz->quiz_name ?: 'Generated Quiz';
    $section_name = $quiz->section_name ?: 'N/A';
    $time_taken = $quiz->time_taken ? gmdate('i:s', $quiz->time_taken) : 'N/A';
    $completed = date('Y-m-d H:i', $quiz->completed_at);
    
    echo '<tr>';
    echo '<td>' . $student_name . '</td>';
    echo '<td>' . htmlspecialchars($quiz_name) . '</td>';
    echo '<td>' . htmlspecialchars($section_name) . '</td>';
    echo '<td>' . $quiz->score . '/' . $quiz->max_score . '</td>';
    echo '<td>' . round($quiz->percentage, 1) . '%</td>';
    echo '<td>' . $time_taken . '</td>';
    echo '<td>' . $completed . '</td>';
    echo '</tr>';
}

echo '</tbody></table>';
echo '</div>';
echo '</div>';

function get_progress_trend($userid) {
    global $DB;
    
    $recent_logs = $DB->get_records_sql("
        SELECT correct FROM {aiq_log} 
        WHERE userid = ? 
        ORDER BY timestamp DESC 
        LIMIT 5", 
        array($userid)
    );
    
    if (count($recent_logs) < 3) return '📊 Insufficient data';
    
    $correct_count = 0;
    foreach ($recent_logs as $log) {
        if ($log->correct) $correct_count++;
    }
    
    $rate = $correct_count / count($recent_logs);
    if ($rate >= 0.8) return '📈 Improving';
    if ($rate >= 0.4) return '📊 Stable';
    return '📉 Needs attention';
}

// Add JavaScript for download functionality
echo '<script>
document.getElementById("download-performance-btn")?.addEventListener("click", function() {
    const courseid = ' . ($courseid ?: 0) . ';
    
    fetch("' . new moodle_url('/blocks/aiquizgen/ajax.php') . '", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "download_performance_data",
            courseid: courseid
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.error) {
            alert("Download failed: " + data.error);
            return;
        }
        
        const blob = new Blob([data.content], { type: "application/rtf" });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = data.filename || "performance_data.rtf";
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
    })
    .catch(error => {
        alert("Download failed: " + error.message);
    });
});
</script>';

echo '<style>
.aiq-educator-dashboard { max-width: 1200px; margin: 0 auto; padding: 20px; }
.dashboard-section { margin: 30px 0; padding: 20px; background: #f8f9fa; border-radius: 8px; }
.quiz-actions { margin: 15px 0; }
.quiz-actions .btn { margin-right: 10px; }
.btn { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-primary { background: #007bff; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-info { background: #17a2b8; color: white; }
.btn-sm { padding: 4px 8px; font-size: 0.875em; }
.table { width: 100%; border-collapse: collapse; margin: 15px 0; }
.table th, .table td { padding: 8px 12px; border: 1px solid #ddd; text-align: left; }
.table th { background: #f8f9fa; font-weight: bold; }
.table-striped tbody tr:nth-child(odd) { background: #f9f9f9; }
.table-bordered { border: 1px solid #ddd; }
.badge { display: inline-block; padding: 0.25em 0.4em; font-size: 75%; font-weight: 700; border-radius: 0.25rem; }
.badge-info { color: #fff; background-color: #17a2b8; }
.alert { padding: 12px 20px; border-radius: 5px; margin: 10px 0; }
.alert-warning { background-color: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
.text-danger { color: #dc3545; }
</style>';

echo $OUTPUT->footer();
