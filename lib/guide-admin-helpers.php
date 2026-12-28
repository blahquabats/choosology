<?php
/**
 * Validated CRUD for mascot packs and guide interactions.
 */

require_once __DIR__ . '/guide-helpers.php';

function choosology_guide_admin_plain($value, int $max): string
{
	$text = trim(strip_tags((string) $value));
	if (function_exists('mb_substr')) {
		return mb_substr($text, 0, $max, 'UTF-8');
	}
	return substr($text, 0, $max);
}

/**
 * @return array{ok:bool,errors:list<string>,value?:array<string,mixed>}
 */
function choosology_guide_admin_validate_mascot(array $input): array
{
	$errors = array();
	$key = strtolower(trim((string) ($input['key'] ?? '')));
	$name = choosology_guide_admin_plain($input['display_name'] ?? '', 80);
	if (!choosology_guide_key_ok($key)) {
		$errors[] = 'Mascot key must use lowercase letters, numbers, and underscores.';
	}
	if ($name === '') {
		$errors[] = 'Mascot name is required.';
	}

	$themeInput = is_array($input['theme'] ?? null) ? $input['theme'] : array();
	foreach (array('accent', 'paper', 'ink') as $token) {
		$raw = strtolower(trim((string) ($themeInput[$token] ?? '')));
		if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $raw)) {
			$errors[] = ucfirst($token) . ' must be a hex color.';
		}
	}
	$theme = choosology_guide_theme_tokens($themeInput);
	$portraits = $key !== '' && choosology_guide_key_ok($key)
		? choosology_guide_mascot_scan_portraits($key)
		: array();

	$lines = array();
	$lineInput = is_array($input['lines'] ?? null) ? $input['lines'] : array();
	foreach (array('offer_help', 'explain', 'done') as $role) {
		$source = $lineInput[$role] ?? array();
		if (!is_array($source)) {
			$source = preg_split('/\r\n|\r|\n/', (string) $source);
		}
		$clean = array();
		foreach ($source as $line) {
			$line = choosology_guide_admin_plain($line, 2000);
			if ($line !== '') {
				$clean[] = $line;
			}
		}
		if (!$clean) {
			$errors[] = 'At least one ' . str_replace('_', ' ', $role) . ' line is required.';
		}
		$lines[$role] = $clean;
	}

	$choiceInput = is_array($input['choices'] ?? null) ? $input['choices'] : array();
	$choices = array();
	foreach (array('accept', 'decline', 'later', 'done', 'next') as $choice) {
		$label = choosology_guide_admin_plain($choiceInput[$choice] ?? '', 80);
		if ($label === '') {
			$errors[] = ucfirst($choice) . ' choice label is required.';
		}
		$choices[$choice] = $label;
	}

	if ($errors) {
		return array('ok' => false, 'errors' => $errors);
	}
	return array(
		'ok' => true,
		'errors' => array(),
		'value' => array(
			'key' => $key,
			'display_name' => $name,
			'enabled' => !empty($input['enabled']),
			'is_default' => !empty($input['is_default']),
			'sort_order' => max(-9999, min(9999, (int) ($input['sort_order'] ?? 0))),
			'theme' => $theme,
			'portraits' => $portraits,
			'lines' => $lines,
			'choices' => $choices,
		),
	);
}

/**
 * @param list<string> $mascotKeys
 * @return array{ok:bool,errors:list<string>,value?:array<string,mixed>}
 */
