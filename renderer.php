<?php
defined('MOODLE_INTERNAL') || die();

class block_aiquizgen_renderer extends plugin_renderer_base {
    public function render_dashboard() {
        global $DB;
        $students = $DB->get_records('block_aiq_student');
        $html = html_writer::start_tag('table', array('class'=>'generative-pa-table'));
        $html .= html_writer::tag('tr','<th>UserID</th><th>Ability</th><th>Last Update</th>');
        foreach ($students as $s) {
            $html .= html_writer::tag('tr','<td>'.intval($s->userid).'</td><td>'.round($s->ability,3).'</td><td>'.userdate($s->lastupdate).'</td>');
        }
        $html .= html_writer::end_tag('table');
        return $html;
    }
}
