<?php
/**
 * Lab guide — feature-agnostic first-visit help.
 *
 * Pages emit a feature key. Interactions (data) decide whether a mascot speaks.
 * Mascot packs own portraits, theme tokens, and dialog. The engine does not.
 *
 * Seed rows are inserted by choosology_guide_seed_defaults(); admins edit them
 * through the Classic Admin hub using lib/guide-admin-helpers.php.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';

const CHOOSOLOGY_GUIDE_COOKIE = 'choosology_guide';

/**
 * Events the app can emit. Admins (later) attach interactions to these keys.
 *
 * @return array<string, array{label:string}>
 */
function choosology_guide_event_registry(): array
{
	return array(
		'feature_first_seen' => array(
			'label' => 'First time a feature surface opens',
		),
	);
}

/**
 * Where the guide can speak: what a page (or a moment) signals. `label` is what an admin picks from,
 * `name` stands for {feature} in a line. A page asks the server only when something is written for it
 * (choosology_guide_features_here()), so adding one here costs nothing.
 *
 * @return array<string, array{label:string, name:string, surfaces:list<string>}>
 */
function choosology_guide_feature_registry(): array
{
	$both = array('classic', 'lite');
	return array(
		'first_login' => array('label' => 'A new member’s first time on Home', 'name' => 'the lab', 'surfaces' => $both),
		'home' => array('label' => 'Home, any later visit (members)', 'name' => 'Home', 'surfaces' => $both),
		'news' => array('label' => 'News', 'name' => 'News', 'surfaces' => $both),
		'browse' => array('label' => 'Browse', 'name' => 'Browse', 'surfaces' => $both),
		'office' => array('label' => 'My Office', 'name' => 'My Office', 'surfaces' => $both),
		'ledger' => array('label' => 'The Ledger', 'name' => 'the Ledger', 'surfaces' => $both),
		'clipboard' => array('label' => 'The Clipboard, when it’s opened', 'name' => 'the Clipboard', 'surfaces' => array('classic')),
		'view' => array('label' => 'Reading an experiment', 'name' => 'reading an experiment', 'surfaces' => $both),
		'graph_editor' => array('label' => 'The graph editor (members)', 'name' => 'the graph editor', 'surfaces' => array('classic')),
		'try_writing' => array('label' => 'The graph editor (visitors trying it)', 'name' => 'the editor', 'surfaces' => array('classic')),
		'screen_editor' => array('label' => 'The screen editor', 'name' => 'the screen editor', 'surfaces' => array('classic')),
		'write_list' => array('label' => 'An experiment’s list of screens (3.1)', 'name' => 'writing', 'surfaces' => array('lite')),
		'write_screen' => array('label' => 'Writing a screen (3.1)', 'name' => 'writing', 'surfaces' => array('lite')),
		'story_first_screen' => array('label' => 'Someone’s first experiment has its first screen written', 'name' => 'your first experiment', 'surfaces' => $both),
		'story_ready' => array('label' => 'Someone’s first experiment could be published', 'name' => 'your first experiment', 'surfaces' => $both),
	);
}

/**
 * Pure: the features with something left to say to this reader. '' in the list means all.
 *
 * @param list<array<string,mixed>> $interactions
 * @param array<string, array{status?:string}> $progress by interaction key
 * @return list<string>
 */
function choosology_guide_features_here(array $interactions, array $progress, string $surface, string $audience): array
{
	$out = array();
	foreach ($interactions as $i) {
		if (!in_array($progress[$i['key']]['status'] ?? '', array('completed', 'dismissed'), true)
			&& choosology_guide_has_candidate(array($i), (string) $i['event_key'], (string) $i['feature_key'], $surface, $audience)) {
			$out[(string) $i['feature_key']] = true;
		}
	}
	return array_keys($out);
}

/**
 * What a member's first experiment has reached, as the feature to signal: its first screen written,
 * or everything it needs to be published. '' for anyone who has been through it before.
 */
function choosology_guide_story_feature(mysqli $db, string $user, int $advid): string
{
	$adv = $user === '' || $advid < 1 ? null : choosology_db_one($db, 'SELECT id, avail, published FROM advs WHERE id = ? AND user = ?', array($advid, $user));
	if ($adv === null || (string) $adv['avail'] !== 'none'
		|| choosology_db_value($db, 'SELECT id FROM advs WHERE user = ? AND published IS NOT NULL LIMIT 1', array($user)) !== null) {
		return '';
	}
	require_once __DIR__ . '/ending-helpers.php';
	require_once __DIR__ . '/publish-check.php';
	$map = choosology_adventure_map($db, $advid);
	$begin = (int) $map['begin'];
	foreach (choosology_db_all($db, "SELECT id, text FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) NOT IN (1, '1')", array((string) $advid)) as $s) {
		if (isset($map['reach'][(int) $s['id']]) && choosology_publish_check_screen_empty((string) $s['text'])) {
			return '';
		}
	}
	if (count($map['reach']) === 1) {
		return choosology_db_value($db, 'SELECT id FROM advs WHERE user = ? AND id <> ? LIMIT 1', array($user, $advid)) === null ? 'story_first_screen' : '';
	}
	$endings = array_filter(choosology_adventure_endings($db, $advid, $map));
	unset($endings[$begin]);
	return $endings ? 'story_ready' : '';
}

function choosology_guide_feature_label(string $feature): string
{
	$reg = choosology_guide_feature_registry();
	if (isset($reg[$feature]['name'])) {
		return (string) $reg[$feature]['name'];
	}
	return $feature;
}

function choosology_guide_feature_known(string $feature): bool
{
	$feature = strtolower(trim($feature));
	return $feature !== '' && isset(choosology_guide_feature_registry()[$feature]);
}

/**
 * What a step can point at. The key is the element's data-guide-target, except start_card, which the
 * graph editor draws.
 *
 * @return array<string,string> key => what an admin sees
 */
function choosology_guide_highlight_registry(): array
{
	return array(
		'home' => 'Home button',
		'news' => 'News button',
		'browse' => 'Browse button',
		'office' => 'My Office button',
		'clipboard' => 'Clipboard button',
		'apply' => 'Apply for lab access (visitors)',
		'start_card' => 'First card on the graph',
		'settings' => 'Experiment settings button',
		'try_preview' => 'Preview button',
	);
}

function choosology_guide_key_ok(string $key): bool
{
	return (bool) preg_match('/^[a-z0-9_]{1,64}$/', $key);
}

/**
 * Pose portraits are files named {pose}.png inside images/mascots/{mascot key}/.
 *
 * @return array<string, string> pose => site-relative path
 */
function choosology_guide_mascot_scan_portraits(string $key, ?string $baseDir = null): array
{
	$key = strtolower(trim($key));
	if (!choosology_guide_key_ok($key)) {
		return array();
	}
	$base = $baseDir ?? (dirname(__DIR__) . '/images/mascots');
	if (!is_dir($base)) {
		return array();
	}
	$baseReal = realpath($base);
	if ($baseReal === false) {
		return array();
	}
	$dir = $baseReal . DIRECTORY_SEPARATOR . $key;
	if (!is_dir($dir)) {
		return array();
	}
	$dirReal = realpath($dir);
	$prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
	if ($dirReal === false || strpos($dirReal, $prefix) !== 0) {
		return array();
	}
	$files = scandir($dirReal);
	if ($files === false) {
		return array();
	}
	$found = array();
	foreach ($files as $file) {
		if (!preg_match('/^([a-z0-9_]{1,64})\.png$/', strtolower((string) $file), $match)) {
			continue;
		}
		$pose = $match[1];
		if (!choosology_guide_key_ok($pose) || !is_file($dirReal . DIRECTORY_SEPARATOR . $file)) {
			continue;
		}
		$found[$pose] = 'images/mascots/' . $key . '/' . $pose . '.png';
	}
	ksort($found);
	return $found;
}

/**
 * @return list<array<string, mixed>>
 */
