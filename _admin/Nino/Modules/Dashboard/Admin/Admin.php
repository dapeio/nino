<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Dashboard\Admin	Dashboard panel: one overview of every module
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Dashboard {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						The workbench's own screens
	 *	Dashboard					Landing panel: a handful of read-only numbers
	 *											already available from the other panels (element
	 *											counts, recent activity, and one tile per panel that
	 *											reports a number through its summary() - see
	 *											\Nino\Admin\Panels), pulled together into one overview
	 *											that spares opening each tab in turn, under whatever
	 *											areas a feature puts at its head (see HEAD).
	 *											Doesn't add any storage of its own
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		// The callback a feature answers to put an area at the head of the
		// dashboard, over its views (see apiSummary())
		public const string HEAD = '/nino/admin/dashboard/head';

		// The callback a feature answers to give the dashboard a first view of its own, shown before Operations (see _views()): it is handed
		// the views so far and answers them with its own, name => { label, data }
		public const string VIEWS = '/nino/admin/dashboard/views';

		// The name of the view the kernel brings, which holds what the dashboard shows an account that runs the website (see operations())
		public const string OPERATIONS = 'betrieb';

		// The callback a feature answers to put a cell in the row of the state of the website, at the top of Operations (see _state()): it is
		// handed the cells so far and answers them with its own, key => { label, value, state, address, perm }
		public const string STATE = '/nino/admin/dashboard/state';

		// The cells of the row: at most CELLS of them come from features. The keys of the kernel's own cells are taken (see _state())
		public const int CELLS = 8;
		// The days after which the last backup counts as out of date
		public const int BACKUP_DAYS = 7;
		public const array STATES = [ 'ok', 'warn', 'none' ];
		// The lines of the recent activity that Operations holds
		public const int ACTIVITY = 6;
		private const array CELL_KEYS = [ 'backup', 'mail', 'outbox', 'maintenance', 'mode', 'updates' ];

		// The callback a feature without a panel answers to offer tiles of its own, in the shape of declarations (see offer()
		// and tiles()): it is handed the declarations so far and answers them with its own
		public const string TILES = '/nino/admin/dashboard/tiles';

		// What a rich tile may hold (see tile()): the entries of each list and the characters of each text. What is more is cut
		public const int PER_SOURCE		= 8;
		public const int FIGURES			= 3;
		public const int ROWS					= 5;
		public const int SERIES				= 31;
		public const int ROW_LABEL		= 120;
		public const int HINT					= 160;
		public const int TAIL					= 40;
		public const int MARK					= 24;
		public const int LABEL				= 80;
		public const int VALUE				= 40;
		public const int PERM					= 200;

		// The panels of the kernel that offer tiles of their own, uri => class. The class answers dashboardTiles( &$appData, $handed ) as
		// a callback of TILES does and is asked first, only where the panel is there (a module may be off, a delivery may lack it); asking
		// here rather than through a registered callback costs a page request nothing. The uri is the source of its tiles (see _declared())
		private const array KERNEL = [ 'elements' => 'Nino\\Modules\\Elements\\Admin', 'submissions' => 'Nino\\Modules\\Form\\Admin' ];

		// What one call of tiles() takes: the names it reads and the seconds it may spend reading them
		public const int ASKED				= 24;
		public const int NAME					= 200;
		public const float BUDGET			= 1.0;

		public static function actions(): array {
			return [
				'dashboard/summary'	=> [ self::class, 'apiSummary' ],
				'dashboard/offer'		=> [ self::class, 'apiOffer' ],
				'dashboard/tiles'		=> [ self::class, 'apiTiles' ],
			];
		}

		public static function nav(): array {
			return [ 'dashboard', '/_admin/nav/dashboard', 0, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'website', 'notice', 'activity', 'summary' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-chart-column-icon lucide-chart-column"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.css' ),
			];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		/**
		 *	Gather the overview numbers. Being reachable by any authenticated
		 *	admin (\Nino\Admin\Admin::guard(), not guardPerm()) only covers the panel
		 *	itself - the element counts name and number every type of elements, so they
		 *	are sent only to an account that may manage elements, and every tile a panel
		 *	contributes (see summary() in the panel contract) surfaces that
		 *	panel's own data and is included only for an admin who actually
		 *	holds its permission, same as opening the panel directly would
		 *	require.
		 *
		 *	'notices' are what needs somebody's attention, shown as what is
		 *	to do (worked out by notices(), which a caller without an account asks as
		 *	well): each is { text, values, link } - a fill key, what fills its
		 *	%s in order, and the #panel it leads to ('' for none). Mail that
		 *	fails is one for everybody who opens the dashboard: the record
		 *	holds no address and no word a transport said. Texts still to
		 *	translate are the Text panel's business and only an account
		 *	allowed to open it is told. What is wrong with the
		 *	legal texts is told to one that may edit elements.
		 *
		 *	'head' is what the areas over the views are drawn from: name =>
		 *	data, each name registered by a script of the same feature (see
		 *	assets/admin.js, head). The kernel knows none of them: a feature
		 *	adds its entry in a callback of HEAD, which is handed the entries
		 *	so far and answers them with its own; an entry whose name is no
		 *	lower-case slug or whose data is no array is named in a warning and left out, and there is no
		 *	'head' in the answer where nothing is left. Every account is sent it, whatever views it has
		 *
		 *	'views' are the tabs of the dashboard, [ { name, label } ] in their order: the view a feature gives
		 *	first (a callback of VIEWS, see _views()), then Operations ('betrieb', see operations()), which is
		 *	all of the data above - tiles, notices, elements (only for an account that may manage elements), recentActivity. An account that does
		 *	not have Operations is sent none of them, so its answer holds 'head', 'views' and 'viewData'
		 *	only. 'state' is the row at the top of Operations, [ { key, label, value, state, address } ] (see _state()), in the answer
		 *	of an account that has Operations and may open the target of at least one cell. 'viewData' is name => data of the view a feature gave, and is not in the answer where the
		 *	account has none; a label is a fill key or a text, as the label of a tile is. There is always one
		 *	view at least
		 *
		 *	'tiles' are [ { panel, value, label, kind[, series] } ], one for each panel that offers a tile the account may see: the
		 *	plain tile of a panel, or the first of its rich tiles the account may see. 'kind' is 'stock' or 'todo' (see tile()), which the
		 *	script of Operations tells the list of what is to do from the list of what there is by; 'series' is there only where the tile
		 *	has one, and is drawn as a card of its own. Operations holds six lines of the recent activity
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSummary( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guard( $appData, $request ) === false )
				return;

			// The two numbers this panel fetches itself rather than through
			// summary() come from two other modules, and a module is a
			// directory a delivery may not have brought: asked for, never
			// assumed. What is missing is left out of the answer, and the
			// script draws the card it has data for (see assets/admin.js)
			//
			// The notices are notices()'s, as the account that asks may see them; the
			// key that names one for other callers is not the script's business
			//
			// What a feature gives is asked first, because whether an account has Operations as well depends on it. An
			// account that has not is sent nothing of Operations: the browser leaving it out is no protection
			$views = self::_views( $appData );
			$operations = self::operations( $appData, $views !== [] );

			$body = [];

			if( $operations === true ) {
				$body = [ 'tiles' => [], 'notices' => array_map( static fn( array $notice ): array => array_diff_key( $notice, [ 'key' => true ] ), self::notices( $appData ) ) ];

				$state = self::_state( $appData );

				if( $state !== [] )
					$body['state'] = $state;
			}

			// Before the types are counted: what a callback puts in place - a
			// type of elements, say - is one of them
			$head = self::_head( $appData );

			if( $head !== [] )
				$body['head'] = $head;

			$body['views'] = [];

			foreach( $views as $name => $view )
				$body['views'][] = [ 'name' => $name, 'label' => $view['label'] ];

			if( $operations === true )
				$body['views'][] = [ 'name' => self::OPERATIONS, 'label' => '/_admin/dashboard/view/operations' ];

			if( $views !== [] )
				$body['viewData'] = array_map( static fn( array $view ): array => $view['data'], $views );

			if( $operations === true && class_exists( '\\Nino\\Modules\\Elements\\Admin' ) === true
				&& \Nino\Admin\Admin::permitted( $appData, \Nino\Modules\Elements\Admin::MANAGE_PERM ) === true )
				$body['elements'] = \Nino\Modules\Elements\Admin::typeCounts( $appData );

			foreach( $operations === true ? \Nino\Admin\Admin::allPanels( $appData ) : [] as $panel ) {

				if( method_exists( $panel['class'], 'summary' ) === false )
					continue;

				if( \Nino\Admin\Admin::mayUse( $appData, $panel ) === false )
					continue;

				$tile = $panel['class']::summary( $appData );

				if( is_array( $tile ) === false )
					continue;

				// An answer that holds a list of tiles offers those, whether or not it also holds value or label (a panel may answer both
				// forms): the tile of the Dashboard is the first of them the account may see (a tile with a perm needs that right, as offer()
				// checks it), which holds the count as text, the label (a fill key or text), the kind and the series; with none it may see the
				// panel has no entry. An answer with no list is the plain tile, which is a stock
				if( is_array( $tile['tiles'] ?? null ) === true ) {

					$first = null;

					foreach( self::answerTiles( $tile, $panel['uri'] ) as $candidate )
						if( $candidate['perm'] === '' || \Nino\Admin\Admin::permitted( $appData, $candidate['perm'] ) === true ) {
							$first = $candidate;
							break;
						}

					if( $first !== null )
						$body['tiles'][] = [ 'panel' => $panel['uri'], 'value' => $first['count'] ?? '', 'label' => $first['label'], 'kind' => $first['kind'] ] + ( $first['series'] === [] ? [] : [ 'series' => $first['series'] ] );

					continue;
				}

				$body['tiles'][] = [ 'panel' => $panel['uri'], 'value' => (string) ( $tile['value'] ?? '' ), 'label' => (string) ( $tile['label'] ?? $panel['label'] ), 'kind' => 'stock' ];
			}

			if( $operations === true && class_exists( '\\Nino\\Modules\\Logs\\Admin' ) === true
				&& \Nino\Auth::checkPermission( $appData, \Nino\Modules\Logs\Admin::VIEW_PERM ) === true )
				$body['recentActivity'] = \Nino\Modules\Logs\Admin::recentLines( $appData, self::ACTIVITY );

			$request['/nino/http/response']['body'] = $body;
		}

		/**
		 *	The tiles the signed-in account may see, as offer() makes them: { tiles: [ { name, label, kind, options, perm, replaces }, ... ] }.
		 *	Like dashboard/summary it is open to every account that is signed in (\Nino\Admin\Admin::guard()): the right of each tile is
		 *	the collector's. The module has no log(), so reading the offer is no line in the log, and nothing is cached
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiOffer( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guard( $appData, $request ) === false )
				return;

			$request['/nino/http/response']['body'] = [ 'tiles' => self::offer( $appData ) ];
		}

		/**
		 *	The data of the tiles asked for, as tiles() answers them: { tiles: [ canonical tile with its 'name' first, ... ] }, a list
		 *	in the order asked. The payload is { tiles: [ { name, options } ] }; it is untrusted: one that holds no list answers
		 *	an empty list, and an entry that is no object with a name is passed over by tiles(). A name that is unseen, unknown or malformed is answered
		 *	by leaving it out, the same bytes for all three - there is no error code for it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiTiles( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guard( $appData, $request ) === false )
				return;

			$asked = \Nino\Admin\Admin::postData()['tiles'] ?? null;

			// tiles() passes over an entry that is no object with a name; a payload that is no list is no list of tiles
			$asked = is_array( $asked ) === true && array_is_list( $asked ) === true ? $asked : [];

			$request['/nino/http/response']['body'] = [ 'tiles' => array_values( self::tiles( $appData, $asked ) ) ];
		}

		/**
		 *	The rich tiles a summary() answer offers, in order, each as tile() makes it. An answer that holds
		 *	'tiles' (a list) offers those and nothing else; one without 'tiles' that holds 'value' or 'label' is the plain
		 *	tile of old, { key: 'summary', label, count: value, kind: 'stock' }; any other answer offers none.
		 *	The options of a tile are kept as declared; the collector offers none for a panel's tiles. A tile that is left out, a key that is taken (the first stays) and tiles beyond PER_SOURCE (cut) are
		 *	named in a warning. Pure: reads nothing, checks no permission - what a tile may show is the
		 *	collector's business
		 *
		 *	@param		array 		$answer				What summary() of a panel answered
		 *	@param		string		$source				Whom the tiles are of, eg. the uri of the panel - with the key it names the tile
		 *
		 *	@return 	array										[ canonical tile, ... ]
		 */
		public static function answerTiles( array $answer, string $source ): array {

			if( array_key_exists( 'tiles', $answer ) === true && is_array( $answer['tiles'] ) === false )
				trigger_error( 'Dashboard tiles: '. $source. ' answered tiles that are no list and they are dropped', E_USER_WARNING );

			if( is_array( $answer['tiles'] ?? null ) === false ) {

				if( array_key_exists( 'value', $answer ) === false && array_key_exists( 'label', $answer ) === false )
					return [];

				$tile = self::tile( [ 'key' => 'summary', 'label' => $answer['label'] ?? null, 'count' => $answer['value'] ?? null, 'kind' => 'stock' ], $source );

				return $tile === null ? [] : [ $tile ];
			}

			$tiles = [];

			foreach( $answer['tiles'] as $raw ) {

				if( count( $tiles ) >= self::PER_SOURCE ) {
					trigger_error( 'Dashboard tiles: '. $source. ' offers more than '. self::PER_SOURCE. ' tiles and the rest is cut', E_USER_WARNING );
					break;
				}

				$tile = is_array( $raw ) === true ? self::tile( $raw, $source ) : null;

				if( $tile === null ) {

					if( is_array( $raw ) === false )
						trigger_error( 'Dashboard tiles: '. $source. ' offers a tile that is no array and it is left out', E_USER_WARNING );

					continue;
				}

				if( array_key_exists( $tile['key'], $tiles ) === true ) {
					trigger_error( 'Dashboard tiles: '. $source. ' names the key \''. $tile['key']. '\' twice, the first one stays', E_USER_WARNING );
					continue;
				}

				$tiles[$tile['key']] = $tile;
			}

			return array_values( $tiles );
		}

		/**
		 *	One rich tile, as the Dashboard keeps it, or null where it has no valid key or label (named in a warning).
		 *	What a panel or a feature offers is a plain array:
		 *
		 *	  key       lower-case slug (/^[a-z][a-z0-9-]*$/), with the source the name of the tile, '<source>:<key>'
		 *	  label     the title
		 *	  count     the one number at the title, text (an int or float is cast, anything else dropped)
		 *	  kind      'stock' (the default) or 'todo' - something to do when the count is not 0
		 *	  action    { label, address }   more   { label, address }   - dropped whole without an address
		 *	  figures   at most FIGURES of { value, label }
		 *	  rows      at most ROWS of { label, hint, tail, mark, address }, a row has a label
		 *	  series    at most SERIES numbers; one entry that is no finite number drops the series
		 *	  options   { <slug>: { label, kind: 'bool'|'int', default, min, max } } - what the admin may set; min and max
		 *	            only with 'int'; a default that does not fit kind and range drops the option
		 *	            (for declared tiles only: summary() is handed no options, so the collector leaves out those of a panel's tile)
		 *	  perm      the permission its list requires (the collector checks it)
		 *
		 *	Text and key are told apart by field. Only the label of the tile, of 'action', of 'more', of a figure
		 *	and of an option may be a fill key - a string starting with '/', which the script resolves as Nino.adminUi.text() does. Every
		 *	value, count and field of 'rows' is literal text, whatever it starts with.
		 *	A string is kept only as valid UTF-8 and cut at a character: a row's label ROW_LABEL, its hint HINT, tail TAIL
		 *	and mark MARK, a figure's value and the count VALUE, any other label LABEL. A value that is no string
		 *	(a number for a count or a value excepted) is dropped. An address is kept only where it starts with '#', as
		 *	\Nino\AdminAddress::of() builds it. What is more than a limit is cut quietly, and what is not named is dropped.
		 *	The answer always has the same keys: count and action and more are null, the lists are empty, perm is ''
		 *	where there is none. Pure: no permission is checked here
		 *
		 *	@param		array 		$raw					What the panel or feature offers
		 *	@param		string		$source				Whom the tile is of, named in a warning
		 *
		 *	@return 	array|null								{ key, label, count, kind, action, more, figures, rows, series, options, perm }
		 */
		public static function tile( array $raw, string $source ): ?array {

			$key = $raw['key'] ?? null;

			if( is_string( $key ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $key ) !== 1 ) {
				trigger_error( 'Dashboard tiles: '. $source. ' offers a tile whose key is no lower-case slug and it is left out', E_USER_WARNING );
				return null;
			}

			$label = self::_text( $raw['label'] ?? null, self::LABEL );

			if( $label === null ) {
				trigger_error( 'Dashboard tiles: '. $source. ' offers the tile \''. $key. '\' without a label and it is left out', E_USER_WARNING );
				return null;
			}

			$figures = [];

			foreach( is_array( $raw['figures'] ?? null ) === true ? $raw['figures'] : [] as $figure ) {

				if( count( $figures ) >= self::FIGURES )
					break;

				$value = is_array( $figure ) === true ? self::_number( $figure['value'] ?? null ) : null;
				$name	 = is_array( $figure ) === true ? self::_text( $figure['label'] ?? null, self::LABEL ) : null;

				if( $value !== null && $name !== null )
					$figures[] = [ 'value' => $value, 'label' => $name ];
			}

			$rows = [];

			foreach( is_array( $raw['rows'] ?? null ) === true ? $raw['rows'] : [] as $row ) {

				if( count( $rows ) >= self::ROWS )
					break;

				$name = is_array( $row ) === true ? self::_text( $row['label'] ?? null, self::ROW_LABEL ) : null;

				if( $name === null )
					continue;

				$rows[] = [
					'label'		=> $name,
					'hint'		=> self::_text( $row['hint'] ?? null, self::HINT ) ?? '',
					'tail'		=> self::_text( $row['tail'] ?? null, self::TAIL ) ?? '',
					'mark'		=> self::_text( $row['mark'] ?? null, self::MARK ) ?? '',
					'address'	=> self::_address( $row['address'] ?? null ) ?? '',
				];
			}

			$series = [];

			if( is_array( $raw['series'] ?? null ) === true ) {

				$series = array_values( array_slice( $raw['series'], 0, self::SERIES ) );

				foreach( $series as $number )
					if( ( is_int( $number ) === false && is_float( $number ) === false ) || ( is_float( $number ) === true && is_finite( $number ) === false ) ) {
						$series = [];
						break;
					}
			}

			$perm = self::_text( $raw['perm'] ?? null, self::PERM );

			return [
				'key'			=> $key,
				'label'		=> $label,
				'count'		=> self::_number( $raw['count'] ?? null ),
				'kind'		=> ( $raw['kind'] ?? null ) === 'todo' ? 'todo' : 'stock',
				'action'	=> self::_link( $raw['action'] ?? null ),
				'more'		=> self::_link( $raw['more'] ?? null ),
				'figures'	=> $figures,
				'rows'		=> $rows,
				'series'	=> $series,
				'options'	=> self::_options( $raw['options'] ?? null ),
				'perm'		=> $perm ?? '',
			];
		}

		/**
		 *	A string as the tile keeps it: valid UTF-8, cut at a character, null where it is no string or is empty.
		 *	Nothing but a string passes - a number is cast by _number() alone
		 */
		private static function _text( mixed $value, int $length ): ?string {

			if( is_string( $value ) === false || $value === '' || mb_check_encoding( $value, 'UTF-8' ) === false )
				return null;

			return mb_substr( $value, 0, $length, 'UTF-8' );
		}

		/** A count or a value: text, from a string or a finite int or float; null for anything else */
		private static function _number( mixed $value ): ?string {

			if( ( is_int( $value ) === true ) || ( is_float( $value ) === true && is_finite( $value ) === true ) )
				return (string) $value;

			return self::_text( $value, self::VALUE );
		}

		/** An address the tile keeps: a string starting with '#' (what \Nino\AdminAddress::of() builds), else null */
		private static function _address( mixed $value ): ?string {
			return is_string( $value ) === true && str_starts_with( $value, '#' ) === true && mb_check_encoding( $value, 'UTF-8' ) === true ? $value : null;
		}

		/** An action or a more: { label, address }, null where either is missing */
		private static function _link( mixed $value ): ?array {

			if( is_array( $value ) === false )
				return null;

			$label		= self::_text( $value['label'] ?? null, self::LABEL );
			$address	= self::_address( $value['address'] ?? null );

			return $label === null || $address === null ? null : [ 'label' => $label, 'address' => $address ];
		}

		/** The options of a tile: slug => { label, kind, default[, min, max] }; one that does not fit is left out */
		private static function _options( mixed $value ): array {

			$options = [];

			foreach( is_array( $value ) === true ? $value : [] as $name => $option ) {

				$label = is_array( $option ) === true ? self::_text( $option['label'] ?? null, self::LABEL ) : null;

				if( is_string( $name ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) !== 1 || $label === null )
					continue;

				$kind		 = $option['kind'] ?? null;
				$default = $option['default'] ?? null;

				if( $kind === 'bool' && is_bool( $default ) === true ) {
					$options[$name] = [ 'label' => $label, 'kind' => 'bool', 'default' => $default ];
					continue;
				}

				if( $kind !== 'int' || is_int( $default ) === false )
					continue;

				// A min above the max has no default that fits both, and is dropped by the range check
				$min = $option['min'] ?? null;
				$max = $option['max'] ?? null;

				if( ( $min !== null && is_int( $min ) === false ) || ( $max !== null && is_int( $max ) === false )
					|| ( $min !== null && $default < $min ) || ( $max !== null && $default > $max ) )
					continue;

				$options[$name] = [ 'label' => $label, 'kind' => 'int', 'default' => $default ] + ( $min === null ? [] : [ 'min' => $min ] ) + ( $max === null ? [] : [ 'max' => $max ] );
			}

			return $options;
		}

		/**
		 *	Every tile the signed-in account may see, in a stable order: the tiles of the panels in the order of
		 *	allPanels() - of a panel the account may use, as its summary() offers them (see answerTiles()), each that names
		 *	a perm only with that right - then the declarations of the callbacks of TILES in the order they were registered,
		 *	each only with its right. The right is \Nino\Admin\Admin::permitted(), the check guardPerm() makes. Reads no data
		 *	of a declared tile: a panel's summary() is what a panel offers and holds its tiles.
		 *
		 *	Each entry names the right the tile asks, 'perm' - the perm of a declared tile, the perm of a tile of a panel, else
		 *	the perm of the panel ('' where it has none) - and the tile it stands in for, 'replaces' ('' for none)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { name, label, kind, options, perm, replaces }, ... ], name being '<source>:<key>'
		 */
		public static function offer( array &$appData ): array {

			$panels		= \Nino\Admin\Admin::allPanels( $appData );
			$cache		= [];
			$offered	= [];

			foreach( $panels as $uri => $panel )
				if( self::_panelOffers( $appData, $panel ) === true )
					foreach( self::_panelTiles( $appData, $panel, $cache ) as $tile )
						if( $tile['perm'] === '' || \Nino\Admin\Admin::permitted( $appData, $tile['perm'] ) === true )
							$offered[] = self::_entry( $panel['uri']. ':'. $tile['key'], $tile, $tile['perm'] !== '' ? $tile['perm'] : $panel['perm'], '' );

			$declared	= self::_declared( $appData, $panels );
			$replaced	= self::_replaced( $appData, $declared );

			foreach( $declared as $name => $declaration )
				if( array_key_exists( $name, $replaced ) === false && \Nino\Admin\Admin::permitted( $appData, $declaration['perm'] ) === true )
					$offered[] = self::_entry( $name, $declaration, $declaration['perm'], $declaration['replaces'] );

			return $offered;
		}

		/**
		 *	Every tile this website has, whatever the signed-in account may see - a list for a feature that lets an
		 *	administrator choose the tiles of another account, which asks it behind a right of its own: there is no
		 *	action of the Dashboard for it, since an account with no right of the tiles would be sent the title of all
		 *	of them. The order of offer(): the tiles of the panels in the order of allPanels() that have a summary(), then
		 *	the declarations, the ones that are replaced among them. Each is { name, label, kind, options, perm, panel,
		 *	replaces }: 'perm' as offer() names it, 'panel' the uri of the screen whose use the tile asks ('' for a declared
		 *	tile, which asks only its perm), 'replaces' the tile it stands in for ('' for none).
		 *
		 *	The tiles of a panel are those its summary() gives the signed-in account, whether or not the account may use the panel; a
		 *	panel whose summary() offers nothing to this account (Users, for an account that may not manage accounts) has no tile
		 *	in the answer, so the catalogue may leave out tiles of such a panel, and a caller deals with a stored tile it does not
		 *	know. The declarations are all there, with no filter by right. The account is never changed. No data of a declared tile is
		 *	read. summary() runs once for each call, as it does in offer() - for the panels the account may use there, for every
		 *	panel here - and nothing is cached. With every feature of the catalogue on (19 panels that have a summary(), 35 tiles) a call took 19 ms on the
		 *	command line, offer() 20 ms. A summary() that throws offers none, named in a warning
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { name, label, kind, options, perm, panel, replaces }, ... ]
		 */
		public static function catalogue( array &$appData ): array {

			$panels	= \Nino\Admin\Admin::allPanels( $appData );
			$cache	= [];
			$all		= [];

			foreach( $panels as $panel )
				if( method_exists( $panel['class'], 'summary' ) === true )
					foreach( self::_panelTiles( $appData, $panel, $cache ) as $tile )
						$all[] = self::_entry( $panel['uri']. ':'. $tile['key'], $tile, $tile['perm'] !== '' ? $tile['perm'] : $panel['perm'], '', $panel['uri'] );

			foreach( self::_declared( $appData, $panels ) as $name => $declaration )
				$all[] = self::_entry( $name, $declaration, $declaration['perm'], $declaration['replaces'], '' );

			return $all;
		}

		/**
		 *	Which tile stands in for which: the name of a tile that is replaced => the name of the tile that replaces it, for
		 *	every declaration that names one and whatever the account may see (offer() and tiles() leave out a replaced
		 *	tile only for an account that holds the right of the replacing one). Only the declarations are asked, so no summary()
		 *	of a panel runs: 0.2 ms on the site of catalogue(), for a call on every page
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ replaced name => replacing name ]
		 */
		public static function replacements( array &$appData ): array {

			$replacements = [];

			foreach( self::_declared( $appData, \Nino\Admin\Admin::allPanels( $appData ) ) as $name => $declaration )
				if( $declaration['replaces'] !== '' )
					$replacements[$declaration['replaces']] = (string) $name;

			return $replacements;
		}

		/**
		 *	One entry of offer() and catalogue(): the tile as a person chooses it, with the right it asks and the tile it
		 *	replaces; $panel, where there is one, the uri of the screen it asks, which stands before 'replaces'
		 */
		private static function _entry( string $name, array $tile, string $perm, string $replaces, ?string $panel = null ): array {

			return [ 'name' => $name, 'label' => $tile['label'], 'kind' => $tile['kind'], 'options' => $tile['options'], 'perm' => $perm ]
				+ ( $panel === null ? [] : [ 'panel' => $panel ] ) + [ 'replaces' => $replaces ];
		}

		/**
		 *	The data of the tiles a browser asks for, as the account that is signed in may see them. $asked is untrusted:
		 *	a list of { name, options } of any type, and what is no such entry is passed over. At most ASKED different names
		 *	are read, in the order they were asked; a name asked twice is one, and an empty one or one of more than NAME bytes is no name
		 *	(it is passed over and counts toward nothing).
		 *
		 *	A name the account may not see - its right is not held, or its panel may not be opened - answers exactly as a name
		 *	that does not exist: it is left out, with no line in the log, and no data of it is read (a declared tile's data()
		 *	only after its right is checked, a panel's summary() only of a panel the account may use). Options are the ones the
		 *	tile declares: a bool must be a bool, an int an int within min and max, and anything else is the default.
		 *
		 *	The call is given BUDGET seconds (measured with hrtime) from its start: once they are spent, every name not yet read
		 *	is left out, named in one warning. A declared tile whose data() throws (a \Nino\Failure passes) or answers no list is
		 *	named in a warning and left out, and the others stand; null is nothing to show. An address of a tile - the action,
		 *	the more, a row's - to a panel the account may not open is dropped: a row stays without it, an action or a more goes
		 *	whole
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$asked				[ { name, options }, ... ]
		 *
		 *	@return 	array										[ name => tile as tile() keeps it, with 'name' first ], in the order asked
		 */
		public static function tiles( array &$appData, array $asked ): array {

			$started	= hrtime( true );
			$panels		= \Nino\Admin\Admin::allPanels( $appData );
			$wanted		= [];

			foreach( $asked as $entry ) {

				if( count( $wanted ) >= self::ASKED )
					break;

				$name = is_array( $entry ) === true ? ( $entry['name'] ?? null ) : null;

				if( is_string( $name ) === false || $name === '' || strlen( $name ) > self::NAME || array_key_exists( $name, $wanted ) === true )
					continue;

				$wanted[$name] = is_array( $entry['options'] ?? null ) === true ? $entry['options'] : [];
			}

			$declared	= self::_declared( $appData, $panels );
			$replaced	= self::_replaced( $appData, $declared );
			$cache		= [];
			$opens		= [];
			$answer		= [];
			$left			= [];

			// The panel an address opens is the first part after the #; one the account may not open, or none, is no address for it
			$mayOpen = static function( string $address ) use ( &$appData, $panels, &$opens ): bool {

				if( preg_match( '/^#([^\/]+)/D', $address, $found ) !== 1 )
					return false;

				return $opens[$found[1]] ??= array_key_exists( $found[1], $panels ) === true && \Nino\Admin\Admin::mayUse( $appData, $panels[$found[1]] ) === true;
			};

			foreach( $wanted as $name => $given ) {

				$name = (string) $name;

				if( $left !== [] || ( hrtime( true ) - $started ) / 1e9 > self::BUDGET ) {
					$left[] = $name;
					continue;
				}

				$tile = null;

				if( array_key_exists( $name, $replaced ) === true )
					$tile = null;
				elseif( array_key_exists( $name, $declared ) === true ) {

					if( \Nino\Admin\Admin::permitted( $appData, $declared[$name]['perm'] ) === true )
						$tile = self::_data( $appData, $name, $declared[$name], $given );
				}
				else {

					$at			= strrpos( $name, ':' );
					$panel	= $at === false ? null : ( $panels[substr( $name, 0, $at )] ?? null );

					if( $panel !== null && self::_panelOffers( $appData, $panel ) === true )
						foreach( self::_panelTiles( $appData, $panel, $cache ) as $candidate )
							if( $candidate['key'] === substr( $name, $at + 1 ) ) {

								if( $candidate['perm'] === '' || \Nino\Admin\Admin::permitted( $appData, $candidate['perm'] ) === true )
									$tile = $candidate;

								break;
							}
				}

				if( $tile === null )
					continue;

				foreach( [ 'action', 'more' ] as $link )
					if( $tile[$link] !== null && $mayOpen( $tile[$link]['address'] ) === false )
						$tile[$link] = null;

				foreach( $tile['rows'] as $index => $row )
					if( $row['address'] !== '' && $mayOpen( $row['address'] ) === false )
						$tile['rows'][$index]['address'] = '';

				$answer[$name] = [ 'name' => $name ] + $tile;
			}

			if( $left !== [] )
				trigger_error( 'Dashboard tiles: the time of '. self::BUDGET. ' s for one call is spent, the tiles not read are left out: '
					. implode( ', ', array_map( static fn( string $name ): string => preg_replace( '/[^A-Za-z0-9:_\/-]/', '?', $name ) ?? '', $left ) ), E_USER_WARNING );

			return $answer;
		}

		/** Whether a panel is asked for tiles: it has a summary() and the account may use it */
		private static function _panelOffers( array &$appData, array $panel ): bool {
			return method_exists( $panel['class'], 'summary' ) === true && \Nino\Admin\Admin::mayUse( $appData, $panel ) === true;
		}

		/**
		 *	The tiles one panel offers, as answerTiles() makes them; its summary() is called once for each call of the collector
		 *	($cache holds the answer), with no options: summary() takes none. One that throws (not a \Nino\Failure) offers none,
		 *	named in a warning
		 */
		private static function _panelTiles( array &$appData, array $panel, array &$cache ): array {

			if( array_key_exists( $panel['uri'], $cache ) === true )
				return $cache[$panel['uri']];

			$cache[$panel['uri']] = [];

			try {
				$answer = $panel['class']::summary( $appData );
			}
			catch( \Nino\Failure $failure ) {
				throw $failure;
			}
			catch( \Throwable $error ) {
				trigger_error( 'Dashboard tiles: the summary of '. $panel['uri']. ' threw '. get_class( $error ). ' and its tiles are left out', E_USER_WARNING );
				return [];
			}

			// summary() is handed no options, so the ones a panel's tile declares can never reach it: they are left out here
			return $cache[$panel['uri']] = is_array( $answer ) === true
				? array_map( static fn( array $tile ): array => array_merge( $tile, [ 'options' => [] ] ), self::answerTiles( $answer, $panel['uri'] ) ) : [];
		}

		/**
		 *	The tiles of the kernel the account does not see because a declared tile stands in for them: the ones whose replacing tile
		 *	it holds the right of. An account without that right keeps the tile of the kernel
		 */
		private static function _replaced( array &$appData, array $declared ): array {

			$replaced = [];

			foreach( $declared as $declaration )
				if( $declaration['replaces'] !== '' && \Nino\Admin\Admin::permitted( $appData, $declaration['perm'] ) === true )
					$replaced[$declaration['replaces']] = true;

			return $replaced;
		}

		/**
		 *	The data of one declared tile, as tile() keeps it, or null: the options chosen, data() called - the right is the
		 *	caller's to have checked - and its answer taken. The declaration's key, label, kind, options and perm win over what
		 *	the answer says; the fields of the answer that are no data of a tile are ignored
		 */
		private static function _data( array &$appData, string $name, array $declaration, array $given ): ?array {

			$options = [];

			foreach( $declaration['options'] as $option => $rule ) {

				$value = $given[$option] ?? null;

				if( $rule['kind'] === 'bool' )
					$options[$option] = is_bool( $value ) === true ? $value : $rule['default'];
				else
					$options[$option] = is_int( $value ) === true && $value >= ( $rule['min'] ?? PHP_INT_MIN ) && $value <= ( $rule['max'] ?? PHP_INT_MAX ) ? $value : $rule['default'];
			}

			try {
				$answer = call_user_func_array( $declaration['data'], [ &$appData, $options ] );
			}
			catch( \Nino\Failure $failure ) {
				throw $failure;
			}
			catch( \Throwable $error ) {
				trigger_error( 'Dashboard tiles: the data of \''. $name. '\' threw '. get_class( $error ). ' and the tile is left out', E_USER_WARNING );
				return null;
			}

			if( $answer === null )
				return null;

			if( is_array( $answer ) === false ) {
				trigger_error( 'Dashboard tiles: the data of \''. $name. '\' answered '. gettype( $answer ). ', not a list, and the tile is left out', E_USER_WARNING );
				return null;
			}

			return self::tile( array_intersect_key( $declaration, [ 'key' => 1, 'label' => 1, 'kind' => 1, 'options' => 1, 'perm' => 1 ] )
				+ array_intersect_key( $answer, [ 'count' => 1, 'action' => 1, 'figures' => 1, 'rows' => 1, 'more' => 1, 'series' => 1 ] ), $declaration['source'] );
		}

		/**
		 *	The tiles the modules of the kernel (KERNEL) and the callbacks of TILES declare, name => tile as tile() keeps it, with
		 *	the 'source' and the 'data', the kernel's first. Every one is handed the declarations so far and asked on its own, as
		 *	_head() does: one that throws (a \Nino\Failure passes) or answers no list is named in a warning and its answer dropped.
		 *	A declaration is left out, named in a warning, where its name is no '<source>:<key>' of two lower-case slugs, its source
		 *	is a panel's uri (the tiles of a panel are the panel's; only the panel of a KERNEL module names its own uri as the
		 *	source of its tiles, 'elements:posts'), it is no array, its perm is no string or
		 *	empty, its data is no callable or tile() refuses it. A name that is taken stays with the first. The optional 'replaces' of
		 *	a declaration is kept (as a name, '' for none) only where it is a tile a KERNEL module declared and no earlier declaration
		 *	replaces; any other is named in a warning and ignored, the declaration stays. offer() and tiles() leave the replaced tile out
		 *	for an account that holds the perm of the replacer (see _replaced())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$panels				allPanels()
		 *
		 *	@return 	array
		 */
		private static function _declared( array &$appData, array $panels ): array {

			$declared		= [];
			$callbacks	= [];
			$kernel			= [];

			foreach( self::KERNEL as $uri => $class )
				if( ( $panels[$uri]['class'] ?? '' ) === $class && method_exists( $class, 'dashboardTiles' ) === true )
					$callbacks[] = [ [ $class, 'dashboardTiles' ], $uri ];

			foreach( \Nino\Callbacks::registered( $appData, self::TILES ) as $callback )
				$callbacks[] = [ $callback, '' ];

			foreach( $callbacks as [ $callback, $own ] ) {

				$handed = $declared;

				try {
					$answer = call_user_func_array( $callback, [ &$appData, $handed ] ) ?? $handed;
				}
				catch( \Nino\Failure $failure ) {
					throw $failure;
				}
				catch( \Throwable $error ) {
					trigger_error( 'Dashboard tiles: a callback threw '. get_class( $error ). ' and its tiles are dropped', E_USER_WARNING );
					continue;
				}

				if( is_array( $answer ) === false ) {
					trigger_error( 'Dashboard tiles: a callback answered '. gettype( $answer ). ', not a list of tiles, and its answer is dropped', E_USER_WARNING );
					continue;
				}

				foreach( $answer as $name => $declaration ) {

					if( array_key_exists( $name, $declared ) === true ) {

						if( $declared[$name] !== $declaration )
							trigger_error( 'Dashboard tiles: the name \''. $name. '\' is taken, the first one stays', E_USER_WARNING );

						continue;
					}

					if( is_string( $name ) === false || preg_match( '/^([a-z][a-z0-9-]*):([a-z][a-z0-9-]*)$/D', $name, $parts ) !== 1 ) {
						trigger_error( 'Dashboard tiles: a tile needs \'<source>:<key>\' of two lower-case slugs for a name, \''. ( is_string( $name ) === true ? $name : gettype( $name ) ). '\' is left out', E_USER_WARNING );
						continue;
					}

					if( $parts[1] !== $own && array_key_exists( $parts[1], $panels ) === true ) {
						trigger_error( 'Dashboard tiles: the source of \''. $name. '\' is the uri of a panel, whose tiles the panel offers, and the tile is left out', E_USER_WARNING );
						continue;
					}

					if( is_array( $declaration ) === false || is_string( $declaration['perm'] ?? null ) === false || $declaration['perm'] === '' ) {
						trigger_error( 'Dashboard tiles: \''. $name. '\' needs a declaration with a perm and is left out', E_USER_WARNING );
						continue;
					}

					if( is_callable( $declaration['data'] ?? null ) === false ) {
						trigger_error( 'Dashboard tiles: \''. $name. '\' needs a data that is callable and is left out', E_USER_WARNING );
						continue;
					}

					$tile = self::tile( [ 'key' => $parts[2] ] + $declaration, $parts[1] );

					if( $tile === null )
						continue;

					// 'replaces' names a tile of the kernel (one a KERNEL panel declared, so one that is in $declared already) that
					// this tile stands in for; the first declaration to name it keeps it. Anything else is named and ignored
					$replaces = '';

					if( array_key_exists( 'replaces', $declaration ) === true ) {

						if( is_string( $declaration['replaces'] ) === false || in_array( $declaration['replaces'], $kernel, true ) === false )
							trigger_error( 'Dashboard tiles: \''. $name. '\' replaces a tile that is no tile of the kernel and the field is ignored', E_USER_WARNING );
						elseif( in_array( $declaration['replaces'], array_column( $declared, 'replaces' ), true ) === true )
							trigger_error( 'Dashboard tiles: \''. $declaration['replaces']. '\' is replaced by another tile already and the field of \''. $name. '\' is ignored', E_USER_WARNING );
						else
							$replaces = $declaration['replaces'];
					}

					$declared[$name] = $tile + [ 'source' => $parts[1], 'data' => $declaration['data'], 'replaces' => $replaces ];

					if( $own !== '' )
						$kernel[] = $name;
				}
			}

			return $declared;
		}

		/**
		 *	What needs attention, as data: the notices the Dashboard draws as what is to do, in
		 *	their order, each { key, text, values, link } - the fill key of its sentence, what
		 *	fills its %s in order, the #panel it leads to ('' for none) and a key that names it
		 *	for as long as it is the same finding ('mail', 'untranslated:<locale>', 'legal-<kind>:<hash of its values>'):
		 *	the numbers a notice counts are no part of it, so a count that moves is the one finding.
		 *	apiSummary() answers these, and nothing else in the kernel works notices out.
		 *
		 *	By default what the account that is signed in may see: mail that fails is for everybody,
		 *	a cron job of the outbox that does not run for one that may change the configuration,
		 *	texts still to translate for one that may open the Text panel, what is wrong with the
		 *	legal texts for one that may edit elements. $everyone leaves those questions out,
		 *	for a caller that answers to no account - a feature that reports to the owner of the
		 *	site - and has decided on its own who may read the answer. Reads only, writes nothing
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$everyone			Every notice, whatever the signed-in account may open
		 *
		 *	@return 	array										[ [ 'key', 'text', 'values', 'link' ], ... ]
		 */
		public static function notices( array &$appData, bool $everyone = false ): array {

			$notices	= [];
			$failure	= \Nino\Mail::failure( $appData );

			// A feature that is switched on and not installed - the project had it when the kernel delivered it - draws nothing and is said first,
			// before the notices it causes (the pages of the legal texts that no menu draws): the Features panel has the same sentence
			if( class_exists( '\\Nino\\Modules\\Features\\Admin' ) === true && ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Features\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Features::missing( $appData ) as $name )
					$notices[] = [ 'key' => 'feature-missing:'. $name, 'text' => '/_admin/dashboard/notice/feature-missing', 'values' => [ $name ], 'link' => \Nino\AdminAddress::of( 'features' ) ];

			if( $failure !== null )
				$notices[] = [ 'key' => 'mail', 'text' => '/_admin/dashboard/notice/mail', 'values' => [ $failure['since'], (string) $failure['count'] ], 'link' => '' ];

			// The outbox has been used and the command of the cron job has not been seen for a while (or ever): mails wait for a visitor, and a
			// round mail goes out only with the command. The line to put in the crontab names a path of the server, which is the business of
			// whoever may change the configuration. The outbox counts as used from the secret it makes with its first mail
			if( class_exists( '\\Nino\\Modules\\Config\\Admin' ) === true && ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Config\Admin::MANAGE_PERM ) === true )
				&& is_file( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) ) === true ) {

				$last = \Nino\Mail::cron( $appData );

				if( $last === null )
					$notices[] = [ 'key' => 'mail-cron', 'text' => '/_admin/dashboard/notice/mail-cron-never', 'values' => [ self::_cronEntry() ], 'link' => '' ];
				else if( \Nino\MailQueue::now( $appData ) - $last > \Nino\Mail::CRON_STALE )
					$notices[] = [ 'key' => 'mail-cron', 'text' => '/_admin/dashboard/notice/mail-cron', 'values' => [ date( 'Y-m-d H:i', $last ), self::_cronEntry() ], 'link' => '' ];
			}

			if( class_exists( '\\Nino\\Modules\\Text\\Admin' ) === true
				&& ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Text\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Modules\Text\Admin::untranslatedCounts( $appData ) as $locale => $count )
					$notices[] = [ 'key' => 'untranslated:'. $locale, 'text' => '/_admin/dashboard/notice/untranslated', 'values' => [ (string) $count, (string) $locale ], 'link' => \Nino\AdminAddress::of( 'text' ) ];

			// What is wrong with the imprint and the privacy policy - a placeholder
			// with no value, a language without a path, a page in no menu - is the
			// business of whoever may edit elements, and only the module knows. At
			// most eight lines (see \Nino\Modules\Legal::notices(), which has
			// none where the module is not active). Read for the dashboard, and
			// for a feature that reports them after a page request - never by
			// the page request itself
			if( class_exists( '\\Nino\\Modules\\Legal' ) === true && class_exists( '\\Nino\\Modules\\Elements\\Admin' ) === true
				&& ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Elements\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Modules\Legal::notices( $appData ) as $notice ) {

					$kind = basename( (string) $notice['text'] );

					// "and n more" counts, and a count is no part of a name
					$notices[] = [ 'key' => $kind === 'legal-more' ? $kind : $kind. ':'. substr( sha1( (string) json_encode( $notice['values'] ) ), 0, 10 ) ] + $notice;
				}

			return $notices;
		}

		/**
		 *	The line of the crontab that runs the command of the outbox of this installation: every minute, with the directories that the
		 *	entry point of the project names (they are defined from the environment of the command, see deliver.php) and the command of the
		 *	kernel that is running. 'php' stands for the binary - under php-fpm PHP_BINARY is no command line binary. A crontab reads a
		 *	percent sign as a line feed, whatever the quotes round it, so each one is written \% ; a path with a control character or a
		 *	backslash in it cannot be written in one line, and the line of the manual stands in its place
		 *
		 *	@return 	string
		 */
		private static function _cronEntry(): string {

			$command		= dirname( __DIR__, 5 ). '/_nino/Nino/MailQueue/deliver.php';
			$directories	= [];

			foreach( [ 'NINO_PRIVATE_DIR', 'NINO_CONFIG_DIR', 'NINO_APP_DIR', 'NINO_FEATURES_DIR' ] as $name )
				if( defined( $name ) === true && is_string( constant( $name ) ) === true && constant( $name ) !== '' )
					$directories[$name] = (string) constant( $name );

			if( preg_match( '/[\x00-\x1F\x7F\\\\]/', implode( ' ', array_merge( [ $command ], $directories ) ) ) === 1 )
				return '* * * * * php /path/to/site/_nino/Nino/MailQueue/deliver.php';

			$quote	= static fn( string $value ): string => preg_match( '~^[A-Za-z0-9_./@:+-]+$~D', $value ) === 1 ? $value : escapeshellarg( $value );
			$line		= '* * * * * ';

			foreach( $directories as $name => $value )
				$line .= $name. '='. $quote( $value ). ' ';

			return str_replace( '%', '\\%', $line. 'php '. $quote( $command ) );
		}

		/**
		 *	One notice as a sentence in a language - the words of this module's own text/<locale>.php
		 *	with the values in place of the %s, in order, as the Dashboard's script sets them.
		 *	For a caller that has no workbench session to read the words from: a mail, say. A language
		 *	the module has no file for is said in English, and so is a notice whose text the file lacks;
		 *	one that no file has is the empty string. Plain text, never markup
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$notice				One of notices()
		 *	@param		string		$locale				A language of the site, eg. 'de_DE'
		 *
		 *	@return 	string
		 */
		public static function sentence( array &$appData, array $notice, string $locale ): string {

			$key = '[['. (string) ( $notice['text'] ?? '' ). ']]';
			$sentence = '';

			foreach( preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $locale ) === 1 ? [ $locale, 'en_US' ] : [ 'en_US' ] as $language ) {

				$file = dirname( __DIR__ ). '/text/'. $language. '.php';
				$words = is_file( $file ) === true ? include $file : [];

				if( is_array( $words ) === true && is_string( $words[$key] ?? null ) === true && $words[$key] !== '' ) {
					$sentence = $words[$key];
					break;
				}
			}

			// From where the last value ended: a value that holds a %s is text, not a place
			$from = 0;

			foreach( (array) ( $notice['values'] ?? [] ) as $value ) {

				$at = strpos( $sentence, '%s', $from );

				if( $at === false )
					break;

				$sentence	= substr_replace( $sentence, (string) $value, $at, 2 );
				$from			= $at + strlen( (string) $value );
			}

			return $sentence;
		}

		/**
		 *	The row of the state of the website at the top of Operations: a cell is { key, label, value, state, address } - a word, what it is
		 *	at present, one of STATES ('ok' is calm, 'warn' asks for attention, 'none' is no judgement) and the #address of the screen that deals with
		 *	it. A cell is for an account that may open its target only: the right is the one of the screen, and an account with none of them is
		 *	sent no row. The kernel brings six, in this order: backup, mail (the delivery of mail), outbox (the cron job of the outbox, where the
		 *	outbox is used), maintenance, mode and updates. A cell of a module that is not there is left out. Reads only what is on the disk: the
		 *	updates are what the catalogue last fetched left (\Nino\Catalogue::cached()), and nothing is fetched here
		 *
		 *	Every callback of STATE is handed the cells so far - the ones this account may see, with the 'perm' of each - and asked on its own;
		 *	what it answers is taken cell by cell. A cell of a feature is key => { label, value, state, address, perm }: the key a lower-case slug
		 *	that no cell of the kernel has, a label and a value (a fill key or text, at most LABEL and VALUE characters), a state of STATES, an
		 *	address that starts with '#' and a perm - the right the account needs to see the cell, which is checked here. A cell that is not so is
		 *	named in a warning and left out, so is a callback that throws or answers no list; the cells of a feature beyond CELLS (counting those the account may see) are cut. A key
		 *	that is taken stays with the one that had it first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { key, label, value, state, address[, values, moments] }, ... ]; 'values' fill the %s of the value, in order, and are moments (a date, a time) where 'moments' is true
		 */
		private static function _state( array &$appData ): array {

			$cells = [];

			foreach( [ '_backupCell', '_mailCell', '_outboxCell', '_maintenanceCell', '_modeCell', '_updatesCell' ] as $make ) {

				$cell = self::$make( $appData );

				if( $cell !== null )
					$cells[$cell['key']] = $cell;
			}

			$offered = 0;
			$cut = false;

			foreach( \Nino\Callbacks::registered( $appData, self::STATE ) as $callback ) {

				$handed = $cells;

				try {
					$answer = call_user_func_array( $callback, [ &$appData, &$handed ] ) ?? $handed;
				}
				// What ends a request ends this one: a callback that drops its cells is no callback that ends it
				catch( \Nino\Failure $failure ) {
					throw $failure;
				}
				catch( \Throwable $error ) {
					trigger_error( 'Dashboard state: a callback threw '. get_class( $error ). ' and its cells are dropped', E_USER_WARNING );
					continue;
				}

				if( is_array( $answer ) === false ) {
					trigger_error( 'Dashboard state: a callback answered '. gettype( $answer ). ', not a list of cells, and its answer is dropped', E_USER_WARNING );
					continue;
				}

				foreach( $answer as $key => $raw ) {

					if( array_key_exists( $key, $cells ) === true ) {

						if( $cells[$key] !== $raw )
							trigger_error( 'Dashboard state: the cell \''. $key. '\' is taken, the first one stays', E_USER_WARNING );

						continue;
					}

					if( in_array( $key, self::CELL_KEYS, true ) === true ) {
						trigger_error( 'Dashboard state: the cell \''. $key. '\' is the kernel\'s, the cell of a feature is left out', E_USER_WARNING );
						continue;
					}

					$cell = self::_featureCell( $key, $raw );

					if( $cell === null )
						continue;

					// Only the cells the account may see count: one it cannot see takes no place from one it can
					if( \Nino\Admin\Admin::permitted( $appData, $cell['perm'] ) === false )
						continue;

					if( $offered >= self::CELLS ) {

						if( $cut === false )
							trigger_error( 'Dashboard state: features offer more than '. self::CELLS. ' cells and the rest is cut', E_USER_WARNING );

						$cut = true;
						continue;
					}

					$offered++;
					$cells[$key] = $cell;
				}
			}

			return array_values( array_map( static fn( array $cell ): array => array_diff_key( $cell, [ 'perm' => true ] ), $cells ) );
		}

		/**
		 *	The cell a feature offers, as _state() keeps it, or null where it is none (named in a warning)
		 *
		 *	@param		mixed			$key					The key the callback answered it under
		 *	@param		mixed			$raw					What it answered
		 *
		 *	@return 	array|null								{ key, label, value, state, address, perm }
		 */
		private static function _featureCell( mixed $key, mixed $raw ): ?array {

			if( is_string( $key ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $key ) !== 1 ) {
				trigger_error( 'Dashboard state: a cell needs a lower-case slug for a key, \''. ( is_string( $key ) === true ? $key : gettype( $key ) ). '\' is left out', E_USER_WARNING );
				return null;
			}

			$label		= is_array( $raw ) === true ? self::_text( $raw['label'] ?? null, self::LABEL ) : null;
			$value		= is_array( $raw ) === true ? self::_number( $raw['value'] ?? null ) : null;
			$state		= is_array( $raw ) === true && in_array( $raw['state'] ?? null, self::STATES, true ) === true ? $raw['state'] : null;
			$address	= is_array( $raw ) === true ? self::_address( $raw['address'] ?? null ) : null;
			$perm			= is_array( $raw ) === true ? self::_text( $raw['perm'] ?? null, self::PERM ) : null;

			if( $label === null || $value === null || $state === null || $address === null || $perm === null ) {
				trigger_error( 'Dashboard state: the cell \''. $key. '\' needs a label, a value, a state (one of '. implode( ', ', self::STATES ). '), an address that starts with # and a perm, and is left out', E_USER_WARNING );
				return null;
			}

			return [ 'key' => $key, 'label' => $label, 'value' => $value, 'state' => $state, 'address' => $address, 'perm' => $perm ];
		}

		/** One cell of the kernel: its words are fill keys of this module, put together from the word under the state words of its text files */
		private static function _cell( string $key, string $value, string $state, string $address, string $perm, array $values = [], bool $moments = false ): array {

			$words = '/_admin/dashboard/';

			return [ 'key' => $key, 'label' => $words. 'state/'. $key, 'value' => $words. 'state/'. $value, 'state' => $state, 'address' => $address, 'perm' => $perm ]
				+ ( $values !== [] ? [ 'values' => $values, 'moments' => $moments ] : [] );
		}

		/**
		 *	The screen a kernel cell leads to, where the account has it: one of the panels of the project (a module that is off has none) that the account may use.
		 *	The right of the cell is the right of that screen
		 *
		 *	@return 	array|null								The panel, or null
		 */
		private static function _screen( array &$appData, string $uri ): ?array {

			$panel = \Nino\Admin\Admin::allPanels( $appData )[$uri] ?? null;

			return $panel !== null && \Nino\Admin\Admin::mayUse( $appData, $panel ) === true ? $panel : null;
		}

		/** The last backup, or what is wrong with the one of today: a run that was cut short, a day with no backup, one that lacks files - or no backup at all, or none for BACKUP_DAYS days */
		private static function _backupCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'backups' );

			if( $panel === null || class_exists( '\\Nino\\Modules\\Backups' ) === false )
				return null;

			$perm		= $panel['perm'];
			$to			= \Nino\AdminAddress::of( 'backups' );
			$date		= \Nino\Modules\Backups::lastDate( $appData );

			if( \Nino\Modules\Backups::stopped( $appData ) !== null )
				return self::_cell( 'backup', 'backup-stopped', 'warn', $to, $perm );

			if( \Nino\Modules\Backups::missed( $appData ) !== null )
				return self::_cell( 'backup', 'backup-missed', 'warn', $to, $perm );

			if( \Nino\Modules\Backups::lacking( $appData ) !== null )
				return self::_cell( 'backup', 'backup-lacking', 'warn', $to, $perm );

			if( $date === null )
				return self::_cell( 'backup', 'backup-none', 'warn', $to, $perm );

			// The day is the one the Backups module works with, which a test may fix
			$today = (string) ( $appData['./nino/backups/today'] ?? date( 'Y-m-d' ) );

			if( ( strtotime( $today ) - strtotime( $date ) ) / 86400 > self::BACKUP_DAYS )
				return self::_cell( 'backup', 'backup-old', 'warn', $to, $perm, [ $date ], true );

			return self::_cell( 'backup', 'date', 'ok', $to, $perm, [ $date ], true );
		}

		/** Whether mail goes out: the record of the failed calls the notice 'mail' is made from */
		private static function _mailCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'config' );

			if( $panel === null )
				return null;

			$perm			= $panel['perm'];
			$to				= \Nino\AdminAddress::of( 'config' );
			$failure	= \Nino\Mail::failure( $appData );

			return $failure === null ? self::_cell( 'mail', 'running', 'ok', $to, $perm ) : self::_cell( 'mail', 'mail-failing', 'warn', $to, $perm, [ $failure['since'] ], true );
		}

		/** The cron job of the outbox, where the outbox is used: the rule of the notice 'mail-cron' - the secret it makes with its first mail is there - and the same two states */
		private static function _outboxCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'config' );

			if( $panel === null || is_file( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) ) === false )
				return null;

			$perm	= $panel['perm'];
			$to		= \Nino\AdminAddress::of( 'config' );
			$last	= \Nino\Mail::cron( $appData );

			if( $last === null )
				return self::_cell( 'outbox', 'outbox-never', 'warn', $to, $perm );

			if( \Nino\MailQueue::now( $appData ) - $last > \Nino\Mail::CRON_STALE )
				return self::_cell( 'outbox', 'outbox-stale', 'warn', $to, $perm, [ date( 'Y-m-d H:i', $last ) ], true );

			return self::_cell( 'outbox', 'running', 'ok', $to, $perm );
		}

		/** Whether the website shows its maintenance page: nothing to judge while it is off */
		private static function _maintenanceCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'maintenance' );

			if( $panel === null )
				return null;

			$on = ( $appData['/nino/maintenance/status'] ?? false ) === true;

			return self::_cell( 'maintenance', $on === true ? 'on' : 'off', $on === true ? 'warn' : 'none', \Nino\AdminAddress::of( 'maintenance' ), $panel['perm'] );
		}

		/** The mode of the website, as the shell tells it (data-mode): one of the two, whatever a hand-edited config holds */
		private static function _modeCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'config' );

			if( $panel === null )
				return null;

			return self::_cell( 'mode', ( $appData['/nino/mode'] ?? '' ) === 'development' ? 'development' : 'production', 'none', \Nino\AdminAddress::of( 'config' ), $panel['perm'] );
		}

		/**
		 *	The updates of the features the catalogue offers, from the copy the Features panel last fetched - never fetched from here, so a
		 *	website that has not asked for the catalogue yet is 'not checked' and no state
		 */
		private static function _updatesCell( array &$appData ): ?array {

			$panel = self::_screen( $appData, 'features' );

			if( $panel === null || class_exists( '\\Nino\\Catalogue' ) === false )
				return null;

			$perm			= $panel['perm'];
			$to				= \Nino\AdminAddress::of( 'features' );
			$catalogue = \Nino\Catalogue::cached( $appData );

			if( $catalogue === null )
				return self::_cell( 'updates', 'unchecked', 'none', $to, $perm );

			$upgrades = count( array_filter( \Nino\Catalogue::offers( $appData, $catalogue, \Nino\Packages::FEATURE ), static fn( array $offer ): bool => $offer['state'] === 'upgrade' ) );

			return $upgrades === 0 ? self::_cell( 'updates', 'current', 'ok', $to, $perm ) : self::_cell( 'updates', 'upgrades', 'warn', $to, $perm, [ (string) $upgrades ] );
		}

		/**
		 *	The areas of the head: every callback of HEAD is handed the areas so far and
		 *	asked on its own, and what it answers is taken area by area. A callback is a
		 *	feature's code and must not take the Dashboard down: one that throws, or
		 *	answers no list, is named and its answer dropped, the areas of the others stay;
		 *	an entry whose name is no lower-case slug or whose data is no array is named
		 *	and left out; a name that is taken stays with the callback that had it first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										name => data
		 */
		private static function _head( array &$appData ): array {

			$head = [];

			foreach( \Nino\Callbacks::registered( $appData, self::HEAD ) as $callback ) {

				$handed = $head;

				try {
					$answer = call_user_func_array( $callback, [ &$appData, &$handed ] ) ?? $handed;
				}
				// What ends a request ends this one: a callback that drops its areas is no callback that ends it
				catch( \Nino\Failure $failure ) {
					throw $failure;
				}
				catch( \Throwable $error ) {
					trigger_error( 'Dashboard head: a callback threw '. get_class( $error ). ' and its areas are dropped', E_USER_WARNING );
					continue;
				}

				if( is_array( $answer ) === false ) {
					trigger_error( 'Dashboard head: a callback answered '. gettype( $answer ). ', not a list of areas, and its answer is dropped', E_USER_WARNING );
					continue;
				}

				foreach( $answer as $name => $data ) {

					if( array_key_exists( $name, $head ) === true ) {

						if( $head[$name] !== $data )
							trigger_error( 'Dashboard head: the area \''. $name. '\' is taken, the first one stays', E_USER_WARNING );

						continue;
					}

					if( is_string( $name ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) !== 1 ) {
						trigger_error( 'Dashboard head: an area needs a lower-case slug for a name, \''. ( is_string( $name ) === true ? $name : gettype( $name ) ). '\' is left out', E_USER_WARNING );
						continue;
					}

					if( is_array( $data ) === false ) {
						trigger_error( 'Dashboard head: the area \''. $name. '\' needs an array for data and is left out', E_USER_WARNING );
						continue;
					}

					$head[$name] = $data;
				}
			}

			return $head;
		}

		/**
		 *	Whether the account has the view Operations. An account that may use a screen of the group system or structure
		 *	that asks a right of its own - a type of elements or a route, a language or a backup, the settings of a feature -
		 *	has it: it runs the website, and Operations is what it needs to see. The screen that asks no right (the one of the
		 *	users, which every account may open) is no such screen. An account without such a right has Operations only where
		 *	it has no view of a feature, and then it shows what the account may see, tile by tile and line by line, as the
		 *	dashboard is for an editor: there is always one view
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$featureView	Whether a callback of VIEWS gave the account a view
		 *
		 *	@return 	bool
		 */
		public static function operations( array &$appData, bool $featureView ): bool {

			if( $featureView === false )
				return true;

			foreach( \Nino\Admin\Admin::allPanels( $appData ) as $panel )
				if( in_array( $panel['group'], [ 'system', 'structure' ], true ) === true && $panel['perm'] !== '' && \Nino\Admin\Admin::mayUse( $appData, $panel ) === true )
					return true;

			return false;
		}

		/**
		 *	The view a feature gives the dashboard: every callback of VIEWS is handed the views so far and asked on its own, and
		 *	what it answers is taken view by view. Whether an account has the view is the callback's: it answers none for an
		 *	account that has no page of the feature. A callback is a feature's code and must not take the Dashboard down: one that
		 *	throws, or answers no list, is named and its answer dropped; a view whose name is no lower-case slug (or is the name of
		 *	Operations), whose label is no text of at most LABEL characters (in UTF-8) or whose data is no array is named and left out.
		 *	One view is given and no more: the first stays, any other is named and left out
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ name => { label, data } ], at most one
		 */
		private static function _views( array &$appData ): array {

			$views = [];

			foreach( \Nino\Callbacks::registered( $appData, self::VIEWS ) as $callback ) {

				$handed = $views;

				try {
					$answer = call_user_func_array( $callback, [ &$appData, &$handed ] ) ?? $handed;
				}
				// What ends a request ends this one: a callback that drops its views is no callback that ends it
				catch( \Nino\Failure $failure ) {
					throw $failure;
				}
				catch( \Throwable $error ) {
					trigger_error( 'Dashboard views: a callback threw '. get_class( $error ). ' and its views are dropped', E_USER_WARNING );
					continue;
				}

				if( is_array( $answer ) === false ) {
					trigger_error( 'Dashboard views: a callback answered '. gettype( $answer ). ', not a list of views, and its answer is dropped', E_USER_WARNING );
					continue;
				}

				foreach( $answer as $name => $view ) {

					if( array_key_exists( $name, $views ) === true )
						continue;

					if( is_string( $name ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) !== 1 || $name === self::OPERATIONS ) {
						trigger_error( 'Dashboard views: a view needs a lower-case slug for a name that is not \''. self::OPERATIONS. '\', \''. ( is_string( $name ) === true ? $name : gettype( $name ) ). '\' is left out', E_USER_WARNING );
						continue;
					}

					if( is_array( $view ) === false || is_string( $view['label'] ?? null ) === false || $view['label'] === '' || mb_check_encoding( $view['label'], 'UTF-8' ) === false || mb_strlen( $view['label'], 'UTF-8' ) > self::LABEL || is_array( $view['data'] ?? null ) === false ) {
						trigger_error( 'Dashboard views: the view \''. $name. '\' needs a label (text of at most '. self::LABEL. ' characters) and an array for data and is left out', E_USER_WARNING );
						continue;
					}

					if( $views !== [] ) {
						trigger_error( 'Dashboard views: a feature gives one view, \''. array_key_first( $views ). '\' stays and \''. $name. '\' is left out', E_USER_WARNING );
						continue;
					}

					$views[$name] = [ 'label' => $view['label'], 'data' => $view['data'] ];
				}
			}

			return $views;
		}
	}
}
