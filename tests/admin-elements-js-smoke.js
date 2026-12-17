/**
 *	Nino										A compact filesystembased php framework
 *	admin-elements-js-smoke.js	DOM-light checks for the Elements panel's script
 *													(_admin/Nino/Modules/Elements/assets/admin.js) over the real
 *													shell (adminPage() of the harness): the types are the list of
 *													the workbench, the elements of a type are its standard
 *													directory, and ONE element is edited in the record over it.
 *
 *													Every view has an address - the types, the elements of one,
 *													one element, a new one at @new - which survives a reload;
 *													a save leaves the person in the record and its bar says so.
 *													The server answers the elements of a type once, each with
 *													what it holds, so that the record is drawn from its row and
 *													a step shows the next element at once. The record shows the
 *													language the whole workbench edits content in and writes that
 *													one and no other; it draws once more when that moves. A field
 *													is the control of its type - a yes or no a switch, an image a
 *													file field, a list of texts rows - with its help behind a (?)
 *													and what is wrong said at the field, the server's refusals
 *													too. An element another tab or person changed since it was
 *													read - written, deleted, its picture replaced - is one
 *													question: overwrite, or reload. An element saved without a
 *													change sends nothing (a fixture the PHP suite writes the file
 *													from).
 *
 *	Usage: node tests/admin-elements-js-smoke.js
 */

'use strict';

const fs 		= require('fs');
const path 	= require('path');
const { check, done, fills, load, element, findAll, fire, shellRouter, adminPage } = require( './harness.js' );

// What the panel writes into the address goes through the router's own codec: every state written, every link drawn, is read back
const codec = shellRouter();

const fixture = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures/admin/elements-roundtrip.json' ), 'utf8' ) );

// --- the words -------------------------------------------------------------

const moduleEn 		= fills('_admin/Nino/Modules/Elements/text/en_US.php');
const moduleDe 		= fills('_admin/Nino/Modules/Elements/text/de_DE.php');
const workbenchEn	= fills('_admin/text/en_US.php');

function text( key ) {
	return moduleEn[key] ?? workbenchEn[key] ?? '';
}

// The keys of the shipped words this suite compares with, each with the number of params it is filled with: at the end each is held to be a fill that is not empty, with a place for every param
const compared = new Map();

/** What the shipped text holds for a key, its places filled in order with the params */
function said( key, ...params ) {
	compared.set( key, Math.max( compared.get( key ) ?? 0, params.length ) );
	return params.reduce( ( sentence, param ) => sentence.replace( '%s', () => String( param ) ), text( key ) );
}

/** The word of the vocabulary a field key is, as the shipped text holds it */
const vocab = key => said( '/_admin/common/word/'+ key );

const has = ( el, name ) => el.classList.contains( name );
const byClass = ( root, name ) => findAll( root, el => has( el, name ) );
const tag = ( root, name ) => findAll( root, el => el.tagName === name.toUpperCase() );
const copy = value => JSON.parse( JSON.stringify( value ) );
/** All the text under an element, in the order it stands */
function words( el ) { return el.textContent+ ( el.children || [] ).map( words ).join('') }

// --- what the server answers --------------------------------------------------

