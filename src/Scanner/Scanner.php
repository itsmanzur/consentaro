<?php
/**
 * Site scanner: opens the site's own pages the way a new visitor would.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Consent\ConsentMode;
use Consentaro\Consent\ConsentManager;
use Consentaro\Consent\Diagnostics;
use Consentaro\Core\ServiceContainer;
use Consentaro\Integration\Services;

/**
 * Runs only when an administrator asks for it. Requests go to this site only.
 *
 * Limits, stated honestly: cookies the server sets are seen directly; what a
 * script or a Google Tag Manager container adds later in the browser is not.
 */
final class Scanner {

	public const OPTION    = 'consentaro_scan';
	public const QUERY_ARG = 'consentaro_scan';

	private const TOKEN_TRANSIENT = 'consentaro_scan_token';
	private const MAX_URLS        = 6;
	private const TIMEOUT         = 8;
	private const TIME_BUDGET     = 25;
	private const MAX_UNKNOWN     = 20;

	/**
	 * Hosts that commonly serve plain libraries, fonts, payments or spam
	 * protection. They are not trackers worth asking the owner about.
	 */
	// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Names to compare with; nothing is loaded from them.
	private const QUIET_HOSTS = array(
		'googleapis.com',
		'gstatic.com',
		'google.com',
		'cdnjs.cloudflare.com',
		'challenges.cloudflare.com',
		'static.cloudflareinsights.com',
		'jsdelivr.net',
		'unpkg.com',
		'code.jquery.com',
		'bootstrapcdn.com',
		'fontawesome.com',
		'typekit.net',
		'wp.com',
		'wordpress.org',
		'stripe.com',
		'paypal.com',
		'paypalobjects.com',
		'klarna.com',
		'klarnacdn.net',
		'braintreegateway.com',
		'hcaptcha.com',
		'recaptcha.net',
	);
	// phpcs:enable

	/**
	 * Container.
	 *
	 * @var ServiceContainer|null
	 */
	private ?ServiceContainer $container;

