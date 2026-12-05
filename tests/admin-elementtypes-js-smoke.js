/**
 *	Nino									A compact filesystembased php framework
 *	admin-elementtypes-js-smoke.js	DOM-light checks for the Element Types tab's
 *											script (_admin/Nino/Modules/Elements/assets/types.js).
 *
 *											Every view has an address - the types, one type, a new
 *											one at @new - and a save leaves the person in the form.
 *											The form is built from the blocks of the workbench with
 *											the label at the left of the field: a field of the type
 *											is a card whose options have words for labels, whose yes-
 *											or-no properties are one group of ticks and whose
 *											buttons are icons; the types of a field are words. What
 *											is wrong - here or in the answer of the server - is said
 *											at the field, and the copy of a type is a dialog of the
 *											block. A field's position in the model is not cosmetic:
 *											it is the order every element form draws the type's
 *											fields in, and the cards are drawn again from the model
 *											on every move, so that reading them back first is what
 *											keeps in-progress edits alive. A type read and saved
 *											without a change sends what it holds (a fixture the PHP
 *											suite writes the file from).
 *
 *	Usage: node tests/admin-elementtypes-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const fs 		= require('fs');
const path 	= require('path');
const { check, done, fills, load, element, findAll, fire, shellRouter } = require( './harness.js' );

// What the panel writes into the address goes through the router's own codec: every state written, every link drawn, is read back
const codec = shellRouter();

const fixture = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures/admin/elements-roundtrip.json' ), 'utf8' ) );

let active = null;

function control( tag ) {
	const el = element( tag );
	el.focus = function() { active = el };
	return el;
}


// --- the words -------------------------------------------------------------

const moduleEn 		= fills('_admin/Nino/Modules/Elements/text/en_US.php');
const moduleDe 		= fills('_admin/Nino/Modules/Elements/text/de_DE.php');
const workbenchEn	= fills('_admin/text/en_US.php');

function text( key ) {
	return moduleEn[key] || workbenchEn[key] || '';
}


// --- the sandbox -----------------------------------------------------------

const pane = element('div');
pane.dataset.panel = 'types';
const head = element('div');
head.className = 'admin-panel-head';
const paneTitle = control('h2');
paneTitle.className = 'admin-panel-title';
head.appendChild( paneTitle );
pane.appendChild( head );
const list = element('div');
list.id = 'types-list';
const form = element('div');
form.id = 'types-form';
pane.appendChild( list );
pane.appendChild( form );

function everything() {
	return [ list, form ].concat( findAll( list, function() { return true } ), findAll( form, function() { return true } ) );
}

const requests = [];
const toasts = [];
const questions = [];
const dialogs = [];
let questionAnswer = false;
const written = [];
const moved = [];
const guarded = [];
const touched = [];
const invalidated = [];
let hash = { panel : 'types', parts : [] };
const watched = [];

const Nino = {
	admin : {
		touch : function( topic ) { touched.push( topic ) },
		stamp : function() { return 0 },
		elements : { invalidate : function() { invalidated.push( 'elements' ) } },
		router : {
			current : function() { return hash },
			go : function( panel, parts ) { codec.check( panel, parts ); moved.push( JSON.stringify( [ panel ].concat( parts ) ) ) },
			set : function( panel, parts ) { codec.check( panel, parts ); written.push( JSON.stringify( [ panel ].concat( parts ) ) ) },
			leave : function( names, open, proceed ) { proceed() },
			href : function( name, parts ) { return codec.check( name, parts ) }, word : codec.word, wordOf : codec.wordOf, isWord : codec.isWord,
		},
		dirty : {
			watchForm : function( name, getter, save ) { watched.push( { name : name, getter : getter, save : save } ) },
			guard : function( names, proceed ) { guarded.push( names.join() ); proceed( 'discard' ) },
			refresh : function() {},
			snapshot : function() {},
		},
	},
	events : { bindCallback : function() {} },
	http : { sendRequest : function( uri, method, callback, data ) {
		requests.push( { action : data.action, payload : JSON.parse( data.data ), callback : callback } );
	} },
	content : { getText : text },
};
const sandbox = {
	console : console,
	document : {
		createElement : control,
		createTextNode : function( content ) { return Object.assign( element('#text'), { textContent : String( content ) } ) },
		getElementById : function( id ) { return everything().find( function( el ) { return el.id === id } ) ?? null },
		createElementNS : function( space, tag ) { return element( tag ) },
		documentElement : null,
		body : null,
		get activeElement() { return active },
	},
	Nino : Nino,
};
sandbox.window = { Nino : Nino, location : { hash : '' }, setTimeout : function() { return 1 }, clearTimeout : function() {}, Event : function( type, options ) { this.type = type; this.bubbles = ( options ?? {} ).bubbles === true } };

const context = vm.createContext( sandbox );
load( '_admin/assets/Nino.admin.js', context );

Nino.adminUi.say = function( words ) { toasts.push( words ) };
Nino.adminUi.confirm = function( level, options ) {
	questions.push( Object.assign( { level : level }, options ) );
	options.onChoose( questionAnswer, options.typed );
	return true;
};
Nino.adminUi.formDialog = function( options ) { dialogs.push( options ); return true };
load( '_admin/Nino/Modules/Elements/assets/types.js', context, 'elementtypes.js' );

const panel = Nino.admin.types;

/** Answer the last request - or the last one of an action that is not answered yet - the way Nino.http.sendRequest() calls back */
function answer( status, body, action ) {
	const request = action === undefined ? requests[requests.length - 1] : requests.filter( function( r ) { return r.action === action && r.answered !== true } ).pop();
	// A request that was never sent is a failed check of its own, not a crash that hides the count
	if( request === undefined )
		return;

	request.answered = true;
	request.callback( { status : status, responseJSON : body } );
}

function forget() {
	requests.length = 0;
	toasts.length = 0;
	questions.length = 0;
	dialogs.length = 0;
	moved.length = 0;
	written.length = 0;
	guarded.length = 0;
	touched.length = 0;
	invalidated.length = 0;
}

function theForm() { return findAll( form, function( el ) { return el.tagName === 'FORM' } )[0] }
function bar() { return findAll( form, function( el ) { return el.classList.contains('nino-admin-actionbar') } )[0] }
function barButtons() { return bar().children.filter( function( el ) { return el.tagName === 'BUTTON' } ) }
function danger() { return barButtons().find( function( el ) { return el.classList.contains('nino-admin-btn-danger') } ) }
function primary() { return barButtons().find( function( el ) { return el.classList.contains('nino-admin-btn-primary') } ) }
function cards() { return findAll( form, function( el ) { return el.classList.contains('types-field') } ) }
function sentences() { return findAll( form, function( el ) { return el.classList.contains('nino-admin-field-error') } ) }
function lineState() { return findAll( form, function( el ) { return el.id === 'types-form-msg' } )[0] }
function save() { fire( theForm(), 'submit' ) }
function typeInto( el, value ) { el.value = value; fire( el, 'input' ); fire( theForm(), 'input', { target : el } ) }
function pick( select, value ) { select.value = value; fire( select, 'change' ); fire( theForm(), 'change', { target : select } ) }
function tick( card, flag, on ) {
	const box = findAll( card, function( el ) { return el.type === 'checkbox' && el.value === flag } )[0];
	box.checked = on;
	box.dispatchEvent( { type : 'change', bubbles : true } );
}
function ofCard( card, key ) { return findAll( card, function( el ) { return el.dataset.key === key || el.dataset.field === key } )[0] }
function rows() { return findAll( list, function( el ) { return el.tagName === 'TR' && el.dataset.row !== undefined } ) }
function rowOf( uri ) { return rows().find( function( el ) { return el.dataset.row === uri } ) }
function cellOfRow( uri ) { return rowOf( uri ).children.filter( function( el ) { return el.tagName === 'TD' } ) }
// What the cells of a row say: the title is the text of its clamped cell, the sign that the row opens stands beside it
function cellsOf( uri ) { return cellOfRow( uri ).map( function( el, i ) { return i === 0 ? findAll( el, function( child ) { return child.classList.contains('nino-admin-table-clamp') } )[0]?.textContent : el.textContent } ) }
function heads() { return findAll( list, function( el ) { return el.tagName === 'TH' && el.dataset.key !== undefined } ) }
function search() { return findAll( list, function( el ) { return el.tagName === 'INPUT' && el.type === 'search' } )[0] }
function typeInSearch( value ) { search().value = value; fire( search(), 'input', { target : search() } ) }
function buttonsOf( card ) { return findAll( findAll( card, function( el ) { return el.classList.contains('nino-admin-move') } )[0], function( el ) { return el.tagName === 'BUTTON' } ) }

