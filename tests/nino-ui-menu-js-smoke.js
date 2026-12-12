/**
 *	Nino						A compact filesystembased php framework
 *	nino-ui-menu-js-smoke.js	DOM-light checks for Nino.adminUi.menuButton(), the
 *								menu of the workbench (WAI-ARIA "Menu Button"), and
 *								for the row of a table that has more actions than it
 *								shows: the first two stand, the rest are in the menu.
 *
 *								Pinned: the roles and states of the trigger and the list,
 *								the keys that open it, walk it and close it with the focus
 *								given back, a press beside it, one open at a time, what
 *								takes something away last and in red, a disabled item that
 *								is read and not pressed, and that a row with up to three
 *								actions is as it was.
 *
 *	Usage: node tests/nino-ui-menu-js-smoke.js
 */

'use strict';

const vm = require('vm');
const { check, done, load, element, findAll, documentOf } = require( './harness.js' );

const page = element('div');
const doc = documentOf( page );
const listeners = {};
const focusCalls = [];

doc.createElement = function( tag ) {
	const created = element( tag );
	created.getBoundingClientRect = function() { return { top : 100, bottom : 124, left : 500, right : 524, width : 180, height : 90 } };

	// A browser scrolls the page to bring the element into view when it takes the focus, unless it is told not to: the scroll event of that is what the mock sends
	// (to the listeners of the document, as one does) when focus() is called without preventScroll. What focus() was called with is kept
	const focusing = created.focus;

	created.focus = function( options ) {
		focusCalls.push( options );
		focusing.call( created );

		if( options === undefined || options.preventScroll !== true )
			( listeners.scroll || [] ).forEach( fn => fn( { target : element('div') } ) );
	};

	return created;
};
doc.addEventListener = function( name, fn ) { ( listeners[name] = listeners[name] || [] ).push( fn ) };
doc.removeEventListener = function( name, fn ) { listeners[name] = ( listeners[name] || [] ).filter( held => held !== fn ) };

const sandbox = { console : console, document : doc };
sandbox.window = sandbox;
sandbox.innerHeight = 800;
sandbox.addEventListener = function() {};
sandbox.removeEventListener = function() {};
sandbox.Nino = { content : { getText : function( key ) { return key } } };
load( '_admin/assets/Nino.admin.js', vm.createContext( sandbox ) );

const adminUi = sandbox.Nino.adminUi;
const key = ( node, name ) => { const event = { prevented : false }; node.dispatchEvent( { type : 'keydown', bubbles : true, key : name, preventDefault : function() { event.prevented = true }, stopPropagation : function() {} } ); return event };
const items = menu => findAll( menu.list, el => el.tagName === 'BUTTON' );
const attempt = fn => { try { return fn() } catch( error ) { return false } };
const thrown = fn => { try { fn() } catch( error ) { return error.name } return null };

console.log( 'Nino.adminUi.menuButton - the menu\n' );

const pressed = [];
const menu = adminUi.menuButton( { label : 'More actions', items : [
	{ label : 'Remove', danger : true, onClick : function() { pressed.push( 'remove' ) } },
	{ label : 'Copy', onClick : function() { pressed.push( 'copy' ) } },
	{ label : 'Locked', disabled : true, onClick : function() { pressed.push( 'locked' ) } },
	{ label : 'Rename', onClick : function() { pressed.push( 'rename' ) } },
] } );
page.appendChild( menu.el );

check( 'the trigger is a button that names the menu, has a name and says it is closed; the list is a menu of menuitems, hidden',
	menu.button.getAttribute('aria-haspopup') === 'menu' && menu.button.getAttribute('aria-expanded') === 'false' && menu.button.getAttribute('aria-label') === 'More actions' && menu.button.getAttribute('aria-controls') === menu.list.id
	&& menu.list.getAttribute('role') === 'menu' && menu.list.hidden === true && items( menu ).every( item => item.getAttribute('role') === 'menuitem' && item.tabIndex === -1 ) );
check( 'what takes something away is last, whatever the order it was given in, and red; the others keep their order',
	items( menu ).map( item => item.textContent ).join() === 'Copy,Locked,Rename,Remove' && items( menu )[3].className.split(' ').includes('nino-admin-menu-item--danger') === true );
check( 'a menu without a name for its button is refused', thrown( () => adminUi.menuButton( { label : ' ', items : [] } ) ) === 'TypeError' );

menu.button.click();
check( 'a press opens it on the first item and says so', menu.isOpen() === true && menu.button.getAttribute('aria-expanded') === 'true' && items( menu )[0].focused === true );

key( items( menu )[0], 'ArrowDown' );
check( 'Down and Up walk the items and wrap round', items( menu )[1].focused === true && ( key( items( menu )[1], 'ArrowUp' ), key( items( menu )[0], 'ArrowUp' ), items( menu )[3].focused === true ) && ( key( items( menu )[3], 'ArrowDown' ), items( menu )[0].focused === true ) );
key( items( menu )[0], 'End' );
const atEnd = items( menu )[3].focused === true;
key( items( menu )[3], 'Home' );
check( 'Home and End go to the ends', atEnd === true && items( menu )[0].focused === true );

