/**
 *	Nino										A compact filesystembased php framework
 *	nino-ui-dialog-js-smoke.js	DOM-light checks for the dialogs of the workbench's
 *															scripts: Nino.adminUi.confirm() with its title and its
 *															typed word, formDialog(), pickDialog() and
 *															propertiesDialog() - four dialogs on the one
 *															choiceDialog().
 *
 *															Pinned: that a question cannot be asked without a
 *															title, that the typed word locks the way on, the order
 *															and the kinds of the answers and where the focus opens,
 *															that a form does not send what has a field error and does
 *															not close with what was typed in it without a question,
 *															that a list shows a search only from a number of items,
 *															that the properties sheet has one button and hands every
 *															change to its caller at once, that the focus goes back to
 *															what asked, that the sizes are classes made of tokens,
 *															and, in the source of every panel, that each question
 *															that is asked has a title; that a form takes every field
 *															of the family (a tick, a list of ticks, the languages, a
 *															file, code, a moment), that a question lists what it is
 *															about as text, and that a modal dialog keeps the Tab key
 *															and makes the rest of the page inert; that an opener
 *															is an element, anything with a focus() or a function
 *															answered when the dialog closes, and that what is no
 *															longer in the page gives the focus to the name of the
 *															panel; that onClose is called once on every way out
 *															with the answer; that a required select is checked in
 *															a form and a number field takes step, limits and unit;
 *															that Enter sends a form and answers a question with a
 *															word to type as it saves a record - in a one-line
 *															field, not held, composed or with Ctrl, Cmd or Alt.
 *
 *	Usage: node tests/nino-ui-dialog-js-smoke.js
 */

'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { check, done, load, documentOf, element, findAll, fire, source } = require( './harness.js' );


// --- the page --------------------------------------------------------------

/**
 *	Nino.admin.js in a page whose dialogs open modally and close the way a browser's do
 *
 *	@param		{Object}		[shell]			What the page has of Nino.admin
 *
 *	@return		{Object}
 */
function world( shell, options ) {

	options = options || {};

	const dialogs = [];
	const pending = [];
	const page = element('div');
	const Nino = {
		events : { bindCallback : function() {} },
		content : { getText : function( key ) { return key } },
	};

	if( shell !== undefined )
		Nino.admin = shell;

	const doc = documentOf( page );
	doc.body = element('body');
	doc.createElement = function( tag ) {
		const created = element( tag );
		if( tag === 'dialog' ) {
			created.open = false;
			if( options.noDialog !== true ) {
				created.showModal = function() { created.open = true; created.modal = true };
				created.show = function() { created.open = true; created.modal = false };
			}
			created.contains = function( node ) { return node !== null && ( node === created || findAll( created, el => el === node ).length > 0 ) };
			// A browser says that a dialog was closed a moment after close(), as a task of its own: with deferClose the event waits for flush()
			created.close = function() {
				if( created.open === false )
					return;
				created.open = false;
				if( options.deferClose === true )
					pending.push( created );
				else
					fire( created, 'close' );
			};
			dialogs.push( created );
		}
		return created;
	};

	const keys = [];
	const ups = [];
	doc.addEventListener = function( name, fn ) { if( name === 'keydown' ) keys.push( fn ); else if( name === 'keyup' ) ups.push( fn ) };
	doc.removeEventListener = function( name, fn ) {
		const list = name === 'keyup' ? ups : keys;
		const at = list.indexOf( fn );
		if( at !== -1 )
			list.splice( at, 1 );
	};

	const sandbox = { console : console, document : doc, Nino : Nino };
	sandbox.window = { Nino : Nino, matchMedia : function() { return { matches : options.wide === true } }, confirm : options.confirm ?? function() { throw new Error('a dialog of the design system is not the browser\'s confirm') } };
	load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

	return { ui : Nino.adminUi, dialogs : dialogs, doc : doc, keys : keys, ups : ups, body : doc.body, sandbox : sandbox, flush : function() { pending.splice( 0 ).forEach( dialog => fire( dialog, 'close' ) ) } };
}

const buttons = dialog => findAll( dialog, el => el.tagName === 'BUTTON' );
const tag = ( dialog, name ) => findAll( dialog, el => el.tagName === name.toUpperCase() );
const last = w => w.dialogs[w.dialogs.length - 1];

/** The Escape key: the keydown a dialog with a guard takes itself and, where nobody prevented it, the cancel event and the close that follows. Answers whether the dialog is still open */
function escape( dialog, press, cancelable ) {
	let prevented = false;
	fire( dialog, 'keydown', Object.assign( { key : 'Escape', preventDefault : function() { prevented = true } }, press ?? {} ) );
	if( prevented === false ) {
		// A cancel that a browser does not let be cancelled (the second Escape in a row, nothing done in between) closes the dialog whatever the listener says
		fire( dialog, 'cancel', { cancelable : cancelable !== false, preventDefault : function() { if( cancelable !== false ) prevented = true } } );
		if( prevented === false )
			dialog.close();
	}
	return dialog.open;
}

// The name of what a call throws: the script runs in a context of its own, whose TypeError is not this one's
function thrown( fn ) {
	try {
		fn();
	} catch( error ) {
		return error.name;
	}
	return null;
}

const asked = ( overrides ) => Object.assign( { title : 'Delete item', message : 'Delete it?', yes : 'Delete item', no : 'Cancel', onChoose : function() {} }, overrides );

console.log('Nino.adminUi dialogs - confirm, formDialog, pickDialog, propertiesDialog\n');


// --- confirm(): the title ---------------------------------------------------

{
	const w = world();
	const options = asked();
	delete options.title;
	check( 'a question without a title is a TypeError, and nothing was opened', thrown( () => w.ui.confirm( 'destructive', options ) ) === 'TypeError' && w.dialogs.length === 0 );

	const quiet = world( { mode : { policy : function() { return { ask : false, note : '' } } } } );
	check( '...also where the shell would not ask: the mistake is in the call', thrown( () => quiet.ui.confirm( 'big', Object.assign( asked(), { title : '' } ) ) ) === 'TypeError' );

	w.ui.confirm( 'destructive', asked() );
	const heading = tag( w.dialogs[0], 'h2' );
	check( 'the title is the heading that names the dialog', heading.length === 1 && heading[0].textContent === 'Delete item' && w.dialogs[0].attributes['aria-labelledby'] === heading[0].id );
}


// --- confirm(): the answers -------------------------------------------------

{
	const w = world();
	w.ui.confirm( 'destructive', asked() );
	const row = buttons( w.dialogs[0] );
	check( 'the answers stand in one row, Cancel at the left and the way on at the far right, which is the one dangerous answer',
		row.map( b => b.className ).join() === 'nino-admin-btn-secondary,nino-admin-btn-danger' && findAll( w.dialogs[0], el => el.className === 'nino-admin-dialog-actions' )[0].children.length === 2 );
	check( '...and the way on is named as the title is, the answer that does nothing opens with the focus', row[1].textContent === 'Delete item' && row[0].focused === true );
	w.dialogs[0].close();

	w.ui.confirm( 'big', asked() );
	const calm = buttons( w.dialogs[1] );
	check( 'a question that is not about something that goes has a primary way on, and it has the focus', calm.map( b => b.className ).join() === 'nino-admin-btn-secondary,nino-admin-btn-primary' && calm[1].focused === true );
	w.dialogs[1].close();
}


// --- confirm(): typed -------------------------------------------------------

{
	const w = world( { mode : { policy : function() { return { ask : false, note : '' } } } } );
	const answers = [];
	const returned = w.ui.confirm( 'destructive', asked( { typed : 'legal', onChoose : ok => answers.push( ok ) } ) );
	check( 'a question with a word to type is asked where the shell would not ask it', returned === true && w.dialogs.length === 1 && answers.length === 0 );

	const dialog = w.dialogs[0];
	const field = tag( dialog, 'input' )[0];
	const row = buttons( dialog );
	check( 'the way on is locked and the field has the focus', row[1].disabled === true && field.focused === true );

	field.value = 'lega';
	fire( field, 'input' );
	check( '...it stays locked for a word that is not the one', row[1].disabled === true );
	field.dispatchEvent( { type : 'keydown', key : 'Enter', bubbles : true, preventDefault : function() {} } );
	check( '...and Enter in the field does not go on either', dialog.open === true && answers.length === 0 );

	field.value = ' legal ';
	fire( field, 'input' );
	check( 'the word, with the blanks around it dropped, opens it', row[1].disabled === false );
	fire( row[1], 'click' );
	check( '...and the way on answers yes', answers.join() === 'true' && dialog.open === false );

	const plain = world();
	plain.ui.confirm( 'destructive', asked() );
	check( 'a question with no word has no field', tag( plain.dialogs[0], 'input' ).length === 0 );
}


// --- formDialog(): what is wrong stays at the field -------------------------

