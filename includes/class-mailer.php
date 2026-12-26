<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

class Mailer {
	private Settings $settings;
	private Tokens $tokens;

	public function __construct( Settings $settings, Tokens $tokens ) {
		$this->settings = $settings;
		$this->tokens   = $tokens;
	}

	public function send_confirmation( object $row, \WC_Product $product ): bool {
		$link = $this->action_url( 'confirm', $row, 7 * DAY_IN_SECONDS );
		return $this->send( 'confirm', $row, $product, __( 'Confirm:', 'woo-back-in-stock' ) . ' ' . $link );
	}

	public function send_back_in_stock( object $row, \WC_Product $product ): bool {
		return $this->send( 'notify', $row, $product, '' );
	}

	public function action_url( string $action, object $row, int $ttl = 0 ): string {
		return add_query_arg(
			array(
				'wbis_action' => $action,
				'wbis_id'     => (int) $row->id,
				'wbis_token'  => $this->tokens->create( $action, $row, $ttl ),
			),
			home_url( '/' )
		);
	}

	private function send( string $template, object $row, \WC_Product $product, string $extra ): bool {
		$replace     = array(
			'{product_name}' => $this->plain( $product->get_name() ),
			'{product_url}'  => $product->get_permalink(),
			'{site_name}'    => $this->plain( get_bloginfo( 'name' ) ),
		);
		$unsubscribe = $this->action_url( 'unsubscribe', $row );
		$body        = array(
			strtr( $this->settings->get( $template . '_body' ), $replace ),
			$extra,
			__( 'Unsubscribe:', 'woo-back-in-stock' ) . ' ' . $unsubscribe,
		);

		return wp_mail(
			$row->email,
			strtr( $this->settings->get( $template . '_subject' ), $replace ),
			implode( "\n\n", array_filter( $body ) ),
			array( 'List-Unsubscribe: <' . $unsubscribe . '>' )
		);
	}

	private function plain( string $text ): string {
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
	}
}
