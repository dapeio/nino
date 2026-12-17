/**
 * Behaviour checks for the shared admin data table's pure half
 * (Nino.adminUi.tableModel in _admin/assets/Nino.admin.js).
 *
 * The renderer needs a DOM; the model does not, so the parts that are easy to
 * get wrong - type-aware ordering and page clamping - are tested directly by
 * loading the file into a stub window.
 *
 * Usage: node tests/nino-ui-table-js-smoke.js
 */

'use strict';

const fs = require('fs');
const path = require('path');
const { check, done, element, fire, fills } = require( './harness.js' );

// Nino.admin.js is an IIFE over (window, document, documentElement, body) and ends by
// bootstrapping itself, so it needs a context where `window` is the global -
// exactly what a browser gives it. The model half touches none of this.
const vm = require('vm');
const source = fs.readFileSync( path.join( __dirname, '../_nino/Nino.js' ), 'utf8' )
	+ fs.readFileSync( path.join( __dirname, '../_admin/assets/Nino.admin.js' ), 'utf8' );

const noop = () => {};
const stubEl = () => ( { classList : { add : noop, remove : noop, toggle : noop, contains : () => false },
                         style : {}, dataset : {}, appendChild : noop, addEventListener : noop,
                         querySelectorAll : () => [], setAttribute : noop, replaceWith : noop } );

const ctx = {
	document : { createElement : stubEl, createElementNS : stubEl, addEventListener : noop, readyState : 'complete',
	             documentElement : stubEl(), body : stubEl(), cookie : '',
	             querySelectorAll : () => [], querySelector : () => null },
	location : { pathname : '/', origin : 'http://localhost', search : '' },
	navigator : { userAgent : 'node' },
	addEventListener : noop, matchMedia : () => ( { matches : false, addEventListener : noop } ),
	screen : { width : 1024 }, innerWidth : 1024, innerHeight : 768,
	setTimeout : noop, clearTimeout : noop, requestAnimationFrame : noop,
};
ctx.window = ctx;
ctx.globalThis = ctx;
vm.createContext( ctx );
vm.runInContext( source, ctx );

const model = ctx.Nino.adminUi.tableModel;

console.log('Shared admin data table (model)');

// --- cell text ------------------------------------------------------------

check( 'an unset value renders as nothing, not as "null"',
	[ null, undefined, '' ].every( v => model.format( v, 'string' ) === '' ) );
check( 'a boolean renders as a glyph, so no caller has to translate it',
	model.format( true, 'boolean' ) === '✓' && model.format( false, 'boolean' ) === '–' );
check( 'zero is a value, not an absence', model.format( 0, 'integer' ) === '0' );
// An element reference that holds a list arrives as an array. String() would
// join it with a bare comma, which reads as one run-on uri
check( 'a list of references is joined readably',
	model.format( [ '/tag/php', '/tag/css' ], 'element' ) === '/tag/php, /tag/css' );
check( 'an empty list is as absent as a blank string, so sort() places it with them',
	model.isEmpty( [] ) === true && model.isEmpty( [ '/tag/php' ] ) === false );

// --- ordering -------------------------------------------------------------

const nums = [ { n : 10 }, { n : 9 }, { n : 100 } ];
check( 'numbers sort numerically, not lexically',
	model.sort( nums, 'n', 'integer', 1 ).map( r => r.n ).join() === '9,10,100' );

check( 'descending reverses it',
	model.sort( nums, 'n', 'integer', -1 ).map( r => r.n ).join() === '100,10,9' );

const bools = [ { b : true }, { b : false }, { b : true } ];
check( 'booleans sort false-first ascending, not by the words "true"/"false"',
	model.sort( bools, 'b', 'boolean', 1 ).map( r => r.b ).join() === 'false,true,true' );

const dates = [ { d : '2026-03-09' }, { d : '2026-03-10' }, { d : '2025-12-31' } ];
check( 'iso dates sort chronologically',
	model.sort( dates, 'd', 'date', 1 ).map( r => r.d ).join() === '2025-12-31,2026-03-09,2026-03-10' );

// An absent value is not "smallest" - it belongs at the end whichever way the
// column is sorted, or every descending sort opens on a screenful of blanks
const sparse = [ { s : 'b' }, { s : null }, { s : 'a' } ];
check( 'empty values sort last ascending',
	model.sort( sparse, 's', 'string', 1 ).map( r => r.s === null ? '-' : r.s ).join() === 'a,b,-' );