const escape = key( items( menu )[0], 'Escape' );
check( 'Escape closes it, is not passed on, and gives the focus back to the trigger', menu.isOpen() === false && menu.button.focused === true && escape.prevented === true && menu.button.getAttribute('aria-expanded') === 'false' );

key( menu.button, 'ArrowUp' );
check( 'the Up arrow on the trigger opens it on the last item, the Down arrow on the first', menu.isOpen() === true && items( menu )[3].focused === true && ( menu.close( false ), key( menu.button, 'ArrowDown' ), items( menu )[0].focused === true ) );

menu.close( false );
menu.open();
key( items( menu )[0], 'r' );
const onRename = items( menu )[2].focused === true;
key( items( menu )[2], 'R' );
const onRemove = items( menu )[3].focused === true;
key( items( menu )[3], 'c' );
check( 'a letter goes to the next item that begins with it, whatever its case, round the list, and a letter nothing begins with leaves the focus where it is', onRename === true && onRemove === true && items( menu )[0].focused === true && ( key( items( menu )[0], 'z' ), items( menu )[0].focused === true ) );
menu.close( false );
menu.open();
key( items( menu )[0], 'Tab' );
check( 'Tab closes it and leaves the focus to the Tab key', menu.isOpen() === false );

menu.open();
items( menu )[1].click();
check( 'a disabled item is read and not pressed: it says aria-disabled and does nothing, and the menu stays', items( menu )[1].getAttribute('aria-disabled') === 'true' && pressed.length === 0 && menu.isOpen() === true );

items( menu )[2].click();
check( 'a choice closes it, gives the focus back to the trigger and calls the item', menu.isOpen() === false && menu.button.focused === true && pressed.join() === 'rename' );

menu.open();
( listeners.click || [] ).forEach( fn => fn( { target : element('div') } ) );
check( 'a press beside it closes it - and a press inside it does not', menu.isOpen() === false && ( menu.open(), ( listeners.click || [] ).forEach( fn => fn( { target : items( menu )[0] } ) ), menu.isOpen() === true ) );

const other = adminUi.menuButton( { label : 'Other', items : [ { label : 'One' } ] } );
page.appendChild( other.el );
other.open();
check( 'one menu is open at a time: another that opens closes the first', menu.isOpen() === false && other.isOpen() === true );
other.close( false );

// --- the page does not scroll when the focus goes into the list ----------------------------

// On a scrolled page the focus of an item that lies behind the context bar scrolls the page, and the scroll listener of the open menu takes that for a scroll of
// the user. So the focus is set with preventScroll, and the menu stays open and the page where it is
const walked = adminUi.menuButton( { label : 'Walked', items : [ { label : 'Alpha' }, { label : 'Beta' }, { label : 'Gamma' } ] } );
page.appendChild( walked.el );
const spoken = () => focusCalls.length > 0 && focusCalls.every( options => options !== undefined && options.preventScroll === true );

focusCalls.length = 0;
walked.button.click();
check( 'a press opens it, the focus goes to the first item without scrolling, and the menu stays open', walked.isOpen() === true && items( walked )[0].focused === true && focusCalls.length === 1 && spoken() === true );
walked.close( false );

focusCalls.length = 0;
key( walked.button, 'ArrowDown' );
const openedDown = walked.isOpen() === true && items( walked )[0].focused === true;
walked.close( false );
key( walked.button, 'ArrowUp' );
check( 'the Down and Up arrows on the trigger open it, the focus goes to the first and the last item without scrolling, and the menu stays open',
	openedDown === true && walked.isOpen() === true && items( walked )[2].focused === true && focusCalls.length === 2 && spoken() === true );

focusCalls.length = 0;
key( items( walked )[2], 'ArrowDown' );
key( items( walked )[0], 'ArrowUp' );
key( items( walked )[2], 'Home' );
key( items( walked )[0], 'End' );
key( items( walked )[2], 'b' );
check( 'the arrows, Home, End and a letter walk the items without scrolling the page, and the menu stays open', walked.isOpen() === true && items( walked )[1].focused === true && focusCalls.length === 5 && spoken() === true );

( listeners.scroll || [] ).forEach( fn => fn( { target : element('div') } ) );
check( 'a scroll that comes after it has opened closes it: the list is fixed and would stand beside its trigger', walked.isOpen() === false );

// --- the place of the list, in a window and in a frame ---------------------------------

