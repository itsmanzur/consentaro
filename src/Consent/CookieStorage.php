<?php
/**
 * Secure cookie read/write helpers.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Consent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets, gets, and deletes Consentaro cookies.
 */
final class CookieStorage {

	/**
	 * Cookie path.
	 */
	private const PATH = '/';

	/**
	 * Persist a cookie value.
	 *
	 * @param string $name   Cookie name.
	 * @param mixed  $value  Scalar or array (JSON-encoded).
	 * @param int    $expiry Lifetime in seconds from now.
	 */
	public function set( string $name, $value, int $expiry = YEAR_IN_SECONDS ): bool {
		if ( headers_sent() ) {
			return false;
		}

		$payload = is_string( $value ) ? $value : wp_json_encode( $value );
		if ( false === $payload ) {
			return false;
		}

		$domain = $this->domain();

		// A copy left under another scope is sent first and would hide the new value, so expire
		// it before writing (never after: for the site's own domain the two are one cookie).
		foreach ( $this->otherDomains( $domain ) as $other ) {
			$this->send( $name, '', time() - YEAR_IN_SECONDS, $other );
		}

		$ok = $this->send( $name, $payload, time() + max( 0, $expiry ), $domain );

		if ( $ok ) {
			// Available in the same request for server-side reads.
			$_COOKIE[ $name ] = $payload;
		}

		return $ok;
	}

	/**
	 * Read and JSON-decode a cookie when possible.
	 *
	 * @param string $name Cookie name.
	 * @return mixed|null Decoded array/scalar, raw string, or null.
	 */
	public function get( string $name ) {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return null;
		}

		// JSON consent blob; validated via json_decode, keys sanitized by ConsentMode.
		$raw = wp_unslash( $_COOKIE[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
			return $decoded;
		}

		return sanitize_text_field( $raw );
	}

	/**
	 * Remove a cookie.
	 *
	 * @param string $name Cookie name.
	 */
	public function delete( string $name ): bool {
		if ( headers_sent() ) {
			return false;
		}

		unset( $_COOKIE[ $name ] );

		$domain = $this->domain();
		$ok     = true;
		foreach ( array_merge( array( $domain ), $this->otherDomains( $domain ) ) as $scope ) {
			$ok = $this->send( $name, '', time() - YEAR_IN_SECONDS, $scope ) && $ok;
		}

		return $ok;
	}

	/**
	 * Whether a domain may be used for cookies set by this host: a parent of it (or itself),
	 * and not a shared suffix such as co.uk, which browsers refuse.
	 *
	 * @param mixed  $domain Candidate, with or without a leading dot.
	 * @param string $host   This site's host name.
	 * @return string The clean domain, or '' when it cannot be used.
	 */
	public static function cleanDomain( $domain, string $host ): string {
		if ( ! is_string( $domain ) ) {
			return '';
		}
		$domain = strtolower( ltrim( trim( $domain ), '.' ) );
		$host   = strtolower( $host );

		if ( 1 !== preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $domain ) ) {
			return '';
		}
		if ( 1 === preg_match( '/^(?:co|com|net|org|gov|edu|ac)\.[a-z]{2}$/', $domain ) ) {
			return '';
		}

		$suffix = '.' . $domain;

		return $host === $domain || substr( $host, -strlen( $suffix ) ) === $suffix ? $domain : '';
	}

	/**
	 * Domain the consent cookie is shared on; '' (default) keeps it on this host.
	 */
	public function domain(): string {
		/**
		 * Filter the consent cookie's domain, e.g. 'example.com' to share a choice with subdomains.
		 *
		 * @param string $domain Default ''.
		 */
		$domain = apply_filters( 'consentaro_cookie_domain', '' );

		return '' === $domain ? '' : self::cleanDomain( $domain, self::siteHost() );
	}

	/**
	 * Other scopes an older copy of the cookie may sit under.
	 *
	 * @param string $domain Domain in use.
	 * @return string[]
	 */
	private function otherDomains( string $domain ): array {
		/**
		 * Filter the scopes to clear when writing the cookie ('' = this host only).
		 *
		 * @param string[] $domains By default the host-only copy, when a shared domain is in use.
		 */
		$domains = (array) apply_filters( 'consentaro_cookie_expire_domains', '' === $domain ? array() : array( '' ) );

		$out = array();
		foreach ( $domains as $other ) {
			$clean = '' === $other ? '' : self::cleanDomain( $other, self::siteHost() );
			if ( $clean !== $domain && ( '' === $other || '' !== $clean ) ) {
				$out[] = $clean;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * This site's host name, from its own address rather than the request header.
	 */
	private static function siteHost(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Send one Set-Cookie header.
	 *
	 * @param string $name    Cookie name.
	 * @param string $value   Value.
	 * @param int    $expires Timestamp.
	 * @param string $domain  '' for host-only.
	 */
	private function send( string $name, string $value, int $expires, string $domain ): bool {
		$options = array(
			'expires'  => $expires,
			'path'     => self::PATH,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		if ( '' !== $domain ) {
			$options['domain'] = $domain;
		}

		return setcookie( $name, $value, $options );
	}
}
