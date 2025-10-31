<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = optional_param('id', 0, PARAM_INT); // Course module ID
$a = optional_param('a', 0, PARAM_INT);  // Activity instance ID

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

// Get current section information
$section_name = 'Course Content';
if ($cm->sectionnum > 0) {
    $modinfo = get_fast_modinfo($course);
    $section_info = $modinfo->get_section_info($cm->sectionnum);
    if ($section_info && !empty($section_info->name)) {
        $section_name = $section_info->name;
    } else {
        $section_name = "Section {$cm->sectionnum}";
    }
}

$PAGE->set_url('/mod/aiquizgen/view.php', array('id' => $cm->id));
$PAGE->set_title(format_string($aiquizgen->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_activity_record($aiquizgen);

echo $OUTPUT->header();

// Get student ability
$student = $DB->get_record('aiq_student', array('userid' => $USER->id, 'courseid' => $course->id));
$ability = $student ? $student->ability : 0.0;

echo '<div class="aiq-activity">';
echo '<h2>' . format_string($aiquizgen->name) . '</h2>';
if (!empty($aiquizgen->intro)) {
    echo '<div class="intro">' . format_module_intro('aiquizgen', $aiquizgen, $cm->id) . '</div>';
}

echo '<div class="course-context">';
echo '<div class="alert alert-info">';
echo '<h5><i class="fa fa-book"></i> Quiz Settings</h5>';
echo '<p><strong>Course:</strong> ' . format_string($course->fullname) . '</p>';
echo '<p><strong>Section:</strong> ' . htmlspecialchars($section_name) . '</p>';
echo '<p><strong>Questions:</strong> ' . $aiquizgen->questioncount . '</p>';
echo '<p><strong>Difficulty:</strong> ' . ucfirst($aiquizgen->difficulty) . '</p>';
echo '</div>';
echo '</div>';

echo '<div class="quiz-interface">';
echo '<div class="student-info">';
echo '<p><strong>Current Ability Level:</strong> <span class="badge badge-info">' . round($ability, 2) . '</span></p>';
echo '</div>';

echo '<div class="quiz-controls">';
echo '<div class="form-group">';
echo '<label for="question-count">Number of Questions:</label>';
echo '<select id="question-count" class="form-control" style="width: auto; display: inline-block; margin: 0 10px;">';
echo '<option value="5"' . ($aiquizgen->questioncount == 5 ? ' selected' : '') . '>5 Questions</option>';
echo '<option value="10"' . ($aiquizgen->questioncount == 10 ? ' selected' : '') . '>10 Questions</option>';
echo '<option value="15"' . ($aiquizgen->questioncount == 15 ? ' selected' : '') . '>15 Questions</option>';
echo '<option value="20"' . ($aiquizgen->questioncount == 20 ? ' selected' : '') . '>20 Questions</option>';
echo '</select>';
echo '</div>';
echo '<button id="generate-quiz" class="btn btn-primary btn-lg">Generate Adaptive Quiz</button>';
echo '</div>';

echo '<div id="quiz-content"></div>';
echo '</div>';

$ajaxurl = new moodle_url('/mod/aiquizgen/ajax.php');

echo '<script>
var currentQuiz = [];
var currentQuestionIndex = 0;
var userAnswers = [];

function generateQuiz(questionCount) {
    var generateBtn = document.getElementById("generate-quiz");
    generateBtn.disabled = true;
    generateBtn.textContent = "Generating Quiz...";
    
    currentQuiz = [];
    userAnswers = [];
    
    document.getElementById("quiz-content").innerHTML = "<div class=\"alert alert-info\">Generating " + questionCount + " questions...</div>";
    
    return fetch("' . $ajaxurl . '", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "get_questions",
            topic: "course_content",
            courseid: ' . $course->id . ',
            section: ' . ($cm->sectionnum ?? 0) . ',
            count: questionCount,
            difficulty: "' . $aiquizgen->difficulty . '"
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.error) {
            alert("Error: " + data.error);
            return;
        }
        
        if (data.questions && data.questions.length > 0) {
            currentQuiz = data.questions;
            currentQuizId = data.quiz_id;
            userAnswers = new Array(currentQuiz.length).fill(null);
            displayAllQuestions();
        } else {
            alert("No questions were generated. Please try again.");
        }
    })
    .catch(error => {
        alert("Network error: " + error.message);
    });
}

