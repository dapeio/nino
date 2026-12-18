/**
 *	Nino										A compact filesystembased php framework
 *	admin-palette-js-smoke.js	The command palette of the workbench shell (Nino.admin.palette in
 *											_admin/assets/script.js): the filter and its marks, the groups and the sources that make
 *											them, the dialog with its combobox and its listbox, the keys that open and answer it, and the
 *											addresses visited in this session
 *
 *											The page is the real shell (router, registry of unsaved input) and the real dialog block in the
 *											stand-in of tests/harness.js, over a rail, panes and bars of the suite's own words: what the
 *											palette says comes from the keys of the text files, so a word of the workbench is not pinned
 *											here. The stand-in keeps a text as a field next to the children, so the marks are pinned on the
 *											children (the pattern of tests/nino-ui-lists-js-smoke.js)
 *
 *	Usage: node tests/admin-palette-js-smoke.js
 */

'use strict';

const { check, done, element, findAll, fire, fills, adminPage, markupWrites } = require( './harness.js' );
const foldCases = JSON.parse( require( 'fs' ).readFileSync( require( 'path' ).join( __dirname, 'fixtures', 'admin', 'fold-cases.json' ), 'utf8' ) );

const de = fills( '_admin/text/de_DE.php' );
const en = fills( '_admin/text/en_US.php' );

// --- the page: a rail, panes with tabs and bars, the account, the chips ------------------------------------------------

/**
 *	A storage as the browser has one: the entries are its own properties, the methods are not
 *
 *	@return		{Object}
 */
function storage() {

	const held = {};

	Object.defineProperties( held, {
		getItem : { value : function( key ) { return Object.prototype.hasOwnProperty.call( held, key ) ? held[key] : null } },
		setItem : { value : function( key, value ) { held[key] = String( value ) } },
		removeItem : { value : function( key ) { delete held[key] } },
	} );

	return held;
}

/**
 *	A page of the workbench with the palette wired: the panels design (with the tab fonts), routes, config and users (with the tab roles),
 *	one group of the rail folded away, an account, a bar in the view that is on screen, the website link, the chips and the log out
 *
 *	@return		{Object}
 */
function shell() {

	const structure = { design : [ [ 'design', 'design' ], [ 'design-fonts', 'fonts' ] ], routes : [], config : [], users : [ [ 'users', 'users' ], [ 'roles', 'roles' ] ] };
	const page = adminPage( structure, { screen : 'routes' } );
	const doc = page.doc;
	const ids = {};
	const clicks = [];
	const labels = { design : 'Design', routes : 'Routes', config : 'Configuration', users : 'Users' };
	const tabNames = { 'design' : 'General', 'design-fonts' : 'Fonts', 'users' : 'Accounts', 'roles' : 'Roles' };
	const links = {};
	const panes = {};
	const tabs = {};
	const taken = { local : 0, errors : [] };

	// A node that counts its clicks, by the name the suite gives it
	const clickable = function( node, name ) {
		node.addEventListener( 'click', function() { clicks.push( name ) } );
		return node;
	};
	const text = function( tag, value ) { return Object.assign( element( tag ), { textContent : value } ) };

	Object.keys( structure ).forEach( function( panel ) {

		const link = clickable( element('a'), 'rail:'+ panel );
		link.dataset.panel = panel;
		link.appendChild( Object.assign( text( 'span', labels[panel] ), { className : 'nino-admin-nav-label' } ) );
		links[panel] = link;

		const pane = element('div');
		pane.dataset.panel = panel;
		panes[panel] = pane;
		tabs[panel] = structure[panel].map( function( tab ) {
			const button = clickable( element('button'), 'tab:'+ tab[0] );
			button.dataset.tab = tab[0];
			// The label is the first thing of the button, a count behind it is no part of the name
			button.appendChild( dText( tabNames[tab[0]] ) );
			button.appendChild( text( 'span', '12' ) );
			return button;
		} );

		const rest = pane.querySelectorAll;
		pane.querySelectorAll = function( selector ) { return selector === ':scope > .admin-panel-head > .admin-panel-tabs > button[data-tab]' ? tabs[panel] : rest.call( pane, selector ) };
		ids['admin-content-'+ panel] = pane;
	} );

	function dText( value ) { return doc.createTextNode( value ) }

	// The account, the website, the chips, the log out
	const email = text( 'span', 'ada@example.com' );
	ids['admin-user-email'] = email;
	ids['admin-user-follow'] = clickable( element('a'), 'follow' );
	ids['admin-user-logout'] = clickable( element('button'), 'logout' );

	// The menu of the account is open, with the commands before the way out; the key of the entry is filled by the script
	const toggle = Object.assign( element('button'), { id : 'admin-nav-ui-toggle' } );
	const menu = Object.assign( element('div'), { id : 'admin-nav-ui-menu' } );
	const commands = clickable( element('button'), 'commands' );
	toggle.setAttribute( 'aria-expanded', 'true' );
	ids['admin-nav-ui-toggle'] = toggle;
	ids['admin-nav-ui-menu'] = menu;
	ids['admin-user-commands'] = commands;
	ids['admin-user-commands-key'] = element('kbd');
	menu.appendChild( commands );
	menu.appendChild( ids['admin-user-logout'] );

	const chips = [ 'light', 'dark', 'system' ].map( function( value ) {
		const chip = clickable( element('button'), 'chip:'+ value );
		chip.dataset.appearance = value;
		return chip;
	} );

	// A bar in the view on screen: one shown button, one locked, one with a locked state said by the attribute, one that is hidden, an icon button with a name
	const bar = element('div');
	bar.className = 'nino-admin-actionbar';
	const make = function( name, shown, state ) {
		const button = clickable( element('button'), 'bar:'+ name );
		button.textContent = name;
		button.hidden = shown === false;
		if( state === 'disabled' )
			button.disabled = true;
		if( state === 'aria' )
			button.setAttribute( 'aria-disabled', 'true' );
		bar.appendChild( button );
		return button;
	};
	make( 'Create thing', true );
	make( 'Locked thing', true, 'disabled' );
	make( 'Held thing', true, 'aria' );
	make( 'Hidden thing', false );
	const named = make( '', true );
	named.setAttribute( 'aria-label', 'Named thing' );
	panes.routes.appendChild( bar );

	const open = [];
	const stage = { onScreen : panes.routes, record : null, barShown : true };
	const baseAll = doc.querySelectorAll;
	const baseOne = doc.querySelector;
	const baseId = doc.getElementById;

	doc.getElementById = function( id ) { return id in ids ? ids[id] : baseId( id ) };
	doc.querySelector = function( selector ) {

		if( selector === '#admin-content-wrap > [data-panel]:not([hidden])' )
			return stage.onScreen;

		if( selector === 'dialog.nino-admin-record[open] .nino-admin-dialog-title' )
			return stage.record;

		return baseOne( selector );
	};
	doc.querySelectorAll = function( selector ) {

		if( selector === '#admin-nav-wrap a[data-panel]' )
			return Object.keys( links ).map( function( panel ) { return links[panel] } );

		if( selector === '#admin-appearance button[data-appearance]' )
			return chips;

		if( selector === 'dialog[open]' )
			return page.dialogs.filter( function( dialog ) { return dialog.open === true } ).concat( open );

		return baseAll( selector );
	};

	// The bar is a bar of the view while the view is on screen; one that is not shown is one of a hidden tab
	bar.getClientRects = function() { return stage.barShown === true ? [ {} ] : [] };

	const listeners = {};
	doc.addEventListener = function( type, fn ) { ( listeners[type] = listeners[type] ?? [] ).push( fn ) };

	const session = storage();
	page.box.sessionStorage = session;
	page.box.localStorage = { getItem : function() { taken.local++; return null }, setItem : function() { taken.local++ }, removeItem : function() { taken.local++ } };
	page.box.console = { error : function( thrown ) { taken.errors.push( thrown ) }, log : console.log };

	// The words the palette asks for, as the stand-in answers them: the key
	const asked = new Set();
	const getText = page.Nino.content.getText;
	page.Nino.content.getText = function( key ) { asked.add( key ); return getText( key ) };

	// The observers the palette makes: the function each was made with, and what it watches
	const observers = [];
	page.box.MutationObserver = function( fn ) {
		const held = { fn : fn, watched : [], live : true };
		observers.push( held );
		this.observe = function( target, options ) { held.watched.push( [ target, options ] ) };
		this.disconnect = function() { held.live = false };
	};

	page.admin.palette.init();

	return { observers, page, structure, links, panes, tabs, chips, bar, make, email, ids, toggle, menu, commands, clicks, open, stage, listeners, session, taken, asked, palette : page.admin.palette, router : page.router, ui : page.ui, box : page.box };
}

// A keydown as the palette gets it, and the number of times it was taken from the browser
function keydown( init ) {

	const state = { prevented : 0 };
	const event = Object.assign( { type : 'keydown', key : 'k', ctrlKey : true, metaKey : false, altKey : false, shiftKey : false, repeat : false, isComposing : false, keyCode : 75 }, init, { preventDefault : function() { state.prevented++ } } );

	return { event, state };
}

// The key to the listeners the page has on its document
function press( world, init ) {

	const sent = keydown( init );

	world.listeners.keydown.forEach( function( fn ) { fn( sent.event ) } );

	return sent.state.prevented;
}

// The key to the listeners of one element
function send( node, init ) {

	const sent = keydown( init );

	fire( node, 'keydown', sent.event );

	return sent.state.prevented;
}

// The one dialog of the palette that is open, its parts
function parts( world ) {

	const dialog = world.page.dialogs[world.page.dialogs.length - 1];
	const field = findAll( dialog, function( node ) { return node.attributes.role === 'combobox' } )[0];
	const list = findAll( dialog, function( node ) { return node.attributes.role === 'listbox' } )[0];

	return {
		dialog, field, list,
		groups : findAll( dialog, function( node ) { return node.attributes.role === 'group' } ),
		options : findAll( dialog, function( node ) { return node.attributes.role === 'option' } ),
		// The line at the end of the list; the group "Contents" has lines of its own, under its title
		empty : findAll( dialog, function( node ) { return node.className === 'nino-admin-palette-empty' && node.attributes.role === 'status' } )[0],
	};
}

