<?php
declare(strict_types=1);

/**
 *	Nino
 *	blocks-smoke.php	Contract test for \Nino\Blocks - the pieces of a page a tool puts in, as data of a folder:
 *
 *											A. the five blocks of the test feature: listed, written back byte for byte, and drawn with their texts
 *											B. one rule of a block each: what makes a block fail, as a fault in an otherwise good block
 *											C. what a folder may hold - code, links, a name that is none - read from the project, a hook and a feature
 *											D. what is kept: the cache of what was read, the log that says it once, a file that changed
 *											E. variants: a template of their own, named in block.json - their files, the rules each is held to, the texts and slots of the block, the answer
 *											H. parts/: the shape of the folder a block may bring, taken or refused with its sentence, and kept in the stamp - nothing of it is read
 *											I. requires: a block that names the features it needs lets a call of a feature that is not installed rest - and nothing else of the register
 *
 *											The blocks are those of tests/fixtures/kit/Kit; what is told of the eight of Basis is in the suites of the feature Basis in the catalogue.
 *
 *	Usage: php tests/blocks-smoke.php
 */

// A project with the features of this run below one directory: the test feature of the kernel, a copy of the one of the fixtures
define( 'NINO_FEATURES_DIR', sys_get_temp_dir(). '/nino-blocks-features-'. getmypid() );
mkdir( NINO_FEATURES_DIR, 0755, true );
register_shutdown_function( static function(): void {
	@rmdir( NINO_FEATURES_DIR );
} );

/**	cp -r, before the kernel is loaded to do it	*/
function blocksCopy( string $from, string $to ): void {

	mkdir( $to, 0755, true );

	foreach( array_diff( (array) scandir( $from ), [ '.', '..' ] ) as $entry )
		if( is_dir( $from. '/'. $entry ) === true )
			blocksCopy( $from. '/'. $entry, $to. '/'. $entry );
		else
			copy( $from. '/'. $entry, $to. '/'. $entry );
}

blocksCopy( __DIR__. '/fixtures/kit/Kit', NINO_FEATURES_DIR. '/Kit' );

// Four features of the project's own: Aaa and Zzz that bring blocks (on where the test says so), Theme - the key of the feature of a theme - that brings blocks, and Gone that brings a component and is off
foreach( [ 'Aaa' => 'aaa', 'Zzz' => 'zzz', 'Theme' => 'theme', 'Gone' => 'gone' ] as $directory => $key ) {

	mkdir( NINO_FEATURES_DIR. '/'. $directory, 0755, true );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/'. $directory. ".php", "<?php\ndeclare(strict_types=1);\nnamespace Nino\\Modules {\n\tclass ". $directory. " {\n\t}\n}\n" );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/feature.php', "<?php\nreturn [ 'key' => '". $key. "', 'name' => '". $directory. "', 'version' => '1.0.0' ];\n" );
}

mkdir( NINO_FEATURES_DIR. '/Gone/components/gone-card', 0755, true );
mkdir( NINO_FEATURES_DIR. '/Gone/components/gone-head', 0755, true );

register_shutdown_function( static function(): void {
	\Nino\Filesystem::removeDir( NINO_FEATURES_DIR );
} );

require __DIR__. '/harness.php';

$ignored = ninoWarnings();
$root = dirname( __DIR__ );

/**
 *	A project with the test feature on, as \Nino\init() registers it, and the calls the templates of a page make that are no component
 *
 *	@return 	array										$appData
 */
function blocksSite(): array {

	$appData = ninoSandbox( 'blocks' );
	$appData['./nino/filesystem/path'] = dirname( __DIR__ );
	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Kit' ];
	$appData['/nino/html/navs'] = [ 'main', 'footer' ];

	\Nino\Features::registerComponents( $appData );

	foreach( [ 'template', 'assets', 'jstext', 'legal', 'privacy', 'json', 'imagevalues', 'csrf' ] as $shortcode )
		\Nino\Html::addShortcode( $appData, $shortcode, static fn(): string => '', null );

	return $appData;
}

/**
 *	The parts of a block that has nothing against it: a section with a title, a picture behind it and two languages
 *
 *	@return 	array										What \Nino\Blocks::validate() takes
 */
function blocksParts(): array {

	$words = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];

	return [
		'json'	=> json_encode( [
			'name'				=> $words( 'Probe', 'Probe' ),
			'description'	=> $words( 'Eine Probe', 'A probe' ),
			'category'		=> 'content',
			'rank'				=> 5,
			'images'			=> [ 'background' => [ 'placeholder' => '/nino/placeholder/landscape', 'width' => 800, 'height' => 600, 'label' => $words( 'Bild', 'Picture' ) ] ],
		] ),
		'tpl'		=> "[band-wrap id=\"probe\" image=\"~background\"]\n\t[band-row]\n\t\t[band-col id=\"probe-1\"]\n\t\t\t[band-title ~title]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]",
		'texts'	=> [ 'de_DE' => json_encode( [ '1-title' => 'Titel' ] ), 'en_US' => json_encode( [ '1-title' => 'Title' ] ) ],
	];
}

/**
 *	A block as files in a folder of blocks
 *
 *	@param		string		$dir					The folder of blocks
 *	@param		string		$key
 *	@param		array			$parts				See blocksParts(); 'variants' => the name of a variant => its template, optional
 *
 *	@return 	string										The folder of the block
 */
function blocksWrite( string $dir, string $key, array $parts ): string {

	mkdir( $dir. '/'. $key. '/text', 0755, true );
	file_put_contents( $dir. '/'. $key. '/block.json', $parts['json'] );
	file_put_contents( $dir. '/'. $key. '/block.tpl', $parts['tpl'] );

	foreach( $parts['texts'] as $locale => $text )
		file_put_contents( $dir. '/'. $key. '/text/'. $locale. '.json', $text );

	if( ( $parts['variants'] ?? [] ) !== [] )
		mkdir( $dir. '/'. $key. '/variants', 0755, true );

	foreach( $parts['variants'] ?? [] as $name => $source )
		file_put_contents( $dir. '/'. $key. '/variants/'. $name. '.tpl', $source );

	return $dir. '/'. $key;
}

/**
 *	What the next request would do: nothing of the last one is kept in the app data
 *
 *	@param		array 		&$appData			(reference)
 *
 *	@return 	void
 */
function blocksRequest( array &$appData ): void {

	unset( $appData['./nino/blocks/state'], $appData['./nino/blocks/said'], $appData['./nino/blocks/absent'], $appData['./nino/features/all'], $appData['./nino/features/listed'] );
}

/**
 *	A source drawn in a page of the test
 *
 *	@param		array 		&$appData			(reference)
 *	@param		string		$source
 *
 *	@return 	string
 */
function blocksDraw( array &$appData, string $source ): string {

	return \Nino\Components::render( $appData, \Nino\Markup::parse( $source, \Nino\Components::containers( $appData ) ), [ 'template' => 'page-x' ] );
}

$appData = blocksSite();
$own = ninoSandboxDir( $appData ). '/private/blocks';

// --- A. the blocks of the test feature -----------------------------------------------------------------

echo "\nA. The blocks that the test feature brings\n";

$all = \Nino\Blocks::all( $appData );
$wanted = [ 'hero', 'split', 'columns', 'head-line', 'foot-columns' ];

check( 'the five blocks of the test feature are listed, all of it and made of its components, and nothing is refused or said', array_keys( $all ) === array_values( array_filter( $wanted, static fn( string $key ): bool => isset( $all[$key] ) ) )
	&& count( $all ) === 5 && array_unique( array_column( $all, 'origin' ) ) === [ 'kit' ] && array_unique( array_merge( ...array_column( $all, 'features' ) ) ) === [ 'kit' ]
	&& \Nino\Blocks::rejected( $appData ) === [] && ninoWarnings() === [] );
check( 'they are listed by category and rank, the header and the footer last, each with its words in both languages', array_column( $all, 'category' ) === [ 'intro', 'content', 'content', 'header', 'footer' ]
	&& array_unique( array_map( static fn( array $block ): string => implode( ',', array_keys( $block['name'] ) ), $all ) ) === [ 'hero' => 'de_DE,en_US' ] );
check( 'a look the block names is told, with the component that has it', $all['columns']['looks'] === [ 'band-col' => [ 'card' ] ] && $all['hero']['looks'] === [] );

$back = true;
$drawn = [];
$buttons = [];
$appData['/nino/http/routes'] = [ 'GET://contact' => [ 'uri' => '/contact' ] ];

foreach( $all as $key => $listed ) {

	$block = \Nino\Blocks::get( $appData, $key );
	$dir = $root. '/tests/fixtures/kit/Kit/blocks/'. $key;
	$source = (string) file_get_contents( $dir. '/block.tpl' );
	$back = $back && $block['source'] === $source && \Nino\Markup::write( $block['tree'], \Nino\Components::containers( $appData ) ) === $source;

	// Put in a page as a tool does: the words of each source under the page and the id of the call that holds it
	$template = 'page-'. $key;
	$lines = [];

	foreach( $block['slots'] as $slot ) {

		$scope = $block['id']. ( $slot['scope'] === '' ? '' : '-'. $slot['scope'] );

		if( $slot['kind'] === 'image' )
			$appData['/nino/html/images']['/template/'. $template. '/'. $scope. '/'. substr( $slot['source'], 1 )] = [ 'label' => 'x', 'width' => 800, 'height' => 600, 'filename' => 'x.jpg', 'alt' => [] ];
		else
			$lines['/template/'. $template. '/'. $scope. '/'. substr( $slot['source'], 1 )] = $block['texts']['de_DE'][$slot['name']];
	}

	\Nino\Html::addFills( $appData, $lines, 'de_DE' );
	$html = \Nino\Components::render( $appData, $block['tree'], [ 'template' => $template ] );
	$drawn[$key] = $html !== '' && ninoWarnings() === [];

	$links = array_column( array_filter( $block['slots'], static fn( array $slot ): bool => $slot['kind'] === 'link' ), 'name' );

	foreach( $block['texts']['de_DE'] as $name => $text )
		$drawn[$key] = $drawn[$key] && ( in_array( $name, $links, true ) === true || str_contains( $html, htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ) );

	$buttons[$key] = [ preg_match_all( '/<(?:a|span) class="lever[ "]/', $html ), preg_match_all( '/<a class="lever[ "]/', $html ) ];

	$drawn[$key] = $drawn[$key] && ( $block['images'] === [] || str_contains( $html, '<img' ) );
}

check( 'each is written back byte for byte from its tree, the same text a tool is handed', $back === true );
check( 'each is drawn with its texts and its picture slot as a page that holds it, and says nothing in the log', array_keys( array_filter( $drawn ) ) === $wanted );

check( 'the buttons of the blocks are links whose target is a text of the block, and are links where the page it names is there', array_sum( array_column( $buttons, 0 ) ) === 3 && array_sum( array_column( $buttons, 1 ) ) === 3
	&& preg_match_all( '/<a class="lever/', blocksDraw( $appData, '[lever text="x" href="page:/nowhere" /]' ) ) === 0 );

$cards = \Nino\Blocks::get( $appData, 'columns' );
check( 'the sources of a block are named by the id above them: the words of the root by their name, those of a call with an id by the part of that id behind the root and the name', array_column( $cards['slots'], 'name' ) === [ 'title', 'text', 'a-title', 'a-text', 'b-title', 'b-text', 'c-title', 'c-text' ]
	&& $cards['slots'][2]['scope'] === 'a' && $cards['slots'][2]['source'] === '~title' && array_keys( $cards['texts'] ) === [ 'de_DE', 'en_US' ] && \Nino\Blocks::get( $appData, 'nobody' ) === null );

// The frames are made of rows and columns as a page is: the register finds nothing against them, and each holds its row
$frames = [];

foreach( [ 'head-line', 'foot-columns' ] as $frameKey ) {

	$frame = \Nino\Blocks::get( $appData, $frameKey );
	$frames[$frameKey] = [ \Nino\Components::check( $appData, $frame['tree'] ), str_contains( $frame['source'], '[band-row' ) ];
}

check( 'the header and the footer of the blocks are made of band-row and band-col, and the register finds nothing against either', $frames['head-line'] === [ [], true ] && $frames['foot-columns'] === [ [], true ] );

// A component of the test that says the root of the context it is drawn in: put into every column of a frame it is asked there, in the columns of the header and of the footer alike
$roots = new \ArrayObject();
\Nino\Components::addComponent( $appData, 'root-echo', [ 'label' => 'Root echo', 'in' => [ 'flow' ], 'offers' => [] ],
	static function( array &$appData, array $args, string $content, array $context ) use ( $roots ): string {
		$roots[] = [ $context['root'], $context['place'] ];
		return '';
	} );

$beside = static function( array $nodes ) use ( &$beside ): array {

	foreach( $nodes as $at => $node ) {

		if( is_array( $node['c'] ?? null ) === true )
			$nodes[$at]['c'] = $beside( $node['c'] );

		if( ( $node['n'] ?? '' ) === 'band-col' )
			$nodes[$at]['c'] = array_merge( (array) ( $nodes[$at]['c'] ?? [] ), [ [ 'n' => 'root-echo', 's' => '', 'a' => [], 'c' => null, 'o' => 0 ] ] );
	}

	return $nodes;
};
$answered = [];

foreach( [ 'head-line', 'foot-columns' ] as $frameKey ) {

	$roots->exchangeArray( [] );
	\Nino\Components::render( $appData, $beside( \Nino\Blocks::get( $appData, $frameKey )['tree'] ), [ 'template' => 'page-x' ] );
	$answered[$frameKey] = [ array_unique( array_column( $roots->getArrayCopy(), 0 ) ), array_unique( array_column( $roots->getArrayCopy(), 1 ) ) ];
}

check( 'a column of the header block is drawn under the root crown-wrap and one of the footer block under foot-wrap, the place of both being the column', $answered === [ 'head-line' => [ [ 'crown-wrap' ], [ 'band-col' ] ], 'foot-columns' => [ [ 'foot-wrap' ], [ 'band-col' ] ] ] );

// --- B. one rule each --------------------------------------------------------------------------------

echo "\nB. What a block must keep\n";

check( 'a block with nothing against it is one, and lists the picture slot it reads', is_array( \Nino\Blocks::validate( $appData, 'probe', blocksParts() ) ) && array_keys( \Nino\Blocks::validate( $appData, 'probe', blocksParts() )['images'] ) === [ 'background' ] );

$template = static function( string $from, string $to ): callable {
	return static function( array $parts ) use ( $from, $to ): array {
		$parts['tpl'] = str_replace( $from, $to, $parts['tpl'] );
		return $parts;
	};
};
$json = static function( callable $change ): callable {
	return static function( array $parts ) use ( $change ): array {
		$meta = json_decode( $parts['json'], true );
		$parts['json'] = json_encode( $change( $meta ) );
		return $parts;
	};
};
$text = static function( string $locale, callable $change ): callable {
	return static function( array $parts ) use ( $locale, $change ): array {
		$parts['texts'][$locale] = json_encode( $change( json_decode( $parts['texts'][$locale], true ) ) );
		return $parts;
	};
};

$faults = [
	'the template is not read as html+ (a call that is never closed)'							=> $template( '[/band-row]', '' ),
	'a name nobody registered'																											=> $template( '[band-title ~title]', '[nobody ~title]' ),
	'a call that has no schema ([template])'																				=> $template( '[band-title ~title]', '[band-title ~title][template /templates/html-header]' ),
	'[raw] with the content in it'																									=> $template( '[band-title ~title]', '[band-title ~title][raw]<b>x</b>[/raw]' ),
	'words between the calls, with no < in them'																		=> $template( '[band-title ~title]', '[band-title ~title]hello world' ),
	'html between the calls'																												=> $template( '[band-title ~title]', '<script>alert(1)</script>[band-title ~title]' ),
	'a textfill between the calls'																									=> $template( '[band-title ~title]', '[band-title ~title][[/project/company/general/name]]' ),
	'a textfill in the value of an attribute'																				=> $template( '[band-title ~title]', '[band-title ~title href="[[/project/company/general/name]]"]' ),
	'a component at a place that is not meant for it'																=> $template( '[band-row]', '[band-row][band-wrap][/band-wrap]' ),
	'a value outside what the attribute takes'																			=> $template( '[band-title ~title]', '[band-title ~title size="huge"]' ),
	'a source that is a text of the project'																				=> $template( '[band-title ~title]', '[band-title /project/company/general/name]' ),
	'a source that is a slot of a page'																							=> $template( '[band-title ~title]', '[band-title ~title][pic /template/page-home/hero/background]' ),
	'a picture that is no placeholder of the kernel'																=> static fn( array $parts ): array => $json( static fn( array $meta ): array => [ 'images' => [] ] + $meta )( $template( 'image="~background"', 'image="/logo"' )( $parts ) ),
	'a link that is a key of the project\'s'																				=> $template( '[band-title ~title]', '[band-title ~title href="/project/company/general/name"]' ),
	'an id inside that does not begin with the id of the root'											=> $template( 'id="probe-1"', 'id="other-1"' ),
	'an id inside, of a call that reads nothing, that does not begin with the id of the root'		=> $template( '[band-row]', '[band-row][band-col id="other"][/band-col]' ),
	'a template that is read and not written back as it stands (two spaces)'						=> $template( '[band-wrap id="probe"', '[band-wrap  id="probe"' ),
	'an id that stands twice'																												=> $template( '[band-row]', '[band-row][band-col id="probe-1"][/band-col]' ),
	'no id at the root'																															=> $template( 'id="probe" ', '' ),
	'two roots'																																			=> static fn( array $parts ): array => [ 'tpl' => $parts['tpl']. $parts['tpl'] ] + $parts,
	'a root that is no root'																												=> static fn( array $parts ): array => [ 'tpl' => '[band-row id="probe"][/band-row]' ] + $parts,
	'a template that is longer than 16 KB'																					=> static fn( array $parts ): array => [ 'tpl' => $parts['tpl']. str_repeat( ' ', 16384 ) ] + $parts,
	'a language that has other names for its texts than the first'									=> $text( 'de_DE', static fn( array $words ): array => [ 'other' => 'x' ] ),
	'a text, in both languages, that no source reads'																=> static fn( array $parts ): array => $text( 'de_DE', static fn( array $words ): array => $words + [ 'extra' => 'x' ] )( $text( 'en_US', static fn( array $words ): array => $words + [ 'extra' => 'x' ] )( $parts ) ),
	'a source that has no text in any language'																			=> static fn( array $parts ): array => [ 'texts' => [ 'de_DE' => '{}', 'en_US' => '{}' ] ] + $parts,
	'no text of the language every block has'																				=> static fn( array $parts ): array => [ 'texts' => [ 'de_DE' => $parts['texts']['de_DE'] ] ] + $parts,
	'a name of a text that jumps out of its folder'																	=> static fn( array $parts ): array => $text( 'de_DE', static fn( array $words ): array => $words + [ '../title' => 'x' ] )( $text( 'en_US', static fn( array $words ): array => $words + [ '../title' => 'x' ] )( $parts ) ),
	'markup in a text'																															=> $text( 'de_DE', static fn( array $words ): array => [ '1-title' => '<script>x</script>' ] ),
	'a null byte in a text'																													=> $text( 'de_DE', static fn( array $words ): array => [ '1-title' => "a\0b" ] ),
	'an address that runs a script'																									=> $template( '[band-title ~title]', '[band-title ~title href="javascript:alert(1)"]' ),
	'an address that runs a script, written with an entity'													=> $template( '[band-title ~title]', '[band-title ~title href="java&#115;cript:alert(1)"]' ),
	'a text a link reads that is an address that runs a script'											=> static fn( array $parts ): array => $text( 'de_DE', static fn( array $words ): array => [ '1-title' => 'javascript:alert(1)' ] + $words )( $template( '[band-title ~title]', '[band-title ~title href="~title"]' )( $parts ) ),
	'a textfill in a text'																													=> $text( 'de_DE', static fn( array $words ): array => [ '1-title' => '[[/project/company/general/name]]' ] ),
	'json that is nested too deep'																									=> $text( 'de_DE', static fn( array $words ): array => [ '1-title' => [ [ [ [ [ [ 'x' ] ] ] ] ] ] ] ),
	'a slot that the template reads no picture of'																	=> $json( static function( array $meta ): array { $meta['images']['more'] = $meta['images']['background']; return $meta; } ),
	'a slot of a placeholder that is not the kernel\'s'															=> $json( static function( array $meta ): array { $meta['images']['background']['placeholder'] = '/logo'; return $meta; } ),
	'a name of a slot that jumps out of its folder'																	=> $json( static function( array $meta ): array { $meta['images']['../x'] = $meta['images']['background']; return $meta; } ),
	'a category that is none'																												=> $json( static fn( array $meta ): array => [ 'category' => 'misc' ] + $meta ),
	'the category of a header for a section'																				=> $json( static fn( array $meta ): array => [ 'category' => 'header' ] + $meta ),
	'the category of a footer for a section'																				=> $json( static fn( array $meta ): array => [ 'category' => 'footer' ] + $meta ),
	'a key of block.json that is none'																							=> $json( static fn( array $meta ): array => $meta + [ 'script' => 'x' ] ),
	'a name in one language only'																										=> $json( static function( array $meta ): array { unset( $meta['name']['en_US'] ); return $meta; } ),
];

