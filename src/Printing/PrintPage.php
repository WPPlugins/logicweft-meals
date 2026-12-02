<?php
/**
 * Print views: the prep sheet and bag slips.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Printing;

use LogicWeft\Meals\DayClose\DayCloseView;
use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Deliveries\DeliveryRepository;
use LogicWeft\Meals\Deliveries\SlipToken;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Operator\NoCache;
use LogicWeft\Meals\Printing\Qr\QrCode;
use LogicWeft\Meals\Production\ProductionView;

/**
 * `admin-post.php?action=lwmeals_print&kind=prep|slips` (WooCommerce lets every signed-in role reach admin-post.php):
 * a plain, printable page opened from the Operator App in a new tab, with a nonce and the capability of its kind
 * (prep sheet: `lwmeals_view_production`; bag slips: `lwmeals_pack`). It prints itself on load. Styles and the print
 * script are registered handles printed by WordPress; everything else is escaped in templates/print/. A bag slip's
 * QR code is drawn here from the delivery's token (SlipToken), never a name, address or order id.
 */
final class PrintPage {

	public const ACTION = 'lwmeals_print';

	public const HANDLE = 'lwmeals-print';

	/**
	 * Tags and attributes a QR code's SVG uses (for wp_kses when the template prints it).
	 */
	public const SVG_TAGS = array(
		'svg'  => array(
			'xmlns'           => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'shape-rendering' => true,
			'role'            => true,
			'aria-label'      => true,
		),
		'rect' => array(
			'width'  => true,
			'height' => true,
			'fill'   => true,
		),
		'path' => array(
			'd'    => true,
			'fill' => true,
		),
	);

