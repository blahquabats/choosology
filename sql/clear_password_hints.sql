-- users.hint held the plain-text password typed at sign-up by the old form
-- registration in authent.php (removed). Nothing reads the column; this
-- blanks it. Run once on staging, then production. Safe to re-run.
UPDATE users SET hint = NULL WHERE hint IS NOT NULL AND hint <> '';
