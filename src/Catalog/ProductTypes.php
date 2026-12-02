<?php
/**
 * The meal and plan product types and their fields in the product editor.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\CycleLength;
use LogicWeft\Meals\Domain\DefaultRule;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\SkipPolicy;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Slots\VersionConflict;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WP_Post;

/**
 * Registers `lwmeals_meal` (Meal) and `lwmeals_plan` (Meal plan) as WooCommerce product types and adds a data tab
 * for each: a meal's allergens, diet labels and the preferences it does not suit; a plan's rules. Both are saved
 * with the product (nonce and `lwmeals_manage_menus` checked), the plan rules through PlanRulesService.
 */
final class ProductTypes {

	public const NONCE_ACTION = 'lwmeals_product_fields';
	public const NONCE_FIELD  = 'lwmeals_product_nonce';

	/**
	 * Hooks the types and the editor.
	 */
	public static function register(): void {
		add_filter( 'product_type_selector', array( self::class, 'selector' ) );
		add_filter( 'woocommerce_product_class', array( self::class, 'product_class' ), 10, 2 );
		if ( is_admin() ) {
			add_filter( 'woocommerce_product_data_tabs', array( self::class, 'tabs' ) );
			add_action( 'woocommerce_product_data_panels', array( self::class, 'panels' ) );
			add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_meal' ) );
			add_action( 'woocommerce_process_product_meta_' . ProductMeta::TYPE_PLAN, array( self::class, 'save_plan' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'editor_script' ) );
		}
	}

	/**
	 * Adds the types to the product type select.
	 *
	 * @param array<string, string> $types Type => label.
	 * @return array<string, string>
	 */
	public static function selector( $types ): array {
		$types                           = (array) $types;
		$types[ ProductMeta::TYPE_MEAL ] = __( 'Meal', 'logicweft-meals' );
		$types[ ProductMeta::TYPE_PLAN ] = __( 'Meal plan', 'logicweft-meals' );
		return $types;
	}

	/**
	 * The product class of each type.
	 *
	 * @param string $classname Class name.
	 * @param string $type      Product type.
	 */
	public static function product_class( $classname, $type ): string {
		return match ( (string) $type ) {
			ProductMeta::TYPE_MEAL => MealProduct::class,
			ProductMeta::TYPE_PLAN => PlanProduct::class,
			default                => (string) $classname,
		};
	}

	/**
	 * Adds the Meal and Meal plan tabs, and shows the inventory tab for both types.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function tabs( $tabs ): array {
		$tabs = (array) $tabs;
		if ( isset( $tabs['inventory']['class'] ) && is_array( $tabs['inventory']['class'] ) ) {
			$tabs['inventory']['class'][] = 'show_if_' . ProductMeta::TYPE_MEAL;
			$tabs['inventory']['class'][] = 'show_if_' . ProductMeta::TYPE_PLAN;
		}
		if ( ! current_user_can( Roles::CAP_MANAGE_MENUS ) ) {
			return $tabs;
		}
		$tabs['lwmeals_meal'] = array(
			'label'    => __( 'Meal', 'logicweft-meals' ),
			'target'   => 'lwmeals_meal_data',
			'class'    => array( 'show_if_' . ProductMeta::TYPE_MEAL ),
			'priority' => 15,
		);
		$tabs['lwmeals_plan'] = array(
			'label'    => __( 'Meal plan', 'logicweft-meals' ),
			'target'   => 'lwmeals_plan_data',
			'class'    => array( 'show_if_' . ProductMeta::TYPE_PLAN ),
			'priority' => 15,
		);
		return $tabs;
	}

	/**
	 * Shows the price and tax fields for both types (WooCommerce shows them for simple products only).
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public static function editor_script( $hook ): void {
		if ( ! in_array( (string) $hook, array( 'post.php', 'post-new.php' ), true ) || ! wp_script_is( 'wc-admin-product-meta-boxes', 'registered' ) ) {
			return;
		}
		$classes = 'show_if_' . ProductMeta::TYPE_MEAL . ' show_if_' . ProductMeta::TYPE_PLAN;
		wp_add_inline_script(
			'wc-admin-product-meta-boxes',
			'jQuery(function($){$("#general_product_data .options_group.pricing, #general_product_data ._tax_status_field").each(function(){$(this).closest(".options_group").addClass(' . wp_json_encode( $classes ) . ');});$("select#product-type").trigger("change");});'
		);
	}

	/**
	 * Prints both panels.
	 */
	public static function panels(): void {
		global $post;
		if ( ! current_user_can( Roles::CAP_MANAGE_MENUS ) || ! $post instanceof WP_Post ) {
			return;
		}
		$product = wc_get_product( $post->ID );
		$id      = $product instanceof WC_Product ? $product->get_id() : (int) $post->ID;
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		self::meal_panel( $product instanceof WC_Product ? $product : null );
		self::plan_panel( $id );
	}

