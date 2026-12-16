/**
 *	Nino										A compact filesystembased php framework
 *	admin-lockout-js-smoke.js	DOM-light checks for the Login protection tab's script
 *													(_admin/Nino/Modules/Users/assets/lockout.js).
 *
 *													The tab is a form with two numbers and, below them,
 *													the accounts that are locked out with a button that
 *													lifts each lock. The lift is a request of its own and
 *													must not touch the form: a number typed and not yet
 *													saved is still there afterwards, and nothing of the
 *													locked list carries a data-key, since the save posts
 *													every data-key of the form. A number that is no whole
 *													number in its bounds is said under its field before
 *													anything is sent.
 *
 *	Usage: node tests/admin-lockout-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const { check, done, fills, load, documentOf, element, findAll, fire } = require( './harness.js' );

// --- the words -------------------------------------------------------------

const moduleEn 		= fills('_admin/Nino/Modules/Users/text/en_US.php');
const workbenchEn	= fills('_admin/text/en_US.php');

function text( key ) {
	return moduleEn[key] || workbenchEn[key] || '';
}


// --- the sandbox -----------------------------------------------------------

const mount = element('div');
mount.id = 'lockout-form';

const requests = [];

// The tab that is on show: the address the shell keeps, which the tab asks where it must say something that the person should see
let onShow = 'lockout';

const Nino = {
	admin : { router : { current : function() { return { panel : onShow, parts : [], known : true } } } },
	events : { bindCallback : function() {} },
	http : { sendRequest : function( uri, method, callback, data ) {
		requests.push( { action : data.action, payload : JSON.parse( data.data ), callback : callback } );
	} },
	content : { getText : text },
};
const sandbox = {
	console : console,
	document : Object.assign( documentOf( mount ), {
		createTextNode : function( value ) { return { tagName : '#TEXT', textContent : value, attributes : {}, dataset : {}, children : [] } },
		querySelectorAll : function( selector ) { return mount.querySelectorAll( selector.replace( '#lockout-form ', '' ) ) },
	} ),
	Nino : Nino,
};
sandbox.window = { Nino : Nino };

const context = vm.createContext( sandbox );
load( '_admin/assets/Nino.admin.js', context );

const toasts = [];
Nino.adminUi.say = function( text ) { toasts.push( text ) };
load( '_admin/Nino/Modules/Users/assets/lockout.js', context );

const tab = Nino.admin.lockout;

/** Answer the last request the tab made, the way Nino.http.sendRequest() calls back */
function answer( status, body ) {
	requests[requests.length - 1].callback( { status : status, responseJSON : body } );
}

const FIELDS = [
	{ key : '/nino/auth/maxtries', type : 'int', min : 1, max : 100, label : '/_admin/lockout/label/maxtries', hint : '/_admin/lockout/hint/maxtries', value : 5 },
	{ key : '/nino/auth/cooldown', type : 'int', min : 60, max : 604800, unit : 'seconds', label : '/_admin/lockout/label/cooldown', hint : '/_admin/lockout/hint/cooldown', value : 3600 },
];

function lockedBox() {
	return findAll( mount, function( el ) { return el.id === 'lockout-locked' } )[0] ?? null;
}

function rows() {
	const box = lockedBox();
	return box === null ? [] : findAll( box, function( el ) { return el.tagName === 'LI' } );
}

function numberInputs() {
	return findAll( mount, function( el ) { return el.tagName === 'INPUT' } );
}

function lockedText() {
	const box = lockedBox();
	return box === null ? '' : findAll( box, function( el ) { return el.textContent !== '' } ).map( function( el ) { return el.textContent } ).join(' | ');
}

function statusText() {
	const box = lockedBox();
	const line = box === null ? undefined : findAll( box, function( el ) { return el.attributes['aria-live'] !== undefined } )[0];
	return line === undefined ? '' : line.textContent;
}


console.log('Admin Lockout - the locked accounts');

tab.init();
check( 'the tab asks for the numbers and the locked accounts in one list', requests.length === 1 && requests[0].action === 'lockout/list' );