$passed = [];

foreach( $faults as $label => $change )
	if( is_string( \Nino\Blocks::validate( $appData, 'probe', $change( blocksParts() ) ) ) === false )
		$passed[] = $label;

check( 'each of '. count( $faults ). ' faults, one at a time in a good block, makes it no block'. ( $passed === [] ? '' : ' - not found: '. implode( '; ', $passed ) ), $passed === [] );
check( 'a key that is no slug is no key', is_string( \Nino\Blocks::validate( $appData, '../probe', blocksParts() ) ) && is_string( \Nino\Blocks::validate( $appData, 'Probe', blocksParts() ) ) );

$looped = blocksSite();
\Nino\Components::addComponent( $looped, 'blocks-loop', [ 'label' => 'Loop', 'in' => [ 'flow' ], 'offers' => [ 'flow' ], 'through' => true, 'children' => 'nodes', 'template' => '' ], static fn(): string => '' );
$loop = static function( string $inner ): array {

	$parts = blocksParts();
	$parts['tpl'] = '[band-wrap id="probe"][band-row][band-col]'. $inner. '[/band-col][/band-row][/band-wrap]';
	$parts['json'] = json_encode( [ 'images' => [] ] + json_decode( $parts['json'], true ) );
	$parts['texts'] = [ 'de_DE' => '{}', 'en_US' => '{}' ];

	return $parts;
};
check( 'a type of elements of the kernel is read as the source of a loop, and a field of its model below it - and neither where the block does not stand in one', is_array( \Nino\Blocks::validate( $looped, 'probe', $loop( '[blocks-loop /_placeholder][prose .title][/blocks-loop]' ) ) ) === true
	&& is_string( \Nino\Blocks::validate( $looped, 'probe', $loop( '[prose .title]' ) ) ) === true && is_string( \Nino\Blocks::validate( $looped, 'probe', $loop( '[blocks-loop /_placeholder][prose .nope][/blocks-loop]' ) ) ) === true
	&& is_string( \Nino\Blocks::validate( $looped, 'probe', $loop( '[blocks-loop /project/items][prose .title][/blocks-loop]' ) ) ) === true );

$look = blocksParts();
$look['tpl'] = str_replace( 'id="probe-1"', 'id="probe-1" look="soft"', $look['tpl'] );
check( 'a look the register does not have is no fault: the block names it and the tool says what it appears as', \Nino\Blocks::validate( $appData, 'probe', $look )['looks'] === [ 'band-col' => [ 'soft' ] ] );

// The additions a block names: words of Components::MODS, one of an axis, whatever the theme; a word the theme lacks is no fault and draws without it
$modded = static function( string $mod ): array {

	$parts = blocksParts();
	$parts['tpl'] = str_replace( 'id="probe-1"', 'id="probe-1" mod="'. $mod. '"', $parts['tpl'] );

	return $parts;
};
$answer = \Nino\Blocks::validate( $appData, 'probe', $modded( 'caps pill' ) );
check( 'a mod the block names is no fault where the theme has none of the words: the block is valid and its answer has the keys of a block that names no mod',
	is_array( $answer ) === true && array_keys( $answer ) === array_keys( \Nino\Blocks::validate( $appData, 'probe', blocksParts() ) ) );
check( 'a word the block names twice in a mod is one word: the block is valid', is_array( \Nino\Blocks::validate( $appData, 'probe', $modded( 'caps caps' ) ) ) === true );
$refusedOne = \Nino\Blocks::validate( $appData, 'probe', $modded( 'caps nope' ) );
$refusedTwo = \Nino\Blocks::validate( $appData, 'probe', $modded( 'dense airy' ) );
check( 'a mod word that is none of the additions, and two words of one axis, refuse the block - with no theme that has them',
	is_string( $refusedOne ) === true && str_contains( $refusedOne, 'nope' ) === true && is_string( $refusedTwo ) === true && str_contains( $refusedTwo, 'dense' ) === true && str_contains( $refusedTwo, 'airy' ) === true );
\Nino\Callbacks::registerCallback( $appData, \Nino\Components::LOOKS, static fn( array &$appData, mixed &$args ): ?array => $args['name'] === 'band-col' ? $args + [ 'mods' => [ 'caps', 'pill' ] ] : null );
check( 'a block that names an addition the active theme has draws its class, one it lacks draws without it, and the block is valid either way',
	is_array( \Nino\Blocks::validate( $appData, 'probe', $modded( 'caps dense' ) ) ) === true && is_string( \Nino\Blocks::validate( $appData, 'probe', $modded( 'dense airy' ) ) ) === true
	&& str_contains( blocksDraw( $appData, '[band-wrap][band-row][band-col mod="pill dense caps"][/band-col][/band-row][/band-wrap]' ), 'band-col--mod-pill band-col--mod-caps"' ) === true );
unset( $appData['./nino/callbacks'][\Nino\Components::LOOKS] );

// The marks block and variant: a call of the top level that is the root of a block takes them and the drawing never writes them; anywhere else they are no attribute, as any word the schema does not name
$gone = 'variant';
$old = blocksParts();
$old['tpl'] = str_replace( 'id="probe-1"', 'id="probe-1" '. $gone. '="card"', $old['tpl'] );
$refusal = \Nino\Blocks::validate( $appData, 'probe', $old );
$page = static fn( string $attribute ): string => blocksDraw( $appData, '[band-wrap][band-row][band-col '. $attribute. '="card"][/band-col][/band-row][/band-wrap]' );
check( 'a template that writes the attribute '. $gone. ' on a component below the root is refused as foreign by a block, and look="card" draws the class band-col--look-card', is_string( $refusal ) === true && str_contains( $refusal, 'foreign ('. $gone. ')' ) === true
	&& str_contains( $page( 'look' ), 'band-col--look-card' ) === true && str_contains( $page( $gone ), 'band-col--' ) === false );

$marks = '[band-wrap id="hero" block="hero" variant="plain"][band-row][band-col][band-title text="Hello"][/band-col][/band-row][/band-wrap]';
$unmarked = str_replace( ' block="hero" variant="plain"', '', $marks );
$found = static fn( string $source ): array => \Nino\Components::check( $appData, \Nino\Markup::parse( $source, \Nino\Components::containers( $appData ) ) );
check( 'the marks block and variant at the root of a tree are taken by the register, with any word, and are drawn by nothing: the page is the page it is without them',
	$found( $marks ) === [] && $found( $unmarked ) === [] && $found( str_replace( 'block="hero" variant="plain"', 'block="x" variant', $marks ) ) === [] && blocksDraw( $appData, $marks ) === blocksDraw( $appData, $unmarked ) && str_contains( blocksDraw( $appData, $marks ), 'hero' ) === true
	&& str_contains( blocksDraw( $appData, $marks ), 'plain' ) === false && str_contains( blocksDraw( $appData, $marks ), 'block'. '=' ) === false && str_contains( blocksDraw( $appData, $marks ), 'variant'. '=' ) === false );

$header = '[crown-wrap id="head" block="head-line" variant="x"][/crown-wrap]';
$below = '[band-wrap id="hero"][band-row block="hero"][band-col variant="plain"][band-title text="Hello" block="hero"][/band-col][/band-row][/band-wrap]';
$inside = '[band-wrap id="hero"][band-wrap id="inner" block="hero" variant="plain"][/band-wrap][/band-wrap]';
$alone = '[band-row block="hero" variant="plain"][/band-row]';
$seen = static fn( array $tree ): array => array_values( array_filter( array_map( static fn( array $findings ): array => array_values( array_column( array_filter( $findings, static fn( array $finding ): bool => $finding['code'] === \Nino\Components::CODE_FOREIGN ), 'detail' ) ), $tree ) ) );
check( 'the marks are taken at the root of a header or a footer as well, and are foreign anywhere else: on a call below the root, on a root that stands inside another call, and on a call at the top that is no root',
	$found( $header ) === [] && $seen( $found( $below ) ) === [ [ 'block' ], [ 'variant' ], [ 'block' ] ] && $seen( $found( $inside ) ) === [ [ 'block', 'variant' ] ] && $seen( $found( $alone ) ) === [ [ 'block', 'variant' ] ] );

$declares = static fn( string $attribute ): mixed => \Nino\Components::validate( 'probe-attribute', [ 'label' => 'Probe', 'in' => [ 'flow' ], 'attributes' => [ $attribute => [ 'type' => 'bool', 'default' => false ] ], 'template' => '<i></i>' ] );
check( 'no schema may name the attribute block or variant: the register refuses a component that does, with the sentence for every word it reads itself, and takes any other name', is_string( $declares( 'block' ) ) === true && is_string( $declares( 'variant' ) ) === true
	&& str_contains( (string) $declares( 'variant' ), 'reads itself' ) === true && is_array( $declares( 'blocked' ) ) === true && in_array( 'block', \Nino\Components::RESERVED, true ) === true && in_array( 'variant', \Nino\Components::RESERVED, true ) === true );

// --- E. variants ---------------------------------------------------------------------------------------

echo "\nE. Variants: a template of their own\n";

$varSite = blocksSite();
$varDir = ninoSandboxDir( $varSite ). '/private/blocks';
$containers = \Nino\Components::containers( $varSite );
$label = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];

// A block whose root reads a picture and whose column reads two texts; the places of the answer are those of its template
$base = static function(): array {

	$parts = blocksParts();
	$parts['tpl'] = "[band-wrap id=\"probe\" image=\"~background\"]\n\t[band-row]\n\t\t[band-col id=\"probe-1\"]\n\t\t\t[band-title ~title]\n\t\t\t[prose ~text]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]";
	$words = [ '1-title' => 'Titel', '1-text' => 'Text' ];
	$parts['texts'] = [ 'de_DE' => json_encode( $words ), 'en_US' => json_encode( $words ) ];

	return $parts;
};
$names = [ 'wide' => $label( 'Weit', 'Wide' ), 'short' => $label( 'Kurz', 'Short' ) ];
$templates = [
	'wide'	=> str_replace( 'id="probe"', 'id="probe" height="100" look="soft"', $base()['tpl'] ),
	'short'	=> "[band-wrap id=\"probe\"]\n\t[band-row]\n\t\t[band-col id=\"probe-1\"]\n\t\t\t[band-title ~title]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]",
];
$varied = static function( array $variants, array $files, ?array $form = [ 'de_DE' => 'Ganz', 'en_US' => 'Whole' ] ) use ( $base ): array {

	$parts = $base();
	$meta = json_decode( $parts['json'], true );

	if( $form !== null )
		$meta['label'] = $form;

	$meta['variants'] = array_map( static fn( array $words ): array => [ 'label' => $words ], $variants );
	$parts['json'] = json_encode( $meta );
	$parts['variants'] = $files;

	return $parts;
};
$refused = static function( array $parts ) use ( $varSite ): string {

	$answer = \Nino\Blocks::validate( $varSite, 'probe', $parts );

	return is_string( $answer ) === true ? $answer : '';
};

blocksWrite( $varDir, 'varied', $varied( $names, $templates ) );
$block = \Nino\Blocks::get( $varSite, 'varied' );
$solo = static fn( array $answer ): array => array_diff_key( $answer, [ 'form' => 1, 'variants' => 1 ] );
check( 'a block with two variants and a template for each is a block, and nothing is refused or said: the top fields are those of block.tpl, "form" is the label of block.json, "variants" the extra templates by name in the order of block.json',
	is_array( $block ) === true && \Nino\Blocks::rejected( $varSite ) === [] && ninoWarnings() === [] && $block['form'] === $label( 'Ganz', 'Whole' ) && array_keys( $block['variants'] ) === [ 'wide', 'short' ]
	&& $block['source'] === $base()['tpl'] && $block['id'] === 'probe' && $block['missing'] === [] && $block['looks'] === []
	&& $solo( \Nino\Blocks::validate( $varSite, 'varied', $varied( $names, $templates ) ) ) === $solo( \Nino\Blocks::validate( $varSite, 'varied', $base() ) ) );

$wide = $block['variants']['wide'] ?? [];
$short = $block['variants']['short'] ?? [];
check( 'a variant is answered with its label, hidden, tree, source, texts, slots, missing and looks: its tree is its file read and written back as it stands, its looks are those it names, its texts and slots only those it reads',
	array_keys( $wide ) === [ 'label', 'hidden', 'tree', 'source', 'texts', 'slots', 'missing', 'looks' ] && $wide['label'] === $names['wide'] && $wide['source'] === $templates['wide'] && \Nino\Markup::write( $wide['tree'], $containers ) === $templates['wide']
	&& $wide['looks'] === [ 'band-wrap' => [ 'soft' ] ] && $short['looks'] === [] && $wide['missing'] === [] && array_column( $wide['slots'], 'name' ) === [ 'background', '1-title', '1-text' ]
	&& array_column( $short['slots'], 'name' ) === [ '1-title' ] && array_keys( $short['texts']['de_DE'] ) === [ '1-title' ] && array_keys( $short['texts']['en_US'] ) === [ '1-title' ] && array_keys( $wide['texts']['de_DE'] ) === [ '1-title', '1-text' ]
	&& $short['texts']['de_DE']['1-title'] === 'Titel' && array_keys( $block['texts'] ) === [ 'de_DE', 'en_US' ] && array_keys( $block['texts']['de_DE'] ) === [ '1-title', '1-text' ] );

$listed = \Nino\Blocks::all( $varSite )['varied'];
check( 'all() lists the block with the variants as label, hidden, missing and looks, and with none of the tree, source, texts and slots of a template',
	array_keys( $listed['variants'] ) === [ 'wide', 'short' ] && array_keys( $listed['variants']['wide'] ) === [ 'label', 'hidden', 'missing', 'looks' ] && $listed['form'] === $block['form'] && $listed['variants']['wide']['looks'] === $wide['looks']
	&& array_intersect( [ 'tree', 'source', 'texts', 'slots', 'id' ], array_keys( $listed ) ) === [] && \Nino\Blocks::all( $varSite )['hero']['variants'] === [ 'short' => [ 'label' => $label( 'Kompakt', 'Compact' ), 'hidden' => false, 'missing' => [], 'looks' => [] ], 'plain' => [ 'label' => $label( 'Ohne Bild', 'No picture' ), 'hidden' => false, 'missing' => [], 'looks' => [] ] ]
	&& \Nino\Blocks::all( $varSite )['columns']['variants'] === [] && \Nino\Blocks::all( $varSite )['columns']['form'] === [] );

// The file of the cache is made old: a request that reads it leaves it so, one that finds it of another shape writes it anew
$cache = \Nino\Filesystem::path( $varSite, \Nino\Blocks::CACHE );
touch( $cache, 1000000000 );
clearstatcache();
blocksRequest( $varSite );
$kept = \Nino\Blocks::get( $varSite, 'varied' );
clearstatcache();
check( 'what was read is kept with its variants: the next request has them from the file of the cache, whole, reads no folder - the file is not written anew - and says nothing', is_file( $cache ) === true && $kept === $block && filemtime( $cache ) === 1000000000 && ninoWarnings() === [] );

$hero = \Nino\Blocks::get( $appData, 'hero' );
$split = \Nino\Blocks::get( $appData, 'split' );
check( 'hero and split load with their variants as templates of their own: each is a tree that is written back as its file, has the texts and the picture of the block, and differs from block.tpl in what its file says',
	array_keys( $hero['variants'] ) === [ 'short', 'plain' ] && array_keys( $split['variants'] ) === [ 'right' ] && $hero['form']['en_US'] === 'Full height' && $split['form']['de_DE'] === 'Bild links'
	&& str_contains( $hero['variants']['short']['source'], 'height="60"' ) === true && str_contains( $hero['variants']['plain']['source'], 'picture="off"' ) === true && str_contains( $split['variants']['right']['source'], 'reverse="on"' ) === true
	&& \Nino\Markup::write( $hero['variants']['plain']['tree'], \Nino\Components::containers( $appData ) ) === $hero['variants']['plain']['source'] && array_keys( $hero['variants']['plain']['texts']['de_DE'] ) === array_keys( $hero['texts']['de_DE'] )
	&& array_column( $hero['variants']['plain']['slots'], 'name' ) === array_column( $hero['slots'], 'name' ) && $hero['source'] !== $hero['variants']['short']['source'] );

// What names and files make: every name of block.json has its file, every file its name, and what a file is called is said
$why = $refused( $varied( $names, [ 'wide' => $templates['wide'] ] ) );
check( 'a name in block.json that has no file is a block that is refused, and the sentence names the variant', str_contains( $why, '"short"' ) === true && str_contains( $why, 'short.tpl' ) === true );
$why = $refused( $varied( $names, $templates + [ 'extra' => $templates['short'] ] ) );
check( 'a file in variants/ that has no name in block.json is a block that is refused, and the sentence names the file', str_contains( $why, 'variants/extra.tpl' ) === true );
check( 'with no variant named and no file there is a block, a label of block.json with no variant is a block too, and a block that has variants has the label of its form',
	$refused( $varied( [], [] ) ) === '' && $refused( $varied( [], [], null ) ) === '' && str_contains( $refused( $varied( $names, $templates, null ) ), 'label' ) === true );

$many = [];
$manyFiles = [];

for( $i = 1; $i <= \Nino\Blocks::MAX_VARIANTS + 1; $i++ ) {

	$many['v'. $i] = $label( 'Eins', 'One' );
	$manyFiles['v'. $i] = $templates['short'];
}

check( 'at most eight variants: eight are a block, nine are not, and the limit is the literal', ( new ReflectionClassConstant( \Nino\Blocks::class, 'MAX_VARIANTS' ) )->getValue() === 8
	&& $refused( $varied( array_slice( $many, 0, 8 ), array_slice( $manyFiles, 0, 8 ) ) ) === '' && str_contains( $refused( $varied( $many, $manyFiles ) ), 'at most 8' ) === true );

// What block.json says of the variants
$edited = static function( callable $change ) use ( $varied, $names, $templates ): array {

	$parts = $varied( $names, $templates );
	$json = json_decode( $parts['json'], true );
	$parts['json'] = json_encode( $change( $json ) );

	return $parts;
};
$raw = static function( string $variants ) use ( $varied, $names, $templates ): array {

	$parts = $varied( $names, $templates );
	$parts['json'] = (string) preg_replace( '/"variants":\{.*\}\}\}/sU', '"variants":'. $variants, $parts['json'] );

	return $parts;
};
$faults = [
	'a variant with a key of the attribute-set form (set)'					=> $edited( static function( array $json ): array { $json['variants']['wide']['set'] = []; return $json; } ),
	'a variant that has no label'																		=> $edited( static function( array $json ): array { $json['variants']['wide'] = []; return $json; } ),
	'a label of a variant that lacks a language'										=> $edited( static function( array $json ): array { unset( $json['variants']['wide']['label']['en_US'] ); return $json; } ),
	'a label of the form that lacks a language'											=> $edited( static function( array $json ): array { unset( $json['label']['en_US'] ); return $json; } ),
	'a label of the form that is a text'														=> $edited( static function( array $json ): array { $json['label'] = 'Whole'; return $json; } ),
	'a label of the form that has a language of its own'						=> $edited( static function( array $json ): array { $json['label']['fr_FR'] = 'Entier'; return $json; } ),
	'a block that has variants and no label'												=> $edited( static function( array $json ): array { unset( $json['label'] ); return $json; } ),
	'a variant whose name is no slug'																=> static fn(): array => $varied( [ 'Wide' => $names['wide'] ], [ 'Wide' => $templates['wide'] ] ),
	'a variant whose name begins with a digit'											=> static fn(): array => $varied( [ '1st' => $names['wide'] ], [ '1st' => $templates['wide'] ] ),
	'variants that are a list'																			=> $raw( '["wide"]' ),
	'variants that are null'																				=> $raw( 'null' ),
];
$passed = [];

foreach( $faults as $what => $parts )
	if( $refused( is_callable( $parts ) === true ? $parts() : $parts ) === '' )
		$passed[] = $what;