{
	const w = world();
	const sent = [];
	const opener = element('button');
	opener.focus();
	w.doc.activeElement = opener;

	const fields = [
		{ key : 'name', label : 'Name', required : true },
		{ key : 'kind', label : 'Kind', type : 'select', options : [ { value : 'a', label : 'A' }, { value : 'b', label : 'B' } ], value : 'a' },
	];
	w.ui.formDialog( { title : 'Duplicate theme', fields : fields, submit : 'Duplicate theme', cancel : 'Cancel', onSubmit : ( values, ctl ) => sent.push( { values : values, ctl : ctl } ) } );

	const dialog = w.dialogs[0];
	const name = tag( dialog, 'input' )[0];
	const row = buttons( dialog );
	check( 'the dialog is a form of the middle size, its first field has the focus, and Cancel stands at the left of the primary way on',
		/nino-admin-dialog--form/.test( dialog.className ) && name.focused === true && row.map( b => b.className ).join() === 'nino-admin-btn-secondary,nino-admin-btn-primary' );

	tag( dialog, 'select' )[0].focus();
	fire( row[1], 'click' );
	check( 'a send with a required field empty sends nothing: the dialog stays, the field is marked and says why at the field, and has the focus',
		sent.length === 0 && dialog.open === true && name.attributes['aria-invalid'] === 'true' && tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' ).length === 1
		&& name.attributes['aria-describedby'] === tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' )[0].id && name.focused === true );

	name.value = 'Copy';
	fire( name, 'input' );
	name.dispatchEvent( { type : 'keydown', key : 'Enter', bubbles : true, preventDefault : function() {} } );
	check( 'Enter in a field sends what is typed, once, and the sentences of the refusal before are gone',
		sent.length === 1 && sent[0].values.name === 'Copy' && sent[0].values.kind === 'a' && tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' ).length === 0 );
	check( '...the dialog stays open until the caller says so, and cannot be sent again meanwhile', dialog.open === true && row[1].disabled === true );

	fire( row[1], 'click' );
	check( '...a second press is not a second send', sent.length === 1 );

	sent[0].ctl.fail( 'name', 'Name is taken.' );
	check( 'what the server refuses is said at the field, the dialog is open and can be sent again', dialog.open === true && name.attributes['aria-invalid'] === 'true' && row[1].disabled === false && name.focused === true );

	sent[0].ctl.close();
	check( 'close() from the caller closes it, and the focus goes back to what asked', dialog.open === false && opener.focused === true );
}


// --- formDialog() and confirm(): which Enter is the main button ---------------------------------------------------------------------------------------
// The rule of the form of a record: Enter in a one-line field, with Shift too. The stand-in has no implicit submission of a browser: what it can see is the
// keydown that reaches the form from the control, and whether anybody on the way took it

/** A key pressed on a control: whether it was taken from the browser */
function press( target, event ) {
	let taken = false;
	target.dispatchEvent( Object.assign( { type : 'keydown', key : 'Enter', bubbles : true, get defaultPrevented() { return taken }, preventDefault : function() { taken = true } }, event ?? {} ) );
	return taken;
}

/** A form in a dialog of a one-line field, a select, a tick and a field with a (?), whose send is idle at once */
function keyed() {
	const w = world();
	const sent = [];
	w.ui.formDialog( { title : 'Copy', fields : [
		{ key : 'name', label : 'Name', value : 'x' },
		{ key : 'kind', label : 'Kind', type : 'select', options : [ { value : 'a', label : 'A' } ], value : 'a' },
		{ key : 'tick', label : 'Tick', type : 'check', value : false },
		{ key : 'about', label : 'About', help : 'What it is' },
	], submit : 'Copy', cancel : 'Cancel', onSubmit : ( values, ctl ) => { sent.push( values ); ctl.idle() } } );
	const form = tag( w.dialogs[0], 'form' )[0];
	return { sent : sent, form : form, name : tag( form, 'input' )[0], select : tag( form, 'select' )[0], tick : tag( form, 'input' ).find( el => el.type === 'checkbox' ), help : tag( form, 'button' )[0] };
}

{
	const f = keyed();
	const taken = [ press( f.name, { isComposing : true, keyCode : 229 } ), press( f.name, { keyCode : 229 } ), press( f.name, { isComposing : true } ), press( f.name, { ctrlKey : true } ), press( f.name, { metaKey : true } ), press( f.name, { altKey : true } ) ];
	check( 'in a form in a dialog, Enter that confirms a composition and Enter with Ctrl, Cmd or Alt send nothing and are left to the browser', f.sent.length === 0 && taken.every( value => value === false ) );

	check( '...a held Enter sends nothing either, and is taken: the browser would submit a form of one field at every repeat', press( f.name, { repeat : true } ) === true && f.sent.length === 0 );

	const left = [ press( f.select ), press( f.tick ), press( f.help ) ];
	check( '...Enter in a select, on a tick and on a button of the form sends nothing and leaves the key to them', f.tick !== undefined && f.help !== undefined && f.sent.length === 0 && left.every( value => value === false ) );

	let own = false;
	fire( f.form, 'keydown', { key : 'Enter', defaultPrevented : true, target : f.name, preventDefault : function() { own = true } } );
	check( '...an Enter that a field took itself sends nothing', f.sent.length === 0 && own === false );

	// A held Enter in a text of several lines is its own line break: it is not taken and sends nothing
	let kept = false;
	fire( f.form, 'keydown', { key : 'Enter', repeat : true, target : { tagName : 'TEXTAREA', type : 'textarea' }, preventDefault : function() { kept = true } } );
	check( '...a held Enter in a text of several lines is not taken and sends nothing', f.sent.length === 0 && kept === false );

	check( '...and Enter and Shift+Enter in the one-line field send, each once, and take the key', press( f.name ) === true && press( f.name, { shiftKey : true } ) === true && f.sent.length === 2 );
}

{
	const w = world();
	const answers = [];
	w.ui.confirm( 'destructive', asked( { typed : 'legal', onChoose : ok => answers.push( ok ) } ) );
	const field = tag( w.dialogs[0], 'input' )[0];
	field.value = 'legal';
	fire( field, 'input' );
	const taken = [ press( field, { repeat : true } ), press( field, { isComposing : true, keyCode : 229 } ), press( field, { ctrlKey : true } ), press( field, { metaKey : true } ), press( field, { altKey : true } ) ];
	check( 'in a question with a word to type, a held Enter, one that confirms a composition and one with Ctrl, Cmd or Alt answer nothing and are left to the browser', answers.length === 0 && w.dialogs[0].open === true && taken.every( value => value === false ) );
	let own = false;
	fire( field, 'keydown', { key : 'Enter', defaultPrevented : true, target : field, preventDefault : function() { own = true } } );
	check( '...and so does an Enter that the field took itself', answers.length === 0 && own === false );
	check( '...and Enter answers yes', press( field ) === true && answers.join() === 'true' );
}


// --- formDialog(): a field may show an example of what is typed ---------------

{
	const w = world();
	w.ui.formDialog( { title : 'Colour', fields : [
		{ key : 'hex', label : 'Colour', placeholder : '#ffffff' },
		{ key : 'note', label : 'Note', type : 'code', placeholder : '{ }' },
		{ key : 'plain', label : 'Plain' },
	], submit : 'Save', cancel : 'Cancel', onSubmit : () => {} } );

	const dialog = w.dialogs[0];
	check( 'a text field shows the example it was given, one without has none', tag( dialog, 'input' )[0].placeholder === '#ffffff' && !tag( dialog, 'input' )[1].placeholder );
	check( '...and so does a field of code', tag( dialog, 'textarea' )[0].placeholder === '{ }' );
}


// --- formDialog(): a tick and a field of code read their control whatever the field says about itself ------------------
// The control of a label is built in and read only, and where the field has a help it is the element of the `for` - which is null until the label hangs in the page

{
	// The way on: the button of the primary kind - a field with a help has a button of its own in the dialog, so the row is not counted by place
	const main = dialog => buttons( dialog ).filter( b => b.className === 'nino-admin-btn-primary' )[0];
	const variants = [
		[ 'a tick', {} ], [ 'a tick with a help', { help : 'Help' } ], [ 'a tick with a note', { note : 'Note' } ],
		[ 'a required tick', { required : true } ], [ 'a required tick with a help', { help : 'Help', required : true } ],
	];

	variants.forEach( function( variant ) {
		const w = world();
		const sent = [];
		let opened = true;

		try {
			w.ui.formDialog( { title : 'Field', fields : [ Object.assign( { key : 'on', type : 'check', label : 'On', value : variant[1].required === true }, variant[1] ) ], submit : 'Save', cancel : 'Cancel', onSubmit : values => sent.push( values ) } );
		}
		catch( error ) {
			opened = false;
		}

		const dialog = w.dialogs[0];

		check( variant[0]+ ' in a form dialog opens, and what a person ticks is what is sent', opened === true && ( () => {
			const box = tag( dialog, 'input' ).filter( input => input.type === 'checkbox' )[0];
			// A tick that is required must be ticked to be sent: it starts off and is ticked, the others start on and are cleared
			box.checked = variant[1].required !== true ? false : true;
			fire( main( dialog ), 'click' );
			return box !== undefined && sent.length === 1 && sent[0].on === box.checked;
		} )() );
	} );

	const w = world();
	const sent = [];
	let opened = true;

	try {
		w.ui.formDialog( { title : 'Field', fields : [ { key : 'json', type : 'code', label : 'Json', help : 'Help', value : '{ }' } ], submit : 'Save', cancel : 'Cancel', onSubmit : values => sent.push( values ) } );
	}
	catch( error ) {
		opened = false;
	}

	check( 'a field of code with a help in a form dialog opens, and what is typed is what is sent', opened === true && ( () => {
		tag( w.dialogs[0], 'textarea' )[0].value = '{ "a" : 1 }';
		fire( main( w.dialogs[0] ), 'click' );
		return sent.length === 1 && sent[0].json === '{ "a" : 1 }';
	} )() );

	// The stand-in is as the browser is: the control of a label cannot be written, and is null for a `for` that no page holds
	const label = element('label');
	const input = element('input');
	label.appendChild( input );
	label.setAttribute( 'for', 'x' );
	input.id = 'x';
	check( 'a label of the stand-in has the control of a browser: read only, null while it hangs nowhere, the element of its `for` once it hangs somewhere',
		label.control === null && ( () => { try { label.control = input } catch( error ) {} return label.control === null } )() && ( () => { const page = element('div'); page.appendChild( label ); return label.control === input } )() );
}


// --- formDialog(): what was typed is not thrown away silently ---------------

{
	const w = world();
	const cancelled = [];
	w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {}, onCancel : () => cancelled.push( 'cancel' ) } );
	const dialog = w.dialogs[0];

	check( 'a form that was not changed closes on Escape without a question', escape( dialog ) === false && dialog.open === false && w.dialogs.length === 1 && cancelled.length === 1 );

	w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {}, onCancel : () => cancelled.push( 'cancel' ) } );
	const second = last( w );
	const field = tag( second, 'input' )[0];
	field.value = 'Other';
	fire( field, 'input' );

	check( 'a form with something typed in it is kept open by Escape, and a question stands on it', escape( second ) === true && second.open === true && w.dialogs.length === 3 && w.dialogs[2].open === true );

	const question = w.dialogs[2];
	check( '...the question has a title, the answer that discards is the dangerous one at the far right and the focus is on the other', tag( question, 'h2' ).length === 1
		&& buttons( question ).map( b => b.className ).join() === 'nino-admin-btn-secondary,nino-admin-btn-danger' && buttons( question )[0].focused === true );
	question.close();
	check( '...Cancel keeps the form as it was, with what was typed', second.open === true && field.value === 'Other' && cancelled.length === 1 && w.ui._choiceOpen === true );

	// The question goes again from the button Cancel of the form
	fire( buttons( second )[0], 'click' );
	fire( buttons( last( w ) )[1], 'click' );
	check( '...and discarding closes the form, and says it was cancelled', second.open === false && cancelled.length === 2 && w.ui._choiceOpen === false );

	// A field that was typed into and typed back is not a change
	w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {} } );
	const third = last( w );
	const again = tag( third, 'input' )[0];
	again.value = 'Basement';
	fire( again, 'input' );
	again.value = 'Base';
	fire( again, 'input' );
	check( '...a field typed in and put back is no change', escape( third ) === false && third.open === false );

}


