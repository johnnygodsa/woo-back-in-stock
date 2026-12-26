<?php
/**
 * Plugin Name: Demo mail log (Playground only)
 * Description: Records outgoing mail instead of sending it. See Tools > Demo mail log.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'pre_wp_mail',
	static function ( $handled, array $mail ): bool {
		$log   = (array) get_option( 'wbis_demo_mail', array() );
		$log[] = array(
			'to'      => implode( ', ', (array) $mail['to'] ),
			'subject' => (string) $mail['subject'],
			'message' => (string) $mail['message'],
		);
		update_option( 'wbis_demo_mail', array_slice( $log, -50 ), false );
		return true;
	},
	10,
	2
);

add_action(
	'admin_menu',
	static function (): void {
		add_management_page(
			'Demo mail log',
			'Demo mail log',
			'manage_options',
			'wbis-demo-mail',
			static function (): void {
				echo '<div class="wrap"><h1>Demo mail log</h1><p>Nothing is really sent.</p>';
				foreach ( array_reverse( (array) get_option( 'wbis_demo_mail', array() ) ) as $mail ) {
					printf(
						'<div class="card"><p><strong>%s</strong><br>To: %s</p><p style="white-space:pre-wrap">%s</p></div>',
						esc_html( $mail['subject'] ),
						esc_html( $mail['to'] ),
						wp_kses_post( make_clickable( esc_html( $mail['message'] ) ) )
					);
				}
				echo '</div>';
			}
		);
	}
);