check( 'each of '. count( $faults ). ' faults of block.json, one at a time in a good block with variants, makes it no block'. ( $passed === [] ? '' : ' - not found: '. implode( '; ', $passed ) ), $passed === [] );

$why = $refused( $raw( '{"0":{"label":{"de_DE":"a","en_US":"a"}}}' ) );
check( 'a variant called 0 is refused with the sentence for a name that is none, and not the one for a list', str_contains( $why, '"0" is no name of a variant' ) === true && str_contains( $refused( $raw( '["x"]' ) ), 'a map of at most' ) === true );

// The standard form and the hidden forms: two keys of block.json that say which form is put in where none is chosen and which forms a page is not offered
$hid = static fn( array $variants ): array => array_map( static fn( array $variant ): bool => $variant['hidden'], $variants );
$stored = static fn( array $parts ): array|string => \Nino\Blocks::validate( $varSite, 'probe', $parts );
$good = $stored( $edited( static function( array $json ): array { $json['standard'] = 'short'; $json['hidden'] = true; $json['variants']['wide']['hidden'] = true; return $json; } ) );
$plain = $stored( $varied( $names, $templates ) );
check( 'a block names its standard form and hides forms: "standard" is a variant, "hidden" at the top is block.tpl and under a variant that one, and each is told by the answer - the standard form of a block without the keys is block.tpl and no form is hidden',
	is_array( $good ) === true && $good['standard'] === 'short' && $good['hidden'] === true && $hid( $good['variants'] ) === [ 'wide' => true, 'short' => false ] && array_keys( $good['variants'] ) === [ 'wide', 'short' ]
	&& is_array( $plain ) === true && $plain['standard'] === '' && $plain['hidden'] === false && $hid( $plain['variants'] ) === [ 'wide' => false, 'short' => false ]
	&& is_array( $stored( $edited( static function( array $json ): array { $json['standard'] = ''; return $json; } ) ) ) === true && is_array( $stored( $edited( static function( array $json ): array { $json['variants']['short']['hidden'] = true; return $json; } ) ) ) === true );

$standardFaults = [
	'standard that is a number'												=> [ $edited( static function( array $json ): array { $json['standard'] = 3; return $json; } ), '"standard" is the name of a variant' ],
	'standard that is null'														=> [ $edited( static function( array $json ): array { $json['standard'] = null; return $json; } ), '"standard" is the name of a variant' ],
	'standard that is a list'													=> [ $edited( static function( array $json ): array { $json['standard'] = [ 'wide' ]; return $json; } ), '"standard" is the name of a variant' ],
	'standard that names no variant'										=> [ $edited( static function( array $json ): array { $json['standard'] = 'nowhere'; return $json; } ), 'none of that name' ],
	'standard that names a variant in a block that has none'	=> [ $edited( static function( array $json ): array { unset( $json['variants'] ); $json['standard'] = 'wide'; return $json; } ), 'none of that name' ],
	'hidden at the top that is false'									=> [ $edited( static function( array $json ): array { $json['hidden'] = false; return $json; } ), '"hidden" is true, or it is left out where block.tpl' ],
	'hidden at the top that is a text'									=> [ $edited( static function( array $json ): array { $json['hidden'] = 'true'; return $json; } ), '"hidden" is true, or it is left out where block.tpl' ],
	'hidden at the top that is null'									=> [ $edited( static function( array $json ): array { $json['hidden'] = null; return $json; } ), '"hidden" is true, or it is left out where block.tpl' ],
	'hidden of a variant that is false'								=> [ $edited( static function( array $json ): array { $json['variants']['wide']['hidden'] = false; return $json; } ), 'variants, "wide": "hidden" is true' ],
	'hidden of a variant that is a number'						=> [ $edited( static function( array $json ): array { $json['variants']['short']['hidden'] = 1; return $json; } ), 'variants, "short": "hidden" is true' ],
	'block.tpl that is the standard form and hidden'		=> [ $edited( static function( array $json ): array { $json['hidden'] = true; return $json; } ), 'the standard form is block.tpl and it is "hidden"' ],
	'a variant that is the standard form and hidden'		=> [ $edited( static function( array $json ): array { $json['standard'] = 'wide'; $json['variants']['wide']['hidden'] = true; return $json; } ), 'the standard form is the variant "wide" and it is "hidden"' ],
];
$passed = [];
$unnamed = [];

foreach( $standardFaults as $what => [ $parts, $says ] ) {

	$why = $refused( $parts );

	if( $why === '' )
		$passed[] = $what;
	else if( str_contains( $why, $says ) === false )
		$unnamed[] = $what. ' ('. $why. ')';
}

check( 'each of '. count( $standardFaults ). ' faults of "standard" and "hidden", one at a time in a good block with variants, makes it no block and has a sentence of its own'. ( $passed === [] ? '' : ' - not found: '. implode( '; ', $passed ) ). ( $unnamed === [] ? '' : ' - other sentence: '. implode( '; ', $unnamed ) ), $passed === [] && $unnamed === [] );
check( 'a standard form that is hidden is told apart from a standard form that is none, and a variant may carry nothing but a label and "hidden"', str_contains( $refused( $edited( static function( array $json ): array { $json['variants']['wide']['set'] = []; $json['variants']['wide']['hidden'] = true; return $json; } ) ), 'a variant is a label and' ) === true
	&& str_contains( $refused( $edited( static function( array $json ): array { $json['hidden'] = true; return $json; } ) ), 'standard form' ) === true && str_contains( $refused( $edited( static function( array $json ): array { $json['standard'] = 'x'; return $json; } ) ), 'standard form' ) === false );

// The key unlisted is about the block as a whole and "hidden" about one form: a block is unlisted by its own key, whatever its forms say
$unlistedGood = $stored( $edited( static function( array $json ): array { $json['unlisted'] = true; return $json; } ) );
$allHidden = $stored( $edited( static function( array $json ): array { $json['standard'] = 'short'; $json['hidden'] = true; $json['variants']['wide']['hidden'] = true; return $json; } ) );
check( 'a block says "unlisted": true and the answer of validate() has it; left out it is false, and a block whose every form but the standard is hidden is not unlisted',
	is_array( $unlistedGood ) === true && $unlistedGood['unlisted'] === true && $unlistedGood['hidden'] === false && $hid( $unlistedGood['variants'] ) === [ 'wide' => false, 'short' => false ]
	&& is_array( $plain ) === true && $plain['unlisted'] === false
	&& is_array( $allHidden ) === true && $allHidden['unlisted'] === false );

$unlistedFaults = [
	'unlisted that is false'		=> $edited( static function( array $json ): array { $json['unlisted'] = false; return $json; } ),
	'unlisted that is a text'	=> $edited( static function( array $json ): array { $json['unlisted'] = 'yes'; return $json; } ),
	'unlisted that is a number'	=> $edited( static function( array $json ): array { $json['unlisted'] = 1; return $json; } ),
	'unlisted that is null'		=> $edited( static function( array $json ): array { $json['unlisted'] = null; return $json; } ),
];
$passed = [];
$unnamed = [];

foreach( $unlistedFaults as $what => $parts ) {

	$why = $refused( $parts );

	if( $why === '' )
		$passed[] = $what;
	else if( str_contains( $why, '"unlisted" is true, or it is left out where the block is to be offered' ) === false )
		$unnamed[] = $what. ' ('. $why. ')';
}

check( 'each of '. count( $unlistedFaults ). ' faults of "unlisted" makes the block no block and has a sentence of its own'. ( $passed === [] ? '' : ' - not found: '. implode( '; ', $passed ) ). ( $unnamed === [] ? '' : ' - other sentence: '. implode( '; ', $unnamed ) ), $passed === [] && $unnamed === [] );

blocksWrite( $varDir, 'unlisted-one', $edited( static function( array $json ): array { $json['unlisted'] = true; return $json; } ) );
blocksRequest( $varSite );
check( 'all() and get() carry "unlisted": the block that says so is listed with true, one that has no such key with false, and the kernel leaves it in the list',
	( \Nino\Blocks::all( $varSite )['unlisted-one']['unlisted'] ?? null ) === true && ( \Nino\Blocks::get( $varSite, 'unlisted-one' )['unlisted'] ?? null ) === true
	&& \Nino\Blocks::all( $varSite )['hero']['unlisted'] === false && \Nino\Blocks::get( $varSite, 'hero' )['unlisted'] === false
	&& \Nino\Blocks::rejected( $varSite ) === [] && ninoWarnings() === [] );

// What a folder that says so is listed as: all() and get() have the standard form and, of every form, whether it is hidden
blocksWrite( $varDir, 'standing', $edited( static function( array $json ): array { $json['standard'] = 'short'; $json['hidden'] = true; $json['variants']['wide']['hidden'] = true; return $json; } ) );
blocksRequest( $varSite );
$standing = \Nino\Blocks::get( $varSite, 'standing' );
$listedStanding = \Nino\Blocks::all( $varSite )['standing'] ?? [];
check( 'all() and get() tell the block "standard" and "hidden" for block.tpl and, of each variant, "hidden": the block that says so is listed, and one that has none of the keys says "" and false',
	is_array( $standing ) === true && $listedStanding['standard'] === 'short' && $listedStanding['hidden'] === true && $hid( $listedStanding['variants'] ) === [ 'wide' => true, 'short' => false ]
	&& $standing['standard'] === 'short' && $standing['hidden'] === true && $hid( $standing['variants'] ) === [ 'wide' => true, 'short' => false ] && \Nino\Blocks::rejected( $varSite ) === []
	&& \Nino\Blocks::all( $varSite )['hero']['standard'] === '' && \Nino\Blocks::all( $varSite )['hero']['hidden'] === false && $hid( \Nino\Blocks::all( $varSite )['hero']['variants'] ) === [ 'short' => false, 'plain' => false ]
	&& \Nino\Blocks::get( $varSite, 'varied' )['standard'] === '' && \Nino\Blocks::get( $varSite, 'varied' )['hidden'] === false && \Nino\Blocks::all( $varSite )['columns']['standard'] === '' && \Nino\Blocks::all( $varSite )['columns']['hidden'] === false );

// The templates of the variants are held to what block.tpl is held to, and a reason names the file it is about
$tpl = static fn( string $change ): array => $varied( $names, [ 'short' => $change ] + $templates );
$faults = [
	'a template that is not read as html+ (a call that is never closed)'		=> $tpl( str_replace( '[/band-row]', '', $templates['short'] ) ),
	'a name nobody registered'																							=> $tpl( str_replace( '[band-title ~title]', '[nobody ~title]', $templates['short'] ) ),
	'a call that has no schema ([template])'																=> $tpl( str_replace( '[band-title ~title]', '[band-title ~title][template /templates/html-header]', $templates['short'] ) ),
	'a value outside what the attribute takes'															=> $tpl( str_replace( '[band-title ~title]', '[band-title ~title size="huge"]', $templates['short'] ) ),
	'a source that is a text of the project'																=> $tpl( str_replace( '[band-title ~title]', '[band-title /project/company/general/name]', $templates['short'] ) ),
	'an id inside that does not begin with the id of the root'							=> $tpl( str_replace( 'id="probe-1"', 'id="other-1"', $templates['short'] ) ),
	'a template that is read and not written back as it stands'							=> $tpl( str_replace( '[band-wrap id="probe"', '[band-wrap  id="probe"', $templates['short'] ) ),
	'a textfill in the template'																						=> $tpl( str_replace( '[band-title ~title]', '[band-title ~title][[/project/company/general/name]]', $templates['short'] ) ),
	'a template that is empty'																							=> $tpl( '' ),
	'a template that is longer than 16 KB'																	=> $tpl( $templates['short']. str_repeat( ' ', 16384 ) ),
	'two roots'																															=> $tpl( $templates['short']. $templates['short'] ),
	'a root that is no root'																								=> $tpl( '[band-row id="probe"][/band-row]' ),
	'a root of another side of a page (a header root in a block of the page)'	=> $tpl( '[crown-wrap id="probe"][/crown-wrap]' ),
	'the mark block at the root'																						=> $tpl( str_replace( 'id="probe"', 'id="probe" block="varied"', $templates['short'] ) ),
	'the mark variant at the root'																					=> $tpl( str_replace( 'id="probe"', 'id="probe" variant'. '="short"', $templates['short'] ) ),
	'a mark below the root'																									=> $tpl( str_replace( '[band-row]', '[band-row variant'. '="short"]', $templates['short'] ) ),
];
$passed = [];
$unnamed = [];

foreach( $faults as $what => $parts ) {

	$why = $refused( $parts );

	if( $why === '' )
		$passed[] = $what;
	else if( str_contains( $why, 'variants/short.tpl' ) === false )
		$unnamed[] = $what;
}

check( 'each of '. count( $faults ). ' faults of a template of a variant makes the block no block, as it does in block.tpl, and the sentence names variants/short.tpl'. ( $passed === [] ? '' : ' - not found: '. implode( '; ', $passed ) ). ( $unnamed === [] ? '' : ' - not named: '. implode( '; ', $unnamed ) ), $passed === [] && $unnamed === [] );

// The marks are written by the tool that puts a block into a page: no template of a block carries them, block.tpl least of all
$marked = $base();
$marked['tpl'] = str_replace( 'id="probe"', 'id="probe" block="varied" variant="wide"', $marked['tpl'] );
check( 'block.tpl with the marks block and variant at its root is refused too, with the sentence that says what writes them', str_contains( $refused( $marked ), 'block.tpl writes "block" on a call' ) === true );

// The side: the roots of a block are of one side of a page, and a variant of a header says so
$twin = [
	'json'		=> json_encode( [ 'name' => $label( 'Kopf', 'Head' ), 'description' => $label( 'Ein Kopf', 'A head' ), 'category' => 'header', 'rank' => 5, 'images' => (object) [], 'label' => $label( 'Eins', 'One' ), 'variants' => [ 'two' => [ 'label' => $label( 'Zwei', 'Two' ) ] ] ] ),
	'tpl'			=> "[crown-wrap id=\"head\"]\n[/crown-wrap]",
	'texts'		=> [ 'de_DE' => '{}', 'en_US' => '{}' ],
	'variants'	=> [ 'two' => "[crown-wrap id=\"head\"]\n[/crown-wrap]" ],
];
$other = $twin;
$other['variants'] = [ 'two' => "[foot-wrap id=\"head\"]\n[/foot-wrap]" ];
check( 'the variants of a block of a header are of the side header: two roots of it are a block, and a variant whose root is of the footer is refused with the sides in the sentence', is_array( \Nino\Blocks::validate( $varSite, 'head', $twin ) ) === true
	&& str_contains( $refused( $other ), 'variants/two.tpl' ) === true && str_contains( $refused( $other ), 'footer' ) === true && str_contains( $refused( $other ), 'header' ) === true );

// The texts and the pictures belong to the block: what any template reads that can be read has its text and its slot, what the files have is read by a template
$reading = static function( string $name, string $change ) use ( $varied, $names, $templates ): array {

	return $varied( $names, [ $name => $change ] + $templates );
};
$notePlus = static function( array $parts, string $name, string $text ): array {

	foreach( [ 'de_DE', 'en_US' ] as $locale )
		$parts['texts'][$locale] = json_encode( json_decode( $parts['texts'][$locale], true ) + [ $name => $text ] );

	return $parts;
};
$onlyVariant = $notePlus( $reading( 'wide', str_replace( '[prose ~text]', '[prose ~text][prose ~note]', $templates['wide'] ) ), '1-note', 'Note' );
check( 'a text that only a variant reads is a text of the block: the block is a block, the variant has it among its texts and block.tpl has not', is_array( \Nino\Blocks::validate( $varSite, 'probe', $onlyVariant ) ) === true
	&& array_keys( \Nino\Blocks::validate( $varSite, 'probe', $onlyVariant )['texts']['de_DE'] ) === [ '1-title', '1-text', '1-note' ] );

$unheard = $reading( 'wide', str_replace( '[prose ~text]', '[prose ~text][prose ~note]', $templates['wide'] ) );
$why = $refused( $unheard );
check( 'a text that a variant reads and the files do not have refuses the block, and the sentence names the template and the source', str_contains( $why, 'variants/wide.tpl' ) === true && str_contains( $why, '1-note' ) === true );
$why = $refused( $notePlus( $varied( $names, $templates ), '1-note', 'Note' ) );
check( 'a text that no template of the block reads refuses it', $why !== '' && str_contains( $why, '1-note' ) === true && str_contains( $why, 'no template' ) === true );

$pictureOnly = $reading( 'wide', str_replace( '[band-title ~title]', '[band-title ~title][pic ~photo alt=""]', $templates['wide'] ) );
$why = $refused( $pictureOnly );
check( 'a picture that a variant reads and block.json has no slot of refuses the block, and names the template', str_contains( $why, 'variants/wide.tpl' ) === true && str_contains( $why, '1-photo' ) === true );
$slotted = $pictureOnly;
$slotMeta = json_decode( $slotted['json'], true );
$slotMeta['images']['1-photo'] = $slotMeta['images']['background'];
$slotted['json'] = json_encode( $slotMeta );
check( 'with the slot in block.json it is a block, whose picture is read by the variant alone; and a slot that no template reads refuses it', is_array( \Nino\Blocks::validate( $varSite, 'probe', $slotted ) ) === true
	&& str_contains( $refused( array_replace( $varied( $names, $templates ), [ 'json' => $slotted['json'] ] ) ), 'photo' ) === true && str_contains( $refused( array_replace( $varied( $names, $templates ), [ 'json' => $slotted['json'] ] ) ), 'no template' ) === true );

// A name is one thing in the files of the block: a text or a picture in every template, and the text a link reads is an address whichever template reads it
$clash = $reading( 'wide', str_replace( '[prose ~text]', '[pic ~text alt=""]', $templates['wide'] ) );
$clashMeta = json_decode( $clash['json'], true );
$clashMeta['images']['1-text'] = $clashMeta['images']['background'];
$clash['json'] = json_encode( $clashMeta );
$why = $refused( $clash );
check( 'a name that block.tpl reads as a text and a variant reads as a picture refuses the block, with the sentence for the one name', str_contains( $why, '"1-text"' ) === true && str_contains( $why, 'text and as a picture' ) === true );
$linked = $notePlus( $reading( 'wide', str_replace( '[prose ~text]', '[prose ~text][lever ~go href="~link"]', $templates['wide'] ) ), '1-go', 'Go' );
$linked = $notePlus( $linked, '1-link', 'javascript:alert(1)' );
$why = $refused( $linked );
check( 'the text a link of a variant reads is held to be an address, as the one block.tpl reads is: one that runs a script refuses the block, and an address is a block', str_contains( $why, '1-link' ) === true && str_contains( $why, 'no address' ) === true
	&& is_array( \Nino\Blocks::validate( $varSite, 'probe', $notePlus( $notePlus( $reading( 'wide', str_replace( '[prose ~text]', '[prose ~text][lever ~go href="~link"]', $templates['wide'] ) ), '1-go', 'Go' ), '1-link', 'page:/start' ) ) ) === true );

// A variant that needs a feature that is off is the one that is grey, and what it reads is read as far as the register reads it
$goneTpl = "[band-wrap id=\"probe\"]\n\t[band-row]\n\t\t[band-col id=\"probe-1\"]\n\t\t\t[gone-card ~title]\n\t\t\t[prose ~only]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]";
$greyParts = $notePlus( $varied( $names, [ 'short' => $goneTpl ] + $templates ), '1-only', 'Only' );
$grey = \Nino\Blocks::validate( $varSite, 'probe', $greyParts );
check( 'a variant whose template calls a component of a feature that is off makes only that variant missing: the block is a block, block.tpl and the other variant are as they were',
	is_array( $grey ) === true && $grey['missing'] === [] && $grey['variants']['short']['missing'] === [ 'gone' ] && $grey['variants']['wide']['missing'] === [] && $grey['features'] === [ 'gone', 'kit' ] && \Nino\Blocks::validate( $varSite, 'probe', $varied( $names, $templates ) )['features'] === [ 'kit' ] );
blocksWrite( $varDir, 'grey', $greyParts );
blocksRequest( $varSite );
$greyBlock = \Nino\Blocks::get( $varSite, 'grey' );
$greyListed = \Nino\Blocks::all( $varSite )['grey'] ?? [];
check( 'read from a folder, the block is listed, get() answers the missing variant with its label, hidden, missing and looks and nothing to draw, the others whole, and the block itself is drawn as before',
	is_array( $greyBlock ) === true && $greyListed['missing'] === [] && $greyListed['variants']['short']['missing'] === [ 'gone' ] && array_keys( $greyBlock['variants']['short'] ) === [ 'label', 'hidden', 'missing', 'looks' ] && isset( $greyBlock['tree'] ) === true
	&& array_keys( $greyBlock['variants']['wide'] ) === [ 'label', 'hidden', 'tree', 'source', 'texts', 'slots', 'missing', 'looks' ] && \Nino\Blocks::rejected( $varSite ) === [] && ninoWarnings() === [] );

