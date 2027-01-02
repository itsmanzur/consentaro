<?php
/**
 * Pages built the same for every visitor (page caches).
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Brain\Monkey\Functions;
use Consentaro\Compatibility\SharedPage;
use Consentaro\Consent\ConsentManager;
use Consentaro\Integration\GeoLocation;
use Consentaro\Tests\TestCase;

final class SharedPageTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->forget();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET                      = array();
		foreach ( array( 'is_admin', 'wp_doing_ajax', 'wp_doing_cron', 'is_feed', 'is_user_logged_in' ) as $no ) {
			Functions\when( $no )->justReturn( false );
		}
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_key' )->alias( static fn( $v ) => strtolower( (string) $v ) );
		Functions\when( 'did_action' )->justReturn( 1 );
		Functions\when( 'get_option' )->justReturn( array( 'enabled' => true ) );
	}

	protected function tearDown(): void {
		$this->forget();
		unset( $_COOKIE[ ConsentManager::COOKIE_NAME ], $_SERVER['REQUEST_METHOD'] );
		parent::tearDown();
	}

	/**
	 * A cache is reported, and the visitor is in Bangladesh (needs no banner).
	 */
	private function siteHasCache(): void {
		$answers = array(
			'consentaro_shared_pages'     => true,
			'consentaro_user_geo_country' => 'BD',
		);
		Functions\when( 'apply_filters' )->alias( static fn( string $tag, $value = null ) => $answers[ $tag ] ?? $value );
	}

	private function forget(): void {
		$p = new \ReflectionProperty( SharedPage::class, 'active' );
		$p->setAccessible( true );
		$p->setValue( null, null );
	}

	public function test_off_without_a_page_cache(): void {
		$this->assertFalse( SharedPage::isActive() );
	}

	public function test_every_visitor_gets_the_undecided_page(): void {
		$this->siteHasCache();
		$_COOKIE[ ConsentManager::COOKIE_NAME ] = '{"v":"1","states":{"ad_storage":"granted"}}';

		$this->assertTrue( SharedPage::isActive() );
		$this->assertFalse( ConsentManager::hasCurrentDecision() );
		$this->assertNull( ( new GeoLocation() )->getCountryCode() );
		$this->assertTrue( ( new GeoLocation() )->shouldShowBanner() );
	}

	public function test_not_for_logged_in_users_or_form_posts(): void {
		$this->siteHasCache();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertFalse( SharedPage::isActive() );

		$this->forget();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$this->assertFalse( SharedPage::isActive() );
	}

	public function test_not_for_the_checkout(): void {
		$this->siteHasCache();
		Functions\when( 'is_checkout' )->justReturn( true );
		$this->assertFalse( SharedPage::isActive() );
	}

	public function test_undecided_before_the_main_query(): void {
		Functions\when( 'did_action' )->justReturn( 0 );
		$this->assertFalse( SharedPage::isActive() );
	}
}
