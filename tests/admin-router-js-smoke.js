/**
 *	Nino									A compact filesystembased php framework
 *	admin-router-js-smoke.js	DOM-free checks for the workbench's history: what
 *										the router writes into it (a person's own move adds
 *										an entry, a state sync replaces one), and how the
 *										drill-down panels - Roles; Users, Images and
 *										Elements have their own tests - follow the hash a
 *										step through it leaves behind.
 *
 *	Usage: node tests/admin-router-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const { check, done, source, load, classList, shellRouter } = require( './harness.js' );

// What an address says reaches the panel through the router that reads it: a part that is an at sign and a word is the word, { key } the key that reads like it
const typed = shellRouter();
const classes = hidden => classList( null, hidden ? [ 'admin-hidden' ] : [] );


// --- the router ---------------------------------------------------------------------

console.log( 'Router' );
{
	const shell = shellRouter();
	const { router, box, entries } = shell;
	const at = () => shell.index();
	const screen = name => shell.show( name );

	screen( 'images' );
	router.set( 'images', [ 'home' ] );
	check( 'set() replaces the entry it is on', entries.at(-1) === '#images/images/home' && entries.length === 1 && at() === 0 );
	router.set( 'images', [ 'home' ] );
	check( '...and writes nothing the address already says', entries.length === 1 );

	router._push = true;
	router.set( 'images', [ 'team' ] );
	check( 'while the shell flags the switch as the person\'s own, the first write adds an entry instead', entries.join() === '#images/images/home,#images/images/team' && at() === 1 );
	check( '...once: the flag is spent', router._push === false );
	router.set( 'images', [] );
	check( 'the next write replaces again', entries.join() === '#images/images/home,#images' && at() === 1 );

	router.go( 'images', [ 'team' ] );
	check( 'go() adds an entry', entries.join() === '#images/images/home,#images,#images/images/team' && at() === 2 );
	router.go( 'images', [ 'team' ] );
	check( '...but not for an address the bar already shows: a level followed from the hash adds nothing', entries.length === 3 );
	router.set( 'images', [ 'team' ] );
	check( '...and the write that follows it finds the address true', entries.length === 3 );

	router.go( 'users', [ 'ada@example.com' ] );
	router.set( 'users', [] );
	check( 'a panel that is not on screen writes nothing, by either way', entries.length === 3 && box.location.hash === '#images/images/team' );

	// open() takes the person to a screen the way the address bar does: it writes the location and leaves the entry and the screen to the browser's hashchange
	router.open( 'users', [ 'ada@example.com' ] );
	check( 'open() writes the address href() makes into the location - for a panel that is not on screen, where go() and set() write nothing -, and leaves the history to the browser', box.location.hash === router.href( 'users', [ 'ada@example.com' ] ) && entries.length === 3 && at() === 2 );
	router.open( 'roles', [ router.word('new') ] );
	check( '...a word is written as a word and a key as one segment: the address is never built from strings by the caller', box.location.hash === '#users/roles/@new' );
	router.open( 'images', [ 'a b', 'c/d', { word : '@x' } ] );
	check( '...a screen and its parts as the router writes them everywhere else', box.location.hash === router.href( 'images', [ 'a b', 'c/d', { word : '@x' } ] ) && box.location.hash === '#images/images/a%20b/c%2Fd/@x' );
	router.open( 'images' );
	check( '...and no parts is the screen as it starts', box.location.hash === '#images' );
	box.location.hash = '#images/images/team';

	router.go( 'images', [ 'a b', 'c/d' ] );
	check( 'the parts are encoded, a key as one segment whatever it holds', box.location.hash === '#images/images/a%20b/c%2Fd' );
	check( 'href() is that address, for a link that opens the level: what go() writes', router.href( 'images', [ 'a b', 'c/d' ] ) === box.location.hash && router.href( 'users', [ 'ada@example.com' ] ) === '#users/users/ada%40example.com' && router.href( 'users' ) === '#users' );
	check( 'a tab is a screen of its panel: the address names the panel first, and the tab by its name', router.href( 'roles', [ router.word('new') ] ) === '#users/roles/@new' && router.href( 'roles' ) === '#users/roles' );

	// Every entry the router writes is numbered, in the order of the history
	const numbers = () => box.history.states.map( state => state === null ? null : state.nino ).join();
	check( 'an entry the router pushed carries its position, and one it replaced keeps its own', numbers() === '0,1,2,3' );
	router.set( 'images', [ 'team', 'again' ] );
	check( '...replacing writes the number of the entry it is on again', box.history.states[at()].nino === at() );

	// leave(): the question before a form is left
	const guarded = [];
	box.Nino.admin.dirty = { guard : ( names, proceed, cancel ) => guarded.push( { names, proceed, cancel } ) };
	let shown = 0;
	router.leave( [ 'x' ], false, () => shown++, () => {} );
	check( 'leave() goes straight on where no form is left', shown === 1 && guarded.length === 0 );
	let resynced = 0;
	const resync = () => resynced++;
	router.leave( [ 'x' ], true, () => shown++, resync );
	check( '...and asks through the shell where one is, a Cancel showing the level in memory again', shown === 1 && guarded.length === 1 && JSON.stringify( guarded[0].names ) === '["x"]' && resynced === 0 );
	guarded[0].cancel();
	check( '...and with no step through the history to take back, nothing else happens', resynced === 1 && box.history.went.length === 0 );
	delete box.Nino.admin.dirty;
	router.leave( [ 'x' ], true, () => shown++, resync );
	check( '...and goes on in a shell that has no registry', shown === 2 );

	// A Save that failed brings its form on screen through the shell: that must not be
	// answered by moving on to the level the address names, and so by asking again
	let kept = 0;
	router._keep = true;
	router.leave( [ 'x' ], true, () => shown++, () => kept++ );
	router._keep = false;
	check( 'while the shell brings a panel on screen as it stands, leave() keeps the level in memory and asks nothing', kept === 1 && shown === 2 );

	// restore(): the address put back where it stood, after a move that was cancelled
	const entriesBefore = entries.length;
	box.history.replaceState( { nino : at() }, '', '#dashboard' );
	router.restore( '#images/images/a%20b/team', 'images' );
	check( 'restore() writes the address that was replaced over the entry the browser is on, exactly - with the levels', box.location.hash === '#images/images/a%20b/team' && entries[at()] === '#images/images/a%20b/team' && entries.length === entriesBefore );
	check( '...numbered as the entry it replaced', box.history.states[at()].nino === at() && router._index === at() );
	router.restore( '#images/images/a%20b/team', 'images' );
	check( '...and writes nothing where the address already says it', entries.length === entriesBefore && box.history.states[at()].nino === at() );

	box.history.replaceState( { nino : at() }, '', '#dashboard' );
	router.restore( '', 'images' );
	check( 'with no address that was replaced it is the shell\'s own: the name of the panel on screen', box.location.hash === '#images' );
	box.history.replaceState( { nino : at() }, '', '#dashboard' );
	router.restore( undefined, 'images' );
	check( '...as it is where none is known', box.location.hash === '#images' );

	box.history.replaceState( { nino : at() }, '', '#dashboard' );
	router._undoing = { index : at() - 1 };
	router.restore( '#images/images/team', 'images' );
	check( 'while a traversal the shell asked for is on its way, the entry the browser is leaving is not written over', box.location.hash === '#dashboard' );
	router._undoing = null;
}


// --- an address that is given is read ----------------------------------------------------

console.log( 'Reading a given address' );
{
	const shell = shellRouter();
	const { router, box, entries } = shell;
	const same = ( left, right ) => JSON.stringify( left ) === JSON.stringify( right );

	// The address of the bar and the history before anything is read: read() touches neither
	shell.show( 'elements' );
	box.location.hash = '#elements/types/@new';
	const barBefore = box.location.hash;
	const currentBefore = JSON.stringify( router.current() );
	const entriesBefore = entries.length;

	const deep = router.read( '#elements/elements/locations/main' );
	check( 'a hash is read into the panel, the tab, the parts and which of them are words: the screen a panel opens on has no tab', same( deep, { panel : 'elements', tab : null, parts : [ 'locations', 'main' ], words : [ false, false ] } ) );
	check( '...a tab of the panel is named as the address names it', same( router.read( '#elements/types' ), { panel : 'elements', tab : 'types', parts : [], words : [] } )
		&& same( router.read( '#users/roles/editor' ), { panel : 'users', tab : 'roles', parts : [ 'editor' ], words : [ false ] } ) );
	check( '...a panel by its name alone, or by the name of its first tab, is its first screen', same( router.read( '#elements' ), { panel : 'elements', tab : null, parts : [], words : [] } )
		&& same( router.read( '#elements/elements' ), { panel : 'elements', tab : null, parts : [], words : [] } ) && same( router.read( '#logs' ), { panel : 'logs', tab : null, parts : [], words : [] } ) );
	check( 'a word of the workbench stays a word, and the key that reads like it is a key', same( router.read( '#elements/elements/posts/@new' ), { panel : 'elements', tab : null, parts : [ 'posts', '@new' ], words : [ false, true ] } )
		&& same( router.read( '#elements/elements/posts/%40new' ), { panel : 'elements', tab : null, parts : [ 'posts', '@new' ], words : [ false, false ] } )
		&& same( router.read( '#elements/types/@new' ).words, [ true ] ) );
	check( '...as many parts as the address has, a key as one segment, percent-decoded', same( router.read( '#elements/elements/a/b/c/d' ).parts, [ 'a', 'b', 'c', 'd' ] ) && same( router.read( '#elements/elements/a%2Fb/%C3%A4/a%20b' ).parts, [ 'a/b', '\u00e4', 'a b' ] ) );
	check( '...the parts of a panel the router knows nothing of are taken as they stand', same( router.read( '#images/slots/main/extra/parts' ), { panel : 'images', tab : 'slots', parts : [ 'main', 'extra', 'parts' ], words : [ false, false, false ] } ) );

	check( 'the whole address of the workbench is read at its hash, and so is one with a path in front of it', same( router.read( 'https://example.com/_admin/#elements/types' ), router.read( '#elements/types' ) )
		&& same( router.read( 'http://localhost:8080/_admin#elements/types' ), router.read( '#elements/types' ) ) && same( router.read( '/_admin/#elements/types' ), router.read( '#elements/types' ) )
		&& same( router.read( 'https://example.com/site/_admin/#users/roles/@new' ), { panel : 'users', tab : 'roles', parts : [ '@new' ], words : [ true ] } ) );
	check( '...the address without the hash too, and a space around a pasted address is none of it', same( router.read( 'elements/types' ), router.read( '#elements/types' ) ) && same( router.read( 'elements' ), router.read( '#elements' ) )
		&& same( router.read( '  #elements/types\n' ), router.read( '#elements/types' ) ) );

	[ [ 'a panel the page has not', '#nosuch/x' ], [ 'a panel that is a property of every object', '#constructor' ], [ 'another property', '#__proto__/x' ], [ 'a tab the panel has not', '#elements/nosuchtab' ],
		[ 'a tab written as the screen it opens (the uri, not the name in an address)', '#elements/elements-types' ],
		[ 'a part that is a stray percent sign', '#elements/elements/a%zz' ], [ 'an empty part', '#elements/elements//x' ], [ 'a slash behind the last part', '#elements/elements/a/' ], [ 'a slash behind the panel', '#elements/' ],
		[ 'a control character in a part', '#elements/elements/%0A' ], [ 'a null byte in a part', '#elements/elements/a%00b' ], [ 'a script', 'javascript:alert(1)' ], [ 'a script behind a hash', 'javascript:alert(1)#elements/types' ],
		[ 'a script that names a panel', 'javascript:elements/types' ], [ 'another page of the website', 'https://example.com/page#elements/types' ], [ 'a page that only ends like the workbench', 'https://example.com/not_admin/#elements/types' ],
		[ 'a path that is no address of this website', 'x:y/_admin/#elements/types' ], [ 'a data address', 'data:text/html,<b>x</b>#elements' ], [ 'a hash and nothing behind it', '#' ], [ 'nothing', '' ], [ 'white space', '   ' ],
		[ 'an address one over the limit', '#elements/elements/'+ 'a'.repeat( 4096 - 'elements/elements/'.length + 1 ) ] ].forEach( function( [ kind, address ] ) {
		check( 'no address: '+ kind, router.read( address ) === null );
	} );
	check( '...an address at the limit is read', router.read( '#elements/elements/'+ 'a'.repeat( 4096 - 'elements/elements/'.length ) ) !== null );
	[ undefined, null, 5, true, {}, [ '#elements' ], { toString : () => '#elements' } ].forEach( function( given ) {
		check( 'what is no string is no address: '+ JSON.stringify( given ), router.read( given ) === null );
	} );

	// A website that says where it is does not read an address of another one
	box.location.origin = 'https://site.example';
	check( 'with the origin of the page known, the whole address is read where it is the page\'s own - in either case of the letters - and is none for another website',
		router.read( 'https://site.example/_admin/#elements/types' ) !== null && router.read( 'HTTPS://Site.Example/_admin/#elements/types' ) !== null
		&& router.read( 'https://other.example/_admin/#elements/types' ) === null && router.read( 'http://site.example/_admin/#elements/types' ) === null && router.read( '/_admin/#elements/types' ) !== null );
	check( '...a protocol-relative address or one of another host is none, with a path or without', router.read( '//evil.example/_admin/#elements/types' ) === null && router.read( 'https://andere.example/_admin/#elements/types' ) === null && router.read( '//site.example/_admin/#elements/types' ) === null );
	delete box.location.origin;
	check( 'a query before the hash is dropped, as the bar shows one after a change of language: the address is what stands behind the hash', same( router.read( 'https://example.com/_admin/?locale=en_US#elements/types' ), router.read( '#elements/types' ) )
		&& same( router.read( '/_admin/?locale=en_US#users/roles/@new' ), { panel : 'users', tab : 'roles', parts : [ '@new' ], words : [ true ] } ) && router.read( 'https://example.com/_admin/?a=b#elements' ) !== null );
	check( '...and a query that hides another page is no address', router.read( 'https://example.com/page?x=/_admin/#elements/types' ) === null && router.read( 'javascript:alert(1)?/_admin/#elements' ) === null );

	// It reads, and does nothing: the bar, the history and what current() says stay as they were
	router.read( '#elements/elements/posts/@new' );
	router.read( '#nosuch' );
	check( 'read() writes nothing: not the address of the bar, not an entry of the history, and current() answers as it did', box.location.hash === barBefore && entries.length === entriesBefore && JSON.stringify( router.current() ) === currentBefore );
	check( '...and the answers are the caller\'s: a part it changes does not change the next one', ( router.read( '#elements/elements/a' ).parts.push( 'b' ), same( router.read( '#elements/elements/a' ).parts, [ 'a' ] ) ) );

	// current() reads the same parts, the way it did: one that cannot be read ends them there
	box.location.hash = '#elements/elements/a/%zz/b';
	check( 'current() keeps what stands before a part that is no part, where read() has no address', same( router.current().parts, [ 'a' ] ) && router.current().known === true && router.read( '#elements/elements/a/%zz/b' ) === null );
	box.location.hash = '#elements/nosuchtab';
	check( '...and a tab the panel has not is the panel\'s own start, known false', router.current().known === false && router.current().panel === 'elements' && router.read( '#elements/nosuchtab' ) === null );
}


// --- the drill-down panels follow the hash ----------------------------------------------

/**
 *	One panel in a context of its own, its levels stubbed: what is checked is
 *	which level it asks for, and whether the shell is asked to put a question
 *	in front of leaving a form
 *
 *	@param		{string}	file				The panel script
 *	@param		{Object}	nodes				id -> { classList }
 *	@param		{string}	name				The panel's name in Nino.admin
 *	@param		{Array}		levels			The functions that show a level
 *
 *	@return		{Object}
 */
