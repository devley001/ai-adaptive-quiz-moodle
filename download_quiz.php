<?php
require_once(__DIR__ . '/../../config.php');
require_login();

$quiz_id = required_param('quiz_id', PARAM_INT);
$format = optional_param('format', 'word', PARAM_ALPHA);

global $DB;

// Get quiz data
$quiz = $DB->get_record('aiq_course_quiz', ['id' => $quiz_id], '*', MUST_EXIST);
$question_ids = json_decode($quiz->question_ids, true);

if (empty($question_ids)) {
    print_error('No questions found for this quiz');
}

// Get questions
$questions = [];
foreach ($question_ids as $qid) {
    $question = $DB->get_record('aiq_question', ['id' => $qid]);
    if ($question) {
        $questions[] = $question;
    }
}

if (empty($questions)) {
    print_error('Questions not found');
}

// Generate Word document content
$content = generate_word_content($quiz, $questions);

// Set headers for download
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . clean_filename($quiz->quiz_name) . '.docx"');
header('Cache-Control: max-age=0');

// For simplicity, we'll generate RTF format which can be opened by Word
header('Content-Type: application/rtf');
header('Content-Disposition: attachment; filename="' . clean_filename($quiz->quiz_name) . '.rtf"');

echo $content;

function generate_word_content($quiz, $questions) {
    $content = "{\rtf1\ansi\deff0 {\fonttbl {\f0 Times New Roman;}}";
    $content .= "\f0\fs24 ";
    
    // Title
    $content .= "{\b\fs32 " . rtf_escape($quiz->quiz_name) . "}\par\par";
    $content .= "{\b Course Quiz - Generated on " . date('Y-m-d H:i:s') . "}\par\par";
    
    // Instructions
    $content .= "{\b Instructions:}\par";
    $content .= "Choose the best answer for each question.\par\par";
    
    // Questions
    foreach ($questions as $index => $question) {
        $qnum = $index + 1;
        $content .= "{\b Question $qnum:}\par";
        $content .= rtf_escape($question->questiontext) . "\par\par";
        
        if ($question->options) {
            $options = json_decode($question->options, true);
            foreach ($options as $i => $option) {
                $letter = chr(65 + $i);
                $content .= "$letter. " . rtf_escape($option) . "\par";
            }
        }
        $content .= "\par";
    }
    
    // Answer Key
    $content .= "\page";
    $content .= "{\b\fs32 Answer Key}\par\par";
    
    foreach ($questions as $index => $question) {
        $qnum = $index + 1;
        $options = json_decode($question->options, true);
        $correct_letter = chr(65 + $question->correct_option);
        $correct_answer = $options[$question->correct_option] ?? 'N/A';
        
        $content .= "{\b Question $qnum:} $correct_letter - " . rtf_escape($correct_answer) . "\par";
        
        if (!empty($question->explanation)) {
            $content .= "{\i Explanation:} " . rtf_escape($question->explanation) . "\par";
        }
        $content .= "\par";
    }
    
    $content .= "}";
    return $content;
}

function rtf_escape($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);
    return $text;
}

function clean_filename($filename) {
    return preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);
}
