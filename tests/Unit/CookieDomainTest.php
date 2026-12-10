<?php
/**
 * Which domains the consent cookie may be shared on.
 *
 * @package Consentaro
 */

use Consentaro\Consent\CookieStorage;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Consentaro\Consent\CookieStorage
 */
final class CookieDomainTest extends TestCase {

	public function test_parent_domain_or_the_host_itself_is_accepted(): void {
		$this->assertSame( 'example.com', CookieStorage::cleanDomain( '.Example.com', 'shop.example.com' ) );
		$this->assertSame( 'example.com', CookieStorage::cleanDomain( 'example.com', 'example.com' ) );
		$this->assertSame( 'example.co.uk', CookieStorage::cleanDomain( 'example.co.uk', 'shop.example.co.uk' ) );
	}

	public function test_other_sites_shared_suffixes_and_junk_are_refused(): void {
		$this->assertSame( '', CookieStorage::cleanDomain( 'other.com', 'shop.example.com' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( 'ample.com', 'example.com' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( 'co.uk', 'shop.example.co.uk' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( 'com.bd', 'shop.example.com.bd' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( 'com', 'example.com' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( "example.com; x=1", 'example.com' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( '1.1', '192.168.1.1' ) );
		$this->assertSame( '', CookieStorage::cleanDomain( array( 'example.com' ), 'example.com' ) );
	}
}
