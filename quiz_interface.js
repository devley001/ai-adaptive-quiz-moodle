console.log('AI Quiz Generator script loading...');

var currentQuiz = null;
var currentQuestions = [];
var userAnswers = [];
var AIQ_CONFIG = {}; // Will be populated by Moodle's JS init call

// Function to initialize the quiz interface, called by Moodle
function init(cfg) {
    AIQ_CONFIG = cfg;
    console.log('AI Quiz Generator student interface initialized with config:', AIQ_CONFIG);

    document.addEventListener("click", function(e) {
        if (e.target.classList.contains("take-quiz-btn")) {
            const quizId = e.target.dataset.quizId;
            takeQuiz(quizId);
        } else if (e.target.classList.contains("view-results-btn")) {
            const quizId = e.target.dataset.quizId;
            viewResults(quizId);
        }
    });
}

function takeQuiz(quizId) {
    const quizContent = document.getElementById("quiz-content");
    const quizInterface = document.querySelector(".student-quiz-interface");
    
    quizInterface.style.display = "none";
    quizContent.style.display = "block";
    quizContent.innerHTML = "<div class=\"alert alert-info\">Loading quiz...</div>";
    
    fetch(AIQ_CONFIG.ajaxurl, {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "load_teacher_quiz",
            quiz_id: quizId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.error) {
            alert("Error: " + data.error);
            backToQuizList(); // Go back to list on error
            return;
        }
        
        displayQuiz(data.quiz, data.questions);
    })
    .catch(error => {
        alert("Network error: " + error.message);
        backToQuizList(); // Go back to list on error
    });
}

function displayQuiz(quiz, questions) {
    currentQuiz = quiz;
    currentQuestions = questions;
    userAnswers = new Array(questions.length).fill(null);
    
    const quizContent = document.getElementById("quiz-content");
    let html = "<div class=\"quiz-taking\">";
    
    html += "<div class=\"quiz-header-info\">";
    html += "<h3>" + quiz.quiz_name + "</h3>";
    html += "<p><strong>Course:</strong> " + AIQ_CONFIG.coursename + "</p>";
    html += "<p><strong>Section:</strong> " + (quiz.section_name || "General") + "</p>";
    html += "<p><strong>Questions:</strong> " + questions.length + " | <strong>Difficulty:</strong> " + quiz.difficulty.charAt(0).toUpperCase() + quiz.difficulty.slice(1) + "</p>";
    html += "<div class=\"quiz-description\"><p>" + quiz.quiz_description.replace(/\\n/g, "<br>") + "</p></div>";
    html += "</div>";
    
    for (let i = 0; i < questions.length; i++) {
        const question = questions[i];
        html += "<div class=\"quiz-question\" id=\"question_" + i + "\">";
        html += "<div class=\"question-header\"><h5>Question " + (i + 1) + " of " + questions.length + "</h5></div>";
        html += "<div class=\"question-text\"><p><strong>" + question.questiontext + "</strong></p></div>";
        
        if (question.options) {
            html += "<div class=\"question-options\">";
            for (let j = 0; j < question.options.length; j++) {
                html += "<div class=\"form-check\">";
                html += "<input class=\"form-check-input\" type=\"radio\" name=\"question_" + i + "\" id=\"q" + i + "_option_" + j + "\" value=\"" + j + "\" onchange=\"selectAnswer(" + i + ", " + j + ")\">";
                html += "<label class=\"form-check-label\" for=\"q" + i + "_option_" + j + "\">";
                html += String.fromCharCode(65 + j) + ". " + question.options[j];
                html += "</label></div>";
            }
            html += "</div>";
        }
        html += "</div>";
    }
    
    html += "<div class=\"quiz-submit-section\">";
    html += "<button class=\"btn btn-success btn-lg\" onclick=\"submitQuiz()\">Submit Quiz</button>";
    html += "<button class=\"btn btn-secondary\" onclick=\"backToQuizList()\">Back to Quiz List</button>";
    html += "</div>";
    
    html += "</div>";
    
    quizContent.innerHTML = html;
}

function selectAnswer(questionIndex, optionIndex) {
    userAnswers[questionIndex] = optionIndex;
}

