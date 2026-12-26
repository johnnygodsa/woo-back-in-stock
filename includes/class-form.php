<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

/** Product page form and its admin-ajax endpoint. */
class Form {
	private Subscriptions $subscriptions;
	private Settings $settings;

	public function __construct( Subscriptions $subscriptions, Settings $settings ) {
		$this->subscriptions = $subscriptions;
		$this->settings      = $settings;

		add_action( 'woocommerce_single_product_summary', array( $this, 'render' ), 31 );
		add_action( 'wp_ajax_wbis_subscribe', array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_wbis_subscribe', array( $this, 'handle' ) );
	}

	public function render(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$options = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( $variation && 'publish' === $variation->get_status() && ! $variation->is_in_stock() ) {
					$options[ $child_id ] = wc_get_formatted_variation( $variation, true, false );
				}
			}
			if ( ! $options ) {
				return;
			}
		} elseif ( $product->is_in_stock() ) {
			return;
		}

		$this->enqueue( (bool) $options );
		?>
		<div class="wbis">
			<h3><?php echo esc_html( $this->settings->get( 'form_heading' ) ); ?></h3>
			<form method="post">
				<input type="hidden" name="action" value="wbis_subscribe">
				<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product->get_id() ); ?>">
				<?php wp_nonce_field( 'wbis_subscribe', 'wbis_nonce', false ); ?>
				<?php if ( $options ) : ?>
					<p class="wbis-option">
						<label for="wbis-variation"><?php esc_html_e( 'Option', 'woo-back-in-stock' ); ?></label>
						<select id="wbis-variation" name="variation_id">
							<?php foreach ( $options as $id => $label ) : ?>
								<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endif; ?>
				<p>
					<label for="wbis-email"><?php esc_html_e( 'Email address', 'woo-back-in-stock' ); ?></label>
					<input type="email" id="wbis-email" name="email" autocomplete="email" maxlength="150" required>
				</p>
				<p class="wbis-hp" aria-hidden="true">
					<label for="wbis-website">Website</label>
					<input type="text" id="wbis-website" name="wbis_website" tabindex="-1" autocomplete="off">
				</p>
				<p>
					<label><input type="checkbox" name="consent" value="1" required> <?php echo esc_html( $this->settings->get( 'consent_label' ) ); ?></label>
				</p>
				<button type="submit" class="button wp-element-button"><?php echo esc_html( $this->settings->get( 'button_label' ) ); ?></button>
				<p class="wbis-status" role="status"></p>
			</form>
		</div>
		<?php
	}

	public function handle(): void {
		if ( ! check_ajax_referer( 'wbis_subscribe', 'wbis_nonce', false ) ) {
			$this->fail( __( 'Your session expired. Please reload the page.', 'woo-back-in-stock' ), 403 );
		}
		$success = array( 'message' => $this->settings->get( 'success_message' ) );

		// Bots that fill the hidden field get the same answer as everyone else.
		if ( ! empty( $_POST['wbis_website'] ) ) {
			wp_send_json_success( $success );
		}
		if ( $this->rate_limited() ) {
			$this->fail( __( 'Too many requests. Please try again later.', 'woo-back-in-stock' ), 429 );
		}
		if ( empty( $_POST['consent'] ) ) {
			$this->fail( __( 'Please tick the consent box.', 'woo-back-in-stock' ) );
		}

		$result = $this->subscriptions->subscribe(
			absint( $_POST['product_id'] ?? 0 ),
			absint( $_POST['variation_id'] ?? 0 ),
			sanitize_email( wp_unslash( $_POST['email'] ?? '' ) )
		);
		if ( is_wp_error( $result ) ) {
			$this->fail( $result->get_error_message() );
		}
		wp_send_json_success( $success );
	}

	private function fail( string $message, int $status = 400 ): void {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/** Fixed ten-minute window per client address. */
	private function rate_limited(): bool {
		$ip   = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$key  = 'wbis_rl_' . md5( $ip . '|' . (int) ( time() / ( 10 * MINUTE_IN_SECONDS ) ) );
		$hits = (int) get_transient( $key ) + 1;
		set_transient( $key, $hits, 10 * MINUTE_IN_SECONDS );
		return $hits > (int) apply_filters( 'wbis_rate_limit', 5 );
	}

	private function enqueue( bool $variable ): void {
		$url = plugin_dir_url( WBIS_FILE ) . 'assets/';
		wp_enqueue_style( 'wbis-form', $url . 'form.css', array(), WBIS_VERSION );
		wp_enqueue_script( 'wbis-form', $url . 'form.js', $variable ? array( 'jquery' ) : array(), WBIS_VERSION, true );
		wp_localize_script(
			'wbis-form',
			'wbisForm',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'error'   => __( 'Something went wrong. Please try again.', 'woo-back-in-stock' ),
			)
		);
	}
}
