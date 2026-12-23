<?php
/**
 * The choice blind: a story's choices (and its end screens) stay behind
 * "Click to reveal choices" until the reader opens them. On by default; an
 * author can turn it off per story in Experiment Settings (advs.choice_blind).
 */

require_once __DIR__ . '/db-helpers.php';

/**
 * Whether this story hides its choices until revealed. Rows without the
 * column (older schema, try-out drafts) keep the blind.
 */
function choosology_choice_blind_on(array $adv): bool
{
	if (!array_key_exists('choice_blind', $adv) || $adv['choice_blind'] === null || $adv['choice_blind'] === '') {
		return true;
	}
	return (int) $adv['choice_blind'] !== 0;
}
