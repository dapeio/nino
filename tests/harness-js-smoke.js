/**
 *	Nino
 *	harness-js-smoke.js		The end of a suite of the scripts: what harness.js
 *								does when a suite throws before done(), leaves a promise
 *								rejected, throws after its summary, never reaches done(), or
 *								has a listener of its own for a throw. Each case is a small suite in
 *								a process of its own, and what is read is its output and its
 *								exit status
 *
 *	Usage: node tests/harness-js-smoke.js
 */

'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');
const { check, done } = require( './harness.js' );

const HARNESS = path.join( __dirname, 'harness.js' );
const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'nino-harness-' ) );
const made = [];

/**
 *	Run a suite of a few lines in a process of its own
 *
 *	@param		{string[]}	lines		The lines after the line that loads the harness: line 3 of the file is the first of them
 *	@param		{string}	name		The file's name, which ends in -smoke.js like a suite's
 *
 *	@return		{{ out: string[], summaries: string[], fails: string[], status: (number|null) }}
 */
function run( lines, name ) {
	const file = path.join( dir, name+ '-smoke.js' );
	fs.writeFileSync( file, [ "'use strict';", "const { check, done } = require( "+ JSON.stringify( HARNESS )+ " );" ].concat( lines ).join( '\n' )+ '\n' );
	made.push( file );
	const child = spawnSync( process.execPath, [ file ], { encoding : 'utf8', timeout : 60000 } );
	const out = String( child.stdout ).split( '\n' ).filter( function( line ) { return line !== '' } );
	return {
		out : out,
		summaries : out.filter( function( line ) { return /^\d+ checks, \d+ failed, [\d.]+s$/.test( line ) } ),
		fails : out.filter( function( line ) { return line.startsWith( 'FAIL' ) } ),
		status : child.status
	};
}

const counts = function( result ) { return result.summaries.map( function( line ) { return line.split( ', ' ).slice( 0, 2 ).join( ', ' ) } ) };

