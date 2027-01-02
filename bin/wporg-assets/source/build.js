// Renders the scenes to PNG frames. Usage: node build.js <outDir> [fps] [stills: comma-separated ms]
const { chromium } = require( 'playwright' );
const fs = require( 'fs' ), path = require( 'path' );
const [ , , dir, fps = 25, stills ] = process.argv;
( async () => {
	const browser = await chromium.launch();
	for ( const [ name, width, height, dpr ] of [ [ 'banner', 1544, 500, 1 ], [ 'icon', 256, 256, 2 ] ] ) {
		const page = await browser.newPage( { viewport: { width, height }, deviceScaleFactor: dpr } );
		await page.goto( 'file://' + path.join( __dirname, name + '.html' ) );
		await page.evaluate( () => document.fonts.ready );
		const total = await page.evaluate( () => window.DURATION );
		const times = stills ? stills.split( ',' ).map( Number ) : Array.from( { length: Math.round( total * fps / 1000 ) }, ( _, i ) => i * 1000 / fps );
		fs.mkdirSync( path.join( dir, name ), { recursive: true } );
		for ( const t of times.filter( ( x ) => x < total ) ) {
			await page.evaluate( ( ms ) => window.render( ms ), t );
			await page.screenshot( { path: path.join( dir, name, String( Math.round( t ) ).padStart( 5, '0' ) + '.png' ), omitBackground: name === 'icon' } );
		}
	}
	await browser.close();
} )();
