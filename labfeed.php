<?php
/**
 * Shared helpers for lab notes: `news` articles and one-line `updates` patch notes.
 */

require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/lib/feed-helpers.php';

/** Home mixed feed length (news + updates). */
const CHOOSOLOGY_HOME_FEED_LIMIT = 8;

/** News-tab updates page size. */
const CHOOSOLOGY_UPDATES_PAGE_SIZE = 15;

function choosology_count_updates(mysqli $db): int
{
	return (int) choosology_db_value($db, 'SELECT COUNT(*) FROM updates');
}

/**
 * @return list<array{id:int,text:string,whenposted:string}>
 */
function choosology_fetch_updates(mysqli $db, int $limit, int $offset = 0): array
{
	$limit = max(1, min(100, $limit));
	$offset = max(0, $offset);
	$rows = choosology_db_all($db, "SELECT id, `text`, whenposted FROM updates
		ORDER BY COALESCE(whenposted, '1970-01-01 00:00:00') DESC, id DESC LIMIT ? OFFSET ?", array($limit, $offset));
	$out = array();
	foreach ($rows as $row) {
		$out[] = array(
			'id' => (int) ($row['id'] ?? 0),
			'text' => (string) ($row['text'] ?? ''),
			'whenposted' => (string) ($row['whenposted'] ?? ''),
		);
	}
	return $out;
}

/**
 * Mixed recent feed for Home: news headlines + one-line updates, newest first.
 *
 * @return list<array{type:string,id:int,text:string,whenposted:string,href:?string}>
 */
function choosology_build_recent_feed(mysqli $db, int $limit = CHOOSOLOGY_HOME_FEED_LIMIT): array
{
	$limit = max(1, min(40, $limit));
	$pool = array();

	$newsRows = choosology_db_all($db, "SELECT id, headline, whenposted FROM news
		ORDER BY COALESCE(whenposted, '1970-01-01 00:00:00') DESC, id DESC LIMIT ?", array($limit));
	foreach ($newsRows as $row) {
		$pool[] = array(
			'type' => 'news',
			'id' => (int) ($row['id'] ?? 0),
			'text' => (string) ($row['headline'] ?? ''),
			'whenposted' => (string) ($row['whenposted'] ?? ''),
			'href' => '#/news/' . (int) ($row['id'] ?? 0),
		);
	}
	foreach (choosology_fetch_updates($db, $limit, 0) as $row) {
		$pool[] = array(
			'type' => 'update',
			'id' => (int) $row['id'],
			'text' => (string) $row['text'],
			'whenposted' => (string) $row['whenposted'],
			'href' => null,
		);
	}

	usort($pool, static function (array $a, array $b): int {
		$ta = strtotime($a['whenposted'] ?? '') ?: 0;
		$tb = strtotime($b['whenposted'] ?? '') ?: 0;
		if ($ta === $tb) {
			return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
		}
		return $tb <=> $ta;
	});

	return array_slice($pool, 0, $limit);
}

/**
 * Render one mixed-feed / updates-list row.
 *
 * @param array{type:string,id?:int,text:string,whenposted:string,href?:?string} $item
 */
function choosology_echo_feed_item(array $item, string $extraClass = ''): void
{
	$type = ($item['type'] ?? '') === 'news' ? 'news' : 'update';
	$text = htmlspecialchars((string) ($item['text'] ?? ''), ENT_QUOTES, 'UTF-8');
	$stamp = (string) ($item['whenposted'] ?? '');
	$label = htmlspecialchars(choosology_feed_date_label($stamp), ENT_QUOTES, 'UTF-8');
	$iso = choosology_feed_date_iso($stamp);
	$badge = $type === 'news' ? th('browse.feed.news') : th('browse.feed.update');
	$cls = 'lab-feed-item lab-feed-item--' . $type;
	if ($extraClass !== '') {
		$cls .= ' ' . $extraClass;
	}
	$href = isset($item['href']) ? $item['href'] : null;
	$tag = ($href !== null && $href !== '') ? 'a' : 'div';
	$hrefAttr = ($tag === 'a') ? ' href="' . htmlspecialchars((string) $href, ENT_QUOTES, 'UTF-8') . '"' : '';

	echo '<' . $tag . ' class="' . $cls . '"' . $hrefAttr . '>';
	echo '<span class="lab-feed-badge lab-feed-badge--' . $type . '">' . $badge . '</span>';
	if ($label !== '') {
		$dt = $iso !== '' ? ' datetime="' . htmlspecialchars($iso, ENT_QUOTES, 'UTF-8') . '"' : '';
		echo '<time class="lab-feed-date"' . $dt . '>' . $label . '</time>';
	}
	echo '<span class="lab-feed-text">' . $text . '</span>';
	echo '</' . $tag . '>';
}

/**
 * Echo the News-tab paginated updates list (or fragment).
 */
function choosology_echo_updates_feed(mysqli $db, int $page = 1): void
{
	$pageSize = CHOOSOLOGY_UPDATES_PAGE_SIZE;
	$total = choosology_count_updates($db);
	$totalPages = max(1, (int) ceil($total / $pageSize));
	$page = max(1, min($totalPages, $page));
	$offset = ($page - 1) * $pageSize;
	$rows = choosology_fetch_updates($db, $pageSize, $offset);

	echo '<div class="updates-feed" data-page="' . $page . '" data-pages="' . $totalPages . '">';
	if ($total === 0) {
		echo '<p class="news-empty">' . th('browse.news.updates_none', array(), array('table' => '<code>updates</code>', 'file' => '<code>sql/updates_setup.sql</code>')) . '</p>';
	} else {
		echo '<div class="lab-feed-list lab-feed-list--updates" tabindex="0">';
		foreach ($rows as $row) {
			choosology_echo_feed_item(array(
				'type' => 'update',
				'id' => $row['id'],
				'text' => $row['text'],
				'whenposted' => $row['whenposted'],
				'href' => null,
			));
		}
		echo '</div>';
		if ($totalPages > 1) {
			echo '<nav class="updates-pager" aria-label="' . ta('browse.news.updates_pages') . '">';
			if ($page > 1) {
				echo '<button type="button" class="updates-pager-btn" data-updates-page="' . ($page - 1) . '">' . th('browse.news.prev') . '</button>';
			} else {
				echo '<span class="updates-pager-btn updates-pager-btn--disabled">' . th('browse.news.prev') . '</span>';
			}
			echo '<span class="updates-pager-status">' . th('browse.news.page', array('page' => $page, 'pages' => $totalPages)) . '</span>';
			if ($page < $totalPages) {
				echo '<button type="button" class="updates-pager-btn" data-updates-page="' . ($page + 1) . '">' . th('browse.news.next') . '</button>';
			} else {
				echo '<span class="updates-pager-btn updates-pager-btn--disabled">' . th('browse.news.next') . '</span>';
			}
			echo '</nav>';
		}
	}
	echo '</div>';
}