check( '...and last descending too',
	model.sort( sparse, 's', 'string', -1 ).map( r => r.s === null ? '-' : r.s ).join() === 'b,a,-' );

// A cell that shows a value without owning it - a text a column only shows in place of another's - can be
// said to be absent: it sorts with the empty ones, whichever way the column runs
const lent = [ { s : 'b', lent : true }, { s : 'c', lent : false }, { s : 'a', lent : false }, { s : null, lent : false } ];
check( 'a row the column calls absent sorts after the present ones, the empty ones among them, in either direction',
	model.sort( lent, 's', 'string', 1, row => row.lent ).map( r => r.s ).slice( 0, 2 ).join() === 'a,c' && model.sort( lent, 's', 'string', -1, row => row.lent ).map( r => r.s ).slice( 0, 2 ).join() === 'c,a'
	&& model.sort( lent, 's', 'string', 1, row => row.lent ).slice( 2 ).some( r => r.s === 'b' ) );
check( '...and the search still reads what is shown', model.filter( lent, [ { key : 's', type : 'string' } ], 'b' ).length === 1 );

check( 'sorting returns a new array rather than reordering the caller\'s',
	( function() { const input = [ { n : 2 }, { n : 1 } ]; model.sort( input, 'n', 'integer', 1 ); return input[0].n === 2 } )() );

check( 'no sort key leaves the order alone',
	model.sort( nums, '', '', 1 ).map( r => r.n ).join() === '10,9,100' );

// --- search ---------------------------------------------------------------

const cols = [ { key : 'title', type : 'string' }, { key : 'views', type : 'integer' } ];
const rows = [ { title : 'Hallo Welt', views : 5 }, { title : 'Zweiter', views : 42 } ];

check( 'search matches across every visible column',
	model.filter( rows, cols, 'welt' ).length === 1 && model.filter( rows, cols, '42' ).length === 1 );
check( 'search is case-insensitive', model.filter( rows, cols, 'HALLO' ).length === 1 );
check( 'an empty query matches everything', model.filter( rows, cols, '   ' ).length === 2 );
check( 'a column that is not shown is not searched',
	model.filter( [ { title : 'x', hidden : 'secret' } ], cols, 'secret' ).length === 0 );

// --- paging ---------------------------------------------------------------

const many = Array.from( { length : 237 }, ( _, i ) => ( { n : i } ) );

const first = model.page( many, 50, 1 );
check( 'the first page reports its range from 1', first.from === 1 && first.to === 50 && first.total === 237 );
check( 'and carries exactly one page of rows', first.rows.length === 50 && first.pages === 5 );

const last = model.page( many, 50, 5 );
check( 'the last page is short rather than padded', last.rows.length === 37 && last.to === 237 );

// Filtering down to fewer results than the current page starts at must not
// leave the user staring at an empty table
check( 'a page number past the end clamps to the last page', model.page( many, 50, 99 ).page === 5 );
check( 'a page number below 1 clamps to the first', model.page( many, 50, 0 ).page === 1 );

const none = model.page( [], 50, 1 );
check( 'an empty set still has a page 1, and reports a range of zero',
	none.pages === 1 && none.page === 1 && none.from === 0 && none.to === 0 && none.total === 0 );

check( 'page size 0 cannot divide by zero', model.pageCount( 10, 0 ) >= 1 );

// --- the renderer's own controls ------------------------------------------

/*	The model half is what the rest of this file is about; these four are the
	renderer's, and the reason they are here is that three of them are drawn
	as glyphs. A button whose face is '‹' is announced as "button ‹", a select
	of bare numbers as "combo box", and the search box's placeholder is gone
	the moment somebody types in it - so the table had four controls and one
	name between them. The component owns no strings, so the names come from
	the caller where there is a word and from the workbench's shared fills
	where there is not	*/
function descendants( root ) {
	const found = [];
	( function walk( node ) {
		( node.children || [] ).forEach( function( child ) { found.push( child ); walk( child ) } );
	} )( root );
	return found;
}

// A recording element, rather than the no-op stub the model checks share:
// what is under test is exactly which attributes the renderer sets
ctx.document.createElement = element;
ctx.Nino.content = { getText : function( key ) { return 'fill:'+ key } };

