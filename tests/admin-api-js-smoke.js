/**
 *	Nino									A compact filesystembased php framework
 *	admin-api-js-smoke.js	DOM-light checks for the one request helper every
 *										panel talks to the server through (Nino.adminUi.api),
 *										the messages that say what failed (errorText(),
 *										format(), showError()), the status line and the
 *										upload limits.
 *
 *	Usage: node tests/admin-api-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, fills, load, element, fire } = require( './harness.js' );

// --- the words: the real fills, as the workbench's own text files carry them

const TEXT = { en_US : fills('_admin/text/en_US.php'), de_DE : fills('_admin/text/de_DE.php') };

// --- the sandbox

function sandboxFor( locale, options ) {

	options = options || {};

	const sent = [];
	const csrfInputs = [ element('input'), element('input') ];
	csrfInputs.forEach( function( input ) { input.value = 'stale'; input.attributes.name = '_csrf' } );
	const account = element('span');
	account.textContent = '  me@example.com ';
	const wrap = element('div');
	Object.assign( wrap.dataset, options.limits || { uploadBytes : '2097152', uploadPixels : '20000000' } );

	const Nino = {
		dir : '/sub',
		http : { sendRequest : function( uri, method, callback, data ) { sent.push( { uri : uri, method : method, data : data, callback : callback } ) } },
		content : { getText : function( key ) { return TEXT[locale][key] || '' } },
	};

	const sandbox = {
		console : console,
		document : {
			documentElement : null,
			body : null,
			createElement : element, createElementNS : function( space, tag ) { return element( tag ) },
			getElementById : function( id ) { return id === 'admin-user-email' ? account : ( id === 'admin-page-wrap' ? wrap : null ) },
			querySelectorAll : function( selector ) { return selector === 'input[name="_csrf"]' ? csrfInputs : [] },
		},
		Nino : Nino,
		Event : function( type, init ) { this.type = type; this.bubbles = !!( init && init.bubbles ) },
	};
	sandbox.window = sandbox;

	load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

	return { sent : sent, Nino : Nino, sandbox : sandbox, csrfInputs : csrfInputs, account : account };
}

/** An xhr as Nino.http.sendRequest() hands it back: a server's answer has headers */
function answer( status, body ) {
	return { status : status, responseJSON : body, getAllResponseHeaders : function() { return 'content-type: application/json\r\n' } };
}

const T = sandboxFor( 'en_US' );
const api = T.Nino.adminUi.api;

// --- the request

let got = null;
api.call( 'users/save', { mail : 'a@b.c' }, function( status, body ) { got = [ status, body ] }, { file : 'FILE' } );
check( 'a request posts to the project directory + /_admin/ with its trailing slash', T.sent.length === 1 && T.sent[0].uri === '/sub/_admin/' && T.sent[0].method === 'POST' );
check( '...with the action, the payload as json in "data" and the extra multipart fields merged', T.sent[0].data.action === 'users/save' && T.sent[0].data.data === '{"mail":"a@b.c"}' && T.sent[0].data.file === 'FILE' );
T.sent[0].callback( answer( 200, { ok : true } ) );
check( 'the callback is called synchronously from the transport callback with ( status, body )', got !== null && got[0] === 200 && got[1].ok === true );

got = null;
api.call( 'x/y', undefined, function( status, body ) { got = [ status, body ] } );
check( 'a missing payload is an empty object', T.sent[1].data.data === '{}' );
T.sent[1].callback( answer( 400, { error : 'no' } ) );
check( 'a plain refusal is handed back as it is', got[0] === 400 && got[1].error === 'no' );

// --- no handler: the raw status, as in the wizard and in tests

got = null;
api.call( 'x/y', {}, function( status, body ) { got = [ status, body ] } );
T.sent[2].callback( answer( 401, { error : 'not logged in', code : 'session' } ) );
check( 'without a registered handler a session failure is handed back raw, and nothing is asked', got[0] === 401 && got[1].code === 'session' && T.sent.length === 3 );

// --- with a handler: only a session failure is a session failure

const handled = [];
api.onSessionLost( function( check, reason ) { handled.push( { check : check, reason : reason } ) } );

got = null;
api.call( 'x/y', {}, function( status, body ) { got = [ status, body ] } );
T.sent[3].callback( answer( 403, { error : 'not allowed', code : 'not_allowed' } ) );
check( 'a 403 "not allowed" with the code the server sends goes straight to the callback, with no check and no new login', got !== null && got[0] === 403 && got[1].code === 'not_allowed' && T.sent.length === 4 && handled.length === 0 );

got = null;
api.call( 'users/save', {}, function( status, body ) { got = [ status, body ] } );
T.sent[4].callback( answer( 401, { error : 'wrong current password' } ) );
check( 'a 401 without the code is a wrong password, not a lost session - no check', got[0] === 401 && T.sent.length === 5 && handled.length === 0 );

got = null;
api.call( 'users/save', {}, function( status, body ) { got = [ status, body ] } );
T.sent[5].callback( answer( 401, { error : 'wrong current password', code : 'wrong_password', field : 'currentPassword' } ) );
check( '...and neither is a 401 with another code', got[0] === 401 && got[1].field === 'currentPassword' && T.sent.length === 6 && handled.length === 0 );

// --- the second-tab case: the token is not this session's, the account is

got = null;
api.call( 'elements/save', { a : 1 }, function( status, body ) { got = [ status, body ] } );
T.sent[6].callback( answer( 403, { error : 'x', code : 'csrf' } ) );
check( 'a csrf failure asks once whose session this is, with GET ?session=1 on the same endpoint', T.sent.length === 8 && T.sent[7].method === 'GET' && T.sent[7].uri === '/sub/_admin/?session=1' && got === null );
T.sent[7].callback( answer( 200, { user : 'me@example.com', csrf : 'fresh-token' } ) );
check( 'the fresh token is written into every csrf field of the page', T.csrfInputs.every( input => input.value === 'fresh-token' ) );
check( 'the same account: the request is sent again, once, as it was', T.sent.length === 9 && T.sent[8].data.action === 'elements/save' && T.sent[8].data.data === '{"a":1}' && handled.length === 0 );
T.sent[8].callback( answer( 200, { ok : 1 } ) );
check( '...and the replay answers the original caller', got !== null && got[0] === 200 && got[1].ok === 1 );

got = null;
api.call( 'elements/save', {}, function( status, body ) { got = [ status, body ] } );
T.sent[9].callback( answer( 403, { error : 'x', code : 'csrf' } ) );
T.sent[10].callback( answer( 200, { user : 'me@example.com', csrf : 'again' } ) );
T.sent[11].callback( answer( 403, { error : 'x', code : 'csrf' } ) );
check( 'a second session failure is not sent a third time - it goes to the callback', got !== null && got[0] === 403 && got[1].code === 'csrf' && T.sent.length === 12 );

// --- three requests at once share one check

const results = [];
[ 'a', 'b', 'c' ].forEach( function( name ) { api.call( 'x/'+ name, {}, function( status ) { results.push( name+ status ) } ) } );
const base = T.sent.length - 3;
T.sent[base].callback( answer( 403, { code : 'csrf', error : 'x' } ) );
T.sent[base + 1].callback( answer( 403, { code : 'csrf', error : 'x' } ) );
T.sent[base + 2].callback( answer( 401, { code : 'session', error : 'x' } ) );
const checkRequests = T.sent.slice( base + 3 ).filter( r => r.method === 'GET' );
check( 'three parallel failures share one GET', checkRequests.length === 1 && T.sent.length === base + 4 );
T.sent[base + 3].callback( answer( 200, { user : 'me@example.com', csrf : 't3' } ) );
check( 'and all three are sent again', T.sent.length === base + 7 && T.sent.slice( base + 4 ).map( r => r.data.action ).join() === 'x/a,x/b,x/c' );
T.sent.slice( base + 4 ).forEach( r => r.callback( answer( 200, {} ) ) );
check( '...each answering its own caller', results.join() === 'a200,b200,c200' );