function choosology_guide_admin_validate_interaction(array $input, array $mascotKeys): array
{
	$errors = array();
	$key = strtolower(trim((string) ($input['key'] ?? '')));
	$title = choosology_guide_admin_plain($input['title'] ?? '', 120);
	$event = trim((string) ($input['event_key'] ?? ''));
	$feature = trim((string) ($input['feature_key'] ?? ''));
	$surface = trim((string) ($input['surface'] ?? ''));
	$audience = trim((string) ($input['audience'] ?? ''));
	$mascot = trim((string) ($input['mascot_key'] ?? ''));
	if (!choosology_guide_key_ok($key)) {
		$errors[] = 'Interaction key must use lowercase letters, numbers, and underscores.';
	}
	if ($title === '') {
		$errors[] = 'Interaction title is required.';
	}
	if (!isset(choosology_guide_event_registry()[$event])) {
		$errors[] = 'Choose a registered event.';
	}
	if ($feature !== '' && !isset(choosology_guide_feature_registry()[$feature])) {
		$errors[] = 'Choose a registered feature.';
	}
	if (!in_array($surface, array('classic', 'lite', 'both'), true)) {
		$errors[] = 'Choose a valid surface.';
	}
	if (!in_array($audience, array('both', 'logged_in', 'anonymous'), true)) {
		$errors[] = 'Choose a valid audience.';
	}
	if ($mascot !== '' && !in_array($mascot, $mascotKeys, true)) {
		$errors[] = 'Choose an existing mascot.';
	}

	$beats = array();
	$beatIds = array();
	$beatInput = is_array($input['beats'] ?? null) ? $input['beats'] : array();
	if (!$beatInput || count($beatInput) > 20) {
		$errors[] = 'Interactions need between 1 and 20 dialog beats.';
	}
	foreach ($beatInput as $rawBeat) {
		if (!is_array($rawBeat)) {
			$errors[] = 'Each beat must be an object.';
			continue;
		}
		$id = strtolower(trim((string) ($rawBeat['id'] ?? '')));
		$role = strtolower(trim((string) ($rawBeat['role'] ?? '')));
		$pose = strtolower(trim((string) ($rawBeat['pose'] ?? '')));
		if (!choosology_guide_key_ok($id) || isset($beatIds[$id])) {
			$errors[] = 'Beat IDs must be unique lowercase keys.';
		} else {
			$beatIds[$id] = true;
		}
		if (!in_array($role, array('offer_help', 'explain', 'done'), true)) {
			$errors[] = 'Beat role must be offer_help, explain, or done.';
		}
		if (!choosology_guide_key_ok($pose)) {
			$errors[] = 'Beat pose must be a lowercase key.';
		}
		$highlight = trim((string) ($rawBeat['highlight'] ?? ''));
		if ($highlight !== '' && !isset(choosology_guide_highlight_registry()[$highlight])) {
			$errors[] = 'Choose something the guide can point at.';
		}
		$choices = array();
		$labels = array();
		$choiceInput = is_array($rawBeat['choices'] ?? null) ? $rawBeat['choices'] : array();
		foreach ($choiceInput as $choice) {
			$label = '';
			if (is_array($choice)) {
				$label = choosology_guide_admin_plain($choice['label'] ?? '', 80);
				$choice = trim((string) ($choice['id'] ?? ''));
			} else {
				$choice = trim((string) $choice);
			}
			if ($label !== '') {
				$labels[$choice] = $label;
			}
			if (choosology_guide_choice_effect($choice) === '') {
				$errors[] = 'Unknown beat choice: ' . $choice;
				continue;
			}
			if (!in_array($choice, $choices, true)) {
				$choices[] = $choice;
			}
		}
		if (!$choices) {
			$errors[] = 'Every beat needs at least one choice.';
		}
		$lite = choosology_guide_admin_plain($rawBeat['body_lite'] ?? '', 2000);
		$beats[] = array(
			'id' => $id,
			'role' => $role,
			'pose' => $pose,
			'highlight' => $highlight,
			'body' => choosology_guide_admin_plain($rawBeat['body'] ?? '', 2000),
		) + ($lite !== '' ? array('body_lite' => $lite) : array()) + array(
			/* A button with words of its own keeps them; the others use the mascot's. */
			'choices' => array_map(static fn(string $id) => isset($labels[$id]) ? array('id' => $id, 'label' => $labels[$id]) : $id, $choices),
		);
	}

	if ($errors) {
		return array('ok' => false, 'errors' => array_values(array_unique($errors)));
	}
	return array(
		'ok' => true,
		'errors' => array(),
		'value' => array(
			'key' => $key,
			'title' => $title,
			'event_key' => $event,
			'feature_key' => $feature,
			'surface' => $surface,
			'audience' => $audience,
			'mascot_key' => $mascot,
			'frequency' => 'once',
			'priority' => max(-9999, min(9999, (int) ($input['priority'] ?? 100))),
			'enabled' => !empty($input['enabled']),
			'beats' => $beats,
		),
	);
}

