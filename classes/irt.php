<?php
namespace block_aiquizgen\classes;
defined('MOODLE_INTERNAL') || die();

class irt {
    public static function predict_probability($ability, $difficulty) {
        $x = $ability - $difficulty;
        return 1.0 / (1.0 + exp(-1.7 * $x));
    }

    public static function update_ability($oldability, $difficulty, $outcome, $lr = 0.25) {
        $pred = self::predict_probability($oldability, $difficulty);
        $delta = $lr * (($outcome ? 1 : 0) - $pred);
        $new = $oldability + $delta;
        if ($new > 3.0) $new = 3.0;
        if ($new < -3.0) $new = -3.0;
        return $new;
    }

    public static function choose_question_by_ability($DB, $ability, $topic = '') {
        $sql = "SELECT * FROM {block_aiq_question} WHERE 1=1";
        $params = array();
        
        if (!empty($topic)) {
            $sql .= " AND topic = ?";
            $params[] = $topic;
        }
        
        $rows = $DB->get_records_sql($sql, $params);
        $best = null; $bestscore = PHP_INT_MAX;
        foreach ($rows as $r) {
            $score = abs($r->difficulty - $ability);
            if ($score < $bestscore) { $bestscore = $score; $best = $r; }
        }
        return $best;
    }
}
