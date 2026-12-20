<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/labfeed.php';
require_once __DIR__ . '/lib/news-helpers.php';
require_once __DIR__ . '/lib/restricted-helpers.php';

/* Paginated updates fragment — exit before news queries. */
if (!empty($_GET['fragment']) && $_GET['fragment'] === 'updates') {
	header('Content-Type: text/html; charset=UTF-8');
	$page = isset($_GET['updates_page']) ? (int) $_GET['updates_page'] : 1;
	if ($page < 1) {
		$page = 1;
	}
	choosology_echo_updates_feed($db, $page);
	exit;
}

/**
 * Main-column HTML only (for full page inside #news-article-mount, or AJAX fragment=article).
 */
function choosology_news_echo_main_article_html(
	bool $tableOk,
	string $listError,
	array $schema,
	int $newsId,
	$displayRow,
	bool $canManageNews = false
): void {
	if (!$tableOk) {
		echo '<p class="news-empty news-empty--main">' . $listError . '</p>';
		return;
	}
	if ($listError !== '') {
		echo '<section class="browse-section browse-section--intro" aria-labelledby="news-setup-heading">';
		echo '<h3 class="browse-section-heading" id="news-setup-heading"><span class="browse-section-num" aria-hidden="true">!</span> Setup</h3>';
		echo '<div class="browse-intro"><p>' . $listError . '</p></div></section>';
		return;
	}
	if ($displayRow) {
		$h = htmlspecialchars((string) $displayRow['headline'], ENT_QUOTES, 'UTF-8');
		$bodyRaw = choosology_news_row_body_raw($displayRow);
		$bodySafe = choosology_news_body_safe($bodyRaw);
		$stampRaw = choosology_news_stamp_raw($displayRow);
		$pub = '';
		if ($stampRaw !== '') {
			$ts = strtotime($stampRaw);
			if ($ts > 0) {
				if (!function_exists('choosology_format_user_date')) {
					require_once __DIR__ . '/lib/date-format-helpers.php';
				}
				$iso = date('c', $ts);
				$label = htmlspecialchars(choosology_format_user_date($ts, 'date'), ENT_QUOTES, 'UTF-8');
				$pub = '<p class="news-meta"><time datetime="' . htmlspecialchars($iso, ENT_QUOTES, 'UTF-8') . '">' . $label . '</time></p>';
			}
		}
		$bylineHtml = '';
		if ($newsId > 0 && !empty($schema['has_by']) && isset($displayRow['by'])) {
			$by = trim((string) $displayRow['by']);
			if ($by !== '') {
				$bylineHtml = '<p class="news-byline">' . th('browse.news.byline', array('name' => $by)) . '</p>';
			}
		}
		echo '<article class="news-article" aria-labelledby="news-article-title">';
		echo '<h3 class="news-article-title" id="news-article-title">' . $h . '</h3>';
		echo $bylineHtml;
		echo $pub;
		echo '<div class="news-article-body">' . $bodySafe . '</div>';
		$id = (int) ($displayRow['id'] ?? $newsId);
		if ($canManageNews && $id > 0) {
			echo '<div class="news-article-admin">';
			echo '<a class="news-admin-desk-link" href="#/admin" data-desk-kind="news" data-desk-id="' . $id . '">Edit in News Desk</a>';
			echo '</div>';
		}
		if ($id > 0) {
			echo '<div class="news-comments" id="news-comments-' . $id . '">';
			$comments = new commentArea('news' . $id, true, false, 0, '', t('browse.news.discussion'));
			echo $comments->display(true);
			echo '</div>';
		}
		echo '</article>';
		return;
	}
	if ($newsId > 0) {
		echo '<section class="browse-section browse-section--intro" aria-labelledby="news-missing-heading">';
		echo '<h3 class="browse-section-heading" id="news-missing-heading"><span class="browse-section-num" aria-hidden="true">?</span> ' . th('browse.news.not_found') . '</h3>';
		echo '<div class="browse-intro"><p>' . th('browse.news.not_found_text') . '</p>';
		echo '<p><a class="link" href="#/news">' . th('browse.news.back') . '</a></p></div></section>';
		return;
	}
	echo '<p class="news-empty news-empty--main">' . th('browse.news.none', array(), array('table' => '<code>news</code>', 'file' => '<code>sql/news_setup.sql</code>')) . '</p>';
}

$schemaEmpty = array(
	'has_body' => false,
	'has_text' => false,
	'has_whenposted' => false,
	'has_by' => false,
);

$tableOk = choosology_news_table_ready($db);
$schema = $tableOk[0] ? choosology_news_schema($db) : $schemaEmpty;
$newsId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$rows = array();
$single = null;
$listError = $tableOk[0] ? '' : (string) ($tableOk[1] ?? '');
$canManageNews = choosology_restricted_is_admin();

if ($tableOk[0]) {
	$listSql = choosology_news_list_query($schema);
	$rows = runquery_assoc($listSql);
	if (!is_array($rows)) {
		$rows = array();
	}
	if ($newsId > 0) {
		$escId = (int) $newsId;
		$detailCols = choosology_news_detail_select($schema);
		$detailSql = "SELECT {$detailCols} FROM news WHERE id = {$escId} LIMIT 1";
		$one = runquery_assoc($detailSql);
		if (is_array($one) && isset($one[0])) {
			$single = $one[0];
		}
	}
}