const MODEL = fixture.model;
const COLUMNS = [ 'title', 'summary', 'price', 'stock', 'active', 'category', 'launch', 'starts', 'maker', 'related' ];
const TYPES = [
	{ type : 'roundtrip', title : 'Round trip', count : 1, model : MODEL, rights : { insert : true, delete : true, update : {} }, fills : { summary : 'textfill', body : 'textfill' }, autoincrement : false, nextUri : '' },
	{ type : 'plain', title : 'Plain', count : 0, model : { name : { type : 'string' } }, rights : { insert : false, delete : false, update : {} }, fills : {}, autoincrement : true, nextUri : '00007' },
	{ type : 'place', title : 'Place', count : 0, model : { name : { type : 'string', required : true }, note : { type : 'string' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' },
	{ type : 'social', title : 'Social', count : 0, model : { icon : { type : 'string' }, title : { type : 'string', required : true }, link : { type : 'string' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' },
	{ type : 'ledger', title : 'Ledger', count : 0, model : { title : { type : 'string', required : true }, scan : { type : 'image' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : true, nextUri : '00009' },
	{ type : 'article', title : 'Article', count : 0, model : { title : { type : 'string', locale : true, required : true }, lead : { type : 'string', locale : true, required : true } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' },
	{ type : 'markup', title : 'Markup', count : 0, model : { title : { type : 'string', html : true, required : true }, note : { type : 'string' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' },
	{ type : 'choice', title : 'Choice', count : 0, model : { title : { type : 'string', options : [ 'first', 'second' ] }, note : { type : 'string' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' },
];

/** One element as elements/list answers it with `full`: its row, and its values - the buckets and the stamps of the pictures are what elements/get answers */
function entry( uri, over ) {

	over = over ?? {};

	const stored = copy( fixture.stored );
	const global = Object.assign( stored.global, over.global ?? {} );
	const locales = Object.assign( stored.locales, over.locales ?? {} );
	const german = locales.de_DE ?? {};

	return Object.assign( {
		uri : uri,
		label : german.title ? german.title : '/'+ uri,
		values : { title : german.title ?? null, summary : german.summary ?? null, price : global.price, stock : global.stock, active : global.active, category : global.category, launch : global.launch, starts : global.starts, maker : global.maker, related : global.related },
		from : over.from ?? {},
		global : global,
		locales : locales,
	}, over.row ?? {} );
}

const ROUNDMAKERS = [ { uri : 'ada', label : 'Ada' }, { uri : 'ben', label : 'Ben' } ];

// --- the page ------------------------------------------------------------------

/** The panel on the real shell, its server a list of requests the test answers */
function world( hash ) {

	const h = adminPage();
	const requests = [];
	const touches = [];
	const toasts = [];
	const editors = [];
	const written = [];
	const moved = [];
	const pane = element('div');
	const types = element('div');
	const list = element('div');

	pane.dataset.panel = 'elements';
	// The heading of the panel, which showing a level gives the focus to where nothing else is named
	const heading = element('h2');
	heading.className = 'admin-panel-title';
	pane.appendChild( heading );
	types.id = 'elements-types';
	list.id = 'elements-list';
	pane.appendChild( types );
	pane.appendChild( list );
	h.page.appendChild( pane );

	// The shell's wrapper, which says what an upload may be
	const wrapper = h.doc.getElementById('admin-page-wrap');
	wrapper.dataset.uploadBytes = '1000';
	wrapper.dataset.uploadPixels = '1000000';

	h.show('elements');
	h.router.start();
	h.router.set( 'elements', [] );
	h.Nino.content.getText = text;
	h.Nino.http = { sendRequest : function( uri, method, callback, data ) {
		requests.push( { uri : uri, method : method, action : data.action, payload : JSON.parse( data.data ), callback : callback, file : data.file } );
	} };
	h.ui.locales.names = { de_DE : 'Deutsch', en_US : 'English (US)' };
	h.ui.locales.native = 'de_DE';
	h.admin.workLocale.current = 'de_DE';
	h.admin.htmlEditor = { create : function( mount, value, maxlength, inputsize, mode ) {
		const editor = { value : value, mount : mount, maxlength : maxlength, mode : mode, marks : [], destroyed : false,
			getValue : function() { return editor.value }, destroy : function() { editor.destroyed = true }, focus : function() {}, mark : function( options ) { editor.marks.push( options ) } };
		editors.push( editor );
		return editor;
	} };

	// What the panel says it wrote, and what it says as a toast
	const touch = h.admin.touch;
	h.admin.touch = function( topic, uri ) { touches.push( topic ); return touch.call( this, topic, uri ) };
	const say = h.ui.say;
	h.ui.say = function( words, options ) { toasts.push( words ); return say.call( this, words, options ) };

	// Every address the panel writes or links to is read back by the router as the same screen and the same parts
	[ 'set', 'go', 'href' ].forEach( name => {
		const real = h.router[name];
		h.router[name] = function( screen, parts ) {
			codec.check( screen, parts );
			if( name === 'set' ) written.push( JSON.stringify( [ screen ].concat( parts ) ) );
			if( name === 'go' ) moved.push( JSON.stringify( [ screen ].concat( parts ) ) );
			return real.call( this, screen, parts );
		};
	} );

	if( hash !== undefined )
		h.box.location.hash = hash;

	// The options the panel gave the directory last: the columns it draws
	const directories = [];
	const directory = h.ui.directory;
	h.ui.directory = function( options ) { directories.push( options ); return directory.call( this, options ) };

	load( '_admin/Nino/Modules/Elements/assets/admin.js', h.context );

	const panel = h.admin.elements;
	const dialog = () => h.dialogs.filter( d => d.open ).pop() ?? null;

	const w = { h, panel, types, list, directories, requests, touches, toasts, editors, written, moved, dialog,
		answer : ( status, body ) => { const request = requests[requests.length - 1]; request.answered = true; request.callback( { status : status, responseJSON : body } ); return request },
		// Answer the request that was made first among those not answered
		reply : ( status, body ) => { const request = requests.find( r => r.answered !== true ); request.answered = true; request.callback( { status : status, responseJSON : body } ); return request },
		pending : () => requests.filter( r => r.answered !== true ),
		forget : () => { requests.length = 0; toasts.length = 0; touches.length = 0; written.length = 0; moved.length = 0 },
		typeRows : () => findAll( types, el => el.tagName === 'TR' && el.dataset.row !== undefined ),
		typeIds : () => w.typeRows().map( el => el.dataset.row ),
		typeRow : key => w.typeRows().find( el => el.dataset.row === key ),
		typeCells : key => w.typeRow( key ).children.filter( el => el.tagName === 'TD' ),
		// What the cells of a row say: the title is the text of its clamped cell, the sign that the row opens stands beside it
		typeTexts : key => w.typeCells( key ).map( ( el, i ) => i === 0 ? byClass( el, 'nino-admin-table-clamp' )[0]?.textContent : el.textContent ),
		typeHeads : () => findAll( types, el => el.tagName === 'TH' && el.dataset.key !== undefined ),
		typeSearch : () => tag( types, 'input' ).find( el => el.type === 'search' ),
		openType : key => fire( w.typeRow( key ), 'click' ),
		rows : () => findAll( list, el => el.tagName === 'TR' && el.dataset.row !== undefined ),
		ids : () => w.rows().map( el => el.dataset.row ),
		row : key => w.rows().find( el => el.dataset.row === key ),
		// The box that chooses the row is a cell of its own in front of the cells of the fields
		cells : key => w.row( key ).children.filter( el => el.tagName === 'TD' && has( el, 'nino-admin-table-select' ) === false ),
		heads : () => findAll( list, el => el.tagName === 'TH' && el.dataset.key !== undefined ),
		search : () => tag( list, 'input' ).find( el => el.type === 'search' ),
		buttons : key => byClass( w.row( key ), 'nino-admin-row-actions' )[0].children,
		openRow : key => { fire( w.buttons( key )[0], 'click', { currentTarget : w.buttons( key )[0] } ); return w.dialog() },
		bar : () => byClass( list, 'nino-admin-actionbar' ).filter( el => has( el, 'nino-admin-list-actions' ) )[0],
		newButton : () => tag( w.bar(), 'button' )[0],
		button : ( d, key ) => tag( d, 'button' ).find( b => b.textContent === text( key ) || b.attributes['aria-label'] === text( key ) ),
		titleOf : d => byClass( d, 'nino-admin-dialog-title' )[0]?.textContent ?? null,
		subtitleOf : d => byClass( d, 'nino-admin-dialog-subtitle' )[0]?.textContent ?? '',
		countOf : d => byClass( d, 'nino-admin-record-count' )[0]?.textContent ?? '',
		// The keys of the fields of the record in the order they stand in it: a model key, or .uri
		order : d => findAll( d, el => el.dataset.field !== undefined ).map( el => el.dataset.field ),
		field : ( d, name ) => findAll( d, el => el.dataset.field === name )[0],
		sentences : d => byClass( d, 'nino-admin-field-error' ),
		lineOf : d => byClass( d, 'nino-admin-status' )[0],
		stateOf : d => byClass( d, 'nino-admin-actionbar-state' )[0],
		barOf : d => byClass( d, 'nino-admin-actionbar' )[0],
		form : d => tag( d, 'form' )[0],
		cross : d => tag( d, 'button' ).find( b => has( b, 'nino-admin-dialog-close' ) ),
		save : d => fire( tag( d, 'form' )[0], 'submit' ),
		type : ( el, value ) => {
			el.value = value;
			// An event is heard by everything round the control, up to the form
			for( let up = el; up !== null && up !== undefined; up = up.tagName === 'FORM' ? null : up.parentNode )
				fire( up, 'input', { target : el } );
			h.dirty.refresh();
		},
		flip : ( el, on ) => {
			el.checked = on;
			for( let up = el; up !== null && up !== undefined; up = up.tagName === 'FORM' ? null : up.parentNode )
				fire( up, 'change', { target : el } );
			h.dirty.refresh();
		},
		// The question that stands on top of everything - about unsaved input, a delete, a conflict - and the answer to it by the word on its button
		asking : () => { const top = dialog(); return top !== null && has( top, 'nino-admin-record' ) === false ? top : null },
		answerAsk : key => { const top = dialog(); fire( tag( top, 'button' ).find( b => b.textContent === text( key ) ), 'click' ); return top },
		// A step through the history to an address: the shell arrives, and the panel is shown
		step : address => { h.box.location.hash = address; h.router.arrive(); panel.showCurrent(); h.hashchange() },
		typed : address => { h.box.history.pushState( { nino : h.index() + 1 }, '', address ); h.router.arrive(); panel.showCurrent(); h.hashchange() },
		back : () => { h.back(); h.router.arrive(); panel.showCurrent(); h.hashchange() },
		forward : () => { h.forward(); h.router.arrive(); panel.showCurrent(); h.hashchange() },
		// The cross, and the step back through the history that it asks the browser for (the stand-in only notes it): the shell arrives and the panel is shown
		close : d => { const asked = h.went.length; fire( w.cross( d ), 'click' ); if( h.went.length > asked && w.dialog() === null ) w.back() },
		// Whether a node stands in another, or is it
		within : ( root, node ) => { for( let up = node; up !== null && up !== undefined; up = up.parentNode ) if( up === root ) return true; return false },
		focused : () => findAll( h.page, el => el.focused === true )[0] ?? findAll( h.body, el => el.focused === true )[0] ?? null,
		// The answer of the list of the type that was asked for, and of the elements the references of its model point at
		load : ( rows, columns ) => {
			w.reply( 200, { columns : columns ?? COLUMNS, elements : rows } );
			w.settle();
		},
		// The lists of the elements the references of the model point at: the elements it is given for a type, else the two makers
		refs : {},
		settle : () => {
			while( w.pending().some( r => r.action === 'elements/list' && r.payload.full !== true && r.payload.uri === undefined ) ) {
				const request = w.pending().find( r => r.action === 'elements/list' && r.payload.full !== true && r.payload.uri === undefined );
				request.answered = true;
				request.callback( { status : 200, responseJSON : { columns : [], elements : w.refs[request.payload.type] ?? ROUNDMAKERS } } );
			}
		},
		// The types read and a type opened, its list answered
		start : ( type, rows, columns ) => {
			w.panel.init();
			w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
			w.forget();
			w.openType( type );
			w.load( rows, columns );
			return w;
		},
	};

	return w;
}

console.log('Admin Elements');

// --- the types ---------------------------------------------------------------------

{
	const w = world();

	w.panel.init();
	check( 'the panel asks for the types', w.requests.length === 1 && w.requests[0].action === 'elements/types' );
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );

	check( 'the types are the standard directory of the workbench, a row each, in the order the server gave, and no record under it', w.typeIds().join() === 'roundtrip,plain,place,social,ledger,article,markup,choice' && byClass( w.types, 'nino-admin-directory' ).length === 1 );
	check( '...its columns are the title, the identifier and the number of elements, the heads words of the vocabulary', w.typeHeads().map( el => el.dataset.key ).join() === 'title,type,count'
		&& w.typeHeads().map( el => ( tag( el, 'button' )[0] ?? el ).textContent ).join() === [ text('/_admin/types/label/title'), text('/_admin/types/label/uri'), text('/_admin/nav/elements') ].join() );
	check( '...a row says the title of the type, its identifier and how many elements it holds', w.typeTexts('roundtrip').join('|') === 'Round trip|roundtrip|1' && w.typeTexts('plain').join('|') === 'Plain|plain|0' );
	check( '...the search is there with two types, at any number of them, and says what it searches', w.typeSearch() !== undefined && w.typeSearch().attributes['aria-label'] === text('/_admin/elements/label/search-types') );
	check( '...in a card the title is the name, the identifier the second line and the number a line of its own', w.typeCells('roundtrip').map( el => el.dataset.card ).join() === 'primary,second,line' );
	check( '...the title is a clamped cell - one line, cut by an ellipsis - so a long one cannot push the identifier and the number out of the frame', w.panel._typesDirectory !== null && byClass( w.typeCells('roundtrip')[0], 'nino-admin-table-clamp' ).length === 1 && byClass( w.typeCells('roundtrip')[0], 'nino-admin-table-clamp' )[0].title === 'Round trip'
		&& w.typeCells('roundtrip')[0].classList.contains('nino-admin-table-cell-fill') === false );
	check( '...a row is no link and no button of a class of its own: the directory draws it, and the keyboard reaches it as a stop of the Tab key', byClass( w.types, 'admin-type-btn' ).length === 0 && tag( w.types, 'a' ).length === 0 && w.typeRow('plain').tabIndex === 0 );
	w.type( w.typeSearch(), 'plai' );
	check( '...the search finds a type by its title', w.typeIds().join() === 'plain' );
	w.type( w.typeSearch(), 'ROUNDTRIP' );
	check( '...and by its identifier, whatever the case', w.typeIds().join() === 'roundtrip' );
	w.type( w.typeSearch(), 'zzz' );
	check( '...and says in the words of the types that it finds none', w.typeIds().length === 0 && byClass( w.types, 'nino-admin-empty' ).some( el => el.textContent === text('/_admin/elements/no-match-types') ) );
	w.type( w.typeSearch(), '' );
	check( '...and with the search emptied every type is back in the rows', w.typeIds().join() === 'roundtrip,plain,place,social,ledger,article,markup,choice' );

	// a type opens by the keyboard as by a click, and Back leaves the directory as it was, the focus on the row
	w.type( w.typeSearch(), 'plai' );
	w.forget();
	fire( w.typeRow('plain'), 'keydown', { key : 'Enter' } );
	check( 'Enter on a row opens its type through the router and asks for its elements', w.moved.at(-1) === '["elements","plain"]' && w.requests.at(-1)?.action === 'elements/list' && w.requests.at(-1).payload.type === 'plain' );
	w.reply( 200, { columns : [ 'name' ], elements : [] } );
	fire( byClass( w.list, 'nino-admin-back-link' )[0], 'click' );
	check( '...and the way back shows the directory as it was left: the search holds what was typed and the row that was left has the focus', w.types.classList.contains('admin-hidden') === false && w.typeSearch().value === 'plai' && w.typeIds().join() === 'plain' && w.focused() === w.typeRow('plain') );
	w.answer( 200, { types : [ Object.assign( {}, TYPES[0], { count : 7 } ), Object.assign( {}, TYPES[1], { count : 2 } ) ], locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	check( '...and the types read once more behind it are the rows of the same directory: the new count is there, the search and the focus are as they were', w.typeTexts('plain')[2] === '2' && w.typeSearch().value === 'plai' && w.typeIds().join() === 'plain' && w.focused() === w.typeRow('plain') );
	w.type( w.typeSearch(), '' );
	check( '...the type that was not shown has its new count too', w.typeTexts('roundtrip')[2] === '7' );
	check( 'the panel has two levels - the types and the elements of a type - and the record over them; no pane of its own for one element', w.panel._level === 'types' && w.h.doc.getElementById('elements-form') === null );
}

// --- the directory of the types: more than one page, a failed load, none at all, the number as a number ---------------

/** n types typ-01.. with a model, as elements/types answers them */
function bulk( n, count ) {
	return Array.from( { length : n }, ( _, i ) => ( { type : 'typ-'+ String( i + 1 ).padStart( 2, '0' ), title : 'Type '+ ( i + 1 ), count : count === undefined ? 0 : count( i ), model : { name : { type : 'string' } }, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ) );
}
const ANSWER = types => ( { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );

{
	// a reload at the type of the second page: Back shows that page and the row has the focus
	const w = world( '#elements/elements/typ-54' );
	w.panel.init();
	w.answer( 200, ANSWER( bulk( 60 ) ) );
	w.reply( 200, { columns : [ 'name' ], elements : [] } );
	check( 'a reload at the address of a type on the second page opens its elements', w.panel._currentType === 'typ-54' && w.list.classList.contains('admin-hidden') === false );
	fire( byClass( w.list, 'nino-admin-back-link' )[0], 'click' );
	check( '...and the way back shows the page the type is on, with the focus on its row', w.typeRows().length === 10 && w.typeRow('typ-54') !== undefined && w.focused() === w.typeRow('typ-54') );
	// the types read once more keep the page, with the focus elsewhere than on the row
	w.typeSearch().focus();
	w.panel._refreshTypes();
	w.answer( 200, ANSWER( bulk( 60 ) ) );
	check( '...and the types read once more behind it are given to the directory with its page kept', w.typeRow('typ-54') !== undefined && w.typeRows().length === 10 && w.typeRow('typ-01') === undefined );
}

{
	// the number is sorted as a number
	const w = world();
	w.panel.init();
	w.answer( 200, ANSWER( [ Object.assign( bulk( 1 )[0], { type : 'ten', title : 'Ten', count : 10 } ), Object.assign( bulk( 1 )[0], { type : 'two', title : 'Two', count : 2 } ) ] ) );
	fire( tag( w.typeHeads().find( el => el.dataset.key === 'count' ), 'button' )[0], 'click' );
	check( 'the number of elements is a column to sort by, and 2 comes before 10', w.typeIds().join() === 'two,ten', w.typeIds() );
	fire( tag( w.typeHeads().find( el => el.dataset.key === 'count' ), 'button' )[0], 'click' );
	check( '...and after 10 when the sort is turned', w.typeIds().join() === 'ten,two', w.typeIds() );
}

{
	// a load that failed is drawn anew by the next one
	const w = world();
	w.panel.init();
	w.answer( 200, ANSWER( TYPES ) );
	w.panel.invalidate();
	w.panel.init();
	w.answer( 500, null );
	check( 'a types request that fails says so in place of the directory', byClass( w.types, 'nino-admin-error' ).length === 1 && w.typeRows().length === 0 );
	w.panel.showCurrent();
	w.answer( 200, ANSWER( TYPES ) );
	check( '...and the next answer draws the directory with its rows, the error gone', w.typeIds().join() === 'roundtrip,plain,place,social,ledger,article,markup,choice' && byClass( w.types, 'nino-admin-error' ).length === 0 );
}

{
	// no type at all
	const w = world();
	w.panel.init();
	w.answer( 200, ANSWER( [] ) );
	check( 'with no type the directory says so in the words of the panel', byClass( w.types, 'nino-admin-empty' ).some( el => el.textContent === text('/_admin/elements/empty') ) && w.typeRows().length === 0 );
}

// --- the elements of a type: the directory -------------------------------------------

{
	const w = world();

	w.panel.init();
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.forget();
	w.openType('roundtrip');

	check( 'a type opens its list through the router and asks for it in the language of the workbench, with everything each element holds', w.moved.at(-1) === '["elements","roundtrip"]' && w.requests.at(-1).action === 'elements/list'
		&& JSON.stringify( w.requests.at(-1).payload ) === '{"type":"roundtrip","locale":"de_DE","full":true}' );

	w.reply( 200, { columns : COLUMNS, elements : [ entry('hammer', { from : { summary : 'en_US' } }), entry('saw', { global : { price : 3 }, locales : { de_DE : { title : 'Säge', summary : null, body : null } } }) ] } );
	check( '...and then for the elements its references point at, before anything is drawn', w.pending().length === 1 && w.pending()[0].payload.type === 'roundmaker' && w.list.classList.contains('admin-hidden') === true );
	w.settle();

	check( 'the elements are the standard directory of the workbench, one row for each, in the order the server gave', w.ids().join() === 'hammer,saw' && byClass( w.list, 'nino-admin-directory' ).length === 1 );
	check( '...the list is on screen and the types are not, the address is the type\'s', w.list.classList.contains('admin-hidden') === false && w.types.classList.contains('admin-hidden') === true && w.h.hash() === '#elements/elements/roundtrip' );
	const heads = w.heads().map( el => el.dataset.key );
	check( '...its columns are the uri first, under a key no field can carry, then the fields a cell can show, in model order', heads.join() === [ '.uri' ].concat( COLUMNS ).join() );
	check( '...its heads are words - a word of the vocabulary, a label, the key read as words - and never the key of a field', w.heads().map( el => ( tag( el, 'button' )[0] ?? el ).textContent ).join() === [ text('/_admin/elements/label/uri'), vocab('title'), vocab('summary'), vocab('price'), 'Stock', vocab('active'), vocab('category'), 'Launch', 'Starts', 'Maker', 'Related' ].join() );
	check( '...a text another language holds says whose it is, beside it', byClass( w.row('hammer'), 'nino-admin-badge' ).filter( el => el.textContent === 'English (US)' ).length === 1 && byClass( w.row('saw'), 'nino-admin-badge' ).length === 0 );
	check( '...the search stands over the full width above the table and says what it searches', w.search().attributes['aria-label'] === text('/_admin/elements/label/search') );
	check( '...the name of a row in a card is its title, with its uri under it', w.cells('hammer')[0].textContent.indexOf('hammer') !== -1 );
	w.type( w.search(), 'säge' );
	check( '...the search finds an element by what a cell shows', w.ids().join() === 'saw' );
	w.type( w.search(), 'zzz' );
	check( '...and says in its own words that it finds nothing', w.ids().length === 0 && byClass( w.list, 'nino-admin-empty' ).some( el => el.textContent === text('/_admin/elements/no-match') ) );
	w.type( w.search(), '' );

	const bar = w.bar();
	check( 'the bar of the list has New element as the one main button, for an account that may add one', bar.children.length === 1 && bar.children[0].textContent === text('/_admin/elements/label/add') && has( bar.children[0], 'nino-admin-btn-primary' ) );
	check( '...and the way back, the name of the type and its identifier stand in the context bar', byClass( w.list, 'nino-admin-back-link' ).length === 1
		&& byClass( w.list, 'nino-admin-contextbar-title' )[0].textContent === 'Round trip' && byClass( w.list, 'nino-admin-contextbar-code' )[0].textContent === '/roundtrip' );
	check( 'the language the cells are in is not said where it is the native one, nor does the list have a language switch of its own', byClass( w.list, 'nino-admin-locale-badge' ).length === 0 && tag( w.list, 'select' ).filter( el => String( el.className ).indexOf('locale') !== -1 ).length === 0 );

	// the buttons of a row: open, duplicate, delete in red and last
	const buttons = Array.from( w.buttons('hammer') );
	check( 'a row has three small buttons at its end, each named by the element - open, duplicate, delete in red and last', buttons.length === 3
		&& buttons.map( b => b.attributes['aria-label'] ).join('|') === [ said( '/_admin/elements/row/open', 'Hammer' ), said( '/_admin/elements/row/duplicate', 'Hammer' ), said( '/_admin/elements/row/delete', 'Hammer' ) ].join('|') && has( buttons[2], 'nino-admin-btn-danger' ) );
}

// --- the record of an element ---------------------------------------------------------

const ROWS = () => [ entry('hammer'), entry('saw', { global : { price : 3 }, locales : { de_DE : { title : 'Säge', summary : null, body : null } } }), entry('plane', { global : { price : 5 }, locales : { de_DE : { title : 'Hobel', summary : null, body : null } } }) ];

{
	const w = world().start( 'roundtrip', ROWS() );

	w.forget();
	const d = w.openRow('hammer');

	check( 'a click on the pencil of a row opens the element in the large dialog over the list, with no request: the row holds all it needs', d !== null && has( d, 'nino-admin-record' ) && w.requests.length === 0 );
	check( '...the head says the name of the element, in the language on screen, and its address under it', w.titleOf( d ) === 'Hammer' && w.subtitleOf( d ) === '/roundtrip/hammer' );
	check( '...its place among the elements the list shows, and the two steps', w.countOf( d ) === said( '/_admin/common/record/position', 1, 3 ) && w.button( d, '/_admin/common/record/prev' ) !== undefined && w.button( d, '/_admin/common/record/next' ) !== undefined );
	check( '...and the address is the element\'s, written as one entry of the history by the person\'s own move', w.h.hash() === '#elements/elements/roundtrip/hammer' && w.moved.at(-1) === '["elements","roundtrip","hammer"]' );
	check( '...the form is novalidate and has the bar of the record: Delete element at its left, in the danger kind, Duplicate element, Save and continue and the one main button, Save', w.form( d ).noValidate === true
		&& w.button( d, '/_admin/elements/label/delete' ) !== undefined && has( w.button( d, '/_admin/elements/label/delete' ), 'nino-admin-btn-danger' ) && w.button( d, '/_admin/elements/label/duplicate' ) !== undefined
		&& w.button( d, '/_admin/common/label/save-next' ) !== undefined && tag( w.barOf( d ), 'button' ).filter( b => has( b, 'nino-admin-btn-primary' ) ).map( b => b.textContent ).join() === text('/_admin/common/label/save') );
	check( '...the dialog has no language select and no open help sentence: what a field says is behind its (?)', tag( d, 'select' ).filter( el => String( el.className ).indexOf('locale') !== -1 ).length === 0 && byClass( d, 'nino-admin-field-hint' ).length === 0 );
	check( '...the section of the language says which language it is and the badge says it where it is not the native one: not for German', tag( d, 'legend' ).map( el => el.textContent ).join() === [ text('/_admin/elements/label/global'), said( '/_admin/elements/label/language', 'Deutsch' ) ].join()
		&& byClass( d, 'nino-admin-locale-badge' ).length === 0 );
	check( '...and the state of its bar says nothing until something is typed', w.stateOf( d ).textContent === '' );

	// the controls of the types of field
	check( 'a yes or no is a switch of the block, never a pair of radios', byClass( d, 'nino-admin-switch' ).length === 2 && tag( d, 'input' ).filter( el => el.type === 'radio' ).length === 0 && w.field( d, 'active' ).checked === false && w.field( d, 'featured' ).checked === true );
	check( 'a field with fixed values is a select, a reference a select with a first empty choice, a list of references the list of the block', w.field( d, 'category' ).tagName === 'SELECT' && w.field( d, 'category' ).value === 'toys'
		&& w.field( d, 'maker' ).tagName === 'SELECT' && w.field( d, 'maker' ).children[0].value === '' && w.field( d, 'maker' ).value === '/roundmaker/ada'
		&& JSON.parse( w.field( d, 'related' ).value ).join() === '/roundmaker/ada,/roundmaker/ben' );
	check( 'a list of texts is rows of the block, another list - an object - is JSON in the code field', byClass( d, 'nino-admin-stringlist' ).length === 1 && w.field( d, 'tags' ).type === 'hidden'
		&& w.field( d, 'meta' ).tagName === 'TEXTAREA' && has( w.field( d, 'meta' ), 'nino-admin-code' ) && JSON.parse( w.field( d, 'meta' ).value ).weight === 1.2 );
	check( 'a rich text is the editor of the workbench, created with the field\'s own size and format', w.editors.length === 1 && w.editors[0].mode === 'blocks' && w.editors[0].maxlength === 8000 && w.editors[0].value === fixture.stored.locales.de_DE.body );
	check( 'a text of several lines is a textarea of its rows, with the count of its characters under it, which follows what is typed', w.field( d, 'summary' ).rows === 4 && w.field( d, 'summary' ).maxLength === 400
		&& byClass( d, 'nino-admin-char-counter' ).map( el => el.textContent ).join() === '6 / 150,25 / 400' );
	w.type( w.field( d, 'summary' ), 'Kurz' );
	check( '...the count follows what is typed', byClass( d, 'nino-admin-char-counter' )[1].textContent === '4 / 400' );
	w.type( w.field( d, 'summary' ), fixture.stored.locales.de_DE.summary );
	check( 'a number, a date and a moment have controls of their own: the unit stands beside the number', w.field( d, 'price' ).type === 'number' && w.field( d, 'price' ).step === 'any' && w.field( d, 'stock' ).step === '1' && w.field( d, 'launch' ).type === 'date'
		&& byClass( d, 'nino-admin-field-suffix' )[0].textContent === 'EUR' && w.field( d, 'starts' ).type === 'date' );
	check( 'a required field has its star and aria-required, which the model says and the block draws', w.field( d, 'title' ).attributes['aria-required'] === 'true' && w.field( d, 'price' ).attributes['aria-required'] === 'true' && w.field( d, 'stock' ).attributes['aria-required'] === undefined );
	check( 'a field is named by a word in its form: the label of the price says Price, the key is no name', words( w.field( d, 'price' ).closest('label').children[0] ).indexOf( vocab('price') ) === 0 );
	const fillsButtons = byClass( d, 'nino-admin-fills-button' );
	check( 'the "[ ]" of a field whose textfills decide stands at the fields the server names - the several lines and the rich text - and at no other', fillsButtons.length === 2 && fillsButtons.every( el => el.attributes['aria-label'] !== undefined ) );
	check( 'the record has no image field: this model has none, and none is a bare file input', tag( d, 'input' ).filter( el => el.type === 'file' && el.parentNode !== null && has( el.parentNode, 'nino-admin-filefield-body' ) === false ).length === 0 );

	// the raw storage is an accordion, read when it is opened
	check( 'the raw storage is folded in an accordion of the block, and nothing was asked for it while the record opened - the list does not carry it', byClass( d, 'nino-admin-accordion' ).length === 1 && w.requests.length === 0 && byClass( d, 'nino-admin-code' ).filter( el => el.readOnly === true ).length === 0 );
	fire( byClass( d, 'nino-admin-accordion-button' )[0], 'click' );
	check( '...opening it asks elements/get for the element and says that it is reading', w.requests.length === 1 && w.requests[0].action === 'elements/get' && w.requests[0].payload.uri === 'hammer' && byClass( d, 'nino-admin-loading' )[0].textContent === text('/_admin/elements/label/raw-loading') );
	w.answer( 200, { global : {}, locales : {}, raw : { '*' : { price : 9 }, de_DE : { title : 'Hammer' } }, images : { global : {}, locales : {} } } );
	check( '...and the answer is one box of code for each bucket, which nobody can type into', byClass( d, 'nino-admin-code' ).filter( el => el.readOnly === true ).length === 2 && byClass( d, 'nino-admin-loading' ).length === 0 );
	fire( byClass( d, 'nino-admin-accordion-button' )[0], 'click' );
	fire( byClass( d, 'nino-admin-accordion-button' )[0], 'click' );
	check( '...it is read once: opening it once more asks nothing', w.requests.length === 1 );
	const v = world().start( 'roundtrip', ROWS() );
	const e = v.openRow('hammer');
	fire( byClass( e, 'nino-admin-accordion-button' )[0], 'click' );
	v.answer( 500, null );
	check( 'a drawer whose buckets could not be read says so in place of them, and the record is usable', ( byClass( e, 'nino-admin-error' )[0]?.textContent ?? '' ).indexOf('500') !== -1 && v.field( e, 'title' ).disabled === false );

	check( 'an element nobody has changed holds no unsaved input', w.h.dirty.isDirty( [ 'elements' ] ) === false );
}

// --- unsaved input, and saving only what was changed ------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	const dirty = () => w.h.dirty.isDirty( [ 'elements' ] );

	w.type( w.field( d, 'title' ), 'Hammer 2' );
	check( 'a changed field is unsaved input, and the state of the bar says changed', dirty() === true && w.stateOf( d ).textContent !== '' );
	w.type( w.field( d, 'title' ), 'Hammer' );
	check( '...and typed back to what it was is none', dirty() === false );
	w.type( w.field( d, 'meta' ), '{ not json' );
	check( 'a text of a JSON field that is no JSON counts as input too - what is typed is what is unsaved', dirty() === true );
	w.type( w.field( d, 'meta' ), JSON.stringify( fixture.stored.global.meta ) );
	check( '...until it is what it was', dirty() === false );

	w.forget();
	w.save( d );
	check( 'an element saved without a change writes nothing: no request, so its file stays as it is - the keys, the order and the odd values of a file written by hand with it - and the bar says saved', w.requests.length === 0 && w.toasts.length > 0 && w.toasts.every( t => t === text('/_admin/common/msg/saved') ) );

	w.flip( w.field( d, 'active' ), true );
	w.flip( w.field( d, 'featured' ), false );
	w.type( w.field( d, 'stock' ), '5' );
	w.type( w.field( d, 'title' ), 'Hammer 2' );
	w.forget();
	w.field( d, 'title' ).focus();
	w.save( d );

	const sent = w.requests[0];
	check( 'a changed element sends the fields that were changed - the ones every language shares and the one of the language on screen - and no other: the fixture the PHP suite writes the same values from', w.requests.length === 1 && sent.action === 'elements/save'
		&& sent.payload.locale === 'de_DE' && sent.payload.isNew === false && JSON.stringify( sent.payload.fields ) === JSON.stringify( fixture.edit.de_DE )
		&& Object.keys( fixture.same.de_DE ).join() === Object.keys( fixture.edit.de_DE ).join() );
	check( '...a switch that was turned off is sent as false, never as nothing', sent.payload.fields.featured === false );
	check( '...and beside the fields what the server held of each of them when the record was drawn - the same keys, as a list of the values the controls were drawn from', JSON.stringify( Object.keys( sent.payload.was ?? {} ) ) === JSON.stringify( Object.keys( sent.payload.fields ) )
		&& JSON.stringify( sent.payload.was ?? null ) === JSON.stringify( { stock : 4, active : false, featured : true, title : 'Hammer' } ) && 'force' in sent.payload === false );
	check( '...the controls are shut while it is on its way, and the record cannot be saved a second time', tag( d, 'input' ).filter( el => el.type !== 'hidden' ).every( el => el.disabled === true ) );

	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, fixture.stored.locales.de_DE, fixture.edit.de_DE ), nextUri : '' } );
	check( 'the answer is said as the saved sentence, and the bar says saved: the person stays in the record at the address it was opened at', w.toasts.length > 0 && w.toasts.every( t => t === text('/_admin/common/msg/saved') ) && w.dialog() === d && w.h.hash() === '#elements/elements/roundtrip/hammer' && w.moved.length === 0 );
	check( '...the elements are said to have been written, the row is read from the server once more - one element, not the list - and the record holds nothing unsaved', w.touches.join() === 'elements' && w.requests.at(-1).action === 'elements/list'
		&& JSON.stringify( w.requests.at(-1).payload ) === '{"type":"roundtrip","locale":"de_DE","full":true,"uri":"hammer"}' && dirty() === false );
	check( '...and the focus is on the control that had it, which the running save shut', w.focused() === w.field( d, 'title' ) );
	check( '...the controls are open once more', tag( d, 'input' ).filter( el => el.type !== 'hidden' && el.closest('.admin-field-readonly') === null ).every( el => el.disabled === false ) );

	// the row of the list is the row as the save left it, and then as the server holds it
	check( 'the row the record is open on is what the save wrote: its title is the new one', w.row('hammer') !== undefined && w.panel._find('hammer')['.element'].locales.de_DE.title === 'Hammer 2' );
	w.answer( 200, { columns : COLUMNS, elements : [ entry( 'hammer', { global : fixture.edit.de_DE, locales : { de_DE : { title : 'Hammer 2' } }, row : { values : { title : 'Hammer 2', summary : 'x', price : 9, stock : 5, active : true, category : 'toys', launch : '', starts : '', maker : '', related : [] } } } ) ] } );
	check( '...and once the server has answered, the cells of its row are what it holds', w.cells('hammer')[1].textContent === 'Hammer 2' && w.cells('hammer')[4].textContent === '5' );
	w.forget();
	w.save( d );
	check( 'what was saved is the new state of the record: a second save writes nothing', w.requests.length === 0 );
}

// --- the address, the steps, the keyboard ------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('saw');

	check( 'the steps stand at the place of the element among the rows - the middle one has both', w.countOf( d ) === said( '/_admin/common/record/position', 2, 3 ) && w.button( d, '/_admin/common/record/prev' ).disabled === false && w.button( d, '/_admin/common/record/next' ).disabled === false );
	w.forget();
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	check( 'a step shows the next element at once - no request - and writes its address over the one of the record, no entry added to the history', w.titleOf( d ) === 'Hobel' && w.requests.length === 0 && w.h.hash() === '#elements/elements/roundtrip/plane' && w.moved.length === 0 && w.countOf( d ) === said( '/_admin/common/record/position', 3, 3 ) && w.button( d, '/_admin/common/record/next' ).disabled === true );
	check( '...its fields are the element\'s: the price, the title, an empty summary', w.field( d, 'price' ).value === '5' && w.field( d, 'title' ).value === 'Hobel' && w.field( d, 'summary' ).value === '' );
	d.fire && d.fire( 'keydown', {} );
	fire( d, 'keydown', { altKey : true, shiftKey : true, key : 'ArrowLeft', preventDefault : function() {} } );
	check( 'Alt+Shift+Left steps back, as the button does', w.titleOf( d ) === 'Säge' && w.h.hash() === '#elements/elements/roundtrip/saw' );
	fire( d, 'keydown', { altKey : true, shiftKey : true, key : 'ArrowRight', preventDefault : function() {} } );
	check( '...and Alt+Shift+Right steps on', w.titleOf( d ) === 'Hobel' );

	// a step with unsaved input asks first
	w.type( w.field( d, 'title' ), 'Hobel 2' );
	fire( w.button( d, '/_admin/common/record/prev' ), 'click' );
	check( 'a step with unsaved input asks - Save, Discard, Cancel - and stays on the element for Cancel', w.asking() !== null && w.titleOf( d ) === 'Hobel' );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...Cancel keeps the record, what was typed and the address', w.asking() === null && w.field( d, 'title' ).value === 'Hobel 2' && w.h.hash() === '#elements/elements/roundtrip/plane' );
	fire( w.button( d, '/_admin/common/record/prev' ), 'click' );
	w.answerAsk('/_admin/common/label/discard');
	check( '...Discard throws it away and steps', w.titleOf( d ) === 'Säge' && w.field( d, 'title' ).value === 'Säge' );

	// closing
	w.close( d );
	check( 'the cross closes the record: the list is as it was, the address is the type\'s, and the focus is on the row that was open', w.dialog() === null && w.h.hash() === '#elements/elements/roundtrip' && ( w.focused() === w.buttons('saw')[0] || w.focused() === w.row('saw') ) );
	check( '...the list was not read once more for it', w.requests.length === 0 );
}

{
	// an address names the element: a reload opens it with no entry of its own; Back and Forward walk the states
	const w = world( '#elements/elements/roundtrip/plane' );

	w.panel.init();
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	check( 'a reload at the address of an element reads the type, and opens nothing before its elements are here', w.pending().length === 1 && w.pending()[0].action === 'elements/list' && w.dialog() === null );
	w.load( ROWS() );
	const d = w.dialog();
	check( '...then opens the element the address names, over the list of its type', d !== null && w.titleOf( d ) === 'Hobel' && w.list.classList.contains('admin-hidden') === false && w.h.hash() === '#elements/elements/roundtrip/plane' );
	check( '...with no request for the element: the list is the answer', w.requests.every( r => r.action !== 'elements/get' ) );
	w.close( d );
	check( 'the cross of a record that an address opened writes the address of the type over it', w.dialog() === null && w.h.hash() === '#elements/elements/roundtrip' );
	w.typed( '#elements/elements/roundtrip/saw' );
	check( 'an address that is typed or followed opens that element', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Säge' );
	w.back();
	check( 'Back closes it: the list stands at the address of the type', w.dialog() === null && w.h.hash() === '#elements/elements/roundtrip' );
	w.forward();
	check( 'Forward opens it once more', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Säge' );
	w.typed( '#elements/elements' );
	check( 'the address of the types leaves the elements of the type: the record goes, the types are shown', w.dialog() === null && w.types.classList.contains('admin-hidden') === false && w.list.classList.contains('admin-hidden') === true );
	w.forget();
	w.typed( '#elements/elements/roundtrip/@new' );
	check( 'the address of a new element, typed at the types, reads the list of the type and then opens the blank form', w.requests.at(-1).action === 'elements/list' && w.dialog() === null );
	w.load( ROWS() );
	check( '...which makes a new element: its title, no identifier, the main button says Create element', w.dialog() !== null && w.titleOf( w.dialog() ) === text('/_admin/elements/label/add') && w.subtitleOf( w.dialog() ) === '' && w.button( w.dialog(), '/_admin/elements/label/create' ) !== undefined );
}

{
	// an element the list does not hold, named by the address: the list is read once more before the box that says it is not there
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	w.typed( '#elements/elements/roundtrip/fresh' );
	check( 'an element the rows do not hold, named by the address, is looked for in the list once more: one request, the list - the element is not asked for', w.requests.length === 1 && w.requests[0].action === 'elements/list' && w.requests[0].payload.full === true );
	w.reply( 200, { columns : COLUMNS, elements : ROWS().concat( [ entry('fresh', { locales : { de_DE : { title : 'Frisch', summary : null, body : null } } }) ] ) } );
	check( '...an element made since the list was read opens from the list that came', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Frisch' && w.requests.every( r => r.action !== 'elements/get' ) );
	w.close( w.dialog() );
	w.forget();
	w.typed( '#elements/elements/roundtrip/nobody' );
	w.reply( 200, { columns : COLUMNS, elements : ROWS() } );
	check( 'one that the list that was read after the address does not hold either is said over the list, and the address is the type\'s', w.dialog() === null && byClass( w.list, 'nino-admin-notice' ).some( el => el.textContent === text('/_admin/elements/error/unknown') ) && w.requests.length === 1 && w.h.hash() === '#elements/elements/roundtrip' );
}

{
	const w = world().start( 'roundtrip', ROWS() );

	fire( w.row('saw'), 'click' );
	check( 'a click on the row opens the element, as the pencil does', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Säge' );
	w.close( w.dialog() );
	fire( w.row('plane'), 'keydown', { key : 'Enter', preventDefault : function() {} } );
	check( 'Enter on a row opens it', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Hobel' );
	const d = w.dialog();
	w.type( w.field( d, 'price' ), '6' );
	w.forget();
	w.h.dirty.shortcut( { key : 's', ctrlKey : true, preventDefault : function() {} } );
	check( 'Ctrl+S saves the record that is open, as its main button does', w.requests.length === 1 && w.requests[0].action === 'elements/save' && w.requests[0].payload.uri === 'plane' && w.requests[0].payload.fields.price === 6 );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/plane' }, fixture.stored.global, { price : 6 }, { title : 'Hobel' } ), nextUri : '' } );
	w.type( w.field( d, 'price' ), '7' );
	w.forget();
	fire( w.button( d, '/_admin/common/label/save-next' ), 'click' );
	check( 'Save and continue saves and goes on to the next element: the last one has none, and stays', w.requests.length === 1 && w.titleOf( d ) === 'Hobel' );
}

{
	// another type named by the address, with a record open: the record goes at once - it is not left standing over the list that is on its way
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	w.forget();
	w.typed( '#elements/elements/plain' );
	check( 'an address that names another type closes the record that is open before the list of that type is read, and asks for that list', w.dialog() === null && w.requests.length === 1 && w.requests[0].payload.type === 'plain' && d.open === false );
	w.load( [], [ 'name' ] );
	check( '...and the list of that type is shown at the address that was typed', w.list.classList.contains('admin-hidden') === false && w.h.hash() === '#elements/elements/plain' && w.panel._currentType === 'plain' );
	// unsaved input is asked about first, and Cancel keeps the record and the address it had
	const v = world().start( 'roundtrip', ROWS() );
	const e = v.openRow('hammer');
	v.type( v.field( e, 'title' ), 'Hammer 2' );
	v.forget();
	v.typed( '#elements/elements/plain' );
	check( 'a record with unsaved input asks first before another type is shown', v.asking() !== null && v.requests.length === 0 );
}

// --- the language of the workbench -----------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	const lang = code => { w.h.admin.workLocale.current = code; w.panel._followLocale( code ) };

	check( 'the panel follows the language of the workbench under the name of its entry of unsaved input, with the handler that draws it', typeof w.panel._followLocale === 'function' );
	w.forget();
	lang('en_US');
	check( 'a move of the language reads the list in it - the cells are of that language - and draws the open record once more: its legend and the badge saying which, the fields of that language', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && w.requests[0].payload.full === true
		&& tag( d, 'legend' )[1].textContent === said( '/_admin/elements/label/language', 'English (US)' ) && byClass( d, 'nino-admin-locale-badge' ).length === 1 );
	check( '...the fields of the language are the ones of that language, not the ones that were on screen; the ones every language shares are what they were', w.field( d, 'title' ).value === '' && w.field( d, 'summary' ).value === '' && w.field( d, 'price' ).value === '9' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	check( '...the name in the head is the title of that language, else the uri', w.titleOf( d ) === 'hammer' && w.subtitleOf( d ) === '/roundtrip/hammer' );

	w.type( w.field( d, 'stock' ), '6' );
	w.forget();
	w.save( d );
	check( 'in a language the element has no text in a field every language shares can be saved: the title that is required there is not asked for, nothing is sent of the language', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US'
		&& JSON.stringify( w.requests[0].payload.fields ) === JSON.stringify( fixture.edit.en_US ) && w.sentences( d ).length === 0 && Object.keys( fixture.same.en_US ).join() === Object.keys( fixture.edit.en_US ).join() );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 6 } ), nextUri : '' } );
	w.forget();
	w.save( d );
	check( '...and there is nothing to ask for in a language nobody typed into, even when nothing else was changed', w.requests.length === 0 && w.sentences( d ).length === 0 );
	w.type( w.field( d, 'summary' ), 'A good hammer.' );
	w.save( d );
	check( 'a text typed in that language makes it one that is written - and then its required fields are asked for', w.requests.length === 0 && w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), vocab('title') ) );
	w.type( w.field( d, 'title' ), 'Hammer' );
	w.save( d );
	check( '...and only that language is written: its fields that were changed, none of those every language shares', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && JSON.stringify( w.requests[0].payload.fields ) === JSON.stringify( { title : 'Hammer', summary : 'A good hammer.' } ) );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 6, title : 'Hammer', summary : 'A good hammer.', body : '' } ), nextUri : '' } );
	lang('de_DE');
	check( 'moving back shows what the server holds of the first language, not what was typed in the second', w.field( d, 'title' ).value === 'Hammer' && w.field( d, 'summary' ).value === fixture.stored.locales.de_DE.summary && w.titleOf( d ) === 'Hammer' );
	lang('en_US');
	check( '...and the second language shows what was saved there', w.field( d, 'title' ).value === 'Hammer' && w.field( d, 'summary' ).value === 'A good hammer.' );
	lang('de_DE');

	// a language the website does not serve is not one the record can show
	lang('fr_FR');
	check( 'a language the site does not serve is not drawn: the record keeps the one it has and says, by its badge, that it is not the workbench\'s', tag( d, 'legend' )[1].textContent === said( '/_admin/elements/label/language', 'Deutsch' ) && byClass( d, 'nino-admin-locale-badge' ).length === 1 );
	w.type( w.field( d, 'summary' ), 'Anders.' );
	w.forget();
	w.save( d );
	check( 'what is saved then is the language the record shows - never the one the workbench is on, which the record cannot show', w.requests.length === 1 && w.requests[0].payload.locale === 'de_DE' && w.requests[0].payload.fields.summary === 'Anders.' );
}

{
	// the language moves under the form of a new element, and under an element a search hides
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	w.type( w.field( d, '.uri' ), 'new-one' );
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	check( 'the form of a new element is drawn once more in the other language where the language moves, and says which', w.titleOf( d ) === text('/_admin/elements/label/add') && tag( d, 'legend' )[0].textContent === said( '/_admin/elements/label/language', 'English (US)' ) && byClass( d, 'nino-admin-locale-badge' ).length === 1 );
}

// --- what is wrong ------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');

	w.forget();
	w.type( w.field( d, 'title' ), '' );
	w.save( d );
	check( 'a required field that is empty holds the save back: nothing is sent, the sentence stands at the field and says its name, the line says that something is wrong, the focus goes to the field', w.requests.length === 0
		&& w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), vocab('title') ) && w.field( d, 'title' ).attributes['aria-invalid'] === 'true'
		&& w.lineOf( d ).textContent === text('/_admin/elements/error/fields') && w.lineOf( d ).dataset.state === 'error' && w.focused() === w.field( d, 'title' ) );
	w.type( w.field( d, 'title' ), 'Hammer' );
	check( 'what is typed into the field lets go of its sentence, the others stay', w.sentences( d ).length === 0 && w.field( d, 'title' ).attributes['aria-invalid'] === undefined );
	w.type( w.field( d, 'meta' ), '{ not json' );
	w.type( w.field( d, 'price' ), '' );
	w.save( d );
	check( 'a JSON text that is none and a number that is empty each say so at their own field, in the words of the guide: missing, or not valid with what is expected', w.requests.length === 0 && w.sentences( d ).length === 2
		&& w.sentences( d ).map( el => el.textContent ).join('|') === w.h.ui.format( text('/_admin/common/error/missing'), vocab('price') )+ '|'+ w.h.ui.format( text('/_admin/elements/error/invalid'), 'Meta', text('/_admin/elements/expect/json') ) && w.focused() === w.field( d, 'price' ) );
	w.type( w.field( d, 'meta' ), JSON.stringify( fixture.stored.global.meta ) );
	w.type( w.field( d, 'price' ), '9' );

	// The server refuses for a field: its sentence stands at that field, and the refusals of a callback too
	w.forget();
	w.type( w.field( d, 'stock' ), '5' );
	w.save( d );
	w.answer( 400, { error : 'refused', fields : [ { field : 'stock', error : 'Stock is below the minimum.', code : '' }, { field : 'nonexistent', error : 'x' } ] } );
	check( 'a refusal of the server that names a field of the record is said at that field with the focus on it, and the line says it too', w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === 'Stock is below the minimum.' && w.field( d, 'stock' ).attributes['aria-invalid'] === 'true' && w.focused() === w.field( d, 'stock' )
		&& w.lineOf( d ).dataset.state === 'error' );
	check( '...the controls are open once more, and nothing was said to be saved', w.toasts.length === 0 && w.field( d, 'title' ).disabled === false );
	w.forget();
	w.save( d );
	w.answer( 403, { error : 'not allowed', field : 'price', code : 'elements_fields_not_allowed', params : [ 'price' ] } );
	check( 'a refusal that names a field by its field is said at it as well', w.sentences( d ).length === 1 && w.field( d, 'price' ).attributes['aria-invalid'] === 'true' );
	check( '...and the sentence, at the field and in the line of the bar, names the field by its label as the form shows it, not by its key', w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/error/elements_fields_not_allowed'), vocab('price') ) && w.lineOf( d ).textContent.indexOf( vocab('price') ) !== -1 && w.lineOf( d ).textContent.indexOf( 'price' ) === -1 );
	for( const [ code, params, expected ] of [
		[ 'elements_wrong_type', [ 'price' ], vocab('price') ],
		[ 'elements_missing_key', [ 'price' ], vocab('price') ],
		[ 'elements_value_refused', [ 'price' ], vocab('price') ],
		[ 'elements_image_upload', [ 'price' ], vocab('price') ],
		[ 'elements_image_field', [ 'price' ], vocab('price') ],
		[ 'elements_fills_unavailable', [ 'price' ], vocab('price') ],
		// the fields a user may not change come as one text of keys; each key is a label, and the separator stays
		[ 'elements_fields_not_allowed', [ 'price, stock' ], vocab('price')+ ', Stock' ],
		// a key the model has no field for stays what it is, beside the label of one it has
		[ 'elements_fields_not_allowed', [ 'price, gone' ], vocab('price')+ ', gone' ],
		[ 'elements_missing_key', [ 'gone' ], 'gone' ],
		// a key that is a property of every object is no field of the model
		[ 'elements_missing_key', [ 'constructor' ], 'constructor' ]
	] ) {
		w.forget();
		w.save( d );
		w.answer( 400, { error : 'refused', code : code, params : params } );
		check( 'the sentence of '+ code+ ' with the parameter '+ JSON.stringify( params )+ ' in the line of the bar says '+ expected, w.lineOf( d ).textContent === w.h.ui.format( text('/_admin/error/'+ code), expected ) );
	}
	w.forget();
	w.save( d );
	w.answer( 400, { error : 'refused', code : 'types_referenced', params : [ 'price' ] } );
	check( 'a code that has no field in its parameter keeps the parameter as the server sent it', w.lineOf( d ).textContent === w.h.ui.format( text('/_admin/error/types_referenced'), 'price' ) );
	w.forget();
	w.save( d );
	w.answer( 500, null );
	check( 'a failure that names no field is said in the line of the bar alone', w.sentences( d ).length === 0 && w.lineOf( d ).dataset.state === 'error' && w.lineOf( d ).textContent.indexOf('500') !== -1 );
	w.forget();
	w.save( d );
	w.answer( 404, { error : 'Element \'/hammers/hammer\' does not exist.', code : 'elements_unknown' } );
	check( 'a refusal that carries a code of the kernel for no field is said in the line of the bar in the words of the workbench for that code, not in the English sentence', w.sentences( d ).length === 0 && w.lineOf( d ).dataset.state === 'error'
		&& w.lineOf( d ).textContent.indexOf( text('/_admin/error/elements_unknown') ) !== -1 && w.lineOf( d ).textContent.indexOf('/hammers/hammer') === -1 );
	check( '...and the record holds what was typed, unsaved, open', w.field( d, 'stock' ).value === '5' && w.h.dirty.isDirty( [ 'elements' ] ) === true && w.dialog() === d );
}

// --- a new element -------------------------------------------------------------------------------

const SAVED = ( uri, extra ) => ( { element : Object.assign( { '.uri' : '/roundtrip/'+ uri }, extra ), nextUri : '' } );

{
	const w = world().start( 'roundtrip', ROWS() );

	w.forget();
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	check( 'New element opens the form of a new element in the same dialog, at the address #elements/elements/<type>/@new - never one an element called new could have', w.h.hash() === '#elements/elements/roundtrip/@new' && w.moved.at(-1) === '["elements","roundtrip",{"word":"@new"}]' && w.requests.length === 0 );
	check( '...its head says New element and has no identifier, no steps and no place', w.titleOf( d ) === text('/_admin/elements/label/add') && w.subtitleOf( d ) === '' && w.countOf( d ) === '' );
	check( '...the title is the first field and the Element URI follows the fields of the language, both required, and the main button creates the element; there is no Delete, no Duplicate, no Save and continue', w.field( d, '.uri' ) !== undefined && w.field( d, '.uri' ).attributes['aria-required'] === 'true' && w.field( d, 'title' ).attributes['aria-required'] === 'true'
		&& w.order( d ).join() === 'title,summary,.uri,price,stock,active,featured,category,tags,meta,launch,starts,maker,related'
		&& tag( w.barOf( d ), 'button' ).filter( b => has( b, 'nino-admin-btn-primary' ) ).map( b => b.textContent ).join() === text('/_admin/elements/label/create')
		&& [ '/_admin/elements/label/delete', '/_admin/elements/label/duplicate', '/_admin/common/label/save-next' ].every( key => w.button( d, key ).hidden === true ) );
	check( '...and Create and add another stands beside it', w.button( d, '/_admin/elements/label/create-another' ) !== undefined && text('/_admin/elements/label/create-another') !== '' && moduleDe['/_admin/elements/label/create-another'] !== undefined );
	check( '...and the form of an input nobody made holds nothing unsaved', w.h.dirty.isDirty( [ 'elements' ] ) === false && w.field( d, 'price' ).value === '' );

	w.save( d );
	check( 'the title is the first thing a save asks for, the uri the second: the first sentence is the guide\'s sentence for the title and the focus is there', w.requests.length === 0 && w.sentences( d ).length === 3 && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), w.panel._fieldLabel('title') ) && w.focused() === w.field( d, 'title' )
		&& w.sentences( d )[1].textContent === w.h.ui.format( text('/_admin/common/error/missing'), text('/_admin/elements/label/uri') ) );
	w.type( w.field( d, 'title' ), 'Bohrer' );
	w.type( w.field( d, '.uri' ), '' );
	w.save( d );
	check( 'the uri is the first thing a save asks for where the title is filled, and what it says is the guide\'s sentence', w.requests.length === 0 && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), text('/_admin/elements/label/uri') ) && w.focused() === w.field( d, '.uri' ) );
	w.type( w.field( d, '.uri' ), 'Not A Slug' );
	w.save( d );
	check( 'a uri that is no slug is not valid', w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/elements/error/invalid'), text('/_admin/elements/label/uri'), text('/_admin/elements/expect/uri') ) );
	w.type( w.field( d, '.uri' ), 'hammer' );
	w.save( d );
	check( '...a uri the type already has is taken, a sentence of its own', w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/elements/error/taken'), text('/_admin/elements/label/uri') ) );
	w.type( w.field( d, '.uri' ), 'drill' );
	w.type( w.field( d, 'title' ), 'Bohrer' );
	w.type( w.field( d, 'price' ), '3' );
	w.forget();
	w.save( d );
	const sent = w.requests[0];
	check( 'a new element is inserted, with its uri, in the language on screen', w.requests.length === 1 && sent.payload.isNew === true && sent.payload.uri === 'drill' && sent.payload.locale === 'de_DE' && sent.payload.fields.title === 'Bohrer' );
	check( '...with no stamp: there is nothing the server held of an element that is not there', 'was' in sent.payload === false && 'force' in sent.payload === false );
	check( '...the fields cannot be typed into while it is on its way', tag( d, 'input' ).filter( el => el.type !== 'hidden' ).every( el => el.disabled === true ) );
	const entriesOfTheForm = w.h.index();
	w.answer( 200, SAVED( 'drill', { price : 3, title : 'Bohrer' } ) );

	check( '...and the form becomes the record of the element that exists: its name, its address, its place - drawn once more with Delete and the other buttons, no field for the uri', w.titleOf( d ) === 'Bohrer' && w.subtitleOf( d ) === '/roundtrip/drill' && w.h.hash() === '#elements/elements/roundtrip/drill' && w.field( d, '.uri' ) === undefined
		&& w.button( d, '/_admin/elements/label/delete' ) !== undefined && w.countOf( d ) === '4 of 4' && w.dialog() === d );
	check( '...and its uri is written over the address of the form: the history holds the entry it held, and no further one', w.h.index() === entriesOfTheForm );
	check( '...its row is in the list at once, and the elements are said to have been written', w.ids().join() === 'hammer,saw,plane,drill' && w.touches.join() === 'elements' && w.toasts.length > 0 );
	check( '...the row is read from the server once, for the cells and the buckets', w.requests.at(-1).action === 'elements/list' && w.requests.at(-1).payload.uri === 'drill' );
	w.answer( 200, { columns : COLUMNS, elements : [ entry('drill', { global : { price : 3 }, locales : { de_DE : { title : 'Bohrer', summary : null, body : null } } }) ] } );
	check( '...and the next save is the save of that element: an update, with the stamps of what was written', ( () => { w.type( w.field( d, 'stock' ), '7' ); w.forget(); w.save( d ); return w.requests[0].payload.isNew === false && w.requests[0].payload.uri === 'drill' && 'was' in w.requests[0].payload } )() );
}

{
	// Create and add another: the entry is made, the blank form takes its place, with no badge of a saving nobody did
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	w.type( w.field( d, '.uri' ), 'one' );
	w.type( w.field( d, 'title' ), 'Eins' );
	w.type( w.field( d, 'price' ), '1' );
	w.forget();
	fire( w.button( d, '/_admin/elements/label/create-another' ), 'click' );
	check( 'Create and add another sends the same save as Create', w.requests.length === 1 && w.requests[0].payload.isNew === true && w.requests[0].payload.uri === 'one' );
	w.answer( 200, SAVED( 'one', { price : 1, title : 'Eins' } ) );
	check( '...and opens the blank form of the next element in the same dialog: the address stays @new, the fields are empty, the focus is in the first field and the history got nothing', w.dialog() === d && w.h.hash() === '#elements/elements/roundtrip/@new' && w.field( d, '.uri' ).value === '' && w.field( d, 'title' ).value === ''
		&& w.titleOf( d ) === text('/_admin/elements/label/add') && w.focused() === w.field( d, 'title' ) && w.moved.length === 0 );
	check( '...the element that was made is in the list, and the blank form says nothing of a saving that nobody did', w.ids().indexOf('one') !== -1 && w.stateOf( d ).textContent === '' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	w.close( d );
	check( '...the cross closes it, to the address of the type', w.dialog() === null && w.h.hash() === '#elements/elements/roundtrip' );
}

// --- the uri of a new element follows its title ------------------------------------------------------

{
	// the rule of the address a title makes: what it makes is empty, or the uri the server and the form accept
	const slug = title => world().panel._uriFromTitle( title );
	const URI = /^[A-Za-z0-9][A-Za-z0-9_-]*$/;

	check( 'a title makes its address: lower case, a hyphen for what is not a letter or digit', slug('Weinlese 2026') === 'weinlese-2026' && slug('Café & Bühne') === 'cafe-buehne' );
	check( '...ä ö ü ß are ae oe ue ss, in capitals and as ẞ too, composed or taken apart', slug('Grüße aus Köln!') === 'gruesse-aus-koeln' && slug('ÄÖÜ äöü') === 'aeoeue-aeoeue' && slug('ẞ') === 'ss' && slug('März') === 'maerz' && slug('Résumé') === 'resume' );
	check( '...a run of what is not a letter or digit is one hyphen, and there is none at either end', slug('--a--') === 'a' && slug('a_b') === 'a-b' && slug('  a   b  ') === 'a-b' && slug('(a)') === 'a' );
	check( '...what has no letter or digit makes nothing', [ '', '   ', '😀', '!?.,', 'مرحبا بالعالم', null, undefined ].every( title => slug( title ) === '' ) );
	check( '...a digit may come first', slug('1. Erster') === '1-erster' );
	check( '...a long title is cut at its last hyphen within 80 characters, not in the middle of a word', slug('Große Weinlese im Herbst 2026 mit anschließender Verkostung im alten Gewölbekeller des Weinguts') === 'grosse-weinlese-im-herbst-2026-mit-anschliessender-verkostung-im-alten' );
	check( '...and a word that ends at the 80th character stays whole: the hyphen behind it is the 81st', slug('Einladung zur großen Weinlese mit anschließender Verkostung im Gewölbekeller1 des Weinguts') === 'einladung-zur-grossen-weinlese-mit-anschliessender-verkostung-im-gewoelbekeller1' );
	check( '...it is cut at the last hyphen within 80 characters, or at 80 where there is none, and ends in none', slug('x'.repeat( 300 ) ) === 'x'.repeat( 80 ) && slug('wort '.repeat( 60 ) ) === Array( 16 ).fill('wort').join('-') && slug( 'x'.repeat( 79 )+ ' y' ) === 'x'.repeat( 79 ) && slug( 'x'.repeat( 80 )+ ' y' ) === 'x'.repeat( 80 ) );
	check( '...whatever a title is, what comes of it is empty or a uri of the form, of at most 80 characters, that does not begin or end with a hyphen',
		[ 'ÄÖÜ', 'äöüß', 'ẞ', '😀😀😀', '😀 a 😀', '...', 'x'.repeat( 300 ), 'wort '.repeat( 60 ), 'ab-'.repeat( 100 ), 'a '+ 'b'.repeat( 90 ), '1 2 3', 'مرحبا', 'a مرحبا b', '   ', '', '--a--', 'a_b', '_a_', 'Ça va ?', 'İstanbul', 'ǅ', '\u0000a‮b' ]
			.every( title => { const out = slug( title ); return out === '' || ( URI.test( out ) === true && out.length <= 80 && out[0] !== '-' && out.at( -1 ) !== '-' ) } ) );
}

{
	// a new element of a type with a title for each language: the box of the language comes first, the title is the first field and the focus is in it
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	const uri = w.field( d, '.uri' );
	const title = w.field( d, 'title' );

	check( 'the form starts with the box of the language, then the box of all languages: the title is the first field, the uri follows the fields of the language, and the focus is in the title', tag( d, 'fieldset' ).map( el => el.id ).join() === 'elements-form-locale,elements-form-global'
		&& w.order( d )[0] === 'title' && w.focused() === title );
	check( '...and what holds a save back is listed in the order of the screen: the title, the uri, then the fields of all languages', w.panel._validate().map( problem => problem.key ).join() === 'title,.uri,price' );
	w.type( title, 'Weinlese 2026' );
	check( '...what is typed in the title is written as the uri', uri.value === 'weinlese-2026' );
	w.type( title, 'Grüße aus Köln!' );
	check( '...with every input, as far as the title goes', uri.value === 'gruesse-aus-koeln' );
	check( '...the uri written by the title is no input of a person: the form holds what was typed and nothing else is unsaved', w.h.dirty.isDirty( [ 'elements' ] ) === true );
	w.type( uri, 'my-own' );
	w.type( title, 'Weinlese 2027' );
	check( 'a uri a person typed in is what it is: the title writes no more', uri.value === 'my-own' );
	w.type( uri, '' );
	check( '...and a uri that was emptied is untouched: it is the title that writes it, at the next input', uri.value === '' );
	w.type( title, 'Weinlese 2028' );
	check( '...so the next input into the title writes it', uri.value === 'weinlese-2028' );
	w.type( title, '!!!' );
	check( '...a title that makes no address leaves the uri empty', uri.value === '' );

	// what the save held back at the uri is gone with the uri the title writes, as with a uri that is typed
	w.type( title, '' );
	w.save( d );
	check( 'a save of the empty form says what is missing in the order of the screen: title, uri, price - the title is first and has the focus', w.sentences( d ).length === 3 && w.focused() === title
		&& w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), w.panel._fieldLabel('title') ) && w.sentences( d )[1].textContent === w.h.ui.format( text('/_admin/common/error/missing'), text('/_admin/elements/label/uri') ) );
	w.type( title, 'Hobel' );
	check( 'the title that writes the uri takes the sentence of the uri away with its own, and the others stay', uri.value === 'hobel' && w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), w.panel._fieldLabel('price') ) && uri.attributes['aria-invalid'] !== 'true' );

	// the uri a title makes that the type has already: the save says so, nothing is numbered
	w.type( title, 'Hammer' );
	w.type( w.field( d, 'price' ), '3' );
	w.forget();
	w.save( d );
	check( 'a uri the title wrote that is taken is said by the save as for any uri, and nothing is sent', uri.value === 'hammer' && w.requests.length === 0 && w.sentences( d ).length === 1
		&& w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/elements/error/taken'), text('/_admin/elements/label/uri') ) && w.focused() === uri );
	w.type( title, 'Hammer 2' );
	w.forget();
	w.save( d );
	check( '...and the uri the title wrote is the one that is sent', w.requests.length === 1 && w.requests[0].payload.uri === 'hammer-2' && w.requests[0].payload.fields.title === 'Hammer 2' );
}

{
	// a title typed and taken away is no input: nothing to ask about, the uri empty
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	check( 'a form that was opened and not typed into holds nothing unsaved', w.h.dirty.isDirty( [ 'elements' ] ) === false );
	w.type( w.field( d, 'title' ), 'Ab' );
	check( 'a title typed makes the form unsaved', w.h.dirty.isDirty( [ 'elements' ] ) === true );
	w.type( w.field( d, 'title' ), '' );
	check( '...and taken away it is not, and the uri is empty with it', w.field( d, '.uri' ).value === '' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	w.close( d );
	check( '...and the cross closes it without a question', w.asking() === null && w.dialog() === null );
}

{
	// a form that is drawn once more starts untouched: another language, the next element, a copy
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	let d = w.dialog();

	w.type( w.field( d, '.uri' ), 'by-hand' );
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	w.type( w.field( d, 'title' ), 'Second language' );
	check( 'a form drawn once more in another language writes its uri from the title, though the uri of the form before was typed', w.field( d, '.uri' ).value === 'second-language' );

	w.type( w.field( d, '.uri' ), 'by-hand-two' );
	w.type( w.field( d, 'price' ), '1' );
	fire( w.button( d, '/_admin/elements/label/create-another' ), 'click' );
	w.answer( 200, SAVED( 'by-hand-two', { price : 1 } ) );
	d = w.dialog();
	check( '...and so does the blank form of Create and add another: the focus is in the title, the uri is empty', w.focused() === w.field( d, 'title' ) && w.field( d, '.uri' ).value === '' );
	w.type( w.field( d, 'title' ), 'Next one' );
	check( '...and writes the uri from the title', w.field( d, '.uri' ).value === 'next-one' );
}

{
	// a copy: the title is full, the uri empty, and it is the first input into the title that writes the uri
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');

	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	check( 'the form of a copy has the title of the original and no uri, and the focus is in the title, the first field', w.field( d, 'title' ).value === 'Hammer' && w.field( d, '.uri' ).value === '' && w.focused() === w.field( d, 'title' ) );
	w.type( w.field( d, 'title' ), 'Hammer copy' );
	check( '...the first input into the title writes the uri', w.field( d, '.uri' ).value === 'hammer-copy' );
}

{
	// a type with a title of all languages: in its one box the title is first, then the uri
	const w = world().start( 'social', [], [ 'title' ] );
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	check( 'where the title is a field of all languages the box is the same and the title is its first field, the uri the second, and the focus is in the title', tag( d, 'fieldset' ).map( el => el.id ).join() === 'elements-form-global'
		&& w.order( d ).join() === 'title,.uri,icon,link' && w.focused() === w.field( d, 'title' ) );
	w.save( d );
	check( '...what holds a save back is listed in the order of the screen: the title, then the uri', w.panel._validate().map( problem => problem.key ).join() === 'title,.uri' );
	check( '...a save of the empty form names the title first and focuses it', w.sentences( d ).length === 2 && w.focused() === w.field( d, 'title' ) && w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), w.panel._fieldLabel('title') ) );
	w.type( w.field( d, 'title' ), 'Mastodon & Co' );
	check( '...and the title writes the uri, and takes its sentence away', w.field( d, '.uri' ).value === 'mastodon-co' && w.sentences( d ).length === 0 );
	w.type( w.field( d, '.uri' ), 'masto' );
	w.type( w.field( d, 'title' ), 'Mastodon' );
	check( '...until the uri is typed in', w.field( d, '.uri' ).value === 'masto' );
}

{
	// a type that numbers its elements has the title first already and a uri that is shut: the title writes nothing
	const w = world().start( 'ledger', [], [ 'title' ] );
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	const uri = findAll( d, el => el.id === 'elements-form-uri' )[0];

	check( 'a type that numbers its elements and has a title shows its number, shut, before the title, and the focus is in the title', uri.disabled === true && uri.placeholder === '/ledger/00009' && w.focused() === w.field( d, 'title' )
		&& findAll( d, el => el.id === 'elements-form-uri' || el.dataset.field === 'title' ).map( el => el.id === 'elements-form-uri' ? 'uri' : 'title' ).join() === 'uri,title' && w.field( d, '.uri' ) === undefined );
	w.type( w.field( d, 'title' ), 'Weinlese 2026' );
	check( '...what is typed in the title is no uri: the shut field stays empty and sends nothing', uri.value === '' && uri.disabled === true && w.panel._titleFirst() === false );
	check( '...its picture waits for the first save as it does for every new element', byClass( d, 'nino-admin-field-note' ).some( el => el.textContent === text('/_admin/elements/note/image-savefirst') ) && byClass( d, 'nino-admin-btn-secondary' ).some( el => el.disabled === true ) );
	w.forget();
	w.save( d );
	check( '...and the insert asks the server for the number', w.requests[0].payload.uri === '' && w.requests[0].payload.fields.title === 'Weinlese 2026' );
}

{
	// an element that exists keeps its uri whatever its title says
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');

	w.type( w.field( d, 'title' ), 'Ganz anderer Titel' );
	check( 'the title of an element that exists is no uri: the uri of the record is the one it has', findAll( d, el => el.id === 'elements-form-uri' )[0].value === 'hammer' && w.field( d, '.uri' ) === undefined );
	w.forget();
	w.save( d );
	check( '...and the save is the update of that uri', w.requests[0].payload.isNew === false && w.requests[0].payload.uri === 'hammer' && w.requests[0].payload.fields.title === 'Ganz anderer Titel' );
}

{
	// what holds a save back in a language field comes before the uri, as it stands before it on screen
	const w = world().start( 'article', [], [ 'title' ] );
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	w.type( w.field( d, 'title' ), 'Weinlese' );
	w.type( w.field( d, '.uri' ), '' );
	check( 'the uri stands after the fields of the language, and a field of the language that is empty is listed before the uri that is empty', w.order( d ).join() === 'title,lead,.uri'
		&& w.panel._validate().map( problem => problem.key ).join() === 'lead,.uri' );
	w.save( d );
	check( '...and the first sentence on screen is the one of that field, the focus is there', w.sentences( d )[0].textContent === w.h.ui.format( text('/_admin/common/error/missing'), w.panel._fieldLabel('lead') ) && w.focused() === w.field( d, 'lead' ) );
}

{
	// a title that is markup, or a choice, is no title to make a uri of: such a type is a type without a title
	const markup = world().start( 'markup', [], [ 'note' ] );
	fire( markup.newButton(), 'click' );
	const m = markup.dialog();
	check( 'a type whose title is markup starts with its uri, as a type without a title does, and its uri is not written', markup.panel._titleFirst() === false && markup.order( m )[0] === '.uri' && markup.focused() === markup.field( m, '.uri' ) && markup.field( m, '.uri' ).value === '' );

	const choice = world().start( 'choice', [], [ 'note' ] );
	fire( choice.newButton(), 'click' );
	const c = choice.dialog();
	check( 'a type whose title is a choice starts with its uri', choice.panel._titleFirst() === false && choice.order( c )[0] === '.uri' && choice.focused() === choice.field( c, '.uri' ) );
	choice.type( choice.field( c, 'title' ), 'second' );
	check( '...and what is chosen is no uri', choice.field( c, '.uri' ).value === '' );
}

{
	// a type that has no title is as it was: the uri first, the focus in it, nothing writes it
	const w = world().start( 'place', [], [ 'name' ] );
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	check( 'a type with no title has the uri as its first field, in the first box, and the focus is in it', tag( d, 'fieldset' ).map( el => el.id ).join() === 'elements-form-global' && w.order( d ).join() === '.uri,name,note' && w.focused() === w.field( d, '.uri' ) && w.field( d, 'title' ) === undefined );
	w.type( w.field( d, 'name' ), 'Town hall' );
	check( '...and what is typed in its name writes nothing', w.field( d, '.uri' ).value === '' );
	w.save( d );
	check( '...what holds a save back is listed with the uri first', w.panel._validate().map( problem => problem.key ).join() === '.uri' );
	check( '...a save of the form names the uri first and focuses it', w.sentences( d ).length === 1 && w.focused() === w.field( d, '.uri' ) );
}

{
	// a type that numbers its elements shows the number, shut, and has no uri to ask for; one nobody may add to has no New element
	const blocked = world().start( 'plain', [], [ 'name' ] );
	check( 'an account that may not add elements has no New element button, and an empty type says so in a box with one sentence', blocked.bar() === undefined && byClass( blocked.list, 'nino-admin-empty' )[0].textContent === text('/_admin/elements/none') );

	// The address of a new element, for an account that may not add one: no form - the answer is the one for an element that does not exist
	blocked.forget();
	blocked.typed( '#elements/elements/plain/@new' );
	check( 'the address of a new element opens no form for an account that may not add one: the sentence of an element that is not there stands over the list, the address is the type\'s and the focus is in the search', blocked.dialog() === null && blocked.requests.length === 0
		&& byClass( blocked.list, 'nino-admin-notice' ).some( el => el.textContent === text('/_admin/elements/error/unknown') ) && blocked.h.hash() === '#elements/elements/plain' && blocked.focused() === blocked.search() );
	check( '...nor does the panel think it is making an element: it holds no form and the address it writes is the type\'s', blocked.panel._isNew === false && blocked.panel._parts().join() === 'plain' );
	blocked.back();
	blocked.step( '#elements/elements/plain/@new' );
	check( '...and so does a step to it through the history', blocked.dialog() === null && blocked.h.hash() === '#elements/elements/plain' );

	// The same type for an account that may add
	const w = world();
	w.panel.init();
	w.answer( 200, { types : TYPES.map( one => one.type === 'plain' ? Object.assign( {}, one, { rights : { insert : true, delete : false, update : {} } } ) : one ), locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.forget();
	w.openType('plain');
	w.load( [], [ 'name' ] );
	w.typed( '#elements/elements/plain/@new' );
	const d = w.dialog();
	check( 'a type that numbers its elements shows the number the next one gets, shut, and sends no uri', d !== null && w.field( d, '.uri' ) === undefined && findAll( d, el => el.id === 'elements-form-uri' )[0].placeholder === '/plain/00007' && findAll( d, el => el.id === 'elements-form-uri' )[0].disabled === true );
	w.type( w.field( d, 'name' ), 'Seven' );
	w.forget();
	w.save( d );
	check( '...the insert carries an empty uri, which asks the server for the next number', w.requests[0].payload.uri === '' && w.requests[0].payload.isNew === true );
	w.answer( 200, { element : { '.uri' : '/plain/00007', name : 'Seven' }, nextUri : '00008' } );
	check( '...the element is the one the server numbered, its address and its row say so, and the next promise moves on', w.h.hash() === '#elements/elements/plain/00007' && w.ids().join() === '00007' && w.panel._numbered.plain === '00008' );
}

// --- the copy ---------------------------------------------------------------------------------------

const TWO = () => [ entry('hammer', { locales : { de_DE : fixture.stored.locales.de_DE, en_US : { title : 'Hammer', summary : 'A good hammer.', body : '' } } }), entry('saw', { locales : { de_DE : { title : 'Säge', summary : null, body : null } } }) ];

{
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');

	w.forget();
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	check( 'Duplicate is a new form that carries the values, with no uri of its own, at the address of a new element', w.dialog() === d && w.field( d, '.uri' ) !== undefined && w.field( d, '.uri' ).value === '' && w.field( d, 'title' ).value === 'Hammer' && w.h.hash() === '#elements/elements/roundtrip/@new' && w.requests.length === 0 );
	w.h.runTimers();
	check( '...it counts as unsaved input, and the line says that it is a copy', w.h.dirty.isDirty( [ 'elements' ] ) === true && w.lineOf( d ).textContent === text('/_admin/elements/msg/duplicated') );
	check( '...the images of the original do not come along, nor does the raw storage', byClass( d, 'nino-admin-accordion' ).length === 0 );
	w.type( w.field( d, '.uri' ), 'hammer-copy' );
	w.forget();
	w.save( d );
	check( 'the copy is the one thing that writes more than the language on screen: every language the original has, the first in an insert and the others after it', w.requests.length === 1 && w.requests[0].payload.isNew === true && w.requests[0].payload.locale === 'de_DE' );
	w.answer( 200, SAVED( 'hammer-copy', Object.assign( {}, fixture.stored.global, fixture.stored.locales.de_DE ) ) );
	check( '...the second language is an update of the element that exists by then, with the fields of that language only', w.requests.length === 2 && w.requests[1].payload.isNew === false && w.requests[1].payload.locale === 'en_US' && w.requests[1].payload.uri === 'hammer-copy'
		&& JSON.stringify( Object.keys( w.requests[1].payload.fields ).sort() ) === JSON.stringify( [ 'body', 'summary', 'title' ] ) );
	check( '...the copy and the languages written after it send no stamp, as every insert', 'was' in w.requests[0].payload === false && 'was' in w.requests[1].payload === false );
	w.answer( 200, SAVED( 'hammer-copy', Object.assign( {}, fixture.stored.global, { title : 'Hammer' } ) ) );
	check( '...and then the person stays in the record of the new element, which is no copy', w.dialog() === d && w.subtitleOf( d ) === '/roundtrip/hammer-copy' && w.panel._copy === false && w.ids().indexOf('hammer-copy') !== -1 );
	check( '...and the language that was written after the first is what the new element holds', w.panel._find('hammer-copy')['.element'].locales.en_US.title === 'Hammer' );
}

{
	// a copy asked for by a row of the list, and one asked for twice: the second form is a blank one
	const w = world().start( 'roundtrip', TWO() );

	fire( w.buttons('saw')[1], 'click', { currentTarget : w.buttons('saw')[1] } );
	const d = w.dialog();
	check( 'the button of a row makes a copy of that element, in a new form', d !== null && w.field( d, 'title' ).value === 'Säge' && w.field( d, '.uri' ).value === '' && w.titleOf( d ) === text('/_admin/elements/label/add') );
	w.close( d );
	if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
	fire( w.newButton(), 'click' );
	check( 'a New element after it is a blank form: the copy is made only for the move that asked for it', w.dialog() !== null && w.field( w.dialog(), 'title' ).value === '' );
}

{
	// a copy of an element whose record has unsaved input asks first: saved, the copy carries it, thrown away it is of the element as stored
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');
	w.type( w.field( d, 'title' ), 'Hammer 3' );
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	check( 'Duplicate asks about unsaved input first', w.asking() !== null && w.field( d, 'title' ) !== undefined && w.field( d, '.uri' ) === undefined );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...Cancel leaves the record as it is, and a New element after the record is closed is not the copy', w.field( d, 'title' ).value === 'Hammer 3' && w.field( d, '.uri' ) === undefined );
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.answerAsk('/_admin/common/label/discard');
	check( '...Discard throws the typed text away: the copy is of the element as it is stored', w.field( d, '.uri' ) !== undefined && w.field( d, 'title' ).value === 'Hammer' );
}

{
	// a copy whose second language is refused: the element was made, the language that was refused is owed to it
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');
	const REFUSED = { error : 'the title is taken', code : 'apitype_taken', field : 'title', fields : [ { field : 'title', error : 'the title is taken', code : 'apitype_taken' } ] };
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.type( w.field( d, '.uri' ), 'half' );
	w.forget();
	w.save( d );
	w.answer( 200, SAVED( 'half', Object.assign( {}, fixture.stored.global, fixture.stored.locales.de_DE ) ) );
	w.answer( 400, REFUSED );
	const owed = () => w.panel._find('half')['.owed'];
	check( 'a copy whose later language is refused has made the element: its row is in the list, and the record is the record of it, at its address', w.ids().indexOf('half') !== -1 && w.subtitleOf( d ) === '/roundtrip/half' && w.h.hash() === '#elements/elements/roundtrip/half' && w.field( d, '.uri' ) === undefined );
	check( '...the line names the language that was refused and says its sentence', w.lineOf( d ).dataset.state === 'error' && w.lineOf( d ).textContent.indexOf('English (US)') !== -1 && w.lineOf( d ).textContent.indexOf('the title is taken') !== -1 );
	check( '...no field is marked: the refused language is not the one on screen, and the one on screen was saved', w.sentences( d ).length === 0 && w.field( d, 'title' ).attributes['aria-invalid'] === undefined );
	check( '...the record keeps the values of the language that was not written, as unsaved input - the server holds nothing of it', owed()?.en_US?.title === 'Hammer' && owed()?.en_US?.summary === 'A good hammer.' && w.panel._find('half')['.element'].locales?.en_US === undefined && w.h.dirty.isDirty( [ 'elements' ] ) === true );
	w.forget();
	w.h.dirty.shortcut( { key : 's', ctrlKey : true, preventDefault : function() {} } );
	check( 'the next Save sends the language that is owed - an update of the element that was made, the kept fields - and does not say saved before it is written', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && w.requests[0].payload.isNew === false && w.requests[0].payload.uri === 'half'
		&& w.requests[0].payload.fields.title === 'Hammer' && w.toasts.length === 0 );
	w.answer( 400, REFUSED );
	check( '...refused once more it is still owed, and the line says so', w.lineOf( d ).textContent.indexOf('English (US)') !== -1 && owed()?.en_US !== undefined && w.h.dirty.isDirty( [ 'elements' ] ) === true );

	// a switch of the working language asks about what is unsaved, as the shell does for any input: Cancel keeps everything
	w.h.admin.workLocale.locales = [ { locale : 'de_DE', active : true }, { locale : 'en_US', active : true } ];
	w.h.admin.workLocale.choose('en_US');
	check( 'a switch of the working language asks about what is owed, as it asks about any unsaved input - Cancel keeps it', w.asking() !== null );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...the record stays in its language with the owed values kept', w.h.admin.workLocale.current === 'de_DE' && owed()?.en_US !== undefined );

	// the owed language is on screen: its kept values are in the form (the record is drawn once more where nothing asks - as after Reload)
	const entry = w.h.dirty.entry('elements');
	const asked = entry.isDirty;
	entry.isDirty = () => false;
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	entry.isDirty = asked;
	w.h.runTimers();
	check( 'the owed language on screen shows its kept values in the form, as unsaved input', w.field( d, 'title' ).value === 'Hammer' && w.field( d, 'summary' ).value === 'A good hammer.' && w.h.dirty.isDirty( [ 'elements' ] ) === true );
	w.forget();
	w.save( d );
	check( '...and a Save there writes them, with no stamp to compare: the server holds nothing', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && w.requests[0].payload.fields.title === 'Hammer' && w.requests[0].payload.was.title === null );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/half' }, fixture.stored.global, { title : 'Hammer', summary : 'A good hammer.', body : '' } ), nextUri : '' } );
	check( '...and once every language is written it says saved, nothing is owed and nothing is unsaved', w.toasts.indexOf( text('/_admin/common/msg/saved') ) !== -1 && owed() === undefined && w.h.dirty.isDirty( [ 'elements' ] ) === false && w.panel._find('half')['.element'].locales.en_US.title === 'Hammer' );
	w.h.admin.workLocale.current = 'de_DE';
	w.panel._followLocale('de_DE');
	check( 'the next save of the element is an update that owes nothing', ( () => { w.type( w.field( d, 'stock' ), '3' ); w.forget(); w.save( d ); return w.requests.length === 1 && w.requests[0].payload.isNew === false && w.requests[0].payload.uri === 'half' } )() );
}

{
	// Discard lets the owed language go
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.type( w.field( d, '.uri' ), 'half' );
	w.save( d );
	w.answer( 200, SAVED( 'half', Object.assign( {}, fixture.stored.global, fixture.stored.locales.de_DE ) ) );
	w.answer( 400, { error : 'refused', code : 'x' } );
	check( 'a refused later language is owed', w.panel._find('half')['.owed'] !== undefined );
	w.close( d );
	check( 'closing the record asks about what is unsaved', w.asking() !== null );
	w.answerAsk('/_admin/common/label/discard');
	check( '...a Discard lets the owed language go: it is not the element\'s any more', w.panel._find('half')['.owed'] === undefined && w.dialog() === null );
	w.openRow('half');
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	check( '...the element reopened has nothing in that language', w.field( w.dialog(), 'title' ).value === '' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
}

{
	// the field of the language on screen that was itself refused is marked, as ever
	const w = world().start( 'roundtrip', TWO() );
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	w.reply( 200, { columns : COLUMNS, elements : TWO() } );
	const d = w.openRow('hammer');
	w.type( w.field( d, 'stock' ), '3' );
	w.forget();
	w.save( d );
	w.answer( 400, { error : 'refused', fields : [ { field : 'stock', error : 'Stock is below the minimum.', code : '' } ] } );
	check( 'a field of the language on screen that the server refused is marked at it', w.sentences( d ).length === 1 && w.field( d, 'stock' ).attributes['aria-invalid'] === 'true' );
}

// --- a record that is gone leaves no rich text editor behind ---------------------------------------------------------

{
	// The editor of a rich text field listens on the document: every way out of the record takes it down, not the next record that is drawn
	const live = w => w.editors.filter( editor => editor.destroyed === false ).length;
	const ways = {
		'the cross' : w => w.close( w.dialog() ),
		'Back' : w => w.back(),
		'an address of the type' : w => w.typed( '#elements/elements/roundtrip' ),
		'an address of the types' : w => w.typed( '#elements/elements' ),
		'an address of another panel' : w => { w.h.box.location.hash = '#logs'; w.h.hashchange() },
		'a deletion' : w => { fire( w.button( w.dialog(), '/_admin/elements/label/delete' ), 'click' ); w.answerAsk('/_admin/elements/confirm/delete-title'); w.answer( 200, {} ); if( w.dialog() !== null ) w.back() },
	};

	Object.keys( ways ).forEach( name => {
		const w = world().start( 'roundtrip', TWO() );
		w.openRow('hammer');
		const opened = live( w );

		ways[name]( w );
		check( 'the editor of a record is taken down when the record goes by '+ name, opened === 1 && w.dialog() === null && live( w ) === 0 );
	} );

	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');

	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	check( 'a step to the next element draws one editor and takes the one of the element before it down', live( w ) === 1 && w.editors.length === 2 && w.editors[0].destroyed === true );
	w.close( d );
	const reopened = w.openRow('saw');
	check( 'a record opened after one that was closed has an editor of its own, which is live', live( w ) === 1 && w.editors.length === 3 && w.editors[2].destroyed === false && w.editors[2].mount !== w.editors[0].mount );
	w.close( reopened );
}

// --- an element that an account may not add -----------------------------------------------------------------

{
	const LOCKED = { title : { type : 'string', locale : true }, price : { type : 'double' } };
	const types = [ { type : 'locked', title : 'Locked', count : 1, model : LOCKED, rights : { insert : false, delete : false, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ];
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('locked');
	w.reply( 200, { columns : [ 'title' ], elements : [ { uri : 'x', label : 'X', values : { title : 'X' }, from : {}, global : { price : 4 }, locales : { de_DE : { title : 'X' } }, raw : {}, images : { global : {}, locales : {} } } ] } );
	const d = w.openRow('x');

	w.forget();
	w.typed( '#elements/elements/locked/@new' );
	check( 'the address of a new element, with a record open, shows no form to an account that may not add: the record stays as it was, at its own address, and says nothing', w.dialog() === d && w.titleOf( d ) === 'X' && w.h.hash() === '#elements/elements/locked/x' && w.requests.length === 0 && w.panel._isNew === false
		&& byClass( w.list, 'nino-admin-notice' ).length === 0 && w.within( d, w.focused() ) );
	w.close( d );
	w.typed( '#elements/elements/locked/nobody' );
	w.reply( 200, { columns : [ 'title' ], elements : [] } );
	check( '...it is the sentence that an element which does not exist gets, over the list', w.dialog() === null && byClass( w.list, 'nino-admin-notice' ).some( el => el.textContent === text('/_admin/elements/error/unknown') ) );
}

// --- delete ----------------------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');

	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	const q = w.asking();
	check( 'Delete asks first, in the destructive weight, on the record, and names the element in its question and the words of the action in the title and the answer', q !== null && w.requests.length === 0 && q.attributes['data-level'] === undefined
		&& byClass( q, 'nino-admin-dialog-title' )[0].textContent === text('/_admin/elements/confirm/delete-title') && words( q ).indexOf('/hammer') !== -1 && tag( q, 'button' ).some( b => b.textContent === text('/_admin/elements/confirm/delete-title') && has( b, 'nino-admin-btn-danger' ) ) );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...a No sends nothing, the record stays', w.requests.length === 0 && w.dialog() === d );
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	const sent = w.requests[0];
	check( 'a yes sends the deletion of the element that is open, with what the server held of it when it was read - the global values and those of every language, and nothing else', w.requests.length === 1 && sent.action === 'elements/delete' && sent.payload.uri === 'hammer' && sent.payload.type === 'roundtrip'
		&& JSON.stringify( sent.payload.was ) === JSON.stringify( { global : fixture.stored.global, locales : TWO()[0].locales } ) );
	const asked = w.h.went.length;
	w.answer( 200, {} );
	if( w.h.went.length > asked && w.dialog() === null ) w.back();
	check( '...and a toast says that it is gone, the record is closed, the row is out of the list, the address is the type\'s and the types are told', w.toasts.join().indexOf( text('/_admin/elements/msg/deleted') ) !== -1 && w.dialog() === null && w.ids().join() === 'saw' && w.h.hash() === '#elements/elements/roundtrip' && w.touches.join() === 'elements' );
	check( '...the list is not read once more for it', w.requests.length === 1 );
}

{
	// the delete button of a row
	const w = world().start( 'roundtrip', TWO() );
	w.forget();
	fire( w.buttons('hammer')[2], 'click', { currentTarget : w.buttons('hammer')[2] } );
	check( 'the red button of a row asks, in the destructive weight, and sends nothing before the answer', w.asking() !== null && w.requests.length === 0 );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( '...a yes deletes that element: the row is gone, a toast says it, the focus goes to the row that took its place', w.requests[0].action === 'elements/delete' && ( w.answer( 200, {} ), w.ids().join() === 'saw' ) && w.toasts.indexOf( text('/_admin/elements/msg/deleted') ) !== -1 );
	fire( w.buttons('saw')[2], 'click', { currentTarget : w.buttons('saw')[2] } );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 500, null );
	check( 'a deletion that failed is said over the list, and the row stays', w.ids().join() === 'saw' && byClass( w.list, 'nino-admin-notice' ).length === 1 );
}

// --- a veto says what the server said ------------------------------------------------------------------------------

{
	// A refused create: the sentence of a callback stands in the line of the bar as it is; the kernel's own notice and a veto
	// that said nothing are the fixed text of the code
	const refused = ( status, body ) => {
		const w = world().start( 'roundtrip', TWO() );
		fire( w.newButton(), 'click' );
		const d = w.dialog();
		w.type( w.field( d, '.uri' ), '3d-druck' );
		w.type( w.field( d, 'title' ), '3D-Druck' );
		w.type( w.field( d, 'price' ), '1' );
		w.forget();
		w.save( d );
		w.answer( status, body );
		return w.lineOf( d );
	};
	const sentence = 'Der Schlüssel 3d-druck ist ungültig.';
	check( 'a create that a callback vetoed with a sentence says that sentence in the line of the bar, with no status before it', refused( 400, { error : sentence, code : 'elements_vetoed', params : [] } ).textContent === sentence
		&& refused( 400, { error : sentence, code : 'elements_vetoed', params : [] } ).dataset.state === 'error' );
	check( '...a veto that is the kernel\'s own notice says the fixed text of the code', [ 'save failed', 'Callback \'/probe/guard\' returns an error.', 'Element \'/roundtrip/x\' could not be written.', 'Invalid element php file \'x.php\'' ].every( notice => refused( 400, { error : notice, code : 'elements_vetoed', params : [] } ).textContent === text('/_admin/error/elements_vetoed') ) );
	check( '...and a veto with no sentence does too', refused( 400, { code : 'elements_vetoed', params : [] } ).textContent === text('/_admin/error/elements_vetoed') && refused( 400, { error : '', code : 'elements_vetoed', params : [] } ).textContent === text('/_admin/error/elements_vetoed') );
	check( '...the sentence is only taken from a veto: another code keeps its own text', refused( 400, { error : sentence, code : 'types_referenced', params : [ 'price' ] } ).textContent === text('/_admin/error/types_referenced').replace( '%s', 'price' ) );

	// every notice the kernel writes for a write is one of its own: a new one that is not would reach the person as a sentence
	const source = fs.readFileSync( path.join( __dirname, '../_nino/Nino/Elements/Elements.php' ), 'utf8' );
	const literal = text => text.replace( /\\'/g, '\'' );
	const notices = [ ...source.matchAll( /trigger_error\( '((?:[^'\\]|\\.)*)'/g ) ].map( found => literal( found[1] ) )
		.concat( [ ...source.matchAll( /_refusal\( \d+, '((?:[^'\\]|\\.)*)', 'elements_vetoed'/g ) ].map( found => literal( found[1] ) ) )
		.concat( [ ...source.slice( source.indexOf('function valueError(') ).split( /\n\t\t(?:public |static |private )/ )[0].matchAll( /return '((?:[^'\\]|\\.)*)'/g ) ].map( found => literal( found[1] ) ).filter( one => one.length > 1 ) );
	const w = world().start( 'roundtrip', TWO() );
	check( 'every notice of Elements.php that a write can end on is one the panel counts as the kernel\'s, not a sentence for the person ('+ notices.length+ ' read)', notices.length > 20
		&& typeof w.panel._kernelNotice === 'function' && notices.filter( notice => w.panel._kernelNotice( notice ) === false ).length === 0 && w.panel._kernelNotice( 'The key 3d-druck is not valid.' ) === false && w.panel._kernelNotice( sentence ) === false );
}

{
	// a refused delete: the sentence of the veto, or the words of a delete
	const failed = ( status, body ) => {
		const w = world().start( 'roundtrip', TWO() );
		w.forget();
		fire( w.buttons('hammer')[2], 'click', { currentTarget : w.buttons('hammer')[2] } );
		w.answerAsk('/_admin/elements/confirm/delete-title');
		w.answer( status, body );
		return byClass( w.list, 'nino-admin-notice' )[0]?.textContent;
	};
	check( 'a delete that a callback vetoed with a sentence says that sentence over the list', failed( 409, { error : 'Die Sparte hat noch Projekte.', code : 'elements_vetoed', params : [] } ) === 'Die Sparte hat noch Projekte.' );
	check( '...the kernel\'s \'delete vetoed\' is the fixed text of the veto', failed( 409, { error : 'delete vetoed', code : 'elements_vetoed', params : [] } ) === text('/_admin/error/elements_vetoed') );
	check( '...and a delete that failed with no code says it was a delete that failed, not a save', failed( 500, null ) === '(500) '+ text('/_admin/elements/error/delete') && text('/_admin/elements/error/delete') !== text('/_admin/elements/error/save') );
}

// --- delete several -------------------------------------------------------------------------------------------

/** n elements e01.. of the type "roundtrip" */
const MANY = n => Array.from( { length : n }, ( _, i ) => entry( 'e'+ String( i + 1 ).padStart( 2, '0' ) ) );
const sentence = ( key, ...numbers ) => numbers.reduce( ( said, number ) => said.replace( '%n', () => String( number ) ), text( key ) );

{
	// The rows are chosen by their boxes; the bar over the list has the deletion, in red
	const w = world().start( 'roundtrip', MANY( 12 ) );
	const box = key => tag( w.row( key ), 'input' )[0];
	const choose = keys => keys.forEach( key => { box( key ).checked = true; fire( box( key ), 'click' ) } );
	const selection = () => byClass( w.list, 'nino-admin-table-selection' )[0];
	const chosen = () => w.rows().filter( row => tag( row, 'input' )[0].checked === true ).map( row => row.dataset.row );
	const press = () => fire( tag( selection(), 'button' )[0], 'click', { currentTarget : tag( selection(), 'button' )[0] } );
	const lines = d => findAll( d, el => el.tagName === 'LI' ).map( el => el.textContent );
	const all = () => MANY( 12 ).map( one => one.uri );

	check( 'an account that may delete in the type has a box in front of every row, named by the element', w.rows().every( row => tag( row, 'input' )[0]?.type === 'checkbox' )
		&& box('e01').attributes['aria-label'] === w.h.ui.format( text('/_admin/elements/select/row'), 'Hammer' ) && text('/_admin/elements/select/row').indexOf('%s') !== -1 );
	choose( [ 'e01', 'e02', 'e03' ] );
	const bar = tag( selection(), 'button' )[0];
	check( '...and the bar of the chosen rows has the deletion, the one that takes away in red', bar.textContent === text('/_admin/elements/bulk/delete') && has( bar, 'nino-admin-btn-danger' ) && text('/_admin/elements/bulk/delete') !== '' );

	w.forget();
	press();
	const q = w.asking();
	check( 'the deletion asks once, in the destructive weight, with the number and the names of the elements, and sends nothing before the answer', q !== null && w.requests.length === 0
		&& byClass( q, 'nino-admin-dialog-title' )[0].textContent === text('/_admin/elements/confirm/delete-many-title') && text('/_admin/elements/confirm/delete-many-title') !== text('/_admin/elements/confirm/delete-title')
		&& words( q ).indexOf( sentence( '/_admin/elements/confirm/delete-many', 3 ) ) !== -1 && text('/_admin/elements/confirm/delete-many').indexOf('%n') !== -1
		&& lines( q ).join('|') === 'Round trip /e01|Round trip /e02|Round trip /e03' && tag( q, 'button' ).some( b => b.textContent === text('/_admin/elements/confirm/delete-many-title') && has( b, 'nino-admin-btn-danger' ) ) );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...a No sends nothing and the rows stay chosen', w.requests.length === 0 && chosen().join() === 'e01,e02,e03' && w.ids().length === 12 );

	// a long choice is cut after ten names
	choose( all().slice( 3 ) );
	press();
	const long = w.asking();
	check( 'twelve chosen: the question names ten and says how many more there are, and counts all twelve', lines( long ).length === 11 && lines( long )[9] === 'Round trip /e10' && lines( long )[10] === sentence( '/_admin/elements/confirm/delete-many-more', 2 )
		&& words( long ).indexOf( sentence( '/_admin/elements/confirm/delete-many', 12 ) ) !== -1 && text('/_admin/elements/confirm/delete-many-more').indexOf('%n') !== -1 );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...ten chosen are named in full, with no line of more', ( () => { fire( tag( selection(), 'button' ).at(-1), 'click' ); choose( all().slice( 0, 10 ) ); press(); const ten = w.asking(); const ok = lines( ten ).length === 10 && words( ten ).indexOf( text('/_admin/elements/confirm/delete-many-more').replace( '%n', '' ) ) === -1; w.answerAsk('/_admin/common/label/cancel'); return ok } )() );
	fire( tag( selection(), 'button' ).at(-1), 'click' );
	check( 'a type that may not delete has no box and no bar: the right is the type\'s', ( () => { const p = world().start( 'plain', [] ); return tag( p.list, 'input' ).filter( el => el.type === 'checkbox' ).length === 0 && byClass( p.list, 'nino-admin-table-selection' ).length === 0 } )() );
}

{
	// the run: one request after the other, each the delete of one element with the stamp it was read with
	const w = world().start( 'roundtrip', MANY( 5 ) );
	const box = key => tag( w.row( key ), 'input' )[0];
	const choose = keys => keys.forEach( key => { box( key ).checked = true; fire( box( key ), 'click' ) } );
	const selection = () => byClass( w.list, 'nino-admin-table-selection' )[0];
	const chosen = () => w.rows().filter( row => tag( row, 'input' )[0].checked === true ).map( row => row.dataset.row );
	const press = () => fire( tag( selection(), 'button' )[0], 'click', { currentTarget : tag( selection(), 'button' )[0] } );

	choose( [ 'e01', 'e02', 'e04' ] );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	check( 'a yes sends the delete of the first chosen element, with the stamp of what it was read as, and not a second before it is answered', w.requests.length === 1 && w.requests[0].action === 'elements/delete' && w.requests[0].payload.uri === 'e01' && w.requests[0].payload.type === 'roundtrip'
		&& JSON.stringify( w.requests[0].payload.was ) === JSON.stringify( { global : fixture.stored.global, locales : fixture.stored.locales } ) && w.pending().length === 1 );
	check( '...and the buttons of the bar stand still while it is on its way: a second press asks nothing', tag( selection(), 'button' ).every( b => b.disabled === true ) && ( press(), w.asking() === null ) && w.pending().length === 1 );
	w.reply( 200, { ok : true } );
	check( '...the next goes when the first is answered', w.requests.length === 2 && w.requests[1].payload.uri === 'e02' && w.pending().length === 1 );
	w.reply( 200, { ok : true } );
	check( '...and an element that is gone already is a 200 and counts', w.requests.length === 3 && w.requests[2].payload.uri === 'e04' );
	w.reply( 200, { ok : true } );
	check( 'when all went: one sentence with the number, the rows are out of the list, nothing is chosen and the list is not read', w.toasts.join() === sentence( '/_admin/elements/msg/deleted-many', 3 ) && w.ids().join() === 'e03,e05' && chosen().length === 0 && w.requests.length === 3 && w.pending().length === 0 );
	check( '...the types are told once, not for each element', w.touches.join() === 'elements' );
	check( '...the bar is let go and the focus is on the row that took the place of the first that went', byClass( w.list, 'nino-admin-table-selection' ).every( bar => has( bar, 'nino-admin-hidden' ) ) && w.row('e03').focused === true );
}

{
	// one that the server will not delete stays chosen and the run goes on; the number is the true one
	const w = world().start( 'roundtrip', MANY( 6 ) );
	const box = key => tag( w.row( key ), 'input' )[0];
	const choose = keys => keys.forEach( key => { box( key ).checked = true; fire( box( key ), 'click' ) } );
	const selection = () => byClass( w.list, 'nino-admin-table-selection' )[0];
	const chosen = () => w.rows().filter( row => tag( row, 'input' )[0].checked === true ).map( row => row.dataset.row );
	const press = () => fire( tag( selection(), 'button' )[0], 'click', { currentTarget : tag( selection(), 'button' )[0] } );

	choose( [ 'e01', 'e02', 'e03', 'e04' ] );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	w.reply( 200, { ok : true } );
	w.reply( 409, { error : 'changed since it was read', code : 'elements_delete_changed', stored : { global : {}, locales : {} } } );
	check( 'a 409 elements_delete_changed is no conflict question: that element is not deleted and the run goes on to the next', w.asking() === null && w.requests.length === 3 && w.requests[2].payload.uri === 'e03' );
	w.reply( 403, { error : 'no', code : 'elements_delete_not_allowed', params : [] } );
	check( '...and so is a 403', w.requests.length === 4 && w.requests[3].payload.uri === 'e04' );
	w.reply( 200, { ok : true } );
	check( 'a run that had a 409 reads the list once at its end, and not before', w.requests.filter( r => r.action === 'elements/list' ).length === 1 && w.pending().length === 1 && byClass( w.list, 'nino-admin-notice' ).length === 0 );
	const meanwhile = copy( fixture.stored );
	meanwhile.locales.de_DE.title = 'Changed meanwhile';
	w.load( [ entry('e02', { global : meanwhile.global, locales : meanwhile.locales }), entry('e03'), entry('e05'), entry('e06') ] );
	check( 'it ends with the number that went, over the list, with the sentence of the first refusal behind it, and no toast', byClass( w.list, 'nino-admin-notice' ).length === 1
		&& byClass( w.list, 'nino-admin-notice' )[0].textContent === sentence( '/_admin/elements/msg/deleted-some', 2, 4 ).replace( '%s', text('/_admin/error/elements_delete_changed') ) && w.toasts.length === 0 );
	check( '...the list is what the server holds: the changed element shows what the server holds, and the two the server kept are the ones that stay chosen', w.ids().join() === 'e02,e03,e05,e06' && chosen().join() === 'e02,e03' && words( w.row('e02') ).indexOf('Changed meanwhile') !== -1 && w.touches.join() === 'elements' );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	check( 'the next run sends the stamp the server holds, so the element that changed is deleted', w.requests[0].payload.uri === 'e02' && JSON.stringify( w.requests[0].payload.was ) === JSON.stringify( { global : meanwhile.global, locales : meanwhile.locales } ) );
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	check( '...and says all went, with no list read, as no 409 was in it', w.toasts.join() === sentence( '/_admin/elements/msg/deleted-many', 2 ) && w.requests.filter( r => r.action === 'elements/list' ).length === 0 && w.ids().join() === 'e05,e06' );
}

{
	// anything else ends the run: the rest is not sent and stays chosen
	const w = world().start( 'roundtrip', MANY( 5 ) );
	const box = key => tag( w.row( key ), 'input' )[0];
	const choose = keys => keys.forEach( key => { box( key ).checked = true; fire( box( key ), 'click' ) } );
	const selection = () => byClass( w.list, 'nino-admin-table-selection' )[0];
	const chosen = () => w.rows().filter( row => tag( row, 'input' )[0].checked === true ).map( row => row.dataset.row );
	const press = () => fire( tag( selection(), 'button' )[0], 'click', { currentTarget : tag( selection(), 'button' )[0] } );

	choose( [ 'e01', 'e02', 'e03', 'e04', 'e05' ] );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	w.reply( 500, null );
	check( 'a 500 in the middle ends the run: nothing more is sent', w.requests.length === 3 && w.pending().length === 0 );
	check( '...it says how many went - 2 of 5, not 5 - and why the rest stayed', byClass( w.list, 'nino-admin-notice' )[0]?.textContent === sentence( '/_admin/elements/msg/deleted-some', 2, 5 ).replace( '%s', '(500) '+ text('/_admin/elements/error/delete') ) );
	check( '...the list shows what is left and exactly that stays chosen, the bar can be pressed', w.ids().join() === 'e03,e04,e05' && chosen().join() === 'e03,e04,e05' && tag( selection(), 'button' ).every( b => b.disabled === false ) && w.touches.join() === 'elements' );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	check( '...and what is left can be deleted by the next run', w.requests.length === 1 && w.requests[0].payload.uri === 'e03' );
	w.reply( 200, null );
	check( 'an answer of 200 that says nothing is no deletion: it ends the run and is not counted', w.requests.length === 1 && w.ids().join() === 'e03,e04,e05' && byClass( w.list, 'nino-admin-notice' )[0]?.textContent.indexOf( sentence( '/_admin/elements/msg/deleted-some', 0, 3 ).split('%s')[0] ) === 0 );
	w.forget();
	press();
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	check( 'a run that deletes all it was given takes the notice of the one before it off the list and says so in the words of the whole', byClass( w.list, 'nino-admin-notice' ).length === 0 && w.toasts.join() === sentence( '/_admin/elements/msg/deleted-many', 3 ) && w.ids().length === 0 );
}

{
	// the page the list was on stays where it is
	const w = world().start( 'roundtrip', MANY( 60 ) );
	fire( byClass( w.list, 'nino-admin-table-step' )[1], 'click' );
	const first = w.ids()[0];
	const chose = tag( w.rows()[0], 'input' )[0];
	chose.checked = true;
	fire( chose, 'click' );
	const second = tag( w.rows()[1], 'input' )[0];
	second.checked = true;
	fire( second, 'click' );
	const bar = tag( byClass( w.list, 'nino-admin-table-selection' )[0], 'button' )[0];
	w.forget();
	fire( bar, 'click', { currentTarget : bar } );
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	check( 'the list is drawn where it stood: on the page the chosen rows were on, with the next row of it in focus', first === 'e51' && w.ids()[0] === 'e53' && w.ids().length === 8 && w.row('e53').focused === true );
}

{
	// the list that a run with a 409 reads at its end does not come: the run says what it did from the rows it has
	const w = world().start( 'roundtrip', MANY( 4 ) );
	[ 'e01', 'e02', 'e03' ].forEach( key => { const b = tag( w.row( key ), 'input' )[0]; b.checked = true; fire( b, 'click' ) } );
	const bar = tag( byClass( w.list, 'nino-admin-table-selection' )[0], 'button' )[0];
	w.forget();
	fire( bar, 'click', { currentTarget : bar } );
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	w.reply( 409, { error : 'changed since it was read', code : 'elements_delete_changed', stored : { global : {}, locales : {} } } );
	w.reply( 200, { ok : true } );
	w.reply( 200, { ok : true } );
	check( 'a run with a 409 asks for the list at its end', w.pending().length === 1 && w.pending()[0].action === 'elements/list' );
	w.reply( 500, null );
	check( '...and where that read fails the sentence with the true number stands over the list, drawn from the rows the panel has, with the rest chosen', byClass( w.list, 'nino-admin-notice' ).length === 1
		&& byClass( w.list, 'nino-admin-notice' )[0].textContent === sentence( '/_admin/elements/msg/deleted-some', 2, 3 ).replace( '%s', text('/_admin/error/elements_delete_changed') ) && w.ids().join() === 'e01,e04'
		&& w.rows().filter( row => tag( row, 'input' )[0].checked === true ).map( row => row.dataset.row ).join() === 'e01' );
}

{
	// only the two refusals of the element go on: every other one ends the run
	const refusal = ( status, body ) => {
		const w = world().start( 'roundtrip', MANY( 3 ) );
		[ 'e01', 'e02', 'e03' ].forEach( key => { const b = tag( w.row( key ), 'input' )[0]; b.checked = true; fire( b, 'click' ) } );
		const bar = tag( byClass( w.list, 'nino-admin-table-selection' )[0], 'button' )[0];
		w.forget();
		fire( bar, 'click', { currentTarget : bar } );
		w.answerAsk('/_admin/elements/confirm/delete-many-title');
		w.reply( status, body );
		return w;
	};
	check( 'a 409 that is no change - a veto, a file that could not be written - ends the run', ( () => { const w = refusal( 409, { error : 'vetoed', code : 'elements_vetoed', params : [] } ); return w.requests.length === 1 && w.pending().length === 0 && byClass( w.list, 'nino-admin-notice' ).length === 1 } )()
		&& ( () => { const w = refusal( 409, { error : 'x', code : 'elements_save_failed', params : [] } ); return w.requests.length === 1 && w.pending().length === 0 } )() );
	check( 'a 403 of the session\'s token ends the run, and only the 403 of the right to delete goes on', ( () => { const w = refusal( 403, { error : 'csrf', code : 'csrf' } ); return w.requests.length === 1 && w.pending().length === 0 } )()
		&& ( () => { const w = refusal( 403, { error : 'no', code : 'elements_delete_not_allowed', params : [] } ); return w.requests.length === 2 } )() );
}

{
	// the list that is on screen when the run ends is the only one a run draws into
	const w = world().start( 'roundtrip', MANY( 3 ) );
	[ 'e01', 'e02', 'e03' ].forEach( key => { const b = tag( w.row( key ), 'input' )[0]; b.checked = true; fire( b, 'click' ) } );
	const bar = tag( byClass( w.list, 'nino-admin-table-selection' )[0], 'button' )[0];
	w.forget();
	fire( bar, 'click', { currentTarget : bar } );
	w.answerAsk('/_admin/elements/confirm/delete-many-title');
	const old = w.panel._directory;
	w.reply( 200, { ok : true } );
	fire( byClass( w.list, 'nino-admin-back-link' )[0], 'click' );
	w.openType('plain');
	const listing = w.pending().find( r => r.action === 'elements/list' );
	listing.answered = true;
	listing.callback( { status : 200, responseJSON : { columns : [ 'name' ], elements : [] } } );
	w.reply( 500, null );
	check( 'a run that ends where another type is on show is on show says it as a toast and draws no notice into the list that is on show', w.panel._directory !== old && byClass( w.list, 'nino-admin-notice' ).length === 0
		&& w.toasts.join() === sentence( '/_admin/elements/msg/deleted-some', 1, 3 ).replace( '%s', '(500) '+ text('/_admin/elements/error/delete') ) && w.touches.join() === 'elements' );
}

{
	// one chosen: the question of the one, not "1 elements"
	const w = world().start( 'roundtrip', MANY( 3 ) );
	const b = tag( w.row('e02'), 'input' )[0];
	b.checked = true;
	fire( b, 'click' );
	const bar = tag( byClass( w.list, 'nino-admin-table-selection' )[0], 'button' )[0];
	w.forget();
	w.panel._directory.notice('a sentence of an earlier run');
	fire( bar, 'click', { currentTarget : bar } );
	check( 'one chosen row is asked as the red button of the row asks, and the sentence of an earlier run is off the list', byClass( w.asking(), 'nino-admin-dialog-title' )[0].textContent === text('/_admin/elements/confirm/delete-title') && byClass( w.list, 'nino-admin-notice' ).length === 0 );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 200, {} );
	check( '...and is deleted', w.ids().join() === 'e01,e03' );
}

// --- two windows: one question, in one place --------------------------------------------------------------

const CHANGED = ( stored ) => ( { error : 'changed since it was read: price', code : 'elements_changed', params : [ 'price' ], field : 'price', fields : [ { field : 'price', error : 'changed since it was read', code : 'elements_changed' } ], stored : stored } );
const asking = ( w ) => { const top = w.asking(); return top === null ? null : { el : top, message : tag( byClass( top, 'nino-admin-dialog-content' )[0] ?? top, 'p' )[0]?.textContent ?? '', buttons : tag( top, 'button' ).map( b => b.textContent ) } };

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');

	w.type( w.field( d, 'price' ), '12' );
	w.forget();
	w.save( d );
	check( 'a save of a field is sent with the stamp of what the record was drawn from', w.requests.length === 1 && w.requests[0].payload.fields.price === 12 && w.requests[0].payload.was?.price === 9 );
	const refusal = CHANGED( { price : 20 } );
	const sent = JSON.stringify( refusal );
	w.answer( 409, refusal );
	const q = asking( w );
	check( 'a 409 elements_changed is one question on the record: the sentence says what happened - the field in it - and nothing about doing it once more, and the answers are Reload, Cancel and Overwrite', q !== null && q.message === w.h.ui.format( text('/_admin/error/elements_changed'), vocab('price') ) && q.message.indexOf('once more') === -1
		&& q.buttons.indexOf( text('/_admin/common/conflict/reload') ) !== -1 && q.buttons.indexOf( text('/_admin/common/conflict/overwrite') ) !== -1 && w.dialog() !== d );
	check( '...the answer of the server is not changed by saying it in words: its params are still the keys, and so are field, fields and stored, which the marking of the form and the stamps read', JSON.stringify( refusal ) === sent && refusal.params[0] === 'price' );
	check( '...the changed field is marked in the word of its own, which says it without the fields', w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === text('/_admin/elements/error/changed') && text('/_admin/elements/error/changed').indexOf('%s') === -1 && w.field( d, 'price' ).attributes['aria-invalid'] === 'true' );
	check( '...the record keeps what was typed, is open and holds unsaved input', w.field( d, 'price' ).value === '12' && w.field( d, 'price' ).disabled === false && w.h.dirty.isDirty( [ 'elements' ] ) === true );
	w.answerAsk('/_admin/common/label/cancel');
	check( 'Cancel leaves everything as it is and sends nothing', w.asking() === null && w.requests.length === 1 && w.field( d, 'price' ).value === '12' );

	w.forget();
	w.save( d );
	check( 'a save once more is a conflict once more: the stamp is still what the record was drawn from - nothing was written over by a Cancel', w.requests[0].payload.was?.price === 9 );
	w.answer( 409, CHANGED( { price : 20 } ) );
	w.forget();
	w.answerAsk('/_admin/common/conflict/overwrite');
	check( 'Overwrite saves the fields once more with what the refusal said the server holds as their stamp - never with the force', w.requests.length === 1 && w.requests[0].action === 'elements/save' && w.requests[0].payload.fields.price === 12 && w.requests[0].payload.was?.price === 20 && 'force' in w.requests[0].payload === false );
	w.answer( 409, CHANGED( { price : 21 } ) );
	check( 'a third change in between is a conflict once more, with the question asked once more for what that one stored', asking( w ) !== null );
	w.forget();
	w.answerAsk('/_admin/common/conflict/overwrite');
	check( '...and its Overwrite is compared with that', w.requests[0].payload.was?.price === 21 );
	w.answer( 200, SAVED( 'hammer', Object.assign( {}, fixture.stored.global, fixture.stored.locales.de_DE, { price : 12 } ) ) );
	check( 'the save that is not refused says saved, marks nothing, and leaves nothing unsaved', w.toasts.length > 0 && w.sentences( d ).length === 0 && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	check( '...and the stamp is what that save wrote', ( () => { w.type( w.field( d, 'price' ), '13' ); w.forget(); w.save( d ); return w.requests[0].payload.was?.price === 12 } )() );
	w.answer( 409, CHANGED( { price : 30 } ) );
	w.forget();
	w.answerAsk('/_admin/common/conflict/reload');
	check( 'Reload reads the element - a get - and drops what this tab typed', w.requests.length === 1 && w.requests[0].action === 'elements/get' && w.requests[0].payload.uri === 'hammer' );
	const stored = copy( fixture.stored );
	stored.global.price = 30;
	w.answer( 200, { global : stored.global, locales : stored.locales, raw : {}, images : { global : {}, locales : {} } } );
	check( '...the record shows what is stored: the price of the other window, nothing unsaved, nothing marked', w.field( d, 'price' ).value === '30' && w.h.dirty.isDirty( [ 'elements' ] ) === false && w.sentences( d ).length === 0 );
	check( '...and the next save compares with that', ( () => { w.type( w.field( d, 'price' ), '31' ); w.forget(); w.save( d ); return w.requests[0].payload.was?.price === 30 } )() );
}

{
	// a delete of an element another window changed
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('saw');
	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	const winner = { global : Object.assign( copy( fixture.stored.global ), { title : 'Changed meanwhile' } ), locales : copy( fixture.stored.locales ) };
	w.answer( 409, { error : 'changed since it was read', code : 'elements_delete_changed', stored : winner } );
	const q = asking( w );
	check( 'a 409 elements_delete_changed is the same question, on the record, with a sentence that says what happened and no instruction', q !== null && q.message === text('/_admin/error/elements_delete_changed') && q.message.indexOf('once more') === -1 && q.buttons.indexOf( text('/_admin/common/conflict/overwrite') ) !== -1 );
	check( '...the person is asked once: no toast, no line of the bar says it, the record stays open', w.toasts.length === 0 && w.lineOf( d ).dataset.state !== 'error' && w.ids().indexOf('saw') !== -1 );
	w.answerAsk('/_admin/common/label/cancel');
	check( 'Cancel leaves the element and the record where they are', w.dialog() === d && w.ids().indexOf('saw') !== -1 && w.requests.length === 1 );
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 409, { error : 'changed since it was read', code : 'elements_delete_changed', stored : winner } );
	w.forget();
	w.answerAsk('/_admin/common/conflict/overwrite');
	check( 'Overwrite deletes what the refusal said the server holds: the stamp is that, and the question is not asked a second time', w.requests.length === 1 && w.requests[0].action === 'elements/delete' && JSON.stringify( w.requests[0].payload.was ) === JSON.stringify( winner ) );
	const asked = w.h.went.length;
	w.answer( 200, {} );
	if( w.h.went.length > asked && w.dialog() === null ) w.back();
	check( '...and the delete is done: the row is gone, the toast says it', w.ids().indexOf('saw') === -1 && w.dialog() === null && w.toasts.indexOf( text('/_admin/elements/msg/deleted') ) !== -1 );
}

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('saw');
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 409, { error : 'changed since it was read', code : 'elements_delete_changed', stored : { global : {}, locales : {} } } );
	w.forget();
	w.answerAsk('/_admin/common/conflict/reload');
	check( 'Reload of a delete reads the element - a get - and shows it in the record', w.requests.length === 1 && w.requests[0].action === 'elements/get' && w.requests[0].payload.uri === 'saw' );
	const stored = copy( fixture.stored );
	stored.locales.de_DE.title = 'Säge 2';
	w.answer( 200, { global : stored.global, locales : stored.locales, raw : {}, images : { global : {}, locales : {} } } );
	check( '...the record shows what is stored, and the element is not deleted', w.field( d, 'title' ).value === 'Säge 2' && w.titleOf( d ) === 'Säge 2' && w.ids().indexOf('saw') !== -1 && w.requests.every( r => r.action !== 'elements/delete' ) );
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	check( '...and the record can be asked to delete once more: it is not stuck', w.asking() !== null );
}

// --- an image -------------------------------------------------------------------------------------------------

{
	const GALLERY = { title : { type : 'string', locale : true }, caption : { type : 'string', locale : true }, photo : { type : 'image', width : 400, height : 300, alt : 'caption' } };
	const types = [ { type : 'gallery', title : 'Gallery', count : 1, model : GALLERY, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ];
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('gallery');
	w.reply( 200, { columns : [ 'title' ], elements : [ { uri : 'pic', label : 'Bild', values : { title : 'Bild' }, from : {}, global : { photo : 'elements/gallery/pic.400x300.jpg' }, locales : { de_DE : { title : 'Bild', caption : 'Ein Bild' } } } ] } );
	w.forget();
	const d = w.openRow('pic');
	const picButtons = dlg => tag( byClass( dlg, 'nino-admin-filefield' )[0], 'button' ).filter( b => b.textContent === text('/_admin/elements/label/image-remove') || b.textContent === said('/_admin/common/label/file-choose') );
	const photoRead = { global : { photo : 'elements/gallery/pic.400x300.jpg' }, locales : { de_DE : { title : 'Bild', caption : 'Ein Bild' } }, raw : { '*' : { photo : 'elements/gallery/pic.400x300.jpg' } }, images : { global : { photo : 'S0' }, locales : {} } };
	check( 'the record of a type that has an image field reads what the list leaves out with ONE elements/get, and the picture buttons are shut until it has answered', w.requests.length === 1 && w.requests[0].action === 'elements/get' && w.requests[0].payload.uri === 'pic'
		&& picButtons( d ).length === 2 && picButtons( d ).every( b => b.disabled === true ) );
	w.answer( 200, photoRead );
	check( '...the buttons are open once it has answered, with the stamp it gave', byClass( d, 'nino-admin-filefield' )[0] !== undefined && picButtons( d ).every( b => b.disabled === false ) && w.panel._imageStampOf( 'photo', 'de_DE', 'pic' ) === 'S0' );
	// The record is drawn anew where an element is reloaded: the field is looked for where it stands
	const ff = () => byClass( d, 'nino-admin-filefield' )[0];
	const fi = () => tag( ff(), 'input' ).find( el => el.type === 'file' );
	const previews = () => tag( ff(), 'img' );
	const choose = file => { fi().files = [ file ]; fire( fi(), 'change' ) };
	const shoot = ( status, body ) => { w.answer( status, body ) };

	check( 'an image is the file field of the guide - a button, the name of the file, the limits as its note - with the picture beside it and the stored one from the images folder', ff() !== undefined && fi().accept === 'image/*'
		&& previews()[0].src === '/images/elements/gallery/pic.400x300.jpg' && previews()[0].hidden === false && previews()[0].alt === ''
		&& byClass( ff(), 'nino-admin-field-note' )[0].textContent.indexOf('400 × 300 px. ') !== -1 );
	check( '...the sentence that says where its alt text is written stands behind its (?), and the field of the alt text says whose it is', byClass( ff(), 'nino-admin-help-button' ).length === 1 && byClass( d, 'nino-admin-help-button' ).length === 2 );
	check( 'the picture is no input of the record: a record with nothing changed in it holds nothing unsaved', w.h.dirty.isDirty( [ 'elements' ] ) === false );

	w.forget();
	choose( { name : 'a.jpg', size : 1000, type : 'image/jpeg' } );
	check( 'a chosen file is uploaded at once, for the language on screen, with the stamp of the picture as the list answered it, and the button is shut meanwhile', w.requests.length === 1 && w.requests[0].action === 'elements/uploadimage' && w.requests[0].payload.key === 'photo' && w.requests[0].payload.uri === 'pic' && w.requests[0].payload.locale === 'de_DE' && w.requests[0].file.name === 'a.jpg' && w.requests[0].payload.stamp === 'S0'
		&& byClass( ff(), 'nino-admin-btn-secondary' )[0].disabled === true );
	shoot( 200, { filename : 'elements/gallery/pic.400x300.png', url : '/images/elements/gallery/pic.400x300.png', stamp : 'S1' } );
	check( 'the upload is said as a toast, the picture is the new one, the elements are said to have been written, the record stays open and holds nothing unsaved', w.toasts.indexOf( text('/_admin/elements/msg/image-added') ) !== -1 && previews()[0].src === '/images/elements/gallery/pic.400x300.png' && w.touches.join() === 'elements' && w.dialog() === d && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	check( '...the name the server holds and the stamp are the new ones, in the row of the element, which a delete is compared with', w.panel._find('pic')['.element'].global.photo === 'elements/gallery/pic.400x300.png' && w.panel._imageStampOf( 'photo', 'de_DE' ) === 'S1' );
	check( '...and the row is read from the server once, for the buckets it is stored in', w.requests.at(-1).action === 'elements/list' && w.requests.at(-1).payload.uri === 'pic' );
	w.answer( 200, { columns : [ 'title' ], elements : [ { uri : 'pic', label : 'Bild', values : { title : 'Bild' }, from : {}, global : { photo : 'elements/gallery/pic.400x300.png' }, locales : { de_DE : { title : 'Bild', caption : 'Ein Bild' } }, raw : { '*' : { photo : 'elements/gallery/pic.400x300.png' } }, images : { global : { photo : 'S1' }, locales : {} } } ] } );

	// an upload does not take away what was typed
	w.type( w.field( d, 'title' ), 'Bild 2' );
	w.forget();
	choose( { name : 'b.jpg', size : 1000, type : 'image/jpeg' } );
	shoot( 400, { error : 'the image was refused', code : 'image_type' } );
	check( 'a file the server refuses is said at the file field, the picture that was there stays and no toast says anything; what was typed stays', w.sentences( d ).length === 1 && w.sentences( d )[0].parentNode !== null && tag( ff(), 'p' ).concat( byClass( ff(), 'nino-admin-field-error' ) ).length > 0 && previews()[0].src === '/images/elements/gallery/pic.400x300.png' && w.toasts.length === 0
		&& w.requests[0].payload.stamp === 'S1' && w.field( d, 'title' ).value === 'Bild 2' );

	// a photo is scaled down by fitImage() before it is sent: the field sets no byte limit of its own, says so as its note, and sends the file fitImage() gives
	const noteOf = byClass( ff(), 'nino-admin-field-note' )[0].textContent;
	check( 'the note of an image field is the size of the picture and the sentence that large photos are scaled down - joined by one full stop, no double one - and not the limits', noteOf === text('/_admin/common/label/image-target')+ ' 400 × 300 px. '+ text('/_admin/common/hint/upload-scaled') && noteOf.indexOf('..') === -1 );
	w.forget();
	const big = { name : 'big.jpg', size : 5000, type : 'image/jpeg' };
	choose( big );
	check( 'a file above the limit of the server is not refused by the field for its weight: it is the check of the building block that says so, with the sentence of the server', w.requests.length === 0 && w.sentences( d ).length === 1
		&& w.sentences( d )[0].textContent === w.h.ui.api.errorText( 400, { code : 'image_too_large', params : [ w.h.ui.megabytes( 1000 ) ] } ) && w.sentences( d )[0].textContent !== w.h.ui.format( text('/_admin/common/error/file-too-large'), w.h.ui.megabytes( 1000 ) ) );

	const fitImage = w.h.ui.fitImage;
	const smaller = { name : 'big.jpg', size : 400, type : 'image/jpeg' };
	let wanted = 'none';
	w.h.ui.fitImage = ( file, want, done ) => { wanted = want; done( smaller, null ) };
	w.forget();
	choose( big );
	check( 'the file that is sent is the one fitImage() gives, and the size it is asked for is the one of the field', w.requests.length === 1 && w.requests[0].file === smaller && wanted?.width === 400 && wanted?.height === 300 );
	shoot( 400, { error : 'the image was refused', code : 'image_type' } );
	w.h.ui.fitImage = ( file, want, done ) => done( null, { code : 'image_heic', params : [], error : 'HEIC sentence' } );
	w.forget();
	choose( { name : 'a.heic', size : 400, type : 'image/heic' } );
	check( 'a refusal with the code image_heic is said as it stands, and nothing is sent', w.requests.length === 0 && byClass( ff(), 'nino-admin-field-error' ).some( el => el.textContent === 'HEIC sentence' ) && byClass( ff(), 'nino-admin-btn-secondary' )[0].disabled === false );
	w.h.ui.fitImage = fitImage;

	// another window changed the picture meanwhile: the question
	w.forget();
	choose( { name : 'b2.jpg', size : 1000, type : 'image/jpeg' } );
	shoot( 409, { error : 'changed since it was read: photo', code : 'elements_image_changed', params : [ 'photo' ], field : 'photo', fields : [ { field : 'photo', error : 'changed since it was read', code : 'elements_image_changed' } ], stored : { photo : 'S2' } } );
	const q = asking( w );
	check( 'a 409 elements_image_changed is the same question on the record, with the field in the sentence and no instruction; the picture that was there stays, and no toast says anything', q !== null && q.message === w.h.ui.format( text('/_admin/error/elements_image_changed'), 'Photo' ) && q.message.indexOf('once more') === -1 && w.toasts.length === 0 && previews()[0].src === '/images/elements/gallery/pic.400x300.png' );
	w.answerAsk('/_admin/common/label/cancel');
	check( 'Cancel sends nothing, and keeps what was typed', w.requests.length === 1 && w.field( d, 'title' ).value === 'Bild 2' && byClass( ff(), 'nino-admin-btn-secondary' )[0].disabled === false );
	w.forget();
	const conflictCopy = { name : 'b2.jpg', size : 400, type : 'image/jpeg' };
	w.h.ui.fitImage = ( file, want, done ) => done( conflictCopy, null );
	choose( { name : 'b2.jpg', size : 1000, type : 'image/jpeg' } );
	check( '...and the same file chosen once more is compared with what the record was drawn from, a conflict once more', w.requests[0].payload.stamp === 'S1' );
	shoot( 409, { error : 'changed since it was read: photo', code : 'elements_image_changed', params : [ 'photo' ], field : 'photo', stored : { photo : 'S2' } } );
	w.forget();
	w.answerAsk('/_admin/common/conflict/overwrite');
	check( 'Overwrite sends the file once more with what the refusal said the server holds, the decision to go ahead', w.requests.length === 1 && w.requests[0].action === 'elements/uploadimage' && w.requests[0].payload.stamp === 'S2' && w.requests[0].file.name === 'b2.jpg' );
	check( '...and it is the copy fitImage() gave that goes out with the retry, not the file that was chosen', w.requests[0].file === conflictCopy );
	w.h.ui.fitImage = fitImage;
	shoot( 200, { filename : 'elements/gallery/pic.400x300.png', url : '/images/elements/gallery/pic.400x300.png', stamp : 'S3' } );
	check( '...the upload is done, the record is open, and the title that was typed is still there, unsaved', w.toasts.indexOf( text('/_admin/elements/msg/image-added') ) !== -1 && w.field( d, 'title' ).value === 'Bild 2' && w.h.dirty.isDirty( [ 'elements' ] ) === true && w.panel._imageStampOf( 'photo', 'de_DE' ) === 'S3' );
	w.answer( 200, { columns : [ 'title' ], elements : [] } );

	// Reload of an image conflict
	w.forget();
	choose( { name : 'b3.jpg', size : 1000, type : 'image/jpeg' } );
	shoot( 409, { error : 'changed since it was read: photo', code : 'elements_image_changed', params : [ 'photo' ], field : 'photo', stored : { photo : 'S9' } } );
	w.forget();
	w.answerAsk('/_admin/common/conflict/reload');
	check( 'Reload of a picture conflict reads the element - a get', w.requests.length === 1 && w.requests[0].action === 'elements/get' );
	w.answer( 200, { global : { photo : 'elements/gallery/pic.400x300.png' }, locales : { de_DE : { title : 'Bild', caption : 'Ein Bild' } }, raw : {}, images : { global : { photo : 'S9' }, locales : {} } } );
	check( '...and, the note of the conflict having said that Reload drops what this tab typed, asks nothing more: the record shows what is stored, with the stamp of that', w.asking() === null && w.field( d, 'title' ).value === 'Bild' && w.panel._imageStampOf( 'photo', 'de_DE' ) === 'S9' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	w.requests.filter( r => r.answered !== true ).forEach( r => { r.answered = true } );

	// the sentence of a file the field refuses is set in the event that chose it
	w.forget();
	fi().files = [ { name : 'huge.png', size : 5000, type : 'image/png' } ];
	fi().dispatchEvent( { type : 'change', bubbles : true } );
	check( 'a file that is too large is refused at the file field and the sentence stays there: nothing is sent', w.requests.length === 0 && w.sentences( d ).length === 1 && w.sentences( d )[0].textContent.indexOf('MB') !== -1 );
	fi().files = [ { name : 'doc.txt', size : 10, type : 'text/plain' } ];
	fi().dispatchEvent( { type : 'change', bubbles : true } );
	check( 'so does a file of a type the field does not take', w.requests.length === 0 && w.sentences( d ).length === 1 );
	w.type( w.field( d, 'title' ), 'Bild 1' );
	check( 'what is typed into another field lets go of its own sentences only, not of the file field\'s', w.sentences( d ).length === 1 );
	w.type( w.field( d, 'title' ), 'Bild' );

	w.forget();
	choose( { name : 'c.jpg', size : 1000, type : 'image/jpeg' } );
	shoot( 200, { filename : 'elements/gallery/pic.400x300.png', url : '/images/x.png', belowTarget : true, source : { width : 100, height : 80 }, stamp : 'S4' } );
	check( 'a picture below the target size is saved, the toast says so and the warning that names its size stays at the field', w.toasts.length > 0 && byClass( ff(), 'nino-admin-notice' ).filter( el => el.hidden === false ).length === 1 );

	// removing
	w.forget();
	const rb = () => byClass( ff(), 'nino-admin-btn-danger' )[0];
	fire( rb(), 'click' );
	check( 'Remove image asks first, in the destructive weight, on the record, and sends nothing for a No', w.asking() !== null && w.requests.length === 0 );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...a No sends nothing', w.requests.length === 0 );
	fire( rb(), 'click' );
	w.answerAsk('/_admin/elements/confirm/image-remove-title');
	check( 'a yes takes the image out of the element at once, for the language on screen, with the stamp of the picture', w.requests.length === 1 && w.requests[0].action === 'elements/removeimage' && w.requests[0].payload.locale === 'de_DE' && w.requests[0].payload.stamp === 'S4' );
	shoot( 409, { error : 'changed since it was read: photo', code : 'elements_image_changed', params : [ 'photo' ], field : 'photo', stored : { photo : 'S5' } } );
	check( 'a removal of a picture another window changed is the question as well: the picture and its button stay, no toast says anything', asking( w ) !== null && previews()[0].hidden === false && rb().hidden === false && rb().disabled === false );
	w.forget();
	w.answerAsk('/_admin/common/conflict/overwrite');
	check( '...Overwrite removes it with what the refusal said the server holds', w.requests.length === 1 && w.requests[0].action === 'elements/removeimage' && w.requests[0].payload.stamp === 'S5' );
	shoot( 200, { filename : null } );
	check( '...the field holds none after it, for a delete and for the next upload, which sends the stamp of a field with no picture', w.panel._find('pic')['.element'].global.photo === '' && w.panel._imageStampOf( 'photo', 'de_DE' ) === '' );
	check( '...the picture is gone from the field, and so is the button, the toast says so, the focus is on the choice of a file, which stays, and the record is open', previews()[0].hidden === true && rb().hidden === true && w.toasts.indexOf( text('/_admin/elements/msg/image-removed') ) !== -1 && w.focused() === byClass( ff(), 'nino-admin-btn-secondary' )[0] && w.dialog() === d );
	w.requests.filter( r => r.answered !== true ).forEach( r => { r.answered = true } );

	// a save never sends the image
	w.type( w.field( d, 'title' ), 'Bild 2' );
	w.forget();
	w.save( d );
	check( 'a save never sends the image, which an upload commits by itself: a field nobody changed is not in it', w.requests.length === 1 && 'photo' in w.requests[0].payload.fields === false && w.requests[0].payload.fields.title === 'Bild 2' );
	w.answer( 200, { element : { '.uri' : '/gallery/pic', photo : '', title : 'Bild 2', caption : 'Ein Bild' }, nextUri : '' } );

	// a new element cannot take an image before it exists
	fire( w.h.doc.getElementById('elements-form') ? w.h.doc.getElementById('elements-form') : d, 'noop' );
	w.close( d );
	fire( w.newButton(), 'click' );
	const newFile = byClass( w.dialog(), 'nino-admin-filefield' )[0];
	check( 'a new element cannot take an image before it exists: the button is shut and the note says why', byClass( newFile, 'nino-admin-btn-secondary' )[0].disabled === true && byClass( newFile, 'nino-admin-field-note' )[0].textContent === text('/_admin/elements/note/image-savefirst') );
}

// --- the rows are the one truth ------------------------------------------------------------------------------

{
	// a switch of the working language with a record open: the list that comes after the save does not take the saved value back
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	const d = w.openRow('hammer');
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	const late = w.requests[0];
	check( 'a switch of the language with a record open reads the list in it, and the record is drawn at once', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && w.field( d, 'title' ).value === '' );
	w.type( w.field( d, 'stock' ), '6' );
	w.forget();
	w.save( d );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 6 } ), nextUri : '' } );
	// the list that was asked for before the save comes after it, with what was stored when it was read
	late.answered = true;
	late.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( 'the list that was read before the save and comes after it does not take the saved value back: the row of the open record stays the row the save wrote into', w.panel._find('hammer')['.element'].global.stock === 6 );
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	fire( w.button( d, '/_admin/common/record/prev' ), 'click' );
	check( '...stepping away and back shows the saved value', w.titleOf( d ) === 'hammer' && w.field( d, 'stock' ).value === '6' );
	w.type( w.field( d, 'stock' ), '7' );
	w.forget();
	w.save( d );
	check( '...and the next save compares with what was saved - no conflict against the person\'s own write', w.requests[0].payload.was?.stock === 6 );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 7 } ), nextUri : '' } );
	w.close( d );
	if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
	const reopened = w.openRow('hammer');
	check( '...and closing and reopening the record shows it', w.field( reopened, 'stock' ).value === '7' );
}

