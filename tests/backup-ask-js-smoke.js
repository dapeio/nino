/**
 *	Nino										A compact filesystembased php framework
 *	backup-ask-js-smoke.js	DOM-light checks for what the screens say before a restore and about the archive of the day:
 *													the Backups panel (_admin/Nino/Modules/Backups/assets/admin.js) and the recovery page
 *													(_admin/assets/recovery.js, its table recovery-text.js).
 *
 *													A restore takes files away or leaves them, by what the archive says of itself, and that is
 *													inside the encrypted archive: the one question before it is the same for every archive,
 *													says what a restore does to the files made after the archive for both kinds, and is asked
 *													before anything is sent - the server is not asked to look into the archive first, which
 *													would read it through once more before the restore reads it. The recovery page asks the
 *													same, and says of the archive of a file, which is opened with a typed key and never removes
 *													anything, that those files stay. The panel's list says what the archive of the day lacks:
 *													the files that were held open, the files whose names the archive cannot carry, or both.
 *
 *	Usage: node tests/backup-ask-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const { check, done, fills, load, documentOf, element, findAll, fire } = require( './harness.js' );

/** One entry of the list the server answers, from its id */
function archive( id ) {
	return { id : id, kind : id.indexOf('pre-restore-') === 0 ? 'snapshot' : ( /^\d{4}-\d{2}-\d{2}-\d{6}/.test( id ) ? 'manual' : 'daily' ), size : 2048 };
}


// --- the Backups panel ----------------------------------------------------

const moduleEn 		= fills('_admin/Nino/Modules/Backups/text/en_US.php');
const moduleDe 		= fills('_admin/Nino/Modules/Backups/text/de_DE.php');
const workbenchEn	= fills('_admin/text/en_US.php');

function text( key ) {
	return moduleEn[key] || workbenchEn[key] || '';
}

const mount = element('div');
mount.id = 'backups-list';

const requests = [];
const dialogs = [];

const Nino = {
	admin : {},
	events : { bindCallback : function() {} },
	http : { sendRequest : function( uri, method, callback, data ) {
		requests.push( { action : data.action, payload : JSON.parse( data.data ), callback : callback } );
	} },
	content : { getText : text },
};
const sandbox = { console : console, document : documentOf( mount ), Nino : Nino };
sandbox.document.body = element('body');
sandbox.document.createElement = function( tag ) {
	const created = element( tag );
	if( tag === 'dialog' ) {
		created.open = false;
		created.showModal = function() { created.open = true };
		created.close = function() { created.open = false; fire( created, 'close' ) };
		dialogs.push( created );
	}
	return created;
};
sandbox.document.documentElement = { lang : 'en' };
sandbox.window = {
	Nino : Nino,
	setTimeout : function() { return 1 },
	clearTimeout : function() {},
	confirm : function() { throw new Error( 'the restore asks in a dialog of the design system, not with the browser\'s confirm' ) },
	alert : function() {},
	location : { reload : function() {} },
};

const context = vm.createContext( sandbox );
load( '_admin/assets/Nino.admin.js', context );
load( '_admin/Nino/Modules/Backups/assets/admin.js', context );

const panel = Nino.admin.backups;
const byId = id => findAll( mount, el => el.id === id )[0];
const rowOf = id => byId('backups-dates').children.find( li => li.dataset.row === id );
const restoreButton = id => { const actions = findAll( rowOf( id ), el => el.classList.contains('nino-admin-row-actions') )[0].children; return actions[actions.length - 1] };
const dialogText = dialog => findAll( dialog, el => el.id === 'nino-admin-choice-text' )[0].textContent;
const dialogButtons = dialog => findAll( dialog, el => el.tagName === 'BUTTON' );
const noticeOf = () => findAll( mount, el => el.classList.contains('nino-admin-notice') ).map( el => el.textContent );

function answer( status, body ) {
	if( body !== null && typeof body === 'object' && Array.isArray( body.archives ) === true && ( 'full' in body ) === false )
		body.full = true;
	requests[requests.length - 1].callback( { status : status, responseJSON : body } );
}

console.log('Question before a restore: panel');