// a request sent while the check is open waits with the others
const late = [];
api.call( 'x/first', {}, function( status ) { late.push( 'first'+ status ) } );
T.sent[T.sent.length - 1].callback( answer( 403, { code : 'csrf', error : 'x' } ) );
const before = T.sent.length;
api.call( 'x/second', {}, function( status ) { late.push( 'second'+ status ) } );
check( 'a request made while the check is open is not sent yet', T.sent.length === before );
T.sent[before - 1].callback( answer( 200, { user : 'me@example.com', csrf : 't4' } ) );
check( '...it is sent with the replays', T.sent.slice( before ).map( r => r.data.action ).join() === 'x/first,x/second' );
T.sent.slice( before ).forEach( r => r.callback( answer( 200, {} ) ) );

// --- logged out: the handler decides, a login resumes

const loggedOut = [];
const handledOut = [];
api.onSessionLost( function( check, reason ) { handledOut.push( { check : check, reason : reason } ) } );
api.call( 'text/save', { k : 1 }, function( status, body ) { loggedOut.push( [ status, body ] ) } );
let n = T.sent.length;
T.sent[n - 1].callback( answer( 401, { error : 'not logged in', code : 'session' } ) );
T.sent[n].callback( answer( 200, { user : '', csrf : 'anonymous-token' } ) );
check( 'a logged-out session calls the handler once, with the reason and the check to call after a login', handledOut.length === 1 && handledOut[0].reason === 'expired' && typeof handledOut[0].check === 'function' );
check( '...the anonymous session\'s token is in the page for the login that follows, and nothing is sent again', T.csrfInputs.every( input => input.value === 'anonymous-token' ) && T.sent.length === n + 1 && loggedOut.length === 0 );
let outcome = null;
handledOut[0].check( function( what ) { outcome = what } );
T.sent[n + 1].callback( answer( 200, { user : 'me@example.com', csrf : 'after-login' } ) );
check( 'after a login of the same account the waiting request is sent again and the check says it resumed', outcome === 'resumed' && T.sent.length === n + 3 && T.sent[n + 2].data.action === 'text/save' && T.csrfInputs.every( input => input.value === 'after-login' ) );
T.sent[n + 2].callback( answer( 200, { ok : 1 } ) );
check( '...which answers the original caller', loggedOut.length === 1 && loggedOut[0][0] === 200 );

// --- another account: never replayed

const otherResults = [];
const otherHandled = [];
api.onSessionLost( function( check, reason ) { otherHandled.push( reason ) } );
api.call( 'text/save', {}, function( status ) { otherResults.push( status ) } );
n = T.sent.length;
T.sent[n - 1].callback( answer( 403, { error : 'x', code : 'csrf' } ) );
T.sent[n].callback( answer( 200, { user : 'someone@else.example', csrf : 'theirs' } ) );
check( 'another account is signed in: the request is not sent again, the handler is told "other"', T.sent.length === n + 1 && otherHandled.join() === 'other' && otherResults.length === 0 );
check( '...and the page keeps its own token: a request outside the api must not be saved by the other account', T.csrfInputs.every( input => input.value === 'after-login' ) );
check( '...and the request waits for the dialog: api.waiting() says so', api.waiting() === true );

// A request made while the dialog is open waits with the first one
const waited = [];
api.call( 'x/waits', {}, function( status, body ) { waited.push( [ status, body ] ) } );
check( 'a request made while the dialog is open is held back', T.sent.length === n + 1 && waited.length === 0 );

// The person closes the dialog: nobody can log in as the account the form was filled in for
api.dismiss();
check( 'closing the dialog releases the request that was answered: it gets the answer it already had, and is not sent again', otherResults.length === 1 && otherResults[0] === 403 && api.waiting() === false );
check( '...the one that only waited is sent once as it is, and no dialog opens when it too finds the session gone', T.sent.length === n + 2 && T.sent[n + 1].data.action === 'x/waits' );
T.sent[n + 1].callback( answer( 403, { error : 'x', code : 'csrf' } ) );
check( '...its answer goes to its caller, not into another check', waited.length === 1 && waited[0][0] === 403 && T.sent.length === n + 2 && otherHandled.join() === 'other' && api.waiting() === false );
api.dismiss();
check( 'dismissing when nothing waits does nothing', T.sent.length === n + 2 );

// --- a login that cannot happen: the person gives up on an expired session

const gaveUp = [];
const expiredHandled = [];
api.onSessionLost( function( check, reason ) { expiredHandled.push( { check : check, reason : reason } ) } );
api.call( 'users/save', { a : 1 }, function( status, body ) { gaveUp.push( [ status, body ] ) } );
n = T.sent.length;
T.sent[n - 1].callback( answer( 401, { error : 'not logged in', code : 'session' } ) );
T.sent[n].callback( answer( 200, { user : '', csrf : 'anonymous-2' } ) );
check( 'an expired session waits for the login', expiredHandled.length === 1 && expiredHandled[0].reason === 'expired' && api.waiting() === true && gaveUp.length === 0 );
api.dismiss();
check( '...and when the person closes the dialog instead (the account is gone, the password changed) the request gets its 401 "session" and the panel can show it', gaveUp.length === 1 && gaveUp[0][0] === 401 && gaveUp[0][1].code === 'session' && api.waiting() === false && T.sent.length === n + 1 );

// --- a login answered after the requests were given up still teaches the page its new token

const afterGiveUp = [];
expiredHandled[0].check( function( what, status ) { afterGiveUp.push( [ what, status ] ) } );
check( 'the check asks even when nothing waits any more', T.sent.length === n + 2 && T.sent[n + 1].method === 'GET' && T.sent[n + 1].uri === '/sub/_admin/?session=1' );
T.sent[n + 1].callback( answer( 200, { user : 'me@example.com', csrf : 'rotated-by-login' } ) );
check( '...the page takes the token the login rotated to, and the check says it resumed', afterGiveUp.length === 1 && afterGiveUp[0][0] === 'resumed' && T.csrfInputs.every( input => input.value === 'rotated-by-login' ) && T.sent.length === n + 2 );

// --- a check that fails: the requests get the answers they had

const failed = [];
api.onSessionLost( function() {} );
api.call( 'text/save', {}, function( status, body ) { failed.push( [ status, body ] ) } );
n = T.sent.length;
T.sent[n - 1].callback( answer( 401, { error : 'not logged in', code : 'session' } ) );
T.sent[n].callback( answer( 500, null ) );
check( 'when the check itself fails the request gets the answer it already had', failed.length === 1 && failed[0][0] === 401 && failed[0][1].code === 'session' && api.waiting() === false );

// --- renew: the token the session holds, for a caller that sends one request of its own

const renewed = [];
const renewBefore = T.sent.length;
T.csrfInputs.forEach( input => { input.value = 'old' } );
api.renew( function( info ) { renewed.push( info ) } );
check( 'renew asks whose session this is with GET ?session=1 on the endpoint of the workbench, and waits for the answer', T.sent.length === renewBefore + 1 && T.sent[renewBefore].method === 'GET' && T.sent[renewBefore].uri === '/sub/_admin/?session=1' && renewed.length === 0 );
T.sent[renewBefore].callback( answer( 200, { user : 'someone@else.example', csrf : 'held-now' } ) );
check( '...puts the token into every csrf field of the page whoever is signed in - the caller has no form to keep for an account - and hands the answer on', T.csrfInputs.every( input => input.value === 'held-now' ) && renewed.length === 1 && renewed[0].user === 'someone@else.example' && renewed[0].csrf === 'held-now' );
api.renew( function( info ) { renewed.push( info ) } );
T.sent[T.sent.length - 1].callback( answer( 200, { user : '', csrf : 'anonymous-3' } ) );
check( '...a session that is gone has a token too, which is the one to sign in with', renewed[1].user === '' && T.csrfInputs.every( input => input.value === 'anonymous-3' ) );
api.renew( function( info ) { renewed.push( info ) } );
T.sent[T.sent.length - 1].callback( answer( 500, null ) );
api.renew( function( info ) { renewed.push( info ) } );
T.sent[T.sent.length - 1].callback( answer( 200, { user : 5 } ) );
check( '...an answer that is none - a failure, a body without the two values - is null, and no field is touched', renewed[2] === null && renewed[3] === null && T.csrfInputs.every( input => input.value === 'anonymous-3' ) );

