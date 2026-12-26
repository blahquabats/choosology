<?php
declare(strict_types=1);

/**
 * Content labels: what is in a story that a reader may want to know about first.
 *
 * The author answers, from one closed list, and says whether that is everything:
 *   advs.content_labels  the ones that apply (CSV of ids)
 *   advs.labels_stated   'all'    nothing else on the list applies
 *                        'unsaid' the author would rather not say (explicit still has to be labelled)
 *                        ''       never asked: everything published before the labels existed
 *   advs.labels_at       when they last answered
 *   advs.labels_suggested what readers have suggested that is waiting for an answer (lib/label-reports.php)
 *   advs.labels_by       the moderator who answered for an old story; '' when it was the author
 * A public story needs an answer (lib/experiment-save.php). Only 'all' lets a reader trust that
 * something isn't there, so anyone who hides a label isn't offered the other two either.
 *
 * The reader chooses, per label, to be warned first or not to be shown it: users.label_prefs, or
 * a cookie for a visitor ("suicide:hide,abuse:warn", and "unsaid:show" to be offered stories with
 * no answer). Lists of stories for readers add choosology_label_reader_sql(). Explicit sexual
 * content is different: nobody is shown it who hasn't turned it on (users.view_restricted), and
 * choosology_adventure_discovery_sql() and choosology_adventure_can_view() see to that.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/private-link.php';

/** Label ids, in the order shown. */
const CHOOSOLOGY_CONTENT_LABELS = array(
	'violence', 'sexual_violence', 'abuse', 'child_harm', 'animal_harm', 'suicide', 'self_harm', 'eating',
	'addiction', 'body_horror', 'pregnancy_loss', 'sexual', 'explicit', 'hate', 'language', 'flashing',
);

const CHOOSOLOGY_LABEL_PREFS_COOKIE = 'choosology_labels';

/** @return array{0:string,1:string} a label's name and what it means */
function choosology_label_text(string $id): array
{
	return match ($id) {
		'violence' => array(t('labels.violence.name'), t('labels.violence.about')),
		'sexual_violence' => array(t('labels.sexual_violence.name'), t('labels.sexual_violence.about')),
		'abuse' => array(t('labels.abuse.name'), t('labels.abuse.about')),
		'child_harm' => array(t('labels.child_harm.name'), t('labels.child_harm.about')),
		'animal_harm' => array(t('labels.animal_harm.name'), t('labels.animal_harm.about')),
		'suicide' => array(t('labels.suicide.name'), t('labels.suicide.about')),
		'self_harm' => array(t('labels.self_harm.name'), t('labels.self_harm.about')),
		'eating' => array(t('labels.eating.name'), t('labels.eating.about')),
		'addiction' => array(t('labels.addiction.name'), t('labels.addiction.about')),
		'body_horror' => array(t('labels.body_horror.name'), t('labels.body_horror.about')),
		'pregnancy_loss' => array(t('labels.pregnancy_loss.name'), t('labels.pregnancy_loss.about')),
		'sexual' => array(t('labels.sexual.name'), t('labels.sexual.about')),
		'explicit' => array(t('labels.explicit.name'), t('labels.explicit.about')),
		'hate' => array(t('labels.hate.name'), t('labels.hate.about')),
		'language' => array(t('labels.language.name'), t('labels.language.about')),
		'flashing' => array(t('labels.flashing.name'), t('labels.flashing.about')),
	};
}

/* ---- What the author said ---- */

/**
 * Pure: labels from a stored CSV or a form, known ones only, in the list's order.
 *
 * @param mixed $labels
 * @return list<string>
 */
function choosology_labels_list($labels): array
{
	$given = array_map(static fn($l): string => is_scalar($l) ? trim((string) $l) : '', is_array($labels) ? $labels : explode(',', (string) $labels));
	return array_values(array_intersect(CHOOSOLOGY_CONTENT_LABELS, $given));
}

/** Pure: 'all', 'unsaid' or '' (not answered). */
function choosology_labels_stated($stated): string
{
	return in_array($stated, array('all', 'unsaid'), true) ? $stated : '';
}

/* ---- What the reader chose ---- */

/**
 * Pure: a reader's stored choices.
 *
 * @return array{labels:array<string,string>,unsaid:bool} label => 'warn' or 'hide'; whether stories
 *   with no full answer are kept back too (which only matters to someone hiding something)
 */
