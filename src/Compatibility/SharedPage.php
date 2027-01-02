<?php
/**
 * One page for every visitor, so a page cache can keep it.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Admin\Preview;
use Consentaro\Scanner\Scanner;

/**
 * A page cache hands the page made for one visitor to the next one. If that
 * page was made for somebody who needs no banner, or who accepted everything,
 * a new visitor from Europe would get no banner and running trackers.
 *
 * So where a page cache is at work, every visitor gets the same page: the one
 * for "has not chosen yet", with trackers waiting and the banner hidden. The
 * browser then asks the server about this visitor (GET /consent, never
 * cached) and banner.js shows the banner, applies the saved choice, or lets
 * everything load.
 */
final class SharedPage {

	/**
	 * Answer for this request, fixed once the main query has run.
	 *
	 * @var bool|null
	 */
	private static ?bool $active = null;

	/**
	 * Whether this site needs shared pages.
	 */
	public static function enabled(): bool {
		$cached = ( defined( 'WP_CACHE' ) && WP_CACHE )
			// Hosts that cache pages in front of WordPress.
			|| defined( 'WPE_APIKEY' )
			|| defined( 'KINSTAMU_VERSION' )
			|| defined( 'SiteGround_Optimizer\VERSION' );

		// Pro 1.0 decides regions and A/B variants while the page is built.
		if ( defined( 'CONSENTARO_PRO_VERSION' ) ) {
			$cached = false;
		}

		/**
		 * Filter whether pages are built the same for every visitor, with the
		 * browser finding out who needs the banner. Return true for a site
		 * behind a cache Consentaro cannot see.
		 *
		 * @param bool $cached Whether a page cache was detected.
		 */
		return (bool) apply_filters( 'consentaro_shared_pages', $cached );
	}

	/**
	 * Whether the page being built right now is a shared one.
	 */
	public static function isActive(): bool {
		if ( null !== self::$active ) {
			return self::$active;
		}

		// Before the main query it is not known which page this is.
		if ( ! did_action( 'wp' ) ) {
			return false;
		}

		self::$active = self::isShareable() && self::enabled();

		return self::$active;
	}

	/**
	 * Whether this request is an ordinary public page view.
	 */
	private static function isShareable(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_user_logged_in() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the presence of the argument matters.
		if ( isset( $_GET[ Scanner::QUERY_ARG ] ) || Preview::isActive() ) {
			return false;
		}

		// Personal WooCommerce pages are never cached, and their purchase
		// events need the visitor's real choice on the server.
		foreach ( array( 'is_cart', 'is_checkout', 'is_account_page' ) as $check ) {
			if ( function_exists( $check ) && $check() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Hooks: a stored copy must not outlive the settings it was made with.
	 */
	public static function register(): void {
		add_action( 'update_option_consentaro_settings', array( self::class, 'purge' ) );
		add_action( 'init', array( self::class, 'purgeAfterUpdate' ) );
	}

	/**
	 * Copies made by an earlier version of the plugin go once, after an update.
	 */
	public static function purgeAfterUpdate(): void {
		if ( CONSENTARO_VERSION === get_option( 'consentaro_pages_version' ) ) {
			return;
		}

		update_option( 'consentaro_pages_version', CONSENTARO_VERSION, true );
		self::purge();
	}

	/**
	 * Ask the known page caches to start again.
	 */
	public static function purge(): void {
		foreach ( array( 'rocket_clean_domain', 'wp_cache_clear_cache', 'w3tc_flush_posts', 'wpo_cache_flush', 'sg_cachepress_purge_cache' ) as $callback ) {
			if ( function_exists( $callback ) ) {
				$callback();
			}
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Other plugins' own actions.
		foreach ( array( 'litespeed_purge_all', 'cache_enabler_clear_complete_cache', 'wpfc_clear_all_cache', 'breeze_clear_all_cache', 'wphb_clear_page_cache' ) as $action ) {
			do_action( $action );
		}
		// phpcs:enable
	}
}