answer( 200, { fields : FIELDS, locked : [ { mail : 'a@example.com', until : '2026-10-05 14:30' }, { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
check( 'no paragraph that explains stands under the title of a section or under a field: it is behind a (?)', findAll( mount, function( el ) { return el.tagName === 'FIELDSET' } ).every( function( set ) { return set.children.every( function( child ) { return String( child.className ).indexOf('nino-admin-hint') === -1 || String( child.className ).indexOf('nino-admin-status') !== -1 } ) } ) && findAll( mount, function( el ) { return String( el.className ).indexOf('nino-admin-help-button') !== -1 } ).length > 0 );
check( 'a fieldset below the numbers lists every locked account with its time', lockedBox() !== null && rows().length === 2
	&& lockedText().includes( 'a@example.com' ) && lockedText().includes( text('/_admin/lockout/locked/until').replace( '%s', '2026-10-05 14:30' ) ) && text('/_admin/lockout/locked/until').includes( '%s' ) );
check( '...with a Lift lock button on each row', rows().every( function( row ) {
	return findAll( row, function( el ) { return el.tagName === 'BUTTON' && el.textContent === text('/_admin/lockout/label/unlock') } ).length === 1;
} ) && text('/_admin/lockout/label/unlock') !== '' );
check( 'nothing of the locked list carries a data-key - the save posts every one of the form', findAll( lockedBox(), function( el ) {
	return el.attributes['data-key'] !== undefined || el.dataset.key !== undefined;
} ).length === 0 );
check( 'the two numbers are still the form\'s own data-key fields', mount.querySelectorAll('[data-key="/nino/auth/maxtries"]').length === 1 );

/*	A number typed and not saved. Lifting a lock is a request of its own: it
	must not rebuild the form, or the edit is gone without a word	*/
const maxtries = mount.querySelector('[data-key="/nino/auth/maxtries"]');
maxtries.value = '9';

const button = findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0];
fire( button, 'click' );
check( 'a click sends the unlock for the account of the row', requests.length === 2 && requests[1].action === 'lockout/unlock' && requests[1].payload.username === 'a@example.com' );
check( '...and switches the button off while the request is on its way', button.disabled === true );

answer( 200, { locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
check( 'the focus goes to the button of the row that took the place of the one that left', findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0].focused === true );
check( 'the answer redraws the list from what the server still holds', rows().length === 1
	&& findAll( rows()[0], function( el ) { return el.textContent === 'b@example.com' } ).length === 1 );
check( '...and says which lock was lifted as a toast, in no line', toasts.length === 1 && toasts[0] === text('/_admin/lockout/msg/unlocked').replace( '%s', 'a@example.com' ) && text('/_admin/lockout/msg/unlocked').includes( '%s' ) && statusText() === '' );
check( 'the number form was not rebuilt: what was typed is still there', mount.querySelector('[data-key="/nino/auth/maxtries"]') === maxtries && maxtries.value === '9' );

// A refusal keeps the row and says why
const second = findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0];
fire( second, 'click' );
answer( 500, { error : 'could not lift the lock' } );
check( 'a refused unlock keeps the row', rows().length === 1 && lockedText().includes( 'b@example.com' ) );
check( '...and the button can be pressed', second.disabled === false );
check( '...and the status line says what happened, with the status', statusText() === '(500) could not lift the lock' );

// A refusal that arrives while the tab is not on show is not lost with the line that is drawn anew: the tab carries a chip, and the sentence names the account
const fresh = findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0];
toasts.length = 0;
fire( fresh, 'click' );
onShow = 'roles';
answer( 500, { error : 'could not lift the lock' } );
const refused = Nino.adminUi.format( text('/_admin/users/error/late'), 'b@example.com', '(500) could not lift the lock' );
check( 'a refusal of a lift that arrives while another tab is on show puts the chip of the workbench on this tab, in the word of the panel', Nino.adminUi.tabBadge('lockout') === text('/_admin/users/badge/refused') && text('/_admin/users/badge/refused') !== '' && toasts.length === 0 );
check( '...and keeps the row and its button', rows().length === 1 && fresh.disabled === false );
requests.length = 0;
onShow = 'lockout';
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
check( 'when the tab is on show the list is drawn from the server and says what was refused, naming the account, under the list', statusText() === refused && text('/_admin/users/error/late') !== '' );
check( '...and the chip is gone', Nino.adminUi.tabBadge('lockout') === '' );
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
check( '...the sentence is said once: the next time the list is drawn it is not there', statusText() === '' );

// Two refusals while the tab is away are both said, each with its account, once
requests.length = 0;
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' }, { mail : 'd@example.com', until : '2026-10-05 15:00' } ] } );
onShow = 'roles';
const pair2 = rows().map( function( row ) { return findAll( row, function( el ) { return el.tagName === 'BUTTON' } )[0] } );
pair2.forEach( function( one ) { fire( one, 'click' ) } );
const both = requests.slice( -2 );
both.forEach( function( request ) { request.callback( { status : 500, responseJSON : { error : 'could not lift the lock' } } ) } );
onShow = 'lockout';
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' }, { mail : 'd@example.com', until : '2026-10-05 15:00' } ] } );
const said2 = function( mail ) { return Nino.adminUi.format( text('/_admin/users/error/late'), mail, '(500) could not lift the lock' ) };
check( 'two refusals that arrive while another tab is on show are both said under the list once the tab is on show, each with its account, and the chip is gone', statusText() === said2('b@example.com')+ ' '+ said2('d@example.com') && Nino.adminUi.tabBadge('lockout') === '' );
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
check( '...and neither is said a second time', statusText() === '' );

// A lift that went through while another tab was on show says nothing and leaves no chip
toasts.length = 0;
fire( findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0], 'click' );
onShow = 'users';
answer( 200, { locked : [ { mail : 'b@example.com', until : '2026-10-05 15:00' } ] } );
onShow = 'lockout';
check( 'a lift that is done while another tab is on show leaves no chip and no sentence', Nino.adminUi.tabBadge('lockout') === '' && statusText() === '' );

// Last one: the empty state takes the list's place
fire( second, 'click' );
answer( 200, { locked : [] } );
check( 'with nobody left locked the list says so', rows().length === 0 && text('/_admin/lockout/locked/empty') !== '' && lockedText().includes( text('/_admin/lockout/locked/empty') ) );
check( '...and the focus goes to that sentence', findAll( lockedBox(), function( el ) { return el.focused === true } ).length === 1 );
check( '...and the numbers still were not rebuilt', mount.querySelector('[data-key="/nino/auth/maxtries"]') === maxtries && maxtries.value === '9' );

// Coming back to the tab: only the locked fieldset is fetched again
requests.length = 0;
tab.showCurrent();
check( 'showing the tab again asks for the list', requests.length === 1 && requests[0].action === 'lockout/list' );
answer( 200, { fields : FIELDS, locked : [ { mail : 'c@example.com', until : '2026-10-05 16:00' } ] } );
check( '...and redraws only the locked accounts', rows().length === 1 && lockedText().includes( 'c@example.com' )
	&& mount.querySelector('[data-key="/nino/auth/maxtries"]') === maxtries && maxtries.value === '9' );
check( 'the numbers\' inputs are the same two as before', numberInputs().length >= 2 );

// A lock on an account the signed-in one may not change is listed and cannot be lifted
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'w@example.com', until : '2026-10-05 16:00', canChange : false }, { mail : 'c@example.com', until : '2026-10-05 16:00', canChange : true } ] } );
check( 'a lock on an account that is not the account\'s to open has no button, the other has one', rows().length === 2
	&& findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } ).length === 0
	&& findAll( rows()[1], function( el ) { return el.tagName === 'BUTTON' } ).length === 1 && lockedText().includes( 'w@example.com' ) );