// --- offline is not a server error

const offline = [];
api.call( 'x/y', {}, function( status, body ) { offline.push( [ status, body ] ) } );
T.sent[T.sent.length - 1].callback( { status : 500, responseJSON : '', getAllResponseHeaders : function() { return '' } } );
check( 'a request that never got an answer (no response headers) is told as offline', offline[0][0] === 500 && offline[0][1].code === 'offline' );
api.call( 'x/y', {}, function( status, body ) { offline.push( [ status, body ] ) } );
T.sent[T.sent.length - 1].callback( answer( 500, { error : 'boom' } ) );
check( 'a server\'s own 500 keeps its body', offline[1][0] === 500 && offline[1][1].error === 'boom' );
check( 'an xhr stand-in without the method is an answer', ( function() { let r = null; api.call( 'x/y', {}, function( s, b ) { r = b } ); T.sent[T.sent.length - 1].callback( { status : 500, responseJSON : { error : 'x' } } ); return r.error === 'x' } )() );

api.onSessionLost( null );

// --- words

const ui = T.Nino.adminUi;

check( 'format() fills the placeholders in order', ui.format( '%s of %d (%n)', 'a', 2, 3 ) === 'a of 2 (3)' );
check( 'format() reads "$&" and "$$" in a param as typed - they are what somebody typed', ui.format( 'Key %s', 'a$&b$$c' ) === 'Key a$&b$$c' );
check( 'format() leaves a placeholder without a param as it is', ui.format( '%s and %s', 'one' ) === 'one and %s' );
check( 'format() takes a missing text for an empty one', ui.format( undefined ) === '' );
check( 'a number with a fraction is written the way the language writes it', ui.format( '%s MB', 0.5 ) === '0.5 MB' && sandboxFor('de_DE').Nino.adminUi.format( '%s MB', 0.5 ) === '0,5 MB' && sandboxFor('de_DE').Nino.adminUi.format( '%s MB', 8 ) === '8 MB' && sandboxFor('de_DE').Nino.adminUi.format( '%s', '0.5' ) === '0.5' );

function errorText( locale, status, response, key ) {
	const s = sandboxFor( locale );
	return s.Nino.adminUi.api.errorText( status, response, key );
}

check( 'every sentence of the workbench this suite compares with is a fill in both languages, none of them empty', [ '/_admin/error/image_too_large', '/_admin/error/image_too_many_pixels', '/_admin/error/not_allowed', '/_admin/error/wrong_password', '/_admin/common/error/save', '/_admin/common/error/request', '/_admin/common/error/offline', '/_admin/common/msg/saving', '/_admin/common/msg/dirty', '/_admin/common/msg/saved', '/_admin/common/hint/upload' ]
	.every( key => [ 'en_US', 'de_DE' ].every( l => typeof TEXT[l][key] === 'string' && TEXT[l][key].trim() !== '' ) ) );

// What the text file of a language says for a key, with its params put in the way the workbench puts them in: no sentence is spelled out here
function worded( locale, key, ...params ) {
	return sandboxFor( locale ).Nino.adminUi.format( TEXT[locale][key], ...params );
}

check( 'a code the interface has words for is said in them, with its params', errorText( 'en_US', 400, { error : 'image too large', code : 'image_too_large', params : [ 8 ] } ) === worded( 'en_US', '/_admin/error/image_too_large', 8 ) && worded( 'en_US', '/_admin/error/image_too_large', 8 ).includes( '8' ) );
check( '...in German too', errorText( 'de_DE', 400, { error : 'x', code : 'image_too_many_pixels', params : [ 20 ] } ) === worded( 'de_DE', '/_admin/error/image_too_many_pixels', 20 ) && worded( 'de_DE', '/_admin/error/image_too_many_pixels', 20 ).includes( '20' ) );
check( '...without the status number: the sentence says what happened', errorText( 'en_US', 413, { error : 'x', code : 'upload_too_large', params : [ 2 ] } ).includes( '(413)' ) === false );
check( 'a 403 "not allowed" is told in the sentence of the workbench, in both languages, without the status number and the English word of the server', errorText( 'en_US', 403, { error : 'not allowed', code : 'not_allowed' }, '/_admin/common/error/save' ) === TEXT.en_US['/_admin/error/not_allowed'] && TEXT.en_US['/_admin/error/not_allowed'] !== TEXT.de_DE['/_admin/error/not_allowed'] && /403|not allowed/.test( TEXT.en_US['/_admin/error/not_allowed'] ) === false
	&& errorText( 'de_DE', 403, { error : 'not allowed', code : 'not_allowed' }, '/_admin/common/error/save' ) === TEXT.de_DE['/_admin/error/not_allowed'] && /403|not allowed/.test( TEXT.de_DE['/_admin/error/not_allowed'] ) === false );
check( 'params are never read as replacement patterns', errorText( 'en_US', 400, { error : 'x', code : 'image_too_large', params : [ '$&' ] } ) === TEXT.en_US['/_admin/error/image_too_large'].split( '%s' ).join( '$&' ) && TEXT.en_US['/_admin/error/image_too_large'].includes( '%s' ) );
check( 'a code without words falls to the server\'s own message, with the status', errorText( 'en_US', 400, { error : 'a veto the project wrote', code : 'no_such_code_yet' }, '/_admin/common/error/save' ) === '(400) a veto the project wrote' );
check( 'a body without a message falls to the panel\'s own sentence, with the status', errorText( 'en_US', 500, null, '/_admin/common/error/save' ) === '(500) '+ TEXT.en_US['/_admin/common/error/save'] );
check( '...a key or literal text alike', errorText( 'en_US', 500, {}, 'Could not do that.' ) === '(500) Could not do that.' );
check( '...and the generic request failure when it has neither', errorText( 'en_US', 502, undefined ) === '(502) '+ TEXT.en_US['/_admin/common/error/request'] );
check( 'a request that never arrived is told as that, without a status', errorText( 'en_US', 500, { code : 'offline' }, '/_admin/common/error/save' ) === TEXT.en_US['/_admin/common/error/offline'] );
// Sentences under every form a code could take, so that a lookup that is made shows: only a hyphen is let into a code besides the letters, digits and underscores
[ 'probe_files-many', 'a/b', 'a.b', '../x', 'a[[b', 'A', 'a b', '-a', '_a', 'a-' ].forEach( code => { TEXT.en_US['/_admin/error/'+ code] = 'SENTENCE %s' } );
check( 'a code with a hyphen - themelab_package_files-many - is said in the words of the interface, with its params', errorText( 'en_US', 400, { error : 'x', code : 'probe_files-many', params : [ 3 ] } ) === 'SENTENCE 3' );
check( '...and no other form gets in: a slash, a dot, a way up, brackets, a capital, a space, a first hyphen or underscore are never looked up',
	[ 'a/b', 'a.b', '../x', 'a[[b', 'A', 'a b', '-a', '_a', 'a\n' ].every( code => errorText( 'en_US', 400, { error : 'x', code : code } ) === '(400) x' ) );
check( 'a code that is not a slug is never looked up', errorText( 'en_US', 400, { error : 'x', code : '../common/error/save' }, '' ) === '(400) x' );

// showError() writes the error text into a container, replacing what stood there
const container = element('div');
container.appendChild( element('span') );
const shown = T.Nino.adminUi.showError( container, 500, { error : 'boom' }, '/_admin/common/error/load' );
check( 'showError() replaces the container\'s content with one error paragraph', container.children.length === 1 && container.children[0] === shown && shown.className === 'nino-admin-error' && shown.textContent === '(500) boom' );

// --- the status line