$unread = $varied( $names, [ 'short' => str_replace( '[gone-card ~title]', '[gone-card ~title][prose ~nowhere]', $goneTpl ) ] + $templates );
$stray = $notePlus( $varied( $names, [ 'short' => $goneTpl ] + $templates ), '1-only', 'Only' );
$why = $refused( $notePlus( $stray, '1-unread', 'x' ) );
check( 'what a missing variant reads is not held to the files, and what the files have is read by one of all the templates, a missing one as far as it can be read: a text that nothing reads refuses the block also where a variant is missing',
	is_array( \Nino\Blocks::validate( $varSite, 'probe', $notePlus( $unread, '1-only', 'Only' ) ) ) === true && str_contains( $why, '1-unread' ) === true && str_contains( $why, 'no template' ) === true
	&& is_array( \Nino\Blocks::validate( $varSite, 'probe', $stray ) ) === true );

// A call of a component the register has is read by its schema also in a template that is missing: a word the schema does not read is no source there
$odd = $notePlus( $varied( $names, [ 'short' => str_replace( "\t[/band-row]", "\t[/band-row]\n\t[band-row ~foo][/band-row]", $goneTpl ) ] + $templates ), '1-only', 'Only' );
$oddFixed = $notePlus( $varied( $names, [ 'short' => str_replace( '[gone-card ~title]', '[gone-card ~title][band-title ~fixed text="X"]', $goneTpl ) ] + $templates ), '1-only', 'Only' );
check( 'a word of a call of a component the register has, that its schema reads no source for, counts for nothing in a template that is missing: the text it names is read by nobody and the block is refused as it is where the feature is on',
	str_contains( $refused( $notePlus( $odd, '1-foo', 'x' ) ), '1-foo' ) === true && str_contains( $refused( $notePlus( $oddFixed, '1-fixed', 'x' ) ), '1-fixed' ) === true );

// An attribute of a call that has no schema (the feature is off) may read ~name, as the words of the call do; a key of the project it may not, and an attribute of a call that has a schema is held to its type
$noteTpl = static fn( string $value ): string => str_replace( '[gone-card ~title]', '[gone-card ~title note="'. $value. '"]', $goneTpl );
$noted = $varied( $names, [ 'short' => $noteTpl( '~x' ) ] + $templates );
$notedParts = $notePlus( $notePlus( $noted, '1-only', 'Only' ), '1-x', 'X' );
$notedBlock = \Nino\Blocks::validate( $varSite, 'probe', $notedParts );
check( 'a call of a component of a feature that is off may read ~name in an attribute: the block is a block with the variant missing, and the text the attribute names is read by the template',
	is_array( $notedBlock ) === true && $notedBlock['variants']['short']['missing'] === [ 'gone' ] && $notedBlock['missing'] === [] );
$why = $refused( $notePlus( $varied( $names, [ 'short' => $noteTpl( '/project/company/general/name' ) ] + $templates ), '1-only', 'Only' ) );
check( 'a key of the project in an attribute of a call that has no schema is refused as it is where the schema is known',
	str_contains( $why, 'begins like a source' ) === true && str_contains( $why, '"note"' ) === true );
$strSite = $varSite;
\Nino\Components::addComponent( $strSite, 'probe-str', [ 'label' => 'Str', 'in' => [ 'flow' ], 'attributes' => [ 'note' => [ 'type' => 'string', 'default' => '' ] ], 'template' => '<i>[[note]]</i>' ] );
$strParts = static fn( string $value ): array => $varied( $names, [ 'short' => str_replace( '[band-title ~title]', '[band-title ~title][probe-str note="'. $value. '"]', $templates['short'] ) ] + $templates );
check( 'a ~name in an attribute that its schema does not take as a source - a string - is refused where the component is known, and the same call with a plain word is a block',
	str_contains( (string) \Nino\Blocks::validate( $strSite, 'probe', $notePlus( $strParts( '~x' ), '1-x', 'X' ) ), 'begins like a source' ) === true
	&& is_array( \Nino\Blocks::validate( $strSite, 'probe', $strParts( 'x' ) ) ) === true );

// sources() reads nothing of a template whose root it does not know: a call the register has below that root is read by its words
$unknownRoot = [
	'json'		=> json_encode( [ 'name' => $label( 'Kopf', 'Head' ), 'description' => $label( 'Ein Kopf', 'A head' ), 'category' => 'content', 'rank' => 5, 'images' => (object) [] ] ),
	'tpl'			=> "[gone-card id=\"probe\"]\n\t[prose ~inner]\n[/gone-card]",
	'texts'		=> [ 'de_DE' => json_encode( [ 'inner' => 'I' ] ), 'en_US' => json_encode( [ 'inner' => 'I' ] ) ],
];
$nested = \Nino\Blocks::validate( $varSite, 'probe', $unknownRoot );
check( 'a call of a component the register has, below a root the register does not know, is read by its words: the text it names is read, the block is taken and missing',
	is_array( $nested ) === true && $nested['missing'] === [ 'gone' ] );

$missingTop = [
	'json'		=> json_encode( [ 'name' => $label( 'Kopf', 'Head' ), 'description' => $label( 'Ein Kopf', 'A head' ), 'category' => 'content', 'rank' => 5, 'images' => (object) [], 'label' => $label( 'Ganz', 'Whole' ), 'variants' => [ 'short' => [ 'label' => $names['short'] ] ] ] ),
	'tpl'			=> $goneTpl,
	'texts'		=> [ 'de_DE' => json_encode( [ '1-title' => 'T', '1-only' => 'O' ] ), 'en_US' => json_encode( [ '1-title' => 'T', '1-only' => 'O' ] ) ],
	'variants'	=> [ 'short' => $templates['short'] ],
];
$top = \Nino\Blocks::validate( $varSite, 'probe', $missingTop );
check( 'where block.tpl needs a feature that is off the block has its keys in missing, and its variants are what they are: the one that can be read is not missing', is_array( $top ) === true && $top['missing'] === [ 'gone' ] && $top['variants']['short']['missing'] === [] );

\Nino\Filesystem::removeDir( ninoSandboxDir( $varSite ) );

// --- C. what a folder may hold -------------------------------------------------------------------------

echo "\nC. Folders\n";

$theme = ninoSandboxDir( $appData ). '/theme-blocks';
blocksWrite( $own, 'mine', blocksParts() );
blocksWrite( $theme, 'themed', blocksParts() );
blocksWrite( $theme, 'mine', blocksParts() );
$code = blocksWrite( $own, 'with-code', blocksParts() );
file_put_contents( $code. '/helper.php', '<?php echo 1;' );
file_put_contents( blocksWrite( $own, 'hidden-code', blocksParts() ). '/.y.php', '<?php' );
file_put_contents( blocksWrite( $own, 'hidden-text-code', blocksParts() ). '/text/.x.php', '<?php' );
file_put_contents( blocksWrite( $own, 'upper-code', blocksParts() ). '/.z.PHP', '<?php' );
file_put_contents( blocksWrite( $own, 'seven-code', blocksParts() ). '/.q.php7', '<?php' );
file_put_contents( blocksWrite( $own, 'with-extra', blocksParts() ). '/readme.txt', 'x' );
blocksWrite( $own, 'Capital', blocksParts() );

// A block with variants: the folder variants/ holds <name>.tpl and nothing else, and its files are held to the rules of the other folders of a block
$withVariants = $varied( $names, $templates );
blocksWrite( $own, 'var-good', $withVariants );
file_put_contents( blocksWrite( $own, 'var-dot', $withVariants ). '/variants/.hidden.tpl', 'not read' );
file_put_contents( blocksWrite( $own, 'var-readme', $withVariants ). '/variants/readme.txt', 'x' );
file_put_contents( blocksWrite( $own, 'var-code', $withVariants ). '/variants/helper.php', '<?php echo 1;' );
file_put_contents( blocksWrite( $own, 'var-hidden-code', $withVariants ). '/variants/.y.php', '<?php' );
file_put_contents( blocksWrite( $own, 'var-name', $withVariants ). '/variants/Wide Mix.tpl', $templates['wide'] );
mkdir( blocksWrite( $own, 'var-folder', $withVariants ). '/variants/inner' );
file_put_contents( blocksWrite( $own, 'var-text', $withVariants ). '/variants.tpl', 'x' );
$notFolder = blocksWrite( $own, 'var-file', $varied( [], [] ) );
file_put_contents( $notFolder. '/variants', 'x' );
$elsewhere = ninoSandboxDir( $appData ). '/elsewhere-variants';
mkdir( $elsewhere, 0755, true );
file_put_contents( $elsewhere. '/wide.tpl', $templates['wide'] );
file_put_contents( $elsewhere. '/short.tpl', $templates['short'] );
$variantLink = @symlink( $elsewhere, blocksWrite( $own, 'var-link', array_diff_key( $withVariants, [ 'variants' => 1 ] ) ). '/variants' );
$variantFile = blocksWrite( $own, 'var-link-file', $withVariants );
$variantFileLink = @unlink( $variantFile. '/variants/wide.tpl' ) && @symlink( $elsewhere. '/wide.tpl', $variantFile. '/variants/wide.tpl' );
$linked = blocksWrite( $own, 'linked-file', blocksParts() );
$jump = blocksWrite( ninoSandboxDir( $appData ). '/elsewhere', 'jump', blocksParts() );
$links = @symlink( $jump, $own. '/linked-folder' ) && @unlink( $linked. '/block.tpl' ) && @symlink( $jump. '/block.tpl', $linked. '/block.tpl' );
blocksWrite( $own, 'dot.name', blocksParts() );
\Nino\Callbacks::registerCallback( $appData, '/nino/blocks', static function( array &$appData, array &$roots ) use ( $theme ): array {

	$roots[] = [ 'dir' => $theme, 'origin' => 'theme-probe', 'label' => [ 'de_DE' => 'Theme-Probe', 'en_US' => 'Theme probe' ] ];
	$roots[] = [ 'dir' => $theme. '/none', 'origin' => 'label-bad', 'label' => "two\nlines" ];
	$roots[] = [ 'dir' => $theme. '/none', 'origin' => 'label-less' ];
	$roots[] = [ 'dir' => 'relative/path', 'origin' => 'bad' ];
	$roots[] = 'not a root';

	return $roots;
} );

blocksRequest( $appData );
$all = \Nino\Blocks::all( $appData );
$rejected = \Nino\Blocks::rejected( $appData );
$said = ninoWarnings();

check( 'a block of the project and one a hook adds are listed with the origin they come from, beside those of a feature', ( $all['mine']['origin'] ?? '' ) === 'project' && ( $all['themed']['origin'] ?? '' ) === 'theme-probe' && ( $all['hero']['origin'] ?? '' ) === 'kit' );
$labels = array_column( \Nino\Blocks::roots( $appData ), 'label', 'origin' );
$features = \Nino\Features::all( $appData );
check( 'a block carries the label of its origin: the name of the feature, the word for the project, what the hook gave, and the origin where the hook gave none or a bad one', $all['hero']['label'] === $features['kit']['name']
	&& $all['mine']['label'] === \Nino\Blocks::PROJECT && $all['themed']['label'] === [ 'de_DE' => 'Theme-Probe', 'en_US' => 'Theme probe' ]
	&& $labels['label-bad'] === 'label-bad' && $labels['label-less'] === 'label-less' );
check( 'a key that an earlier root has is the earlier one: the later is refused', ( $rejected['theme-probe/mine'] ?? '' ) !== '' );
check( 'a folder with php in it - in plain sight, hidden at its top, hidden in text/ - and one with a file that is none of the three, and a name that is no slug, are no blocks', array_intersect( [ 'with-code', 'hidden-code', 'hidden-text-code', 'upper-code', 'seven-code', 'with-extra', 'Capital', 'dot.name' ], array_keys( $all ) ) === []
	&& count( array_intersect_key( $rejected, array_flip( [ 'project/with-code', 'project/hidden-code', 'project/hidden-text-code', 'project/upper-code', 'project/seven-code', 'project/with-extra', 'project/Capital', 'project/dot.name' ] ) ) ) === 8 );
check( 'a folder that is a link, and a file of a block that is one, are no blocks'. ( $links === true ? '' : ' (no links here: not run)' ), $links === false || ( isset( $all['linked-folder'] ) === false && isset( $all['linked-file'] ) === false && isset( $rejected['project/linked-folder'], $rejected['project/linked-file'] ) === true ) );
$variantReasons = array_map( static fn( string $key ): string => (string) ( $rejected['project/'. $key] ?? '' ), [ 'var-readme', 'var-code', 'var-hidden-code', 'var-name', 'var-folder', 'var-text', 'var-file' ] );
check( 'a block with variants is a block, and a dot-name in variants/ is the file system\'s and is not read; a file of variants/ that is no <name>.tpl - whatever it is, php or a name that is no slug, a folder - and a file at the top that is none of the five are refused, with the sentence that says where',
	( $all['var-good']['variants'] ?? [] ) === [ 'wide' => [ 'label' => $names['wide'], 'hidden' => false, 'missing' => [], 'looks' => [ 'band-wrap' => [ 'soft' ] ] ], 'short' => [ 'label' => $names['short'], 'hidden' => false, 'missing' => [], 'looks' => [] ] ] && isset( $all['var-dot'] ) === true
	&& array_intersect( [ 'var-readme', 'var-code', 'var-hidden-code', 'var-name', 'var-folder', 'var-text', 'var-file' ], array_keys( $all ) ) === []
	&& array_filter( $variantReasons, static fn( string $reason ): bool => $reason === '' ) === [] && str_contains( $variantReasons[0], 'readme.txt' ) === true && str_contains( $variantReasons[0], 'nothing else' ) === true && str_contains( $variantReasons[3], 'nothing else' ) === true && str_contains( $variantReasons[4], 'nothing else' ) === true && str_contains( $variantReasons[1], 'no code' ) === true && str_contains( $variantReasons[2], 'no code' ) === true
	&& str_contains( $variantReasons[3], 'Wide Mix.tpl' ) === true && str_contains( $variantReasons[4], 'inner' ) === true && str_contains( $variantReasons[5], 'variants.tpl' ) === true && str_contains( $variantReasons[6], 'variants' ) === true );
check( 'a folder variants/ that is a link, and a template in it that is one, are no variants: the block is no block'. ( $variantLink === true && $variantFileLink === true ? '' : ' (no links here: not run)' ),
	$variantLink === false || $variantFileLink === false || ( isset( $all['var-link'], $all['var-link-file'] ) === false && isset( $rejected['project/var-link'], $rejected['project/var-link-file'] ) === true && str_contains( $rejected['project/var-link'], 'variants is a link' ) === true ) );
check( 'a block that is refused is said once, with its reason, and nothing else is said but an entry of the hook that is none', count( array_filter( $said, static fn( string $line ): bool => str_contains( $line, 'with-code' ) ) ) === 1
	&& count( array_filter( $said, static fn( string $line ): bool => str_contains( $line, '"/nino/blocks"' ) ) ) === 3 && count( array_filter( $said, static fn( string $line ): bool => str_contains( $line, '"label"' ) ) ) === 1 && count( $said ) === count( $rejected ) - count( \Nino\Blocks::covered( $appData, 'theme-probe' ) ) + 3 );

// What decides between two blocks of one key: the project, the features by their keys
blocksWrite( NINO_FEATURES_DIR. '/Aaa/blocks', 'hero', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Zzz/blocks', 'pricing', blocksParts() );
blocksWrite( $own, 'pricing', blocksParts() );
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Zzz', '\\Nino\\Modules\\Kit', '\\Nino\\Modules\\Aaa' ];
blocksRequest( $appData );
$all = \Nino\Blocks::all( $appData );
$rejected = \Nino\Blocks::rejected( $appData );
ninoWarnings();
check( 'the order of the roots is the project, the features by key, the hook: a block of the project is not put out by a feature that comes later, one of a feature is put out by one of a feature that stands earlier in the modules - not by one of an earlier key - and what is put out says by whom',
	array_column( \Nino\Blocks::roots( $appData ), 'origin' ) === [ 'project', 'aaa', 'kit', 'zzz', 'theme-probe', 'label-bad', 'label-less' ] && $all['hero']['origin'] === 'kit' && $all['pricing']['origin'] === 'project'
	&& str_contains( (string) ( $rejected['aaa/hero'] ?? '' ), '"kit"' ) && str_contains( (string) ( $rejected['zzz/pricing'] ?? '' ), '"project"' ) );

// A block of the project or of the theme that has the key of the block of a feature is meant - the copy of a block keeps its key in the theme: rejected() names it, the log does not,
// whichever of the two is read first; of two features, and of the theme that stands behind a feature in the modules, the one that is put out is said
$coverSite = blocksSite();
$coverOwn = ninoSandboxDir( $coverSite ). '/private/blocks';
blocksWrite( NINO_FEATURES_DIR. '/Aaa/blocks', 'under-theme-first', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Theme/blocks', 'under-theme-first', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Theme/blocks', 'under-theme-later', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Zzz/blocks', 'under-theme-later', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Aaa/blocks', 'under-project', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Theme/blocks', 'under-project', blocksParts() );
blocksWrite( $coverOwn, 'under-project', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Aaa/blocks', 'over-theme', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Theme/blocks', 'over-theme', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Aaa/blocks', 'two-features', blocksParts() );
blocksWrite( NINO_FEATURES_DIR. '/Zzz/blocks', 'two-features', blocksParts() );
$coverWarned = static fn( array $lines, string $key ): int => count( array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'block "'. $key. '"' ) ) );
$coverWhy = static fn( string $origin ): string => 'the key is the one of the block of "'. $origin. '" already';

$coveredKeys = static function( string $origin ) use ( &$coverSite ): array {

	$covered = \Nino\Blocks::covered( $coverSite, $origin );
	ksort( $covered );

	return $covered;
};

// aaa, theme, zzz are read in this order; the theme has the name where it stands first in the modules
$coverSite['/nino/modules'] = [ '\\Nino\\Modules\\Theme', '\\Nino\\Modules\\Aaa', '\\Nino\\Modules\\Zzz' ];
blocksRequest( $coverSite );
$coverAll = \Nino\Blocks::all( $coverSite );
$coverRejected = \Nino\Blocks::rejected( $coverSite );
$coverSaid = ninoWarnings();
check( 'a block of the theme puts out the block of a feature that was read before it, and the one of a feature that is read after it: rejected() says whose the key is, word for word, and nothing is said',
	( $coverAll['under-theme-first']['origin'] ?? '' ) === 'theme' && ( $coverRejected['aaa/under-theme-first'] ?? '' ) === $coverWhy( 'theme' ) && $coverWarned( $coverSaid, 'under-theme-first' ) === 0
	&& ( $coverAll['under-theme-later']['origin'] ?? '' ) === 'theme' && ( $coverRejected['zzz/under-theme-later'] ?? '' ) === $coverWhy( 'theme' ) && $coverWarned( $coverSaid, 'under-theme-later' ) === 0 );
check( 'a block of the project puts out the block of a feature and the one of the theme, word for word, and nothing is said',
	( $coverAll['under-project']['origin'] ?? '' ) === 'project' && ( $coverRejected['aaa/under-project'] ?? '' ) === $coverWhy( 'project' ) && ( $coverRejected['theme/under-project'] ?? '' ) === $coverWhy( 'project' ) && $coverWarned( $coverSaid, 'under-project' ) === 0 );
check( 'covered() lists the blocks of a place that the project or the theme has the key of, by the origin that has it, and none of a place that was put out by another feature',
	$coveredKeys( 'aaa' ) === [ 'over-theme' => 'theme', 'under-project' => 'project', 'under-theme-first' => 'theme' ] && \Nino\Blocks::covered( $coverSite, 'theme' ) === [ 'under-project' => 'project' ]
	&& \Nino\Blocks::covered( $coverSite, 'zzz' ) === [ 'under-theme-later' => 'theme' ] && ( $coverRejected['zzz/two-features'] ?? '' ) === $coverWhy( 'aaa' ) );
check( 'of two features the one that is put out is said, in the order they are read in and the other', $coverWarned( $coverSaid, 'two-features' ) === 1 );

\Nino\Filesystem::removeDir( ninoSandboxDir( $coverSite ) );
$coverSite = blocksSite();
blocksWrite( ninoSandboxDir( $coverSite ). '/private/blocks', 'under-project', blocksParts() );
$coverSite['/nino/modules'] = [ '\\Nino\\Modules\\Zzz', '\\Nino\\Modules\\Aaa', '\\Nino\\Modules\\Theme' ];
blocksRequest( $coverSite );
$coverAll = \Nino\Blocks::all( $coverSite );
$coverRejected = \Nino\Blocks::rejected( $coverSite );
$coverSaid = ninoWarnings();
check( 'a block of a feature that stands before the theme in the modules puts out the block of the theme, and that is said; one of two features is said, however they stand',
	( $coverAll['over-theme']['origin'] ?? '' ) === 'aaa' && ( $coverRejected['theme/over-theme'] ?? '' ) === $coverWhy( 'aaa' ) && $coverWarned( $coverSaid, 'over-theme' ) === 1
	&& ( $coverAll['two-features']['origin'] ?? '' ) === 'zzz' && ( $coverRejected['aaa/two-features'] ?? '' ) === $coverWhy( 'zzz' ) && $coverWarned( $coverSaid, 'two-features' ) === 1
	&& \Nino\Blocks::covered( $coverSite, 'theme' ) === [ 'under-project' => 'project' ] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $coverSite ) );

