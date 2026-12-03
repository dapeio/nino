/**
 *	Nino						A compact filesystembased php framework
 *	nino-ui-rowmenu-js-smoke.js	DOM-light checks for the dialog that an entry of the menu of a row opens: the entry presses a button
 *								that the handler of the panel made, and the dialog gives the focus back to the menu button of the
 *								row - on Escape and on Cancel -, or, where the row was drawn anew while the dialog was open, to the
 *								name of the panel, as a button that stands in the row does.
 *
 *	Usage: node tests/nino-ui-rowmenu-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, load, documentOf, element, findAll, fire } = require( './harness.js' );

/** Nino.admin.js in a page whose dialogs open modally and close the way a browser's do */
function world() {

	const page = element('div');
	const dialogs = [];
	const doc = documentOf( page );

	doc.body = element('body');
	doc.createElement = function( tag ) {
		const created = element( tag );
		if( tag === 'dialog' ) {
			created.open = false;
			created.showModal = function() { created.open = true; created.modal = true };
			created.show = function() { created.open = true; created.modal = false };
			created.contains = function( node ) { return node !== null && ( node === created || findAll( created, el => el === node ).length > 0 ) };
			created.close = function() {
				if( created.open === false )
					return;
				created.open = false;
				fire( created, 'close' );
			};
			dialogs.push( created );
		}
		return created;
	};
	doc.addEventListener = function() {};
	doc.removeEventListener = function() {};

	const Nino = { events : { bindCallback : function() {} }, content : { getText : function( key ) { return key } } };
	const sandbox = { console : console, document : doc, Nino : Nino };

	sandbox.window = { Nino : Nino, matchMedia : function() { return { matches : false } } };
	load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

	return { ui : Nino.adminUi, dialogs : dialogs };
}

const buttons = dialog => findAll( dialog, el => el.tagName === 'BUTTON' );
const last = w => w.dialogs[w.dialogs.length - 1];

/** The Escape key: the keydown a dialog takes itself and, where nobody prevented it, the cancel event and the close that follows */
function escape( dialog ) {
	let prevented = false;
	fire( dialog, 'keydown', { key : 'Escape', preventDefault : function() { prevented = true } } );
	if( prevented === false ) {
		fire( dialog, 'cancel', { preventDefault : function() { prevented = true } } );
		if( prevented === false )
			dialog.close();
	}
	return dialog.open;
}

const asked = overrides => Object.assign( { title : 'Delete item', message : 'Delete it?', yes : 'Delete item', no : 'Cancel', onChoose : function() {} }, overrides );

/** A row of four actions in a panel: the table row, its cell, the actions; the handlers ask a question and give their own button as the opener, as a panel does */
function row() {

	const w = world();
	const pane = element('section');
	const title = element('h1');
	const table = element('table');
	const tr = element('tr');
	const cell = element('td');
	const own = {};

	pane.setAttribute( 'data-panel', 'files' );
	title.className = 'admin-panel-title';
	pane.appendChild( title );
	pane.appendChild( table );
	table.appendChild( tr );
	tr.appendChild( cell );

	[ 'a', 'b', 'c', 'd' ].forEach( name => { own[name] = w.ui.iconButton( 'x', name, function() { w.ui.confirm( 'destructive', asked( { opener : own[name] } ) ) }, { small : true } ) } );
	own.c.addEventListener( 'click', function() { own.seen = own.c.closest('tr') } );

	const actions = w.ui._rowActionsMenu( [ own.a, own.b, own.c, own.d ] );

	cell.appendChild( actions );

	return {
		w : w, table : table, tr : tr, title : title, actions : actions, own : own,
		menu : findAll( actions, el => el.getAttribute('aria-haspopup') === 'menu' )[0],
		items : findAll( actions, el => el.getAttribute('role') === 'menuitem' ),
	};
}

console.log( 'Nino.adminUi - the dialog of an entry of the menu of a row\n' );

{
	const r = row();

	r.items[0].click();
	check( 'an entry of the menu of a row opens the dialog of its button', r.w.dialogs.length === 1 && r.w.dialogs[0].open === true );
	check( 'the handler of the button asks where the button stands and finds the row', r.own.seen === r.tr );

	const holder = r.actions.children[3];
	check( 'while the dialog is open the button is in the row, in a span that is hidden', holder.hidden === true && holder.children.length === 1 && holder.children[0] === r.own.c );

	escape( r.w.dialogs[0] );
	check( 'Escape in that dialog gives the focus to the menu button of the row', r.w.dialogs[0].open === false && r.menu.focused === true );
	check( 'the button that was pressed has left the row once the dialog closed: the row holds the buttons it was made with and nothing hidden',
		findAll( r.actions, el => el === r.own.c || el === r.own.d ).length === 0 && r.actions.children.length === 4 && r.actions.children[3].children.length === 0 );

	check( 'the button has its own focus() back once the dialog closed', Object.prototype.hasOwnProperty.call( r.own.c, 'focus' ) === false );

	r.items[1].click();
	fire( buttons( last( r.w ) )[0], 'click' );
	check( 'Cancel gives it to the menu button of the row as well', last( r.w ).open === false && r.menu.focused === true );

	r.items[0].click();
	r.table.removeChild( r.tr );
	escape( last( r.w ) );
	check( 'a row that was drawn anew while the dialog was open: the focus goes to the name of the panel, as it does for a button of the row', last( r.w ).open === false && r.title.focused === true );
}

{
	// An entry whose handler opens no dialog: the button does not stay in the row
	const r = row();
	const quiet = r.own.d;

	quiet.listeners.click = [];
	r.items[1].click();
	check( 'an entry that opens no dialog leaves the row with exactly its buttons, and the button has its own focus()',
		r.w.dialogs.length === 0 && r.actions.children.length === 4 && r.actions.children[3].children.length === 0 && Object.prototype.hasOwnProperty.call( quiet, 'focus' ) === false );
}

{
	const r = row();

	fire( r.own.a, 'click' );
	escape( last( r.w ) );
	check( 'a button that stands in the row gets the focus back itself, and the menu button does not take it', last( r.w ).open === false && r.own.a.focused === true && r.menu.focused === false );
}

done();
