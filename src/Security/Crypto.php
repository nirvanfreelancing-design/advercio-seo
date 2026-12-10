<?php
/**
 * Authenticated encryption for secrets stored in the database.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Security;

/**
 * Encrypts with libsodium secretbox (XSalsa20-Poly1305). WordPress ships sodium_compat,
 * so this works on every supported PHP version.
 *
 * The key comes from the ADVERCIO_SEO_ENCRYPTION_KEY constant when defined, otherwise
 * from the site's AUTH salts. Changing the key or the salts makes stored secrets
 * unreadable: the integration then asks to reconnect.
 */
class Crypto {

	const PREFIX = 'aseo1:';

	/**
	 * Derive the 32-byte key.
	 *
	 * @param string|null $secret Key material (null = site key).
	 * @return string
	 */
	public static function key( $secret = null ) {
		if ( null === $secret ) {
			if ( defined( 'ADVERCIO_SEO_ENCRYPTION_KEY' ) && '' !== (string) constant( 'ADVERCIO_SEO_ENCRYPTION_KEY' ) ) {
				$secret = (string) constant( 'ADVERCIO_SEO_ENCRYPTION_KEY' );
			} elseif ( function_exists( 'wp_salt' ) ) {
				$secret = wp_salt( 'auth' );
			} else {
				$secret = '';
			}
		}
		return hash( 'sha256', 'advercio-seo|' . $secret, true );
	}

	/**
	 * Encrypt a string.
	 *
	 * @param string      $plain  Plain text.
	 * @param string|null $secret Key material.
	 * @return string Prefixed base64 ciphertext.
	 */
	public static function encrypt( $plain, $secret = null ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( (string) $plain, $nonce, self::key( $secret ) );
		return self::PREFIX . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext encoding.
	}

	/**
	 * Decrypt a string.
	 *
	 * @param string      $cipher Ciphertext from encrypt().
	 * @param string|null $secret Key material.
	 * @return string|null Null when the value is not ours, corrupted or the key changed.
	 */
	public static function decrypt( $cipher, $secret = null ) {
		$cipher = (string) $cipher;
		if ( 0 !== strpos( $cipher, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $cipher, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext encoding.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key( $secret ) );
		return false === $plain ? null : $plain;
	}
}