const model = ui.statusModel;
check( 'the model knows idle, dirty, saving, saved and error', [ 'idle', 'dirty', 'saving', 'saved', 'error' ].every( s => model( s ).state === s ) && model( 'whatever' ).state === 'idle' );
check( 'saved has no words of its own: the line stays empty, the toast and the badge say it', model( 'saved' ).key === '' && model( 'saved' ).params.length === 0 );
check( '...and the keys of the other states are fills of the shared text, in both languages', [ 'saving', 'dirty' ].every( s => [ 'en_US', 'de_DE' ].every( l => TEXT[l][ model( s ).key ] !== undefined ) ) && [ 'en_US', 'de_DE' ].every( l => TEXT[l]['/_admin/common/msg/saved'] !== undefined ) );

const line = element('p');
const form = element('form');
const mail = element('input');
mail.dataset.field = 'mail';
const pw = element('input');
pw.attributes.name = 'currentPassword';
form.appendChild( mail );
form.appendChild( pw );
const status = ui.status( line );
status.bind( form );
status.saved( new Date( 2026, 0, 5, 9, 4 ) );
check( 'saved: an empty line with its data-state and a polite status role', line.textContent === '' && line.dataset.state === 'saved' && line.attributes.role === 'status' && line.attributes['aria-live'] === 'polite' && line.classList.contains('nino-admin-status') );
fire( form, 'input' );
check( 'typing into the form turns saved into unsaved changes', line.dataset.state === 'dirty' && line.textContent === TEXT.en_US['/_admin/common/msg/dirty'] );
const upload = element('input');
upload.type = 'file';
status.saved( new Date( 2026, 0, 5, 9, 4 ) );
fire( form, 'change', { target : upload } );
check( 'a picked file does not turn saved into unsaved - the upload saves it', line.dataset.state === 'saved' );
const searchBox = element('input');
searchBox.type = 'search';
fire( form, 'input', { target : searchBox } );
check( 'a search box (the element picker) is not an edit', line.dataset.state === 'saved' );

// ...but what the picker chooses is: add, move and remove each write the hidden value and say so
function findIn( node, test ) {
	let found = null;
	( function walk( n ) { n.children.forEach( function( c ) { if( found === null && test( c ) ) found = c; walk( c ) } ) } )( node );
	return found;
}
function buttons( node, name ) {
	const hits = [];
	( function walk( n ) { n.children.forEach( function( c ) { if( c.tagName === 'BUTTON' && c.getAttribute('aria-label') === name ) hits.push( c ); walk( c ) } ) } )( node );
	return hits;
}
const picker = ui.elementList( { key : 'related', label : 'Related', value : [], limit : 0, text : { add : 'Add', up : 'Up', down : 'Down', remove : 'Remove' },
	options : [ { value : '/posts/a', label : 'Alpha' }, { value : '/posts/b', label : 'Beta' } ] } );
form.appendChild( picker );
const pickerSearch = findIn( picker, c => c.type === 'search' );
status.saved( new Date( 2026, 0, 5, 9, 41 ) );
pickerSearch.value = 'alp';
fire( pickerSearch, 'input' );
check( 'typing into the picker\'s search box alone leaves saved as it is', line.dataset.state === 'saved' );
buttons( picker, 'Add' )[0].click();
check( 'adding a reference turns saved into unsaved changes', line.dataset.state === 'dirty' && findIn( picker, c => c.dataset.field === 'related' ).value === '["/posts/a"]' );
pickerSearch.value = '';
fire( pickerSearch, 'input' );
buttons( picker, 'Add' )[0].click();
status.saved( new Date( 2026, 0, 5, 9, 42 ) );
buttons( picker, 'Down' )[0].click();
check( 'moving a reference turns saved into unsaved changes', line.dataset.state === 'dirty' && findIn( picker, c => c.dataset.field === 'related' ).value === '["/posts/b","/posts/a"]' );
status.saved( new Date( 2026, 0, 5, 9, 43 ) );
buttons( picker, 'Remove' )[0].click();
check( 'removing a reference turns saved into unsaved changes', line.dataset.state === 'dirty' && findIn( picker, c => c.dataset.field === 'related' ).value === '["/posts/a"]' );
status.saved( new Date( 2026, 0, 5, 9, 4 ) );
fire( form, 'input', { target : pw } );
status.saving();
fire( form, 'change' );
check( 'a save in flight stays "saving" whatever is typed', line.dataset.state === 'saving' && line.textContent === TEXT.en_US['/_admin/common/msg/saving'] );
status.saved( new Date( 2026, 0, 5, 9, 5 ) );
check( '...but what was typed meanwhile is not in what was saved: the line ends in unsaved changes', line.dataset.state === 'dirty' && line.textContent === TEXT.en_US['/_admin/common/msg/dirty'] );
status.saving();
status.saved( new Date( 2026, 0, 5, 9, 6 ) );
check( 'a save nothing was typed during ends in saved, as before', line.dataset.state === 'saved' && line.textContent === '' );
status.saving();
fire( form, 'input' );
status.saving();
status.saved( new Date( 2026, 0, 5, 9, 7 ) );
check( '...and what was typed before a later save is forgotten with it', line.dataset.state === 'saved' );
status.saving();
fire( form, 'input' );
status.error( 500, { error : 'boom' } );
status.saving();
status.saved( new Date( 2026, 0, 5, 9, 8 ) );
check( '...as is what was typed during a save that failed, once the next save starts', line.dataset.state === 'saved' );

status.error( 401, { error : 'wrong current password', code : 'wrong_password', field : 'currentPassword' }, '/_admin/users/error/save' );
check( 'an error says what failed, as an alert', line.dataset.state === 'error' && line.textContent === TEXT.en_US['/_admin/error/wrong_password'] && line.attributes.role === 'alert' && line.attributes['aria-live'] === 'assertive' );
check( '...marks the field the server named (by name or data-field) invalid and focuses it', pw.attributes['aria-invalid'] === 'true' && pw.focused === true && mail.attributes['aria-invalid'] === undefined );
fire( pw, 'input' );
check( '...and lets it go at the next thing typed', pw.attributes['aria-invalid'] === undefined );
check( '...while the refusal itself stays on screen until the next save', line.dataset.state === 'error' && line.textContent === TEXT.en_US['/_admin/error/wrong_password'] );

status.error( 400, { error : 'x', code : 'users_invalid_mail', field : 'mail' } );
check( 'a field is found by data-field too', mail.attributes['aria-invalid'] === 'true' );
status.saved();
check( 'a later state lets go of the mark', mail.attributes['aria-invalid'] === undefined );

status.error( 400, { error : 'x', field : 'x"] , body [data-field="' } );
check( 'a field name that is not a plain key is never put into a selector', line.dataset.state === 'error' );
status.fail( 'Fill in the title.' );
check( 'a refusal the panel made itself shows its own words as an error', line.textContent === 'Fill in the title.' && line.dataset.state === 'error' );
status.dirty( 'A copy - name it and save.' );
check( 'unsaved can carry the panel\'s own words', line.textContent === 'A copy - name it and save.' && line.dataset.state === 'dirty' );
status.idle();
check( 'idle is empty', line.textContent === '' && line.dataset.state === 'idle' );

const told = [];
const say = ui.say;
ui.say = function( text ) { told.push( text ) };
const labelled = ui.status( element('p'), { saved : 'Stored', dirty : 'Changed' } );
labelled.saved();
check( 'a caller\'s label for saved is the sentence of the toast, and the line is empty', told.length === 1 && told[0] === 'Stored' && labelled.element.textContent === '' );
status.saving();
status.saved();
check( 'a save that went well says the shared sentence as a toast', told.length === 2 && told[1] === TEXT.en_US['/_admin/common/msg/saved'] );
fire( form, 'input' );
status.saving();
fire( form, 'input' );
status.saved();
check( 'a save that had input typed meanwhile says nothing: it is no success', told.length === 2 && line.dataset.state === 'dirty' );
ui.say = say;
labelled.dirty();
check( '...for every state they name', labelled.element.textContent === 'Changed' );

