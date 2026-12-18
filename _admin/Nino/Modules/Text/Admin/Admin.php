<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Text\Admin	Text panel: the values behind the text keys
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Text {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						The workbench's own screens
	 *	Text							Text editor: edits the site's [[key]] textfill values in
	 *											/text/global.php and /text/{locale}.php. The set of known keys
	 *											is developer-owned - this only ever edits existing key values,
	 *											never creates/removes keys. Keys listed in /text/blacklist.php
	 *											(technical values like uris, colors, typography) are hidden
	 *											entirely, since they aren't really "content" and editing them
	 *											could break routing/navigation/design rather than just copy.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/text/manage';

		/**
		 *	One permission per key, the key's own path appended:
		 *
		 *	  /_admin/text/update/template/page-home/hero/title
		 *
		 *	so '/_admin/text/update/template/page-home/*' is a whole template's worth and
		 *	'/_admin/text/update/*' every key there is - the same
		 *	\Nino\Auth::checkPermission() wildcard as everywhere else, and
		 *	nothing here has to enumerate keys. Whether any of it applies is
		 *	\Nino\Admin\Admin::scoped()'s call: a role holding none of these
		 *	keeps what MANAGE_PERM has always meant, every key of every group.
		 */
		public const string SCOPE 		= '/_admin/text/';
		public const string UPDATE_PERM = '/_admin/text/update';

		// How many characters of a text the label of a hit of the search shows
		private const int FIND_LABEL = 80;

		public static function actions(): array {
			return [
				'text/keys' 			=> [ self::class, 'apiKeys' ],
				'text/savebatch' 	=> [ self::class, 'apiSaveBatch' ],
				'text/fills' 			=> [ self::class, 'apiFills' ],
			];
		}

		public static function nav(): array {
			return [ 'text', '/_admin/nav/text', 30, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'search', 'key', 'language', 'save', 'scan' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-text-initial-icon lucide-text-initial"><path d="M15 5h6"/><path d="M15 12h6"/><path d="M3 19h18"/><path d="m3 12 3.553-7.724a.5.5 0 0 1 .894 0L11 12"/><path d="M3.92 10h6.16"/></svg>';
		}

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		public static function panes(): array {
			return [ 'text-list', 'text-form' ];
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/textkeys.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.css' ),
				'/_admin/assets/html-editor.js',
			];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		// The keys behind these values are edited on a tab of this same
		// pane (see \Nino\Admin\Panels::collect()), with its own permission
		public static function tabs(): array {
			return [ Keys::class ];
		}

		public static function log( string $action, array $data ): string {
			return $action === 'text/savebatch'
				? 'Edit Text '. self::_groups( is_array( $data['items'] ?? null ) ? $data['items'] : [] )
				: '';
		}

		/**
		 *	The groups a batch of text/savebatch items belongs to, each once and
		 *	in the order the batch names them, joined by ", " - what the log
		 *	line says. A group is what the form that sent the batch is a row of:
		 *	/<namespace>/<category> for a key of the grammar (eg. "/template/page-home"),
		 *	/_nino/webpage<uri> for the details of a page, /_nino/locale for the
		 *	name of a language, the first segment for any other key. A page's
		 *	form saves its template's texts and its details together, so the
		 *	line names both: "/template/page-home, /_nino/webpage/home"
		 *
		 *	@param		array 		$items				The request's "items" array
		 *
		 *	@return 	string
		 */
		private static function _groups( array $items ): string {

			$groups = [];

			foreach( $items as $item ) {

				$key = is_array( $item ) === true ? (string) ( $item['key'] ?? '' ) : '';

				if( preg_match( '#^/_nino/webpage(/.+)/(?:name|title|description|uri)$#', $key, $page ) === 1 )
					$group = '/_nino/webpage'. $page[1];
				elseif( preg_match( '#^/(?:template|project|feature|module)/[^/]+#', $key, $grammar ) === 1 )
					$group = $grammar[0];
				elseif( preg_match( '#^/_nino/locale/#', $key ) === 1 )
					$group = '/_nino/locale';
				else
					$group = '/'. ( array_values( array_filter( explode( '/', $key ) ) )[0] ?? '-' );

				$groups[$group] = true;
			}

			return implode( ', ', array_keys( $groups ) ) ?: '/-';
		}

		/**
		 *	List every editable key with its current value(s), whether it's a
		 *	global (locale-independent) or per-locale key, whether it currently
		 *	holds markup (so the editor offers the html editor for it) and a
		 *	maxlength derived from the longest current value, and 'limits', the number
		 *	of characters each language of it may hold (the field of a language counts
		 *	to that one). 'values' holds the
		 *	text as it is stored; 'typed' the text of a language as a person types
		 *	it where that is not the stored one (\Nino\Text::typed()), which is
		 *	what the field of a plain text shows. Blacklisted keys
		 *	(technical values, not content) are hidden entirely - unlike the
		 *	Text Keys tab, this one only ever edits existing key values and
		 *	never sees the blacklist itself - and so are the words of the
		 *	workbench, /_admin/..., which are not the site's text.
		 *
		 *	Besides the keys, what the form needs to arrange them (see
		 *	assets/textkeys.js):
		 *
		 *	  - order		key => where a template first reads it, a number that only
		 *							says which of two keys of a row comes first (see _order())
		 *	  - pages		the stored routes that are pages, each with the template it
		 *							shows and that template's category and name; null where
		 *							the Routes panel is not there
		 *	  - templates	category => { file, name } of every template with a category,
		 *							the name from its <!-- nino:template-name --> line, else null
		 *	  - features	key => name, the name in the manifest in the language of the
		 *							workbench
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiKeys( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			// Each key says whether this account may write it, so the form can
			// show what it may not change as read-only instead of taking edits
			// the save would refuse (see mayUpdate())
			$keys = [];
			foreach( self::listed( $appData ) as $entry ) {
				$entry['writable'] = self::mayUpdate( $appData, $entry['key'] );
				$keys[] = $entry;
			}

			\Nino\Http::ok( $request, [
				'keys' 					=> $keys,
				'locales' 			=> \Nino\Admin\Admin::textLocales( $appData ),
				'selectedLocale' => \Nino\Admin\Admin::contentLocale( $appData ),
				'limitCap' 			=> \Nino\Text::maxlength( \Nino\Text::MAX_LIMIT ),
			] + self::naming( $appData, array_column( $keys, 'key' ) ) );
		}

		/**
		 *	The keys the Text panel lists, which are the ones its search looks in: every key of \Nino\Text::entries() that is not
		 *	hidden (blacklisted) and not one of the workbench, /_admin/..., which are not the site's text. What the account may
		 *	write of them is mayUpdate()'s call and narrows no list
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										The entries, see \Nino\Text::entries()
		 */
		public static function listed( array &$appData ): array {

			$keys = [];
			foreach( \Nino\Text::entries( $appData, false ) as $entry )
				if( str_starts_with( $entry['key'], '/_admin/' ) === false )
					$keys[] = $entry;

			return $keys;
		}

		/**
		 *	What the search of the workbench finds of the texts: the keys of the list (listed()) that hold every word of the
		 *	query in their key and their text together, the text without its tags and read as text - a value with a tag or a
		 *	shortcode in it goes out as characters and is never resolved. A key found in the working language comes first, one
		 *	that only a text of another language holds follows with that language's code, each key once. The label is a piece
		 *	of the text around the find - the beginning of it where only the key was found, the key where the text is empty -,
		 *	the hint the key, and the parts those of the address of the key in the panel: the id of the row the panel sorts it
		 *	into and the key (see _rowOf())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$query				What was typed
		 *	@param		int				$most					How many hits at most
		 *
		 *	@return 	array										[ { label, hint, tab, parts, locale } ]
		 */
		public static function find( array &$appData, string $query, int $most ): array {

			$words 		= \Nino\Admin\Admin::words( $query );
			$locale 	= \Nino\Admin\Admin::findLocale( $appData );
			$locales 	= array_values( array_diff( \Nino\Locales::getTextLocales( $appData ), [ $locale ] ) );
			$mine 		= [];
			$others 	= [];
			$rows 		= false;

			foreach( self::listed( $appData ) as $entry ) {

				if( \Nino\Admin\Admin::findExpired() === true )
					break;

				$key 	= (string) $entry['key'];
				$in 	= null;
				$text = '';

				// A key that is one text for every language is found in the working language
				// Once the hits found fill the list only the working language is asked: more of another language are never shown
				foreach( $entry['global'] === true ? [ '*' ] : array_merge( [ $locale ], count( $mine ) + count( $others ) >= $most ? [] : $locales ) as $language ) {

					$value = \Nino\Admin\Admin::plain( (string) ( $entry['values'][$language] ?? '' ) );

					if( \Nino\Admin\Admin::containsWords( $words, $key, $value ) === true ) {
						$in 	= $language;
						$text = $value;
						break;
					}
				}

				if( $in === null )
					continue;

				// Only a key whose address is wanted needs the pages of the project
				if( $rows === false )
					$rows = self::_pageRows( $appData );

				$piece = \Nino\Admin\Admin::excerpt( $text, $words, self::FIND_LABEL );
				$hit 	 = [
					'label' 	=> $piece !== '' ? $piece : $key,
					'hint' 		=> $key,
					'tab' 		=> 'text',
					'parts' 	=> [ self::_rowOf( $key, $rows ), $key ],
					'locale' 	=> $in === $locale || $in === '*' ? '' : $in,
				];

				if( $hit['locale'] === '' ) {
					$mine[] = $hit;

					// The ones of the working language come first: when they fill the list nothing after them is shown
					if( count( $mine ) >= $most )
						break;
				}
				else
					$others[] = $hit;
			}

			return array_slice( array_merge( $mine, $others ), 0, $most );
		}

		/**
		 *	The row of the panel each page of the project has, by the Element-URI of the page: the row of its template's
		 *	category, the row of its own Element-URI for a page with no category (see _pages())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array|null								Element-URI => row id, null without the Routes panel
		 */
		private static function _pageRows( array &$appData ): ?array {

			$pages = self::_pages( $appData );

			if( $pages === null )
				return null;

			$rows = [];

			foreach( $pages as $page )
				$rows[(string) $page['uri']] = is_string( $page['category'] ) === true ? 'template/'. $page['category'] : '_pages'. $page['uri'];

			return $rows;
		}

		/**
		 *	The id of the row the panel sorts a key into - what textKeys.build() (assets/textkeys.js) makes of it, and the first
		 *	part of its address (textKeys.hashParts()): the key of a template is in the row of the template's category, any
		 *	other key of the grammar in the row of its namespace and category, the details of a page in the row of the
		 *	page (that of its category, or of its Element-URI where it has none) or, for one the Routes panel does not know,
		 *	in '_nino/webpage', the names of the languages in '_nino/locale', any other key in the row of its first segment.
		 *	The panel opens what the address names: an id of a row it does not have opens the row and no text and the list
		 *	where only a key is named (measured), so the id is the script's to the letter - tests/admin-text-smoke.php runs
		 *	textkeys.js on the keys of a project and holds this to it
		 *
		 *	@param		string		$key					A key without brackets
		 *	@param		array|null	$pages				Element-URI => the row of the page, null without the Routes panel
		 *
		 *	@return 	string
		 */
		private static function _rowOf( string $key, ?array $pages ): string {

			if( preg_match( '~^/_nino/webpage(/.+)/(name|title|description|uri)$~D', $key, $match ) === 1 )
				return $pages[$match[1]] ?? '_nino/webpage';

			if( preg_match( '~^/_nino/locale/[^/]+/name$~D', $key ) === 1 )
				return '_nino/locale';

			if( preg_match( '~^/(template|project|feature|module)/([a-z0-9]+(?:-[a-z0-9]+)*)/[a-z0-9]+(?:-[a-z0-9]+)*/[a-z0-9]+(?:-[a-z0-9]+)*$~D', $key, $match ) === 1 )
				return $match[1]. '/'. $match[2];

			foreach( explode( '/', $key ) as $segment )
				if( $segment !== '' )
					return $segment;

			return '-';
		}

		/**
		 *	What the rows of the Text panel and of its Keys tab are arranged and named by - the same for both, so that
		 *	a row has one name in either: the order the templates read the keys in, the pages and their templates, the
		 *	names the templates give themselves and the names of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$keys					The keys the answer holds
		 *
		 *	@return 	array										{ order, pages, templates, features }
		 */
		public static function naming( array &$appData, array $keys ): array {
			return [
				'order' 				=> self::_order( $appData, $keys ),
				'pages' 				=> self::_pages( $appData ),
				'templates' 		=> self::_templates( $appData ),
				'features' 			=> self::_features( $appData ),
			];
		}

		/**
		 *	The textfills a text may take, for the "[ ]" at the name of a multi-line text and of a text with markup:
		 *	the keys of the namespaces a text may name (see \Nino\Text::FILL_FORMS), each in the notation of a template
		 *	and with what it says in the language the form shows (the posted `locale`, one of the languages that have a text file)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiFills( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$locale = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'locale' );

			// The language of the form that asks - another window of the session may have moved the session's own
			if( in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === false )
				$locale = \Nino\Admin\Admin::contentLocale( $appData );

			\Nino\Http::ok( $request, [ 'fills' => \Nino\Text::fills( $appData, 'textfill', $locale ) ] );
		}

		/**
		 *	Where the templates first read each key, as one number per key: the
		 *	form puts the sections and the fields of a row in the order of a
		 *	template, which is the order a page shows them in.
		 *
		 *	The template that reads a key is the one of its category for a
		 *	/template key (the project's, for /template/common); the templates of the feature or the module, then the
		 *	project's, for a /feature or /module key; the project's for any
		 *	other. A key none of them reads literally - one put together at
		 *	runtime, one PHP or a script asks for - has no number, and the form
		 *	puts it after the others. The number is the position in that
		 *	list of templates times ten million plus the offset in the file, so
		 *	it only compares keys that are looked up the same way - which is all
		 *	one row holds
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$keys					The keys to look for
		 *
		 *	@return 	array										key => number, only for the keys a template reads
		 */
		private static function _order( array &$appData, array $keys ): array {

			$root 		= \Nino\Filesystem::path( $appData, '/templates' );
			$project 	= array_filter( glob( $root. '/*.tpl' ) ?: [], 'is_file' );
			$features = \Nino\Features::all( $appData );
			$modules 	= [];
			$read 		= [];
			$order 		= [];

			sort( $project );

			foreach( glob( dirname( __DIR__, 5 ). '/_nino/Nino/Modules/*', GLOB_ONLYDIR ) ?: [] as $dir )
				$modules[strtolower( basename( $dir ) )] = $dir;

			foreach( $keys as $key ) {

				$files = $project;

				// /template/common belongs to no file of its own: every template reads it
				if( preg_match( '#^/template/([^/]+)/#', $key, $own ) === 1 && $own[1] !== 'common' )
					$files = is_file( $root. '/'. $own[1]. '.tpl' ) === true ? [ $root. '/'. $own[1]. '.tpl' ] : [];
				elseif( preg_match( '#^/feature/([^/]+)/#', $key, $feature ) === 1 && isset( $features[$feature[1]] ) === true )
					$files = array_merge( self::_templateFiles( $features[$feature[1]]['dir'] ), $project );
				elseif( preg_match( '#^/module/([^/]+)/#', $key, $module ) === 1 && isset( $modules[$module[1]] ) === true )
					$files = array_merge( self::_templateFiles( $modules[$module[1]] ), $project );

				foreach( $files as $index => $file ) {

					$read[$file] ??= self::_readKeys( $file );

					if( isset( $read[$file][$key] ) === true ) {
						$order[$key] = $index * 10000000 + $read[$file][$key];
						break;
					}
				}
			}

			return $order;
		}

		/**
		 *	The templates a module or a feature brings itself: its own
		 *	templates/ and the install/templates/ it copies into the project
		 *
		 *	@param		string		$dir					The module's or the feature's directory
		 *
		 *	@return 	array										File paths, each directory sorted
		 */
		private static function _templateFiles( string $dir ): array {

			$files = [];

			foreach( [ '/templates', '/install/templates' ] as $sub ) {
				$found = array_filter( glob( $dir. $sub. '/*.tpl' ) ?: [], 'is_file' );
				sort( $found );
				$files = array_merge( $files, $found );
			}

			return $files;
		}

		/**
		 *	The text keys a template reads literally as fills, and where each
		 *	is first read. Only the innermost fill of a nested one is seen, as in
		 *	the scan of the Keys tab
		 *
		 *	@param		string		$file
		 *
		 *	@return 	array										key => offset of its first occurrence
		 */
		private static function _readKeys( string $file ): array {

			$content = file_get_contents( $file );
			$keys 	 = [];

			if( $content === false || preg_match_all( '/\[\[(\/[^\[\]]+)\]\]/', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) === false )
				return [];

			foreach( $matches as $match )
				$keys[$match[1][0]] ??= $match[1][1];

			return $keys;
		}

		/**
		 *	The stored routes that are pages, with the template each shows, the
		 *	category of that template (null where its name is no word of a key,
		 *	as a body that picks its file by language has) and the
		 *	name the template gives itself - the pages the Routes panel lists,
		 *	asked of it, and the ones it does not: a route to a template that has
		 *	no category (a name with a dot), with neither
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array|null								[ { uri, httpUri, template, category, templateName } ], null without the Routes panel
		 */
		private static function _pages( array &$appData ): ?array {

			if( class_exists( '\\Nino\\Modules\\Routes\\Admin' ) === false )
				return null;

			$routes = \Nino\AppData::stored( $appData, '/nino/http/routes', [] );
			$routes = is_array( $routes ) === true ? $routes : [];
			$pages 	= [];

			// No languages asked for: the names and titles are keys of the list
			foreach( \Nino\Modules\Routes\Admin::pages( $appData, $routes, [], [] ) as $page ) {

				$template = (string) $page['template'];

				$pages[] = [
					'uri' 					=> $page['uri'],
					'httpUri' 			=> $page['httpUri'],
					'template' 			=> $template,
					'category' 			=> $template !== '' ? \Nino\Modules\Template::category( $template ) : null,
					'templateName' 	=> $template !== '' ? self::_templateName( \Nino\Filesystem::path( $appData, '/templates' ). '/'. $template. '.tpl' ) : null,
				];
			}

			// A page the Routes panel does not list - no page-* template, and a
			// name that is no word of a key, one with a dot - is still a
			// page of the site, and its details are its own
			foreach( $routes as $routeKey => $route ) {

				if( str_starts_with( (string) $routeKey, 'GET://' ) === false || \Nino\Modules\Routes\Admin::isPageRoute( (string) $routeKey, (array) $route ) === true )
					continue;

				if( preg_match( '~^\[template /templates/([A-Za-z0-9._-]+)\]$~', trim( (string) ( $route['body'] ?? '' ) ), $match ) !== 1 || \Nino\Modules\Template::category( $match[1] ) !== null )
					continue;

				$httpUri = substr( (string) $routeKey, strlen( 'GET:/' ) );

				$pages[] = [
					'uri' 					=> (string) ( $route['uri'] ?? $httpUri ),
					'httpUri' 			=> $httpUri,
					'template' 			=> $match[1],
					'category' 			=> null,
					'templateName' 	=> null,
				];
			}

			return $pages;
		}

		/**
		 *	Every template directly in templates/ whose name is a category, by
		 *	that category
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										category => { file, name }
		 */
		private static function _templates( array &$appData ): array {

			$templates = [];

			foreach( array_filter( glob( \Nino\Filesystem::path( $appData, '/templates' ). '/*.tpl' ) ?: [], 'is_file' ) as $file ) {

				$category = \Nino\Modules\Template::category( basename( $file ) );

				if( $category !== null )
					$templates[$category] = [ 'file' => basename( $file ), 'name' => self::_templateName( $file ) ];
			}

			return $templates;
		}

		/**
		 *	The name a template gives itself in its first line,
		 *	<!-- nino:template-name Home -->, as the Builder writes it
		 *
		 *	@param		string		$file
		 *
		 *	@return 	string|null
		 */
		private static function _templateName( string $file ): ?string {

			$head = is_file( $file ) === true ? file_get_contents( $file, false, null, 0, 300 ) : false;

			return ( $head !== false && preg_match( '~\A<!--[\t ]*nino:template-name[\t ]+([^\r\n<>]+?)[\t ]*-->~', $head, $match ) === 1 ) ? $match[1] : null;
		}

		/**
		 *	The name of every feature in the language of the workbench, by its key
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										key => name
		 */
		private static function _features( array &$appData ): array {

			$locale 	= \Nino\Admin\Admin::sessionLocale( $appData );
			$features = [];

			foreach( \Nino\Features::all( $appData ) as $key => $feature )
				$features[(string) $key] = \Nino\Features::localized( $feature['name'], $locale );

			return $features;
		}

		/**
		 *	Save several keys' values in one request (a whole category's
		 *	worth of fields, all posted together) - see \Nino\Text::saveBatch().
		 *	A text longer than the limit of its language is refused in its key's
		 *	result, with the code text_too_long
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSaveBatch( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 	= \Nino\Admin\Admin::postData();
			$items 	= is_array( $data['items'] ?? null ) ? $data['items'] : [];

			// A key this account may not write never reaches \Nino\Text, and
			// says so in its own result row rather than failing the whole
			// batch: the rest of the category is a legitimate save, and the
			// form already reports per key what became of it
			$allowed 	= [];
			$results 	= [];

			foreach( $items as $item ) {

				$key = (string) ( ( is_array( $item ) === true ? $item['key'] : null ) ?? '' );

				if( self::mayUpdate( $appData, $key ) === false ) {
					$results[$key] = [ 'ok' => false, 'error' => 'not allowed' ];
					continue;
				}

				$allowed[] = $item;
			}

			\Nino\Http::ok( $request, [ 'results' => $results + \Nino\Text::saveBatch( $appData, $allowed, false, true ) ] );
		}

		/**
		 *	The scoped permissions this panel knows, as the tree the roles
		 *	form picks from (see \Nino\Modules\Users\Admin::scopeOptions()): per
		 *	group - the first segment of a key - one action, "change values",
		 *	whose own permission is the whole group and whose fields are the
		 *	group's keys, each by its key path. The values themselves are
		 *	never part of it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { scope, door, label, areas } ] - see docs/recipes/admin-panel.md
		 */
		public static function scopes( array &$appData ): array {

			$groups = [];

			foreach( \Nino\Text::entries( $appData, false ) as $entry ) {

				$parts = array_values( array_filter( explode( '/', $entry['key'] ) ) );

				if( $parts === [] )
					continue;

				$groups[$parts[0]][] = [ 'id' => $entry['key'], 'label' => $entry['key'], 'perm' => self::UPDATE_PERM. $entry['key'] ];
			}

			ksort( $groups, SORT_STRING );

			$areas = [];

			foreach( $groups as $group => $fields )
				$areas[] = [
					'id' 			=> (string) $group,
					'label' 	=> '/'. $group,
					'actions' => [ [ 'id' => 'update', 'label' => '/_admin/text/scope/update', 'perm' => self::UPDATE_PERM. '/'. $group. '/*', 'fields' => $fields ] ],
				];

			return [ [ 'scope' => self::SCOPE, 'door' => self::MANAGE_PERM, 'label' => '/_admin/nav/text', 'areas' => $areas ] ];
		}

		/**
		 *	Whether this account may change one key's value - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					A text key, leading slash and all (eg. "/template/page-home/hero/title")
		 *
		 *	@return 	bool
		 */
		public static function mayUpdate( array &$appData, string $key ): bool {
			return \Nino\Admin\Admin::scoped( $appData, self::SCOPE, self::UPDATE_PERM. $key );
		}

		/**
		 *	How many keys each language of the site still has no text for: those
		 *	with an empty text - none, an empty one, white space or markup with
		 *	nothing in it, as \Nino\Text::isEmpty() reads it - in the language
		 *	while a language that has a text file holds a text of the
		 *	key, the work the panel's own list shows as empty fields. The native
		 *	language is counted like the others: where it has no text for a key
		 *	another language has - a language made the native one that was
		 *	translated into, a feature switched on that had no words of the native
		 *	one - the gap is work too. A language without a text file counts every
		 *	such key, since its pages show the text of another language. Hidden
		 *	(blacklisted) keys and the locale-independent ones are no translation
		 *	work and stay out; nothing is created here - shared by
		 *	\Nino\Modules\Dashboard\Admin::apiSummary
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										locale => count, only those with a count above 0
		 */
		public static function untranslatedCounts( array &$appData ): array {

			$empty	= static fn( mixed $value ): bool => \Nino\Text::isEmpty( is_string( $value ) === true ? $value : null );
			$counts = [];

			foreach( \Nino\Text::entries( $appData, false ) as $entry ) {

				if( $entry['global'] === true || count( array_filter( $entry['values'], static fn( mixed $value ): bool => $empty( $value ) === false ) ) === 0 )
					continue;

				foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale )
					if( $empty( $entry['values'][$locale] ?? null ) === true )
						$counts[$locale] = ( $counts[$locale] ?? 0 ) + 1;
			}

			return $counts;
		}

	}
}
