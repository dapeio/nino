/**
 *	Nino										A compact filesystembased php framework
 *	nino-ui-record-js-smoke.js	DOM-light checks for the dialog of a record:
 *															Nino.adminUi.record() over the standard directory, the
 *															real router of the shell and the real registry of
 *															unsaved input (adminPage() of the harness) - and the
 *															dialog it stands on: size, subtitle, cross, bar.
 *
 *															Pinned: the address #panel/tab/<entry> (one entry of the
 *															history for a record that a person opened, however far
 *															they step; none for one an address opened; Back closes
 *															it, the cross takes the entry off the history again),
 *															an entry the directory hides or that is on another page,
 *															an entry that is not there; the order of the stepping
 *															across the pages and by the sort and the selects; the bar
 *															(the destructive action at the left, one main button at
 *															the right, no Cancel); the questions - closing, stepping,
 *															Back, a typed address - that are asked of unsaved input
 *															and that Cancel and Discard answer; save, save and
 *															continue, a refused save, a conflict; the deletion and the
 *															focus after it; the focus on opening and on closing; that
 *															what an entry holds is never set as markup; that the buttons follow the entry after a
 *															save, that an action gets its button as
 *															opener, and that a form opens over a record and one after
 *															the other; and that Enter in a one-line field of the form
 *															is the main button (once, in a form of one field or of
 *															many, for every kind of input a browser counts, and in
 *															the form of a new entry), and is nothing for a held
 *															key, a composition, Ctrl, Cmd or Alt, a field that took
 *															the key, a text of several lines, a select, a tick, a
 *															button, a record that is only read and the filter box
 *															of a list of references.
 *
 *	Usage: node tests/nino-ui-record-js-smoke.js
 */

'use strict';

const { check, done, adminPage, element, findAll, fire, markupWrites } = require( './harness.js' );

const hasClass = ( el, name ) => String( el.className ).split(/\s+/).indexOf( name ) !== -1;
const tag = ( root, name ) => findAll( root, el => el.tagName === name.toUpperCase() );
const byClass = ( root, name ) => findAll( root, el => hasClass( el, name ) );

const ROWS = [];
for( let i = 1; i <= 60; i++ )
	ROWS.push( { key : 'r'+ String( i ).padStart( 2, '0' ), name : 'Item '+ i, group : i % 3 === 0 ? 'b' : 'a', thumb : '/images/'+ i+ '.jpg' } );

const COLUMNS = [ { key : 'thumb', label : 'Preview', cell : 'thumb' }, { key : 'name', label : 'Name', type : 'string' } ];

/**
 *	A page with a directory of the rows and a record over it. `edit` makes the record a form with a field, a save and "save and continue"
 */
function setup( edit, extra ) {

	const h = adminPage();
	const calls = { save : [], remove : [], missing : [], reload : [] };
	const mount = element('div');
	let rows = ROWS.slice();

	h.page.appendChild( mount );
	h.show('submissions');
	h.router.start();
	// The directory has its address, as the shell wrote it when the panel was shown
	h.router.set( 'submissions', [] );

	const directory = h.ui.directory( {
		mount : mount, columns : COLUMNS, rowKey : 'key', labels : { search : 'Search', empty : 'none', noMatch : 'no match' },
		category : { id : 'cat', label : 'Group', value : '', options : [ { value : '', label : 'All' }, { value : 'a', label : 'A' }, { value : 'b', label : 'B' } ], match : ( row, value ) => value === '' || row.group === value },
		onOpen : row => record.open( row.key, {} ),
	} );

	directory.setRows( rows );

	const options = Object.assign( {
		screen : 'submissions',
		readOnly : edit !== true,
		directory : directory,
		keyOf : row => row.key,
		find : key => rows.find( row => row.key === key ) ?? null,
		title : row => row.name,
		subtitle : row => '/things/'+ row.key,
		labels : { position : '%s of %s', close : 'Close', prev : 'Previous', next : 'Next', save : 'Save', saveNext : 'Save and continue', closeButton : 'Close', deleted : 'Deleted.', saved : 'Saved.' },
		body : function( row ) {
			const wrap = element('div');
			wrap.appendChild( edit === true ? h.ui.textField( { label : 'Name', value : row.name, key : 'name' } ) : h.ui.readLine( { label : 'Name', value : row.name } ) );
			return wrap;
		},
		missing : key => calls.missing.push( key ),
		reload : ( key, finished ) => { calls.reload.push( key ); finished( rows.find( row => row.key === key ) ?? null ) },
		danger : { label : 'Delete', run : ( row, opener, finished ) => { calls.remove.push( row.key ); if( calls.removeAnswer === undefined ) { rows = rows.filter( r => r !== row ); directory.setRows( rows, { keep : true } ) } finished( calls.removeAnswer === undefined ? true : calls.removeAnswer, { error : 'It failed.' } ) } },
	}, extra ?? {} );

	if( edit === true )
		Object.assign( options, {
			saveNext : true,
			save : function( row, ctx, finished ) {
				calls.save.push( { key : row.key, value : tag( ctx.form, 'input' )[0].value, overwrite : ctx.overwrite } );
				calls.answer( finished, row, ctx );
			},
		} );

	calls.answer = function( finished, row, ctx ) {
		const renamed = Object.assign( {}, row, { name : tag( ctx.form, 'input' )[0].value } );
		rows = rows.map( r => r.key === row.key ? renamed : r );
		directory.update( rows, row.key );
		finished( true, { row : renamed } );
	};

	const record = h.ui.record( options );

	const dialog = () => h.dialogs.filter( d => d.open === true ).pop() ?? null;
	const first = () => h.dialogs.filter( d => d.open === true )[0] ?? null;

	return { h, record, directory, calls, mount, dialog, first, rows : () => rows };
}

/** The Escape key as a dialog with a guard has it: the keydown it takes itself and, where nobody prevented it, the cancel event and the close */
function escape( dialog, press ) {
	let prevented = false;
	fire( dialog, 'keydown', Object.assign( { key : 'Escape', preventDefault : function() { prevented = true } }, press ?? {} ) );
	if( prevented === false ) {
		fire( dialog, 'cancel', { preventDefault : function() { prevented = true } } );
		if( prevented === false )
			dialog.close();
	}
}

const buttonOf = ( dialog, text ) => tag( dialog, 'button' ).find( b => b.textContent === text || b.attributes['aria-label'] === text );
const titleOf = dialog => byClass( dialog, 'nino-admin-dialog-title' )[0].textContent;
const countOf = dialog => byClass( dialog, 'nino-admin-record-count' )[0].textContent;
const rowEl = ( s, key ) => findAll( s.mount, el => el.tagName === 'TR' && el.dataset.row === key )[0];
const typeInto = ( dialog, value ) => { const input = tag( dialog, 'input' )[0]; input.value = value; fire( input, 'input' ); fire( input, 'change' ) };

console.log('Nino.adminUi.record - the dialog of one entry of a directory\n');


// --- the dialog ------------------------------------------------------------------

{
	const s = setup( true );
	check( 'a record is opened by the call of the panel, and no dialog is open before', s.dialog() === null && s.record.isOpen() === false );
	s.record.open( 'r03', {} );
	const d = s.dialog();

	check( 'it is the large dialog of the workbench, and a dialog of its own', d !== null && hasClass( d, 'nino-admin-dialog--large' ) && hasClass( d, 'nino-admin-record' ) && d.modal === true );
	check( 'its title is the name of the entry and its subtitle the identifier, both as the caller said them', titleOf( d ) === 'Item 3' && byClass( d, 'nino-admin-dialog-subtitle' )[0].textContent === '/things/r03' );
	check( 'its head has the step to the one before and the one after, with the place in the rows, and the cross that closes it - each a button with a name',
		countOf( d ) === '3 of 60' && buttonOf( d, 'Previous' ) !== undefined && buttonOf( d, 'Next' ) !== undefined && hasClass( buttonOf( d, 'Close' ), 'nino-admin-dialog-close' ) );
	check( 'the steps say the keys they answer to', buttonOf( d, 'Previous' ).attributes['aria-keyshortcuts'] === 'Alt+Shift+ArrowLeft' && buttonOf( d, 'Next' ).attributes['aria-keyshortcuts'] === 'Alt+Shift+ArrowRight' );

	const bar = byClass( d, 'nino-admin-actionbar' )[0];
	const kinds = bar.children.filter( el => el.tagName === 'BUTTON' ).map( el => el.textContent );
	check( 'the bar is the bar of the workbench: the destructive action first, the state, then the buttons, and the one main button last',
		bar.children[0].textContent === 'Delete' && hasClass( bar.children[0], 'nino-admin-btn-danger' ) && kinds.join() === 'Delete,Save and continue,Save' && hasClass( bar.children[bar.children.length - 1], 'nino-admin-btn-primary' )
		&& bar.children.filter( el => hasClass( el, 'nino-admin-btn-primary' ) ).length === 1 );
	check( 'there is no Cancel in the bar - the cross and Escape close the record', buttonOf( bar, 'Cancel' ) === undefined && byClass( bar, 'nino-admin-actionbar-state' ).length === 1 );
	check( 'the dialog has no row of answers of its own: its bar is the one at the foot', byClass( d, 'nino-admin-dialog-actions' ).length === 0 );
	check( 'the focus is in the first field of a form', tag( d, 'input' )[0].focused === true );

	const ro = setup( false );
	ro.record.open( 'r03', {} );
	const rd = ro.dialog();
	const rbar = byClass( rd, 'nino-admin-actionbar' )[0];
	check( 'a record that is only read has no state in its bar, the destructive action at the left and no Close, no Cancel and no main button: the cross and Escape close it',
		byClass( rbar, 'nino-admin-actionbar-state' ).length === 0 && rbar.children.map( el => el.textContent ).join() === 'Delete' && byClass( rbar, 'nino-admin-btn-primary' ).length === 0 && buttonOf( rbar, 'Close' ) === undefined );
	check( '...and the focus is on its head', byClass( rd, 'nino-admin-dialog-title' )[0].focused === true );
	fire( buttonOf( rd, 'Close' ), 'click' );
	check( '...the cross closes it, and the focus goes back to the row it was opened from', ro.dialog() === null && rowEl( ro, 'r03' ).focused === true );
}


// --- the address -------------------------------------------------------------------

{
	const s = setup( true );
	const before = s.h.entries.length;

	s.record.open( 'r03', {} );
	check( 'a person opens an entry: the address is #panel/tab/<entry> and it is one entry more in the history', s.h.hash() === '#submissions/submissions/r03' && s.h.entries.length === before + 1 );

	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( 'stepping from entry to entry writes over that entry: the history does not grow with each step', s.h.hash() === '#submissions/submissions/r05' && s.h.entries.length === before + 1 && titleOf( s.dialog() ) === 'Item 5' );
	fire( buttonOf( s.dialog(), 'Previous' ), 'click' );
	check( '...in both directions', s.h.hash() === '#submissions/submissions/r04' && titleOf( s.dialog() ) === 'Item 4' && countOf( s.dialog() ) === '4 of 60' );

	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross closes it, and takes the one entry it made off the history again - by the history itself, so that it is one move with Back', s.dialog() === null && s.h.went.join() === '-1' );

	// What the browser's Back did: the address is the directory's and the panel follows it
	s.h.back();
	s.h.router.arrive();
	check( 'the step the cross asked of the history is answered once and reads nothing - the record is closed - and the next address of the panel is read as any other', s.h.hash() === '#submissions' && s.record.follow() === true && s.record.follow() === false && s.dialog() === null );
}

{
	const s = setup( true );
	s.record.open( 'r03', {} );
	s.h.back();
	s.h.router.arrive();
	const entries = s.h.entries.length;
	const went = s.h.went.length;

	check( 'Back closes the record that is open - the panel follows the address', s.record.follow() === true && s.dialog() === null && s.record.isOpen() === false );
	check( '...and writes nothing: no entry, no step through the history, the address stays the directory\'s', s.h.entries.length === entries && s.h.went.length === went && s.h.hash() === '#submissions' );
	check( '...and the focus goes to the row', rowEl( s, 'r03' ).focused === true );

	s.h.forward();
	s.h.router.arrive();
	check( 'Forward opens it again, as the address says', s.record.follow() === true && s.dialog() !== null && titleOf( s.dialog() ) === 'Item 3' );
}

{
	// An address typed or reloaded: the record has no entry of its own and is closed by writing the directory's address over its own
	const s = setup( true );
	s.h.box.location.hash = '#submissions/submissions/r07';
	const entries = s.h.entries.length;

	check( 'an address that names an entry opens it - on a reload, from a link', s.record.follow() === true && s.dialog() !== null && titleOf( s.dialog() ) === 'Item 7' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'closed, the address is written over by the directory\'s and no step is taken through the history', s.h.hash() === '#submissions' && s.h.went.length === 0 && s.h.entries.length === entries );
}

{
	// An entry on another page, one the select hides, and one that is not there
	const s = setup( true );

	check( 'the first page holds 25 entries, the pictures being what a row shows', s.directory.rows().length === 60 && s.mount.querySelectorAll('tr').filter( el => el.dataset.row !== undefined ).length === 25 );
	s.h.box.location.hash = '#submissions/submissions/r58';
	s.record.follow();
	check( 'an entry that stands on the third page opens, and the directory shows that page behind it', s.dialog() !== null && s.directory.state().page === 3 && rowEl( s, 'r58' ) !== undefined );
	s.record.close();

	const select = tag( s.mount, 'select' )[0];
	select.value = 'b';
	fire( select, 'change' );
	s.h.box.location.hash = '#submissions/submissions/r01';
	s.record.follow();
	check( 'an entry that the select hides opens all the same', s.dialog() !== null && titleOf( s.dialog() ) === 'Item 1' );
	check( '...it has no place among the rows shown, so it says none and offers no step', countOf( s.dialog() ) === '' && buttonOf( s.dialog(), 'Next' ).hidden === true && buttonOf( s.dialog(), 'Previous' ).hidden === true );
	s.record.close();

	s.h.box.location.hash = '#submissions/submissions/nothing';
	const answered = s.record.follow();
	check( 'an entry that is not there leaves the directory, tells the panel which, and writes the directory\'s address', answered === true && s.dialog() === null && s.calls.missing.join() === 'nothing' && s.h.hash() === '#submissions' );
	check( 'open() of such an entry says no', s.record.open( 'nothing', {} ) === false && s.calls.missing.join() === 'nothing,nothing' );
}

{
	// A key is one part of the address, whatever it holds
	const s = setup( true );
	const odd = 'a/b c%d<>@new';

	s.rows().push( { key : odd, name : '<img src=x onerror=alert(1)>', group : 'a', thumb : '' } );
	s.directory.setRows( s.rows() );
	const markup = markupWrites.length;

	s.record.open( odd, {} );
	const hash = s.h.hash();
	check( 'a key that holds a slash, a space, a percent sign, markup and an at sign is one segment of the address', hash.split('/').length === 3 && s.h.router.current().parts.length === 1 && s.h.router.current().parts[0] === odd && s.h.router.current().parts.words[0] === false );
	check( 'a name that spells markup is shown as the letters it is - in the title and in the field', titleOf( s.dialog() ) === '<img src=x onerror=alert(1)>' && tag( s.dialog(), 'img' ).length === 0 && markupWrites.length === markup );
}


// --- the order of the stepping ----------------------------------------------------------

{
	const s = setup( true );

	s.record.open( 'r25', {} );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( 'a step over the end of a page goes on to the next page, and the directory behind shows it', titleOf( s.dialog() ) === 'Item 26' && s.directory.state().page === 2 && rowEl( s, 'r26' ) !== undefined );
	fire( buttonOf( s.dialog(), 'Previous' ), 'click' );
	check( '...and back', titleOf( s.dialog() ) === 'Item 25' && s.directory.state().page === 1 );
	s.record.close();

	// By the select
	const select = tag( s.mount, 'select' )[0];
	select.value = 'b';
	fire( select, 'change' );
	s.record.open( 'r03', {} );
	check( 'the place is in the rows the directory shows now - the select leaves 20 of the 60', countOf( s.dialog() ) === '1 of 20' );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( '...and a step is to the next of those', titleOf( s.dialog() ) === 'Item 6' );
	check( 'at the first the step back is not offered, as at the last the step on is not', buttonOf( s.dialog(), 'Previous' ).disabled === false );
	s.record.close();

	// By the sort
	select.value = '';
	fire( select, 'change' );
	const head = findAll( s.mount, el => el.tagName === 'TH' && el.dataset.key === 'name' )[0];
	fire( tag( head, 'button' )[0], 'click' );
	fire( tag( head, 'button' )[0], 'click' );
	s.record.open( s.directory.rows()[0].key, {} );
	check( 'the order is the order of the sort: a table sorted downwards is walked downwards', countOf( s.dialog() ) === '1 of 60' && titleOf( s.dialog() ) === s.directory.rows()[0].name );
	check( '...and a step back from the first is not there', buttonOf( s.dialog(), 'Previous' ).disabled === true );
	s.record.close();

	s.record.open( s.directory.rows()[59].key, {} );
	check( '...nor a step on from the last', buttonOf( s.dialog(), 'Next' ).disabled === true && countOf( s.dialog() ) === '60 of 60' );

	// By the key
	fire( s.dialog(), 'keydown', { key : 'ArrowLeft', altKey : true, shiftKey : true } );
	check( 'Alt+Shift+Left is the step back, Alt+Shift+Right the step on', countOf( s.dialog() ) === '59 of 60' );
	fire( s.dialog(), 'keydown', { key : 'ArrowRight', altKey : true, shiftKey : true } );
	check( '...', countOf( s.dialog() ) === '60 of 60' );
	fire( s.dialog(), 'keydown', { key : 'ArrowRight', shiftKey : true } );
	check( 'the key alone does nothing - Alt is needed too', countOf( s.dialog() ) === '60 of 60' );
	fire( s.dialog(), 'keydown', { key : 'ArrowLeft', altKey : true } );
	check( '...and Alt alone is the browser\'s own Back, which a record leaves to it', countOf( s.dialog() ) === '60 of 60' );
}


// --- Escape ---------------------------------------------------------------------------

{
	const s = setup( true );

	s.record.open( 'r03', {} );
	escape( s.dialog() );
	check( 'Escape closes the record, the way the cross does - the history takes the entry off', s.dialog() === null && s.h.went.join() === '-1' && rowEl( s, 'r03' ).focused === true );
}


// --- Escape with input that is not saved: a composition, a key that is held --------------

{
	const s = setup( true );
	const shown = () => s.h.dialogs.filter( d => d.open ).length;

	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Changed' );

	// An IME takes Escape to cancel its composition: the record asks nothing, and what the browser makes of the key (a cancel event) is no way out either
	escape( s.dialog(), { isComposing : true } );
	check( 'Escape in a composition asks nothing and closes nothing', shown() === 1 && s.dialog() === s.first() && tag( s.first(), 'input' )[0].value === 'Changed' );
	escape( s.dialog(), { keyCode : 229 } );
	check( '...so does the keyCode 229 of a browser that does not say isComposing', shown() === 1 && s.dialog() === s.first() );
	escape( s.dialog() );
	check( '...and the Escape that follows the composition asks, as it does', shown() === 2 );
	fire( tag( s.dialog(), 'button' )[1], 'click' );

	// A key that is held: the repeats are not presses
	let taken = false;
	fire( s.first(), 'keydown', { key : 'Escape', repeat : true, preventDefault : function() { taken = true } } );
	check( 'a repeat of Escape on a record with input closes nothing and asks nothing, and is taken from the browser', taken === true && shown() === 1 && tag( s.first(), 'input' )[0].value === 'Changed' );

	escape( s.dialog() );
	check( 'the first press of Escape asks', shown() === 2 );
	escape( s.dialog() );
	check( 'a new press of Escape closes the question with Cancel, and the record keeps its input', shown() === 1 && s.dialog() === s.first() && tag( s.first(), 'input' )[0].value === 'Changed' && s.calls.save.length === 0 );
}


// --- unsaved input ---------------------------------------------------------------------

