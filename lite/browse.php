<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;

$which = strtolower(trim((string) ($_GET['which'] ?? 'rp')));
$allowed = array(
	'rp' => t('browse.lite_browse.rp'),
	'tr' => t('browse.lite_browse.tr'),
	're' => t('browse.lite_browse.re'),
	'fa' => t('browse.lite_browse.fa'),
);
if (!isset($allowed[$which])) {
	$which = 'rp';
}
$titleQ = trim(choosology_get('q'));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
$where = choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a');
$order = 'COALESCE(a.published, a.created) DESC';
if ($titleQ !== '') {
	$where .= ' AND ' . choosology_title_search_sql($db, $titleQ);
}
switch ($which) {
	case 'tr':
		$where .= " AND a.rating NOT IN ('NA','') AND a.rating IS NOT NULL AND " . choosology_top_rated_min_sql('a');
		$order = 'CAST(a.rating AS DECIMAL(4,2)) DESC, a.id DESC';
		break;
	case 're':
		$order = 'a.edited DESC, a.id DESC';
		break;
	case 'fa':
		$where .= ' AND ' . choosology_archives_sql('a');
		$order = 'COALESCE(a.published, a.created) DESC';
		break;
	case 'rp':
	default:
		$order = 'COALESCE(a.published, a.created) DESC, a.id DESC';
		break;
}

$countSql = "SELECT COUNT(*) AS c FROM advs a INNER JOIN advscreens s ON s.id = a.`begin` WHERE $where";
$countR = runquery_assoc($countSql);
$total = is_array($countR) ? (int) ($countR[0]['c'] ?? 0) : 0;
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
	$page = $totalPages;
	$offset = ($page - 1) * $perPage;
}

require_once dirname(__DIR__) . '/lib/story-metrics.php';
$listSql = "SELECT a.id AS aid, a.title, a.user, a.rating, a.description, a.play_starts,
	a.read_words_total, a.read_words_play, a.read_endings, a.content_labels, a.labels_stated,
	" . choosology_rating_count_sql('a') . " AS rating_count,
	COALESCE(a.published, a.created) AS shown
	FROM advs a
	INNER JOIN advscreens s ON s.id = a.`begin`
	WHERE $where
	ORDER BY $order
	LIMIT $perPage OFFSET $offset";
$rows = runquery_assoc($listSql);
if (!is_array($rows)) {
	$rows = array();
}

choosology_lite_header(array('title' => t('browse.lite_browse.title'), 'active' => 'browse', 'guide_feature' => 'browse', 'guide_next' => 'browse.php'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.browse.catalog', array(), array('experiments' => choosology_hint('experiments', th('browse.home.experiments_word')))); ?></legend>
	<form class="lite-form" method="get" action="<?php echo htmlspecialchars(choosology_lite_url('browse.php'), ENT_QUOTES, 'UTF-8'); ?>">
		<label for="lite_which"><?php echo th('browse.lite_browse.show'); ?></label>
		<select id="lite_which" name="which">
			<?php foreach ($allowed as $key => $label) { ?>
				<option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $which === $key ? ' selected' : ''; ?>>
					<?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
				</option>
			<?php } ?>
		</select>
		<label for="lite_q"><?php echo th('browse.browse.title_contains'); ?></label>
		<input type="search" id="lite_q" name="q" value="<?php echo htmlspecialchars($titleQ, ENT_QUOTES, 'UTF-8'); ?>" maxlength="100">
		<p style="margin-top:0.65rem;">
			<button type="submit" class="lite-btn"><?php echo th('browse.browse.search'); ?></button>
		</p>
	</form>
	<?php echo choosology_labels_browse_line_html($db, 'lite'); ?>
</fieldset>

<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_browse.results'); ?></legend>
	<p class="lite-meta"><?php echo th('browse.lite_browse.summary', array('total' => (int) $total, 'page' => (int) $page, 'pages' => (int) $totalPages)); ?></p>
	<?php if (!$rows) { ?>
		<p class="lite-muted"><?php echo th('browse.lite_browse.none'); ?></p>
	<?php } else { ?>
		<ul class="lite-list">
			<?php foreach ($rows as $row) {
				$id = (int) ($row['aid'] ?? 0);
				$title = choosology_plain_text($row['title'] ?? '');
				if ($title === '') {
					$title = t('browse.card.untitled', array('id' => $id));
				}
				$ratingRaw = (string) ($row['rating'] ?? '');
				$countLabel = choosology_rating_count_label((int) ($row['rating_count'] ?? 0));
				$rating = ($ratingRaw === '' || $ratingRaw === 'NA' || $countLabel === '')
					? th('browse.lite_browse.not_rated')
					: th('browse.lite_browse.rating', array('rating' => $ratingRaw, 'count_label' => $countLabel));
				$plays = (int) ($row['play_starts'] ?? 0);
				$readTime = choosology_story_metrics_html($row, 'lite');
				$href = htmlspecialchars(choosology_lite_url('view.php?id=' . $id), ENT_QUOTES, 'UTF-8');
				?>
				<li>
					<a href="<?php echo $href; ?>"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></a>
					<div class="lite-muted"><?php echo th('browse.lite_browse.meta', array('author' => (string) ($row['user'] ?? ''), 'plays' => $plays), array('metrics' => $readTime !== '' ? ' · ' . $readTime : '', 'rating' => $rating)); ?></div>
					<?php echo choosology_story_labels_html($row, true); ?>
				</li>
			<?php } ?>
		</ul>
		<?php if ($totalPages > 1) {
			$baseParams = array('which' => $which);
			if ($titleQ !== '') {
				$baseParams['q'] = $titleQ;
			}
			$mk = static function (int $p) use ($baseParams): string {
				$baseParams['page'] = $p;
				return choosology_lite_url('browse.php?' . http_build_query($baseParams));
			};
			?>
			<nav class="lite-pager" aria-label="<?php echo ta('browse.lite_browse.pages_label'); ?>">
				<?php if ($page > 1) { ?>
					<a class="lite-btn" href="<?php echo htmlspecialchars($mk($page - 1), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.lite_browse.previous'); ?></a>
				<?php } ?>
				<span class="lite-muted"><?php echo th('browse.lite_browse.page', array('page' => (int) $page, 'pages' => (int) $totalPages)); ?></span>
				<?php if ($page < $totalPages) { ?>
					<a class="lite-btn" href="<?php echo htmlspecialchars($mk($page + 1), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.lite_browse.next'); ?></a>
				<?php } ?>
			</nav>
		<?php } ?>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