	/**
	 * Constructor.
	 *
	 * @param ServiceContainer|null $container Container (needed by run() only).
	 */
	public function __construct( ?ServiceContainer $container = null ) {
		$this->container = $container;
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'consentaro_force_banner_display', array( $this, 'maybeForce' ) );
	}

	/**
	 * The scan must see what a visitor in a banner region sees, wherever the
	 * server itself is located. Only this plugin's own scan knows the token.
	 *
	 * @param mixed $force Incoming value.
	 */
	public function maybeForce( $force ): bool {
		if ( $force ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with a one-off secret below; nothing is changed.
		$given = isset( $_GET[ self::QUERY_ARG ] ) && is_string( $_GET[ self::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '';
		if ( '' === $given ) {
			return false;
		}
		$token = get_transient( self::TOKEN_TRANSIENT );

		return is_string( $token ) && '' !== $token && hash_equals( $token, $given );
	}

	/**
	 * Last saved result, or null when the site was never scanned.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function last(): ?array {
		$stored = get_option( self::OPTION, null );

		return is_array( $stored ) && isset( $stored['time'] ) ? $stored : null;
	}

	/**
	 * Scan the site and store the result. When no page can be opened, the
	 * earlier result is kept and only the failure is reported.
	 *
	 * @return array{ok: bool, error: string}
	 */
	public function run(): array {
		// Two scans can overlap (two open tabs), so a live token is shared, not replaced.
		$token = get_transient( self::TOKEN_TRANSIENT );
		$token = is_string( $token ) && '' !== $token ? $token : wp_generate_password( 24, false );
		set_transient( self::TOKEN_TRANSIENT, $token, 5 * MINUTE_IN_SECONDS );

		$started = microtime( true );
		$pages   = 0;
		$error   = '';
		$home    = null;
		$result  = array(
			'services' => array(),
			'early'    => array(),
			'unknown'  => array(),
			'cookies'  => array(),
		);

		foreach ( $this->urls() as $i => $url ) {
			if ( microtime( true ) - $started > self::TIME_BUDGET ) {
				break;
			}
			$page = $this->fetch( $url, array( self::QUERY_ARG => $token ), array() );
			if ( is_string( $page ) ) {
				$error = $page;
				if ( 0 === $i ) {
					break; // The home page itself cannot be opened; the rest will not be either.
				}
				continue;
			}
			++$pages;
			if ( 0 === $i ) {
				$home = $page['body'];
			}
			$result = $this->mergeResults( $result, $this->analyzeHtml( $page['body'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
			$result = $this->addCookies( $result, $page['cookies'], true );
		}

		// Once more as someone who allowed everything: server-side trackers show their cookies only then.
		if ( $pages > 0 && microtime( true ) - $started < self::TIME_BUDGET ) {
			$page = $this->fetch( home_url( '/' ), array( 'consentaro_check' => (string) time() ), array( 'Cookie' => $this->acceptedCookie() ) );
			if ( ! is_string( $page ) ) {
				$after           = $this->analyzeHtml( $page['body'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
				$after['early']  = array();
				$result          = $this->mergeResults( $result, $after );
				$result          = $this->addCookies( $result, $page['cookies'], false );
			}
		}

		if ( 0 === $pages ) {
			return array(
				'ok'    => false,
				'error' => $error,
			);
		}

		$result['services'] = array_values( $result['services'] );
		$result['early']    = array_values( $result['early'] );
		$result['unknown']  = array_slice( array_values( $result['unknown'] ), 0, self::MAX_UNKNOWN );
		$result['cookies']  = array_values( $result['cookies'] );
		$result['pages']    = $pages;
		$result['time']     = time();
		$result['signal']   = $this->googleSignal( (string) $home );

		update_option( self::OPTION, $result, false );

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * Read services out of one page. Pure: no HTTP, no stored state.
	 *
	 * @param string $html      Page HTML.
	 * @param string $site_host This site's own host.
	 * @return array{services: array<string, string>, early: array<string, string>, unknown: array<string, string>}
	 */
	public function analyzeHtml( string $html, string $site_host ): array {
		$defs = Services::definitions();
		$out  = array(
			'services' => array(),
			'early'    => array(),
			'unknown'  => array(),
		);

		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $scripts, PREG_SET_ORDER ) ) {
			foreach ( $scripts as $tag ) {
				$held = 1 === preg_match( '/\bdata-consentaro-category\s*=/i', $tag[1] );
				if ( ! $held && false !== stripos( $tag[1], 'data-consentaro' ) ) {
					continue; // One of our own tags.
				}

				$src = $this->attr( $tag[1], 'data-consentaro-src' );
				$src = '' !== $src ? $src : $this->attr( $tag[1], 'src' );

				$match = null;
				foreach ( $defs as $id => $def ) {
					if ( '' !== $src ? $this->contains( strtolower( $src ), $def['scripts'] ) : $this->contains( $tag[2], $def['content'] ) ) {
						$match = (string) $id;
						break;
					}
				}

				if ( null !== $match ) {
					$out['services'][ $match ] = $match;
					// Google's tags obey Consent Mode, so loading early is not a leak.
					if ( ! $held && empty( $defs[ $match ]['consent_mode'] ) ) {
						$out['early'][ $match ] = $match;
					}
				} elseif ( '' !== $src && ! $held ) {
					$host = $this->externalHost( $src, $site_host );
					if ( '' !== $host ) {
						$out['unknown'][ $host ] = $host;
					}
				}
			}
		}

		// Held embeds sit in a <template>; those are found but are not early.
		$live = (string) preg_replace( '#<(script|template|textarea)\b.*?</\1\s*>#is', '', $html );
		foreach ( array( 'services' => $html, 'early' => $live ) as $bucket => $source ) {
			if ( ! preg_match_all( '#<iframe\b([^>]*)>#i', $source, $frames ) ) {
				continue;
			}
			foreach ( $frames[1] as $attrs ) {
				$src = strtolower( $this->attr( $attrs, 'src' ) . ' ' . $this->attr( $attrs, 'data-src' ) );
				foreach ( $defs as $id => $def ) {
					if ( $this->contains( $src, $def['embeds'] ) ) {
						$out[ $bucket ][ (string) $id ] = (string) $id;
					}
				}
			}
		}

		return $out;
	}

	/**
	 * Host of a script from another company's server, or '' when it is ours,
	 * relative, or a harmless library host.
	 *
	 * @param string $src       Script address.
	 * @param string $site_host This site's host.
	 */
	private function externalHost( string $src, string $site_host ): string {
		$host = wp_parse_url( 0 === strpos( $src, '//' ) ? 'https:' . $src : $src, PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';
		$site = (string) preg_replace( '/^www\./', '', strtolower( $site_host ) );
		if ( '' === $host || '' === $site || $host === $site || $this->isUnder( $host, $site ) ) {
			return '';
		}

		/**
		 * Filters script hosts the scanner never asks about.
		 *
		 * @param string[] $hosts Host names; subdomains are included.
		 */
		foreach ( (array) apply_filters( 'consentaro_scan_quiet_hosts', self::QUIET_HOSTS ) as $quiet ) {
			if ( $host === $quiet || $this->isUnder( $host, (string) $quiet ) ) {
				return '';
			}
		}

		return $host;
	}

	/**
	 * Whether a host is a subdomain of another.
	 *
	 * @param string $host   Host.
	 * @param string $parent Parent domain.
	 */
	private function isUnder( string $host, string $parent ): bool {
		return str_ends_with( $host, '.' . $parent );
	}

	/**
	 * Whether the text contains any of the fragments.
	 *
	 * @param string   $haystack Text.
	 * @param string[] $needles  Fragments.
	 */
	private function contains( string $haystack, array $needles ): bool {
		foreach ( $needles as $needle ) {
			if ( '' !== $needle && false !== strpos( $haystack, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * One attribute out of a raw attribute string (quoted or bare).
	 *
	 * @param string $attrs Raw attributes.
	 * @param string $name  Attribute name.
	 */
	private function attr( string $attrs, string $name ): string {
		if ( preg_match( '/(?:^|\s)' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $attrs, $m ) ) {
			return html_entity_decode( ( $m[1] ?? '' ) . ( $m[2] ?? '' ) . ( $m[3] ?? '' ) );
		}

		return '';
	}

	/**
	 * Union of two page results.
	 *
	 * @param array<string, mixed> $a So far.
	 * @param array<string, mixed> $b New page.
	 * @return array<string, mixed>
	 */
	private function mergeResults( array $a, array $b ): array {
		foreach ( array( 'services', 'early', 'unknown' ) as $key ) {
			$a[ $key ] += $b[ $key ];
		}

		return $a;
	}

	/**
	 * Add cookies the server sent, described where we know them.
	 *
	 * @param array<string, mixed>                              $result  Result so far.
	 * @param array<int, array{name: string, expires: int}> $cookies Cookies of one response.
	 * @param bool                                              $before  Whether the visitor had not chosen yet.
	 * @return array<string, mixed>
	 */
	private function addCookies( array $result, array $cookies, bool $before ): array {
		foreach ( $cookies as $cookie ) {
			$known = KnownCookies::match( $cookie['name'] );
			$name  = $known['name'] ?? $cookie['name'];
			if ( isset( $result['cookies'][ $name ] ) || count( $result['cookies'] ) >= 50 ) {
				continue;
			}

			$result['cookies'][ $name ] = array(
				'name'     => mb_substr( sanitize_text_field( $name ), 0, 100 ),
				'category' => $known['category'] ?? KnownCookies::UNCLASSIFIED,
				'provider' => $known['provider'] ?? '',
				'purpose'  => $known['purpose'] ?? '',
				'duration' => $known['duration'] ?? ( $cookie['expires'] > time() ? human_time_diff( time(), $cookie['expires'] ) : __( 'Session', 'consentaro' ) ),
				'before'   => $before,
			);
		}

		return $result;
	}

	/**
	 * Whether Google's tags get a correct Consent Mode default: ok | problem.
	 *
	 * @param string $html Home page HTML.
	 */
	private function googleSignal( string $html ): string {
		foreach ( ( new Diagnostics( $this->container ) )->analyzeHtml( $html, array() ) as $row ) {
			if ( 'error' === $row['status'] || 'warn' === $row['status'] ) {
				return 'problem';
			}
		}

		return 'ok';
	}

	/**
	 * Pages worth opening: home, privacy policy, shop pages, recent content.
	 *
	 * @return string[]
	 */
	public function urls(): array {
		$urls = array( home_url( '/' ), (string) get_privacy_policy_url() );

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout' ) as $page ) {
				$urls[] = (string) wc_get_page_permalink( $page );
			}
		}

		foreach ( array( 'post' => 2, 'page' => 2 ) as $type => $count ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => $count,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$urls[] = (string) get_permalink( (int) $id );
			}
		}

		/**
		 * Filters the pages the scanner opens (own-site URLs only, home first).
		 *
		 * @param string[] $urls Page URLs.
		 */
		$urls = apply_filters( 'consentaro_scan_urls', $urls );

		$out = array();
		foreach ( is_array( $urls ) ? $urls : array() as $url ) {
			$url = is_string( $url ) ? esc_url_raw( $url ) : '';
			if ( $this->isOwnUrl( $url ) ) {
				$out[ $url ] = $url;
			}
		}

		return array_slice( array_values( $out ), 0, self::MAX_URLS );
	}

	/**
	 * Whether an address belongs to this site (with or without "www").
	 *
	 * @param string $url Address.
	 */
	private function isOwnUrl( string $url ): bool {
		$host = static function ( string $from ): string {
			return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $from, PHP_URL_HOST ) ) );
		};

		return '' !== $url && '' !== $host( $url ) && $host( $url ) === $host( home_url() );
	}

	/**
	 * Load one page. Redirects are followed by hand, because WordPress and
	 * WooCommerce drop unknown arguments on the way (checkout to cart, for
	 * example) and the page would then be read as an ordinary visit.
	 *
	 * @param string                $url     Page URL.
	 * @param array<string, string> $args    Query arguments to keep on every hop.
	 * @param array<string, string> $headers Extra headers.
	 * @param int                   $hops    Redirects still allowed.
	 * @return array{body: string, cookies: array<int, array{name: string, expires: int}>}|string Error text on failure.
	 */
	private function fetch( string $url, array $args, array $headers, int $hops = 3 ) {
		$response = wp_remote_get(
			add_query_arg( $args, $url ),
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 || 0 === $code ) {
			/* translators: %d: HTTP status code */
			return sprintf( __( 'HTTP status %d', 'consentaro' ), $code );
		}

		if ( $code >= 300 ) {
			$to = (string) wp_remote_retrieve_header( $response, 'location' );
			$to = 0 === strpos( $to, '/' ) && 0 !== strpos( $to, '//' ) ? home_url( '/' ) . ltrim( $to, '/' ) : $to;
			if ( $hops > 0 && $this->isOwnUrl( $to ) ) {
				return $this->fetch( $to, $args, $headers, $hops - 1 );
			}
			/* translators: %d: HTTP status code */
			return sprintf( __( 'HTTP status %d', 'consentaro' ), $code );
		}

		$cookies = array();
		foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
			if ( $cookie instanceof \WP_Http_Cookie && '' !== (string) $cookie->name ) {
				$cookies[] = array(
					'name'    => (string) $cookie->name,
					'expires' => (int) $cookie->expires,
				);
			}
		}

		return array(
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'cookies' => $cookies,
		);
	}

	/**
	 * Cookie header of a visitor who pressed "Accept all".
	 */
	private function acceptedCookie(): string {
		return ConsentManager::COOKIE_NAME . '=' . rawurlencode(
			(string) wp_json_encode(
				array(
					'rid'    => 'consentaro-scan',
					'v'      => ConsentManager::policyVersion(),
					'states' => array_fill_keys( ConsentMode::TYPES, 'granted' ),
				)
			)
		);
	}
}