{
	const s = setup( true );

	s.record.open( 'r03', {} );
	check( 'a record that is as it was saved is no unsaved input', s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	typeInto( s.dialog(), 'Changed' );
	check( 'a field that was typed in is: the registry of the shell knows it, and the bar says so', s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	s.h.dirty.refresh();
	check( '...as "changed"', byClass( s.dialog(), 'nino-admin-actionbar-state' )[0].dataset.state === 'warn' );

	// The cross
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	const question = s.dialog();
	check( 'the cross asks first, on top of the record: Discard, Cancel and Save, in that order', question !== s.first() && s.h.dialogs.filter( d => d.open ).length === 2
		&& tag( question, 'button' ).map( b => b.textContent ).join() === '/_admin/common/label/discard,/_admin/common/label/cancel,/_admin/common/label/save' );
	fire( tag( question, 'button' )[1], 'click' );
	check( 'Cancel leaves the record open, with what was typed and the address it had', s.dialog() === s.first() && tag( s.first(), 'input' )[0].value === 'Changed' && s.h.hash() === '#submissions/submissions/r03' && s.h.went.length === 0 );

	// Stepping
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( 'a step asks as well', s.h.dialogs.filter( d => d.open ).length === 2 );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	check( '...and on Cancel stays where it is', titleOf( s.first() ) === 'Item 3' && tag( s.first(), 'input' )[0].value === 'Changed' && s.h.hash() === '#submissions/submissions/r03' );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'Discard goes on to the step, with what was typed given up', titleOf( s.first() ) === 'Item 4' && tag( s.first(), 'input' )[0].value === 'Item 4' && s.h.hash() === '#submissions/submissions/r04' && s.h.dirty.isDirty( [ 'submissions' ] ) === false );

	// Closing with Discard
	typeInto( s.dialog(), 'Again' );
	escape( s.dialog() );
	check( 'Escape asks as well', s.h.dialogs.filter( d => d.open ).length === 2 );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'Discard closes the record, and the address is the directory\'s', s.dialog() === null && s.calls.save.length === 0 && s.h.went.join() === '-1' );

	// Save, as the answer
	const t = setup( true );
	t.record.open( 'r03', {} );
	typeInto( t.dialog(), 'Saved name' );
	fire( buttonOf( t.dialog(), 'Close' ), 'click' );
	fire( tag( t.dialog(), 'button' )[2], 'click' );
	check( 'Save saves, and then the record closes', t.calls.save.length === 1 && t.calls.save[0].value === 'Saved name' && t.dialog() === null );
	check( '...the row in the directory is the one that was changed, drawn anew and fresh', hasClass( rowEl( t, 'r03' ), 'is-fresh' ) && findAll( rowEl( t, 'r03' ), el => el.textContent === 'Saved name' ).length === 1 );
	check( '...and the focus is on it', rowEl( t, 'r03' ).focused === true );

	// A save that is refused ends the question and the move
	const u = setup( true );
	u.calls.answer = ( finished ) => finished( false, { error : 'The name is taken.' } );
	u.record.open( 'r03', {} );
	typeInto( u.dialog(), 'x' );
	fire( buttonOf( u.dialog(), 'Close' ), 'click' );
	fire( tag( u.dialog(), 'button' )[2], 'click' );
	check( 'a Save that is refused leaves the record open, as it was, and says why in the line of the bar', u.first() !== null && u.first().open === true && u.record.isOpen() === true && byClass( u.first(), 'nino-admin-status' )[0].textContent === 'The name is taken.' && u.h.dirty.isDirty( [ 'submissions' ] ) === true );
}

{
	// Back and a typed address ask too, and Cancel puts the address back
	const s = setup( true );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Changed' );
	s.h.back();
	s.h.router.arrive();
	const answered = s.record.follow();
	check( 'Back asks before it closes a record that holds input', answered === true && s.first().open === true && s.h.dialogs.filter( d => d.open ).length === 2 );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	check( '...Cancel keeps it, and takes the step through the history back', s.first().open === true && s.h.went.join() === '1' && tag( s.first(), 'input' )[0].value === 'Changed' );

	const t = setup( true );
	t.record.open( 'r03', {} );
	typeInto( t.dialog(), 'Changed' );
	t.h.box.location.hash = '#submissions/submissions/r09';
	t.h.router.arrive();
	t.record.follow();
	check( 'an address typed that names another entry asks as well', t.h.dialogs.filter( d => d.open ).length === 2 );
	fire( tag( t.dialog(), 'button' )[0], 'click' );
	check( '...and Discard shows it, the dialog staying one', titleOf( t.first() ) === 'Item 9' && t.h.dialogs.filter( d => d.open ).length === 1 );

	// The shell's own Discard - the panel is left by an address - takes the record away
	const u = setup( true );
	u.record.open( 'r03', {} );
	typeInto( u.dialog(), 'Changed' );
	u.h.dirty.guard( [ 'submissions' ], function() {}, function() {} );
	fire( tag( u.dialog(), 'button' )[0], 'click' );
	check( 'where the shell asks and the answer is Discard - another panel is on its way - the record is gone with what it held', u.record.isOpen() === false && u.first() === null );
}

{
	// An address that names an entry that is not there asks before it closes a record that holds input
	const typed = function( key ) {
		const s = setup( true );
		s.record.open( 'r03', {} );
		typeInto( s.dialog(), 'Changed' );
		s.h.box.history.pushState( { nino : s.h.index() + 1 }, '', '#submissions/submissions/'+ key );
		s.h.router.arrive();
		return s;
	};

	const s = typed( 'nosuch' );
	check( 'an address that names an entry that is gone asks first: the record stays under the question, and the panel is not told yet', s.record.follow() === true && s.h.dialogs.filter( d => d.open ).length === 2 && s.first().open === true && s.calls.missing.length === 0 );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	check( '...Cancel keeps the record with what was typed, tells the panel nothing and takes the step through the history back', s.record.isOpen() === true && s.dialog() === s.first() && tag( s.first(), 'input' )[0].value === 'Changed' && s.calls.missing.length === 0 && s.h.went.join() === '-1' && s.h.dirty.isDirty( [ 'submissions' ] ) === true );

	const t = typed( 'nosuch' );
	t.record.follow();
	fire( tag( t.dialog(), 'button' )[0], 'click' );
	check( '...Discard closes the record, tells the panel which entry is gone and writes the address of the directory', t.record.isOpen() === false && t.dialog() === null && t.calls.missing.join() === 'nosuch' && t.h.hash() === '#submissions' && t.h.dirty.isDirty( [ 'submissions' ] ) === false );

	const u = typed( 'nosuch' );
	u.calls.answer = ( finished ) => finished( false, { error : 'The name is taken.' } );
	u.record.follow();
	fire( tag( u.dialog(), 'button' )[2], 'click' );
	check( '...a Save that is refused leaves the record open with what was typed, and the panel is not told', u.record.isOpen() === true && u.first().open === true && tag( u.first(), 'input' )[0].value === 'Changed' && u.calls.save.length === 1 && u.calls.missing.length === 0 );

	const v = typed( 'nosuch' );
	v.record.follow();
	fire( tag( v.dialog(), 'button' )[2], 'click' );
	check( '...a Save that works closes the record and tells the panel', v.calls.save.length === 1 && v.record.isOpen() === false && v.calls.missing.join() === 'nosuch' );

	// Cancel of an address that was really typed (no number in its state): the record writes its own address back
	const x = setup( true );
	x.record.open( 'r03', {} );
	typeInto( x.dialog(), 'Changed' );
	x.h.box.history.pushState( null, '', '#submissions/submissions/nosuch' );
	x.h.router.arrive();
	x.record.follow();
	fire( tag( x.dialog(), 'button' )[1], 'click' );
	check( 'Cancel of a typed address keeps the record with its input, and the address is the record\'s', x.record.isOpen() === true && tag( x.first(), 'input' )[0].value === 'Changed' && x.calls.missing.length === 0 && x.h.hash() === '#submissions/submissions/r03' );

	// A Save of the question that answers gone closes the record by itself: the history is taken back once, the panel is told once
	const y = setup( true );
	y.record.open( 'r03', {} );
	typeInto( y.dialog(), 'Changed' );
	y.calls.answer = ( finished, row ) => {
		y.directory.setRows( y.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};
	y.h.box.history.pushState( { nino : y.h.index() + 1, mark : 'submissions' }, '', '#submissions/submissions/nosuch' );
	y.h.router.arrive();
	y.record.follow();
	fire( tag( y.dialog(), 'button' )[2], 'click' );
	check( 'a Save of the question that answers gone, on an entry of the history that the record marked, takes one step back at most and tells the panel once', y.record.isOpen() === false && y.h.went.filter( d => d === -1 ).length === 1 && y.calls.missing.join() === 'nosuch' );

	// Nothing typed: no question
	const w = setup( true );
	w.record.open( 'r03', {} );
	w.h.box.history.pushState( { nino : w.h.index() + 1 }, '', '#submissions/submissions/nosuch' );
	w.h.router.arrive();
	check( 'a record with nothing typed is closed by such an address without a question, and the panel is told', w.record.follow() === true && w.record.isOpen() === false && w.h.dialogs.filter( d => d.open ).length === 0 && w.calls.missing.join() === 'nosuch' && w.h.hash() === '#submissions' );
}


// --- saving ----------------------------------------------------------------------------

{
	const s = setup( true );

	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Renamed' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );

	check( 'Save sends the row and its form to the caller', s.calls.save.length === 1 && s.calls.save[0].key === 'r03' && s.calls.save[0].value === 'Renamed' && s.calls.save[0].overwrite === false );
	check( '...and the view stays as it is: open, at its address, with the new name, saved', s.dialog() !== null && titleOf( s.dialog() ) === 'Renamed' && s.h.hash() === '#submissions/submissions/r03' && byClass( s.dialog(), 'nino-admin-actionbar-state' )[0].dataset.state === 'ok' && s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	check( '...and the line of the bar is empty: a success is said by the badge and the toast', byClass( s.dialog(), 'nino-admin-status' )[0].textContent === '' );

	typeInto( s.dialog(), 'Next name' );
	fire( buttonOf( s.dialog(), 'Save and continue' ), 'click' );
	check( 'Save and continue saves and shows the next entry of the rows', s.calls.save.length === 2 && titleOf( s.dialog() ) === 'Item 4' && s.h.hash() === '#submissions/submissions/r04' );

	{
		// A save that takes the entry out of the rows the directory shows - a select narrows them, and the saved entry no longer fits it - still goes on to the entry that followed
		const gone = setup( true );
		const narrow = tag( gone.mount, 'select' ).find( select => select.id === 'cat' );
		narrow.value = 'a';
		fire( narrow, 'change' );
		gone.record.open( 'r02', {} );
		gone.calls.answer = function( finished, row ) {
			const moved = Object.assign( {}, row, { group : 'b' } );
			gone.rows().splice( gone.rows().indexOf( row ), 1, moved );
			gone.directory.update( gone.rows(), row.key );
			finished( true, { row : moved } );
		};
		typeInto( gone.dialog(), 'Leaves the rows' );
		fire( buttonOf( gone.dialog(), 'Save and continue' ), 'click' );
		check( 'Save and continue goes on to the entry that followed where the save took the saved entry out of the rows that are shown', gone.calls.save.length === 1 && gone.dialog() !== null && titleOf( gone.dialog() ) === 'Item 4' && gone.h.hash() === '#submissions/submissions/r04' );

		const lone = setup( true );
		const narrower = tag( lone.mount, 'select' ).find( select => select.id === 'cat' );
		narrower.value = 'a';
		fire( narrower, 'change' );
		const last = lone.rows().filter( row => row.group === 'a' ).pop();
		lone.record.open( last.key, {} );
		lone.calls.answer = function( finished, row ) {
			const moved = Object.assign( {}, row, { group : 'b' } );
			lone.rows().splice( lone.rows().indexOf( row ), 1, moved );
			lone.directory.update( lone.rows(), row.key );
			finished( true, { row : moved } );
		};
		typeInto( lone.dialog(), 'The last one leaves' );
		fire( buttonOf( lone.dialog(), 'Save and continue' ), 'click' );
		check( '...and stays on the saved entry where none followed it', lone.calls.save.length === 1 && lone.dialog() !== null && titleOf( lone.dialog() ) === last.name && lone.h.hash() === '#submissions/submissions/'+ last.key );
	}

	const t = setup( true );
	t.calls.answer = ( finished ) => finished( false, { error : 'Not saved.' } );
	t.record.open( 'r03', {} );
	typeInto( t.dialog(), 'Nope' );
	fire( buttonOf( t.dialog(), 'Save and continue' ), 'click' );
	check( 'a refused Save and continue stays on the entry, with what was typed, and says why', titleOf( t.dialog() ) === 'Item 3' && tag( t.dialog(), 'input' )[0].value === 'Nope' && byClass( t.dialog(), 'nino-admin-status' )[0].dataset.state === 'error' && byClass( t.dialog(), 'nino-admin-status' )[0].textContent === 'Not saved.' );

	// Enter in a field is the main button
	const u = setup( true );
	u.record.open( 'r03', {} );
	typeInto( u.dialog(), 'By enter' );
	fire( byClass( u.dialog(), 'nino-admin-record-body' )[0], 'submit' );
	check( 'the form of a record sends with Enter: the same save as the main button', u.calls.save.length === 1 && u.calls.save[0].value === 'By enter' );
}

{
	// The entry was written elsewhere first
	const s = setup( true );
	s.calls.answer = ( finished, row, ctx ) => ctx.overwrite === true ? finished( true, { row : Object.assign( {}, row, { name : 'Mine' } ) } ) : finished( false, { conflict : true, error : 'It was changed by someone else.' } );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Mine' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );

	const question = s.dialog();
	check( 'a save that was refused because another wrote first asks the question of the guide, on the record, with the sentence of the server', question !== s.first() && tag( question, 'button' ).map( b => b.textContent ).join() === '/_admin/common/conflict/reload,/_admin/common/label/cancel,/_admin/common/conflict/overwrite' );
	fire( tag( question, 'button' )[1], 'click' );
	check( 'Cancel leaves it all as it is', s.calls.save.length === 1 && s.first().open === true && tag( s.first(), 'input' )[0].value === 'Mine' );

	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	fire( tag( s.dialog(), 'button' )[2], 'click' );
	check( 'Overwrite saves again, and says so to the caller', s.calls.save.length === 3 && s.calls.save[2].overwrite === true && titleOf( s.first() ) === 'Mine' );

	s.calls.answer = ( finished, row ) => finished( false, { conflict : true, error : 'Again.' } );
	typeInto( s.first(), 'Third' );
	fire( buttonOf( s.first(), 'Save' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'Reload asks the caller for the entry as it is now and shows it', s.calls.reload.join() === 'r03' && tag( s.first(), 'input' )[0].value === 'Item 3' && s.h.dirty.isDirty( [ 'submissions' ] ) === false );
}

{
	// The entry was taken away by another person: the panel has taken its row out of the directory and says gone. The record closes with no question about what was typed, the directory says
	// the sentence, the entry of the history that the record made is taken back, and the focus goes to the row that took the place, as after a deletion
	const gone = ( error ) => ( finished, row, ctx, s ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, error === undefined ? { gone : true } : { gone : true, error : error } );
	};

	const s = setup( true );
	s.calls.answer = ( finished, row, ctx ) => gone( 'It is gone.' )( finished, row, ctx, s );
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );
	check( 'the record holds unsaved input before the save', s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'a save that says gone closes the record with no question about the unsaved input, and the entry of the history it made is taken back', s.dialog() === null && s.record.isOpen() === false && s.h.dirty.isDirty( [ 'submissions' ] ) === false && s.h.went.join() === '-1' );
	check( '...the directory says the sentence the save gave, and the row of the entry is gone', byClass( s.mount, 'nino-admin-notice' ).map( el => el.textContent ).join() === 'It is gone.' && rowEl( s, 'r05' ) === undefined );
	check( '...the place of the sentence is a polite live region that stands from the start - the sentence is read out though the focus moved first - and the sentence in it is no second status', byClass( s.mount, 'nino-admin-directory-notice' )[0].attributes.role === 'status' && byClass( s.mount, 'nino-admin-notice' )[0].attributes.role === undefined );
	check( '...the focus is on the row that took its place, as after a deletion, and nothing was saved twice', rowEl( s, 'r06' ).focused === true && s.calls.save.length === 1 );

	// The last row of a directory: the focus goes to the one before it
	const t = setup( true );
	t.calls.answer = ( finished, row, ctx ) => gone( 'Gone.' )( finished, row, ctx, t );
	t.directory.setRows( t.rows().slice( 0, 3 ) );
	t.record.open( 'r03', {} );
	typeInto( t.dialog(), 'Typed' );
	fire( buttonOf( t.dialog(), 'Save' ), 'click' );
	check( 'a record of the last row gives the focus to the row before it', t.dialog() === null && rowEl( t, 'r02' ).focused === true );

	// gone without a sentence closes all the same and says nothing
	const u = setup( true );
	u.calls.answer = ( finished, row, ctx ) => gone()( finished, row, ctx, u );
	u.record.open( 'r05', {} );
	typeInto( u.dialog(), 'Typed' );
	fire( buttonOf( u.dialog(), 'Save' ), 'click' );
	check( 'a save that says gone with no error closes the record, and the directory says nothing', u.dialog() === null && byClass( u.mount, 'nino-admin-notice' ).length === 0 );

	// The save that the question about unsaved input asks for: the question is not left standing, and no record is open
	const v = setup( true );
	v.calls.answer = ( finished, row, ctx ) => gone( 'It is gone.' )( finished, row, ctx, v );
	const vshown = [];
	v.h.dirty._show = name => { vshown.push( name ) };
	v.h.dirty._focusProblem = name => { vshown.push( name ) };
	v.record.open( 'r05', {} );
	typeInto( v.dialog(), 'Typed' );
	v.h.dirty.guard( [ 'submissions' ], () => {}, () => {} );
	fire( buttonOf( v.dialog(), '/_admin/common/label/save' ), 'click' );
	check( 'the Save of the question about unsaved input, answered gone, closes the record and leaves no dialog open, and the shell is not asked to show the panel', v.h.dialogs.filter( d => d.open === true ).length === 0 && v.record.isOpen() === false && vshown.length === 0 );

	// A failed save that is no gone one keeps the record, and a gone that says false is no deletion
	const w = setup( true );
	w.calls.answer = ( finished ) => finished( false, { error : 'Not saved.' } );
	w.record.open( 'r05', {} );
	typeInto( w.dialog(), 'Typed' );
	fire( buttonOf( w.dialog(), 'Save' ), 'click' );
	check( 'a save that fails with no gone keeps the record open, with the sentence in its line', w.record.isOpen() === true && byClass( w.dialog(), 'nino-admin-status' )[0].textContent === 'Not saved.' && byClass( w.mount, 'nino-admin-notice' ).length === 0 );

	// A directory that cannot say the sentence is a mistake of the caller: the record stays as it was
	let real = null;
	const lacking = { rows : () => real.directory.rows(), reveal : key => real.directory.reveal( key ), focusRow : key => real.directory.focusRow( key ), focusSearch : () => real.directory.focusSearch() };
	const x = setup( true, { directory : lacking } );
	real = x;
	x.calls.answer = ( finished, row, ctx ) => gone( 'It is gone.' )( finished, row, ctx, x );
	x.record.open( 'r05', {} );
	typeInto( x.dialog(), 'Typed' );
	let thrown = null;
	try { fire( buttonOf( x.dialog(), 'Save' ), 'click' ) } catch( error ) { thrown = error }
	check( 'gone from a directory with no notice( text ) is a TypeError of the caller, and the record stays as it was, with the sentence in its line', thrown !== null && thrown.name === 'TypeError' && thrown.message.indexOf( 'notice' ) !== -1 && x.record.isOpen() === true
		&& byClass( x.dialog(), 'nino-admin-status' )[0].textContent === 'It is gone.' && x.h.dirty.isDirty( [ 'submissions' ] ) === true );
}

{
	// The Save of the question about unsaved input says gone, by every way that asks it: the cross, Escape, Back, a typed address. The shell shows the panel for a save that failed (its
	// show() reads the address, as the panel's showCurrent() does): it is wired here as in the shell, and it must not be asked - the question is settled
	const ways = {
		'the cross' : s => fire( buttonOf( s.dialog(), 'Close' ), 'click' ),
		'Escape' : s => escape( s.dialog() ),
		'Back' : s => { s.h.back(); s.h.router.arrive(); s.record.follow() },
		// ...to another entry: the record that the address names opens when the question is settled, and the address stays the one that was typed
		'a typed address' : s => { s.h.box.history.pushState( { nino : s.h.index() + 1 }, '', '#submissions/submissions/r09' ); s.h.router.arrive(); s.record.follow() },
	};

	Object.keys( ways ).forEach( way => {

		const s = setup( true );
		const shown = [];

		s.h.dirty._show = name => { shown.push( name ); try { s.record.follow() } catch( error ) { shown.push( error.message ) } };
		s.h.dirty._focusProblem = name => { shown.push( name ) };
		s.calls.answer = ( finished, row ) => {
			s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
			finished( false, { gone : true, error : 'It is gone.' } );
		};
		s.record.open( 'r05', {} );
		typeInto( s.dialog(), 'Typed' );

		const before = s.h.went.length;

		ways[way]( s );
		check( way+ ': the question about the unsaved input is asked', s.dialog() !== null && s.record.isOpen() === true && buttonOf( s.dialog(), '/_admin/common/label/save' ) !== undefined );
		fire( buttonOf( s.dialog(), '/_admin/common/label/save' ), 'click' );

		const steps = s.h.went.slice( before ).filter( step => step === -1 ).length;

		const opens = way === 'a typed address' ? 'r09' : null;

		check( way+ ': Save of an entry that is gone closes the question and the record of it, and the shell is not asked to show the panel', s.h.dirty._asking === false && shown.length === 0 && s.record.key() === opens
			&& s.h.dialogs.filter( d => d.open === true ).length === ( opens === null ? 0 : 1 ) && ( opens === null || ( titleOf( s.dialog() ) === 'Item 9' && s.h.hash() === '#submissions/submissions/r09' ) ) );
		check( way+ ': the history is taken back once at most - by the cross and Escape, which own the entry, once; by Back and a typed address, which moved it, not at all', steps === ( way === 'the cross' || way === 'Escape' ? 1 : 0 ) );
		check( way+ ': the sentence stands over the directory and the focus is on a row', byClass( s.mount, 'nino-admin-notice' ).map( el => el.textContent ).join() === 'It is gone.' && ( opens !== null || rowEl( s, 'r06' ).focused === true ) );

		// The record that opens next asks about its input as any other: the closed one left no flag behind
		s.record.open( 'r08', {} );
		typeInto( s.dialog(), 'Next' );
		fire( buttonOf( s.dialog(), 'Close' ), 'click' );
		check( way+ ': the next record asks about its own input', s.record.isOpen() === true && s.dialog() !== null && buttonOf( s.dialog(), '/_admin/common/label/save' ) !== undefined );
	} );
}

{
	// The delete of an entry that another person took away first: done( false, { gone : true, error } ) closes the record as a deletion does - the focus on the row that took its place -
	// with the sentence over the directory and no toast of a deletion
	let s = null;
	const said = [];
	const run = ( row, opener, finished ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};

	s = setup( true, { danger : { label : 'Delete', run : run } } );

	const say = s.h.ui.say;

	s.h.ui.say = function( words, options ) { said.push( words ); return say.call( this, words, options ) };
	s.record.open( 'r05', {} );
	fire( buttonOf( s.dialog(), 'Delete' ), 'click' );
	check( 'a delete that says gone closes the record, the history entry it made is taken back, and the focus is on the row that took its place', s.dialog() === null && s.record.isOpen() === false && s.h.went.join() === '-1' && rowEl( s, 'r06' ).focused === true && rowEl( s, 'r05' ) === undefined );
	check( '...the directory says the sentence, and nothing is said as deleted', byClass( s.mount, 'nino-admin-notice' ).map( el => el.textContent ).join() === 'It is gone.' && said.length === 0 );

	// A directory that cannot say the sentence: the mistake of the caller, the sentence in the line of the record
	let real = null;
	const lacking = { rows : () => real.directory.rows(), reveal : key => real.directory.reveal( key ), focusRow : key => real.directory.focusRow( key ), focusSearch : () => real.directory.focusSearch() };
	const x = setup( true, { directory : lacking, danger : { label : 'Delete', run : ( row, opener, finished ) => finished( false, { gone : true, error : 'It is gone.' } ) } } );
	real = x;
	x.record.open( 'r05', {} );
	let thrown = null;
	try { fire( buttonOf( x.dialog(), 'Delete' ), 'click' ) } catch( error ) { thrown = error }
	check( 'a delete that says gone from a directory with no notice( text ) is a TypeError of the caller, and the record stays', thrown !== null && thrown.name === 'TypeError' && x.record.isOpen() === true );
}

{
	// Ctrl+S is the save of the registry's entry, with no question: the record that answers gone leaves as after a deletion - the address is the directory's and the entry of the
	// history it made is taken back once, since nobody has gone anywhere else
	const s = setup( true );
	const shown = [];

	s.h.dirty._show = name => { shown.push( name ) };
	s.h.dirty._focusProblem = name => { shown.push( name ) };
	s.calls.answer = ( finished, row ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );

	const before = s.h.went.length;

	s.h.dirty.shortcut( { ctrlKey : true, key : 's', preventDefault : () => {} } );
	check( 'Ctrl+S of a record whose entry is gone saves once and closes the record', s.calls.save.length === 1 && s.record.isOpen() === false && s.dialog() === null && shown.length === 0 );
	check( '...the entry of the history the record made is taken back once, so that the address is the directory\'s and Back does not stand on the entry that is gone', s.h.went.slice( before ).join() === '-1' );
	check( '...the sentence stands over the directory and the focus is on the row that took its place', byClass( s.mount, 'nino-admin-notice' ).map( el => el.textContent ).join() === 'It is gone.' && rowEl( s, 'r06' ).focused === true );
}

{
	// An answer that comes late: the record went on to another entry. The directory says the sentence, and the record that is open is left alone with what was typed in it
	const s = setup( true );
	let late = null;

	s.calls.answer = ( finished, row ) => { late = () => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	} };
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'the save of r05 is on its way', late !== null && s.calls.save.length === 1 );
	// What goes on while it waits: the record shows another entry
	s.record.open( 'r08', {} );
	check( 'the record that is open is the one of another entry', s.record.key() === 'r08' );
	typeInto( s.dialog(), 'Of the other' );
	late();
	check( 'a gone answer of the entry that was saved leaves the record of the other one open, with what was typed in it', s.record.isOpen() === true && s.record.key() === 'r08' && tag( s.dialog(), 'input' )[0].value === 'Of the other' && s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	check( '...the row of the gone entry leaves the directory and the sentence stands over it', rowEl( s, 'r05' ) === undefined && byClass( s.mount, 'nino-admin-notice' ).map( el => el.textContent ).join() === 'It is gone.' );
}

