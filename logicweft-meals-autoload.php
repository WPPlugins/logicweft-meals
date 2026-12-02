<?php
/**
 * Loads the autoloaders. In a release vendor-prefixed/ holds wc-ops-core prefixed with Strauss as
 * LogicWeft\Meals\Vendor\WcOpsCore (wc-ops-core ADR-008); in a checkout it is absent and Composer's
 * autoloader finds the unprefixed core through the ../wc-ops-core path repository.
 *
 * @package LogicWeft\Meals
 */

defined( 'ABSPATH' ) || exit;

if ( is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';