{
	// the row that is read once more after a write brings the values of the row up to date, not only its cells
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	w.type( w.field( d, 'stock' ), '6' );
	w.forget();
	w.save( d );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 6 } ), nextUri : '' } );
	w.answer( 200, { columns : COLUMNS, elements : [ entry( 'hammer', { global : { stock : 8 } } ) ] } );
	check( 'the row read after a write holds the values of the server: another window\'s change shows in the row', w.panel._find('hammer')['.element'].global.stock === 8 );
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( '...but a delete from the record is compared with what this tab wrote (6), never with the other window\'s value (8) that the form never showed: the own change is no conflict, the other one is', w.requests.at(-1).payload.was?.global?.stock === 6 );
}

// --- the stamps of the pictures ---------------------------------------------------------------------------------

const GALLERY = { title : { type : 'string', locale : true }, caption : { type : 'string', locale : true }, photo : { type : 'image', width : 400, height : 300, alt : 'caption' } };
const galleryTypes = model => [ { type : 'gallery', title : 'Gallery', count : 2, model : model ?? GALLERY, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ];
const pic = ( uri, photo, over ) => Object.assign( { uri : uri, label : uri, values : { title : uri }, from : {}, global : { photo : photo ?? '' }, locales : { de_DE : { title : uri, caption : 'c' }, en_US : { title : uri+ ' EN', caption : 'c EN' } } }, over ?? {} );
const gallery = ( model, rows ) => {
	const w = world();
	w.panel.init();
	w.answer( 200, { types : galleryTypes( model ), locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('gallery');
	w.reply( 200, { columns : [ 'title' ], elements : rows ?? [ pic('one'), pic('two') ] } );
	return w;
};
const stamps = ( photoStamp, extra ) => ( { global : { photo : photoStamp }, locales : { de_DE : { title : 'x', caption : 'c' } }, raw : {}, images : { global : { photo : photoStamp }, locales : {} } } );
const buttonsOf = ( dlg ) => tag( byClass( dlg, 'nino-admin-filefield' )[0], 'button' ).filter( b => b.textContent === text('/_admin/elements/label/image-remove') || b.textContent === said('/_admin/common/label/file-choose') );

{
	const w = gallery();
	w.forget();
	const d = w.openRow('one');
	check( 'the record of a type that has an image field asks for what the list leaves out - one elements/get - and a type with none asks for nothing', w.requests.length === 1 && w.requests[0].action === 'elements/get' );
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	check( '...a step to the next element asks for that one too, and the picture buttons of the record on screen are shut once more', w.requests.length === 2 && w.requests[1].payload.uri === 'two' && buttonsOf( d ).every( b => b.disabled === true ) );
	// the answer for the element that was stepped away from is dropped
	w.requests[0].answered = true;
	w.requests[0].callback( { status : 200, responseJSON : stamps( 'LATE' ) } );
	check( '...an answer that comes after the person stepped on is dropped: the buttons stay shut, the stamp is not taken', buttonsOf( d ).every( b => b.disabled === true ) && w.panel._imageStampOf( 'photo', 'de_DE', 'one' ) === undefined );
	w.requests[1].answered = true;
	w.requests[1].callback( { status : 200, responseJSON : stamps( 'S2' ) } );
	check( '...the answer for the element on screen opens them, with its stamp', buttonsOf( d ).every( b => b.disabled === false ) && w.panel._imageStampOf( 'photo', 'de_DE', 'two' ) === 'S2' );
	w.forget();
	fire( w.button( d, '/_admin/common/record/prev' ), 'click' );
	check( '...an element whose stamps are known is shown with no request when it is stepped to after being read: one whose answer was dropped is asked for once more', w.requests.length === 1 && w.requests[0].payload.uri === 'one' );
	w.answer( 200, stamps( 'S1' ) );
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	check( '...and one that was read is not asked for twice', w.requests.length === 1 );
}

{
	// a label reaches the sentence as text: markup, quotes, a placeholder and a fill in it are what the person reads
	const ODD = '<b>"Pic" %s [[/_admin/elements/label/add]]</b>';
	const w = gallery( { title : GALLERY.title, caption : GALLERY.caption, photo : Object.assign( {}, GALLERY.photo, { label : ODD } ) }, [ pic( 'one', 'elements/gallery/one.400x300.jpg' ) ] );
	w.forget();
	const d = w.openRow('one');
	w.answer( 200, stamps( 'S0' ) );
	const input = tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	input.files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( input, 'change' );
	w.answer( 409, { error : 'changed since it was read: photo', code : 'elements_image_changed', params : [ 'photo' ], field : 'photo', stored : { photo : 'S2' } } );
	const q = asking( w );
	check( 'a label with markup, quotes, a placeholder and a fill in it reaches the question of an image conflict as the text it is', q !== null && q.message === text('/_admin/error/elements_image_changed').replace( '%s', () => ODD ) );
	w.answerAsk('/_admin/common/label/cancel');
	w.forget();
	input.files = [ { name : 'b.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( input, 'change' );
	w.answer( 400, { error : 'not an image field', code : 'elements_image_field', params : [ 'photo' ], field : 'photo' } );
	check( '...and the sentence at the picture field, for a refusal of the upload', w.sentences( d ).length === 1 && w.sentences( d )[0].textContent === text('/_admin/error/elements_image_field').replace( '%s', () => ODD ) );
}

{
	// the stamps cannot be read: said at the picture field, the rest of the record is usable
	const w = gallery();
	const d = w.openRow('one');
	w.answer( 500, null );
	check( 'a failed read of the stamps is said at the picture field and its buttons stay shut', w.sentences( d ).length === 1 && w.sentences( d )[0].textContent.indexOf('500') !== -1 && buttonsOf( d ).every( b => b.disabled === true ) );
	w.type( w.field( d, 'title' ), 'Eins' );
	w.forget();
	w.save( d );
	check( '...and the rest of the record is usable: a save sends the title', w.requests.length === 1 && w.requests[0].payload.fields.title === 'Eins' );
}

{
	// an element made in this session: its stamps come from the elements/get its record asks for, and from the answers of the picture requests
	const w = gallery();
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	w.type( w.field( d, '.uri' ), 'fresh' );
	w.type( w.field( d, 'title' ), 'Frisch' );
	w.forget();
	w.save( d );
	w.answer( 200, { element : { '.uri' : '/gallery/fresh', photo : '', title : 'Frisch', caption : null }, nextUri : '' } );
	const read = w.pending().find( r => r.action === 'elements/get' );
	check( 'the record of an element that was made reads its stamps with an elements/get, and its picture buttons are shut until then', read !== undefined && read.payload.uri === 'fresh' && buttonsOf( d ).every( b => b.disabled === true ) );
	read.answered = true;
	read.callback( { status : 200, responseJSON : stamps( '' ) } );
	const file = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	w.forget();
	file().files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( file(), 'change' );
	check( 'the first upload carries the stamp of a field with no picture - the empty one the get answered', w.requests.length === 1 && w.requests[0].action === 'elements/uploadimage' && w.requests[0].payload.stamp === '' );
	w.answer( 200, { filename : 'elements/gallery/fresh.jpg', url : '/images/x.jpg', stamp : 'U1' } );
	w.forget();
	fire( byClass( byClass( d, 'nino-admin-filefield' )[0], 'nino-admin-btn-danger' )[0], 'click' );
	w.answerAsk('/_admin/elements/confirm/image-remove-title');
	check( '...and the removal after it carries the stamp the upload was answered with', w.requests[0].action === 'elements/removeimage' && w.requests[0].payload.stamp === 'U1' );
}

{
	// the own change is no conflict: a save after an own upload, and a delete after an own upload and an own removal
	const w = gallery();
	const d = w.openRow('one');
	w.answer( 200, stamps( 'S0' ) );
	const file = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	file().files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( file(), 'change' );
	w.answer( 200, { filename : 'elements/gallery/one.jpg', url : '/images/x.jpg', stamp : 'U1' } );
	w.type( w.field( d, 'title' ), 'Eins' );
	w.forget();
	w.save( d );
	check( 'a save after an own upload compares the fields it sends with what the record was drawn from, and sends no picture', w.requests[0].payload.was?.title === 'one' && 'photo' in w.requests[0].payload.fields === false );
	w.answer( 200, { element : { '.uri' : '/gallery/one', photo : 'elements/gallery/one.jpg', title : 'Eins', caption : 'c' }, nextUri : '' } );
	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( 'a delete after an own save and an own upload sends what the server holds after them: the new picture and the new title', w.requests[0].payload.was?.global?.photo === 'elements/gallery/one.jpg' && w.requests[0].payload.was?.locales?.de_DE?.title === 'Eins' );
	w.answer( 500, null );
	w.forget();
	fire( byClass( byClass( d, 'nino-admin-filefield' )[0], 'nino-admin-btn-danger' )[0], 'click' );
	w.answerAsk('/_admin/elements/confirm/image-remove-title');
	w.answer( 200, { filename : null } );
	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( '...and after an own removal the picture is empty in it', w.requests[0].payload.was?.global?.photo === '' );
}

{
	// a field per language: the request carries the stamp of the language on screen, the other language is not touched
	const model = { title : { type : 'string', locale : true }, photo : { type : 'image', locale : true, width : 400, height : 300 } };
	const w = gallery( model, [ { uri : 'one', label : 'one', values : { title : 'one' }, from : {}, global : {}, locales : { de_DE : { title : 'one', photo : 'de.jpg' }, en_US : { title : 'one', photo : 'en.jpg' } } } ] );
	const d = w.openRow('one');
	w.answer( 200, { global : {}, locales : { de_DE : { title : 'one', photo : 'de.jpg' }, en_US : { title : 'one', photo : 'en.jpg' } }, raw : {}, images : { global : {}, locales : { de_DE : { photo : 'SDE' }, en_US : { photo : 'SEN' } } } } );
	const file = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	w.forget();
	file().files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( file(), 'change' );
	check( 'an upload to a field per language carries the stamp of the language on screen', w.requests[0].payload.locale === 'de_DE' && w.requests[0].payload.stamp === 'SDE' );
	w.answer( 200, { filename : 'de2.jpg', url : '/images/de2.jpg', stamp : 'SDE2' } );
	check( '...the answer moves the stamp of that language and leaves the other language\'s alone', w.panel._imageStampOf( 'photo', 'de_DE', 'one' ) === 'SDE2' && w.panel._imageStampOf( 'photo', 'en_US', 'one' ) === 'SEN' && w.panel._find('one')['.element'].locales.en_US.photo === 'en.jpg' );
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	w.forget();
	fire( byClass( byClass( d, 'nino-admin-filefield' )[0], 'nino-admin-btn-danger' )[0], 'click' );
	w.answerAsk('/_admin/elements/confirm/image-remove-title');
	check( '...a removal in the other language carries that language\'s stamp', w.requests[0].payload.locale === 'en_US' && w.requests[0].payload.stamp === 'SEN' );
}

{
	// an answer for an element the person has stepped away from changes nothing of the one on screen; its row is brought up to date
	const w = gallery();
	const d = w.openRow('one');
	w.answer( 200, stamps( 'S0' ) );
	const file = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	file().files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( file(), 'change' );
	const upload = w.requests.at(-1);
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	w.answer( 200, stamps( 'S2' ) );
	const previewOf = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'img' )[0];
	const shown = previewOf().hidden;
	upload.answered = true;
	upload.callback( { status : 200, responseJSON : { filename : 'elements/gallery/one.jpg', url : '/images/one.jpg', stamp : 'U1' } } );
	check( 'a picture answer for an element the person stepped away from leaves the record on screen as it is', w.titleOf( d ) === 'two' && previewOf().hidden === shown && w.panel._imageStampOf( 'photo', 'de_DE', 'two' ) === 'S2' && w.panel._find('two')['.element'].global.photo === '' );
	check( '...and brings the row of that element up to date', w.panel._find('one')['.element'].global.photo === 'elements/gallery/one.jpg' && w.panel._imageStampOf( 'photo', 'de_DE', 'one' ) === 'U1' );
}

{
	// a copy holds no picture stamps and does not carry the picture of the original
	const model = { title : { type : 'string', locale : true }, photo : { type : 'image', width : 400, height : 300 }, flag : { type : 'image', locale : true, width : 40, height : 30 } };
	const rows = [ { uri : 'one', label : 'one', values : { title : 'one' }, from : {}, global : { photo : 'elements/g/one.jpg' }, locales : { de_DE : { title : 'one', flag : 'de.png' }, en_US : { title : 'one EN', flag : 'en.png' } } } ];
	const w = gallery( model, rows );
	const d = w.openRow('one');
	w.answer( 200, { global : { photo : 'elements/g/one.jpg' }, locales : rows[0].locales, raw : {}, images : { global : { photo : 'SP' }, locales : { de_DE : { flag : 'SF' }, en_US : { flag : 'SG' } } } } );
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	check( 'the copy shows no picture of the original and holds no stamp of one', tag( byClass( d, 'nino-admin-filefield' )[0], 'img' ).every( img => img.hidden === true ) && w.panel._globalValues.photo === '' && w.panel._localeValues.de_DE.flag === '' && w.panel._localeValues.en_US.flag === '' && Object.keys( w.panel._imageStamps.global ).length === 0 );
	w.type( w.field( d, '.uri' ), 'dup' );
	w.forget();
	w.save( d );
	w.answer( 200, { element : { '.uri' : '/gallery/dup', photo : '', title : 'one', flag : '' }, nextUri : '' } );
	check( 'no request of the copy carries the filename of the original: not the insert, not the language written after it', JSON.stringify( w.requests.map( r => r.payload ) ).indexOf('one.jpg') === -1 && JSON.stringify( w.requests.map( r => r.payload ) ).indexOf('de.png') === -1 && JSON.stringify( w.requests.map( r => r.payload ) ).indexOf('en.png') === -1 && w.requests.length === 2 );
}

// --- a list that is on its way, and an address the rows do not hold -------------------------------------------------

{
	// where the type is read first (a reload), what the address names is looked for in the list that comes: the last one named, no second list
	const w = world( '#elements/elements/roundtrip/plane' );
	w.panel.init();
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	const before = w.requests.length;
	w.typed( '#elements/elements/roundtrip/saw' );
	check( 'an address that changes while the list of the type is on its way is not asked for: no further request', w.requests.length === before && w.pending().length === 1 && w.pending()[0].action === 'elements/list' );
	w.load( ROWS() );
	check( '...and the last one named is opened from the list that comes', w.dialog() !== null && w.titleOf( w.dialog() ) === 'Säge' && w.requests.every( r => r.action !== 'elements/get' ) );
}

{
	// back to the types while the list is on its way: the list is dropped
	const w = world();
	w.panel.init();
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('roundtrip');
	check( 'a list asked for is on its way', w.panel._listLoading === true );
	const first = w.pending().find( r => r.action === 'elements/list' );
	w.typed( '#elements/elements' );
	first.answered = true;
	first.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( 'the address that goes back to the types drops the list: nothing is left loading, and the answer that comes late draws nothing', w.panel._listLoading === false && w.types.classList.contains('admin-hidden') === false && w.list.classList.contains('admin-hidden') === true && w.dialog() === null && w.ids().length === 0 );
	w.pending().forEach( r => { r.answered = true } );
	w.openType('roundtrip');
	const slow = w.pending().find( r => r.action === 'elements/list' );
	w.typed( '#elements/elements/plain' );
	slow.answered = true;
	slow.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( '...so does the address of another type: the list of the first is not drawn over it', w.panel._currentType === 'plain' && w.ids().length === 0 );
}

{
	// the list that is read once more for an element the rows do not hold
	const open = () => world().start( 'roundtrip', ROWS() );
	const w = open();
	w.forget();
	w.typed( '#elements/elements/roundtrip/nosuch' );
	const reread = w.requests[0];
	w.typed( '#elements/elements/roundtrip' );
	const asked = w.requests.length;
	reread.answered = true;
	reread.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( 'back to the list while the list is read once more for an element that is not there: the list stays, nothing is opened, no notice is drawn and nothing writes the address of that element', w.requests.length === asked && w.dialog() === null && byClass( w.list, 'nino-admin-notice' ).length === 0 && w.h.hash() === '#elements/elements/roundtrip' && w.written.every( entry => entry.indexOf( 'nosuch' ) === -1 ) );

	const v = open();
	v.forget();
	v.typed( '#elements/elements/roundtrip/nosuch' );
	const slow = v.requests[0];
	v.typed( '#elements/elements' );
	slow.answered = true;
	slow.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( '...and back to the types the same: the types stay', v.types.classList.contains('admin-hidden') === false && v.dialog() === null && v.written.every( entry => entry.indexOf( 'nosuch' ) === -1 ) );

	// the person opens another element meanwhile: it is theirs, and the late answer writes nothing over it
	const x = open();
	x.forget();
	x.typed( '#elements/elements/roundtrip/nosuch' );
	const late = x.requests[0];
	x.openRow('saw');
	late.answered = true;
	late.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( 'a slow re-read during which the person opens another element writes the missing address over nothing and closes nothing: the record of that element stays, at its address', x.dialog() !== null && x.titleOf( x.dialog() ) === 'Säge' && x.h.hash() === '#elements/elements/roundtrip/saw' && x.requests.length === 1 && x.within( x.dialog(), x.focused() ) );

	// the re-read fails: said over the list, as the base did
	const y = open();
	y.forget();
	y.typed( '#elements/elements/roundtrip/nosuch' );
	y.answer( 500, { error : 'broken' } );
	check( 'a re-read that fails says so over the list, in the words of the workbench - the element is not taken for missing', y.dialog() === null && byClass( y.list, 'nino-admin-notice' ).length === 1 && byClass( y.list, 'nino-admin-notice' )[0].textContent.indexOf('500') !== -1 && y.panel._listLoading === false );
	const z = open();
	z.forget();
	z.typed( '#elements/elements/roundtrip/nosuch' );
	z.answer( 0, null );
	check( '...so does a request that never got an answer (no status)', byClass( z.list, 'nino-admin-notice' ).length === 1 && z.panel._listLoading === false );
}

{
	// the record that an address of an element that is not there closes: the list is read once more and drawn anew, and the focus is where a closed record sends it
	const reread = ( w ) => { const request = w.pending().find( r => r.action === 'elements/list' ); request.answered = true; request.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } ); w.settle() };

	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('saw');
	w.type( w.field( d, 'title' ), 'Säge, neu' );
	w.forget();
	w.typed( '#elements/elements/roundtrip/nosuch' );
	w.answerAsk('/_admin/common/label/discard');
	check( 'discarding the input of a record for an address of an element that is not there closes it and reads the list once more', w.dialog() === null && w.requests.filter( r => r.action === 'elements/list' ).length === 1 );
	reread( w );
	check( '...and the list that is drawn anew has the focus on the row of the record that was closed, as after the cross', w.dialog() === null && w.h.hash() === '#elements/elements/roundtrip' && w.focused() === w.row('saw') && w.requests.filter( r => r.action === 'elements/list' ).length === 1 );

	// Save in the question: the record is written and closed, the address names nothing
	const v = world().start( 'roundtrip', ROWS() );
	const e = v.openRow('saw');
	v.type( v.field( e, 'title' ), 'Säge, neu' );
	v.forget();
	v.typed( '#elements/elements/roundtrip/nosuch' );
	v.answerAsk('/_admin/common/label/save');
	v.answer( 200, SAVED( 'saw', { title : 'Säge, neu' } ) );
	// The row that was written is read for its cells, then the list for the address
	v.reply( 200, { columns : COLUMNS, elements : [ entry('saw', { global : { price : 3 }, locales : { de_DE : { title : 'Säge, neu', summary : null, body : null } } }) ] } );
	reread( v );
	check( 'Save in that question closes the record and the list that is read after it has the focus on its row', v.dialog() === null && v.focused() === v.row('saw') );

	// No record open and no input: the address alone
	const x = world().start( 'roundtrip', ROWS() );
	x.openRow('saw');
	x.forget();
	x.typed( '#elements/elements/roundtrip/nosuch' );
	reread( x );
	check( 'a record without input is closed by that address as well, and the focus is on its row once the list is drawn', x.dialog() === null && x.focused() === x.row('saw') );

	// The row of the record is not in the list that comes: the search has the focus
	const y = world().start( 'roundtrip', ROWS() );
	y.openRow('saw');
	y.forget();
	y.typed( '#elements/elements/roundtrip/nosuch' );
	const request = y.pending().find( r => r.action === 'elements/list' );
	request.answered = true;
	request.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS().filter( row => row.uri !== 'saw' ) } } );
	y.settle();
	check( '...where that row is gone from the list the focus is in the search', y.dialog() === null && y.focused() === y.search() );

	// The person puts the focus elsewhere while the list is on its way: it stays there
	const u = world().start( 'roundtrip', ROWS() );
	u.openRow('saw');
	u.forget();
	u.typed( '#elements/elements/roundtrip/nosuch' );
	u.newButton().focus();
	reread( u );
	check( 'a focus that the person put on a button over the list while it was read stays there: it is not taken back to the row', u.dialog() === null && u.focused() === u.newButton() );

	// The focus is on nothing and no record was closed: nothing is given the focus
	const t = world().start( 'roundtrip', ROWS() );
	t.forget();
	t.focused().blur();
	t.typed( '#elements/elements/roundtrip/nosuch' );
	reread( t );
	check( 'an address that closes no record leaves the focus where it is, on nothing: neither a row nor the search takes it', t.dialog() === null && t.focused() === null );
}

