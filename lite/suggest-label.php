<?php
/**
 * A member suggests a content label a story is missing (lib/label-reports.php), or reports the
 * story for breaking the Terms (op=report, lib/story-reports.php). ?id=, and the screen they were
 * reading.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/label-reports.php';

global $db;

$id = choosology_get_int('id');
$screen = choosology_get_int('screen') ?: choosology_post_int('screen');
$user = (string) ($_SESSION['user'] ?? '');
$back = choosology_lite_url('view.php?id=' . $id . ($screen > 0 ? '&screen=' . $screen : ''));
$adv = $user === '' ? null : choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
if ($adv === null || !choosology_adventure_can_view($adv, $user)) {
	header('Location: ' . $back, true, 302);
	exit;
}
$sent = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$sent = choosology_post('op') === 'report' ? choosology_story_report_send($db, $user, $id, choosology_post('note'), $screen) : choosology_label_report_send($db, $user, $id, $_POST['content_labels'] ?? array(), choosology_post('here') === '1' ? $screen : 0);
}
$offered = choosology_label_report_offered($adv, choosology_label_reports($db, $id), $user);

$report = choosology_story_report_allowed($db, $adv, $user);
if ($sent === null && !$offered && !$report) {
	header('Location: ' . $back, true, 302);
	exit;
}
$heading = $offered || $sent !== null ? t('labels.suggest.open') : t('labels.report.open');
choosology_lite_header(array('title' => $heading, 'active' => 'browse'));
?>
<fieldset class="lite-panel labels-card">
	<legend><?php echo htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'); ?></legend>
	<p><strong><?php echo htmlspecialchars(choosology_title_text($adv['title']), ENT_QUOTES, 'UTF-8'); ?></strong></p>
	<?php if ($sent !== null) { ?><p role="status"><?php echo htmlspecialchars((string) ($sent['ok'] ? $sent['said'] : $sent['error']), ENT_QUOTES, 'UTF-8'); ?></p><?php } ?>
	<?php if ($sent === null || !$sent['ok']) {
		echo $offered ? choosology_label_suggest_form_html($id, $offered, 'lite', $screen) : '';
		echo $report ? choosology_story_report_html($id, 'lite', $screen) : '';
	} ?>
	<p><a href="<?php echo htmlspecialchars($back, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('labels.suggest.back'); ?></a></p>
</fieldset>
<?php
choosology_lite_footer();