function choosology_guide_mascot_seed(): array
{
	return array(
		array(
			'key' => 'lab_guide',
			'display_name' => 'Lab Guide',
			'enabled' => 1,
			'is_default' => 1,
			'sort_order' => 0,
			'theme' => array(
				'accent' => '#c4a35a',
				'paper' => '#f4ecd8',
				'ink' => '#1c1a16',
			),
			'portraits' => array(
				'idle' => 'images/mascots/lab_guide/idle.png',
				'offer' => 'images/mascots/lab_guide/offer.png',
				'explain' => 'images/mascots/lab_guide/explain.png',
				'write' => 'images/mascots/lab_guide/write.png',
				'done' => 'images/mascots/lab_guide/done.png',
			),
			'lines' => array(
				'offer_help' => array('Looks like this is your first time with {feature}. Want a hand?'),
				'explain' => array('{body}'),
				'done' => array('That is the lot. You can keep going from here.'),
			),
			'choices' => array(
				'accept' => 'Show me',
				'decline' => "I'll manage",
				'later' => 'Later',
				'done' => 'Got it',
				'next' => 'Next',
			),
		),
		array(
			'key' => 'specimen_scout',
			'display_name' => 'Specimen Scout',
			'enabled' => 1,
			'is_default' => 0,
			'sort_order' => 10,
			'theme' => array(
				'accent' => '#e8a84a',
				'paper' => '#e7f2ef',
				'ink' => '#14221f',
			),
			'portraits' => array(
				'idle' => 'images/mascots/specimen_scout/idle.png',
				'offer' => 'images/mascots/specimen_scout/offer.png',
				'explain' => 'images/mascots/specimen_scout/explain.png',
				'write' => 'images/mascots/specimen_scout/write.png',
				'done' => 'images/mascots/specimen_scout/done.png',
			),
			'lines' => array(
				'offer_help' => array('Specimen Scout here. First time in {feature}? I can walk you through it.'),
				'explain' => array('{body}'),
				'done' => array('Logged and filed. Carry on.'),
			),
			'choices' => array(
				'accept' => 'Walk me through it',
				'decline' => 'I have this',
				'later' => 'Not now',
				'done' => 'Filed',
				'next' => 'Continue',
			),
		),
	);
}

/**
 * @return list<array<string, mixed>>
 */
function choosology_guide_interaction_seed(): array
{
	return array(
		array(
			'key' => 'first_graph_editor',
			'title' => 'First visit to the graph editor',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'graph_editor',
			'surface' => 'classic',
			'audience' => 'both',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'offer',
					'role' => 'offer_help',
					'pose' => 'offer',
					'body' => '',
					'choices' => array('accept', 'later', 'decline'),
				),
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'start_card',
					'body' => 'Each box is a screen. Click one and a ring of tools opens around it. Edit is where you write what the reader sees.',
					'choices' => array('next'),
				),
				array(
					'id' => 'grow',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'start_card',
					'body' => 'New, on the same ring, adds another screen and a choice that leads to it. That is how a story branches. Connect joins two screens you already have.',
					'choices' => array('next'),
				),
				array(
					'id' => 'settings',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'settings',
					'body' => 'Experiment settings holds the title, the colors and who can see it. Nobody but you can until you publish.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'first_try_writing',
			'title' => 'Try writing, for visitors',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'try_writing',
			'surface' => 'classic',
			'audience' => 'anonymous',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'offer',
					'role' => 'offer_help',
					'pose' => 'offer',
					'body' => '',
					'choices' => array('accept', 'later', 'decline'),
				),
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'start_card',
					'body' => 'Each box is a screen. Click one and a ring of tools opens around it. Edit is where you write what the reader sees.',
					'choices' => array('next'),
				),
				array(
					'id' => 'grow',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'start_card',
					'body' => 'New, on the same ring, adds another screen and a choice that leads to it. That is how a story branches. Connect joins two screens you already have.',
					'choices' => array('next'),
				),
				array(
					'id' => 'preview',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'try_preview',
					'body' => 'Preview plays your draft the way a reader will see it. Look as often as you like.',
					'choices' => array('next'),
				),
				array(
					'id' => 'keep',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'apply',
					'body' => 'This draft lasts as long as your visit. Apply for lab access before you go and it comes with you, as a private experiment.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'first_screen_editor',
			'title' => 'First time a screen is opened',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'screen_editor',
			'surface' => 'classic',
			'audience' => 'both',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'write',
					'body' => 'Write what the reader sees up here. The choices are below it: give each one its words, or add a choice to a new screen. A screen with no choices is an ending.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'first_login_tour',
			'title' => 'First login tour of the side buttons',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'first_login',
			'surface' => 'both',
			'audience' => 'logged_in',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 10,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'welcome',
					'role' => 'explain',
					'pose' => 'offer',
					'highlight' => '',
					'body' => 'Welcome to the lab, {user}! What would you like to do first?',
					'choices' => array(
						array('id' => 'start_writing', 'label' => 'Write something'),
						array('id' => 'start_reading', 'label' => 'Read something'),
						array('id' => 'show_around', 'label' => 'Show me around'),
						array('id' => 'leave_alone', 'label' => 'Leave me alone'),
					),
				),
				array(
					'id' => 'home',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'home',
					'body' => 'Home is the front of the lab. Your latest experiments sit here, ready to open. If you have none yet, this is where you start your first. There is something to read below, too.',
					'choices' => array('next'),
				),
				array(
					'id' => 'news',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'news',
					'body' => 'News is the board for lab notes and updates.',
					'choices' => array('next'),
				),
				array(
					'id' => 'browse',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'browse',
					'body' => 'Browse is the catalog of experiments. Search it when you want something in particular to read.',
					'choices' => array('next'),
				),
				array(
					'id' => 'office',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'office',
					'body' => 'My Office is your desk. Your whole bookshelf is in there, with your messages, your Ledger and your Degrees.',
					'body_lite' => 'My Office is your desk. Your experiments are in there, with their Results, your Ledger and your account.',
					'choices' => array('next'),
				),
				array(
					'id' => 'choose',
					'role' => 'explain',
					'pose' => 'offer',
					'highlight' => '',
					'body' => 'That is the row of buttons. Where do you want to go?',
					'choices' => array(
						array('id' => 'start_writing', 'label' => 'Write something'),
						array('id' => 'start_reading', 'label' => 'Read something'),
						array('id' => 'leave_alone', 'label' => 'Leave me alone'),
					),
				),
			),
		),
		array(
			'key' => 'story_first_screen',
			'title' => 'First screen written',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'story_first_screen',
			'surface' => 'both',
			'audience' => 'logged_in',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'next',
					'role' => 'explain',
					'pose' => 'done',
					'highlight' => 'start_card',
					'body' => 'That’s your first screen! Now give it a choice, and see where it leads.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'story_ready',
			'title' => 'First experiment could be published',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'story_ready',
			'surface' => 'both',
			'audience' => 'logged_in',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'publish',
					'role' => 'explain',
					'pose' => 'done',
					'highlight' => 'settings',
					'body' => 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from the Experiment Settings!',
					'body_lite' => 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from Settings!',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'meet_clipboard',
			'title' => 'The Clipboard, pointed out on Home',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'home',
			'surface' => 'classic',
			'audience' => 'logged_in',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'clipboard',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'clipboard',
					'body' => 'Up here is your Clipboard. It holds your notes, your to-dos and a checklist for new researchers.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'write_list',
			'title' => 'Writing in 3.1: the list of screens',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'write_list',
			'surface' => 'lite',
			'audience' => 'both',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => '',
					'body' => 'Every line here represents one screen. Open one to write it, then connect it to others with choices.',
					'choices' => array('done'),
				),
			),
		),
		array(
			'key' => 'write_screen',
			'title' => 'Writing in 3.1: one screen',
			'event_key' => 'feature_first_seen',
			'feature_key' => 'write_screen',
			'surface' => 'lite',
			'audience' => 'both',
			'mascot_key' => '',
			'frequency' => 'once',
			'priority' => 100,
			'enabled' => 1,
			'beats' => array(
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'write',
					'highlight' => '',
					'body' => 'When a reader gets here, they’ll see whatever you write. If you add choices, they’ll be able to choose one. If not, this is an end! Is it good? Bad? Ambiguous? Your call!',
					'choices' => array('done'),
				),
			),
		),
	);
}

/**
 * Built-in lines that were reworded: what the database was given before => what the seed says now.
 * Add a pair here when changing a seeded line, or only new databases get it.
 *
 * @return array<string,string>
 */
function choosology_guide_reworded_lines(): array
{
	return array(
		'Your Clipboard is up here. It holds your notes, your to-dos and a checklist for new researchers.'
			=> 'Up here is your Clipboard. It holds your notes, your to-dos and a checklist for new researchers.',
		'Every line here is a screen. Open one to write it, then give it choices that lead to others.'
			=> 'Every line here represents one screen. Open one to write it, then connect it to others with choices.',
		'Write what the reader sees, then add their choices below. A screen with no choices is an ending.'
			=> 'When a reader gets here, they’ll see whatever you write. If you add choices, they’ll be able to choose one. If not, this is an end! Is it good? Bad? Ambiguous? Your call!',
		'You have a beginning and an ending. Preview it, then publish from Settings when you’re ready.'
			=> 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from Settings!',
		'You have a beginning and an ending. Preview it, then publish from Experiment settings when you’re ready.'
			=> 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from the Experiment Settings!',
		'Home is the front of the lab. Featured experiments and recent notes start here.'
			=> 'Home is the front of the lab. Your latest experiments sit here, ready to open. If you have none yet, this is where you start your first. There is something to read below, too.',
		'Browse is the catalog of experiments. This is where you start reading.'
			=> 'Browse is the catalog of experiments. Search it when you want something in particular to read.',
		'My Office is your desk. This is where you start writing a new experiment.'
			=> 'My Office is your desk. Your whole bookshelf is in there, with your messages, your Ledger and your Degrees.',
		'Ledger is your record on this screen. The rest of your desk, bookshelf included, is in My Office in Classic.'
			=> 'My Office is your desk. Your experiments are in there, with their Results, your Ledger and your account.',
		'Ledger is your record on this screen. A new experiment is started from My Office in Classic.'
			=> 'My Office is your desk. Your experiments are in there, with their Results, your Ledger and your account.',
		'Experiment settings holds the title, the colours and who can see it. Nobody but you can until you publish.'
			=> 'Experiment settings holds the title, the colors and who can see it. Nobody but you can until you publish.',
	);
}

