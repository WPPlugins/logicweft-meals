<?php
/**
 * Setup step: finish.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use LogicWeft\Meals\Admin\ActivationNotice;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The last step: the checks again and the links to try it. Saving finishes setup (the core's SetupProgress) once
 * the required steps are done, and puts the activation notice away, since it only points here.
 */
final class FinishStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'finish';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * The final step is never skipped.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * No fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array();
	}

	/**
	 * Links to try it.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return array(
			'app_url'   => home_url( '/' . (string) Settings::get( Settings::APP_SLUG ) . '/' ),
			'plans_url' => admin_url( 'admin.php?page=lwmeals-plans' ),
			'menus_url' => admin_url( 'admin.php?page=lwmeals-menus' ),
			'shop_url'  => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '',
		);
	}

	/**
	 * Finishes setup.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		delete_option( ActivationNotice::OPTION );
	}
}
