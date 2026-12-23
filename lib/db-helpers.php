<?php
/**
 * Prepared statements in one call each. Use these for new and touched queries
 * instead of building SQL from request values (AGENTS.md "Request input").
 *
 *   $row  = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
 *   $rows = choosology_db_all($db, 'SELECT id, title FROM advs WHERE user = ? LIMIT ?', array($name, 20));
 *   $n    = choosology_db_exec($db, 'UPDATE users SET bio = ? WHERE name = ?', array($bio, $name));
 *
 * Parameter types follow the PHP values: int and bool bind as integers, float
 * as doubles, null as NULL, everything else as strings (so LIMIT ? takes an int).
 */

/**
 * Settings every connection needs. The collation is named because MySQL 8 (production) would
 * otherwise use utf8mb4_0900_ai_ci for text made in a query (CONCAT, CAST), which can't be
 * compared with our utf8mb4_general_ci columns: "Illegal mix of collations". MariaDB's default
 * happens to match, so only MySQL 8 shows it.
 */
function choosology_db_setup_connection(mysqli $db): void
{
	mysqli_set_charset($db, 'utf8mb4');
	mysqli_query($db, "SET NAMES utf8mb4 COLLATE utf8mb4_general_ci, time_zone = '" . date('P') . "'");
}

/** Pure: mysqli bind types for a parameter list. */
function choosology_db_param_types(array $params): string
{
	$types = '';
	foreach ($params as $p) {
		if (is_int($p) || is_bool($p)) {
			$types .= 'i';
		} elseif (is_float($p)) {
			$types .= 'd';
		} else {
			$types .= 's';
		}
	}
	return $types;
}

/**
 * Run a statement. Returns the result set for SELECT-like statements, true for
 * others, false on failure (logged).
 *
 * @return mysqli_result|bool
 */
function choosology_db_query(mysqli $db, string $sql, array $params = array())
{
	try {
		$stmt = mysqli_prepare($db, $sql);
		if (!$stmt) {
			error_log('[choosology] prepare failed: ' . mysqli_error($db) . ' :: ' . $sql);
			return false;
		}
		if ($params) {
			$values = array();
			foreach (array_values($params) as $p) {
				$values[] = is_bool($p) ? (int) $p : $p;
			}
			mysqli_stmt_bind_param($stmt, choosology_db_param_types($values), ...$values);
		}
		if (!mysqli_stmt_execute($stmt)) {
			error_log('[choosology] query failed: ' . mysqli_stmt_error($stmt) . ' :: ' . $sql);
			mysqli_stmt_close($stmt);
			return false;
		}
		$res = mysqli_stmt_get_result($stmt);
		if ($res === false) {
			/* No result set (INSERT/UPDATE/DELETE): remember the counts for the helpers below. */
			$GLOBALS['CHOOSOLOGY_DB_LAST'] = array(
				'affected' => mysqli_stmt_affected_rows($stmt),
				'insert_id' => mysqli_stmt_insert_id($stmt),
			);
			mysqli_stmt_close($stmt);
			return true;
		}
		mysqli_stmt_close($stmt);
		return $res;
	} catch (mysqli_sql_exception $e) {
		error_log('[choosology] query failed: ' . $e->getMessage() . ' :: ' . $sql);
		return false;
	}
}

/** @return list<array<string,mixed>> every row (empty on failure) */
function choosology_db_all(mysqli $db, string $sql, array $params = array()): array
{
	$res = choosology_db_query($db, $sql, $params);
	if (!$res instanceof mysqli_result) {
		return array();
	}
	$rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
	mysqli_free_result($res);
	return $rows;
}

/** @return array<string,mixed>|null the first row */
function choosology_db_one(mysqli $db, string $sql, array $params = array()): ?array
{
	$res = choosology_db_query($db, $sql, $params);
	if (!$res instanceof mysqli_result) {
		return null;
	}
	$row = mysqli_fetch_assoc($res);
	mysqli_free_result($res);
	return is_array($row) ? $row : null;
}

/** @return mixed the first column of the first row, or null */
function choosology_db_value(mysqli $db, string $sql, array $params = array())
{
	$row = choosology_db_one($db, $sql, $params);
	return $row === null ? null : reset($row);
}

/** Rows changed by an INSERT/UPDATE/DELETE, or -1 on failure. */
function choosology_db_exec(mysqli $db, string $sql, array $params = array()): int
{
	$GLOBALS['CHOOSOLOGY_DB_LAST'] = array('affected' => 0, 'insert_id' => 0);
	if (choosology_db_query($db, $sql, $params) === false) {
		return -1;
	}
	return (int) $GLOBALS['CHOOSOLOGY_DB_LAST']['affected'];
}

/** choosology_db_exec() for a step the rest depends on: a failure throws instead of returning -1. */
function choosology_db_must(mysqli $db, string $sql, array $params = array()): int
{
	$n = choosology_db_exec($db, $sql, $params);
	if ($n < 0) {
		throw new RuntimeException('A change to the database failed (the line above in the log says why).');
	}
	return $n;
}

/**
 * Run $work as one change: all of it is saved, or none of it when it throws (which is passed on).
 * Use choosology_db_must() inside, so that a failed step throws.
 *
 * @return mixed what $work returns
 */
function choosology_db_transaction(mysqli $db, callable $work)
{
	mysqli_begin_transaction($db);
	try {
		$result = $work();
		mysqli_commit($db);
		return $result;
	} catch (Throwable $e) {
		mysqli_rollback($db);
		throw $e;
	}
}

/**
 * A table's column names as name => true, or null when it can't be read. Use this, not
 * SHOW COLUMNS, for "is this column there yet?" checks: MariaDB answers SHOW COLUMNS through
 * a temporary table on disk, which on a busy disk takes seconds, and these checks run on
 * nearly every request.
 *
 * @return array<string,true>|null
 */
function choosology_db_columns(mysqli $db, string $table): ?array
{
	if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
		return null;
	}
	try {
		$res = @mysqli_query($db, "SELECT * FROM `$table` LIMIT 0");
	} catch (mysqli_sql_exception $e) {
		return null;
	}
	if (!$res instanceof mysqli_result) {
		return null;
	}
	$names = array();
	foreach (mysqli_fetch_fields($res) as $f) {
		$names[(string) $f->name] = true;
	}
	mysqli_free_result($res);
	return $names;
}

/** The AUTO_INCREMENT id from the last choosology_db_exec() INSERT. */
function choosology_db_insert_id(): int
{
	return (int) ($GLOBALS['CHOOSOLOGY_DB_LAST']['insert_id'] ?? 0);
}
