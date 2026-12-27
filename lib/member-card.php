<?php
/**
 * The small card that opens over another member's name in Classic (scripts/member-card.js), and the
 * Message and office buttons it shares with the full profile.
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/play-surface.php';
require_once __DIR__ . '/follow-helpers.php';
require_once __DIR__ . '/adventure-review-helpers.php';
require_once __DIR__ . '/date-format-helpers.php';

/** Opens a CLIC message to them (scripts/messages.js). $name comes from choosology_follow_target(): never yourself. */
function choosology_message_button_html(?string $name, string $class = 'badge-action'): string
{
	return $name === null ? '' : '<button type="button" class="' . $class . '" data-message-to="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '">' . th('messages.compose.to_member') . '</button>';
}

/** The way into their office, on the full profile of a member who lets others in. */
function choosology_visit_office_html(array $profile, string $surface): string
{
	if (empty($profile['office_open']) || !choosology_profiles_open()) {
		return '';
	}
	$name = rawurlencode((string) $profile['name']);
	$href = $surface === 'lite' ? choosology_lite_url('visit.php?user=' . $name) : '#/office/' . $name;
	return '<a class="' . ($surface === 'lite' ? 'lite-btn lite-btn--small lite-visit' : 'badge-action') . '" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . th('office.visit.link') . '</a>';
}

/** Five small queries, asked only when someone rests the pointer on a name. Null: signed out, yourself, or nobody. */
function choosology_member_card_html(mysqli $db, string $viewer, string $name): ?string
{
	$target = choosology_follow_target($db, $viewer, $name);
	if ($target === null) {
		return null;
	}
	$who = choosology_db_one($db, 'SELECT name, about, pic, joined, usertype FROM users WHERE name = ?', array($target));
	$made = choosology_db_one($db, 'SELECT COUNT(*) AS n, COALESCE(SUM(a.play_starts), 0) AS plays FROM advs a WHERE a.user = ? AND ' . choosology_adventure_discovery_sql('a', false), array($target));
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$pic = (int) $who['pic'] > 0 ? getPicUrl((int) $who['pic'], true) : '';
	$about = trim((string) preg_replace('/\s+/u', ' ', choosology_plain_text($who['about'])));
	if (mb_strlen($about) > 120) {
		$about = preg_replace('/\s+\S*$/u', '', mb_substr($about, 0, 119)) . '…';
	}
	$joined = (int) strtotime((string) $who['joined']);
	return '<div class="member-card-who">'
		. ($pic !== '' ? '<img class="member-card-pic" src="' . $h($pic) . '" alt="" onerror="this.remove()">' : '')
		. '<div><strong class="member-card-name">' . $h($target) . '</strong>'
		. '<span class="member-card-role">' . ((int) $who['usertype'] >= 1 ? th('browse.badge.staff') : th('browse.badge.researcher')) . '</span>'
		. ($joined > 0 ? '<span class="member-card-since">' . th('browse.badge.since', array('date' => date('M j, Y', $joined))) . '</span>' : '')
		. '</div></div>'
		. '<p class="member-card-stats">' . th('reader.card.stats', array('n' => (int) $made['n'], 'plays' => (int) $made['plays'])) . '</p>'
		. ($about !== '' ? '<p class="member-card-about">' . $h($about) . '</p>' : '')
		. '<div class="member-card-actions">' . choosology_follow_button_html($db, $viewer, $target, 'classic', 'badge-action') . choosology_message_button_html($target)
		. '<a class="badge-action" href="' . $h(choosology_author_profile_href($target, 'classic')) . '">' . th('reader.card.profile') . '</a></div>';
}
