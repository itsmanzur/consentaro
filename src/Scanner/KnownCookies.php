<?php
/**
 * Built-in knowledge of common cookies.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small, hand-written list covering what WordPress / WooCommerce sites
 * most often set. Anything it does not recognise is shown as "unclassified"
 * for the site owner to describe; the list can be extended with the
 * `consentaro_known_cookies` filter.
 */
final class KnownCookies {

	public const NECESSARY    = 'necessary';
	public const FUNCTIONAL   = 'functional';
	public const ANALYTICS    = 'analytics';
	public const MARKETING    = 'marketing';
	public const UNCLASSIFIED = 'unclassified';

	/**
	 * Category slug => label.
	 *
	 * @return array<string, string>
	 */
	public static function categories(): array {
		return array(
			self::NECESSARY    => __( 'Necessary', 'consentaro' ),
			self::FUNCTIONAL   => __( 'Functional', 'consentaro' ),
			self::ANALYTICS    => __( 'Analytics', 'consentaro' ),
			self::MARKETING    => __( 'Marketing', 'consentaro' ),
			self::UNCLASSIFIED => __( 'Unclassified', 'consentaro' ),
		);
	}

	/**
	 * Rules: regex for the cookie name => display name, category, provider,
	 * purpose, typical duration. First match wins.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
	 */
	public static function rules(): array {
		$rules = array(
			array( '/^consentaro_state$/', 'consentaro_state', self::NECESSARY, 'This website', 'Stores your cookie consent choice.', '1 year' ),
			array( '/^consentaro_ab$/', 'consentaro_ab', self::FUNCTIONAL, 'This website', 'Remembers which wording of the cookie banner you were shown.', '30 days' ),
			array( '/^wordpress_logged_in_[a-f0-9]+$/', 'wordpress_logged_in_*', self::NECESSARY, 'WordPress', 'Keeps logged-in users signed in.', 'Session' ),
			array( '/^wordpress_sec_[a-f0-9]+$/', 'wordpress_sec_*', self::NECESSARY, 'WordPress', 'Secure sign-in cookie for the admin area.', 'Session' ),
			array( '/^wordpress_test_cookie$/', 'wordpress_test_cookie', self::NECESSARY, 'WordPress', 'Checks whether the browser accepts cookies.', 'Session' ),
			array( '/^wp-settings(-time)?-\d+$/', 'wp-settings-*', self::FUNCTIONAL, 'WordPress', 'Remembers a signed-in user\'s admin screen preferences.', '1 year' ),
			array( '/^comment_author(_email|_url)?_[a-f0-9]+$/', 'comment_author_*', self::FUNCTIONAL, 'WordPress', 'Remembers the details a visitor typed in the comment form.', '1 year' ),
			array( '/^wp_woocommerce_session_[a-f0-9]+$/', 'wp_woocommerce_session_*', self::NECESSARY, 'WooCommerce', 'Keeps the shopping cart and checkout session.', '2 days' ),
			array( '/^woocommerce_(cart_hash|items_in_cart)$/', 'woocommerce_cart_hash / woocommerce_items_in_cart', self::NECESSARY, 'WooCommerce', 'Tells the site when the cart contents change.', 'Session' ),
			array( '/^woocommerce_recently_viewed$/', 'woocommerce_recently_viewed', self::FUNCTIONAL, 'WooCommerce', 'Powers the "recently viewed products" list.', 'Session' ),
			array( '/^PHPSESSID$/', 'PHPSESSID', self::NECESSARY, 'This website', 'General-purpose session identifier.', 'Session' ),
			array( '/^pll_language$/', 'pll_language', self::FUNCTIONAL, 'Polylang', 'Remembers the chosen language.', '1 year' ),
			array( '/^wp-wpml_current_language$/', 'wp-wpml_current_language', self::FUNCTIONAL, 'WPML', 'Remembers the chosen language.', '1 day' ),
			array( '/^__stripe_(mid|sid)$/', '__stripe_mid / __stripe_sid', self::NECESSARY, 'Stripe', 'Fraud prevention while paying.', '1 year / 30 minutes' ),
			array( '/^(__cf_bm|cf_clearance|__cfduid)$/', '__cf_bm / cf_clearance', self::NECESSARY, 'Cloudflare', 'Bot protection and security checks.', '30 minutes' ),

			array( '/^_ga$/', '_ga', self::ANALYTICS, 'Google Analytics', 'Tells returning visitors apart to count visits.', '2 years' ),
			array( '/^_ga_[A-Z0-9]+$/', '_ga_*', self::ANALYTICS, 'Google Analytics', 'Keeps session state for Google Analytics 4.', '2 years' ),
			array( '/^_gid$/', '_gid', self::ANALYTICS, 'Google Analytics', 'Tells visitors apart over one day.', '1 day' ),
			array( '/^_gat(_.+)?$/', '_gat', self::ANALYTICS, 'Google Analytics', 'Limits the rate of analytics requests.', '1 minute' ),
			array( '/^__utm[a-z]$/', '__utm*', self::ANALYTICS, 'Google Analytics (legacy)', 'Older Universal Analytics visitor and session tracking.', 'Up to 2 years' ),
			array( '/^_hjSessionUser_\d+$/', '_hjSessionUser_*', self::ANALYTICS, 'Hotjar', 'Recognises a returning visitor.', '1 year' ),
			array( '/^_hjSession_\d+$/', '_hjSession_*', self::ANALYTICS, 'Hotjar', 'Holds the current session\'s data.', '30 minutes' ),
			array( '/^_hj(id|AbsoluteSessionInProgress|FirstSeen|IncludedInSessionSample.*)$/', '_hj*', self::ANALYTICS, 'Hotjar', 'Session and sampling state for Hotjar.', 'Up to 1 year' ),
			array( '/^_clck$/', '_clck', self::ANALYTICS, 'Microsoft Clarity', 'Stores the Clarity user ID.', '1 year' ),
			array( '/^_clsk$/', '_clsk', self::ANALYTICS, 'Microsoft Clarity', 'Joins page views into one session recording.', '1 day' ),
			array( '/^vuid$/', 'vuid', self::ANALYTICS, 'Vimeo', 'Collects viewing statistics for embedded videos.', '2 years' ),
			array( '/^tk_(ai|qs)$/', 'tk_ai / tk_qs', self::ANALYTICS, 'Jetpack', 'Site statistics.', 'Session' ),

			array( '/^_gcl_(au|aw|dc|gb)$/', '_gcl_*', self::MARKETING, 'Google Ads', 'Measures how ad clicks lead to actions.', '90 days' ),
			array( '/^(IDE|test_cookie)$/', 'IDE / test_cookie', self::MARKETING, 'Google DoubleClick', 'Ad serving and ad-performance measurement.', '13 months' ),
			array( '/^(NID|1P_JAR|AEC)$/', 'NID / 1P_JAR', self::MARKETING, 'Google', 'Stores preferences and personalises ads.', 'Up to 6 months' ),
			array( '/^_fb[pc]$/', '_fbp / _fbc', self::MARKETING, 'Meta (Facebook)', 'Measures ads and links visits to ad clicks.', '3 months' ),
			array( '/^_uet(sid|vid)$/', '_uetsid / _uetvid', self::MARKETING, 'Microsoft Advertising', 'Tracks visits and ad conversions.', '1 day / 13 months' ),
			array( '/^_tt(p|_enable_cookie)$/', '_ttp / _tt_enable_cookie', self::MARKETING, 'TikTok', 'Measures ad performance.', '13 months' ),
			array( '/^_pin_unauth$/', '_pin_unauth', self::MARKETING, 'Pinterest', 'Groups actions by visitor for ad reporting.', '1 year' ),
			array( '/^(VISITOR_INFO1_LIVE|VISITOR_PRIVACY_METADATA|YSC)$/', 'VISITOR_INFO1_LIVE / YSC', self::MARKETING, 'YouTube', 'Estimates bandwidth and tracks views of embedded videos.', 'Up to 6 months' ),
		);

		/**
		 * Filters the known-cookie rules.
		 *
		 * @param array<int, array<int, string>> $rules Each: regex, display name, category, provider, purpose, duration.
		 */
		$filtered = apply_filters( 'consentaro_known_cookies', $rules );

		return is_array( $filtered ) ? $filtered : $rules;
	}

	/**
	 * Describe a cookie by name, or null if it is not in the list.
	 *
	 * @param string $name Cookie name as set by the site.
	 * @return array{name: string, category: string, provider: string, purpose: string, duration: string}|null
	 */
	public static function match( string $name ): ?array {
		foreach ( self::rules() as $rule ) {
			if ( ! is_array( $rule ) || count( $rule ) < 6 || ! is_string( $rule[0] ) ) {
				continue;
			}
			if ( 1 === @preg_match( $rule[0], $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a filtered rule may be a bad regex.
				return array(
					'name'     => (string) $rule[1],
					'category' => (string) $rule[2],
					'provider' => (string) $rule[3],
					'purpose'  => (string) $rule[4],
					'duration' => (string) $rule[5],
				);
			}
		}

		return null;
	}
}
