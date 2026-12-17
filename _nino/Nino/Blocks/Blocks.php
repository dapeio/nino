<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Blocks				A piece of a page that a tool puts in: a tree of components, its texts in every language, its picture slots
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	/**
	 *	Blocks - the pieces of a page a tool offers to put in: a hero, two columns of a picture and a text, the header
	 *	or the footer of every page. A block is data and has no code: a folder blocks/<key>/ with
	 *
	 *		block.json			name and description in every language, the category, the rank, the picture slots, optionally the variants
	 *		block.tpl				one call - of a component whose schema says it is the root of a block - with an id, made of components
	 *		variants/<name>.tpl	optional: one more template for each variant that block.json names, of the same kind as block.tpl
	 *		text/<locale>.json	the words of the sources the templates read with ~name, one file for each language
	 *		images/<name>.<ext>	optional: the picture of a slot of block.json, svg, webp, png or jpg, at most one for a slot
	 *		parts/<group>/		optional: the styles of the parts of the block in the form of the parts of a theme, part.json and looks/<component>.<look>.css
	 *
	 *	Blocks are read from three places: the folder blocks/ of every feature that is on, the folder blocks/ of the project's private tree, and the roots that a callback of the hook
	 *	'/nino/blocks' adds - it is handed a list and answers it with [ 'dir' => the absolute path of a folder of blocks, 'origin'
	 *	=> a word that says whose they are, 'label' => the same for a person: a text or a locale => text map, optional ] added, which is
	 *	where a theme puts its own. The label of a feature is the name of the feature, the
	 *	one of the project is PROJECT; an entry of the hook without a label, or with one that is none, is labelled by its origin.
	 *
	 *	What a block may be is checked by validate(), the same for each place - a block of the project is no more trusted than one of the
	 *	kernel's - and a block that is not what it says it is is left out of all(), said once in the log, and named by rejected():
	 *
	 *	- the folder is a name of lower case letters, digits and hyphens that no other block has, a folder of its own and no link; it holds
	 *	  block.json, block.tpl, text/ and, where a slot has a picture, images/, where block.json names variants, variants/ - and nothing else - no php,
	 *	  whatever it is called - and text/ holds <locale>.json (xx_XX) and nothing else, en_US among them, and variants/ holds <name>.tpl and nothing
	 *	  else; a name that begins with a dot is the file system's, not read
	 *	- a block may bring parts/ in the form of the parts of a theme: at most PART_GROUPS and at least one folder of a group, each with part.json and,
	 *	  optionally, looks/ of at most PART_LOOKS files, the names those \Nino\Packages::shape() gives a theme, part.json at most MAX_JSON and a look at most
	 *	  \Nino\Packages::MAX_CSS bytes. The kernel checks only this shape - nothing of it is read into the block, validate(), all() and get() know
	 *	  nothing of it, and nothing is drawn from it; whoever takes the styles checks them, \Nino\Packages::check() when they are imported
	 *	- block.json and the texts are json of a depth and a length that are limited, keys that are words, the same keys in every language,
	 *	  and no control character, no < and no [[ in any text
	 *	- each template - block.tpl and every variants/<name>.tpl - is at most MAX_TEMPLATE bytes of utf-8, is read by \Nino\Markup with no note and written
	 *	  back byte for byte, and is one call of a root (wraps()) that has an id, of the same side of a page as the root of block.tpl; no call of it
	 *	  carries the attribute block or variant, which a tool writes at the root of a block it puts into a page; it has no [[ - a block reads no key of the project - and \Nino\Components::check() finds nothing
	 *	  against it but a look that the active mixture of the components does not have, which the block names and the tool tells
	 *	  of: no name nobody registered - but a name that a feature which is off brings (components/<name>/) makes the block one that needs that
	 *	  feature: it is listed with the keys in 'missing' - for a variant, the one of that variant - and get() gives nothing of it to draw or put in -, and so is a block that names in
	 *	  block.json "requires" a feature that is not installed (no folder of it below the features): a call of a name nobody registered, and a root nobody registered,
	 *	  let it rest with all the features of "requires" that are not installed in 'missing', whichever of them the name belongs to, and nothing else of the register is let go. "requires" is no
	 *	  promise about the feature the block belongs to, and the kernel does not check that the list matches the calls -, no call that has no schema, no [html], no html that is no component, nothing at a place that is not
	 *	  its, no value outside what its attribute takes
	 *	- the id of a call inside the block begins with the id of the root and a hyphen (rule B6): a tool that puts the block in makes the id of
	 *	  the root free and gives the ones inside the same new beginning, and the words of a call that has an id are the keys below it
	 *	- a source is ~name, a picture of \Nino\Images::PLACEHOLDERS or the type of elements of \Nino\Elements::PLACEHOLDERS - below which
	 *	  .field is a field of its model - and nothing else: no key of the project, no slot, no file; a value of an attribute that begins like
	 *	  a source is the same - but for a call that has no schema, a feature that is off brings it: there an attribute may read ~name, as its words do. A FRAME, a block whose root is of the side header or footer of a page (the 'block' of its schema), may read more, and in the first word of a call
	 *	  alone: a text key of the text store - the form a person gives a key (\Nino\Text::isGrammarKey(), at most FRAME_KEY_LENGTH bytes), under
	 *	  one of the four roots /template/, /project/, /feature/ and /module/ (FRAME_TEXT_ALLOWED, with FRAME_TEXT_EXCEPT for what the owner takes out
	 *	  again) - and, of a logo, the picture /logo or /logo/dark. A textfill is not where a secret is kept, and whoever puts a block on a site is
	 *	  answerable for what it shows, a block of a theme among them; reads() lists what a frame reads. The block carries the KEY, never the
	 *	  text: what is there is what the page draws, and a key that is not there is a text that is not there. An attribute, a loop, a key of the
	 *	  configuration, the accounts or the session (/nino, /_nino, /_admin), and every source of a block of the pages are refused
	 *	- the texts and the picture slots belong to the block, not to a template: each ~name that any template reads has a text in every language, a
	 *	  ~name that is a picture has a slot of block.json with a placeholder of the kernel, and each text and each slot is read by a template - where
	 *	  every template can be read: a template that needs a feature which is off is not held to the texts and slots, and is read as far as
	 *	  \Nino\Components::sources() reads it for the rule that each text and slot is read. The block has at most MAX_TEXTS texts and MAX_IMAGES slots. A slot may have a picture of its own, images/<slot>.svg|webp|png|jpg: at most MAX_PICTURE
	 *	  bytes, MAX_SIDE pixels on a side, of the type its ending says (\Nino\Images::size()), a svg that \Nino\Images::cleanSvg() takes -
	 *	  and no other file in images/
	 *	- the category says what the root is: 'header' for a root of the side header, 'footer' for one of the side footer, one of the others for a root of the page
	 *	- a variant is a name - a word like the key of a block -, a label in every language in block.json and a template of its own, variants/<name>.tpl:
	 *	  every name has its file and every file its name, at most MAX_VARIANTS. The label of block.json names the form block.tpl has, and a block that
	 *	  has variants has that label
	 *
	 *	The name a text has in its file is the name of the source for a call whose nearest id above is the id of the root, and for one
	 *	below another id the part of that id behind the id of the root and a hyphen, a hyphen and the name: ~title below
	 *	'cards-a', in a block whose root is 'cards', is 'a-title'. Two sources that come to one name are a block that is refused.
	 *
	 *	What was read is kept in a file of the project's cache with the stamp of every file it was read from, the version of the register of components and
	 *	the kernel's, as the register keeps the schemas of a feature: where nothing changed no file is read or checked and nothing is
	 *	said - the folders are still listed and the size and time of each file looked at, which is what the stamp is made of. A block that is refused is kept too, with its reason, so that it is said when it is read and not at every request.
	 *	'/nino/markup/cache' => false turns the file off, and a folder that cannot be written is a read at every request. It is a file
	 *	that is made again and no thing a backup takes; \Nino\Html::dropTrees() - and so the page cache - removes it
	 *
	 *	@package						Dape/Nino
	 *	@author							David Perchermeier <mail@dape.io>
	 *	@link								https://github.com/dapeio/nino
	 */
	class Blocks {

		// The hook that adds roots, see roots()
		public const string HOOK = '/nino/blocks';

		// Where what was read is kept, below the project's data, and where a block of the project's own lives, below its private tree
		public const string CACHE = '/data/cache/blocks.php';
		public const string OWN = '/blocks';

		// The sides of a page whose blocks are a frame, which may read the texts of the project and the logo (see _frameReads()): a block is of the side of its root,
		// and the root says it in its schema (wraps())
		private const array FRAMES = [ 'header', 'footer' ];
		private const array FRAME_PICTURES = [ '/logo', '/logo/dark' ];
		private const int FRAME_KEY_LENGTH = 200;

		// The text keys a frame may read, in ONE place: a key must begin with one of FRAME_TEXT_ALLOWED and with none of FRAME_TEXT_EXCEPT. The owner decided (20.11.) that a
		// frame reads every key of the text store - /template/, /project/, /feature/, /module/ - and that textfills are not where secrets are kept: whoever puts a block on a
		// site, one of a theme too, answers for what it shows (reads() says what a block reads, for a tool to show before it is put in). To close something again put a
		// prefix into FRAME_TEXT_EXCEPT, a line: /project/mail/ (the mailbox the forms go to, the sender), /template/ (the texts of the pages, those behind a password
		// or not yet published among them), /feature/newsletter/ (the links with a token a feature puts into a mail while it is drawn)
		private const array FRAME_TEXT_ALLOWED = [ '/template/', '/project/', '/feature/', '/module/' ];
		private const array FRAME_TEXT_EXCEPT = [];

		// What a block is filed under, in the order a tool lists them; a block of a header or a footer is filed under the side of its root, any other under one of the first six
		public const array CATEGORIES = [ 'intro', 'content', 'trust', 'offer', 'action', 'contact', 'header', 'footer' ];

		// The language a block always has, since it is the one a site that has no text of its own for a language takes
		public const string FALLBACK = 'en_US';

		// How much of a block is read: the template, the json files and a name or a text, in bytes or characters
		public const int MAX_TEMPLATE = 16384;
		public const int MAX_JSON = 16384;
		public const int MAX_NAME = 80;
		public const int MAX_DESCRIPTION = 240;
		public const int MAX_TEXT = 600;
		public const int MAX_TEXTS = 60;
		public const int MAX_IMAGES = 8;
		public const int MAX_VARIANTS = 8;

		// The picture a slot may bring: bytes, pixels on a side, and the type of the picture each ending stands for (a svg is read by cleanSvg())
		public const int MAX_PICTURE = 524288;
		public const int MAX_SIDE = 4096;
		public const array PICTURE_TYPES = [ 'webp' => IMAGETYPE_WEBP, 'png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG ];

		// How many levels of json a file may have, how long the id of a root and the word of a source may be
		private const int DEPTH = 5;
		private const int ID_LENGTH = 32;

		// How many groups parts/ may hold and how many files the looks/ of a group
		private const int PART_GROUPS = 16;
		private const int PART_LOOKS = 16;

		// The file names of a block; the key of a block, the root of a folder, a locale, an id, the name of a text or a slot and the name of a source
		private const string ID = '/^[a-z][a-z0-9-]*$/D';
		private const string LOCALE = '/^[a-z]{2}_[A-Z]{2}$/D';
		private const string WORD = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
		private const string SOURCE = '/^~[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';
		private const string PICTURE = '/^([a-z0-9]+(?:-[a-z0-9]+)*)\.(svg|webp|png|jpg)$/D';

		// The shape of a block, in the hash of the rules: what was kept without the standard form, the hidden forms, the key unlisted, the folder parts/, the key requires
		// and the place loop is read once more. The rules of the register are code, not a schema, so Components::version() does not see them: a block refused for
		// a place a loop holds by a later rule (measured: "place (…)" served from this file after the rule changed) would stay refused until its files change
		private const string SHAPE = 'loops-hold-what-their-container-holds';

		// How many features block.json may name under requires
		private const int MAX_REQUIRES = 8;

		// What no folder of a block holds, whatever the name is spelt like
		private const string CODE = '/\.(?:php\d?|phtml|phar|inc)(?:\.|$)/i';

		// Where the words of ~name are read under, while a block is looked at: any template name does
		private const string TEMPLATE = 'block';

		// What a person reads where the origin is the project's own, in each language the kernel has words for
		public const array PROJECT = [ 'en_US' => 'Project', 'de_DE' => 'Projekt' ];

		// What the cache of the request keeps
		private const string STATE = './nino/blocks/state';
		private const string SAID = './nino/blocks/said';

		/**
		 *	The blocks that are there, in the order a tool lists them: by category, by rank, by key
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										key => [ 'key', 'origin' => the key of the feature, 'project' or what the hook said, 'label' => what a person reads for the origin (text or locale => text map), 'name' and 'description' =>
		 *																	locale => text, 'category', 'rank', 'wrap' => the root, 'side' => the side of a page its schema says the root is of - page, header or footer; for a root of a feature that is off, the one the category says, which the feature confirms once it is on -, 'locales', 'features' => the keys of
		 *																	the features whose components it calls - worked out from the register -, 'looks' => component => the
		 *																	looks it names, 'images' => name => [ 'placeholder', 'width', 'height', 'label' => locale => text ], 'pictures' => slot =>
		 *																	'images/<slot>.<ext>', the file below the folder of the block, for each slot that has a picture of its own,
		 *																	'missing' => the keys of the features that are off and whose components block.tpl calls, and those of 'requires' that are not installed where block.tpl has a call or a root nobody registered, [] where it can be put in,
		 *																	'form' => the label block.json gives the form block.tpl has, locale => text, [] where there is none - a block with variants has one -,
		 *																	'variants' => the variants block.json names, in its order: name => [ 'label' => locale => text, 'hidden' => whether it is left out of the
		 *																	choice of a page, 'missing' => the keys of the features that are off and whose components its template calls, 'looks' => component => the
		 *																	looks it names ], [] for none, 'standard' => the name of the variant that is put in where none is chosen, '' for block.tpl, 'hidden' => the same of block.tpl,
		 *																	'unlisted' => whether the whole block is left out of what a tool offers to put in - the kernel lists it all the same, the tool leaves it out,
		 *																	'requires' => the keys of the features block.json says the block needs, [] where it says none - those of them that are not installed are in 'missing' where a call of a name nobody registered rests on them.
		 *																	'looks' and every key that is not named here are those of block.tpl ]
		 */
		public static function all( array &$appData ): array {

			$list = [];

			foreach( self::_state( $appData )['blocks'] as $key => $block )
				$list[$key] = self::_answer( $appData, $block, false );

			return $list;
		}

		/**
		 *	What a block reads of the project: the keys of the texts and the logo it names, as a person who puts it in may look at them first. A frame names
		 *	its sources in the first word of its calls (see _frameReads()); a block of the page names none, and its answer is always empty. A source that is a
		 *	slot of the block (~name), a placeholder of the kernel and a field of a loop are the block's own and are not listed
		 *
		 *	@param		array 		$block				A block as get() answers it, with 'side' and 'tree'
		 *
		 *	@return 	array											The keys, each once, sorted: [ '/logo', '/project/company/general/description' ]
		 */
		public static function reads( array $block ): array {

			if( in_array( $block['side'] ?? '', self::FRAMES, true ) === false || is_array( $block['tree'] ?? null ) === false )
				return [];

			$keys = [];
			$walk = static function( array $nodes, int $depth ) use ( &$walk, &$keys ): void {

				if( $depth > \Nino\Markup::MAX_DEPTH )
					return;

				foreach( $nodes as $node )
					if( is_array( $node ) === true && isset( $node['n'] ) === true ) {

						$source = $node['s'] ?? null;

						if( is_string( $source ) === true && $source !== '' && $source[0] === '/' && isset( \Nino\Images::PLACEHOLDERS[$source] ) === false && isset( \Nino\Elements::PLACEHOLDERS[$source] ) === false )
							$keys[$source] = true;

						$walk( is_array( $node['c'] ?? null ) === true ? $node['c'] : [], $depth + 1 );
					}
			};

			$walk( $block['tree'], 0 );
			$keys = array_keys( $keys );
			sort( $keys );

			return $keys;
		}

		/**
		 *	One block as a whole: what all() says of it, and
		 *
		 *	- 'tree'		the nodes of block.tpl, as \Nino\Markup::parse() answers them
		 *	- 'source'	block.tpl as it is written
		 *	- 'id'			the id of its root
		 *	- 'texts'		locale => the name of a text => the text
		 *	- 'slots'		each source of block.tpl that is read from the block: [ 'name' => the name the text or the slot has in the files,
		 *								'scope' => the id of the call that holds it without the id of the root and its hyphen, '' for the root's own words,
		 *								'source' => ~name, 'kind' => text, link or image, 'component' ]
		 *	- 'variants'	of each variant that can be put in, [ 'label', 'hidden', 'tree', 'source', 'texts' (those its template reads, locale => name => text),
		 *								'slots', 'missing', 'looks' ]; of one that needs a feature which is off what all() says of it and nothing more
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key of the block
		 *
		 *	@return 	array|null								null for a key that is none of the blocks that are listed; for one with 'missing' what all() says, none of the above for block.tpl, and its variants as they are: each that can be read with its tree, source, texts and slots
		 */
		public static function get( array &$appData, string $key ): ?array {

			$block = self::_state( $appData )['blocks'][$key] ?? null;

			if( is_array( $block ) === false )
				return null;

			return self::_answer( $appData, $block, true );
		}

		/**
		 *	A block as all() and get() answer it: block.tpl as the top fields tell it, and each variant as its own template. A block that needs a feature that is
		 *	off is told of and nothing else: there is nothing in it to draw or to put in; a variant is held to the same by itself
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$block				A block as _state() keeps it
		 *	@param		bool			$whole				With what a tool needs to put it in, for get(); without, for all()
		 *
		 *	@return 	array
		 */
		private static function _answer( array &$appData, array $block, bool $whole ): array {

			$variants = [];

			foreach( $block['variants'] as $name => $variant ) {

				$told = [ 'label' => $variant['label'], 'hidden' => $variant['hidden'], 'missing' => $variant['missing'], 'looks' => $variant['looks'] ];

				if( $whole === true && $variant['missing'] === [] ) {

					$words = array_flip( array_column( array_filter( $variant['slots'], static fn( array $slot ): bool => $slot['kind'] !== 'image' ), 'name' ) );

					$told = [
						'label'		=> $variant['label'],
						'hidden'	=> $variant['hidden'],
						'tree'		=> \Nino\Markup::parse( $variant['source'], \Nino\Components::containers( $appData ) ),
						'source'	=> $variant['source'],
						'texts'		=> array_map( static fn( array $said ): array => array_intersect_key( $said, $words ), $block['texts'] ),
						'slots'		=> $variant['slots'],
						'missing'	=> $variant['missing'],
						'looks'		=> $variant['looks'],
					];
				}

				$variants[$name] = $told;
			}

			$block['variants'] = $variants;

			if( $whole === false || $block['missing'] !== [] )
				return array_diff_key( $block, [ 'texts' => 1, 'source' => 1, 'slots' => 1, 'id' => 1 ] );

			$block['tree'] = \Nino\Markup::parse( $block['source'], \Nino\Components::containers( $appData ) );

			return $block;
		}

		/**
		 *	The blocks that were found and are not listed, and why
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										'<origin>/<folder>' => the reason, as the rest of a sentence - for a block that has the key of another place's, 'the key is the one of the block of "<origin>" already',
		 *																	which the logs do not carry where that origin is the project or the theme (see covered())
		 */
		public static function rejected( array &$appData ): array {

			return self::_state( $appData )['rejected'];
		}

		/**
		 *	The blocks of a place that the project or the theme puts out with a block of the same key: meant, since the copy of a block keeps its key in the theme
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$origin				The key of the feature, or 'project'
		 *
		 *	@return 	array										key of the block => the origin that has it, 'project' or the key of the theme
		 */
		public static function covered( array &$appData, string $origin ): array {

			$covered = [];

			foreach( self::rejected( $appData ) as $where => $why )
				if( str_starts_with( $where, $origin. '/' ) === true && preg_match( '/^the key is the one of the block of "([^"]+)" already$/', $why, $found ) === 1 && self::_covers( $found[1] ) === true )
					$covered[substr( $where, strlen( $origin ) + 1 )] = $found[1];

			return $covered;
		}
		/**
		 *	The places blocks are read from: the project's own folder, the features that are on by their keys - each after the features it requires
		 *	(\Nino\Features::ordered()) - and what the hook adds. Each has a rank - the project 0, a feature 1, the hook 3, and 0 for an entry of the hook
		 *	that says 'first' => true - and of two blocks of a key the one of the lower rank stays; at one rank the first stays - so the project, which is
		 *	listed first, stays against an entry of the hook that is first -, of two features the one \Nino\Features::winner() names. An entry the hook adds
		 *	that is no [ 'dir', 'origin' ] of the kind the root has, or whose 'first' is anything but true, is said once and left out
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ [ 'origin' => ..., 'label' => text or locale => text map, 'dir' => the path of the folder, 'own' => the path it must be inside of, so that it is no link, or '' ], ... ]
		 */
		public static function roots( array &$appData ): array {

			$roots = [];

			// The project first, then the features by their keys, each after the features it requires: a block of
			// the project is never put out of the list by a feature that is switched on later
			$features = \Nino\Features::ordered( array_filter( \Nino\Features::all( $appData ), static fn( array $feature ): bool => $feature['active'] === true ) );
			$content = (string) ( $appData['./nino/filesystem/contentpath'] ?? '' );

			if( $content !== '' )
				$roots[] = [ 'origin' => 'project', 'label' => self::PROJECT, 'dir' => $content. self::OWN, 'own' => $content, 'rank' => 0 ];

			foreach( $features as $key => $feature )
				$roots[] = [ 'origin' => $key, 'label' => $feature['name'], 'dir' => $feature['dir']. '/blocks', 'own' => $feature['dir'], 'rank' => 1 ];

			$given = [];
			$given = \Nino\Callbacks::doCallbacks( $appData, self::HOOK, $given );

			foreach( is_array( $given ) === true ? $given : [] as $entry )
				if( is_array( $entry ) === true && is_string( $entry['dir'] ?? null ) === true && $entry['dir'] !== '' && $entry['dir'][0] === '/'
					&& is_string( $entry['origin'] ?? null ) === true && preg_match( self::ID, $entry['origin'] ) === 1 && strlen( $entry['origin'] ) <= \Nino\Components::NAME_LENGTH
					&& str_contains( $entry['dir'], "\0" ) === false && ( array_key_exists( 'first', $entry ) === false || $entry['first'] === true ) )
				{
					$label = $entry['label'] ?? $entry['origin'];

					if( self::_label( $label ) === false ) {
						self::_said( $appData, 'label '. md5( serialize( $entry ) ), 'Blocks: the "label" of an entry of the hook "'. self::HOOK. '" is no text or map of language => text of at most '. self::MAX_NAME. ' characters, without control character, < and > - the origin is read instead' );
						$label = $entry['origin'];
					}

					$roots[] = [ 'origin' => $entry['origin'], 'label' => $label, 'dir' => rtrim( $entry['dir'], '/' ), 'own' => '', 'rank' => ( $entry['first'] ?? false ) === true ? 0 : 3 ];
				}
				else
					self::_said( $appData, 'hook '. md5( serialize( $entry ) ), 'Blocks: an entry of the hook "'. self::HOOK. '" is no array of an absolute "dir", an "origin" of lower case letters, digits and hyphens and, where it is there, a "first" that is true - left out' );

			return $roots;
		}

		/**
		 *	The components a block may have as its root: those whose schema says 'block' (see \Nino\Components), each with the side of a page it says, so that
		 *	a feature that is on brings its roots and the kernel names none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										name => page, header or footer, in the order the components were registered
		 */
		public static function wraps( array &$appData ): array {

			$wraps = [];

			foreach( (array) ( $appData[\Nino\Components::REGISTRY] ?? [] ) as $name => $schema )
				if( is_string( $schema['block'] ?? null ) === true )
					$wraps[(string) $name] = $schema['block'];

			return $wraps;
		}

		/**
		 *	Whether the parts of a block are one: the files of its folder as read() reads them, or what a tool made - which is how a tool checks
		 *	what it is about to write, with the same rules the files are read by
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The key the block is to have
		 *	@param		array			$parts				[ 'json' => the text of block.json, 'tpl' => the text of block.tpl, 'texts' => locale => the text of the file,
		 *																	'pictures' => the name of a file below images/ => its bytes, optional, 'variants' => the name of a variant => the text of its template, optional ]
		 *
		 *	@return 	array|string							The block as all() and get() answer it, without its origin; or what is wrong with it
		 */
		public static function validate( array &$appData, string $key, array $parts ): array|string {

			if( strlen( $key ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $key ) !== 1 )
				return 'a key is a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters';

			$meta = self::_json( (string) ( $parts['json'] ?? '' ), 'block.json' );

			if( is_string( $meta ) === true )
				return $meta;

			$texts = [];

			foreach( (array) ( $parts['texts'] ?? [] ) as $locale => $raw ) {

				$read = self::_json( (string) $raw, 'text/'. self::_shown( (string) $locale ). '.json' );

				if( is_string( $read ) === true )
					return $read;

				$texts[(string) $locale] = $read;
			}

			$locales = array_keys( $texts );

			foreach( $locales as $locale )
				if( preg_match( self::LOCALE, $locale ) !== 1 )
					return 'a file of text/ is named <xx_XX>.json: "'. self::_shown( $locale ). '"';

			if( in_array( self::FALLBACK, $locales, true ) === false )
				return 'there is no text/'. self::FALLBACK. '.json: it is the language a site that has none of its own takes';

			sort( $locales );
			$names = array_keys( $texts[self::FALLBACK] );

			foreach( $texts as $locale => $words ) {

				if( count( $words ) > self::MAX_TEXTS )
					return 'text/'. $locale. '.json has more than '. self::MAX_TEXTS. ' texts';

				foreach( $words as $name => $text ) {

					if( is_string( $name ) === false || preg_match( self::WORD, $name ) !== 1 || strlen( $name ) > 2 * \Nino\Components::NAME_LENGTH )
						return 'text/'. $locale. '.json: "'. self::_shown( (string) $name ). '" is no name of a text - words of lower case letters and digits, joined by hyphens';

					$problem = self::_text( $text, self::MAX_TEXT, true );

					if( $problem !== null )
						return 'text/'. $locale. '.json, "'. $name. '": '. $problem;
				}

				if( array_diff( array_keys( $words ), $names ) !== [] || array_diff( $names, array_keys( $words ) ) !== [] )
					return 'text/'. $locale. '.json has not the names that text/'. self::FALLBACK. '.json has: a block has the same texts in each language';
			}

			$block = self::_meta( $meta, $locales, json_decode( (string) ( $parts['json'] ?? '' ), false, self::DEPTH ) );

			if( is_string( $block ) === true )
				return $block;

			$own = self::_pictures( (array) ( $parts['pictures'] ?? [] ), $block['images'] );

			if( is_string( $own ) === true )
				return $own;

			// Every name block.json gives a variant has its file, and every file its name
			$files = [];

			foreach( (array) ( $parts['variants'] ?? [] ) as $name => $source )
				$files[(string) $name] = (string) $source;

			foreach( array_keys( $block['variants'] ) as $name )
				if( isset( $files[$name] ) === false )
					return 'block.json names the variant "'. $name. '" and variants/ has no '. $name. '.tpl';

			foreach( array_keys( $files ) as $name )
				if( isset( $block['variants'][$name] ) === false )
					return 'variants/'. self::_shown( $name ). '.tpl is the template of no variant: block.json has no "'. self::_shown( $name ). '" under "variants"';

			$found = self::_template( $appData, (string) ( $parts['tpl'] ?? '' ), $block['category'], 'block.tpl', $block['requires'] );

			if( is_string( $found ) === true )
				return $found;

			// header and footer are categories and sides alike; every other category is a block of the page
			if( ( in_array( $block['category'], self::FRAMES, true ) === true ? $block['category'] : 'page' ) !== $found['side'] )
				return 'the category "'. $block['category']. '" is not one for a block whose root is of the side '. $found['side']. ': the blocks of a header are filed under "header", those of a footer under "footer" and those of the page under one of the others';

			// Each variant is a template like block.tpl, of the same side
			$ones = [];

			foreach( array_keys( $block['variants'] ) as $name ) {

				$one = self::_template( $appData, $files[$name], $block['category'], 'variants/'. $name. '.tpl', $block['requires'] );

				if( is_string( $one ) === true )
					return $one;

				if( $one['side'] !== $found['side'] )
					return 'variants/'. $name. '.tpl has a root of the side '. $one['side']. ' and block.tpl one of the side '. $found['side']. ': all the templates of a block are of one side';

				$ones[$name] = $one;
			}

			// What the templates read, by the name it has in the files: a name is a text or a picture in all of them, and two sources of one template come to one name never
			$used = [];

			foreach( array_merge( [ $found ], array_values( $ones ) ) as $template ) {

				$where = [];

				foreach( $template['slots'] as $slot ) {

					$kind = $slot['kind'] === 'image' ? 'image' : 'text';
					$from = $slot['scope']. '|'. $slot['source'];

					if( isset( $used[$slot['name']] ) === true && $used[$slot['name']] !== $kind )
						return 'the name "'. $slot['name']. '" is read as a text and as a picture';

					if( isset( $where[$slot['name']] ) === true && $where[$slot['name']] !== $from )
						return 'two sources come to the one name "'. $slot['name']. '" in the files of the block';

					$used[$slot['name']] = $kind;
					$where[$slot['name']] = $from;
				}
			}

			// The text a link reads is its address, in every language: the same rule as for one that is written into the template
			foreach( array_merge( [ $found ], array_values( $ones ) ) as $template )
				foreach( $template['slots'] as $slot )
					if( $slot['kind'] === 'link' )
						foreach( $texts as $locale => $said )
							if( isset( $said[$slot['name']] ) === true && \Nino\Components::address( (string) $said[$slot['name']] ) === false )
								return 'text/'. $locale. '.json, "'. $slot['name']. '": a link reads it, and it is no address a link is drawn for';

			$reads = static fn( array $template, string $kind ): array => array_values( array_unique( array_column( array_filter( $template['slots'], static fn( array $slot ): bool => ( $slot['kind'] === 'image' ) === ( $kind === 'image' ) ), 'name' ) ) );
			$every = [ 'block.tpl' => $found ] + array_combine( array_map( static fn( string $name ): string => 'variants/'. $name. '.tpl', array_keys( $ones ) ), array_values( $ones ) );
			$heard = [ 'text' => [], 'image' => [] ];
			$registry = \Nino\Components::components( $appData );

			// What a template reads has its text and its slot. A template that needs a component that is not registered is not known to the end: it has no text for the sources it reads held against it, and what the register does not know is read by _blind()
			foreach( $every as $file => $template ) {

				foreach( [ 'text' => $reads( $template, 'text' ), 'image' => $reads( $template, 'image' ) ] as $kind => $list )
					$heard[$kind] = array_merge( $heard[$kind], $list );

				// The register reads no source of a call of a component it has not: its words are read here, by the id above them
				if( $template['missing'] !== [] ) {

					$blind = [];
					self::_blind( $registry, $template['tree'], $template['id'], '', 0, $blind );
					$heard = [ 'text' => array_merge( $heard['text'], $blind ), 'image' => array_merge( $heard['image'], $blind ) ];
				}

				if( $template['missing'] !== [] )
					continue;

				foreach( [
					[ array_diff( $reads( $template, 'text' ), $names ), '%s reads ~%s and the texts have none of that name' ],
					[ array_diff( $reads( $template, 'image' ), array_keys( $block['images'] ) ), '%s reads a picture "%s" that block.json has no slot of' ],
				] as [ $missing, $sentence ] )
					if( $missing !== [] )
						return sprintf( $sentence, $file, self::_shown( (string) reset( $missing ) ) );
			}

			// What the files have is read by a template - of all of them, a template that needs a feature which is off as far as the register reads it
			foreach( [
				[ array_diff( $names, $heard['text'] ), 'the texts have "%s" and no template reads such a source' ],
				[ array_diff( array_keys( $block['images'] ), $heard['image'] ), 'block.json has a slot "%s" that no template reads a picture of' ],
			] as [ $missing, $sentence ] )
				if( $missing !== [] )
					return sprintf( $sentence, self::_shown( (string) reset( $missing ) ) );

			// The features of the block are those of all its templates
			$features = [];

			foreach( $every as $template ) {

				foreach( array_keys( $template['calls'] ) as $name )
					if( is_string( $appData[\Nino\Components::OWNERS]['names'][$name] ?? null ) === true )
						$features[] = $appData[\Nino\Components::OWNERS]['names'][$name];

				$features = array_merge( $features, $template['missing'] );
			}

			$features = array_values( array_unique( $features ) );
			sort( $features );

			$variants = [];

			foreach( $ones as $name => $one )
				$variants[$name] = [ 'label' => $block['variants'][$name]['label'], 'hidden' => $block['variants'][$name]['hidden'], 'missing' => $one['missing'], 'looks' => $one['looks'], 'source' => $files[$name], 'slots' => $one['slots'] ];

			return [
				'key'					=> $key,
				'name'				=> $block['name'],
				'description'	=> $block['description'],
				'category'		=> $block['category'],
				'rank'				=> $block['rank'],
				'wrap'				=> $found['wrap'],
				'side'				=> $found['side'],
				'locales'			=> $locales,
				'features'		=> $features,
				'missing'			=> $found['missing'],
				'looks'			=> $found['looks'],
				'form'				=> $block['form'],
				'standard'		=> $block['standard'],
				'hidden'			=> $block['hidden'],
				'unlisted'		=> $block['unlisted'],
				'requires'		=> $block['requires'],
				'variants'		=> $variants,
				'images'			=> $block['images'],
				'pictures'		=> $own,
				'id'					=> $found['id'],
				'source'			=> (string) $parts['tpl'],
				'slots'				=> $found['slots'],
				'texts'				=> $texts,
			];
		}

		/**
		 *	Forget what this request read of the blocks, so that the next call reads the folders again: after a theme was put in place or taken away
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function forget( array &$appData ): void {

			unset( $appData[self::STATE] );
		}

		/**
		 *	The state of the blocks for this request: what is in the cache, where that is what the files are, or what the folders hold
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ 'blocks' => key => block, 'rejected' => '<origin>/<folder>' => reason ]
		 */
		private static function _state( array &$appData ): array {

			$version = \Nino\Components::version( $appData );

			if( is_array( $appData[self::STATE] ?? null ) === true && $appData[self::STATE]['version'] === $version )
				return $appData[self::STATE];

			$roots = self::roots( $appData );
			// The installed features are in the stamp: a block that names a feature in "requires" rests on it while no folder of it is there, and a feature that brings no
			// component (or none of the name a block calls) changes nothing else the stamp holds - measured: the stamp was equal after such a feature was put in
			$stamp = self::_stamp( $roots ) + [ 'absent' => self::_absent( $appData ), 'installed' => implode( ',', self::_installed( $appData ) ), 'ranks' => implode( ',', array_map( static fn( array $root ): string => $root['origin']. ':'. $root['rank'], $roots ) ) ];
			$on = ( $appData[\Nino\Html::TREES_SWITCH] ?? true ) !== false;
			$stored = $on === true ? self::_stored( $appData ) : null;

			if( $stored !== null && $stored['kernel'] === \Nino\VERSION && $stored['rules'] === self::_rules() && $stored['version'] === $version && $stored['stamp'] === $stamp )
				return $appData[self::STATE] = [ 'version' => $version, 'blocks' => $stored['blocks'], 'rejected' => $stored['rejected'] ];

			$blocks = [];
			$ranks = [];
			$rejected = [];

			// The blocks of the features that are on, by key: all that bring a key are asked for its owner together
			$held = [];

			foreach( $roots as $root )
				foreach( self::_names( $root ) as $name ) {

					$where = $root['origin']. '/'. $name;
					$parts = self::_read( $root, $name );
					$block = is_string( $parts ) === true ? $parts : self::validate( $appData, $name, $parts );
					$covered = false;

					// One key, one block: the one of the place that stands first of the ranks - the project, the
					// features, the hook - and, at one rank, the first; of two features the one \Nino\Features::winner() names. The block of a
					// feature that is on is put out by no feature that stands behind it
					if( is_string( $block ) === false && isset( $blocks[$name] ) === true ) {

						// Two features that are on: the one that has the name by the rule of \Nino\Features::winner(), asked of all the features that bring a block of this key
						// at once - asked of two at a time the rule would depend on the order the places are read in
						$mine = [ 'origin' => $root['origin'], 'label' => $root['label'] ] + $block;
						$win = null;

						if( $root['rank'] === 1 && $ranks[$name] === 1 ) {

							$held[$name][$root['origin']] = $mine;
							$win = \Nino\Features::winner( $appData, array_keys( $held[$name] ) );
						}

						if( $root['rank'] < $ranks[$name] || ( $win !== null && $win !== $blocks[$name]['origin'] ) ) {

							$takes = $win ?? $root['origin'];

							$rejected[$blocks[$name]['origin']. '/'. $name] = 'the key is the one of the block of "'. $takes. '" already';

							// A block of the project or of the theme that has the key of a block of a feature is meant: the copy of a block keeps its key in the theme. Listed
							// by rejected() and left out of the log
							if( self::_covers( $takes ) === false )
								self::_said( $appData, $blocks[$name]['origin']. '/'. $name, 'Blocks: block "'. self::_shown( $name ). '" of "'. $blocks[$name]['origin']. '": the key is the one of the block of "'. $takes. '" already - not listed' );
							unset( $blocks[$name] );

							// The block a third feature has by the rule: one that was put out before the feature came that makes it the owner
							if( $takes !== $root['origin'] ) {

								$blocks[$name] = $held[$name][$takes];
								unset( $rejected[$takes. '/'. $name] );
								$block = 'the key is the one of the block of "'. $takes. '" already';
								$covered = self::_covers( $takes );
							}
						}
						else {

							$block = 'the key is the one of the block of "'. $blocks[$name]['origin']. '" already';
							$covered = self::_covers( $blocks[$name]['origin'] );
						}
					}

					if( is_string( $block ) === true ) {

						$rejected[$where] = $block;

						if( $covered === false )
							self::_said( $appData, $where, 'Blocks: block "'. self::_shown( $name ). '" of "'. $root['origin']. '": '. $block. ' - not listed' );

						continue;
					}

					$blocks[$name] = [ 'origin' => $root['origin'], 'label' => $root['label'] ] + $block;
					$ranks[$name] = $root['rank'];

					if( $root['rank'] === 1 )
						$held[$name][$root['origin']] = $blocks[$name];
				}

			uasort( $blocks, static fn( array $a, array $b ): int => [ array_search( $a['category'], self::CATEGORIES, true ), $a['rank'], $a['key'] ] <=> [ array_search( $b['category'], self::CATEGORIES, true ), $b['rank'], $b['key'] ] );

			if( $on === true ) {

				// Written atomically and without a lock, as the register of a feature is: two requests that write it write the same blocks
				\Nino\Filesystem::putFileContent( $appData, self::CACHE, [ 'kernel' => \Nino\VERSION, 'rules' => self::_rules(), 'version' => $version, 'stamp' => $stamp, 'blocks' => $blocks, 'rejected' => $rejected ], true );
				unset( $appData['./nino/filesystem/cache'][self::CACHE] );
			}

			return $appData[self::STATE] = [ 'version' => $version, 'blocks' => $blocks, 'rejected' => $rejected ];
		}

		/**
		 *	What the rules of a block are, as far as they are not in a file or in the register: the categories and the sides whose blocks read the texts of the project,
		 *	and the shape of the answer. What is kept is only the answer of the rules it was read by
		 *
		 *	@return 	string
		 */
		private static function _rules(): string {

			return sha1( serialize( [ self::CATEGORIES, self::FRAMES, self::SHAPE ] ) );
		}

		/**
		 *	The pictures a block has of its own: the files of images/ against the slots of block.json
		 *
		 *	@param		array			$pictures			The name of a file => its bytes
		 *	@param		array			$slots				The slots of block.json, by name
		 *
		 *	@return 	array|string							slot => 'images/<file>', or what is wrong
		 */
		private static function _pictures( array $pictures, array $slots ): array|string {

			$found = [];

			foreach( $pictures as $file => $bytes ) {

				$file = (string) $file;

				if( preg_match( self::PICTURE, $file, $match ) !== 1 )
					return 'images/ holds "'. self::_shown( $file ). '": there are <slot>.svg, .webp, .png and .jpg files and nothing else';

				[ , $name, $type ] = $match;

				if( isset( $slots[$name] ) === false )
					return 'images/'. $file. ' is the picture of no slot of block.json';

				if( isset( $found[$name] ) === true )
					return 'the slot "'. $name. '" has more than one picture';

				if( is_string( $bytes ) === false || $bytes === '' || strlen( $bytes ) > self::MAX_PICTURE )
					return 'images/'. $file. ' is empty or longer than '. self::MAX_PICTURE. ' bytes';

				if( $type === 'svg' ) {

					if( \Nino\Images::cleanSvg( $bytes ) === null )
						return 'images/'. $file. ' is no svg that the kernel takes';
				}
				else {

					$size = \Nino\Images::size( $bytes );

					if( $size === false || $size['type'] !== self::PICTURE_TYPES[$type] )
						return 'images/'. $file. ' is no '. $type. ' picture';

					if( $size['width'] > self::MAX_SIDE || $size['height'] > self::MAX_SIDE )
						return 'images/'. $file. ' is wider or higher than '. self::MAX_SIDE. ' pixels';
				}

				$found[$name] = 'images/'. $file;
			}

			ksort( $found );

			return $found;
		}

		/**
		 *	The keys of the features that are installed, on or off, sorted: a folder of each below the features with a manifest that is read. A feature that was removed,
		 *	or whose manifest is refused, is not one of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ 'a-feature', 'another' ]
		 */
		private static function _installed( array &$appData ): array {

			$keys = array_map( 'strval', array_keys( \Nino\Features::all( $appData ) ) );
			sort( $keys );

			return $keys;
		}

		/**
		 *	The components that the features which are off bring, by the name of the folder components/<name>/ of each: name => the key of the
		 *	feature, the first by key where two bring one. Read once in a request; the kernel does not read a feature that is off, so that
		 *	nothing but the names of the folders is looked at. A feature that was removed is not in Features::all(), and the record that
		 *	remove() keeps of it in '/nino/features' has the names of its components: they are absent as well, after the features that are
		 *	there, so that a name that a feature brings goes by that feature. A name that no feature ever brought is in neither list and is refused
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array
		 */
		private static function _absent( array &$appData ): array {

			if( is_array( $appData['./nino/blocks/absent'] ?? null ) === true )
				return $appData['./nino/blocks/absent'];

			$absent = [];

			foreach( \Nino\Features::all( $appData ) as $key => $feature ) {

				if( $feature['active'] === true || is_dir( $feature['dir']. '/components' ) === false )
					continue;

				foreach( @scandir( $feature['dir']. '/components' ) ?: [] as $entry )
					if( $entry[0] !== '.' && preg_match( \Nino\Components::NAME, $entry ) === 1 && isset( $absent[$entry] ) === false && is_dir( $feature['dir']. '/components/'. $entry ) === true )
						$absent[$entry] = (string) $key;
			}

			$features = \Nino\Features::all( $appData );

			foreach( (array) ( $appData[ \Nino\Features::STATE_KEY ] ?? [] ) as $key => $record )
				if( isset( $features[$key] ) === false && is_array( $record ) === true && is_array( $record['components'] ?? null ) === true )
					foreach( $record['components'] as $entry )
						if( is_string( $entry ) === true && preg_match( \Nino\Components::NAME, $entry ) === 1 && isset( $absent[$entry] ) === false )
							$absent[$entry] = (string) $key;

			return $appData['./nino/blocks/absent'] = $absent;
		}

		/**
		 *	The names of the folders of a root that may be blocks, as the root says them: a root that is a link inside what it must be inside of, or is no
		 *	folder, has none. A name that is no slug is the one of a folder that is refused later, by read()
		 *
		 *	@param		array			$root					An entry of roots()
		 *
		 *	@return 	array										Names, in the order of the folder
		 */
		private static function _names( array $root ): array {

			if( self::_folder( $root['dir'], $root['own'] ) === false )
				return [];

			$names = [];

			foreach( @scandir( $root['dir'] ) ?: [] as $entry )
				if( $entry[0] !== '.' )
					$names[] = $entry;

			return $names;
		}

		/**
		 *	Whether a path is a folder of its own: it is one, and its real path is the path - so that nothing on the way inside what it belongs to
		 *	is a link. A path with nothing it must be inside of is a root the hook named, which is the code of the project and may be what it likes
		 *
		 *	@param		string		$path
		 *	@param		string		$inside				The folder the path belongs to, '' for none
		 *
		 *	@return 	bool
		 */
		private static function _folder( string $path, string $inside ): bool {

			if( is_dir( $path ) === false || str_contains( $path, "\0" ) === true )
				return false;

			$real = realpath( $path );

			if( $real === false )
				return false;

			if( $inside === '' )
				return true;

			$base = realpath( $inside );

			return $base !== false && $real === $base. '/'. basename( $path );
		}

		/**
		 *	The files of a folder of a block, read: block.json, block.tpl, text/<locale>.json, images/ and variants/<name>.tpl; the shape of parts/ is checked, nothing of it is read
		 *
		 *	@param		array			$root					An entry of roots()
		 *	@param		string		$name					The name of the folder
		 *
		 *	@return 	array|string							The parts validate() takes, or what is wrong with the folder
		 */
		private static function _read( array $root, string $name ): array|string {

			if( strlen( $name ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $name ) !== 1 )
				return 'a folder of a block is named with a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters: "'. self::_shown( $name ). '"';

			$base = realpath( $root['dir'] );
			$path = $base. '/'. $name;

			if( $base === false || is_dir( $path ) === false || realpath( $path ) !== $path )
				return 'the folder is a link, or no folder';

			$parts = [ 'json' => '', 'tpl' => '', 'texts' => [], 'pictures' => [], 'variants' => [] ];
			$seen = [];

			foreach( @scandir( $path ) ?: [] as $entry ) {

				if( $entry === '.' || $entry === '..' )
					continue;

				if( preg_match( self::CODE, $entry ) === 1 )
					return 'the folder holds "'. self::_shown( $entry ). '": a block is data and has no code';

				if( $entry[0] === '.' )
					continue;

				if( $entry === 'block.json' || $entry === 'block.tpl' ) {

					$read = self::_file( $path. '/'. $entry, $entry === 'block.json' ? self::MAX_JSON : self::MAX_TEMPLATE );

					if( $read === null )
						return $entry. ' is a link, no file, too long or cannot be read';

					$parts[$entry === 'block.json' ? 'json' : 'tpl'] = $read;
					$seen[$entry] = true;
				}
				else if( $entry === 'text' ) {

					if( is_dir( $path. '/text' ) === false || realpath( $path. '/text' ) !== $path. '/text' )
						return 'text is a link, or no folder';

					foreach( @scandir( $path. '/text' ) ?: [] as $file ) {

						if( $file === '.' || $file === '..' )
							continue;

						if( preg_match( self::CODE, $file ) === 1 )
							return 'text/ holds "'. self::_shown( $file ). '": a block is data and has no code';

						if( $file[0] === '.' )
							continue;

						if( preg_match( '/^([a-z]{2}_[A-Z]{2})\.json$/D', $file, $match ) !== 1 )
							return 'text/ holds "'. self::_shown( $file ). '": there are <xx_XX>.json files and nothing else';

						$read = self::_file( $path. '/text/'. $file, self::MAX_JSON );

						if( $read === null )
							return 'text/'. $file. ' is a link, no file, too long or cannot be read';

						$parts['texts'][$match[1]] = $read;
					}

					$seen['text'] = true;
				}
				else if( $entry === 'images' ) {

					if( is_dir( $path. '/images' ) === false || realpath( $path. '/images' ) !== $path. '/images' )
						return 'images is a link, or no folder';

					foreach( @scandir( $path. '/images' ) ?: [] as $file ) {

						if( $file === '.' || $file === '..' )
							continue;

						if( preg_match( self::CODE, $file ) === 1 )
							return 'images/ holds "'. self::_shown( $file ). '": a block is data and has no code';

						if( $file[0] === '.' )
							continue;

						$read = self::_file( $path. '/images/'. $file, self::MAX_PICTURE );

						if( $read === null )
							return 'images/'. self::_shown( $file ). ' is a link, no file, too long or cannot be read';

						$parts['pictures'][$file] = $read;
					}
				}
				else if( $entry === 'variants' ) {

					if( is_dir( $path. '/variants' ) === false || realpath( $path. '/variants' ) !== $path. '/variants' )
						return 'variants is a link, or no folder';

					foreach( @scandir( $path. '/variants' ) ?: [] as $file ) {

						if( $file === '.' || $file === '..' )
							continue;

						if( preg_match( self::CODE, $file ) === 1 )
							return 'variants/ holds "'. self::_shown( $file ). '": a block is data and has no code';

						if( $file[0] === '.' )
							continue;

						if( preg_match( '/^(.+)\.tpl$/D', $file, $match ) !== 1 || strlen( $match[1] ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $match[1] ) !== 1 )
							return 'variants/ holds "'. self::_shown( $file ). '": there are <name>.tpl files, the name a slug of lower case letters, digits and hyphens, and nothing else';

						$read = self::_file( $path. '/variants/'. $file, self::MAX_TEMPLATE );

						if( $read === null )
							return 'variants/'. $file. ' is a link, no file, too long or cannot be read';

						$parts['variants'][$match[1]] = $read;
					}
				}
				else if( $entry === 'parts' ) {

					$refusal = self::_parts( $path. '/parts' );

					if( $refusal !== null )
						return $refusal;
				}
				else
					return 'the folder holds "'. self::_shown( $entry ). '": there are block.json, block.tpl, text/, images/, variants/ and parts/';
			}

			foreach( [ 'block.json', 'block.tpl', 'text' ] as $needed )
				if( isset( $seen[$needed] ) === false )
					return 'the folder has no '. $needed;

			return $parts;
		}

		/**
		 *	What is wrong with the shape of parts/ of a block, if anything: groups, each with part.json and optionally looks/, by the names and the sizes of \Nino\Packages
		 *	for a theme. Nothing is read, only listed and measured, and a folder is counted while it is walked - the walk ends where a limit is passed
		 *
		 *	@param		string		$path					The absolute path of parts/ inside the folder of a block
		 *
		 *	@return 	string|null								What is wrong, or null
		 */
		private static function _parts( string $path ): ?string {

			if( is_dir( $path ) === false || realpath( $path ) !== $path )
				return 'parts is a link, or no folder';

			$groups = 0;

			foreach( @scandir( $path ) ?: [] as $group ) {

				if( $group === '.' || $group === '..' )
					continue;

				if( preg_match( self::CODE, $group ) === 1 )
					return 'parts/ holds "'. self::_shown( $group ). '": a block is data and has no code';

				if( $group[0] === '.' )
					continue;

				if( ++$groups > self::PART_GROUPS )
					return 'parts/ holds more than '. self::PART_GROUPS. ' groups of parts';

				if( is_dir( $path. '/'. $group ) === false || realpath( $path. '/'. $group ) !== $path. '/'. $group )
					return 'parts/'. self::_shown( $group ). ' is a link or no folder: parts/ holds folders, one for each group of parts, and nothing else';

				if( \Nino\Packages::shape( \Nino\Packages::THEME, 'parts/'. $group. '/part.json' ) !== 'part-json' )
					return 'parts/'. self::_shown( $group ). ': the name of a group of parts is a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters';

				$has = false;

				foreach( @scandir( $path. '/'. $group ) ?: [] as $entry ) {

					if( $entry === '.' || $entry === '..' )
						continue;

					if( preg_match( self::CODE, $entry ) === 1 )
						return 'parts/'. $group. '/ holds "'. self::_shown( $entry ). '": a block is data and has no code';

					if( $entry[0] === '.' )
						continue;

					if( $entry === 'part.json' ) {

						if( self::_sized( $path. '/'. $group. '/part.json', self::MAX_JSON ) === false )
							return 'parts/'. $group. '/part.json is a link, no file or longer than '. self::MAX_JSON. ' bytes';

						$has = true;
					}
					else if( $entry === 'looks' ) {

						$refusal = self::_looks( $path. '/'. $group. '/looks', $group );

						if( $refusal !== null )
							return $refusal;
					}
					else
						return 'parts/'. $group. '/'. self::_shown( $entry ). ': a group of parts holds part.json and looks/';
				}

				if( $has === false )
					return 'parts/'. $group. ' has no part.json';
			}

			return $groups === 0 ? 'parts/ holds no group: there are one to '. self::PART_GROUPS. ' folders, one for each group of parts' : null;
		}

		/**
		 *	What is wrong with the looks/ of a group of parts: files of the form <component>.<look>.css of a theme, at most PART_LOOKS of at most \Nino\Packages::MAX_CSS bytes
		 *
		 *	@param		string		$path					The absolute path of looks/
		 *	@param		string		$group					The name of the group, for the sentence
		 *
		 *	@return 	string|null								What is wrong, or null
		 */
		private static function _looks( string $path, string $group ): ?string {

			if( is_dir( $path ) === false || realpath( $path ) !== $path )
				return 'parts/'. $group. '/looks is a link, or no folder';

			$looks = 0;

			foreach( @scandir( $path ) ?: [] as $file ) {

				if( $file === '.' || $file === '..' )
					continue;

				if( preg_match( self::CODE, $file ) === 1 )
					return 'parts/'. $group. '/looks/ holds "'. self::_shown( $file ). '": a block is data and has no code';

				if( $file[0] === '.' )
					continue;

				if( ++$looks > self::PART_LOOKS )
					return 'parts/'. $group. '/looks/ holds more than '. self::PART_LOOKS. ' files';

				if( \Nino\Packages::shape( \Nino\Packages::THEME, 'parts/'. $group. '/looks/'. $file ) !== 'part-look' )
					return 'parts/'. $group. '/looks/'. self::_shown( $file ). ': there are <component>.<look>.css files, the names slugs of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters each, and nothing else';

				if( self::_sized( $path. '/'. $file, \Nino\Packages::MAX_CSS ) === false )
					return 'parts/'. $group. '/looks/'. $file. ' is a link, no file or longer than '. \Nino\Packages::MAX_CSS. ' bytes';
			}

			return null;
		}

		/**
		 *	Whether a path is a file of its own and not longer than it may be - by its size, nothing is read
		 *
		 *	@param		string		$file
		 *	@param		int				$limit				In bytes
		 *
		 *	@return 	bool
		 */
		private static function _sized( string $file, int $limit ): bool {

			return is_file( $file ) === true && realpath( $file ) === $file && filesize( $file ) <= $limit;
		}

		/**
		 *	The text of a file that is a file of its own and not longer than it may be
		 *
		 *	@param		string		$file
		 *	@param		int				$limit				In bytes
		 *
		 *	@return 	string|null								null for a link, no file or a file that is longer
		 */
		private static function _file( string $file, int $limit ): ?string {

			if( is_file( $file ) === false || realpath( $file ) !== $file || filesize( $file ) > $limit )
				return null;

			$text = @file_get_contents( $file, false, null, 0, $limit + 1 );

			return is_string( $text ) === true && strlen( $text ) <= $limit ? $text : null;
		}

		/**
		 *	The size and the time of every file a block is read from, and the names of what each folder holds - so that a file that comes or goes is
		 *	seen - for every root, with the roots as they are. A file that is not there is 0
		 *
		 *	@param		array			$roots
		 *
		 *	@return 	array
		 */
		private static function _stamp( array $roots ): array {

			$stamp = [];

			foreach( $roots as $root ) {

				$stamp['root '. $root['origin']] = $root['dir'];
				$stamp['label '. $root['origin']] = $root['label'];

				foreach( self::_names( $root ) as $name ) {

					$own = @filemtime( $root['dir']. '/'. $name );
					$stamp[$root['dir']. '/'. $name] = $own === false ? 0 : $own;

					foreach( [ '', 'text/', 'images/', 'variants/' ] as $inner ) {

						$path = $root['dir']. '/'. $name. '/'. $inner;

						foreach( @scandir( $path ) ?: [] as $entry ) {

							if( $entry === '.' || $entry === '..' )
								continue;

							$time = @filemtime( $path. $entry );
							$stamp[$path. $entry] = $time === false ? 0 : $time + (int) @filesize( $path. $entry ) * 10000000000;
						}
					}

					// parts/ is checked by shape, so every entry of it, of each group and of each looks/ is stamped with time and size like those of text/: a file rewritten in
					// place with another size or an x.php that comes must read the block once more. Only up to the limit plus one entry of a folder - a block over the limit
					// stays refused while it is over, and the one more entry is what changes the count; a name with a dot is not stamped, the time of its folder is
					foreach( self::_stampParts( $stamp, $root['dir']. '/'. $name. '/parts/', self::PART_GROUPS ) as $group ) {

						$inside = self::_stampParts( $stamp, $root['dir']. '/'. $name. '/parts/'. $group. '/', 2 );

						if( in_array( 'looks', $inside, true ) === true )
							self::_stampParts( $stamp, $root['dir']. '/'. $name. '/parts/'. $group. '/looks/', self::PART_LOOKS );
					}
				}
			}

			return $stamp;
		}

		/**
		 *	The time and the size of the entries of a folder inside parts/ put into a stamp, up to $limit + 1 of them
		 *
		 *	@param		array			&$stamp				(reference) The stamp
		 *	@param		string		$path					The folder, with a / behind it
		 *	@param		int				$limit				How many entries it may have
		 *
		 *	@return 	array											The names stamped
		 */
		private static function _stampParts( array &$stamp, string $path, int $limit ): array {

			$names = [];

			foreach( @scandir( $path ) ?: [] as $entry ) {

				if( $entry[0] === '.' )
					continue;

				$time = @filemtime( $path. $entry );
				$stamp[$path. $entry] = $time === false ? 0 : $time + (int) @filesize( $path. $entry ) * 10000000000;
				$names[] = $entry;

				if( count( $names ) > $limit )
					break;
			}

			return $names;
		}

		/**
		 *	What the file of the cache holds, if it is that: php the kernel wrote, of the shape it writes. Whatever the file prints is dropped
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array|null
		 */
		private static function _stored( array &$appData ): ?array {

			$path = \Nino\Filesystem::path( $appData, self::CACHE );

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

			if( is_array( $value ) === false || array_keys( $value ) !== [ 'kernel', 'rules', 'version', 'stamp', 'blocks', 'rejected' ]
				|| is_string( $value['kernel'] ) === false || is_string( $value['rules'] ) === false || is_string( $value['version'] ) === false || is_array( $value['stamp'] ) === false
				|| is_array( $value['blocks'] ) === false || is_array( $value['rejected'] ) === false )
				return null;

			foreach( $value['blocks'] as $key => $block )
				if( is_string( $key ) === false || is_array( $block ) === false || isset( $block['source'], $block['texts'], $block['slots'], $block['pictures'], $block['form'], $block['variants'], $block['origin'], $block['label'], $block['category'], $block['rank'], $block['requires'] ) === false )
					return null;

			return $value;
		}

		/**
		 *	block.json: the name and the description in each language, the category, the rank, the slots of pictures, the label of the form block.tpl has, the variants,
		 *	the form that is the standard, whether block.tpl is hidden, whether the block is unlisted, the features it requires and, where the block was taken from a theme, its source
		 *
		 *	@param		array			$meta					What the file holds
		 *	@param		array			$locales			The languages of the texts
		 *	@param		mixed			$objects			The same file read with objects: a list and a map are told apart there, which {"0": ...} is not in an array
		 *
		 *	@return 	array|string							[ 'name', 'description', 'category', 'rank', 'images', 'form' => the label or [], 'variants' => name => [ 'label', 'hidden' ], 'standard' => a name or '', 'hidden' => bool, 'unlisted' => bool, 'requires' => the keys of features, [] for none ] or what is wrong
		 */
		private static function _meta( array $meta, array $locales, mixed $objects = null ): array|string {

			foreach( array_keys( $meta ) as $key )
				if( in_array( $key, [ 'name', 'description', 'category', 'rank', 'images', 'label', 'variants', 'standard', 'hidden', 'unlisted', 'requires', 'source' ], true ) === false )
					return 'block.json: "'. self::_shown( (string) $key ). '" is no key of a block - there are name, description, category, rank, images, label, variants, standard, hidden, unlisted, requires, source';

			// Where a block was taken from, when it was taken from a theme: it says so and nothing reads it here
			if( array_key_exists( 'source', $meta ) === true && \Nino\Packages::sourceValid( $meta['source'] ) === false )
				return 'block.json: "source" is { theme: the key of a theme, name: its name, version: its version }, and nothing else';

			$block = [];

			foreach( [ 'name' => self::MAX_NAME, 'description' => self::MAX_DESCRIPTION ] as $key => $limit ) {

				$map = $meta[$key] ?? null;

				if( is_array( $map ) === false || $map === [] )
					return 'block.json: "'. $key. '" is a map of language => text';

				$problem = self::_localized( $map, $locales, $limit );

				if( $problem !== null )
					return 'block.json, "'. $key. '": '. $problem;

				$block[$key] = $map;
			}

			if( is_string( $meta['category'] ?? null ) === false || in_array( $meta['category'], self::CATEGORIES, true ) === false )
				return 'block.json: "category" is one of '. implode( ', ', self::CATEGORIES );

			if( is_int( $meta['rank'] ?? null ) === false || $meta['rank'] < 0 || $meta['rank'] > 999 )
				return 'block.json: "rank" is a whole number from 0 to 999';

			$block['category'] = $meta['category'];
			$block['rank'] = $meta['rank'];
			$images = $meta['images'] ?? [];

			if( is_array( $images ) === false || count( $images ) > self::MAX_IMAGES )
				return 'block.json: "images" is a map of at most '. self::MAX_IMAGES. ' slots';

			$block['images'] = [];

			foreach( $images as $name => $slot ) {

				if( is_string( $name ) === false || preg_match( self::WORD, $name ) !== 1 || strlen( $name ) > 2 * \Nino\Components::NAME_LENGTH )
					return 'block.json, images: "'. self::_shown( (string) $name ). '" is no name of a slot';

				if( is_array( $slot ) === false || count( $slot ) !== 4 || array_diff( array_keys( $slot ), [ 'placeholder', 'width', 'height', 'label' ] ) !== [] )
					return 'block.json, images, "'. $name. '": a slot is a placeholder, a width, a height and a label';

				if( is_string( $slot['placeholder'] ) === false || isset( \Nino\Images::PLACEHOLDERS[$slot['placeholder']] ) === false )
					return 'block.json, images, "'. $name. '": the placeholder is one of the kernel\'s: '. implode( ', ', array_keys( \Nino\Images::PLACEHOLDERS ) );

				foreach( [ 'width', 'height' ] as $side )
					if( is_int( $slot[$side] ) === false || $slot[$side] < 16 || $slot[$side] > 4096 )
						return 'block.json, images, "'. $name. '": the '. $side. ' is a whole number from 16 to 4096';

				if( is_array( $slot['label'] ) === false )
					return 'block.json, images, "'. $name. '": the label is a map of language => text';

				$problem = self::_localized( $slot['label'], $locales, self::MAX_NAME );

				if( $problem !== null )
					return 'block.json, images, "'. $name. '", label: '. $problem;

				$block['images'][$name] = [ 'placeholder' => $slot['placeholder'], 'width' => $slot['width'], 'height' => $slot['height'], 'label' => $slot['label'] ];
			}

			$variants = self::_variants( array_key_exists( 'variants', $meta ) === true ? $meta['variants'] : [], $locales, array_key_exists( 'variants', $meta ) === true && is_object( $objects ) === true ? $objects->variants : new \stdClass() );

			if( is_string( $variants ) === true )
				return $variants;

			$block['variants'] = $variants;
			$block['form'] = [];

			// The label of the form block.tpl has: a block that has variants offers it as one of them
			if( array_key_exists( 'label', $meta ) === true ) {

				if( is_array( $meta['label'] ) === false || $meta['label'] === [] )
					return 'block.json: "label" is a map of language => text';

				$problem = self::_localized( $meta['label'], $locales, self::MAX_NAME );

				if( $problem !== null )
					return 'block.json, "label": '. $problem;

				$block['form'] = $meta['label'];
			}
			else if( $variants !== [] )
				return 'block.json: a block that has variants has a "label", the name of the form block.tpl has';

			// The form that "put in" takes where none is chosen: block.tpl, or a variant by its name
			$standard = array_key_exists( 'standard', $meta ) === true ? $meta['standard'] : '';

			if( is_string( $standard ) === false )
				return 'block.json: "standard" is the name of a variant, or "" for block.tpl';

			if( $standard !== '' && isset( $variants[$standard] ) === false )
				return 'block.json: "standard" names the variant "'. self::_shown( $standard ). '" and "variants" has none of that name';

			if( array_key_exists( 'hidden', $meta ) === true && $meta['hidden'] !== true )
				return 'block.json: "hidden" is true, or it is left out where block.tpl is to be offered';

			// Whether the block is left out of what a tool offers to put in: the block as a whole, where "hidden" is about one form
			if( array_key_exists( 'unlisted', $meta ) === true && $meta['unlisted'] !== true )
				return 'block.json: "unlisted" is true, or it is left out where the block is to be offered';

			// The features the block needs: a list, as a map is not (the same php array as {"0": ...}), each a key as a block has one and at most as long as a name of a component
			$requires = array_key_exists( 'requires', $meta ) === true ? $meta['requires'] : [];

			if( array_key_exists( 'requires', $meta ) === true && ( is_array( $objects->requires ?? null ) === false || $requires === [] || count( $requires ) > self::MAX_REQUIRES ) )
				return 'block.json: "requires" is a list of at least one and at most '. self::MAX_REQUIRES. ' keys of features';

			foreach( $requires as $feature )
				if( is_string( $feature ) === false || strlen( $feature ) > \Nino\Components::NAME_LENGTH || preg_match( self::ID, $feature ) !== 1 )
					return 'block.json, requires: "'. self::_shown( is_string( $feature ) === true ? $feature : gettype( $feature ) ). '" is no key of a feature - lower case letters, digits and hyphens, beginning with a letter, at most '. \Nino\Components::NAME_LENGTH. ' characters';

			if( count( array_unique( $requires ) ) !== count( $requires ) )
				return 'block.json: "requires" names a feature twice';

			$block['standard'] = $standard;
			$block['requires'] = $requires;
			$block['hidden'] = array_key_exists( 'hidden', $meta );
			$block['unlisted'] = array_key_exists( 'unlisted', $meta );

			// A form that is left out of the choice cannot be the one that is chosen for a person
			if( ( $standard === '' ? $block['hidden'] : $variants[$standard]['hidden'] ) === true )
				return 'block.json: the standard form is '. ( $standard === '' ? 'block.tpl' : 'the variant "'. $standard. '"' ). ' and it is "hidden" - the standard form is always offered';

			return $block;
		}
		/**
		 *	The variants of block.json as they are written: a name and a label in every language each, and "hidden": true where one is, in the order of the file. The template of each is
		 *	the file variants/<name>.tpl, which validate() reads
		 *
		 *	@param		mixed			$variants			What the file holds under "variants"
		 *	@param		array			$locales			The languages of the texts
		 *	@param		mixed			$shape				The same value read with objects: a list and a map are told apart there, which {"0": ...} is not in an array
		 *
		 *	@return 	array|string							name => [ 'label' => locale => text, 'hidden' => bool ] in the order of the file, or what is wrong
		 */
		private static function _variants( mixed $variants, array $locales, mixed $shape ): array|string {

			if( is_array( $variants ) === false || ( $variants !== [] && is_object( $shape ) === false ) || count( $variants ) > self::MAX_VARIANTS )
				return 'block.json: "variants" is a map of at most '. self::MAX_VARIANTS. ' variants';

			$shapes = is_object( $shape ) === true ? (array) $shape : [];
			$found = [];

			foreach( $variants as $name => $variant ) {

				$name = (string) $name;
				$where = 'block.json, variants, "'. self::_shown( $name ). '": ';

				if( strlen( $name ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $name ) !== 1 )
					return 'block.json, variants: "'. self::_shown( $name ). '" is no name of a variant - a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters';

				if( is_array( $variant ) === false || is_object( $shapes[$name] ?? null ) === false || array_key_exists( 'label', $variant ) === false || array_diff( array_keys( $variant ), [ 'label', 'hidden' ] ) !== [] )
					return $where. 'a variant is a label and, where it is left out of the choice, "hidden": true';

				if( is_array( $variant['label'] ) === false || $variant['label'] === [] )
					return $where. 'the label is a map of language => text';

				$problem = self::_localized( $variant['label'], $locales, self::MAX_NAME );

				if( $problem !== null )
					return $where. 'label: '. $problem;

				if( array_key_exists( 'hidden', $variant ) === true && $variant['hidden'] !== true )
					return $where. '"hidden" is true, or it is left out where the variant is to be offered';

				$found[$name] = [ 'label' => $variant['label'], 'hidden' => array_key_exists( 'hidden', $variant ) ];
			}

			return $found;
		}

		/**
		 *	A map of language => text that has the languages of the block and no other, and plain texts
		 *
		 *	@param		array			$map
		 *	@param		array			$locales			Sorted
		 *	@param		int				$limit				The longest text, in characters
		 *
		 *	@return 	string|null								What is wrong, null where nothing is
		 */
		private static function _localized( array $map, array $locales, int $limit ): ?string {

			$have = array_map( 'strval', array_keys( $map ) );
			sort( $have );

			if( $have !== $locales )
				return 'it has the languages of the texts - '. implode( ', ', $locales ). ' - and no other';

			foreach( $map as $text ) {

				$problem = self::_text( $text, $limit, false );

				if( $problem !== null )
					return $problem;
			}

			return null;
		}

		/**
		 *	What a text of a block may not be: no string, empty, long, with a control character - a line break is one only where the
		 *	text may have lines - a < or a >, the beginning of a textfill
		 *
		 *	@param		mixed			$text
		 *	@param		int				$limit				In characters
		 *	@param		bool			$lines				Where a line break may stand
		 *
		 *	@return 	string|null
		 */
		private static function _text( mixed $text, int $limit, bool $lines ): ?string {

			if( is_string( $text ) === false || trim( $text ) === '' )
				return 'a text is a string that is not empty';

			if( mb_strlen( $text ) > $limit )
				return 'a text has at most '. $limit. ' characters';

			if( preg_match( $lines === true ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', $text ) === 1 )
				return 'a text has no control character'. ( $lines === true ? ' but a line break' : '' );

			if( str_contains( $text, '<' ) === true || str_contains( $text, '>' ) === true || str_contains( $text, '[[' ) === true )
				return 'a text has no <, no > and no [[: it is words, not markup and not a key of the project';

			return null;
		}

		/**
		 *	Whether a label of an origin is what a person may read: a text, or a map of language => text, each of at most MAX_NAME
		 *	characters, as the name of a block is
		 *
		 *	@param		mixed			$label
		 *
		 *	@return 	bool
		 */
		private static function _label( mixed $label ): bool {

			if( is_array( $label ) === true && $label === [] )
				return false;

			foreach( is_array( $label ) === true ? $label : [ '' => $label ] as $locale => $text )
				if( ( is_array( $label ) === true && ( is_string( $locale ) === false || preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $locale ) !== 1 ) ) || self::_text( $text, self::MAX_NAME, false ) !== null )
					return false;

			return true;
		}

		/**
		 *	A file of json that is an object: not deeper than DEPTH levels, no list that has something in it
		 *
		 *	@param		string		$raw
		 *	@param		string		$what					The name of the file, for what is said
		 *	@param		int				$depth				How many levels it may have
		 *
		 *	@return 	array|string
		 */
		private static function _json( string $raw, string $what, int $depth = self::DEPTH ): array|string {

			if( strlen( $raw ) > self::MAX_JSON || str_contains( $raw, "\0" ) === true )
				return $what. ' is longer than '. self::MAX_JSON. ' bytes, or holds a null byte';

			try {
				$value = json_decode( $raw, true, $depth, JSON_THROW_ON_ERROR );
			}
			catch( \JsonException ) {
				return $what. ' is no json of at most '. $depth. ' levels';
			}

			if( is_array( $value ) === false || ( $value !== [] && array_is_list( $value ) === true ) )
				return $what. ' is an object, a map of names';

			return $value;
		}

		/**
		 *	The template of a block: read, checked against the register and the rules of a block, and what it reads and calls worked out
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source
		 *	@param		string		$category			The category of the block: the side of a root that a feature which is off brings is the one it says
		 *	@param		string		$what					The file, as a sentence names it
		 *	@param		array			$requires			The keys block.json names under "requires": a call of a name nobody registered, and a root nobody registered, are not a fault while one of them is not installed - the form rests on all of those
		 *
		 *	@return 	array|string							[ 'wrap' => the root, 'side' => the side of a page the schema of the root says - the one the category says for a root a feature that is off brings, until it is on -, 'id' => its id, 'calls' => name => true, 'looks' => name => words, 'slots' => the slots get() lists, 'tree' => the nodes ], or what is wrong
		 */
		private static function _template( array &$appData, string $source, string $category, string $what, array $requires ): array|string {

			if( $source === '' || trim( $source ) === '' )
				return $what. ' is empty';

			if( strlen( $source ) > self::MAX_TEMPLATE )
				return $what. ' is longer than '. self::MAX_TEMPLATE. ' bytes';

			if( str_contains( $source, "\0" ) === true || preg_match( '//u', $source ) !== 1 )
				return $what. ' holds a null byte, or is not utf-8';

			if( str_contains( $source, '[[' ) === true )
				return $what. ' holds "[[", the beginning of a textfill: a block reads no key of the project\'s';

			$containers = \Nino\Components::containers( $appData );
			$notes = [];
			$nodes = \Nino\Markup::parse( $source, $containers, $notes );

			if( $notes !== [] )
				return $what. ' is not read as html+ without a note: '. $notes[0]['code']. ( $notes[0]['name'] === '' ? '' : ' of "'. self::_shown( $notes[0]['name'] ). '"' ). ' at '. $notes[0]['offset'];

			if( \Nino\Markup::write( $nodes, $containers ) !== $source )
				return $what. ' is not written back byte for byte by what reads it';

			// One call, of a root, and nothing but blank text beside it
			$root = null;

			foreach( $nodes as $node )
				if( isset( $node['n'] ) === true ) {

					if( $root !== null )
						return $what. ' has more than one call at its top: a block has one root';

					$root = $node;
				}
				else if( trim( (string) ( $node['t'] ?? 'x' ) ) !== '' )
					return $what. ' has something beside its root that is no blank text';

			$wraps = self::wraps( $appData );
			$absent = self::_absent( $appData );

			// What block.json says the block needs and is not installed: not a feature of Features::all(), on or off. A name that _absent() knows keeps its own feature
			$wanting = array_values( array_diff( $requires, self::_installed( $appData ) ) );

			// The root a feature that is off brings is a block that needs that feature, as any other component of it is: its side is not known before the feature is on,
			// and what the block may read is what its category says, the same limits as for a root that is known. The block is checked again, against the real side, once the feature is on
			// A root the register knows is held to the roots as it is without requires: only a name nobody registered may stand for a feature that is not installed
			if( $root !== null && isset( $wraps[$root['n']] ) === true )
				$side = $wraps[$root['n']];
			else if( $root !== null && ( isset( $absent[$root['n']] ) === true || ( $wanting !== [] && isset( \Nino\Components::components( $appData )[$root['n']] ) === false ) ) )
				$side = in_array( $category, self::FRAMES, true ) === true ? $category : 'page';
			else
				return 'the root of '. $what. ' is one of the components that are the root of a block: '. ( $wraps === [] ? 'there is none' : implode( ', ', array_keys( $wraps ) ) );

			$id = $root['a']['id'] ?? null;

			if( is_string( $id ) === false || preg_match( self::ID, $id ) !== 1 || strlen( $id ) > self::ID_LENGTH )
				return 'the root has an id of at most '. self::ID_LENGTH. ' lower case letters, digits and hyphens';

			// A name nobody registered that a feature that is off brings is a block that needs that feature; any other finding is a fault
			$missing = [];

			foreach( \Nino\Components::check( $appData, $nodes ) as $position => $findings )
				foreach( $findings as $finding ) {

					if( $finding['code'] === \Nino\Components::CODE_UNKNOWN && isset( $absent[$finding['detail']] ) === true ) {

						$missing[$absent[$finding['detail']]] = true;
						continue;
					}

					// A name that no feature brings, off, on or removed, is a name of a feature that is not installed where block.json says the block needs one: which of them it belongs to nobody can tell.
					// Every other finding stays a fault, and inside such a call the register looks at nothing
					if( $finding['code'] === \Nino\Components::CODE_UNKNOWN && $wanting !== [] ) {

						foreach( $wanting as $feature )
							$missing[$feature] = true;

						continue;
					}

					// A look or an addition the active theme lacks is no fault of the block: it draws without it
					if( $finding['code'] !== \Nino\Components::CODE_LOOK && $finding['code'] !== \Nino\Components::CODE_MOD )
						return $what. ', at '. $position. ': '. $finding['code']. ( $finding['detail'] === '' ? '' : ' ('. self::_shown( (string) $finding['detail'] ). ')' ). ' - against the rules of the register';
				}

			// The marks block and variant are what a tool writes at the root of a block it puts into a page; a template of a block carries neither, on no call
			$marked = self::_marked( $nodes, 0 );

			if( $marked !== null )
				return $what. ' writes "'. $marked. '" on a call: block and variant are written at the root of a block by the tool that puts it into a page';

			$registry = \Nino\Components::components( $appData );
			$calls = [];
			$looks = [];
			// A frame - a block whose root is of the side header or footer - may read the texts of the project and the logo
			$problem = self::_calls( $registry, $nodes, $id, true, null, $calls, $looks, in_array( $side, self::FRAMES, true ) );

			if( $problem !== null )
				return $what. ': '. $problem;

			// The sources the register reads: the nearest id above the call makes the scope of a name
			$slots = [];
			$prefix = '/template/'. self::TEMPLATE. '/';

			foreach( \Nino\Components::sources( $appData, $source, self::TEMPLATE ) as $found ) {

				if( $found['written'][0] !== '~' || str_starts_with( $found['source'], $prefix ) === false )
					continue;

				$rest = substr( $found['source'], strlen( $prefix ) );
				$cut = (int) strrpos( $rest, '/' );
				$scope = substr( $rest, 0, $cut );
				$name = substr( $rest, $cut + 1 );

				if( $scope !== $id && str_starts_with( $scope, $id. '-' ) === false )
					return 'a source '. $found['written']. ' is read below "'. $scope. '", which is no id of the block';

				$inner = $scope === $id ? '' : substr( $scope, strlen( $id ) + 1 );
				$flat = $inner === '' ? $name : $inner. '-'. $name;

				if( strlen( $flat ) > 2 * \Nino\Components::NAME_LENGTH )
					return 'the name of the source '. $found['written']. ' is longer than '. 2 * \Nino\Components::NAME_LENGTH. ' characters';

				$slots[$flat. '|'. $found['kind']] = [ 'name' => $flat, 'scope' => $inner, 'source' => $found['written'], 'kind' => $found['kind'], 'component' => $found['name'] ];
			}

			ksort( $looks );

			ksort( $missing );

			return [ 'wrap' => $root['n'], 'side' => $side, 'id' => $id, 'calls' => $calls, 'missing' => array_keys( $missing ), 'looks' => $looks, 'slots' => array_values( $slots ), 'tree' => $nodes ];
		}

		/**
		 *	The names of the sources, ~name, that the calls of components nobody registered write in their first word or an attribute, in the form a name has in
		 *	the files: the part of the nearest id above behind the id of the root, a hyphen, the word. What \Nino\Components::sources() cannot say of a template
		 *	that needs a feature which is off
		 *
		 *	@param		array			$registry			The schemas of the register: a call of a name that has one is read by sources() and not here, as long as no call above
		 *																	it is unknown - sources() reads nothing below an unknown call (measured: [copy ~line] in a section of Basis while Basis is off)
		 *	@param		array			$nodes
		 *	@param		string		$root					The id of the root of the template
		 *	@param		string		$scope				The id of the nearest call above, '' for none
		 *	@param		int				$depth
		 *	@param		array			&$names				(reference) The names found
		 *	@param		bool			$below				Whether a call above is unknown to the register
		 *
		 *	@return 	void
		 */
		private static function _blind( array $registry, array $nodes, string $root, string $scope, int $depth, array &$names, bool $below = false ): void {

			if( $depth > \Nino\Markup::MAX_DEPTH )
				return;

			foreach( $nodes as $node ) {

				if( is_array( $node ) === false || is_string( $node['n'] ?? null ) === false )
					continue;

				$here = is_string( $node['a']['id'] ?? null ) === true ? $node['a']['id'] : $scope;
				$inner = $here === $root || str_starts_with( $here, $root. '-' ) === false ? '' : substr( $here, strlen( $root ) + 1 );

				// A call of a component the register has is read by Components::sources(), by the rules of its schema - unless it stands below an unknown call
				$known = isset( $registry[$node['n']] ) === true;
				foreach( $known === true && $below === false ? [] : array_merge( [ $node['s'] ?? null ], array_values( (array) ( $node['a'] ?? [] ) ) ) as $word )
					if( is_string( $word ) === true && $word !== '' && $word[0] === '~' )
						$names[] = ( $inner === '' ? '' : $inner. '-' ). substr( $word, 1 );

				if( is_array( $node['c'] ?? null ) === true )
					self::_blind( $registry, $node['c'], $root, $here, $depth + 1, $names, $below === true || $known === false );
			}
		}

		/**
		 *	The first of the marks block and variant that a call of a tree carries
		 *
		 *	@param		array			$nodes
		 *	@param		int				$depth
		 *
		 *	@return 	string|null								The word, null where no call has one
		 */
		private static function _marked( array $nodes, int $depth ): ?string {

			if( $depth > \Nino\Markup::MAX_DEPTH )
				return null;

			foreach( $nodes as $node )
				if( is_array( $node ) === true && isset( $node['n'] ) === true ) {

					foreach( [ 'block', 'variant' ] as $mark )
						if( is_array( $node['a'] ?? null ) === true && array_key_exists( $mark, $node['a'] ) === true )
							return $mark;

					$inner = is_array( $node['c'] ?? null ) === true ? self::_marked( $node['c'], $depth + 1 ) : null;

					if( $inner !== null )
						return $inner;
				}

			return null;
		}

		/**
		 *	The calls of a tree against the rules of what a block may read: the ids, the sources, the attribute values that look like sources
		 *
		 *	@param		array			$registry
		 *	@param		array			$nodes
		 *	@param		string		$root					The id of the root of the block
		 *	@param		bool			$top					The nodes are those of the template, whose first call is the root itself
		 *	@param		string|null	$type					The type of elements of the loop the nodes stand in, null outside of one
		 *	@param		array			&$calls				(reference) name => true
		 *	@param		array			&$looks		(reference) name => [ the words of its looks but regular ]
		 *	@param		bool			$frame				The root is of the side header or footer: the first word of a call may be a text key of the project, and of a logo its picture - see _frameReads()
		 *
		 *	@return 	string|null								What is wrong, null where nothing is
		 */
		private static function _calls( array $registry, array $nodes, string $root, bool $top, ?string $type, array &$calls, array &$looks, bool $frame = false ): ?string {

			foreach( $nodes as $node ) {

				// Words between the calls are no text of the block: it has its texts in text/
				if( isset( $node['n'] ) === false && trim( (string) ( $node['t'] ?? 'x' ) ) !== '' )
					return 'there are words between the calls: a text is a source of a call, ~name';

				if( isset( $node['n'] ) === false || is_string( $node['n'] ) === false )
					continue;

				$name = $node['n'];
				$schema = $registry[$name] ?? [ 'attributes' => [] ];
				$calls[$name] = true;

				// Rule B6: the ids inside a block begin with the id of its root
				foreach( (array) $schema['attributes'] as $attribute => $declared )
					if( $declared['type'] === 'id' && isset( $node['a'][$attribute] ) === true ) {

						$id = $node['a'][$attribute];

						if( is_string( $id ) === false || preg_match( self::ID, $id ) !== 1 || strlen( $id ) > self::ID_LENGTH )
							return 'the id of "'. self::_shown( $name ). '" is at most '. self::ID_LENGTH. ' lower case letters, digits and hyphens';

						if( ( $top === true && $id !== $root ) || ( $top === false && ( str_starts_with( $id, $root. '-' ) === false || strlen( $id ) === strlen( $root ) + 1 ) ) )
							return 'the id "'. $id. '" of "'. self::_shown( $name ). '" does not begin with "'. $root. '-", the id of the root';
					}

				$top = false;

				if( is_string( $node['a']['look'] ?? null ) === true && $node['a']['look'] !== 'regular' ) {

					if( preg_match( self::WORD, $node['a']['look'] ) !== 1 || strlen( $node['a']['look'] ) > \Nino\Components::NAME_LENGTH )
						return 'the look of "'. self::_shown( $name ). '" is a word of lower case letters, digits and hyphens';

					$looks[$name] = array_values( array_unique( array_merge( $looks[$name] ?? [], [ $node['a']['look'] ] ) ) );
					sort( $looks[$name] );
				}

				// The additions, whatever the theme: words of Components::MODS, one of an axis. Whether the theme has them is for the drawing
				if( is_string( $node['a']['mod'] ?? null ) === true ) {

					$words = preg_split( '/\s+/', $node['a']['mod'], -1, PREG_SPLIT_NO_EMPTY ) ?: [];
					$axes = [];

					foreach( array_unique( $words ) as $word ) {

						$axis = null;

						foreach( \Nino\Components::MODS as $key => $of )
							if( in_array( $word, $of, true ) === true )
								$axis = $key;

						if( $axis === null )
							return 'the mod of "'. self::_shown( $name ). '" names "'. self::_shown( $word ). '", which is no word of the additions';

						if( isset( $axes[$axis] ) === true )
							return 'the mod of "'. self::_shown( $name ). '" names two words of one axis, "'. $axes[$axis]. '" and "'. $word. '"';

						$axes[$axis] = $word;
					}
				}

				$loop = is_string( $node['s'] ?? null ) === true && isset( \Nino\Elements::PLACEHOLDERS[$node['s']] ) === true;
				$inside = $loop === true ? $node['s'] : $type;
				$source = is_string( $node['s'] ?? null ) === true ? $node['s'] : '';

				if( $source !== '' && $loop === false && self::_reads( $source, true, $type ) === false && ( $frame === false || self::_frameReads( $source, (string) ( $schema['source'] ?? 'none' ), ( $schema['logo'] ?? false ) === true ) === false ) )
					return 'a source of "'. self::_shown( $name ). '" - '. self::_shown( $source ). ' - is neither ~name, a placeholder of the kernel nor a field of a placeholder type of elements';

				// A call that has no schema is one of a feature that is off (_template lets it through as missing): the type of its attributes is not known, and
				// _blind reads the same ~name words of it as texts. So an attribute of it may read ~name; /... and .... stay bound to what _reads gives.
				// Measured with an embed whose title is ~video, the feature off: every save of the theme was refused as "begins like a source" without this
				foreach( (array) ( $node['a'] ?? [] ) as $attribute => $value )
					if( is_string( $value ) === true && $value !== '' && strpos( '~/.', $value[0] ) !== false
						&& self::_reads( $value, isset( $registry[$name] ) === false || in_array( $schema['attributes'][$attribute]['type'] ?? '', [ 'text', 'image', 'link' ], true ), $type ) === false )
						return 'the value of "'. self::_shown( (string) $attribute ). '" of "'. self::_shown( $name ). '" begins like a source and is neither ~name where that is read, a placeholder of the kernel nor a field of a placeholder type of elements';

				// An address that is written into the block is one a link is drawn for: no scheme that runs a script, no other host by
				// two slashes. The drawing drops such a target; a block that carries one is no block
				foreach( (array) ( $node['a'] ?? [] ) as $attribute => $value )
					if( ( $schema['attributes'][$attribute]['type'] ?? '' ) === 'link' && is_string( $value ) === true && $value !== '' && $value[0] !== '~'
						&& \Nino\Components::address( $value ) === false )
						return 'the address in "'. self::_shown( (string) $attribute ). '" of "'. self::_shown( $name ). '" is none a link is drawn for';

				if( is_array( $node['c'] ?? null ) === true ) {

					$problem = self::_calls( $registry, $node['c'], $root, false, $inside, $calls, $looks, $frame );

					if( $problem !== null )
						return $problem;
				}
			}

			return null;
		}
		/**
		 *	Whether a source is one a FRAME may read where a block of the pages may not: of a call whose first word is a text, a key of the text of the project
		 *	- the form a person gives a key (\Nino\Text::isGrammarKey(): a namespace and three words, so no
		 *	segment of dots, no bracket, no control character, no backslash, nothing of /nino, /_nino or /_admin) of at most FRAME_KEY_LENGTH bytes, under a prefix
		 *	of FRAME_TEXT_ALLOWED and under none of FRAME_TEXT_EXCEPT - and of a call
		 *	of a component that draws the logo (its schema says 'logo') whose first word is a picture, the logo of the site and its dark one. Only the FORM is looked at: a key that is not there is a text that is not
		 *	there, drawn as the page draws it, since a package comes from another site. Neither is a source of elements, a loop or a key of the
		 *	configuration, the accounts or the session
		 *
		 *	@param		string		$written
		 *	@param		string		$kind					What the first word of the component is: text, image, link or none
		 *	@param		bool			$logo					The schema of the component says 'logo': only a logo reads the picture of the site
		 *
		 *	@return 	bool
		 */
		private static function _frameReads( string $written, string $kind, bool $logo ): bool {

			if( $kind === 'image' )
				return $logo === true && in_array( $written, self::FRAME_PICTURES, true );

			return $kind === 'text' && strlen( $written ) <= self::FRAME_KEY_LENGTH && \Nino\Text::isGrammarKey( $written ) && self::_frameKey( $written );
		}

		/**
		 *	Whether a text key is under a prefix a frame may read and under none that is left out (FRAME_TEXT_ALLOWED, FRAME_TEXT_EXCEPT)
		 *
		 *	@param		string		$key
		 *
		 *	@return 	bool
		 */
		private static function _frameKey( string $key ): bool {

			/** @var list<string> $except */
			$except = self::FRAME_TEXT_EXCEPT;

			foreach( $except as $left )
				if( str_starts_with( $key, $left ) === true )
					return false;

			foreach( self::FRAME_TEXT_ALLOWED as $prefix )
				if( str_starts_with( $key, $prefix ) === true )
					return true;

			return false;
		}

		/**
		 *	Whether a source or a value that is written like one is something a block may read
		 *
		 *	@param		string			$written
		 *	@param		bool				$named				~name may stand where it is
		 *	@param		string|null	$type					The type of the loop the call is in
		 *
		 *	@return 	bool
		 */
		private static function _reads( string $written, bool $named, ?string $type ): bool {

			if( $written[0] === '~' )
				return $named === true && strlen( $written ) <= 1 + 2 * \Nino\Components::NAME_LENGTH && preg_match( self::SOURCE, $written ) === 1;

			if( isset( \Nino\Images::PLACEHOLDERS[$written] ) === true )
				return true;

			return $type !== null && $written[0] === '.' && isset( \Nino\Elements::PLACEHOLDERS[$type]['model'][substr( $written, 1 )] ) === true;
		}

		/**
		 *	Whether a block of the place may put out the block of a feature with the same key and say nothing of it: the project and the theme
		 *
		 *	@param		string		$origin				The origin of the block that keeps the key
		 *
		 *	@return 	bool
		 */
		private static function _covers( string $origin ): bool {

			return $origin === 'project' || $origin === \Nino\Packages::THEME;
		}

		/**
		 *	Say what a request found wrong with a block, once for the request
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$what					Which thing it is about
		 *	@param		string		$message
		 *
		 *	@return 	void
		 */
		private static function _said( array &$appData, string $what, string $message ): void {

			if( isset( $appData[self::SAID][$what] ) === true )
				return;

			$appData[self::SAID][$what] = true;

			trigger_error( $message, E_USER_WARNING );
		}

		/**
		 *	What a message may say of a name it was found under: printable characters and not many
		 *
		 *	@param		string		$name
		 *
		 *	@return 	string
		 */
		private static function _shown( string $name ): string {

			return (string) preg_replace( '/[^\x20-\x7E]/', '?', substr( $name, 0, 60 ) ). ( strlen( $name ) > 60 ? '...' : '' );
		}
	}

}
