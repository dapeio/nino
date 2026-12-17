/**
 *	Nino										A compact filesystembased php framework
 *	Modules									Optional modules
 *	Nino										Framework
 *	admin.js   							Admin "Elements" panel: browse types, list/create/edit/delete
 *													the elements within a type. An element *type* itself - its
 *													title and its model - is the Types tab of this same pane
 *													(see assets/types.js), behind a permission of its own.
 *
 *													The types and the elements of a type are each the standard
 *													directory of the workbench (Nino.adminUi.directory()) and ONE
 *													element is edited in the record over it (Nino.adminUi.record()):
 *													the large dialog with the element's name in its head, the steps
 *													to the previous and the next element, and its bar at the foot.
 *													The server answers the elements of a type once, each row with
 *													the values of its element ('full' of elements/list), so that
 *													the record is drawn from its row and a step shows the next element
 *													at once. What the list leaves out - the stamps of the pictures,
 *													the buckets it is stored in - is read with elements/get when it is
 *													needed.
 *
 *													Every view has an address that survives a reload: the
 *													types (#elements), the elements of a type
 *													(#elements/elements/<type>), one element
 *													(#elements/elements/<type>/<uri>)
 *													and a new one (#elements/elements/<type>/@new - an at sign no
 *													element name has, so that an element called new keeps its
 *													own address). A record shows the language the whole workbench
 *													edits content in (Nino.admin.workLocale) and no other: it
 *													draws once more when that moves - the shell has asked about its
 *													unsaved input first - and a save writes the language on
 *													screen, so that no field is ever written into a language it
 *													is not shown in. The one exception is the copy of an element,
 *													which carries every language the original has.
 *
 *													A save leaves the person in the record and says so in its bar;
 *													a new element gets its address when it is created. The record
 *													checks itself (novalidate): what is wrong - here or in the
 *													answer of the server - is said at its field. An element that
 *													another tab or person changed since it was read is a question
 *													(overwrite or reload), for a save, a deletion and a picture alike.
 *
 *	@package								Dape/Nino
 *	@author									David Perchermeier <mail@dape.io>
 *	@link										https://github.com/dapeio/nino
 */

