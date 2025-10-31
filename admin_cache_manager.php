<?php
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/clear_question_cache.php');

/**
 * Admin Cache Manager Interface
 * 
 * Provides a simple interface for administrators to manage question caching
 */

class admin_cache_manager {
    
    /**
     * Generate the cache management interface HTML
     */
    public static function render_cache_interface() {
        global $DB, $OUTPUT;
        
        $html = '<div class="aiq-cache-manager">';
        $html .= '<h4>AI Quiz Question Cache Manager</h4>';
        
        // Get cache statistics
        $stats = question_cache_cleaner::get_cache_stats();
        
        // Display statistics
        $html .= '<div class="cache-stats">';
        $html .= '<h5>Cache Statistics</h5>';
        $html .= '<table class="table table-bordered">';
        $html .= '<tr><td><strong>Total Questions:</strong></td><td>' . ($stats['total_questions'] ?? 0) . '</td></tr>';
        $html .= '<tr><td><strong>Generated Questions:</strong></td><td>' . ($stats['generated_questions'] ?? 0) . '</td></tr>';
        $html .= '<tr><td><strong>Seeded Questions:</strong></td><td>' . ($stats['seeded_questions'] ?? 0) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        // Cache management buttons
        $html .= '<div class="cache-actions mt-3">';
        $html .= '<h5>Cache Management Actions</h5>';
        $html .= '<div class="btn-group-vertical">';
        
        $html .= '<button class="btn btn-warning mb-2" onclick="clearGeneratedQuestions()">';
        $html .= '<i class="fa fa-refresh"></i> Clear All Generated Questions (Force Fresh Generation)';
        $html .= '</button>';
        
        $html .= '<button class="btn btn-info mb-2" onclick="clearOldQuestions()">';
        $html .= '<i class="fa fa-clock-o"></i> Clear Old Questions (7+ days)';
        $html .= '</button>';
        
        $html .= '<button class="btn btn-primary mb-2" onclick="clearSessionCache()">';
        $html .= '<i class="fa fa-user"></i> Clear Session Cache';
        $html .= '</button>';
        
        $html .= '<button class="btn btn-success mb-2" onclick="refreshStats()">';
        $html .= '<i class="fa fa-bar-chart"></i> Refresh Statistics';
        $html .= '</button>';
        
        $html .= '</div>';
        $html .= '</div>';
        
        // Course-specific management
        if (!empty($stats['by_course'])) {
            $html .= '<div class="course-cache mt-4">';
            $html .= '<h5>Questions by Course</h5>';
            $html .= '<table class="table table-striped">';
            $html .= '<thead><tr><th>Course ID</th><th>Question Count</th><th>Action</th></tr></thead>';
            $html .= '<tbody>';
            
            foreach ($stats['by_course'] as $course_stat) {
                $html .= '<tr>';
                $html .= '<td>' . $course_stat->courseid . '</td>';
                $html .= '<td>' . $course_stat->count . '</td>';
                $html .= '<td><button class="btn btn-sm btn-danger" onclick="clearCourseQuestions(' . $course_stat->courseid . ')">Clear</button></td>';
                $html .= '</tr>';
            }
            
            $html .= '</tbody></table>';
            $html .= '</div>';
        }
        
        // JavaScript for cache management
        $html .= '<script>
        function clearGeneratedQuestions() {
            if (confirm("This will clear all AI-generated questions and force fresh generation. Continue?")) {
                fetch("' . new moodle_url('/blocks/aiquizgen/ajax.php') . '", {
                    method: "POST",
                    headers: {"Content-Type": "application/json"},
                    body: JSON.stringify({action: "clear_generated_questions"})
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message || "Generated questions cleared successfully");
                    location.reload();
                })
                .catch(error => {
                    alert("Error: " + error.message);
                });
            }
        }
        
        function clearOldQuestions() {
            if (confirm("This will clear questions older than 7 days. Continue?")) {
                fetch("' . new moodle_url('/blocks/aiquizgen/ajax.php') . '", {
                    method: "POST",
                    headers: {"Content-Type": "application/json"},
                    body: JSON.stringify({action: "clear_old_questions"})
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message || "Old questions cleared successfully");
                    location.reload();
                })
                .catch(error => {
                    alert("Error: " + error.message);
                });
            }
        }
        
        function clearSessionCache() {
            fetch("' . new moodle_url('/blocks/aiquizgen/ajax.php') . '", {
                method: "POST",
                headers: {"Content-Type": "application/json"},
                body: JSON.stringify({action: "clear_session_cache"})
            })
            .then(response => response.json())
            .then(data => {
                alert(data.message || "Session cache cleared successfully");
            })
            .catch(error => {
                alert("Error: " + error.message);
            });
        }
        
        function clearCourseQuestions(courseid) {
            if (confirm("This will clear all questions for course " + courseid + ". Continue?")) {
                fetch("' . new moodle_url('/blocks/aiquizgen/ajax.php') . '", {
                    method: "POST",
                    headers: {"Content-Type": "application/json"},
                    body: JSON.stringify({action: "clear_course_questions", courseid: courseid})
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message || "Course questions cleared successfully");
                    location.reload();
                })
                .catch(error => {
                    alert("Error: " + error.message);
                });
            }
        }
        
        function refreshStats() {
            location.reload();
        }
        </script>';
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Handle AJAX requests for cache management
     */
    public static function handle_cache_ajax($action, $data = []) {
        global $DB;
        
        $response = ['success' => false, 'message' => ''];
        
        try {
            switch ($action) {
                case 'clear_generated_questions':
                    $deleted = question_cache_cleaner::clear_generated_questions();
                    $response['success'] = true;
                    $response['message'] = "Cleared {$deleted} generated questions";
                    break;
                    
                case 'clear_old_questions':
                    $result = question_cache_cleaner::clear_old_questions(7);
                    $response['success'] = $result;
                    $response['message'] = $result ? "Old questions cleared" : "Failed to clear old questions";
                    break;
                    
                case 'clear_session_cache':
                    $result = question_cache_cleaner::clear_session_cache();
                    $response['success'] = $result;
                    $response['message'] = "Session cache cleared";
                    break;
                    
                case 'clear_course_questions':
                    if (isset($data['courseid'])) {
                        $deleted = question_cache_cleaner::clear_course_questions($data['courseid']);
                        $response['success'] = true;
                        $response['message'] = "Cleared {$deleted} questions for course " . $data['courseid'];
                    } else {
                        $response['message'] = "Course ID required";
                    }
                    break;
                    
                default:
                    $response['message'] = "Unknown action: {$action}";
            }
        } catch (Exception $e) {
            $response['message'] = "Error: " . $e->getMessage();
        }
        
        return $response;
    }
}
