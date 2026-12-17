/**
 *	Nino						A compact filesystembased php framework
 *	nino-ui-lists-js-smoke.js	DOM-light checks for the blocks of a list: Nino.adminUi.list()
 *											and its rows, rowActions(), emptyState(), table() with its search and
 *											its column of actions, chip(), filterBar() and tabs(). Held by structure -
 *											what opens, what is a tab stop, what is refused - and by no word.
 *
 *	Usage: node tests/nino-ui-lists-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, load, source, element, findAll, fire, fills, documentOf } = require( './harness.js' );

const mount = element('div');
const sandbox = { console : console, document : documentOf( mount ) };

// The stand-in keeps the text of an element as a field beside its children. In a browser the text written into an element is its one
// text node: writing it takes every child away, and a child appended after it stands after the sentence. The elements of this
// suite's document note both - wiped, where text is written over children, and appended, the children that came in by appendChild()
// after the text - so that a card of an empty list that a browser would draw as the sentence alone, or with its title under the
// sentence, is red here too
{
	const create = sandbox.document.createElement;
	sandbox.document.createElement = function( tag ) {
		const el = create( tag );
		let text = '';
		el.wiped = false;
		el.appended = [];
		Object.defineProperty( el, 'textContent', {
			get : function() { return text },
			set : function( value ) {
				if( el.children.length > 0 )
					el.wiped = true;
				text = String( value );
			},
		} );
		const append = el.appendChild;
		el.appendChild = function( child ) {
			if( text !== '' )
				el.appended.push( child );
			return append.call( el, child );
		};
		return el;
	};
}
sandbox.window = sandbox;
sandbox.Nino = { content : { getText : function( key ) { return fills( '_admin/text/en_US.php' )[key] ?? '' } } };
load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );
const adminUi = sandbox.Nino.adminUi;

function all( root, tag, className ) {
	return findAll( root, function( el ) { return el.tagName === tag.toUpperCase() && ( className === undefined || el.className.split(/\s+/).includes( className ) ) } );
}

function rowsOf( group ) {
	return all( group, 'li' );
}

// The error comes from the context the script runs in, which has its own RangeError: it is told by its name
function thrown( fn, name ) {
	try { fn() } catch( e ) { return e.name === name }
	return false;
}

console.log( 'Nino.adminUi - the blocks of a list\n' );

// --- list() ---------------------------------------------------------------------------------------------

const opened = [];
const group = adminUi.list( [
	{ key : 'a', title : 'Alpha', detail : 'the first', onOpen : function( row ) { opened.push( row.key ) } },
	{ key : 'b', title : 'Beta', href : '#beta', onOpen : function( row ) { opened.push( row.key ) } },
	{ key : 'c', title : 'Gamma', badge : 'new' },
], { title : 'Letters', level : 3 } );
const rows = rowsOf( group );

check( 'a list is a group with a heading of the section-title class and one <ul> of rows, each carrying its key',
	group.tagName === 'SECTION' && all( group, 'h3', 'nino-admin-section-title' ).length === 1 && all( group, 'ul', 'nino-admin-list' ).length === 1
	&& rows.length === 3 && rows.map( function( li ) { return li.dataset.row } ).join() === 'a,b,c' );

const target = all( rows[0], 'button', 'nino-admin-row-open' )[0];

check( 'a row that opens is a button, the first thing in its line, and it holds the title and the second line',
	target !== undefined && target.type === 'button' && target.parentNode.children[0] === target
	&& findAll( target, function( el ) { return el.tagName === 'STRONG' && el.textContent === 'Alpha' } ).length === 1
	&& findAll( target, function( el ) { return el.tagName === 'SMALL' && el.textContent === 'the first' } ).length === 1 );

fire( target, 'click' );
check( 'a press on a row opens it with the row it was made from', opened.join() === 'a' );

const link = all( rows[1], 'a', 'nino-admin-row-open' )[0];
let prevented = false;
fire( link, 'click', { preventDefault : function() { prevented = true } } );
check( 'a row with an address is a link to it, and a press hands the opening to the caller', link.href === '#beta' && opened.join() === 'a,b' && prevented === true );
check( 'a button and a link are in the tab order, which the keyboard presses with Enter',
	[ target, link ].every( function( el ) { return el.tabIndex === 0 } ) );

check( 'a row that does not open has no target and no chevron, and one that opens has a chevron the screen reader skips',
	all( rows[2], 'button' ).length === 0 && all( rows[2], 'a' ).length === 0 && all( rows[2], 'span', 'nino-admin-row-chev' ).length === 0
	&& all( rows[0], 'span', 'nino-admin-row-chev' )[0].getAttribute('aria-hidden') === 'true' );
check( 'the badge stands after the title, the row with no second line is the dense one',
	findAll( rows[2], function( el ) { return el.tagName === 'STRONG' } )[0].children.some( function( el ) { return el.className.includes('nino-admin-badge') } )
	&& rows[2].classList.contains('is-dense') === true && rows[0].classList.contains('is-dense') === false );

const style = source( '_admin/assets/style.css' );
check( 'the height of a row is the token: the row of a second line the row height, the one without the dense one',
	/\.nino-admin-list-row > \.nino-admin-row \{[^}]*min-height: var\(--nino-admin-row-height\)/s.test( style )
	&& /\.nino-admin-list-row\.is-dense > \.nino-admin-row \{[^}]*min-height: var\(--nino-admin-row-dense\)/s.test( style ) );

// --- the actions of a row ---------------------------------------------------------------------------------

const small = function( text, kind ) { return adminUi.button( text, null, { kind : kind, small : true } ) };

const acted = adminUi.list( [ { key : 'x', title : 'X', onOpen : function() {}, actions : [ small( 'Delete', 'danger' ), small( 'Copy' ), small( 'Edit', 'secondary' ) ] } ] );
const buttons = all( all( acted, 'span', 'nino-admin-row-actions' )[0], 'button' );

check( 'a row holds at most three actions and the dangerous one stands last, whatever the order it was given in',
	buttons.length === 3 && buttons[2].textContent === 'Delete' && buttons[0].textContent === 'Copy' && buttons[1].textContent === 'Edit' );
check( 'a fourth action is refused', thrown( function() { adminUi.rowActions( [ small('a'), small('b'), small('c'), small('d') ] ) }, 'RangeError' )
	&& thrown( function() { adminUi.list( [ { title : 'X', actions : [ small('a'), small('b'), small('c'), small('d') ] } ] ) }, 'RangeError' ) );
check( 'the actions stand outside the target, so a press on one is not a press on the row',
	all( all( acted, 'button', 'nino-admin-row-open' )[0], 'button' ).length === 0 );

// --- emptyState() -----------------------------------------------------------------------------------------

const lone = adminUi.emptyState( 'Nothing' );
const made = adminUi.button( 'New', null, { kind : 'primary' } );
const guided = adminUi.emptyState( 'Nothing', made );
const titled = adminUi.emptyState( 'Nothing', undefined, { icon : 'mail', title : 'Empty' } );
const sentence = adminUi.emptyState( 'Nothing', undefined, { icon : false } );

// What an icon draws, as the attributes of its parts: two icons are the same drawing where these are equal
function drawing( svg ) {
	return JSON.stringify( svg.children.map( function( part ) { return [ part.tagName, part.attributes ] } ) );
}

function iconOf( box ) {
	return all( box, 'span', 'nino-admin-none-icon' )[0];
}

check( 'an empty state is one box that holds a sentence: a div of the class, the sentence as its text, and no title where none was given',
	lone.tagName === 'DIV' && lone.className === 'nino-admin-empty' && lone.textContent === 'Nothing' && all( lone, 'div', 'nino-admin-none-title' ).length === 0 );
check( 'with a next step the box has the class of that form, says its sentence and ends in the button',
	guided.textContent === 'Nothing' && guided.tagName === 'DIV' && guided.className.split(/\s+/).includes('nino-admin-empty') && guided.className.split(/\s+/).includes('nino-admin-empty--action') && guided.children[guided.children.length - 1] === made && lone.className.includes('--action') === false );
check( 'the box has an icon in a circle, hidden from a screen reader, and it is the inbox where none is asked for',
	iconOf( lone ) !== undefined && iconOf( lone ).getAttribute('aria-hidden') === 'true' && iconOf( lone ).children.length === 1 && iconOf( lone ).children[0].tagName === 'SVG' && drawing( iconOf( lone ).children[0] ) === drawing( adminUi.icon('inbox') ) && drawing( adminUi.icon('inbox') ) !== drawing( adminUi.icon('mail') ) );
check( 'the icon that is asked for is the one drawn, and the title follows it',
	drawing( iconOf( titled ).children[0] ) === drawing( adminUi.icon('mail') ) && titled.children.map( function( el ) { return el.className } ).join() === 'nino-admin-none-icon,nino-admin-none-title' && all( titled, 'div', 'nino-admin-none-title' )[0].textContent === 'Empty' );
check( 'the sentence is written into the box before the icon and the title go in, and they stand before it: only the button comes after the sentence',
	[ lone, guided, titled, sentence ].every( function( box ) { return box.wiped === false } ) && lone.appended.length === 0 && titled.appended.length === 0 && guided.appended.length === 1 && guided.appended[0] === made );
check( 'an icon that is false leaves the circle out, and the sentence stays', iconOf( sentence ) === undefined && sentence.textContent === 'Nothing' );
check( 'no class inside the box carries the name of the box - a script that looks for the box by a part of its class finds the box alone',
	[ lone, guided, titled, sentence ].every( function( box ) { return findAll( box, function( el ) { return el !== box && String( el.className ).includes('nino-admin-empty') } ).length === 0 } ) );

// --- chip() and filterBar() ---------------------------------------------------------------------------------

const toggled = [];
const chip = adminUi.chip( 'Empty', { onToggle : function( on ) { toggled.push( on ) } } );

check( 'a chip is a button that says whether it is pressed, and a press turns it over and tells the caller',
	chip.tagName === 'BUTTON' && chip.type === 'button' && chip.getAttribute('aria-pressed') === 'false' );
fire( chip, 'click' );
check( '...on, and off again', chip.getAttribute('aria-pressed') === 'true' && ( fire( chip, 'click' ), chip.getAttribute('aria-pressed') === 'false' ) && toggled.join() === 'true,false' );

const typed = [];
const bar = adminUi.filterBar( { search : { value : 'x', label : 'Search', onInput : function( value ) { typed.push( value ) } }, items : [ chip ] } );

check( 'a filter bar is a search with a field that has a name, and the chips after it',
	bar.el.getAttribute('role') === 'search' && bar.input.type === 'search' && bar.input.value === 'x' && bar.input.getAttribute('aria-label') === 'Search' && bar.el.children[1] === chip );
bar.input.value = 'ab';
fire( bar.input, 'input' );
check( '...and typing is told to the caller', typed.join() === 'ab' );

// filterBar( { filter } ): a select left of the search, in one line, named, and a choice is told to the caller
const chosen = [];
const typedAgain = [];
const both = adminUi.filterBar( { filter : { options : [ { value : '', label : 'All' }, { value : 'own', label : 'Own' } ], value : 'own', label : 'Kind', onChange : function( value ) { chosen.push( value ) } }, search : { label : 'Search', onInput : function( value ) { typedAgain.push( value ) } }, items : [ chip ] } );

check( 'a filter bar with a filter has the select first, the search after it and the chips last, the select named and holding the value it was given',
	both.select !== null && both.el.children[0] === both.select && both.el.children[1] === both.input && both.el.children[2] === chip && both.select.tagName === 'SELECT'
	&& both.select.getAttribute('aria-label') === 'Kind' && both.select.children.length === 2 && both.select.value === 'own' && both.el.getAttribute('role') === 'search' );
both.select.value = '';
fire( both.select, 'change' );
both.input.value = 'q';
fire( both.input, 'input' );
check( '...a choice and typing are each told to the caller, and the bar filters nothing itself', chosen.length === 1 && chosen[0] === '' && typedAgain.join() === 'q' );
check( 'a filter bar without a filter has no select', bar.select === null && both.select !== bar.select );

// --- tabs() ---------------------------------------------------------------------------------------------------

const panes = [ element('div'), element('div'), element('div') ];
const picked = [];
const strip = adminUi.tabs( [ { key : 'one', label : 'One', panel : panes[0] }, { key : 'two', label : 'Two', panel : panes[1] }, { key : 'three', label : 'Three', panel : panes[2] } ], { onSelect : function( key ) { picked.push( key ) } } );
const tabs = all( strip.el, 'button' );

check( 'tabs are a tablist of tabs, the first is selected and the one stop of the Tab key',
	strip.el.getAttribute('role') === 'tablist' && tabs.every( function( tab ) { return tab.getAttribute('role') === 'tab' } )
	&& tabs.map( function( tab ) { return tab.getAttribute('aria-selected') } ).join() === 'true,false,false' && tabs.map( function( tab ) { return tab.tabIndex } ).join() === '0,-1,-1' );
check( 'each tab names its pane and the other panes are hidden',
	panes.every( function( pane, at ) { return pane.getAttribute('role') === 'tabpanel' && pane.getAttribute('aria-labelledby') === tabs[at].id && tabs[at].getAttribute('aria-controls') === pane.id } )
	&& panes.map( function( pane ) { return pane.hidden } ).join() === 'false,true,true' );

tabs[0].focus();
fire( tabs[0], 'keydown', { key : 'ArrowRight' } );
check( 'the right arrow selects the next tab and moves the focus to it', picked.join() === 'two' && tabs[1].focused === true && tabs[1].getAttribute('aria-selected') === 'true' && panes[1].hidden === false && panes[0].hidden === true );
fire( tabs[1], 'keydown', { key : 'ArrowLeft' } );
fire( tabs[0], 'keydown', { key : 'ArrowLeft' } );
check( 'the left arrow goes back, and from the first tab it wraps to the last', picked.join() === 'two,one,three' && tabs[2].getAttribute('aria-selected') === 'true' );
check( 'a strip wraps into a second row where it does not fit, and never scrolls sideways', strip.el.classList.contains('nino-admin-tabs--wrap') === true
	&& /\.nino-admin-tabs--wrap \{[^}]*flex-wrap: wrap;/s.test( style ) );

// A tab may carry a pill: the word stays out of the name of the tab, and is said again in place
const counted = adminUi.tabs( [ { key : 'a', label : 'Alpha', badge : 12 }, { key : 'b', label : 'Beta' }, { key : 'c', label : 'Gamma', badge : 0 } ] );
const pill = tab => all( tab, 'span' ).filter( function( el ) { return el.classList.contains('nino-admin-badge') && el.classList.contains('nino-admin-tab-badge') } );
check( 'a tab with a badge has the pill of the workbench after its label, a tab without has none, and a zero is a count like any other',
	pill( counted.tabs.a ).map( function( el ) { return el.textContent } ).join() === '12' && pill( counted.tabs.b ).length === 0 && pill( counted.tabs.c ).map( function( el ) { return el.textContent } ).join() === '0'
	&& counted.tabs.a.textContent === 'Alpha' && counted.badge('a') === '12' && counted.badge('b') === '' );
counted.badge( 'a', 3 );
counted.badge( 'b', 'new' );
counted.badge( 'c', null );
check( '...badge( key, text ) says it again in place: one pill at most, one for a tab that had none, none for an empty word', pill( counted.tabs.a ).map( function( el ) { return el.textContent } ).join() === '3' && pill( counted.tabs.b ).map( function( el ) { return el.textContent } ).join() === 'new' && pill( counted.tabs.c ).length === 0 );

// --- table(): the search, the column of actions, the empty answer ------------------------------------------------

const table = element('div');
const pressed = [];
const clicked = [];

adminUi.table( {
	mount : table,
	search : true,
	rowKey : 'key',
	columns : [ { key : 'name', label : 'Name', type : 'string' }, { key : 'version', label : 'Version', type : 'string' } ],
	rows : [ { key : 'a', name : 'Alpha', version : '1.0' }, { key : 'b', name : 'Beta', version : '2.0' }, { key : 'c', name : 'Gamma', version : '3.0' } ],
	labels : { search : 'Search', empty : 'Nothing yet', noMatch : 'No hit' },
	actions : function( row ) { return [ adminUi.button( 'Delete', function() { pressed.push( row.key ) }, { kind : 'danger', small : true } ), adminUi.button( 'Edit', null, { small : true } ) ] },
	onRowClick : function( row ) { clicked.push( row.key ) },
} );

const body = function() { return all( table, 'tbody' )[0].children };
const field = all( table, 'input' )[0];
const empty = function() { return all( table, 'div', 'nino-admin-empty' )[0] };

check( 'a table with a search has the field over the full width, and the rows under it', all( table, 'div', 'nino-admin-table-toolbar--wide' ).length === 1 && field.type === 'search' && body().length === 3 );
check( 'the column of the actions has no head and no sort button, the labelled ones have both',
	all( table, 'th' ).length === 3 && all( table, 'th' )[2].textContent === '' && all( all( table, 'th' )[2], 'button' ).length === 0 && all( table, 'button', 'nino-admin-table-sort' ).length === 2 );
check( 'every row has its actions in its last cell, the dangerous one last', body().every( function( tr ) {
	const cell = tr.children[tr.children.length - 1];
	return cell.className.includes('nino-admin-table-actions') && all( cell, 'button' ).length === 2 && all( cell, 'button' )[1].textContent === 'Delete';
} ) );

field.value = 'bet';
fire( field, 'input' );
check( 'the search keeps the rows that match and draws only those, with no request', body().length === 1 && body()[0].dataset.row === 'b' );

field.value = 'zzz';
fire( field, 'input' );
check( 'a search that finds nothing shows the empty state of the table with the word for it, and no rows',
	body().length === 0 && empty().textContent === 'No hit' && empty().classList.contains('nino-admin-hidden') === false );

field.value = '';
fire( field, 'input' );
const first = body()[0];
all( first, 'button' )[1].dispatchEvent( { type : 'click', bubbles : true } );
first.dispatchEvent( { type : 'click', bubbles : true } );
check( 'a press on the row opens it, a press on a button of the row does not', clicked.join() === 'a' );

// --- table(): more text to search, a search that is given and told, the chevron of a row that opens

const second = element('div');
const typedInto = [];

adminUi.table( {
	mount : second, search : true, rowKey : 'key', query : 'hidden',
	columns : [ { key : 'name', label : 'Name', type : 'string' } ],
	rows : [ { key : 'a', name : 'Alpha', note : 'a hidden word' }, { key : 'b', name : 'Beta', note : '' } ],
	labels : { search : 'Search', empty : 'None', noMatch : 'No hit' },
	searchText : function( row ) { return row.note },
	onQuery : function( query ) { typedInto.push( query ) },
	onRowClick : function() {},
} );

const body2 = function() { return all( second, 'tbody' )[0].children };
const field2 = all( second, 'input' )[0];

check( 'a table draws with the search it is given, and reads what searchText says of a row beside its columns', field2.value === 'hidden' && body2().length === 1 && body2()[0].dataset.row === 'a' );
field2.value = 'bet';
fire( field2, 'input' );
check( 'what is typed is told to the caller, so that a table drawn again can be given it back', typedInto.join() === 'bet' && body2().length === 1 && body2()[0].dataset.row === 'b' );
check( 'a row that opens has the chevron the screen reader skips, in the last cell',
	all( body2()[0], 'span', 'nino-admin-row-chev' ).length === 1 && all( body2()[0], 'span', 'nino-admin-row-chev' )[0].getAttribute('aria-hidden') === 'true' );

// --- table(): the card of an empty list keeps its icon where the table is redrawn ---------------------------------

{
	const third = element('div');
	const shown = adminUi.table( {
		mount : third, search : true, rowKey : 'key', emptyIcon : 'mail',
		columns : [ { key : 'name', label : 'Name', type : 'string' } ],
		rows : [],
		labels : { search : 'Search', empty : 'Nothing yet', emptyTitle : 'Empty', noMatch : 'No hit' },
	} );
	const card = function() { return all( third, 'div', 'nino-admin-empty' ) };
	const hasIcon = function() { return card().length === 1 && iconOf( card()[0] ) !== undefined && drawing( iconOf( card()[0] ).children[0] ) === drawing( adminUi.icon('mail') ) };
	const titleOf = function() { return all( card()[0], 'div', 'nino-admin-none-title' ).map( function( el ) { return el.textContent } ).join() };
	const textOf = function() { return card()[0].wiped === false && card()[0].appended.length === 0 ? card()[0].textContent : '' };
	const hidden = function() { return card()[0].classList.contains('nino-admin-hidden') };

	check( 'a table with no rows is the card with the icon that was given, the title and the sentence', hasIcon() && titleOf() === 'Empty' && textOf() === 'Nothing yet' && hidden() === false );

	shown.setRows( [] );
	shown.setRows( [] );

	check( 'a table redrawn with no rows has the card with its icon and its title - the sentence is no text written over the card', hasIcon() && titleOf() === 'Empty' && textOf() === 'Nothing yet' );

	const typed = all( third, 'input' )[0];
	typed.value = 'zzz';
	fire( typed, 'input' );

	check( 'a search over no rows finds nothing to search and says the same as before: the icon and the title', hasIcon() && titleOf() === 'Empty' && textOf() === 'Nothing yet' );

	typed.value = '';
	fire( typed, 'input' );
	shown.setRows( [ { key : 'a', name : 'Alpha' }, { key : 'b', name : 'Beta' } ] );

	check( 'with rows the card is hidden', hidden() === true );

	typed.value = 'zzz';
	fire( typed, 'input' );

	check( 'a search that finds nothing among rows is the card with the sentence alone: no icon, no title', card().length === 1 && iconOf( card()[0] ) === undefined && card()[0].children.length === 0 && textOf() === 'No hit' && hidden() === false );

	typed.value = '';
	fire( typed, 'input' );
	shown.setRows( [] );

	check( 'and with the rows taken away the icon and the title are back', hasIcon() && titleOf() === 'Empty' && textOf() === 'Nothing yet' && hidden() === false );

	const plain = element('div');
	adminUi.table( { mount : plain, rowKey : 'key', columns : [ { key : 'name', label : 'Name', type : 'string' } ], rows : [], labels : { empty : 'Nothing yet' } } );
	const lone = all( plain, 'div', 'nino-admin-empty' )[0];

	check( 'a table that is given no icon and no title has the inbox and no title', drawing( iconOf( lone ).children[0] ) === drawing( adminUi.icon('inbox') ) && all( lone, 'div', 'nino-admin-none-title' ).length === 0 );
}

// --- cards() --------------------------------------------------------------------------------------------

console.log( '\nNino.adminUi.cards - things whose look is the content\n' );

{
	const picture = element('div');
	const open = adminUi.button( 'Edit', null, { small : true } );
	const copy = adminUi.button( 'Duplicate', null, { small : true } );
	const cards = adminUi.cards( [
		{ key : 'nino', title : 'Nino with a name that is much too long for a line', picture : picture, badges : [ { text : 'Active', state : 'ok' }, 'Package' ], actions : [ open, copy ] },
		{ key : 'plain', title : 'Plain' },
	], { label : 'Themes' } );
	const items = all( cards, 'li' );
	const first = all( items[0], 'article' )[0];
	const head = all( first, 'div', 'nino-admin-cards-head' )[0];

	check( 'cards are a named list with one card for each item, a card of the system carrying its key', cards.tagName === 'UL' && cards.getAttribute('aria-label') === 'Themes' && items.length === 2 && first.className.split(/\s+/).includes('nino-admin-card') && first.dataset.key === 'nino' );
	check( 'a card is the picture, then ONE line of the name and its badges, then the line of buttons',
		first.children.map( el => el.className ).join() === 'nino-admin-cards-picture,nino-admin-cards-head,nino-admin-cards-actions' && first.children[0].children[0] === picture
		&& head.children[0].tagName === 'H3' && head.children.slice( 1 ).map( el => el.textContent ).join() === 'Active,Package' && head.children[1].dataset.state === 'ok' && first.children[2].children.join() === [ open, copy ].join() );
	check( '...the whole name is in the title of the heading, which the line cuts', head.children[0].title === 'Nino with a name that is much too long for a line' );
	check( 'a card without a picture, badges or buttons has none of those parts', all( items[1], 'article' )[0].children.map( el => el.className ).join() === 'nino-admin-cards-head' );
	check( 'a card with more than three buttons is refused, and a button that is cut is whole in its own title', thrown( () => adminUi.cards( [ { title : 'x', actions : [ 1, 2, 3, 4 ].map( () => adminUi.button( 'x' ) ) } ] ), 'RangeError' ) && open.title === 'Edit' );

	const sheet = source( '_admin/assets/style.css' ).replace( /\/\*[\s\S]*?\*\//g, '' );
	const rule = ( selector ) => ( sheet.split('}').map( text => text.split('{') ).find( parts => parts.length === 2 && parts[0].trim() === selector ) ?? [ '', '' ] )[1];

	check( 'the head of a card does not wrap: the name has the half of the line at least and is cut, the badges give way first - cut or gone, never the name',
		/flex-wrap:\s*nowrap/.test( rule(':where(.nino-admin) .nino-admin-cards-head') ) && /white-space:\s*nowrap/.test( rule(':where(.nino-admin) .nino-admin-cards-title') ) && /text-overflow:\s*ellipsis/.test( rule(':where(.nino-admin) .nino-admin-cards-title') )
		&& /min-width:\s*50%/.test( rule(':where(.nino-admin) .nino-admin-cards-title') ) && /flex:\s*0 1 auto/.test( rule(':where(.nino-admin) .nino-admin-cards-head > .nino-admin-badge') ) && /min-width:\s*0/.test( rule(':where(.nino-admin) .nino-admin-cards-head > .nino-admin-badge') ) );
	check( '...the whole name shows while the pointer or the focus is in the card, which the keyboard reaches by its buttons',
		/white-space:\s*normal/.test( rule(':where(.nino-admin) .nino-admin-cards-card:is(:hover, :focus-within) .nino-admin-cards-title') ) );
	check( 'the buttons stand in one line that stays in the card: they share its width and shrink, none is wider than its room; every card is as high as the highest',
		/flex-wrap:\s*nowrap/.test( rule(':where(.nino-admin) .nino-admin-cards-actions') ) && /flex:\s*1 1 auto/.test( rule(':where(.nino-admin) .nino-admin-cards-actions > button') ) && /min-width:\s*0/.test( rule(':where(.nino-admin) .nino-admin-cards-actions > button') )
		&& /grid-auto-rows:\s*1fr/.test( rule(':where(.nino-admin) .nino-admin-cards') ) );
}

// --- the pencil: a row that has one needs no "›" --------------------------------------------------------

{
	const pencil = () => adminUi.iconButton( 'pencil', 'Edit', () => {}, { small : true } );
	const bin = () => adminUi.iconButton( 'trash-2', 'Remove', () => {}, { small : true, danger : true } );
	const chevs = root => all( root, 'span', 'nino-admin-row-chev' ).length;

	check( 'an icon button carries the name of its icon as data-icon, whatever the icon is - it is what a row reads to find the pencil, the name of the action being a sentence of the page',
		pencil().getAttribute('data-icon') === 'pencil' && bin().getAttribute('data-icon') === 'trash-2' && adminUi.iconButton( 'x', 'Close' ).getAttribute('data-icon') === 'x'
		&& adminUi.button( 'Edit' ).getAttribute('data-icon') === null );

	const one = adminUi.list( [
		{ key : 'with', title : 'With', onOpen : () => {}, actions : [ pencil(), bin() ] },
		{ key : 'link', title : 'Link', href : '#x', actions : [ pencil() ] },
		{ key : 'without', title : 'Without', onOpen : () => {}, actions : [ bin() ] },
		{ key : 'word', title : 'Word', onOpen : () => {}, actions : [ adminUi.button( 'Edit', () => {}, { small : true } ) ] },
		{ key : 'bare', title : 'Bare', onOpen : () => {} },
		{ key : 'shut', title : 'Shut', actions : [ pencil() ] },
	] );
	const at = key => rowsOf( one ).find( li => li.dataset.row === key );

	check( 'list(): a row that opens and has the pencil among its actions has no "›" - by a button or by a link alike - and the row is still opened by its whole width',
		chevs( at('with') ) === 0 && chevs( at('link') ) === 0 && all( at('with'), 'button', 'nino-admin-row-open' ).length === 1 && all( at('link'), 'a', 'nino-admin-row-open' ).length === 1 );
	check( 'list(): a row that opens keeps its "›" where it has no pencil - the trash alone, a button with a word, no actions - and a row that does not open has none, pencil or not',
		chevs( at('without') ) === 1 && chevs( at('word') ) === 1 && chevs( at('bare') ) === 1 && chevs( at('shut') ) === 0 );

	const make = ( cards, rows ) => {
		const into = element('div');
		adminUi.table( { mount : into, rowKey : 'key', cards : cards, columns : [ { key : 'name', label : 'Name', type : 'string' } ], rows : rows, labels : { empty : 'None' }, onRowClick : () => {},
			actions : row => row.set === 'pencil' ? [ pencil(), bin() ] : row.set === 'menu' ? [ adminUi.iconButton( 'eye', 'View', () => {}, { small : true } ), adminUi.iconButton( 'copy', 'Copy', () => {}, { small : true } ), pencil(), bin() ] : row.set === 'bin' ? [ bin() ] : [] } );
		return into;
	};
	const ROWS = [ { key : 'a', name : 'A', set : 'pencil' }, { key : 'b', name : 'B', set : 'bin' }, { key : 'c', name : 'C', set : 'menu' }, { key : 'd', name : 'D', set : 'none' } ];

	[ false, true ].forEach( cards => {
		const into = make( cards, ROWS );
		const row = key => findAll( into, el => el.tagName === 'TR' && el.dataset.row === key )[0];

		check( 'table()'+ ( cards ? ' with cards' : '' )+ ': a row that opens has no "›" where its actions stand the pencil, and keeps it with the trash alone, with no actions, and where the pencil is behind the menu of the row (it does not stand in the row)',
			chevs( row('a') ) === 0 && chevs( row('b') ) === 1 && chevs( row('c') ) === 1 && chevs( row('d') ) === 1 );
	} );

	const quiet = element('div');
	adminUi.table( { mount : quiet, rowKey : 'key', columns : [ { key : 'name', label : 'Name', type : 'string' } ], rows : [ { key : 'a', name : 'A' } ], labels : { empty : 'None' }, actions : () => [ pencil() ] } );
	check( 'table(): a row that does not open has no "›", pencil or not', chevs( quiet ) === 0 );
}

// --- the cell of the states of the languages ---------------------------------------------------------------

{
	const into = element('div');
	const columns = [ { key : 'name', label : 'Name', type : 'string' }, { key : 'states', label : 'States', cell : 'locales' } ];
	const states = [ { locale : 'de_DE', label : 'DE', name : 'Deutsch', ok : true }, { locale : 'en_US', label : 'EN', name : 'English', ok : false } ];

	adminUi.table( { mount : into, rowKey : 'key', columns : columns, rows : [ { key : 'a', name : 'A', states : states } ], labels : { empty : 'None' } } );

	const marks = all( into, 'span', 'nino-admin-badge' );

	check( 'a mark of the states of the languages says its state by data-state and its dash, which a reader skips - and where the column gives no word, it says none for the reader',
		marks.map( b => b.dataset.state ).join() === 'ok,warn' && marks[0].children.map( c => c.tagName ).join() === '#TEXT' && marks[0].children[0].textContent === 'DE' && marks[1].children[0].textContent === 'EN' && marks[1].children.map( c => c.tagName ).join() === '#TEXT,SPAN' && marks[1].children[1].getAttribute('aria-hidden') === 'true' && all( into, 'span', 'nino-admin-sr-only' ).length === 0 );

	// What a search reads of the cell is the name of the language and the sign of its state: a search for the dash finds the rows that miss a language, as it did when the sign was drawn
	const found = element('div');
	const all2 = [ { key : 'a', name : 'A', states : states }, { key : 'b', name : 'B', states : [ { locale : 'de_DE', label : 'DE', name : 'Deutsch', ok : true } ] } ];

	adminUi.table( { mount : found, rowKey : 'key', search : true, columns : columns, rows : all2, labels : { search : 'Search', empty : 'None', noMatch : 'No hit' } } );

	const field = all( found, 'input' )[0];
	const shown = () => all( found, 'tbody' )[0].children.map( tr => tr.dataset.row ).join();

	field.value = 'English –';
	fire( field, 'input' );
	const missing = shown();
	field.value = 'Deutsch ✓';
	fire( field, 'input' );

	check( 'a search reads the cell of the states by the name of each language and the sign of its state: the dash finds the row that misses one, the tick the rows that have one', missing === 'a' && shown() === 'a,b' );
}

done();
