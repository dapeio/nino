/**
 *	Nino											A compact filesystembased php framework
 *	nino-ui-directory-js-smoke.js	DOM-light checks for the standard directory of the workbench:
 *																Nino.adminUi.directory() and what it is made of -
 *																filterBar( { filters, collapse } ), table( { filters, rowFilter,
 *																state, onState, cell } ) and its handle, the counter of a field,
 *																and the three blocks a record is read with (readLine(),
 *																messageBox(), imageFrame()).
 *
 *																Pinned: the order of the toolbar (category, search, filters)
 *																whatever order a caller gives them in; the button of a narrow
 *																screen that counts the selects that narrow the list; that the
 *																selects are applied by the directory, together with the search,
 *																and that the choice of the rows outlives them; that what a
 *																person chose (search, selects, sort, page) is told and is taken
 *																back when the directory is drawn again; the order of the rows
 *																across the pages, which a record walks; the kinds of cell; the
 *																page of 25 for a table of pictures and of 50 for any other;
 *																that nothing a row holds is ever set as markup.
 *
 *	Usage: node tests/nino-ui-directory-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, load, documentOf, element, findAll, fire, markupWrites, source } = require( './harness.js' );

const hasClass = ( el, name ) => String( el.className ).split(/\s+/).indexOf( name ) !== -1;
const tag = ( root, name ) => findAll( root, el => el.tagName === name.toUpperCase() );
const byClass = ( root, name ) => findAll( root, el => hasClass( el, name ) );
// The sentence of the card of an empty list: the box's own text, beside the icon and a title
const sentenceOf = root => byClass( root, 'nino-admin-empty' )[0].textContent;

function world( extra, window ) {

	const page = element('div');
	const doc = documentOf( page );
	const Nino = { events : { bindCallback : function() {} }, content : { getText : function( key ) { return key } } };

	doc.body = element('body');
	doc.documentElement = { lang : 'en' };

	const sandbox = { console : console, document : doc, Nino : Nino };

	Object.assign( sandbox, extra ?? {} );
	sandbox.window = Object.assign( { Nino : Nino, matchMedia : function() { return { matches : false } } }, window ?? {} );
	load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

	return { ui : Nino.adminUi, page : page, doc : doc };
}

// The rows of the table that are drawn, by their key
/**
 *	Whether the rule of the stylesheet that makes what a cell holds a box of the line - so that the sign "›" that a row opens stands on the line of the name -
 *	reaches a cell, asked of the selector the stylesheet has: td, the classes it is not, the sign among its children. Read from the stylesheet, applied to the
 *	cell a table drew; a selector of another shape is no answer and fails the check
 */
function lineRule() {

	const sheet = source('_admin/assets/style.css').replace( /\/\*[\s\S]*?\*\//g, '' );
	const rule = /([^{}]*\.nino-admin-row-chev\) > :not\(\.nino-admin-row-chev\))\s*\{([^}]*)\}/.exec( sheet );

	if( rule === null || /display:\s*inline-block/.test( rule[2] ) === false )
		return null;

	const parts = /^\s*:where\(\.nino-admin\) \.nino-admin-table td((?::not\(\.[\w-]+\))*):has\(> \.nino-admin-row-chev\) > :not\(\.nino-admin-row-chev\)\s*$/.exec( rule[1] );

	if( parts === null )
		return null;

	const not = Array.from( parts[1].matchAll( /:not\(\.([\w-]+)\)/g ) ).map( m => m[1] );

	return cell => cell.tagName === 'TD' && cell.children.some( c => hasClass( c, 'nino-admin-row-chev' ) ) && not.every( name => hasClass( cell, name ) === false );
}

const shown = mount => findAll( mount, el => el.tagName === 'TR' && el.dataset.row !== undefined ).map( el => el.dataset.row );
const sorter = ( mount, key ) => findAll( mount, el => el.tagName === 'TH' && el.dataset.key === key )[0];

console.log('Standard directory - filterBar, table, directory, and the blocks of a record\n');


// --- the filter bar: more selects, and the button of a narrow screen -----------------------------

{
	const w = world();
	const changes = [];
	const bar = w.ui.filterBar( {
		filter : { id : 'cat', label : 'Group', options : [ { value : '', label : 'All groups' }, { value : 'a', label : 'A' } ], value : '', onChange : v => changes.push( [ 'cat', v ] ) },
		search : { label : 'Search things', onInput : v => changes.push( [ 'q', v ] ) },
		filters : [
			{ id : 'f1', label : 'State', options : [ { value : '', label : 'All' }, { value : 'x', label : 'X' } ], value : '', onChange : v => changes.push( [ 'f1', v ] ) },
			{ id : 'f2', label : 'Kind', options : [ { value : '', label : 'All' }, { value : 'y', label : 'Y' } ], value : '', onChange : v => changes.push( [ 'f2', v ] ) },
		],
		collapse : { label : 'Filters' },
	} );

	check( 'the bar draws the select of the category, the search, then the further selects, in the order they are given',
		bar.el.children.slice( 0, 4 ).map( el => el.tagName+ ':'+ ( el.id || el.attributes['aria-label'] ) ).join('|') === 'SELECT:cat|INPUT:Search things|SELECT:f1|SELECT:f2' );
	check( 'every select is named for a screen reader and answers with its own value',
		bar.selects.length === 3 && bar.selects.every( el => String( el.attributes['aria-label'] ) !== '' ) && ( () => { bar.selects[1].value = 'x'; fire( bar.selects[1], 'change' ); return changes.pop().join() === 'f1,x' } )() );

	check( 'a collapsed bar has one button, after the selects, closed, named by the caller, that says how many selects narrow the list',
		bar.toggle !== null && bar.toggle.tagName === 'BUTTON' && bar.toggle.attributes['aria-expanded'] === 'true' && bar.el.dataset.collapsible === 'true' );
	check( '...it counts the selects that hold another value than their first option, and no number for none',
		( () => { bar.selects[1].value = ''; fire( bar.selects[1], 'change' ); return bar.toggle.dataset.active === '0' && byClass( bar.toggle, 'nino-admin-filterbar-count' )[0].hidden === true } )()
		&& ( () => { bar.selects[0].value = 'a'; bar.selects[2].value = 'y'; fire( bar.selects[0], 'change' ); fire( bar.selects[2], 'change' ); return bar.toggle.dataset.active === '2' && byClass( bar.toggle, 'nino-admin-filterbar-count' )[0].textContent === '2' } )() );
	check( '...and a select that narrows is not left out of sight: the bar opens by itself', bar.el.dataset.open === 'true' );
	fire( bar.toggle, 'click' );
	check( 'the button closes and opens the selects, and says so (aria-expanded)', bar.el.dataset.open === 'false' && bar.toggle.attributes['aria-expanded'] === 'false' );

	const plain = w.ui.filterBar( { search : { label : 's' }, filters : [ { id : 'x', label : 'x', options : [ { value : '', label : 'a' } ] } ] } );
	check( 'a bar without `collapse` has no button and keeps its selects in view', plain.toggle === null && plain.el.dataset.collapsible === undefined );
}


// --- the cells ---------------------------------------------------------------

const ROWS = [];
for( let i = 1; i <= 60; i++ ) {
	const key = 'r'+ String( i ).padStart( 2, '0' );
	ROWS.push( {
		key : key,
		name : 'Item '+ i,
		group : i % 3 === 0 ? 'b' : 'a',
		state : i % 4 === 0 ? 'off' : 'on',
		size : 100 + i,
		thumb : i % 5 === 0 ? '' : '/images/'+ key+ '.jpg',
		alts : [ { locale : 'de_DE', label : 'DE', name : 'Deutsch', ok : i % 2 === 0 }, { locale : 'en_US', label : 'EN', name : 'English (US)', ok : i % 7 !== 0 } ],
		length : 790 + i,
		text : 'A long text of the row '+ i+ ' that does not fit in a line',
		when : '2026-11-'+ String( 1 + ( i % 28 ) ).padStart( 2, '0' )+ ' 10:00:00',
	} );
}

const COLUMNS = [
	{ key : 'thumb', label : 'Preview', cell : 'thumb' },
	{ key : 'name', label : 'Name', type : 'string' },
	{ key : 'alts', label : 'Alt text', cell : 'locales', words : { ok : 'has one', missing : 'is missing' } },
	{ key : 'size', label : 'Size', type : 'integer' },
	{ key : 'length', label : 'Length', cell : 'limit', limit : () => 800, over : 'Too long', type : 'integer' },
	{ key : 'text', label : 'Text', cell : 'clamp', max : '12rem' },
	{ key : 'when', label : 'Date', cell : 'date', type : 'date' },
	{ key : 'state', label : 'State', cell : 'badge', render : undefined },
];