panel.init();
answer( 200, { archives : [ archive('2024-05-03'), archive('2024-05-02-101500-manual'), archive('pre-restore-2024-05-01-080000') ] } );

const asked = [];
const before = requests.length;

for( const id of [ '2024-05-03', '2024-05-02-101500-manual', 'pre-restore-2024-05-01-080000' ] ) {

	const dialogsBefore = dialogs.length;
	fire( restoreButton( id ), 'click' );

	check( 'the restore of '+ id+ ' asks in a dialog, and nothing is sent to the server before it is answered: no look into the archive that it would read through once more', dialogs.length === dialogsBefore + 1 && requests.length === before );

	asked.push( dialogText( dialogs[dialogs.length - 1] ) );
	fire( dialogButtons( dialogs[dialogs.length - 1] )[0], 'click' );

	check( '...Cancel sends nothing either', requests.length === before );
}

check( 'every archive is asked about with the one sentence of the panel, the date of its own in it: the panel does not know of an archive what only the archive says',
	asked.length === 3 && [ '2024-05-03', '2024-05-02-101500-manual', 'pre-restore-2024-05-01-080000' ].every( ( id, at ) => asked[at] === text('/_admin/backups/confirm/restore').replace( '%s', panel._whenText( id ) || id ) ) && new Set( asked ).size === 3 );

fire( restoreButton('2024-05-03'), 'click' );
fire( dialogButtons( dialogs[dialogs.length - 1] )[1], 'click' );
check( 'the answer that goes on sends one restore, for the date of the row, and no other request', requests.length === before + 1 && requests[before].action === 'backups/restore' && requests[before].payload.date === '2024-05-03' );


console.log('The archive of the day lacks files: panel');

const panel2 = Nino.admin.backups;
panel2.init();

const bait = '<b>x</b>';

answer( 200, { archives : [ archive('2024-05-03') ], enabled : true, missed : null, lacking : { unfit : 'assets/q?x.css, '+ bait } } );
check( 'an archive of the day that lacks files whose names it cannot carry says so, in a sentence of its own, with the names as text - and not the sentence of the files that were held open',
	noticeOf().length === 1 && noticeOf()[0] === text('/_admin/backups/msg/missed-unfit').replace( '%s', 'assets/q?x.css, '+ bait ) && noticeOf()[0].includes('undefined') === false );

panel2.init();
answer( 200, { archives : [ archive('2024-05-03') ], enabled : true, missed : null, lacking : { file : 'data/ledger.sqlite', unfit : 'assets/q?x.css' } } );
check( 'where both are lacking, both are said, each in its sentence, neither in the place of the other',
	noticeOf().length === 2 && noticeOf()[0] === text('/_admin/backups/msg/missed-held').replace( '%s', 'data/ledger.sqlite' ) && noticeOf()[1] === text('/_admin/backups/msg/missed-unfit').replace( '%s', 'assets/q?x.css' ) );

panel2.init();
answer( 200, { archives : [ archive('2024-05-03') ], enabled : true, missed : null, lacking : { file : 'data/ledger.sqlite' } } );
check( 'the files that were held open alone are said as they were: one sentence', noticeOf().length === 1 && noticeOf()[0] === text('/_admin/backups/msg/missed-held').replace( '%s', 'data/ledger.sqlite' ) );

check( 'the sentence has its words in both languages, with a place for the names', moduleEn['/_admin/backups/msg/missed-unfit'].includes('%s') === true && moduleDe['/_admin/backups/msg/missed-unfit'].includes('%s') === true );


// --- the recovery page ------------------------------------------------------

console.log('Question before a restore: recovery page');

const root = element('div');
const wrap = element('div');
wrap.id = 'recovery-wrap';
wrap.className = 'nino-admin-auth nino-admin-auth--form';
wrap.dataset.minPassword = '8';
wrap.dataset.maxPassword = '71';
const loginForm = element('form');
loginForm.id = 'recovery-login';
const loginFields = element('fieldset');
loginFields.id = 'recovery-login-fields';
loginForm.appendChild( loginFields );
const tools = element('div');
tools.id = 'recovery-tools';
tools.className = 'admin-hidden';
tools.dataset.open = '0';
const sections = element('div');
sections.id = 'recovery-sections';
const foot = element('div');
foot.id = 'recovery-foot';
const toolsHeading = element('h1');
toolsHeading.setAttribute( 'tabindex', '-1' );
tools.appendChild( toolsHeading );
tools.appendChild( sections );
tools.appendChild( foot );
wrap.appendChild( loginForm );
wrap.appendChild( tools );
const languageMount = element('div');
languageMount.id = 'page-language-mount';
root.appendChild( languageMount );
root.appendChild( wrap );

