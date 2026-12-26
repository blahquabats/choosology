<?php
declare(strict_types=1);

/**
 * Readers suggesting a content label a story is missing (lib/content-labels.php).
 *
 * The author comes first. The first suggestion goes to them alone, without the reader's name;
 * they add the label or say it doesn't apply, in the story's settings. Meanwhile readers who
 * avoid that label aren't offered the story (advs.labels_suggested). If the author leaves it and
 * a second reader says the same, the story shows after a week that readers mention it.
 *
 * A moderator decides (Admin -> Adventure Review) when a reader suggests a label its author has
 * turned down, and whenever the label is the explicit one. Their decision stands: a label they
 * add can't be taken off by the author, and one they turn down can't be suggested again.
 *
 * label_reports holds one row per story, label and reader. status:
 *   open       waiting
 *   added      the author (or a moderator labeling an old story) put the label on
 *   declined   the author says it doesn't apply
 *   upheld     a moderator added it
 *   dismissed  a moderator says it doesn't apply
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/adventure-review-helpers.php';
require_once __DIR__ . '/story-reports.php';

/** How long an author has before other readers can see that two readers agree. */
const CHOOSOLOGY_LABEL_REPORT_DAYS = 7;
/** Suggestions one member can make in a day. */
const CHOOSOLOGY_LABEL_REPORT_DAILY = 20;

/**
 * What readers have suggested for one story, one query.
 *
 * @return array<string,array{state:string,readers:int,first:string,screens:list<int>,who:list<string>}>
 *   label => state 'open', 'disputed' (turned down, then suggested again), 'declined', 'added',
 *   'upheld' or 'dismissed'
 */
function choosology_label_reports(mysqli $db, int $advid): array
{
	$rows = array();
	foreach (choosology_db_all($db, 'SELECT label, reader, screen, status, created_at FROM label_reports WHERE adv = ? ORDER BY id', array($advid)) as $r) {
		$rows[(string) $r['label']][] = $r;
	}
	$out = array();
	foreach (choosology_labels_list(array_keys($rows)) as $label) {
		$out[$label] = array(
			'state' => choosology_label_report_state(array_column($rows[$label], 'status')),
			'readers' => count($rows[$label]),
			'first' => (string) $rows[$label][0]['created_at'],
			'screens' => array_values(array_unique(array_filter(array_map('intval', array_column($rows[$label], 'screen'))))),
			'who' => array_map('strval', array_column($rows[$label], 'reader')),
		);
	}
	return $out;
}

/** Pure: where a label stands, from the status of everything said about it. */
function choosology_label_report_state(array $statuses): string
{
	foreach (array('dismissed', 'upheld') as $decided) {
		if (in_array($decided, $statuses, true)) {
			return $decided;
		}
	}
	if (in_array('open', $statuses, true)) {
		return in_array('declined', $statuses, true) ? 'disputed' : 'open';
	}
	return in_array('declined', $statuses, true) ? 'declined' : 'added';
}

/** Pure: whether a moderator has to decide this one. */
function choosology_label_report_needs_lab(string $label, string $state): bool
{
	return $state === 'disputed' || ($state === 'open' && $label === 'explicit');
}

/**
 * Pure: the labels this member could suggest. An author who would rather not say has answered for
 * every label but the explicit one.
 *
 * @param array<string,mixed> $adv an advs row
 * @param array<string,array<string,mixed>> $reports choosology_label_reports()
 * @return list<string>
 */
function choosology_label_report_offered(array $adv, array $reports, string $viewer): array
{
	if ($viewer === '' || $viewer === (string) $adv['user'] || !in_array((string) $adv['avail'], array('public', 'restricted'), true) || (int) $adv['review_hold'] === 1) {
		return array();
	}
	$can = (string) $adv['labels_stated'] === 'unsaid' ? array('explicit') : CHOOSOLOGY_CONTENT_LABELS;
	return array_values(array_filter(array_diff($can, choosology_labels_list($adv['content_labels'])), static fn(string $l): bool =>
		($reports[$l]['state'] ?? '') !== 'dismissed' && !in_array($viewer, $reports[$l]['who'] ?? array(), true)));
}

/**
 * Pure: labels the author hasn't answered about, that two readers have agreed on for long enough
 * to tell the others.
 *
 * @return list<string>
 */