{
	// Save and continue, answered gone: the record is closed and nothing goes on to the entry after it
	const s = setup( true );

	s.calls.answer = ( finished, row ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );
	let thrown = null;
	try { fire( buttonOf( s.dialog(), 'Save and continue' ), 'click' ) } catch( error ) { thrown = error }
	check( 'Save and continue of an entry that is gone closes the record and goes on to nothing: no dialog, no error', thrown === null && s.h.dialogs.filter( d => d.open === true ).length === 0 && s.record.isOpen() === false && s.record.key() === null && s.calls.save.length === 1 );
}



// --- deleting ---------------------------------------------------------------------------

{
	const s = setup( false );

	s.record.open( 'r05', {} );
	fire( buttonOf( s.dialog(), 'Delete' ), 'click' );
	check( 'the destructive action is the caller\'s: it is asked with the row and the button that asked', s.calls.remove.join() === 'r05' );
	check( 'once it went, the record is gone and so are the entry and the row; the focus is on the row that took its place', s.dialog() === null && s.rows().length === 59 && rowEl( s, 'r05' ) === undefined && rowEl( s, 'r06' ).focused === true && s.h.went.join() === '-1' );

	const t = setup( false );
	t.calls.removeAnswer = null;
	t.record.open( 'r05', {} );
	fire( buttonOf( t.dialog(), 'Delete' ), 'click' );
	check( 'an answer of no - the question was declined - leaves it open and as it is', t.record.isOpen() === true && titleOf( t.dialog() ) === 'Item 5' );

	t.calls.removeAnswer = false;
	fire( buttonOf( t.dialog(), 'Delete' ), 'click' );
	check( 'a deletion that failed says why where the person looks: a record that is read has no line, and says it over what it shows',
		t.record.isOpen() === true && byClass( t.dialog(), 'nino-admin-notice' ).length === 1 && byClass( t.dialog(), 'nino-admin-notice' )[0].textContent === 'It failed.' && byClass( t.dialog(), 'nino-admin-notice' )[0].attributes.role === 'alert' );

	const u = setup( true );
	u.calls.removeAnswer = false;
	u.record.open( 'r05', {} );
	fire( buttonOf( u.dialog(), 'Delete' ), 'click' );
	check( '...a record that is edited says it in the line of its bar', byClass( u.dialog(), 'nino-admin-status' )[0].textContent === 'It failed.' );

	// The last one of the rows: nothing to go to, the focus goes to the search
	const v = setup( false );
	v.rows().splice( 1 );
	v.directory.setRows( v.rows() );
	v.record.open( 'r01', {} );
	fire( buttonOf( v.dialog(), 'Delete' ), 'click' );
	check( 'a deletion of the last row leaves the focus on the search of the directory', v.rows().length === 0 && tag( v.mount, 'input' ).find( el => el.type === 'search' ).focused === true );

	// An entry that cannot be taken away
	const w = setup( false, { danger : { label : 'Delete', hidden : row => row.key === 'r02', run : () => {} } } );
	w.record.open( 'r01', {} );
	check( 'a button for what cannot be taken away is not shown, and is shown for what can', buttonOf( w.dialog(), 'Delete' ).hidden === false );
	fire( buttonOf( w.dialog(), 'Next' ), 'click' );
	check( '...as the entries come and go', buttonOf( w.dialog(), 'Delete' ).hidden === true );
}


// --- what a record never does --------------------------------------------------------------

{
	const s = setup( false, { actions : [ { label : 'Reply', run : () => {} } ] } );
	s.record.open( 'r01', {} );
	const labelsOfBar = byClass( s.dialog(), 'nino-admin-actionbar' )[0].children.map( el => el.textContent );
	check( 'a further button stands at the right of the destructive action, and there is no Close', labelsOfBar.join() === 'Delete,Reply' );
	check( 'a record is never closed by a press beside it - the surface behind is no way out', s.dialog().listeners.pointerup === undefined );
}

// --- Round 2: what the review found --------------------------------------------------------

{
	// A record that is only read and shows no button has no bar: an empty strip at its foot says nothing
	const none = setup( false, { danger : undefined } );

	none.record.open( 'r01', {} );
	check( 'a record that is only read and has nothing to press shows no bar', byClass( none.dialog(), 'nino-admin-actionbar' )[0].hidden === true );

	const some = setup( false, { danger : { label : 'Delete', hidden : row => row.key === 'r02', run : () => {} }, actions : [ { label : 'Reply', hidden : row => row.key !== 'r03', run : () => {} } ] } );

	some.record.open( 'r01', {} );
	const strip = byClass( some.dialog(), 'nino-admin-actionbar' )[0];
	check( '...one with a button that is shown has its bar', strip.hidden === false && buttonOf( strip, 'Delete' ).hidden === false );
	fire( buttonOf( some.dialog(), 'Next' ), 'click' );
	check( '...the bar goes where the entry that is stepped to has no use for any of the buttons', strip.hidden === true );
	fire( buttonOf( some.dialog(), 'Next' ), 'click' );
	check( '...and is back with the entry that has: the bar follows the entry that is shown', strip.hidden === false && buttonOf( strip, 'Reply' ).hidden === false );

	const edited = setup( true, { danger : undefined } );

	edited.record.open( 'r01', {} );
	check( 'a record that is edited always has its bar: Save stands in it', byClass( edited.dialog(), 'nino-admin-actionbar' )[0].hidden !== true );
}

{
	// A record that is only read: what can be done with it at the right, nothing else; an action that does nothing for an entry has no button
	const s = setup( false, { actions : [ { label : 'Reply', kind : 'primary', hidden : row => row.key === 'r02', run : () => {} } ] } );

	s.record.open( 'r01', {} );
	const bar = byClass( s.dialog(), 'nino-admin-actionbar' )[0];
	check( 'the main button of a record that is read is what can be done with it: the destructive action first, that button last, and no state, no Close',
		bar.children.map( el => el.textContent ).join() === 'Delete,Reply' && hasClass( bar.children[1], 'nino-admin-btn-primary' ) && byClass( bar, 'nino-admin-actionbar-state' ).length === 0 );
	check( '...the destructive action is the first of the bar, and is shown', bar.children[0] === buttonOf( bar, 'Delete' ) && bar.children[1].hidden === false );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( '...and an entry that the action does nothing for has no button for it', buttonOf( bar, 'Reply' ).hidden === true );

	const t = setup( false, { actions : [] } );
	t.record.open( 'r01', {} );
	check( 'a record that is read and has nothing to be done with it has the destructive action in its bar and no main button', byClass( byClass( t.dialog(), 'nino-admin-actionbar' )[0], 'nino-admin-btn-primary' ).length === 0 );
}

{
	// The history: no entry left over after Back, Forward and the cross
	const s = setup( true );
	const entries = s.h.entries.length;

	s.record.open( 'r03', {} );
	s.h.back();
	s.h.router.arrive();
	s.record.follow();
	s.h.forward();
	s.h.router.arrive();
	check( 'Forward opens the record again, as the address says', s.record.follow() === true && s.dialog() !== null );
	check( '...and the entry is still the record\'s own, as it was before: marked, whatever way it came back', s.h.router.marked() === 'submissions' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross then takes the entry off the history, as the first time, and writes nothing over it: no two entries of the directory in a row', s.h.went.join() === '-1' && s.h.entries.length === entries + 1 && s.h.entries[s.h.entries.length - 1] !== '#submissions' );
	s.h.back();
	s.h.router.arrive();
	check( '...Back after that is a step to a different address, and the index of the router is the entry the browser is on', s.record.follow() === true && s.h.router.position() === s.h.index() && s.h.hash() === '#submissions' );

	// An entry that stepping went through is the same entry
	const t = setup( true );
	t.record.open( 'r03', {} );
	fire( buttonOf( t.dialog(), 'Next' ), 'click' );
	check( 'the mark stays on the entry when the address is written over by a step', t.h.router.marked() === 'submissions' && t.h.hash() === '#submissions/submissions/r04' );
	const mine = setup( true );
	mine.h.box.location.hash = '#submissions/submissions/r07';
	mine.record.follow();
	check( 'an entry that a record did not make - an address typed - has no mark, and the cross writes over it', mine.h.router.marked() === '' && ( fire( buttonOf( mine.dialog(), 'Close' ), 'click' ), mine.h.went.length === 0 && mine.h.hash() === '#submissions' ) );
}

{
	// An address that leads away
	const s = setup( false );

	s.record.open( 'r03', {} );
	s.h.box.location.hash = '#logs';
	s.h.hashchange();
	check( 'a record that holds nothing unsaved is closed when the address goes to another panel: it stands over no other', s.dialog() === null && s.record.isOpen() === false && s.h.hash() === '#logs' && s.h.went.length === 0 );

	const t = setup( true );
	t.record.open( 'r03', {} );
	typeInto( t.dialog(), 'Changed' );
	t.h.box.location.hash = '#logs';
	t.h.hashchange();
	check( 'one that does is left to the question of the shell: it stays until that is answered', t.dialog() !== null );
	check( '...and the panel, told that the address is not its own, asks nothing a second time', t.record.follow() === false && t.h.dialogs.filter( d => d.open ).length === 1 );

	const u = setup( true );
	u.record.open( 'r03', {} );
	typeInto( u.dialog(), 'Changed' );
	u.h.box.location.hash = '#logs';
	u.h.hashchange();
	u.h.dirty.guard( [ 'submissions' ], function() {}, function() {} );
	fire( tag( u.dialog(), 'button' )[2], 'click' );
	check( 'a Save that the shell asked for because the panel is left takes the record away with it', u.calls.save.length === 1 && u.record.isOpen() === false );
}

{
	// An entry with no address of its own
	const s = setup( true, { addressOf : row => row.key === 'r05' ? null : row.key } );
	const before = s.h.entries.length;

	s.record.open( 'r05', {} );
	check( 'an entry that has no address opens, and the address stays the directory\'s - no entry is added to the history', s.dialog() !== null && titleOf( s.dialog() ) === 'Item 5' && s.h.hash() === '#submissions' && s.h.entries.length === before );
	s.record.close();
	check( '...and closes without a step through the history', s.dialog() === null && s.h.went.length === 0 );

	s.h.box.location.hash = '#submissions/submissions/r05';
	check( 'an address cannot name it: the panel is told that the entry is not there', s.record.follow() === true && s.calls.missing.join() === 'r05' && s.dialog() === null );

	const t = setup( true, { addressOf : row => row.key === 'r05' ? null : row.key } );
	t.record.open( 'r04', {} );
	fire( buttonOf( t.dialog(), 'Next' ), 'click' );
	check( 'stepping to such an entry writes the address of the directory over that of the entry before', titleOf( t.dialog() ) === 'Item 5' && t.h.hash() === '#submissions' );
	fire( buttonOf( t.dialog(), 'Next' ), 'click' );
	check( '...and on to one that has an address writes that', t.h.hash() === '#submissions/submissions/r06' );
}

{
	// Where the focus stands when the next entry is shown
	const s = setup( true );

	s.record.open( 'r03', {} );
	const input = tag( s.dialog(), 'input' )[0];
	input.focus();
	fire( s.dialog(), 'keydown', { key : 'ArrowRight', altKey : true, shiftKey : true } );
	check( 'a step by the keyboard keeps the focus at the same place - the first field - of the next entry', titleOf( s.dialog() ) === 'Item 4' && tag( s.dialog(), 'input' )[0].focused === true );

	const r = setup( true, { body : function( row ) {
		const wrap = element('div');
		if( row.key !== 'r04' )
			wrap.appendChild( s.h.ui.textField( { label : 'Name', value : row.name, key : 'name' } ) );
		return wrap;
	} } );
	r.record.open( 'r03', {} );
	tag( r.dialog(), 'input' )[0].focus();
	fire( r.dialog(), 'keydown', { key : 'ArrowRight', altKey : true, shiftKey : true } );
	check( 'where the next entry has nothing at that place the focus is on the head of the record', titleOf( r.dialog() ) === 'Item 4' && byClass( r.dialog(), 'nino-admin-dialog-title' )[0].focused === true );

	check( 'the steps name their key in the tooltip - in the words of the interface language, from the fills - as well as in aria-keyshortcuts', buttonOf( s.dialog(), 'Next' ).title.indexOf( '/_admin/common/record/next-key' ) !== -1 && buttonOf( s.dialog(), 'Previous' ).title.indexOf( '/_admin/common/record/prev-key' ) !== -1 );
}

{
	// The question about unsaved input stands on a record and on nothing else
	const s = setup( false );
	let cancelled = 0;
	let proceeded = 0;

	s.h.dirty.register( 'other', { isDirty : () => true, save : done => done( true ), discard : () => {} } );
	s.h.ui.confirm( 'destructive', { title : 'Other', message : 'Other?', yes : 'Yes', no : 'No', onChoose : () => {} } );
	s.h.dirty.guard( [ 'other' ], () => { proceeded++ }, () => { cancelled++ } );
	check( 'over a dialog that is no record the question is asked as it was without the record: it is refused, nothing opens on top and the move is not made',
		s.h.dialogs.filter( d => d.open ).length === 1 && cancelled === 1 && proceeded === 0 );
}

// --- Round 3 --------------------------------------------------------------------------------

{
	// Back closes the top layer first: a question that stands on the record goes, the record stays, and the step is taken back
	const h = adminPage();
	const mount = element('div');
	const rows = ROWS.slice();

	h.page.appendChild( mount );
	h.show('submissions');
	h.router.start();
	h.router.set( 'submissions', [] );

	const directory = h.ui.directory( { mount : mount, columns : COLUMNS, rowKey : 'key', labels : { search : 'Search', empty : 'none', noMatch : 'no match' } } );
	directory.setRows( rows );

	const answers = [];
	const record = h.ui.record( {
		screen : 'submissions', readOnly : true, directory : directory, keyOf : row => row.key, find : key => rows.find( row => row.key === key ) ?? null, title : row => row.name, body : row => h.ui.readLine( { label : 'Name', value : row.name } ),
		missing : () => {},
		danger : { label : 'Delete', run : function( row, opener, finished ) {
			h.ui.confirm( 'destructive', { title : 'Delete', message : 'Sure?', yes : 'Delete', no : 'Cancel', nested : true, opener : opener, onChoose : ok => { answers.push( ok ); finished( ok === true ? true : null ) } } );
		} },
	} );

	record.open( 'r03', {} );
	fire( tag( byClass( h.dialogs.filter( d => d.open ).pop(), 'nino-admin-actionbar' )[0], 'button' )[0], 'click' );
	const both = h.dialogs.filter( d => d.open ).length;

	h.back();
	h.router.arrive();
	const answered = record.follow();

	check( 'a question stands on the record: two dialogs are open', both === 2 );
	check( 'Back closes the question first and answers it "no"; the record stays - there is never a question without its record', answered === true && h.dialogs.filter( d => d.open ).length === 1 && record.isOpen() === true && answers.join() === 'false' );
	check( '...and the step through the history is taken back, so that the address is the record\'s again', h.went[h.went.length - 1] === 1 );

	// Where the address leads to another panel with the question open, both go
	fire( tag( byClass( h.dialogs.filter( d => d.open ).pop(), 'nino-admin-actionbar' )[0], 'button' )[0], 'click' );
	h.box.location.hash = '#logs';
	h.hashchange();
	check( 'an address that leads to another panel takes the question and the record with it', h.dialogs.filter( d => d.open ).length === 0 && record.isOpen() === false );
}

{
	// The question about input stands on a record that has nothing else on it, and on nothing else: not on a record with a further dialog over it
	const s = setup( true );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Changed' );
	s.h.ui.confirm( 'destructive', { title : 'Other', message : 'Other?', yes : 'Yes', no : 'No', nested : true, onChoose : () => {} } );
	let cancelled = 0;
	s.h.dirty.guard( [ 'submissions' ], () => {}, () => { cancelled++ } );
	check( 'with a further dialog over the record the question is refused as it is without the record, and the move is not made', s.h.dialogs.filter( d => d.open ).length === 2 && cancelled === 1 );
}

{
	// An entry that was taken away, and Forward: not found - and no entry of the directory twice, no mark left over
	const s = setup( false );
	const entries = s.h.entries.length;

	s.record.open( 'r03', {} );
	fire( buttonOf( s.dialog(), 'Delete' ), 'click' );
	check( 'the deletion takes the entry of the history off again, as the cross does', s.dialog() === null && s.h.went.join() === '-1' );
	s.h.back();
	s.h.router.arrive();
	s.record.follow();
	s.h.forward();
	s.h.router.arrive();
	const answered = s.record.follow();
	check( 'Forward to the address of the entry that is gone says it is not there', answered === true && s.calls.missing.join() === 'r03' && s.dialog() === null );
	check( '...and takes that entry off the history as well (the step is asked of the history), so that the directory is not in the history twice and Back does something', s.h.went.join() === '-1,-1' && s.h.entries.length === entries + 1 );
	s.h.back();
	s.h.router.arrive();
	check( '...the step that comes of it is the record\'s own, and the address is the directory\'s', s.record.follow() === true && s.h.hash() === '#submissions' && s.h.router.marked() === '' );
}

{
	// The edges of the mark
	// R1: an entry that another panel marked is not a record's of this one
	const s = setup( false );
	s.record.open( 'r03', {} );
	s.h.router.mark( 'other' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross takes off an entry that it made - not one that is marked as another panel\'s: that is written over', s.h.went.length === 0 && s.h.hash() === '#submissions' );

	// R5: a mark only where the record made the entry
	const t = setup( false );
	t.h.box.location.hash = '#submissions/submissions/r03';
	t.record.open( 'r03', {} );
	check( 'where the address was the entry\'s already no entry is made, and none is marked', t.h.router.marked() === '' );
	fire( buttonOf( t.dialog(), 'Close' ), 'click' );
	check( '...so the cross writes the directory\'s address over it', t.h.went.length === 0 && t.h.hash() === '#submissions' );

	// R3: the step that the cross asked for is waited for, but not for ever - the timer ends it, and a record that is opened ends it too
	const u = setup( false );
	u.record.open( 'r03', {} );
	fire( buttonOf( u.dialog(), 'Close' ), 'click' );
	u.h.box.location.hash = '#submissions';
	u.h.runTimers();
	check( 'a step back that never comes does not keep the next address of the panel from being read', u.record.follow() === false );

	const v = setup( false );
	v.record.open( 'r03', {} );
	fire( buttonOf( v.dialog(), 'Close' ), 'click' );
	v.record.open( 'r04', {} );
	v.h.box.location.hash = '#submissions';
	check( 'a record that is opened ends the wait: Back then closes it, and is not taken for the step of the cross', v.record.follow() === true && v.dialog() === null );

	// R11: the wait is for an address that names no entry
	const w = setup( false );
	w.record.open( 'r03', {} );
	fire( buttonOf( w.dialog(), 'Close' ), 'click' );
	w.h.box.location.hash = '#submissions/submissions/r05';
	check( 'an address that names an entry is read as one, also while a step back is awaited', w.record.follow() === true && w.dialog() !== null && titleOf( w.dialog() ) === 'Item 5' );
}

// --- the buttons follow the entry after a save, and an action gives its button back to a dialog it opens ------------------

{
	// "off" in the name takes the actions away: Reply and Delete are for an entry that is on
	const on = row => row.name.indexOf('off') === -1;
	const asked = [];
	const s = setup( true, {
		danger : { label : 'Delete', hidden : row => on( row ) === false, run : () => {} },
		actions : [ { label : 'Reply', hidden : row => on( row ) === false, run : ( row, ctx ) => { asked.push( ctx.opener ); } } ],
	} );

	s.record.open( 'r03', {} );
	const d = s.dialog();
	const shown = () => [ 'Delete', 'Reply' ].filter( text => buttonOf( d, text ).hidden !== true ).join();

	check( 'an entry that is on has the buttons for it', shown() === 'Delete,Reply' );

	// The focus is on a button that the saved entry has no use for
	typeInto( d, 'Item 3 off' );
	buttonOf( d, 'Reply' ).focus();
	fire( buttonOf( d, 'Save' ), 'click' );
	check( 'after a save the buttons are asked of the entry as the save answered it: Delete and Reply are gone', shown() === '' && titleOf( d ) === 'Item 3 off' );
	check( '...and the focus of the button that went goes to the main button of the bar', buttonOf( d, 'Save' ).focused === true );

	typeInto( d, 'Item 3' );
	fire( buttonOf( d, 'Save' ), 'click' );
	check( '...and a save of an entry that is on again shows them', shown() === 'Delete,Reply' && titleOf( d ) === 'Item 3' );

	// The button of an action is its opener
	const reply = buttonOf( d, 'Reply' );
	fire( reply, 'click' );
	check( 'an action gets its own button as ctx.opener', asked.length === 1 && asked[0] === reply );

	s.h.ui.confirm( 'big', { title : 'Reply', message : 'Send?', yes : 'Send', no : 'Cancel', nested : true, opener : asked[0], onChoose : () => {} } );
	escape( s.dialog() );
	check( '...and a question it asks on the record gives the focus back to that button, the record stays open', s.dialog() === d && reply.focused === true );
}

{
	// A form over the record, and one after the other: the focus goes back to the place it came from
	const s = setup( true );
	s.record.open( 'r03', {} );
	const d = s.dialog();
	const field = tag( d, 'input' )[0];
	const save = buttonOf( d, 'Save' );
	const form = ( opener, extra ) => s.h.ui.formDialog( Object.assign( { title : 'Note', fields : [ { key : 'n', label : 'Note', value : 'x' } ], submit : 'Add', cancel : 'Cancel', nested : true, opener : opener, onSubmit : ( values, ctl ) => ctl.close() }, extra ) );
	const sendIt = dialog => fire( tag( dialog, 'button' ).filter( b => b.textContent === 'Add' )[0], 'click' );

	field.focus();
	check( 'a form opens over a record', form( field ) !== false && s.h.dialogs.filter( x => x.open === true ).length === 2 );
	sendIt( s.dialog() );
	check( '...and when it is sent the record is still open, and the focus is back in its field', s.dialog() === d && field.focused === true );

	save.focus();
	const log = [];
	form( save, { onClose : v => { log.push( v ); form( field, { onClose : w => log.push( 'second:'+ w ) } ) } } );
	sendIt( s.dialog() );
	check( 'a form asked for in the onClose of another is opened over the record', log.join() === 'submit' && s.dialog() !== d && s.h.dialogs.filter( x => x.open === true ).length === 2 );
	escape( s.dialog() );
	check( '...and when that one is closed the focus is back in the field it was asked for with', s.dialog() === d && field.focused === true && log.join() === 'submit,second:cancel' );
}


// --- the state badge of the bar: nothing until something is typed, "Saved" only after a save ------------------------------

{
	const s = setup( true );
	s.record.open( 'r03', {} );
	const d = s.dialog();
	const badge = () => byClass( d, 'nino-admin-actionbar-state' )[0];

	check( 'an entry that was just opened says nothing of its state: no "Saved" for what was not saved', badge().hidden === true && badge().textContent === '' );

	typeInto( d, 'Item 3 edited' );
	s.h.dirty.refresh();
	check( '...the first input says it is changed', badge().hidden === false && badge().dataset.state === 'warn' );

	fire( buttonOf( d, 'Save' ), 'click' );
	check( '...and only a save that went well says it is saved', badge().hidden === false && badge().dataset.state === 'ok' );

	fire( buttonOf( d, 'Next' ), 'click' );
	check( '...a step to the next entry is neutral again', badge().hidden === true && badge().textContent === '' );

}


// --- a directory that lies under a part of its screen: the parts before the entry --------------------------------------

{
	const folder = { key : 'folder/one' };
	const s = setup( true, { prefix : () => [ folder.key ] } );

	s.h.router.set( 'submissions', [ folder.key ] );
	s.record.open( 'r03', {} );
	check( 'a record under a folder writes the folder as ONE part - whatever it holds - and the entry behind it', s.h.hash() === '#submissions/submissions/folder%2Fone/r03' );

	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( '...stepping writes over the entry and keeps the folder', s.h.hash() === '#submissions/submissions/folder%2Fone/r04' && s.h.router.current().parts.join('|') === 'folder/one|r04' );

	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...closed, the address is the folder\'s and no more', s.dialog() === null && s.h.went.join() === '-1' );

	const t = setup( true, { prefix : () => [ folder.key ] } );
	t.h.box.location.hash = '#submissions/submissions/folder%2Fone/r05';
	check( 'an address that names the entry behind the folder opens it', t.record.follow() === true && t.dialog() !== null && titleOf( t.dialog() ) === 'Item 5' );

	t.h.box.location.hash = '#submissions/submissions/folder%2Fone';
	check( '...one that names the folder alone is the directory: the record closes', t.record.follow() === true && t.dialog() === null );

	t.h.box.location.hash = '#submissions/submissions/folder%2Fone/r06';
	t.record.follow();
	t.h.box.location.hash = '#submissions/submissions/other%20folder/r06';
	t.h.hashchange();
	check( '...and an address of another folder is not its own: the record closes, and the panel draws that folder', t.dialog() === null && t.record.follow() === false );

	// A panel that leads views of its own in the tab - a folder view, `@folder/<id>` - and gives no prefix: its address is not the record's to write over
	const u = setup( true );
	u.h.box.location.hash = '#submissions/submissions/@folder/room1';
	check( 'a record without a prefix reads the address from the first part: two parts name no entry, and the address the panel leads is left as it is', u.record.follow() === false && u.dialog() === null && u.h.hash() === '#submissions/submissions/@folder/room1' );
	u.h.box.location.hash = '#submissions/submissions/r03/extra';
	check( '...a part too many as well', u.record.follow() === false && u.dialog() === null && u.h.hash() === '#submissions/submissions/r03/extra' );
	u.h.box.location.hash = '#submissions/submissions/r99';
	u.record.follow();
	check( '...and an entry that is not there is told to the panel; the address is the directory\'s', u.calls.missing.join() === 'r99' && u.h.hash() === '#submissions' );
}


