/**
 *	Nino										A compact filesystembased php framework
 *	admin-keys-js-smoke.js		The keys without a modifier of the workbench shell (Nino.admin.keysOfShell in
 *											_admin/assets/script.js) and the names of keys (Nino.adminUi.keys() in
 *											_admin/assets/Nino.admin.js): "/" puts the focus in the search field of the view, "?" lists
 *											the keys, and neither does anything where a person is typing, where a dialog or a menu has
 *											the page, or where the key is held or part of a composition
 *
 *											The page is the real shell and the real dialog block in the stand-in of tests/harness.js. The
 *											words are the keys of the text files: the suite pins that every key it asks for is there in
 *											both languages and what the list holds as a structure, never a word
 *
 *	Usage: node tests/admin-keys-js-smoke.js
 */

'use strict';

const { check, done, element, findAll, adminPage, fills, source } = require( './harness.js' );

const de = fills( '_admin/text/de_DE.php' );
const en = fills( '_admin/text/en_US.php' );

/**
 *	A page of the workbench with the keys wired: a pane on screen with a search field that is hidden and one that is shown,
 *	a pane of another panel without any, the account menu, a record that is not open
 *
 *	@return		{Object}
 */
function shell() {

	const page = adminPage( { routes : [], backups : [] }, { screen : 'routes' } );
	const doc = page.doc;
	const ids = {};
	const stage = { onScreen : null, open : [] };
	const field = function( shown, name ) {
		const input = element('input');
		input.type = 'search';
		input.id = name;
		input.getClientRects = function() { return shown === true ? [ {} ] : [] };
		input.selected = 0;
		input.select = function() { input.selected++ };
		return input;
	};

	const routes = element('div');
	routes.dataset.panel = 'routes';
	const hidden = field( false, 'hidden' );
	const shown = field( true, 'shown' );
	const later = field( true, 'later' );
	const search = [ hidden, shown, later ];
	routes.querySelectorAll = function( selector ) { return selector === 'input[type=search]' ? search : [] };

	const backups = element('div');
	backups.dataset.panel = 'backups';
	backups.querySelectorAll = function() { return [] };

	stage.onScreen = routes;

	const toggle = element('button');
	toggle.setAttribute( 'aria-expanded', 'false' );
	const menu = element('div');
	const inside = element('button');
	menu.appendChild( inside );
	ids['admin-nav-ui-toggle'] = toggle;
	ids['admin-nav-ui-menu'] = menu;

	const baseId = doc.getElementById;
	const baseAll = doc.querySelectorAll;
	doc.getElementById = function( id ) { return id in ids ? ids[id] : baseId( id ) };
	doc.querySelector = function( selector ) { return selector === '#admin-content-wrap > [data-panel]:not([hidden])' ? stage.onScreen : null };
	doc.querySelectorAll = function( selector ) {
		return selector === 'dialog[open]' ? page.dialogs.filter( function( dialog ) { return dialog.open === true } ).concat( stage.open ) : baseAll( selector );
	};

	const listeners = {};
	doc.addEventListener = function( type, fn ) { ( listeners[type] = listeners[type] ?? [] ).push( fn ) };

	page.admin.keysOfShell.init();

	return { page, doc, ui : page.ui, keys : page.admin.keysOfShell, stage, listeners, routes, backups, hidden, shown, later, toggle, menu, inside, field };
}

// A keydown as the shell gets it, and the number of times it was taken from the browser
function press( world, init ) {

	let prevented = 0;
	const event = Object.assign( { type : 'keydown', key : '/', ctrlKey : false, metaKey : false, altKey : false, shiftKey : false, repeat : false, isComposing : false, keyCode : 191, defaultPrevented : false }, init, { preventDefault : function() { prevented++ } } );

	world.listeners.keydown.forEach( function( fn ) { fn( event ) } );

	return prevented;
}

// The dialog of the list, if one is open
function listOf( world ) {

	const dialog = world.page.dialogs.filter( function( held ) { return held.open === true } )[0];

	if( dialog === undefined )
		return null;

	return {
		dialog,
		terms : findAll( dialog, function( node ) { return node.tagName === 'DT' } ),
		details : findAll( dialog, function( node ) { return node.tagName === 'DD' } ),
		keys : findAll( dialog, function( node ) { return node.tagName === 'KBD' } ),
		lists : findAll( dialog, function( node ) { return node.tagName === 'DL' } ),
		notes : findAll( dialog, function( node ) { return node.tagName === 'P' && node.className === 'nino-admin-keys-note' } ),
	};
}