// --- a refusal of a right, said in the words of the workbench ------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	fire( w.newButton(), 'click' );
	const d = w.dialog();
	w.type( w.field( d, '.uri' ), 'x1' );
	w.type( w.field( d, 'title' ), 'X' );
	w.type( w.field( d, 'price' ), '1' );
	w.save( d );
	w.answer( 403, { error : 'not allowed to add elements of this type', code : 'elements_insert_not_allowed' } );
	check( 'a refusal of a right is said in the line of the bar in the words of the workbench for its code, with no status number', w.lineOf( d ).dataset.state === 'error' && w.lineOf( d ).textContent.indexOf( text('/_admin/error/elements_insert_not_allowed') ) !== -1 && w.lineOf( d ).textContent.indexOf('(403)') === -1 && w.dialog() === d );
}

// --- Reload of a conflict asks nothing more -------------------------------------------------------------------------------

{
	const conflict = ( hide ) => {
		const w = world().start( 'roundtrip', ROWS() );
		const d = w.openRow('saw');
		w.type( w.field( d, 'title' ), 'Säge typed' );
		if( hide === true )
			w.type( w.search(), 'hobel' );
		fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
		w.answerAsk('/_admin/elements/confirm/delete-title');
		w.answer( 409, { error : 'changed', code : 'elements_delete_changed', stored : { global : {}, locales : {} } } );
		w.forget();
		w.answerAsk('/_admin/common/conflict/reload');
		const stored = copy( fixture.stored );
		stored.locales.de_DE.title = 'Säge stored';
		w.answer( 200, { global : stored.global, locales : stored.locales, raw : {}, images : { global : {}, locales : {} } } );
		return { w : w, d : d };
	};
	for( const hide of [ false, true ] ) {
		const { w, d } = conflict( hide );
		check( 'Reload of a delete conflict with unsaved input asks nothing more - the conflict note has said that it drops what was typed'+ ( hide ? ' - and the element is hidden by the search' : '' ), w.asking() === null && w.field( d, 'title' ).value === 'Säge stored' && w.h.dirty.isDirty( [ 'elements' ] ) === false );
	}
}