try {

	console.log( '\nA suite that is run to its end\n' );

	let r = run( [ "check( 'one', true );", "check( 'two', true );", 'done();' ], 'clean' );
	check( 'a suite that reaches done() prints its checks and one summary, and the status is 0', r.fails.length === 0 && counts( r ).join() === '2 checks, 0 failed' && r.status === 0 );


	console.log( '\nA throw before done()\n' );

	r = run( [ "check( 'one', true );", "check( 'two', true );", "throw new Error( 'a request that was never sent' );", "check( 'three', true );", 'done();' ], 'throws' );
	check( 'a throw before done() is one FAIL line with the message and the line of the suite, after the checks that ran', r.fails.length === 1 && r.fails[0] === 'FAIL  - the suite runs to its end - it threw "a request that was never sent" at throws-smoke.js:5' && r.out.indexOf( r.fails[0] ) === 2 );
	check( '...the summary follows, once, and counts the checks that ran and the failed one', counts( r ).join() === '3 checks, 1 failed' && r.out[r.out.length - 1] === r.summaries[0] );
	check( '...and the status is 1', r.status === 1 );

	r = run( [ "check( 'one', true );", "null.action;" ], 'reads' );
	check( 'a read of what is not there ends with the FAIL line that names the line of the suite and with the summary', r.fails.length === 1 && /^FAIL {2}- the suite runs to its end - it threw "Cannot read properties of null \(reading 'action'\)" at reads-smoke\.js:4$/.test( r.fails[0] ) && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );

	r = run( [ "check( 'one', true );", "throw 'a string';" ], 'string' );
	check( 'a throw of something that is no error is told as well', r.fails.length === 1 && r.fails[0].startsWith( 'FAIL  - the suite runs to its end - it threw "a string"' ) && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );

	r = run( [ "check( 'one', true );", "setTimeout( function() { throw new Error( 'late' ) }, 1 );", "check( 'two', true );" ], 'timer' );
	check( 'a throw from a timer before done() is the same: one FAIL line, one summary, status 1', r.fails.length === 1 && r.fails[0].startsWith( 'FAIL  - the suite runs to its end - it threw "late"' ) && counts( r ).join() === '3 checks, 1 failed' && r.status === 1 );


	console.log( '\nA promise that is left rejected\n' );

	r = run( [ "check( 'one', true );", "( async function() { await null; throw new Error( 'rejected' ) } )();" ], 'rejects' );
	check( 'a promise that nobody waits for and that is rejected is one FAIL line that says so, and the summary follows once', r.fails.length === 1 && r.fails[0] === 'FAIL  - the suite runs to its end - it left a promise rejected: "rejected" at rejects-smoke.js:4' && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );


	console.log( '\nA throw after the summary\n' );

	r = run( [ "check( 'one', true );", 'done();', "setTimeout( function() { throw new Error( 'after' ) }, 1 );" ], 'after' );
	check( 'a throw after done() is a FAIL line and the status 1, and the summary stays the one that was printed', r.fails.length === 1 && r.fails[0].startsWith( 'FAIL  - the suite runs to its end - it threw "after"' ) && counts( r ).join() === '1 checks, 0 failed' && r.status === 1 );


	console.log( '\nA suite that never reaches done()\n' );

	r = run( [ "check( 'one', true );", "( async function() { await new Promise( function() {} ); done() } )();" ], 'waits' );
	check( 'a suite that waits for what never comes ends with a FAIL line that says it did not reach done(), one summary and the status 1', r.fails.length === 1 && r.fails[0] === 'FAIL  - the suite runs to its end - it ended without reaching done()' && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );

	r = run( [ "check( 'one', true );", 'process.exit( 0 );' ], 'exits' );
	check( 'a suite that exits with 0 after a check and before done() is told with a FAIL line and one summary, and its 0 does not stand', r.fails.length === 1 && r.fails[0] === 'FAIL  - the suite runs to its end - it ended without reaching done()' && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );

	r = run( [ "check( 'one', true );", 'process.exit( 3 );' ], 'exits-three' );
	check( 'a suite that exits with 3 after a check and before done() is told the same, and its 3 stays', r.fails.length === 1 && counts( r ).join() === '2 checks, 1 failed' && r.status === 3 );


	console.log( '\nA process that ran no check\n' );

	r = run( [ "console.log( 'a line of the script: '+ typeof check );" ], 'library' );
	check( 'a script that loads the harness, prints a line and never checks prints that line and nothing else, and its status is 0', r.out.join( '|' ) === 'a line of the script: function' && r.status === 0 );

	r = run( [ "console.error( 'not here' );", 'process.exit( 2 );' ], 'refuses' );
	check( 'a suite that refuses to start and exits with 2 before any check has no line of the harness, and its status is 2', r.out.length === 0 && r.status === 2 );

	console.log( '\nA suite with a listener of its own\n' );

	r = run( [
		'let ended = false;',
		'process.on( \'uncaughtException\', function( error ) { if( ended === true ) return; ended = true; check( \'the suite ran to its end - it was stopped by: \'+ error.message, false ); done() } );',
		"check( 'one', true );",
		"throw new Error( 'own' );"
	], 'own' );
	check( 'a listener of the suite that counts the throw and prints the summary stays the only one: one FAIL line, one summary, status 1', r.fails.length === 1 && r.fails[0] === 'FAIL  - the suite ran to its end - it was stopped by: own' && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );

	r = run( [
		"process.on( 'uncaughtException', function() {} );",
		"check( 'one', true );",
		"throw new Error( 'quiet' );"
	], 'quiet' );
	check( 'a listener that says nothing does not leave the run without a word: the FAIL line, the summary and the status 1 come all the same', r.fails.length === 1 && r.fails[0].startsWith( 'FAIL  - the suite runs to its end - it threw "quiet"' ) && counts( r ).join() === '2 checks, 1 failed' && r.status === 1 );


	console.log( '\nA summary that cannot be written\n' );

	r = run( [ "check( 'one', true );", "console.log = function() { throw new Error( 'cannot write' ) };", "throw new Error( 'first' );" ], 'mute' );
	check( 'where the FAIL line and the summary cannot be written, the status is 1 all the same', r.status === 1 );

}
finally {
	made.forEach( function( file ) { try { fs.unlinkSync( file ) } catch( error ) { } } );
	try { fs.rmdirSync( dir ) } catch( error ) { }
}

done();