function choosology_label_report_mentioned(array $adv, array $reports, int $now): array
{
	$on = choosology_labels_list($adv['content_labels']);
	return array_values(array_filter(array_keys($reports), static fn(string $l): bool => $reports[$l]['state'] === 'open' && $l !== 'explicit'
		&& $reports[$l]['readers'] >= 2 && !in_array($l, $on, true) && strtotime($reports[$l]['first']) <= $now - CHOOSOLOGY_LABEL_REPORT_DAYS * 86400));
}

/** Keep advs.labels_suggested right: what is waiting for an answer, for the lists readers see. */
function choosology_label_reports_refresh(mysqli $db, int $advid): void
{
	$waiting = array_keys(array_filter(choosology_label_reports($db, $advid), static fn(array $r): bool => in_array($r['state'], array('open', 'disputed'), true)));
	choosology_db_must($db, 'UPDATE advs SET labels_suggested = ? WHERE id = ?', array(implode(',', $waiting), $advid));
}

/**
 * A member suggests labels for a story, saying if they like which screen it was on.
 *
 * @param mixed $labels
 * @return array{ok:int,error?:string,said?:string}
 */
function choosology_label_report_send(mysqli $db, string $reader, int $advid, $labels, int $screen = 0): array
{
	$adv = choosology_db_one($db, 'SELECT id, user, title, avail, review_hold, content_labels, labels_stated FROM advs WHERE id = ?', array($advid));
	if ($adv === null || $reader === '' || !choosology_adventure_can_view($adv, $reader)) {
		return array('ok' => 0, 'error' => t('common.invalid_request'));
	}
	$before = choosology_label_reports($db, $advid);
	$labels = array_values(array_intersect(choosology_labels_list($labels), choosology_label_report_offered($adv, $before, $reader)));
	if (!$labels) {
		return array('ok' => 0, 'error' => t('labels.suggest.error_none'));
	}
	$today = (int) choosology_db_value($db, 'SELECT COUNT(*) FROM label_reports WHERE reader = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)', array($reader));
	if ($today + count($labels) > CHOOSOLOGY_LABEL_REPORT_DAILY) {
		return array('ok' => 0, 'error' => t('labels.suggest.error_limit'));
	}
	if ($screen > 0 && choosology_db_value($db, "SELECT id FROM advscreens WHERE id = ? AND advused = ? AND IFNULL(deleted, 0) NOT IN (1, '1')", array($screen, (string) $advid)) === null) {
		$screen = 0;
	}
	$new = array();
	foreach ($labels as $label) {
		$added = choosology_db_exec($db, "INSERT IGNORE INTO label_reports (adv, label, reader, screen, status, created_at) VALUES (?, ?, ?, ?, 'open', NOW())",
			array($advid, $label, $reader, $screen > 0 ? $screen : null));
		if ($added === 1 && !isset($before[$label])) {
			$new[] = $label;
		}
	}
	choosology_label_reports_refresh($db, $advid);
	if ($new) {
		choosology_label_report_tell_author($db, $adv, $new);
	}
	return array('ok' => 1, 'said' => t('labels.suggest.thanks'));
}

/** @param list<string> $labels */
function choosology_label_names(array $labels): string
{
	return implode(', ', array_map(static fn(string $l): string => choosology_label_text($l)[0], $labels));
}

/** One private notice, for labels nobody has suggested before. Later ones just count. */
function choosology_label_report_tell_author(mysqli $db, array $adv, array $labels): void
{
	require_once dirname(__DIR__) . '/messagesfunc.php';
	choosology_send_message(
		(string) $adv['user'],
		'Choosology',
		t('messages.system.label_subject'),
		'<p>' . th('messages.system.label_body', array('title' => choosology_message_story_title($adv['title']), 'n' => count($labels), 'labels' => choosology_label_names($labels))) . '</p>'
			. '<p>' . th('messages.system.label_how') . '</p>'
			. ($labels !== array('explicit') ? '<p>' . th('messages.system.label_later') . '</p>' : '')
			. (in_array('explicit', $labels, true) ? '<p>' . th('messages.system.label_lab', array('label' => choosology_label_text('explicit')[0])) . '</p>' : '')
			. '<p><a href="#/edit/' . (int) $adv['id'] . '">' . th('messages.system.open_experiment') . '</a></p>',
		'system'
	);
}

