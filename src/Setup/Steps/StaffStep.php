<?php
/**
 * Setup step: staff roles.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;
use WP_User;

/**
 * Gives existing WordPress users the kitchen, packer, driver or manager role (added beside their current roles, so a
 * customer stays a customer). Never creates accounts, never grants the business owner role, and needs
 * `promote_users`. The Operator App's address is shown with it. May be skipped.
 */
final class StaffStep implements SetupStep {

	public const ROWS = 4;

	/**
	 * Roles this step may give.
	 */
	public const ROLES = array( Roles::KITCHEN, Roles::PACKER, Roles::DRIVER, Roles::MANAGER );

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'staff';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return 'promote_users';
	}

	/**
	 * Setup can finish without it.
	 */
	public function required(): bool {
		return false;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'people' => array(
				'type'  => 'list',
				'max'   => self::ROWS,
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array(
							'type' => 'int',
							'min'  => 0,
						),
						'role'    => array(
							'type' => 'key',
							'enum' => self::ROLES,
						),
					),
				),
			),
		);
	}

	/**
	 * Current values: the users who could be given a role, who has one, and the app's address.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$users = array();
		$staff = array();
		foreach ( get_users(
			array(
				'number'  => 200, // Choices in the wizard's list; any user can be given a Meals role on the Users screen.
				'orderby' => 'display_name',
				'fields'  => array( 'ID', 'display_name', 'user_email' ),
			)
		) as $user ) {
			$users[ (int) $user->ID ] = sprintf( '%1$s (%2$s)', $user->display_name, $user->user_email );
		}
		foreach ( get_users(
			array(
				'role__in' => array_merge( self::ROLES, array( Roles::OWNER ) ),
				'fields'   => array( 'ID', 'display_name' ),
			)
		) as $user ) {
			$staff[] = (string) $user->display_name;
		}
		return array(
			'users'   => $users,
			'staff'   => $staff,
			'app_url' => home_url( '/' . (string) Settings::get( Settings::APP_SLUG ) . '/' ),
		);
	}

	/**
	 * Adds the roles.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When a user does not exist or a row has no role.
	 */
	public function save( AuditContext $context, array $data ): void {
		$rows = array();
		foreach ( (array) ( $data['people'] ?? array() ) as $index => $row ) {
			if ( is_array( $row ) && (int) ( $row['user_id'] ?? 0 ) > 0 ) {
				$rows[ (int) $index ] = $row;
			}
		}
		foreach ( $rows as $index => $row ) {
			if ( ! get_userdata( (int) $row['user_id'] ) instanceof WP_User ) {
				$failure = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'people.' . $index . '.user_id' => 'unknown' ) ) );
				throw $failure;
			}
			if ( ! in_array( (string) ( $row['role'] ?? '' ), self::ROLES, true ) ) {
				$failure = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'people.' . $index . '.role' => 'required' ) ) );
				throw $failure;
			}
		}
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row['user_id'] );
			if ( $user instanceof WP_User ) {
				$user->add_role( (string) $row['role'] );
			}
		}
	}
}