// --- the columns of a card ---------------------------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const columns = w.directories.at(-1).columns;
	check( 'a card has at most five lines: the name, the identifier, and the first three columns - the others stay in the record', columns.find( c => c.primary === true ).key === 'title' && columns[0].narrow === 'second'
		&& columns.filter( c => c.primary !== true && c.narrow !== false && c.narrow !== 'second' ).map( c => c.key ).join() === 'summary,price,stock' && columns.filter( c => c.narrow === false ).length === 6 );
	const plain = world().start( 'plain', [], [ 'name' ] );
	check( '...where the uri is the name there are four more lines at most, and a table of fewer columns keeps them all', plain.directories.at(-1).columns.every( c => c.narrow !== false ) );
}

// --- a copy counts as unsaved input as soon as its form is drawn, and only while its form is on screen ----------------------------------------------

{
	const make = () => {
		const w = world().start( 'roundtrip', TWO() );
		const d = w.openRow('hammer');
		fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
		return { w : w, d : d };
	};
	const a = make();
	check( 'a copy is unsaved input as soon as its form is drawn - no timer is waited for - and the line says that it is a copy', a.w.h.dirty.isDirty( [ 'elements' ] ) === true && a.w.stateOf( a.d ).textContent.indexOf( said('/_admin/common/savebar/changed') ) !== -1 && a.w.lineOf( a.d ).textContent === text('/_admin/elements/msg/duplicated') );

	fire( a.d, 'keydown', { key : 'Escape', preventDefault : () => {} } );
	check( '...Escape asks about it', a.w.asking() !== null );

	const closed = make();
	closed.w.close( closed.d );
	check( 'the cross of a copy asks, and Discard closes the record with nothing left unsaved', closed.w.asking() !== null && ( closed.w.answerAsk('/_admin/common/label/discard'), closed.w.dialog() === null && closed.w.h.dirty.isDirty( [ 'elements' ] ) === false ) );

	const stepped = make();
	stepped.w.typed( '#elements/elements/roundtrip/saw' );
	check( 'an address that shows another element asks, and Discard shows it with nothing unsaved: what the copy counted does not go over', stepped.w.asking() !== null && ( stepped.w.answerAsk('/_admin/common/label/discard'), stepped.w.dialog() !== null && stepped.w.titleOf( stepped.w.dialog() ) === 'Säge' && stepped.w.h.dirty.isDirty( [ 'elements' ] ) === false ) );
}

