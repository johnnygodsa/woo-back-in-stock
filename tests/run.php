<?php
/** Integration tests; executed inside WordPress Playground by scripts/playground.mjs. */

require_once '/wordpress/wp-load.php';

use WooBackInStock\Plugin;
use WooBackInStock\Repository;

class WBIS_Stop extends Exception {}

$GLOBALS['wbis_mail']   = array();
$GLOBALS['wbis_report'] = array(
	'lines'  => array(),
	'failed' => 0,
	'passed' => 0,
);
$GLOBALS['wbis_send']   = true;

add_filter(
	'pre_wp_mail',
	static function ( $handled, $mail ) {
		$GLOBALS['wbis_mail'][] = $mail;
		return $GLOBALS['wbis_send'];
	},
	10,
	2
);
$stopper = static function () {
	return static function ( $message ) {
		throw new WBIS_Stop( is_string( $message ) ? $message : '' );
	};
};
add_filter( 'wp_die_handler', $stopper );
add_filter( 'wp_die_ajax_handler', $stopper );

function check( string $name, bool $ok ): void {
	++$GLOBALS['wbis_report'][ $ok ? 'passed' : 'failed' ];
	$GLOBALS['wbis_report']['lines'][] = ( $ok ? 'ok   ' : 'FAIL ' ) . $name;
}

function stops( callable $callback ): bool {
	ob_start();
	try {
		$callback();
		return false;
	} catch ( WBIS_Stop $e ) {
		return true;
	} finally {
		ob_end_clean();
	}
}

function ajax( array $post ): array {
	$_POST    = $post;
	$_REQUEST = $post;
	add_filter( 'wp_doing_ajax', '__return_true' );
	ob_start();
	try {
		Plugin::instance()->form->handle();
	} catch ( WBIS_Stop $e ) {
		unset( $e );
	}
	remove_filter( 'wp_doing_ajax', '__return_true' );
	return (array) json_decode( (string) ob_get_clean(), true );
}

function run_queue(): void {
	for ( $i = 0; $i < 5; $i++ ) {
		ActionScheduler_QueueRunner::instance()->run();
	}
}

function product( string $stock = 'outofstock' ): WC_Product {
	$product = new WC_Product_Simple();
	$product->set_name( 'Test product' );
	$product->set_stock_status( $stock );
	$product->save();
	return $product;
}

function restock( WC_Product $product, string $stock = 'instock' ): void {
	$product = wc_get_product( $product->get_id() );
	$product->set_stock_status( $stock );
	$product->save();
}

function link_args( string $action ): array {
	$mail = end( $GLOBALS['wbis_mail'] );
	preg_match( '#\S*wbis_action=' . $action . '\S*#', $mail['message'], $match );
	parse_str( (string) wp_parse_url( trim( $match[0] ?? '', '<>' ), PHP_URL_QUERY ), $query );
	return array( (int) ( $query['wbis_id'] ?? 0 ), (string) ( $query['wbis_token'] ?? '' ) );
}

function mails(): int {
	return count( $GLOBALS['wbis_mail'] );
}