function choosology_label_prefs_parse(?string $stored): array
{
	$labels = array();
	$pairs = explode(',', (string) $stored);
	foreach ($pairs as $pair) {
		[$id, $how] = array_pad(explode(':', $pair, 2), 2, '');
		if ($id !== 'explicit' && in_array($id, CHOOSOLOGY_CONTENT_LABELS, true) && in_array($how, array('warn', 'hide'), true)) {
			$labels[$id] = $how;
		}
	}
	return array('labels' => $labels, 'unsaid' => !in_array('unsaid:show', $pairs, true));
}

/** Pure: the reverse. '' when there is nothing to keep. */
function choosology_label_prefs_store(array $prefs): string
{
	$pairs = array();
	foreach (CHOOSOLOGY_CONTENT_LABELS as $id) {
		if (isset($prefs['labels'][$id])) {
			$pairs[] = $id . ':' . $prefs['labels'][$id];
		}
	}
	if ($pairs && !$prefs['unsaid']) {
		$pairs[] = 'unsaid:show';
	}
	return implode(',', $pairs);
}

/** @return array{labels:array<string,string>,unsaid:bool} this reader's choices */
function choosology_label_prefs(): array
{
	global $db;
	if (empty($_SESSION['user'])) {
		$cookie = $_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] ?? '';
		return choosology_label_prefs_parse(is_string($cookie) ? $cookie : '');
	}
	if (!isset($_SESSION['label_prefs'])) {
		$_SESSION['label_prefs'] = $db instanceof mysqli
			? (string) choosology_db_value($db, 'SELECT label_prefs FROM users WHERE name = ?', array((string) $_SESSION['user']))
			: '';
	}
	return choosology_label_prefs_parse((string) $_SESSION['label_prefs']);
}

/** Keep this reader's choices: with their account, or in a cookie for a visitor. */
function choosology_label_prefs_save(mysqli $db, array $prefs): void
{
	$stored = choosology_label_prefs_store($prefs);
	if (!empty($_SESSION['user'])) {
		choosology_db_exec($db, 'UPDATE users SET label_prefs = ? WHERE name = ?', array($stored, (string) $_SESSION['user']));
		$_SESSION['label_prefs'] = $stored;
		return;
	}
	if (!headers_sent()) {
		setcookie(CHOOSOLOGY_LABEL_PREFS_COOKIE, $stored, array(
			'expires' => $stored === '' ? 1 : time() + 60 * 60 * 24 * 365,
			'path' => '/',
			'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
			'httponly' => true,
			'samesite' => 'Lax',
		));
	}
	$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = $stored;
}

/**
 * On signing in or up: the account's choices, or the visitor's if the account never made any, so
 * nobody loses what they set a moment ago.
 */
function choosology_label_prefs_sign_in(mysqli $db, string $user): void
{
	$own = choosology_db_value($db, 'SELECT label_prefs FROM users WHERE name = ?', array($user));
	if ($own === null) {
		$cookie = $_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] ?? '';
		$own = choosology_label_prefs_store(choosology_label_prefs_parse(is_string($cookie) ? $cookie : ''));
		if ($own !== '') {
			choosology_db_exec($db, 'UPDATE users SET label_prefs = ? WHERE name = ?', array($own, $user));
		}
	}
	$_SESSION['label_prefs'] = (string) $own;
}

/**
 * Pure: a form's choices (label_<id> = show, warn or hide; unsaid = 1 to keep those back too).
 *
 * @param array<string,mixed> $form
 */
function choosology_label_prefs_from_form(array $form): array
{
	$pairs = array();
	foreach (CHOOSOLOGY_CONTENT_LABELS as $id) {
		$how = $form['label_' . $id] ?? '';
		$pairs[] = $id . ':' . (is_string($how) ? $how : '');
	}
	if (empty($form['unsaid'])) {
		$pairs[] = 'unsaid:show';
	}
	return choosology_label_prefs_parse(implode(',', $pairs));
}

/* ---- Putting the two together ---- */

/** Whether this reader has turned on explicit content (moderators always can). */
function choosology_label_explicit_on(): bool
{
	return (int) ($_SESSION['view_restricted'] ?? 0) === 1 || (int) ($_SESSION['usertype'] ?? 0) >= 1;
}

/**
 * SQL that keeps a list of stories to what this reader wants to see: ' AND ...', or '' when they
 * hide nothing. Their own stories always show. $alsoWarned leaves out what they want a warning
 * about too, for places that open a story without one (Home).
 */
