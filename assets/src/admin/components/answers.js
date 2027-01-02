import { __ } from '@wordpress/i18n';

// One set of names and colours for every chart of visitor answers.
export const SERIES = [
	{ key: 'accepted', label: __( 'Accepted', 'consentaro' ), color: '#0E7C66' },
	{ key: 'denied', label: __( 'Rejected', 'consentaro' ), color: '#a9bdb5' },
	{ key: 'customized', label: __( 'Chose some', 'consentaro' ), color: '#F5B942' },
];

// Integer percentages that always add up to 100 (largest-remainder method),
// so a split can't show 99% or 101% from rounding.
export const percentSplit = ( counts ) => {
	const total = counts.reduce( ( a, b ) => a + b, 0 );
	if ( total === 0 ) {
		return counts.map( () => 0 );
	}
	const raw = counts.map( ( c ) => ( c / total ) * 100 );
	const floors = raw.map( Math.floor );
	let remainder = 100 - floors.reduce( ( a, b ) => a + b, 0 );
	const order = raw
		.map( ( value, index ) => ( { index, frac: value - Math.floor( value ) } ) )
		.sort( ( a, b ) => b.frac - a.frac );
	for ( let i = 0; remainder > 0 && i < order.length; i++, remainder-- ) {
		floors[ order[ i ].index ] += 1;
	}
	return floors;
};

export const formatDate = ( iso ) =>
	new Date( iso + 'T00:00:00' ).toLocaleDateString( undefined, {
		month: 'short',
		day: 'numeric',
	} );