{
	const w = world();
	const mount = element('div');
	const markupBefore = markupWrites.length;

	const pictures = w.ui.table( { mount : mount, columns : COLUMNS, rows : ROWS, rowKey : 'key', labels : { search : 'Search', empty : 'none', noMatch : 'no match' } } );

	const first = findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0];
	const cells = first.children;

	const picture = byClass( cells[0], 'nino-admin-thumb' )[0];
	check( 'a picture is a frame of one size with the picture in it, no name of its own (the name stands in the cell beside it), loaded when it comes near',
		picture !== undefined && tag( picture, 'img' )[0].src === '/images/r01.jpg' && tag( picture, 'img' )[0].alt === '' && tag( picture, 'img' )[0].loading === 'lazy' );
	const noPicture = byClass( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r05' )[0], 'nino-admin-thumb' )[0];
	check( 'a thing with no picture has the sign of "none" in the same frame', hasClass( noPicture, 'is-none' ) && tag( noPicture, 'img' ).length === 0 && tag( noPicture, 'svg' ).length === 1 );

	const bad = world();
	const m2 = element('div');
	bad.ui.table( { mount : m2, columns : [ { key : 'thumb', label : 'P', cell : 'thumb' } ], rows : [ { key : 'a', thumb : 'javascript:alert(1)' }, { key : 'b', thumb : 'data:text/html,<b>' }, { key : 'c', thumb : 'https://example.org/x.png' }, { key : 'd', thumb : 'data:image/png;base64,AAAA' } ], rowKey : 'key', labels : {} } );
	const ctl = element('div');
	bad.ui.table( { mount : ctl, columns : [ { key : 'thumb', label : 'P', cell : 'thumb' } ], rows : [ { key : 'a', thumb : '/images/a\n.png' }, { key : 'b', thumb : '/images/\u0000x.png' }, { key : 'c', thumb : '/images/ok.png' } ], rowKey : 'key', labels : {} } );
	check( 'an address with a line break or a control character in it is none', tag( ctl, 'img' ).map( el => el.src ).join('|') === '/images/ok.png' );
	check( 'an address that is no picture - a script, a document - is none; the web and an image given as data are pictures',
		tag( m2, 'img' ).map( el => el.src ).join('|') === 'https://example.org/x.png|data:image/png;base64,AAAA' && byClass( m2, 'is-none' ).length === 2 );

	// A mark of the cell `locales`: its label, its state, whether it carries the dash, and the word it says for a reader
	const markOf = badge => badge.children.filter( c => c.tagName === '#TEXT' ).map( c => c.textContent ).join('')+ '|'+ badge.dataset.state+ '|'+ ( badge.children.some( c => c.attributes['aria-hidden'] === 'true' ) ? 'dash' : '' )+ '|'+ byClass( badge, 'nino-admin-sr-only' ).map( c => c.textContent.trim() ).join();
	const states = byClass( cells[2], 'nino-admin-badge' );
	check( 'the state in each language is one badge for each: the language that has its value is its label alone, the one that has none carries a dash, and each says its state as a word for a reader; the name of the language is its tooltip, and what it says',
		states.map( markOf ).join('~') === 'DE|warn|dash|is missing~EN|ok||has one' && states[0].title === 'Deutsch: is missing' && states[1].title === 'English (US): has one' );
	check( '...the dash is a picture to a reader and the word for the reader is a text of its own, in the class that hides it from the eye alone',
		states[0].children.filter( c => c.attributes['aria-hidden'] === 'true' ).map( c => c.textContent.trim() ).join() === '–' && byClass( states[0], 'nino-admin-sr-only' ).length === 1 && byClass( states[0], 'nino-admin-sr-only' )[0].attributes['aria-hidden'] === undefined );
	check( '...and wraps where there are many languages, so that nothing is cut', hasClass( byClass( cells[2], 'nino-admin-localestates' )[0], 'nino-admin-localestates' ) && hasClass( cells[2], 'nino-admin-table-cell-locales' ) );

	check( 'a number column has its cells and its head at the right', hasClass( cells[3], 'nino-admin-table-num' ) && hasClass( sorter( mount, 'size' ), 'nino-admin-table-num' ) );
	check( 'a number against a limit reads "791 / 800" and is not marked below it', byClass( cells[4], 'nino-admin-table-limit' )[0].textContent === '791 / 800' && byClass( cells[4], 'nino-admin-table-limit' )[0].dataset.over === undefined );
	const over = byClass( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r20' )[0], 'nino-admin-table-limit' )[0];
	check( '...exactly at the limit it is not over', byClass( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r10' )[0], 'nino-admin-table-limit' )[0].textContent === '800 / 800' && byClass( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r10' )[0], 'nino-admin-table-limit' )[0].dataset.over === undefined );
	check( '...over it the cell says so in a word as well as in its colour', over.dataset.over === 'true' && byClass( over, 'nino-admin-badge' )[0].textContent === 'Too long' );

	const clamped = byClass( cells[5], 'nino-admin-table-clamp' )[0];
	check( 'a text that is one line is cut by an ellipsis, in the width the column gives, and is whole in its tooltip', clamped.title === ROWS[0].text && clamped.style['--nino-admin-clamp'] === '12rem' && clamped.textContent === ROWS[0].text );

	check( 'a date is written as the workbench writes a moment', cells[6].textContent === w.ui.dateText( ROWS[0].when ) && cells[6].textContent !== ROWS[0].when );
	check( 'a badge is the word of the value', byClass( cells[7], 'nino-admin-badge' )[0] !== undefined && byClass( cells[7], 'nino-admin-badge' )[0].textContent === 'on' );

	check( 'a picture and the states of the languages are heads that are words and no buttons - no order is made of them',
		tag( sorter( mount, 'thumb' ), 'button' ).length === 0 && tag( sorter( mount, 'alts' ), 'button' ).length === 0 && tag( sorter( mount, 'name' ), 'button' ).length === 1 );

	// What the search reads is what a cell shows
	const search = findAll( mount, el => el.tagName === 'INPUT' )[0];
	search.value = 'deutsch ✓';
	fire( search, 'input' );
	check( 'the search reads the cell as it is shown - the state of a language by the name of the language', pictures.rows().length === 30 && pictures.rows()[0].key === 'r02' );
	search.value = w.ui.dateText( '2026-11-05 10:00:00' );
	fire( search, 'input' );
	check( '...and a date as it is written', pictures.rows().length > 0 && pictures.rows().every( row => w.ui.dateText( row.when ) === w.ui.dateText( '2026-11-05 10:00:00' ) ) );

	check( 'nothing a row holds was written as markup', markupWrites.length === markupBefore );

	// Markup in every cell is shown as the letters it is
	const hostile = '<img src=x onerror=alert(1)>';
	const m3 = element('div');
	w.ui.table( { mount : m3, columns : [ { key : 'a', label : 'a', cell : 'clamp' }, { key : 'b', label : 'b', cell : 'badge' }, { key : 'c', label : 'c', cell : 'limit', limit : () => 1, over : hostile }, { key : 'd', label : 'd', cell : 'locales', words : { ok : hostile, missing : hostile } } ],
		rows : [ { key : 'x', a : hostile, b : { text : hostile, state : 'warn' }, c : 5, d : [ { label : hostile, name : hostile, ok : false } ] } ], rowKey : 'key', labels : {} } );
	check( 'a value that spells markup is shown as text in every kind of cell', tag( m3, 'img' ).length === 0 && markupWrites.length === markupBefore && byClass( m3, 'nino-admin-table-clamp' )[0].textContent === hostile );
}


// --- a cell with a value that is empty keeps the mark of an empty cell, a cell of a kind does not ------------------------

{
	const w = world();
	const mount = element('div');

	w.ui.table( { mount : mount, columns : [
		{ key : 'a', label : 'A', render : function( value ) { return element('span') } },
		{ key : 'b', label : 'B' },
		{ key : 'c', label : 'C', cell : 'thumb' },
	], rows : [ { key : 'x', a : '', b : '', c : '' } ], rowKey : 'key', labels : {} } );

	const cells = findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'x' )[0].children;

	check( 'the cell of an empty value is marked as empty whether it shows an element or text - as a table that has no kinds of cell has always drawn it - and a picture frame is not marked', hasClass( cells[0], 'is-empty' ) && hasClass( cells[1], 'is-empty' ) && hasClass( cells[2], 'is-empty' ) === false );

	let thrown = null;

	try {
		w.ui.table( { mount : element('div'), columns : [ { key : 'a', label : 'A', cell : 'nothing' } ], rows : [ { key : 'x', a : 1 } ], rowKey : 'key', labels : {} } );
	} catch( error ) {
		thrown = error.name;
	}

	check( 'a kind of cell that is none is an error of the caller, and `text` is the value as text', thrown === 'TypeError' && w.ui._cell( { key : 'a', cell : 'text' }, { a : 5 } ).text === '5' );

	// Every kind the table draws - the cases of the switch of _cell() in the script - is named as code in the guide's section of the directory, under its heading
	const script = source('_admin/assets/Nino.admin.js');
	const drawer = script.slice( script.indexOf('_cell : function(') );
	const kinds = Array.from( drawer.slice( 0, drawer.indexOf('\n\t\t},') ).matchAll( /case '([a-z]+)':/g ) ).map( match => match[1] );
	const guide = source('docs/admin-ui.md');
	const section = guide.slice( guide.indexOf('\n### The directory\n') ).split( /\n#{1,3} /, 2 )[1] ?? '';

	check( 'the guide names every kind of cell the table draws, and each of them is drawn without an error'+ ( kinds.length === 0 ? ' - no kind found' : '' ), kinds.length > 0 && kinds.every( kind => section.includes( '`'+ kind+ '`' ) && ( () => {
		try {
			w.ui._cell( { key : 'v', cell : kind, limit : () => 5 }, { v : kind === 'locales' ? [] : '2026-11-01' } );
			return true;
		} catch( error ) {
			return false;
		}
	} )() ) );
}


// --- the table: the selects, the state, the order of the rows ------------------------

{
	const w = world();
	const mount = element('div');
	const told = [];
	const cat = { id : 'cat', label : 'Group', options : [ { value : '', label : 'All' }, { value : 'a', label : 'A' }, { value : 'b', label : 'B' } ], value : '' };
	let group = '';
	cat.onChange = v => { group = v; handle.refilter() };

	const handle = w.ui.table( {
		mount : mount, columns : [ { key : 'name', label : 'Name', type : 'string' }, { key : 'size', label : 'Size', type : 'integer' } ], rows : ROWS, rowKey : 'key',
		labels : { search : 'Search', empty : 'none', noMatch : 'no match', range : '%s to %s of %s' },
		filter : cat, filters : [ { id : 'state', label : 'State', options : [ { value : '', label : 'All' } ] } ],
		select : { actions : [] },
		rowFilter : row => group === '' || row.group === group,
		onState : s => told.push( s ),
	} );

	const toolbar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	check( 'the toolbar of a table with selects is the one bar: the category, the search, the further selects', toolbar.children.map( el => el.tagName ).join() === 'SELECT,INPUT,SELECT' && hasClass( toolbar, 'nino-admin-table-toolbar--filtered' ) );
	check( 'a table of 60 rows pages by 50 and says where it is in the words the caller gave', shown( mount ).length === 50 && byClass( mount, 'nino-admin-table-range' )[0].textContent === '1 to 50 of 60' );
	check( 'the rows the table leaves are all of them, in the order they have, across the pages', handle.rows().length === 60 && handle.rows()[55].key === 'r56' );

	group = 'b';
	handle.refilter();
	check( 'the caller\'s rowFilter narrows the rows and the table starts again at the first page', shown( mount ).length === 20 && handle.rows().length === 20 && handle.state().page === 1 );

	group = '';
	handle.refilter();
	const size = findAll( mount, el => el.tagName === 'SELECT' && hasClass( el, 'nino-admin-table-size' ) )[0];
	size.value = '100';
	fire( size, 'change' );
	told.length = 0;

	// Sorted, and moved to the second page
	handle.setRows( ROWS );
	fire( tag( sorter( mount, 'size' ), 'button' )[0], 'click' );
	fire( tag( sorter( mount, 'size' ), 'button' )[0], 'click' );
	check( 'a sort is told, with its direction', told.length === 2 && told[1].sort.key === 'size' && told[1].sort.dir === -1 );
	check( 'the rows in order are the sorted ones: the largest first', handle.rows()[0].key === 'r60' && handle.rows()[59].key === 'r01' );

	const m2 = element('div');
	const t2 = w.ui.table( { mount : m2, columns : [ { key : 'name', label : 'Name', type : 'string' } ], rows : ROWS, rowKey : 'key', labels : { search : 's' }, pageSize : 25, pageSizes : [ 25, 50 ], state : { sort : { key : 'name', dir : -1 }, page : 2, pageSize : 25 }, query : 'item', onState : s => told.push( s ) } );
	check( 'a table drawn again with the state it had is as it was: the sort, the search, the size of the page and the page',
		JSON.stringify( t2.state() ) === JSON.stringify( { query : 'item', sort : { key : 'name', dir : -1 }, page : 2, pageSize : 25 } ) && shown( m2 ).length === 25 );
	t2.reveal( 'r01' );
	check( 'reveal() brings the page the row is on to the screen, by the order the table has, and says so', t2.state().page !== 2 || shown( m2 ).indexOf( 'r01' ) !== -1 );
	check( '...a row that is in the rows and not among those shown is not revealed', t2.reveal( 'nope' ) === false );
	t2.focusRow( 'r01' );
	check( 'focusRow() gives the row the focus - a row that holds no control is no stop of the Tab key, and takes it all the same', findAll( m2, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0].focused === true );

	// Keep: the rows are taken without going back, and the choice of the rows that are still there stays
	const m3 = element('div');
	const t3 = w.ui.table( { mount : m3, columns : [ { key : 'name', label : 'Name', type : 'string' } ], rows : ROWS, rowKey : 'key', labels : { search : 's' }, pageSize : 25, pageSizes : [ 25, 50 ], select : { actions : [] } } );
	const box = tag( findAll( m3, el => el.tagName === 'TR' && el.dataset.row === 'r02' )[0], 'input' )[0];
	box.checked = true;
	fire( box, 'click' );
	fire( byClass( m3, 'nino-admin-table-step' )[1], 'click' );
	t3.setRows( ROWS.filter( r => r.key !== 'r30' ), { keep : true } );
	check( 'setRows( rows, { keep : true } ) stays on the page and keeps the choice of the rows that are still there', t3.state().page === 2 && t3.selected().join() === 'r02' );
	t3.setRows( ROWS.filter( r => r.key !== 'r02' ) );
	check( '...and without keep the table is at the first page and the row that is gone is no longer chosen', t3.state().page === 1 && t3.selected().length === 0 );
}