function submitQuiz() {
    if (userAnswers.includes(null)) {
        if (!confirm("You have unanswered questions. Submit anyway?")) {
            return;
        }
    }
    
    const startTime = Date.now();
    let correct = 0;
    let results = [];
    
    for (let i = 0; i < currentQuestions.length; i++) {
        const question = currentQuestions[i];
        const userAnswer = userAnswers[i];
        const isCorrect = userAnswer !== null && parseInt(userAnswer) === parseInt(question.correct_option);
        
        if (isCorrect) correct++;
        
        results.push({
            question: question,
            userAnswer: userAnswer,
            isCorrect: isCorrect,
            questionNumber: i + 1
        });
    }
    
    // Record the quiz attempt
    fetch(AIQ_CONFIG.ajaxurl, {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "submit_teacher_quiz",
            quiz_id: currentQuiz.id,
            courseid: currentQuiz.courseid,
            sectionid: currentQuiz.sectionid,
            section_name: currentQuiz.section_name,
            results: results,
            score: correct,
            max_score: currentQuestions.length,
            time_taken: Math.floor((Date.now() - startTime) / 1000)
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showQuizResults(results, correct);
        } else {
            alert("Error submitting quiz: " + (data.error || "Unknown error"));
        }
    })
    .catch(error => {
        alert("Network error: " + error.message);
    });
}

function showQuizResults(results, correct) {
    const quizContent = document.getElementById("quiz-content");
    const score = Math.round((correct / currentQuestions.length) * 100);
    
    let html = "<div class=\"quiz-results\">";
    html += "<div class=\"alert alert-success submission-notice\">";
    html += "<h4>🎉 Quiz Submitted Successfully!</h4>";
    html += "<p>Your quiz has been submitted and your score has been recorded in the database.</p>";
    html += "<p><strong>Final Score: " + correct + "/" + currentQuestions.length + " (" + score + "%)</strong></p>";
    html += "</div>";
    
    html += "<div class=\"results-actions\">";
    html += "<button class=\"btn btn-success\" onclick=\"downloadResults()\">📄 Download Results</button>";
    html += "<button class=\"btn btn-secondary\" onclick=\"backToQuizList()\">Back to Quiz List</button>";
    html += "</div>";
    
    html += "<div class=\"detailed-results\">";
    html += "<h5>📋 Detailed Results & Explanations</h5>";
    
    for (let i = 0; i < results.length; i++) {
        const result = results[i];
        const question = result.question;
        const statusClass = result.isCorrect ? "alert-success" : "alert-danger";
        const statusIcon = result.isCorrect ? "✅" : "❌";
        
        html += "<div class=\"alert " + statusClass + " result-item\">";
        html += "<h6>" + statusIcon + " Question " + result.questionNumber + "</h6>";
        html += "<p><strong>" + question.questiontext + "</strong></p>";
        
        if (question.options) {
            html += "<div class=\"options-review\">";
            for (let j = 0; j < question.options.length; j++) {
                let optionClass = "";
                let optionIcon = "";
                
                if (j === parseInt(question.correct_option)) {
                    optionClass = "correct-answer";
                    optionIcon = "✓ ";
                } else if (j === result.userAnswer && !result.isCorrect) {
                    optionClass = "wrong-answer";
                    optionIcon = "✗ ";
                }
                
                html += "<div class=\"option-review " + optionClass + "\">";
                html += optionIcon + String.fromCharCode(65 + j) + ". " + question.options[j];
                html += "</div>";
            }
            html += "</div>";
        }
        
        if (question.explanation) {
            html += "<div class=\"explanation\">";
            html += "<strong>💡 Explanation:</strong> " + question.explanation;
            html += "</div>";
        }
        
        html += "</div>";
    }
    
    html += "</div></div>";
    
    quizContent.innerHTML = html;
    window.currentResults = results;
}

function downloadResults() {
    if (!window.currentResults) {
        alert("No results available to download.");
        return;
    }
    
    fetch(AIQ_CONFIG.ajaxurl, {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({
            action: "download_quiz_results",
            quiz_data: window.currentResults,
            quiz_name: currentQuiz.quiz_name,
            course_name: AIQ_CONFIG.coursename,
            section_name: currentQuiz.section_name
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
        a.download = data.filename || "quiz_results.rtf";
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
    })
    .catch(error => {
        alert("Download failed: " + error.message);
    });
}

function backToQuizList() {
    document.querySelector(".student-quiz-interface").style.display = "block";
    document.getElementById("quiz-content").style.display = "none";
    location.reload(); // Refresh to update attempt status
}

function viewResults(quizId) {
    // Implementation for viewing previous results
    alert("View results functionality will be implemented");
}

// Expose init function to Moodle
M.block_aiquizgen_student_quiz_interface = M.block_aiquizgen_student_quiz_interface || {};
M.block_aiquizgen_student_quiz_interface.init = init;
