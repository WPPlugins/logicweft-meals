<?php
/**
 * Carry-over notes on business days.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own business-day table; a day close reads and writes it as it is now.

/**
 * The note column of `wp_lwmeals_business_days`: what the closing staff member leaves for the next day.
 */
final class DayNotes {

	/**
	 * The latest closed day's note before a date, or null.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array{business_date: string, notes: string}|null
	 */
	public static function carry_over( string $business_date ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT business_date, notes FROM %i WHERE scope_id = %d AND business_date < %s AND state = 'closed' ORDER BY business_date DESC LIMIT 1", Days::table( 'business_days' ), Schema::LIBRARY_KEY, $business_date ),
			ARRAY_A
		);
		if ( ! is_array( $row ) || '' === trim( (string) $row['notes'] ) ) {
			return null;
		}
		return array(
			'business_date' => (string) $row['business_date'],
			'notes'         => (string) $row['notes'],
		);
	}

	/**
	 * Stores a day's note.
	 *
	 * @param string $business_date Y-m-d.
	 * @param string $notes         Note.
	 */
	public static function save( string $business_date, string $notes ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET notes = %s, updated_at = %s WHERE scope_id = %d AND business_date = %s', Days::table( 'business_days' ), $notes, gmdate( 'Y-m-d H:i:s' ), Schema::LIBRARY_KEY, $business_date ) );
	}
}