// A third feature that makes the theme the owner: Ub requires Wq, Vc and Wq require each other, the modules stand Ub, theme, Vc, Wq, and the features are read theme, Ub, Vc, Wq. Of theme and Ub
// the owner is Ub; once Vc is read - which brings the key too - it is the theme, and Ub and Vc are put out by it: the block of Ub that was listed, and the block of Vc that is read
foreach( [ 'Ub' => [ 'u-b', [ 'w-q' ] ], 'Vc' => [ 'v-c', [ 'w-q' ] ], 'Wq' => [ 'w-q', [ 'v-c' ] ] ] as $directory => [ $key, $requires ] ) {

	mkdir( NINO_FEATURES_DIR. '/'. $directory, 0755, true );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/'. $directory. ".php", "<?php\ndeclare(strict_types=1);\nnamespace Nino\\Modules {\n\tclass ". $directory. " {\n\t}\n}\n" );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/feature.php', "<?php\nreturn [ 'key' => '". $key. "', 'name' => '". $directory. "', 'version' => '1.0.0', 'requires' => ". var_export( $requires, true ). " ];\n" );
}

foreach( [ 'Theme', 'Ub', 'Vc' ] as $directory )
	blocksWrite( NINO_FEATURES_DIR. '/'. $directory. '/blocks', 'third-k', blocksParts() );

$thirdSite = blocksSite();
$thirdSite['/nino/modules'] = [ '\\Nino\\Modules\\Ub', '\\Nino\\Modules\\Theme', '\\Nino\\Modules\\Vc', '\\Nino\\Modules\\Wq' ];
blocksRequest( $thirdSite );
$thirdAll = \Nino\Blocks::all( $thirdSite );
$thirdRejected = \Nino\Blocks::rejected( $thirdSite );
$thirdSaid = ninoWarnings();
check( 'a block of the theme that is the owner by the rule of winner() only once the third feature is read puts out the block that was listed and the third one, word for word, and neither is said',
	( $thirdAll['third-k']['origin'] ?? '' ) === 'theme' && ( $thirdRejected['u-b/third-k'] ?? '' ) === 'the key is the one of the block of "theme" already' && ( $thirdRejected['v-c/third-k'] ?? '' ) === 'the key is the one of the block of "theme" already'
	&& isset( $thirdRejected['theme/third-k'] ) === false
	&& array_filter( $thirdSaid, static fn( string $line ): bool => str_contains( $line, 'block "third-k" of "v-c"' ) === true || str_contains( $line, 'block "third-k" of "u-b"' ) === true ) === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $thirdSite ) );

// The hook may say 'first' => true: the entry has the rank of the project, so that its block is not put out by one of a feature - and the project, listed first, is not put out by it
$firstSite = blocksSite();
$firstDir = ninoSandboxDir( $firstSite ). '/hooked';
$firstOwn = ninoSandboxDir( $firstSite ). '/private/blocks';
blocksWrite( $firstDir. '/first', 'hero', blocksParts() );
blocksWrite( $firstDir. '/first', 'pricing', blocksParts() );
blocksWrite( $firstDir. '/first', 'only-first', blocksParts() );
blocksWrite( $firstDir. '/plain', 'hero', blocksParts() );
blocksWrite( $firstDir. '/plain', 'only-plain', blocksParts() );
blocksWrite( $firstOwn, 'pricing', blocksParts() );
\Nino\Callbacks::registerCallback( $firstSite, '/nino/blocks', static function( array &$appData, array &$roots ) use ( $firstDir ): array {

	$roots[] = [ 'dir' => $firstDir. '/plain', 'origin' => 'hook-plain' ];
	$roots[] = [ 'dir' => $firstDir. '/first', 'origin' => 'hook-first', 'first' => true ];
	$roots[] = [ 'dir' => $firstDir. '/first', 'origin' => 'first-text', 'first' => 'yes' ];
	$roots[] = [ 'dir' => $firstDir. '/first', 'origin' => 'first-false', 'first' => false ];
	$roots[] = [ 'dir' => $firstDir. '/first', 'origin' => 'first-one', 'first' => 1 ];

	return $roots;
} );
blocksRequest( $firstSite );
$ranked = array_column( \Nino\Blocks::roots( $firstSite ), 'rank', 'origin' );
$firstAll = \Nino\Blocks::all( $firstSite );
$firstWhy = \Nino\Blocks::rejected( $firstSite );
$firstSaid = ninoWarnings();
check( 'an entry of the hook that says first is of the rank of the project, any other is of the hook\'s, and an entry whose first is not true - a text, false, a number - is said once and left out', ( $ranked['project'] ?? null ) === 0 && ( $ranked['hook-first'] ?? null ) === 0 && ( $ranked['hook-plain'] ?? null ) === 3 && ( $ranked['kit'] ?? null ) === 1
	&& array_intersect( [ 'first-text', 'first-false', 'first-one' ], array_keys( $ranked ) ) === []
	&& count( array_filter( $firstSaid, static fn( string $line ): bool => str_contains( $line, '"first"' ) ) ) === 3 );
check( 'a block of a hook that is first beats the block of a feature of its key, and one of a hook that is not first does not; the project, listed first, beats the hook that is first - and each says by whom it was put out',
	( $firstAll['hero']['origin'] ?? '' ) === 'hook-first' && str_contains( (string) ( $firstWhy['kit/hero'] ?? '' ), '"hook-first"' ) === true && str_contains( (string) ( $firstWhy['hook-plain/hero'] ?? '' ), '"kit"' ) === true
	&& ( $firstAll['pricing']['origin'] ?? '' ) === 'project' && str_contains( (string) ( $firstWhy['hook-first/pricing'] ?? '' ), '"project"' ) === true
	&& ( $firstAll['only-first']['origin'] ?? '' ) === 'hook-first' && ( $firstAll['only-plain']['origin'] ?? '' ) === 'hook-plain' );
check( 'a block of a hook that is first puts out the block of a feature with a warning, since the key is no one of the project or the theme: the hook entry is a place of its own; the project that puts out the hook entry is not said',
	in_array( 'Blocks: block "hero" of "kit": the key is the one of the block of "hook-first" already - not listed', $firstSaid, true ) === true
	&& array_filter( $firstSaid, static fn( string $line ): bool => str_contains( $line, 'block "pricing"' ) === true ) === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $firstSite ) );

// A component that a feature which is off brings: the block is listed and needs that feature
$needs = blocksParts();
$needs['tpl'] = str_replace( '[band-title ~title]', '[gone-card ~title]', $needs['tpl'] );
blocksWrite( $own, 'needs-gone', $needs );
$strange = blocksParts();
$strange['tpl'] = str_replace( '[band-title ~title]', '[nobody ~title]', $strange['tpl'] );
blocksWrite( $own, 'needs-nobody', $strange );
blocksRequest( $appData );
$all = \Nino\Blocks::all( $appData );
$gone = \Nino\Blocks::get( $appData, 'needs-gone' );
check( 'a block that calls a component of a feature that is off is listed with the keys of those features in missing and in features - and is no block of its own to draw: get() answers what all() says and no tree, source, texts or slots; one that calls a name no feature brings is refused',
	( $all['needs-gone']['missing'] ?? null ) === [ 'gone' ] && in_array( 'gone', $all['needs-gone']['features'], true ) === true && $all['columns']['missing'] === [] && $gone === $all['needs-gone']
	&& array_intersect( [ 'tree', 'source', 'texts', 'slots' ], array_keys( $gone ) ) === [] && isset( $all['needs-nobody'] ) === false && isset( \Nino\Blocks::rejected( $appData )['project/needs-nobody'] ) === true );
ninoWarnings();

// A feature that is removed: its directory is gone and the record of it in config.php keeps the names of its components, so that a block that calls one still needs
// the feature - a name no feature ever brought, and a name that is not exactly one of those, is refused as it is for a feature that is off
foreach( [ 'Dropped' => 'dropped', 'Dropped2' => 'dropped-two', 'Dropped3' => 'dropped-three' ] as $directory => $key ) {

	mkdir( NINO_FEATURES_DIR. '/'. $directory. '/components/'. $key. '-card', 0755, true );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/'. $directory. '.php', "<?php\nnamespace Nino\\Modules { class ". $directory. " {} }\n" );
	file_put_contents( NINO_FEATURES_DIR. '/'. $directory. '/feature.php', "<?php\nreturn [ 'key' => '". $key. "', 'name' => '". $directory. "', 'version' => '1.0.0' ];\n" );
}

$lost = [ 'needs-dropped' => '[dropped-card ~title]', 'needs-dropped-two' => '[dropped-two-card ~title]', 'needs-dropped-three' => '[dropped-three-card ~title]', 'needs-dropped-typo' => '[dropped-crad ~title]' ];

foreach( $lost as $name => $call ) {

	$parts = blocksParts();
	$parts['tpl'] = str_replace( '[band-title ~title]', $call, $parts['tpl'] );
	blocksWrite( $own, $name, $parts );
}

// The first was switched on once, which is what writes its record; the second and the third never were
$appData['/nino/features']['dropped'] = [ 'version' => '1.0.0', 'settings' => [] ];
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/features' => $appData['/nino/features'] ] + \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) );
blocksRequest( $appData );
$offList = \Nino\Blocks::all( $appData );
check( 'before they are removed the three features are off, and the blocks of their components need them',
	( $offList['needs-dropped']['missing'] ?? null ) === [ 'dropped' ] && ( $offList['needs-dropped-two']['missing'] ?? null ) === [ 'dropped-two' ] && ( $offList['needs-dropped-three']['missing'] ?? null ) === [ 'dropped-three' ] && isset( $offList['needs-dropped-typo'] ) === false );
\Nino\Filesystem::removeDir( NINO_FEATURES_DIR. '/Dropped3' );
$removed = \Nino\Features::remove( $appData, 'dropped' ) === true && \Nino\Features::remove( $appData, 'dropped-two' ) === true;
blocksRequest( $appData );
$goneList = \Nino\Blocks::all( $appData );
$goneRecord = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features'] ?? [];
check( 'a feature that is removed leaves its components in its record, and a block that calls one is a block that needs the feature: listed with its key in missing, nothing of it to draw',
	$removed === true && \Nino\Features::get( $appData, 'dropped' ) === null && ( $goneRecord['dropped']['components'] ?? null ) === [ 'dropped-card' ]
	&& ( $goneList['needs-dropped']['missing'] ?? null ) === [ 'dropped' ] && array_intersect( [ 'tree', 'source', 'texts', 'slots' ], array_keys( \Nino\Blocks::get( $appData, 'needs-dropped' ) ) ) === [] );
check( '...so does one that was never switched on, which has no record before: it gets one with the names and nothing else',
	( $goneRecord['dropped-two'] ?? null ) === [ 'components' => [ 'dropped-two-card' ] ] && ( $goneList['needs-dropped-two']['missing'] ?? null ) === [ 'dropped-two' ] );
check( '...a name that is not one of the components it had is refused, a name no feature brought is refused, and so is the one of a feature whose directory went by hand, with no record to say what it had',
	isset( $goneList['needs-dropped-typo'] ) === false && isset( \Nino\Blocks::rejected( $appData )['project/needs-dropped-typo'] ) === true
	&& isset( $goneList['needs-nobody'] ) === false && isset( \Nino\Blocks::rejected( $appData )['project/needs-nobody'] ) === true
	&& isset( $goneList['needs-dropped-three'] ) === false && isset( \Nino\Blocks::rejected( $appData )['project/needs-dropped-three'] ) === true );

// A feature that is put back and is off is read from its directory: a name its record kept from the removal that the directory does not have is no name of it
mkdir( NINO_FEATURES_DIR. '/Back/components/back-new', 0755, true );
file_put_contents( NINO_FEATURES_DIR. '/Back/Back.php', "<?php\nnamespace Nino\\Modules { class Back {} }\n" );
file_put_contents( NINO_FEATURES_DIR. '/Back/feature.php', "<?php\nreturn [ 'key' => 'back', 'name' => 'Back', 'version' => '2.0.0' ];\n" );
$appData['/nino/features']['back'] = [ 'version' => '1.0.0', 'settings' => [], 'components' => [ 'back-old' ] ];
// ...and a feature that is removed and kept the same name in its record is no owner of it while a feature that is there brings it
$appData['/nino/features']['gone-twin'] = [ 'components' => [ 'back-new' ] ];

foreach( [ 'needs-back-old' => '[back-old ~title]', 'needs-back-new' => '[back-new ~title]' ] as $name => $call ) {

	$parts = blocksParts();
	$parts['tpl'] = str_replace( '[band-title ~title]', $call, $parts['tpl'] );
	blocksWrite( $own, $name, $parts );
}

blocksRequest( $appData );
$backList = \Nino\Blocks::all( $appData );
check( 'a feature that is put back and is off is read from its directory: a block that calls what its directory brings needs it - and not a removed feature whose record has that name too -, and one that calls a name only its old record has is refused',
	\Nino\Features::get( $appData, 'back' ) !== null && ( $backList['needs-back-new']['missing'] ?? null ) === [ 'back' ]
	&& isset( $backList['needs-back-old'] ) === false && isset( \Nino\Blocks::rejected( $appData )['project/needs-back-old'] ) === true );
ninoWarnings();

// A root that is itself a link is not read
$linkSite = blocksSite();
$elsewhere = ninoSandboxDir( $linkSite ). '/elsewhere';
blocksWrite( $elsewhere, 'probe', blocksParts() );
mkdir( ninoSandboxDir( $linkSite ). '/private', 0755, true );
$rootLink = @symlink( $elsewhere, ninoSandboxDir( $linkSite ). '/private/blocks' );
check( 'a folder of blocks that is a link is not read'. ( $rootLink === true ? '' : ' (no links here: not run)' ), $rootLink === false || isset( \Nino\Blocks::all( $linkSite )['probe'] ) === false );
ninoWarnings();

// --- D. what is kept -------------------------------------------------------------------------------------

echo "\nD. The cache\n";

$file = \Nino\Filesystem::path( $appData, \Nino\Blocks::CACHE );
check( 'what was read is kept in a file of the cache of the project', is_file( $file ) === true );

blocksRequest( $appData );
$all = \Nino\Blocks::all( $appData );
$rejected = \Nino\Blocks::rejected( $appData );
ninoWarnings();
blocksRequest( $appData );
$again = \Nino\Blocks::all( $appData );
check( 'the next request has the same blocks and the same reasons from the file, and says nothing', $again === $all && \Nino\Blocks::rejected( $appData ) === $rejected && array_filter( ninoWarnings(), static fn( string $line ): bool => str_contains( $line, 'not listed' ) ) === [] );

unlink( $own. '/with-code/helper.php' );
file_put_contents( $own. '/mine/text/en_US.json', json_encode( [ '1-title' => 'Changed' ] ) );
blocksRequest( $appData );
$now = \Nino\Blocks::get( $appData, 'mine' );
check( 'a file that changed is read again, and a folder that is clean now is a block', ( $now['texts']['en_US']['1-title'] ?? '' ) === 'Changed' && isset( \Nino\Blocks::all( $appData )['with-code'] ) === true );

// A template of a variant written over in place: the folders keep their time and the template changes its size and its time, which is what the stamp of variants/ is made of
$variantFile = $own. '/var-good/variants/wide.tpl';
$before = filemtime( $own. '/var-good' ) . ':' . filemtime( $own. '/var-good/variants' );
blocksRequest( $appData );
$once = \Nino\Blocks::get( $appData, 'var-good' )['variants']['wide']['source'] ?? '';
file_put_contents( $variantFile, str_replace( 'height="100"', 'height="60"', $templates['wide'] ) );
touch( $variantFile, time() + 100 );
touch( $own. '/var-good', (int) explode( ':', $before )[0] );
touch( $own. '/var-good/variants', (int) explode( ':', $before )[1] );
blocksRequest( $appData );
$twice = \Nino\Blocks::get( $appData, 'var-good' )['variants']['wide']['source'] ?? '';
check( 'a template of a variant that is written over in place - the folder of the block and variants/ keep their time - is read once more: the next request has the new one', $once === $templates['wide'] && $twice === str_replace( 'height="100"', 'height="60"', $templates['wide'] )
	&& filemtime( $own. '/var-good' ) . ':' . filemtime( $own. '/var-good/variants' ) === $before );

\Nino\Html::dropTrees( $appData );
check( 'the file goes with the trees of the templates, and is made again by the next read', is_file( $file ) === false && ( blocksRequest( $appData ) ?? true ) === true && count( \Nino\Blocks::all( $appData ) ) > 0 && is_file( $file ) === true );

// A file kept before the rules of the categories changed - it has no mark of the rules, or the mark of other ones; no entry says its side and its category is none today - is not what the next request lists
$stale = [];

foreach( [ 'a file of the form without a mark of the rules' => null, 'a file with the mark of other rules' => 'other' ] as $label => $mark ) {

	$kept = (array) include $file;

	if( $mark === null )
		unset( $kept['rules'] );
	else
		$kept['rules'] = sha1( $mark );

	foreach( $kept['blocks'] as $key => $block ) {

		unset( $kept['blocks'][$key]['side'] );
		$kept['blocks'][$key]['category'] = 'misc';
	}

	\Nino\Filesystem::putFileContent( $appData, \Nino\Blocks::CACHE, $kept, true );
	unset( $appData['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
	blocksRequest( $appData );
	$fresh = \Nino\Blocks::all( $appData );

	if( $fresh === [] || array_diff( array_column( $fresh, 'category' ), \Nino\Blocks::CATEGORIES ) !== [] || count( array_filter( array_column( $fresh, 'side' ) ) ) !== count( $fresh ) )
		$stale[] = $label;
}

check( 'a file kept by other rules of the blocks is read again, whether it has no mark of them or the mark of other ones: every block listed has a category of today and a side'. ( $stale === [] ? '' : ' - kept: '. implode( ', ', $stale ) ), $stale === [] );

// A file kept before a variant was a template of its own - the rules of that time - is read once more, whatever it holds
$kept = (array) include $file;
$kept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ] ] ) );

foreach( $kept['blocks'] as $key => $block )
	$kept['blocks'][$key]['variants'] = [];

\Nino\Filesystem::putFileContent( $appData, \Nino\Blocks::CACHE, $kept, true );
unset( $appData['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $appData );
// A file whose blocks have no form and no variants is of another shape: it is read once more, whatever its stamp says
\Nino\Html::dropTrees( $appData );
blocksRequest( $appData );
\Nino\Blocks::all( $appData );
$kept = (array) include $file;

foreach( $kept['blocks'] as $key => $block )
	unset( $kept['blocks'][$key]['form'], $kept['blocks'][$key]['variants'] );

\Nino\Filesystem::putFileContent( $appData, \Nino\Blocks::CACHE, $kept, true );
unset( $appData['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $appData );
$shaped = \Nino\Blocks::all( $appData );
check( 'a file kept with blocks that have no form and no variants is read once more: every block listed has both, from its folder', array_keys( $shaped['hero']['variants'] ?? [] ) === [ 'short', 'plain' ] && array_diff( array_map( static fn( array $block ): int => isset( $block['form'], $block['variants'] ) ? 1 : 0, $shaped ), [ 1 ] ) === [] );

check( 'a file kept by the rules of the blocks before the variants were templates is read once more, though its stamp is the stamp of the files: the variants of every block are those of its folder', array_keys( \Nino\Blocks::all( $appData )['hero']['variants'] ) === [ 'short', 'plain' ]
	&& array_keys( \Nino\Blocks::all( $appData )['var-good']['variants'] ) === [ 'wide', 'short' ] );

// A file kept by the rules of the blocks when a block had no standard form and no hidden form - with the answer of that time, and a stamp that is the stamp of the files - is read once more
\Nino\Html::dropTrees( $appData );
blocksRequest( $appData );
\Nino\Blocks::all( $appData );
$kept = (array) include $file;
$kept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ], 'variants-are-templates' ] ) );