const narrowed = ui.status( element('p') );
const narrowedForm = element('form');
let dirtyAnswer = false;
narrowed.bind( narrowedForm, function() { return dirtyAnswer } );
narrowed.saved();
fire( narrowedForm, 'input' );
check( 'bind() asks the panel whether it is dirty - nothing is held twice', narrowed.state === 'saved' );
dirtyAnswer = true;
fire( narrowedForm, 'input' );
check( '...and follows the answer', narrowed.state === 'dirty' );
dirtyAnswer = false;
fire( narrowedForm, 'input' );
check( '...back as well, when what was typed is undone', narrowed.state === 'idle' );

// --- the sentence at a field

const fields = element('form');
const nameLabel = element('label');
const nameInput = element('input');
nameLabel.appendChild( nameInput );
fields.appendChild( nameLabel );
// Whatever the caller says: the helper owns no strings, and this one is no sentence of the workbench
const said = 'SENTENCE';
const sentence = ui.fieldError( nameLabel, nameInput, 'name-error', said );
check( 'a sentence at a field is a paragraph of the field error type, after the label and not in it', sentence.tagName === 'P' && sentence.id === 'name-error' && sentence.className === 'nino-admin-field-error' && sentence.textContent === said
	&& fields.children.indexOf( sentence ) === fields.children.indexOf( nameLabel ) + 1 && nameLabel.children.indexOf( sentence ) === -1 );
check( '...the control is marked invalid and points at the sentence, which is not an alert', nameInput.attributes['aria-invalid'] === 'true' && nameInput.attributes['aria-describedby'] === 'name-error' && sentence.attributes.role === undefined );

const block = element('div');
const notes = element('textarea');
block.appendChild( notes );
const last = ui.fieldError( block, notes, 'notes-error', 'x' );
check( 'a block that is no label gets the sentence at its end', block.children[block.children.length - 1] === last && notes.attributes['aria-describedby'] === 'notes-error' );

const editor = element('div');
ui.fieldError( editor, null, 'body-error', 'x' );
check( 'no control marks nothing - an editor marks itself', editor.attributes['aria-invalid'] === undefined && editor.attributes['aria-describedby'] === undefined && editor.children.length === 1 );

fields.appendChild( block );
ui.clearFieldErrors( fields );
check( 'clearing a form takes every sentence and every mark off again', fields.children.indexOf( sentence ) === -1 && block.children.indexOf( last ) === -1
	&& nameInput.attributes['aria-invalid'] === undefined && nameInput.attributes['aria-describedby'] === undefined && notes.attributes['aria-invalid'] === undefined && notes.attributes['aria-describedby'] === undefined );
check( '...and nothing else: the labels and the controls stay', fields.children.indexOf( nameLabel ) !== -1 && nameLabel.children[0] === nameInput && block.children[0] === notes );

// --- the limits

check( 'limits() reads what the shell wrote onto its wrapper', JSON.stringify( ui.limits() ) === '{"bytes":2097152,"pixels":20000000}' );
check( 'limits() of a page that carries none are 0 - no check', JSON.stringify( sandboxFor( 'en_US', { limits : { uploadBytes : '', uploadPixels : 'x' } } ).Nino.adminUi.limits() ) === '{"bytes":0,"pixels":0}' );
check( 'megabytes() rounds to one decimal', ui.megabytes( 8388608 ) === 8 && ui.megabytes( 2097152 ) === 2 && ui.megabytes( 524288 ) === 0.5 );

const hint = ui.uploadHint();
// The sentence of the hint as the text file of a language holds it, with its two places filled by the size and the megapixels
function uploadHinted( locale ) {
	return TEXT[locale]['/_admin/common/hint/upload'].replace( '%s', '2' ).replace( '%s', '20' );
}
check( 'the upload hint names the size and the megapixels, permanently', hint.textContent === uploadHinted( 'en_US' ) && TEXT.en_US['/_admin/common/hint/upload'].split( '%s' ).length === 3 && hint.className === 'nino-admin-hint' );
check( '...and is not drawn where the limits are unknown', sandboxFor( 'en_US', { limits : { uploadBytes : '0', uploadPixels : '0' } } ).Nino.adminUi.uploadHint() === null );
check( '...in German too', sandboxFor( 'de_DE' ).Nino.adminUi.uploadHint().textContent === uploadHinted( 'de_DE' ) && TEXT.de_DE['/_admin/common/hint/upload'].split( '%s' ).length === 3 && uploadHinted( 'de_DE' ) !== uploadHinted( 'en_US' ) );
// The hint of a place that scales its photos is another sentence of the workbench than the one of the limits, in each language
const SCALED = '/_admin/common/hint/upload-scaled';
check( 'a place that scales its photos says so, not the limits', ui.uploadHint( { scaled : true } ).textContent === TEXT.en_US[SCALED] && TEXT.en_US[SCALED].trim() !== '' && TEXT.en_US[SCALED] !== uploadHinted( 'en_US' ) && ui.uploadHint( { scaled : true } ).className === 'nino-admin-hint' );
check( '...in German too, and the hint of the limits is drawn for an option that is not set', sandboxFor( 'de_DE' ).Nino.adminUi.uploadHint( { scaled : true } ).textContent === TEXT.de_DE[SCALED] && TEXT.de_DE[SCALED].trim() !== '' && TEXT.de_DE[SCALED] !== TEXT.en_US[SCALED] && ui.uploadHint( {} ).textContent === uploadHinted( 'en_US' ) );
check( '...and is not drawn where the limits are unknown', sandboxFor( 'en_US', { limits : { uploadBytes : '0', uploadPixels : '0' } } ).Nino.adminUi.uploadHint( { scaled : true } ) === null );

let rejected = 'unset';
ui.checkImage( { size : 3 * 1048576 }, function( r ) { rejected = r } );
check( 'a file above the byte limit is refused before it is sent, with the server\'s own code', rejected !== null && rejected.code === 'image_too_large' && rejected.params[0] === 2 );
ui.checkImage( { size : 1000 }, function( r ) { rejected = r } );
check( 'a file within it passes where the browser cannot count pixels', rejected === null );

const pixels = sandboxFor( 'en_US' );
const big = { size : 1000, w : 6000, h : 4000 };
const small = { size : 1000, w : 800, h : 600 };
const unreadable = { size : 1000 };
pixels.sandbox.createImageBitmap = function( file ) { return file.w === undefined ? Promise.reject( new Error('no') ) : Promise.resolve( { width : file.w, height : file.h, close : function() { file.closed = true } } ) };
Promise.all( [ big, small, unreadable ].map( file => new Promise( function( resolve ) { pixels.Nino.adminUi.checkImage( file, function( r ) { resolve( r ) } ) } ) ) ).then( function( answers ) {
	check( 'above the pixel limit it is refused with the megapixels', answers[0] !== null && answers[0].code === 'image_too_many_pixels' && answers[0].params[0] === 20 && big.closed === true );
	check( '...below it passes', answers[1] === null && small.closed === true );
	check( '...and a file the browser cannot decode is left to the server', answers[2] === null );

	return fitImages();
} );

// --- the plan of a photo that is to be sent: no picture, only numbers

const lim = { bytes : 2097152, pixels : 20000000 };
const MB = 1048576;
const plan = function( source, want, limits ) { return ui.fitPlan( Object.assign( { type : 'image/jpeg', bytes : 1000 }, source ), want, limits || lim ) };
const covers = function( step, want ) { return step.width >= want.width && step.height >= want.height };