	/**
	 * Hooks the action.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'serve' ) );
	}

	/**
	 * Prints the page and stops.
	 */
	public static function serve(): void {
		check_admin_referer( self::ACTION );
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$cap  = 'prep' === $kind ? Roles::CAP_VIEW_PRODUCTION : Roles::CAP_PACK;
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to print this.', 'logicweft-meals' ), '', array( 'response' => 403 ) );
		}
		$date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$week = isset( $_GET['week'] ) && '1' === sanitize_key( wp_unslash( $_GET['week'] ) );
		$slot = isset( $_GET['slot'] ) && '' !== $_GET['slot'] ? absint( wp_unslash( $_GET['slot'] ) ) : null;
		$ids  = isset( $_GET['ids'] ) ? array_values( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) ) : array();
		$date = Days::is_date( $date ) ? $date : Days::today();

		NoCache::send();
		self::assets();
		$page = 'prep' === $kind ? self::prep( $date, $week ) : self::slips( $date, $slot, $ids );
		load_template( dirname( __DIR__, 2 ) . '/templates/print/document.php', false, $page );
		exit;
	}

	/**
	 * Registers the print stylesheet and the print-on-load script.
	 */
	private static function assets(): void {
		wp_register_style( self::HANDLE, false, array(), LWMEALS_VERSION );
		wp_add_inline_style( self::HANDLE, self::css() );
		wp_register_script( self::HANDLE, false, array(), LWMEALS_VERSION, true );
		wp_add_inline_script( self::HANDLE, 'document.querySelectorAll("[data-lwmeals-print]").forEach(function(b){b.addEventListener("click",function(){window.print();});});window.addEventListener("load",function(){setTimeout(function(){window.print();},150);});' );
	}

	/**
	 * Print CSS.
	 */
	private static function css(): string {
		return 'body{font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px}'
			. 'h1{font-size:20px;margin:0 0 4px}h2{font-size:16px;margin:16px 0 4px}.lwmeals-print-muted{color:#555}'
			. 'table{border-collapse:collapse;width:100%;margin-top:8px}th,td{text-align:start;padding:6px 8px;border-bottom:1px solid #ccc;vertical-align:top}'
			. 'td.lwmeals-print-num,th.lwmeals-print-num{text-align:end;font-variant-numeric:tabular-nums}.lwmeals-print-box{width:18px}'
			. '.lwmeals-print-day{page-break-after:always;break-after:page}.lwmeals-print-day:last-child{page-break-after:auto;break-after:auto}'
			. '.lwmeals-print-slips{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}'
			. '.lwmeals-print-slip{border:1px dashed #999;padding:12px;display:grid;grid-template-columns:1fr auto;gap:8px;break-inside:avoid;page-break-inside:avoid}'
			. '.lwmeals-print-slip h2{margin:0}.lwmeals-print-slip ul{margin:4px 0;padding-inline-start:18px}.lwmeals-print-flags{font-weight:700}'
			. '.lwmeals-print-bar{margin-bottom:16px}.lwmeals-print-bar button{font:inherit;padding:10px 16px;min-height:44px}'
			. '@media print{.lwmeals-print-bar{display:none}body{margin:0}}';
	}

	/**
	 * The prep sheet: production totals for a day or its week.
	 *
	 * @param string $date Y-m-d.
	 * @param bool   $week The whole week.
	 * @return array<string, mixed>
	 */
	public static function prep( string $date, bool $week ): array {
		[ $from, $to ] = ProductionView::range( $date, $week );
		$data          = ProductionView::build( $from, $to );
		return array(
			'template' => 'prep-sheet.php',
			'title'    => __( 'Prep sheet', 'logicweft-meals' ),
			'range'    => $from === $to ? DayCloseView::date_text( $from ) : DayCloseView::date_text( $from ) . ' – ' . DayCloseView::date_text( $to ),
			'days'     => array_map(
				static fn( array $day ): array => $day + array( 'date_text' => DayCloseView::date_text( (string) $day['date'] ) ),
				array_values( array_filter( $data['days'], static fn( array $day ): bool => array() !== $day['dishes'] ) )
			),
			'business' => get_bloginfo( 'name' ),
		);
	}

	/**
	 * The bag slips: the deliveries asked for, else the slot's or day's boxes still to go.
	 *
	 * @param string   $date Y-m-d.
	 * @param int|null $slot Slot id, 0 for no slot, null for every slot.
	 * @param int[]    $ids  Delivery ids.
	 * @return array<string, mixed>
	 */
	public static function slips( string $date, ?int $slot, array $ids ): array {
		$rows  = array() === $ids
			? DeliveryRepository::for_date( $date, $slot, array( DeliveryState::SCHEDULED, DeliveryState::PACKED, DeliveryState::OUT, DeliveryState::FAILED ) )
			: DeliveryRepository::many( $ids );
		$slips = array();
		foreach ( Cards::cards( $rows ) as $index => $card ) {
			$row   = $rows[ $index ];
			$token = SlipToken::token( (int) $row['id'], (string) $row['created_at'] );
			DeliveryRepository::write_token_hash( (int) $row['id'], SlipToken::hash( $token ) );
			$slips[] = array(
				'name'        => (string) $card['customer']['name'],
				'phone'       => (string) $card['customer']['phone'],
				'date'        => DayCloseView::date_text( (string) $card['date'] ),
				'slot'        => null === $card['slot'] ? '' : (string) $card['slot']['label'],
				'address'     => (array) $card['address']['lines'],
				'meals'       => array_map(
					static fn( array $m ): array => array(
						'qty'   => (int) $m['qty'],
						'name'  => (string) $m['name'],
						'extra' => (bool) $m['extra'],
					),
					(array) $card['meals']
				),
				'preferences' => array_map( static fn( array $p ): string => (string) $p['label'], (array) $card['preferences'] ),
				'cash'        => null === $card['cash_due'] ? '' : (string) $card['cash_due']['formatted'],
				'qr'          => ( new QrCode( SlipToken::payload( $token ) ) )->svg( 3 ),
			);
		}
		return array(
			'template' => 'bag-slips.php',
			'title'    => __( 'Bag slips', 'logicweft-meals' ),
			'date'     => DayCloseView::date_text( $date ),
			'slips'    => $slips,
			'business' => get_bloginfo( 'name' ),
		);
	}
}
