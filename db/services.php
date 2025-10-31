<?php
defined('MOODLE_INTERNAL') || die();

$functions = array(
    'block_aiquizgen_get_adaptive_question' => array(
        'classname' => 'local_generative_pa_external', // reuse externallib class below
        'methodname' => 'get_adaptive_question',
        'classpath' => 'externallib.php',
        'description' => 'Get adaptive question for a user',
        'type' => 'read',
        'ajax' => true,
    ),
    'block_aiquizgen_record_performance' => array(
        'classname' => 'local_generative_pa_external',
        'methodname' => 'record_performance',
        'classpath' => 'externallib.php',
        'description' => 'Record performance',
        'type' => 'write',
        'ajax' => true,
    ),
);

$services = array(
    'AI Adaptive Quiz service' => array(
        'functions' => array_keys($functions),
        'restrictedusers' => 0,
        'enabled' => 1,
    )
);

$tasks = array(
    array(
        'classname' => 'block_aiquizgen\task\cleanup_task',
        'blocking' => 0,
        'minute' => '*/30',
        'hour' => '*',
        'day' => '*',
        'dayofweek' => '*',
        'month' => '*'
    )
);
