<?php
/**
 * Print view body: the kitchen's prep sheet, one page per day.
 *
 * @package LogicWeft\Meals
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::prep().
 */

defined( 'ABSPATH' ) || exit;

$lwmeals_days = is_array( $args['days'] ?? null ) ? $args['days'] : array();
?>
<p class="lwmeals-print-muted"><?php echo esc_html( (string) $args['business'] ); ?></p>
<h1><?php echo esc_html( sprintf( /* translators: %s: a date or a range of dates. */ __( 'Prep sheet: %s', 'logicweft-meals' ), (string) $args['range'] ) ); ?></h1>
<?php if ( array() === $lwmeals_days ) : ?>
	<p><?php esc_html_e( 'Nothing to cook for these days.', 'logicweft-meals' ); ?></p>
<?php endif; ?>
<?php foreach ( $lwmeals_days as $lwmeals_day ) : ?>
<section class="lwmeals-print-day">
	<h2>
		<?php echo esc_html( (string) $lwmeals_day['date_text'] ); ?>
		· <?php echo esc_html( sprintf( /* translators: %d: number of meals. */ __( 'Meals: %d', 'logicweft-meals' ), (int) $lwmeals_day['total'] ) ); ?>
		<?php if ( ! empty( $lwmeals_day['frozen'] ) ) : ?>
			· <?php esc_html_e( 'Totals frozen at the cut-off', 'logicweft-meals' ); ?>
		<?php endif; ?>
	</h2>
	<table>
		<thead><tr>
			<th class="lwmeals-print-box"></th>
			<th class="lwmeals-print-num"><?php esc_html_e( 'Qty', 'logicweft-meals' ); ?></th>
			<th><?php esc_html_e( 'Dish', 'logicweft-meals' ); ?></th>
			<th><?php esc_html_e( 'Of which', 'logicweft-meals' ); ?></th>
			<th class="lwmeals-print-num"><?php esc_html_e( 'Since the cut-off', 'logicweft-meals' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( (array) $lwmeals_day['dishes'] as $lwmeals_dish ) : ?>
			<tr>
				<td class="lwmeals-print-box">☐</td>
				<td class="lwmeals-print-num"><?php echo esc_html( (string) $lwmeals_dish['qty'] ); ?></td>
				<td><?php echo esc_html( (string) $lwmeals_dish['name'] ); ?></td>
				<td>
					<?php
					$lwmeals_split = array_map(
						static fn( array $p ): string => sprintf( /* translators: 1: number of boxes, 2: food preference, e.g. "No nuts". */ __( '%1$d %2$s', 'logicweft-meals' ), (int) $p['qty'], (string) $p['label'] ),
						(array) $lwmeals_dish['by_preference']
					);
					echo esc_html( implode( ', ', $lwmeals_split ) );
					?>
				</td>
				<td class="lwmeals-print-num">
					<?php
					$lwmeals_adjust = (int) $lwmeals_dish['adjustment'];
					echo esc_html( null === $lwmeals_dish['frozen_qty'] ? '' : ( $lwmeals_adjust > 0 ? '+' . $lwmeals_adjust : (string) $lwmeals_adjust ) );
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</section>
<?php endforeach; ?>