function choosology_label_reader_sql(string $alias = 'a', bool $alsoWarned = false, ?array $prefs = null, ?string $user = null): string
{
	global $db;
	$prefs ??= choosology_label_prefs();
	$user ??= (string) ($_SESSION['user'] ?? '');
	$hidden = array_keys($prefs['labels'], 'hide', true);
	$avoid = $alsoWarned ? array_keys($prefs['labels']) : $hidden;
	if (!$avoid) {
		return '';
	}
	/* A label readers have suggested keeps the story back too, until somebody answers. */
	$parts = array_map(static fn(string $id): string => "FIND_IN_SET('$id', $alias.content_labels) = 0 AND FIND_IN_SET('$id', $alias.labels_suggested) = 0", $avoid);
	if ($hidden && $prefs['unsaid']) {
		$parts[] = "$alias.labels_stated = 'all'";
	}
	$mine = $user !== '' && $db instanceof mysqli ? "$alias.user = '" . mysqli_real_escape_string($db, $user) . "' OR " : '';
	return ' AND (' . $mine . '(' . implode(' AND ', $parts) . '))';
}

/** How many stories in Browse this reader's choices keep back. */
function choosology_labels_hidden_count(mysqli $db): int
{
	$want = choosology_label_reader_sql('a');
	if ($want === '') {
		return 0;
	}
	require_once __DIR__ . '/adventure-review-helpers.php';
	return (int) choosology_db_value($db, 'SELECT COUNT(*) FROM advs a INNER JOIN advscreens s ON s.id = a.`begin` WHERE '
		. choosology_adventure_discovery_sql('a') . ' AND NOT (1' . $want . ')');
}

/**
 * What to tell this reader before a story opens by any route (a link, an author's page): null for
 * nothing. 'explicit' can't be read past until it is turned on.
 *
 * @param array<string,mixed> $adv an advs row
 * @return array{explicit:bool,labels:list<string>,unsaid:bool}|null
 */
function choosology_labels_heads_up(array $adv, string $viewer): ?array
{
	if ($viewer !== '' && $viewer === (string) ($adv['user'] ?? '')) {
		return null;
	}
	$labels = choosology_labels_list($adv['content_labels'] ?? '');
	if (in_array('explicit', $labels, true) && ((string) $adv['avail'] === 'public' || choosology_private_link_given($adv)) && (int) $adv['review_hold'] === 0 && !choosology_label_explicit_on()) {
		return array('explicit' => true, 'labels' => array(), 'unsaid' => false);
	}
	$prefs = choosology_label_prefs();
	$found = array_values(array_intersect($labels, array_keys($prefs['labels'])));
	/* A suggestion the author hasn't answered is only ever "possible": it isn't named here. */
	$unsaid = (in_array('hide', $prefs['labels'], true) && $prefs['unsaid'] && ($adv['labels_stated'] ?? '') !== 'all')
		|| array_intersect(choosology_labels_list($adv['labels_suggested'] ?? ''), array_keys($prefs['labels'])) !== array();
	if ((!$found && !$unsaid) || ($_SESSION['labels_seen'][(int) $adv['id']] ?? '') === choosology_labels_seen_mark($adv)) {
		return null;
	}
	return array('explicit' => false, 'labels' => $found, 'unsaid' => $unsaid);
}

/** Pure: what a reader who chose to read on was told; a changed answer asks again. */
function choosology_labels_seen_mark(array $adv): string
{
	return (string) ($adv['content_labels'] ?? '') . '/' . (string) ($adv['labels_stated'] ?? '') . '/' . (string) ($adv['labels_suggested'] ?? '');
}

/** The reader has seen the heads-up and wants to read the story, for the rest of this visit. */
function choosology_labels_read_on(mysqli $db, int $advid): void
{
	$adv = choosology_db_one($db, 'SELECT content_labels, labels_stated, labels_suggested FROM advs WHERE id = ?', array($advid));
	if ($adv !== null) {
		$_SESSION['labels_seen'][$advid] = choosology_labels_seen_mark($adv);
	}
}

/* ---- What it looks like, in Classic and Lite ---- */

function choosology_label_settings_url(string $surface): string
{
	return $surface === 'lite' ? choosology_lite_url('labels.php') : '#/labels';
}

function choosology_label_settings_link(string $surface): string
{
	return '<a class="labels-choose" href="' . htmlspecialchars(choosology_label_settings_url($surface), ENT_QUOTES, 'UTF-8') . '">' . th('labels.choose') . '</a>';
}

/** @param list<string> $labels */
function choosology_labels_names_html(array $labels): string
{
	return implode('', array_map(static fn(string $id): string => '<li>' . htmlspecialchars(choosology_label_text($id)[0], ENT_QUOTES, 'UTF-8') . '</li>', $labels));
}

/**
 * A story's labels, folded away because they can give the story away. The ones this reader asked
 * to be warned about are said outright. $card: the short form for lists, where a story with
 * nothing to label says nothing.
 *
 * @param array<string,mixed> $adv
 */