	/**
	 * The Meal panel.
	 *
	 * @param WC_Product|null $product Product.
	 */
	private static function meal_panel( ?WC_Product $product ): void {
		$get = static fn( string $key ): array => null === $product ? array() : Values::keys( (string) $product->get_meta( $key ) );
		echo '<div id="lwmeals_meal_data" class="panel woocommerce_options_panel hidden"><div class="options_group">';
		echo '<p class="form-field">' . esc_html__( 'The price above is charged only when the meal is picked as a paid extra; included meals are part of the plan price.', 'logicweft-meals' ) . '</p>';
		self::checkboxes( 'lwmeals_allergens', __( 'Allergens', 'logicweft-meals' ), Allergens::labels(), $get( ProductMeta::ALLERGENS ) );
		self::checkboxes( 'lwmeals_diet_labels', __( 'Diet labels', 'logicweft-meals' ), DietLabels::labels(), $get( ProductMeta::DIET_LABELS ) );
		$preferences = Labels::preferences();
		if ( array() === $preferences ) {
			echo '<p class="form-field">' . esc_html__( 'Add food preferences under Meals → Settings → Kitchen to mark the dishes that do not suit them.', 'logicweft-meals' ) . '</p>';
		} else {
			self::checkboxes( 'lwmeals_unsuitable_for', __( 'Not suitable for', 'logicweft-meals' ), $preferences, $get( ProductMeta::UNSUITABLE_FOR ) );
			echo '<p class="form-field">' . esc_html__( 'Chef\'s choice never gives this dish to customers with these preferences, and the kitchen sees the flag.', 'logicweft-meals' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * The Meal plan panel.
	 *
	 * @param int $plan_id Product id.
	 */
	private static function plan_panel( int $plan_id ): void {
		$rules = ( new PlanRulesRepository() )->get( max( 1, $plan_id ) );
		echo '<div id="lwmeals_plan_data" class="panel woocommerce_options_panel hidden"><div class="options_group">';
		echo '<p class="form-field">' . esc_html__( 'The price above is the price of one cycle (a week or a month). Each cycle is paid through a normal WooCommerce order.', 'logicweft-meals' ) . '</p>';
		echo '<input type="hidden" name="lwmeals_plan_version" value="' . esc_attr( (string) $rules->version ) . '" />';
		woocommerce_wp_select(
			array(
				'id'      => 'lwmeals_plan_kind',
				'label'   => __( 'Kind', 'logicweft-meals' ),
				'options' => PlanKind::labels(),
				'value'   => $rules->kind->value,
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => 'lwmeals_plan_cycle_length',
				'label'   => __( 'Billing cycle', 'logicweft-meals' ),
				'options' => CycleLength::labels(),
				'value'   => $rules->cycle_length->value,
			)
		);
		self::number( 'lwmeals_plan_meals_per_delivery', __( 'Meals per delivery', 'logicweft-meals' ), $rules->meals_per_delivery, 1, 50 );
		self::checkboxes( 'lwmeals_plan_delivery_days', __( 'Delivery days', 'logicweft-meals' ), self::weekdays(), array_map( 'strval', $rules->delivery_days ) );
		echo '</div><div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'      => 'lwmeals_plan_cutoff_mode',
				'label'   => __( 'Cut-off', 'logicweft-meals' ),
				'options' => CutoffMode::labels(),
				'value'   => $rules->cutoff_mode->value,
			)
		);
		self::number( 'lwmeals_plan_cutoff_days', __( 'Days before', 'logicweft-meals' ), $rules->cutoff_days, 0, 14 );
		woocommerce_wp_text_input(
			array(
				'id'          => 'lwmeals_plan_cutoff_time',
				'label'       => __( 'At (local time)', 'logicweft-meals' ),
				'type'        => 'time',
				'value'       => $rules->cutoff_time,
				'desc_tip'    => true,
				'description' => __( 'Once a week: this many days before the week\'s first delivery. Before each delivery: before each one.', 'logicweft-meals' ),
			)
		);
		echo '</div><div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'      => 'lwmeals_plan_default_rule',
				'label'   => __( 'Meals not picked by the cut-off', 'logicweft-meals' ),
				'options' => DefaultRule::labels(),
				'value'   => $rules->default_rule->value,
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => 'lwmeals_plan_skip_policy',
				'label'   => __( 'A skipped delivery', 'logicweft-meals' ),
				'options' => SkipPolicy::labels(),
				'value'   => $rules->skip_policy->value,
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => 'lwmeals_plan_delivery_value',
				'label'       => __( 'Value of one delivery', 'logicweft-meals' ),
				'data_type'   => 'price',
				'value'       => (string) ( $rules->delivery_value ?? '' ),
				'desc_tip'    => true,
				'description' => __( 'What a skipped delivery is worth. Leave empty to use the cycle price divided by its deliveries.', 'logicweft-meals' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => 'lwmeals_plan_extras',
				'label'       => __( 'Extras', 'logicweft-meals' ),
				'description' => __( 'Customers can add paid extras from the menu.', 'logicweft-meals' ),
				'value'       => $rules->extras ? 'yes' : 'no',
				'cbvalue'     => 'yes',
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => 'lwmeals_plan_active',
				'label'       => __( 'Open to new customers', 'logicweft-meals' ),
				'description' => __( 'Untick to stop new subscriptions; current subscribers keep the plan.', 'logicweft-meals' ),
				'value'       => $rules->active ? 'yes' : 'no',
				'cbvalue'     => 'yes',
			)
		);
		echo '</div></div>';
	}

