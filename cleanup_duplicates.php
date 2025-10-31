<?php
// CLI script to remove duplicate questions (keeps lowest id per questiontext)
// Usage: php cleanup_duplicates.php
require_once(__DIR__ . '/../config.php'); // adjust if plugin placed in Moodle root; run from moodle root/plugins folder
global $DB;
// Safety: run only from CLI
if (php_sapi_name() !== 'cli') {
    echo "This script must be run from the command line.\n";
    exit(1);
}
echo "Running duplicate cleanup for aiquizgen_questions...\n";
$table = 'aiquizgen_questions';
// Delete duplicates keeping the minimum id for each questiontext
$sql = "DELETE q FROM {" . $table . "} q
    INNER JOIN (
        SELECT questiontext, MIN(id) AS minid
        FROM {" . $table . "}
        GROUP BY questiontext
    ) keepon
    ON q.questiontext = keepon.questiontext
    WHERE q.id <> keepon.minid";
$DB->execute($sql);
echo "Duplicate cleanup complete.\n";
?>
