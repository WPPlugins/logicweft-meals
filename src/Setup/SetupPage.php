<?php
/**
 * Meals → Set up: the setup wizard screen.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Setup\Steps\StaffStep;
use Throwable;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupRefusal;

/**
 * Server-rendered wizard, as in LogicWeft Dispatch (its D-046): the step list, one nonced form per step posting to
 * admin-post `lwmeals_setup` (save, skip, load the demo), the readiness checks on the first and last steps, and a
 * panel on the Overview page. Saving goes through the core's Wizard; this class words its refusals.
 */
final class SetupPage {

	public const SLUG = 'lwmeals-setup';

	public const ACTION = 'lwmeals_setup';

	public const DONE = 'finished';

	private const STEP_NONCE = 'lwmeals_setup_step';

	private const NOTICE = 'lwmeals_setup_notice_';

	/**
	 * Hooks the page, its handler and the Overview panel.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
		add_action( 'lwmeals_admin_overview', array( self::class, 'overview' ), 5 ); // Hooks::ADMIN_OVERVIEW.
	}

	/**
	 * Meals → Set up.
	 */
	public static function menu(): void {
		add_submenu_page( Api::MENU_SLUG, __( 'Set up meal plans', 'logicweft-meals' ), __( 'Set up', 'logicweft-meals' ), Setup::CAPABILITY, self::SLUG, array( self::class, 'render' ), 1 );
	}

	/**
	 * The wizard's link, optionally at a step.
	 *
	 * @param string $step Step id, or empty for the first one still to do.
	 */
	public static function url( string $step = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return '' === $step ? $url : wp_nonce_url( add_query_arg( 'step', $step, $url ), self::STEP_NONCE );
	}

	/**
	 * Compact rows on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( ! str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			return;
		}
		wp_register_style( 'lwmeals-setup', false, array(), LWMEALS_VERSION );
		wp_enqueue_style( 'lwmeals-setup' );
		wp_add_inline_style( 'lwmeals-setup', '.lwmeals-setup .lwmeals-steps{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0;padding:0;list-style:none}.lwmeals-setup .lwmeals-steps li{margin:0}.lwmeals-setup .lwmeals-steps a{display:inline-flex;align-items:center;min-height:32px;padding:0 12px;border:1px solid currentColor;border-radius:16px;text-decoration:none}.lwmeals-setup .lwmeals-steps a[aria-current=step]{font-weight:600;border-width:2px}.lwmeals-setup .widefat td,.lwmeals-setup .widefat th{vertical-align:middle}.lwmeals-setup .lwmeals-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:16px}.lwmeals-setup .lwmeals-card{max-width:900px}.lwmeals-setup fieldset label{display:inline-block;margin-block:4px;margin-inline-end:16px}.lwmeals-setup .lwmeals-types label{display:block;margin-block:8px}' );
	}

	/**
	 * The step to show: the nonced `step` query, else the first one still to do.
	 */
	public static function current(): string {
		$ids  = array_keys( Setup::wizard()->steps()->all() );
		$step = '';
		if ( isset( $_GET['_wpnonce'], $_GET['step'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::STEP_NONCE ) ) {
			$step = sanitize_key( wp_unslash( $_GET['step'] ) );
		}
		if ( self::DONE === $step || in_array( $step, $ids, true ) ) {
			return $step;
		}
		if ( Setup::complete() ) {
			return self::DONE;
		}
		$progress = Setup::progress();
		foreach ( $ids as $id ) {
			if ( SetupProgress::TODO === $progress->state( $id ) ) {
				return $id;
			}
		}
		return Setup::FINAL_STEP;
	}

	/**
	 * Step labels; add-on steps show their id until they filter a label in.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'business' => __( 'Your business', 'logicweft-meals' ),
			'plan'     => __( 'First meal plan', 'logicweft-meals' ),
			'delivery' => __( 'Delivery', 'logicweft-meals' ),
			'staff'    => __( 'Staff', 'logicweft-meals' ),
			'demo'     => __( 'Demo', 'logicweft-meals' ),
			'finish'   => __( 'Finish', 'logicweft-meals' ),
		);
		/**
		 * Labels of the setup steps in the wizard's step list.
		 *
		 * @since 1.0.0
		 * @param array<string, string> $labels Step id => label.
		 */
		$labels = (array) apply_filters( 'lwmeals_setup_labels', $labels ); // Hooks::SETUP_LABELS.
		$out    = array();
		foreach ( array_keys( Setup::wizard()->steps()->all() ) as $id ) {
			$out[ $id ] = (string) ( $labels[ $id ] ?? $id );
		}
		return $out;
	}

