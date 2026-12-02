<?php
/**
 * Table names.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Install\Schema;

/**
 * Full names of the plugin's tables on this site.
 */
final class Tables {

	/**
	 * One table name, e.g. Tables::name( 'slot_load' ) → "wp_lwmeals_slot_load".
	 *
	 * @param string $table Short name from Schema::TABLES.
	 */
	public static function name( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}
}