console.log( 'The slash' );
{
	const world = shell();
	const { doc, hidden, shown, later, stage } = world;

	check( 'the shell listens to the document, once, with the key of the keys', ( world.listeners.keydown ?? [] ).length === 1 && world.listeners.keydown[0] === world.keys.shortcut );

	check( '"/" puts the focus in the first search field of the open view that can be seen - not the hidden one before it, not the one behind it -, selects its text, and takes the key', press( world, {} ) === 1 && doc.activeElement === shown && shown.selected === 1 && hidden.selected === 0 && later.selected === 0 );
	check( '"/" with the focus already in the search field does not take the character from it', ( function() { shown.focus(); return press( world, {} ) === 0 && doc.activeElement === shown && shown.selected === 1 } )() );

	const button = element('button');
	button.focus();
	check( '"/" from a button, from the page itself, finds the field: the focus is not typing', press( world, {} ) === 1 && doc.activeElement === shown );
	doc.activeElement.blur();
	check( '...and from the body, where nothing has the focus', press( world, {} ) === 1 && doc.activeElement === shown );

	check( 'the German keyboard: "/" is Shift+7, the key is "/" with Shift held, and it is still the key', ( function() { doc.activeElement.blur(); return press( world, { shiftKey : true } ) === 1 && doc.activeElement === shown } )() );
	check( 'the key is read from event.key and never from the place of the key: a letter on the key of the slash is no slash', ( function() { doc.activeElement.blur(); return press( world, { key : 'a', code : 'Slash', keyCode : 191 } ) === 0 && doc.activeElement === null } )() );

	check( 'Ctrl, Alt and Meta make it another key: nothing is taken', press( world, { ctrlKey : true } ) === 0 && press( world, { altKey : true } ) === 0 && press( world, { metaKey : true } ) === 0 && doc.activeElement === null );
	check( 'a held key does nothing, and is not taken', press( world, { repeat : true } ) === 0 && doc.activeElement === null );
	check( 'a key in a composition (an IME) is the IME\'s: not taken, nothing moves', press( world, { isComposing : true } ) === 0 && press( world, { keyCode : 229 } ) === 0 && doc.activeElement === null );
	check( 'a key that another listener took is left alone', press( world, { defaultPrevented : true } ) === 0 && doc.activeElement === null );

	// Where a person types
	const typed = function( node, label ) {
		node.focus();
		const taken = press( world, {} ) + press( world, { key : '?', shiftKey : true } );
		const stays = doc.activeElement === node && listOf( world ) === null;
		node.blur();
		check( '"/" and "?" in '+ label +' are characters: nothing is taken, the focus stays, no list opens', taken === 0 && stays );
	};

	typed( element('input'), 'a text field' );
	typed( world.field( true, 'other' ), 'another search field' );
	typed( element('textarea'), 'a text area' );
	typed( element('select'), 'a select' );
	typed( Object.assign( element('div'), { isContentEditable : true } ), 'an element that is edited (the rich text, a page of the Builder)' );

	// A view without a field
	stage.onScreen = world.backups;
	check( 'a view without a search field keeps the key: nothing is taken and the focus does not move', press( world, {} ) === 0 && doc.activeElement === null );
	stage.onScreen = world.routes;

	const noRects = world.field( false, 'none' );
	world.routes.querySelectorAll = function() { return [ noRects ] };
	check( '...a view whose fields are all out of sight is a view without one', press( world, {} ) === 0 && doc.activeElement === null );
	world.routes.querySelectorAll = function( selector ) { return selector === 'input[type=search]' ? [ hidden, shown, later ] : [] };

	const locked = world.field( true, 'locked' );
	locked.disabled = true;
	world.routes.querySelectorAll = function() { return [ locked, shown ] };
	check( '...a field that is locked cannot take the focus: the next one does', press( world, {} ) === 1 && doc.activeElement === shown );
	world.routes.querySelectorAll = function( selector ) { return selector === 'input[type=search]' ? [ hidden, shown, later ] : [] };
	doc.activeElement.blur();

	const inDialog = world.field( true, 'dialog' );
	inDialog.closest = function( selector ) { return selector === 'dialog' ? {} : null };
	world.routes.querySelectorAll = function() { return [ inDialog ] };
	check( '...a field that sits in a dialog is not the field of the view', press( world, {} ) === 0 && doc.activeElement === null );
	world.routes.querySelectorAll = function( selector ) { return selector === 'input[type=search]' ? [ hidden, shown, later ] : [] };

	// What stands over the view
	const stood = world.page.dialogs.length;
	world.ui.choiceDialog( { title : 'Question', message : 'A question', choices : [ { value : 'ok', label : 'Ok', kind : 'primary' } ], onChoose : function() {} } );
	check( 'a dialog that is open has the page: "/" and "?" are no keys of the page behind it', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 && doc.activeElement !== shown && world.page.dialogs.length === stood + 1 );
	world.page.dialogs[world.page.dialogs.length - 1].close();
	check( '...as soon as it is answered the keys work on the page', press( world, {} ) === 1 && doc.activeElement === shown );
	doc.activeElement.blur();

	stage.open.push( { open : true } );
	check( 'the record of an entry is a dialog that is open: the keys do nothing over it', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 );
	stage.open.length = 0;

	world.ui._sheet = {};
	check( '...and the sheet of the properties of a part is one too', press( world, {} ) === 0 );
	world.ui._sheet = null;

	world.ui._choiceOpen = true;
	check( '...and so is a dialog that has just been asked for, before the page lists it as open', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 );
	world.ui._choiceOpen = false;

	// A menu that has the focus
	const expanded = element('button');
	expanded.setAttribute( 'aria-haspopup', 'menu' );
	expanded.setAttribute( 'aria-expanded', 'true' );
	expanded.focus();
	check( 'a button of an open menu has the focus: "/" and "?" are the menu\'s', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 && doc.activeElement === expanded );
	expanded.setAttribute( 'aria-expanded', 'false' );
	check( '...a button whose menu is closed does not hold the keys', press( world, {} ) === 1 && doc.activeElement === world.shown );
	doc.activeElement.blur();

	const group = element('button');
	group.className = 'nino-admin-nav-group';
	group.setAttribute( 'aria-expanded', 'true' );
	group.focus();
	check( 'the heading of a group of the rail is open and opens nothing over the page: it is no menu', press( world, {} ) === 1 && doc.activeElement === world.shown );
	doc.activeElement.blur();

	// The head of an accordion says aria-expanded and nothing else: it opens no menu, and "?" works with the focus on it
	const head = element('button');
	head.setAttribute( 'aria-expanded', 'true' );
	head.focus();
	check( 'the head of an open accordion is no menu: "?" opens the list with the focus on it', press( world, { key : '?' } ) === 1 && listOf( world ) !== null );
	listOf( world ).dialog.close();
	head.focus();
	check( '...and "/" finds the field', press( world, {} ) === 1 && doc.activeElement === world.shown );
	doc.activeElement.blur();

	// The menu of a menu button: the focus stands on an item, which has no aria-expanded
	const list = element('div');
	list.setAttribute( 'role', 'menu' );
	const item = element('button');
	item.setAttribute( 'role', 'menuitem' );
	list.appendChild( item );
	item.focus();
	check( 'the focus is on an item of a menu: "/" and "?" are the menu\'s', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 && doc.activeElement === item && listOf( world ) === null );
	world.ui._menuClose = function() {};
	element('button').focus();
	check( 'a menu of a menu button is open (the shared block says so) and the focus is elsewhere: the keys are still not the page\'s', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 );
	world.ui._menuClose = null;
	check( '...closed, they are', press( world, {} ) === 1 );
	doc.activeElement.blur();

	world.toggle.setAttribute( 'aria-expanded', 'true' );
	world.inside.focus();
	check( 'the account menu is open and the focus is in it: the keys are the menu\'s', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 );
	const outside = element('button');
	outside.focus();
	world.toggle.focus();
	check( '...and with the focus on its button, opened with Enter: the keys are the menu\'s', press( world, {} ) === 0 && press( world, { key : '?' } ) === 0 && listOf( world ) === null );
	outside.focus();
	check( '...the account menu is open and the focus has left it: "?" works on the page', press( world, { key : '?' } ) === 1 && listOf( world ) !== null );
	listOf( world ).dialog.close();
	outside.focus();
	check( '...and "/" does', press( world, {} ) === 1 && doc.activeElement === world.shown );
	world.shown.blur();
	world.inside.focus();
	world.toggle.setAttribute( 'aria-expanded', 'false' );
	check( '...closed, the focus on the same button holds nothing', press( world, {} ) === 1 );
}