check( 'a photo that fits in bytes and pixels and is not larger than the place wants goes out as it is', plan( { width : 1600, height : 900, bytes : 500000 }, { width : 1200, height : 675 } ).original === true && plan( { width : 1600, height : 900, bytes : 500000 }, { width : 1200, height : 675 } ).steps.length === 0 );
check( '...and so does one that is larger than the place wants, as long as it fits: a file of 332 KB at 4000 x 3000 is not made larger by a copy', plan( { width : 4000, height : 3000, bytes : 332000 }, { width : 1200, height : 675 } ).original === true && plan( { width : 4000, height : 3000, bytes : 332000 }, null ).original === true && plan( { type : 'image/png', width : 3000, height : 3000, bytes : 53000 }, { width : 1200, height : 675 } ).original === true );
check( '...a file over the bytes is a copy at any size', plan( { width : 3001, height : 2000, bytes : 3 * MB }, null ).original === false && plan( { width : 1600, height : 900, bytes : 3 * MB }, { width : 1200, height : 675 } ).original === false );
check( 'a file over the bytes a request can carry is a copy - the limit less 16 KB', plan( { width : 1600, height : 900, bytes : lim.bytes - 16384 }, null ).original === true && plan( { width : 1600, height : 900, bytes : lim.bytes - 16383 }, null ).original === false && plan( { width : 1600, height : 900 }, null ).bytes === lim.bytes - 16384 );
check( '...and with no byte limit known there are no bytes to keep: a file is not touched, a photo over the pixels gets one copy', plan( { width : 1600, height : 900, bytes : 90 * MB }, null, { bytes : 0, pixels : 0 } ).original === true && plan( { width : 6000, height : 4000, bytes : 90 * MB }, null, { bytes : 0, pixels : 20000000 } ).steps.length === 1 );
check( 'a photo over the pixels the server takes is a copy, under them', plan( { width : 6000, height : 4000, bytes : 1000 }, { width : 6000, height : 4000 }, { bytes : 0, pixels : 20000000 } ).original === false && plan( { width : 6000, height : 4000, bytes : 1000 }, { width : 6000, height : 4000 }, { bytes : 0, pixels : 20000000 } ).steps[0].width * plan( { width : 6000, height : 4000, bytes : 1000 }, { width : 6000, height : 4000 }, { bytes : 0, pixels : 20000000 } ).steps[0].height <= 20000000 );
check( 'a picture of no size is left as it is, to the server', plan( { width : 0, height : 0, bytes : 90 * MB }, null ).original === true );

const wide = plan( { width : 4000, height : 3000, bytes : 6 * MB }, { width : 1920, height : 1080 } );
check( 'a copy is twice the target where the picture covers it, with no more pixels than the original, a JPEG', wide.original === false && wide.type === 'image/jpeg' && wide.extension === 'jpg' && wide.steps[0].width === 3840 && wide.steps[0].height === 2880 );
const portrait = plan( { width : 3000, height : 4000, bytes : 6 * MB }, { width : 1200, height : 675 } );
check( '...for a portrait, by the side that needs more', portrait.steps[0].width === 2400 && portrait.steps[0].height === 3200 );
const tiny = plan( { width : 2000, height : 1500, bytes : 6 * MB }, { width : 1920, height : 1080 } );
check( '...and never larger than the original: the first size is the original when twice the target is more', tiny.steps[0].width === 2000 && tiny.steps[0].height === 1500 );
const pano = plan( { width : 6000, height : 1000, bytes : 6 * MB }, { width : 600, height : 338 } );
check( 'a panorama is not cut below the target in height: 6000 x 1000 for 600 x 338 is 4056 x 676, which still covers it', pano.steps.every( step => covers( step, { width : 600, height : 338 } ) ) && pano.steps[0].width === 4056 && pano.steps[0].height === 676 );
const panoSq = plan( { width : 6000, height : 1000, bytes : 6 * MB }, { width : 1200, height : 675 } );
check( '...and a target that the longest-edge rule would cut short (2400 x 400 for 1200 x 675) is sent at 6000 x 1000', panoSq.original === false && panoSq.steps[0].width === 6000 && panoSq.steps[0].height === 1000 && panoSq.steps.every( step => covers( step, { width : 1200, height : 675 } ) ) );
const free = plan( { width : 4000, height : 3000, bytes : 6 * MB }, null );
check( 'with no target the longest edge is 3000 pixels', free.steps[0].width === 3000 && free.steps[0].height === 2250 );

check( 'a PNG, a GIF and a WebP become PNG, which can be see-through', [ 'image/png', 'image/gif', 'image/webp' ].every( type => { const p = plan( { type : type, width : 4000, height : 3000, bytes : 6 * MB }, null ); return p.type === 'image/png' && p.extension === 'png' && p.steps.every( step => step.quality === null ) } ) );
check( '...any other becomes a JPEG', [ 'image/jpeg', 'image/bmp', '' ].every( type => { const p = plan( { type : type, width : 4000, height : 3000, bytes : 6 * MB }, null ); return p.type === 'image/jpeg' && p.extension === 'jpg' && p.steps.every( step => step.quality > 0 && step.quality < 1 ) } ) );


const bytesOf = text => Array.from( text, char => char.charCodeAt( 0 ) );
const webp = ( chunk, tail ) => bytesOf( 'RIFF\0\0\0\0WEBP'+ chunk ).concat( tail );
const vp8x = flags => webp( 'VP8X', [ 10, 0, 0, 0, flags, 0, 0, 0, 0, 0 ] );
const vp8l = ( signature, bits ) => webp( 'VP8L', [ 10, 0, 0, 0, signature, 0, 0, 0, bits, 0 ] );
check( 'a WebP is read for alpha off its head as the server reads it: lossy has none', ui.webpAlpha( webp( 'VP8 ', [ 10, 0, 0, 0, 0, 0, 0, 0, 0, 0 ] ) ) === false );
check( '...an extended one by its flag', ui.webpAlpha( vp8x( 0x10 ) ) === true && ui.webpAlpha( vp8x( 0x08 ) ) === false );
check( '...a lossless one by the bit after its signature', ui.webpAlpha( vp8l( 0x2F, 0x10 ) ) === true && ui.webpAlpha( vp8l( 0x2F, 0x0f ) ) === false && ui.webpAlpha( vp8l( 0x00, 0 ) ) === true );
check( '...and anything else, too short or no WebP, has it: a wrong "none" turns a logo black', ui.webpAlpha( null ) === true && ui.webpAlpha( webp( 'VP8 ', [] ) ) === true && ui.webpAlpha( webp( 'ABCD', [ 10, 0, 0, 0, 0, 0, 0, 0, 0, 0 ] ) ) === true && ui.webpAlpha( bytesOf( 'RIFF\0\0\0\0WAVEVP8 ' ).concat( new Array( 20 ).fill( 0 ) ) ) === true );
check( 'a WebP photo over the bytes becomes a JPEG, one with alpha - or none said - a PNG', plan( { type : 'image/webp', alpha : false, width : 4000, height : 3000, bytes : 6 * MB }, null ).type === 'image/jpeg' && plan( { type : 'image/webp', alpha : true, width : 4000, height : 3000, bytes : 6 * MB }, null ).type === 'image/png' && plan( { type : 'image/webp', width : 4000, height : 3000, bytes : 6 * MB }, null ).type === 'image/png' );
check( '...a PNG and a GIF are PNG whatever alpha says', plan( { type : 'image/png', alpha : false, width : 4000, height : 3000, bytes : 6 * MB }, null ).type === 'image/png' && plan( { type : 'image/gif', alpha : false, width : 4000, height : 3000, bytes : 6 * MB }, null ).type === 'image/png' );
check( 'the ladder of a JPEG steps down in quality at the first size, then in size', JSON.stringify( free.steps.slice( 0, 3 ).map( step => step.quality ) ) === '[0.85,0.75,0.65]' && free.steps[0].width === free.steps[2].width && free.steps[3].width < free.steps[2].width && free.steps[3].quality === 0.75 );
check( '...each step smaller than the one before, by a fifth, down to 1500 pixels with no target', free.steps.every( ( step, i ) => i === 0 || step.width * step.height <= free.steps[i - 1].width * free.steps[i - 1].height ) && free.steps[free.steps.length - 1].width === 1500 && free.steps[3].width === 2400 );
check( '...and down to the target with one: never below it', wide.steps[wide.steps.length - 1].width === 1920 && wide.steps[wide.steps.length - 1].height === 1440 && wide.steps.every( step => covers( step, { width : 1920, height : 1080 } ) ) );
const noisy = plan( { type : 'image/png', width : 3000, height : 3000, bytes : 24 * MB }, { width : 1200, height : 675 } );
check( 'the ladder of a PNG is the sizes alone', noisy.steps.length === 5 && noisy.steps[0].width === 2400 && noisy.steps[4].width === 1200 && noisy.steps[4].height === 1200 );