function displayAllQuestions() {
    var questionDiv = document.getElementById("quiz-content");
    var html = "<div class=\"quiz-container\">";
    
    for (var qIndex = 0; qIndex < currentQuiz.length; qIndex++) {
        var question = currentQuiz[qIndex];
        
        html += "<div class=\"quiz-question\" id=\"question_" + qIndex + "\">";
        html += "<div class=\"question-header\"><h5>Question " + (qIndex + 1) + " of " + currentQuiz.length + "</h5></div>";
        html += "<div class=\"question-text\"><p><strong>" + question.questiontext + "</strong></p></div>";
        
        if (question.options) {
            html += "<div class=\"question-options\">";
            for (var i = 0; i < question.options.length; i++) {
                html += "<div class=\"form-check\">";
                html += "<input class=\"form-check-input\" type=\"radio\" name=\"question_" + qIndex + "\" id=\"q" + qIndex + "_option_" + i + "\" value=\"" + i + "\" onchange=\"selectAnswer(" + qIndex + ", " + i + ")\">";
                html += "<label class=\"form-check-label\" for=\"q" + qIndex + "_option_" + i + "\">";
                html += String.fromCharCode(65 + i) + ". " + question.options[i];
                html += "</label></div>";
            }
            html += "</div>";
        }
        html += "</div>";
    }
    
    html += "<div class=\"question-navigation\" style=\"margin-top: 20px; text-align: center;\">";
    html += "<button class=\"btn btn-success\" onclick=\"submitQuiz()\">Submit Quiz</button>";
    html += "</div></div>";
    
    questionDiv.innerHTML = html;
}

function selectAnswer(questionIndex, optionIndex) {
    userAnswers[questionIndex] = optionIndex;
}

function submitQuiz() {
    var correct = 0;
    var results = [];
    var startTime = Date.now();
    
    for (var i = 0; i < currentQuiz.length; i++) {
        var question = currentQuiz[i];
        var userAnswer = userAnswers[i];
        var isCorrect = userAnswer !== null && userAnswer === question.correct_option;
        
        if (isCorrect) correct++;
        
        results.push({
            question: question,
            userAnswer: userAnswer,
            isCorrect: isCorrect,
            questionNumber: i + 1
        });
    }
    
    // Record quiz attempt
    var timeTaken = Math.floor((Date.now() - startTime) / 1000);
    recordQuizAttempt(results, correct, currentQuiz.length, timeTaken);
    
    showResults(results, correct);
}

function recordQuizAttempt(results, score, maxScore, timeTaken) {
    fetch("' . $ajaxurl . '", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "record_quiz_attempt",
            courseid: ' . $course->id . ',
            section: ' . ($cm->sectionnum ?? 0) . ',
            results: results,
            score: score,
            max_score: maxScore,
            time_taken: timeTaken
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            console.log("Quiz attempt recorded successfully");
        }
    })
    .catch(error => {
        console.error("Failed to record quiz attempt:", error);
    });
}

