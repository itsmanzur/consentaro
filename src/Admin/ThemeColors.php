<?php
/**
 * Reads the active theme's own colours for the "Match my theme" style.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works with any theme that declares colours in theme.json or through
 * add_theme_support( 'editor-color-palette' ). Returns null rather than
 * guess when the theme declares nothing usable.
 */
final class ThemeColors {

	/**
	 * Banner colours taken from the theme.
	 *
	 * @return array<string, string>|null
	 */
	public static function detect(): ?array {
		if ( ! function_exists( 'wp_get_global_settings' ) || ! function_exists( 'wp_get_global_styles' ) ) {
			return null;
		}

		$palette = array();
		$groups  = wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
			foreach ( is_array( $groups[ $origin ] ?? null ) ? $groups[ $origin ] : array() as $entry ) {
				$hex = self::hex( (string) ( $entry['color'] ?? '' ) );
				if ( '' !== $hex && isset( $entry['slug'] ) ) {
					$palette[ $origin ][ (string) $entry['slug'] ] = $hex;
				}
			}
		}

		$styles = wp_get_global_styles();

		return self::pick( is_array( $styles ) ? $styles : array(), $palette );
	}

	/**
	 * Choose banner colours. Pure, for tests.
	 *
	 * @param array<string, mixed>                 $styles  Global styles.
	 * @param array<string, array<string, string>> $palette Origin => slug => hex.
	 * @return array<string, string>|null
	 */
	public static function pick( array $styles, array $palette ): ?array {
		$named = ( $palette['custom'] ?? array() ) + ( $palette['theme'] ?? array() );
		$all   = $named + ( $palette['default'] ?? array() );

		$bg     = self::resolve( $styles['color']['background'] ?? '', $all );
		$text   = self::resolve( $styles['color']['text'] ?? '', $all );
		$button = self::resolve( $styles['elements']['button']['color']['background'] ?? '', $all );

		// WordPress' own fallback button colour says nothing about the theme.
		if ( '#32373c' === $button ) {
			$button = '';
		}
		foreach ( array( 'primary', 'accent', 'accent-1', 'secondary', 'contrast' ) as $slug ) {
			$button = '' !== $button ? $button : ( $named[ $slug ] ?? '' );
		}
		if ( '' === $button ) {
			return null;
		}

		$bg = '' !== $bg ? $bg : '#ffffff';
		if ( '' === $text || self::contrast( $text, $bg ) < 4.5 ) {
			$text = self::readableOn( $bg );
		}
		// A button that melts into the banner background is no use to a visitor.
		if ( self::contrast( $button, $bg ) < 1.2 ) {
			$button = $text;
		}
		$ink = self::readableOn( $button );

		return array(
			'bg'                 => $bg,
			'text_color'         => $text,
			'btn_primary_bg'     => $button,
			'btn_primary_text'   => $ink,
			'btn_secondary_bg'   => $button,
			'btn_secondary_text' => $ink,
		);
	}

	/**
	 * Hex value of a theme.json colour (hex, var:preset|color|x or var(--wp--preset--color--x)).
	 *
	 * @param mixed                 $value Raw value.
	 * @param array<string, string> $named Slug => hex.
	 */
	private static function resolve( $value, array $named ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		if ( preg_match( '/(?:--wp--preset--color--|var:preset\|color\|)([a-z0-9-]+)/i', $value, $m ) ) {
			return $named[ $m[1] ] ?? '';
		}

		return self::hex( $value );
	}

	/**
	 * Six-digit lowercase hex, or ''.
	 *
	 * @param string $value Raw value.
	 */
	private static function hex( string $value ): string {
		$value = strtolower( trim( $value ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}

		return preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '';
	}

	/**
	 * Black or white, whichever is easier to read.
	 *
	 * @param string $bg Background hex.
	 */
	private static function readableOn( string $bg ): string {
		return self::contrast( '#ffffff', $bg ) >= self::contrast( '#14231e', $bg ) ? '#ffffff' : '#14231e';
	}

	/**
	 * WCAG contrast ratio.
	 *
	 * @param string $a Hex colour.
	 * @param string $b Hex colour.
	 */
	private static function contrast( string $a, string $b ): float {
		$lum = static function ( string $hex ): float {
			$out = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
				$out += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
			}
			return $out;
		};
		$x = $lum( $a );
		$y = $lum( $b );

		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}
}
