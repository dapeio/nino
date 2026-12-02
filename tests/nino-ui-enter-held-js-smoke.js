/**
 *	Nino										A compact filesystembased php framework
 *	nino-ui-enter-held-js-smoke.js	DOM-light checks for the Enter key that is held down:
 *															what a dialog opens, what closes it and what sends a
 *															record, over the real building blocks (adminPage() of
 *															the harness).
 *
 *															Pinned: the repeats of an Enter that opened a dialog
 *															are not for its buttons; the repeats of an Enter that
 *															closed one are not for the button that gets the
 *															focus back (the dialog is not opened by the key that
 *															closed it); the repeats of an Enter that sent a record
 *															send nothing and are taken from the browser; the key
 *															let go ends it, and so does a window that loses the
 *															focus; an Enter that is pressed anew - after the
 *															release, or with no release seen - does what Enter
 *															does, on the opener, in the dialog and in the form of
 *															a record.
 *
 *	Usage: node tests/nino-ui-enter-held-js-smoke.js
 */

'use strict';

const { check, done, adminPage, element, findAll, fire } = require( './harness.js' );

const tag = ( root, name ) => findAll( root, el => el.tagName === name.toUpperCase() );

console.log('Nino.adminUi - the Enter key that is held down\n');

/**
 *	A page whose window takes the listeners of the capture phase and runs them ahead of the control, as a browser does, and whose button is pressed
 *	by Enter at the key going down (Chromium presses it at every repeat) unless a keydown was taken
 */
function world( late ) {

	const h = adminPage();
	const captured = { keydown : [], keyup : [] };
	const blurs = [];

	// The page listens from its first dialog or save: the stand-in takes the ones of the capture phase - the first place a
	// key reaches, ahead of every control - and a blur. A listener of the bubble phase is none the stand-in can run ahead of the control
	h.box.addEventListener = function( name, fn, options ) {
		if( name === 'blur' )
			blurs.push( fn );
		else if( captured[name] !== undefined && ( options === true || ( options !== null && typeof options === 'object' && options.capture === true ) ) )
			captured[name].push( fn );
	};
	h.ui._fenceListening = false;

	// The first dialog of a page is opened by an Enter that went down before anything listened: the page says so by the click that the key made
	if( late !== true )
		h.ui._enterListen();

	const w = {
		h : h,
		blur : function() { blurs.forEach( fn => fn( { type : 'blur' } ) ) },
		/** The key goes down on what has the focus: whether the window or a control took it, and whether it reached the control at all */
		down : function( event ) {
			const target = h.doc.activeElement ?? h.body;
			const out = { taken : false, reached : true };
			const ev = Object.assign( { type : 'keydown', key : 'Enter', repeat : false, bubbles : true, target : target, preventDefault : function() { out.taken = true }, stopPropagation : function() { out.stopped = true } }, event ?? {} );
			Object.defineProperty( ev, 'defaultPrevented', { get : function() { return out.taken } } );
			captured.keydown.forEach( fn => { if( out.stopped !== true ) fn( ev ) } );
			if( out.stopped === true ) {
				out.reached = false;
				return out;
			}
			target.dispatchEvent( ev );
			// The default action of Enter on a button is its press
			if( ev.key === 'Enter' && out.taken === false && target.tagName === 'BUTTON' && target.disabled !== true ) {
				h.box.event = { type : 'click', detail : 0 };
				fire( target, 'click' );
				delete h.box.event;
			}
			return out;
		},
		up : function( key ) { captured.keyup.forEach( fn => fn( { type : 'keyup', key : key ?? 'Enter' } ) ) },
		/** The key held: a press, then repeats */
		hold : function( repeats ) {
			const first = w.down();
			const rest = [];
			for( let i = 0; i < repeats; i++ )
				rest.push( w.down( { repeat : true } ) );
			return { first : first, rest : rest };
		},
	};

	return w;
}

/** A button that asks a question, as the page has it: its press opens confirm(), and the focus goes back to it */
function asker( w ) {

	const opener = element('button');
	const answers = [];

	opener.type = 'button';
	w.h.page.appendChild( opener );
	opener.addEventListener( 'click', function() {
		w.h.ui.confirm( 'routine', { title : 'Copy element', message : 'Copy it?', yes : 'Copy', no : 'Cancel', opener : opener, onChoose : answer => answers.push( answer ) } );
	} );

	return { opener : opener, answers : answers };
}