function choosology_story_labels_html(array $adv, bool $card = false): string
{
	$labels = choosology_labels_list($adv['content_labels'] ?? '');
	$stated = choosology_labels_stated($adv['labels_stated'] ?? '');
	$html = static fn(string $text): string => '<p class="story-labels-line">' . $text . '</p>';
	$out = '';
	$asked = array_values(array_intersect($labels, array_keys(choosology_label_prefs()['labels'])));
	if ($asked) {
		$out .= '<ul class="story-labels-asked" aria-label="' . ta('labels.story.asked') . '">' . choosology_labels_names_html($asked) . '</ul>';
	}
	if ($labels) {
		$out .= '<details class="story-labels-fold"><summary>' . th('labels.story.summary', array('n' => count($labels))) . '</summary><ul>' . choosology_labels_names_html($labels) . '</ul>'
			. ($stated !== 'all' ? $html(th('labels.story.unsaid_more')) : '') . '</details>';
	} elseif ($stated === 'unsaid') {
		$out .= $html(th('labels.story.unsaid'));
	} elseif ($stated === '') {
		$out .= $html(th('labels.story.unanswered'));
	} elseif (!$card) {
		$out .= $html(th('labels.story.none'));
	}
	return $out === '' ? '' : '<div class="story-labels' . ($card ? ' story-labels--card' : '') . '">' . $out . '</div>';
}

/**
 * The author's question: every label with what it means, then whether that is everything.
 * Field names and ids are the same in both looks; $p is what their forms call things.
 *
 * @param list<string> $labels
 * @param array{check:string,hint:string,checks:string} $p class names
 * @param bool $byLab a moderator answered, so the author is told to put it right
 * @param list<string> $upheld labels a moderator added after readers asked: they stay on
 */
function choosology_labels_author_fields_html(array $labels, string $stated, array $p, bool $byLab = false, array $upheld = array()): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$out = ($byLab ? '<p><strong>' . th('labels.author.by_lab') . '</strong></p>' : '') . '<p class="' . $p['hint'] . '">' . th('labels.author.intro') . '</p><div class="' . $p['checks'] . '">';
	foreach (CHOOSOLOGY_CONTENT_LABELS as $id) {
		[$name, $about] = choosology_label_text($id);
		$out .= '<label class="' . $p['check'] . '"><input type="checkbox" name="content_labels[]" value="' . $id . '"' . (in_array($id, $labels, true) ? ' checked' : '') . (in_array($id, $upheld, true) ? ' disabled' : '') . '> <span>'
			. $h($name) . '<small>' . $h($about) . (in_array($id, $upheld, true) ? ' <b>' . th('labels.author.upheld') . '</b>' : '') . '</small></span></label>';
	}
	$out .= '</div><fieldset class="labels-stated" id="as_labels" tabindex="-1"><legend>' . th('labels.author.done') . '</legend>';
	foreach (array('all' => array(th('labels.author.all'), ''), 'unsaid' => array(th('labels.author.unsaid'), '<small>' . th('labels.author.unsaid_hint') . '</small>')) as $value => [$text, $hint]) {
		$out .= '<label class="' . $p['check'] . '"><input type="radio" name="labels_stated" value="' . $value . '"' . ($stated === $value ? ' checked' : '') . '> <span>' . $text . $hint . '</span></label>';
	}
	return $out . '</fieldset><p class="' . $p['hint'] . ' labels-needed">' . th('editor.settings.error_labels') . '</p>';
}

/** Under Browse's search: how many stories the reader's choices keep back, and where to change them. */
function choosology_labels_browse_line_html(mysqli $db, string $surface): string
{
	$n = choosology_labels_hidden_count($db);
	return '<p class="labels-browse">' . ($n > 0 ? th('labels.browse.hidden', array('n' => $n)) : th('labels.browse.none')) . ' ' . choosology_label_settings_link($surface) . '</p>';
}

/**
 * The heads-up itself, in place of the story.
 *
 * @param array{explicit:bool,labels:list<string>,unsaid:bool} $heads
 */