// --- the longest edge a place accepts

// within edge, and still the shape of the photo (a clamp of one side alone would bend it)
const edgeOk = ( made, edge, w, h ) => made.steps.length > 0 && made.steps.every( step => Math.max( step.width, step.height ) <= edge && Math.abs( step.height - step.width * h / w ) <= 1 );
const phone = plan( { width : 4032, height : 3024, bytes : 1.9 * MB }, { edge : 4000 } );
check( 'a phone photo within the bytes and pixels but over edge is a copy, every size of its ladder within edge', phone.original === false && edgeOk( phone, 4000, 4032, 3024 ) );
check( '...within edge it goes out as it is', plan( { width : 4032, height : 3024, bytes : 1.9 * MB }, { edge : 4100 } ).original === true && plan( { width : 4000, height : 3000, bytes : 1.9 * MB }, { edge : 4000 } ).original === true );
const edgeFree = plan( { width : 6000, height : 4000, bytes : 6 * MB }, { edge : 3000 } );
check( 'edge is no target: alone, the first size is the 3000 of no want, and no size is over edge', edgeFree.steps[0].width === 3000 && edgeFree.steps[0].height === 2000 && edgeOk( edgeFree, 3000, 6000, 4000 ) && JSON.stringify( edgeFree.steps ) === JSON.stringify( plan( { width : 6000, height : 4000, bytes : 6 * MB }, null ).steps ) );
const edgeLow = plan( { width : 4000, height : 3000, bytes : 6 * MB }, { edge : 1000 } );
check( 'edge below the floor goes before it: no size is over edge', edgeLow.steps[0].width === 1000 && edgeOk( edgeLow, 1000, 4000, 3000 ) );
const edgeCover = plan( { width : 4000, height : 3000, bytes : 6 * MB }, { width : 1920, height : 1080, edge : 1500 } );
check( '...also before the covering size of a target', edgeCover.steps[0].width === 1500 && edgeOk( edgeCover, 1500, 4000, 3000 ) );
const edgeRound = plan( { width : 4033, height : 3025, bytes : 6 * MB }, { width : 2100, height : 1575, edge : 4000 } );
const edgeRoundTarget = plan( { width : 4033, height : 3025, bytes : 6 * MB }, { width : 4000, height : 3000, edge : 4000 } );
const edgeNoise = plan( { width : 4282, height : 3211, bytes : 6 * MB }, { width : 2200, height : 1650, edge : 4000 } );
check( 'a size that rounds up over edge is rounded down: 4033 x 3025 for 4000', edgeRound.steps[0].width === 4000 && edgeOk( edgeRound, 4000, 4033, 3025 ) && edgeRoundTarget.steps[0].width === 4000 && edgeOk( edgeRoundTarget, 4000, 4033, 3025 ) && edgeNoise.steps[0].width === 4000 && edgeOk( edgeNoise, 4000, 4282, 3211 ) );
const edgeHalf = plan( { width : 6000, height : 4000, bytes : 6 * MB }, { edge : 2999.5 } );
const edgeHalfPhone = plan( { width : 3000, height : 2000, bytes : 1 * MB }, { edge : 2999.5 } );
check( 'an edge that is no whole number is floored: no size over it, and an original as long as its next whole number is a copy', edgeHalf.steps[0].width === 2999 && edgeOk( edgeHalf, 2999.5, 6000, 4000 ) && edgeHalfPhone.original === false && edgeOk( edgeHalfPhone, 2999.5, 3000, 2000 ) );
const edgePixels = plan( { width : 6000, height : 4000, bytes : 6 * MB }, { edge : 5000 }, { bytes : lim.bytes, pixels : 12000000 } );
const pixelsEdge = plan( { width : 6000, height : 4000, bytes : 6 * MB }, { edge : 3000 }, { bytes : lim.bytes, pixels : 12000000 } );
check( 'edge and the pixel limit together: the smaller wins', edgePixels.steps[0].width * edgePixels.steps[0].height <= 12000000 && edgePixels.steps[0].width < 4000 && pixelsEdge.steps[0].width === 3000 && edgeOk( pixelsEdge, 3000, 6000, 4000 ) && edgeOk( edgePixels, 5000, 6000, 4000 ) );

// --- the HEIC of a phone

check( 'a HEIC is known by its type', ui.heic( 'a.bin', 'image/heic', null ) === true && ui.heic( 'a.bin', 'image/heif', null ) === true && ui.heic( 'a.bin', 'image/jpeg', null ) === false );
check( '...by its name, in any case', ui.heic( 'IMG_1.HEIC', '', null ) === true && ui.heic( 'a.heif', '', null ) === true && ui.heic( 'a.heic.jpg', 'image/jpeg', null ) === false );
check( '...by the brand of its first bytes', [ 'heic', 'heix', 'hevc', 'heim', 'heis', 'mif1', 'msf1' ].every( brand => ui.heic( 'IMG', '', bytesOf( '\0\0\0\x18ftyp'+ brand ) ) === true ) );
check( '...and not by a file that is a MP4, an AVIF or too short to say', ui.heic( 'IMG', '', bytesOf( '\0\0\0\x18ftypisom' ) ) === false && ui.heic( 'IMG', '', bytesOf( '\0\0\0\x18ftypavif' ) ) === false && ui.heic( 'IMG', '', bytesOf( '\0\0\0\x18ftyp' ) ) === false && ui.heic( 'IMG', '', bytesOf( '\xff\xd8\xff\xe0\0\x10JFIF' ) ) === false );

// --- the file that is sent

let sentFile = 'unset', sentRejection = 'unset', turns = 0;
const take = function( f, r ) { sentFile = f; sentRejection = r; turns++ };
const plain = { size : 1000, name : 'a.jpg', type : 'image/jpeg' };
ui.fitImage( plain, null, take );
check( 'with no createImageBitmap fitImage() answers in the same turn, with the original', turns === 1 && sentFile === plain && sentRejection === null );
ui.fitImage( { size : 3 * MB, name : 'b.jpg', type : 'image/jpeg' }, null, take );
check( '...and checkImage()\'s refusal, with no file', turns === 2 && sentFile === null && sentRejection.code === 'image_too_large' && sentRejection.params[0] === 2 );

const fit = sandboxFor( 'en_US' );
const fitDe = sandboxFor( 'de_DE' );
let resizeFails = false, blobType = null;
const resizedMade = [];
const stubBitmap = function( file, options ) {
	if( options && resizeFails === true )
		return Promise.reject( new Error('no') );
	if( options )
		return Promise.resolve( resizedMade[ resizedMade.push( { width : options.resizeWidth, height : options.resizeHeight, close : function() { this.closed = true }, resized : true } ) - 1 ] );
	if( file.parts !== undefined && file.copyDims !== undefined )
		return Promise.resolve( { width : file.copyDims, height : file.copyDims, close : function() {} } );
	if( file.w === undefined )
		return Promise.reject( new Error('no') );
	if( file.fresh === true ) {
		const own = { width : file.w, height : file.h, close : function() { this.closed = true } };
		( file.bitmaps = file.bitmaps || [] ).push( own );
		return Promise.resolve( own );
	}
	const bitmap = file.bitmap || { width : file.w, height : file.h, close : function() { bitmap.closed = true } };
	file.bitmap = bitmap;
	return Promise.resolve( bitmap );
};
fit.sandbox.createImageBitmap = stubBitmap;
fitDe.sandbox.createImageBitmap = stubBitmap;
const ask = ( world, file, want ) => new Promise( function( resolve ) { world.Nino.adminUi.fitImage( file, want, function( f, r ) { resolve( { file : f, rejection : r } ) } ) } );

const drawn = [];
const withCanvas = function( world, bytesOfQuality ) {
	world.sandbox.OffscreenCanvas = function( width, height ) {
		this.width = width; this.height = height;
		this.getContext = () => ( { drawImage : function( source, x, y, w, h ) { drawn.push( { source : source, w : w, h : h } ) } } );
		this.convertToBlob = options => Promise.resolve( { type : blobType || options.type, size : bytesOfQuality( width, options.quality, options.type ) } );
	};
	world.sandbox.File = function( parts, name, options ) { this.parts = parts; this.name = name; this.type = options.type; this.size = parts[0].size; this.copyDims = world.copyDims };
};

