<?php
/**
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Brain\Monkey\Functions;
use Consentaro\Admin\Settings;
use Consentaro\Admin\SiteStatus;
use Consentaro\Admin\ThemeColors;
use Consentaro\Core\ServiceContainer;
use Consentaro\Integration\EmbedBlocker;
use Consentaro\Integration\Services;
use Consentaro\Integration\TrackerSignatures;
use Consentaro\Scanner\Scanner;
use Consentaro\Tests\TestCase;

/**
 * Service catalogue, scanner reading, embed boxes and the Home checks.
 */
final class ServicesTest extends TestCase {

	/** @var array<string, mixed> */
	private array $stored = array();

	protected function setUp(): void {
		parent::setUp();
		$this->stored = array( 'enabled' => true );
		Functions\when( 'get_option' )->alias(
			fn( string $name, $default = false ) => 'consentaro_settings' === $name ? $this->stored : $default
		);
		Functions\when( 'update_option' )->alias(
			function ( string $name, $value ) {
				if ( 'consentaro_settings' === $name ) {
					$this->stored = $value;
				}
				return true;
			}
		);
		Functions\when( 'wp_parse_url' )->alias( static fn( $url, $part = -1 ) => parse_url( $url, $part ) );
		Functions\when( 'rest_url' )->returnArg();
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'wp_create_nonce' )->justReturn( 'n' );
		Functions\when( 'has_action' )->justReturn( false );
	}

	private function settings(): Settings {
		return new Settings( new ServiceContainer() );
	}

	private function embedBlocker(): EmbedBlocker {
		$c = new ServiceContainer();
		$c->set( 'settings', static fn( $x ) => new Settings( $x ) );
		return new EmbedBlocker( $c );
	}

	private const PAGE = '<script src="https://static.klaviyo.com/onsite/js/klaviyo.js"></script>
		<script type="text/plain" data-consentaro-category="marketing" data-consentaro-src="https://connect.facebook.net/en_US/fbevents.js"></script>
		<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>
		<script src="//widget.example.com/w.js"></script>
		<script src="https://js.stripe.com/v3/"></script>
		<script src="https://www.shop.test/app.js"></script>
		<script src="/local.js"></script>
		<template data-consentaro-embed-src><iframe src="https://www.youtube.com/embed/a"></iframe></template>
		<iframe src="https://player.vimeo.com/video/1"></iframe>';

	public function test_scanner_reads_services_and_flags_only_what_really_loads_early(): void {
		$r = ( new Scanner() )->analyzeHtml( self::PAGE, 'shop.test' );

		$this->assertEqualsCanonicalizing( array( 'klaviyo', 'meta_pixel', 'ga4', 'youtube', 'vimeo' ), array_values( $r['services'] ) );
		$this->assertEqualsCanonicalizing( array( 'klaviyo', 'vimeo' ), array_values( $r['early'] ) );
		$this->assertSame( array( 'widget.example.com' ), array_values( $r['unknown'] ) );
	}

	public function test_new_trackers_wait_by_default(): void {
		$this->assertSame( 'marketing', TrackerSignatures::categoryFor( 'https://static.klaviyo.com/onsite/js/klaviyo.js' ) );
		$this->assertSame( 'marketing', TrackerSignatures::categoryFor( '//js.hs-scripts.com/123.js' ) );
	}

	public function test_service_choice_moves_scripts_but_exact_override_wins(): void {
		$overrides = Services::overrides(
			array(
				'service_choices'  => array( 'klaviyo' => 'necessary', 'nope' => 'marketing', 'hotjar' => 'bogus' ),
				'script_overrides' => array( 'klaviyo.com/special' => 'analytics' ),
			)
		);

		$this->assertSame( 'necessary', TrackerSignatures::categoryFor( 'https://static.klaviyo.com/a.js', $overrides ) );
		$this->assertSame( 'analytics', TrackerSignatures::categoryFor( 'https://static.klaviyo.com/special/a.js', $overrides ) );
		$this->assertSame( 'analytics', TrackerSignatures::categoryFor( 'https://static.hotjar.com/a.js', $overrides ) );
	}

	public function test_resolve_reports_what_the_blocker_does(): void {
		$on = array( 'script_blocking' => true );
		$this->assertSame( 'waits', Services::resolve( 'klaviyo', $on )['state'] );
		$this->assertSame( 'limited', Services::resolve( 'ga4', $on )['state'] );
		$this->assertSame( 'waits', Services::resolve( 'youtube', $on )['state'] );
		$this->assertSame( 'always', Services::resolve( 'klaviyo', array( 'script_blocking' => false ) )['state'] );
		$this->assertSame( 'waits', Services::resolve( 'ga4', $on + array( 'service_choices' => array( 'ga4' => 'analytics' ) ) )['state'] );
		$this->assertSame( array( 'category' => 'necessary', 'state' => 'always' ), Services::resolve( 'youtube', $on + array( 'service_choices' => array( 'youtube' => 'necessary' ) ) ) );
	}

	public function test_embed_becomes_a_box_with_the_original_kept_inert(): void {
		$frame = '<iframe width="560" height="315" src="https://www.youtube.com/embed/a"></iframe>';
		$html  = $this->embedBlocker()->filterOutput( '<body><p>' . $frame . '</p><iframe src="https://shop.test/x"></iframe></body>' );

		$this->assertStringContainsString( '<template data-consentaro-embed-src>' . $frame . '</template>', $html );
		$this->assertStringContainsString( 'aspect-ratio:560 / 315', $html );
		$this->assertStringContainsString( '<iframe src="https://shop.test/x"></iframe>', $html );
		$this->assertStringEndsWith( '</script></body>', $html );
	}

	public function test_embed_text_inside_scripts_and_templates_is_left_alone(): void {
		$html = '<script>var a = \'<iframe src="https://www.youtube.com/embed/a"></iframe>\';</script><template><iframe src="https://www.youtube.com/embed/b"></iframe></template>';
		$this->assertSame( $html, $this->embedBlocker()->filterOutput( $html ) );
	}

	public function test_embed_the_owner_marked_as_needed_is_left_alone(): void {
		$this->stored['service_choices'] = array( 'youtube' => 'necessary' );
		$html                            = '<iframe src="https://www.youtube.com/embed/a"></iframe>';
		$this->assertSame( $html, $this->embedBlocker()->filterOutput( $html ) );
	}

	public function test_upgraded_site_keeps_its_look_and_skips_the_first_screen(): void {
		$this->stored = array( 'enabled' => true, 'banner' => array( 'position' => 'bottom' ) );
		$s            = $this->settings()->getSettings();

		$this->assertTrue( $s['welcome_done'] );
		$this->assertSame( 'bottom', $s['banner']['position'] );
		$this->assertFalse( $s['banner']['equal_buttons'] );
		$this->assertFalse( $s['banner']['reopen_button'] );
	}

	public function test_new_site_starts_with_equal_buttons_and_the_first_screen(): void {
		$this->stored = array();
		$s            = $this->settings()->getSettings();

		$this->assertFalse( $s['welcome_done'] );
		$this->assertTrue( $s['banner']['equal_buttons'] );
		$this->assertTrue( $s['banner']['reopen_button'] );
		$this->assertSame( 'bottom-left', $s['banner']['position'] );
	}

	public function test_save_validates_new_fields_and_partial_banner_keeps_the_rest(): void {
		$this->stored = array( 'enabled' => true, 'banner' => array( 'text' => 'Mine' ) );
		$out          = $this->settings()->saveSettings(
			array(
				'service_choices' => array( 'youtube' => 'necessary', 'bad' => 'marketing' ),
				'banner'          => array( 'equal_buttons' => true, 'position' => 'bottom-left' ),
			)
		);

		$this->assertSame( array( 'youtube' => 'necessary' ), $out['service_choices'] );
		$this->assertContains( 'service_choices.bad', $out['rejected'] );
		$this->assertTrue( $out['banner']['equal_buttons'] );
		$this->assertSame( 'bottom-left', $out['banner']['position'] );
		$this->assertSame( 'Mine', $out['banner']['text'] );
	}

	public function test_status_checks(): void {
		$settings = $this->settings()->getSettings();
		$status   = static fn( array $report ) => array_column( $report['checks'], 'status', 'id' );

		$never = $status( SiteStatus::build( $settings, null, array() ) );
		$this->assertSame( 'unknown', $never['trackers'] );
		$this->assertSame( 'fix', $never['equal'] );

		$scan = array( 'time' => 1, 'pages' => 1, 'services' => array( 'klaviyo' ), 'early' => array(), 'unknown' => array( 'w.example.com' ), 'signal' => 'ok' );
		$this->assertSame( 'fix', $status( SiteStatus::build( $settings, $scan, array() ) )['trackers'] );

		$settings['script_overrides'] = array( 'w.example.com' => 'marketing' );
		$report                       = SiteStatus::build( $settings, $scan, array( 'https://static.hotjar.com/x.js' => array() ) );
		$this->assertSame( array(), $report['unknown'] );
		$this->assertSame( 'ok', $status( $report )['trackers'] );
		$this->assertEqualsCanonicalizing( array( 'klaviyo', 'hotjar' ), array_column( $report['services'], 'id' ) );

		$scan['early'] = array( 'klaviyo' );
		$this->assertSame( 'fix', $status( SiteStatus::build( $settings, $scan, array() ) )['trackers'] );
	}

	public function test_theme_colours_are_readable_or_absent(): void {
		$this->assertNull( ThemeColors::pick( array(), array( 'default' => array( 'vivid-red' => '#cf2e2e' ) ) ) );

		$look = ThemeColors::pick(
			array(
				'color'    => array( 'background' => 'var(--wp--preset--color--base)', 'text' => '#eeeeee' ),
				'elements' => array( 'button' => array( 'color' => array( 'background' => 'var:preset|color|sun' ) ) ),
			),
			array( 'theme' => array( 'base' => '#fbf7ef', 'sun' => '#ffd400' ) )
		);
		$this->assertSame( '#fbf7ef', $look['bg'] );
		$this->assertSame( '#14231e', $look['text_color'], 'light text on a light background is replaced' );
		$this->assertSame( '#ffd400', $look['btn_primary_bg'] );
		$this->assertSame( '#14231e', $look['btn_primary_text'] );
	}
}
