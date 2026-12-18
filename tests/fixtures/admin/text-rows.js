/**
 *	Nino							A compact filesystembased php framework
 *	text-rows.js			The rows the Text panel sorts keys into, as its own script makes them: a suite
 *										of PHP (tests/admin-text-smoke.php) pipes in the keys and the pages that text/keys
 *										answers and reads back the parts of the address of each key - textKeys.build() and
 *										textKeys.hashParts() of _admin/Nino/Modules/Text/assets/textkeys.js, run on the shell
 *										of the harness. What the search of the workbench answers for a text is held to it
 *
 *	Usage: node tests/fixtures/admin/text-rows.js < { keys : [ string ], pages : [ ... ] | null }
 *	Prints: { key : parts }
 */

'use strict';

const { adminPage, load } = require( '../../harness.js' );

let input = '';

process.stdin.setEncoding( 'utf8' );
process.stdin.on( 'data', chunk => { input += chunk } );
process.stdin.on( 'end', () => {

	const given = JSON.parse( input );
	const page = adminPage();

	load( '_admin/Nino/Modules/Text/assets/textkeys.js', page.context );

	const T = page.admin.textKeys;
	const model = T.build( {
		entries : given.keys.map( key => ( { key : key, global : false, values : {} } ) ),
		pages : given.pages, templates : {}, features : {}, order : {}, locale : 'de_DE',
	} );
	const parts = {};

	given.keys.forEach( key => { parts[key] = model.rowOf[key] === undefined ? null : T.hashParts( model.rowOf[key], key ) } );

	process.stdout.write( JSON.stringify( parts ) );
} );
