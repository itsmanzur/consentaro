<?php
/**
 * REST API controller.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Consent\ConsentManager;
use Consentaro\Consent\ConsentMode;
use Consentaro\Consent\Diagnostics;
use Consentaro\Core\ServiceContainer;
use Consentaro\Integration\GeoLocation;
use Consentaro\Scanner\Scanner;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Routes under /consentaro/v1/.
 */
final class REST_Controller {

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
	 * Register routes.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'registerRoutes' ) );
	}

	/**
	 * Route map.
	 */
	public function registerRoutes(): void {
		register_rest_route(
			'consentaro/v1',
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'getSettings' ),
					'permission_callback' => array( $this, 'canManage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'saveSettings' ),
					'permission_callback' => array( $this, 'canManage' ),
				),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/detected-scripts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'getDetectedScripts' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'getStatus' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'runScan' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/insights',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'getInsights' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/consent-log/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'exportConsentLog' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/import/detect',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'detectImportSources' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/import/preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'previewImport' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/import/apply',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'applyImport' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/consent-mode/check',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'consentModeCheck' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/geo-check',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'geoCheck' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			'consentaro/v1',
			'/consent',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'getConsent' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'saveConsent' ),
					'permission_callback' => array( $this, 'verifyPublicNonce' ),
					'args'                => array(
						'action'  => array(
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_key',
						),
						'consent' => array(
							'type'     => 'object',
							'required' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * manage_options gate.
	 */
	public function canManage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Public REST calls must send X-WP-Nonce for wp_rest.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function verifyPublicNonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'consentaro_invalid_nonce',
				__( 'Invalid privacy nonce.', 'consentaro' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * GET /settings.
	 */
	public function getSettings(): WP_REST_Response {
		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		$data     = $settings->getSettings();

		$data['setup'] = $settings->getSetupStatus( $data );

		return rest_ensure_response( $data );
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function saveSettings( WP_REST_Request $request ): WP_REST_Response {
		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		$data     = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			$data = $request->get_params();
		}

		return rest_ensure_response( $settings->saveSettings( is_array( $data ) ? $data : array() ) );
	}

	/**
	 * GET /status — what Home and Services show: last scan, services, checks.
	 */
	public function getStatus(): WP_REST_Response {
		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		$detected = get_option( 'consentaro_detected_scripts', array() );

		return rest_ensure_response( SiteStatus::build( $settings->getSettings(), Scanner::last(), is_array( $detected ) ? $detected : array() ) );
	}

	/**
	 * POST /scan — open the site's own pages once, then answer like /status.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function runScan() {
		/** @var Scanner $scanner */
		$scanner = $this->container->get( 'scanner' );
		$result  = $scanner->run();
		if ( ! $result['ok'] ) {
			return new WP_Error( 'consentaro_scan_failed', $result['error'], array( 'status' => 502 ) );
		}

		return $this->getStatus();
	}

	/**
	 * GET /detected-scripts — third-party scripts seen on the front end so
	 * far, with their auto-detected category, for the admin review table.
	 */
	public function getDetectedScripts(): WP_REST_Response {
		$detected = get_option( 'consentaro_detected_scripts', array() );
		if ( ! is_array( $detected ) ) {
			$detected = array();
		}

		$rows = array();
		foreach ( $detected as $identifier => $info ) {
			$rows[] = array(
				'identifier' => (string) $identifier,
				'category'   => (string) ( $info['category'] ?? 'necessary' ),
				'is_src'     => ! empty( $info['is_src'] ),
				'first_seen' => (int) ( $info['first_seen'] ?? 0 ),
				'last_seen'  => (int) ( $info['last_seen'] ?? 0 ),
			);
		}

		return rest_ensure_response( $rows );
	}

	/**
	 * GET /consent-log/export — CSV download of the optional consent log.
	 * Bypasses the normal REST JSON envelope on purpose (file download).
	 */
	public function exportConsentLog(): void {
		/** @var ConsentLog $consent_log */
		$consent_log = $this->container->get( 'consent_log' );
		$csv         = $consent_log->exportCsv();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consentaro-consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw CSV byte stream, not HTML.
		echo $csv;
		exit;
	}

	/**
	 * GET /import/detect — which competitor plugins are present.
	 */
	public function detectImportSources(): WP_REST_Response {
		/** @var Import $import */
		$import = $this->container->get( 'import' );
		return rest_ensure_response( $import->detectSources() );
	}

	/**
	 * GET /import/preview?source=complianz — read-only mapping preview.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function previewImport( WP_REST_Request $request ): WP_REST_Response {
		/** @var Import $import */
		$import = $this->container->get( 'import' );
		$source = sanitize_key( (string) $request->get_param( 'source' ) );

		return rest_ensure_response( $import->previewImport( $source ) );
	}

	/**
	 * POST /import/apply — persists the mapped settings. Only ever called
	 * from an explicit "Apply" click in the admin UI, never automatically.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function applyImport( WP_REST_Request $request ): WP_REST_Response {
		/** @var Import $import */
		$import = $this->container->get( 'import' );
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$source  = sanitize_key( (string) ( $params['source'] ?? '' ) );
		$success = $import->applyImport( $source );

		if ( ! $success ) {
			return rest_ensure_response(
				array(
					'success' => false,
				)
			);
		}

		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );

		return rest_ensure_response(
			array(
				'success'  => true,
				'settings' => $settings->getSettings(),
			)
		);
	}

	/**
	 * GET /consent-mode/check — loopback diagnostic of the site's own HTML.
	 */
	public function consentModeCheck(): WP_REST_Response {
		/** @var Diagnostics $diagnostics */
		$diagnostics = $this->container->get( 'diagnostics' );

		return rest_ensure_response( $diagnostics->run() );
	}

	/**
	 * GET /geo-check — admin test helper.
	 */
	public function geoCheck(): WP_REST_Response {
		/** @var GeoLocation $geo */
		$geo = $this->container->get( 'geo_location' );

		// `detected` lets the UI tell "couldn't detect" (banner is shown to be
		// safe) apart from a real non-EU result; should_show_banner also
		// reflects this admin's own stored consent cookie, so the UI derives
		// its message from detected/is_eu + the geo setting instead.
		$country = $geo->getCountryCode();

		return rest_ensure_response(
			array(
				'country'            => $country,
				'is_eu'              => $geo->isEU(),
				'should_show_banner' => $geo->shouldShowBanner(),
				'detected'           => null !== $country,
			)
		);
	}

	/**
	 * GET /insights — anonymous daily consent-decision counts.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function getInsights( WP_REST_Request $request ): WP_REST_Response {
		/** @var Insights $insights */
		$insights = $this->container->get( 'insights' );

		$range = (int) $request->get_param( 'range' );
		if ( ! in_array( $range, array( 7, 14, 30, 90 ), true ) ) {
			$range = 30;
		}

		$days = $insights->getRange( $range );

		$totals = array(
			'accepted'   => 0,
			'denied'     => 0,
			'customized' => 0,
		);
		foreach ( $days as $day ) {
			$totals['accepted']   += $day['accepted'];
			$totals['denied']     += $day['denied'];
			$totals['customized'] += $day['customized'];
		}

		// Log totals for the exact same window, so the two can be compared.
		// Only present when logging is on; `since` lets the UI explain a
		// log that was switched on partway through the range.
		/** @var ConsentLog $consent_log */
		$consent_log = $this->container->get( 'consent_log' );
		/** @var Settings $settings_svc */
		$settings_svc = $this->container->get( 'settings' );
		$log_enabled  = ! empty( $settings_svc->getSettings()['consent_log_enabled'] );
		$bounds       = Insights::rangeBounds( $range );

		return rest_ensure_response(
			array(
				'range'  => $range,
				'days'   => $days,
				'totals' => $totals,
				'log'    => array(
					'enabled' => $log_enabled,
					'since'   => $log_enabled ? $consent_log->enabledSince() : null,
					'totals'  => $log_enabled ? $consent_log->countByAction( $bounds['from'], $bounds['to'] ) : null,
				),
			)
		);
	}

	/**
	 * GET /consent — current states (defaults if unset).
	 */
	public function getConsent(): WP_REST_Response {
		/** @var ConsentManager $manager */
		$manager = $this->container->get( 'consent_manager' );

		/** @var GeoLocation $geo */
		$geo    = $this->container->get( 'geo_location' );
		$stored = $manager->hasStoredConsent();
		$banner = $geo->shouldShowBanner();

		$response = rest_ensure_response(
			array(
				'stored'   => $stored,
				'consent'  => $manager->getCurrentStates(),
				// For pages built the same for everyone (SharedPage).
				'banner'   => $banner,
				'defaults' => ! $stored && ! $banner && array() !== $manager->modeOptions()['regions'] ? 'granted' : 'denied',
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);

		// The answer is about one visitor: no cache may keep it.
		$response->header( 'Cache-Control', 'no-store, private' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		do_action( 'litespeed_control_set_nocache', 'consentaro visitor' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return $response;
	}

	/**
	 * POST /consent — accept-all | deny-all | custom map.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function saveConsent( WP_REST_Request $request ) {
		/** @var ConsentManager $manager */
		$manager = $this->container->get( 'consent_manager' );
		/** @var ConsentMode $mode */
		$mode = $this->container->get( 'consent_mode' );

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$action = isset( $params['action'] ) ? sanitize_key( (string) $params['action'] ) : '';

		switch ( $action ) {
			case 'accept-all':
				$states = $manager->acceptAll();
				break;
			case 'deny-all':
				$states = $manager->denyAll();
				break;
			case 'customize':
			case 'custom':
			case '':
				$incoming = array();
				if ( isset( $params['consent'] ) && is_array( $params['consent'] ) ) {
					$incoming = $params['consent'];
				} elseif ( is_array( $params ) ) {
					// Allow flat body: { "ad_storage": "granted", ... }.
					foreach ( ConsentMode::TYPES as $type ) {
						if ( isset( $params[ $type ] ) ) {
							$incoming[ $type ] = $params[ $type ];
						}
					}
				}

				if ( empty( $incoming ) && '' === $action ) {
					return new WP_Error(
						'consentaro_missing_consent',
						__( 'Provide action or consent map.', 'consentaro' ),
						array( 'status' => 400 )
					);
				}

				if ( empty( $incoming ) ) {
					$incoming = $mode->getDefaultStates();
				}

				$states = $manager->updateStates( $incoming );
				break;
			default:
				return new WP_Error(
					'consentaro_invalid_action',
					__( 'Unknown consent action.', 'consentaro' ),
					array( 'status' => 400 )
				);
		}

		/** @var Insights $insights */
		$insights = $this->container->get( 'insights' );
		if ( 'accept-all' === $action ) {
			$insights->record( 'accepted' );
		} elseif ( 'deny-all' === $action ) {
			$insights->record( 'denied' );
		} else {
			$insights->record( 'customized' );
		}

		// ConsentLog::record() no-ops internally unless consent_log_enabled
		// is on — that check lives in one place, not duplicated here.
		/** @var ConsentLog $consent_log */
		$consent_log = $this->container->get( 'consent_log' );
		$log_action  = in_array( $action, array( 'accept-all', 'deny-all' ), true ) ? $action : 'customize';
		$log_meta = array();
		if ( $consent_log->isLoggingEnabled() ) {
			/** @var Settings $settings_svc */
			$settings_svc = $this->container->get( 'settings' );
			$region       = '';
			// Only look the country up when the site owner has geo detection on:
			// with it off, no visitor IP may leave the server for this.
			if ( ! empty( $settings_svc->getSettings()['geo_enabled'] ) ) {
				/** @var GeoLocation $geo */
				$geo    = $this->container->get( 'geo_location' );
				$region = (string) $geo->getCountryCode(); // Country code only, never the IP.
			}
			$log_meta = array(
				'policy_version' => ConsentManager::policyVersion(),
				'region'         => $region,
			);
		}
		$consent_log->record( (string) $manager->getRid(), $log_action, $states, $log_meta );

		return rest_ensure_response(
			array(
				'success' => true,
				'consent' => $states,
				'update'  => $mode->formatUpdatePayload( $states ),
			)
		);
	}
}
