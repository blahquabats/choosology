<?php
/**
 * Moving the database to utf8mb4 (scripts/convert_utf8mb4.php).
 *
 * The core tables (advs, advscreens, comments, users, ...) were latin1 while
 * the connection is utf8mb4, so text outside latin1 (emoji, most non-Latin
 * scripts) could not be saved. Old rows can hold two kinds of non-ASCII text:
 *  - real latin1 text (written through today's utf8mb4 connection): MySQL's
 *    CONVERT TO turns it into the same characters in utf8mb4;
 *  - "double-encoded" text: UTF-8 bytes stored as if they were latin1 (written
 *    long ago through a latin1 connection). CONVERT TO would turn "é" into
 *    "Ã©", so those cells are read as raw bytes first and written back as
 *    the UTF-8 they always were.
 * Every table ends up utf8mb4 with CHOOSOLOGY_DB_COLLATION, the collation the
 * app's own CREATE TABLE statements name, so columns compare without
 * "Illegal mix of collations" errors.
 */

const CHOOSOLOGY_DB_CHARSET = 'utf8mb4';
const CHOOSOLOGY_DB_COLLATION = 'utf8mb4_general_ci';

/**
 * Pure: what a stored latin1 value's bytes look like.
 * 'ascii'  no byte above 0x7F;
 * 'utf8'   valid UTF-8 with multi-byte characters: double-encoded text;
 * 'latin1' anything else with high bytes: real latin1 text.
 * (Real latin1 text that happens to form valid UTF-8, such as "Ã©" typed on
 * purpose, is read as double-encoded; that is rare in prose.)
 */
function choosology_charset_classify_bytes(string $bytes): string
{
	if (!preg_match('/[\x80-\xFF]/', $bytes)) {
		return 'ascii';
	}
	return preg_match('//u', $bytes) === 1 ? 'utf8' : 'latin1';
}