const mount = element('div');
ctx.Nino.adminUi.table( {
	mount 	: mount,
	columns	: [ { key : 'uri', label : 'Uri', type : 'string' } ],
	rows 		: [ { uri : '/a' }, { uri : '/b' } ],
	labels 	: { search : 'Search rows', empty : 'Nothing here', noMatch : 'No match' },
} );

const drawn 		= descendants( mount );
const searchBox	= drawn.filter( el => el.type === 'search' )[0];
const steps 		= drawn.filter( el => el.className === 'nino-admin-table-step' );
const sizeSelect= drawn.filter( el => el.className === 'nino-admin-table-size' )[0];

check( 'the table drew its toolbar, its pager and its size select', searchBox !== undefined && steps.length === 2 && sizeSelect !== undefined );
check( 'the search box is named, not only hinted at', searchBox.getAttribute('aria-label') === 'Search rows' );
check( 'both pager arrows carry a name rather than only a glyph',
	steps[0].getAttribute('aria-label') === 'fill:/_admin/common/label/prevpage'
	&& steps[1].getAttribute('aria-label') === 'fill:/_admin/common/label/nextpage'
	&& steps[0].textContent === '\u2039' && steps[1].textContent === '\u203a' );
check( '...and so does the rows-per-page select', sizeSelect.getAttribute('aria-label') === 'fill:/_admin/common/label/perpage' );

// A caller with a word of its own is still the one that decides
const named = element('div');
ctx.Nino.adminUi.table( {
	mount 	: named,
	columns	: [ { key : 'uri', label : 'Uri', type : 'string' } ],
	rows 		: [ { uri : '/a' } ],
	labels 	: { search : 'Search', empty : '', noMatch : '', prev : 'Zurück', next : 'Weiter', pageSize : 'Zeilen' },
} );
const namedSteps = descendants( named ).filter( el => el.className === 'nino-admin-table-step' );
check( 'a caller\'s own words win over the shared fills', namedSteps[0].getAttribute('aria-label') === 'Zurück' && namedSteps[1].getAttribute('aria-label') === 'Weiter' );

/*	table( { filter } ): a select left of the search, in the same bar. The table does not filter by it - it draws, and tells the caller, who loads or filters	*/
const told = [];
const filtered = element('div');
ctx.Nino.adminUi.table( {
	mount 	: filtered,
	columns	: [ { key : 'uri', label : 'Uri', type : 'string' } ],
	rows 		: [ { uri : '/a' }, { uri : '/b' }, { uri : '/c' } ],
	labels 	: { search : 'Search blocks', empty : 'Nothing here', noMatch : 'No match' },
	filter 	: { options : [ { value : '', label : 'All blocks' }, { value : 'own', label : 'Own blocks' } ], value : 'own', label : 'Kind of block', onChange : function( value ) { told.push( value ) } },
} );
const filterDrawn = descendants( filtered );
const filterToolbar = filterDrawn.filter( el => String( el.className ).includes('nino-admin-table-toolbar') )[0];
const filterSelect = filterDrawn.filter( el => el.tagName === 'SELECT' && String( el.className ).includes('nino-admin-filterbar-select') )[0];
const filterSearch = filterDrawn.filter( el => el.type === 'search' )[0];
check( 'a table with a filter has its select in the toolbar, before the search, both named, and the toolbar is made by the filter bar of the design system, under the own classes of the table - not a second filter bar of the page',
	filterToolbar !== undefined && filterSelect !== undefined && filterSearch !== undefined && filterToolbar.children[0] === filterSelect && filterToolbar.children[1] === filterSearch
	&& filterToolbar.getAttribute('role') === 'search' && filterToolbar.className.split(' ').includes('nino-admin-filterbar') === false && String( filterToolbar.className ).includes('nino-admin-table-toolbar--filtered')
	&& filterSelect.getAttribute('aria-label') === 'Kind of block' && filterSearch.getAttribute('aria-label') === 'Search blocks' && filterSearch.className === 'nino-admin-table-search' );
check( '...the select offers the options and holds the value it was given, and is an ordinary select: a stop of the Tab key, and the arrow keys and Enter are the browser\'s',
	filterSelect.children.length === 2 && filterSelect.children.map( o => o.value ).join() === ',own' && filterSelect.children.map( o => o.textContent ).join() === 'All blocks,Own blocks' && filterSelect.value === 'own' && filterSelect.tabIndex !== -1 );