function showResults(results, correct) {
    var questionDiv = document.getElementById("quiz-content");
    var score = Math.round((correct / currentQuiz.length) * 100);
    
    var html = "<div class=\"quiz-results\">";
    html += "<div class=\"alert alert-success\"><h4>🎉 Quiz Complete!</h4>";
    html += "<p><strong>Final Score: " + correct + "/" + currentQuiz.length + " (" + score + "%)</strong></p></div>";
    
    html += "<div class=\"results-actions\" style=\"margin-bottom: 20px;\">";
    html += "<button class=\"btn btn-secondary\" onclick=\"generateNewQuiz()\">🔄 New Quiz</button>";
    html += "<button class=\"btn btn-info\" onclick=\"downloadQuiz()\">📄 Download Quiz</button>";
    html += "</div>";
    
    html += "<div class=\"detailed-results\">";
    html += "<h5>📋 Detailed Results</h5>";
    
    for (var i = 0; i < results.length; i++) {
        var result = results[i];
        var question = result.question;
        var statusClass = result.isCorrect ? "alert-success" : "alert-danger";
        var statusIcon = result.isCorrect ? "✅" : "❌";
        
        html += "<div class=\"alert " + statusClass + "\" style=\"margin-bottom: 15px;\">";
        html += "<h6>" + statusIcon + " Question " + result.questionNumber + "</h6>";
        html += "<p><strong>" + question.questiontext + "</strong></p>";
        
        if (question.options) {
            html += "<div class=\"options-review\">";
            for (var j = 0; j < question.options.length; j++) {
                var optionClass = "";
                var optionIcon = "";
                
                if (j === question.correct_option) {
                    optionClass = "text-success";
                    optionIcon = "✓ ";
                } else if (j === result.userAnswer && !result.isCorrect) {
                    optionClass = "text-danger";
                    optionIcon = "✗ ";
                }
                
                html += "<div class=\"" + optionClass + "\">";
                html += optionIcon + String.fromCharCode(65 + j) + ". " + question.options[j];
                html += "</div>";
            }
            html += "</div>";
        }
        
        if (question.explanation) {
            html += "<div class=\"explanation\" style=\"margin-top: 10px; padding: 10px; background: #f8f9fa; border-left: 4px solid #007bff;\">";
            html += "<strong>💡 Explanation:</strong> " + question.explanation;
            html += "</div>";
        }
        
        html += "</div>";
    }
    
    html += "</div></div>";
    
    questionDiv.innerHTML = html;
}

function generateNewQuiz() {
    currentQuiz = [];
    userAnswers = [];
    document.getElementById("quiz-content").innerHTML = "";
    
    var generateBtn = document.getElementById("generate-quiz");
    generateBtn.disabled = false;
    generateBtn.textContent = "Generate Adaptive Quiz";
}

var currentQuizId = null;

function downloadQuiz() {
    if (currentQuizId) {
        window.open("/mod/aiquizgen/download_quiz.php?quiz_id=" + currentQuizId, "_blank");
    } else {
        alert("No quiz available for download. Please generate a quiz first.");
    }
}

document.getElementById("generate-quiz").addEventListener("click", function() {
    const questionCount = parseInt(document.getElementById("question-count").value);
    generateQuiz(questionCount).finally(() => {
        var generateBtn = document.getElementById("generate-quiz");
        generateBtn.disabled = false;
        generateBtn.textContent = "Generate New Quiz";
    });
});
</script>';

echo '<style>
.aiq-activity { max-width: 900px; margin: 0 auto; }
.course-context { margin: 20px 0; }
.course-context .alert { border-left: 4px solid #17a2b8; }
.quiz-interface { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
.quiz-controls { text-align: center; margin: 20px 0; }
.quiz-container { background: white; border-radius: 8px; padding: 20px; margin: 20px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.quiz-question { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #007bff; }
.question-text p { font-size: 1.1em; font-weight: 500; color: #333; margin-bottom: 20px; }
.question-options .form-check { margin: 12px 0; padding: 12px 15px; border: 1px solid #e9ecef; border-radius: 6px; cursor: pointer; background: white; }
.question-options .form-check:hover { background-color: #f0f8ff; border-color: #007bff; }
.badge { display: inline-block; padding: 0.25em 0.4em; font-size: 75%; font-weight: 700; border-radius: 0.25rem; }
.badge-info { color: #fff; background-color: #17a2b8; }
.btn { padding: 10px 20px; margin: 5px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-primary { background: #007bff; color: white; }
.btn-secondary { background: #6c757d; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-lg { padding: 12px 30px; font-size: 1.2em; }
.btn:disabled { opacity: 0.65; cursor: not-allowed; }
.alert { padding: 12px 20px; border-radius: 5px; margin: 10px 0; }
.alert-info { background-color: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
.alert-success { background-color: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
.alert-danger { background-color: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
.text-success { color: #28a745 !important; }
.text-danger { color: #dc3545 !important; }
.form-control { display: inline-block; padding: 0.375rem 0.75rem; font-size: 1rem; border: 1px solid #ced4da; border-radius: 0.25rem; }
.explanation { background: #e8f4fd; padding: 15px; border-radius: 6px; border-left: 4px solid #17a2b8; }
</style>';

echo '</div>';
echo $OUTPUT->footer();
