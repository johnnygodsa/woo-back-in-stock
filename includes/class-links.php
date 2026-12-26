<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

/**
 * Confirm and unsubscribe pages. A GET only shows a button, so mail scanners
 * that open links cannot change anything.
 */
class Links {
	private Subscriptions $subscriptions;

	public function __construct( Subscriptions $subscriptions ) {
		$this->subscriptions = $subscriptions;
		add_action( 'template_redirect', array( $this, 'handle' ) );
	}

	public function handle(): void {
		// The signed token is the authorisation here; visitors have no session.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( wp_unslash( $_GET['wbis_action'] ?? '' ) );
		if ( ! in_array( $action, array( 'confirm', 'unsubscribe' ), true ) ) {
			return;
		}
		$id    = absint( $_GET['wbis_id'] ?? 0 );
		$token = sanitize_text_field( wp_unslash( $_GET['wbis_token'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		nocache_headers();

		$confirm = 'confirm' === $action;
		$title   = $confirm ? __( 'Confirm your alert', 'woo-back-in-stock' ) : __( 'Unsubscribe', 'woo-back-in-stock' );
		if ( ! $this->subscriptions->verify( $action, $id, $token ) ) {
			$this->page( $title, esc_html__( 'This link is invalid or has expired.', 'woo-back-in-stock' ), 403 );
		}

		if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			$this->page( $title, '<form method="post"><button type="submit">' . esc_html( $title ) . '</button></form>' );
		}

		$done = $confirm ? $this->subscriptions->confirm( $id, $token ) : $this->subscriptions->unsubscribe( $id, $token );
		if ( ! $done ) {
			$this->page( $title, esc_html__( 'This link is no longer active.', 'woo-back-in-stock' ), 403 );
		}
		$this->page(
			$title,
			$confirm
				? esc_html__( 'Confirmed. We will email you once when it is back.', 'woo-back-in-stock' )
				: esc_html__( 'You are unsubscribed.', 'woo-back-in-stock' )
		);
	}

	/** @param string $html Already escaped. */
	private function page( string $title, string $html, int $status = 200 ): void {
		$home = '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'woo-back-in-stock' ) . '</a></p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		wp_die( '<h1>' . esc_html( $title ) . '</h1><p>' . $html . '</p>' . $home, esc_html( $title ), array( 'response' => (int) $status ) );
	}
}