/** How members come by a mascot: it's an item in My Office, kept in Admin → Office Shop. */
function choosology_guide_admin_shop_note(mysqli $db, array $mascot): string
{
	require_once __DIR__ . '/office-helpers.php';
	$item = choosology_office_catalog_map($db)['mascot__' . $mascot['key']] ?? null;
	if (!empty($mascot['is_default'])) {
		return 'Speaks to visitors and new members, until someone equips another’s doll in My Office.' . ($item === null ? ' It has no doll yet: add one under Office Shop.' : '');
	}
	if ($item === null) {
		return 'Members can’t choose it yet. Add its doll under Office Shop: slot Mascot, with this mascot’s name.';
	}
	if (empty($item['active'])) {
		return 'Its doll isn’t offered in the Office Shop, so only members who own it can choose it.';
	}
	return (int) $item['price'] > 0
		? 'In the Office Shop for ' . (int) $item['price'] . ' DataScrip. Members who equip its doll are guided by it.'
		: 'Members who own its doll can choose it (Office Shop).';
}

/**
 * @return array{ok:bool,error?:string,mascot?:array<string,mixed>}
 */
function choosology_guide_admin_save_mascot(mysqli $db, array $input): array
{
	$validated = choosology_guide_admin_validate_mascot($input);
	if (empty($validated['ok'])) {
		return array('ok' => false, 'error' => implode(' ', $validated['errors']));
	}
	$m = $validated['value'];
	$key = mysqli_real_escape_string($db, $m['key']);
	$name = mysqli_real_escape_string($db, $m['display_name']);
	$theme = mysqli_real_escape_string($db, (string) json_encode($m['theme'], JSON_UNESCAPED_SLASHES));
	$portraits = mysqli_real_escape_string($db, (string) json_encode($m['portraits'], JSON_UNESCAPED_SLASHES));
	$dialog = mysqli_real_escape_string($db, (string) json_encode(array(
		'lines' => $m['lines'],
		'choices' => $m['choices'],
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	$enabled = $m['enabled'] ? 1 : 0;
	$isDefault = $m['is_default'] ? 1 : 0;
	$sort = (int) $m['sort_order'];
	if ((!$isDefault || !$enabled) && (int) choosology_db_value($db, 'SELECT is_default FROM guide_mascots WHERE mascot_key = ?', array($m['key'])) === 1) {
		return array('ok' => false, 'error' => 'This is the mascot that speaks. Make another one the default first.');
	}
	if ($isDefault && !$enabled) {
		return array('ok' => false, 'error' => 'The default mascot has to be enabled.');
	}
	if ($isDefault) {
		mysqli_query($db, 'UPDATE guide_mascots SET is_default=0');
	}
	$ok = mysqli_query(
		$db,
		"INSERT INTO guide_mascots
			(mascot_key, display_name, enabled, is_default, theme_json, lines_json, portraits_json, sort_order)
		 VALUES ('$key', '$name', $enabled, $isDefault, '$theme', '$dialog', '$portraits', $sort)
		 ON DUPLICATE KEY UPDATE
			display_name='$name', enabled=$enabled, is_default=$isDefault,
			theme_json='$theme', lines_json='$dialog', portraits_json='$portraits', sort_order=$sort"
	);
	return $ok
		? array('ok' => true, 'mascot' => $m)
		: array('ok' => false, 'error' => 'Mascot could not be saved.');
}

/**
 * @return array{ok:bool,error?:string,interaction?:array<string,mixed>}
 */
function choosology_guide_admin_save_interaction(mysqli $db, array $input): array
{
	$mascotKeys = array_map(static function (array $m): string {
		return (string) $m['key'];
	}, choosology_guide_load_mascots($db));
	$validated = choosology_guide_admin_validate_interaction($input, $mascotKeys);
	if (empty($validated['ok'])) {
		return array('ok' => false, 'error' => implode(' ', $validated['errors']));
	}
	$i = $validated['value'];
	$key = mysqli_real_escape_string($db, $i['key']);
	$title = mysqli_real_escape_string($db, $i['title']);
	$event = mysqli_real_escape_string($db, $i['event_key']);
	$feature = mysqli_real_escape_string($db, $i['feature_key']);
	$surface = mysqli_real_escape_string($db, $i['surface']);
	$audience = mysqli_real_escape_string($db, $i['audience']);
	$mascot = mysqli_real_escape_string($db, $i['mascot_key']);
	$beats = mysqli_real_escape_string($db, (string) json_encode($i['beats'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	$priority = (int) $i['priority'];
	$enabled = $i['enabled'] ? 1 : 0;
	$ok = mysqli_query(
		$db,
		"INSERT INTO guide_interactions
			(interaction_key, title, event_key, feature_key, surface, audience, mascot_key, frequency, priority, enabled, beats_json)
		 VALUES ('$key', '$title', '$event', '$feature', '$surface', '$audience', '$mascot', 'once', $priority, $enabled, '$beats')
		 ON DUPLICATE KEY UPDATE
			title='$title', event_key='$event', feature_key='$feature', surface='$surface',
			audience='$audience', mascot_key='$mascot', frequency='once',
			priority=$priority, enabled=$enabled, beats_json='$beats'"
	);
	choosology_guide_interactions_forget();
	return $ok
		? array('ok' => true, 'interaction' => $i)
		: array('ok' => false, 'error' => 'Interaction could not be saved.');
}

/**
 * @return array{ok:bool,error?:string}
 */
function choosology_guide_admin_delete_mascot(mysqli $db, string $key): array
{
	$key = strtolower(trim($key));
	foreach (choosology_guide_mascot_seed() as $seed) {
		if ((string) $seed['key'] === $key) {
			return array('ok' => false, 'error' => 'Built-in mascots can be reset, not deleted.');
		}
	}
	if (!choosology_guide_key_ok($key)) {
		return array('ok' => false, 'error' => 'Invalid mascot key.');
	}
	$esc = mysqli_real_escape_string($db, $key);
	$refs = mysqli_query($db, "SELECT id FROM guide_interactions WHERE mascot_key='$esc' LIMIT 1");
	if ($refs && mysqli_fetch_assoc($refs)) {
		return array('ok' => false, 'error' => 'This mascot is used by an interaction.');
	}
	$ok = mysqli_query($db, "DELETE FROM guide_mascots WHERE mascot_key='$esc' LIMIT 1");
	return $ok && mysqli_affected_rows($db) > 0
		? array('ok' => true)
		: array('ok' => false, 'error' => 'Mascot not found.');
}

/**
 * @return array{ok:bool,error?:string}
 */
function choosology_guide_admin_delete_interaction(mysqli $db, string $key): array
{
	$key = strtolower(trim($key));
	foreach (choosology_guide_interaction_seed() as $seed) {
		if ((string) $seed['key'] === $key) {
			return array('ok' => false, 'error' => 'Built-in interactions can be reset, not deleted.');
		}
	}
	if (!choosology_guide_key_ok($key)) {
		return array('ok' => false, 'error' => 'Invalid interaction key.');
	}
	$esc = mysqli_real_escape_string($db, $key);
	$ok = mysqli_query($db, "DELETE FROM guide_interactions WHERE interaction_key='$esc' LIMIT 1");
	if (!$ok || mysqli_affected_rows($db) < 1) {
		return array('ok' => false, 'error' => 'Interaction not found.');
	}
	mysqli_query($db, "DELETE FROM guide_progress WHERE interaction_key='$esc'");
	choosology_guide_interactions_forget();
	return array('ok' => true);
}

/**
 * @return array{ok:bool,error?:string}
 */
function choosology_guide_admin_reset_mascot(mysqli $db, string $key): array
{
	foreach (choosology_guide_mascot_seed() as $seed) {
		if ((string) $seed['key'] === $key) {
			return choosology_guide_admin_save_mascot($db, $seed);
		}
	}
	return array('ok' => false, 'error' => 'No built-in mascot uses that key.');
}

/**
 * @return array{ok:bool,error?:string}
 */
function choosology_guide_admin_reset_interaction(mysqli $db, string $key): array
{
	foreach (choosology_guide_interaction_seed() as $seed) {
		if ((string) $seed['key'] === $key) {
			return choosology_guide_admin_save_interaction($db, $seed);
		}
	}
	return array('ok' => false, 'error' => 'No built-in interaction uses that key.');
}

/**
 * Side-effect-free preview of an interaction draft.
 *
 * @return array{ok:bool,error?:string,offer?:array<string,mixed>,html?:string}
 */
function choosology_guide_admin_preview(
	mysqli $db,
	array $interactionInput,
	string $beatId = '',
	string $previewMascot = ''
): array {
	$mascots = choosology_guide_load_mascots($db);
	$keys = array_map(static function (array $m): string {
		return (string) $m['key'];
	}, $mascots);
	$validated = choosology_guide_admin_validate_interaction($interactionInput, $keys);
	if (empty($validated['ok'])) {
		return array('ok' => false, 'error' => implode(' ', $validated['errors']));
	}
	$interaction = $validated['value'];
	$preferred = trim($previewMascot) !== '' ? trim($previewMascot) : (string) $interaction['mascot_key'];
	if ($preferred !== '' && !in_array($preferred, $keys, true)) {
		return array('ok' => false, 'error' => 'Mascot not found.');
	}
	$mascot = choosology_guide_pick_mascot($mascots, $preferred);
	if (!$mascot) {
		return array('ok' => false, 'error' => 'Choose a mascot to preview.');
	}
	$feature = (string) $interaction['feature_key'];
	$offer = choosology_guide_present(
		$interaction,
		$mascot,
		array('beat_id' => $beatId),
		array(
			'feature' => choosology_guide_feature_label($feature),
			'feature_key' => $feature,
			'user' => (string) ($_SESSION['user'] ?? 'Preview User'),
			'name' => (string) $mascot['display_name'],
			'body' => '',
		)
	);
	if (!$offer) {
		return array('ok' => false, 'error' => 'Preview could not be rendered.');
	}
	$next = choosology_guide_next_beat($interaction['beats'], (string) $offer['beat']['id']);
	$html = choosology_guide_render_panel($offer, 'classic');
	$html = str_replace(
		array('id="guide_panel"', 'data-guide-choice='),
		array('id="guide_preview_panel"', 'data-guide-preview-choice='),
		$html
	);
	return array(
		'ok' => true,
		'offer' => $offer,
		'html' => $html,
		'next' => $next === null ? '' : (string) $next['id'],
	);
}

/**
 * Pose names already used by beats, plus the standard set and any png on disk.
 *
 * @return list<string>
 */
function choosology_guide_admin_expected_poses(mysqli $db): array
{
	$poses = array(
		'done' => true,
		'explain' => true,
		'idle' => true,
		'offer' => true,
	);
	foreach (choosology_guide_load_interactions($db) as $interaction) {
		$beats = $interaction['beats'] ?? array();
		if (!is_array($beats)) {
			continue;
		}
		foreach ($beats as $beat) {
			if (!is_array($beat)) {
				continue;
			}
			$pose = strtolower(trim((string) ($beat['pose'] ?? '')));
			if (choosology_guide_key_ok($pose)) {
				$poses[$pose] = true;
			}
		}
	}
	$root = dirname(__DIR__) . '/images/mascots';
	if (is_dir($root)) {
		$entries = scandir($root);
		if (is_array($entries)) {
			foreach ($entries as $entry) {
				if ($entry === '.' || $entry === '..' || !choosology_guide_key_ok((string) $entry)) {
					continue;
				}
				foreach (array_keys(choosology_guide_mascot_scan_portraits((string) $entry)) as $pose) {
					$poses[$pose] = true;
				}
			}
		}
	}
	$list = array_keys($poses);
	sort($list);
	return $list;
}

/**
 * @param list<string> $expectedPoses
 * @return array{found:array<string,string>,missing:list<string>,poses:list<string>}
 */
function choosology_guide_pose_inventory(string $key, array $expectedPoses, ?string $baseDir = null): array
{
	$found = choosology_guide_mascot_scan_portraits($key, $baseDir);
	$poses = array();
	foreach ($expectedPoses as $pose) {
		$pose = strtolower(trim((string) $pose));
		if (choosology_guide_key_ok($pose)) {
			$poses[$pose] = true;
		}
	}
	foreach (array_keys($found) as $pose) {
		$poses[$pose] = true;
	}
	$list = array_keys($poses);
	sort($list);
	$missing = array();
	foreach ($list as $pose) {
		if (!isset($found[$pose])) {
			$missing[] = $pose;
		}
	}
	return array(
		'found' => $found,
		'missing' => $missing,
		'poses' => $list,
	);
}