foreach( $kept['blocks'] as $key => $block ) {

	unset( $kept['blocks'][$key]['standard'], $kept['blocks'][$key]['hidden'] );

	foreach( array_keys( $kept['blocks'][$key]['variants'] ) as $name )
		unset( $kept['blocks'][$key]['variants'][$name]['hidden'] );
}

\Nino\Filesystem::putFileContent( $appData, \Nino\Blocks::CACHE, $kept, true );
unset( $appData['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $appData );
$shaped = \Nino\Blocks::all( $appData );
check( 'a file kept by the rules of the blocks before they had a standard form and hidden forms is read once more, though its stamp is the stamp of the files: every block listed has "standard" and "hidden", and every variant its "hidden", from its folder',
	count( $shaped ) > 0 && array_diff( array_map( static fn( array $block ): int => isset( $block['standard'], $block['hidden'] ) ? 1 : 0, $shaped ), [ 1 ] ) === []
	&& $shaped['hero']['variants']['short']['hidden'] === false && ( \Nino\Blocks::get( $appData, 'hero' )['standard'] ?? null ) === '' );

// A file kept by the rules of the blocks when a block could not be unlisted - with the answer of that time, and a stamp that is the stamp of the files - is read once more
\Nino\Html::dropTrees( $appData );
blocksRequest( $appData );
\Nino\Blocks::all( $appData );
$kept = (array) include $file;
$kept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ], 'variants-have-a-standard' ] ) );

foreach( array_keys( $kept['blocks'] ) as $key )
	unset( $kept['blocks'][$key]['unlisted'] );

\Nino\Filesystem::putFileContent( $appData, \Nino\Blocks::CACHE, $kept, true );
unset( $appData['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $appData );
$shaped = \Nino\Blocks::all( $appData );
check( 'a file kept by the rules of the blocks before they could be unlisted is read once more, though its stamp is the stamp of the files: every block listed has "unlisted" as a bool, and get() has it too',
	count( $shaped ) > 0 && array_diff( array_map( static fn( array $block ): int => is_bool( $block['unlisted'] ?? null ) ? 1 : 0, $shaped ), [ 1 ] ) === []
	&& ( \Nino\Blocks::get( $appData, 'hero' )['unlisted'] ?? null ) === false );

unlink( $file );
$appData['/nino/markup/cache'] = false;
blocksRequest( $appData );
\Nino\Blocks::all( $appData );
check( 'with the cache of the trees turned off nothing is written', is_file( $file ) === false );

foreach( [ $own. '/linked-folder', $own. '/linked-file/block.tpl', $own. '/var-link/variants', $own. '/var-link-file/variants/wide.tpl', ninoSandboxDir( $linkSite ). '/private/blocks' ] as $link )
	if( is_link( $link ) === true )
		unlink( $link );

// --- F. a frame reads the texts of the project ------------------------------------------------------------

echo "\nF. A frame may read the texts of the project and the logo, and nothing else of the project\n";

$frameSite = blocksSite();
$frame = static function( string $tpl, string $category = 'footer' ): array {

	$words = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];

	return [
		'json'	=> json_encode( [ 'name' => $words( 'Rahmen', 'Frame' ), 'description' => $words( 'Ein Rahmen', 'A frame' ), 'category' => $category, 'rank' => 5, 'images' => (object) [] ] ),
		'tpl'		=> $tpl,
		'texts'	=> [ 'de_DE' => '{}', 'en_US' => '{}' ],
	];
};
$footer = static fn( string $inside ): string => "[foot-wrap id=\"footer\"]\n\t[foot-col size=\"100\"]\n\t\t". $inside. "\n\t[/foot-col]\n[/foot-wrap]";
$good = \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( "[foot-logo /logo]\n\t\t[prose /project/company/general/description format=\"inline\" size=\"s\"]" ) ) );

check( 'a footer that reads the logo of the site and a text of the project is a block: the standard footer of a site can be one', is_array( $good ) === true && $good['wrap'] === 'foot-wrap' && $good['side'] === 'footer' && $good['category'] === 'footer' );
check( '...it carries the KEY and never the text; the sources it reads are no slot of the block, nor a text of it, so no file of it - the template, the texts, an export - holds what the site says',
	is_array( $good ) === true && str_contains( $good['source'], '/project/company/general/description' ) === true && $good['slots'] === [] && $good['texts'] === [ 'de_DE' => [], 'en_US' => [] ] );

$header = \Nino\Blocks::validate( $frameSite, 'header', $frame( "[crown-wrap id=\"header\"]\n\t[crown-logo]\n\t[crown-actions]\n\t\t[lever /project/company/general/name href=\"page:/contact\"]\n\t[/crown-actions]\n[/crown-wrap]", 'header' ) );
check( 'a header may do it as well, in any call whose first word is a text', is_array( $header ) === true );

// Every key of the text store is read, whatever root it is under: the owner answers for what a frame shows
$every = [ '/template/page-x/main/secret', '/template/page-members/main/secret', '/feature/newsletter/confirm/url', '/module/form/info/name', '/project/mail/address/owner', '/project/mail/address/envelope', '/project/mail/color/primary', '/project/company/general/description' ];
check( 'a frame reads the text of a page - one behind a password too -, the words of a feature and of a module, the mailbox of the forms, the sender and the look of the mails: every key of the four roots of the text store',
	array_filter( $every, static fn( string $key ): bool => is_array( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( '[prose '. $key. ']' ) ) ) ) === false ) === [] );

// ...and the owner can close a prefix again with one entry of FRAME_TEXT_EXCEPT: shown on a copy of the class that has one, in a process of its own
$copyDir = ninoSandboxDir( $frameSite );
$blocksCode = (string) file_get_contents( $root. '/_nino/Nino/Blocks/Blocks.php' );
$closed = str_replace( 'FRAME_TEXT_EXCEPT = [];', "FRAME_TEXT_EXCEPT = [ '/project/mail/' ];", $blocksCode );
$askScript = <<<'PHP'
<?php
define( 'NINO_FEATURES_DIR', '@FEATURES@' );
require '@ROOT@/tests/harness.php';
require '@COPY@/BlocksCopy.php';
$appData = ninoSandbox( 'blocks-copy' );
$appData['./nino/filesystem/path'] = '@ROOT@';
$appData['/nino/modules'] = [ '\Nino\Modules\Kit' ];
$appData['/nino/html/navs'] = [ 'main', 'footer' ];
\Nino\Features::registerComponents( $appData );
$words = [ 'de_DE' => 'x', 'en_US' => 'x' ];
$parts = [
	'json' => json_encode( [ 'name' => $words, 'description' => $words, 'category' => 'footer', 'rank' => 5, 'images' => (object) [] ] ),
	'tpl' => '[foot-wrap id="footer"][foot-col size="100"][prose @KEY@][/foot-col][/foot-wrap]',
	'texts' => [ 'de_DE' => '{}', 'en_US' => '{}' ],
];
$answer = is_array( \Nino\Blocks::validate( $appData, 'footer', $parts ) ) ? 'read' : 'refused';
\Nino\Filesystem::removeDir( ninoSandboxDir( $appData ) );
echo 'ANSWER:'. $answer;
PHP;
$ask = static function( string $code, string $key ) use ( $copyDir, $root, $askScript ): string {

	file_put_contents( $copyDir. '/BlocksCopy.php', $code );
	file_put_contents( $copyDir. '/ask.php', strtr( $askScript, [ '@ROOT@' => $root, '@COPY@' => $copyDir, '@KEY@' => $key, '@FEATURES@' => NINO_FEATURES_DIR ] ) );
	preg_match( '/ANSWER:(\w+)/', (string) shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( $copyDir. '/ask.php' ). ' 2>/dev/null' ), $found );

	return $found[1] ?? '';
};
check( 'one prefix in FRAME_TEXT_EXCEPT closes it for a frame: the mailbox is read by the class as it is, and refused by a copy that has /project/mail/ there - and the company text is read by both',
	$ask( $blocksCode, '/project/mail/address/owner' ) === 'read' && $ask( $closed, '/project/mail/address/owner' ) === 'refused' && $ask( $closed, '/project/company/general/description' ) === 'read' );

// The limit is 200 bytes of the key: the key of 200 is read, one byte more is not
$edge = static fn( int $length ): string => '/project/company/general/'. str_repeat( 'a', $length - strlen( '/project/company/general/' ) );
check( 'a key of 200 bytes is read by a frame and one of 201 is not', strlen( $edge( 200 ) ) === 200 && strlen( $edge( 201 ) ) === 201
	&& is_array( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( '[prose '. $edge( 200 ). ']' ) ) ) ) === true && is_string( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( '[prose '. $edge( 201 ). ']' ) ) ) ) === true );

$refusedKeys = [];

foreach( [
	'a way up'							=> '/project/company/../name',
	'two slashes'						=> '/project//general/name',
	'a backslash'						=> '/project/company\\general/name',
	'a control character'		=> "/project/company/general/na\x01me",
	'a bracket'							=> '/project/company/general/na[[me',
	'a bracket that closes'	=> '/project/company/general/na]]me',
	'a space'								=> '/project/company/general/na me',
	'a capital'							=> '/project/Company/general/name',
	'a dot'									=> '/project/company/general/na.me',
	'too few words'					=> '/project/company/name',
	'too many words'				=> '/project/company/general/name/more',
	'too long'							=> '/project/company/general/'. str_repeat( 'a', 200 ),
	'the configuration'			=> '/nino/config/mail/password',
	'the workbench'					=> '/_admin/error/some/thing',
	'the system'						=> '/_nino/webpage/home/name',
	'no root of the text'		=> '/accounts/dev/mail/address',
	'a field of an element'	=> '.title',
	'a slot of the block'		=> '~title',
] as $label => $key )
	if( is_array( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( '[prose '. $key. ']' ) ) ) ) === true )
		$refusedKeys[] = $label;

check( 'a key of the wrong form or outside the four roots of the text store is read by no frame: a way up, two slashes, a backslash, a control character, a bracket, a space, a capital, a dot, too few or too many words, too long, the configuration, the workbench, the system, no root of the text'
	. ( $refusedKeys === [] ? '' : ' - taken: '. implode( ', ', $refusedKeys ) ), $refusedKeys === [] );

$notQuite = [];

foreach( [
	'another picture'								=> $footer( '[foot-logo /logo/other]' ),
	'a text as a picture'						=> $footer( '[foot-logo /project/company/general/description]' ),
	'the logo as a text'						=> $footer( '[prose /logo]' ),
	'the logo for a component that is no logo'	=> $footer( '[pic /logo]' ),
	'a text of the project in an attribute'	=> $footer( '[foot-logo /logo alt="/project/company/general/name"]' ),
	'a text of the project as the address of a link'	=> $footer( '[lever ~go href="/project/company/general/name"]' ),
	'html'													=> $footer( '[raw]<b>x</b>[/raw]' ),
	'a textfill'										=> $footer( '[prose ~about]' ). '[[/project/company/general/name]]',
] as $label => $tpl )
	if( is_array( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $tpl ) ) ) === true )
		$notQuite[] = $label;

check( 'what a frame may read is the first word of a call and no more: no other picture, no text as a picture, no logo as a text or for another component, no source in an attribute, no html, no textfill'
	. ( $notQuite === [] ? '' : ' - taken: '. implode( ', ', $notQuite ) ), $notQuite === [] );

$page = static fn( string $inside, string $category = 'content' ): array => $frame( "[band-wrap id=\"probe\"]\n\t[band-row]\n\t\t[band-col]\n\t\t\t". $inside. "\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]", $category );
check( 'a block of the pages reads none of it: a text of the project and the logo are as refused as they were, whatever its category says',
	array_filter( [ $page( '[prose /project/company/general/description]' ), $page( '[prose /project/company/general/description]', 'header' ), $page( '[prose /project/company/general/description]', 'footer' ), $page( '[pic /logo]' ) ], static fn( array $parts ): bool => is_array( \Nino\Blocks::validate( $frameSite, 'probe', $parts ) ) === true ) === []
	&& is_array( \Nino\Blocks::validate( $frameSite, 'probe', array_merge( $page( '[prose ~title]' ), [ 'texts' => [ 'de_DE' => '{"title":"x"}', 'en_US' => '{"title":"x"}' ] ] ) ) ) === true );
check( 'the category of a block is the side of its root: a footer in any other category, a header in the footer category and a footer in the header category are no block, nor is a block of the page in the category of a header or a footer',
	array_filter( [ 'content', 'intro', 'misc', 'header' ], static fn( string $category ): bool => is_string( \Nino\Blocks::validate( $frameSite, 'footer', $frame( $footer( '[prose /project/company/general/description]' ), $category ) ) ) === false ) === []
	&& is_string( \Nino\Blocks::validate( $frameSite, 'header', $frame( "[crown-wrap id=\"header\"][/crown-wrap]", 'footer' ) ) ) === true && is_array( \Nino\Blocks::validate( $frameSite, 'header', $frame( "[crown-wrap id=\"header\"][/crown-wrap]", 'header' ) ) ) === true );

// Drawn: what a page draws for the call, with the same care, and for a key that is not there as a page does - without a word in the log
\Nino\Html::addFills( $frameSite, [ '/project/company/general/description' => 'Acme <b>Ltd</b> <script>alert(1)</script>' ], '*' );
ninoWarnings();
$drawn = is_array( $good ) === true ? blocksDraw( $frameSite, $good['source'] ) : '';
$onAPage = blocksDraw( $frameSite, '[prose /project/company/general/description format="inline" size="s"]' );
check( 'a frame draws the text of the site as a page draws the same call, with the same cleaning: the markup of the text that is allowed stays, a script does not stand', str_contains( $drawn, 'Acme' ) === true && str_contains( $drawn, '<script' ) === false && str_contains( $drawn, $onAPage ) === true );

$absent = blocksSite();
ninoWarnings();
$noText = blocksDraw( $absent, $good['source'] );
$noTextOnAPage = blocksDraw( $absent, '[prose /project/company/general/description format="inline" size="s"]' );
check( 'where the site has no such text - a package of another site - the frame is drawn without it, as a page draws a missing text, and nothing is said in the log, once or for each call', str_contains( $noText, $noTextOnAPage ) === true && str_contains( $noText, 'Acme' ) === false && ninoWarnings() === [] );

// What a frame reads, for a tool to show before the block is put in: the keys of its texts and the logo, each once; a block of the pages reads none
check( 'reads() lists the keys a frame names - texts and logo, sorted, each once - and nothing of the block\'s own slots, and is empty for a block of the pages',
	is_array( $good ) === true && \Nino\Blocks::reads( $good + [ 'tree' => \Nino\Markup::parse( $good['source'], \Nino\Components::containers( $frameSite ) ) ] ) === [ '/logo', '/project/company/general/description' ]
	&& \Nino\Blocks::reads( [ 'side' => 'footer', 'tree' => \Nino\Markup::parse( $footer( '[prose /project/a/b/c][prose /module/x/y/z][prose /project/a/b/c][prose ~title][prose /nino/placeholder/landscape]' ), \Nino\Components::containers( $frameSite ) ) ] ) === [ '/module/x/y/z', '/project/a/b/c' ]
	&& \Nino\Blocks::reads( [ 'side' => 'page', 'tree' => \Nino\Markup::parse( '[band-wrap id="x"][prose /project/a/b/c][/band-wrap]', \Nino\Components::containers( $frameSite ) ) ] ) === [] && \Nino\Blocks::reads( [] ) === [] );

// --- G. the roots of a block are in the schema ------------------------------------------------------------

echo "\nG. A component says it is the root of a block, and of which side of a page\n";

// Three roots of a feature's own, one for each side, and two components that take a picture as their first word: one draws a logo, one does not
$rootSite = blocksSite();
$bare = ninoSandbox( 'blocks-bare' );

foreach( [ 'probe-top' => 'page', 'probe-head' => 'header', 'probe-foot' => 'footer' ] as $name => $side )
	\Nino\Components::addComponent( $rootSite, $name, [ 'label' => $name, 'in' => [ 'page' ], 'offers' => [ 'flow' ], 'block' => $side, 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '' ] ], 'template' => '<div[[id]] class="[[class]]">[[content]]</div>' ] );

\Nino\Components::addComponent( $rootSite, 'probe-mark', [ 'label' => 'Mark', 'in' => [ 'flow' ], 'source' => 'image', 'logo' => true, 'template' => '<i class="[[class]]">[[value]]</i>' ] );
\Nino\Components::addComponent( $rootSite, 'probe-pic', [ 'label' => 'Pic', 'in' => [ 'flow' ], 'source' => 'image', 'template' => '<i class="[[class]]">[[value]]</i>' ] );

$wraps = \Nino\Blocks::wraps( $rootSite );
ksort( $wraps );
check( 'the roots of a block are what the schemas of the register say: the three of the test feature and the three of the probes, each with its side, and a project that registered none has none',
	$wraps === [ 'band-wrap' => 'page', 'crown-wrap' => 'header', 'foot-wrap' => 'footer', 'probe-foot' => 'footer', 'probe-head' => 'header', 'probe-top' => 'page' ] && \Nino\Blocks::wraps( $bare ) === [] );

$rootParts = static fn( string $root, string $category, string $inside = '' ): array => $frame( '['. $root. ' id="x"]'. $inside. '[/'. $root. ']', $category );
$sides = [ 'probe-top' => 'page', 'probe-head' => 'header', 'probe-foot' => 'footer' ];
$taken = [];

foreach( $sides as $root => $side )
	foreach( [ 'content', 'intro', 'header', 'footer' ] as $category )
		if( is_array( \Nino\Blocks::validate( $rootSite, 'probe', $rootParts( $root, $category ) ) ) !== ( $side === 'page' ? in_array( $category, [ 'content', 'intro' ], true ) : $category === $side ) )
			$taken[] = $root. ' as '. $category;

check( 'a block of a root that is not one of the kernel\'s is a block, and its category is the side of its root in both directions: header for a header, footer for a footer, one of the others for the page, and nothing else'
	. ( $taken === [] ? '' : ' - against: '. implode( ', ', $taken ) ), $taken === [] );
check( 'a component that is no root of a block is no root, whatever its name, and a name nobody brings is none either',
	is_string( \Nino\Blocks::validate( $rootSite, 'probe', $rootParts( 'probe-mark', 'content' ) ) ) === true && is_string( \Nino\Blocks::validate( $rootSite, 'probe', $rootParts( 'nobody-wrap', 'content' ) ) ) === true );

// The root a feature that is off brings: the block needs the feature, as it does for any component of it, and is no refusal
$bare['./nino/filesystem/path'] = $root;
$kitOff = \Nino\Blocks::validate( $bare, 'probe', $rootParts( 'band-wrap', 'content' ) );
check( 'with the test feature off the block of a band is a block that needs it: listed with missing, the side its category says, and nothing of it to draw',
	is_array( $kitOff ) === true && $kitOff['missing'] === [ 'kit' ] && $kitOff['side'] === 'page' );
blocksWrite( ninoSandboxDir( $bare ). '/private/blocks', 'probe-block', $rootParts( 'band-wrap', 'content' ) );
blocksRequest( $bare );
\Nino\Blocks::forget( $bare );
check( '...and it is read from a folder, listed with missing, refused by nothing, and get() has no tree and no source to draw', ( \Nino\Blocks::all( $bare )['probe-block']['missing'] ?? [] ) === [ 'kit' ] && \Nino\Blocks::rejected( $bare ) === []
	&& isset( \Nino\Blocks::get( $bare, 'probe-block' )['tree'] ) === false && isset( \Nino\Blocks::get( $bare, 'probe-block' )['source'] ) === false );

// A root of a feature that is off - Gone brings gone-head - has the side the category says, and the limits of that side: what a frame reads, and no more
$offSite = blocksSite();
$goneParts = static fn( string $category, string $inside ): array => $frame( '[gone-head id="x"]'. $inside. '[/gone-head]', $category );
$goneHeader = \Nino\Blocks::validate( $offSite, 'probe', $goneParts( 'header', '[prose /project/company/general/description]' ) );
$notGone = [];

foreach( [ 'a text of the project in a block of the page' => $goneParts( 'content', '[prose /project/company/general/description]' ), 'a key of the configuration in a header' => $goneParts( 'header', '[prose /nino/config/mail/password]' ),
	'a text as a picture in a header' => $goneParts( 'header', '[pic /project/company/general/description]' ), 'the logo for a component that is no logo' => $goneParts( 'header', '[pic /logo]' ) ] as $label => $parts )
	if( is_array( \Nino\Blocks::validate( $offSite, 'probe', $parts ) ) === true )
		$notGone[] = $label;

