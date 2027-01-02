// Small timeline helpers shared by both scenes. Every scene is a pure function of time.
const clamp = ( x ) => Math.max( 0, Math.min( 1, x ) );
const out = ( x ) => 1 - Math.pow( 1 - x, 4 );
const inOut = ( x ) => ( x < 0.5 ? 4 * x * x * x : 1 - Math.pow( -2 * x + 2, 3 ) / 2 );
const back = ( x ) => 1 + 2.2 * Math.pow( x - 1, 3 ) + 1.2 * Math.pow( x - 1, 2 );
const seg = ( t, a, b, ease = inOut ) => ease( clamp( ( t - a ) / ( b - a ) ) );
const mix = ( a, b, k ) => a + ( b - a ) * k;