// A table of pictures pages by 25, every other by 50
{
	const w = world();
	const a = element('div');
	const b = element('div');
	w.ui.table( { mount : a, columns : [ { key : 'thumb', label : 'P', cell : 'thumb' }, { key : 'name', label : 'N' } ], rows : ROWS, rowKey : 'key', labels : {} } );
	w.ui.table( { mount : b, columns : [ { key : 'name', label : 'N' } ], rows : ROWS, rowKey : 'key', labels : {} } );
	check( 'a table with a column of pictures pages by 25, one without by 50', shown( a ).length === 25 && shown( b ).length === 50
		&& findAll( a, el => hasClass( el, 'nino-admin-table-size' ) )[0].children.map( o => o.value ).join() === '25,50,100' );
}


// --- the directory ----------------------------------------------------------------

function directoryOver( extra, windowExtra ) {

	const w = world( undefined, windowExtra );
	const mount = element('div');
	const states = [];
	const options = Object.assign( {
		mount : mount, columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : undefined,
		labels : { search : 'Search items', empty : 'No items yet.', noMatch : 'No item found.', filter : 'Filters' },
		category : { id : 'cat', label : 'Group', value : '', options : [ { value : '', label : 'All groups' }, { value : 'a', label : 'A' }, { value : 'b', label : 'B' } ], match : ( row, value ) => value === '' || row.group === value },
		filters : [
			{ id : 'state', label : 'State', value : '', options : [ { value : '', label : 'All states' }, { value : 'on', label : 'On' }, { value : 'off', label : 'Off' } ], match : ( row, value ) => value === '' || row.state === value },
			{ id : 'pic', label : 'Picture', value : '', options : [ { value : '', label : 'All' }, { value : 'none', label : 'None' } ], match : ( row, value ) => value === '' || row.thumb === '' },
		],
		select : { actions : [ { key : 'x', label : 'Do', run : () => {} } ] },
		onState : s => states.push( s ),
	}, extra ?? {} );

	const directory = w.ui.directory( options );

	directory.setRows( ROWS );

	return { w, mount, directory, states };
}

{
	const { mount, directory, states } = directoryOver();
	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	const selects = tag( bar, 'select' );

	check( 'the directory draws in one order: the category, the search, the filters, the select of the sort of a card - and, on a narrow screen, the button of the filters',
		bar.children.map( el => el.tagName+ ( el.id !== '' && el.id.indexOf('nino-admin-table-sort-') !== 0 ? '#'+ el.id : '' ) ).join() === 'SELECT#cat,INPUT,SELECT#state,SELECT#pic,SELECT,BUTTON' && bar.dataset.collapsible === 'true' );
	check( 'the table has the box to choose rows by, in the head and in every row, and the paging of 25 for a table with pictures',
		byClass( mount, 'nino-admin-table-select' ).length > 20 && ( () => { const d = directoryOver( { columns : COLUMNS.slice( 0, 4 ) } ); return shown( d.mount ).length === 25 } )() );

	const toldBefore = states.length;
	selects[0].value = 'b';
	fire( selects[0], 'change' );
	check( 'a change of the category is told as one: the state that comes is the one with the category', states.length === toldBefore + 1 && states[states.length - 1].category === 'b' );
	check( 'the category narrows the rows - by the directory, not by the caller', shown( mount ).length === 20 && directory.rows().every( row => row.group === 'b' ) );

	// What match() is asked with: every value the select holds, the first option - "all" - included, so that the caller answers true for it
	const asked = [];
	directoryOver( { category : { id : 'cat2', label : 'Group', value : '', options : [ { value : '', label : 'All groups' }, { value : 'a', label : 'A' } ], match : ( row, value ) => { asked.push( value ); return value === '' || row.group === value } }, filters : [] } );
	check( 'match() of the category is asked with the value of its first option - "all" - as well, which is the empty string', asked.length > 0 && asked.every( value => value === '' ) );


	selects[1].value = 'off';
	fire( selects[1], 'change' );
	check( '...and a filter narrows what is left, the two together', directory.rows().every( row => row.group === 'b' && row.state === 'off' ) && directory.rows().length === 5 );

	const search = tag( bar, 'input' )[0];
	search.value = 'item 12';
	fire( search, 'input' );
	check( '...and the search narrows what is left of that', directory.rows().length === 1 && directory.rows()[0].key === 'r12' );

	check( 'what a person chose is told with every choice: the search, the selects, the sort and the page', states[states.length - 1].query === 'item 12' && states[states.length - 1].category === 'b' && states[states.length - 1].filters.state === 'off' && states[states.length - 1].filters.pic === '' );
	check( '...and is what state() answers, to be given to a directory that is drawn again',
		JSON.stringify( directory.state() ) === JSON.stringify( states[states.length - 1] ) && directory.state().sort.key === '' );

	const again = directoryOver( { state : directory.state() } );
	check( 'a directory drawn again with that state shows the same rows, with the selects, the search and the button as they were',
		again.directory.rows().length === 1 && tag( byClass( again.mount, 'nino-admin-table-toolbar' )[0], 'select' ).map( el => el.value ).join('|') === 'b|off||' && tag( byClass( again.mount, 'nino-admin-table-toolbar' )[0], 'input' )[0].value === 'item 12'
		&& byClass( again.mount, 'nino-admin-table-toolbar' )[0].dataset.open === 'true' );
}

{
	const { mount, directory } = directoryOver();
	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];

	// The choice of the rows outlives the selects that hide them
	const box = tag( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r03' )[0], 'input' )[0];
	box.checked = true;
	fire( box, 'click' );
	tag( bar, 'select' )[0].value = 'a';
	fire( tag( bar, 'select' )[0], 'change' );
	check( 'a select that changes the rows gives up the choice of the set that was: what is chosen is always in view, so no action reaches a row a select hides', directory.selected().length === 0 && directory.rows().every( row => row.key !== 'r03' ) );
	const again = tag( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0], 'input' )[0];
	again.checked = true;
	fire( again, 'click' );
	fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' );
	check( 'a page of the same rows keeps it', directory.selected().join() === 'r01' );
	const search2 = tag( byClass( mount, 'nino-admin-table-toolbar' )[0], 'input' )[0];
	search2.value = 'item 1';
	fire( search2, 'input' );
	check( 'a search is another set of rows and gives the choice up as well: the rule is the directory\'s', directory.selected().length === 0 );
	search2.value = '';
	fire( search2, 'input' );
	directory.clearSelection();
	check( 'clearSelection() takes it away', directory.selected().length === 0 );
	check( 'the directory answers the order of the rows to walk: the ones shown, across the pages', directory.rows().length === 40 && directory.rows()[39].key === 'r59' );

	// Reaching a row on the second page
	check( 'reveal() brings the page of a row to the screen, and focusRow() brings it and gives it the focus', directory.reveal( 'r58' ) === true && shown( mount ).indexOf( 'r58' ) !== -1 && directory.focusRow( 'r01' ) === true && findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0].focused === true );
	check( '...a row the selects hide is not reached', directory.reveal( 'r03' ) === false && directory.focusRow( 'r03' ) === false );

	// A row that was changed
	const changed = ROWS.map( row => row.key === 'r01' ? Object.assign( {}, row, { name : 'Renamed' } ) : row );
	directory.update( changed, 'r01' );
	const tr = findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0];
	check( 'update() takes the rows where the directory stands - same page - and the changed row is drawn anew and marked as fresh', findAll( tr, el => el.textContent === 'Renamed' ).length === 1 && hasClass( tr, 'is-fresh' ) && directory.state().page === 1 );

	// The slot of a notice, loading and failing
	directory.notice( 'This does not exist.' );
	check( 'a notice stands over the table and is taken away with an empty word', byClass( mount, 'nino-admin-notice' ).length === 1 && byClass( mount, 'nino-admin-notice' )[0].textContent === 'This does not exist.' );
	directory.notice('');
	check( '...', byClass( mount, 'nino-admin-notice' ).length === 0 );

	directory.loading( 'Items are loading ...' );
	const loading = byClass( mount, 'nino-admin-loading' )[0];
	check( 'while it loads the sentence stands in place of the table and the place says it is busy', loading.textContent === 'Items are loading ...' && byClass( mount, 'nino-admin-directory-body' )[0].attributes['aria-busy'] === 'true' && tag( mount, 'table' ).length === 0 );
	directory.setRows( ROWS );
	check( 'the rows come in as the table, with what the person chose still chosen', tag( mount, 'table' ).length === 1 && byClass( mount, 'nino-admin-directory-body' )[0].attributes['aria-busy'] === undefined && tag( byClass( mount, 'nino-admin-table-toolbar' )[0], 'select' )[0].value === 'a' );

	directory.fail( 500, null, 'Failed to load.' );
	check( 'a load that failed stands in place of the table, as the workbench says an error', byClass( mount, 'nino-admin-error' ).length === 1 && tag( mount, 'table' ).length === 0 );
}

{
	// No category, no filters: the toolbar is the search alone and has no button
	const w = world();
	const mount = element('div');
	const directory = w.ui.directory( { mount : mount, columns : [ { key : 'name', label : 'Name' } ], rowKey : 'key', labels : { search : 'Search', empty : 'none', noMatch : 'no' } } );
	directory.setRows( ROWS.slice( 0, 3 ) );
	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	check( 'a directory with no category and no filter draws the search, and the select of the sort of a card behind the button - and nothing else', bar.children.map( el => el.tagName ).join() === 'INPUT,SELECT,BUTTON' && byClass( bar, 'nino-admin-table-sortby' ).length === 1 );
	const unsorted = w.ui.directory( { mount : element('div'), columns : [ { key : 'name', label : 'Name', sortable : false } ], rowKey : 'key', labels : { search : 'Search' } } );
	unsorted.setRows( ROWS.slice( 0, 3 ) );
	check( '...a directory none of whose columns is sorted has the search alone, and no button for selects it has not', ( () => { const only = byClass( unsorted.el, 'nino-admin-table-toolbar' )[0]; return only.children.length === 1 && only.children[0].tagName === 'INPUT' && only.dataset.collapsible === undefined } )() );
	directory.setRows( [] );
	check( 'a directory with no rows says that there are none, in the sentence of the caller', sentenceOf( mount ) === 'none' );
	{
		const iconed = element('div');
		const card = w.ui.directory( { mount : iconed, columns : [ { key : 'name', label : 'Name' } ], rowKey : 'key', rows : [], emptyIcon : 'mail', labels : { search : 'Search', empty : 'none', emptyTitle : 'Nothing', noMatch : 'no match' } } );
		const drawn = svg => JSON.stringify( svg.children.map( part => [ part.tagName, part.attributes ] ) );
		const svgOf = box => findAll( box, el => el.tagName === 'SVG' )[0];
		const box = () => byClass( iconed, 'nino-admin-empty' )[0];

		check( 'a directory hands the icon and the title of its empty list to the table: the card has them, and the sentence of the caller', drawn( svgOf( box() ) ) === drawn( w.ui.icon('mail') ) && byClass( box(), 'nino-admin-none-title' )[0].textContent === 'Nothing' && sentenceOf( iconed ) === 'none' );

		card.setRows( ROWS.slice( 0, 3 ) );
		card.setRows( [] );

		check( '...and keeps them where rows come in and are taken away', drawn( svgOf( box() ) ) === drawn( w.ui.icon('mail') ) && byClass( box(), 'nino-admin-none-title' ).length === 1 );
	}
}



