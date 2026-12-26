<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

/** Turns stock changes into batched Action Scheduler jobs. */
class Notifier {
	public const HOOK  = 'wbis_send_batch';
	public const GROUP = 'wbis';

	private Repository $repository;
	private Mailer $mailer;

	public function __construct( Repository $repository, Mailer $mailer ) {
		$this->repository = $repository;
		$this->mailer     = $mailer;

		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_stock_status' ), 10, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_stock_status' ), 10, 3 );
		add_action( 'wbis_subscription_activated', array( $this, 'on_activated' ), 10, 2 );
		add_action( self::HOOK, array( $this, 'send_batch' ), 10, 3 );
	}

	public function on_stock_status( int $id, string $status, \WC_Product $product ): void {
		if ( 'outofstock' === $status ) {
			return;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			if ( in_array( $id, $this->repository->waiting_variations( $parent_id ), true ) ) {
				$this->schedule( $parent_id, $id );
			}
			return;
		}
		// A parent-level change can restock variations that share its stock.
		foreach ( $this->repository->waiting_variations( $id ) as $variation_id ) {
			$this->schedule( $id, $variation_id );
		}
	}

	/** Covers a shopper who confirms after the product has already returned. */
	public function on_activated( int $product_id, int $variation_id ): void {
		if ( $this->available( $product_id, $variation_id ) ) {
			$this->schedule( $product_id, $variation_id );
		}
	}

	public function send_batch( int $product_id, int $variation_id, int $after_id = 0 ): void {
		$product = $this->available( $product_id, $variation_id );
		if ( ! $product ) {
			return;
		}

		$size = max( 1, (int) apply_filters( 'wbis_batch_size', 50 ) );
		$rows = $this->repository->active_batch( $product_id, $variation_id, $after_id, $size );
		foreach ( $rows as $row ) {
			if ( ! $this->repository->claim( (int) $row->id ) ) {
				continue;
			}
			// A failed send stays active and is retried at the next restock.
			$sent = $this->mailer->send_back_in_stock( $row, $product );
			$this->repository->set_status( (int) $row->id, $sent ? 'notified' : 'active' );
		}

		if ( count( $rows ) === $size ) {
			$this->schedule( $product_id, $variation_id, (int) end( $rows )->id );
		}
	}

	private function schedule( int $product_id, int $variation_id, int $after_id = 0 ): void {
		$args = array( $product_id, $variation_id, $after_id );
		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		}
	}

	private function available( int $product_id, int $variation_id ): ?\WC_Product {
		$parent  = wc_get_product( $product_id );
		$product = $variation_id ? wc_get_product( $variation_id ) : $parent;
		$ok      = $parent && $product
			&& 'publish' === $parent->get_status()
			&& 'publish' === $product->get_status()
			&& $product->is_in_stock();
		return $ok ? $product : null;
	}
}
