<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

/** Hooks into Tools > Export / Erase Personal Data. */
class Privacy {
	private const PER_PAGE = 100;

	private Repository $repository;

	public function __construct( Repository $repository ) {
		$this->repository = $repository;
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	public function register_exporter( array $exporters ): array {
		$exporters['woo-back-in-stock'] = array(
			'exporter_friendly_name' => __( 'Back in stock alerts', 'woo-back-in-stock' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	public function register_eraser( array $erasers ): array {
		$erasers['woo-back-in-stock'] = array(
			'eraser_friendly_name' => __( 'Back in stock alerts', 'woo-back-in-stock' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	public function export( string $email, int $page = 1 ): array {
		$rows = $this->repository->by_email( strtolower( $email ), self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$data = array();
		foreach ( $rows as $row ) {
			$fields = array(
				__( 'Email', 'woo-back-in-stock' )      => $row->email,
				__( 'Product ID', 'woo-back-in-stock' ) => $row->variation_id ? $row->variation_id : $row->product_id,
				__( 'Status', 'woo-back-in-stock' )     => $row->status,
				__( 'Requested (UTC)', 'woo-back-in-stock' ) => $row->created_at,
				__( 'Notified (UTC)', 'woo-back-in-stock' ) => (string) $row->notified_at,
			);
			$item   = array(
				'group_id'    => 'wbis',
				'group_label' => __( 'Back in stock alerts', 'woo-back-in-stock' ),
				'item_id'     => 'wbis-' . $row->id,
				'data'        => array(),
			);
			foreach ( $fields as $name => $value ) {
				$item['data'][] = compact( 'name', 'value' );
			}
			$data[] = $item;
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	public function erase( string $email ): array {
		// Always read the first page: erased rows drop out of the result.
		$rows    = $this->repository->by_email( strtolower( $email ), self::PER_PAGE );
		$removed = $this->repository->delete( wp_list_pluck( $rows, 'id' ) );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $rows ) < self::PER_PAGE,
		);
	}
}