/**
 * Pure: beats with the reworded lines in place. A line an admin has written stays as it is.
 *
 * @param list<array<string,mixed>> $beats
 * @return list<array<string,mixed>>
 */
function choosology_guide_reword_beats(array $beats): array
{
	$new = choosology_guide_reworded_lines();
	foreach ($beats as $i => $beat) {
		foreach (array('body', 'body_lite') as $field) {
			$line = is_array($beat) ? ($beat[$field] ?? null) : null;
			if (is_string($line) && isset($new[$line])) {
				$beats[$i][$field] = $new[$line];
			}
		}
	}
	return $beats;
}

/**
 * Built-in tours that gained steps: the steps the database was given before. A tour still exactly
 * like that gets the seed's steps; one an admin has edited keeps its own.
 *
 * @return array<string, list<array<string,mixed>>>
 */
function choosology_guide_former_beats(): array
{
	return array(
		/* For a day 3.1 was told "Experiment Settings", which is Classic's name for them. */
		'story_ready' => array(
				array(
					'id' => 'publish',
					'role' => 'explain',
					'pose' => 'done',
					'highlight' => 'settings',
					'body' => 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from the Experiment Settings!',
					'body_lite' => 'Once you think you might be done, make sure to Preview the experiment first. If you’re ready to go, publish from the Experiment Settings!',
					'choices' => array('done'),
				),
		),
		'first_screen_editor' => array(
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'explain',
					'body' => 'Write what the reader sees up here. The choices are below it: give each one its words, or add a choice to a new screen. A screen with no choices is an ending.',
					'choices' => array('done'),
				),
		),
		/* It began with the side buttons; now with the question. */
		'first_login_tour' => array(
				array(
					'id' => 'home',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'home',
					'body' => 'Home is the front of the lab. Your latest experiments sit here, ready to open. If you have none yet, this is where you start your first. There is something to read below, too.',
					'choices' => array('next'),
				),
				array(
					'id' => 'news',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'news',
					'body' => 'News is the board for lab notes and updates.',
					'choices' => array('next'),
				),
				array(
					'id' => 'browse',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'browse',
					'body' => 'Browse is the catalog of experiments. Search it when you want something in particular to read.',
					'choices' => array('next'),
				),
				array(
					'id' => 'office',
					'role' => 'explain',
					'pose' => 'explain',
					'highlight' => 'office',
					'body' => 'My Office is your desk. Your whole bookshelf is in there, with your messages, your Ledger and your Degrees.',
					'body_lite' => 'My Office is your desk. Your experiments are in there, with their Results, your Ledger and your account.',
					'choices' => array('next'),
				),
				array(
					'id' => 'choose',
					'role' => 'explain',
					'pose' => 'offer',
					'highlight' => '',
					'body' => 'That is the row of buttons. Where do you want to go?',
					'choices' => array(
						array('id' => 'start_writing', 'label' => 'start writing'),
						array('id' => 'start_reading', 'label' => 'start reading'),
						array('id' => 'leave_alone', 'label' => 'please leave me alone'),
					),
				),
		),
		'first_graph_editor' => array(
				array(
					'id' => 'offer',
					'role' => 'offer_help',
					'pose' => 'offer',
					'body' => '',
					'choices' => array('accept', 'later', 'decline'),
				),
				array(
					'id' => 'explain',
					'role' => 'explain',
					'pose' => 'explain',
					'body' => 'Each box is a screen. Draw a choice from one screen to the next, then open a screen to write what the reader sees.',
					'choices' => array('done'),
				),
		),
	);
}

/**
 * Pure: a built-in tour's steps with what an older admin page dropped when it saved them (what they
 * point at, the words for 3.1, their own button labels) put back, where the step is otherwise ours.
 *
 * @param list<array<string,mixed>> $beats
 * @param list<array<string,mixed>> $seed
 * @return list<array<string,mixed>>
 */
function choosology_guide_mend_beats(array $beats, array $seed): array
{
	$seed = array_column($seed, null, 'id');
	foreach ($beats as $i => $beat) {
		$own = is_array($beat) ? ($seed[(string) ($beat['id'] ?? '')] ?? null) : null;
		if ($own === null || array_key_exists('highlight', $beat) || !array_key_exists('highlight', $own) || ($beat['body'] ?? '') !== $own['body']) {
			continue;
		}
		$beats[$i] = array_replace($beat, array_intersect_key($own, array('highlight' => 1, 'body_lite' => 1)));
		if (choosology_guide_beat_choice_ids($beat) === choosology_guide_beat_choice_ids($own)) {
			$beats[$i]['choices'] = $own['choices'];
		}
	}
	return $beats;
}

