<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id < 1) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('editor.lite_structure.no_id') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

$advRows = runquery_assoc("SELECT id, title, user, avail, `begin` FROM advs WHERE id = '$id' LIMIT 1");
$adv = is_array($advRows) && $advRows ? $advRows[0] : null;
if (!$adv) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('editor.error.experiment_not_found') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
$sessionUser = (string) ($_SESSION['user'] ?? '');
$owner = (string) ($adv['user'] ?? '');
$canView = choosology_adventure_can_view($adv, $sessionUser);
if (!$canView) {
	http_response_code(403);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.private') . '</legend><p>' . th('editor.lite_structure.unavailable') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

$title = trim(decode((string) ($adv['title'] ?? ''), 1));
if ($title === '') {
	$title = t('reader.view.untitled', array('id' => $id));
}
$ascii = choosology_lite_ascii_structure($db, $id);
$viewUrl = choosology_lite_url('view.php?id=' . $id);
$classicEdit = choosology_classic_url('edit/' . $id);

choosology_lite_header(array('title' => t('editor.lite_structure.title_named', array('title' => $title)), 'active' => 'browse'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('editor.lite_structure.legend'); ?></legend>
	<p class="lite-meta"><?php echo th('editor.lite_structure.meta', array('title' => $title)); ?></p>
	<pre class="lite-ascii"><?php echo htmlspecialchars($ascii, ENT_QUOTES, 'UTF-8'); ?></pre>
	<p class="lite-muted"><?php echo th('editor.lite_structure.classic_only'); ?></p>
	<p>
		<a class="lite-btn" href="<?php echo htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.back'); ?></a>
		<?php if ($sessionUser !== '' && $sessionUser === $owner) { ?>
			<a class="lite-btn" href="<?php echo htmlspecialchars($classicEdit, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.open_editor'); ?></a>
		<?php } else { ?>
			<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_classic_url('view/' . $id), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.open_classic'); ?></a>
		<?php } ?>
	</p>
</fieldset>
<?php
choosology_lite_footer();
