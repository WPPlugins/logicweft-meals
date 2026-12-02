<?php
/**
 * A print view: a plain document around a prep sheet or bag slips (Printing\PrintPage).
 *
 * @package LogicWeft\Meals
 *
 * @var array<string, mixed> $args Page data; `template` names the body template.
 */

defined( 'ABSPATH' ) || exit;

$lwmeals_body = in_array( $args['template'] ?? '', array( 'prep-sheet.php', 'bag-slips.php' ), true ) ? (string) $args['template'] : 'bag-slips.php';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></title>
<?php wp_print_styles( array( \LogicWeft\Meals\Printing\PrintPage::HANDLE ) ); ?>
</head>
<body>
<div class="lwmeals-print-bar"><button type="button" data-lwmeals-print><?php esc_html_e( 'Print', 'logicweft-meals' ); ?></button></div>
<?php load_template( __DIR__ . '/' . $lwmeals_body, false, $args ); ?>
<?php wp_print_scripts( array( \LogicWeft\Meals\Printing\PrintPage::HANDLE ) ); ?>
</body>
</html>
