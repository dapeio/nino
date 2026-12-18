/**
 *	Nino										A compact filesystembased php framework
 *	Modules									Optional modules
 *	Nino										Framework
 *	admin.js    						Admin "Dashboard" panel - the landing tab: a handful
 *													of read-only numbers already available from the other
 *													panels (see Admin/Admin.php beside it), pulled
 *													into one overview. Doesn't write anything, and what
 *													it lists - what is to do, the stock - are just #hash
 *													links into the panel they summarize -
 *													Nino.admin.onReady()'s own hashchange listener does the
 *													actual tab switch, nothing dashboard-specific needed there.
 *													Operations holds the state of the website, what is to
 *													do, the activity and the stock, one card each.
 *													Above them stand the areas a feature has registered
 *													(see head): the kernel draws none of its own. The panel has
 *													views, shown as tabs in the head of the pane where there is
 *													more than one: Operations is the kernel's (what the panel
 *													showed before it had views), a feature may register one
 *													before it (see views).
 *
 *	@package								Dape/Nino
 *	@author									David Perchermeier <mail@dape.io>
 *	@link										https://github.com/dapeio/nino
 */

( function(wn,dc,dE,bd) {

	wn.Nino.admin = wn.Nino.admin || {};

	// The view of the Dashboard a person chose last, held for the session in the memory of the page and in the sessionStorage of the
	// browser (a session, not the account: another browser opens the first view). The pattern of the views of a directory in Nino.admin.js
	let VIEW_CHOSEN = '';
	const VIEW_KEY = 'nino-admin-dashboard-view';

	// The name of the view the kernel brings (\Nino\Modules\Dashboard\Admin::OPERATIONS)
	const OPERATIONS = 'betrieb';

	Nino.admin.dashboard = {

		// The last answer of the server, the views of it and the name of the one on show; the strip of tabs and the areas of the head drawn from it
		_data : null,
		_views : [],
		_view : '',
		_strip : null,
		_areas : [],
		// Whether the strip stands in the list itself: where there is no head of the pane to put it in
		_stripInList : false,

		/**
		 *	Load the summary and render it. Same "always re-fetch" shape as
		 *	the Log panel's admin.js - there's no drill-down state to preserve,
		 *	and re-fetching on every tab switch keeps the numbers current
		 *
		 *	@return		void
		 */
		init : function() {

			if( dc.getElementById('dashboard-list') === null )
				return;

			Nino.admin.dashboard._apiCall( 'summary', {}, function( status, response ) {
				if( status !== 200 || response === null )
					return Nino.admin.dashboard._showError( status, response );

				Nino.admin.dashboard._render( response );
			} );
		},

		/**
		 *	Re-fetch and re-show when the tab is switched to. The address is written at once, so that
		 *	opening the Dashboard is a step of the history: the view it names, else the one
		 *	last chosen, else none (the first); the answer of the server then writes the true one
		 *
		 *	@return		void
		 */
		showCurrent : function() {

			const dash = Nino.admin.dashboard;
			const name = dash._wanted( dash._data === null ? null : dash._views.map( function( view ) { return view.name } ) );

			Nino.admin.router.set( 'dashboard', name === '' ? [] : [ name ] );
			dash.init();
		},

		/**
		 *	The view the address names, else the one last chosen: what a person wants to see before the
		 *	views are known (names null), or of the views there are
		 *
		 *	@param		{string[]|null}		names					The names of the views, null where they are not known yet
		 *
		 *	@return		{string}											'' for none: the first view
		 */
		_wanted : function( names ) {

			const current = Nino.admin.router.current();
			const address = current.panel === 'dashboard' && current.parts.length > 0 ? String( current.parts[0] ) : '';

			return [ address, Nino.admin.dashboard._chosen() ].find( function( name ) {
				return name !== '' && ( names === null || names.indexOf( name ) !== -1 );
			} ) ?? '';
		},

		/**
		 *	The view last chosen in this session, '' for none
		 *
		 *	@return		{string}
		 */
		_chosen : function() {

			if( VIEW_CHOSEN !== '' )
				return VIEW_CHOSEN;

			try {
				return String( wn.sessionStorage.getItem( VIEW_KEY ) ?? '' );
			} catch( error ) {
				return '';
			}
		},

		/**
		 *	@param		{string}		name
		 *
		 *	@return		void
		 */
		_choose : function( name ) {

			VIEW_CHOSEN = name;

			try {
				wn.sessionStorage.setItem( VIEW_KEY, name );
			} catch( error ) {}
		},

		/**
		 *	Call a dashboard/* admin action
		 *
		 *	@param		{string}		endpoint			Action name (eg. "summary", becomes "dashboard/summary")
		 *	@param		{Object}		payload				Request payload, sent json-encoded as "data"
		 *	@param		{Function}	callback			Called with ( status, body )
		 *
		 *	@return		void
		 */
		_apiCall : function( endpoint, payload, callback ) {
			Nino.adminUi.api.call( 'dashboard/'+ endpoint, payload, callback );
		},

		/**
		 *	Show a failed request's status/error
		 *
		 *	@param		{number}		status
		 *	@param		{*}					response
		 *
		 *	@return		void
		 */
		_showError : function( status, response ) {
			Nino.admin.dashboard._unstrip();
			Nino.admin.dashboard._data = null;
			Nino.adminUi.showError( dc.getElementById('dashboard-list'), status, response, '/_admin/dashboard/error/load' );
		},

		/**
		 *	Render the panel from the answer: the areas of the features (over every view), the strip of
		 *	tabs where there is more than one view, and the view on show
		 *
		 *	@param		{Object}	data					{ head?, views?, viewData?, notices?, elements?, tiles, recentActivity? } - an answer with no views has the one, Operations
		 *
		 *	@return		void
		 */
		_render : function( data ) {

			const dash = Nino.admin.dashboard;

			dash._data = data;
			dash._views = dash._viewsOf( data );
			dash._areas = dash.head.render( data.head );

			const names = dash._views.map( function( view ) { return view.name } );

			dash._view = names.length === 0 ? '' : ( dash._wanted( names ) || names[0] );

			dash._unstrip();

			if( dash._views.length > 1 ) {
				dash._strip = Nino.adminUi.tabs( dash._views.map( function( view ) { return { key : view.name, label : view.label } } ), {
					id : 'dashboard-tabbutton',
					label : Nino.content.getText('/_admin/nav/dashboard'),
					active : dash._view,
					onSelect : function( name ) { dash._select( name ) },
				} );

				// In the head of the pane, beside the name; where the script is drawn somewhere else, as the first row of the list
				const head = Nino.adminUi.panelHead( dc.getElementById('dashboard-list') );

				dash._stripInList = head === null;

				if( head !== null )
					head.tabs( dash._strip.el );
			}

			// The address is the view's: #dashboard/dashboard/<name> where there is more than one, #dashboard where there is one
			Nino.admin.router.set( 'dashboard', dash._views.length > 1 ? [ dash._view ] : [] );

			dash._content();
		},

		/**
		 *	The views of an answer, in the order of its list: the ones that are { name, label } with a lower-case slug for the name
		 *	and a text for the label, the first of a name. An answer with no list has Operations alone
		 *
		 *	@param		{Object}		data
		 *
		 *	@return		{Object[]}									[ { name, label } ], the label as a word of the interface
		 */
		_viewsOf : function( data ) {

			if( Array.isArray( data.views ) === false )
				return [ { name : OPERATIONS, label : Nino.adminUi.text( '/_admin/dashboard/view/operations' ) } ];

			const views = [];

			data.views.forEach( function( view ) {

				if( view === null || typeof view !== 'object' || typeof view.name !== 'string' || /^[a-z][a-z0-9-]*$/.test( view.name ) === false
					|| typeof view.label !== 'string' || view.label === '' || views.some( function( kept ) { return kept.name === view.name } ) === true )
					return;

				views.push( { name : view.name, label : Nino.adminUi.text( view.label ) } );
			} );

			return views;
		},

		/**
		 *	The strip of tabs goes: a screen with one view has none, and one that failed to load none to choose from
		 *
		 *	@return		void
		 */
		_unstrip : function() {

			if( Nino.admin.dashboard._strip !== null )
				Nino.admin.dashboard._strip.el.remove();

			Nino.admin.dashboard._strip = null;
			Nino.admin.dashboard._stripInList = false;
		},

		/**
		 *	A tab was chosen: the view is drawn from the answer that is there - nothing is asked of the server - and the address and the
		 *	memory of the session are written
		 *
		 *	@param		{string}		name
		 *
		 *	@return		void
		 */
		_select : function( name ) {

			const dash = Nino.admin.dashboard;

			if( name === dash._view )
				return;

			dash._view = name;
			dash._choose( name );
			Nino.admin.router.go( 'dashboard', [ name ] );
			dash._content();
		},

		/**
		 *	The list: the areas of the head, which stand over every view, and the view on show. A strip that is not in the head of the pane
		 *	is the first row of it
		 *
		 *	@return		void
		 */
		_content : function() {

			const dash = Nino.admin.dashboard;
			const wrap = dc.getElementById('dashboard-list');

			if( wrap === null )
				return;

			wrap.innerHTML = '';

			if( dash._strip !== null && dash._stripInList === true )
				wrap.appendChild( dash._strip.el );

			dash._areas.forEach( function( area ) {
				wrap.appendChild( area );
			} );

			if( dash._view === OPERATIONS ) {
				dash._operations( wrap, dash._data );
				return;
			}

			const view = dash._view === '' ? null : dash.views.render( dash._view, ( dash._data.viewData ?? {} )[ dash._view ] );

			wrap.appendChild( view !== null ? view : Nino.adminUi.emptyState( Nino.content.getText('/_admin/dashboard/empty/view') ) );
		},

		/**
		 *	The view Operations, in this order: the row of the state, what is to do, the recent activity, the stock, and a card for each
		 *	tile that has a series. Without a grid of tiles of one size
		 *
		 *	@param		{Element}	wrap
		 *	@param		{Object}	data					The answer: { state?, notices?, elements?, tiles, recentActivity? }
		 *
		 *	@return		void
		 */
		_operations : function( wrap, data ) {

			const dash = Nino.admin.dashboard;

			// The state of the website stands first: a row of cells that the server sends only to an account that may open what each leads to
			const state = dash._stateRow( data.state );

			if( state !== null )
				wrap.appendChild( state );

			// One tile per panel that reports a number (see the panel contract's summary() and Dashboard::apiSummary()) - only in the
			// response at all if this admin holds that panel's permission, omitted rather than empty, so nothing here has to know which
			// panels exist. recentActivity is gated the same way. A tile with a series is a card of its own and is in no list
			const tiles = ( Array.isArray( data.tiles ) ? data.tiles : [] ).filter( function( tile ) { return tile !== null && typeof tile === 'object' } );
			const charted = tiles.filter( function( tile ) { return Array.isArray( tile.series ) === true && tile.series.length > 0 } );
			const plain = tiles.filter( function( tile ) { return charted.indexOf( tile ) === -1 } );

			// What needs attention comes first (see the panel's apiSummary()): a fill key with its values, and the #panel where it is
			// dealt with, '' for none
			wrap.appendChild( dash._todoCard( Array.isArray( data.notices ) ? data.notices : [], plain.filter( function( tile ) { return tile.kind === 'todo' } ) ) );

			// Recent activity comes from another module and the Log's right (see the panel's apiSummary()), so it is drawn only when
			// the answer carried it. The stock follows it, and it is drawn where it holds a line: a workbench without Elements has no
			// types to count
			if( data.recentActivity !== undefined )
				wrap.appendChild( dash._activitySection( data.recentActivity ) );

			const stock = dash._stockCard( plain.filter( function( tile ) { return tile.kind !== 'todo' } ), data.elements );

			if( stock !== null )
				wrap.appendChild( stock );

			charted.forEach( function( tile ) {
				const card = dash.tile( { name : 'dashboard:'+ String( tile.panel ), label : tile.label, count : tile.value, kind : tile.kind, series : tile.series,
					more : { label : '/_admin/dashboard/notice/open', address : '#'+ String( tile.panel ) } } );
				card.id = 'admin-dashboard-series-'+ String( tile.panel );
				wrap.appendChild( card );
			} );
		},

		/**
		 *	The row of the state of the website: one cell per entry of the answer's state, in its order, each a link to the screen that
		 *	deals with it (an address the router does not read draws no cell). A cell is the value, the word of the cell and - where the
		 *	state is 'warn' - the word of the attention, so that the colour is never the only sign; 'ok' and 'none' are calm. The words are
		 *	fill keys or text and everything is set as text. A row with no cell is no row
		 *
		 *	@param		{*}					cells					[ { key, label, value, state, address, values?, moments? } ]
		 *
		 *	@return		{Element|null}
		 */
		_stateRow : function( cells ) {

			const dash = Nino.admin.dashboard;

			if( Array.isArray( cells ) === false )
				return null;

			const row = dc.createElement('div');
			row.id = 'admin-dashboard-state';
			row.className = 'nino-admin-stats';

			cells.forEach( function( cell ) {

				if( cell === null || typeof cell !== 'object' || typeof cell.key !== 'string' )
					return;

				const href = dash._href( cell.address );

				if( href === null )
					return;

				const state = [ 'ok', 'warn', 'none' ].indexOf( cell.state ) === -1 ? 'none' : cell.state;
				const values = ( Array.isArray( cell.values ) ? cell.values : [] ).map( function( value ) {
					return cell.moments === true ? ( Nino.adminUi.dateText( String( value ) ) || String( value ) ) : String( value );
				} );
				const value = Nino.adminUi.text( cell.value );

				const a = dc.createElement('a');
				a.href = href;
				a.className = 'nino-admin-tile admin-dashboard-state-cell is-'+ state;
				a.dataset.cell = cell.key;

				const val = dc.createElement('span');
				val.className = 'nino-admin-tile-value';
				val.textContent = values.length > 0 ? Nino.adminUi.format( value, ...values ) : value;
				a.appendChild( val );

				const lbl = dc.createElement('span');
				lbl.className = 'nino-admin-tile-label';
				lbl.textContent = Nino.adminUi.text( cell.label );
				a.appendChild( lbl );

				if( state === 'warn' ) {
					const badge = dc.createElement('span');
					badge.className = 'nino-admin-badge';
					badge.dataset.state = 'warn';
					badge.textContent = Nino.adminUi.text( '/_admin/dashboard/state/warn' );
					a.appendChild( badge );
				}

				row.appendChild( a );
			} );

			return row.children.length === 0 ? null : row;
		},

		/**
		 *	The areas over the views. A feature registers one by name in its
		 *	own script - Nino.admin.dashboard.head.add( name, render ) - and
		 *	supplies its data under the same name in a callback of the server
		 *	(Dashboard\Admin::HEAD); render( data ) answers the element to draw
		 *	or null for none. The areas stand in the order they were registered,
		 *	and an area whose name the answer does not carry is not drawn. What
		 *	the server sent is the area's to set as text
		 */
		head : {

			_areas : [],

			/**
			 *	@param		{string}		name					The key of the area in the answer's head
			 *	@param		{Function}	render				( data ) => Element|null
			 *
			 *	@return		void
			 */
			add : function( name, render ) {

				if( typeof name !== 'string' || name === '' || typeof render !== 'function' )
					return;

				const areas = Nino.admin.dashboard.head._areas.filter( function( area ) { return area.name !== name } );
				areas.push( { name : name, render : render } );
				Nino.admin.dashboard.head._areas = areas;
			},

			/**
			 *	@param		{Object|undefined}	head		The answer's head, name => data
			 *
			 *	@return		{Element[]}									What the registered areas draw for it: an area that throws or draws no element is left out, with a line in the console
			 */
			render : function( head ) {

				if( head === null || typeof head !== 'object' )
					return [];

				const drawn = [];

				Nino.admin.dashboard.head._areas.forEach( function( area ) {

					if( Object.prototype.hasOwnProperty.call( head, area.name ) === false )
						return;

					// A script of a feature must not leave the Dashboard empty: an area
					// that throws, or draws what is no element, is named and left out
					try {
						const element = area.render( head[ area.name ] );

						if( element === null || element === undefined )
							return;

						if( typeof element !== 'object' || element.nodeType !== 1 )
							return console.warn( 'Nino dashboard: the area "'+ area.name+ '" drew no element and is left out' );

						drawn.push( element );
					} catch( error ) {
						console.warn( 'Nino dashboard: the area "'+ area.name+ '" threw and is left out: '+ ( error && error.message ) );
					}
				} );

				return drawn;
			},
		},

		/**
		 *	The views of the Dashboard besides Operations, which is the kernel's. A feature registers one by name in its own
		 *	script - Nino.admin.dashboard.views.add( name, render ) - and gives its data under the same name in a callback of the
		 *	server (Dashboard\Admin::VIEWS); render( data ) answers the element the view shows, or null for nothing to show.
		 *	Whether an account has the view, and where it stands among the tabs, is the server's: the answer's views name the
		 *	tabs. A view that shows nothing, or whose script fails, is an empty state with a sentence. What the server sent is
		 *	the view's to set as text
		 */
		views : {

			_renders : {},

			/**
			 *	@param		{string}		name					The name of the view in the answer's views and viewData
			 *	@param		{Function}	render				( data ) => Element|null
			 *
			 *	@return		void
			 */
			add : function( name, render ) {

				if( typeof name !== 'string' || name === '' || name === OPERATIONS || typeof render !== 'function' )
					return;

				Nino.admin.dashboard.views._renders[name] = render;
			},

			/**
			 *	@param		{string}		name
			 *	@param		{*}					data					The answer's viewData of that name
			 *
			 *	@return		{Element|null}						What the view draws, null where it draws nothing, throws, or draws what is no element - the last two with a line in the console
			 */
			render : function( name, data ) {

				const render = Object.hasOwn( Nino.admin.dashboard.views._renders, name ) === true ? Nino.admin.dashboard.views._renders[name] : null;

				if( render === null )
					return null;

				// A script of a feature must not leave the Dashboard empty: a view that throws, or draws what is no element, is named
				try {
					const element = render( data );

					if( element === null || element === undefined )
						return null;

					if( typeof element !== 'object' || element.nodeType !== 1 ) {
						console.warn( 'Nino dashboard: the view "'+ name+ '" drew no element and is shown as empty' );
						return null;
					}

					return element;
				} catch( error ) {
					console.warn( 'Nino dashboard: the view "'+ name+ '" threw and is shown as empty: '+ ( error && error.message ) );
					return null;
				}
			},
		},

		/**
		 *	One tile of the offer, of any kind, as an element: the card the Dashboard of the overview and the page of the
		 *	editors are built of. The data is a canonical tile as dashboard/tiles answers it (see Admin::tiles()):
		 *	{ name, label, count, kind, action, more, figures, rows, series }. A part the data does not have is not drawn.
		 *
		 *	Everything is set as text. Only the four labels the contract lets a feature give as a fill key - the tile's, the
		 *	action's, the more's and a figure's - go through Nino.adminUi.text(); a count, a figure's value and every field of
		 *	a row are the text they are, whatever they start with. An address is written by the router and by nothing else (see
		 *	_href()): one the router does not read draws no link, and an action or a more without a link is not drawn
		 *
		 *	With { big : true } the action is the main button of the card, across its whole width: a button of the design system,
		 *	kind primary (Nino.adminUi.button() - a link with the class of that button gets its colour and no shape), that follows the
		 *	address as a link does. The more stays a link under it. Without the option the action is a link as it is for every tile
		 *
		 *	@param		{Object}		data
		 *	@param		{Object}		[options]					{ big : true }
		 *
		 *	@return		{Element}										div.nino-admin-card.admin-dashboard-tile[data-tile][data-kind]
		 */
		tile : function( data, options ) {

			const dash = Nino.admin.dashboard;
			const big = options !== null && typeof options === 'object' && options.big === true;
			data = data !== null && typeof data === 'object' ? data : {};

			const todo = data.kind === 'todo';
			const count = data.count === null || data.count === undefined ? '' : String( data.count );
			const open = todo === true && count !== '' && count !== '0';

			const card = Nino.adminUi.el( 'div', 'nino-admin-card admin-dashboard-tile'+ ( open === true ? ' is-todo' : '' ) );
			card.dataset.tile = String( data.name ?? '' );
			card.dataset.kind = todo === true ? 'todo' : 'stock';

			const head = Nino.adminUi.el( 'div', 'admin-dashboard-tile-head' );
			head.appendChild( Nino.adminUi.el( 'h2', 'admin-dashboard-tile-title', Nino.adminUi.text( data.label ) ) );

			if( count !== '' ) {
				const number = Nino.adminUi.el( 'span', 'admin-dashboard-tile-count', count );

				// The mark of a tile with something to do: a pill in the colour of a warning - and the number says it as well
				if( open === true ) {
					number.className += ' nino-admin-badge';
					number.dataset.state = 'warn';
				}

				head.appendChild( number );
			}

			card.appendChild( head );

			if( Array.isArray( data.figures ) === true && data.figures.length > 0 ) {

				const figures = Nino.adminUi.el( 'ul', 'admin-dashboard-tile-figures' );

				data.figures.forEach( function( figure ) {

					if( figure === null || typeof figure !== 'object' )
						return;

					const item = Nino.adminUi.el( 'li', 'admin-dashboard-tile-figure' );
					item.appendChild( Nino.adminUi.el( 'span', 'admin-dashboard-tile-figure-value', String( figure.value ?? '' ) ) );
					item.appendChild( Nino.adminUi.el( 'span', 'admin-dashboard-tile-figure-label', Nino.adminUi.text( figure.label ) ) );
					figures.appendChild( item );
				} );

				if( figures.children.length > 0 )
					card.appendChild( figures );
			}

			const series = dash._series( data.series );

			if( series !== null )
				card.appendChild( series );

			if( Array.isArray( data.rows ) === true && data.rows.length > 0 ) {

				const rows = Nino.adminUi.el( 'ul', 'admin-dashboard-tile-rows' );

				data.rows.forEach( function( row ) {

					if( row === null || typeof row !== 'object' )
						return;

					const href = dash._href( row.address );
					const line = Nino.adminUi.el( href === null ? 'span' : 'a', 'admin-dashboard-tile-row' );

					if( href !== null )
						line.href = href;

					line.appendChild( Nino.adminUi.el( 'span', 'admin-dashboard-tile-row-label', String( row.label ?? '' ) ) );

					[ [ 'hint', 'admin-dashboard-tile-row-hint' ], [ 'tail', 'admin-dashboard-tile-row-tail' ], [ 'mark', 'admin-dashboard-tile-row-mark nino-admin-badge' ] ].forEach( function( part ) {
						if( row[part[0]] !== undefined && row[part[0]] !== null && String( row[part[0]] ) !== '' )
							line.appendChild( Nino.adminUi.el( 'span', part[1], String( row[part[0]] ) ) );
					} );

					const item = Nino.adminUi.el( 'li', 'admin-dashboard-tile-row-item' );
					item.appendChild( line );
					rows.appendChild( item );
				} );

				if( rows.children.length > 0 )
					card.appendChild( rows );
			}

			const links = Nino.adminUi.el( 'div', 'admin-dashboard-tile-links' );

			[ [ 'action', 'admin-dashboard-tile-action' ], [ 'more', 'admin-dashboard-tile-more' ] ].forEach( function( part ) {

				const link = data[part[0]];
				const href = link !== null && typeof link === 'object' ? dash._href( link.address ) : null;

				if( href === null )
					return;

				if( big === true && part[0] === 'action' ) {

					const button = Nino.adminUi.button( Nino.adminUi.text( link.label ), function() { dash._follow( href ) }, { kind : 'primary', className : part[1]+ ' admin-dashboard-tile-action-big' } );
					links.appendChild( button );
					return;
				}

				const a = Nino.adminUi.el( 'a', 'nino-admin-linkbutton '+ part[1], Nino.adminUi.text( link.label ) );
				a.href = href;
				links.appendChild( a );
			} );

			if( links.children.length > 0 )
				card.appendChild( links );

			return card;
		},

		/**
		 *	Go where the address of a button leads, as a link to it is followed: the location takes the address and the shell
		 *	answers the change of it (a form that holds unsaved input asks first). The address is one _href() made
		 *
		 *	@param		{string}	href
		 *
		 *	@return		{void}
		 */
		_follow : function( href ) {

			const link = dc.createElement('a');
			link.href = href;
			link.click();
		},

		/**
		 *	The address of a tile as a link, or null. The address is the text the server wrote (\Nino\AdminAddress::of()):
		 *	#panel[/tab[/part...]], a part a word (@new) or a key in one segment. It is taken apart and written anew by the
		 *	router, the one writer of addresses (href()); it is a link only if what the router writes is the address itself -
		 *	a panel or a tab the page does not have, a part that is no part and any other form are none
		 *
		 *	@param		{*}					address
		 *
		 *	@return		{string|null}
		 */
		_href : function( address ) {

			// The router reads an address of at most 4096 characters after the #; a longer one is none (script.js, MAX)
			if( typeof address !== 'string' || address.length - 1 > 4096 || address.charAt(0) !== '#' )
				return null;

			const router = Nino.admin.router;
			const segments = address.slice( 1 ).split('/');

			if( segments.length < 1 || segments.slice( 0, 2 ).some( function( name ) { return /^[a-z][a-z0-9-]*$/.test( name ) === false } ) )
				return null;

			const parts = [];

			for( const segment of segments.slice( 2 ) ) {

				if( /^@[a-z][a-z0-9-]*$/.test( segment ) === true ) {
					parts.push( router.word( segment.slice( 1 ) ) );
					continue;
				}

				let key;

				try {
					key = decodeURIComponent( segment );
				} catch( error ) {
					return null;
				}

				if( key === '' || /[\u0000-\u001f\u007f]/.test( key ) === true )
					return null;

				parts.push( key );
			}

			// The screen a tab belongs to is called by its uri: the tab itself, or the panel's name before it (see the router's addresses)
			const screens = segments.length === 1 ? [ segments[0] ] : [ segments[1], segments[0]+ '-'+ segments[1] ];

			for( const screen of screens )
				if( router.exists( screen ) === true && router.href( screen, parts ) === address )
					return address;

			return null;
		},

		/**
		 *	A series of numbers as a small line: an inline svg that only decorates (aria-hidden, drawn in the colour of the
		 *	text, currentColor). Nothing for a series that is no list of at least two finite numbers
		 *
		 *	@param		{*}					series
		 *
		 *	@return		{Element|null}
		 */
		_series : function( series ) {

			if( Array.isArray( series ) === false || series.length < 2 || series.some( function( n ) { return typeof n !== 'number' || Number.isFinite( n ) === false } ) )
				return null;

			const min = Math.min.apply( null, series );
			const max = Math.max.apply( null, series );
			const last = series.length - 1;

			const points = series.map( function( n, at ) {
				const y = max === min ? 15 : 28 - ( n - min ) / ( max - min ) * 26;
				return ( at / last * 100 ).toFixed( 2 )+ ','+ y.toFixed( 2 );
			} ).join(' ');

			const svg = dc.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'class', 'admin-dashboard-tile-series' );
			svg.setAttribute( 'viewBox', '0 0 100 30' );
			svg.setAttribute( 'preserveAspectRatio', 'none' );
			svg.setAttribute( 'aria-hidden', 'true' );
			svg.setAttribute( 'focusable', 'false' );

			const line = dc.createElementNS( 'http://www.w3.org/2000/svg', 'polyline' );
			line.setAttribute( 'points', points );
			line.setAttribute( 'fill', 'none' );
			line.setAttribute( 'stroke', 'currentColor' );
			svg.appendChild( line );

			return svg;
		},

		/**
		 *	The word that heads a notice, by the kind of finding its sentence says: the key of the sentence is the kind. A sentence
		 *	of the legal texts has many keys and one title. '' for a text the server wrote itself
		 *
		 *	@param		{*}					text					The notice's text, a fill key or a text
		 *
		 *	@return		{string}
		 */
		_noticeTitle : function( text ) {

			const titles = {
				'/_admin/dashboard/notice/feature-missing' : '/_admin/dashboard/notice/title/feature-missing',
				'/_admin/dashboard/notice/mail' : '/_admin/dashboard/notice/title/mail',
				'/_admin/dashboard/notice/mail-cron' : '/_admin/dashboard/notice/title/cron',
				'/_admin/dashboard/notice/mail-cron-never' : '/_admin/dashboard/notice/title/cron',
				'/_admin/dashboard/notice/untranslated' : '/_admin/dashboard/notice/title/untranslated',
			};

			const key = String( text );
			const title = Object.hasOwn( titles, key ) === true ? titles[key] : ( key.startsWith('/_admin/dashboard/notice/legal-') === true ? '/_admin/dashboard/notice/title/legal' : '' );

			return title === '' ? '' : Nino.adminUi.text( title );
		},

		/**
		 *	"To do": one card with a row for each notice - its short title, its whole sentence with every %s filled, in order, from the
		 *	values (text, never markup), and a link into the panel it names - and a row for each tile of the kind 'todo' whose count is not
		 *	0, with the panel as its link. The tiles that have nothing to do are one line under the rows. Where there is neither a notice
		 *	nor an open tile, a sentence says so: the card is never empty
		 *
		 *	@param		{Object[]}	notices				[ { text, values, link } ]
		 *	@param		{Object[]}	tiles					The tiles of the kind 'todo' of the answer, [ { panel, value, label } ]
		 *
		 *	@return		{Element}
		 */
		_todoCard : function( notices, tiles ) {

			const dash = Nino.admin.dashboard;
			const open = Nino.content.getText('/_admin/dashboard/notice/open');

			const card = Nino.adminUi.el( 'div', 'nino-admin-card' );
			card.id = 'admin-dashboard-todo';
			card.appendChild( Nino.adminUi.el( 'h2', '', Nino.content.getText('/_admin/dashboard/label/todo') ) );

			const list = Nino.adminUi.el( 'ul', 'admin-dashboard-list' );

			notices.forEach( function( notice ) {

				if( notice === null || typeof notice !== 'object' )
					return;

				const values = ( Array.isArray( notice.values ) ? notice.values : [] ).map( String );
				const title = dash._noticeTitle( notice.text );
				const item = Nino.adminUi.el( 'li', 'admin-dashboard-todo' );
				item.dataset.kind = 'notice';

				if( title !== '' )
					item.appendChild( Nino.adminUi.el( 'strong', 'admin-dashboard-todo-title', title ) );

				item.appendChild( Nino.adminUi.el( 'p', 'admin-dashboard-todo-text', Nino.adminUi.format( Nino.adminUi.text( String( notice.text ) ), ...values ) ) );

				const link = Nino.adminUi._workbenchLink( typeof notice.link === 'string' && notice.link !== '' ? { href : notice.link, label : open } : null );

				if( link !== null ) {
					link.className = 'nino-admin-linkbutton admin-dashboard-todo-link';
					item.appendChild( link );
				}

				list.appendChild( item );
			} );

			const done = [];

			tiles.forEach( function( tile ) {

				const count = tile.value === null || tile.value === undefined ? '' : String( tile.value );
				const label = Nino.adminUi.text( tile.label );

				if( count === '' || count === '0' ) {
					done.push( label );
					return;
				}

				const item = Nino.adminUi.el( 'li', 'admin-dashboard-todo' );
				item.dataset.kind = 'tile';
				item.dataset.tile = String( tile.panel );

				const head = Nino.adminUi.el( 'div', 'admin-dashboard-todo-head' );
				head.appendChild( Nino.adminUi.el( 'strong', 'admin-dashboard-todo-title', label ) );

				const number = Nino.adminUi.el( 'span', 'admin-dashboard-todo-count nino-admin-badge', count );
				number.dataset.state = 'warn';
				head.appendChild( number );
				item.appendChild( head );

				const link = Nino.adminUi.el( 'a', 'nino-admin-linkbutton admin-dashboard-todo-link', open );
				link.href = Nino.admin.router.href( String( tile.panel ), [] );
				item.appendChild( link );

				list.appendChild( item );
			} );

			if( list.children.length > 0 )
				card.appendChild( list );
			else
				card.appendChild( Nino.adminUi.emptyState( Nino.content.getText('/_admin/dashboard/empty/todo') ) );

			if( done.length > 0 )
				card.appendChild( Nino.adminUi.el( 'p', 'admin-dashboard-todo-none', Nino.adminUi.format( Nino.content.getText('/_admin/dashboard/todo/nothing'), done.join(', ') ) ) );

			return card;
		},

		/**
		 *	"Stock": one card of lines, each a word and a number that lead to the panel they count, and the line of the elements - how many
		 *	there are in how many types - that leads to the Elements panel. A tile with no number is a word alone. Null where there is no line
		 *
		 *	@param		{Object[]}	tiles					The tiles of the kind 'stock' of the answer, [ { panel, value, label } ]
		 *	@param		{*}					elements			[ { type, title, count } ], undefined where the workbench has no Elements
		 *
		 *	@return		{Element|null}
		 */
		_stockCard : function( tiles, elements ) {

			const list = Nino.adminUi.el( 'ul', 'admin-dashboard-list' );

			const line = function( href, label, count ) {

				const link = Nino.adminUi.el( 'a', 'admin-dashboard-stock-link' );
				link.href = href;
				link.appendChild( Nino.adminUi.el( 'span', 'nino-admin-meter-label', label ) );

				if( count !== '' )
					link.appendChild( Nino.adminUi.el( 'span', 'nino-admin-meter-count', count ) );

				const item = Nino.adminUi.el( 'li' );
				item.appendChild( link );
				list.appendChild( item );
			};

			tiles.forEach( function( tile ) {
				line( Nino.admin.router.href( String( tile.panel ), [] ), Nino.adminUi.text( tile.label ), tile.value === null || tile.value === undefined ? '' : String( tile.value ) );
			} );

			if( Array.isArray( elements ) === true ) {

				const total = elements.reduce( function( sum, type ) { return sum + ( Number( type.count ) || 0 ) }, 0 );
				// One element or one type is said in the singular: four sentences, as the language has them
				const key = total === 1
					? ( elements.length === 1 ? '/_admin/dashboard/stock/elements-one-type' : '/_admin/dashboard/stock/elements-one' )
					: ( elements.length === 1 ? '/_admin/dashboard/stock/elements-type' : '/_admin/dashboard/stock/elements' );

				line( Nino.admin.router.href( 'elements', [] ), Nino.adminUi.format( Nino.content.getText( key ), total, elements.length ), '' );
			}

			if( list.children.length === 0 )
				return null;

			const card = Nino.adminUi.el( 'div', 'nino-admin-card' );
			card.id = 'admin-dashboard-stock';
			card.appendChild( Nino.adminUi.el( 'h2', '', Nino.content.getText('/_admin/dashboard/label/stock') ) );
			card.appendChild( list );

			return card;
		},

		/**
		 *	One line of the log as the activity list says it: the time in the one form of the
		 *	workbench, the account and the sentence as it is stored. A line that does not have
		 *	the shape of the log's lines (the minute, the account and the sentence, two spaces
		 *	between them) is shown as it is
		 *
		 *	@param		{string}	line
		 *
		 *	@return		{string}
		 */
		_activityLine : function( line ) {

			const part = /^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}) {2}(.*?) {2}(.*)$/s.exec( String( line ) );

			return part === null ? String( line ) : [ Nino.adminUi.dateText( part[1] ) || part[1], part[2], part[3] ].join(' · ');
		},

		/**
		 *	"Recent activity": the handful of most recent log lines
		 *	(server already limits + orders them), and under them "Show all",
		 *	a link-button of the design system that opens the Log
		 *
		 *	@param		{string[]}	lines
		 *
		 *	@return		{Element}
		 */
		_activitySection : function( lines ) {

			const section = dc.createElement('div');
			section.className = 'nino-admin-card';
			section.id = 'admin-dashboard-activity-card';

			const title = dc.createElement('h2');
			title.textContent = Nino.content.getText('/_admin/dashboard/label/activity');
			section.appendChild( title );

			if( lines.length === 0 ) {
				section.appendChild( Nino.adminUi.emptyState( Nino.content.getText('/_admin/dashboard/empty/activity') ) );
				return section;
			}

			const ul = dc.createElement('ul');
			ul.id = 'admin-dashboard-activity';

			lines.forEach( function( line ) {
				const li = dc.createElement('li');
				li.textContent = Nino.admin.dashboard._activityLine( line );
				ul.appendChild( li );
			} );

			section.appendChild( ul );

			const more = dc.createElement('a');
			more.href = Nino.admin.router.href( 'logs', [] );
			more.className = 'nino-admin-linkbutton admin-dashboard-more';
			more.textContent = Nino.content.getText('/_admin/dashboard/label/all');
			section.appendChild( more );

			return section;
		},
	};

})(window, document, document.documentElement, document.body);
