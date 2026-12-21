<?php
/**
 * Starting structures for a new experiment: blank screens and choices added
 * after the starting screen. Offered only while an experiment has a single
 * screen. The starting screen's name and text are never changed.
 */

require_once __DIR__ . '/i18n.php';

/**
 * key => label, in menu order.
 *
 * @return array<string,string>
 */
function choosology_structure_options(): array
{
	return array(
		'quick' => t('editor.structure.quick'),
		'standard' => t('editor.structure.standard'),
		'larger' => t('editor.structure.larger'),
	);
}

/**
 * Child counts per level, from the starting screen down. The last level is
 * the endings.
 *
 * @return list<int|list<int>>|null A level may list a count per parent.
 */
function choosology_structure_shape(string $key): ?array
{
	switch ($key) {
		case 'quick':
			return array(2);          // start -> 2 endings
		case 'standard':
			return array(2, array(2, 3)); // start -> A, B; A -> 2 endings, B -> 3
		case 'larger':
			return array(3, 2, 2);    // start -> 3 -> 6 -> 12 endings
	}
	return null;
}

/**
 * Plan the new screens. 'start' is the existing screen; every other node is
 * new. Endings are laid out in one column, each branch centred on its
 * endings, and the whole plan is shifted so the starting screen keeps its
 * position on the canvas.
 *
 * @return array<string,array{name:string,x:int,y:int,children:list<string>,ending:bool}>|null
 */
function choosology_structure_plan(string $key, int $startX, int $startY): ?array
{
	$shape = choosology_structure_shape($key);
	if ($shape === null) {
		return null;
	}
	/* On the editor's 57px grid (vised/setup.js): a card is three cells wide, so a
	   column is the card plus one empty cell and a row is the card plus one. */
	$colStep = 4 * 57;
	$rowStep = 2 * 57;
	$nodes = array('start' => array('name' => '', 'x' => $startX, 'y' => 0, 'children' => array(), 'ending' => false, 'depth' => 0));
	$level = array('start');
	$depths = count($shape);
	$endingNo = 0;
	for ($d = 0; $d < $depths; $d++) {
		$isLast = $d === $depths - 1;
		$next = array();
		foreach ($level as $i => $parent) {
			$spec = $shape[$d];
			$count = is_array($spec) ? (int) ($spec[$i] ?? 2) : (int) $spec;
			for ($c = 0; $c < $count; $c++) {
				$key2 = $parent === 'start' ? chr(65 + $c) : $parent . ($c + 1);
				if ($isLast) {
					$endingNo++;
					$id = 'end' . $endingNo;
					$name = t('editor.structure.ending_name', array('n' => $endingNo));
				} else {
					$id = $key2;
					$name = t('editor.structure.branch_name', array('key' => $key2));
				}
				$nodes[$id] = array(
					'name' => $name,
					'x' => $startX + ($d + 1) * $colStep,
					'y' => 0,
					'children' => array(),
					'ending' => $isLast,
					'depth' => $d + 1,
				);
				$nodes[$parent]['children'][] = $id;
				$next[] = $id;
			}
		}
		$level = $next;
	}

	/* Endings stack in order; parents sit at the middle of their children. */
	$row = 0;
	$place = function (string $id) use (&$place, &$nodes, &$row, $rowStep): int {
		if (!$nodes[$id]['children']) {
			$nodes[$id]['y'] = $row * $rowStep;
			$row++;
			return $nodes[$id]['y'];
		}
		$ys = array();
		foreach ($nodes[$id]['children'] as $child) {
			$ys[] = $place($child);
		}
		/* Middle of the children, kept on a grid row. */
		$nodes[$id]['y'] = (int) round((min($ys) + max($ys)) / 2 / 57) * 57;
		return $nodes[$id]['y'];
	};
	$place('start');
	$shift = $startY - $nodes['start']['y'];
	if (min(array_column($nodes, 'y')) + $shift < 20) {
		/* Move down by whole grid cells so the screens stay on the grid. */
		$shift += (int) ceil((20 - (min(array_column($nodes, 'y')) + $shift)) / 57) * 57;
	}
	foreach ($nodes as $id => $node) {
		$nodes[$id]['y'] = $id === 'start' ? $startY : $node['y'] + $shift;
		unset($nodes[$id]['depth']);
	}
	return $nodes;
}

/**
 * Number of endings a structure adds (for messages and tests).
 */
function choosology_structure_ending_count(array $plan): int
{
	$n = 0;
	foreach ($plan as $node) {
		if (!empty($node['ending'])) {
			$n++;
		}
	}
	return $n;
}