filterSelect.value = '';
fire( filterSelect, 'change' );
check( '...a choice is told to the caller, with the value', told.join('|') === '' && told.length === 1 );
check( '...and the table does not filter by it: every row is still drawn', filterDrawn.filter( el => el.tagName === 'TR' && el.parentNode && el.parentNode.tagName === 'TBODY' ).length === 3 );
const bare = element('div');
ctx.Nino.adminUi.table( { mount : bare, columns : [ { key : 'uri', label : 'Uri', type : 'string' } ], rows : [ { uri : '/a' } ], labels : { search : 'Search' } } );
check( 'a table without a filter has no select in its toolbar and no class of one', descendants( bare ).filter( el => el.tagName === 'SELECT' && String( el.className ).includes('nino-admin-filterbar-select') ).length === 0 && descendants( bare ).filter( el => String( el.className ).includes('nino-admin-table-toolbar--filtered') ).length === 0 );
const emptied = element('div');
ctx.Nino.adminUi.table( { mount : emptied, columns : [ { key : 'uri', label : 'Uri', type : 'string' } ], rows : [], labels : { search : 'Search' }, filter : { options : [ { value : 'a', label : 'A' } ], label : 'Kind' } } );
check( 'a table with a filter keeps its toolbar where a kind has no rows: the way back to the others is there', descendants( emptied ).filter( el => String( el.className ).includes('nino-admin-table-toolbar') )[0].classList.contains('nino-admin-hidden') === false );

/*	Which column the table is ordered by was drawn and not said: a ::after
	glyph on the sorted header, plus a class. A generated glyph is exactly
	what a screen reader is not handed, so the header says it in the attribute
	the pattern has for it - and an unsorted header saying "none" is what
	tells the reader the column can be sorted at all	*/
const sortable = element('div');
ctx.Nino.adminUi.table( {
	mount 	: sortable,
	columns	: [ { key : 'uri', label : 'Uri', type : 'string' }, { key : 'n', label : 'N', type : 'integer' } ],
	rows 		: [ { uri : '/b', n : 2 }, { uri : '/a', n : 1 } ],
	labels 	: { search : 'Search', empty : '', noMatch : '' },
} );
const headers = descendants( sortable ).filter( el => el.tagName === 'TH' );
check( 'an unsorted table says every column may be sorted', headers.length === 2 && headers.every( th => th.getAttribute('aria-sort') === 'none' ) );

const sortButtons = descendants( sortable ).filter( el => el.className === 'nino-admin-table-sort' );
fire( sortButtons[1], 'click' );
check( 'the column the table is ordered by says so, and in which direction', headers[1].getAttribute('aria-sort') === 'ascending' && headers[0].getAttribute('aria-sort') === 'none' );
fire( sortButtons[1], 'click' );
check( '...and says it again the other way round on a second press', headers[1].getAttribute('aria-sort') === 'descending' );
fire( sortButtons[0], 'click' );
check( '...and the column that lost the sort goes back to none', headers[1].getAttribute('aria-sort') === 'none' && headers[0].getAttribute('aria-sort') === 'ascending' );

// A column may say that a row's cell counts as empty when it is sorted: the table asks it and
// puts such a row after the others, whichever way the column runs
const lentTable = element('div');
ctx.Nino.adminUi.table( {
	mount 	: lentTable,
	columns	: [ { key : 'uri', label : 'Uri', type : 'string' }, { key : 's', label : 'S', type : 'string', absent : row => row.lent === true } ],
	rows 		: [ { uri : '/lent', s : 'a', lent : true }, { uri : '/own-b', s : 'b' }, { uri : '/own-c', s : 'c' } ],
	labels 	: { search : 'Search', empty : '', noMatch : '' },
} );
const lentSort = descendants( lentTable ).filter( el => el.className === 'nino-admin-table-sort' )[1];
const lentOrder = () => descendants( lentTable ).filter( el => el.tagName === 'TR' && el.dataset !== undefined && el.dataset.row !== undefined ).map( el => el.dataset.row ).join();
fire( lentSort, 'click' );
const ascending = lentOrder();
fire( lentSort, 'click' );
check( 'a table orders a row its column calls absent after the others, ascending or descending', ascending === '/own-b,/own-c,/lent' && lentOrder() === '/own-c,/own-b,/lent' );