/** Bring stored built-in lines and steps up to date. Returns how many interactions changed. */
function choosology_guide_refresh_lines(mysqli $db): int
{
	$changed = 0;
	$former = choosology_guide_former_beats();
	$seed = array_column(choosology_guide_interaction_seed(), 'beats', 'key');
	foreach (choosology_db_all($db, 'SELECT id, interaction_key, beats_json FROM guide_interactions') as $row) {
		$beats = json_decode((string) $row['beats_json'], true);
		$reworded = is_array($beats) ? choosology_guide_reword_beats($beats) : $beats;
		$key = (string) $row['interaction_key'];
		if (is_array($reworded) && isset($seed[$key])) {
			$reworded = choosology_guide_mend_beats($reworded, $former[$key] ?? $seed[$key]);
			$reworded = choosology_guide_mend_beats($reworded, $seed[$key]);
		}
		if (isset($former[$key]) && ($beats == $former[$key] || $reworded == $former[$key])) {
			$reworded = $seed[$key];
		}
		if ($reworded !== $beats) {
			$json = json_encode($reworded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$changed += max(0, choosology_db_exec($db, 'UPDATE guide_interactions SET beats_json = ? WHERE id = ?', array($json, (int) $row['id'])));
		}
	}
	choosology_guide_interactions_forget();
	return $changed;
}

function choosology_guide_seed_defaults(mysqli $db): void
{
	foreach (choosology_guide_mascot_seed() as $mascot) {
		$key = (string) $mascot['key'];
		if (!choosology_guide_key_ok($key)) {
			continue;
		}
		$esc = mysqli_real_escape_string($db, $key);
		$r = mysqli_query($db, "SELECT id FROM guide_mascots WHERE mascot_key='$esc' LIMIT 1");
		if ($r && mysqli_fetch_assoc($r)) {
			continue;
		}
		$dialog = json_encode(
			array(
				'lines' => $mascot['lines'],
				'choices' => $mascot['choices'],
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		$theme = json_encode($mascot['theme'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$portraits = json_encode($mascot['portraits'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($dialog === false || $theme === false || $portraits === false) {
			continue;
		}
		$name = mysqli_real_escape_string($db, (string) $mascot['display_name']);
		$enabled = !empty($mascot['enabled']) ? 1 : 0;
		$isDefault = !empty($mascot['is_default']) ? 1 : 0;
		$sort = (int) ($mascot['sort_order'] ?? 0);
		@mysqli_query(
			$db,
			"INSERT INTO guide_mascots
				(mascot_key, display_name, enabled, is_default, theme_json, lines_json, portraits_json, sort_order)
			 VALUES
				('$esc', '$name', $enabled, $isDefault, '" . mysqli_real_escape_string($db, $theme) . "',
				 '" . mysqli_real_escape_string($db, $dialog) . "',
				 '" . mysqli_real_escape_string($db, $portraits) . "', $sort)"
		);
	}

	foreach (choosology_guide_interaction_seed() as $interaction) {
		$key = (string) $interaction['key'];
		if (!choosology_guide_key_ok($key)) {
			continue;
		}
		$esc = mysqli_real_escape_string($db, $key);
		$r = mysqli_query($db, "SELECT id FROM guide_interactions WHERE interaction_key='$esc' LIMIT 1");
		if ($r && mysqli_fetch_assoc($r)) {
			continue;
		}
		$beats = json_encode($interaction['beats'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($beats === false) {
			continue;
		}
		$title = mysqli_real_escape_string($db, (string) $interaction['title']);
		$event = mysqli_real_escape_string($db, (string) $interaction['event_key']);
		$feature = mysqli_real_escape_string($db, (string) ($interaction['feature_key'] ?? ''));
		$surface = mysqli_real_escape_string($db, choosology_guide_surface_normalize((string) $interaction['surface']));
		$audience = mysqli_real_escape_string($db, choosology_guide_audience_normalize((string) $interaction['audience']));
		$mascotKey = mysqli_real_escape_string($db, (string) ($interaction['mascot_key'] ?? ''));
		$frequency = mysqli_real_escape_string($db, (string) ($interaction['frequency'] ?? 'once'));
		$priority = (int) ($interaction['priority'] ?? 100);
		$enabled = !empty($interaction['enabled']) ? 1 : 0;
		@mysqli_query(
			$db,
			"INSERT INTO guide_interactions
				(interaction_key, title, event_key, feature_key, surface, audience, mascot_key, frequency, priority, enabled, beats_json)
			 VALUES
				('$esc', '$title', '$event', '$feature', '$surface', '$audience', '$mascotKey', '$frequency', $priority, $enabled,
				 '" . mysqli_real_escape_string($db, $beats) . "')"
		);
	}
	choosology_guide_interactions_forget();
}

function choosology_guide_surface_normalize(string $surface): string
{
	$surface = strtolower(trim($surface));
	if ($surface === 'lite' || $surface === 'both') {
		return $surface;
	}
	return 'classic';
}

function choosology_guide_audience_normalize(string $audience): string
{
	$audience = strtolower(trim($audience));
	if ($audience === 'logged_in' || $audience === 'anonymous') {
		return $audience;
	}
	return 'both';
}

function choosology_guide_flag_on($value): bool
{
	if (is_bool($value)) {
		return $value;
	}
	if (is_int($value) || is_float($value)) {
		return ((int) $value) !== 0;
	}
	$s = strtolower(trim((string) $value));
	if ($s === '' || $s === '1' || $s === 'on' || $s === 'true' || $s === 'yes') {
		return true;
	}
	return false;
}

function choosology_guide_cookie_enabled(): bool
{
	if (!isset($_COOKIE[CHOOSOLOGY_GUIDE_COOKIE])) {
		return true;
	}
	return choosology_guide_flag_on($_COOKIE[CHOOSOLOGY_GUIDE_COOKIE]);
}

function choosology_guide_cookie_set(bool $on): void
{
	$value = $on ? 'on' : 'off';
	$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	setcookie(CHOOSOLOGY_GUIDE_COOKIE, $value, array(
		'expires' => time() + 60 * 60 * 24 * 365,
		'path' => '/',
		'secure' => $secure,
		'httponly' => false,
		'samesite' => 'Lax',
	));
	$_COOKIE[CHOOSOLOGY_GUIDE_COOKIE] = $value;
}

function choosology_guide_enabled_for_user(?mysqli $db, string $uname): bool
{
	$uname = trim($uname);
	if ($db instanceof mysqli && $uname !== '') {
		$row = choosology_member_known($uname) ?? choosology_db_one($db, 'SELECT guide_enabled FROM users WHERE name = ?', array($uname));
		if ($row !== null) {
			return choosology_guide_flag_on($row['guide_enabled']);
		}
	}
	return choosology_guide_cookie_enabled();
}

function choosology_guide_enabled(?mysqli $db = null): bool
{
	if (!($db instanceof mysqli) && isset($GLOBALS['db']) && $GLOBALS['db'] instanceof mysqli) {
		$db = $GLOBALS['db'];
	}
	if ($db instanceof mysqli && !empty($_SESSION['user'])) {
		return choosology_guide_enabled_for_user($db, (string) $_SESSION['user']);
	}
	return choosology_guide_cookie_enabled();
}

function choosology_guide_set_enabled(?mysqli $db, bool $on): void
{
	choosology_guide_cookie_set($on);
	if (!($db instanceof mysqli)) {
		if (isset($GLOBALS['db']) && $GLOBALS['db'] instanceof mysqli) {
			$db = $GLOBALS['db'];
		} else {
			return;
		}
	}
	if (!empty($_SESSION['user'])) {
		choosology_db_exec($db, 'UPDATE users SET guide_enabled = ? WHERE name = ?', array($on ? 1 : 0, (string) $_SESSION['user']));
		choosology_member_forget();
	}
}

function choosology_guide_subject_key(): string
{
	if (!empty($_SESSION['user'])) {
		$name = trim((string) $_SESSION['user']);
		if ($name !== '') {
			return 'u:' . $name;
		}
	}
	if (session_status() === PHP_SESSION_ACTIVE) {
		$sid = session_id();
		if (is_string($sid) && $sid !== '') {
			return 's:' . $sid;
		}
	}
	return 's:none';
}

function choosology_guide_snooze_seconds(): int
{
	return 86400;
}

/**
 * Keep {feature}, {body}, {name}, and {user}. Strip tags so dialog stays plain text.
 *
 * @param array<string, string> $vars
 */
function choosology_guide_interpolate(string $template, array $vars): string
{
	$repl = array();
	foreach (array('feature', 'body', 'name', 'user') as $key) {
		$repl['{' . $key . '}'] = (string) ($vars[$key] ?? '');
	}
	$out = strtr($template, $repl);
	$out = trim(strip_tags($out));
	return $out;
}

/**
 * @param array<string, mixed> $theme
 * @return array{accent:string, paper:string, ink:string}
 */
function choosology_guide_theme_tokens(array $theme): array
{
	$defaults = array(
		'accent' => '#c4a35a',
		'paper' => '#f4ecd8',
		'ink' => '#1c1a16',
	);
	$out = array();
	foreach ($defaults as $key => $fallback) {
		$raw = isset($theme[$key]) ? strtolower(trim((string) $theme[$key])) : '';
		if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $raw)) {
			$raw = $fallback;
		}
		$out[$key] = $raw;
	}
	return $out;
}

/**
 * @param array<string, mixed> $mascot
 * @param array<string, string> $vars
 */
function choosology_guide_resolve_line(array $mascot, string $role, string $body, array $vars): string
{
	$template = '';
	$lines = $mascot['lines'][$role] ?? null;
	if (is_array($lines)) {
		foreach ($lines as $line) {
			$line = trim((string) $line);
			if ($line !== '') {
				$template = $line;
				break;
			}
		}
	}
	if ($template === '' && trim($body) !== '') {
		$template = $body;
	}
	if ($template === '') {
		$template = 'Want a hand with {feature}?';
	}
	$vars['body'] = choosology_guide_interpolate($body, $vars); /* what is written on a step has its own {user} */
	return choosology_guide_interpolate($template, $vars);
}

/**
 * @param array<string, mixed> $mascot
 */
function choosology_guide_choice_label(array $mascot, string $choiceId): string
{
	$choices = $mascot['choices'] ?? array();
	if (is_array($choices) && isset($choices[$choiceId]) && trim((string) $choices[$choiceId]) !== '') {
		return trim((string) $choices[$choiceId]);
	}
	$fallback = array(
		'accept' => 'Show me',
		'decline' => 'No thanks',
		'later' => 'Later',
		'done' => 'Got it',
		'next' => 'Next',
		'start_writing' => 'Write something',
		'start_reading' => 'Read something',
		'show_around' => 'Show me around',
		'leave_alone' => 'Leave me alone',
	);
	return $fallback[$choiceId] ?? $choiceId;
}

/**
 * What each button does, for the admin page too.
 *
 * @return array<string, array{0:string,1:string}> id => [effect, what an admin reads]
 */
function choosology_guide_choice_registry(): array
{
	return array(
		'next' => array('advance', 'the next step'),
		'done' => array('advance', 'the same, for a last step'),
		'accept' => array('advance', 'yes to an offer: the next step'),
		'show_around' => array('advance', 'the next step'),
		'later' => array('snooze', 'closes it and asks again after a day'),
		'decline' => array('dismiss', 'closes it for good'),
		'start_writing' => array('finish', 'ends it and goes to writing'),
		'start_reading' => array('finish', 'ends it and goes to Browse'),
		'leave_alone' => array('dismiss', 'closes it and turns the guide off'),
	);
}

function choosology_guide_choice_effect(string $choiceId): string
{
	/* The x every step has. */
	return $choiceId === 'close' ? 'close' : (choosology_guide_choice_registry()[$choiceId][0] ?? '');
}

/**
 * Where a finished tour choice should send the reader. Empty means stay put. Someone with nothing
 * written yet starts on Home, which asks them for a title; their bookshelf would be empty.
 */
function choosology_guide_choice_destination(string $choiceId, string $surface, bool $hasWritten = true): string
{
	$surface = choosology_guide_surface_normalize($surface);
	if ($choiceId === 'start_writing') {
		if ($surface === 'lite') {
			require_once dirname(__DIR__) . '/paths-config.php';
			require_once __DIR__ . '/lite-helpers.php';
			return choosology_lite_url('write.php');
		}
		return $hasWritten ? '#/mystuff/experiments' : '#/home';
	}
	if ($choiceId === 'start_reading') {
		if ($surface === 'lite') {
			if (!function_exists('choosology_site_url')) {
				require_once dirname(__DIR__) . '/paths-config.php';
			}
			if (!function_exists('choosology_lite_url')) {
				require_once __DIR__ . '/lite-helpers.php';
			}
			return choosology_lite_url('browse.php');
		}
		return '#/browse';
	}
	return '';
}

/**
 * Arm the first-login tour for this session.
 *
 * A progress reset deletes the seen rows, so the next login runs the tour again.
 * A normal later login still has those rows, a finished tour does too, and an
 * opt-out (including "please leave me alone") keeps the guide switched off.
 *
 * @param array<string, mixed> $userRow
 */
function choosology_guide_arm_first_login(mysqli $db, array $userRow): void
{
	$name = trim((string) ($userRow['name'] ?? ''));
	if ($name === '') {
		unset($_SESSION['choosology_first_login']);
		return;
	}
	if (!choosology_guide_enabled_for_user($db, $name)) {
		unset($_SESSION['choosology_first_login']);
		return;
	}
	/* What visitors were told is no use once their visit is long over. */
	choosology_db_exec($db, "DELETE FROM guide_seen WHERE subject_key LIKE 's:%' AND first_seen_at < NOW() - INTERVAL 7 DAY");
	choosology_db_exec($db, "DELETE FROM guide_progress WHERE subject_key LIKE 's:%' AND updated_at < NOW() - INTERVAL 7 DAY");
	$subject = 'u:' . $name;
	$seen = choosology_guide_has_seen($db, $subject, 'first_login', 'classic')
		|| choosology_guide_has_seen($db, $subject, 'first_login', 'lite');
	if ($seen) {
		unset($_SESSION['choosology_first_login']);
		return;
	}
	$_SESSION['choosology_first_login'] = 1;
}

/**
 * A visitor became a member: what the guide told them goes with them, so it doesn't start again.
 * Try writing's tour stands for the editor's own, which has the same first steps: finished, turned
 * down or never answered, it stays that way; part-way, it goes on from there.
 *
 * @param string $from the visitor's subject key, taken before their session changed its id
 */
function choosology_guide_carry_over(mysqli $db, string $from, string $name): void
{
	$to = 'u:' . $name;
	if (strncmp($from, 's:', 2) !== 0 || $from === 's:none' || $name === '') {
		return;
	}
	choosology_db_exec($db, 'INSERT IGNORE INTO guide_seen (subject_key, feature_key, surface, first_seen_at)
		SELECT ?, feature_key, surface, first_seen_at FROM guide_seen WHERE subject_key = ?', array($to, $from));
	choosology_db_exec($db, 'INSERT IGNORE INTO guide_progress (subject_key, interaction_key, status, beat_id, snooze_until, updated_at)
		SELECT ?, interaction_key, status, beat_id, snooze_until, updated_at FROM guide_progress WHERE subject_key = ?', array($to, $from));
	choosology_db_exec($db, 'DELETE FROM guide_seen WHERE subject_key = ?', array($from));
	choosology_db_exec($db, 'DELETE FROM guide_progress WHERE subject_key = ?', array($from));

	$tour = choosology_guide_load_progress($db, $to)['first_try_writing'] ?? null;
	if ($tour === null) {
		return;
	}
	choosology_guide_mark_seen($db, $to, 'graph_editor', 'classic');
	$status = $tour['status'] === 'offered' ? 'completed' : $tour['status'];
	$beat = in_array($tour['beat_id'], array('explain', 'grow'), true) ? $tour['beat_id'] : 'settings';
	choosology_guide_save_progress($db, $to, 'first_graph_editor', $status, $beat, $tour['snooze_until']);
}

/**
 * @param array<string, mixed> $beat
 * @return list<string>
 */
function choosology_guide_beat_choice_ids(array $beat): array
{
	$ids = array();
	$choices = $beat['choices'] ?? array();
	if (!is_array($choices)) {
		return $ids;
	}
	foreach ($choices as $choice) {
		if (is_array($choice)) {
			$id = trim((string) ($choice['id'] ?? ''));
		} else {
			$id = trim((string) $choice);
		}
		if ($id !== '') {
			$ids[] = $id;
		}
	}
	$broken = $ids !== array();
	foreach ($ids as $id) {
		if (strpos($id, 'object Object') === false) {
			$broken = false;
			break;
		}
	}
	if ($broken && (string) ($beat['id'] ?? '') === 'choose') {
		return array('start_writing', 'start_reading', 'leave_alone');
	}
	return $ids;
}

/**
 * @param array<string, mixed> $beat
 * @param array<string, mixed> $mascot
 */
function choosology_guide_beat_choice_label(array $beat, array $mascot, string $choiceId): string
{
	$choices = $beat['choices'] ?? array();
	if (is_array($choices)) {
		foreach ($choices as $choice) {
			if (!is_array($choice)) {
				continue;
			}
			if ((string) ($choice['id'] ?? '') !== $choiceId) {
				continue;
			}
			$label = trim((string) ($choice['label'] ?? ''));
			if ($label !== '') {
				return $label;
			}
		}
	}
	return choosology_guide_choice_label($mascot, $choiceId);
}

/**
 * @param list<array<string, mixed>> $beats
 * @return array<string, mixed>|null
 */
function choosology_guide_beat_by_id(array $beats, string $id): ?array
{
	if ($id !== '') {
		foreach ($beats as $beat) {
			if ((string) ($beat['id'] ?? '') === $id) {
				return $beat;
			}
		}
	}
	return isset($beats[0]) && is_array($beats[0]) ? $beats[0] : null;
}

/**
 * @param list<array<string, mixed>> $beats
 * @return array<string, mixed>|null
 */
function choosology_guide_next_beat(array $beats, string $id): ?array
{
	$index = null;
	foreach ($beats as $i => $beat) {
		if ((string) ($beat['id'] ?? '') === $id) {
			$index = $i;
			break;
		}
	}
	if ($index === null) {
		return isset($beats[0]) ? $beats[0] : null;
	}
	$next = $index + 1;
	return isset($beats[$next]) && is_array($beats[$next]) ? $beats[$next] : null;
}

/**
 * Pick the interaction that should speak, if any.
 *
 * Progress statuses: offered, in_progress, snoozed, completed, dismissed.
 * Each interaction is said once to each person, however long they have known the page: that is
 * how a tip an admin adds later reaches everyone.
 * Open progress (offered / in_progress) still resumes. Expired snoozes resume too.
 *
 * @param list<array<string, mixed>> $interactions
 * @param array{
 *   event:string,
 *   feature:string,
 *   surface:string,
 *   audience:string,
 *   now:int,
 *   progress:array<string, array{status:string, beat_id?:string, snooze_until?:?string}>
 * } $ctx
 * @return array<string, mixed>|null
 */
function choosology_guide_select_interaction(array $interactions, array $ctx): ?array
{
	$matches = array();
	$event = (string) ($ctx['event'] ?? '');
	$feature = (string) ($ctx['feature'] ?? '');
	$surface = choosology_guide_surface_normalize((string) ($ctx['surface'] ?? 'classic'));
	$audience = choosology_guide_audience_normalize((string) ($ctx['audience'] ?? 'both'));
	if ($audience === 'both') {
		$audience = 'logged_in';
	}
	$now = (int) ($ctx['now'] ?? time());
	$progress = is_array($ctx['progress'] ?? null) ? $ctx['progress'] : array();

	foreach ($interactions as $interaction) {
		if (empty($interaction['enabled'])) {
			continue;
		}
		if ((string) ($interaction['event_key'] ?? '') !== $event) {
			continue;
		}
		$wantFeature = (string) ($interaction['feature_key'] ?? '');
		if ($wantFeature !== '' && $wantFeature !== $feature) {
			continue;
		}
		$wantSurface = choosology_guide_surface_normalize((string) ($interaction['surface'] ?? 'both'));
		if ($wantSurface !== 'both' && $wantSurface !== $surface) {
			continue;
		}
		$wantAudience = (string) ($interaction['audience'] ?? 'both');
		if ($wantAudience !== 'both' && $wantAudience !== $audience) {
			continue;
		}
		$key = (string) ($interaction['key'] ?? '');
		$prog = isset($progress[$key]) && is_array($progress[$key]) ? $progress[$key] : null;
		if ($prog) {
			$status = (string) ($prog['status'] ?? '');
			if ($status === 'completed' || $status === 'dismissed') {
				continue;
			}
			if ($status === 'snoozed') {
				$until = isset($prog['snooze_until']) ? strtotime((string) $prog['snooze_until']) : false;
				if ($until !== false && $until > $now) {
					continue;
				}
			}
		}
		$matches[] = $interaction;
	}

	if (!$matches) {
		return null;
	}
	usort($matches, static function (array $a, array $b): int {
		$pa = (int) ($a['priority'] ?? 100);
		$pb = (int) ($b['priority'] ?? 100);
		if ($pa === $pb) {
			return strcmp((string) ($a['key'] ?? ''), (string) ($b['key'] ?? ''));
		}
		return $pa <=> $pb;
	});
	return $matches[0];
}

/**
 * @param list<array<string, mixed>> $mascots
 * @return array<string, mixed>|null
 */
function choosology_guide_pick_mascot(array $mascots, string $preferredKey): ?array
{
	$enabled = array();
	foreach ($mascots as $mascot) {
		if (!empty($mascot['enabled'])) {
			$enabled[] = $mascot;
		}
	}
	if ($preferredKey !== '') {
		foreach ($enabled as $mascot) {
			if ((string) ($mascot['key'] ?? '') === $preferredKey) {
				return $mascot;
			}
		}
	}
	foreach ($enabled as $mascot) {
		if (!empty($mascot['is_default'])) {
			return $mascot;
		}
	}
	return $enabled[0] ?? null;
}

/**
 * The mascot a member has chosen in My Office → Furnishings (the "mascot" slot, whose items are
 * named after the packs). '' = the site's default.
 */
function choosology_guide_member_mascot(mysqli $db, string $user): string
{
	$item = $user === '' ? '' : (string) choosology_db_value($db, "SELECT item_key FROM office_loadout WHERE uname = ? AND slot = 'mascot'", array($user));
	return strncmp($item, 'mascot__', 8) === 0 ? substr($item, 8) : '';
}

/**
 * @param array<string, mixed> $interaction
 * @param array<string, mixed> $mascot
 * @param array{status?:string, beat_id?:string}|null $progress
 * @param array<string, string> $vars
 * @return array<string, mixed>|null
 */
function choosology_guide_present(array $interaction, array $mascot, ?array $progress, array $vars): ?array
{
	$beats = $interaction['beats'] ?? array();
	if (!is_array($beats) || !$beats) {
		return null;
	}
	$beatId = is_array($progress) ? (string) ($progress['beat_id'] ?? '') : '';
	$beat = choosology_guide_beat_by_id($beats, $beatId);
	if (!$beat) {
		return null;
	}
	$role = (string) ($beat['role'] ?? 'offer_help');
	$surface = choosology_guide_surface_normalize((string) ($vars['surface'] ?? 'classic'));
	if ($surface === 'lite' && trim((string) ($beat['body_lite'] ?? '')) !== '') {
		$body = (string) $beat['body_lite'];
	} else {
		$body = (string) ($beat['body'] ?? '');
	}
	$vars['name'] = (string) ($mascot['display_name'] ?? '');
	$vars['body'] = $body;
	$text = choosology_guide_resolve_line($mascot, $role, $body, $vars);
	$choices = array();
	foreach (choosology_guide_beat_choice_ids($beat) as $choiceId) {
		if (choosology_guide_choice_effect($choiceId) === '') {
			continue;
		}
		$label = choosology_guide_beat_choice_label($beat, $mascot, $choiceId);
		if ($label === '' || strpos($label, 'object Object') !== false) {
			$label = choosology_guide_choice_label($mascot, $choiceId);
		}
		$choices[] = array(
			'id' => $choiceId,
			'label' => $label,
		);
	}
	if (!$choices) {
		return null;
	}
	$pose = (string) ($beat['pose'] ?? 'idle');
	$portraits = is_array($mascot['portraits'] ?? null) ? $mascot['portraits'] : array();
	$path = (string) ($portraits[$pose] ?? $portraits['idle'] ?? '');
	$url = '';
	if ($path !== '' && strpos($path, '..') === false && !preg_match('#^(https?:)?//#i', $path)) {
		$url = function_exists('choosology_site_url')
			? choosology_site_url(function_exists('choosology_asset') ? choosology_asset($path) : $path)
			: ('/' . ltrim($path, '/'));
	}
	$feature = (string) ($vars['feature_key'] ?? ($interaction['feature_key'] ?? ''));
	return array(
		'interaction_key' => (string) ($interaction['key'] ?? ''),
		'event' => (string) ($interaction['event_key'] ?? ''),
		'feature' => $feature,
		'feature_label' => (string) ($vars['feature'] ?? choosology_guide_feature_label($feature)),
		'mascot' => array(
			'key' => (string) ($mascot['key'] ?? ''),
			'name' => (string) ($mascot['display_name'] ?? ''),
			'pose' => $pose,
			'portrait_url' => $url,
			'theme' => choosology_guide_theme_tokens(is_array($mascot['theme'] ?? null) ? $mascot['theme'] : array()),
		),
		'beat' => array(
			'id' => (string) ($beat['id'] ?? ''),
			'text' => $text,
			'highlight' => (string) ($beat['highlight'] ?? ''),
			'choices' => $choices,
		),
	);
}

/**
 * @param array<string, mixed> $interaction
 * @param array{status?:string, beat_id?:string, snooze_until?:?string} $progress
 * @return array{ok:bool, error?:string, status?:string, beat_id?:string, snooze_until?:?string, finished?:bool}
 */
function choosology_guide_apply_choice(array $interaction, array $progress, string $choiceId, int $now): array
{
	$beats = $interaction['beats'] ?? array();
	if (!is_array($beats)) {
		$beats = array();
	}
	$beat = choosology_guide_beat_by_id($beats, (string) ($progress['beat_id'] ?? ''));
	if (!$beat) {
		return array('ok' => false, 'error' => 'That step is no longer available.');
	}
	$allowed = choosology_guide_beat_choice_ids($beat);
	$effect = choosology_guide_choice_effect($choiceId);
	if ($effect === 'close') {
		/* Closing an offer is a no; closing a step part-way means they have what they wanted. */
		$effect = ($beat['role'] ?? '') === 'offer_help' ? 'dismiss' : 'finish';
	} elseif (!in_array($choiceId, $allowed, true)) {
		return array('ok' => false, 'error' => 'That choice is not available.');
	}
	$beatId = (string) ($beat['id'] ?? '');
	if ($effect === 'snooze') {
		return array(
			'ok' => true,
			'status' => 'snoozed',
			'beat_id' => $beatId,
			'snooze_until' => date('Y-m-d H:i:s', $now + choosology_guide_snooze_seconds()),
			'finished' => false,
		);
	}
	if ($effect === 'dismiss') {
		return array(
			'ok' => true,
			'status' => 'dismissed',
			'beat_id' => $beatId,
			'snooze_until' => null,
			'finished' => true,
		);
	}
	if ($effect !== 'advance' && $effect !== 'finish') {
		return array('ok' => false, 'error' => 'That choice is not available.');
	}
	$next = $effect === 'finish' ? null : choosology_guide_next_beat($beats, $beatId);
	if (!$next) {
		return array(
			'ok' => true,
			'status' => 'completed',
			'beat_id' => $beatId,
			'snooze_until' => null,
			'finished' => true,
		);
	}
	return array(
		'ok' => true,
		'status' => 'in_progress',
		'beat_id' => (string) ($next['id'] ?? ''),
		'snooze_until' => null,
		'finished' => false,
	);
}

/**
 * @param array<string, mixed> $offer
 * @param array{action?:string, next?:string} $opts
 */
function choosology_guide_render_panel(array $offer, string $mode = 'classic', array $opts = array()): string
{
	$mode = $mode === 'lite' ? 'lite' : 'classic';
	$theme = choosology_guide_theme_tokens(is_array($offer['mascot']['theme'] ?? null) ? $offer['mascot']['theme'] : array());
	$style = '--guide-accent:' . $theme['accent'] . ';--guide-paper:' . $theme['paper'] . ';--guide-ink:' . $theme['ink'] . ';';
	$name = (string) ($offer['mascot']['name'] ?? 'Guide');
	$text = (string) ($offer['beat']['text'] ?? '');
	$portrait = (string) ($offer['mascot']['portrait_url'] ?? '');
	$feature = (string) ($offer['feature'] ?? '');
	$key = (string) ($offer['interaction_key'] ?? '');
	$highlight = (string) ($offer['beat']['highlight'] ?? '');
	$esc = static function (string $value): string {
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	};
	$choicesHtml = '';
	$choices = $offer['beat']['choices'] ?? array();
	if (is_array($choices)) {
		foreach ($choices as $choice) {
			if (!is_array($choice)) {
				continue;
			}
			$id = (string) ($choice['id'] ?? '');
			$label = (string) ($choice['label'] ?? $id);
			if ($mode === 'lite') {
				$choicesHtml .= '<button type="submit" class="guide-choice" name="choice" value="' . $esc($id) . '">' . $esc($label) . '</button>';
			} else {
				$choicesHtml .= '<button type="button" class="guide-choice" data-guide-choice="' . $esc($id) . '">' . $esc($label) . '</button>';
			}
		}
	}
	$img = $portrait !== ''
		? '<img class="guide-portrait" src="' . $esc($portrait) . '" alt="" width="88" height="106">'
		: '<span class="guide-portrait guide-portrait--empty" aria-hidden="true"></span>';
	$close = '<button type="' . ($mode === 'lite' ? 'submit" name="choice" value="close"' : 'button" data-guide-choice="close"')
		. ' class="guide-close" aria-label="' . $esc(t('common.close')) . '">&times;</button>';
	$inner = $img
		. '<div class="guide-bubble">'
		. '<p class="guide-name">' . $esc($name) . '</p>'
		. '<p class="guide-text">' . $esc($text) . '</p>'
		. '<div class="guide-choices">' . $choicesHtml . '</div>'
		. $close
		. '</div>';
	$attrs = ' id="guide_panel" class="guide-panel guide-panel--' . $mode . '" style="' . $esc($style) . '"'
		. ' data-feature="' . $esc($feature) . '" data-interaction="' . $esc($key) . '"'
		. ($highlight !== '' ? (' data-highlight="' . $esc($highlight) . '"') : '')
		. ' role="region" aria-label="' . $esc($name) . '"';
	if ($mode === 'lite') {
		$action = $esc((string) ($opts['action'] ?? ''));
		$next = $esc((string) ($opts['next'] ?? ''));
		return '<form method="post" action="' . $action . '"' . $attrs . '>'
			. '<input type="hidden" name="interaction_key" value="' . $esc($key) . '">'
			. '<input type="hidden" name="next" value="' . $next . '">'
			. $inner
			. '</form>';
	}
	return '<aside' . $attrs . '>' . $inner . '</aside>';
}

/**
 * @return list<array<string, mixed>>
 */
function choosology_guide_load_mascots(mysqli $db): array
{
	$out = array();
	$r = mysqli_query($db, 'SELECT * FROM guide_mascots ORDER BY sort_order ASC, id ASC');
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$dialog = json_decode((string) ($row['lines_json'] ?? ''), true);
		$theme = json_decode((string) ($row['theme_json'] ?? ''), true);
		$portraits = json_decode((string) ($row['portraits_json'] ?? ''), true);
		if (!is_array($dialog)) {
			$dialog = array();
		}
		$out[] = array(
			'key' => (string) ($row['mascot_key'] ?? ''),
			'display_name' => (string) ($row['display_name'] ?? ''),
			'enabled' => (int) ($row['enabled'] ?? 0) === 1,
			'is_default' => (int) ($row['is_default'] ?? 0) === 1,
			'sort_order' => (int) ($row['sort_order'] ?? 0),
			'theme' => is_array($theme) ? $theme : array(),
			'lines' => is_array($dialog['lines'] ?? null) ? $dialog['lines'] : array(),
			'choices' => is_array($dialog['choices'] ?? null) ? $dialog['choices'] : array(),
			/* What is in the folder now, so new art and new poses need no saving here. */
			'portraits' => choosology_guide_mascot_scan_portraits((string) $row['mascot_key']) ?: (is_array($portraits) ? $portraits : array()),
		);
	}
	return $out;
}

/** After changing a tip: what was read no longer holds. */
function choosology_guide_interactions_forget(): void
{
	unset($GLOBALS['CHOOSOLOGY_GUIDE_INTERACTIONS']);
}

/**
 * Every tip, read once per request.
 *
 * @return list<array<string, mixed>>
 */
function choosology_guide_load_interactions(mysqli $db): array
{
	if (isset($GLOBALS['CHOOSOLOGY_GUIDE_INTERACTIONS'])) {
		return $GLOBALS['CHOOSOLOGY_GUIDE_INTERACTIONS'];
	}
	$out = array();
	$r = mysqli_query($db, 'SELECT * FROM guide_interactions ORDER BY priority ASC, id ASC');
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$beats = json_decode((string) ($row['beats_json'] ?? ''), true);
		if (!is_array($beats)) {
			continue;
		}
		$out[] = array(
			'key' => (string) ($row['interaction_key'] ?? ''),
			'title' => (string) ($row['title'] ?? ''),
			'event_key' => (string) ($row['event_key'] ?? ''),
			'feature_key' => (string) ($row['feature_key'] ?? ''),
			'surface' => (string) ($row['surface'] ?? 'both'),
			'audience' => (string) ($row['audience'] ?? 'both'),
			'mascot_key' => (string) ($row['mascot_key'] ?? ''),
			'frequency' => (string) ($row['frequency'] ?? 'once'),
			'priority' => (int) ($row['priority'] ?? 100),
			'enabled' => (int) ($row['enabled'] ?? 0) === 1,
			'beats' => $beats,
		);
	}
	return $GLOBALS['CHOOSOLOGY_GUIDE_INTERACTIONS'] = $out;
}

/**
 * @return array<string, array{status:string, beat_id:string, snooze_until:?string}>
 */
function choosology_guide_load_progress(mysqli $db, string $subject): array
{
	$esc = mysqli_real_escape_string($db, $subject);
	$out = array();
	$r = mysqli_query(
		$db,
		"SELECT interaction_key, status, beat_id, snooze_until FROM guide_progress WHERE subject_key='$esc'"
	);
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$key = (string) ($row['interaction_key'] ?? '');
		$out[$key] = array(
			'status' => (string) ($row['status'] ?? ''),
			'beat_id' => (string) ($row['beat_id'] ?? ''),
			'snooze_until' => isset($row['snooze_until']) && $row['snooze_until'] !== null && $row['snooze_until'] !== ''
				? (string) $row['snooze_until']
				: null,
		);
	}
	return $out;
}

function choosology_guide_has_seen(mysqli $db, string $subject, string $feature, string $surface): bool
{
	$escS = mysqli_real_escape_string($db, $subject);
	$escF = mysqli_real_escape_string($db, $feature);
	$escU = mysqli_real_escape_string($db, $surface);
	$r = mysqli_query(
		$db,
		"SELECT id FROM guide_seen WHERE subject_key='$escS' AND feature_key='$escF' AND surface='$escU' LIMIT 1"
	);
	return (bool) ($r && mysqli_fetch_assoc($r));
}

function choosology_guide_mark_seen(mysqli $db, string $subject, string $feature, string $surface): void
{
	$escS = mysqli_real_escape_string($db, $subject);
	$escF = mysqli_real_escape_string($db, $feature);
	$escU = mysqli_real_escape_string($db, $surface);
	$now = date('Y-m-d H:i:s');
	@mysqli_query(
		$db,
		"INSERT IGNORE INTO guide_seen (subject_key, feature_key, surface, first_seen_at)
		 VALUES ('$escS', '$escF', '$escU', '$now')"
	);
}

function choosology_guide_save_progress(
	mysqli $db,
	string $subject,
	string $interactionKey,
	string $status,
	string $beatId,
	?string $snoozeUntil
): void {
	$escS = mysqli_real_escape_string($db, $subject);
	$escK = mysqli_real_escape_string($db, $interactionKey);
	$escStatus = mysqli_real_escape_string($db, $status);
	$escBeat = mysqli_real_escape_string($db, $beatId);
	$snoozeSql = $snoozeUntil === null || $snoozeUntil === ''
		? 'NULL'
		: ("'" . mysqli_real_escape_string($db, $snoozeUntil) . "'");
	$now = date('Y-m-d H:i:s');
	@mysqli_query(
		$db,
		"INSERT INTO guide_progress (subject_key, interaction_key, status, beat_id, snooze_until, updated_at)
		 VALUES ('$escS', '$escK', '$escStatus', '$escBeat', $snoozeSql, '$now')
		 ON DUPLICATE KEY UPDATE
			status = '$escStatus',
			beat_id = '$escBeat',
			snooze_until = $snoozeSql,
			updated_at = '$now'"
	);
}

/**
 * @param list<array<string, mixed>> $interactions
 */
function choosology_guide_has_candidate(array $interactions, string $event, string $feature, string $surface, string $audience): bool
{
	$surface = choosology_guide_surface_normalize($surface);
	foreach ($interactions as $interaction) {
		if (empty($interaction['enabled'])) {
			continue;
		}
		if ((string) ($interaction['event_key'] ?? '') !== $event) {
			continue;
		}
		$wantFeature = (string) ($interaction['feature_key'] ?? '');
		if ($wantFeature !== '' && $wantFeature !== $feature) {
			continue;
		}
		$wantSurface = choosology_guide_surface_normalize((string) ($interaction['surface'] ?? 'both'));
		if ($wantSurface !== 'both' && $wantSurface !== $surface) {
			continue;
		}
		$wantAudience = (string) ($interaction['audience'] ?? 'both');
		if ($wantAudience !== 'both' && $wantAudience !== $audience) {
			continue;
		}
		return true;
	}
	return false;
}

/**
 * @param array<string, mixed> $interaction
 * @param array<string, mixed>|null $progress
 * @return array<string, mixed>|null
 */
function choosology_guide_offer_from(array $interaction, array $mascots, ?array $progress, string $userName, string $varsSurface = 'classic', string $chosen = ''): ?array
{
	$mascot = choosology_guide_pick_mascot($mascots, (string) ($interaction['mascot_key'] ?? '') ?: $chosen);
	if (!$mascot) {
		return null;
	}
	$feature = (string) ($interaction['feature_key'] ?? '');
	$surface = choosology_guide_surface_normalize((string) ($varsSurface ?? 'classic'));
	$vars = array(
		'feature' => choosology_guide_feature_label($feature),
		'feature_key' => $feature,
		'user' => $userName,
		'name' => (string) ($mascot['display_name'] ?? ''),
		'body' => '',
		'surface' => $surface,
	);
	return choosology_guide_present($interaction, $mascot, $progress, $vars);
}

/**
 * Record a feature open and return the current offer, or null.
 *
 * Seen is recorded only when an interaction already targets this feature, so
 * signaling Ledger or the clipboard before a tour exists does not burn the
 * first-visit event.
 *
 * @return array<string, mixed>|null
 */
/**
 * What Help in 3.1's menu can start on a page: the first of its features that something enabled is
 * written for, whether or not this reader has had it. '' = nothing.
 *
 * @param list<string> $features
 */
function choosology_guide_help_feature(mysqli $db, array $features, string $surface): string
{
	$interactions = $features ? choosology_guide_load_interactions($db) : array();
	foreach ($features as $feature) {
		if (choosology_guide_feature_known($feature)
			&& choosology_guide_has_candidate($interactions, 'feature_first_seen', $feature, $surface, !empty($_SESSION['user']) ? 'logged_in' : 'anonymous')) {
			return $feature;
		}
	}
	return '';
}

/**
 * Help was pressed: whatever is written for this page starts over. It speaks even to someone who
 * turned the guide off, until it's answered; the guide stays off otherwise.
 */
function choosology_guide_help(mysqli $db, string $feature, string $surface): ?array
{
	if (choosology_guide_help_feature($db, array($feature), $surface) === '') {
		return null;
	}
	$interactions = array_column(choosology_guide_load_interactions($db), null, 'key');
	$asked = array();
	$ctx = array('event' => 'feature_first_seen', 'feature' => $feature, 'surface' => $surface, 'audience' => !empty($_SESSION['user']) ? 'logged_in' : 'anonymous');
	while (($i = choosology_guide_select_interaction(array_values($interactions), $ctx)) !== null) {
		choosology_guide_save_progress($db, choosology_guide_subject_key(), $i['key'], 'offered', (string) ($i['beats'][0]['id'] ?? ''), null);
		$asked[] = $i['key'];
		unset($interactions[$i['key']]);
	}
	$_SESSION['choosology_guide_asked'] = $asked;
	return choosology_guide_signal($db, $feature, $surface);
}

/** What Help started and hasn't been answered yet: interaction keys. */
function choosology_guide_asked(): array
{
	return (array) ($_SESSION['choosology_guide_asked'] ?? array());
}

function choosology_guide_signal(mysqli $db, string $feature, string $surface): ?array
{
	$feature = strtolower(trim($feature));
	if (!choosology_guide_feature_known($feature)) {
		return null;
	}
	$asked = choosology_guide_asked();
	$onlyAsked = !choosology_guide_enabled($db) || ($feature === 'first_login' && empty($_SESSION['choosology_first_login']));
	if ($onlyAsked && !$asked) {
		return null;
	}
	$surface = choosology_guide_surface_normalize($surface);
	$audience = !empty($_SESSION['user']) ? 'logged_in' : 'anonymous';
	$event = 'feature_first_seen';
	$interactions = choosology_guide_load_interactions($db);
	if ($onlyAsked) {
		$interactions = array_values(array_filter($interactions, static fn(array $i): bool => in_array($i['key'], $asked, true)));
	}
	if (!choosology_guide_has_candidate($interactions, $event, $feature, $surface, $audience)) {
		return null;
	}
	$subject = choosology_guide_subject_key();
	$already = choosology_guide_has_seen($db, $subject, $feature, $surface);
	$progress = choosology_guide_load_progress($db, $subject);
	$userName = !empty($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';
	/* Whoever turned down the tour of the editor doesn't want tips inside it either. */
	if (in_array($feature, array('screen_editor', 'story_first_screen', 'story_ready'), true)) {
		foreach (array('first_try_writing', 'first_graph_editor') as $tour) {
			if (in_array((string) ($progress[$tour]['status'] ?? ''), array('dismissed', 'snoozed'), true)) {
				return null;
			}
		}
	}
	$picked = choosology_guide_select_interaction($interactions, array(
		'event' => $event,
		'feature' => $feature,
		'surface' => $surface,
		'audience' => $audience,
		'now' => time(),
		'progress' => $progress,
	));
	if (!$picked) {
		return null;
	}
	$mascots = choosology_guide_load_mascots($db);
	$key = (string) $picked['key'];
	$prog = $progress[$key] ?? null;
	$offer = choosology_guide_offer_from($picked, $mascots, is_array($prog) ? $prog : null, $userName, $surface, choosology_guide_member_mascot($db, $userName));
	if (!$offer) {
		return null;
	}
	if (!$already) {
		choosology_guide_mark_seen($db, $subject, $feature, $surface);
		if ($feature === 'first_login') {
			$other = $surface === 'lite' ? 'classic' : 'lite';
			choosology_guide_mark_seen($db, $subject, $feature, $other);
		}
	}
	if (!is_array($prog) || (string) ($prog['status'] ?? '') === 'snoozed') {
		choosology_guide_save_progress($db, $subject, $key, 'offered', (string) $offer['beat']['id'], null);
	}
	return $offer;
}

/**
 * @return array{ok:bool, error?:string, offer:?array, feature:string}
 */
function choosology_guide_respond(mysqli $db, string $interactionKey, string $choiceId, string $surface = 'classic'): array
{
	$surface = choosology_guide_surface_normalize($surface);
	$empty = array('ok' => false, 'error' => 'That choice is not available.', 'offer' => null, 'feature' => '', 'goto' => '');
	if (!choosology_guide_key_ok($interactionKey) || choosology_guide_choice_effect($choiceId) === '') {
		return $empty;
	}
	if (!in_array($interactionKey, choosology_guide_asked(), true) && !choosology_guide_enabled($db)) {
		return array('ok' => true, 'offer' => null, 'feature' => '', 'goto' => '');
	}
	$interactions = choosology_guide_load_interactions($db);
	$interaction = null;
	foreach ($interactions as $row) {
		if ((string) ($row['key'] ?? '') === $interactionKey && !empty($row['enabled'])) {
			$interaction = $row;
			break;
		}
	}
	if (!$interaction) {
		return $empty;
	}
	$subject = choosology_guide_subject_key();
	$progress = choosology_guide_load_progress($db, $subject);
	$prog = $progress[$interactionKey] ?? null;
	if (!is_array($prog)) {
		return $empty;
	}
	$status = (string) ($prog['status'] ?? '');
	if ($status === 'completed' || $status === 'dismissed') {
		return array(
			'ok' => true,
			'offer' => null,
			'feature' => (string) ($interaction['feature_key'] ?? ''),
			'goto' => '',
		);
	}
	$applied = choosology_guide_apply_choice($interaction, $prog, $choiceId, time());
	if (empty($applied['ok'])) {
		return array(
			'ok' => false,
			'error' => (string) ($applied['error'] ?? 'That choice is not available.'),
			'offer' => null,
			'feature' => (string) ($interaction['feature_key'] ?? ''),
			'goto' => '',
		);
	}
	choosology_guide_save_progress(
		$db,
		$subject,
		$interactionKey,
		(string) $applied['status'],
		(string) $applied['beat_id'],
		$applied['snooze_until'] ?? null
	);
	$feature = (string) ($interaction['feature_key'] ?? '');
	$goto = '';
	if (!empty($applied['finished'])) {
		$goto = choosology_guide_choice_destination($choiceId, $surface, $choiceId !== 'start_writing'
			|| choosology_db_value($db, 'SELECT id FROM advs WHERE user = ? LIMIT 1', array((string) ($_SESSION['user'] ?? ''))) !== null);
		if ($choiceId === 'leave_alone') {
			choosology_guide_set_enabled($db, false);
			unset($_SESSION['choosology_guide_asked']);
		}
		if ($feature === 'first_login') {
			unset($_SESSION['choosology_first_login']);
		}
	}
	if (!empty($applied['finished']) || (string) ($applied['status'] ?? '') === 'snoozed') {
		if (isset($_SESSION['choosology_guide_asked'])) {
			$_SESSION['choosology_guide_asked'] = array_values(array_diff(choosology_guide_asked(), array($interactionKey)));
		}
		return array('ok' => true, 'offer' => null, 'feature' => $feature, 'goto' => $goto);
	}
	$mascots = choosology_guide_load_mascots($db);
	$userName = !empty($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';
	$offer = choosology_guide_offer_from($interaction, $mascots, array(
		'status' => (string) $applied['status'],
		'beat_id' => (string) $applied['beat_id'],
	), $userName, $surface, choosology_guide_member_mascot($db, $userName));
	return array(
		'ok' => true,
		'offer' => $offer,
		'feature' => $feature,
		'goto' => '',
	);
}
