<?php
/**
 * Consent state orchestration.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Consent;

use Consentaro\Admin\Settings;
use Consentaro\Compatibility\SharedPage;
use Consentaro\Core\ServiceContainer;
use Consentaro\Integration\GeoLocation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads/writes consent cookie and prints Consent Mode scripts.
 */
final class ConsentManager {

	public const COOKIE_NAME = 'consentaro_state';

	/**
	 * Cookie lifetime (365 days).
	 */
	private const COOKIE_TTL = 365 * DAY_IN_SECONDS;

	/**
	 * Cookie storage.
	 *
	 * @var CookieStorage
	 */
	private CookieStorage $cookies;

	/**
	 * Consent Mode helper.
	 *
	 * @var ConsentMode
	 */
	private ConsentMode $mode;

	/**
	 * Container (lazy access to the settings service — avoids a hard
	 * dependency cycle at registration time).
	 *
	 * @var ServiceContainer
	 */
	private ServiceContainer $container;

	/**
	 * Constructor.
	 *
	 * @param CookieStorage     $cookies   Cookie storage.
	 * @param ConsentMode       $mode      Consent Mode helper.
	 * @param ServiceContainer  $container Container (for the settings service).
	 */
	public function __construct( CookieStorage $cookies, ConsentMode $mode, ServiceContainer $container ) {
		$this->cookies   = $cookies;
		$this->mode      = $mode;
		$this->container = $container;
	}

	/**
	 * Register front-end output.
	 */
	public function register(): void {
		// Priority 0 — before GTM / other trackers.
		add_action( 'wp_head', array( $this, 'printConsentScripts' ), 0 );
	}

	/**
	 * Output default (+ update if cookie present).
	 */
	public function printConsentScripts(): void {
		if ( ! $this->isEnabled() ) {
			return;
		}

		$this->mode->renderDefaultScript( $this->mode->getDefaultStates(), $this->modeOptions() );

		$current = $this->getStoredStates();
		if ( null !== $current ) {
			$this->mode->renderUpdateScript( $current );
		}
	}

	/**
	 * Consent Mode render options from settings (+ visitor country, looked up
	 * only when regional mode is on AND geo detection is enabled, so default
	 * installs never trigger a geo lookup here).
	 *
	 * @return array<string, mixed>
	 */
	public function modeOptions(): array {
		/** @var Settings $settings_svc */
		$settings_svc = $this->container->get( 'settings' );
		$settings     = $settings_svc->getSettings();
		$country      = null;

		if ( ConsentMode::needsCountry( $settings ) ) {
			/** @var GeoLocation $geo */
			$geo     = $this->container->get( 'geo_location' );
			$country = $geo->getCountryCode();
		}

		return $this->mode->buildOptions( $settings, $country, GeoLocation::regions() );
	}

	/**
	 * Defaults (filterable via ConsentMode).
	 *
	 * @return array<string, string>
	 */
	public function getDefaultStates(): array {
		return $this->mode->getDefaultStates();
	}

	/**
	 * Cookie states or defaults.
	 *
	 * @return array<string, string>
	 */
	public function getCurrentStates(): array {
		$stored = $this->getStoredStates();
		return $stored ?? $this->getDefaultStates();
	}

	/**
	 * Whether a specific consent type is granted.
	 *
	 * @param string $type Consent type key.
	 */
	public function hasConsent( string $type ): bool {
		$states = $this->getCurrentStates();
		return isset( $states[ $type ] ) && 'granted' === $states[ $type ];
	}

	/**
	 * Whether the visitor has already saved a choice.
	 */
	public function hasStoredConsent(): bool {
		return null !== $this->getStoredStates();
	}

	/**
	 * Non-identifying per-browser correlation token from the consent cookie,
	 * if one has been generated yet. Not tied to IP/user-agent/any other
	 * identifying data — only used to tell "this same browser changed its
	 * consent choice again later" for the optional Consent Log.
	 */
	public function getRid(): ?string {
		$raw = $this->getRawCookie();
		if ( null !== $raw && isset( $raw['rid'] ) && is_string( $raw['rid'] ) && '' !== $raw['rid'] ) {
			return $raw['rid'];
		}

		return null;
	}

