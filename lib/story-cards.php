<?php
/**
 * What experiment cards show (Browse, Home, author profiles), fetched for a
 * whole list at once: one query for the stories, one for their ratings, one for their pictures.
 *
 *   $cards = choosology_story_cards_details($db, choosology_story_card_rows($db, $where, 'ORDER BY … LIMIT 12'));
 *   foreach ($cards as $card) echo buildMiniFlag($card, $name, true);      (buildadvflag.php)
 *
 * A card never runs a query of its own: something new on a card is a column here, or a lookup
 * for the whole list in choosology_story_cards_details().
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/rating-helpers.php';

/**
 * The stories matching $where (SQL on `a` = advs), in the order $tail gives. Only stories with a
 * starting screen. Named columns only, so nothing from the screen replaces the story's own.
 *
 * @return list<array<string,mixed>>
 */
function choosology_story_card_rows(mysqli $db, string $where, string $tail = ''): array
{
	return choosology_db_all($db, "SELECT a.id AS aid, a.pic AS advpic, a.title AS advtitle, a.user AS advuser,
			a.avail, a.review_hold, a.rating, a.description, a.created, a.published, a.bg, a.bgpic, a.tags,
			a.textstyle, a.titlestyle, a.box, a.borderwidth, a.border, a.shelf_color,
			a.read_words_total, a.read_words_play, a.read_endings, a.content_labels, a.labels_stated
		FROM advs a
		INNER JOIN advscreens s ON s.id = a.`begin`
		WHERE $where $tail");
}

/**
 * The same rows with their readers' rating (`rating_summary`) and, for full-size cards, the
 * reader's own (`rating_mine`), and with their pictures looked up ready for display.
 *
 * @param list<array<string,mixed>> $rows from choosology_story_card_rows()
 * @return list<array<string,mixed>>
 */
function choosology_story_cards_details(mysqli $db, array $rows, bool $fullSize = false, string $reader = ''): array
{
	$ids = array_map('intval', array_column($rows, 'aid'));
	$summaries = choosology_rating_summaries($db, $ids);
	$mine = $fullSize ? choosology_rating_mine_all($db, $reader, $ids) : array();
	choosology_pics_usable(array_column($rows, 'advpic'));
	foreach ($rows as $i => $row) {
		$id = (int) $row['aid'];
		$rows[$i]['rating_summary'] = $summaries[$id];
		$rows[$i]['rating_mine'] = $mine[$id] ?? 0;
	}
	return $rows;
}

/**
 * Full-size cards for these stories, in the order given; ids that don't exist are left out.
 *
 * @param list<int|string> $ids
 * @return list<array<string,mixed>>
 */
function choosology_story_cards_by_id(mysqli $db, array $ids, string $reader = ''): array
{
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
	if ($ids === array()) {
		return array();
	}
	$list = implode(',', $ids);
	return choosology_story_cards_details($db, choosology_story_card_rows($db, "a.id IN ($list)", "ORDER BY FIELD(a.id, $list)"), true, $reader);
}
