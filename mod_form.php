<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/course/moodleform_mod.php');

class mod_aiquizgen_mod_form extends moodleform_mod {

    public function definition() {
        $mform = $this->_form;

        // General settings
        $mform->addElement('header', 'general', get_string('general', 'form'));
        
        $mform->addElement('text', 'name', get_string('name'), array('size' => '64'));
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        // Quiz settings
        $mform->addElement('header', 'quizsettings', 'Quiz Settings');
        
        $mform->addElement('select', 'questioncount', 'Number of Questions', array(
            5 => '5 Questions',
            10 => '10 Questions',
            15 => '15 Questions',
            20 => '20 Questions'
        ));
        $mform->setDefault('questioncount', 20);

        $mform->addElement('select', 'difficulty', 'Difficulty Level', array(
            'irt' => 'IRT-based (Adaptive)',
            'easy' => 'Easy',
            'medium' => 'Medium',
            'hard' => 'Hard'
        ));
        $mform->setDefault('difficulty', 'medium');
        
        $mform->addElement('advcheckbox', 'visible_to_students', 'Make quiz visible to all students', 'Students can see this quiz when generated');
        $mform->setDefault('visible_to_students', 1);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }
}
