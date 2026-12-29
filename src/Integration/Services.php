<?php
/**
 * Catalogue of the third-party services Consentaro knows by name.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns script and iframe addresses into names a site owner recognises, and
 * lets the owner decide per service (instead of per URL) what waits for
 * consent. The decision itself is stored in settings['service_choices'] as
 * service id => category, where "necessary" means "never hold back".
 */
final class Services {

	/**
	 * Category slug => plain-language name, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function categoryLabels(): array {
		return array(
			'analytics'       => __( 'Statistics', 'consentaro' ),
			'marketing'       => __( 'Marketing', 'consentaro' ),
			'personalization' => __( 'Personal touches', 'consentaro' ),
			'necessary'       => __( 'Needed for the site', 'consentaro' ),
		);
	}

	/**
	 * Service definitions.
	 *
	 * 'scripts'      URL fragments of <script src> files (lowercase).
	 * 'content'      Fragments of inline script bodies (case-sensitive).
	 * 'embeds'       URL fragments of <iframe src> embeds (lowercase).
	 * 'cookies'      Main cookies the service is known to set, for display.
	 * 'consent_mode' The service reads Google Consent Mode, so it may load
	 *                early without setting cookies.
	 *
	 * @return array<string, array{label: string, category: string, scripts: string[], content: string[], embeds: string[], cookies: string, consent_mode: bool}>
	 */
	public static function definitions(): array {
		$rows = array(
			// id => label, category, scripts, content, embeds, cookies, consent mode.
			'ga4'        => array( 'Google Analytics', 'analytics', array( 'googletagmanager.com/gtag/js', 'google-analytics.com', 'analytics.google.com' ), array(), array(), '_ga, _ga_*', true ),
			'gtm'        => array( 'Google Tag Manager', 'analytics', array( 'googletagmanager.com/gtm.js' ), array( 'googletagmanager.com/gtm.js' ), array(), '', true ),
			'google_ads' => array( 'Google Ads', 'marketing', array( 'googleadservices.com', 'googlesyndication.com', 'doubleclick.net' ), array(), array(), '_gcl_au, IDE', false ),
			'clarity'    => array( 'Microsoft Clarity', 'analytics', array( 'clarity.ms' ), array( 'clarity.ms/tag' ), array(), '_clck, _clsk', false ),
			'hotjar'     => array( 'Hotjar', 'analytics', array( 'hotjar.com' ), array( '_hjSettings' ), array(), '_hjSession_*', false ),
			'matomo'     => array( 'Matomo Cloud', 'analytics', array( 'matomo.cloud' ), array(), array(), '_pk_id, _pk_ses', false ),
			'plausible'  => array( 'Plausible', 'analytics', array( 'plausible.io' ), array(), array(), '', false ),
			'mixpanel'   => array( 'Mixpanel', 'analytics', array( 'mixpanel.com' ), array( 'mixpanel.init(' ), array(), 'mp_*', false ),
			'segment'    => array( 'Segment', 'analytics', array( 'segment.com' ), array(), array(), 'ajs_anonymous_id', false ),
			'fullstory'  => array( 'FullStory', 'analytics', array( 'fullstory.com' ), array(), array(), 'fs_uid', false ),
			'amplitude'  => array( 'Amplitude', 'analytics', array( 'amplitude.com' ), array( 'amplitude.getInstance(' ), array(), 'AMP_*', false ),
			'meta_pixel' => array( 'Meta Pixel (Facebook)', 'marketing', array( 'facebook.net' ), array( 'fbq(' ), array(), '_fbp', false ),
			'tiktok'     => array( 'TikTok Pixel', 'marketing', array( 'tiktok.com/i18n/pixel', 'analytics.tiktok.com' ), array( 'ttq.load(', 'ttq.track(' ), array(), '_ttp', false ),
			'pinterest'  => array( 'Pinterest Tag', 'marketing', array( 'pinterest.com/ct', 's.pinimg.com/ct', 'ct.pinterest.com' ), array( 'pintrk(' ), array(), '_pin_unauth', false ),
			'linkedin'   => array( 'LinkedIn Insight Tag', 'marketing', array( 'snap.licdn.com', 'px.ads.linkedin.com' ), array( '_linkedin_partner_id' ), array(), 'li_fat_id', false ),
			'x_pixel'    => array( 'X (Twitter) Pixel', 'marketing', array( 'ads-twitter.com', 'analytics.twitter.com' ), array( 'twq(' ), array(), '_twclid', false ),
			'ms_ads'     => array( 'Microsoft Advertising', 'marketing', array( 'bat.bing.com' ), array(), array(), '_uetsid, _uetvid', false ),
			'snapchat'   => array( 'Snapchat Pixel', 'marketing', array( 'sc-static.net' ), array(), array(), '_scid', false ),
			'klaviyo'    => array( 'Klaviyo', 'marketing', array( 'klaviyo.com' ), array( '_learnq' ), array(), '__kla_id', false ),
			'hubspot'    => array( 'HubSpot', 'marketing', array( 'js.hs-scripts.com', 'js.hs-analytics.net', 'js.hsadspixel.net' ), array( '_hsq' ), array(), 'hubspotutk, __hstc', false ),
			'mailchimp'  => array( 'Mailchimp', 'marketing', array( 'chimpstatic.com' ), array(), array(), '_mcid', false ),
			'omnisend'   => array( 'Omnisend', 'marketing', array( 'omnisnippet1.com' ), array(), array(), 'omnisendSessionID', false ),
			'criteo'     => array( 'Criteo', 'marketing', array( 'criteo.com' ), array(), array(), 'cto_bundle', false ),
			'taboola'    => array( 'Taboola', 'marketing', array( 'taboola.com' ), array(), array(), 't_gid', false ),
			'outbrain'   => array( 'Outbrain', 'marketing', array( 'outbrain.com' ), array(), array(), '', false ),
			'intercom'   => array( 'Intercom', 'personalization', array( 'intercom.io' ), array( 'Intercom(' ), array(), 'intercom-id-*', false ),
			'crisp'      => array( 'Crisp chat', 'personalization', array( 'crisp.chat' ), array(), array(), 'crisp-client*', false ),
			'drift'      => array( 'Drift chat', 'personalization', array( 'drift.com', 'js.driftt.com' ), array(), array(), 'drift_aid', false ),
			'youtube'    => array( 'YouTube videos', 'marketing', array(), array(), array( 'youtube.com/embed', 'youtube-nocookie.com/embed' ), 'VISITOR_INFO1_LIVE, YSC', false ),
			'vimeo'      => array( 'Vimeo videos', 'analytics', array(), array(), array( 'player.vimeo.com' ), 'vuid', false ),
			'gmaps'      => array( 'Google Maps', 'personalization', array(), array(), array( 'google.com/maps/embed', 'maps.google.com' ), 'NID', false ),
			'social'     => array( __( 'Social media posts', 'consentaro' ), 'marketing', array(), array(), array( 'facebook.com/plugins', 'instagram.com/p/', 'instagram.com/reel/', 'platform.twitter.com', 'tiktok.com/embed' ), '', false ),
			'audio'      => array( __( 'Spotify and SoundCloud players', 'consentaro' ), 'marketing', array(), array(), array( 'open.spotify.com/embed', 'w.soundcloud.com/player' ), 'sp_t', false ),
		);

		$defs = array();
		foreach ( $rows as $id => $row ) {
			$defs[ $id ] = array(
				'label'        => $row[0],
				'category'     => $row[1],
				'scripts'      => $row[2],
				'content'      => $row[3],
				'embeds'       => $row[4],
				'cookies'      => $row[5],
				'consent_mode' => $row[6],
			);
		}

		/**
		 * Filters the services Consentaro recognises by name.
		 *
		 * @param array<string, array<string, mixed>> $defs Service id => definition.
		 */
		$filtered = apply_filters( 'consentaro_services', $defs );

		return is_array( $filtered ) ? $filtered : $defs;
	}