// --- pickDialog() ------------------------------------------------------------

{
	const w = world();
	const items = n => Array.from( { length : n }, ( _, at ) => ( { value : 'v'+ at, label : 'Item '+ at, description : 'Line '+ at } ) );
	const picked = [];

	w.ui.pickDialog( { title : 'Insert block', items : items( w.ui.PICK_SEARCH_FROM - 1 ), search : 'Search blocks', cancel : 'Cancel', onChoose : v => picked.push( v ) } );
	check( 'a short list has no search, and the focus opens on its first item', tag( w.dialogs[0], 'input' ).length === 0 && buttons( w.dialogs[0] )[0].focused === true );
	w.dialogs[0].close();

	w.ui.pickDialog( { title : 'Insert block', items : items( w.ui.PICK_SEARCH_FROM ), search : 'Search blocks', cancel : 'Cancel', onChoose : v => picked.push( v ) } );
	const dialog = w.dialogs[1];
	const search = tag( dialog, 'input' )[0];
	check( 'from the number of items on there is a search, named for a screen reader, and it has the focus', search !== undefined && search.focused === true && search.attributes['aria-label'] === 'Search blocks' );
	check( '...the dialog is a wide one and has Cancel alone to answer with', /nino-admin-dialog--wide/.test( dialog.className ) && buttons( dialog ).filter( b => b.className === 'nino-admin-btn-secondary' ).length === 1 );

	search.value = 'item 3';
	fire( search, 'input' );
	const shown = buttons( dialog ).filter( b => b.className === 'nino-admin-pick-item' && b.hidden === false );
	check( 'the search keeps the items that have the words', shown.length === 1 && shown[0].children[0].textContent === 'Item 3' );

	search.dispatchEvent( { type : 'keydown', key : 'Enter', bubbles : true, preventDefault : function() {} } );
	check( 'Enter in the search picks the first that is left, the dialog closes, and the caller gets its value once', picked.join() === 'v3' && dialog.open === false );

	w.ui.pickDialog( { title : 'Insert block', items : items( 2 ), cancel : 'Cancel', onChoose : v => picked.push( v ), onCancel : () => picked.push( 'none' ) } );
	escape( last( w ) );
	check( 'Escape picks nothing and says so', picked.join() === 'v3,none' );
}


// --- pickDialog(): groups and pictures ----------------------------------------

{
	const cls = ( el, name ) => String( el.className ).split(' ').includes( name );
	const withRects = () => {
		const w = world();
		const make = w.doc.createElement;
		// A layout the document has none of: the tiles stand in a row of four for each group, a group under the one before it
		w.doc.createElement = tag => Object.assign( make( tag ), { getBoundingClientRect : function() { return this.rect ?? { top : 0, left : 0, width : 0, height : 0 } } } );
		return w;
	};
	const three = ( extra ) => [ 'Alpha', 'Beta', 'Gamma' ].flatMap( ( group, g ) => Array.from( { length : 4 }, ( _, at ) => Object.assign( { value : group[0]+ at, label : group[0]+ at+ ' tile', group : group }, extra ? extra( g, at ) : {} ) ) );
	const open = ( w, items, extra ) => { w.ui.pickDialog( Object.assign( { title : 'Pick', items : items, search : 'Search', cancel : 'Cancel', onChoose : () => {} }, extra || {} ) ); return last( w ) };
	const layOut = ( dialog ) => {
		const groups = findAll( dialog, el => cls( el, 'nino-admin-pick-set' ) );
		groups.forEach( ( set, g ) => set.children.forEach( ( tile, at ) => { tile.rect = { top : g * 200, left : at * 100, width : 90, height : 90 } } ) );
	};
	const rowsOf = dialog => findAll( dialog, el => cls( el, 'nino-admin-pick-item' ) );
	const key = ( node, name ) => { const event = { prevented : false }; node.dispatchEvent( { type : 'keydown', bubbles : true, key : name, preventDefault : function() { event.prevented = true } } ); return event };

	// Without a group or a picture on any item the dialog is the list it was: the rows stand in the list itself, with nothing else around them
	const plain = open( world(), Array.from( { length : 3 }, ( _, at ) => ( { value : at, label : 'Item '+ at } ) ) );
	const plainList = findAll( plain, el => cls( el, 'nino-admin-pick-list' ) )[0];
	check( 'without a group or a picture on any item the rows stand in the list as they did: buttons of one class, no heading, no group, no picture', plainList.className === 'nino-admin-pick-list' && plainList.children.length === 3 && plainList.children.every( el => el.tagName === 'BUTTON' && el.className === 'nino-admin-pick-item' )
		&& findAll( plain, el => el.tagName === 'H3' || el.tagName === 'IMG' || el.getAttribute('role') === 'group' ).length === 0 );

	const w = withRects();
	const dialog = open( w, three() );
	const groups = findAll( dialog, el => el.getAttribute('role') === 'group' );
	check( 'items of a group stand under one heading, in the order the groups first appear, each group a role="group" that its heading names',
		groups.length === 3 && groups.every( box => box.children[0].tagName === 'H3' && box.getAttribute('aria-labelledby') === box.children[0].id ) && groups.map( box => box.children[0].textContent ).join() === 'Alpha,Beta,Gamma'
		&& groups.every( box => box.children[1].children.length === 4 ) && findAll( groups[1], el => cls( el, 'nino-admin-pick-item' ) ).map( el => el.children[0].textContent ).join() === 'B0 tile,B1 tile,B2 tile,B3 tile' );
	check( '...a group comes of the first item that has it, however the items are mixed; an item with no group stands under no heading and the rows stay buttons',
		( () => { const mixed = open( world(), [ { value : 1, label : 'A1', group : 'Alpha' }, { value : 2, label : 'Free' }, { value : 3, label : 'B1', group : 'Beta' }, { value : 4, label : 'A2', group : 'Alpha' } ] );
			const boxes = findAll( mixed, el => cls( el, 'nino-admin-pick-group' ) ); return boxes.length === 3 && boxes[0].getAttribute('role') === 'group' && boxes[1].getAttribute('role') === null && findAll( boxes[0], el => cls( el, 'nino-admin-pick-item' ) ).length === 2 && rowsOf( mixed ).every( el => el.tagName === 'BUTTON' ) } )() );

	const tiled = open( world(), three( ( g, at ) => ( at === 0 ? { image : '/img/'+ g+ '.webp' } : {} ) ) );
	const faces = findAll( tiled, el => cls( el, 'nino-admin-pick-image' ) );
	const pictures = findAll( tiled, el => el.tagName === 'IMG' );
	check( 'with a picture on an item every item is a tile with a face of its own, the picture is decoration that loads when it comes near, and an item with none has the face alone',
		faces.length === 12 && rowsOf( tiled ).every( el => cls( el, 'nino-admin-pick-item--tile' ) && cls( el.children[0], 'nino-admin-pick-image' ) ) && pictures.length === 3 && pictures.every( img => img.alt === '' && img.loading === 'lazy' )
		&& pictures.every( img => img.parentNode.getAttribute('aria-hidden') === 'true' ) && faces.filter( face => face.children.length === 0 ).length === 9 );
	check( '...and a list with groups and no picture has no tiles', rowsOf( dialog ).every( el => cls( el, 'nino-admin-pick-item--tile' ) === false ) && findAll( dialog, el => cls( el, 'nino-admin-pick-list--tiles' ) ).length === 0 );

	const grid = open( withRects(), three( ( g, at ) => ( { image : '/i/'+ g+ at } ) ) );
	layOut( grid );
	const tiles = rowsOf( grid );
	const at = ( index ) => tiles[index];
	tiles[1].focus();
	key( tiles[1], 'ArrowRight' );
	const right = at( 2 ).focused === true;
	key( at( 2 ), 'ArrowLeft' );
	const left = at( 1 ).focused === true;
	key( at( 1 ), 'ArrowDown' );
	const down = at( 5 ).focused === true;
	key( at( 5 ), 'ArrowDown' );
	const downAgain = at( 9 ).focused === true;
	key( at( 9 ), 'ArrowDown' );
	const stays = at( 9 ).focused === true;
	key( at( 9 ), 'ArrowUp' );
	const up = at( 5 ).focused === true;
	key( at( 5 ), 'ArrowRight' ); key( at( 6 ), 'ArrowRight' ); key( at( 7 ), 'ArrowRight' );
	const over = at( 8 ).focused === true;
	key( at( 8 ), 'Home' );
	const home = at( 0 ).focused === true;
	key( at( 0 ), 'End' );
	check( 'the arrows walk the tiles in every direction - along a row and, at its end, on to the next group; up and down to the tile over or under; Home and End to the ends - and the groups are no stops',
		right && left && down && downAgain && stays && up && over && home && at( 11 ).focused === true );
	tiles[1].focus();
	key( tiles[1], 'ArrowUp' );
	check( 'Up from the first line goes to the search, and every row is a button, which Enter and Space press', findAll( grid, el => el.type === 'search' )[0].focused === true && tiles.every( el => el.tagName === 'BUTTON' ) );

	// the search hides a group that has nothing left, and its heading
	const searched = open( world(), three() );
	const box = findAll( searched, el => el.type === 'search' )[0];
	box.value = 'b2';
	fire( box, 'input' );
	const boxes = findAll( searched, el => cls( el, 'nino-admin-pick-group' ) );
	check( 'the search hides a group that has nothing left, heading and all, and shows it again when the words go', boxes.map( el => el.hidden ).join() === 'true,false,true' && ( box.value = '', fire( box, 'input' ), boxes.every( el => el.hidden === false ) ) );
}


// --- propertiesDialog() -----------------------------------------------------

