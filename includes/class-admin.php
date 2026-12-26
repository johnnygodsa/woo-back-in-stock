<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

class Admin {
	private const CAPABILITY = 'manage_woocommerce';

	private Repository $repository;
	private Settings $settings;

	public function __construct( Repository $repository, Settings $settings ) {
		$this->repository = $repository;
		$this->settings   = $settings;

		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_wbis_export', array( $this, 'export' ) );
		add_filter( 'option_page_capability_' . Settings::OPTION, array( $this, 'capability' ) );
	}

	public function capability(): string {
		return self::CAPABILITY;
	}

	public function menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Back in stock', 'woo-back-in-stock' ),
			__( 'Back in stock', 'woo-back-in-stock' ),
			self::CAPABILITY,
			'wbis',
			array( $this, 'render' )
		);
		add_action( 'load-' . $hook, array( $this, 'handle_delete' ) );
	}

	public function register_settings(): void {
		register_setting( Settings::OPTION, Settings::OPTION, array( 'sanitize_callback' => array( $this->settings, 'sanitize' ) ) );
	}

	/** Row and bulk deletion, processed before any output. */
	public function handle_delete(): void {
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) );
		if ( '-1' === $action ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ?? '' ) );
		}
		if ( 'delete' !== $action ) {
			return;
		}
		$this->authorize();

		if ( isset( $_REQUEST['subscription'] ) && is_array( $_REQUEST['subscription'] ) ) {
			check_admin_referer( 'bulk-subscriptions' );
			$ids = array_map( 'absint', wp_unslash( $_REQUEST['subscription'] ) );
		} else {
			$ids = array( absint( $_REQUEST['subscription_id'] ?? 0 ) );
			check_admin_referer( 'wbis_delete_' . $ids[0] );
		}
		$deleted = $this->repository->delete( $ids );
		wp_safe_redirect( add_query_arg( 'deleted', $deleted, admin_url( 'admin.php?page=wbis' ) ) );
		exit;
	}

	public function export(): void {
		$this->authorize();
		check_admin_referer( 'wbis_export' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="back-in-stock.csv"' );
		echo $this->csv( $this->filters() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public function csv( array $filters ): string {
		$out = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'email', 'product_id', 'variation_id', 'product', 'status', 'created_utc', 'notified_utc' ), ',', '"', '\\' );
		$offset = 0;
		do {
			$rows    = $this->repository->search( $filters, 500, $offset );
			$fetched = count( $rows );
			foreach ( $rows as $row ) {
				$product = wc_get_product( $row->variation_id ? $row->variation_id : $row->product_id );
				$cells   = array(
					$row->email,
					$row->product_id,
					$row->variation_id,
					$product ? $product->get_name() : '',
					$row->status,
					$row->created_at,
					(string) $row->notified_at,
				);
				fputcsv( $out, array_map( array( $this, 'safe_cell' ), $cells ), ',', '"', '\\' );
			}
			$offset += 500;
		} while ( 500 === $fetched );

		rewind( $out );
		$csv = stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return (string) $csv;
	}

	/** Stops spreadsheet apps from running a cell as a formula. */
	public function safe_cell( string $value ): string {
		return preg_match( '/^[=+\-@\t\r\n]/', $value ) ? "'" . $value : $value;
	}

	/** Current list filters, shared by the table and the export. */
	public function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status  = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );
		$filters = array(
			'status'     => in_array( $status, Repository::STATUSES, true ) ? $status : '',
			'product_id' => absint( $_GET['product_id'] ?? 0 ),
			'search'     => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
		);
		// phpcs:enable
		return $filters;
	}

	public function render(): void {
		$this->authorize();
		$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			''         => __( 'Subscriptions', 'woo-back-in-stock' ),
			'settings' => __( 'Settings', 'woo-back-in-stock' ),
		);

		echo '<div class="wrap"><h1>' . esc_html__( 'Back in stock', 'woo-back-in-stock' ) . '</h1><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a class="nav-tab%s" href="%s">%s</a>',
				$key === $tab ? ' nav-tab-active' : '',
				esc_url( add_query_arg( 'tab', $key ? $key : false, admin_url( 'admin.php?page=wbis' ) ) ),
				esc_html( $label )
			);
		}
		echo '</nav>';
		if ( 'settings' === $tab ) {
			$this->render_settings();
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	private function render_list(): void {
		require_once __DIR__ . '/class-list-table.php';
		$filters = $this->filters();
		$table   = new List_Table( $this->repository, $filters );
		$table->prepare_items();
		$export = add_query_arg( array_filter( array_merge( array( 'action' => 'wbis_export' ), $filters, array( 's' => $filters['search'] ) ) ), admin_url( 'admin-post.php' ) );

		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="wbis">';
		$table->search_box( __( 'Search email', 'woo-back-in-stock' ), 'wbis-search' );
		$table->display();
		echo '</form><p><a class="button button-primary" href="' . esc_url( wp_nonce_url( $export, 'wbis_export' ) ) . '">'
			. esc_html__( 'Export CSV', 'woo-back-in-stock' ) . '</a></p>';
	}

	private function render_settings(): void {
		echo '<form method="post" action="options.php">';
		settings_fields( Settings::OPTION );
		echo '<table class="form-table" role="presentation">';
		foreach ( $this->settings->fields() as $key => $field ) {
			$name  = Settings::OPTION . '[' . $key . ']';
			$value = $this->settings->get( $key );
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
			if ( 'checkbox' === $field['type'] ) {
				printf( '<input type="checkbox" id="%s" name="%s" value="1" %s>', esc_attr( $key ), esc_attr( $name ), checked( '1', $value, false ) );
			} elseif ( 'textarea' === $field['type'] ) {
				printf( '<textarea id="%s" name="%s" rows="4" class="large-text">%s</textarea>', esc_attr( $key ), esc_attr( $name ), esc_textarea( $value ) );
			} else {
				printf( '<input type="text" id="%s" name="%s" value="%s" class="large-text">', esc_attr( $key ), esc_attr( $name ), esc_attr( $value ) );
			}
			echo '</td></tr>';
		}
		echo '</table><p>' . esc_html__( 'Placeholders: {product_name}, {product_url}, {site_name}. Confirm and unsubscribe links are added automatically.', 'woo-back-in-stock' ) . '</p>';
		submit_button();
		echo '</form>';
	}

	private function authorize(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'woo-back-in-stock' ), '', array( 'response' => 403 ) );
		}
	}
}
