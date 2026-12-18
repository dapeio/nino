<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Elements\Admin	Elements panel: the entries of every element type
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Elements {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						The workbench's own screens
	 *	Elements					Elements editor: fills the POST /_admin response for its own
	 *											elements/* actions (see \Nino\Admin\Admin::handlePost()) - list
	 *											types, list/get/save/delete elements within a type. A type itself -
	 *											its title and its model - is the Types tab of this same pane (see
	 *											tabs() and \Nino\Modules\Elements\Types), which creates, saves and
	 *											deletes one behind a permission of its own: the shape is a
	 *											developer's business, the entries made of it are not, and they are
	 *											two screens rather than two tools.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/elements/manage';

		/**
		 *	Everything this panel can be told to allow or refuse in detail
		 *	lives under this prefix, one permission per action:
		 *
		 *	  /_admin/elements/services/insert
		 *	  /_admin/elements/services/update/title
		 *	  /_admin/elements/services/delete
		 *
		 *	Read with \Nino\Auth::checkPermission() like every other
		 *	permission, so a role is described as coarsely or as finely as it
		 *	needs to be: '/_admin/elements/services/*' is all of one type,
		 *	'/_admin/elements/services/update/*' every field of it, and the
		 *	single string above one field alone. Whether any of it applies at
		 *	all is \Nino\Admin\Admin::scoped()'s call - a role holding none
		 *	of these keeps what MANAGE_PERM has always meant.
		 */
		public const string SCOPE = \Nino\Elements::SCOPE;

		// How many characters of a field the hint of a hit of the search shows
		private const int FIND_HINT = 80;

		public static function actions(): array {
			return [
				'elements/types' 			=> [ self::class, 'apiTypes' ],
				'elements/list' 			=> [ self::class, 'apiList' ],
				'elements/get' 				=> [ self::class, 'apiGet' ],
				'elements/uploadimage' => [ self::class, 'apiUploadImage' ],
				'elements/removeimage' => [ self::class, 'apiRemoveImage' ],
				'elements/fills' 			=> [ self::class, 'apiFills' ],
				'elements/save' 			=> [ self::class, 'apiSave' ],
				'elements/delete' 		=> [ self::class, 'apiDelete' ],
			];
		}

		public static function nav(): array {
			return [ 'elements', '/_admin/nav/elements', 20, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'type', 'element', 'language', 'uri', 'save', 'duplicate', 'delete' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-component-icon lucide-component"><path d="M15.536 11.293a1 1 0 0 0 0 1.414l2.376 2.377a1 1 0 0 0 1.414 0l2.377-2.377a1 1 0 0 0 0-1.414l-2.377-2.377a1 1 0 0 0-1.414 0z"/><path d="M2.297 11.293a1 1 0 0 0 0 1.414l2.377 2.377a1 1 0 0 0 1.414 0l2.377-2.377a1 1 0 0 0 0-1.414L6.088 8.916a1 1 0 0 0-1.414 0z"/><path d="M8.916 17.912a1 1 0 0 0 0 1.415l2.377 2.376a1 1 0 0 0 1.414 0l2.377-2.376a1 1 0 0 0 0-1.415l-2.377-2.376a1 1 0 0 0-1.414 0z"/><path d="M8.916 4.674a1 1 0 0 0 0 1.414l2.377 2.376a1 1 0 0 0 1.414 0l2.377-2.376a1 1 0 0 0 0-1.414l-2.377-2.377a1 1 0 0 0-1.414 0z"/></svg>';
		}

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		// Drill-down: types -> the elements of a type. One element is the record that opens over the
		// elements of its type (see assets/admin.js)
		public static function panes(): array {
			return [ 'elements-types', 'elements-list' ];
		}

		public static function assets(): array {
			return [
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

		// The types these entries are made of are edited on a tab of this
		// same pane (see \Nino\Admin\Panels::collect()): the shape beside the content,
		// each screen with its own permission
		public static function tabs(): array {
			return [ Types::class ];
		}

		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'elements/save' 			=> ( ( $data['isNew'] ?? false ) === true ? 'Add Element /' : 'Edit Element /' ). \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ),
				'elements/uploadimage' => 'Upload Element Image /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ). ' '. \Nino\Admin\Admin::postString( $data, 'key' ),
				'elements/removeimage' => 'Remove Element Image /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ). ' '. \Nino\Admin\Admin::postString( $data, 'key' ),
				'elements/delete' 		=> 'Delete Element /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ),
				default 							=> '',
			};
		}

		/**
		 *	List all element types with their model: \Nino\Elements::readTypes() in the language of the workbench, with
		 *	the languages of the site and the working language beside them. The fills of a type are an object here, so that
		 *	none is {} and not []
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiTypes( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$types = \Nino\Elements::readTypes( $appData, [ 'locale' => \Nino\Admin\Admin::sessionLocale( $appData ) ] )['types'];

			foreach( $types as $key => $row )
				$types[$key]['fills'] = (object) $row['fills'];

			\Nino\Http::ok( $request, [ 'types' => $types, 'locales' => \Nino\Locales::getAvailableLocales( $appData ), 'selectedLocale' => \Nino\Admin\Admin::contentLocale( $appData, true ) ] );
		}

		/**
		 *	What the search of the workbench finds of the elements: of every type (\Nino\Elements::types()) the elements - the
		 *	ones the type file holds, which is no deleted one - whose address (/<type>/<uri>) and values together hold every
		 *	word of the query. The values are the ones the type file stores, of every field the model has but a picture: the
		 *	fields of no language and those of one language, a rich text without its tags, and a text with markup in it is
		 *	text and goes out as characters. Like the list, it asks no right of a type or a field: the door of the panel is
		 *	the collector's check. An element found by its values in the working language comes first, one that only the values
		 *	of another language of the site hold follows with that language's code, each element once
		 *
		 *	The label is what the list calls the element (its title in the working language, the title another language
		 *	holds where the working language has none, else its uri with a slash in front), the hint its address where the
		 *	name holds the words and a piece of the field that holds one where it does not, the parts the type and the uri
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$query				What was typed
		 *	@param		int				$most					How many hits at most
		 *
		 *	@return 	array										[ { label, hint, tab, parts, locale } ]
		 */
		public static function find( array &$appData, string $query, int $most ): array {

			$words 		= \Nino\Admin\Admin::words( $query );
			$locale 	= \Nino\Admin\Admin::findLocale( $appData, true );
			$locales 	= array_values( array_diff( \Nino\Locales::getAvailableLocales( $appData ), [ $locale ] ) );
			$mine 		= [];
			$others 	= [];

			foreach( \Nino\Elements::types( $appData ) as $type ) {

				$typeData = \Nino\Elements::typeData( $appData, $type );
				$model 		= is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [];
				$uris 		= [];

				// The elements of a list: the buckets of no language and of the languages of the site. The bucket of no
				// language holds a '*' entry of its own, which is no element (as the tile of a type reads the buckets)
				foreach( array_merge( [ '*', $locale ], $locales ) as $bucket )
					foreach( array_keys( is_array( $typeData[$bucket] ?? null ) === true ? $typeData[$bucket] : [] ) as $uri )
						$uris[(string) $uri] = true;

				unset( $uris['*'] );

				foreach( array_keys( $uris ) as $uri ) {

					if( \Nino\Admin\Admin::findExpired() === true )
						break 2;

					$address 	= '/'. $type. '/'. $uri;
					$global 	= self::_fieldTexts( $model, $typeData['*'][$uri] ?? [] );
					$in 			= null;
					$texts 		= [];

					// Once the hits found fill the list only the working language is asked: more of another language are never shown
					foreach( array_merge( [ $locale ], count( $mine ) + count( $others ) >= $most ? [] : $locales ) as $language ) {

						$texts = array_merge( $global, self::_fieldTexts( $model, $typeData[$language][$uri] ?? [] ) );

						if( \Nino\Admin\Admin::containsWords( $words, $address, ...$texts ) === true ) {
							$in = $language;
							break;
						}
					}

					if( $in === null )
						continue;

					$element 	= \Nino\Elements::getElementWithFallback( $appData, $address, $locale );
					$title 		= is_array( $element ) === true ? ( $element['title'] ?? null ) : null;
					$label 		= is_scalar( $title ) === true && (string) $title !== '' ? (string) $title : '/'. $uri;
					$hint 		= $address;

					// The words are not in the name: the field they are in says why the element was found
					if( \Nino\Admin\Admin::containsWords( $words, $label ) === false )
						foreach( $texts as $text )
							foreach( $words as $word )
								if( \Nino\Admin\Admin::containsWords( [ $word ], $text ) === true ) {
									$hint = \Nino\Admin\Admin::excerpt( $text, $words, self::FIND_HINT );
									break 2;
								}

					$hit = [ 'label' => $label, 'hint' => $hint, 'tab' => 'elements', 'parts' => [ $type, $uri ], 'locale' => $in === $locale ? '' : $in ];

					if( $hit['locale'] === '' ) {
						$mine[] = $hit;

						if( count( $mine ) >= $most )
							break 2;
					}
					else
						$others[] = $hit;
				}
			}

			return array_slice( array_merge( $mine, $others ), 0, $most );
		}

		/**
		 *	The texts of the values one element holds in a bucket of its type file, for the search: every field of the model
		 *	but a picture, a rich text without its tags, any other text as it is (a tag in it is characters), a number as the
		 *	text of it, each value of a list of its own, white space as one space. Nothing that is no text (a truth value, no
		 *	value) and nothing empty
		 *
		 *	@param		array 		$model				The model of the type
		 *	@param		mixed			$values				field => value
		 *
		 *	@return 	array										[ string ]
		 */
		private static function _fieldTexts( array $model, mixed $values ): array {

			$texts = [];

			foreach( is_array( $values ) === true ? $values : [] as $field => $value ) {

				$kind = is_array( $model[$field] ?? null ) === true ? $model[$field] : [];

				if( ( $kind['type'] ?? '' ) === 'image' )
					continue;

				$stack = [ $value ];

				while( $stack !== [] ) {

					$one = array_shift( $stack );

					if( is_array( $one ) === true ) {
						$stack = array_merge( array_values( $one ), $stack );
						continue;
					}

					if( is_string( $one ) === false && is_int( $one ) === false && is_float( $one ) === false )
						continue;

					$text = ( $kind['html'] ?? false ) === true ? \Nino\Admin\Admin::plain( (string) $one ) : trim( (string) preg_replace( '/\s+/u', ' ', (string) $one ) );

					if( $text !== '' )
						$texts[] = $text;
				}
			}

			return $texts;
		}

		/**
		 *	Element count per type, title included - shared by
		 *	\Nino\Modules\Dashboard\Admin::apiSummary
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ [ 'type', 'title', 'count' ], ... ]
		 */
		public static function typeCounts( array &$appData ): array {

			$counts = [];
			foreach( self::types( $appData ) as $type ) {
				$counts[] = [
					'type' 	=> $type,
					'title' => \Nino\Elements::typeTitle( $appData, $type ),
					'count' => count( \Nino\Elements::queryElements( $appData, '/'. $type, [], '*', [] ) ),
				];
			}

			return $counts;
		}

		/**
		 *	The tiles this panel offers the Dashboard, one for each type of elements: 'elements:<type>', as the callback of
		 *	\Nino\Modules\Dashboard\Admin::TILES answers them (the Dashboard asks this method itself, see its KERNEL). The
		 *	right of every tile is the door of the panel, MANAGE_PERM, the right of the list of that type: the list of no type has
		 *	a right of its own to read (see apiList()). A type whose name is no slug (types() lets an underscore in) has no
		 *	name a tile can have and offers none. The label is the title of the type in the interface language, as the panel shows it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$handed				The declarations so far
		 *
		 *	@return 	array										$handed and 'elements:<type>' => { label, perm, options, data }
		 */
		public static function dashboardTiles( array &$appData, array $handed ): array {

			$locale	= \Nino\Admin\Admin::sessionLocale( $appData );
			$tiles	= [];

			foreach( self::types( $appData ) as $type ) {

				if( preg_match( '/^[a-z][a-z0-9-]*$/D', $type ) !== 1 )
					continue;

				$tiles['elements:'. $type] = [
					'label'		=> \Nino\Elements::typeTitle( $appData, $type, $locale ),
					'perm'		=> self::MANAGE_PERM,
					'options'	=> [ 'rows' => [ 'label' => '/_admin/dashboard/option/rows', 'kind' => 'int', 'default' => \Nino\Modules\Dashboard\Admin::ROWS, 'min' => 0, 'max' => \Nino\Modules\Dashboard\Admin::ROWS ] ],
					'data'		=> static fn( array &$appData, array $options ): ?array => self::_tileData( $appData, $type, is_int( $options['rows'] ?? null ) === true ? $options['rows'] : \Nino\Modules\Dashboard\Admin::ROWS ),
				];
			}

			return $handed + $tiles;
		}

		/**
		 *	The data of the tile of a type: how many elements it holds, the last $rows that were made - newest first - and the
		 *	links to the list of the type and, for an account that may add one, to the blank form. Read from the buckets
		 *	of the type file alone, the uris in the order queryElements() finds them (the bucket of no language, then each
		 *	language of the site) - 1 ms for 700 elements where elements/list reads 16, because only the $rows titles are
		 *	resolved. No element carries a time of its own, so "the last" is the end of that order: an element that is
		 *	changed keeps its place, one that is made comes last. A row is the title as the list shows it - the text of
		 *	'title' in the working language (the languages the element lacks are read as the list reads them), else its uri
		 *	with a slash in front - and is no fill key whatever it starts with; the Dashboard sets it as text
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		int				$rows					How many rows, 0 for none
		 *
		 *	@return 	array|null								count, rows, action, more - null for a type that is gone
		 */
		private static function _tileData( array &$appData, string $type, int $rows ): ?array {

			if( in_array( $type, \Nino\Elements::types( $appData ), true ) === false )
				return null;

			$typeData	= \Nino\Elements::typeData( $appData, $type );
			$uris			= array_keys( is_array( $typeData['*'] ?? null ) === true ? $typeData['*'] : [] );

			foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale )
				$uris = array_merge( $uris, array_keys( is_array( $typeData[$locale] ?? null ) === true ? $typeData[$locale] : [] ) );

			$uris = array_values( array_diff( array_map( 'strval', array_unique( $uris ) ), [ '*' ] ) );

			$tile = [ 'count' => count( $uris ), 'rows' => [], 'more' => [ 'label' => '/_admin/dashboard/label/all', 'address' => \Nino\AdminAddress::of( 'elements', [ $type ] ) ] ];

			// The door is the collector's check; it is made here as well, since mayInsert() alone is true for an account that has no door
			if( self::mayInsert( $appData, $type ) === true && \Nino\Admin\Admin::permitted( $appData, self::MANAGE_PERM ) === true )
				$tile['action'] = [ 'label' => '/_admin/elements/label/add', 'address' => \Nino\AdminAddress::of( 'elements', [ $type, \Nino\AdminAddress::word( 'new' ) ] ) ];

			$locale = \Nino\Admin\Admin::contentLocale( $appData, true );

			foreach( $rows > 0 ? array_reverse( array_slice( $uris, -$rows ) ) : [] as $uri ) {

				$element	= \Nino\Elements::getElementWithFallback( $appData, '/'. $type. '/'. $uri, $locale );
				$title		= is_array( $element ) === true ? ( $element['title'] ?? null ) : null;

				$tile['rows'][] = [ 'label' => is_scalar( $title ) === true && (string) $title !== '' ? (string) $title : '/'. $uri, 'address' => \Nino\AdminAddress::of( 'elements', [ $type, $uri ] ) ];
			}

			return $tile;
		}

		/**
		 *	List all elements of a type
		 *
		 *	The option 'full' (true) gives every row the values elements/get answers for its element as well - 'global' and
		 *	'locales' - so that the panel opens an element from its row and steps from one to the next with no request. The
		 *	buckets it is stored in ('raw') and the stamps of its pictures ('images') are left out: they are read with
		 *	elements/get when they are needed. Without 'full' the answer is what it always was. The option 'uri' (a text)
		 *	narrows the answer to the row of that element, as the whole list has it: what the panel asks for after it wrote
		 *	one. A uri nobody holds answers no row; one that is no text is elements_uri_invalid (400)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$options = [ 'locale' => \Nino\Admin\Admin::postString( $data, 'locale' ), 'full' => $data['full'] ?? false ];

			// The option is there where the post has the key, whatever it holds: a uri that is no text is a refusal
			if( array_key_exists( 'uri', $data ) === true )
				$options['uri'] = $data['uri'];

			$list = \Nino\Elements::readList( $appData, \Nino\Admin\Admin::postString( $data, 'type' ), $options );

			if( $list['ok'] === false ) {
				self::_fail( $request, $list );
				return;
			}

			// The fields a row took from another language are an object, so that none is {} and not []
			foreach( $list['elements'] as $key => $row )
				$list['elements'][$key]['from'] = (object) $row['from'];

			\Nino\Http::ok( $request, [
				'columns' 	=> $list['columns'],
				'elements' 	=> $list['elements'],
			] );
		}

		/**
		 *	The fields of a type that take textfills and that this account may change, each with the form its text is
		 *	read in (see \Nino\Elements::fillFields())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		array 		$model				That type's model
		 *
		 *	@return 	array										field => form
		 */
		public static function fillFields( array &$appData, string $type, array $model ): array {
			return \Nino\Elements::fillFields( $appData, $type, $model );
		}

		/**
		 *	The textfills one field of a type takes, in the notation it reads, with what each says in the language
		 *	being edited. Asked for a field that takes none, or that this account may not change, it refuses
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiFills( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 	= \Nino\Admin\Admin::postData();
			$type 	= \Nino\Admin\Admin::postString( $data, 'type' );
			$field 	= \Nino\Admin\Admin::postString( $data, 'field' );

			if( in_array( $type, self::types( $appData ), true ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown type', 'elements_type_unknown' );
				return;
			}

			$forms = self::fillFields( $appData, $type, self::typeData( $appData, $type )['model'] ?? [] );

			if( isset( $forms[$field] ) === false ) {
				\Nino\Http::fail( $request, 403, 'forbidden', 'elements_fills_unavailable', [ $field ], $field );
				return;
			}

			\Nino\Http::ok( $request, [ 'fills' => \Nino\Text::fills( $appData, $forms[$field], \Nino\Admin\Admin::contentLocale( $appData, true ) ) ] );
		}

		/**
		 *	Get one element's global fields + per-locale field values, for editing, with the stamp of each of
		 *	its pictures as 'images' (see _imageStamp())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiGet( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$type = \Nino\Admin\Admin::postString( $data, 'type' );
			$uri	= \Nino\Admin\Admin::postString( $data, 'uri' );

			// The checks are \Nino\Elements::read()'s, which answers a result and no response
			$result = \Nino\Elements::read( $appData, $type, $uri );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			unset( $result['ok'] );

			// One stamp for each picture, which the image actions compare under the lock of the type file
			$result['images'] = self::_imageStamps( $appData, $type, $result );

			\Nino\Http::ok( $request, $result );
		}

		/**
		 *	The stamps of the pictures of an element as apiGet() answers them: one for each image field of the
		 *	model, for a field per language one for each language that holds the element
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		array 		$read					What \Nino\Elements::read() answered: 'global' and 'locales'
		 *
		 *	@return 	array										[ 'global' => key => stamp, 'locales' => locale => key => stamp ]
		 */
		private static function _imageStamps( array &$appData, string $type, array $read ): array {

			$stamps = [ 'global' => [], 'locales' => [] ];

			foreach( self::typeData( $appData, $type )['model'] ?? [] as $key => $field ) {

				if( ( $field['type'] ?? '' ) !== 'image' )
					continue;

				if( ( $field['locale'] ?? false ) !== true ) {
					$stamps['global'][$key] = self::_imageStamp( $appData, $read['global'][$key] ?? '' );
					continue;
				}

				foreach( $read['locales'] as $locale => $values )
					$stamps['locales'][$locale][$key] = self::_imageStamp( $appData, $values[$key] ?? '' );
			}

			return $stamps;
		}

		/**
		 *	The bytes of a picture as the disk holds them, read at once and not through the cache of the request, which
		 *	a write of another process does not reach
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A filename below /images/ that this panel wrote
		 *
		 *	@return 	string										'' for a file that is not there
		 */
		private static function _fileBytes( array &$appData, string $filename ): string {

			$bytes = @file_get_contents( \Nino\Filesystem::path( $appData, '/images/'. $filename ) );

			return $bytes === false ? '' : $bytes;
		}

		/**
		 *	The inode of a picture's file, read at once
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	int|false									False for a file that is not there
		 */
		private static function _fileInode( array &$appData, string $filename ): int|false {

			$path = \Nino\Filesystem::path( $appData, '/images/'. $filename );

			clearstatcache( true, $path );

			return @fileinode( $path );
		}

		/**
		 *	Delete a file an element let go of - the old picture of a changed name, the picture of a removal - under the
		 *	lock of the type file, where no element names it any more (\Nino\Elements::removable()). The lock is taken
		 *	afresh and the type file read afresh: a writer that uploaded the same name meanwhile has the field name it,
		 *	or holds the lock and is waited for. Where the lock cannot be had the file stays
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	void
		 */
		private static function _letGo( array &$appData, string $type, string $filename ): void {

			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false )
				return;

			try {
				unset( $appData['./nino/elements/cache'] );

				if( self::removable( $appData, $type, $filename ) === true ) {
					\Nino\Images::delete( $appData, $filename );
					self::_tidyFolder( $appData, $type, $filename );
				}
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	Undo the file of an upload whose write of the element failed or was vetoed: put the old bytes back where the
		 *	name is the old one, delete the new file where it is a name of its own. Under the lock of the type file and
		 *	only while the file holds what this request wrote - another writer's picture under the same name stays
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$filename			The file this request wrote
		 *	@param		mixed			$oldFilename	What the field held when this request looked
		 *	@param		string|false	$oldBytes		The bytes of that file then
		 *	@param		string		$ours					The sha256 of the bytes this request wrote
		 *	@param		int|false	$inode				The inode of the file this request wrote
		 *
		 *	@return 	void
		 */
		private static function _undoUpload( array &$appData, string $type, string $filename, mixed $oldFilename, string|false $oldBytes, string $ours, int|false $inode ): void {

			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false )
				return;

			try {
				unset( $appData['./nino/elements/cache'] );

				// The bytes and the inode both: the same picture that another writer uploaded under the same name has the same bytes
				// and an inode of its own, and is that writer's file
				if( self::_fileInode( $appData, $filename ) !== $inode || hash( 'sha256', self::_fileBytes( $appData, $filename ) ) !== $ours )
					return;

				if( $filename === $oldFilename && is_string( $oldBytes ) === true )
					\Nino\Images::restore( $appData, $filename, $oldBytes );
				elseif( $filename === $oldFilename || self::removable( $appData, $type, $filename ) === true ) {
					\Nino\Images::delete( $appData, $filename );
					self::_tidyFolder( $appData, $type, $filename );
				}
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	The stamp of one picture: '' for a field that holds none, else a hash of the name and the bytes of the
		 *	file. The name alone would not do - a picture is stored under a name that depends on the field, the
		 *	language and the format, so one uploaded over another has the same name
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		mixed			$filename			What the field holds
		 *
		 *	@return 	string
		 */
		private static function _imageStamp( array &$appData, mixed $filename ): string {

			if( is_string( $filename ) === false || $filename === '' )
				return '';

			return hash( 'sha256', $filename. "\0". ( \Nino\Images::read( $appData, $filename ) ?: '' ) );
		}

		/**
		 *	Answer an image action that found the picture of a field other than the one its stamp was taken of:
		 *	409, with the stamp of what the field holds as 'stored', the form's next stamp. The code stands here
		 *	in the call, as every code of the panel does
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$key					The image field
		 *	@param		string		$stored				The stamp of what the field holds
		 *
		 *	@return 	void
		 */
		private static function _imageChanged( array &$request, string $key, string $stored ): void {

			\Nino\Http::fail( $request, 409, 'changed since it was read: '. $key, 'elements_image_changed', [ $key ], $key );

			$request['/nino/http/response']['body']['fields'] = [ [ 'field' => $key, 'error' => 'changed since it was read', 'code' => 'elements_image_changed' ] ];
			$request['/nino/http/response']['body']['stored'] = [ $key => $stored ];
		}

		/**
		 *	Every storage bucket that holds this element, verbatim - \Nino\Elements::rawBuckets()
		 *
		 *	@param		array 		$typeData			The type file's content
		 *	@param		string		$uri					Element uri within the type
		 *
		 *	@return 	array										[ bucket => stored entry ]
		 */
		public static function rawBuckets( array $typeData, string $uri ): array {
			return \Nino\Elements::rawBuckets( $typeData, $uri );
		}

		/**
		 *	The path, without the size and the extension, of the picture one image field of one element stores for one
		 *	language: elements/<type>/<uri>/<key>, with .<language> for a field per language - one folder for each element,
		 *	and in it a file for each field and language. The element and the field are each written so that no other
		 *	element or field can be written the same: a letter of a to z, a digit and "-" stand for themselves, "_" is "__", a
		 *	capital is "_" and its letter in lower case, every other byte is "_" and its three decimal digits, and a "-" at
		 *	the start is written that way as well (the name of a file below images/ starts with a letter, a digit or "_" when
		 *	a restore is made with a typed key, see \Nino\Backup::codeRefusal()). A "_" is followed by a letter, three digits
		 *	or another "_" and by nothing else, so the part reads back to what it was one way only, and no two names differ
		 *	in the case of a letter alone (a disk that does not tell upper from lower case keeps the files apart). The language
		 *	is written "xx-xx" in lower case. Measured on the names of the earlier uploads, which joined the three with "-":
		 *	element a with field b-c and element a-b with field c both wrote a-b-c, and the later upload replaced the picture
		 *	of the other element. An earlier name lies in the folder of the type itself, and the name of an element holds no "/", so no name written
		 *	here is the name of an earlier upload. A part longer than 100 bytes is
		 *	cut after a whole piece past the hundredth byte and ends in the first 32 digits of the sha256 of the whole part, so a long
		 *	element or field name still gives a file name the disk takes, and a cut part is longer than any part that is not cut
		 *
		 *	@param		string		$type					Element type
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$key					The image field
		 *	@param		string|null	$locale				The language of a field per language (\Nino\Locales::PATTERN), null for any other field
		 *
		 *	@return 	string										Below /images/
		 */
		private static function _imageBase( string $type, string $uri, string $key, ?string $locale ): string {

			$base = 'elements/'. $type. '/'. self::_imageNamePart( $uri ). '/'. self::_imageNamePart( $key );

			// Two letters, "_" and two capitals: this is the only form the name takes
			if( $locale !== null )
				$base .= '.'. strtolower( str_replace( '_', '-', $locale ) );

			return $base;
		}

		/**
		 *	One part of a picture's name as _imageBase() writes it
		 *
		 *	@param		string		$part					An element uri or a field
		 *
		 *	@return 	string
		 */
		private static function _imageNamePart( string $part ): string {

			$written = '';

			foreach( str_split( $part ) as $at => $byte ) {

				if( preg_match( '/^[a-z0-9]$/D', $byte ) === 1 || ( $byte === '-' && $at > 0 ) )
					$written .= $byte;
				elseif( $byte === '_' )
					$written .= '__';
				elseif( preg_match( '/^[A-Z]$/D', $byte ) === 1 )
					$written .= '_'. strtolower( $byte );
				else
					$written .= sprintf( '_%03d', ord( $byte ) );
			}

			if( strlen( $written ) <= 100 )
				return $written;

			preg_match_all( '/__|_[a-z]|_\d{3}|[^_]/', $written, $pieces );

			$cut = '';
			foreach( $pieces[0] as $piece ) {
				if( strlen( $cut ) > 100 )
					break;
				$cut .= $piece;
			}

			return $cut. substr( hash( 'sha256', $written ), 0, 32 );
		}

		/**
		 *	Take the folder of an element's pictures away once no picture is in it. rmdir() refuses a folder that holds a
		 *	file, so a picture of another field stays with its folder; a name of an earlier upload lies in the folder of the
		 *	type, which is not touched. Called with the lock of the type file held, as every write of a picture is
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	void
		 */
		private static function _tidyFolder( array &$appData, string $type, string $filename ): void {

			$folder = dirname( $filename );

			if( dirname( $folder ) !== 'elements/'. $type )
				return;

			@rmdir( \Nino\Filesystem::path( $appData, '/images/'. $folder ) );
		}

		/**
		 *	The path an upload of an earlier name stored one image field of one element under, without the size and the
		 *	extension: elements/<type>/<uri>, with "-<key>" where the type has more than one image field and "-<language>" for
		 *	a field per language. Two fields could write the same file under it (see _imageBase()), so no upload is
		 *	named by it; it is read to know the files that were stored under it, which stay where they are and go with their picture
		 *
		 *	@param		string		$type					Element type
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$key					The image field
		 *	@param		string|null	$locale				The language of a field per language, null for any other field
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	string										Below /images/
		 */
		private static function _earlierImageBase( string $type, string $uri, string $key, ?string $locale, array $model ): string {

			$imageFieldCount = 0;
			foreach( $model as $modelField )
				if( ( $modelField['type'] ?? '' ) === 'image' )
					$imageFieldCount++;

			$basePath = 'elements/'. $type. '/'. $uri;
			if( $imageFieldCount > 1 )
				$basePath .= '-'. $key;
			if( $locale !== null )
				$basePath .= '-'. $locale;

			return $basePath;
		}

		/**
		 *	Upload, process and store a new image for one "image"-typed model
		 *	field of an already-saved element. Committed immediately (not tied
		 *	to the form's Save button, unlike every other field). Stored
		 *	at a deterministic path (elements/<type>/<uri>~~<key>, with the
		 *	language for a field per language, see _imageBase()), so a
		 *	replace overwrites in place - the rare leftover (the output format
		 *	itself changed, eg. jpeg -> png) is cleaned up once the new file is
		 *	safely written and the element record actually updated. The answer
		 *	says how large the picture is as it is shown and whether that is
		 *	smaller than the field's target size, which crop mode scales up and
		 *	a field that fits does not.
		 *
		 *	A request may carry 'stamp', the one elements/get answered for the field. It is compared under the lock
		 *	of the type file, before any file is written, with the stamp of what the field holds then: another
		 *	one is 409 elements_image_changed, with the stamp of what the field holds as 'stored', and the field and
		 *	its file stay as they are. A request that carries one is answered with the 'stamp' of the new picture
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiUploadImage( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );

			if( self::_refusedTarget( $appData, $request, $type, $uri, $locale, true ) === true )
				return;

			if( self::_refusedStamp( $request, $data ) === true )
				return;

			$model = self::typeData( $appData, $type )['model'] ?? [];
			if( ( $model[$key]['type'] ?? '' ) !== 'image' ) {
				\Nino\Http::fail( $request, 400, 'not an image field', 'elements_image_field', [ $key ], $key );
				return;
			}

			// An upload is this field's value being changed, only over a
			// different route than apiSave() - the same permission decides it
			if( self::mayUpdate( $appData, $type, $key ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed to change the field(s) '. $key, 'elements_fields_not_allowed', [ $key ], $key );
				return;
			}

			$elementUri = '/'. $type. '/'. $uri;
			$isLocaleField = ( $model[$key]['locale'] ?? false ) === true;

			if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
				\Nino\Http::fail( $request, 404, 'element not found - save it once before uploading an image', 'elements_unknown' );
				return;
			}

			$failure = \Nino\Admin\Admin::uploadError( $_FILES['file'] ?? null );
			if( $failure !== null ) {
				\Nino\Http::fail( $request, $failure['status'], $failure['error'], $failure['code'], $failure['params'] );
				return;
			}

			$bytes = file_get_contents( $_FILES['file']['tmp_name'] );
			if( $bytes === false ) {
				\Nino\Http::fail( $request, 500, 'could not read upload', 'upload_server' );
				return;
			}

			$rejection = \Nino\Images::reject( $bytes );
			if( $rejection !== null ) {
				\Nino\Http::fail( $request, 400, 'the image was refused: '. $rejection['code'], $rejection['code'], $rejection['params'] );
				return;
			}

			// The lock of the type file is taken before the picture is written and held to the end of the write of
			// the element: the file of a picture has a deterministic name, so a process that uploads the same one
			// while this one has not locked yet would have its bytes overwritten on the disk and be told nothing.
			// Measured: a process that held the lock saw the bytes of the file change under it. The look at the
			// element the stamp is compared with is taken from the file as locked, not from the cache of the request
			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false ) {
				\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			try {
				self::_uploadLocked( $appData, $request, $data, $bytes, $type, $uri, $locale, $key, $model );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	The part of the image upload that runs under the lock of the type file: the stamp is compared, the
		 *	picture is written and the element is updated (see apiUploadImage())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The payload
		 *	@param		string		$bytes				The uploaded file, which the kernel accepts as an image
		 *	@param		string		$type					Element type
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$locale				Locale of the request
		 *	@param		string		$key					The image field
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	void
		 */
		private static function _uploadLocked( array &$appData, array &$request, array $data, string $bytes, string $type, string $uri, string $locale, string $key, array $model ): void {

			$elementUri 		= '/'. $type. '/'. $uri;
			$isLocaleField	= ( $model[$key]['locale'] ?? false ) === true;

			// What this request read of the element before the lock is not what the file holds when the lock is taken
			unset( $appData['./nino/elements/cache'] );

			// The element was there before the lock and is not when it is taken: a delete that held the lock first. Measured with a
			// second process that deleted the element while the upload waited: 400 elements_save_failed, and no file left behind
			if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
				\Nino\Http::fail( $request, 404, 'element not found - save it once before uploading an image', 'elements_unknown' );
				return;
			}

			// The value to overwrite, per the field's own scope (matches how
			// \Nino\Elements::_writeElementData() itself routes a save for this key)
			$oldElement 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
			$oldFilename 	= is_array( $oldElement ) ? ( $oldElement[$key] ?? null ) : null;

			if( is_string( $data['stamp'] ?? null ) === true ) {

				$held = self::_imageStamp( $appData, $oldFilename );

				if( hash_equals( $held, $data['stamp'] ) === false ) {
					self::_imageChanged( $request, $key, $held );
					return;
				}
			}

			$oldBytes 		= is_string( $oldFilename ) && $oldFilename !== '' ? \Nino\Images::read( $appData, $oldFilename ) : false;

			$width 		= (int) ( $model[$key]['width'] ?? 0 );
			$height 	= (int) ( $model[$key]['height'] ?? 0 );

			// Deterministic path - re-uploading the same slot overwrites in place, so there's nothing to clean up beyond the
			// case where the name itself changes: the type's width or height for this field changed, or the format did (webp
			// switched on or off, or with webp off a png with alpha replacing a jpeg) - handled below via the old/new
			// filename diff. The name is made of the element, the field and (for a field per language) the language, in a
			// form no other triple has (see _imageBase())
			$basePath = self::_imageBase( $type, $uri, $key, $isLocaleField === true ? $locale : null );

			// A field that fits sets the whole picture into its box, a field that
			// does not cuts the picture to it
			$fit			= ( $model[$key]['fit'] ?? false ) === true;
			$filename = $fit === true
				? \Nino\Images::fit( $appData, $bytes, $width, $height, $basePath )
				: \Nino\Images::process( $appData, $bytes, $width, $height, $basePath );

			// The bytes are an image the kernel accepts, so this is gd or a
			// render callback giving up on one - or the file not being written,
			// which process() does not tell apart
			if( $filename === false ) {
				\Nino\Http::fail( $request, 400, 'the image could not be processed', 'image_unreadable' );
				return;
			}

			// What this request wrote, taken while the lock is held: the stamp the answer carries is the one of this
			// picture, never of what another writer puts under the same name once the lock is let go
			$written	= self::_fileBytes( $appData, $filename );
			$ours			= hash( 'sha256', $written );
			// Both are the mark of this write: a write is a temporary file renamed over the target, so every write has an inode of
			// its own, and the bytes alone are no mark - a second writer that uploads the same picture under the same name writes
			// the same bytes
			$inode		= self::_fileInode( $appData, $filename );

			// A callback of the write that throws - an update callback runs before the type file is written, a '/nino/elements/committed'
			// hook after it - leaves the bytes just written over the old picture (same name) or a file of its own (another name),
			// and no answer. Measured with an update callback that throws, on a same-format and on a format-changing upload: the new
			// bytes lay over the old ones, or both files lay there. Whether the type file was written is not told by looking at it: the
			// write let go of the lock on the way out and a writer that waited for it may have changed the file at once (measured with a
			// second process that did). So both files are judged as the refused write judges them, each under a lock taken afresh:
			// the new one goes where it is the bytes this request wrote and no element names it (_undoUpload()), the old one where no
			// element names it any more (_letGo()). Then the exception goes on
			try {
				$result = \Nino\Elements::updateElement( $appData, $elementUri, [ $key => $filename ], $locale );
			}
			catch( \Throwable $e ) {

				self::_undoUpload( $appData, $type, $filename, $oldFilename, $oldBytes, $ours, $inode );

				if( is_string( $oldFilename ) === true && $oldFilename !== '' && $oldFilename !== $filename )
					self::_letGo( $appData, $type, $oldFilename );

				throw $e;
			}

			if( is_array( $result ) === false ) {
				// process() writes deterministic paths. A same-format replacement
				// therefore already overwrote the old file before the metadata update
				// above could be vetoed; restore that snapshot instead of deleting the
				// filename the element record still references - under the lock, and
				// only while the file still holds what this request wrote
				self::_undoUpload( $appData, $type, $filename, $oldFilename, $oldBytes, $ours, $inode );
				if( self::_refused( $appData, $request, $model ) === false )
					\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			// The write let go of the lock: the old file is deleted under it, where nobody names it any more. A writer
			// that uploaded the old name meanwhile has the field name it, or holds the lock and is waited for
			if( is_string( $oldFilename ) === true && $oldFilename !== '' && $oldFilename !== $filename )
				self::_letGo( $appData, $type, $oldFilename );

			$body = [ 'filename' => $filename, 'url' => \Nino\Images::getUrl( $appData, $filename ) ];

			// The stamp of the new picture is the next one of a form that sent one
			if( array_key_exists( 'stamp', $data ) === true )
				$body['stamp'] = hash( 'sha256', $filename. "\0". $written );

			$shown = \Nino\Images::size( $bytes );
			if( $shown !== false ) {
				$body['source']				= [ 'width' => $shown['width'], 'height' => $shown['height'] ];
				// Only a crop is scaled up; a fit keeps the size a small picture has
				$body['belowTarget']	= $fit === false && ( $shown['width'] < $width || $shown['height'] < $height );
			}

			\Nino\Http::ok( $request, $body );
		}

		/**
		 *	Take the image out of one "image"-typed field of a saved element,
		 *	committed immediately like the upload: the field is written empty,
		 *	and only then is the file deleted - and only if it is one this
		 *	element's own upload wrote (the name apiUploadImage() builds for this
		 *	field and language, or the one an earlier upload built, see _earlierImageBase()) and no other image field or
		 *	language of the element still names it. Answering [ 'filename' => null ] for a field
		 *	that holds none makes the call safe to repeat; an element that is not there - also one that another
		 *	request deleted while this one waited for the lock - is 404 elements_unknown and nothing is written. A request may carry a 'stamp' as the upload does: a
		 *	field that holds another picture than the one it was taken of is 409 elements_image_changed and
		 *	keeps it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiRemoveImage( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );

			if( self::_refusedTarget( $appData, $request, $type, $uri, $locale ) === true )
				return;

			if( self::_refusedStamp( $request, $data ) === true )
				return;

			$model = self::typeData( $appData, $type )['model'] ?? [];
			if( ( $model[$key]['type'] ?? '' ) !== 'image' ) {
				\Nino\Http::fail( $request, 400, 'not an image field', 'elements_image_field', [ $key ], $key );
				return;
			}

			if( self::mayUpdate( $appData, $type, $key ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed to change the field(s) '. $key, 'elements_fields_not_allowed', [ $key ], $key );
				return;
			}

			$elementUri 	= '/'. $type. '/'. $uri;
			$isLocaleField = ( $model[$key]['locale'] ?? false ) === true;

			if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
				\Nino\Http::fail( $request, 404, 'element not found', 'elements_unknown' );
				return;
			}

			// The name is read from the file as the lock of the type file finds it: what this request read of the
			// element before is not what another request has uploaded or removed since. The lock is held to the
			// end of the write of the element
			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false ) {
				\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			try {

				unset( $appData['./nino/elements/cache'] );

				// The element was there before the lock and is not when it is taken: a delete that held the lock first. That is
				// a missing element, as it is for the upload, and not a field that holds no picture. Nothing is written and no
				// file is let go
				if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
					\Nino\Http::fail( $request, 404, 'element not found', 'elements_unknown' );
					return;
				}

				$element 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
				$old 			= is_array( $element ) ? ( $element[$key] ?? null ) : null;

				// A field that holds no picture has nothing to lose, whatever the stamp says
				if( is_string( $old ) === false || $old === '' ) {
					\Nino\Http::ok( $request, [ 'filename' => null ] );
					return;
				}

				if( is_string( $data['stamp'] ?? null ) === true ) {

					$held = self::_imageStamp( $appData, $old );

					if( hash_equals( $held, $data['stamp'] ) === false ) {
						self::_imageChanged( $request, $key, $held );
						return;
					}
				}

				if( is_array( \Nino\Elements::updateElement( $appData, $elementUri, [ $key => '' ], $locale ) ) === false ) {
					if( self::_refused( $appData, $request, $model ) === false )
						\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
					return;
				}
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}

			// The names apiUploadImage() writes: _imageBase().<w>x<h>.<ext>, or .fit<w>x<h>.<ext> for a
			// picture set into its box - a picture cut to the box, under a field that has no 'fit' or lost it, is as much its
			// own. A picture an earlier upload stored is the field's own as well: it lies in the folder of the type, as <uri>[-<key>][-<locale>],
			// the "-key" only where the type had more than one image field, and goes with the picture it is (_earlierImageBase())
			$owned = false;
			foreach( [ self::_imageBase( $type, $uri, $key, $isLocaleField === true ? $locale : null ), self::_earlierImageBase( $type, $uri, $key, $isLocaleField === true ? $locale : null, $model ) ] as $basePath )
				if( preg_match( '#^'. preg_quote( $basePath, '#' ). '\.(?:fit)?\d+x\d+\.[a-z0-9]+$#', $old ) === 1 )
					$owned = true;

			if( $owned === true )
				self::_letGo( $appData, $type, $old );

			\Nino\Http::ok( $request, [ 'filename' => null ] );
		}

		/**
		 *	Whether this account may add an element of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type (eg. "services")
		 *
		 *	@return 	bool
		 */
		public static function mayInsert( array &$appData, string $type ): bool {
			return \Nino\Elements::mayInsert( $appData, $type );
		}

		/**
		 *	Whether this account may change one field of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$field				A model field key
		 *
		 *	@return 	bool
		 */
		public static function mayUpdate( array &$appData, string $type, string $field ): bool {
			return \Nino\Elements::mayUpdate( $appData, $type, $field );
		}

		/**
		 *	Whether this account may delete an element of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *
		 *	@return 	bool
		 */
		public static function mayDelete( array &$appData, string $type ): bool {
			return \Nino\Elements::mayDelete( $appData, $type );
		}

		/**
		 *	The scoped permissions this panel knows, as the tree the roles
		 *	form picks from (see \Nino\Modules\Users\Admin::scopeOptions()): per
		 *	type - the area - "add", "change" with each of its fields, and
		 *	"delete". An area's own permission is the whole type. A field whose
		 *	name cannot be part of a permission (the model only trims a name,
		 *	so a space or an umlaut gets in) is left out: no check could ever
		 *	match it, and it stays under the type's blanket
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { scope, door, label, areas } ] - see docs/recipes/admin-panel.md
		 */
		public static function scopes( array &$appData ): array {

			$areas = [];

			foreach( self::types( $appData ) as $type ) {

				$typeData = self::typeData( $appData, $type );
				$fields 	= [];

				foreach( array_keys( is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [] ) as $field ) {

					$field = (string) $field;

					if( preg_match( '/^[A-Za-z0-9_.-]+$/', $field ) === 1 )
						$fields[] = [ 'id' => $field, 'label' => $field, 'perm' => self::SCOPE. $type. '/update/'. $field ];
				}

				$areas[] = [
					'id' 			=> $type,
					'label' 	=> \Nino\Elements::typeTitle( $appData, $type ),
					'perm' 		=> self::SCOPE. $type. '/*',
					'actions' => [
						[ 'id' => 'insert', 'label' => '/_admin/elements/scope/insert', 'perm' => self::SCOPE. $type. '/insert' ],
						[ 'id' => 'update', 'label' => '/_admin/elements/scope/update', 'perm' => self::SCOPE. $type. '/update/*', 'fields' => $fields ],
						[ 'id' => 'delete', 'label' => '/_admin/elements/scope/delete', 'perm' => self::SCOPE. $type. '/delete' ],
					],
				];
			}

			return [ [ 'scope' => self::SCOPE, 'door' => self::MANAGE_PERM, 'label' => '/_admin/nav/elements', 'areas' => $areas ] ];
		}

		/**
		 *	What this account may do with one type, in the shape the form
		 *	renders itself from: whether it may add and delete elements at
		 *	all, and which fields it may change.
		 *
		 *	Sent with the types themselves (see apiTypes()) so the form can be
		 *	honest before anything is typed - a field nobody may change is
		 *	shown read-only rather than accepting edits the save would refuse.
		 *	The refusal itself stays server-side; this is only what the screen
		 *	needs to draw itself.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *
		 *	@return 	array										[ 'insert', 'delete', 'update' => [ field => bool ] ]
		 */
		public static function rights( array &$appData, string $type ): array {
			return \Nino\Elements::rights( $appData, $type );
		}

		/**
		 *	Insert or update an element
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
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$isNew 		= ( $data['isNew'] ?? false ) === true;
			$fields 	= is_array( $data['fields'] ?? null ) ? $data['fields'] : [];

			// The values the form was drawn from and the one decision to write over what another window stored:
			// two keys beside 'fields', handed on as they came - the shape is \Nino\Elements::save()'s to judge
			$options = [ 'new' => $isNew ];

			foreach( [ 'was', 'force' ] as $option )
				if( array_key_exists( $option, $data ) === true )
					$options[$option] = $data[$option];

			// A field that the form read as one name and posts as that name is a field it did not change: a picture that another
			// window uploaded since is the conflict of the stamp, 409 elements_changed, whatever this request's cache of the element
			// still holds. save() judges a posted name before the lock by that cache, so the same request was 409 or
			// 400 elements_image_upload by what the cache held (measured: a format-changing upload by a second request, then this save
			// with a cache from before and one from after). The name that cache holds is posted instead, which passes that check, and
			// the stamp is compared under the lock with the file as locked. A save that forces leaves the stamp out, and the rule
			// of save() stands as it is
			if( is_array( $options['was'] ?? null ) === true && ( $options['force'] ?? false ) !== true ) {

				$model = self::typeData( $appData, $type )['model'] ?? [];

				foreach( $fields as $key => $value ) {

					if( ( $model[$key]['type'] ?? '' ) !== 'image' || is_string( $value ) === false || $value === '' || ( $options['was'][$key] ?? null ) !== $value )
						continue;

					$element = \Nino\Elements::getElement( $appData, '/'. $type. '/'. $uri, ( $model[$key]['locale'] ?? false ) === true ? $locale : '*' );

					if( is_array( $element ) === true && is_string( $element[$key] ?? null ) === true )
						$fields[$key] = $element[$key];
				}
			}

			// Every check, in its order, is \Nino\Elements::save()'s
			$result = \Nino\Elements::save( $appData, $type, $uri, $locale, $fields, $options );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			unset( $result['ok'] );
			\Nino\Http::ok( $request, $result );
		}

		/**
		 *	Refuse an image action whose type, element uri or language is none: the first of the three that fails
		 *	answers, in the order \Nino\Elements::save() checks them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$type					Element type, as the request names it
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$locale				Locale of the request
		 *	@param		bool			$forPath			true where a file name is made of the uri (the upload): '..' and control characters are refused too
		 *
		 *	@return 	bool										Whether the request was refused and the response is set
		 */
		private static function _refusedTarget( array &$appData, array &$request, string $type, string $uri, string $locale, bool $forPath = false ): bool {

			if( in_array( $type, self::types( $appData ), true ) === false )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_type_unknown' );
			elseif( \Nino\Elements::refusesName( $uri, $forPath ) === true )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_uri_invalid' );
			elseif( \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_locale_invalid' );
			else
				return false;

			return true;
		}

		/**
		 *	Refuse an image action whose stamp is no text: the stamp is what elements/get answered for the
		 *	field, and a request without one is written as it is posted
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The payload
		 *
		 *	@return 	bool										Whether the request was refused and the response is set
		 */
		private static function _refusedStamp( array &$request, array $data ): bool {

			if( array_key_exists( 'stamp', $data ) === false || is_string( $data['stamp'] ) === true )
				return false;

			\Nino\Http::fail( $request, 400, 'the option stamp is the text the image was read with', 'elements_stamp_invalid' );

			return true;
		}

		/**
		 *	Answer a write of the panel that a callback vetoed and refused fields
		 *	for (see \Nino\Elements::refuse()), in the one form every write of the
		 *	panel uses: \Nino\Elements::refusal()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	bool										Whether the write was refused for named reasons and the response is set
		 */
		private static function _refused( array &$appData, array &$request, array $model ): bool {

			$refusal = \Nino\Elements::refusal( $appData, $model );

			if( $refusal === null )
				return false;

			self::_fail( $request, $refusal );

			return true;
		}

		/**
		 *	Answer a refusal of \Nino\Elements (see \Nino\Elements::save()) with its status, its sentence,
		 *	its code, params and field, and the refusals of a callback that name a field of the type
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$refusal			The result of the function
		 *
		 *	@return 	void
		 */
		private static function _fail( array &$request, array $refusal ): void {

			\Nino\Http::fail( $request, $refusal['status'], $refusal['error'], $refusal['code'], $refusal['params'], $refusal['field'] );

			if( $refusal['fields'] !== [] )
				$request['/nino/http/response']['body']['fields'] = $refusal['fields'];

			// What the fields a save found changed hold in the file, or the element a delete found changed: the form's next stamp. Only those refusals have it
			if( isset( $refusal['stored'] ) === true )
				$request['/nino/http/response']['body']['stored'] = $refusal['stored'];
		}

		/**
		 *	Delete an element (all locales). A request may carry 'was', the 'global' and 'locales' that
		 *	elements/get answered: an element that holds other values is 409 elements_delete_changed with the element
		 *	as 'stored' (see \Nino\Elements::remove())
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
			$type = \Nino\Admin\Admin::postString( $data, 'type' );
			$uri	= \Nino\Admin\Admin::postString( $data, 'uri' );

			// What the form was opened with, handed on as it came: the shape is \Nino\Elements::remove()'s to judge
			$options = array_key_exists( 'was', $data ) === true ? [ 'was' => $data['was'] ] : [];

			// Every check, in its order, is \Nino\Elements::remove()'s
			$result = \Nino\Elements::remove( $appData, $type, $uri, $options );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			\Nino\Http::ok( $request );
		}

		/**
		 *	Every uploaded image filename currently stored on an element, in every
		 *	language - \Nino\Elements::imageFilenames()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$elementUri		Full element uri (eg. "/portfolio/item1")
		 *
		 *	@return 	array										Distinct, non-empty filenames
		 */
		public static function imageFilenames( array &$appData, string $type, string $elementUri ): array {
			return \Nino\Elements::imageFilenames( $appData, $type, $elementUri );
		}

		/**
		 *	Whether a file below /images may be deleted for an element of a type -
		 *	\Nino\Elements::removable(). The image upload and the removal of an image ask it too
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type (eg. "services")
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	bool
		 */
		public static function removable( array &$appData, string $type, string $filename ): bool {
			return \Nino\Elements::removable( $appData, $type, $filename );
		}

		/**
		 *	Return all element type uris (bare names, eg. "services") found on disk
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										List of type names
		 */
		public static function types( array &$appData ): array {
			return \Nino\Elements::types( $appData );
		}

		/**
		 *	Read a type's data
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Type name (eg. "services")
		 *
		 *	@return 	array										Type data ('key' => [ 'type', 'locale', ... ])
		 */
		public static function typeData( array &$appData, string $type ): array {
			return \Nino\Elements::typeData( $appData, $type );
		}

		/**
		 *	The model field keys a table cell can show: everything except an image, an array and a rich-text
		 *	string (see \Nino\Elements::displayableColumns()); the panel draws exactly those (see assets/admin.js's
		 *	_renderList())
		 *
		 *	@param		array 		$model				Type model definition
		 *
		 *	@return 	array										Field keys, in model order
		 */
		public static function displayableColumns( array $model ): array {
			return \Nino\Elements::displayableColumns( $model );
		}
	}
}