// --- the prefix: a word and a key are not the same part, and a record opened by a typed address closes to the folder ------------------------

{
	const folder = 'folder/one';
	const s = setup( true, { prefix : [ folder ] } );

	s.h.box.location.hash = '#submissions/submissions/folder%2Fone/r04';
	s.record.follow();
	check( 'a record that an address opened under a folder has no entry of its own, and is closed by writing the address of that folder - not the address of the screen', s.dialog() !== null && s.h.router.marked() === '' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...the address stays the folder\'s: the prefix is not lost by closing', s.h.hash() === '#submissions/submissions/folder%2Fone' && s.h.went.length === 0 );

	// A prefix that is a key: written as the word it looks like is another address
	const k = setup( true, { prefix : [ '@new' ] } );
	k.h.box.location.hash = '#submissions/submissions/@new/r03';
	check( 'a part of the prefix that is a key does not match the word that is written the same - the record is not opened by it', k.record.follow() === false && k.dialog() === null );
	k.h.box.location.hash = '#submissions/submissions/%40new/r03';
	check( '...and matches the key', k.record.follow() === true && k.dialog() !== null );

	// A prefix that is a word does not match the key that is written the same
	const m = setup( true, { prefix : [ { word : '@new' } ] } );
	m.h.box.location.hash = '#submissions/submissions/%40new/r03';
	check( 'a part of the prefix that is a word does not match the key that is written the same', m.record.follow() === false && m.dialog() === null );
	m.h.box.location.hash = '#submissions/submissions/@new/r03';
	check( '...and matches the word', m.record.follow() === true && m.dialog() !== null );
}


// --- an action that takes something of the entry away and not the entry: the record stays ----------------------------------------------

{
	let gone = false;
	const s = setup( true, { danger : { label : 'Remove picture', stay : true, hidden : row => row.thumb === '', run : ( row, opener, finished ) => {
		gone = true;
		s.rows()[s.rows().indexOf( row )] = Object.assign( {}, row, { thumb : '', name : 'Item without picture' } );
		s.directory.update( s.rows(), row.key );
		finished( true );
	} } } );

	s.record.open( 'r03', {} );
	const d = s.dialog();
	fire( buttonOf( d, 'Remove picture' ), 'click' );
	check( 'an action that says it stays leaves the record open after it went, drawn as the entry is now: its title is the new one, and the button of an entry that has nothing to take away is not shown',
		gone === true && s.dialog() === d && titleOf( d ) === 'Item without picture' && buttonOf( d, 'Remove picture' ).hidden === true && s.record.isOpen() === true );
	check( '...the address is the entry\'s still, the directory has the row, fresh, and nothing is asked about unsaved input', s.h.hash() === '#submissions/submissions/r03' && rowEl( s, 'r03' ).classList.contains('is-fresh') === true && s.h.dirty.isDirty( [ 'submissions' ] ) === false );
}


// --- a save that wrote part of the entry says the entry as it is --------------------------------------------------------------------------

{
	const s = setup( true, { danger : { label : 'Delete', hidden : row => row.name.indexOf('half') === -1, run : () => {} } } );

	s.calls.answer = ( finished, row ) => {
		const half = Object.assign( {}, row, { name : 'half written' } );
		s.rows()[s.rows().indexOf( row )] = half;
		finished( false, { error : 'The rest failed.', row : half } );
	};
	s.record.open( 'r03', {} );
	check( 'before: the entry has no button to delete', buttonOf( s.dialog(), 'Delete' ).hidden === true );
	typeInto( s.dialog(), 'typed' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'a save that failed after it wrote part of the entry says it: the line of the bar says why, and the record takes the row the panel gave - its title, and the buttons that fit it',
		byClass( s.dialog(), 'nino-admin-status' )[0].textContent === 'The rest failed.' && titleOf( s.dialog() ) === 'half written' && buttonOf( s.dialog(), 'Delete' ).hidden === false );
	check( '...and what was typed stays, as unsaved input', tag( s.dialog(), 'input' )[0].value === 'typed' && s.h.dirty.isDirty( [ 'submissions' ] ) === true );
}


// --- an address that was typed with a part that is none is written over by the true one ---------------------------------

{
	const s = setup( true, { prefix : [] } );

	s.h.box.location.hash = '#submissions/submissions/ab%zz';
	check( 'a part that cannot be decoded ends the parts: the address is the directory\'s, and the bar says so instead of what was typed', s.record.follow() === false && s.h.hash() === '#submissions' );

	s.h.box.location.hash = '#submissions/submissions/r03/extra';
	check( '...as is one part too many', s.record.follow() === false && s.h.hash() === '#submissions' );

	s.h.box.location.hash = '#submissions/submissions/r03/%zz';
	check( '...and the entry that stood before the part that is none is opened, under its own address', s.record.follow() === true && s.dialog() !== null && titleOf( s.dialog() ) === 'Item 3' && s.h.hash() === '#submissions/submissions/r03' );

	const entries = s.h.entries.length;
	s.record.follow();
	check( 'an address that is true is written over by nothing', s.h.hash() === '#submissions/submissions/r03' && s.h.entries.length === entries );
}


// --- what takes away has one place --------------------------------------------------------------------------------------

{
	let refused = null;

	try {
		setup( true, { actions : [ { label : 'Archive', kind : 'danger', run : () => {} } ] } ).record.open( 'r01', {} );
	}
	catch( error ) {
		refused = error;
	}

	check( 'a second action in the colour of danger is refused: what takes an entry away is `danger`, at the left', refused !== null && refused.name === 'TypeError' );

	const ok = setup( true, { actions : [ { label : 'Archive', kind : 'secondary', run : () => {} } ] } );
	ok.record.open( 'r01', {} );
	check( '...and a normal action stands beside them', buttonOf( ok.dialog(), 'Archive' ) !== undefined && hasClass( buttonOf( ok.dialog(), 'Archive' ), 'nino-admin-btn-secondary' ) );
}


// --- a choice that is taken back is no unsaved input --------------------------------------------------------------------

{
	let ctx = null;
	const s = setup( true, { body : function( row, c ) { ctx = c; return element('div') } } );

	s.record.open( 'r03', {} );
	ctx.touch();
	check( 'something chosen that no field holds - a file - is unsaved input', s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	ctx.touch( false );
	check( '...and is none again when it is taken back', s.h.dirty.isDirty( [ 'submissions' ] ) === false );
}


// --- an entry that is being made: `create` -------------------------------------------------------------------------------------------

const MAKER_LABELS = { position : '%s of %s', close : 'Close', prev : 'Previous', next : 'Next', save : 'Save', saveNext : 'Save and continue', closeButton : 'Close', deleted : 'Deleted.', saved : 'Saved.', createTitle : 'New thing', createSave : 'Create thing', created : 'Created.' };

/**
 *	A record that can make an entry: its form has the key as a field of its own while it is made (the first), the blank row is asked each time, and a save that makes
 *	puts the row in the directory before it says so. `made` logs what body() and save() were given
 */
function maker( extra, create ) {

	const made = { blanks : 0, bodies : [], saves : [] };
	const s = setup( true, Object.assign( {
		create : Object.assign( { blank : () => { made.blanks++; return { key : '', name : '' } } }, create ?? {} ),
		labels : MAKER_LABELS,
		body : function( row, ctx ) {
			made.bodies.push( { row : row, creating : ctx.creating, key : ctx.key } );
			const wrap = element('div');
			if( ctx.creating === true )
				wrap.appendChild( s.h.ui.textField( { label : 'Key', value : row.key, key : 'key' } ) );
			wrap.appendChild( s.h.ui.textField( { label : 'Name', value : row.name, key : 'name' } ) );
			return wrap;
		},
	}, extra ?? {} ) );

	s.made = made;
	s.opener = element('button');
	s.h.page.appendChild( s.opener );

	// What a save of the form does: the panel puts the new row in its directory and says it
	s.calls.answer = function( finished, row, ctx ) {

		const inputs = tag( ctx.form, 'input' );

		made.saves.push( { creating : ctx.creating, row : row, key : ctx.key, values : inputs.map( el => el.value ) } );

		if( ctx.creating !== true ) {
			const renamed = Object.assign( {}, row, { name : inputs[0].value } );
			s.rows().splice( s.rows().indexOf( row ), 1, renamed );
			s.directory.update( s.rows(), row.key );
			finished( true, { row : renamed } );
			return;
		}

		const row2 = { key : inputs[0].value, name : inputs[1].value, group : 'a', thumb : '/images/new.jpg' };

		s.rows().push( row2 );
		s.directory.setRows( s.rows() );
		finished( true, { row : row2 } );
	};

	return s;
}

/** Type into the n-th field of the record that is open */
function typeAt( dialog, at, value ) { const input = tag( dialog, 'input' )[at]; input.value = value; fire( input, 'input' ); fire( input, 'change' ) }

const toastsOf = h => byClass( h.body, 'nino-admin-toast-text' ).map( el => el.textContent );

{
	// Without `create` nothing is different: the handle has no call to make an entry, and the address of the word is no entry
	const s = setup( true );

	check( 'a record that was not given create has no create() and no creating() - a call is a TypeError of the language', s.record.create === undefined && s.record.creating === undefined );
	s.h.box.location.hash = '#submissions/submissions/@new';
	check( '...the address of the word is read as it always was: an entry that is not there, told to the panel, the address the directory\'s', s.record.follow() === true && s.dialog() === null && s.calls.missing.join() === '@new' && s.h.hash() === '#submissions' );

	// create without what a form needs is a mistake of the caller
	const refused = [ { create : { blank : () => ( {} ) }, labels : { createSave : 'x' } }, { create : { blank : () => ( {} ) }, labels : { createTitle : 'x' } }, { create : {}, labels : MAKER_LABELS }, { create : { blank : () => ( {} ) }, labels : MAKER_LABELS, readOnly : true } ].map( extra => {
		try { setup( true, extra ); return null } catch( error ) { return error }
	} );
	check( 'a record with create and no createTitle, no createSave, no blank() or no way to save is a mistake of the caller: a TypeError when it is made', refused.every( error => error !== null && error.name === 'TypeError' ) );
}

{
	const entryBadge = ( () => { const e = maker( { prefix : [] } ); e.record.open( 'r03', {} ); return byClass( e.dialog(), 'nino-admin-actionbar-state' )[0] } )();
	const s = maker( { prefix : [] } );
	const before = s.h.entries.length;

	check( 'a record with create has create() and creating(), and no form is open before', typeof s.record.create === 'function' && s.record.creating() === false && s.dialog() === null );
	s.record.create( { opener : s.opener } );
	const d = s.dialog();

	check( 'create() opens one dialog, the large dialog of a record', d !== null && s.h.dialogs.filter( x => x.open ).length === 1 && hasClass( d, 'nino-admin-dialog--large' ) && hasClass( d, 'nino-admin-record' ) );
	check( '...its title is the one of the caller and it has no identifier under it', titleOf( d ) === 'New thing' && byClass( d, 'nino-admin-dialog-subtitle' ).every( el => el.hidden === true && el.textContent === '' ) );
	check( '...no steps and no place: the steps are not shown and the count says nothing', buttonOf( d, 'Previous' ).hidden === true && buttonOf( d, 'Next' ).hidden === true && countOf( d ) === '' );
	const bar = byClass( d, 'nino-admin-actionbar' )[0];
	const shown = bar.children.filter( el => el.tagName === 'BUTTON' && el.hidden !== true ).map( el => el.textContent );
	check( '...no destructive action and no "Save and continue" in its bar: the one main button, in the words of the caller', shown.join() === 'Create thing' && hasClass( bar.children[bar.children.length - 1], 'nino-admin-btn-primary' ) );
	check( '...the badge says what an entry that was just opened says', byClass( d, 'nino-admin-actionbar-state' )[0].dataset.state === entryBadge.dataset.state && byClass( d, 'nino-admin-actionbar-state' )[0].dataset.fresh === entryBadge.dataset.fresh && entryBadge.dataset.state !== undefined );
	check( 'the blank row is asked for when the form opens, and body() is given it and says that an entry is being made', s.made.blanks === 1 && s.made.bodies.length === 1 && s.made.bodies[0].creating === true && s.made.bodies[0].key === null && s.made.bodies[0].row.name === '' );
	check( '...the focus is in the first field', tag( d, 'input' )[0].focused === true && tag( d, 'input' ).length === 2 );
	check( 'the record says it: creating() is true, isOpen() is true and there is no key', s.record.creating() === true && s.record.isOpen() === true && s.record.key() === null );
	check( 'the address is the word, written by the router, and it is one entry more of the history, marked as the record\'s own', s.h.hash() === '#submissions/submissions/@new' && s.h.entries.length === before + 1 && s.h.router.marked() === 'submissions' && s.h.router.current().parts.words[0] === true );
}

{
	const s = maker( { prefix : [ 'folder' ] } );

	s.h.router.set( 'submissions', [ 'folder' ] );
	s.record.create( { opener : s.opener } );
	check( 'under a prefix the address is the prefix and then the word', s.h.hash() === '#submissions/submissions/folder/@new' );

	const f = maker( { prefix : [ 'folder' ] } );
	f.h.box.location.hash = '#submissions/submissions/folder/@new';
	check( 'an address that names the word behind the prefix opens the form, and closing writes the prefix', f.record.follow() === true && f.record.creating() === true && ( fire( buttonOf( f.dialog(), 'Close' ), 'click' ), f.h.hash() === '#submissions/submissions/folder' ) );
	f.h.box.location.hash = '#submissions/submissions/@new';
	check( '...and one that does not begin with the prefix is not the form', f.record.follow() === false && f.dialog() === null );

	const t = maker( { prefix : [] }, { word : 'draft' } );
	t.record.create( { opener : t.opener } );
	check( 'the word of the address is the caller\'s where it says one', t.h.hash() === '#submissions/submissions/@draft' );
}

{
	// Closing with nothing typed
	const s = maker( { prefix : [] } );

	s.record.create( { opener : s.opener } );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross with nothing typed closes the form and takes the one entry of the history it made back - by the history itself', s.dialog() === null && s.record.isOpen() === false && s.record.creating() === false && s.h.went.join() === '-1' );
	check( '...the focus goes to the button that opened it', s.opener.focused === true );

	s.h.back();
	s.h.router.arrive();
	check( '...and the address is the directory\'s', s.h.hash() === '#submissions' && s.record.follow() === true && s.dialog() === null );

	const t = maker( { prefix : [] } );
	t.record.create( { opener : t.opener } );
	escape( t.dialog() );
	check( 'Escape does the same', t.dialog() === null && t.h.went.join() === '-1' && t.opener.focused === true );

	// Back
	const u = maker( { prefix : [] } );
	u.record.create( { opener : u.opener } );
	u.h.back();
	u.h.router.arrive();
	const entries = u.h.entries.length;
	check( 'Back closes the form that holds no input, and writes nothing', u.record.follow() === true && u.dialog() === null && u.h.went.length === 0 && u.h.entries.length === entries && u.h.hash() === '#submissions' );
	u.h.forward();
	u.h.router.arrive();
	check( '...and Forward opens it again, as the address says', u.record.follow() === true && u.dialog() !== null && titleOf( u.dialog() ) === 'New thing' && u.record.creating() === true );
}

{
	// An address opens the form: a reload, a typed address, a link
	const s = maker( { prefix : [] } );

	s.h.box.location.hash = '#submissions/submissions/@new';
	const entries = s.h.entries.length;

	check( 'an address that names the word opens the form, and adds no entry of the history', s.record.follow() === true && s.dialog() !== null && titleOf( s.dialog() ) === 'New thing' && s.record.creating() === true && s.h.entries.length === entries && s.h.router.marked() === '' );
	check( '...it is open once: the address that still names it does nothing', ( s.record.follow(), s.h.dialogs.filter( x => x.open ).length === 1 ) && s.made.blanks === 1 );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...closed, it writes the directory\'s address over its own and takes no step through the history', s.dialog() === null && s.h.hash() === '#submissions' && s.h.went.length === 0 && s.h.entries.length === entries );
	check( '...and the focus goes to the search, there being no button and no row', tag( s.mount, 'input' ).find( el => el.type === 'search' ).focused === true );

	// A key that is written the same is an entry
	const t = maker( { prefix : [] } );
	t.rows().push( { key : '@new', name : 'At new', group : 'a', thumb : '' } );
	t.directory.setRows( t.rows() );
	t.h.box.location.hash = '#submissions/submissions/%40new';
	check( 'an entry whose key is @new is the part %40new: it opens the entry, not the form', t.record.follow() === true && titleOf( t.dialog() ) === 'At new' && t.record.creating() === false && t.record.key() === '@new' );
	t.record.close();
	t.record.open( '@new', {} );
	check( '...and is written as %40new', t.h.hash() === '#submissions/submissions/%40new' );
}