// --- the language moves under a record that holds input --------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	const lang = code => { w.h.admin.workLocale.current = code; w.panel._followLocale( code ) };

	w.type( w.field( d, 'stock' ), '6' );
	w.forget();
	lang('en_US');
	check( 'a move of the language under a record that holds input asks about it before the record is drawn in the other language', w.asking() !== null && w.field( d, 'stock' ).value === '6' && tag( d, 'legend' )[1].textContent !== said( '/_admin/elements/label/language', 'English (US)' ) );
	w.answerAsk('/_admin/common/label/cancel');
	check( '...Cancel keeps what was typed', w.asking() === null && w.field( d, 'stock' ).value === '6' );
	lang('en_US');
	w.answerAsk('/_admin/common/label/discard');
	check( '...Discard draws the record in the other language, with nothing unsaved', tag( d, 'legend' )[1].textContent === said( '/_admin/elements/label/language', 'English (US)' ) && w.h.dirty.isDirty( [ 'elements' ] ) === false );
}

// --- a list that was asked before a write and comes after it ---------------------------------------------------------------------

{
	// R1 and R2: the record is closed (R1) or open (R2) when the late list arrives
	const late = ( closed ) => {
		const w = world().start( 'roundtrip', ROWS() );
		w.forget();
		const d = w.openRow('hammer');
		w.h.admin.workLocale.current = 'en_US';
		w.panel._followLocale('en_US');
		const slow = w.requests[0];
		w.type( w.field( d, 'stock' ), '6' );
		w.save( d );
		w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { stock : 6 } ), nextUri : '' } );
		if( closed === true ) {
			w.close( d );
			if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
		}
		slow.answered = true;
		slow.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
		return { w : w, d : d };
	};
	const R1 = late( true );
	const reread1 = R1.w.pending().find( r => r.action === 'elements/list' && r.payload.uri === undefined );
	check( 'a list that was asked before a write of the panel and comes after it is not taken as it is: it is asked for once more', reread1 !== undefined && R1.w.panel._find('hammer')['.element'].global.stock === 6 );
	const answerWith = ( request, rows ) => { if( request !== undefined ) { request.answered = true; request.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : rows } } ) } };
	answerWith( reread1, [ entry( 'hammer', { global : { stock : 6 } } ), entry( 'saw' ), entry( 'plane' ) ] );
	void 0;
	const reopened = R1.w.openRow('hammer');
	check( '...R1: the record opened after it shows the saved value, and its next save compares with it - no conflict against the own write', R1.w.field( reopened, 'stock' ).value === '6' && ( ( () => { R1.w.type( R1.w.field( reopened, 'stock' ), '7' ); R1.w.forget(); R1.w.save( reopened ); return R1.w.requests[0].payload.was?.stock === 6 } )() ) );

	const R2 = late( false );
	const again2 = R2.w.pending().find( r => r.action === 'elements/list' && r.payload.uri === undefined );
	if( again2 !== undefined ) { again2.answered = true; again2.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : [ entry( 'hammer', { global : { stock : 6 } } ), entry( 'saw' ), entry( 'plane' ) ] } } ) }
	check( '...R2: with the record open, the field and the cell of its row say the same value', R2.w.field( R2.d, 'stock' ).value === '6' && R2.w.cells('hammer')[4].textContent === '6' );
}