/**
 * Add a structure to an experiment that has exactly one screen.
 *
 * @return array{ok:int,error?:string,added?:int,endings?:int}
 */
function choosology_structure_apply(mysqli $db, int $advid, string $user, string $key): array
{
	if (!isset(choosology_structure_options()[$key])) {
		return array('ok' => 0, 'error' => t('editor.structure.error_choose'));
	}
	$escUser = mysqli_real_escape_string($db, $user);
	$advRes = mysqli_query($db, "SELECT id, `begin` FROM advs WHERE id = $advid AND user = '$escUser' LIMIT 1");
	$adv = $advRes ? mysqli_fetch_assoc($advRes) : null;
	if (!$adv) {
		return array('ok' => 0, 'error' => t('editor.error.experiment_not_yours'));
	}

	mysqli_begin_transaction($db);
	try {
		$res = mysqli_query($db, "SELECT * FROM advscreens WHERE advused = '$advid'
			AND IFNULL(deleted, 0) NOT IN (1, '1') FOR UPDATE");
		$screens = array();
		while ($res && ($row = mysqli_fetch_assoc($res))) {
			$screens[] = $row;
		}
		if (count($screens) !== 1) {
			mysqli_rollback($db);
			return array('ok' => 0, 'error' => t('editor.structure.error_one_screen'));
		}
		$start = $screens[0];
		$startId = (int) $start['id'];

		$free = array();
		for ($i = 1; $i <= 8; $i++) {
			if (trim((string) ($start['choice' . $i] ?? '')) === '') {
				$free[] = $i;
			}
		}
		$plan = choosology_structure_plan($key, (int) ($start['xpos'] ?? 100), (int) ($start['ypos'] ?? 100));
		if ($plan === null || count($plan['start']['children']) > count($free)) {
			mysqli_rollback($db);
			return array('ok' => 0, 'error' => t('editor.structure.error_full'));
		}

		$now = date('Y-m-d H:i:s');
		$ids = array('start' => $startId);
		foreach ($plan as $node => $info) {
			if ($node === 'start') {
				continue;
			}
			$escName = mysqli_real_escape_string($db, $info['name']);
			$q = "INSERT INTO advscreens (
					`user`, `title`, `name`, `text`,
					`screenbgcolor`, `screenboxcolor`, `screenbordercolor`, `screenborderwidth`,
					`use_defaults`, `created`, `advused`, `xpos`, `ypos`, `deleted`, `wordcount`
				) VALUES (
					'$escUser', '', '$escName', '',
					'#ffffff', '#ccddff', '#9999cc', 2,
					1, '$now', '$advid', " . (int) $info['x'] . ", " . (int) $info['y'] . ", 0, 0
				)";
			if (!mysqli_query($db, $q)) {
				throw new RuntimeException(mysqli_error($db));
			}
			$ids[$node] = (int) mysqli_insert_id($db);
		}

		foreach ($plan as $node => $info) {
			if (!$info['children']) {
				continue;
			}
			$sets = array();
			$slots = $node === 'start' ? $free : range(1, 8);
			foreach ($info['children'] as $n => $child) {
				$choice = t('editor.structure.choice_text', array('n' => $n + 1)) . '|Q-D-|' . $ids[$child];
				$sets[] = '`choice' . $slots[$n] . "` = '" . mysqli_real_escape_string($db, $choice) . "'";
			}
			/* Only choice columns: the starting screen's name and text stay as they are. */
			$q = 'UPDATE advscreens SET ' . implode(', ', $sets) . ' WHERE id = ' . $ids[$node] . " AND advused = '$advid' LIMIT 1";
			if (!mysqli_query($db, $q)) {
				throw new RuntimeException(mysqli_error($db));
			}
		}

		if (trim((string) ($adv['begin'] ?? '')) === '') {
			mysqli_query($db, "UPDATE advs SET `begin` = '$startId' WHERE id = $advid LIMIT 1");
		}
		mysqli_commit($db);
	} catch (Throwable $e) {
		mysqli_rollback($db);
		$err = t('editor.structure.error_failed');
		if (getenv('CHOOSOLOGY_DEBUG') === '1') {
			$err .= ' ' . $e->getMessage();
		}
		return array('ok' => 0, 'error' => $err);
	}

	if (function_exists('choosology_adv_touch_edited')) {
		choosology_adv_touch_edited($db, $advid, $user);
	}
	return array('ok' => 1, 'added' => count($plan) - 1, 'endings' => choosology_structure_ending_count($plan));
}
