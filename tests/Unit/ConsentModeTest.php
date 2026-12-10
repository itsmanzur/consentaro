<?php
/**
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Brain\Monkey\Functions;
use Consentaro\Consent\ConsentMode;
use Consentaro\Tests\TestCase;

final class ConsentModeTest extends TestCase {

	public function test_sanitize_states_drops_unknown_keys(): void {
		$mode = new ConsentMode();

		$result = $mode->sanitizeStates(
			array(
				'ad_storage'      => 'granted',
				'not_a_real_type' => 'granted',
			)
		);

		$this->assertArrayNotHasKey( 'not_a_real_type', $result );
		$this->assertSame( array_keys( $result ), ConsentMode::TYPES );
	}

	public function test_sanitize_states_only_accepts_literal_granted_string(): void {
		$mode = new ConsentMode();

		$result = $mode->sanitizeStates(
			array(
				'ad_storage'              => 'granted',
				'analytics_storage'       => 'GRANTED', // wrong case — must not pass.
				'ad_user_data'            => true, // truthy but not the literal string — must not pass.
				'ad_personalization'      => 1,
				'functionality_storage'   => 'yes',
				'personalization_storage' => 'denied',
				// security_storage omitted entirely — must default to denied.
			)
		);

		$this->assertSame( 'granted', $result['ad_storage'] );
		$this->assertSame( 'denied', $result['analytics_storage'] );
		$this->assertSame( 'denied', $result['ad_user_data'] );
		$this->assertSame( 'denied', $result['ad_personalization'] );
		$this->assertSame( 'denied', $result['functionality_storage'] );
		$this->assertSame( 'denied', $result['personalization_storage'] );
		$this->assertSame( 'denied', $result['security_storage'] );
	}

	public function test_default_states_have_correct_granted_denied_split(): void {
		$mode    = new ConsentMode();
		$default = $mode->getDefaultStates();

		$this->assertSame(
			array(
				'ad_storage'              => 'denied',
				'analytics_storage'       => 'denied',
				'ad_user_data'            => 'denied',
				'ad_personalization'      => 'denied',
				'functionality_storage'   => 'granted',
				'personalization_storage' => 'denied',
				'security_storage'        => 'granted',
			),
			$default
		);
	}

	/** v1.7.0 output, byte for byte. */
	private const V170_DEFAULT = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("consent","default",{"ad_storage":"denied","analytics_storage":"denied","ad_user_data":"denied","ad_personalization":"denied","functionality_storage":"granted","personalization_storage":"denied","security_storage":"granted","wait_for_update":500});';

	private const EU = array( 'DE', 'FR', 'GB' );

	/**
	 * Renders the default script and returns the inline JS.
	 *
	 * @param array<string, mixed> $options Render options.
	 */
	private function render( array $options = array(), ?array $states = null ): string {
		$captured = '';
		Functions\when( 'wp_print_inline_script_tag' )->alias(
			static function ( string $js ) use ( &$captured ): void {
				$captured = $js;
			}
		);
		( new ConsentMode() )->renderDefaultScript( $states, $options );

		return $captured;
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function options( array $settings, ?string $country, array $regions = self::EU ): array {
		return ( new ConsentMode() )->buildOptions( $settings, $country, $regions );
	}

	public function test_default_settings_output_is_identical_to_v170(): void {
		$this->assertSame( self::V170_DEFAULT, $this->render() );
		// The settings-driven path with every new option at its default must match too.
		$settings = array(
			'consent_default_mode' => 'denied_everywhere',
			'geo_enabled'          => true,
			'url_passthrough'      => false,
			'ads_data_redaction'   => false,
			'wait_for_update_ms'   => 500,
		);
		$this->assertSame( self::V170_DEFAULT, $this->render( $this->options( $settings, 'US' ) ) );
	}

	public function test_url_passthrough_and_redaction_precede_default_command(): void {
		$both = $this->render( array( 'url_passthrough' => true, 'ads_data_redaction' => true ) );
		$this->assertStringContainsString( 'gtag("set","url_passthrough",true);gtag("set","ads_data_redaction",true);gtag("consent","default"', $both );

		$up = $this->render( array( 'url_passthrough' => true ) );
		$this->assertStringContainsString( 'gtag("set","url_passthrough",true);gtag("consent","default"', $up );
		$this->assertStringNotContainsString( 'ads_data_redaction', $up );

		$ads = $this->render( array( 'ads_data_redaction' => true ) );
		$this->assertStringContainsString( 'gtag("set","ads_data_redaction",true);gtag("consent","default"', $ads );
		$this->assertStringNotContainsString( 'url_passthrough', $ads );

		$this->assertSame( 0, strpos( $both, 'window.dataLayer' ) );
		$this->assertLessThan( strpos( $both, '"consent","default"' ), strpos( $both, '"set","url_passthrough"' ) );
	}

	public function test_wait_for_update_comes_from_setting_and_filter_still_overrides(): void {
		$this->assertStringContainsString( '"wait_for_update":1200', $this->render( array( 'wait_for_update_ms' => 1200 ) ) );

		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) {
				return 'consentaro_wait_for_update_ms' === $tag ? 50 : $value;
			}
		);
		$this->assertStringContainsString( '"wait_for_update":50', $this->render( array( 'wait_for_update_ms' => 1200 ) ) );
	}

	public function test_regional_mode_prints_granted_fallback_then_region_denied(): void {
		$settings = array( 'consent_default_mode' => 'regional', 'geo_enabled' => true );
		$js       = $this->render( $this->options( $settings, 'US' ) );

		$granted = '"ad_storage":"granted","analytics_storage":"granted","ad_user_data":"granted","ad_personalization":"granted","functionality_storage":"granted","personalization_storage":"granted","security_storage":"granted"';
		$denied  = '"ad_storage":"denied","analytics_storage":"denied","ad_user_data":"denied","ad_personalization":"denied","functionality_storage":"granted","personalization_storage":"denied","security_storage":"granted","region":["DE","FR","GB"],"wait_for_update":500';

		$this->assertSame(
			'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
			. 'gtag("consent","default",{' . $granted . '});'
			. 'gtag("consent","default",{' . $denied . '});',
			$js
		);
		$this->assertSame( 2, substr_count( $js, '"consent","default"' ) );
	}

	public function test_regional_codes_can_be_changed_with_filter(): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) {
				return 'consentaro_consent_mode_regions' === $tag ? array( 'de', 'US-CA' ) : $value;
			}
		);
		$opts = $this->options( array( 'consent_default_mode' => 'regional', 'geo_enabled' => true ), 'BR' );

		$this->assertSame( array( 'DE', 'US-CA' ), $opts['regions'] );
		$this->assertStringContainsString( '"region":["DE","US-CA"]', $this->render( $opts ) );
	}

	public function test_regional_setting_is_ignored_when_geo_is_off_or_country_unknown(): void {
		// The safety guarantee: saved 'regional' must never relax defaults here.
		$regional = array( 'consent_default_mode' => 'regional', 'geo_enabled' => true );

		$cases = array(
			'geo off'           => $this->options( array( 'consent_default_mode' => 'regional', 'geo_enabled' => false ), 'US' ),
			'geo flag missing'  => $this->options( array( 'consent_default_mode' => 'regional' ), 'US' ),
			'country unknown'   => $this->options( $regional, null ),
			'country empty'     => $this->options( $regional, '' ),
			'EU visitor'        => $this->options( $regional, 'DE' ),
			'EU lower case'     => $this->options( $regional, 'de' ),
			'default mode'      => $this->options( array( 'consent_default_mode' => 'denied_everywhere', 'geo_enabled' => true ), 'US' ),
			'garbage mode'      => $this->options( array( 'consent_default_mode' => 'REGIONAL ', 'geo_enabled' => true ), 'US' ),
		);

		foreach ( $cases as $label => $opts ) {
			$this->assertSame( array(), $opts['regions'], $label );
			$this->assertSame( self::V170_DEFAULT, $this->render( $opts ), $label );
		}
	}

	public function test_filter_cannot_make_an_eu_visitor_regional(): void {
		// Even if a filter drops DE from the list, the source list still guards it.
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) {
				return 'consentaro_consent_mode_regions' === $tag ? array( 'FR' ) : $value;
			}
		);
		$opts = $this->options( array( 'consent_default_mode' => 'regional', 'geo_enabled' => true ), 'DE' );
		$this->assertSame( array(), $opts['regions'] );
	}

	public function test_default_states_filter_still_applies_to_the_denied_map(): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) {
				if ( 'consentaro_default_consent_states' === $tag ) {
					$value['analytics_storage'] = 'granted';
				}
				return $value;
			}
		);
		$mode = new ConsentMode();
		$js   = $this->render( $this->options( array( 'consent_default_mode' => 'regional', 'geo_enabled' => true ), 'US' ), $mode->getDefaultStates() );

		$this->assertStringContainsString( '"analytics_storage":"granted","ad_user_data":"denied"', $js );
	}

	public function test_wait_for_update_clamps_and_rejects_garbage(): void {
		$this->assertSame( 0, ConsentMode::clampWait( -5 ) );
		$this->assertSame( 2000, ConsentMode::clampWait( 99999 ) );
		$this->assertSame( 750, ConsentMode::clampWait( '750' ) );
		$this->assertSame( 500, ConsentMode::clampWait( 'abc' ) );
	}

	public function test_deny_all_ignores_a_filter_that_grants_the_defaults(): void {
		add_filter(
			'consentaro_default_consent_states',
			static fn( array $states ): array => array_fill_keys( array_keys( $states ), 'granted' )
		);

		$denied = ( new ConsentMode() )->allDenied();

		$this->assertSame( 'denied', $denied['ad_storage'] );
		$this->assertSame( 'denied', $denied['analytics_storage'] );
		$this->assertSame( 'denied', $denied['ad_user_data'] );
		$this->assertSame( 'denied', $denied['ad_personalization'] );
		$this->assertSame( 'denied', $denied['personalization_storage'] );
		$this->assertSame( 'granted', $denied['functionality_storage'] );
		$this->assertSame( 'granted', $denied['security_storage'] );
	}

	public function test_all_granted_preset(): void {
		$mode = new ConsentMode();
		$all  = $mode->allGranted();

		foreach ( ConsentMode::TYPES as $type ) {
			$this->assertSame( 'granted', $all[ $type ] );
		}
	}
}