{
	const w = world();
	const opener = element('button');
	w.doc.activeElement = opener;
	const changes = [];
	const closed = [];

	w.ui.propertiesDialog( {
		title : 'Button Contact',
		close : 'Close',
		onChange : ( key, value ) => changes.push( key+ '='+ value ),
		onClose : () => closed.push( 'closed' ),
		sections : [
			{ key : 'content', label : 'Content', fields : [ { key : 'text', label : 'Text', value : 'Hello' } ] },
			{ key : 'layout', label : 'Layout', content : () => element('div') },
		],
	} );

	const dialog = w.dialogs[0];
	const close = buttons( dialog ).filter( b => b.className.indexOf( 'nino-admin-btn-' ) === 0 );
	check( 'the sheet has exactly one button of its own, Close, and no primary or dangerous one', close.length === 1 && close[0].className === 'nino-admin-btn-secondary' && close[0].textContent === 'Close' );
	check( '...it stands at the right over the whole height, as its own size', /nino-admin-dialog--sheet/.test( dialog.className ) && dialog.className.indexOf('--form') === -1 );

	const text = tag( dialog, 'input' )[0];
	check( 'the focus opens on the first field of the section that is open', text.focused === true );

	text.value = 'Hi';
	fire( text, 'input' );
	check( 'a change is handed to the caller at once, with nothing to press', changes.join() === 'text=Hi' && dialog.open === true );

	escape( dialog );
	check( 'Escape closes it without a question - the values are the caller\'s already - and the focus goes back to what asked', dialog.open === false && closed.length === 1 && opener.focused === true );
}


// --- typed: what is typed goes to the caller -----------------------------------

{
	const w = world();
	const got = [];
	w.ui.confirm( 'destructive', asked( { typed : 'legal', onChoose : ( ok, word ) => got.push( [ ok, word ] ) } ) );
	const dialog = w.dialogs[0];
	const field = tag( dialog, 'input' )[0];
	field.value = '  legal ';
	fire( field, 'input' );
	fire( buttons( dialog )[1], 'click' );
	check( 'the word that was typed, as typed and without the blanks around it, is the second argument of onChoose', got.length === 1 && got[0][0] === true && got[0][1] === 'legal' );

	const plain = world();
	const answers = [];
	plain.ui.confirm( 'destructive', asked( { onChoose : ( ok, word ) => answers.push( [ ok, word ] ) } ) );
	fire( buttons( plain.dialogs[0] )[1], 'click' );
	check( '...and a question with no word has none to hand over', answers.length === 1 && answers[0][1] === undefined );

	const text = findAll( dialog, el => el.tagName === 'P' && el.id === 'nino-admin-choice-text' )[0];
	check( 'the dialog with a word to type is described by its message, which is read out with it', text !== undefined && dialog.attributes['aria-describedby'].split(' ').indexOf( text.id ) !== -1 );

	const bare = world( undefined, { noDialog : true } );
	const refused = [];
	bare.ui.confirm( 'destructive', asked( { typed : 'legal', onChoose : ( ok ) => refused.push( ok ) } ) );
	check( 'a browser with no <dialog> answers No to a question with a word to type: OK is no word', refused.join() === 'false' );
}


// --- the one that is open is not stuck ----------------------------------------

{
	const w = world();
	const mother = [];
	w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : ( values, ctl ) => mother.push( ctl ), onCancel : function() {} } );
	const form = w.dialogs[0];
	const field = tag( form, 'input' )[0];
	field.value = 'Other';
	fire( field, 'input' );
	escape( form );
	const question = w.dialogs[1];

	check( 'a question on a form has ids of its own: it is named by its own title, and the form by its own', question.attributes['aria-labelledby'] !== form.attributes['aria-labelledby'] && tag( question, 'h2' )[0].id === question.attributes['aria-labelledby'] && tag( form, 'h2' )[0].id === form.attributes['aria-labelledby'] );

	// The form closes by the caller's word while the question stands, and the question is answered afterwards
	fire( buttons( form )[1], 'click' );
	mother[0].close();
	check( 'the form is closed by its caller while the question about discarding it stands', form.open === false && w.ui._choiceOpen === true );
	question.close();
	check( '...and once that is answered too, nothing stands: every dialog can be asked for again', w.ui._choiceOpen === false && w.ui.confirm( 'big', asked() ) === true );
}


// --- the error is said ---------------------------------------------------------

{
	const w = world();
	w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', required : true } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {} } );
	const dialog = w.dialogs[0];
	const live = findAll( dialog, el => el.attributes.role === 'alert' )[0];
	check( 'the form has a place that announces, empty until something is wrong', live !== undefined && live.textContent === '' );
	fire( buttons( dialog )[1], 'click' );
	check( '...and what is wrong with the first field is said there, once, where the focus does not move', live.textContent !== '' && live.textContent === findAll( dialog, el => el.className === 'nino-admin-field-error' )[0].textContent );
}


// --- the order of the answers, and where the focus is ----------------------------

{
	const w = world();
	// The shapes of the shell's own questions as their callers give them: unsaved input with and without a save, a refused save
	const shapes = [
		[ { value : 'discard', label : 'D', kind : 'danger', back : true }, { value : 'cancel', label : 'C', kind : 'secondary' }, { value : 'save', label : 'S', kind : 'primary' } ],
		[ { value : 'discard', label : 'D', kind : 'danger', back : true }, { value : 'cancel', label : 'C', kind : 'secondary' } ],
		[ { value : 'reload', label : 'R', kind : 'secondary' }, { value : 'cancel', label : 'C', kind : 'secondary' }, { value : 'overwrite', label : 'O', kind : 'danger' } ],
	];
	shapes.forEach( ( choices, at ) => {
		w.ui.choiceDialog( { message : 'x', choices : choices, escape : 'cancel', onChoose : function() {} } );
		const row = buttons( last( w ) );
		const kinds = row.map( b => b.className.replace( 'nino-admin-btn-', '' ) );
		const focused = row.filter( b => b.focused === true );
		check( 'shape '+ ( at + 1 )+ ': the focus is on exactly one answer, and not on the one that destroys', focused.length === 1 && focused[0].className !== 'nino-admin-btn-danger' );
		if( at !== 1 )
			check( '...and the way on is at the far right', kinds[kinds.length - 1] !== 'secondary' );
		last( w ).close();
	} );

	// The two parts of the row, in one flat list: the answer that Escape is outermost at the left, then every choice with `back`, then the
	// rest as given. The marked button is the last of the left part
	const row = options => {
		w.ui.choiceDialog( Object.assign( { message : 'x', onChoose : function() {} }, options ) );
		const dialog = last( w );
		const list = buttons( dialog );
		const shown = { order : list.map( b => b.textContent ).join(), marked : list.filter( b => b.getAttribute('data-back') !== null ).map( b => b.textContent ).join(), focus : list.filter( b => b.autofocus === true ).map( b => b.textContent ).join(), flat : findAll( dialog, el => el.className === 'nino-admin-dialog-actions' )[0].children.every( el => el.tagName === 'BUTTON' ) };
		dialog.close();
		return shown;
	};
	const give = ( value, kind, back ) => Object.assign( { value : value, label : value, kind : kind }, back === true ? { back : true } : {} );

	let shown = row( { escape : 'cancel', choices : [ give( 'discard', 'danger', true ), give( 'reload', 'secondary' ), give( 'cancel', 'secondary' ), give( 'more', 'secondary' ), give( 'save', 'primary' ) ] } );
	check( 'the Escape answer stands outermost at the left, then the choices that go back, then the rest in the order given - flat, the main answer last', shown.order === 'cancel,discard,reload,more,save' && shown.flat === true );
	check( '...and the button that ends the left part is the only one marked', shown.marked === 'discard' );
	shown = row( { choices : [ give( 'close', 'secondary' ) ] } );
	check( 'a dialog whose only answer is a secondary one has it at the left: marked, so the row keeps the rest of its room behind it', shown.order === 'close' && shown.marked === 'close' );
	shown = row( { choices : [ give( 'login', 'primary' ) ] } );
	check( 'a single answer that is the Escape answer only as the last one left (a way on) is not marked: it stays at the right', shown.order === 'login' && shown.marked === '' );
	shown = row( { choices : [ give( 'discard', 'danger', true ), give( 'cancel', 'secondary' ), give( 'save', 'primary' ) ] } );
	check( 'focus is by value and not by place: Save on the question of unsaved input', shown.focus === 'save' );
	shown = row( { escape : 'cancel', choices : [ give( 'reload', 'secondary' ), give( 'cancel', 'secondary' ), give( 'overwrite', 'danger' ) ] } );
	check( '...and Cancel on a refused save', shown.focus === 'cancel' && shown.order === 'cancel,reload,overwrite' );

	// Several choices that go back keep the order they were given in, the last of them ends the left part
	shown = row( { escape : 'cancel', choices : [ give( 'second', 'secondary', true ), give( 'cancel', 'secondary' ), give( 'first', 'danger', true ), give( 'third', 'secondary', true ), give( 'save', 'primary' ) ] } );
	check( 'several choices with `back` stand after the Escape answer in the order given, the last of them marked, the rest in order at the right', shown.order === 'cancel,second,first,third,save' && shown.marked === 'third' );
	// Where no `escape` and no 'secondary' answer names the Escape answer, the choices that go back still stand at the left, marked
	shown = row( { choices : [ give( 'close', 'primary', true ), give( 'login', 'primary' ) ] } );
	check( 'a choice with `back` stands at the left and carries the mark also where the Escape answer is only the last choice', shown.order === 'close,login' && shown.marked === 'close' );
	shown = row( { choices : [ give( 'first', 'danger', true ), give( 'second', 'primary', true ), give( 'login', 'primary' ) ] } );
	check( '...several of them in the order given, the last marked, and the fallback answer after them', shown.order === 'first,second,login' && shown.marked === 'second' );
	// An Escape answer that also says `back` is one button, outermost at the left
	shown = row( { escape : 'cancel', choices : [ give( 'discard', 'danger', true ), give( 'cancel', 'secondary', true ), give( 'save', 'primary' ) ] } );
	check( 'an Escape answer with `back` is drawn once, outermost at the left, with the other choices that go back after it', shown.order === 'cancel,discard,save' && shown.marked === 'discard' );
	shown = row( { choices : [ give( 'close', 'secondary', true ) ] } );
	check( '...and alone it is one marked button', shown.order === 'close' && shown.marked === 'close' );
}


// --- the sheet is not modal where there is room ------------------------------------