	/**
	 * Verifies the request and runs it; returns the step to go to and the notice. Separate from save() for tests.
	 *
	 * @return array{step: string, type: string, message: string}
	 */
	public static function handle(): array {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to set up meal plans.', 'logicweft-meals' ), 403 );
		}
		$id     = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$intent = isset( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : 'save';
		// Each leaf is sanitized here, then the wizard validates and types it by the step's own fields (Input).
		$raw    = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_textarea_field' ) : array();
		$wizard = Setup::wizard();
		if ( 'demo' === $intent ) {
			$id  = 'demo';
			$raw = array( 'load' => '1' );
		}
		$step = $wizard->steps()->get( $id );
		if ( null === $step ) {
			return self::notice( '', 'error', __( 'That step does not exist.', 'logicweft-meals' ) );
		}
		$context = Setup::context( get_current_user_id() );
		try {
			$result = 'skip' === $intent ? $wizard->skip( $context->scope_id, $id ) : $wizard->save( $context, $id, $raw );
		} catch ( SetupRefusal $refusal ) {
			return self::notice( $id, 'error', self::refusal( $refusal ) );
		} catch ( Throwable ) {
			return self::notice( $id, 'error', 'demo' === $id ? __( 'The demo could not be loaded, and nothing of it was kept. Try again.', 'logicweft-meals' ) : __( 'That could not be saved. Try again.', 'logicweft-meals' ) );
		}
		if ( $result['complete'] && Setup::FINAL_STEP === $id ) {
			return self::notice( self::DONE, 'success', __( 'Meal plans are set up.', 'logicweft-meals' ) );
		}
		$remove  = in_array( $raw['remove'] ?? '', array( '1', 'yes', 'on', 'true' ), true );
		$load    = in_array( $raw['load'] ?? '', array( '1', 'yes', 'on', 'true' ), true );
		$message = match ( true ) {
			'skip' === $intent        => __( 'Step skipped. You can come back to it any time.', 'logicweft-meals' ),
			'demo' === $id && $remove => __( 'Demo removed.', 'logicweft-meals' ),
			'demo' === $id && $load   => __( 'Demo loaded: a plan, its meals and menus, and subscribers with this week\'s deliveries at every stage. Open the Operator App to try it.', 'logicweft-meals' ),
			default                   => __( 'Saved.', 'logicweft-meals' ),
		};
		return self::notice( 'demo' === $intent ? 'demo' : self::next( $id ), 'success', $message );
	}