/*	A column with no label is a column of a row's own buttons: its sort button
	would be announced as nothing and offer an order nobody can name. A row is a
	stop of the Tab key on its own only where it holds no control - the one that
	stands in it is the stop, and a row that was one as well made two for the
	same thing	*/
ctx.document.createElement = function( tag ) {
	const el = element( tag );
	// A row is no stop of the Tab key in a browser until it is given a tabindex
	if( tag === 'tr' )
		el.tabIndex = -1;
	return el;
};

const opened = [];
const actions = element('div');
ctx.Nino.adminUi.table( {
	mount 	: actions,
	columns	: [
		{ key : 'uri', label : 'Uri', type : 'string' },
		{ key : 'actions', label : '', type : 'string', render : function( value, row ) {
			if( row.uri === '/plain' )
				return 'text';
			// A node, as the table takes one into a cell as it is: it asks whether the
			// cell is an Object of its own context, which a stand-in made here is not
			const open = element('button');
			Object.setPrototypeOf( open, vm.runInContext( 'Object.prototype', ctx ) );
			open.nodeType = 1;
			open.textContent = 'Open';
			return open;
		} },
		{ key : 'forced', label : '', sortable : true, type : 'string' },
		{ key : 'quiet', label : 'Quiet', sortable : false, type : 'string' },
	],
	rows 		: [ { uri : '/button' }, { uri : '/plain' } ],
	labels 	: { search : 'Search', empty : '', noMatch : '' },
	onRowClick : function( row ) { opened.push( row.uri ) },
} );

const actionHeads = descendants( actions ).filter( el => el.tagName === 'TH' );
const actionSorts = descendants( actions ).filter( el => el.className === 'nino-admin-table-sort' );
check( 'a column with a label is sorted by its button, and so is one that says it may be sorted', actionHeads[0].querySelector('button') !== null && actionHeads[2].querySelector('button') !== null && actionSorts.length === 2 );
check( '...a column without a label has no sort button, nor has one that says it may not', actionHeads[1].querySelector('button') === null && actionHeads[3].querySelector('button') === null );
check( '...and it claims no sort order either: aria-sort says "none" only of a column that can be sorted', actionHeads[0].getAttribute('aria-sort') === 'none' && actionHeads[1].getAttribute('aria-sort') === null && actionHeads[3].getAttribute('aria-sort') === null );

const bodyRows = descendants( actions ).filter( el => el.tagName === 'TR' && el.classList.contains('is-clickable') );
check( 'a row that holds a button of its own is not a stop of the Tab key: the button is', bodyRows.length === 2 && bodyRows[0].tabIndex === -1 );
check( '...a row that holds none is, so that it can be opened from the keyboard', bodyRows[1].tabIndex === 0 );
check( 'a row carries the identity of its record - the row key - for the caller that finds it again after the table was drawn anew', bodyRows.map( row => row.dataset.row ).join() === '/button,/plain' );

fire( bodyRows[1], 'keydown', { key : 'Enter' } );
check( 'Enter on the row itself opens it', opened.join() === '/plain' );
fire( bodyRows[0], 'keydown', { key : 'Enter', target : descendants( bodyRows[0] ).filter( el => el.tagName === 'BUTTON' )[0] } );
check( '...Enter on a button inside the row is the button\'s and does not open the row as well', opened.join() === '/plain' );
fire( bodyRows[0], 'click' );
check( 'a click on a row opens it as before', opened.join() === '/plain,/button' );

/*	The search reads what a cell shows: a column with a drawing function is
	found by the text it draws, and no longer by the raw value behind it	*/
const found = element('div');
ctx.Nino.adminUi.table( {
	mount 	: found,
	columns	: [
		{ key : 'uri', label : 'Uri', type : 'string' },
		{ key : 'state', label : 'State', type : 'string', render : function( value ) { return value === 1 ? 'Active' : 'Inactive' } },
	],
	rows 		: [ { uri : '/one', state : 1 }, { uri : '/two', state : 0 } ],
	labels 	: { search : 'Search', empty : '', noMatch : '' },
} );
const foundBox = descendants( found ).filter( el => el.type === 'search' )[0];
const foundRows = () => descendants( found ).filter( el => el.tagName === 'TR' && el.dataset !== undefined && el.dataset.row !== undefined ).map( el => el.dataset.row ).join();
foundBox.value = 'Active';
fire( foundBox, 'input' );
const byShown = foundRows();
foundBox.value = '1';
fire( foundBox, 'input' );
check( 'the search reads the text a cell shows: what a drawing function makes is found, the raw value behind it is not', byShown === '/one,/two' && foundRows() === '' );
foundBox.value = 'Inactive';
fire( foundBox, 'input' );
check( '...and a part of the shown text narrows to the rows that show it', foundRows() === '/two' );

