<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

class Settings {
	public const OPTION = 'wbis_settings';

	/** @return array<string, array{label: string, type: string, default: string}> */
	public function fields(): array {
		$text = static function ( string $label, string $fallback, string $type = 'text' ): array {
			return array(
				'label'   => $label,
				'type'    => $type,
				'default' => $fallback,
			);
		};

		return array(
			'double_opt_in'   => $text( __( 'Require email confirmation (double opt-in)', 'woo-back-in-stock' ), '1', 'checkbox' ),
			'form_heading'    => $text( __( 'Form heading', 'woo-back-in-stock' ), __( 'Email me when it is back', 'woo-back-in-stock' ) ),
			'button_label'    => $text( __( 'Button label', 'woo-back-in-stock' ), __( 'Notify me', 'woo-back-in-stock' ) ),
			'consent_label'   => $text( __( 'Consent checkbox label', 'woo-back-in-stock' ), __( 'I agree to receive one email about this product. I can unsubscribe at any time.', 'woo-back-in-stock' ) ),
			'success_message' => $text( __( 'Success message', 'woo-back-in-stock' ), __( 'Thanks! If a confirmation is needed, check your inbox.', 'woo-back-in-stock' ) ),
			'confirm_subject' => $text( __( 'Confirmation subject', 'woo-back-in-stock' ), __( 'Confirm your alert for {product_name}', 'woo-back-in-stock' ) ),
			'confirm_body'    => $text( __( 'Confirmation text', 'woo-back-in-stock' ), __( "You asked {site_name} to tell you when {product_name} is back in stock.\nPlease confirm with the link below. If this was not you, ignore this email.", 'woo-back-in-stock' ), 'textarea' ),
			'notify_subject'  => $text( __( 'Back-in-stock subject', 'woo-back-in-stock' ), __( '{product_name} is back in stock', 'woo-back-in-stock' ) ),
			'notify_body'     => $text( __( 'Back-in-stock text', 'woo-back-in-stock' ), __( "Good news: {product_name} is available again at {site_name}.\n{product_url}", 'woo-back-in-stock' ), 'textarea' ),
			'keep_data'       => $text( __( 'Keep subscriptions and settings when the plugin is deleted', 'woo-back-in-stock' ), '', 'checkbox' ),
		);
	}

	/** Empty text falls back to the translated default. */
	public function get( string $key ): string {
		$saved = (array) get_option( self::OPTION, array() );
		$field = $this->fields()[ $key ];

		if ( 'checkbox' === $field['type'] ) {
			return (string) ( $saved[ $key ] ?? $field['default'] );
		}
		return ! empty( $saved[ $key ] ) ? (string) $saved[ $key ] : $field['default'];
	}

	/** @param mixed $input Raw form values. */
	public function sanitize( $input ): array {
		$input = (array) $input;
		$clean = array();
		foreach ( $this->fields() as $key => $field ) {
			$value = (string) ( $input[ $key ] ?? '' );
			if ( 'checkbox' === $field['type'] ) {
				$clean[ $key ] = $value ? '1' : '';
			} else {
				$clean[ $key ] = 'textarea' === $field['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}
		}
		return $clean;
	}
}
