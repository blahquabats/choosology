-- Degree levels (Associate's, Bachelor's, Master's, Doctorate) and Degrees added or
-- changed in Admin -> Degrees. Applied automatically by choosology_degree_ensure_schema().

CREATE TABLE IF NOT EXISTS `degree_catalog` (
  `degree_key` varchar(40) NOT NULL,
  `label` varchar(60) NOT NULL DEFAULT '',
  `blurb` varchar(160) NOT NULL DEFAULT '',
  `grp` varchar(16) NOT NULL DEFAULT 'authoring',
  `metric` varchar(32) NOT NULL DEFAULT '',
  `level1` int unsigned NOT NULL DEFAULT 1,
  `level2` int unsigned NOT NULL DEFAULT 0,
  `level3` int unsigned NOT NULL DEFAULT 0,
  `level4` int unsigned NOT NULL DEFAULT 0,
  `reward` int unsigned NOT NULL DEFAULT 0,
  `image2` varchar(255) NOT NULL DEFAULT '',
  `image3` varchar(255) NOT NULL DEFAULT '',
  `image4` varchar(255) NOT NULL DEFAULT '',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `sort` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`degree_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `user_achievements`
  ADD COLUMN `level` tinyint unsigned NOT NULL DEFAULT 1,
  ADD COLUMN `level_at` datetime DEFAULT NULL;
