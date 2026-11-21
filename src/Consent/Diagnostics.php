<?php
/**
 * Consent Mode Check: inspects the site's real front-end HTML.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Consent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Core\ServiceContainer;

/**
 * Detects Consent Mode ordering / duplicate problems.
 *
 * analyzeHtml() is pure (no HTTP, no WordPress state) so it can be unit
 * tested with fixture HTML. run() performs one loopback request to this
 * site's own home page — no third party is contacted.
 */
final class Diagnostics {

	private const DEFAULT_SCRIPT_RE = '#<script\b[^>]*\bdata-consentaro-consent=(["\'])default\1[^>]*>(.*?)</script>#is';

	private const GOOGLE_TAG_RES = array(
		'#googletagmanager\.com/gtm\.js#i',
		'#googletagmanager\.com/gtag/js#i',
		'#gtag\(\s*([\'"])config\1#i',
	);

	private const ANY_DEFAULT_RE = '#gtag\(\s*([\'"])consent\1\s*,\s*([\'"])default\2#i';

	private const SIGNALS = array( 'ad_storage', 'analytics_storage', 'ad_user_data', 'ad_personalization' );

	/**
	 * Container.
	 *
	 * @var ServiceContainer|null
	 */
	private ?ServiceContainer $container;

	/**
	 * Constructor.
	 *
	 * @param ServiceContainer|null $container Container (needed by run() only).
	 */
	public function __construct( ?ServiceContainer $container = null ) {
		$this->container = $container;
	}

	/**
	 * Analyse rendered HTML.
	 *
	 * @param string               $html   Page HTML.
	 * @param array<string, mixed> $config gtm_id, consent_default_mode, geo_enabled,
	 *                                     url_passthrough, ads_data_redaction, wait_for_update_ms.
	 * @return array<int, array{id: string, status: string, message: string}>
	 */
	public function analyzeHtml( string $html, array $config ): array {
		$results = array();

		// Spans of Consentaro's own default script(s).
		$own_spans = array();
		$own_text  = '';
		if ( preg_match_all( self::DEFAULT_SCRIPT_RE, $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$start       = (int) $match[0][1];
				$own_spans[] = array( $start, $start + strlen( $match[0][0] ) );
				$own_text   .= $match[2][0] . "\n";
			}
		}
		$has_default = array() !== $own_spans;

		// 1. Default command present.
		$results[] = $has_default
			? $this->result( 'default_present', 'ok', __( 'Consentaro prints the Consent Mode default command.', 'consentaro' ) )
			: $this->result( 'default_present', 'error', __( 'Consentaro\'s Consent Mode default command was not found in the page. Check that Consentaro is enabled and that a caching or optimisation plugin is not stripping inline scripts.', 'consentaro' ) );

		// 2. Ordering against the first Google tag.
		if ( $has_default ) {
			$first_tag = $this->firstGoogleTag( $html, $own_spans );
			if ( null === $first_tag ) {
				$results[] = $this->result( 'order', 'ok', __( 'No Google tag appears in the page yet, so nothing can load before the default command.', 'consentaro' ) );
			} elseif ( $own_spans[0][0] < $first_tag ) {
				$results[] = $this->result( 'order', 'ok', __( 'The default command comes before the first Google tag.', 'consentaro' ) );
			} else {
				$results[] = $this->result( 'order', 'error', __( 'A Google tag loads before Consentaro\'s default command. A tag that runs before the default command may not respect it on its first hit — load the tag later, or make sure Consentaro\'s default command is printed first.', 'consentaro' ) );
			}
		}

		// 3. Duplicate default commands from other scripts.
		$others = 0;
		if ( preg_match_all( self::ANY_DEFAULT_RE, $html, $dm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $dm[0] as $hit ) {
				if ( ! $this->inSpans( (int) $hit[1], $own_spans ) ) {
					++$others;
				}
			}
		}
		$results[] = 0 === $others
			? $this->result( 'duplicate_default', 'ok', __( 'No other script prints a Consent Mode default command.', 'consentaro' ) )
			: $this->result( 'duplicate_default', 'warn', __( 'Another script on the page also prints a Consent Mode default command. Two defaults can conflict; keep only one source.', 'consentaro' ) );

		// 4. Consent Mode v2 signals.
		if ( $has_default ) {
			$missing = array();
			foreach ( self::SIGNALS as $signal ) {
				if ( false === strpos( $own_text, '"' . $signal . '"' ) ) {
					$missing[] = $signal;
				}
			}
			$results[] = array() === $missing
				? $this->result( 'v2_signals', 'ok', __( 'The default command includes all four Consent Mode v2 signals.', 'consentaro' ) )
				: $this->result(
					'v2_signals',
					'error',
					/* translators: %s: comma separated signal names */
					sprintf( __( 'The default command is missing Consent Mode v2 signals: %s.', 'consentaro' ), implode( ', ', $missing ) )
				);
		}

		return array_merge( $results, $this->configChecks( $config ) );
	}