/*	The choice of rows: table( { select } ). A first column of boxes, one in the head for the rows the search matches, a bar with what can be done
	with the chosen ones; the search, the sort and the page keep the choice, new rows drop the keys that are gone. Without the option the table
	has none of it	*/
// The words of the workbench, so that what the bar says is what it says to a person; an icon is an svg of the document's own
const words = fills( '_admin/text/en_US.php' );
ctx.Nino.content.getText = key => words[key] ?? '';
ctx.document.createElementNS = ( space, tag ) => element( tag );
// A call that throws is a check that fails, with its name - not the end of the run
const attempt = fn => { try { return fn() } catch( error ) { return false } };
const classOf = ( el, name ) => String( el.className ).split(' ').includes( name );
const twelve = () => Array.from( { length : 12 }, ( _, at ) => ( { uri : '/r'+ ( at + 1 ), name : 'Row '+ ( at + 1 ) } ) );
const draw = ( extra ) => {
	const mount = element('div');
	const ran = [];
	ran.openers = [];
	const handle = ctx.Nino.adminUi.table( Object.assign( {
		mount : mount,
		columns : [ { key : 'name', label : 'Name', type : 'string' }, { key : 'uri', label : 'Uri', type : 'string' } ],
		rows : twelve(),
		labels : { search : 'Search', empty : '', noMatch : '' },
		select : { actions : [ { key : 'drop', label : 'Drop', danger : true, run : ( keys, opener ) => { ran.push( keys ); ran.openers.push( opener ) } }, { key : 'keep', label : 'Keep', run : ( keys, opener ) => { ran.push( keys ); ran.openers.push( opener ) } } ] },
	}, extra || {} ) );
	return { mount : mount, ran : ran, handle : handle };
};
const boxes = ( t ) => descendants( t.mount ).filter( el => classOf( el, 'nino-admin-table-check' ) );
const rowBoxes = ( t ) => boxes( t ).slice( 1 );
const headBox = ( t ) => boxes( t )[0];
const press = ( box, shift ) => { box.checked = box.checked !== true; fire( box, 'click', { shiftKey : shift === true } ) };
const barOf = ( t ) => descendants( t.mount ).filter( el => classOf( el, 'nino-admin-table-selection' ) )[0];
const searchOf = ( t ) => descendants( t.mount ).filter( el => el.type === 'search' )[0];

const plain = attempt( () => draw( { select : undefined } ) );
check( 'without select the table has no box, no column for it and no bar', plain !== false && boxes( plain ).length === 0 && descendants( plain.mount ).filter( el => classOf( el, 'nino-admin-table-select' ) || classOf( el, 'nino-admin-table-selection' ) ).length === 0 && plain.handle.selected()  .length === 0 );

const choice = draw();

check( 'with select every row has a box named by the text of its first column, the head a box of its own, in a first column', boxes( choice ).length === 13 && rowBoxes( choice )[0].getAttribute('aria-label') === 'Row 1'
	&& descendants( choice.mount ).filter( el => el.tagName === 'TR' )[0].children[0].className === 'nino-admin-table-select' );
check( 'the bar is not drawn while nothing is chosen, and the head says none', classOf( barOf( choice ), 'nino-admin-hidden' ) === true && headBox( choice ).checked === false && headBox( choice ).indeterminate === false );

press( rowBoxes( choice )[1] );
check( 'one chosen: the bar shows with the count, the row is marked, the head says some; selected() has its key', classOf( barOf( choice ), 'nino-admin-hidden' ) === false && barOf( choice ).children[0].textContent.includes('1')
	&& headBox( choice ).indeterminate === true && headBox( choice ).checked === false && choice.handle.selected().join() === '/r2' );

press( headBox( choice ) );
check( 'the head chooses the rows of the page and says all; pressed again it takes them away', choice.handle.selected().length === 12 && headBox( choice ).checked === true && headBox( choice ).indeterminate === false
	&& ( press( headBox( choice ) ), choice.handle.selected().length === 0 && classOf( barOf( choice ), 'nino-admin-hidden' ) === true ) );