// The words of the options in order, the one that is chosen starred
function words( world ) {
	return parts( world ).options.map( function( option ) { return ( option.attributes['aria-selected'] === 'true' ? '*' : '' )+ labelOf( option ) } );
}

// The text of an option from its children: the label, and the context behind a dot
function labelOf( option ) {

	const text = function( node ) { return node.children.length === 0 ? node.textContent : node.children.map( text ).join('') };

	return option.children.filter( function( child ) { return child.attributes['aria-hidden'] !== 'true' } ).map( text ).join(' | ');
}

// --- the filter -------------------------------------------------------------------------------------------------------

console.log( 'The filter' );
{
	const world = shell();
	const { match, fold, words: wordsOf } = world.palette;
	const at = function( text, query ) { const found = match( text, query ); return found === null ? null : JSON.stringify( found.ranges ) };

	check( 'a word is found without regard to case, umlauts and accents: "ubung" finds "Übungen", "KONF" finds "Konfiguration", "cafe" finds "Café"', at( 'Übungen', 'ubung' ) === '[[0,5]]' && at( 'Konfiguration', 'KONF' ) === '[[0,4]]' && at( 'Café', 'cafe' ) === '[[0,4]]' );
	check( '...and the other way: the query may carry the umlaut, the accent and the capital', at( 'Uebung Ubung', 'Übung' ) === '[[7,12]]' && at( 'cafe', 'CAFÉ' ) === '[[0,4]]' );
	check( 'the sharp s is ss on both sides, and the place found is the place in the original text', at( 'Straße', 'strasse' ) === '[[0,6]]' && at( 'Straße', 'ss' ) === '[[4,5]]' && at( 'Strasse', 'straße' ) === '[[0,7]]' );
	check( 'the places are those of the original: a letter that is two characters taken apart is one range, and so is a character of two code units', at( 'U\u0308bung', 'ubung' ) === '[[0,6]]' && at( '\uD83D\uDE00 Übung', 'ubung' ) === '[[3,8]]' );
	check( 'every word of the query must be in the text, in any order: a word that is missing is no match', at( 'Design \u00B7 Schriftarten', 'design schr' ) === '[[0,6],[9,13]]' && at( 'Design \u00B7 Schriftarten', 'schr design' ) === '[[0,6],[9,13]]' && at( 'Design \u00B7 Schriftarten', 'design xyz' ) === null );
	check( 'words that touch or cover each other are one range', at( 'Konfiguration', 'ko kon' ) === '[[0,3]]' && at( 'Konfiguration', 'konf figu' ) === '[[0,7]]' );
	check( 'a word is found at the start of a word of the text before it is found inside one: the place is the start of the word, and the match says that every word stands at one', at( 'Anfragen Art', 'art' ) === '[[9,12]]' && match( 'Anfragen Art', 'art' ).initial === true );
	check( '...a word found only inside another is a match that does not say so', at( 'Schriftarten', 'rift' ) === '[[3,7]]' && match( 'Schriftarten', 'rift' ).initial === false );
	check( '...and one word inside decides it for the whole query', match( 'Schriftarten Design', 'rift design' ).initial === false && match( 'Schriftarten Design', 'schr design' ).initial === true );
	check( 'a query without a word - empty, white space only - and a text without a word are no match', match( 'Design', '' ) === null && match( 'Design', '   \t ' ) === null && match( '', 'design' ) === null && match( undefined, 'design' ) === null && match( null, '' ) === null );
	check( 'what a person may type is a text and no pattern: a tag, brackets, a placeholder, a regular expression match what they spell and nothing else',
		at( 'a<b', '<' ) === '[[1,2]]' && at( 'x [[/key]] y', '[[' ) === '[[2,4]]' && at( 'x [[/key]] y', '[[/key]]' ) === '[[2,10]]' && at( 'abc', '.*' ) === null && at( 'a.*b', '.*' ) === '[[1,3]]' && at( 'abc', '(' ) === null && at( 'a(b', '(' ) === '[[1,2]]' && at( '<script>', '<script>' ) === '[[0,8]]' );
	check( 'a query of 300 characters is one word of 300 characters: found where the text has it, no match where it has less', at( 'a'.repeat( 300 ), 'a'.repeat( 300 ) ) === '[[0,300]]' && at( 'a'.repeat( 299 ), 'a'.repeat( 300 ) ) === null && at( 'aaa', 'a'.repeat( 300 ) ) === null );
	check( 'no more words are read than WORDS says: a text pasted into the field is cut, and the words that were cut ask nothing', wordsOf( 'a b c d e f g h i j k' ).length === world.palette.WORDS && match( 'a b c d e f g h', 'a b c d e f g h zzz' ) !== null );
	check( 'fold() says for each character it makes where it came from, and drops the marks that were put on', ( function() { const folded = fold( 'Üß' ); return folded.text === 'uss' && JSON.stringify( folded.from ) === '[0,1,1]' && JSON.stringify( folded.to ) === '[1,2,2]' } )() );
	check( '...whatever it is given: a number, nothing', fold( 42 ).text === '42' && fold( undefined ).text === '' && fold( null ).text === '' );
	check( 'fold() makes of every text of the table the shell\'s search folds with (tests/fixtures/admin/fold-cases.json, read by admin-shell-smoke.php as well): umlaut, sharp s, accent, a capital I with a dot, marks that are apart', foldCases.length > 8 && foldCases.every( function( entry ) { return fold( entry[0] ).text === entry[1] } ) );
	const asked = JSON.stringify( match( 'Design', 'des' ) );
	check( 'match() is pure: the same two strings, the same answer, and nothing in the page is touched', asked === JSON.stringify( match( 'Design', 'des' ) ) && asked !== 'null' && world.clicks.length === 0 && world.page.dialogs.length === 0 );

	// The marks are text nodes and <mark> elements made by splitting the text
	const marked = function( text, query ) {
		const parent = element('span');
		world.palette._fill( parent, text, match( text, query ).ranges );
		return parent;
	};
	const shape = function( parent ) { return parent.children.map( function( node ) { return node.tagName === 'MARK' ? '['+ node.children.map( function( inner ) { return inner.textContent } ).join('') +']' : node.textContent } ).join('') };
	const before = markupWrites.length;
	const split = marked( 'Konfiguration', 'konf' );

	check( 'a mark is built by splitting the text into text nodes and <mark> elements: the children of the line are the mark and the rest, each a node of its own', split.children.length === 2 && split.children[0].tagName === 'MARK' && split.children[1].tagName === '#TEXT' && split.children[1].textContent === 'iguration' );
	check( '...the mark holds a text node, not a text field: what is marked is a child of the mark', split.children[0].children.length === 1 && split.children[0].children[0].tagName === '#TEXT' && split.children[0].children[0].textContent === 'Konf' );
	check( '...a text with several places is cut in as many pieces, in order, and the text between them is kept whole', shape( marked( 'Design \u00B7 Schriftarten', 'schr design' ) ) === '[Design] \u00B7 [Schr]iftarten' );
	check( '...a text that is nothing but the mark has no rest, and a text without a mark is one node', shape( marked( 'Art', 'art' ) ) === '[Art]' && ( function() { const plain = element('span'); world.palette._fill( plain, 'Design', [] ); return plain.children.length === 1 && plain.children[0].tagName === '#TEXT' } )() );
	check( '...what looks like markup stays text in its node, and nothing is written as markup', shape( marked( '<img src=x onerror=y> <b>', '<b>' ) ) === '<img src=x onerror=y> [<b>]' && markupWrites.length === before );
}

// --- the groups and the sources ---------------------------------------------------------------------------------------