{
	// Unsaved input
	const s = maker( { prefix : [] } );

	s.record.create( { opener : s.opener } );
	check( 'a form that holds nothing typed is no unsaved input', s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	typeAt( s.dialog(), 0, 'k1' );
	check( '...and one that was typed in is: the entry of the registry serves the form', s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross asks first: Discard, Cancel and Save', s.h.dialogs.filter( d => d.open ).length === 2 && tag( s.dialog(), 'button' ).map( b => b.textContent ).join() === '/_admin/common/label/discard,/_admin/common/label/cancel,/_admin/common/label/save' );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	check( 'Cancel keeps the form, what was typed and the address', s.first().open === true && tag( s.first(), 'input' )[0].value === 'k1' && s.h.hash() === '#submissions/submissions/@new' && s.h.went.length === 0 && s.record.creating() === true );

	fire( buttonOf( s.first(), 'Close' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'Discard closes the form, with the history entry taken back and the focus on the opener', s.dialog() === null && s.made.saves.length === 0 && s.h.went.join() === '-1' && s.opener.focused === true && s.rows().length === 60 );

	// Save, as the answer
	const t = maker( { prefix : [] } );
	t.record.create( { opener : t.opener } );
	typeAt( t.dialog(), 0, 'k2' );
	typeAt( t.dialog(), 1, 'Made' );
	fire( buttonOf( t.dialog(), 'Close' ), 'click' );
	fire( tag( t.dialog(), 'button' )[2], 'click' );
	check( 'Save of the question runs the save that makes, and then leaves as for an entry: the form is closed', t.made.saves.length === 1 && t.made.saves[0].creating === true && t.dialog() === null && t.rows().length === 61 );
	check( '...and the focus is on the new row', rowEl( t, 'k2' ) !== undefined && rowEl( t, 'k2' ).focused === true && t.h.went.join() === '-1' );

	// Back with input
	const u = maker( { prefix : [] } );
	u.record.create( { opener : u.opener } );
	typeAt( u.dialog(), 0, 'x' );
	u.h.back();
	u.h.router.arrive();
	check( 'Back asks when the form holds input', u.record.follow() === true && u.first().open === true && u.h.dialogs.filter( d => d.open ).length === 2 );
	fire( tag( u.dialog(), 'button' )[1], 'click' );
	check( '...Cancel keeps the form and takes the step through the history back', u.first().open === true && u.h.went.join() === '1' && tag( u.first(), 'input' )[0].value === 'x' );

	// open() while it holds input
	const v = maker( { prefix : [] } );
	v.record.create( { opener : v.opener } );
	typeAt( v.dialog(), 0, 'y' );
	v.record.open( 'r03', {} );
	check( 'open() of an entry while the form holds input asks first, and shows nothing yet', v.h.dialogs.filter( d => d.open ).length === 2 && v.record.creating() === true );
	fire( tag( v.dialog(), 'button' )[1], 'click' );
	check( '...Cancel leaves the form as it is', v.record.creating() === true && tag( v.first(), 'input' )[0].value === 'y' && v.h.hash() === '#submissions/submissions/@new' );
	v.record.open( 'r03', {} );
	fire( tag( v.dialog(), 'button' )[0], 'click' );
	check( '...Discard shows the entry, with the title, the steps and the address of an entry, in the dialog that was open', titleOf( v.first() ) === 'Item 3' && v.record.creating() === false && v.record.key() === 'r03' && v.h.hash() === '#submissions/submissions/r03' && v.h.dialogs.filter( d => d.open ).length === 1 && countOf( v.first() ) === '3 of 60' );
	check( '...with the buttons of an entry', buttonOf( v.first(), 'Delete' ).hidden !== true && buttonOf( v.first(), 'Save and continue' ).hidden !== true && buttonOf( v.first(), 'Save' ) !== undefined && buttonOf( v.first(), 'Create thing' ) === undefined );

	// create() while an entry holds input
	const w = maker( { prefix : [] } );
	w.record.open( 'r03', {} );
	typeAt( w.dialog(), 0, 'z' );
	w.record.create( { opener : w.opener } );
	check( 'create() while an entry holds input asks first', w.h.dialogs.filter( d => d.open ).length === 2 && w.record.key() === 'r03' && w.record.creating() === false );
	fire( tag( w.dialog(), 'button' )[0], 'click' );
	check( '...Discard shows the form: its title, its bar, the word', titleOf( w.first() ) === 'New thing' && w.record.creating() === true && w.h.hash() === '#submissions/submissions/@new' && buttonOf( w.first(), 'Create thing' ) !== undefined && buttonOf( w.first(), 'Delete' ).hidden === true && buttonOf( w.first(), 'Save and continue' ).hidden === true );
	check( '...with no entry of the history added: the one of the entry stays', w.h.entries.length === 2 && countOf( w.first() ) === '' );

	// An entry with nothing typed goes to the form without a question
	const x = maker( { prefix : [] } );
	x.record.open( 'r03', {} );
	x.record.create( { opener : x.opener } );
	check( 'create() while an entry holds nothing is no question', x.h.dialogs.filter( d => d.open ).length === 1 && x.record.creating() === true );
}

{
	// A save that is refused
	const s = maker( { prefix : [] } );

	s.calls.answer = ( finished ) => finished( false, { error : 'The key is taken.' } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'dup' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'a save that makes and is refused stays: the line says why, the form is still the form of an entry that is being made', byClass( s.dialog(), 'nino-admin-status' )[0].textContent === 'The key is taken.' && s.record.creating() === true && titleOf( s.dialog() ) === 'New thing' && s.h.hash() === '#submissions/submissions/@new' && s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	check( '...and a row that the failed save said it wrote is no entry for the form', ( s.calls.answer = ( finished ) => finished( false, { error : 'Half.', row : { key : 'half', name : 'Half' } } ), fire( buttonOf( s.dialog(), 'Create thing' ), 'click' ), titleOf( s.dialog() ) === 'New thing' && s.record.creating() === true ) );
}

{
	// A save that makes
	const s = maker( { prefix : [], saveNext : true, danger : { label : 'Delete', hidden : row => row.key === 'hide', run : () => {} }, actions : [ { label : 'Reply', run : () => {}, hidden : row => row.key === 'hide' } ] } );

	s.record.create( { opener : s.opener } );
	const d = s.dialog();
	const entries = s.h.entries.length;
	const bodies = s.made.bodies.length;

	typeAt( d, 0, 'k9' );
	typeAt( d, 1, 'Nine' );
	fire( buttonOf( d, 'Create thing' ), 'click' );

	check( 'the save is given the form and says that an entry is being made', s.made.saves.length === 1 && s.made.saves[0].creating === true && s.made.saves[0].key === null && s.made.saves[0].row.name === '' && s.made.saves[0].values.join() === 'k9,Nine' );
	check( 'the record is the record of the entry: its key, creating() false, the same dialog', s.record.key() === 'k9' && s.record.creating() === false && s.dialog() === d && s.record.isOpen() === true );
	check( '...the address is the entry\'s, written over: no entry of the history is added', s.h.hash() === '#submissions/submissions/k9' && s.h.entries.length === entries && s.h.router.marked() === 'submissions' );
	check( '...the title and the identifier are the entry\'s', titleOf( d ) === 'Nine' && byClass( d, 'nino-admin-dialog-subtitle' )[0].textContent === '/things/k9' && byClass( d, 'nino-admin-dialog-subtitle' )[0].hidden !== true );
	check( '...the steps and the place are there', countOf( d ) === '61 of 61' && buttonOf( d, 'Previous' ).hidden === false && buttonOf( d, 'Previous' ).disabled === false );
	check( '...the destructive action, the further action and "Save and continue" are there, and the main button is Save', buttonOf( d, 'Delete' ).hidden === false && buttonOf( d, 'Reply' ).hidden === false && buttonOf( d, 'Save and continue' ).hidden === false && buttonOf( d, 'Save' ) !== undefined && buttonOf( d, 'Create thing' ) === undefined );
	check( '...the body is drawn anew for the entry: a form with the name only, creating false, and the key the entry\'s', s.made.bodies.length === bodies + 1 && s.made.bodies[bodies].creating === false && s.made.bodies[bodies].key === 'k9' && tag( d, 'input' ).length === 1 && tag( d, 'input' )[0].value === 'Nine' );
	check( '...the badge says saved, the toast says that it was made, and nothing is unsaved', byClass( d, 'nino-admin-actionbar-state' )[0].dataset.state === 'ok' && toastsOf( s.h ).join() === 'Created.' && s.h.dirty.isDirty( [ 'submissions' ] ) === false );

	fire( buttonOf( d, 'Close' ), 'click' );
	check( 'the cross takes the one entry of the history back, and the focus is on the new row', s.dialog() === null && s.h.went.join() === '-1' && rowEl( s, 'k9' ).focused === true );

	// An entry that is hidden by hidden( row ), and no created word
	const t = maker( { prefix : [], labels : Object.assign( {}, MAKER_LABELS, { created : undefined } ), danger : { label : 'Delete', hidden : row => row.key === 'hide', run : () => {} }, actions : [ { label : 'Reply', run : () => {}, hidden : row => row.key === 'hide' } ] } );
	t.record.create( { opener : t.opener } );
	typeAt( t.dialog(), 0, 'hide' );
	fire( buttonOf( t.dialog(), 'Create thing' ), 'click' );
	check( 'the buttons are those that hidden( row ) says for the entry that was made', buttonOf( t.dialog(), 'Delete' ).hidden === true && buttonOf( t.dialog(), 'Reply' ).hidden === true );
	check( '...and the toast is the saved word where created is left out', toastsOf( t.h ).join() === 'Saved.' );

	// Stepping from the new entry, and back to a form
	const u = maker( { prefix : [], saveNext : true } );
	u.record.create( { opener : u.opener } );
	typeAt( u.dialog(), 0, 'k8' );
	fire( buttonOf( u.dialog(), 'Create thing' ), 'click' );
	fire( buttonOf( u.dialog(), 'Previous' ), 'click' );
	check( 'the entry that was made has its place: the step goes to the one before', titleOf( u.dialog() ) === 'Item 60' && u.h.hash() === '#submissions/submissions/r60' );
	u.record.create( { opener : u.opener } );
	check( '...and another form can be opened over it, with the blank row asked again', u.record.creating() === true && u.made.blanks === 2 && u.dialog() !== null );
}

{
	// What a save of an entry that exists says is the saved word, also in a record that can make entries; the page of the directory is not asked for an entry that is not there
	const s = maker( { prefix : [] } );
	const revealed = [];
	const reveal = s.directory.reveal;

	s.directory.reveal = function( key ) { revealed.push( key ); return reveal( key ) };
	s.record.create( { opener : s.opener } );
	check( 'the page that holds the entry is asked for an entry only: a form that makes one is on none', revealed.length === 0 );
	typeAt( s.dialog(), 0, 'k7' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	typeAt( s.dialog(), 0, 'Renamed' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'a save of the entry that was made is a save of an entry: the toast is the saved word, and the entry is the one that was made', toastsOf( s.h ).join() === 'Saved.' && s.made.saves[1].creating === false && s.made.saves[1].key === 'k7' && titleOf( s.dialog() ) === 'Renamed' && revealed.every( key => key === 'k7' ) );

	// The step of the history that the cross asked for is on its way, and the address is the form's
	const t = maker( { prefix : [] } );
	t.record.create( { opener : t.opener } );
	fire( buttonOf( t.dialog(), 'Close' ), 'click' );
	t.h.box.location.hash = '#submissions/submissions/@new';
	check( 'the word is read as the word while the step of the cross is still on its way: it opens the form', t.record.follow() === true && t.record.creating() === true );
}

{
	// An entry without an address of its own stays at the directory's address
	const s = maker( { prefix : [], addressOf : row => row.key === 'noaddr' ? null : row.key } );

	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'noaddr' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	s.h.back();
	s.h.router.arrive();
	check( 'an entry that has no address of its own, once made, has the address of the directory', s.record.key() === 'noaddr' && s.h.hash() === '#submissions' && s.record.creating() === false );
}

{
	// A save that makes and does not say what it made is a mistake of the caller: said, and the form is not left in half a state
	[ [ 'no row', ( finished ) => finished( true ) ], [ 'a row that find() does not know', ( finished ) => finished( true, { row : { key : 'ghost', name : 'Ghost' } } ) ] ].forEach( ( [ what, answer ] ) => {

		const s = maker( { prefix : [] } );
		let thrown = null;

		s.calls.answer = answer;
		s.record.create( { opener : s.opener } );
		typeAt( s.dialog(), 0, 'q' );

		try { fire( buttonOf( s.dialog(), 'Create thing' ), 'click' ) } catch( error ) { thrown = error }

		check( 'done( true ) with '+ what+ ' is a TypeError of the caller, and the form stays as it was: creating, its address, what was typed, still unsaved, no ghost entry',
			thrown !== null && thrown.name === 'TypeError' && s.record.creating() === true && s.record.key() === null && s.h.hash() === '#submissions/submissions/@new' && tag( s.dialog(), 'input' )[0].value === 'q' && s.h.dirty.isDirty( [ 'submissions' ] ) === true && titleOf( s.dialog() ) === 'New thing' );

		// ...and the form can be saved again when the panel is right
		s.calls.answer = ( finished, row, ctx ) => { const made = { key : 'q', name : '', group : 'a', thumb : '' }; s.rows().push( made ); s.directory.setRows( s.rows() ); finished( true, { row : made } ) };
		fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
		check( '...and a save that is right after it makes the entry', s.record.key() === 'q' && s.record.creating() === false );
	} );
}

{
	// Ctrl+S, the registry's save
	const s = maker( { prefix : [] } );

	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'kc' );
	s.h.dirty.shortcut( { ctrlKey : true, key : 's', preventDefault : () => {} } );
	check( 'Ctrl+S - the key the shell listens for - reaches the save that makes', s.made.saves.length === 1 && s.made.saves[0].creating === true && s.record.key() === 'kc' );
}

{
	// A form that is open when the panel is left by another address
	const s = maker( { prefix : [] } );

	s.record.create( { opener : s.opener } );
	s.h.box.location.hash = '#images';
	s.h.hashchange();
	check( 'an address of another panel takes the form away, as it takes an entry', s.dialog() === null && s.record.isOpen() === false );

	const t = maker( { prefix : [] } );
	t.record.create( { opener : t.opener } );
	t.h.box.location.hash = '#submissions/submissions/r03';
	t.h.router.arrive();
	check( 'an address that names an entry shows the entry in the form\'s dialog', t.record.follow() === true && t.record.creating() === false && titleOf( t.dialog() ) === 'Item 3' && t.h.dialogs.filter( d => d.open ).length === 1 );
}


// --- "Create and add another" and an entry that was made before a later part of its save failed: `createAnother`, `made` -----------------------------

const ANOTHER_LABELS = Object.assign( {}, MAKER_LABELS, { createAnother : 'Create and add another' } );

/**
 *	A record with the button "Create and add another". Its body has the key (while the entry is made), then the name and, for an entry, one more field `Extra`, which
 *	`flag.invalid` marks as refused; `flag.typed` is what the panel draws into the name of an entry. `answered` is the answer of a save that makes, `s.entry` the one of a
 *	save of an entry as maker() has it
 */
function another( extra, create ) {

	const flag = { invalid : false, typed : null };
	const s = maker( Object.assign( {
		prefix : [],
		createAnother : true,
		labels : ANOTHER_LABELS,
		body : function( row, ctx ) {
			s.made.bodies.push( { row : row, creating : ctx.creating, key : ctx.key } );
			const wrap = element('div');
			if( ctx.creating === true )
				wrap.appendChild( s.h.ui.textField( { label : 'Key', value : row.key, key : 'key' } ) );
			wrap.appendChild( s.h.ui.textField( { label : 'Name', value : flag.typed ?? row.name, key : 'name' } ) );
			if( ctx.creating !== true ) {
				wrap.appendChild( s.h.ui.textField( { label : 'Extra', value : '', key : 'extra' } ) );
				if( flag.invalid === true )
					tag( wrap, 'input' )[1].setAttribute( 'aria-invalid', 'true' );
			}
			return wrap;
		},
	}, extra ?? {} ), create );

	s.flag = flag;
	s.entry = s.calls.answer;

	return s;
}

/** A save of the form that wrote the entry, put its row in the directory and failed with a later part */
function madeThenFailed( s, extra ) {
	s.calls.answer = function( finished, row, ctx ) {
		const inputs = tag( ctx.form, 'input' );
		s.made.saves.push( { creating : ctx.creating, row : row, key : ctx.key, values : inputs.map( el => el.value ), overwrite : ctx.overwrite } );
		const kept = { key : inputs[0].value, name : inputs[1].value, group : 'a', thumb : '' };
		s.rows().push( kept );
		s.directory.setRows( s.rows() );
		finished( false, Object.assign( { made : true, row : kept, error : 'Second language refused.' }, extra ?? {} ) );
	};
}

const lineOf = d => byClass( d, 'nino-admin-status' )[0];
const barButtons = d => tag( byClass( d, 'nino-admin-actionbar' )[0], 'button' ).map( b => b.textContent + ( b.hidden === true ? ' (hidden)' : '' ) );

{
	// createAnother is for a record with create and has its words
	const refused = [
		{ create : undefined, createAnother : true, labels : ANOTHER_LABELS },
		{ createAnother : true, labels : MAKER_LABELS },
		{ createAnother : true, labels : Object.assign( {}, MAKER_LABELS, { createAnother : '' } ) },
	].map( extra => {
		try { setup( true, Object.assign( { create : { blank : () => ( {} ) } }, extra ) ); return null } catch( error ) { return error }
	} );
	check( 'createAnother without create, without labels.createAnother or with an empty one is a TypeError of the caller when the record is made', refused.every( error => error !== null && error.name === 'TypeError' ) );
	check( '...a value that is not true is off, as for saveNext', ( () => { try { setup( true, { create : { blank : () => ( {} ) }, labels : MAKER_LABELS, createAnother : 'yes' } ); return true } catch( error ) { return false } } )() === true );
}

{
	// Without the option the bar of the form has the buttons it has always had
	const s = maker( { prefix : [], saveNext : true, danger : { label : 'Delete', run : () => {} } } );

	s.record.create( { opener : s.opener } );
	check( 'a record that is not given createAnother has the buttons Delete, Save and continue and Create thing in the form, and none for "add another"', barButtons( s.dialog() ).join() === 'Delete (hidden),Save and continue (hidden),Create thing' );
}

{
	// With it: the form has the side button at the left of the main button, an entry has none
	const s = another( { saveNext : true, danger : { label : 'Delete', run : () => {} } } );

	s.record.create( { opener : s.opener } );
	const d = s.dialog();
	const bar = byClass( d, 'nino-admin-actionbar' )[0];
	const shown = tag( bar, 'button' ).filter( b => b.hidden !== true ).map( b => b.textContent );

	check( 'the form shows Create and add another, then Create thing; the main button stays the last, the other is a side button', shown.join() === 'Create and add another,Create thing' && hasClass( bar.children[bar.children.length - 1], 'nino-admin-btn-primary' ) && hasClass( buttonOf( d, 'Create and add another' ), 'nino-admin-btn-secondary' ) );
	check( '...an entry opened over it has no such button, and the form over an entry has it', ( () => { s.record.open( 'r03', {} ); const hidden = buttonOf( s.dialog(), 'Create and add another' ).hidden === true; s.record.create( { opener : s.opener } ); return hidden && buttonOf( s.dialog(), 'Create and add another' ).hidden === false } )() );

	const t = another();
	t.record.open( 'r03', {} );
	check( '...a record opened on an entry has it hidden', buttonOf( t.dialog(), 'Create and add another' ).hidden === true && buttonOf( t.dialog(), 'Save' ) !== undefined );
}

{
	// The click: the entry is made, the blank form takes its place
	const s = another( { saveNext : true, danger : { label : 'Delete', run : () => {} } } );

	s.record.create( { opener : s.opener } );
	const d = s.dialog();
	const freshBadge = Object.assign( {}, byClass( d, 'nino-admin-actionbar-state' )[0].dataset );
	const entries = s.h.entries.length;
	const marked = s.h.router.marked();
	const bodies = s.made.bodies.length;

	typeAt( d, 0, 'k1' );
	typeAt( d, 1, 'One' );
	fire( buttonOf( d, 'Create and add another' ), 'click' );

	check( 'the save is the save of the form: it is given the values and ctx.creating true', s.made.saves.length === 1 && s.made.saves[0].creating === true && s.made.saves[0].key === null && s.made.saves[0].values.join() === 'k1,One' );
	check( '...the entry is in the directory, and the record is still the form of an entry that is being made, in the same dialog, with the title of the form', s.rows().length === 61 && s.record.creating() === true && s.record.key() === null && s.dialog() === d && titleOf( d ) === 'New thing' && s.record.isOpen() === true );
	check( '...its fields are blank, the blank row was asked for a second time, and the body was drawn with creating true', tag( d, 'input' ).map( el => el.value ).join() === ',' && s.made.blanks === 2 && s.made.bodies.length === bodies + 1 && s.made.bodies[bodies].creating === true );
	check( '...the address is the form\'s, and the history got no entry', s.h.hash() === '#submissions/submissions/@new' && s.h.entries.length === entries && s.h.router.marked() === marked && s.h.went.length === 0 );
	check( '...the toast says that the entry was made, the line is empty, the badge is the blank one, nothing is unsaved', toastsOf( s.h ).join() === 'Created.' && lineOf( d ).textContent === '' && byClass( d, 'nino-admin-actionbar-state' )[0].dataset.fresh === freshBadge.fresh && byClass( d, 'nino-admin-actionbar-state' )[0].dataset.state === freshBadge.state && s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	check( '...the focus is in the first field and the bar is the form\'s', tag( d, 'input' )[0].focused === true && barButtons( d ).join() === 'Delete (hidden),Save and continue (hidden),Create and add another,Create thing' );

	// The next one, and the cross
	typeAt( d, 0, 'k2' );
	fire( buttonOf( d, 'Create and add another' ), 'click' );
	check( 'a second entry is made the same way: two entries in the directory, still one form', s.rows().length === 62 && s.made.saves[1].values[0] === 'k2' && s.record.creating() === true && s.made.blanks === 3 );

	fire( buttonOf( d, 'Close' ), 'click' );
	check( 'the cross takes the one entry of the history off, by the history itself, and the focus goes to the button that opened the form', s.dialog() === null && s.h.went.join() === '-1' && s.opener.focused === true );
}

{
	// A refused save and one that says an entry without a row
	const s = another();

	s.calls.answer = ( finished ) => finished( false, { error : 'The key is taken.' } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'dup' );
	fire( buttonOf( s.dialog(), 'Create and add another' ), 'click' );
	check( 'a refused save of the button leaves the form as it is: what was typed, the error in the line, no blank form, unsaved', s.made.blanks === 1 && tag( s.dialog(), 'input' )[0].value === 'dup' && lineOf( s.dialog() ).textContent === 'The key is taken.' && s.h.dirty.isDirty( [ 'submissions' ] ) === true && toastsOf( s.h ).length === 0 && s.record.creating() === true );

	[ [ 'no row', ( finished ) => finished( true ) ], [ 'a row that find() does not know', ( finished ) => finished( true, { row : { key : 'ghost', name : 'Ghost' } } ) ] ].forEach( ( [ what, answer ] ) => {
		const t = another();
		let thrown = null;

		t.calls.answer = answer;
		t.record.create( { opener : t.opener } );
		typeAt( t.dialog(), 0, 'q' );
		try { fire( buttonOf( t.dialog(), 'Create and add another' ), 'click' ) } catch( error ) { thrown = error }
		check( 'done( true ) with '+ what+ ' to the button is a TypeError, and the form stays with what was typed, no blank form', thrown !== null && thrown.name === 'TypeError' && t.made.blanks === 1 && tag( t.dialog(), 'input' )[0].value === 'q' && t.record.creating() === true && t.h.dirty.isDirty( [ 'submissions' ] ) === true );
	} );

	// Nothing happens while a save runs
	const u = another();

	u.calls.answer = () => {};
	u.record.create( { opener : u.opener } );
	typeAt( u.dialog(), 0, 'busy' );
	fire( buttonOf( u.dialog(), 'Create and add another' ), 'click' );
	fire( buttonOf( u.dialog(), 'Create and add another' ), 'click' );
	check( 'a click while the save runs sends no second save', u.calls.save.length === 1 );
}

{
	// The submit of the form and Ctrl+S are the main button
	const s = another();

	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'e1' );
	fire( byClass( s.dialog(), 'nino-admin-record-body' )[0], 'submit' );
	check( 'the submit of the form makes the entry and opens the entry, not the blank form', s.record.creating() === false && s.record.key() === 'e1' && s.made.blanks === 1 && toastsOf( s.h ).join() === 'Created.' );

	const t = another();
	t.record.create( { opener : t.opener } );
	typeAt( t.dialog(), 0, 'e2' );
	t.h.dirty.shortcut( { ctrlKey : true, key : 's', preventDefault : () => {} } );
	check( 'Ctrl+S does the same', t.record.creating() === false && t.record.key() === 'e2' && t.made.blanks === 1 );
}

{
	// made: the entry was written and a later part failed
	const s = another( { saveNext : true, danger : { label : 'Delete', run : () => {} } } );
	const entry = s.entry;

	s.record.create( { opener : s.opener } );
	const d = s.dialog();
	const entries = s.h.entries.length;
	const marked = s.h.router.marked();
	const bodies = s.made.bodies.length;

	madeThenFailed( s );
	typeAt( d, 0, 'k5' );
	typeAt( d, 1, 'Five' );
	fire( buttonOf( d, 'Create thing' ), 'click' );

	check( 'done( false, { made : true, row, error } ): the form is the record of the entry in the same dialog - its key, creating() false', s.record.creating() === false && s.record.key() === 'k5' && s.dialog() === d && s.record.isOpen() === true );
	check( '...the address is the entry\'s, written over, and the history got no entry', s.h.hash() === '#submissions/submissions/k5' && s.h.entries.length === entries && s.h.router.marked() === marked );
	check( '...its title, its identifier, its place', titleOf( d ) === 'Five' && byClass( d, 'nino-admin-dialog-subtitle' )[0].textContent === '/things/k5' && byClass( d, 'nino-admin-dialog-subtitle' )[0].hidden !== true && countOf( d ) === '61 of 61' );
	check( '...the buttons of an entry: Delete, Save and continue and Save, and none for "add another"', barButtons( d ).join() === 'Delete,Save and continue,Create and add another (hidden),Save' );
	check( '...the line says the error, the badge says changed, the entry is unsaved input, and there is no toast', lineOf( d ).textContent === 'Second language refused.' && byClass( d, 'nino-admin-actionbar-state' )[0].dataset.state === 'warn' && s.h.dirty.isDirty( [ 'submissions' ] ) === true && toastsOf( s.h ).length === 0 );
	check( '...the body was drawn anew for the entry, with creating false and its key', s.made.bodies.length === bodies + 1 && s.made.bodies[bodies].creating === false && s.made.bodies[bodies].key === 'k5' && tag( d, 'input' ).length === 2 );

	// The next Save is a save of the entry
	s.calls.answer = entry;
	fire( buttonOf( d, 'Save' ), 'click' );
	const last = s.made.saves[s.made.saves.length - 1];
	check( 'the next Save is the save of the entry: ctx.creating false, its key and its row', s.made.saves.length === 2 && last.creating === false && last.key === 'k5' && last.row.key === 'k5' );
	check( '...and then nothing is unsaved, and the toast is the saved word', s.h.dirty.isDirty( [ 'submissions' ] ) === false && toastsOf( s.h ).join() === 'Saved.' );
}

{
	// Where the focus goes: to the field that the panel marked, else to the first one
	const marks = [ true, false ].map( invalid => {
		const s = another();

		s.flag.invalid = invalid;
		s.record.create( { opener : s.opener } );
		madeThenFailed( s );
		typeAt( s.dialog(), 0, 'f'+ ( invalid ? 1 : 2 ) );
		tag( s.dialog(), 'input' )[1].focus();
		fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
		return tag( s.dialog(), 'input' ).map( el => el.focused === true );
	} );

	check( 'the field that the panel marked as refused in the body has the focus', marks[0].join() === 'false,true' );
	check( '...without a marked field the first field of the entry has it', marks[1].join() === 'true,false' );
}

{
	// made without a row that find() knows
	[ [ 'no row', {} ], [ 'a row that find() does not know', { row : { key : 'ghost', name : 'Ghost' } } ] ].forEach( ( [ what, result ] ) => {
		const s = another();
		let thrown = null;

		s.calls.answer = ( finished ) => finished( false, Object.assign( { made : true, error : 'Late.' }, result ) );
		s.record.create( { opener : s.opener } );
		typeAt( s.dialog(), 0, 'q' );
		typeAt( s.dialog(), 1, 'Typed' );
		try { fire( buttonOf( s.dialog(), 'Create thing' ), 'click' ) } catch( error ) { thrown = error }
		check( 'made with '+ what+ ' is a TypeError, and the form stays the form of an entry that is being made, with what was typed', thrown !== null && thrown.name === 'TypeError' && s.record.creating() === true && s.record.key() === null && s.h.hash() === '#submissions/submissions/@new' && tag( s.dialog(), 'input' ).map( el => el.value ).join() === 'q,Typed' && titleOf( s.dialog() ) === 'New thing' && s.h.dirty.isDirty( [ 'submissions' ] ) === true );
	} );
}

{
	// made with a conflict: the question of the guide, for the entry
	const s = another();

	s.record.create( { opener : s.opener } );
	madeThenFailed( s, { conflict : true, error : 'Changed by someone else.' } );
	typeAt( s.dialog(), 0, 'cf' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );

	const question = s.dialog();
	check( 'made with conflict asks the question of the guide on the record of the entry', question !== s.first() && s.record.creating() === false && s.record.key() === 'cf' && tag( question, 'button' ).map( b => b.textContent ).join() === '/_admin/common/conflict/reload,/_admin/common/label/cancel,/_admin/common/conflict/overwrite' );

	s.calls.answer = ( finished, row, ctx ) => { s.made.saves.push( { creating : ctx.creating, key : ctx.key, overwrite : ctx.overwrite } ); finished( true, { row : row } ) };
	fire( tag( question, 'button' )[2], 'click' );
	const last = s.made.saves[s.made.saves.length - 1];
	check( '...Overwrite saves the entry: ctx.creating false, ctx.overwrite true', last.creating === false && last.key === 'cf' && last.overwrite === true );
}

{
	// made through the button
	const s = another();

	s.record.create( { opener : s.opener } );
	madeThenFailed( s );
	typeAt( s.dialog(), 0, 'ma' );
	fire( buttonOf( s.dialog(), 'Create and add another' ), 'click' );
	check( 'made through Create and add another makes the record of the entry and asks for no blank form', s.record.creating() === false && s.record.key() === 'ma' && s.made.blanks === 1 && lineOf( s.dialog() ).textContent === 'Second language refused.' && toastsOf( s.h ).length === 0 );
}

{
	// made, and an entry that has no address of its own
	const s = another( { addressOf : row => row.key === 'noaddr' ? null : row.key } );

	s.record.create( { opener : s.opener } );
	madeThenFailed( s );
	typeAt( s.dialog(), 0, 'noaddr' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'an entry without an address of its own takes the form\'s entry off the history: by the history itself', s.h.went.join() === '-1' && s.record.creating() === false && s.record.key() === 'noaddr' );
	s.h.back();
	s.h.router.arrive();
	check( '...the address is the directory\'s and the record stays open', s.h.hash() === '#submissions' && s.record.isOpen() === true && s.record.creating() === false );
}

{
	// made, then the cross: the unsaved input is asked about
	const s = another();

	s.record.create( { opener : s.opener } );
	madeThenFailed( s );
	typeAt( s.dialog(), 0, 'cr' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	fire( buttonOf( s.first(), 'Close' ), 'click' );
	check( 'the cross asks about what was not saved: Discard, Cancel and Save', s.h.dialogs.filter( d => d.open ).length === 2 && tag( s.dialog(), 'button' ).map( b => b.textContent ).join() === '/_admin/common/label/discard,/_admin/common/label/cancel,/_admin/common/label/save' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( '...Discard closes the record', s.dialog() === null && s.record.isOpen() === false );
}

{
	// made at the save of an entry that exists is what a row has always been there
	const s = another();

	s.record.open( 'r03', {} );
	s.calls.answer = ( finished, row ) => finished( false, { made : true, row : Object.assign( {}, row, { name : 'Half' } ), error : 'Late.' } );
	typeInto( s.dialog(), 'Typed' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'made in the answer to the save of an entry takes the row as a row does: the title is the row\'s, the line says the error, the record stays the entry', titleOf( s.dialog() ) === 'Half' && lineOf( s.dialog() ).textContent === 'Late.' && s.record.key() === 'r03' && s.record.creating() === false && s.made.blanks === 0 && tag( s.dialog(), 'input' )[0].value === 'Typed' );
}


{
	// A failed save of a form that makes an entry, with a row that the directory holds but without `made`, is no entry for the form
	const s = another();

	s.calls.answer = ( finished, row, ctx ) => {
		const inputs = tag( ctx.form, 'input' );
		const kept = { key : inputs[0].value, name : inputs[1].value, group : 'a', thumb : '' };
		s.rows().push( kept );
		s.directory.setRows( s.rows() );
		finished( false, { row : kept, error : 'Half written.' } );
	};
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'hk' );
	typeAt( s.dialog(), 1, 'Typed' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'done( false, { row, error } ) without made, with a row that find() knows, leaves the form of an entry that is being made: creating, no key, its title and address, what was typed, the error in the line', s.record.creating() === true && s.record.key() === null && titleOf( s.dialog() ) === 'New thing' && s.h.hash() === '#submissions/submissions/@new' && tag( s.dialog(), 'input' ).map( el => el.value ).join() === 'hk,Typed' && lineOf( s.dialog() ).textContent === 'Half written.' );
}

{
	// made through the main button, which has the focus: the focus stays on it
	const s = another();

	s.record.create( { opener : s.opener } );
	madeThenFailed( s );
	typeAt( s.dialog(), 0, 'fm' );
	buttonOf( s.dialog(), 'Create thing' ).focus();
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'made with the focus on the main button leaves the focus there, not in the first field', s.record.creating() === false && buttonOf( s.dialog(), 'Save' ).focused === true && tag( s.dialog(), 'input' ).every( el => el.focused !== true ) );
}

{
	// made without a row that find() knows: the record's own TypeError, the line idle, the badge says changed, and the shell's save is answered as failed
	[ [ 'no row', {} ], [ 'a row that find() does not know', { row : { key : 'ghost', name : 'Ghost' } } ] ].forEach( ( [ what, result ] ) => {
		const s = another();
		let thrown = null;
		const told = [];

		s.calls.answer = ( finished ) => finished( false, Object.assign( { made : true, error : 'Late.' }, result ) );
		s.record.create( { opener : s.opener } );
		typeAt( s.dialog(), 0, 'tq' );
		// The save of the registry is given the function that it is answered to
		try { s.h.dirty._entries.submissions.save( ok => told.push( ok ) ) } catch( error ) { thrown = error }
		check( 'made with '+ what+ ' is the record\'s own TypeError, which names made', thrown !== null && thrown.name === 'TypeError' && thrown.message.indexOf( 'made : true' ) !== -1 );
		check( '...the save that was given a function to answer to is answered as failed', told.join() === 'false' );

		// The same through the button: the line and the badge
		let second = null;

		try { fire( buttonOf( s.dialog(), 'Create thing' ), 'click' ) } catch( error ) { second = error }
		const badge = byClass( s.dialog(), 'nino-admin-actionbar-state' )[0];
		check( '...the line is idle and the badge says changed', second !== null && lineOf( s.dialog() ).textContent === '' && badge.dataset.state === 'warn' );
	} );
}


// --- an entry whose key changes with a save: `rekey` -----------------------------------------------------------------------------------

function renamer( extra ) {

	const s = setup( true, extra );

	// The panel has replaced the row in its directory - another key - before it says so
	s.calls.answer = function( finished, row, ctx ) {
		const moved = Object.assign( {}, row, { key : 'n'+ row.key.slice( 1 ), name : tag( ctx.form, 'input' )[0].value } );
		s.rows().splice( s.rows().indexOf( row ), 1, moved );
		s.directory.setRows( s.rows() );
		finished( true, { row : moved } );
	};

	return s;
}

{
	const s = renamer( { rekey : true, prefix : [] } );

	s.record.open( 'r03', {} );
	const entries = s.h.entries.length;
	typeInto( s.dialog(), 'Moved' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );

	check( 'with rekey a save that says a row of another key makes the record the record of that key: key() says it', s.record.key() === 'n03' );
	check( '...the address is written over by the new address, with no entry added and the record\'s own entry still marked', s.h.hash() === '#submissions/submissions/n03' && s.h.entries.length === entries && s.h.router.marked() === 'submissions' );
	check( '...the title, the subtitle and the place follow the row', titleOf( s.dialog() ) === 'Moved' && byClass( s.dialog(), 'nino-admin-dialog-subtitle' )[0].textContent === '/things/n03' && countOf( s.dialog() ) === '3 of 60' );
	fire( buttonOf( s.dialog(), 'Next' ), 'click' );
	check( '...and the steps go from the new place', titleOf( s.dialog() ) === 'Item 4' && s.h.hash() === '#submissions/submissions/r04' );
	fire( buttonOf( s.dialog(), 'Previous' ), 'click' );
	check( '...back to the entry of the new key', titleOf( s.dialog() ) === 'Moved' && s.record.key() === 'n03' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross takes the one entry of the history back, and the focus is on the row of the new key', s.dialog() === null && s.h.went.join() === '-1' && rowEl( s, 'n03' ) !== undefined && rowEl( s, 'n03' ).focused === true );
}

{
	// A key that stays the same is no move
	const s = setup( true, { rekey : true, prefix : [] } );

	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Same key' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'with rekey a save that keeps the key leaves everything as it is', s.record.key() === 'r03' && s.h.hash() === '#submissions/submissions/r03' && titleOf( s.dialog() ) === 'Same key' );
}

{
	// Without rekey the record keeps the key it has: what the base does is what stays
	const s = renamer( { prefix : [] } );

	s.record.open( 'r03', {} );
	const entries = s.h.entries.length;
	typeInto( s.dialog(), 'Moved' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'without rekey a row of another key leaves key() and the address as they were', s.record.key() === 'r03' && s.h.hash() === '#submissions/submissions/r03' && s.h.entries.length === entries && titleOf( s.dialog() ) === 'Moved' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...and closing gives the focus to the row of the key it held, which is gone: the search has it', s.dialog() === null && tag( s.mount, 'input' ).find( el => el.type === 'search' ).focused === true );
}



// --- fix round: what a save in flight, a key that moves and an entry without an address do -------------------------------------------------

{
	// B1: the ctx the next save is given follows a key that a save changed
	const s = setup( true, { rekey : true, prefix : [] } );
	const seen = [];

	s.calls.answer = function( finished, row, ctx ) {
		seen.push( { ctxKey : ctx.key, ctxRow : ctx.row.key, rowKey : row.key } );
		const moved = Object.assign( {}, row, { key : row.key+ 'x', name : tag( ctx.form, 'input' )[0].value } );
		s.rows().splice( s.rows().indexOf( row ), 1, moved );
		s.directory.setRows( s.rows() );
		finished( true, { row : moved } );
	};
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'A' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	typeInto( s.dialog(), 'B' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'with rekey the save that follows a change of the key is given the new key and the new row in its ctx', seen.length === 2 && seen[1].ctxKey === 'r03x' && seen[1].ctxRow === 'r03x' && seen[1].rowKey === 'r03x' && s.record.key() === 'r03xx' );
}

{
	// N8d and the page: rekey under a prefix, and the directory is asked for the page of the new key
	const s = renamer( { rekey : true, prefix : [ 'folder' ] } );
	const revealed = [];
	const reveal = s.directory.reveal;

	s.directory.reveal = function( key ) { revealed.push( key ); return reveal( key ) };
	s.h.router.set( 'submissions', [ 'folder' ] );
	s.record.open( 'r03', {} );
	const entries = s.h.entries.length;
	revealed.length = 0;
	typeInto( s.dialog(), 'Moved' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	check( 'with rekey under a prefix the address is the prefix and the new key, written over', s.h.hash() === '#submissions/submissions/folder/n03' && s.h.entries.length === entries && s.record.key() === 'n03' );
	check( '...and the page of the directory that holds the new key is the one behind the record', revealed.indexOf( 'n03' ) !== -1 );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...closed, the address is the folder\'s', s.h.hash() === '#submissions/submissions/folder' || s.h.went.join() === '-1' );
}

{
	// N2: rekey to a key that find() does not know
	const s = setup( true, { rekey : true, prefix : [] } );
	let thrown = null;

	s.calls.answer = ( finished, row ) => finished( true, { row : Object.assign( {}, row, { key : 'ghost' } ) } );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'A' );

	try { fire( buttonOf( s.dialog(), 'Save' ), 'click' ) } catch( error ) { thrown = error }

	check( 'a rekey to a key that find() does not know is a TypeError of the caller: the key, the address, the title and the place stay', thrown !== null && thrown.name === 'TypeError' && s.record.key() === 'r03' && s.h.hash() === '#submissions/submissions/r03' && titleOf( s.dialog() ) === 'Item 3' && countOf( s.dialog() ) === '3 of 60' );
	check( '...what was typed stays as unsaved input, the badge says changed, the line is quiet, and the entry can be saved when the panel is right', tag( s.dialog(), 'input' )[0].value === 'A' && s.h.dirty.isDirty( [ 'submissions' ] ) === true && byClass( s.dialog(), 'nino-admin-actionbar-state' )[0].dataset.state === 'warn' && byClass( s.dialog(), 'nino-admin-status' )[0].dataset.state !== 'saving' );
}

{
	// N1: no input while a save that makes runs
	const s = maker( { prefix : [] } );
	let pending = null;

	s.calls.answer = ( finished, row, ctx ) => { pending = finished };
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'k5' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'while the save of a form that makes an entry runs its fields take no input', pending !== null && tag( s.dialog(), 'input' ).every( input => input.disabled === true ) );
	pending( false, { error : 'No.' } );
	check( '...and take it again after a refused save, the focus back where it was', tag( s.dialog(), 'input' ).every( input => input.disabled !== true ) && byClass( s.dialog(), 'nino-admin-status' )[0].textContent === 'No.' );

	// An entry that exists is as it was: its fields stay open while it is saved
	const t = maker( { prefix : [] } );
	let waiting = null;

	t.calls.answer = ( finished ) => { waiting = finished };
	t.record.open( 'r03', {} );
	typeAt( t.dialog(), 0, 'x' );
	fire( buttonOf( t.dialog(), 'Save' ), 'click' );
	check( 'the fields of an entry that exists are not locked by its save', waiting !== null && tag( t.dialog(), 'input' ).every( input => input.disabled !== true ) );
}

{
	// N3: a conflict answered to a save that makes is a refused save
	const s = maker( { prefix : [], reload : ( key, finished ) => { s.reloaded = key; finished( null ) } } );

	s.calls.answer = ( finished ) => finished( false, { conflict : true, error : 'Taken.' } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'c' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'a conflict answered to the save of a form that makes an entry offers no Reload and no Overwrite: the error is in the line and the form stays', s.h.dialogs.filter( d => d.open ).length === 1 && byClass( s.dialog(), 'nino-admin-status' )[0].textContent === 'Taken.' && s.record.creating() === true && tag( s.dialog(), 'input' )[0].value === 'c' && s.reloaded === undefined );
}

{
	// gone is no answer for the form of an entry that is being made: it is a refused save - the record stays, with the sentence in its line
	const s = maker( { prefix : [] } );

	s.calls.answer = ( finished ) => finished( false, { gone : true, error : 'Not there.' } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'c' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'a save of the form that makes an entry that says gone keeps the form, with what was typed and the sentence in its line, and no sentence over the directory', s.record.creating() === true && s.dialog() !== null && tag( s.dialog(), 'input' )[0].value === 'c'
		&& byClass( s.dialog(), 'nino-admin-status' )[0].textContent === 'Not there.' && byClass( s.mount, 'nino-admin-notice' ).length === 0 );
}

{
	// N4: an entry that was made and has no address of its own
	const s = maker( { prefix : [], addressOf : row => row.key === 'noaddr' ? null : row.key } );
	const before = s.h.entries.length;

	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'noaddr' );
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( 'the entry of the history that the form added is taken off the history, as the cross takes it', s.h.went.join() === '-1' && s.record.key() === 'noaddr' && s.record.isOpen() === true );
	s.h.back();
	s.h.router.arrive();
	check( '...and the record stays open over the directory\'s address, with no entry of its own and no mark, when the panel follows the address', s.record.follow() === true && s.record.isOpen() === true && s.h.hash() === '#submissions' && s.h.entries.length === before + 1 && s.h.router.marked() === '' && s.record.creating() === false );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...and closing writes nothing more to the history', s.dialog() === null && s.h.went.join() === '-1' && s.h.hash() === '#submissions' );
}

{
	// N5: the button that asked for the form is the one the focus goes back to
	const s = maker( { prefix : [] } );
	const rowButton = element('button');

	s.h.page.appendChild( rowButton );
	s.record.open( 'r03', { opener : rowButton } );
	s.record.create( { opener : s.opener } );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'create() over an entry: the cross gives the focus to the button that asked for the form, not to the one that opened the entry', s.opener.focused === true && rowButton.focused !== true );
}

{
	// N6: a word that is none is refused when the record is made
	const refused = [ 'New Thing', 'Neu', '', 'new thing' ].map( word => {
		try { maker( {}, { word : word } ); return null } catch( error ) { return error }
	} );
	check( 'a create.word that is no word of an address is a TypeError of the caller when the record is made', refused.every( error => error !== null && error.name === 'TypeError' ) );
	check( '...a word as the router says one is none', ( () => { try { maker( {}, { word : 'draft' } ); return true } catch( error ) { return false } } )() === true );
}

{
	// N7 and the focus after a save that makes
	const s = maker( { prefix : [] } );

	s.calls.answer = ( finished ) => finished( true );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'q' );
	try { fire( buttonOf( s.dialog(), 'Create thing' ), 'click' ) } catch( error ) { /* said by the check below */ }
	check( 'a save that makes and answers no row leaves the bar as a refused save does: the badge says changed', byClass( s.dialog(), 'nino-admin-actionbar-state' )[0].dataset.state === 'warn' );

	const t = maker( { prefix : [] } );

	t.record.create( { opener : t.opener } );
	typeAt( t.dialog(), 0, 'f1' );
	tag( t.dialog(), 'input' )[1].focus();
	fire( buttonOf( t.dialog(), 'Create thing' ), 'click' );
	check( 'the focus that was in the form goes to the first field of the entry that it became', tag( t.dialog(), 'input' )[0].focused === true );

	// A field that is disabled while the save runs gives the focus to the page (Chromium, after Ctrl+S and Enter in a field): the stand-in disables
	// nothing that moves the focus, so the save gives it to the page here
	const u = maker( { prefix : [] } );
	const answer = u.calls.answer;

	u.calls.answer = function( finished, row, ctx ) { u.h.body.focus(); answer( finished, row, ctx ) };
	u.record.create( { opener : u.opener } );
	typeAt( u.dialog(), 0, 'f2' );
	tag( u.dialog(), 'input' )[1].focus();
	fire( buttonOf( u.dialog(), 'Create thing' ), 'click' );
	check( '...so does the focus that was in the form and went to the page while the save ran', u.record.creating() === false && tag( u.dialog(), 'input' )[0].focused === true );

	// A focus that the person put on an element outside the form while the save ran - the cross of the record - stays there
	const v = maker( { prefix : [] } );
	const reply = v.calls.answer;

	v.calls.answer = function( finished, row, ctx ) { buttonOf( v.dialog(), 'Close' ).focus(); reply( finished, row, ctx ) };
	v.record.create( { opener : v.opener } );
	typeAt( v.dialog(), 0, 'f3' );
	tag( v.dialog(), 'input' )[1].focus();
	fire( buttonOf( v.dialog(), 'Create thing' ), 'click' );
	check( '...and a focus that went to an element outside the form while the save ran stays there', v.record.creating() === false && buttonOf( v.dialog(), 'Close' ).focused === true && tag( v.dialog(), 'input' )[0].focused !== true );
}


// --- Enter in a one-line field of a record is its main button ---------------------------------------------------------------------------------------------

/**
 *	A record of `fields` one-line fields and the other controls a form can hold (a text of several lines, a select, a tick, a button), opened on an entry. The
 *	node stand-in has no implicit submission of a browser: what it can see is the keydown that reaches the form from the field, and whether it was taken
 */
function keyed( fields, extra ) {
	const s = setup( true, Object.assign( {
		body : function( row ) {
			const wrap = element('div');
			for( let i = 0; i < fields; i++ )
				wrap.appendChild( s.h.ui.textField( { label : 'Field '+ i, value : row.name, key : 'f'+ i } ) );
			wrap.appendChild( element('textarea') );
			wrap.appendChild( element('select') );
			const tick = element('input');
			tick.type = 'checkbox';
			wrap.appendChild( tick );
			wrap.appendChild( element('button') );
			return wrap;
		},
	}, extra ?? {} ) );
	s.record.open( 'r03', {} );
	return s;
}

/** A key pressed on a control: whether the form took it from the browser */
function press( target, event ) {
	let taken = false;
	// The stand-in copies an event for each listener on the way up, so what a field took is read from here as each one is reached: the field first, then the form
	target.dispatchEvent( Object.assign( { type : 'keydown', key : 'Enter', bubbles : true, get defaultPrevented() { return taken }, preventDefault : function() { taken = true } }, event ?? {} ) );
	return taken;
}

{
	const s = keyed( 2 );
	typeInto( s.dialog(), 'Typed' );
	const taken = press( tag( s.dialog(), 'input' )[1] );
	check( 'Enter in the second of two one-line fields saves once and takes the key from the browser', s.calls.save.length === 1 && taken === true );
	check( '...the save is the save of the main button, with what the form holds', ( s.calls.save[0] ?? {} ).key === 'r03' && ( s.calls.save[0] ?? {} ).value === 'Typed' && ( s.calls.save[0] ?? {} ).overwrite === false );

	const t = keyed( 1 );
	const takenOne = press( tag( t.dialog(), 'input' )[0] );
	check( 'Enter in a form of one one-line field saves once and takes the key, so that the browser does not submit as well', t.calls.save.length === 1 && takenOne === true );

	const u = keyed( 2 );
	press( tag( u.dialog(), 'input' )[0], { shiftKey : true } );
	check( 'Shift+Enter is Enter', u.calls.save.length === 1 );
}

{
	const s = keyed( 2 );
	const input = tag( s.dialog(), 'input' )[0];
	const taken = [
		press( input, { isComposing : true, keyCode : 229 } ),
		press( input, { keyCode : 229 } ),
		press( input, { isComposing : true } ),
		press( input, { ctrlKey : true } ),
		press( input, { metaKey : true } ),
		press( input, { altKey : true } ),
		press( input, { key : 'a' } ),
	];
	check( 'one that confirms a composition, one with Ctrl, Cmd or Alt, and another key save nothing and are left to the browser', s.calls.save.length === 0 && taken.every( value => value === false ) );

	// A held Enter saves nothing, and is taken from the browser: a form of one one-line field is submitted by Chromium at every repeat (measured)
	check( 'a held Enter saves nothing and is taken from the browser', press( input, { repeat : true } ) === true && s.calls.save.length === 0 );

	// ...but a held Enter in a text of several lines is its own line break
	const lines = [];
	tag( s.dialog(), 'form' )[0].dispatchEvent( { type : 'keydown', key : 'Enter', repeat : true, bubbles : true, target : { tagName : 'TEXTAREA', type : 'textarea' }, preventDefault : function() { lines.push( true ) } } );
	check( 'a held Enter in a text of several lines is left to it', lines.length === 0 && s.calls.save.length === 0 );
}

{
	const s = keyed( 2 );
	const inputs = tag( s.dialog(), 'input' );
	// A field that answered Enter itself: the harness copies an event for each listener, so the form is given the key as the browser gives it after the field
	const form = byClass( s.dialog(), 'nino-admin-record-body' )[0];
	let taken = false;
	fire( form, 'keydown', { key : 'Enter', defaultPrevented : true, target : inputs[0], preventDefault : function() { taken = true } } );
	check( 'an Enter that a field took itself is not the main button', s.calls.save.length === 0 && taken === false );
}

{
	const s = keyed( 2 );
	const area = tag( s.dialog(), 'textarea' )[0];
	const select = tag( s.dialog(), 'select' )[0];
	const tick = tag( s.dialog(), 'input' ).find( el => el.type === 'checkbox' );
	const button = tag( byClass( s.dialog(), 'nino-admin-record-body' )[0], 'button' )[0];
	const taken = [ press( area ), press( select ), press( tick ), press( button ) ];
	check( 'Enter in a text of several lines, in a select, on a tick and on a button of the form saves nothing and leaves the key to them', s.calls.save.length === 0 && taken.every( value => value === false ) );
}

{
	// Twice at once: the second is the busy save
	const s = keyed( 2 );
	s.calls.answer = function() {};
	const input = tag( s.dialog(), 'input' )[0];
	press( input );
	press( input );
	check( 'Enter twice while the save is out sends one save', s.calls.save.length === 1 );
}

{
	// A record that is only read has no form to take the key
	const s = setup( false );
	s.record.open( 'r03', {} );
	const form = byClass( s.dialog(), 'nino-admin-record-body' )[0];
	check( 'a record that is only read listens to no key', ( form.listeners.keydown ?? [] ).length === 0 );
}

{
	// The form of an entry that is being made: Enter is the main button, "Create and add another" is a side button
	const s = another( {
		body : function( row ) {
			const wrap = element('div');
			wrap.appendChild( s.h.ui.textField( { label : 'Key', value : row.key, key : 'key' } ) );
			wrap.appendChild( s.h.ui.textField( { label : 'Name', value : row.name, key : 'name' } ) );
			return wrap;
		},
	} );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'k9' );
	typeAt( s.dialog(), 1, 'Nine' );
	const taken = press( tag( s.dialog(), 'input' )[1] );
	check( 'Enter in the form of an entry that is being made is the main button, and the form becomes the entry', taken === true && s.made.saves.length === 1 && s.made.saves[0].creating === true && s.record.creating() === false && s.record.key() === 'k9' );
}