press( rowBoxes( choice )[0] );
const query = searchOf( choice );
query.value = 'Row 1';
fire( query, 'input' );
check( 'a search keeps the choice, also of rows it hides, and the head speaks for the rows that are matched (Row 1, 10, 11, 12)', choice.handle.selected().join() === '/r1' && rowBoxes( choice ).length === 4 && headBox( choice ).indeterminate === true );
press( headBox( choice ) );
query.value = '';
fire( query, 'input' );
check( '...choosing all of them adds those four to the one that was, nothing else', choice.handle.selected().join() === '/r1,/r10,/r11,/r12' );

choice.handle.setRows( twelve().filter( row => row.uri !== '/r10' && row.uri !== '/r12' ) );
check( 'rows that are drawn anew drop the keys that are gone and keep the others', choice.handle.selected().join() === '/r1,/r11' && barOf( choice ).children[0].textContent.includes('2') );

const buttonsOf = ( t ) => descendants( barOf( t ) ).filter( el => el.tagName === 'BUTTON' );
fire( buttonsOf( choice )[1], 'click' );
check( 'an action of the bar is handed the keys of the chosen rows, in the order of the rows; the one that takes something away is a danger button', choice.ran.length === 1 && choice.ran[0].join() === '/r1,/r11' && classOf( buttonsOf( choice )[0], 'nino-admin-btn-danger' ) === true );
check( '...and the button it was pressed with, which a dialog it opens gives the focus back to', choice.ran.openers.length === 1 && choice.ran.openers[0] === buttonsOf( choice )[1] );

fire( buttonsOf( choice )[buttonsOf( choice ).length - 1], 'click' );
check( 'Clear selection takes every choice away and hides the bar', choice.handle.selected().length === 0 && classOf( barOf( choice ), 'nino-admin-hidden' ) === true );

const paged = draw( { pageSize : 5, pageSizes : [ 5, 50 ] } );
const stepsOf = t => descendants( t.mount ).filter( el => el.className === 'nino-admin-table-step' );
const hiddenOf = t => descendants( barOf( t ) ).filter( el => classOf( el, 'nino-admin-table-selection-hidden' ) )[0];
const allOf = t => descendants( barOf( t ) ).filter( el => el.tagName === 'BUTTON' )[2];
press( headBox( paged ) );
check( 'the head chooses the rows of the page that is shown, not those of the other pages: 12 rows on pages of 5', rowBoxes( paged ).length === 5 && paged.handle.selected().join() === '/r1,/r2,/r3,/r4,/r5' && headBox( paged ).checked === true );
check( 'the bar offers the rows of the other pages with their number - all 12 matches - and says nothing is out of sight yet', classOf( allOf( paged ), 'nino-admin-hidden' ) === false && allOf( paged ).textContent.includes('12') && classOf( hiddenOf( paged ), 'nino-admin-hidden' ) === true );
fire( stepsOf( paged )[1], 'click' );
check( 'on the next page the bar says how many of the chosen are not on it, and the head speaks for the page: none of it chosen', classOf( hiddenOf( paged ), 'nino-admin-hidden' ) === false && /5/.test( hiddenOf( paged ).textContent ) && headBox( paged ).checked === false && headBox( paged ).indeterminate === false );
fire( allOf( paged ), 'click' );
check( 'the offer chooses every match, and is gone when there is nothing more to offer; nothing is out of sight then but what the page does not show: 7', paged.handle.selected().length === 12 && classOf( allOf( paged ), 'nino-admin-hidden' ) === true && /7/.test( hiddenOf( paged ).textContent ) );
paged.handle.clearSelection();
check( 'the live region has the number, and is empty again when nothing is chosen', ( press( rowBoxes( paged )[0] ), descendants( paged.mount ).filter( el => el.getAttribute('aria-live') === 'polite' )[0].textContent.includes('1') ) && ( paged.handle.clearSelection(), descendants( paged.mount ).filter( el => el.getAttribute('aria-live') === 'polite' )[0].textContent === '' ) );