{
	// R7: an element deleted while a list is on its way does not come back with it
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	const slow = w.requests[0];
	fire( w.buttons('saw')[2], 'click', { currentTarget : w.buttons('saw')[2] } );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 200, {} );
	slow.answered = true;
	slow.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : ROWS() } } );
	check( 'an element deleted while a list is on its way is not in the directory once that list has come: the list is asked for once more', w.ids().join() === 'hammer,plane' && w.pending().some( r => r.action === 'elements/list' ) );
	const reread7 = w.pending().find( r => r.action === 'elements/list' );
	if( reread7 !== undefined ) { reread7.answered = true; reread7.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : [ entry('hammer'), entry('plane') ] } } ) }
	check( '...and the answer of that one is the directory', w.ids().join() === 'hammer,plane' );
}

// --- a delete is compared with what the record showed ------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	const d = w.openRow('hammer');
	w.type( w.field( d, 'title' ), 'Hammer 2' );
	w.save( d );
	// another tab wrote the summary meanwhile: the answer of this save carries it for a field this tab did not write
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, fixture.stored.locales.de_DE, { title : 'Hammer 2', summary : 'Other tab' } ), nextUri : '' } );
	const pulled = w.pending().find( r => r.action === 'elements/list' && r.payload.uri === 'hammer' );
	pulled.answered = true;
	pulled.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : [ entry( 'hammer', { locales : { de_DE : Object.assign( copy( fixture.stored.locales.de_DE ), { title : 'Hammer 2', summary : 'Other tab' } ) } } ) ] } } );
	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	const was = w.requests[0].payload.was;
	check( 'a delete after an own save is compared with what the form showed of the fields this tab did not write - not with another tab\'s value of one - and with what this tab wrote', was?.locales?.de_DE?.summary === fixture.stored.locales.de_DE.summary && was?.locales?.de_DE?.title === 'Hammer 2' && w.field( d, 'summary' ).value === fixture.stored.locales.de_DE.summary );
	w.answer( 409, { error : 'changed', code : 'elements_delete_changed', stored : { global : {}, locales : {} } } );
	check( '...so the server refuses it, and the question is asked', asking( w ) !== null );
}

{
	const w = gallery();
	const d = w.openRow('one');
	w.answer( 200, stamps( 'S0' ) );
	const file = () => tag( byClass( d, 'nino-admin-filefield' )[0], 'input' ).find( el => el.type === 'file' );
	file().files = [ { name : 'a.jpg', size : 1000, type : 'image/jpeg' } ];
	fire( file(), 'change' );
	w.answer( 200, { filename : 'elements/gallery/one.jpg', url : '/images/x.jpg', stamp : 'U1' } );
	const pulled = w.pending().find( r => r.action === 'elements/list' && r.payload.uri === 'one' );
	pulled.answered = true;
	pulled.callback( { status : 200, responseJSON : { columns : [ 'title' ], elements : [ pic( 'one', 'elements/gallery/one.jpg', { locales : { de_DE : { title : 'Other tab', caption : 'c' }, en_US : { title : 'one EN', caption : 'c EN' } } } ) ] } } );
	w.forget();
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( 'a delete after an own upload is compared with the picture this tab uploaded and the title the form showed - another tab\'s title that the row refresh brought is not in it', w.requests[0].payload.was?.global?.photo === 'elements/gallery/one.jpg' && w.requests[0].payload.was?.locales?.de_DE?.title === 'one' );
}

{
	// from the button of a row, with no record open, the row as the list gave it
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	fire( w.buttons('hammer')[2], 'click', { currentTarget : w.buttons('hammer')[2] } );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	check( 'a delete from the button of a row, with no record open, sends the row as the list gave it', JSON.stringify( w.requests[0].payload.was ) === JSON.stringify( { global : fixture.stored.global, locales : fixture.stored.locales } ) );
}

// --- the raw drawer after a save -----------------------------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	const d = w.openRow('hammer');
	fire( byClass( d, 'nino-admin-accordion-button' )[0], 'click' );
	w.answer( 200, { global : {}, locales : {}, raw : { '*' : { price : 9 } }, images : { global : {}, locales : {} } } );
	check( 'the drawer shows the buckets as they were read', JSON.stringify( byClass( d, 'nino-admin-code' ).filter( el => el.readOnly === true ).map( el => el.value ) ).indexOf('9') !== -1 );
	w.type( w.field( d, 'price' ), '10' );
	w.forget();
	w.save( d );
	w.answer( 200, { element : Object.assign( { '.uri' : '/roundtrip/hammer' }, fixture.stored.global, { price : 10 } ), nextUri : '' } );
	const pulled = w.pending().find( r => r.action === 'elements/list' && r.payload.uri === 'hammer' );
	pulled.answered = true;
	pulled.callback( { status : 200, responseJSON : { columns : COLUMNS, elements : [ entry( 'hammer', { global : { price : 10 } } ) ] } } );
	const reread = w.pending().find( r => r.action === 'elements/get' );
	check( 'a drawer that is open when a save is written reads the buckets once more', reread !== undefined && reread.payload.uri === 'hammer' );
	reread.answered = true;
	reread.callback( { status : 200, responseJSON : { global : {}, locales : {}, raw : { '*' : { price : 10 } }, images : { global : {}, locales : {} } } } );
	check( '...and shows the state after the save, not the first one', JSON.stringify( byClass( d, 'nino-admin-code' ).filter( el => el.readOnly === true ).map( el => el.value ) ).indexOf('10') !== -1 );
}

// --- survivors -------------------------------------------------------------------------------------------------------------------------

{
	// a Discard that keeps the owed language would write the discarded values with the next save
	const w = world().start( 'roundtrip', TWO() );
	const d = w.openRow('hammer');
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.type( w.field( d, '.uri' ), 'half' );
	w.save( d );
	w.answer( 200, SAVED( 'half', Object.assign( {}, fixture.stored.global, fixture.stored.locales.de_DE ) ) );
	w.answer( 400, { error : 'refused', code : 'x' } );
	w.close( d );
	w.answerAsk('/_admin/common/label/discard');
	const e = w.openRow('half');
	w.type( w.field( e, 'stock' ), '3' );
	w.forget();
	w.save( e );
	check( 'after a Discard the next save writes the language on screen and no value that was discarded', w.requests.length === 1 && w.requests[0].payload.locale === 'de_DE' );
}

