<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

class Subscriptions {
	/** Minimum gap before a pending address gets another confirmation email. */
	private const RESEND_AFTER = 10 * MINUTE_IN_SECONDS;

	private Repository $repository;
	private Settings $settings;
	private Tokens $tokens;
	private Mailer $mailer;

	public function __construct( Repository $repository, Settings $settings, Tokens $tokens, Mailer $mailer ) {
		$this->repository = $repository;
		$this->settings   = $settings;
		$this->tokens     = $tokens;
		$this->mailer     = $mailer;
	}

	/**
	 * Success never says whether the address was already on the list.
	 *
	 * @return true|\WP_Error
	 */
	public function subscribe( int $product_id, int $variation_id, string $email ) {
		$email = strtolower( sanitize_email( $email ) );
		if ( ! is_email( $email ) || strlen( $email ) > 150 ) {
			return new \WP_Error( 'wbis_email', __( 'Please enter a valid email address.', 'woo-back-in-stock' ) );
		}

		$product = $this->target( $product_id, $variation_id );
		if ( ! $product ) {
			return new \WP_Error( 'wbis_product', __( 'Please choose an out-of-stock product option.', 'woo-back-in-stock' ) );
		}

		$double = (bool) $this->settings->get( 'double_opt_in' );
		$status = $double ? 'pending' : 'active';
		$row    = $this->repository->find_target( $product_id, $variation_id, $email );

		if ( ! $row ) {
			$id  = $this->repository->insert( $product_id, $variation_id, $email, $status );
			$row = $id ? $this->repository->find( $id ) : null;
		} elseif ( in_array( $row->status, array( 'notified', 'unsubscribed' ), true ) || ( 'pending' === $row->status && ! $double ) ) {
			$this->repository->set_status( (int) $row->id, $status );
		} elseif ( 'pending' === $row->status && strtotime( $row->updated_at . ' UTC' ) < time() - self::RESEND_AFTER ) {
			$this->repository->set_status( (int) $row->id, 'pending' );
		} else {
			$row = null;
		}

		if ( $row && $double ) {
			$this->mailer->send_confirmation( $row, $product );
		}
		return true;
	}

	public function verify( string $action, int $id, string $token ): ?object {
		$row = $this->repository->find( $id );
		return $row && $this->tokens->verify( $action, $row, $token ) ? $row : null;
	}

	public function confirm( int $id, string $token ): bool {
		$row = $this->verify( 'confirm', $id, $token );
		if ( ! $row || 'unsubscribed' === $row->status ) {
			return false;
		}
		if ( 'pending' === $row->status ) {
			$this->repository->set_status( $id, 'active' );
			do_action( 'wbis_subscription_activated', (int) $row->product_id, (int) $row->variation_id );
		}
		return true;
	}

	public function unsubscribe( int $id, string $token ): bool {
		if ( ! $this->verify( 'unsubscribe', $id, $token ) ) {
			return false;
		}
		$this->repository->set_status( $id, 'unsubscribed' );
		return true;
	}

	/** The published, out-of-stock product a shopper may wait for. */
	private function target( int $product_id, int $variation_id ): ?\WC_Product {
		$parent = wc_get_product( $product_id );
		if ( ! $parent || 'publish' !== $parent->get_status() || post_password_required( $product_id ) ) {
			return null;
		}
		if ( ! $parent->is_type( 'variable' ) ) {
			return 0 === $variation_id && ! $parent->is_in_stock() ? $parent : null;
		}
		$variation = wc_get_product( $variation_id );
		$valid     = $variation
			&& $variation->get_parent_id() === $product_id
			&& 'publish' === $variation->get_status()
			&& ! $variation->is_in_stock();
		return $valid ? $variation : null;
	}
}