const open = w => w.h.dialogs.filter( d => d.open === true );

// --- a held Enter on the button that asks: the dialog opens once, and nothing in it is pressed ----------------------------------------------------------

{
	const w = world();
	const a = asker( w );

	a.opener.focus();
	const held = w.hold( 20 );

	check( 'Enter on the button that asks opens the question', w.h.dialogs.length === 1 && open( w ).length === 1 );
	check( 'the repeats of that Enter do not reach the buttons of the question: it stays open and unanswered', open( w ).length === 1 && a.answers.length === 0 && held.rest.every( one => one.reached === false && one.taken === true ) );

	w.up();

	// After the release the key is a key like any other
	const answer = w.down();
	check( 'a new Enter after the release presses the button that has the focus in the question, which answers it', answer.reached === true && open( w ).length === 0 && a.answers.length === 1 );
}

// --- a held Enter that closes the question: no question opens ----------------------------------------------------------------------------------------

{
	const w = world();
	const a = asker( w );

	a.opener.focus();
	w.down();
	w.up();
	check( 'a question is open for the next Enter', open( w ).length === 1 );

	// The person presses Enter on the answer and holds it
	const held = w.hold( 20 );

	check( 'Enter on the answer closes the question, once', a.answers.length === 1 && open( w ).length === 0 );
	check( 'the repeats do not press the button that got the focus back: no question is opened by the key that closed one', w.h.dialogs.length === 1 && held.rest.every( one => one.reached === false && one.taken === true ) );

	w.up();

	// A press that begins after the key was let go is a new Enter
	a.opener.focus();
	const fresh = w.hold( 0 );
	check( 'a new Enter after the release opens the question, as always', fresh.first.reached === true && w.h.dialogs.length === 2 && open( w ).length === 1 );
}

// --- the key let go and the press that begins end the hold ---------------------------------------------------------------------------------------------

{
	const w = world();
	const a = asker( w );
	const heard = [];
	const field = element('input');

	field.addEventListener( 'keydown', event => heard.push( event.repeat === true ) );
	w.h.page.appendChild( field );

	a.opener.focus();
	w.hold( 2 );
	w.up();
	field.focus();

	check( 'a key that is let go is no held key: a keydown that comes after the release reaches its control', w.down( { repeat : true } ).reached === true && heard.length === 1 );

	// The question is closed by the answer, and its key is held
	open( w )[0].close();
	w.up();
	a.opener.focus();
	w.down();
	w.up();
	w.hold( 1 );
	field.focus();
	heard.length = 0;

	check( 'the repeats of the Enter that closed a question do not reach the field that has the focus', w.down( { repeat : true } ).reached === false && heard.length === 0 );
	check( 'the press that begins is a new Enter, and so are its repeats: they reach the field', w.down().reached === true && w.down( { repeat : true } ).reached === true && heard.join() === 'false,true' );
}

// --- the first question of a page: the page listens from it, and the Enter that opened it went down before ---------------------------------------------

{
	const w = world( true );
	const a = asker( w );

	a.opener.focus();
	const held = w.hold( 5 );

	check( 'the first question of a page, asked by Enter, is not answered by the repeats of that Enter', open( w ).length === 1 && a.answers.length === 0 && held.rest.every( one => one.reached === false ) );
}

// --- what the fence is for, and what it is not for ----------------------------------------------------------------------------------------------------

{
	const w = world();
	const a = asker( w );

	a.opener.focus();
	w.down();
	w.up();
	w.hold( 1 );
	check( 'the question is answered by a held Enter: the fence stands', open( w ).length === 0 && w.down( { repeat : true } ).reached === false );

	check( 'a held Tab and a held Space pass while it stands', w.down( { key : 'Tab', repeat : true } ).reached === true && w.down( { key : ' ', repeat : true } ).reached === true );

	w.up( 'Tab' );
	w.up( ' ' );
	check( 'the key that is let go ends the hold only where it is Enter: the release of another key does not', w.down( { repeat : true } ).reached === false );
}

