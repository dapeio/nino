<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Elements				File-based, multilingual content (comparable to posts/nodes)
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	// Elements - file-based, multilingual content (comparable to posts/nodes)
	class Elements {

		// Get an element from file
		// The field types a model may declare: the one list the kernel accepts
		// in insertElementType() and the type editor offers - its
		// \Nino\Modules\Elements\Types::FIELD_TYPES is this list. In the
		// order the editor's type select shows them
		public const array FIELD_TYPES = [ 'string', 'integer', 'double', 'boolean', 'array', 'date', 'datetime', 'image', 'element' ];

		/**
		 *	The scoped permissions of the workbench's Elements panel, one per action and type:
		 *
		 *	  /_admin/elements/<type>/insert
		 *	  /_admin/elements/<type>/update/<field>
		 *	  /_admin/elements/<type>/delete
		 *
		 *	Read through \Nino\Auth::scoped(): an account that holds none of them keeps what the panel's
		 *	door has always meant, all of it
		 */
		public const string SCOPE = '/_admin/elements/';

		// How many callbacks of the writers are running: see _callbacks()
		static private int $_callbacksRunning = 0;

		// config.php's list of the elements a module that lets others contribute
		// to its types has seen deleted for good - [ '<type>' => [ '<id>', ... ] ]
		// - which seed() never creates again. See Modules\Legal::callbackCommitted()
		public const string REMOVED = '/nino/elements/removed';

		// The one type of elements the kernel brings, for a reference that no project has a type for: the demo of a group (a piece of a
		// page of components, see \Nino\Components::demoProblem()) has a loop to draw and no type of a project to name. It is a type file
		// as the disk holds one - the model and the global bucket, every field global, so that it reads the same in any language of the
		// site and whatever types the project has - answered by getElementFile() before the disk is asked, and by no write: a type
		// file of the project with the same name is never read and never written. The name has one segment like the type of a
		// project, which keeps the splitting of '/<type>/<slug>' as it is, and begins with an underscore, which no type of a
		// project may (the workbench takes a letter first), so that the project can neither have such a type nor name one like it.
		// The six elements differ in the length of their texts and in every sortable field, and their titles, dates and prices
		// have different orders
		public const array PLACEHOLDERS = [
			'/_placeholder' => [
				'title'		=> 'Placeholder elements',
				'model'		=> [
					'title'		=> [ 'type' => 'string' ],
					'text'		=> [ 'type' => 'string' ],
					'date'		=> [ 'type' => 'date' ],
					'price'		=> [ 'type' => 'double' ],
					'link'		=> [ 'type' => 'string' ],
				],
				'*'				=> [
					'*'				=> [],
					'one'			=> [ 'title' => 'Harbour Lights', 'text' => 'A short walk along the quay at dusk.', 'date' => '2026-03-14', 'price' => 24.5, 'link' => '#' ],
					'two'			=> [ 'title' => 'Atlas of Quiet Places', 'text' => 'Forty maps of the valleys, lakes and old railway lines that the guidebooks leave out, each with a note on the best hour to arrive and the quickest way home again.', 'date' => '2025-11-02', 'price' => 9.0, 'link' => '#' ],
					'three'		=> [ 'title' => 'Zinc and Linen', 'text' => 'Notes on a workshop.', 'date' => '2026-01-29', 'price' => 120.0, 'link' => '#' ],
					'four'		=> [ 'title' => 'Item 10', 'text' => 'A plain entry that sorts after Item 9 and before every title that begins with a later letter.', 'date' => '2024-06-21', 'price' => 15.75, 'link' => '#' ],
					'five'		=> [ 'title' => 'Item 9', 'text' => 'The same plain entry, one step earlier.', 'date' => '2026-08-05', 'price' => 3.0, 'link' => '#' ],
					'six'			=> [ 'title' => 'Winter Garden Almanac, Revised and Extended', 'text' => 'A year of small tasks for a garden that rests: what to prune, what to leave for the birds, when to turn the compost and how to read the frost.', 'date' => '2025-02-17', 'price' => 48.0, 'link' => '#' ],
				],
			],
		];

		/**
		 *	One element by its uri in one language: its fields from that
		 *	language's bucket of the type file, then the global ones ('*'), then
		 *	the defaults the type holds for every element, with '.locale' and
		 *	'.uri' beside them. The language is one of the site's or another
		 *	that has a text file (\Nino\Locales::getTextLocales(): a language is
		 *	translated before it is switched on), '*' for the first that holds
		 *	the element, and the current one for anything else. An element is
		 *	read once per request, until something writes.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri				The element, '/<type>/<slug>'
		 *	@param		string		$locale				A locale id, '*', or '' for the current language
		 *	@param		mixed		$return				Answered for an element that is not there
		 *
		 *	@return 	mixed							field => value, '.locale' and '.uri' among them; $return where there is no such element
		 */
		static public function getElement( array &$appData, string $uri, string $locale = '', mixed $return = false ): mixed {

			// Verify locale
			$locale = self::_locale( $appData, $locale );

			// Add element type / element to cache
			self::_cacheElement( $appData, $uri, $locale );

			return $appData['./nino/elements/cache']['elements'][ $uri ][ $locale ] ?? $return;
		}

		/**
		 *	One element by its uri in one language, with what the language has no
		 *	text for taken from another: each field the model writes per language
		 *	('locale' => true) that the element has no value for in $locale - none
		 *	at all, an empty one, a text of whitespace or an empty list - takes the
		 *	value of the first language that has one: the native one - where the
		 *	site serves it - then the other languages of the site in the order it
		 *	lists them, then the others the type file holds a bucket of. What the
		 *	element has in $locale itself wins, and a global field has no languages
		 *	to take from.
		 *
		 *	The answer is getElement()'s and '.lang' beside it: the tag
		 *	(\Nino\Locales::languageTag()) of the language that gave the first field
		 *	taken, '' where none was needed. A block that shows the element writes
		 *	it as a lang attribute, so a text in another language says so.
		 *	'.langs' says it for each field: field => the tag of the language that
		 *	gave it, for the fields taken and for no other - [] where none was
		 *	needed - so that a block that shows the title in the language of the
		 *	page and the summary in another puts the lang attribute on the summary
		 *	alone.
		 *
		 *	An element that has nothing in $locale but exists in another language
		 *	is answered all the same, every one of its fields from there; false is
		 *	for an element no language has. '*' is no language: it is getElement()'s
		 *	answer for the first that holds the element, with an empty '.lang'.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri				The element, '/<type>/<slug>'
		 *	@param		string		$locale				A locale id, '*', or '' for the current language
		 *
		 *	@return 	array|false						The element, '.lang' and '.langs'; false where no language has it
		 */
		static public function getElementWithFallback( array &$appData, string $uri, string $locale ): array|false {

			$locale = self::_locale( $appData, $locale );

			if( $locale === '*' ) {
				$element = self::getElement( $appData, $uri, '*' );
				return is_array( $element ) === true ? $element + [ '.lang' => '', '.langs' => [] ] : false;
			}

			$version	= self::_version( $appData, $uri, $locale );
			$element	= $version === false ? [] : $version;
			$found		= $version !== false;
			$lang			= '';
			$langs		= [];

			$fields = [];
			foreach( self::getElementModel( $appData, self::getElementTypeFromUri( $uri ) ) as $key => $field )
				if( ( $field['locale'] ?? false ) === true && self::_blank( $element[$key] ?? null ) === true )
					$fields[] = $key;

			if( $fields !== [] || $found === false ) {

				$others = self::_otherVersions( $appData, $uri, $locale );
				$found	= $found === true || $others !== [];

				foreach( $fields as $key )
					foreach( $others as $other => $otherVersion )
						if( self::_blank( $otherVersion[$key] ?? null ) === false ) {
							$element[$key]	= $otherVersion[$key];
							$langs[$key]		= \Nino\Locales::languageTag( (string) $other );
							$lang						= $lang !== '' ? $lang : $langs[$key];
							break;
						}
			}

			return $found === true ? $element + [ '.locale' => $locale, '.uri' => $uri, '.lang' => $lang, '.langs' => $langs ] : false;
		}

		/**
		 *	The elements of a type that match a query - and, through $options,
		 *	in an order and a window: 'sort' as sortElements() reads it - the texts in
		 *	the language asked for, the current one for '*' -,
		 *	'offset' skips that many hits, 'limit' keeps at most that many
		 *	(0 or less: all). Filtered first, then sorted, then cut
		 *
		 *	Every key of $query has to match: a value is compared as text, '%foo%'
		 *	means contains, '%foo' ends with, 'foo%' starts with, and a bare '%'
		 *	anything the element has a value for. A language of '*' asks every
		 *	language of the site.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$typeUri			The type, '/<type>'
		 *	@param		array 		$query				field => value; [] for every element
		 *	@param		string		$locale				A locale id, '*' for any, '' for the current language
		 *	@param		mixed		$return				Answered for a type that is not there
		 *	@param		array 		$options			{ sort, offset, limit }
		 *
		 *	@return 	mixed							A list of elements as getElement() answers them; $return where the type is not there
		 */
		static public function queryElements( array &$appData, string $typeUri, array $query, string $locale = '', mixed $return = false, array $options = [] ): mixed {

			// Verify locale
			$locale = self::_locale( $appData, $locale );

			// Get element type data from file
			// Normalised once, here: getElementFile() trims its own copy, so a
			// type uri written with a trailing slash found its file - and the
			// hits below were then built by gluing the uri as given to the
			// element's name, which asked for '/type//element' and found
			// nothing at all. A uri written without the leading slash came back
			// with that spelling in every hit's '.uri'
			$typeUri	= '/'. trim( $typeUri, '/' );
			$typeData = \Nino\Elements::getElementFile( $appData, $typeUri );

			if( $typeData === false )
				return $return;

			unset( $typeData['model'] );

			// '*' means "any locale" - an element only needs data in ONE locale to
			// exist at all (eg. mid-translation, or a type with no global fields
			// at all, so nothing of it ever lives in the '*' bucket itself). Every
			// available locale has to be considered, not just '*' - treating '*' as
			// if it were a normal locale key here (as $typeData[$locale] with
			// $locale === '*') only ever looked at the '*' bucket against itself,
			// silently missing any element that only has locale-specific data.
			// Deliberately not array_keys($typeData) - besides '*' and one entry
			// per locale, a type file also has non-locale top-level keys (eg. its
			// own display "title", a plain string rather than a data bucket)
			$locales = ( $locale === '*' ) ? \Nino\Locales::getAvailableLocales( $appData ) : [ $locale ];

			$elementUris = array_keys( $typeData['*'] ?? [] );
			foreach( $locales as $l )
				$elementUris = array_merge( $elementUris, array_keys( $typeData[$l] ?? [] ) );
			$elementUris = array_diff( array_unique( $elementUris ), ['*'] );

			// Pre-compute the wildcard-trimmed value/length per query key once,
			// instead of once per element/locale below
			$queryClean = [];
			foreach( $query as $qKey => $kVal ) {
				$kVal							= (string) $kVal;
				$kValClean				= trim( $kVal, '%' );
				$queryClean[$qKey]	= [ $kVal, $kValClean, strlen( $kValClean ) ];
			}

			// Loop through elements
			$hits = [];
			foreach( $elementUris as $elementUri ) {

				// A hit if the query matches using ANY one of the locales being
				// searched (for a single real locale, $locales has just the one)
				$hit = true;
				foreach( $locales as $l ) {

					$elementData = array_merge( ( $typeData['*']['*'] ?? [] ), ( $typeData[$l]['*'] ?? [] ), ( $typeData['*'][$elementUri] ?? [] ), ( $typeData[$l][$elementUri] ?? [] ) );

					$hit = true;

					// Every query key has to match, not just the last one: $hit was
					// reset per key and only ever set on a match, so whatever the
					// final key decided was the result - query="cat=x&status=live"
					// filtered by status alone
					foreach( $queryClean as $qKey => [ $kVal, $kValClean, $kValLen ] )
						if( self::_matchesQueryValue( $elementData[$qKey] ?? null, $kVal, $kValClean, $kValLen ) === false ) {
							$hit = false;
							break;
						}

					if( $hit === true )
						break;
				}

				if( $hit === true )
					$hits[] = \Nino\Elements::getElement( $appData, $typeUri. '/'. $elementUri, $locale );

			}

			$hits = self::sortElements( $hits, (string) ( $options['sort'] ?? '' ), self::sortLocale( $appData, $locale ) );

			$offset	= max( 0, (int) ( $options['offset'] ?? 0 ) );
			$limit	= (int) ( $options['limit'] ?? 0 );

			if( $offset > 0 || $limit > 0 )
				$hits = array_slice( $hits, $offset, $limit > 0 ? $limit : null );

			return $hits;
		}

		/**
		 *	The language a list of elements is sorted in when it is asked for in $locale: that language, and the
		 *	current one for '*', which is no language to sort a text in. What _locale() makes of a name that is none
		 *	is the current language as well
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				As the caller gave it: a locale id, '*', or '' for the current language
		 *
		 *	@return 	string								A locale id of the site or of a text file
		 */
		static public function sortLocale( array &$appData, string $locale ): string {

			$locale = self::_locale( $appData, $locale );

			return $locale === '*' ? \Nino\Locales::getCurrentLocale( $appData ) : $locale;
		}

		/**
		 *	Order a list of elements by one or more fields: 'title' ascending,
		 *	'-date' descending, 'category,-date' by the first and, where that
		 *	is equal, the second. Two numbers compare as numbers, anything else
		 *	as a text: in the order of the language $locale names where intl is
		 *	there - an umlaut stands with its letter, "Item 9" before "Item 10", the
		 *	case of a letter no difference - and naturally without regard to case
		 *	by the bytes (strnatcasecmp()) where there is no language or no intl;
		 *	an element without the field, or with one that is not a scalar,
		 *	comes last in either direction. Stable: what compares equal keeps
		 *	its order. '' leaves the list as it is; 'random', the whole value,
		 *	shuffles it - one entry among several is a field of that name
		 *
		 *	@param		array 		$elements			The elements
		 *	@param		string		$sort					The fields, as written in a call
		 *	@param		string		$locale				The language the texts are sorted in, see sortLocale(); '' sorts by the bytes
		 *
		 *	@return 	array
		 */
		static public function sortElements( array $elements, string $sort, string $locale = '' ): array {

			if( trim( $sort ) === 'random' ) {
				shuffle( $elements );
				return $elements;
			}

			$keys = [];
			foreach( explode( ',', $sort ) as $field ) {
				$field = trim( $field );
				if( $field === '' || $field === '-' )
					continue;
				$keys[] = $field[0] === '-' ? [ substr( $field, 1 ), -1 ] : [ $field, 1 ];
			}

			if( $keys === [] )
				return $elements;

			$collator = null;

			if( $locale !== '' && extension_loaded( 'intl' ) === true ) {

				$collator = new \Collator( $locale );
				$collator->setStrength( \Collator::SECONDARY );
				$collator->setAttribute( \Collator::NUMERIC_COLLATION, \Collator::ON );
			}

			// Each element is read once: the value of each field - a scalar or nothing - and, for a text, its sort key where there is a
			// collator, made of the text with what is no UTF-8 replaced, so that a list is compared by one kind of key. The keys are
			// compared as bytes, which is the order compare() gives, at half its cost for a list of thousands (measured: 5000 titles
			// 35.1 ms with compare(), 16.6 ms with the keys). The list is sorted by the numbers of its elements, which stay in it
			$values = [];
			$sortKeys = [];

			foreach( $keys as [ $field ] )
				foreach( $elements as $index => $element ) {

					$value = is_array( $element ) === true && is_scalar( $element[$field] ?? null ) === true ? $element[$field] : null;
					$values[$field][$index] = $value;

					if( $collator !== null && $value !== null && is_numeric( $value ) === false ) {

						$text = (string) $value;
						$sortKeys[$field][$index] = $collator->getSortKey( mb_scrub( $text, 'UTF-8' ) );
					}
				}

			$order = array_keys( $elements );

			usort( $order, static function( int|string $a, int|string $b ) use ( $keys, $collator, $values, $sortKeys ): int {

				foreach( $keys as [ $field, $direction ] ) {

					$valueA = $values[$field][$a];
					$valueB = $values[$field][$b];

					if( $valueA === null && $valueB === null )
						continue;
					if( $valueA === null )
						return 1;
					if( $valueB === null )
						return -1;

					if( is_numeric( $valueA ) === true && is_numeric( $valueB ) === true )
						$compared = (float) $valueA <=> (float) $valueB;
					else if( $collator !== null )
						$compared = strcmp( $sortKeys[$field][$a] ?? $collator->getSortKey( (string) $valueA ), $sortKeys[$field][$b] ?? $collator->getSortKey( (string) $valueB ) );
					else
						$compared = strnatcasecmp( (string) $valueA, (string) $valueB );

					if( $compared !== 0 )
						return $compared * $direction;
				}

				return 0;
			} );

			return array_map( static fn( int|string $index ): mixed => $elements[$index], $order );
		}

		// Whether one element value satisfies one query value, including the
		// '%foo%' / '%foo' / 'foo%' wildcard forms
		static private function _matchesQueryValue( mixed $value, string $kVal, string $kValClean, int $kValLen ): bool {

			if( is_scalar( $value ) === false )
				return false;

			// '1' and '0', not '1' and '': a boolean is stored as one, and
			// (string) false is the empty string - so a query for the off state
			// matched nothing at all while the on state worked
			$value = is_bool( $value ) ? ( $value === true ? '1' : '0' ) : (string) $value;

			if( $value === $kValClean )
				return true;

			// An empty query value has no wildcard to read - $kVal[0] on '' is an
			// "uninitialized string offset" warning, and the error handler turns
			// that into a 500 for the whole page
			if( $kVal === '' )
				return false;

			$leading	= $kVal[0] === '%';
			$trailing	= $kVal[-1] === '%';

			// A bare '%' (or '%%') is "anything"
			if( $kValClean === '' )
				return $leading === true || $trailing === true;

			if( $leading === true && $trailing === true )
				return strpos( $value, $kValClean ) !== false;

			if( $leading === true )
				return substr( $value, 0 - $kValLen ) === $kValClean;

			if( $trailing === true )
				return substr( $value, 0, $kValLen ) === $kValClean;

			return false;
		}

		// Get the distinct values of one model field across a type's elements,
		// each with how many currently matching elements carry it. Built on
		// queryElements() - same locale resolution and query matching, no
		// second bucket-merge path that could drift from it over time.
		static public function queryElementValues( array &$appData, string $typeUri, string $key, array $query = [], string $locale = '', mixed $return = [] ): mixed {

			$model = self::getElementModel( $appData, $typeUri );
			if( isset( $model[$key] ) === false )
				return $return;

			$hits = self::queryElements( $appData, $typeUri, $query, $locale, [] );

			$counts = [];
			foreach( $hits as $element ) {
				$value = $element[$key] ?? null;
				if( is_scalar( $value ) === false || (string) $value === '' )
					continue;
				$value = (string) $value;
				$counts[$value] = ( $counts[$value] ?? 0 ) + 1;
			}

			// Declared options first, in model order - even with count 0, so a
			// project-wide "these are the categories" list can decide the shown
			// set instead of just whatever currently has a matching element.
			$options = $model[$key]['options'] ?? null;
			$declared = is_array( $options ) && array_is_list( $options ) ? $options : [];

			$result = [];
			foreach( $declared as $value ) {
				$value = (string) $value;
				$result[$value] = [ 'value' => $value, 'count' => $counts[$value] ?? 0 ];
				unset( $counts[$value] );
			}

			// Then any observed value that isn't a declared option (a free field).
			// The (string) cast is not redundant: php silently turns an
			// integer-like array key back into an int, so a numeric field value
			// ('2024' on a portfolio filtered by year) would otherwise leave here
			// as int and break every caller that expects the documented string -
			// starting with the shortcode's own strnatcasecmp() sort.
			foreach( $counts as $value => $count )
				$result[(string) $value] = [ 'value' => (string) $value, 'count' => $count ];

			return $result === [] ? $return : array_values( $result );
		}

		// Update an element - in a language it has nothing in yet as well: writing
		// the text of a language is how an element is translated, so it has to
		// exist in some language of the site (the languages a list shows it in),
		// not in this one. One that none holds is refused, and so is one that only
		// a bucket of a language the site does not serve still holds: that is what
		// is left of a deleted element, not an element
		static public function updateElement( array &$appData, string $uri, array $data, string $locale = '' ): mixed {

			$found = null;

			return self::_update( $appData, $uri, $data, $locale, null, $found );
		}

		/**
		 *	The update of updateElement(), which takes no checks, and of save(), which hands the ones its caller
		 *	asks for. They are made under the lock of the type file (see _writeElementData())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri					The element, '/<type>/<slug>'
		 *	@param		array 		$data					field => value
		 *	@param		string		$locale
		 *	@param		array|null	$checks				'was' => field => the value the caller read, for the fields to be compared (null for no comparison); 'images' => image field => the name the write is to find there; 'release' => true to be told which names the write took out of an image field; null for none of them
		 *	@param		array|null	&$found				(reference) Set by the checks: 'changed' => field => the value the locked file holds, where a field differs from 'was'; 'image' => the first image field that does not hold the name of 'images'; 'released' => image field => the name it held before the write
		 *
		 *	@return 	mixed
		 */
		static private function _update( array &$appData, string $uri, array $data, string $locale, ?array $checks, ?array &$found ): mixed {

			self::_forgetRefused( $appData );

			if( self::_noLeadingSlash( $uri ) === true )
				return false;

			if( self::_unknownTypeSpelling( $appData, $uri ) === true )
				return false;

			if( self::_unnamedElement( $uri ) === true )
				return false;

			// The cache of the request first, then the type file by the rule the write asks under its lock as well
			$element = \Nino\Elements::getElement( $appData, $uri, $locale );

			if( $element === false && self::_exists( $appData, self::getElementFile( $appData, self::getElementTypeFromUri( $uri ) ), self::getElementUriFromUri( $uri ), $locale ) === true )
				$element = true;

			if( $element === false )
				return ! trigger_error( 'Element \''. $uri. '\' does not exist.' );

			return self::_writeElementData( $appData, $uri, $data, $locale, true, $checks, $found );
		}

		// Update an element
		static public function insertElement( array &$appData, string $uri, array $data, string $locale = '' ): mixed {

			self::_forgetRefused( $appData );

			if( self::_noLeadingSlash( $uri ) === true )
				return false;

			if( self::_unknownTypeSpelling( $appData, $uri ) === true )
				return false;

			if( self::_unnamedElement( $uri, true, true ) === true )
				return false;

			if( \Nino\Elements::getElement( $appData, $uri, $locale ) !== false )
				return ! trigger_error( 'Element \''. $uri. '\' already exists.' );

			return self::_writeElementData( $appData, $uri, $data, $locale );
		}

		/**
		 *	The write a callback of '/nino/elements/<type>/insert' or '/update' is
		 *	called for. The callback is handed the type file alone, and cannot
		 *	change that; what it needs to judge the element - which one, in which
		 *	language, what it held and what it will hold - is read here while the
		 *	callback runs, and is nothing before or after it. A callback that writes
		 *	another element has its own write while that runs, and is told its own
		 *	once that is over.
		 *
		 *	  operation		'insert' or 'update'
		 *	  type				The type, '/<type>'
		 *	  uri					The element as it is written, '/<type>/<slug>'
		 *	  previousUri	The uri it held before, where this write renames it; null otherwise
		 *	  locale			The language written, or '*'
		 *	  fields			The keys of the type's model the caller wrote - an update writes the keys it names only
		 *	  old					The element as getElement() answers it before the write; null for an insert
		 *	  new					The element as the write stands when it is asked: the values placed in the type file and
		 *								whatever the callbacks that ran before changed in it, with the defaults, '.locale' and '.uri'
		 *
		 *	The element is read from the type file in hand at the moment of the
		 *	question, so a callback that normalizes a value in the type file is seen
		 *	by the callbacks after it. A write nobody listens to builds none of this.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array|null								null where no callback of a write is running
		 */
		static public function writing( array &$appData ): ?array {

			$frame = self::_frame( $appData );

			if( $frame === null )
				return null;

			return $frame['write'] + [ 'old' => $frame['old'](), 'new' => $frame['new']() ];
		}

		/**
		 *	Refuse the write a callback of '/nino/elements/<type>/insert' or '/update'
		 *	is asked about, and say which field and why: the callback answers
		 *	`return \Nino\Elements::refuse( $appData, 'from', $sentence );`, which is
		 *	false, the veto. The workbench's Elements panel shows the sentence at
		 *	the field it names - on a phone as well as on a desktop - and not in
		 *	the status line alone.
		 *
		 *	A callback that refuses several fields calls it once for each, in the
		 *	order it wants them read. A refusal belongs to the write whose callback
		 *	made it, and to none other: a callback that writes another element
		 *	leaves its own refusals as they are, and what a callback of that other
		 *	write refuses is the answer of that write. When a write is vetoed, what
		 *	any of its callbacks refused is what refusals() answers.
		 *
		 *	The sentence is the callback's own, in the language of the person who
		 *	saves (the workbench session's, \Nino\Admin\Admin::sessionLocale()). A
		 *	field is a key of the type's model, or '.uri' for the element's name,
		 *	spelled as the model spells it; one the model does not have is a
		 *	sentence without a field. A code is for a refusal that has its sentence
		 *	in the workbench's own words ('/_admin/error/<code>'); a feature has none
		 *	and leaves it out. A refusal outside such a callback is not recorded.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$field				The key of the field in the model, or '.uri'
		 *	@param		string		$sentence			Why, for the person who saved
		 *	@param		string		$code					Lower-case letters, digits, underscores and hyphens, beginning with a letter; '' for none
		 *
		 *	@return 	false											Always: the veto
		 */
		static public function refuse( array &$appData, string $field, string $sentence, string $code = '' ): false {

			if( self::_frame( $appData ) === null || $field === '' || strlen( $field ) > 200 || preg_match( '/[\x00-\x1f\x7f]/', $field ) === 1 || trim( $sentence ) === '' )
				return false;

			$last = array_key_last( $appData['./nino/elements/writes'] );

			$appData['./nino/elements/writes'][$last]['refusals'][] = [
				'field'	=> $field,
				'error'	=> $sentence,
				'code'	=> preg_match( '/^[a-z][a-z0-9_-]*$/D', $code ) === 1 ? $code : '',
			];

			return false;
		}

		/**
		 *	What the write that was asked refused, in the order its callbacks named
		 *	it (see refuse()). While a callback runs it is what the write it is
		 *	called for has refused so far; after the write it is what the last write
		 *	refused that the caller made - a write a callback made in between is
		 *	none of them. Empty for a write that went through, for one that failed
		 *	before its callbacks were asked, and for a veto that named no field.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array											A list of [ 'field' => , 'error' => , 'code' => ]
		 */
		static public function refusals( array &$appData ): array {

			$frame = self::_frame( $appData );

			return array_values( (array) ( $frame !== null ? $frame['refusals'] : ( $appData['./nino/elements/refused'] ?? [] ) ) );
		}

		/**
		 *	The element as the type file stands in the hands of the callbacks of its
		 *	write; where a callback answered something that is no type file, the last
		 *	element that was read from one
		 *
		 *	@param		mixed			$typeData			What the callbacks hold of the type file
		 *	@param		array			$last					The element as it was read last
		 *	@param		string		$locale
		 *	@param		string		$elementUri
		 *	@param		string		$uri
		 *
		 *	@return 	array
		 */
		static private function _current( mixed $typeData, array $last, string $locale, string $elementUri, string $uri ): array {

			return is_array( $typeData ) === true ? self::_combine( $typeData, $locale, $elementUri, $uri ) : $last;
		}

		/**
		 *	The write whose callbacks are running, the innermost one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array|null
		 */
		static private function _frame( array &$appData ): ?array {

			$writes = $appData['./nino/elements/writes'] ?? [];

			return is_array( $writes ) === true && $writes !== [] ? $writes[ array_key_last( $writes ) ] : null;
		}

		/**
		 *	A write the caller makes starts with nothing refused - unless it is made
		 *	by a callback of another write, whose refusals are its own
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		static private function _forgetRefused( array &$appData ): void {

			if( self::_frame( $appData ) === null )
				unset( $appData['./nino/elements/refused'] );
		}

		// Delete an element
		static public function deleteElement( array &$appData, string $uri, string $locale = '' ): mixed {

			$found = null;

			return self::_delete( $appData, $uri, $locale, null, $found );
		}

		/**
		 *	The delete of deleteElement(), which takes no stamp, and of remove(), which hands the one its caller
		 *	read the element with. The stamp is compared under the lock of the type file, before a callback has run
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri					The element, '/<type>/<slug>'
		 *	@param		string		$locale				The language to delete, '*' for every one
		 *	@param		array|null	$was					'global' => field => value, 'locales' => locale => field => value, what read() answered; null for no comparison
		 *	@param		array|null	&$found				(reference) Set to 'changed' => the element as the locked file shows it, where it differs from $was, and to 'images' => every name an image field of the element holds in any bucket of the file as locked, when the delete of every language removes it
		 *
		 *	@return 	mixed							As deleteElement(); false where the stamp differs
		 */
		static private function _delete( array &$appData, string $uri, string $locale, ?array $was, ?array &$found ): mixed {

			if( self::_noLeadingSlash( $uri ) === true )
				return false;

			if( self::_unknownTypeSpelling( $appData, $uri ) === true )
				return false;

			if( self::_unnamedElement( $uri ) === true )
				return false;

			// Verify locale
			$locale = self::_locale( $appData, $locale );

			// Flush, reload and lock element file
			$elementUri 	= self::getElementUriFromUri( $uri );
			$typeUri			= self::getElementTypeFromUri( $uri );

			if( isset( self::PLACEHOLDERS[$typeUri] ) === true ) {

				trigger_error( 'Element type \''. $typeUri. '\' is the kernel\'s and is never written.' );

				return false;
			}

			// A type file that does not parse is a type that does not exist, as one that returns no array is
			if( self::_parses( $appData, self::_typeFile( $typeUri ) ) === false ) {

				trigger_error( 'Element type \''. $typeUri. '\' does not exist.' );

				return false;
			}

			// Locked explicitly up front, distinct from mutate()'s own
			// internal lockFile() call, purely to tell "could not lock" (a
			// filesystem/permissions problem, worth an operator's attention)
			// apart from "type file missing" (a plain caller error) below -
			// re-locking the same path is a no-op per lockFile()'s own
			// docblock, so this doesn't change what mutate() does after it
			$typeFile = self::_typeFile( $typeUri );
			if( \Nino\Filesystem::lockFile( $appData, $typeFile ) === false )
				return ! trigger_error( 'Element type \''. $typeUri. '\' could not be locked for writing.' );

			// $outcome stays 'notfound' unless the callback below actually
			// runs and says otherwise - the lock is already confirmed above,
			// so reaching here with 'notfound' means the type file itself is
			// missing (the callback sees a non-array $state and aborts)
			$outcome = 'notfound';

			$success = \Nino\Filesystem::mutate( $appData, $typeFile, function( mixed $typeData, array &$appData ) use ( $uri, $elementUri, $locale, $typeUri, $was, &$found, &$outcome ): mixed {

				if( is_array( $typeData ) === false )
					return null;

				// Kept to compare against below - see the 'nothing' outcome
				$before = $typeData;

				// Unset locale data
				unset( $typeData[$locale][$elementUri] );
				if( empty( $typeData[$locale] ) === true )
					unset( $typeData[$locale] );

				// Delete all (*) - deliberately not iterating $typeData's own keys,
				// as a type file also has non-locale top-level keys (eg. its own
				// display "title", a plain string rather than a data bucket) that
				// would crash unset() on a string offset
				// Every bucket of a language, those of languages the site does not serve (any more)
				// included: what one of them keeps would make the element still exist to
				// whoever reads that bucket
				if( $locale === '*' )
					foreach( array_keys( $typeData ) as $l )
						if( is_string( $l ) === true && $l !== '*' && preg_match( \Nino\Locales::PATTERN, $l ) === 1 && is_array( $typeData[$l] ) === true )
							unset( $typeData[$l][$elementUri] );

				// Delete last * (only if no other locale still references this element)
				$lastEntry = true;
				foreach( \Nino\Locales::getAvailableLocales( $appData ) as $l )
					if( isset( $typeData[$l][$elementUri] ) === true )
						$lastEntry = false;

				if( $lastEntry === true )
					unset( $typeData['*'][$elementUri] );

				/*	Nothing came out, so nothing goes back in. A delete of an
					element that is not there - the second delete of the same
					one, a locale that never held it - unset nothing, and the
					type file was written whole regardless: a temp file, a
					rename, an opcache invalidation, and a new mtime that
					invalidates every cached read of that file elsewhere. Then
					'/nino/elements/committed' fired with operation 'delete', so
					a module keeping derived data was told about a deletion that
					had not happened	*/
				if( $typeData === $before ) {
					$outcome = 'nothing';
					return null;
				}

				// The element as the file holds it, compared with what the caller read. The look at an element is
				// the one read() makes, taken from the file as locked: a window that read it earlier does not
				// delete what another one wrote since
				if( $was !== null ) {

					$view = self::_view( $appData, $before, $uri );

					if( self::_viewChanged( $before, $view, $was ) === true ) {
						$found['changed'] = $view;
						$outcome = 'changed';
						unset( $appData['./nino/elements/cache'] );
						return null;
					}
				}

				// The names of the pictures, from the file as locked: the cache of the request may hold names
				// another request has uploaded or released since
				if( $locale === '*' )
					$found['images'] = self::_pictures( $before, $elementUri );

				unset( $appData['./nino/elements/cache'] );

				// Run callback
				if( self::_callbacks( $appData, '/nino/elements/delete'. $typeUri, $typeData ) === false ) {
					$outcome = 'veto';
					return null;
				}

				$outcome = 'success';
				return $typeData;
			}, false );

			if( $outcome === 'notfound' )
				return ! trigger_error( 'Element type \''. $typeUri. '\' does not exist.' );

			if( $outcome === 'changed' )
				return false;

			/*	Still a success, and deliberately so: "already gone" is what
				was asked for, and admin-elements-smoke.php pins that contract
				("deleting an already-deleted element is an idempotent no-op,
				not an error"). What is gone is the work - no rewrite of the
				type file, and no '/nino/elements/committed' for a deletion that
				did not happen	*/
			if( $outcome === 'nothing' )
				return true;

			if( $outcome === 'veto' )
				return null;

			// $outcome only reflects the callback's own decision - mutate()
			// can still fail to actually persist it (disk full, permissions),
			// which used to be reported as a plain, silent success
			if( $success === false )
				return ! trigger_error( 'Element \''. $uri. '\' could not be written.' );

			// A callback that ran under the lock may have read the element, which filled the cache with what the
			// file held before this write: measured with a delete callback that calls getElement()
			unset( $appData['./nino/elements/cache'] );

			// The veto-capable delete callback above runs while the type mutation
			// is still pending. This second hook is deliberately notification-only:
			// modules that maintain derived data must not see a delete which the
			// filesystem never actually persisted.
			$change = [
				'operation'		=> 'delete',
				'type'				=> $typeUri,
				'uri'					=> $uri,
				'previousUri'	=> null,
				'locale'			=> $locale,
			];
			self::_callbacks( $appData, '/nino/elements/committed', $change );

			return true;
		}



		/**
		 *	The element types of the project, by their bare names (eg. "services"): the files below /elements.
		 *	The kernel's own type (PLACEHOLDERS) is none of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array							List of type names, sorted as text (strcmp): '10' before '9'
		 */
		static public function types( array &$appData ): array {

			$types = [];
			foreach( glob( \Nino\Filesystem::path( $appData, '/elements' ). '/*.php' ) ?: [] as $file )
				$types[] = basename( $file, '.php' );

			// As text, the order of every list of type names the panel answers: sort() alone puts a numeric-looking name such as '9' before '10'
			sort( $types, SORT_STRING );

			return $types;
		}

		/**
		 *	The type file of a type as it is stored: its 'model', its buckets, its title
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type (eg. "services")
		 *
		 *	@return 	array							Empty for a type that is not there
		 */
		static public function typeData( array &$appData, string $type ): array {

			// A type file that does not parse, or returns no array, is answered as one that is not there, which is
			// how getElementFile() answers it, with the notice of that one. Measured with a file that ends in '] ;' and one that returns 5
			$file = self::_parses( $appData, self::_typeFile( $type ) ) === true ? \Nino\Filesystem::getFileContent( $appData, self::_typeFile( $type ), [] ) : false;

			if( is_array( $file ) === false ) {

				trigger_error( 'Invalid element php file \''. self::_typeFile( $type ). '\'' );

				return [];
			}

			return $file;
		}

		/**
		 *	The title of a type as the workbench shows it, in the language of the request or in the language
		 *	asked for: the text /_admin/elements/type/<type>/title where it has one (a language without a text
		 *	of its own takes the text of another, see \Nino\Html::getFills(), the way the hint of a type is read),
		 *	else the 'title' the type file stores, else the name of the type. A stored 'title' that is no text
		 *	(a hand-written array) and a text of white space alone count as none. A language the site does not
		 *	serve has no text, so its title is the stored one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type (eg. "services")
		 *	@param		string		$locale				The language of the title; '' for the language of the request
		 *
		 *	@return 	string
		 */
		static public function typeTitle( array &$appData, string $type, string $locale = '' ): string {

			// '*' is the bucket of the fills that belong to no language, and a language the site does not serve has no text: both give the stored title
			$text = ( $locale === '' || \Nino\Locales::verifyLocale( $appData, $locale ) === true ) ? trim( \Nino\Html::getFills( $appData, $locale )['[[/_admin/elements/type/'. $type. '/title]]'] ?? '' ) : '';

			if( $text !== '' )
				return $text;

			$stored = self::typeData( $appData, $type )['title'] ?? null;

			return ( is_string( $stored ) === true && trim( $stored ) !== '' ) ? $stored : $type;
		}

		/**
		 *	Whether the signed-in account may add an element of a type. These are the scoped rights of the
		 *	workbench's panel (see SCOPE); with no account signed in nothing narrows them
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: a feature asks rights()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *
		 *	@return 	bool
		 */
		static public function mayInsert( array &$appData, string $type ): bool {
			return \Nino\Auth::scoped( $appData, self::SCOPE, self::SCOPE. $type. '/insert' );
		}

		/**
		 *	Whether the signed-in account may change one field of a type (see mayInsert())
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: a feature asks rights()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$field				A key of the type's model
		 *
		 *	@return 	bool
		 */
		static public function mayUpdate( array &$appData, string $type, string $field ): bool {
			return \Nino\Auth::scoped( $appData, self::SCOPE, self::SCOPE. $type. '/update/'. $field );
		}

		/**
		 *	Whether the signed-in account may delete an element of a type (see mayInsert())
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: a feature asks rights()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *
		 *	@return 	bool
		 */
		static public function mayDelete( array &$appData, string $type ): bool {
			return \Nino\Auth::scoped( $appData, self::SCOPE, self::SCOPE. $type. '/delete' );
		}

		/**
		 *	What the signed-in account may do with one type: whether it may add and delete elements, and which
		 *	fields of the model it may change. These are the scoped rights the workbench's panel asks (see
		 *	SCOPE) and sends with its types; the panel's door, '/_admin/elements/manage', is not asked here.
		 *	With no account signed in no scoped right narrows anything, so every answer is true. A type that
		 *	does not exist has nothing to allow: false, false and no field
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *
		 *	@return 	array							[ 'insert' => bool, 'delete' => bool, 'update' => [ field => bool ] ]
		 */
		static public function rights( array &$appData, string $type ): array {

			if( in_array( $type, self::types( $appData ), true ) === false )
				return [ 'insert' => false, 'delete' => false, 'update' => [] ];

			$update = [];
			foreach( array_keys( self::typeData( $appData, $type )['model'] ?? [] ) as $field )
				$update[$field] = self::mayUpdate( $appData, $type, (string) $field );

			return [
				'insert' => self::mayInsert( $appData, $type ),
				'delete' => self::mayDelete( $appData, $type ),
				'update' => $update,
			];
		}

		/**
		 *	The element types as the workbench's Elements panel lists them, one row each, in the order of types(). The caller
		 *	guards the request (\Nino\Auth::guard() or \Nino\Admin\Admin::guardPerm()); this asks no right of the panel's door
		 *	'/_admin/elements/manage', and what the rows carry of rights and fills is what the account signed in may do (see
		 *	rights()). It never reads the session of the workbench: the language of the title and of the labels is the option
		 *	'locale'
		 *
		 *	A row is [ 'type' => the bare name, 'title' => typeTitle() in the language, 'count' => the number of its elements,
		 *	'model' => the stored model, each 'label' of a field one string in the language (a label that is neither a string
		 *	nor a locale => string map is removed, see \Nino\Features::localized()), 'rights' => rights(), 'fills' => [ field =>
		 *	'placeholder' ] for the fields that take placeholders and that the account may change - [] for none -, 'autoincrement'
		 *	=> whether the type numbers its elements, 'nextUri' => the uri a numbered type assigns next, '' for another ]. An empty
		 *	model and empty fills are [] here; the panel's answer writes the fills as an object
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$options			'locale' => string: the language of the title and of the labels; '', none, or one the site does not serve is the language of the request
		 *
		 *	@return 	array							[ 'ok' => true, 'types' => a list of rows ]
		 */
		static public function readTypes( array &$appData, array $options = [] ): array {

			$locale = is_string( $options['locale'] ?? null ) === true ? $options['locale'] : '';

			// A language the site does not serve is the language of the request, for the title and for the labels alike. The
			// panel names the language of the session, which is the native language where nothing else was chosen; where the
			// native language is not among the available ones (a config.php edited by hand, see \Nino\Locales::init())
			// that is such a language too, so the labels of the types answer in the language of the request, together with the title
			if( $locale === '' || \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				$locale = \Nino\Locales::getCurrentLocale( $appData );

			$types = [];

			foreach( self::types( $appData ) as $type ) {

				$typeData = self::typeData( $appData, $type );
				$next 		= self::readAutoincrement( $typeData );

				// A numbered type has no uri to ask for: the form shows the number the next element would get
				// in place of a text field
				$types[] = [
					'type' 					=> $type,
					'title' 				=> self::typeTitle( $appData, $type, $locale ),
					// How many elements the type holds: the second line of its row
					'count' 				=> count( self::queryElements( $appData, '/'. $type, [], '*', [] ) ),
					'model' 				=> self::_labelled( $typeData['model'] ?? [], $locale ),
					// What this account may do here: the form draws itself from it rather than offering controls
					// the save would refuse
					'rights' 				=> self::rights( $appData, $type ),
					// The fields that have a textfill icon for this account, with the notation each takes
					'fills' 				=> self::fillFields( $appData, $type, $typeData['model'] ?? [] ),
					'autoincrement' => $next !== null,
					'nextUri' 			=> ( $next === null ) ? '' : self::autoincrementUri( max( $next, self::autoincrementSeed( $typeData ) ) ),
				];
			}

			return [ 'ok' => true, 'types' => $types ];
		}

		/**
		 *	The elements of one type as the workbench's Elements panel lists them, one row each: what a table needs to draw
		 *	a line and nothing of the fields a cell cannot show. The caller guards the request (see readTypes()); this asks
		 *	no right of the panel's door and answers a result, not a response. Every element is listed, whichever languages
		 *	hold it: an element with nothing in the language asked for shows the text another language holds, and says
		 *	for each field it took which language it came from
		 *
		 *	The answer is [ 'ok' => true, 'columns' => the keys of the model a cell can show - not an image, not an array,
		 *	not a string with 'html' - in the order of the model, 'elements' => a list of rows ]. A row is [ 'uri' => the name
		 *	of the element, 'label' => its 'title' where that is a text that is not empty, else '/' and the uri, 'values' =>
		 *	[ column => the value, null where the element has none ] - nested, so that a field called 'label' or 'uri' is
		 *	a value and no part of the row -, 'from' => [ field => language ] for each field of the language that was taken
		 *	from another one, in the order of the fallback (\Nino\Elements::getElementWithFallback()) - [] for none; the
		 *	panel's answer writes it as an object ]. With the option 'full' a row has two more keys, 'global' and 'locales',
		 *	which are those of read(); the buckets of the type file and the stamps of the pictures are left out
		 *
		 *	The checks are made in this order, the first that fails answers; a refusal is [ 'ok' => false, 'status' => int,
		 *	'error' => string, 'code' => string, 'params' => array, 'field' => string, 'fields' => array ], as read() has it:
		 *
		 *	  404 'unknown type'												elements_type_unknown
		 *	  400 'invalid type, uri or locale'						elements_uri_invalid			the option 'uri' is there and is no text
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		array 		$options			'locale' => string: the language the cells are read in, '' or one the site does not serve for the rows as queryElements() has them. 'full' => bool: the global values and the values of every language of each row (only the boolean true; 'yes' or 1 is none). 'uri' => string: the row of that element alone, no row for a uri nobody holds
		 *
		 *	@return 	array							[ 'ok' => true, 'columns' => array, 'elements' => array ], or a refusal
		 */
		static public function readList( array &$appData, string $type, array $options = [] ): array {

			if( in_array( $type, self::types( $appData ), true ) === false )
				return self::_refusal( 404, 'unknown type', 'elements_type_unknown' );

			if( array_key_exists( 'uri', $options ) === true && is_string( $options['uri'] ) === false )
				return self::_refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' );

			$typeData = self::typeData( $appData, $type );
			$model 		= $typeData['model'] ?? [];
			$locale 	= is_string( $options['locale'] ?? null ) === true ? $options['locale'] : '';
			$full 		= ( $options['full'] ?? false ) === true;
			$only 		= $options['uri'] ?? '';

			// The table view reads one translation at a time: global fields plus
			// the picked locale's. Every element is listed, whichever languages
			// hold it: an element with nothing in the picked language shows the
			// text another language holds, and says for each field it took
			// which language it came from ('from', field => locale), so a cell
			// never reads as empty where the element has words. A field whose
			// text is empty counts as having none. 'from' is made over every
			// field of the language, the columns or not: the plain list takes
			// its label from the title whether it is a column or not
			$picked 	= $locale !== '' && \Nino\Locales::verifyLocale( $appData, $locale ) === true;
			$results 	= self::queryElements( $appData, '/'. $type, [], '*', [] );

			$columns 	= self::displayableColumns( $model );

			// The languages the fallback reads, in its order (see getElementWithFallback()):
			// the native one, the languages of the site, then every other bucket of the type file - a
			// language without a text file or switched off is read too, and so is named
			$order 		= array_merge( \Nino\Locales::verifyLocale( $appData, \Nino\Locales::getNativeLocale( $appData ) ) === true ? [ \Nino\Locales::getNativeLocale( $appData ) ] : [], \Nino\Locales::getAvailableLocales( $appData ) );
			foreach( array_keys( $typeData ) as $bucket )
				if( is_string( $bucket ) === true && preg_match( \Nino\Locales::PATTERN, $bucket ) === 1 && is_array( $typeData[$bucket] ) === true )
					$order[] = $bucket;
			$order 		= array_values( array_unique( $order ) );

			$elements = [];
			foreach( $results as $element ) {

				$uri 		= basename( $element['.uri'] ?? '' );
				$values = [];
				$from 	= [];

				if( $only !== '' && $uri !== $only )
					continue;

				if( $picked === true ) {

					$fallback = self::getElementWithFallback( $appData, '/'. $type. '/'. $uri, $locale );

					if( $fallback !== false ) {

						$own = self::getElement( $appData, '/'. $type. '/'. $uri, $locale );
						$own = is_array( $own ) === true ? $own : [];

						foreach( $model as $key => $field ) {

							if( ( $field['locale'] ?? false ) !== true || ( $fallback[$key] ?? null ) === ( $own[$key] ?? null ) )
								continue;

							// The first language, in the order the fallback reads them, that holds the very text
							foreach( $order as $other ) {

								if( $other === $locale )
									continue;

								if( ( $typeData[$other][$uri][$key] ?? null ) === $fallback[$key] ) {
									$from[(string) $key] = $other;
									break;
								}
							}
						}

						$element = $fallback;
					}
				}

				// Only the fields a cell can actually show, so a type with a
				// large rich-text or image field does not ship it to a list
				// that would never render it.
				//
				// Nested rather than merged into the row: a model is free to
				// name a field "label" or "uri", and flattening let such a field
				// overwrite the row's own identity
				foreach( $columns as $key )
					$values[$key] = $element[$key] ?? null;

				$row = [
					'uri' 		=> $uri,
					'label' 	=> self::_label( $element, $uri ),
					'values' 	=> $values,
					'from' 		=> $from,
				];

				if( $full === true ) {

					$read = self::read( $appData, $type, $uri );

					if( $read['ok'] === true )
						$row += [ 'global' => $read['global'], 'locales' => $read['locales'] ];
				}

				$elements[] = $row;
			}

			return [ 'ok' => true, 'columns' => $columns, 'elements' => $elements ];
		}

		/**
		 *	The fields of a type that take textfills and that this account may change, each with the form its text is
		 *	read in (a name of \Nino\Text::FILL_FORMS). What a field takes is the code's to say - the model a type
		 *	editor saves carries only what the editor knows - and a field nobody may change has no icon
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: readTypes() answers it as 'fills'
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		array 		$model				That type's model
		 *
		 *	@return 	array										field => form
		 */
		static public function fillFields( array &$appData, string $type, array $model ): array {

			$fields = [];

			foreach( \Nino\Modules\Legal::PLACEHOLDER_FIELDS[$type] ?? [] as $field )
				if( isset( $model[$field] ) === true && self::mayUpdate( $appData, $type, $field ) === true )
					$fields[$field] = 'placeholder';

			return $fields;
		}

		/**
		 *	The model field keys a table cell can show: everything except an
		 *	image (a file), an array (a structure) and a rich-text string (its
		 *	value is markup, and a cell renders text).
		 *
		 *	The one place the rule lives: readList() answers these keys as its
		 *	columns, and the panel draws exactly those (see the workbench's
		 *	Elements script, _renderList()).
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: readList() answers it as 'columns'
		 *
		 *	@param		array 		$model				Type model definition
		 *
		 *	@return 	array										Field keys, in model order
		 */
		static public function displayableColumns( array $model ): array {

			$keys = [];

			foreach( $model as $key => $field ) {

				$type = (string) ( $field['type'] ?? '' );

				if( in_array( $type, [ 'image', 'array' ], true ) === true )
					continue;

				if( $type === 'string' && ( $field['html'] ?? false ) === true )
					continue;

				$keys[] = (string) $key;
			}

			return $keys;
		}

		/**
		 *	A model as the form is drawn from it: the 'label' a type gives a field
		 *	- a string or a locale => string map - is the one string for the language
		 *	(see \Nino\Features::localized()), and a label that is neither is none
		 *
		 *	@param		array 		$model				The model of a type
		 *	@param		string		$locale				The language of the labels
		 *
		 *	@return 	array										The model, each label a string
		 */
		static private function _labelled( array $model, string $locale ): array {

			foreach( $model as $key => $field ) {

				if( is_array( $field ) === false || array_key_exists( 'label', $field ) === false )
					continue;

				if( \Nino\Features::localizedValid( $field['label'] ) === true )
					$model[$key]['label'] = \Nino\Features::localized( $field['label'], $locale );
				else
					unset( $model[$key]['label'] );
			}

			return $model;
		}

		/**
		 *	Pick a human readable label for an element (for the list view):
		 *	its 'title' field, or its own uri.
		 *
		 *	Deliberately only 'title'. Guessing - 'label'/'name', then the
		 *	first string field in model order - meant the list showed whichever
		 *	field happened to come first, so two types with the same content
		 *	labelled their rows differently and reordering a model silently
		 *	relabelled every row in it. A uri is not as pretty, but it is the
		 *	thing the row actually is.
		 *
		 *	@param		array 		$element			Resolved element data
		 *	@param		string		$uri					Element uri, used when there is no title
		 *
		 *	@return 	string									Label
		 */
		static private function _label( array $element, string $uri ): string {

			if( isset( $element['title'] ) === true && is_scalar( $element['title'] ) === true && (string) $element['title'] !== '' )
				return (string) $element['title'];

			return '/'. $uri;
		}

		/**
		 *	One element as the workbench's panel reads it for its form: the global fields, the fields of each
		 *	language of the site, and every bucket of the type file that holds it. The checks are the panel's
		 *	and are made in this order, the first that fails answers: the type is one of types(), the uri is
		 *	not empty and holds no '/', some language of the site has the element. The caller guards the
		 *	request (\Nino\Auth::guard() or \Nino\Admin\Admin::guardPerm()); this asks no right, and answers
		 *	what a result is, not a response
		 *
		 *	A refusal is [ 'ok' => false, 'status' => int, 'error' => string, 'code' => string, 'params' => array,
		 *	'field' => string, 'fields' => array ]:
		 *
		 *	  404 'unknown type or element'		elements_type_unknown, elements_uri_invalid (in this order)
		 *	  404 'element not found'				elements_unknown
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$uri					The element's name within the type, one segment
		 *
		 *	@return 	array							[ 'ok' => true, 'global' => field => value, 'locales' => locale => field => value, 'raw' => bucket => stored entry ], or a refusal
		 */
		static public function read( array &$appData, string $type, string $uri ): array {

			if( in_array( $type, self::types( $appData ), true ) === false )
				return self::_refusal( 404, 'unknown type or element', 'elements_type_unknown' );

			if( $uri === '' || str_contains( $uri, '/' ) === true )
				return self::_refusal( 404, 'unknown type or element', 'elements_uri_invalid' );

			$typeData = self::typeData( $appData, $type );
			$model = $typeData['model'] ?? [];
			$globalKeys = [];
			$localeKeys = [];

			foreach( $model as $key => $field )
				if( ( $field['locale'] ?? false ) === true )
					$localeKeys[] = $key;
				else
					$globalKeys[] = $key;

			$global 	= [];
			$locales	= [];
			$found		= false;

			foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale ) {

				$element = self::getElement( $appData, '/'. $type. '/'. $uri, $locale, [] );

				if( $element === [] )
					continue;

				$found = true;

				foreach( $globalKeys as $key )
					$global[$key] = self::_shown( $model[$key] ?? [], $element[$key] ?? null );

				$locales[$locale] = [];
				foreach( $localeKeys as $key )
					$locales[$locale][$key] = self::_shown( $model[$key] ?? [], $element[$key] ?? null );
			}

			if( $found === false )
				return self::_refusal( 404, 'element not found', 'elements_unknown' );

			return [
				'ok' 			=> true,
				'global' 	=> $global,
				'locales' => $locales,
				'raw' 		=> self::rawBuckets( $typeData, $uri ),
			];
		}

		/**
		 *	Insert or update an element with every check the workbench's panel makes for the account that is
		 *	signed in. The caller guards the request (\Nino\Auth::guard() or \Nino\Admin\Admin::guardPerm()):
		 *	these functions do not ask the panel's door '/_admin/elements/manage', so an account without it gets
		 *	everything its scoped rights allow. With no account signed in no scoped right narrows anything, and
		 *	a caller that acts for a visitor decides for itself what it lets through. The older writers
		 *	insertElement() and updateElement() check none of this: they stay for code that needs no such checks.
		 *
		 *	The checks are made in this order, the first that fails answers:
		 *
		 *	  1. the type is one of types()								400 'invalid type, uri or locale'	elements_type_unknown
		 *	  2. the uri: not empty (a numbered type
		 *	     assigns it to an insert), not '*', no '/', and
		 *	     for a new element a slug of letters, digits,
		 *	     hyphens and underscores								400 'invalid type, uri or locale'	elements_uri_invalid
		 *	  3. the locale is one of the site's						400 'invalid type, uri or locale'	elements_locale_invalid
		 *	  4. the option 'was' is an array and the option
		 *	     'force' a boolean, where they are there			400 'the option was ...'	elements_stamp_invalid
		 *	  5. a new element: the scoped insert right		403 'not allowed to add elements of this type'	elements_insert_not_allowed
		 *	  6. every posted field: the scoped update
		 *	     right, all named at once; a posted key
		 *	     the model does not have is asked too						403 'not allowed to change the field(s) ...'	elements_fields_not_allowed
		 *	  7. an image field holds no name but its own,
		 *	     judged here and once more in the write, with
		 *	     the type file as the lock of the write finds it		400 'an image is set by uploading it: ...'	elements_image_upload
		 *	  8. the html of a field with 'html' is sanitised, which refuses nothing
		 *	  9. the write of insertElement() or updateElement(), whose notices are caught and are the answer,
		 *	     in this order: whether the element exists (404 elements_unknown for an update of one that does not,
		 *	     400 elements_exists for an insert of one that does), the lock of the type file (elements_save_failed),
		 *	     for an update that the element is in the file as locked (404 elements_unknown), the stamp (409
		 *	     elements_changed, see below) and the image rule of 7 (elements_image_upload), the callbacks of the model's fields, whose false is
		 *	     elements_vetoed with "Callback '...' returns an error." before any value is judged - a
		 *	     required key that is emptied included -, then the
		 *	     values, field by field in the model's order, the first that fails answering (a required key
		 *	     that is missing or empty: elements_missing_key; a value of the wrong type: elements_wrong_type;
		 *	     one that is not allowed: elements_value_refused; a reference rule: elements_reference, with the
		 *	     key of the field), then what a callback of the write refused with refuse() (400, the sentences,
		 *	     the field and 'fields' it names, the code where exactly one sentence has one) or any other
		 *	     veto or notice (elements_vetoed, the sentence of the notice, or 'save failed'; a notice that a
		 *	     callback raised is one whatever it says, and gives no other code), and last the
		 *	     write of the type file (elements_save_failed where it cannot be written)
		 *
		 *	The result decides, not the notices: a writer that returned the element is ok, whatever a callback
		 *	said on the way. A callback that throws is no refusal: the exception reaches the caller, and where
		 *	the type file is written by then (a '/nino/elements/committed' hook) the pictures it took out of an
		 *	image field are deleted first.
		 *
		 *	A save that empties an image field deletes the file the field held in the type file as the lock of
		 *	the write found it, where it lies in the folder of the type's own uploads and no element names it any
		 *	more (see removable()); a file that cannot be deleted is no refusal of the save.
		 *
		 *	Two windows that read an element and save it: the options 'was' and 'force' say what the second
		 *	one is to find. 'was' is [ field => the value read() (or the answer of a save) gave ] for the fields the
		 *	caller is about to write; one save is one language, so a global field is compared with the global value
		 *	and a field of a language with the value of $locale. A key of 'was' that is not in $fields is ignored, a
		 *	field of $fields with no entry in 'was' is not compared, and no 'was' is no comparison. The comparison
		 *	is made under the lock of the type file, against the file as locked and before a callback of the type
		 *	has run; a field whose value is another than it was read is a refusal, 409 elements_changed, and
		 *	nothing is written: 'params' holds the fields as one string, in the order of $fields, 'field' the first,
		 *	'fields' one entry [ 'field' =>, 'error' =>, 'code' => ] for each, and 'stored' - on this refusal alone -
		 *	[ field => the value the file holds, as read() shows it ]. A value is the same where it reads the same:
		 *	nothing and '' for text, a date or a picture; nothing and false for a yes or no; 5 and 5.0; nothing and
		 *	an empty list. 'force' => true leaves the comparison out of this one save and every other check stays.
		 *	A 'was' that is no array or a 'force' that is no boolean is 400 elements_stamp_invalid, before anything
		 *	is locked and before the rights are asked; with 'new' => true a valid 'was' is ignored. An update of an
		 *	element that the locked file does not hold is elements_unknown with a stamp and without. The older writers
		 *	take no stamp
		 *
		 *	A refusal is [ 'ok' => false, 'status' => int, 'error' => string, 'code' => string, 'params' => array,
		 *	'field' => string, 'fields' => array ]. 'code' is the callback's own for a refusal of a callback, and
		 *	'' where the callback gave none (refuse() without a code) or where the refusal holds several
		 *	sentences. 'field' is the key a refusal is about, 'params' what belongs in its sentence
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$uri					The element's name within the type, one segment; '' for an insert into a numbered type
		 *	@param		string		$locale				The language the fields of a language are written in
		 *	@param		array 		$fields				field => value; only these keys are written
		 *	@param		array 		$options			'new' => bool: an insert (default: an update); only the boolean true is an insert, 'true' or 1 is an update. 'was' => array: the values as they were read, 'force' => bool: save without comparing them (see above)
		 *
		 *	@return 	array							[ 'ok' => true, 'element' => the element as saved, 'nextUri' => the uri a numbered type assigns next, '' for another ], or a refusal
		 */
		static public function save( array &$appData, string $type, string $uri, string $locale, array $fields, array $options = [] ): array {

			$isNew 	= ( $options['new'] ?? false ) === true;
			$known 	= in_array( $type, self::types( $appData ), true );

			if( $known === false )
				return self::_refusal( 400, 'invalid type, uri or locale', 'elements_type_unknown' );

			// A numbered type assigns the uri, so an insert into one arrives
			// without one and the kernel allocates it under the type file's lock
			// (see AUTOINCREMENT_PAD). An update always names its element - by
			// then it has a uri like any other.
			$numbered = $isNew === true && $uri === '' && self::readAutoincrement( self::typeData( $appData, $type ) ) !== null;

			if( ( $uri === '' && $numbered === false ) || ( $uri !== '' && self::refusesName( $uri ) === true ) || ( $isNew === true && $numbered === false && self::_validNewUri( $uri ) === false ) )
				return self::_refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' );

			if( \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				return self::_refusal( 400, 'invalid type, uri or locale', 'elements_locale_invalid' );

			// The stamp's options are shape checks like the ones above: refused before anything is locked, and
			// refused with 'force' as well - it leaves the comparison out and no other check
			if( ( array_key_exists( 'was', $options ) === true && is_array( $options['was'] ) === false ) || ( array_key_exists( 'force', $options ) === true && is_bool( $options['force'] ) === false ) )
				return self::_refusal( 400, 'the option was is a list of the values that were read and the option force is true or false', 'elements_stamp_invalid' );

			if( $isNew === true && self::mayInsert( $appData, $type ) === false )
				return self::_refusal( 403, 'not allowed to add elements of this type', 'elements_insert_not_allowed' );

			// Field by field, and refused rather than filtered: dropping the
			// fields the account may not write would answer 200 to a form that
			// then shows the old value back, which reads as the save having
			// failed silently. Naming them says what happened
			$refused = [];
			foreach( array_keys( $fields ) as $field )
				if( self::mayUpdate( $appData, $type, (string) $field ) === false )
					$refused[] = (string) $field;

			if( $refused !== [] )
				return self::_refusal( 403, 'not allowed to change the field(s) '. implode( ', ', $refused ), 'elements_fields_not_allowed', [ implode( ', ', $refused ) ], (string) $refused[0] );

			// A model field with 'html' => true gets the same whitelist-tag sanitizing Text
			// uses - never trust the client's html. Which tags that is depends on the
			// field: 'blocks' keeps paragraphs and lists too, and a 'breaks' field is
			// plain text whose newlines are kept as they are
			$model = self::typeData( $appData, $type )['model'] ?? [];

			// An image field gets its value from an upload alone, which writes a name of
			// its own making. A save may leave what the element holds as it is or empty the
			// field - nothing else, since the name is shown on public pages and is the file
			// that is deleted with the picture
			foreach( $fields as $key => $value )
				if( ( $model[$key]['type'] ?? '' ) === 'image' && $value !== '' && $value !== self::_storedImage( $appData, '/'. $type. '/'. $uri, $model[$key], (string) $key, $locale ) )
					return self::_refusal( 400, 'an image is set by uploading it: '. $key, 'elements_image_upload', [ (string) $key ], (string) $key );

			foreach( $fields as $key => $value )
				if( is_string( $value ) === true && ( $model[$key]['html'] ?? false ) === true )
					$fields[$key] = \Nino\Html::sanitizeHtml( $value, \Nino\Html::fieldFormat( $model[$key] ) );

			// What the caller read, for the fields it is about to write and has a value of: compared under the
			// lock of the type file by the write, which is where nobody else can write between look and write.
			// An insert is decided by "exists" under that lock and takes none
			$stamp = null;

			if( $isNew === false && ( $options['force'] ?? false ) !== true && isset( $options['was'] ) === true ) {

				$stamp = [];

				foreach( $fields as $key => $value )
					if( array_key_exists( $key, $options['was'] ) === true )
						$stamp[$key] = $options['was'][$key];
			}

			// The image rule above was judged before the lock; the write judges it once more on the file as it
			// locks it. What another request uploaded or removed since the cache of this one was filled (a second
			// process, or the lock this save waited for) is in the file and not in that cache. The names this save
			// takes out of an image field are asked for as well: their files are deleted below
			$checks = null;
			$found	= null;

			if( $isNew === false ) {

				$posted = [];

				foreach( $fields as $key => $value )
					if( ( $model[$key]['type'] ?? '' ) === 'image' && $value !== '' )
						$posted[$key] = $value;

				$checks = [ 'was' => $stamp, 'images' => $posted, 'release' => true ];
			}

			// The writers say why they refuse in a notice; it is caught here and becomes the answer. A notice
			// that falls while a callback runs is the callback's: its sentence is the answer and it has no code
			$errorMsg = null;
			$foreign	= false;
			$depth		= self::$_callbacksRunning;
			// What php raises under an '@' is masked by error_reporting() and is no notice of the writer
			set_error_handler( function( int $errno, string $errstr ) use ( &$errorMsg, &$foreign, $depth ): bool {
				if( ( error_reporting() & $errno ) !== 0 ) {
					$errorMsg = $errstr;
					$foreign	= self::$_callbacksRunning > $depth;
				}
				return true;
			} );

			try {
				$result = ( $isNew === true )
					? self::insertElement( $appData, '/'. $type. '/'. $uri, $fields, $locale )
					: self::_update( $appData, '/'. $type. '/'. $uri, $fields, $locale, $checks, $found );
			}
			// A callback of the write that throws - a '/nino/elements/committed' hook runs once the type file is
			// written - leaves the pictures that the file does not name to this: they are taken out and the
			// exception goes on. A throw before the write has released no picture, or one the file still names,
			// which removable() keeps
			catch( \Throwable $e ) {
				self::_releasePictures( $appData, $type, $found['released'] ?? [] );
				throw $e;
			}
			finally {
				restore_error_handler();
			}

			if( is_array( $result ) === false ) {

				// Nothing was written, no callback of the type has run and no committed hook has fired. The
				// refusal is the only one that carries more than the seven keys: what the fields hold in the file
				if( isset( $found['changed'] ) === true ) {

					$changed	= $found['changed'];
					$names		= implode( ', ', array_map( 'strval', array_keys( $changed ) ) );

					return self::_refusal( 409, 'changed since it was read: '. $names, 'elements_changed', [ $names ], (string) array_key_first( $changed ), array_map(
						fn( string|int $key ): array => [ 'field' => (string) $key, 'error' => 'changed since it was read', 'code' => 'elements_changed' ],
						array_keys( $changed )
					) ) + [ 'stored' => $changed ];
				}

				// The file holds another name than the one the save posted: the same refusal as the one before the lock
				if( isset( $found['image'] ) === true )
					return self::_refusal( 400, 'an image is set by uploading it: '. $found['image'], 'elements_image_upload', [ $found['image'] ], $found['image'] );

				$refusal = self::refusal( $appData, $model );

				return $refusal ?? self::_noticed( $errorMsg, $foreign );
			}

			self::_releasePictures( $appData, $type, $found['released'] ?? [] );

			// A numbered type's counter has just moved on, so the form's "saving
			// creates /type/00007" promise would otherwise still name the number
			// this very save consumed
			$next = self::getAutoincrement( $appData, '/'. $type );

			return [
				'ok' 			=> true,
				'element' => $result,
				'nextUri' => ( $next === null ) ? '' : self::autoincrementUri( $next ),
			];
		}

		/**
		 *	Delete an element in every language, with the pictures its image fields name where they are the
		 *	type's own uploads (see removable()). The checks are the panel's, made in this order, the first
		 *	that fails answers: the type is one of types() (400 'invalid type or uri', elements_type_unknown),
		 *	the uri is not empty, is not '*' and holds no '/' (the same, elements_uri_invalid), the scoped delete right
		 *	(403 'not allowed to delete elements of this type', elements_delete_not_allowed), then the
		 *	delete of deleteElement(), whose return value decides: anything but true is a refusal, 409 with
		 *	the sentence of the last notice of the delete, or 'delete vetoed' (elements_vetoed); a notice of the
		 *	writer that says the type file could not be locked or written is elements_save_failed, the same
		 *	words in a notice of a callback are a veto. When it returned true
		 *	the element is gone, the pictures are deleted and the answer is ok, whatever notice fell on the
		 *	way - a warning of a callback, a notice of a '/nino/elements/committed' hook. An element that does
		 *	not exist is deleted all the same: the answer is ok, as deleteElement()'s is, with a stamp as well.
		 *	The caller guards the request (see save()), and these functions do not ask the panel's door; a
		 *	refusal has the shape save() documents
		 *
		 *	The option 'was' is what read() answered, 'global' and 'locales' (its other keys are ignored): the
		 *	element the caller is about to delete. Under the lock of the type file, before a callback of the
		 *	delete has run, the element as read() would show it from the file as locked is compared with it by
		 *	the rule of save(), every field of the model in every language that holds the element: another value
		 *	or another set of languages is a refusal, 409 elements_delete_changed, with 'stored' - on this
		 *	refusal and elements_changed alone - the element as read() shows it from the file, 'params' []
		 *	and 'field' ''. Nothing is deleted then and no callback has run. A picture replaced under the same
		 *	name is no other value. A 'was' that is no array, or whose 'global' or 'locales' is none, or an entry
		 *	of whose 'locales' is none, is 400 elements_stamp_invalid, before anything is locked and before the
		 *	rights are asked. No 'was' is no comparison. The names of the pictures are read from the type file
		 *	as the lock found it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$uri					The element's name within the type, one segment
		 *	@param		array 		$options			'was' => array: the element as read() answered it, 'global' and 'locales' (see above)
		 *
		 *	@return 	array							[ 'ok' => true ], or a refusal
		 */
		static public function remove( array &$appData, string $type, string $uri, array $options = [] ): array {

			if( in_array( $type, self::types( $appData ), true ) === false )
				return self::_refusal( 400, 'invalid type or uri', 'elements_type_unknown' );

			if( self::refusesName( $uri ) === true )
				return self::_refusal( 400, 'invalid type or uri', 'elements_uri_invalid' );

			// The shape of the stamp is checked like the ones above: before anything is locked and before the rights
			$was = null;

			if( array_key_exists( 'was', $options ) === true ) {

				$was = $options['was'];

				if( is_array( $was ) === false || is_array( $was['global'] ?? null ) === false || is_array( $was['locales'] ?? null ) === false || count( array_filter( $was['locales'], 'is_array' ) ) !== count( $was['locales'] ) )
					return self::_refusal( 400, 'the option was is the element as read() answered it', 'elements_stamp_invalid' );
			}

			if( self::mayDelete( $appData, $type ) === false )
				return self::_refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' );

			$elementUri = '/'. $type. '/'. $uri;
			$found			= [];

			$errorMsg = null;
			$foreign	= false;
			$depth		= self::$_callbacksRunning;
			// What php raises under an '@' is masked by error_reporting() and is no notice of the writer
			set_error_handler( function( int $errno, string $errstr ) use ( &$errorMsg, &$foreign, $depth ): bool {
				if( ( error_reporting() & $errno ) !== 0 ) {
					$errorMsg = $errstr;
					$foreign	= self::$_callbacksRunning > $depth;
				}
				return true;
			} );

			try {
				$deleted = self::_delete( $appData, $elementUri, '*', $was, $found );
			}
			// A '/nino/elements/committed' hook that throws runs once the element is gone from the file: its pictures
			// are taken out and the exception goes on. A throw before the write finds the file still naming them,
			// which removable() keeps
			catch( \Throwable $e ) {
				self::_releasePictures( $appData, $type, $found['images'] ?? [] );
				throw $e;
			}
			finally {
				restore_error_handler();
			}

			// Nothing was deleted and no callback has run: the element is as another window left it
			if( isset( $found['changed'] ) === true )
				return self::_refusal( 409, 'changed since it was read', 'elements_delete_changed' ) + [ 'stored' => $found['changed'] ];

			// The return value of the delete decides: a notice that fell while it ran - a warning of a
			// callback, one of a '/nino/elements/committed' hook - is no refusal of an element that is gone
			if( $deleted !== true )
				return self::_deleteRefusal( $errorMsg, $foreign );

			// Only once the element itself is actually gone - an "image" field's
			// value is just a filename reference, deleting the element wouldn't
			// otherwise touch the file it points to at all. Under the lock of the type file, as an upload
			// writes under it: a picture that an element created meanwhile names is not taken, nor its folder
			self::_releasePictures( $appData, $type, $found['images'] ?? [] );

			return [ 'ok' => true ];
		}

		/**
		 *	Delete the pictures of an element that is gone, as far as removable() says they are the type's own and
		 *	no element names them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		array 		$filenames		Names below /images/
		 *
		 *	@return 	void
		 */
		static private function _dropPictures( array &$appData, string $type, array $filenames ): void {

			foreach( $filenames as $filename ) {

				if( self::removable( $appData, $type, $filename ) === false )
					continue;

				\Nino\Images::delete( $appData, $filename );
				self::tidyFolder( $appData, $type, $filename );
			}
		}

		/**
		 *	Take the folder of an element's pictures away once no file is in it: a picture is stored as
		 *	elements/<type>/<element>/<field>.<W>x<H>.<ext>, and the folder is the one the name of the picture gives, never one
		 *	put together from a uri. rmdir() takes an empty folder and nothing else - a file of another field, one that arrives
		 *	between the delete and this call, a hidden file, a folder and a link all keep it, and a refusal is no error. A name
		 *	of an earlier upload lies in the folder of the type, which is not touched. Measured with a folder that holds a
		 *	hidden file, one that holds a folder and one that is a link to a folder
		 *
		 *	@internal	Internal to the kernel and the workbench's Types panel, no part of the interface a feature builds on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$filename			A filename below /images/ that removable() accepted
		 *
		 *	@return 	void
		 */
		static public function tidyFolder( array &$appData, string $type, string $filename ): void {

			$folder = dirname( $filename );

			if( dirname( $folder ) !== 'elements/'. $type )
				return;

			@rmdir( \Nino\Filesystem::path( $appData, '/images/'. $folder ) );
		}

		/**
		 *	Delete the pictures a save took out of an image field, or the pictures of an element that is gone. The lock is taken for the look at the file: a
		 *	picture another element or another language names is not released, and an upload of the same name
		 *	(the names are deterministic) that waits for this lock is not deleted under its feet
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		array 		$released			Names below /images/
		 *
		 *	@return 	void
		 */
		static private function _releasePictures( array &$appData, string $type, array $released ): void {

			// A lock that cannot be taken keeps the pictures: a picture left on the disk is garbage, a picture deleted without the
			// lock may be the upload of a request that holds it
			if( $released === [] || \Nino\Filesystem::lockFile( $appData, self::_typeFile( $type ) ) === false )
				return;

			try {
				self::_dropPictures( $appData, $type, $released );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, self::_typeFile( $type ) );
			}
		}

		/**
		 *	What the write that was just refused named, as the answer of a write: 400, with
		 *
		 *	  fields	every refusal whose field the type has (a key of its model, or
		 *						'.uri'), as [ 'field' => , 'error' => , 'code' => ], in the order
		 *						the callbacks named them
		 *	  field		the first of those, which is the one the workbench marks and focuses
		 *	  error		the sentences that name no field of the type, all of them in their
		 *						order - they have no field to stand at, so the status line says
		 *						them; where every sentence has its field, the first sentence
		 *	  code		the code of the one sentence the error is, if it has a code
		 *
		 *	So every sentence a callback gave reaches the person: at its field, or in the status line. The
		 *	refusal has the shape save() documents. The workbench's image upload asks it too
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: a feature reads the refusal save() answers
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	array|null								The refusal; null where the write named none (see refusals())
		 */
		static public function refusal( array &$appData, array $model ): ?array {

			$refusals = self::refusals( $appData );

			if( $refusals === [] )
				return null;

			$named		= [];
			$general	= [];

			foreach( $refusals as $refusal )
				if( $refusal['field'] === '.uri' || isset( $model[ $refusal['field'] ] ) === true )
					$named[] = $refusal;
				else
					$general[] = $refusal;

			$said = $general === [] ? [ $named[0] ] : $general;

			return self::_refusal( 400, implode( ' ', array_column( $said, 'error' ) ), count( $said ) === 1 ? $said[0]['code'] : '', [], $named === [] ? '' : $named[0]['field'], $named );
		}

		/**
		 *	Every uploaded image filename currently stored on an element - a
		 *	locale-scoped image field can differ per locale, so all of them
		 *	need checking, not just the global bucket
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *	@param		string		$elementUri		Full element uri (eg. "/portfolio/item1")
		 *
		 *	@return 	array							Distinct, non-empty filenames
		 */
		static public function imageFilenames( array &$appData, string $type, string $elementUri ): array {

			$model = self::typeData( $appData, $type )['model'] ?? [];
			$imageKeys = [];
			foreach( $model as $key => $field )
				if( ( $field['type'] ?? '' ) === 'image' )
					$imageKeys[] = $key;

			if( $imageKeys === [] )
				return [];

			$filenames = [];

			foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale ) {
				$element = self::getElement( $appData, $elementUri, $locale, [] );
				foreach( $imageKeys as $key )
					if( is_string( $element[$key] ?? null ) === true && $element[$key] !== '' )
						$filenames[$element[$key]] = true;
			}

			return array_keys( $filenames );
		}

		/**
		 *	Whether a file below /images may be deleted for an element of a type:
		 *	it lies in the place this type's uploads write to (elements/<type>/),
		 *	climbs out of nowhere, and no element of any type names it in an image
		 *	field. A value that was written by hand, or by a type's model
		 *	that changed, names whatever it likes; the file it names is not for
		 *	the elements to remove unless the type made it
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type (eg. "services")
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	bool
		 */
		static public function removable( array &$appData, string $type, string $filename ): bool {

			$prefix = 'elements/'. $type. '/';

			if( str_starts_with( $filename, $prefix ) === false || strlen( $filename ) === strlen( $prefix ) || str_contains( $filename, '..' ) === true )
				return false;

			// A type file that cannot be read may name the file: what cannot be looked at is not known to be unnamed, and the
			// picture stays. Measured with a second type whose file has a syntax error and one that returns 5, both naming it
			foreach( self::types( $appData ) as $other )
				if( self::_readsAsType( $appData, self::_typeFile( $other ) ) === false || in_array( $filename, self::_namedImages( $appData, $other ), true ) === true )
					return false;

			return true;
		}

		/**
		 *	Every storage bucket that holds this element, verbatim - the
		 *	'*' bucket with its global fields and one bucket per locale. A
		 *	read-only view for whoever manages a type: what a form shows
		 *	is already the resolved value, this is what is actually on disk
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel, no part of the interface a feature builds on: a feature reads the buckets from read()
		 *
		 *	@param		array 		$typeData			The type file's content
		 *	@param		string		$uri					Element uri within the type
		 *
		 *	@return 	array							[ bucket => stored entry ]
		 */
		static public function rawBuckets( array $typeData, string $uri ): array {

			$raw = [];

			foreach( $typeData as $bucket => $entries ) {

				if( $bucket === 'model' || is_array( $entries ) === false )
					continue;

				if( array_key_exists( $uri, $entries ) === true )
					$raw[(string) $bucket] = $entries[$uri];
			}

			return $raw;
		}

		/**
		 *	A refusal of read(), save() or remove()
		 *
		 *	@param		int				$status				400, 403, 404 or 409
		 *	@param		string		$error				The English sentence
		 *	@param		string		$code
		 *	@param		array 		$params				What belongs in the sentence, in order
		 *	@param		string		$field				The key the refusal is about, '' for none
		 *	@param		array 		$fields				The refusals of a callback that name a field of the type
		 *
		 *	@return 	array
		 */
		static private function _refusal( int $status, string $error, string $code, array $params = [], string $field = '', array $fields = [] ): array {
			return [ 'ok' => false, 'status' => $status, 'error' => $error, 'code' => $code, 'params' => $params, 'field' => $field, 'fields' => $fields ];
		}

		/**
		 *	The refusal for what a write that returned no element said in a notice. The kernel words a refusal
		 *	of a value in English: the key it is about is the parameter of the sentence and the field of the
		 *	answer. A write that said nothing was vetoed, and so was one whose last notice a callback raised:
		 *	whatever such a notice says, its code is not read from it
		 *
		 *	@param		string|null		$message		The last notice of the write
		 *	@param		bool					$foreign		Whether a callback raised it
		 *
		 *	@return 	array
		 */
		static private function _noticed( ?string $message, bool $foreign = false ): array {

			if( $message === null )
				return self::_refusal( 400, 'save failed', 'elements_vetoed' );

			if( $foreign === true )
				return self::_refusal( 400, $message, 'elements_vetoed' );

			if( self::_writeFailed( $message ) === true )
				return self::_refusal( 400, $message, 'elements_save_failed' );

			foreach( [
				'/^Wrong var type \'(.*?)\' in \'/s'					=> 'elements_wrong_type',
				'/^Missing required element key \'(.*?)\' in \'/s'	=> 'elements_missing_key',
				'/^Element value \'(.*?)\' is (?:not whitelisted|blacklisted)\.$/s'	=> 'elements_value_refused',
				'/^Element reference \'(.*?)\' in \'/s'				=> 'elements_reference',
			] as $pattern => $code )
				if( preg_match( $pattern, $message, $found ) === 1 )
					return self::_refusal( 400, $message, $code, [ $found[1] ], $found[1] );

			// An element that is not there is 404 as it is for read() and for every action of the panel on one; the uri
			// that is taken stays 400. Measured with save() of an update of an element another request deleted: the
			// refusal was 400 where the upload, the removal of a picture and the reading of the same element say 404
			if( preg_match( '/^Element \'.*\' does not exist\.$/s', $message ) === 1 )
				return self::_refusal( 404, $message, 'elements_unknown' );

			if( preg_match( '/^Element \'.*\' already exists\.$/s', $message ) === 1 )
				return self::_refusal( 400, $message, 'elements_exists' );

			return self::_refusal( 400, $message, 'elements_vetoed' );
		}

		/**
		 *	The refusal for a delete that did not return true. A notice that says the type file could not be
		 *	locked or the element could not be written is elements_save_failed; any other notice, and every
		 *	one a callback raised, is a veto with its sentence, and a delete that said nothing was vetoed
		 *	without a refusal
		 *
		 *	@param		string|null		$message		The last notice of the delete
		 *	@param		bool					$foreign		Whether a callback raised it
		 *
		 *	@return 	array
		 */
		static private function _deleteRefusal( ?string $message, bool $foreign = false ): array {

			if( $message === null )
				return self::_refusal( 409, 'delete vetoed', 'elements_vetoed' );

			if( $foreign === true )
				return self::_refusal( 409, $message, 'elements_vetoed' );

			return self::_refusal( 409, $message, self::_writeFailed( $message ) === true ? 'elements_save_failed' : 'elements_vetoed' );
		}

		/**
		 *	The callbacks of a name, run as \Nino\Callbacks::doCallbacks() runs them and counted while they run: a
		 *	notice that falls meanwhile is the callback's own, and save() and remove() do not read a code from it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The hook name
		 *	@param		mixed			&$args				(reference) What the callbacks are handed
		 *
		 *	@return 	mixed							What doCallbacks() answers
		 */
		static private function _callbacks( array &$appData, string $name, mixed &$args = null ): mixed {

			self::$_callbacksRunning++;

			try {
				return \Nino\Callbacks::doCallbacks( $appData, $name, $args );
			}
			finally {
				self::$_callbacksRunning--;
			}
		}

		/**
		 *	Whether a notice of a writer says that the type file could not be written: it could not be locked
		 *	for writing, or the write itself failed
		 *
		 *	@param		string		$message			The notice
		 *
		 *	@return 	bool
		 */
		static private function _writeFailed( string $message ): bool {
			return preg_match( '/^Element type \'.*\' could not be locked for writing\.$|^Element \'.*\' could not be written\.$/s', $message ) === 1;
		}

		/**
		 *	A new element uri becomes both an array key and (for image fields) a
		 *	filename component, so it is held to the slug syntax the form's own
		 *	hint promises. Only new ones: reading, changing and deleting never re-validate
		 *	(but for '' and '*', which name no element), so a uri written by hand stays reachable
		 *
		 *	@param		string		$uri
		 *
		 *	@return 	bool
		 */
		static private function _validNewUri( string $uri ): bool {
			return preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $uri ) === 1;
		}

		/**
		 *	What an element holds in one image field, for the scope the field is
		 *	written in: its language for a field per language, the whole element
		 *	otherwise - the same place an upload reads the file it replaces
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$elementUri		Full element uri (eg. "/portfolio/item1")
		 *	@param		array			$field				The field's model entry
		 *	@param		string		$key					The field's key
		 *	@param		string		$locale				The language the save is for
		 *
		 *	@return 	string							The filename, '' where the field holds none
		 */
		static private function _storedImage( array &$appData, string $elementUri, array $field, string $key, string $locale ): string {

			$element = self::getElement( $appData, $elementUri, ( $field['locale'] ?? false ) === true ? $locale : '*' );
			$stored	 = is_array( $element ) === true ? ( $element[$key] ?? '' ) : '';

			return is_string( $stored ) === true ? $stored : '';
		}

		/**
		 *	Every filename the image fields of one type hold, in every language and
		 *	for every element, read from the type's file
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					The bare name of the type
		 *
		 *	@return 	array							Distinct, non-empty filenames
		 */
		static private function _namedImages( array &$appData, string $type ): array {

			$typeData	= self::typeData( $appData, $type );
			$keys			= [];

			foreach( is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [] as $key => $field )
				if( is_array( $field ) === true && ( $field['type'] ?? '' ) === 'image' )
					$keys[] = $key;

			if( $keys === [] )
				return [];

			$named = [];

			foreach( $typeData as $bucket => $elements ) {

				if( $bucket === 'model' || is_array( $elements ) === false )
					continue;

				foreach( $elements as $values )
					foreach( is_array( $values ) === true ? $keys : [] as $key )
						if( is_string( $values[$key] ?? null ) === true && $values[$key] !== '' )
							$named[$values[$key]] = true;
			}

			return array_map( 'strval', array_keys( $named ) );
		}

		/**
		 *	What a form shows of a stored value. A yes or no is shown as the
		 *	kernel delivers it - the way a query reads it (see queryElements()):
		 *	on where its text is '1', so the 1 of a hand-written file is on as
		 *	true is, and 0, '' or any other text is off. The file keeps what it
		 *	holds until the field is changed
		 *
		 *	@param		array 		$field				The field's definition in the model
		 *	@param		mixed			$value				The stored value
		 *
		 *	@return 	mixed							A boolean for a yes or no, the value as it is for any other field
		 */
		static private function _shown( array $field, mixed $value ): mixed {

			if( ( $field['type'] ?? '' ) !== 'boolean' || $value === null )
				return $value;

			return ( is_bool( $value ) === true ? ( $value === true ? '1' : '0' ) : ( is_scalar( $value ) === true ? (string) $value : '0' ) ) === '1';
		}

		private static function getElementFile( array &$appData, string $typeUri ): array|false {

			$typeUri = '/'. trim( $typeUri, '/' );

			if( isset( self::PLACEHOLDERS[$typeUri] ) === true )
				return self::PLACEHOLDERS[$typeUri];

			$typeFile = self::_typeFile( $typeUri );

			// A type file with a syntax error throws a ParseError where it is included: it is as unusable as one that returns
			// no array and is answered the same way. Measured with a type file that ends in '] ;' and one that returns 5
			$file = self::_parses( $appData, $typeFile ) === true ? \Nino\Filesystem::getFileContent( $appData, $typeFile, false ) : false;

			// A type file that is there and returns no array (return 5, a
			// string, null, true, an object, or no return at all) is as
			// unusable as one that is not there, and is answered the same way:
			// without this the return type threw a TypeError at every caller.
			// Measured on each of those forms against a missing file.
			if( is_array( $file ) === false ) {

				trigger_error( 'Invalid element php file \''. $typeFile. '\'' );

				return false;
			}

			return $file;
		}

		// Insert an element type
		static public function insertElementType( array &$appData, string $typeUri, array $model, bool $autoincrement = false ): mixed {

			$typeUri = '/'. trim( $typeUri, '/' );

			if( isset( self::PLACEHOLDERS[$typeUri] ) === true ) {

				trigger_error( 'Element type \''. $typeUri. '\' is the kernel\'s and is never written.' );

				return false;
			}

			$typeFile = self::_typeFile( $typeUri );

			// Check if element exists. A file that is there and does not parse is there
			if( self::_parses( $appData, $typeFile ) === false || \Nino\Filesystem::getFileContent( $appData, $typeFile, '' ) !== '' )
				return ! trigger_error( 'Element type \''. $typeUri. '\' already exists.' );

			if( \Nino\Filesystem::putFileContent( $appData, $typeFile, self::_newTypeData( $model, $autoincrement ) ) === false )
				return ! trigger_error( 'Element type \''. $typeUri. '\' could not be written.' );

			return true;
		}

		// The content of a type file that has no element yet: the model, cut
		// to the fields the kernel knows, and the defaults those fields carry
		// in the bucket every element inherits from
		static private function _newTypeData( array $model, bool $autoincrement = false ): array {

			$typeData = [
				'model'			=> [],
				'*'					=> [
					'*'				=> [],
				],
			];

			// See AUTOINCREMENT_PAD: the key holds the next number due, and a
			// brand new type starts at the first one
			if( $autoincrement === true )
				$typeData['autoincrement'] = 1;

			// Fill model
			foreach( $model AS $key => $data ) {

				if( isset( $data['type'] ) === false || in_array( $data['type'], self::FIELD_TYPES, true ) === false )
					continue;

				// An 'element' field is a reference to another element, and the
				// type it may point at is part of the field, not of the value -
				// without it there is nothing to offer a choice from, so such a
				// field is not a field at all
				if( $data['type'] === 'element' && trim( (string) ( $data['elementType'] ?? '' ) ) === '' )
					continue;

				// How many elements one reference may hold. Presence of an int is
				// the switch, the same shape a numbered type's 'autoincrement'
				// uses: 0 is "as many as you like", a positive number caps the
				// list, and an absent key is the single reference this field has
				// always been - so every model written before this keeps its exact
				// meaning. Anything else is a mistake rather than a smaller cap,
				// and dropping the key leaves the field single rather than
				// silently unlimited
				if( $data['type'] === 'element' && ( is_int( $data['multiple'] ?? null ) === false || $data['multiple'] < 0 ) )
					unset( $data['multiple'] );

				if( isset( $data['default'] ) === true ) {
					if( $data['type'] === 'double' && gettype( $data['default'] ) === 'integer' )
						$data['default'] = (float) $data['default'];
					if( gettype( $data['default'] ) !== self::_expectedGettype( $data ) )
						continue;
				}

				$typeData['model'][$key] = $data;

				if( isset( $data['default'] ) === true )
					$typeData['*']['*'][$key] = $data['default'];
			}

			return $typeData;
		}

		/**
		 *	Add what an install unit brings to an element type, and nothing
		 *	else - the way elements are delivered, as opposed to a whole type
		 *	file that is copied byte for byte (manifest key 'elementTypes').
		 *	Elements are the project's content: a unit may add to them and never
		 *	replaces one, whatever its caller's overwrite flag says.
		 *
		 *	$data has the shape of a type file: 'title' (a string or a locale =>
		 *	string map) and 'model' - read only when the type does not exist
		 *	yet - and the buckets '*' and one per locale, each <id> => [ field
		 *	=> value ]. What happens, per type and element:
		 *
		 *	- no type file and no 'model': nothing, and no failure - a
		 *	  contribution to a type that is not there waits for nobody
		 *	- no type file, a 'model': the type is created, its title in the
		 *	  native language, the model cut to the field types the kernel knows
		 *	  and the defaults of the fields in '*' - then its elements
		 *	- an element in none of the type's buckets and not on the type's
		 *	  tombstone list (REMOVED, [ '<type>' => [ '<id>' ]
		 *	  ], written by a module that lets others contribute to its type
		 *	  when somebody deletes one of its elements for good; deleting a whole
		 *	  type in the Elements panel leaves '<type>' => [] there, which this
		 *	  method does not read - a deleted type is put in place again by the
		 *	  next seed, and a caller that wants it left alone reads that list
		 *	  itself): created, in
		 *	  '*' and in every language of $locales the unit has a version for
		 *	- an element that is there without the version of a language of
		 *	  $locales the unit has: that version is added
		 *	- everything else is left as it is: the title and the model of the
		 *	  type, every value, every element the unit does not name
		 *
		 *	A value goes where the type's own model puts it - the language bucket
		 *	of a field that has 'locale', '*' otherwise - and only for a field
		 *	the model has; a value valueError() refuses is left out with a
		 *	warning, which only ever shows while a unit is applied. The type
		 *	file is read, decided and written under one lock, once, so a second
		 *	run writes nothing. The element cache is dropped and
		 *	'/nino/elements/committed' says 'insert' for each element created
		 *	(locale '*') and 'update' for each version added, as a save in the
		 *	panel does - so a module that keeps an index follows.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$typeUri			The type, with or without its leading slash
		 *	@param		array 		$data					What the unit brings, see above
		 *	@param		array 		$locales			The languages to add versions for
		 *	@param		array 		&$counted		(reference) [ elements created, elements the unit names that were there already ]
		 *
		 *	@return 	true|string							true, or why the type file could not be written
		 */
		static public function seed( array &$appData, string $typeUri, array $data, array $locales, array &$counted = [] ): true|string {

			$counted = [ 0, 0 ];

			$name = trim( $typeUri, '/' );

			if( preg_match( '#^[a-z][a-z0-9_-]*$#', $name ) !== 1 )
				return 'invalid element type "'. $typeUri. '"';

			$typeUri	= '/'. $name;
			$typeFile = self::_typeFile( $typeUri );
			$failed 	= 'could not write /elements/'. $name. '.php';

			// Judged before the lock is taken. A file that is there and does not parse is somebody's to repair, as one that returns no array is
			if( self::_parses( $appData, $typeFile ) === false )
				return true;

			if( \Nino\Filesystem::lockFile( $appData, $typeFile ) === false )
				return $failed;

			$removed 	= array_map( 'strval', (array) ( $appData[ self::REMOVED ][$name] ?? [] ) );
			$changes 	= [];

			$written = \Nino\Filesystem::mutate( $appData, $typeFile, function( mixed $typeData, array &$appData ) use ( $data, $locales, $removed, $typeUri, $typeFile, &$changes, &$counted ): ?array {

				if( is_array( $typeData ) === false ) {

					// A file that is there and does not read as one is somebody's
					// to repair, not this to replace
					if( \Nino\Filesystem::fileExists( $appData, $typeFile ) === true || is_array( $data['model'] ?? null ) === false )
						return null;

					$typeData = self::_newTypeData( $data['model'] );

					if( $typeData['model'] === [] )
						return null;

					// What the unit's '*' bucket says for every element, next to what the
					// fields' own defaults say
					$typeData['*']['*'] = array_merge( $typeData['*']['*'], self::_seedValues( $typeData['model'], $typeUri, '*', $data, '*', [] ) );

					$title = \Nino\Features::localized( $data['title'] ?? '', \Nino\Locales::getNativeLocale( $appData ) );

					if( $title !== '' )
						$typeData = [ 'title' => $title ] + $typeData;

					$changes[] = [ 'operation' => 'type' ];
				}

				$model = is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [];

				// Every id the unit names, in the order it names them
				$ids = [];
				foreach( array_merge( [ '*' ], $locales ) as $bucket )
					if( is_array( $data[$bucket] ?? null ) === true )
						foreach( array_keys( $data[$bucket] ) as $id )
							if( $id !== '*' && preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]*$/', (string) $id ) === 1 )
								$ids[(string) $id] = true;

				foreach( array_keys( $ids ) as $id ) {

					$exists = false;
					foreach( $typeData as $bucketName => $bucketData )
						if( $bucketName !== 'model' && is_array( $bucketData ) === true && array_key_exists( $id, $bucketData ) === true ) {
							$exists = true;
							break;
						}

					if( $exists === false && in_array( $id, $removed, true ) === true )
						continue;

					$counted[ $exists === true ? 1 : 0 ]++;

					if( $exists === false ) {
						$typeData['*'][$id] = self::_seedValues( $model, $typeUri, $id, $data, '*', $locales );
						$changes[] = [ 'operation' => 'insert', 'uri' => $typeUri. '/'. $id, 'locale' => '*' ];
					}

					foreach( $locales as $locale ) {

						if( isset( $typeData[$locale][$id] ) === true || is_array( $data[$locale][$id] ?? null ) === false )
							continue;

						$typeData[$locale][$id] = self::_seedValues( $model, $typeUri, $id, $data, $locale, $locales );

						if( $exists === true )
							$changes[] = [ 'operation' => 'update', 'uri' => $typeUri. '/'. $id, 'locale' => $locale ];
					}
				}

				if( $changes === [] )
					return null;

				unset( $appData['./nino/elements/cache'] );

				return $typeData;
			}, false );

			if( $written === false )
				return $changes === [] ? true : $failed;

			foreach( $changes as $change ) {

				if( $change['operation'] === 'type' )
					continue;

				$change = [
					'operation'		=> $change['operation'],
					'type'				=> $typeUri,
					'uri'					=> $change['uri'],
					'previousUri'	=> null,
					'locale'			=> $change['locale'],
				];
				\Nino\Callbacks::doCallbacks( $appData, '/nino/elements/committed', $change );
			}

			return true;
		}

		/**
		 *	The values of one element for one bucket of a type, as seed() writes
		 *	them: for '*', the fields the model does not keep per language;
		 *	for a language, the ones it does. A value comes from the unit's
		 *	bucket for that language and, for a global field, from the global
		 *	bucket first and then from the first of $locales that has it
		 *
		 *	@param		array 		$model				The model of the type as it is now
		 *	@param		string		$typeUri			For the warning
		 *	@param		string		$id						The element's id
		 *	@param		array 		$data					What the unit brings
		 *	@param		string		$bucket				'*' or a locale
		 *	@param		array 		$locales			The languages being seeded
		 *
		 *	@return 	array										field => value
		 */
		static private function _seedValues( array $model, string $typeUri, string $id, array $data, string $bucket, array $locales ): array {

			$values = [];

			foreach( $model as $key => $field ) {

				if( is_array( $field ) === false )
					continue;

				$perLocale = ( $field['locale'] ?? false ) === true;

				if( $perLocale !== ( $bucket !== '*' ) )
					continue;

				$sources = $bucket === '*' ? array_merge( [ '*' ], $locales ) : [ $bucket, '*' ];

				foreach( $sources as $source ) {

					if( is_array( $data[$source][$id] ?? null ) === false || array_key_exists( $key, $data[$source][$id] ) === false )
						continue;

					$value = $data[$source][$id][$key];

					if( ( $field['type'] ?? '' ) === 'double' && is_int( $value ) === true )
						$value = (float) $value;

					// What the model's default says is not stored, as a save in the
					// panel does not store it
					if( isset( $field['default'] ) === true && $field['default'] === $value )
						break;

					$error = self::valueError( $field, $value, (string) $key, $typeUri. '/'. $id );

					if( $error !== null ) {
						trigger_error( 'Element value left out: '. $error, E_USER_WARNING );
						break;
					}

					$values[$key] = $value;
					break;
				}
			}

			return $values;
		}

		/**
		 *	Whether an element uri lacks the slash it begins with. The type of 'type/slug' would read as 'type', with
		 *	no slash: the hooks asked for it are those of another name ('/nino/elements/deletetype', not
		 *	'/nino/elements/delete/type'), so a veto is never asked, and the kernel's own type is not recognised. A
		 *	writer refuses such a uri before it locks or writes anything
		 *
		 *	@param		string		$uri					The element uri as the caller gave it
		 *
		 *	@return 	bool							true, with a notice, for a uri that does not begin with '/'
		 */
		static private function _noLeadingSlash( string $uri ): bool {

			if( str_starts_with( $uri, '/' ) === true )
				return false;

			trigger_error( 'Element uri \''. $uri. '\' has no leading slash (expected \'/type/slug\').' );

			return true;
		}

		/**
		 *	Whether a name cannot be given to a new element, or an element moved to it: none, '*' (the row of the type
		 *	file that every element inherits its defaults from, and the name of the bucket of the values that hold in
		 *	every language), '.' and '..', one that holds a '/' or a control character (NUL among them), U+0085, the
		 *	right-to-left override U+202E, or bytes that are no UTF-8. The name of a new element is made into a file
		 *	name for its pictures and shown in lists and logs, which these break. What is stored under another name
		 *	stays reachable (see _unaddressable()); a name that passes this is not thereby a good one for a new
		 *	element (see _validNewUri())
		 *
		 *	@param		string		$slug					The element's name within the type
		 *
		 *	@return 	bool
		 */
		static private function _cannotBeElement( string $slug ): bool {
			return $slug === '*' || $slug === '.' || $slug === '..' || str_contains( $slug, '/' ) === true || preg_match( '/^[^\x00-\x1f\x7f\x{85}\x{202e}]+$/u', $slug ) !== 1;
		}

		/**
		 *	Whether a name cannot be the name of an element that is stored already: none, and '*', which is the row
		 *	every element inherits its defaults from and the bucket of the values of every language. This is all a
		 *	writer of an existing element refuses: nobody builds a path from the name of an element that is in the
		 *	type file, and an element that a hand-written file or an earlier writer stored under any other name
		 *	('..', 'a/b', a name with a NUL) is read, shown, changed and deleted as it is. (A picture's file name is
		 *	made of the name by the workbench's upload, which has a rule of its own.)
		 *
		 *	@param		string		$slug					The element's name within the type
		 *
		 *	@return 	bool
		 */
		static private function _unaddressable( string $slug ): bool {
			return $slug === '' || $slug === '*';
		}

		/**
		 *	Whether the name of a picture's file may be made of an element's name, and whether a name is one that
		 *	save() and remove() take: the name is one segment of the uri, so no '/', and not what _unaddressable()
		 *	says. With $forPath the name is made into the path of a picture: it is then held to the rule of a new
		 *	element's name, which keeps a '..' or a control character out of a file name
		 *
		 *	@internal	Internal to the kernel and the workbench's Elements panel
		 *
		 *	@param		string		$slug					The element's name within the type
		 *	@param		bool			$forPath			true where a file name is made of it
		 *
		 *	@return 	bool							true where the name is refused
		 */
		static public function refusesName( string $slug, bool $forPath = false ): bool {
			return self::_unaddressable( $slug ) === true || str_contains( $slug, '/' ) === true || ( $forPath === true && self::_cannotBeElement( $slug ) === true );
		}

		/**
		 *	Whether the element uri of an older writer names no element: the rule of _cannotBeElement() where the
		 *	writer makes a new name ($new: an insert), the one of _unaddressable() otherwise, for the part after
		 *	the type ('/news//slug' is the name '/slug', '/news/slug/' the name 'slug/'). A writer refuses such a uri
		 *	before it locks or writes anything. A uri with no type separator is left to the writer, which has its own
		 *	notice, and so is an empty name where the caller allows one
		 *
		 *	@param		string		$uri					The element uri, with its leading slash
		 *	@param		bool			$new					The writer makes a name: the insert of an element
		 *	@param		bool			$allowEmpty		An insert into a numbered type names none: the number is allocated under the lock
		 *
		 *	@return 	bool							true, with a notice, for a uri that cannot name an element
		 */
		static private function _unnamedElement( string $uri, bool $new = false, bool $allowEmpty = false ): bool {

			$pos = strpos( substr( $uri, 1 ), '/' );

			if( $pos === false )
				return false;

			$slug = substr( $uri, $pos + 2 );

			if( $allowEmpty === true && $slug === '' )
				return false;

			if( ( $new === true ? self::_cannotBeElement( $slug ) : self::_unaddressable( $slug ) ) === false )
				return false;

			trigger_error( 'Element uri \''. self::_escaped( $uri ). '\' is no element name (expected \'/type/slug\').' );

			return true;
		}

		/**
		 *	Whether a type file that is there reads as a type: it parses and returns an array. A file that is not there
		 *	reads as one with nothing in it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$typeFile			The virtual path of the type file
		 *
		 *	@return 	bool
		 */
		static private function _readsAsType( array &$appData, string $typeFile ): bool {
			return self::_parses( $appData, $typeFile ) === true && is_array( \Nino\Filesystem::getFileContent( $appData, $typeFile, [] ) ) === true;
		}

		/**
		 *	Whether the type file of a type reads: a file with a syntax error throws a ParseError where it is included,
		 *	which no caller of a writer can be asked to expect. It is judged like a file that returns no array - the
		 *	reader answers false with a notice, a writer says the type does not exist - and the file is not touched. A
		 *	file that is not there reads, as far as this goes: the writers have their own answer to it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$typeFile			The virtual path of the type file
		 *
		 *	@return 	bool							false for a type file that does not parse
		 */
		static private function _parses( array &$appData, string $typeFile ): bool {

			try {
				\Nino\Filesystem::getFileContent( $appData, $typeFile, false );
			}
			catch( \ParseError ) {
				return false;
			}

			return true;
		}

		/**
		 *	A uri as a notice names it: the characters that would make the log line unreadable or mislead it are written out
		 *	- control characters and bytes that are no UTF-8 in octal, U+0085 and U+202E (which turns the text after it round) as
		 *	\u{85} and \u{202E}
		 *
		 *	@param		string		$uri
		 *
		 *	@return 	string
		 */
		static private function _escaped( string $uri ): string {

			if( preg_match( '//u', $uri ) !== 1 )
				return addcslashes( $uri, "\0..\37\177..\377" );

			return strtr( addcslashes( $uri, "\0..\37\177" ), [ "\u{85}" => '\\u{85}', "\u{202E}" => '\\u{202E}' ] );
		}

		/**
		 *	Whether the type of an element uri is none of the type files as the directory spells them. A disk that
		 *	does not tell upper from lower case opens 'news.php' for '/NEWS/slug', while the veto asked and the lock
		 *	taken are those of the spelling given: a writer refuses such a type before it locks anything. The
		 *	kernel's own type and a uri with no type separator are left to the writer, which has its own notice
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri					The element uri, with its leading slash
		 *
		 *	@return 	bool							true, with a notice, for a type that has no file of exactly this name
		 */
		static private function _unknownTypeSpelling( array &$appData, string $uri ): bool {

			$pos = strpos( substr( $uri, 1 ), '/' );

			if( $pos === false )
				return false;

			$typeUri = '/'. substr( $uri, 1, $pos );

			// The entries of the directory as it spells them, and no glob(): a project path that holds a '[' is a pattern to glob() and would
			// list nothing, which would refuse every write
			if( isset( self::PLACEHOLDERS[$typeUri] ) === true || in_array( substr( $typeUri, 1 ). '.php', @scandir( \Nino\Filesystem::path( $appData, '/elements' ) ) ?: [], true ) === true )
				return false;

			trigger_error( 'Element type \''. $typeUri. '\' does not exist.' );

			return true;
		}

		// Canonical virtual filename for a type URI. Type URIs intentionally
		// include a leading slash; trimming it here prevents alias cache/lock
		// keys such as /elements//articles.php for the same physical file.
		private static function _typeFile( string $typeUri ): string {
			return '/elements/'. trim( $typeUri, '/' ). '.php';
		}


		/**
		 *	The model of an element type: field => its definition ('type' among
		 *	FIELD_TYPES, and what else the type declares for it).
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$typeUri			The type, '/<type>'
		 *
		 *	@return 	array							[] for a type that is not there or declares none
		 */
		static public function getElementModel( array &$appData, string $typeUri ): array {
			$typeData = self::getElementFile( $appData, $typeUri );
			return ( $typeData === false || is_array( $typeData['model'] ?? null ) === false )
				? []
				: $typeData['model'];
		}

		// Get element type from element uri
		static public function getElementTypeFromUri( string $uri ): string {
			$pos = strpos( substr( $uri, 1 ), '/' );
			if( $pos === false ) {
				trigger_error( 'Element uri \''. $uri. '\' has no type separator (expected \'/type/slug\').' );
				return '';
			}
			return substr( $uri, 0, $pos + 1 );
		}

		// Get element part from element uri
		static public function getElementUriFromUri( string $uri ): string {
			$pos = strpos( substr( $uri, 1 ), '/' );
			if( $pos === false ) {
				trigger_error( 'Element uri \''. $uri. '\' has no type separator (expected \'/type/slug\').' );
				return '';
			}
			return substr( $uri, $pos + 2 );
		}

		// Sequential element uris - the type file's own AUTO_INCREMENT.
		//
		// A type whose entries have no natural name (an image in a gallery, a
		// price row) is better off numbered than made to invent a slug per
		// entry. Such a type carries one extra top-level key, next to its
		// 'title' - 'autoincrement' => <the next number to hand out> - and
		// inserting into it with an empty slug ('/gallery/', see
		// _writeElementData()) allocates that number instead.
		//
		// The counter is stored rather than derived from the existing entries,
		// which is what makes it behave like a database's: deleting the newest
		// entry does not hand its number to the next one. A uri is a public
		// address - it ends up in links, sitemaps and bookmarks - so silently
		// pointing an old one at a different element is worse than a gap in the
		// numbering. It is also read and written inside the same lock as the
		// element itself, so two simultaneous inserts cannot be given the same
		// number.
		//
		// Presence of an int is the switch. Anything else (absent, false, a
		// string) means this type names its elements itself.
		public const int AUTOINCREMENT_PAD = 5;

		// Whether this type numbers its elements, and the next number due
		static public function getAutoincrement( array &$appData, string $typeUri ): ?int {
			$typeData = self::getElementFile( $appData, $typeUri );
			return ( $typeData === false ) ? null : self::readAutoincrement( $typeData );
		}

		// The same, off an already-read type file - the form of it that can be
		// called from inside a mutate() callback without a second read
		static public function readAutoincrement( array $typeData ): ?int {
			return is_int( $typeData['autoincrement'] ?? null ) ? $typeData['autoincrement'] : null;
		}

		// The first number that cannot collide with an element this type
		// already has. Used when switching the counter on, and again on every
		// allocation as a floor under the stored value - a hand-written or
		// imported '/gallery/00042' would otherwise be overwritten by the
		// counter catching up to it.
		static public function autoincrementSeed( array $typeData ): int {

			$highest = 0;

			foreach( $typeData as $bucketName => $bucketData ) {

				if( $bucketName === 'model' || is_array( $bucketData ) === false )
					continue;

				// Numeric-string keys stay strings in php only while they are
				// not canonical decimals ('00042' does, '42' becomes int 42),
				// so both spellings have to be read the same way here
				foreach( array_keys( $bucketData ) as $elementUri )
					if( ctype_digit( (string) $elementUri ) === true )
						$highest = max( $highest, (int) $elementUri );
			}

			return $highest + 1;
		}

		// One allocated number as the slug it is stored under. Zero-padded so
		// the entries of a numbered type sort in the order they were made,
		// wherever they are compared as the strings they are - element uris are
		// array keys in the type file and text in a list. Past the padding
		// width a number simply gets longer.
		static public function autoincrementUri( int $number ): string {
			return str_pad( (string) $number, self::AUTOINCREMENT_PAD, '0', STR_PAD_LEFT );
		}

		/**
		 *	Whether an element reference holds a list rather than a single uri.
		 *
		 *	Presence of an int under 'multiple' is the switch, the same shape a
		 *	numbered type's 'autoincrement' uses: 0 means "as many as you like",
		 *	a positive number caps the list. An absent key is the single
		 *	reference the field has always been, which is what makes every model
		 *	written before this keep its exact meaning - and what lets the
		 *	setting stay optional in a model.
		 *
		 *	@param		array 		$field				One model field definition
		 *
		 *	@return 	bool										True for a list-valued element field
		 */
		static public function isMultiElement( array $field ): bool {
			return ( $field['type'] ?? '' ) === 'element' && is_int( $field['multiple'] ?? null ) === true;
		}

		// Why a write would refuse a value for a field - the message it
		// triggers - or null when it takes it. The write's own check
		// (_writeElementData() below), offered to whoever validates ahead of a
		// write: the Translations import rejects one malformed field this way
		// rather than have the write reject the whole element's partial
		// update, and it used to keep a copy of these rules, which had
		// drifted - a loose compare where this one is strict, no (array) cast
		// of the lists, no list reference. The type, then the whitelist and
		// the blacklist strictly (php 8 no longer reads 'abc' == 0 as true, so
		// the classic bypass is gone, but a list is a list of values and '1'
		// is not 1), then an element reference: it stores the referenced
		// element's full uri ('/type/slug', what getElement() takes) and may
		// only point into the type its field declares - checked as a plain
		// string against the model, deliberately not against the referenced
		// file, which a write reads under a lock on this type's file alone,
		// and a reference whose target is deleted later stays readable either
		// way (the element form shows it as missing rather than dropping it).
		// An empty value is "no reference"; 'required' is what makes one
		// mandatory. A list reference holds exactly the uris a single one
		// holds, so each entry answers the same question; the same element
		// twice is one choice stored twice, which nothing reading the list
		// could tell apart and the up/down controls would move as two
		// identical rows; and the cap is checked here rather than left to the
		// form that drew the list, since an api caller is every bit as able
		// to post one entry too many. A whole number for a double is taken
		// as the write takes it. Not here: 'required' and a model default,
		// which concern the write and its bucket rather than the value
		public static function valueError( array $field, mixed $value, string $key = '', string $uri = '' ): ?string {

			$type = (string) ( $field['type'] ?? '' );

			if( $type === 'double' && is_int( $value ) === true )
				$value = (float) $value;

			if( gettype( $value ) !== self::_expectedGettype( $field ) )
				return 'Wrong var type \''. $key. '\' in \''. $uri. '\'. \''. $type. '\' required, \''. gettype( $value ). '\' given.';

			if( isset( $field['whitelist'] ) === true && in_array( $value, (array) $field['whitelist'], true ) === false )
				return 'Element value \''. $key. '\' is not whitelisted.';

			if( isset( $field['blacklist'] ) === true && in_array( $value, (array) $field['blacklist'], true ) === true )
				return 'Element value \''. $key. '\' is blacklisted.';

			if( $type !== 'element' )
				return null;

			$referencePrefix = '/'. trim( (string) ( $field['elementType'] ?? '' ), '/' ). '/';

			if( self::isMultiElement( $field ) === false )
				return ( $value !== '' && str_starts_with( $value, $referencePrefix ) === false )
					? 'Element reference \''. $key. '\' in \''. $uri. '\' must point into \''. ( $field['elementType'] ?? '' ). '\', got \''. $value. '\'.'
					: null;

			$seen = [];
			foreach( $value as $reference ) {
				if( is_string( $reference ) === false || $reference === '' || str_starts_with( $reference, $referencePrefix ) === false )
					return 'Element reference \''. $key. '\' in \''. $uri. '\' must point into \''. ( $field['elementType'] ?? '' ). '\', got \''. ( is_string( $reference ) === true ? $reference : gettype( $reference ) ). '\'.';
				if( isset( $seen[$reference] ) === true )
					return 'Element reference \''. $key. '\' in \''. $uri. '\' lists \''. $reference. '\' twice.';
				$seen[$reference] = true;
			}

			$limit = (int) $field['multiple'];
			if( $limit > 0 && count( $value ) > $limit )
				return 'Element reference \''. $key. '\' in \''. $uri. '\' holds '. count( $value ). ' entries, at most '. $limit. ' allowed.';

			return null;
		}

		// The PHP gettype() a model field's declared type is expected to hold
		// as - 'date'/'datetime' values are plain ISO strings (php has no
		// native date type), an 'image' field stores its uploaded file's
		// generated filename and an 'element' field the referenced element's
		// full uri, both also strings; everything else matches its type name
		// directly. A *multi* element field is the one case the type name alone
		// cannot answer: it holds the same uris as a php list, so the whole
		// field rather than its type decides
		static private function _expectedGettype( array $field ): string {

			if( self::isMultiElement( $field ) === true )
				return 'array';

			$type = (string) ( $field['type'] ?? '' );

			return in_array( $type, [ 'date', 'datetime', 'image', 'element' ], true ) ? 'string' : $type;
		}

		/**
		 *	Whether an element is there, by the one rule updateElement() asks before the lock and the write asks
		 *	under it: getElement() answers it for the language - its bucket or the global one '*' holds an entry, '*' as
		 *	the language asks every bucket - or the global bucket or the bucket of a language of the site has a key of
		 *	its name, a null entry included. A bucket of a language the site does not serve counts only for that language
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		mixed			$typeData			The type file as it was read, false for none
		 *	@param		string		$elementUri		The element's name in the file
		 *	@param		string		$locale				The language the write is for
		 *
		 *	@return 	bool
		 */
		static private function _exists( array &$appData, mixed $typeData, string $elementUri, string $locale ): bool {

			if( is_array( $typeData ) === false )
				return false;

			$locale = self::_locale( $appData, $locale );

			if( $locale === '*' ) {
				foreach( $typeData as $bucket => $entries )
					if( $bucket !== 'model' && is_array( $entries ) === true && isset( $entries[$elementUri] ) === true )
						return true;
			}
			elseif( isset( $typeData[$locale][$elementUri] ) === true || isset( $typeData['*'][$elementUri] ) === true )
				return true;

			foreach( array_merge( [ '*' ], \Nino\Locales::getAvailableLocales( $appData ) ) as $bucket )
				if( is_array( $typeData[$bucket] ?? null ) === true && array_key_exists( $elementUri, $typeData[$bucket] ) === true )
					return true;

			return false;
		}

		/**
		 *	An element as read() shows it, taken from a type file in hand: the global fields from the last language
		 *	of the site that holds the element, the fields of a language for each language that holds it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$typeData			The type file as it was read
		 *	@param		string		$uri					The element, '/<type>/<slug>'
		 *
		 *	@return 	array							[ 'global' => field => value, 'locales' => locale => field => value ]
		 */
		static private function _view( array &$appData, array $typeData, string $uri ): array {

			$elementUri	= self::getElementUriFromUri( $uri );
			$model			= is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [];
			$global			= [];
			$locales		= [];

			foreach( self::_holders( $appData, $typeData, $elementUri ) as $locale ) {

				$element = self::_combine( $typeData, $locale, $elementUri, $uri );

				$locales[$locale] = [];

				foreach( $model as $key => $field )
					if( ( $field['locale'] ?? false ) === true )
						$locales[$locale][$key] = self::_shown( $field, $element[$key] ?? null );
					else
						$global[$key] = self::_shown( $field, $element[$key] ?? null );
			}

			return [ 'global' => $global, 'locales' => $locales ];
		}

		/**
		 *	Whether an element holds other values than the ones a caller read: another set of languages, or a
		 *	field of the model that differs by _stampValue(). A field the caller has no entry for reads null
		 *
		 *	@param		array			$typeData			The type file as the lock found it
		 *	@param		array			$view					The element as the file holds it (_view())
		 *	@param		array			$was					What the caller read: 'global' and 'locales' as read() answers them
		 *
		 *	@return 	bool
		 */
		static private function _viewChanged( array $typeData, array $view, array $was ): bool {

			$held		= array_map( 'strval', array_keys( $view['locales'] ) );
			$read		= array_map( 'strval', array_keys( $was['locales'] ) );

			sort( $held, SORT_STRING );
			sort( $read, SORT_STRING );

			if( $held !== $read )
				return true;

			$model = is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [];

			foreach( $model as $key => $field ) {

				if( is_array( $field ) === false )
					continue;

				if( ( $field['locale'] ?? false ) !== true ) {

					if( self::_stampValue( $field, $was['global'][$key] ?? null ) !== self::_stampValue( $field, $view['global'][$key] ?? null ) )
						return true;

					continue;
				}

				foreach( $view['locales'] as $locale => $values )
					if( self::_stampValue( $field, $was['locales'][$locale][$key] ?? null ) !== self::_stampValue( $field, $values[$key] ?? null ) )
						return true;
			}

			return false;
		}

		/**
		 *	Every name an image field of an element holds in any bucket of a type file
		 *
		 *	@param		array			$typeData			The type file as it was read
		 *	@param		string		$elementUri		The element's name in the file
		 *
		 *	@return 	array							Distinct, non-empty names
		 */
		static private function _pictures( array $typeData, string $elementUri ): array {

			$keys = [];

			foreach( is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [] as $key => $field )
				if( is_array( $field ) === true && ( $field['type'] ?? '' ) === 'image' )
					$keys[] = $key;

			$names = [];

			foreach( $typeData as $bucket => $entries ) {

				if( $bucket === 'model' || is_array( $entries ) === false || is_array( $entries[$elementUri] ?? null ) === false )
					continue;

				foreach( $keys as $key )
					if( is_string( $entries[$elementUri][$key] ?? null ) === true && $entries[$elementUri][$key] !== '' )
						$names[$entries[$elementUri][$key]] = true;
			}

			return array_map( 'strval', array_keys( $names ) );
		}

		/**
		 *	The languages of the site that hold an element in a type file in hand - the rule read() has for
		 *	"the element is there": its global bucket '*' or the bucket of the language. A bucket of a language
		 *	the site does not serve is no element
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$typeData			The type file as it was read
		 *	@param		string		$elementUri		The element's name in the file
		 *
		 *	@return 	array							The languages in the order read() walks them; empty for an element that is not there
		 */
		static private function _holders( array &$appData, array $typeData, string $elementUri ): array {

			$held = [];

			foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale )
				if( isset( $typeData[$locale][$elementUri] ) === true || isset( $typeData['*'][$elementUri] ) === true )
					$held[] = $locale;

			return $held;
		}

		/**
		 *	The fields of a stamp whose value in the type file is not the one the caller read. Both sides go
		 *	through _stampValue(); a field the model does not have is not compared - nothing of it is written. The
		 *	value of a field of a language is the one of the language that is written, a global one is the one
		 *	read() answers: the last language that holds the element wins, as it does there
		 *
		 *	@param		array			$typeData			The type file as the lock found it
		 *	@param		array			$held					The languages that hold the element (_holders())
		 *	@param		string		$locale				The language the save is for
		 *	@param		string		$uri					The element, '/<type>/<slug>'
		 *	@param		array 		$stamp				field => the value the caller read
		 *
		 *	@return 	array|null						field => the value the file holds, as read() shows it, in the order of the stamp; null where every field is as it was read
		 */
		static private function _stampChanged( array $typeData, array $held, string $locale, string $uri, array $stamp ): ?array {

			$elementUri = self::getElementUriFromUri( $uri );
			$model			= is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [];
			$ofLocale		= self::_combine( $typeData, $locale, $elementUri, $uri );
			// An element whose entry is null (or that only a language the site does not serve holds) has no language to read a global field in
			$ofGlobal		= $held === [] ? $ofLocale : self::_combine( $typeData, (string) end( $held ), $elementUri, $uri );
			$changed		= [];

			foreach( $stamp as $key => $was ) {

				$key = (string) $key;

				if( is_array( $model[$key] ?? null ) === false )
					continue;

				$inFile = self::_shown( $model[$key], ( ( $model[$key]['locale'] ?? false ) === true ? $ofLocale : $ofGlobal )[$key] ?? null );

				if( self::_stampValue( $model[$key], $was ) !== self::_stampValue( $model[$key], $inFile ) )
					$changed[$key] = $inFile;
			}

			return $changed === [] ? null : $changed;
		}

		/**
		 *	One value of a field in the form two values of it are compared in: what a field holds as read() shows
		 *	it and what a caller read are equal where this answers the same. Each rule is what was measured of a
		 *	value that nobody changed, as the workbench's form gets it back - a get answered as json, held by a
		 *	browser, posted back as json - and as the save's own answer gives it:
		 *
		 *	  boolean				the hand-written 1 of a file reads true (_shown()) and comes back from the save's answer as 1
		 *	  integer, double	a double stored whole (5.0) comes back from json as 5; a number written by hand as text ('7') is read as it is;
		 *										a whole number of 2^53 or more is a float in a browser, so both sides are compared as one
		 *	  array, list			an empty list is stored as nothing; the keys of an object that are whole numbers come back ascending and
		 *										before the others, so the keys are sorted as text on both sides; a text that is no UTF-8 is answered
		 *										with the replacement character, so both sides are compared in that form
		 *	  any other				a value that is not there reads null where the form holds '' - and html is compared as it is stored, since the save sanitises it and answers the sanitised form
		 *
		 *	A number that is not one (written by hand as text) is compared as the text it is, and a value of an
		 *	other shape than its field has as its json
		 *
		 *	@param		array 		$field				The field's definition in the model
		 *	@param		mixed			$value				The value, as read() shows it or as the caller read it
		 *
		 *	@return 	mixed							Something to compare with ===
		 */
		static private function _stampValue( array $field, mixed $value ): mixed {

			$type = (string) ( $field['type'] ?? '' );

			if( $type === 'boolean' )
				return self::_shown( $field, $value ) === true;

			if( ( $type === 'integer' || $type === 'double' ) && ( is_int( $value ) === true || is_float( $value ) === true || ( is_string( $value ) === true && is_numeric( $value ) === true ) ) ) {

				$number = $value + 0;

				// 5 and 5.0 are one number; a whole one below 2^53 is an integer, so that comparing keeps every digit of it,
				// and from 2^53 on a browser has only a float, which is what both sides are
				if( abs( $number ) >= 9007199254740992.0 )
					return (float) $number;

				return is_float( $number ) === true && floor( $number ) === $number ? (int) $number : $number;
			}

			if( $value === null )
				return ( $type === 'array' || self::isMultiElement( $field ) === true ) ? '[]' : '';

			if( is_string( $value ) === true && ( $type !== 'array' && self::isMultiElement( $field ) === false ) ) {

				// Invalid bytes are what the answer of the panel replaces: the same replacement on both sides
				return mb_check_encoding( $value, 'UTF-8' ) === true ? $value : (string) json_decode( (string) json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE ) );
			}

			if( is_array( $value ) === true )
				$value = self::_sorted( $value );

			$json = json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE );

			return $json === false ? serialize( $value ) : $json;
		}

		/**
		 *	An array with the keys of it and of every array in it in one order, as text: a browser puts the keys of an
		 *	object that are whole numbers first and ascending, so what comes back is not the order that went out
		 *
		 *	@param		array 		$value
		 *
		 *	@return 	array
		 */
		static private function _sorted( array $value ): array {

			foreach( $value as $key => $item )
				if( is_array( $item ) === true )
					$value[$key] = self::_sorted( $item );
				// A whole number of 2^53 or more is a float in a browser, in an array as it is in a field of its own
				elseif( is_int( $item ) === true && abs( $item ) >= 9007199254740992 )
					$value[$key] = (float) $item;

			ksort( $value, SORT_STRING );

			return $value;
		}

		/**
		 *	The names a write took out of the image fields of an element: each image field that held a name
		 *	before the write and holds another one, or none, after it
		 *
		 *	@param		array			$before				The type file as the lock found it
		 *	@param		array			$after				The type file as the write leaves it
		 *	@param		string		$locale				The language the write is for
		 *	@param		string		$oldElementUri	The element's name in the file before the write
		 *	@param		string		$newElementUri	The element's name in the file after the write
		 *
		 *	@return 	array							image field => the name it held
		 */
		static private function _released( array $before, array $after, string $locale, string $oldElementUri, string $newElementUri ): array {

			$released = [];

			foreach( is_array( $after['model'] ?? null ) === true ? $after['model'] : [] as $key => $field ) {

				if( is_array( $field ) === false || ( $field['type'] ?? '' ) !== 'image' )
					continue;

				$bucket	= ( $field['locale'] ?? false ) === true ? $locale : '*';
				$old		= $before[$bucket][$oldElementUri][$key] ?? '';

				if( is_string( $old ) === true && $old !== '' && ( $after[$bucket][$newElementUri][$key] ?? '' ) !== $old )
					$released[(string) $key] = $old;
			}

			return $released;
		}

		// Write element data into file content
		static private function _writeElementData( array &$appData, string $uri, array $data, string $locale, bool $update = false, ?array $checks = null, ?array &$found = null ): mixed {

			// Verify locale
			$locale = self::_locale( $appData, $locale );

			// Flush, reload and lock element file
			$typeUri			= self::getElementTypeFromUri( $uri );

			if( isset( self::PLACEHOLDERS[$typeUri] ) === true ) {

				trigger_error( 'Element type \''. $typeUri. '\' is the kernel\'s and is never written.' );

				return false;
			}

			// A type file that does not parse is a type that does not exist, as one that returns no array is
			if( self::_parses( $appData, self::_typeFile( $typeUri ) ) === false ) {

				trigger_error( 'Element type \''. $typeUri. '\' does not exist.' );

				return false;
			}

			// See deleteElement()'s identical pre-lock: distinguishes "could
			// not lock" from "type file missing" below, rather than folding
			// both into the same 'notfound' outcome and message
			$typeFile = self::_typeFile( $typeUri );
			if( \Nino\Filesystem::lockFile( $appData, $typeFile ) === false )
				return ! trigger_error( 'Element type \''. $typeUri. '\' could not be locked for writing.' );

			// $outcome stays 'notfound' unless the callback below actually
			// runs and says otherwise - the lock is already confirmed above,
			// so reaching here with 'notfound' means the type file itself is
			// missing (the callback sees a non-array $state and aborts)
			$outcome 		= 'notfound';
			$resultData	= null;

			// The uri actually written, which for a numbered type is only known
			// once the mutation below has allocated it - so a failure message
			// names the element rather than the '/type/' it was asked for
			$writtenUri = $uri;

			$success = \Nino\Filesystem::mutate( $appData, $typeFile, function( mixed $typeData, array &$appData ) use ( $uri, $data, $locale, $typeUri, $update, $checks, &$found, &$outcome, &$resultData, &$writtenUri ): mixed {

				if( is_array( $typeData ) === false )
					return null;

				// The file as the lock found it: the callback of the write is
				// told what the element held before
				$stored = $typeData;

				// An update is of an element the locked file holds: the look before the lock
				// went to the cache of the request, which a request that deleted or moved
				// the element meanwhile has not changed here, and a write without this
				// would make a partial element of what is left. Then the stamp and the
				// image rule, on the file as locked and before any callback has run
				if( $update === true ) {

					if( self::_exists( $appData, $typeData, self::getElementUriFromUri( $uri ), $locale ) === false ) {
						trigger_error( 'Element \''. $uri. '\' does not exist.' );
						$outcome = 'error';
						// What this request read of the element is what the lock found gone
						unset( $appData['./nino/elements/cache'] );
						return null;
					}

					if( ( $checks['was'] ?? null ) !== null ) {

						$changed = self::_stampChanged( $typeData, self::_holders( $appData, $typeData, self::getElementUriFromUri( $uri ) ), $locale, $uri, $checks['was'] );

						if( $changed !== null ) {
							$found['changed'] = $changed;
							$outcome = 'changed';
							// A read of this request after the refusal shows what the lock found
							unset( $appData['./nino/elements/cache'] );
							return null;
						}
					}

					// An image field holds the name the caller posted or none: the look before the lock
					// went to the cache of the request, and an upload or a removal made meanwhile by
					// another request is in the file and not in the cache. A name that is the one the file
					// holds is no new name; any other is a name nobody uploaded or a file that is gone
					if( ( $checks['images'] ?? [] ) !== [] ) {

						$wrong = self::_stampChanged( $typeData, self::_holders( $appData, $typeData, self::getElementUriFromUri( $uri ) ), $locale, $uri, $checks['images'] );

						if( $wrong !== null ) {
							$found['image'] = (string) array_key_first( $wrong );
							$outcome = 'image';
							unset( $appData['./nino/elements/cache'] );
							return null;
						}
					}
				}

				// A numbered type assigns the uri itself: insert into '/gallery/'
				// - the type with an empty slug - and the next number is
				// allocated here, inside the lock this mutation already holds,
				// so two simultaneous inserts cannot be handed the same one.
				// Everything below then runs on the allocated uri, including the
				// field callbacks, which therefore see the same '.uri' they
				// would for a named element.
				$autoincrement = self::readAutoincrement( $typeData );

				$allocated = false;
				if( $update === false && $autoincrement !== null && self::getElementUriFromUri( $uri ) === '' ) {
					$number 										= max( $autoincrement, self::autoincrementSeed( $typeData ) );
					$uri 												= $typeUri. '/'. self::autoincrementUri( $number );
					$writtenUri 								= $uri;
					$allocated 									= true;
					$typeData['autoincrement'] 	= $number + 1;
				}

				// Run callbacks
				$data['.uri'] 		= $uri;
				$data['.locale']	= $locale;

				foreach( $typeData['model'] AS $key => $field )
					if( isset( $field['callbacks'] ) === true && isset( $data[$key] ) )
						foreach( $field['callbacks'] AS $callbackUri )
							if( self::_callbacks( $appData, $callbackUri, $data ) === false ) {
								trigger_error( 'Callback \''. $callbackUri. '\' returns an error.' );
								$outcome = 'error';
								return null;
							}

				// Check new element data - a field callback receives it by
				// reference and may change or remove these values.
				if( is_string( $data['.uri'] ?? null ) === false || is_string( $data['.locale'] ?? null ) === false ) {
					$outcome = 'veto';
					return null;
				}

				$newTypeUri = self::getElementTypeFromUri( $data['.uri'] );
				$newElementUri = self::getElementUriFromUri( $data['.uri'] );
				if(
					$newTypeUri !== $typeUri
					|| $newElementUri === ''
					|| ( $data['.uri'] !== $uri && self::_cannotBeElement( $newElementUri ) === true )
					|| ( $data['.locale'] !== '*' && self::_known( $appData, $data['.locale'] ) === false )
				) {
					trigger_error( 'Callback returned an invalid element URI or locale for \''. $uri. '\'.' );
					$outcome = 'error';
					return null;
				}

				// Keep the set of fields this update is actually meant to write.
				// updateElement() also serves deliberately-partial updates (the
				// Elements panel's image upload and image removal write one field,
				// the Language panel's Translations tab one language's text
				// fields). The previous wildcard
				// merge filled every omitted key from whichever locale happened to
				// occur first in the type file, then wrote all of those values into
				// the requested locale below - uploading an English image could
				// therefore copy German title/description values into English.
				//
				// $writeKeys is taken before the merge, and the loop below skips
				// every key that is not in it, so an update still writes and
				// validates only what the caller (or a field callback) supplied.
				// An insert has no merge and still validates every required model
				// field.
				//
				// What the merge is for is the one reader of $data that wants the
				// element whole rather than the changed keys: the uri-change
				// notification further down, which is handed a copy of $data. It
				// is not what comes back to the caller - that is a fresh
				// getElement() after the mutation. And getElement() here reads the
				// element cache, which this mutation only drops at its end, so the
				// filled-in values are the ones from before the lock was taken:
				// good enough to tell a listener which element moved, not a source
				// to write from.
				$writeKeys = array_fill_keys( array_keys( $data ), true );
				if( $update === true ) {
					$existing = \Nino\Elements::getElement( $appData, $uri, $locale, [] );
					if( is_array( $existing ) === true )
						$data = $data + $existing;
				}

				// Render/write new element. When a field callback changes the URI,
				// first copy every stored locale/global field to the destination;
				// the partial update below then overwrites only the supplied keys.
				// Without that copy, omitted title/description/image fields vanished
				// when the old URI was removed at the end of the mutation.
				$elementUri 		= $newElementUri;
				$oldElementUri = self::getElementUriFromUri( $uri );
				$renameBuckets = [];

				// An insert asks whether the element is there. insertElement()
				// asks too, but before the lock this mutation holds - so two
				// requests inserting the same uri both passed that look and the
				// second one merged its fields into the first one's element. A
				// uri the autoincrement branch above has just allocated is new
				// by construction and skips this. Same look the rename below
				// makes, for the same reason
				if( $update === false && $allocated === false ) {
					foreach( $typeData as $bucketName => $bucketData ) {

						if( $bucketName === 'model' || is_array( $bucketData ) === false )
							continue;

						if( array_key_exists( $elementUri, $bucketData ) === true ) {
							trigger_error( 'Element \''. $data['.uri']. '\' already exists.' );
							$outcome = 'error';
							return null;
						}
					}
				}

				if( $uri !== $data['.uri'] ) {
					foreach( $typeData as $bucketName => $bucketData ) {
						if( $bucketName === 'model' || is_array( $bucketData ) === false )
							continue;

						if( array_key_exists( $elementUri, $bucketData ) === true ) {
							trigger_error( 'Element \''. $data['.uri']. '\' already exists.' );
							$outcome = 'error';
							return null;
						}

						if( array_key_exists( $oldElementUri, $bucketData ) === true )
							$renameBuckets[] = $bucketName;
					}

					foreach( $renameBuckets as $bucketName )
						$typeData[$bucketName][$elementUri] = $typeData[$bucketName][$oldElementUri];
				}

				foreach( $typeData['model'] AS $key => $field ) {

					if( $update === true && isset( $writeKeys[$key] ) === false )
						continue;

					// Required - a plain empty() would also reject a legitimate 0/false
					// value on a boolean/integer/double field, so presence alone is
					// enough for those; string/array still need an actual non-empty
					// value. An image is exempt: the element form uploads its file
					// separately, only once the element exists and has a uri to
					// attach the upload to, so a required image would reject the
					// very insert that has to happen first - making the element
					// impossible to create at all. The Element Types tab never writes the flag onto
					// an image field (see the Element Types tab's own cleanModel(),
					// _admin/Nino/Modules/Elements/Types/Types.php); this
					// keeps a hand-edited model that does out of that dead end. A
					// caller that does pass an image filename is unaffected either way
					if( isset( $field['required'] ) === true && $field['required'] === true && $field['type'] !== 'image' ) {
						$isEmpty = match( true ) {
							isset( $data[$key] ) === false 																								=> true,
							in_array( $field['type'], [ 'boolean', 'integer', 'double' ], true ) === true => false,
							is_array( $data[$key] ) === true 																							=> count( $data[$key] ) === 0,
							default 																																				=> $data[$key] === '',
						};
						if( $isEmpty === true ) {
							trigger_error( 'Missing required element key \''. $key. '\' in \''. $uri. '\'.' );
							$outcome = 'error';
							return null;
						}
					}

					// Check key. A whole-number 'double' round-trips through JSON as
					// an integer; coerce it before the default comparison as well, so
					// posting 5 can genuinely reset an inherited default of 5.0.
					//
					// A number field given null is a number field left empty: the
					// value it held is taken away, so the field reads as one that
					// was never set (and sorts last), where 0 would be a position
					// of its own. Any other field given null is not written.
					$cleared = array_key_exists( $key, $data ) === true && $data[$key] === null
						&& in_array( $field['type'], [ 'integer', 'double' ], true ) === true;

					if( isset( $data[$key] ) === false && $cleared === false )
						continue;

					if( $field['type'] === 'double' && gettype( $data[$key] ) === 'integer' )
						$data[$key] = (float) $data[$key];

					$targetArray = ( isset( $typeData['model'][$key]['locale'] ) === true && $typeData['model'][$key]['locale'] === true ) ? $data['.locale'] : '*';

					// A model default is inherited from ['*']['*']; writing the same
					// value is unnecessary. On update, however, an older explicit
					// override must be removed or the reset appears to save but the
					// stale value wins again on the next read. An emptied number
					// field is removed the same way.
					if( $cleared === true || ( isset( $field['default'] ) === true && isset( $data[$key] ) === true && $field['default'] === $data[$key] ) ) {
						unset( $typeData[$targetArray][$elementUri][$key] );
						if( $targetArray !== '*' && ( $typeData[$targetArray][$elementUri] ?? null ) === [] ) {
							unset( $typeData[$targetArray][$elementUri] );
							if( ( $typeData[$targetArray] ?? null ) === [] )
								unset( $typeData[$targetArray] );
						}
						continue;
					}

					// The type, the lists and a reference's rules - one check, see
					// valueError(), which the Translations import asks ahead of
					// its writes
					$valueError = self::valueError( $field, $data[$key], $key, $uri );
					if( $valueError !== null ) {
						trigger_error( $valueError );
						$outcome = 'error';
						return null;
					}

					// A list reference is stored as a list, never as the gapped or
					// string-keyed array a partial removal client-side or a json
					// object can arrive as - a template iterating it would
					// otherwise see the keys rather than the order
					if( $field['type'] === 'element' && self::isMultiElement( $field ) === true )
						$data[$key] = array_values( $data[$key] );

					// Set value
					$typeData[$targetArray][$elementUri] = $typeData[$targetArray][$elementUri] ?? [];
					$typeData[$targetArray][$elementUri][$key] = $data[$key];
				}

				$typeData['*'][$elementUri] = $typeData['*'][$elementUri] ?? [];

				// Check uri change
				if( $uri !== $data['.uri'] ) {

					// Notification callbacks may inspect/replace their argument, but
					// cannot change the URI after its data has already been moved.
					$uriChangeData = $data;
					self::_callbacks( $appData, '/nino/elements'. $typeUri. '/update/uri', $uriChangeData );

					foreach( $renameBuckets as $bucketName )
						unset( $typeData[$bucketName][$oldElementUri] );
				}

				unset( $appData['./nino/elements/cache'] );

				// Run callback - lets a module react to (or veto, by returning
				// false) a save, same veto-capable shape as deleteElement()'s
				// own '/nino/elements/delete<typeUri>' callback above
				//
				// The write itself is told to the callback beside the type file
				// (see writing()), and a veto may name the fields it refuses
				// (see refuse())
				$callbackName = '/nino/elements'. $typeUri. ( $update === true ? '/update' : '/insert' );

				// Nobody listens: there is nothing to tell and nothing to refuse
				if( isset( $appData['./nino/callbacks'][$callbackName] ) === true ) {

					$oldFrom	= $update === true && ( isset( $stored[ $data['.locale'] ][$oldElementUri] ) === true || isset( $stored['*'][$oldElementUri] ) === true )
						? [ $stored, $oldElementUri, $uri ]
						: null;
					$last			= [];

					$appData['./nino/elements/writes'][] = [
						'write'			=> [
							'operation'		=> $update === true ? 'update' : 'insert',
							'type'				=> $typeUri,
							'uri'					=> $data['.uri'],
							'previousUri'	=> $uri !== $data['.uri'] ? $uri : null,
							'locale'			=> $data['.locale'],
							'fields'			=> array_values( array_filter( array_keys( $writeKeys ), fn( $key ): bool => isset( $typeData['model'][$key] ) === true ) ),
						],
						'old'				=> static fn(): ?array => $oldFrom === null ? null : self::_combine( $oldFrom[0], $data['.locale'], $oldFrom[1], $oldFrom[2] ),
						// The type file as the callbacks have it now; a callback that answers
						// something that is no type file leaves the last one that was
						'new'				=> static function() use ( &$typeData, &$last, $data, $elementUri ): array {
							$last = self::_current( $typeData, $last, $data['.locale'], $elementUri, $data['.uri'] );
							return $last;
						},
						'refusals'	=> [],
					];

					$vetoed = false;

					// Whatever a callback does - throw included - its write is over with it
					try {
						$vetoed = self::_callbacks( $appData, $callbackName, $typeData ) === false;
					} finally {
						$frame = array_pop( $appData['./nino/elements/writes'] );

						if( $appData['./nino/elements/writes'] === [] ) {
							unset( $appData['./nino/elements/writes'] );

							// What the caller's own write refused stays for it to ask; a write
							// a callback made leaves nothing behind
							if( $vetoed === true )
								$appData['./nino/elements/refused'] = $frame['refusals'];
							else
								unset( $appData['./nino/elements/refused'] );
						}
					}

					if( $vetoed === true ) {
						$outcome = 'veto';
						return null;
					}
				}

				$outcome 		= 'success';
				$resultData	= [ '.uri' => $data['.uri'], '.locale' => $data['.locale'] ];

				// What the write took out of an image field, for the caller that deletes the file. Compared with
				// the end state, so that a value a callback set counts as well as one the caller posted
				if( ( $checks['release'] ?? false ) === true )
					$found['released'] = self::_released( $stored, $typeData, $data['.locale'], $oldElementUri, $elementUri );

				return $typeData;
			}, false );

			if( $outcome === 'notfound' )
				return ! trigger_error( 'Element type \''. $typeUri. '\' does not exist.' );

			if( $outcome === 'error' || $outcome === 'changed' || $outcome === 'image' )
				return false;

			if( $outcome === 'veto' )
				return null;

			// Same reasoning as deleteElement(): $outcome === 'success' only
			// means the callback agreed to the write, not that mutate() was
			// able to persist it
			if( $success === false )
				return ! trigger_error( 'Element \''. $writtenUri. '\' could not be written.' );

			// A callback that ran under the lock may have read the element, which filled the cache with what the
			// file held before this write: measured with an update callback that calls getElement()
			unset( $appData['./nino/elements/cache'] );

			// Unlike the existing type-specific hook inside the mutation, this is
			// fired only after putFileContent() succeeded. It cannot veto a commit;
			// it is the safe point for optional modules to refresh derived files.
			$change = [
				'operation'		=> $update === true ? 'update' : 'insert',
				'type'				=> $typeUri,
				'uri'					=> $resultData['.uri'],
				'previousUri'	=> $uri !== $resultData['.uri'] ? $uri : null,
				'locale'			=> $resultData['.locale'],
			];
			self::_callbacks( $appData, '/nino/elements/committed', $change );

			return \Nino\Elements::getElement( $appData, $resultData['.uri'], $resultData['.locale'] );
		}

		/**
		 *	The language an element is read, queried, written or deleted in: '*',
		 *	a language the site has or one that has a text file (_known()), and the
		 *	current language for anything else - a name that is none is never a
		 *	bucket of a type file
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				As the caller gave it
		 *
		 *	@return 	string
		 */
		static private function _locale( array &$appData, string $locale ): string {

			if( $locale === '*' || ( $locale !== '' && self::_known( $appData, $locale ) === true ) )
				return $locale;

			return \Nino\Locales::getCurrentLocale( $appData );
		}

		/**
		 *	Whether a language is one an element has a version in: one of the
		 *	site's or one that has a text file, which the Language panel's
		 *	Translations import writes into before the language is switched on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale
		 *
		 *	@return 	bool
		 */
		static private function _known( array &$appData, string $locale ): bool {

			return \Nino\Locales::verifyLocale( $appData, $locale ) === true || in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === true;
		}

		/**
		 *	One element as one language's bucket of the type file holds it - the
		 *	language of the type file, whether the site has it or not, which is the
		 *	difference to getElement()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri
		 *	@param		string		$locale				A bucket of the type file
		 *
		 *	@return 	array|false						The element of getElement(); false where the type file has nothing of it there or in '*'
		 */
		static private function _version( array &$appData, string $uri, string $locale ): array|false {

			self::_cacheElement( $appData, $uri, $locale );

			return $appData['./nino/elements/cache']['elements'][$uri][$locale] ?? false;
		}

		/**
		 *	The versions of an element in the languages getElementWithFallback()
		 *	takes from, in the order it takes: the native one, the languages of the
		 *	site, the other buckets of the type file. The language asked for and a
		 *	language the element has nothing in are not among them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri
		 *	@param		string		$locale				The language asked for
		 *
		 *	@return 	array								locale => the element as getElement() answers it
		 */
		static private function _otherVersions( array &$appData, string $uri, string $locale ): array {

			$native		= \Nino\Locales::getNativeLocale( $appData );
			$chain		= array_merge( \Nino\Locales::verifyLocale( $appData, $native ) === true ? [ $native ] : [], \Nino\Locales::getAvailableLocales( $appData ) );
			$typeData	= self::getElementFile( $appData, self::getElementTypeFromUri( $uri ) );

			foreach( $typeData === false ? [] : array_keys( $typeData ) as $bucket )
				if( is_string( $bucket ) === true && preg_match( \Nino\Locales::PATTERN, $bucket ) === 1 && is_array( $typeData[$bucket] ) === true )
					$chain[] = $bucket;

			$versions = [];

			foreach( array_diff( array_unique( $chain ), [ $locale ] ) as $other ) {

				$version = self::_version( $appData, $uri, $other );

				if( $version !== false )
					$versions[$other] = $version;
			}

			return $versions;
		}

		/**
		 *	Whether a field value has nothing to say: there is none, or it is an
		 *	empty list, an empty text or one of whitespace. A number and a flag are
		 *	values of something, 0 and false included
		 *
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		static private function _blank( mixed $value ): bool {

			return $value === null || $value === [] || ( is_string( $value ) === true && trim( $value ) === '' );
		}

		/**
		 *	An element as the type file holds it in one language: the fields of
		 *	that language's bucket, then the global ones, then the defaults of
		 *	the type, with '.locale' and '.uri' beside them - what getElement()
		 *	answers, read from a type file in hand
		 *
		 *	@param		array			$typeData			The type file
		 *	@param		string		$locale				The language bucket
		 *	@param		string		$elementUri		The element's name in the file
		 *	@param		string		$uri					The element, '/<type>/<slug>'
		 *
		 *	@return 	array
		 */
		static private function _combine( array $typeData, string $locale, string $elementUri, string $uri ): array {

			$defaults 				= [ '.locale' => $locale, '.uri' => $uri ];
			$localeDefaults		= $typeData[$locale]['*'] ?? [];
			$globalDefaults		= $typeData['*']['*'] ?? [];
			$localeData 			= $typeData[$locale][$elementUri] ?? [];
			$globalData				= $typeData['*'][$elementUri] ?? [];

			return $localeData + $globalData + $localeDefaults + $globalDefaults + $defaults;
		}

		// Load an element into app cache. Resolves '*' to the actual locale
		// it found data in (reference), so the caller can look up that same
		// cache slot afterwards.
		static private function _cacheElement( array &$appData, string $uri, string &$locale ): void {

			// Get uris
			$typeUri		= self::getElementTypeFromUri( $uri );
			$elementUri	= self::getElementUriFromUri( $uri );

			/*	A '*' read resolves to whichever locale actually holds this
				element, and that resolution is remembered beside it. The check
				below excluded '*' outright, so a '*' read could never hit the
				cache: every one of them went back to the type file (a stat per
				read, see getElementFile()), walked its locale buckets again and
				rebuilt the merged array - on a page that renders a collection,
				once per element per render. Dropped with the rest of this cache
				whenever anything is written (see deleteElement() and
				_writeElementData())	*/
			$wanted = $locale;

			if( $locale === '*' && isset( $appData['./nino/elements/cache']['resolved'][$uri] ) === true )
				$locale = (string) $appData['./nino/elements/cache']['resolved'][$uri];

			if( isset( $appData['./nino/elements/cache']['elements'][$uri][$locale] ) === true )
				return;

			// Get element type data from file
			$typeData = \Nino\Elements::getElementFile( $appData, $typeUri );
			if( $typeData === false )
				return;

			// Catch native/fallback locale: find the first locale that actually
			// has data for this element, else leave $locale at '*' (global-only).
			// is_array() because a type file's top level also holds plain values
			// that are not data buckets - its 'title', and its 'autoincrement'
			// counter if it numbers its elements
			if( $locale === '*' )
				foreach( $typeData AS $typeLocale => $typeElement )
					if( $typeLocale !== 'model' && $typeLocale !== '*' && is_array( $typeElement ) === true && isset( $typeElement[$elementUri] ) === true ) {
						$locale = (string) $typeLocale;
						break;
					}

			if( isset( $typeData[$locale][$elementUri] ) === false && isset( $typeData['*'][$elementUri] ) === false )
				return;

			// Create element
			// Combine data
			$appData['./nino/elements/cache']['elements'][$uri] = $appData['./nino/elements/cache']['elements'][$uri] ?? [];
			$appData['./nino/elements/cache']['elements'][$uri][$locale] = self::_combine( $typeData, $locale, $elementUri, $uri );

			// What a '*' read resolves to, for the next one - '*' itself where
			// the element is global-only, which is an answer like any other.
			// Only for a read that asked with '*': a read of a named locale
			// answers "this locale", not "the one a '*' read would find", and
			// storing that as the resolution made the next '*' read answer
			// with whichever locale happened to have been read last
			if( $wanted === '*' )
				$appData['./nino/elements/cache']['resolved'][$uri] = $locale;
		}

	}
}