const whyIn = function( row ) { return findAll( row, function( el ) { return el.tagName === 'SMALL' && el.textContent.indexOf( text('/_admin/lockout/label/beyond') ) !== -1 } ).length };
check( '...and the one without says why', text('/_admin/lockout/label/beyond') !== '' && whyIn( rows()[0] ) === 1 && whyIn( rows()[1] ) === 0 );

// The numbers are checked before they are sent: the form is novalidate, so what is wrong is said under the field
const form = mount.querySelector('form');
const errors = function() { return findAll( form, function( el ) { return el.classList.contains('nino-admin-field-error') } ) };
const asked = requests.length;
maxtries.value = '0';
fire( form, 'submit' );
check( 'the form checks nothing by itself, and a number out of its bounds sends nothing', form.noValidate === true && requests.length === asked );
check( '...says what is expected under the field, marks it, and puts the focus there', errors().length === 1 && maxtries.attributes['aria-invalid'] === 'true' && maxtries.focused === true );

maxtries.value = '7';
fire( form, 'submit' );
check( 'a number in its bounds is sent with the other one, and the old sentence is gone', requests.length === asked + 1 && requests[asked].action === 'lockout/save' && requests[asked].payload.fields['/nino/auth/maxtries'] === '7' && errors().length === 0 );
toasts.length = 0;
answer( 200, { ok : true } );
answer( 200, { fields : FIELDS, locked : [] } );
check( 'a save draws the form again from what the server holds and says it as a toast', toasts.length === 1 && toasts[0] === text('/_admin/common/msg/saved') );

// Two lifts asked one after the other: the answer of the first draws the list anew, and the second one is refused
tab.showCurrent();
answer( 200, { fields : FIELDS, locked : [ { mail : 'p@example.com', until : '2026-10-05 16:00' }, { mail : 'q@example.com', until : '2026-10-05 16:00' } ] } );
toasts.length = 0;
const before = requests.length;
const pair = rows().map( function( row ) { return findAll( row, function( el ) { return el.tagName === 'BUTTON' } )[0] } );
fire( pair[0], 'click' );
fire( pair[1], 'click' );
check( 'two lifts asked at once are two requests', requests.length === before + 2 && requests[before].payload.username === 'p@example.com' && requests[before + 1].payload.username === 'q@example.com' );
requests[before].callback( { status : 200, responseJSON : { locked : [ { mail : 'q@example.com', until : '2026-10-05 16:00' } ] } } );
const gone = { error : 'unknown user', code : 'users_unknown' };
requests[before + 1].callback( { status : 404, responseJSON : gone } );
check( '...and the account that was refused keeps its row and its button, which can be pressed', rows().length === 1 && lockedText().includes( 'q@example.com' ) && findAll( rows()[0], function( el ) { return el.tagName === 'BUTTON' } )[0].disabled !== true );
check( '...and the focus stays where the first answer put it: on the row, not on the page', findAll( lockedBox(), function( el ) { return el.focused === true } ).length === 1 );

done();