function panel( file, nodes, name, levels, before = [] ) {

	const calls = [];
	const asked = [];
	const hash = { panel : '', parts : [] };

	const box = { console : console, document : { getElementById : id => nodes[id] || null, querySelectorAll : () => [], documentElement : {}, body : {} } };
	box.window = box;
	box.Nino = {
		editor : {},
		events : { bindCallback(){} },
		content : { getText : key => key },
		admin : {
			router : {
				word : typed.word, wordOf : typed.wordOf, isWord : typed.isWord,
				set : ( p, parts ) => calls.push( 'set '+ [ p ].concat( parts ).join('/') ),
				go : ( p, parts ) => calls.push( 'go '+ [ p ].concat( parts ).join('/') ),
				current : () => hash,
				leave : ( names, leaving, proceed, resync ) => { asked.push( { names : names, leaving : leaving, resync : resync } ); proceed() },
			},
			workLocale : { current : 'de_DE', follow(){} },
			// The counters of the shell: nothing is written in these checks, so nothing moves
			touch(){}, stamp : () => 0,
		},
		adminUi : {},
	};

	const context = vm.createContext( box );
	load( '_admin/assets/Nino.admin.js', context );
	before.forEach( extra => load( extra, context, extra ) );
	load( file, context, file );

	const module = box.Nino.admin[name];
	levels.forEach( level => { module[level] = ( ...args ) => calls.push( level.replace( /^_/, '' )+ ( args.length > 0 ? ' '+ args.map( String ).join(' ') : '' ) ) } );
	module._ready = true;

	const at = ( panelName, ...parts ) => { hash.panel = panelName; hash.parts = typed.parts( ...parts ); calls.length = 0; asked.length = 0; module.showCurrent() };

	return { module, calls, asked, at, box };
}

