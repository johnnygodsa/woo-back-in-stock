<?php
/**
 * Plugin Name: Back in Stock Notifier for WooCommerce
 * Description: Lets shoppers ask for one email when an out-of-stock product or variation is available again.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * Author: johnnygodsa
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woo-back-in-stock
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WBIS_VERSION', '1.0.0' );
define( 'WBIS_FILE', __FILE__ );

require __DIR__ . '/includes/class-plugin.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \WooBackInStock\Repository::class, 'install' ) );
add_action( 'plugins_loaded', array( \WooBackInStock\Plugin::class, 'boot' ) );
