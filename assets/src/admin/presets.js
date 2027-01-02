import { __ } from '@wordpress/i18n';

const admin = window.consentaroAdmin || {};

const paint = ( bg, ink, btn, btnInk ) => ( {
	bg,
	text_color: ink,
	btn_primary_bg: btn,
	btn_primary_text: btnInk,
	btn_secondary_bg: btn,
	btn_secondary_text: btnInk,
} );

// Ready-made looks, shared by the first screen and the Banner page.
export const PRESETS = [
	{
		id: 'clean',
		label: __( 'Clean', 'consentaro' ),
		look: {
			...paint( '#ffffff', '#14231e', '#0E7C66', '#ffffff' ),
			border_radius: 16,
			btn_border_radius: 8,
		},
	},
	{
		id: 'night',
		label: __( 'Night', 'consentaro' ),
		look: {
			...paint( '#14231e', '#ffffff', '#ffffff', '#14231e' ),
			border_radius: 16,
			btn_border_radius: 8,
		},
	},
	// Only when the theme really declares colours.
	...( admin.themeColors
		? [
				{
					id: 'theme',
					label: __( 'Match my theme', 'consentaro' ),
					look: { ...admin.themeColors, border_radius: 8, btn_border_radius: 6 },
				},
		  ]
		: [] ),
	{
		id: 'square',
		label: __( 'Square', 'consentaro' ),
		look: {
			...paint( '#ffffff', '#111111', '#111111', '#ffffff' ),
			border_radius: 0,
			btn_border_radius: 0,
		},
	},
];

export const isPresetActive = ( preset, banner ) =>
	Object.entries( preset.look ).every(
		( [ key, value ] ) =>
			String( banner[ key ] ?? '' ).toLowerCase() === String( value ).toLowerCase()
	);