	/**
	 * Handles the admin-post request and goes to the next step.
	 */
	public static function save(): void {
		$result = self::handle();
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'type'    => $result['type'],
				'message' => $result['message'],
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::url( $result['step'] ) );
		exit;
	}

	/**
	 * Prints the wizard.
	 */
	public static function render(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$current = self::current();
		$state   = Setup::wizard()->get( Setup::context( get_current_user_id() )->scope_id );
		$values  = array();
		echo '<div class="wrap lwmeals-admin lwmeals-setup"><div class="lwmeals-card">';
		echo '<h1>' . esc_html__( 'Set up meal plans', 'logicweft-meals' ) . '</h1>';
		echo '<p>' . esc_html__( 'Under 10 minutes. You can change everything later under Meals and in its settings.', 'logicweft-meals' ) . '</p>';
		self::print_notice();
		echo '<nav aria-label="' . esc_attr__( 'Setup steps', 'logicweft-meals' ) . '"><ol class="lwmeals-steps">';
		$number = 1;
		foreach ( $state['steps'] as $row ) {
			$values[ $row['id'] ] = $row['values'];
			$mark                 = match ( $row['state'] ) {
				SetupProgress::DONE    => ' ✓',
				SetupProgress::SKIPPED => ' –',
				default                => '',
			};
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( self::url( $row['id'] ) ),
				$current === $row['id'] ? ' aria-current="step"' : '',
				esc_html( $number . ' ' . ( self::labels()[ $row['id'] ] ?? $row['id'] ) . $mark )
			);
			++$number;
		}
		echo '</ol></nav>';

		if ( self::DONE === $current ) {
			self::render_done( $values[ Setup::FINAL_STEP ] ?? array() );
			echo '</div></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="step" value="' . esc_attr( $current ) . '">';
		$step_values = $values[ $current ] ?? array();
		switch ( $current ) {
			case 'business':
				self::render_business( $step_values );
				break;
			case 'plan':
				self::render_plan( $step_values );
				break;
			case 'delivery':
				self::render_delivery( $step_values );
				break;
			case 'staff':
				self::render_staff( $step_values );
				break;
			case 'demo':
				self::render_demo( $step_values );
				break;
			case Setup::FINAL_STEP:
				self::render_finish();
				break;
			default:
				/**
				 * Prints an add-on step's fields, named `data[...]`, inside the wizard's form.
				 *
				 * @since 1.0.0
				 * @param string               $step   Step id.
				 * @param array<string, mixed> $values The step's current values.
				 */
				do_action( 'lwmeals_setup_render_step', $current, $step_values ); // Hooks::SETUP_RENDER_STEP.
		}
		self::render_actions( $current, $state );
		echo '</form></div></div>';
	}

	/**
	 * The setup panel on Meals → Overview: progress, readiness, the demo, and the wizard link.
	 */
	public static function overview(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$complete = Setup::complete();
		echo '<div class="card lwmeals-setup-card">';
		echo '<h2>' . esc_html( $complete ? __( 'Meal plan setup', 'logicweft-meals' ) : __( 'Set up meal plans', 'logicweft-meals' ) ) . '</h2>';
		if ( ! $complete ) {
			echo '<p>' . esc_html__( 'Choose your kind of business, a first plan and where you deliver, or try everything with a demo first.', 'logicweft-meals' ) . '</p>';
		}
		self::render_readiness( true );
		if ( Setup::demo()->loaded() ) {
			echo '<p>' . esc_html__( 'The demo is loaded. Remove it before you take real subscriptions.', 'logicweft-meals' ) . '</p>';
		}
		printf(
			'<p><a class="button%1$s" href="%2$s">%3$s</a></p>',
			$complete ? '' : ' button-primary',
			esc_url( self::url( $complete ? self::DONE : '' ) ),
			esc_html( $complete ? __( 'Review setup', 'logicweft-meals' ) : __( 'Start setup', 'logicweft-meals' ) )
		);
		echo '</div>';
	}

	/**
	 * The core's readiness checks and the store's own, worded.
	 *
	 * @param bool $store_only Only the store's checks (the Overview panel and the last step).
	 */
	public static function render_readiness( bool $store_only ): void {
		$words = array(
			'woocommerce' => __( 'WooCommerce version', 'logicweft-meals' ),
			'wordpress'   => __( 'WordPress version', 'logicweft-meals' ),
			'php'         => __( 'PHP version', 'logicweft-meals' ),
			'hpos'        => __( 'Order storage', 'logicweft-meals' ),
			'checkout'    => __( 'Checkout page', 'logicweft-meals' ),
			'theme'       => __( 'Theme', 'logicweft-meals' ),
			'permalinks'  => __( 'Pretty permalinks', 'logicweft-meals' ),
			'coming_soon' => __( 'Store visible to visitors', 'logicweft-meals' ),
			'plans'       => __( 'A meal plan with its rules', 'logicweft-meals' ),
			'menus'       => __( 'A published menu for each plan in the next four weeks', 'logicweft-meals' ),
			'zones'       => __( 'A delivery zone', 'logicweft-meals' ),
			'slots'       => __( 'A delivery slot', 'logicweft-meals' ),
		);
		$info  = array(
			'posts'   => __( 'WordPress posts', 'logicweft-meals' ),
			'hpos'    => __( 'High-performance order storage', 'logicweft-meals' ),
			'block'   => __( 'Block', 'logicweft-meals' ),
			'classic' => __( 'Classic', 'logicweft-meals' ),
		);
		$core  = array( 'woocommerce', 'wordpress', 'php', 'hpos', 'checkout', 'theme', 'permalinks', 'coming_soon' );
		echo '<table class="widefat striped" style="max-width:640px;margin-bottom:16px"><caption class="screen-reader-text">' . esc_html__( 'Site checks', 'logicweft-meals' ) . '</caption><tbody>';
		foreach ( Setup::readiness()->checks() as $check ) {
			$own = ! in_array( $check['id'], $core, true );
			if ( $store_only && ! $own ) {
				continue;
			}
			if ( true === $check['ok'] ) {
				$result = __( 'Ready', 'logicweft-meals' );
			} elseif ( false === $check['ok'] ) {
				$result = $own ? __( 'Not yet', 'logicweft-meals' ) : __( 'Needs attention', 'logicweft-meals' );
			} else {
				$value  = (string) ( array_values( $check['data'] )[0] ?? '' );
				$result = $info[ $value ] ?? $value;
			}
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $words[ $check['id'] ] ?? $check['id'] ), esc_html( $result ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * The business, its type and the week, with the site checks.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_business( array $values ): void {
		echo '<h2>' . esc_html__( 'Your business', 'logicweft-meals' ) . '</h2>';
		$type = (string) ( $values['business_type'] ?? 'other' );
		echo '<fieldset class="lwmeals-types"><legend><strong>' . esc_html__( 'What kind of business is it?', 'logicweft-meals' ) . '</strong></legend>';
		foreach ( Presets::labels() as $id => $words ) {
			printf(
				'<label><input type="radio" name="data[business_type]" value="%1$s"%2$s required> <strong>%3$s</strong> – %4$s</label>',
				esc_attr( $id ),
				checked( $type, $id, false ),
				esc_html( $words[0] ),
				esc_html( $words[1] )
			);
		}
		echo '</fieldset>';
		$applied = '' !== (string) ( $values['applied'] ?? '' );
		printf(
			'<p><label><input type="checkbox" name="data[preset]" value="1"%1$s> %2$s</label></p>',
			checked( ! $applied, true, false ),
			esc_html__( 'Use the starting values for this kind of business (cut-offs, default meals, food preferences, the first plan and delivery slot)', 'logicweft-meals' )
		);
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="lwmeals-week-starts">' . esc_html__( 'Menu weeks start on', 'logicweft-meals' ) . '</label></th><td>';
		echo '<select id="lwmeals-week-starts" name="data[week_starts_on]">';
		foreach ( self::weekdays() as $day => $label ) {
			echo '<option value="' . esc_attr( (string) $day ) . '"' . selected( (int) ( $values['week_starts_on'] ?? 1 ), $day, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Choose it before you plan menus: each week\'s menu starts on this day.', 'logicweft-meals' ) . '</p></td></tr>';
		self::number_row( 'lwmeals-capacity', __( 'Meals the kitchen makes per day', 'logicweft-meals' ), 'kitchen_capacity', (int) ( $values['kitchen_capacity'] ?? 0 ), 0, 100000, __( '0 means no limit. Change single days on the Kitchen days screen.', 'logicweft-meals' ) );
		echo '</tbody></table>';
		printf(
			'<p>%1$s <strong>%2$s</strong> · <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Cut-offs and deliveries follow your site\'s time zone:', 'logicweft-meals' ),
			esc_html( (string) ( $values['timezone'] ?? '' ) ),
			esc_url( admin_url( 'options-general.php' ) ),
			esc_html__( 'Change it in Settings → General', 'logicweft-meals' )
		);
		printf(
			'<p>%1$s <strong>%2$s</strong> · <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Prices are in your store\'s currency:', 'logicweft-meals' ),
			esc_html( (string) ( $values['currency'] ?? '' ) ),
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=general' ) ),
			esc_html__( 'Change it in WooCommerce settings', 'logicweft-meals' )
		);
		echo '<h3>' . esc_html__( 'Site checks', 'logicweft-meals' ) . '</h3>';
		self::render_readiness( false );
	}

	/**
	 * The first plan.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_plan( array $values ): void {
		echo '<h2>' . esc_html__( 'Your first meal plan', 'logicweft-meals' ) . '</h2>';
		self::render_existing( (array) ( $values['plans'] ?? array() ), __( 'Plans you have:', 'logicweft-meals' ) );
		echo '<p>' . esc_html__( 'A plan is a product customers subscribe to. Each billing cycle is a normal WooCommerce order they pay. You can change the plan, and add more, under Meals → Plans.', 'logicweft-meals' ) . '</p>';
		$kind  = 'fixed' === (string) ( $values['kind'] ?? '' ) ? __( 'a set menu', 'logicweft-meals' ) : __( 'customers choose from the menu', 'logicweft-meals' );
		$cycle = 'month' === (string) ( $values['cycle_length'] ?? '' ) ? __( 'monthly', 'logicweft-meals' ) : __( 'weekly', 'logicweft-meals' );
		/* translators: 1: weekly or monthly, 2: how meals are chosen. */
		echo '<p>' . esc_html( sprintf( __( 'Starting values: billed %1$s; %2$s.', 'logicweft-meals' ), $cycle, $kind ) ) . '</p>';
		printf( '<p><label><input type="checkbox" name="data[create]" value="1"%1$s> %2$s</label></p>', checked( array() === (array) ( $values['plans'] ?? array() ), true, false ), esc_html__( 'Create this plan', 'logicweft-meals' ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf( '<tr><th scope="row"><label for="lwmeals-plan-name">%1$s</label></th><td><input id="lwmeals-plan-name" class="regular-text" maxlength="120" name="data[name]" value="%2$s"></td></tr>', esc_html__( 'Name', 'logicweft-meals' ), esc_attr( (string) ( $values['name'] ?? '' ) ) );
		printf( '<tr><th scope="row"><label for="lwmeals-plan-price">%1$s</label></th><td><input id="lwmeals-plan-price" class="small-text" inputmode="decimal" name="data[price]" value="%2$s"><p class="description">%3$s</p></td></tr>', esc_html__( 'Price of one billing cycle', 'logicweft-meals' ), esc_attr( (string) ( $values['price'] ?? '' ) ), esc_html__( 'Delivery fees come from the delivery zone, per delivery.', 'logicweft-meals' ) );
		self::number_row( 'lwmeals-plan-meals', __( 'Meals per delivery', 'logicweft-meals' ), 'meals_per_delivery', (int) ( $values['meals_per_delivery'] ?? 1 ), 1, 20 );
		$chosen = array_map( 'intval', (array) ( $values['delivery_days'] ?? array() ) );
		echo '<tr><th scope="row">' . esc_html__( 'Delivery days', 'logicweft-meals' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Delivery days', 'logicweft-meals' ) . '</legend>';
		foreach ( self::weekdays() as $day => $label ) {
			printf( '<label><input type="checkbox" name="data[delivery_days][]" value="%1$d"%2$s> %3$s</label>', (int) $day, checked( in_array( $day, $chosen, true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset></td></tr></tbody></table>';
		echo '<p>' . esc_html__( 'Next, plan its menu under Meals → Menu planner: add your meals as Meal products first.', 'logicweft-meals' ) . '</p>';
	}

	/**
	 * The first delivery zone and slot.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_delivery( array $values ): void {
		echo '<h2>' . esc_html__( 'Where and when do you deliver?', 'logicweft-meals' ) . '</h2>';
		self::render_existing( (array) ( $values['zones'] ?? array() ), __( 'Delivery zones you have:', 'logicweft-meals' ) );
		self::render_existing( (array) ( $values['slots'] ?? array() ), __( 'Delivery slots you have:', 'logicweft-meals' ) );
		echo '<p>' . esc_html__( 'Customers can subscribe only inside a delivery zone. Add a zone here, or leave the postcodes empty to add none.', 'logicweft-meals' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		printf( '<tr><th scope="row"><label for="lwmeals-zone-name">%1$s</label></th><td><input id="lwmeals-zone-name" class="regular-text" maxlength="100" name="data[zone_name]" value=""></td></tr>', esc_html__( 'Zone name', 'logicweft-meals' ) );
		printf(
			'<tr><th scope="row"><label for="lwmeals-postcodes">%1$s</label></th><td><textarea id="lwmeals-postcodes" class="large-text code" rows="4" name="data[postcodes]" dir="ltr"></textarea><p class="description">%2$s</p></td></tr>',
			esc_html__( 'Postcodes', 'logicweft-meals' ),
			esc_html__( 'One per line, as in WooCommerce shipping zones: BS1 4DJ, a wildcard like BS1*, or a range like 560001...560099.', 'logicweft-meals' )
		);
		printf( '<tr><th scope="row"><label for="lwmeals-fee">%1$s</label></th><td><input id="lwmeals-fee" class="small-text" inputmode="decimal" name="data[fee]" value="0"><p class="description">%2$s</p></td></tr>', esc_html__( 'Fee per delivery', 'logicweft-meals' ), esc_html__( 'Charged on each cycle\'s order for the deliveries in it. 0 means free delivery.', 'logicweft-meals' ) );
		echo '</tbody></table>';
		echo '<h3>' . esc_html__( 'Delivery slot', 'logicweft-meals' ) . '</h3>';
		printf( '<p><label><input type="checkbox" name="data[slot]" value="1"%1$s> %2$s</label></p>', checked( array() === (array) ( $values['slots'] ?? array() ), true, false ), esc_html__( 'Add this delivery slot', 'logicweft-meals' ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf( '<tr><th scope="row"><label for="lwmeals-slot-label">%1$s</label></th><td><input id="lwmeals-slot-label" class="regular-text" maxlength="100" name="data[slot_label]" value="%2$s"></td></tr>', esc_html__( 'Name', 'logicweft-meals' ), esc_attr( (string) ( $values['slot_label'] ?? '' ) ) );
		self::time_row( 'lwmeals-slot-starts', __( 'Starts', 'logicweft-meals' ), 'slot_starts', (string) ( $values['slot_starts'] ?? '12:00' ) );
		self::time_row( 'lwmeals-slot-ends', __( 'Ends', 'logicweft-meals' ), 'slot_ends', (string) ( $values['slot_ends'] ?? '14:00' ) );
		$chosen = array_map( 'intval', (array) ( $values['slot_weekdays'] ?? array() ) );
		echo '<tr><th scope="row">' . esc_html__( 'Days', 'logicweft-meals' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Slot days', 'logicweft-meals' ) . '</legend>';
		foreach ( self::weekdays() as $day => $label ) {
			printf( '<label><input type="checkbox" name="data[slot_weekdays][]" value="%1$d"%2$s> %3$s</label>', (int) $day, checked( in_array( $day, $chosen, true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset></td></tr>';
		self::number_row( 'lwmeals-slot-capacity', __( 'Deliveries per slot', 'logicweft-meals' ), 'slot_capacity', (int) ( $values['slot_capacity'] ?? 0 ), 0, 10000, __( '0 means no limit. A full slot is no longer offered to new subscribers for that day.', 'logicweft-meals' ) );
		echo '</tbody></table>';
	}

	/**
	 * Staff roles and the Operator App.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_staff( array $values ): void {
		echo '<h2>' . esc_html__( 'Your kitchen, packers and drivers', 'logicweft-meals' ) . '</h2>';
		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'Staff see production, pack boxes and deliver in the Operator App, on a tablet or phone:', 'logicweft-meals' ),
			esc_url( (string) ( $values['app_url'] ?? '' ) ),
			esc_html( (string) ( $values['app_url'] ?? '' ) )
		);
		echo '<p>' . esc_html__( 'Give existing users a role here; the role is added beside the ones they have. To add someone new, create their user first under Users → Add New, then come back.', 'logicweft-meals' ) . '</p>';
		self::render_existing( (array) ( $values['staff'] ?? array() ), __( 'Staff already set up:', 'logicweft-meals' ) );
		if ( ! current_user_can( 'promote_users' ) ) {
			echo '<p>' . esc_html__( 'Only an administrator can give users a role. Skip this step, or ask your administrator.', 'logicweft-meals' ) . '</p>';
			return;
		}
		$labels = Roles::labels();
		$roles  = array();
		foreach ( StaffStep::ROLES as $role ) {
			$roles[ $role ] = $labels[ $role ] ?? $role;
		}
		$users = (array) ( $values['users'] ?? array() );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'User', 'logicweft-meals' ) . '</th><th scope="col">' . esc_html__( 'Role', 'logicweft-meals' ) . '</th></tr></thead><tbody>';
		for ( $i = 0; $i < StaffStep::ROWS; $i++ ) {
			/* translators: %d: row number. */
			$row = sprintf( __( 'Person %d', 'logicweft-meals' ), $i + 1 );
			echo '<tr><td>';
			self::select( sprintf( 'data[people][%d][user_id]', $i ), $users, 0, __( 'Choose a user', 'logicweft-meals' ), $row . ' – ' . __( 'user', 'logicweft-meals' ) );
			echo '</td><td>';
			self::select( sprintf( 'data[people][%d][role]', $i ), $roles, Roles::PACKER, null, $row . ' – ' . __( 'role', 'logicweft-meals' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Kitchen staff see production totals and prep sheets. Packers pack boxes and print bag slips. Drivers see the day\'s route and mark deliveries delivered, with cash when it is due. Meals managers also change subscriptions for customers and close the day.', 'logicweft-meals' ) . '</p>';
	}

	/**
	 * The demo.
	 *
	 * @param array<string, mixed> $values Demo status.
	 */
	private static function render_demo( array $values ): void {
		echo '<h2>' . esc_html__( 'Try it with a demo', 'logicweft-meals' ) . '</h2>';
		if ( true === ( $values['loaded'] ?? false ) ) {
			echo '<p>' . esc_html__( 'The demo is loaded: its plan, meals, menus, delivery zone and slot, demo customers and their orders and deliveries are on your site. Remove it before you take real subscriptions; your own data stays.', 'logicweft-meals' ) . '</p>';
			printf( '<p><label><input type="checkbox" name="data[remove]" value="1"> %s</label></p>', esc_html__( 'Remove the demo, permanently', 'logicweft-meals' ) );
			return;
		}
		echo '<p>' . esc_html__( 'Load a demo for your kind of business: a plan with eight meals and this week\'s and next week\'s menus, a delivery zone and slot when you have none, and eight demo customers who subscribed and paid (one in cash on delivery), picked meals or got the chef\'s choice at the cut-off, with this week\'s deliveries at every stage. Try production, packing, routes and the day close. It sends no email, and you can remove it in one step later.', 'logicweft-meals' ) . '</p>';
		echo '<p>' . esc_html__( 'Loading takes up to a minute: keep this page open until the next step appears.', 'logicweft-meals' ) . '</p>';
		printf( '<p><label><input type="checkbox" name="data[load]" value="1"> %s</label></p>', esc_html__( 'Load the demo', 'logicweft-meals' ) );
	}

	/**
	 * The last step: the checks.
	 */
	private static function render_finish(): void {
		echo '<h2>' . esc_html__( 'Check and finish', 'logicweft-meals' ) . '</h2>';
		self::render_readiness( true );
		echo '<p>' . esc_html__( 'When every check is ready, customers can subscribe. Finish now and fix the rest later if you like.', 'logicweft-meals' ) . '</p>';
	}

	/**
	 * The finished view.
	 *
	 * @param array<string, mixed> $values Finish values.
	 */
	private static function render_done( array $values ): void {
		echo '<h2>' . esc_html__( 'You are ready to take subscriptions', 'logicweft-meals' ) . '</h2>';
		self::render_readiness( true );
		echo '<ul class="ul-disc">';
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( (string) ( $values['menus_url'] ?? '' ) ), esc_html__( 'Plan this week\'s menu', 'logicweft-meals' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( (string) ( $values['plans_url'] ?? '' ) ), esc_html__( 'Review your plans', 'logicweft-meals' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( (string) ( $values['app_url'] ?? '' ) ), esc_html__( 'Open the Operator App', 'logicweft-meals' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( admin_url( 'admin.php?page=' . Api::MENU_SLUG ) ), esc_html__( 'Go to the Meals overview', 'logicweft-meals' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( self::url( 'business' ) ), esc_html__( 'Run the setup again', 'logicweft-meals' ) );
		echo '</ul>';
	}

	/**
	 * A number form-table row for a setting.
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $key   Setting key.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $help  Help text.
	 */
	private static function number_row( string $id, string $label, string $key, int $value, int $min, int $max, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" class="small-text" id="%1$s" name="data[%3$s]" min="%4$d" max="%5$d" value="%6$d">%7$s</td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $key ),
			(int) $min,
			(int) $max,
			(int) $value,
			'' === $help ? '' : '<p class="description">' . esc_html( $help ) . '</p>'
		);
	}

	/**
	 * A time form-table row for a setting (empty allowed).
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $key   Setting key.
	 * @param string $value Value.
	 */
	private static function time_row( string $id, string $label, string $key, string $value ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="time" id="%1$s" name="data[%3$s]" value="%4$s"></td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $key ),
			esc_attr( $value )
		);
	}

	/**
	 * Weekday names, ISO numbered, in the site's language.
	 *
	 * @return array<int, string>
	 */
	private static function weekdays(): array {
		global $wp_locale;
		$out = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$out[ $day ] = $wp_locale instanceof \WP_Locale ? (string) $wp_locale->get_weekday( $day % 7 ) : (string) $day;
		}
		return $out;
	}

	/**
	 * A short list of what exists already.
	 *
	 * @param array<int, mixed> $names Names.
	 * @param string            $label Label.
	 */
	private static function render_existing( array $names, string $label ): void {
		if ( array() === $names ) {
			return;
		}
		$shown = array_slice( array_map( 'strval', array_values( $names ) ), 0, 12 );
		$more  = count( $names ) - count( $shown );
		/* translators: %d: how many more are not shown. */
		$tail = $more > 0 ? ' ' . sprintf( _n( 'and %d more', 'and %d more', $more, 'logicweft-meals' ), $more ) : '';
		echo '<p><strong>' . esc_html( $label ) . '</strong> ' . esc_html( implode( ', ', $shown ) . $tail ) . '</p>';
	}

	/**
	 * A select.
	 *
	 * @param string                    $name     Field name.
	 * @param array<int|string, string> $options  Value => label.
	 * @param int|string                $selected Selected value.
	 * @param string|null               $none     Label of a "none" (0) option.
	 * @param string                    $label    Accessible label.
	 */
	private static function select( string $name, array $options, int|string $selected, ?string $none, string $label ): void {
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '">';
		if ( null !== $none ) {
			echo '<option value="0">' . esc_html( $none ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( (string) $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Back, Skip, Save and continue.
	 *
	 * @param string               $current Step id.
	 * @param array<string, mixed> $state   Wizard state (Wizard::get()).
	 */
	private static function render_actions( string $current, array $state ): void {
		$steps    = is_array( $state['steps'] ?? null ) ? $state['steps'] : array();
		$ids      = array_column( $steps, 'id' );
		$required = array_column( $steps, 'required', 'id' );
		$index    = (int) array_search( $current, $ids, true );
		echo '<div class="lwmeals-actions">';
		if ( $index > 0 ) {
			printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( self::url( $ids[ $index - 1 ] ) ), esc_html__( 'Back', 'logicweft-meals' ) );
		}
		if ( empty( $required[ $current ] ) ) {
			echo '<button type="submit" class="button" name="intent" value="skip" formnovalidate>' . esc_html__( 'Skip for now', 'logicweft-meals' ) . '</button>';
		}
		$label = Setup::FINAL_STEP === $current ? __( 'Finish setup', 'logicweft-meals' ) : __( 'Save and continue', 'logicweft-meals' );
		echo '<button type="submit" class="button button-primary" name="intent" value="save">' . esc_html( $label ) . '</button>';
		echo '</div>';
	}

	/**
	 * A refusal in words.
	 *
	 * @param SetupRefusal $refusal Refusal.
	 */
	public static function refusal( SetupRefusal $refusal ): string {
		$labels = self::labels();
		switch ( $refusal->reason ) {
			case SetupRefusal::INCOMPLETE:
				$todo = array_map( static fn( mixed $id ): string => $labels[ (string) $id ] ?? (string) $id, (array) ( $refusal->data['todo'] ?? array() ) );
				/* translators: %s: list of step names. */
				return sprintf( __( 'Finish these steps first: %s.', 'logicweft-meals' ), implode( ', ', $todo ) );
			case SetupRefusal::FORBIDDEN:
				return __( 'You are not allowed to change this step.', 'logicweft-meals' );
			case SetupRefusal::REQUIRED:
				return __( 'This step cannot be skipped.', 'logicweft-meals' );
			case SetupRefusal::UNKNOWN_STEP:
				return __( 'That step does not exist.', 'logicweft-meals' );
		}
		$errors = (array) ( $refusal->data['errors'] ?? array() );
		$field  = (string) array_key_first( $errors );
		return match ( true ) {
			'business_type' === $field           => __( 'Choose what kind of business it is.', 'logicweft-meals' ),
			'name' === $field                    => __( 'Give the plan a name.', 'logicweft-meals' ),
			'price' === $field, 'fee' === $field => __( 'Enter amounts as numbers, like 60 or 2.50.', 'logicweft-meals' ),
			'delivery_days' === $field           => __( 'Choose at least one delivery day.', 'logicweft-meals' ),
			'postcodes' === $field               => __( 'One of the postcodes is not valid. Use a postcode, a wildcard like BS1* or a range like 90210...90299.', 'logicweft-meals' ),
			'slot' === $field                    => __( 'A delivery slot needs a name, a start before its end and at least one day.', 'logicweft-meals' ),
			str_starts_with( $field, 'people.' ) => __( 'Choose a user and a role on each row you fill in.', 'logicweft-meals' ),
			default                              => __( 'Some fields were not valid. Check them and save again.', 'logicweft-meals' ),
		};
	}

	/**
	 * The step after $id, or the final step.
	 *
	 * @param string $id Step id.
	 */
	private static function next( string $id ): string {
		$ids   = array_keys( Setup::wizard()->steps()->all() );
		$index = array_search( $id, $ids, true );
		return false === $index ? Setup::FINAL_STEP : ( $ids[ $index + 1 ] ?? Setup::FINAL_STEP );
	}

	/**
	 * A handler result.
	 *
	 * @param string $step    Step to go to.
	 * @param string $type    `success` or `error`.
	 * @param string $message Message.
	 * @return array{step: string, type: string, message: string}
	 */
	private static function notice( string $step, string $type, string $message ): array {
		return array(
			'step'    => $step,
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Prints and forgets the stored notice.
	 */
	private static function print_notice(): void {
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || ! is_string( $notice['message'] ?? null ) ) {
			return;
		}
		delete_transient( $key );
		wp_admin_notice(
			esc_html( $notice['message'] ),
			array(
				'type'        => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
				'dismissible' => true,
			)
		);
	}
}
