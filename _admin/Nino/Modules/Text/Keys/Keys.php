<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Text\Keys	Text Keys tab: the keys themselves
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Text {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Keys							Full CRUD for text keys: create, rename, delete, change global/
	 *												per-locale shape, toggle whether a key is hidden from
	 *												the Text panel (/text/blacklist.php) - plus, same as
	 *												the Text panel, edit every key's actual value(s).
	 *												Unlike the Text panel, this one also sees blacklisted keys and can still
	 *												edit/rename/delete them (the blacklist only hides a key
	 *												from the Text panel, not from here). Converting a key between global
	 *												and per-locale, or renaming it, migrates its current
	 *												value(s) rather than discarding them - see _reshaped()/
	 *												apiRename(). Every request that writes several files is all of it
	 *												or none of it - see _step().
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Keys {

		public const string MANAGE_PERM = '/_admin/keys/manage';

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		/**
		 *	This module's action map, merged into \Nino\Admin\Admin::handlePost()'s dispatch
		 *
		 *	@return 	array
		 */
		public static function actions(): array {
			return [
				'keys/list' 			=> [ self::class, 'apiList' ],
				'keys/create' 		=> [ self::class, 'apiCreate' ],
				'keys/save' 			=> [ self::class, 'apiSave' ],
				'keys/savebatch' => [ self::class, 'apiSaveBatch' ],
				'keys/rename' 		=> [ self::class, 'apiRename' ],
				'keys/delete' 		=> [ self::class, 'apiDelete' ],
				'keys/scan' 			=> [ self::class, 'apiScan' ],
				'keys/scanapply' => [ self::class, 'apiScanApply' ],
				'keys/fills' 		=> [ self::class, 'apiFills' ],
			];
		}

		/**
		 *	The activity-log line for a mutating action - see
		 *	\Nino\Admin\Admin::_logAction()
		 *
		 *	@param		string		$action				The dispatched action name
		 *	@param		array			$data					The posted data
		 *
		 *	@return 	string
		 */
		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'keys/create' 		=> 'Add Text Key '. \Nino\Admin\Admin::postString( $data, 'key' ),
				// Only when the format or the limit is posted: the other thing
				// this action does, the shape and the hidden flag, is not logged
				'keys/save' 			=> ( array_key_exists( 'format', $data ) === true || array_key_exists( 'maxlength', $data ) === true )
					? 'Edit Text Key '. \Nino\Admin\Admin::postString( $data, 'key' ). ' ('. implode( ', ', array_filter( [
						array_key_exists( 'format', $data ) === true ? 'format '. ( is_string( $data['format'] ) === true ? $data['format'] : '?' ) : '',
						array_key_exists( 'maxlength', $data ) === true ? 'limit '. ( $data['maxlength'] === null ? 'automatic' : ( is_int( $data['maxlength'] ) === true ? (string) $data['maxlength'] : '?' ) ) : '',
					] ) ). ')'
					: '',
				'keys/rename' 		=> 'Rename Text Key '. \Nino\Admin\Admin::postString( $data, 'key' ). ' to '. \Nino\Admin\Admin::postString( $data, 'newKey' ),
				'keys/delete' 		=> 'Delete Text Key '. \Nino\Admin\Admin::postString( $data, 'key' ),
				// The one action that retires keys in bulk, and the reason this
				// module has a log() at all: an ignored key leaves the scan and
				// the Text panel for good, which is worth a line naming who did it
				'keys/scanapply' => 'Apply Text Scan: '. count( is_array( $data['rows'] ?? null ) ? $data['rows'] : [] ). ' key(s) reviewed',
				default 					=> '',
			};
		}

		/**
		 *	A Dashboard tile: keys the templates use that no text file has yet
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array
		 */
		public static function summary( array &$appData ): array {
			return [ 'value' => self::missingCount( $appData ), 'label' => '/_admin/dashboard/label/keys' ];
		}

		/**
		 *	A tab of the Text pane (see \Nino\Modules\Text\Admin::tabs()) - the uri names the
		 *	hash prefix and the script, the weight orders the strip, and the
		 *	group only says where the permission is listed
		 *
		 *	@return 	array										[ uri, label, weight, group ]
		 */
		public static function nav(): array {
			return [ 'keys', '/_admin/nav/keys', 30, 'structure' ];
		}

		public static function panes(): array {
			return [ 'keys-list', 'keys-form' ];
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/textkeys.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/keys.js' ),
				'/_admin/assets/html-editor.js',
			];
		}

		// A tab's words are the module's words - the same text/ its panel
		// names, said again here so the tab describes itself
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		/**
		 *	List every known text key, blacklisted or not (unlike the Text panel,
		 *	this is exactly where you'd come to un-blacklist one)
		 *	- see \Nino\Text::entries() - and what the form that creates or
		 *	renames a key offers to choose from, 'categories': per namespace the
		 *	categories a key can go in -
		 *
		 *	  - template	the templates directly in templates/ whose name is a
		 *								category (see \Nino\Modules\Template::category()), and common
		 *	  - feature		the keys of the installed features
		 *	  - module		the kernel modules, by their directory in lower case
		 *	  - project		company, website and mail, and the ones keys already use
		 *
		 *	and what names and arranges the rows - the pages, the names of the templates and of the
		 *	features, the order the templates read the keys in - which is the Text panel's own answer
		 *	(see Admin::naming()), so that a row has one name in both
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$keys = array_merge( \Nino\Text::entries( $appData ), self::_retiredOnly( $appData ) );
			usort( $keys, fn( array $a, array $b ) => strcmp( $a['key'], $b['key'] ) );

			\Nino\Http::ok( $request, [
				'keys' 		=> $keys,
				'locales' => \Nino\Admin\Admin::textLocales( $appData ),
				'selectedLocale' => \Nino\Admin\Admin::contentLocale( $appData ),
				'categories' => self::_categories( $appData, $keys ),
				'limitCap' => \Nino\Text::maxlength( \Nino\Text::MAX_LIMIT ),
			] + Admin::naming( $appData, array_column( $keys, 'key' ) ) );
		}

		/**
		 *	The textfills a text may take, for the "[ ]" at the name of a multi-line text and of a text with markup -
		 *	the Text panel's answer (see Admin::apiFills()), asked under this tab's own permission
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
		 *	The categories a key can be created in, per namespace - see apiList()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$keys					The known keys, in \Nino\Text::entries()' shape
		 *
		 *	@return 	array										[ 'template' => [ ... ], 'feature' => [ ... ], 'module' => [ ... ], 'project' => [ ... ] ]
		 */
		private static function _categories( array &$appData, array $keys ): array {

			$template = [];
			foreach( array_filter( glob( \Nino\Filesystem::path( $appData, '/templates' ). '/*.tpl' ) ?: [], 'is_file' ) as $file ) {
				$category = \Nino\Modules\Template::category( basename( $file ) );
				if( $category !== null && $category !== 'common' )
					$template[] = $category;
			}

			// The kernel this workbench runs from - not the project's directory, which is
			// wherever the data are
			$module = [];
			foreach( glob( dirname( __DIR__, 5 ). '/_nino/Nino/Modules/*', GLOB_ONLYDIR ) ?: [] as $dir )
				$module[] = strtolower( basename( $dir ) );

			$shipped = [ 'company', 'website', 'mail' ];
			$project = [];
			foreach( $keys as $entry )
				if( preg_match( '#^/project/([a-z0-9]+(?:-[a-z0-9]+)*)/#', $entry['key'], $match ) === 1 && in_array( $match[1], $shipped, true ) === false )
					$project[] = $match[1];

			$template = array_unique( $template );
			$module 	= array_unique( $module );
			$project 	= array_unique( $project );
			$feature 	= array_map( 'strval', array_keys( \Nino\Features::all( $appData ) ) );

			sort( $template );
			sort( $module );
			sort( $project );
			sort( $feature );

			return [
				'template' => array_merge( [ 'common' ], $template ),
				'feature' 	=> $feature,
				'module' 	=> $module,
				'project' 	=> array_merge( $shipped, $project ),
			];
		}

		/**
		 *	Create a brand new key with an initial value - global.php gets
		 *	one value, or the locale files get the starting value in the
		 *	language the person works in and nothing in the others, depending
		 *	on $isGlobal (see _keyTexts()). A caller that knows the languages -
		 *	the Builder - posts 'values' beside 'value': { locale: text, ... },
		 *	an empty text allowed, each language named gets its text and the
		 *	others none. Every language named has a text file.
		 *
		 *	The key has to follow the grammar of a text key,
		 *	/<namespace>/<category>/<part>/<name> (see
		 *	\Nino\Text::isGrammarKey()): the server decides that, whatever the
		 *	form sent. A key the system writes by itself, /_nino/..., is not
		 *	created by hand. A name that a text, a line of the blacklist or an entry
		 *	of meta.php holds is a 409, keys_exists, as it is for a rename (see
		 *	_retired()): the retired key is deleted first
		 *
		 *	All of it or none of it (see _step()). A request that is sent once more
		 *	after a failure that could not be given back finishes the key where
		 *	every file that holds it comes first in the order the files are
		 *	written in and holds the text this request writes there; any other
		 *	key of the name is a 409
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiCreate( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );
			$isGlobal = ( $data['global'] ?? false ) === true;
			$value 		= \Nino\Admin\Admin::postString( $data, 'value' );
			$values 	= self::_postedValues( $appData, $data );
			$format 	= self::_postedFormat( $data );

			if( \Nino\Text::isGrammarKey( $key ) === false ) {
				\Nino\Http::fail( $request, 400, 'invalid key', 'keys_invalid', [ $key ], 'key' );
				return;
			}

			if( $values === false ) {
				\Nino\Http::fail( $request, 400, 'values name a language that has no text file, or a text that is none' );
				return;
			}

			if( $format === false ) {
				\Nino\Http::fail( $request, 400, 'unknown format', 'keys_format', [], 'format' );
				return;
			}

			// The early refusal, from what this request has read before it holds any lock; the decision is made once more under them
			if( self::_known( $appData, $key ) === true && self::_resumes( $appData, $key, $isGlobal, $value, $format, $values ) === false ) {
				\Nino\Http::fail( $request, 409, 'key already exists', 'keys_exists', [ $key ], 'key' );
				return;
			}

			$values = $isGlobal === true ? null : ( $values ?? [ \Nino\Admin\Admin::contentLocale( $appData ) => $value ] );

			$done = self::_step( $appData, $request, 'keys/create', $isGlobal === true ? [] : self::_createLocales( $appData, $values ), static function( array &$appData ) use ( $key, $isGlobal, $value, $format, $values ): array {

				$steps = self::_resumes( $appData, $key, $isGlobal, $value, $format, $values );

				if( $steps === false )
					return [ 'refuse' => [ 409, 'key already exists', 'keys_exists', [ $key ], 'key' ] ];

				return [ 'steps' => $steps ];
			} );

			if( $done === true )
				\Nino\Http::ok( $request, [ 'ok' => true, 'key' => $key ] );
		}

		/**
		 *	What a request to create a key has to write, on what the files hold: every file that does not hold the key with the
		 *	text of the request, in the order the request writes them - the texts, then the format that was chosen. A key that is
		 *	there is a key to finish where the files that hold it come first in that order and hold the text this request writes
		 *	in each, and a request that has nothing left to write on it is a key that exists
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					A key that passed \Nino\Text::isGrammarKey()
		 *	@param		bool			$isGlobal			Whether it lives in global.php
		 *	@param		string		$value				The starting value
		 *	@param		string|null	$format			The format it is kept in, null to read it from the value
		 *	@param		array|null	$values				The text of each language, null for $value in the working language alone
		 *
		 *	@return 	array|false							Virtual path => content to write, false for a key that is there and no key to finish
		 */
		private static function _resumes( array &$appData, string $key, bool $isGlobal, string $value, ?string $format, ?array $values ): array|false {

			// A name that a line of the blacklist or an entry of meta.php holds is taken, though no text holds it: the retired key is
			// deleted first, as a rename onto the name requires. A request that failed leaves its texts before its format and never a
			// line of the blacklist, so a name that is retired is no key to finish
			if( self::_retired( $appData, $key ) === true )
				return false;

			$bracket = '[['. $key. ']]';
			$texts 	 = self::_keyTexts( $appData, $key, $isGlobal, $value, $format, $isGlobal === true ? null : ( $values ?? [ \Nino\Admin\Admin::contentLocale( $appData ) => $value ] ) );
			$held 	 = [];
			$steps 	 = [];
			$gap 		 = false;
			$fits 	 = true;

			foreach( array_merge( [ '/text/global.php' ], self::_languageFiles( $appData ) ) as $file )
				if( array_key_exists( $bracket, self::_fresh( $appData, $file ) ) === true )
					$held[] = $file;

			foreach( $texts as $file => $text ) {

				$content = self::_fresh( $appData, $file );

				if( array_key_exists( $bracket, $content ) === true ) {

					// A file that holds the key after one that does not, or holds another text, is no start of this request's own
					if( $gap === true || $content[$bracket] !== $text )
						$fits = false;

					continue;
				}

				$gap = true;
				$content[$bracket] = $text;
				$steps[$file] = $content;
			}

			$texted = $steps !== [];

			// A format that was chosen is remembered; one that was only detected is not, it follows the value
			if( is_string( $format ) === true )
				$steps += self::_listings( $appData, $key, null, [ 'format' => $format, 'maxlength' => null ] );

			if( $held === [] )
				return $steps;

			// A key that stands in every file of the request is a key that exists, whatever format is posted: a request that
			// failed leaves the texts it wrote before the format, and a format that was lost with it is not put on a key that is
			// there. Only a text still to be written is a request to finish
			return $fits === true && count( array_intersect( $held, array_keys( $texts ) ) ) === count( $held ) && $texted === true ? $steps : false;
		}

		/**
		 *	The languages a key is created in: the languages of the site and the ones the request names
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$values				locale => text
		 *
		 *	@return 	array
		 */
		private static function _createLocales( array &$appData, array $values ): array {
			return array_values( array_unique( array_merge( \Nino\Locales::getAvailableLocales( $appData ), array_keys( $values ) ) ) );
		}

		/**
		 *	One key's starting value, file by file, in the order it is written - into global.php once, or into the
		 *	locale files: the value in the working language (see
		 *	\Nino\Admin\Admin::contentLocale()) and an empty text in every other
		 *	language of the site. A page then shows the text of the native language
		 *	until the language has one of its own, and says it is another language's
		 *	(see \Nino\Html::getFills()), and the Dashboard counts the gap - where
		 *	the same words in every language read as translated and were counted by
		 *	nobody. A caller that knows the languages hands $values, locale => text,
		 *	an empty text allowed: each language named gets its text and the others
		 *	none. Shared by apiCreate() and apiScanApply(), which create keys on
		 *	exactly the same terms: one starting value, to be translated later (see
		 *	the Translations tab's export/import round-trip)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					A key that passed \Nino\Text::isGrammarKey()
		 *	@param		bool			$isGlobal			Whether it lives in global.php
		 *	@param		string		$value				The starting value
		 *	@param		string|null	$format			The format it is kept in, null to read it from the value
		 *	@param		array|null	$values				The text of each language, null where it is global
		 *
		 *	@return 	array										Virtual path => the text the file gets, through the whitelist of the format
		 */
		private static function _keyTexts( array &$appData, string $key, bool $isGlobal, string $value, ?string $format, ?array $values ): array {

			if( $isGlobal === true )
				// Like any value saved from the workbench: through the format's whitelist, with the shortcodes taken out
				return [ '/text/global.php' => \Nino\Text::sanitizeValue( $value, $format ?? \Nino\Html::detectFormat( $value ) ) ];

			$values ??= [ \Nino\Admin\Admin::contentLocale( $appData ) => $value ];
			$format ??= \Nino\Html::detectFormat( implode( ' ', $values ) );
			$texts 	= [];

			// Each language's text through the whitelist as well. A language the site
			// does not serve gets the key where a text is named for it, and the
			// languages of the site always
			foreach( self::_createLocales( $appData, $values ) as $locale )
				$texts['/text/'. $locale. '.php'] = \Nino\Text::sanitizeValue( $values[$locale] ?? '', $format );

			return $texts;
		}

		/**
		 *	The texts a key is created with, language by language: the posted
		 *	'values', which name only languages that have a text file and hold
		 *	only texts - or null where the post has none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$data					The posted payload
		 *
		 *	@return 	array|false|null				locale => text; false for values that are none or name a language the project has no text file of
		 */
		private static function _postedValues( array &$appData, array $data ): array|false|null {

			if( array_key_exists( 'values', $data ) === false )
				return null;

			if( is_array( $data['values'] ) === false )
				return false;

			$textLocales = \Nino\Locales::getTextLocales( $appData );

			foreach( $data['values'] as $locale => $text )
				if( is_string( $text ) === false || in_array( $locale, $textLocales, true ) === false )
					return false;

			return $data['values'];
		}

		/**
		 *	Every key that is in /text/blacklist.php or has an entry in meta.php and is in no text file at
		 *	all, shaped like a \Nino\Text::entries() entry.
		 *
		 *	The scan form's "ignore" writes exactly this: a key retired
		 *	without ever being given a value (see apiScanApply()). A name
		 *	that only meta.php holds - the format and the limit a deleted key
		 *	left, or one that was set before a text was - is as taken as such a
		 *	key (see _retired()). \Nino\Text::entries() enumerates global.php
		 *	and the locale files, so such a key appears in none of them - and a
		 *	key nothing lists is a key nobody can un-ignore or delete. This
		 *	tab is the one screen that sees blacklisted keys at all, so this is
		 *	where they belong.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										Entries in \Nino\Text::entries()' shape
		 */
		private static function _retiredOnly( array &$appData ): array {

			$known = [];
			foreach( \Nino\Text::entries( $appData ) as $entry )
				$known[$entry['key']] = true;

			// Empty in every locale, and per-locale rather than global - the
			// shape a key gets when the scan form creates one
			$values = [];
			foreach( \Nino\Locales::getTextLocales( $appData ) as $locale )
				$values[$locale] = null;

			$entries = [];
			$meta 	 = \Nino\Text::meta( $appData );

			foreach( array_unique( array_merge( array_keys( \Nino\Text::blacklist( $appData ) ), array_keys( $meta ) ) ) as $key ) {

				if( isset( $known[$key] ) === true )
					continue;

				$format = $meta[$key]['format'] ?? 'plain';

				$entries[] = [
					'key' 				=> $key,
					'global' 			=> false,
					'blacklisted' => isset( \Nino\Text::blacklist( $appData )[$key] ),
					'html' 				=> $format !== 'plain',
					'format' 			=> $format,
					'formatSet' 	=> isset( $meta[$key]['format'] ),
					// What \Nino\Text::entries() itself gives an empty value,
					// so an un-ignored key keeps the same counter it had a
					// moment before
					'maxlength' 	=> $meta[$key]['maxlength'] ?? \Nino\Text::maxlength(),
					'maxlengthSet' => isset( $meta[$key]['maxlength'] ),
					'keyLimit' 		=> $meta[$key]['maxlength'] ?? \Nino\Text::maxlength(),
					'limits' 			=> array_fill_keys( array_keys( $values ), $meta[$key]['maxlength'] ?? \Nino\Text::maxlength() ),
					'empty' 			=> array_keys( $values ),
					'values' 			=> $values,
				];
			}

			return $entries;
		}

		/**
		 *	Whether a save would change the shape of a key of the system: whether it is one text for all languages, or the format it is saved with
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *	@param		array|null	$entry				The key's entry, null for a key that only the blacklist holds
		 *	@param		bool		$isGlobal			Whether the request says it is one text for all languages
		 *	@param		bool		$formatPosted	Whether the request names a format
		 *	@param		string|null	$format				The format it names, null for 'auto'
		 *
		 *	@return 	bool
		 */
		private static function _reshapes( array &$appData, string $key, ?array $entry, bool $isGlobal, bool $formatPosted, ?string $format ): bool {

			if( $entry === null )
				return $isGlobal === true || ( $formatPosted === true && ( $format !== null || isset( \Nino\Text::meta( $appData )[$key]['format'] ) === true ) );

			if( $entry['global'] !== $isGlobal )
				return true;

			if( $formatPosted === false )
				return false;

			if( $format === 'plain' && str_starts_with( $key, '/_nino/webpage/' ) === true )
				return false;

			$detected = 0;
			foreach( $entry['values'] as $value )
				if( $value !== null )
					$detected = max( $detected, (int) array_search( \Nino\Html::detectFormat( (string) $value ), \Nino\Html::FORMATS, true ) );

			return ( $format ?? \Nino\Html::FORMATS[$detected] ) !== $entry['format'];
		}

		/**
		 *	One step of the Keys tab that writes several files, all of it or none of it. Every file the step reads or writes is locked
		 *	first, in the order of \Nino\Journal::order(), and what the step decides - that a key is there, that a name is free, the
		 *	shape a key has - it decides on what the files hold with those locks held. Each file is then written once, with the lock kept,
		 *	in the order the decision names; the first one that cannot be written ends the step, and what was written is given back, the last
		 *	write first, until a file cannot be given back: the files before it stay as they were written, so that what is left is a prefix
		 *	of the writes, and the writes are ordered so that no prefix loses a text.
		 *	The locks are let go when the step is over, whichever way it ends
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$action				The dispatched action, for the line of the log
		 *	@param		array 		$locales			Languages whose text file is locked and may be made, besides the ones that have one
		 *	@param		callable	$decide				function( array &$appData ): array - [ 'refuse' => the arguments of \Nino\Http::fail() after the request ] or [ 'steps' => virtual path => the content it is to hold, in the order they are written ]
		 *
		 *	@return 	bool										True where every file is written; false where the request is answered with a refusal or a failure
		 */
		private static function _step( array &$appData, array &$request, string $action, array $locales, callable $decide ): bool {

			// A file that is made is made beside its siblings
			\Nino\Filesystem::forceDir( $appData, '/text' );

			$taken = self::_lock( $appData, $locales );

			if( is_string( $taken ) === true ) {
				self::_failed( $appData, $request, $action, $taken, [], [ $taken ] );
				return false;
			}

			try {

				$plan = $decide( $appData );

				if( isset( $plan['refuse'] ) === true ) {
					\Nino\Http::fail( $request, ...$plan['refuse'] );
					return false;
				}

				$steps 		= self::_changing( $appData, $plan['steps'] );
				$journal 	= [];
				$failed 	= self::_write( $appData, $steps, $journal );

				if( $failed === null )
					return true;

				self::_failed( $appData, $request, $action, $failed, \Nino\Journal::unwind( $appData, $journal ), array_keys( $steps ) );

				return false;
			}
			finally {
				\Nino\Journal::unlock( $appData, $taken );
			}
		}

		/**
		 *	The files of a step that are to change: a file that holds what it is to be written with is left alone
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$steps				Virtual path => the content it is to hold
		 *
		 *	@return 	array
		 */
		private static function _changing( array &$appData, array $steps ): array {
			return array_filter( $steps, static fn( array $content, string $path ): bool => self::_fresh( $appData, $path ) !== $content, ARRAY_FILTER_USE_BOTH );
		}

		/**
		 *	Write the files of a step, each once with its lock kept, in the order they stand in. The first that cannot be written
		 *	ends it; what was written is left in $journal for the caller to give back
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$steps				Virtual path => the content it is to hold
		 *	@param		array 		&$journal			(reference) What \Nino\Journal::edit() noted
		 *
		 *	@return 	string|null							The path that could not be written, null where all were
		 */
		private static function _write( array &$appData, array $steps, array &$journal ): ?string {

			try {

				foreach( $steps as $path => $content )
					if( \Nino\Journal::edit( $appData, $journal, (string) $path, static fn(): array => $content, false, true ) === false )
						return (string) $path;
			}
			catch( \Throwable $failure ) {

				\Nino\Journal::unwind( $appData, $journal );

				throw $failure;
			}

			return null;
		}

		/**
		 *	The locks of a step: global.php, the blacklist, meta.php and the file of every language that has one or is named, all of
		 *	them or none. Every writer of the tab asks for meta.php - a save that only hides a key too, which then fails where the lock
		 *	cannot be had - but the scan, which never writes it. The languages are read once more with the locks held: a file that
		 *	was made while the locks were taken is a language the step has to lock as well, so the locks are let go and taken anew
		 *	with it. Four rounds
		 *	are as many as a language file can be made in while one request waits for its locks - a language is made by hand or by the
		 *	Language panel, once; after the fourth the locks that are held stand, and a file made after them is read and not locked
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$locales			Languages besides the ones that have a text file
		 *	@param		bool			$meta					Whether meta.php is locked: every step but the scan
		 *
		 *	@return 	array|string						What \Nino\Journal::lock() took, or the path whose lock could not be had
		 */
		private static function _lock( array &$appData, array $locales, bool $meta = true ): array|string {

			for( $round = 0; ; $round++ ) {

				$files = self::_files( $appData, $locales, $meta );
				$taken = \Nino\Journal::lock( $appData, $files );

				if( is_string( $taken ) === true || $round >= 4 || array_diff( self::_files( $appData, $locales, $meta ), $files ) === [] )
					return $taken;

				\Nino\Journal::unlock( $appData, $taken );
			}
		}

		/**
		 *	The files a step locks
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$locales			Languages besides the ones that have a text file
		 *	@param		bool			$meta					Whether meta.php is one of them
		 *
		 *	@return 	array
		 */
		private static function _files( array &$appData, array $locales, bool $meta ): array {

			$files = array_merge( [ '/text/global.php', '/text/blacklist.php' ], $meta === true ? [ \Nino\Text::META_PATH ] : [] );

			foreach( array_unique( array_merge( \Nino\Locales::getTextLocales( $appData ), $locales ) ) as $locale )
				$files[] = '/text/'. $locale. '.php';

			return $files;
		}

		/**
		 *	The text file of every language that has one, in the order of \Nino\Locales::getTextLocales()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										Virtual paths
		 */
		private static function _languageFiles( array &$appData ): array {
			return array_map( static fn( string $locale ): string => '/text/'. $locale. '.php', \Nino\Locales::getTextLocales( $appData ) );
		}

		/**
		 *	A file of the project as it is on the disk, as an array: what a step decides on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A virtual path
		 *
		 *	@return 	array
		 */
		private static function _fresh( array &$appData, string $path ): array {

			$content = \Nino\Journal::read( $appData, $path, [] );

			return is_array( $content ) === true ? $content : [];
		}

		/**
		 *	Whether a text file, the blacklist or meta.php holds a key
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *
		 *	@return 	bool
		 */
		private static function _known( array &$appData, string $key ): bool {
			return \Nino\Text::entry( $appData, $key ) !== null || isset( \Nino\Text::blacklist( $appData )[$key] ) === true || array_key_exists( $key, self::_fresh( $appData, \Nino\Text::META_PATH ) ) === true;
		}

		/**
		 *	Whether a name is retired: no text need hold it, a line of the blacklist or an entry of meta.php does. A key that is
		 *	created or renamed onto such a name would take the line and the format of the key that was retired
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *
		 *	@return 	bool
		 */
		private static function _retired( array &$appData, string $key ): bool {
			return in_array( $key, self::_fresh( $appData, '/text/blacklist.php' ), true ) === true || array_key_exists( $key, self::_fresh( $appData, \Nino\Text::META_PATH ) ) === true;
		}

		/**
		 *	The changes a step makes to the blacklist and to meta.php for a key, in that order, as the files are to be written: only
		 *	the one that is to change is in the answer
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *	@param		bool|null	$blacklisted	Whether it is to be listed, null for as it is
		 *	@param		array|null	$changes			What \Nino\Text::metaChanged() is asked for, null for none
		 *	@param		bool			$metaFirst		Whether meta.php is written before the blacklist
		 *
		 *	@return 	array										Virtual path => content
		 */
		private static function _listings( array &$appData, string $key, ?bool $blacklisted, ?array $changes, bool $metaFirst = false ): array {

			$steps = [];
			$list  = $blacklisted === null ? null : \Nino\Text::blacklistChanged( self::_fresh( $appData, '/text/blacklist.php' ), $key, $blacklisted );
			$meta  = $changes === null ? null : \Nino\Text::metaChanged( self::_fresh( $appData, \Nino\Text::META_PATH ), $key, $changes );

			if( $metaFirst === true && $meta !== null )
				$steps[\Nino\Text::META_PATH] = $meta;

			if( $list !== null )
				$steps['/text/blacklist.php'] = $list;

			if( $metaFirst === false && $meta !== null )
				$steps[\Nino\Text::META_PATH] = $meta;

			return $steps;
		}

		/**
		 *	Answer a step that could not be written: where no file holds part of the request, nothing is changed (500, keys_incomplete,
		 *	and no line of the log); where a file could not be given back or earlier rows of the request stand, the files that hold part
		 *	of it are named (500, keys_unrestored, a warning for the files that could not be given back, and a line of the log, which is the
		 *	only trace of a request that changed files and said so with an error: handlePost() logs an answer that is 200 alone)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$action				The dispatched action
		 *	@param		string		$failed				The path that could not be written or locked
		 *	@param		array 		$lost					The paths that could not be given back
		 *	@param		array 		$planned			The paths the step was to write
		 *	@param		array 		$done					Paths of earlier steps of the request that stand
		 *	@param		array 		$extra				More fields of the answer
		 *	@param		string|null	$line					The line of the log, null for the one of the action
		 *
		 *	@return 	void
		 */
		private static function _failed( array &$appData, array &$request, string $action, string $failed, array $lost, array $planned, array $done = [], array $extra = [], ?string $line = null ): void {

			// What holds part of the request: the files of the rows that stand and the files that could not be given back
			$written = array_values( array_unique( array_merge( $done, $lost ) ) );

			if( $written === [] )
				\Nino\Http::fail( $request, 500, 'could not be written', 'keys_incomplete', [ $failed ] );
			else {

				if( $lost !== [] )
					trigger_error( 'Text keys: "'. $action. '" failed and could not give back '. implode( ', ', $lost ), E_USER_WARNING );

				\Nino\Http::fail( $request, 500, 'could not be written and not be given back', 'keys_unrestored', [ implode( ', ', $written ) ] );
			}

			$request['/nino/http/response']['body'] += $extra + [ 'written' => $written, 'unwritten' => array_values( array_diff( $planned, $lost ) ) ];

			if( $written === [] )
				return;

			$data = \Nino\Admin\Admin::postData();
			$user = \Nino\Auth::getCurrentUser( $appData );
			$line ??= self::log( $action, $data );

			if( $line === '' )
				$line = 'Edit Text Key '. \Nino\Admin\Admin::postString( $data, 'key' );

			if( $user !== false )
				\Nino\Admin\Admin::record( $appData, $user['mail'], $line. ' (incomplete: '. implode( ', ', $written ). ')' );
		}


		/**
		 *	Whether a key is one of the system's: /_nino/..., named after a page's Element-URI or a language's code, and /_admin/..., the
		 *	words of the workbench. The code that reads one asks for its name and its shape, and only its value is edited
		 *
		 *	@param		string		$key
		 *
		 *	@return 	bool
		 */
		private static function _isSystem( string $key ): bool {
			return str_starts_with( $key, '/_nino/' ) === true || str_starts_with( $key, '/_admin/' ) === true;
		}

		/**
		 *	Whether a key exists in the blacklist or in meta.php and in no text file - see
		 *	_retiredOnly(). Such a key is still editable here (un-ignoring
		 *	and deleting are the two things that have to work on it), it just
		 *	has no value to migrate or remove
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *
		 *	@return 	bool
		 */
		private static function _isRetiredOnly( array &$appData, string $key ): bool {
			return \Nino\Text::entry( $appData, $key ) === null && self::_retired( $appData, $key ) === true;
		}

		/**
		 *	Edit an existing key's global/per-locale shape, blacklist status,
		 *	format and limit. Converting shape migrates the current value(s)
		 *	instead of discarding them: global -> per-locale copies the one value
		 *	into every locale; per-locale -> global keeps the native
		 *	locale's value (falling back to the first non-empty one).
		 *
		 *	The format ('auto' or one of \Nino\Html::FORMATS) and the limit (an
		 *	int, null or '' for automatic) are optional: a request that leaves
		 *	one out leaves it as it is, so a caller that changes only the shape
		 *	sends neither. A format that is set converts every stored value to it
		 *	(see _reshaped()); 'auto' only forgets the choice, the values
		 *	stay as they are. A limit below the longest text the key holds is
		 *	refused, counted as the field counts it (see _longest()); the limit
		 *	the key has is kept where a text is longer than it (see _limitShort()).
		 *	A key of the system (see _isSystem()) keeps its shape: a request that
		 *	changes whether it is global, or leaves it another format than it has
		 *	(plain is always allowed for a /_nino/webpage/ key), is
		 *	refused with 400 and keys_system, and nothing is written
		 *
		 *	The shape is decided on the key as the files hold it under the locks of
		 *	the step (see _step()): a save that leaves a key the shape it has
		 *	writes no language file, and one that changes it writes the target
		 *	before the source (see _reshaped()). All of it or none of it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSave( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );
			$isGlobal = ( $data['global'] ?? false ) === true;
			$blacklisted = ( $data['blacklisted'] ?? false ) === true;

			$formatPosted = array_key_exists( 'format', $data );
			$limitPosted 	= array_key_exists( 'maxlength', $data );
			$format 			= self::_postedFormat( $data );
			$limit 				= self::_postedLimit( $data );

			$entry = \Nino\Text::entry( $appData, $key );

			// A key the scan form retired has no value anywhere, so
			// \Nino\Text::entry() does not know it - but unticking "hidden" on
			// it is precisely how it comes back, and that is a save like any
			// other. There is simply no shape to convert
			if( $entry === null && self::_isRetiredOnly( $appData, $key ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown key' );
				return;
			}

			if( $format === false ) {
				\Nino\Http::fail( $request, 400, 'unknown format', 'keys_format', [], 'format' );
				return;
			}

			if( $limit === false ) {
				\Nino\Http::fail( $request, 400, 'invalid limit', 'keys_limit', [ \Nino\Text::MAX_LIMIT ], 'maxlength' );
				return;
			}

			// The shape of a key of the system - one text for every language or one for each, and the format it is saved with - is what the code that
			// reads it expects: sending what it has passes, a change does not. The format counts as what the key has after the request (the one posted,
			// for 'auto' the one its texts are detected as). The one way out is plain for a page's detail, whose text lands in attributes on the site.
			// A key with no text, only a line of the blacklist, has no shape to write at all. Hiding it and its limit are the Text panel's to decide
			if( self::_isSystem( $key ) === true && self::_reshapes( $appData, $key, $entry, $isGlobal, $formatPosted, $format ) === true ) {
				\Nino\Http::fail( $request, 400, 'the shape of a key of the system is not changed', 'keys_system', [ $key ], 'key' );
				return;
			}

			if( self::_limitShort( $entry, $limit, $format ) === true ) {
				\Nino\Http::fail( $request, 400, 'limit below the current text', 'keys_limit_short', [ self::_longest( $entry, $format ) ], 'maxlength' );
				return;
			}

			// The early refusals above were made on what this request read before it held any lock; every one that depends on the
			// key's files is made once more under them, and the writes are composed from what they hold
			$done = self::_step( $appData, $request, 'keys/save', [], static function( array &$appData ) use ( $key, $isGlobal, $blacklisted, $formatPosted, $limitPosted, $format, $limit ): array {

				$entry = \Nino\Text::entry( $appData, $key );

				if( $entry === null && self::_isRetiredOnly( $appData, $key ) === false )
					return [ 'refuse' => [ 404, 'unknown key' ] ];

				if( self::_isSystem( $key ) === true && self::_reshapes( $appData, $key, $entry, $isGlobal, $formatPosted, $format ) === true )
					return [ 'refuse' => [ 400, 'the shape of a key of the system is not changed', 'keys_system', [ $key ], 'key' ] ];

				if( self::_limitShort( $entry, $limit, $format ) === true )
					return [ 'refuse' => [ 400, 'limit below the current text', 'keys_limit_short', [ self::_longest( $entry, $format ) ], 'maxlength' ] ];

				$changes = [];

				if( $formatPosted === true )
					$changes['format'] = $format;

				if( $limitPosted === true )
					$changes['maxlength'] = $limit;

				// The texts first, then meta.php, then the blacklist
				$steps = $entry === null ? [] : self::_reshaped( $appData, $key, $entry, $isGlobal, $format );

				return [ 'steps' => $steps + self::_listings( $appData, $key, $blacklisted, $changes === [] ? null : $changes, true ) ];
			} );

			if( $done === true )
				\Nino\Http::ok( $request );
		}

		/**
		 *	The longest text of a key as its field counts it - \Nino\Text::length() of the text as it is typed, in UTF-16 code units -
		 *	which is the unit of the limit everywhere: the counter, the field and saveBatch(). Counted in characters of Unicode, an
		 *	emoji was one where the field counts two, and a limit of 3 was taken for a text the field counts as 6 (measured on keys/save)
		 *
		 *	The texts are counted as the save leaves them: where it chooses another format than the key has, each text is converted to it
		 *	the way _reshaped() writes it, so that the limit is held to the texts that will be stored and not to the ones that are replaced
		 *
		 *	@param		array 		$entry				An entry of \Nino\Text::entries()
		 *	@param		string|null	$format				The format the save chooses, null where it chooses none
		 *
		 *	@return 	int
		 */
		private static function _longest( array $entry, ?string $format ): int {

			$kept 		= $format ?? $entry['format'];
			$longest 	= 0;

			foreach( $entry['values'] as $value ) {

				if( $value === null )
					continue;

				$stored = $kept === $entry['format'] ? (string) $value : \Nino\Text::sanitizeValue( (string) $value, $kept );
				$longest = max( $longest, \Nino\Text::length( \Nino\Text::typed( $stored, $kept ), $kept ) );
			}

			return $longest;
		}

		/**
		 *	Whether a limit a request names is below the longest text of the key: a limit that changes to under the text is refused,
		 *	the limit the key has already is kept as it is - a text written longer by a writer that holds no limit (an import, the
		 *	details of a page) left the form of the key no save of its format or of its switches otherwise, since the form posts its limit
		 *
		 *	@param		array|null	$entry				An entry of \Nino\Text::entries(), null for a key with no text
		 *	@param		int|null		$limit				The limit posted, null for automatic
		 *	@param		string|null	$format				The format the save chooses, null where it chooses none (see _longest())
		 *
		 *	@return 	bool
		 */
		private static function _limitShort( ?array $entry, ?int $limit, ?string $format ): bool {

			if( $limit === null || $entry === null || ( $entry['maxlengthSet'] === true && $entry['keyLimit'] === $limit ) )
				return false;

			return $limit < self::_longest( $entry, $format );
		}

		/**
		 *	The format a request names: a name from \Nino\Html::FORMATS, null for
		 *	'auto' or when it names none, false for anything else
		 *
		 *	@param		array 		$data					The posted data
		 *
		 *	@return 	string|false|null
		 */
		private static function _postedFormat( array $data ): string|false|null {

			$format = $data['format'] ?? null;

			if( $format === null || $format === '' || $format === 'auto' )
				return null;

			return ( is_string( $format ) === true && in_array( $format, \Nino\Html::FORMATS, true ) === true ) ? $format : false;
		}

		/**
		 *	The limit a request names: a whole number from 1 to
		 *	\Nino\Text::MAX_LIMIT, null for none (automatic), false for anything else
		 *
		 *	@param		array 		$data					The posted data
		 *
		 *	@return 	int|false|null
		 */
		private static function _postedLimit( array $data ): int|false|null {

			$limit = $data['maxlength'] ?? null;

			if( $limit === null || $limit === '' )
				return null;

			if( is_string( $limit ) === true && ctype_digit( $limit ) === true )
				$limit = (int) $limit;

			return ( is_int( $limit ) === true && $limit >= 1 && $limit <= \Nino\Text::MAX_LIMIT ) ? $limit : false;
		}

		/**
		 *	Save several keys' values in one request - see \Nino\Text::saveBatch().
		 *	Unlike the Text panel, a blacklisted key is still a valid save target here -
		 *	blacklist only hides a key from the Text panel, not from this one. A text
		 *	longer than the limit of its language is refused in its key's result,
		 *	with the code text_too_long, as in the Text panel.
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

			\Nino\Http::ok( $request, [ 'results' => \Nino\Text::saveBatch( $appData, $items, true, true ) ] );
		}

		/**
		 *	Rename a key, moving its current value(s) and blacklist status
		 *	to the new name - the file(s)/shape don't change, only the
		 *	bracket key itself. A key that stands in global.php and in language
		 *	files as well moves in all of them.
		 *
		 *	The new name has to follow the grammar (see apiCreate()). A key
		 *	of the system - /_nino/..., named after a page's Element-URI or a
		 *	language's code - and one of the workbench - /_admin/... - is not
		 *	renamed here: its name is what the code that reads it asks for,
		 *	only its value is editable. Every other key, however it is formed,
		 *	can be renamed to one that follows the grammar
		 *
		 *	All of it or none of it (see _step()), and the name is free or the
		 *	rename is a 409 on what the files hold under the locks: a name that a
		 *	text holds, and a name that has a line of the blacklist or an entry of
		 *	meta.php, are taken. A request that
		 *	is sent once more after a failure that could not be given back finishes
		 *	the rename where the new name stands in the files that come first in
		 *	the order they are written in and the old name in all the others, in
		 *	one shape; a blacklist line or a format left under the old name once
		 *	every text has moved is no such state and answers 409
		 *
		 *	The answer lists what still names the old key and is not changed - see _report()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiRename( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 	= \Nino\Admin\Admin::postData();
			$key 		= \Nino\Admin\Admin::postString( $data, 'key' );
			$newKey = \Nino\Admin\Admin::postString( $data, 'newKey' );

			if( \Nino\Text::isGrammarKey( $newKey ) === false ) {
				\Nino\Http::fail( $request, 400, 'invalid new key', 'keys_invalid', [ $newKey ], 'newKey' );
				return;
			}

			if( self::_isSystem( $key ) === true ) {
				\Nino\Http::fail( $request, 400, 'a key of the system is not renamed', 'keys_system', [ $key ], 'key' );
				return;
			}

			// The early refusal, from what this request has read before it holds any lock; the decision is made once more under them
			if( self::_known( $appData, $key ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown key' );
				return;
			}

			// Renaming a key to the name it already has is the no-op the
			// collision check below already treats it as - but it has to
			// return before any write, whose "write the new
			// key, unset the old one" pair collapses into a plain delete
			// when both brackets are the same string. This tab's own
			// assets/keys.js guards it in the ui (see _renameKey()); the
			// endpoint has to guard it too, or a
			// direct post drops the value from every locale file and still
			// answers 200
			if( $newKey === $key ) {
				\Nino\Http::ok( $request, [ 'ok' => true, 'key' => $newKey, 'references' => [] ] );
				return;
			}

			$done = self::_step( $appData, $request, 'keys/rename', [], static function( array &$appData ) use ( $key, $newKey ): array {

				$entry 	= \Nino\Text::entry( $appData, $key );
				$taken 	= \Nino\Text::entry( $appData, $newKey );
				$list 	= self::_fresh( $appData, '/text/blacklist.php' );
				$meta 	= self::_fresh( $appData, \Nino\Text::META_PATH );

				if( $entry === null && in_array( $key, $list, true ) === false && array_key_exists( $key, $meta ) === false )
					return [ 'refuse' => [ 404, 'unknown key' ] ];

				$exists = [ 'refuse' => [ 409, 'key already exists', 'keys_exists', [ $newKey ], 'newKey' ] ];

				// A name that has a line of the blacklist or an entry of meta.php is taken, though no text holds it: the retired key or the
				// left-over entry is deleted first, and a rename that failed never leaves either under the new name
				if( self::_retired( $appData, $newKey ) === true )
					return $exists;
				$steps 	= [];

				// A key with no text, which only the blacklist or meta.php holds: moving the lines is the whole rename. Writing
				// through the locale files as below would create the empty key in every one of them, which is the opposite of
				// what retiring it meant
				if( $entry === null && $taken !== null )
					return $exists;

				if( $entry !== null ) {

					$old 		= '[['. $key. ']]';
					$new 		= '[['. $newKey. ']]';
					$files 	= $entry['global'] === true ? [ '/text/global.php' ] : self::_languageFiles( $appData );
					$moved 	= [];

					if( $taken !== null ) {

						// A rename that could not be given back leaves the new name in the files that come first and the old one in the
						// rest: this request moves what is left. Any other file that holds the new name is a name that is taken
						$gap 		= false;

						$resume = $entry['global'] === false && $taken['global'] === false;

						foreach( $files as $file ) {

							$content = self::_fresh( $appData, $file );

							if( array_key_exists( $new, $content ) === false )
								$gap = true;
							else if( array_key_exists( $old, $content ) === false && $gap === false )
								$moved[] = $file;
							else
								$resume = false;
						}

						if( $resume === false || $moved === [] )
							return $exists;
					}

					// A key that stands in global.php and in a language file as well reads as the text of global.php; the copy in the
					// language is the key under its old name once global.php has let it go, so it moves with it
					$copies = [];

					if( $entry['global'] === true )
						foreach( self::_languageFiles( $appData ) as $file )
							if( array_key_exists( $old, self::_fresh( $appData, $file ) ) === true )
								$copies[] = $file;

					foreach( array_merge( array_diff( $files, $moved ), $copies ) as $file ) {

						$content = self::_fresh( $appData, $file );
						$content[$new] = $content[$old] ?? '';
						unset( $content[$old] );
						$steps[$file] = $content;
					}
				}

				// The blacklist: the old line out and the new one in, in one write
				$listed = \Nino\Text::blacklistChanged( $list, $key, false );

				if( $listed !== null )
					$steps['/text/blacklist.php'] = \Nino\Text::blacklistChanged( $listed, $newKey, true ) ?? $listed;

				$moves = \Nino\Text::metaMoved( $meta, $key, $newKey );

				if( $moves !== null )
					$steps[\Nino\Text::META_PATH] = $moves;

				return [ 'steps' => $steps ];
			} );

			if( $done === true )
				\Nino\Http::ok( $request, [ 'ok' => true, 'key' => $newKey, 'references' => self::_report( $appData, $key, $newKey ) ] );
		}

		/**
		 *	Delete a key entirely - its value(s) from global.php and every
		 *	locale file that holds it (a key that stands in both shapes leaves
		 *	both), its blacklist entry if any and its format and limit. A
		 *	key that only the blacklist or meta.php still holds is deleted as well.
		 *	A key of the system (see _isSystem()) is not deleted: 400, keys_system,
		 *	nothing written. All of it or none of it (see _step()): where a file
		 *	cannot be written the files written before it are given back, and a
		 *	second request finishes what a failed give back left. The answer lists
		 *	what still names the key and is not changed - see _report()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDelete( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$key 	= \Nino\Admin\Admin::postString( $data, 'key' );

			if( self::_isSystem( $key ) === true ) {
				\Nino\Http::fail( $request, 400, 'a key of the system is not deleted', 'keys_system', [ $key ], 'key' );
				return;
			}

			// The early refusal, from what this request has read before it holds any lock; the decision is made once more under them
			if( self::_known( $appData, $key ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown key' );
				return;
			}

			$done = self::_step( $appData, $request, 'keys/delete', [], static function( array &$appData ) use ( $key ): array {

				if( self::_known( $appData, $key ) === false )
					return [ 'refuse' => [ 404, 'unknown key' ] ];

				$entry 		= \Nino\Text::entry( $appData, $key );
				$bracket 	= '[['. $key. ']]';
				$steps 		= [];

				// The files in the order they are written: global.php, then every language, then the blacklist, then meta.php. A key that
				// stands in global.php and in a language as well reads as the one text of global.php, and the copy in the language is
				// a key of its own once global.php lets it go: it leaves every file that holds it
				foreach( $entry === null ? [] : array_merge( [ '/text/global.php' ], self::_languageFiles( $appData ) ) as $file ) {

					$content = self::_fresh( $appData, $file );

					if( array_key_exists( $bracket, $content ) === true ) {
						unset( $content[$bracket] );
						$steps[$file] = $content;
					}
				}

				return [ 'steps' => $steps + self::_listings( $appData, $key, false, [ 'format' => null, 'maxlength' => null ] ) ];
			} );

			if( $done === true )
				\Nino\Http::ok( $request, [ 'ok' => true, 'references' => self::_report( $appData, $key, null ) ] );
		}

		/**
		 *	What a save writes to the files of a key that is there: its value(s) moved between global.php and every locale file, and
		 *	brought into the format that was chosen - see apiSave()'s docblock for the exact migration. The target of a move is
		 *	written before its source, so that every file the step has written when it fails leaves the text where it was: to
		 *	global.php the value is written first and the copies in the languages go after it, to the languages every copy is
		 *	written first and the one in global.php goes last; the copies in the languages that hold no text go before the ones that hold one. A save that leaves a key the shape it has never writes a language file
		 *	for it: a key that a page's address is - in global.php and in each language - reads as one text for every language
		 *
		 *	A format that is chosen converts every stored value to it (through \Nino\Text::sanitizeValue(), so a value that went from
		 *	paragraphs to plain text keeps its words and its lines, and one that went from plain text to line breaks gets its newlines
		 *	as <br>), where the format differs from the one the key had; 'auto' only forgets the choice, the values stay as they are
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *	@param		array 		$entry				This key's current entry (see \Nino\Text::entries())
		 *	@param		bool			$isGlobal			Where the key is to live
		 *	@param		string|null	$format				The format it is chosen to have, null for none
		 *
		 *	@return 	array										Virtual path => content
		 */
		private static function _reshaped( array &$appData, string $key, array $entry, bool $isGlobal, ?string $format ): array {

			$bracket 	= '[['. $key. ']]';
			$convert 	= $format !== null && $format !== $entry['format'];
			$steps 		= [];

			if( $entry['global'] !== $isGlobal && $isGlobal === true ) {

				/*	Empty is nothing to keep, not the thing to keep. '??' only
					steps aside for a null, and a locale file that carries this
					key with an empty string is not null (see below) - so a key
					nobody has written in the project's own language yet, which
					is what every fresh translation looks like until somebody
					gets to it, converted to global as '' and threw away the one
					language that did have text. The fallback the docblock of
					apiSave() promises never ran for it.	*/
				$native = \Nino\Locales::getNativeLocale( $appData );
				$value 	= $entry['values'][$native] ?? '';

				// A locale missing this key entirely is null (see
				// \Nino\Text::entries()), not '' - both are excluded here, so
				// "the first non-empty value" doesn't pick a locale that never
				// had one
				if( $value === '' )
					$value = array_values( array_filter( $entry['values'], fn( $v ) => $v !== null && $v !== '' ) )[0] ?? '';

				$global = self::_fresh( $appData, '/text/global.php' );
				$global[$bracket] = $convert === true ? \Nino\Text::sanitizeValue( (string) $value, $format ) : $value;
				$steps['/text/global.php'] = $global;

				// The copies that say nothing go first: a language file with an empty text for the key shows nothing where global.php
				// has the text - and not the text of another language either - so it must not be there when the step stops half way
				$copies = [ 0 => [], 1 => [] ];

				foreach( self::_languageFiles( $appData ) as $file ) {

					$content = self::_fresh( $appData, $file );

					if( array_key_exists( $bracket, $content ) === true ) {
						$copy = $content[$bracket];
						unset( $content[$bracket] );
						$copies[is_scalar( $copy ) === true && trim( (string) $copy ) !== '' ? 1 : 0][$file] = $content;
					}
				}

				$steps += $copies[0] + $copies[1];
			}
			else if( $entry['global'] !== $isGlobal ) {

				$value = $entry['values']['*'] ?? '';

				if( $convert === true )
					$value = \Nino\Text::sanitizeValue( (string) $value, $format );

				foreach( self::_languageFiles( $appData ) as $file ) {

					$content = self::_fresh( $appData, $file );
					$content[$bracket] = $value;
					$steps[$file] = $content;
				}

				$global = self::_fresh( $appData, '/text/global.php' );
				unset( $global[$bracket] );
				$steps['/text/global.php'] = $global;
			}
			else if( $convert === true ) {

				foreach( $isGlobal === true ? [ '/text/global.php' ] : self::_languageFiles( $appData ) as $file ) {

					$content = self::_fresh( $appData, $file );

					if( is_scalar( $content[$bracket] ?? null ) === false )
						continue;

					$value = \Nino\Text::sanitizeValue( (string) $content[$bracket], $format );

					if( $value === (string) $content[$bracket] )
						continue;

					$content[$bracket] = $value;
					$steps[$file] = $content;
				}
			}

			return $steps;
		}

		/**
		 *	Scan every public-site template (templates/*.tpl - not the workbench's
		 *	or _admin's own, those are separate text systems entirely) for
		 *	text keys that aren't yet defined for any locale -
		 *	the exact gap this module exists to close: designing a template,
		 *	inventing a key along the way, then forgetting to actually
		 *	add it anywhere. Doesn't write anything - apiScanApply() is what
		 *	turns an accepted result into a real key.
		 *
		 *	Every key a template reads and nothing defines is a row, whether it
		 *	can be created here or not (see _scanRow() for the three kinds). The
		 *	answer carries a second list as well, 'alsoUsed': a key of the form
		 *	/template/<category>/... that a template of another category reads
		 *	too. That is only a note - nothing is counted, offered or moved - for
		 *	the day somebody wants a word two templates share to live in
		 *	/template/common
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiScan( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$scan = self::_scan( $appData, true );

			\Nino\Http::ok( $request, [ 'missing' => $scan['missing'], 'alsoUsed' => $scan['alsoUsed'] ] );
		}

		/**
		 *	Answer one pass of the scan form, row by row. Three outcomes, and
		 *	the row itself says which:
		 *
		 *	  - a row with a value becomes a key, with that value as its
		 *	    starting text in every language
		 *	  - a row left empty is passed over this once and nothing is
		 *	    written: the next scan offers it again, which is what makes
		 *	    working through a long list in several sittings possible
		 *	  - a row ticked "ignore" goes into /text/blacklist.php and stops
		 *	    being asked about at all - it leaves this scan, the Dashboard
		 *	    tile and the Text panel together
		 *
		 *	Only keys the scan itself currently reports are accepted. The
		 *	form's rows come from apiScan() and nowhere else, so anything
		 *	beyond them is a posted key this screen never offered - and
		 *	blacklisting or overwriting an existing key is not what this
		 *	action is for.
		 *
		 *	And only what the row's kind allows: a key is created only where the
		 *	grammar lets it be, so a value posted for any other is passed over;
		 *	a key off the grammar can still be retired; a key of the system
		 *	(/_nino/...) is neither created nor retired - it is the system's to
		 *	write, and ignoring it would hide a gap that only a page or a
		 *	language can close
		 *
		 *	Retiring a key is reversible: the Text Keys list shows it (see
		 *	_retiredOnly()) and unticking "hidden" there brings it back.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiScanApply( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$rows = is_array( $data['rows'] ?? null ) ? $data['rows'] : [];

			// The language the values are written in comes with the request, as the
			// language of each value does in the other writers of the workbench; a
			// request that names none leaves it to _keyTexts()
			$locale = array_key_exists( 'locale', $data ) === true ? \Nino\Admin\Admin::postString( $data, 'locale' ) : null;

			if( $locale !== null && in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === false ) {
				\Nino\Http::fail( $request, 400, 'unknown locale' );
				return;
			}

			$counts = [ 'created' => 0, 'ignored' => 0, 'skipped' => 0 ];

			// One set of locks for every row; each row is a step of its own, given back where it fails, and the rows before it stand
			$taken = self::_lock( $appData, \Nino\Locales::getAvailableLocales( $appData ), false );

			if( is_string( $taken ) === true ) {
				self::_failed( $appData, $request, 'keys/scanapply', $taken, [], [ $taken ], [], $counts );
				return;
			}

			try {

				$missing = [];
				foreach( self::_scanMissing( $appData ) as $entry )
					$missing[$entry['key']] = $entry['kind'];

				$standing = [];

				foreach( $rows as $row ) {

					$key = is_array( $row ) === true ? (string) ( $row['key'] ?? '' ) : '';

					if( isset( $missing[$key] ) === false || $missing[$key] === 'system' )
						continue;

					if( ( $row['ignore'] ?? false ) === true ) {

						$list = \Nino\Text::blacklistChanged( self::_fresh( $appData, '/text/blacklist.php' ), $key, true );
						$steps = $list === null ? [] : [ '/text/blacklist.php' => $list ];
						$kind = 'ignored';
					}
					else {

						// Trimmed, because a value of nothing but spaces is the same
						// "I have not decided yet" an empty field is
						$value = trim( (string) ( $row['value'] ?? '' ) );

						if( $value === '' || $missing[$key] !== 'create' ) {
							$counts['skipped']++;
							continue;
						}

						$steps = [];

						foreach( self::_keyTexts( $appData, $key, false, $value, null, $locale === null ? null : [ $locale => $value ] ) as $file => $text ) {

							$content = self::_fresh( $appData, $file );
							$content['[['. $key. ']]'] = $text;
							$steps[$file] = $content;
						}

						$kind = 'created';
					}

					$steps 		= self::_changing( $appData, $steps );
					$journal 	= [];
					$failed 	= self::_write( $appData, $steps, $journal );

					if( $failed !== null ) {

						self::_failed( $appData, $request, 'keys/scanapply', $failed, \Nino\Journal::unwind( $appData, $journal ), array_keys( $steps ), $standing, $counts, 'Apply Text Scan: '. ( $counts['created'] + $counts['ignored'] ). ' key(s) reviewed' );

						return;
					}

					$counts[$kind]++;
					$standing = array_values( array_unique( array_merge( $standing, array_keys( $steps ) ) ) );
				}
			}
			finally {
				\Nino\Journal::unlock( $appData, $taken );
			}

			\Nino\Http::ok( $request, $counts );
		}

		/**
		 *	How many missing keys apiScan() above would currently
		 *	report as missing - the Dashboard tile, see summary()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	int
		 */
		public static function missingCount( array &$appData ): int {
			return count( self::_scanMissing( $appData ) );
		}

		/**
		 *	Scan every public-site template for text keys that
		 *	aren't yet defined for any locale - the actual work behind
		 *	apiScan()/missingCount() above
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										The rows of _scan()
		 */
		private static function _scanMissing( array &$appData ): array {
			return self::_scan( $appData )['missing'];
		}

		/**
		 *	Read the templates once and answer both lists the scan has.
		 *
		 *	A key counts when a template reads it as a textfill or as the source
		 *	of a component - [text /template/page-x/cards/one-text], or ~text under
		 *	the id of its section, see \Nino\Components::sources() - or as the
		 *	address of a link ([button ~name href="~target"]), but not as a picture,
		 *	whose slot is a place of the Images panel -
		 *	and no text file, runtime fill or blacklist line knows it. Only the
		 *	innermost [[...]] of a nested fill is seen, as a static scan can see
		 *	no more, and only the ones with a leading slash: [[name]] in
		 *	mail-user.tpl and [[.rel]] in Posts' page-post.tpl are placeholders
		 *	the code of the template's own shortcode fills in, not keys, and are
		 *	no gap in any text file.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$alsoUsed			Whether to work out 'alsoUsed' too, which the Dashboard count has no use for
		 *
		 *	@return 	array										[ 'missing' => [ row, ... ], 'alsoUsed' => [ [ 'key', 'files' ], ... ] ], see _scanRow()
		 */
		private static function _scan( array &$appData, bool $alsoUsed = false ): array {

			$known 	= [];
			$stored = [];
			foreach( \Nino\Text::entries( $appData ) as $entry )
				$known[$entry['key']] = $stored[$entry['key']] = true;
			// The fills the kernel injects at request time (see
			// \Nino\Html::bootFills() and requestFills()) are never stored in
			// any /text/*.php file, so the scan would flag them as missing
			// forever. Read from the kernel, which states them once: a copy
			// kept here fell one behind and reported the clean uri. Only the
			// innermost, non-nested [[...]] a static regex scan can even see
			// (the [[/nino/http/response/uri]] inside html-header.tpl's
			// [[/_nino/webpage[[/nino/http/response/uri]]/title]]) - the outer,
			// dynamically built key is not something a scan of the raw source
			// can resolve, since its final shape depends on the page rendering
			foreach( \Nino\Html::runtimeFillKeys( $appData ) as $key )
				$known[$key] = true;
			// A retired key is usually in the blacklist and in no text file at
			// all (apiScanApply() writes no value for it), so without this it
			// would be reported again on the very next scan - which is the
			// thing "ignore" exists to stop. It also takes blacklisted keys
			// that do have a value out of the count: a key deliberately hidden
			// from the Text panel is not a gap anyone means to close
			foreach( array_keys( \Nino\Text::blacklist( $appData ) ) as $key )
				$known[$key] = true;

			$found 	= [];
			$usedIn = [];

			foreach( self::_reads( $appData ) as $file => $reads ) {

				$category = \Nino\Modules\Template::category( $file );

				foreach( $reads as $key ) {

					if( isset( $known[$key] ) === false ) {
						$found[$key][] = $file;
						continue;
					}

					// A word of one template that another reads as well - by
					// the rule a word several templates read lives in
					// /template/common, which holds from the day the key is
					// created and no day after, so this is a note and no more
					if( $alsoUsed === true && isset( $stored[$key] ) === true
						&& preg_match( '#^/template/([^/]+)/#', $key, $owner ) === 1 && $owner[1] !== 'common' && $owner[1] !== $category )
						$usedIn[$key][] = $file;
				}
			}

			ksort( $found );
			ksort( $usedIn );

			// Asked once for every row rather than for each: the writer of a
			// page's keys is the Routes panel, if there is one
			$runtimeUris = class_exists( '\\Nino\\Modules\\Routes\\Admin' ) === true
				? array_column( \Nino\Modules\Routes\Admin::runtimeRoutes( $appData ), 'uri' )
				: null;

			return [
				'missing' 	=> array_map( fn( $key, $files ) => self::_scanRow( (string) $key, $files, $runtimeUris ), array_keys( $found ), array_values( $found ) ),
				'alsoUsed' 	=> array_map( fn( $key, $files ) => [ 'key' => (string) $key, 'files' => $files ], array_keys( $usedIn ), array_values( $usedIn ) ),
			];
		}

		/**
		 *	The keys every template of the project reads: as a textfill, and as the source of a component whose value is a text
		 *	or the address of a link. Only a key that begins with a slash is one: [[name]] in mail-user.tpl is a placeholder the code
		 *	of the template's own shortcode fills in. The scan and the report of what still names a key ask the same extraction
		 *
		 *	A template that cannot be read - it is not readable, vanished since the folder was listed, or is no text to read - ends the
		 *	request where $unread is null: the scan reads before anything is written, and a gap in its list would go unseen. Where $unread is
		 *	given, the template is left out of the answer and its name is added to the list; the report that follows a write asks it so,
		 *	since a write that stands is not failed by what is read afterwards
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array|null	&$unread			(reference) Where a template that could not be read is named, null to have it end the request
		 *
		 *	@return 	array										File name of the template => [ key, ... ], each key once, in the order the template reads them
		 */
		private static function _reads( array &$appData, ?array &$unread = null ): array {

			$reads = [];

			foreach( glob( \Nino\Filesystem::path( $appData, '/templates' ). '/*.tpl' ) ?: [] as $file ) {

				// A directory that is called x.tpl is no template
				if( is_file( $file ) === false )
					continue;

				$read = self::_read( $appData, $file, $unread !== null );

				if( $read === null ) {

					if( $unread !== null )
						$unread[] = basename( $file );

					continue;
				}

				$reads[basename( $file )] = $read;
			}

			return $reads;
		}

		/**
		 *	The keys one template reads, see _reads()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$file					Path of the template
		 *	@param		bool			$quiet				Whether what goes wrong is no error of the request: the read is silenced and whatever the markup reader throws is caught
		 *
		 *	@return 	array|null								null for a template that could not be read
		 */
		private static function _read( array &$appData, string $file, bool $quiet ): ?array {

			try {

				// The silence is the point: a read that fails raises a warning, and the handler of the runtime ends the request on it
				$content = $quiet === true ? @file_get_contents( $file ) : file_get_contents( $file );

				if( $content === false || preg_match_all( '/\[\[([^\[\]]+)\]\]/', $content, $matches ) === false )
					return null;

				// What the template names as the text of a component reads as a
				// fill does: the key it asks for, to be known or to be missing
				$read = $matches[1];
				foreach( \Nino\Components::sources( $appData, $content, (string) \Nino\Modules\Template::category( basename( $file ) ) ) as $component )
					if( in_array( $component['kind'], [ 'text', 'link' ], true ) === true )
						$read[] = $component['source'];
			}
			catch( \Nino\Failure $failure ) {
				throw $failure;
			}
			catch( \Throwable $thrown ) {

				if( $quiet === false )
					throw $thrown;

				return null;
			}

			return array_values( array_filter( array_unique( $read ), static fn( string $key ): bool => str_starts_with( $key, '/' ) ) );
		}

		/**
		 *	The report of what still names a key, for the answer of a request that has written: it cannot fail that request. Whatever
		 *	goes wrong while it is gathered, the answer is the answer of the write that stands, with nothing named. A template that cannot be read
		 *	is named as one that was not checked, and the log has one line for all of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key that was renamed or deleted
		 *	@param		string|null	$newKey				The new name of a rename, null for a delete
		 *
		 *	@return 	array										See _references()
		 */
		private static function _report( array &$appData, string $key, ?string $newKey ): array {

			try {

				$references = self::_references( $appData, $key, $newKey );
				$unread 		= array_column( array_filter( $references, static fn( array $reference ): bool => $reference['kind'] === 'unread' ), 'name' );

				// One line for the request, as the log of the runtime takes a warning of the user level: it is no failure of the request
				if( $unread !== [] )
					trigger_error( 'Text keys: the templates '. implode( ', ', $unread ). ' could not be read for what still names "'. $key. '"; they are named as not checked', E_USER_WARNING );

				return $references;
			}
			catch( \Nino\Failure $failure ) {
				throw $failure;
			}
			catch( \Throwable ) {
				return [];
			}
		}

		/**
		 *	What still names a key that was renamed or deleted, and is not changed by it: the templates that read it, the roles and the accounts
		 *	whose rights hold the right to change it - a right that is left behind and attaches to any key made under that name later - and,
		 *	for a rename, the roles whose rights covered the old key and do not cover the new one. Roles and
		 *	accounts are read as they are, nothing of them is written. Where the Users module is not there no role and no account is named.
		 *	The names of the accounts are the mails, which only a holder of the right to manage users sees: anyone else is told how many there are
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key that was renamed or deleted
		 *	@param		string|null	$newKey				The new name of a rename, null for a delete
		 *
		 *	@return 	array										[ [ 'kind' => 'template'|'unread'|'role'|'account'|'accounts'|'uncovered', 'name' => ..., 'field' => $key ], ... ], by kind and name; 'unread' is a template that could not be read, so that nothing is known of it; 'accounts' is the number of accounts, for anyone who may not see their mails
		 */
		private static function _references( array &$appData, string $key, ?string $newKey ): array {

			$references = [];
			$unread 		= [];

			foreach( self::_reads( $appData, $unread ) as $file => $reads )
				if( in_array( $key, $reads, true ) === true )
					$references[] = [ 'kind' => 'template', 'name' => (string) $file, 'field' => $key ];

			// A template that could not be read may name the key: the answer says it was not looked at
			foreach( $unread as $file )
				$references[] = [ 'kind' => 'unread', 'name' => $file, 'field' => $key ];

			if( class_exists( '\\Nino\\Modules\\Users\\Roles' ) === true ) {

				$grant 	= Admin::UPDATE_PERM. $key;
				$reach 	= $newKey === null ? null : Admin::UPDATE_PERM. $newKey;
				$exact 	= [];

				foreach( \Nino\Modules\Users\Roles::all( $appData ) as $id => $role ) {

					if( in_array( $grant, $role['perms'], true ) === true ) {
						$exact[(string) $id] = true;
						$references[] = [ 'kind' => 'role', 'name' => (string) $id, 'field' => $key ];
					}
				}

				// A wildcard of a role that reaches the old key and not the new one leaves the role without the key it renamed. No test
				// whether the role is described for this panel is needed: a role that is not described holds the right of a key only
				// through /_admin/text/*, /_admin/* or /*, and those reach every new key as well
				if( $reach !== null )
					foreach( \Nino\Modules\Users\Roles::all( $appData ) as $id => $role )
						if( isset( $exact[(string) $id] ) === false && \Nino\Auth::holds( $role['perms'], $grant ) === true && \Nino\Auth::holds( $role['perms'], $reach ) === false )
							$references[] = [ 'kind' => 'uncovered', 'name' => (string) $id, 'field' => $key ];

				// The accounts' own rights; the rights of a role are the role's
				$mails = [];

				foreach( array_keys( is_array( $appData['/nino/auth/user'] ?? null ) === true ? $appData['/nino/auth/user'] : [] ) as $mail ) {

					// A record that is no array - written by hand - is no account to read
					if( is_array( $appData['/nino/auth/user'][$mail] ) === false )
						continue;

					$user = \Nino\Auth::getUser( $appData, (string) $mail );

					if( $user !== false && in_array( $grant, is_array( $user['perms'] ?? null ) === true ? $user['perms'] : [], true ) === true )
						$mails[] = (string) $mail;
				}

				if( $mails !== [] && \Nino\Auth::checkPermission( $appData, \Nino\Modules\Users\Admin::MANAGE_PERM ) === true )
					foreach( $mails as $mail )
						$references[] = [ 'kind' => 'account', 'name' => $mail, 'field' => $key ];
				else if( $mails !== [] )
					$references[] = [ 'kind' => 'accounts', 'name' => (string) count( $mails ), 'field' => $key ];
			}

			usort( $references, static fn( array $one, array $other ): int => [ $one['kind'], $one['name'] ] <=> [ $other['kind'], $other['name'] ] );

			return $references;
		}

		/**
		 *	One row of the scan: the key, the templates that read it, and what
		 *	may be done about it here. Three kinds:
		 *
		 *	  - 'create': it follows the grammar (\Nino\Text::isGrammarKey()), so a
		 *	    value turns it into a key. When it is a /feature or /module key
		 *	    the row also carries 'hint' ('feature' or 'module') and 'owner'
		 *	    (the feature's key, the module's directory): such a key normally
		 *	    belongs to that feature or module, whose install unit delivers
		 *	    it - if it is missing, the feature may not be active, or the key
		 *	    misspelled
		 *	  - 'system': it is a /_nino key, named after a page or a language
		 *	    and written by the system. No input and no ignoring; 'writer'
		 *	    says who writes it - 'routes', 'language' - or is null where
		 *	    nobody does, and the template's reading is what should change
		 *	  - 'grammar': it follows no grammar - a key of the workbench, one of
		 *	    an older form, one invented in a template. Not created here; the
		 *	    template should read a key that follows the grammar. It can be
		 *	    ignored for good, like any other
		 *
		 *	@param		string		$key
		 *	@param		array 		$files				The templates that read it
		 *	@param		array|null	$runtimeUris	The Element-URIs of the pages features route (see \Nino\Modules\Routes\Admin::runtimeRoutes()), null where the Routes panel is not there
		 *
		 *	@return 	array										[ 'key', 'files', 'kind', 'writer', 'hint', 'owner' ]
		 */
		private static function _scanRow( string $key, array $files, ?array $runtimeUris ): array {

			$row = [ 'key' => $key, 'files' => $files, 'kind' => 'create', 'writer' => null, 'hint' => null, 'owner' => null ];

			if( \Nino\Text::isGrammarKey( $key ) === true ) {

				if( preg_match( '#^/(feature|module)/([^/]+)/#', $key, $origin ) === 1 ) {
					$row['hint'] 	= $origin[1];
					$row['owner'] = $origin[2];
				}

				return $row;
			}

			if( str_starts_with( $key, '/_nino/' ) === false ) {
				$row['kind'] = 'grammar';
				return $row;
			}

			$row['kind'] = 'system';

			// Read from the right: an Element-URI may hold slashes and dots
			if( preg_match( '#^/_nino/webpage(/.+)/(name|title|description|uri)$#', $key, $page ) === 1 ) {

				// The path of a feature's page is the feature's: no panel writes it
				if( $runtimeUris !== null && ( $page[2] !== 'uri' || in_array( $page[1], $runtimeUris, true ) === false ) )
					$row['writer'] = 'routes';

			} elseif( preg_match( '#^/_nino/locale/[^/]+/name$#', $key ) === 1 && class_exists( '\\Nino\\Modules\\Language\\Admin' ) === true ) {
				$row['writer'] = 'language';
			}

			return $row;
		}
	}
}
