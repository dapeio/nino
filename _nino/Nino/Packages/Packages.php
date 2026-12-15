<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Packages						What comes from outside as a folder of files: a feature, a theme - looked at, put in place, taken away
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Packages					The one mechanism for the two kinds of package: the files of a package are checked in memory, written to a staging
	 *										folder below data/, and exchanged for the folder the package lives in, under the lock of the features. Where the
	 *										files come from - an archive read by \Nino\Archive, a folder - is not its business.
	 *
	 *										kind		lives in															what it may hold
	 *										feature	features/<Directory>/									code: the rules of the archive are all
	 *										theme		private/packages/themes/<key>/				theme.json, theme.css, parts/<group>/part.json and part.css, parts/<group>/looks/<component>.<look>.css,
	 *																																blocks/<block>/ (block.json, block.tpl, variants/<name>.tpl, text/<xx_XX>.json, images/<slot>.<ext>), preview.webp,
	 *																																LICENSE.txt, README.md
	 *
	 *										A theme is data and has no code, and what it holds is a list of paths of forms: a file that
	 *										no form names is refused with its path, whatever it is called (a php file, an .htaccess, a script, a hidden file). Each
	 *										of the files a form names is read by the rules of what reads it later: a part and the css of a look by \Nino\Components::partProblems()
	 *										(the "tokens" of a part, the values it sets, are held to their form only: what a token takes is judged by the one who writes them to a stylesheet, with
	 *										\Nino\Components::validValue()), theme.css by
	 *										\Nino\Components::themeProblems(), a block by \Nino\Blocks::validate(), a picture by \Nino\Images::size() and
	 *										\Nino\Images::cleanSvg(). A package with one file that is refused is refused as a whole; nothing of it is written. A svg is
	 *										written as the picture cleanSvg() rebuilds, never as it came. private/ is never served, and no reader includes a file
	 *										of a package. The packages are not in a backup: they come from the catalogue again, and nothing of a site hangs on them.
	 *
	 *										shape() says what a path is in a package, check() what a set of files is, and read() reads a folder of files as a package without
	 *										placing it: what has no form is left out of what it reads and named, and the files it answers are what check() takes.
	 *
	 *										What is refused is answered as [ 'code' => a key of WHY, 'path' => the file or folder, '' for the package, 'params' => the
	 *										words that go into the sentence of the code ] - why() makes the English sentence for the log, and a tool says it in
	 *										its own words by the code.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Packages {

		// The kinds of package
		public const string FEATURE = 'feature';
		public const string THEME = 'theme';
		public const array KINDS = [ self::FEATURE, self::THEME ];

		// Where the files of a package are written before they are exchanged for the folder, below the project's data; and where themes live
		public const string STAGING = '/data/.packages';
		public const string ROOT = '/private/packages';
		public const array FOLDERS = [ self::THEME => 'themes' ];

		// How old a staging folder or a folder that was put aside is when the next change removes it: the lock says that none is at work, but a
		// file system may know no lock, and a change that is younger than this may be at work
		public const int WORK_AGE = 600;

		// How much a package may be: files, and bytes of them together. A feature is the largest thing there is (1.7 MB unpacked of the largest one); a theme
		// carries its pictures and its blocks. Whatever passes a limit is refused, never cut
		public const array LIMITS = [
			self::FEATURE	=> [ 'files' => 2000, 'bytes' => 25165824 ],
			self::THEME		=> [ 'files' => 1000, 'bytes' => 16777216 ],
		];

		// How much a file may be: json and css of a part, a text of a licence or a manual, the picture of the tile of a package, and how deep a json is
		public const int MAX_JSON = 32768;
		public const int MAX_CSS = 65536;
		public const int MAX_TEXT = 65536;
		public const int MAX_PREVIEW = 262144;
		public const int DEPTH = 8;

		// How many parts a theme may have: the number the reader of the themes takes
		public const int MAX_PARTS = 40;

		// Why a package or a file of it is refused, or a change is not made: one sentence each, %s where a name or a number goes. The sentence is English, for
		// the log; a tool says it in its own words by the code. Where the answer has a path, the sentence is the rest of one that begins with it
		public const array WHY = [
			'kind'						=> 'there is no kind of package "%s"',
			'key'							=> '"%s" is no key of a package: a slug of lower case letters, digits and hyphens, at most %s characters',
			'empty'						=> 'the package holds no file',
			'parts-many'			=> 'the theme has more than %s parts',
			'files-many'			=> 'the package holds more than %s files',
			'bytes-many'			=> 'the files of the package are more than %s bytes together',
			'path'						=> 'the path is no path of plain segments',
			'twice'						=> 'the file is the file "%s" in another spelling',
			'not-allowed'			=> 'the file is no file of a %s',
			'missing'					=> 'the %s has no %s',
			'long'						=> 'the file is longer than %s bytes',
			'text'						=> 'the file is no text of utf-8 without a null byte',
			'json'						=> 'the file is no json map of at most %s levels',
			'file-key'				=> '"%s" is no key of a %s - there are %s',
			'file-slug'				=> '"%s" is a slug of lower case letters, digits and hyphens, at most %s characters',
			'file-version'		=> '"version" is major.minor.patch',
			'file-words'			=> '"%s" is a string or a locale => string map, with no empty text',
			'file-map'				=> '"%s" is a map',
			'file-frames'			=> '"frames" is { header: the name of a block, footer: the name of a block }, with a slug of lower case letters, digits and hyphens, at most %s characters, for each, and nothing else',
			'frames-side'			=> '"frames.%s" names the block "%s", whose category is "%s": the block of the %s of the site is of the category "%s"',
			'file-markup'			=> '"%s" holds markup: a name and a description are text, with no <, > or [[',
			'identity'				=> '"key" is "%s" and the package is installed as "%s"',
			'part-claims'			=> '"%s" is a component of the project: a part of a group the project does not have names components of its own',
			'part-key'				=> '"%s" is no key of a part - there are %s',
			'part-contract'		=> '"contract" names the feature and the versions of it the part is for, as cards@^1.0',
			'page-contract'		=> 'the contract of the page is kernel@<constraint>',
			'page-css'				=> 'the page has no stylesheet: its part is part.json alone',
			'page-keys'				=> 'the part of the page has a contract, tokens, looks and a standard',
			'page-token'			=> 'the token "%s" of the page is a name of lower case words joined by hyphens, without --page-, with a value that is a share, a length, a number, a time or a word',
			'page-looks'			=> 'looks of the page: the one component "page" with a map of at most %s looks, each a slug of lower case words joined by hyphens, but not regular, with { label, tokens, directions, hidden - true or false, ground - a word of the grounds but none, and where it was taken from a theme, source }',
			'page-look-token'	=> 'the token "%2$s" of the look "%1$s" of the page is a name of lower case words joined by hyphens, without --page-, with a value that is a share, a length, a number, a time or a word',
			'page-standard'		=> 'standard of the page: the component "page" and the name of a look of the page, or regular',
			'page-look-css'		=> 'the css of the look "%s" of the page breaks the rules of a look of the page: %s',
			'group-feature'		=> 'the contract names "%s", the group is the feature "%s"\'s',
			'part-token'			=> 'the token "%s" is no token named <component>.<name> with a value that is a share, a length, a number, a time or a word',
			'looks'					=> 'looks of "%s": a component of the group, with a map of at most %s looks, each a slug with { label, ground - a word of the attribute ground of the component, but none -, directions - one to three different words of the directions in their order, and where it was taken from a theme, source }',
			'look-token'			=> 'the tokens of the look "%2$s" of "%1$s": a map of <component>.<name> of that component to a value that is a share, a length, a number, a time or a word, and none for the look regular',
			'look-file'				=> 'the file is the css of a look that the part.json of the part does not declare under "looks"; the part of the page has the files page.<look>.css, one for a look of looks.page',
			'mod'							=> 'mods of "%s": a component of the group, with a map of additions, each a word of one axis of the additions (%s) with { tokens }',
			'mod-tokens'			=> 'the tokens of the addition "%2$s" of "%1$s": a map of <component>.<name> of that component to a value that is a share, a length, a number, a time or a word, at least one',
			'mod-look'				=> 'the addition "%2$s" of "%1$s" is a look of that component in the part: a word is an addition or a look of a component, not both',
			'file-license'		=> '"license" is a short word of letters, digits and . + - , at most %s characters',
			'file-source'			=> '"source" is { theme: the key of a theme, name: its name, version: its version }, and nothing else',
			'unreadable'			=> 'the folder or the file cannot be read',
			'standard'				=> 'standard of "%s": the component of the group and the name of a look',
			'css'							=> 'the css of the part breaks the rules of a part: %s',
			'theme-css'				=> 'the css of the theme breaks the rules of a theme\'s css: %s',
			'part-json'				=> 'the part has no part.json',
			'block'						=> 'the block is refused: %s',
			'preview'					=> 'the picture is no webp picture of at most %s bytes and %s pixels on a side',
			'manifest'				=> 'the archive does not hold a valid feature',
			'promised'				=> 'the archive holds "%s" %s, the catalogue promised "%s" %s',
			'unfit'						=> 'the archive holds "%s" %s, which requires Nino %s%s',
			'busy'						=> 'another change of the features is running',
			'unlockable'			=> 'the packages cannot be locked for a change',
			'stage'						=> 'the staging folder cannot be written',
			'swap'						=> 'the folder of the package cannot be exchanged',
			'absent'					=> 'the package is not installed',
			'remove'					=> 'the folder of the package could not be removed',
		];

		// What a name of a folder, a part and a block, of a picture, of a contract and of a version is
		private const string SLUG = '[a-z][a-z0-9]*(?:-[a-z0-9]+)*';
		private const string WORD = '[a-z0-9]+(?:-[a-z0-9]+)*';
		private const string LOCALE = '[a-z]{2}_[A-Z]{2}';
		private const string CONTRACT = '/^([a-z][a-z0-9-]{0,39})@([0-9A-Za-z.^~<>=!*| ,-]{1,40})$/D';
		private const string VERSION = '/^\d{1,4}\.\d{1,4}\.\d{1,4}(?:-[A-Za-z0-9.]{1,20})?$/D';

		// What a part.json may say: the values it sets the tokens of the group to, the looks it names, and the additions of its components
		private const array PART_KEYS = [ 'contract', 'tokens', 'looks', 'standard', 'source', 'mods' ];
		private const array THEME_KEYS = [ 'key', 'version', 'name', 'description', 'license', 'brand', 'frames', 'source' ];
		private const int MAX_LOOKS = 8;

		// What a license is, in the list of themes: a short word, and the form of a name of a token: <component>.<name>
		private const string LICENSE = '/^[A-Za-z0-9.+-]{1,32}$/D';
		private const string TOKEN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';

		/**
		 *	Why a package is refused or a change is not made, as the sentence of the log
		 *
		 *	@param		array			$problem			What check(), place() or remove() answered
		 *
		 *	@return 	string
		 */
		public static function why( array $problem ): string {

			$sentence = vsprintf( self::WHY[$problem['code']] ?? '%s', array_map( 'strval', (array) ( $problem['params'] ?? [] ) ) );

			return ( ( $problem['path'] ?? '' ) === '' ? '' : self::_shown( (string) $problem['path'] ). ': ' ). $sentence;
		}

		/**
		 *	The folder a package lives in, absolute
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind					One of KINDS
		 *	@param		string		$key					The key of a theme, the name of the folder of a feature; '' for the folder all of the kind live in
		 *
		 *	@return 	string										'' for a kind that is none or a key that is no name of a folder
		 */
		public static function dir( array &$appData, string $kind, string $key ): string {

			if( in_array( $kind, self::KINDS, true ) === false )
				return '';

			if( $kind === self::FEATURE ) {

				if( $key === '' )
					return \Nino\Features::dir();

				return preg_match( \Nino\Features::DIRECTORY_PATTERN, $key ) === 1 ? \Nino\Features::dir(). '/'. $key : '';
			}

			if( $key !== '' && ( strlen( $key ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $key ) !== 1 ) )
				return '';

			return \Nino\Filesystem::path( $appData, self::ROOT. '/'. self::FOLDERS[$kind]. ( $key === '' ? '' : '/'. $key ) );
		}

		/**
		 *	The themes that are installed: the folders of the kind whose theme.json says the key of the folder and a version
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind					THEME
		 *
		 *	@return 	array											key => version, sorted by key
		 */
		public static function installed( array &$appData, string $kind ): array {

			$parent = $kind === self::THEME ? self::dir( $appData, $kind, '' ) : '';
			$found = [];

			foreach( $parent !== '' && is_dir( $parent ) === true ? (array) scandir( $parent ) : [] as $name ) {

				if( is_string( $name ) === false || $name === '' || $name[0] === '.' || is_link( $parent. '/'. $name ) === true || is_dir( $parent. '/'. $name ) === false || self::dir( $appData, $kind, $name ) === '' )
					continue;

				$file = $parent. '/'. $name. '/theme.json';
				$bytes = is_file( $file ) === true && is_link( $file ) === false && (int) filesize( $file ) <= self::MAX_JSON ? @file_get_contents( $file ) : false;
				$says = $bytes === false ? null : self::identity( $kind, [ basename( $file ) => $bytes ] );

				if( $says !== null && $says['key'] === $name )
					$found[$name] = $says['version'];
			}

			ksort( $found );

			return $found;
		}

		/**
		 *	Whether the files of a package are what a package of the kind may be. Nothing is read from a disk or written to one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data - the register of the components it holds is what a part and a block are read against
		 *	@param		string		$kind					One of KINDS
		 *	@param		array			$files				path below the folder of the package => bytes, as \Nino\Archive::read() answers them
		 *
		 *	@return 	array|null								null where the package is good; else [ 'code' => a key of WHY, 'path' => the file or folder it is about, '' for the package, 'params' => [ ... ] ],
		 *																	the first fault by the order of the paths, files before what is made of them
		 */
		public static function check( array &$appData, string $kind, array $files ): ?array {

			if( in_array( $kind, self::KINDS, true ) === false )
				return self::_problem( 'kind', '', [ self::_shown( $kind ) ] );

			if( $files === [] )
				return self::_problem( 'empty' );

			$limits = self::LIMITS[$kind];

			if( count( $files ) > $limits['files'] )
				return self::_problem( 'files-many', '', [ $limits['files'] ] );

			$paths = array_map( 'strval', array_keys( $files ) );
			sort( $paths, SORT_STRING );

			$sum = 0;

			foreach( $paths as $path )
				$sum += is_string( $files[$path] ) === true ? strlen( $files[$path] ) : 0;

			if( $sum > $limits['bytes'] )
				return self::_problem( 'bytes-many', '', [ $limits['bytes'] ] );

			$seen = [];
			$folds = [];

			foreach( $paths as $path )
				$folds[strtolower( $path )] = true;

			$found = [ 'single' => [], 'parts' => [], 'blocks' => [] ];

			foreach( $paths as $path ) {

				$bytes = $files[$path];

				if( self::_plain( $path ) === false )
					return self::_problem( 'path', $path );

				$folded = strtolower( $path );

				// A name that is a file and a folder as well: the file system holds one of them
				foreach( explode( '/', $folded ) as $at => $segment )
					if( $at > 0 && isset( $folds[implode( '/', array_slice( explode( '/', $folded ), 0, $at ) )] ) === true )
						return self::_problem( 'path', $path );

				if( isset( $seen[$folded] ) === true )
					return self::_problem( 'twice', $path, [ $seen[$folded] ] );

				$seen[$folded] = $path;

				if( is_string( $bytes ) === false )
					return self::_problem( 'text', $path );

				if( $kind === self::FEATURE )
					continue;

				$shape = self::_shape( $path );

				if( $shape === null )
					return self::_problem( 'not-allowed', $path, [ 'theme' ] );

				$problem = self::_content( $shape, $path, $bytes );

				if( $problem !== null )
					return $problem;

				if( $shape['role'] === 'part-look' )
					$found['parts'][$shape['group']]['looks'][$shape['component']][$shape['look']] = $bytes;
				else if( isset( $shape['group'] ) === true )
					$found['parts'][$shape['group']][$shape['role']] = $bytes;
				else if( isset( $shape['block'] ) === true ) {

					if( $shape['role'] === 'block-text' )
						$found['blocks'][$shape['block']]['texts'][$shape['locale']] = $bytes;
					else if( $shape['role'] === 'block-variant' )
						$found['blocks'][$shape['block']]['variants'][$shape['variant']] = $bytes;
					else if( $shape['role'] === 'block-image' )
						$found['blocks'][$shape['block']]['pictures'][$shape['name']. '.'. $shape['type']] = $bytes;
					else
						$found['blocks'][$shape['block']][$shape['role']] = $bytes;
				}
				else
					$found['single'][$shape['role']] = $bytes;
			}

			if( $kind === self::FEATURE )
				return null;

			if( isset( $found['single']['theme.json'] ) === false )
				return self::_problem( 'missing', '', [ 'theme', 'theme.json' ] );

			$problem = self::_identity( 'theme.json', $found['single']['theme.json'] );

			if( $problem !== null )
				return $problem;

			if( count( $found['parts'] ) > self::MAX_PARTS )
				return self::_problem( 'parts-many', 'parts', [ self::MAX_PARTS ] );

			foreach( $found['parts'] as $group => $part ) {

				$problem = self::_part( $appData, $group, $part );

				if( $problem !== null )
					return $problem;
			}

			// The css of a theme as a whole: held to the rule of a part over the form of a class and of a token, so that it is valid on every site, whatever features it has on
			if( isset( $found['single']['theme-css'] ) === true ) {

				$problems = \Nino\Components::themeProblems( $found['single']['theme-css'] );

				if( $problems !== [] )
					return self::_problem( 'theme-css', 'theme.css', [ implode( '; ', $problems ) ] );
			}

			$categories = [];

			foreach( $found['blocks'] as $block => $parts ) {

				$where = 'blocks/'. $block;

				foreach( [ 'block-json' => 'block.json', 'block-tpl' => 'block.tpl' ] as $role => $name )
					if( isset( $parts[$role] ) === false )
						return self::_problem( 'missing', $where, [ 'block', $name ] );

				$reason = \Nino\Blocks::validate( $appData, (string) $block, [ 'json' => $parts['block-json'], 'tpl' => $parts['block-tpl'], 'texts' => $parts['texts'] ?? [], 'pictures' => $parts['pictures'] ?? [], 'variants' => $parts['variants'] ?? [] ] );

				if( is_string( $reason ) === true )
					return self::_problem( 'block', $where, [ $reason ] );

				$categories[(string) $block] = $reason['category'];
			}

			// The block a theme names as the header or the footer of the site is of the category of that side. A name of a block the theme does not have is no fault: deleting a
			// block of a theme must not make the theme one that is refused, and a site whose theme names no block of its own for a side has no header or footer there - the theme and
			// the workbench say so
			foreach( (array) ( self::_decode( $found['single']['theme.json'], self::MAX_JSON )['frames'] ?? [] ) as $side => $name )
				if( isset( $categories[$name] ) === true && $categories[$name] !== $side )
					return self::_problem( 'frames-side', 'theme.json', [ (string) $side, $name, $categories[$name], $side, $side ] );

			return null;
		}

		/**
		 *	How many entries an archive of a package of a kind may hold, as \Nino\Archive::read() and write() count them: the folder at the top, every folder below it and
		 *	every file. A folder holds at least one file, so a package of the most files LIMITS allows has at most as many folders as files
		 *
		 *	@param		string		$kind					One of KINDS
		 *
		 *	@return 	int												0 for a kind that is none
		 */
		public static function entries( string $kind ): int {

			return in_array( $kind, self::KINDS, true ) === true ? 2 * self::LIMITS[$kind]['files'] + 1 : 0;
		}

		/**
		 *	What a path is in a package of a kind: the role of the file, by the path alone - nothing is read
		 *
		 *	A theme answers 'theme.json', 'theme-css', 'part-json', 'part-css', 'part-look' (parts/<group>/looks/<component>.<look>.css), 'block-json', 'block-tpl',
		 *	'block-variant', 'block-text', 'block-image', 'preview.webp', 'LICENSE.txt' or 'README.md'. A feature has no list of forms: every path of plain segments is a 'file'.
		 *	What the path is as a file - its size, its content, whether the part it belongs to is there - is for check() to say
		 *
		 *	@param		string		$kind					One of KINDS
		 *	@param		string		$path					Below the folder of the package, with / between the segments
		 *
		 *	@return 	string|null								null where the kind is none or the path has no form: check() refuses it as not-allowed
		 */
		public static function shape( string $kind, string $path ): ?string {

			if( $kind === self::FEATURE )
				return self::_plain( $path ) === true ? 'file' : null;

			return $kind === self::THEME ? ( self::_shape( $path )['role'] ?? null ) : null;
		}

		/**
		 *	Read a folder on a disk as a package of a kind, without placing anything: the files that have a form, the paths that were left out and, where reading
		 *	itself breaks a limit, what is wrong. The files are what check() takes - it is the one that says whether they are a package
		 *
		 *	A path with a segment that begins with a dot (.git, .gitignore), a path that has no form by shape(), a link and what is neither a file nor a folder are left out
		 *	and named in 'skipped' - never an error, and never read; a folder that no form is below (node_modules, notes/) is named with a / at its end and not
		 *	entered. The limits of LIMITS and the size a file of its form may have count what is read; a folder that breaks one gives a problem and no files - it is
		 *	never cut. The folder itself is opened as it is given, a link to it as well
		 *
		 *	@param		string		$kind					One of KINDS
		 *	@param		string		$dir					The folder, absolute
		 *
		 *	@return 	array											[ 'files' => path => bytes, sorted by path; 'skipped' => the paths left out, sorted; 'problem' => null, or what reading found as
		 *																	check() answers a problem: kind, files-many, bytes-many, long for a file that is larger than its form allows, unreadable ]
		 */
		public static function read( string $kind, string $dir ): array {

			// A folder is the project's own, and nothing in it is trusted more than anything else the project holds: a link that is put in place of a file between the
			// check of it and the read is read (a window that is accepted, measured), a second name of a file (a hard link) is a file, and a .htaccess of a feature is a
			// dot path and left out like any other
			$answer = [ 'files' => [], 'skipped' => [], 'problem' => null ];

			if( in_array( $kind, self::KINDS, true ) === false ) {

				$answer['problem'] = self::_problem( 'kind', '', [ self::_shown( $kind ) ] );

				return $answer;
			}

			$bytes = 0;
			$problem = is_dir( $dir ) === true ? self::_walk( $kind, $dir, '', $answer['files'], $answer['skipped'], $bytes ) : self::_problem( 'unreadable' );

			$answer['skipped'] = array_values( array_unique( $answer['skipped'] ) );
			sort( $answer['skipped'], SORT_STRING );
			ksort( $answer['files'], SORT_STRING );

			if( $problem !== null )
				return [ 'files' => [], 'skipped' => $answer['skipped'], 'problem' => $problem ];

			return $answer;
		}

		/**
		 *	Whether a value is the source of a look, a part, a block or a theme: where it was taken from
		 *
		 *	@param		mixed			$source				{ theme: the key of the theme, name: its name, version: its version }, all three and nothing else
		 *
		 *	@return 	bool
		 */
		public static function sourceValid( mixed $source ): bool {

			if( is_array( $source ) === false || count( $source ) !== 3 || array_diff( array_keys( $source ), [ 'theme', 'name', 'version' ] ) !== [] )
				return false;

			return is_string( $source['theme'] ?? null ) === true && strlen( $source['theme'] ) <= \Nino\Components::NAME_LENGTH && preg_match( \Nino\Components::NAME, $source['theme'] ) === 1
				&& \Nino\Features::localizedValid( $source['name'] ?? null ) === true && self::_marked( $source['name'] ) === false
				&& is_string( $source['version'] ?? null ) === true && preg_match( self::VERSION, $source['version'] ) === 1;
		}

		/**
		 *	The key and the version a package says of itself in its theme.json: what the catalogue's entry is compared with. For a package that check() takes
		 *
		 *	@param		string		$kind					THEME
		 *	@param		array			$files				As check() takes them
		 *
		 *	@return 	array|null								[ 'key', 'version' ]; null for a kind that has none or a file that is no json map with them
		 */
		public static function identity( string $kind, array $files ): ?array {

			if( $kind !== self::THEME )
				return null;

			$json = self::_decode( (string) ( $files['theme.json'] ?? '' ), self::MAX_JSON );

			if( $json === null || is_string( $json['key'] ?? null ) === false || is_string( $json['version'] ?? null ) === false )
				return null;

			return [ 'key' => $json['key'], 'version' => $json['version'] ];
		}

		/**
		 *	Put the files of a package in the folder it lives in: checked, written to a staging folder, exchanged for the folder that is there - which is put
		 *	back where the exchange fails - and the staging folder removed however it ends. A svg is written as cleanSvg() rebuilds it. Under the lock
		 *	of the features: a change that finds it taken is not made, and anything a run that was cut off left behind is cleared first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind					One of KINDS
		 *	@param		string		$key					The key of a theme - the key its files say - or the name of the folder of a feature
		 *	@param		array			$files				As check() takes them
		 *	@param		\Closure|null						$verify				function( string $folder ): ?array - asked of the staging folder with the files written, before the exchange, and answering null where the
		 *																							package is good or what is wrong as check() does: what only the files on a disk can say, as the manifest of a feature, which is php that is
		 *																							included to be read
		 *
		 *	@return 	true|array								true where the package is in place; else what is wrong, as check() answers: nothing is changed
		 */
		public static function place( array &$appData, string $kind, string $key, array $files, ?\Closure $verify = null ): true|array {

			$target = self::dir( $appData, $kind, $key );

			if( $target === '' )
				return self::_failed( $kind, $key, in_array( $kind, self::KINDS, true ) === false ? self::_problem( 'kind', '', [ self::_shown( $kind ) ] ) : self::_problem( 'key', '', [ self::_shown( $key ), \Nino\Components::NAME_LENGTH ] ) );

			$problem = self::check( $appData, $kind, $files );

			if( $problem === null && $kind !== self::FEATURE ) {

				$says = (string) ( self::identity( $kind, $files )['key'] ?? '' );

				if( $says !== $key )
					$problem = self::_problem( 'identity', 'theme.json', [ $says, $key ] );
			}

			if( $problem !== null )
				return self::_failed( $kind, $key, $problem );

			$locked = \Nino\Features::lock( $appData );

			if( $locked !== true )
				return self::_problem( $locked === \Nino\Features::BUSY ? 'busy' : 'unlockable' );

			$stage = '';

			try {

				self::_sweep( $appData );

				\Nino\Filesystem::forceDir( $appData, self::STAGING );
				$stage = \Nino\Filesystem::path( $appData, self::STAGING ). '/'. $kind. '-'. $key. '-'. bin2hex( random_bytes( 6 ) );

				// Under the name the folder is to have: a manifest names the class of a feature by the name of its folder
				$new = $stage. '/'. basename( $target );

				if( @mkdir( $new, 0755, true ) === false )
					return self::_failed( $kind, $key, self::_problem( 'stage' ) );

				foreach( $files as $path => $bytes ) {

					$path = (string) $path;
					$content = $kind !== self::FEATURE && str_ends_with( $path, '.svg' ) === true ? \Nino\Images::cleanSvg( (string) $bytes ) : (string) $bytes;
					$file = $new. '/'. $path;

					if( $content === null || ( is_dir( dirname( $file ) ) === false && @mkdir( dirname( $file ), 0755, true ) === false && is_dir( dirname( $file ) ) === false )
						|| @file_put_contents( $file, $content ) !== strlen( $content ) )
						return self::_failed( $kind, $key, self::_problem( 'stage', $path ) );
				}

				$problem = $verify === null ? null : $verify( $new );

				if( $problem !== null )
					return self::_failed( $kind, $key, $problem );

				return self::_swap( $appData, $kind, $key, $target, $new );
			}
			finally {

				if( $stage !== '' )
					\Nino\Filesystem::removeDir( $stage );

				\Nino\Features::unlock( $appData );
			}
		}

		/**
		 *	Take a theme away. What uses it is no reason to keep it: a site never hangs on a package, it draws from the copies it keeps. A feature
		 *	is taken away by \Nino\Features::remove(), which asks that it is switched off first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind					THEME
		 *	@param		string		$key					The key of the theme
		 *
		 *	@return 	true|array								true where it is gone; else what is wrong, as check() answers
		 */
		public static function remove( array &$appData, string $kind, string $key ): true|array {

			$target = $kind === self::THEME ? self::dir( $appData, $kind, $key ) : '';

			if( $target === '' || $key === '' )
				return self::_failed( $kind, $key, $kind !== self::THEME ? self::_problem( 'kind', '', [ self::_shown( $kind ) ] ) : self::_problem( 'key', '', [ self::_shown( $key ), \Nino\Components::NAME_LENGTH ] ) );

			$locked = \Nino\Features::lock( $appData );

			if( $locked !== true )
				return self::_problem( $locked === \Nino\Features::BUSY ? 'busy' : 'unlockable' );

			try {

				self::_sweep( $appData );

				// What an exchange that was cut off put aside is not to come back after the package is gone
				foreach( (array) scandir( dirname( $target ) ) as $name )
					if( is_string( $name ) === true && preg_match( '/^\.previous-'. preg_quote( $key, '/' ). '-[a-f0-9]{12}$/D', $name ) === 1 && is_link( dirname( $target ). '/'. $name ) === false )
						\Nino\Filesystem::removeDir( dirname( $target ). '/'. $name );

				// A link is dropped and what it points at is left, as Features::remove() does
				if( is_link( $target ) === true ) {

					$dropped = @unlink( $target ) === true;
					self::_forget( $appData, $kind );

					return $dropped === true ? true : self::_failed( $kind, $key, self::_problem( 'remove' ) );
				}

				if( is_dir( $target ) === false )
					return self::_problem( 'absent' );

				// Out of the way in one step, then deleted: a request that reads in between sees the package whole or not at all
				$aside = dirname( $target ). '/.removing-'. $key. '-'. bin2hex( random_bytes( 6 ) );

				if( @rename( $target, $aside ) === false )
					return self::_failed( $kind, $key, self::_problem( 'remove' ) );

				\Nino\Filesystem::removeDir( $aside );
				self::_forget( $appData, $kind );

				return is_dir( $aside ) === false ? true : self::_failed( $kind, $key, self::_problem( 'remove' ) );
			}
			finally {
				\Nino\Features::unlock( $appData );
			}
		}

		/**
		 *	Clear what a run that was cut off left: a staging folder and a folder that was put aside, which is put back where the exchange never came
		 *	to put the new one in its place. Under the lock, which place() and remove() take for themselves
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	true|array								true, or the answer of a lock that is taken
		 */
		public static function sweep( array &$appData ): true|array {

			$locked = \Nino\Features::lock( $appData );

			if( $locked !== true )
				return self::_problem( $locked === \Nino\Features::BUSY ? 'busy' : 'unlockable' );

			try {
				self::_sweep( $appData );
			}
			finally {
				\Nino\Features::unlock( $appData );
			}

			return true;
		}

		/**
		 *	The exchange of the folder of a package for a new one: the old one beside it, the new one in, the old one back where that fails
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind
		 *	@param		string		$key
		 *	@param		string		$target				The folder of the package
		 *	@param		string		$new					The folder with the files
		 *
		 *	@return 	true|array
		 */
		private static function _swap( array &$appData, string $kind, string $key, string $target, string $new ): true|array {

			$parent = dirname( $target );

			if( is_dir( $parent ) === false && @mkdir( $parent, 0755, true ) === false && is_dir( $parent ) === false )
				return self::_failed( $kind, $key, self::_problem( 'swap' ) );

			// opcache forgets what it compiled from these paths - before the exchange for the files that are there, after it for the ones that take their place
			if( $kind === self::FEATURE )
				\Nino\Features::invalidateOpcache( $target );

			$aside = '';

			if( is_dir( $target ) === true || is_link( $target ) === true || file_exists( $target ) === true ) {

				// Beside the folder, so that it is one file system and one rename; a link or a file in its place is not something to exchange
				$aside = $parent. '/.previous-'. $key. '-'. bin2hex( random_bytes( 6 ) );

				if( is_link( $target ) === true || is_dir( $target ) === false || @rename( $target, $aside ) === false )
					return self::_failed( $kind, $key, self::_problem( 'swap' ) );
			}

			if( self::_move( $appData, $new, $target ) === false ) {

				if( $aside !== '' ) {

					\Nino\Filesystem::removeDir( $target );
					@rename( $aside, $target );
				}

				return self::_failed( $kind, $key, self::_problem( 'swap' ) );
			}

			// Out of the way in one step, then deleted: .previous-* stands between the two moves and nowhere else
			if( $aside !== '' )
				self::_discard( $aside, $parent, $key );

			self::_forget( $appData, $kind );

			if( $kind === self::FEATURE ) {

				\Nino\Features::invalidateOpcache( $target );

				// The registry that was read before saw the folder as it was
				unset( $appData['./nino/features/all'] );
			}

			return true;
		}

		/**
		 *	Move a folder to a place that is not there: by rename, which is atomic, and where that fails - the two lie on file systems that are two - by copy and
		 *	delete, never into a folder that is there. './nino/packages/move', a closure ( string $from, string $to ): bool, stands in for the file system where a test
		 *	needs a move that fails, as './nino/fetch/stub' stands in for the network
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$from
		 *	@param		string		$to
		 *
		 *	@return 	bool
		 */
		private static function _move( array &$appData, string $from, string $to ): bool {

			$stub = $appData['./nino/packages/move'] ?? null;

			if( $stub instanceof \Closure )
				return $stub( $from, $to ) === true;

			if( @rename( $from, $to ) === true )
				return true;

			if( file_exists( $to ) === true || is_link( $to ) === true )
				return false;

			// Copied beside the place and moved in by one rename, so that a run that dies in the copy leaves no half of a package at the place
			$incoming = dirname( $to ). '/.incoming-'. basename( $to ). '-'. bin2hex( random_bytes( 6 ) );

			if( \Nino\Filesystem::copyDir( $from, $incoming ) === true && @rename( $incoming, $to ) === true )
				return true;

			\Nino\Filesystem::removeDir( $incoming );

			return false;
		}

		/**
		 *	The step of sweep(), under the lock
		 *
		 *	A staging folder is removed once it is older than WORK_AGE. A folder put aside by an exchange - .previous-<key>-<hex> - is put back
		 *	where the folder of its key is missing: the exchange was cut off between its two moves and the lock says no request is between them; where the
		 *	folder is there the exchange was done and what stands aside is the old one, which is removed once it is old enough. What a removal put aside -
		 *	.removing-<key>-<hex> - is never put back: it may be half deleted
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		private static function _sweep( array &$appData ): void {

			$staging = \Nino\Filesystem::path( $appData, self::STAGING );

			foreach( is_dir( $staging ) === true ? (array) scandir( $staging ) : [] as $name ) {

				if( is_string( $name ) === false || preg_match( '/^(?:feature|theme)-[A-Za-z0-9-]+-[a-f0-9]{12}$/D', $name ) !== 1 || is_link( $staging. '/'. $name ) === true || is_dir( $staging. '/'. $name ) === false )
					continue;

				if( self::_old( $staging. '/'. $name ) === true )
					\Nino\Filesystem::removeDir( $staging. '/'. $name );
			}

			foreach( self::KINDS as $kind ) {

				$parent = self::dir( $appData, $kind, '' );

				foreach( $parent !== '' && is_dir( $parent ) === true ? (array) scandir( $parent ) : [] as $name ) {

					if( is_string( $name ) === false || preg_match( '/^\.(previous|removing|incoming)-([A-Za-z0-9-]+)-[a-f0-9]{12}$/D', $name, $found ) !== 1 || is_link( $parent. '/'. $name ) === true || is_dir( $parent. '/'. $name ) === false )
						continue;

					$target = $parent. '/'. $found[2];

					if( $found[1] === 'previous' && file_exists( $target ) === false && is_link( $target ) === false ) {

						@rename( $parent. '/'. $name, $target );

						if( $kind === self::FEATURE ) {

							\Nino\Features::invalidateOpcache( $target );
							unset( $appData['./nino/features/all'] );
						}

						continue;
					}

					if( self::_old( $parent. '/'. $name ) === true )
						\Nino\Filesystem::removeDir( $parent. '/'. $name );
				}

				self::_forget( $appData, $kind );
			}
		}

		/**
		 *	Whether a folder of a run is older than WORK_AGE - or younger than now, which a clock that was set back makes it: it is not at work either
		 *
		 *	@param		string		$path
		 *
		 *	@return 	bool
		 */
		private static function _old( string $path ): bool {

			return abs( time() - (int) filemtime( $path ) ) > self::WORK_AGE;
		}

		/**
		 *	Delete a folder that was put aside: renamed to .removing-<key>-<hex> first, so that no half of it is ever taken for a package
		 *
		 *	@param		string		$aside
		 *	@param		string		$parent
		 *	@param		string		$key
		 *
		 *	@return 	void
		 */
		private static function _discard( string $aside, string $parent, string $key ): void {

			$going = $parent. '/.removing-'. $key. '-'. bin2hex( random_bytes( 6 ) );

			\Nino\Filesystem::removeDir( @rename( $aside, $going ) === true ? $going : $aside );
		}

		/**
		 *	What this request read of the blocks is not what the folders hold after a change of a theme
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$kind
		 *
		 *	@return 	void
		 */
		private static function _forget( array &$appData, string $kind ): void {

			if( $kind !== self::FEATURE )
				\Nino\Blocks::forget( $appData );
		}

		/**
		 *	One folder of read(): the files with a form are read, the rest is named. A limit that is broken ends the walk
		 *
		 *	@param		string		$kind
		 *	@param		string		$dir					The folder that is read, absolute
		 *	@param		string		$below				The folder in it that is walked, '' for the folder itself
		 *	@param		array			&$files				(reference) path => bytes
		 *	@param		array			&$skipped			(reference) The paths left out
		 *	@param		int				&$bytes				(reference) What is read so far
		 *
		 *	@return 	array|null								null, or what is wrong, as read() answers it
		 */
		private static function _walk( string $kind, string $dir, string $below, array &$files, array &$skipped, int &$bytes ): ?array {

			$names = @scandir( $below === '' ? $dir : $dir. '/'. $below );

			if( $names === false )
				return self::_problem( 'unreadable', $below );

			$limits = self::LIMITS[$kind];

			foreach( $names as $name ) {

				if( $name === '.' || $name === '..' || $name === '' )
					continue;

				$path = $below === '' ? $name : $below. '/'. $name;
				$disk = $dir. '/'. $path;

				// A dot names what a tool keeps beside the files (.git, .gitignore), a link points to what may be anywhere: neither is read, and none is followed
				if( $name[0] === '.' || is_link( $disk ) === true ) {

					$skipped[] = $path;

					continue;
				}

				if( is_dir( $disk ) === true ) {

					if( self::_branch( $kind, $path ) === false )
						$skipped[] = $path. '/';
					else {

						$problem = self::_walk( $kind, $dir, $path, $files, $skipped, $bytes );

						if( $problem !== null )
							return $problem;
					}

					continue;
				}

				$role = is_file( $disk ) === true ? self::shape( $kind, $path ) : null;

				if( $role === null ) {

					$skipped[] = $path;

					continue;
				}

				if( count( $files ) >= $limits['files'] )
					return self::_problem( 'files-many', '', [ $limits['files'] ] );

				$size = @filesize( $disk );
				$limit = self::_limit( $kind, $role );

				if( $size === false )
					return self::_problem( 'unreadable', $path );

				if( $size > $limit )
					return self::_problem( 'long', $path, [ $limit ] );

				if( $bytes + $size > $limits['bytes'] )
					return self::_problem( 'bytes-many', '', [ $limits['bytes'] ] );

				$content = @file_get_contents( $disk );

				if( $content === false || strlen( $content ) !== $size )
					return self::_problem( 'unreadable', $path );

				$bytes += $size;
				$files[$path] = $content;
			}

			return null;
		}

		/**
		 *	Whether a folder of a package has a path of a form below it - read() enters no other, so that a folder of notes or of modules is named and not walked
		 *
		 *	@param		string		$kind
		 *	@param		string		$path					The folder, below the folder of the package
		 *
		 *	@return 	bool
		 */
		private static function _branch( string $kind, string $path ): bool {

			if( $kind === self::FEATURE )
				return true;

			$slug = self::SLUG;

			return preg_match( '#^(?:parts|blocks|parts/'. $slug. '|parts/'. $slug. '/looks|blocks/'. $slug. '|blocks/'. $slug. '/(?:variants|text|images))$#D', $path ) === 1;
		}

		/**
		 *	How large a file of a role may be
		 *
		 *	@param		string		$kind
		 *	@param		string		$role					As shape() answers it
		 *
		 *	@return 	int
		 */
		private static function _limit( string $kind, string $role ): int {

			if( $kind === self::FEATURE )
				return self::LIMITS[$kind]['bytes'];

			return match( $role ) {
				'part-css', 'part-look', 'theme-css'	=> self::MAX_CSS,
				'block-json', 'block-text'	=> \Nino\Blocks::MAX_JSON,
				'block-tpl', 'block-variant'	=> \Nino\Blocks::MAX_TEMPLATE,
				'block-image'							=> \Nino\Blocks::MAX_PICTURE,
				'preview.webp'						=> self::MAX_PREVIEW,
				'LICENSE.txt', 'README.md'	=> self::MAX_TEXT,
				default									=> self::MAX_JSON,
			};
		}

		/**
		 *	The form of a path a package has: segments of plain characters, none of them empty or a dot or two, not deeper than the archive reader allows
		 *
		 *	@param		string		$path
		 *
		 *	@return 	bool
		 */
		private static function _plain( string $path ): bool {

			if( $path === '' || strlen( $path ) > 255 || preg_match( '#^[A-Za-z0-9_.-]{1,100}(?:/[A-Za-z0-9_.-]{1,100})*$#D', $path ) !== 1 )
				return false;

			$segments = explode( '/', $path );

			return count( $segments ) <= \Nino\Archive::DEPTH_MAX && array_intersect( $segments, [ '.', '..' ] ) === [];
		}

		/**
		 *	The form a file of a theme has, by its path
		 *
		 *	@param		string		$path
		 *
		 *	@return 	array|null								[ 'role', and 'group' | 'block', 'component', 'look', 'locale', 'variant', 'name', 'type' ] where the path is one of the forms; null for any other
		 */
		private static function _shape( string $path ): ?array {

			$slug = self::SLUG;
			$word = self::WORD;
			$locale = self::LOCALE;

			if( $path === 'theme.json' )
				return [ 'role' => $path ];

			if( $path === 'theme.css' )
				return [ 'role' => 'theme-css' ];

			if( preg_match( '#^parts/('. $slug. ')/part\.(json|css)$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH ? [ 'role' => 'part-'. $found[2], 'group' => $found[1] ] : null;

			if( preg_match( '#^parts/('. $slug. ')/looks/('. $slug. ')\.('. $slug. ')\.css$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH && strlen( $found[2] ) <= \Nino\Components::NAME_LENGTH && strlen( $found[3] ) <= \Nino\Components::NAME_LENGTH
					? [ 'role' => 'part-look', 'group' => $found[1], 'component' => $found[2], 'look' => $found[3] ] : null;

			if( preg_match( '#^blocks/('. $slug. ')/block\.(json|tpl)$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH ? [ 'role' => 'block-'. $found[2], 'block' => $found[1] ] : null;

			if( preg_match( '#^blocks/('. $slug. ')/variants/('. $slug. ')\.tpl$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH && strlen( $found[2] ) <= \Nino\Components::NAME_LENGTH ? [ 'role' => 'block-variant', 'block' => $found[1], 'variant' => $found[2] ] : null;

			if( preg_match( '#^blocks/('. $slug. ')/text/('. $locale. ')\.json$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH ? [ 'role' => 'block-text', 'block' => $found[1], 'locale' => $found[2] ] : null;

			if( preg_match( '#^blocks/('. $slug. ')/images/('. $word. ')\.(svg|webp|png|jpg)$#D', $path, $found ) === 1 )
				return strlen( $found[1] ) <= \Nino\Components::NAME_LENGTH && strlen( $found[2] ) <= 2 * \Nino\Components::NAME_LENGTH
					? [ 'role' => 'block-image', 'block' => $found[1], 'name' => $found[2], 'type' => $found[3] ] : null;

			if( in_array( $path, [ 'preview.webp', 'LICENSE.txt', 'README.md' ], true ) === true )
				return [ 'role' => $path ];

			return null;
		}

		/**
		 *	What a file of a form is by itself: not longer than its form allows, a text that is utf-8 without a null byte, a json that is a map of a depth that
		 *	is limited, a picture of its type
		 *
		 *	@param		array			$shape				As _shape() answers it
		 *	@param		string		$path
		 *	@param		string		$bytes
		 *
		 *	@return 	array|null
		 */
		private static function _content( array $shape, string $path, string $bytes ): ?array {

			$role = $shape['role'];

			if( $role === 'block-image' || $role === 'preview.webp' ) {

				// A raster picture is read against its type by the block it belongs to; a preview is read here. A svg is rebuilt by cleanSvg() where the block is read
				if( $role === 'block-image' )
					return strlen( $bytes ) > \Nino\Blocks::MAX_PICTURE ? self::_problem( 'long', $path, [ \Nino\Blocks::MAX_PICTURE ] ) : null;

				$size = strlen( $bytes ) <= self::MAX_PREVIEW ? \Nino\Images::size( $bytes ) : false;

				return $size !== false && $size['type'] === IMAGETYPE_WEBP && $size['width'] <= \Nino\Blocks::MAX_SIDE && $size['height'] <= \Nino\Blocks::MAX_SIDE
					? null : self::_problem( 'preview', $path, [ self::MAX_PREVIEW, \Nino\Blocks::MAX_SIDE ] );
			}

			$limit = self::_limit( self::THEME, $role );

			if( strlen( $bytes ) > $limit )
				return self::_problem( 'long', $path, [ $limit ] );

			if( str_contains( $bytes, "\0" ) === true || mb_check_encoding( $bytes, 'UTF-8' ) === false )
				return self::_problem( 'text', $path );

			if( str_ends_with( $path, '.json' ) === true && self::_decode( $bytes, $limit ) === null )
				return self::_problem( 'json', $path, [ self::DEPTH ] );

			return null;
		}

		/**
		 *	A json that is a map of names, of a depth that is limited
		 *
		 *	@param		string		$bytes
		 *	@param		int				$limit
		 *
		 *	@return 	array|null
		 */
		private static function _decode( string $bytes, int $limit ): ?array {

			if( strlen( $bytes ) > $limit )
				return null;

			try {
				$value = json_decode( $bytes, true, self::DEPTH, JSON_THROW_ON_ERROR );
			}
			catch( \JsonException ) {
				return null;
			}

			return is_array( $value ) === true && ( $value === [] || array_is_list( $value ) === false ) ? $value : null;
		}

		/**
		 *	The theme.json: the keys it has, the slug, the version, the words
		 *
		 *	@param		string		$file
		 *	@param		string		$bytes
		 *
		 *	@return 	array|null
		 */
		private static function _identity( string $file, string $bytes ): ?array {

			$json = (array) self::_decode( $bytes, self::MAX_JSON );

			foreach( array_keys( $json ) as $key )
				if( in_array( $key, self::THEME_KEYS, true ) === false )
					return self::_problem( 'file-key', $file, [ self::_shown( (string) $key ), 'theme', implode( ', ', self::THEME_KEYS ) ] );

			$key = $json['key'] ?? null;

			if( is_string( $key ) === false || preg_match( \Nino\Components::NAME, $key ) !== 1 || strlen( $key ) > \Nino\Components::NAME_LENGTH )
				return self::_problem( 'file-slug', $file, [ 'key', \Nino\Components::NAME_LENGTH ] );

			if( is_string( $json['version'] ?? null ) === false || preg_match( self::VERSION, $json['version'] ) !== 1 )
				return self::_problem( 'file-version', $file );

			foreach( [ 'name', 'description' ] as $words ) {

				if( \Nino\Features::localizedValid( $json[$words] ?? null ) === false )
					return self::_problem( 'file-words', $file, [ $words ] );

				if( self::_marked( $json[$words] ?? '' ) === true )
					return self::_problem( 'file-markup', $file, [ $words ] );
			}

			if( array_key_exists( 'license', $json ) === true && ( is_string( $json['license'] ) === false || preg_match( self::LICENSE, $json['license'] ) !== 1 ) )
				return self::_problem( 'file-license', $file, [ 32 ] );

			if( array_key_exists( 'source', $json ) === true && self::sourceValid( $json['source'] ) === false )
				return self::_problem( 'file-source', $file );

			if( isset( $json['brand'] ) === true && is_array( $json['brand'] ) === false )
				return self::_problem( 'file-map', $file, [ 'brand' ] );

			// frames: the block of the header and the block of the footer of the site, each a name of a block
			if( array_key_exists( 'frames', $json ) === true ) {

				$frames = $json['frames'];

				if( is_array( $frames ) === false || array_diff( array_keys( $frames ), [ 'header', 'footer' ] ) !== [] )
					return self::_problem( 'file-frames', $file, [ \Nino\Components::NAME_LENGTH ] );

				foreach( $frames as $name )
					if( is_string( $name ) === false || strlen( $name ) > \Nino\Components::NAME_LENGTH || preg_match( \Nino\Components::NAME, $name ) !== 1 )
						return self::_problem( 'file-frames', $file, [ \Nino\Components::NAME_LENGTH ] );
			}

			return null;
		}

		/**
		 *	Whether a name or a description holds markup. It is drawn in a list of the workbench and the catalogue: a tag or a call in it is a tag or a call there
		 *
		 *	@param		mixed			$words				A text, or a locale => text map
		 *
		 *	@return 	bool
		 */
		private static function _marked( mixed $words ): bool {

			foreach( is_array( $words ) === true ? $words : [ $words ] as $text )
				if( is_string( $text ) === true && preg_match( '/[<>]|\[\[/', $text ) === 1 )
					return true;

			return false;
		}

		/**
		 *	One part of a theme, a group of it: part.json against the group of the register where the project has the group, and part.css and the css of each look
		 *	against the rules of a part (\Nino\Components::partProblems(): a look's file is a stylesheet of the group like part.css). Where the project has not the
		 *	feature of the group, the components the part itself names stand for the ones of the group - the feature may come later, and a part the reader finds wrong
		 *	when it does is one that rests; where the feature is installed and switched off, the components its folder brings stand for them as well, and where it was removed, the ones its record keeps
		 *
		 *	The tokens are held to their form only, whatever the group: a name <component>.<name> and a short text. Whether the group has the token and its kind takes
		 *	the value is judged where the value is written to a stylesheet, which skips and names what it does not take: a feature that is updated or switched off
		 *	does not make a theme that was good a theme that is refused
		 *
		 *	The versions the contract names are not looked at: a part for a later version of a feature is installed, and the one who reads it says it is for a later one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$group
		 *	@param		array			$part					'part-json' => the text, 'part-css' => the text, 'looks' => component => look => the css; each may be missing
		 *
		 *	@return 	array|null
		 */
		private static function _part( array &$appData, string $group, array $part ): ?array {

			$where = 'parts/'. $group;

			if( isset( $part['part-json'] ) === false )
				return self::_problem( 'part-json', $where );

			$path = $where. '/part.json';
			$json = (array) self::_decode( $part['part-json'], self::MAX_JSON );
			$css = (string) ( $part['part-css'] ?? '' );

			foreach( array_keys( $json ) as $key )
				if( in_array( $key, self::PART_KEYS, true ) === false )
					return self::_problem( 'part-key', $path, [ self::_shown( (string) $key ), implode( ', ', self::PART_KEYS ) ] );

			if( is_string( $json['contract'] ?? null ) === false || preg_match( self::CONTRACT, $json['contract'], $contract ) !== 1 || \Nino\Features::constraintValid( $contract[2] ) === false )
				return self::_problem( 'part-contract', $path );

			if( $group === 'page' ) {

				// A file of a look of the page is page.<look>.css of a look that part.json declares under looks.page, and no other
				foreach( (array) ( $part['looks'] ?? [] ) as $component => $looks )
					foreach( array_keys( (array) $looks ) as $look )
						if( $component !== 'page' || is_array( $json['looks']['page'][$look] ?? null ) === false )
							return self::_problem( 'look-file', $where. '/looks/'. $component. '.'. $look. '.css' );

				return self::_page( $json, $contract, $css, $where, (array) ( $part['looks']['page'] ?? [] ) );
			}

			if( array_key_exists( 'source', $json ) === true && self::sourceValid( $json['source'] ) === false )
				return self::_problem( 'file-source', $path );

			foreach( [ 'tokens', 'looks', 'standard', 'mods' ] as $key )
				if( is_array( $json[$key] ?? [] ) === false || ( $key === 'tokens' && array_key_exists( 'tokens', $json ) === true && is_array( $json['tokens'] ) === false ) )
					return self::_problem( 'file-map', $path, [ $key ] );

			$declared = \Nino\Components::groups( $appData )[$group] ?? null;

			if( $declared !== null && $contract[1] !== $declared['feature'] )
				return self::_problem( 'group-feature', $path, [ $contract[1], $declared['feature'] ] );

			$claimed = [];

			foreach( [ 'tokens', 'looks', 'standard', 'mods' ] as $key )
				foreach( array_keys( (array) ( $json[$key] ?? [] ) ) as $name )
					$claimed[] = $key === 'tokens' ? explode( '.', (string) $name )[0] : (string) $name;

			$claimed = array_values( array_unique( array_filter( $claimed, static fn( string $name ): bool => strlen( $name ) <= \Nino\Components::NAME_LENGTH && preg_match( \Nino\Components::NAME, $name ) === 1 ) ) );
			$components = $declared !== null ? $declared['components'] : $claimed;

			// A group the project does not declare, whose part.json names no component, has none to hold the css against, and the empty list refused every class of
			// it: a preview of the lab answered 400 and a save 409 until the part was removed (measured with the lab of a project whose countdown feature is switched
			// off, a part.css with `.countdown { gap: 0; }` and with `--countdown-gap` set and read). The feature may come later, and the part is for its group, so
			// the group stands for its own component: the classes .<group> and .<group>-*, the tokens --<group>-*, and every check runs with that list. A group whose
			// components are named otherwise (the group `text` has html, spacer and text) does not follow the rule here, and its part is refused as before; so is a
			// group whose name would reach a component the register holds already (the group `section` and the component `section-wrap`)
			if( $declared === null && $claimed === [] && preg_match( \Nino\Components::NAME, $group ) === 1 && strlen( $group ) <= \Nino\Components::NAME_LENGTH
				&& array_filter( array_keys( \Nino\Components::components( $appData ) ), static fn( string $held ): bool => $held === $group || str_starts_with( $held, $group. '-' ) === true || str_starts_with( $group, $held. '-' ) === true ) === [] )
				$components = [ $group ];

			// A group the project does not have has no components yet, and the part says which are its own: not one that the register holds already, whichever
			// group it belongs to - the part would read the tokens of that group's component
			if( $declared === null && $claimed !== [] ) {

				$held = array_keys( \Nino\Components::components( $appData ) );
				$taken = array_values( array_intersect( $claimed, $held ) );

				if( $taken !== [] )
					return self::_problem( 'part-claims', $path, [ self::_shown( $taken[0] ) ] );
			}

			// A group of a feature that is installed and switched off rests: the feature brings its components, the register holds none of them, and a stylesheet of the
			// part may meet a sister of the component it styles (the look collection-table-price styles .collection-col, the look slider-cards styles .slide, measured
			// with the lab of a project whose collections or slider feature is switched off: the download of the pool was refused, a save and a restore answered
			// theme_fault). So the components the feature's folder brings stand beside the ones the part names, but for the ones the register holds for a group that is
			// declared - a class of those is still foreign. A feature that is removed rests the same way: \Nino\Features::remove() keeps the names of its components in
			// its record (the way \Nino\Blocks::_absent() reads them), and those stand beside the ones the part names. A feature the project never had has no
			// record, and the part is held to the components it names
			if( $declared === null ) {

				$feature = \Nino\Features::get( $appData, $contract[1] );
				$resting = null;

				if( $feature !== null && $feature['active'] === false )
					$resting = \Nino\Features::componentNames( $feature['dir'] );
				elseif( $feature === null && is_array( $record = ( (array) ( $appData[ \Nino\Features::STATE_KEY ] ?? [] ) )[ $contract[1] ] ?? null ) === true && is_array( $record['components'] ?? null ) === true )
					$resting = array_values( array_filter( $record['components'], static fn( mixed $entry ): bool => is_string( $entry ) === true && preg_match( \Nino\Components::NAME, $entry ) === 1 ) );

				if( $resting !== null ) {

					$held = array_keys( \Nino\Components::components( $appData ) );
					$components = array_values( array_unique( array_merge( $components, array_diff( $resting, $held ) ) ) );
				}
			}

			// A group of a feature the project has not installed - or has removed - rests, and the compiler of the theme feature skips it as absent, so no page meets
			// it while the feature is missing. Its styles meet the sisters of the component they style (the look slider-cards styles .slide, the look tabs-vertical reads
			// --tab-radius, the look collection-table-boxed styles .collection-col), and the part names only the components it styles: a theme with such a look was refused
			// by the check and the pool of the lab could not be downloaded (measured on a project with no slider, tabs or collections: theme_fault on the upload check,
			// 400 on the download of the pool). A part that names components therefore rests when the css finds a class or a token that no component of the register
			// holds, and that is no class or token of the page or of the brand either; every other finding, a class or token that a component of the register holds
			// among them, and the check of the claims above, stands. A part that names no component keeps the rule above. The feature may come later, and the group
			// is then declared and the part is checked as one of it. The limit: a style that is wrong for the feature of its own group - a class or a token no component of the
			// feature has (.slidr-x, :not(.slide)), or one of ANOTHER feature that is not installed - rests here, and is refused when its feature is installed (the build of the
			// theme refuses, the activation answers 409 theme_fault, and the lab answers theme_fault on the take of a look of the pool; measured with the slider feature)
			$rests = $declared === null && $claimed !== [] && \Nino\Features::get( $appData, $contract[1] ) === null;

			// A token is held to its form: <component>.<name>, and a value that has the form of a value of some kind - a share, a length, a number, a time or a word
			// (\Nino\Components::validForm(), which needs no register). The group and the kind of the token are not asked - the project may have a feature of another
			// version than the one the theme was written for - and whether the token takes the value is the business of the one who writes it to a stylesheet
			foreach( (array) ( $json['tokens'] ?? [] ) as $key => $value )
				if( self::_tokenForm( $key, $value ) === false )
					return self::_problem( 'part-token', $path, [ self::_shown( (string) $key ) ] );

			foreach( (array) ( $json['looks'] ?? [] ) as $component => $words ) {

				if( is_string( $component ) === false || ( $declared !== null && in_array( $component, $components, true ) === false ) || is_array( $words ) === false || count( $words ) > self::MAX_LOOKS )
					return self::_problem( 'looks', $path, [ self::_shown( (string) $component ), self::MAX_LOOKS ] );

				$grounds = $declared !== null ? self::_groundWords( $appData, $component ) : null;

				foreach( $words as $name => $look )
					if( is_string( $name ) === false || preg_match( \Nino\Components::NAME, $name ) !== 1 || strlen( $name ) > \Nino\Components::NAME_LENGTH || self::_lookValid( $look, $grounds ) === false )
						return self::_problem( 'looks', $path, [ self::_shown( $component ), self::MAX_LOOKS ] );

				foreach( $words as $name => $look )
					if( array_key_exists( 'tokens', $look ) === true && self::_lookTokensValid( $look['tokens'], $component, $name ) === false )
						return self::_problem( 'look-token', $path, [ self::_shown( $component ), self::_shown( $name ) ] );
			}

			foreach( (array) ( $json['standard'] ?? [] ) as $component => $name )
				if( is_string( $component ) === false || is_string( $name ) === false || ( $declared !== null && in_array( $component, $components, true ) === false ) )
					return self::_problem( 'standard', $path, [ self::_shown( (string) $component ) ] );

			// The additions of a component: words of Components::MODS with token values, no label, no file and no ground. A word is an addition or a look of its component,
			// never both: the looks it can see are the ones part.json declares, the files of the part, and, for a group the project has, the looks of the schema
			$mods = [];

			foreach( \Nino\Components::MODS as $axis )
				$mods = array_merge( $mods, $axis );

			foreach( (array) ( $json['mods'] ?? [] ) as $component => $words ) {

				if( is_string( $component ) === false || ( $declared !== null && in_array( $component, $components, true ) === false ) || is_array( $words ) === false )
					return self::_problem( 'mod', $path, [ self::_shown( (string) $component ), implode( ', ', $mods ) ] );

				foreach( $words as $name => $mod )
					if( is_string( $name ) === false || in_array( $name, $mods, true ) === false || self::_modValid( $mod ) === false )
						return self::_problem( 'mod', $path, [ self::_shown( $component ), implode( ', ', $mods ) ] );

				foreach( $words as $name => $mod )
					if( self::_lookTokensValid( $mod['tokens'] ?? null, $component, $name ) === false || $mod['tokens'] === [] )
						return self::_problem( 'mod-tokens', $path, [ self::_shown( $component ), self::_shown( $name ) ] );

				$looks = array_merge( array_keys( (array) ( $json['looks'][$component] ?? [] ) ), array_keys( (array) ( $part['looks'][$component] ?? [] ) ), $declared !== null ? (array) ( \Nino\Components::components( $appData )[$component]['looks'] ?? [] ) : [] );

				foreach( array_keys( $words ) as $name )
					if( in_array( (string) $name, array_map( 'strval', $looks ), true ) === true )
						return self::_problem( 'mod-look', $path, [ self::_shown( $component ), self::_shown( (string) $name ) ] );
			}

			$problems = self::_partProblems( $appData, $css, $components, $rests );

			if( $problems !== [] )
				return self::_problem( 'css', $where. '/part.css', [ implode( '; ', $problems ) ] );

			// The css of a look belongs to a look that part.json declares, and keeps the rule of a part
			foreach( (array) ( $part['looks'] ?? [] ) as $component => $looks )
				foreach( (array) $looks as $look => $bytes ) {

					$file = $where. '/looks/'. $component. '.'. $look. '.css';

					if( isset( $json['looks'][$component][$look] ) === false )
						return self::_problem( 'look-file', $file );

					$problems = self::_partProblems( $appData, (string) $bytes, $components, $rests );

					if( $problems !== [] )
						return self::_problem( 'css', $file, [ implode( '; ', $problems ) ] );
				}

			return null;
		}

		/**
		 *	The rule of a part over a stylesheet, \Nino\Components::partProblems(); for a part that rests (see _part()) the findings of a class and of a token whose
		 *	name no component of the register, the page or the brand holds are left out
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$css
		 *	@param		array			$components		The names of the components the part stands for
		 *	@param		bool			$rests				Whether the part rests
		 *
		 *	@return 	array										One sentence each; [] where the stylesheet keeps the rule
		 */
		private static function _partProblems( array &$appData, string $css, array $components, bool $rests ): array {

			if( $rests === false )
				return \Nino\Components::partProblems( $css, $components );

			$findings = \Nino\Components::partFindings( $css, $components );

			// A list is cut at FINDINGS, and what is behind the cut is not seen: a stylesheet that is wrong in so many places does not rest, it is refused with the first of them
			if( count( $findings ) >= \Nino\Components::FINDINGS )
				return \Nino\Components::partProblems( $css, $components );

			$held = array_merge( array_keys( \Nino\Components::components( $appData ) ), [ 'page', 'brand' ] );
			$left = [];

			foreach( $findings as $found ) {

				// The name as it is written: the sentence shows a long name cut
				$name = (string) ( $found['name'] ?? '' );

				if( $found['code'] === 'class-foreign' && array_filter( $held, static fn( string $own ): bool => $name === $own || str_starts_with( $name, $own. '-' ) === true ) === [] )
					continue;

				if( ( $found['code'] === 'token-read' || $found['code'] === 'token-set' ) && array_filter( $held, static fn( string $own ): bool => str_starts_with( $name, '--'. $own. '-' ) === true ) === [] )
					continue;

				$left[] = $found['text'];
			}

			return array_values( array_unique( $left ) );
		}

		/**
		 *	Whether a token of a part has the form: a name <component>.<name> and a value of the form of a value of some kind, \Nino\Components::validForm() - a share,
		 *	a length, a number, a time or a word, which no rule, comment, string or call is
		 *
		 *	@param		mixed			$key
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		private static function _tokenForm( mixed $key, mixed $value ): bool {

			if( is_string( $key ) === false || preg_match( self::TOKEN, $key ) !== 1 )
				return false;

			foreach( explode( '.', $key ) as $name )
				if( strlen( $name ) > \Nino\Components::NAME_LENGTH )
					return false;

			return \Nino\Components::validForm( $value );
		}

		/**
		 *	Whether the entry of a look in "looks" is one: { label, ground, tokens, directions, and where it was taken from a theme, source }. The tokens are not asked here, see _lookTokensValid(). The ground is a word of
		 *	the contract of the grounds but none and, where the project has the group, one of the options of the attribute ground of the component
		 *
		 *	@param		mixed			$look
		 *	@param		array|null	$grounds			The words the component's attribute ground takes, none left out; [] for a component without it; null where
		 *																the project does not have the group - then the form is all that is asked, as for a token
		 *
		 *	@return 	bool
		 */
		private static function _lookValid( mixed $look, ?array $grounds ): bool {

			return is_array( $look ) === true && array_diff( array_keys( $look ), [ 'label', 'ground', 'tokens', 'directions', 'source' ] ) === [] && \Nino\Features::localizedValid( $look['label'] ?? null ) === true
				&& self::_marked( $look['label'] ) === false && ( array_key_exists( 'source', $look ) === false || self::sourceValid( $look['source'] ) === true )
				&& ( array_key_exists( 'directions', $look ) === false || \Nino\Components::directionsValid( $look['directions'] ) === true )
				&& ( array_key_exists( 'ground', $look ) === false || ( is_string( $look['ground'] ) === true && in_array( $look['ground'], $grounds ?? array_diff( \Nino\Components::GROUNDS, [ 'none' ] ), true ) === true ) );
		}

		/**
		 *	Whether the tokens of a look are a map of tokens of the component of the look, each held to its form as a token of a part is (_tokenForm()). Whether the group has
		 *	the token and whether its kind takes the value is not asked, as for the tokens of a part: the one who writes them to a stylesheet judges each. The look regular has no
		 *	class, so values for it would never apply: it takes no tokens, an empty map included
		 *
		 *	@param		mixed			$tokens
		 *	@param		string		$component
		 *	@param		string		$look
		 *
		 *	@return 	bool
		 */
		private static function _lookTokensValid( mixed $tokens, string $component, string $look ): bool {

			if( $look === 'regular' || is_array( $tokens ) === false )
				return false;

			foreach( $tokens as $key => $value )
				if( self::_tokenForm( $key, $value ) === false || str_starts_with( $key, $component. '.' ) === false )
					return false;

			return true;
		}

		/**
		 *	Whether the entry of an addition in "mods" is one: { tokens } and nothing else - the word is the name of the addition, so it has no label, and no css, ground or directions.
		 *	The tokens are not asked here, see _lookTokensValid()
		 *
		 *	@param		mixed			$mod
		 *
		 *	@return 	bool
		 */
		private static function _modValid( mixed $mod ): bool {

			return is_array( $mod ) === true && array_diff( array_keys( $mod ), [ 'tokens' ] ) === [];
		}

		/**
		 *	The words the attribute ground of a component takes for the ground of a look: its options but none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$component
		 *
		 *	@return 	array										[] for a component without that attribute
		 */
		private static function _groundWords( array &$appData, string $component ): array {

			$declared = \Nino\Components::components( $appData )[$component]['attributes']['ground'] ?? null;

			return is_array( $declared ) === true && is_array( $declared['options'] ?? null ) === true ? array_values( array_diff( $declared['options'], [ 'none' ] ) ) : [];
		}

		/**
		 *	The part of the page: a contract with the kernel, values of the tokens of the page, and looks of the page - no stylesheet of its own. A token is held to its
		 *	form only, like a token of a group: a name of lower case words joined by hyphens, without --page-, and a value of the form of a value of some kind,
		 *	\Nino\Components::validForm(). Whether the page has the token and whether its kind takes the value is for the one who writes the values to a stylesheet, which
		 *	skips and names what it does not take
		 *
		 *	A look of the page is looks.page.<look> = { label, tokens, directions, hidden, ground, source } and standard.page names the look a page that chooses none has. The tokens
		 *	of a look are held to the form of the tokens of the page; hidden is the switch of the tool that offers the looks, true or false; the ground is a word of the
		 *	grounds but none - the page has no attribute that names the words - and regular, the look of the page itself, is no name of a look. The css of a look is
		 *	the file parts/page/looks/page.<look>.css, held to the rule of \Nino\Components::pageLookProblems(): a file needs the entry of its look, an entry needs no file
		 *
		 *	@param		array			$json
		 *	@param		array			$contract			The parts of the match of the contract
		 *	@param		string		$css
		 *	@param		string		$where
		 *	@param		array			$files				The css of the looks, look => text
		 *
		 *	@return 	array|null
		 */
		private static function _page( array $json, array $contract, string $css, string $where, array $files ): ?array {

			$path = $where. '/part.json';

			if( $contract[1] !== 'kernel' )
				return self::_problem( 'page-contract', $path );

			if( trim( $css ) !== '' )
				return self::_problem( 'page-css', $where. '/part.css' );

			if( array_diff( array_keys( $json ), [ 'contract', 'tokens', 'looks', 'standard' ] ) !== [] )
				return self::_problem( 'page-keys', $path );

			$tokens = array_key_exists( 'tokens', $json ) === true ? $json['tokens'] : [];

			if( is_array( $tokens ) === false )
				return self::_problem( 'page-keys', $path );

			foreach( $tokens as $name => $value )
				if( self::_pageTokenValid( $name, $value ) === false )
					return self::_problem( 'page-token', $path, [ self::_shown( (string) $name ) ] );

			$looks = $json['looks'] ?? [];

			if( is_array( $looks ) === false || array_diff( array_keys( $looks ), [ 'page' ] ) !== [] || is_array( $looks['page'] ?? [] ) === false || count( $looks['page'] ?? [] ) > self::MAX_LOOKS )
				return self::_problem( 'page-looks', $path, [ self::MAX_LOOKS ] );

			$looks = (array) ( $looks['page'] ?? [] );

			foreach( $looks as $name => $look )
				if( is_string( $name ) === false || $name === 'regular' || preg_match( \Nino\Components::NAME, $name ) !== 1 || strlen( $name ) > \Nino\Components::NAME_LENGTH || self::_pageLookValid( $look ) === false )
					return self::_problem( 'page-looks', $path, [ self::MAX_LOOKS ] );

			foreach( $looks as $name => $look )
				foreach( (array) ( $look['tokens'] ?? [] ) as $token => $value )
					if( self::_pageTokenValid( $token, $value ) === false )
						return self::_problem( 'page-look-token', $path, [ self::_shown( (string) $name ), self::_shown( (string) $token ) ] );

			$standard = $json['standard'] ?? [];

			if( is_array( $standard ) === false || array_diff( array_keys( $standard ), [ 'page' ] ) !== [] || ( array_key_exists( 'page', $standard ) === true
				&& ( is_string( $standard['page'] ) === false || ( $standard['page'] !== 'regular' && isset( $looks[$standard['page']] ) === false ) ) ) )
				return self::_problem( 'page-standard', $path );

			foreach( $files as $name => $bytes ) {

				$problems = \Nino\Components::pageLookProblems( (string) $bytes, (string) $name );

				if( $problems !== [] )
					return self::_problem( 'page-look-css', $where. '/looks/page.'. $name. '.css', [ self::_shown( (string) $name ), implode( '; ', $problems ) ] );
			}

			return null;
		}

		/**
		 *	Whether a token of the page, or of a look of it, has the form: a name of lower case words joined by hyphens, without --page-, and a value of the form
		 *	of a value of some kind
		 *
		 *	@param		mixed			$name
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		private static function _pageTokenValid( mixed $name, mixed $value ): bool {
			return is_string( $name ) === true && strlen( $name ) <= \Nino\Components::NAME_LENGTH && preg_match( \Nino\Components::NAME, $name ) === 1 && \Nino\Components::validForm( $value ) === true;
		}

		/**
		 *	Whether the entry of a look of the page is one: { label, tokens, directions, hidden, ground, source }, the tokens a map - the form of each is asked by the caller,
		 *	which names the token - and nothing else
		 *
		 *	@param		mixed			$look
		 *
		 *	@return 	bool
		 */
		private static function _pageLookValid( mixed $look ): bool {

			return is_array( $look ) === true && array_diff( array_keys( $look ), [ 'label', 'tokens', 'directions', 'hidden', 'ground', 'source' ] ) === [] && \Nino\Features::localizedValid( $look['label'] ?? null ) === true
				&& self::_marked( $look['label'] ) === false && ( array_key_exists( 'tokens', $look ) === false || is_array( $look['tokens'] ) === true )
				&& ( array_key_exists( 'directions', $look ) === false || \Nino\Components::directionsValid( $look['directions'] ) === true )
				&& ( array_key_exists( 'hidden', $look ) === false || is_bool( $look['hidden'] ) === true ) && ( array_key_exists( 'source', $look ) === false || self::sourceValid( $look['source'] ) === true )
				&& ( array_key_exists( 'ground', $look ) === false || ( is_string( $look['ground'] ) === true && in_array( $look['ground'], array_diff( \Nino\Components::GROUNDS, [ 'none' ] ), true ) === true ) );
		}

		/**
		 *	An answer: the code of WHY, the file it is about and the words of its sentence
		 *
		 *	@param		string		$code
		 *	@param		string		$path
		 *	@param		array			$params
		 *
		 *	@return 	array
		 */
		private static function _problem( string $code, string $path = '', array $params = [] ): array {

			return [ 'code' => $code, 'path' => $path, 'params' => $params ];
		}

		/**
		 *	An answer that is a failure, said once in the log in the one sentence the log gets
		 *
		 *	@param		string		$kind
		 *	@param		string		$key
		 *	@param		array			$problem
		 *
		 *	@return 	array											The problem
		 */
		private static function _failed( string $kind, string $key, array $problem ): array {

			trigger_error( 'Packages: the '. self::_shown( $kind ). ' "'. self::_shown( $key ). '" was not changed: '. self::why( $problem ), E_USER_WARNING );

			return $problem;
		}

		/**
		 *	What a message may say of a name it was found under: printable characters and not many
		 *
		 *	@param		string		$name
		 *
		 *	@return 	string
		 */
		private static function _shown( string $name ): string {

			return (string) preg_replace( '/[^\x20-\x7E]/', '?', substr( $name, 0, 80 ) ). ( strlen( $name ) > 80 ? '...' : '' );
		}
	}

}
