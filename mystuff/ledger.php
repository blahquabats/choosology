<?php
/**
 * My Office → Ledger: every DataScrip movement, newest first, grouped by day.
 * Loaded into the My Office panel, which has the title and does the scrolling;
 * the pager's buttons ([data-ledger-page]) reload it through scripts/office.js.
 * Lite: lite/ledger.php. Both read choosology_datascrip_ledger_page().
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/datascrip-helpers.php';

if (empty($_SESSION['user'])) {
	echo '<div class="ms-ledger-page"><p class="error">' . th('office.ledger.sign_in') . '</p></div>';
	return;
}

$ledger = choosology_datascrip_ledger_page($db, (string) $_SESSION['user'], choosology_get_int('page', 1));
$day = null;
?>
<div class="ms-ledger-page">
	<header class="ms-ledger-head">
		<p class="ms-ledger-balance"><?php echo th('office.ledger.balance', array(), array('amount' => choosology_datascrip_format_html($ledger['balance']))); ?></p>
		<p class="ms-ledger-note"><?php echo th('office.ledger.summary', array('total' => $ledger['total'])); ?></p>
	</header>

	<?php if (!$ledger['entries']) { ?>
	<p class="ms-ledger-empty"><?php echo th('office.ledger.empty'); ?></p>
	<?php } else { ?>
	<table class="ms-ledger-table">
		<thead>
			<tr>
				<th scope="col"><?php echo th('office.ledger.col_time'); ?></th>
				<th scope="col"><?php echo th('office.ledger.col_memo'); ?></th>
				<th scope="col" class="ms-ledger-num"><?php echo th('office.ledger.col_amount'); ?></th>
				<th scope="col" class="ms-ledger-num"><?php echo th('office.ledger.col_balance'); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($ledger['entries'] as $e) {
				$entryDay = nicedatetime($e['created_at'], 'date');
				if ($entryDay !== $day) {
					$day = $entryDay;
					?>
			<tr class="ms-ledger-day"><th colspan="4" scope="rowgroup"><?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?></th></tr>
				<?php } ?>
			<tr>
				<td class="ms-ledger-time"><?php echo htmlspecialchars(nicedatetime($e['created_at'], 'time'), ENT_QUOTES, 'UTF-8'); ?></td>
				<td><?php
				echo htmlspecialchars($e['label'], ENT_QUOTES, 'UTF-8');
				if ($e['actor'] !== null) {
					echo ' <span class="ms-ledger-actor">' . th('office.ledger.by', array('name' => $e['actor'])) . '</span>';
				}
				?></td>
				<td class="ms-ledger-num <?php echo $e['amount'] >= 0 ? 'ms-ledger-amt--credit' : 'ms-ledger-amt--debit'; ?>"><?php echo choosology_datascrip_movement_html($e['amount']); ?></td>
				<td class="ms-ledger-num"><?php echo choosology_datascrip_format_html($e['balance_after']); ?></td>
			</tr>
			<?php } ?>
		</tbody>
	</table>
	<?php if ($ledger['pages'] > 1) { ?>
	<nav class="ms-ledger-pager" aria-label="<?php echo ta('office.ledger.pages_label'); ?>">
		<?php if ($ledger['page'] > 1) { ?>
		<button type="button" class="ms-room-btn" data-ledger-page="<?php echo $ledger['page'] - 1; ?>" data-ledger-dir="newer"><?php echo th('office.ledger.newer'); ?></button>
		<?php } ?>
		<span><?php echo th('office.ledger.page', array('page' => $ledger['page'], 'pages' => $ledger['pages'])); ?></span>
		<?php if ($ledger['page'] < $ledger['pages']) { ?>
		<button type="button" class="ms-room-btn" data-ledger-page="<?php echo $ledger['page'] + 1; ?>" data-ledger-dir="older"><?php echo th('office.ledger.older'); ?></button>
		<?php } ?>
	</nav>
	<?php } ?>
	<?php } ?>
</div>