const MODEL = fixture.model;
const TYPELIST = {
	types : [ { uri : 'roundtrip', title : 'Round trip', fieldCount : Object.keys( MODEL ).length }, { uri : 'roundmaker', title : 'Makers', fieldCount : 1 } ],
	fieldTypes : [ 'string', 'integer', 'double', 'boolean', 'array', 'date', 'datetime', 'image', 'element' ],
	suffixTypes : [ 'string', 'integer', 'double', 'array', 'date', 'datetime' ],
};
function got( extra ) {
	return Object.assign( { uri : 'roundtrip', title : 'Round trip', model : MODEL, autoincrement : false, next : '00001', elements : 3, referencedBy : [] }, extra || {} );
}

console.log('Admin Element Types');

// The shell finds a panel's script by its nav uri alone (Nino.admin[uri]); a second name is one more spelling to keep in step
check( 'the Types tab\'s script is Nino.admin.types and has no second name, and it watches its form for the shell', typeof panel === 'object' && typeof panel.init === 'function' && Nino.admin.elementTypes === undefined
	&& watched.length === 1 && watched[0].name === 'types' );

// --- the list ----------------------------------------------------------------------------

panel.init();
check( 'the panel asks for the types', requests.length === 1 && requests[0].action === 'types/list' );
answer( 500, null );
check( 'a first load that fails says so in place of the list', findAll( list, function( el ) { return el.classList.contains('nino-admin-error') } ).length === 1 && rows().length === 0 );
forget();
panel.showCurrent();
panel.showCurrent();
check( '...and the tab shown once more asks for the types, once while that is not answered', requests.length === 1 && requests[0].action === 'types/list' );
// A run without the retry ends with the FAIL line above, not with a request that is missing
if( requests.length === 0 ) {
	panel._loading = false;
	panel.init();
}
answer( 200, TYPELIST );
check( 'the types are the standard directory of the workbench: a row each, in the order the server gave, and no record under it', rows().map( function( el ) { return el.dataset.row } ).join() === 'roundtrip,roundmaker'
	&& findAll( list, function( el ) { return el.classList.contains('nino-admin-directory') } ).length === 1 );
check( '...its columns are the title, the identifier and the number of fields, the heads words of the vocabulary', heads().map( function( el ) { return el.dataset.key } ).join() === 'title,uri,fieldCount'
	&& heads().map( function( el ) { return ( findAll( el, function( child ) { return child.tagName === 'BUTTON' } )[0] ?? el ).textContent } ).join() === [ text('/_admin/types/label/title'), text('/_admin/types/label/uri'), text('/_admin/types/label/fields-section') ].join() );
check( '...a row says the title of the type, its identifier and the number of its fields', cellsOf('roundtrip').join('|') === 'Round trip|roundtrip|'+ Object.keys( MODEL ).length && cellsOf('roundmaker').join('|') === 'Makers|roundmaker|1' );
check( '...the search is there with two types, at any number of them, and says what it searches; a row is no link and is a stop of the Tab key', search() !== undefined && search().attributes['aria-label'] === text('/_admin/elements/label/search-types')
	&& findAll( list, function( el ) { return el.tagName === 'A' } ).length === 0 && rowOf('roundmaker').tabIndex === 0 );
check( '...in a card the title is the name, the identifier the second line and the number a line of its own', cellOfRow('roundtrip').map( function( el ) { return el.dataset.card } ).join() === 'primary,second,line' );
check( '...the title is a clamped cell - one line, cut by an ellipsis - so a long one cannot push the identifier and the number out of the frame, and it has no `fill`, which would leave it uncut under the sign of the row', findAll( cellOfRow('roundtrip')[0], function( el ) { return el.classList.contains('nino-admin-table-clamp') } ).length === 1
	&& cellOfRow('roundtrip')[0].classList.contains('nino-admin-table-cell-fill') === false );
typeInSearch('maker');
check( '...the search finds a type by its title', rows().map( function( el ) { return el.dataset.row } ).join() === 'roundmaker' );
typeInSearch('ROUNDTRIP');
check( '...and by its identifier, whatever the case', rows().map( function( el ) { return el.dataset.row } ).join() === 'roundtrip' );
typeInSearch('zzz');
check( '...and says in the words of the types that it finds none', rows().length === 0 && findAll( list, function( el ) { return el.classList.contains('nino-admin-empty') } ).some( function( el ) { return el.textContent === text('/_admin/elements/no-match-types') } ) );
typeInSearch('');
check( '...and with the search emptied every type is back in the rows', rows().length === 2 );
const listBar = findAll( list, function( el ) { return el.classList.contains('nino-admin-actionbar') } )[0];
check( 'New element type is the one main button of the bar of the list, and no unsaved note stands over the list', listBar !== undefined && listBar.children.length === 1 && listBar.children[0]?.textContent === text('/_admin/types/label/new') && listBar.children[0].classList.contains('nino-admin-btn-primary')
	&& findAll( list, function( el ) { return el.classList.contains('nino-admin-hint') } ).length === 0 );

// --- a type opens at its address ----------------------------------------------------------------

// A type opens by the keyboard as by a click, and Back leaves the directory as it was, the focus on the row
typeInSearch('maker');
forget();
fire( rowOf('roundmaker'), 'keydown', { key : 'Enter' } );
check( 'Enter on a row opens the form of its type through the router and asks for it', moved.at(-1) === '["types","roundmaker"]' && requests.at(-1)?.action === 'types/get' && requests.at(-1).payload.uri === 'roundmaker' );
answer( 200, got( { uri : 'roundmaker', title : 'Makers', model : { name : { type : 'string' } } } ) );
fire( findAll( form, function( el ) { return el.classList.contains('nino-admin-back-link') } )[0], 'click' );
check( '...and the way back shows the directory as it was left: the search holds what was typed, and the row that was left has the focus', list.classList.contains('admin-hidden') === false && search().value === 'maker' && rows().length === 1 && active === rowOf('roundmaker') );
panel._reloadList();
answer( 200, Object.assign( {}, TYPELIST, { types : [ TYPELIST.types[0], Object.assign( {}, TYPELIST.types[1], { fieldCount : 4 } ) ] } ) );
check( '...and the list read once more behind it is given to the same directory: the new number of fields is there, the search and the focus are as they were', cellsOf('roundmaker')[2] === '4' && search().value === 'maker' && rows().length === 1 && active === rowOf('roundmaker') );
typeInSearch('');