// --- the cards: the rows of a directory under 40 rem, from the same columns -------------------------

const CARD_COLUMNS = [
	{ key : 'thumb', label : 'Preview', cell : 'thumb' },
	{ key : 'when', label : 'Date', cell : 'date', type : 'date' },
	{ key : 'name', label : 'Name', type : 'string', primary : true },
	{ key : 'alts', label : 'Alt text', cell : 'locales' },
	{ key : 'text', label : 'Text', cell : 'clamp', narrow : 'second' },
	{ key : 'size', label : 'Size', type : 'integer', narrow : false },
	{ key : 'state', label : '', type : 'string' },
];

function cardsOver( extra ) {

	const w = world();
	const mount = element('div');
	const opened = [];
	const options = Object.assign( {
		mount : mount, columns : CARD_COLUMNS, rowKey : 'key',
		labels : { search : 'Search', empty : 'None yet.', noMatch : 'No match.', sortBy : 'Sort by', sortNone : 'As listed', sortUp : '%s, up', sortDown : '%s, down' },
		select : { label : 'Choose the rows of the page', actions : [ { key : 'x', label : 'Do', run : () => {} } ] },
		actions : row => [ w.ui.iconButton( 'eye', 'Open '+ row.key, () => {}, { small : true } ), w.ui.iconButton( 'trash-2', 'Delete '+ row.key, () => {}, { small : true, danger : true } ) ],
		onOpen : row => opened.push( row.key ),
	}, extra ?? {} );
	const directory = w.ui.directory( options );

	directory.setRows( ROWS );

	return { w, mount, directory, opened };
}

{
	const { mount, directory, opened } = cardsOver();
	const tr = findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0];
	const kinds = tr.children.filter( el => el.dataset.card !== undefined ).map( el => el.dataset.card );

	check( 'a row is drawn once, from the columns, and each cell says what it is in a card: the picture, the name the column names, the second line, the lines, and what is left out',
		kinds.join() === 'thumb,line,primary,line,second,omit,line' );
	check( '...a line says the word of its column; the name, the second line and a column with no word say none',
		tr.children.filter( el => el.dataset.card !== undefined ).map( el => el.dataset.label ?? '' ).join() === ',Date,,Alt text,,,' );

	const first = cardsOver( { columns : CARD_COLUMNS.map( c => Object.assign( {}, c, { primary : undefined } ) ) } );
	const plain = findAll( first.mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0];
	check( '...where no column says it is the name, the first that is no picture and no group of badges is', plain.children.filter( el => el.dataset.card === 'primary' ).length === 1 && plain.children.find( el => el.dataset.card === 'primary' ).textContent.indexOf('2026') !== -1 );

	check( 'the table keeps its roles - table, row, cell - as attributes, so that a screen reader that no longer takes the table for one still hears each entry as a row of cells',
		tag( mount, 'table' )[0].attributes.role === 'table' && tr.attributes.role === 'row' && tr.children.every( el => el.attributes.role === 'cell' ) && tag( mount, 'tbody' )[0].attributes.role === 'rowgroup' );

	const name = tr.children.find( el => el.dataset.card === 'primary' );
	const foot = tr.children.find( el => hasClass( el, 'nino-admin-table-actions' ) );
	const reaches = lineRule();
	check( 'the rule that makes what a cell holds a box of the line, so that the sign stands on the line of the name, reaches the cell of the name - a name with a line under it among them - and not the cell of the buttons', reaches !== null && reaches( name ) === true && reaches( foot ) === false );
	check( 'the sign that the card opens ends the name, and the cell of the buttons holds the buttons alone, each with its name',
		byClass( name, 'nino-admin-row-chev' ).length === 1 && byClass( foot, 'nino-admin-row-chev' ).length === 0 && tag( foot, 'button' ).map( b => b.attributes['aria-label'] ).join() === 'Open r01,Delete r01' );

	fire( tr, 'click' );
	fire( tag( foot, 'button' )[0], 'click', { target : tag( foot, 'button' )[0] } );
	check( 'the whole card opens the row, and a press on one of its buttons is the button\'s and nothing else', opened.join() === 'r01' );

	const box = byClass( tr, 'nino-admin-table-check' )[0];
	box.checked = true;
	fire( box, 'click', { shiftKey : false } );
	check( 'the box that chooses the row stays on the card, and the bar over the cards says how many are chosen, as over the table',
		directory.selected().join() === 'r01' && byClass( mount, 'nino-admin-table-selection' ).length === 1 && hasClass( byClass( mount, 'nino-admin-table-selection' )[0], 'nino-admin-hidden' ) === false );
	check( '...and the box of the head has its words beside it, for the strip over the cards: a label that is the target as well',
		byClass( tag( mount, 'thead' )[0], 'nino-admin-table-selecttext' )[0].textContent === 'Choose the rows of the page' && byClass( tag( mount, 'thead' )[0], 'nino-admin-table-selectcell' )[0].children.some( el => hasClass( el, 'nino-admin-table-selecttext' ) ) );
}

{
	const { mount, directory } = cardsOver();
	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	const sortby = byClass( bar, 'nino-admin-table-sortby' )[0];

	check( 'a card has no head to sort by: the select "Sort by" has the order of the list and every column that is sorted by its head, up and down - and no picture, no states of languages, no column with no word',
		sortby.attributes['aria-label'] === 'Sort by' && sortby.children.map( o => o.value ).join() === ',when:up,when:down,name:up,name:down,text:up,text:down,size:up,size:down'
		&& sortby.children[0].textContent === 'As listed' && sortby.children[1].textContent === 'Date, up' && sortby.children[4].textContent === 'Name, down' );

	sortby.value = 'size:down';
	fire( sortby, 'change' );
	check( 'a choice of the select orders the rows as the head would, and is told as what the person chose', directory.rows()[0].key === 'r60' && directory.state().sort.key === 'size' && directory.state().sort.dir === -1 );

	fire( sorter( mount, 'name' ).children[0], 'click' );
	check( '...and a sort by a head - a wide screen - is what the select says, whoever set it', sortby.value === 'name:up' );

	sortby.value = '';
	fire( sortby, 'change' );
	check( '...the first option is the order the rows come in', directory.state().sort.key === '' && directory.rows()[0].key === 'r01' );
	check( 'the select does not narrow the list: the button of the filters does not count it and the bar is not held open by it',
		bar.dataset.collapsible === 'true' && ( () => { sortby.value = 'size:up'; fire( sortby, 'change' ); return byClass( bar, 'nino-admin-filterbar-toggle' )[0].dataset.active === '0' && bar.dataset.open === 'false' } )() );

	const again = cardsOver( { state : directory.state() } );
	check( '...and a directory drawn again with its state shows the order in the select - which is no filter: no count on the button, the bar closed', byClass( again.mount, 'nino-admin-table-sortby' )[0].value === 'size:up'
		&& byClass( again.mount, 'nino-admin-filterbar-toggle' )[0].dataset.active === '0' && byClass( again.mount, 'nino-admin-table-toolbar' )[0].dataset.open === 'false' );
}

{
	// The states are the table's: nothing yet, nothing found, loading, a failed load
	const { mount, directory } = cardsOver();
	directory.setRows( [] );
	check( 'cards with no rows say that there are none, in the sentence of the caller, and draw no card', sentenceOf( mount ) === 'None yet.' && hasClass( byClass( mount, 'nino-admin-table-scroll' )[0], 'nino-admin-hidden' ) );
	directory.setRows( ROWS );
	const search = findAll( mount, el => el.tagName === 'INPUT' && el.type === 'search' )[0];
	search.value = 'no such row';
	fire( search, 'input' );
	check( '...and a search that finds none says so, and the cards are gone with the rows', sentenceOf( mount ) === 'No match.' && shown( mount ).length === 0 );
	directory.loading( 'Loading ...' );
	check( '...loading is a sentence in place of the cards', byClass( mount, 'nino-admin-loading' )[0].textContent === 'Loading ...' && tag( mount, 'table' ).length === 0 );
}

{
	// A table that is no card is as it was drawn: no cards, no roles, no select of the sort
	const w = world();
	const mount = element('div');
	w.ui.table( { mount : mount, columns : COLUMNS, rows : ROWS, rowKey : 'key', labels : { search : 'Search' }, actions : row => [ w.ui.button( 'Edit', () => {}, { small : true } ) ], onRowClick : () => {} } );
	check( 'a table that is not asked for cards has none of it: no role of its own, no mark on its cells, no select to sort by, no class of cards',
		tag( mount, 'table' )[0].attributes.role === undefined && findAll( mount, el => el.dataset !== undefined && el.dataset.card !== undefined ).length === 0 && byClass( mount, 'nino-admin-table-sortby' ).length === 0
		&& byClass( mount, 'nino-admin-table--cards' ).length === 0 && byClass( mount, 'nino-admin-table-scroll--cards' ).length === 0 );
	const row = findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r01' )[0];
	check( '...the rule of the line does not reach it: the sign in the cell of the buttons stays where it stood', lineRule() !== null && lineRule()( row.children[row.children.length - 1] ) === false );
	check( '...and the sign that its row opens stands in the cell of the buttons, as it did', byClass( row.children[row.children.length - 1], 'nino-admin-row-chev' ).length === 1 );
}

{
	// Under 40 rem the cell of the buttons of a table sticks to the right edge only while the columns before it keep their room
	const watchers = [];
	const w = world( { ResizeObserver : class { constructor( fn ) { this.fn = fn; this.gone = false; watchers.push( this ) } observe( el ) { this.seen = el } disconnect() { this.gone = true } } } );
	const mount = element('div');
	const t = w.ui.table( { mount : mount, columns : [ { key : 'name', label : 'Name' }, { key : 'size', label : 'Size', type : 'integer' } ], rows : ROWS.slice( 0, 3 ), rowKey : 'key', labels : {}, actions : () => [] } );
	const frame = byClass( mount, 'nino-admin-table-scroll' )[0];
	const heads = tag( mount, 'thead' )[0].children[0].children;
	const measure = ( width, name, actions ) => { frame.clientWidth = width; heads[0].offsetWidth = name; heads[2].offsetWidth = actions };

	measure( 353, 180, 186 );
	watchers[0].fn();
	check( 'where the first column and the buttons do not both fit in the frame the cell of the buttons rolls with the rest - 180 px and 186 px in 353 px', hasClass( frame, 'is-roll' ) === true );
	measure( 353, 148, 123 );
	watchers[0].fn();
	check( '...where they do it sticks - 148 px and 123 px in 353 px - and a frame that was drawn wider is measured again', hasClass( frame, 'is-roll' ) === false );
	measure( 0, 180, 186 );
	watchers[0].fn();
	check( '...a table that is not shown has no layout and keeps what it had', hasClass( frame, 'is-roll' ) === false );
	check( '...the frame is the one that is watched', watchers[0].seen === frame );
	// The box of the rows stands before the first column: it is part of what must have its room beside the buttons
	const boxMount = element('div');
	w.ui.table( { mount : boxMount, columns : [ { key : 'name', label : 'Name' } ], rows : ROWS.slice( 0, 3 ), rowKey : 'key', labels : {}, actions : () => [], select : { actions : [] } } );
	const boxFrame = byClass( boxMount, 'nino-admin-table-scroll' )[0];
	const boxHeads = tag( boxMount, 'thead' )[0].children[0].children;
	boxFrame.clientWidth = 300; boxHeads[0].offsetWidth = 33; boxHeads[1].offsetWidth = 148; boxHeads[2].offsetWidth = 123;
	watchers[1].fn();
	check( '...the box of the rows counts with the first column: 33 + 148 px beside 123 px do not fit in 300 px', hasClass( boxFrame, 'is-roll' ) === true );
	t.destroy();
	check( '...and a table that is taken away stops watching its frame', watchers[0].gone === true );

	const card = cardsOver();
	const cardFrame = byClass( card.mount, 'nino-admin-table-scroll' )[0];
	cardFrame.clientWidth = 353;
	tag( card.mount, 'thead' )[0].children[0].children.forEach( th => { th.offsetWidth = 200 } );
	card.directory.setRows( ROWS );
	check( 'a card never sticks, whatever its widths: where a table of the same widths would roll, the frame of the cards is not marked', hasClass( cardFrame, 'is-roll' ) === false );
}