{
	// Every kind of input that a browser's implicit submission counts is a one-line field of the record: Enter in it saves once and takes the key. The stand-in
	// gives every element the type '', so the kind is set here
	const kinds = [ 'text', 'search', 'url', 'tel', 'email', 'password', 'number', 'date', 'month', 'week', 'time', 'datetime-local' ];
	const taken = {};
	const saved = {};

	kinds.forEach( function( kind ) {
		const s = keyed( 1, { body : function( row ) { const wrap = element('div'); const input = element('input'); input.type = kind; wrap.appendChild( input ); return wrap } } );
		taken[kind] = press( tag( s.dialog(), 'input' )[0] );
		saved[kind] = s.calls.save.length;
	} );

	check( 'Enter in an input of every kind a browser counts as one line saves once and takes the key: '+ kinds.join( ', ' ), kinds.every( kind => saved[kind] === 1 && taken[kind] === true ) );

	const others = [ 'checkbox', 'radio', 'file', 'color', 'range', 'button', 'submit', 'reset', 'image', 'hidden' ];
	const left = {};

	others.forEach( function( kind ) {
		const s = keyed( 1, { body : function( row ) { const wrap = element('div'); const input = element('input'); input.type = kind; wrap.appendChild( input ); return wrap } } );
		left[kind] = press( tag( s.dialog(), 'input' )[0] ) === false && s.calls.save.length === 0;
	} );

	check( 'Enter in an input that is no line of text saves nothing and leaves the key to the browser: '+ others.join( ', ' ), others.every( kind => left[kind] === true ) );
}

