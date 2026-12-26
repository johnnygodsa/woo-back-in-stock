<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

class List_Table extends \WP_List_Table {
	private const PER_PAGE = 20;

	private Repository $repository;
	private array $filters;

	public function __construct( Repository $repository, array $filters ) {
		parent::__construct(
			array(
				'singular' => 'subscription',
				'plural'   => 'subscriptions',
			)
		);
		$this->repository = $repository;
		$this->filters    = $filters;
	}

	public function get_columns(): array {
		return array(
			'cb'          => '<input type="checkbox">',
			'email'       => __( 'Email', 'woo-back-in-stock' ),
			'product'     => __( 'Product', 'woo-back-in-stock' ),
			'status'      => __( 'Status', 'woo-back-in-stock' ),
			'created_at'  => __( 'Requested (UTC)', 'woo-back-in-stock' ),
			'notified_at' => __( 'Notified (UTC)', 'woo-back-in-stock' ),
		);
	}

	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'email' );
		$this->items           = $this->repository->search( $this->filters, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		$this->set_pagination_args(
			array(
				'total_items' => $this->repository->count( $this->filters ),
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	protected function get_bulk_actions(): array {
		return array( 'delete' => __( 'Delete', 'woo-back-in-stock' ) );
	}

	protected function get_views(): array {
		$views = array();
		foreach ( array_merge( array( '' ), Repository::STATUSES ) as $status ) {
			$views[ $status ? $status : 'all' ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', $status ? $status : false, admin_url( 'admin.php?page=wbis' ) ) ),
				$status === $this->filters['status'] ? ' class="current"' : '',
				esc_html( $status ? ucfirst( $status ) : __( 'All', 'woo-back-in-stock' ) ),
				$this->repository->count( array( 'status' => $status ) )
			);
		}
		return $views;
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		echo '<div class="alignleft actions"><input type="hidden" name="status" value="' . esc_attr( $this->filters['status'] ) . '">';
		echo '<select name="product_id"><option value="0">' . esc_html__( 'All products', 'woo-back-in-stock' ) . '</option>';
		foreach ( $this->repository->product_ids() as $id ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $id,
				selected( $this->filters['product_id'], $id, false ),
				esc_html( wp_strip_all_tags( get_the_title( $id ) ) )
			);
		}
		echo '</select>';
		submit_button( __( 'Filter', 'woo-back-in-stock' ), '', 'filter_action', false );
		echo '</div>';
	}

	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="subscription[]" value="%d">', (int) $item->id );
	}

	protected function column_email( $item ): string {
		$url = add_query_arg(
			array(
				'action'          => 'delete',
				'subscription_id' => (int) $item->id,
			),
			admin_url( 'admin.php?page=wbis' )
		);
		return esc_html( $item->email ) . $this->row_actions(
			array(
				'delete' => sprintf(
					'<a href="%s">%s</a>',
					esc_url( wp_nonce_url( $url, 'wbis_delete_' . (int) $item->id ) ),
					esc_html__( 'Delete', 'woo-back-in-stock' )
				),
			)
		);
	}

	protected function column_product( $item ): string {
		$product = wc_get_product( $item->variation_id ? $item->variation_id : $item->product_id );
		$name    = $product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $item->product_id;
		return sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( (int) $item->product_id ) ), esc_html( $name ) );
	}

	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item->$column_name ?? '' ) );
	}
}