forget();
fire( rowOf('roundtrip'), 'click' );
check( 'a row opens the form of its type through the router and asks for it', moved.at(-1) === '["types","roundtrip"]' && requests.at(-1).action === 'types/get' && requests.at(-1).payload.uri === 'roundtrip' );
answer( 200, got() );
check( 'the form is novalidate, shows the type\'s name and identifier in the bar of context under one way back that leads to the types, and writes its address', theForm().noValidate === true && written.at(-1) === '["types","roundtrip"]'
	&& findAll( form, function( el ) { return el.classList.contains('nino-admin-back-link') } ).length === 1
	&& findAll( form, function( el ) { return el.classList.contains('nino-admin-contextbar-title') } )[0].textContent === 'Round trip' && findAll( form, function( el ) { return el.classList.contains('nino-admin-contextbar-code') } )[0].textContent === '/roundtrip' );
check( 'every field of the model is a card: a fieldset with its legend, in the order of the model', cards().length === Object.keys( MODEL ).length && cards().every( function( card ) { return card.tagName === 'FIELDSET' } )
	&& cards().map( function( card ) { return findAll( card, function( el ) { return el.tagName === 'LEGEND' } )[0].textContent } ).slice( 0, 3 ).join() === 'Title,summary,body' );

// the label at the left: every control has a name
const card0 = cards()[0];
const controls0 = findAll( card0, function( el ) { return el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA' } );
check( 'every control of a card is in a label or in a group with a legend that names it: a placeholder is never the name of a field', controls0.length > 3 && controls0.every( function( el ) {
	for( let node = el; node !== null; node = node.parentNode ) {
		if( node.tagName === 'LABEL' && findAll( node, function( child ) { return child.tagName === 'SPAN' && child.textContent !== '' } ).length > 0 )
			return true;
		if( node.tagName === 'FIELDSET' && node.classList.contains('nino-admin-checklist-field') )
			return true;
	}
	return false;
} ) && controls0.filter( function( el ) { return el.placeholder !== '' } ).map( function( el ) { return el.placeholder } ).join() === text('/_admin/types/placeholder/options') );
check( 'the options of a card stand in the grid of the fields, where the label is at the left from the width the stylesheet says', findAll( card0, function( el ) { return el.classList.contains('nino-admin-fieldgrid') } ).length === 2 );
check( 'what a field does is behind a (?): the card has no paragraph of help that stands open', findAll( card0, function( el ) { return el.tagName === 'P' && ( el.classList.contains('nino-admin-hint') || el.classList.contains('nino-admin-field-hint') ) } ).length === 0
	&& findAll( card0, function( el ) { return el.classList.contains('nino-admin-help-button') } ).length >= 4 );

// types are words
const typeSelect = ofCard( card0, 'type' );
check( 'the types of a field are words of the workbench, in the order the server lists them, never the raw name of the type', typeSelect.children.map( function( option ) { return option.textContent } ).join() === 'Text,Whole number,Decimal number,Yes or no,List,Date,Date and time,Image,Reference to an element'
	&& typeSelect.value === 'string' );
check( '...and so are the words of the names a field is offered: the key of a field that is one of the usual ones is a word, an own key is chosen with the word Own name', ofCard( card0, 'name' ).children.slice( -1 )[0].textContent === text('/_admin/types/label/ownkey') && ofCard( card0, 'name' ).value === 'title' );

// the properties are one group of ticks
const flagGroup = findAll( card0, function( el ) { return el.classList.contains('nino-admin-checklist-field') } )[0];
const flagBoxes = findAll( flagGroup, function( el ) { return el.type === 'checkbox' } );
check( 'the yes-or-no properties of a text are one group of ticks with one (?) for the group - per language, required, rich text, paragraphs and lists, line breaks - and the ones the field has are ticked', flagBoxes.map( function( el ) { return el.value+ ':'+ el.checked } ).join() === 'locale:true,required:true,html:false,blocks:false,breaks:false'
	&& findAll( flagGroup, function( el ) { return el.classList.contains('nino-admin-help-button') } ).length === 1 );
check( '...each tick is named by its word', findAll( flagGroup, function( el ) { return el.tagName === 'LABEL' } ).map( function( el ) { return findAll( el, function( child ) { return child.tagName === 'SPAN' } )[0].textContent } ).join() === [ 'perlocale', 'required', 'richtext', 'blocks', 'breaks' ].map( function( key ) { return text('/_admin/types/label/'+ key) } ).join() );
check( '...paragraphs and lists are for rich text only, and line breaks for plain text only', flagBoxes[3].disabled === true && flagBoxes[4].disabled === false );
tick( card0, 'html', true );
check( '...ticking rich text frees paragraphs and lists and shuts the line breaks', flagBoxes[3].disabled === false && flagBoxes[4].disabled === true );
tick( card0, 'html', false );
const imageCard = cards().find( function( card ) { return ofCard( card, 'type' ).value === 'image' } );
check( 'an image has no tick for required: its file is uploaded once the element exists, so a required one could not be satisfied by the save that creates it', imageCard === undefined );
pick( ofCard( cards()[1], 'type' ), 'image' );
check( '...a text that becomes one loses it, and the ticks that are left are the ones that mean something for a picture', findAll( cards()[1], function( el ) { return el.type === 'checkbox' } ).map( function( el ) { return el.value } ).join() === 'locale,fit' );
pick( ofCard( cards()[1], 'type' ), 'string' );

// --- the buttons of a card are icons -------------------------------------------------------------------

check( 'a card has three icon buttons, named: up, down and remove - the first card cannot go up, the last cannot go down - and none of them is a character', buttonsOf( card0 ).length === 3
	&& buttonsOf( card0 ).map( function( el ) { return el.attributes['aria-label'] } ).join() === [ text('/_admin/common/label/moveup'), text('/_admin/common/label/movedown'), text('/_admin/types/label/removefield') ].join()
	&& buttonsOf( card0 )[0].disabled === true && buttonsOf( cards().at(-1) )[1].disabled === true && buttonsOf( card0 )[2].classList.contains('nino-admin-btn-danger') && buttonsOf( card0 ).every( function( el ) { return el.textContent === '' } ) );

// --- moving, adding and removing keep what was typed ---------------------------------------------------------

typeInto( ofCard( cards()[1], 'maxlength' ), '999' );
const firstKey = function() { return cards().map( function( card ) { return ofCard( card, 'own' ).value } ) };
const order = firstKey().join();
fire( buttonsOf( cards()[1] )[1], 'click' );
check( 'a card moved down takes the place of the next one; the order of the cards is the order of the model', firstKey().slice( 1, 3 ).join() === order.split(',').slice( 1, 3 ).reverse().join() );
check( '...what was typed into a card before the move is still in it', ofCard( cards()[2], 'maxlength' ).value === '999' );
check( '...and the focus stays on the button that was pressed, which stands in the card the field moved to, so it can be moved again', active === buttonsOf( cards()[2] )[1] );
fire( buttonsOf( cards()[2] )[0], 'click' );
check( 'moving it up again restores the order', firstKey().join() === order );

fire( findAll( form, function( el ) { return el.id === 'types-form-addfield' } )[0], 'click' );
check( 'Add field draws one more card at the end, and the focus goes to its name', cards().length === Object.keys( MODEL ).length + 1 && active === ofCard( cards().at(-1), 'name' ) && ofCard( cards()[1], 'maxlength' ).value === '999' );
check( '...a field that has no name yet is called New field in its legend', findAll( cards().at(-1), function( el ) { return el.tagName === 'LEGEND' } )[0].textContent === text('/_admin/types/label/field-new') );
const newCard = cards().at(-1);
pick( ofCard( newCard, 'name' ), 'price' );
check( 'choosing a word for the name puts its usual type on the select of the type and its words into the legend, and shuts the own name', ofCard( newCard, 'type' ).value === 'double' && findAll( newCard, function( el ) { return el.tagName === 'LEGEND' } )[0].textContent === workbenchEn['/_admin/common/word/price'] && ofCard( newCard, 'own' ).value === 'price' && ofCard( newCard, 'own' ).closest('label').hidden === true );
const countBefore = cards().length;
typeInto( ofCard( cards()[1], 'maxlength' ), '777' );
fire( buttonsOf( newCard )[2], 'click' );
check( 'Remove field takes the card away - without a question, it is a draft - and the focus goes to the card that took its place, else to the card before it', cards().length === countBefore - 1 && active === buttonsOf( cards().at(-1) )[2] && ofCard( cards()[1], 'maxlength' ).value === '777' );
typeInto( ofCard( cards()[1], 'maxlength' ), String( MODEL.summary.maxlength ) );

// changing the type keeps what the field has and draws the options of the new type
const summary = cards()[1];
tick( summary, 'required', true );
pick( ofCard( summary, 'type' ), 'image' );
check( 'a field changed to another type draws that type\'s options, with the ticks it had where they mean the same', ofCard( summary, 'width' ) !== undefined && ofCard( summary, 'maxlength' ) === undefined
	&& findAll( summary, function( el ) { return el.type === 'checkbox' } ).map( function( el ) { return el.value } ).join() === 'locale,fit' );
pick( ofCard( summary, 'type' ), 'string' );
check( '...and back again: the text it was keeps its length and its ticks', ofCard( summary, 'maxlength' ).value === '400' && findAll( summary, function( el ) { return el.type === 'checkbox' && el.value === 'locale' } )[0].checked === true
	&& findAll( summary, function( el ) { return el.type === 'checkbox' && el.value === 'required' } )[0].checked === true );
tick( summary, 'required', false );

// --- the round trip ----------------------------------------------------------------------------------------------------

check( 'a type read and saved without a change builds the model it was read from: the payload of the fixture the PHP suite writes the file from', JSON.stringify( panel._buildModel() ) === JSON.stringify( fixture.typePayload.model ) );

forget();
save();
check( 'a type saved without a change writes nothing, so its file stays as it is - the order of its keys included - and the toast says it', requests.length === 0 && toasts.length === 1 );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-title' } )[0], 'Round trip 2' );
forget();
save();
check( 'a save of a type that exists asks about the unsaved input of the elements next door first, and sends its identifier, title, numbering and model, with no rename', guarded.join() === 'elements' && requests.length === 1 && requests[0].action === 'types/save' && requests[0].payload.uri === 'roundtrip' && requests[0].payload.title === 'Round trip 2'
	&& requests[0].payload.autoincrement === false && JSON.stringify( requests[0].payload.renames ) === '{}' && JSON.stringify( requests[0].payload.model ) === JSON.stringify( fixture.typePayload.model ) );
check( '...the controls and the bar are shut while it is on its way: the state of the line says saving', lineState().dataset.state === 'saving' && panel._saving === true );
answer( 200, { uri : 'roundtrip', references : [] } );
check( 'the answer makes the form draw again from what the server holds: the type is read again, and so is the list behind it', requests.some( function( r ) { return r.action === 'types/get' && r.answered !== true } ) && requests.some( function( r ) { return r.action === 'types/list' && r.answered !== true } ) );
answer( 200, got(), 'types/get' );
answer( 200, TYPELIST, 'types/list' );
check( '...the person stays in the form of the type: no jump to the list, the line is empty, the toast says it once', toasts.join() === text('/_admin/common/msg/saved') && form.classList.contains('admin-hidden') === false && lineState().textContent === '' && invalidated.length === 1 && touched.includes('elements') );

// --- what is wrong -------------------------------------------------------------------------------------------------------

forget();
typeInto( ofCard( cards()[0], 'own' ), '' );
pick( ofCard( cards()[0], 'name' ), '' );
save();
check( 'a field with no name holds the save back: nothing is sent, the sentence stands at the name and says it is missing, the line says so once, the focus is on it', requests.length === 0 && sentences().length === 1
	&& sentences()[0].textContent === Nino.adminUi.format( text('/_admin/common/error/missing'), text('/_admin/types/label/fieldname') ) && lineState().textContent === text('/_admin/types/error/fields') && lineState().dataset.state === 'error' && active === ofCard( cards()[0], 'own' ) );
typeInto( ofCard( cards()[0], 'own' ), 'summary' );
check( 'what is typed into the field lets go of its sentence', sentences().length === 0 );
save();
check( 'two fields with one name are refused at the later one', requests.length === 0 && sentences().length === 1 && sentences()[0].textContent === Nino.adminUi.format( text('/_admin/types/error/field-twice'), 'summary' ) );
typeInto( ofCard( cards()[0], 'own' ), 'Bad Key!' );
save();
check( 'a name that is no key is not valid, in the words of the guide, at its field', requests.length === 0 && sentences()[0].textContent === Nino.adminUi.format( text('/_admin/types/error/invalid'), text('/_admin/types/label/fieldname'), text('/_admin/types/expect/key') ) );
typeInto( ofCard( cards()[0], 'own' ), '.uri' );
save();
check( 'a name with a dot in front is refused at its field, in the same words: the keys with a dot belong to the kernel', requests.length === 0 && sentences().length === 1 && sentences()[0].textContent === Nino.adminUi.format( text('/_admin/types/error/invalid'), text('/_admin/types/label/fieldname'), text('/_admin/types/expect/key') ) );
typeInto( ofCard( cards()[0], 'own' ), 'title' );

// A new name that is a whole number puts its field at the front of the type once the server has answered: said at the field before anything is sent
[ '5', '0', '-1', ' 5', '9223372036854775807' ].forEach( function( whole ) {
	typeInto( ofCard( cards()[0], 'own' ), whole );
	forget();
	save();
	check( 'a new name of "'+ whole+ '" is refused at its field in the sentence of the server, which says what to do; nothing is sent and the focus is on the field', requests.length === 0 && sentences().length === 1
		&& sentences()[0].textContent === Nino.adminUi.format( text('/_admin/error/types_numeric_key'), whole.trim() ) && lineState().textContent === text('/_admin/types/error/fields') && active === ofCard( cards()[0], 'own' ) );
} );
[ '007', '1.5', '5a', '-0', '9223372036854775808', '-9223372036854775809' ].forEach( function( kept ) {
	typeInto( ofCard( cards()[0], 'own' ), kept );
	check( 'a new name of "'+ kept+ '" is a key: the form finds nothing wrong with it', panel._problems().length === 0 );
} );
typeInto( ofCard( cards()[0], 'own' ), 'title' );

// the numbers and the reference
pick( ofCard( cards()[1], 'type' ), 'image' );
typeInto( ofCard( cards()[1], 'width' ), '' );
typeInto( ofCard( cards()[1], 'height' ), '0' );
save();
check( 'an image needs its size: a size that is missing, or not a whole number of 1 or more, is said at its field in the words of the guide', requests.length === 0 && sentences().map( function( el ) { return el.textContent } ).join('|') === Nino.adminUi.format( text('/_admin/common/error/missing'), text('/_admin/common/label/width') )+ '|'+ Nino.adminUi.format( text('/_admin/types/error/invalid'), text('/_admin/common/label/height'), text('/_admin/types/expect/number') ) );
pick( ofCard( cards()[1], 'type' ), 'string' );
// put the cards back to the model before the next check
panel._fields = Object.keys( MODEL ).map( function( key ) { return Object.assign( { key : key, originalKey : key }, MODEL[key] ) } );
panel._renderFields();
forget();
const reference = cards().find( function( card ) { return ofCard( card, 'type' ).value === 'element' } );
check( 'a reference offers the other types by title, with their identifier behind it, and not the type it is drawn in', ofCard( reference, 'elementType' ).children.map( function( o ) { return o.value } ).join() === 'roundmaker' && ofCard( reference, 'elementType' ).children[0].textContent === 'Makers (/roundmaker)' );
check( 'how many a list of references may hold is shut until it is a list, and 0 is no limit', ofCard( cards().at(-1), 'multipleMax' ).value === '3' );

// --- a new type ------------------------------------------------------------------------------------------------------------

forget();
panel._openForm( null );
check( 'a new type has the address #elements/types/@new, an identifier as its first field, required, and the main button creates it; there is no Delete and no copy of what does not exist', written.at(-1) === '["types",{"word":"@new"}]'
	&& findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0].attributes['aria-required'] === 'true' && primary().textContent === text('/_admin/types/label/create') && danger() === undefined && barButtons().length === 1 && cards().length === 0 );
save();
check( 'the identifier is the first thing a save asks for', requests.length === 0 && sentences()[0].textContent === Nino.adminUi.format( text('/_admin/common/error/missing'), text('/_admin/types/label/uri') ) && active === findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0] );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0], 'Bad Name' );
save();
check( 'an identifier that is no slug is not valid, and one a type has is taken - at the field, in the guide\'s words', sentences()[0].textContent === Nino.adminUi.format( text('/_admin/types/error/invalid'), text('/_admin/types/label/uri'), text('/_admin/types/expect/uri') ) );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0], 'roundmaker' );
save();
check( '...taken', sentences()[0].textContent === Nino.adminUi.format( text('/_admin/elements/error/taken'), text('/_admin/types/label/uri') ) );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0], 'fresh' );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-title' } )[0], 'Fresh' );
fire( findAll( form, function( el ) { return el.id === 'types-form-addfield' } )[0], 'click' );
pick( ofCard( cards()[0], 'name' ), 'title' );
forget();
save();
check( 'a new type is created with its identifier, its title and the model of its cards', requests.length === 1 && requests[0].action === 'types/create' && requests[0].payload.uri === 'fresh' && requests[0].payload.title === 'Fresh' && Object.keys( requests[0].payload.model ).join() === 'title' );
answer( 409, { error : 'type already exists', code : 'types_exists', field : 'uri' } );
check( 'a refusal that names the identifier is said at it, with the focus on it, and in the line; nothing says that it was saved', sentences().length === 1 && sentences()[0].parentNode !== null && toasts.length === 0 && lineState().dataset.state === 'error' && active === findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0] );
forget();
save();
answer( 400, { error : 'field "x" references the unknown element type "y"' } );
check( 'a refusal that names no field is said in the line alone', sentences().length === 0 && lineState().dataset.state === 'error' );
forget();
save();
answer( 200, { uri : 'fresh', title : 'Fresh' } );
check( 'a type that was created gets its address and is drawn again as the form of a type that exists, with Delete and the copy', written.at(-1) === '["types","fresh"]' && requests.some( function( r ) { return r.action === 'types/get' } ) );
answer( 200, got( { uri : 'fresh', title : 'Fresh', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
answer( 200, TYPELIST, 'types/list' );
check( '...and nothing jumped to the list: the main button is Save, the toast says it, and the elements are told', danger() !== undefined && primary().textContent === text('/_admin/common/label/save') && toasts.length === 1 && invalidated.length === 1 );

// --- a rename -------------------------------------------------------------------------------------------------------------------------

forget();
panel._openForm( 'roundtrip', true );
answer( 200, got() );
typeInto( ofCard( cards()[0], 'own' ), 'heading' );
pick( ofCard( cards()[0], 'name' ), '' );
typeInto( ofCard( cards()[0], 'own' ), 'heading' );
check( 'a field renamed says so beside its name: the stored values move when it is saved', findAll( cards()[0], function( el ) { return el.classList.contains('nino-admin-field-note') && el.hidden === false } ).length === 1 );
forget();
questionAnswer = false;
save();
check( 'a rename asks first - in the weight of a big change, naming each pair - and a No sends nothing and ends the save', questions.length === 1 && questions[0].level === 'big' && questions[0].message.indexOf('title → heading') !== -1 && requests.length === 0 );
questionAnswer = true;
save();
check( 'a yes sends the rename with the model', requests.length === 1 && requests[0].payload.renames.title === 'heading' && Object.keys( requests[0].payload.model )[0] === 'heading' );
questionAnswer = false;
answer( 200, { uri : 'roundtrip', references : [ { kind : 'template', name : 'page-x', field : 'title' } ] } );
answer( 200, got( { model : Object.assign( { heading : MODEL.title }, MODEL ) } ), 'types/get' );
answer( 200, TYPELIST, 'types/list' );
check( 'what a rename cannot move is a notice at the head of the form it was made in, until the form is drawn again', findAll( form, function( el ) { return el.classList.contains('nino-admin-notice') } ).length === 1 );
forget();
save();
check( 'a second save sends no rename - nothing at all: the form was drawn again from what the server holds, so the name it was saved under is the one it has now', requests.length === 0 );

// --- the copy ------------------------------------------------------------------------------------------------------------------------------

forget();
panel._openForm( 'roundtrip', true );
answer( 200, got( { model : Object.assign( {}, MODEL, { title : Object.assign( { label : { de_DE : 'Titel' } }, MODEL.title ) } ) } ) );
forget();
fire( findAll( form, function( el ) { return el.id === 'types-form-duplicate' } )[0], 'click' );
check( 'Duplicate element type asks about the unsaved input of this form and of the elements next door, and then opens a dialog of the block with the identifier and the title', guarded.join() === 'types,elements' && dialogs.length === 1
	&& dialogs[0].fields.map( function( field ) { return field.key } ).join() === 'uri,title' && dialogs[0].fields[0].required === true && dialogs[0].fields[0].help !== '' && dialogs[0].title === text('/_admin/types/label/duplicate') && dialogs[0].submit === dialogs[0].title );
check( '...the identifier of the copy is checked before anything is sent: one of the types, and a slug', dialogs[0].fields[0].validate('roundtrip') !== '' && dialogs[0].fields[0].validate('Bad Name') !== '' && dialogs[0].fields[0].validate('copy') === '' );
check( '...the words a field is called in the element form travel along to the copy, though the form has no control for them and never sends them in a save', JSON.stringify( panel._copyModel().title.label ) === JSON.stringify( { de_DE : 'Titel' } ) && panel._buildModel().title.label === undefined );
const ctl = { closed : false, failed : null, close : function() { this.closed = true }, fail : function( key, words ) { this.failed = [ key, words ] } };
dialogs[0].onSubmit( { uri : 'copy', title : '' }, ctl );
check( 'the copy is created from the form as it stands, with the title of this type where none is given, and its numbering', requests.length === 1 && requests[0].action === 'types/create' && requests[0].payload.uri === 'copy' && requests[0].payload.title === 'Round trip'
	&& Object.keys( requests[0].payload.model ).join() === Object.keys( fixture.typePayload.model ).join() && requests[0].payload.autoincrement === false );
answer( 409, { error : 'type already exists', code : 'types_exists', field : 'uri' } );
check( 'a refusal of the server stands at the identifier in the dialog, which stays open', ctl.closed === false && ctl.failed !== null && ctl.failed[0] === 'uri' && ctl.failed[1] !== '' );
dialogs[0].onSubmit( { uri : 'copy', title : 'Copy' }, ctl );
answer( 200, { uri : 'copy', title : 'Copy' } );
check( 'a copy that was made closes the dialog, tells the elements, reads the types and opens the copy', ctl.closed === true && invalidated.length === 1 && requests.at(-1).action === 'types/list' );
answer( 200, TYPELIST );
check( '...which is opened through the router, at its own address', moved.at(-1) === '["types","copy"]' && requests.at(-1).action === 'types/get' && requests.at(-1).payload.uri === 'copy' );
answer( 200, got( { uri : 'copy', title : 'Copy' } ) );
check( '...and a toast says that the type was duplicated', toasts.at(-1) === text('/_admin/types/msg/duplicated') );

// --- delete -----------------------------------------------------------------------------------------------------------------------------------------

forget();
panel._openForm( 'roundtrip', true );
answer( 200, got( { referencedBy : [ 'roundmaker.owner' ] } ) );
check( 'Delete element type is at the left of the bar in the danger kind; where other types point at this one it is shut, and the reason stands behind a (?) beside it', barButtons()[0] === danger() && danger().disabled === true
	&& bar().children.filter( function( el ) { return el.classList.contains('nino-admin-help-button') || findAll( el, function( child ) { return child.classList.contains('nino-admin-help-button') } ).length > 0 } ).length === 1 );
forget();
panel._openForm( 'roundtrip', true );
answer( 200, got( { elements : 3 } ) );
forget();
fire( danger(), 'click' );
check( 'the question is asked in the destructive weight with the identifier typed to confirm, names what goes with the type - the number of its elements - as a list under the message, and a No sends nothing', questions.length === 1 && questions[0].level === 'destructive' && questions[0].typed === 'roundtrip'
	&& questions[0].title === text('/_admin/types/label/delete') && questions[0].yes === questions[0].title && questions[0].details[0].lines.some( function( line ) { return line.indexOf('3') !== -1 } ) && requests.length === 0 );
questionAnswer = true;
forget();
fire( danger(), 'click' );
check( 'a yes asks the elements next door about their unsaved input and then sends the identifier typed', guarded.join() === 'elements' && requests.length === 1 && requests[0].action === 'types/delete' && requests[0].payload.uri === 'roundtrip' && requests[0].payload.confirm === 'roundtrip' );
answer( 200, {} );
check( '...and the list is read again and shown in place of the form, a toast says it, and the elements are told', requests.at(-1).action === 'types/list' && invalidated.length === 1 && touched.includes('elements') );
answer( 200, { types : [ TYPELIST.types[1] ], fieldTypes : TYPELIST.fieldTypes, suffixTypes : TYPELIST.suffixTypes } );
check( '...the form of the type is gone', toasts.join() === text('/_admin/types/msg/deleted') && rows().length === 1 && findAll( form, function() { return true } ).length === 0 );
questionAnswer = false;

// --- the address names a level ----------------------------------------------------------------------------------------------------------------

forget();
forget();
panel._restore( [ 'new' ] );
check( 'a type called new is no new type: the address names a type the list does not have, so nothing opens', panel._isNew === false && requests.length === 0 );
panel._restore( codec.parts( { key : '@new' } ) );
panel._follow( codec.parts( { key : '@new' } ) );
check( 'the key @new is no new type - it is read as a key, the address names a type the list does not have - and no blank form is opened for it, on a load and on a step through the history', panel._isNew === false && requests.length === 0 );
panel._restore( codec.parts( '@new' ) );
check( 'the first load opens the blank form for @new', panel._isNew === true );
panel._follow( codec.parts( '@new' ) );
check( 'an address that names a new type opens a blank form, and a type of that name - there may be one called new - is asked for like any other', requests.length === 0 && panel._isNew === true );
panel._follow( [ 'roundmaker' ] );
check( 'an address that names a type opens it', requests.at(-1).action === 'types/get' && requests.at(-1).payload.uri === 'roundmaker' );
answer( 200, got( { uri : 'roundmaker', title : 'Makers', model : { name : { type : 'string' } } } ) );
panel._follow( [ 'nope' ] );
check( 'an address that names nothing is the list', form.classList.contains('admin-hidden') === true );

// --- the directory: more than one page, a failed load, none at all, the number as a number ------------------------------

function bulk( n ) { return Array.from( { length : n }, function( _, i ) { return { uri : 'typ-'+ String( i + 1 ).padStart( 2, '0' ), title : 'Type '+ ( i + 1 ), fieldCount : 1 } } ) }
function listOf( types ) { return Object.assign( {}, TYPELIST, { types : types } ) }
function backLink() { return findAll( form, function( el ) { return el.classList.contains('nino-admin-back-link') } )[0] }

forget();
panel.init();
answer( 200, listOf( bulk( 60 ) ) );
panel._restore( [ 'typ-54' ] );
answer( 200, got( { uri : 'typ-54', title : 'Type 54' } ) );
fire( backLink(), 'click' );
check( 'a reload at the address of a type on the second page: Back shows the page the type is on, with the focus on its row', rows().length === 10 && rowOf('typ-54') !== undefined && active === rowOf('typ-54') );
search().focus();
panel._reloadList();
answer( 200, listOf( bulk( 60 ) ) );
check( '...and the list read once more is given to the directory with its page kept', rowOf('typ-54') !== undefined && rows().length === 10 && rowOf('typ-01') === undefined );

// a type that is made and lands on the second page
panel.init();
answer( 200, listOf( bulk( 60 ) ) );
panel._openForm( null );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-uri' } )[0], 'typ-zz' );
typeInto( findAll( form, function( el ) { return el.id === 'types-form-title' } )[0], 'Zed' );
fire( findAll( form, function( el ) { return el.id === 'types-form-addfield' } )[0], 'click' );
pick( ofCard( cards()[0], 'name' ), 'title' );
forget();
save();
answer( 200, { uri : 'typ-zz', title : 'Zed' } );
answer( 200, got( { uri : 'typ-zz', title : 'Zed', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
answer( 200, listOf( bulk( 60 ).concat( [ { uri : 'typ-zz', title : 'Zed', fieldCount : 1 } ] ) ), 'types/list' );
fire( backLink(), 'click' );
check( 'a type that is made and lands on the second page: Back shows that page and its row has the focus', rowOf('typ-zz') !== undefined && active === rowOf('typ-zz') );

// the number of fields is sorted as a number
panel.init();
answer( 200, listOf( [ { uri : 'ten', title : 'Ten', fieldCount : 10 }, { uri : 'two', title : 'Two', fieldCount : 2 } ] ) );
fire( findAll( heads().find( function( el ) { return el.dataset.key === 'fieldCount' } ), function( el ) { return el.tagName === 'BUTTON' } )[0], 'click' );
check( 'the number of fields is a column to sort by, and 2 comes before 10', rows().map( function( el ) { return el.dataset.row } ).join() === 'two,ten' );
fire( findAll( heads().find( function( el ) { return el.dataset.key === 'fieldCount' } ), function( el ) { return el.tagName === 'BUTTON' } )[0], 'click' );
check( '...and after 10 when the sort is turned', rows().map( function( el ) { return el.dataset.row } ).join() === 'ten,two' );

// a load that failed is drawn anew by the next one
panel.init();
answer( 500, null );
check( 'a list that fails to load says so in place of the directory', findAll( list, function( el ) { return el.classList.contains('nino-admin-error') } ).length === 1 && rows().length === 0 );
panel.init();
answer( 200, TYPELIST );
check( '...and the next answer draws the directory with its rows, the error gone, and the bar of the list', rows().length === 2 && findAll( list, function( el ) { return el.classList.contains('nino-admin-error') } ).length === 0
	&& findAll( list, function( el ) { return el.classList.contains('nino-admin-actionbar') } ).length === 1 );

// Back from the blank form of a new type gives the focus to the button that opened it
panel._openForm( null, true );
fire( backLink(), 'click' );
check( 'Back from the blank form of a new type gives the focus to New element type', active === findAll( list, function( el ) { return el.classList.contains('nino-admin-btn-primary') } )[0] );

// no type at all
panel.init();
answer( 200, listOf( [] ) );
check( 'with no type the directory says so in the words of the tab, and New element type stays in the bar', findAll( list, function( el ) { return el.classList.contains('nino-admin-empty') } ).some( function( el ) { return el.textContent === text('/_admin/types/empty') } )
	&& findAll( list, function( el ) { return el.classList.contains('nino-admin-actionbar') } )[0]?.children[0]?.textContent === text('/_admin/types/label/new') );

// a type whose name is no slug is listed and opens; one the server refuses keeps its name in the address
panel.init();
answer( 200, listOf( [ { uri : '2024', title : 'Year', fieldCount : 1 } ] ) );
panel._openForm( null );
forget();
panel._openForm( '2024', true );
check( 'asking for a type from the blank form of a new type asks the server for it by its name', requests.at(-1)?.action === 'types/get' && requests.at(-1).payload.uri === '2024' );
answer( 400, { error : 'invalid type uri', code : 'types_invalid_uri' } );
check( 'a type the server refuses leaves the name that was asked for in the address, never null and never new', written.at(-1) === '["types","2024"]' && written.some( function( address ) { return address.indexOf('null') !== -1 } ) === false );
panel._openForm( '2024', true );
answer( 404, null );
check( '...also where the answer is a 404 with no body', written.at(-1) === '["types","2024"]' );
panel._openForm( '2024', true );
answer( 200, got( { uri : '2024', title : 'Year', model : { title : { type : 'string' } }, elements : 1 } ), 'types/get' );
check( 'the type 2024 opens: its form is drawn and the address names it', panel._isNew === false && panel._currentUri === '2024' && written.at(-1) === '["types","2024"]'
	&& findAll( form, function( el ) { return el.id === 'types-form-title' } )[0]?.value === 'Year' );

// --- the focus after Back through the history of the browser and after a deletion --------------------------------------------------------------

const TITLES = { a1 : 'Ant', b2 : 'Bee', c3 : 'Cat', d4 : 'Ant two', z1 : 'Zed one', y2 : 'Yam', z3 : 'Zed two', x4 : 'Xi' };
function typeOf( uri ) { return { uri : uri, title : TITLES[uri] ?? uri.toUpperCase(), fieldCount : 1 } }
function openOf( uri ) {
	panel._openForm( uri, true );
	answer( 200, got( { uri : uri, title : typeOf( uri ).title, model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
}
function newButton() { return findAll( list, function( el ) { return el.classList.contains('nino-admin-btn-primary') } )[0] }
function shown() { return rows().map( function( el ) { return el.dataset.row } ).join() }
// The way the shell leaves a form with unsaved input: Cancel calls the fourth argument, Discard goes on
const leave = Nino.admin.router.leave;
const unsaved = function( choose ) {
	Nino.admin.router.leave = function( names, open, proceed, stay ) { ( choose === 'cancel' ? stay : proceed )() };
};
forget();
panel.init();
answer( 200, listOf( [ typeOf('alpha'), typeOf('beta'), typeOf('gamma') ] ) );
openOf('beta');
hash = { panel : 'types', parts : [] };
panel.showCurrent();
check( 'Back through the history of the browser from a type gives the focus to its row, as the back link does', form.classList.contains('admin-hidden') === true && active === rowOf('beta') );
panel._openForm( null, true );
panel.showCurrent();
check( '...and from the blank form of a new type to New element type', form.classList.contains('admin-hidden') === true && active === newButton() );

openOf('beta');
typeInto( findAll( form, function( el ) { return el.id === 'types-form-title' } )[0], 'Changed' );
active = findAll( form, function( el ) { return el.id === 'types-form-title' } )[0];
unsaved('discard');
panel.showCurrent();
check( '...and after Discard of unsaved input', form.classList.contains('admin-hidden') === true && active === rowOf('beta') );

openOf('beta');
const titleField = findAll( form, function( el ) { return el.id === 'types-form-title' } )[0];
active = titleField;
unsaved('cancel');
panel.showCurrent();
check( 'Cancel on the question about unsaved input leaves the form open and the focus in its field', form.classList.contains('admin-hidden') === false && active === titleField );
Nino.admin.router.leave = leave;

// The focus stood outside the form (another tab, the page): Back moves nothing
const outside = control('button');
active = outside;
panel.showCurrent();
check( 'Back through the history, with the focus outside the form that closes, does not move the focus', form.classList.contains('admin-hidden') === true && active === outside );
active = null;
openOf('beta');
active = null;
panel.showCurrent();
check( '...nor does it where nothing had the focus', form.classList.contains('admin-hidden') === true && active === null );

questionAnswer = true;
const deleted = function( uri, left ) {
	openOf( uri );
	fire( danger(), 'click' );
	answer( 200, {}, 'types/delete' );
	answer( 200, listOf( left.map( typeOf ) ), 'types/list' );
};
deleted( 'beta', [ 'alpha', 'gamma' ] );
check( 'after a deletion the focus is on the row that took the place of the type', active === rowOf('gamma') );
deleted( 'gamma', [ 'alpha' ] );
check( '...on the one before it where the type was the last', active === rowOf('alpha') );
deleted( 'alpha', [] );
check( '...and on the empty state where no type is left', active !== null && active.classList.contains('nino-admin-empty') === true && active.textContent === text('/_admin/types/empty') );

// With a search or a sort on, the next row is the next one the directory shows
forget();
panel._reloadList();
answer( 200, listOf( [ 'a1', 'b2', 'c3', 'd4' ].map( typeOf ) ) );
typeInSearch('ant');
deleted( 'a1', [ 'b2', 'c3', 'd4' ] );
check( 'after a deletion in a searched list (two of four types shown) the focus is on the next row that is shown, not on the next type', shown() === 'd4' && active === rowOf('d4') );
typeInSearch('');
fire( findAll( heads().find( function( el ) { return el.dataset.key === 'title' } ), function( el ) { return el.tagName === 'BUTTON' } )[0], 'click' );
fire( findAll( heads().find( function( el ) { return el.dataset.key === 'title' } ), function( el ) { return el.tagName === 'BUTTON' } )[0], 'click' );
deleted( 'b2', [ 'c3', 'd4' ] );
check( '...and after a deletion in a list sorted by title downwards the focus is on the next row in that order', shown() === 'c3,d4' && active === rowOf('d4') );
// What the directory shows decides where the focus goes: a row that is gone meanwhile is skipped, a search that hides the rest leads to the search
// (the order of the list stays sorted by title, downwards: z3, z1, y2, x4)
const ALL = [ 'z1', 'y2', 'z3', 'x4' ];
const fresh = function( search ) {
	findAll( list, function( el ) { return el.classList.contains('nino-admin-empty') } ).forEach( function( el ) { el.removeAttribute('tabindex') } );
	forget();
	panel._reloadList();
	answer( 200, listOf( ALL.map( typeOf ) ) );
	typeInSearch( search );
};
const hiddenWithTabindex = function() { return findAll( list, function( el ) { return el.classList.contains('nino-admin-empty') && el.classList.contains('nino-admin-hidden') && el.hasAttribute('tabindex') } ).length };
fresh('');
check( 'the list is sorted by title downwards', shown() === 'z3,z1,y2,x4' );
deleted( 'z1', [ 'z3', 'x4' ] );
check( 'after a deletion the focus is on the next row that is still there where the next one was deleted by somebody else meanwhile, and the empty state that is hidden takes no tabindex', active === rowOf('x4') && hiddenWithTabindex() === 0 );
fresh('zed');
deleted( 'z1', [ 'z3', 'y2', 'x4' ] );
check( 'after a deletion of the last row shown in a searched list the focus is on the row shown before it, not on a row the search hides', shown() === 'z3' && active === rowOf('z3') );
fresh('zed');
check( 'the search shows two of four types', shown() === 'z3,z1' );
deleted( 'y2', [ 'z3', 'z1', 'x4' ] );
check( 'after the deletion of a type that was not among the rows shown the focus is on the search, and the empty state that is hidden takes no tabindex', active === search() && shown() === 'z3,z1' && hiddenWithTabindex() === 0 );
fresh('yam');
deleted( 'y2', [ 'z3', 'z1', 'x4' ] );
check( 'after the deletion of the one type a search showed the focus is on the search, and no hidden empty state holds a tabindex', active === search() && rows().length === 0 && hiddenWithTabindex() === 0 );
typeInSearch('');
questionAnswer = false;

// The retry after a failed load draws the level the address names
questionAnswer = false;
const failedLoad = function( parts ) {
	hash = { panel : 'types', parts : parts };
	panel._ready = false;
	forget();
	panel.init();
	answer( 500, null );
	forget();
	panel.showCurrent();
	if( requests.length > 0 )
		answer( 200, listOf( ALL.map( typeOf ) ) );
};
failedLoad( codec.parts( 'z3' ) );
if( requests.length > 0 )
	answer( 200, got( { uri : 'z3', title : 'Zed two', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
check( 'the retry of a failed load opens the type the address names', panel._ready === true && panel._isNew === false && panel._currentUri === 'z3' && form.classList.contains('admin-hidden') === false );
failedLoad( codec.parts( '@new' ) );
check( '...and the blank form of a new type where the address names that', panel._ready === true && panel._isNew === true && form.classList.contains('admin-hidden') === false );
hash = { panel : 'types', parts : [] };

// The focus after a page is loaded at the address of a type, and after a step through the history that opens one
const formHeading = function() { return findAll( form, function( el ) { return el.classList.contains('nino-admin-contextbar-title') } )[0] };
const loadedAt = function( parts, held ) {
	hash = { panel : 'types', parts : parts };
	panel._ready = false;
	active = held;
	forget();
	panel.init();
	answer( 200, listOf( ALL.map( typeOf ) ) );
	answer( 200, got( { uri : parts[0], title : 'Opened', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
};
loadedAt( codec.parts( 'z3' ), null );
check( 'a page loaded at the address of a type puts the focus on the heading of its form, as a click on the type does', form.classList.contains('admin-hidden') === false && formHeading() !== undefined && active === formHeading() );
const chosen = control('button');
loadedAt( codec.parts( 'z3' ), chosen );
check( '...and takes nothing from a control the person has put it on by then', form.classList.contains('admin-hidden') === false && active === chosen );
loadedAt( codec.parts( '@new' ), null );
check( '...also for the blank form of a new type', panel._isNew === true && active === formHeading() );

hash = { panel : 'types', parts : [] };
panel._showList( null );
active = rowOf('x4');
panel._follow( codec.parts( 'z3' ) );
answer( 200, got( { uri : 'z3', title : 'Zed three', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
check( 'a step through the history that opens a type from the list, with the focus on a row of it, puts the focus on the heading of the form and not on the name of the panel', form.classList.contains('admin-hidden') === false && active === formHeading() && active !== paneTitle );
panel._showList( null );
active = null;
panel._follow( codec.parts( 'z3' ) );
answer( 200, got( { uri : 'z3', title : 'Zed three', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
check( '...and with the focus nowhere it stays nowhere', form.classList.contains('admin-hidden') === false && active === null );
panel._showList( null );

// The focus is decided when the form is drawn: a control the person went to while the type was being read keeps it
hash = { panel : 'types', parts : codec.parts( 'z3' ) };
panel._ready = false;
active = null;
forget();
panel.init();
answer( 200, listOf( ALL.map( typeOf ) ) );
active = chosen;
answer( 200, got( { uri : 'z3', title : 'Zed three', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
check( 'a page loaded at the address of a type leaves the focus on a control that the person chose while the type was read', form.classList.contains('admin-hidden') === false && active === chosen );
hash = { panel : 'types', parts : [] };
panel._showList( null );
active = rowOf('x4');
panel._follow( codec.parts( 'z3' ) );
active = chosen;
answer( 200, got( { uri : 'z3', title : 'Zed three', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
check( '...and so does a step through the history that opens a type', form.classList.contains('admin-hidden') === false && active === chosen );

// Where the focus stood when the form is drawn: in a pane that is hidden, on the name of the panel, in the list; the blank form takes it the same
const hiddenBox = element('div');
hiddenBox.setAttribute( 'hidden', '' );
const inHiddenBox = control('button');
hiddenBox.appendChild( inHiddenBox );
pane.appendChild( hiddenBox );
[ [ 'in a pane that is hidden', inHiddenBox ], [ 'on the name of the panel', paneTitle ] ].forEach( function( where ) {
	panel._showList( null );
	active = where[1];
	panel._follow( codec.parts( 'z3' ) );
	answer( 200, got( { uri : 'z3', title : 'Zed three', model : { title : { type : 'string' } }, elements : 0 } ), 'types/get' );
	check( 'a step through the history that opens a type takes the focus into its form from where it stood '+ where[0], form.classList.contains('admin-hidden') === false && active === formHeading() );
} );
panel._showList( null );
active = rowOf('x4');
panel._follow( codec.parts( '@new' ) );
check( '...and the blank form of a new type takes it from the list', panel._isNew === true && active === formHeading() );
panel._showList( null );
hash = { panel : 'types', parts : [] };

// --- text is text, and the words are in both languages -------------------------------------------------------------------------------------------

const script = fs.readFileSync( path.join( __dirname, '../_admin/Nino/Modules/Elements/assets/types.js' ), 'utf8' );
check( 'the script assigns no markup to anything but to empty it', ( script.match( /\.innerHTML\s*=\s*(?!'')\S/g ) || [] ).length === 0 );
const used = new Set( ( script.match( /'\/_admin\/types\/[a-z0-9\/-]+'/g ) || [] ).map( function( key ) { return key.slice( 1, -1 ) } ).filter( function( key ) { return key.slice( -1 ) !== '/' } ) );
[ 'perlocale', 'required', 'richtext', 'blocks', 'breaks', 'fit', 'multiple' ].forEach( function( flag ) { used.add( '/_admin/types/label/'+ flag ); used.add( '/_admin/types/help/'+ flag ) } );
[ 'string', 'integer', 'double', 'boolean', 'array', 'date', 'datetime', 'image', 'element' ].forEach( function( kind ) { used.add( '/_admin/types/option/type/'+ kind ) } );
const missing = [ ...used ].filter( function( key ) { return ( key in moduleEn ) === false || ( key in moduleDe ) === false } );
check( 'every word of the tab is a fill in English and in German'+ ( missing.length === 0 ? '' : ' - not '+ missing.join(', ') ), used.size > 40 && missing.length === 0 );

check( 'every address the tab wrote or drew - the types, a type, a new one - is read back by the router as the same screen and the same parts', codec.written.length > 4 && codec.mismatches.length === 0
	&& codec.written.some( written => ( typeof written.parts[0] === 'object' && String( written.parts[0] ) === '@new' ) ) && codec.written.some( written => written.parts.length === 1 && written.parts[0] !== '@new' ) );

done();
