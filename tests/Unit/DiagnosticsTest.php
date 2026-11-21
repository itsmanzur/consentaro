<?php
/**
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Consentaro\Consent\Diagnostics;
use Consentaro\Tests\TestCase;

final class DiagnosticsTest extends TestCase {

	private const DEFAULT_TAG = '<script data-consentaro-consent="default">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("consent","default",{"ad_storage":"denied","analytics_storage":"denied","ad_user_data":"denied","ad_personalization":"denied","wait_for_update":500});</script>';

	private const GTM_TAG = '<script data-consentaro-gtm="loaded">(function(w,d,s,l,i){j.src=\'https://www.googletagmanager.com/gtm.js?id=\'+i;})(window,document,\'script\',\'dataLayer\',"GTM-ABCD12");</script>';

	/** @return array<string, array{status: string, message: string, id: string}> */
	private function analyze( string $html, array $config = array() ): array {
		$out = array();
		foreach ( ( new Diagnostics() )->analyzeHtml( $html, $config ) as $row ) {
			$out[ $row['id'] ] = $row;
		}

		return $out;
	}

	private function page( string ...$head ): string {
		return '<html><head>' . implode( '', $head ) . '</head><body></body></html>';
	}

	public function test_correct_order_is_all_ok(): void {
		$r = $this->analyze( $this->page( self::DEFAULT_TAG, self::GTM_TAG ), array( 'gtm_id' => 'GTM-ABCD12' ) );

		foreach ( array( 'default_present', 'order', 'duplicate_default', 'v2_signals' ) as $id ) {
			$this->assertSame( 'ok', $r[ $id ]['status'], $id );
		}
		$this->assertSame( 'info', $r['gtm_id']['status'] );
		$this->assertSame( 'info', $r['summary']['status'] );
	}

	public function test_google_tag_before_default_is_an_error(): void {
		$r = $this->analyze( $this->page( self::GTM_TAG, self::DEFAULT_TAG ) );

		$this->assertSame( 'error', $r['order']['status'] );
	}

	public function test_gtag_js_or_config_before_default_is_an_error(): void {
		$js  = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';
		$cfg = '<script>gtag(\'config\',\'G-1\');</script>';

		$this->assertSame( 'error', $this->analyze( $this->page( $js, self::DEFAULT_TAG ) )['order']['status'] );
		$this->assertSame( 'error', $this->analyze( $this->page( $cfg, self::DEFAULT_TAG ) )['order']['status'] );
	}

	public function test_second_default_from_another_script_is_a_warning(): void {
		$other = '<script id="other">gtag( \'consent\', \'default\', {ad_storage:\'denied\'} );</script>';
		$r     = $this->analyze( $this->page( self::DEFAULT_TAG, $other ) );

		$this->assertSame( 'warn', $r['duplicate_default']['status'] );
		$this->assertStringNotContainsStringIgnoringCase( 'site kit', $r['duplicate_default']['message'] );
	}

	public function test_regional_double_default_from_consentaro_is_not_flagged(): void {
		$tag = '<script data-consentaro-consent="default">gtag("consent","default",{"ad_storage":"granted","analytics_storage":"granted","ad_user_data":"granted","ad_personalization":"granted"});gtag("consent","default",{"ad_storage":"denied","analytics_storage":"denied","ad_user_data":"denied","ad_personalization":"denied","region":["DE"]});</script>';

		$this->assertSame( 'ok', $this->analyze( $this->page( $tag ) )['duplicate_default']['status'] );
	}

	public function test_missing_default_is_an_error(): void {
		$r = $this->analyze( $this->page( '<title>x</title>' ) );

		$this->assertSame( 'error', $r['default_present']['status'] );
		$this->assertArrayNotHasKey( 'order', $r );
	}

	public function test_missing_v2_signal_is_reported(): void {
		$tag = '<script data-consentaro-consent="default">gtag("consent","default",{"ad_storage":"denied","analytics_storage":"denied"});</script>';
		$r   = $this->analyze( $this->page( $tag ) );

		$this->assertSame( 'error', $r['v2_signals']['status'] );
		$this->assertStringContainsString( 'ad_user_data', $r['v2_signals']['message'] );
		$this->assertStringContainsString( 'ad_personalization', $r['v2_signals']['message'] );
	}

	public function test_config_checks_describe_gtm_and_mode(): void {
		$r = $this->analyze(
			$this->page( self::DEFAULT_TAG ),
			array(
				'consent_default_mode' => 'regional',
				'geo_enabled'          => false,
				'url_passthrough'      => true,
			)
		);

		$this->assertStringContainsString( 'No GTM', $r['gtm_id']['message'] );
		$this->assertStringContainsString( 'inactive', $r['summary']['message'] );
		$this->assertStringContainsString( 'url_passthrough', $r['summary']['message'] );
	}
}