( function(wn,dc,dE,bd) {

	wn.Nino.admin = wn.Nino.admin || {};

	Nino.admin.elements = {

		_locales				: [],
		_currentType		: null,
		// What this account may do per type, as apiTypes() reported it:
		// { <type> : { insert, delete, update : { <field> : bool } } }. Absent
		// means unrestricted - the server is what enforces any of this, this
		// only decides which controls are worth drawing
		_rights					: {},
		// The fields that take textfills, per type, as apiTypes() reported them for this account:
		// { <type> : { <field> : form } } - only fields it may change are in it
		_fills					: {},
		// Type name -> the uri its next element would get, for the types that
		// number their own elements (see Elements::AUTOINCREMENT_PAD). Filled
		// from the same type list every form is built from, so the element form
		// knows whether to ask for a uri at all.
		_numbered				: {},
		// The types as the picker last drew them, [ { type, title, model, ... } ]
		// - what a hash that names a type is opened from (see _follow())
		_types					: [],
		// The directory of the types: drawn once and given every later set of rows, so that its search, sort and page stay
		_typesDirectory	: null,
		_currentTypeTitle	: null,
		_currentModel		: null,
		_globalKeys			: [],
		_localeKeys			: [],
		// The level on screen: 'types' (the picker) or 'list' (the elements of the current type, with the record over them)
		_level					: 'types',
		// The element of the record that is open: its uri, whether it is being made, and what the server holds of it - the
		// global values, the values of every language and the buckets it is stored in - which are the objects of its row
		_currentUri			: null,
		_isNew					: false,
		_globalValues		: {},
		_localeValues		: {},
		// The language the record on screen shows - and the only one a save writes (see _formLocale())
		_locale					: null,
		// What the record's controls held when they were drawn or last saved, as compared strings: the uri, then every field
		_baseline				: { uri : null, fields : {} },
		// What the server held of each field on screen when its control was drawn or the field was last saved, key => value:
		// what a save of an element that exists sends as 'was' for the fields it writes. Never the control and never its
		// compare() - the editor of a html field sanitises, an empty select shows its first option, numbers and lists are
		// parsed - and not _globalValues either, which every save refreshes
		_stamp					: {},
		// The form is a copy nobody has saved (see _blankRow()): it holds the languages the original has
		_copy						: false,
		// The uri of the form on screen was typed by a person (and is not empty): the title does not write it (see _uriFromTitle())
		_uriByHand					: false,
		// The field of every key on screen, by key: { el, controls, read(), empty(), compare(), error( text ), focus() }
		_fields					: {},
		// The rows of the open type, as the directory shows them: { '.uri', '.from', '.element', <column> : value } - the
		// cells of the language the list was read in, and the element itself (see _row())
		_rows						: [],
		// The fields a cell can show, in model order, as the server's list named them
		_columns				: [],
		// The directory of the elements of the open type, the record over it, and the room the directory stands in
		_directory			: null,
		_record					: null,
		_mount					: null,
		// The bar of the list: the way back, the name of the type and the badge of the language
		_listBar				: null,
		// What the body of the record on screen was given and keeps: the context of the record, and the view of its fields
		_ctx						: null,
		_view						: null,
		// The element a form that makes an entry is the copy of: the uri, and whether the copy was asked for by the row of the directory
		_copying				: null,
		_copyNow				: false,
		// Whether the elements that are chosen in the list are being deleted: the run is one after the other, and a second one
		// must not start while the first is on its way
		_removing				: false,
		// The translation the list's cells show - the workbench's content
		// locale at the time the list was read, so a record that left asks for a new reading
		_listLocale			: '',
		// Whether the rows were read while the address that is being followed was written
		_listFresh			: false,
		// How many writes of this tab were sent or answered: a list that was asked before a write and comes after it is read once more
		_writes					: 0,
		// Counts what the person did that an answer on its way must not write over: an address followed, an element opened or made
		_turn						: 0,
		_htmlEditors		: {},
		// Referenced type uri -> [ { uri, label } ], the choices an element
		// field's select offers. Read when a type is opened, and kept true for
		// the open type itself as its elements are made, renamed and deleted
		// (see _syncReferences()), so that adding an element to a type that
		// refers to itself shows up in the very next record
		_referenceOptions	: {},
		// Whether a list of the current type is on its way (elements/list): what an address names is looked for in it when it arrives
		_listLoading		: false,
		// The buckets the open element is stored in ('*' and one per locale),
		// as the list sent them - read-only, for the raw drawer at the foot of
		// the record
		// The stamp of every picture of the open element, as the list answered it: { global : { key : stamp }, locales : { locale : { key : stamp } } }.
		// What an upload or a removal sends, and what the server answers it with; empty where the answer had none
		_imageStamps		: {},
		_loading				: false,
		// One sequence counter per level of the drill-down. A response that
		// arrives after its level was left - or after invalidate() dropped the
		// cache - renders a type that is no longer the open one, so every
		// callback checks the counter it started with
		_typesRequest		: 0,
		_listRequest		: 0,
		_ready					: false,
		DEFAULT_MAXLENGTH : 2000,
		// How many lines a card of the directory has under 40 rem at most (the guide: a card with more is a record)
		CARD_LINES : 5,
		// How many names the question to delete several elements lists; the rest is one line that says how many more
		NAMES_LISTED : 10,

		/**
		 *	Load the available element types and render the type picker
		 *
		 *	@return		void
		 */
		init : function() {

			if( dc.getElementById('elements-types') === null || Nino.admin.elements._loading === true || Nino.admin.elements._ready === true )
				return;

			Nino.admin.elements._loading = true;
			const requestId = ++Nino.admin.elements._typesRequest;

			Nino.admin.elements._apiCall( 'types', {}, function( status, response ) {
				// invalidate() ran while this was in flight: the types and models
				// about to be cached here are the ones it just declared stale
				if( requestId !== Nino.admin.elements._typesRequest )
					return;
				if( status !== 200 || response === null ) {
					Nino.admin.elements._loading = false;
					return Nino.admin.elements._showError( dc.getElementById('elements-types'), status, response );
				}
				Nino.admin.elements._locales = response.locales;
				Nino.admin.elements._renderTypes( response.types );
				Nino.admin.elements._ready = true;

				// _restoreFromHash() itself drills all the way down to whatever the hash
				// wants (and sets the hash correctly once it gets there) - only fall back
				// to the plain type list if there was nothing to restore
				if( Nino.admin.elements._restoreFromHash( response.types ) === false )
					Nino.admin.elements._showTypes();

				// Cleared last, after the show above and not before it.
				// _refreshTypes() reads this flag as "a types request is already
				// in flight" and stands down; cleared first, both halves of that
				// guard were false by the time _showTypes() reached it, and the
				// list this callback had just rendered was fetched a second time
				Nino.admin.elements._loading = false;
			} );
		},

		/**
		 *	Re-apply whatever drill-down level this panel is currently on -
		 *	called when the user switches TO this tab, so the hash (only ever
		 *	written by router.set() while this panel is the visible one) gets
		 *	synced to reality instead of staying stale from before the switch.
		 *
		 *	Where the hash names this panel, the hash wins: a step through the
		 *	browser's history changes the address and nothing else, so the level
		 *	it names is shown - the record of an element opens, steps and closes
		 *	by it - and leaving a record that holds unsaved input asks first. A
		 *	hash that names another panel (a click on the rail, a Dashboard tile
		 *	aside) leaves the level in memory as it is
		 *
		 *	@return		void
		 */
		showCurrent : function() {

			const elements = Nino.admin.elements;

			if( elements._ready === false ) {
				elements.init();
				return;
			}

			elements._listFresh = false;
			++elements._turn;

			const hash = Nino.admin.router.current();
			if( hash.panel === 'elements' && elements._follow( hash.parts ) === true )
				return;

			elements._showLevel();
		},

		/**
		 *	Show the level this panel is on, and write it into the address: the elements of a type with the address of the
		 *	record that is open over them, or the types. The elements are read once more where the list was read in
		 *	another language than the one the workbench edits content in
		 *
		 *	@return		void
		 */
		_showLevel : function() {

			const elements = Nino.admin.elements;

			if( elements._level !== 'list' || elements._currentType === null || elements._directory === null )
				return elements._showTypes();

			if( elements._listLoading === false && elements._record.isOpen() === false && elements._listLocale !== elements._workingLocale( '' ) )
				elements._loadRows( true );

			Nino.admin.router.set( 'elements', elements._parts() );
			Nino.adminUi.showLevel( 'elements-list', { focus : false } );
		},

		/**
		 *	Move to the level the hash names, if it is not the one on screen: the
		 *	type picker, or the elements of a type. A type the picker does not know
		 *	is the picker. Within the type the record reads the address itself: the
		 *	element it names opens - '@new' for a blank one -, a step to another
		 *	element is shown, the address of the type closes it. Another type, or
		 *	the picker, closes the record first; a record with unsaved input asks
		 *	(see Nino.admin.router.leave()). A list that is on its way opens what
		 *	the address names when it arrives
		 *
		 *	@param		{Array}		parts					The hash behind the panel's name
		 *
		 *	@return		{boolean}									Whether a move was made or is being asked about
		 */
		_follow : function( parts ) {

			const elements = Nino.admin.elements;
			const type = parts.length === 0 ? undefined : elements._types.find( function( t ) { return t.type === parts[0] } );
			const open = elements._record !== null && elements._record.isOpen() === true;

			if( type === undefined ) {

				if( elements._level === 'types' )
					return false;

				elements._leave( open, function() {
					elements._dropRequests();
					elements._showTypes();
				} );

				return true;
			}

			if( elements._level !== 'list' || type.type !== elements._currentType ) {

				elements._leave( open, function() {
					elements._dropRequests();
					elements._selectType( type.type, type.model, type.title );
				} );

				return true;
			}

			// The answer of the list opens what the address names
			if( elements._listLoading === true || elements._record === null )
				return true;

			return elements._record.follow();
		},

		/**
		 *	The address of what is on screen, behind the panel's name: the type, and the element the record is open on - the word
		 *	of a new one while it is being made
		 *
		 *	@return		{Array}
		 */
		_parts : function() {

			const elements = Nino.admin.elements;
			const parts = [ elements._currentType ];

			if( elements._record === null || elements._record.isOpen() === false )
				return parts;

			if( elements._record.creating() === true )
				parts.push( Nino.admin.router.word('new') );
			else if( elements._record.key() !== null )
				parts.push( elements._record.key() );

			return parts;
		},

		/**
		 *	Leave the elements of the type on screen for another level, after the shell has asked about the unsaved input of
		 *	the record that is open. The record goes without a trace in the history: its address is put back to its own
		 *	directory's, which it reads as the way out
		 *
		 *	@param		{boolean}		open					A record is open
		 *	@param		{Function}	proceed				Shows the level the address names
		 *
		 *	@return		void
		 */
		_leave : function( open, proceed ) {

			const elements = Nino.admin.elements;

			Nino.admin.router.leave( [ 'elements' ], open, function() {

				if( open === true && elements._record.isOpen() === true ) {

					const wanted = Nino.admin.router.current().parts;

					Nino.admin.router.set( 'elements', [ elements._currentType ] );
					elements._record.follow();
					Nino.admin.router.set( 'elements', wanted );
				}

				proceed();
			}, elements._showLevel );
		},

		/**
		 *	Let the answer of a list that is still on its way fall away: it compares its id with the counter and finds it
		 *	moved. Used when the level it would draw is not the one the address names any more
		 *
		 *	@return		void
		 */
		_dropRequests : function() {
			++Nino.admin.elements._listRequest;
			Nino.admin.elements._listLoading = false;
		},

		/**
		 *	Drop everything this module cached and fall back to its type
		 *	picker, so the next showCurrent() fetches again.
		 *
		 *	The schema this module renders every form from - the type list,
		 *	each type's model, its global/locale key split, and now what this
		 *	account may do with each type - belongs to the Element Types tab
		 *	next door (see types.js) and is read exactly once per page load:
		 *	init() returns early forever after _ready, and showCurrent() only
		 *	re-shows a drill-down level from what is already in memory. Without
		 *	this, a field added, renamed or removed over there never appeared
		 *	here until the whole page was reloaded - and a type deleted over
		 *	there left this pane sitting on a list of elements that no longer
		 *	exist, with a form still editing them.
		 *
		 *	Public on purpose: it is this module's own contract with its
		 *	sibling ("your save invalidates my cache"), not a private flag for
		 *	the other side to reach in and flip.
		 *
		 *	@return		void
		 */
		invalidate : function() {

			// Any types/list response still in flight belongs to the state being dropped here. The guards
			// those callbacks check are reset below, but bump the counters too, exactly as _selectType() does,
			// in case the same type is picked again before they arrive
			++Nino.admin.elements._typesRequest;
			++Nino.admin.elements._listRequest;

			Nino.admin.elements._release();

			Nino.admin.elements._loading					= false;
			Nino.admin.elements._ready						= false;
			Nino.admin.elements._level						= 'types';
			Nino.admin.elements._currentType 			= null;
			Nino.admin.elements._currentTypeTitle	= null;
			Nino.admin.elements._currentModel			= null;
			Nino.admin.elements._globalKeys				= [];
			Nino.admin.elements._localeKeys				= [];
			Nino.admin.elements._currentUri				= null;
			Nino.admin.elements._isNew						= false;
			Nino.admin.elements._globalValues			= {};
			Nino.admin.elements._localeValues			= {};
			Nino.admin.elements._imageStamps			= {};
			Nino.admin.elements._rows							= [];
			Nino.admin.elements._columns					= [];
			Nino.admin.elements._directory				= null;
			Nino.admin.elements._referenceOptions	= {};
			Nino.admin.elements._listLoading			= false;
			Nino.admin.elements._types						= [];
			Nino.admin.elements._fields						= {};
			Nino.admin.elements._resetEdits();

			if( dc.getElementById('elements-types') === null )
				return;

			// The rendered list belongs to the model that just changed - left standing, showCurrent() would flash
			// it before init()'s response replaces the picker behind it. The picker itself stays: init()
			// re-renders it from the answer, and clearing it here would only show an empty pane in the meantime
			dc.getElementById('elements-list').innerHTML = '';
			Nino.admin.elements._showTypes();
		},

		/**
		 *	If the url hash points at a specific type/element within this panel
		 *	(eg. after a refresh), jump straight there instead of leaving the
		 *	type list as the default view
		 *
		 *	@param		{Array}	types
		 *
		 *	@return		{boolean}	Whether a restore was actually initiated
		 */
		_restoreFromHash : function( types ) {

			const hash = Nino.admin.router.current();
			if( hash.panel !== 'elements' || hash.parts.length === 0 )
				return false;

			const type = types.find( function( t ) { return t.type === hash.parts[0] } );
			if( type === undefined )
				return false;

			// What the address says of an element, the record opens once the elements are drawn
			Nino.admin.elements._selectType( type.type, type.model, type.title );
			return true;
		},

		/**
		 *	Call an elements/* admin action - this panel's name for
		 *	Nino.adminUi.api.call(), which owns where the request goes (always
		 *	/_admin/, with its trailing slash, below the project's directory,
		 *	dispatched server-side via $_POST['action']), why extra multipart
		 *	fields (eg. a File) just work, and what happens when the session
		 *	is gone
		 *
		 *	@param		{string}		endpoint			Action name (eg. "list", becomes "elements/list")
		 *	@param		{Object}		payload				Request payload, sent json-encoded as "data"
		 *	@param		{Function}	callback			Called with ( status, body )
		 *	@param		{Object}		[extra]				Extra multipart fields (eg. { file : File })
		 *
		 *	@return		void
		 */
		_apiCall : function( endpoint, payload, callback, extra ) {
			Nino.adminUi.api.call( 'elements/'+ endpoint, payload, callback, extra );
		},

		/**
		 *	Call an elements/* action that writes - save, delete, uploadimage, removeimage - and count it where it leaves and where it
		 *	is answered (see _readList())
		 *
		 *	@param		{string}		endpoint
		 *	@param		{Object}		payload
		 *	@param		{Function}	callback			Called with ( status, body )
		 *	@param		{Object}		[extra]
		 *
		 *	@return		void
		 */
		_write : function( endpoint, payload, callback, extra ) {

			const elements = Nino.admin.elements;

			++elements._writes;

			elements._apiCall( endpoint, payload, function( status, response ) {
				++elements._writes;
				callback( status, response );
			}, extra );
		},

		/**
		 *	Read a list of elements. An answer of a list whose request was sent before a write of this tab, and that comes after it,
		 *	holds what the server held before the write: it is never taken as it is, the list is asked for once more - the one rule for every
		 *	list the panel reads
		 *
		 *	@param		{Object}		payload
		 *	@param		{Function}	done					Called with ( status, response ) of the list that was read after the last write
		 *
		 *	@return		void
		 */
		_readList : function( payload, done ) {

			const elements = Nino.admin.elements;
			const writes = elements._writes;

			elements._apiCall( 'list', payload, function( status, response ) {

				if( status === 200 && writes !== elements._writes ) {
					elements._readList( payload, done );
					return;
				}

				done( status, response );
			} );
		},

		/**
		 *	Show a failed request's status/error in a container, instead of
		 *	silently leaving it empty
		 *
		 *	@param		{Element}		container			Element to render the error into
		 *	@param		{number}		status				Xhr status code
		 *	@param		{*}					response			Parsed response body, if any
		 *
		 *	@return		void
		 */
		_showError : function( container, status, response ) {
			Nino.adminUi.showError( container, status, response, '/_admin/elements/error/load' );
		},

		/**
		 *	Drill-down navigation: types -> list -> form, each level hiding its
		 *	parent (the shell's rail and the pane's tab strip stay visible
		 *	throughout, so only the local "Back to ..." links in the list/form need
		 *	to move back up one level, not the whole page). The focus stays where
		 *	it is, unless it stood in the level that is hidden now (see
		 *	Nino.adminUi.showLevel()): a level is shown again as it stands by the
		 *	address, or after a request. Back goes to the control that opened the
		 *	level that is left, and what a person opens takes the focus in
		 *
		 *	@param		{Element|null}	[opener]	Back: the control to give the focus to; null where there is none to name
		 *
		 *	@return		void
		 */
		_showTypes : function( opener ) {
			Nino.admin.elements._level = 'types';
			Nino.admin.router.set( 'elements', [] );

			if( opener === undefined )
				Nino.adminUi.showLevel( 'elements-types', { focus : false } );
			else
				Nino.adminUi.backTo( 'elements-types', opener );

			Nino.admin.elements._refreshTypes();
		},

		/**
		 *	Re-read the type list behind the overview. What it shows per type is
		 *	content, not schema - the element count (see Admin.php's apiTypes()) -
		 *	and the list is rendered once, by init(). Creating or deleting an
		 *	element and going back to the overview therefore left the count it
		 *	had on page load: "0 elements" next to a type that visibly has an
		 *	element in it.
		 *
		 *	Not a failure path: the list on screen stays whatever it was if this
		 *	does not come back.
		 *
		 *	@return		void
		 */
		_refreshTypes : function() {

			// init() renders the list itself and calls _showTypes() on the way
			// through - refetching there would just repeat the request it is
			// already inside of
			if( Nino.admin.elements._ready === false || Nino.admin.elements._loading === true )
				return;

			Nino.admin.elements._apiCall( 'types', {}, function( status, response ) {
				if( status !== 200 || response === null )
					return;
				Nino.admin.elements._renderTypes( response.types );
			} );
		},

		/**
		 *	@param		{Element|null}	[opener]	A person's move: the control to give the focus to (Back), or null for the level itself (a type that was picked). Left out, the list is only shown
		 *
		 *	@return		void
		 */
		_showList : function( opener ) {
			if( opener === undefined )
				Nino.adminUi.showLevel( 'elements-list', { focus : false } );
			else
				Nino.adminUi.backTo( 'elements-list', opener );
		},

		/**
		 *	Give the focus to the row of a type in the directory of the types: the directory shows the page the row is on
		 *	first, so the row is found on any page
		 *
		 *	@param		{string}	type
		 *
		 *	@return		void
		 */
		_focusType : function( type ) {

			if( Nino.admin.elements._typesDirectory !== null )
				Nino.admin.elements._typesDirectory.focusRow( type );
		},

		/**
		 *	Render the element types as a directory with no record: the title (the name of a card), the identifier (its
		 *	second line) and the number of elements, under the search every directory has. The directory is made once and
		 *	given the rows on every later call, so that what the person chose in it - the search, the sort, the page - stays
		 *
		 *	@param		{Array}		types					[ { type, title, count, model }, ... ]
		 *
		 *	@return		void
		 */
		_renderTypes : function( types ) {

			// Every path into a form goes through this list, so it is the one
			// place that has to record which types number their own elements
			Nino.admin.elements._numbered = {};
			Nino.admin.elements._rights 	= {};
			Nino.admin.elements._fills 		= {};
			Nino.admin.elements._types		= types;
			types.forEach( function( entry ) {
				if( entry.autoincrement === true )
					Nino.admin.elements._numbered[entry.type] = entry.nextUri || '';
				if( entry.rights !== undefined )
					Nino.admin.elements._rights[entry.type] = entry.rights;
				if( entry.fills !== undefined )
					Nino.admin.elements._fills[entry.type] = entry.fills;
			} );

			const elements = Nino.admin.elements;
			const wrap = dc.getElementById('elements-types');

			// The directory draws its rows anew whenever it is given them, and the row that has the focus is gone with the
			// old drawing: the one for the same type takes it over
			const held = ( dc.activeElement ?? null ) !== null && dc.activeElement.closest('#elements-types') !== null ? dc.activeElement.closest('tr') : null;
			const heldType = held === null ? null : ( held.dataset.row ?? null );

			if( elements._typesDirectory !== null && elements._typesDirectory.el.isConnected === true ) {
				elements._typesDirectory.setRows( types, { keep : true } );

				if( heldType !== null )
					elements._typesDirectory.focusRow( heldType );

				return;
			}

			// No directory yet, or a failed load (see init()) replaced what it stood in
			elements._typesDirectory = Nino.adminUi.directory( {
				mount			: wrap,
				rowKey		: 'type',
				columns		: [
					// A clamped cell and no `fill`: with `fill` the shared stylesheet sets no maximum width on the clamp of a name cell that carries the sign that the row opens, so a long title is not cut and runs under the next column (measured in Chromium at 700 px)
					{ key : 'title', label : Nino.content.getText('/_admin/types/label/title'), type : 'string', cell : 'clamp', primary : true },
					{ key : 'type', label : Nino.content.getText('/_admin/types/label/uri'), type : 'string', narrow : 'second' },
					{ key : 'count', label : Nino.content.getText('/_admin/nav/elements'), type : 'integer' },
				],
				labels		: {
					search 	: Nino.content.getText('/_admin/elements/label/search-types'),
					empty 	: Nino.content.getText('/_admin/elements/empty'),
					noMatch : Nino.content.getText('/_admin/elements/no-match-types'),
				},
				onOpen		: function( row ) {
					Nino.admin.router.go( 'elements', [ row.type ] );
					elements._selectType( row.type, row.model, row.title, true );
				},
				rows			: types,
			} );
		},

		/**
		 *	Whether this account may add, delete, or change one field of the
		 *	open type - see \Nino\Modules\Elements\Admin::rights(). A type
		 *	the server said nothing about is unrestricted: the checks that
		 *	matter run there, and a missing answer must not lock a working
		 *	panel down
		 *
		 *	@return		{boolean}
		 */
		_mayInsert : function() {
			return ( Nino.admin.elements._rights[Nino.admin.elements._currentType] ?? {} ).insert !== false;
		},

		_mayDelete : function() {
			return ( Nino.admin.elements._rights[Nino.admin.elements._currentType] ?? {} ).delete !== false;
		},

		/**
		 *	@param		{string}	key						Field key
		 *
		 *	@return		{boolean}
		 */
		_mayUpdate : function( key ) {
			return ( ( Nino.admin.elements._rights[Nino.admin.elements._currentType] ?? {} ).update ?? {} )[key] !== false;
		},

		/**
		 *	Whether the current type assigns its element uris itself (switched on
		 *	in its form on the Types tab - see \Nino\Elements::AUTOINCREMENT_PAD)
		 *
		 *	@return		{boolean}
		 */
		_isNumbered : function() {
			return Object.prototype.hasOwnProperty.call( Nino.admin.elements._numbered, Nino.admin.elements._currentType );
		},

		/**
		 *	The uri the next element of the current type would get, as the backend
		 *	last reported it. The allocation itself happens on save, under the
		 *	type file's lock.
		 *
		 *	@return		{string}
		 */
		_nextUri : function() {
			return Nino.admin.elements._numbered[Nino.admin.elements._currentType] || '00001';
		},

		/**
		 *	Select a type and load its elements - each with everything it holds - and draw them as the directory of the
		 *	type. What the address says of an element, the record opens once they are drawn
		 *
		 *	@param		{string}	type					Type name
		 *	@param		{Object}	model					Type model
		 *	@param		{string}	title					Type display title
		 *	@param		{boolean}	[opened]			The person opened it - a type picked, or an element deleted: the focus goes into the list when it arrives. Otherwise it is shown as it stands, by the address
		 *
		 *	@return		void
		 */
		_selectType : function( type, model, title, opened ) {

			const elements = Nino.admin.elements;
			const requestId = ++elements._listRequest;

			elements._listLoading = true;
			elements._level = 'list';
			elements._currentType 			= type;
			elements._currentTypeTitle	= title;
			elements._currentModel			= model;
			elements._rows							= [];
			elements._globalKeys		= Object.keys( model ).filter( function( key ) { return ( model[key].locale ?? false ) !== true } );
			elements._localeKeys		= Object.keys( model ).filter( function( key ) { return ( model[key].locale ?? false ) === true } );

			elements._release();

			elements._readList( { type : type, locale : elements._workingLocale( '' ), full : true }, function( status, response ) {

				if( requestId !== elements._listRequest || type !== elements._currentType )
					return;

				// Shown as well as written: this runs while the type picker is the visible level, so the pane the
				// message lands in is still hidden
				if( status !== 200 || response === null ) {
					elements._listLoading = false;
					elements._frame();
					Nino.adminUi.showError( elements._mount, status, response, '/_admin/elements/error/load' );
					elements._showList();
					return;
				}

				elements._take( response );

				elements._loadReferenceOptions( function() {

					if( requestId !== elements._listRequest || type !== elements._currentType )
						return;

					elements._listLoading = false;
					elements._listFresh = true;
					elements._draw();
					elements._showList( opened === true ? null : undefined );
					elements._record.follow();
				} );
			} );
		},

		/**
		 *	Take the answer of a list in: the fields a cell can show and the rows
		 *
		 *	@param		{Object}		response			What elements/list answered with 'full'
		 *
		 *	@return		void
		 */
		_take : function( response ) {

			const elements = Nino.admin.elements;

			elements._columns = Array.isArray( response.columns ) ? response.columns : [];

			// The row of the element the record is open on stays the row it is: the record, its save and its stamps read and write that very
			// object, so a list that is read once more brings it the cells of the language and nothing else
			const open = elements._record !== null && elements._record.isOpen() === true ? elements._record.key() : null;
			const held = open === null ? null : elements._find( open );

			elements._rows = ( response.elements ?? [] ).map( function( element ) {

				const fresh = elements._row( element );

				if( held === null || fresh['.uri'] !== open )
					return fresh;

				elements._cells( held, fresh );

				return held;
			} );

			// An element the record is open on that the list does not hold is gone for the list; the record keeps its row until it is closed
			if( held !== null && elements._rows.indexOf( held ) === -1 && ( response.elements ?? [] ).length > 0 )
				elements._rows.push( held );

			elements._listLocale = elements._workingLocale( '' );
			elements._syncReferences();
		},

		/**
		 *	An element as the server sent it, with the parts every record reads as objects: PHP answers an empty array for
		 *	what holds nothing, which JSON writes as a list
		 *
		 *	@param		{Object}		element				{ uri, label, values, from, global, locales, raw, images }
		 *
		 *	@return		{Object}											The same element
		 */
		_shape : function( element ) {

			const object = function( value ) { return value !== null && typeof value === 'object' && Array.isArray( value ) === false ? value : {} };

			element.values 	= object( element.values );
			element.from 		= object( element.from );
			element.global 	= object( element.global );
			element.locales = object( element.locales );
			element.raw 		= object( element.raw );
			element.images 	= object( element.images );
			element.images.global 	= object( element.images.global );
			element.images.locales	= object( element.images.locales );

			Object.keys( element.locales ).forEach( function( code ) { element.locales[code] = object( element.locales[code] ) } );

			return element;
		},

		/**
		 *	The row of an element: what the directory shows of it - its uri and the cells, under keys no model field can carry -
		 *	and the element itself, which the record reads
		 *
		 *	@param		{Object}		element				One element of the list
		 *
		 *	@return		{Object}
		 */
		_row : function( element ) {

			Nino.admin.elements._shape( element );

			return Object.assign( { '.uri' : element.uri, '.from' : element.from, '.element' : element }, element.values );
		},

		/**
		 *	The row of an element of the open type
		 *
		 *	@param		{string}		uri
		 *
		 *	@return		{Object|null}
		 */
		_find : function( uri ) {
			return Nino.admin.elements._rows.find( function( row ) { return row['.uri'] === uri } ) ?? null;
		},

		/**
		 *	The choices a reference field of the open type that points at the type itself offers are its elements as the rows
		 *	hold them: an element made, renamed or deleted here is among them in the very next record
		 *
		 *	@return		void
		 */
		_syncReferences : function() {

			const elements = Nino.admin.elements;
			const model = elements._currentModel ?? {};
			const type = elements._currentType;

			if( Object.keys( model ).some( function( key ) { return model[key].type === 'element' && model[key].elementType === type } ) === false )
				return;

			elements._referenceOptions[type] = elements._rows.map( function( row ) { return { uri : row['.uri'], label : row['.element'].label } } );
		},

		/**
		 *	Read the elements of the open type once more - when the workbench's content language moved on since the list
		 *	was read, or because an address names an element the rows do not hold - and put them where the directory
		 *	stands: its search, its sort and its page are what the person chose, and a record that is open stays
		 *
		 *	@param		{boolean}		quiet				The list on screen stays as it is where the answer does not come
		 *	@param		{Function}	[then]			Called once the rows are in; left out, the record follows the address
		 *	@param		{Function}	[failed]		Called with ( status, response ) where the rows could not be read
		 *
		 *	@return		void
		 */
		_loadRows : function( quiet, then, failed ) {

			const elements = Nino.admin.elements;
			const type = elements._currentType;
			const requestId = ++elements._listRequest;

			elements._listLoading = true;

			elements._readList( { type : type, locale : elements._workingLocale( '' ), full : true }, function( status, response ) {

				if( requestId !== elements._listRequest || type !== elements._currentType )
					return;

				elements._listLoading = false;

				if( status !== 200 || response === null ) {

					if( quiet === false && elements._directory !== null )
						elements._directory.fail( status, response, '/_admin/elements/error/load' );

					if( typeof failed === 'function' )
						failed( status, response );

					return;
				}

				elements._take( response );
				elements._listFresh = true;
				elements._directory.setRows( elements._rows, { keep : true } );
				elements._paintListBadge();

				if( typeof then === 'function' )
					then();
				else
					elements._record.follow();
			} );
		},

		/**
		 *	Put the cells a list read of an element - the fields of the language, where each came from, the label - into the row
		 *	that is in the directory
		 *
		 *	@param		{Object}		row						The row that stays
		 *	@param		{Object}		fresh					The row the list answered
		 *
		 *	@return		void
		 */
		_cells : function( row, fresh ) {

			Object.keys( row ).filter( function( key ) { return key.charAt( 0 ) !== '.' } ).forEach( function( key ) { delete row[key] } );
			Object.keys( fresh ).filter( function( key ) { return key.charAt( 0 ) !== '.' } ).forEach( function( key ) { row[key] = fresh[key] } );

			row['.from'] = fresh['.from'];
			row['.element'].label = fresh['.element'].label;
		},

		/**
		 *	Take the row of one element as the server holds it - its cells, its label and its values - into the row that is
		 *	in the directory, after the element was written. The objects the record on screen reads are kept and their contents
		 *	are what the server holds: the values a later delete is compared with are those, never what was read before the
		 *	write. The stamps of the pictures and the buckets are not in a list: the answers of the picture requests and of
		 *	elements/get carry them
		 *
		 *	@param		{string}		uri
		 *
		 *	@return		void
		 */
		_pull : function( uri ) {

			const elements = Nino.admin.elements;
			const type = elements._currentType;

			elements._readList( { type : type, locale : elements._workingLocale( '' ), full : true, uri : uri }, function( status, response ) {

				if( status !== 200 || response === null || type !== elements._currentType || Array.isArray( response.elements ) === false || response.elements.length !== 1 )
					return;

				const row = elements._find( uri );

				if( row === null || elements._directory === null )
					return;

				const fresh = elements._row( response.elements[0] );
				const element = row['.element'];

				elements._cells( row, fresh );

				// What is stored changed with the write: the drawer reads the buckets once more - at once where it is open, else when it is opened
				row['.rawLoaded'] = false;

				if( elements._view !== null && elements._view.key === uri && elements._view.rawOpen === true )
					elements._view.rawRead();

				elements._replace( element.global, fresh['.element'].global );
				Object.keys( element.locales ).filter( function( code ) { return fresh['.element'].locales[code] === undefined } ).forEach( function( code ) {
					// A language the server holds nothing of is not the element's - but one the record keeps as unsaved input is not taken away
					if( ( row['.owed'] ?? {} )[code] === undefined )
						delete element.locales[code];
				} );
				Object.keys( fresh['.element'].locales ).forEach( function( code ) {
					element.locales[code] = element.locales[code] ?? {};
					elements._replace( element.locales[code], fresh['.element'].locales[code] );
				} );

				elements._syncReferences();
				elements._directory.update( elements._rows, uri );
			} );
		},

		/**
		 *	What this tab knows of the values of an element: what its record was drawn from, and what this tab wrote of it since - the
		 *	truth a delete is compared with, as a save is compared with the stamps of the fields it writes. What another tab wrote of a
		 *	field this tab did not show is never in it. Without a record drawn, the row as the list gave it
		 *
		 *	@param		{Object}		element				The element of a row
		 *
		 *	@return		{Object}											{ global, locales }
		 */
		_known : function( element ) {
			return element.known ?? { global : element.global, locales : element.locales };
		},

		/**
		 *	Take what was written into what this tab knows of an element
		 *
		 *	@param		{Object}					element
		 *	@param		{Object}					values				The values of the language in the answer, and the globals
		 *	@param		{string|null}			code					The language written, null where only globals were
		 *	@param		{Array<string>|null}	keys			The fields that were written; null for every field of the language
		 *
		 *	@return		void
		 */
		_keep : function( element, values, code, keys ) {

			const elements = Nino.admin.elements;

			if( element.known === undefined )
				return;

			elements._globalKeys.forEach( function( key ) {
				if( keys !== null && keys.indexOf( key ) !== -1 )
					element.known.global[key] = values[key] ?? null;
			} );

			if( code === null )
				return;

			element.known.locales[code] = element.known.locales[code] ?? {};

			elements._localeKeys.forEach( function( key ) {
				if( keys === null || keys.indexOf( key ) !== -1 )
					element.known.locales[code][key] = values[key] ?? null;
			} );
		},

		/**
		 *	Make an object hold what another holds, and keep it the object it is
		 *
		 *	@param		{Object}		target
		 *	@param		{Object}		source
		 *
		 *	@return		void
		 */
		_replace : function( target, source ) {
			Object.keys( target ).forEach( function( key ) { delete target[key] } );
			Object.assign( target, source );
		},

		/**
		 *	The working language as far as this panel can show it: the workbench's
		 *	(Nino.admin.workLocale) where it is one of the site's languages, else $otherwise. The Text panel
		 *	also names languages the website does not serve yet, and an element has
		 *	no field for those here
		 *
		 *	@param		{string}	otherwise		Answered for a language this panel has none of
		 *
		 *	@return		{string}
		 */
		_workingLocale : function( otherwise ) {

			const current = Nino.admin.workLocale.current;

			return Nino.admin.elements._locales.indexOf( current ) !== -1 ? current : otherwise;
		},

		/**
		 *	The language a form shows and writes: the working language, or the first
		 *	language of the site where the working one is none of them
		 *
		 *	@return		{string}
		 */
		_formLocale : function() {
			return Nino.admin.elements._workingLocale( Nino.admin.elements._locales[0] ?? '' );
		},

		/**
		 *	The words of a model field, as a column head and as the name of a field: a fill of the type's own
		 *	(/_admin/elements/field/<type>/<key>, which a project may bring), else the label the type's model
		 *	gives the field (the server has chosen the language of the workbench), else the word of the
		 *	vocabulary the key is (/_admin/common/word/<key>: "title" is "Titel"), else the key read as words -
		 *	"price_default" is "Price default", "photoAlt" is "Photo alt"
		 *
		 *	@param		{string}	key						Field key (eg. "title")
		 *
		 *	@return		{string}
		 */
		_fieldLabel : function( key ) {

			const translated = Nino.content.getText('/_admin/elements/field/'+ Nino.admin.elements._currentType+ '/'+ key);

			if( translated !== '' )
				return translated;

			const declared = ( ( Nino.admin.elements._currentModel || {} )[key] || {} ).label;

			if( typeof declared === 'string' && declared !== '' )
				return declared;

			const word = Nino.content.getText('/_admin/common/word/'+ key);

			return word !== '' ? word : Nino.adminUi.humanize( key.replace( /([a-z0-9])([A-Z])/g, '$1 $2' ).toLowerCase() );
		},

		/**
		 *	Whether a notice is one of the kernel's own (\Nino\Elements words them in English: 'save failed', 'delete vetoed',
		 *	"Callback '...' returns an error.", "Element ...", "Invalid element php file ...", the refusals of a value). The
		 *	notice of a callback is not: it is a sentence for the person. A notice the kernel gains must begin like one of
		 *	these, or it would be shown as a sentence - the suite holds every notice of Elements.php to this rule
		 *
		 *	@param		{string}		notice
		 *
		 *	@return		{boolean}
		 */
		_kernelNotice : function( notice ) {

			return /^(?:save failed$|delete vetoed$|Callback |Element |Invalid element php file |Missing required element key |Wrong var type )/.test( notice );
		},

		/**
		 *	The sentence of a failed request, in the words of the form: Nino.adminUi.api.errorText() on an answer whose
		 *	params that are field keys are the labels of those fields (_fieldLabel(), what the form shows). The server's
		 *	params are keys and stay keys in the answer, which other places read (field, fields, stored): the labels are
		 *	put into a copy. A key the model of the type has no field for stays the key
		 *
		 *	@param		{number}		status
		 *	@param		{*}					response					Parsed response body, if any
		 *	@param		{string}		[fallbackKey]			Fill key or text for what the panel was doing
		 *
		 *	@return		{string}
		 */
		_errorText : function( status, response, fallbackKey ) {

			const elements = Nino.admin.elements;

			// A veto carries the last notice of the write: the sentence a callback wrote for the person (already in the
			// language of the session), or one of the kernel's own English notices, which the fixed text of the code replaces
			if( response !== null && typeof response === 'object' && response.code === 'elements_vetoed' && typeof response.error === 'string' && response.error !== '' && elements._kernelNotice( response.error ) === false )
				return response.error;

			if( response === null || typeof response !== 'object' || typeof response.code !== 'string' || Array.isArray( response.params ) === false )
				return Nino.adminUi.api.errorText( status, response, fallbackKey );

			// The parameter of each code that is a field key. Measured on the server (Elements.php _refusal() calls, the
			// panel's Admin.php): the parameter is always the first and only one. "joined" is a text of keys written with
			// ", " between them ("summary, photo": elements_changed and elements_fields_not_allowed); a key is made of
			// letters, digits, dots, hyphens and underscores, so the separator cannot be part of one. The other codes
			// of the module that have a parameter (a number, a language, a type) are not here and keep what the server sent
			const parameters = {
				elements_fields_not_allowed	: { joined : true },
				elements_image_upload				: { joined : false },
				elements_fills_unavailable	: { joined : false },
				elements_image_field				: { joined : false },
				elements_wrong_type					: { joined : false },
				elements_missing_key				: { joined : false },
				elements_value_refused			: { joined : false },
				elements_changed						: { joined : true },
				elements_image_changed			: { joined : false }
			};

			if( Object.prototype.hasOwnProperty.call( parameters, response.code ) === false || typeof response.params[0] !== 'string' )
				return Nino.adminUi.api.errorText( status, response, fallbackKey );

			const model = elements._currentModel || {};

			// The label is a text for the page: it reaches the sentence as it is and nothing in it is read as a placeholder
			const named = function( key ) {

				if( Object.prototype.hasOwnProperty.call( model, key ) === false )
					return key;

				const label = elements._fieldLabel( key );

				return typeof label === 'string' && label !== '' ? label : key;
			};

			const text = parameters[response.code].joined === true ? response.params[0].split( ', ' ).map( named ).join( ', ' ) : named( response.params[0] );

			return Nino.adminUi.api.errorText( status, Object.assign( {}, response, { params : [ text, ...response.params.slice( 1 ) ] } ), fallbackKey );
		},

		/**
		 *	The room the elements of a type are drawn in: the way back, the name of the type with its identifier and the
		 *	badge of the language, the note of the type if it has one and the place of the directory. The record stands over it
		 *
		 *	@return		void
		 */
		_frame : function() {

			const elements = Nino.admin.elements;
			const wrap = dc.getElementById('elements-list');

			wrap.innerHTML = '';

			elements._directory = null;

			elements._listBar = Nino.adminUi.contextBar( {
				back	: { to : wrap, onClick : function() {
					Nino.admin.router.go( 'elements', [] );
					elements._dropRequests();
					elements._showTypes( null );
					elements._focusType( elements._currentType );
				} },
				title	: elements._currentTypeTitle,
				code	: '/'+ elements._currentType,
			} );
			wrap.appendChild( elements._listBar );
			elements._paintListBadge();

			const typeNote = elements._typeNote();
			if( typeNote !== null )
				wrap.appendChild( typeNote );

			elements._mount = Nino.adminUi.el( 'div' );
			elements._mount.id = 'elements-directory';
			wrap.appendChild( elements._mount );
		},

		/**
		 *	The language the cells are in: the workbench's, said where it is not the native one. A type with no field per
		 *	language has nothing to say about it
		 *
		 *	@return		void
		 */
		_paintListBadge : function() {

			const elements = Nino.admin.elements;

			if( elements._listBar !== null && elements._localeKeys.length > 0 )
				elements._paintBadge( elements._listBar, elements._workingLocale( '' ) || Nino.adminUi.locales.native );
		},

		/**
		 *	Draw the elements of the open type: the room, the directory with the rows, the bar of the list with "New element"
		 *	as the one main button - for an account that may add one - and the record that opens one of the rows
		 *
		 *	@return		void
		 */
		_draw : function() {

			const elements = Nino.admin.elements;

			elements._frame();

			const options = {
				mount			: elements._mount,
				rowKey		: '.uri',
				columns		: elements._directoryColumns(),
				labels		: {
					search 	: Nino.content.getText('/_admin/elements/label/search'),
					empty 	: Nino.content.getText('/_admin/elements/none'),
					noMatch : Nino.content.getText('/_admin/elements/no-match'),
				},
				actions		: elements._actions,
				onOpen		: function( row ) { elements._open( row['.uri'], null ) },
				rows			: elements._rows,
			};

			// The right to delete is the type's, not a row's: the list of a type is chosen from as a whole or not at all, as the red button of each row is
			if( elements._mayDelete() === true )
				options.select = {
					label		: Nino.content.getText('/_admin/elements/select/page'),
					rowLabel	: function( row ) { return Nino.adminUi.format( Nino.content.getText('/_admin/elements/select/row'), elements._headingText( row ) ) },
					actions	: [ { key : 'delete', label : Nino.content.getText('/_admin/elements/bulk/delete'), danger : true, run : function( keys, opener ) { elements._removeMany( keys, opener ) } } ],
				};

			elements._directory = Nino.adminUi.directory( options );

			if( elements._record === null )
				elements._record = elements._makeRecord();

			// "New element" is the main button of the bar of a list - and only for an account that may actually add one
			if( elements._mayInsert() === false )
				return;

			const addBtn = Nino.adminUi.button( Nino.content.getText('/_admin/elements/label/add'), function() {
				++elements._turn;
				elements._directory.notice('');
				elements._record.create( { opener : addBtn } );
			} );

			dc.getElementById('elements-list').appendChild( Nino.adminUi.actionBar( { list : true, primary : addBtn } ).el );
		},

		/**
		 *	The columns of the directory: the uri - the row's identity - first, under a key no model field can carry ('.uri'
		 *	is what the kernel itself calls it, so a field named "uri" stays a field -, then the fields a cell can show. The
		 *	title is the name of a row in a card where the type has one, else the uri
		 *
		 *	@return		{Array}
		 */
		_directoryColumns : function() {

			const elements = Nino.admin.elements;
			const model = elements._currentModel || {};
			const named = elements._columns.indexOf('title') !== -1;
			const columns = [ { key : '.uri', label : Nino.content.getText('/_admin/elements/label/uri'), type : 'string', primary : named === false } ];

			// A card has at most five lines: its name, its identifier where the name is the title, and the first columns - the rest stays in the record
			let lines = named === true ? 2 : 1;

			if( named === true )
				columns[0].narrow = 'second';

			elements._columns.forEach( function( key ) {

				const column = { key : key, label : elements._fieldLabel( key ), type : ( model[key] || {} ).type || 'string', primary : named === true && key === 'title' };

				if( column.primary === false ) {

					if( lines >= elements.CARD_LINES )
						column.narrow = false;
					else
						++lines;
				}

				// A text another language holds says whose it is, beside it, and sorts as
				// no text: what is not translated yet stays with the cells that are empty
				// (searching reads what is shown)
				if( ( model[key] || {} ).locale === true ) {
					column.render = function( value, row ) {
						const code = row['.from'][key];
						if( code === undefined )
							return undefined;
						const cell = Nino.adminUi.el( 'span', '' );
						const text = Nino.adminUi.el( 'span', '', Nino.adminUi.tableModel.format( value, column.type )+ ' ' );
						text.lang = String( code ).replace( '_', '-' );
						cell.appendChild( text );
						Nino.admin.elements._markFallback( cell, code );
						return cell;
					};
					column.absent = function( row ) { return row['.from'][key] !== undefined };
				}

				columns.push( column );
			} );

			return columns;
		},

		/**
		 *	The buttons at the end of a row, in the order of the bar: open - the one the keyboard opens the row by -, duplicate
		 *	for an account that may add an element of the type, and delete in red, last, for one that may delete
		 *
		 *	@param		{Object}		row
		 *
		 *	@return		{Array}
		 */
		_actions : function( row ) {

			const elements = Nino.admin.elements;
			const name = elements._headingText( row );
			const buttons = [ Nino.adminUi.iconButton( 'pencil', Nino.adminUi.format( Nino.content.getText('/_admin/elements/row/open'), name ), function( event ) {
				elements._open( row['.uri'], event.currentTarget );
			}, { small : true } ) ];

			if( elements._mayInsert() === true )
				buttons.push( Nino.adminUi.iconButton( 'copy', Nino.adminUi.format( Nino.content.getText('/_admin/elements/row/duplicate'), name ), function( event ) {
					elements._copyOf( row['.uri'], event.currentTarget );
				}, { small : true } ) );

			if( elements._mayDelete() === true )
				buttons.push( Nino.adminUi.iconButton( 'trash-2', Nino.adminUi.format( Nino.content.getText('/_admin/elements/row/delete'), name ), function( event ) {
					elements._removeRow( row, event.currentTarget );
				}, { small : true, danger : true } ) );

			return buttons;
		},

		/**
		 *	Open the record of an element - the person's own move, which adds one entry to the history
		 *
		 *	@param		{string}				uri
		 *	@param		{Element|null}	opener		The control that was pressed, which the focus goes back to
		 *
		 *	@return		void
		 */
		_open : function( uri, opener ) {

			++Nino.admin.elements._turn;
			Nino.admin.elements._directory.notice('');
			Nino.admin.elements._record.open( uri, opener === null ? {} : { opener : opener } );
		},

		/**
		 *	The directory as the record sees it: whatever the type on screen drew last
		 *
		 *	@return		{Object}
		 */
		_dir : function() {

			const elements = Nino.admin.elements;

			return {
				rows : function() { return elements._directory === null ? [] : elements._directory.rows() },
				reveal : function( key ) { return elements._directory === null ? false : elements._directory.reveal( key ) },
				focusRow : function( key ) { return elements._directory === null ? false : elements._directory.focusRow( key ) },
				focusSearch : function() { return elements._directory === null ? false : elements._directory.focusSearch() },
			};
		},

		/**
		 *	The record of an element: a dialog over the directory with the name of the element in its head and its address
		 *	under it, the two sections of its fields, "Delete element" at the left of the bar and "Save", "Save and
		 *	continue" at the right, "Duplicate element" beside them. The form of a new element is the same dialog
		 *	(`create`), with "Create element" and "Create and add another". It lies under the type of the address:
		 *	#elements/elements/<type>/<uri>
		 *
		 *	@return		{Object}
		 */
		_makeRecord : function() {

			const elements = Nino.admin.elements;

			const record = Nino.adminUi.record( {
				screen : 'elements',
				prefix : function() { return elements._currentType === null ? [] : [ elements._currentType ] },
				directory : elements._dir(),
				keyOf : function( row ) { return row['.uri'] },
				find : elements._find,
				title : elements._headingText,
				subtitle : function( row ) { return '/'+ elements._currentType+ '/'+ row['.uri'] },
				saveNext : true,
				create : { blank : elements._blank },
				createAnother : true,
				labels : {
					createTitle : Nino.content.getText('/_admin/elements/label/add'),
					createSave : Nino.content.getText('/_admin/elements/label/create'),
					createAnother : Nino.content.getText('/_admin/elements/label/create-another'),
					deleted : Nino.content.getText('/_admin/elements/msg/deleted'),
				},
				body : elements._body,
				// The editors of a rich text field listen on the document: a record that is gone takes them down, not the next one that is drawn (a panel
				// switch, Escape, Back and a deletion leave none to draw). Measured in Chromium: 2 selectionchange listeners stayed after every way out
				onClose : elements._release,
				save : elements._save,
				reload : elements._reload,
				danger : { label : Nino.content.getText('/_admin/elements/label/delete'), hidden : function() { return elements._mayDelete() === false }, run : elements._remove },
				actions : [ { label : Nino.content.getText('/_admin/elements/label/duplicate'), kind : 'secondary', hidden : function() { return elements._mayInsert() === false }, run : function( row, ctx ) { elements._copyOf( row['.uri'], ctx.opener ) } } ],
				// An address that names an element the rows do not hold: the list is read once more - it may have been made since it
				// was read, by another window or another person - and only the list that was read after the address says it is not there
				missing : function() {

					if( elements._listFresh === false && elements._listLoading === false ) {

						// The record writes the address of the directory over this one once it has said the element is missing: it is put back for the list that comes -
						// unless the person has gone on meanwhile (another element, another address), which is theirs and is not written over
						const asked = Nino.admin.router.current().parts;
						const turn = elements._turn;

						// The record that was closed for this address gave the focus to its row, and the list that is read draws its rows anew: the row is gone with the old drawing and the focus
						// falls to <body> (measured in Chromium). It goes where a closed record sends it - its row, the search where the row is not there - unless the address opens a record or the
						// person has put the focus somewhere else meanwhile (a button over the list), which is theirs
						const held = dc.activeElement !== null && elements._directory !== null && elements._directory.el.contains( dc.activeElement ) === true && dc.activeElement.closest('tr') !== null ? dc.activeElement.closest('tr').dataset.row : null;

						elements._loadRows( true, function() {

							if( turn !== elements._turn )
								return;

							elements._listFresh = true;
							Nino.admin.router.set( 'elements', asked );
							elements._record.follow();

							if( held !== null && elements._record.isOpen() === false && ( ( dc.activeElement ?? null ) === null || dc.activeElement === dc.body ) && elements._directory.focusRow( held ) === false )
								elements._directory.focusSearch();
						}, function( status, response ) {

							if( turn === elements._turn && elements._directory !== null )
								elements._directory.notice( Nino.admin.elements._errorText( status, response, '/_admin/elements/error/load' ) );
						} );
						return;
					}

					elements._directory.notice( Nino.content.getText('/_admin/elements/error/unknown') );
				},
			} );

			// The form of a new element is the record's own for any address that says so, and it does not ask what the account may do: an account that may not add
			// one is answered as for an element that does not exist - the address is the one on screen, the sentence stands over the directory and the focus goes
			// to its search. The right is the one the answer of the types gave when they were read: one given meanwhile counts after a reload, as the hidden
			// New element button does, and the server decides the save. Every way the panel hands an address to the record (a hash, a list that arrives, a step) goes through follow()
			const follow = record.follow;

			record.follow = function() {

				const at = Nino.admin.router.current();
				const parts = at.panel === 'elements' ? at.parts : [];

				if( elements._mayInsert() === true || parts.length !== 2 || parts[0] !== elements._currentType || Nino.admin.router.isWord( parts, 1, 'new' ) === false )
					return follow();

				Nino.admin.router.set( 'elements', elements._parts() );

				if( record.isOpen() === false ) {
					elements._directory.notice( Nino.content.getText('/_admin/elements/error/unknown') );
					elements._directory.focusSearch();
				}

				return true;
			};

			// A Discard lets go of what the record kept as unsaved input beyond its fields: the languages of a copy that were refused
			const entry = typeof Nino.admin.dirty === 'object' ? Nino.admin.dirty.entry('elements') : null;

			if( entry !== null ) {

				const discard = entry.discard;

				entry.discard = function() {

					if( elements._view !== null && elements._view.creating === false ) {
						const kept = elements._find( elements._view.key );

						if( kept !== null )
							delete kept['.owed'];
					}

					discard();
				};
			}

			return record;
		},

		/**
		 *	The note a type has for whoever edits its elements, if it has one:
		 *	the fill /_admin/elements/type/<type>/hint - which a unit may bring,
		 *	as the legal texts do to say they are no legal advice. It stays in
		 *	view as a notice, since it is a warning that holds for every element.
		 *	A type without the fill has none
		 *
		 *	@return		{Element|null}
		 */
		_typeNote : function() {

			const text = Nino.content.getText('/_admin/elements/type/'+ Nino.admin.elements._currentType+ '/hint');

			return text === '' ? null : Nino.adminUi.notice( text );
		},

		/**
		 *	Say beside a text of the list that it is not the element's own in the
		 *	language the list shows but another language's: the language, in the
		 *	spelling of the workbench's pill - the word is the
		 *	signal, the pill only sets it apart - and a sentence a screen reader
		 *	reads in its place, since the pill alone is a code
		 *
		 *	@param		{Element}	host				Where the text stands
		 *	@param		{string}	code				The locale the text is written in, eg. de_DE
		 *
		 *	@return		void
		 */
		_markFallback : function( host, code ) {

			const sentence = Nino.adminUi.format( Nino.content.getText('/_admin/elements/label/fallback'), Nino.adminUi.localeName( code ) );

			const badge = Nino.adminUi.el( 'span', 'nino-admin-badge', Nino.adminUi.localeName( code ) );
			badge.dataset.state = 'muted';
			badge.title = sentence;
			badge.setAttribute( 'aria-hidden', 'true' );
			host.appendChild( badge );

			host.appendChild( Nino.adminUi.el( 'span', 'nino-admin-sr-only', sentence ) );
		},

		/**
		 *	The badge of the language a view shows, in its bar: for a language that
		 *	is not the native one, and for the one it shows when that is not the
		 *	workbench's - a language this panel has no translation of (one the website
		 *	does not serve yet), where the form shows and writes another and says so
		 *
		 *	@param		{Element|null}	bar
		 *	@param		{string}				shown				The language on screen
		 *
		 *	@return		void
		 */
		_paintBadge : function( bar, shown ) {
			Nino.adminUi.localeBadge( shown, bar, shown !== Nino.admin.workLocale.current );
		},

		/**
		 *	Fill _referenceOptions with the elements every 'element' field in
		 *	the current model may point at, then continue. Reuses the ordinary
		 *	list action - the referenced type's elements are exactly what it
		 *	returns, labels included - rather than adding an endpoint that
		 *	would answer the same question a second way. Element management is
		 *	one permission, so a type reachable as a reference is one this
		 *	account may list anyway.
		 *
		 *	Runs before the form renders so every select is complete on first
		 *	paint: a language switch draws the fields once more, and options arriving
		 *	afterwards would have to be threaded through that too.
		 *
		 *	@param		{Function}	done				Called once every referenced type has answered
		 *
		 *	@return		void
		 */
		_loadReferenceOptions : function( done ) {

			Nino.admin.elements._referenceOptions = {};

			const model = Nino.admin.elements._currentModel ?? {};
			const types = [];

			Object.keys( model ).forEach( function( key ) {
				const referenced = model[key].elementType;
				if( model[key].type === 'element' && referenced && types.indexOf( referenced ) === -1 )
					types.push( referenced );
			} );

			if( types.length === 0 )
				return done();

			// A type that errors (deleted since the model was written) resolves
			// to an empty list rather than holding the form back - _makeField()
			// then shows the dangling value and says so
			let pending = types.length;

			types.forEach( function( referenced ) {
				Nino.admin.elements._apiCall( 'list', { type : referenced }, function( status, response ) {
					Nino.admin.elements._referenceOptions[referenced] = ( status === 200 && response !== null ) ? ( response.elements ?? [] ) : [];
					if( --pending === 0 )
						done();
				} );
			} );
		},

		/**
		 *	Whether a field is drawn as required: its model says so and a save
		 *	holds the form back for it. An image is uploaded on its own once the
		 *	element exists, a yes/no choice is never empty, and a field this
		 *	account may not write can be neither filled nor focused - none of
		 *	them is something to ask for (see _validate())
		 *
		 *	@param		{string}	key
		 *	@param		{Object}	field					Model field definition
		 *
		 *	@return		{boolean}
		 */
		_isMarkedRequired : function( key, field ) {
			return field.required === true && field.type !== 'image' && field.type !== 'boolean' && Nino.admin.elements._mayUpdate( key ) !== false;
		},

		/**
		 *	The asterisk after the name of a field a block did not make it for: in the words of the name, before
		 *	the (?). Drawn for the eye and hidden from a screen reader, which is told through aria-required on
		 *	the control instead
		 *
		 *	@param		{Element}	field					What the block returned
		 *
		 *	@return		void
		 */
		_star : function( field ) {

			const name = field.querySelector('.nino-admin-field-text') ?? field.querySelector('span');
			const star = dc.createElement('span');

			star.className = 'nino-admin-required';
			star.setAttribute( 'aria-hidden', 'true' );
			star.textContent = '*';
			name.appendChild( star );
		},

		/**
		 *	Whether a value of an array field is a plain list of texts - or
		 *	nothing yet, which is an empty one - and so can be edited as rows
		 *
		 *	@param		{*}				value
		 *
		 *	@return		{boolean}
		 */
		_isStringList : function( value ) {
			return value === undefined || value === null || ( Array.isArray( value ) === true && value.every( function( item ) { return typeof item === 'string' } ) === true );
		},

		/**
		 *	Put the unit of a field - the 'suffix' of its model - beside its control: the control is taken out of
		 *	its field and set into a row with the unit after it
		 *
		 *	@param		{Element}	field					What a block returned
		 *	@param		{Element}	control				The control in it
		 *	@param		{Object}	model					Model field definition ({ suffix, ... })
		 *
		 *	@return		void
		 */
		_unit : function( field, control, model ) {

			if( !model.suffix )
				return;

			const row = dc.createElement('div');
			row.className = 'nino-admin-field-suffixed';
			control.replaceWith( row );
			row.appendChild( control );

			const suffix = dc.createElement('span');
			suffix.className = 'nino-admin-field-suffix';
			suffix.textContent = model.suffix;
			row.appendChild( suffix );
		},

		/**
		 *	The textfills one field takes, as the rows fillsDialog() shows: the name of each is its key read as words,
		 *	its notation the one the field reads, its value what it says in the language being edited
		 *
		 *	@param		{string}		key						Field key
		 *	@param		{Function}	done					Called once with the rows, or with null where they could not be had
		 *
		 *	@return		void
		 */
		_loadFills : function( key, done ) {

			Nino.admin.elements._apiCall( 'fills', { type : Nino.admin.elements._currentType, field : key }, function( status, response ) {

				if( status !== 200 || response === null || Array.isArray( response.fills ) === false ) {
					done( null );
					return;
				}

				done( response.fills.map( function( fill ) {
					return {
						name 			: fill.key.split('/').slice( 2 ).map( function( part ) { return Nino.adminUi.slugLabel( part ) } ).join(' · '),
						notation 	: fill.notation,
						value 		: fill.value,
					};
				} ) );
			} );
		},

		/**
		 *	The "[ ]" of a field, for the blocks that take it as an option: only where the server named the field as one that
		 *	takes textfills for this account (see Admin.php's fillFields()), and the account may write it
		 *
		 *	@param		{string}	key
		 *
		 *	@return		{Object|undefined}				{ editable, load }
		 */
		_fillsOf : function( key ) {

			if( typeof ( Nino.admin.elements._fills[Nino.admin.elements._currentType] ?? {} )[key] !== 'string' || Nino.admin.elements._mayUpdate( key ) !== true )
				return undefined;

			return { editable : true, load : function( done ) { Nino.admin.elements._loadFills( key, done ) } };
		},

		/**
		 *	The sentence behind the (?) of a field that is the alt text of a picture, or that the alt text of a
		 *	picture is written in: said where it is written and where it is used, so neither is found by accident
		 *
		 *	@param		{string}	key
		 *	@param		{Object}	field					Model field definition
		 *
		 *	@return		{string|undefined}
		 */
		_altHelp : function( key, field ) {

			const model = Nino.admin.elements._currentModel || {};

			if( field.type === 'image' && field.alt )
				return Nino.adminUi.format( Nino.content.getText('/_admin/elements/help/image-alt'), Nino.admin.elements._fieldLabel( field.alt ) );

			const image = Object.keys( model ).find( function( imageKey ) { return ( model[imageKey] || {} ).type === 'image' && model[imageKey].alt === key } );

			return image === undefined ? undefined : Nino.adminUi.format( Nino.content.getText('/_admin/elements/help/alt'), Nino.admin.elements._fieldLabel( image ) );
		},

		/**
		 *	Read a list or object field's text: blank is an empty list, a
		 *	JSON array or object is the value, and anything else - a scalar,
		 *	null, a syntax error - is no value at all. The server answers 400
		 *	for the last of those on its own (see \Nino\Elements::valueError());
		 *	this is what lets the form say so before anything is sent, at the
		 *	field, and keep what was typed
		 *
		 *	@param		{string}	text
		 *
		 *	@return		{Object}									{ ok, value } - value is [] where ok is false
		 */
		_parseArray : function( text ) {

			const raw = String( text ?? '' ).trim();
			if( raw === '' )
				return { ok : true, value : [] };

			let value;
			try {
				value = JSON.parse( raw );
			} catch( e ) {
				return { ok : false, value : [] };
			}

			return value !== null && typeof value === 'object' ? { ok : true, value : value } : { ok : false, value : [] };
		},

		/**
		 *	Whether a list or object has nothing in it - the way the kernel
		 *	counts (see \Nino\Elements: count() === 0), so an object with
		 *	entries satisfies a required field the same as a list does
		 *
		 *	@param		{*}				value
		 *
		 *	@return		{boolean}
		 */
		_isEmptyCollection : function( value ) {
			return value === null || typeof value !== 'object' || Object.keys( value ).length === 0;
		},

		/**
		 *	What a number control holds as the value it is saved as: a blank one has no value - null, which the server saves
		 *	as a field that was never set - and 0 is only what is typed as 0. Something that is no number is left as the text
		 *	it is, for the server to refuse as the wrong type; _validate() holds the save back for it before
		 *
		 *	@param		{string}	type					'integer' or 'double'
		 *	@param		{string}	text
		 *
		 *	@return		{number|string|null}
		 */
		_number : function( type, text ) {

			const typed = String( text ).trim();

			if( typed === '' )
				return null;

			const number = type === 'integer' ? parseInt( typed, 10 ) : parseFloat( typed );

			return Number.isNaN( number ) ? typed : number;
		},

		/**
		 *	Build one field of the model as the control of its type, with the handle the form reads, checks and marks it
		 *	by: { key, el, controls, read(), empty(), compare(), error( text ), clear(), focus() }
		 *
		 *	  - a rich text is the editor of the workbench, with the "[ ]" where the account may edit it
		 *	  - yes or no is a switch, a field with fixed values a select, a reference a select or the list of its elements
		 *	  - an image is the file field of the guide: it uploads at once, once the element exists, and says so as a toast
		 *	  - a list of texts is rows, any other list - and an object - JSON in the code field
		 *	  - a number, a date and a moment are their own controls, a text several lines of one with its count
		 *
		 *	A field this account may not write is drawn like any other and locked
		 *
		 *	@param		{string}	key						Field key
		 *	@param		{Object}	field					Its model definition
		 *	@param		{*}				value					Its current value
		 *
		 *	@return		{Object}
		 */
		_makeField : function( key, field, value ) {

			const elements = Nino.admin.elements;
			const label = elements._fieldLabel( key );
			const marked = elements._isMarkedRequired( key, field );
			// What the type says about the field stands behind the (?) at its name, like every other sentence about a field: the
			// sentence of the type first, then the one that says the field is the alt text of a picture or has one. It is never
			// handed to a block as the option 'note', which is a line that stays in view
			const help = [ field.hint, elements._altHelp( key, field ) ].filter( function( sentence ) { return typeof sentence === 'string' && sentence !== '' } ).join(' ') || undefined;
			const fills = elements._fillsOf( key );
			let handle = null;

			if( field.type === 'string' && field.html === true )
				handle = elements._htmlField( key, field, value, label, marked, help, fills );
			else if( field.type === 'boolean' ) {

				const row = Nino.adminUi.switchField( { key : key, label : label, checked : value === true, help : help } );
				const control = row.querySelector('input');

				control.dataset.field = key;
				control.dataset.type = field.type;
				handle = { el : row, controls : [ control ], read : function() { return control.checked }, empty : function() { return false } };
			}
			else if( Array.isArray( field.options ) === true && field.options.length > 0 ) {

				// A field with a fixed set of allowed values renders as a select instead of its type's normal
				// input, whatever that type is - the value is still read per field.type as usual. The word of an
				// option is a fill of the type's own (/_admin/elements/option/<type>/<key>/<value>), which a
				// feature or a project may bring; without one it is the value
				// A field nothing was chosen for shows its first choice, as a select does, and a save writes it
				const row = Nino.adminUi.selectField( { key : key, label : label, help : help, value : value === null || value === undefined ? field.options[0] : value, options : field.options.map( function( opt ) {
					return { value : opt, label : Nino.content.getText('/_admin/elements/option/'+ elements._currentType+ '/'+ key+ '/'+ opt) || opt };
				} ) } );
				const control = row.querySelector('select');

				handle = elements._plain( key, field, row, control, marked );
				handle.read = function() { return control.value };
			}
			else if( field.type === 'element' )
				handle = elements._referenceField( key, field, value, label, marked, help );
			else if( field.type === 'image' )
				handle = elements._imageField( key, field, value, label, help );
			else if( field.type === 'array' )
				handle = elements._arrayField( key, field, value, label, marked, help, fills );
			else if( field.type === 'integer' || field.type === 'double' ) {

				const row = Nino.adminUi.textField( { key : key, type : 'number', label : label, help : help, required : marked, value : value ?? '' } );
				const control = row.querySelector('input');

				control.step = field.type === 'double' ? 'any' : '1';
				control.dataset.field = key;
				control.dataset.type = field.type;
				elements._unit( row, control, field );

				handle = elements._plain( key, field, row, control, false );
				handle.read = function() { return elements._number( field.type, control.value ) };
				handle.empty = function() { return control.value.trim() === '' };
				// A number control that holds something that is no number reads as empty
				handle.badInput = function() { return control.validity !== undefined && control.validity.badInput === true };
			}
			else if( field.type === 'date' ) {

				const row = Nino.adminUi.textField( { key : key, type : 'date', label : label, help : help, required : marked, value : value ?? '' } );
				const control = row.querySelector('input');

				control.dataset.field = key;
				control.dataset.type = field.type;
				elements._unit( row, control, field );

				handle = elements._plain( key, field, row, control, false );
			}
			else if( field.type === 'datetime' ) {

				const moment = Nino.adminUi.dateTime( { key : key, label : label, help : help, required : marked, value : value ?? '' } );

				moment.date.dataset.field = key;
				moment.date.dataset.type = field.type;
				handle = {
					el			: moment.el,
					controls	: [ moment.date, moment.time ],
					read		: function() { return moment.value() },
					empty		: function() { return moment.value() === '' },
					error		: function( id, text ) { return moment.error( text ) },
					clear		: function() { moment.clear() },
					focus		: function() { moment.focus() },
				};
			}
			else
				handle = elements._textField( key, field, value, label, marked, help, fills );

			handle.key = key;
			handle.compare = handle.compare ?? function() { return JSON.stringify( handle.read() ?? null ) };
			handle.clear = handle.clear ?? function() { Nino.adminUi.clearFieldErrors( handle.el ) };
			handle.focus = handle.focus ?? function() { if( handle.controls[0] !== undefined && typeof handle.controls[0].focus === 'function' ) handle.controls[0].focus() };
			handle.error = handle.error ?? function( id, text ) { return Nino.adminUi.fieldError( handle.el, handle.controls[0] ?? null, id, text ) };
			handle.empty = handle.empty ?? function() { return false };

			// A field this account may not write (see the panel's mayUpdate()): rendered exactly as it otherwise would
			// be, then locked. Showing the value matters - it is the context the writable fields next to it are edited
			// in - but nothing here may be typed into, and the save leaves it out
			if( elements._mayUpdate( key ) === false ) {
				handle.el.classList.add( 'admin-field-readonly' );
				handle.el.querySelectorAll('input, textarea, select, button').forEach( function( el ) { el.disabled = true } );
				handle.el.querySelectorAll('[contenteditable]').forEach( function( el ) {
					el.contentEditable = 'false';
					el.setAttribute( 'aria-disabled', 'true' );
				} );
			}

			return handle;
		},

		/**
		 *	The handle of a field of one control that a block drew in a label: the control, the star where the block
		 *	has no option for it, the data the form finds the control by
		 *
		 *	@param		{string}		key
		 *	@param		{Object}		field
		 *	@param		{Element}		row						What the block returned
		 *	@param		{Element}		control
		 *	@param		{boolean}		star					Whether the block did not mark it required itself
		 *
		 *	@return		{Object}
		 */
		_plain : function( key, field, row, control, star ) {

			control.dataset.field = key;
			control.dataset.type = field.type;

			if( star === true ) {
				Nino.admin.elements._star( row );
				control.setAttribute( 'aria-required', 'true' );
			}

			return {
				el			: row,
				controls	: [ control ],
				read		: function() { return control.value },
				empty		: function() { return control.value.trim() === '' },
			};
		},

		/**
		 *	A text of several lines, with the count of its characters under it
		 *
		 *	@return		{Object}
		 */
		_textField : function( key, field, value, label, marked, help, fills ) {

			// Every plain string field: the count of its characters beside the matching maxlength
			const maxlength = field.maxlength ?? Nino.admin.elements.DEFAULT_MAXLENGTH;
			const length = function( text ) { return text.length+ ' / '+ maxlength };

			const row = Nino.adminUi.textareaField( {
				key			: key,
				label		: label,
				help		: help,
				fills		: fills,
				required	: marked,
				value		: value ?? '',
				maxLength	: maxlength,
				rows		: ( field.inputsize ?? 0 ) > 0 ? field.inputsize : 2,
				note		: length( String( value ?? '' ) ),
			} );
			const control = row.querySelector('textarea');
			const counter = row.querySelector('.nino-admin-field-note');

			control.dataset.field = key;
			control.dataset.type = field.type;
			counter.classList.add('nino-admin-char-counter');
			control.addEventListener( 'input', function() {
				counter.textContent = length( control.value );
				counter.classList.toggle( 'is-limit', control.value.length >= maxlength );
			} );
			Nino.admin.elements._unit( row, control, field );

			return Nino.admin.elements._plain( key, field, row, control, false );
		},

		/**
		 *	A rich text: the editor of the workbench in a group named by the field, with the "[ ]" at its name where
		 *	the account may edit the field
		 *
		 *	@return		{Object}
		 */
		_htmlField : function( key, field, value, label, marked, help, fills ) {

			// A contenteditable inside <label> is invalid interactive markup and can make drag-selection fail in
			// Safari: rich text gets a semantic group
			const row = dc.createElement('div');
			row.className = 'nino-admin-field';
			row.setAttribute( 'role', 'group' );
			row.setAttribute( 'aria-label', label );

			const name = dc.createElement('span');
			name.textContent = label;
			row.appendChild( name );

			if( marked === true )
				Nino.admin.elements._star( row );

			// The editor is no block with a help option: the (?) is made here, at the name. It describes the text box through the
			// editor, which takes one string of ids and replaces it as a whole - an error and its end pass the id of the help along
			const helpButton = typeof help === 'string' && help !== '' ? Nino.adminUi.fieldHelp( help, { name : label } ) : null;

			if( helpButton !== null )
				name.appendChild( helpButton );

			// A text whose work textfills decide: the "[ ]" at its name, for an account that may change it
			if( fills !== undefined )
				name.appendChild( Nino.adminUi.fillsButton( { load : fills.load, opener : function() { return Nino.admin.elements._htmlEditors[key] } }, null, label ) );

			const mount = dc.createElement('div');
			row.appendChild( mount );

			const editor = Nino.admin.htmlEditor.create( mount, value ?? '', field.maxlength ?? Nino.admin.elements.DEFAULT_MAXLENGTH, field.inputsize ?? 0, field.blocks === true ? 'blocks' : 'inline' );
			Nino.admin.elements._htmlEditors[key] = editor;

			// On the text box itself, which is what a screen reader lands on
			if( marked === true && typeof editor.mark === 'function' )
				editor.mark( { required : true } );

			const helpId = helpButton === null ? '' : helpButton.sentenceId;

			if( helpId !== '' && typeof editor.mark === 'function' )
				editor.mark( { describedBy : helpId } );

			return {
				el			: row,
				controls	: [],
				read		: function() { return editor.getValue() },
				empty		: function() { return editor.getValue().replace( /<[^>]+>/g, '' ).trim() === '' },
				focus		: function() { editor.focus() },
				error		: function( id, text ) {
					const sentence = Nino.adminUi.fieldError( row, null, id, text );
					if( typeof editor.mark === 'function' )
						editor.mark( { invalid : true, describedBy : ( id+ ' '+ helpId ).trim() } );
					return sentence;
				},
				clear		: function() {
					Nino.adminUi.clearFieldErrors( row );
					if( typeof editor.mark === 'function' )
						editor.mark( { invalid : false, describedBy : helpId } );
				},
			};
		},

		/**
		 *	A reference to another element: the choices are that type's own elements, loaded before the form rendered
		 *	(see _loadReferenceOptions()), and the stored value is the referenced element's full uri - exactly what
		 *	\Nino\Elements::getElement() takes, so a template never has to re-join it with the model. A model that
		 *	allows several references gets the ordered list control instead of the select
		 *
		 *	@return		{Object}
		 */
		_referenceField : function( key, field, value, label, marked, help ) {

			const options = ( Nino.admin.elements._referenceOptions[field.elementType] ?? [] ).map( function( element ) {
				return { value : '/'+ field.elementType+ '/'+ element.uri, label : element.label };
			} );

			if( Nino.adminUi.isMultiElement( field ) === true ) {

				const list = Nino.adminUi.elementList( {
					key 		: key,
					label 	: label,
					value 	: Array.isArray( value ) ? value : [],
					limit 	: field.multiple,
					options : options,
					text 		: {
						search 		: Nino.content.getText('/_admin/elements/label/reference-search'),
						empty 		: Nino.content.getText( options.length === 0 ? '/_admin/elements/label/reference-empty' : '/_admin/elements/label/reference-list-empty' ),
						noMatches : Nino.content.getText('/_admin/elements/label/reference-no-matches'),
						more 			: Nino.content.getText('/_admin/elements/label/reference-more'),
						missing 	: Nino.content.getText('/_admin/elements/label/reference-missing'),
						up 				: Nino.content.getText('/_admin/elements/label/reference-up'),
						down 			: Nino.content.getText('/_admin/elements/label/reference-down'),
						remove 		: Nino.content.getText('/_admin/elements/label/reference-remove'),
						add 			: Nino.content.getText('/_admin/elements/label/reference-add'),
						full 			: Nino.content.getText('/_admin/elements/label/reference-full'),
					},
				} );
				const store = list.querySelector('input[data-field]');

				// Only the asterisk: the control is a list and a search box, with no element a screen reader could be
				// told is required. Its first child is the name
				if( marked === true )
					Nino.admin.elements._star( list );

				Nino.admin.elements._listHelp( list, store, help, label );

				return {
					el			: list,
					controls	: [ store ],
					read		: function() {
						try { return JSON.parse( store.value ) } catch( e ) { return [] }
					},
					empty		: function() { return Array.isArray( this.read() ) === false || this.read().length === 0 },
					focus		: function() { ( list.querySelector('.nino-admin-elementlist-search') ?? list.querySelector('button') ).focus() },
					error		: function( id, text ) { return Nino.adminUi.fieldError( list, null, id, text ) },
				};
			}

			const current = ( value === null || value === undefined ) ? '' : String( value );

			// Always offered, even on a required field: the empty state is what the check of a save needs to catch
			const choices = [ { value : '', label : Nino.content.getText( field.required === true ? '/_admin/elements/label/reference-choose' : '/_admin/elements/label/reference-none' ) } ].concat( options );

			// A reference whose target was deleted since keeps its value instead of silently resetting to none - a
			// save the editor did not intend would otherwise drop the reference for good
			if( current !== '' && options.some( function( e ) { return e.value === current } ) === false )
				choices.push( { value : current, label : current+ ' ('+ Nino.content.getText('/_admin/elements/label/reference-missing')+ ')' } );

			const row = Nino.adminUi.selectField( { key : key, label : label, help : help, value : current, options : choices, note : options.length === 0 ? Nino.content.getText('/_admin/elements/label/reference-empty') : undefined } );
			const control = row.querySelector('select');
			const handle = Nino.admin.elements._plain( key, field, row, control, marked );

			return handle;
		},

		/**
		 *	The (?) at the name of a list of texts or of references, whose blocks have no option for it: made here, in the name,
		 *	which is the first child of the list. The sentence describes the list's hidden store; the rows and buttons the
		 *	list draws are not described by it
		 *
		 *	@param		{Element}		list
		 *	@param		{Element}		store
		 *	@param		{string|undefined}	help
		 *	@param		{string}		label
		 *
		 *	@return		void
		 */
		_listHelp : function( list, store, help, label ) {

			if( typeof help === 'string' && help !== '' )
				list.children[0].appendChild( Nino.adminUi.fieldHelp( help, { field : store, name : label } ) );
		},

		/**
		 *	A list of texts is edited as a list of rows. Anything else a list can hold - objects, numbers, a list inside a
		 *	list - and a text that was typed and is not JSON stay in the JSON field, which can say it
		 *
		 *	@return		{Object}
		 */
		_arrayField : function( key, field, value, label, marked, help, fills ) {

			if( Nino.admin.elements._isStringList( value ) === true ) {

				const list = Nino.adminUi.stringList( {
					key 		: key,
					label 	: label,
					value 	: Array.isArray( value ) ? value : [],
					text 		: {
						add 		: Nino.content.getText('/_admin/elements/label/list-add'),
						remove 	: Nino.content.getText('/_admin/elements/label/reference-remove'),
						up 			: Nino.content.getText('/_admin/elements/label/reference-up'),
						down 		: Nino.content.getText('/_admin/elements/label/reference-down'),
						empty 	: Nino.content.getText('/_admin/elements/label/list-empty'),
						item 		: Nino.adminUi.format( Nino.content.getText('/_admin/elements/label/list-item'), label, '%d' ),
					},
				} );
				const store = list.querySelector('input[data-field]');

				// Only the asterisk, as on the list of references: the name is the control's first child, and a screen
				// reader is told which rows are the field's by the row names
				if( marked === true )
					Nino.admin.elements._star( list );

				Nino.admin.elements._listHelp( list, store, help, label );

				if( field.suffix )
					list.appendChild( Nino.adminUi.el( 'span', 'nino-admin-field-suffix', field.suffix ) );

				return {
					el			: list,
					controls	: [ store ],
					read		: function() {
						try { return JSON.parse( store.value ) } catch( e ) { return [] }
					},
					empty		: function() { return this.read().length === 0 },
					focus		: function() { ( list.querySelector('input[type="text"]') ?? list.querySelector('.nino-admin-stringlist-add') ).focus() },
					error		: function( id, text ) { return Nino.adminUi.fieldError( list, null, id, text ) },
				};
			}

			// A list of anything else, and an object: its JSON, kept as it is stored
			const row = Nino.adminUi.codeField( { key : key, label : label, help : help, fills : fills, required : marked, value : JSON.stringify( value ?? [] ) } );
			const control = row.querySelector('textarea');
			const handle = Nino.admin.elements._plain( key, field, row, control, false );

			handle.read = function() { return Nino.admin.elements._parseArray( control.value ).value };
			// What was typed counts, valid or not: typing into a field that is already wrong is an edit
			handle.compare = function() {
				const parsed = Nino.admin.elements._parseArray( control.value );
				return JSON.stringify( parsed.ok === true ? parsed.value : { invalid : control.value } );
			};
			handle.empty = function() {
				const parsed = Nino.admin.elements._parseArray( control.value );
				return parsed.ok === true && Nino.admin.elements._isEmptyCollection( parsed.value );
			};
			handle.invalid = function() { return Nino.admin.elements._parseArray( control.value ).ok === false };

			return handle;
		},

		/**
		 *	An image: the file field of the guide - a button, the name and size of the chosen file, the limits as its note -
		 *	with the picture beside it and "Remove image" where there is one. It uploads at once, as soon as a file is
		 *	chosen, and says so as a toast: the server commits it to the element and deletes the previous file only once
		 *	the new one is safely written, so a replaced or discarded upload can never leave an orphaned file. It needs a
		 *	saved element (a uri to attach the upload to), so it waits for the first save on a new one
		 *
		 *	@return		{Object}
		 */
		_imageField : function( key, field, value, label, help ) {

			const elements = Nino.admin.elements;
			const state = { value : value ?? '' };
			// A photo is scaled down by fitImage() before it is sent, so the field sets no maxBytes: it would refuse the large photo before fitImage() sees it.
			// The note is joined with '. ' and the hint ends with its own full stop: it is the last part, never one in the middle
			const limits = Nino.adminUi.uploadHint( { scaled : true } );
			const dimensions = field.width && field.height ? Nino.content.getText( field.fit === true ? '/_admin/elements/label/image-largest' : '/_admin/common/label/image-target' )+ ' '+ field.width+ ' × '+ field.height+ ' px' : '';

			const file = Nino.adminUi.fileField( {
				key			: key,
				label		: label,
				help		: help,
				note		: elements._isNew === true ? Nino.content.getText('/_admin/elements/note/image-savefirst') : [ dimensions, limits === null ? '' : limits.textContent ].filter( function( part ) { return part !== '' } ).join('. '),
				accept	: 'image/*',
				onChange : function( chosen ) {
					if( chosen !== null )
						elements._uploadImage( key, chosen, view );
				},
			} );

			const preview = dc.createElement('img');
			preview.className = 'nino-admin-field-image-preview';
			// Empty: the picture stands beside the name of the field, which names it, and a description would become
			// part of the name of the file button as well
			preview.alt = '';
			preview.hidden = ! state.value;
			// Every uploaded image lives under /images (Nino\Images::UPLOAD_DIR), and the stored value is the filename
			// relative to it - the same url \Nino\Images::getUrl() builds server-side, which _uploadImage() renders
			// straight from the response
			if( state.value )
				preview.src = Nino.admin.publicUrl( '/images/'+ state.value );

			// The field is written empty and its file deleted, right away like an upload: only there is an image to take away
			const removeBtn = Nino.adminUi.button( Nino.content.getText('/_admin/elements/label/image-remove'), function() { elements._removeImage( key, label, view ) }, { kind : 'danger', small : true } );
			removeBtn.hidden = ! state.value;

			const shown = Nino.adminUi.el( 'div', 'nino-admin-field-image' );
			shown.appendChild( preview );
			shown.appendChild( removeBtn );

			// A picture below the target size is saved, and that stays said at the field
			const warning = Nino.adminUi.notice('');
			warning.hidden = true;

			file.el.insertBefore( shown, file.el.children[1] );
			file.el.appendChild( warning );

			// A new element has nothing to attach the file to yet
			if( elements._isNew === true )
				file.button.disabled = true;

			const view = { state : state, file : file, preview : preview, remove : removeBtn, warning : warning };

			return {
				el			: file.el,
				controls	: [ file.button ],
				view		: view,
				read		: function() { return state.value },
				empty		: function() { return state.value === '' },
				compare	: function() { return ''; },
				error		: function( id, text ) { file.error( text ); return null },
				clear		: function() { file.clearError() },
				focus		: function() { file.button.focus() },
			};
		},

		/**
		 *	The error of a field of the form on screen is gone: the sentence, and what marks the control
		 *
		 *	@param		{string}	key						A model key, or '.uri'
		 *
		 *	@return		void
		 */
		_clearError : function( key ) {

			const sentence = dc.getElementById( 'elements-error-'+ key );

			if( sentence !== null )
				sentence.remove();

			if( key === '.uri' ) {
				const input = dc.getElementById('elements-form-uri');
				if( input !== null )
					Nino.adminUi.clearFieldErrors( input.closest('label') ?? input );
				return;
			}

			if( Nino.admin.elements._fields[key] !== undefined )
				Nino.admin.elements._fields[key].clear();
		},

		/**
		 *	The model keys of the form on screen, in the order the fields stand in it
		 *
		 *	@return		{Array<string>}
		 */
		_keys : function() {

			const elements = Nino.admin.elements;
			const global = elements._ordered( elements._globalKeys );
			const locale = elements._ordered( elements._localeKeys );

			return elements._titleFirst() === true && locale.indexOf('title') !== -1 ? locale.concat( global ) : global.concat( locale );
		},

		/**
		 *	Whether the form on screen starts with the title: a new element of a type that does not number its elements
		 *	and has a text field `title` (a field that holds no html and is no choice: an address made of markup would need
		 *	a conversion to text first, and a choice is no title typed). Its uri follows the title (see _uriFromTitle()). Where the type has no such field, or numbers its elements, or the element exists, the form
		 *	starts with its uri or has none
		 *
		 *	@return		{boolean}
		 */
		_titleFirst : function() {

			const elements = Nino.admin.elements;
			const field = ( elements._currentModel ?? {} ).title;

			return elements._isNew === true && elements._isNumbered() === false && field !== undefined && field !== null && field.type === 'string' && field.html !== true
				&& ( Array.isArray( field.options ) === false || field.options.length === 0 );
		},

		/**
		 *	The keys of one box of the form in the order they stand: the title first where the form starts with it
		 *
		 *	@param		{Array<string>}	keys
		 *
		 *	@return		{Array<string>}
		 */
		_ordered : function( keys ) {
			return Nino.admin.elements._titleFirst() === true && keys.indexOf('title') > 0 ? [ 'title' ].concat( keys.filter( function( key ) { return key !== 'title' } ) ) : keys;
		},

		/**
		 *	The address an element gets from its title: lower case, `ä ö ü ß` as `ae oe ue ss`, other letters without
		 *	their marks (é as e), every run of anything else as one `-`, none at either end, at most 80 characters
		 *	(cut at the last `-` within them, else hard). What is left is empty or passes the check of the uri that
		 *	_validate() and \Nino\Elements make: a letter or digit first, then letters, digits, `_` and `-`
		 *
		 *	@param		{string}		title
		 *
		 *	@return		{string}
		 */
		_uriFromTitle : function( title ) {

			let slug = String( title ?? '' ).normalize('NFC').toLowerCase()
				.replace( /\u00e4/g, 'ae' ).replace( /\u00f6/g, 'oe' ).replace( /\u00fc/g, 'ue' ).replace( /\u00df/g, 'ss' )
				.normalize('NFD').replace( /[\u0300-\u036f]/g, '' )
				.replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );

			if( slug.length > 80 ) {

				// A cut at a hyphen or in a run without one cannot leave a hyphen at its end: there is no hyphen beside another
				const head = slug.slice( 0, 81 );
				const cut = head.lastIndexOf('-');

				slug = cut > 0 ? head.slice( 0, cut ) : slug.slice( 0, 80 );
			}

			return slug;
		},

		/**
		 *	Everything that holds this save back, in the order the form shows it: the uri of a new element, then the
		 *	global fields in model order and the fields of the language on screen - in a form that starts with the title
		 *	(see _titleFirst()) the title comes before the uri. Each problem is { key, kind, label } -
		 *	key is '.uri' for the uri, kind is 'required' for an empty required field, 'json' for a list or object text
		 *	that does not parse, 'number' for a number control that holds no number, 'uri' for an element name that is no
		 *	slug and 'taken' for one the type has already.
		 *
		 *	An image field is never among them, even if its model says required: its file is uploaded separately, only
		 *	once the element exists and has a uri to attach the upload to, so on a new element it is empty by
		 *	construction - holding the save back for it would make the element impossible to create. Same rule
		 *	\Nino\Elements applies on insert, and the one the Element Types tab enforces when writing a model.
		 *	Nor is a field this account may not write: the save leaves it out, and it can be neither filled in nor focused
		 *
		 *	@return		{Array<Object>}
		 */
		_validate : function() {

			const elements = Nino.admin.elements;
			const model = elements._currentModel;
			const problems = [];

			const uriInput = dc.getElementById('elements-form-uri');
			let uriProblem = null;

			if( elements._isNew === true && elements._isNumbered() === false && uriInput !== null ) {

				const uri = uriInput.value.trim();
				const label = Nino.content.getText('/_admin/elements/label/uri');

				if( uri === '' )
					uriProblem = { key : '.uri', kind : 'required', label : label };
				else if( /^[A-Za-z0-9][A-Za-z0-9_-]*$/.test( uri ) === false )
					uriProblem = { key : '.uri', kind : 'uri', label : label };
				else if( elements._rows.some( function( row ) { return row['.uri'] === uri } ) === true )
					uriProblem = { key : '.uri', kind : 'taken', label : label };
			}

			// The first problem is the first on screen, and the focus goes there: the uri stands among the fields where the form
			// draws it (see _drawFields()), which is before all of them unless the form starts with the title
			const before = elements._keysBeforeUri();

			const untouched = elements._untouchedLocale();

			elements._keys().forEach( function( key ) {

				if( uriProblem !== null && before.indexOf( key ) === -1 ) {
					problems.push( uriProblem );
					uriProblem = null;
				}

				const definition = model[key];
				const handle = elements._fields[key];

				if( untouched === true && elements._localeKeys.indexOf( key ) !== -1 )
					return;

				if( handle === undefined || definition.type === 'image' || definition.type === 'boolean' || elements._mayUpdate( key ) === false )
					return;

				let kind = null;

				if( typeof handle.badInput === 'function' && handle.badInput() === true )
					kind = 'number';
				else if( typeof handle.invalid === 'function' && handle.invalid() === true )
					kind = 'json';
				else if( definition.required === true && handle.empty() === true )
					kind = 'required';

				if( kind !== null )
					problems.push( { key : key, kind : kind, label : elements._fieldLabel( key ) } );
			} );

			if( uriProblem !== null )
				problems.push( uriProblem );

			return problems;
		},

		/**
		 *	The keys that stand before the uri in the form on screen: none, unless the form starts with the title - then
		 *	the fields of the language when the title is one of them (their box comes first), else the title alone
		 *
		 *	@return		{Array<string>}
		 */
		_keysBeforeUri : function() {

			const elements = Nino.admin.elements;

			if( elements._titleFirst() === false )
				return [];

			return elements._localeKeys.indexOf('title') !== -1 ? elements._localeKeys : [ 'title' ];
		},

		/**
		 *	The sentence that says one problem at its field, in the words of the guide: "<Name> is missing.", "<Name> is
		 *	not valid: <what is expected>.", "<Name> is already taken."
		 *
		 *	@param		{Object}	problem				One of _validate()
		 *
		 *	@return		{string}
		 */
		_sentence : function( problem ) {

			const invalid = function( expected ) {
				return Nino.adminUi.format( Nino.content.getText('/_admin/elements/error/invalid'), problem.label, Nino.content.getText( expected ) );
			};

			switch( problem.kind ) {
				case 'json':
					return invalid('/_admin/elements/expect/json');
				case 'number':
					return invalid('/_admin/elements/expect/number');
				case 'uri':
					return invalid('/_admin/elements/expect/uri');
				case 'taken':
					return Nino.adminUi.format( Nino.content.getText('/_admin/elements/error/taken'), problem.label );
				default:
					return Nino.adminUi.format( Nino.content.getText('/_admin/common/error/missing'), problem.label );
			}
		},

		/**
		 *	Say where a save was refused: every problem gets its sentence at its field, aria-invalid and aria-describedby,
		 *	the line of the bar says once that something is wrong, and the focus goes to the first field. The sentences
		 *	are not alerts - a form with six empty fields would announce six at once - the line is announced, and focus
		 *	plus aria-describedby tell the rest where the person is standing
		 *
		 *	@param		{Array<Object>}	problems			What _validate() found
		 *
		 *	@return		void
		 */
		_showProblems : function( problems ) {

			const elements = Nino.admin.elements;

			elements._clearErrors();

			problems.forEach( function( problem ) {
				elements._say( problem.key, elements._sentence( problem ) );
			} );

			if( problems.length === 0 )
				return;

			elements._focusField( problems[0].key );
		},

		/**
		 *	Put one sentence at the field of a key, or at the uri
		 *
		 *	@param		{string}	key						A model key, or '.uri'
		 *	@param		{string}	text
		 *
		 *	@return		{boolean}									Whether the form has the field
		 */
		_say : function( key, text ) {

			const id = 'elements-error-'+ key;

			if( dc.getElementById( id ) !== null )
				return true;

			if( key === '.uri' ) {

				const input = dc.getElementById('elements-form-uri');

				if( input === null || input.type === 'hidden' )
					return false;

				Nino.adminUi.fieldError( input.closest('label'), input, id, text );
				return true;
			}

			const handle = Nino.admin.elements._fields[key];

			if( handle === undefined )
				return false;

			handle.error( id, text );
			return true;
		},

		/**
		 *	The focus to the field of a key, or to the uri
		 *
		 *	@param		{string}	key
		 *
		 *	@return		void
		 */
		_focusField : function( key ) {

			if( key === '.uri' ) {
				const input = dc.getElementById('elements-form-uri');
				if( input !== null && input.type !== 'hidden' )
					input.focus();
				return;
			}

			if( Nino.admin.elements._fields[key] !== undefined )
				Nino.admin.elements._fields[key].focus();
		},

		/**
		 *	Take every sentence of a refused save off the form on screen
		 *
		 *	@return		void
		 */
		_clearErrors : function() {

			const view = Nino.admin.elements._view;

			if( view === null )
				return;

			Nino.adminUi.clearFieldErrors( view.wrap );
			Object.keys( Nino.admin.elements._fields ).forEach( function( key ) { Nino.admin.elements._fields[key].clear() } );
		},

		/**
		 *	The server refused a save for fields - the answer's `fields`, which a callback of the write names
		 *	(\Nino\Elements::refuse()), or its `field`, which says what one sentence is about: each is said at its field
		 *	like a problem the form found itself - the sentence under the field, aria-invalid, aria-describedby - and the
		 *	focus goes to the first. The line of the bar says the first sentence as it does for every failed request. A
		 *	refusal that names no field of the form stays in the line
		 *
		 *	@param		{number}		status
		 *	@param		{*}					response			Parsed response body of the refused save
		 *
		 *	@return		void
		 */
		_refuse : function( status, response ) {

			const elements = Nino.admin.elements;
			const body = response !== null && typeof response === 'object' ? response : {};
			const named = [];

			if( Array.isArray( body.fields ) === true ) {
				body.fields.forEach( function( item ) {

					if( item === null || typeof item !== 'object' || typeof item.field !== 'string' || typeof item.error !== 'string' || item.error === '' )
						return;

					// The words of the workbench for a code it knows, the callback's own sentence otherwise. A field is told
					// "changed" in a word of its own: the sentence of the code names the fields (%s) and is read by the line of
					// the bar, with the params, while this one is read as it stands
					const known = typeof item.code === 'string' && /^[a-z][a-z0-9_-]*$/.test( item.code ) === true
						? Nino.content.getText( item.code === 'elements_changed' ? '/_admin/elements/error/changed' : '/_admin/error/'+ item.code )
						: '';

					named.push( { key : item.field, text : known !== '' ? known : item.error } );
				} );
			}
			else if( typeof body.field === 'string' && body.field !== '' )
				named.push( { key : body.field, text : Nino.admin.elements._errorText( status, response, '/_admin/elements/error/save' ) } );

			const drawn = named.filter( function( item ) { return elements._say( item.key, item.text ) } );

			if( drawn.length > 0 )
				elements._focusField( drawn[0].key );
		},

		/**
		 *	Destroy any currently mounted nino-admin-richtext instances (removes their
		 *	document-level selectionchange listener) - call before clearing/
		 *	replacing the DOM that contains them
		 *
		 *	@return		void
		 */
		_destroyHtmlEditors : function() {
			Object.keys( Nino.admin.elements._htmlEditors ).forEach( function( key ) { Nino.admin.elements._htmlEditors[key].destroy() } );
			Nino.admin.elements._htmlEditors = {};
		},

		/**
		 *	A value of the server as the stamp of a field keeps it: a copy, which nothing that is typed or parsed later can
		 *	change, and null for a field the server has no value of
		 *
		 *	@param		{*}		value
		 *
		 *	@return		{*}
		 */
		_stampOf : function( value ) {
			return value === undefined || value === null ? null : JSON.parse( JSON.stringify( value ) );
		},

		/**
		 *	Let go of everything a form on screen carries besides its values: the
		 *	baselines its controls are compared with, the copy that nobody has
		 *	saved. Called wherever a form is opened or dropped
		 *
		 *	@return		void
		 */
		_resetEdits : function() {
			Nino.admin.elements._copy			= false;
			// Every form that is drawn starts untouched: a language that moved, "Create and add another" and a copy draw it
			// once more, and what was typed into the form before is not in the new one
			Nino.admin.elements._uriByHand		= false;
			Nino.admin.elements._baseline	= { uri : null, fields : {} };
		},

		/**
		 *	What the uri and the fields hold now, as the baseline the form is compared with. Not an image (an upload
		 *	commits it by itself) and not a field this account may not write
		 *
		 *	@return		void
		 */
		_captureBaseline : function() {

			const uri = dc.getElementById('elements-form-uri');

			Nino.admin.elements._baseline = { uri : uri === null || uri.type === 'hidden' ? null : uri.value.trim(), fields : {} };

			Nino.admin.elements._keys().forEach( function( key ) {
				if( Nino.admin.elements._counts( key ) === true )
					Nino.admin.elements._baseline.fields[key] = Nino.admin.elements._fields[key].compare();
			} );
		},

		/**
		 *	Whether what is typed into a field is input of the form: not an image, and not a field this account may not write
		 *
		 *	@param		{string}	key
		 *
		 *	@return		{boolean}
		 */
		_counts : function( key ) {
			return Nino.admin.elements._fields[key] !== undefined && Nino.admin.elements._currentModel[key].type !== 'image' && Nino.admin.elements._mayUpdate( key ) === true;
		},

		/**
		 *	The workbench's content language moved (Nino.admin.workLocale): the elements on screen show their cells in it - the
		 *	list is read once more - and the record that is open draws itself once more in the other language - what it
		 *	held was saved or thrown away by the question the shell asked first. Anything else - the picker of the types, a
		 *	level that is not drawn - reads the language when it is drawn. A record of a type with no field per language,
		 *	and a language this panel has no field for (one the website does not serve yet), stay as they are
		 *
		 *	@param		{string}	locale
		 *
		 *	@return		void
		 */
		_followLocale : function( locale ) {

			const elements = Nino.admin.elements;

			if( elements._level !== 'list' || elements._currentType === null || elements._directory === null )
				return;

			elements._loadRows( true );

			if( elements._record.isOpen() === false || elements._view === null )
				return;

			if( elements._localeKeys.length > 0 && elements._locales.indexOf( locale ) !== -1 && elements._formLocale() !== elements._locale )
				elements._redraw();
			else if( elements._view.legend !== null )
				elements._paintBadge( elements._view.legend, elements._locale );
		},

		/**
		 *	The heading of the record of an element: its title in the language on screen, or its uri where the type has no
		 *	title field or it is empty for that language yet
		 *
		 *	@param		{Object}	row						The row of the element
		 *
		 *	@return		{string}
		 */
		_headingText : function( row ) {

			const values = ( ( row['.element'] ?? {} ).locales ?? {} )[Nino.admin.elements._formLocale()] ?? {};
			const title = values.title;

			return ( title !== undefined && title !== null && title !== '' ) ? String( title ) : row['.uri'];
		},

		/**
		 *	Take the editors of the record that was on screen down, and what the body kept of it with them
		 *
		 *	@return		void
		 */
		_release : function() {

			Nino.admin.elements._destroyHtmlEditors();
			Nino.admin.elements._view = null;
			Nino.admin.elements._ctx = null;
		},

		/**
		 *	The content of the record: the fields of every language in one section and those of the language on screen in
		 *	another - for a new element with its uri -, the raw storage for whoever manages the type. What the fields are
		 *	is kept in ctx.view, which the save finds there
		 *
		 *	@param		{Object}		row
		 *	@param		{Object}		ctx
		 *
		 *	@return		{Element}
		 */
		_body : function( row, ctx ) {

			const elements = Nino.admin.elements;

			elements._release();

			const creating = ctx.creating === true;
			const wrap = Nino.adminUi.el( 'div', 'nino-admin-dialog-fields' );

			// The root of what the panel's stylesheet arranges in the record: the dialog stands outside the pane of the panel
			wrap.id = 'elements-form';

			const view = { key : creating ? null : row['.uri'], creating : creating, row : row, wrap : wrap, legend : null, stored : null, held : [], draw : null, first : null };

			view.draw = function() { elements._drawFields( view ) };

			// The stamps of the pictures of an element are not in the list: one elements/get reads them when the record of a type that has
			// image fields opens, and the picture buttons are busy until it has answered
			if( creating === false && row['.stamped'] !== true && elements._imageKeys().length > 0 )
				view.pending = true;

			ctx.view = view;
			elements._view = view;
			elements._ctx = ctx;

			// A copy that was asked for is made by the form that makes an element, by no entry
			if( creating === false )
				elements._copying = null;

			view.draw();

			if( view.pending === true )
				elements._readStamps( view );

			// A copy nobody has saved is the one state "unsaved" is for, and so are the languages of a copy that were refused
			if( creating === true && row['.copy'] === true ) {
				ctx.touch();
				ctx.status.dirty( Nino.content.getText('/_admin/elements/msg/duplicated') );
			}
			else if( creating === false && Object.keys( row['.owed'] ?? {} ).length > 0 )
				ctx.touch();

			return wrap;
		},

		/**
		 *	Draw the fields of the record into its room: from the row of the element as the rows hold it - what was saved
		 *	and what was read last - in the language the workbench edits content in
		 *
		 *	@param		{Object}		view					What the body keeps
		 *
		 *	@return		void
		 */
		_drawFields : function( view ) {

			const elements = Nino.admin.elements;

			elements._destroyHtmlEditors();
			elements._fields = {};
			elements._stamp = {};
			elements._resetEdits();

			// A form that is being made holds its row; an element that exists is read from the rows, where the last save and the last reading put it
			const row = view.creating === true ? view.row : ( elements._find( view.key ) ?? view.row );
			const element = row['.element'];

			view.row = row;
			view.legend = null;

			// What the record is drawn from is what it knows of the element
			element.known = JSON.parse( JSON.stringify( { global : element.global, locales : element.locales } ) );
			elements._isNew 				= view.creating;
			elements._currentUri		= view.creating === true ? null : row['.uri'];
			elements._globalValues	= element.global;
			elements._localeValues	= element.locales;
			elements._imageStamps		= element.images;
			elements._copy					= view.creating === true && row['.copy'] === true;

			const wrap = view.wrap;
			wrap.innerHTML = '';

			const locale = elements._formLocale();
			// A language of a copy that was refused shows what was typed for it: the server holds nothing of it
			const owed = view.creating === false && ( row['.owed'] ?? {} )[locale] !== undefined && elements._localeValues[locale] === undefined;
			const values = elements._localeValues[locale] ?? ( owed === true ? row['.owed'][locale] : {} );
			const withLocale = elements._localeKeys.length > 0;
			elements._locale = locale;

			// A form that starts with the title and holds it in the box of the language starts with that box
			const localeFirst = elements._titleFirst() === true && withLocale === true && elements._localeKeys.indexOf('title') !== -1;
			let lateBox = null;

			// The fields of every language: the uri of a new element, which is how it gets its identifier, and the
			// fields the type does not write per language
			if( elements._globalKeys.length > 0 || elements._isNew === true ) {

				const globalWrap = dc.createElement('fieldset');
				globalWrap.id = 'elements-form-global';
				globalWrap.appendChild( Nino.adminUi.el( 'legend', '', Nino.content.getText( withLocale === true ? '/_admin/elements/label/global' : '/_admin/elements/label/content' ) ) );

				// A form that starts with the title has its uri after it: in this box where the title is one of its fields,
				// else after the box of the language, which then comes first
				const uriRow = elements._isNew === true ? elements._uriField() : null;
				const titleHere = elements._titleFirst() === true && elements._globalKeys.indexOf('title') !== -1;

				if( uriRow === null )
					wrap.appendChild( elements._hiddenUri() );
				else if( titleHere === false )
					globalWrap.appendChild( uriRow );

				elements._ordered( elements._globalKeys ).forEach( function( key ) {
					elements._stamp[key] = elements._stampOf( elements._globalValues[key] );
					elements._fields[key] = elements._makeField( key, elements._currentModel[key], elements._globalValues[key] ?? null );
					globalWrap.appendChild( elements._fields[key].el );

					if( titleHere === true && key === 'title' )
						globalWrap.appendChild( uriRow );
				} );

				if( localeFirst === true )
					lateBox = globalWrap;
				else
					wrap.appendChild( globalWrap );
			}
			else
				wrap.appendChild( elements._hiddenUri() );

			// The fields of the language on screen
			if( withLocale === true ) {

				const localeWrap = dc.createElement('fieldset');
				localeWrap.id = 'elements-form-locale';

				const legend = Nino.adminUi.el( 'legend', '', Nino.adminUi.format( Nino.content.getText('/_admin/elements/label/language'), Nino.adminUi.localeName( locale ) ) );
				localeWrap.appendChild( legend );
				view.legend = legend;

				elements._paintBadge( legend, locale );

				elements._ordered( elements._localeKeys ).forEach( function( key ) {
					elements._stamp[key] = owed === true ? null : elements._stampOf( values[key] );
					elements._fields[key] = elements._makeField( key, elements._currentModel[key], values[key] ?? null );
					localeWrap.appendChild( elements._fields[key].el );
				} );

				wrap.appendChild( localeWrap );
			}

			if( lateBox !== null )
				wrap.appendChild( lateBox );

			// What is actually on disk, folded away - a manager's view
			const raw = elements._renderRaw( view );
			if( raw !== null )
				wrap.appendChild( raw );

			// What is typed into a field lets go of what the record said was wrong with it
			const letGo = function( ev ) {

				if( ev === undefined || ev === null || ev.target === null || typeof ev.target !== 'object' )
					return;

				// A file chosen is no text typed: the file field says what is wrong with it in the same event, and that sentence stays
				if( ev.target.type === 'file' )
					return;

				const uri = dc.getElementById('elements-form-uri');

				// A uri that was typed stays what it is. One that was emptied is untouched: the title writes it at its next input
				if( uri !== null && ev.target === uri ) {
					elements._uriByHand = uri.value !== '';
					elements._clearError('.uri');
				}

				// The uri of a new element follows its title until a person has typed into the uri. It is written by an
				// input into the title, never by the form being drawn: a copy carries the title of its original, and the uri made
				// of that title would often be one the type has, or not the one wanted. Only a change of the title says that
				// the copy is an element of its own, so the uri of a copy stays empty until then. Every
				// form that is drawn starts untouched (see _resetEdits()): one drawn for another language or for the next element
				// is written by its own title, whatever was typed into the form before it
				if( uri !== null && elements._uriByHand === false && elements._titleFirst() === true && elements._fields.title !== undefined
					&& elements._within( elements._fields.title.el, ev.target ) === true ) {
					uri.value = elements._uriFromTitle( elements._fields.title.read() );
					elements._clearError('.uri');
				}

				Object.keys( elements._fields ).forEach( function( key ) {
					if( elements._within( elements._fields[key].el, ev.target ) === true )
						elements._clearError( key );
				} );
			};

			wrap.addEventListener( 'input', letGo );
			wrap.addEventListener( 'change', letGo );

			elements._captureBaseline();

			// ...and its fields count as changed, so that the next save writes them
			if( owed === true )
				elements._localeKeys.forEach( function( key ) {
					if( elements._baseline.fields[key] !== undefined )
						elements._baseline.fields[key] = '\u0000owed';
				} );

			if( view.creating === false && ( view.pending === true || typeof view.stampError === 'string' ) )
				elements._busy( view );
		},

		/**
		 *	The image fields of the open type, in model order
		 *
		 *	@return		{Array<string>}
		 */
		_imageKeys : function() {

			const model = Nino.admin.elements._currentModel || {};

			return Object.keys( model ).filter( function( key ) { return ( model[key] || {} ).type === 'image' } );
		},

		/**
		 *	Read what the list leaves out of the element the record is open on - the stamps of its pictures - with one
		 *	elements/get. An answer that comes after the person stepped on or closed the record is dropped; a failure is said at the
		 *	picture fields, whose buttons stay shut, and leaves the rest of the record to be used
		 *
		 *	@param		{Object}		view					What the body keeps
		 *
		 *	@return		void
		 */
		_readStamps : function( view ) {

			const elements = Nino.admin.elements;
			const row = view.row;

			elements._apiCall( 'get', { type : elements._currentType, uri : view.key }, function( status, response ) {

				if( elements._view !== view )
					return;

				if( status !== 200 || response === null ) {
					view.stampError = Nino.admin.elements._errorText( status, response, '/_admin/elements/error/load' );
					elements._busy( view );
					return;
				}

				const shaped = elements._shape( { images : response.images, raw : response.raw } );
				const images = row['.element'].images;

				elements._replace( images.global, shaped.images.global );
				elements._replace( images.locales, shaped.images.locales );
				elements._replace( row['.element'].raw, shaped.raw );

				row['.stamped'] = true;
				row['.rawLoaded'] = true;
				view.pending = false;
				view.stampError = null;
				elements._busy( view );
			} );
		},

		/**
		 *	Shut the picture buttons of the record while the stamps are read or could not be read, and say where it failed;
		 *	open them once they are known
		 *
		 *	@param		{Object}		view
		 *
		 *	@return		void
		 */
		_busy : function( view ) {

			const elements = Nino.admin.elements;
			const shut = view.pending === true;

			elements._imageKeys().forEach( function( key ) {

				const handle = elements._fields[key];

				if( handle === undefined || handle.view === undefined )
					return;

				handle.view.file.button.disabled = shut === true || view.creating === true;
				handle.view.remove.disabled = shut === true;

				if( typeof view.stampError === 'string' && view.stampError !== '' )
					handle.view.file.error( view.stampError );
			} );
		},

		/**
		 *	Take the input from the fields of the record while a save runs, and give it back: what could be typed into is
		 *	shut, and opened only where it was open - a field this account may not write, and the number a numbered type
		 *	gives its next element, stay shut
		 *
		 *	@param		{Object}		view					What the body keeps
		 *	@param		{boolean}		on
		 *
		 *	@return		void
		 */
		_lock : function( view, on ) {

			view.wrap.classList.toggle( 'admin-pending', on );

			if( on === true )
				view.held = Array.from( view.wrap.querySelectorAll('input, textarea, select, button, [contenteditable]') ).filter( function( el ) {
					return el.hasAttribute('contenteditable') ? el.contentEditable !== 'false' : el.disabled !== true;
				} );

			view.held.forEach( function( el ) {

				if( el.hasAttribute('contenteditable') ) {
					el.contentEditable = on === true ? 'false' : 'true';
					el.setAttribute( 'aria-disabled', on === true ? 'true' : 'false' );
				}
				else
					el.disabled = on === true;
			} );

			if( on !== true )
				view.held = [];
		},

		/**
		 *	The uri of the element that is open, which the form reads back when it saves: nothing a person types into
		 *
		 *	@return		{Element}
		 */
		_hiddenUri : function() {

			const input = Nino.adminUi.el('input');

			input.type = 'hidden';
			input.id = 'elements-form-uri';
			input.value = Nino.admin.elements._currentUri;

			return input;
		},

		/**
		 *	The field of the uri of a new element: asked for where the type does not number its elements, else shown
		 *	as the number the next one gets, locked. The control is the form's own #elements-form-uri either way - an
		 *	empty uri is exactly what tells the backend to allocate the next number
		 *
		 *	@return		{Element}
		 */
		_uriField : function() {

			const elements = Nino.admin.elements;

			if( elements._isNumbered() === true ) {

				const row = Nino.adminUi.textField( { id : 'elements-form-uri', label : Nino.content.getText('/_admin/elements/label/uri'), help : Nino.content.getText('/_admin/elements/help/uri-numbered'), value : '' } );
				const input = row.querySelector('input');

				// The number the element will get is what its field says, and nothing is sent for it
				input.placeholder = '/'+ elements._currentType+ '/'+ elements._nextUri();
				input.disabled = true;
				input.dataset.dirty = 'ignore';

				return row;
			}

			const row = Nino.adminUi.textField( { id : 'elements-form-uri', label : Nino.content.getText('/_admin/elements/label/uri'), help : Nino.content.getText('/_admin/elements/help/uri'), required : true, value : '', autocomplete : 'off' } );

			row.querySelector('input').dataset.field = '.uri';

			return row;
		},

		/**
		 *	Whether a node stands in an element, the element itself included
		 *
		 *	@param		{Object}		ancestor
		 *	@param		{Object}		node
		 *
		 *	@return		{boolean}
		 */
		_within : function( ancestor, node ) {

			for( let at = node; at !== null && at !== undefined; at = at.parentNode )
				if( at === ancestor )
					return true;

			return false;
		},

		/**
		 *	The element's storage buckets as they are on disk, read-only and folded away: '*' holds the global fields
		 *	every locale shares, each locale bucket only that locale's own values, and a locale missing here falls
		 *	back to '*'. Nothing to show for a new element. The buckets are not in the list: they are read with
		 *	elements/get when the drawer is opened, which says that it is loading and says where it failed
		 *
		 *	@param		{Object}		view					What the body keeps
		 *
		 *	@return		{Element|null}
		 */
		_renderRaw : function( view ) {

			const elements = Nino.admin.elements;

			if( view.creating === true )
				return null;

			const row = view.row;
			const content = Nino.adminUi.el( 'div', 'elements-raw' );
			let reading = false;

			const show = function() {

				content.innerHTML = '';

				Object.keys( row['.element'].raw ).forEach( function( bucket ) {
					// textContent, never innerHTML - stored values are arbitrary content and must never be parsed as markup here
					const field = Nino.adminUi.codeField( { key : 'raw-'+ bucket, label : bucket, rows : 6, value : JSON.stringify( row['.element'].raw[bucket], null, 2 ) } );
					const area = field.querySelector('textarea');

					area.readOnly = true;
					area.dataset.dirty = 'ignore';
					content.appendChild( field );
				} );
			};

			// What the blocks give for a state in place of content: the sentence that is loading, and the error
			const say = function( text ) {
				content.innerHTML = '';
				content.appendChild( Nino.adminUi.el( 'p', 'nino-admin-loading', text ) );
			};

			const read = function() {

				if( row['.rawLoaded'] === true ) {
					show();
					return;
				}

				if( reading === true )
					return;

				reading = true;
				say( Nino.content.getText('/_admin/elements/label/raw-loading') );

				elements._apiCall( 'get', { type : elements._currentType, uri : view.key }, function( status, response ) {

					reading = false;

					if( status !== 200 || response === null ) {
						Nino.adminUi.showError( content, status, response, '/_admin/elements/error/load' );
						return;
					}

					elements._replace( row['.element'].raw, elements._shape( { raw : response.raw } ).raw );
					row['.rawLoaded'] = true;
					show();
				} );
			};

			if( row['.rawLoaded'] === true )
				show();

			// A drawer that is open shows what is stored after a write too: the record asks it to read once more
			view.rawOpen = false;
			view.rawRead = function() {
				row['.rawLoaded'] = false;
				read();
			};

			const drawer = Nino.adminUi.accordion( { id : 'elements-form-raw', collapsible : true, sections : [ { key : 'raw', label : Nino.content.getText('/_admin/elements/label/raw'), content : content } ], onToggle : function( open ) {

				view.rawOpen = open.length > 0;

				if( open.length > 0 )
					read();
			} } );

			return drawer.el;
		},

		/**
		 *	Whether the open element holds any text in a language: the server answers every language of the site for an
		 *	element that exists, with null for each field it has nothing of
		 *
		 *	@param		{string}	locale
		 *
		 *	@return		{boolean}
		 */
		_hasText : function( locale ) {

			const values = Nino.admin.elements._localeValues[locale];

			return values !== undefined && Nino.admin.elements._localeKeys.some( function( key ) { return values[key] !== null && values[key] !== undefined } );
		},

		/**
		 *	Whether the language on screen of an element that exists is left as it was drawn: the element has no text in it
		 *	and no field of it was typed into. Such a language is neither checked nor written - opening an element in a
		 *	language it does not have to change a field every language shares must not ask for a text there
		 *
		 *	@return		{boolean}
		 */
		_untouchedLocale : function() {

			const elements = Nino.admin.elements;

			return elements._isNew === false && elements._hasText( elements._locale ) === false && elements._localeKeys.every( function( key ) {
				return elements._counts( key ) === false || elements._fields[key].compare() === elements._baseline.fields[key];
			} );
		},

		/**
		 *	The fields of the form on screen that are to be written. A new element is written whole. An element that exists
		 *	is written as far as it was changed: every field is sent only where its control holds something other than
		 *	what it held when it was drawn or last saved - the fields every language shares as well as those of the language on
		 *	screen - so that a save never writes back what somebody else changed meanwhile in a field nobody here touched,
		 *	and a form saved without a change writes nothing. A read-only field is never sent
		 *
		 *	@return		{Object}
		 */
		_collect : function() {

			const elements = Nino.admin.elements;
			const fields = {};

			elements._keys().filter( function( key ) {
				return elements._mayUpdate( key ) === true && ( elements._isNew === true || ( elements._counts( key ) === true && elements._fields[key].compare() !== elements._baseline.fields[key] ) );
			} ).forEach( function( key ) { fields[key] = elements._fields[key].read() } );

			return fields;
		},

		/**
		 *	Collect the record's current values and save (insert or update) the element, in the language on screen
		 *
		 *	A save ends in done( ok, result ) on every way it can end: done( true, { row } ) once everything was written - the
		 *	row is in the directory by then -, done( false, { error } ) for a refusal, done( false, { conflict : true, error } )
		 *	where another tab or person changed fields this save was about to write, and done( false, { made : true, row, error } )
		 *	where the copy of an element made the new element and a later language of it failed. The save that answers the
		 *	question of a conflict with "Overwrite" (ctx.overwrite) writes over exactly what the refusal said the server
		 *	holds, and a third change in between is a conflict once more
		 *
		 *	@param		{Object}		row
		 *	@param		{Object}		ctx
		 *	@param		{Function}	done					done( ok, { row, error, conflict, made } )
		 *
		 *	@return		void
		 */
		_save : function( row, ctx, done ) {

			const elements = Nino.admin.elements;
			const view = ctx.view;
			const creating = ctx.creating === true;

			elements._clearErrors();

			// Nothing is sent while something holds the save back: the problems are said at their fields, with the focus
			// on the first (see _validate())
			const problems = elements._validate();
			if( problems.length > 0 ) {
				elements._showProblems( problems );
				return done( false, { error : Nino.content.getText('/_admin/elements/error/fields') } );
			}

			// A numbered type is saved with no uri on purpose - that is what asks the backend for the next number.
			// Reassigned below, once the insert says which one it got, so the rest of this same save addresses the
			// element that now exists
			let uri = dc.getElementById('elements-form-uri').value.trim();

			const locale = elements._locale;
			const type = elements._currentType;
			const fields = elements._collect();

			// The copy of an element carries every language the original has: they are written after the one on screen
			const others = creating === true && elements._copy === true ? Object.keys( elements._localeValues ).filter( function( code ) { return code !== locale && elements._hasText( code ) } ) : [];

			// The languages of a copy that were refused are owed to the element: they are written after the one on screen, which is written
			// with the others where it is one of them (its fields count as changed)
			const owing = creating === false ? Object.keys( row['.owed'] ?? {} ).filter( function( code ) { return code !== locale } ) : [];

			// Nothing was changed in an element that exists: there is nothing to write, and the file stays as it is
			if( creating === false && Object.keys( fields ).length === 0 && owing.length === 0 )
				return done( true, { row : elements._find( view.key ) ?? row } );

			// A control that is shut while the request runs loses the focus: it is given back when the record is open
			const held = dc.activeElement ?? null;
			const refocus = function() {
				if( held !== null && held.isConnected !== false && typeof held.focus === 'function' )
					held.focus();
			};

			elements._lock( view, true );

			// What the server holds of the locale of this answer, and of the globals, after it
			const take = function( response, code, keys ) {

				elements._globalKeys.forEach( function( key ) { elements._globalValues[key] = response.element[key] ?? null } );
				elements._localeValues[code] = elements._localeValues[code] ?? {};
				elements._localeKeys.forEach( function( key ) { elements._localeValues[code][key] = response.element[key] ?? null } );

				// ...and what this tab knows of it moves for what this tab wrote and for nothing else
				elements._keep( row['.element'], response.element, code, keys ?? null );
			};

			// The element exists, with what it holds so far: its row is in the directory, and the record of a form that made it is the record of that row
			const made = function() {

				const element = row['.element'];
				const title = ( elements._localeValues[locale] ?? {} ).title;

				element.uri = uri;
				element.label = title !== undefined && title !== null && title !== '' ? String( title ) : '/'+ uri;
				element.values = {};

				row['.uri'] = uri;
				delete row['.copy'];

				// The cells are what the first answer holds, in the language it was written in
				elements._columns.forEach( function( key ) {
					row[key] = view.first.element[key] ?? null;
					element.values[key] = row[key];
				} );

				element.known = JSON.parse( JSON.stringify( { global : element.global, locales : element.locales } ) );

				elements._rows.push( row );
				elements._syncReferences();
				elements._directory.update( elements._rows, uri );
				elements._pull( uri );

				return row;
			};

			const failed = function( status, response, wrote, position ) {

				const error = Nino.admin.elements._errorText( status, response, '/_admin/elements/error/save' );

				elements._lock( view, false );

				// The first request may already have created the element before a later language failed: the record is the
				// record of that element, and a Save is a save of it. The languages that were not written stay with it as unsaved input, the
				// line names the one that was refused, and a field is marked only where it is a field of the language on screen
				if( wrote === true ) {

					const values = {};

					others.slice( position ).forEach( function( code ) { values[code] = JSON.parse( JSON.stringify( elements._localeValues[code] ?? {} ) ) } );
					owe( others.slice( position ), values );

					elements._copy = false;
					done( false, { made : true, row : made(), error : refused( others[position], status, response ) } );
					return;
				}

				// Another window changed fields this save sent: the question is the record's. What was typed stays
				if( creating === false && status === 409 && response !== null && typeof response === 'object' && response.code === 'elements_changed' && response.stored !== null && typeof response.stored === 'object' ) {
					view.stored = response.stored;
					elements._refuse( status, response );
					refocus();
					done( false, { conflict : true, error : error } );
					return;
				}

				elements._refuse( status, response );
				refocus();
				done( false, { error : error } );
			};

			// The languages that are still owed after a write: what the line says, and where the record keeps them
			const owe = function( codes, values ) {

				row['.owed'] = row['.owed'] ?? {};

				codes.forEach( function( code ) {
					row['.owed'][code] = values[code] ?? row['.owed'][code] ?? {};
					delete elements._localeValues[code];
				} );
			};

			const refused = function( code, status, response ) {
				return Nino.adminUi.format( Nino.content.getText('/_admin/elements/error/language'), Nino.adminUi.localeName( code ), Nino.admin.elements._errorText( status, response, '/_admin/elements/error/save' ) );
			};

			// What is owed is written one language after the other; the first that is refused ends it, and the others stay owed
			const payOwed = function( position, then ) {

				if( position >= owing.length )
					return then();

				const code = owing[position];
				const localeFields = {};

				Object.keys( row['.owed'][code] ).filter( function( key ) { return elements._mayUpdate( key ) } ).forEach( function( key ) { localeFields[key] = row['.owed'][code][key] } );

				elements._write( 'save', { type : type, uri : view.key, locale : code, isNew : false, fields : localeFields }, function( status, response ) {

					if( status !== 200 || response === null ) {
						elements._lock( view, false );
						elements._captureBaseline();
						refocus();
						done( false, { error : refused( code, status, response ), row : elements._find( view.key ) ?? row } );
						return;
					}

					take( response, code );
					delete row['.owed'][code];
					payOwed( position + 1, then );
				} );
			};

			const finish = function() {

				if( creating === false && owing.length > 0 && owing.some( function( code ) { return row['.owed'][code] !== undefined } ) === true ) {
					payOwed( 0, finish );
					return;
				}

				elements._copy = false;
				view.stored = null;

				// What was written in the language on screen is owed no more
				if( creating === false && row['.owed'] !== undefined ) {
					delete row['.owed'][locale];

					if( Object.keys( row['.owed'] ).length === 0 )
						delete row['.owed'];
				}

				const kept = creating === true ? made() : ( elements._find( view.key ) ?? row );

				elements._lock( view, false );

				if( creating === false ) {
					elements._captureBaseline();
					refocus();
					elements._syncReferences();
					elements._directory.update( elements._rows, view.key );
					elements._pull( view.key );
				}

				done( true, { row : kept } );
			};

			const saveOthers = function( position ) {

				if( position >= others.length ) {
					finish();
					return;
				}

				const code = others[position];
				const localeFields = {};

				Object.keys( elements._localeValues[code] ?? {} )
					.filter( function( key ) { return elements._mayUpdate( key ) } )
					.forEach( function( key ) { localeFields[key] = elements._localeValues[code][key] } );

				elements._write( 'save', { type : type, uri : uri, locale : code, isNew : false, fields : localeFields }, function( status, response ) {

					if( status !== 200 || response === null ) {
						failed( status, response, creating, position );
						return;
					}

					take( response, code );
					saveOthers( position + 1 );
				} );
			};

			const payload = { type : type, uri : uri, locale : locale, isNew : creating, fields : fields };

			// What each field to be written held when it was drawn: the server then refuses what another window changed
			// since. A new element and a copy have nothing the server held to compare with. The answer "Overwrite" gives to the
			// question of a conflict is what the server said it holds at that time, for the fields it named
			if( creating === false ) {
				payload.was = {};
				Object.keys( fields ).forEach( function( key ) {
					payload.was[key] = ctx.overwrite === true && view.stored !== null && Object.hasOwn( view.stored, key ) ? view.stored[key] : ( elements._stamp[key] ?? null );
				} );
			}

			// What the language on screen holds is written already: only what is owed is left
			if( creating === false && Object.keys( fields ).length === 0 ) {
				finish();
				return;
			}

			elements._write( 'save', payload, function( status, response ) {

				if( status !== 200 || response === null ) {
					failed( status, response, false, 0 );
					return;
				}

				// Written, whatever a later language does: what the panels that show elements hold is no longer what
				// the server has
				Nino.admin.touch( 'elements' );

				view.first = response;

				if( creating === true ) {
					// A numbered type only knows its uri now. Every element the kernel returns carries the '.uri' it was
					// actually written under, so take it from there rather than assuming
					const assigned = String( response.element['.uri'] ?? '' ).split('/').pop();
					if( assigned !== '' )
						uri = assigned;
					elements._currentUri = uri;

					// This insert consumed a number, so the next form's promise has to move with it (the backend
					// reports the new one - the padding is the kernel's to decide, not this file's)
					if( response.nextUri )
						elements._numbered[type] = response.nextUri;
				}

				take( response, locale, Object.keys( fields ) );

				// The stamp moves for the fields this save sent, to what the server holds of them after this save. Not for the others:
				// take() has just refreshed _globalValues for every key, and a field that was not sent still shows what it
				// was drawn from - if another window changed it meanwhile, the stamp stays what the control was drawn from,
				// so that the next edit of it is compared with that and not written over without a word
				Object.keys( fields ).forEach( function( key ) { elements._stamp[key] = elements._stampOf( response.element[key] ) } );

				// A number field that was sent empty comes back with the model's default where it has one, so its control
				// shows what the server holds before the baseline is taken
				Object.keys( fields ).forEach( function( key ) {

					const definition = elements._currentModel[key];

					if( fields[key] !== null || definition === undefined || ( definition.type !== 'integer' && definition.type !== 'double' ) || elements._fields[key] === undefined )
						return;

					elements._fields[key].controls[0].value = String( response.element[key] ?? '' );
				} );

				saveOthers( 0 );
			} );
		},

		/**
		 *	Upload a new image for one "image" field, at once - the server commits it straight to the element record and
		 *	deletes the previous file, so there's nothing left to do here beyond reflecting the result. A file the server
		 *	cannot take is refused here, with the reason, at the field; the picture that was there stays. Another tab or
		 *	person changed the picture of the field since it was read: that is the question of a conflict - "Overwrite" sends
		 *	the file once more over what the server holds, "Reload" shows the element as it is stored
		 *
		 *	@param		{string}	key							Field key
		 *	@param		{File}		file						Chosen file
		 *	@param		{Object}	view						The parts of the field: { state, file, preview, remove, warning }
		 *
		 *	@return		void
		 */
		_uploadImage : function( key, file, view ) {

			view.file.clearError();
			view.warning.hidden = true;
			view.file.button.disabled = true;

			// The record the file belongs to is taken now: the check below waits for the picture to decode, and the
			// person may step to another element or language meanwhile
			const target = {
				type 		: Nino.admin.elements._currentType,
				uri 		: Nino.admin.elements._currentUri,
				locale 	: Nino.admin.elements._locale,
				key 		: key,
			};

			// The file that goes out: the original, or the copy fitImage() gave. A retry after a conflict sends the same one
			let sent = file;

			// What the field held when the record was opened or last changed it, where the answer of the list said: the server
			// compares it with what the field holds under the lock of the type file
			const send = function() {

				const payload = Object.assign( {}, target );
				const stamp = Nino.admin.elements._imageStampOf( key, target.locale, target.uri );
				if( stamp !== undefined )
					payload.stamp = stamp;

				Nino.admin.elements._write( 'uploadimage', payload, function( status, response ) {

					view.file.button.disabled = false;
					view.file.clear();

					if( status !== 200 || response === null ) {

						if( Nino.admin.elements._conflict( target, status, response, view.file.button, send ) === true )
							return;

						view.file.error( Nino.admin.elements._errorText( status, response, '/_admin/elements/error/save' ) );
						return;
					}

					Nino.admin.touch( 'elements' );

					Nino.admin.elements._takeImage( target, response.filename, response.stamp );

					view.state.value = response.filename;
					view.preview.src = response.url;
					view.preview.hidden = false;
					view.remove.hidden = false;

					// Saved either way, and the toast says it - but a picture below the target size was scaled up, which stays said at
					// the field: its size is all the sentence there names
					if( response.belowTarget === true && response.source ) {
						view.warning.textContent = Nino.adminUi.format( Nino.content.getText('/_admin/elements/msg/image-below-target'), response.source.width+ ' × '+ response.source.height+ ' px' );
						view.warning.hidden = false;
					}

					Nino.adminUi.say( Nino.content.getText('/_admin/elements/msg/image-added') );
				}, { file : sent } );
			};

			// The size of the place is the field's, read from the model of the type the record is of
			const shape = ( Nino.admin.elements._currentModel ?? {} )[key] ?? {};
			const want = shape.width > 0 && shape.height > 0 ? { width : shape.width, height : shape.height } : null;

			Nino.adminUi.fitImage( file, want, function( fitted, rejection ) {

				if( rejection !== null ) {
					view.file.button.disabled = false;
					view.file.clear();
					// A HEIC is refused with a sentence of its own, which is no server code: said as it stands
					view.file.error( rejection.code === 'image_heic' ? rejection.error : Nino.adminUi.api.errorText( 400, rejection ) );
					return;
				}

				sent = fitted;
				send();
			} );
		},

		/**
		 *	The question an image action that was refused for a conflict asks, on the record that is open: another tab or
		 *	person changed the picture of the field since the element was read. Overwrite takes the stamp the server said it
		 *	holds and does the action once more; Reload reads the element - what is typed and not saved is asked about by
		 *	the record - and draws it; Cancel leaves everything as it is
		 *
		 *	@param		{Object}		target					The record the request was for: { type, uri, locale, key }
		 *	@param		{number}		status					The status of the answer
		 *	@param		{Object}		response				The answer
		 *	@param		{Element}		opener					What the focus goes back to
		 *	@param		{Function}	retry						Does the action once more
		 *
		 *	@return		{boolean}										Whether it was a conflict, and the question is asked
		 */
		_conflict : function( target, status, response, opener, retry ) {

			const elements = Nino.admin.elements;

			if( status !== 409 || response === null || typeof response !== 'object' || response.code !== 'elements_image_changed' || response.stored === null || typeof response.stored !== 'object' )
				return false;

			Nino.adminUi.conflict( {
				message : Nino.admin.elements._errorText( status, response, '/_admin/elements/error/save' ),
				nested : elements._record !== null && elements._record.isOpen() === true,
				opener : opener,
				onOverwrite : function() {
					elements._takeStored( target, status, response );
					retry();
				},
				onReload : function() {
					elements._reloadRow( target.uri, function( fresh ) {
						if( fresh !== null && elements._record.key() === target.uri )
							elements._redraw( true );
					} );
				},
			} );

			return true;
		},

		/**
		 *	The stamp of the picture one image field holds in a language, as the server last said it
		 *
		 *	@param		{string}	key							Field key
		 *	@param		{string}	locale					The language of the form
		 *	@param		{string}	[uri]						The element the stamp is of, by its row; the element on screen where left out
		 *
		 *	@return		{string|undefined}				Undefined where the server said none
		 */
		_imageStampOf : function( key, locale, uri ) {

			const row = uri === undefined ? null : Nino.admin.elements._find( uri );
			const stamps = row !== null ? row['.element'].images : ( Nino.admin.elements._imageStamps || {} );
			const where = Nino.admin.elements._localeKeys.indexOf( key ) !== -1 ? ( stamps.locales || {} )[locale] : stamps.global;

			return where === undefined || where === null ? undefined : where[key];
		},

		/**
		 *	What an upload or a removal made of a picture, for the element it was for: the name the server holds and the
		 *	stamp it answered, in the row of the element - which is what the record on screen reads, where it is the record
		 *	of that element. The row in the directory is drawn once more
		 *
		 *	@param		{Object}	target					The record the request was for: { type, uri, locale, key }
		 *	@param		{string}	filename				The name the field holds after the request, '' for none
		 *	@param		{string}	stamp						The stamp the server answered, undefined where it sent none
		 *
		 *	@return		void
		 */
		_takeImage : function( target, filename, stamp ) {

			const elements = Nino.admin.elements;
			const row = elements._find( target.uri );

			if( target.type !== elements._currentType || row === null )
				return;

			const element = row['.element'];

			if( elements._localeKeys.indexOf( target.key ) !== -1 ) {
				element.locales[target.locale] = element.locales[target.locale] ?? {};
				element.locales[target.locale][target.key] = filename;
			}
			else
				element.global[target.key] = filename;

			if( element.known !== undefined ) {
				if( elements._localeKeys.indexOf( target.key ) !== -1 ) {
					element.known.locales[target.locale] = element.known.locales[target.locale] ?? {};
					element.known.locales[target.locale][target.key] = filename;
				}
				else
					element.known.global[target.key] = filename;
			}

			elements._setImageStamp( target, stamp );
			elements._directory.update( elements._rows, target.uri );
			elements._pull( target.uri );
		},

		/**
		 *	The picture of a field was changed by another tab or person since the element was read: what the server holds is
		 *	the stamp the next upload or removal is compared with, so doing it once more is the person's decision
		 *
		 *	@param		{Object}	target					The record the request was for: { type, uri, locale, key }
		 *	@param		{number}	status					The status of the answer
		 *	@param		{Object}	response				The answer
		 *
		 *	@return		void
		 */
		_takeStored : function( target, status, response ) {

			const elements = Nino.admin.elements;

			if( status !== 409 || response === null || typeof response !== 'object' || response.code !== 'elements_image_changed' || response.stored === null || typeof response.stored !== 'object' )
				return;

			if( target.type === elements._currentType && elements._find( target.uri ) !== null )
				elements._setImageStamp( target, response.stored[target.key] );
		},

		/**
		 *	Remember the stamp of one picture of an element
		 *
		 *	@param		{Object}	target					The record: { uri, locale, key }
		 *	@param		{string}	stamp						The stamp; undefined to forget it
		 *
		 *	@return		void
		 */
		_setImageStamp : function( target, stamp ) {

			const elements = Nino.admin.elements;
			const images = elements._find( target.uri )['.element'].images;

			if( elements._localeKeys.indexOf( target.key ) !== -1 ) {
				images.locales[target.locale] = images.locales[target.locale] || {};
				images.locales[target.locale][target.key] = stamp;
			}
			else
				images.global[target.key] = stamp;
		},

		/**
		 *	Take the image out of one field of the saved element, after asking - the question names the field and what
		 *	follows. The server writes the field empty and deletes the file, at once like an upload; a cancelled
		 *	question sends nothing. A picture that another tab or person changed since the element was read is the question of a
		 *	conflict, as for an upload
		 *
		 *	@param		{string}		key						The image field
		 *	@param		{string}		name					Its label, for the question
		 *	@param		{Object}		view					The parts of the field: { state, file, preview, remove, warning }
		 *
		 *	@return		void
		 */
		_removeImage : function( key, name, view ) {

			Nino.adminUi.confirm( 'destructive', {
				title			: Nino.content.getText('/_admin/elements/confirm/image-remove-title'),
				message		: Nino.adminUi.format( Nino.content.getText('/_admin/elements/confirm/image-remove'), name ),
				yes				: Nino.content.getText('/_admin/elements/confirm/image-remove-title'),
				no				: Nino.content.getText('/_admin/common/label/cancel'),
				nested		: true,
				opener		: view.remove,
				onChoose	: function( ok ) {

					if( ok === false )
						return;

					view.remove.disabled = true;
					view.file.clearError();

					// The record is taken now, as for an upload: the person may step to another element or language
					// while the request is on its way
					const target = {
						type 		: Nino.admin.elements._currentType,
						uri 		: Nino.admin.elements._currentUri,
						locale 	: Nino.admin.elements._locale,
						key 		: key,
					};

					const send = function() {

						const payload = Object.assign( {}, target );
						const stamp = Nino.admin.elements._imageStampOf( key, target.locale, target.uri );
						if( stamp !== undefined )
							payload.stamp = stamp;

						Nino.admin.elements._write( 'removeimage', payload, function( status, response ) {

							view.remove.disabled = false;

							if( status !== 200 || response === null ) {

								if( Nino.admin.elements._conflict( target, status, response, view.remove, send ) === true )
									return;

								view.file.error( Nino.admin.elements._errorText( status, response, '/_admin/elements/error/image-remove' ) );
								return;
							}

							Nino.admin.touch( 'elements' );

							Nino.admin.elements._takeImage( target, '', '' );

							view.state.value = '';
							view.preview.hidden = true;
							view.remove.hidden = true;
							view.warning.hidden = true;
							view.file.button.focus();
							Nino.adminUi.say( Nino.content.getText('/_admin/elements/msg/image-removed') );
						} );
					};

					send();
				},
			} );
		},

		/**
		 *	Read the element once more for the answer "Reload" of a conflict: what the server holds is what the record and the
		 *	directory show, and what this tab typed is dropped
		 *
		 *	@param		{string}		key
		 *	@param		{Function}	done					done( row ) with the row of the element as it is stored, null where it could not be read or is gone
		 *
		 *	@return		void
		 */
		_reload : function( key, done ) {

			Nino.admin.elements._reloadRow( key, function( row, status, response ) {

				if( row === null && Nino.admin.elements._ctx !== null && Nino.admin.elements._ctx.status !== null )
					Nino.admin.elements._ctx.status.fail( Nino.admin.elements._errorText( status, response, '/_admin/elements/error/load' ) );

				done( row );
			} );
		},

		/**
		 *	Put what the server holds of an element - its values, its pictures' stamps, its buckets - into its row, which
		 *	takes the place of the one in the directory: the work of this tab is dropped. An element the server does not
		 *	have any more leaves the directory
		 *
		 *	@param		{string}		uri
		 *	@param		{Function}	then					then( row, status, response ): the row as it is stored, null where it could not be read
		 *
		 *	@return		void
		 */
		_reloadRow : function( uri, then ) {

			const elements = Nino.admin.elements;
			const type = elements._currentType;

			elements._apiCall( 'get', { type : type, uri : uri }, function( status, response ) {

				if( type !== elements._currentType )
					return;

				const old = elements._find( uri );

				if( status !== 200 || response === null || old === null ) {

					if( status === 404 && old !== null ) {
						elements._rows = elements._rows.filter( function( row ) { return row !== old } );
						elements._syncReferences();
						elements._directory.setRows( elements._rows, { keep : true } );
					}

					return then( null, status, response );
				}

				const element = elements._shape( Object.assign( {}, old['.element'], { global : response.global, locales : response.locales, raw : response.raw, images : response.images } ) );
				const row = Object.assign( {}, old, { '.element' : element, '.stamped' : true, '.rawLoaded' : true } );

				delete row['.owed'];
				element.known = JSON.parse( JSON.stringify( { global : element.global, locales : element.locales } ) );

				elements._rows = elements._rows.map( function( one ) { return one === old ? row : one } );
				elements._directory.update( elements._rows, uri );
				elements._pull( uri );

				then( row, status, response );
			} );
		},

		/**
		 *	Draw the record on screen once more, from what the rows hold: an element among the rows the record steps through
		 *	is shown by the record itself - its name is in its head -, a form that makes an element, and one that a search
		 *	hides, has no place to be stepped to and draws its fields where they stand. What the record asks about unsaved
		 *	input is asked by the record
		 *
		 *	@param		{boolean}		[drop]				What was typed is dropped, and nothing is asked: the answer "Reload" of a conflict
		 *
		 *	@return		void
		 */
		_redraw : function( drop ) {

			const elements = Nino.admin.elements;
			const key = elements._record.key();

			if( elements._ctx === null || elements._view === null )
				return;

			// The record draws the entry anew itself; "Reload" of a conflict has said that what this tab typed is dropped, so it asks nothing
			if( key !== null && elements._directory.rows().some( function( row ) { return row['.uri'] === key } ) === true ) {
				elements._record.redraw( { body : true, ask : drop !== true } );
				return;
			}

			elements._view.draw();

			if( drop === true )
				elements._ctx.touch( false );

			Nino.admin.dirty.snapshot( 'elements' );
		},


		/**
		 *	The destructive action of the record: ask, then delete the element it shows
		 *
		 *	@param		{Object}		row
		 *	@param		{Element}		opener				The button the question gives the focus back to
		 *	@param		{Function}	done					done( true ) where it went, done( false, { error } ) where it failed, done( null ) where the answer was no
		 *
		 *	@return		void
		 */
		_remove : function( row, opener, done ) {
			Nino.admin.elements._ask( row, opener, true, done );
		},

		/**
		 *	The button of a row that deletes the element: ask, delete, and say so
		 *
		 *	@param		{Object}		row
		 *	@param		{Element}		opener
		 *
		 *	@return		void
		 */
		_removeRow : function( row, opener ) {

			const elements = Nino.admin.elements;
			const rows = elements._directory.rows();
			const at = rows.indexOf( row );
			const around = at === -1 ? undefined : ( rows[at + 1] ?? rows[at - 1] );

			elements._ask( row, opener, false, function( went, result ) {

				if( went === null )
					return;

				if( went !== true )
					return elements._directory.notice( ( result ?? {} ).error ?? '' );

				Nino.adminUi.say( Nino.content.getText('/_admin/elements/msg/deleted') );

				if( around === undefined || elements._directory.focusRow( around['.uri'] ) === false )
					elements._directory.focusSearch();
			} );
		},

		/**
		 *	Delete the elements that are chosen in the list: one question that says how many and names the first ten, then the
		 *	delete of the server for each, one after the other - never _delete(), whose conflict question would stand once for each
		 *	element. An element the server will not delete (no right, or changed since the list was read) stays chosen and the run
		 *	goes on; anything else (no network, a session that ended, an answer that is none) ends it and the rest stays chosen. The
		 *	list is drawn once, at the end, from what the server said it deleted, and the one sentence over it says how many that were.
		 *	An element that is already gone is answered with 200 by the server, so it counts as deleted
		 *
		 *	@param		{Array}				keys					The uris of the chosen rows, in the order of the rows
		 *	@param		{Element}			[opener]			The button of the bar, which the question gives the focus back to
		 *
		 *	@return		void
		 */
		_removeMany : function( keys, opener ) {

			const elements = Nino.admin.elements;

			if( elements._removing === true )
				return;

			const rows = elements._rows.filter( function( row ) { return keys.indexOf( row['.uri'] ) !== -1 } );

			if( rows.length === 0 )
				return;

			// "n elements" has no sentence for one: the question of the row is the one
			if( rows.length === 1 ) {
				// The sentence of an earlier run is not about this one
				elements._directory.notice('');
				return elements._removeRow( rows[0], opener );
			}

			const type = elements._currentType;
			const directory = elements._directory;
			const total = rows.length;
			const names = rows.slice( 0, elements.NAMES_LISTED ).map( function( row ) { return elements._currentTypeTitle+ ' /'+ row['.uri'] } );

			if( total > elements.NAMES_LISTED )
				names.push( Nino.adminUi.format( Nino.content.getText('/_admin/elements/confirm/delete-many-more'), total - elements.NAMES_LISTED ) );

			Nino.adminUi.confirm( 'destructive', {
				title			: Nino.content.getText('/_admin/elements/confirm/delete-many-title'),
				message		: Nino.adminUi.format( Nino.content.getText('/_admin/elements/confirm/delete-many'), total ),
				details		: names,
				yes				: Nino.content.getText('/_admin/elements/confirm/delete-many-title'),
				no				: Nino.content.getText('/_admin/common/label/cancel'),
				opener		: opener,
				onChoose	: function( ok ) {

					if( ok === false )
						return;

					const before = directory.rows().map( function( row ) { return row['.uri'] } );
					const gone = [];
					let why = null;
					let changed = false;

					// The buttons of the bar stand still while the run is on its way: a second press would start a second run over the same elements
					const bar = opener !== undefined && opener !== null && opener.parentNode !== null && opener.parentNode !== undefined ? Array.from( opener.parentNode.querySelectorAll('button') ) : [];
					elements._removing = true;
					bar.forEach( function( button ) { button.disabled = true } );

					const finish = function() {

						elements._removing = false;
						bar.forEach( function( button ) { button.disabled = false } );

						if( gone.length > 0 )
							Nino.admin.touch('elements');

						const every = gone.length === total;
						const sentence = every === true
							? Nino.adminUi.format( Nino.content.getText('/_admin/elements/msg/deleted-many'), total )
							: Nino.adminUi.format( Nino.content.getText('/_admin/elements/msg/deleted-some'), gone.length, total, why );

						// Another type or another screen is on show: its list is not this one's to draw
						if( elements._directory !== directory || elements._currentType !== type )
							return Nino.adminUi.say( sentence );

						const show = function() {

							// Another type or screen may have come while the list was read
							if( elements._directory !== directory || elements._currentType !== type )
								return Nino.adminUi.say( sentence );

							elements._rows = elements._rows.filter( function( row ) { return gone.indexOf( row['.uri'] ) === -1 } );
							elements._syncReferences();
							// What is left of the choice stays chosen: setRows() keeps the keys the new rows still hold
							directory.setRows( elements._rows, { keep : true } );

							// The row after the first that went, else the last that is left, else the search
							const left = before.filter( function( key ) { return gone.indexOf( key ) === -1 } );
							const at = before.findIndex( function( key ) { return gone.indexOf( key ) !== -1 } );
							const near = left[ Math.min( at, left.length - 1 ) ];

							if( near === undefined || directory.focusRow( near ) === false )
								directory.focusSearch();

							if( every === true ) {
								directory.notice('');
								Nino.adminUi.say( sentence );
							} else
								directory.notice( sentence );
						};

						// An element that changed in another window is not what the list shows, and its stamp is the old one: the list is read once, so that the next run sends what the server holds
						if( changed === true )
							elements._loadRows( true, show, show );
						else
							show();
					};

					const next = function( at ) {

						if( at >= total )
							return finish();

						const element = rows[at]['.element'];

						elements._write( 'delete', { type : type, uri : rows[at]['.uri'], was : { global : element.global, locales : element.locales } }, function( status, response ) {

							if( status === 200 && response !== null ) {
								gone.push( rows[at]['.uri'] );
								return next( at + 1 );
							}

							// The first sentence is the one that says why the rest is left
							if( why === null )
								why = elements._errorText( status, response, '/_admin/elements/error/delete' );

							// What the server will not delete as things are goes on to the next; anything else is not about this element - a 403 of the session's token among it
							const code = response !== null && typeof response === 'object' ? response.code : undefined;

							if( ( status === 403 && code === 'elements_delete_not_allowed' ) || ( status === 409 && code === 'elements_delete_changed' ) ) {
								changed = changed || status === 409;
								return next( at + 1 );
							}

							finish();
						} );
					};

					next( 0 );
				},
			} );
		},

		/**
		 *	Delete an element, after confirmation: the question names the element and what goes with it
		 *
		 *	@param		{Object}		row
		 *	@param		{Element}		opener				What the focus goes back to
		 *	@param		{boolean}		nested				The question stands on the record that is open
		 *	@param		{Function}	done					done( true ) where it went, done( false, { error } ) where it failed, done( null ) where the answer was no
		 *
		 *	@return		void
		 */
		_ask : function( row, opener, nested, done ) {

			Nino.adminUi.confirm( 'destructive', {
				title			: Nino.content.getText('/_admin/elements/confirm/delete-title'),
				message		: Nino.adminUi.format( Nino.content.getText('/_admin/elements/confirm/delete'), Nino.admin.elements._currentTypeTitle+ ' /'+ row['.uri'] ),
				yes				: Nino.content.getText('/_admin/elements/confirm/delete-title'),
				no				: Nino.content.getText('/_admin/common/label/cancel'),
				nested		: nested,
				opener		: opener,
				onChoose	: function( ok ) {

					if( ok === false )
						return done( null );

					Nino.admin.elements._delete( row, opener, nested, done, null );
				},
			} );
		},

		/**
		 *	Delete the element of a row. The request carries what the server held of it when it was read - so that the server
		 *	refuses to delete what another tab or person changed since -, and a refusal is the question of a conflict:
		 *	"Overwrite" deletes what the server held when it refused, "Reload" reads the element and shows it
		 *
		 *	@param		{Object}		row
		 *	@param		{Element}		opener
		 *	@param		{boolean}		nested
		 *	@param		{Function}	done					As of _ask()
		 *	@param		{Object|null}	was					What the server said it holds, after a refusal; null for what the element was read as
		 *
		 *	@return		void
		 */
		_delete : function( row, opener, nested, done, was ) {

			const elements = Nino.admin.elements;
			const element = row['.element'];
			const type = elements._currentType;

			elements._write( 'delete', { type : type, uri : row['.uri'], was : was ?? ( nested === true ? elements._known( element ) : { global : element.global, locales : element.locales } ) }, function( status, response ) {

				if( status !== 200 ) {

					const error = Nino.admin.elements._errorText( status, response, '/_admin/elements/error/delete' );

					// Another window changed the element: what the person decides is the question's to ask
					if( status === 409 && response !== null && typeof response === 'object' && response.code === 'elements_delete_changed' && response.stored !== null && typeof response.stored === 'object' ) {

						Nino.adminUi.conflict( {
							message : error,
							nested : nested,
							opener : opener,
							onOverwrite : function() { elements._delete( row, opener, nested, done, response.stored ) },
							onReload : function() {
								elements._reloadRow( row['.uri'], function( fresh ) {
									done( null );

									if( fresh !== null && elements._record.key() === row['.uri'] )
										elements._redraw( true );
								} );
							},
							onCancel : function() { done( null ) },
						} );

						return;
					}

					return done( false, { error : error } );
				}

				Nino.admin.touch( 'elements' );

				elements._rows = elements._rows.filter( function( one ) { return one['.uri'] !== row['.uri'] } );
				elements._syncReferences();
				elements._directory.setRows( elements._rows, { keep : true } );

				done( true );
			} );
		},

		/**
		 *	Open the form of a new element that is the copy of an element: every field keeps what it holds, the uri does not.
		 *	Nothing is written and nothing is copied on the server - the form of a new element takes the values of the
		 *	element as the rows hold it, and the person names the copy and creates it like any other insert. A record that is
		 *	open on the element asks about its unsaved input first: saved, the copy carries it; thrown away, the copy is
		 *	of the element as it is stored
		 *
		 *	@param		{string}				uri
		 *	@param		{Element|null}	opener
		 *
		 *	@return		void
		 */
		_copyOf : function( uri, opener ) {

			const elements = Nino.admin.elements;

			++elements._turn;
			elements._copying = uri;
			elements._copyNow = elements._record.isOpen() === false;

			elements._record.create( opener === null || opener === undefined ? {} : { opener : opener } );

			elements._copyNow = false;
		},

		/**
		 *	The row of the element that is being made: a blank one, or the copy an action asked for
		 *
		 *	@return		{Object}
		 */
		_blank : function() {

			const elements = Nino.admin.elements;
			const copying = elements._copying;

			elements._copying = null;

			const from = copying !== null && ( elements._copyNow === true || elements._record.key() === copying ) ? elements._find( copying ) : null;

			return elements._blankRow( from );
		},

		/**
		 *	A row for an element that does not exist yet: nothing in it, or what another element holds in every language.
		 *
		 *	Two things deliberately do not come along:
		 *
		 *	Image fields. An image value is a filename, and deleting an element
		 *	deletes the files its image fields name (see the panel's
		 *	imageFilenames()). A copy carrying the filename would share
		 *	one file with its original, and deleting either would take the
		 *	picture off the other. A new element cannot upload one yet anyway -
		 *	the field says so and waits for the first save.
		 *
		 *	The raw drawer. What is in there sits in buckets this type's model
		 *	does not describe; it is shown, never written, and inventing a
		 *	second element that claims it would be a guess.
		 *
		 *	@param		{Object|null}		from					The row of the element to copy
		 *
		 *	@return		{Object}
		 */
		_blankRow : function( from ) {

			const elements = Nino.admin.elements;
			const model = elements._currentModel || {};
			const element = { uri : '', label : '', values : {}, from : {}, global : {}, locales : {}, raw : {}, images : { global : {}, locales : {} } };

			if( from !== null ) {

				const source = JSON.parse( JSON.stringify( { global : from['.element'].global, locales : from['.element'].locales } ) );
				const imageKeys = Object.keys( model ).filter( function( key ) { return ( model[key] || {} ).type === 'image' } );
				const strip = function( values ) {
					imageKeys.forEach( function( key ) { if( values[key] !== undefined ) values[key] = '' } );
				};

				strip( source.global );
				Object.keys( source.locales ).forEach( function( code ) { strip( source.locales[code] ) } );

				element.global = source.global;
				element.locales = source.locales;
			}

			const row = elements._row( element );

			if( from !== null )
				row['.copy'] = true;

			return row;
		},
	};

	// The language moves for this panel whoever moved it (see Nino.admin.workLocale)
	Nino.admin.workLocale.follow( 'elements', Nino.admin.elements._followLocale );


} )(window, document, document.documentElement, document.body);
