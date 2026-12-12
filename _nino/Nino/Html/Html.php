<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Html					The html rendering pipeline: textfills, shortcodes, asset lists, and html sanitizing
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	// Html - the html rendering pipeline: textfills, shortcodes, asset
	// lists, and html sanitizing
	class Html {

		private const array HTML_TAGS = [ 'strong', 'em', 'span', 'code', 'a' ];

		// The formats a stored value can be in, from the narrowest to the
		// widest: plain text, the inline tags above, those plus line breaks,
		// and paragraphs and lists around them. A format only ever says what a
		// value may contain - sanitizeHtml() enforces it, the editors offer
		// what it allows, and Text and Elements keep it beside the value
		public const array FORMATS = [ 'plain', 'inline', 'lines', 'blocks' ];

		// Tags that end one run of text and start the next. A sanitizer that
		// unwraps one without a trace glues the words on either side
		// together ('Grill.' + 'Second' read 'Grill.Second')
		private const array BOUNDARY_TAGS = [ 'p', 'div', 'li', 'ul', 'ol', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'tr', 'section', 'article' ];

		// What the blocks format turns into a paragraph of its own
		private const array PARAGRAPH_TAGS = [ 'p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote' ];

		// How many renderSource() calls may stand inside one another (the page
		// itself is the first): the one after the last draws nothing: a template that includes itself, directly or
		// through a second one, is one typo away in a project (the workbench edits
		// templates), and this is far above what real nesting reaches - a page,
		// its frame, the menu inside the frame is six
		private const int MAX_SOURCE_DEPTH = 20;

		// The calls whose arguments are read as they are written: a fill in one is no fill (\Nino\Modules\Template::doFrame() takes a name and builds a path out of it)
		private const array LITERAL = [ 'frame' ];

		// The depth of renderSource() calls, and the context of the call being
		// drawn at the moment (see context())
		private const string DEPTH = './nino/html/depth';
		private const string CONTEXT = './nino/html/context';

		// The attributes [link] takes, in the order it writes them, and the words a target may be. A call that names any other attribute
		// loses that attribute: the address is the call's source and nothing else, and what stands in an event, a style or the mark of the
		// page that is shown is the template's to say, not the call's
		private const array LINK_ATTRIBUTES = [ 'class', 'id', 'title', 'rel', 'target', 'aria-label', 'hreflang' ];
		private const array LINK_TARGETS = [ '_blank', '_self', '_parent', '_top' ];

		// What a target may be made of besides being a path of the site (\Nino\Http::isSitePath(), the one definition the kernel has): it is written
		// into an attribute, so it holds the characters of an address that need no escaping but the ampersand and the apostrophe - none of a quote,
		// an angle bracket, a bracket, a backslash, a blank, a control character or a letter that is no ASCII - and at most MAX_LINK_BYTES of them
		private const string LINK_PATH = '#^/[A-Za-z0-9._~!$&\'()*+,;=:@%/?\#-]*+$#D';

		// A segment that is a dot or two, spelt out or with its dots encoded: it climbs out of the directory the project is served from, or it is
		// a way to make a path of '//' out of '/./' (/.//host) for a server that normalizes
		private const string LINK_CLIMB = '#(?:^|/)(?:\.|%2e){1,2}(?:[/?\#]|$)#i';

		public const int MAX_LINK_BYTES = 2048;

		// Set while the content of a [link] is drawn: a link inside a link is not drawn as one
		private const string LINKING = './nino/html/linking';

		// How many trees the request keeps: the templates of a page are a few dozen, and a text that is made for each
		// element of a loop is read and drawn without being kept (measured: a stack of 1000 elements kept 2001 trees, 8 MB)
		public const int MAX_TREES = 256;

		// What the request keeps of the sources it has read: the trees by the sha1 of
		// their text, and the names the reader is told are containers or leaves
		private const string CACHE = './nino/html/cache';

		// The content of the call that was drawn last, as the text it was handed and as the nodes it was made from
		private const string NODES = './nino/html/nodes';

		// Where the tree of a template file is kept between requests: a php file for each, below the private tree
		// (never served) and not in a backup. The switch that turns it off is read from the configuration
		private const string TREES = '/data/cache/trees';
		public const string TREES_SWITCH = '/nino/markup/cache';

		// The one fill that never falls back to another language: the lang
		// attribute of a page. A text in the wrong language is still a text; a
		// French page that says it is German is worse than a page that says
		// nothing, since a screen reader reads it with the wrong voice. The tag
		// has its own way (LANG_FILL) when this one is empty
		private const string NO_FALLBACK = '[[/project/website/html/lang]]';

		// The fill the kernel works out for a language from its text instead of
		// registering it: the tag a page of that language is marked with - the
		// value of /project/website/html/lang where the language has one, else the
		// language's own tag (\Nino\Locales::languageTag())
		private const string LANG_FILL = '[[/nino/html/lang]]';

		// Where getFills() keeps what it made of the text files for the length of
		// the request, a language each: the fills and the language each was taken
		// from where it was not the language's own, and under 'table' the whole
		// table of the language - the files with what was added at runtime laid
		// over them. A write under /text/ drops all of it (see
		// \Nino\Filesystem::putFileContent()); addFills() and removeFill() drop
		// the table of the language they change, or of every language for '*'
		private const string FILE_CACHE = './nino/html/filecache';

		// The shortcodes the kernel provides itself. Called unconditionally
		// from \Nino\init(), same as Csrf::init() - the base templates use
		// [json] in their schema.org block, [imagevalues] in the head of the
		// page and [link] for the entries of a menu, so they have to be there
		// whichever optional modules a project has enabled (or removed).
		public static function init( array &$appData ): void {

			self::addShortcode( $appData, 'json', [ self::class, 'doJsonShortcode' ], false );
			self::addShortcode( $appData, 'imagevalues', [ self::class, 'doImageValuesShortcode' ], true );
			self::addShortcode( $appData, 'link', [ self::class, 'doLinkShortcode' ], true );
		}

		public static function response( array &$appData, array &$request ): void {
			if( is_string( $request['/nino/http/response']['body'] ) !== true )
				return;

			// A download (Http::download()) is bytes, not a template: nothing is read of them for calls or fills
			if( ( $request['/nino/http/response']['raw'] ?? false ) === true )
				return;

			$body = self::renderHtml( $appData, $request['/nino/http/response']['body'] );

			// The look of the page: a class of the <html>, and the ground of the look on the <body> - on the <html> the rule of :root in Nino.css is stronger than the
			// grounds (measured: page--ground-dark there leaves the page light). Written here, before the cache keeps the page (a cache hit has the class), and only
			// for a page that drew the scaffold of the site or called [page]: the register of the page is read and gone. The words are the ones \Nino\Components::pageLooks() knows
			$classes = \Nino\Components::pageClasses( $appData, \Nino\Preview::look( $appData, $request ) );
			unset( $appData[\Nino\Components::PAGE_REGISTER] );

			if( $classes['body'] !== '' )
				$body = self::_addClass( $body, 'body', $classes['body'] );

			if( $classes['html'] !== '' )
				$body = self::_addClass( $body, 'html', $classes['html'] );

			// The preview of the workbench asks for its page to be marked from the first picture on (see \Nino\Preview::mark()); only a request that holds a draft is
			$mark = \Nino\Preview::mark( $appData, $request );

			if( $mark !== '' )
				$body = (string) preg_replace( '/<html(?=[\s>])/i', '<html data-nino-preview="'. $mark. '"', $body, 1 );

			$request['/nino/http/response']['body'] = $body;
		}

		/**
		 *	A class word put on the start tag of the <html> or of the <body> of a document. The <html> is the one the document opens with, behind a doctype and comments
		 *	only (the way Consent finds it); the <body> is the first one behind it. A tag that has a class attribute has the word added to it - a second class attribute
		 *	is ignored by a browser - in the quotes it has, and a tag that has none gets one right behind its name. The attributes are read as attributes: the text
		 *	class= in the value of another is no class. A document that has no such tag is as it was, and a word that stands in the class already is not added twice
		 *
		 *	@param		string		$document
		 *	@param		string		$element			html or body
		 *	@param		string		$word					A class word the kernel wrote: lower case letters, digits and hyphens
		 *
		 *	@return 	string
		 */
		private static function _addClass( string $document, string $element, string $word ): string {

			$value = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
			$at = 0;

			if( $element === 'body' ) {

				if( preg_match( '/^\s*(?:<!--.*?-->\s*|<!doctype[^>]*>\s*)*<html(?=[\s>])'. $value. '>/is', $document, $head ) !== 1 )
					return $document;

				$at = strlen( $head[0] );
				$pattern = '/<body(?=[\s>])('. $value. ')>/i';
			}
			else
				$pattern = '/^(\s*(?:<!--.*?-->\s*|<!doctype[^>]*>\s*)*<html)(?=[\s>])('. $value. ')>/is';

			if( preg_match( $pattern, $document, $found, PREG_OFFSET_CAPTURE, $at ) !== 1 )
				return $document;

			// html: the group 1 is what stands before the name's end, the attributes are group 2; body: the attributes are group 1
			$attributes = $element === 'body' ? $found[1] : $found[2];
			$name = $element === 'body' ? $found[0][1] + strlen( '<body' ) : $found[1][1] + strlen( $found[1][0] );

			if( preg_match_all( '/\s+([^\s"\'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $attributes[0], $list, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) > 0 )
				foreach( $list as $one ) {

					if( strtolower( $one[1][0] ) !== 'class' )
						continue;

					$quote = isset( $one[3] ) === true && $one[3][1] >= 0 ? "'" : '"';
					$words = (string) ( ( $one[2][1] ?? -1 ) >= 0 ? $one[2][0] : ( ( $one[3][1] ?? -1 ) >= 0 ? $one[3][0] : ( $one[4][0] ?? '' ) ) );

					if( in_array( $word, preg_split( '/\s+/', $words, -1, PREG_SPLIT_NO_EMPTY ) ?: [], true ) === true )
						return $document;

					$text = ' class='. $quote. ltrim( $words. ' ' ). $word. $quote;

					return substr( $document, 0, $attributes[1] + $one[0][1] ). $text. substr( $document, $attributes[1] + $one[0][1] + strlen( $one[0][0] ) );
				}

			return substr( $document, 0, $name ). ' class="'. $word. '"'. substr( $document, $name );
		}

		/**
		 *	[json /project/company/contact/address] - one textfill as a complete
		 *	json string literal, surrounding quotes included, for a json
		 *	document a template writes by hand. The schema.org block in
		 *	html-header.tpl is the reason it exists: a fill goes into the
		 *	page verbatim (see _renderFills()), and
		 *	'/project/company/contact/address' is multi-line by design - it
		 *	renders as a postal address and the wizard's own PersonalInfos
		 *	step offers it as a <textarea>. A
		 *	raw newline inside a json string is not valid json, so that
		 *	block failed to parse on every page of every install. A quote
		 *	or a backslash in any of the other values does the same.
		 *
		 *	Same reasoning and the same flags as Modules\Jstext, which
		 *	json-encodes fills for exactly this reason before writing them
		 *	into an inline <script>: the JSON_HEX_* set encodes the
		 *	characters that could end the surrounding element ('<', '&',
		 *	quotes) explicitly rather than relying on slash escaping to
		 *	neutralize a '</script>' as a side effect.
		 *
		 *	Nested fills are resolved before encoding (see resolveTextfill()), so
		 *	a value that references another one ('[[/project/website/general/url]]'
		 *	inside a subject line, say) still comes out as its final text. What it
		 *	answers is finished: a '[' in a value is a '[' of the string, and nobody
		 *	reads the string for calls.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments, $args[0] is the fill key
		 *
		 *	@return 	string									A json string literal, '""' for an unknown key
		 */
		public static function doJsonShortcode( array &$appData, array $args ): string {

			$value = self::resolveTextfill( $appData, (string) ( $args[0] ?? '' ) ) ?? '';

			return (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		}

		/**
		 *	[imagevalues /logo]...[/imagevalues] - what stands between the tags, drawn with the values of one
		 *	picture, and nothing where there is none: a meta tag or a mail writes its address only when a file
		 *	is uploaded, and is left out, not left empty, where nothing is. The picture is what
		 *	\Nino\Images::picture() finds for the first argument - the uri of a slot or, in a loop, the name of an
		 *	image field of its element - and the values are tokens of the context the content is drawn in:
		 *
		 *		[[src]]			the path of the file, with the directory the project is served from in front of it - what an <img> takes
		 *		[[url]]			the absolute address of the file, the website's address and the path with the directory once, as
		 *								absoluteUrl() writes it; the path as [[src]] has it where the website has no address. What a meta
		 *								tag or a mail takes, and never "https://[[/project/website/general/url]][[src]]", which names the
		 *								directory twice under a subdirectory
		 *		[[width]]		the width in pixels, 0 where nothing is known
		 *		[[height]]	the height
		 *		[[alt]]			the alt text stored with the picture for the language of the page, '' where there is none
		 *
		 *	Each is escaped for html text and for the value of an attribute. No value is put into the text that
		 *	is read for calls: a '[' of an alt text, a ']' or a quote of an address is a character of that value
		 *	and never a call, a fill or the end of an attribute, whatever an editor wrote. Where the shortcode
		 *	stands inside another, the tokens of the outer one stay visible and the ones of this picture win
		 *	over them; a picture that is not there draws nothing, and the outer tokens are not changed by it.
		 *
		 *	[else] on the top level of the content divides it: what stands before it is drawn for a picture, what
		 *	stands after it for none - drawn as html+ with the context of the call and without the tokens of a
		 *	picture - so that the logo and the name of the company are one call:
		 *	[imagevalues /logo]<img src="[[src]]" alt="">[else][[/project/company/general/name]][/imagevalues].
		 *	Only a call that is named else and has neither a source nor an attribute is the mark, the first one
		 *	counts, and the content of another [imagevalues] inside it has its own. A page that has a [/else]
		 *	somewhere reads every [else] of it as a container, which is no mark. What stands in a value - the
		 *	alt text of a picture, a fill - is never read for a call and is never a mark. Without a mark the
		 *	content is drawn as it always was.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments, $args[0] is the slot or the field, $args['content'] what is drawn
		 *
		 *	@return 	string									Rendered html, '' for a picture that is not there
		 */
		public static function doImageValuesShortcode( array &$appData, array $args ): string {

			$content = (string) ( $args['content'] ?? '' );

			if( $content === '' )
				return '';

			$context = self::context( $appData );
			$picture = \Nino\Images::picture( $appData, (string) ( $args[0] ?? '' ), is_array( $context['element'] ?? null ) === true ? $context['element'] : null );

			// The content in two parts where it has the mark: the nodes it was made of are the ones the call holds, and are not read again
			$parts = str_contains( $content, '[else' ) === true ? self::_divided( self::tree( $appData, $content, false ) ) : null;

			if( $picture === null )
				return $parts === null ? '' : self::_drawNodes( $appData, $parts[1], $context );

			// The absolute address is the website's, which carries the directory, and the path of the file
			// without the one the picture's own address starts with
			$dir	= rtrim( \Nino\Filesystem::getDir( $appData ), '/' );
			$path	= $dir !== '' && str_starts_with( $picture['url'], $dir. '/' ) === true ? substr( $picture['url'], strlen( $dir ) ) : $picture['url'];

			$values = [
				'[[src]]'		=> $picture['url'],
				'[[url]]'		=> self::absoluteUrl( $appData, $path ) ?: $picture['url'],
				'[[width]]'		=> (string) $picture['width'],
				'[[height]]'	=> (string) $picture['height'],
				'[[alt]]'		=> $picture['alt'],
			];

			foreach( $values as $token => $value )
				$context['fills'][$token] = \Nino\Components::escape( $value );

			return $parts === null ? self::renderSource( $appData, $content, $context, false ) : self::_drawNodes( $appData, $parts[0], $context );
		}

		/**
		 *	The nodes of the content of [imagevalues] on either side of its mark: the first call on the top level that is named else and has
		 *	no source, no attribute and no content of its own - a container of that name is none
		 *
		 *	@param		array			$nodes				The nodes of the content
		 *
		 *	@return 	array|null								[ the nodes before the mark, the nodes after it ]; null where there is no mark
		 */
		private static function _divided( array $nodes ): ?array {

			foreach( $nodes as $at => $node )
				if( ( $node['n'] ?? null ) === 'else' && ( $node['s'] ?? null ) === '' && ( $node['a'] ?? null ) === [] && array_key_exists( 'c', $node ) === true && $node['c'] === null )
					return [ array_slice( $nodes, 0, $at ), array_slice( $nodes, $at + 1 ) ];

			return null;
		}

		/**
		 *	Draw nodes the way renderSource() draws a source, one level deeper than the call that holds them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes				What \Nino\Markup::parse() answered, or a part of it
		 *	@param		array			$context			See renderSource()
		 *
		 *	@return 	string
		 */
		private static function _drawNodes( array &$appData, array $nodes, array $context ): string {

			if( $nodes === [] )
				return '';

			$depth = self::_enter( $appData );

			if( $depth === null )
				return '';

			try {
				return \Nino\Components::render( $appData, $nodes, $context );
			}
			finally {
				$appData[self::DEPTH] = $depth;
			}
		}

		/**
		 *	[link /contact class="button"]Contact[/link] - an <a> to a page of the site, which says that it is the one that is shown:
		 *	aria-current="page" where the address is the page of the request, by the rule that [navigation] marks its entry with
		 *	(\Nino\Http::isShown()). It is the page itself and never a page above or below it, and never an address with a '?query' or an
		 *	'#anchor': a menu of page numbers has one page that is current, and a line of [navigation] with such an address is not marked either.
		 *
		 *	The start page is [link]...[/link], a link with no target - it can have attributes: [link class="brand"]. (A lone '/' ends a leaf
		 *	of the notation, so [link /] is a leaf, and it is said in the log.) The target is the source, a path of the site: a slash and the
		 *	characters of an address, with the directory the project is served from put in front of it and nothing else, and a '?query' and
		 *	an '#anchor' behind it, which are written behind the address, escaped. A source that is the key of a text - the starter pages
		 *	have the address of each page in one, '/_nino/webpage/contact/uri' - is the text of the key in the language of the page, read as
		 *	the path it is. A fill cannot stand at the start of a source: [link [[/_nino/webpage/contact/uri]]] is no call, and
		 *	[link /[[...]]] writes a second slash. A target that is no path of the site (\Nino\Http::isSitePath(), and a character an
		 *	address needs no escaping for, no segment of one or two dots, at most MAX_LINK_BYTES) draws no link: the content stands where the
		 *	link would, as it is drawn without one, and the log says so once for a request. A link that has no content draws nothing and says
		 *	so as well. An address beyond the site is an <a> that the template writes by hand.
		 *
		 *	The attributes are the ones of LINK_ATTRIBUTES, each written once and escaped as a value is everywhere, a blank one not at all;
		 *	'target' is one of LINK_TARGETS, and '_blank' puts 'noopener' in 'rel' where the call does not name it. Every other word -
		 *	href, an event, style, aria-current - is not read.
		 *
		 *	The content is html+ and is drawn as that of [imagevalues] is, with the context of the call. A [link] inside a [link] draws its
		 *	content and no <a>: an anchor in an anchor is no html.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$args					Shortcode arguments, $args[0] is the target, $args['content'] what is drawn
		 *
		 *	@return 	string									Rendered html
		 */
		public static function doLinkShortcode( array &$appData, array $args ): string {

			$content = (string) ( $args['content'] ?? '' );
			$context = self::context( $appData );

			if( $content === '' ) {

				self::_linkSaid( $appData, 'words', $context, '' );
				return '';
			}

			if( ( $appData[self::LINKING] ?? false ) === true )
				return self::renderSource( $appData, $content, $context, false );

			// A source begins with ~, / or . - a link with no word at all goes to the start page. Any other first word is a target that was meant and is none - a path
			// without its slash, a name - and never the start page: the words stand without a link, and the log says so
			$first = is_string( $args[0] ?? null ) === true ? $args[0] : '';
			$written = $first !== '' && strpbrk( $first[0], '~./' ) !== false ? $first : null;
			$target = $written === null ? ( isset( $args[0] ) === true ? null : [ '/', '' ] ) : self::linkPath( $appData, $written );

			if( $target === null ) {

				self::_linkSaid( $appData, 'target', $context, $first );
				return self::renderSource( $appData, $content, $context, false );
			}

			$appData[self::LINKING] = true;

			try {
				$inner = self::renderSource( $appData, $content, $context, false );
			}
			finally {
				unset( $appData[self::LINKING] );
			}

			if( trim( $inner ) === '' ) {

				self::_linkSaid( $appData, 'words', $context, '' );
				return '';
			}

			$attributes = [];

			foreach( self::LINK_ATTRIBUTES as $name ) {

				$value = is_string( $args[$name] ?? null ) === true ? trim( html_entity_decode( $args[$name], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';

				if( $value !== '' && ( $name !== 'target' || in_array( $value, self::LINK_TARGETS, true ) === true ) )
					$attributes[$name] = $value;
			}

			// A page that is opened in a window of its own has no hold on the page that opened it. rel is a list of words, divided at any blank
			if( ( $attributes['target'] ?? '' ) === '_blank' && in_array( 'noopener', preg_split( '/\s+/', strtolower( $attributes['rel'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [], true ) === false )
				$attributes['rel'] = trim( ( $attributes['rel'] ?? '' ). ' noopener' );

			// The page is the path, and only an address with no query and no anchor is the page: [link /list?page=2] is one of three links of a pager
			$tag = '<a href="'. \Nino\Components::escape( rtrim( \Nino\Filesystem::getDir( $appData ), '/' ). $target[0]. $target[1] ). '"'. ( $target[1] === '' && \Nino\Http::isShown( $appData, $target[0] ) === true ? ' aria-current="page"' : '' );

			foreach( self::LINK_ATTRIBUTES as $name )
				if( isset( $attributes[$name] ) === true )
					$tag .= ' '. $name. '="'. \Nino\Components::escape( $attributes[$name] ). '"';

			return $tag. '>'. $inner. '</a>';
		}

		/**
		 *	The path of the site a [link] goes to, from what is written as its source
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$written			The source with its fills put in
		 *
		 *	@return 	array|null								[ the path as the routes write it, what follows it: '?query', '#anchor', both or '' ]; null for a target that is none
		 */
		public static function linkPath( array &$appData, string $written ): ?array {

			// The key of a text is its text; any other source is what it is written as. Both are read with their entities, as a stored text has them
			$text = $written !== '' && $written[0] === '/' ? self::resolveTextfill( $appData, $written ) : null;
			$path = html_entity_decode( $text === null ? $written : trim( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if( strlen( $path ) > self::MAX_LINK_BYTES || \Nino\Http::isSitePath( $path ) === false || preg_match( self::LINK_PATH, $path ) !== 1 || preg_match( self::LINK_CLIMB, $path ) === 1 )
				return null;

			$cut = strcspn( $path, '?#' );

			return [ substr( $path, 0, $cut ), substr( $path, $cut ) ];
		}

		/**
		 *	Say once for a request that a [link] was written wrong: a target that is none, or no words. What stands in the line is the template the
		 *	call stands in and a target cut to 40 characters, every one that is not a printable ASCII character a '?': the target is what a
		 *	person typed, as long and as strange as they like
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$what					'target' or 'words'
		 *	@param		array			$context			See context()
		 *	@param		string		$written			The target as it was written
		 *
		 *	@return 	void
		 */
		private static function _linkSaid( array &$appData, string $what, array $context, string $written ): void {

			if( isset( $appData[self::LINKING. '/said'][$what] ) === true )
				return;

			$appData[self::LINKING. '/said'][$what] = true;
			$where = $context['template'] === '' ? 'a page' : 'the template "'. preg_replace( '/[^\x20-\x7E]/', '?', substr( $context['template'], 0, 60 ) ). '"';

			if( $what === 'target' )
				trigger_error( 'Html::doLinkShortcode(): the [link] in '. $where. ' has no path of the site as its target ("'. preg_replace( '/[^\x20-\x7E]/', '?', substr( $written, 0, 40 ) ). '"); its words stand without a link. The link to the start page is [link]...[/link]', E_USER_NOTICE );
			else
				trigger_error( 'Html::doLinkShortcode(): the [link] in '. $where. ' has no words to draw, so nothing is drawn. A lone slash ends a leaf of the notation: [link /] is no link to the start page, which is [link]...[/link]', E_USER_NOTICE );
		}

		/**
		 *	Render a piece of html+ the way a page is rendered: read once into a
		 *	tree (\Nino\Markup) and drawn from it (renderSource()), then the
		 *	callbacks of '/nino/html/render' are handed the result - once for a
		 *	page, whatever it holds. What a shortcode answers is finished: it is not
		 *	read again, and the value of a fill is put into the page as it is and is
		 *	never read as a call
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$html				html+, eg. the body of a route
		 *
		 *	@return 	string							The html with every fill and shortcode resolved
		 */
		public static function renderHtml( array &$appData, string $html ): string {

			$html = self::renderSource( $appData, $html );

			$html = \Nino\Callbacks::doCallbacks( $appData, '/nino/html/render', $html );

			return $html;
		}

		/**
		 *	Draw a piece of html+ and nothing else: read into a tree - once for a
		 *	request and a text, kept under its sha1 - and drawn by
		 *	\Nino\Components::render() with the context it is given. What a
		 *	shortcode answers is never a source: a shortcode that has a template of
		 *	its own to draw (a loop, an included file, the lines of a menu) draws it
		 *	with this, with the context that context() gives it, and answers
		 *	the finished html.
		 *
		 *	Sources that stand inside one another - a template that includes the
		 *	next - may be MAX_SOURCE_DEPTH deep: one more draws nothing and says so
		 *	once in a request (E_USER_WARNING), which is what stops a template that
		 *	includes itself.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source				html+
		 *	@param		array			$context			See \Nino\Components; 'fills' is [ '[[token]]' => text ] for the tokens of a loop
		 *	@param		bool			$keep					false for a text that is made for one drawing - the cell of one element - and read by nobody twice: its tree is not kept
		 *
		 *	@return 	string
		 */
		public static function renderSource( array &$appData, string $source, array $context = [], bool $keep = true ): string {

			if( $source === '' )
				return '';

			$depth = self::_enter( $appData );

			if( $depth === null )
				return '';

			try {
				return \Nino\Components::render( $appData, self::_tree( $appData, $source, $keep ), $context );
			}
			finally {
				$appData[self::DEPTH] = $depth;
			}
		}

		/**
		 *	Draw a template file: its tree is the one kept in a php file of its own from the last request that read it
		 *	(fileTree()), so that a request that finds the file as it was does not open it. Drawn as renderSource()
		 *	draws, with the same depth and the same context. The text of a file the tree is not kept for - a route's
		 *	body, the content of a call - has no file and goes through renderSource().
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$file					A virtual path, eg. '/templates/page-home.tpl'
		 *	@param		array			$context			See renderSource()
		 *
		 *	@return 	string										'' for a file that is not there or has no text
		 */
		public static function renderFile( array &$appData, string $file, array $context = [] ): string {

			$depth = self::_enter( $appData );

			if( $depth === null )
				return '';

			try {
				return \Nino\Components::render( $appData, self::fileTree( $appData, $file ), $context );
			}
			finally {
				$appData[self::DEPTH] = $depth;
			}
		}

		/**
		 *	One level deeper for renderSource() and renderFile(), or none where the sources stand too deep in one another
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	int|null									The depth to put back when the drawing is done, null where nothing is to be drawn
		 */
		private static function _enter( array &$appData ): ?int {

			$depth = (int) ( $appData[self::DEPTH] ?? 0 );

			if( $depth > self::MAX_SOURCE_DEPTH ) {

				if( ( $appData[self::DEPTH. '/said'] ?? false ) === false ) {

					$appData[self::DEPTH. '/said'] = true;
					trigger_error( 'Html::renderSource(): sources stand '. self::MAX_SOURCE_DEPTH. ' deep in one another - a template that includes itself? - and the next one is not drawn', E_USER_WARNING );
				}

				return null;
			}

			$appData[self::DEPTH] = $depth + 1;

			return $depth;
		}

		/**
		 *	The context of the call that is being drawn: where a shortcode stands when
		 *	its callback runs - the template, the scope, the place, the root, the element and
		 *	the tokens of a loop it is in, and how deep - so that what it draws itself
		 *	with renderSource() is drawn in the same place
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array
		 */
		public static function context( array &$appData ): array {

			return (array) ( $appData[self::CONTEXT] ?? [ 'template' => '', 'scope' => '', 'place' => 'page', 'root' => '', 'element' => null, 'fills' => [], 'depth' => 0 ] );
		}

		/**
		 *	The tree of a source, read once in a request as renderSource() reads it - with the same names, and kept in
		 *	the same place unless $keep says not - for a shortcode that draws part of what it holds and has to look at
		 *	the nodes first: a card sorts its children. What the nodes are drawn with is \Nino\Components::render()
		 *	and the context of the call (context()); they are the nodes of the source's own text, so drawing them
		 *	reads nothing that was not written in it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source				html+
		 *	@param		bool			$keep					false where the tree is not to be kept for the request; the content a call was just handed is answered from the nodes it was made of
		 *
		 *	@return 	array										The nodes, as \Nino\Markup::parse() answers them
		 */
		public static function tree( array &$appData, string $source, bool $keep = true ): array {

			if( $source === '' )
				return [];

			// The content of the call that is being drawn, as the call was handed it: the nodes it was written from
			if( is_array( $appData[self::NODES] ?? null ) === true && $appData[self::NODES][0] === $source )
				return $appData[self::NODES][1];

			return self::_tree( $appData, $source, $keep );
		}

		/**
		 *	The names \Nino\Markup is told about, and the trees read so far - made again
		 *	when a shortcode or a component was registered since
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void										Leaves [ 'version' => ..., 'stand' => ..., 'containers' => name => bool, 'trees' => sha1 => [ nodes, notes ], 'files' => name => [ nodes, notes ] ] in the app data
		 */
		private static function _cache( array &$appData ): void {

			// The version of the register is kept in $appData once it is worked out, and unset where a component is registered
			if( is_string( $appData[self::CACHE]['version'] ?? null ) === true && ( $appData[\Nino\Components::VERSION] ?? null ) === $appData[self::CACHE]['version'] )
				return;

			$version = \Nino\Components::version( $appData );

			if( ( $appData[self::CACHE]['version'] ?? null ) === $version )
				return;

			$containers = \Nino\Components::containers( $appData );

			// A name that was registered without saying: a container exactly if its end stands in the document
			foreach( (array) ( $appData['./nino/html/shortcodes'] ?? [] ) as $name => $container )
				if( is_bool( $container ) === true && isset( $containers[$name] ) === false )
					$containers[(string) $name] = $container;

			// What a tree depends on is which names are containers, leaves or either: the register and the shortcodes
			// without a schema say it together. The stand is what a tree kept in a file is compared with, and the
			// version of the kernel is in it, since the grammar is the kernel's
			$stand = $containers;
			ksort( $stand );

			$appData[self::CACHE] = [ 'version' => $version, 'stand' => sha1( \Nino\VERSION. serialize( $stand ) ), 'containers' => $containers, 'trees' => [], 'files' => [] ];
		}

		/**
		 *	The tree of a source, read once in a request
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source
		 *
		 *	@return 	array
		 */
		private static function _tree( array &$appData, string $source, bool $keep ): array {

			// Made ready here; what it answers is not held in a variable of this function, which would make a copy of every tree kept at each one added
			self::_cache( $appData );
			$key = sha1( $source );

			if( isset( $appData[self::CACHE]['trees'][$key] ) === true )
				return $appData[self::CACHE]['trees'][$key][0];

			$notes = [];
			$tree = self::_read( $appData, $source, $notes );

			// The request keeps a number of trees and no more: a loop that draws a text of its own for each element would
			// otherwise keep a tree for each. A source past that is read and drawn as often as it comes
			if( $keep === true && count( $appData[self::CACHE]['trees'] ) < self::MAX_TREES )
				$appData[self::CACHE]['trees'][$key] = [ $tree, $notes ];

			return $tree;
		}

		/**
		 *	Read a source with the names the request knows
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source
		 *	@param		array			&$notes				(reference) What the read says about the text
		 *
		 *	@return 	array
		 */
		private static function _read( array &$appData, string $source, array &$notes ): array {

			$tree = \Nino\Markup::parse( $source, $appData[self::CACHE]['containers'], $notes );
			self::_said( $appData, $notes, strlen( $source ) );

			return $tree;
		}

		/**
		 *	What the log hears of a read: a document that was not read at all is the one thing worth it, since the page is
		 *	one text then. Once for a request and a kind
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$notes
		 *	@param		int				$length				Bytes of the source
		 *
		 *	@return 	void
		 */
		private static function _said( array &$appData, array $notes, int $length ): void {

			foreach( $notes as $note )
				if( in_array( $note['code'], [ 'pattern', 'limit' ], true ) === true && ( $appData[self::CACHE. '/said'][$note['code']] ?? false ) === false ) {

					$appData[self::CACHE. '/said'][$note['code']] = true;
					trigger_error( 'Html::renderSource(): a source of '. $length. ' bytes is not read for its calls ('. $note['code']. '); it is drawn as the text it is', E_USER_WARNING );
				}
		}

		/**
		 *	The tree of a template file: the one kept in a php file from the last read where the file is as it was then,
		 *	else read and kept. A file is looked at once in a request.
		 *
		 *	The file is as it was where its size and its modification time are, and the stand of the names the reader is
		 *	told about (a component or a shortcode that came or went, an update of the kernel) is the one the tree was
		 *	read with: then the template is not opened. That is the limit of the comparison, and it is the one every
		 *	cache of the kernel has - a text of the same size written within the second of the one before it, by a tool
		 *	that does not set the time, is not seen until the file changes again or the folder is emptied. Where only
		 *	the time or the size differ, the text is read and its sha256 compared: a file that was touched is not read
		 *	again, and a tree is made only for a text that is new.
		 *
		 *	What is kept is nothing the request needed: a folder that cannot be written, a disk that is full, a file in it
		 *	that is not the shape of one - none of it is more than a tree that is made again, and none is said on the
		 *	page. The switch '/nino/markup/cache' turns it off: the file is read as often as it is asked for, and nothing
		 *	is written.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$file					A virtual path, eg. '/templates/page-home.tpl'
		 *
		 *	@return 	array										The nodes, as \Nino\Markup::parse() answers them; [] for a file that is not there or has no text
		 */
		public static function fileTree( array &$appData, string $file ): array {

			self::_cache( $appData );

			$name = (string) preg_replace( '#/+#', '/', '/'. $file );

			if( isset( $appData[self::CACHE]['files'][$name] ) === true )
				return $appData[self::CACHE]['files'][$name][0];

			$path = \Nino\Filesystem::path( $appData, $name );

			if( $path === '' )
				return [];

			clearstatcache( true, $path );
			$stat = @stat( $path );

			if( $stat === false || is_file( $path ) === false )
				return [];

			$on = ( $appData[self::TREES_SWITCH] ?? true ) !== false;
			$stored = ( $on === true ) ? self::_stored( $appData, $name ) : null;
			$stand = $appData[self::CACHE]['stand'];
			$tree = null;
			$notes = [];

			if( $stored !== null && $stored['registry'] === $stand && $stored['mtime'] === $stat['mtime'] && $stored['size'] === $stat['size'] ) {

				$tree = $stored['tree'];
				$notes = $stored['notes'];
				self::_said( $appData, $notes, $stat['size'] );
			}
			else {

				$source = @file_get_contents( $path );

				if( is_string( $source ) === false || $source === '' )
					return [];

				$hash = hash( 'sha256', $source );

				if( $stored !== null && $stored['registry'] === $stand && $stored['source'] === $hash ) {

					$tree = $stored['tree'];
					$notes = $stored['notes'];
					self::_said( $appData, $notes, strlen( $source ) );
				}
				else
					$tree = self::_read( $appData, $source, $notes );

				if( $on === true ) {

					$kept = self::TREES. '/'. sha1( $name ). '.php';

					// The write is atomic, and takes no lock: two requests that write the same file write the same tree.
					// Nothing of it is held in the memory of the request
					\Nino\Filesystem::putFileContent( $appData, $kept, [ 'source' => $hash, 'registry' => $stand, 'mtime' => $stat['mtime'], 'size' => $stat['size'], 'tree' => $tree, 'notes' => $notes ], true );
					unset( $appData['./nino/filesystem/cache'][$kept] );
				}
			}

			if( count( $appData[self::CACHE]['files'] ) < self::MAX_TREES )
				$appData[self::CACHE]['files'][$name] = [ $tree, $notes ];

			return $tree;
		}

		/**
		 *	The tree a file was kept as, if what is in the file is one. The file is php that the kernel wrote from
		 *	var_export() of an array of text, numbers and lists; what is found where it should be - nothing, text, another
		 *	array, a file that does not parse, one that says something - is no tree and is written over. Whatever the
		 *	file prints is dropped
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The virtual path of the template
		 *
		 *	@return 	array|null								[ 'source' => ..., 'registry' => ..., 'mtime' => ..., 'size' => ..., 'tree' => ..., 'notes' => ... ]
		 */
		private static function _stored( array &$appData, string $name ): ?array {

			$path = \Nino\Filesystem::path( $appData, self::TREES. '/'. sha1( $name ). '.php' );

			if( $path === '' || is_file( $path ) === false )
				return null;

			ob_start();

			try {
				$value = ( static fn( string $path ): mixed => @include $path )( $path );
			}
			catch( \Throwable ) {
				$value = null;
			}
			finally {
				ob_end_clean();
			}

			if( is_array( $value ) === false || array_keys( $value ) !== [ 'source', 'registry', 'mtime', 'size', 'tree', 'notes' ]
				|| is_string( $value['source'] ) === false || is_string( $value['registry'] ) === false
				|| is_int( $value['mtime'] ) === false || is_int( $value['size'] ) === false
				|| is_array( $value['tree'] ) === false || is_array( $value['notes'] ) === false )
				return null;

			foreach( $value['tree'] as $node )
				if( is_array( $node ) === false )
					return null;

			return $value;
		}

		/**
		 *	Forget every tree that is kept of a template file and every schema the register keeps of the components
		 *	a feature brings (\Nino\Features::REGISTER), and the file of the blocks (\Nino\Blocks::CACHE): the folders are emptied and the files a request has looked
		 *	at are looked at again. Where the page cache is dropped and where a feature is switched on, off or updated.
		 *	Nothing depends on it for being right - a tree that is out of date is not taken - it is the tidying
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function dropTrees( array &$appData ): void {

			\Nino\Filesystem::removeDir( \Nino\Filesystem::path( $appData, self::TREES ) );
			\Nino\Filesystem::removeDir( \Nino\Filesystem::path( $appData, \Nino\Features::REGISTER ) );
			@unlink( \Nino\Filesystem::path( $appData, \Nino\Blocks::CACHE ) );

			if( isset( $appData[self::CACHE]['files'] ) === true )
				$appData[self::CACHE]['files'] = [];
		}

		/**
		 *	The value of one fill in the current language as the fills hold it -
		 *	the fills inside it are not resolved (resolveTextfill() does that) -
		 *	and '' for a key with no value.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$fill				The key without brackets, eg. '/project/company/contact/email'
		 *
		 *	@return 	string							'' for a key with no value
		 */
		public static function renderTextfill( array &$appData, string $fill ): string {

			$fills = self::getFills( $appData );

			return $fills[ '[['. $fill. ']]'] ?? '';
		}

		/**
		 *	What [[<key>]] would put into a page here, in the current language:
		 *	the value of the key with every fill inside it resolved - the same
		 *	passes _renderFills() makes, at most ten - and nothing else. No
		 *	shortcode is run and nothing is escaped; that is the caller's
		 *	business, since it knows where the value is going. Where renderTextfill()
		 *	answers '' for a key with no value, this answers null, so a caller
		 *	can tell a key nobody wrote from one that is empty - [json] and
		 *	Modules\Legal's placeholders both ask it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key without brackets, eg. '/project/company/contact/email'
		 *
		 *	@return 	string|null							The resolved value, null for a key with no value
		 */
		public static function resolveTextfill( array &$appData, string $key ): ?string {

			$fills = self::getFills( $appData );
			$value = $fills[ '[['. $key. ']]'] ?? null;

			return is_string( $value ) === true ? self::_renderFills( $appData, $value ) : null;
		}

		/**
		 *	Put a file into one of the bundles of the site, once, in the one order
		 *	every bundle has: the files of the kernel ('/_nino/...') first, then what
		 *	features and modules add, in the order they add it, and the project's
		 *	own files last - the ones below '/assets/' (private/assets/), theme.css
		 *	and style.css among them, in the order the list holds them. So a rule of
		 *	the theme or of the project overrules a rule of a feature of the same
		 *	weight, and a rule of a feature overrules one of the kernel's.
		 *
		 *	A file of the project is added at the end. Any other file goes in front
		 *	of the first file of the project that stands after the last file of the
		 *	kernel in the list, and at the end of a bundle that has no such file. A
		 *	file the list holds already is not added again, and the list that
		 *	config.php holds is never reordered.
		 *
		 *	A file is the file \Nino\Filesystem::path() resolves its path to, so
		 *	'/assets/x.css', '/private/assets/x.css', 'assets/x.css' and
		 *	'//assets/x.css' are one file, one of the project, and stand once. Paths
		 *	are compared as they resolve, letter for letter: write a path in the
		 *	case of its directory. The whole name of a directory counts, never the
		 *	beginning of one ('/private/assetsx/a.css' is no file of the project).
		 *
		 *	The [assets] shortcode of a template builds a bundle from its list; a
		 *	feature's manifest key 'assets' does this at every boot for the files it
		 *	names (see \Nino\Features::registerAssets()), and a feature that wants
		 *	another bundle calls this in its init().
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$library			The bundle, named by the file it is written to: '/.cache/style.css' or '/.cache/script.js'
		 *	@param		string		$assetfile			The project-relative path of the file, eg. '/features/Hello/assets/hello.css'
		 *
		 *	@return 	void
		 */
		public static function addAsset( array &$appData, string $library, string $assetfile ): void {

			// What is no string in a list a person wrote names no file: it is left out, as the bundle leaves it out
			$files	= array_values( array_filter( (array) ( $appData['/nino/html/assets'][$library] ?? [] ), 'is_string' ) );
			$new		= self::_assetPath( $appData, $assetfile );

			// Each path of the list is resolved once: this runs for every file of every feature at every boot
			$paths = [];
			foreach( $files as $index => $file )
				$paths[$index] = self::_assetPath( $appData, $file );

			foreach( $files as $index => $file )
				if( $file === $assetfile || ( $new !== '' && $paths[$index] === $new ) ) {
					$appData['/nino/html/assets'][$library] = $files;
					return;
				}

			$position	= count( $files );
			$project	= \Nino\Filesystem::path( $appData, '/assets' ). '/';

			if( $new === '' || str_starts_with( $new, $project ) === false ) {

				// After the last file of the kernel, the first file of the project
				$kernel			= \Nino\Filesystem::path( $appData, '/_nino' ). '/';
				$lastKernel	= -1;
				foreach( $paths as $index => $path )
					if( $path !== '' && str_starts_with( $path, $kernel ) === true )
						$lastKernel = $index;

				for( $index = $lastKernel + 1; $index < count( $files ); $index++ )
					if( $paths[$index] !== '' && str_starts_with( $paths[$index], $project ) === true ) {
						$position = $index;
						break;
					}
			}

			array_splice( $files, $position, 0, [ $assetfile ] );
			$appData['/nino/html/assets'][$library] = $files;
		}

		/**
		 *	The file a path in a bundle's list is: the absolute path the file
		 *	system resolves it to, '' for a path it refuses ('..', a NUL byte)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$assetfile			A path of a bundle's list
		 *
		 *	@return 	string
		 */
		private static function _assetPath( array &$appData, string $assetfile ): string {

			if( $assetfile === '' || str_contains( $assetfile, '..' ) === true || str_contains( $assetfile, "\0" ) === true )
				return '';

			return \Nino\Filesystem::path( $appData, $assetfile );
		}

		/**
		 *	Register a shortcode: [name] in html+ calls the callback with the app
		 *	data and the arguments, and what the callback answers takes the place
		 *	of the shortcode and is finished: nobody reads it again, so what it
		 *	holds is never a call or a fill. A named argument (name="value") is
		 *	$args['name'], the source - the first word, when it begins with ~, / or . -
		 *	is $args[0], a bare word is a list entry after it, and what stands between
		 *	[name] and [/name] is $args['content'], as the source text it was written
		 *	in. The textfills of the page that stand in the source and in a value are put
		 *	in before the callback is called, as a page has always had them. A callback
		 *	that answers something that is no string renders nothing, and one that has
		 *	html+ of its own to draw - a template it includes, the content it loops -
		 *	draws it with renderSource() and answers the result.
		 *
		 *	The callback is registered under '/nino/html/shortcode/<name>' (see
		 *	\Nino\Callbacks::registerCallback()), so a second registration under
		 *	the same name does not replace the first but is handed its answer as
		 *	the arguments. A component with a schema is registered through
		 *	\Nino\Components, a feature's plain shortcode through
		 *	\Nino\Feature::shortcode().
		 *
		 *	$container tells the reader whether the name has an end: true, a
		 *	container, whose [/name] is needed; false, a leaf, which never has one;
		 *	null, which a name that may be both says, a container in the documents
		 *	where its end stands - [image] is a leaf in a page and a container in the
		 *	head of it. A document that has both forms of a name writes the leaf
		 *	[name ... /].
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$shortcode			The name, as it is written between the brackets
		 *	@param		mixed		$callback			( array &$appData, array &$args ): string
		 *	@param		bool|null	$container			true a container, false a leaf, null: a container where its end is in the document
		 *
		 *	@return 	void
		 */
		public static function addShortcode( array &$appData, string $shortcode, mixed $callback, ?bool $container = null ): void {

			// A name that is a component of the register already: the register draws it, a shortcode
			// of the same name is never asked - said in the log with both registrants. (The names of
			// the register are read as they stand: components() asks the methods an attribute's
			// options may name, and a registration is no time for that)
			if( isset( $appData[\Nino\Components::REGISTRY][$shortcode] ) === true )
				trigger_error( 'Html::addShortcode(): "'. $shortcode. '" is a component of '. ( $appData[\Nino\Components::OWNERS]['names'][$shortcode] ?? 'the register' )
					. ' already; the shortcode of '. ( \Nino\Callbacks::owner( $callback ) ?? 'a function' ). ' is never drawn', E_USER_WARNING );

			// Add shortcode in appData, and let the reader be told again
			$appData['./nino/html/shortcodes'][$shortcode] = $container;
			unset( $appData[self::CACHE] );

			// Add callback
			\Nino\Callbacks::registerCallback( $appData, '/nino/html/shortcode/'. $shortcode, $callback );
		}

		/**
		 *	The shortcodes registered so far, by name - read only
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										The names, in registration order
		 */
		public static function shortcodes( array &$appData ): array {

			return array_map( 'strval', array_keys( (array) ( $appData['./nino/html/shortcodes'] ?? [] ) ) );
		}

		/**
		 *	Add fills for the length of this request: key => value, the key
		 *	written with or without its brackets. They are merged over the text
		 *	files by getFills() and belong to the language they were added for;
		 *	those added for '*' belong to none and win over every language's. The
		 *	text files are not touched, and a language the site does not have
		 *	takes nothing. removeFill() takes one out again.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$fills				'/newsletter/link/confirm' => value, ...
		 *	@param		string		$locale				The language; '' for the current one, '*' for the fills that belong to none
		 *
		 *	@return 	void
		 */
		public static function addFills( array &$appData, array $fills, string $locale = ''  ): void {

			// Check locale
			if( $locale === '' )
				$locale = \Nino\Locales::getCurrentLocale( $appData );
			else if( $locale !== '*' && \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				return;

			$appData['./nino/html/fills'][$locale] = $appData['./nino/html/fills'][$locale] ?? [];

			foreach( $fills as $fillKey => $fillValue )
				$appData['./nino/html/fills'][$locale]['[['. trim( $fillKey, '[[]]' ). ']]'] = $fillValue;

			self::_forget( $appData, $locale );
		}

		/**
		 *	Drop the table getFills() kept for a language - for '*' the one of every language, since what belongs to
		 *	no language is in all of them. The text files' own layer stays: it is not what changed
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				A language of the site, or '*'
		 *
		 *	@return 	void
		 */
		private static function _forget( array &$appData, string $locale ): void {

			if( $locale !== '*' ) {
				unset( $appData[self::FILE_CACHE][$locale]['table'] );
				return;
			}

			foreach( array_keys( (array) ( $appData[self::FILE_CACHE] ?? [] ) ) as $kept )
				unset( $appData[self::FILE_CACHE][$kept]['table'] );
		}

		/**
		 *	Take one fill that addFills() added back out - the counterpart of it
		 *	for a key, for a fill that is there for the length of one piece of
		 *	work (a mail rendered with a link in it) and must not stay for the
		 *	rest of the request. The key is spelled as addFills() spells it, with
		 *	or without its brackets, and the language is checked as addFills()
		 *	checks it: '*' is the bucket of the fills that belong to no language,
		 *	'' the current language, and a language the site does not have is
		 *	nothing to take anything out of. A key that is not there is not an
		 *	error. The text files are not touched: this is the fills of the
		 *	running request.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key, eg. '/newsletter/link/confirm'
		 *	@param		string		$locale				The language the fill was added for; '*' for the bucket of the fills that belong to none, '' for the current language
		 *
		 *	@return 	void
		 */
		public static function removeFill( array &$appData, string $key, string $locale = '*' ): void {

			// Check locale
			if( $locale === '' )
				$locale = \Nino\Locales::getCurrentLocale( $appData );
			else if( $locale !== '*' && \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				return;

			unset( $appData['./nino/html/fills'][$locale]['[['. trim( $key, '[[]]' ). ']]'] );

			self::_forget( $appData, $locale );
		}

		// The fills the kernel registers at runtime rather than reading from a
		// text file, stated once, here: bootFills() at the start of every
		// request, before the response round (the mail templates Modules\Form
		// and Newsletter render in that window need /nino/public), and
		// requestFills() once the response is known - by \Nino\request(),
		// and again by Modules\Maintenance, whose page wears the site's
		// header. runtimeFillKeys() is the same list by name, for whoever has
		// to know which placeholders never get a text value: the Text panel's
		// scan for missing keys used to keep its own copy of it, one short
		public static function bootFills( array &$appData ): array {
			return [
				'[[/nino/dir]]'					=> \Nino\Filesystem::getDir( $appData ),
				'[[/nino/public]]'			=> \Nino\Filesystem::getPublicDir( $appData ),
				'[[/nino/date/year]]'				=> date('Y'),
				'[[/nino/favicon/stamp]]'		=> (string) \Nino\Images::faviconStamp( $appData ),
				'[[/nino/favicon/svg]]'			=> \Nino\Images::faviconSvgLink( $appData ),
			];
		}

		public static function requestFills( array $request, string $userMail ): array {
			$responseUri = (string) ( $request['/nino/http/response']['uri'] ?? '' );
			return [
				'[[/nino/http/request/uri]]'				=> (string) ( $request['/nino/http/request']['uri'] ?? '' ),
				'[[/nino/http/response/uri]]'				=> $responseUri,
				'[[/nino/http/response/uri/clean]]'	=> str_replace( '/', '_', $responseUri ),
				'[[/nino/http/response/locale]]'		=> (string) ( $request['/nino/http/response']['locale'] ?? '' ),
				'[[/nino/auth/user]]'								=> $userMail,
			];
		}

		public static function runtimeFillKeys( array &$appData ): array {
			return array_map( static fn( string $fill ): string => trim( $fill, '[]' ), array_keys( self::bootFills( $appData ) + self::requestFills( [], '' ) + [ self::LANG_FILL => '' ] ) );
		}

		public static function getAssets( array &$appData, string $library ): array {
			return $appData['/nino/html/assets'][$library] ?? [];
		}

		/**
		 *	Every fill of a language, merged the way a page reads them: the text
		 *	files (/text/global.php, then the language's own - with what the
		 *	language has no text for taken from another, see below), the fills
		 *	added at runtime for the language, and last those added for '*', so
		 *	that a fill that belongs to no language wins. The language is the
		 *	current one, or another that the code asks for - a mail in the language
		 *	of the visitor, a title in the language of the page that is listed.
		 *
		 *	A key the language has no text for - none at all, or one that is empty
		 *	as \Nino\Text::isEmpty() says, the rule of the workbench: whitespace, a
		 *	break, an empty paragraph, a tag with nothing in it, an entity of
		 *	whitespace - takes the text of the first language that has one that is
		 *	not empty by the same rule: the native one - where the site serves
		 *	it - then the other available languages in the order config.php lists
		 *	them, then the others that have a text file
		 *	(\Nino\Locales::getTextLocales()), so that a site whose only language
		 *	has no texts of a feature yet still shows the ones the file of another
		 *	has. A native language the site does not list is one of those others.
		 *	The language's own text always wins, and so do the fills added at
		 *	runtime. global.php has no languages and '*' no chain, and
		 *	/project/website/html/lang has none either (NO_FALLBACK). Where a text
		 *	came from is fillOrigin()'s answer.
		 *
		 *	The table - the fills of the text files with the ones added at runtime
		 *	laid over them - is made once for a request and a language and kept;
		 *	a write under /text/ drops it (see \Nino\Filesystem::putFileContent()),
		 *	and so does addFills() and removeFill() for the language they change,
		 *	for every language where they change '*'. The fill [[/nino/html/lang]] is
		 *	made here: the value /project/website/html/lang has in the language, else
		 *	its tag (LANG_FILL).
		 *
		 *	The language is checked as addFills() checks it: '*' is the bucket of
		 *	the fills that belong to no language, null or '' the current language,
		 *	and a language the site does not have has no fills - [] and no
		 *	warning, as addFills() takes nothing for it. The locale becomes a path
		 *	segment (/text/<locale>.php), so nothing that the site does not list
		 *	reaches the file system.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string|null	$locale				A language of the site; null for the current one
		 *
		 *	@return 	array										'[[key]]' => value
		 */
		public static function getFills( array &$appData, ?string $locale = null ): array {

			if( $locale === null || $locale === '' )
				$locale = \Nino\Locales::getCurrentLocale( $appData );
			else if( $locale !== '*' && \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				return [];

			// The table is made once for a language and kept (see FILE_CACHE): a loop that reads a key of the site in every
			// round asks for it in every round, and building it takes as long as the table is long
			if( isset( $appData[self::FILE_CACHE][$locale]['table'] ) === true )
				return $appData[self::FILE_CACHE][$locale]['table'];

			$fills = array_merge(
				self::_textFills( $appData, $locale )['fills'],
				( $appData['./nino/html/fills'][$locale] ?? [] ),
				( $appData['./nino/html/fills']['*'] ?? [] )
			);

			// '*' is no language and has no tag; a fill added at runtime under that name is the code's own
			if( $locale !== '*' && array_key_exists( self::LANG_FILL, $fills ) === false ) {

				$own = $fills[self::NO_FALLBACK] ?? null;

				$fills[self::LANG_FILL] = self::_blank( $own ) === false && is_string( $own ) === true ? $own : \Nino\Locales::languageTag( $locale );
			}

			return $appData[self::FILE_CACHE][$locale]['table'] = $fills;
		}

		/**
		 *	The language a fill's text was taken from when the language on the page
		 *	has none of its own for the key (see getFills()) - what a block that
		 *	shows it says with a lang attribute. Null where the text is the
		 *	language's own, where a fill added at runtime has the key, and where
		 *	there is no text in any language
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key without brackets, eg. '/template/page-home/welcome/title'
		 *
		 *	@return 	string|null							A locale id, eg. 'de_DE'; null for the current language's own text
		 */
		public static function fillOrigin( array &$appData, string $key ): ?string {

			$locale 	= \Nino\Locales::getCurrentLocale( $appData );
			$bracket 	= '[['. $key. ']]';

			if( isset( $appData['./nino/html/fills'][$locale][$bracket] ) === true || isset( $appData['./nino/html/fills']['*'][$bracket] ) === true )
				return null;

			return self::_textFills( $appData, $locale )['origin'][$bracket] ?? null;
		}

		/**
		 *	What the text files give a language: global.php, then the language's
		 *	own file, and for every key the file has no text for - or an empty one,
		 *	see _blank() - the text of the first language of the chain that has one
		 *	that is not empty, the chain getFills() describes. A text of another
		 *	language that is empty is never taken. Made once for a request and a
		 *	language
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				A language of the site, or '*' for global.php alone
		 *
		 *	@return 	array										[ 'fills' => '[[key]]' => value, 'origin' => '[[key]]' => the locale a fallback text is of ]
		 */
		private static function _textFills( array &$appData, string $locale ): array {

			if( isset( $appData[self::FILE_CACHE][$locale] ) === true )
				return $appData[self::FILE_CACHE][$locale];

			$global = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );

			// '*' is no language and has no file: /text/*.php would be a file with a star in its name, not a pattern
			if( $locale === '*' )
				return $appData[self::FILE_CACHE][$locale] = [ 'fills' => $global, 'origin' => [] ];

			$language = \Nino\Filesystem::getFileContent( $appData, '/text/'. $locale. '.php', [] );
			$origin 	= [];

			// The native language first where the site serves it; one it does not serve is a language that only has a file, and comes with those
			$native		= \Nino\Locales::getNativeLocale( $appData );
			$chain 		= array_diff( array_unique( array_merge( \Nino\Locales::verifyLocale( $appData, $native ) === true ? [ $native ] : [], \Nino\Locales::getAvailableLocales( $appData ), \Nino\Locales::getTextLocales( $appData ) ) ), [ $locale ] );

			foreach( $chain as $other )
				foreach( \Nino\Filesystem::getFileContent( $appData, '/text/'. $other. '.php', [] ) as $key => $value ) {

					if( self::_blank( $value ) === true || self::_blank( $language[$key] ?? null ) === false || $key === self::NO_FALLBACK )
						continue;

					$language[$key] = $value;
					$origin[$key] 	= $other;
				}

			return $appData[self::FILE_CACHE][$locale] = [ 'fills' => array_merge( $global, $language ), 'origin' => $origin ];
		}

		/**
		 *	Whether a text has nothing to say: there is none, or \Nino\Text::isEmpty()
		 *	says so - empty, whitespace, an empty paragraph, a break, an entity of
		 *	whitespace. A number or a list is a text of something
		 *
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		private static function _blank( mixed $value ): bool {

			// The rule of the fallback is the rule of the workbench: a text the Text panel and the Dashboard count as not translated
			// ('<p></p>', '<br>', '&nbsp;', which an editor leaves behind when a field is emptied) is replaced by the text of another language,
			// and one that is empty in this sense is never the text another language is given. With white space alone as the rule, the page
			// of a language whose field was emptied showed nothing while the panel said the key was still to translate (measured with a
			// request for a page whose text was '<p></p>' in its own language)
			if( $value === null )
				return true;

			if( is_string( $value ) === false )
				return false;

			// The first byte after the white space of isEmpty(): a byte of ASCII that opens no tag and no entity is text whatever follows it, so
			// that only a text that starts with '<', '&' or a byte above ASCII is read by the patterns of isEmpty(). They take about four times
			// what the rest of the table costs (4000 keys in each of three languages, measured with texts that are mostly plain)
			$lead = ltrim( $value, " \t\n\v\f\r" );

			if( $lead === '' )
				return true;

			if( strpbrk( $lead[0], '<&' ) === false && ord( $lead[0] ) < 0x80 )
				return false;

			return \Nino\Text::isEmpty( $value );
		}

		/**
		 *	The address of this website, or of one page of it, as a visitor from
		 *	elsewhere needs it - a link in a mail, the canonical address of a
		 *	page, an entry of a sitemap: 'https://' and the website's address,
		 *	with no slash at its end, and $path as it is given.
		 *
		 *	The website's address is the fill '/project/website/general/url', which
		 *	the Text panel keeps and the templates of the base unit write behind
		 *	'https://' as well (html-header.tpl). It is the address without a
		 *	scheme, and it carries the directory a project is served from:
		 *	'example.com/shop' for a site at /shop. The templates put the
		 *	project-relative path of the request behind it and never
		 *	[[/nino/dir]], so the directory has to be in the value or every
		 *	canonical link would miss it. This adds nothing of its own, and
		 *	neither does the path - which is why $path starts with a slash, or
		 *	is ''.
		 *
		 *	So the path of a file a project serves is given without the directory:
		 *	an address that has it, [[src]] of an image, would name it twice. The
		 *	content form of [image] gives its [[url]] this way - the path of the
		 *	picture's file with the directory taken off once.
		 *
		 *	A site without an address has no absolute one: the answer is '' and
		 *	the caller decides what a link without a host is worth.
		 *
		 *	The answer is offered to `/nino/html/absolute-url` as
		 *	`[ 'path' => $path, 'url' => $url ]` before it is returned; a callback
		 *	may replace `url`, eg. with the address of a path that is served
		 *	under another host. The hook is fired for a site without an address
		 *	too, then with an empty `url`.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					Starts with '/' or is '', eg. '/.newsletter/unsubscribe'
		 *
		 *	@return 	string										'https://example.com/shop/page', or '' where the website has no address
		 */
		public static function absoluteUrl( array &$appData, string $path = '' ): string {

			$url = trim( (string) self::resolveTextfill( $appData, '/project/website/general/url' ), '/' );

			$args = [ 'path' => $path, 'url' => $url === '' ? '' : 'https://'. $url. $path ];

			// Fired for a site without an address too: a module that gives
			// the path a host of its own does not need the site to have one
			\Nino\Callbacks::doCallbacks( $appData, '/nino/html/absolute-url', $args );

			return is_string( $args['url'] ?? null ) === true ? $args['url'] : '';
		}

		private static function _renderFills( array &$appData, string $html ): string {

			if( substr_count( $html, '[[' ) === 0 )
				return $html;

			$fills			= self::getFills( $appData );
			$fillKeys		= array_keys( $fills );
			$fillValues	= array_values( $fills );

			// Comparing the rendered string itself (not just its '[[' count)
			// catches fill values that reference another fill of their own
			// (eg. /module/form/subject/owner containing
			// [[/project/website/general/url]]) - a same-count swap would
			// otherwise look "stable" after one pass.
			// The pass cap guards against a fill value that references
			// itself (possible via the Text panel, not just the
			// developer-authored defaults).
			for( $pass = 0; $pass < 10; $pass++ ) {

				$rendered = str_replace( $fillKeys, $fillValues, $html );

				if( $rendered === $html )
					break;

				$html = $rendered;

				// Nothing left that could match, so the pass that would prove
				// it is not run. str_replace() with an array of needles walks
				// the document once per needle - a project with a few hundred
				// fills therefore paid that many scans purely to discover that
				// the first pass had been the final one. This is one scan for
				// two characters.
				// The comparison above still decides the rest: a value that
				// carries a fill of its own leaves '[[' standing, and a
				// same-count swap - which is why the loop compares the string
				// rather than counting - is caught by it as before
				if( substr_count( $html, '[[' ) === 0 )
					break;
			}

			return $html;
		}

		/**
		 *	Call the shortcode a call of a tree names, as \Nino\Components draws a name that has no
		 *	schema: the callbacks of '/nino/html/shortcode/<name>' with the arguments of the call,
		 *	and what they answer is the end of it. Null where the name is no shortcode either
		 *
		 *	The arguments are what the callbacks have always been handed (see addShortcode()): the
		 *	source as entry 0, a switch as the next entry, name="value" under its name, and for a
		 *	container 'content', the source text of what it holds - \Nino\Markup::write() of its
		 *	children, which is the text they were written in where that was the one form the
		 *	notation has, and nothing where it holds nothing. The fills of the site that stand in
		 *	the source and in a value, and the tokens of the loop the call stands in, are put in
		 *	first, as they were when the fills were read before the shortcodes: a value that is put
		 *	in is a part of the argument and is read by nobody. The content keeps its fills, which
		 *	are nodes of the tree for whoever draws it.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$node					A call: n, s, a, c
		 *	@param		array			$context			Whole: all keys of \Nino\Components::render() and 'fills'
		 *
		 *	@return 	string|null							The html, null for a name that is no shortcode
		 */
		public static function drawShortcode( array &$appData, array $node, array $context ): ?string {

			$name = (string) ( $node['n'] ?? '' );

			if( array_key_exists( $name, (array) ( $appData['./nino/html/shortcodes'] ?? [] ) ) === false )
				return null;

			// A call that reads its argument as it is written has no fill put into it (see LITERAL)
			$args = self::_arguments( $appData, $node, in_array( $name, self::LITERAL, true ) === true ? null : $context );

			// The content a call is handed is the text of its children, which the tree of the call has as nodes already: tree()
			// answers them for the same text, and a callback that asks for the tree of its content does not read it again
			$outer = $appData[self::NODES] ?? null;
			$appData[self::NODES] = isset( $args['content'] ) === true && is_array( $node['c'] ?? null ) === true ? [ $args['content'], $node['c'] ] : null;

			// What the callback draws of its own is not a tree that has positions: its sources are not traced, unless it
			// says where it draws a file (\Nino\Modules\Template does)
			$previous = $appData[self::CONTEXT] ?? null;
			$appData[self::CONTEXT] = ( $context['trace'] ?? false ) === true ? [ 'path' => null ] + $context : $context;

			try {
				$value = \Nino\Callbacks::doCallbacks( $appData, '/nino/html/shortcode/'. $name, $args );
			}
			finally {

				$appData[self::NODES] = $outer;

				if( $previous === null )
					unset( $appData[self::CONTEXT] );
				else
					$appData[self::CONTEXT] = $previous;
			}

			return is_string( $value ) === true ? $value : '';
		}

		/**
		 *	The arguments of a call as its callback gets them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$node					A call
		 *	@param		array|null	$context			The context whose fills are put in, null: none are put in (a scan reads the source as it stands)
		 *
		 *	@return 	array
		 */
		private static function _arguments( array &$appData, array $node, ?array $context ): array {

			$args = [];
			$put = static fn( string $text ): string => $context === null ? $text : self::putFills( $appData, $text, $context );

			if( is_string( $node['s'] ?? null ) === true && $node['s'] !== '' )
				$args[] = $put( $node['s'] );

			foreach( (array) ( $node['a'] ?? [] ) as $key => $value ) {

				if( $value === true )
					$args[] = (string) $key;
				// 'content' is what stands between the tags and nothing else: an attribute of that name is a value, and
				// the callbacks that draw their content would read it for calls
				else if( is_string( $value ) === true && $key !== 'content' )
					$args[(string) $key] = $put( $value );
			}

			if( is_array( $node['c'] ?? null ) === true ) {

				self::_cache( $appData );
				$content = \Nino\Markup::write( $node['c'], $appData[self::CACHE]['containers'] );

				if( $content !== '' )
					$args['content'] = $content;
			}

			return $args;
		}

		/**
		 *	The textfills of a text put in: every [[key]] that has a value, the value as it is - the text of a
		 *	value of an argument of a call, which the page has always had its fills put into before its calls
		 *	were made. A key with a slash in front is looked up in the fills of the language and resolved
		 *	(resolveTextfill(), at most ten passes), one with a fill in its name has that put in first; a key
		 *	without a slash is a token of the loop of the context. A key nobody has a value for stays
		 *	written. What is put in is read by nobody: not for fills again, and not for calls
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$text
		 *	@param		array			$context			With 'fills', [ '[[token]]' => text ], the tokens of the loops the text stands in; [] for a text that stands in none
		 *
		 *	@return 	string
		 */
		public static function putFills( array &$appData, string $text, array $context ): string {

			if( strpos( $text, '[[' ) === false )
				return $text;

			$tokens = is_array( $context['fills'] ?? null ) === true ? $context['fills'] : [];

			return (string) preg_replace_callback( '/\[\[((?:[^\[\]]++|\[\[[^\[\]]++\]\])++)\]\]/', function( array $found ) use ( &$appData, $tokens ): string {

				$key = $found[1];

				if( str_contains( $key, '[[' ) === true )
					$key = (string) preg_replace_callback( '/\[\[([^\[\]]+)\]\]/', function( array $inner ) use ( &$appData, $tokens ): string {
						return ( $inner[1][0] === '/' ? self::resolveTextfill( $appData, $inner[1] ) : ( isset( $tokens[$inner[0]] ) === true ? (string) $tokens[$inner[0]] : null ) ) ?? $inner[0];
					}, $key );

				if( $key === '' || $key[0] !== '/' )
					return isset( $tokens['[['. $key. ']]'] ) === true ? (string) $tokens['[['. $key. ']]'] : '[['. $key. ']]';

				return self::resolveTextfill( $appData, $key ) ?? '[['. $key. ']]';
			}, $text );
		}

		/**
		 *	The calls of the registered shortcodes a piece of html+ makes, found
		 *	by reading it as a page is read, and run by nobody: the nodes of the
		 *	tree and the arguments as drawShortcode() hands them to the callback,
		 *	so that what a scan of a template sees is what the page will run.
		 *	What stands between the tags of a call is read for calls as well and
		 *	they follow the call that holds them. A name nobody registered is no
		 *	call, as it is none to the page - what stands between its tags is
		 *	looked into all the same. What a fill would put into a call is not
		 *	known here: a scan reads the source as it stands. A call named in
		 *	$unread is found, and what stands between its tags is not looked
		 *	into: that call does not read it either
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$html					html+, eg. a template
		 *	@param		array			$unread				The names of the calls whose content is not read for calls
		 *
		 *	@return 	array										[ [ 'name' => 'card-text', 'args' => [ '/template/page-home/cards/one-text', 'format' => 'inline' ] ], ... ], in the order the calls stand
		 */
		public static function shortcodeCalls( array &$appData, string $html, array $unread = [] ): array {

			if( $html === '' || strpos( $html, '[' ) === false )
				return [];

			return self::_calls( $appData, self::_tree( $appData, $html, true ), $unread );
		}

		/**
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes
		 *	@param		array			$unread
		 *
		 *	@return 	array
		 */
		private static function _calls( array &$appData, array $nodes, array $unread ): array {

			$calls = [];

			foreach( $nodes as $node ) {

				if( isset( $node['n'] ) === false )
					continue;

				if( array_key_exists( (string) $node['n'], (array) ( $appData['./nino/html/shortcodes'] ?? [] ) ) === true ) {

					$calls[] = [ 'name' => (string) $node['n'], 'args' => self::_arguments( $appData, $node, null ) ];

					if( in_array( $node['n'], $unread, true ) === true )
						continue;
				}

				if( is_array( $node['c'] ?? null ) === true )
					foreach( self::_calls( $appData, $node['c'], $unread ) as $inner )
						$calls[] = $inner;
			}

			return $calls;
		}

		/**
		 *	A piece of html+ cut into what stands at its top level: the calls of the
		 *	registered shortcodes, each as the text it is written in, and the text
		 *	between and around them - a call nobody registered and a fill are text
		 *	here. The text of a part is \Nino\Markup::write() of its nodes, which is
		 *	the source where that stands in the one form the notation has (double quotes, single
		 *	spaces, the source first) and its form where it does not. The pieces put
		 *	one after the other are the html again - which is what a component that
		 *	sorts its children, a card, relies on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$html					html+, eg. the content of a call
		 *
		 *	@return 	array										[ [ 'name' => 'card-title', 'text' => '[card-title /k]' ], [ 'name' => '', 'text' => ' ' ], ... ], in the order they stand; 'name' is '' for text that is no call
		 */
		public static function shortcodeParts( array &$appData, string $html ): array {

			if( $html === '' )
				return [];

			$nodes = self::_tree( $appData, $html, true );

			// A leaf is written [name ... /] where the name is a container anywhere in the document: the same in every part
			self::_cache( $appData );
			$containers = $appData[self::CACHE]['containers'];
			$walk = static function( array $level ) use ( &$walk, &$containers ): void {

				foreach( $level as $node )
					if( isset( $node['n'] ) === true && is_array( $node['c'] ?? null ) === true ) {
						$containers[(string) $node['n']] = true;
						$walk( $node['c'] );
					}
			};
			$walk( $nodes );

			$parts = [];
			$text = [];

			foreach( $nodes as $node ) {

				if( isset( $node['n'] ) === true && array_key_exists( (string) $node['n'], (array) ( $appData['./nino/html/shortcodes'] ?? [] ) ) === true ) {

					if( $text !== [] )
						$parts[] = [ 'name' => '', 'text' => \Nino\Markup::write( $text, $containers ) ];

					$text = [];
					$parts[] = [ 'name' => (string) $node['n'], 'text' => \Nino\Markup::write( [ $node ], $containers ) ];
				}
				else
					$text[] = $node;
			}

			if( $text !== [] )
				$parts[] = [ 'name' => '', 'text' => \Nino\Markup::write( $text, $containers ) ];

			return $parts;
		}

		// Whether a value currently contains one of the allowed inline tags -
		// the last step of detectFormat() below, which is how \Nino\Text and
		// the Text Keys tab read the format of a key that names none.
		public static function containsHtml( string $value ): bool {
			return preg_match( '/<(?:'. implode( '|', self::HTML_TAGS ). ')[ >]/i', $value ) === 1;
		}

		// Which format a value is in, read from what it holds - for a value
		// nobody has named a format for (a text key without one, see
		// \Nino\Text::entries()). The widest one found wins: paragraphs and
		// lists, then line breaks, then the inline tags. Shared by every
		// domain class with a model/entry format
		public static function detectFormat( string $value ): string {

			if( preg_match( '#<(?:p|ul|ol|li)[ >/]#i', $value ) === 1 )
				return 'blocks';

			if( preg_match( '#<br[ >/]#i', $value ) === 1 )
				return 'lines';

			return self::containsHtml( $value ) ? 'inline' : 'plain';
		}

		// The format an element type's field is kept in. 'html' keeps the
		// inline tags and, with 'blocks', paragraphs and lists; 'breaks' keeps
		// the line breaks of a plain text field. Anything else is plain text.
		// A flag on a field it does not fit is ignored, not an error: a model
		// written by hand is not trusted
		public static function fieldFormat( array $field ): string {

			$isString = ( $field['type'] ?? 'string' ) === 'string';

			if( ( $field['html'] ?? false ) === true )
				return ( $isString === true && ( $field['blocks'] ?? false ) === true ) ? 'blocks' : 'inline';

			return ( $isString === true && ( $field['breaks'] ?? false ) === true ) ? 'breaks' : 'plain';
		}

		// One element field value, made safe to substitute into a template:
		// sanitized to the field's format, line breaks turned into <br> for a
		// 'breaks' field, escaped for a plain one - and then every '[' swapped
		// for its entity - a field is never read as a call, and an editor's
		// '[[...]]' or '[shortcode]' stands in the page as the text it is. The
		// one rule every renderer of a field applies, which
		// is why it is public: a feature that draws a field itself calls this
		// instead of keeping a copy
		public static function fieldValue( mixed $value, array $field ): string {

			$format = self::fieldFormat( $field );
			$value 	= strval( $value );

			if( $format === 'blocks' || $format === 'inline' )
				$safe = self::sanitizeHtml( $value, $format );
			else if( $format === 'breaks' )
				$safe = nl2br( htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ), false );
			else
				$safe = htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

			return str_replace( '[', '&#91;', $safe );
		}

		// A value that may hold the tags of a format, as the plain text it
		// reads as: every <br> and the end of every block becomes a newline.
		// strip_tags() alone glues 'Amtsgericht<br>Musterstadt' to
		// 'AmtsgerichtMusterstadt'. Nothing is removed otherwise - the caller
		// strips what is left
		public static function breaksToNewlines( string $value ): string {

			$value = (string) preg_replace( '#(?:</(?:p|div|li|ul|ol|h[1-6]|blockquote|tr|section|article)\s*>\s*)+#i', "\n", $value, -1, $blocks );
			$value = (string) preg_replace( '#<br\s*/?>#i', "\n", $value, -1, $breaks );

			// What the last block end left behind is the end of the value, not a
			// line of its own
			return $blocks + $breaks > 0 ? rtrim( $value, "\n" ) : $value;
		}

		/**
		 *	Rebuild a html value, keeping only whitelisted inline tags
		 *	(strong/em/span/code/a) one level deep and a safe href scheme on
		 *	links. Never trust the client's html: the editor's "no nesting"
		 *	toolbar rule is enforced here too, against a client that bypasses it
		 *	entirely.
		 *
		 *	$format widens what is kept. 'inline' is the tags above and nothing
		 *	else: a block that is unwrapped leaves one space where it ended, so
		 *	'<p>One.</p><p>Two.</p>' reads 'One. Two.' rather than 'One.Two.'.
		 *	'lines' adds <br>, and a newline of the text becomes one. 'blocks'
		 *	keeps paragraphs and lists: p/ul/ol at the top level, li only in a
		 *	list, the inline tags and <br> inside p/li. Every other value - plain
		 *	is not html, see \Nino\Text::sanitizeValue() - is read as 'inline'.
		 *	What comes out of any of them is stable: sanitizing it again changes
		 *	nothing
		 *
		 *	$literalBrackets is for markup that is the template's own and is drawn
		 *	after it was sanitized ([html]): a '[' or ']' the source has as a character
		 *	stays one, and every one that exists only because the parser decoded
		 *	something to one of the two characters (an entity, whatever its spelling) is
		 *	written as &#91; or &#93;, so that an editor's text, which the fills
		 *	put in with every '[' as an entity, is not read as a call when the
		 *	block is drawn
		 *
		 *	@param		string		$html				What the client sent
		 *	@param		string		$format				inline, lines or blocks
		 *	@param		bool			$literalBrackets	Keep the brackets of the source, encode the rest
		 *
		 *	@return 	string							The rebuilt value
		 */
		public static function sanitizeHtml( string $html, string $format = 'inline', bool $literalBrackets = false ): string {

			$html = self::_utf8( $html );

			// A control character has no place in what is written, and what a parser makes of one that is spelled as a
			// numeric reference - &#1;, &#x7f, &#0; - is the parser's: one version of the library drops it, one ends the
			// value of an attribute at it, one writes U+FFFD for it. So none reaches the parser, neither as the byte nor
			// as the reference; the tab, the line feed and the carriage return are none of them
			$html = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|&#(?:0*(?:[0-8]|1[124-9]|2[0-9]|3[01]|127)(?![0-9])|[xX]0*(?:[0-8bcefBCEF]|1[0-9a-fA-F]|7[fF])(?![0-9a-fA-F]));?/', '', $html ) ?? '';

			if( $literalBrackets === true ) {

				// While the parser runs, the brackets of the source are two tokens
				// drawn for this call: no entity and no byte sequence of the input
				// can spell them, so a token in the output stands for a bracket
				// the source wrote, and every bracket left is one the parser made
				$decoded = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				do {
					$open 	= "\u{E000}". bin2hex( random_bytes( 8 ) ). "\u{E000}";
					$close 	= "\u{E001}". bin2hex( random_bytes( 8 ) ). "\u{E001}";
				} while( str_contains( $html. $decoded, $open ) === true || str_contains( $html. $decoded, $close ) === true );

				return str_replace(
					[ '[', ']', $open, $close ],
					[ '&#91;', '&#93;', '[', ']' ],
					self::sanitizeHtml( str_replace( [ '[', ']' ], [ $open, $close ], $html ), $format )
				);
			}

			if( trim( $html ) === '' )
				return '';

			$doc = new \DOMDocument();

			// Wrapped in a tag no html has, not in a <div>: an unbalanced
			// '</div>' is what pasting from a web page looks like, and it closed
			// the wrapper - so everything after it was read as standing outside
			// the value and dropped, silently, on save
			libxml_use_internal_errors( true );
			$doc->loadHTML( '<?xml encoding="utf-8"?><nino-sanitize>'. $html. '</nino-sanitize>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED );
			libxml_clear_errors();

			$wrap = $doc->getElementsByTagName( 'nino-sanitize' )->item( 0 );

			if( $wrap === null )
				return '';

			if( $format === 'blocks' )
				return self::_sanitizeBlocks( $wrap );

			$ended = false;
			$out 	 = self::_sanitizeChildren( $wrap, false, $format === 'lines', $format === 'lines', $ended );

			// A break at either end of a value is not a line of it
			return $format === 'lines' ? self::_trimBreaks( $out ) : $out;
		}

		// A byte that is not utf-8 must not reach the parser: libxml 2.13 ends
		// the text node at it and drops the rest of the value, silently,
		// where 2.9 carried it on. It becomes the replacement character, the
		// way a string field's does (see _sanitizeChildren())
		private static function _utf8( string $html ): string {

			if( preg_match( '//u', $html ) === 1 )
				return $html;

			$substitute = mb_substitute_character();
			mb_substitute_character( 0xFFFD );
			$html = mb_convert_encoding( $html, 'UTF-8', 'UTF-8' );
			mb_substitute_character( $substitute );

			return $html;
		}

		// Recursively rebuild a node's children, keeping only whitelisted
		// inline tags one level deep - a whitelisted tag found while already
		// inside another one is unwrapped (kept as plain content).
		// $keepBreaks keeps <br> (otherwise a break is a block boundary like
		// any other), $newlinesToBreaks turns a newline of the text into one,
		// and $ended says that a block just ended, so the next text is kept
		// apart from what came before it
		private static function _sanitizeChildren( \DOMNode $node, bool $insideInline, bool $keepBreaks, bool $newlinesToBreaks, bool &$ended ): string {

			$out = '';

			foreach( iterator_to_array( $node->childNodes ) as $child ) {

				if( $child->nodeType === XML_TEXT_NODE ) {

					// ENT_NOQUOTES: this is text content, not an attribute value - quotes need no escaping here.
					// ENT_SUBSTITUTE because spelling the flags out drops php's own: without it one byte that
					// is not utf-8 anywhere in the node answers '' and takes the whole text with it
					$text = htmlspecialchars( $child->textContent, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );

					if( $text === '' )
						continue;

					if( $ended === true )
						$out .= self::_boundary( $out, $text, $keepBreaks );

					$ended = false;

					// In the blocks format a loose run keeps its newlines until the
					// paragraphs are cut from it - except inside an inline tag, which
					// a paragraph break must not cut open
					if( $newlinesToBreaks === true || ( $insideInline === true && $keepBreaks === true ) ) {

						// A newline straight after a <br> is the source's own
						// formatting, not a second break
						if( $child->previousSibling !== null && strtolower( $child->previousSibling->nodeName ) === 'br' )
							$text = (string) preg_replace( '/^[ \t]*\r?\n/', '', $text );

						$text = str_replace( [ "\r\n", "\r", "\n" ], '<br>', $text );
					}

					$out .= $text;
					continue;
				}

				if( $child->nodeType !== XML_ELEMENT_NODE )
					continue;

				$tag = strtolower( $child->nodeName );

				if( $tag === 'br' && $keepBreaks === true ) {
					$out .= '<br>';
					$ended = false;
					continue;
				}

				if( in_array( $tag, self::BOUNDARY_TAGS, true ) === true ) {

					$innerEnded = false;
					$inner 			= self::_sanitizeChildren( $child, $insideInline, $keepBreaks, $newlinesToBreaks, $innerEnded );

					if( $inner !== '' )
						$out .= self::_boundary( $out, $inner, $keepBreaks ). $inner;

					$ended = $out !== '';
					continue;
				}

				if( in_array( $tag, self::HTML_TAGS, true ) === false || $insideInline === true ) {
					$out .= self::_sanitizeChildren( $child, $insideInline, $keepBreaks, $newlinesToBreaks, $ended );
					continue;
				}

				$innerEnded = false;
				$inner 			= self::_sanitizeChildren( $child, true, $keepBreaks, $newlinesToBreaks, $innerEnded );

				if( $inner === '' )
					continue;

				if( $ended === true )
					$out .= self::_boundary( $out, $inner, $keepBreaks );

				$ended = false;

				if( $tag === 'a' ) {
					$href = self::_safeHref( $child->getAttribute( 'href' ) );
					$out .= ( $href === null ) ? $inner : '<a href="'. htmlspecialchars( $href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ). '">'. $inner. '</a>';
					continue;
				}

				$out .= '<'. $tag. '>'. $inner. '</'. $tag. '>';
			}

			return $out;
		}

		// What keeps two runs of text apart where a block between them was
		// unwrapped: nothing where either side already has a space or a break,
		// one <br> in a value that keeps breaks, otherwise one space
		private static function _boundary( string $before, string $after, bool $keepBreaks ): string {

			if( $before === '' || $after === '' || preg_match( '/(\s|<br>)$/u', $before ) === 1 || preg_match( '/^\s/u', $after ) === 1 )
				return '';

			return $keepBreaks === true ? '<br>' : ' ';
		}

		// The blocks format: paragraphs and lists. Headings, quotes, divs and an
		// item that is not inside a list become paragraphs, anything in a list
		// that is not an item becomes an item of its own - so no word of what
		// was pasted is lost. Loose text and inline tags between the blocks are
		// gathered into paragraphs: a blank line in the text starts a new one
		// (never inside an inline tag, where a newline is a <br>), a single
		// newline is a <br> (the convention \Nino\Modules\Posts uses for its
		// body text)
		private static function _sanitizeBlocks( \DOMNode $wrap ): string {

			$doc 		= $wrap->ownerDocument;
			$out 		= '';
			$run 		= null;

			$flush = function( \DOMElement $run ) use ( &$out ): void {

				// One run, so what a block in it unwrapped keeps its neighbours
				// apart however the run is cut into children
				$ended = false;
				$loose = self::_sanitizeChildren( $run, false, true, false, $ended );

				foreach( preg_split( '/\n[ \t]*\n/u', str_replace( [ "\r\n", "\r" ], "\n", $loose ) ) ?: [] as $paragraph ) {
					$paragraph = self::_trimBreaks( str_replace( "\n", '<br>', $paragraph ) );

					if( $paragraph !== '' )
						$out .= '<p>'. $paragraph. '</p>';
				}
			};

			foreach( iterator_to_array( $wrap->childNodes ) as $child ) {

				$tag = $child->nodeType === XML_ELEMENT_NODE ? strtolower( $child->nodeName ) : '';

				if( in_array( $tag, self::PARAGRAPH_TAGS, true ) === true || $tag === 'li' ) {

					if( $run !== null ) {
						$flush( $run );
						$run = null;
					}

					$ended = false;
					$inner = self::_trimBreaks( self::_sanitizeChildren( $child, false, true, true, $ended ) );

					if( $inner !== '' )
						$out .= '<p>'. $inner. '</p>';

					continue;
				}

				if( $tag === 'ul' || $tag === 'ol' ) {

					if( $run !== null ) {
						$flush( $run );
						$run = null;
					}

					$items = '';

					foreach( iterator_to_array( $child->childNodes ) as $item ) {

						$holder = $item;

						if( $item->nodeType !== XML_ELEMENT_NODE || strtolower( $item->nodeName ) !== 'li' ) {
							$holder = $doc->createElement( 'nino-item' );
							$holder->appendChild( $item->cloneNode( true ) );
						}

						$ended = false;
						$inner = self::_trimBreaks( self::_sanitizeChildren( $holder, false, true, true, $ended ) );

						if( $inner !== '' )
							$items .= '<li>'. $inner. '</li>';
					}

					if( $items !== '' )
						$out .= '<'. $tag. '>'. $items. '</'. $tag. '>';

					continue;
				}

				// Text, an inline tag, a <br>: loose content. Its newlines stay as
				// they are until the paragraphs are cut from it
				$run = $run ?? $doc->createElement( 'nino-loose' );
				$run->appendChild( $child->cloneNode( true ) );
			}

			if( $run !== null )
				$flush( $run );

			return $out;
		}

		// A value without the breaks and spaces around it
		private static function _trimBreaks( string $value ): string {
			return trim( (string) preg_replace( '/^(?:<br>|\s)+|(?:<br>|\s)+$/u', '', $value ) );
		}

		// Validate a link href: only relative/fragment uris or a handful of
		// safe schemes - blocks javascript: and similar injection vectors
		private static function _safeHref( string $href ): string|null {

			// A browser takes a tab or a line break out of a link; here it would
			// also cut a paragraph in two inside the tag
			$href = trim( str_replace( [ "\r", "\n", "\t" ], '', $href ) );

			if( $href === '' )
				return null;


			if( $href[0] === '#' )
				return $href;

			// '//evil.com' (and '/\evil.com', which browsers normalise to the
			// same thing) are protocol-relative, ie. off-site - a leading slash
			// alone is not enough to call an href relative
			if( $href[0] === '/' && ( $href[1] ?? '' ) !== '/' && ( $href[1] ?? '' ) !== '\\' )
				return $href;

			return preg_match( '#^(https?|mailto|tel):#i', $href ) === 1 ? $href : null;
		}
	}
}