{
	// paying what is owed sends no field the account may not write
	const MODEL2 = { title : { type : 'string', locale : true }, note : { type : 'string', locale : true } };
	const types = [ { type : 'limited', title : 'Limited', count : 1, model : MODEL2, rights : { insert : true, delete : false, update : { title : true, note : false } }, fills : {}, autoincrement : false, nextUri : '' } ];
	const row = { uri : 'x', label : 'X', values : { title : 'X' }, from : {}, global : {}, locales : { de_DE : { title : 'X', note : 'N' }, en_US : { title : 'X EN', note : 'N EN' } } };
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('limited');
	w.reply( 200, { columns : [ 'title' ], elements : [ row ] } );
	const d = w.openRow('x');
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.type( w.field( d, '.uri' ), 'c1' );
	w.save( d );
	w.answer( 200, { element : { '.uri' : '/limited/c1', title : 'X', note : null }, nextUri : '' } );
	w.answer( 400, { error : 'refused', code : 'x' } );
	w.forget();
	w.h.dirty.shortcut( { key : 's', ctrlKey : true, preventDefault : function() {} } );
	check( 'paying the language that is owed sends the fields the account may write and not the others', w.requests.length === 1 && w.requests[0].payload.locale === 'en_US' && JSON.stringify( Object.keys( w.requests[0].payload.fields ) ) === '["title"]' );
}

{
	// the copy is of the element the record shows
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	fire( w.button( d, '/_admin/common/record/next' ), 'click' );
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	check( 'Duplicate in the record makes the copy of the element the record shows - the one it was stepped to - and not of another', w.field( d, '.uri' ) !== undefined && w.field( d, 'title' ).value === 'Säge' );
}

// --- what an account may not write ---------------------------------------------------------------------------

{
	const LOCKED = { title : { type : 'string', locale : true }, price : { type : 'double' } };
	const types = [ { type : 'locked', title : 'Locked', count : 1, model : LOCKED, rights : { insert : false, delete : false, update : { title : true, price : false } }, fills : {}, autoincrement : false, nextUri : '' } ];
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('locked');
	w.reply( 200, { columns : [ 'title' ], elements : [ { uri : 'x', label : 'X', values : { title : 'X' }, from : {}, global : { price : 4 }, locales : { de_DE : { title : 'X' } }, raw : {}, images : { global : {}, locales : {} } } ] } );
	const buttons = Array.from( w.buttons('x') );
	check( 'an account that may neither add nor delete has no copy and no delete button on a row, and no New element', buttons.length === 1 && w.bar() === undefined );
	const d = w.openRow('x');
	w.type( w.field( d, 'title' ), 'Y' );
	const lockedBefore = w.field( d, 'price' ).disabled;
	w.forget();
	w.save( d );
	check( 'a field the account may not write is drawn and locked, and not sent', lockedBefore === true && 'price' in w.requests[0].payload.fields === false && w.requests[0].payload.fields.title === 'Y' );
	check( '...an account that may not delete has no Delete in the record, and one that may not add has no Duplicate', w.button( d, '/_admin/elements/label/delete' ).hidden === true && w.button( d, '/_admin/elements/label/duplicate' ).hidden === true );
	w.answer( 200, { element : { '.uri' : '/locked/x', price : 4, title : 'Y' }, nextUri : '' } );
	check( '...the lock is what it was after a save: the field stays shut, the one that may be written is open', w.field( d, 'price' ).disabled === true && w.field( d, 'title' ).disabled === false );
}

// --- a new element and a copy write what the account may write ------------------------------------------------------------

{
	const MODEL2 = { title : { type : 'string', locale : true }, note : { type : 'string', locale : true }, price : { type : 'double' } };
	const types = [ { type : 'limited', title : 'Limited', count : 1, model : MODEL2, rights : { insert : true, delete : false, update : { title : true, note : false, price : false } }, fills : {}, autoincrement : false, nextUri : '' } ];
	const row = { uri : 'x', label : 'X', values : { title : 'X' }, from : {}, global : { price : 4 }, locales : { de_DE : { title : 'X', note : 'N' }, en_US : { title : 'X EN', note : 'N EN' } } };
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('limited');
	w.reply( 200, { columns : [ 'title' ], elements : [ row ] } );
	fire( w.newButton(), 'click' );
	let d = w.dialog();
	w.type( w.field( d, '.uri' ), 'n1' );
	w.type( w.field( d, 'title' ), 'Neu' );
	w.forget();
	w.save( d );
	check( 'a new element does not send the fields the account may not write: they are drawn and shut, and the insert has the title alone', w.requests.length === 1 && w.requests[0].payload.isNew === true && JSON.stringify( Object.keys( w.requests[0].payload.fields ) ) === '["title"]' );
	w.answer( 200, { element : { '.uri' : '/limited/n1', price : null, title : 'Neu', note : null }, nextUri : '' } );
	w.close( d );
	if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
	d = w.openRow('x');
	fire( w.button( d, '/_admin/elements/label/duplicate' ), 'click' );
	w.type( w.field( d, '.uri' ), 'c1' );
	w.forget();
	w.save( d );
	check( 'the insert of a copy sends no field the account may not write', w.requests.length === 1 && JSON.stringify( Object.keys( w.requests[0].payload.fields ) ) === '["title"]' );
	w.answer( 200, { element : { '.uri' : '/limited/c1', price : null, title : 'X', note : null }, nextUri : '' } );
	check( '...nor does the language written after it', w.requests.length === 2 && w.requests[1].payload.locale === 'en_US' && JSON.stringify( Object.keys( w.requests[1].payload.fields ) ) === '["title"]' );
}

// --- the choices of a reference to the elements of the type itself -----------------------------------------------------------

{
	const TREE = { title : { type : 'string', locale : true }, parent : { type : 'element', elementType : 'tree' } };
	const types = [ { type : 'tree', title : 'Tree', count : 2, model : TREE, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ];
	const node = ( uri, title ) => ( { uri : uri, label : title, values : { title : title, parent : '' }, from : {}, global : { parent : '' }, locales : { de_DE : { title : title }, en_US : {} } } );
	const w = world();
	w.refs.tree = [ { uri : 'a', label : 'A' }, { uri : 'b', label : 'B' } ];
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('tree');
	w.reply( 200, { columns : [ 'title', 'parent' ], elements : [ node('a','A'), node('b','B') ] } );
	w.settle();
	const choices = dlg => Array.from( w.field( dlg, 'parent' ).children ).map( o => o.textContent ).join();
	let d = w.openRow('a');
	check( 'the choices of a reference to the type\'s own elements are the elements of the type', choices( d ).indexOf('A') !== -1 && choices( d ).indexOf('B') !== -1 && choices( d ).indexOf('C') === -1 );
	w.close( d );
	fire( w.newButton(), 'click' );
	d = w.dialog();
	w.type( w.field( d, '.uri' ), 'c' );
	w.type( w.field( d, 'title' ), 'C' );
	w.save( d );
	w.answer( 200, { element : { '.uri' : '/tree/c', parent : '', title : 'C' }, nextUri : '' } );
	w.pending().forEach( r => { r.answered = true } );
	w.close( d );
	if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
	d = w.openRow('b');
	check( '...an element made in the session is among them in the very next record', choices( d ).indexOf('C') !== -1 );
	w.type( w.field( d, 'title' ), 'B2' );
	w.save( d );
	w.answer( 200, { element : { '.uri' : '/tree/b', parent : '', title : 'B2' }, nextUri : '' } );
	const pull = w.pending().find( r => r.action === 'elements/list' && r.payload.uri === 'b' );
	pull.answered = true;
	pull.callback( { status : 200, responseJSON : { columns : [ 'title', 'parent' ], elements : [ Object.assign( node('b','B2'), { label : 'B2' } ) ] } } );
	w.pending().forEach( r => { r.answered = true } );
	w.close( d );
	d = w.openRow('a');
	check( '...a renamed one under its new name', choices( d ).indexOf('B2') !== -1 && choices( d ).split(',').indexOf('B') === -1 );
	w.close( d );
	fire( w.buttons('c')[2], 'click', { currentTarget : w.buttons('c')[2] } );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 200, {} );
	d = w.openRow('a');
	check( '...and a deleted one is gone from them', choices( d ).indexOf('C') === -1 && choices( d ).indexOf('B2') !== -1 );
}

// --- the focus -----------------------------------------------------------------------------------------------------------------

{
	const w = world().start( 'roundtrip', ROWS() );
	const pencil = w.buttons('saw')[0];
	const asked = [];
	const real = w.panel._record.open;
	w.panel._record.open = function( key, how ) { asked.push( { key : key, how : how } ); return real.call( this, key, how ) };
	fire( pencil, 'click', { currentTarget : pencil } );
	check( 'opening by the button of a row passes the button on as the opener, which the focus goes back to when the record is closed', w.dialog() !== null && asked.length === 1 && asked[0].key === 'saw' && asked[0].how.opener === pencil );
	w.close( w.dialog() );
	fire( w.row('plane'), 'click' );
	check( '...opening by the row itself names none', asked.length === 2 && asked[1].how.opener === undefined );
	w.close( w.dialog() );
	const d = w.openRow('saw');
	fire( w.button( d, '/_admin/elements/label/delete' ), 'click' );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	const went = w.h.went.length;
	w.answer( 200, {} );
	if( w.h.went.length > went && w.dialog() === null ) w.back();
	check( 'after a deletion in the record the focus is on the row that took the deleted one\'s place', w.ids().join() === 'hammer,plane' && w.focused() !== null && w.within( w.row('plane'), w.focused() ) );
	fire( w.buttons('hammer')[2], 'click', { currentTarget : w.buttons('hammer')[2] } );
	w.answerAsk('/_admin/elements/confirm/delete-title');
	w.answer( 200, {} );
	check( '...and after the deletion by the red button of a row the focus is on the row that took its place', w.ids().join() === 'plane' && w.focused() !== null && w.within( w.row('plane'), w.focused() ) );
}

// --- the note of a type, and the words of a type are text ----------------------------------------------------------

{
	const MARKUP = '<img src=x onerror=alert(1)>';
	const LOCKED = { title : { type : 'string', locale : true }, price : { type : 'double' } };
	const types = [ { type : 'locked', title : MARKUP, count : 1, model : LOCKED, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' } ];
	moduleEn['/_admin/elements/type/locked/hint'] = 'Not legal advice.';
	const w = world();
	w.panel.init();
	w.answer( 200, { types : types, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	check( 'a title of a type is the text of its row, whatever it holds', tag( w.types, 'img' ).length === 0 && w.typeTexts('locked')[0] === MARKUP );
	w.openType('locked');
	w.reply( 200, { columns : [ 'title' ], elements : [ { uri : 'x', label : MARKUP, values : { title : MARKUP }, from : { title : 'en_US' }, global : { price : 4 }, locales : { de_DE : { title : MARKUP } }, raw : {}, images : { global : {}, locales : {} } } ] } );
	check( 'the note a type brings is a notice at the head of its list, never a paragraph that stands in the page', byClass( w.list, 'nino-admin-notice' )[0]?.textContent === 'Not legal advice.' );
	delete moduleEn['/_admin/elements/type/locked/hint'];
	moduleEn['/_admin/elements/field/locked/price'] = MARKUP;
	const d = w.openRow('x');
	check( 'the name of the type, the cell of the table, the title of the element, its address and the name of a field are text', tag( w.list, 'img' ).length === 0 && tag( d, 'img' ).length === 0 && byClass( w.list, 'nino-admin-contextbar-title' )[0].textContent === MARKUP
		&& w.titleOf( d ) === MARKUP && w.field( d, 'title' ).value === MARKUP && words( w.field( d, 'price' ).closest('label').children[0] ).indexOf( MARKUP ) === 0 );
	check( '...and the record has no note of the type: it stands over the list', byClass( d, 'nino-admin-notice' ).length === 0 );
	delete moduleEn['/_admin/elements/field/locked/price'];
}

// --- an address that is a key, and one that is a word -----------------------------------------------------------------

{
	const odd = () => [ entry('@new', { locales : { de_DE : { title : 'At new', summary : null, body : null } } }), entry('new', { locales : { de_DE : { title : 'New', summary : null, body : null } } }), entry('hammer') ];
	const w = world().start( 'roundtrip', odd() );
	const d = w.openRow('@new');
	check( 'the element whose uri reads @new is written as its key, %40new, and the form that makes one as the word', w.h.hash() === '#elements/elements/roundtrip/%40new' && w.titleOf( d ) === 'At new' && w.subtitleOf( d ) === '/roundtrip/@new' );
	w.close( d );
	w.typed( '#elements/elements/roundtrip/new' );
	check( 'an element called new is an element: opened as that, never as a blank form', w.dialog() !== null && w.titleOf( w.dialog() ) === 'New' && w.panel._isNew === false );
	w.close( w.dialog() );
	w.typed( '#elements/elements/roundtrip/@new' );
	check( '...@new is the form that makes an element', w.titleOf( w.dialog() ) === text('/_admin/elements/label/add') && w.panel._isNew === true );
	w.close( w.dialog() );
	if( w.asking() !== null ) w.answerAsk('/_admin/common/label/discard');
	w.typed( '#elements/elements/roundtrip/%40new' );
	check( '...and %40new opens the element @new: a save writes THAT element and makes no second one', w.titleOf( w.dialog() ) === 'At new' && w.panel._currentUri === '@new' && w.panel._isNew === false );
}

// --- two windows: what was read is sent as the stamp, and is moved by what a save of the field wrote ----------------------

{
	const w = world().start( 'roundtrip', [ entry('win', { global : { category : null }, locales : { de_DE : Object.assign( copy( fixture.stored.locales.de_DE ), { body : '<p>Stored form.</p>' } ) } }) ] );
	const d = w.openRow('win');
	w.type( w.field( d, 'price' ), '9.5' );
	w.type( w.field( d, 'category' ), 'books' );
	w.editors.at(-1).value = '<p>Typed form.</p>';
	w.forget();
	w.save( d );
	check( 'the stamp of a field is what the server held, never what its control holds: the number as a number, a select the server holds nothing of as null, the html in its stored form and not the one typed', w.requests.length === 1
		&& Object.keys( w.requests[0].payload.fields ).join() === 'price,category,body' && w.requests[0].payload.fields.price === 9.5 && w.requests[0].payload.fields.body === '<p>Typed form.</p>'
		&& Object.keys( w.requests[0].payload.was ?? {} ).join() === 'price,category,body' && w.requests[0].payload.was?.price === 9 && w.requests[0].payload.was?.category === null && w.requests[0].payload.was?.body === '<p>Stored form.</p>' );
	// the save went well, and another window changed the stock meanwhile: the answer of the save shows it
	w.answer( 200, SAVED( 'win', Object.assign( {}, fixture.stored.global, { price : 9.5, category : 'books', stock : 77 }, fixture.stored.locales.de_DE, { body : '<p>Typed form.</p>' } ) ) );
	w.type( w.field( d, 'stock' ), '8' );
	w.type( w.field( d, 'price' ), '11' );
	w.forget();
	w.save( d );
	check( 'after a save the stamp has moved for the fields that save sent and for no other: the price is what the answer said, the stock is what its control was drawn from - though the answer showed another window\'s 77', w.requests.length === 1
		&& Object.keys( w.requests[0].payload.was ?? {} ).join() === 'price,stock' && w.requests[0].payload.was?.price === 9.5 && w.requests[0].payload.was?.stock === 4 );
}

{
	// the stamp of a record that is drawn once more is what its controls are drawn from
	const w = world().start( 'roundtrip', ROWS() );
	const d = w.openRow('hammer');
	w.h.admin.workLocale.current = 'en_US';
	w.panel._followLocale('en_US');
	w.h.admin.workLocale.current = 'de_DE';
	w.panel._followLocale('de_DE');
	w.type( w.field( d, 'stock' ), '9' );
	w.forget();
	w.save( d );
	check( 'a record that is drawn once more takes its stamps from what it is drawn from: the stock the record shows', w.requests.length === 1 && w.requests[0].payload.was?.stock === 4 );
}

// --- a list that fails, a list in another language, and the rest ------------------------------------------------------------

{
	const w = world();
	w.panel.init();
	w.answer( 200, { types : TYPES, locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.openType('roundtrip');
	w.reply( 500, null );
	check( 'a list that cannot be read says so in place of the table, under the way back to the types, which stays', byClass( w.list, 'nino-admin-error' ).length === 1 && byClass( w.list, 'nino-admin-back-link' ).length === 1 && w.list.classList.contains('admin-hidden') === false );
	fire( byClass( w.list, 'nino-admin-back-link' )[0], 'click' );
	check( '...and the way back shows the types', w.types.classList.contains('admin-hidden') === false && w.h.hash() === '#elements' );
}

{
	// the list was read in another language than the workbench edits content in at present: showing it asks once more
	const w = world().start( 'roundtrip', ROWS() );
	w.h.admin.workLocale.current = 'en_US';
	w.forget();
	fire( byClass( w.list, 'nino-admin-back-link' )[0], 'click' );
	w.forget();
	w.typed( '#elements/elements/roundtrip' );
	check( 'the type opened once more is read in the language of the workbench', w.requests[0].action === 'elements/list' && w.requests[0].payload.locale === 'en_US' );
}

{
	// a type that was deleted or changed on the other tab of the panel: its cache is dropped, the picker is read once more
	const w = world().start( 'roundtrip', ROWS() );
	w.forget();
	w.panel.invalidate();
	check( 'a write of a type drops what the panel cached: the elements on screen are gone, the types are asked for once more when the panel is shown', w.list.children.length === 0 && w.panel._rows.length === 0 && w.panel._ready === false );
}

// --- the hint of a field ------------------------------------------------------------------------------------------------

{
	// A type may say a sentence about a field. The form says it behind the (?) at the name of the field, as it says every sentence about
	// a field, and the control is described by it - also while the field is refused. It is never a line under the field
	const WORDS = { date : 'About the date', kind : 'About the kind', count : 'About the count', moment : 'About the moment', flag : 'About the flag', text : 'About the text', photo : 'About the photo', body : 'About the body', tags : 'About the tags', maker : 'About the maker', makers : 'About the makers' };
	const model = {
		date : { type : 'date', required : true, hint : WORDS.date },
		kind : { type : 'string', options : [ 'first', 'second' ], hint : WORDS.kind },
		count : { type : 'integer', hint : WORDS.count },
		moment : { type : 'datetime', hint : WORDS.moment },
		flag : { type : 'boolean', hint : WORDS.flag },
		text : { type : 'string', maxlength : 50, hint : WORDS.text },
		photo : { type : 'image', alt : 'caption', hint : WORDS.photo },
		caption : { type : 'string', locale : true },
		body : { type : 'string', html : true, required : true, hint : WORDS.body },
		tags : { type : 'array', hint : WORDS.tags },
		maker : { type : 'element', elementType : 'roundtrip', hint : WORDS.maker },
		makers : { type : 'element', elementType : 'roundtrip', multiple : 5, hint : WORDS.makers },
		bare : { type : 'string' },
	};
	const HINTED = { type : 'hinted', title : 'Hinted', count : 0, model : model, rights : { insert : true, delete : true, update : {} }, fills : {}, autoincrement : false, nextUri : '' };

	const w = world();
	w.panel.init();
	w.answer( 200, { types : [ HINTED ], locales : [ 'de_DE', 'en_US' ], selectedLocale : 'de_DE' } );
	w.forget();
	w.openType('hinted');
	w.load( [], [ 'date' ] );
	fire( w.newButton(), 'click' );
	const d = w.dialog();

	const tokens = el => String( el.attributes['aria-describedby'] ?? '' ).split(/\s+/).filter( token => token !== '' );
	const helps = () => byClass( d, 'nino-admin-help-text' );
	/** The sentence of the (?) that says the words: the element that holds them, once */
	const helpOf = words => { const found = helps().filter( el => el.textContent === words ); return found.length === 1 ? found[0] : null };
	const buttonOf = words => { const sentence = helpOf( words ); return sentence === null ? null : byClass( sentence.parentNode, 'nino-admin-help-button' )[0] ?? null };
	const control = key => key === 'photo' ? byClass( byClass( d, 'nino-admin-filefield' )[0], 'nino-admin-btn-secondary' )[0] : w.field( d, key );
	// A date and a time, a file button and its name, are one group, which the sentence describes: the group the control stands in counts, as for a screen reader it names the control
	const described = ( key, words ) => {
		const sentence = helpOf( words );
		if( sentence === null || sentence.id.indexOf('nino-admin-help-') !== 0 )
			return false;
		for( let up = control( key ); up !== null && up !== undefined && up !== d; up = key === 'moment' || key === 'photo' ? up.parentNode : null )
			if( tokens( up ).includes( sentence.id ) )
				return true;
		return false;
	};
	const keys = Object.keys( WORDS );
	const altWords = w.h.ui.format( text('/_admin/elements/help/image-alt'), w.panel._fieldLabel('caption') );
	const photoWords = WORDS.photo+ ' '+ altWords;

	check( 'a field the type gives a hint has the (?) at its name, and the sentence of the hint is behind it - a date, a moment, a choice, a number, a switch, a text, a rich text, a list of texts, a reference, a list of references',
		[ 'date', 'moment', 'kind', 'count', 'flag', 'text', 'body', 'tags', 'maker', 'makers' ].every( key => helpOf( WORDS[key] ) !== null && buttonOf( WORDS[key] ) !== null ) );
	check( '...and the control is described by that sentence, by its help id - the date, the moment (by its group), the choice, the number, the switch, the text', [ 'date', 'moment', 'kind', 'count', 'flag', 'text' ].every( key => described( key, WORDS[key] ) ) );
	check( '...so is the list of texts and the list of references, through its store, and the reference too', [ 'tags', 'maker', 'makers' ].every( key => described( key, WORDS[key] ) ) );
	check( '...and so is the text box of a rich text, through its editor', helpOf( WORDS.body ) !== null && w.editors[0].marks.filter( one => typeof one.describedBy === 'string' ).pop()?.describedBy === helpOf( WORDS.body )?.id );
	check( 'a picture that is given an alt text says the hint and then the sentence about the alt text, in the one (?), and its file field is described by it', helpOf( photoWords ) !== null && described( 'photo', photoWords ) );
	check( 'a field with no hint has no (?) of its own, unless it is the alt text of a picture or the uri; the model\'s hint is no line under any field', byClass( d, 'nino-admin-help-button' ).length === keys.length + 2 /* the alt text, the uri */ && tokens( w.field( d, 'bare' ) ).every( token => token.indexOf('nino-admin-help-') !== 0 )
		&& tag( d, 'small' ).concat( byClass( d, 'nino-admin-field-note' ), byClass( d, 'nino-admin-hint' ) ).every( el => keys.every( key => el.textContent.indexOf( WORDS[key] ) === -1 ) ) );

	// a save that is refused: the sentence of the refusal first, the help behind it
	const editor = w.editors[0];
	const marked = () => editor.marks.filter( one => typeof one.describedBy === 'string' ).pop()?.describedBy;
	w.forget();
	w.save( d );
	const dateHelp = helpOf( WORDS.date )?.id;
	check( 'a refused field is described by its sentence and then by the help, and both are on screen', w.sentences( d ).some( el => el.id === 'elements-error-date' ) && tokens( w.field( d, 'date' ) ).join() === [ 'elements-error-date', dateHelp ].join() && w.field( d, 'date' ).attributes['aria-invalid'] === 'true' );
	check( '...so is a rich text, in its text box', marked() === 'elements-error-body '+ helpOf( WORDS.body )?.id );
	w.type( w.field( d, 'date' ), '2026-05-01' );
	check( 'a field that is put right is described by its help alone', tokens( w.field( d, 'date' ) ).join() === dateHelp && w.field( d, 'date' ).attributes['aria-invalid'] === undefined );
	editor.value = '<p>x</p>';
	w.save( d );
	check( '...and so is the rich text, once it is accepted', w.sentences( d ).some( el => el.id === 'elements-error-body' ) === false && marked() === helpOf( WORDS.body )?.id );
}

// --- text is text -------------------------------------------------------------------------------------------------------

const script = fs.readFileSync( path.join( __dirname, '../_admin/Nino/Modules/Elements/assets/admin.js' ), 'utf8' );
check( 'what an element holds is put on screen as text or as the value of a control: the script assigns no markup to anything but to empty it', ( script.match( /\.innerHTML\s*=\s*(?!'')\S/g ) || [] ).length === 0 );
check( '...and no image url is built under a /uploads directory: a stored image lives under /images', /(?:asset|public)Url\(\s*'\/uploads\//.test( script ) === false && /publicUrl\(\s*'\/images\/'\+ state\.value\s*\)/.test( script ) === true );

check( 'every shipped word this suite compares with is a fill that is not empty, with a place for each param it is filled with', compared.size > 10 && [ ...compared ].every( ( [ key, params ] ) => text( key ).trim() !== '' && text( key ).split( '%s' ).length > params ) );

// --- the words are in both languages ---------------------------------------------------------------------------------------

const used = new Set( ( script.match( /'\/_admin\/elements\/[a-z0-9\/-]+'/g ) || [] ).map( key => key.slice( 1, -1 ) ).filter( key => key.slice( -1 ) !== '/' && /^\/_admin\/elements\/(label|help|note|msg|error|expect|confirm|row|none|no-match|no-match-types|empty)(\/|$)/.test( key ) ) );
const missing = [ ...used ].filter( key => ( key in moduleEn ) === false || ( key in moduleDe ) === false );
check( 'every word of the panel is a fill in English and in German'+ ( missing.length === 0 ? '' : ' - not '+ missing.join(', ') ), used.size > 40 && missing.length === 0 );
check( 'every sentence of a conflict says what happened in English and in German, and tells nobody to do it once more', [ '/_admin/error/elements_changed', '/_admin/error/elements_delete_changed', '/_admin/error/elements_image_changed' ].every( key => moduleEn[key] !== undefined && moduleDe[key] !== undefined && !/once more|noch einmal/.test( moduleEn[key]+ moduleDe[key] ) ) );
check( 'every address the panel wrote or drew - the types, a type, an element, a new one - is read back by the router as the same screen and the same parts', codec.written.length > 4 && codec.mismatches.length === 0
	&& codec.written.some( written => ( typeof written.parts[1] === 'object' && String( written.parts[1] ) === '@new' ) ) && codec.written.some( written => written.parts.length === 2 && written.parts[1] !== '@new' ) );

done();
