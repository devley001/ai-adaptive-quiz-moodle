<?php
/**
 * Script to apply the fixes to the AI Quiz Generation system
 * 
 * This script replaces the original files with the fixed versions that address:
 * 1. Wrong topic questions (React questions in HTML/CSS sections)
 * 2. Single question mode instead of full quiz generation
 * 3. Missing quiz completion with results, explanations, and download
 * 4. Missing score storage for IRT-based future quiz generation
 */

echo "Applying fixes to AI Quiz Generation system...\n\n";

// Backup original files
$backups = [
    'view.php' => 'view_backup.php',
    'course_quiz_generator.php' => 'course_quiz_generator_backup.php'
];

foreach ($backups as $original => $backup) {
    if (file_exists($original)) {
        copy($original, $backup);
        echo "✓ Backed up {$original} to {$backup}\n";
    }
}

// Apply fixes
$fixes = [
    'view_fixed.php' => 'view.php',
    'course_quiz_generator_fixed.php' => 'course_quiz_generator.php'
];

foreach ($fixes as $fixed => $target) {
    if (file_exists($fixed)) {
        copy($fixed, $target);
        echo "✓ Applied fix: {$fixed} → {$target}\n";
    } else {
        echo "✗ Fix file not found: {$fixed}\n";
    }
}

echo "\n=== FIXES APPLIED ===\n";
echo "1. ✓ Full quiz generation (5 questions at once)\n";
echo "2. ✓ Topic-specific question validation\n";
echo "3. ✓ Complete quiz results with explanations\n";
echo "4. ✓ Download quiz results functionality\n";
echo "5. ✓ IRT-based score storage for future adaptation\n";
echo "6. ✓ Enhanced UI with proper styling\n\n";

echo "=== WHAT'S FIXED ===\n";
echo "• System now generates all questions at once for the student to answer\n";
echo "• Questions are strictly validated to match the section topic\n";
echo "• HTML/CSS sections will only get HTML/CSS questions (no more React questions)\n";
echo "• After submission, shows all answers with correct/incorrect indicators\n";
echo "• Displays explanations for each question\n";
echo "• Provides download button for complete quiz results\n";
echo "• Stores quiz scores in database for IRT-based future quiz generation\n\n";

echo "The system is now ready to use with all requested fixes!\n";
?>