console.log( 'Roles' );
{
	const nodes = { 'roles-form' : { classList : classes( true ) }, 'roles-list' : { classList : classes( false ) } };
	const { module, calls, asked, at } = panel( '_admin/Nino/Modules/Users/assets/roles.js', nodes, 'roles', [ '_showList', '_showForm', '_openRole' ] );
	module._roles = [ { id : 'editor' }, { id : 'author' }, { id : 'new' } ];
	const on = ( form, role ) => { nodes['roles-form'].classList = classes( form === false ); nodes['roles-list'].classList = classes( form === true ); module._current = role === undefined ? null : module._roles.find( r => r.id === role ) };

	on( false );
	at( 'roles', 'author' );
	check( 'a hash that names a role opens its form', calls.join() === 'openRole author' && asked[0].leaving === false );
	at( 'roles', '@new' );
	check( '...\'@new\' the form for a new one', calls.join() === 'openRole null' );
	at( 'roles', 'new' );
	check( '...and a role that is called new is a role like any other: the word has an at sign, the key has none', calls.join() === 'openRole new' );

	on( true, 'editor' );
	at( 'roles' );
	check( 'the bare tab is the list, asked first - a form is left', calls.join() === 'showList' && asked[0].leaving === true && JSON.stringify( asked[0].names ) === '["roles"]' );
	at( 'roles', 'author' );
	check( 'another role replaces this one', calls.join() === 'openRole author' );
	at( 'roles', 'editor' );
	check( 'the role on screen is only written back', calls.join() === 'showForm' && asked.length === 0 );
	on( true );
	at( 'roles', '@new' );
	check( 'so is the new-role form', calls.join() === 'showForm' );
	at( 'roles', 'nope' );
	check( 'a role that does not exist is the list', calls.join() === 'showList' );
	at( 'users' );
	check( 'another panel\'s hash keeps the level in memory', calls.join() === 'showForm' && asked.length === 0 );
}


