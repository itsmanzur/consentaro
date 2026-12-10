<?php
/**
 * Google Consent Mode v2 script generator.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Consent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds gtag consent default / update snippets.
 */
final class ConsentMode {

	/** Deny-everywhere default mode (safest). */
	public const MODE_DENIED = 'denied_everywhere';

	/** Region-aware default mode. */
	public const MODE_REGIONAL = 'regional';

	/** Default wait_for_update in ms. */
	public const DEFAULT_WAIT_MS = 500;

	/**
	 * Allowed consent type keys.
	 *
	 * @var string[]
	 */
	public const TYPES = array(
		'ad_storage',
		'analytics_storage',
		'ad_user_data',
		'ad_personalization',
		'functionality_storage',
		'personalization_storage',
		'security_storage',
	);

	/**
	 * Default denied map (functionality + security granted).
	 *
	 * @return array<string, string>
	 */
	public function getDefaultStates(): array {
		$states = array(
			'ad_storage'              => 'denied',
			'analytics_storage'       => 'denied',
			'ad_user_data'            => 'denied',
			'ad_personalization'      => 'denied',
			'functionality_storage'   => 'granted',
			'personalization_storage' => 'denied',
			'security_storage'        => 'granted',
		);

		/**
		 * Filter default Consent Mode states.
		 *
		 * @param array<string, string> $states Default states.
		 */
		$filtered = apply_filters( 'consentaro_default_consent_states', $states );

		return $this->sanitizeStates( is_array( $filtered ) ? $filtered : $states );
	}

	/**
	 * Normalises the Consent Mode settings into render options.
	 *
	 * Pure (no get_option): caller passes settings + visitor country, so this
	 * is unit-testable. Regional output is produced only when ALL hold,
	 * otherwise the safe "denied everywhere" output is used:
	 *  - consent_default_mode is exactly 'regional'
	 *  - geo_enabled is on (geo off => banner shows for everyone => deny everyone)
	 *  - country is known (null => banner shown "to be safe" => deny)
	 *  - country is outside every regulated region (source list ∪ filtered list)
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param string|null          $country  Visitor country code, null if unknown.
	 * @param string[]             $regions  Regulated codes (GeoLocation::regions()).
	 * @return array{url_passthrough: bool, ads_data_redaction: bool, wait_for_update_ms: int, regions: string[]}
	 */
	public function buildOptions( array $settings, ?string $country, array $regions ): array {
		/**
		 * Region codes that stay denied-by-default in regional mode.
		 *
		 * @param string[] $codes Country / ISO 3166-2 region codes.
		 */
		$filtered = apply_filters( 'consentaro_consent_mode_regions', $regions );
		$codes    = $this->cleanRegions( is_array( $filtered ) ? $filtered : $regions );
		$source   = $this->cleanRegions( $regions );
		$upper    = null === $country ? '' : strtoupper( $country );

		$regional = self::needsCountry( $settings )
			&& '' !== $upper
			&& array() !== $codes
			&& ! in_array( $upper, $source, true )
			&& ! in_array( $upper, $codes, true );

		return array(
			'url_passthrough'    => ! empty( $settings['url_passthrough'] ),
			'ads_data_redaction' => ! empty( $settings['ads_data_redaction'] ),
			'wait_for_update_ms' => self::clampWait( $settings['wait_for_update_ms'] ?? self::DEFAULT_WAIT_MS ),
			'regions'            => $regional ? $codes : array(),
		);
	}

