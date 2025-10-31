<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/classes/irt.php');
require_once(__DIR__ . '/classes/pedagogical_engine.php');

use block_aiquizgen\classes\irt;
use block_aiquizgen\classes\pedagogical_engine;

$id = optional_param('id', 0, PARAM_INT);
$a = optional_param('a', 0, PARAM_INT);

if ($id) {
    $cm = get_coursemodule_from_id('aiquizgen', $id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
    $aiquizgen = $DB->get_record('aiquizgen', array('id' => $cm->instance), '*', MUST_EXIST);
} else if ($a) {
    $aiquizgen = $DB->get_record('aiquizgen', array('id' => $a), '*', MUST_EXIST);
    $course = $DB->get_record('course', array('id' => $aiquizgen->course), '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('aiquizgen', $aiquizgen->id, $course->id, false, MUST_EXIST);
} else {
    print_error('missingparameter');
}

require_login($course, true, $cm);
$context = context_module::instance($cm->id);

$PAGE->set_url('/mod/aiquizgen/view.php', array('id' => $cm->id));
$PAGE->set_title(format_string($aiquizgen->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo $OUTPUT->header();

// Get student ability
$student = $DB->get_record('aiq_student', array('userid' => $USER->id, 'courseid' => $course->id));
$ability = $student ? $student->ability : 0.0;

// Get current section information
$current_section = optional_param('section', 0, PARAM_INT);
if (!$current_section) {
    // Try to detect section from course module
    $section_id = $DB->get_field('course_modules', 'section', array('id' => $cm->id));
    if ($section_id) {
        $current_section = $section_id;
    }
}

// Get section details and topics
$section_info = null;
$section_topics = '';
$section_name = '';

if ($current_section) {
    $section_info = $DB->get_record('course_sections', array('id' => $current_section, 'course' => $course->id));
    if ($section_info) {
        if (!empty($section_info->name) && $section_info->name !== 'General') {
            $section_name = $section_info->name;
            $section_topics = $section_info->name;
            if (!empty($section_info->summary)) {
                $section_topics .= ': ' . strip_tags($section_info->summary);
            }
        } else {
            // Try to get a meaningful section from the course
            $meaningful_section = $DB->get_record_sql(
                "SELECT * FROM {course_sections} 
                 WHERE course = ? AND name IS NOT NULL AND name != '' AND name != 'General' 
                 ORDER BY section LIMIT 1",
                array($course->id)
            );
            if ($meaningful_section) {
                $section_name = $meaningful_section->name;
                $section_topics = $meaningful_section->name;
                $current_section = $meaningful_section->id;
            }
        }
    }
}

// If no specific section, get general course topics
if (empty($section_topics)) {
    $section_name = 'Course Overview';
    $section_topics = 'General ' . format_string($course->fullname) . ' topics and fundamentals';
}

echo '<div class="aiq-activity">';
echo '<h2>' . format_string($aiquizgen->name) . '</h2>';

if (!empty($aiquizgen->intro)) {
    echo '<div class="intro">' . format_module_intro('aiquizgen', $aiquizgen, $cm->id) . '</div>';
}

// Display current course and topic information
echo '<div class="course-context">';
echo '<div class="alert alert-info">';
echo '<h5><i class="fa fa-book"></i> Quiz Context</h5>';
echo '<p><strong>Course:</strong> ' . format_string($course->fullname) . '</p>';
echo '<p><strong>Current Section:</strong> ' . $section_name . '</p>';
echo '<p><strong>Topic Focus:</strong> ' . $section_topics . '</p>';
echo '<p><em>Questions will be generated based on the above course and topic content.</em></p>';
if ($current_section) {
    echo '<p><small><strong>Debug:</strong> Using section ID: ' . $current_section . '</small></p>';
}
echo '</div>';
echo '</div>';

echo '<div class="quiz-interface">';
echo '<div class="student-info">';
echo '<p><strong>Current Ability Level:</strong> ' . round($ability, 2) . '</p>';
echo '</div>';

echo '<div class="quiz-controls">';
echo '<button id="generate-quiz" class="btn btn-primary">Generate Adaptive Quiz</button>';
echo '</div>';

echo '<div id="quiz-content"></div>';
echo '</div>';

// JavaScript for quiz functionality
echo '<script>
let currentQuiz = [];
let userAnswers = {};
let quizStartTime = null;

document.getElementById("generate-quiz").addEventListener("click", function() {
    this.disabled = true;
    this.textContent = "Generating Quiz...";
    
    quizStartTime = Date.now();
    
    fetch("ajax.php", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "generate_full_quiz",
            courseid: ' . $course->id . ',
            section: ' . ($current_section ?: 0) . ',
            topic: "' . addslashes($section_topics) . '",
            section_name: "' . addslashes($section_name) . '",
            question_count: 5
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.error) {
            alert("Error: " + data.error);
            this.disabled = false;
            this.textContent = "Generate Adaptive Quiz";
            return;
        }
        currentQuiz = data.questions;
        displayFullQuiz(data.questions);
    })
    .catch(error => {
        console.error("Error:", error);
        alert("Failed to generate quiz. Please try again.");
        this.disabled = false;
        this.textContent = "Generate Adaptive Quiz";
    });
});

function displayFullQuiz(questions) {
    let html = "<div class=\"full-quiz\">";
    html += "<h3>Complete Quiz - " + questions.length + " Questions</h3>";
    html += "<p><strong>Instructions:</strong> Answer all questions below, then submit to see your results.</p>";
    
    questions.forEach((question, qIndex) => {
        html += "<div class=\"question-container\" data-question-id=\"" + question.id + "\">";
        html += "<h4>Question " + (qIndex + 1) + "</h4>";
        html += "<div class=\"question-text\">" + question.questiontext + "</div>";
        
        if (question.options) {
            html += "<div class=\"question-options\">";
            question.options.forEach((option, index) => {
                html += "<div class=\"form-check\">";
                html += "<input class=\"form-check-input\" type=\"radio\" name=\"q" + question.id + "\" value=\"" + index + "\" id=\"q" + question.id + "_" + index + "\" required>";
                html += "<label class=\"form-check-label\" for=\"q" + question.id + "_" + index + "\">";
                html += String.fromCharCode(65 + index) + ". " + option;
                html += "</label></div>";
            });
            html += "</div>";
        }
        html += "</div>";
    });
    
    html += "<div class=\"quiz-submit\">";
    html += "<button onclick=\"submitFullQuiz()\" class=\"btn btn-primary btn-lg\">Submit Quiz</button>";
    html += "</div>";
    html += "</div>";
    
    document.getElementById("quiz-content").innerHTML = html;
}

function submitFullQuiz() {
    userAnswers = {};
    let allAnswered = true;
    
    currentQuiz.forEach(question => {
        const selected = document.querySelector("input[name=\"q" + question.id + "\"]:checked");
        if (selected) {
            userAnswers[question.id] = parseInt(selected.value);
        } else {
            allAnswered = false;
        }
    });
    
    if (!allAnswered) {
        alert("Please answer all questions before submitting.");
        return;
    }
    
    const timeTaken = Math.round((Date.now() - quizStartTime) / 1000);
    
    let score = 0;
    const results = currentQuiz.map(question => {
        const userAnswer = userAnswers[question.id];
        const isCorrect = userAnswer === question.correct_option;
        if (isCorrect) score++;
        
        return {
            question: question,
            userAnswer: userAnswer,
            isCorrect: isCorrect
        };
    });
    
    fetch("ajax.php", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "record_quiz_attempt",
            courseid: ' . $course->id . ',
            section: ' . ($current_section ?: 0) . ',
            section_name: "' . addslashes($section_name) . '",
            results: results,
            score: score,
            max_score: currentQuiz.length,
            time_taken: timeTaken
        })
    })
    .then(response => response.json())
    .then(data => {
        displayQuizResults(results, score, currentQuiz.length);
    })
    .catch(error => {
        console.error("Error recording quiz:", error);
        displayQuizResults(results, score, currentQuiz.length);
    });
}

