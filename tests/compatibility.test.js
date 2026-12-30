const assert = require( 'node:assert/strict' );
const { test } = require( 'node:test' );

const base = process.env.MW_AVATAR_TEST_URL?.replace( /\/$/, '' );
const options = { skip: !base && 'Set MW_AVATAR_TEST_URL to the wiki script directory' };

test( 'ViewAvatar exposes a working avatar endpoint under the wiki script path', options, async () => {
	const page = await fetch( `${base}/index.php?title=Special:ViewAvatar` );
	assert.equal( page.status, 200 );
	const html = await page.text();
	assert.match( html, /id="SpecialViewApp"/ );
	const config = html.match( /"wgMWAvatarNextUrl"\s*:\s*("[^"]+")/ );
	assert.ok( config, 'missing avatar endpoint in page config' );
	const endpoint = new URL( JSON.parse( config[ 1 ] ), base );
	assert.equal( endpoint.href, `${base}/extensions/MW-Avatar-Next/avatar.php` );
	const response = await fetch( endpoint, { redirect: 'manual' } );
	assert.equal( response.status, 302 );
	assert.ok( response.headers.get( 'location' ), 'missing default avatar redirect' );
} );

for ( const page of [ 'Upload', 'View' ] ) {
	test( `ResourceLoader builds the ${page}Avatar Vue and Codex package`, options, async () => {
		const moduleName = `ext.mwAvatarNext.${page.toLowerCase()}`;
		const response = await fetch( `${base}/load.php?lang=en&modules=${moduleName}` );
		assert.equal( response.status, 200 );
		// ResourceLoader can return HTTP 200 even if a package failed to build.
		const script = await response.text();
		assert.ok( script.includes( `"components/Special${page}.vue":` ) );
		assert.ok( script.includes( '"codex.js":' ) );
		if ( page === 'Upload' ) {
			assert.ok( script.includes( '"cdxIconUpload":' ) );
		}
	} );
}
