<?php
/**
 * Holds back third-party embeds (YouTube, Maps, ...) until consent.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Consentaro\Admin\Preview;
use Consentaro\Admin\Settings;
use Consentaro\Core\ServiceContainer;

/**
 * ScriptBlocker handles <script> tags. Embeds are <iframe>s: one whose
 * service the visitor has not allowed is replaced by a click-to-load box, and
 * its original markup is kept inert inside a <template>, so nothing is fetched.
 */
final class EmbedBlocker {

	/**
	 * Container.
	 *
	 * @var ServiceContainer
	 */
	private ServiceContainer $container;

	/**
	 * Categories this visitor has already allowed.
	 *
	 * @var string[]
	 */
	private array $granted = array();

	/**
	 * Whether any box was produced (then the helper script is added).
	 *
	 * @var bool
	 */
	private bool $replaced = false;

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
		// After ScriptBlocker (priority 0), so this is the inner buffer.
		add_action( 'template_redirect', array( $this, 'maybeStartBuffer' ), 1 );
	}

	/**
	 * Start buffering when there is something to gate.
	 */
	public function maybeStartBuffer(): void {
		if ( self::handledByPro() ) {
			return;
		}

		$granted = ConsentGate::grantedCategories( $this->container );
		if ( null === $granted ) {
			return;
		}

		$this->granted = $granted;
		ob_start( array( $this, 'filterOutput' ) );
	}

	/**
	 * Consentaro Pro 1.0 brings its own embed blocker with its own settings
	 * screen. While it is running, two boxes around one video must not happen.
	 */
	public static function handledByPro(): bool {
		return class_exists( '\ConsentaroPro\Blocking\EmbedBlocker', false )
			&& function_exists( '\ConsentaroPro\Licensing\keeps_running' )
			&& \ConsentaroPro\Licensing\keeps_running();
	}

	/**
	 * Output-buffer callback.
	 *
	 * @param string $html Page HTML.
	 */
	public function filterOutput( string $html ): string {
		if ( false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		/** @var Settings $settings */
		$settings = $this->container->get( 'settings' );
		$services = Services::heldEmbeds( $settings->getSettings() );

		// Iframes that are only text inside a script, template or textarea are skipped.
		$rewritten = preg_replace_callback(
			'#<(script|template|textarea)\b.*?</\1\s*>|<iframe\b([^>]*)>.*?</iframe\s*>#is',
			function ( array $m ) use ( $services ): string {
				return isset( $m[2] ) ? $this->maybeReplace( $m[0], $m[2], $services ) : $m[0];
			},
			$html
		);

		// A regex failure serves the page unchanged rather than a blank one.
		if ( null === $rewritten || ! $this->replaced ) {
			return $html;
		}

		$assets  = '<style data-consentaro-embed-style>' . $this->asset( 'css/embeds.css' ) . '</style>';
		$assets .= '<script data-consentaro-embed-script>' . $this->script() . '</script>';

		$pos = strripos( $rewritten, '</body>' );

		return false === $pos
			? $rewritten . $assets
			: substr( $rewritten, 0, $pos ) . $assets . substr( $rewritten, $pos );
	}

	/**
	 * Replace one iframe with a box when its service is held back.
	 *
	 * @param string                                                                          $tag      Whole <iframe> element.
	 * @param string                                                                          $attrs    Raw attributes.
	 * @param array<string, array{label: string, category: string, embeds: string[]}> $services Held services.
	 */
	private function maybeReplace( string $tag, string $attrs, array $services ): string {
		if ( false !== stripos( $attrs, 'data-consentaro' ) ) {
			return $tag;
		}

		$src = strtolower( $this->attr( $attrs, 'src' ) . ' ' . $this->attr( $attrs, 'data-src' ) . ' ' . $this->attr( $attrs, 'data-lazy-src' ) );
		if ( '' === trim( $src ) ) {
			return $tag;
		}

		foreach ( $services as $service ) {
			if ( in_array( $service['category'], $this->granted, true ) ) {
				continue;
			}
			foreach ( $service['embeds'] as $fragment ) {
				if ( '' !== $fragment && false !== strpos( $src, $fragment ) ) {
					$this->replaced = true;

					return $this->placeholder( $tag, $attrs, $service );
				}
			}
		}

		return $tag;
	}

	/**
	 * Click-to-load box. The original iframe rides along in a <template>.
	 *
	 * @param string                                                         $tag     Original element.
	 * @param string                                                         $attrs   Raw attributes.
	 * @param array{label: string, category: string, embeds: string[]} $service Service.
	 */
	private function placeholder( string $tag, string $attrs, array $service ): string {
		$labels = Services::categoryLabels();

		// Keep the embed's shape so the page does not jump when it loads.
		$style = '';
		$w     = $this->attr( $attrs, 'width' );
		$h     = $this->attr( $attrs, 'height' );
		if ( ctype_digit( $w ) && ctype_digit( $h ) && (int) $w > 0 && (int) $h > 0 ) {
			$style = ' style="aspect-ratio:' . (int) $w . ' / ' . (int) $h . ';max-width:' . (int) $w . 'px"';
		}

		$text = sprintf(
			/* translators: %s: service name, e.g. YouTube videos. */
			__( '%s: loading this may set cookies and share data with the provider.', 'consentaro' ),
			$service['label']
		);

		$button = sprintf(
			/* translators: %s: cookie category, e.g. Marketing. */
			__( 'Allow “%s” and load', 'consentaro' ),
			$labels[ $service['category'] ] ?? $service['category']
		);

		return '<div class="consentaro-embed" data-consentaro-embed data-consentaro-category="' . esc_attr( $service['category'] ) . '"' . $style . '>'
			. '<div class="consentaro-embed__box">'
			. '<p class="consentaro-embed__text">' . esc_html( $text ) . '</p>'
			. '<button type="button" class="consentaro-embed__btn" data-consentaro-embed-load>' . esc_html( $button ) . '</button>'
			. '</div>'
			. '<template data-consentaro-embed-src>' . $tag . '</template>'
			. '</div>';
	}

	/**
	 * The helper script, with the REST details it needs.
	 */
	private function script(): string {
		$config = wp_json_encode(
			array(
				'url'     => esc_url_raw( rest_url( 'consentaro/v1/consent' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'preview' => Preview::isActive(),
				'error'   => __( 'Could not save your choice. Please try again.', 'consentaro' ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		return 'window.consentaroEmbed=' . $config . ';' . $this->asset( 'js/embeds.js' );
	}

	/**
	 * Contents of one of this plugin's own asset files.
	 *
	 * @param string $file File name in assets/.
	 */
	private function asset( string $file ): string {
		$path = CONSENTARO_PATH . 'assets/' . $file;
		if ( ! is_readable( $path ) ) {
			return '';
		}

		// Our own bundled file, read locally — not remote content.
		$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $body ? '' : $body;
	}

	/**
	 * One attribute out of a raw attribute string (quoted or bare).
	 *
	 * @param string $attrs Raw attributes.
	 * @param string $name  Attribute name.
	 */
	private function attr( string $attrs, string $name ): string {
		$pattern = '/(?:^|\s)' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
		if ( preg_match( $pattern, $attrs, $m ) ) {
			return html_entity_decode( ( $m[1] ?? '' ) !== '' ? $m[1] : ( ( $m[2] ?? '' ) !== '' ? $m[2] : ( $m[3] ?? '' ) ) );
		}

		return '';
	}
}
