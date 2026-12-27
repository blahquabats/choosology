<?php
/**
 * My Office in 3.1: the latest experiments, a new one, and the way to what else is kept here.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/shelf-helpers.php';
require_once dirname(__DIR__) . '/lib/structure-templates.php';
require_once dirname(__DIR__) . '/lib/write-helpers.php';
require_once dirname(__DIR__) . '/lib/office-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
if ($user === '') {
	header('Location: ' . choosology_lite_url('login.php?next=office.php'));
	exit;
}
if (isset($_POST['office_open_form'])) {
	if (hash_equals(choosology_write_token(), choosology_post('token'))) {
		choosology_office_set_open($db, $user, choosology_post('office_open') === '1');
	}
	header('Location: ' . choosology_lite_url('office.php'));
	exit;
}
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$binders = choosology_shelf_for($db, $user, 5)['binders'];
$count = count($binders) < 5 ? count($binders) : (int) choosology_db_value($db, "SELECT COUNT(*) FROM advs WHERE user = ? AND avail <> 'removed'", array($user));

choosology_lite_header(array('title' => t('common.nav.office_plain'), 'active' => 'office', 'guide_feature' => 'office', 'guide_next' => 'office.php'));
?>
<?php if ($binders) { ?>
<fieldset class="lite-panel lite-home-panel">
	<legend><?php echo th('office.lite.recent'); ?></legend>
	<?php echo choosology_lite_experiments_html($binders); ?>
	<?php if ($count > count($binders)) { ?><p class="lite-btn-row"><a class="lite-btn" href="<?php echo $url('write.php'); ?>"><?php echo th('office.lite.all', array('n' => $count)); ?></a></p><?php } ?>
</fieldset>
<?php } ?>
<fieldset class="lite-panel lite-home-panel">
	<legend><?php echo $binders ? th('write.experiments.new') : th('browse.home.first_title'); ?></legend>
	<?php /* lite/write.php makes it, and shows what is wrong if it can't. */ ?>
	<form class="lite-form lite-office-new" method="post" action="<?php echo $url('write.php'); ?>#new">
		<?php echo choosology_write_token_field(); ?>
		<p><label for="title"><?php echo th('browse.home.first_name'); ?></label>
		<input type="text" id="title" name="title" maxlength="255" required></p>
		<p><label for="structure"><?php echo th('write.experiments.start_with'); ?></label>
		<select id="structure" name="structure">
			<option value=""><?php echo th('write.experiments.one_screen'); ?></option>
			<?php foreach (choosology_structure_options() as $key => $label) { ?>
			<option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
			<?php } ?>
		</select></p>
		<button type="submit" class="lite-btn"><?php echo th('write.experiments.start'); ?></button>
	</form>
</fieldset>
<form class="lite-office-open" method="post" action="<?php echo $url('office.php'); ?>">
	<?php echo choosology_write_token_field(); ?>
	<input type="hidden" name="office_open_form" value="1">
	<label title="<?php echo ta('office.visit.toggle_title'); ?>"><input type="checkbox" name="office_open" value="1"<?php echo choosology_office_is_open($db, $user) ? ' checked' : ''; ?>> <?php echo th('office.visit.toggle'); ?></label>
	<button type="submit" class="lite-btn lite-btn--small"><?php echo th('write.screen.save'); ?></button>
</form>
<p class="lite-office-links">
	<a class="lite-btn" href="<?php echo $url('results.php'); ?>"><?php echo th('office.hotspot.results'); ?></a>
	<a class="lite-btn" href="<?php echo $url('ledger.php'); ?>"><?php echo th('office.hotspot.ledger'); ?></a>
	<a class="lite-btn" href="<?php echo $url('account.php'); ?>"><?php echo th('auth.nav.my_account'); ?></a>
</p>
<?php
choosology_lite_footer();