try {
	global $wpdb;
	$plugin        = Plugin::instance();
	$repository    = $plugin->repository;
	$subscriptions = $plugin->subscriptions;
	$status        = static function ( int $product_id, string $email, int $variation_id = 0 ) use ( $repository ): string {
		$row = $repository->find_target( $product_id, $variation_id, $email );
		return $row ? $row->status : '';
	};

	$hpos = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables' );
	check( 'declares HPOS compatibility', in_array( 'woo-back-in-stock/woo-back-in-stock.php', $hpos['compatible'], true ) );

	// Subscribe.
	$kettle = product();
	$id     = $kettle->get_id();
	check( 'in-stock product is refused', is_wp_error( $subscriptions->subscribe( product( 'instock' )->get_id(), 0, 'a@example.com' ) ) );
	check( 'invalid email is refused', is_wp_error( $subscriptions->subscribe( $id, 0, 'nope' ) ) );
	check( 'subscribe succeeds', true === $subscriptions->subscribe( $id, 0, 'A@Example.com' ) );
	check( 'row is pending and one confirmation went out', 'pending' === $status( $id, 'a@example.com' ) && 1 === mails() );
	$subscriptions->subscribe( $id, 0, 'a@example.com' );
	check( 'duplicate adds no row and no second email', 1 === $repository->count( array( 'product_id' => $id ) ) && 1 === mails() );

	// Confirm.
	list( $row_id, $token ) = link_args( 'confirm' );
	check( 'tampered token is refused', ! $subscriptions->confirm( $row_id, $token . 'x' ) );
	$expired = $plugin->tokens->create( 'confirm', $repository->find( $row_id ), -10 );
	check( 'expired token is refused', ! $subscriptions->confirm( $row_id, $expired ) );
	check( 'confirm token cannot unsubscribe', ! $subscriptions->unsubscribe( $row_id, $token ) );
	check( 'valid token activates', $subscriptions->confirm( $row_id, $token ) && 'active' === $status( $id, 'a@example.com' ) );

	// Restock sends exactly once.
	$before = mails();
	restock( $kettle );
	check( 'restock only queues a job', mails() === $before && (bool) as_has_scheduled_action( 'wbis_send_batch' ) );
	run_queue();
	check( 'one back-in-stock email, row notified', mails() === $before + 1 && 'notified' === $status( $id, 'a@example.com' ) );
	list( $row_id, $unsubscribe ) = link_args( 'unsubscribe' );
	restock( $kettle, 'outofstock' );
	restock( $kettle );
	run_queue();
	$plugin->notifier->send_batch( $id, 0 );
	check( 'a second restock sends nothing', mails() === $before + 1 );

	// Unsubscribe.
	check( 'wrong unsubscribe token is refused', ! $subscriptions->unsubscribe( $row_id, '0.bad' ) );
	check( 'unsubscribe works', $subscriptions->unsubscribe( $row_id, $unsubscribe ) && 'unsubscribed' === $status( $id, 'a@example.com' ) );
	check( 'old confirm link cannot revive it', ! $subscriptions->confirm( $row_id, $plugin->tokens->create( 'confirm', $repository->find( $row_id ), 60 ) ) );

	// Batches, failures.
	update_option( 'wbis_settings', array( 'double_opt_in' => '' ) );
	add_filter(
		'wbis_batch_size',
		static function () {
			return 2;
		}
	);
	$lamp = product();
	foreach ( range( 1, 5 ) as $n ) {
		$subscriptions->subscribe( $lamp->get_id(), 0, "batch$n@example.com" );
	}
	$before = mails();
	check( 'single opt-in is active at once', 'active' === $status( $lamp->get_id(), 'batch1@example.com' ) );
	$GLOBALS['wbis_send'] = false;
	restock( $lamp );
	run_queue();
	check( 'failed sends stay active', 5 === $repository->count( array( 'product_id' => $lamp->get_id(), 'status' => 'active' ) ) );
	$GLOBALS['wbis_send'] = true;
	$before               = mails();
	restock( $lamp, 'outofstock' );
	restock( $lamp );
	run_queue();
	check( 'five subscribers across batches of two, once each', mails() === $before + 5 && 5 === $repository->count( array( 'product_id' => $lamp->get_id(), 'status' => 'notified' ) ) );

	// Variations.
	$parent = new WC_Product_Variable();
	$parent->set_name( 'Variable' );
	$parent->save();
	$children = array();
	foreach ( range( 0, 1 ) as $n ) {
		$child = new WC_Product_Variation();
		$child->set_parent_id( $parent->get_id() );
		$child->set_regular_price( '5' );
		$child->set_stock_status( 'outofstock' );
		$child->save();
		$children[] = $child;
	}
	check( 'variable product needs a variation', is_wp_error( $subscriptions->subscribe( $parent->get_id(), 0, 'v@example.com' ) ) );
	$subscriptions->subscribe( $parent->get_id(), $children[0]->get_id(), 'v@example.com' );
	$subscriptions->subscribe( $parent->get_id(), $children[1]->get_id(), 'w@example.com' );
	$before = mails();
	restock( $children[0] );
	run_queue();
	check( 'only the restocked variation is emailed', mails() === $before + 1 && 'active' === $status( $parent->get_id(), 'w@example.com', $children[1]->get_id() ) );

	// AJAX guards.
	$lock = product();
	$post = array(
		'wbis_nonce' => wp_create_nonce( 'wbis_subscribe' ),
		'product_id' => (string) $lock->get_id(),
		'email'      => 'form@example.com',
		'consent'    => '1',
	);
	check( 'bad nonce is refused', false === ajax( array_merge( $post, array( 'wbis_nonce' => 'bad' ) ) )['success'] );
	check( 'consent is required', false === ajax( array_merge( $post, array( 'consent' => '' ) ) )['success'] );
	check( 'honeypot stores nothing', true === ajax( array_merge( $post, array( 'wbis_website' => 'spam' ) ) )['success'] && 0 === $repository->count( array( 'product_id' => $lock->get_id() ) ) );
	check( 'form submission is stored', true === ajax( $post )['success'] && 'active' === $status( $lock->get_id(), 'form@example.com' ) );
	for ( $n = 0; $n < 6; $n++ ) {
		$response = ajax( $post );
	}
	check( 'rate limit kicks in', false === $response['success'] );

	// Admin access control.
	wp_set_current_user( wp_insert_user( array( 'user_login' => 'viewer', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) ) );
	$_REQUEST = array(
		'action'          => 'delete',
		'subscription_id' => $row_id,
		'_wpnonce'        => wp_create_nonce( 'wbis_delete_' . $row_id ),
	);
	check( 'non-manager cannot delete', stops( array( $plugin->admin, 'handle_delete' ) ) && null !== $repository->find( $row_id ) );
	check( 'non-manager cannot export', stops( array( $plugin->admin, 'export' ) ) );
	check( 'non-manager cannot view the list', stops( array( $plugin->admin, 'render' ) ) );
	wp_set_current_user( 1 );
	$_REQUEST = array( '_wpnonce' => 'bad' );
	check( 'export needs a valid nonce', stops( array( $plugin->admin, 'export' ) ) );

	// CSV and privacy.
	$repository->insert( $lock->get_id(), 0, '=cmd@example.com', 'active' );
	$csv = $plugin->admin->csv( array( 'product_id' => $lock->get_id() ) );
	check( 'CSV neutralises formulas', false !== strpos( $csv, "'=cmd@example.com" ) && false !== strpos( $csv, 'form@example.com' ) );
	check( 'CSV guard covers all prefixes', "'+1" === $plugin->admin->safe_cell( '+1' ) && "'-1" === $plugin->admin->safe_cell( '-1' ) && "'@a" === $plugin->admin->safe_cell( '@a' ) && 'a=b' === $plugin->admin->safe_cell( 'a=b' ) );
	$export = $plugin->privacy->export( 'v@example.com' );
	check( 'personal data export returns the row', 1 === count( $export['data'] ) && $export['done'] );
	$erased = $plugin->privacy->erase( 'v@example.com' );
	check( 'personal data erase removes it', $erased['items_removed'] && ! $repository->by_email( 'v@example.com', 10 ) );
	$clean = $plugin->settings->sanitize( array( 'button_label' => '<script>x</script>Go', 'unknown' => '1' ) );
	check( 'settings are sanitised', 'Go' === $clean['button_label'] && ! isset( $clean['unknown'] ) );

	// Uninstall, last because it drops the table.
	define( 'WP_UNINSTALL_PLUGIN', 'woo-back-in-stock/woo-back-in-stock.php' );
	$table  = Repository::table();
	$exists = static function () use ( $wpdb, $table ): bool {
		$wpdb->suppress_errors( true );
		$ok = null !== $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		$wpdb->suppress_errors( false );
		return $ok;
	};
	update_option( 'wbis_settings', array( 'keep_data' => '1' ) );
	include dirname( __DIR__ ) . '/uninstall.php';
	check( 'uninstall can keep data', $exists() );
	update_option( 'wbis_settings', array() );
	include dirname( __DIR__ ) . '/uninstall.php';
	check( 'uninstall removes data by default', ! $exists() );
} catch ( Throwable $e ) {
	check( 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(), false );
}

$report = $GLOBALS['wbis_report'];
file_put_contents(
	'/wbis-out/report.txt',
	sprintf( "PHP %s, WordPress %s, WooCommerce %s\n", PHP_VERSION, get_bloginfo( 'version' ), WC()->version )
	. implode( "\n", $report['lines'] )
	. sprintf( "\n%d failed, %d passed\n", $report['failed'], $report['passed'] )
);
