<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Modules\\Elements				see _nino/Nino/Modules/Modules.php for the
 *											package-level docblock
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino\Modules {

	/**
	 *	Nino								A compact filesystembased php framework
	 *	Modules							All optional modules
	 *	Elements						A html shortcode for including Elements
	 *
	 *	@package						Dape/Nino
	 *	@author							David Perchermeier <mail@dape.io>
	 *	@link								https://github.com/dapeio/nino
	 */


	class Elements {

		// The token of the context that tells a loop below a mark which field the mark asks for (a key with a blank in it is no
		// textfill to the reader of the notation, so that no text of a page reads it): see markContext() and drawMarked()
		public const string MARK = '[[loop mark]]';

		// How many rounds all the loops of the service draw in one request, and how many notes they may write to the log
		public const int ROUNDS = 20000;
		public const int NOTES = 20;

		// The state of the service in the app data: the depth of the loop that draws, the rounds it drew, the notes said, the
		// attributes of the type id by name, and the values of the field a mark asks for while a list of them is open
		private const string STATE = './nino/loop/';

		// A type of elements as a call writes it, a field, and what a sort and a value of a query may be made of
		private const string TYPE = '/^\/[a-z][a-z0-9_-]{0,63}$/D';
		private const string FIELD = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D';
		private const string SORT = '/^[A-Za-z0-9_., -]{0,200}$/D';
		private const int QUERY_LENGTH = 1000;

		// How long a value of the marked field may be, in characters
		private const int VALUE_LENGTH = 120;

		/**
		 *	Module initiating
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function init( array &$appData ): void {
			\Nino\Html::addShortcode( $appData, 'element', [ self::class, 'doShortcodeElement' ], true );
			\Nino\Html::addShortcode( $appData, 'elements', [ self::class, 'doShortcodeElements' ], true );
			\Nino\Html::addShortcode( $appData, 'elementvalues', [ self::class, 'doShortcodeElementValues' ], true );
		}


		/**
		 *	Replace element shortcode: the block drawn with [[.id]] as 0, [[.uri]] and
		 *	[[.slug]] of the element and [[<field>]] of each scalar key as the tokens
		 *	of its context (see _draw()). [[.lang]]
		 *	is the fill of [elements] and is not made here
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments
		 *
		 *	@return 	string							Rendered html
		 */
		public static function doShortcodeElement( array &$appData, array $args ): string {

			$uri			= $args[0] ?? '';
			$content	= $args['content'] ?? '';
			$locale 	= $args['locale'] ?? '';
			$callback	= $args['callback'] ?? '';

			$element	= \Nino\Elements::getElement( $appData, $uri, $locale );
			$model = \Nino\Elements::getElementModel( $appData, \Nino\Elements::getElementTypeFromUri( $uri ) );

			if( $element === null || $element === false )
				return '';

			if( $callback !== '' )
				\Nino\Callbacks::doCallbacks( $appData, $callback, $element );

			$element['.id'] = 0;

			// A map, not two parallel lists: the blank alt texts below go in
			// first and the element's own values over them. Two lists would let
			// the first entry for a key win in str_replace(), the empty one
			$fills = self::_altSeed( $model );

			foreach( $element as $key => $value ) {
				if( is_scalar( $value ) === false )
					continue;

				$fills['[['. $key. ']]'] = self::_escapeFieldValue( $value, $model[$key] ?? [] );
			}

			$fills['[[.slug]]'] = self::_escapeFieldValue( self::slug( $element ), [] );

			return self::_draw( $appData, $content, $fills, [ 'uri' => $uri, 'id' => 0, 'element' => $element, 'model' => $model ] );
		}

		/**
		 *	The content of a loop drawn once, with the tokens of one round: they are fills of its context, read by the
		 *	textfills of the content and put into the arguments of the calls in it - a field is never put into the
		 *	text that is read for calls, so what an editor wrote in a field is the field's value and nothing else.
		 *	Where the call stands in a loop already, the tokens of that loop stay visible to what is drawn here and
		 *	the ones of this round win over them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$content			html+, what stands between the tags
		 *	@param		array			$fills				[ '[[token]]' => the text of the token ]
		 *	@param		array|null	$element			[ 'uri', 'id', 'element', 'model' ] of the round: the element a component of the
		 *																	register reads with the source .field - [section-title .title] - and nothing for
		 *																	a round that has none
		 *
		 *	@return 	string
		 */
		private static function _draw( array &$appData, string $content, array $fills, ?array $element = null ): string {

			$context = \Nino\Html::context( $appData );
			$context['fills'] = array_map( 'strval', $fills ) + (array) ( $context['fills'] ?? [] );

			if( $element !== null )
				$context['element'] = $element;

			return \Nino\Html::renderSource( $appData, $content, $context );
		}

		/**
		 *	The alt texts of a type's image fields as blank fills. An image
		 *	field names the string field that holds its alt text (model
		 *	property 'alt'), and an element - or one language of it - that has no
		 *	value there carries no key at all, so the template would show the
		 *	field literally: alt="[[imageAlt]]". Blank, it is alt="", which is
		 *	what a decorative picture is and what the form's hint promises
		 *	for an empty field. A link to a field that is not a plain string
		 *	written per language is not read (the Element Types tab drops one
		 *	on save, a hand-edited model is not trusted)
		 *
		 *	@param		mixed			$model				The type's model
		 *
		 *	@return 	array										[ '[[<altKey>]]' => '' ]
		 */
		private static function _altSeed( mixed $model ): array {

			$seed = [];

			if( is_array( $model ) === false )
				return $seed;

			foreach( $model as $key => $field ) {

				if( ( $field['type'] ?? '' ) !== 'image' || is_string( $field['alt'] ?? null ) === false || $field['alt'] === $key )
					continue;

				$target = $model[ $field['alt'] ] ?? null;

				if( is_array( $target ) === true && ( $target['type'] ?? '' ) === 'string' && ( $target['locale'] ?? false ) === true && ( $target['html'] ?? false ) !== true )
					$seed['[['. $field['alt']. ']]'] = '';
			}

			return $seed;
		}

		/**
		 *	Escape a single element field value before it is made a token of a
		 *	loop. Values are editor content, not developer-authored markup -
		 *	htmlspecialchars() neutralizes raw HTML/script (matches
		 *	\Nino\Components::escape()'s pattern). The '[' is an entity as well,
		 *	though nobody reads a value for calls: the token goes into the
		 *	arguments of the calls of the content as it is, and into the page.
		 *
		 *	What a field keeps is its model's to say: 'html' => true keeps the
		 *	whitelisted inline tags and drops everything else, which is what
		 *	makes such a field rich text rather than markup an editor may write
		 *	freely, 'blocks' adds paragraphs and lists to it, and 'breaks' turns
		 *	the line breaks of a plain field into <br>. All of that is
		 *	\Nino\Html::fieldValue(), which this only hands the field to: it is
		 *	the same rule a feature that draws a field itself applies.
		 *
		 *	@param		mixed			$value				Raw scalar field value
		 *	@param		mixed			$field				The field's model entry, [] for a value that has none
		 *
		 *	@return 	string									Safe-to-substitute value
		 */
		private static function _escapeFieldValue( mixed $value, mixed $field ): string {
			return \Nino\Html::fieldValue( $value, is_array( $field ) === true ? $field : [] );
		}

		/**
		 *	Parse a shortcode's "query" argument ("key=val&key2=val2") into an
		 *	array, shared by doShortcodeElements() and doShortcodeElementValues().
		 *	A pair without '=' (query="foo") used to read an undefined index, and
		 *	the error handler turns that warning into a 500 for the entire page.
		 *	Limit 2 on the '='-split so a value may itself contain '='.
		 *
		 *	@param		string		$query				Raw "key=val&..." argument
		 *
		 *	@return 	array										Parsed key => value pairs
		 */
		private static function _parseQuery( string $query ): array {

			$queryArr = [];

			if( $query !== '' )
				foreach( explode( '&', $query ) as $qParts ) {

					$qSubparts = explode( '=', $qParts, 2 );

					if( count( $qSubparts ) !== 2 || $qSubparts[0] === '' )
						continue;

					$queryArr[$qSubparts[0]] = $qSubparts[1];
				}

			return $queryArr;
		}

		/**
		 *	The elements an [elements] block loops over: queried with
		 *	the shortcode's own arguments, handed to its callback, then cut to
		 *	the offset and the limit
		 *
		 *	With $fallback each element is the one \Nino\Elements::getElementWithFallback()
		 *	answers for the language of the loop - what it has no value for taken
		 *	from another language, with '.lang' and '.langs' - before the sort, the callback and
		 *	the cut see it, so that they work on what is drawn, and the texts are sorted
		 *	in the language of the loop (\Nino\Elements::sortElements()). What the query asks
		 *	for is still asked of the language's own version: it lists the elements
		 *	it lists.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					The arguments of the shortcode: the type uri at 0, and
		 *																	locale, callback, sort, offset, limit and query
		 *	@param		bool			$fallback			Whether an element takes the fields it has no value for from another language
		 *
		 *	@return 	array										The elements, [] when the type has none
		 */
		public static function queryLoop( array &$appData, array $args, bool $fallback = false ): array {

			$uri			= $args[0] ?? '';
			$locale 	= $args['locale'] ?? '';
			$callback	= $args['callback'] ?? '';
			$sort			= (string) ( $args['sort'] ?? '' );
			$offset		= (int) ( $args['offset'] ?? 0 );
			$limit		= (int) ( $args['limit'] ?? -1 );
			$queryArr	= self::_parseQuery( $args['query'] ?? '' );

			// Sorted by the query, cut here: offset and limit come after the
			// callback, which may drop or reorder hits of its own, so a page
			// is a page of what the callback let through. With the fallback the
			// order is the one of what is drawn - a title taken from another
			// language stands where it sorts - so the sort waits for it
			$result = \Nino\Elements::queryElements( $appData, $uri, $queryArr, $locale, [], $fallback === true ? [] : [ 'sort' => $sort ] );
			if( $result === [] )
				return [];

			if( $fallback === true ) {

				foreach( $result as $index => $element )
					$result[$index] = ( is_array( $element ) === true && is_string( $element['.uri'] ?? null ) === true ? \Nino\Elements::getElementWithFallback( $appData, $element['.uri'], $locale ) : false ) ?: $element;

				$result = \Nino\Elements::sortElements( $result, $sort, \Nino\Elements::sortLocale( $appData, $locale ) );
			}

			if( $callback !== '' )
				\Nino\Callbacks::doCallbacks( $appData, $callback, $result );

			if( $offset > 0 )
				$result = array_slice( $result, $offset );

			if( $limit > 0 )
				$result = array_slice( $result, 0, $limit );

			return $result;
		}

		/**
		 *	The fills of one element in a loop: [[.id]] the number in the loop,
		 *	[[<field>]] each scalar key of the element - [[.uri]] among them, the
		 *	whole uri '/<type>/<name>' - escaped by the type of its field (see
		 *	_escapeFieldValue()), [[.slug]] the name alone, the last segment of the
		 *	uri (see slug()), escaped as a plain text is, and [[.lang]] the
		 *	lang attribute of the language the element was taken from, with a space
		 *	in front, or nothing. A field of the model the element has no value
		 *	for is a fill of nothing, as is the alt text an image field names, so
		 *	that no token of the block is left standing. The one making of them, for
		 *	[elements] and for the element of a loop the register draws (see
		 *	\Nino\Components::render()); a caller replaces the tokens
		 *	of its block by the values with str_replace()
		 *
		 *	@param		array 		$element			The element, with '.uri' and, from getElementWithFallback(), '.lang'
		 *	@param		array			$model				The model of its type
		 *	@param		int				$id						The number of the element in the loop
		 *
		 *	@return 	array										[ '[[token]]' => value ]
		 */
		public static function fills( array $element, array $model, int $id ): array {

			// Every field of the model starts as a blank fill: what an element has no value for in any language is still a field
			$blank = array_fill_keys( array_map( static fn( int|string $field ): string => '[['. $field. ']]', array_keys( $model ) ), '' );

			// A map, not two parallel lists: the blank fills go in first and the element's own values over them
			$fills = [ '[[.id]]' => $id ] + self::_altSeed( $model ) + $blank;

			foreach( $element as $key => $value ) {
				if( is_scalar( $value ) === false )
					continue;

				$fills['[['. $key. ']]'] = self::_escapeFieldValue( $value, $model[$key] ?? [] );
			}

			$fills['[[.slug]]'] = self::_escapeFieldValue( self::slug( $element ), [] );
			$fills['[[.lang]]'] = is_string( $element['.lang'] ?? null ) === true && $element['.lang'] !== '' ? ' lang="'. htmlspecialchars( $element['.lang'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ). '"' : '';

			return $fills;
		}

		/**
		 *	The slug of an element: the last segment of its uri, the name alone
		 *	where '.uri' is '/<type>/<name>' - what a link to a page of the element
		 *	(the page '/blog' and a sub-path '/blog/<name>') needs, and what
		 *	[[.slug]] and the source .slug of a component are. Unescaped; nothing
		 *	where the element has no uri
		 *
		 *	@param		array 		$element			The element, with '.uri'
		 *
		 *	@return 	string										The name, '' where there is no uri
		 */
		public static function slug( array $element ): string {

			$uri	= is_string( $element['.uri'] ?? null ) === true ? $element['.uri'] : '';
			$slash	= strrpos( $uri, '/' );

			return $slash === false ? $uri : substr( $uri, $slash + 1 );
		}

		/**
		 *	The type of elements a call names: '/services' and nothing that climbs, holds a fill or is longer - and the type of
		 *	example elements the kernel brings (\Nino\Elements::PLACEHOLDERS), whose name no type of a project has
		 *
		 *	@param		string		$source				The first word of the call as it is written
		 *
		 *	@return 	string										'' where it is none
		 */
		private static function _type( string $source ): string {
			return preg_match( self::TYPE, $source ) === 1 || isset( \Nino\Elements::PLACEHOLDERS[$source] ) === true ? $source : '';
		}

		/**
		 *	The query of a call as queryLoop() reads it, key=value pairs with &: every key is the name of a field and no value
		 *	holds a control character. A query that breaks it is no query that selects less than it was written to - the
		 *	loop is empty
		 *
		 *	@param		string		$query				As the register hands it over, escaped
		 *
		 *	@return 	string|null								null where the query is not to be read
		 */
		private static function _query( string $query ): ?string {

			$query = html_entity_decode( $query, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if( $query === '' )
				return '';

			if( strlen( $query ) > self::QUERY_LENGTH || preg_match( '/[\x00-\x1F\x7F]/', $query ) === 1 )
				return null;

			foreach( explode( '&', $query ) as $pair ) {

				$parts = explode( '=', $pair, 2 );

				if( count( $parts ) !== 2 || preg_match( self::FIELD, $parts[0] ) !== 1 )
					return null;
			}

			return $query;
		}

		/**
		 *	The sort of a call: fields with a comma and a minus in front of a descending one - what queryLoop() reads - or
		 *	nothing, where it holds a character a field has none of
		 *
		 *	@param		string		$sort					As the register hands it over, escaped
		 *
		 *	@return 	string
		 */
		private static function _sort( string $sort ): string {

			$sort = html_entity_decode( $sort, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			return preg_match( self::SORT, $sort ) === 1 ? $sort : '';
		}

		/**
		 *	The value of the marked field of an element, written for an attribute: escaped, no control character, no
		 *	bracket that could start a call, and not longer than a button can hold
		 *
		 *	@param		array			$element			As queryLoop() answers it
		 *	@param		string		$field
		 *
		 *	@return 	string
		 */
		private static function _value( array $element, string $field ): string {

			$raw = $element[$field] ?? null;

			if( is_bool( $raw ) === true )
				$raw = $raw === true ? '1' : '0';

			if( is_scalar( $raw ) === false )
				return '';

			return str_replace( '[', '&#91;', \Nino\Components::escape( trim( mb_substr( (string) $raw, 0, self::VALUE_LENGTH ) ) ) );
		}

		/**
		 *	The language tag of a round: the one language all the text of the element is from where that is not
		 *	the language of the page. An element that took a field from another language and keeps the rest in its own has no
		 *	one language, and says nothing - a cell of a table names the language of its field
		 *
		 *	@param		array			$element			As queryLoop() answers it, with '.langs'
		 *	@param		array			$model				The model of the type
		 *
		 *	@return 	string										The tag as the element holds it, 'de-DE', unescaped - the caller writes it into its markup and escapes it - or ''
		 */
		private static function _lang( array $element, array $model ): string {

			$langs = is_array( $element['.langs'] ?? null ) === true ? $element['.langs'] : [];
			$tags = array_unique( array_values( $langs ) );

			if( count( $tags ) !== 1 || is_string( $tags[0] ) === false || $tags[0] === '' )
				return '';

			// Every per-language field the element has a text for is one of those that were taken
			foreach( $model as $field => $declared )
				if( is_array( $declared ) === true && ( $declared['locale'] ?? false ) === true && is_scalar( $element[$field] ?? null ) === true && trim( (string) $element[$field] ) !== '' && isset( $langs[$field] ) === false )
					return '';

			return $tags[0];
		}

		/**
		 *	Say once, in the log, why a loop draws less than it was written to: once for each place and at most NOTES in a request
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$what					The place: a word and the thing that was wrong
		 *	@param		string		$message
		 *	@param		int				$level
		 *
		 *	@return 	void
		 */
		private static function _note( array &$appData, string $what, string $message, int $level = E_USER_NOTICE ): void {

			$said = (array) ( $appData[self::STATE. 'said'] ?? [] );

			if( isset( $said[$what] ) === true || ( count( $said ) >= self::NOTES && $what !== 'rounds' ) )
				return;

			$said[$what] = true;
			$appData[self::STATE. 'said'] = $said;

			trigger_error( 'Elements: '. $message, $level );
		}

		/**
		 *	A written value as the log shows it: printable ascii and short
		 *
		 *	@param		string		$value
		 *
		 *	@return 	string
		 */
		private static function _shown( string $value ): string {
			return (string) preg_replace( '/[^\x20-\x7E]/', '?', substr( $value, 0, 80 ) );
		}

		/**
		 *	The rounds a loop may still draw: the budget belongs to the outermost loop and what it holds - loops that stand
		 *	beside each other on a page each have their own, since only loops inside each other multiply. Says so, once, where
		 *	nothing is left
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	int										0 where nothing is left
		 */
		private static function _left( array &$appData ): int {

			if( (int) ( $appData[self::STATE. 'depth'] ?? 0 ) === 0 )
				$appData[self::STATE. 'rounds'] = 0;

			$left = self::ROUNDS - (int) ( $appData[self::STATE. 'rounds'] ?? 0 );

			if( $left <= 0 ) {

				self::_note( $appData, 'rounds', 'a loop and the loops inside it drew '. self::ROUNDS. ' rounds - they draw no further one', E_USER_WARNING );

				return 0;
			}

			return $left;
		}

		/**
		 *	The nodes of a loop without the attributes of the type id, in every node below it: in a loop a component carries no
		 *	id, since it would stand once for each element in the page, and a ~name of it reads the section outside the loop.
		 *	Which attribute is an id is the register's to say. rounds() takes its nodes from here, for the loops of the service
		 *	and for a feature that draws its own elements with a shape
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes
		 *
		 *	@return 	array
		 */
		public static function unid( array &$appData, array $nodes ): array {

			// The map of the ids is the register's, so it is rebuilt where the register is another one. A component may be
			// added in the same request (measured: the version changes, a map that was made before does not know the
			// new component, and its id would stand once for each round)
			$version = \Nino\Components::version( $appData );

			if( ( $appData[self::STATE. 'ids']['version'] ?? null ) !== $version ) {

				$ids = [];

				foreach( \Nino\Components::components( $appData ) as $name => $schema )
					foreach( $schema['attributes'] as $attribute => $declared )
						if( $declared['type'] === 'id' )
							$ids[$name][] = $attribute;

				$appData[self::STATE. 'ids'] = [ 'version' => $version, 'ids' => $ids ];
			}

			return self::_stripped( (array) $appData[self::STATE. 'ids']['ids'], $nodes );
		}

		/**
		 *	The nodes without the attributes that are ids, as the map of unid() says
		 *
		 *	@param		array			$ids					name => the attributes of the type id
		 *	@param		array			$nodes
		 *
		 *	@return 	array
		 */
		private static function _stripped( array $ids, array $nodes ): array {

			foreach( $nodes as $at => $node ) {

				if( is_array( $node ) === false || isset( $node['n'] ) === false )
					continue;

				foreach( (array) ( $ids[(string) $node['n']] ?? [] ) as $attribute )
					unset( $nodes[$at]['a'][$attribute] );

				if( is_array( $node['c'] ?? null ) === true )
					$nodes[$at]['c'] = self::_stripped( $ids, $node['c'] );
			}

			return $nodes;
		}

		/**
		 *	The elements of a call, each drawn - the service of a component that is a loop. The type, the query and the sort are
		 *	read by the rules of a call (a type is '/services', a query is key=value pairs, a sort is fields) and a call that
		 *	breaks one is a loop with nothing in it, with a note in the log. The budget is asked before the elements are, so that
		 *	a loop the budget leaves no round does not ask at all. What is drawn is that of rounds()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri					The type for a call that has no source of its own (the register hands it as ''), '' for none
		 *	@param		array			$args					What the renderer was handed, as the register made it ready: source, query, sort, offset, limit
		 *	@param		array			$nodes				The nodes to draw for each element
		 *	@param		array			$context			What the renderer was handed
		 *
		 *	@return 	array											What rounds() answers; [] where nothing is asked or nothing is found
		 */
		public static function loop( array &$appData, string $uri, array $args, array $nodes, array $context ): array {

			$source = (string) ( $args['source'] ?? '' );

			if( $source === '' )
				$source = $uri;

			$written = (string) ( $args['query'] ?? '' );
			$asked = (string) ( $args['sort'] ?? '' );

			$uri = self::_type( $source );
			$query = self::_query( $written );
			$sort = self::_sort( $asked );

			if( $uri === '' )
				self::_note( $appData, 'type '. $source, 'the type of elements "'. self::_shown( $source ). '" is none - a call names it as /services - and the loop is empty' );

			if( $query === null )
				self::_note( $appData, 'query '. $written, 'the query "'. self::_shown( html_entity_decode( $written, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ). '" cannot be read - a loop with such a query is empty' );

			if( $sort === '' && $asked !== '' )
				self::_note( $appData, 'sort '. $asked, 'the sort "'. self::_shown( html_entity_decode( $asked, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ). '" holds a character no field has - the elements are not sorted' );

			if( $uri === '' || $query === null )
				return [];

			if( self::_left( $appData ) === 0 )
				return [];

			$elements = self::queryLoop( $appData, [ $uri, 'sort' => $sort, 'offset' => (int) ( $args['offset'] ?? 0 ), 'limit' => (int) ( $args['limit'] ?? 0 ), 'query' => $query ], true );

			return self::rounds( $appData, $uri, $elements, null, $nodes, $context );
		}

		/**
		 *	The nodes drawn once for each element, with the element and its fields in the context as each round of [elements]
		 *	has them: [ uri, id, element, model ] and the fills of fills() over the fills of the context. The context goes on as
		 *	it is - the place, the scope, the template - and the depth one deeper. A round that is a loop itself is drawn with
		 *	the rounds drawn so far counted: all the loops inside each other draw ROUNDS rounds, the ones that would be more are
		 *	not drawn and a note in the log says so. The nodes lose their attributes of the type id, since the same id would
		 *	stand once for each round
		 *
		 *	With a shape each round has the type, the element and the model that $shape answers for it - a loop of elements of
		 *	more than one type, or of elements that are made ready for the round (a field added, one taken from elsewhere); the
		 *	round, its fills and its 'lang' are those of the shaped element and model, and the number of the round is the index
		 *	of the element in $elements. No model is taken from $uri then: $uri and $model are what a shape leaves unused, and
		 *	'' is a fine $uri. The shape is asked for the rounds that are drawn, in their order, none beyond the budget
		 *
		 *	Where the context holds a field under MARK (see markContext()) each round says the value of it - and puts it into
		 *	the list that drawMarked() holds open - and the token goes to nobody below: a loop inside a loop is no loop of that mark
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uri					The type of the elements
		 *	@param		array			$elements			As queryLoop() answers them, with the fallback
		 *	@param		array|null	$model				The model of the type; null takes it from the type. Not used with a shape
		 *	@param		array			$nodes				The nodes to draw for each element
		 *	@param		array			$context			What the renderer was handed
		 *	@param		\Closure|null	$shape				fn( $element, int $index ): [ the type, the element, the model ] of the round; null draws every element as it is, with $uri and $model
		 *	@param		bool			$through			True hands the mark of the context on: the rounds are not marked and put nothing into the list of the values seen, and the token stays in the fills of each round, so that a loop inside a round is marked as the loops of a component that draws its rounds itself are
		 *
		 *	@return 	array											[ [ 'html' => the round, 'element' => the element (as the shape answered it), 'mark' => the value of the marked field, null where no field is marked and '' where the element has none, 'lang' => the tag ('de-DE', unescaped) of the one language the element is in where that is not the page's, or '' ], ... ]
		 */
		public static function rounds( array &$appData, string $uri, array $elements, ?array $model, array $nodes, array $context, ?\Closure $shape = null, bool $through = false ): array {

			$depth = (int) ( $appData[self::STATE. 'depth'] ?? 0 );
			$left = self::_left( $appData );

			if( $left === 0 || $elements === [] )
				return [];

			if( count( $elements ) > $left ) {

				self::_note( $appData, 'rounds', 'a loop and the loops inside it drew '. self::ROUNDS. ' rounds - they draw no further one', E_USER_WARNING );

				$elements = array_slice( $elements, 0, $left );
			}

			// The rounds are counted before they are drawn: the loops inside them draw from what is left
			$appData[self::STATE. 'rounds'] = self::ROUNDS - $left + count( $elements );
			$nodes = self::unid( $appData, $nodes );

			// With a shape the model of a round is the shape's: $uri may be '' and getElementModel( '' ) warns
			$model = $shape === null ? ( $model ?? \Nino\Elements::getElementModel( $appData, $uri ) ) : [];

			$fills = is_array( $context['fills'] ?? null ) === true ? $context['fills'] : [];
			$field = $through === false && isset( $fills[self::MARK] ) === true ? (string) $fills[self::MARK] : '';

			if( $through === false )
				unset( $fills[self::MARK] );

			$round = [ 'fills' => $fills ] + $context;
			$drawn = [];

			foreach( array_values( $elements ) as $index => $element ) {

				[ $at, $element, $shaped ] = $shape === null ? [ $uri, $element, $model ] : $shape( $element, $index );
				$round['element'] = [ 'uri' => $at, 'id' => $index, 'element' => $element, 'model' => $shaped ];
				$round['fills'] = array_map( 'strval', self::fills( $element, $shaped, $index ) ) + $fills;

				$appData[self::STATE. 'depth'] = $depth + 1;
				$mark = $field === '' ? null : self::_value( $element, $field );
				$drawn[] = [ 'html' => \Nino\Components::render( $appData, $nodes, $round ), 'element' => $element, 'mark' => $mark, 'lang' => self::_lang( $element, $shaped ) ];
				$appData[self::STATE. 'depth'] = $depth;

				// What is drawn below a mark wants the values its loops mark, to put them in order
				if( $mark !== null && $mark !== '' && isset( $appData[self::STATE. 'seen'] ) === true )
					$appData[self::STATE. 'seen'][] = $mark;
			}

			return $drawn;
		}

		/**
		 *	The context for the children of a component that marks a field of the elements the loops below it draw - the one end
		 *	of a mark, with drawMarked() the other. The mark of a component above does not reach the loops below this one: the field is this
		 *	one's or none
		 *
		 *	@param		array			$context			What the renderer was handed
		 *	@param		string		$field				The name of the field, '' for none
		 *
		 *	@return 	array											The context to draw the children with
		 */
		public static function markContext( array $context, string $field ): array {

			$fills = is_array( $context['fills'] ?? null ) === true ? $context['fills'] : [];
			unset( $fills[self::MARK] );

			$context['fills'] = ( $field === '' ? [] : [ self::MARK => $field ] ) + $fills;

			return $context;
		}

		/**
		 *	The children of a component that marks a field, drawn, with the values of the field that the loops below it mark: the
		 *	other end of a mark. The list of an outer mark is kept aside and put back when this is done
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes				The children
		 *	@param		array			$context			What markContext() answered
		 *
		 *	@return 	array											[ 'html' => what the children draw, 'seen' => the values of the loops below, in the order they were drawn ]
		 */
		public static function drawMarked( array &$appData, array $nodes, array $context ): array {

			$outer = $appData[self::STATE. 'seen'] ?? null;
			$appData[self::STATE. 'seen'] = [];

			$html = \Nino\Components::render( $appData, $nodes, $context );
			$seen = (array) $appData[self::STATE. 'seen'];

			if( $outer === null )
				unset( $appData[self::STATE. 'seen'] );
			else
				$appData[self::STATE. 'seen'] = $outer;

			return [ 'html' => $html, 'seen' => $seen ];
		}

		/**
		 *	Replace elements shortcode: the block between the tags once for each
		 *	element, with [[.id]] the number in the loop and [[<field>]] each field
		 *	of the element. The element is the one in the language of the page with
		 *	every field of it that has no value there taken from another language
		 *	(\Nino\Elements::getElementWithFallback()), and [[.lang]] says so: the lang
		 *	attribute of the language it was taken from with a space in front - put
		 *	on the element that shows the text - or nothing where the page's own
		 *	language had it all. Where a field of the model has no value in any
		 *	language its [[field]] is replaced by nothing, so that the block never
		 *	shows a leftover and the shortcode pass never makes "[]" of one.
		 *
		 *	A list with no element is nothing, or - with empty="<name>" - the
		 *	project's template of that name, drawn (see _empty()).
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments
		 *
		 *	@return 	string							Rendered html
		 */
		public static function doShortcodeElements( array &$appData, array $args ): string {

			$uri			= $args[0] ?? '';
			$content	= $args['content'] ?? '';

			$result = self::queryLoop( $appData, $args, true );
			if( $result === [] )
				return self::_empty( $appData, $args );

			$html = '';

			$id = 0;

			$model = \Nino\Elements::getElementModel( $appData, $uri );

			foreach( $result as $element ) {

				$html .= self::_draw( $appData, $content, self::fills( $element, $model, $id ), [ 'uri' => $uri, 'id' => $id, 'element' => $element, 'model' => $model ] );

				$id++;
			}

			return $html;
		}

		/**
		 *	What stands there when the list has no element: the template of the
		 *	project that empty="<name>" names, as the [template] the kernel
		 *	resolves it, drawn where the list stands - it holds fills and shortcodes of
		 *	its own. Held to a name below /templates
		 *	- slugs, with a slash between them - because the one thing the value
		 *	could otherwise do is climb out of that directory; a value that is not
		 *	one renders nothing and says so. The form of the empty attribute of the
		 *	catalogue's [search-results]
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$args					Shortcode arguments
		 *
		 *	@return 	string								The template, drawn, or ''
		 */
		private static function _empty( array &$appData, array $args ): string {

			$empty = trim( (string) ( $args['empty'] ?? '' ) );

			if( $empty === '' )
				return '';

			if( preg_match( '/^[a-z0-9][a-z0-9_-]*(?:\/[a-z0-9][a-z0-9_-]*)*$/iD', $empty ) !== 1 ) {
				trigger_error( 'Nino: [elements empty="'. $empty. '"] does not name a template below /templates.', E_USER_WARNING );
				return '';
			}

			return \Nino\Html::renderSource( $appData, '[template /templates/'. $empty. ']', \Nino\Html::context( $appData ) );
		}

		/**
		 *	Replace elementvalues shortcode - loops the distinct values of one
		 *	model key across a type's elements (eg. every "category" a Services
		 *	collection uses), each with a usage count. Companion to [elements]:
		 *	that shortcode loops records, this one loops one field's values -
		 *	the piece a client-side category filter's button row needs and that
		 *	queryElements() alone cannot answer (it filters BY a known value, it
		 *	never enumerates which values exist).
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments
		 *
		 *	@return 	string									Rendered HTML
		 */
		public static function doShortcodeElementValues( array &$appData, array $args ): string {

			$uri					= $args[0] ?? '';
			$content			= $args['content'] ?? '';
			$key					= $args['key'] ?? '';
			$locale				= $args['locale'] ?? '';
			$callback			= $args['callback'] ?? '';
			$limit				= (int) ( $args['limit'] ?? -1 );
			$sort					= $args['sort'] ?? 'value';
			$includeEmpty	= ( $args['includeEmpty'] ?? '' ) === '1';
			$queryArr			= self::_parseQuery( $args['query'] ?? '' );

			if( $key === '' )
				return '';

			$rows = \Nino\Elements::queryElementValues( $appData, $uri, $key, $queryArr, $locale, [] );
			if( $rows === [] )
				return '';

			if( $includeEmpty === false )
				$rows = array_values( array_filter( $rows, static function( array $row ): bool {
					return $row['count'] > 0;
				} ) );

			// 'declared' (or any other value) keeps queryElementValues()'s own
			// order - declared model options first, then observed values.
			if( $sort === 'count' )
				usort( $rows, static function( array $a, array $b ): int {
					return $b['count'] <=> $a['count'];
				} );
			elseif( $sort === 'value' )
				$rows = \Nino\Elements::sortElements( $rows, 'value', \Nino\Elements::sortLocale( $appData, $locale ) );

			if( $callback !== '' )
				\Nino\Callbacks::doCallbacks( $appData, $callback, $rows );

			if( $limit > 0 )
				$rows = array_slice( $rows, 0, $limit );

			$html = '';
			$id = 0;

			foreach( $rows as $row ) {

				$html .= self::_draw( $appData, $content, [
					'[[.id]]'			=> (string) $id,
					'[[.value]]'	=> self::_escapeFieldValue( $row['value'], [] ),
					'[[.count]]'	=> (string) $row['count'],
				] );

				$id++;
			}

			return $html;
		}
	}

}
