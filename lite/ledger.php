<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/datascrip-helpers.php';

global $db;

if (empty($_SESSION['user'])) {
	choosology_lite_header(array('title' => t('office.ledger.title'), 'active' => 'ledger'));
	echo '<fieldset class="lite-panel"><legend>' . th('office.ledger.lite_sign_in_title') . '</legend>';
	echo '<p>' . th('office.ledger.lite_sign_in') . '</p>';
	echo '<p><a class="lite-btn" href="' . htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8') . '">' . th('auth.nav.sign_in') . '</a></p>';
	echo '</fieldset>';
	choosology_lite_footer();
	exit;
}

$user = (string) $_SESSION['user'];
$ledger = choosology_datascrip_ledger_page($db, $user, choosology_get_int('page', 1));
$page = $ledger['page'];
$totalPages = $ledger['pages'];

choosology_lite_header(array('title' => t('office.ledger.title'), 'active' => 'ledger'));
choosology_lite_guide_panel('ledger', 'ledger.php' . ($page > 1 ? ('?page=' . $page) : ''));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('office.ledger.lite_title'); ?></legend>
	<p class="lite-meta"><?php echo th('office.ledger.lite_meta', array('total' => $ledger['total'], 'page' => $page, 'pages' => $totalPages), array('amount' => choosology_datascrip_format_html($ledger['balance']))); ?></p>
	<?php if (!$ledger['entries']) { ?>
		<p class="lite-muted"><?php echo th('office.clip.ledger_empty'); ?></p>
	<?php } else { ?>
		<table class="lite-ledger-table">
			<thead>
				<tr><th><?php echo th('office.ledger.col_when'); ?></th><th><?php echo th('office.ledger.col_amount'); ?></th><th><?php echo th('office.ledger.col_balance'); ?></th><th><?php echo th('office.ledger.col_memo'); ?></th></tr>
			</thead>
			<tbody>
				<?php foreach ($ledger['entries'] as $e) { ?>
					<tr>
						<td><?php echo htmlspecialchars(nicedatetime($e['created_at']), ENT_QUOTES, 'UTF-8'); ?></td>
						<td><?php echo choosology_datascrip_movement_html($e['amount']); ?></td>
						<td><?php echo choosology_datascrip_format_html($e['balance_after']); ?></td>
						<td><?php echo htmlspecialchars($e['label'], ENT_QUOTES, 'UTF-8'); ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		<?php if ($totalPages > 1) {
			$mk = static function (int $p): string {
				return choosology_lite_url('ledger.php?page=' . $p);
			};
			?>
			<nav class="lite-pager" aria-label="<?php echo ta('office.ledger.pages_label'); ?>">
				<?php if ($page > 1) { ?>
					<a class="lite-btn" href="<?php echo htmlspecialchars($mk($page - 1), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('office.ledger.newer'); ?></a>
				<?php } ?>
				<span class="lite-muted"><?php echo th('office.ledger.page', array('page' => $page, 'pages' => $totalPages)); ?></span>
				<?php if ($page < $totalPages) { ?>
					<a class="lite-btn" href="<?php echo htmlspecialchars($mk($page + 1), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('office.ledger.older'); ?></a>
				<?php } ?>
			</nav>
		<?php } ?>
	<?php } ?>
</fieldset>
<?php
choosology_lite_date_format_form('ledger.php' . ($page > 1 ? ('?page=' . $page) : ''));
choosology_lite_footer();
