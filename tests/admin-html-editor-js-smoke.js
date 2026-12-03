/**
 *	Nino											A compact filesystembased php framework
 *	admin-html-editor-js-smoke.js	What the workbench's rich-text editor does with a
 *																stored value. The value comes from an element or a
 *																text file, which AGENTS.md lists as untrusted: the
 *																save path sanitises, a record written by hand, by an
 *																import or by a module that writes elements without
 *																the panel does not go through it.
 *
 *																Node has no DOM, so what runs here is the editor's
 *																own href rule, lifted out of the file, and the
 *																shape of the load path - that it rebuilds the value
 *																instead of assigning it. The browser half is in
 *																the patch that brought this file: measured in
 *																Chromium, an onerror handler in a stored value ran
 *																with the editor's session before, and runs no
 *																longer.
 *
 *																The address of a link runs the real file over a stand-in of
 *																an element: Enter there sets the link once, a held key does
 *																not set it twice, the key that set it does nothing in the
 *																editor until it is let go, and a composition is left alone.
 *
 *																The bar of a link closes on Escape without the record asking
 *																to leave, and a new link is left with the caret behind it.
 *
 *	Usage: node tests/admin-html-editor-js-smoke.js
 */

'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { check, done, element, findAll, fire, load } = require( './harness.js' );

const source = fs.readFileSync( path.join( __dirname, '../_admin/assets/html-editor.js' ), 'utf8' );


// --- The load path ---------------------------------------------------------

console.log( 'html-editor.js - a stored value is rebuilt, not assigned\n' );

check( 'the editor has a load path of its own', /function load\(\s*into,\s*value,\s*profile\s*\)/.test( source ) === true );
check( '...which parses the value without running it', source.includes( "new DOMParser().parseFromString" ) === true );
check( '...and empties the field with textContent rather than markup', source.includes( "into.textContent = ''" ) === true );

// The two places a stored value used to be assigned straight to innerHTML
check( 'the editor is filled through it when it is built', source.includes( 'load( content, value, profile )' ) === true );
check( '...and when a value is handed to it later', source.includes( 'load( content, html, profile )' ) === true );

// Emptying a container with innerHTML = '' is not assigning a value to it
const assignments = ( source.match( /innerHTML\s*=[^\n]*/g ) || [] ).filter( function( line ) { return /innerHTML\s*=\s*''\s*;/.test( line ) === false } );
check( 'nothing assigns a value to innerHTML any more'+ ( assignments.length === 0 ? '' : ' - found: '+ assignments.join( ' | ' ) ), assignments.length === 0 );


// --- The href rule ---------------------------------------------------------

console.log( '\nhtml-editor.js - which hrefs a rebuilt link keeps\n' );

// Lifted out of the file and run as it stands there: the rule has to be the
// same one \Nino\Html::_safeHref() applies on the way in, or the editor and
// the server disagree about what a link is
const safeHrefSource = source.slice( source.indexOf( 'function safeHref' ) );
const safeHref = new Function( 'return '+ safeHrefSource.slice( 0, safeHrefSource.indexOf( '\n\t}' ) + 3 ) )();

const kept = [ '#anchor', '/contact', '/de/kontakt', 'https://example.com/x', 'http://example.com', 'mailto:post@example.com', 'tel:+49123' ];
const dropped = [ 'javascript:alert(1)', 'JavaScript:alert(1)', 'data:text/html,<script>x</script>', '//evil.example/phish', '/\\evil.example', 'vbscript:x', '', '   ' ];

check( 'every href a link may keep is kept', kept.every( function( href ) { return safeHref( href ) === href } ) );
check( 'every href a link may not keep is dropped', dropped.every( function( href ) { return safeHref( href ) === null } ) );
check( 'an href is trimmed before it is judged', safeHref( '  /contact  ' ) === '/contact' );
check( 'a scheme hiding behind whitespace is still judged', safeHref( '  javascript:alert(1)' ) === null );


// --- The formats -----------------------------------------------------------

console.log( '\nhtml-editor.js - what each format lets the editor hold\n' );

// The table the editor reads a format from, lifted out as it stands: the same
// three \Nino\Html::sanitizeHtml() knows, and the one an unknown name falls back to
const profilesSource = source.slice( source.indexOf( 'const PROFILES = ' ) + 'const PROFILES = '.length );
const PROFILES = new Function( 'return '+ profilesSource.slice( 0, profilesSource.indexOf( '\n\t};' ) + 3 ) )();

