<?php
/**
 * "Preview" stamp shown when an author opens their own experiment (Classic and Lite):
 * a persistent marker that this is their story, its current state, and a way back to the editor.
 */

require_once __DIR__ . '/i18n.php';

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
		$state = t($avail === 'public' ? 'reader.preview.state_public' : 'reader.preview.state_restricted');
		if ($held) {
			return array('state' => $state, 'note' => t('reader.preview.note_held'));
		}
		return array('state' => $state, 'note' => t($avail === 'public' ? 'reader.preview.note_listed_public' : 'reader.preview.note_listed_restricted'));
	}
	if ($avail === 'private') {
		require_once __DIR__ . '/private-link.php';
		$linked = choosology_private_link_works($adv);
		return array('state' => t('reader.preview.state_private'), 'note' => t($linked ? 'reader.preview.note_private' : 'reader.preview.note_unpublished'));
	}
	return array('state' => t('reader.preview.state_unpublished'), 'note' => t('reader.preview.note_unpublished'));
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
	$editLabel = th($ui === 'lite' ? 'reader.preview.write_screen' : 'reader.preview.back_to_editor');
	return '<div class="' . $cls . '" role="status">'
		. '<span class="' . $cls . '-tag">' . th('reader.preview.tag') . '</span>'
		. '<span class="' . $cls . '-state"><strong>' . $h($p['state']) . '</strong> · ' . $h($p['note']) . '</span>'
		. '<span class="' . $cls . '-note">' . th('reader.preview.not_counted') . '</span>'
		. '<a class="' . $cls . '-edit' . ($ui === 'classic' ? ' choice view-sidebar-action' : '') . '" href="' . $h($editUrl) . '">' . $editLabel . '</a>'
		. '</div>';
}
