<?php
/**
 * Results in 3.1: how each experiment is doing. The same numbers as Classic's (mystuff/results.php).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
if ($user === '') {
	header('Location: ' . choosology_lite_url('login.php?next=results.php'));
	exit;
}
choosology_results_visited($db, $user);
$rows = choosology_clipboard_experiment_metrics($db, $user);
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$status = array('none' => t('editor.settings.avail_none'), 'private' => t('editor.settings.avail_private'), 'public' => t('editor.settings.avail_public'));

choosology_lite_header(array('title' => t('office.results.title'), 'active' => 'office'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('office.results.title'); ?></legend>
	<?php if (!$rows) { ?>
	<p class="lite-muted"><?php echo th('office.results.none'); ?></p>
	<?php } else { ?>
	<table class="lite-ledger-table lite-results">
		<thead>
			<tr><?php
			$cols = array(
				t('office.results.col_experiment'), t('office.results.col_status'), t('office.results.col_plays'), t('office.results.col_comments'), t('office.results.col_ratings'),
				t('office.results.col_avg'), t('office.results.col_endings'), t('office.results.col_screens'), t('office.results.col_last_played'),
			);
			foreach ($cols as $c) {
				echo '<th scope="col">' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . '</th>';
			}
			?></tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $m) {
				$comments = (string) $m['comments'];
				$cells = array(
					htmlspecialchars($status[$m['avail']] ?? $m['avail'], ENT_QUOTES, 'UTF-8'),
					(string) $m['play_starts'],
					$m['comments'] > 0 ? '<a href="' . $url('comments.php?id=' . $m['id']) . '">' . $comments . '</a>' : $comments,
					(string) $m['rating_count'],
					is_numeric($m['rating']) && $m['rating_count'] > 0 ? htmlspecialchars($m['rating'], ENT_QUOTES, 'UTF-8') : '—',
					(string) $m['ending_finds'],
					(string) $m['screens'],
					$m['last_played'] !== '' ? htmlspecialchars(nicedatetime($m['last_played'], 'date'), ENT_QUOTES, 'UTF-8') : '—',
				);
				?>
			<tr>
				<th scope="row"><a href="<?php echo $url('write.php?id=' . $m['id']); ?>"><?php echo $m['title']; /* clean HTML already */ ?></a></th>
				<?php foreach ($cells as $i => $cell) { ?><td data-label="<?php echo htmlspecialchars($cols[$i + 1], ENT_QUOTES, 'UTF-8'); ?>"><?php echo $cell; ?></td><?php } ?>
			</tr>
			<?php } ?>
		</tbody>
	</table>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