console.log( 'Sources' );
{
	const world = shell();
	const { palette } = world;
	const named = function( groups ) { return groups.map( function( group ) { return group.name } ).join() };

	check( 'the shell offers three sources, in this order: the addresses visited, the actions, the areas - the group "Contents" is none of them, it belongs to the dialog', palette._sources.map( function( source ) { return source.name } ).join() === 'recent,actions,areas' );
	check( 'the label of a group is asked when the palette is drawn, where it is a function: the words are not known when the script loads', palette._collect( 'a' ).every( function( group ) { return /^\/_admin\/palette\/group\//.test( group.label ) === true } ) && palette._collect( 'a' ).length === 2 );

	// A source of a panel: the group stands behind the shell's, and takes nothing of theirs
	const asked = [];
	const run = function() {};
	palette.source( 'probe', 'Probe group', function( query ) {
		asked.push( query );
		return [ { label : 'Probe alpha', context : 'Quiet', run : run }, { label : 'Probe beta', run : run }, { label : '', run : run }, { label : 'No run' }, null, 'text', { label : 'No function', run : 'x' }, { label : 7, run : run } ];
	} );
	let groups = palette._collect( '  probe  ' );

	check( 'a source is a group: a name, a label and a function that answers { label, context, run }', named( groups ) === 'probe' && groups[0].label === 'Probe group' );
	check( '...it stands after the groups of the shell, in the order the sources were made', palette._sources.map( function( source ) { return source.name } ).join() === 'recent,actions,areas,probe' );
	check( '...the function is asked with the query, trimmed', asked.join('|') === 'probe' );
	check( '...an entry that has no text for a label, no function to run, or is not an object, is left out, and one without a context has none', groups[0].entries.map( function( entry ) { return entry.label+ '/'+ entry.context } ).join() === 'Probe alpha/Quiet,Probe beta/' );
	check( '...the palette itself leaves out what does not hold every word of the query, in the label or in the context', named( palette._collect( 'quiet' ) ) === 'probe' && palette._collect( 'quiet' )[0].entries.length === 1 && palette._collect( 'quiet probe' )[0].entries.length === 1 && palette._collect( 'nothing' ).length === 0 );
	check( '...where the words stand is said for the label and for the context apart', JSON.stringify( palette._collect( 'alp qui' )[0].entries[0].ranges ) === '[[[6,9]],[[0,3]]]' );
	check( '...a source offered under the name of one that is there replaces it, and keeps its place', ( function() { palette.source( 'probe', 'Second', function() { return [ { label : 'Second thing', run : run } ] } ); const second = palette._collect( '' ); return palette._sources.length === 4 && second[second.length - 1].label === 'Second' && second[second.length - 1].entries[0].label === 'Second thing' } )() );
	check( '...and one without a name, a label or a function is refused', [ [ '', 'x', run ], [ 'x', 1, run ], [ 'x', 'x', 'run' ], [ undefined, 'x', run ] ].every( function( args ) { try { palette.source.apply( palette, args ); return false } catch( thrown ) { return thrown.name === 'TypeError' } } ) && palette._sources.length === 4 );

	palette.source( 'probe', 'Probe group', function() { return [ { label : 'Beta Alpha', run : run }, { label : 'Gamma alpha', run : run }, { label : 'Palpha', run : run }, { label : 'Alpha Delta', run : run } ] } );
	check( 'an entry that has the words at the start of a word stands before one that has them inside another, the order of the source kept among equals', palette._collect( 'alpha' ).find( function( group ) { return group.name === 'probe' } ).entries.map( function( entry ) { return entry.label } ).join() === 'Beta Alpha,Gamma alpha,Alpha Delta,Palpha' );
	check( '...and a query with no word keeps the order of the source, and every entry', palette._collect( '' ).find( function( group ) { return group.name === 'probe' } ).entries.map( function( entry ) { return entry.label } ).join() === 'Beta Alpha,Gamma alpha,Palpha,Alpha Delta' );

	// A source that fails does not take the others with it
	palette.source( 'broken', 'Broken', function() { throw new Error( 'a panel failed' ) } );
	groups = palette._collect( '' );
	check( 'a source that throws is left out and told to the console, and the groups of the others stand', named( groups ).indexOf( 'broken' ) === -1 && named( groups ).indexOf( 'probe' ) !== -1 && world.taken.errors.length === 1 && world.taken.errors[0].message === 'a panel failed' );
	check( '...a source that answers no list is an empty group, and an empty group is not drawn', ( function() { palette.source( 'broken', 'Broken', function() { return 'x' } ); palette.source( 'none', 'None', function() { return [] } ); return named( palette._collect( '' ) ).indexOf( 'none' ) === -1 && named( palette._collect( '' ) ).indexOf( 'broken' ) === -1 } )() );
}

// --- the shell's own groups -------------------------------------------------------------------------------------------

console.log( 'Areas, actions, the addresses visited' );
{
	const world = shell();
	const { palette, clicks } = world;
	const entries = function( name, query ) { const group = palette._collect( query ).find( function( one ) { return one.name === name } ); return group === undefined ? [] : group.entries };
	const labels = function( name, query ) { return entries( name, query ).map( function( entry ) { return entry.label+ ( entry.context === '' ? '' : ' / '+ entry.context ) } ).join(); };

	// Areas: every panel of the rail and its tabs, for a search only
	check( 'the areas are not listed for an empty query, nor for white space: a search finds them', entries( 'areas', '' ).length === 0 && entries( 'areas', '   ' ).length === 0 );
	check( 'every panel of the rail is an area, and so is every tab of a panel behind its name - the first tab, which is the panel itself, is not listed twice', palette._areaEntries( 'x' ).map( function( entry ) { return entry.label } ).join() === 'Design,Design \u00B7 Fonts,Routes,Configuration,Users,Users \u00B7 Roles' );
	check( '...the name of a tab is the first thing of its button: a count behind it is no part of it', labels( 'areas', 'roles' ) === 'Users \u00B7 Roles' && labels( 'areas', '12' ) === '' );
	check( '...the words of the panel and of the tab are one label, so that a search for both finds it', labels( 'areas', 'design fonts' ) === 'Design \u00B7 Fonts' && labels( 'areas', 'fonts' ) === 'Design \u00B7 Fonts' );
	check( '...a group of the rail that is folded away, and the select of a phone, hide the link and not the area: the link is read from the page, not from the screen', ( function() { world.links.config.hidden = true; return labels( 'areas', 'config' ) === 'Configuration' } )() );

	entries( 'areas', 'config' )[0].run();
	check( 'a panel is opened by the click of its link in the rail: the shell then asks about unsaved input, and takes the panel to its own tab', clicks.join() === 'rail:config' );
	entries( 'areas', 'fonts' )[0].run();
	check( 'a tab is opened by the router, as an address: the location is the one href() writes, and the browser\'s change of it is what the shell answers', world.box.location.hash === world.router.href( 'design-fonts', [] ) && world.box.location.hash === '#design/fonts' && clicks.join() === 'rail:config' );

	// Actions: the bar of the view, then the shell
	const view = 'Routes';
	world.box.location.hash = '#routes';
	check( 'the actions of the view are the buttons of its bar that are shown and not locked, named by their words or by their name, and the view they are of stands behind them', labels( 'actions', '' ).split(',').slice( 0, 2 ).join() === 'Create thing / '+ view+ ',Named thing / '+ view );
	check( '...a button that is disabled, one whose state says so (aria-disabled) and one that is hidden are not offered', labels( 'actions', '' ).indexOf( 'Locked' ) === -1 && labels( 'actions', '' ).indexOf( 'Held' ) === -1 && labels( 'actions', '' ).indexOf( 'Hidden' ) === -1 );
	check( '...a bar that is not shown (the bar of a tab that is hidden) offers nothing', ( function() { world.stage.barShown = false; const none = labels( 'actions', '' ).indexOf( 'Create thing' ) === -1; world.stage.barShown = true; return none } )() );
	check( '...a view with no bar offers only the actions of the shell', ( function() { world.stage.onScreen = world.panes.config; const only = entries( 'actions', '' ).every( function( entry ) { return entry.context === '' || entry.context === '/_admin/user/appearance' } ); world.stage.onScreen = world.panes.routes; return only } )() );
	entries( 'actions', '' )[0].run();
	check( 'an action is the click of its button: what the button does, with its question, its locked state and its state of working', clicks.slice( -1 ).join() === 'bar:Create thing' );
	check( '...the name of the view is a word of the search', labels( 'actions', 'routes create' ) === 'Create thing / '+ view && labels( 'actions', 'create routes' ) === 'Create thing / '+ view );

	const shellActions = entries( 'actions', '' ).slice( 2 );
	check( 'the shell offers the website, the three appearances and the log out - with the words of the rail, the appearances behind the word of the group', shellActions.map( function( entry ) { return entry.label+ '|'+ entry.context } ).join() === '/_admin/follow/label/view|,/_admin/user/appearance/light|/_admin/user/appearance,/_admin/user/appearance/dark|/_admin/user/appearance,/_admin/user/appearance/system|/_admin/user/appearance,/_admin/user/logout|' );
	clicks.length = 0;
	shellActions.forEach( function( entry ) { entry.run() } );
	check( '...each is the click of the element of the page that does it, so that the log out asks what it asks and an appearance is chosen as the chip chooses it', clicks.join() === 'follow,chip:light,chip:dark,chip:system,logout' );
	check( '...an element the page does not have is not offered', ( function() { delete world.ids['admin-user-logout']; delete world.ids['admin-user-follow']; const kept = entries( 'actions', '' ).length; world.ids['admin-user-follow'] = element('a'); world.ids['admin-user-logout'] = element('button'); return kept === 2 + 3 } )() );

	// The addresses visited
	const key = 'nino-admin-recent:ada@example.com';
	const visit = function( hash ) { world.box.location.hash = hash; palette.visit() };
	const stored = function() { return JSON.parse( world.session[key] ) };

	world.box.location.hash = '#routes';
	palette.visit();
	check( 'an address visited is kept for the session under a key that holds the account: in the sessionStorage and never in the localStorage', Object.keys( world.session ).join() === key && world.taken.local === 0 );
	check( '...with the screen it is, its parts as the router reads them - a word stays a word - and its name', ( function() { visit( '#users/roles/%2Fa%20b/@new' ); const head = stored()[0]; return head.hash === '#users/roles/%2Fa%20b/@new' && head.screen === 'roles' && JSON.stringify( head.parts ) === '["/a b",{"word":"@new"}]' && head.name === 'Users \u00B7 Roles' && head.context === '' } )() );
	check( '...the name of a screen is its panel and its tab, as the title of the document says it: the panel alone for its own screen', ( function() { visit( '#design' ); return stored()[0].name === 'Design' && ( visit( '#design/fonts' ), stored()[0].name === 'Design \u00B7 Fonts' ) } )() );
	check( '...an address that names no screen the page has is not kept, and neither is one with a tab the panel has not', ( function() { const before = world.session[key]; visit( '#nopanel' ); visit( '' ); visit( '#design/nope' ); return world.session[key] === before } )() );
	check( '...and none is kept where the page has no account to key it by', ( function() { const was = world.email.textContent; world.email.textContent = ''; const before = JSON.stringify( world.session ); visit( '#config' ); world.email.textContent = was; return JSON.stringify( world.session ) === before } )() );

	// Boundary and duplicates
	for( let at = 0; at < 12; at++ )
		visit( '#routes/routes/'+ at );
	check( 'no more addresses are kept than are shown and the one that is open: eight and one', stored().length === palette.RECENT + 1 && palette.RECENT === 8 );
	check( '...the newest first', stored()[0].hash === '#routes/routes/11' && stored()[8].hash === '#routes/routes/3' );
	check( '...the list shows eight, without the one that is open', labels( 'recent', '' ).split(',').length === 8 && entries( 'recent', '' ).every( function( entry ) { return entry.label !== '' } ) && entries( 'recent', '' )[0].label === 'Routes' && ( function() { return palette._recentEntries().length === 8 } )() );
	check( '...an address visited a second time moves to the top and stands once', ( function() { visit( '#routes/routes/5' ); visit( '#routes/routes/9' ); visit( '#routes/routes/5' ); const hashes = stored().map( function( item ) { return item.hash } ); return hashes[0] === '#routes/routes/5' && hashes[1] === '#routes/routes/9' && hashes.filter( function( hash ) { return hash === '#routes/routes/5' } ).length === 1 && hashes.length === 9 } )() );
	check( '...a list of nine addresses that does not hold the open one shows eight', ( function() {
		const nine = [];
		for( let at = 0; at < 9; at++ )
			nine.push( { hash : '#routes/routes/n'+ at, screen : 'routes', parts : [ 'n'+ at ], name : 'Routes', context : '' } );
		const was = world.session[key];
		world.session[key] = JSON.stringify( nine );
		world.box.location.hash = '#config';
		const shown = palette._recentEntries().length;
		world.session[key] = was;
		world.box.location.hash = '#routes/routes/5';
		return shown === 8;
	} )() );
	check( '...the same address twice in a row writes nothing new', ( function() { const before = world.session[key]; visit( '#routes/routes/5' ); return world.session[key] === before } )() );
	check( '...the address that is open is not in the list, and the one before it is', ( function() { const shown = palette._recentEntries(); return world.box.location.hash === '#routes/routes/5' && shown.length === 8 && shown[0].label === 'Routes' && stored().length === 9 } )() );

	// A record: its title when the address is written, and when the record has opened
	visit( '#routes/routes/%2Fhome' );
	check( 'the name of an address is the title of the screen, until the record that the address opens has a title: then it is the title of the record and the screen is the context', ( function() { const head = stored()[0]; return head.name === 'Routes' && head.context === '' && ( palette._rename( 'Startseite' ), stored()[0].name === 'Startseite' && stored()[0].context === 'Routes' ) } )() );
	// The record opens a moment after its address: the observer of the page wrap sees the dialog, the observer of its title sees a new title
	check( '...the record that opens by itself names its address by its title: the palette watches the page wrap for it, and the title of the record for a new one', ( function() {
		visit( '#routes/routes/%2Fabout' );
		const none = { fn : function() {}, watched : [], live : true };
		const outer = world.observers[0] ?? none;
		world.stage.record = Object.assign( element('h2'), { textContent : 'Ueber uns' } );
		outer.fn();
		const named = stored()[0].name === 'Ueber uns' && stored()[0].context === 'Routes';
		const inner = world.observers[1] ?? none;
		world.stage.record.textContent = 'Ueber uns neu';
		inner.fn();
		const renamed = stored()[0].name === 'Ueber uns neu';
		world.stage.record = null;
		outer.fn();
		return outer.watched.length === 1 && outer.watched[0][1].childList === true && inner.watched.length === 1 && named && renamed && inner.live === false;
	} )() );
	check( '...a record that is open when the address is written names it at once', ( function() { world.stage.record = Object.assign( element('h2'), { textContent : 'Kontakt' } ); visit( '#routes/routes/%2Fcontact' ); world.stage.record = null; const head = stored()[0]; return head.name === 'Kontakt' && head.context === 'Routes' } )() );
	check( '...the title is text: kept as the characters it is, cut at a length, and shown as a text node - never as markup', ( function() {
		const title = '<img src=x onerror=alert(1)>'+ 'x'.repeat( 300 );
		world.stage.record = Object.assign( element('h2'), { textContent : title } );
		visit( '#routes/routes/%2Fevil' );
		world.stage.record = null;
		return stored()[0].name === title.slice( 0, 200 ) && stored()[0].name.indexOf( '<img' ) === 0;
	} )() );
	check( '...a title that is empty names nothing, and a title for another address renames nothing', ( function() { visit( '#routes/routes/%2Fhome' ); const before = world.session[key]; palette._rename( '  ' ); world.box.location.hash = '#routes'; palette._rename( 'Other' ); return world.session[key] === before } )() );

	// What the storage holds that is not of this form
	check( 'a list that is not JSON, not a list, or a list of things of another shape is no list: no address, and no error', [ '{', '"x"', '{"a":1}', '[1,"a",null]', '[{"hash":1}]', '[{"hash":"#a","screen":"a","name":"A","context":"","parts":[1]}]' ].every( function( held ) { world.session[key] = held; return palette._recent().length === 0 } ) );
	world.session[key] = '[{"hash":"#a","screen":"a","name":"A","context":"","parts":["x",{"word":"@y"}]},{"hash":"#b"}]';
	check( '...one entry of the right form among others is kept', palette._recent().length === 1 && palette._recent()[0].name === 'A' );

	// Open an address of the list
	visit( '#design' );
	world.session[key] = JSON.stringify( [ { hash : '#users/roles/%2Fa%20b/@new', screen : 'roles', parts : [ '/a b', { word : '@new' } ], name : 'Users \u00B7 Roles', context : '' } ] );
	palette._recentEntries()[0].run();
	check( 'an address of the list is opened by the router with the screen and the parts it was kept with: the address is written by the router, never put together from the name', world.box.location.hash === '#users/roles/%2Fa%20b/@new' );

	// One account's list is not another's
	check( 'a sign-in of another account in the same tab finds none of it: the key holds the account', ( function() {
		world.session[key] = JSON.stringify( [ { hash : '#config', screen : 'config', parts : [], name : 'Configuration', context : '' } ] );
		world.box.location.hash = '#routes';
		const mine = palette._recentEntries().length;
		world.email.textContent = 'grace@example.com';
		const theirs = palette._recentEntries().length;
		palette.visit();
		const keys = Object.keys( world.session ).sort().join();
		world.email.textContent = 'ada@example.com';
		return mine === 1 && theirs === 0 && keys === key+ ',nino-admin-recent:grace@example.com' && palette._recentEntries().length === 1;
	} )() );
	check( 'forget() takes the lists of every account away, and nothing else of the storage', ( function() { world.session['nino-admin-list-views'] = 'cards'; palette.forget(); return Object.keys( world.session ).join() === 'nino-admin-list-views' && palette._recent().length === 0 } )() );
	check( '...and where the storage cannot be used the list lives in the page, and forget() ends it', ( function() {
		world.box.sessionStorage = undefined;
		world.box.location.hash = '#design';
		palette.visit();
		world.box.location.hash = '#routes';
		palette.visit();
		const kept = palette._memory[key] !== undefined && palette._memory[key].length === 2;
		palette.forget();
		world.box.sessionStorage = world.session;
		return kept === true && JSON.stringify( palette._memory ) === '{}';
	} )() );

	// A panel that writes its own level over the shell's address does not make a second visit
	check( 'an address a panel writes over the entry the browser is on takes the place of the newest address, and one that adds an entry is another', ( function() {
		world.session[key] = '[]';
		world.box.location.hash = '#routes';
		palette.visit();
		world.router._write( false, '#routes/routes/looks' );
		const replaced = stored().map( function( item ) { return item.hash } ).join();
		world.router._write( true, '#config' );
		return replaced === '#routes/routes/looks' && stored().map( function( item ) { return item.hash } ).join() === '#config,#routes/routes/looks';
	} )() );

	check( 'a record that has its title stays in the list when the address is written over it: closed (the list address replaces its entry) or stepped from (the next record replaces it)', ( function() {
		world.session[key] = '[]';
		world.box.location.hash = '#routes/routes/%2Fa';
		palette.visit();
		palette._rename( 'Alpha' );
		world.router._write( false, '#routes' );
		const closed = stored().map( function( item ) { return item.name } ).join();
		world.session[key] = '[]';
		world.box.location.hash = '#routes/routes/%2Fa';
		palette.visit();
		palette._rename( 'Alpha' );
		world.stage.record = Object.assign( element('h2'), { textContent : 'Beta' } );
		world.router._write( false, '#routes/routes/%2Fb' );
		world.stage.record = null;
		return closed === 'Routes,Alpha' && stored().map( function( item ) { return item.name } ).join() === 'Beta,Alpha';
	} )() );

	// The shell writes an address: that is a visit
	world.session[key] = '[]';
	world.page.show( 'design-fonts' );
	world.router._write( true, '#design/fonts' );
	check( 'the shell\'s own write of an address is a visit', stored().length === 1 && stored()[0].hash === '#design/fonts' && stored()[0].name === 'Design \u00B7 Fonts' );
}

// --- the dialog -------------------------------------------------------------------------------------------------------

console.log( 'The dialog' );
{
	const world = shell();
	const { palette, ui, clicks } = world;
	const doc = world.page.doc;

	// Three addresses visited: the open one is the last
	[ '#design/fonts', '#config', '#routes' ].forEach( function( hash ) { world.box.location.hash = hash; palette.visit() } );

	const opener = element('button');
	opener.focus();

	const ran = [];
	palette.source( 'probe', 'Probe', function( query ) {
		return query.toLowerCase().indexOf( 'probe' ) === -1 ? [] : [ { label : 'Probe it', context : '', run : function() {
			ran.push( { closed : parts( world ).dialog.open === false, handle : palette._handle, choice : ui._choiceOpen, focus : doc.activeElement === opener } );
		} } ];
	} );

	check( 'open() opens the dialog of the blocks - modal, one at a time: a second call is refused and draws no second dialog', palette.open() === true && palette.open() === false && world.page.dialogs.filter( function( dialog ) { return dialog.open === true } ).length === 1 && ui._choiceOpen === true && palette._handle !== null && parts( world ).dialog.open === true && parts( world ).dialog.modal === true );

	let shown = parts( world );
	const heading = findAll( shown.dialog, function( node ) { return node.tagName === 'H2' } )[0];

	check( 'the dialog is titled, and the dialog is named by the title', heading !== undefined && heading.textContent === '/_admin/palette/title' && shown.dialog.attributes['aria-labelledby'] === heading.id && heading.id !== '' );
	check( 'there is no row of buttons: the dialog is left by Escape, by the key, by a press behind it', findAll( shown.dialog, function( node ) { return node.tagName === 'BUTTON' } ).length === 0 );
	check( 'the focus is in the field, the field takes the keys and stays the focus', doc.activeElement === shown.field && shown.field.tagName === 'INPUT' );

	// The combobox and the listbox: the connections
	const ids = shown.options.map( function( option ) { return option.id } );
	const named = function( group ) { const label = findAll( shown.dialog, function( node ) { return node.id === group.attributes['aria-labelledby'] } )[0]; return label === undefined ? null : label.textContent };

	check( 'the field is a combobox that says it has a list: it controls the listbox, it says that the list is shown, and it completes by a list', shown.field.attributes.role === 'combobox' && shown.field.attributes['aria-controls'] === shown.list.id && shown.list.id !== '' && shown.field.attributes['aria-expanded'] === 'true' && shown.field.attributes['aria-autocomplete'] === 'list' );
	check( '...it has a name of its own, which is not the placeholder alone, and the list has one', shown.field.attributes['aria-label'] === '/_admin/palette/search' && shown.field.placeholder === '/_admin/palette/search' && shown.list.attributes['aria-label'] === '/_admin/palette/title' );
	check( '...the options of a list are options with an id each, and the ids are not the same twice', shown.options.length === 9 && ids.every( function( id ) { return id !== '' } ) && new Set( ids ).size === ids.length );
	check( '...exactly one option is selected, and it is the one the field names as the active descendant', shown.options.filter( function( option ) { return option.attributes['aria-selected'] === 'true' } ).length === 1 && shown.field.attributes['aria-activedescendant'] === ids[0] && shown.options[0].attributes['aria-selected'] === 'true' );
	check( '...the groups are groups named by their own heading, and the options stand in them', shown.groups.length === 2 && named( shown.groups[0] ) === '/_admin/palette/group/recent' && named( shown.groups[1] ) === '/_admin/palette/group/actions' && shown.groups.every( function( group ) { return group.children.filter( function( child ) { return child.attributes.role === 'option' } ).length === group.children.length - 1 } ) );
	check( '...an empty query shows the addresses visited and the actions, and no areas: the open address is not among the first', words( world ).slice( 0, 2 ).join() === '*Configuration,Design \u00B7 Fonts' && words( world )[2].indexOf( 'Create thing' ) === 0 );

	// Typing filters every group, and the mark is in the label
	const type = function( value ) { shown.field.value = value; fire( shown.field, 'input' ); shown = parts( world ) };
	type( 'conf' );
	check( 'typing filters every group at once: the first option is the active one, a group with nothing left is gone, and the areas are there for a search - the group "Contents" stands before them, waiting for the server', words( world ).join() === '*Configuration,Configuration' && shown.groups.length === 3 && named( shown.groups[0] ) === '/_admin/palette/group/contents' && named( shown.groups[2] ) === '/_admin/palette/group/areas' && shown.field.attributes['aria-activedescendant'] === shown.options[0].id );
	check( '...what was found is marked in the label by a <mark> that holds a text node, the rest is a text node', shown.options[0].children[0].children[0].tagName === 'MARK' && shown.options[0].children[0].children[0].children[0].textContent === 'Conf' && shown.options[0].children[0].children[1].textContent === 'iguration' );
	type( 'routes create' );
	check( 'the context is a word of the search, and is marked in its own text', words( world ).join() === '*Create thing | Routes' && shown.options[0].children.length === 3 && shown.options[0].children[1].attributes['aria-hidden'] === 'true' && shown.options[0].children[2].children[0].tagName === 'MARK' );
	type( '<b' );
	check( 'a query nothing has is a sentence in a line that says it - the field says that no list is shown and names no option - and the line is gone with the next hit', words( world ).length === 0 && shown.empty.hidden === false && shown.empty.attributes.role === 'status' && shown.empty.textContent === '/_admin/palette/nomatch' && shown.field.attributes['aria-expanded'] === 'false' && shown.field.attributes['aria-activedescendant'] === undefined );
	check( '...Enter and the arrows on a list that is empty take the key and do nothing', send( shown.field, { key : 'Enter', ctrlKey : false } ) === 1 && send( shown.field, { key : 'ArrowDown', ctrlKey : false } ) === 1 && send( shown.field, { key : 'ArrowUp', ctrlKey : false } ) === 1 && ran.length === 0 && clicks.length === 0 && palette._handle !== null );
	type( '' );
	check( '...and the empty query brings the list back', shown.empty.hidden === true && shown.options.length === 9 && shown.field.attributes['aria-expanded'] === 'true' );
	check( 'nothing the person typed is written as markup', markupWrites.length === 0 );

	// The arrows, over the groups and round the ends
	const arrow = function( key ) { return send( shown.field, { key : key, ctrlKey : false } ) };
	const active = function() { return shown.options.findIndex( function( option ) { return option.attributes['aria-selected'] === 'true' } ) };
	const described = function() { return shown.options.findIndex( function( option ) { return option.id === shown.field.attributes['aria-activedescendant'] } ) };

	check( 'the arrow keys walk the options, over the groups: Down from the last of the first group is the first of the next - and are taken from the field, which would move its caret', arrow( 'ArrowDown' ) === 1 && active() === 1 && arrow( 'ArrowDown' ) === 1 && active() === 2 && shown.groups[1].children.indexOf( shown.options[2] ) === 1 );
	check( '...the field names the option that is selected, always', described() === active() );
	check( '...Up from the first is the last, Down from the last is the first', ( function() { arrow( 'ArrowUp' ); arrow( 'ArrowUp' ); arrow( 'ArrowUp' ); const last = active() === 8 && described() === 8; arrow( 'ArrowDown' ); return last && active() === 0 && described() === 0 } )() );
	check( '...Home, End and a letter are the field\'s: the palette does not take them', send( shown.field, { key : 'Home', ctrlKey : false } ) === 0 && send( shown.field, { key : 'End', ctrlKey : false } ) === 0 && send( shown.field, { key : 'a', ctrlKey : false } ) === 0 && send( shown.field, { key : 'ArrowLeft', ctrlKey : false } ) === 0 && active() === 0 );
	check( '...an arrow in a composition is the IME\'s', send( shown.field, { key : 'ArrowDown', ctrlKey : false, isComposing : true } ) === 0 && send( shown.field, { key : 'ArrowDown', ctrlKey : false, keyCode : 229 } ) === 0 && active() === 0 );
	check( 'the pointer chooses the option it moves over, and a press on an option does not take the focus from the field', ( function() { const moved = send( shown.options[3], { key : 'x' } ); fire( shown.options[3], 'mousemove' ); const chosen = active() === 3; const down = { prevented : 0, preventDefault : function() { this.prevented++ } }; ( shown.options[3].listeners.mousedown ?? [] ).forEach( function( fn ) { fn( down ) } ); fire( shown.options[0], 'mousemove' ); return moved === 0 && chosen && down.prevented === 1 && active() === 0 && doc.activeElement === shown.field } )() );

	// Answers: Escape
	const before = ran.length;
	shown.dialog.close();
	check( 'Escape closes the palette and gives the focus back to what had it, and nothing is run', palette._handle === null && ui._choiceOpen === false && doc.activeElement === opener && ran.length === before && clicks.length === 0 );

	// A press on the surface behind the dialog: no key needs to be at hand to leave it (a phone has no Escape)
	palette.open();
	shown = parts( world );
	fire( shown.dialog, 'pointerdown' );
	fire( shown.dialog, 'pointerup' );
	check( 'a press that starts and ends on the surface behind the palette closes it, and runs nothing', palette._handle === null && ui._choiceOpen === false && doc.activeElement === opener && ran.length === before && clicks.length === 0 );
	palette.open();
	shown = parts( world );
	fire( shown.options[0], 'pointerdown' );
	fire( shown.options[0], 'pointerup' );
	check( '...and a press inside it does not', palette._handle !== null );
	shown.dialog.close();

	// Enter: the entry is run once the dialog is closed and the focus is back
	palette.open();
	shown = parts( world );
	type( 'probe' );
	ui._enterDown = true;
	check( 'Enter takes the key', send( shown.field, { key : 'Enter', ctrlKey : false } ) === 1 );
	check( '...and runs the entry of the active option after the palette is gone and the focus is back where it was', ran.length === 1 && ran[0].closed === true && ran[0].handle === null && ran[0].choice === false && ran[0].focus === true && palette._handle === null );
	check( '...a held Enter went down for the field: its repeats are fenced off, so that the control that gets the focus back does not do it twice', ui._enterFenced === true );
	ui._enterDown = false;
	ui._enterFenced = false;

	palette.open();
	shown = parts( world );
	type( 'probe' );
	check( 'a repeat of Enter is taken and answers nothing', send( shown.field, { key : 'Enter', ctrlKey : false, repeat : true } ) === 1 && ran.length === 1 && palette._handle !== null );
	check( '...an Enter that ends a composition is the IME\'s, one with Ctrl, Cmd or Alt is no answer', send( shown.field, { key : 'Enter', ctrlKey : false, isComposing : true } ) === 0 && send( shown.field, { key : 'Enter', ctrlKey : false, keyCode : 229 } ) === 0 && send( shown.field, { key : 'Enter', ctrlKey : true } ) === 0 && send( shown.field, { key : 'Enter', ctrlKey : false, metaKey : true } ) === 0 && send( shown.field, { key : 'Enter', ctrlKey : false, altKey : true } ) === 0 && ran.length === 1 && palette._handle !== null );
	check( '...the next press answers once, and a second press of the same Enter (the dialog is gone) answers nothing more', ( function() { send( shown.field, { key : 'Enter', ctrlKey : false } ); send( shown.field, { key : 'Enter', ctrlKey : false } ); return ran.length === 2 } )() );

	// A press on an option
	palette.open();
	shown = parts( world );
	type( 'create' );
	fire( shown.options[0], 'click' );
	check( 'a press on an option runs it after the palette is closed, once', clicks.join() === 'bar:Create thing' && palette._handle === null && ui._choiceOpen === false );
	fire( shown.options[0], 'click' );
	check( '...and a second press on what has gone runs nothing more', clicks.length === 1 );

	// Every word of the dialog is a word of both languages: the words of the group "Contents" are asked by a search that is answered with a hit that has more
	const found = [ { screen : 'routes', label : 'Routes', hits : [ { label : 'x', hint : '', tab : 'routes', parts : [], locale : '' } ], more : true }, null ];
	world.ui.api.call = function( action, payload, callback ) { callback( 200, { groups : found.splice( 0, 1 ).filter( function( one ) { return one !== null } ) } ) };
	[ 'abc', 'abd' ].forEach( function( query ) {
		palette.open();
		shown = parts( world );
		shown.field.value = query;
		fire( shown.field, 'input' );
		world.page.runTimers();
		shown.dialog.close();
	} );
	palette.open();
	shown = parts( world );
	palette._collect( 'a' );
	shown.dialog.close();
	const all = Object.keys( de ).filter( function( key ) { return key.indexOf( '/_admin/palette/' ) === 0 } );
	check( 'the palette asks for every word of its own, in the keys of the text files: each in both languages, with a text of its own in each, and no word of the text files that it does not ask for', all.length === 10 && all.every( function( key ) { return world.asked.has( key ) && typeof en[key] === 'string' && en[key] !== '' && de[key] !== '' && de[key] !== en[key] } ) && Array.from( world.asked ).filter( function( key ) { return key.indexOf( '/_admin/palette/' ) === 0 } ).every( function( key ) { return all.indexOf( key ) !== -1 } ) );
	check( 'the words of the shell the palette uses - the website, the appearances, the log out - are words of both languages', [ '/_admin/follow/label/view', '/_admin/user/appearance', '/_admin/user/appearance/light', '/_admin/user/appearance/dark', '/_admin/user/appearance/system', '/_admin/user/logout', '/_admin/common/label/close' ].every( function( key ) { return world.asked.has( key ) && de[key] !== undefined && de[key] !== '' && en[key] !== undefined && en[key] !== '' } ) );
}

// --- the group "Contents" ---------------------------------------------------------------------------------------------

console.log( 'The group "Contents"' );
{
	const world = shell();
	const { palette, ui } = world;
	const Nino = world.page.Nino;

	// The words as the text files have them, so that the lines of the group are read from there; the work language the page is in
	const wordsOf = Nino.content.getText;
	Nino.content.getText = function( key ) { const base = wordsOf( key ); return de[key] ?? base };
	world.page.admin.workLocale.current = 'en_US';

	// The requests: held, and answered by the suite in the order it wants
	const calls = [];
	ui.api.call = function( action, payload, callback ) { calls.push( { action, payload, callback } ) };

	// The router: what the palette opens is the screen and the parts it was given
	const opened = [];
	world.router.open = function( screen, given ) { opened.push( { screen, parts : given } ) };

	const hit = function( label, hint, tab, partsOf, locale ) { return { label, hint, tab : tab ?? 'routes', parts : partsOf ?? [ label ], locale : locale ?? '' } };
	const group = function( screen, label, hits, more ) { return { screen, label, hits, more : more === true } };
	const answer = function( at, status, body ) { calls[at].callback( status, body ) };
	const ok = function( at, groups ) { answer( at, 200, { groups } ) };
	const contentsLabel = de['/_admin/palette/group/contents'];

	let shown;
	const open = function() { palette.open(); shown = parts( world ); };
	const type = function( value ) { shown.field.value = value; fire( shown.field, 'input' ); shown = parts( world ) };
	const named = function( one ) { const label = findAll( shown.dialog, function( node ) { return node.id === one.attributes['aria-labelledby'] } )[0]; return label === undefined ? null : label.textContent };
	const lines = function() { return findAll( shown.dialog, function( node ) { return node.className === 'nino-admin-palette-empty' } ).map( function( node ) { return node.textContent } ) };
	const contents = function() { return shown.groups.filter( function( one ) { return named( one ) === contentsLabel } ) };
	const active = function() { return shown.options.findIndex( function( option ) { return option.attributes['aria-selected'] === 'true' } ) };
	const described = function() { return shown.options.findIndex( function( option ) { return option.id === shown.field.attributes['aria-activedescendant'] } ) };
	const arrow = function( key ) { send( shown.field, { key : key, ctrlKey : false } ) };

	// Under three characters nothing is asked and there is no group; three, and there is a group at once, and a request after the pause
	open();
	type( 'ko' );
	world.page.runTimers();
	check( 'a query of two characters asks nothing and has no group "Contents"', calls.length === 0 && contents().length === 0 );
	type( 'k o' );
	check( '...the characters are those of the words, one space between them, as the server counts: two words of one letter are three', contents().length === 1 && calls.length === 0 );
	type( ' ko ' );
	check( '...white space around the words is no character', contents().length === 0 );

	// The pause: several keys, one question
	type( 'k' );
	type( 'ko' );
	type( 'kon' );
	check( 'a query of three characters has the group at once, as the first of the groups, and says that it searches - and has asked nothing yet', calls.length === 0 && contents().length === 1 && shown.groups[0] === contents()[0] && lines().indexOf( de['/_admin/palette/contents/searching'] ) !== -1 );
	type( 'kont' );
	world.page.runTimers();
	check( 'after the pause the server is asked once, for what was typed last, in the work language: admin/find with q and locale', calls.length === 1 && calls[0].action === 'admin/find' && calls[0].payload.q === 'kont' && calls[0].payload.locale === 'en_US' && Object.keys( calls[0].payload ).sort().join() === 'locale,q' );

	// The answer: the hit comes first and is the one that is chosen
	ok( 0, [ group( 'panel-of-group', 'Routes', [ hit( 'Kontakt', '/contact', 'routes', [ '/contact' ], '' ), hit( 'Kontaktformular', '/form', 'routes', [ '/form' ], 'en' ) ], false ) ] );
	shown = parts( world );
	check( 'the answer is drawn as the group "Contents", first: its hits are options, the first of them is the chosen one and the field names it', contents().length === 1 && shown.groups[0] === contents()[0] && labelOf( shown.options[0] ).indexOf( 'Kontakt' ) === 0 && active() === 0 && described() === 0 && lines().indexOf( de['/_admin/palette/contents/searching'] ) === -1 );
	check( '...a hit says its label, and behind it the panel and the hint as context, and the code of its language in capitals where it has one', labelOf( shown.options[0] ) === 'Kontakt | Routes \u00B7 /contact' && labelOf( shown.options[1] ) === 'Kontaktformular | Routes \u00B7 /form | EN' );
	check( '...what was found is marked in the label, and in the hint', shown.options[0].children[0].children[0].tagName === 'MARK' && shown.options[0].children[0].children[0].children[0].textContent === 'Kont' );

	// Enter opens by the router with the parts as they came
	shown.options[1].listeners.mousemove.forEach( function( fn ) { fn() } );
	check( 'the pointer chooses a hit as it chooses any option', active() === 1 );
	ui._enterDown = false;
	send( shown.field, { key : 'Enter', ctrlKey : false } );
	check( 'Enter opens the chosen hit by Nino.admin.router.open( tab, parts ), once the palette is closed, with the parts as the server gave them', opened.length === 1 && opened[0].screen === 'routes' && JSON.stringify( opened[0].parts ) === '["/form"]' && palette._handle === null );
	ui._enterFenced = false;

	// A part is one key, whatever characters it has
	open();
	type( 'zeta' );
	world.page.runTimers();
	const odd = [ 'a/b c', '#x?y', '%2F', '' ];
	ok( calls.length - 1, [ group( 'panel-of-group', 'Routes', [ hit( 'Zeta', '', 'routes', odd ) ], false ) ] );
	shown = parts( world );
	send( shown.field, { key : 'Enter', ctrlKey : false } );
	check( 'the parts of a hit are given to the router as they are: a key with a slash, a hash, a percent sign or nothing is one part and is not cut or decoded', opened.length === 2 && JSON.stringify( opened[1].parts ) === JSON.stringify( odd ) );
	ui._enterFenced = false;

	// Only the answer to the last question counts
	open();
	type( 'alpha' );
	world.page.runTimers();
	const first = calls.length - 1;
	type( 'alphab' );
	world.page.runTimers();
	const second = calls.length - 1;
	check( 'every pause with a changed query asks once more', second === first + 1 && calls[second].payload.q === 'alphab' );
	ok( first, [ group( 'routes', 'Routes', [ hit( 'Old alpha' ) ], false ) ] );
	shown = parts( world );
	check( 'the answer to a question that is not the last is not drawn - the group goes on saying that it searches', words( world ).join().indexOf( 'Old alpha' ) === -1 && lines().indexOf( de['/_admin/palette/contents/searching'] ) !== -1 );
	ok( second, [ group( 'routes', 'Routes', [ hit( 'Newer alphab' ) ], false ) ] );
	shown = parts( world );
	ok( first, [ group( 'routes', 'Routes', [ hit( 'Late alpha' ) ], false ) ] );
	shown = parts( world );
	check( '...and an older answer that comes late does not overwrite the younger', words( world ).join().indexOf( 'Newer alphab' ) !== -1 && words( world ).join().indexOf( 'Late alpha' ) === -1 && words( world ).join().indexOf( 'Old alpha' ) === -1 );
	type( 'alphabe' );
	ok( second, [ group( 'routes', 'Routes', [ hit( 'Newer alphab' ) ], false ) ] );
	shown = parts( world );
	check( 'a key typed after the question voids it, though the next question has not been asked yet', contents().length === 1 && lines().indexOf( de['/_admin/palette/contents/searching'] ) !== -1 && words( world ).join().indexOf( 'Newer alphab' ) === -1 );
	shown.dialog.close();

	// After the palette is closed
	open();
	type( 'closing' );
	world.page.runTimers();
	const late = calls.length - 1;
	const dialog = shown.dialog;
	const before = findAll( dialog, function( node ) { return node.attributes.role === 'option' } ).length;
	dialog.close();
	let thrown = null;
	try {
		ok( late, [ group( 'routes', 'Routes', [ hit( 'Too late' ) ], false ) ] );
	} catch( error ) {
		thrown = error;
	}
	check( 'an answer after the palette was closed draws nothing and throws nothing', thrown === null && findAll( dialog, function( node ) { return node.attributes.role === 'option' } ).length === before && JSON.stringify( findAll( dialog, function( node ) { return node.attributes.role === 'option' } ).map( labelOf ) ).indexOf( 'Too late' ) === -1 );
	open();
	type( 'pending' );
	const asked = calls.length;
	shown.dialog.close();
	world.page.runTimers();
	check( '...and a question that waits for its pause is not asked when the palette is closed', calls.length === asked );
	open();
	check( '...a palette that is opened has no group "Contents" until something is typed: the state belongs to the dialog', contents().length === 0 );
	shown.dialog.close();

	// A failed answer is no group, and never "Nothing found"
	[ [ 500, {} ], [ 403, { code : 'csrf' } ], [ 0, null ], [ 200, null ], [ 200, { groups : 'x' } ], [ 200, {} ] ].forEach( function( failed ) {
		open();
		type( 'failing' );
		world.page.runTimers();
		answer( calls.length - 1, failed[0], failed[1] );
		shown = parts( world );
		check( 'an answer with status '+ failed[0]+ ' and '+ JSON.stringify( failed[1] )+ ' shows no group "Contents" and does not say that nothing was found', contents().length === 0 && lines().indexOf( de['/_admin/palette/contents/none'] ) === -1 && lines().indexOf( de['/_admin/palette/contents/searching'] ) === -1 );
		shown.dialog.close();
	} );

	// An answer without a group says it
	open();
	type( 'nothing' );
	world.page.runTimers();
	ok( calls.length - 1, [] );
	shown = parts( world );
	check( 'an answer with no group is a group "Contents" that says that nothing was found, under its title - and the line that says that no command was found is not said twice', contents().length === 1 && contents()[0].children.some( function( node ) { return node.className === 'nino-admin-palette-empty' && node.textContent === de['/_admin/palette/contents/none'] } ) && shown.options.length === 0 && shown.empty.hidden === true && lines().indexOf( de['/_admin/palette/contents/searching'] ) === -1 );
	check( '...the field says that no list is shown', shown.field.attributes['aria-expanded'] === 'false' && shown.field.attributes['aria-activedescendant'] === undefined );
	shown.dialog.close();

	// A hit the server found in a value is kept, though the query is in neither its label nor its hint
	open();
	type( 'kontakt' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'routes', 'Routes', [ hit( 'Startseite', '/home' ) ], false ) ] );
	shown = parts( world );
	check( 'a hit that has the query in neither label nor hint is kept - the server found it in a value', shown.options.length === 1 );
	check( '...and is drawn without a mark', shown.options.length === 1 && labelOf( shown.options[0] ) === 'Startseite | Routes \u00B7 /home' && findAll( shown.options[0], function( node ) { return node.tagName === 'MARK' } ).length === 0 );
	type( 'kontakt hom' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'routes', 'Routes', [ hit( 'Startseite', '/home' ) ], false ) ] );
	shown = parts( world );
	check( '...a word that stands in the hint is marked there, one that stands nowhere is not, and the hit stays', findAll( shown.options[0], function( node ) { return node.tagName === 'MARK' } ).map( function( node ) { return node.children[0].textContent } ).join() === 'hom' && labelOf( shown.options[0] ) === 'Startseite | Routes \u00B7 /home' );
	shown.dialog.close();

	// What the server sends is text
	open();
	const before2 = markupWrites.length;
	type( 'img' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( '<b>routes</b>', '<i>Routes</i>', [ hit( '<img src=x onerror=alert(1)>', '<b>img</b> [[/key]]', 'routes', [ 'x' ], '<u>' ) ], false ) ] );
	shown = parts( world );
	check( 'label, hint, panel and language of a hit are text: markup in them stays the characters it is, in text nodes, and nothing is written as markup', labelOf( shown.options[0] ) === '<img src=x onerror=alert(1)> | <i>Routes</i> \u00B7 <b>img</b> [[/key]] | <U>' && markupWrites.length === before2 && findAll( shown.options[0], function( node ) { return node.tagName === 'IMG' || node.tagName === 'B' } ).length === 0 );
	shown.dialog.close();

	// The language
	open();
	type( 'lang' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'texts', 'Texts', [ hit( 'Lang one', 'a', 'texts', [ 'k' ], 'de' ), hit( 'Lang two', 'b', 'texts', [ 'k' ], '' ) ], false ) ] );
	shown = parts( world );
	const mark = function( option ) { return option.children.filter( function( child ) { return child.attributes['aria-hidden'] !== 'true' } ).length };
	check( 'a hit that has a language shows its code in capitals after the context; one that has none shows no code', labelOf( shown.options[0] ).slice( -5 ) === ' | DE' && mark( shown.options[0] ) === 3 && mark( shown.options[1] ) === 2 );
	shown.dialog.close();

	// The code is short: the part before the underscore; where it is the working language's, the whole code
	open();
	type( 'lang' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'texts', 'Texts', [ hit( 'Lang a', '', 'texts', [ 'k' ], 'de_DE' ), hit( 'Lang b', '', 'texts', [ 'k' ], 'en_US' ), hit( 'Lang c', '', 'texts', [ 'k' ], 'en_GB' ), hit( 'Lang d', '', 'texts', [ 'k' ], 'de' ) ], false ) ] );
	shown = parts( world );
	check( 'the language of a hit is the part of its code before the underscore, in capitals: de_DE is DE', labelOf( shown.options[0] ) === 'Lang a | Texts | DE' && labelOf( shown.options[3] ) === 'Lang d | Texts | DE' );
	check( '...a code with the part of the working language (en_US) and another region is told apart by the whole code: en_GB is EN-GB, en_US is EN', labelOf( shown.options[1] ) === 'Lang b | Texts | EN' && labelOf( shown.options[2] ) === 'Lang c | Texts | EN-GB' );
	shown.dialog.close();

	// More in a panel
	open();
	type( 'more' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'texts', 'Texts', [ hit( 'More one', '', 'texts', [ 'k' ] ) ], true ), group( 'routes', 'Routes', [ hit( 'More two', '', 'routes', [ 'r' ] ) ], false ) ] );
	shown = parts( world );
	const moreOf = function( name ) { return de['/_admin/palette/more'].replace( '%s', name ) };
	check( 'a panel that has more has an entry "More in <panel> \u2026" behind its hits, and the panel that has not has none', shown.options.map( labelOf ).join( ';' ) === 'More one | Texts;'+ moreOf( 'Texts' )+ ';More two | Routes' );
	arrow( 'ArrowDown' );
	check( '...it is an option like the others: the arrows reach it, the field names it', active() === 1 && described() === 1 );
	send( shown.field, { key : 'Enter', ctrlKey : false } );
	check( '...Enter opens the panel, with no parts', opened.length === 3 && opened[2].screen === 'texts' && JSON.stringify( opened[2].parts ) === '[]' );
	ui._enterFenced = false;

	// A panel that has more and no hit of its own in the answer
	open();
	type( 'only more' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'texts', 'Texts', [], true ) ] );
	shown = parts( world );
	check( 'a panel with more and no hit shows the entry alone, and the group does not say that nothing was found', shown.options.map( labelOf ).join() === moreOf( 'Texts' ) && lines().indexOf( de['/_admin/palette/contents/none'] ) === -1 );
	shown.dialog.close();

	// What is not the shape of an answer is left out, the rest stays
	open();
	type( 'shape' );
	world.page.runTimers();
	ok( calls.length - 1, [ null, 'x', group( 'texts', '', [ hit( 'No name' ) ], false ), { screen : 'texts', label : 'Texts', hits : 'x' }, group( 'texts', 'Texts', [ null, 'x', { label : 'No tab', parts : [] }, { label : 'No parts', tab : 'texts' }, { label : '', tab : 'texts', parts : [] }, hit( 'Shape fine', 5, 'texts', [ 'k' ], 7 ) ], false ) ] );
	shown = parts( world );
	check( 'a group or a hit that has not the shape is left out and the others are drawn', shown.options.map( labelOf ).join() === 'Shape fine | Texts' );
	shown.dialog.close();

	// The chosen option: the hit is the chosen one; the one the person chose stays chosen when the answer comes
	open();
	type( 'conf' );
	world.page.runTimers();
	const waiting = words( world );
	check( 'the groups of the page answer at once, before the server has answered: the first of them is the chosen one', waiting.length === 1 && waiting[0] === '*Configuration' && contents().length === 1 && shown.groups[0] === contents()[0] );
	ok( calls.length - 1, [ group( 'config', 'Configuration', [ hit( 'Config one', '', 'config', [ 'a' ] ), hit( 'Config two', '', 'config', [ 'b' ] ) ], false ) ] );
	shown = parts( world );
	check( 'when nobody has chosen, the option of the page stays the chosen one though the hits come in above it: the answer takes nothing from the person who types a command', words( world ).join() === 'Config one | Configuration,Config two | Configuration,*Configuration' && described() === 2 );
	shown.dialog.close();
	open();
	type( 'conf' );
	world.page.runTimers();
	arrow( 'ArrowDown' );
	const chosen = words( world ).find( function( word ) { return word.charAt( 0 ) === '*' } );
	ok( calls.length - 1, [ group( 'config', 'Configuration', [ hit( 'Config one', '', 'config', [ 'a' ] ), hit( 'Config two', '', 'config', [ 'b' ] ) ], false ) ] );
	shown = parts( world );
	check( 'when the person has chosen an option below, it stays the chosen one though rows come in above it: the field names it, one only is selected', shown.options.length === 3 && labelOf( shown.options[active()] ) === chosen.slice( 1 ) && active() === 2 && described() === 2 && shown.options.filter( function( option ) { return option.attributes['aria-selected'] === 'true' } ).length === 1 );
	shown.dialog.close();

	// Two options of the page: the one the person chose stays the chosen one when the answer comes, whatever rows come in above it
	const answered = [ group( 'config', 'Configuration', [ hit( 'Design one', '', 'config', [ 'a' ] ), hit( 'Design two', '', 'config', [ 'b' ] ) ], false ) ];
	const chosenOf = function() { return shown.options.map( function( option, at ) { return option.attributes['aria-selected'] === 'true' ? labelOf( option ) : null } ).filter( function( one ) { return one !== null } ).join() };
	open();
	type( 'design' );
	world.page.runTimers();
	const page2 = shown.options.length === 2 && active() === 0;
	arrow( 'ArrowDown' );
	ok( calls.length - 1, answered );
	shown = parts( world );
	check( 'where the page has two options and the person chose the second with the arrow, it stays the chosen one when the hits come in above it', page2 === true && shown.options.length === 4 && chosenOf() === 'Design \u00B7 Fonts' && described() === 3 );
	shown.dialog.close();
	open();
	type( 'design' );
	world.page.runTimers();
	ok( calls.length - 1, answered );
	shown = parts( world );
	check( '...and with no choice made it is the first option of the page that is chosen, not the one that was second', chosenOf() === 'Design' && described() === 2 );
	shown.dialog.close();
	open();
	type( 'design' );
	world.page.runTimers();
	arrow( 'ArrowDown' );
	type( 'desig' );
	world.page.runTimers();
	ok( calls.length - 1, answered );
	shown = parts( world );
	check( '...and a key typed after the choice is a new start: the first option of the page is chosen when the answer to the new query comes', chosenOf() === 'Design' && described() === 2 );
	shown.dialog.close();
	open();
	type( 'design' );
	world.page.runTimers();
	fire( shown.options[1], 'mousemove' );
	ok( calls.length - 1, answered );
	shown = parts( world );
	check( '...the pointer chooses as the arrow does: the option it is over stays the chosen one', chosenOf() === 'Design \u00B7 Fonts' && described() === 3 );
	shown.dialog.close();

	// A command typed: the answer does not take Enter from it
	open();
	type( de['/_admin/user/logout'].slice( 0, 6 ) );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'config', 'Configuration', [ hit( 'Abmeldung', '', 'config', [ 'a' ] ) ], false ) ] );
	shown = parts( world );
	const before3 = world.clicks.length;
	check( 'a query that an action of the page matches keeps that action the chosen one when the answer comes with hits: the group "Contents" stands first, the first option of the other groups is chosen', shown.options.length === 2 && labelOf( shown.options[0] ).indexOf( 'Abmeldung' ) === 0 && active() === 1 && described() === 1 );
	send( shown.field, { key : 'Enter', ctrlKey : false } );
	check( '...and Enter runs the action, as it did before the answer came', world.clicks.slice( before3 ).join() === 'logout' && opened.length === 3 );
	ui._enterFenced = false;

	// A query that only contents match: the first hit is the chosen one
	open();
	type( 'zzzz' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'config', 'Configuration', [ hit( 'Zzzz one', '', 'config', [ 'a' ] ), hit( 'Zzzz two', '', 'config', [ 'b' ] ) ], false ) ] );
	shown = parts( world );
	check( 'a query that no other group matches has the first hit as the chosen one when the answer comes', shown.options.length === 2 && active() === 0 && described() === 0 );
	shown.dialog.close();

	// The keys of the page are those of every option: Enter on an option below opens it as before
	open();
	type( 'conf' );
	world.page.runTimers();
	ok( calls.length - 1, [ group( 'config', 'Configuration', [ hit( 'Config one' ) ], false ) ] );
	shown = parts( world );
	arrow( 'ArrowUp' );
	check( 'the arrows go over the group "Contents" too: Up from the option of the page is the hit above it, and Up from the first hit is the last option', active() === 0 && ( arrow( 'ArrowUp' ), active() === shown.options.length - 1 ) );
	shown.dialog.close();
}