	/**
	 * Whether settings ask for region-aware defaults and geo detection is on.
	 * Lets callers skip the country lookup in the default configuration.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	public static function needsCountry( array $settings ): bool {
		return self::MODE_REGIONAL === ( $settings['consent_default_mode'] ?? '' )
			&& ! empty( $settings['geo_enabled'] );
	}

	/**
	 * Clamp wait_for_update to 0–2000 ms; non-numeric falls back to default.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function clampWait( $value ): int {
		return is_numeric( $value ) ? max( 0, min( 2000, (int) $value ) ) : self::DEFAULT_WAIT_MS;
	}

	/**
	 * Upper-case, unique, non-empty string codes.
	 *
	 * @param array<mixed> $codes Raw codes.
	 * @return string[]
	 */
	private function cleanRegions( array $codes ): array {
		$clean = array();
		foreach ( $codes as $code ) {
			if ( is_string( $code ) && '' !== trim( $code ) ) {
				$clean[] = strtoupper( trim( $code ) );
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Early wp_head default consent command(s).
	 *
	 * Options (empty array = classic denied-everywhere output):
	 *  - url_passthrough, ads_data_redaction (bool)
	 *  - wait_for_update_ms (int, default 500; still filterable)
	 *  - regions (string[]): non-empty => global granted fallback, then a
	 *    region-limited denied default.
	 *
	 * @param array<string, string>|null $states  Optional override of the denied map.
	 * @param array<string, mixed>       $options Render options from buildOptions().
	 */
	public function renderDefaultScript( ?array $states = null, array $options = array() ): void {
		$payload = $this->sanitizeStates( $states ?? $this->getDefaultStates() );

		/**
		 * Milliseconds gtag() waits for an update call (banner interaction)
		 * before falling back to the default (denied) state. The default
		 * comes from the "wait_for_update_ms" setting.
		 *
		 * @param int $wait_ms Wait time in milliseconds.
		 */
		$wait_ms = max( 0, (int) apply_filters( 'consentaro_wait_for_update_ms', self::clampWait( $options['wait_for_update_ms'] ?? self::DEFAULT_WAIT_MS ) ) );

		$regions  = isset( $options['regions'] ) && is_array( $options['regions'] ) ? array_values( $options['regions'] ) : array();
		$commands = '';

		if ( ! empty( $options['url_passthrough'] ) ) {
			$commands .= sprintf( 'gtag(%1$s,%2$s,true);', wp_json_encode( 'set' ), wp_json_encode( 'url_passthrough' ) );
		}
		if ( ! empty( $options['ads_data_redaction'] ) ) {
			$commands .= sprintf( 'gtag(%1$s,%2$s,true);', wp_json_encode( 'set' ), wp_json_encode( 'ads_data_redaction' ) );
		}

		if ( array() !== $regions ) {
			$fallback = wp_json_encode( $this->allGranted() );
			if ( false === $fallback ) {
				return;
			}
			$commands .= sprintf( 'gtag(%1$s,%2$s,%3$s);', wp_json_encode( 'consent' ), wp_json_encode( 'default' ), $fallback );
			$payload['region'] = $regions;
		}

		$payload['wait_for_update'] = $wait_ms;

		$json = wp_json_encode( $payload );

		if ( false === $json ) {
			return;
		}

		$commands .= sprintf(
			'gtag(%1$s,%2$s,%3$s);',
			wp_json_encode( 'consent' ),
			wp_json_encode( 'default' ),
			$json
		);

		wp_print_inline_script_tag(
			'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}' . $commands,
			array(
				'data-consentaro-consent' => 'default',
			)
		);
	}

	/**
	 * Consent update command after user choice / cookie restore.
	 *
	 * @param array<string, string> $consents Consent map.
	 */
	public function renderUpdateScript( array $consents ): void {
		$states = $this->sanitizeStates( $consents );
		$json   = wp_json_encode( $states );

		if ( false === $json ) {
			return;
		}

		$script = sprintf(
			'gtag(%1$s,%2$s,%3$s);',
			wp_json_encode( 'consent' ),
			wp_json_encode( 'update' ),
			$json
		);

		wp_print_inline_script_tag(
			$script,
			array(
				'data-consentaro-consent' => 'update',
			)
		);
	}

	/**
	 * JS-ready update payload (for REST / localize).
	 *
	 * @param array<string, string> $consents Consent map.
	 * @return array<string, string>
	 */
	public function formatUpdatePayload( array $consents ): array {
		return $this->sanitizeStates( $consents );
	}

	/**
	 * Keep only known keys with granted|denied.
	 *
	 * @param array<string, mixed> $states Raw states.
	 * @return array<string, string>
	 */
	public function sanitizeStates( array $states ): array {
		$clean = array();

		foreach ( self::TYPES as $type ) {
			$value = isset( $states[ $type ] ) ? (string) $states[ $type ] : 'denied';
			$clean[ $type ] = ( 'granted' === $value ) ? 'granted' : 'denied';
		}

		return $clean;
	}

	/**
	 * Accept-all preset.
	 *
	 * @return array<string, string>
	 */
	public function allGranted(): array {
		$states = array();
		foreach ( self::TYPES as $type ) {
			$states[ $type ] = 'granted';
		}
		return $states;
	}

	/**
	 * Deny-all preset (keeps functionality + security granted).
	 *
	 * @return array<string, string>
	 */
	public function allDenied(): array {
		// Built here, not from getDefaultStates(): a filter may start some visitors from "granted",
		// and their "Deny All" must still deny.
		$states = array();
		foreach ( self::TYPES as $type ) {
			$states[ $type ] = in_array( $type, array( 'functionality_storage', 'security_storage' ), true ) ? 'granted' : 'denied';
		}
		return $states;
	}
}
