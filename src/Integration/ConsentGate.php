<?php
/**
 * Decides what has to be held back for the current visitor.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Admin\Settings;
use Consentaro\Consent\ConsentManager;
use Consentaro\Core\ServiceContainer;

/**
 * One rule set shared by the script blocker and the embed blocker, so a
 * tracker and a video on the same page can never disagree about consent.
 */
final class ConsentGate {

	/**
	 * Tracker category => Consent Mode type that unlocks it.
	 */
	public const CATEGORY_SIGNAL = array(
		'analytics'       => 'analytics_storage',
		'marketing'       => 'ad_storage',
		'personalization' => 'personalization_storage',
	);

	/**
	 * Categories this visitor has allowed, or null when nothing may be held
	 * back on this request (blocking is off, no banner applies here, or the
	 * visitor allowed everything).
	 *
	 * @param ServiceContainer $container Container.
	 * @return string[]|null
	 */
	public static function grantedCategories( ServiceContainer $container ): ?array {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || self::isRestRequest() ) {
			return null;
		}

		/** @var Settings $settings */
		$settings = $container->get( 'settings' );
		$data     = $settings->getSettings();
		if ( empty( $data['enabled'] ) || ( isset( $data['script_blocking'] ) && empty( $data['script_blocking'] ) ) ) {
			return null;
		}

		$granted = array();

		/** @var GeoLocation $geo */
		$geo = $container->get( 'geo_location' );
		if ( ! $geo->shouldShowBanner() ) {
			// No pending decision. A visitor who already chose may still have
			// denied some categories — those must stay blocked on every page.
			/** @var ConsentManager $manager */
			$manager = $container->get( 'consent_manager' );
			if ( ! $manager->hasStoredConsent() ) {
				return null; // Nothing to gate (e.g. a region with no banner).
			}

			foreach ( self::CATEGORY_SIGNAL as $category => $signal ) {
				if ( $manager->hasConsent( $signal ) ) {
					$granted[] = $category;
				}
			}
			if ( count( $granted ) === count( self::CATEGORY_SIGNAL ) ) {
				return null; // Everything allowed — nothing to hold back.
			}
		}

		/**
		 * Allow sites to opt out entirely (e.g. incompatible page builder).
		 *
		 * @param bool $enabled Whether script blocking should run.
		 */
		if ( ! apply_filters( 'consentaro_script_blocking_enabled', true ) ) {
			return null;
		}

		return $granted;
	}

	/**
	 * Best-effort REST request detection this early in the request lifecycle.
	 */
	private static function isRestRequest(): bool {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		$rest_prefix = trailingslashit( rest_get_url_prefix() );
		return isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( wp_unslash( (string) $_SERVER['REQUEST_URI'] ), $rest_prefix ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}
}