const rRequests = [];
const rDialogs = [];
const readies = [];
const stored = {};
const sessionStored = {};

const RNino = {
	dir : '',
	events : { bindCallback : function( name, fn ) { if( name === 'ready' ) readies.push( fn ) } },
	http : { sendRequest : function( uri, method, callback, data ) {
		rRequests.push( { action : data.action, payload : JSON.parse( data.data ), file : data.file, callback : callback } );
	} },
	content : { text : {}, getText : function( key ) { return RNino.content.text[key] || '' } },
};

const doc = documentOf( root );
doc.documentElement = element('html');
doc.body = element('body');
doc.title = '';
doc.addEventListener = function() {};
doc.removeEventListener = function() {};
doc.createElement = function( tag ) {
	const created = element( tag );
	if( tag === 'dialog' ) {
		created.open = false;
		created.showModal = function() { created.open = true };
		created.show = function() { created.open = true };
		created.close = function() { created.open = false; fire( created, 'close' ) };
		rDialogs.push( created );
	}
	return created;
};

const rSandbox = { console : console, document : doc, Nino : RNino };
rSandbox.window = {
	Nino : RNino,
	confirm : function() { throw new Error('the page asks with the dialog of the design system and never with the browser\'s confirm()') },
	alert : function() { throw new Error('alert') },
	prompt : function() { throw new Error('prompt') },
	matchMedia : function() { return { matches : false } },
	setTimeout : function() { return 0 },
	clearTimeout : function() {},
	location : { reload : function() {} },
	localStorage : { getItem : function( key ) { return Object.prototype.hasOwnProperty.call( stored, key ) ? stored[key] : null }, setItem : function( key, value ) { stored[key] = String( value ) } },
};
rSandbox.window.sessionStorage = { getItem : function( name ) { return Object.prototype.hasOwnProperty.call( sessionStored, name ) ? sessionStored[name] : null }, setItem : function( name, value ) { sessionStored[name] = String( value ) } };
rSandbox.localStorage = rSandbox.window.localStorage;
rSandbox.sessionStorage = rSandbox.window.sessionStorage;
const rContext = vm.createContext( rSandbox );

[ '_admin/assets/Nino.admin.js', '_admin/assets/pagetext.js', '_admin/assets/recovery-text.js', '_admin/assets/recovery.js' ].forEach( file => load( file, rContext ) );

const rText = RNino.recovery.text;

// The word of the answer no of a dialog, in each language, as the table of the page has it
const cancelDe = rText.de['/_admin/common/label/cancel'];
const cancelEn = rText.en['/_admin/common/label/cancel'];

readies.forEach( fn => fn() );
tools.dataset.open = '1';
RNino.recovery.onReadyTools();
rRequests.slice().reverse().find( r => r.action === 'recovery/list' ).callback( { status : 200, responseJSON : { dates : [ '2026-10-02', '2026-10-01' ], users : [ 'a@example.com' ], uploadLimit : 2097152 } } );

const rById = id => findAll( root, el => el.id === id )[0];
const rDialog = () => rDialogs[rDialogs.length - 1];
const rButton = word => findAll( rDialog(), el => el.tagName === 'BUTTON' && el.textContent === word )[0];
const rMessage = () => findAll( rDialog(), el => el.tagName === 'P' ).map( el => el.textContent ).join(' ');
const rowsNow = () => findAll( rById('recovery-restore'), el => el.tagName === 'LI' );
const rows = rowsNow();
const rRestoreButton = row => findAll( row, el => el.tagName === 'BUTTON' )[0];
const sent = action => rRequests.filter( r => r.action === action );

const recoveryBefore = rRequests.length;
const recoveryAsked = [];

