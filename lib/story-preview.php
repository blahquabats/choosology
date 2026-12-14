<?php
/**
 * "Preview" stamp shown when an author opens their own experiment (Classic and Lite):
 * a persistent marker that this is their story, its current state, and a way back to the editor.
 */

/**
 * Who can see the story right now, in plain words; null when the viewer is not its author.
 *
 * @param array<string,mixed> $adv
 * @return array{state:string,note:string}|null
 */
function choosology_story_preview_state(array $adv, string $viewer): ?array
{
	$owner = (string) ($adv['user'] ?? '');
	if ($viewer === '' || $owner === '' || $viewer !== $owner) {
		return null;
	}
	$avail = (string) ($adv['avail'] ?? 'none');
	$held = (int) ($adv['review_hold'] ?? 0) === 1;
	if ($avail === 'public' || $avail === 'restricted') {
		$state = $avail === 'public' ? 'Public' : 'Restricted';
		if ($held) {
			return array('state' => $state, 'note' => 'held for lab review; not listed yet');
		}
		return array('state' => $state, 'note' => $avail === 'public' ? 'listed in Browse' : 'listed for opt-in readers');
	}
	if ($avail === 'private') {
		return array('state' => 'Private', 'note' => 'not listed; only you can see it');
	}
	return array('state' => 'Unpublished', 'note' => 'only you can see it');
}

/**
 * True when the viewer is the experiment's author: previews skip every stat
 * (plays, ending finds, ratings, DataScrip) and the choice blind.
 *
 * @param array<string,mixed> $adv
 */
function choosology_story_is_author_preview(array $adv, string $viewer): bool
{
	return choosology_story_preview_state($adv, $viewer) !== null;
}

/**
 * The stamp's markup, or '' when the viewer is not the author.
 *
 * @param array<string,mixed> $adv
 * @param string $editUrl Where "Back to editor" goes (Classic hash route or a full URL from Lite).
 * @param string $ui 'classic' or 'lite'
 */
function choosology_story_preview_html(array $adv, string $viewer, string $editUrl, string $ui = 'classic'): string
{
	$p = choosology_story_preview_state($adv, $viewer);
	if ($p === null) {
		return '';
	}
	$h = static function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$cls = $ui === 'lite' ? 'lite-preview' : 'view-preview';
	$editLabel = $ui === 'lite' ? 'Edit in Classic' : '&larr; Back to editor';
	return '<div class="' . $cls . '" role="status">'
		. '<span class="' . $cls . '-tag">Preview</span>'
		. '<span class="' . $cls . '-state"><strong>' . $h($p['state']) . '</strong> · ' . $h($p['note']) . '</span>'
		. '<span class="' . $cls . '-note">Your read-throughs aren\'t counted.</span>'
		. '<a class="' . $cls . '-edit' . ($ui === 'classic' ? ' choice view-sidebar-action' : '') . '" href="' . $h($editUrl) . '">' . $editLabel . '</a>'
		. '</div>';
}
