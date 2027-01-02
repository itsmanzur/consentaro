<?php
/**
 * Frontend asset loader.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Admin\Settings;
use Consentaro\Compatibility\SharedPage;
use Consentaro\Core\ServiceContainer;
use Consentaro\Integration\GeoLocation;

/**
 * Conditional enqueue for banner CSS/JS.
 */
final class Assets {

	/**
	 * Container.
	 *
	 * @var ServiceContainer
	 */
	private ServiceContainer $container;

	/**
	 * Constructor.
	 *
	 * @param ServiceContainer $container Container.
	 */
	public function __construct( ServiceContainer $container ) {
		$this->container = $container;
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueueFrontend' ) );
	}

	/**
	 * Load banner assets only when needed.
	 */
	public function enqueueFrontend(): void {
		/** @var GeoLocation $geo */
		$geo = $this->container->get( 'geo_location' );
		/** @var Settings $settings_svc */
		$settings_svc = $this->container->get( 'settings' );
		if ( ! $geo->shouldShowBanner() && ! Banner::showsReopenButton( $settings_svc->getSettings() ) ) {
			return;
		}

		$this->enqueueBanner();
	}

	/**
	 * Enqueue banner CSS/JS (and script blocker). Safe to call more than once;
	 * also used by the [consentaro_settings] link when the banner itself is
	 * not shown because the visitor has already chosen.
	 */
	public function enqueueBanner(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$version = $this->getAssetVersion();

		wp_enqueue_style(
			'consentaro-banner',
			CONSENTARO_URL . 'assets/css/banner.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'consentaro-banner',
			CONSENTARO_URL . 'assets/js/banner.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'consentaro-banner',
			'consentaroAPI',
			array(
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'url'     => esc_url_raw( rest_url( 'consentaro/v1/consent' ) ),
				// Admin "preview as EU visitor": the banner must not record
				// real decisions or fire consent updates.
				'preview' => \Consentaro\Admin\Preview::isActive(),
				// The page was built for everyone: ask who this visitor is.
				'shared'  => SharedPage::isActive(),
			)
		);

		/** @var Settings $settings_svc */
		$settings_svc = $this->container->get( 'settings' );
		$settings     = $settings_svc->getSettings();

		if ( ! empty( $settings['script_blocking'] ) ) {
			$unblock_path = CONSENTARO_PATH . 'assets/js/script-unblock.js';
			$unblock_ver  = is_readable( $unblock_path ) ? (string) filemtime( $unblock_path ) : $version;

			wp_enqueue_script(
				'consentaro-script-unblock',
				CONSENTARO_URL . 'assets/js/script-unblock.js',
				array(),
				$unblock_ver,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Filemtime-based cache bust when possible.
	 */
	public function getAssetVersion(): string {
		$js = CONSENTARO_PATH . 'assets/js/banner.js';
		if ( is_readable( $js ) ) {
			return (string) filemtime( $js );
		}

		return CONSENTARO_VERSION;
	}
}