// A fixed list is placed in the window, except inside an ancestor with backdrop-filter, filter, transform or contain (the context bar of the workbench): there the
// ancestor is its frame and left/top count from the frame's corner. The mock puts the list where a browser would: the frame's corner plus its left and top
const placed = function( frame, buttonRect ) {

	const framed = adminUi.menuButton( { label : 'Framed', items : [ { label : 'One' }, { label : 'Two' } ] } );

	page.appendChild( framed.el );
	framed.button.getBoundingClientRect = function() { return buttonRect };
	framed.list.getBoundingClientRect = function() {

		const left = frame.x + ( parseFloat( framed.list.style.left ) || 0 );
		const top = frame.y + ( parseFloat( framed.list.style.top ) || 0 );

		return { top : top, bottom : top + 90, left : left, right : left + 180, width : 180, height : 90 };
	};
	framed.open();

	const first = framed.list.getBoundingClientRect();

	framed.close( false );
	framed.open();

	const at = framed.list.getBoundingClientRect();

	framed.close( false );

	return { left : at.left, top : at.top, right : at.right, firstTop : first.top, firstRight : first.right };
};

const trigger = { top : 100, bottom : 124, left : 500, right : 524, width : 24, height : 24 };
const inWindow = placed( { x : 0, y : 0 }, trigger );
const inBar = placed( { x : 225, y : 52 }, trigger );
const inBarHigh = placed( { x : 225, y : 52 }, { top : 760, bottom : 784, left : 500, right : 524, width : 24, height : 24 } );

check( 'in the window the list stands right edge to right edge, 4 px under the trigger; where the room below is short it stands above it',
	inWindow.right === 524 && inWindow.top === 128 && placed( { x : 0, y : 0 }, { top : 760, bottom : 784, left : 500, right : 524, width : 24, height : 24 } ).top === 760 - 4 - 90 );
check( 'inside a frame that is not the window (the context bar: backdrop-filter and a size container) it stands where it does in the window: the offset of the frame is taken off',
	inBar.right === 524 && inBar.top === 128 );
check( 'inside such a frame it flips above the trigger where the room below is short, as it does in the window', inBarHigh.top === 760 - 4 - 90 );

const rect = ( top, bottom, left, right ) => ( { top : top, bottom : bottom, left : left, right : right, width : right - left, height : bottom - top } );
const midBar = placed( { x : 225, y : 52 }, rect( 706, 730, 500, 524 ) );
const nearEdgeBar = placed( { x : 225, y : 52 }, rect( 100, 124, 76, 100 ) );
const nearEdgeWindow = placed( { x : 0, y : 0 }, rect( 100, 124, 76, 100 ) );

check( 'a menu that is opened a second time stands at its trigger as the first time did, in a frame and in the window: the position of the first time is not part of the measure',
	inBar.right === 524 && inBar.top === 128 && inBar.firstRight === 524 && inBar.firstTop === 128 && inWindow.right === 524 && inWindow.top === 128 );
check( 'whether it flips above is decided in the window: a trigger 730 px down (bottom of the list at 824 of 800) flips inside a frame that begins 52 px down, too',
	midBar.top === 706 - 4 - 90 );
check( 'the 4 px at the left edge of the window hold inside a frame as well: a trigger within the width of the list of that edge puts the list at 4 px of the window',
	nearEdgeBar.left === 4 && nearEdgeWindow.left === 4 );

// --- the row of a table ------------------------------------------------------------

const button = ( name, danger ) => adminUi.iconButton( 'x', name, function() { pressed.push( name ) }, { small : true, danger : danger === true } );
const spans = ( row ) => findAll( row, el => String( el.className ).split(' ').includes('nino-admin-menu') );
const row3 = adminUi._rowActionsMenu( [ button('a'), button('b'), button('c', true) ] );

check( 'a row with up to three actions is as it was: three buttons, no menu', spans( row3 ).length === 0 && findAll( row3, el => el.tagName === 'BUTTON' ).length === 3 );

const row5 = attempt( () => adminUi._rowActionsMenu( [ button('a'), button('b'), button('c'), button('d', true), button('e') ] ) );
const row5Menu = row5 === false ? element('div') : spans( row5 )[0];
const row5Items = findAll( row5Menu, el => el.getAttribute('role') === 'menuitem' );

check( 'with more the first two stand and the rest are in a menu named "More actions" - the one that takes something away last - and an item presses the button it stands for',
	row5 !== false && row5.children.slice( 0, 2 ).map( el => el.getAttribute('aria-label') ).join() === 'a,b' && row5.children[2] === row5Menu && row5Items.map( el => el.textContent ).join() === 'c,e,d'
	&& findAll( row5Menu, el => el.getAttribute('aria-haspopup') === 'menu' ).length === 1 && ( row5Items[2].click(), pressed[pressed.length - 1] === 'd' ) );
check( 'a table that says two stand inline puts the third in the menu as well; a number outside 2 to 3 is the one nearest',
	spans( adminUi._rowActionsMenu( [ button('a'), button('b'), button('c') ], 2 ) ).length === 1 && spans( adminUi._rowActionsMenu( [ button('a'), button('b'), button('c') ], 9 ) ).length === 0 && spans( adminUi._rowActionsMenu( [ button('a'), button('b'), button('c') ], 0 ) ).length === 0 );

done();