/** The author says a suggested label doesn't apply. The lab's to decide: one already disputed, and the explicit one. */
function choosology_label_report_decline(mysqli $db, string $author, int $advid, string $label): bool
{
	if ($label === 'explicit' || choosology_db_value($db, 'SELECT id FROM advs WHERE id = ? AND user = ?', array($advid, $author)) === null
		|| (choosology_label_reports($db, $advid)[$label]['state'] ?? '') !== 'open') {
		return false;
	}
	choosology_db_must($db, "UPDATE label_reports SET status = 'declined', decided_at = NOW(), decided_by = ? WHERE adv = ? AND label = ? AND status = 'open'", array($author, $advid, $label));
	choosology_label_reports_refresh($db, $advid);
	return true;
}

/** @return list<string> labels a moderator added after readers asked: the author can't take them off */
function choosology_label_reports_upheld(mysqli $db, int $advid): array
{
	return choosology_labels_list(array_column(choosology_db_all($db, "SELECT DISTINCT label FROM label_reports WHERE adv = ? AND status = 'upheld'", array($advid)), 'label'));
}

/**
 * The story's labels were saved. A suggestion that is on it now was taken up; one the author had
 * taken up and has now removed counts as turned down.
 *
 * @param list<string> $labels
 */
function choosology_label_reports_saved(mysqli $db, int $advid, array $labels, string $by): void
{
	$changed = 0;
	foreach (choosology_label_reports($db, $advid) as $label => $r) {
		$on = in_array($label, $labels, true);
		if ($on && in_array($r['state'], array('open', 'disputed', 'declined'), true)) {
			$changed += choosology_db_must($db, "UPDATE label_reports SET status = 'added', decided_at = NOW(), decided_by = ? WHERE adv = ? AND label = ? AND status IN ('open', 'declined')", array($by, $advid, $label));
		} elseif (!$on && $r['state'] === 'added') {
			$changed += choosology_db_must($db, "UPDATE label_reports SET status = 'declined', decided_at = NOW(), decided_by = ? WHERE adv = ? AND label = ? AND status = 'added'", array($by, $advid, $label));
		}
	}
	if ($changed > 0) {
		choosology_label_reports_refresh($db, $advid);
	}
}

/**
 * A moderator decides. Added, the author is told, by a message they can answer.
 *
 * @return array{ok:bool,error?:string}
 */
function choosology_label_report_settle(mysqli $db, string $admin, int $advid, string $label, bool $applies): array
{
	$adv = choosology_db_one($db, 'SELECT id, user, title, content_labels FROM advs WHERE id = ?', array($advid));
	if ($adv === null || !in_array(choosology_label_reports($db, $advid)[$label]['state'] ?? '', array('open', 'disputed', 'declined'), true)) {
		return array('ok' => false, 'error' => 'Nobody is waiting for that one.');
	}
	choosology_db_must($db, 'UPDATE label_reports SET status = ?, decided_at = NOW(), decided_by = ? WHERE adv = ? AND label = ?', array($applies ? 'upheld' : 'dismissed', $admin, $advid, $label));
	if ($applies) {
		$labels = choosology_labels_list(array_merge(choosology_labels_list($adv['content_labels']), array($label)));
		choosology_db_must($db, 'UPDATE advs SET content_labels = ? WHERE id = ?', array(implode(',', $labels), $advid));
		require_once dirname(__DIR__) . '/messagesfunc.php';
		choosology_send_message(
			(string) $adv['user'],
			$admin,
			t('messages.system.label_added_subject'),
			'<p>' . th('messages.system.label_added_body', array('title' => choosology_message_story_title($adv['title']), 'label' => choosology_label_text($label)[0])) . '</p>'
				. '<p><a href="#/edit/' . $advid . '">' . th('messages.system.open_experiment') . '</a></p>',
			'system'
		);
	}
	choosology_label_reports_refresh($db, $advid);
	return array('ok' => true);
}