	/**
	 * Persist consent and fire hooks.
	 *
	 * @param array<string, mixed> $consent Incoming states.
	 * @return array<string, string> Sanitized saved states.
	 */
	public function updateStates( array $consent ): array {
		$old = $this->getCurrentStates();
		$new = $this->mode->sanitizeStates( $consent );
		$rid = $this->getRid() ?? wp_generate_uuid4();

		$this->cookies->set(
			self::COOKIE_NAME,
			array(
				'rid'    => $rid,
				'v'      => self::policyVersion(),
				'states' => $new,
			),
			self::COOKIE_TTL
		);

		/**
		 * Fires after consent cookie is updated.
		 *
		 * @param array<string, string> $new New states.
		 * @param array<string, string> $old Previous states.
		 */
		do_action( 'consentaro_consent_updated', $new, $old );

		return $new;
	}

	/**
	 * Accept all categories.
	 *
	 * @return array<string, string>
	 */
	public function acceptAll(): array {
		return $this->updateStates( $this->mode->allGranted() );
	}

	/**
	 * Deny optional categories.
	 *
	 * @return array<string, string>
	 */
	public function denyAll(): array {
		return $this->updateStates( $this->mode->allDenied() );
	}

	/**
	 * Current consent policy version. Always '1' unless an add-on (such as
	 * Consentaro Pro's "ask everyone again") filters it. Changing it makes
	 * every previously stored choice count as not-yet-decided, so the banner
	 * is shown again.
	 */
	public static function policyVersion(): string {
		/**
		 * Filters the consent policy version.
		 *
		 * @param string $version Version label, default '1'.
		 */
		$version = apply_filters( 'consentaro_policy_version', '1' );
		$version = is_scalar( $version ) ? substr( sanitize_key( (string) $version ), 0, 32 ) : '';

		return '' !== $version ? $version : '1';
	}

	/**
	 * Whether a decoded consent cookie was saved under the current policy
	 * version. Cookies from before versions existed count as version '1'.
	 *
	 * @param array<string, mixed> $raw Decoded cookie.
	 */
	private static function isCurrentVersion( array $raw ): bool {
		$stored = isset( $raw['v'] ) && is_scalar( $raw['v'] ) ? (string) $raw['v'] : '1';

		return $stored === self::policyVersion();
	}

	/**
	 * Whether the request carries a consent cookie that is still valid under
	 * the current policy version. Cheap, container-free check for callers that
	 * only need "has this visitor already decided?".
	 */
	public static function hasCurrentDecision(): bool {
		if ( SharedPage::isActive() ) {
			return false;
		}

		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return false;
		}

		// JSON consent blob; only the 'v' key is read, and it is compared as a string.
		$decoded = json_decode( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return is_array( $decoded ) ? self::isCurrentVersion( $decoded ) : '1' === self::policyVersion();
	}

	/**
	 * Raw decoded cookie array, or null if unset/invalid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function getRawCookie(): ?array {
		$raw = $this->cookies->get( self::COOKIE_NAME );
		return is_array( $raw ) ? $raw : null;
	}

	/**
	 * Raw stored states or null.
	 *
	 * Handles both the current cookie shape ({rid, states}) and the older
	 * flat shape (bare states map) from before the rid field existed, so
	 * upgrading the plugin doesn't reset every existing visitor's choice.
	 *
	 * @return array<string, string>|null
	 */
	private function getStoredStates(): ?array {
		if ( SharedPage::isActive() ) {
			return null;
		}

		$raw = $this->getRawCookie();
		if ( null === $raw || ! self::isCurrentVersion( $raw ) ) {
			return null;
		}

		$states = isset( $raw['states'] ) && is_array( $raw['states'] ) ? $raw['states'] : $raw;

		return $this->mode->sanitizeStates( $states );
	}

	/**
	 * Plugin enabled flag from settings.
	 */
	private function isEnabled(): bool {
		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		return $settings->isEnabled();
	}
}
