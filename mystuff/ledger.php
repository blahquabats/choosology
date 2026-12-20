<?php
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/datascrip-helpers.php';

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('office.ledger.sign_in') . "</p></div>";
	return;
}

$user = (string) $_SESSION['user'];
$perPage = 50;
$total = choosology_datascrip_ledger_count($db, $user);
$entries = choosology_datascrip_ledger_entries($db, $user, $perPage, 0);
$balance = choosology_datascrip_balance($db, $user);
?>
<div class="intabs ms-ledger-page">
	<header class="ms-ledger-head">
		<p class="ms-ledger-eyebrow"><?php echo th('office.ledger.eyebrow'); ?></p>
		<h2 class="ms-ledger-title"><?php echo th('office.ledger.title'); ?></h2>
		<p class="ms-ledger-balance"><?php echo th('office.ledger.balance', array(), array('amount' => choosology_datascrip_format_html($balance))); ?></p>
		<p class="ms-ledger-note"><?php echo th('office.ledger.note', array('shown' => (int) min($perPage, max($total, 0)), 'total' => (int) $total), array('sign' => choosology_datascrip_sign_html())); ?></p>
	</header>

	<?php if (!$entries) { ?>
		<p class="ms-ledger-empty"><?php echo th('office.ledger.empty'); ?></p>
	<?php } else { ?>
		<table class="ms-ledger-table">
			<thead>
				<tr>
					<th scope="col"><?php echo th('office.ledger.col_when'); ?></th>
					<th scope="col"><?php echo th('office.ledger.col_amount'); ?></th>
					<th scope="col"><?php echo th('office.ledger.col_balance'); ?></th>
					<th scope="col"><?php echo th('office.ledger.col_memo'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($entries as $e) {
					$when = $e['created_at'] !== '' ? nicedatetime($e['created_at']) : '';
					$amt = (int) $e['amount'];
					$amtClass = $amt >= 0 ? 'ms-ledger-amt--credit' : 'ms-ledger-amt--debit';
					$amtHtml = ($amt >= 0 ? '+' : '−') . choosology_datascrip_format_html(abs($amt));
					?>
					<tr>
						<td><?php echo htmlspecialchars($when, ENT_QUOTES, 'UTF-8'); ?></td>
						<td class="<?php echo $amtClass; ?>"><?php echo $amtHtml; ?></td>
						<td><?php echo choosology_datascrip_format_html((int) $e['balance_after']); ?></td>
						<td>
							<?php echo htmlspecialchars((string) $e['label'], ENT_QUOTES, 'UTF-8'); ?>
							<?php if (!empty($e['actor'])) { ?>
								<span class="ms-ledger-actor"> <?php echo th('office.ledger.by', array('name' => (string) $e['actor'])); ?></span>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>
</div>