	/**
	 * Checks that need only the saved configuration (no HTML).
	 *
	 * @param array<string, mixed> $config Config.
	 * @return array<int, array{id: string, status: string, message: string}>
	 */
	public function configChecks( array $config ): array {
		$out = array();

		$gtm   = trim( (string) ( $config['gtm_id'] ?? '' ) );
		$out[] = '' !== $gtm
			/* translators: %s: GTM container id */
			? $this->result( 'gtm_id', 'info', sprintf( __( 'GTM container %s is configured.', 'consentaro' ), $gtm ) )
			: $this->result( 'gtm_id', 'info', __( 'No GTM container ID is configured in Consentaro.', 'consentaro' ) );

		$regional = ConsentMode::MODE_REGIONAL === ( $config['consent_default_mode'] ?? '' ) && ! empty( $config['geo_enabled'] );
		$parts    = array();
		$parts[]  = $regional
			? __( 'default: denied in EU/EEA/UK/CH only, granted elsewhere', 'consentaro' )
			: __( 'default: denied everywhere', 'consentaro' );
		if ( ConsentMode::MODE_REGIONAL === ( $config['consent_default_mode'] ?? '' ) && empty( $config['geo_enabled'] ) ) {
			$parts[] = __( 'regional mode saved but inactive because geo detection is off', 'consentaro' );
		}
		if ( ! empty( $config['url_passthrough'] ) ) {
			$parts[] = 'url_passthrough';
		}
		if ( ! empty( $config['ads_data_redaction'] ) ) {
			$parts[] = 'ads_data_redaction';
		}
		/* translators: %d: milliseconds */
		$parts[] = sprintf( __( 'wait_for_update %d ms', 'consentaro' ), (int) ( $config['wait_for_update_ms'] ?? ConsentMode::DEFAULT_WAIT_MS ) );

		/* translators: %s: comma separated settings summary */
		$out[] = $this->result( 'summary', 'info', sprintf( __( 'Current settings — %s.', 'consentaro' ), implode( '; ', $parts ) ) );

		return $out;
	}

	/**
	 * Fetch the home page as an anonymous visitor and analyse it.
	 *
	 * @return array{state: string, checks: array<int, array{id: string, status: string, message: string}>}
	 */
	public function run(): array {
		$config = $this->config();
		$url    = add_query_arg( 'consentaro_check', (string) time(), home_url( '/' ) );

		// No cookies/auth headers are forwarded: this is the visitor's view.
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$reason = is_wp_error( $response )
				? $response->get_error_message()
				/* translators: %d: HTTP status code */
				: sprintf( __( 'HTTP status %d', 'consentaro' ), $code );

			return array(
				'state'  => 'unknown',
				'checks' => array_merge(
					array(
						$this->result(
							'fetch',
							'info',
							/* translators: %s: error reason */
							sprintf( __( 'Could not load your home page from the server itself (%s). Some hosts and local setups block these loopback requests; this does not mean Consent Mode is broken. Use "View source" on your site and search for data-consentaro-consent.', 'consentaro' ), $reason )
						),
					),
					$this->configChecks( $config )
				),
			);
		}

		return array(
			'state'  => 'complete',
			'checks' => $this->analyzeHtml( (string) wp_remote_retrieve_body( $response ), $config ),
		);
	}

	/**
	 * Settings subset used by the checks.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		if ( null === $this->container ) {
			return array();
		}

		$s = $this->container->get( 'settings' )->getSettings();

		return array(
			'gtm_id'               => (string) ( $s['gtm_id'] ?? '' ),
			'consent_default_mode' => (string) ( $s['consent_default_mode'] ?? ConsentMode::MODE_DENIED ),
			'geo_enabled'          => ! empty( $s['geo_enabled'] ),
			'url_passthrough'      => ! empty( $s['url_passthrough'] ),
			'ads_data_redaction'   => ! empty( $s['ads_data_redaction'] ),
			'wait_for_update_ms'   => (int) ( $s['wait_for_update_ms'] ?? ConsentMode::DEFAULT_WAIT_MS ),
		);
	}

	/**
	 * Earliest Google tag offset outside Consentaro's own default script.
	 *
	 * @param string                   $html  HTML.
	 * @param array<int, array{0:int,1:int}> $spans Own spans.
	 */
	private function firstGoogleTag( string $html, array $spans ): ?int {
		$first = null;
		foreach ( self::GOOGLE_TAG_RES as $re ) {
			if ( preg_match_all( $re, $html, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $hit ) {
					$pos = (int) $hit[1];
					if ( $this->inSpans( $pos, $spans ) ) {
						continue;
					}
					if ( null === $first || $pos < $first ) {
						$first = $pos;
					}
					break;
				}
			}
		}

		return $first;
	}

	/**
	 * Whether an offset lies inside any span.
	 *
	 * @param int                      $pos   Offset.
	 * @param array<int, array{0:int,1:int}> $spans Spans.
	 */
	private function inSpans( int $pos, array $spans ): bool {
		foreach ( $spans as $span ) {
			if ( $pos >= $span[0] && $pos < $span[1] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Result row.
	 *
	 * @param string $id      Check id.
	 * @param string $status  ok|warn|error|info.
	 * @param string $message Text.
	 * @return array{id: string, status: string, message: string}
	 */
	private function result( string $id, string $status, string $message ): array {
		return array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
		);
	}
}