{
	const w = world( undefined, { wide : true } );
	const opener = element('button');
	w.doc.activeElement = opener;
	const changes = [];
	const handle = w.ui.propertiesDialog( { title : 'Button', close : 'Close', opener : opener, onChange : ( key, value, section ) => changes.push( section+ ':'+ key+ '='+ value ),
		sections : [ { key : 'content', label : 'Content', fields : [ { key : 'text', label : 'Text', value : 'Hello' } ] }, { key : 'layout', label : 'Layout', fields : [ { key : 'text', label : 'Text', value : 'Two' } ] } ] } );
	const dialog = w.dialogs[0];

	check( 'from 38 rem on the sheet is opened beside the surface and not as a modal dialog, and the workbench root makes room for it', dialog.open === true && dialog.modal === false && w.body.classList.contains('nino-admin-has-sheet') );
	check( '...it is no question that is open: a question of the surface can be asked over it', w.ui._choiceOpen === false && w.ui.confirm( 'destructive', asked() ) === true );
	last( w ).close();

	check( '...the answer is a handle with close() and set(), not a boolean', typeof handle === 'object' && typeof handle.close === 'function' && typeof handle.set === 'function' );

	const text = tag( dialog, 'input' )[0];
	handle.set( 'text', 'Undone' );
	check( 'set() puts a value into the field of the sheet and does not call onChange', text.value === 'Undone' && changes.length === 0 );
	text.value = 'Typed';
	fire( text, 'input' );
	check( '...and onChange names the section a change came from', changes.join() === 'content:text=Typed' );

	w.keys.forEach( fn => fn( { key : 'Escape', preventDefault : function() {} } ) );
	check( 'Escape closes it wherever the focus is, and the focus goes back to what asked, the root has its room back', dialog.open === false && opener.focused === true && w.body.classList.contains('nino-admin-has-sheet') === false && w.keys.length === 0 );
	check( '...and it can be opened again', typeof w.ui.propertiesDialog( { title : 'Button', close : 'Close', sections : [] } ) === 'object' );

	const narrow = world();
	narrow.ui.propertiesDialog( { title : 'Button', close : 'Close', sections : [] } );
	check( 'below that width it is modal and the whole screen', narrow.dialogs[0].modal === true && narrow.ui._choiceOpen === true );
}


// --- the dialog is one ---------------------------------------------------------

{
	const w = world();
	const sizes = [ 'narrow', 'form', 'wide', 'full', 'sheet' ];
	sizes.forEach( size => {
		const opened = w.ui.choiceDialog( { message : 'x', size : size, choices : [ { value : 'close', label : 'Close', kind : 'secondary' } ], onChoose : function() {} } );
		check( 'size '+ size+ ' is the class nino-admin-dialog--'+ size, opened === true && last( w ).className.split(' ').indexOf( 'nino-admin-dialog--'+ size ) !== -1 );
		last( w ).close();
	} );

	w.ui.choiceDialog( { message : 'x', className : 'own-size', choices : [ { value : 'close', label : 'Close', kind : 'secondary' } ], onChoose : function() {} } );
	check( 'a dialog that brings a class of its own for its size is not made narrow beside it', last( w ).className === 'nino-admin-dialog own-size' );
	last( w ).close();

	w.ui.confirm( 'big', asked() );
	const refused = [
		w.ui.confirm( 'big', asked() ),
		w.ui.formDialog( { title : 'T', fields : [], submit : 'S', cancel : 'C', onSubmit : function() {} } ),
		w.ui.pickDialog( { title : 'T', items : [], cancel : 'C', onChoose : function() {} } ),
		w.ui.propertiesDialog( { title : 'T', sections : [], close : 'C' } ),
	];
	check( 'a second dialog while one is open is the same click twice and is refused, by each of the four', refused.every( answer => answer === false ) );
	last( w ).close();

	w.ui.formDialog( { title : 'T', fields : [], submit : 'S', cancel : 'C', onSubmit : function() {} } );
	const body = findAll( last( w ), el => el.className === 'nino-admin-dialog-body' )[0];
	check( 'every dialog has its head and its foot of its own and what is between them scrolls: title, content, answers, in this order', body.children.map( el => el.className ).join() === 'nino-admin-dialog-head,nino-admin-dialog-content,nino-admin-dialog-actions' );
}

