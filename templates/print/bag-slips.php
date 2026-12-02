<?php
/**
 * Print view body: bag slips, two to a row, each with the box's QR code (a random token only).
 *
 * @package LogicWeft\Meals
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::slips().
 */

defined( 'ABSPATH' ) || exit;

$lwmeals_slips = is_array( $args['slips'] ?? null ) ? $args['slips'] : array();
?>
<?php if ( array() === $lwmeals_slips ) : ?>
	<p><?php esc_html_e( 'No boxes to print.', 'logicweft-meals' ); ?></p>
<?php endif; ?>
<div class="lwmeals-print-slips">
<?php foreach ( $lwmeals_slips as $lwmeals_slip ) : ?>
<section class="lwmeals-print-slip">
	<div>
		<p class="lwmeals-print-muted"><?php echo esc_html( (string) $args['business'] ); ?> · <?php echo esc_html( (string) $lwmeals_slip['date'] ); ?><?php echo '' !== (string) $lwmeals_slip['slot'] ? ' · ' . esc_html( (string) $lwmeals_slip['slot'] ) : ''; ?></p>
		<h2><?php echo esc_html( (string) $lwmeals_slip['name'] ); ?></h2>
		<p>
			<?php foreach ( (array) $lwmeals_slip['address'] as $lwmeals_line ) : ?>
				<?php echo esc_html( (string) $lwmeals_line ); ?><br>
			<?php endforeach; ?>
			<?php echo esc_html( (string) $lwmeals_slip['phone'] ); ?>
		</p>
		<?php if ( array() !== (array) $lwmeals_slip['preferences'] ) : ?>
			<p class="lwmeals-print-flags"><?php echo esc_html( implode( ' · ', (array) $lwmeals_slip['preferences'] ) ); ?></p>
		<?php endif; ?>
		<ul>
			<?php foreach ( (array) $lwmeals_slip['meals'] as $lwmeals_meal ) : ?>
				<li>
					<?php
					echo esc_html( sprintf( /* translators: 1: quantity, 2: dish name. */ __( '%1$d × %2$s', 'logicweft-meals' ), (int) $lwmeals_meal['qty'], (string) $lwmeals_meal['name'] ) );
					if ( ! empty( $lwmeals_meal['extra'] ) ) {
						echo ' (' . esc_html__( 'extra', 'logicweft-meals' ) . ')';
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( '' !== (string) $lwmeals_slip['cash'] ) : ?>
			<p><strong><?php echo esc_html( sprintf( /* translators: %s: amount to collect. */ __( 'Cash on delivery: collect %s', 'logicweft-meals' ), (string) $lwmeals_slip['cash'] ) ); ?></strong></p>
		<?php endif; ?>
	</div>
	<div><?php echo wp_kses( (string) $lwmeals_slip['qr'], \LogicWeft\Meals\Printing\PrintPage::SVG_TAGS ); ?></div>
</section>
<?php endforeach; ?>
</div>