function displayQuizResults(results, score, maxScore) {
    const percentage = Math.round((score / maxScore) * 100);
    
    let html = "<div class=\"quiz-results\">";
    html += "<div class=\"results-header\">";
    html += "<h3>Quiz Results</h3>";
    html += "<div class=\"score-display\">";
    html += "<span class=\"score\">" + score + "/" + maxScore + "</span>";
    html += "<span class=\"percentage\">(" + percentage + "%)</span>";
    html += "</div>";
    html += "<button onclick=\"downloadQuiz()\" class=\"btn btn-success\">Download Quiz Results</button>";
    html += "<button onclick=\"location.reload()\" class=\"btn btn-primary\">Take Another Quiz</button>";
    html += "</div>";
    
    results.forEach((result, index) => {
        const question = result.question;
        const statusClass = result.isCorrect ? "correct" : "incorrect";
        const statusIcon = result.isCorrect ? "✓" : "✗";
        
        html += "<div class=\"result-item " + statusClass + "\">";
        html += "<div class=\"result-header\">";
        html += "<span class=\"question-number\">Question " + (index + 1) + "</span>";
        html += "<span class=\"result-status\">" + statusIcon + "</span>";
        html += "</div>";
        html += "<div class=\"question-text\">" + question.questiontext + "</div>";
        
        if (question.options) {
            html += "<div class=\"answer-options\">";
            question.options.forEach((option, optIndex) => {
                let optionClass = "";
                if (optIndex === question.correct_option) {
                    optionClass = "correct-answer";
                }
                if (optIndex === result.userAnswer && !result.isCorrect) {
                    optionClass = "wrong-answer";
                }
                
                html += "<div class=\"option " + optionClass + "\">";
                html += String.fromCharCode(65 + optIndex) + ". " + option;
                if (optIndex === question.correct_option) {
                    html += " <span class=\"correct-label\">[CORRECT]</span>";
                }
                if (optIndex === result.userAnswer && result.userAnswer !== question.correct_option) {
                    html += " <span class=\"your-answer\">[YOUR ANSWER]</span>";
                }
                html += "</div>";
            });
            html += "</div>";
        }
        
        if (question.explanation) {
            html += "<div class=\"explanation\">";
            html += "<strong>Explanation:</strong> " + question.explanation;
            html += "</div>";
        }
        
        html += "</div>";
    });
    
    html += "</div>";
    
    document.getElementById("quiz-content").innerHTML = html;
}

