<?php
/**
 * Setup step: the demo.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use LogicWeft\Meals\Setup\Setup;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Loads (or removes) the demo. Never loaded unless the owner ticks it. May be skipped.
 */
final class DemoStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'demo';
	}

	/**
	 * Capability on top of the setup one (the demo adds products and orders).
	 */
	public function capability(): string {
		return 'publish_products';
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
			'load'   => 'bool',
			'remove' => 'bool',
		);
	}

	/**
	 * Current values: what the demo holds.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return Setup::demo()->status();
	}

	/**
	 * Loads or removes the demo.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		if ( true === ( $data['remove'] ?? null ) ) {
			Setup::demo()->remove( $context );
			return;
		}
		if ( true === ( $data['load'] ?? null ) ) {
			Setup::demo()->seed( $context );
		}
	}
}