check( 'the editor knows inline, lines and blocks, and nothing else', Object.keys( PROFILES ).join() === 'inline,lines,blocks' );
check( 'inline holds no break, lines holds breaks, blocks holds breaks and blocks', PROFILES.inline.breaks === false && PROFILES.inline.blocks === false
	&& PROFILES.lines.breaks === true && PROFILES.lines.blocks === false
	&& PROFILES.blocks.breaks === true && PROFILES.blocks.blocks === true );
check( 'a format that is no profile - plain among them, a plain field is a textarea - is read as inline', /PROFILES\[format\]\s*\?\?\s*PROFILES\.inline/.test( source ) === true );
check( 'aria-multiline says so wherever the format has more than a line', source.includes( "'aria-multiline', profile.breaks === true ? 'true' : 'false'" ) === true );
check( 'the list buttons are only built where the format has blocks', /if\( profile\.blocks === true \)\s*\[ 'ul', 'ol' \]\.forEach/.test( source ) === true );

// A value is read into blocks the way \Nino\Html::_sanitizeBlocks() reads it (tests/html-smoke.php
// holds the vectors): an item outside a list is a paragraph, and loose content is one walk, so what a
// block in it unwrapped keeps its neighbours apart
check( 'an item outside a list is a paragraph, as on the server', source.includes( "PARAGRAPHS.indexOf( tag ) !== -1 || tag === 'li'" ) === true );
check( 'loose nodes share one boundary state, text among them', source.includes( 'walk( [ node ], loose, profile, state, false )' ) === true && /if\( state\.ended === true \)\s*separate\( loose, part, profile \);/.test( source ) === true );

// The labels of every toolbar button, the two lists included, are fills in both languages
const labelTags = [ 'strong', 'em', 'span', 'code', 'a', 'ul', 'ol', 'linkplaceholder', 'linkok', 'linkcancel', 'formatting', 'content' ];
[ 'en_US', 'de_DE' ].forEach( function( locale ) {
	const words = fs.readFileSync( path.join( __dirname, '../_admin/text/'+ locale+ '.php' ), 'utf8' );
	check( locale+ ': every label the toolbar builds has words, '+ labelTags.join( ', ' ), labelTags.every( function( tag ) { return words.includes( "[[/_admin/htmleditor/label/"+ tag+ "]]'" ) } ) );
} );
check( 'the toolbar builds a label from the tag it is for, which the static fill check cannot see - so it is checked above', source.includes( "getText('/_admin/htmleditor/label/'+ kind)" ) === true && source.includes( "getText('/_admin/htmleditor/label/'+ tag)" ) === true );


// --- Keyboard shortcuts ----------------------------------------------------

console.log( '\nhtml-editor.js - Ctrl/Cmd+B and +I are the two tags, U is not a tag at all\n' );

const shortcutSource = source.slice( source.indexOf( 'function shortcutTag' ) );
const shortcutTag = new Function( 'return '+ shortcutSource.slice( 0, shortcutSource.indexOf( '\n\t}' ) + 3 ) )();
const press = function( key, modifiers ) { return shortcutTag( Object.assign( { key : key, ctrlKey : false, metaKey : false, altKey : false, shiftKey : false }, modifiers ) ) };

