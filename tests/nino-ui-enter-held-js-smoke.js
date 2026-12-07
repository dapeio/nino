/**
 *	Nino										A compact filesystembased php framework
 *	nino-ui-enter-held-js-smoke.js	DOM-light checks for the Enter key that is held down:
 *															what a dialog opens, over the real building blocks
 *															(adminPage() of the harness).
 *
 *															Pinned: the repeats of an Enter that opened a dialog
 *															are not for its buttons; the key let go ends it; an
 *															Enter that is pressed anew does what Enter does.
 *
 *	Usage: node tests/nino-ui-enter-held-js-smoke.js
 */

'use strict';

const { check, done, adminPage, element, fire } = require( './harness.js' );

console.log('Nino.adminUi - the Enter key that is held down\n');

/**
 *	A page whose window takes the listeners of the capture phase and runs them ahead of the control, as a browser does, and whose button is pressed
 *	by Enter at the key going down (Chromium presses it at every repeat) unless a keydown was taken
 */
function world( late ) {

	const h = adminPage();
	const captured = { keydown : [], keyup : [] };
	const blurs = [];

	// The page listens from its first dialog: the stand-in takes the ones of the capture phase - the first place a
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

done();
