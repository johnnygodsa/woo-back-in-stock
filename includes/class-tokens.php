<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

/** Stateless HMAC tokens bound to an action, a row and its email. */
class Tokens {
	public function create( string $action, object $row, int $ttl = 0 ): string {
		$expires = $ttl ? time() + $ttl : 0;
		return $expires . '.' . $this->sign( $action, $row, $expires );
	}

	public function verify( string $action, object $row, string $token ): bool {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$expires = (int) $parts[0];
		if ( $expires && $expires < time() ) {
			return false;
		}
		return hash_equals( $this->sign( $action, $row, $expires ), $parts[1] );
	}

	private function sign( string $action, object $row, int $expires ): string {
		return hash_hmac( 'sha256', implode( '|', array( $action, $row->id, $row->email, $expires ) ), wp_salt( 'auth' ) );
	}
}