function choosology_labels_heads_up_html(array $heads, int $advid, string $title, string $surface): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$lite = $surface === 'lite';
	$out = '<h2 class="labels-headsup-title">' . th('labels.headsup.title', array('title' => $title)) . '</h2>';
	if ($heads['explicit']) {
		$out .= '<p>' . th('labels.headsup.explicit') . '</p>';
	}
	if ($heads['labels']) {
		$out .= '<p>' . th('labels.headsup.asked') . '</p><ul class="labels-headsup-list">';
		foreach ($heads['labels'] as $id) {
			$text = choosology_label_text($id);
			$out .= '<li><strong>' . $h($text[0]) . '</strong> ' . $h($text[1]) . '</li>';
		}
		$out .= '</ul>';
	}
	if ($heads['unsaid']) {
		$out .= '<p>' . th('labels.headsup.unsaid') . '</p>';
	}
	$browse = $h($lite ? choosology_lite_url('browse.php') : '#/browse');
	$button = $lite ? 'lite-btn' : 'labels-btn';
	$out .= '<div class="labels-headsup-actions"><a class="' . $button . '" href="' . $browse . '">' . th('labels.headsup.browse') . '</a>';
	if (!$heads['explicit']) {
		$out .= $lite
			? '<form method="post" action="' . $h(choosology_lite_url('labels.php')) . '"><input type="hidden" name="op" value="read"><input type="hidden" name="id" value="' . $advid . '"><button type="submit" class="lite-btn">' . th('labels.headsup.read') . '</button></form>'
			: '<button type="button" class="labels-btn" data-labels-read="' . $advid . '">' . th('labels.headsup.read') . '</button>';
	}
	return '<section class="labels-headsup">' . $out . '</div><p>' . choosology_label_settings_link($surface) . '</p></section>';
}

/** The page where a reader makes their choices; the same form in both looks. */
function choosology_label_settings_form_html(string $surface, bool $saved = false): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$prefs = choosology_label_prefs();
	$member = !empty($_SESSION['user']);
	$out = '<form class="labels-form" method="post" action="' . $h($surface === 'lite' ? choosology_lite_url('labels.php') : choosology_site_url('ajax/labels.php')) . '">'
		. '<input type="hidden" name="op" value="save"><p>' . th('labels.settings.intro') . '</p>';
	foreach (CHOOSOLOGY_CONTENT_LABELS as $id) {
		if ($id === 'explicit') {
			continue;
		}
		$now = $prefs['labels'][$id] ?? 'show';
		[$name, $about] = choosology_label_text($id);
		$out .= '<fieldset class="labels-row"><legend>' . $h($name) . '</legend><p>' . $h($about) . '</p><div class="labels-how">';
		foreach (array('show' => t('labels.settings.show'), 'warn' => t('labels.settings.warn'), 'hide' => t('labels.settings.hide')) as $how => $text) {
			$out .= '<label><input type="radio" name="label_' . $id . '" value="' . $how . '"' . ($now === $how ? ' checked' : '') . '> ' . $h($text) . '</label>';
		}
		$out .= '</div></fieldset>';
	}
	$out .= '<div class="labels-row labels-row--check"><label><input type="checkbox" name="unsaid" value="1"' . ($prefs['unsaid'] ? ' checked' : '') . '> ' . th('labels.settings.unsaid') . '</label><p>' . th('labels.settings.unsaid_hint') . '</p></div>';
	$explicit = choosology_label_text('explicit')[0];
	$out .= '<div class="labels-row labels-row--check">' . ($member
		? '<label><input type="checkbox" name="explicit" value="1"' . ((int) ($_SESSION['view_restricted'] ?? 0) === 1 ? ' checked' : '') . '> ' . th('labels.settings.explicit') . '</label><p>' . th('labels.settings.explicit_hint') . '</p>'
		: '<strong>' . $h($explicit) . '</strong><p>' . th('labels.settings.explicit_visitor') . '</p>') . '</div>';
	return $out . '<p class="labels-save"><button type="submit" class="' . ($surface === 'lite' ? 'lite-btn' : 'labels-btn labels-btn--main') . '">' . th('labels.settings.save') . '</button> <span role="status">'
		. ($saved ? th('labels.settings.saved') : '') . '</span></p><p class="labels-kept">' . ($member ? th('labels.settings.kept_member') : th('labels.settings.kept_visitor', array(), $surface === 'lite'
			? array('link_start' => '<a href="' . $h(choosology_lite_url('signup.php')) . '">', 'link_end' => '</a>')
			: array('link_start' => '<button type="button" class="labels-link" data-labels-signup>', 'link_end' => '</button>'))) . '</p></form>';
}

/** Save the settings page (Classic ajax/labels.php, Lite labels.php). */
function choosology_label_settings_save(mysqli $db, array $form): void
{
	choosology_label_prefs_save($db, choosology_label_prefs_from_form($form));
	if (!empty($_SESSION['user'])) {
		$on = empty($form['explicit']) ? 0 : 1;
		choosology_db_exec($db, 'UPDATE users SET view_restricted = ? WHERE name = ?', array($on, (string) $_SESSION['user']));
		$_SESSION['view_restricted'] = $on;
	}
}