/** A moderator has labeled a story nobody had: that answers whatever readers had suggested. */
function choosology_label_reports_lab_labeled(mysqli $db, int $advid, array $labels, string $admin): void
{
	choosology_label_reports_saved($db, $advid, $labels, $admin);
	choosology_db_must($db, "UPDATE label_reports SET status = 'dismissed', decided_at = NOW(), decided_by = ? WHERE adv = ? AND status IN ('open', 'declined')", array($admin, $advid));
	choosology_label_reports_refresh($db, $advid);
}

/**
 * Everything waiting, for Admin: what needs a decision first, then what the authors have.
 *
 * @return list<array{id:int,title:string,user:string,label:string,name:string,readers:int,since:string,needs_lab:bool,why:string}>
 */
function choosology_label_reports_waiting(mysqli $db): array
{
	$out = array();
	foreach (choosology_db_all($db, "SELECT r.adv, r.label, COUNT(*) AS readers, MIN(r.created_at) AS since, SUM(r.status = 'declined') AS declined, a.title, a.user
		FROM label_reports r INNER JOIN advs a ON a.id = r.adv
		WHERE r.status IN ('open', 'declined') AND a.avail IN ('public', 'restricted')
		GROUP BY r.adv, r.label, a.title, a.user HAVING SUM(r.status = 'open') > 0 ORDER BY since, r.adv") as $r) {
		$state = (int) $r['declined'] > 0 ? 'disputed' : 'open';
		$out[] = array(
			'id' => (int) $r['adv'], 'title' => choosology_title_text($r['title']), 'user' => (string) $r['user'],
			'label' => (string) $r['label'], 'name' => choosology_label_names(choosology_labels_list($r['label'])), 'readers' => (int) $r['readers'],
			'since' => substr((string) $r['since'], 0, 10), 'needs_lab' => choosology_label_report_needs_lab((string) $r['label'], $state),
			'why' => $state === 'disputed' ? 'the author said no, then another reader suggested it' : '',
		);
	}
	usort($out, static fn(array $a, array $b): int => $b['needs_lab'] <=> $a['needs_lab']);
	return $out;
}

/** A member has left: their suggestions go, and so does anything waiting only on them. */
function choosology_label_reports_remove_account(mysqli $db, string $name): void
{
	$about = array_map('intval', array_column(choosology_db_all($db, 'SELECT DISTINCT adv FROM label_reports WHERE reader = ?', array($name)), 'adv'));
	choosology_db_must($db, 'DELETE FROM label_reports WHERE reader = ?', array($name));
	choosology_db_must($db, 'DELETE r FROM label_reports r INNER JOIN advs a ON a.id = r.adv WHERE a.user = ?', array($name));
	foreach ($about as $advid) {
		choosology_label_reports_refresh($db, $advid);
	}
}

/* ---- What it looks like ---- */

/**
 * Under a story's labels: what readers mention, what this member has suggested, and the way to
 * suggest one, with the way to report the story under it (lib/story-reports.php). Nothing for the
 * author, and only the first of these for a visitor.
 */
function choosology_label_suggest_html(mysqli $db, array $adv, string $viewer, string $surface, int $screen = 0): string
{
	if ($viewer === (string) $adv['user'] || !in_array((string) $adv['avail'], array('public', 'restricted', 'private'), true)) {
		return '';
	}
	/* A private story can only be reported: labels are for the lists it isn't in. */
	$reports = (string) $adv['avail'] === 'private' ? array() : choosology_label_reports($db, (int) $adv['id']);
	$out = '';
	$mentioned = choosology_label_report_mentioned($adv, $reports, time());
	if ($mentioned) {
		$out .= '<details class="story-labels-fold"><summary>' . th('labels.story.mentioned', array('n' => count($mentioned))) . '</summary><ul>' . choosology_labels_names_html($mentioned) . '</ul></details>';
	}
	$mine = array_keys(array_filter($reports, static fn(array $r): bool => in_array($viewer, $r['who'], true) && in_array($r['state'], array('open', 'disputed'), true)));
	if ($viewer !== '' && $mine) {
		$out .= '<p class="story-labels-line">' . th('labels.suggest.mine', array('labels' => choosology_label_names($mine))) . '</p>';
	}
	$offered = choosology_label_report_offered($adv, $reports, $viewer);
	$report = choosology_story_report_allowed($db, $adv, $viewer);
	if ($offered || $report) {
		$open = $offered ? th('labels.suggest.open') : th('labels.report.open');
		$out .= $surface === 'lite'
			? '<p class="story-labels-line"><a href="' . htmlspecialchars(choosology_lite_url('suggest-label.php?id=' . (int) $adv['id'] . '&screen=' . $screen), ENT_QUOTES, 'UTF-8') . '">' . $open . '</a></p>'
			: '<p class="story-labels-line"><button type="button" class="labels-link" data-labels-suggest>' . $open . '</button></p>'
				. '<dialog class="labels-dialog" aria-labelledby="labels_suggest_title"><h2 id="labels_suggest_title">' . $open . '</h2>'
				. ($offered ? choosology_label_suggest_form_html((int) $adv['id'], $offered, 'classic', $screen) : '')
				. ($report ? choosology_story_report_html((int) $adv['id'], 'classic', $screen) : '')
				. '<p class="labels-dialog-close"><button type="button" class="labels-btn" data-labels-close>' . th('common.close') . '</button></p></dialog>';
	}
	return $out === '' ? '' : '<div class="story-labels story-suggest">' . $out . '</div>';
}

/** @param list<string> $offered */
function choosology_label_suggest_form_html(int $advid, array $offered, string $surface, int $screen): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$lite = $surface === 'lite';
	$out = '<form class="labels-suggest" method="post" action="' . $h($lite ? choosology_lite_url('suggest-label.php?id=' . $advid) : choosology_site_url('ajax/labels.php')) . '">'
		. '<input type="hidden" name="op" value="suggest"><input type="hidden" name="id" value="' . $advid . '"><input type="hidden" name="screen" value="' . $screen . '">'
		. '<p>' . th('labels.suggest.intro') . '</p><div class="labels-suggest-list">';
	foreach ($offered as $id) {
		[$name, $about] = choosology_label_text($id);
		$out .= '<label><input type="checkbox" name="content_labels[]" value="' . $id . '"> <span>' . $h($name) . '<small>' . $h($about) . '</small></span></label>';
	}
	$out .= '</div>';
	if (!$lite || $screen > 0) {
		$out .= '<label class="labels-suggest-here"><input type="checkbox" name="here" value="1"> <span>' . th('labels.suggest.here') . '</span></label>';
	}
	return $out . '<p class="labels-suggest-actions"><button type="submit" class="' . ($lite ? 'lite-btn' : 'labels-btn labels-btn--main') . '">' . th('labels.suggest.send') . '</button>'
		. ' <span role="status"></span></p></form>';
}