function downloadQuiz() {
    const results = currentQuiz.map(question => {
        const userAnswer = userAnswers[question.id];
        const isCorrect = userAnswer === question.correct_option;
        
        return {
            question: question,
            userAnswer: userAnswer,
            isCorrect: isCorrect
        };
    });
    
    fetch("ajax.php", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "download_quiz",
            quiz_data: results,
            topic: "' . addslashes($section_name) . '"
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.content) {
            const blob = new Blob([data.content], { type: "application/rtf" });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = "quiz_results_" + new Date().toISOString().slice(0,10) + ".rtf";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
    })
    .catch(error => {
        console.error("Download error:", error);
        alert("Failed to download quiz results.");
    });
}
</script>';

echo '<style>
.aiq-activity { max-width: 800px; margin: 0 auto; }
.course-context { margin: 20px 0; }
.course-context .alert { border-left: 4px solid #17a2b8; }
.course-context h5 { margin-bottom: 15px; color: #17a2b8; }
.course-context p { margin-bottom: 8px; }
.quiz-interface { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
.full-quiz { background: white; padding: 20px; border-radius: 8px; margin: 20px 0; }
.question-container { background: #f8f9fa; padding: 20px; margin: 20px 0; border-radius: 8px; border-left: 4px solid #007bff; }
.question-text { font-size: 1.1em; margin: 15px 0; font-weight: 500; }
.question-options { margin: 15px 0; }
.form-check { margin: 10px 0; padding: 8px; }
.form-check-input { margin-right: 10px; }
.form-check-label { cursor: pointer; }
.quiz-submit { text-align: center; margin: 30px 0; }
.btn { padding: 10px 20px; margin: 10px 5px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-primary { background: #007bff; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-lg { padding: 12px 30px; font-size: 1.2em; }
.quiz-results { background: white; padding: 20px; border-radius: 8px; margin: 20px 0; }
.results-header { text-align: center; margin-bottom: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px; }
.score-display { font-size: 2em; margin: 15px 0; }
.score { font-weight: bold; color: #007bff; }
.percentage { color: #6c757d; margin-left: 10px; }
.result-item { margin: 20px 0; padding: 20px; border-radius: 8px; border: 1px solid #ddd; }
.result-item.correct { border-left: 4px solid #28a745; background: #f8fff9; }
.result-item.incorrect { border-left: 4px solid #dc3545; background: #fff8f8; }
.result-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
.question-number { font-weight: bold; }
.result-status { font-size: 1.5em; font-weight: bold; }
.result-item.correct .result-status { color: #28a745; }
.result-item.incorrect .result-status { color: #dc3545; }
.answer-options { margin: 15px 0; }
.option { padding: 8px; margin: 5px 0; border-radius: 4px; }
.correct-answer { background: #d4edda; border: 1px solid #c3e6cb; }
.wrong-answer { background: #f8d7da; border: 1px solid #f5c6cb; }
.correct-label { color: #28a745; font-weight: bold; }
.your-answer { color: #dc3545; font-weight: bold; }
.explanation { margin-top: 15px; padding: 15px; background: #e9ecef; border-radius: 4px; font-style: italic; }
</style>';

echo '</div>';
echo $OUTPUT->footer();