check( 'Ctrl+B is bold, Ctrl+I italic - in either case', press( 'b', { ctrlKey : true } ) === 'strong' && press( 'I', { ctrlKey : true } ) === 'em' );
check( '...and Cmd on a Mac the same', press( 'b', { metaKey : true } ) === 'strong' && press( 'i', { metaKey : true } ) === 'em' );
check( 'Ctrl+U is swallowed - the answer is "", not "u": nothing is made of it', press( 'u', { ctrlKey : true } ) === '' );
check( 'a key with neither Ctrl nor Cmd is not a shortcut', press( 'b', {} ) === null && press( 'u', {} ) === null );
check( 'Alt or Shift in the combination leaves it to the browser: AltGr reports Ctrl and Alt together', press( 'b', { ctrlKey : true, altKey : true } ) === null && press( 'i', { ctrlKey : true, shiftKey : true } ) === null && press( 'u', { metaKey : true, altKey : true } ) === null );
check( 'every other key with Ctrl is none of ours - Ctrl+Z, Ctrl+A, Ctrl+K stay the browser\'s', [ 'z', 'a', 'k', 'x', 'Enter' ].every( function( key ) { return press( key, { ctrlKey : true } ) === null } ) );
check( 'the shortcuts reach applyFormat() through the keydown handler, and a swallowed key does nothing else', /const shortcut = shortcutTag\( ev \);\s*if\( shortcut !== null \) \{\s*ev\.preventDefault\(\);\s*if\( shortcut !== '' \)\s*applyFormat\( shortcut \);/.test( source ) === true );
check( 'the two buttons announce their shortcuts', source.includes( "'Control+B Meta+B'" ) === true && source.includes( "'Control+I Meta+I'" ) === true );


// --- What the editor leaves to the browser, and what it does not ----------

console.log( '\nhtml-editor.js - Enter, formats and drops are the editor\'s, not the browser\'s\n' );

check( 'a beforeinput handler cancels the browser\'s own formatting', /addEventListener\( 'beforeinput'/.test( source ) === true && source.includes( "/^format/.test( type ) === true" ) === true );
check( '...and the lists, rules and links the browser can insert on its own', [ 'insertOrderedList', 'insertUnorderedList', 'insertHorizontalRule', 'insertLink' ].every( function( type ) { return source.includes( "type === '"+ type+ "'" ) } ) );
check( 'insertParagraph and insertLineBreak are handled there too - a mobile or IME keyboard reports Enter there and not in keydown', source.includes( "type === 'insertParagraph' || type === 'insertLineBreak'" ) === true );
check( 'a drop is taken as plain text, in the profile\'s own way', source.includes( "type === 'insertFromDrop'" ) === true && /insertFromDrop[\s\S]{0,400}getData\('text\/plain'\)[\s\S]{0,400}insertPlainText\( text \)/.test( source ) === true );
check( 'paste goes through the same function', /addEventListener\( 'paste'[\s\S]{0,300}insertPlainText\( \( ev\.clipboardData/.test( source ) === true );
check( 'Enter is the editor\'s in keydown, and an IME composition is left alone', /ev\.isComposing === true \|\| ev\.keyCode === 229[\s\S]{0,800}ev\.key === 'Enter'[\s\S]{0,100}ev\.preventDefault\(\);\s*enter\( ev\.shiftKey === true \)/.test( source ) === true );
check( 'in the inline format Enter makes nothing: enter() returns before anything is built', /function enter\( lineBreak \) \{\s*if\( profile\.breaks === false \)\s*return;/.test( source ) === true );
check( 'in blocks Backspace and Delete are only the editor\'s at the edge of a block', /profile\.blocks === true && \( ev\.key === 'Backspace' \|\| ev\.key === 'Delete' \) && mergeAtBoundary\( ev\.key \) === true/.test( source ) === true );
check( 'the editor makes no <b>, <i> or <u>, and no style', /createElement\(\s*'(b|i|u)'\s*\)/.test( source ) === false && /\.style\.(?!setProperty)/.test( source ) === false );
check( 'what the browser leaves behind is cleaned on every input: a styled span, a div, a bare run of text', source.includes( "'span[style], span[class]'" ) === true && source.includes( "'div, h1, h2, h3, h4, h5, h6, blockquote'" ) === true );
check( 'removeEmptyTags() stays inline-only, so the <p><br></p> a caret stands on is never taken', /querySelectorAll\( TAGS\.join\(','\) \)/.test( source ) === true );
check( 'a selection that crosses a line or a block is wrapped run by run, and never flattened into one tag', source.includes( 'wrapRun(' ) === true && /node\.tagName === 'BR'\s*\)\s*run = null/.test( source ) === true );
check( 'the value the editor hands back leaves out what only holds a caret: a trailing <br>, an empty paragraph or item', /function serialize\(\)[\s\S]*?trimBreaks\( block \)[\s\S]*?block\.remove\(\)/.test( source ) === true );

// --- The handle ------------------------------------------------------------

console.log( '\nhtml-editor.js - what a form can tell the editor about its field\n' );

check( 'the box the handle acts on is the role=textbox element', /const content = dc\.createElement\('div'\);[\s\S]{0,200}content\.setAttribute\( 'role', 'textbox' \)/.test( source ) === true );

// Lifted out of the file and run as it stands there, against a stand-in for the text box
const start = source.indexOf( 'focus : function() {' );
const end = source.indexOf( 'destroy : function() {' );
const attributes = {};
let focused = 0;
const content = {
	focus : function() { focused++ },
	setAttribute : function( name, value ) { attributes[name] = value },
	removeAttribute : function( name ) { delete attributes[name] },
};
const handle = new Function( 'content', 'return { '+ source.slice( start, end ).trim().replace( /,\s*$/, '' ) + ' }' )( content );

handle.focus();
check( 'focus() puts the caret in the text box', focused === 1 );
handle.mark( { required : true } );
check( 'mark() puts aria-required on the text box', attributes['aria-required'] === 'true' && attributes['aria-invalid'] === undefined );
handle.mark( { invalid : true, describedBy : 'err-1' } );
check( '...and aria-invalid and the explaining element beside it, leaving what it was not told about as it was',
	attributes['aria-required'] === 'true' && attributes['aria-invalid'] === 'true' && attributes['aria-describedby'] === 'err-1' );
handle.mark( { invalid : false, describedBy : '' } );
check( '...false and an empty id let go of them again', attributes['aria-invalid'] === undefined && attributes['aria-describedby'] === undefined && attributes['aria-required'] === 'true' );
handle.mark( { required : false } );
check( '...required: false takes aria-required off', Object.keys( attributes ).length === 0 );

// --- The address of a link -------------------------------------------------

console.log( '\nhtml-editor.js - Enter in the address of a link applies the link\n' );

// The editor as the file has it, built over the stand-in of an element: a page has no selection here, so what is seen is the button that Enter presses and,
// as the editor asks the page for its selection whenever it acts on Enter, the number of those questions
function linkEditor() {

	const doc = { createElement : tag => element( tag ), addEventListener : function() {}, removeEventListener : function() {}, documentElement : element('html'), body : element('body') };
	const e = { asked : 0, clicks : 0 };
	const win = { Nino : { content : { getText : key => key } }, document : doc, getSelection : function() { e.asked++; return { rangeCount : 0 } } };
	const context = vm.createContext( { DOMParser : function() { this.parseFromString = () => ( { body : { childNodes : [] } } ) }, window : win, document : doc, Nino : win.Nino } );
	load( '_admin/assets/html-editor.js', context );

	const box = element('div');
	win.Nino.admin.htmlEditor.create( box, '', 100, 0, 'blocks' );

	const address = findAll( box, el => el.tagName === 'INPUT' )[0];
	const ok = findAll( box, el => el.tagName === 'BUTTON' && el.textContent === '/_admin/htmleditor/label/linkok' )[0];
	const text = findAll( box, el => String( el.className ).split(/\s+/).indexOf( 'nino-admin-richtext-content' ) !== -1 )[0];
	e.bar = findAll( box, el => String( el.className ).split(/\s+/).indexOf( 'nino-admin-richtext-linkbar' ) !== -1 )[0];
	ok.addEventListener( 'click', function() { e.clicks++ } );

	// A key on a control: whether the editor took it from the browser
	e.press = function( target, event ) {
		let taken = false;
		target.dispatchEvent( Object.assign( { type : 'keydown', key : 'Enter', bubbles : true, preventDefault : function() { taken = true } }, event ?? {} ) );
		return taken;
	};
	e.enter = event => e.press( address, event );
	e.type = event => e.press( text, event );
	e.release = () => text.dispatchEvent( { type : 'keyup', key : 'Enter', bubbles : true } );
	e.blur = () => text.dispatchEvent( { type : 'blur', bubbles : false } );

	return e;
}

{
	const e = linkEditor();

	const taken = e.enter();
	check( 'Enter in the address of a link presses its OK button and takes the key, so that the form the editor stands in does not save', e.clicks === 1 && taken === true );

	// Each condition of the listener alone
	const left = [ e.enter( { isComposing : true } ), e.enter( { keyCode : 229 } ), e.enter( { key : 'a' } ), e.enter( { key : 'Tab' } ) ];
	check( '...a key of a composition (either sign of it) and any other key press nothing and are left to the browser', e.clicks === 1 && left.every( value => value === false ) );

	const held = e.enter( { repeat : true } );
	check( '...a repeat of the key takes it and presses nothing twice', e.clicks === 1 && held === true );
}

{
	// The key that set the link does nothing in the editor until it is let go: the linked text is still selected, and an Enter there replaces it
	const e = linkEditor();
	e.enter();
	const asked = e.asked;
	const taken = e.type( { repeat : true } );
	check( 'once the link is set, a repeat of the Enter that set it reaches the editor as nothing: the key is taken and the editor does not act on it', taken === true && e.asked === asked );

	e.release();
	e.type();
	check( '...let go, an Enter in the editor is the editor\'s as before', e.asked === asked + 1 );

	e.enter();
	e.blur();
	const before = e.asked;
	e.type();
	check( '...so is one after the editor lost the focus', e.asked === before + 1 );
}

{
	// A link that was not set (the bar stays open) holds nothing back
	const e = linkEditor();
	e.bar.hidden = false;
	e.enter();
	const asked = e.asked;
	e.type();
	check( 'where Enter set no link, the next Enter in the editor is the editor\'s', e.asked === asked + 1 );
}


// --- The bar of a link: Escape, and the place the caret is left at --------

console.log( '\nhtml-editor.js - Escape closes the bar of a link, and the text of a new link is not left selected\n' );

// The editor as the file has it over a stand-in of the page that has a selection to put ranges on. A text of one word in the box is the selection;
// the Link button opens the bar on it; keys are sent from the control they are pressed on up through the parents, where a listener that stops an
// event ends the walk, as in a page - the box stands for the record the editor is in
function barEditor() {

	const e = { reached : [], selected : [], asked : 0 };
	const doc = { createElement : function( tag ) { const el = element( tag ); Object.defineProperty( el, 'childNodes', { get : () => el.children } ); Object.defineProperty( el, 'lastChild', { get : () => el.children[el.children.length - 1] ?? null } ); return el }, createTextNode : function( data ) { const node = Object.assign( element('#text'), { nodeType : 3, data : data } ); Object.defineProperty( node, 'parentElement', { get : () => node.parentNode } ); return node }, addEventListener : function() {}, removeEventListener : function() {}, documentElement : element('html'), body : element('body') };

	// A range over what a node holds, as far as the editor reads one
	doc.createRange = function() {
		const range = {
			collapsed : false,
			startContainer : null, startOffset : 0, endContainer : null, endOffset : 0,
			commonAncestorContainer : null,
			selectNodeContents : function( node ) { range.startContainer = range.endContainer = range.commonAncestorContainer = node; range.startOffset = 0; range.endOffset = node.children.length },
			setStartAfter : function( node ) { range.startContainer = range.endContainer = range.commonAncestorContainer = node.parentNode; range.startOffset = range.endOffset = node.parentNode.children.indexOf( node ) + 1 },
			setStart : function( node, offset ) { range.startContainer = range.commonAncestorContainer = node; range.startOffset = offset },
			setEnd : function( node, offset ) { range.endContainer = node; range.endOffset = offset },
			collapse : function() { range.collapsed = true },
			cloneRange : function() { return Object.assign( {}, range ) },
			toString : () => range.text ?? range.startContainer.data ?? '',
			intersectsNode : () => true,
			deleteContents : function() { const node = range.node ?? range.startContainer; node.parentNode.removeChild( node ) },
			insertNode : function( node ) { content.appendChild( node ) },
		};
		return range;
	};

	let chosen = null;
	// The walk of a run of text: the one word in the box
	doc.createTreeWalker = function( root ) { return { currentNode : root.children[0], nextNode : () => null } };

	const win = { Nino : { content : { getText : key => key } }, document : doc, getSelection : () => ( {
		get rangeCount() { e.asked++; return chosen === null ? 0 : 1 },
		getRangeAt : () => chosen,
		removeAllRanges : function() { chosen = null },
		addRange : function( range ) { chosen = range; e.selected.push( range ) },
	} ) };
	const context = vm.createContext( { DOMParser : function() { this.parseFromString = () => ( { body : { childNodes : [] } } ) }, window : win, document : doc, Nino : win.Nino, NodeFilter : { SHOW_TEXT : 4, SHOW_ELEMENT : 1 } } );
	load( '_admin/assets/html-editor.js', context );

	const record = element('div');
	const box = element('div');
	record.appendChild( box );
	win.Nino.admin.htmlEditor.create( box, '', 100, 0, 'lines' );

	const named = name => el => String( el.className ).split(/\s+/).indexOf( name ) !== -1;
	const content = findAll( box, named( 'nino-admin-richtext-content' ) )[0];
	const linkbar = findAll( box, named( 'nino-admin-richtext-linkbar' ) )[0];
	const address = findAll( linkbar, el => el.tagName === 'INPUT' )[0];
	const [ ok, cancel ] = findAll( linkbar, el => el.tagName === 'BUTTON' );
	const button = findAll( box, el => el.dataset.tag === 'a' )[0];

	// What the record would do with an Escape that reached it
	record.addEventListener( 'keydown', function( ev ) { e.reached.push( ev.key ) } );

	e.content = content;
	e.linkbar = linkbar;
	e.link = null;

	// The text "world" is selected, the bar is opened on it, and an address is typed
	e.open = function() {
		content.children.length = 0;
		const word = doc.createTextNode( 'world' );
		word.length = 5;
		content.appendChild( word );
		content.textContent = 'world';
		const range = doc.createRange();
		range.selectNodeContents( content );
		range.collapsed = false;
		range.commonAncestorContainer = word;
		range.text = 'world';
		range.node = word;
		chosen = range;
		e.range = range;
		e.selected.length = 0;
		fire( button, 'click' );
		// The focus is in the address: the page's selection is not the text's
		chosen = null;
		address.value = '/contact';
		content.focused = false;
		return e;
	};

	e.press = function( target, event ) {
		let stopped = false;
		let taken = false;
		for( let node = target; node !== null && stopped === false; node = node.parentNode )
			fire( node, 'keydown', Object.assign( { key : 'Enter', preventDefault : function() { taken = true }, stopPropagation : function() { stopped = true } }, event ?? {} ) );
		return taken;
	};
	e.address = address;
	e.ok = ok;
	e.cancel = cancel;
	e.chosen = () => chosen;

	// What the editor asks the page for its selection whenever it acts on Enter: with none in the page that is the whole of it, and the number of the questions says
	// whether it acted
	e.deselect = function() { chosen = null; return e };
	e.links = () => content.children.filter( el => el.tagName === 'A' );

	return e;
}

{
	const e = barEditor().open();
	check( 'the Link button opens the bar on the selected text', e.linkbar.hidden === false );

	const taken = e.press( e.address, { key : 'Escape' } );
	check( 'Escape in the address closes the bar and takes the key, so that it does not reach the record the editor stands in', e.linkbar.hidden === true && taken === true && e.reached.length === 0 );
	check( '...the focus is in the editor and the text that was selected is selected as it was', e.content.focused === true && e.chosen()?.node === e.range.node );
	check( '...no link was made', e.links().length === 0 );

	e.content.dispatchEvent( { type : 'keyup', key : 'Escape', bubbles : true } );
	e.press( e.content, { key : 'Escape' } );
	check( 'a second Escape, in the editor, is not taken: it reaches the record as it does there', e.reached.join() === 'Escape' );
}

{
	const e = barEditor().open();
	e.press( e.ok, { key : 'Escape' } );
	check( 'Escape on the OK button closes the bar the same way', e.linkbar.hidden === true && e.reached.length === 0 && e.content.focused === true );

	e.open();
	e.press( e.cancel, { key : 'Escape' } );
	check( '...and on the Cancel button', e.linkbar.hidden === true && e.reached.length === 0 && e.content.focused === true );

	e.open();
	e.cancel.click();
	check( 'the Cancel button closes the bar and puts the focus and the selection back', e.linkbar.hidden === true && e.content.focused === true && e.chosen()?.node === e.range.node && e.links().length === 0 );
}

{
	// A key the browser is composing with is the composition's
	const e = barEditor().open();
	const left = [ e.press( e.address, { key : 'Escape', isComposing : true } ), e.press( e.address, { key : 'Escape', keyCode : 229 } ), e.press( e.address, { key : 'a' } ) ];
	check( 'an Escape of a composition (either sign of it) and any other key leave the bar open and are left to the browser', e.linkbar.hidden === false && left.every( value => value === false ) && e.reached.length === 3 );
}

{
	const e = barEditor().open();
	e.ok.click();
	const link = e.links()[0];
	const caret = e.chosen();
	check( 'OK makes the link', e.links().length === 1 && link.href === '/contact' && link.textContent === 'world' && e.linkbar.hidden === true );
	check( '...and leaves the caret behind it with nothing selected: the next Enter or character does not replace the link', caret.collapsed === true && caret.startContainer === e.content && caret.startOffset === e.content.children.indexOf( link ) + 1 && caret.endOffset === caret.startOffset );
}

{
	// A held Enter on OK sets the link once, and the repeats do nothing in the editor until the key is let go
	const e = barEditor().open();
	const first = e.press( e.ok );
	const links = e.links().length;
	e.deselect();
	const repeat = e.press( e.ok, { repeat : true } );
	const held = e.asked;
	const tabbed = e.press( e.content, { repeat : true } );
	check( 'Enter on the OK button sets the link and takes the key, so that its own click does not set it twice', first === true && links === 1 && e.links().length === 1 && repeat === true );
	check( '...the repeat that reaches the editor is taken and does not act', tabbed === true && e.asked === held );

	e.content.dispatchEvent( { type : 'keyup', key : 'Enter', bubbles : true } );
	const acted = e.asked;
	e.press( e.content );
	check( '...let go, an Enter in the editor is the editor\'s', e.asked === acted + 1 );
}

{
	// A held Enter on Cancel drops the link once, and the repeats do nothing in the editor: the text is selected by then
	const e = barEditor().open();
	const first = e.press( e.cancel );
	e.deselect();
	const asked = e.asked;
	const repeat = e.press( e.cancel, { repeat : true } );
	const reached = e.press( e.content, { repeat : true } );
	check( 'Enter on the Cancel button closes the bar, makes no link and takes the key', first === true && e.linkbar.hidden === true && e.links().length === 0 && repeat === true );
	check( '...the repeats that reach the editor are taken and do not act', reached === true && e.asked === asked );

	e.content.dispatchEvent( { type : 'keyup', key : 'Enter', bubbles : true } );
	e.press( e.content );
	check( '...let go, an Enter in the editor is the editor\'s', e.asked === asked + 1 );
}

{
	// A held Escape closes the bar once; the repeats reach the editor, and from there the record, which would ask whether to leave
	const e = barEditor().open();
	e.press( e.address, { key : 'Escape' } );
	const repeat = e.press( e.content, { key : 'Escape', repeat : true } );
	check( 'the repeats of the Escape that closed the bar are taken and do not reach the record', repeat === true && e.reached.length === 0 );

	// Only the held key is fenced: an Enter pressed while the Escape is still down is the editor's (measured in Chromium: a fence on any key swallowed it)
	e.deselect();
	const before = e.asked;
	e.press( e.content );
	check( '...while it is held, an Enter in the editor is the editor\'s', e.asked === before + 1 );
	e.reached.length = 0;

	e.content.dispatchEvent( { type : 'keyup', key : 'Escape', bubbles : true } );
	e.press( e.content, { key : 'Escape' } );
	check( '...let go, an Escape in the editor reaches the record', e.reached.join() === 'Escape' );

	e.open();
	e.press( e.address, { key : 'Escape' } );
	e.content.dispatchEvent( { type : 'blur', bubbles : false } );
	e.press( e.content, { key : 'Escape' } );
	check( '...so is one after the editor lost the focus', e.reached.length === 2 );
}

{
	// The release of the key that closed the bar was not seen (the keyup went elsewhere): a press that is new, not a repeat, is the editor's all the same
	const e = barEditor().open();
	e.press( e.ok );
	e.deselect();
	const held = e.asked;
	const repeat = e.press( e.content, { repeat : true } );
	check( 'after OK by Enter whose keyup was not seen, a repeat of the Enter is still taken and does not act', repeat === true && e.asked === held );
	e.press( e.content, { repeat : false } );
	check( '...and a new Enter in the editor acts', e.asked === held + 1 );
	e.deselect();
	e.press( e.content );
	check( '...as does the next one: the fence is over', e.asked === held + 2 );
}

{
	const e = barEditor().open();
	e.press( e.cancel );
	e.deselect();
	const before = e.asked;
	e.press( e.content, { repeat : true } );
	e.press( e.content );
	check( 'after Cancel by Enter whose keyup was not seen, a new Enter in the editor acts and a repeat before it did not', e.asked === before + 1 );
}

{
	const e = barEditor().open();
	e.press( e.address, { key : 'Escape' } );
	const held = e.press( e.content, { key : 'Escape', repeat : true } );
	check( 'after Escape in the bar whose keyup was not seen, a repeat of it is taken', held === true && e.reached.length === 0 );
	const fresh = e.press( e.content, { key : 'Escape' } );
	check( '...and a new Escape in the editor reaches the record', fresh === false && e.reached.join() === 'Escape' );
}

{
	// The new press ends the fence: the repeats of the key held from then on are the editor's, as without a bar
	const e = barEditor().open();
	e.press( e.ok );
	e.deselect();
	e.press( e.content );
	const held = e.asked;
	e.press( e.content, { repeat : true } );
	e.press( e.content, { repeat : true } );
	check( 'after a new Enter that followed an unseen release, the repeats of that Enter act in the editor', e.asked === held + 2 );

	const f = barEditor().open();
	f.press( f.address, { key : 'Escape' } );
	f.press( f.content, { key : 'Escape' } );
	f.reached.length = 0;
	f.press( f.content, { key : 'Escape', repeat : true } );
	check( '...and so do the repeats of a new Escape: they reach the record', f.reached.join() === 'Escape' );
}

{
	// A click does not hold the key back: the Enter after it is the editor's at once
	const e = barEditor().open();
	e.ok.click();
	e.deselect();
	const acted = e.asked;
	e.press( e.content );
	check( 'after OK was clicked, the next Enter in the editor is not held back', e.asked === acted + 1 );
}

{
	// Enter on OK with no address sets no link and the bar stays
	const e = barEditor().open();
	e.address.value = '';
	e.press( e.ok );
	check( 'Enter on OK where no address is typed sets no link and leaves the bar open', e.links().length === 0 && e.linkbar.hidden === false );
}


// --- The limit -------------------------------------------------------------

console.log( '\nhtml-editor.js - the limit is counted in the unit of the server, and a cut keeps a character whole\n' );

// The editor as the file has it, over a stand-in of the page that has the one thing a cut needs: a text in the box, which a walker reads node by node and a
// range cuts. What is typed is put into the text and the box is told with an input event, as in a page: the cut is the editor's own
function cuttingEditor( maxlength, held ) {

	const nodes = [ { nodeType : 3, data : held } ];
	const doc = { createElement : tag => element( tag ), addEventListener : function() {}, removeEventListener : function() {}, documentElement : element('html'), body : element('body') };

	doc.createTreeWalker = function() {
		let at = 0;
		return { nextNode : () => nodes[at++] ?? null };
	};
	doc.createRange = function() {
		const range = { setStart : ( node, offset ) => { range.node = node; range.offset = offset }, setEndAfter : function() {}, selectNodeContents : function() {}, collapse : function() {},
			deleteContents : function() { range.node.data = range.node.data.slice( 0, range.offset ); nodes.splice( nodes.indexOf( range.node ) + 1 ) } };
		return range;
	};

	const win = { Nino : { content : { getText : key => key } }, document : doc, getSelection : () => ( { rangeCount : 0, removeAllRanges : function() {}, addRange : function() {} } ) };
	const context = vm.createContext( { DOMParser : function() { this.parseFromString = () => ( { body : { childNodes : [] } } ) }, window : win, document : doc, Nino : win.Nino, NodeFilter : { SHOW_TEXT : 4, SHOW_ELEMENT : 1 } } );
	load( '_admin/assets/html-editor.js', context );

	const box = element('div');
	const editor = win.Nino.admin.htmlEditor.create( box, '', maxlength, 0, 'inline' );
	const content = findAll( box, el => String( el.className ).split(/\s+/).indexOf( 'nino-admin-richtext-content' ) !== -1 )[0];

	Object.defineProperty( content, 'textContent', { get : () => nodes.map( node => node.data ).join(''), set : function() {} } );
	content.lastChild = { nodeType : 3 };

	return {
		editor : editor,
		text : () => nodes.map( node => node.data ).join(''),
		counter : () => findAll( box, el => String( el.className ).split(/\s+/).indexOf( 'nino-admin-char-counter' ) !== -1 )[0].textContent,
		// The text becomes what the browser made of a key or a paste, and the box hears it
		typed : function( text ) { nodes[0].data = text; fire( content, 'input' ) },
	};
}

{
	const e = cuttingEditor( 4, '' );
	e.typed( 'abc\u{1F600}' );
	check( 'an emoji typed where one unit is left is cut whole: the text keeps its three characters and not half of the emoji', e.text() === 'abc' );
	e.typed( 'abcd\u{1F600}' );
	check( '...a text cut where no pair is, is cut where the limit is', e.text() === 'abcd' );
	e.typed( 'a\u{1F600}b\u{1F600}' );
	check( '...an emoji that ends at the limit stays whole, the one after it goes whole', e.text() === 'a\u{1F600}b' );
	e.typed( '\u{1F600}\u{1F600}\u{1F600}' );
	check( '...and one emoji of three that fit the limit twice: the two that fit stay', e.text() === '\u{1F600}\u{1F600}' );
}

{
	const e = cuttingEditor( 1, '' );
	e.typed( '\u{1F600}' );
	check( 'a limit of one unit holds no emoji, and keeps none of its halves', e.text() === '' );
}

{
	// The limit that is lowered under the text the editor holds: the caller names at least the length of the text, so that the next edit - a deletion -
	// takes one character and not the end of the text (measured in Chromium: a limit of 5 typed under a text of 40, and a Backspace, left five characters)
	const text = 'x'.repeat( 40 );
	const e = cuttingEditor( 20, '' );
	e.editor.limit( 40, 5 );
	e.typed( text.slice( 0, 39 ) );
	check( 'a text of 40 under a limit of 5 that is named with its own length is kept by an edit that deletes a character, and counts to the limit of 5', e.text() === text.slice( 0, 39 ) && e.counter() === '39 / 5' );
	e.editor.limit( 5 );
	e.typed( text.slice( 0, 38 ) );
	check( '...and is cut at the next edit where the limit named is the 5', e.text() === 'xxxxx' );
}

{
	// The counter counts to the limit the caller names, the field takes the larger one: a text over the limit of its key
	const doc = { createElement : tag => element( tag ), addEventListener : function() {}, removeEventListener : function() {}, documentElement : element('html'), body : element('body') };
	const win = { Nino : { content : { getText : key => key } }, document : doc, getSelection : function() { return { rangeCount : 0 } } };
	const context = vm.createContext( { DOMParser : function() { this.parseFromString = () => ( { body : { childNodes : [] } } ) }, window : win, document : doc, Nino : win.Nino } );
	load( '_admin/assets/html-editor.js', context );
	const box = element('div');
	const editor = win.Nino.admin.htmlEditor.create( box, '', 30, 0, 'inline' );
	const counter = findAll( box, el => String( el.className ).split(/\s+/).indexOf( 'nino-admin-char-counter' ) !== -1 )[0];
	const built = counter.textContent;
	editor.limit( 30, 10 );
	const named = counter.textContent;
	editor.limit( 12 );
	check( 'the counter counts to the limit it was built with, to the smaller one limit() names, and to the limit alone where none is named', built === '0 / 30' && named === '0 / 10' && counter.textContent === '0 / 12' );
}

done();
