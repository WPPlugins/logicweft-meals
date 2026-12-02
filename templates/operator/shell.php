<?php
/**
 * The Operator App shell: wc-ops-core's operator-shell.php plus the `LwmealsOps` registry and the add-on bundles
 * enqueued on `lwmeals_operator_enqueue`. A standalone document with no theme output; every asset is registered with
 * WordPress and printed by its printers, and nothing is echoed unescaped. Only the manifest and apple-touch-icon links
 * are printed as tags (CLAUDE.md exception), escaped.
 *
 * @package LogicWeft\Meals
 *
 * @var array{lang: string, dir: string, strings: \LogicWeft\Meals\Vendor\WcOpsCore\Operator\ShellStrings, theme_color: string, manifest_url: string, icon_url: string, styles: list<string>, config_handle: string, entry: array{module: string, styles: list<string>, preload: list<string>, dev: bool}|null, root_id: string, body_class: string} $wc_ops_core_shell
 */

defined( 'ABSPATH' ) || exit;

$lwmeals_addons = \LogicWeft\Meals\Operator\Registry::enqueue();
?>
<!doctype html>
<html lang="<?php echo esc_attr( $wc_ops_core_shell['lang'] ); ?>" dir="<?php echo esc_attr( $wc_ops_core_shell['dir'] ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?php echo esc_attr( $wc_ops_core_shell['theme_color'] ); ?>">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $wc_ops_core_shell['strings']->title ); ?></title>
<link rel="manifest" href="<?php echo esc_url( $wc_ops_core_shell['manifest_url'] ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( $wc_ops_core_shell['icon_url'] ); ?>">
<?php
$lwmeals_styles = array_merge( $wc_ops_core_shell['styles'], $lwmeals_addons['styles'] );
if ( array() !== $lwmeals_styles ) {
	wp_print_styles( $lwmeals_styles );
}
wp_print_scripts( array_merge( array( $wc_ops_core_shell['config_handle'] ), $lwmeals_addons['scripts'] ) );
if ( null !== $wc_ops_core_shell['entry'] ) {
	wp_script_modules()->print_script_module_preloads();
	if ( $wc_ops_core_shell['entry']['dev'] ) {
		// Vite's React refresh preamble (development server only).
		wp_print_inline_script_tag(
			sprintf(
				'import RefreshRuntime from %s; RefreshRuntime.injectIntoGlobalHook(window); window.$RefreshReg$ = () => {}; window.$RefreshSig$ = () => (type) => type; window.__vite_plugin_react_preamble_installed__ = true;',
				wp_json_encode( esc_url_raw( dirname( $wc_ops_core_shell['entry']['module'], 2 ) . '/@react-refresh' ) )
			),
			array( 'type' => 'module' )
		);
	}
}
?>
</head>
<body class="<?php echo esc_attr( $wc_ops_core_shell['body_class'] ); ?>">
<div id="<?php echo esc_attr( $wc_ops_core_shell['root_id'] ); ?>"></div>
<?php if ( null === $wc_ops_core_shell['entry'] ) : ?>
<p><?php echo esc_html( $wc_ops_core_shell['strings']->not_built ); ?></p>
<?php else : ?>
<noscript><?php echo esc_html( $wc_ops_core_shell['strings']->needs_javascript ); ?></noscript>
	<?php wp_script_modules()->print_enqueued_script_modules(); ?>
<?php endif; ?>
</body>
</html>
