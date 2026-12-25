<?php
/**
 * Deleting an experiment for good: its author's Delete (ajax/deleteadventure.php) and a rejected
 * Adventure Review both come here. Removing an account blanks experiments instead
 * (lib/account-removal.php).
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/story-reports.php';

/**
 * Delete one experiment with its screens, ratings and comments: everything, or (when something
 * fails, which throws) nothing. The caller has checked who is asking.
 *
 * Endings readers have found stay counted towards their Degrees, and to-dos filed under the
 * experiment move to their owner's general list.
 */
function choosology_experiment_delete(mysqli $db, int $advid, string $owner): void
{
	choosology_db_transaction($db, static function () use ($db, $advid, $owner): void {
		choosology_db_must($db, 'DELETE FROM ratings WHERE adv = ?', array($advid));
		choosology_db_must($db, "UPDATE comment_reports SET status = 'gone', decided_at = NOW(), decided_by = ? WHERE board = ? AND status = 'open'", array($owner, 'adv' . $advid));
		choosology_db_must($db, 'DELETE FROM comments WHERE whichboard = ?', array('adv' . $advid));
		choosology_db_must($db, 'DELETE FROM paths WHERE adv = ?', array($advid));
		choosology_db_must($db, 'DELETE FROM label_reports WHERE adv = ?', array($advid));
		choosology_story_reports_finish($db, $advid, 'gone', $owner);
		/* Very old screens name their story as ":12:". */
		choosology_db_must($db, 'DELETE FROM advscreens WHERE advused IN (?, ?) AND user = ?', array((string) $advid, ':' . $advid . ':', $owner));
		if (choosology_db_must($db, 'DELETE FROM advs WHERE id = ? AND user = ?', array($advid, $owner)) !== 1) {
			throw new RuntimeException("Experiment $advid is not $owner's, or is already gone.");
		}
	});
}