for( const row of rows ) {

	fire( rRestoreButton( row ), 'click', { currentTarget : rRestoreButton( row ) } );

	check( 'the restore of '+ row.dataset.row+ ' on the recovery page asks in a dialog and sends nothing before it is answered', rDialog().open === true && rRequests.length === recoveryBefore );

	recoveryAsked.push( rMessage() );
	fire( rButton( cancelDe ), 'click' );
}

// The page is redrawn where the language changes: the field is looked up each time
const keyField = () => findAll( rById('recovery-restore'), el => el.tagName === 'INPUT' && el.type === 'password' )[0];
const typedKey = 'IzLCDZ4z/TkLp7Z6JyvGQtcXTABuLuJMjcJoD6D0FUs=';

check( 'with no key typed the question of the list is the text of the key for it, with the date of its row, for every archive',
	cancelDe !== '' && recoveryAsked[0] === rText.de['/_admin/recovery/restore/confirm'].replace( '%s', '2026-10-02' ) && recoveryAsked[1] === rText.de['/_admin/recovery/restore/confirm'].replace( '%s', '2026-10-01' ) );

// With a key typed the archive is opened as one of another project, and the question is the text of its own key
keyField().value = typedKey;
fire( rRestoreButton( rows[0] ), 'click', { currentTarget : rRestoreButton( rows[0] ) } );
const keyed = rMessage();
check( 'with a key typed the question of the list is the text of the key for that case, with the date, and sends nothing before it is answered',
	keyed === rText.de['/_admin/recovery/restore/confirm-key'].replace( '%s', '2026-10-02' ) && keyed !== recoveryAsked[0] && rRequests.length === recoveryBefore );
fire( rButton( rText.de['/_admin/recovery/restore/confirm-title'] ), 'click' );
check( '...and the answer that goes on sends exactly one restore, with the date and the key', sent('recovery/restore').length === 1 && sent('recovery/restore')[0].payload.date === '2026-10-02' && sent('recovery/restore')[0].payload.key === typedKey );
keyField().value = '   ';
fire( rRestoreButton( rows[1] ), 'click', { currentTarget : rRestoreButton( rows[1] ) } );
check( 'a key field that holds only blanks is no key: the question is the one for no key', rMessage() === rText.de['/_admin/recovery/restore/confirm'].replace( '%s', '2026-10-01' ) );
fire( rButton( cancelDe ), 'click' );

// The other language asks with the texts of its own table, for both cases
RNino.pageText.set('en');
keyField().value = '';
fire( rRestoreButton( rows[1] ), 'click', { currentTarget : rRestoreButton( rows[1] ) } );
check( 'in English the question is the text of the English table', rMessage() === rText.en['/_admin/recovery/restore/confirm'].replace( '%s', '2026-10-01' ) );
fire( rButton( cancelEn ), 'click' );
keyField().value = typedKey;
fire( rRestoreButton( rows[1] ), 'click', { currentTarget : rRestoreButton( rows[1] ) } );
check( '...and with a key typed the English text of that key', cancelEn !== '' && cancelEn !== cancelDe && rMessage() === rText.en['/_admin/recovery/restore/confirm-key'].replace( '%s', '2026-10-01' ) );
fire( rButton( cancelEn ), 'click' );
RNino.pageText.set('de');
keyField().value = '';

// The archive of a file is opened with a typed key, and a restore of such an archive never removes the files made after it
const fileInput = findAll( rById('recovery-file'), el => el.tagName === 'INPUT' && el.type === 'file' )[0];
fileInput.files = [ { name : 'backup.php', size : 4096, type : 'application/octet-stream' } ];
fire( fileInput, 'change' );
keyField().value = typedKey;
fire( rById('recovery-file-submit'), 'click' );

check( 'the restore of a file asks first, with the text of the key for a file, and sends nothing before it is answered',
	rDialog().open === true && sent('recovery/restore-file').length === 0 && rMessage() === rText.de['/_admin/recovery/file/confirm'] && rMessage() !== recoveryAsked[0] );

fire( rButton( cancelDe ), 'click' );
check( '...Cancel sends nothing', sent('recovery/restore-file').length === 0 );

done();
