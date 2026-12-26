<?php
/** Fictional demo catalogue and subscribers for WordPress Playground. */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';

wp_mkdir_p( WPMU_PLUGIN_DIR );
copy( __DIR__ . '/demo-mail-log.php', WPMU_PLUGIN_DIR . '/wbis-demo-mail-log.php' );

update_option( 'blogname', 'Demo Goods' );
update_option( 'woocommerce_coming_soon', 'no' );
delete_transient( '_wc_activation_redirect' );

$wbis_image = static function ( string $file ): int {
	$upload = wp_upload_bits( $file, null, (string) file_get_contents( __DIR__ . '/' . $file ) );
	$id     = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => $file,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return $id;
};

$kettle = new WC_Product_Simple();
$kettle->set_name( 'Ceramic Pour-Over Kettle' );
$kettle->set_slug( 'ceramic-pour-over-kettle' );
$kettle->set_regular_price( '48' );
$kettle->set_short_description( 'Hand-glazed 1 L kettle with a narrow spout. Demo product.' );
$kettle->set_stock_status( 'outofstock' );
$kettle->set_image_id( $wbis_image( 'kettle.png' ) );
$kettle->save();

$apron     = new WC_Product_Variable();
$attribute = new WC_Product_Attribute();
$attribute->set_name( 'Colour' );
$attribute->set_options( array( 'Natural', 'Indigo' ) );
$attribute->set_visible( true );
$attribute->set_variation( true );
$apron->set_name( 'Linen Apron' );
$apron->set_slug( 'linen-apron' );
$apron->set_attributes( array( $attribute ) );
$apron->save();
foreach ( array(
	'Natural' => 'instock',
	'Indigo'  => 'outofstock',
) as $colour => $stock ) {
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $apron->get_id() );
	$variation->set_attributes( array( 'colour' => $colour ) );
	$variation->set_regular_price( '32' );
	$variation->set_stock_status( $stock );
	$variation->save();
}

global $wpdb;
\WooBackInStock\Repository::install();
$repository = new \WooBackInStock\Repository();
foreach ( array(
	'alex@example.com'   => 'active',
	'sam@example.com'    => 'active',
	'riley@example.com'  => 'pending',
	'jordan@example.com' => 'unsubscribed',
) as $email => $status ) {
	$repository->insert( $kettle->get_id(), 0, $email, $status );
}