console.log( 'The list of the keys' );
{
	const world = shell();
	const { doc, ui, keys } = world;
	const opener = element('button');
	opener.focus();

	check( '"?" opens the list in a dialog and takes the key, so that no question mark is typed anywhere', press( world, { key : '?', shiftKey : true } ) === 1 && listOf( world ) !== null && ui._choiceOpen === true );

	const shown = listOf( world );
	const rows = keys.ROWS;

	check( 'the list is a description list: a term and a detail for every row, one list, in the order of the rows', shown.lists.length === 1 && shown.terms.length === rows.length && shown.details.length === rows.length );
	check( 'every key is a <kbd> - one for each combination of a row - named by Nino.adminUi.keys()', shown.keys.length === rows.reduce( function( sum, row ) { return sum + row[0].length }, 0 ) && shown.keys.map( function( node ) { return node.textContent } ).join() === rows.map( function( row ) { return row[0].map( function( combo ) { return ui.keys( combo ).label } ).join() } ).join() );
	check( 'what a key does is the text of the key the row names', shown.details.map( function( node ) { return node.textContent } ).join() === rows.map( function( row ) { return row[1] } ).join() );
	check( 'the list names the slash, the question mark, the palette, saving, Escape and the keys of the record', [ '/', '?', 'mod+k', 'mod+s', 'esc', 'alt+shift+left', 'alt+shift+right' ].every( function( combo ) { return rows.some( function( row ) { return row[0].indexOf( combo ) !== -1 } ) } ) );
	check( 'a sentence under the list says that the keys do not work in the preview: it is the text of its key', shown.notes.length === 1 && shown.notes[0].textContent === '/_admin/keys/preview' && shown.dialog.children.length > 0 );
	check( 'the dialog has a title and one button that closes it', shown.dialog.attributes['aria-labelledby'] !== undefined && findAll( shown.dialog, function( node ) { return node.tagName === 'BUTTON' } ).length === 1 );

	check( '"?" with the list open opens no second one', press( world, { key : '?', shiftKey : true } ) === 0 && world.page.dialogs.filter( function( held ) { return held.open === true } ).length === 1 );

	shown.dialog.close();
	check( 'Escape closes the list and gives the focus back to what had it', ui._choiceOpen === false && doc.activeElement === opener );

	check( 'the question mark without Shift (a layout that has a key of its own) opens the list as well', press( world, { key : '?' } ) === 1 && listOf( world ) !== null );
	listOf( world ).dialog.close();
	check( 'Ctrl+? and Alt+? open nothing', press( world, { key : '?', ctrlKey : true } ) === 0 && press( world, { key : '?', altKey : true } ) === 0 && listOf( world ) === null );
	check( 'a held "?" and one in a composition open nothing', press( world, { key : '?', repeat : true } ) === 0 && press( world, { key : '?', isComposing : true } ) === 0 && listOf( world ) === null );
	check( '"?" opens the list over a view without a search field too', ( function() { world.stage.onScreen = world.backups; const taken = press( world, { key : '?' } ); const opened = listOf( world ) !== null; if( opened ) listOf( world ).dialog.close(); return taken === 1 && opened } )() );

	check( 'every word the list asks for is in both languages and is not empty, and the two languages say it differently', ( function() {

		const asked = [ '/_admin/keys/title', '/_admin/keys/preview' ].concat( keys.ROWS.map( function( row ) { return row[1] } ), [ '/_admin/common/label/close' ] );

		return asked.every( function( key ) { return typeof de[key] === 'string' && de[key] !== '' && typeof en[key] === 'string' && en[key] !== '' && de[key] !== en[key] } );
	} )() );
}

