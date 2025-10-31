<?php
require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT); // Course ID

$course = $DB->get_record('course', array('id' => $id), '*', MUST_EXIST);

require_course_login($course);

$PAGE->set_url('/mod/aiquizgen/index.php', array('id' => $id));
$PAGE->set_title(format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context(context_course::instance($course->id));

echo $OUTPUT->header();

if (!$aiquizgens = get_all_instances_in_course('aiquizgen', $course)) {
    notice(get_string('noaiquizgens', 'aiquizgen'), new moodle_url('/course/view.php', array('id' => $course->id)));
}

$table = new html_table();
$table->attributes['class'] = 'generaltable mod_index';

if ($course->format == 'weeks') {
    $table->head  = array(get_string('week'), get_string('name'));
    $table->align = array('center', 'left');
} else if ($course->format == 'topics') {
    $table->head  = array(get_string('topic'), get_string('name'));
    $table->align = array('center', 'left', 'left', 'left');
} else {
    $table->head  = array(get_string('name'));
    $table->align = array('left', 'left', 'left');
}

foreach ($aiquizgens as $aiquizgen) {
    if (!$aiquizgen->visible) {
        $link = html_writer::link(
            new moodle_url('/mod/aiquizgen/view.php', array('id' => $aiquizgen->coursemodule)),
            format_string($aiquizgen->name, true),
            array('class' => 'dimmed'));
    } else {
        $link = html_writer::link(
            new moodle_url('/mod/aiquizgen/view.php', array('id' => $aiquizgen->coursemodule)),
            format_string($aiquizgen->name, true));
    }

    if ($course->format == 'weeks' or $course->format == 'topics') {
        $table->data[] = array($aiquizgen->section, $link);
    } else {
        $table->data[] = array($link);
    }
}

echo $OUTPUT->heading(get_string('modulenameplural', 'aiquizgen'), 2);
echo html_writer::table($table);
echo $OUTPUT->footer();