/** Pure: text columns of a SHOW FULL COLUMNS / information_schema row set. */
function choosology_charset_is_text_type(string $dataType): bool
{
	return in_array(strtolower($dataType), array('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'enum', 'set'), true);
}

/**
 * Tables that are not yet utf8mb4 with the shared collation, with their text
 * columns and single-column primary key.
 *
 * @return list<array{table:string,collation:string,engine:string,row_format:string,pk:?string,columns:list<array{name:string,charset:string}>,keep:list<string>}>
 * ('keep': columns with ON UPDATE, held at their value when cells are restored)
 */
function choosology_charset_tables_to_convert(mysqli $db, string $schema): array
{
	$escSchema = mysqli_real_escape_string($db, $schema);
	$coll = CHOOSOLOGY_DB_COLLATION;
	$out = array();
	$tables = mysqli_query(
		$db,
		"SELECT TABLE_NAME, TABLE_COLLATION, ENGINE, ROW_FORMAT FROM information_schema.TABLES
		 WHERE TABLE_SCHEMA = '$escSchema' AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
	);
	while ($tables && ($t = mysqli_fetch_assoc($tables))) {
		$name = (string) $t['TABLE_NAME'];
		$escName = mysqli_real_escape_string($db, $name);
		$cols = array();
		$keep = array();
		$needs = (string) $t['TABLE_COLLATION'] !== $coll;
		$cr = mysqli_query(
			$db,
			"SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA FROM information_schema.COLUMNS
			 WHERE TABLE_SCHEMA = '$escSchema' AND TABLE_NAME = '$escName' ORDER BY ORDINAL_POSITION"
		);
		while ($cr && ($c = mysqli_fetch_assoc($cr))) {
			if (stripos((string) $c['EXTRA'], 'on update') !== false) {
				$keep[] = (string) $c['COLUMN_NAME'];
			}
			if (!choosology_charset_is_text_type((string) $c['DATA_TYPE'])) {
				continue;
			}
			$cols[] = array('name' => (string) $c['COLUMN_NAME'], 'charset' => (string) $c['CHARACTER_SET_NAME']);
			if ((string) $c['COLLATION_NAME'] !== $coll) {
				$needs = true;
			}
		}
		if (!$needs) {
			continue;
		}
		$pk = array();
		$kr = mysqli_query(
			$db,
			"SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
			 WHERE TABLE_SCHEMA = '$escSchema' AND TABLE_NAME = '$escName' AND CONSTRAINT_NAME = 'PRIMARY'"
		);
		while ($kr && ($k = mysqli_fetch_assoc($kr))) {
			$pk[] = (string) $k['COLUMN_NAME'];
		}
		$out[] = array(
			'table' => $name,
			'collation' => (string) $t['TABLE_COLLATION'],
			'engine' => (string) $t['ENGINE'],
			'row_format' => (string) $t['ROW_FORMAT'],
			'pk' => count($pk) === 1 ? $pk[0] : null,
			'columns' => $cols,
			'keep' => $keep,
		);
	}
	return $out;
}

/**
 * Non-ASCII cells of one latin1 table, classified.
 *
 * @param array{table:string,pk:?string,columns:list<array{name:string,charset:string}>} $info
 * @return array{latin1:int,utf8:int,fixes:list<array{pk:string,column:string,value:string}>}
 */
function choosology_charset_scan_table(mysqli $db, array $info): array
{
	$result = array('latin1' => 0, 'utf8' => 0, 'fixes' => array());
	$pkSql = $info['pk'] !== null ? '`' . $info['pk'] . '`' : "''";
	foreach ($info['columns'] as $col) {
		if ($col['charset'] !== 'latin1') {
			continue; /* utf8mb3 and utf8mb4 columns already hold real characters */
		}
		$c = '`' . $col['name'] . '`';
		$res = mysqli_query(
			$db,
			"SELECT $pkSql AS pk, HEX($c) AS hx FROM `{$info['table']}`
			 WHERE $c IS NOT NULL AND LENGTH(CONVERT($c USING utf8mb4)) <> LENGTH($c)"
		);
		while ($res && ($row = mysqli_fetch_assoc($res))) {
			$bytes = (string) hex2bin((string) $row['hx']);
			$kind = choosology_charset_classify_bytes($bytes);
			if ($kind === 'utf8') {
				$result['utf8']++;
				$result['fixes'][] = array('pk' => (string) $row['pk'], 'column' => $col['name'], 'value' => $bytes);
			} elseif ($kind === 'latin1') {
				$result['latin1']++;
			}
		}
	}
	return $result;
}

/** The ALTER TABLE that converts one table. */
function choosology_charset_alter_sql(array $info): string
{
	$sql = 'ALTER TABLE `' . $info['table'] . '` CONVERT TO CHARACTER SET ' . CHOOSOLOGY_DB_CHARSET . ' COLLATE ' . CHOOSOLOGY_DB_COLLATION;
	/* Old COMPACT/REDUNDANT InnoDB tables cap index keys at 767 bytes, too few for VARCHAR(255) in utf8mb4. */
	if (strcasecmp($info['engine'], 'InnoDB') === 0 && in_array(strtolower($info['row_format']), array('compact', 'redundant'), true)) {
		$sql .= ', ROW_FORMAT=DYNAMIC';
	}
	return $sql;
}

/**
 * Convert one table and restore its double-encoded cells.
 *
 * @return array{ok:bool,error:string,fixed:int}
 */
function choosology_charset_convert_table(mysqli $db, array $info, array $scan): array
{
	if ($scan['fixes'] && $info['pk'] === null) {
		return array('ok' => false, 'error' => 'double-encoded text but no single-column primary key; convert by hand', 'fixed' => 0);
	}
	try {
		if (!mysqli_query($db, choosology_charset_alter_sql($info))) {
			return array('ok' => false, 'error' => mysqli_error($db), 'fixed' => 0);
		}
	} catch (mysqli_sql_exception $e) {
		return array('ok' => false, 'error' => $e->getMessage(), 'fixed' => 0);
	}
	$fixed = 0;
	foreach ($scan['fixes'] as $fix) {
		$set = '`' . $fix['column'] . '` = ?';
		foreach ($info['keep'] ?? array() as $k) {
			$set .= ', `' . $k . '` = `' . $k . '`';
		}
		$stmt = mysqli_prepare($db, 'UPDATE `' . $info['table'] . '` SET ' . $set . ' WHERE `' . $info['pk'] . '` = ?');
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'ss', $fix['value'], $fix['pk']);
			if (mysqli_stmt_execute($stmt)) {
				$fixed++;
			}
			mysqli_stmt_close($stmt);
		}
	}
	return array('ok' => true, 'error' => '', 'fixed' => $fixed);
}