console.log( 'The list in a narrow window' );
{
	// A row of two keys makes the column of the keys as wide as the window lets it, and the words got what is left (measured in Chromium: 13 px at
	// 320 px). The narrow window has a rule of its own for the columns of the list; what it says is the stylesheet's, measured in the browser
	const css = source( '_admin/assets/style.css' );
	const columns = function( body ) { const found = /grid-template-columns:([^;]*);/.exec( body ); return found === null ? null : found[1].trim() };
	const wide = /\.nino-admin-keys \{([^}]*)\}/.exec( css );
	const narrow = /@media \(max-width: [^)]*\) \{\s*:where\(\.nino-admin\) \.nino-admin-keys \{([^}]*)\}/.exec( css );

	check( 'the list has columns, and a window narrower than a breakpoint gives it columns of its own', wide !== null && narrow !== null && columns( wide[1] ) !== null
		&& columns( narrow[1] ) !== null && columns( narrow[1] ) !== columns( wide[1] ) );
}

console.log( 'The names of the keys' );
{
	// One page for each language and platform: the words of the language are the text file of the suite's choice
	const as = function( words, platform, agent ) {

		const world = shell();
		world.page.box.navigator = agent === undefined ? { platform : platform } : { platform : platform, userAgentData : { platform : agent } };
		world.page.Nino.content.getText = function( key ) { return words[key] ?? key };

		return world.ui.keys;
	};

	// Words that no literal of the code can equal: every word of a key name has to come from the text it is given
	const fixture = function( tag ) { return { '/_admin/keys/ctrl' : tag+ '-c', '/_admin/keys/alt' : tag+ '-a', '/_admin/keys/shift' : tag+ '-s', '/_admin/keys/esc' : tag+ '-e' } };
	const fxde = fixture('de');
	const fxen = fixture('en');

	const mac = as( fxde, 'MacIntel' );
	const win = as( fxde, 'Win32' );
	const english = as( fxen, 'Linux x86_64' );

	check( 'a Mac shows the symbols of its keys: Cmd, Alt and Shift are written as signs, in one word', mac( 'mod+k' ).label === '\u2318K' && mac( 'mod+s' ).label === '\u2318S' && mac( 'alt+shift+left' ).label === '\u2325\u21E7\u2190' && mac( 'alt+shift+right' ).label === '\u2325\u21E7\u2192' );
	check( 'elsewhere the words of the language: Strg, Alt, Umschalt in German, Ctrl, Alt, Shift in English, joined by a plus', win( 'mod+s' ).label === fxde['/_admin/keys/ctrl']+ '+S' && win( 'alt+shift+left' ).label === [ fxde['/_admin/keys/alt'], fxde['/_admin/keys/shift'], '\u2190' ].join('+') && english( 'mod+s' ).label === fxen['/_admin/keys/ctrl']+ '+S' && english( 'alt+shift+left' ).label === [ fxen['/_admin/keys/alt'], fxen['/_admin/keys/shift'], '\u2190' ].join('+') );
	check( '...the two languages call the first modifier by different words', win( 'mod+k' ).label !== english( 'mod+k' ).label );
	check( 'a key alone is itself: the slash, the question mark and a letter; Escape is the word of the language', win( '/' ).label === '/' && win( '?' ).label === '?' && mac( '/' ).label === '/' && win( 'esc' ).label === fxde['/_admin/keys/esc'] && mac( 'esc' ).label === fxde['/_admin/keys/esc'] );
	check( 'aria-keyshortcuts: Control and Meta for "mod", the names of the keys of the arrows, Escape - the same in every language', win( 'mod+s' ).aria === 'Control+S' && english( 'mod+s' ).aria === 'Control+S' && mac( 'mod+s' ).aria === 'Meta+S' && win( 'alt+shift+left' ).aria === 'Alt+Shift+ArrowLeft' && mac( 'alt+shift+right' ).aria === 'Alt+Shift+ArrowRight' && win( 'esc' ).aria === 'Escape' && win( '/' ).aria === '/' && win( '?' ).aria === '?' );
	check( 'the platform a browser has in navigator.userAgentData wins over the old navigator.platform', as( fxde, 'Win32', 'macOS' )( 'mod+k' ).label === '\u2318K' && as( fxde, 'MacIntel', 'Windows' )( 'mod+k' ).label !== '\u2318K' );
	check( 'an iPad and an iPhone are a Mac for the keys; Linux and Windows are not', as( fxde, 'iPad' )( 'mod+k' ).label === '\u2318K' && as( fxde, 'iPhone' )( 'mod+k' ).label === '\u2318K' && as( fxde, 'Linux armv81' )( 'mod+k' ).label !== '\u2318K' && as( fxde, '' )( 'mod+k' ).label !== '\u2318K' );
	check( 'the words are asked of the text files by key: every key the names use is there in both languages', [ 'ctrl', 'alt', 'shift', 'esc' ].every( function( name ) { return typeof de['/_admin/keys/'+ name] === 'string' && de['/_admin/keys/'+ name] !== '' && typeof en['/_admin/keys/'+ name] === 'string' && en['/_admin/keys/'+ name] !== '' } ) );
}