async function fitImages() {

	// The browser can decode, but cannot draw: the original, which checkImage() judges
	const bare = { size : 1000, w : 6000, h : 5000, type : 'image/jpeg', name : 'x.jpg' };
	const noCanvas = await ask( fit, bare, null );
	check( 'a browser that decodes but cannot draw leaves the photo to checkImage(): 6000 x 5000 is over the pixels', noCanvas.file === null && noCanvas.rejection.code === 'image_too_many_pixels' );
	const bareOk = { size : 1000, w : 800, h : 600, type : 'image/jpeg', name : 'x.jpg' };
	const noCanvasOk = await ask( fit, bareOk, null );
	check( '...and a photo that is within them is the original', noCanvasOk.file === bareOk && noCanvasOk.rejection === null && bareOk.bitmap.closed === true );

	// A photo that is too large: the ladder is walked until a copy is under the bytes
	withCanvas( fit, ( width, quality ) => Math.round( width * 900 * quality ) );
	const photo = { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'IMG_0042.JPG' };
	const made = await ask( fit, photo, null );
	check( 'a photo over the bytes is sent as a copy of the first size of the ladder that fits, a JPEG with a JPEG\'s name', made.rejection === null && made.file !== photo && made.file.type === 'image/jpeg' && made.file.name === 'IMG_0042.jpg' && made.file.size === 3000 * 900 * 0.75 );
	check( '...drawn from the size the browser made, the bitmaps closed', drawn.length === 2 && drawn[0].w === 3000 && drawn[0].h === 2250 && drawn[0].source.resized === true && photo.bitmap.closed === true );

	const noisyPhoto = { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'noisy.jpeg' };
	withCanvas( fit, ( width, quality ) => Math.round( width * 2000 * quality ) );
	const smaller = await ask( fit, noisyPhoto, { width : 1200, height : 675 } );
	check( 'where no quality does it the edges shrink: the first size that fits is sent', smaller.rejection === null && smaller.file.size <= 2097152 - 16384 && smaller.file.size === 1229 * 2000 * 0.75 );

	withCanvas( fit, () => 9 * MB );
	const nothing = { size : 6 * MB, w : 4000, h : 3000, type : 'image/png', name : 'noise.png' };
	const none = await ask( fit, nothing, null );
	check( 'where no size fits the original goes to checkImage(), which refuses it as it did', none.file === null && none.rejection.code === 'image_too_large' && nothing.bitmap.closed === true );

	withCanvas( fit, () => 1000 );
	blobType = 'image/png';
	const wrongType = await ask( fit, { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'a.jpg' }, null );
	blobType = null;
	check( 'a browser that writes another format than asked for gives no copy: the original goes to checkImage()', wrongType.file === null && wrongType.rejection.code === 'image_too_large' );

	withCanvas( fit, () => 1000 );
	resizeFails = true;
	drawn.length = 0;
	const whole = { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'whole.jpg' };
	const fromWhole = await ask( fit, whole, null );
	resizeFails = false;
	check( 'where the browser cannot resize while it decodes the whole picture is drawn at the size', fromWhole.file !== null && fromWhole.file.size === 1000 && drawn[0].source === whole.bitmap && drawn[0].w === 3000 );

	// An empty copy is no copy; the copy goes through checkImage(); every bitmap is closed
	withCanvas( fit, () => 0 );
	const empty = await ask( fit, { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'e.jpg' }, null );
	check( 'a copy of no bytes is not taken: the original goes to checkImage(), which refuses it', empty.file === null && empty.rejection.code === 'image_too_large' );

	withCanvas( fit, () => 1000 );
	fit.copyDims = 99999;
	const judged = await ask( fit, { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'j.jpg' }, null );
	fit.copyDims = undefined;
	check( 'the copy is judged by checkImage() as every upload is: a copy over the pixels is refused', judged.file === null && judged.rejection.code === 'image_too_many_pixels' );

	resizedMade.length = 0;
	const closing = { size : 6 * MB, w : 4000, h : 3000, type : 'image/jpeg', name : 'c.jpg', fresh : true };
	await ask( fit, closing, null );
	check( 'the bitmap of the whole picture and every one made at a size are closed after a copy', closing.bitmaps.length === 1 && closing.bitmaps[0].closed === true && resizedMade.length === 1 && resizedMade.every( bitmap => bitmap.closed === true ) );
	const fitting = { size : 1000, w : 800, h : 600, type : 'image/jpeg', name : 'f.jpg', fresh : true };
	const kept = await ask( fit, fitting, null );
	check( '...and the bitmap of a photo that goes out as it is, which no copy was drawn from', kept.file === fitting && fitting.bitmaps.length === 2 && fitting.bitmaps.every( bitmap => bitmap.closed === true ) );

	// A WebP: a photo without alpha becomes a JPEG, one with alpha a PNG
	const head = bytes => () => ( { arrayBuffer : () => Promise.resolve( new Uint8Array( bytes ).buffer ) } );
	withCanvas( fit, () => 1000 );
	const lossy = await ask( fit, { size : 6 * MB, w : 4000, h : 3000, type : 'image/webp', name : 'photo.webp', slice : head( webp( 'VP8 ', [ 10, 0, 0, 0, 0, 0, 0, 0, 0, 0 ] ) ) }, null );
	check( 'a WebP photo without alpha over the bytes is sent as a JPEG', lossy.file !== null && lossy.file.type === 'image/jpeg' && lossy.file.name === 'photo.jpg' );
	const logo = await ask( fit, { size : 6 * MB, w : 4000, h : 3000, type : 'image/webp', name : 'logo.webp', slice : head( vp8x( 0x10 ) ) }, null );
	check( '...and one with alpha as a PNG', logo.file !== null && logo.file.type === 'image/png' && logo.file.name === 'logo.png' );

	// A picture the browser cannot decode - with a canvas, since without one nothing is read of it
	withCanvas( fitDe, () => 1000 );
	const heic = { size : 300000, type : 'image/heic', name : 'IMG_1.HEIC' };
	const refusedHeic = await ask( fitDe, heic, null );
	check( 'a HEIC the browser cannot decode is refused with the sentence that says what to do', refusedHeic.file === null && refusedHeic.rejection.code === 'image_heic' && refusedHeic.rejection.params.length === 0 && refusedHeic.rejection.error === TEXT.de_DE['/_admin/common/error/image-heic'] && TEXT.de_DE['/_admin/common/error/image-heic'].trim() !== '' && TEXT.de_DE['/_admin/common/error/image-heic'] !== TEXT.en_US['/_admin/common/error/image-heic'] );
	const named = { size : 300000, type : '', name : 'no-extension', slice : () => ( { arrayBuffer : () => Promise.resolve( new Uint8Array( bytesOf( '\0\0\0\x18ftypheic\0\0\0\0mif1heic' ) ).buffer ) } ) };
	const byBytes = await ask( fitDe, named, null );
	check( '...by its first bytes where the name and the type say nothing', byBytes.file === null && byBytes.rejection.code === 'image_heic' );
	const broken = { size : 300000, type : 'image/jpeg', name : 'broken.jpg', slice : () => ( { arrayBuffer : () => Promise.resolve( new Uint8Array( bytesOf( '\xff\xd8\xff\xe0\0\x10JFIF\0\0\0\0' ) ).buffer ) } ) };
	const brokenAnswer = await ask( fitDe, broken, null );
	check( 'a file that cannot be decoded and is no HEIC is the original, left to the server', brokenAnswer.file === broken && brokenAnswer.rejection === null );
	const brokenBig = await ask( fitDe, { size : 3 * MB, type : 'image/jpeg', name : 'broken.jpg' }, null );
	check( '...which checkImage() refuses where it is over the bytes', brokenBig.file === null && brokenBig.rejection.code === 'image_too_large' );

	done();
}
