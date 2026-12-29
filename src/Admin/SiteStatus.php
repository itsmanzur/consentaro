<?php
/**
 * Everything the Home and Services screens say about this site.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Integration\Services;
use Consentaro\Scanner\Scanner;

/**
 * Combines the last scan, what the script blocker has seen on real visits and
 * the current settings. Pure read: nothing is requested or stored here.
 */
final class SiteStatus {

	/**
	 * Build the report.
	 *
	 * @param array<string, mixed>      $settings Normalized settings.
	 * @param array<string, mixed>|null $scan     Scanner::last().
	 * @param array<string, mixed>      $detected Option consentaro_detected_scripts.
	 * @return array<string, mixed>
	 */
	public static function build( array $settings, ?array $scan, array $detected ): array {
		$services = self::services( $settings, $scan, $detected );
		$unknown  = self::unknown( $settings, $scan );

		return array(
			'scan'     => null === $scan ? null : array(
				'time'  => (int) $scan['time'],
				'pages' => (int) ( $scan['pages'] ?? 0 ),
			),
			'services' => $services,
			'unknown'  => $unknown,
			'cookies'  => null === $scan ? array() : array_values( (array) ( $scan['cookies'] ?? array() ) ),
			'checks'   => self::checks( $settings, $scan, $services, $unknown ),
		);
	}

	/**
	 * Services found, with what happens to each.
	 *
	 * @param array<string, mixed>      $settings Normalized settings.
	 * @param array<string, mixed>|null $scan     Last scan.
	 * @param array<string, mixed>      $detected Scripts seen on real visits.
	 * @return array<int, array<string, mixed>>
	 */
	private static function services( array $settings, ?array $scan, array $detected ): array {
		$defs  = Services::definitions();
		$found = array();
		foreach ( null === $scan ? array() : (array) ( $scan['services'] ?? array() ) as $id ) {
			$found[ (string) $id ] = true;
		}
		foreach ( array_keys( $detected ) as $identifier ) {
			foreach ( $defs as $id => $def ) {
				foreach ( $def['scripts'] as $fragment ) {
					if ( false !== strpos( strtolower( (string) $identifier ), $fragment ) ) {
						$found[ $id ] = true;
					}
				}
			}
		}
		if ( '' !== (string) ( $settings['gtm_id'] ?? '' ) ) {
			$found['gtm'] = true;
		}

		$choices = Services::sanitizeChoices( $settings['service_choices'] ?? array() );
		$early   = null === $scan ? array() : (array) ( $scan['early'] ?? array() );
		$out     = array();
		foreach ( $defs as $id => $def ) {
			if ( ! isset( $found[ $id ] ) ) {
				continue;
			}
			$now = Services::resolve( (string) $id, $settings );
			// Consentaro's own Tag Manager loader waits for the choice by itself.
			if ( 'gtm' === $id && '' !== (string) ( $settings['gtm_id'] ?? '' ) && ! in_array( 'gtm', null === $scan ? array() : (array) ( $scan['services'] ?? array() ), true ) ) {
				$now['state'] = 'waits';
			}
			$out[] = array(
				'id'       => (string) $id,
				'label'    => (string) $def['label'],
				'category' => $now['category'],
				'state'    => $now['state'],
				'choice'   => $choices[ $id ] ?? '',
				'cookies'  => (string) $def['cookies'],
				'embed'    => ! empty( $def['embeds'] ),
				'leaked'   => 'waits' === $now['state'] && in_array( $id, $early, true ),
			);
		}

		return $out;
	}

	/**
	 * Script hosts nobody has classified yet.
	 *
	 * @param array<string, mixed>      $settings Normalized settings.
	 * @param array<string, mixed>|null $scan     Last scan.
	 * @return string[]
	 */
	private static function unknown( array $settings, ?array $scan ): array {
		$overrides = is_array( $settings['script_overrides'] ?? null ) ? $settings['script_overrides'] : array();

		return array_values(
			array_filter(
				null === $scan ? array() : array_map( 'strval', (array) ( $scan['unknown'] ?? array() ) ),
				static function ( string $host ) use ( $overrides ): bool {
					foreach ( array_keys( $overrides ) as $needle ) {
						if ( false !== strpos( 'https://' . $host . '/', strtolower( (string) $needle ) ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * The short list on Home. status: ok | fix | unknown.
	 *
	 * @param array<string, mixed>             $settings Normalized settings.
	 * @param array<string, mixed>|null        $scan     Last scan.
	 * @param array<int, array<string, mixed>> $services Services found.
	 * @param string[]                         $unknown  Unclassified hosts.
	 * @return array<int, array{id: string, status: string}>
	 */
	private static function checks( array $settings, ?array $scan, array $services, array $unknown ): array {
		$banner  = is_array( $settings['banner'] ?? null ) ? $settings['banner'] : array();
		$leaking = array_filter(
			$services,
			static function ( array $service ): bool {
				return ! empty( $service['leaked'] ) || ( 'always' === $service['state'] && 'necessary' !== $service['category'] );
			}
		);

		$row = static function ( string $id, ?bool $ok ): array {
			return array(
				'id'     => $id,
				'status' => null === $ok ? 'unknown' : ( $ok ? 'ok' : 'fix' ),
			);
		};

		return array(
			$row( 'enabled', ! empty( $settings['enabled'] ) ),
			$row( 'trackers', null === $scan ? null : ( empty( $leaking ) && empty( $unknown ) ) ),
			$row( 'signal', null === $scan ? null : 'ok' === ( $scan['signal'] ?? '' ) ),
			$row( 'equal', ! empty( $banner['equal_buttons'] ) ),
			$row( 'reopen', ! empty( $banner['reopen_button'] ) ),
			$row( 'privacy', (int) ( $banner['privacy_page_id'] ?? 0 ) > 0 || '' !== (string) ( $banner['privacy_url'] ?? '' ) ),
		);
	}
}