{
	// The box that filters a list of references is not a field of the entry: it answers Enter itself, and the record does not save
	const ui = adminPage().ui;
	const s = keyed( 1, { body : function( row ) {
		const wrap = element('div');
		wrap.appendChild( ui.elementList( { key : 'related', label : 'Related', value : [], limit : 0, options : [ { value : '/a', label : 'A' } ], text : { search : 'Search' } } ) );
		return wrap;
	} } );
	const box = tag( s.dialog(), 'input' ).find( el => el.type === 'search' );
	const taken = press( box );
	check( 'Enter in the search box of a list of references is taken by the box and the record does not save', box !== undefined && taken === true && s.calls.save.length === 0 );
}

// --- Where the focus goes when a form of an entry that is made is drawn: the first field that is shown and not locked, a rich text one too; and a focus the person moved stays ---------

/**
 *	A rich text field as the editor builds it: a toolbar button, the editable box, and a link bar that is hidden and holds an input
 */
function richField( locked ) {

	const wrap = element('div');
	const toolbar = element('div');
	const content = element('div');
	const linkbar = element('div');

	toolbar.appendChild( element('button') );
	content.setAttribute( 'contenteditable', locked === true ? 'false' : 'true' );
	linkbar.hidden = true;
	linkbar.appendChild( element('input') );
	wrap.appendChild( toolbar );
	wrap.appendChild( content );
	wrap.appendChild( linkbar );
	wrap.content = content;

	return wrap;
}

/**
 *	A record that makes entries, whose body is what `parts( s )` answers: each entry of the list is an element that the body holds, in the order of the list. A save makes
 *	an entry, as for the forms above
 */
function shaped( parts, extra ) {

	let made = 0;
	const s = maker( Object.assign( {
		prefix : [],
		createAnother : true,
		labels : ANOTHER_LABELS,
		body : function() {
			const wrap = element('div');
			s.parts = parts( s );
			s.parts.forEach( part => wrap.appendChild( part ) );
			return wrap;
		},
	}, extra ?? {} ) );

	s.calls.answer = function( finished ) {
		const row = { key : 'm'+ ( ++made ), name : 'Made', group : 'a', thumb : '' };
		s.rows().push( row );
		s.directory.setRows( s.rows() );
		finished( true, { row : row } );
	};

	return s;
}