// --- a person's own moves ---------------------------------------------------------------

console.log( 'Back links and rows' );
{
	// Every back link of a drill-down panel is a step Back returns to - the browser's own
	// Back then has something to return to, and the level it leaves is the one the link leaves
	[].forEach( function( file ) {

		const script = source( file );
		const links = script.split( 'backLink.addEventListener(' ).slice( 1 );

		check( file+ ': every back link adds an entry before it shows the level above', links.length > 0 && links.every( function( link ) { return /Nino\.admin\.router\.go\(/.test( link.slice( 0, 400 ) ) } ) );
		check( file+ ': a level opened from a list is pushed, never replaced, and the state syncs are not', script.split( 'router.go(' ).length > 2 );
	} );

	// The panels whose way back is the context bar's: the click that leaves a form goes through the router as well
	[ '_admin/Nino/Modules/Elements/assets/admin.js', '_admin/Nino/Modules/Elements/assets/types.js', '_admin/Nino/Modules/Users/assets/roles.js', '_admin/Nino/Modules/Images/assets/slots.js', '_admin/Nino/Modules/Text/assets/admin.js', '_admin/Nino/Modules/Text/assets/keys.js' ].forEach( function( file ) {

		const script = source( file );
		const links = script.split( /back\s*:\s*\{ to : [^\n]*onClick : function\(\) \{/ ).slice( 1 );

		check( file+ ': every back link adds an entry before it shows the level above', links.length > 0 && links.every( function( link ) { return /Nino\.admin\.router\.go\(/.test( link.slice( 0, 200 ) ) } ) );
		check( file+ ': a level opened from a list is pushed, never replaced, and the state syncs are not', script.split( 'router.go(' ).length > 2 );
	} );

}

done();
