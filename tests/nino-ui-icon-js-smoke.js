/**
 *	Nino						A compact filesystembased php framework
 *	nino-ui-icon-js-smoke.js	DOM-light checks for the buttons of the workbench's
 *								scripts: Nino.adminUi.icon(), the Lucide icon as an
 *								inline <svg>, and button() and iconButton(), which
 *								draw it.
 *
 *								Pinned: what an icon is made of and how it is hidden
 *								from or named for a screen reader, that a name nobody
 *								has is no error, that every icon the guide names has
 *								its drawing, that a button called the old way carries
 *								what it carried, what kind, small and icon add, and
 *								that a button of an icon alone cannot be made without
 *								its name.
 *
 *	Usage: node tests/nino-ui-icon-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, fills, load, element, fire, source } = require( './harness.js' );

const warnings = [];

const sandbox = {
	console : { log : console.log, warn : function( text ) { warnings.push( String( text ) ) } },
	document : {
		createElement : element,
		createElementNS : function( space, tag ) { const el = element( tag ); el.namespaceURI = space; return el },
		createTextNode : function( text ) { return Object.assign( element('#text'), { textContent : String( text ) } ) },
		documentElement : null,
		body : null,
	},
};
sandbox.window = sandbox;
sandbox.Nino = {};

load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

const adminUi = sandbox.Nino.adminUi;

// The names that the guide and the plan ask for
const NAMES = [ 'trash-2', 'copy', 'arrow-up', 'arrow-down', 'plus', 'x', 'code', 'brackets', 'repeat', 'database', 'settings-2', 'sliders-horizontal', 'undo-2', 'rotate-ccw', 'redo-2', 'refresh-cw', 'search', 'chevron-left', 'chevron-right', 'chevron-down', 'external-link', 'pencil', 'check', 'triangle-alert', 'eye', 'eye-off', 'panels-top-left', 'panel-top', 'list' ];

// The ones the Builder drew itself: the devices, the alignments of a text, of columns and of rows, the direction
const BUILDER = [ 'smartphone', 'tablet', 'monitor', 'align-left', 'align-center', 'align-right', 'align-justify', 'align-start-horizontal', 'align-center-horizontal', 'align-end-horizontal', 'stretch-horizontal', 'stretch-vertical', 'align-start-vertical', 'align-center-vertical', 'align-end-vertical', 'align-horizontal-space-between', 'arrow-left', 'arrow-right', 'arrow-left-right' ];

// The ones the components of the catalogue name: a component whose icon the table lacks draws the neutral square
const CATALOGUE = [ 'square-split-horizontal', 'timer', 'play', 'text-cursor-input', 'images', 'clock', 'sun-moon', 'mail', 'newspaper', 'share-2', 'move-horizontal', 'contact', 'hand', 'cookie', 'gauge', 'music', 'film', 'quote' ];

// The ones a feature that keeps dates and feeds names: a date, a date to add, a feed
const DATES = [ 'calendar', 'calendar-plus', 'rss' ];

// The one the card of an empty list draws where it is given none
const EMPTY = [ 'inbox' ];

function classes( el ) {
	return String( el.className ).split(/\s+/).filter( Boolean );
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

console.log( 'Nino.adminUi.icon, button, iconButton - the icons and the buttons\n' );

// --- icon() ----------------------------------------------------------------

const plain = adminUi.icon( 'trash-2' );

check( 'an icon is an inline svg that draws in the colour of its text, on the 24 grid', plain.tagName === 'SVG' && plain.getAttribute('stroke') === 'currentColor' && plain.getAttribute('viewBox') === '0 0 24 24' && plain.children.length > 0 );
check( 'without a label it is hidden from a screen reader and is no image', plain.getAttribute('aria-hidden') === 'true' && plain.hasAttribute('role') === false && plain.hasAttribute('aria-label') === false );

const named = adminUi.icon( 'trash-2', { label : 'Delete' } );

check( 'with a label it is an image of that name and is not hidden', named.getAttribute('role') === 'img' && named.getAttribute('aria-label') === 'Delete' && named.hasAttribute('aria-hidden') === false );
check( 'its size is the one asked for, as wide as high, and a size that is none is the default', adminUi.icon( 'x', { size : 20 } ).getAttribute('width') === '20' && adminUi.icon( 'x', { size : 20 } ).getAttribute('height') === '20' && adminUi.icon( 'x', { size : -3 } ).getAttribute('width') === plain.getAttribute('width') );
check( 'it is drawn in the svg namespace', plain.namespaceURI === 'http://www.w3.org/2000/svg' && plain.children.every( function( part ) { return part.namespaceURI === 'http://www.w3.org/2000/svg' } ) );

const before = warnings.length;
let stranger = null;
const strangerError = thrown( function() { stranger = adminUi.icon( 'no-such-icon' ) } );
adminUi.icon( 'no-such-icon' );

check( 'a name that the set does not have throws nothing and answers an svg with nothing drawn, hidden', strangerError === null && stranger.tagName === 'SVG' && stranger.children.length === 0 && stranger.getAttribute('aria-hidden') === 'true' );
check( 'it tells the console once per name, however often it is asked for', warnings.length === before + 1 );
check( 'a name that is a property of every object is no icon either', thrown( function() { adminUi.icon( 'constructor' ); adminUi.icon( '__proto__' ); adminUi.icon( undefined ) } ) === null && adminUi.icon( 'constructor' ).children.length === 0 );

const asked = warnings.length;

const drawn = NAMES.concat( CATALOGUE, DATES, EMPTY ).every( function( name ) {
	const svg = adminUi.icon( name );
	return svg.children.length > 0 && svg.children.every( function( part ) { return [ 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon' ].indexOf( part.tagName.toLowerCase() ) !== -1 && Object.keys( part.attributes ).length > 0 } );
} );

check( 'every icon that the guide names, every icon the catalogue names, the date and feed icons and the icon of an empty list have a drawing', drawn === true );
check( 'the icons the Builder drew itself - devices, alignments, direction - are in the table, each with a drawing', BUILDER.every( function( name ) { return adminUi.icon( name ).children.length > 0 } ) === true );
check( 'the drawing of a known name raised no warning', warnings.length === asked );

// --- button() ---------------------------------------------------------------

let pressed = 0;
const old = adminUi.button( 'Save', function() { pressed++ }, { className : 'nino-admin-btn-primary', name : 'Save it', id : 'save', disabled : true, type : 'submit' } );

check( 'a button called the way it always was carries its class, text, name, id and type', old.tagName === 'BUTTON' && old.className === 'nino-admin-btn-primary' && old.textContent === 'Save' && old.title === 'Save it' && old.getAttribute('aria-label') === 'Save it' && old.id === 'save' && old.type === 'submit' && old.disabled === true );

const bare = adminUi.button( 'Go' );

check( 'a button without options has no class, does not submit and shows its text alone', bare.className === '' && bare.type === 'button' && bare.textContent === 'Go' && bare.children.length === 0 && bare.hasAttribute('aria-label') === false );

fire( adminUi.button( 'x', function() { pressed++ } ), 'click' );

check( 'a click calls what it was given', pressed === 1 );

const kinds = { primary : 'nino-admin-btn-primary', secondary : 'nino-admin-btn-secondary', danger : 'nino-admin-btn-danger', link : 'nino-admin-linkbutton' };

check( 'a kind sets the class of that kind, each its own', Object.keys( kinds ).every( function( kind ) { return adminUi.button( 'a', null, { kind : kind } ).className === kinds[kind] } ) );
check( 'a kind that there is none of is refused', thrown( function() { adminUi.button( 'a', null, { kind : 'huge' } ) } ) === 'TypeError' );
check( 'small sets the small class beside the kind and the class of the caller', function() {
	const list = classes( adminUi.button( 'a', null, { kind : 'danger', small : true, className : 'mine' } ) );
	return [ 'nino-admin-btn-danger', 'nino-admin-btn--small', 'mine' ].every( function( name ) { return list.indexOf( name ) !== -1 } );
}() );

const lead = adminUi.button( 'Add', null, { icon : 'plus' } );

check( 'an icon stands before the word, hidden from a screen reader, and the text is still the button\'s name', lead.children[0].tagName === 'SVG' && lead.children[0].getAttribute('aria-hidden') === 'true' && lead.children[1].textContent === 'Add' && classes( lead ).indexOf( 'nino-admin-btn--lead-icon' ) !== -1 );
check( 'a name that is not the text becomes the title and the aria-label of a button with an icon', adminUi.button( 'Add', null, { icon : 'plus', name : 'Add a row' } ).getAttribute('aria-label') === 'Add a row' );

// --- iconButton() -----------------------------------------------------------

let clicked = 0;
const only = adminUi.iconButton( 'arrow-up', 'Move up', function() { clicked++ } );
fire( only, 'click' );

check( 'an icon button is a button of the icon class with the icon in it and no text', only.tagName === 'BUTTON' && classes( only ).indexOf( 'nino-admin-btn-icon' ) !== -1 && only.children.length === 1 && only.children[0].tagName === 'SVG' && only.textContent === '' );
check( 'it carries its name as the aria-label and as the title', only.getAttribute('aria-label') === 'Move up' && only.title === 'Move up' );
check( 'a click calls what it was given', clicked === 1 );
check( 'one made without a name is refused, whatever the name is that is none', [ undefined, null, '', '   ', 4 ].every( function( name ) { return thrown( function() { adminUi.iconButton( 'x', name, null ) } ) === 'TypeError' } ) );

const small = classes( adminUi.iconButton( 'x', 'Remove', null, { danger : true, small : true } ) );

check( 'danger and small are classes beside the icon class', [ 'nino-admin-btn-icon', 'nino-admin-btn-danger', 'nino-admin-btn-icon--small' ].every( function( name ) { return small.indexOf( name ) !== -1 } ) );
check( 'without them it is neither', classes( only ).indexOf( 'nino-admin-btn-danger' ) === -1 && classes( only ).indexOf( 'nino-admin-btn-icon--small' ) === -1 );
check( 'it can be disabled and given an id', function() {
	const button = adminUi.iconButton( 'x', 'Remove', null, { disabled : true, id : 'gone' } );
	return button.disabled === true && button.id === 'gone';
}() );

// --- resetButton() ------------------------------------------------------------

console.log( '\nNino.adminUi.resetButton - the way back of one value\n' );

let reset = 0;
let resetEvent = null;
const control = element('input');
const back = adminUi.resetButton( 'Reset Width to the default', function( event ) { reset++; resetEvent = event }, { focus : control } );

check( 'a reset button is a small icon button of the reset class, drawing rotate-ccw', back.tagName === 'BUTTON' && [ 'nino-admin-btn-icon', 'nino-admin-btn-icon--small', 'nino-admin-reset' ].every( function( name ) { return classes( back ).indexOf( name ) !== -1 } )
	&& back.children.length === 1 && back.children[0].tagName === 'SVG' && back.textContent === '' && classes( back ).indexOf( 'nino-admin-btn-danger' ) === -1 );
// The drawing is the one of rotate-ccw (and no other: undo-2 and redo-2 are other arrows, an unknown name draws nothing)
const drawing = function( svg ) { return JSON.stringify( svg.children.map( function( part ) { return [ part.tagName, part.attributes ] } ) ) };
check( '...and the icon drawn is rotate-ccw itself', drawing( back.children[0] ) === drawing( adminUi.icon( 'rotate-ccw' ) ) && drawing( back.children[0] ) !== '[]' && drawing( back.children[0] ) !== drawing( adminUi.icon( 'undo-2' ) ) && drawing( back.children[0] ) !== drawing( adminUi.icon( 'redo-2' ) ) );
check( '...its name is the aria-label and the title', back.getAttribute('aria-label') === 'Reset Width to the default' && back.title === 'Reset Width to the default' );
check( '...it is enabled, has no id and has the type button', back.disabled === false && back.id === '' && back.type === 'button' );

fire( back, 'click' );

check( 'a press calls onReset once, with the event', reset === 1 && !!resetEvent && resetEvent.type === 'click' );
check( '...and puts the focus in the control of the value', control.focused === true );

const field = element('input');
let calls = 0;
const byFunction = adminUi.resetButton( 'Reset Gap', function() { calls++ }, { focus : function() { return field } } );
fire( byFunction, 'click' );
check( 'focus may be a function that gives the control: it is asked at the press', calls === 1 && field.focused === true && control.focused === false );

// The panel's onReset may build the control anew (a box that is rebuilt): the focus goes to the one that stands after it ran
let rebuilt = null;
const holder = element('div');
const afterBuild = adminUi.resetButton( 'Reset Gap', function() { rebuilt = element('input'); holder.appendChild( rebuilt ) }, { focus : function() { return rebuilt } } );
fire( afterBuild, 'click' );
check( '...and it is asked after onReset has run, so a control that onReset builds gets the focus', rebuilt !== null && rebuilt.focused === true );

const noControl = adminUi.resetButton( 'Reset Gap', function() { calls++ } );
fire( noControl, 'click' );
check( 'with no focus option a press calls onReset and nothing else', calls === 2 );
check( '...and a focus that gives nothing is no error', function() {
	fire( adminUi.resetButton( 'Reset Gap', function() { calls++ }, { focus : function() { return null } } ), 'click' );
	return calls === 3;
}() );

const extra = adminUi.resetButton( 'Reset Gap', null, { id : 'gap-reset', className : 'mine' } );
check( 'id and className land on the button, beside the reset class', extra.id === 'gap-reset' && classes( extra ).indexOf( 'mine' ) !== -1 && classes( extra ).indexOf( 'nino-admin-reset' ) !== -1 );
check( '...a press with no onReset is no error', thrown( function() { fire( extra, 'click' ) } ) === null );

// A disabled button gets no click in a page - the browser sees to that, the DOM of the suite does not - so what is pinned is the state
let blocked = 0;
const idle = adminUi.resetButton( 'Reset Gap', function() { blocked++ }, { disabled : true, focus : control } );
check( 'a disabled option makes a disabled button, and building it calls nothing', idle.disabled === true && blocked === 0 );
idle.disabled = false;
check( '...and the panel sets it free by button.disabled', idle.disabled === false );

check( 'one made without a name is refused, whatever the name is that is none', [ undefined, null, '', '   ', 4 ].every( function( name ) { return thrown( function() { adminUi.resetButton( name, function() {} ) } ) === 'TypeError' } ) );

[ 'de_DE', 'en_US' ].forEach( function( locale ) {
	const words = fills( '_admin/text/'+ locale+ '.php' );
	const word = words['/_admin/common/label/reset-default'];
	check( 'the words of the name, '+ locale+ ', say it once with the name of the value', typeof word === 'string' && word.split('%s').length === 2 && word.trim() !== '' );
} );

// The example of the panel recipe runs as it stands and puts the button at the end of the row of the name
const recipe = source('docs/recipes/admin-panel.md');
const example = recipe.split('```js\n').slice( 1 ).map( function( block ) { return block.slice( 0, block.indexOf('\n```') ) } ).filter( function( block ) { return block.indexOf('Nino.adminUi.resetButton(') !== -1 } )[0] ?? '';
const english = fills('_admin/text/en_US.php');
sandbox.Nino.content = { getText : function( key ) { return english[key] ?? '' } };
const nameRow = element('div');
const exampleInput = element('input');
nameRow.appendChild( element('span') );
const exampleContext = vm.createContext( Object.assign( Object.create( sandbox ), { labelText : 'Width', nameRow : nameRow, input : exampleInput, value : 1200, DEFAULT : 1000, setValue : function() {} } ) );
let exampleError = null;
try {
	vm.runInContext( example, exampleContext );
} catch( error ) {
	exampleError = error.message;
}
const exampleButton = nameRow.children[nameRow.children.length - 1];
check( 'the example of the recipe runs, and its button stands last in the row of the name, named with the name of the value'+ ( exampleError === null ? '' : ' - '+ exampleError ),
	exampleError === null && exampleButton.tagName === 'BUTTON' && classes( exampleButton ).indexOf( 'nino-admin-reset' ) !== -1 && exampleButton.getAttribute('aria-label').indexOf( 'Width' ) !== -1 && exampleButton.getAttribute('aria-label').indexOf( '[object' ) === -1 && exampleButton.disabled === false );

// --- the styles ---------------------------------------------------------------

const css = require('fs').readFileSync( require('path').join( __dirname, '..', '_admin/assets/style.css' ), 'utf8' );

function rule( selector ) {
	const at = css.indexOf( selector+ ' {' );
	return at === -1 ? '' : css.slice( at, css.indexOf( '}', at ) );
}

check( 'the icon button is a target of 28px and the small one of 24px', /width: var\(--nino-admin-control-icon\)/.test( rule( ':where(.nino-admin) .nino-admin-btn-icon' ) ) && /min-height: var\(--nino-admin-control-icon\)/.test( rule( ':where(.nino-admin) .nino-admin-btn-icon' ) ) && /width: var\(--nino-admin-control-icon-small\)/.test( rule( ':where(.nino-admin) .nino-admin-btn-icon--small' ) ) && /min-height: var\(--nino-admin-control-icon-small\)/.test( rule( ':where(.nino-admin) .nino-admin-btn-icon--small' ) ) );
const quiet = rule( ':where(.nino-admin) :is(.nino-admin-help-button, .nino-admin-fills-button, .nino-admin-reset)' );
check( 'a reset button is as quiet as the (?) of a field: it stands in the rule of the (?) and the "[ ]", which is transparent, has no shadow and is blue', /background: transparent;/.test( quiet ) && /box-shadow: none;/.test( quiet ) && /color: var\(--editor-blue\)/.test( quiet ) );
check( '...and no other rule gives it a ground or a shadow', ( css.match( /[^{}]*nino-admin-reset[^{]*\{[^}]*\}/g ) || [] ).filter( function( text ) { return text.indexOf( 'nino-admin-help-button' ) === -1 } ).every( function( text ) { return !/background|box-shadow/.test( text ) } ) );
check( '...and a disabled one is invisible, not gone: the row of the name does not jump', /visibility: hidden/.test( rule( ':where(.nino-admin) .nino-admin-reset:disabled' ) ) && !/display:\s*none/.test( rule( ':where(.nino-admin) .nino-admin-reset:disabled' ) ) );
/*	The rule of the focus of every button - one that names the element and no class of its own, past the scope of the workbench - draws an outline
	of a style that draws, at least 2 px thick (WCAG 2.2 SC 2.4.13); a length of rem is 16 px each	*/
const ringed = Array.from( css.matchAll( /([^{}]*\bbutton\b[^{}]*:focus-visible[^{}]*)\{([^}]*)\}/g ) ).some( function( found ) {
	if( found[1].replace( /\/\*[\s\S]*?\*\//g, '' ).replace( ':where(.nino-admin)', '' ).includes( '.' ) === true )
		return false;
	const outline = /(?:^|[;{\s])outline:\s*(\d*\.?\d+)(px|rem)\s+(solid|dashed|dotted|double)\s/.exec( found[2] );
	return outline !== null && Number( outline[1] )* ( outline[2] === 'rem' ? 16 : 1 ) >= 2;
} );
check( 'it has the focus ring of every button: a rule of the focus of a button draws a ring of 2 px or more', ringed );

done();
