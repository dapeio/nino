

/**
 *	Nino										A compact filesystembased php framework
 *	Modules									Optional modules
 *	Nino										Framework
 *	script.js								The workbench shell (/_admin): the url-hash router, the
 *													theme and locale chrome, the panel rail and the csv
 *													export - and the Nino.admin namespace itself, which
 *													every panel's own assets/admin.js attaches to (see
 *													\Nino\Admin\Panels). Loads after Nino.admin.js, whose
 *													primitives it builds on, and before any panel file.
 *
 *	@package								Dape/Nino
 *	@author									David Perchermeier <mail@dape.io>
 *	@link										https://github.com/dapeio/nino
 */

( function(wn,dc,dE,bd) {

	// A word of an address: an at sign and a lowercase word. What the server writes the same way
	// (\Nino\AdminAddress::WORD)
	const WORD = /^@[a-z][a-z0-9-]*$/;

	// The longest address that is read; a longer one is no address
	const MAX = 4096;

	wn.Nino.admin = {

		/**
		 *	Minimal url-hash "router": lets a panel persist which drill-down
		 *	level it's on into the hash, so a refresh restores the exact view
		 *	instead of resetting to the panel's top level.
		 *
		 *	The address is the one place this file writes and reads, in one
		 *	form for every panel:
		 *
		 *	  #<panel>													the panel, on its first screen, as it starts
		 *	  #<panel>/<tab>									a screen of the panel, as it starts
		 *	  #<panel>/<tab>/<part>[/<part>...]	a state of that screen
		 *
		 *	A panel's own screen is its first tab, named like the panel
		 *	(#elements/elements/blog); a tab is named by its uri without
		 *	the panel's name in front (#builder/frames for builder-frames) - the
		 *	server renders the name as data-address-tab (see Panels::panesHtml()). A
		 *	part is a word - what the workbench says, made by word( 'new' ) and
		 *	written @new, an at sign and a lowercase word - or a key: any string,
		 *	always ONE segment, percent-encoded, a slash in it %2F and every at sign
		 *	in it %40, so that a key that reads @new is %40new and never the word.
		 *	Where it reads, the router tells them apart at the segment as it is
		 *	written (see current(), isWord()). The panels name a screen by its uri
		 *	as before - router.href( 'types', [ router.word( 'new' ) ] ) is
		 *	#elements/types/@new - and read the same two things back from
		 *	current(): { panel : the screen, parts, known }. An address in any
		 *	other form - a panel the page has not, one longer than MAX - is read as
		 *	no address, a tab the page has not as the panel's own start, and a part
		 *	that is no part (a stray slash, a control character) ends the parts
		 *	there.
		 *
		 *	Uses
		 *	history.replaceState and pushState (not location.hash=) so it never
		 *	scroll-jumps and never fires its own hashchange event.
		 *
		 *	What the browser's Back and Forward walk is the workbench: a
		 *	person's own move - the rail, a tab, a row opened, a back link -
		 *	adds an entry (go(), or set() while the shell asked for it), and
		 *	everything that only keeps the address true to the screen - a
		 *	panel showing its level again, the arrow keys of a tab strip, a
		 *	save that names the new element - replaces the entry it is on. A
		 *	step through the history is a hashchange, which the shell answers
		 *	by selecting the panel or tab the hash names and the panel by
		 *	following the rest (see showCurrent() of the drill-down panels).
		 *
		 *	A panel's init() runs at page load where the panel binds it to the
		 *	ready event (most of the kernel's do), and at the panel's first
		 *	showing where it does not (Nino.adminUi.panel() with boot 'lazy'):
		 *	either way a load ends by showing the panel's own current state -
		 *	which is also what set() is called from. Without a guard,
		 *	whichever panel's background load finishes last would stomp the
		 *	hash with its own default state, regardless of which panel the hash
		 *	actually pointed at. set() only writes when `panel` is the one
		 *	currently on screen; onReady() below resolves that race by
		 *	selecting the hash's target tab synchronously, before any panel's
		 *	async data can arrive.
		 */
		router : {

			// The shell's one-shot "this switch is the person's move" - set by
			// selectTab() for the length of the switch, consumed by the first
			// write that changes the address (see set())
			_push : false,

			// The shell brings a panel on screen as it stands (a form that failed
			// to save, with its errors): leave() then keeps the level in memory
			// and does not move on to the one the address names - that move is the
			// very question that was just answered with a Save that failed
			_keep : false,

			// The entries the shell wrote carry their position in history.state,
			// { nino : n }: a step through the history is then a number of
			// entries one way or the other (see _step), and one that is refused
			// can be taken back with history.go() instead of a write over the
			// entry the browser has already moved to. _index is the entry the
			// browser is on, _settled the one the screen was last made true to.
			// An entry the browser made itself (an address typed, a link followed)
			// has no number and is numbered when it is met; one from before the
			// stamping has none, and a step to it cannot be measured
			_index : null,
			_settled : null,

			// The step through the history being answered right now: { delta,
			// from }, the entries it moved and the number of the entry it came
			// from. Set for the length of the hashchange that carries it, and
			// held by leave() while a question about unsaved input is open
			_step : null,

			// The address the one that was just written over, for the length of the
			// hashchange that carries it: where the screen stood before an address
			// was typed or a link followed, to put it back there when the move is
			// cancelled. '' where there was none
			_was : '',

			// A traversal the shell asked for to take a refused step back:
			// { index }, the entry it is going to. Until it arrives the address
			// is not written to - what a panel shows again belongs to the entry
			// that is about to be the current one again
			_undoing : null,

			/**
			 *	Whether `panel` names a pane the shell rendered - the panes come
			 *	from the server's panel registry (see Admin::panels()), so the
			 *	DOM is the list, and a name that has no pane is no panel. A tab
			 *	of a pane (see Panels::panesHtml()) is a panel of its own
			 *
			 *	@param		{string}	panel
			 *
			 *	@return		{boolean}
			 */
			exists : function( panel ) {
				return typeof panel === 'string' && /^[a-z][a-z0-9-]*$/.test( panel )
					&& ( dc.getElementById( 'admin-content-'+ panel ) !== null || dc.getElementById( 'admin-tab-'+ panel ) !== null );
			},

			/**
			 *	The screens the page has, panel by panel: the panel's own screen and
			 *	its tabs as the server rendered them (see Panels::panesHtml()) - the
			 *	DOM is the registry. A pane without tab panes is one screen, named
			 *	like the panel. Only a pane's direct children count: a panel's own
			 *	markup may use data-tab for its own purposes
			 *
			 *	@return		{Object}									panel => [ { screen, tab }, ... ], the first the one the panel opens on
			 */
			_screens : function() {

				// No prototype: an address that says toString or constructor names no panel
				const map = Object.create( null );

				dc.querySelectorAll('#admin-content-wrap > [data-panel]').forEach( function( pane ) {

					const tabs = Array.from( pane.querySelectorAll(':scope > div[data-tab]') );

					map[pane.dataset.panel] = tabs.length === 0
						? [ { screen : pane.dataset.panel, tab : pane.dataset.panel } ]
						: tabs.map( function( tab ) { return { screen : tab.dataset.tab, tab : tab.dataset.addressTab } } );
				} );

				return map;
			},

			/**
			 *	Where a screen sits: the panel it is on, its name in an address and
			 *	whether it is the one the panel opens on
			 *
			 *	@param		{string}	screen				A panel's or a tab's uri
			 *
			 *	@return		{Object|null}						{ panel, tab, first }, null for a screen the page has not
			 */
			_locate : function( screen ) {

				const map = Nino.admin.router._screens();

				for( const panel of Object.keys( map ) ) {

					const at = map[panel].findIndex( function( entry ) { return entry.screen === screen } );

					if( at !== -1 )
						return { panel : panel, tab : map[panel][at].tab, first : at === 0 };
				}

				return null;
			},

			/**
			 *	A word, as a panel writes one into an address: router.word( 'new' ) is
			 *	the thing the workbench says, written @new. It is an object and no string
			 *	because a string is a key - a key that reads @new is a key and is written
			 *	%40new. A name that is no lowercase word is none
			 *
			 *	@param		{string}	name					Without the at sign
			 *
			 *	@return		{Object}									{ word : '@new' }
			 */
			word : function( name ) {

				if( WORD.test( '@'+ name ) === false )
					throw new Error( 'not a word of an address: '+ name );

				// Printed, it is the word it says: a panel's log of what it wrote reads @new
				return { word : '@'+ name, toString : function() { return this.word } };
			},

			/**
			 *	The word a part of a read address is, '' for a key: the segment was written
			 *	@word and not percent-encoded. Parts that did not come from current() - an
			 *	array a caller made - have no say in it, and a string that looks like a
			 *	word is one there
			 *
			 *	@param		{Array}		parts					current().parts
			 *	@param		{number}	at
			 *
			 *	@return		{string}									'@new', or ''
			 */
			wordOf : function( parts, at ) {
				return typeof parts[at] === 'string' && WORD.test( parts[at] ) === true && ( parts.words === undefined || parts.words[at] === true ) ? parts[at] : '';
			},

			/**
			 *	Whether a part of a read address is the word of that name
			 *
			 *	@param		{Array}		parts					current().parts
			 *	@param		{number}	at
			 *	@param		{string}	name					Without the at sign
			 *
			 *	@return		{boolean}
			 */
			isWord : function( parts, at, name ) {
				return Nino.admin.router.wordOf( parts, at ) === '@'+ name;
			},

			/**
			 *	One part as it goes into an address: a word (see word()) as it is, a
			 *	key percent-encoded - one segment, whatever it holds, an at sign in it
			 *	too
			 *
			 *	@param		{*}		part
			 *
			 *	@return		{string}
			 */
			_segment : function( part ) {

				// An object that says it is a word is one where it is a word (see word()); where it is not it is a key, the text it says
				if( typeof part === 'object' && part !== null && typeof part.word === 'string' )
					return WORD.test( part.word ) === true ? part.word : encodeURIComponent( part.word );

				return encodeURIComponent( String( part ) );
			},

			/**
			 *	Read the current #hash into { panel, parts[], known }: the screen the
			 *	address names - the uri of the tab, or of the panel for its own
			 *	screen - and the parts behind its name. A segment written @word is a
			 *	word and keeps its at sign; every other is a key and is decoded, so
			 *	that %40new is the key @new - parts.words says which is which (see
			 *	isWord()). The panel and the tab are read as they are written. A part
			 *	that is no part - an empty segment, a control character, a stray % - ends
			 *	the parts there: what stands before it is read, what stands behind it is
			 *	dropped. An address the page has no panel for, or one longer than MAX, is
			 *	no address: { panel : '', parts : [], known : false }; a panel with a tab
			 *	it does not have is the panel's own start, known false, so that the shell
			 *	writes the true address over it
			 *
			 *	@return		{Object}
			 */
			current : function() {

				// The parts of an address say which of them are words (see isWord()): none, for one that has none
				const noParts = function() { return Object.defineProperty( [], 'words', { value : [], enumerable : false } ) };
				const none = { panel : '', parts : noParts(), known : false };
				const raw = wn.location.hash.replace(/^#/, '');

				if( raw === '' || raw.length > MAX )
					return none;

				const segments = raw.split('/');
				const screens = Nino.admin.router._screens()[segments[0]];

				if( screens === undefined )
					return none;

				if( segments.length === 1 )
					return { panel : screens[0].screen, parts : noParts(), known : true };

				const named = screens.find( function( entry ) { return entry.tab === segments[1] } );

				if( named === undefined )
					return { panel : screens[0].screen, parts : noParts(), known : false };

				const { parts, words } = Nino.admin.router._decode( segments.slice(2) );

				Object.defineProperty( parts, 'words', { value : words, enumerable : false } );

				return { panel : named.screen, parts : parts, known : true };
			},

			/**
			 *	The parts of an address as the segments behind the name of the tab are read (see current()): a segment written @word is
			 *	a word and keeps its at sign, every other is a key and is decoded. A segment that is no part - empty, a control character,
			 *	a stray % - ends the parts there; `whole` says whether none did
			 *
			 *	@param		{Array}		segments			The segments behind the name of the tab, as written
			 *
			 *	@return		{Object}									{ parts, words, whole }
			 */
			_decode : function( segments ) {

				const parts = [];
				const words = [];
				let whole = true;

				for( const segment of segments ) {

					let part;

					if( WORD.test( segment ) === true )
						part = segment;
					else {
						try {
							part = decodeURIComponent( segment );
						} catch(e) {
							// A hand-edited hash with a stray '%' must not abort all editor
							// initialization with decodeURIComponent()'s URIError.
							whole = false;
							break;
						}
					}

					if( part === '' || /[\u0000-\u001f\u007f]/.test( part ) === true ) {
						whole = false;
						break;
					}

					parts.push( part );
					words.push( part === segment && WORD.test( segment ) === true );
				}

				return { parts : parts, words : words, whole : whole };
			},

			/**
			 *	Read an address that is given - one that was pasted - as current() reads the hash of the bar, and say where it leads: the
			 *	panel, the tab and the parts. It takes the hash (#elements/types), the whole address of the workbench with its hash
			 *	(https://example.com/_admin/#elements/types) and the address without the hash (elements/types). It changes nothing and
			 *	asks no one: the bar, the screen and the history stay as they are. The panel and the tab are those the page has (see
			 *	_screens()), so an account is told what it may see, not what a role may
			 *
			 *	A word of an address (@new) stays a word, words[i] says so, and a key that reads like one is written %40new and is a key. The
			 *	tab is null for the screen a panel opens on, whether the address names it or not. Anything that is not an address of this
			 *	workbench is none, null: a panel or a tab the page has not, a part that cannot be read (an empty segment, a control
			 *	character, a stray %), an address longer than MAX, an address of another place, javascript: and what is no string
			 *
			 *	@param		{string}	address
			 *
			 *	@return		{Object|null}						{ panel, tab, parts, words }
			 */
			read : function( address ) {

				if( typeof address !== 'string' )
					return null;

				const typed = address.trim();
				const hash = typed.indexOf('#');

				// What stands before the hash is nothing, or the path of the workbench - with the address of this website in front, where it
				// has one: a link to another page, or to another website, is no address of this workbench. A query (?locale=en_US, which the bar shows after a change of language) is dropped: the address is what stands behind the hash
				if( hash > 0 ) {

					const front = /^(?:(https?:\/\/[^\/#?]+)\/(?:[^#?]*\/)?|(?!\/\/)\/?(?:[^#?:]*\/)?)_admin\/?(?:\?[^#]*)?$/i.exec( typed.slice( 0, hash ) );

					if( front === null || ( front[1] !== undefined && typeof wn.location.origin === 'string' && front[1].toLowerCase() !== wn.location.origin.toLowerCase() ) )
						return null;
				}

				const raw = hash === -1 ? typed : typed.slice( hash + 1 );

				if( raw === '' || raw.length > MAX )
					return null;

				const segments = raw.split('/');
				const screens = Nino.admin.router._screens()[segments[0]];

				if( screens === undefined )
					return null;

				if( segments.length === 1 )
					return { panel : segments[0], tab : null, parts : [], words : [] };

				const at = screens.findIndex( function( entry ) { return entry.tab === segments[1] } );

				if( at === -1 )
					return null;

				const decoded = Nino.admin.router._decode( segments.slice(2) );

				if( decoded.whole === false )
					return null;

				return { panel : segments[0], tab : at === 0 ? null : segments[1], parts : decoded.parts, words : decoded.words };
			},

			/**
			 *	Whether `panel` is the tab currently on screen
			 *
			 *	@param		{string}	panel
			 *
			 *	@return		{boolean}
			 */
			isActive : function( panel ) {
				return Nino.admin.router.exists( panel ) && dc.getElementById('admin-page-wrap').classList.contains( 'show-'+ panel );
			},

			/**
			 *	The hash of a screen and a state of it: #panel for the panel's own
			 *	screen as it starts, #panel/tab for another, and the parts behind
			 *	the name of the tab. Written here and nowhere else
			 *
			 *	@param		{string}	screen				The uri of the panel, or of its tab
			 *	@param		{Array}		[parts]				Words and keys
			 *
			 *	@return		{string}
			 */
			_hash : function( screen, parts ) {

				const router = Nino.admin.router;
				const at = router._locate( screen );
				const rest = ( parts || [] ).map( router._segment );

				// A screen the page has not has no address of a panel: it is written as it is named
				if( at === null )
					return '#'+ [ screen ].concat( rest ).join('/');

				return '#'+ ( rest.length === 0 && at.first === true ? [ at.panel ] : [ at.panel, at.tab ].concat( rest ) ).join('/');
			},

			/**
			 *	The address a level has, for a link that opens it: the same hash
			 *	go() and set() write. A row that opens an account or a list of texts
			 *	is a link with this for its href, so that the address can be copied
			 *	and opened in a tab of its own, and says where it goes
			 *
			 *	@param		{string}	panel
			 *	@param		{Array}		[parts]
			 *
			 *	@return		{string}
			 */
			href : function( panel, parts ) {
				return Nino.admin.router._hash( panel, parts );
			},

			/**
			 *	Go to a screen and a state of it the way the address bar does: the address is written into the location, so that the
			 *	browser's own change of it is what the shell answers - the panel or the tab is shown, and a form that holds unsaved input
			 *	asks first (see Nino.admin.dirty.guard()). The address is the one href() makes. go() and set() are for a panel that tells
			 *	the address of the screen it is on (they write nothing for another panel), this is for a place that takes the person
			 *	elsewhere - the palette
			 *
			 *	@param		{string}	screen				The uri of the panel, or of its tab
			 *	@param		{Array}		[parts]				Words and keys
			 *
			 *	@return		void
			 */
			open : function( screen, parts ) {
				wn.location.hash = Nino.admin.router.href( screen, parts );
			},

			/**
			 *	Write #panel/part/part/... into the address: replacing the entry
			 *	the browser is on - or adding one, when the shell flagged the
			 *	switch in progress as the person's own move (the one-shot _push)
			 *	- a no-op while `panel` isn't the currently visible tab (see
			 *	class docblock) and when the address already says it
			 *
			 *	@param		{string}	panel
			 *	@param		{Array}		[parts]
			 *
			 *	@return		void
			 */
			set : function( panel, parts ) {

				if( Nino.admin.router.isActive( panel ) === false )
					return;

				const hash = Nino.admin.router._hash( panel, parts );
				if( wn.location.hash === hash )
					return;

				const push = Nino.admin.router._push === true;
				Nino.admin.router._push = false;

				if( Nino.admin.router._holdsAddress() === true )
					return;

				Nino.admin.router._write( push, hash );
			},

			/**
			 *	A move the person made inside a panel - a row opened, a back
			 *	link, the next element: a new entry for Back to return to. The
			 *	same no-op rules as set(), so asking for the address the bar
			 *	already shows (a level followed from the hash, a restore after
			 *	a reload) adds nothing. Called before the panel's own set(), which
			 *	then finds the address true
			 *
			 *	@param		{string}	panel
			 *	@param		{Array}		[parts]
			 *
			 *	@return		void
			 */
			go : function( panel, parts ) {

				if( Nino.admin.router.isActive( panel ) === false )
					return;

				const hash = Nino.admin.router._hash( panel, parts );
				if( wn.location.hash !== hash && Nino.admin.router._holdsAddress() === false )
					Nino.admin.router._write( true, hash );
			},

			/**
			 *	Say whose the entry of the history is that the browser is on - the screen of a panel that made it for a thing it opens (a record) -, so that the entry
			 *	is known as that panel's after a reload, Back and Forward, which the browser keeps the state of the entry through. A panel that closes the thing asks
			 *	marked(), and takes an entry that it made off the history by the history, and writes over one that it did not
			 *
			 *	@param		{string}	name					The screen of the panel
			 *
			 *	@return		void
			 */
			mark : function( name ) {

				const index = Nino.admin.router._stateIndex();

				if( index === null || typeof wn.history.replaceState !== 'function' )
					return;

				wn.history.replaceState( { nino : index, mark : String( name ) }, '' );
			},

			/**
			 *	The mark of the entry the browser is on (see mark()), '' where it has none
			 *
			 *	@return		{string}
			 */
			marked : function() {

				const state = wn.history.state;

				return state !== null && typeof state === 'object' && typeof state.mark === 'string' ? state.mark : '';
			},

			/**
			 *	The number of the entry of the history the browser is on, null before the shell has started. A panel that adds an entry for a
			 *	thing it opens - a record - asks it before and after, to know whether the move was written as an entry (see go()) and, when it
			 *	closes the thing, whether the entry is still the one it made, which Back takes it off by
			 *
			 *	@return		{number|null}
			 */
			position : function() {
				return Nino.admin.router._index;
			},

			/**
			 *	Write the address: a new entry or over the one the browser is on,
			 *	either way numbered
			 *
			 *	@param		{boolean}	push
			 *	@param		{string}	hash
			 *
			 *	@return		void
			 */
			_write : function( push, hash ) {

				const router = Nino.admin.router;
				const index = ( router._index ?? 0 ) + ( push === true ? 1 : 0 );
				// A mark that a panel put on the entry (see mark()) is the entry's as long as it is the same entry: written over, it keeps it
				const held = push !== true && wn.history.state !== null && typeof wn.history.state === 'object' && typeof wn.history.state.mark === 'string' ? { mark : wn.history.state.mark } : {};

				wn.history[ push === true ? 'pushState' : 'replaceState' ]( Object.assign( { nino : index }, held ), '', hash );

				router._index = index;
				router._settled = index;

				Nino.admin.palette.visit( push !== true );
			},

			/**
			 *	The number the entry the browser is on carries, or null where it
			 *	has none
			 *
			 *	@return		{number|null}
			 */
			_stateIndex : function() {
				const state = wn.history.state;
				return state !== null && typeof state === 'object' && Number.isInteger( state.nino ) === true ? state.nino : null;
			},

			/**
			 *	Whether a traversal the shell asked for is still on its way, so
			 *	that a write would land on the entry the browser is leaving. One
			 *	that has arrived is over
			 *
			 *	@return		{boolean}
			 */
			_holdsAddress : function() {

				const router = Nino.admin.router;

				if( router._undoing === null )
					return false;

				if( router._stateIndex() !== router._undoing.index )
					return true;

				router._index = router._settled = router._undoing.index;
				router._undoing = null;

				return false;
			},

			/**
			 *	Take the entries as they are when the shell starts: the one the
			 *	page was loaded on is numbered if it was not, so that a step back
			 *	to it can be measured
			 *
			 *	@return		void
			 */
			start : function() {

				const router = Nino.admin.router;
				const index = router._stateIndex();

				router._index = index ?? 0;
				router._settled = router._index;

				if( index === null && typeof wn.history.replaceState === 'function' )
					wn.history.replaceState( { nino : 0 }, '' );
			},

			/**
			 *	The browser stepped through its history: a hashchange. Works out how
			 *	many entries it moved - by the numbers the entries carry - and holds
			 *	that as the step being answered while the panels follow the address
			 *	(see leave()). The traversal that takes a refused step back is
			 *	recognised and ignored. Returns whether the panels are to follow
			 *
			 *	@return		{boolean}
			 */
			arrive : function() {

				const router = Nino.admin.router;
				const to = router._stateIndex();

				if( router._undoing !== null ) {

					if( to !== router._undoing.index )
						return false;

					router._index = router._settled = to;
					router._undoing = null;
					router._step = null;

					return false;
				}

				// The browser made this entry (an address typed, a link followed):
				// it comes after the one the page was on
				if( to === null ) {
					router._index = ( router._index ?? 0 ) + 1;

					if( typeof wn.history.replaceState === 'function' )
						wn.history.replaceState( { nino : router._index }, '' );

					router._step = null;
					router._settled = router._index;

					return true;
				}

				const from = router._settled;

				router._step = from !== null && to !== from ? { delta : to - from, from : from } : null;
				router._index = router._settled = to;

				return true;
			},

			/**
			 *	Take the step being answered back, if it can be measured: the
			 *	browser has moved to another entry, and the screen did not follow.
			 *	history.go() puts it back on the entry the screen is true to,
			 *	rather than a write that would lay the form's address over the entry
			 *	the browser has just stepped to. The hashchange this causes is
			 *	ignored (see arrive())
			 *
			 *	@param		{Object|null}	step			{ delta, from }, as held in _step
			 *
			 *	@return		{boolean}									Whether the history is being put back
			 */
			_undo : function( step ) {

				const router = Nino.admin.router;

				if( step === null || step === undefined || router._undoing !== null || typeof wn.history.go !== 'function' )
					return false;

				router._undoing = { index : step.from };

				// A traversal that never arrives must not keep the address shut
				if( typeof wn.setTimeout === 'function' )
					wn.setTimeout( function() {
						if( router._undoing !== null && router._undoing.index === step.from )
							router._undoing = null;
					}, 1500 );

				wn.history.go( -step.delta );

				return true;
			},

			/**
			 *	A panel will not follow the address (a save is running): the step
			 *	through the history that brought it here is taken back
			 *
			 *	@return		{boolean}
			 */
			refuse : function() {
				return Nino.admin.router._undo( Nino.admin.router._step );
			},

			/**
			 *	A panel follows the address to another level (see showCurrent()
			 *	of the drill-down panels) - a step through the browser's history
			 *	changed the bar and nothing else. Leaving a form that holds
			 *	input nobody saved asks first, as its back link does (see
			 *	Nino.admin.dirty.guard()); a Cancel puts the address back to what
			 *	the screen shows - by taking the step through the history back
			 *	where it can be measured (see _undo()), and by `resync`, which shows
			 *	the level in memory again
			 *
			 *	@param		{Array}			names				The dirty entries the form answers to
			 *	@param		{boolean}		leaving			A form is on screen and the move leaves it
			 *	@param		{Function}	proceed			Shows the level the address names
			 *	@param		{Function}	resync			Shows the level in memory again, writing it into the address
			 *
			 *	@return		void
			 */
			leave : function( names, leaving, proceed, resync ) {

				// The step through the history that is being answered now: the
				// question may stay open after the hashchange that carries it is over
				const step = Nino.admin.router._step;

				// A move that is not made - Cancel, a Save that failed, a form brought
				// on screen as it stands - puts the history back where the screen is
				const refuse = function() {
					Nino.admin.router._undo( step );
					resync();
				};

				if( Nino.admin.router._keep === true ) {
					refuse();
					return;
				}

				if( leaving === true && typeof Nino.admin.dirty === 'object' ) {
					Nino.admin.dirty.guard( names, proceed, refuse );
					return;
				}

				proceed();
			},

			/**
			 *	The shell's own write, after a panel or a tab was opened: its
			 *	name and nothing behind it, unless the hash already names it.
			 *
			 *	A panel that keeps drill-down state writes the hash itself, with
			 *	the parts that state needs (see set() and Elements' showCurrent()).
			 *	The others never wrote it at all, so the address kept naming
			 *	whatever panel had last written - open Images, then Routes, and
			 *	the bar still said #images, and a reload went back to Images.
			 *	Asked after the panel's own showCurrent() ran, so a panel that
			 *	wrote a deeper address keeps it: this only fills the silence
			 *
			 *	@param		{string}	name					A panel or one of its tabs
			 *
			 *	@return		void
			 */
			settle : function( name ) {

				const current = Nino.admin.router.current();

				if( current.panel !== name || current.known === false )
					Nino.admin.router.set( name, [] );
			},

			/**
			 *	Put the address back where it stood before a move that was not
			 *	made: the entry the browser is on, which an address typed or a link
			 *	followed has just made, is written over by the address it replaced -
			 *	exactly, with the levels the panel was on. Where there was none (a
			 *	page opened with no address) it is the shell's own, the panel's name
			 *	(see settle())
			 *
			 *	@param		{string}	was						The address that was replaced, with its #, or ''
			 *	@param		{string}	name					The panel or tab on screen
			 *
			 *	@return		void
			 */
			restore : function( was, name ) {

				const router = Nino.admin.router;

				if( typeof was !== 'string' || was === '' )
					router.settle( name );
				else if( wn.location.hash !== was && router._holdsAddress() === false )
					router._write( false, was );
			},
		},

		// The counters behind touch() and stamp(): one for each kind of data the
		// panels write, none of them ever lower than it was
		_stamps : { templates : 0, texts : 0, elements : 0, slots : 0, routes : 0, navigations : 0 },

		// The channel touch() tells the other windows of this installation on,
		// opened by the first touch and kept (see _broadcast())
		_channel : null,

		/**
		 *	Say that data of a kind was written. A panel that writes something
		 *	another panel shows calls this after the write has succeeded - a
		 *	page-*.tpl the Builder created is the templates, a key is texts, an
		 *	element or a type is elements, an image slot is slots, a page is
		 *	routes and a menu is navigations - and the other panel finds out
		 *	when it is shown again, by comparing the stamp it was loaded with to
		 *	the one the kind has by then (see stamp(), and the stamps option of
		 *	Nino.adminUi.panel()). A counter and a comparison: nothing is
		 *	listening in the page, nothing is told, and a panel nobody opens
		 *	costs nothing. A window next to the page is told, on a channel (see
		 *	_broadcast()): the follow window loads the website anew.
		 *	A kind that is not in the list is nobody's, and is ignored
		 *
		 *	@param		{string}	topic					templates, texts, elements, slots, routes or navigations
		 *	@param		{string}	[uri]					The address of the page the write was about, where the writer knows it: a path of the website, which starts with a slash
		 *
		 *	@return		void
		 */
		touch : function( topic, uri ) {
			if( Object.prototype.hasOwnProperty.call( Nino.admin._stamps, topic ) === false )
				return;

			Nino.admin._stamps[topic]++;
			Nino.admin._broadcast( topic, uri );
		},

		/**
		 *	Tell the other windows of this installation that data of a kind was
		 *	written: { kind, uri, at } on the channel 'nino-admin:' and the
		 *	directory the installation is in (data-dir of the shell, empty at the
		 *	root), so that two installations on one origin do not hear each
		 *	other. A uri is the address of a page and carries only if it is a
		 *	string that starts with a slash, otherwise it is null. A browser
		 *	without BroadcastChannel tells nobody, and nothing throws: the
		 *	stamps are what a page keeps, this is for the window beside it
		 *
		 *	@param		{string}	kind
		 *	@param		{*}				uri
		 *
		 *	@return		void
		 */
		_broadcast : function( kind, uri ) {
			try {
				if( Nino.admin._channel === null ) {
					if( typeof wn.BroadcastChannel !== 'function' )
						return;
					const wrap = dc.getElementById('admin-page-wrap');
					const dir = wrap !== null && wrap !== undefined && wrap.dataset !== undefined && typeof wrap.dataset.dir === 'string' ? wrap.dataset.dir : '';
					Nino.admin._channel = new wn.BroadcastChannel( 'nino-admin:'+ dir );
				}
				Nino.admin._channel.postMessage( { kind : kind, uri : typeof uri === 'string' && uri.charAt(0) === '/' ? uri : null, at : Date.now() } );
			}
			catch( e ) {
				// A channel that cannot be opened or written to is a window that is not told
			}
		},

		/**
		 *	How often data of a kind was written since the page was loaded: what
		 *	a panel remembers when it reads that data, to know at its next
		 *	showing whether it is still what the server holds. It says nothing
		 *	else - not who wrote, not what - and compares by being unequal.
		 *	A kind that is not in the list reads 0
		 *
		 *	@param		{string}	topic					The same names touch() has
		 *
		 *	@return		{number}
		 */
		stamp : function( topic ) {
			return Object.prototype.hasOwnProperty.call( Nino.admin._stamps, topic ) === true ? Nino.admin._stamps[topic] : 0;
		},

		/**
		 *	The language the workbench edits content in - the one source of it:
		 *	Elements, Text and the Keys tab read it and set it, and the choice in
		 *	the account area of the rail (#admin-worklocale) is the same value. It
		 *	is not the language of the interface, which the picker of the settings
		 *	menu sets and the page is rendered in (Admin::sessionLocale()). It starts as
		 *	the language the project's own words are in (the native one), and the
		 *	server holds it for the session (POST admin/locale), so it survives a
		 *	reload
		 *
		 *	A view that shows what depends on the language follows it: it registers
		 *	under the name of its entry of the registry of unsaved input
		 *	(follow()) and draws again when the language moves, whoever moved it.
		 *	The choice in the rail asks about the unsaved input of those views first
		 *	(choose())
		 */
		workLocale : {

			current : null,

			// The native language of the project, which is where it starts and the one that needs no badge
			native : '',

			// [ { locale, name, active } ], the languages the workbench can work in: the website's own and those that have a text file
			locales : [],

			// [ { name, handler } ] in the order they registered
			_followers : [],

			// The names of the views that hold content of one language and do not follow it (bind())
			_bound : [],

			/**
			 *	Read what the shell rendered (the data of #admin-page-wrap) and wire the
			 *	choice in the rail: one select at its foot and one in the
			 *	account menu, of which the stylesheet shows the one that fits the
			 *	rail's state. The server renders them only for a project of more
			 *	than one language
			 *
			 *	@return		void
			 */
			init : function() {

				const wrap = dc.getElementById('admin-page-wrap');

				if( wrap === null || wrap === undefined || wrap.dataset === undefined || typeof wrap.dataset.locales !== 'string' )
					return;

				let list = [];
				try {
					list = JSON.parse( wrap.dataset.locales );
				}
				catch( error ) {
					list = [];
				}

				Nino.admin.workLocale.locales	= Array.isArray( list ) === true ? list.filter( function( entry ) { return entry !== null && typeof entry === 'object' && typeof entry.locale === 'string' } ) : [];
				Nino.admin.workLocale.native	= String( wrap.dataset.nativeLocale ?? '' );
				Nino.admin.workLocale.current	= String( wrap.dataset.workLocale ?? '' ) || Nino.admin.workLocale.native;

				const names = {};
				Nino.admin.workLocale.locales.forEach( function( entry ) { names[entry.locale] = String( entry.name ?? '' ) } );
				Nino.adminUi.locales = { native : Nino.admin.workLocale.native, names : names };

				const codes = Nino.admin.workLocale.locales.map( function( entry ) { return entry.locale } );

				dc.querySelectorAll('select[data-worklocale]').forEach( function( select ) {

					Nino.admin.workLocale.locales.forEach( function( entry ) {
						select.appendChild( Nino.adminUi.localeOption( entry.locale, codes, entry.active === false ? [ entry.locale ] : [], Nino.admin.workLocale.current ) );
					} );

					select.value = Nino.admin.workLocale.current;
					select.addEventListener( 'change', function() { Nino.admin.workLocale.choose( select.value ) } );
				} );
			},

			/**
			 *	A view that follows the language: handler( locale ) is called whenever
			 *	the language moved - by the rail, by a select of a panel, by whatever
			 *	called set() - after current has the new value. A view that is not on
			 *	screen only has to note it: the next time it is drawn it reads current
			 *
			 *	@param		{string|null}	name				The name the view is registered under in the registry of unsaved input (dirty.register()), which is what the question before a change in the rail asks about; null for a view that holds nothing the language touches
			 *	@param		{Function}	handler
			 *
			 *	@return		void
			 */
			follow : function( name, handler ) {
				Nino.admin.workLocale._followers.push( { name : name, handler : handler } );
			},

			/**
			 *	A view that writes content in one language and cannot draw another without
			 *	being opened anew - one that does not follow() - says so under its name in the
			 *	registry of unsaved input. The choice in the rail then asks about its unsaved
			 *	input too, and while it is on screen the page is loaded anew in the language
			 *	chosen (the hash stays, as at a change of the interface language), so that the
			 *	view is never left showing one language and writing another. Loading it anew
			 *	is the one thing the shell can do for a view whose drawing it does not know
			 *
			 *	@param		{string}		name				The name of its entry of the registry of unsaved input, which is also the name of its panel
			 *
			 *	@return		void
			 */
			bind : function( name ) {
				Nino.admin.workLocale._bound.push( name );
			},

			/**
			 *	The choice in the rail. It asks first when a view that follows the
			 *	language holds unsaved input - Save, Discard or Cancel, as every exit
			 *	of the workbench does (dirty.guard()). Cancel keeps the language, and the
			 *	rail shows it again. Discard throws the input away and the language
			 *	moves: the form that was open stays open and is drawn again in the new
			 *	language, from what is saved, by the view that follows - it is not
			 *	closed, which is what a move to another panel does. A view that
			 *	is bound to a language (bind()) is asked about as well and, on screen,
			 *	loaded anew. While a view that follows is saving, the choice is not
			 *	taken, and says so
			 *
			 *	@param		{string}	locale
			 *
			 *	@return		void
			 */
			choose : function( locale ) {

				const names = Nino.admin.workLocale._followers.map( function( follower ) { return follower.name } ).filter( function( name ) { return name !== null } ).concat( Nino.admin.workLocale._bound );

				if( locale === Nino.admin.workLocale.current || Nino.admin.workLocale.locales.some( function( entry ) { return entry.locale === locale } ) === false ) {
					Nino.admin.workLocale._show();
					return;
				}

				// A save is running in a view that follows: the question would end in a save that is not
				// made twice, and the language would stay without a word. It is said, and the choice is not taken
				if( names.some( function( name ) {
					const entry = Nino.admin.dirty._entries[name];
					return entry !== undefined && typeof entry.saving === 'function' && entry.saving() === true;
				} ) === true ) {
					Nino.admin.workLocale._show();
					Nino.adminUi.say( Nino.content.getText('/_admin/common/msg/worklocale-busy'), { kind : 'info' } );
					return;
				}

				// A view that is bound to a language and on screen is drawn anew by loading the page: the server has the new language first
				const reloads = Nino.admin.workLocale._bound.indexOf( Nino.admin.router.current().panel ) !== -1;

				Nino.admin.dirty.guard( names, function() {

					if( reloads === true ) {
						Nino.adminUi.api.call( 'admin/locale', { locale : locale }, function() { wn.location.reload() } );
						return;
					}

					Nino.admin.workLocale.set( locale );
				}, Nino.admin.workLocale._show, reloads );
			},

			/**
			 *	Change the language: what a panel's own select does, and the rail's
			 *	after its question. The server is told (fire and forget, nothing in the
			 *	UI depends on the answer), the rail shows it and the views that follow
			 *	draw it
			 *
			 *	@param		{string}	locale
			 *
			 *	@return		void
			 */
			set : function( locale ) {

				if( typeof locale !== 'string' || locale === '' || locale === Nino.admin.workLocale.current )
					return;

				Nino.admin.workLocale._apply( locale );
				Nino.adminUi.api.call( 'admin/locale', { locale : locale }, function() {} );
			},

			/**
			 *	Move the language without telling the server: the rail, the views that
			 *	follow. For the caller that has told the server itself
			 *
			 *	@param		{string}	locale
			 *
			 *	@return		void
			 */
			_apply : function( locale ) {

				Nino.admin.workLocale.current = locale;
				Nino.admin.workLocale._show();
				Nino.admin.workLocale._followers.slice().forEach( function( follower ) { follower.handler( locale ) } );
			},

			/**
			 *	Show the language the rail's selects hold
			 *
			 *	@return		void
			 */
			_show : function() {
				dc.querySelectorAll('select[data-worklocale]').forEach( function( select ) { select.value = Nino.admin.workLocale.current ?? '' } );
			},
		},

		/**
		 *	The name the catalogue's Builder still writes the language by
		 *	(features/Builder/assets/admin.js sets .current after it has posted
		 *	admin/locale itself). It is no second source: the assignment moves the
		 *	one (workLocale), so the rail and the views that follow it agree with the
		 *	Builder. A deliberate bridge for a catalogue that is released after the
		 *	kernel, measured by the Builder's switch of its page language moving the
		 *	rail's select; it goes with the Builder's own change to workLocale.set()
		 */
		sessionLocale : {

			get current() {
				return Nino.admin.workLocale.current;
			},

			set current( locale ) {
				if( locale !== Nino.admin.workLocale.current )
					Nino.admin.workLocale._apply( locale );
			},
		},

		/**
		 *	The "?" at the end of a pane's head (see Panels::panesHtml()): the
		 *	panel's manual, in a dialog. The button names its pane in
		 *	data-manual, and one listener on the content wrapper answers every
		 *	one of them - the panes the server rendered and the row a pane
		 *	keeps its "?" in alike, whatever a panel's script draws or empties
		 *	beside it. What the manual says is asked for when the button is
		 *	pressed (POST admin/manual): it is the panel's own words or a
		 *	feature's manifest, and nothing needs them before somebody asks.
		 *	Nino.adminUi.manual() draws the answer and Nino.adminUi.manualDialog()
		 *	holds it, which takes the focus into the dialog and gives it back to
		 *	the button when it is closed. A manual that cannot be had is told in
		 *	the same dialog
		 */
		manual : {

			// The request is out: a button pressed twice is one question
			_asking : false,

			/**
			 *	Wire the page: one listener for every "?"
			 *
			 *	@return		void
			 */
			init : function() {

				const wrap = dc.getElementById('admin-content-wrap');

				if( wrap === null || wrap === undefined )
					return;

				wrap.addEventListener( 'click', function( ev ) {

					const button = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('[data-manual]') : null;

					if( button !== null && button !== undefined )
						Nino.admin.manual.open( button.dataset.manual, button );
				} );
			},

			/**
			 *	Ask for a pane's manual and show it
			 *
			 *	@param		{string}		panel					The pane's name
			 *	@param		{Element}		[opener]			The button that asked, which gets the focus back
			 *
			 *	@return		void
			 */
			open : function( panel, opener ) {

				if( Nino.admin.manual._asking === true )
					return;

				Nino.admin.manual._asking = true;

				Nino.adminUi.api.call( 'admin/manual', { panel : panel }, function( status, response ) {

					Nino.admin.manual._asking = false;

					const answered = status === 200 && response !== null && typeof response === 'object';
					const prose		 = answered === true && typeof response.text === 'string' ? response.text : '';
					const content	 = answered === false ? null : Nino.adminUi.manual( prose !== '' ? prose : response.sections, {
						none	: response.none,
						named	: response.words === true ? Nino.adminUi.slugLabel : undefined,
					} );

					// Where there is no manual to draw - the request failed (a feature
					// that dropped its manual since the page was drawn is refused with a
					// code that has its words), or the answer holds nothing - the dialog
					// says so in a line
					const line = dc.createElement('p');
					line.className = 'nino-admin-error';
					line.textContent = answered === true ? Nino.content.getText('/_admin/common/notice/manual') : Nino.adminUi.api.errorText( status, response, '/_admin/common/error/manual' );

					Nino.adminUi.manualDialog(
						answered === true ? Nino.adminUi.text( response.title ) : Nino.content.getText('/_admin/common/label/manual'),
						content ?? line,
						opener
					);
				} );
			},
		},

		/**
		 *	Unsaved input, and the questions asked before it is lost. A panel
		 *	that keeps a form registers itself here and says when that form
		 *	holds something nobody has saved; the shell asks Save, Discard or
		 *	Cancel before anything it does would throw that away - leaving by
		 *	logout, the interface language, a back link, a move through the
		 *	rail - and the browser asks before the page itself goes
		 *	(beforeunload). A panel that does not register is simply not asked
		 *	about: the registration is opt-in, and a panel guards its own exits
		 *	(a link to another record, a reload) with guard().
		 *
		 *	A name is the panel's or the tab's uri, the id of its pane without
		 *	the admin-content- or admin-tab- in front. An entry is
		 *	{ isDirty(), save( done ), discard(), bar(), shortcut }: save() reports with
		 *	done( true ) or done( false ) on every way it can end, discard()
		 *	forgets the input (the form is about to be left or drawn again; the
		 *	fields of a watched form are put back, see watchForm()), bar()
		 *	answers the action bar that carries the marker, if the first one in
		 *	the pane is not it. The rail leaves a pane standing in memory, so a
		 *	Discard there is followed by the back link of the form: the shell
		 *	presses it (see _close()). shortcut is what Ctrl+S or Cmd+S does in
		 *	the pane, see shortcut().
		 *
		 *	Every listener is installed by init(), from onReady(): a shell
		 *	script loaded without a dom (a test's first context) has none.
		 */
		dirty : {

			// name -> entry
			_entries : {},
			// watchForm(): name -> the function that answers its form, and what
			// that form held when snapshot() last looked
			_forms : {},
			_baseline : {},
			// name -> the marker span in its action bar
			_marks : {},
			// A question is open: a second click on the same exit is the same click
			_asking : false,
			// How many Saves answered to a question are running. A save that needs
			// to ask about something of its own (an Element Types save drops the
			// element form next door) is let through to ask - a second click is
			// not, so it is only here that a question may be asked while one stands
			_saving : 0,
			// An entry's save() is being called right now: a guard() that comes
			// from inside it is the save asking, any other while a Save runs
			// (a back link, the logout, the language picker) is a stray click
			_inSave : false,
			// A failed Save of a nested question has brought its form on screen;
			// the Save around it need not bring its own over it
			_failShown : false,
			// The page is on its way out and has decided what to do with its input
			_leaving : false,
			// Whether the browser's own question is installed (see _sync())
			_unload : false,
			_frame : false,
			// A back link that was asked about and may now go through
			_bypass : null,
			// Set by init(): bring the panel or tab that owns a name on screen
			_show : null,
			// The timer that takes _leaving back if the page is still here
			_stayTimer : null,

			/**
			 *	Register a panel or a tab for the questions asked before unsaved
			 *	input is lost, under its name (its uri). An entry registered under
			 *	a name that is registered already replaces it
			 *
			 *	@param		{string}		name
			 *	@param		{Object}		entry				{ isDirty, save, discard, bar, shortcut }
			 *
			 *	@return		void
			 */
			register : function( name, entry ) {
				Nino.admin.dirty._entries[name] = entry;
			},

			/**
			 *	The entry registered under a name, as register() or watchForm() put
			 *	it there: a tab that shows two views under its one name - a record
			 *	and a form beside it - registers an entry that hands on to the entry
			 *	of whichever of them is on screen
			 *
			 *	@param		{string}		name
			 *
			 *	@return		{Object|null}						null where nothing is registered under the name
			 */
			entry : function( name ) {
				return Nino.admin.dirty._entries[name] ?? null;
			},

			/**
			 *	The registered names in scope that hold unsaved input
			 *
			 *	@param		{Array|null}	[names]			null for every entry
			 *
			 *	@return		{Array<string>}
			 */
			dirtyNames : function( names ) {
				const entries = Nino.admin.dirty._entries;
				return ( Array.isArray( names ) === true ? names : Object.keys( entries ) ).filter( function( name ) {
					return entries[name] !== undefined && entries[name].isDirty() === true;
				} );
			},

			/**
			 *	Whether anything in scope holds unsaved input
			 *
			 *	@param		{Array|null}	[names]			The names to ask about, null for every entry
			 *
			 *	@return		{boolean}
			 */
			isDirty : function( names ) {
				return Nino.admin.dirty.dirtyNames( names ).length > 0;
			},

			/**
			 *	Run proceed() - but ask first when something in scope is unsaved.
			 *	Save runs the entries in order and goes on only when every one
			 *	reports ok; the first that does not is brought on screen with
			 *	its errors and nothing goes on. Discard lets every entry forget
			 *	and goes on. Cancel, and a Save that failed, call onCancel() so
			 *	that whatever started this (a select, a checkbox) can undo
			 *	itself. While a question is open, further calls are ignored - and
			 *	call onCancel() too - except from inside a Save the question itself
			 *	started, which may have one of its own; of two failed Saves only the
			 *	innermost is brought on screen. A save() that throws ends the
			 *	question and the Save, and the error goes on up
			 *
			 *	@param		{Array|null}	names				The entries the exit would lose, null for all
			 *	@param		{Function}		proceed			Called with the answer - 'save' or 'discard' - where a question was asked, with nothing where there was none
			 *	@param		{Function}		[onCancel]
			 *	@param		{boolean}			[leaves]		proceed() leaves the page at once, so the browser has nothing to ask
			 *
			 *	@return		void
			 */
			guard : function( names, proceed, onCancel, leaves ) {

				const open = Nino.admin.dirty.dirtyNames( names );

				if( open.length === 0 ) {
					proceed();
					return;
				}

				// A question asked from inside a Save of the one standing
				const nested = Nino.admin.dirty._asking === true;

				const cancel = function() {
					if( typeof onCancel === 'function' )
						onCancel();
				};

				// Ignored - whatever started this undoes itself (a select goes back)
				if( nested === true && ( Nino.admin.dirty._saving === 0 || Nino.admin.dirty._inSave !== true ) ) {
					cancel();
					return;
				}

				// Every way on ends here: the question is over, the markers follow
				const go = function( answered ) {
					Nino.admin.dirty._asking = nested;
					if( nested === false )
						Nino.admin.dirty._leaving = leaves === true;
					Nino.admin.dirty.refresh();
					proceed( answered );
					// An exit that does not happen (another script's own question keeps
					// the page, the language change is refused) must not leave the
					// browser's protection off
					if( nested === false && leaves === true && typeof wn.setTimeout === 'function' ) {
						wn.clearTimeout( Nino.admin.dirty._stayTimer );
						Nino.admin.dirty._stayTimer = wn.setTimeout( Nino.admin.dirty._stay, 10000 );
					}
				};

				// An entry that cannot save offers nothing to save
				// Cancel, Discard (both go back: `back`) at the left and at the far right Save - the order of every dialog of the workbench
				const choices = [
					{ value : 'discard', label : Nino.content.getText('/_admin/common/label/discard'), kind : 'danger', back : true },
					{ value : 'cancel', label : Nino.content.getText('/_admin/common/label/cancel'), kind : 'secondary' },
				];
				if( open.every( function( name ) { return typeof Nino.admin.dirty._entries[name].save === 'function' } ) === true )
					choices.push( { value : 'save', label : Nino.content.getText('/_admin/common/label/save'), kind : 'primary' } );

				Nino.admin.dirty._asking = true;

				const asked = Nino.adminUi.choiceDialog( {
					title		: Nino.content.getText('/_admin/common/dirty/title'),
					message	: Nino.content.getText('/_admin/common/confirm/unsaved'),
					choices	: choices,
					// Input in a record that stands open is asked about on top of it; over any other dialog everything is as it was without the record
					nested	: Nino.adminUi._choiceStack.length === 1 && String( Nino.adminUi._choiceStack[0].className ).split(' ').indexOf('nino-admin-record') !== -1,
					onChoose : function( value ) {

						if( value === 'discard' ) {
							open.forEach( function( name ) {
								if( typeof Nino.admin.dirty._entries[name].discard === 'function' )
									Nino.admin.dirty._entries[name].discard();
							} );
							go('discard');
							return;
						}

						if( value !== 'save' ) {
							Nino.admin.dirty._asking = nested;
							cancel();
							return;
						}

						let at = 0;
						let running = true;
						Nino.admin.dirty._saving++;

						// Once, whichever way this Save ends - also when a save() throws
						const stop = function() {
							if( running === false )
								return false;
							running = false;
							Nino.admin.dirty._saving--;
							return true;
						};

						const next = function() {

							if( at >= open.length ) {
								stop();
								go('save');
								return;
							}

							const name = open[at++];
							const was = Nino.admin.dirty._inSave;
							Nino.admin.dirty._inSave = true;
							try {
								Nino.admin.dirty._entries[name].save( function( ok ) {
									if( ok === true ) {
										next();
										return;
									}
									stop();
									Nino.admin.dirty._asking = nested;
									if( Nino.admin.dirty._failShown === false && typeof Nino.admin.dirty._show === 'function' ) {
										Nino.admin.dirty._show( name );
										Nino.admin.dirty._focusProblem( name );
									}
									Nino.admin.dirty._failShown = Nino.admin.dirty._saving > 0;
									Nino.admin.dirty.refresh();
									cancel();
								} );
							}
							catch( error ) {
								// Not swallowed - but the exits must not stay shut
								if( stop() === true ) {
									Nino.admin.dirty._asking = nested;
									cancel();
								}
								throw error;
							}
							finally {
								Nino.admin.dirty._inSave = was;
							}
						};
						next();
					},
				} );

				// A question that could not be opened is not one that is waiting
				if( asked === false ) {
					Nino.admin.dirty._asking = nested;
					cancel();
				}
			},

			/**
			 *	Put the focus on the first field a refused Save marked invalid in
			 *	a pane. The Save asked for it while the pane was still hidden, where
			 *	a focus does nothing; it is asked for again once the pane is shown
			 *
			 *	@param		{string}		name
			 *
			 *	@return		void
			 */
			_focusProblem : function( name ) {

				const pane = dc.getElementById( 'admin-tab-'+ name ) ?? dc.getElementById( 'admin-content-'+ name );
				const field = pane === null || pane === undefined ? null : pane.querySelector('[aria-invalid="true"]');

				if( field !== null && typeof field.focus === 'function' )
					field.focus();
			},

			/**
			 *	Make the page say what is unsaved: the marker in each registered
			 *	form's action bar, and the browser's question on leaving. Cheap
			 *	enough to be asked after every input, change and click (see
			 *	init()), and by a panel at the end of its own save
			 *
			 *	@return		void
			 */
			refresh : function() {

				Object.keys( Nino.admin.dirty._entries ).forEach( function( name ) {
					Nino.admin.dirty._mark( name, Nino.admin.dirty._entries[name].isDirty() === true );
				} );

				Nino.admin.dirty._sync();
			},

			/**
			 *	Put the marker in one entry's action bar, or take it out. Not a
			 *	p and not role=status, so the phone rule that hides the status
			 *	line leaves it alone. A bar that has a status line of its own
			 *	(Nino.adminUi.status()) says "unsaved changes" there as well; the
			 *	style sheet hides the marker in it, except where the phone rule hides
			 *	that line. A bar drawn again takes a new span - the old one went
			 *	with the old bar
			 *
			 *	@param		{string}		name
			 *	@param		{boolean}		unsaved
			 *
			 *	@return		void
			 */
			_mark : function( name, unsaved ) {

				const marks = Nino.admin.dirty._marks;
				const bar = Nino.admin.dirty._bar( name );
				let span = marks[name] ?? null;

				if( bar === null ) {
					if( span !== null )
						span.hidden = true;
					return;
				}

				Nino.admin.dirty._keyed( name, bar );

				// A bar with the state badge of actionBar() says it there: one display of "unsaved changes", not a badge and a mark
				if( typeof Nino.adminUi === 'object' && Nino.adminUi.barState( bar, { dirty : unsaved } ) === true ) {
					if( span !== null )
						span.hidden = true;
					return;
				}

				if( span === null || span.parentNode !== bar ) {
					if( unsaved === false )
						return;
					span = dc.createElement('span');
					span.className = 'nino-admin-actionbar-dirty';
					span.textContent = Nino.content.getText('/_admin/common/msg/dirty');
					bar.appendChild( span );
					marks[name] = span;
				}

				span.hidden = unsaved === false;
			},

			/**
			 *	Say on the main button of an entry's bar that Ctrl+S presses it: shortcut() runs the entry's shortcut or its save(), and
			 *	the main button of the bar of the entry is the Save that does the same, so the tooltip and the key never part. An entry
			 *	that has neither is not run by the key, and its bar is left as it is - and so is the bar of an entry that says `keyed : false`
			 *	(the record that is only read: its main button is an action of its own, and Ctrl+S presses none). `keyed( bar )` answers the
			 *	button save() presses where the main button is not always that one (the view of a feature: Save only where it has settings)
			 *
			 *	@param		{string}		name
			 *	@param		{Element}		bar					The bar of the entry (_bar())
			 *
			 *	@return		void
			 */
			_keyed : function( name, bar ) {

				const entry = Nino.admin.dirty._entries[name];

				if( entry.keyed === false || ( typeof entry.save !== 'function' && ( typeof entry.shortcut !== 'object' || entry.shortcut === null ) ) )
					return;

				// `keyed` as a function names the button that save() presses (null for none): a view whose main button is not always its Save
				const main = typeof entry.keyed === 'function' ? entry.keyed( bar ) : Array.from( bar.children ).find( function( child ) { return child.classList.contains('nino-admin-btn-primary') } );

				if( main !== undefined && main !== null )
					Nino.adminUi.keys.mark( main, 'mod+s' );
			},

			/**
			 *	The action bar that carries an entry's marker: its own, else the
			 *	one in its form, else the first form bar in its pane
			 *
			 *	@param		{string}		name
			 *
			 *	@return		{Element|null}
			 */
			_bar : function( name ) {

				const entry = Nino.admin.dirty._entries[name];

				if( typeof entry.bar === 'function' )
					return entry.bar() ?? null;

				if( typeof Nino.admin.dirty._forms[name] === 'function' ) {
					const form = Nino.admin.dirty._forms[name]();
					return form === null || form === undefined ? null : form.querySelector('.nino-admin-actionbar');
				}

				const pane = dc.getElementById( 'admin-tab-'+ name ) ?? dc.getElementById( 'admin-content-'+ name );
				return pane === null || pane === undefined ? null : pane.querySelector('.nino-admin-actionbar:not(.nino-admin-list-actions)');
			},

			/**
			 *	The browser's own question when the page is closed or reloaded
			 *	with unsaved input - installed only while there is some, so a
			 *	clean page keeps the browser's fast back and forward
			 *
			 *	@return		void
			 */
			_sync : function() {

				const want = Nino.admin.dirty.isDirty() === true && Nino.admin.dirty._leaving === false;

				if( want === Nino.admin.dirty._unload || typeof wn.addEventListener !== 'function' )
					return;

				Nino.admin.dirty._unload = want;
				wn[want === true ? 'addEventListener' : 'removeEventListener']( 'beforeunload', Nino.admin.dirty._beforeUnload );
			},

			/**
			 *	The page is still here: whatever was leaving it did not, or it is
			 *	shown again (the browser's back). The browser's question comes back
			 *	with the input it protects
			 *
			 *	@return		void
			 */
			_stay : function() {
				Nino.admin.dirty._leaving = false;
				Nino.admin.dirty.refresh();
			},

			/**
			 *	@param		{Event}			ev
			 *
			 *	@return		void
			 */
			_beforeUnload : function( ev ) {

				if( Nino.admin.dirty._leaving === true || Nino.admin.dirty.isDirty() === false )
					return;

				ev.preventDefault();
				ev.returnValue = '';
			},

			/**
			 *	The fields of a form that hold what a person typed: not a file
			 *	input (its file is saved by its own upload), a search box (it
			 *	filters, it stores nothing), a password the browser may fill in by
			 *	itself and a field that says data-dirty="ignore" (a confirmation
			 *	typed to unlock a button is not an edit)
			 *
			 *	@param		{Element}		form
			 *
			 *	@return		{Array<Element>}
			 */
			_fieldsOf : function( form ) {
				return Array.from( form.querySelectorAll('input, textarea, select') ).filter( function( el ) {
					return el.type !== 'file' && el.type !== 'search' && el.autocomplete !== 'current-password' && ( el.dataset === undefined || el.dataset.dirty !== 'ignore' );
				} );
			},

			/**
			 *	What a form holds, as one string to compare with later: the
			 *	value of every field in it (see _fieldsOf()) - a checkbox or a
			 *	radio by its state - and the content of every rich-text field
			 *
			 *	@param		{Element}		form
			 *
			 *	@return		{string}
			 */
			_serialize : function( form ) {
				return JSON.stringify( Nino.admin.dirty._fieldsOf( form ).map( function( el ) {
					return el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value;
				} ).concat( Array.from( form.querySelectorAll('[contenteditable]') ).map( function( el ) { return el.innerHTML } ) ) );
			},

			/**
			 *	Whether a form is on screen as far as a drill-down goes: no level
			 *	above it is hidden with admin-hidden. A pane that is hidden because
			 *	another panel is open does not count - the form is still there, with
			 *	what was typed into it
			 *
			 *	@param		{Element}		form
			 *
			 *	@return		{boolean}
			 */
			_shown : function( form ) {

				for( let el = form; el !== null && el !== undefined; el = el.parentNode )
					if( el.classList !== undefined && el.classList.contains('admin-hidden') === true )
						return false;

				return true;
			},

			/**
			 *	Whether a form holds anything to type into. A panel that failed to
			 *	load writes its error into the very container that is watched; no
			 *	fields are left to have been edited, so that is not unsaved input
			 *
			 *	@param		{Element}		form
			 *
			 *	@return		{boolean}
			 */
			_hasFields : function( form ) {
				return form.querySelector('input, textarea, select, [contenteditable]') !== null;
			},

			/**
			 *	Take what a watched form holds now as what is saved - after it
			 *	was drawn, and after a save went through
			 *
			 *	@param		{string}		name
			 *
			 *	@return		void
			 */
			snapshot : function( name ) {

				const form = typeof Nino.admin.dirty._forms[name] === 'function' ? Nino.admin.dirty._forms[name]() : null;

				Nino.admin.dirty._baseline[name] = form === null || form === undefined ? undefined : Nino.admin.dirty._serialize( form );
				Nino.admin.dirty.refresh();
			},

			/**
			 *	Put a watched form back to what snapshot() saw: every field gets
			 *	the value it held then, the rich-text fields their content. A field
			 *	that changes tells its own listeners the way a person typing it back
			 *	would (an input and a change event that bubble), so that what hangs
			 *	on it - the reading aid of a number, the status line - follows. A
			 *	form that has other fields than the ones the baseline was taken of
			 *	(rows added or removed since) cannot be matched field by field and is
			 *	left as it is: whoever leaves such a form draws it again
			 *
			 *	@param		{string}		name
			 *
			 *	@return		{boolean}										Whether the fields were put back
			 */
			_restore : function( name ) {

				const form = typeof Nino.admin.dirty._forms[name] === 'function' ? Nino.admin.dirty._forms[name]() : null;
				const held = Nino.admin.dirty._baseline[name];

				if( form === null || form === undefined || held === undefined )
					return false;

				const values = JSON.parse( held );
				const fields = Nino.admin.dirty._fieldsOf( form );
				const editable = Array.from( form.querySelectorAll('[contenteditable]') );

				if( values.length !== fields.length + editable.length )
					return false;

				fields.forEach( function( el, at ) {

					const checkable = el.type === 'checkbox' || el.type === 'radio';

					if( ( checkable === true ? el.checked : el.value ) === values[at] )
						return;

					if( checkable === true )
						el.checked = values[at];
					else
						el.value = values[at];

					[ 'input', 'change' ].forEach( function( type ) {
						if( typeof el.dispatchEvent === 'function' && typeof wn.Event === 'function' )
							el.dispatchEvent( new wn.Event( type, { bubbles : true } ) );
					} );
				} );

				editable.forEach( function( el, at ) { el.innerHTML = values[fields.length + at] } );

				return true;
			},

			/**
			 *	Leave the form of an entry the way its back link leaves it: the back
			 *	link of the level that is on screen in the pane of the name (the
			 *	nearest tab, else the panel - see _owner()) is pressed, and the
			 *	panel's own handler does what it does there, which is what makes the
			 *	form be drawn again at its next opening. The question the shell asks
			 *	before a back link of a form with unsaved input is not asked: the
			 *	input was given up already. A link with data-keep-draft is not the back
			 *	link of the form - it leaves nothing - and is passed over
			 *
			 *	@param		{string}		name
			 *
			 *	@return		{boolean}										Whether there was a back link to press
			 */
			_close : function( name ) {

				const pane = dc.getElementById( 'admin-tab-'+ name ) ?? dc.getElementById( 'admin-content-'+ name );
				const link = pane === null || pane === undefined ? undefined : Array.from( pane.querySelectorAll('a.nino-admin-back-link') ).find( function( el ) {
					return el.dataset.keepDraft === undefined && Nino.admin.dirty._owner( el ) === name && Nino.admin.dirty._shown( el ) === true;
				} );

				if( link === undefined )
					return false;

				Nino.admin.dirty._bypass = link;
				try {
					link.click();
				}
				finally {
					Nino.admin.dirty._bypass = null;
				}

				return true;
			},

			/**
			 *	Register a panel whose form is plain fields: it is dirty when the
			 *	form it answers now differs from what snapshot() saw, and clean
			 *	while that form is not on screen - drawn but under a drill-down
			 *	level that is hidden (admin-hidden), or not drawn - or holds no
			 *	fields (an error message took its place). Compared when
			 *	asked, not on every key. Its discard() puts the fields back to what
			 *	snapshot() saw (see _restore()) and takes the form as it stands for
			 *	saved, so that what is typed is gone from the controls whatever the
			 *	exit does next; a form that has other fields now than it had then
			 *	is only taken for saved, and its exit leaves or draws it again
			 *
			 *	@param		{string}		name
			 *	@param		{Function}	formGetter			Answers the form drawn last, or null
			 *	@param		{Function}	[save]					save( done ), as an entry has it
			 *	@param		{Function}	[bar]						Answers the action bar that carries the marker, where the
			 *																			first one in the form is not the form's own (a pane that
			 *																			holds more than one form, or more than one bar)
			 *	@param		{Object}		[shortcut]			What Ctrl+S does here, a function for each mode (see shortcut())
			 *
			 *	@return		void
			 */
			watchForm : function( name, formGetter, save, bar, shortcut ) {

				Nino.admin.dirty._forms[name] = formGetter;
				Nino.admin.dirty.register( name, {
					bar			: typeof bar === 'function' ? bar : undefined,
					shortcut : typeof shortcut === 'object' && shortcut !== null ? shortcut : undefined,
					isDirty : function() {
						const form = formGetter();
						return form !== null && form !== undefined && Nino.admin.dirty._baseline[name] !== undefined && Nino.admin.dirty._hasFields( form ) === true && Nino.admin.dirty._shown( form ) === true && Nino.admin.dirty._serialize( form ) !== Nino.admin.dirty._baseline[name];
					},
					save		: save,
					discard : function() {
						Nino.admin.dirty._restore( name );
						Nino.admin.dirty.snapshot( name );
					},
				} );
			},

			/**
			 *	Ctrl+S, or Cmd+S: save what is on screen. The browser's own answer
			 *	to the key - a page saved to disk - is no use in the workbench and
			 *	is always taken away, also when there is nothing to do. What is
			 *	done is the entry's of the panel or tab on screen:
			 *
			 *	- its shortcut for the mode the project is in, called whether the
			 *	  entry holds unsaved input or not, since a panel that saves
			 *	  something other than a form (a template, a draft) decides that
			 *	  itself, and a panel can do one thing in development and
			 *	  another in production
			 *	- else its save(), and only while it holds unsaved input
			 *
			 *	Nothing is done while a Save is running or a question is open - the
			 *	record of an entry is no question, see below -, so
			 *	that a second press is the same press arriving twice. The run is
			 *	kept like a Save answered to a question (see guard()): every exit
			 *	meanwhile finds the registry busy and is told to stay, and a
			 *	function that ends with done( ok ) hands it back. The function
			 *	hears done( true ) or done( false ) as save() does; a panel on
			 *	screen shows its own errors, so nothing is brought on screen here.
			 *
			 *	It lives with the registry because the registry is what it reads
			 *	and keeps: the entries and the busy state. It asks the router for
			 *	the panel on screen and the mode for the mode, both by their
			 *	public members
			 *
			 *	@param		{Event}			ev
			 *
			 *	@return		void
			 */
			shortcut : function( ev ) {

				if( ( ev.ctrlKey !== true && ev.metaKey !== true ) || ev.altKey === true || ev.shiftKey === true || String( ev.key ).toLowerCase() !== 's' )
					return;

				ev.preventDefault();

				// A question stands over the page - the shell's, or a panel's own
				// dialog - and what is behind it is not what Ctrl+S is for. The one
				// dialog that is a view of its own is the record of an entry
				// (Nino.adminUi.record()): its form is what the entry of its screen
				// saves, so Ctrl+S is for it - while nothing stands over the record
				if( typeof dc.querySelectorAll === 'function' ) {

					const open = Array.from( dc.querySelectorAll('dialog[open]') );

					if( open.length > 1 || ( open.length === 1 && ( typeof open[0].matches !== 'function' || open[0].matches('.nino-admin-record') === false ) ) )
						return;
				}

				const dirty = Nino.admin.dirty;
				const entry = dirty._entries[Nino.admin.router.current().panel];

				if( entry === undefined || dirty._asking === true || dirty._saving > 0 || dirty._inSave === true )
					return;

				const named = typeof entry.shortcut === 'object' && entry.shortcut !== null ? entry.shortcut[Nino.admin.mode.current()] : undefined;
				let run;

				if( typeof named === 'function' )
					run = named;
				else if( typeof entry.save === 'function' && entry.isDirty() === true )
					run = entry.save;
				else
					return;

				let over = false;

				const end = function() {
					if( over === true )
						return;
					over = true;
					dirty._saving--;
					dirty._asking = false;
					// As a Save answered to a question leaves it: a nested save that failed
					// has had its form brought on screen, and a later one may bring its own
					dirty._failShown = dirty._saving > 0;
					dirty.refresh();
				};

				dirty._saving++;
				dirty._asking = true;

				const was = dirty._inSave;
				dirty._inSave = true;

				try {
					run.call( typeof named === 'function' ? entry.shortcut : entry, end );
				}
				catch( error ) {
					// Not swallowed - but the exits must not stay shut
					end();
					throw error;
				}
				finally {
					dirty._inSave = was;
				}
			},

			/**
			 *	The name of the pane a node stands in: the nearest ancestor whose
			 *	id starts admin-tab- (a tab of a pane) or admin-content- (the
			 *	panel). Not data-tab - a feature's own markup uses that too
			 *
			 *	@param		{Element}		node
			 *
			 *	@return		{string|null}
			 */
			_owner : function( node ) {

				for( let el = node.parentNode; el !== null && el !== undefined; el = el.parentNode ) {
					const id = typeof el.id === 'string' ? el.id : '';
					if( id.indexOf('admin-tab-') === 0 )
						return id.slice( 10 );
					if( id.indexOf('admin-content-') === 0 )
						return id.slice( 14 );
				}

				return null;
			},

			/**
			 *	Wire the page: a back link out of a form that holds unsaved input
			 *	asks first - one with data-keep-draft goes up a level inside the
			 *	panel with what was typed, and asks nothing - and whatever is
			 *	typed, changed or clicked makes the markers follow. Many changes
			 *	fire neither input nor change (a reference list's commit, the
			 *	rich-text toolbar), which is why a click counts as well
			 *
			 *	@param		{Function}	show				Brings the panel or tab that owns a name on screen
			 *
			 *	@return		void
			 */
			init : function( show ) {

				const wrap = dc.getElementById('admin-content-wrap');

				Nino.admin.dirty._show = show;

				if( typeof wn.addEventListener === 'function' )
					wn.addEventListener( 'pageshow', Nino.admin.dirty._stay );

				if( wrap === null || wrap === undefined )
					return;

				wrap.addEventListener( 'click', function( ev ) {

					const link = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('a.nino-admin-back-link') : null;
					if( link === null || link === undefined || Nino.admin.dirty._bypass === link )
						return;

					// A link of the panel's own that goes up a level and keeps what is typed
					if( link.dataset.keepDraft !== undefined )
						return;

					const owner = Nino.admin.dirty._owner( link );
					if( owner === null || Nino.admin.dirty.isDirty( [ owner ] ) === false )
						return;

					ev.preventDefault();
					ev.stopImmediatePropagation();
					Nino.admin.dirty.guard( [ owner ], function() {
						Nino.admin.dirty._bypass = link;
						link.click();
						Nino.admin.dirty._bypass = null;
					} );
				}, true );

				const later = function() {

					if( Nino.admin.dirty._frame === true )
						return;

					Nino.admin.dirty._frame = true;
					( typeof wn.requestAnimationFrame === 'function' ? wn.requestAnimationFrame : function( fn ) { fn() } )( function() {
						Nino.admin.dirty._frame = false;
						Nino.admin.dirty.refresh();
					} );
				};

				// The record dialog of Nino.adminUi.record() hangs in the page wrap, outside the pane; listening on the pane
				// alone left the badge of its bar and the browser's question at their old state while typing in it (measured
				// in Chromium on Routes and Users). Every event under the page wrap re-reads the state: later() joins them
				// into one refresh() per frame, and refresh() only repaints what differs
				const pageWrap = dc.getElementById('admin-page-wrap');
				const watched = pageWrap === null || pageWrap === undefined ? wrap : pageWrap;

				[ 'input', 'change', 'click' ].forEach( function( type ) { watched.addEventListener( type, later ) } );

				if( typeof dc.addEventListener === 'function' )
					dc.addEventListener( 'keydown', Nino.admin.dirty.shortcut );
			},
		},

		/**
		 *	What the shell does when a request finds the session gone (see
		 *	Nino.adminUi.api): a dialog to log in again, over the page and
		 *	everything typed into it. The api decides whether the requests that
		 *	waited are sent again - with the same account - or not; this is
		 *	the dialog and the login that stand between.
		 *
		 *	The dialog is the one of the design system (Nino.adminUi.choiceDialog()),
		 *	drawn when it is needed: the two fields are the blocks of a form, what is
		 *	wrong with the login is said at the field, and the answers stand in a row,
		 *	Close at the left of the one that goes on. Escape is the answer that does
		 *	nothing: while a login can still bring the waiting requests back it does not
		 *	give them up - Close does.
		 *
		 *	The login is posted from here rather than through Nino.auth.login(),
		 *	which redirects on success: the page must stay exactly as it is.
		 *	It goes out with the token of the anonymous session the api just
		 *	wrote into the page's csrf field - the one the dead session's
		 *	token on the page would have been refused for
		 */
		sessionDialog : {

			// The api's "whose session is this now" while the dialog is open
			_check : null,

			// Why the dialog was opened last: whether Escape may close it
			_reason : 'expired',

			// The dialog while it is open: { handle, form, user, pw }, else null
			_shown : null,

			/**
			 *	Register the dialog with the api - if the page has one. A shell
			 *	without it simply gets a session failure handed back like any
			 *	other answer
			 *
			 *	@return		void
			 */
			init : function() {

				if( typeof Nino.adminUi !== 'object' || typeof Nino.adminUi.api !== 'object' || typeof Nino.adminUi.api.onSessionLost !== 'function' || typeof Nino.adminUi.choiceDialog !== 'function' )
					return;

				Nino.adminUi.api.onSessionLost( Nino.admin.sessionDialog._open );
			},

			/**
			 *	Show the dialog: asking for a login where the session ended, or
			 *	only offering the reload where another account has logged in
			 *	since - a form filled in for one account must not be saved by
			 *	another, so there is nothing to log in for
			 *
			 *	@param		{Function}	check					The api's "whose session is this now", for after a login
			 *	@param		{string}		reason				'expired' or 'other'
			 *
			 *	@return		void
			 */
			_open : function( check, reason ) {

				const sd = Nino.admin.sessionDialog;
				const other = reason === 'other';
				const text = function( key ) { return Nino.content.getText( key ) };

				sd._check = check;

				// Open for the same reason already: it has the new check, and stays as it is
				if( sd._shown !== null && sd._reason === reason )
					return;

				// Open for another reason: it is taken away without a word to the api, whose requests wait for this one
				if( sd._shown !== null ) {
					const old = sd._shown;
					sd._shown = null;
					old.handle.close( 'swap' );
				}

				sd._reason = reason;

				const form = Nino.adminUi.el( 'form', 'nino-admin-dialog-form' );
				form.noValidate = true;
				form.appendChild( Nino.adminUi.el( 'p', '', text( other ? '/_admin/common/session/other' : '/_admin/common/session/expired' ) ) );

				const shown = { handle : null, form : form, user : null, pw : null };

				if( other === false ) {

					const fields = Nino.adminUi.el( 'div', 'nino-admin-dialog-fields' );
					shown.user = Nino.adminUi.textField( { key : 'user', id : 'admin-session-user', type : 'email', autocomplete : 'username', required : true, label : text('/_admin/common/session/user') } );
					shown.pw = Nino.adminUi.textField( { key : 'pw', id : 'admin-session-pw', type : 'password', autocomplete : 'current-password', required : true, label : text('/_admin/common/session/pw') } );
					fields.appendChild( shown.user );
					fields.appendChild( shown.pw );
					form.appendChild( fields );

					// Enter in a field is the answer that goes on, as Nino.adminUi._mainEnter() says
					form.addEventListener( 'keydown', function( ev ) {
						if( Nino.adminUi._mainEnter( ev ) === true ) {
							ev.preventDefault();
							shown.handle.close( 'login', true );
						}
					} );
				}

				Nino.adminUi.choiceDialog( {
					title		: text( other ? '/_admin/common/session/other_title' : '/_admin/common/session/title' ),
					message	: text( other ? '/_admin/common/session/other' : '/_admin/common/session/expired' ),
					content	: form,
					size		: other ? 'narrow' : 'form',
					nested	: true,
					refuseWithoutDialog : true,
					focus		: other ? undefined : shown.user.querySelector('input'),
					// Escape is an answer of its own, 'stay', which no button shows: it closes the dialog where nothing waits and does nothing where a login can still bring the requests back
					escape	: 'stay',
					choices	: [
						{ value : 'close', label : text('/_admin/common/session/close'), kind : 'secondary', back : true },
						{ value : 'stay', label : text('/_admin/common/session/close'), kind : 'secondary' },
						// Where the session ended the page can also be loaded again, as before: a second way out that asks for nothing, beside the login
						{ value : 'reload', label : text('/_admin/common/session/reload'), kind : other ? 'primary' : 'secondary' },
					].concat( other ? [] : [ { value : 'login', label : text('/_admin/common/session/submit'), kind : 'primary' } ] ),
					guard		: function( value, handle ) {

						if( value === 'reload' ) {
							wn.location.reload();
							return false;
						}

						if( value === 'login' ) {
							sd._login( shown, sd._check );
							return false;
						}

						// Escape does not give up the requests that wait while a login can still bring them back; Close does
						return value === 'stay' && sd._reason === 'expired' && Nino.adminUi.api.waiting() === true ? false : true;
					},
					onOpen	: function( handle ) {
						shown.handle = handle;
						sd._shown = shown;
						handle.buttons.stay.hidden = true;
					},
					onChoose : function( value ) {

						// A dialog taken away for another one is no answer: the requests still wait
						if( value === 'swap' )
							return;

						sd._shown = null;

						// However it was closed, the requests that waited are told: the panels show their error and give their
						// forms back, and the input can be copied out
						Nino.adminUi.api.dismiss();
					},
				} );
			},

			/**
			 *	Log in from the dialog, then let the api ask again whose session
			 *	this is. What is wrong is said at the field it is about: a field that is empty at its own, the
			 *	refusal of the login and the status of any other answer at the password
			 *
			 *	@param		{Object}		shown					The open dialog: { handle, form, user, pw }
			 *	@param		{Function}	check
			 *
			 *	@return		void
			 */
			_login : function( shown, check ) {

				const text = function( key ) { return Nino.content.getText( key ) };
				const user = shown.user.querySelector('input');
				const pw = shown.pw.querySelector('input');
				const go = shown.handle.buttons.login;

				const refuse = function( field, control, sentence ) {
					Nino.adminUi.fieldError( field, control, 'admin-session-error', sentence );
					control.focus();
				};
				const say = function( key, ...params ) { refuse( shown.pw, pw, Nino.adminUi.format( text( key ), ...params ) ) };

				// One login at a time. Enter in a field closes the dialog with 'login' without the button, which a disabled
				// button does not stop: a second Enter before the answer would send a second request (measured in Chromium)
				if( go.disabled === true )
					return;

				Nino.adminUi.clearFieldErrors( shown.form );

				if( user.value === '' ) {
					refuse( shown.user, user, Nino.adminUi.format( text('/_admin/common/error/missing'), text('/_admin/common/session/user') ) );
					return;
				}

				if( pw.value === '' ) {
					refuse( shown.pw, pw, Nino.adminUi.format( text('/_admin/common/error/missing'), text('/_admin/common/session/pw') ) );
					return;
				}

				// Ask whose session this is now, and let the dialog follow. A
				// session that is still gone after the login (the status is the
				// login's) is said, not left as a button that did nothing
				const ask = function( loginStatus ) {
					check( function( outcome, status ) {

						go.disabled = false;

						if( outcome === 'resumed' )
							shown.handle.close( 'resumed' );
						else if( outcome === 'failed' )
							say( '/_admin/common/session/error', status );
						else if( outcome === 'expired' )
							say( '/_admin/common/session/error', loginStatus );
					} );
				};

				go.disabled = true;

				Nino.http.sendRequest( Nino.dir+ '/.nino/auth/login', 'POST', function( xhr ) {

					// The same account signed in elsewhere while the dialog was open
					// and rotated the token: trying again with this one cannot
					// succeed, the check fetches the new one (and may find the
					// session back)
					if( xhr.status === 403 ) {
						ask( xhr.status );
						return;
					}

					if( xhr.status !== 200 ) {
						go.disabled = false;
						if( xhr.status === 401 )
							say( '/_admin/common/session/wrong' );
						else
							say( '/_admin/common/session/error', xhr.status );
						return;
					}

					// Signing in rotated the session and its token; the api asks for
					// both again and sends the waiting requests with them
					pw.value = '';
					ask( xhr.status );
				}, {}, { user : user.value, pw : pw.value } );
			},
		},

		/**
		 *	Manual light/dark override for the admin dashboard, independent
		 *	of the device's OS-level dark mode setting - some admins prefer
		 *	dark everywhere except here. Purely a local browser preference
		 *	(localStorage), not site data, so it never touches the server.
		 *	Defaults to following the OS setting (no override stored). The
		 *	account menu offers the three states as one group of buttons, and
		 *	the one that is on says so with aria-pressed.
		 *
		 *	The block is not called theme: a panel attaches itself to
		 *	Nino.admin.<its name>, and the Theme feature's panel is
		 *	Nino.admin.theme - it replaced a block of that name, and with it
		 *	the choice, which the panel never reads, on every project that has
		 *	the feature (measured: three clicks changed neither the page nor
		 *	localStorage). Nothing else is named appearance. The key of
		 *	localStorage and its values are the ones the block of the old name
		 *	kept, so a choice made before is still the choice
		 */
		appearance : {

			STORAGE_KEY : 'nino-admin-theme',

			/**
			 *	Apply whatever's stored (if anything) and wire up the buttons
			 *	of the group
			 *
			 *	@return		void
			 */
			init : function() {

				const group = dc.getElementById('admin-appearance');
				if( group === null )
					return;

				Nino.admin.appearance._apply( Nino.admin.appearance._stored() );

				Nino.admin.appearance._buttons().forEach( function( btn ) {
					btn.addEventListener( 'click', function() {
						Nino.admin.appearance.choose( Nino.admin.appearance._valueOf( btn ) );
					} );
				} );
			},

			/**
			 *	Read the stored override, if any
			 *
			 *	@return		{string}	'light' | 'dark' | '' (follow OS setting)
			 */
			_stored : function() {
				try {
					const value = wn.localStorage.getItem( Nino.admin.appearance.STORAGE_KEY ) || '';
					return value === 'light' || value === 'dark' ? value : '';
				} catch(e) {
					return '';
				}
			},

			/**
			 *	@return		{Array}		The buttons of the group: light, dark, system
			 */
			_buttons : function() {

				const group = dc.getElementById('admin-appearance');
				return group === null ? [] : Array.from( group.querySelectorAll('button[data-appearance]') );
			},

			/**
			 *	@param		{Element}	btn		A button of the group
			 *
			 *	@return		{string}	'light' | 'dark' | '' for the button of the system
			 */
			_valueOf : function( btn ) {
				return btn.dataset.appearance === 'light' || btn.dataset.appearance === 'dark' ? btn.dataset.appearance : '';
			},

			/**
			 *	Reflect a value on <html>, the body and the buttons of the group
			 *
			 *	@param		{string}	value		'light' | 'dark' | ''
			 *
			 *	@return		void
			 */
			_apply : function( value ) {

				if( value === '' ) {
					dE.removeAttribute('data-theme');
					bd.className = '';
				}
				else {
					dE.setAttribute( 'data-theme', value );
					bd.className = 'theme-'+ value;
				}

				Nino.admin.appearance._buttons().forEach( function( btn ) {
					btn.setAttribute( 'aria-pressed', Nino.admin.appearance._valueOf( btn ) === value ? 'true' : 'false' );
				} );
			},

			/**
			 *	Keep a choice and show it
			 *
			 *	@param		{string}	value		'light' | 'dark' | '' (follow OS setting)
			 *
			 *	@return		void
			 */
			choose : function( value ) {

				value = value === 'light' || value === 'dark' ? value : '';

				try {
					if( value === '' )
						wn.localStorage.removeItem( Nino.admin.appearance.STORAGE_KEY );
					else
						wn.localStorage.setItem( Nino.admin.appearance.STORAGE_KEY, value );
				} catch(e) {}

				Nino.admin.appearance._apply( value );
			},
		},

		/**
		 *	The menu of the account at the foot of the rail (appearance, the
		 *	language of the interface, the language of the content, log out) -
		 *	click/tap-toggled, not :hover: touch devices have no real hover
		 *	state (only inconsistent tap-simulated ones, with no equivalent
		 *	"un-hover" gesture to close it again), and a :hover-only menu
		 *	build from a plain <div> is also unreachable by keyboard on any
		 *	device. Open/closed state is the .admin-hidden utility class
		 *	every other panel's drill-down levels already use. It closes with
		 *	Escape, with a click beside it and when the focus leaves it.
		 */
		navUi : {

			/**
			 *	Wire up the toggle button, click-outside, Escape and the focus
			 *	leaving the menu
			 *
			 *	@return		void
			 */
			init : function() {

				const wrap 		= dc.getElementById('admin-nav-ui');
				const toggle	= dc.getElementById('admin-nav-ui-toggle');
				const menu 		= dc.getElementById('admin-nav-ui-menu');

				if( wrap === null || toggle === null || menu === null )
					return;

				toggle.addEventListener( 'click', function( ev ) {
					ev.stopPropagation();
					const isOpen = menu.classList.toggle('admin-hidden') === false;
					toggle.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
				} );

				dc.addEventListener( 'click', function( ev ) {
					if( wrap.contains( ev.target ) === false )
						Nino.admin.navUi.close();
				} );

				// Escape inside a dialog of the workbench is the dialog's own: it cancels the question a
				// row of the menu asked, and the dialog gives the focus back to that row - closing the menu
				// here as well would hide the row first and leave the focus on the body
				dc.addEventListener( 'keydown', function( ev ) {
					if( ev.key !== 'Escape' )
						return;
					if( ev.target !== null && ev.target !== undefined && typeof ev.target.closest === 'function' && ev.target.closest('dialog') !== null )
						return;
					Nino.admin.navUi.close();
				} );

				// The focus went on to something outside of the account: the menu is closed and the
				// focus stays where it went. No related target - the window lost the focus, or a click
				// landed on something that takes none - is no way out of the menu: the click closes it
				// where it is one. A dialog of the workbench takes the focus when a choice of the menu asks a
				// question (log out, another language of the interface with unsaved input): the menu stays
				// as it is, since the question gives the focus back to the row that asked, and that row must
				// still be there to take it
				wrap.addEventListener( 'focusout', function( ev ) {
					const to = ev.relatedTarget;
					if( to === null || to === undefined || wrap.contains( to ) === true )
						return;
					if( typeof to.closest === 'function' && to.closest('dialog') !== null )
						return;
					Nino.admin.navUi.close( false );
				} );
			},

			/**
			 *	Close the menu (safe to call whether it's open or not)
			 *
			 *	@param		{boolean}	[restore]		false where the focus has already gone elsewhere and is to stay there; the focus goes back to the button otherwise
			 *
			 *	@return		void
			 */
			close : function( restore ) {
				const toggle	= dc.getElementById('admin-nav-ui-toggle');
				const menu 		= dc.getElementById('admin-nav-ui-menu');
				if( menu === null || toggle === null )
					return;

				// The focus goes back to the button that opened the menu when it was in
				// the menu: a hidden element keeps no focus, and the Tab key would start
				// again at the top of the page. Not when it is elsewhere - a click on
				// another control closed the menu and took the focus there
				const held = restore !== false && menu.contains( dc.activeElement );

				menu.classList.add('admin-hidden');
				toggle.setAttribute( 'aria-expanded', 'false' );

				if( held === true )
					toggle.focus();
			},
		},

		/**
		 *	The rail's group headings and the phone's select. A heading is a
		 *	button that folds the links under it (aria-expanded says which
		 *	state it is in); the fold is a preference of the browser, kept in
		 *	localStorage like the rail's own, and everything is open until
		 *	somebody closes it. The panel on screen always has its group open -
		 *	selectTab() asks for that through show(). On a folded rail the headings
		 *	are dividers: nothing is hidden there and they are not in the tab
		 *	order; below the sidebar breakpoint the headings are not drawn at all.
		 *
		 *	Which links belong to which heading is the order the server rendered
		 *	them in (see Panels::navHtml()): a heading, then its links. Without
		 *	headings - an account that sees one group - there is nothing to fold.
		 *
		 *	Below 64rem the strip of links gives way to a select built from the
		 *	same rail, one optgroup per heading; picking an entry is the same
		 *	move as clicking its link. The stylesheet hides the strip only when
		 *	the select exists (the nav's --select class), the select only on the
		 *	desktop.
		 */
		navGroups : {

			STORAGE_KEY : 'nino-admin-nav-groups',

			_nav			: null,
			_select		: null,
			// [ { name, button, links[] } ] in the rail's order
			_groups		: [],

			/**
			 *	Read the rail the server rendered, build the select and apply the
			 *	stored state
			 *
			 *	@param		{Function}	choose					Called with a panel name when the select changes
			 *
			 *	@return		void
			 */
			init : function( choose ) {

				const nav = dc.getElementById('admin-nav-wrap');
				if( nav === null )
					return;

				const plain = [];
				let group = null;

				Array.from( nav.children ).forEach( function( child ) {

					if( child.classList.contains('nino-admin-nav-group') ) {
						const entry = { name : child.dataset.group, button : child, links : [] };
						group = entry;
						Nino.admin.navGroups._groups.push( entry );
						child.addEventListener( 'click', function() { Nino.admin.navGroups.toggle( entry.name ) } );
						return;
					}

					if( child.dataset.panel === undefined )
						return;

					if( group === null )
						plain.push( child );
					else
						group.links.push( child );
				} );

				Nino.admin.navGroups._nav = nav;

				const option = function( link ) {
					const label = link.querySelector('.nino-admin-nav-label');
					const el = dc.createElement('option');
					el.value = link.dataset.panel;
					el.textContent = label === null ? link.dataset.panel : label.textContent;
					return el;
				};

				const select = dc.createElement('select');
				select.className = 'nino-admin-nav-select';
				select.setAttribute( 'aria-label', nav.getAttribute('aria-label') ?? '' );
				plain.forEach( function( link ) { select.appendChild( option( link ) ) } );
				Nino.admin.navGroups._groups.forEach( function( entry ) {
					const optgroup = dc.createElement('optgroup');
					optgroup.label = entry.button.textContent;
					entry.links.forEach( function( link ) { optgroup.appendChild( option( link ) ) } );
					select.appendChild( optgroup );
				} );
				select.addEventListener( 'change', function() { choose( select.value ) } );

				nav.insertBefore( select, nav.firstChild );
				nav.classList.add('nino-admin-nav--select');
				Nino.admin.navGroups._select = select;

				Nino.admin.navGroups.apply();
			},

			/**
			 *	The names of the groups folded in this browser
			 *
			 *	@return		{Array<string>}
			 */
			_stored : function() {
				try {
					const names = JSON.parse( wn.localStorage.getItem( Nino.admin.navGroups.STORAGE_KEY ) || '[]' );
					return Array.isArray( names ) ? names : [];
				} catch(e) {
					return [];
				}
			},

			/**
			 *	@param		{Array<string>}	names
			 *
			 *	@return		void
			 */
			_store : function( names ) {
				try {
					if( names.length === 0 )
						wn.localStorage.removeItem( Nino.admin.navGroups.STORAGE_KEY );
					else
						wn.localStorage.setItem( Nino.admin.navGroups.STORAGE_KEY, JSON.stringify( names ) );
				} catch(e) {}
			},

			/**
			 *	Fold a group, or open it again
			 *
			 *	@param		{string}		name
			 *
			 *	@return		void
			 */
			toggle : function( name ) {

				// A folded rail shows every link; there is nothing to fold
				if( Nino.admin.rail.folded() === true )
					return;

				const names = Nino.admin.navGroups._stored();
				const at = names.indexOf( name );

				if( at === -1 )
					names.push( name );
				else
					names.splice( at, 1 );

				Nino.admin.navGroups._store( names );
				Nino.admin.navGroups.apply();
			},

			/**
			 *	Say which panel is on screen: its group is opened - folded or not -
			 *	and the select shows it
			 *
			 *	@param		{string}		panel
			 *
			 *	@return		void
			 */
			show : function( panel ) {

				const groups = Nino.admin.navGroups;

				if( groups._select !== null )
					groups._select.value = panel;

				const entry = groups._groups.find( function( g ) {
					return g.links.some( function( link ) { return link.dataset.panel === panel } );
				} );

				const names = groups._stored();
				if( entry !== undefined && names.indexOf( entry.name ) !== -1 ) {
					groups._store( names.filter( function( name ) { return name !== entry.name } ) );
					groups.apply();
				}
			},

			/**
			 *	Put the stored state on the headings and their links. Not on a
			 *	folded rail, where every link stays and the headings are dividers
			 *	nobody tabs to
			 *
			 *	@return		void
			 */
			apply : function() {

				const groups = Nino.admin.navGroups;
				if( groups._nav === null )
					return;

				const folded = Nino.admin.rail.folded();
				const names = groups._stored();

				groups._groups.forEach( function( entry ) {

					const closed = folded === false && names.indexOf( entry.name ) !== -1;

					entry.button.setAttribute( 'aria-expanded', closed ? 'false' : 'true' );
					entry.button.tabIndex = folded ? -1 : 0;
					entry.links.forEach( function( link ) { link.classList.toggle( 'nino-admin-nav-collapsed', closed ) } );
				} );
			},
		},

		/**
		 *	The rail's fold - desktop only, below the sidebar breakpoint the
		 *	rail is a top bar and the classes set here are inert (see
		 *	style.css). Two states an account can pin, open or folded,
		 *	kept in localStorage exactly like the theme override, and one it
		 *	gets without asking: open on a page panel, folded on a workspace
		 *	panel (see layout() in the panel contract), so the Template
		 *	Builder opens wide without a click and the dashboard opens with
		 *	its labels. selectTab() reports which kind is on screen.
		 */
		rail : {

			STORAGE_KEY : 'nino-admin-rail',
			_workspace : false,

			/**
			 *	Wire up the fold button and apply the stored state
			 *
			 *	@return		void
			 */
			init : function() {

				const btn = dc.getElementById('admin-rail-toggle');
				if( btn === null )
					return;

				btn.addEventListener( 'click', Nino.admin.rail.toggle );
				Nino.admin.rail._apply();
			},

			/**
			 *	Read the pinned state, if any
			 *
			 *	@return		{string}	'open' | 'folded' | '' (whatever the panel implies)
			 */
			_stored : function() {
				try {
					return wn.localStorage.getItem( Nino.admin.rail.STORAGE_KEY ) || '';
				} catch(e) {
					return '';
				}
			},

			/**
			 *	Told by selectTab() which kind of panel is on screen
			 *
			 *	@param		{boolean}	workspace		true for a layout() === 'workspace' panel
			 *
			 *	@return		void
			 */
			layout : function( workspace ) {
				Nino.admin.rail._workspace = workspace === true;
				Nino.admin.rail._apply();
			},

			/**
			 *	Whether the rail is folded right now: the pinned state when
			 *	there is one, else what the panel on screen implies
			 *
			 *	@return		{boolean}
			 */
			folded : function() {
				const stored = Nino.admin.rail._stored();
				return stored === 'folded' || ( stored === '' && Nino.admin.rail._workspace === true );
			},

			/**
			 *	Reflect layout and fold on the shell and the button
			 *
			 *	@return		void
			 */
			_apply : function() {

				const wrap = dc.getElementById('admin-page-wrap');
				if( wrap === null )
					return;

				const folded = Nino.admin.rail.folded();
				wrap.classList.toggle( 'nino-admin-shell--workspace', Nino.admin.rail._workspace );
				wrap.classList.toggle( 'nino-admin-shell--folded', folded );

				const btn = dc.getElementById('admin-rail-toggle');
				if( btn !== null )
					btn.setAttribute( 'aria-pressed', folded ? 'true' : 'false' );

				// The group headings are dividers on a folded rail, and what they
				// folded is open again until it is unfolded
				Nino.admin.navGroups.apply();
			},

			/**
			 *	Pin the opposite of what is on screen. Pinning what the panel
			 *	would have implied anyway unpins instead, so a rail folded by
			 *	hand on the dashboard and opened again by hand is back to
			 *	following the panels
			 *
			 *	@return		void
			 */
			toggle : function() {

				const next 		= Nino.admin.rail.folded() ? 'open' : 'folded';
				const implied	= Nino.admin.rail._workspace === true ? 'folded' : 'open';

				try {
					if( next === implied )
						wn.localStorage.removeItem( Nino.admin.rail.STORAGE_KEY );
					else
						wn.localStorage.setItem( Nino.admin.rail.STORAGE_KEY, next );
				} catch(e) {}

				Nino.admin.rail._apply();
			},
		},

		/**
		 *	The mode the project is in, 'production' or 'development', and what
		 *	the workbench makes of it: the chip in the rail says it, and policy()
		 *	says whether a question of a given weight is asked at all (see
		 *	Nino.adminUi.confirm(), which is the one that asks it). The shell is
		 *	the policy - the design system owns no rule about when to ask - and
		 *	nothing here decides anything else: what the mode does to the site is
		 *	written into config.php by the Config panel when it is switched, and
		 *	read from there.
		 *
		 *	The page carries the mode and the state of the maintenance page as
		 *	data-mode and data-maintenance on the shell (see Admin::handleGet()).
		 *	The Config panel says when the mode changed, the Maintenance panel
		 *	when the maintenance page was switched, so that the answer follows
		 *	what the person just did and not what the page was drawn with
		 */
		mode : {

			MODES : [ 'production', 'development' ],

			// Whether the site shows its maintenance page, as far as this page knows
			_maintenance : false,

			/**
			 *	Read the maintenance state off the shell and draw the chip. The chip
			 *	is a link to the Config panel, where the mode is switched; an account
			 *	without that panel gets the chip without the link
			 *
			 *	@return		void
			 */
			init : function() {

				const wrap = dc.getElementById('admin-page-wrap');

				if( wrap === null || wrap === undefined )
					return;

				Nino.admin.mode._maintenance = wrap.dataset !== undefined && wrap.dataset.maintenance === '1';

				const chip = dc.getElementById('admin-mode-chip');

				if( chip !== null && chip !== undefined && dc.getElementById('admin-content-config') === null ) {
					chip.removeAttribute('href');
				}

				Nino.admin.mode._draw();
			},

			/**
			 *	@return		{string}									'production' or 'development'; production where the page has no shell or says anything else
			 */
			current : function() {

				const wrap = dc.getElementById('admin-page-wrap');

				return wrap !== null && wrap !== undefined && wrap.dataset !== undefined && wrap.dataset.mode === 'development' ? 'development' : 'production';
			},

			/**
			 *	The mode was switched: the shell and the chip say the new one. A
			 *	value that is no mode is ignored
			 *
			 *	@param		{string}		value
			 *
			 *	@return		void
			 */
			set : function( value ) {

				const wrap = dc.getElementById('admin-page-wrap');

				if( Nino.admin.mode.MODES.indexOf( value ) === -1 || wrap === null || wrap === undefined || wrap.dataset === undefined )
					return;

				wrap.dataset.mode = value;
				Nino.admin.mode._draw();
			},

			/**
			 *	The maintenance page was switched on or off
			 *
			 *	@param		{boolean}		on
			 *
			 *	@return		void
			 */
			maintenance : function( on ) {
				Nino.admin.mode._maintenance = on === true;
			},

			/**
			 *	Whether a question of this weight is asked, and what is added to it.
			 *	Three weights: 'routine' is what is done all day, 'big' reaches
			 *	visitors or many records at once, 'destructive' cannot be taken
			 *	back. A site that is being built asks only before the last; a live
			 *	one asks before all three, and before a big one tells that the change
			 *	is seen at once unless the maintenance page is up. A weight nobody
			 *	named is the heaviest
			 *
			 *	@param		{string}		level
			 *
			 *	@return		{Object}									{ ask : boolean, note : string }
			 */
			policy : function( level ) {

				const live = Nino.admin.mode.current() === 'production';

				if( level === 'routine' )
					return { ask : live, note : '' };

				if( level === 'big' )
					return { ask : live, note : live === true && Nino.admin.mode._maintenance === false ? Nino.content.getText('/_admin/mode/confirm/live') : '' };

				return { ask : true, note : '' };
			},

			/**
			 *	Write the mode into the chip, under the head of the rail: in
			 *	development its word, the sentence that is its title, its colour and, for
			 *	a folded rail, the letter it is reduced to; in production nothing, and
			 *	the chip, empty, is not drawn
			 *
			 *	@return		void
			 */
			_draw : function() {

				const chip = dc.getElementById('admin-mode-chip');

				if( chip === null || chip === undefined )
					return;

				const mode = Nino.admin.mode.current();
				const word = mode === 'development' ? Nino.content.getText( '/_admin/mode/word/development' ) : '';

				chip.textContent = word;
				chip.dataset.initial = word.charAt(0);

				if( word === '' )
					chip.removeAttribute('title');
				else
					chip.setAttribute( 'title', Nino.content.getText( '/_admin/mode/hint/development' ) );

				chip.classList.toggle( 'nino-admin-mode-chip--development', mode === 'development' );
			},
		},

		/**
		 *	Build a url to a file the framework itself serves (eg. an uploaded
		 *	image) - reads the site's deploy-path prefix from #admin-page-wrap's
		 *	data-dir (filled server-side from /nino/dir), since
		 *	that's not otherwise known to js and can be a subdirectory rather
		 *	than site root
		 *
		 *	@param		{string}	path					Path starting with "/" (eg. "/images/x.jpg")
		 *
		 *	@return		{string}
		 */
		assetUrl : function( path ) {
			return ( dc.getElementById('admin-page-wrap').dataset.dir ?? '' )+ path;
		},

		/**
		 *	The url of something a browser loads directly - an uploaded image,
		 *	a bundled stylesheet. Those live under the public content
		 *	directory, one level below the project root (see
		 *	\Nino\Filesystem::getPublicDir()), unlike a link into /_admin
		 *
		 *	@param		{string}	path			Eg. '/images/hero.jpg'
		 *
		 *	@return		{string}
		 */
		publicUrl : function( path ) {
			return ( dc.getElementById('admin-page-wrap').dataset.public ?? '' )+ path;
		},

		/**
		 *	The common pinned context row used by every drill-down level.
		 *	Locale selects can be appended after creation by the calling module.
		 *
		 *	@param		{Element}	backLink
		 *
		 *	@return		{Element}
		 */
		formToolbar : function( backLink ) {
			return Nino.adminUi.contextBar( backLink );
		},

		/**
		 *	Decode html entities back to plain text (eg. "&amp;" -> "&") -
		 *	Submissions/Newsletter fields are stored htmlspecialchars()-encoded
		 *	(see Modules\Form/Newsletter::callbackResponse()), so anything
		 *	rendering their raw value for display or export needs this first.
		 *	Safe regardless of what the string contains: assigning to a
		 *	detached <textarea>'s innerHTML never executes markup, it's
		 *	always treated as literal text content - unlike assigning to a
		 *	real element's innerHTML, this never depends on the string
		 *	actually being fully escaped to stay safe
		 *
		 *	@param		{string}	str
		 *
		 *	@return		{string}
		 */
		decodeEntities : function( str ) {
			const el = dc.createElement('textarea');
			el.innerHTML = str;
			return el.value;
		},

		/**
		 *	Trigger a client-side CSV download from an array of plain, flat
		 *	objects - shared by the Form and Newsletter modules' panels (see
		 *	their assets/admin.js), no server endpoint needed since both panels
		 *	already have the full entries array loaded for their list view.
		 *	Column order follows the order the keys first appear in, or the
		 *	order of options.columns where the caller names them.
		 *
		 *	A cell is decoded by default (see csvCell()), which is right for
		 *	values stored escaped. A caller whose values are stored as they are
		 *	- the source of a html field, a text with an '&' - passes
		 *	{ decode : false } and gets every cell, the head included, with its
		 *	entities as written (line breaks as LF, see csvCell()).
		 *
		 *	Without options.columns, no rows write no file. With it, the file has
		 *	exactly that head, also for no rows; a key a row does not have is an
		 *	empty cell, and a key of a row that the columns do not name is left out.
		 *	With options.columns a row may also be an array of cells, in the order of the
		 *	columns: its cells are written as they are, any number of them, more or fewer
		 *	than the head, so that a head with two columns of one name, or none, loses nothing.
		 *
		 *	@param		{string}	filename			Download filename (eg. "newsletter.csv")
		 *	@param		{Array}		rows					Array of plain objects (rows may differ in shape), or with options.columns arrays of cells
		 *	@param		{Object}	options				decode (default true): decode the entities of every cell; columns: the keys of the columns, in order
		 *
		 *	@return		void
		 */
		exportCsv : function( filename, rows, options ) {

			const cellOptions = { decode : options?.decode !== false };
			const columns = Array.isArray( options?.columns ) ? options.columns : null;

			if( rows.length === 0 && columns === null )
				return;

			// The union of every row's keys, in the order they first appear,
			// not the first row's alone. The Submissions panel deliberately
			// lists several forms in one view ("All forms"), so the first
			// entry's fields are not the file's columns: every field the other
			// forms carry and it does not was dropped from the export without
			// a word, and one entry recorded before ids existed - no 'id', no
			// 'form' - took those two columns down for every row below it
			const headers = columns !== null ? columns.slice() : [];
			if( columns === null )
				rows.forEach( function( row ) {
					Object.keys( row ).forEach( function( key ) {
						if( headers.indexOf( key ) === -1 )
							headers.push( key );
					} );
				} );
			const lines = [ headers.map( function( key ) { return Nino.admin.csvCell( key, cellOptions ) } ).join(',') ].concat(
				rows.map( function( row ) {
					const cells = columns !== null && Array.isArray( row ) ? row : headers.map( function( key ) { return row[key] } );
					return cells.map( function( cell ) { return Nino.admin.csvCell( cell, cellOptions ) } ).join(',');
				} )
			);

			// Leading BOM so Excel (still the most common CSV consumer) detects
			// UTF-8 instead of guessing a local codepage and mangling umlauts
			const blob = new Blob( [ '\uFEFF'+ lines.join('\r\n') ], { type : 'text/csv;charset=utf-8;' } );
			const url = URL.createObjectURL( blob );
			const a = dc.createElement('a');
			a.href = url;
			a.download = filename;
			dc.body.appendChild( a );
			a.click();
			a.remove();
			URL.revokeObjectURL( url );
		},

		/**
		 *	Escape one CSV cell and neutralize spreadsheet formulas. Prefixing an
		 *	apostrophe is the convention spreadsheet apps use for explicit text;
		 *	it also covers formula markers hidden behind whitespace.
		 *
		 *	The entities of the value are decoded first, for values stored escaped
		 *	(a submission, a newsletter entry). A value stored as it is - the source
		 *	of a html field, 'R&D' - is passed with { decode : false } and keeps its
		 *	entities as written, its line breaks as LF; the formula guard and the quoting apply either way.
		 *
		 *	@param		{*}	value
		 *	@param		{Object}	options				decode (default true): decode the entities of the value
		 *
		 *	@return		{string}
		 */
		csvCell : function( value, options ) {
			const text = String( value ?? '' );
			// The decoded cell comes out of a textarea (see decodeEntities()), which turns CRLF and a lone CR into LF
			// and drops NUL - measured in Chromium. A cell written as stored goes through the same two steps and
			// nothing else, so that the bytes of a file do not depend on whether its cell was decoded
			let str = options?.decode === false ? text.replace( /\r\n?/g, '\n' ).replace( /\0/g, '' ) : Nino.admin.decodeEntities( text );
			if( /^[\t\r\n ]*[=+\-@]/.test( str ) === true )
				str = "'"+ str;
			return /["\r\n,]/.test( str ) ? '"'+ str.replace( /"/g, '""' )+ '"' : str;
		},

		/**
		 *	The command palette: Ctrl+K (Cmd+K on a Mac) opens a dialog with a field and a list in groups, which opens an area of the
		 *	workbench, does an action of the view that is on screen or of the shell, or goes back to an address visited in this session.
		 *	The field filters every group at once, without regard to case, umlauts and accents, and marks what it found.
		 *
		 *	A group is a source: palette.source( name, label, fn ). The shell registers three - "Recently visited", "Actions", "Areas" -
		 *	in this order, and the groups stand in the order of their sources. The group "Contents" is none of them: it stands before them,
		 *	belongs to the dialog that is open and is asked of the server (see below). fn( query ) answers the entries of the group as
		 *	[ { label, context, run } ] - label and context are text, never markup, run() is called once the palette is closed and the focus is
		 *	back where it was. query is the text of the field, trimmed, '' for none: a group that shows only for a search answers [] for it
		 *	(the areas), a source that has many entries narrows them by it. An entry whose words (label and context) do not hold every word
		 *	of the query is left out by the palette itself. A panel that offers an action from everywhere registers it so, from its own script,
		 *	which loads after this one
		 *
		 *	The sources read what the page holds - the links of the rail, the tabs, the buttons of the bars - and ask no server, so that what
		 *	the account may not see is not in them. The group "Contents" is the one answer of the server to admin/find: the contents that
		 *	match the query - what the panels find, by the rights of the account -, asked FIND_DELAY milliseconds after the last key once the
		 *	query has FIND_MIN characters, and only the answer to the last question is drawn (a request cannot be called back). An answer that
		 *	fails or comes after the dialog was closed draws nothing; it is no group, and "Nothing found" is only said for an answer with no
		 *	hit. A hit is not filtered by the palette - the server found it, maybe in a value that is no part of what is drawn - and opens by
		 *	Nino.admin.router.open(), as does the entry "More in <panel>" of a panel that has more. It opens nothing but by the ways a person has: an area by the link of the rail, a tab and an
		 *	address of the list of the recent ones by Nino.admin.router.open(), an action by the click of its button - so that the question
		 *	about unsaved input, a disabled button and the state of a button that is working are the ones of the screen itself
		 */
		palette : {

			// The addresses that are kept: the one that is open is left out of the list, so one more is kept than is shown
			RECENT : 8,

			// The words of a query that are read: a longer query is cut, so that a text pasted into the field costs nothing
			WORDS : 8,

			// The characters a query needs before the server is asked for contents, and the milliseconds after the last key it is asked
			FIND_MIN : 3,
			FIND_DELAY : 200,

			// The key of the list of recent addresses in the sessionStorage, with the account behind it: a sign-in of another account in the same tab finds none
			STORAGE_KEY : 'nino-admin-recent:',

			// The groups: { name, label, fn }, in the order they stand in
			_sources : [],

			// The handle of the dialog while the palette is open
			_handle : null,

			// The lists of recent addresses where the browser has no sessionStorage: key => list
			_memory : {},

			/**
			 *	Offer a group to the palette, or replace the one of that name
			 *
			 *	@param		{string}				name		What the group is called in the code, short
			 *	@param		{string|Function}	label		The name of the group, text - or a function that answers it, for a word that is not known where the script is loaded
			 *	@param		{Function}			fn			fn( query ) answers [ { label, context, run } ]
			 *
			 *	@return		void
			 */
			source : function( name, label, fn ) {

				if( typeof name !== 'string' || name === '' || typeof fn !== 'function' || ( typeof label !== 'string' && typeof label !== 'function' ) )
					throw new TypeError( 'a source of the palette has a name, a label and a function' );

				const sources = Nino.admin.palette._sources;
				const held = { name : name, label : label, fn : fn };
				const at = sources.findIndex( function( source ) { return source.name === name } );

				if( at === -1 )
					sources.push( held );
				else
					sources[at] = held;
			},

			/**
			 *	A text as the filter compares it: one character after the other, taken apart (NFD), without the marks that were
			 *	put on (U+0300 to U+036F), in lower case, the sharp s as ss. Every character of the result says which characters of
			 *	the text it came from, so that a place found in the one is a place in the other
			 *
			 *	@param		{string}	text
			 *
			 *	@return		{Object}				{ text, from, to } - from[i] and to[i] the start and the end of the character of the original that made character i
			 */
			fold : function( text ) {

				const original = String( text ?? '' );
				const from = [];
				const to = [];
				let folded = '';
				let at = 0;

				for( const character of original ) {

					const next = at + character.length;
					// The marks are taken off a second time: the lower case of a capital can bring one (I with a dot above gives i and U+0307)
					const part = character.normalize('NFD').replace( /[\u0300-\u036f]/g, '' ).toLowerCase().replace( /[\u0300-\u036f]/g, '' ).replace( /\u00df/g, 'ss' );

					for( let i = 0; i < part.length; i++ ) {
						from.push( at );
						to.push( next );
					}

					folded += part;
					at = next;
				}

				return { text : folded, from : from, to : to };
			},

			/**
			 *	The words of a query, folded: the words that are separated by white space, no more than WORDS of them
			 *
			 *	@param		{string}	query
			 *
			 *	@return		{Array<string>}
			 */
			words : function( query ) {
				return Nino.admin.palette.fold( query ).text.split( /\s+/ ).filter( function( word ) { return word !== '' } ).slice( 0, Nino.admin.palette.WORDS );
			},

			/**
			 *	Where a folded word stands in a folded text: the first place at the start of a word of the text, else the first place
			 *
			 *	@param		{Object}	folded		fold() of the text
			 *	@param		{string}	word			A word of words()
			 *
			 *	@return		{Object|null}				{ from, to, initial } in the original text, null where the word is not in it
			 */
			_locate : function( folded, word ) {

				let found = null;
				let at = folded.text.indexOf( word );

				while( at !== -1 ) {

					const initial = at === 0 || /[\p{L}\p{N}]/u.test( folded.text.charAt( at - 1 ) ) === false;

					if( initial === true )
						return { from : folded.from[at], to : folded.to[at + word.length - 1], initial : true };

					if( found === null )
						found = { from : folded.from[at], to : folded.to[at + word.length - 1], initial : false };

					at = folded.text.indexOf( word, at + 1 );
				}

				return found;
			},

			/**
			 *	Every word of a query in one of the texts - the label and the context of an entry - and where: for each word the
			 *	text that has it at the start of one of its words, else the first that has it anywhere
			 *
			 *	@param		{Array<Object>}		folds		fold() of each of the texts
			 *	@param		{Array<string>}		words		words() of the query
			 *
			 *	@return		{Object|null}						{ ranges, initial } - ranges for each text, [ [ from, to ], ... ] sorted and merged; initial says that every word stands at the start of a word. null where a word is in none of the texts
			 */
			_scan : function( folds, words ) {

				const ranges = folds.map( function() { return [] } );
				let initial = true;

				for( const word of words ) {

					let hit = null;

					folds.forEach( function( folded, at ) {

						const found = Nino.admin.palette._locate( folded, word );

						if( found !== null && ( hit === null || ( hit.found.initial === false && found.initial === true ) ) )
							hit = { at : at, found : found };
					} );

					if( hit === null )
						return null;

					ranges[hit.at].push( [ hit.found.from, hit.found.to ] );

					if( hit.found.initial === false )
						initial = false;
				}

				return { ranges : ranges.map( Nino.admin.palette._merge ), initial : initial };
			},

			/**
			 *	Ranges in order, the ones that touch or cover each other as one
			 *
			 *	@param		{Array}		ranges		[ [ from, to ], ... ]
			 *
			 *	@return		{Array}
			 */
			_merge : function( ranges ) {

				const merged = [];

				ranges.slice().sort( function( a, b ) { return a[0] - b[0] } ).forEach( function( range ) {

					const last = merged[merged.length - 1];

					if( last !== undefined && range[0] <= last[1] )
						last[1] = Math.max( last[1], range[1] );
					else
						merged.push( [ range[0], range[1] ] );
				} );

				return merged;
			},

			/**
			 *	The filter: whether a text holds every word of a query, and where. A pure function of two strings
			 *
			 *	@param		{string}	text
			 *	@param		{string}	query
			 *
			 *	@return		{Object|null}				{ ranges, initial } - the places of the words in the original text as [ [ from, to ], ... ] (to is the end, not in the range), sorted and merged, and whether every word stands at the start of a word of the text. null for a query that has no word and for a text that lacks one
			 */
			match : function( text, query ) {

				const words = Nino.admin.palette.words( query );

				if( words.length === 0 )
					return null;

				const found = Nino.admin.palette._scan( [ Nino.admin.palette.fold( text ) ], words );

				return found === null ? null : { ranges : found.ranges[0], initial : found.initial };
			},

			/**
			 *	Put a text into an element as text nodes and <mark> elements, split at the ranges - never as markup
			 *
			 *	@param		{Element}	parent
			 *	@param		{string}	text
			 *	@param		{Array}		ranges		[ [ from, to ], ... ] of match()
			 *
			 *	@return		void
			 */
			_fill : function( parent, text, ranges ) {

				let at = 0;

				ranges.forEach( function( range ) {

					if( range[0] > at )
						parent.appendChild( dc.createTextNode( text.slice( at, range[0] ) ) );

					const mark = dc.createElement('mark');
					mark.appendChild( dc.createTextNode( text.slice( range[0], range[1] ) ) );
					parent.appendChild( mark );
					at = range[1];
				} );

				if( at < text.length )
					parent.appendChild( dc.createTextNode( text.slice( at ) ) );
			},

			/**
			 *	The entries the groups answer for a query, those that hold every word of it, the ones that have the words at the start of a word first
			 *
			 *	@param		{string}	query
			 *
			 *	@return		{Array}				[ { name, label, entries : [ { label, context, run, ranges : [ label, context ] } ] } ] - a group with no entry is left out
			 */
			_collect : function( query ) {

				const palette = Nino.admin.palette;
				const asked = String( query ?? '' ).trim();
				const words = palette.words( asked );
				const groups = [];

				palette._sources.forEach( function( source ) {

					let items = [];

					// A source of a panel that fails does not take the others with it
					try {
						items = source.fn( asked );
					} catch( thrown ) {
						wn.console.error( thrown );
					}

					const entries = [];

					( Array.isArray( items ) === true ? items : [] ).forEach( function( item ) {

						if( item === null || typeof item !== 'object' || typeof item.label !== 'string' || item.label === '' || typeof item.run !== 'function' )
							return;

						const context = typeof item.context === 'string' ? item.context : '';
						const found = words.length === 0 ? { ranges : [ [], [] ], initial : true } : palette._scan( [ palette.fold( item.label ), palette.fold( context ) ], words );

						if( found !== null )
							entries.push( { label : item.label, context : context, run : item.run, ranges : found.ranges, initial : found.initial } );
					} );

					if( entries.length === 0 )
						return;

					if( words.length > 0 )
						entries.sort( function( a, b ) { return ( a.initial === true ? 0 : 1 ) - ( b.initial === true ? 0 : 1 ) } );

					groups.push( { name : source.name, label : typeof source.label === 'function' ? source.label() : source.label, entries : entries } );
				} );

				return groups;
			},

			/**
			 *	The language of a hit, short: the part of the code before the underscore in capitals ("en_US" is "EN"). Where that part is the one of the
			 *	working language and the code is another (de_CH beside de_DE), the whole code, "DE-CH", so that the two are told apart
			 *
			 *	@param		{string}	code			The locale of the hit, '' for none
			 *
			 *	@return		{string}
			 */
			_languageMark : function( code ) {

				if( code === '' )
					return '';

				const work = String( Nino.admin.workLocale.current ?? '' );
				const short = code.split('_')[0].toUpperCase();

				return code !== work && short === work.split('_')[0].toUpperCase() && code.indexOf('_') !== -1 ? code.replace( '_', '-' ).toUpperCase() : short;
			},

			/**
			 *	The entries of the group "Contents" from the answer of admin/find: the hits of each panel in the order of the answer, and behind
			 *	them, for a panel that has more, the entry that opens the panel. Nothing is filtered: the server found the hit, and a word that
			 *	stands only in a value is in neither label nor hint. What is marked is every word of the query that stands in the label or the
			 *	hint. What does not have the shape of an answer is left out
			 *
			 *	@param		{Array}		groups		body.groups of the answer: [ { screen, label, hits : [ { label, hint, tab, parts, locale } ], more } ]
			 *	@param		{string}	query			What was typed
			 *
			 *	@return		{Array}						[ { label, context, run, ranges : [ label, context ], mark } ] - mark the code of the language of the hit, '' for none
			 */
			_contentEntries : function( groups, query ) {

				const palette = Nino.admin.palette;
				const words = palette.words( query );
				const entries = [];
				const textOf = function( value ) { return typeof value === 'string' ? value : '' };

				( Array.isArray( groups ) === true ? groups : [] ).forEach( function( group ) {

					if( group === null || typeof group !== 'object' || typeof group.screen !== 'string' || textOf( group.label ) === '' )
						return;

					const name = group.label;

					( Array.isArray( group.hits ) === true ? group.hits : [] ).forEach( function( hit ) {

						if( hit === null || typeof hit !== 'object' || textOf( hit.label ) === '' || typeof hit.tab !== 'string' || Array.isArray( hit.parts ) === false )
							return;

						const hint = textOf( hit.hint );
						const prefix = name+ ' \u00B7 ';
						const ranges = [ [], [] ];

						// Every word is marked where it stands in the label or the hint, a word that is in neither is not marked and the hit stays
						words.forEach( function( word ) {

							const found = palette._scan( [ palette.fold( hit.label ), palette.fold( hint ) ], [ word ] );

							if( found !== null ) {
								found.ranges[0].forEach( function( range ) { ranges[0].push( range ) } );
								found.ranges[1].forEach( function( range ) { ranges[1].push( [ range[0] + prefix.length, range[1] + prefix.length ] ) } );
							}
						} );

						entries.push( {
							label		: hit.label,
							context	: hint === '' ? name : prefix+ hint,
							run			: function() { Nino.admin.router.open( hit.tab, hit.parts ) },
							ranges	: [ palette._merge( ranges[0] ), palette._merge( ranges[1] ) ],
							mark		: palette._languageMark( textOf( hit.locale ) ),
						} );
					} );

					if( group.more === true )
						entries.push( {
							label		: Nino.adminUi.format( Nino.adminUi.text('/_admin/palette/more'), name ),
							context	: '',
							run			: function() { Nino.admin.router.open( group.screen, [] ) },
							ranges	: [ [], [] ],
							mark		: '',
						} );
				} );

				return entries;
			},

			/**
			 *	The key of the keyboard: Ctrl+K, Cmd+K. Not Alt, not Shift, not a held key, not a composition (an IME). The key is taken from
			 *	the browser wherever it is pressed - a field too - because the browser would put the focus in its own search field with it.
			 *	It opens the palette, and closes it where it is open, but opens nothing over another dialog (the record of an entry
			 *	included, a question, the sheet of properties, the session dialog): what stands over the page is answered first
			 *
			 *	@param		{KeyboardEvent}	ev
			 *
			 *	@return		void
			 */
			shortcut : function( ev ) {

				if( ( ev.ctrlKey !== true && ev.metaKey !== true ) || ev.altKey === true || ev.shiftKey === true || String( ev.key ).toLowerCase() !== 'k' )
					return;

				if( ev.isComposing === true || ev.keyCode === 229 )
					return;

				ev.preventDefault();

				if( ev.repeat === true )
					return;

				const palette = Nino.admin.palette;

				if( palette._handle !== null ) {
					palette._handle.close( 'cancel' );
					return;
				}

				// The question of Ctrl+S: any dialog that is open, whatever it is (the sheet of properties is one). open() asks for the
				// dialogs of the blocks that are on their way as well
				if( typeof dc.querySelectorAll === 'function' && dc.querySelectorAll('dialog[open]').length > 0 )
					return;

				palette.open();
			},

			/**
			 *	Open the palette
			 *
			 *	@return		{boolean}		false where it, or another dialog, is open
			 */
			open : function() {

				const palette = Nino.admin.palette;
				const text = function( key ) { return Nino.content.getText( key ) };

				if( palette._handle !== null || Nino.adminUi._choiceOpen === true || Nino.adminUi._sheet !== null )
					return false;

				// A browser that has no <dialog> has no palette: the dialog of the blocks would ask its question with confirm()
				if( typeof dc.createElement('dialog').showModal !== 'function' )
					return false;

				const root = Nino.adminUi.el( 'div', 'nino-admin-palette' );
				const list = Nino.adminUi.el( 'div', 'nino-admin-palette-list' );
				const empty = Nino.adminUi.el( 'p', 'nino-admin-palette-empty', text('/_admin/palette/nomatch') );
				const field = dc.createElement('input');
				let options = [];
				let active = -1;
				let picked = null;
				let handle = null;

				// The group "Contents", which belongs to this dialog: state is null (no group), 'wait' (asked, not answered) or 'done'; seq numbers the
				// questions, so that only the answer to the last one is drawn; moved says that the person chose an option since the last key
				const found = { state : null, groups : [], seq : 0, timer : null };
				let moved = false;
				let closed = false;

				list.id = 'nino-admin-palette-list';
				list.setAttribute( 'role', 'listbox' );
				list.setAttribute( 'aria-label', text('/_admin/palette/title') );

				empty.setAttribute( 'role', 'status' );
				empty.hidden = true;

				field.type = 'text';
				field.className = 'nino-admin-input nino-admin-palette-field';
				field.autocomplete = 'off';
				field.spellcheck = false;
				field.placeholder = text('/_admin/palette/search');
				field.setAttribute( 'role', 'combobox' );
				field.setAttribute( 'aria-label', text('/_admin/palette/search') );
				field.setAttribute( 'aria-autocomplete', 'list' );
				field.setAttribute( 'aria-controls', list.id );
				field.setAttribute( 'aria-expanded', 'false' );

				// The option that is chosen: said by the field (the focus stays in it), shown by the list
				const choose = function( at, scroll ) {

					active = at;

					options.forEach( function( option, index ) { option.el.setAttribute( 'aria-selected', index === at ? 'true' : 'false' ) } );

					if( at < 0 || at >= options.length ) {
						field.removeAttribute('aria-activedescendant');
						return;
					}

					field.setAttribute( 'aria-activedescendant', options[at].el.id );

					if( scroll === true && typeof options[at].el.scrollIntoView === 'function' )
						options[at].el.scrollIntoView( { block : 'nearest' } );
				};

				// An answer: the dialog closes with it, and the entry runs once the focus is back (see onClose)
				const answer = function( at ) {

					if( picked !== null || at < 0 || at >= options.length )
						return;

					picked = options[at].entry;

					// A held Enter went down for the field: its repeats must not reach the control that gets the focus back, or do twice what the entry does
					Nino.adminUi._fenceEnter();
					handle.close( 'cancel' );
				};

				// The server is asked for contents once the person has paused: every key makes the questions before it void
				const ask = function() {

					found.seq++;
					wn.clearTimeout( found.timer );
					found.timer = null;
					found.groups = [];

					const query = field.value.trim();

					if( Array.from( palette.words( query ).join(' ') ).length < palette.FIND_MIN ) {
						found.state = null;
						return;
					}

					const seq = found.seq;
					found.state = 'wait';
					found.timer = wn.setTimeout( function() {

						found.timer = null;

						Nino.adminUi.api.call( 'admin/find', { q : query, locale : Nino.admin.workLocale.current }, function( status, body ) {

							if( closed === true || seq !== found.seq )
								return;

							const ok = status === 200 && body !== null && typeof body === 'object' && Array.isArray( body.groups ) === true;

							found.state = ok === true ? 'done' : null;
							found.groups = ok === true ? body.groups : [];
							render( true );
						} );
					}, palette.FIND_DELAY );
				};

				// keep: an option the person chose stays the chosen one when the answer comes and the rows move
				const render = function( keep ) {

					const groups = palette._collect( field.value );
					const kept = keep === true && moved === true && options[active] !== undefined ? options[active].key : null;

					while( list.firstChild !== null )
						list.removeChild( list.firstChild );

					options = [];

					if( found.state !== null ) {

						const entries = found.state === 'done' ? palette._contentEntries( found.groups, field.value.trim() ) : [];

						groups.unshift( {
							name		: 'contents',
							label		: text('/_admin/palette/group/contents'),
							status	: found.state === 'wait' ? text('/_admin/palette/contents/searching') : ( entries.length === 0 ? text('/_admin/palette/contents/none') : '' ),
							entries	: entries,
						} );
					}

					groups.forEach( function( group, index ) {

						const box = Nino.adminUi.el( 'div', 'nino-admin-palette-group' );
						const title = Nino.adminUi.el( 'div', 'nino-admin-palette-group-title', group.label );

						title.id = 'nino-admin-palette-group-'+ index;
						title.setAttribute( 'role', 'presentation' );
						box.setAttribute( 'role', 'group' );
						box.setAttribute( 'aria-labelledby', title.id );
						box.appendChild( title );

						if( typeof group.status === 'string' && group.status !== '' )
							box.appendChild( Nino.adminUi.el( 'p', 'nino-admin-palette-empty', group.status ) );

						group.entries.forEach( function( entry ) {

							const at = options.length;
							const row = Nino.adminUi.el( 'div', 'nino-admin-palette-option' );
							const name = Nino.adminUi.el( 'span', 'nino-admin-palette-label' );

							row.id = 'nino-admin-palette-option-'+ at;
							row.setAttribute( 'role', 'option' );
							row.setAttribute( 'aria-selected', 'false' );
							palette._fill( name, entry.label, entry.ranges[0] );
							row.appendChild( name );

							if( entry.context !== '' ) {
								const context = Nino.adminUi.el( 'span', 'nino-admin-palette-context' );
								palette._fill( context, entry.context, entry.ranges[1] );
								const sep = Nino.adminUi.el( 'span', 'nino-admin-palette-sep', '\u00B7' );
								sep.setAttribute( 'aria-hidden', 'true' );
								row.appendChild( sep );
								row.appendChild( context );
							}

							// The language of a hit, the code in capitals
							if( typeof entry.mark === 'string' && entry.mark !== '' )
								row.appendChild( Nino.adminUi.el( 'span', 'nino-admin-palette-context', entry.mark ) );

							// A press must not take the focus out of the field
							row.addEventListener( 'mousedown', function( event ) { event.preventDefault() } );
							row.addEventListener( 'mousemove', function() { if( active !== at ) { moved = true; choose( at ) } } );
							row.addEventListener( 'click', function() { answer( at ) } );
							box.appendChild( row );
							options.push( { el : row, entry : entry, group : group.name, key : [ group.name, entry.label, entry.context, entry.mark ?? '' ].join('\n') } );
						} );

						list.appendChild( box );
					} );

					// The group "Contents" says by itself that it found nothing
					empty.hidden = options.length > 0 || found.state !== null;
					field.setAttribute( 'aria-expanded', options.length > 0 ? 'true' : 'false' );

					// The chosen one: the one the person chose, else the first option of a group of the page - a command typed and answered with Enter
					// runs, whatever the server has found - and only where there is none, the first hit
					let at = kept === null ? -1 : options.findIndex( function( option ) { return option.key === kept } );

					if( at === -1 )
						at = Math.max( options.findIndex( function( option ) { return option.group !== 'contents' } ), 0 );

					choose( options.length > 0 ? at : -1, true );
				};

				field.addEventListener( 'input', function() {
					moved = false;
					ask();
					render();
				} );

				// The arrows walk the options over the groups and round the ends; Home and End are the field's. Enter does what the option does
				field.addEventListener( 'keydown', function( event ) {

					if( event.isComposing === true || event.keyCode === 229 )
						return;

					if( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {

						event.preventDefault();

						if( options.length > 0 ) {
							moved = true;
							choose( event.key === 'ArrowDown' ? ( active + 1 ) % options.length : ( active <= 0 ? options.length - 1 : active - 1 ), true );
						}

						return;
					}

					if( event.key !== 'Enter' || event.ctrlKey === true || event.metaKey === true || event.altKey === true )
						return;

					event.preventDefault();

					// A held Enter does what it did once
					if( event.repeat !== true )
						answer( active );
				} );

				root.appendChild( field );
				root.appendChild( list );
				root.appendChild( empty );
				render();

				// No row of buttons: the dialog is left by Escape, by a press on the surface behind it, and by the key that opened it
				const bar = dc.createElement('div');
				bar.hidden = true;

				return Nino.adminUi.choiceDialog( {
					title			: text('/_admin/palette/title'),
					message		: text('/_admin/palette/title'),
					content		: root,
					bar				: bar,
					size			: 'form',
					className	: 'nino-admin-palette-dialog',
					dismiss		: true,
					focus			: field,
					choices		: [ { value : 'cancel', label : text('/_admin/common/label/close'), kind : 'secondary' } ],
					onOpen		: function( opened ) {
						handle = opened;
						palette._handle = opened;
					},
					onChoose	: function() {},
					onClose		: function() {

						palette._handle = null;

						// An answer that comes after this draws nothing
						closed = true;
						found.seq++;
						wn.clearTimeout( found.timer );
						found.timer = null;

						const entry = picked;
						picked = null;

						if( entry !== null )
							entry.run();
					},
				} );
			},

			// --- the addresses visited in this session ---------------------------------------------------

			/**
			 *	The key of the list of this account: where there is no account on the page, none
			 *
			 *	@return		{string}
			 */
			_key : function() {

				const mail = dc.getElementById('admin-user-email');
				const account = mail === null || mail === undefined ? '' : String( mail.textContent ).trim();

				return account === '' ? '' : Nino.admin.palette.STORAGE_KEY+ account;
			},

			/**
			 *	The recent addresses of this account, newest first: [ { hash, screen, parts, name, context } ]. What the storage holds that
			 *	is not of this form is left out
			 *
			 *	@return		{Array}
			 */
			_recent : function() {

				const palette = Nino.admin.palette;
				const key = palette._key();

				if( key === '' )
					return [];

				let raw;
				let held = [];

				// Where the browser has no storage to give, the page has kept the list itself
				try {
					raw = wn.sessionStorage.getItem( key );
				} catch( thrown ) {
					raw = JSON.stringify( palette._memory[key] ?? [] );
				}

				try {
					held = JSON.parse( raw ?? '[]' );
				} catch( thrown ) {
					// What is in the storage is not a list: there is none
				}

				const part = function( one ) { return typeof one === 'string' || ( one !== null && typeof one === 'object' && typeof one.word === 'string' ) };

				return ( Array.isArray( held ) === true ? held : [] ).filter( function( item ) {
					return item !== null && typeof item === 'object' && typeof item.hash === 'string' && typeof item.screen === 'string' && typeof item.name === 'string'
						&& typeof item.context === 'string' && Array.isArray( item.parts ) === true && item.parts.every( part );
				} ).slice( 0, palette.RECENT + 1 );
			},

			/**
			 *	Keep the list of this account
			 *
			 *	@param		{Array}		list
			 *
			 *	@return		void
			 */
			_keep : function( list ) {

				const palette = Nino.admin.palette;
				const key = palette._key();

				if( key === '' )
					return;

				palette._memory[key] = list;

				try {
					wn.sessionStorage.setItem( key, JSON.stringify( list ) );
				} catch( thrown ) {
					// No sessionStorage, or no room in it: the list lives as long as the page does
				}
			},

			/**
			 *	Forget what was visited: every account's list - at the log out, where the next sign-in is not to find the names of this one
			 *
			 *	@return		void
			 */
			forget : function() {

				const palette = Nino.admin.palette;

				palette._memory = {};

				try {
					Object.keys( wn.sessionStorage ).filter( function( key ) { return key.indexOf( palette.STORAGE_KEY ) === 0 } ).forEach( function( key ) { wn.sessionStorage.removeItem( key ) } );
				} catch( thrown ) {
					// No sessionStorage: nothing was kept there
				}
			},

			/**
			 *	The name of a screen as a person reads it: its panel, and behind it the tab where it is a tab - "Design · Fonts" - as the
			 *	title of the document says it. The name of the link of the rail and of the button of the tab, as retitle() reads them
			 *
			 *	@param		{string}	screen		A panel's or a tab's uri
			 *
			 *	@return		{string}					'' for a screen the page has not
			 */
			_nameOf : function( screen ) {

				const at = Nino.admin.router._locate( screen );

				if( at === null )
					return '';

				const link = Array.from( dc.querySelectorAll('#admin-nav-wrap a[data-panel]') ).find( function( one ) { return one.dataset.panel === at.panel } );
				const label = link === undefined ? null : link.querySelector('.nino-admin-nav-label');
				const names = [ label === null ? '' : String( label.textContent ).trim() ];

				if( screen !== at.panel )
					names.push( Nino.admin.palette._tabName( at.panel, screen ) );

				return names.filter( function( name ) { return name !== '' } ).join(' \u00B7 ');
			},

			/**
			 *	The name of a tab: the first thing of its button, a count behind it is no part of the name (as retitle() reads it)
			 *
			 *	@param		{string}	panel
			 *	@param		{string}	screen		The uri of the tab
			 *
			 *	@return		{string}
			 */
			_tabName : function( panel, screen ) {

				const pane = dc.getElementById( 'admin-content-'+ panel );

				if( pane === null || pane === undefined )
					return '';

				const button = Array.from( pane.querySelectorAll(':scope > .admin-panel-head > .admin-panel-tabs > button[data-tab]') ).find( function( one ) { return one.dataset.tab === screen } );

				return button === undefined || button.firstChild === null ? '' : String( button.firstChild.textContent ).trim();
			},

			/**
			 *	The title of the record that is open, '' where none is
			 *
			 *	@return		{string}
			 */
			_recordTitle : function() {

				const title = dc.querySelector('dialog.nino-admin-record[open] .nino-admin-dialog-title');

				return title === null || title === undefined ? '' : String( title.textContent ).trim();
			},

			/**
			 *	The screen the address names has been reached: remember the address, as the newest of the list. Called at the two places that
			 *	see every move - the end of a switch of panel or tab, and the shell's write of an address - so that the address a question
			 *	about unsaved input kept the person from is not in it. Its name is the title of the screen, "Panel · Tab", or the title of the
			 *	record that is open; a record that opens a moment after the address was written gives its title later (see _watch())
			 *
			 *	@param		{boolean}	[replace]		The address replaced the entry the browser is on (a panel writing its own level over the shell's): it takes the place of the newest address of the list and is no second one
			 *
			 *	@return		void
			 */
			visit : function( replace ) {

				const palette = Nino.admin.palette;
				const at = Nino.admin.router.current();

				if( at.known !== true || at.panel === '' || palette._key() === '' )
					return;

				const screen = palette._nameOf( at.panel );
				const record = palette._recordTitle();
				const hash = wn.location.hash;
				const parts = at.parts.map( function( part, index ) { return at.parts.words !== undefined && at.parts.words[index] === true ? { word : part } : part } );
				const entry = { hash : hash, screen : at.panel, parts : parts, name : ( record === '' ? screen : record ).slice( 0, 200 ), context : record === '' ? '' : screen };
				const list = palette._recent();

				if( entry.name === '' )
					return;

				// The panel's own level over the shell's address of the same screen is one visit. A record that has a name (context) is a visit of its own, which a close or a step to the next one writes over
				if( replace === true && list.length > 0 && list[0].screen === at.panel && list[0].context === '' )
					list.shift();

				if( replace !== true && list.length > 0 && JSON.stringify( list[0] ) === JSON.stringify( entry ) )
					return;

				palette._keep( [ entry ].concat( list.filter( function( held ) { return held.hash !== hash } ) ).slice( 0, palette.RECENT + 1 ) );
			},

			/**
			 *	A record opened after its address was written: the newest address is the record's, and it is named by it
			 *
			 *	@param		{string}	title
			 *
			 *	@return		void
			 */
			_rename : function( title ) {

				const palette = Nino.admin.palette;
				const name = String( title ).trim().slice( 0, 200 );
				const list = palette._recent();

				if( name === '' || list.length === 0 || list[0].hash !== wn.location.hash || list[0].name === name )
					return;

				if( list[0].context === '' )
					list[0].context = list[0].name;

				list[0].name = name;
				palette._keep( list );
			},

			/**
			 *	Follow the records: one that opens is named by its title, and one whose title changes (the next entry in the same dialog)
			 *	by the new one. The dialogs stand directly in the page wrap, the title is watched for as long as its record is open
			 *
			 *	@return		void
			 */
			_watch : function() {

				const wrap = dc.getElementById('admin-page-wrap');

				if( typeof wn.MutationObserver !== 'function' || wrap === null || wrap === undefined )
					return;

				const palette = Nino.admin.palette;
				let held = null;
				let inner = null;

				new wn.MutationObserver( function() {

					const title = dc.querySelector('dialog.nino-admin-record[open] .nino-admin-dialog-title');

					if( title === held )
						return;

					if( inner !== null )
						inner.disconnect();

					held = title === undefined ? null : title;
					inner = null;

					if( held === null )
						return;

					palette._rename( held.textContent );
					inner = new wn.MutationObserver( function() { palette._rename( held.textContent ) } );
					inner.observe( held, { childList : true, characterData : true, subtree : true } );
				} ).observe( wrap, { childList : true } );
			},

			// --- the groups of the shell -----------------------------------------------------------------

			/**
			 *	"Recently visited": the addresses of this session, the newest first, without the one that is open
			 *
			 *	@return		{Array}
			 */
			_recentEntries : function() {

				return Nino.admin.palette._recent().filter( function( item ) { return item.hash !== wn.location.hash } ).slice( 0, Nino.admin.palette.RECENT ).map( function( item ) {
					return { label : item.name, context : item.context, run : function() { Nino.admin.router.open( item.screen, item.parts ) } };
				} );
			},

			/**
			 *	"Actions": the buttons of the bar of the view that is on screen - the ones that are shown and not locked - named by the view,
			 *	and the actions of the shell: the website, the appearance, the log out
			 *
			 *	@return		{Array}
			 */
			_actionEntries : function() {

				const palette = Nino.admin.palette;
				const text = function( key ) { return Nino.content.getText( key ) };
				const shown = function( el ) { return typeof el.getClientRects === 'function' ? el.getClientRects().length > 0 : el.hidden !== true };
				const entries = [];
				const pane = dc.querySelector('#admin-content-wrap > [data-panel]:not([hidden])');
				const view = palette._nameOf( Nino.admin.router.current().panel );

				if( pane !== null && pane !== undefined )
					Array.from( pane.querySelectorAll('.nino-admin-actionbar') ).filter( shown ).forEach( function( bar ) {

						Array.from( bar.querySelectorAll('button') ).filter( shown ).forEach( function( button ) {

							const label = String( button.getAttribute('aria-label') || button.textContent ).trim();

							if( label === '' || button.disabled === true || button.getAttribute('aria-disabled') === 'true' )
								return;

							entries.push( { label : label, context : view, run : function() { button.click() } } );
						} );
					} );

				const follow = dc.getElementById('admin-user-follow');

				if( follow !== null && follow !== undefined )
					entries.push( { label : text('/_admin/follow/label/view'), context : '', run : function() { follow.click() } } );

				const appearance = {
					light : text('/_admin/user/appearance/light'),
					dark : text('/_admin/user/appearance/dark'),
					system : text('/_admin/user/appearance/system'),
				};

				Array.from( dc.querySelectorAll('#admin-appearance button[data-appearance]') ).forEach( function( chip ) {

					if( appearance[chip.dataset.appearance] !== undefined )
						entries.push( { label : appearance[chip.dataset.appearance], context : text('/_admin/user/appearance'), run : function() { chip.click() } } );
				} );

				const logout = dc.getElementById('admin-user-logout');

				if( logout !== null && logout !== undefined )
					entries.push( { label : text('/_admin/user/logout'), context : '', run : function() { logout.click() } } );

				return entries;
			},

			/**
			 *	"Areas": every panel of the rail and every tab of a panel - "Design · Fonts" -, found by a search only. The links are read
			 *	as they stand in the page, whether their group is folded or not: the rail holds what the account may see
			 *
			 *	@param		{string}	query
			 *
			 *	@return		{Array}
			 */
			_areaEntries : function( query ) {

				const palette = Nino.admin.palette;

				if( palette.words( query ).length === 0 )
					return [];

				const entries = [];

				dc.querySelectorAll('#admin-nav-wrap a[data-panel]').forEach( function( link ) {

					const label = link.querySelector('.nino-admin-nav-label');
					const name = label === null ? '' : String( label.textContent ).trim();

					if( name === '' )
						return;

					entries.push( { label : name, context : '', run : function() { link.click() } } );

					const pane = dc.getElementById( 'admin-content-'+ link.dataset.panel );

					if( pane === null || pane === undefined )
						return;

					pane.querySelectorAll(':scope > .admin-panel-head > .admin-panel-tabs > button[data-tab]').forEach( function( button ) {

						const tab = button.firstChild === null ? '' : String( button.firstChild.textContent ).trim();

						// The first tab of a pane is the panel itself
						if( tab === '' || button.dataset.tab === link.dataset.panel )
							return;

						entries.push( { label : name+ ' \u00B7 '+ tab, context : '', run : function() { Nino.admin.router.open( button.dataset.tab, [] ) } } );
					} );
				} );

				return entries;
			},

			/**
			 *	Wire the page: the key, and the records that name the addresses
			 *
			 *	@return		void
			 */
			init : function() {

				if( typeof dc.addEventListener === 'function' )
					dc.addEventListener( 'keydown', Nino.admin.palette.shortcut );

				Nino.admin.palette._watch();
				Nino.admin.palette._menuEntry();
			},

			/**
			 *	The entry "Commands" of the account menu, before the way out: its key, as this keyboard writes it, is drawn at its end,
			 *	and a press closes the menu - the focus goes to the button of the account, where the palette gives it back - and opens the
			 *	palette. The menu is a disclosure and no menu of the role, so the entry is a button like the others in it
			 *
			 *	@return		void
			 */
			_menuEntry : function() {

				const entry = dc.getElementById('admin-user-commands');
				const key = dc.getElementById('admin-user-commands-key');

				if( entry === null || entry === undefined || key === null || key === undefined || typeof Nino.adminUi !== 'object' )
					return;

				const names = Nino.adminUi.keys('mod+k');

				key.textContent = names.label;
				key.setAttribute( 'aria-hidden', 'true' );
				entry.setAttribute( 'aria-keyshortcuts', names.aria );

				entry.addEventListener( 'click', function() {
					Nino.admin.navUi.close();
					Nino.admin.palette.open();
				} );
			},
		},

		/**
		 *	The keys that need no modifier: "/" puts the focus in the search field of the view that is open, "?" lists the keys of the
		 *	workbench in a dialog. The characters are read from event.key - on a German keyboard they are Shift+7 and Shift+ss, so Shift is
		 *	no reason to pass and code is never read. Neither does anything while a person is typing (a field, a select, a rich text, an
		 *	IME composition), while a menu has the focus, or over a dialog; a key that does nothing is left to the browser
		 */
		keysOfShell : {

			// The shortcuts the list names: [ the combinations of one row, the text key of what they do ]
			ROWS : [
				[ [ 'mod+k' ], '/_admin/palette/title' ],
				[ [ '/' ], '/_admin/keys/search' ],
				[ [ '?' ], '/_admin/keys/list' ],
				[ [ 'mod+s' ], '/_admin/common/label/save' ],
				[ [ 'esc' ], '/_admin/common/label/close' ],
				[ [ 'alt+shift+left', 'alt+shift+right' ], '/_admin/keys/record' ],
			],

			/**
			 *	The key "/" or "?" on the document
			 *
			 *	@param		{KeyboardEvent}	ev
			 *
			 *	@return		void
			 */
			shortcut : function( ev ) {

				if( ( ev.key !== '/' && ev.key !== '?' ) || ev.ctrlKey === true || ev.altKey === true || ev.metaKey === true )
					return;

				if( ev.repeat === true || ev.isComposing === true || ev.keyCode === 229 || ev.defaultPrevented === true )
					return;

				const keys = Nino.admin.keysOfShell;

				if( keys._typing() === true || keys._covered() === true )
					return;

				if( ev.key === '/' ) {

					if( keys.focusSearch() === true )
						ev.preventDefault();

					return;
				}

				if( keys.open() === true )
					ev.preventDefault();
			},

			/**
			 *	Whether the focus is where text is typed: a field, a select, an editable element
			 *
			 *	@return		{boolean}
			 */
			_typing : function() {

				const held = dc.activeElement;

				return held !== null && held !== undefined && ( held.isContentEditable === true || /^(INPUT|TEXTAREA|SELECT)$/.test( String( held.tagName ).toUpperCase() ) === true );
			},

			/**
			 *	Whether something stands over the view: a dialog, or a menu that is open - the menu of a menu button (Nino.adminUi._menuClose is
			 *	set while one is open), the focus on a button with aria-haspopup that is expanded or inside a role=menu, the account menu by its
			 *	toggle while the focus is on the toggle or inside the menu. The heads of accordions and the groups of the rail fold content and open nothing over the
			 *	page: they are no menu
			 *
			 *	@return		{boolean}
			 */
			_covered : function() {

				if( Nino.adminUi._choiceOpen === true || Nino.adminUi._sheet !== null )
					return true;

				if( typeof dc.querySelectorAll === 'function' && dc.querySelectorAll('dialog[open]').length > 0 )
					return true;

				const held = dc.activeElement;

				if( held === null || held === undefined || typeof held.getAttribute !== 'function' )
					return false;

				// A menu: its button says aria-haspopup (a head of an accordion or a group of the rail says aria-expanded alone and is no menu), and
				// the focus of an open menu stands on its items
				if( held.getAttribute('aria-expanded') === 'true' && held.hasAttribute('aria-haspopup') === true && held.getAttribute('aria-haspopup') !== 'false' )
					return true;

				if( typeof held.closest === 'function' && held.closest('[role="menu"]') !== null )
					return true;

				if( typeof Nino.adminUi._menuClose === 'function' )
					return true;

				const toggle = dc.getElementById('admin-nav-ui-toggle');
				const menu = dc.getElementById('admin-nav-ui-menu');

				return toggle !== null && toggle !== undefined && menu !== null && menu !== undefined && toggle.getAttribute('aria-expanded') === 'true' && ( held === toggle || menu.contains( held ) === true );
			},

			/**
			 *	Put the focus in the first search field of the open view that can be seen, and select its text. A view with none is left as it
			 *	is. Fields that sit in a dialog are not looked at: no dialog is open here, and the one in the pane is a record's own
			 *
			 *	@return		{boolean}		Whether a field has the focus
			 */
			focusSearch : function() {

				const pane = dc.querySelector('#admin-content-wrap > [data-panel]:not([hidden])');

				if( pane === null || pane === undefined )
					return false;

				const field = Array.from( pane.querySelectorAll('input[type=search]') ).find( function( input ) {
					return input.disabled !== true && input.getClientRects().length > 0 && ( typeof input.closest !== 'function' || input.closest('dialog') === null );
				} );

				if( field === undefined )
					return false;

				field.focus();
				field.select();

				return true;
			},

			/**
			 *	Open the list of the keys. The sentence under it says where they do not work: a frame of the preview takes every key
			 *	for itself, and none of them reaches the shell
			 *
			 *	@return		{boolean}		Whether the dialog opened
			 */
			open : function() {

				const text = function( key ) { return Nino.content.getText( key ) };
				const keys = Nino.admin.keysOfShell;
				const list = dc.createElement('dl');
				list.className = 'nino-admin-keys';

				keys.ROWS.forEach( function( row ) {

					const term = dc.createElement('dt');

					row[0].forEach( function( combo, at ) {

						if( at > 0 )
							term.appendChild( dc.createTextNode(' / ') );

						const kbd = dc.createElement('kbd');
						kbd.textContent = Nino.adminUi.keys( combo ).label;
						term.appendChild( kbd );
					} );

					const what = dc.createElement('dd');
					what.textContent = text( row[1] );

					list.appendChild( term );
					list.appendChild( what );
				} );

				const content = dc.createElement('div');
				content.appendChild( list );
				content.appendChild( Nino.adminUi.el( 'p', 'nino-admin-keys-note', text('/_admin/keys/preview') ) );

				return Nino.adminUi.choiceDialog( {
					title			: text('/_admin/keys/title'),
					message		: text('/_admin/keys/title'),
					content		: content,
					size			: 'form',
					choices		: [ { value : 'close', label : text('/_admin/common/label/close'), kind : 'secondary' } ],
					onChoose	: function() {},
				} );
			},

			/**
			 *	Wire the page: the key
			 *
			 *	@return		void
			 */
			init : function() {

				if( typeof dc.addEventListener === 'function' )
					dc.addEventListener( 'keydown', Nino.admin.keysOfShell.shortcut );
			},
		},

		/**
		 *	Wire up the workbench shell: logout button, and the nav that
		 *	switches between the panels the registry rendered
		 *
		 *	@return		void
		 */
		onReady : function() {

			Nino.admin.appearance.init();
			Nino.admin.navUi.init();
			Nino.admin.workLocale.init();
			Nino.admin.rail.init();
			Nino.admin.mode.init();
			Nino.admin.sessionDialog.init();
			Nino.admin.manual.init();
			Nino.adminUi.keepClear( dc.getElementById('admin-bar-wrap') );

			// The picker's <option> values are already real ?locale=xx
			// targets (see Admin::_localePickerHtml()) - navigating there
			// is all that's needed, Admin::init() reads it back server-side
			const localePicker = dc.getElementById('admin-localepicker');
			if( localePicker !== null )
				localePicker.addEventListener( 'change', function() {

					const picker = this;

					// Another interface language reloads the page and every form on it
					// The #hash goes along: the panel and the level the page was on
					// are what the person comes back to in the other language
					Nino.admin.dirty.guard( null, function() { wn.location.href = picker.value + wn.location.hash }, function() {
						Array.from( picker.options ).forEach( function( option ) { option.selected = option.defaultSelected } );
					}, true );
				} );

			const el = {
				'pageWrap'		: dc.getElementById('admin-page-wrap'),
				'userLogout'	: dc.getElementById('admin-user-logout'),
			};

			// The panels are whatever the server rendered into the rail (see
			// Admin::panels() - core and module panels alike): one nav link
			// per panel, carrying its name in data-panel, and one pane with
			// the same name. A panel's script attaches to Nino.admin.<name>
			// and answers showCurrent() when its tab is selected - a panel
			// without a script (or without that function) simply shows its
			// pane. A pane may hold tabs (see Panels::panesHtml()): a strip
			// of buttons and one tab pane per tab, each tab a panel of its
			// own with its own script and hash prefix. Nothing in here names
			// a panel, and nothing in here decides who sees one: the server
			// rendered only the panels this account may use (see
			// Admin::visiblePanels()).
			//
			// The title the page was loaded with, "Admin | <project>": what the title of the document
			// follows the screen on show with (see retitle()). A page without a title has none to follow with
			const baseTitle = typeof dc.title === 'string' && dc.title !== '' ? dc.title : null;

			// panel name (matches the hash) -> [ nav link, pane ]
			const panels = {};
			dc.querySelectorAll('#admin-nav-wrap a[data-panel]').forEach( function( link ) {
				panels[link.dataset.panel] = [ link, dc.getElementById( 'admin-content-'+ link.dataset.panel ) ];
			} );

			// tab name -> the panel whose pane holds it, and per panel the tab
			// last open, so coming back to a panel through the rail lands where
			// you left it (see fromRail()). Only a pane's direct children count:
			// a panel's own markup (the Builder's, say) may use data-tab for its
			// own purposes
			const tabOwner = {};
			const lastTab  = {};
			Object.keys( panels ).forEach( function( panel ) {
				if( panels[panel][1] !== null )
					panels[panel][1].querySelectorAll(':scope > div[data-tab]').forEach( function( pane ) { tabOwner[pane.dataset.tab] = panel } );
			} );

			const links = Object.keys( panels ).map( function( panel ) { return panels[panel][0] } );

			// What is on screen now: the panel, and the tab of it that is open (the
			// panel's own name where it has none). The rail's moves leave this
			const screen = { panel : null, name : null };

			/**
			 *	Hand a panel, or one of its tabs, the screen: its state class
			 *	first (router.set() ignores writes from a panel that isn't on
			 *	screen), then its own "re-show whatever it's currently on",
			 *	which is also what re-syncs the hash
			 *
			 *	@param		{string}	name					A panel or tab uri
			 *
			 *	@return		void
			 */
			function show( name ) {
				// Swap the state class without touching the rest: the shell also
				// carries its design-system classes (see style.css), and
				// assigning className outright dropped them
				Nino.adminUi.setStateClass( el.pageWrap, 'show-'+ name );
				const module = Nino.admin[name];
				if( module && typeof module.showCurrent === 'function' )
					module.showCurrent();
			}

			/**
			 *	Switch panel and mark the clicked link active - each panel keeps
			 *	its own drill-down state, switching never resets it, so jumping
			 *	back and forth is always exactly where you left it. A pane with
			 *	tabs opens on the requested one, else its first - the panel's own
			 *	screen: what the rail passes for a panel that was open before is
			 *	the tab last open (see fromRail()).
			 *
			 *	A move to another panel leaves the one on screen, and what that
			 *	holds unsaved - in the panel or in a tab of it - is asked about first,
			 *	with the question the back link of a form asks: Save, Discard or
			 *	Cancel (see Nino.admin.dirty.guard()). Cancel keeps the panel and
			 *	puts the rail back as it was - the select of the phone, and the
			 *	address where the move came from a step through the history or an
			 *	address typed, written over by the screen's own where the panel
			 *	writes none of its own. Discard lets the entries forget, and then
			 *	leaves the forms they held the way their back links do (see
			 *	Nino.admin.dirty._close()): the pane stays in memory, and would come
			 *	back with the discarded input in it. A move inside the pane, from one
			 *	of its tabs to another, leaves nothing
			 *
			 *	@param		{string}	panel					Panel name
			 *	@param		{string}	[tab]					One of its tabs
			 *	@param		{boolean}	[push]				The person's own move - a click on the rail, a tab or the phone's select - so it adds a history entry for Back to return to. Left out, the address only follows (the hash on load, a step through the history, the arrow keys of a tab strip)
			 *	@param		{Function}	[then]			Called once the panel is on screen - at once, or after the question was answered
			 *
			 *	@return		void
			 */
			function selectTab( panel, tab, push, then ) {

				const move = function() {

					// Consumed by the first write to the address, wherever it comes from:
					// a panel's own showCurrent() or settle() below
					Nino.admin.router._push = push === true;

					try {
						openTab( panel, tab );
					}
					finally {
						Nino.admin.router._push = false;
					}

					if( typeof then === 'function' )
						then();
				};

				// A form that failed to save is brought on screen as it stands (see
				// dirty.init() below), and a move inside the pane leaves nothing
				if( panels[panel] === undefined || screen.panel === null || panel === screen.panel || Nino.admin.router._keep === true ) {
					move();
					return;
				}

				// The step through the history that brought the move, if one did, and the
				// address it came from: a typed one has no step to take back, and is put back by hand
				const step = Nino.admin.router._step;
				const was = Nino.admin.router._was;
				// A pane with a screen of its own draws it as its first tab, named like the
				// panel (see Panels::panesHtml()): the panel is in the list once, or its entry
				// would be saved twice and its back link pressed twice
				const names = [ screen.panel ].concat( Object.keys( tabOwner ).filter( function( name ) { return tabOwner[name] === screen.panel && name !== screen.panel } ) );
				const held = Nino.admin.dirty.dirtyNames( names );

				Nino.admin.dirty.guard( names, function( answered ) {

					move();

					// Left behind, the forms would come back as they were. The panel is hidden
					// by now, so nothing here takes the focus from where the move put it
					if( answered === 'discard' )
						held.forEach( Nino.admin.dirty._close );
				}, function() {

					Nino.admin.navGroups.show( screen.panel );

					// A step the history can take back is taken back; an address that was typed
					// is written over by the one it replaced - the panel's own level, which its
					// showCurrent() may not write - or by the screen's where there was none
					if( Nino.admin.router._undo( step ) === false && Nino.admin.router.current().panel !== screen.name ) {
						show( screen.name );
						Nino.admin.router.restore( was, screen.name );
					}
				} );
			}

			/**
			 *	The rail's move to a panel - its link, or the select that stands for
			 *	the rail on a phone: the person's own move, to the tab last open in
			 *	that panel, so that coming back lands where you left it, and the
			 *	address written is that tab's. A panel not opened before, or whose
			 *	tab is gone, opens on its first. The address #<panel>, typed, linked
			 *	or written by a panel's own back link, is the other way in and does
			 *	not remember: it opens the panel's own screen, its first tab (see
			 *	openTab()), and #<tab> opens that tab
			 *
			 *	@param		{string}		panel					Panel name
			 *	@param		{Function}	[then]			Called once the panel is on screen - at once, or after the question was answered
			 *
			 *	@return		void
			 */
			function fromRail( panel, then ) {
				selectTab( panel, lastTab[panel], true, then );
			}

			/**
			 *	Put the focus on the name of the panel a person has just opened from
			 *	the rail. The pane is new to them, and the Tab key would otherwise
			 *	carry on from the link they pressed - through the rest of the rail -
			 *	to the first control of a page they have not read yet. The name is the
			 *	h2 of the pane's head: it takes the focus and is no stop of the Tab key
			 *
			 *	@param		{string}	panel					Panel name
			 *
			 *	@return		void
			 */
			function focusTitle( panel ) {

				const pane		= panels[panel] === undefined ? null : panels[panel][1];
				const title		= pane === null ? null : pane.querySelector(':scope > .admin-panel-head > .admin-panel-title');

				if( title === null )
					return;

				title.setAttribute( 'tabindex', '-1' );
				title.focus();
			}

			/**
			 *	The title of the document follows the screen: its name, the panel's name behind
			 *	it where the screen is a tab, then the title the page was loaded with - "Slots -
			 *	Images | Admin | Project". What a person sees in the tab of the browser and in
			 *	its history says where they are
			 *
			 *	@param		{string}		panel					The panel on screen
			 *	@param		{string}		[tab]					The tab of it that is open, left out for a pane with no tabs
			 *
			 *	@return		void
			 */
			function retitle( panel, tab ) {

				if( baseTitle === null )
					return;

				const label = panels[panel][0].querySelector('.nino-admin-nav-label');
				const names = [];

				if( tab !== undefined && panels[panel][1] !== null ) {
					const button = Array.from( panels[panel][1].querySelectorAll(':scope > .admin-panel-head > .admin-panel-tabs > button[data-tab]') ).find( function( btn ) { return btn.dataset.tab === tab } );

					// The label is the first thing of the button: a count at it is a badge behind it, no part of the name
					if( button !== undefined && button.firstChild !== null && tab !== panel )
						names.push( String( button.firstChild.textContent ).trim() );
				}

				if( label !== null )
					names.push( String( label.textContent ).trim() );

				const name = names.filter( function( part ) { return part !== '' } ).join(' - ');

				dc.title = name === '' ? baseTitle : name+ ' | '+ baseTitle;
			}

			/**
			 *	What selectTab() does, without the history entry. A pane with tabs
			 *	opens on `tab` where it has it, else on its first tab, the panel's own
			 *	screen - that is what the address #<panel> asks for
			 *
			 *	@param		{string}	panel
			 *	@param		{string}	[tab]
			 *
			 *	@return		void
			 */
			function openTab( panel, tab ) {
				const target = panels[panel];
				if( target === undefined )
					return;
				/*	Which panel is open, said as well as drawn: the rail marked it
					with a class the stylesheet paints and nothing else, so a screen
					reader read the navigation as twelve links with nothing to tell
					them apart. aria-current is removed rather than set to "false"
					on the others - "false" is a value the attribute has, and it
					reads as "this one is not the current page", which is not
					something eleven links need to say	*/
				links.forEach( function( t ) {

					const open = t === target[0];

					t.classList.toggle( 'active', open );

					if( open === true )
						t.setAttribute( 'aria-current', 'page' );
					else
						t.removeAttribute( 'aria-current' );
				} );
				// The panes start hidden (see Panels::panesHtml()); showing one
				// is a plain attribute flip, so no stylesheet has to know the
				// panel names either
				dc.querySelectorAll('#admin-content-wrap > [data-panel]').forEach( function( pane ) { pane.hidden = pane.dataset.panel !== panel } );
				// A workspace panel (layout() in the panel contract, carried
				// on the link as data-layout) gets the whole width and, unless
				// the account pinned the rail, a folded one - see rail
				Nino.admin.rail.layout( target[0].dataset.layout === 'workspace' );
				// ...and its group is open, whatever was folded
				Nino.admin.navGroups.show( panel );
				// ...and its link is in sight. Opened from the address, from
				// Back or on load the link may sit below the fold of a long
				// rail (39 links measured 1464 px in a rail 496 px high).
				// 'nearest' rolls only the rail, the one box between the link
				// and the page that scrolls; with no behavior it jumps, so
				// there is no motion to spare a person who asks for less of it.
				// Under 64 rem the link is hidden and the call does nothing
				target[0].scrollIntoView( { block : 'nearest' } );

				const pane 			= target[1];
				const tabPanes	= pane === null ? [] : Array.from( pane.querySelectorAll(':scope > div[data-tab]') );

				screen.panel = panel;

				if( tabPanes.length === 0 ) {
					screen.name = panel;
					retitle( panel );
					show( panel );
					Nino.admin.router.settle( panel );
					Nino.admin.palette.visit();
					return;
				}

				const names 	= tabPanes.map( function( p ) { return p.dataset.tab } );
				const current = names.indexOf( tab ) !== -1 ? tab : names[0];
				lastTab[panel] = current;

				tabPanes.forEach( function( p ) { p.hidden = p.dataset.tab !== current } );
				pane.querySelectorAll(':scope > .admin-panel-head > .admin-panel-tabs > button[data-tab]').forEach( function( btn ) {
					const active = btn.dataset.tab === current;
					btn.classList.toggle( 'is-active', active );
					btn.setAttribute( 'aria-selected', active ? 'true' : 'false' );
					// One tab stop per strip, the tab that is open - see
					// Nino.adminUi.tabKeys(), which moves it from the arrows
					btn.tabIndex = active ? 0 : -1;
				} );

				screen.name = current;
				retitle( panel, current );
				show( current );
				Nino.admin.router.settle( current );
				Nino.admin.palette.visit();
			}

			/**
			 *	Select whichever panel or tab the current #hash points at,
			 *	defaulting to the first panel in the rail when there's none (or
			 *	it doesn't name a real one) - the panel's own init() separately
			 *	drills into the exact sub-state once its data has loaded.
			 *
			 *	The first panel rather than a named one: every screen is a
			 *	module (see Admin::modules()), Dashboard included, and a
			 *	workbench delivered without it - or an account that may not
			 *	see it - still has to land somewhere. With no panel at all
			 *	there is nothing to select and nothing to do
			 *
			 *	@return		void
			 */
			function selectTabFromHash() {
				const name = Nino.admin.router.current().panel;
				if( panels[name] !== undefined )
					return selectTab( name );
				if( tabOwner[name] !== undefined )
					return selectTab( tabOwner[name], name );
				const first = Object.keys( panels )[0];
				if( first !== undefined )
					selectTab( first );
			}

			// Bind events - the rail itself always stays visible, local
			// "‹ Back" links inside each panel handle drilling back up a level
			// The logout request goes out first and the page leaves in its answer,
			// so the browser's own question would come after the session is gone
			el.userLogout.addEventListener( 'click', function() {
				// A page older than the last sign-in holds a token the logout is refused for: it asks for the current one once, as every other request of the workbench does
				Nino.admin.dirty.guard( null, function() {
					// The names of the places this account visited are not for the next sign-in of this tab
					Nino.admin.palette.forget();
					Nino.auth.logout( '[[/nino/dir]]/_admin', function( done ) {
						Nino.adminUi.api.renew( function( info ) { done( info !== null && info.user !== '' ) } );
					} );
				}, undefined, true );
			} );
			// The link is a real one (href="#<panel>"): a click that asks the
			// browser for something else - a new tab, a new window, a download -
			// is its own to answer, the plain one is the workbench's
			Object.keys( panels ).forEach( function( panel ) {
				panels[panel][0].addEventListener( 'click', function( ev ) {
					if( ev.defaultPrevented === true || ( ev.button || 0 ) !== 0 || ev.metaKey === true || ev.ctrlKey === true || ev.shiftKey === true || ev.altKey === true )
						return;
					ev.preventDefault();
					fromRail( panel, function() { focusTitle( panel ) } );
				} );
			} );
			// The skip link is a real one, and the address belongs to the router: an
			// anchor jump would write #admin-content-wrap into it and be answered as a
			// panel. The jump is made here, onto the pane, and writes nothing. The pane
			// can take the focus for the jump only: one that always could would take it
			// from a click on any text in it, and the Tab key would start again at its
			// first control instead of after the text that was clicked
			// The focus does not scroll (focus() leaves a pane that is partly in view
			// where it is, with its start above the screen): the pane goes back to its
			// own start and the page to the pane, whose scroll margin keeps it clear of the rail
			const content = dc.getElementById('admin-content-wrap');
			dc.querySelectorAll('.nino-admin-skip').forEach( function( skip ) {
				skip.addEventListener( 'click', function( ev ) {
					ev.preventDefault();
					if( content === null )
						return;
					content.setAttribute( 'tabindex', '-1' );
					content.addEventListener( 'blur', function() { content.removeAttribute('tabindex') }, { once : true } );
					content.focus( { preventScroll : true } );
					content.scrollTop = 0;
					content.scrollIntoView( { block : 'start' } );
				} );
			} );
			// The strip stands in the pane's head, beside the panel's name
			// (see Panels::panesHtml()) - a strip a panel's own script puts
			// there later (Nino.adminUi.panelHead()) drives itself
			dc.querySelectorAll('#admin-content-wrap > [data-panel] > .admin-panel-head > .admin-panel-tabs').forEach( function( strip ) {

				const owner 	= strip.closest('[data-panel]').dataset.panel;
				const buttons	= Array.from( strip.querySelectorAll(':scope > button[data-tab]') );

				buttons.forEach( function( btn, at ) {

					btn.addEventListener( 'click', function() { selectTab( owner, btn.dataset.tab, true ) } );

					/*	A strip nobody has opened yet still has to say which of its
						tabs is the one on screen. The panes are rendered with every
						button aria-selected="false" (see Panels::$html) and only the
						panel the shell opens on ever went through selectTab(), so
						every other strip announced a tablist with no selected tab and
						handed out one tab stop per tab. The first one is what
						selectTab() will open when the panel is reached, so the strip
						says so from the start	*/
					btn.classList.toggle( 'is-active', at === 0 );
					btn.setAttribute( 'aria-selected', at === 0 ? 'true' : 'false' );
					btn.tabIndex = at === 0 ? 0 : -1;
				} );

				// The arrows, Home and End, from the design system - the strip is
				// announced as a tablist, so it answers to the keys one answers to
				Nino.adminUi.tabKeys( buttons, function( at ) { selectTab( owner, buttons[at].dataset.tab ) } );
			} );

			// The group headings and, below 64rem, the select that stands for the
			// strip - read from the rail as rendered, before the first panel is
			// selected so that one finds its group and its entry
			Nino.admin.navGroups.init( function( panel ) { fromRail( panel ) } );

			// Restore the panel from a refresh/deep link, and react to manual hash
			// edits or the browser back/forward buttons (our own updates use
			// pushState and replaceState, which never fire hashchange, so this only
			// ever reacts to real user navigation - and a step through the history
			// never adds an entry itself: selectTab() is not asked to push here)
			Nino.admin.router.start();
			selectTabFromHash();
			wn.addEventListener( 'hashchange', function( ev ) {

				// Where the address was before it changed: the fragment of the one it replaced
				const old = ev !== undefined && typeof ev.oldURL === 'string' ? ev.oldURL : '';
				Nino.admin.router._was = old.indexOf('#') === -1 ? '' : old.slice( old.indexOf('#') );

				try {
					if( Nino.admin.router.arrive() === true )
						selectTabFromHash();
				}
				finally {
					// What was answered synchronously is over; a question that is open
					// holds its own reference to the step (see router.leave()) and to the address
					Nino.admin.router._step = null;
					Nino.admin.router._was = '';
				}
			} );
			// A traversal between two entries of the same address fires no
			// hashchange; the number of the entry the browser is on still follows
			wn.addEventListener( 'popstate', function() {
				Nino.admin.router._index = Nino.admin.router._stateIndex() ?? Nino.admin.router._index;
			} );

			Nino.admin.palette.init();
			Nino.admin.keysOfShell.init();

			// A form that failed to save is brought on screen by the name of
			// its panel or tab - a tab first, since 'elements' is both
			Nino.admin.dirty.init( function( name ) {
				Nino.admin.router._keep = true;
				try {
					if( tabOwner[name] !== undefined )
						selectTab( tabOwner[name], name );
					else
						selectTab( name );
				}
				finally {
					Nino.admin.router._keep = false;
				}
			} );

		},
	};

	// The groups of the palette that the shell offers, in the order they stand in: the sources of the panels come after them
	Nino.admin.palette.source( 'recent', function() { return Nino.content.getText('/_admin/palette/group/recent') }, Nino.admin.palette._recentEntries );
	Nino.admin.palette.source( 'actions', function() { return Nino.content.getText('/_admin/palette/group/actions') }, Nino.admin.palette._actionEntries );
	Nino.admin.palette.source( 'areas', function() { return Nino.content.getText('/_admin/palette/group/areas') }, Nino.admin.palette._areaEntries );

	Nino.events.bindCallback( 'ready', Nino.admin.onReady );

})(window, document, document.documentElement, document.body);
