<?php
/**
 * WP Consent API integration.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Admin\Preview;
use Consentaro\Admin\Settings;
use Consentaro\Compatibility\SharedPage;
use Consentaro\Consent\ConsentManager;
use Consentaro\Core\ServiceContainer;

/**
 * Shares the visitor's choice with plugins that use the WP Consent API.
 *
 * Does nothing visible unless the WP Consent API plugin is active. The API's
 * own cookies are written in the browser (assets/js/wp-consent.js).
 */
final class WPConsentAPI {

	/**
	 * Container.
	 *
	 * @var ServiceContainer
	 */
	private ServiceContainer $container;

	/**
	 * Constructor.
	 *
	 * @param ServiceContainer $container Container.
	 */
	public function __construct( ServiceContainer $container ) {
		$this->container = $container;
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'wp_consent_api_registered_' . plugin_basename( CONSENTARO_FILE ), '__return_true' );
		add_filter( 'wp_get_consent_type', array( $this, 'consentType' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Consent model for this visitor, matching Consentaro's own script
	 * blocking: opt-in where the banner applies (or a choice was made),
	 * otherwise opt-out, so compatible plugins are not held back where
	 * Consentaro itself holds nothing back.
	 *
	 * @param mixed $type Type set so far (false when none).
	 * @return mixed
	 */
	public function consentType( $type ) {
		if ( ! $this->isEnabled() ) {
			return $type;
		}

		if ( ConsentManager::hasCurrentDecision() ) {
			return 'optin';
		}

		/** @var GeoLocation $geo */
		$geo = $this->container->get( 'geo_location' );

		return $geo->shouldShowBanner() ? 'optin' : 'optout';
	}

	/**
	 * Load the sync script when the WP Consent API is active.
	 */
	public function enqueue(): void {
		if ( ! function_exists( 'wp_has_consent' ) || ! $this->isEnabled() || Preview::isActive() ) {
			return;
		}

		$path = CONSENTARO_PATH . 'assets/js/wp-consent.js';

		wp_enqueue_script(
			'consentaro-wp-consent',
			CONSENTARO_URL . 'assets/js/wp-consent.js',
			array(),
			is_readable( $path ) ? (string) filemtime( $path ) : CONSENTARO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script( 'consentaro-wp-consent', 'consentaroWPConsent', $this->pageState() );
	}

	/**
	 * What the browser should do on page load.
	 *
	 *  - sync:  a current choice exists; mirror it.
	 *  - reset: the banner applies and there is no current choice; withdraw
	 *           anything left over from an earlier policy version or cookie.
	 *  - idle:  no banner for this visitor; leave the API alone.
	 *  - wait:  a shared page; banner.js says later which of these it is.
	 *
	 * @return array{mode: string, categories: array<string, string>}
	 */
	public function pageState(): array {
		/** @var ConsentManager $manager */
		$manager = $this->container->get( 'consent_manager' );

		if ( SharedPage::isActive() ) {
			return array(
				'mode'       => 'wait',
				'categories' => self::mapStates( array() ),
			);
		}

		if ( $manager->hasStoredConsent() ) {
			return array(
				'mode'       => 'sync',
				'categories' => self::mapStates( $manager->getCurrentStates() ),
			);
		}

		/** @var GeoLocation $geo */
		$geo = $this->container->get( 'geo_location' );

		return array(
			'mode'       => $geo->shouldShowBanner() ? 'reset' : 'idle',
			'categories' => self::mapStates( array() ),
		);
	}

	/**
	 * Consent Mode states => WP Consent API categories. Mirrored in
	 * assets/js/wp-consent.js for decisions made on the page.
	 *
	 * Marketing needs all three advertising signals: a visitor who unticks
	 * any one of them has not agreed to marketing use.
	 *
	 * @param array<string, string> $states Consent Mode states.
	 * @return array<string, string> Category => allow|deny.
	 */
	public static function mapStates( array $states ): array {
		$granted = static fn( string $type ): bool => 'granted' === ( $states[ $type ] ?? '' );
		$value   = static fn( bool $ok ): string => $ok ? 'allow' : 'deny';

		$analytics = $value( $granted( 'analytics_storage' ) );

		return array(
			'functional'           => 'allow',
			'preferences'          => $value( $granted( 'personalization_storage' ) ),
			'statistics'           => $analytics,
			'statistics-anonymous' => $analytics,
			'marketing'            => $value( $granted( 'ad_storage' ) && $granted( 'ad_user_data' ) && $granted( 'ad_personalization' ) ),
		);
	}

	/**
	 * Plugin enabled flag.
	 */
	private function isEnabled(): bool {
		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		return $settings->isEnabled();
	}
}