/** Row shown in main column: explicit id match, else latest when browsing home. */
$displayRow = null;
if ($tableOk[0]) {
	if ($newsId > 0) {
		if ($single) {
			$displayRow = $single;
		}
	} elseif (count($rows) > 0) {
		$displayRow = $rows[0];
	}
}

$latestId = ($tableOk[0] && count($rows) > 0) ? (int) ($rows[0]['id'] ?? 0) : 0;
$updatesPage = isset($_GET['updates_page']) ? (int) $_GET['updates_page'] : 1;
if ($updatesPage < 1) {
	$updatesPage = 1;
}

if (!empty($_GET['fragment']) && $_GET['fragment'] === 'article') {
	header('Content-Type: text/html; charset=UTF-8');
	choosology_news_echo_main_article_html(
		(bool) $tableOk[0],
		$listError,
		$schema,
		$newsId,
		$displayRow,
		$canManageNews
	);
	exit;
}

?>
<div id="wholepage" class="browse-program browse-program--news">
	<div class="browse-program-head">
		<div class="browse-program-head-inner">
			<p class="browse-program-eyebrow"><?php echo th('browse.news.eyebrow'); ?> <span class="browse-program-eyebrow-tag"><?php echo th('browse.news.eyebrow_tag'); ?></span></p>
			<h2 class="browse-program-title"><?php echo th('browse.news.title'); ?></h2>
		</div>
	</div>

	<div class="browse-program-body">
		<?php if ($listError !== '') { ?>
			<section class="browse-section browse-section--intro" aria-labelledby="news-setup-heading">
				<h3 class="browse-section-heading" id="news-setup-heading"><span class="browse-section-num" aria-hidden="true">!</span> Setup</h3>
				<div class="browse-intro">
					<p><?php echo $listError; ?></p>
				</div>
			</section>
		<?php } else { ?>
		<div class="browse-program-layout news-archive-layout">
			<main class="browse-program-main">
				<div id="news-article-mount" class="news-article-mount">
					<?php
					choosology_news_echo_main_article_html(
						(bool) $tableOk[0],
						$listError,
						$schema,
						$newsId,
						$displayRow,
						$canManageNews
					);
					?>
				</div>
			</main>

			<aside class="browse-program-aside news-archive-aside" aria-labelledby="news-list-heading">
				<section class="browse-section browse-section--intro" aria-labelledby="news-list-heading">
					<h3 class="browse-section-heading" id="news-list-heading"><span class="browse-section-num" aria-hidden="true">01</span> <?php echo th('browse.news.recent_items'); ?></h3>
					<div class="news-archive-results">
						<?php
						if (count($rows) === 0) {
							echo '<p class="news-empty">' . th('browse.news.none', array(), array('table' => '<code>news</code>', 'file' => '<code>sql/news_setup.sql</code>')) . '</p>';
						} else {
							foreach ($rows as $row) {
								$rid = (int) ($row['id'] ?? 0);
								$title = htmlspecialchars((string) ($row['headline'] ?? ''), ENT_QUOTES, 'UTF-8');
								$bodySrc = choosology_news_row_body_raw($row);
								$excerpt = '';
								if ($bodySrc !== '') {
									$excerpt = htmlspecialchars(choosology_news_excerpt($bodySrc), ENT_QUOTES, 'UTF-8');
								}
								$stampRaw = choosology_news_stamp_raw($row);
								$dateStr = '';
								if ($stampRaw !== '') {
									if (!function_exists('choosology_format_user_date')) {
										require_once __DIR__ . '/lib/date-format-helpers.php';
									}
									$label = choosology_format_user_date($stampRaw, 'date');
									if ($label !== '') {
										$dateStr = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
									}
								}
								$active = (($newsId > 0 && $rid === $newsId) || ($newsId === 0 && $latestId > 0 && $rid === $latestId)) ? ' news-card--active' : '';
								echo '<a class="news-card' . $active . '" href="#/news/' . $rid . '">';
								echo '<span class="news-card-title">' . $title . '</span>';
								if ($dateStr !== '') {
									echo '<span class="news-card-date">' . $dateStr . '</span>';
								}
								if ($excerpt !== '') {
									echo '<span class="news-card-excerpt">' . $excerpt . '</span>';
								}
								echo '</a>';
							}
						}
						?>
					</div>
				</section>
				<section class="browse-section browse-section--intro news-updates-section" aria-labelledby="news-updates-heading">
					<h3 class="browse-section-heading" id="news-updates-heading"><span class="browse-section-num" aria-hidden="true">02</span> <?php echo th('browse.news.recent_updates'); ?></h3>
					<div id="news-updates-mount" class="news-updates-mount">
						<?php choosology_echo_updates_feed($db, $updatesPage); ?>
					</div>
				</section>
				<?php if ($canManageNews && $tableOk[0]) { ?>
				<section class="browse-section browse-section--intro news-admin-section" aria-labelledby="news-admin-heading">
					<h3 class="browse-section-heading" id="news-admin-heading"><span class="browse-section-num" aria-hidden="true">03</span> Admin</h3>
					<div class="browse-intro">
						<p>News posts and minor updates are written from My Office.</p>
						<p><a class="news-admin-desk-link" href="#/admin" data-desk-kind="news" data-desk-id="0">Open News Desk</a></p>
					</div>
				</section>
				<?php } ?>
			</aside>
		</div>
		<?php } ?>
	</div>
</div>