{
	const w = world();
	const a = asker( w );

	// A question that the mouse opened, while a key that began in another document - a frame - repeats here
	a.opener.focus();
	fire( a.opener, 'click' );
	check( 'a question is open that no Enter opened', open( w ).length === 1 );

	const next = w.down( { repeat : true } );
	check( 'no Enter of this page is down: the repeats that arrive are not taken, and the question is answered by the one that reaches its button', next.reached === true && a.answers.length === 1 );
}

// --- a press that begins before any release was seen is a new Enter ----------------------------------------------------------------------------------

{
	const w = world();
	const a = asker( w );

	a.opener.focus();
	w.hold( 3 );
	check( 'the key is held: the question stays open', open( w ).length === 1 );

	// The release of the key went to another window: no keyup came
	const fresh = w.down();
	check( 'a press that is no repeat is a new Enter even where no release was seen, and answers the question', fresh.reached === true && open( w ).length === 0 && a.answers.length === 1 );

	a.opener.focus();
	w.down( { repeat : true } );
	check( '...and the repeats after it are nobody\'s that closed the question: the opener is not pressed', w.h.dialogs.length === 1 );
}

{
	const w = world();
	const a = asker( w );

	a.opener.focus();
	w.hold( 2 );
	w.blur();

	const next = w.down( { repeat : true } );
	check( 'a window that loses the focus ends the held key: the next Enter that arrives is a key as any other', next.reached === true && open( w ).length === 0 && a.answers.length === 1 );
}

// --- a held Enter that sends a record: it is sent once, and the browser does not send it either -------------------------------------------------------

/** A record of one entry with one one-line field, which saves at once */
function recorded() {

	const w = world();
	const saves = [];
	const rows = [ { key : 'a', name : 'Alpha' } ];
	const record = w.h.ui.record( {
		screen : 'submissions',
		readOnly : false,
		directory : { rows : () => rows, reveal : function() {}, focusRow : function() {}, notice : function() {}, focusSearch : function() {} },
		keyOf : row => row.key,
		find : key => rows.find( row => row.key === key ) ?? null,
		title : row => row.name,
		labels : { position : '%s of %s', close : 'Close', prev : 'Previous', next : 'Next', save : 'Save', saveNext : 'Save and continue', closeButton : 'Close', deleted : 'Deleted.', saved : 'Saved.' },
		body : function( row ) {
			const wrap = element('div');
			wrap.appendChild( w.h.ui.textField( { label : 'Name', value : row.name, key : 'name' } ) );
			return wrap;
		},
		save : function( row, ctx, finished ) {
			saves.push( tag( ctx.form, 'input' )[0].value );
			finished( true, { row : row } );
		},
	} );

	record.open( 'a', {} );

	const dialog = open( w )[0];
	const input = tag( dialog, 'input' )[0];

	input.focus();

	return { w : w, record : record, saves : saves, dialog : dialog, input : input, form : tag( dialog, 'form' )[0] };
}

{
	const r = recorded();

	check( 'the record is open with the focus in its field', r.dialog !== undefined && r.input !== undefined && r.w.h.doc.activeElement === r.input );

	// The key that opened the record is let go: what is held is the Enter that sends it
	r.w.up();

	const held = r.w.hold( 20 );

	check( 'Enter in the field of a record of one field sends it, once', r.saves.length === 1 && held.first.taken === true );
	check( 'the repeats of the Enter that sent it are taken at the window: the field does not hear them, the record sends nothing and the browser does not send it at them either', r.saves.length === 1 && held.rest.every( one => one.reached === false && one.taken === true ) );

	r.w.up();

	const second = r.w.hold( 0 );
	check( 'a new Enter after the release sends the record, as always', r.saves.length === 2 && second.first.taken === true );
}

// --- the form takes the held key from the browser by itself: the window is not what keeps the record from sending twice ---------------------------

{
	const r = recorded();
	let taken = false;

	fire( r.form, 'keydown', { key : 'Enter', repeat : true, target : r.input, preventDefault : function() { taken = true } } );

	check( 'a held Enter that reaches the form of a record sends nothing and is taken from the browser, which would submit a form of one field at every repeat', r.saves.length === 0 && taken === true );

	taken = false;
	fire( r.form, 'keydown', { key : 'Enter', repeat : true, target : { tagName : 'TEXTAREA', type : 'textarea' }, preventDefault : function() { taken = true } } );

	check( '...a held Enter in a text of several lines is left to it', r.saves.length === 0 && taken === false );
}

done();
