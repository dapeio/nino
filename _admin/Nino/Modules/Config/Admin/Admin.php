<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Config\Admin	Config panel: the technical values of config.php
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Config {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Config						The project's settings, as a form rather than as raw json:
	 *												the mode, error handling, the workbench features that can be
	 *												switched off, and the page cache. Deliberately excludes
	 *												"hard" values a wrong edit could brick the whole site
	 *												over - modules, filesystem/dir - those
	 *												stay a by-hand, deliberate-only task. Two groups this
	 *												used to hold have moved next to what they are about: the
	 *												login throttle to the Users panel (see Lockout) and the
	 *												site's languages to the Language panel. The validation
	 *												they share with this panel lives in the shell
	 *												(\Nino\Admin\Admin::cleanInt(), failType()), so no
	 *												panel depends on another one being delivered.
	 *
	 *												Three keys this used to edit are gone from here because
	 *												they now have real editors of their own, and a second,
	 *												unvalidated way to write the same data is a way to
	 *												corrupt it: '/nino/http/routes' belongs to Routes,
	 *												'/nino/html/navs' to the Navigation module's own
	 *												Navigations panel, and '/nino/html/assets'
	 *												is a build concern - its order is load-bearing for the css
	 *												cascade, which a json textarea shows nobody, so it stays a
	 *												deliberate config.php edit rather than a field that
	 *												looks safe to change.
	 *
	 *												'/nino/html/images' and '/nino/auth/user' were never part of
	 *												this either, for the same reason: both get their own richer
	 *												editors, the Images and the Users panel.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/config/manage';

		// What switching the mode writes: the four keys a site in that mode
		// wants, and nothing else. They are values of the form's own fields,
		// so a project that wants one of them differently changes that field
		// afterwards and the mode stays what it was; only a switch to a mode
		// the project is not in sets them again. A development site shows
		// errors and renders every page afresh, because it is being worked on
		// and a stale page or a hidden error costs more than the render; a
		// production site never shows an error and serves stored pages for an
		// hour, which is the cache's own default lifetime. Both log: an error
		// nobody sees on the page still has to be findable. How long the
		// workbench keeps its logs ('/nino/admin/logs') is not the mode's
		// business and is left alone. The lifetimes lie within the bounds of
		// the 'ttl' field below.
		public const array MODES = [
			'production' 	=> [
				'/nino/error/display'	=> false,
				'/nino/error/log' 		=> true,
				'/nino/cache/status' 	=> true,
				'/nino/cache/ttl' 		=> 3600,
			],
			'development' => [
				'/nino/error/display'	=> true,
				'/nino/error/log' 		=> true,
				'/nino/cache/status' 	=> false,
				'/nino/cache/ttl' 		=> 60,
			],
		];

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		// Every setting this panel offers, in render order: the type its value
		// has to have, the group it renders under, and the copy that explains
		// it - as fill keys into the module's own text/<locale>.php, so the form reads
		// in the interface language. The type is what apiSave() validates
		// against before anything is written - a value of the wrong shape
		// would otherwise silently corrupt that key for the rest of the site.
		//
		// 'min'/'max' bound an int field. They are not cosmetic: a cache ttl
		// of 0 would render every page twice, once to store and once to
		// serve - a value reachable by typing a plausible-looking number, so
		// the bound belongs next to the field rather than in a comment
		// somewhere (see Lockout for the two the login throttle keeps).
		// A key without a stored value shows \Nino\AppData::DEFAULTS[$key], so
		// every key here has to have one there.
		private const array FIELDS = [
			// One of a fixed list: 'options' are the values it may have, each
			// with the fill key of its word. Switching it writes the keys of
			// MODES (see apiSave())
			'/nino/mode' => [
				'type' 		=> 'select',
				'options'	=> [
					'production' 	=> '/_admin/config/option/production',
					'development'	=> '/_admin/config/option/development',
				],
				'group'		=> 'mode',
				'label'		=> '/_admin/config/label/mode',
				'hint' 		=> '/_admin/config/hint/mode',
			],
			'/nino/error/log' => [
				'type' 	=> 'bool',
				'group'	=> 'diagnostics',
				'label'	=> '/_admin/config/label/errorlog',
				'hint' 	=> '/_admin/config/hint/errorlog',
			],
			'/nino/error/display' => [
				'type' 	=> 'bool',
				'group'	=> 'diagnostics',
				'label'	=> '/_admin/config/label/errordisplay',
				'hint' 	=> '/_admin/config/hint/errordisplay',
				'note' 	=> '/_admin/config/note/errordisplay',
			],
			'/nino/session/force-secure-cookie' => [
				'type' 	=> 'bool',
				'group'	=> 'diagnostics',
				'label'	=> '/_admin/config/label/securecookie',
				'hint' 	=> '/_admin/config/hint/securecookie',
			],
			// The list \Nino\Http::getClientIp() checks the peer address
			// against before it reads a forwarded one. Empty is the safe
			// value and the default; a wrong entry here trusts a header, so
			// the hint says what belongs in it
			'/nino/http/proxies' => [
				'type' 	=> 'lines',
				'entry'	=> 'ip',
				'group'	=> 'diagnostics',
				'label'	=> '/_admin/config/label/proxies',
				'hint' 	=> '/_admin/config/hint/proxies',
				'example' => '/_admin/config/example/proxies',
			],
			// How many calls of \Nino\Mail::send() and sendAll() one client
			// address may make in an hour. It sits beside the proxies because
			// the address it counts is the one they decide; 0 switches the cap
			// off, which the hint says in so many words
			'/nino/mail/cap' => [
				'type' 	=> 'int',
				'group'	=> 'diagnostics',
				'min' 	=> 0,
				'max' 	=> 1000,
				'unit' 	=> 'per-hour',
				'label'	=> '/_admin/config/label/mailcap',
				'hint' 	=> '/_admin/config/hint/mailcap',
			],
			// Both flags are read by the workbench (\Nino\Modules\Backups::maybeRun(), \Nino\Modules\Logs\Admin::record()),
			// which is also where the keys are named after.
			'/nino/admin/backups' => [
				'type' 	=> 'bool',
				'group'	=> 'editor',
				'label'	=> '/_admin/config/label/backups',
				'hint' 	=> '/_admin/config/hint/backupson',
			],
			'/nino/admin/backups-daily' => [
				'type' 	=> 'int',
				'group'	=> 'editor',
				'min' 	=> 1,
				'max' 	=> 30,
				'unit' 	=> 'items',
				'label'	=> '/_admin/config/label/backupsdaily',
				'hint' 	=> '/_admin/config/hint/backupsdaily',
				'note' 	=> '/_admin/config/note/backups',
			],
			'/nino/admin/backups-manual' => [
				'type' 	=> 'int',
				'group'	=> 'editor',
				'min' 	=> 1,
				'max' 	=> 30,
				'unit' 	=> 'items',
				'label'	=> '/_admin/config/label/backupsmanual',
				'hint' 	=> '/_admin/config/hint/backupsmanual',
				'note' 	=> '/_admin/config/note/backups',
			],
			'/nino/admin/logs' => [
				'type' 	=> 'bool',
				'group'	=> 'editor',
				'label'	=> '/_admin/config/label/logs',
				'hint' 	=> '/_admin/config/hint/logs',
			],
			'/nino/cache/status' => [
				'type' 	=> 'bool',
				'group'	=> 'cache',
				'label'	=> '/_admin/config/label/cachestatus',
				'hint' 	=> '/_admin/config/hint/cachestatus',
			],
			'/nino/cache/ttl' => [
				'type' 	=> 'int',
				'group'	=> 'cache',
				'min' 	=> 10,
				'max' 	=> 2592000,
				'unit' 	=> 'seconds',
				'label'	=> '/_admin/config/label/cachettl',
				'hint' 	=> '/_admin/config/hint/cachettl',
			],
			'/nino/cache/blacklist' => [
				'type' 	=> 'lines',
				'group'	=> 'cache',
				'label'	=> '/_admin/config/label/cacheblacklist',
				'hint' 	=> '/_admin/config/hint/cacheblacklist',
				'example' => '/_admin/config/example/cacheblacklist',
			],
		];

		// Group key -> heading + intro (fill keys), in render order
		private const array GROUPS = [
			'mode' 				=> [ '/_admin/config/group/mode', '/_admin/config/intro/mode' ],
			'diagnostics'	=> [ '/_admin/config/group/diagnostics', '/_admin/config/intro/diagnostics' ],
			'editor' 			=> [ '/_admin/config/group/editor', '/_admin/config/intro/editor' ],
			'cache' 			=> [ '/_admin/config/group/cache', '/_admin/config/intro/cache' ],
		];

		/**
		 *	This module's action map, merged into \Nino\Admin\Admin::handlePost()'s dispatch
		 *
		 *	@return 	array
		 */
		public static function actions(): array {
			return [
				'config/list' 			=> [ self::class, 'apiList' ],
				'config/save' 			=> [ self::class, 'apiSave' ],
			];
		}

		/**
		 *	Nav entry for this module - a system panel, at the weight the
		 *	rail orders it by within that group
		 *
		 *	@return 	array										[ uri, label, weight, group ]
		 */
		public static function nav(): array {
			return [ 'config', '/_admin/nav/config', 20, 'system' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'mode', 'error', 'backup', 'log', 'cache' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-sliders-horizontal-icon lucide-sliders-horizontal"><path d="M10 5H3"/><path d="M12 19H3"/><path d="M14 3v4"/><path d="M16 17v4"/><path d="M21 12h-9"/><path d="M21 19h-5"/><path d="M21 5h-7"/><path d="M8 10v4"/><path d="M8 12H3"/></svg>';
		}

		public static function panes(): array {
			return [ 'config-form' ];
		}

		public static function assets(): array {
			return [ \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ) ];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'config/save' => self::_saveLine( is_array( $data['fields'] ?? null ) ? array_keys( $data['fields'] ) : [], \Nino\Activity::MESSAGE_LENGTH ),
				default 			=> '',
			};
		}

		/**
		 *	The line a save leaves in the activity log: the settings of FIELDS
		 *	the request sent, in the form's order. Only those: a save writes
		 *	nothing for a key that is no field (apiSave() skips it), so the line
		 *	must not name one. It is logged once the save has answered 200, so
		 *	every key named here was validated and written.
		 *
		 *	Whole names only. \Nino\Activity cuts a message at its length, which
		 *	would end the line inside the last key; when the names do not fit, as
		 *	many as do are kept and the rest is counted ("... +3"). The count is
		 *	part of what has to fit.
		 *
		 *	@param		array 		$sent					The keys of the posted fields
		 *	@param		int				$most					The most characters the line may have
		 *
		 *	@return 	string
		 */
		private static function _saveLine( array $sent, int $most ): string {

			$keys = array_keys( array_intersect_key( self::FIELDS, array_flip( array_map( 'strval', $sent ) ) ) );

			// The most names that fit with the count of the others behind them; none is a line of its own
			for( $n = count( $keys ); $n >= 0; $n-- ) {

				$line = 'Edit Config'. ( $n > 0 ? ' '. implode( ', ', array_slice( $keys, 0, $n ) ) : '' ). ( $n < count( $keys ) ? ' +'. ( count( $keys ) - $n ) : '' );

				if( mb_strlen( $line ) <= $most )
					return $line;
			}

			return 'Edit Config';
		}

		/**
		 *	Every setting's current value, plus the schema the frontend renders
		 *	it with.
		 *
		 *	Reads config.php fresh rather than $appData: by the time this
		 *	runs, modules have written into $appData for this request alone -
		 *	\Nino\Modules\Maintenance switches '/nino/cache/status' off while
		 *	maintenance is on, a feature such as the catalogue's ProtectedArea
		 *	adds its pages to '/nino/cache/blacklist' - and the form has to
		 *	show, and save back, what the project decided rather than what
		 *	this request runs with.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );

			$fields = [];
			foreach( self::FIELDS as $key => $field ) {

				// A list of values is sent as the form draws it, a value and its word
				if( isset( $field['options'] ) === true )
					$field['options'] = array_map( static fn( string $value, string $label ): array => [ 'value' => $value, 'label' => $label ], array_keys( $field['options'] ), $field['options'] );

				$fields[] = $field + [
					'key' 		=> $key,
					'value'		=> array_key_exists( $key, $stored ) === true ? $stored[$key] : \Nino\AppData::DEFAULTS[$key],
				];
			}

			\Nino\Http::ok( $request, [
				'groups' 	=> self::GROUPS,
				'fields' 	=> $fields,
			] );
		}

		/**
		 *	Save the whole form in one write.
		 *
		 *	One request for every field rather than one per key, and one
		 *	writeContentData() call for all of them: a settings form is saved
		 *	as a unit. Nothing is written until every field validates, so a
		 *	single bad value leaves config.php exactly as it was.
		 *
		 *	A mode that differs from the one config.php holds is a switch, and a
		 *	switch writes the four keys of MODES with it - over what the form sent
		 *	for them, which are the values of the mode that is being left. A mode
		 *	that is saved as it was writes only what the form sent, so the four
		 *	fields stay a project's own to change.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSave( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 	= \Nino\Admin\Admin::postData();
			$posted = $data['fields'] ?? null;

			if( is_array( $posted ) === false ) {
				\Nino\Http::fail( $request, 400, 'no fields posted' );
				return;
			}

			$clean = [];
			foreach( self::FIELDS as $key => $field ) {

				// A field the frontend did not send keeps whatever config.php
				// currently holds - this must never read as "set it to empty"
				if( array_key_exists( $key, $posted ) === false )
					continue;

				$value = self::_cleanValue( $posted[$key], $field );

				if( $value === null ) {
					\Nino\Admin\Admin::failType( $request, $key, $field );
					return;
				}

				$clean[$key] = $value;
			}

			if( $clean === [] ) {
				\Nino\Http::fail( $request, 400, 'no known fields posted' );
				return;
			}

			// Read as apiList() reads it: by what the project decided, not by
			// what this request runs with
			$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
			$before = self::_mode( $stored['/nino/mode'] ?? null );

			if( array_key_exists( '/nino/mode', $clean ) === true && $clean['/nino/mode'] !== $before )
				$clean = self::MODES[$clean['/nino/mode']] + $clean;

			foreach( $clean as $key => $value )
				$appData[$key] = $value;

			\Nino\AppData::writeContentData( $appData, array_keys( $clean ) );

			\Nino\Http::ok( $request, [
				'saved'	=> array_keys( $clean ),
				'mode' 	=> self::_mode( $clean['/nino/mode'] ?? $before ),
			] );
		}

		/**
		 *	Coerce and validate one posted value against its field definition.
		 *
		 *	Coerce, because a form posts strings: a number field's "5" is the
		 *	int 5 and a switch's "true" is the bool true, both of which
		 *	config.php has to receive as the real type - a "5" written into
		 *	'/nino/cache/ttl' compares differently everywhere it is used.
		 *	Anything that is not exactly one of the accepted forms is rejected
		 *	rather than cast, so a typo cannot become a 0.
		 *
		 *	@param		mixed			$value				As posted
		 *	@param		array			$field				Its FIELDS entry
		 *
		 *	@return 	mixed										The clean value, or null if it does not validate
		 */
		private static function _cleanValue( mixed $value, array $field ): mixed {

			return match( $field['type'] ) {

				'bool' => match( true ) {
					is_bool( $value ) 												=> $value,
					$value === 'true', $value === 1, $value === '1' 	=> true,
					$value === 'false', $value === 0, $value === '0' => false,
					default 																	=> null,
				},

				'int' => \Nino\Admin\Admin::cleanInt( $value, $field ),

				'select' => is_string( $value ) === true && in_array( $value, array_keys( $field['options'] ), true ) === true ? $value : null,

				'lines' => self::_cleanLines( $value, $field['entry'] ?? '' ),

				default => null,
			};
		}

		/**
		 *	The mode a stored value names: one of MODES, else production - a
		 *	config.php without the key, or with a value nobody can have chosen
		 *	in the form, is a production site
		 *
		 *	@param		mixed			$value				As config.php holds it
		 *
		 *	@return 	string
		 */
		private static function _mode( mixed $value ): string {

			return is_string( $value ) === true && isset( self::MODES[$value] ) === true ? $value : 'production';
		}

		/**
		 *	A list typed one entry per line. Blank lines and surrounding
		 *	whitespace go, because they are how a textarea ends up looking
		 *	after editing and none of them mean anything to a consumer.
		 *
		 *	@param		mixed			$value				As posted - a list, or the raw textarea string
		 *	@param		string		$entry				What one line has to be, '' for anything
		 *
		 *	@return 	array|null							The cleaned list, or null if it is not a list of strings
		 */
		private static function _cleanLines( mixed $value, string $entry = '' ): ?array {

			if( is_string( $value ) === true )
				$value = preg_split( '/\r\n|\r|\n/', $value );

			if( is_array( $value ) === false )
				return null;

			$lines = [];
			foreach( $value as $line ) {

				if( is_string( $line ) === false )
					return null;

				$line = trim( $line );

				if( $line === '' )
					continue;

				if( $entry === 'ip' && self::_isIpEntry( $line ) === false )
					return null;

				if( in_array( $line, $lines, true ) === false )
					$lines[] = $line;
			}

			return $lines;
		}

		/**
		 *	One line of an 'ip' list: an address, or an address with a cidr
		 *	prefix.
		 *
		 *	Refused rather than kept, because an entry that is neither matches
		 *	nothing - and a list whose typo silently matches nothing sits in
		 *	the form looking configured while the site still counts every
		 *	visitor as the proxy (see \Nino\Http::getClientIp(), which is what
		 *	reads this list).
		 *
		 *	@param		string		$line					One cleaned line
		 *
		 *	@return 	bool
		 */
		private static function _isIpEntry( string $line ): bool {

			$parts	= explode( '/', $line, 2 );
			$ip 		= filter_var( $parts[0], FILTER_VALIDATE_IP );

			if( $ip === false )
				return false;

			if( isset( $parts[1] ) === false )
				return true;

			if( ctype_digit( $parts[1] ) === false )
				return false;

			// A v6 prefix goes to 128, a v4 one to 32 - beyond that the range
			// is not a range but a typo
			$max = ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) !== false ) ? 128 : 32;

			return (int) $parts[1] <= $max;
		}
	}
}
