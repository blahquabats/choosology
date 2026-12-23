<?php
/**
 * PHPUnit bootstrap — loads pure libs without connect.php.
 */
declare(strict_types=1);

define('CHOOSOLOGY_ROOT', dirname(__DIR__));

/* Pictures the tests upload go to a folder of their own, never to the site's. */
putenv('CHOOSOLOGY_PICS_ROOT=' . sys_get_temp_dir() . '/choosology-test-pics');

require_once CHOOSOLOGY_ROOT . '/vendor/autoload.php';
require_once CHOOSOLOGY_ROOT . '/db-config.php';
require_once CHOOSOLOGY_ROOT . '/paths-config.php';
require_once CHOOSOLOGY_ROOT . '/font-options.php';
require_once CHOOSOLOGY_ROOT . '/lib/choosology-core.php';
require_once CHOOSOLOGY_ROOT . '/lib/request-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/db-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/ending-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/account-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/signin-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/resource-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/pic-list-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/news-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/feed-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/date-format-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/guide-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/guide-admin-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/try-draft.php';
require_once CHOOSOLOGY_ROOT . '/lib/screen-choice-add.php';
require_once CHOOSOLOGY_ROOT . '/lib/restricted-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/news-admin-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/adventure-review-helpers.php';
require_once CHOOSOLOGY_ROOT . '/icondefs.php';
require_once CHOOSOLOGY_ROOT . '/tests/Support/RestoresEnvironment.php';
require_once CHOOSOLOGY_ROOT . '/tests/Support/ChoosologyTestDb.php';
require_once CHOOSOLOGY_ROOT . '/tests/Support/ChoosologyTestServer.php';
require_once CHOOSOLOGY_ROOT . '/tests/Support/WorkflowHttpClient.php';
require_once CHOOSOLOGY_ROOT . '/tests/Support/ChoosologyWorkflows.php';
require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