check( 'a header block of a root that a feature which is off brings reads what a frame reads - a text of the project - and nothing more: not in the category of the page, not a key of the configuration, not a picture it is not'
	. ( $notGone === [] ? '' : ' - taken: '. implode( ', ', $notGone ) ), is_array( $goneHeader ) === true && $goneHeader['missing'] === [ 'gone' ] && $goneHeader['side'] === 'header' && $notGone === [] );

// The feature is on, and the root says it is of the page: the block that was a header is no block
\Nino\Components::addComponent( $offSite, 'gone-head', [ 'label' => 'Gone', 'in' => [ 'page' ], 'offers' => [ 'flow' ], 'block' => 'page', 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '' ] ], 'template' => '<div[[id]]>[[content]]</div>' ] );
check( 'once the feature is on the real side counts: the block of the category header whose root is of the page is refused, and the one of the category content is a block',
	is_string( \Nino\Blocks::validate( $offSite, 'probe', $goneParts( 'header', '' ) ) ) === true && is_array( \Nino\Blocks::validate( $offSite, 'probe', $goneParts( 'content', '' ) ) ) === true );

// What a frame reads is the right of the root's side: the root of a header and of a footer of a feature of the test have it, the root of the page of the same feature has not
$reading = '[prose /project/company/general/description][probe-mark /logo]';
$answers = [];

foreach( $sides as $root => $side )
	$answers[$root] = is_array( \Nino\Blocks::validate( $rootSite, 'probe', $rootParts( $root, $side === 'page' ? 'content' : $side, $reading ) ) );

check( 'the right to read a text of the project and the logo is the right of a root that says header or footer: it holds for the header root and the footer root of another feature, and not for its root of the page',
	$answers === [ 'probe-top' => false, 'probe-head' => true, 'probe-foot' => true ] );

$notRead = [];

foreach( [
	'a text in the page root'		=> [ 'probe-top', 'content', '[prose /project/company/general/description]' ],
	'the logo in the page root'	=> [ 'probe-top', 'content', '[probe-mark /logo]' ],
	'a picture in a header'			=> [ 'probe-head', 'header', '[probe-pic /logo]' ],
	'another picture'						=> [ 'probe-head', 'header', '[probe-mark /logo/other]' ],
	'the logo as a text'				=> [ 'probe-foot', 'footer', '[prose /logo]' ],
	'a configuration key'				=> [ 'probe-foot', 'footer', '[prose /nino/config/mail/password]' ],
] as $label => [ $root, $category, $inside ] )
	if( is_array( \Nino\Blocks::validate( $rootSite, 'probe', $rootParts( $root, $category, $inside ) ) ) === true )
		$notRead[] = $label;

check( 'what a root of another feature may read is what the ones of the kernel\'s may: only the logo of a component that says it draws one, only the form of a key, and nothing at all for a root of the page'
	. ( $notRead === [] ? '' : ' - taken: '. implode( ', ', $notRead ) ), $notRead === [] );

// Read from a folder, listed with its side, told what it reads, and drawn
$own = ninoSandboxDir( $rootSite ). '/private/blocks';

foreach( $sides as $root => $side )
	blocksWrite( $own, $root. '-block', $rootParts( $root, $side === 'page' ? 'content' : $side, $side === 'page' ? '' : $reading ) );

blocksRequest( $rootSite );
\Nino\Blocks::forget( $rootSite );
ninoWarnings();

$listed = \Nino\Blocks::all( $rootSite );
$whole = static fn( string $key ): array => (array) \Nino\Blocks::get( $rootSite, $key );
check( 'the blocks of the three roots are read from a folder: each is listed with its root, its side and its category, none is refused, and nothing is said',
	array_map( static fn( string $key ): array => [ $listed[$key]['wrap'] ?? '', $listed[$key]['side'] ?? '', $listed[$key]['category'] ?? '' ], array_map( static fn( string $root ): string => $root. '-block', array_keys( $sides ) ) )
		=== [ [ 'probe-top', 'page', 'content' ], [ 'probe-head', 'header', 'header' ], [ 'probe-foot', 'footer', 'footer' ] ] && \Nino\Blocks::rejected( $rootSite ) === [] && ninoWarnings() === [] );
check( 'reads() answers the keys of a block by the side of its root: the header and the footer of the other feature name the text and the logo, its page root nothing',
	array_map( static fn( string $key ): array => \Nino\Blocks::reads( $whole( $key ) ), [ 'probe-top-block', 'probe-head-block', 'probe-foot-block' ] )
		=== [ [], [ '/logo', '/project/company/general/description' ], [ '/logo', '/project/company/general/description' ] ] );

\Nino\Html::addFills( $rootSite, [ '/project/company/general/description' => 'Acme' ], '*' );
check( 'a block of such a root is drawn by its own component, with the text of the site in it', str_starts_with( blocksDraw( $rootSite, $whole( 'probe-head-block' )['source'] ), '<div id="x" class="probe-head">' ) === true
	&& str_contains( blocksDraw( $rootSite, $whole( 'probe-foot-block' )['source'] ), 'Acme' ) === true );

// --- H. a block may bring parts/ ---------------------------------------------------------------------------

echo "\nH. The folder parts/ of a block: its shape is checked, nothing of it is read\n";

$partsSite = blocksSite();
$partsOwn = ninoSandboxDir( $partsSite ). '/private/blocks';
$partsElsewhere = ninoSandboxDir( $partsSite ). '/elsewhere-parts';
mkdir( $partsElsewhere. '/a', 0755, true );
file_put_contents( $partsElsewhere. '/a/part.json', '{}' );
file_put_contents( $partsElsewhere. '/file.css', 'a{}' );

/**	A block with the files of parts/ below it: a path => its bytes, a path that ends in / is a folder, and a link => the path it leads to	*/
$partsBlock = static function( string $dir, string $key, array $files, array $links = [] ): bool {

	blocksWrite( $dir, $key, blocksParts() );
	$linked = true;

	foreach( $files as $path => $bytes ) {

		if( str_ends_with( $path, '/' ) === true ) {

			mkdir( $dir. '/'. $key. '/'. $path, 0755, true );
			continue;
		}

		@mkdir( dirname( $dir. '/'. $key. '/'. $path ), 0755, true );
		file_put_contents( $dir. '/'. $key. '/'. $path, $bytes );
	}

	foreach( $links as $path => $target ) {

		@mkdir( dirname( $dir. '/'. $key. '/'. $path ), 0755, true );
		$linked = @symlink( $target, $dir. '/'. $key. '/'. $path ) && $linked;
	}

	return $linked;
};

$groupSentence = ' is a link or no folder: parts/ holds folders, one for each group of parts, and nothing else';
$jsonLimit = ' is a link, no file or longer than '. \Nino\Blocks::MAX_JSON. ' bytes';
$lookLimit = ' is a link, no file or longer than '. \Nino\Packages::MAX_CSS. ' bytes';
$lookName = ': there are <component>.<look>.css files, the names slugs of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters each, and nothing else';
$seventeen = [];
$sixteen = [];

for( $number = 1; $number <= 17; $number++ ) {

	$seventeen['parts/g'. $number. '/part.json'] = '{}';
	$sixteen['parts/g'. $number. '/part.json'] = '{}';
}

unset( $sixteen['parts/g17/part.json'] );
$looks = [ 'parts/a/part.json' => '{}' ];

for( $number = 1; $number <= 17; $number++ )
	$looks['parts/a/looks/c'. $number. '.round.css'] = 'a{}';

$sixteenLooks = $looks;
unset( $sixteenLooks['parts/a/looks/c17.round.css'] );

// A block with parts/ is a block that has none: the answer is the one of the same block without it, array for array, and it is drawn the same
$partsBlock( $partsOwn, 'plain', [] );
$partsBlock( $partsOwn, 'brings', [ 'parts/a/part.json' => '{"x":1}', 'parts/a/looks/button.round.css' => 'a{}', 'parts/b/part.json' => '{}' ] );
blocksRequest( $partsSite );
$listed = \Nino\Blocks::all( $partsSite );
$plain = \Nino\Blocks::get( $partsSite, 'plain' );
$brings = \Nino\Blocks::get( $partsSite, 'brings' );
check( 'a block that brings parts/ with two groups is listed, and its answer is the answer of the same block without parts/, whole array for whole array - but for its key', isset( $listed['brings'] ) === true && array_merge( $listed['brings'], [ 'key' => 'plain' ] ) === $listed['plain']
	&& is_array( $brings ) === true && array_merge( $brings, [ 'key' => 'plain' ] ) === $plain && \Nino\Blocks::rejected( $partsSite ) === [] );
check( 'it is drawn the same: get() gives the tree of the block without parts/', is_array( $brings ) === true && blocksDraw( $partsSite, $brings['source'] ) === blocksDraw( $partsSite, (string) ( $plain['source'] ?? '' ) ) );

// Shapes the kernel takes: the limits themselves, an empty looks/, what the file system hides
$partsBlock( $partsOwn, 'limit-groups', $sixteen );
$partsBlock( $partsOwn, 'limit-looks', $sixteenLooks );
$partsBlock( $partsOwn, 'empty-looks', [ 'parts/a/part.json' => '{}', 'parts/a/looks/' => '' ] );
$partsBlock( $partsOwn, 'dot-names', [ 'parts/a/part.json' => '{}', 'parts/.keep' => '', 'parts/.hidden/' => '', 'parts/a/.keep' => '', 'parts/a/looks/' => '', 'parts/a/looks/.keep' => '' ] );
$partsBlock( $partsOwn, 'limit-size', [ 'parts/a/part.json' => str_repeat( 'x', \Nino\Blocks::MAX_JSON ), 'parts/a/looks/button.round.css' => str_repeat( 'x', \Nino\Packages::MAX_CSS ) ] );
blocksRequest( $partsSite );
$listed = \Nino\Blocks::all( $partsSite );
$taken = [ 'limit-groups' => '16 groups of parts', 'limit-looks' => '16 looks in a group', 'empty-looks' => 'an empty looks/', 'dot-names' => 'names that begin with a dot, which the file system keeps', 'limit-size' => 'a part.json and a look of the size that is the limit' ];

foreach( $taken as $key => $label )
	check( 'parts/ with '. $label. ' is taken', isset( $listed[$key] ) === true && ( \Nino\Blocks::rejected( $partsSite )['project/'. $key] ?? '' ) === '' );

// Shapes the kernel refuses, each with its sentence
$cases = [
	'a file in parts/'													=> [ [ 'parts/a/part.json' => '{}', 'parts/stray.txt' => 'x' ], [], 'parts/stray.txt'. $groupSentence ],
	'parts that is a file'											=> [ [ 'parts' => 'x' ], [], 'parts is a link, or no folder' ],
	'parts that is a link'											=> [ [], [ 'parts' => $partsElsewhere ], 'parts is a link, or no folder' ],
	'a group that is a link'										=> [ [ 'parts/b/part.json' => '{}' ], [ 'parts/a' => $partsElsewhere. '/a' ], 'parts/a'. $groupSentence ],
	'a part.json that is a link'								=> [ [ 'parts/a/' => '' ], [ 'parts/a/part.json' => $partsElsewhere. '/a/part.json' ], 'parts/a/part.json'. $jsonLimit ],
	'a look that is a link'											=> [ [ 'parts/a/part.json' => '{}' ], [ 'parts/a/looks/button.round.css' => $partsElsewhere. '/file.css' ], 'parts/a/looks/button.round.css'. $lookLimit ],
	'a group without part.json'									=> [ [ 'parts/a/looks/button.round.css' => 'a{}' ], [], 'parts/a has no part.json' ],
	'a part.css in a group'											=> [ [ 'parts/a/part.json' => '{}', 'parts/a/part.css' => 'a{}' ], [], 'parts/a/part.css: a group of parts holds part.json and looks/' ],
	'another file in a group'										=> [ [ 'parts/a/part.json' => '{}', 'parts/a/readme.txt' => 'x' ], [], 'parts/a/readme.txt: a group of parts holds part.json and looks/' ],
	'a look with the name button.css'						=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks/button.css' => 'a{}' ], [], 'parts/a/looks/button.css'. $lookName ],
	'a look that is a php file'									=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks/x.php' => '<?php' ], [], 'parts/a/looks/ holds "x.php": a block is data and has no code' ],
	'a folder in looks/'												=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks/button.round.css/' => '' ], [], 'parts/a/looks/button.round.css'. $lookLimit ],
	'17 groups'																	=> [ $seventeen, [], 'parts/ holds more than '. 16 .' groups of parts' ],
	'17 looks in a group'												=> [ $looks, [], 'parts/a/looks/ holds more than '. 16 .' files' ],
	'a part.json over the limit'								=> [ [ 'parts/a/part.json' => str_repeat( 'x', \Nino\Blocks::MAX_JSON + 1 ) ], [], 'parts/a/part.json'. $jsonLimit ],
	'a look over the limit'											=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks/button.round.css' => str_repeat( 'x', \Nino\Packages::MAX_CSS + 1 ) ], [], 'parts/a/looks/button.round.css'. $lookLimit ],
	'an empty parts/'														=> [ [ 'parts/' => '' ], [], 'parts/ holds no group: there are one to 16 folders, one for each group of parts' ],
	'a group that is a php name'								=> [ [ 'parts/a/part.json' => '{}', 'parts/x.php/' => '' ], [], 'parts/ holds "x.php": a block is data and has no code' ],
	'a hidden php file in parts/'								=> [ [ 'parts/a/part.json' => '{}', 'parts/.x.php' => '<?php' ], [], 'parts/ holds ".x.php": a block is data and has no code' ],
	'a hidden php file in a group'							=> [ [ 'parts/a/part.json' => '{}', 'parts/a/.x.php' => '<?php' ], [], 'parts/a/ holds ".x.php": a block is data and has no code' ],
	'a group with a name that is no slug'				=> [ [ 'parts/Bad/part.json' => '{}' ], [], 'parts/Bad: the name of a group of parts is a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters' ],
	'a looks that is a file'										=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks' => 'x' ], [], 'parts/a/looks is a link, or no folder' ],
	'a looks that is a link'										=> [ [ 'parts/a/part.json' => '{}' ], [ 'parts/a/looks' => $partsElsewhere ], 'parts/a/looks is a link, or no folder' ],
	'a hidden php file in looks/'								=> [ [ 'parts/a/part.json' => '{}', 'parts/a/looks/.x.php' => '<?php' ], [], 'parts/a/looks/ holds ".x.php": a block is data and has no code' ],
];
$notRun = [];
$keys = [];
$number = 0;

foreach( $cases as $label => [ $files, $links, $sentence ] ) {

	$key = 'refused-'. ++$number;
	$keys[$label] = $key;

	if( $partsBlock( $partsOwn, $key, $files, $links ) === false )
		$notRun[$label] = true;
}

blocksRequest( $partsSite );
$listed = \Nino\Blocks::all( $partsSite );
$rejected = \Nino\Blocks::rejected( $partsSite );
ninoWarnings();

foreach( $cases as $label => [ $files, $links, $sentence ] )
	check( 'parts/ with '. $label. ' is refused: "'. $sentence. '"'. ( isset( $notRun[$label] ) === true ? ' (no links here: not run)' : '' ),
		isset( $notRun[$label] ) === true || ( isset( $listed[$keys[$label]] ) === false && ( $rejected['project/'. $keys[$label]] ?? '' ) === $sentence ) );

// What is kept: the stamp holds what parts/ is made of
$cache = \Nino\Filesystem::path( $partsSite, \Nino\Blocks::CACHE );
blocksRequest( $partsSite );
\Nino\Blocks::all( $partsSite );
check( 'what was read is kept, with parts/ of a block among it', is_file( $cache ) === true && isset( \Nino\Blocks::all( $partsSite )['brings'] ) === true );

file_put_contents( $partsOwn. '/brings/parts/a/x.php', '<?php echo 1;' );
blocksRequest( $partsSite );
check( 'a php file that comes into a group of a block that was read is seen by the next request: the block is refused', isset( \Nino\Blocks::all( $partsSite )['brings'] ) === false
	&& ( \Nino\Blocks::rejected( $partsSite )['project/brings'] ?? '' ) === 'parts/a/ holds "x.php": a block is data and has no code' );
unlink( $partsOwn. '/brings/parts/a/x.php' );
blocksRequest( $partsSite );
check( 'and it is a block when the file goes', isset( \Nino\Blocks::all( $partsSite )['brings'] ) === true );

// A look written over in place: the folders keep their time, the file changes its size
$look = $partsOwn. '/brings/parts/a/looks/button.round.css';
$times = [ filemtime( $partsOwn. '/brings' ), filemtime( $partsOwn. '/brings/parts' ), filemtime( $partsOwn. '/brings/parts/a' ), filemtime( $partsOwn. '/brings/parts/a/looks' ) ];
$time = filemtime( $look );
file_put_contents( $look, str_repeat( 'x', \Nino\Packages::MAX_CSS + 1 ) );
touch( $look, $time );
touch( $partsOwn. '/brings', $times[0] );
touch( $partsOwn. '/brings/parts', $times[1] );
touch( $partsOwn. '/brings/parts/a', $times[2] );
touch( $partsOwn. '/brings/parts/a/looks', $times[3] );
blocksRequest( $partsSite );
check( 'a look written over in place with a size over the limit - the folders and the file keep their time - is seen by the next request: the block is refused', isset( \Nino\Blocks::all( $partsSite )['brings'] ) === false
	&& ( \Nino\Blocks::rejected( $partsSite )['project/brings'] ?? '' ) === 'parts/a/looks/button.round.css'. $lookLimit );
file_put_contents( $look, 'a{}' );
touch( $look, $time );
blocksRequest( $partsSite );
\Nino\Blocks::all( $partsSite );

// A file kept by the rules of the blocks before they took parts/: the block is marked as refused with the sentence of that time, and the stamp is the stamp of the files
$kept = (array) include $cache;
$kept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ], 'blocks-can-be-unlisted' ] ) );
unset( $kept['blocks']['brings'] );
$kept['rejected']['project/brings'] = 'the folder holds "parts": there are block.json, block.tpl, text/, images/ and variants/';
\Nino\Filesystem::putFileContent( $partsSite, \Nino\Blocks::CACHE, $kept, true );
unset( $partsSite['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $partsSite );
check( 'a file kept by the rules of the blocks before they took parts/, with a block that has it marked as refused, is read once more, though its stamp is the stamp of the files: the block is listed', isset( \Nino\Blocks::all( $partsSite )['brings'] ) === true
	&& isset( \Nino\Blocks::rejected( $partsSite )['project/brings'] ) === false );

// A file kept by the rules of the blocks before a loop held what its container holds: the block is marked as refused for a place, and the stamp is the stamp of the files
$kept = (array) include $cache;
$kept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ], 'blocks-can-require' ] ) );
unset( $kept['blocks']['brings'] );
$kept['rejected']['project/brings'] = 'block.tpl, at 0.1.1: place (text) - against the rules of the register';
\Nino\Filesystem::putFileContent( $partsSite, \Nino\Blocks::CACHE, $kept, true );
unset( $partsSite['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $partsSite );
check( 'a file kept by the rules of the blocks before a loop held what its container holds, with a block that has it marked as refused for a place, is read once more, though its stamp is the stamp of the files: the block is listed', isset( \Nino\Blocks::all( $partsSite )['brings'] ) === true
	&& isset( \Nino\Blocks::rejected( $partsSite )['project/brings'] ) === false );

\Nino\Filesystem::removeDir( ninoSandboxDir( $partsSite ) );

// --- I. a block names the features it requires -------------------------------------------------------------

echo "\nI. The key requires: a call of a feature that is not installed lets the form rest\n";

$reqSite = blocksSite();
$reqOwn = ninoSandboxDir( $reqSite ). '/private/blocks';
$reqFile = \Nino\Filesystem::path( $reqSite, \Nino\Blocks::CACHE );
$reqRoots = 'the root of block.tpl is one of the components that are the root of a block: ';

/**	The parts of a block that has $call where its title stands and names $requires in block.json - null for no key -, in a category	*/
$reqParts = static function( ?array $requires, string $call = '[not-here-card ~title]', string $category = 'content' ): array {

	$parts = blocksParts();
	$meta = json_decode( $parts['json'], true );
	$meta['category'] = $category;

	if( $requires !== null )
		$meta['requires'] = $requires;

	$parts['json'] = json_encode( $meta );
	$parts['tpl'] = str_replace( '[band-title ~title]', $call, $parts['tpl'] );

	return $parts;
};

// The feature is not installed: the block is listed, at rest and with nothing to draw - and refused where block.json names no feature
$reqRests = \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'not-here' ] ) );
blocksWrite( $reqOwn, 'needs-here', $reqParts( [ 'not-here' ] ) );
blocksWrite( $reqOwn, 'needs-nothing', $reqParts( null ) );
blocksRequest( $reqSite );
$reqAll = \Nino\Blocks::all( $reqSite );
$reqGet = \Nino\Blocks::get( $reqSite, 'needs-here' );
check( 'a block that names a feature that is not installed under requires and calls a component nobody registered is listed, rests with that feature in missing and in features, and get() answers what all() says and nothing to draw',
	is_array( $reqRests ) === true && $reqRests['missing'] === [ 'not-here' ] && $reqRests['requires'] === [ 'not-here' ] && ( $reqAll['needs-here']['missing'] ?? null ) === [ 'not-here' ]
	&& in_array( 'not-here', $reqAll['needs-here']['features'] ?? [], true ) === true && ( $reqAll['needs-here']['requires'] ?? null ) === [ 'not-here' ] && $reqGet === ( $reqAll['needs-here'] ?? null )
	&& array_intersect( [ 'tree', 'source', 'texts', 'slots' ], array_keys( (array) $reqGet ) ) === [] );