/**
 * Over the author's own labels: what readers have suggested. The button says no; yes is checking
 * the label below. In Lite the button belongs to the settings form around it.
 *
 * @param array<string,array<string,mixed>> $reports
 * @param array<int,string> $names screen id => its name
 */
function choosology_label_suggestions_html(array $reports, array $names, string $surface): string
{
	$items = '';
	foreach ($reports as $label => $r) {
		if (!in_array($r['state'], array('open', 'disputed'), true)) {
			continue;
		}
		$where = array();
		foreach ($r['screens'] as $id) {
			if (isset($names[$id])) {
				$where[] = $names[$id] !== '' ? th('editor.publish_check.place_screen', array('name' => $names[$id])) : th('editor.publish_check.place_screen_unnamed', array('id' => $id));
			}
		}
		$items .= '<li data-label="' . $label . '"><p>' . th('labels.author.suggested', array('n' => $r['readers'], 'label' => choosology_label_text($label)[0]))
			. ($where ? ' ' . th('labels.author.suggested_where', array(), array('screens' => implode(', ', $where))) : '') . '</p>'
			. (choosology_label_report_needs_lab($label, $r['state'])
				? '<p>' . th('labels.author.lab_decides') . '</p>'
				: '<button class="' . ($surface === 'lite' ? 'write-btn" type="submit" name="op" value="decline:' . $label : 'labpanel-btn" type="button" data-labels-decline="' . $label) . '">' . th('labels.author.decline') . '</button>') . '</li>';
	}
	return $items === '' ? '' : '<div class="labels-suggested"><h4>' . th('labels.author.suggested_title') . '</h4><p>' . th('labels.author.suggested_hint') . '</p><ul>' . $items . '</ul></div>';
}
