<?php
/**
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Tests\Unit;

use Consentaro\Consent\ConsentMode;
use Consentaro\Integration\WPConsentAPI;
use Consentaro\Tests\TestCase;

final class WPConsentAPITest extends TestCase {

	public function test_nothing_granted_allows_only_functional(): void {
		$this->assertSame(
			array(
				'functional'           => 'allow',
				'preferences'          => 'deny',
				'statistics'           => 'deny',
				'statistics-anonymous' => 'deny',
				'marketing'            => 'deny',
			),
			WPConsentAPI::mapStates( array() )
		);
	}

	public function test_all_granted_allows_every_category(): void {
		$all = WPConsentAPI::mapStates( ( new ConsentMode() )->allGranted() );

		$this->assertSame( array( 'allow' ), array_values( array_unique( $all ) ) );
	}

	public function test_analytics_only_does_not_allow_marketing(): void {
		$map = WPConsentAPI::mapStates( array( 'analytics_storage' => 'granted' ) );

		$this->assertSame( 'allow', $map['statistics'] );
		$this->assertSame( 'deny', $map['marketing'] );
		$this->assertSame( 'deny', $map['preferences'] );
	}

	public function test_personalization_maps_to_preferences(): void {
		$map = WPConsentAPI::mapStates( array( 'personalization_storage' => 'granted' ) );

		$this->assertSame( 'allow', $map['preferences'] );
		$this->assertSame( 'deny', $map['statistics'] );
		$this->assertSame( 'deny', $map['marketing'] );
	}

	public function test_analytics_covers_anonymous_statistics(): void {
		$map = WPConsentAPI::mapStates( array( 'analytics_storage' => 'granted' ) );

		$this->assertSame( 'allow', $map['statistics-anonymous'] );
	}

	public function test_marketing_needs_all_three_advertising_signals(): void {
		$ads = array(
			'ad_storage'         => 'granted',
			'ad_user_data'       => 'granted',
			'ad_personalization' => 'granted',
		);
		$this->assertSame( 'allow', WPConsentAPI::mapStates( $ads )['marketing'] );

		foreach ( array_keys( $ads ) as $signal ) {
			$partial            = $ads;
			$partial[ $signal ] = 'denied';
			$this->assertSame( 'deny', WPConsentAPI::mapStates( $partial )['marketing'], $signal );
		}
	}
}