check( 'the same block without requires is refused with the sentence of the register, and a block that names nothing answers requires []',
	\Nino\Blocks::validate( $reqSite, 'probe', $reqParts( null ) ) === 'block.tpl, at 0.1.1.1: unknown (not-here-card) - against the rules of the register' && isset( $reqAll['needs-nothing'] ) === false
	&& isset( \Nino\Blocks::rejected( $reqSite )['project/needs-nothing'] ) === true && ( $reqAll['columns']['requires'] ?? null ) === [] && ( \Nino\Blocks::get( $reqSite, 'columns' )['requires'] ?? null ) === [] );

// The feature comes: the block is read once more with it - the cache of the blocks is on between the steps - and is held to the real schemas
check( 'the cache of the blocks is on, and a second request has the resting block from it', is_file( $reqFile ) === true && ( \Nino\Blocks::all( $reqSite )['needs-here']['missing'] ?? null ) === [ 'not-here' ] );
mkdir( NINO_FEATURES_DIR. '/NotHere', 0755, true );
file_put_contents( NINO_FEATURES_DIR. '/NotHere/NotHere.php', "<?php\ndeclare(strict_types=1);\nnamespace Nino\\Modules {\n\tclass NotHere {\n\t}\n}\n" );
file_put_contents( NINO_FEATURES_DIR. '/NotHere/feature.php', "<?php\nreturn [ 'key' => 'not-here', 'name' => 'NotHere', 'version' => '1.0.0' ];\n" );
blocksRequest( $reqSite );
$reqIn = \Nino\Blocks::all( $reqSite );
check( 'a feature put in that brings no component, and no name the block calls, changes the answer of the block that rests on it: the stamp holds the installed features, and the name is refused as no feature of requires is missing',
	isset( $reqIn['needs-here'] ) === false && str_contains( (string) ( \Nino\Blocks::rejected( $reqSite )['project/needs-here'] ?? '' ), 'unknown (not-here-card)' ) === true );

\Nino\Components::addComponent( $reqSite, 'not-here-card', [ 'label' => 'Card', 'in' => [ 'flow' ], 'source' => 'text', 'format' => 'inline', 'template' => '<p class="[[class]]">[[value]]</p>' ] );
blocksRequest( $reqSite );
$reqBrought = \Nino\Blocks::all( $reqSite );
$reqBlock = \Nino\Blocks::get( $reqSite, 'needs-here' ) ?? [];
$reqLines = [];

foreach( $reqBlock['slots'] ?? [] as $slot )
	$reqLines['/template/page-here/'. $reqBlock['id']. '-1/'. substr( $slot['source'], 1 )] = $reqBlock['texts']['de_DE'][$slot['name']];

\Nino\Html::addFills( $reqSite, $reqLines, 'de_DE' );
$reqHtml = isset( $reqBlock['tree'] ) === true ? \Nino\Components::render( $reqSite, $reqBlock['tree'], [ 'template' => 'page-here' ] ) : '';
check( 'with the feature installed and its component in the register the block is valid, has nothing missing, keeps its requires and is drawn',
	( $reqBrought['needs-here']['missing'] ?? null ) === [] && ( $reqBrought['needs-here']['requires'] ?? null ) === [ 'not-here' ] && isset( $reqBlock['tree'] ) === true && str_contains( $reqHtml, '>Titel</p>' ) === true );

blocksWrite( $reqOwn, 'wrong-name', $reqParts( [ 'not-here' ], '[not-heer-card ~title]' ) );
blocksRequest( $reqSite );
check( 'with the feature installed, a block that calls a name the feature does not bring is refused',
	isset( \Nino\Blocks::all( $reqSite )['wrong-name'] ) === false && str_contains( (string) ( \Nino\Blocks::rejected( $reqSite )['project/wrong-name'] ?? '' ), 'unknown (not-heer-card)' ) === true );
\Nino\Filesystem::removeDir( NINO_FEATURES_DIR. '/NotHere' );
\Nino\Filesystem::removeDir( $reqOwn. '/wrong-name' );
\Nino\Filesystem::removeDir( $reqOwn. '/needs-here' );
blocksRequest( $reqSite );

// requires names features that are installed, and some that are not
$reqCall = '[cd-timer ~title]';
$reqMany = \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'not-here', 'kit', 'other-gone' ], $reqCall ) );
check( 'requires that names a feature that is installed and two that are not gives missing the two, sorted, and keeps the order of the file in requires',
	is_array( $reqMany ) === true && $reqMany['missing'] === [ 'not-here', 'other-gone' ] && $reqMany['requires'] === [ 'not-here', 'kit', 'other-gone' ] );
check( 'requires that names only features that are installed, on or off, lets a name nobody registered be refused as it is without requires',
	\Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'kit', 'gone' ], $reqCall ) ) === 'block.tpl, at 0.1.1.1: unknown (cd-timer) - against the rules of the register'
	&& \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( null, $reqCall ) ) === 'block.tpl, at 0.1.1.1: unknown (cd-timer) - against the rules of the register' );

// A component of a feature that is off: the feature of the name is the one in missing, and only a name that no feature brings adds those of requires
$reqOffOne = \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'other-gone' ], '[gone-card ~title]' ) );
$reqOffTwo = \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'other-gone' ], '[gone-card ~title]'. $reqCall ) );
check( 'a name a feature that is off brings has that feature in missing, and no feature of requires with it; a name nobody registered beside it adds the features of requires',
	is_array( $reqOffOne ) === true && $reqOffOne['missing'] === [ 'gone' ] && is_array( $reqOffTwo ) === true && $reqOffTwo['missing'] === [ 'gone', 'other-gone' ] );

// The root: one that is no root of a block and no name of a feature that is off is the root of a form that rests, of the side the category says
$reqRoot = static function( ?array $requires, string $category ) use ( $reqParts ): array {

	$parts = $reqParts( $requires, '', $category );
	$parts['json'] = json_encode( [ 'images' => (object) [] ] + json_decode( $parts['json'], true ) );
	$parts['tpl'] = "[not-here-wrap id=\"probe\"]\n\t[prose ~inner]\n[/not-here-wrap]";
	$parts['texts'] = [ 'de_DE' => json_encode( [ 'inner' => 'I' ] ), 'en_US' => json_encode( [ 'inner' => 'I' ] ) ];

	return $parts;
};
$reqPage = \Nino\Blocks::validate( $reqSite, 'probe', $reqRoot( [ 'not-here' ], 'content' ) );
$reqHead = \Nino\Blocks::validate( $reqSite, 'probe', $reqRoot( [ 'not-here' ], 'header' ) );
$reqFoot = \Nino\Blocks::validate( $reqSite, 'probe', $reqRoot( [ 'not-here' ], 'footer' ) );
check( 'a root that is no root of a block, with a feature in requires that is not installed, is the root of a form that rests and has the side its category says: page, header, footer',
	is_array( $reqPage ) === true && $reqPage['missing'] === [ 'not-here' ] && $reqPage['side'] === 'page' && $reqPage['wrap'] === 'not-here-wrap'
	&& is_array( $reqHead ) === true && $reqHead['side'] === 'header' && is_array( $reqFoot ) === true && $reqFoot['side'] === 'footer' );
check( 'the same root without requires, and with requires that names only features that are installed, is refused with the sentence of the roots',
	str_starts_with( (string) \Nino\Blocks::validate( $reqSite, 'probe', $reqRoot( null, 'content' ) ), $reqRoots ) === true && str_starts_with( (string) \Nino\Blocks::validate( $reqSite, 'probe', $reqRoot( [ 'kit' ], 'content' ) ), $reqRoots ) === true );
// A root the register knows that is no root of a block stays refused, with requires or not
\Nino\Components::addComponent( $reqSite, 'probe-plain', [ 'label' => 'Plain', 'in' => [ 'page' ], 'offers' => [ 'flow' ], 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '' ] ], 'template' => '<div[[id]] class="[[class]]">[[content]]</div>' ] );
$reqPlain = static function( ?array $requires ) use ( $reqRoot ): array {

	$parts = $reqRoot( $requires, 'content' );
	$parts['tpl'] = "[probe-plain id=\"probe\"]\n\t[prose ~inner]\n[/probe-plain]";

	return $parts;
};
check( 'a root that the register knows and that is no root of a block is refused with the sentence of the roots, with a feature in requires that is not installed or without requires',
	str_starts_with( (string) \Nino\Blocks::validate( $reqSite, 'probe', $reqPlain( [ 'not-here' ] ) ), $reqRoots ) === true && str_starts_with( (string) \Nino\Blocks::validate( $reqSite, 'probe', $reqPlain( null ) ), $reqRoots ) === true );

// The category of a form that rests is held to the side of its root: a section is no block of the header
$reqSection = $reqParts( [ 'not-here' ], '', 'header' );
$reqSection['json'] = json_encode( [ 'images' => (object) [] ] + json_decode( $reqSection['json'], true ) );
$reqSection['tpl'] = "[band-wrap id=\"probe\"]\n\t[cd-timer ~title]\n[/band-wrap]";
$reqSection['texts'] = [ 'de_DE' => json_encode( [ 'title' => 'Titel' ] ), 'en_US' => json_encode( [ 'title' => 'Title' ] ) ];
$reqSectionOk = $reqSection;
$reqSectionOk['json'] = str_replace( '"category":"header"', '"category":"content"', $reqSection['json'] );
check( 'a form that rests is held to its category as any other: the category header for a root of a section, with a feature in requires, is refused with the sentence of the category',
	str_starts_with( (string) \Nino\Blocks::validate( $reqSite, 'probe', $reqSection ), 'the category "header" is not one for a block whose root is of the side page' ) === true && is_array( \Nino\Blocks::validate( $reqSite, 'probe', $reqSectionOk ) ) === true );

// A variant that calls a name nobody registered rests, and block.tpl stays what it is
$reqLabel = [ 'de_DE' => 'Breit', 'en_US' => 'Wide' ];
$reqVariant = static function( ?array $requires ) use ( $reqParts, $reqLabel ): array {

	$parts = $reqParts( $requires, '[band-title ~title]' );
	$meta = json_decode( $parts['json'], true );
	$meta['label'] = [ 'de_DE' => 'Ganz', 'en_US' => 'Whole' ];
	$meta['variants'] = [ 'wide' => [ 'label' => $reqLabel ] ];
	$parts['json'] = json_encode( $meta );
	$parts['variants'] = [ 'wide' => str_replace( '[band-title ~title]', '[cd-timer ~title]', $parts['tpl'] ) ];

	return $parts;
};
$reqVar = \Nino\Blocks::validate( $reqSite, 'probe', $reqVariant( [ 'not-here' ] ) );
check( 'a variant that calls a name nobody registered, under requires with a feature that is not installed, rests with that feature in its missing and block.tpl stays valid; without requires the block is refused with the sentence of the variant',
	is_array( $reqVar ) === true && $reqVar['variants']['wide']['missing'] === [ 'not-here' ] && $reqVar['missing'] === [] && isset( $reqVar['tree'] ) === false && $reqVar['slots'] !== []
	&& \Nino\Blocks::validate( $reqSite, 'probe', $reqVariant( null ) ) === 'variants/wide.tpl, at 0.1.1.1: unknown (cd-timer) - against the rules of the register' );

// What stays a fault, with a feature in requires that is not installed: each beside the call of the name, since inside it the register looks at nothing
$reqBeside = '[not-here-card ~title]';
$reqStays = [
	'a value outside what the attribute takes'		=> [ '[band-title ~title size="huge"]', 'outside (size)' ],
	'an attribute the call does not take'					=> [ '[band-title ~title foo="x"]', 'foreign (foo)' ],
	'a component at a place that is not its own'	=> [ '[band-wrap id="probe-2"][/band-wrap]', 'place (band-wrap)' ],
	'html between the calls'											=> [ '<b>x</b>', ': free - against' ],
	'a call that has html of its own'							=> [ '[raw]x[/raw]', 'html (raw)' ],
	'a shortcode that has no schema'							=> [ '[csrf]', 'bare (csrf)' ],
	'an id that stands twice'											=> [ '[/band-col][band-col id="probe-1"]', 'duplicate (id)' ],
	'a textfill'																	=> [ '[[/project/x/y/z]]', 'holds "[["' ],
	'the mark block on a call'										=> [ '[band-title ~title block="x"]', 'foreign (block)' ],
	'the mark variant on a call'									=> [ '[band-title ~title variant="x"]', 'foreign (variant)' ],
	'a source of the project'											=> [ '[band-title /project/company/general/name]', 'is neither ~name' ],
	'an id inside that is not below the root'			=> [ '[/band-col][band-col id="other"]', 'does not begin with "probe-"' ],
];
$reqRested = [];
$reqOther = [];

foreach( $reqStays as $label => [ $fault, $sentence ] ) {

	$answer = \Nino\Blocks::validate( $reqSite, 'probe', $reqParts( [ 'not-here' ], $reqBeside. $fault ) );

	if( is_array( $answer ) === true )
		$reqRested[] = $label;
	else if( str_contains( $answer, $sentence ) === false )
		$reqOther[] = $label. ': '. $answer;
}

check( 'each of '. count( $reqStays ). ' faults beside the call of a name nobody registered stays a fault with a feature in requires that is not installed, with its own sentence'. ( $reqRested === [] ? '' : ' - rests: '. implode( '; ', $reqRested ) ). ( $reqOther === [] ? '' : ' - other: '. implode( '; ', $reqOther ) ),
	$reqRested === [] && $reqOther === [] );

// The key in block.json: a list of one to eight keys of features, each once
$reqMeta = static function( mixed $value ) use ( $reqSite, $reqParts ): array|string {

	$parts = $reqParts( null, '[band-title ~title]' );
	$meta = json_decode( $parts['json'], false );
	$meta->requires = $value;
	$parts['json'] = json_encode( $meta );

	return \Nino\Blocks::validate( $reqSite, 'probe', $parts );
};
$reqBad = [
	'a map'													=> (object) [ '0' => 'not-here' ],
	'a map with names'							=> (object) [ 'a' => 'not-here' ],
	'an empty list'									=> [],
	'an empty map'									=> (object) [],
	'nine keys'											=> [ 'a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9' ],
	'a text'												=> 'not-here',
	'a key that is no text'					=> [ 5 ],
	'a key that is no slug'					=> [ 'Not-Here' ],
	'a key of 41 characters'				=> [ 'a'. str_repeat( 'b', 40 ) ],
	'a key that is twice in it'			=> [ 'not-here', 'other', 'not-here' ],
	'a key that is empty'						=> [ '' ],
];
$reqNotRefused = [];

foreach( $reqBad as $label => $value )
	try {

		if( is_string( $reqMeta( $value ) ) === false || str_contains( (string) $reqMeta( $value ), 'requires' ) === false )
			$reqNotRefused[] = $label;
	}
	catch( \Throwable ) {
		$reqNotRefused[] = $label. ' (throws)';
	}

check( 'a requires that is not a list of one to eight different keys of features, each of at most 40 characters, refuses the block with a sentence that names requires'. ( $reqNotRefused === [] ? '' : ' - not: '. implode( '; ', $reqNotRefused ) ), $reqNotRefused === [] );
$reqEight = $reqMeta( [ 'a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8' ] );
$reqLong = $reqMeta( [ 'a'. str_repeat( 'b', 39 ) ] );
check( 'eight keys, and one of 40 characters, are taken; requires is a key of the block and keeps the order of the file',
	is_array( $reqEight ) === true && $reqEight['requires'] === [ 'a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8' ] && is_array( $reqLong ) === true && $reqMeta( [ 'kit' ] )['requires'] === [ 'kit' ] && $reqMeta( [ 'kit' ] )['missing'] === [] );
check( 'a block that names a feature and calls only components the register has is a block, and nothing is missing of it', is_array( $reqEight ) === true && $reqEight['missing'] === [] );

// What was kept by the rules before requires: read once more, and a file whose blocks have no requires is read once more though its rules are the present
blocksWrite( $reqOwn, 'resting', $reqParts( [ 'not-here' ], $reqCall ) );
blocksRequest( $reqSite );
\Nino\Blocks::all( $reqSite );
$reqKept = (array) include $reqFile;
$reqKept['rules'] = sha1( serialize( [ \Nino\Blocks::CATEGORIES, [ 'header', 'footer' ], 'blocks-can-bring-parts' ] ) );
$reqKept['blocks']['resting']['missing'] = [ 'stale' ];
\Nino\Filesystem::putFileContent( $reqSite, \Nino\Blocks::CACHE, $reqKept, true );
unset( $reqSite['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $reqSite );
check( 'a file kept by the rules of the blocks before they had requires is read once more, though its stamp is the stamp of the files: the block is what its folder says',
	( \Nino\Blocks::all( $reqSite )['resting']['missing'] ?? null ) === [ 'not-here' ] );

blocksRequest( $reqSite );
\Nino\Blocks::all( $reqSite );
$reqKept = (array) include $reqFile;

foreach( array_keys( $reqKept['blocks'] ) as $key )
	unset( $reqKept['blocks'][$key]['requires'] );

$reqKept['blocks']['resting']['missing'] = [ 'stale' ];
\Nino\Filesystem::putFileContent( $reqSite, \Nino\Blocks::CACHE, $reqKept, true );
unset( $reqSite['./nino/filesystem/cache'][\Nino\Blocks::CACHE] );
blocksRequest( $reqSite );
$reqShaped = \Nino\Blocks::all( $reqSite );
check( 'a file whose blocks have no requires is read once more: every block listed has requires as a list',
	count( $reqShaped ) > 0 && array_diff( array_map( static fn( array $block ): int => is_array( $block['requires'] ?? null ) ? 1 : 0, $reqShaped ), [ 1 ] ) === [] && ( $reqShaped['resting']['missing'] ?? null ) === [ 'not-here' ] );

// A feature that is taken away by hand puts the block back to rest, and the stamp sees it
mkdir( NINO_FEATURES_DIR. '/NotHere', 0755, true );
file_put_contents( NINO_FEATURES_DIR. '/NotHere/NotHere.php', "<?php\ndeclare(strict_types=1);\nnamespace Nino\\Modules {\n\tclass NotHere {\n\t}\n}\n" );
file_put_contents( NINO_FEATURES_DIR. '/NotHere/feature.php', "<?php\nreturn [ 'key' => 'not-here', 'name' => 'NotHere', 'version' => '1.0.0' ];\n" );
blocksRequest( $reqSite );
$reqWith = isset( \Nino\Blocks::all( $reqSite )['resting'] );
\Nino\Filesystem::removeDir( NINO_FEATURES_DIR. '/NotHere' );
blocksRequest( $reqSite );
check( 'a feature that is put in and taken away is seen by the next request each time: the block is refused with it - the feature brings no such component - and rests without it', $reqWith === false && ( \Nino\Blocks::all( $reqSite )['resting']['missing'] ?? null ) === [ 'not-here' ] );

\Nino\Filesystem::removeDir( ninoSandboxDir( $reqSite ) );
ninoWarnings();

\Nino\Filesystem::removeDir( ninoSandboxDir( $rootSite ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $bare ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $offSite ) );

\Nino\Filesystem::removeDir( ninoSandboxDir( $frameSite ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $absent ) );

\Nino\Filesystem::removeDir( ninoSandboxDir( $looped ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $linkSite ) );
ninoDone( $appData );