{
	const css = source( '_admin/assets/style.css' );
	const rules = Array.from( css.replace( /\/\*[\s\S]*?\*\//g, '' ).matchAll( /([^{}]+)\{([^}]*)\}/g ) ).map( found => ( { selector : found[1].trim(), body : found[2] } ) );
	const values = ( body, property ) => Array.from( body.matchAll( new RegExp( '(?:^|[;{\\s])'+ property+ ':\\s*([^;]+);', 'g' ) ) ).map( found => found[1].trim() );
	const root = {};
	css.replace( /(--[\w-]+):\s*([^;]+);/g, function( all, name, value ) { if( root[name] === undefined ) root[name] = value.trim(); return all } );
	// The width a size class gives: the first length its rule names, a token read through its value, in px (a rem is 16 px); NaN where it gives none
	const width = size => {
		const rule = rules.find( found => new RegExp( '\\.nino-admin-dialog--'+ size+ '(?![\\w-])' ).test( found.selector ) && values( found.body, 'width' ).length > 0 );
		const first = rule === undefined ? '' : values( rule.body, 'width' )[0].replace( /^min\(\s*/, '' ).split(',')[0].trim();
		const length = /^(\d*\.?\d+)(px|rem)$/.exec( ( /^var\((--[\w-]+)\)$/.test( first ) ? root[first.slice( 4, -1 )] : first ) ?? '' );
		return length === null ? NaN : Number( length[1] )* ( length[2] === 'rem' ? 16 : 1 );
	};
	check( 'each of the three sizes the script sets as a class - narrow, form, wide - has a rule that gives it a width, and the width grows in that order',
		width('narrow') > 0 && width('form') > width('narrow') && width('wide') > width('form') );
	// Every rule of the size full that gives it a height - its own and the one it shares with the large one - gives the same heights as its maximum: it neither grows nor shrinks with what it holds, and the maximum of the base does not cut it
	const full = rules.filter( found => /\.nino-admin-dialog--full\)?$/.test( found.selector ) && values( found.body, 'height' ).length > 0 );
	check( 'the size full has a height of its own, its maximum is the same height, in its own rule and in the one it shares with the large one (on a phone)',
		full.length >= 2 && full.some( found => found.selector.includes('nino-admin-dialog--large') === false )
		&& full.some( found => found.selector.includes(':is(.nino-admin-dialog--large, .nino-admin-dialog--full)') )
		&& full.every( found => values( found.body, 'height' ).join('|') === values( found.body, 'max-height' ).join('|') ) );
	check( 'the padding of the body of a dialog on a phone, which the large and the full dialog share, names the size full',
		/@media \(max-width: 40rem\) \{[^@]*:is\(\.nino-admin-dialog--large, \.nino-admin-dialog--full\) > \.nino-admin-dialog-body \{\s*padding: var\(--nino-admin-space-5\);/.test( css.slice( css.indexOf( '.nino-admin-dialog--full {' ) ) ) );
	// The row: it ends at the right and wraps there, its buttons are as wide as their words, and the button the script marks as the last
	// of the left part (the class is read from the row the script draws) takes the free room, which pushes the rest to the right
	const row = world();
	row.ui.choiceDialog( { message : 'x', choices : [ { value : 'yes', label : 'Go', kind : 'primary' }, { value : 'no', label : 'Back', kind : 'secondary' } ], onChoose : function() {} } );
	// The mark is a data attribute of the button; its name is read from the row the script draws
	const marks = buttons( last( row ) ).map( b => Object.keys( b.attributes ).filter( name => name.indexOf('data-') === 0 ) );
	const marker = marks[0][0];
	const ofRow = rules.filter( found => found.selector.split(',').some( one => /\.nino-admin-dialog-actions$/.test( one.trim() ) ) );
	const ofButtons = rules.filter( found => found.selector.split(',').some( one => /\.nino-admin-dialog-actions > button$/.test( one.trim() ) ) );
	const ofMarked = rules.filter( found => marker !== undefined && found.selector.split(',').some( one => new RegExp( '\\.nino-admin-dialog-actions > \\['+ marker+ '\\]$' ).test( one.trim() ) ) );
	check( 'the row draws one mark, on the button that ends its left part, and none on the others', marks.map( one => one.length ).join() === '1,0' );
	check( 'the answers are never the whole width of the dialog: the row ends at the right and wraps there, its buttons are as wide as their words',
		ofRow.some( found => values( found.body, 'justify-content' ).includes('flex-end') && values( found.body, 'flex-wrap' ).includes('wrap') ) && ofButtons.some( found => values( found.body, 'width' ).includes('auto') ) );
	check( '...and the marked button has the free room at its end, which puts what follows it at the right', ofMarked.some( found => values( found.body, 'margin-inline-end' ).includes('auto') ) );
}


// --- every question the panels ask has a title -------------------------------------

{
	const root = path.join( __dirname, '..' );
	const scripts = [];

	( function walk( dir ) {
		fs.readdirSync( dir, { withFileTypes : true } ).forEach( entry => {
			const full = path.join( dir, entry.name );
			if( entry.isDirectory() === true && entry.name !== 'node_modules' )
				walk( full );
			else if( entry.name.endsWith('.js') === true )
				scripts.push( full );
		} );
	} )( path.join( root, '_admin' ) );

	( function walk( dir ) {
		fs.readdirSync( dir, { withFileTypes : true } ).forEach( entry => {
			const full = path.join( dir, entry.name );
			if( entry.isDirectory() === true )
				walk( full );
			else if( entry.name.endsWith('.js') === true && full.indexOf( path.join( '', 'assets' ) ) !== -1 )
				scripts.push( full );
		} );
	} )( path.join( root, '_nino', 'Nino', 'Modules' ) );

	let calls = 0;
	const without = [];

	scripts.forEach( file => {
		const code = fs.readFileSync( file, 'utf8' );
		for( const match of code.matchAll( /Nino\.adminUi\.confirm\(\s*'\w+',\s*\{/g ) ) {
			// The object literal of the call: to the brace that closes the one it opens
			let depth = 1;
			let at = match.index + match[0].length;
			while( depth > 0 && at < code.length ) {
				const c = code[at++];
				depth += c === '{' ? 1 : ( c === '}' ? -1 : 0 );
			}
			const literal = code.slice( match.index + match[0].length, at );
			calls++;
			// A property of this object, not of one inside it
			let own = literal;
			for( let before = ''; before !== own; ) {
				before = own;
				own = own.replace( /\{[^{}]*\}/g, '' );
			}
			if( /^\s*title\s*:/m.test( own ) === false )
				without.push( path.relative( root, file )+ ':'+ code.slice( 0, match.index ).split('\n').length );
		}
	} );

	console.log( '  ('+ calls+ ' questions asked in the sources of the panels)' );
	check( 'every confirm() of the workbench\'s scripts gives a title'+ ( without.length > 0 ? ': '+ without.join(', ') : '' ), calls > 20 && without.length === 0 );
}

// --- formDialog(): every field of the family ----------------------------------------

{
	const w = world();
	const sent = [];
	const file = { name : 'logo.png', size : 40, type : 'image/png', lastModified : 1 };
	w.ui.locales = { native : 'de_DE', names : { de_DE : 'Deutsch', en_US : 'English (US)' } };
	w.ui.formDialog( {
		title : 'Add item',
		submit : 'Add item',
		cancel : 'Cancel',
		fields : [
			{ key : 'agree', type : 'check', label : 'Agree', required : true },
			{ key : 'parts', type : 'checklist', label : 'Parts', required : true, options : [ { value : 'a', label : 'A' }, { value : 'b', label : 'B' } ] },
			{ key : 'title', type : 'locales', label : 'Title', required : true, locales : [ 'de_DE', 'en_US' ], work : 'de_DE' },
			{ key : 'logo', type : 'file', label : 'Logo', required : true, accept : 'image/*' },
			{ key : 'css', type : 'code', label : 'CSS', value : 'a {}' },
			{ key : 'when', type : 'datetime', label : 'When', value : '2026-11-17T06:02' },
		],
		onSubmit : ( values, ctl ) => sent.push( { values : values, ctl : ctl } ),
	} );

	const dialog = w.dialogs[0];
	const row = findAll( dialog, el => el.className === 'nino-admin-dialog-actions' )[0].children;
	const boxes = tag( dialog, 'input' ).filter( el => el.type === 'checkbox' );
	const inputs = tag( dialog, 'input' );

	fire( row[1], 'click' );
	const refused = tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' );
	check( 'a form takes a tick, a list of ticks, the languages, a file, code and a moment: with every required one empty it sends nothing and says it at four fields', sent.length === 0 && refused.length === 4 && dialog.open === true );

	boxes[0].checked = true;
	boxes[1].checked = true;
	boxes[2].checked = false;
	inputs.filter( el => el.dataset.locale === 'de_DE' )[0].value = 'Titel';
	fire( boxes[0], 'change' );
	fire( row[1], 'click' );
	check( '...a language that is left empty keeps a required row of the languages open as well', sent.length === 0 && tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' ).length === 2 );

	inputs.filter( el => el.dataset.locale === 'en_US' )[0].value = 'Title';
	const picker = inputs.filter( el => el.type === 'file' )[0];
	picker.files = [ file ];
	fire( picker, 'change' );
	fire( row[1], 'click' );
	check( '...and with all of them filled it sends one value for each, of the kind the field gives', sent.length === 1 && sent[0].values.agree === true && sent[0].values.parts.join() === 'a' && sent[0].values.title.de_DE === 'Titel' && sent[0].values.title.en_US === 'Title'
		&& sent[0].values.logo === file && sent[0].values.css === 'a {}' && sent[0].values.when === '2026-11-17T06:02' );
	sent[0].ctl.close();
}

{
	const w = world();
	w.ui.formDialog( { title : 'Pick', submit : 'Pick', cancel : 'Cancel', fields : [ { key : 'parts', type : 'checklist', label : 'Parts', options : [ { value : 'a', label : 'A' } ], value : [] } ], onSubmit : function() {} } );
	const dialog = w.dialogs[0];
	const box = tag( dialog, 'input' ).filter( el => el.type === 'checkbox' )[0];
	box.checked = true;
	fire( box, 'change' );
	check( 'a change in a list of ticks is a change of the form: Escape asks before it throws it away', escape( dialog ) === true && w.dialogs.length === 2 );
	w.dialogs[1].close();
	box.checked = false;
	fire( box, 'change' );
	check( '...and ticked back it is none', escape( dialog ) === false );
}


// --- confirm(): what the question is about ------------------------------------------

{
	const w = world();
	w.ui.confirm( 'destructive', asked( { details : [ 'Page /about', 'Page <b>/team</b>', { title : 'Kept', lines : [ 'Its texts', 'and 3 more' ] }, '', { title : 'Empty', lines : [] } ] } ) );
	const dialog = w.dialogs[0];
	const lists = tag( dialog, 'ul' );
	const items = tag( dialog, 'li' );

	check( 'a question that names what it is about draws it as lists under the message: the lines that stand alone are one list, a group has a title and a list of its own', lists.length === 2 && items.map( li => li.textContent ).join('|') === 'Page /about|Page <b>/team</b>|Its texts|and 3 more'
		&& findAll( dialog, el => el.className === 'nino-admin-dialog-details-title' ).map( el => el.textContent ).join() === 'Kept' );
	check( '...every line is text, a line that spells markup is no element, and an empty line or group is not drawn', items.every( li => li.children.length === 0 ) && tag( dialog, 'b' ).length === 0 );
	check( '...the dialog is described by it as it is by the message', String( dialog.attributes['aria-describedby'] ).indexOf( findAll( dialog, el => el.className === 'nino-admin-dialog-details' )[0].id ) !== -1 );
	dialog.close();

	const plain = world();
	plain.ui.confirm( 'destructive', asked() );
	check( 'a question that names nothing has no list', tag( plain.dialogs[0], 'ul' ).length === 0 );

	const typed = world();
	typed.ui.confirm( 'destructive', asked( { typed : 'legal', details : [ 'Page /about' ] } ) );
	check( 'a question with a word to type has the list too', tag( typed.dialogs[0], 'li' ).length === 1 );

	// A browser without <dialog> asks with its own question: the lines are part of it
	let said = '';
	const old = world( undefined, { noDialog : true, confirm : function( text ) { said = text; return true } } );
	old.ui.confirm( 'destructive', asked( { details : [ 'Page /about' ] } ) );
	check( 'where there is no <dialog> the browser\'s own question carries the lines', said.indexOf('Page /about') !== -1 );
}


// --- choiceDialog(): dismiss - a press on the surface behind a modal dialog ---------

{
	const w = world();
	const answers = [];
	const opener = element('button');
	const open = ( extra ) => {
		w.ui.choiceDialog( Object.assign( { message : 'x', opener : opener, choices : [ { value : 'cancel', label : 'Cancel', kind : 'secondary' }, { value : 'ok', label : 'Ok', kind : 'primary' } ], onChoose : function( value ) { answers.push( value ) } }, extra ) );
		return last( w );
	};
	const surface = ( dialog, down, up ) => { fire( dialog, 'pointerdown', { target : down } ); fire( dialog, 'pointerup', { target : up } ) };

	let dialog = open( {} );
	surface( dialog, dialog, dialog );
	check( 'without dismiss a press on the surface does nothing - a question is closed by an answer', dialog.open === true && answers.length === 0 );
	dialog.close();
	answers.length = 0;

	dialog = open( { dismiss : true } );
	const inside = buttons( dialog )[0];
	surface( dialog, inside, dialog );
	surface( dialog, dialog, inside );
	check( 'with dismiss a press that starts or ends inside the dialog does not close it - a selection dragged out of a field', dialog.open === true && answers.length === 0 );

	surface( dialog, dialog, dialog );
	check( '...one that starts and ends on the surface closes it as its secondary answer, and the focus goes back to what had it', dialog.open === false && answers.join() === 'cancel' && opener.focused === true );

	let kept = 0;
	dialog = open( { dismiss : true, guard : function() { kept++; return false } } );
	surface( dialog, dialog, dialog );
	check( '...the guard is asked, and keeps the dialog open as it keeps it from the Cancel button', kept === 1 && dialog.open === true );
	dialog.close();

	const below = open( { dismiss : true } );
	const above = open( { dismiss : true, nested : true } );
	surface( below, below, below );
	check( '...a dialog that is not the top one is not closed by it', below.open === true && above.open === true );
	surface( above, above, above );
	check( '...the top one is', above.open === false && below.open === true );
	below.close();

	const form = world();
	form.ui.formDialog( { title : 'Make', fields : [ { key : 'name', label : 'Name', type : 'text', value : '' } ], submit : 'Make', cancel : 'Cancel', dismiss : true, onSubmit : function() {} } );
	const made = last( form );
	fire( made, 'pointerdown', { target : made } );
	fire( made, 'pointerup', { target : made } );
	check( 'formDialog() takes no dismiss: a press on the surface never closes a form', made.open === true );
}


// --- confirm(): a question asked of an open dialog --------------------------------

{
	const w = world();
	Object.defineProperty( w.doc, 'activeElement', { get : () => findAll( w.body, el => el.focused === true )[0] ?? null, configurable : true } );

	w.ui.formDialog( { title : 'Make', fields : [ { key : 'name', label : 'Name', type : 'text', value : '' } ], submit : 'Make', cancel : 'Cancel', onSubmit : function() {} } );
	const below = w.dialogs[0];
	const field = findAll( below, el => el.tagName === 'INPUT' )[0];
	field.focus();

	const answers = [];
	const asked = w.ui.confirm( 'destructive', Object.assign( { title : 'Throw away', message : 'Sure?', yes : 'Throw away', no : 'Keep', onChoose : function( ok ) { answers.push( ok ) } } ) );

	check( 'a question without nested is not asked of an open dialog, as before', asked === false && w.dialogs.length === 1 );

	const nested = w.ui.confirm( 'destructive', { title : 'Throw away', message : 'Sure?', yes : 'Throw away', no : 'Keep', nested : true, onChoose : function( ok ) { answers.push( ok ) } } );
	const above = w.dialogs[1];

	check( 'with nested it is asked on the open dialog, which stays open and is not given the focus', nested === true && w.dialogs.length === 2 && above.open === true && below.open === true );

	escape( above );
	check( 'Escape closes the question alone, answers No, and the focus is back in the dialog below, on what had it', above.open === false && below.open === true && answers.join() === 'false' && field.focused === true );
}

{
	const w = world();
	const holder = element('div');
	w.ui.choiceDialog( { title : 'Pick', message : 'x', size : 'full', content : holder, choices : [ { value : 'close', label : 'Close', kind : 'secondary' } ], escape : 'close', onChoose : function() {} } );
	const below = last( w );
	const asked = w.ui.confirm( 'destructive', { title : 'Throw away', message : 'Sure?', yes : 'Throw away', no : 'Keep', nested : true, onChoose : function() {} } );
	check( 'a question is asked over a dialog of the size full with nested, and the dialog below keeps its class and stays open', asked === true && w.dialogs.length === 2 && below.open === true && below.className.split(' ').indexOf( 'nino-admin-dialog--full' ) !== -1 && last( w ).className.split(' ').indexOf( 'nino-admin-dialog--narrow' ) !== -1 );
}


// --- choiceDialog(): the Tab key stays in a modal ----------------------------------

{
	const w = world();
	const behind = element('main');
	const toasts = element('div');
	toasts.className = 'nino-admin-toasts';
	w.body.appendChild( behind );
	w.body.appendChild( toasts );

	Object.defineProperty( w.doc, 'activeElement', { get : () => findAll( w.body, el => el.focused === true )[0] ?? null, configurable : true } );

	w.ui.confirm( 'big', asked() );
	const dialog = w.dialogs[0];
	const row = buttons( dialog );
	const tab = ( shift ) => {
		let prevented = false;
		fire( dialog, 'keydown', { key : 'Tab', shiftKey : shift, preventDefault : function() { prevented = true } } );
		return prevented;
	};

	check( 'while a modal dialog is open the rest of the page is inert, apart from the toast, which is heard', behind.inert === true && toasts.inert !== true && dialog.inert !== true );

	row[1].focus();
	check( 'Tab at the last control goes to the first, and the browser is not left to move it out', tab( false ) === true && row[0].focused === true );
	check( '...Shift+Tab at the first goes to the last', tab( true ) === true && row[1].focused === true );
	row[0].focus();
	check( '...Tab in between is the browser\'s, which moves on by itself', tab( false ) === false && tab( true ) === true );

	w.ui.choiceDialog( { title : 'Second', message : 'Sure?', nested : true, choices : [ { value : 'no', label : 'No', kind : 'secondary' } ], onChoose : function() {} } );
	check( 'a dialog on a dialog makes the one below inert, and gives it back when it closes', w.dialogs[0].inert === true && ( w.dialogs[1].close(), w.dialogs[0].inert === false ) && behind.inert === true );

	dialog.close();
	check( 'the page is given back when the dialog closes', behind.inert === false );
}


// --- opener: an element, anything with a focus(), or a function that answers one ----

{
	const choices = [ { value : 'cancel', label : 'Cancel', kind : 'secondary' }, { value : 'ok', label : 'Ok', kind : 'primary' } ];
	const open = ( w, opener, extra ) => {
		w.ui.choiceDialog( Object.assign( { message : 'x', opener : opener, choices : choices, onChoose : function() {} }, extra ) );
		return last( w );
	};
	// A panel: its name, and the controls in it
	const panel = ( w ) => {
		const pane = element('div');
		pane.setAttribute( 'data-panel', 'things' );
		const title = element('h2');
		title.className = 'admin-panel-title';
		pane.appendChild( title );
		w.body.appendChild( pane );
		return { pane : pane, title : title };
	};

	{
		const w = world();
		const button = element('button');
		open( w, button ).close();
		check( 'an opener that is an element gets the focus when the dialog closes', button.focused === true );
	}

	{
		const w = world();
		const log = [];
		open( w, { focus : function() { log.push('focus') } } ).close();
		check( '...so does anything that has a focus(): it is called as it is', log.join() === 'focus' );
	}

	{
		const w = world();
		let calls = 0;
		let later = null;
		const dialog = open( w, function() { calls++; return later } );
		const before = calls;
		later = element('button');
		dialog.close();
		check( '...a function is not called while the dialog is open but when it closes, and the element it answers then gets the focus', before === 0 && calls === 1 && later.focused === true );
	}

	{
		const w = world();
		const { pane, title } = panel( w );
		const button = element('button');
		pane.appendChild( button );
		w.doc.activeElement = button;
		const dialog = open( w, button );
		button.remove();
		dialog.close();
		check( 'an opener that is no longer in the page takes no focus: it goes to the name of the panel the dialog was opened in', button.focused === false && title.focused === true && title.attributes.tabindex === '-1' );
	}

	{
		const w = world();
		const { pane, title } = panel( w );
		const button = element('button');
		pane.appendChild( button );
		w.doc.activeElement = button;
		const gone = element('button');
		pane.appendChild( gone );
		gone.remove();
		open( w, function() { return gone } ).close();
		check( '...also one that a function answers', gone.focused === false && title.focused === true );
	}

	{
		const w = world();
		const { pane, title } = panel( w );
		const button = element('button');
		pane.appendChild( button );
		w.doc.activeElement = button;
		open( w, function() { return null } ).close();
		check( '...and a function that answers nothing', title.focused === true );
	}

	{
		const w = world();
		const stray = element('button');
		w.body.appendChild( stray );
		w.doc.activeElement = stray;
		stray.remove();
		check( '...where there is no panel either nothing is focused and nothing is thrown', thrown( () => open( w, stray ).close() ) === null && stray.focused === false );
	}

	{
		// The use it is for: the list is drawn again before the dialog closes, and the row that did not exist when it opened gets the focus
		const w = world();
		const list = element('ul');
		w.body.appendChild( list );
		let row = element('button');
		list.appendChild( row );
		const old = row;
		let ctl = null;

		w.ui.formDialog( { title : 'Rename', fields : [ { key : 'name', label : 'Name', value : 'a' } ], submit : 'Save', cancel : 'Cancel', opener : () => row, onSubmit : ( values, control ) => { ctl = control } } );
		const dialog = last( w );
		fire( buttons( dialog ).filter( b => b.className === 'nino-admin-btn-primary' )[0], 'click' );
		old.remove();
		row = element('button');
		list.appendChild( row );
		ctl.close();
		check( 'formDialog() takes the same: the row that was drawn while the dialog was open has the focus', dialog.open === false && row.focused === true && old.focused === false );
	}
}


// --- onClose: every way out, after the focus is back ----------------------------------

{
	const choices = [ { value : 'cancel', label : 'Cancel', kind : 'secondary' }, { value : 'ok', label : 'Ok', kind : 'primary' } ];

	// choiceDialog(): an answer, Escape, the cross - and the order: the answer, the focus, then the hook
	{
		const w = world();
		const opener = element('button');
		const log = [];
		const open = ( extra ) => {
			w.ui.choiceDialog( Object.assign( { title : 'T', message : 'x', opener : opener, choices : choices, close : 'Close', onChoose : v => log.push( 'choose:'+ v ), onClose : v => log.push( 'close:'+ v+ ':'+ opener.focused ) }, extra ) );
			return last( w );
		};

		let dialog = open();
		fire( buttons( dialog ).filter( b => b.textContent === 'Ok' )[0], 'click' );
		escape( open() );
		fire( buttons( open() ).filter( b => b.className.indexOf('nino-admin-dialog-close') !== -1 )[0], 'click' );
		check( 'onClose is called once on every way out - an answer, Escape, the cross - with the answer, after onChoose and with the focus back', log.join() === 'choose:ok,close:ok:true,choose:cancel,close:cancel:true,choose:cancel,close:cancel:true' );

		log.length = 0;
		dialog = open( { guard : () => false } );
		escape( dialog );
		check( '...not while a guard keeps the dialog open', log.length === 0 && dialog.open === true );
	}

	// formDialog(): send, Cancel, Escape; the question of a changed form is not a way out of the form
	{
		const w = world();
		const log = [];
		const open = ( value ) => {
			w.ui.formDialog( { title : 'Make', fields : [ { key : 'name', label : 'Name', value : value } ], submit : 'Make', cancel : 'Cancel', onSubmit : ( values, ctl ) => ctl.close(), onCancel : () => log.push('cancel-cb'), onClose : v => log.push( 'close:'+ v ) } );
			return last( w );
		};
		const row = dialog => buttons( dialog ).filter( b => b.className.indexOf('nino-admin-btn-') === 0 );

		let dialog = open( 'a' );
		fire( row( dialog )[1], 'click' );
		check( 'formDialog() says submit when it was sent', log.join() === 'close:submit' );

		log.length = 0;
		dialog = open( 'a' );
		fire( row( dialog )[0], 'click' );
		escape( open( 'a' ) );
		check( '...and cancel for Cancel and for Escape, after onCancel', log.join() === 'cancel-cb,close:cancel,cancel-cb,close:cancel' );

		log.length = 0;
		dialog = open( 'a' );
		const field = tag( dialog, 'input' )[0];
		field.value = 'b';
		fire( field, 'input' );
		fire( row( dialog )[0], 'click' );
		const question = last( w );
		check( '...the question about what was typed is not a way out of the form: nothing is said while it stands', question !== dialog && log.length === 0 && dialog.open === true );
		fire( buttons( question ).filter( b => b.className === 'nino-admin-btn-secondary' )[0], 'click' );
		check( '...nor is the answer that keeps the form', log.length === 0 && dialog.open === true );
		fire( row( dialog )[0], 'click' );
		fire( buttons( last( w ) ).filter( b => b.className === 'nino-admin-btn-danger' )[0], 'click' );
		check( '...the answer that throws it away closes the form, which says cancel once', dialog.open === false && log.join() === 'cancel-cb,close:cancel' );
	}

	// confirm(): true or false, and also where the policy asks nothing; pickDialog(): pick or cancel; conflict(): its three answers
	{
		const w = world();
		const log = [];
		const sure = ( extra ) => w.ui.confirm( 'destructive', Object.assign( asked( { onChoose : v => log.push( 'choose:'+ v ), onClose : v => log.push( 'close:'+ v ) } ), extra ) );

		sure();
		fire( buttons( last( w ) ).filter( b => b.className === 'nino-admin-btn-danger' )[0], 'click' );
		sure();
		escape( last( w ) );
		check( 'confirm() says true for the answer that goes on and false for the other', log.join() === 'choose:true,close:true,choose:false,close:false' );

		const quiet = world( { mode : { policy : () => ( { ask : false, note : '' } ) } } );
		const said = [];
		quiet.ui.confirm( 'routine', asked( { onClose : v => said.push( v ) } ) );
		check( '...and true where the policy asks nothing, with no dialog', said.join() === 'true' && quiet.dialogs.length === 0 );

		const old = world( undefined, { noDialog : true, confirm : () => false } );
		const told = [];
		old.ui.confirm( 'destructive', asked( { onClose : v => told.push( v ) } ) );
		check( '...and where the browser has no <dialog> and asks itself', told.join() === 'false' );

		const picks = [];
		const pick = ( extra ) => w.ui.pickDialog( Object.assign( { title : 'Pick', items : [ { value : 'v', label : 'Item' } ], cancel : 'Cancel', onChoose : () => {}, onClose : v => picks.push( v ) }, extra ) );
		pick();
		fire( buttons( last( w ) ).filter( b => b.className === 'nino-admin-pick-item' )[0], 'click' );
		pick();
		escape( last( w ) );
		check( 'pickDialog() says pick for a pick and cancel for the rest', picks.join() === 'pick,cancel' );

		const answers = [];
		const conflict = () => w.ui.conflict( { message : 'x', onClose : v => answers.push( v ) } );
		[ 0, 1, 2 ].forEach( at => { conflict(); fire( buttons( last( w ) )[at], 'click' ) } );
		check( 'conflict() says cancel, reload or overwrite', answers.join() === 'cancel,reload,overwrite' );
	}
}


// --- a select that is required in a form dialog ----------------------------------------

{
	const w = world();
	const sent = [];
	w.ui.formDialog( { title : 'Make', fields : [ { key : 'kind', label : 'Kind', type : 'select', required : true, options : [ { value : '', label : '' }, { value : 'a', label : 'A' } ], value : '' } ], submit : 'Make', cancel : 'Cancel', onSubmit : values => sent.push( values ) } );

	const dialog = last( w );
	const select = tag( dialog, 'select' )[0];
	const send = () => fire( buttons( dialog ).filter( b => b.className === 'nino-admin-btn-primary' )[0], 'click' );
	const errors = () => tag( dialog, 'p' ).filter( p => p.className === 'nino-admin-field-error' );

	check( 'a required select of a form dialog has the star and aria-required of the other fields', select.attributes['aria-required'] === 'true' && tag( dialog, 'span' ).filter( span => span.className === 'nino-admin-required' ).length === 1 );

	send();
	check( '...one that is empty is not sent: the dialog stays, the select is marked and says why at its field, and has the focus', sent.length === 0 && dialog.open === true && select.attributes['aria-invalid'] === 'true' && errors().length === 1 && select.attributes['aria-describedby'] === errors()[0].id && select.focused === true );

	select.value = 'a';
	fire( select, 'change' );
	send();
	check( '...one that was chosen is sent, and the sentence is gone', sent.length === 1 && sent[0].kind === 'a' && errors().length === 0 );
}


// --- a number in a form dialog: the step, the limits and the unit reach the input ---------

{
	const w = world();
	const sent = [];
	w.ui.formDialog( { title : 'Size', fields : [
		{ key : 'depth', label : 'Depth', type : 'number', unit : 'mm', step : 0.5, min : 0, max : 20, value : '2.5', required : true },
		{ key : 'rank', label : 'Rank', type : 'number', value : '3' },
	], submit : 'Save', cancel : 'Cancel', onSubmit : values => sent.push( values ) } );

	const dialog = last( w );
	const [ depth, rank ] = tag( dialog, 'input' );
	const deep = el => el.textContent+ el.children.map( deep ).join('');
	const names = tag( dialog, 'span' ).map( deep );

	check( 'a number field passes its step and limits to the input, and names its unit behind the label', depth.type === 'number' && depth.step === '0.5' && depth.min === '0' && depth.max === '20' && names.some( name => name.indexOf( 'Depth (/_admin/common/unit/mm)' ) === 0 ) );
	check( '...one without them has none of the three on its input, as before', rank.type === 'number' && !rank.step && !rank.min && !rank.max && names.indexOf('Rank') !== -1 );

	depth.value = '12.5';
	fire( depth, 'input' );
	fire( buttons( dialog ).filter( b => b.className === 'nino-admin-btn-primary' )[0], 'click' );
	check( '...and its value is what the input says, a string with a dot, which numberOf() reads', sent.length === 1 && sent[0].depth === '12.5' && sent[0].rank === '3' && w.ui.numberOf( sent[0].depth ) === 12.5 );
}


// --- formDialog(): over another dialog, a handle, and one dialog after another ----------------

{
	const form = ( w, extra ) => w.ui.formDialog( Object.assign( { title : 'Make', fields : [ { key : 'name', label : 'Name', value : 'a' } ], submit : 'Make', cancel : 'Cancel', onSubmit : ( values, ctl ) => ctl.close() }, extra ) );
	const main = dialog => buttons( dialog ).filter( b => b.className === 'nino-admin-btn-primary' )[0];

	{
		const w = world();
		const below = form( w );
		check( 'a form is not opened over a dialog that is open, and says so by false', below !== false && form( w ) === false && w.dialogs.length === 1 );

		const log = [];
		const field = tag( last( w ), 'input' )[0];
		field.focus();
		w.doc.activeElement = field;
		const above = form( w, { nested : true, onClose : v => log.push( v ) } );
		check( '...with nested it is: it stands on the one below, which stays open', above !== false && w.dialogs.length === 2 && w.dialogs[0].open === true && w.dialogs[1].open === true );

		const input = tag( w.dialogs[1], 'input' )[0];
		input.value = 'changed';
		fire( input, 'input' );
		above.close();
		check( '...its handle closes it as Cancel without the question about what was typed, and says so once; the one below is open', w.dialogs[1].open === false && w.dialogs.length === 2 && log.join() === 'cancel' && w.dialogs[0].open === true && field.focused === true );
		check( '...the handle has the dialog', above.el === w.dialogs[1] );
	}

	{
		// A dialog is closed, and the next is asked for in the next line - the browser has not said "closed" yet
		const w = world( undefined, { deferClose : true } );
		const first = element('button');
		const second = element('button');
		const log = [];

		form( w, { opener : first, onClose : v => log.push( '1:'+ v+ ':'+ first.focused ) } );
		const one = last( w );
		fire( main( one ), 'click' );
		const next = form( w, { opener : second, onClose : v => log.push( '2:'+ v+ ':'+ second.focused ) } );

		check( 'ctl.close() and a form asked for in the next line: it is opened, and the focus went back to the opener of the first', next !== false && w.dialogs.length === 2 && one.open === false && last( w ).open === true && log.join() === '1:submit:true' );

		w.flush();
		check( '...the browser\'s own "closed" does nothing more, and the second dialog is open', log.join() === '1:submit:true' && last( w ).open === true && w.dialogs[0].parentNode === null );

		fire( main( last( w ) ), 'click' );
		w.flush();
		check( '...and the second one gives the focus to its own opener', last( w ).open === false && second.focused === true && log.join() === '1:submit:true,2:submit:true' );
	}

	{
		// The documented way: the next dialog is asked for in onClose
		const w = world( undefined, { deferClose : true } );
		const first = element('button');
		const second = element('button');
		let next = null;

		form( w, { opener : first, onClose : () => { next = form( w, { opener : second } ) } } );
		fire( main( last( w ) ), 'click' );
		check( 'a form asked for in the onClose of the one before is opened', next !== null && next !== false && last( w ).open === true && w.dialogs.length === 2 );
	}
}


// --- Escape on a dialog with a guard: a composition, a key that is held ---------------------------------

{
	const w = world();
	const changed = () => {
		w.ui.formDialog( { title : 'Save as', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {}, onCancel : function() {} } );
		const form = last( w );
		const field = tag( form, 'input' )[0];
		field.value = 'Other';
		fire( field, 'input' );
		return { form : form, field : field };
	};
	const up = ( name, press ) => {
		const out = { taken : false, stopped : false };
		( name === 'keyup' ? w.ups : w.keys ).slice().forEach( fn => fn( Object.assign( { type : name, key : 'Escape', repeat : false, preventDefault : function() { out.taken = true }, stopPropagation : function() { out.stopped = true } }, press ?? {} ) ) );
		return out;
	};
	const open = () => w.dialogs.filter( d => d.open === true ).length;

	const { form, field } = changed();

	// An IME takes Escape to cancel its composition: nothing is asked, and the cancel event that a browser sends after the key is no way out either
	check( 'Escape in a composition keeps the form and asks nothing', escape( form, { isComposing : true } ) === true && open() === 1 && field.value === 'Other' );
	check( '...so does the keyCode 229 of a browser that does not say isComposing', escape( form, { keyCode : 229 } ) === true && open() === 1 );
	const composed = press => { let prevented = false; fire( form, 'keydown', Object.assign( { key : 'Escape', preventDefault : function() { prevented = true } }, press ) ); return prevented };
	check( 'Escape in a composition is taken from the browser, whose cancel for a second one in a row cannot be cancelled', composed( { isComposing : true } ) === true && composed( { keyCode : 229 } ) === true );
	check( '...two and three in a row, with the cancel that is not cancelable, keep the form and ask nothing', escape( form, { isComposing : true }, false ) === true && escape( form, { isComposing : true }, false ) === true && escape( form, { keyCode : 229 }, false ) === true && open() === 1 && field.value === 'Other' );
	check( '...and the cancel that comes with no key at all is the guard\'s: it asks', ( () => { let prevented = false; fire( form, 'cancel', { preventDefault : function() { prevented = true } } ); return prevented === true && open() === 2 } )() );
	last( w ).close();

	// A key that is held acts once
	let taken = false;
	fire( form, 'keydown', { key : 'Escape', repeat : true, preventDefault : function() { taken = true } } );
	check( 'a repeat of Escape on a form with input asks nothing, closes nothing and is taken from the browser', taken === true && open() === 1 && w.keys.length === 0 );

	check( 'the first press of Escape asks', escape( form ) === true && open() === 2 );
	const question = last( w );
	const repeated = up( 'keydown', { repeat : true } );
	check( 'a repeat that comes while the question is open is taken before the question gets it: the question stands and nothing is lost',
		repeated.taken === true && repeated.stopped === true && open() === 2 && question.open === true && form.open === true && field.value === 'Other' );
	check( '...a key other than Escape is not taken', up( 'keydown', { key : 'a', repeat : true } ).taken === false );
	up( 'keyup', { key : 'a' } );
	check( '...nor does another key let go end the hold', up( 'keydown', { repeat : true } ).taken === true );
	up( 'keyup' );
	check( 'Escape let go ends the hold, and the repeats are the browser\'s', up( 'keydown', { repeat : true } ).taken === false && w.keys.length === 0 && w.ups.length === 0 );

	// Pressed anew: the question answers Escape with its Cancel, as it does
	check( 'a new press of Escape on the question closes it with its Cancel', escape( question ) === false && open() === 1 && form.open === true && field.value === 'Other' );

	// A press that comes with no release seen ends the hold
	escape( form );
	up( 'keydown', { repeat : true } );
	const anew = up( 'keydown' );
	check( 'a new press of Escape ends the hold when no release was seen, and reaches the dialog: it is not taken', w.keys.length === 0 && w.ups.length === 0 && anew.taken === false && anew.stopped === false );

	// A form that has nothing typed in it goes at the first press, and holds nothing
	const clean = world();
	clean.ui.formDialog( { title : 'Plain', fields : [ { key : 'name', label : 'Name', value : 'Base' } ], submit : 'Save', cancel : 'Cancel', onSubmit : function() {}, onCancel : function() {} } );
	const plain = last( clean );
	check( 'a form without input closes at the first Escape and holds nothing', plain.open === true && escape( plain ) === false && clean.keys.length === 0 && clean.ups.length === 0 );
}


done();