console.log( 'A button that a key presses' );
{
	const on = function( words, platform ) {

		const world = shell();
		world.page.box.navigator = { platform : platform };
		world.page.Nino.content.getText = function( key ) { return words[key] ?? key };

		return world.ui;
	};

	const win = on( de, 'Win32' );
	const english = on( en, 'Linux x86_64' );
	const mac = on( de, 'MacIntel' );
	const named = win.button( 'Save', function() {}, { name : 'Save', keys : 'mod+s' } );

	check( 'a button with keys says them: aria-keyshortcuts as a screen reader has them, and a tooltip of its name and the key as the keyboard writes it', named.getAttribute('aria-keyshortcuts') === 'Control+S' && named.title === 'Save ('+ win.keys('mod+s').label+ ')' && win.keys('mod+s').label !== '' );
	check( '...its aria-label stays the name alone: the key is no part of what a screen reader calls it', named.getAttribute('aria-label') === 'Save' );
	check( '...the key is the one of the language of the interface, and a Mac has the sign of its key', english.button( 'Save', null, { name : 'Save', keys : 'mod+s' } ).title === 'Save ('+ english.keys('mod+s').label+ ')' && english.keys('mod+s').label !== win.keys('mod+s').label
		&& mac.button( 'Save', null, { name : 'Save', keys : 'mod+s' } ).title === 'Save (\u2318S)' && mac.button( 'Save', null, { name : 'Save', keys : 'mod+s' } ).getAttribute('aria-keyshortcuts') === 'Meta+S' );

	const plain = win.button( 'Speichern', null, { keys : 'mod+s' } );

	check( 'a button without a name has the word it shows as its name in the tooltip, and no aria-label: its word is its name', plain.title === 'Speichern ('+ win.keys('mod+s').label+ ')' && plain.getAttribute('aria-label') === null && plain.getAttribute('aria-keyshortcuts') === 'Control+S' );

	const apart = win.button( 'Go', null, { name : 'Open the thing', keys : 'mod+s' } );
	const wordless = win.button( '', null, { keys : 'mod+s' } );

	check( 'the name is the aria-label where there is one, not the word the button shows', apart.title === 'Open the thing ('+ win.keys('mod+s').label+ ')' && apart.getAttribute('aria-label') === 'Open the thing' );
	check( 'a button with neither a name nor a word has the key alone as its tooltip', wordless.title === win.keys('mod+s').label );

	const without = win.button( 'Save', null, { name : 'Save' } );
	const bare = win.button( 'Save', null );

	check( 'a button without keys has none: no aria-keyshortcuts, and the name alone as its tooltip', without.getAttribute('aria-keyshortcuts') === null && without.title === 'Save' && bare.getAttribute('aria-keyshortcuts') === null && ( bare.title ?? '' ) === '' );

	const second = win.button( 'Create', null, { keys : 'mod+s' } );
	const first = second.title;

	win.keys.mark( second, 'mod+s' );
	check( 'marking a button once more writes the same, and a button whose word changed is marked with the new word', second.title === first && ( second.textContent = 'Save', win.keys.mark( second, 'mod+s' ).title === 'Save ('+ win.keys('mod+s').label+ ')' ) );
	check( 'the mark is what button() calls: one way to mark a button, for the one that is not made by button() as well', ( function() { const raw = element('button'); raw.textContent = 'Go'; return win.keys.mark( raw, 'mod+k' ) === raw && raw.getAttribute('aria-keyshortcuts') === 'Control+K' && raw.title === 'Go ('+ win.keys('mod+k').label+ ')' } )() );
}

done();
