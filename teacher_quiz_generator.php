<?php
require_once(__DIR__ . '/../../config.php');
require_login();

$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', array('id' => $courseid), '*', MUST_EXIST);

require_login($course);
$context = context_course::instance($courseid);
require_capability('moodle/course:manageactivities', $context);

$PAGE->set_url('/blocks/aiquizgen/teacher_quiz_generator.php', array('courseid' => $courseid));
$PAGE->set_context($context);
$PAGE->set_title('Generate Quiz for Students');
$PAGE->set_heading('Generate Quiz for Students');

echo $OUTPUT->header();

// Get course sections
$sections = $DB->get_records('course_sections', array('course' => $courseid), 'section ASC');

echo '<div class="teacher-quiz-generator">';
echo '<h3>Generate Quiz for Course: ' . format_string($course->fullname) . '</h3>';

echo '<form id="teacher-quiz-form" class="form-horizontal">';
echo '<input type="hidden" name="courseid" value="' . $courseid . '">';

echo '<div class="form-group">';
echo '<label for="section-select">Course Section:</label>';
echo '<select id="section-select" name="sectionid" class="form-control" required>';
echo '<option value="">Select a section...</option>';
foreach ($sections as $section) {
    if ($section->section > 0) {
        $section_name = !empty($section->name) ? $section->name : "Section {$section->section}";
        echo '<option value="' . $section->id . '" data-section-num="' . $section->section . '">' . htmlspecialchars($section_name) . '</option>';
    }
}
echo '</select>';
echo '</div>';

echo '<div class="form-group">';
echo '<label for="quiz-name">Quiz Name:</label>';
echo '<input type="text" id="quiz-name" name="quiz_name" class="form-control" placeholder="e.g., HTML & CSS Quiz" required>';
echo '</div>';

echo '<div class="form-group">';
echo '<label for="quiz-description">Quiz Description:</label>';
echo '<textarea id="quiz-description" name="quiz_description" class="form-control" rows="3" placeholder="Describe what topics this quiz covers..." required></textarea>';
echo '</div>';

echo '<div class="form-group">';
echo '<label for="question-count">Number of Questions:</label>';
echo '<select id="question-count" name="question_count" class="form-control">';
for ($i = 5; $i <= 50; $i += 5) {
    $selected = ($i == 20) ? ' selected' : '';
    echo '<option value="' . $i . '"' . $selected . '>' . $i . ' Questions</option>';
}
echo '</select>';
echo '</div>';

echo '<div class="form-group">';
echo '<label for="difficulty">Difficulty Level:</label>';
echo '<select id="difficulty" name="difficulty" class="form-control">';
echo '<option value="easy">Easy</option>';
echo '<option value="medium" selected>Medium</option>';
echo '<option value="hard">Hard</option>';
echo '</select>';
echo '</div>';

echo '<div class="form-group">';
echo '<label for="due-date">Due Date (Optional):</label>';
echo '<input type="datetime-local" id="due-date" name="due_date" class="form-control">';
echo '</div>';

echo '<div class="form-group text-center">';
echo '<button type="submit" id="generate-btn" class="btn btn-primary btn-lg">Generate Quiz for Students</button>';
echo '</div>';

echo '</form>';

echo '<div id="generation-progress" style="display:none;"></div>';
echo '<div id="quiz-preview" style="display:none;"></div>';

echo '</div>';

$ajaxurl = new moodle_url('/blocks/aiquizgen/ajax.php');

echo '<script>
document.getElementById("teacher-quiz-form").addEventListener("submit", function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = {
        action: "generate_teacher_quiz",
        courseid: formData.get("courseid"),
        sectionid: formData.get("sectionid"),
        section_num: document.getElementById("section-select").selectedOptions[0].dataset.sectionNum,
        section_name: document.getElementById("section-select").selectedOptions[0].text,
        quiz_name: formData.get("quiz_name"),
        quiz_description: formData.get("quiz_description"),
        question_count: parseInt(formData.get("question_count")),
        difficulty: formData.get("difficulty"),
        due_date: formData.get("due_date")
    };
    
    const generateBtn = document.getElementById("generate-btn");
    const progressDiv = document.getElementById("generation-progress");
    
    generateBtn.disabled = true;
    generateBtn.textContent = "Generating Quiz...";
    progressDiv.style.display = "block";
    progressDiv.innerHTML = "<div class=\"alert alert-info\">Generating " + data.question_count + " questions for " + data.section_name + "...</div>";
    
    fetch("' . $ajaxurl . '", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(result => {
        if (result.error) {
            alert("Error: " + result.error);
            return;
        }
        
        progressDiv.innerHTML = "<div class=\"alert alert-success\">✅ Quiz generated successfully! Students can now access it.</div>";
        
        // Show quiz preview
        const previewDiv = document.getElementById("quiz-preview");
        previewDiv.style.display = "block";
        previewDiv.innerHTML = result.preview_html;
        
        // Reset form
        document.getElementById("teacher-quiz-form").reset();
        generateBtn.disabled = false;
        generateBtn.textContent = "Generate Another Quiz";
    })
    .catch(error => {
        alert("Network error: " + error.message);
        generateBtn.disabled = false;
        generateBtn.textContent = "Generate Quiz for Students";
        progressDiv.style.display = "none";
    });
});
</script>';

echo '<style>
.teacher-quiz-generator { max-width: 800px; margin: 0 auto; padding: 20px; }
.form-group { margin-bottom: 20px; }
.form-group label { font-weight: bold; margin-bottom: 5px; display: block; }
.form-control { width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; }
.btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-primary { background: #007bff; color: white; }
.btn-lg { padding: 12px 30px; font-size: 1.2em; }
.btn:disabled { opacity: 0.65; cursor: not-allowed; }
.alert { padding: 12px 20px; border-radius: 5px; margin: 10px 0; }
.alert-info { background-color: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
.alert-success { background-color: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
.text-center { text-align: center; }
</style>';

echo $OUTPUT->footer();
