<?php
/**
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Brain\Monkey\Functions;
use Consentaro\Consent\ConsentManager;
use Consentaro\Tests\TestCase;

/**
 * The policy-version hook must be invisible by default: a site that never
 * filters it keeps every existing visitor's saved choice.
 */
final class ConsentManagerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_unslash' )->returnArg( 1 );
		unset( $_COOKIE[ ConsentManager::COOKIE_NAME ] );
	}

	protected function tearDown(): void {
		unset( $_COOKIE[ ConsentManager::COOKIE_NAME ] );
		parent::tearDown();
	}

	/**
	 * Make the policy-version filter return a fixed value (replacing any earlier one).
	 *
	 * @param mixed $value Value to return.
	 */
	private function versionIs( $value ): void {
		$this->filterValue = $value;
		if ( ! $this->filterAdded ) {
			$this->filterAdded = true;
			// Brain Monkey records add_filter() but never runs the callback, so
			// stand in for apply_filters() directly.
			Functions\when( 'apply_filters' )->alias(
				function ( $tag, $default = null ) {
					return 'consentaro_policy_version' === $tag ? $this->filterValue : $default;
				}
			);
		}
	}

	/** @var mixed */
	private $filterValue = '1';

	/** @var bool */
	private bool $filterAdded = false;

	public function test_policy_version_defaults_to_one(): void {
		$this->assertSame( '1', ConsentManager::policyVersion() );
	}

	public function test_policy_version_is_sanitised_and_never_empty(): void {
		$this->versionIs( 'V 2!' );
		$this->assertSame( 'v2', ConsentManager::policyVersion() );

		$this->versionIs( '' );
		$this->assertSame( '1', ConsentManager::policyVersion() );

		$this->versionIs( array( 'x' ) );
		$this->assertSame( '1', ConsentManager::policyVersion() );
	}

	public function test_no_cookie_means_no_decision(): void {
		$this->assertFalse( ConsentManager::hasCurrentDecision() );
	}

	public function test_old_cookie_without_version_still_counts_by_default(): void {
		// Flat pre-rid shape and the rid shape, both written before versions existed.
		$_COOKIE[ ConsentManager::COOKIE_NAME ] = '{"ad_storage":"granted"}';
		$this->assertTrue( ConsentManager::hasCurrentDecision() );

		$_COOKIE[ ConsentManager::COOKIE_NAME ] = '{"rid":"abc","states":{"ad_storage":"granted"}}';
		$this->assertTrue( ConsentManager::hasCurrentDecision() );
	}

	public function test_bumping_the_version_invalidates_older_cookies(): void {
		$_COOKIE[ ConsentManager::COOKIE_NAME ] = '{"rid":"abc","v":"1","states":{"ad_storage":"granted"}}';
		$this->versionIs( '2' );

		$this->assertFalse( ConsentManager::hasCurrentDecision() );
	}

	public function test_cookie_saved_under_the_current_version_is_valid(): void {
		$_COOKIE[ ConsentManager::COOKIE_NAME ] = '{"rid":"abc","v":"2","states":{"ad_storage":"granted"}}';
		$this->versionIs( '2' );

		$this->assertTrue( ConsentManager::hasCurrentDecision() );
	}
}