// --- the key ----------------------------------------------------------------------------------------------------------

console.log( 'The key' );
{
	const world = shell();
	const { palette, ui } = world;
	const doc = world.page.doc;
	const opened = function() { return palette._handle !== null };
	const closeIt = function() { if( palette._handle !== null ) palette._handle.close( 'cancel' ) };

	check( 'the palette listens to the keys on the document: one listener, which is the palette\'s own', ( world.listeners.keydown ?? [] ).length === 1 && world.listeners.keydown[0] === palette.shortcut );

	check( 'Ctrl+K opens the palette and takes the key from the browser, which would put the focus in its own search field', press( world, {} ) === 1 && opened() );
	check( 'Ctrl+K with the palette open closes it', press( world, {} ) === 1 && opened() === false && ui._choiceOpen === false );
	check( 'Cmd+K does what Ctrl+K does', press( world, { ctrlKey : false, metaKey : true } ) === 1 && opened() );
	closeIt();
	check( '...so does the capital letter, where the caps lock is on', press( world, { key : 'K' } ) === 1 && opened() );
	closeIt();

	const dialogs = world.page.dialogs.length;
	const others = [ { shiftKey : true }, { altKey : true }, { altKey : true, metaKey : true }, { ctrlKey : false }, { key : 'j' }, { key : 'Enter' }, { key : '/' } ].map( function( init ) { return press( world, init ) } );
	check( 'Ctrl+Shift+K, Alt+K, Ctrl+Alt+K, a bare K and another key are not the palette: nothing opens and the browser keeps its answer to them', others.every( function( taken ) { return taken === 0 } ) && opened() === false && world.page.dialogs.length === dialogs );

	check( 'a key that is held opens nothing a second time - and is still taken, or the browser would answer it', press( world, { repeat : true } ) === 1 && opened() === false );
	press( world, {} );
	check( '...and does not close what the first press opened', press( world, { repeat : true } ) === 1 && opened() === true );
	closeIt();
	check( 'a key in a composition (an IME) is the IME\'s: not taken and nothing opens', press( world, { isComposing : true } ) === 0 && press( world, { keyCode : 229 } ) === 0 && opened() === false );

	// With the focus in a field
	const field = element('input');
	field.focus();
	check( 'the key opens the palette with the focus in a field, and Escape gives the focus back to the field', press( world, {} ) === 1 && opened() === true && doc.activeElement !== field && ( closeIt(), doc.activeElement === field ) );

	// Over another dialog
	const stood = world.page.dialogs.length;
	ui.choiceDialog( { title : 'Question', message : 'A question', choices : [ { value : 'ok', label : 'Ok', kind : 'primary' } ], onChoose : function() {} } );
	check( 'a dialog that is open - a question, the session dialog - is answered first: the key opens nothing over it, and is still taken', press( world, {} ) === 1 && opened() === false && ui._choiceOpen === true && world.page.dialogs.length === stood + 1 );
	world.page.dialogs[world.page.dialogs.length - 1].close();
	check( '...the palette is there for the page as soon as the question is answered', press( world, {} ) === 1 && opened() === true );
	closeIt();

	world.open.push( { open : true } );
	check( 'the record of an entry is a dialog that is open too: the key opens nothing over it, though no question stands on it', ui._choiceOpen === false && press( world, {} ) === 1 && opened() === false );
	world.open.length = 0;
	ui._sheet = {};
	check( '...and neither does the sheet of the properties of a part', press( world, {} ) === 1 && opened() === false );
	ui._sheet = null;
	check( '...and a modal dialog of the blocks that has just been asked for, before the page lists it as open, is one too: neither the key nor open() opens over it', ( function() { ui._choiceOpen = true; const refused = palette.open() === false && press( world, {} ) === 1 && opened() === false; ui._choiceOpen = false; return refused } )() );
	check( 'the palette closes by the key from within its field: the listener of the document hears the key of the field', ( function() { press( world, {} ); const sent = keydown( {} ); world.listeners.keydown.forEach( function( fn ) { fn( sent.event ) } ); return opened() === false && sent.state.prevented === 1 } )() );
}