// --- a table of cards where it does not fit its frame ----------------------------------------------
// The document has no layout: the widths are given, as a page would measure them - the room of the frame, the width the table needs as a table, and (as the class decides)
// what the frame and the box around it report as their scroll width

{
	const watchers = [];
	const reads = { table : 0, frame : 0 };
	const frames = [];
	const world2 = ( withFrames = false ) => world(
		{ ResizeObserver : class { constructor( fn ) { this.fn = fn; this.seen = []; this.gone = false; watchers.push( this ) } observe( el ) { this.seen.push( el ) } disconnect() { this.gone = true } } },
		Object.assign( { getComputedStyle : node => ( { overflowX : node.overflowX ?? 'visible' } ) }, withFrames === true ? { requestAnimationFrame : fn => frames.push( fn ), cancelAnimationFrame : () => {} } : {} ) );

	/*	A frame that is `room` wide holding a table that needs `need`. `held` is a frame that the box around it holds to the width of the table (a flex row), so that the frame does
		not roll and the box does; `foreign` a box that rolls for a reason that is not the table. In cards the table is as wide as the room	*/
	const lay = ( over, room, need, how = {} ) => {

		const define = ( el, name, get ) => Object.defineProperty( el, name, { configurable : true, get : get } );

		if( how.held === true ) {
			define( over.frame, 'clientWidth', () => over.is() ? room : need );
			define( over.frame, 'scrollWidth', () => { reads.frame++; return over.is() ? room : need } );
			define( over.box, 'clientWidth', () => room );
			define( over.box, 'scrollWidth', () => over.is() ? room : need + 16 );
		}
		else {
			define( over.frame, 'clientWidth', () => room );
			define( over.frame, 'scrollWidth', () => { reads.frame++; return over.is() ? room : Math.max( room, need ) } );
			define( over.box, 'clientWidth', () => room );
			define( over.box, 'scrollWidth', () => how.foreign === true ? room + 300 : room );
		}

		define( over.table, 'offsetWidth', () => { reads.table++; return over.is() ? room : Math.max( room, need ) } );
	};

	// A table of cards in a box that scrolls sideways; the box is the one the frame has around it. kind: 'cards' (table( { cards } )), 'plain' (table()), 'directory'
	const open = ( kind = 'cards', withFrames = false ) => {

		const w = world2( withFrames );
		const box = element('div');
		const mount = element('div');
		box.overflowX = 'auto';
		box.appendChild( mount );

		const options = { mount : mount, columns : CARD_COLUMNS, rows : ROWS, rowKey : 'key', labels : { search : 'Search', sortBy : 'Sort by' }, actions : () => [] };
		const over = { w, box, mount };

		if( kind === 'directory' )
			over.handle = w.ui.directory( options );
		else if( kind === 'plain' )
			over.handle = w.ui.table( Object.assign( options, { columns : COLUMNS } ) );
		else
			over.handle = w.ui.table( Object.assign( options, { cards : true } ) );

		over.watcher = watchers[watchers.length - 1];
		over.holder = kind === 'directory' ? byClass( mount, 'nino-admin-table-wrap' )[0] : mount;
		over.frame = byClass( mount, 'nino-admin-table-scroll' )[0];
		over.table = tag( mount, 'table' )[0];
		over.is = () => hasClass( over.holder, 'is-cards' );
		over.setRows = rows => over.handle.setRows( rows );

		return over;
	};

	// The table fits its frame: it is a table
	const fits = open();
	lay( fits, 800, 742 );
	fits.setRows( ROWS );
	check( 'a directory whose table fits its frame is a table: the mount is not marked', fits.is() === false );

	// The table does not fit: cards, and the table is a table where the frame has the width it needed, with no jump on the way
	const over = open();
	lay( over, 800, 742 );
	over.setRows( ROWS );
	lay( over, 600, 742 );
	over.watcher.fn();
	check( '...where its table would roll sideways in the frame the mount is marked `is-cards`, which the stylesheet makes cards of', over.is() === true && hasClass( over.holder, 'nino-admin-table-wrap' ) );

	const before = reads.table + reads.frame;
	lay( over, 700, 742 );
	over.watcher.fn();
	check( '...a frame that is wider but not as wide as the table was keeps the cards, and the table is not measured (nothing is asked of the layout): in cards it cannot be - the width it needed is kept', over.is() === true && reads.table + reads.frame === before );

	lay( over, 743, 742 );
	over.watcher.fn();
	check( '...where the frame has the width the table needed it is a table', over.is() === false );

	lay( over, 743, 742 );
	over.watcher.fn();
	over.watcher.fn();
	check( '...and a frame that is measured twice with nothing changed is left as it is', over.is() === false );

	// A table that has not the width it needed when the frame was that wide stays cards: the width that did not do is the new one
	lay( over, 600, 742 );
	over.watcher.fn();
	lay( over, 760, 780 );
	over.watcher.fn();
	check( '...a table that turns out wider than the width that was kept - the frame is 760 and the table needs 780 - is cards, and the 780 is the width it needs from then on', over.is() === true );
	const asked = reads.table + reads.frame;
	lay( over, 770, 780 );
	over.watcher.fn();
	check( '...so that 770 does not make it a table, and is not measured to find out', over.is() === true && reads.table + reads.frame === asked );

	// New rows are measured anew
	lay( over, 700, 742 );
	over.watcher.fn();
	lay( over, 700, 600 );
	over.setRows( ROWS.slice( 0, 3 ) );
	check( 'the rows that change - a search, a sort, a page, new rows - are measured anew: rows that fit in 700 px are a table, though 742 px was the width that was kept', over.is() === false );

	// The box around the frame that rolls
	const held = open();
	lay( held, 565, 742, { held : true } );
	held.setRows( ROWS );
	check( 'a box around the frame that scrolls sideways - the column of settings of the Lab, the content of a dialog - decides as the frame does: the frame is held to the table\'s width and does not roll, the box does, and the mount is marked',
		held.is() === true && held.watcher.seen.indexOf( held.box ) !== -1 && held.watcher.seen.indexOf( held.frame ) !== -1 );
	lay( held, 800, 742, { held : true } );
	held.watcher.fn();
	check( '...and the box is watched too, so that a box that is drawn wider makes the table a table', held.is() === false );

	// What cards do not help
	const foreign = open();
	lay( foreign, 565, 742, { foreign : true } );
	foreign.setRows( ROWS );
	check( 'a box that rolls for another reason than the table is no reason for cards: where the cards would roll as well the mount is not marked, and not at the next measure either',
		foreign.is() === false && ( () => { foreign.watcher.fn(); foreign.watcher.fn(); return foreign.is() === false } )() );

	// A table that is no directory of cards is never marked
	const plain = open('plain');
	lay( plain, 565, 742 );
	plain.setRows( ROWS );
	check( 'a table not asked for cards is never marked, whatever its width', plain.is() === false );

	// A table that is taken away takes its mark with it
	over.setRows( ROWS );
	lay( over, 500, 742 );
	over.watcher.fn();
	over.handle.destroy();
	check( 'a directory that is taken away leaves the mount with no mark and stops watching', over.is() === false && over.watcher.gone === true );

	// A frame that is not shown has no width: what it was stays
	const hidden = open();
	lay( hidden, 800, 742 );
	hidden.setRows( ROWS );
	lay( hidden, 0, 742 );
	hidden.watcher.fn();
	const kept = hidden.is();
	lay( hidden, 600, 742 );
	hidden.watcher.fn();
	lay( hidden, 0, 742 );
	hidden.watcher.fn();
	check( 'a table that is not shown has no layout and keeps what it had: a table is not made cards for the width of nothing, and cards are not made a table for it', kept === false && hidden.is() === true );

	// A table that was taken out of the page is not kept by the boxes around it, which live on
	const gone = open();
	lay( gone, 800, 742 );
	gone.setRows( ROWS );
	gone.box.removeChild( gone.mount );
	gone.watcher.fn();
	check( 'a table that is taken out of the page stops watching: the observer lets go of the boxes that outlive it', gone.watcher.gone === true );

	// The class is set in the next frame, once, where the page has frames: the observer is not told of a change it is still busy with
	const framed = open( 'cards', true );
	lay( framed, 800, 742 );
	framed.setRows( ROWS );
	lay( framed, 600, 742 );
	frames.length = 0;
	framed.watcher.fn();
	framed.watcher.fn();
	const waiting = frames.length;
	const early = framed.is();
	frames.forEach( run => run() );
	check( 'where the page has frames the mark is set in the next frame and asked for once, whatever the number of notices: not in the callback of the observer, which would be told of the change it makes', waiting === 1 && early === false && framed.is() === true );

	// The next notice is answered as well: the frame that was asked for is let go of once it has run
	frames.length = 0;
	lay( framed, 800, 742 );
	framed.watcher.fn();
	const second = frames.length;
	frames.forEach( run => run() );
	lay( framed, 600, 742 );
	frames.length = 0;
	framed.watcher.fn();
	const third = frames.length;
	frames.forEach( run => run() );
	check( '...and every later notice is answered too: wide, then narrow, in two rounds, each asks for its frame and sets the mark or takes it off', second === 1 && third === 1 && framed.is() === true );

	// The select of the sort is in the bar over the cards, inside the mount that is marked: the stylesheet shows it from 40 rem too
	const marked = open('directory');
	lay( marked, 565, 742 );
	marked.setRows( ROWS );
	const sheet = source('_admin/assets/style.css').replace( /\/\*[\s\S]*?\*\//g, '' );
	const open40 = sheet.indexOf( '@media (max-width: 40rem) {\n\t:where(.nino-admin) .nino-admin-table-scroll--cards' );
	let depth = 0;
	let end = open40;
	for( let at = sheet.indexOf( '{', open40 ); at < sheet.length; at++ ) {
		if( sheet[at] === '{' ) depth++;
		else if( sheet[at] === '}' && --depth === 0 ) { end = at; break }
	}
	const block = sheet.slice( open40, end + 1 );
	// What stands outside every media query of a width (the queries of the motion are no width): a block of rules is cut out with its braces
	let outside = sheet.slice( 0, open40 )+ sheet.slice( end + 1 );
	for( let at = outside.search( /@media[^{]*width[^{]*\{/ ); at !== -1; at = outside.search( /@media[^{]*width[^{]*\{/ ) ) {
		let level = 0;
		let stop = outside.indexOf( '{', at );
		for( ; stop < outside.length; stop++ ) {
			if( outside[stop] === '{' ) level++;
			else if( outside[stop] === '}' && --level === 0 ) break;
		}
		outside = outside.slice( 0, at )+ outside.slice( stop + 1 );
	}
	const rules = text => { const found = new Map(); for( const m of text.matchAll( /([^{}]+)\{([^{}]*)\}/g ) ) found.set( m[1].split(',').map( one => one.trim() ).join(', '), m[2].replace( /\s+/g, ' ' ).trim() ); return found };
	const under = rules( block.slice( block.indexOf('{') + 1 ) );
	const wide = rules( outside );
	const lacking = [];
	for( const [ selector, declarations ] of under ) {
		const twin = selector.split(', ').map( one => one.replace( ':where(.nino-admin) ', ':where(.nino-admin) .nino-admin-table-wrap.is-cards ' ) ).join(', ');
		const found = wide.get( selector.indexOf( '[data-open="true"] > .nino-admin-table-sortby' ) !== -1 ? ':where(.nino-admin) .nino-admin-table-wrap.is-cards .nino-admin-table-sortby' : twin );
		if( found !== declarations )
			lacking.push( selector );
	}

	check( 'the stylesheet makes cards of a marked mount at every width: each rule of the block under 40 rem has its twin under `.nino-admin-table-wrap.is-cards`, outside any media query, with the same declarations'+ ( lacking.length === 0 ? '' : ' - lacking: '+ lacking.join( ' | ' ) ),
		under.size > 30 && lacking.length === 0 );
	const shownAt = sheet.indexOf( ':where(.nino-admin) .nino-admin-table-wrap.is-cards .nino-admin-table-sortby {' );
	const closedAt = sheet.indexOf( '[data-collapsible="true"][data-open="false"] > .nino-admin-filterbar-select {' );
	check( '...the select "Sort by" is one of them: shown (display: block) in the marked mount, whether or not the button of the filters is there - and under 40 rem behind that button where the bar is closed, by the rule of the closed bar that comes after it with the same weight',
		wide.get( ':where(.nino-admin) .nino-admin-table-wrap.is-cards .nino-admin-table-sortby' ) === 'display: block;' && /\.nino-admin-table-sortby \{\s*display: none;/.test( sheet ) && shownAt !== -1 && closedAt > shownAt
		&& marked.is() === true && byClass( marked.holder, 'nino-admin-table-sortby' ).length === 1 );
}

// --- the counter of a field --------------------------------------------------------

{
	const w = world();
	const field = w.ui.textField( { label : 'Alt text', value : 'abc', maxLength : 10, counter : true } );
	const counter = byClass( field, 'nino-admin-char-counter' )[0];
	const input = tag( field, 'input' )[0];

	check( 'a field with a limit has its counter under the control, "3 / 10"', counter !== undefined && counter.textContent === '3 / 10' && field.children.indexOf( counter ) > field.children.indexOf( input ) );
	input.value = 'abcdefghij';
	fire( input, 'input' );
	check( '...it follows what is typed and is marked where the limit is reached', counter.textContent === '10 / 10' && hasClass( counter, 'is-limit' ) );
	input.value = 'ab';
	fire( input, 'input' );
	check( '...and is not marked below it', hasClass( counter, 'is-limit' ) === false );

	const area = w.ui.textareaField( { label : 'Text', value : 'x'.repeat( 810 ), counter : 800 } );
	check( 'a counter given as a number is a limit the control does not enforce: over it, it is marked', byClass( area, 'nino-admin-char-counter' )[0].textContent === '810 / 800' && hasClass( byClass( area, 'nino-admin-char-counter' )[0], 'is-limit' ) );
	check( 'a field with no limit has no counter', byClass( w.ui.textField( { label : 'x' } ), 'nino-admin-char-counter' ).length === 0 && byClass( w.ui.textField( { label : 'x', counter : true } ), 'nino-admin-char-counter' ).length === 0 );
	const emoji = w.ui.textField( { label : 'e', value : '😀😀', maxLength : 5, counter : true } );
	check( 'a character counts once, whatever it is made of', byClass( emoji, 'nino-admin-char-counter' )[0].textContent === '2 / 5' );
}


// --- the blocks a record is read with ---------------------------------------------------

{
	const w = world();
	const before = markupWrites.length;
	const hostile = '<script>alert(1)</script>\n<b>bold</b>';

	const line = w.ui.readLine( { label : 'Sender', value : hostile } );
	check( 'a line to read is a group named by its label, the value as text', line.attributes.role === 'group' && line.attributes['aria-labelledby'] === byClass( line, 'nino-admin-readline-label' )[0].id && byClass( line, 'nino-admin-readline-value' )[0].textContent === hostile && tag( line, 'script' ).length === 0 );
	check( 'a value that is empty is a quiet dash and not nothing', byClass( w.ui.readLine( { label : 'x', value : '' } ), 'nino-admin-readline-value' )[0].textContent === '–' );

	const mail = w.ui.readLine( { label : 'Mail', value : 'a@example.org', href : 'mailto:a@example.org' } );
	check( 'an address that leads to mail, a phone or the web is a link', tag( mail, 'a' )[0].href === 'mailto:a@example.org' );
	check( 'any other address is no link - a script is shown as the text it is',
		[ 'javascript:alert(1)', 'data:text/html,x', '//evil.example', 'vbscript:x' ].every( href => tag( w.ui.readLine( { label : 'x', value : 'v', href : href } ), 'a' ).length === 0 ) );

	const box = w.ui.messageBox( hostile, { label : 'Message' } );
	check( 'a message is a box of its own, set as text with its breaks, a stop of the Tab key because it rolls, and named', box.textContent === hostile && box.tabIndex === 0 && box.attributes['aria-label'] === 'Message' && box.attributes.role === 'region' && tag( box, 'b' ).length === 0 );

	const figure = w.ui.imageFrame( { src : '/images/a.jpg', alt : 'A house', caption : 'a.jpg - 12 KB' } );
	check( 'a large picture is whole in a frame, with what it says for those who cannot see it, and its line', tag( figure, 'img' )[0].src === '/images/a.jpg' && tag( figure, 'img' )[0].alt === 'A house' && byClass( figure, 'nino-admin-imageframe-caption' )[0].textContent === 'a.jpg - 12 KB' );
	const none = w.ui.imageFrame( { src : '', none : 'No image yet.' } );
	check( 'a frame with no picture says so in the caller\'s sentence', hasClass( byClass( none, 'nino-admin-imageframe-frame' )[0], 'is-none' ) && tag( none, 'img' ).length === 0 && findAll( byClass( none, 'nino-admin-imageframe-frame' )[0], el => el.textContent === 'No image yet.' ).length === 1 );
	check( 'a picture whose address is a script is none', tag( w.ui.imageFrame( { src : 'javascript:alert(1)', alt : 'x' } ), 'img' ).length === 0 );
	check( 'none of them wrote markup', markupWrites.length === before );
}

// --- the rows it starts with: none given is loading, an empty list is empty -------------------------

{
	const w = world();
	const make = extra => { const mount = element('div'); const handle = w.ui.directory( Object.assign( { mount : mount, columns : [ { key : 'name', label : 'Name' } ], rowKey : 'key', labels : { search : 'Search', empty : 'None yet.', noMatch : 'no', loading : 'Items load ...' } }, extra ) ); return { mount, handle } };
	const body = mount => byClass( mount, 'nino-admin-directory-body' )[0];

	const none = make( {} );
	check( 'a directory given no rows says that it is loading - the sentence of the caller - and is busy, with no table and no "empty"', byClass( none.mount, 'nino-admin-loading' )[0].textContent === 'Items load ...' && body( none.mount ).attributes['aria-busy'] === 'true' && tag( none.mount, 'table' ).length === 0 && byClass( none.mount, 'nino-admin-empty' ).length === 0 );
	none.handle.setRows( ROWS.slice( 0, 3 ) );
	check( '...and setRows() replaces it with the rows, which are no longer busy', shown( none.mount ).length === 3 && byClass( none.mount, 'nino-admin-loading' ).length === 0 && body( none.mount ).attributes['aria-busy'] === undefined );

	const empty = make( { rows : [] } );
	check( 'rows : [] is a directory with nothing in it: the sentence for that, not loading', sentenceOf( empty.mount ) === 'None yet.' && byClass( empty.mount, 'nino-admin-loading' ).length === 0 && body( empty.mount ).attributes['aria-busy'] === undefined );

	const some = make( { rows : ROWS.slice( 0, 5 ) } );
	check( 'rows given with the call are drawn as a setRows() straight after it would draw them', shown( some.mount ).length === 5 && some.handle.rows().length === 5 );

	const words = make( { labels : { search : 'Search' } } );
	check( '...and a loading without a word of the caller says the one of the workbench', byClass( words.mount, 'nino-admin-loading' )[0].textContent === '/_admin/common/table/loading' );
}


// --- without `views` nothing changes: the tree, and what a directory tells -----------------------------------------------------------

/**
 *	The tree of an element stand-in as text: the tag, the id and the classes in the order they are written, the attributes and the data of it, the properties a page would show as
 *	attributes, the events it listens for and its text, one line for each element, the children indented. Two trees are the same where their texts are
 */
function treeOf( node, depth ) {

	const pad = '  '.repeat( depth ?? 0 );

	if( node.tagName === '#TEXT' )
		return pad+ JSON.stringify( node.textContent );

	const bits = [ node.tagName.toLowerCase() ];

	if( node.id !== '' )
		bits.push( '#'+ node.id );

	if( String( node.className ) !== '' )
		bits.push( '.'+ String( node.className ).split(/\s+/).join('.') );

	Object.keys( node.attributes ).sort().forEach( name => bits.push( '['+ name+ '='+ node.attributes[name]+ ']' ) );
	Object.keys( node.dataset ).sort().forEach( name => bits.push( '{'+ name+ '='+ node.dataset[name]+ '}' ) );

	[ 'type', 'title', 'placeholder', 'href', 'src', 'value' ].forEach( name => { if( node[name] !== undefined && node[name] !== '' ) bits.push( name+ ':'+ JSON.stringify( node[name] ) ) } );
	[ 'checked', 'disabled', 'hidden' ].forEach( name => { if( node[name] === true ) bits.push( name ) } );

	if( node.tabIndex !== 0 )
		bits.push( 'tabIndex:'+ node.tabIndex );

	Object.keys( node.style ).filter( name => typeof node.style[name] !== 'function' ).sort().forEach( name => bits.push( 'style:'+ name+ '='+ node.style[name] ) );
	Object.keys( node.listeners ).sort().filter( name => node.listeners[name].length > 0 ).forEach( name => bits.push( 'on:'+ name+ 'x'+ node.listeners[name].length ) );

	if( node.children.length === 0 && node.textContent !== '' )
		bits.push( JSON.stringify( node.textContent ) );

	return [ pad+ bits.join(' ') ].concat( node.children.map( child => treeOf( child, ( depth ?? 0 ) + 1 ) ) ).join('\n');
}

/**
 *	The scenes of a directory and a table that have no `views`: drawn, then moved by a sort, a page, a select and the search, the tree after each and the keys of every state told.
 *	Each scene is the text of its trees; tests/fixtures/directory-tree.txt holds the sha256 of each, as the building blocks drew them before `views` was an option
 *	(`node tests/nino-ui-directory-js-smoke.js --record` rewrites it, and a person who finds a scene different draws the text of it and reads the first line that differs)
 *
 *	@return		{Object}		scene => text
 */
function scenes() {

	const out = {};
	const keys = states => states.map( state => Object.keys( state ).join() ).filter( ( one, at, all ) => all.indexOf( one ) === at ).join( ' | ' );

	{
		const { mount, directory, states } = directoryOver();
		const trees = [ treeOf( mount ) ];

		fire( tag( sorter( mount, 'name' ), 'button' )[0], 'click' );
		trees.push( treeOf( mount ) );
		fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' );
		trees.push( treeOf( mount ) );
		const selects = tag( byClass( mount, 'nino-admin-table-toolbar' )[0], 'select' );
		selects[0].value = 'b';
		fire( selects[0], 'change' );
		trees.push( treeOf( mount ) );
		const search = tag( byClass( mount, 'nino-admin-table-toolbar' )[0], 'input' )[0];
		search.value = 'item 12';
		fire( search, 'input' );
		trees.push( treeOf( mount ) );
		directory.update( ROWS, 'r12' );
		trees.push( treeOf( mount ) );
		out['directory drawn, sorted, paged, narrowed, searched and updated'] = trees.join('\n');
		out['directory states told'] = keys( states )+ '\nstate() '+ Object.keys( directory.state() ).join();
	}

	{
		const w = world();
		const mount = element('div');
		const states = [];
		const handle = w.ui.directory( { mount : mount, columns : [ { key : 'name', label : 'Name' }, { key : 'size', label : 'Size', type : 'integer' } ], rowKey : 'key', onState : s => states.push( s ),
			labels : { search : 'Search', empty : 'None yet.', noMatch : 'No match.' }, actions : row => [ w.ui.button( 'Edit', null, { small : true } ) ], onOpen : () => {} } );
		const trees = [ treeOf( mount ) ];

		handle.setRows( ROWS );
		trees.push( treeOf( mount ) );
		handle.setRows( [] );
		trees.push( treeOf( mount ) );
		out['directory loading, with rows, actions and a row that opens, and with none'] = trees.join('\n');
		out['directory without a category states told'] = keys( states )+ '\nstate() '+ Object.keys( handle.state() ).join();
	}

	{
		const w = world();
		const mount = element('div');
		const states = [];
		const handle = w.ui.table( { mount : mount, columns : [ { key : 'name', label : 'Name' }, { key : 'size', label : 'Size', type : 'integer' } ], rows : ROWS, rowKey : 'key', cards : true, search : true, onState : s => states.push( s ),
			labels : { search : 'Search', empty : 'None yet.' }, select : { actions : [ { key : 'x', label : 'Do', run : () => {} } ] } } );
		const trees = [ treeOf( mount ) ];

		fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' );
		trees.push( treeOf( mount ) );
		out['table of cards with a choice of rows, and its second page'] = trees.join('\n');
		out['table states told'] = keys( states )+ '\nstate() '+ Object.keys( handle.state() ).join();
	}

	return out;
}

const hashes = function() {

	const found = scenes();
	const text = Object.keys( found ).map( name => name+ '\t'+ require('crypto').createHash('sha256').update( found[name] ).digest('hex') ).join('\n')+ '\n';

	return text;
};

if( process.argv.includes('--record') === true ) {
	require('fs').writeFileSync( require('path').join( __dirname, 'fixtures', 'directory-tree.txt' ), hashes() );
	console.log( 'tests/fixtures/directory-tree.txt written' );
	done();
	process.exit();
}

{
	const held = source('tests/fixtures/directory-tree.txt').split('\n').filter( line => line !== '' );
	const now = hashes().split('\n').filter( line => line !== '' );
	const differ = now.filter( line => held.indexOf( line ) === -1 ).map( line => line.split('\t')[0] );

	check( 'a directory and a table with no `views` draw the tree they drew before the option was, as drawn, sorted, paged, narrowed, searched and updated, and tell and answer the same keys of their state'
		+ ( differ.length === 0 ? '' : ' - differs: '+ differ.join('; ') ), held.length === 6 && differ.length === 0 );
}


// --- the views of a directory: the rows as a table or as tiles -----------------------------------------------------------------------

const VIEWS = [ { key : 'table', label : 'Table', icon : 'table' }, { key : '3', label : 'Three columns', icon : 'columns-3' }, { key : '4', label : 'Four columns', icon : 'panels-top-left' } ];
const switcherOf = mount => byClass( mount, 'nino-admin-views' )[0];
const pressed = mount => switcherOf( mount ).children.filter( button => button.attributes['aria-pressed'] === 'true' ).map( button => button.attributes['aria-label'] );
const tilesOf = mount => byClass( mount, 'nino-admin-tiles' )[0];
const tileKeys = mount => tilesOf( mount ).children.map( li => li.dataset.row );
const picked = ( mount, name ) => switcherOf( mount ).children.find( button => button.attributes['aria-label'] === name );

// A sessionStorage that holds what it is given, as a page's does
const storage = () => { const held = {}; return { held, getItem : key => held[key] ?? null, setItem : ( key, value ) => { held[key] = String( value ) } } };

function withViews( extra, windowExtra ) {

	const drawn = [];
	const over = directoryOver( Object.assign( {
		views : { id : 'files', list : VIEWS, tile : ( row, li, key ) => { drawn.push( [ row.key, key ] ); li.appendChild( element('span') ).textContent = row.name } },
		select : { actions : [ { key : 'x', label : 'Do', run : () => {} } ] },
		actions : row => [],
	}, extra ?? {} ), windowExtra );

	return Object.assign( over, { drawn } );
}

{
	const { mount, directory, states } = withViews();
	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	const group = switcherOf( mount );

	check( 'the views are a row of buttons at the end of the toolbar, after the search and the selects and the button of the filters, in one group that is named',
		bar.children[bar.children.length - 1] === group && group.attributes.role === 'group' && group.attributes['aria-label'] === '/_admin/common/table/view' && bar.children.indexOf( tag( bar, 'input' )[0] ) < bar.children.indexOf( group ) );
	check( '...one button for each view, a real button that is named by its label - for a screen reader and as its tooltip - and shows its icon and no word',
		group.children.length === 3 && group.children.every( ( button, at ) => button.tagName === 'BUTTON' && button.type === 'button' && button.attributes['aria-label'] === VIEWS[at].label && button.title === VIEWS[at].label && button.textContent === '' && tag( button, 'svg' ).length === 1 ) );
	const gridded = withViews( { views : { id : 'grid-icons', list : [ { key : 'table', label : 'Table', icon : 'table' }, { key : '3', label : 'Three', icon : 'layout-grid' }, { key : '4', label : 'Four', icon : 'grid-3x3' } ], tile : () => {} } } );
	const gridButtons = byClass( gridded.mount, 'nino-admin-views' )[0].children;
	check( '...the icons of the two shapes of tiles, layout-grid and grid-3x3, are drawn: four squares for the first, a frame with two lines each way for the second',
		tag( gridButtons[1], 'svg' )[0].children.length === 4 && tag( gridButtons[1], 'svg' )[0].children.every( el => el.tagName === 'RECT' ) && tag( gridButtons[2], 'svg' )[0].children.length === 5 && tag( gridButtons[2], 'svg' )[0].children.filter( el => el.tagName === 'PATH' ).length === 4 );
	check( '...exactly one of them pressed (aria-pressed), the table where the caller names none, and each of them is a stop of the Tab key - an ordinary button, no tab',
		pressed( mount ).join() === 'Table' && group.children.every( button => button.attributes['aria-pressed'] !== undefined && button.attributes['aria-selected'] === undefined && button.tabIndex === 0 && button.disabled === false ) );
	check( '...and the table is drawn as it is without views: its rows, its boxes and its paging of 25 - and the list of tiles is there, hidden',
		shown( mount ).length === 25 && tilesOf( mount ) !== undefined && hasClass( tilesOf( mount ), 'nino-admin-hidden' ) === true && tilesOf( mount ).children.length === 0 && hasClass( byClass( mount, 'nino-admin-table-scroll' )[0], 'nino-admin-hidden' ) === false );
	check( '...the state has the view, last of what the table has, and what the directory adds comes after it', directory.state().view === 'table' && Object.keys( directory.state() ).join() === 'query,sort,page,pageSize,view,category,filters' );

	const size = byClass( mount, 'nino-admin-table-size' )[0];
	size.value = '50';
	fire( size, 'change' );
	check( 'the table pages by its sizes: 25, 50 and 100 for a table of pictures', size.children.map( o => o.value ).join() === '25,50,100' && shown( mount ).length === 50 );

	fire( picked( mount, 'Three columns' ), 'click' );
	check( 'a press on a view draws it: the rows of the page - 24 - as the items of a list that has the class of the view, each with the key of its row, and no table',
		tilesOf( mount ).className === 'nino-admin-tiles nino-admin-tiles--3' && tileKeys( mount ).length === 24 && tileKeys( mount )[0] === 'r01' && tileKeys( mount )[23] === 'r24'
		&& tilesOf( mount ).children.every( li => li.tagName === 'LI' ) && shown( mount ).length === 0 && hasClass( byClass( mount, 'nino-admin-table-scroll' )[0], 'nino-admin-hidden' ) === true && hasClass( tilesOf( mount ), 'nino-admin-hidden' ) === false );
	check( '...tile( row, li, key ) draws what a tile holds in its item, with the key of the view it is for',
		tilesOf( mount ).children[0].children[0].textContent === 'Item 1' );
	check( '...the button of the view is pressed and the others are not, and the state is told with the view, the first page and the size of the page of tiles',
		pressed( mount ).join() === 'Three columns' && picked( mount, 'Table' ).attributes['aria-pressed'] === 'false' && states[states.length - 1].view === '3' && states[states.length - 1].page === 1 && states[states.length - 1].pageSize === 24 );
	check( '...the pager offers the sizes of tiles - 24, 48, 96 - and says where it is among the rows, as for a table',
		size.children.map( o => o.value ).join() === '24,48,96' && size.value === '24' && byClass( mount, 'nino-admin-table-range' )[0].textContent !== '0' );
	check( '...a tile has no box to choose it by and no bar of the choice, and the choice of rows there was is given up with the table',
		tag( tilesOf( mount ), 'input' ).length === 0 && shown( mount ).length === 0 && directory.selected().length === 0 && hasClass( byClass( mount, 'nino-admin-table-selection' )[0], 'nino-admin-hidden' ) === true );

	fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' );
	check( 'the next page of tiles is the next 24 rows, and the last is what is left', tileKeys( mount )[0] === 'r25' && tileKeys( mount ).length === 24 && directory.state().page === 2
		&& ( fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' ), tileKeys( mount ).length === 12 && tileKeys( mount )[0] === 'r49' ) );
	size.value = '48';
	fire( size, 'change' );
	check( '...48 and 96 are chosen from the select, and the page restarts', tileKeys( mount ).length === 48 && directory.state().page === 1 && directory.state().pageSize === 48 );

	fire( byClass( mount, 'nino-admin-table-step' )[1], 'click' );
	const told = states.length;
	fire( picked( mount, 'Three columns' ), 'click' );
	check( 'a press on the view that is shown changes nothing: the page stays, and nothing is told', directory.state().page === 2 && tileKeys( mount )[0] === 'r49' && states.length === told );

	fire( picked( mount, 'Four columns' ), 'click' );
	check( 'another view of tiles is another class of the list, with the size of a page the tiles had, and the first page; the key is told to tile()',
		tilesOf( mount ).className === 'nino-admin-tiles nino-admin-tiles--4' && tileKeys( mount ).length === 48 && pressed( mount ).join() === 'Four columns' && directory.state().page === 1 && tileKeys( mount )[0] === 'r01' );

	fire( picked( mount, 'Table' ), 'click' );
	check( 'back to the table: its rows with their boxes, the size it was left at - 50 - and the first page', shown( mount ).length === 50 && directory.state().pageSize === 50 && directory.state().page === 1
		&& hasClass( tilesOf( mount ), 'nino-admin-hidden' ) === true && tilesOf( mount ).children.length === 0 && byClass( mount, 'nino-admin-table-check' ).length > 20 && size.children.map( o => o.value ).join() === '25,50,100' );
}

{
	const { mount, directory, drawn } = withViews();
	const asked = drawn.length;

	fire( picked( mount, 'Three columns' ), 'click' );
	check( 'tile() is asked for each row of the page, once, with the key of the view it draws for - and for none while the table is shown', asked === 0 && drawn.length === 24 && drawn.every( ( one, at ) => one[0] === 'r'+ String( at + 1 ).padStart( 2, '0' ) && one[1] === '3' ) );

	const bar = byClass( mount, 'nino-admin-table-toolbar' )[0];
	const selects = tag( bar, 'select' );
	selects[0].value = 'b';
	fire( selects[0], 'change' );
	check( 'the category narrows the tiles, as it narrows the table: the rows of the group, from the first page', tileKeys( mount ).length === 20 && tileKeys( mount ).every( key => ROWS.find( row => row.key === key ).group === 'b' ) );
	selects[1].value = 'off';
	fire( selects[1], 'change' );
	check( '...and a filter narrows what is left', tileKeys( mount ).length === 5 && directory.rows().length === 5 );
	const search = tag( bar, 'input' )[0];
	search.value = 'item 12';
	fire( search, 'input' );
	check( '...and the search', tileKeys( mount ).join() === 'r12' );
	search.value = 'nothing like it';
	fire( search, 'input' );
	check( 'a search that finds nothing says so and shows no tiles; the view stays the one that is pressed, with its buttons in the bar',
		tileKeys( mount ).length === 0 && hasClass( tilesOf( mount ), 'nino-admin-hidden' ) === true && byClass( mount, 'nino-admin-empty' ).length > 0 && pressed( mount ).join() === 'Three columns' );
	search.value = '';
	fire( search, 'input' );

	// An entry that was changed: its tile is drawn anew and marked
	selects[0].value = '';
	fire( selects[0], 'change' );
	selects[1].value = '';
	fire( selects[1], 'change' );
	drawn.length = 0;
	directory.update( ROWS.map( row => row.key === 'r07' ? Object.assign( {}, row, { name : 'Seven' } ) : row ), 'r07' );
	const seven = tilesOf( mount ).children.find( li => li.dataset.row === 'r07' );
	check( 'update() draws the rows anew where the person is, and marks the tile of the entry that was changed', seven.children[0].textContent === 'Seven' && hasClass( seven, 'is-fresh' ) === true && directory.state().page === 1 && drawn.length === 24 );

	check( 'focusRow() gives a tile the focus - a tile holds what the caller drew in it, so it takes the focus without being a stop of the Tab key', directory.focusRow( 'r09' ) === true
		&& tilesOf( mount ).children.find( li => li.dataset.row === 'r09' ).focused === true && tilesOf( mount ).children.find( li => li.dataset.row === 'r09' ).tabIndex === -1 );
	check( '...and one that is not on the page is brought there first, by reveal() too: the page of tiles that holds it', directory.focusRow( 'r50' ) === true && directory.state().page === 3
		&& tilesOf( mount ).children.find( li => li.dataset.row === 'r50' ).focused === true && directory.reveal( 'r01' ) === true && directory.state().page === 1 && directory.reveal( 'nope' ) === false && directory.focusRow( 'nope' ) === false );
}

{
	// What a person chose is kept for each id, and a state a caller gives goes before it
	const held = storage();
	const first = withViews( {}, { sessionStorage : held } );

	fire( picked( first.mount, 'Four columns' ), 'click' );
	check( 'the view a person chose is kept in the sessionStorage under the id of the views', held.held['nino-admin-view-files'] === '4' );

	// A page that is loaded anew has the sessionStorage and no memory of the script: it finds the view there
	const later = withViews( {}, { sessionStorage : held } );
	check( '...a page that is loaded anew - the script has forgotten, the sessionStorage has not - starts in it too', later.directory.state().view === '4' && tilesOf( later.mount ).className === 'nino-admin-tiles nino-admin-tiles--4' );
	// And a browser that has no sessionStorage keeps it in the page
	const bare = withViews();
	fire( picked( bare.mount, 'Three columns' ), 'click' );
	const bareNext = bare.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, views : { id : 'files', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...and a page with no sessionStorage keeps it for the views of the same id while the script lives', bareNext.state().view === '3' );

	const second = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, views : { id : 'files', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...and a directory with the same id - drawn anew, in this page or the next - starts in it, the first page of its tiles; the state is the view', second.state().view === '4' && second.state().pageSize === 24
		&& tilesOf( second.el ).className === 'nino-admin-tiles nino-admin-tiles--4' && tilesOf( second.el ).children.length === 24 );
	const other = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, views : { id : 'other', value : '3', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...another id has its own, and starts where the caller says', other.state().view === '3' && tilesOf( other.el ).className === 'nino-admin-tiles nino-admin-tiles--3' );
	const nameless = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, views : { list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...and views with no id keep nothing: they start on the table, and what is chosen in them is written nowhere', nameless.state().view === 'table' && ( fire( picked( nameless.el, 'Four columns' ), 'click' ), Object.keys( held.held ).join() === 'nino-admin-view-files' ) );

	const given = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, state : { view : '3', page : 2, pageSize : 48 }, views : { id : 'files', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( 'a state that is given - a directory drawn anew with what it told - goes before what was kept: its view, its page and the size of the page it had',
		given.state().view === '3' && given.state().page === 2 && given.state().pageSize === 48 && tileKeys( given.el ).join() === ROWS.slice( 48 ).map( row => row.key ).join() );
	const given2 = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', labels : { search : 's' }, state : { view : '3' }, views : { id : 'files', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...also while the rows are on their way: the state it tells is the view it was given, not the one that was kept', given2.state().view === '3' );
	const strange = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, state : { view : 'nothing' }, views : { id : 'nothing-kept', value : 'nothing', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( 'a view that is none of the list - in the state, in the sessionStorage or as the value - is the table', strange.state().view === 'table' );

	held.held['nino-admin-view-odd'] = 'gone';
	const odd = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', rows : ROWS, labels : { search : 's' }, views : { id : 'odd', list : VIEWS.slice( 1 ), tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( '...and a list that has no table starts on its first view', odd.state().view === '3' );

	// A drawing of the view while the rows are on their way: it stays
	const loading = first.w.ui.directory( { mount : element('div'), columns : COLUMNS.slice( 0, 4 ), rowKey : 'key', labels : { search : 's', loading : 'Loading' }, views : { id : 'files', list : VIEWS, tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( 'a directory that has no rows yet is loading and has no buttons of views to press; its state already says the view', byClass( loading.el, 'nino-admin-views' ).length === 0 && loading.state().view === '4' );
	loading.setRows( ROWS );
	loading.loading('Loading');
	loading.setRows( ROWS );
	check( '...and a view that is chosen stays the one chosen when the rows are loaded once more', pressed( loading.el ).join() === 'Four columns' );
}

{
	// A choice of rows over the table is given up when the table goes, and a list of one table is still a row of one button
	const { mount, directory } = withViews();
	const box = tag( findAll( mount, el => el.tagName === 'TR' && el.dataset.row === 'r03' )[0], 'input' )[0];
	box.checked = true;
	fire( box, 'click' );
	const chosen = directory.selected().join();
	fire( picked( mount, 'Three columns' ), 'click' );
	fire( picked( mount, 'Table' ), 'click' );
	check( 'a row chosen in the table is not chosen when the table comes back after tiles, which have no box: what is chosen is what is in view', chosen === 'r03' && directory.selected().length === 0 && byClass( mount, 'nino-admin-table-check' ).filter( one => one.checked === true ).length === 0 );

	let thrown = [];

	try { directoryOver( { views : { list : [ { key : 'a b', label : 'x', icon : 'table' } ], tile : () => {} } } ) } catch( error ) { thrown.push( error.name ) }
	try { directoryOver( { views : { list : [ { key : 'table', label : 'Table', icon : 'table' }, { key : '3', label : 'Three', icon : 'columns-3' } ] } } ) } catch( error ) { thrown.push( error.name ) }
	try { directoryOver( { views : { list : [ { key : 'table', label : '', icon : 'table' } ] } } ) } catch( error ) { thrown.push( error.name ) }
	check( 'a view whose key is no word of letters, digits and hyphens, a view that is no table and has no tile(), and a button with no name are errors of the caller', thrown.join() === 'TypeError,TypeError,TypeError' );
	check( 'a list of views that is empty, or no list, is no views: the directory is the table, with no buttons and no view in its state',
		[ { list : [] }, { list : 'table' }, {} ].every( views => { const d = directoryOver( { views : views } ); return byClass( d.mount, 'nino-admin-views' ).length === 0 && 'view' in d.directory.state() === false && byClass( d.mount, 'nino-admin-tiles' ).length === 0 } ) );

	const alone = element('div');
	const plain = directoryOver().w.ui.table( { mount : alone, columns : COLUMNS.slice( 1, 2 ), rows : ROWS, rowKey : 'key', labels : {}, views : { list : [], tile : () => {} } } );
	check( 'a table given an empty list of views is a table with none: no buttons, no list of tiles, no view in its state', byClass( alone, 'nino-admin-views' ).length === 0 && byClass( alone, 'nino-admin-tiles' ).length === 0 && 'view' in plain.state() === false );

	const named = directoryOver( { labels : { search : 'Search items', view : 'Show as' }, views : { list : VIEWS.slice( 0, 2 ), label : 'Not this', tile : ( row, li ) => li.appendChild( element('span') ) } } );
	check( 'the name of the group is the words of the caller: labels.view, then the label of the views, then the word of the workbench', switcherOf( named.mount ).attributes['aria-label'] === 'Show as'
		&& switcherOf( directoryOver( { views : { list : VIEWS.slice( 0, 2 ), label : 'Layout', tile : () => {} } } ).mount ).attributes['aria-label'] === 'Layout' );
}

{
	// The stylesheet: every class of the views has a rule, the shapes are the shapes of the Lab, and a phone has one column of tiles
	const sheet = source('_admin/assets/style.css').replace( /\/\*[\s\S]*?\*\//g, '' );
	const rule = selector => ( sheet.split('}').map( text => text.split('{') ).find( parts => parts.length === 2 && parts[0].trim() === selector ) ?? [ '', '' ] )[1];
	const phone = sheet.slice( sheet.indexOf( '@media (max-width: 40rem) {', sheet.indexOf( '.nino-admin-tiles--4' ) ) );

	check( 'the stylesheet has a rule for the row of views, its buttons, the list of tiles and the picture of a tile', [ ':where(.nino-admin) .nino-admin-views', ':where(.nino-admin) .nino-admin-views-button', ':where(.nino-admin) .nino-admin-tiles', ':where(.nino-admin) .nino-admin-tiles-picture' ].every( selector => rule( selector ) !== '' ) );
	check( '...--3 is three columns with a picture of 16 : 9 and --4 four columns with one of 3 : 2', /repeat\(3, minmax\(0, 1fr\)\)/.test( rule(':where(.nino-admin) .nino-admin-tiles--3') ) && /--nino-admin-tile-ratio:\s*16 \/ 9/.test( rule(':where(.nino-admin) .nino-admin-tiles--3') )
		&& /repeat\(4, minmax\(0, 1fr\)\)/.test( rule(':where(.nino-admin) .nino-admin-tiles--4') ) && /--nino-admin-tile-ratio:\s*3 \/ 2/.test( rule(':where(.nino-admin) .nino-admin-tiles--4') ) && /aspect-ratio:\s*var\(--nino-admin-tile-ratio/.test( rule(':where(.nino-admin) .nino-admin-tiles-picture') ) );
	check( '...and under 40 rem every shape is one column', /nino-admin-tiles--3,\s*:where\(\.nino-admin\) \.nino-admin-tiles--4\s*\{\s*grid-template-columns:\s*minmax\(0, 1fr\)/.test( phone ) );
	check( '...the buttons of the views stand with the button of the filters, after the search, on a phone', /\[data-collapsible="true"\] > \.nino-admin-views\s*\{[^}]*order:\s*2/.test( sheet ) );
}

done();
