/**
 *	Nino										A compact filesystembased php framework
 *	Modules									Optional modules
 *	Nino										Framework
 *	admin.js    						Admin "Dashboard" panel - the landing tab: a handful
 *													of read-only numbers already available from the other
 *													panels (see Admin/Admin.php beside it), pulled
 *													into one overview. Doesn't write anything, and the tiles
 *													are just #hash links into the panel they summarize -
 *													Nino.admin.onReady()'s own hashchange listener does the
 *													actual tab switch, nothing dashboard-specific needed there.
 *													Above the notices stand the areas a feature has registered
 *													(see head): the kernel draws none of its own.
 *
 *	@package								Dape/Nino
 *	@author									David Perchermeier <mail@dape.io>
 *	@link										https://github.com/dapeio/nino
 */

( function(wn,dc,dE,bd) {

	wn.Nino.admin = wn.Nino.admin || {};

	Nino.admin.dashboard = {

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
		 *	Re-fetch and re-show when the tab is switched to
		 *
		 *	@return		void
		 */
		showCurrent : function() {
			Nino.admin.router.set( 'dashboard', [] );
			Nino.admin.dashboard.init();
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
			Nino.adminUi.showError( dc.getElementById('dashboard-list'), status, response, '/_admin/dashboard/error/load' );
		},

		/**
		 *	Render the whole panel: the areas of the features, the notices, a row
		 *	of stat tiles, an element-per-type breakdown, then recent activity
		 *
		 *	@param		{Object}	data					{ head?, notices?, elements, lastBackup, tiles, recentActivity? }
		 *
		 *	@return		void
		 */
		_render : function( data ) {

			const wrap = dc.getElementById('dashboard-list');
			wrap.innerHTML = '';

			// The areas of the features stand first of all
			Nino.admin.dashboard.head.render( data.head ).forEach( function( area ) {
				wrap.appendChild( area );
			} );

			// What needs attention comes first (see the panel's apiSummary()):
			// a fill key with its values, and the #panel where it is dealt
			// with, '' for none
			( Array.isArray( data.notices ) ? data.notices : [] ).forEach( function( notice ) {
				wrap.appendChild( Nino.admin.dashboard._notice( notice ) );
			} );

			const tiles = dc.createElement('div');
			tiles.id = 'admin-dashboard-tiles';
			tiles.className = 'nino-admin-stats';
			// One tile per panel that reports a number (see the panel
			// contract's summary() and Dashboard::apiSummary()) - only in the
			// response at all if this admin holds that panel's permission,
			// omitted rather than empty, so nothing here has to know which
			// panels exist. recentActivity is gated the same way.
			( Array.isArray( data.tiles ) ? data.tiles : [] ).forEach( function( tile ) {
				tiles.appendChild( Nino.admin.dashboard._tile( String( tile.panel ), String( tile.value ), Nino.adminUi.text( tile.label ) ) );
			} );
			// Both of these come from another module (see the panel's
			// apiSummary()), so both are drawn only when the answer carried
			// them: a workbench without Backups has no last backup to show,
			// one without Elements has no types to chart
			// Named after the panel whose number it is, like every other tile:
			// that is what gives it the #backups link and the class
			// nino-admin-tile--backups (see _tile()). An account that cannot
			// open that panel still sees the date - basic operational info,
			// deliberately ungated (see the panel's apiSummary()) - and its
			// link lands on the first panel it does have, the same as any
			// hash that names no visible pane
			if( data.lastBackup !== undefined )
				tiles.appendChild( Nino.admin.dashboard._tile( 'backups', Nino.adminUi.dateText( String( data.lastBackup ?? '' ) ) || '–', Nino.content.getText('/_admin/dashboard/label/lastbackup') ) );
			wrap.appendChild( tiles );

			if( Array.isArray( data.elements ) )
				wrap.appendChild( Nino.admin.dashboard._elementsSection( data.elements ) );
			if( data.recentActivity !== undefined )
				wrap.appendChild( Nino.admin.dashboard._activitySection( data.recentActivity ) );
		},

		/**
		 *	The areas above the notices. A feature registers one by name in its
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
		 *	One tile of the offer, of any kind, as an element: the card the Dashboard of the overview and the page of the
		 *	editors are built of. The data is a canonical tile as dashboard/tiles answers it (see Admin::tiles()):
		 *	{ name, label, count, kind, action, more, figures, rows, series }. A part the data does not have is not drawn.
		 *
		 *	Everything is set as text. Only the four labels the contract lets a feature give as a fill key - the tile's, the
		 *	action's, the more's and a figure's - go through Nino.adminUi.text(); a count, a figure's value and every field of
		 *	a row are the text they are, whatever they start with. An address is written by the router and by nothing else (see
		 *	_href()): one the router does not read draws no link, and an action or a more without a link is not drawn
		 *
		 *	@param		{Object}		data
		 *
		 *	@return		{Element}										div.nino-admin-card.admin-dashboard-tile[data-tile][data-kind]
		 */
		tile : function( data ) {

			const dash = Nino.admin.dashboard;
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

				const a = Nino.adminUi.el( 'a', 'nino-admin-linkbutton '+ part[1], Nino.adminUi.text( link.label ) );
				a.href = href;
				links.appendChild( a );
			} );

			if( links.children.length > 0 )
				card.appendChild( links );

			return card;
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
		 *	One notice: its text with every %s filled, in order, from the
		 *	values - the values are text, never markup - and a link into the
		 *	panel it names
		 *
		 *	@param		{Object}	notice				{ text, values, link }
		 *
		 *	@return		{Element}
		 */
		_notice : function( notice ) {

			const values = ( Array.isArray( notice.values ) ? notice.values : [] ).map( String );
			const link = typeof notice.link === 'string' && notice.link !== ''
				? { href : notice.link, label : Nino.content.getText('/_admin/dashboard/notice/open') }
				: null;

			return Nino.adminUi.notice( Nino.adminUi.format( Nino.adminUi.text( String( notice.text ) ), ...values ), link );
		},

		/**
		 *	One clickable stat tile - #hash link into the panel it
		 *	summarizes, same tab switch the nav bar itself uses. The class
		 *	nino-admin-tile--<panel> is there for a project's own stylesheet
		 *	(layer nino.local) to set one tile apart; the workbench's own
		 *	stylesheets do not use it
		 *
		 *	@param		{string}	panel					Target panel name (eg. "elements")
		 *	@param		{string}	value					Big figure
		 *	@param		{string}	label					Caption below it
		 *
		 *	@return		{Element}
		 */
		_tile : function( panel, value, label ) {

			const a = dc.createElement('a');
			a.href = Nino.admin.router.href( panel, [] );
			a.className = 'nino-admin-tile nino-admin-tile--'+ panel;

			const val = dc.createElement('span');
			val.className = 'nino-admin-tile-value';
			val.textContent = value;
			a.appendChild( val );

			const lbl = dc.createElement('span');
			lbl.className = 'nino-admin-tile-label';
			lbl.textContent = label;
			a.appendChild( lbl );

			return a;
		},

		/**
		 *	"Elements by type": one meter bar per type, width relative to
		 *	whichever type has the most entries, clicking a row jumps to
		 *	that type in the Elements panel
		 *
		 *	@param		{Array}		elements			[ { type, title, count }, ... ]
		 *
		 *	@return		{Element}
		 */
		_elementsSection : function( elements ) {

			const section = dc.createElement('div');
			section.className = 'nino-admin-card';

			const title = dc.createElement('h2');
			title.textContent = Nino.content.getText('/_admin/dashboard/label/elements');
			section.appendChild( title );

			if( elements.length === 0 ) {
				section.appendChild( Nino.adminUi.emptyState( Nino.content.getText('/_admin/dashboard/empty/elements') ) );
				return section;
			}

			const max = Math.max.apply( null, elements.map( function( e ) { return e.count } ).concat( [1] ) );

			const ul = dc.createElement('ul');
			ul.id = 'admin-dashboard-elements';

			elements.forEach( function( e ) {

				const li = dc.createElement('li');

				const a = dc.createElement('a');
				a.href = Nino.admin.router.href( 'elements', [ e.type ] );

				const row = dc.createElement('span');
				row.className = 'nino-admin-meter-row';

				const label = dc.createElement('span');
				label.className = 'nino-admin-meter-label';
				label.textContent = e.title;
				row.appendChild( label );

				const count = dc.createElement('span');
				count.className = 'nino-admin-meter-count';
				count.textContent = e.count;
				row.appendChild( count );

				a.appendChild( row );

				const track = dc.createElement('span');
				track.className = 'nino-admin-meter-track';
				const fill = dc.createElement('span');
				fill.className = 'nino-admin-meter-fill';
				fill.style.width = ( e.count / max * 100 )+ '%';
				track.appendChild( fill );
				a.appendChild( track );

				li.appendChild( a );
				ul.appendChild( li );
			} );

			section.appendChild( ul );

			return section;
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