// the anchor of Shift and a click is a row, not a place on a page
const anchored = draw( { pageSize : 5, pageSizes : [ 5, 50 ] } );
press( rowBoxes( anchored )[1] );
fire( stepsOf( anchored )[1], 'click' );
press( rowBoxes( anchored )[3], true );
check( 'a box touched on the first page is no anchor on the second: Shift and a click there chooses the box that was pressed and nothing else', anchored.handle.selected().join() === '/r2,/r9' );
const sorted = draw( { pageSize : 5, pageSizes : [ 5, 50 ] } );
press( rowBoxes( sorted )[0] );
fire( descendants( sorted.mount ).filter( el => el.className === 'nino-admin-table-sort' )[0], 'click' );
press( rowBoxes( sorted )[3], true );
check( '...nor after a sort, a search or new rows', sorted.handle.selected().length === 2 );

// the key keeps its type; the order is the order of the rows; a table with no rows has a head that cannot be pressed
const numbers = draw( { rowKey : 'id', rows : [ { id : 3, name : 'c' }, { id : 1, name : 'a' }, { id : 2, name : 'b' } ], columns : [ { key : 'name', label : 'Name', type : 'string' } ] } );
press( rowBoxes( numbers )[2] );
press( rowBoxes( numbers )[0] );
check( 'a key is as it is in the row - a number stays one - and selected() is in the order of the rows, not of the choice', numbers.handle.selected().join() === '3,2' && numbers.handle.selected().every( key => typeof key === 'number' ) );
const nothing = draw( { rows : [] } );
check( 'a table with no rows has a head that cannot be pressed and no bar', headBox( nothing ).disabled === true && classOf( barOf( nothing ), 'nino-admin-hidden' ) === true );

const ranged = draw();
press( rowBoxes( ranged )[2] );
press( rowBoxes( ranged )[6], true );
check( 'Shift and a click chooses the range from the last box touched', ranged.handle.selected().join() === '/r3,/r4,/r5,/r6,/r7' );
press( rowBoxes( ranged )[4], true );
check( '...and takes a range away in the state of the box that was pressed', ranged.handle.selected().join() === '/r3,/r4' );
ranged.handle.clearSelection();
check( 'clearSelection() does the same from outside', ranged.handle.selected().length === 0 && rowBoxes( ranged ).every( box => box.checked === false ) );

// --- the actions of a row ------------------------------------------------------------

const rowsWith = ( count, extra ) => draw( Object.assign( { select : undefined, rows : [ { uri : '/x', name : 'X' } ], actions : () => Array.from( { length : count }, ( _, at ) => ctx.Nino.adminUi.iconButton( 'x', 'Action '+ at, null, { small : true } ) ) }, extra || {} ) );
const menus = ( t ) => descendants( t.mount ).filter( el => classOf( el, 'nino-admin-menu' ) );

check( 'a row with up to three actions has them as buttons and no menu', attempt( () => menus( rowsWith( 3 ) ).length === 0 && menus( rowsWith( 1 ) ).length === 0 ) === true );
check( 'a row with more has the first two and a menu for the rest; actionsInline 2 puts the third in the menu', attempt( () => menus( rowsWith( 5 ) ).length === 1 && menus( rowsWith( 3, { actionsInline : 2 } ) ).length === 1 ) === true );


// --- select.clearOnChange: the choice is of what is in view (what the directory sets) -------------------------------------------

{
	const scoped = draw( { select : { actions : [ { key : 'x', label : 'Do', run : function() {} } ], clearOnChange : true } } );
	const query2 = searchOf( scoped );
	press( rowBoxes( scoped )[0] );
	query2.value = 'Row 1';
	fire( query2, 'input' );
	check( 'with clearOnChange a search gives the choice up - and the number said to a screen reader follows rows that go', scoped.handle.selected().length === 0 );
	query2.value = '';
	fire( query2, 'input' );
	press( rowBoxes( scoped )[0] );
	press( rowBoxes( scoped )[1] );
	scoped.handle.setRows( twelve().filter( row => row.uri !== '/r2' ) );
	check( '...and the live region says the true number after setRows()', scoped.handle.selected().join() === '/r1' && descendants( scoped.mount ).filter( el => el.getAttribute('aria-live') === 'polite' )[0].textContent.includes('1') );
	press( rowBoxes( scoped )[0] );
	scoped.handle.refilter();
	check( 'refilter() gives the choice up as well', scoped.handle.selected().length === 0 );

	const kept = draw();
	press( rowBoxes( kept )[0] );
	searchOf( kept ).value = 'Row 1';
	fire( searchOf( kept ), 'input' );
	kept.handle.refilter();
	check( 'a table that does not say so keeps the choice through a search and a refilter, as it always has', kept.handle.selected().join() === '/r1' );
}

done();