	/**
	 * Saves a meal's allergens, diet labels and unsuitable preferences on the product object before it is saved.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save_meal( $product ): void {
		if ( ! $product instanceof MealProduct || ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}
		if ( false === wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) || ! current_user_can( Roles::CAP_MANAGE_MENUS ) ) {
			return;
		}
		$allergens   = isset( $_POST['lwmeals_allergens'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['lwmeals_allergens'] ) ) : array();
		$diet        = isset( $_POST['lwmeals_diet_labels'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['lwmeals_diet_labels'] ) ) : array();
		$preferences = isset( $_POST['lwmeals_unsuitable_for'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['lwmeals_unsuitable_for'] ) ) : array();
		$product->update_meta_data( ProductMeta::ALLERGENS, implode( ',', Labels::known( $allergens, Allergens::labels() ) ) );
		$product->update_meta_data( ProductMeta::DIET_LABELS, implode( ',', Labels::known( $diet, DietLabels::labels() ) ) );
		$product->update_meta_data( ProductMeta::UNSUITABLE_FOR, implode( ',', Labels::known( $preferences, Labels::preferences() ) ) );
	}

	/**
	 * Saves a plan's rules after the product was saved.
	 *
	 * @param int $post_id Product id.
	 */
	public static function save_plan( $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || false === wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) || ! current_user_can( Roles::CAP_MANAGE_MENUS ) ) {
			return;
		}
		$values  = array(
			'kind'               => isset( $_POST['lwmeals_plan_kind'] ) ? sanitize_key( wp_unslash( $_POST['lwmeals_plan_kind'] ) ) : null,
			'cycle_length'       => isset( $_POST['lwmeals_plan_cycle_length'] ) ? sanitize_key( wp_unslash( $_POST['lwmeals_plan_cycle_length'] ) ) : null,
			'meals_per_delivery' => isset( $_POST['lwmeals_plan_meals_per_delivery'] ) ? sanitize_text_field( wp_unslash( $_POST['lwmeals_plan_meals_per_delivery'] ) ) : null,
			'delivery_days'      => isset( $_POST['lwmeals_plan_delivery_days'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lwmeals_plan_delivery_days'] ) ) : array(),
			'cutoff_mode'        => isset( $_POST['lwmeals_plan_cutoff_mode'] ) ? sanitize_key( wp_unslash( $_POST['lwmeals_plan_cutoff_mode'] ) ) : null,
			'cutoff_days'        => isset( $_POST['lwmeals_plan_cutoff_days'] ) ? sanitize_text_field( wp_unslash( $_POST['lwmeals_plan_cutoff_days'] ) ) : null,
			'cutoff_time'        => isset( $_POST['lwmeals_plan_cutoff_time'] ) ? sanitize_text_field( wp_unslash( $_POST['lwmeals_plan_cutoff_time'] ) ) : null,
			'default_rule'       => isset( $_POST['lwmeals_plan_default_rule'] ) ? sanitize_key( wp_unslash( $_POST['lwmeals_plan_default_rule'] ) ) : null,
			'skip_policy'        => isset( $_POST['lwmeals_plan_skip_policy'] ) ? sanitize_key( wp_unslash( $_POST['lwmeals_plan_skip_policy'] ) ) : null,
			'delivery_value'     => isset( $_POST['lwmeals_plan_delivery_value'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['lwmeals_plan_delivery_value'] ) ) ) : '',
			'extras'             => isset( $_POST['lwmeals_plan_extras'] ),
			'active'             => isset( $_POST['lwmeals_plan_active'] ),
		);
		$version = isset( $_POST['lwmeals_plan_version'] ) ? absint( wp_unslash( $_POST['lwmeals_plan_version'] ) ) : 0;
		$result  = ( new PlanRulesService() )->save( (int) $post_id, $values, $version );
		if ( $result instanceof VersionConflict ) {
			WC_Admin_Meta_Boxes::add_error( __( 'Meal plan: someone else changed these rules. Reload the page to see their version.', 'logicweft-meals' ) );
		} elseif ( is_array( $result ) ) {
			$labels = PlanRulesService::field_labels();
			foreach ( array_keys( $result ) as $field ) {
				/* translators: %s: field name */
				WC_Admin_Meta_Boxes::add_error( sprintf( __( 'Meal plan: check "%s". The rules were not saved.', 'logicweft-meals' ), $labels[ $field ] ?? $field ) );
			}
		}
	}

	/**
	 * Weekday names, ISO number => name, from the site's week start.
	 *
	 * @return array<int, string>
	 */
	public static function weekdays(): array {
		global $wp_locale;
		$out   = array();
		$start = (int) Settings::get( Settings::WEEK_STARTS_ON );
		for ( $i = 0; $i < 7; $i++ ) {
			$iso         = ( ( max( 1, $start ) - 1 + $i ) % 7 ) + 1;
			$out[ $iso ] = (string) $wp_locale->get_weekday( $iso % 7 );
		}
		return $out;
	}

	/**
	 * A checkbox group.
	 *
	 * @param string                    $name     Field name.
	 * @param string                    $label    Legend.
	 * @param array<int|string, string> $options  Value => label.
	 * @param string[]                  $selected Checked values.
	 */
	private static function checkboxes( string $name, string $label, array $options, array $selected ): void {
		printf( '<fieldset class="form-field %s_field"><legend>%s</legend><ul class="wc-radios">', esc_attr( $name ), esc_html( $label ) );
		foreach ( $options as $value => $option_label ) {
			printf(
				'<li><label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label></li>',
				esc_attr( $name ),
				esc_attr( (string) $value ),
				checked( in_array( (string) $value, $selected, true ), true, false ),
				esc_html( $option_label )
			);
		}
		echo '</ul></fieldset>';
	}

	/**
	 * A number input.
	 *
	 * @param string $id    Field id.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 */
	private static function number( string $id, string $label, int $value, int $min, int $max ): void {
		woocommerce_wp_text_input(
			array(
				'id'                => $id,
				'label'             => $label,
				'type'              => 'number',
				'value'             => (string) $value,
				'custom_attributes' => array(
					'min'  => (string) $min,
					'max'  => (string) $max,
					'step' => '1',
				),
			)
		);
	}
}