	/**
	 * Keep only known services and valid categories.
	 *
	 * @param mixed $raw Candidate map.
	 * @return array<string, string>
	 */
	public static function sanitizeChoices( $raw ): array {
		$defs = self::definitions();
		$out  = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $category ) {
			$id       = sanitize_key( (string) $id );
			$category = is_scalar( $category ) ? sanitize_key( (string) $category ) : '';
			if ( isset( $defs[ $id ] ) && TrackerSignatures::isValidCategory( $category ) ) {
				$out[ $id ] = $category;
			}
		}

		return $out;
	}

	/**
	 * Script identifier => category map for TrackerSignatures. An override for
	 * one exact script wins over the choice made for its whole service.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return array<string, string>
	 */
	public static function overrides( array $settings ): array {
		$overrides = is_array( $settings['script_overrides'] ?? null ) ? $settings['script_overrides'] : array();
		$defs      = self::definitions();

		foreach ( self::sanitizeChoices( $settings['service_choices'] ?? array() ) as $id => $category ) {
			foreach ( $defs[ $id ]['scripts'] as $fragment ) {
				$overrides += array( $fragment => $category );
			}
		}

		return $overrides;
	}

	/**
	 * Inline-code fragment => category, for services the owner decided about.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return array<string, string>
	 */
	public static function contentOverrides( array $settings ): array {
		$defs = self::definitions();
		$out  = array();
		foreach ( self::sanitizeChoices( $settings['service_choices'] ?? array() ) as $id => $category ) {
			foreach ( $defs[ $id ]['content'] as $fragment ) {
				$out[ $fragment ] = $category;
			}
		}

		return $out;
	}

	/**
	 * What really happens to a service with the current settings.
	 *
	 * @param string               $id       Service id.
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return array{category: string, state: string} state: waits | limited | always.
	 */
	public static function resolve( string $id, array $settings ): array {
		$def     = self::definitions()[ $id ];
		$choices = self::sanitizeChoices( $settings['service_choices'] ?? array() );
		$blocks  = ! empty( $settings['script_blocking'] );

		if ( isset( $choices[ $id ] ) ) {
			$category = $choices[ $id ];
			$held     = 'necessary' !== $category;
		} elseif ( ! empty( $def['embeds'] ) ) {
			$category = $def['category'];
			$held     = true;
		} else {
			// Ask the blocker's own rules, so this page can never claim more than the blocker does.
			$actual   = 'necessary';
			foreach ( $def['scripts'] as $fragment ) {
				$actual = TrackerSignatures::categoryFor( $fragment, self::overrides( $settings ) );
				if ( 'necessary' === $actual ) {
					break;
				}
			}
			$held     = 'necessary' !== $actual;
			$category = $held ? $actual : $def['category'];
		}

		if ( $held && $blocks ) {
			$state = 'waits';
		} elseif ( ! empty( $def['consent_mode'] ) && 'necessary' !== $category ) {
			$state = 'limited';
		} else {
			$state = 'always';
		}

		return array(
			'category' => $category,
			'state'    => $state,
		);
	}

	/**
	 * Services whose embeds must wait: id => label, category, URL fragments.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return array<string, array{label: string, category: string, embeds: string[]}>
	 */
	public static function heldEmbeds( array $settings ): array {
		$out = array();
		foreach ( self::definitions() as $id => $def ) {
			if ( empty( $def['embeds'] ) ) {
				continue;
			}
			$now = self::resolve( (string) $id, $settings );
			if ( 'waits' === $now['state'] ) {
				$out[ $id ] = array(
					'label'    => (string) $def['label'],
					'category' => $now['category'],
					'embeds'   => array_map( 'strtolower', $def['embeds'] ),
				);
			}
		}

		return $out;
	}
}