const field = () => element('input');
const hiddenGroup = () => { const group = element('div'); group.hidden = true; group.appendChild( element('input') ); return group };

{
	// A rich text field as the first field: its editable box has the focus, not the input of its link bar, which is hidden and cannot take it
	const s = shaped( () => [ richField(), field() ] );

	s.record.create( { opener : s.opener } );
	const box = s.parts[0].content;

	check( 'a form whose first field is rich text gives the focus to the editable box when it opens', box.focused === true && s.h.doc.activeElement === box );
	check( '...and not to the title, nor to the input of the link bar, nor to the field behind it', byClass( s.dialog(), 'nino-admin-dialog-title' )[0].focused !== true && tag( s.parts[0], 'input' )[0].focused !== true && s.parts[1].focused !== true );

	box.focus();
	fire( buttonOf( s.dialog(), 'Create thing' ), 'click' );
	check( '...and when the entry is made while the box had the focus, the box of the entry has it', s.record.creating() === false && s.parts[0].content.focused === true );

	const t = shaped( () => [ richField(), field() ] );

	t.record.create( { opener : t.opener } );
	fire( buttonOf( t.dialog(), 'Create and add another' ), 'click' );
	check( '...and so does the box of the blank form that takes the place of the one that was made', t.record.creating() === true && t.parts[0].content.focused === true );
}

{
	// A first field that is not shown does not take the focus: the next one that is shown does
	const attribute = shaped( () => [ hiddenGroup(), field() ] );

	attribute.record.create( { opener : attribute.opener } );
	check( 'a first field in a group with the hidden attribute is passed over: the next field has the focus', attribute.parts[1].focused === true && attribute.parts[0].children[0].focused !== true );

	const own = shaped( () => { const first = field(); first.hidden = true; return [ first, field() ] } );

	own.record.create( { opener : own.opener } );
	check( '...so is a field with the attribute itself', own.parts[1].focused === true );

	const styled = shaped( () => { const group = hiddenGroup(); group.hidden = false; group.style.display = 'none'; return [ group, field() ] } );

	styled.h.box.getComputedStyle = node => ( { display : node.style.display ?? 'block' } );
	styled.record.create( { opener : styled.opener } );
	check( '...so is one in a group that the style hides', styled.parts[1].focused === true && styled.parts[0].children[0].focused !== true );

	const folded = shaped( () => { const details = element('details'); details.appendChild( element('textarea') ); return [ details, field() ] } );

	folded.record.create( { opener : folded.opener } );
	check( '...so is one in a <details> that is closed', folded.parts[1].focused === true && folded.parts[0].children[0].focused !== true );

	const opened = shaped( () => { const details = element('details'); details.open = true; details.appendChild( element('textarea') ); return [ details, field() ] } );

	opened.record.create( { opener : opened.opener } );
	check( '...and one in a <details> that is open has it', opened.parts[0].children[0].focused === true );
}

{
	// A field that is locked does not take it: a rich text box that is not editable, a disabled input, a hidden or a file one
	const s = shaped( () => {
		const off = field();
		const file = field();
		const kept = element('input');

		off.disabled = true;
		file.type = 'file';
		kept.type = 'hidden';

		return [ richField( true ), off, file, kept, field() ];
	} );

	s.record.create( { opener : s.opener } );
	check( 'a rich text box that is not editable, a disabled input, one of a file and one that is hidden are passed over: the first field that is left has the focus', s.parts[4].focused === true );

	// Nothing to take it: the title, as an entry that has no field
	const none = shaped( () => [ hiddenGroup() ] );

	none.record.create( { opener : none.opener } );
	check( 'a form without a field that can take the focus gives it to the title, never to the page', byClass( none.dialog(), 'nino-admin-dialog-title' )[0].focused === true && none.h.doc.activeElement !== none.h.body );
}

{
	// The save of "Create and add another" runs and the person puts the focus on something else: it stays there. An element that is gone from the page, the field that the lock took
	// it from and the button that asked for the save are not such a move
	const moves = [
		[ 'the cross of the record', s => { buttonOf( s.dialog(), 'Close' ).focus(); return true } ],
		[ 'the head of the record', s => { byClass( s.dialog(), 'nino-admin-dialog-title' )[0].focus(); return true } ],
		[ 'an element that is gone from the page by then', s => { const gone = element('button'); s.h.page.appendChild( gone ); gone.focus(); s.h.page.removeChild( gone ); return false } ],
		[ 'the page, which a field that the lock disabled gave it to', s => { s.h.body.focus(); return false } ],
		[ 'an empty place of the form, which gives it to the dialog itself', s => { s.dialog().focus(); return false } ],
		[ 'another field of the form, which is drawn anew', s => { s.parts[1].focus(); return false } ],
	];

	moves.forEach( ( [ what, move ] ) => {

		const s = shaped( () => [ field(), field() ] );
		let stays = null;

		s.record.create( { opener : s.opener } );
		const answer = s.calls.answer;

		s.calls.answer = function( finished, row, ctx ) { stays = move( s ); answer( finished, row, ctx ) };
		s.parts[0].focus();
		fire( buttonOf( s.dialog(), 'Create and add another' ), 'click' );

		const at = s.h.doc.activeElement;

		if( stays === true )
			check( 'Create and add another: the focus that the person put on '+ what+ ' during the save stays there, and the blank form is drawn', s.record.creating() === true && s.rows().length === 61 && at !== null && at !== s.parts[0] && s.parts[0].focused !== true && s.parts[1].focused !== true );
		else
			check( 'Create and add another: with the focus on '+ what+ ' when the save is answered, the first field of the blank form has it', s.record.creating() === true && s.parts[0].focused === true );
	} );

	// A record that is only read has fields too, a rich text one among them: the focus is on its head
	const only = setup( false, { body : function() {
		const wrap = element('div');
		wrap.appendChild( richField() );
		wrap.appendChild( element('input') );
		return wrap;
	} } );

	only.record.open( 'r03', {} );
	check( 'a record that is only read gives the focus to its head, though its body holds a rich text field and an input', byClass( only.dialog(), 'nino-admin-dialog-title' )[0].focused === true && findAll( only.dialog(), el => el.focused === true ).length === 1 );

	// With the focus on the button that asked for the save, it goes to the first field of the blank form
	const t = shaped( () => [ field(), field() ] );

	t.record.create( { opener : t.opener } );
	buttonOf( t.dialog(), 'Create and add another' ).focus();
	fire( buttonOf( t.dialog(), 'Create and add another' ), 'click' );
	check( 'Create and add another with the focus on its own button: the first field of the blank form has it', t.record.creating() === true && t.parts[0].focused === true );
}

{
	// onClose: once the record is gone, whichever way it went; a step, a save and an opening are no closing
	const make = ( extra, edit ) => {
		const seen = [];
		const s = setup( edit ?? false, Object.assign( { onClose : () => seen.push( s.record.isOpen() === false && s.dialog() === null ? 'gone' : 'open' ) }, extra ?? {} ) );

		return Object.assign( s, { seen } );
	};

	const a = make( {}, true );

	a.record.open( 'r03', {} );
	fire( buttonOf( a.dialog(), 'Next' ), 'click' );
	typeInto( a.dialog(), 'Saved' );
	fire( buttonOf( a.dialog(), 'Save' ), 'click' );
	check( 'onClose is not called while the record is open: opening, a step to another entry and a save leave it be', a.seen.length === 0 && a.record.isOpen() === true );
	fire( buttonOf( a.dialog(), 'Close' ), 'click' );
	check( 'the cross calls onClose once, with the record gone', a.seen.join() === 'gone' );

	const b = make();

	b.record.open( 'r03', {} );
	escape( b.dialog() );
	check( 'Escape calls it once', b.seen.join() === 'gone' );

	const c = make();

	c.record.open( 'r03', {} );
	c.h.back();
	c.h.router.arrive();
	c.record.follow();
	check( 'Back calls it once', c.seen.join() === 'gone' );

	const d = make();

	d.record.open( 'r03', {} );
	d.h.box.location.hash = '#logs';
	d.h.hashchange();
	check( 'an address that leads to another panel calls it once', d.seen.join() === 'gone' );

	const e = make();

	e.record.open( 'r03', {} );
	fire( buttonOf( e.dialog(), 'Delete' ), 'click' );
	check( 'a deletion calls it once', e.record.isOpen() === false && e.seen.join() === 'gone' );

	const f = make( {}, true );

	f.record.open( 'r03', {} );
	typeInto( f.dialog(), 'Changed' );
	fire( buttonOf( f.dialog(), 'Close' ), 'click' );
	fire( tag( f.dialog(), 'button' )[1], 'click' );
	check( 'a question about unsaved input that is answered with Cancel keeps the record, and onClose is not called', f.record.isOpen() === true && f.seen.length === 0 );
	fire( buttonOf( f.dialog(), 'Close' ), 'click' );
	fire( tag( f.dialog(), 'button' )[0], 'click' );
	check( '...Discard closes it and calls it once', f.record.isOpen() === false && f.seen.join() === 'gone' );
}

// --- the address names the record on screen after a question that does not close it -------------------------------------------------------------

{
	// The Save of the question of the shell, asked for an address that was typed, meets a conflict, and the person answers Reload: the question is over, the record stays with the entry as
	// it is stored, and the address is the record's - the question is not left open for good, or no later move of the record would be asked about
	const s = setup( true );
	s.calls.answer = ( finished, row, ctx ) => finished( false, { conflict : true, error : 'It was changed by someone else.' } );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Mine' );
	s.h.box.history.pushState( null, '', '#submissions' );
	s.h.router.arrive();
	s.record.follow();
	fire( tag( s.dialog(), 'button' )[2], 'click' );
	check( 'a typed address of the directory over a record with input asks, and the Save of it meets a conflict: the question of the conflict stands on the record', s.calls.save.length === 1 && s.h.dialogs.filter( d => d.open ).length === 2 && tag( s.dialog(), 'button' ).map( b => b.textContent ).join() === '/_admin/common/conflict/reload,/_admin/common/label/cancel,/_admin/common/conflict/overwrite' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'Reload shows the entry as it is stored, in the record that stays open', s.record.isOpen() === true && s.h.dialogs.filter( d => d.open ).length === 1 && tag( s.first(), 'input' )[0].value === 'Item 3' && s.calls.reload.join() === 'r03' && s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	check( '...the address is the record\'s, not the directory\'s that was typed', s.h.hash() === '#submissions/submissions/r03' );
	check( '...and the question of the shell is over: input typed next is asked about when the record is left', s.h.dirty._asking === false && ( typeInto( s.first(), 'Next' ), escape( s.first() ), s.h.dialogs.filter( d => d.open ).length === 2 && buttonOf( s.dialog(), '/_admin/common/label/save' ) !== undefined ) );
}

{
	// The record of an entry that is gone is open on an entry that an address typed, with input; Back goes to the entry of another record, which the history holds as that record's. The Save
	// of the question says gone: the record closes and the other record opens - the close does not take the history back from the entry that Back chose (measured in Chromium: the shell
	// stayed on the directory with the other record on screen)
	const s = setup( true );
	s.calls.answer = ( finished, row ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};
	s.record.open( 'r09', {} );
	s.h.box.history.pushState( { nino : s.h.index() + 1 }, '', '#submissions/submissions/r05' );
	s.h.router.arrive();
	s.record.follow();
	check( 'an address typed names another entry: the record shows it, on an entry of the history that is not its own', s.record.key() === 'r05' && s.h.router.marked() === '' );
	typeInto( s.dialog(), 'Typed' );
	s.h.back();
	s.h.router.arrive();
	s.record.follow();
	check( 'Back to the entry of the other record asks about the input', s.record.key() === 'r05' && s.h.router.marked() === 'submissions' && buttonOf( s.dialog(), '/_admin/common/label/save' ) !== undefined );

	const before = s.h.went.length;

	fire( buttonOf( s.dialog(), '/_admin/common/label/save' ), 'click' );
	check( 'the Save says gone: the other record is on screen, and the address is its', s.record.key() === 'r09' && titleOf( s.first() ) === 'Item 9' && s.h.hash() === '#submissions/submissions/r09' && s.h.dialogs.filter( d => d.open ).length === 1 );
	check( '...the history was not taken back from the entry that Back chose', s.h.went.slice( before ).length === 0 );
}

{
	// The form of an entry that is being made holds input; an address typed asks, the Save is refused, and the address written back is the form's. The entry of the history that the typed
	// address made says the form's address as well: closing the form takes both off, or Back would open a blank form (measured in Chromium)
	const s = maker( { prefix : [] } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'x' );
	s.h.box.history.pushState( null, '', '#submissions' );
	s.h.router.arrive();
	s.record.follow();
	s.calls.answer = ( finished ) => finished( false, { error : 'The key is taken.' } );
	fire( tag( s.dialog(), 'button' )[2], 'click' );
	check( 'a typed address of the directory over the form with input asks, a Save that is refused keeps the form, with what was typed and its address', s.record.creating() === true && tag( s.first(), 'input' )[0].value === 'x' && s.h.hash() === '#submissions/submissions/@new' && s.h.entries.length === 3 );
	fire( buttonOf( s.first(), 'Close' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( '...closing it takes the entry of the form and the one that was typed off the history in one step', s.record.isOpen() === false && s.h.went.join() === '-2' );
}

{
	// A Reload that finds no entry ends the question of the shell as well
	const s = setup( true, { reload : ( key, finished ) => finished( null ) } );
	s.calls.answer = ( finished ) => finished( false, { conflict : true, error : 'It was changed by someone else.' } );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Mine' );
	s.h.box.history.pushState( null, '', '#submissions' );
	s.h.router.arrive();
	s.record.follow();
	fire( tag( s.dialog(), 'button' )[2], 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'a Reload that finds nothing leaves the record as it is and ends the question of the shell', s.record.isOpen() === true && tag( s.first(), 'input' )[0].value === 'Mine' && s.h.dirty._asking === false && s.h.hash() === '#submissions/submissions/r03' );
}

{
	// The question of the shell for a move to another panel: the Save answers gone, and the move is the shell's - the record writes no address and takes no step through the history
	const s = setup( true );
	s.calls.answer = ( finished, row ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );

	const before = s.h.went.length;
	let moved = 0;

	s.h.dirty.guard( [ 'submissions' ], () => { moved++ } );
	fire( buttonOf( s.dialog(), '/_admin/common/label/save' ), 'click' );
	check( 'a move to another panel, asked about, and a Save that answers gone: the record is closed and the move goes on', s.record.isOpen() === false && moved === 1 && s.h.dirty._asking === false );
	check( '...the record takes no step through the history and writes no address', s.h.went.length === before && s.h.hash() === '#submissions/submissions/r05' );
	check( '...and the save that was run for the question leaves its flag as it found it', s.h.dirty._forQuestion === false );
}

{
	// The form of an entry that is being made, over an address that another panel's move rewrote: closing takes the form's entry and the one behind it off in one step
	const s = maker( { prefix : [] } );
	s.record.create( { opener : s.opener } );
	typeAt( s.dialog(), 0, 'x' );
	// The shell asked about the move and the person said Cancel; the entry the typed address made says the directory's address
	s.h.box.history.pushState( null, '', '#submissions' );
	s.h.router.arrive();
	s.h.dirty.guard( [ 'submissions' ], () => {}, () => {} );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	fire( buttonOf( s.first(), 'Close' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'closing a form whose address was rewritten by the shell after a refused move takes both entries off the history', s.record.isOpen() === false && s.h.went.join() === '-2' );
}

{
	// A record on an entry of the history that is marked as a record's, after the one it added (Forward onto another record's entry): the cross takes one step
	const s = setup( true );
	s.record.open( 'r03', {} );
	s.h.box.history.pushState( { nino : s.h.index() + 1 }, '', '#submissions/submissions/r09' );
	s.h.router.arrive();
	s.record.follow();
	s.h.router.mark( 'submissions' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross of a record that stands on a marked entry takes that entry off, one step', s.record.isOpen() === false && s.h.went.join() === '-1' );
}

{
	// An entry of the history that a failed open added is not the entry of the record that an address opens next
	const s = setup( true );
	s.h.ui.confirm( 'big', { title : 'Reply', message : 'Send?', yes : 'Send', no : 'Cancel', onChoose : () => {} } );
	check( 'a record that cannot open, for another question stands open, says so', s.record.open( 'r03', {} ) === false && s.record.isOpen() === false );
	s.h.dialogs.filter( d => d.open ).forEach( d => d.close() );
	s.h.box.history.pushState( null, '', '#submissions/submissions/r05' );
	s.h.router.arrive();
	s.record.follow();
	check( 'the address opens the record', s.record.isOpen() === true && s.record.key() === 'r05' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( '...the cross writes the directory\'s address over its entry and takes no step: the failed open left no entry of the record\'s', s.record.isOpen() === false && s.h.went.length === 0 && s.h.hash() === '#submissions' );
}

{
	// The existing entry of the record's own, and the one a typed address left behind it: closing takes both off in one step
	const s = setup( true );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Changed' );
	s.h.box.history.pushState( null, '', '#submissions/submissions/nosuch' );
	s.h.router.arrive();
	s.record.follow();
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	fire( buttonOf( s.first(), 'Close' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	check( 'an entry that a record added, and the one an address that was typed left after it: the cross takes both off in one step', s.record.isOpen() === false && s.h.went.join() === '-2' );
}

{
	// A panel that closes its record because an address that was typed leads elsewhere, with nothing typed: no question was refused, the close takes no step through the history
	const s = setup( true );
	s.record.open( 'r03', {} );
	s.h.box.history.pushState( null, '', '#submissions/other' );
	s.h.router.arrive();
	s.record.close();
	check( 'a close for an address that was typed, with no question refused, takes no step through the history', s.record.isOpen() === false && s.h.went.length === 0 );
}

{
	// A record that was opened by a click, and an address typed that names another entry, which is shown: the cross writes the directory's address over that entry and takes nothing
	// off the history - the entry of the record that was shown first stays for Back (measured in Chromium)
	const s = setup( true );
	s.record.open( 'r03', {} );
	s.h.box.history.pushState( null, '', '#submissions/submissions/r05' );
	s.h.router.arrive();
	s.record.follow();
	check( 'the typed address shows the other entry', s.record.key() === 'r05' );
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross of the entry that a move that was made showed takes no step through the history, and the address is the directory\'s', s.record.isOpen() === false && s.h.went.length === 0 && s.h.hash() === '#submissions' );
}

{
	// A Reload whose answer comes after the record was closed shows nothing and throws nothing
	let late = null;
	const s = setup( true, { reload : ( key, finished ) => { late = finished } } );
	s.calls.answer = ( finished ) => finished( false, { conflict : true, error : 'It was changed by someone else.' } );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Mine' );
	fire( buttonOf( s.dialog(), 'Save' ), 'click' );
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	s.record.close();
	fire( tag( s.dialog(), 'button' )[0], 'click' );
	let thrown = null;
	try { late( { key : 'r03', name : 'Item 3' } ) } catch( error ) { thrown = error }
	check( 'the answer of a Reload that comes after the record was closed throws nothing', s.record.isOpen() === false && thrown === null );
}

{
	// The flag of a Save for the shell's question is not kept: the Save of the bar that answers gone after it closes the record as the cross does
	const s = setup( true );
	s.calls.answer = ( finished ) => finished( false, { error : 'The name is taken.' } );
	s.record.open( 'r05', {} );
	typeInto( s.dialog(), 'Typed' );
	s.h.dirty.guard( [ 'submissions' ], () => {}, () => {} );
	fire( buttonOf( s.dialog(), '/_admin/common/label/save' ), 'click' );
	check( 'a Save for the question that is refused leaves the record, and the flag of the save is not left set', s.record.isOpen() === true && s.h.dirty._forQuestion === false );
	s.calls.answer = ( finished, row ) => {
		s.directory.setRows( s.directory.rows().filter( r => r.key !== row.key ), { keep : true } );
		finished( false, { gone : true, error : 'It is gone.' } );
	};

	const before = s.h.went.length;

	fire( buttonOf( s.first(), 'Save' ), 'click' );
	check( 'the Save of the bar that answers gone closes the record as the cross does: one step through the history', s.record.isOpen() === false && s.h.went.slice( before ).join() === '-1' );
}

{
	// A question that ended without its move, and then a move that was made: the entries before the move that was made stay for Back, the cross takes none off
	const s = setup( true );
	s.record.open( 'r03', {} );
	typeInto( s.dialog(), 'Changed' );
	s.h.dirty.guard( [ 'submissions' ], () => {}, () => {} );
	fire( tag( s.dialog(), 'button' )[1], 'click' );
	typeInto( s.first(), 'Item 3' );
	check( 'a question that was answered with Cancel, and the input put back as it was: nothing is unsaved', s.h.dirty.isDirty( [ 'submissions' ] ) === false );
	s.h.box.history.pushState( null, '', '#submissions/submissions/r05' );
	s.h.router.arrive();
	s.record.follow();
	fire( buttonOf( s.dialog(), 'Close' ), 'click' );
	check( 'the cross after a move that was made takes no step through the history', s.record.isOpen() === false && s.h.went.length === 0 );
}

done();