// --- the entry of the account menu ------------------------------------------------------------------------------------

console.log( 'The entry "Commands" of the account menu' );
{
	const world = shell();
	const { page, ids, menu, toggle, commands, palette, ui } = world;
	const doc = page.doc;
	const opened = function() { return palette._handle !== null };
	const key = ids['admin-user-commands-key'];

	check( 'the key of the entry is the name of Ctrl+K on this keyboard, in a kbd the page has: the script writes it, and the entry says it as aria-keyshortcuts', key.textContent !== '' && key.textContent === ui.keys('mod+k').label && commands.getAttribute('aria-keyshortcuts') === ui.keys('mod+k').aria );
	check( '...and the kbd is no part of the name of the entry: a screen reader has the key from aria-keyshortcuts', key.getAttribute('aria-hidden') === 'true' );
	check( '...the key of the entry is the key the palette opens with: Ctrl+K opens it', press( world, {} ) === 1 && opened() === true && ( palette._handle.close( 'cancel' ), true ) );

	commands.focus();
	fire( commands, 'click', {} );

	check( 'a press on the entry opens the palette and closes the menu, the button of the account says so', opened() === true && menu.classList.contains('admin-hidden') === true && toggle.getAttribute('aria-expanded') === 'false' && world.clicks.indexOf('commands') !== -1 );
	check( '...the focus is on the button of the account while the palette is open, since the entry that had it is hidden', doc.activeElement !== commands );

	palette._handle.close( 'cancel' );
	check( '...and Escape in the palette gives the focus to the button of the account', opened() === false && doc.activeElement === toggle );

	// Where the palette cannot open the entry does not break the menu
	ui._choiceOpen = true;
	menu.classList.remove('admin-hidden');
	fire( commands, 'click', {} );
	check( 'the press of the entry where a dialog stands opens nothing second, and the menu still closes', opened() === false && menu.classList.contains('admin-hidden') === true );
	ui._choiceOpen = false;
}

done();
