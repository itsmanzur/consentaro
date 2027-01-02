<?php
/**
 * Admin settings page (React mount).
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Consent\ConsentMode;
use Consentaro\Core\ServiceContainer;
use Consentaro\Frontend\Banner;
use Consentaro\Integration\EmbedBlocker;
use Consentaro\Integration\Services;
use Consentaro\Integration\TrackerSignatures;

/**
 * Registers Consentaro menu and enqueues React admin.
 */
final class Settings {

	/**
	 * GTM container id shape. Mirrored client-side in GeneralTab.js.
	 */
	public const GTM_PATTERN = '/^GTM-[A-Z0-9]{4,10}$/';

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
	 * Hook registration.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'registerMenu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueueAdmin' ) );
		add_action( 'admin_init', array( $this, 'maybeRedirectAfterActivation' ) );
		add_action( 'admin_init', array( $this, 'syncTranslatableStrings' ) );
	}

	/**
	 * Re-registers banner.text with WPML / Polylang on every wp-admin page
	 * load, as a backstop alongside the saveSettings() call.
	 *
	 * Both plugins' registration APIs only do anything when is_admin() is
	 * true (Polylang's PLL_ADMIN constant is explicitly gated on it), but
	 * Consentaro's admin UI saves via a REST XHR from its React app, not a
	 * classic wp-admin form POST — and a REST request is not is_admin().
	 * Without this, the saveSettings() registration call would silently
	 * never actually register anything with either plugin. This hook means
	 * the current value still reaches String Translation the next time an
	 * admin loads any wp-admin screen after saving.
	 */
	public function syncTranslatableStrings(): void {
		$settings = $this->getSettings();
		$text     = (string) ( $settings['banner']['text'] ?? '' );

		if ( '' !== $text ) {
			$this->registerTranslatableStrings( $text );
		}

		$this->registerTranslatableLabels( is_array( $settings['banner'] ?? null ) ? $settings['banner'] : array() );
	}

	/**
	 * One-time redirect to the first screen right after activation, so a new
	 * admin sees the finished banner instead of having to find the menu.
	 */
	public function maybeRedirectAfterActivation(): void {
		// WP-CLI runs admin_init too; leaving from there would end its command.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		if ( ! get_transient( 'consentaro_activation_redirect' ) ) {
			return;
		}

		delete_transient( 'consentaro_activation_redirect' );

		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=consentaro' ) );
		exit;
	}

	/**
	 * Top-level menu.
	 */
	public function registerMenu(): void {
		add_menu_page(
			'Consentaro',
			'Consentaro',
			'manage_options',
			'consentaro',
			array( $this, 'renderPage' ),
			'dashicons-privacy',
			30
		);
	}

	/**
	 * React mount point.
	 */
	public function renderPage(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div id="consentaro-admin"></div>';
	}

	/**
	 * Load built admin assets only on our screen.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueueAdmin( string $hook ): void {
		if ( 'toplevel_page_consentaro' !== $hook ) {
			return;
		}

		$asset_file = CONSENTARO_PATH . 'assets/build/admin.asset.php';
		$asset      = is_readable( $asset_file )
			? include $asset_file
			: array(
				'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
				'version'      => CONSENTARO_VERSION,
			);

		wp_enqueue_style( 'wp-components' );

		$css_candidates = array(
			'assets/build/style-admin.css',
			'assets/build/admin.css',
			'assets/js/style-admin.css',
		);
		foreach ( $css_candidates as $rel ) {
			if ( is_readable( CONSENTARO_PATH . $rel ) ) {
				wp_enqueue_style(
					'consentaro-admin',
					CONSENTARO_URL . $rel,
					array( 'wp-components' ),
					(string) ( $asset['version'] ?? CONSENTARO_VERSION )
				);
				break;
			}
		}

		wp_enqueue_script(
			'consentaro-admin',
			CONSENTARO_URL . 'assets/build/admin.js',
			$asset['dependencies'] ?? array(),
			(string) ( $asset['version'] ?? CONSENTARO_VERSION ),
			true
		);

		wp_set_script_translations( 'consentaro-admin', 'consentaro', CONSENTARO_PATH . 'languages' );

		wp_localize_script(
			'consentaro-admin',
			'consentaroAdmin',
			array(
				'root'           => esc_url_raw( rest_url( 'consentaro/v1' ) ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				// Empty unless an add-on (Consentaro Pro) provides a log screen.
				'consentLogUrl'  => esc_url_raw( (string) apply_filters( 'consentaro_consent_log_admin_url', '' ) ),
				'previewUrl'     => esc_url_raw( Preview::url() ),
				'privacyPageUrl' => esc_url_raw( (string) get_privacy_policy_url() ),
				'privacyPageId'  => (int) get_option( 'wp_page_for_privacy_policy' ),
				'homeUrl'        => esc_url_raw( home_url( '/' ) ),
				'pages'          => $this->publishedPages(),
				'defaults'       => array(
					'text'            => self::defaultBannerText(),
					'label_accept'    => self::defaultLabel( 'accept' ),
					'label_deny'      => self::defaultLabel( 'deny' ),
					'label_customize' => self::defaultLabel( 'customize' ),
				),
				'freshBanner'    => self::freshBanner(),
				'themeColors'    => ThemeColors::detect(),
				'categories'     => Services::categoryLabels(),
				'embedsInPro'    => EmbedBlocker::handledByPro(),
				'proUrl'         => self::proUrl(),
			)
		);
	}

	/**
	 * Page that describes Consentaro Pro. Home shows its (dismissible) card
	 * only when there is such a page and Pro is not already installed.
	 */
	private static function proUrl(): string {
		if ( defined( 'CONSENTARO_PRO_VERSION' ) ) {
			return '';
		}

		/**
		 * Filters the address of the Consentaro Pro page. Empty hides the card.
		 *
		 * @param string $url URL.
		 */
		return esc_url_raw( (string) apply_filters( 'consentaro_pro_url', '' ) );
	}

	/**
	 * Published pages for the privacy-policy picker (id + title only,
	 * capped so a huge site can't bloat the admin payload).
	 *
	 * @return array<int, array{id: int, title: string}>
	 */
	private function publishedPages(): array {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$out = array();
		foreach ( $pages as $page ) {
			$out[] = array(
				'id'    => (int) $page->ID,
				'title' => '' !== $page->post_title ? $page->post_title : __( '(no title)', 'consentaro' ),
			);
		}

		return $out;
	}

	/**
	 * Normalized settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function getSettings(): array {
		$defaults = array(
			'enabled'          => true,
			'gtm_id'           => '',
			'geo_enabled'      => true,
			'cf_trusted'       => false,
			'script_blocking'  => true,
			'script_overrides' => array(),
			'consent_log_enabled'   => false,
			'consent_expiry_months' => 12,
			'consent_default_mode'  => ConsentMode::MODE_DENIED,
			'url_passthrough'       => false,
			'ads_data_redaction'    => false,
			'wait_for_update_ms'    => ConsentMode::DEFAULT_WAIT_MS,
			'gtm_skipped'      => false,
			'banner_confirmed' => false,
			'setup_tested'     => false,
			'setup_complete'   => false,
			'service_choices'  => array(),
			'welcome_done'     => true,
			'pro_card_hidden'  => false,
			'banner'           => array(
				'position'           => 'bottom',
				'title'              => '',
				'equal_buttons'      => false,
				'reopen_button'      => false,
				'text'               => self::defaultBannerText(),
				'privacy_page_id'    => 0,
				'privacy_url'        => '',
				'label_accept'       => self::defaultLabel( 'accept' ),
				'label_deny'         => self::defaultLabel( 'deny' ),
				'label_customize'    => self::defaultLabel( 'customize' ),
				'bg'                 => '#ffffff',
				'text_color'         => '#1a1a1a',
				'btn_primary_bg'     => '#0E7C66',
				'btn_primary_text'   => '#ffffff',
				'btn_secondary_bg'   => '#f0f0f1',
				'btn_secondary_text' => '#1a1a1a',
				'border_radius'      => 8,
				'btn_border_radius'  => 4,
				'btn_layout'         => 'inline',
				'btn_align'          => 'left',
				'font_size'          => 13,
			),
		);

		$stored = get_option( 'consentaro_settings', array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		// Nothing saved yet: the look and first-run state of a new install.
		// A site that saved settings under an earlier version keeps its look;
		// Home offers the newer options instead of switching them on silently.
		if ( empty( $stored ) ) {
			$defaults['welcome_done'] = false;
			$defaults['banner']       = array_merge( $defaults['banner'], self::freshBanner() );
		}

		$merged                    = array_merge( $defaults, $stored );
		$merged['banner']          = array_merge( $defaults['banner'], is_array( $stored['banner'] ?? null ) ? $stored['banner'] : array() );
		$merged['script_overrides'] = is_array( $merged['script_overrides'] ?? null ) ? $merged['script_overrides'] : array();
		$merged['service_choices']  = is_array( $merged['service_choices'] ?? null ) ? $merged['service_choices'] : array();

		// Anything but the literal 'regional' (or a bad wait value) falls back to the safe default.
		$merged['consent_default_mode'] = ConsentMode::MODE_REGIONAL === $merged['consent_default_mode'] ? ConsentMode::MODE_REGIONAL : ConsentMode::MODE_DENIED;
		$merged['url_passthrough']      = ! empty( $merged['url_passthrough'] );
		$merged['ads_data_redaction']   = ! empty( $merged['ads_data_redaction'] );
		$merged['wait_for_update_ms']   = ConsentMode::clampWait( $merged['wait_for_update_ms'] );

		// A stored empty string must never blank the banner copy or a button.
		if ( '' === trim( (string) $merged['banner']['text'] ) ) {
			$merged['banner']['text'] = self::defaultBannerText();
		}
		foreach ( array( 'accept', 'deny', 'customize' ) as $label_key ) {
			if ( '' === trim( (string) $merged['banner'][ 'label_' . $label_key ] ) ) {
				$merged['banner'][ 'label_' . $label_key ] = self::defaultLabel( $label_key );
			}
		}

		return $merged;
	}

	/**
	 * Default banner copy (also what the frontend falls back to).
	 */
	public static function defaultBannerText(): string {
		return __( 'We would like to use cookies to measure visits and show relevant ads. The site works either way.', 'consentaro' );
	}

	/**
	 * Banner settings of a new install: a card with a heading, two equal
	 * buttons and a way back. Copy is left out so it stays translatable.
	 *
	 * @return array<string, mixed>
	 */
	public static function freshBanner(): array {
		return array(
			'position'           => 'bottom-left',
			'title'              => __( 'Your choice about cookies', 'consentaro' ),
			'equal_buttons'      => true,
			'reopen_button'      => true,
			'bg'                 => '#ffffff',
			'text_color'         => '#14231e',
			'btn_primary_bg'     => '#0E7C66',
			'btn_primary_text'   => '#ffffff',
			'btn_secondary_bg'   => '#0E7C66',
			'btn_secondary_text' => '#ffffff',
			'border_radius'      => 16,
			'btn_border_radius'  => 8,
			'btn_layout'         => 'inline',
			'btn_align'          => 'left',
			'font_size'          => 15,
		);
	}

	/**
	 * Default button label.
	 *
	 * @param string $key 'accept' | 'deny' | 'customize'.
	 */
	public static function defaultLabel( string $key ): string {
		switch ( $key ) {
			case 'deny':
				return __( 'Reject all', 'consentaro' );
			case 'customize':
				return __( 'Choose what to allow', 'consentaro' );
			default:
				return __( 'Accept all', 'consentaro' );
		}
	}

	/**
	 * Setup checklist state. Derived from saved settings, so it can never
	 * drift from what is actually configured.
	 *
	 * @param array<string, mixed> $settings Normalized settings (getSettings()).
	 * @return array{items: array<int, array{id: string, done: bool}>, done: int, total: int, complete: bool}
	 */
	public function getSetupStatus( array $settings ): array {
		$banner = is_array( $settings['banner'] ?? null ) ? $settings['banner'] : array();
		$gtm    = (string) ( $settings['gtm_id'] ?? '' );

		$items = array(
			array(
				'id'   => 'gtm',
				'done' => 1 === preg_match( self::GTM_PATTERN, $gtm ) || ! empty( $settings['gtm_skipped'] ),
			),
			array(
				'id'   => 'text',
				'done' => ! empty( $settings['banner_confirmed'] )
					|| trim( (string) ( $banner['text'] ?? '' ) ) !== self::defaultBannerText(),
			),
			array(
				'id'   => 'privacy',
				'done' => ( (int) ( $banner['privacy_page_id'] ?? 0 ) > 0 ) || '' !== (string) ( $banner['privacy_url'] ?? '' ),
			),
			array(
				'id'   => 'test',
				'done' => ! empty( $settings['setup_tested'] ),
			),
		);

		$done = count( array_filter( array_column( $items, 'done' ) ) );

		return array(
			'items'    => $items,
			'done'     => $done,
			'total'    => count( $items ),
			'complete' => count( $items ) === $done,
		);
	}

	/**
	 * Single source of truth for the "is Consentaro on" flag — used by
	 * ConsentManager, WooCommerce, and ScriptBlocker instead of each reading
	 * (and re-deriving the same default-true fallback for) the raw option.
	 */
	public function isEnabled(): bool {
		return ! empty( $this->getSettings()['enabled'] );
	}

	/**
	 * Persist settings.
	 *
	 * @param array<string, mixed> $data Incoming data.
	 * @return array<string, mixed>
	 */
	public function saveSettings( array $data ): array {
		$current  = $this->getSettings();
		$previous = $current;
		$rejected = array();

		if ( isset( $data['enabled'] ) ) {
			$current['enabled'] = (bool) $data['enabled'];
		}
		if ( isset( $data['geo_enabled'] ) ) {
			$current['geo_enabled'] = (bool) $data['geo_enabled'];
		}
		if ( isset( $data['cf_trusted'] ) ) {
			$current['cf_trusted'] = (bool) $data['cf_trusted'];
		}
		if ( isset( $data['script_blocking'] ) ) {
			$current['script_blocking'] = (bool) $data['script_blocking'];
		}
		if ( isset( $data['consent_log_enabled'] ) ) {
			$current['consent_log_enabled'] = (bool) $data['consent_log_enabled'];
		}
		if ( isset( $data['consent_expiry_months'] ) ) {
			if ( is_numeric( $data['consent_expiry_months'] ) ) {
				$current['consent_expiry_months'] = max( 1, min( 24, absint( $data['consent_expiry_months'] ) ) );
			} else {
				$rejected[] = 'consent_expiry_months';
			}
		}
		if ( isset( $data['consent_default_mode'] ) ) {
			$mode = sanitize_key( (string) $data['consent_default_mode'] );
			if ( ConsentMode::MODE_REGIONAL === $mode || ConsentMode::MODE_DENIED === $mode ) {
				$current['consent_default_mode'] = $mode;
			} else {
				$current['consent_default_mode'] = ConsentMode::MODE_DENIED;
				$rejected[]                      = 'consent_default_mode';
			}
		}
		foreach ( array( 'url_passthrough', 'ads_data_redaction' ) as $mode_flag ) {
			if ( isset( $data[ $mode_flag ] ) ) {
				$current[ $mode_flag ] = (bool) $data[ $mode_flag ];
			}
		}
		if ( isset( $data['wait_for_update_ms'] ) ) {
			if ( is_numeric( $data['wait_for_update_ms'] ) ) {
				$current['wait_for_update_ms'] = ConsentMode::clampWait( $data['wait_for_update_ms'] );
			} else {
				$rejected[] = 'wait_for_update_ms';
			}
		}
		if ( isset( $data['script_overrides'] ) && is_array( $data['script_overrides'] ) ) {
			$clean_overrides = array();
			foreach ( $data['script_overrides'] as $identifier => $category ) {
				$identifier = sanitize_text_field( (string) $identifier );
				$category   = sanitize_key( (string) $category );
				if ( '' === $identifier || ! TrackerSignatures::isValidCategory( $category ) ) {
					$rejected[] = 'script_overrides.' . $identifier;
					continue;
				}
				$clean_overrides[ $identifier ] = $category;
			}
			$current['script_overrides'] = $clean_overrides;
		}
		if ( isset( $data['service_choices'] ) && is_array( $data['service_choices'] ) ) {
			$current['service_choices'] = Services::sanitizeChoices( $data['service_choices'] );
			foreach ( array_diff( array_map( 'strval', array_keys( $data['service_choices'] ) ), array_keys( $current['service_choices'] ) ) as $bad ) {
				$rejected[] = 'service_choices.' . sanitize_key( $bad );
			}
		}
		if ( isset( $data['gtm_id'] ) ) {
			$gtm = strtoupper( sanitize_text_field( (string) $data['gtm_id'] ) );
			if ( '' === $gtm || preg_match( self::GTM_PATTERN, $gtm ) ) {
				$current['gtm_id'] = $gtm;
			} else {
				$rejected[] = 'gtm_id';
			}
		}
		foreach ( array( 'gtm_skipped', 'banner_confirmed', 'setup_tested', 'welcome_done', 'pro_card_hidden' ) as $flag ) {
			if ( isset( $data[ $flag ] ) ) {
				$current[ $flag ] = (bool) $data[ $flag ];
			}
		}
		if ( isset( $data['banner'] ) && is_array( $data['banner'] ) ) {
			$banner = $data['banner'];
			if ( isset( $banner['position'] ) ) {
				$pos = sanitize_key( (string) $banner['position'] );
				if ( in_array( $pos, Banner::POSITIONS, true ) ) {
					$current['banner']['position'] = $pos;
				} else {
					$rejected[] = 'banner.position';
				}
			}
			if ( isset( $banner['text'] ) ) {
				$current['banner']['text'] = sanitize_text_field( (string) $banner['text'] );
				$this->registerTranslatableStrings( $current['banner']['text'] );
			}

			if ( isset( $banner['title'] ) ) {
				$title                      = trim( sanitize_text_field( (string) $banner['title'] ) );
				$current['banner']['title'] = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 80 ) : substr( $title, 0, 80 );
			}
			foreach ( array( 'equal_buttons', 'reopen_button' ) as $switch ) {
				if ( isset( $banner[ $switch ] ) ) {
					$current['banner'][ $switch ] = (bool) $banner[ $switch ];
				}
			}

			foreach ( array( 'accept', 'deny', 'customize' ) as $label_key ) {
				$field = 'label_' . $label_key;
				if ( isset( $banner[ $field ] ) ) {
					$label = trim( sanitize_text_field( (string) $banner[ $field ] ) );
					// Blank means "use the default label", resolved in getSettings().
					$current['banner'][ $field ] = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 40 ) : substr( $label, 0, 40 );
				}
			}

			if ( isset( $banner['privacy_page_id'] ) ) {
				$page_id = absint( $banner['privacy_page_id'] );
				if ( 0 === $page_id || 'publish' === get_post_status( $page_id ) ) {
					$current['banner']['privacy_page_id'] = $page_id;
				} else {
					$rejected[] = 'banner.privacy_page_id';
				}
			}

			if ( isset( $banner['privacy_url'] ) ) {
				$raw_url = trim( (string) $banner['privacy_url'] );
				$url     = '' === $raw_url ? '' : esc_url_raw( $raw_url, array( 'http', 'https' ) );
				if ( '' === $raw_url || '' !== $url ) {
					$current['banner']['privacy_url'] = $url;
				} else {
					$rejected[] = 'banner.privacy_url';
				}
			}

			foreach ( array( 'bg', 'text_color', 'btn_primary_bg', 'btn_primary_text', 'btn_secondary_bg', 'btn_secondary_text' ) as $color_key ) {
				if ( isset( $banner[ $color_key ] ) ) {
					$hex = sanitize_hex_color( (string) $banner[ $color_key ] );
					if ( $hex ) {
						$current['banner'][ $color_key ] = $hex;
					} else {
						$rejected[] = 'banner.' . $color_key;
					}
				}
			}

			foreach ( array( 'border_radius' => 50, 'btn_border_radius' => 50, 'font_size' => 18 ) as $number_key => $max ) {
				if ( isset( $banner[ $number_key ] ) ) {
					if ( is_numeric( $banner[ $number_key ] ) ) {
						$min                             = 'font_size' === $number_key ? 11 : 0;
						$current['banner'][ $number_key ] = max( $min, min( $max, absint( $banner[ $number_key ] ) ) );
					} else {
						$rejected[] = 'banner.' . $number_key;
					}
				}
			}

			if ( isset( $banner['btn_layout'] ) ) {
				$layout = sanitize_key( (string) $banner['btn_layout'] );
				if ( in_array( $layout, array( 'inline', 'stacked' ), true ) ) {
					$current['banner']['btn_layout'] = $layout;
				} else {
					$rejected[] = 'banner.btn_layout';
				}
			}

			if ( isset( $banner['btn_align'] ) ) {
				$align = sanitize_key( (string) $banner['btn_align'] );
				if ( in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
					$current['banner']['btn_align'] = $align;
				} else {
					$rejected[] = 'banner.btn_align';
				}
			}
		}

		// Remember (once) that setup finished, so the admin can land on
		// General afterwards. The header badge still uses the live status.
		if ( empty( $current['setup_complete'] ) && $this->getSetupStatus( $current )['complete'] ) {
			$current['setup_complete'] = true;
		}

		$this->registerTranslatableLabels( $current['banner'] );

		// Remember when logging was switched on, so Insights can explain a
		// log that covers only part of the selected range.
		if ( ! empty( $current['consent_log_enabled'] ) && empty( $previous['consent_log_enabled'] ) ) {
			update_option( ConsentLog::SINCE_OPTION, wp_date( 'Y-m-d' ), false );
		}

		update_option( 'consentaro_settings', $current, true );

		/**
		 * Fires after settings are saved.
		 *
		 * @param array $new New settings.
		 * @param array $old Previous settings.
		 */
		do_action( 'consentaro_settings_updated', $current, $previous );

		// Not persisted — surfaced to the REST response only, so the admin
		// UI can tell the difference between "saved" and "silently ignored".
		$current['rejected'] = $rejected;
		$current['setup']    = $this->getSetupStatus( $current );

		return $current;
	}

	/**
	 * Registers customized button labels (only those that differ from the
	 * built-in default, which WordPress translates on its own).
	 *
	 * @param array<string, mixed> $banner Banner settings.
	 */
	private function registerTranslatableLabels( array $banner ): void {
		$names = array(
			'accept'    => 'Accept Button',
			'deny'      => 'Deny Button',
			'customize' => 'Customize Button',
			'title'     => 'Banner Title',
		);

		foreach ( $names as $key => $name ) {
			$value = trim( (string) ( $banner[ 'title' === $key ? 'title' : 'label_' . $key ] ?? '' ) );
			if ( '' === $value || ( 'title' !== $key && self::defaultLabel( $key ) === $value ) ) {
				continue;
			}

			if ( has_action( 'wpml_register_single_string' ) ) {
				do_action( 'wpml_register_single_string', 'Consentaro', $name, $value );
			}

			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( 'consentaro_' . $key . '_label', $value, 'Consentaro' );
			}
		}
	}

	/**
	 * Registers the banner text with WPML / Polylang string translation so
	 * site owners can set a per-language version from Languages → String
	 * Translations. Called on every save (not just once at plugin load)
	 * because the string value itself can change. No-ops when neither
	 * plugin is active — has_action()/function_exists() are simply false.
	 *
	 * @param string $banner_text Current banner copy.
	 */
	private function registerTranslatableStrings( string $banner_text ): void {
		if ( has_action( 'wpml_register_single_string' ) ) {
			do_action( 'wpml_register_single_string', 'Consentaro', 'Banner Text', $banner_text );
		}

		if ( function_exists( 'pll_register_string' ) ) {
			pll_register_string( 'consentaro_banner_text', $banner_text, 'Consentaro' );
		}
	}
}
