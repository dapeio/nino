<?php
declare(strict_types=1);

/**
 *	Nino
 *	packages-smoke.php	Contract test for \Nino\Packages - what comes from outside as a folder of files, a feature or a theme:
 *
 *											A. a good theme passes, lies in its place and is what it should be - a svg as the picture that was rebuilt - and a folder that is no
 *											   kind of package is refused by its kind
 *											B. what is refused, with the path - the theme with a php file, with an @import, with a token of another group, and the
 *											   neighbours - and that nothing of it lies on the disk
 *											C. the exchange: put back where it fails, one change at a time, what a run that was cut off left is cleared, removal
 *											D. the places: the folders, the roots of the blocks, a backup that carries no package and no theme
 *
 *	Usage: php tests/packages-smoke.php
 */

// The one feature of the run is the test feature of the kernel: the components a block of a package is made of
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/kit' );

require __DIR__. '/harness.php';

$ignored = ninoWarnings();

// The pictures of the packages: a webp, a png and a jpeg of one pixel, written down, and a svg with a comment that a rebuild does not keep
$webp = (string) base64_decode( 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==' );
$png = (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
$svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><!-- the original --><rect id="a" width="10" height="10" fill="#f00"/></svg>';

/**
 *	A project with the test feature of the kernel on, as \Nino\init() registers it
 *
 *	@return 	array										$appData
 */
function packagesSite(): array {

	$appData = ninoSandbox( 'packages' );
	$GLOBALS['packagesSandboxes'][] = ninoSandboxDir( $appData );
	$appData['./nino/filesystem/path'] = dirname( __DIR__ );
	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Kit' ];
	$appData['/nino/html/navs'] = [ 'main', 'footer' ];

	\Nino\Features::registerComponents( $appData );

	foreach( [ 'template', 'assets', 'jstext', 'legal', 'privacy', 'json', 'imagevalues', 'csrf' ] as $shortcode )
		\Nino\Html::addShortcode( $appData, $shortcode, static fn(): string => '', null );

	return $appData;
}

/**
 *	The files of a block of the package, with a slot for a svg and one for a png
 *
 *	@param		string		$svg
 *	@param		string		$png
 *
 *	@return 	array										file below the folder of the block => bytes
 */
function packagesBlock( string $svg, string $png ): array {

	$words = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];
	$slot = static fn( string $label ): array => [ 'placeholder' => '/nino/placeholder/landscape', 'width' => 800, 'height' => 600, 'label' => $words( $label, $label ) ];

	return [
		'block.json'				=> json_encode( [ 'name' => $words( 'Probe', 'Probe' ), 'description' => $words( 'Eine Probe', 'A probe' ), 'category' => 'content', 'rank' => 5,
			'images' => [ 'background' => $slot( 'Hintergrund' ), '1-photo' => $slot( 'Foto' ) ] ] ),
		'block.tpl'					=> "[band-wrap id=\"probe\" image=\"~background\"]\n\t[band-row]\n\t\t[band-col id=\"probe-1\"]\n\t\t\t[band-title ~title]\n\t\t\t[pic ~photo alt=\"\"]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]",
		'text/de_DE.json'		=> json_encode( [ '1-title' => 'Titel' ] ),
		'text/en_US.json'		=> json_encode( [ '1-title' => 'Title' ] ),
		'images/background.svg'	=> $svg,
		'images/1-photo.png'		=> $png,
	];
}

/**
 *	A theme that has nothing against it: the page, a lever, a crown with a look and a block
 *
 *	@param		string		$version
 *	@param		array			$block				The files of its block
 *	@param		string		$preview
 *
 *	@return 	array										path => bytes
 */
function packagesTheme( string $version, array $block, string $preview ): array {

	$words = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];
	$files = [
		'theme.json'								=> json_encode( [ 'key' => 'craft-probe', 'version' => $version, 'name' => $words( 'Craft', 'Craft' ), 'description' => $words( 'Weich', 'Soft' ), 'license' => 'MIT', 'brand' => [] ] ),
		'parts/page/part.json'			=> json_encode( [ 'contract' => 'kernel@^2.0', 'tokens' => [ 'radius' => '150%' ] ] ),
		'parts/lever/part.json'		=> json_encode( [ 'contract' => 'kit@^1.0', 'tokens' => [ 'lever.radius' => '999px' ] ] ),
		'parts/lever/part.css'			=> "/*	levers - a soft shadow	*/\n.lever:not( .lever--tone-quiet ) { box-shadow: 0 2px 6px rgb( 0 0 0 / .15 ); }\n",
		'parts/crown/part.json'		=> json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => $words( 'Gestapelt', 'Stacked' ) ] ] ], 'standard' => [ 'crown-wrap' => 'stacked' ] ] ),
		'parts/crown/part.css'			=> "@media (min-width: 768px) {\n\t.crown-wrap--look-stacked .crown-wrap-inner { flex-direction: column; }\n}\n",
		'parts/crown/looks/crown-wrap.stacked.css'	=> ".crown-wrap--look-stacked { gap: 0; }\n",
		'preview.webp'							=> $preview,
		'LICENSE.txt'								=> "Probe licence\n",
		'README.md'									=> "# Craft\n",
	];

	foreach( $block as $file => $bytes )
		$files['blocks/probe/'. $file] = $bytes;

	return $files;
}

/**
 *	The files of a folder that holds blocks beside a preview and a licence. The kernel knows no kind of package for it
 *
 *	@param		array			$block
 *	@param		string		$preview
 *
 *	@return 	array
 */
function packagesPack( array $block, string $preview ): array {

	$files = [
		'preview.webp'	=> $preview,
		'LICENSE.txt'		=> "Probe licence\n",
	];

	foreach( $block as $file => $bytes )
		$files['probe/'. $file] = $bytes;

	return $files;
}

/**
 *	Everything that lies below a folder, as the paths below it
 *
 *	@param		string		$dir
 *
 *	@return 	array
 */
function packagesTree( string $dir ): array {

	$found = [];

	if( is_dir( $dir ) === false )
		return $found;

	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST ) as $entry )
		$found[] = substr( $entry->getPathname(), strlen( $dir ) + 1 );

	sort( $found );

	return $found;
}

echo "Packages - a good theme, and a folder that is no package\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$block = packagesBlock( $svg, $png );
$theme = packagesTheme( '1.0.0', $block, $webp );
$pack = packagesPack( $block, $webp );

check( 'a theme of the parts of the page, a lever and a crown with a block of two pictures passes', \Nino\Packages::check( $app, 'theme', $theme ) === null );

$placed = \Nino\Packages::place( $app, 'theme', 'craft-probe', $theme );
$folder = $private. '/packages/themes/craft-probe';
check( 'a theme is placed below private/packages/themes/<key>, and the staging folder is empty', $placed === true && is_file( $folder. '/theme.json' ) === true && packagesTree( $private. '/data/.packages' ) === [] );
check( 'every file is there byte for byte but the svg, which is the picture that was rebuilt: no comment, and it is still a drawing',
	array_diff_key( array_map( static fn( string $path ): string => (string) file_get_contents( $folder. '/'. $path ), array_combine( array_keys( $theme ), array_keys( $theme ) ) ), [ 'blocks/probe/images/background.svg' => 1 ] )
		=== array_diff_key( $theme, [ 'blocks/probe/images/background.svg' => 1 ] )
	&& str_contains( (string) file_get_contents( $folder. '/blocks/probe/images/background.svg' ), 'the original' ) === false
	&& str_contains( (string) file_get_contents( $folder. '/blocks/probe/images/background.svg' ), '<rect' ) === true );

$origins = array_column( \Nino\Blocks::roots( $app ), 'origin' );
check( 'a theme in place is no root of the blocks: they are the project and the features, in that order', $origins === [ 'project', 'kit' ] );

// A folder of blocks with a preview and a licence is no kind of package: refused by its kind, nothing placed, no folder, no entry among the installed ones
$ignored = ninoWarnings();
$asked = \Nino\Packages::check( $app, 'blocks', $pack );
$answer = \Nino\Packages::place( $app, 'blocks', 'probe-pack', $pack );
$ignored = ninoWarnings();
check( 'a package of blocks is refused by its kind where it is checked, placed and taken away, and has no folder and no entry among the installed ones',
	( $asked['code'] ?? '' ) === 'kind' && ( $answer['code'] ?? '' ) === 'kind' && ( \Nino\Packages::remove( $app, 'blocks', 'probe-pack' )['code'] ?? '' ) === 'kind' && is_dir( $private. '/packages/blocks' ) === false
	&& \Nino\Packages::dir( $app, 'blocks', 'probe-pack' ) === '' && \Nino\Packages::installed( $app, 'blocks' ) === [] && in_array( 'blocks', \Nino\Packages::KINDS, true ) === false );

echo "\nPackages - what is refused, with the path, and nothing of it on the disk\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$ignored = ninoWarnings();
$block = packagesBlock( $svg, $png );
$good = packagesTheme( '1.0.0', $block, $webp );

// A block of a theme may have variants: each is a template of its own in variants/, and block.json names it
$variantJson = json_encode( [ 'label' => [ 'de_DE' => 'Ganz', 'en_US' => 'Whole' ], 'variants' => [ 'wide' => [ 'label' => [ 'de_DE' => 'Weit', 'en_US' => 'Wide' ] ] ] ] + json_decode( $good['blocks/probe/block.json'], true ) );
$variantTpl = str_replace( 'id="probe"', 'id="probe" height="100"', $block['block.tpl'] );

// A fault in an otherwise good theme: what it is changed to, and the code and the path that say it
$faults = [
	'a variant that block.json does not name'		=> [ [ 'blocks/probe/variants/wide.tpl' => $variantTpl ], 'block', 'blocks/probe' ],
	'a variant that block.json names and no file has'	=> [ [ 'blocks/probe/block.json' => $variantJson ], 'block', 'blocks/probe' ],
	'a variant whose template is broken'				=> [ [ 'blocks/probe/block.json' => $variantJson, 'blocks/probe/variants/wide.tpl' => str_replace( '[band-title ~title]', '[nobody ~title]', $variantTpl ) ], 'block', 'blocks/probe' ],
	'a variant whose template marks its root'		=> [ [ 'blocks/probe/block.json' => $variantJson, 'blocks/probe/variants/wide.tpl' => str_replace( 'id="probe"', 'id="probe" variant'. '="wide"', $variantTpl ) ], 'block', 'blocks/probe' ],
	'a variant whose name is no slug'						=> [ [ 'blocks/probe/variants/Wide.tpl' => $variantTpl ], 'not-allowed', 'blocks/probe/variants/Wide.tpl' ],
	'a file below variants/ that is no template'	=> [ [ 'blocks/probe/variants/wide.txt' => 'x' ], 'not-allowed', 'blocks/probe/variants/wide.txt' ],
	'a folder below variants/'									=> [ [ 'blocks/probe/variants/more/wide.tpl' => $variantTpl ], 'not-allowed', 'blocks/probe/variants/more/wide.tpl' ],
	'a template of a variant that is too long'	=> [ [ 'blocks/probe/block.json' => $variantJson, 'blocks/probe/variants/wide.tpl' => $variantTpl. str_repeat( ' ', \Nino\Blocks::MAX_TEMPLATE ) ], 'long', 'blocks/probe/variants/wide.tpl' ],
	'a php file'												=> [ [ 'evil.php' => '<?php echo 1;' ], 'not-allowed', 'evil.php' ],
	'a part below a block of the package'				=> [ [ 'blocks/probe/parts/lever/part.json' => '{}' ], 'not-allowed', 'blocks/probe/parts/lever/part.json' ],
	'a look below a block of the package'				=> [ [ 'blocks/probe/parts/lever/looks/crown-wrap.stacked.css' => '.lever { color: red; }' ], 'not-allowed', 'blocks/probe/parts/lever/looks/crown-wrap.stacked.css' ],
	'a php file below a part'						=> [ [ 'parts/lever/x.php' => '<?php' ], 'not-allowed', 'parts/lever/x.php' ],
	'an @import'												=> [ [ 'parts/lever/part.css' => "@import 'x.css';\n.lever { color: red; }" ], 'css', 'parts/lever/part.css' ],
	'a token of another group, read'		=> [ [ 'parts/lever/part.css' => '.lever { color: var(--crown-wrap-ink); }' ], 'css', 'parts/lever/part.css' ],
	'a token of another group, set'			=> [ [ 'parts/lever/part.css' => ':root { --page-size: 1px; }' ], 'css', 'parts/lever/part.css' ],
	'a class of another component'			=> [ [ 'parts/lever/part.css' => '.crown-wrap { color: red; }' ], 'css', 'parts/lever/part.css' ],
	'a url()'														=> [ [ 'parts/lever/part.css' => '.lever { background: url(x.png); }' ], 'css', 'parts/lever/part.css' ],
	'an !important'											=> [ [ 'parts/lever/part.css' => '.lever { color: red !important; }' ], 'css', 'parts/lever/part.css' ],
	'an .htaccess'											=> [ [ '.htaccess' => 'Options +ExecCGI' ], 'not-allowed', '.htaccess' ],
	'a script'													=> [ [ 'parts/lever/part.js' => 'alert(1)' ], 'not-allowed', 'parts/lever/part.js' ],
	'a hidden file'											=> [ [ 'blocks/probe/.secret' => 'x' ], 'not-allowed', 'blocks/probe/.secret' ],
	'a file below a part that is no part file'	=> [ [ 'parts/lever/part.json.bak' => '{}' ], 'not-allowed', 'parts/lever/part.json.bak' ],
	'a path that climbs'								=> [ [ 'parts/../x.json' => '{}' ], 'path', 'parts/../x.json' ],
	'a second spelling of a name'				=> [ [ 'readme.md' => 'x' ], 'twice', 'readme.md' ],
	'a part.json that is too deep'			=> [ [ 'parts/lever/part.json' => str_repeat( '{"a":', 9 ). '1'. str_repeat( '}', 9 ) ], 'json', 'parts/lever/part.json' ],
	'a part.json that is too large'			=> [ [ 'parts/lever/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'x' => str_repeat( 'x', \Nino\Packages::MAX_JSON ) ] ) ], 'long', 'parts/lever/part.json' ],
	'a null byte in a text'							=> [ [ 'README.md' => "x\0y" ], 'text', 'README.md' ],
	'a block with [raw]'								=> [ [ 'blocks/probe/block.tpl' => "[band-wrap id=\"probe\" image=\"~background\"]\n\t[raw]<b>x</b>[/raw]\n[/band-wrap]" ], 'block', 'blocks/probe' ],
	'a block with a source that is not its own'	=> [ [ 'blocks/probe/block.tpl' => "[band-wrap id=\"probe\" image=\"~background\"]\n\t[band-title /project/company/name]\n\t[pic ~photo alt=\"\"]\n[/band-wrap]" ], 'block', 'blocks/probe' ],
	'a svg that is only a script, with no shape'	=> [ [ 'blocks/probe/images/background.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' ], 'block', 'blocks/probe' ],
	'a svg with a document type'				=> [ [ 'blocks/probe/images/background.svg' => '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "b">]><svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>' ], 'block', 'blocks/probe' ],
	'a picture that is not what its ending says'	=> [ [ 'blocks/probe/images/1-photo.png' => $webp ], 'block', 'blocks/probe' ],
	'a picture of no slot'							=> [ [ 'blocks/probe/images/nowhere.png' => $png ], 'block', 'blocks/probe' ],
	'a preview that is no webp'					=> [ [ 'preview.webp' => $png ], 'preview', 'preview.webp' ],
	'a theme.json with a field that is no key of a theme'	=> [ [ 'theme.json' => json_encode( [ 'key' => 'craft-probe', 'version' => '1.0.0', 'name' => 'x', 'description' => 'x', 'run' => 'x' ] ) ], 'file-key', 'theme.json' ],
	'a name with a tag'									=> [ [ 'theme.json' => json_encode( [ 'key' => 'craft-probe', 'version' => '1.0.0', 'name' => 'a <b>b</b>', 'description' => 'x' ] ) ], 'file-markup', 'theme.json' ],
	'a name in one language with a call'	=> [ [ 'theme.json' => json_encode( [ 'key' => 'craft-probe', 'version' => '1.0.0', 'name' => [ 'de_DE' => 'Gut', 'en_US' => 'a [[/project/company/name]]' ], 'description' => 'x' ] ) ], 'file-markup', 'theme.json' ],
	'a description with a closing bracket of a tag'	=> [ [ 'theme.json' => json_encode( [ 'key' => 'craft-probe', 'version' => '1.0.0', 'name' => 'x', 'description' => 'x>' ] ) ], 'file-markup', 'theme.json' ],
];

foreach( $faults as $label => [ $change, $code, $path ] ) {

	$problem = \Nino\Packages::check( $app, 'theme', array_merge( $good, $change ) );
	check( 'a theme with '. $label. ' is refused as a whole, by '. $code. ' and with the path '. $path, $problem !== null && $problem['code'] === $code && $problem['path'] === $path );
}

$withVariant = array_merge( $good, [ 'blocks/probe/block.json' => $variantJson, 'blocks/probe/variants/wide.tpl' => $variantTpl ] );
$variantApp = packagesSite();
$taken = \Nino\Packages::place( $variantApp, 'theme', 'craft-probe', $withVariant );
check( 'a theme whose block has a variant - named in block.json, its template in variants/ - is taken, and placed with the template where the block is', \Nino\Packages::check( $app, 'theme', $withVariant ) === null && $taken === true
	&& file_get_contents( ninoSandboxDir( $variantApp ). '/private/packages/themes/craft-probe/blocks/probe/variants/wide.tpl' ) === $variantTpl );
\Nino\Filesystem::removeDir( ninoSandboxDir( $variantApp ) );
$ignored = ninoWarnings();

// The values a part says its tokens have, and the free css of a theme
$withButton = static function( mixed $tokens ) use ( $good ): array {

	$json = json_decode( $good['parts/lever/part.json'], true );
	$json['tokens'] = $tokens;

	return [ 'parts/lever/part.json' => json_encode( $json ) ] + $good;
};
$page = json_decode( $good['parts/page/part.json'], true );
$withPage = static fn( mixed $tokens ): array => [ 'parts/page/part.json' => json_encode( [ 'contract' => $page['contract'], 'tokens' => $tokens ] ) ] + $good;

check( 'a theme without tokens beside the ones it has and without theme.css is as good as it was, and a part may say the values its tokens have, each of the kind of its token: of the group, and of the page',
	\Nino\Packages::check( $app, 'theme', $good ) === null && \Nino\Packages::check( $app, 'theme', $withButton( [ 'lever.radius' => '0', 'lever.space' => '120%', 'lever.size' => '1000%' ] ) ) === null
	&& \Nino\Packages::check( $app, 'theme', $withButton( [ 'lever.space' => '1.5rem', 'lever.size' => '1em' ] ) ) === null && \Nino\Packages::check( $app, 'theme', $withButton( [] ) ) === null && \Nino\Packages::check( $app, 'theme', $withButton( (object) [] ) ) === null
	&& \Nino\Packages::check( $app, 'theme', $withPage( [ 'radius' => '999px', 'text-3' => '110%', 'gutter' => '2rem', 'weight-title' => '600', 'leading' => '1.45', 'motion' => '200ms', 'size' => '93.75%' ] ) ) === null
	&& \Nino\Packages::check( $app, 'theme', $withPage( [] ) ) === null && \Nino\Packages::check( $app, 'theme', $withPage( (object) [] ) ) === null );

$badTokens = [];

foreach( [
	'a value that ends the rule'			=> [ 'lever.radius' => '1px; } body { display: none' ],
	'a value with a closing brace'		=> [ 'lever.radius' => '1px }' ],
	'a value with an opening brace'		=> [ 'lever.radius' => '{ 1px' ],
	'a value with a tag'							=> [ 'lever.radius' => '1px</style>' ],
	'a value with a closing angle'		=> [ 'lever.radius' => '1px>' ],
	'a value with a line break'				=> [ 'lever.radius' => "1px\n2px" ],
	'a value with a null byte'				=> [ 'lever.radius' => "1px\0" ],
	'a value that is empty'						=> [ 'lever.radius' => '' ],
	'a value that is a very long number'	=> [ 'lever.radius' => str_repeat( '1', \Nino\Components::NAME_LENGTH + 1 ) ],
	'a value that opens a comment'		=> [ 'lever.radius' => '1px/*' ],
	'a value that ends in a backslash'	=> [ 'lever.radius' => '1px\\' ],
	'a value with a quote'						=> [ 'lever.radius' => '"1px"' ],
	'a value with a quote of the other kind'	=> [ 'lever.radius' => "'1px'" ],
	'a url()'													=> [ 'lever.radius' => 'url(https://x/y)' ],
	'an @import'											=> [ 'lever.radius' => '@import' ],
	'a var()'													=> [ 'lever.radius' => 'var(--page-radius)' ],
	'a calc()'												=> [ 'lever.radius' => 'calc( 1px + 2px )' ],
	'an !important'										=> [ 'lever.radius' => '1px !important' ],
	'a word with a capital'						=> [ 'lever.radius' => 'Upper' ],
	'a share below 1%'								=> [ 'lever.radius' => '0%' ],
	'a share above 1000%'							=> [ 'lever.radius' => '1001%' ],
	'a value that is a number'				=> [ 'lever.radius' => 5 ],
	'a value that is a list'					=> [ 'lever.radius' => [ '1px' ] ],
	'a value that is null'						=> [ 'lever.radius' => null ],
	'a value that is true'						=> [ 'lever.radius' => true ],
	'a name with a semicolon'					=> [ 'lever.radius; color: red' => '1px' ],
	'a name that climbs'							=> [ '../lever.radius' => '1px' ],
	'a name with a control character'	=> [ "lever.radius\n" => '1px' ],
	'a name of digits'								=> [ '5' => '1px' ],
	'a name with no component'				=> [ 'radius' => '1px' ],
	'a name with a capital'						=> [ 'Lever.radius' => '1px' ],
	'a name with a part longer than a name'	=> [ 'lever.'. str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) => '1px' ],
	'a list in place of a map'				=> [ '1px', '2px' ],
] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withButton( $tokens ) )['code'] ?? '' ) !== 'part-token' )
		$badTokens[] = $label;

// The form is all the checker asks of a token. That the group has it and that its kind takes the value is for the one who writes the value to a stylesheet, which skips and
// names what it does not take: a feature that is updated does not make a theme that was good one that is refused
$looseTokens = [];

foreach( [
	'a token the group has not'				=> [ 'lever.nope' => '120%' ],
	'a token of another group'				=> [ 'crown-wrap.space' => '120%' ],
	'a token of no component'					=> [ 'nobody.space' => '120%' ],
	'a value of a kind that is another'	=> [ 'lever.radius' => '1s' ],
	'a length without a unit'					=> [ 'lever.radius' => '5' ],
	'a word'													=> [ 'lever.radius' => 'uppercase' ],
	'a thousand entries'							=> array_combine( array_map( static fn( int $at ): string => 'lever.k'. $at, range( 1, 1000 ) ), array_fill( 0, 1000, '1px' ) ),
] as $label => $tokens )
	if( \Nino\Packages::check( $app, 'theme', $withButton( $tokens ) ) !== null )
		$looseTokens[] = $label;

foreach( [ 'a number' => 3, 'a string' => 'lever.radius', 'null' => null ] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withButton( $tokens ) )['code'] ?? '' ) !== 'file-map' )
		$badTokens[] = $label;

check( 'a token that is no <component>.<name>, a value that is none of the forms of a value (a share, a length, a number, a time, a word), a list in place of a map are refused as part-token, and tokens that are no map as file-map'. ( $badTokens === [] ? '' : ' - taken: '. implode( ', ', $badTokens ) ), $badTokens === [] );
check( '...and a token the group has not, one of another group, a value of another kind or of no kind the group takes is no business of the check: the form is the rule'. ( $looseTokens === [] ? '' : ' - refused: '. implode( ', ', $looseTokens ) ), $looseTokens === [] );
check( '...a key that is none is no key of a part, and the sentence says which there are',
	( \Nino\Packages::check( $app, 'theme', [ 'parts/lever/part.json' => json_encode( json_decode( $good['parts/lever/part.json'], true ) + [ 'nope' => [] ] ) ] + $good )['code'] ?? '' ) === 'part-key'
	&& str_contains( \Nino\Packages::why( \Nino\Packages::check( $app, 'theme', [ 'parts/lever/part.json' => json_encode( json_decode( $good['parts/lever/part.json'], true ) + [ 'nope' => [] ] ) ] + $good ) ), 'there are contract, tokens, looks, standard, source' ) === true );

$badPage = [];

foreach( [
	'a token of a component'								=> [ 'lever.radius' => '1px' ],
	'a name with the prefix of the page'		=> [ '--page-radius' => '150%' ],
	'a name with a capital'									=> [ 'Radius' => '150%' ],
	'a name longer than a name'							=> [ str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) => '1px' ],
	'a calc()'															=> [ 'radius' => 'calc( 1px + 2px )' ],
	'a var()'																=> [ 'radius' => 'var(--page-size)' ],
	'a value that is a rule'								=> [ 'radius' => '1px; } body { display: none } ' ],
	'a number that is a JSON number'				=> [ 'leading' => 1.5 ],
] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withPage( $tokens ) )['code'] ?? '' ) !== 'page-token' || ( \Nino\Packages::check( $app, 'theme', $withPage( $tokens ) )['path'] ?? '' ) !== 'parts/page/part.json' )
		$badPage[] = $label;

// The form is all the checker asks of a token of the page, as of a token of a group: the one who writes the values to a stylesheet skips and names what the page does not have
// or does not take, and the theme stays a theme
$loosePage = [];

foreach( [
	'a token that is no token of the page'	=> [ 'nope' => '1' ],
	'a value of another kind'								=> [ 'radius' => '1s' ],
	'a number outside the range'						=> [ 'weight-title' => '1000' ],
	'a number off its step'									=> [ 'weight-title' => '650' ],
	'a time with no unit'										=> [ 'motion' => '2' ],
	'a good token beside an unknown one'		=> [ 'radius' => '150%', 'nope' => '1rem' ],
] as $label => $tokens )
	if( \Nino\Packages::check( $app, 'theme', $withPage( $tokens ) ) !== null )
		$loosePage[] = $label;

$pageJson = json_decode( $good['parts/page/part.json'], true );
$pageWith = static fn( array $more ): array => [ 'parts/page/part.json' => json_encode( $pageJson + $more ) ] + $good;

foreach( [ 'nope' => 'part-key', 'source' => 'page-keys' ] as $key => $code )
	if( ( \Nino\Packages::check( $app, 'theme', $pageWith( [ $key => [] ] ) )['code'] ?? '' ) !== $code )
		$badPage[] = 'the key '. $key;

if( ( \Nino\Packages::check( $app, 'theme', $withPage( 3 ) )['code'] ?? '' ) !== 'page-keys' )
	$badPage[] = 'tokens that are a number';

check( 'the part of the page is refused a name that is no slug of a token, a value that has no form of a value of some kind, and a key of its own besides contract, tokens, looks and standard'. ( $badPage === [] ? '' : ' - taken: '. implode( ', ', $badPage ) ), $badPage === [] );
check( '...a token that the page has not or a value that its token does not take is no business of the check: the folder is a theme'. ( $loosePage === [] ? '' : ' - refused: '. implode( ', ', $loosePage ) ), $loosePage === [] );
// The looks of the page: looks.page.<look> = { label, tokens, hidden, ground, source }, standard.page, and the css of a look in parts/page/looks/page.<look>.css
$narrowCss = ".page--look-narrow .band-wrap { padding: 0; }\n:root.page--look-narrow { --lever-gap: 1rem; }\n";
$pageLookWith = static function( array $looks, array $files = [], ?array $standard = null ) use ( $pageJson, $good ): array {

	$json = $pageJson + [ 'looks' => [ 'page' => $looks ] ];

	if( $standard !== null )
		$json['standard'] = $standard;

	$out = [ 'parts/page/part.json' => json_encode( $json ) ] + $good;

	foreach( $files as $look => $bytes )
		$out['parts/page/looks/page.'. $look. '.css'] = $bytes;

	return $out;
};
$fullLooks = [
	'narrow'	=> [ 'label' => [ 'de_DE' => 'Schmal', 'en_US' => 'Narrow' ], 'tokens' => [ 'width' => '70%', 'space-1' => '150%' ], 'directions' => [ 'clear', 'modern' ], 'ground' => 'dark', 'hidden' => false, 'source' => [ 'theme' => 'nino', 'name' => 'Nino', 'version' => '1.2.0' ] ],
	'quiet'		=> [ 'label' => 'Quiet', 'hidden' => true ],
	'bare'		=> [ 'label' => 'Bare', 'tokens' => [] ],
];
$fullPage = $pageLookWith( $fullLooks, [ 'narrow' => $narrowCss, 'quiet' => '' ], [ 'page' => 'narrow' ] );
$pageJsonWith = static fn( array $files, string $path, array $change ): array => [ $path => json_encode( $change + json_decode( $files[$path], true ) ) ] + $files;
$placeApp = packagesSite();
$pageProblem = static fn( array $files ): array => \Nino\Packages::check( $app, 'theme', $files ) ?? [];

check( 'the part of the page takes looks - each with a label, tokens, directions, hidden, a ground and a source - a standard that names one of them, and the css of a look in the file page.<look>.css; the folder is placed whole',
	\Nino\Packages::check( $app, 'theme', $fullPage ) === null && \Nino\Packages::check( $app, 'theme', $pageLookWith( [] ) ) === null
	&& \Nino\Packages::check( $app, 'theme', $pageLookWith( $fullLooks, [], [ 'page' => 'regular' ] ) ) === null && \Nino\Packages::check( $app, 'theme', $pageLookWith( $fullLooks, [], [] ) ) === null
	&& \Nino\Packages::place( $placeApp, 'theme', 'craft-probe', $fullPage ) === true
	&& file_get_contents( ninoSandboxDir( $placeApp ). '/private/packages/themes/craft-probe/parts/page/looks/page.narrow.css' ) === $narrowCss );
\Nino\Filesystem::removeDir( ninoSandboxDir( $placeApp ) );

$wrongLooks = [];

foreach( [
	'looks that are no map'									=> [ $pageLookWith( [] ), 'page-looks', [ 'looks' => 'narrow' ] ],
	'looks of a component'									=> [ $pageLookWith( [] ), 'page-looks', [ 'looks' => [ 'lever' => [ 'a' => [ 'label' => 'A' ] ] ] ] ],
	'looks of the page and of a component'	=> [ $pageLookWith( [] ), 'page-looks', [ 'looks' => [ 'page' => [], 'lever' => [] ] ] ],
	'a look list in place of a map'					=> [ $pageLookWith( [ [ 'label' => 'A' ] ] ), 'page-looks', null ],
	'a ninth look'													=> [ $pageLookWith( array_combine( array_map( static fn( int $at ): string => 'look-'. $at, range( 1, 9 ) ), array_fill( 0, 9, [ 'label' => 'L' ] ) ) ), 'page-looks', null ],
	'regular as a look'											=> [ $pageLookWith( [ 'regular' => [ 'label' => 'Regular' ] ] ), 'page-looks', null ],
	'a name with a capital'									=> [ $pageLookWith( [ 'Narrow' => [ 'label' => 'N' ] ] ), 'page-looks', null ],
	'a name longer than a name'							=> [ $pageLookWith( [ str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) => [ 'label' => 'N' ] ] ), 'page-looks', null ],
	'a look that is no map'									=> [ $pageLookWith( [ 'narrow' => 'Narrow' ] ), 'page-looks', null ],
	'a look with no label'									=> [ $pageLookWith( [ 'narrow' => [ 'tokens' => [] ] ] ), 'page-looks', null ],
	'a label that holds markup'							=> [ $pageLookWith( [ 'narrow' => [ 'label' => '<b>N</b>' ] ] ), 'page-looks', null ],
	'a key a look has not'									=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'css' => 'x' ] ] ), 'page-looks', null ],
	'hidden that is a word'									=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'hidden' => 'yes' ] ] ), 'page-looks', null ],
	'a ground that is none'									=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'ground' => 'none' ] ] ), 'page-looks', null ],
	'a ground that is no ground'						=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'ground' => 'night' ] ] ), 'page-looks', null ],
	'a direction that is no word of the list'	=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => [ 'bold' ] ] ] ), 'page-looks', null ],
	'an empty list of directions'						=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => [] ] ] ), 'page-looks', null ],
	'four directions'												=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => [ 'clear', 'soft', 'sharp', 'editorial' ] ] ] ), 'page-looks', null ],
	'a direction twice'											=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => [ 'soft', 'soft' ] ] ] ), 'page-looks', null ],
	'directions out of the order of the list'	=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => [ 'modern', 'clear' ] ] ] ), 'page-looks', null ],
	'directions that are a string'					=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'directions' => 'soft' ] ] ), 'page-looks', null ],
	'a source that is no source'						=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'source' => 'nino' ] ] ), 'page-looks', null ],
	'tokens of a look that are no map'			=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => 'width' ] ] ), 'page-looks', null ],
	'a token with the prefix of the page'		=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => [ '--page-width' => '70%' ] ] ] ), 'page-look-token', null ],
	'a token of a component'								=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => [ 'lever.radius' => '1px' ] ] ] ), 'page-look-token', null ],
	'a token with a value that is a call'		=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => [ 'width' => 'calc( 1px + 2px )' ] ] ] ), 'page-look-token', null ],
	'a token with a value that is a rule'		=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => [ 'width' => '1px; } body { display: none } ' ] ] ] ), 'page-look-token', null ],
	'a number that is a JSON number'				=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N', 'tokens' => [ 'leading' => 1.5 ] ] ] ), 'page-look-token', null ],
	'a standard that names no look'					=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [], [ 'page' => 'wide' ] ), 'page-standard', null ],
	'a standard of a component'							=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [], [ 'lever' => 'narrow' ] ), 'page-standard', null ],
	'a standard that is no word'						=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [], [ 'page' => 3 ] ), 'page-standard', null ],
	'a standard that is no map'							=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [], null ), 'page-standard', [ 'standard' => 'narrow' ] ],
	'the css of a look that has no look'		=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'wide' => ".page--look-wide .a { gap: 0; }" ] ), 'look-file', null ],
	'the css of a look of a component'			=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [] ) + [ 'parts/page/looks/lever.narrow.css' => ".page--look-narrow .a { gap: 0; }" ], 'look-file', null ],
	'a css that is the css of the part'			=> [ [ 'parts/page/part.css' => ".page--look-narrow .a { gap: 0; }" ] + $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ] ), 'page-css', null ],
	'a rule with no class of the look'			=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".a { gap: 0; }" ] ), 'page-look-css', null ],
	'a rule of the css that is :root'				=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ":root { --lever-gap: 1rem; }" ] ), 'page-look-css', null ],
	'a rule of another look'								=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".page--look-wide .a { gap: 0; }" ] ), 'page-look-css', null ],
	'a rule that sets --page-width'					=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ":root.page--look-narrow { --page-width: 50rem; }" ] ), 'page-look-css', null ],
	'a rule with a url()'										=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".page--look-narrow .a { background: url(x.png); }" ] ), 'page-look-css', null ],
	'an @import'														=> [ $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => "@import 'x.css';" ] ), 'page-look-css', null ],
] as $label => [ $files, $code, $more ] ) {

	if( $more !== null )
		$files = $pageJsonWith( $files, 'parts/page/part.json', $more );

	if( ( $pageProblem( $files )['code'] ?? '' ) !== $code )
		$wrongLooks[] = $label. ' ('. ( $pageProblem( $files )['code'] ?? 'taken' ). ')';
}

$ignored = ninoWarnings();
check( 'a look of the page that is no look - not a map of at most eight, regular, a name that is no slug, an entry with another key, a label with markup, a ground that is none, directions that are none of the list - is page-looks, a token with no form page-look-token, a standard with no look page-standard, the css of a look that is not declared look-file, the css of the part page-css'
	. ( $wrongLooks === [] ? '' : ' - taken wrongly: '. implode( ', ', $wrongLooks ) ), $wrongLooks === [] );

$cssAnswer = $pageProblem( $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".page--look-narrow .a { gap: 0; }\n.b { gap: 0; }" ] ) );
check( 'the css of a look is told with its path and its look, and the sentence says the rule',
	( $cssAnswer['path'] ?? '' ) === 'parts/page/looks/page.narrow.css' && ( $cssAnswer['params'][0] ?? '' ) === 'narrow' && str_contains( \Nino\Packages::why( $cssAnswer ), '.page--look-narrow' ) === true );

check( 'the css of a look keeps the rule of a theme.css as well: a look file that loads, and one that is no css, is refused with its path, and place() writes nothing of it',
	( $pageProblem( $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".page--look-narrow .a { color: red;" ] ) )['code'] ?? '' ) === 'page-look-css'
	&& \Nino\Packages::place( $app, 'theme', 'craft-probe', $pageLookWith( [ 'narrow' => [ 'label' => 'N' ] ], [ 'narrow' => ".a { gap: 0; }" ] ) ) !== true && is_dir( $private. '/packages/themes/craft-probe' ) === false );

check( '...a group the project does not have is held to the same form, <component>.<name> with a text, and its part may carry them',
	\Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => '120%' ] ] ) ] + $good ) === null
	&& ( \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'glow' => '120%' ] ] ) ] + $good )['code'] ?? '' ) === 'part-token'
	&& ( \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => 120 ] ] ) ] + $good )['code'] ?? '' ) === 'part-token' );

$strange = static fn( string $value ): ?array => \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => $value ] ] ) ] + $good );
$badStrange = [];

foreach( [ '1px; } body { display: none } </style><script>x</script>', '', "1px\n", 'url(https://x/y)', 'calc( 1px + 2px )', 'var(--page-radius)', 'Upper', '0%', '1001%', '1px/*', '1px\\' ] as $value )
	if( ( $strange( $value )['code'] ?? '' ) !== 'part-token' )
		$badStrange[] = $value;

foreach( [ '120%', '2rem', '0', '1.5', '200ms', '.15s', 'uppercase' ] as $value )
	if( $strange( $value ) !== null )
		$badStrange[] = $value;

check( '...and a value for it is one of the forms of a value - and nothing that could end a rule, open a comment or a tag, load a file or call'. ( $badStrange === [] ? '' : ' - wrong: '. implode( ' | ', $badStrange ) ), $badStrange === [] );

// A part of a group the project does not declare, whose part.json names no component, is held to the group as its one component: .<group>, .<group>-*, --<group>-*
$bare = static fn( string $group, string $contract, string $css ): ?array => \Nino\Packages::check( $app, 'theme', [ 'parts/'. $group. '/part.json' => json_encode( [ 'contract' => $contract ] ), 'parts/'. $group. '/part.css' => $css ] + $good );
$refused = static fn( string $css, string $group = 'strange' ): bool => ( $bare( $group, $group. '@^1.0', $css )['code'] ?? '' ) === 'css';
check( 'a part of a group the project does not have, with no component named, is taken with the class of the group, the classes that start with it and the tokens that start with it',
	$bare( 'strange', 'strange@^1.0', ".strange { gap: 0; }\n" ) === null
	&& $bare( 'strange', 'strange@^1.0', ".strange-x { gap: 0; }\n.strange--tone:not( .strange-x ) { gap: 1px; }\n" ) === null
	&& $bare( 'strange', 'strange@^1.0', ".strange { --strange-gap: 2px; gap: var(--strange-gap); }\n" ) === null );
check( '...and nothing else: not an element, the universal selector, a class of another component or of another group, a token of another name or of the page, and the rules of a part stay',
	$refused( "body { gap: 0; }\n" ) && $refused( "* { gap: 0; }\n" ) && $refused( "html body a { gap: 0; }\n" ) && $refused( ".section-wrap { display: none; }\n" ) && $refused( ".crown-wrap { gap: 0; }\n" )
	&& $refused( ".strange { --crown-gap: 2px; }\n" ) && $refused( ".strange { gap: var(--crown-gap); }\n" ) && $refused( ":root { --page-size: 1px; }\n" ) && $refused( ".strangely { gap: 0; }\n" )
	&& $refused( ".strange { color: red !important; }\n" ) && $refused( ".strange { background: url(x.png); }\n" ) && $refused( ".strange { gap: 0;\n" )
	&& ( $bare( 'strange', 'nope', ".strange { gap: 0; }\n" )['code'] ?? '' ) === 'part-contract' );
check( '...and a group whose name is a component of the register, or begins one or with one, does not stand for its own component: its part takes no class of that name',
	$refused( ".crown-wrap { gap: 0; }\n", 'crown-wrap' ) && $refused( ".crown-wrap-x { gap: 0; }\n", 'crown-wrap-x' ) && $refused( ".crown-wrap-inner { gap: 0; }\n", 'crown-wrap' ) );
check( '...and the part of a group the project has keeps being held to the classes of the components of the group',
	( $bare( 'lever', 'kit@^1.0', ".crown-wrap { gap: 0; }\n" )['code'] ?? '' ) === 'css' && $bare( 'lever', 'kit@^1.0', ".lever { gap: 0; }\n" ) === null && ( $bare( 'lever', 'kit@^1.0', ".lever { gap: var(--strange-gap); }\n" )['code'] ?? '' ) === 'css' );

$css = static fn( string $text ): array => [ 'theme.css' => $text ] + $good;
$fine = ":root { --lever-radius: 2px; }\n/* a comment may say url( and @import and !important */\n.lever { border-radius: var(--lever-radius); }\n.crown-wrap--sticky .crown-logo { opacity: .9; }\n@media (min-width: 768px) { .lever--size-l { padding: 1rem; } }\n";

check( 'a theme with a theme.css that keeps the rule of a part over the classes of every component is taken', \Nino\Packages::check( $app, 'theme', $css( $fine ) ) === null && \Nino\Packages::check( $app, 'theme', $css( '' ) ) === null );

$badCss = [];

foreach( [
	'url()'														=> ".lever { background: url(x.png); }",
	'an @import'											=> "@import 'x.css';\n.lever { color: red; }",
	'an !important'										=> ".lever { color: red !important; }",
	'expression()'										=> ".lever { width: expression(alert(1)); }",
	'the end of a style element'			=> ".lever { content: 'x'; }\n</style><script>alert(1)</script>",
	'the end of a style element in a comment'	=> "/* </style> */\n.lever { color: red; }",
	'the end of a style element in a string'	=> ".lever::after { content: '</style>'; }",
	'the beginning of a comment of markup'	=> "<!-- .lever { color: red; }",
	'an element selector'							=> "body { margin: 0; }",
	'a link selector'									=> "a { color: red; }",
	'the universal selector'					=> "* { box-sizing: border-box; }",
	'an id'														=> "#page { color: red; }",
	'an id with a class of a component'	=> ".lever#page { color: red; }",
	'an attribute selector on the page'	=> "[data-x] { color: red; }",
	'the classes of the page by an attribute'	=> "[class*=\"lever\"] { color: red; }",
	'@font-face'											=> "@font-face { font-family: X; src: local(Arial); }",
	'@namespace'											=> "@namespace svg url(http://x);",
	'@layer'													=> "@layer base { .lever { color: red; } }",
	'an escape that hides url('				=> ".lever { background: \\75 rl(x.png); }",
	'an escape in a selector'					=> ".bu\\74 ton { color: red; }",
	'a token that is none of a component\'s'	=> ":root { --page-size: 1px; }",
	'a token of the brand set'				=> ":root { --brand-color-1: red; }",
	'a comment that is not closed'		=> ".lever { color: red; } /* x",
	'braces that do not balance'			=> ".lever { color: red;",
	'behavior'												=> ".lever { behavior: url(x.htc); }",
	'-moz-binding'										=> ".lever { -moz-binding: x; }",
	'a way out of the rule by @media'	=> "@media print { body { margin: 0; } }",
] as $label => $text )
	if( ( \Nino\Packages::check( $app, 'theme', $css( $text ) )['code'] ?? '' ) !== 'theme-css' )
		$badCss[] = $label;

check( 'a theme.css that loads, imports, forces, runs, ends the style element it is put in, meets the page by an element, an id, a universal or an attribute selector, names a font, hides any of it in an escape or a comment, or does not close, is refused as theme-css'
	. ( $badCss === [] ? '' : ' - taken: '. implode( ', ', $badCss ) ), $badCss === [] );

// Whether a theme.css is valid does not depend on the site: a class is held to its form, and not to the components the site has on
$withGallery = $app;
$withGallery[\Nino\Components::REGISTRY]['gallery-grid'] = $app[\Nino\Components::REGISTRY]['lever'];
$gallery = ".gallery-grid { gap: 0; }\n.gallery-grid--cols-3 .gallery-item:hover { --gallery-gap: 1rem; opacity: var(--brand-color-1, 1); }\n.no-feature-has-this_class-2 { color: red; }";

check( 'the register of this site has no gallery and the one of the other has: the same theme.css is as good in both, and a class that no component has here is no cause to refuse it',
	isset( $app[\Nino\Components::REGISTRY]['gallery-grid'] ) === false && isset( $withGallery[\Nino\Components::REGISTRY]['gallery-grid'] ) === true
	&& \Nino\Packages::check( $app, 'theme', $css( $gallery ) ) === null && \Nino\Packages::check( $withGallery, 'theme', $css( $gallery ) ) === null
	&& \Nino\Components::themeProblems( $gallery ) === [] );

$wrong = [];

foreach( [
	'a class that is not written like the ones of the components'	=> '.Gallery-grid { gap: 0; }',
	'a capital behind a good class'			=> '.a.Gallery-grid { gap: 0; }',
	'a function nested five deep'				=> '.a:is(.b:is(.c:is(.d:is(.e:is(.f))))) { gap: 0; }',
	'a class that starts with a digit'		=> '.3-up { gap: 0; }',
	'a class that starts with a hyphen'	=> '.-up { gap: 0; }',
	'an element with a class'						=> 'a.lever { gap: 0; }',
	'an element behind a class'					=> '.lever a { gap: 0; }',
	'an id behind a class'							=> '.lever #x { gap: 0; }',
	'an attribute selector behind a class'	=> '.lever[disabled] { gap: 0; }',
	'an attribute selector of the class'	=> '.lever:where([class*="--x"]) { gap: 0; }',
	'the universal selector behind a class'	=> '.band-wrap * { display: none; }',
	'the universal selector behind ~'		=> '.band-wrap ~ * { display: none; }',
	'the universal selector behind +'		=> '.crown-wrap + * { display: none; }',
	'the universal selector behind >'		=> '.crown-wrap > * { display: none; }',
	'an element as the last part'				=> '.band-wrap ~ div { display: none; }',
	'an element as the last part behind +'	=> '.band-wrap .text + a { display: none; }',
	'an element in the middle'					=> '.band-wrap div .text { display: none; }',
	'the universal selector in a nesting'	=> '.band-wrap { & ~ * { display: none; } }',
	'an element in a nesting'						=> '.band-wrap { & + div { display: none; } }',
	'an element in a nesting without &'	=> '.band-wrap { > a { display: none; } }',
	'an element two levels down'				=> '.a { .b { & ~ p { color: red; } } }',
	'a part with only & at the top of the sheet'	=> '& .lever { color: red; }',
	':root with a descendant'						=> ':root .lever { color: red; }',
	'only a pseudo class'								=> ':hover { color: red; }',
	'only a pseudo element'							=> '::before { content: ""; }',
	'a part that is only :first-child'	=> '.lever > :first-child { color: red; }',
	'a class that is only in :not()'		=> ':not(.lever) { color: red; }',
	'a class that is only in :is()'			=> ':is(.a, .b) { color: red; }',
	'body in :is()'											=> '.a:is(.b, body) { color: red; }',
	'* in :where()'											=> ':where(*) .lever { color: red; }',
	'body in :not()'										=> '.lever:not(body) { color: red; }',
	'body in :has()'										=> '.lever:has(body) { color: red; }',
	'a combinator and * in :has()'			=> '.lever:has(> *) { color: red; }',
	'* behind ~ in :not()'							=> '.a:not(.b ~ *) { color: red; }',
	'* in :is() in :not()'							=> '.a:not(:is(.b, *)) { color: red; }',
	'an element in :nth-child( of )'		=> '.a:nth-child(2n+1 of div) { color: red; }',
	'a function that takes no selector here'	=> '.a::part(x) { color: red; }',
	'a function of no use'							=> '.a:host(.b) { color: red; }',
	'an empty :is()'										=> '.a:is() { color: red; }',
	'an empty member of a list'					=> '.a, { color: red; }',
	'a bad member of a list'						=> '.a, body { color: red; }',
	'a bad member behind a good one in a nesting'	=> '.a, .b { & ~ i, & ~ .c { color: red; } }',
	'a bad one in @media'								=> '@media print { .a ~ * { display: none; } }',
	'a bad one in @supports'						=> '@supports (display: grid) { .a ~ * { display: none; } }',
	'a bad one in @container'						=> '@container (min-width: 1px) { .a ~ * { display: none; } }',
] as $label => $text )
	if( \Nino\Components::themeProblems( $text ) === [] || ( \Nino\Packages::check( $app, 'theme', $css( $text ) )['code'] ?? '' ) !== 'theme-css' )
		$wrong[] = $label;

check( 'every compound of a selector of a theme.css has a class of its own outside of any function - the last one, the one behind ~, + or >, one under & and one in :is(), :where(), :not() or :has() - and meets nothing but classes: the rest is refused'
	. ( $wrong === [] ? '' : ' - taken: '. implode( ', ', $wrong ) ), $wrong === [] );

$wrong = [];

foreach( [
	'a descendant'											=> '.a .b { color: red; }',
	'the combinators'										=> '.a > .b + .c ~ .d .e { color: red; }',
	'no blank around the combinators'		=> '.a>.b+.c~.d { color: red; }',
	'pseudo classes and elements'				=> '.a:hover:not(.b):focus-visible::after, .a::before { color: red; }',
	'a list'														=> '.a, .b ~ .c { color: red; }',
	'a modifier'												=> '.band-col--bleed.band-col--link { color: red; }',
	':is() and :where() of classes'			=> '.a:is(.b, .c) .d:where(.e ~ .f) { color: red; }',
	':has() with a combinator in front'	=> '.a:has(> .b, + .c) { color: red; }',
	':not() with a combination'					=> '.a:not(.b .c) { color: red; }',
	'a nesting of the kinds'						=> '.a { & ~ .b { color: red; } & > .c { color: red; } > .d { color: red; } + .e { color: red; } .f { color: red; } &:hover { color: red; } }',
	'a nesting in a nesting'						=> '.a { .b { & ~ .c { color: red; } } }',
	'a nesting under a list'						=> '.a, .b { & ~ .c { color: red; } }',
	'a position'												=> '.a:nth-child(2n+1):nth-last-child(odd):nth-of-type(3) .b:nth-child(2 of .c, .d) { color: red; }',
	'a function nested four deep'				=> '.a:is(.b:is(.c:is(.d:is(.e)))) { gap: 0; }',
	'a language'												=> '.a:lang(de) .b:dir(rtl) { color: red; }',
	':root'															=> ':root { --gallery-gap: 1rem; }',
	'a rule in @media, @supports and @container'	=> '@media (min-width: 1px) { .a ~ .b { color: red; } } @supports (display: grid) { .a { display: grid; } } @container (min-width: 1px) { .a .b { color: red; } }',
	'keyframes'													=> '@keyframes spin { from { opacity: 0; } to { opacity: 1; } } .a { animation: spin 1s; }',
] as $label => $text )
	if( \Nino\Components::themeProblems( $text ) !== [] )
		$wrong[] = $label. ': '. implode( '; ', \Nino\Components::themeProblems( $text ) );

check( '...and a selector of classes with pseudo classes, pseudo elements and the combinators, in lists, in functions that take selectors and in nestings, is taken'. ( $wrong === [] ? '' : ' - refused: '. implode( ' | ', $wrong ) ), $wrong === [] );

// The css of a look of the page: the rule of a theme.css, and every selector starts with the class of the look - in the first compound, outside of any function - whatever it stands in
$wrong = [];

foreach( [
	':root and the class'								=> [ 'x', ':root.page--look-x { --lever-gap: 1rem; }' ],
	'the class and a descendant'				=> [ 'x', '.page--look-x .section { gap: 0; }' ],
	'the class with a combinator behind it'	=> [ 'x', '.page--look-x > .a + .b ~ .c .d { gap: 0; }' ],
	'the class behind another in the compound'	=> [ 'x', '.a.page--look-x .b { gap: 0; }' ],
	'every member of a list'						=> [ 'x', '.page--look-x .a, :root.page--look-x .b, .page--look-x { gap: 0; }' ],
	'a function in the first compound'	=> [ 'x', '.page--look-x:is(.a, .b) .c:where(.d) { gap: 0; }' ],
	'a pseudo class after the class'		=> [ 'x', '.page--look-x:has(.a) .b:hover::after { gap: 0; }' ],
	'@media'														=> [ 'x', '@media (min-width: 1px) { .page--look-x .a { gap: 0; } }' ],
	'@supports'													=> [ 'x', '@supports (display: grid) { .page--look-x .a { gap: 0; } }' ],
	'@container'												=> [ 'x', '@container (min-width: 1px) { .page--look-x .a { gap: 0; } }' ],
	'an at-rule in an at-rule'					=> [ 'x', '@media (min-width: 1px) { @supports (display: grid) { .page--look-x .a { gap: 0; } } }' ],
	'a nesting'													=> [ 'x', '.page--look-x { .a { gap: 0; } & .b { gap: 0; } > .c { gap: 0; } + .d { gap: 0; } &:hover { gap: 0; } }' ],
	'a nesting of a nesting'						=> [ 'x', '.page--look-x { .a { .b { & ~ .c { gap: 0; } } } }' ],
	'a nesting with an at-rule in it'		=> [ 'x', '.page--look-x { @media (min-width: 1px) { .a { gap: 0; } } }' ],
	'a nesting under a list'						=> [ 'x', '.page--look-x, :root.page--look-x { .a { gap: 0; } }' ],
	'@keyframes'												=> [ 'x', '@keyframes spin { from { opacity: 0; } to { opacity: 1; } } .page--look-x .a { animation: spin 1s; }' ],
	'a name of two words'								=> [ 'two-words', '.page--look-two-words .a { gap: 0; } :root.page--look-two-words { --lever-gap: 1px; }' ],
	'a token read, the page and a component'	=> [ 'x', '.page--look-x .a { width: var(--page-width); gap: var(--lever-gap); }' ],
	'a token of a component set'				=> [ 'x', '.page--look-x .a { --lever-gap: 1rem; }' ],
	'nothing'														=> [ 'x', '' ],
] as $label => [ $look, $text ] )
	if( \Nino\Components::pageLookProblems( $text, $look ) !== [] )
		$wrong[] = $label. ': '. implode( '; ', \Nino\Components::pageLookProblems( $text, $look ) );

check( 'the css of a look of the page, where every selector starts with the class of the look - in lists, behind :root, in @media, @supports and @container, in nestings - is taken'. ( $wrong === [] ? '' : ' - refused: '. implode( ' | ', $wrong ) ), $wrong === [] );

$wrong = [];

foreach( [
	'a class of the page that is not the look'	=> [ 'x', '.a { gap: 0; }' ],
	'the class in the second compound'	=> [ 'x', '.a .page--look-x { gap: 0; }' ],
	'the class behind a combinator'			=> [ 'x', '.a > .page--look-x .b { gap: 0; }' ],
	':root alone'												=> [ 'x', ':root { --lever-gap: 1rem; }' ],
	':root and a descendant'						=> [ 'x', ':root .a { gap: 0; }' ],
	'the class of another look'					=> [ 'x', '.page--look-y .a { gap: 0; }' ],
	'the class of a look that begins with the name of this'	=> [ 'x', '.page--look-x-y .a { gap: 0; }' ],
	'the class of a look that ends with the name of this'	=> [ 'y', '.page--look-x-y .a { gap: 0; }' ],
	'the class only in :is()'						=> [ 'x', ':is(.page--look-x) .a { gap: 0; }' ],
	'the class only in :where()'				=> [ 'x', ':where(.page--look-x) .a { gap: 0; }' ],
	'the class only in :not()'					=> [ 'x', '.a:not(.page--look-x) { gap: 0; }' ],
	'the class only in :has()'					=> [ 'x', '.a:has(.page--look-x) { gap: 0; }' ],
	'the class in a function of the first compound only'	=> [ 'x', '.a:is(.page--look-x, .b) .c { gap: 0; }' ],
	'a member of a list that has none'	=> [ 'x', '.page--look-x .a, .b { gap: 0; }' ],
	'the first member of a list that has none'	=> [ 'x', '.b, .page--look-x .a { gap: 0; }' ],
	'a rule behind a good one'					=> [ 'x', '.page--look-x .a { gap: 0; } .b { gap: 0; }' ],
	'a combinator in front of the class'	=> [ 'x', '> .page--look-x .a { gap: 0; }' ],
	'no class in @media'								=> [ 'x', '@media (min-width: 1px) { .a { gap: 0; } }' ],
	'no class in @supports'							=> [ 'x', '@supports (display: grid) { .a { gap: 0; } }' ],
	'no class in @container'						=> [ 'x', '@container (min-width: 1px) { .a { gap: 0; } }' ],
	'no class in an at-rule in an at-rule'	=> [ 'x', '@media (min-width: 1px) { @supports (display: grid) { .a { gap: 0; } } }' ],
	'a nesting with no class at the top'	=> [ 'x', '.a { .b { gap: 0; } }' ],
	'a nesting under a list with a member that has none'	=> [ 'x', '.page--look-x, .a { .b { gap: 0; } }' ],
	'a nesting under :root'							=> [ 'x', ':root { .a { gap: 0; } }' ],
	'every .a that the look does not have, by :not(&)'	=> [ 'x', '.page--look-x { :not(&).a { gap: 0; } }' ],
	'every .a, by :is(&) with a list'		=> [ 'x', '.page--look-x { .a:is(&, .b) { gap: 0; } }' ],
	'& in a function in a nesting of a nesting'	=> [ 'x', '.page--look-x { .a { .b:where(&) { gap: 0; } } }' ],
	'an element behind the class'				=> [ 'x', '.page--look-x body { gap: 0; }' ],
	'an element with the class'					=> [ 'x', 'body.page--look-x { gap: 0; }' ],
	'the universal selector'						=> [ 'x', '.page--look-x * { gap: 0; }' ],
	'an id'															=> [ 'x', '.page--look-x #a { gap: 0; }' ],
	'an attribute selector'							=> [ 'x', '.page--look-x[lang] { gap: 0; }' ],
	'the page set'											=> [ 'x', ':root.page--look-x { --page-width: 50rem; }' ],
	'the page set in a rule of a class'	=> [ 'x', '.page--look-x .a { --page-gutter: 0; }' ],
	'the brand set'											=> [ 'x', ':root.page--look-x { --brand-color-1: red; }' ],
	'a url()'														=> [ 'x', '.page--look-x .a { background: url(x.png); }' ],
	'a rule of a theme.css that no theme has'	=> [ 'x', '.page--look-x .a { gap: 0 !important; }' ],
	'an @font-face'											=> [ 'x', '@font-face { font-family: X; }' ],
	'an @import'												=> [ 'x', '@import "x.css";' ],
	'a name that is no look'						=> [ 'X Y', '.page--look-x .a { gap: 0; }' ],
	'a name that is empty'							=> [ '', '.page--look- .a { gap: 0; }' ],
] as $label => [ $look, $text ] )
	if( \Nino\Components::pageLookProblems( $text, $look ) === [] )
		$wrong[] = $label;

check( 'the css of a look of the page is refused where a selector has not the class of the look in its first compound outside of a function, whatever it stands in - :root alone, another look, a function that only holds it, a nesting that is relative to the look and leaves it by & in a function - and where it breaks the rule of a theme.css'
	. ( $wrong === [] ? '' : ' - taken: '. implode( ', ', $wrong ) ), $wrong === [] );

$found = \Nino\Components::pageLookFindings( ".page--look-x .a { gap: 0; }\n\n.a { gap: 0; }\n:root { gap: 0; }", 'x' );
$codes = array_column( $found, 'code' );
check( 'a selector with no class of the look is a finding of its own code with the look, the selector and its line, as every finding of a theme.css is; a look that is no slug is told by its name',
	$codes === [ 'page-look', 'page-look' ] && array_column( $found, 'line' ) === [ 3, 4 ] && ( $found[0]['params'] ?? [] ) === [ 'x', '.a' ] && isset( \Nino\Components::CSS_WHY['page-look'] ) === true
	&& array_column( \Nino\Components::pageLookFindings( '.a { }', 'X Y' ), 'code' ) === [ 'page-look-name' ] && array_column( \Nino\Components::pageLookFindings( '.a { }', str_repeat( 'x', 41 ) ), 'code' ) === [ 'page-look-name' ]
	&& array_column( \Nino\Components::pageLookFindings( '.page--look-x { :not(&).a { gap: 0; } }', 'x' ), 'code' ) === [ 'page-look-nest' ] );

// The rule of a look is its own: the check of a theme.css, which comes after it, keeps its rule (the class of the look is not asked there)
check( 'a theme.css is held to its rule as it was: a selector with no class of any look is taken there, and a look of the page leaves nothing in the state of the check',
	\Nino\Components::themeProblems( '.a { gap: 0; } :root { --lever-gap: 1px; }' ) === [] && \Nino\Components::pageLookProblems( '.a { gap: 0; }', 'x' ) !== [] && \Nino\Components::themeProblems( '.a { gap: 0; }' ) === [] );

$wrong = [];

foreach( [
	'--gallery-gap'											=> [ ':root { --gallery-gap: 1px; }', true ],
	'--a-b_c'														=> [ ':root { --a-b_c: 1px; }', true ],
	'a token without a hyphen behind its name'	=> [ ':root { --gallery: 1px; }', false ],
	'--page-space-1'										=> [ ':root { --page-space-1: 1px; }', false ],
	'--brand-color-1'										=> [ ':root { --brand-color-1: red; }', false ],
	'a token with a capital'						=> [ ':root { --Gallery-gap: 1px; }', false ],
	'reading --page-size'								=> [ '.a { width: var(--page-size); }', true ],
	'reading a token of no name'				=> [ '.a { width: var(--x); }', false ],
	'reading a token of a component'		=> [ '.a { width: var(--gallery-gap); }', true ],
] as $label => [ $text, $ok ] )
	if( ( \Nino\Components::themeProblems( $text ) === [] ) !== $ok )
		$wrong[] = $label;

check( 'a token is set by a theme.css where it is written as the token of a component, whichever components the site has - neither --brand-... nor --page-... - and read where it is that, or a --brand-... or a --page-...'. ( $wrong === [] ? '' : ' - taken wrongly: '. implode( ', ', $wrong ) ), $wrong === [] );

// What no stylesheet put into a page may do, in every spelling
$wrong = [];

foreach( [
	'@font-face in capitals'						=> "@FONT-FACE { font-family: X; }",
	'@Font-Face mixed'									=> "@Font-Face { font-family: X; }",
	'behavior in capitals'							=> ".a { BEHAVIOR: url(x.htc); }",
	'behavior mixed with a blank'				=> ".a { Behavior : x; }",
	'-moz-binding in capitals'					=> ".a { -MOZ-BINDING: x; }",
	'expression in capitals'						=> ".a { width: EXPRESSION(1); }",
	'@property'													=> "@property --gallery-gap { syntax: '<length>'; inherits: false; initial-value: 0px; }",
	'@property of the brand'						=> "@property --brand-color-1 { syntax: '*'; inherits: false; initial-value: red; }",
	'@PROPERTY in capitals'							=> "@PROPERTY --page-size { syntax: '*'; inherits: false; }",
	'image()'														=> ".a { background: image('x.png'); }",
	'element()'													=> ".a { background: element(#x); }",
	'-moz-element()'										=> ".a { background: -moz-element(#x); }",
	'cross-fade()'											=> ".a { background: cross-fade(var(--page-size), var(--page-size), 50%); }",
	'IMAGE() in capitals'								=> ".a { background: IMAGE('x.png'); }",
] as $label => $text )
	if( \Nino\Components::themeProblems( $text ) === [] )
		$wrong[] = $label;

check( 'a theme.css that uses @font-face, behavior, -moz-binding or expression() in any case of letters, an @property, or image(), element() and cross-fade() is refused'. ( $wrong === [] ? '' : ' - taken: '. implode( ', ', $wrong ) ), $wrong === [] );

check( '...what a comment says is no use of it: @font-face, behavior:, -moz-binding and expression( in a comment are taken, whatever the case',
	\Nino\Components::themeProblems( "/* @font-face { } behavior: x; -moz-binding: y; expression( 1 ) */\n.a { color: red; }\n/* a\n@FONT-FACE */" ) === []);

// What a theme.css has no use for besides: src, @page, attr() and control characters - in every spelling, in every place a rule can stand, below a comment, as an escape
$wrong = [];

foreach( [
	'src'																=> [ ".a { src: local(x); }", 'src-property' ],
	'SRC in capitals'										=> [ ".a { SRC : local(x); }", 'src-property' ],
	'src in @media'											=> [ "@media (min-width: 1px) { .a { src: x; } }", 'src-property' ],
	'src in @supports'									=> [ "@supports (display: grid) { .a { src: x; } }", 'src-property' ],
	'src in @container'									=> [ "@container (min-width: 1px) { .a { src: x; } }", 'src-property' ],
	'src in a nesting'									=> [ ".a { .b { src: x; } }", 'src-property' ],
	'src in a nesting with &'						=> [ ".a { & > .b { src: x; } }", 'src-property' ],
	'src in :is() rule'									=> [ ".a:is(.b, .c) { src: x; } ", 'src-property' ],
	'src in @keyframes'									=> [ "@keyframes k { from { src: x; } to { opacity: 1; } }", 'src-property' ],
	'src below a comment'								=> [ "/* src: a */\n.a { color: red; }\n/* b */ .b { src: x; }", 'src-property' ],
	'@page'															=> [ "@page { margin: 0; }", 'page' ],
	'@PAGE with a selector'							=> [ "@PAGE :first { margin: 0; }", 'page' ],
	'@page in @media'										=> [ "@media print { @page { margin: 0; } }", 'page' ],
	'attr()'														=> [ ".a::after { content: attr(data-x); }", 'attr' ],
	'ATTR() in capitals'								=> [ ".a::after { content: ATTR( data-x ); }", 'attr' ],
	'attr() in @media'									=> [ "@media (min-width: 1px) { .a::after { content: attr(title); } }", 'attr' ],
	'attr() as a fallback in var()'			=> [ ".a { width: var(--page-size, attr(data-w px)); }", 'attr' ],
	'a control character'								=> [ ".a { color: red; }\n.b { color: \x01red; }", 'control' ],
	'a form feed'												=> [ ".a { color: red; }\x0C", 'control' ],
	'DEL'																=> [ ".a { color: red; \x7F}", 'control' ],
] as $label => [ $text, $code ] )
	if( in_array( $code, array_column( \Nino\Components::themeFindings( $text ), 'code' ), true ) === false )
		$wrong[] = $label;

check( 'a theme.css that sets src, uses @page or attr(), or holds a control character, is refused in any case of letters and any place a rule can stand'. ( $wrong === [] ? '' : ' - taken: '. implode( ', ', $wrong ) ), $wrong === [] );

check( '...what a comment or a string says is no use of it, and tab, line breaks, @keyframes and the rest of a theme stay', \Nino\Components::themeProblems( "/* src: x; @page { } attr(x) */\n.a { color: red;\t}\r\n.a::after { content: \"src: attr(x) @page\"; animation: k 1s; }\n@keyframes k { from { opacity: 0; } to { opacity: 1; } }" ) === [] );

// The finding says its line, a code and what goes into the sentence; the sentences of themeProblems stay as they were, with the line where it is known
$found = \Nino\Components::themeFindings( ".a { color: red; }\n\n/* two\nlines */\n.b {\n  color: red;\n  src: x;\n}\n.a::after { content: attr(x); }" );
$byCode = array_column( $found, null, 'code' );
check( 'every finding of a theme.css carries its code, its params, a sentence and the line of the statement it stands on, whatever the comments before it', ( $byCode['src-property']['line'] ?? 0 ) === 7 && ( $byCode['attr']['line'] ?? 0 ) === 9
	&& array_keys( $found[0] ) === [ 'code', 'params', 'text', 'line' ] && isset( \Nino\Components::CSS_WHY[$found[0]['code']] ) === true );
$ids = \Nino\Components::themeFindings( "a { color: red; }\n\n#x .b { color: red; }" );
check( '...a selector that is wrong says its line and its shown name as a param, and the sentence of themeProblems has the line behind it', ( $ids[0]['line'] ?? 0 ) === 1 && count( $ids ) >= 1
	&& str_contains( implode( ' ', \Nino\Components::themeProblems( "a { color: red; }\n\n.b {\n  src: x;\n}" ) ), 'sets src' ) === true && str_contains( implode( ' ', \Nino\Components::themeProblems( "a { color: red; }\n\n.b {\n  src: x;\n}" ) ), '(line 4)' ) === true
	&& \Nino\Components::themeProblems( "</style>" ) === [ 'holds "</" (line 1), which would end or open markup where the css is put' ] );
// The line of every finding, wherever it stands: the place of the thing that is wrong, a lone CR as a break, an escape, a brace that does not close, a string that is not closed
$lines = static function( string $css ): array {
	$all = [];
	foreach( \Nino\Components::themeFindings( $css ) as $found )
		$all[] = $found['code']. '@'. var_export( $found['line'], true );
	return $all;
};
check( 'the line of a finding is the line of its place and not of the beginning of its statement: a url() in the fourth line of a value, an element in the third line of a selector, an attr() after a url in a value',
	$lines( ".a {\n  background:\n    red\n    url(x);\n}" ) === [ 'url@4' ] && in_array( 'selector-more@3', $lines( ".a,\n.b,\ndiv { color: red; }" ), true ) === true
	&& $lines( ".a {\n  content: 'x'\n    attr(t);\n}" ) === [ 'attr@3' ] );
check( '...a lone CR is a line break as CRLF and LF are, and a comment or a string keeps the breaks it holds', $lines( ".a { color: red; }\r.b { color: red; }\r\r@page { }" ) === [ 'page@4' ] && $lines( ".a { color: red; }\r\n/* x\r y */\r\n@page { }" ) === [ 'page@4' ]
	&& $lines( ".a { content: 'a\\\nb'; }\n@page { }" ) === [ 'page@3' ] );
check( '...an escape, a brace that does not close, a brace that is not opened and a string or comment that is not closed say the line they are found on', $lines( ".a { color: red; }\n\n.b { c: d\\e; }" ) === [ 'escape@3' ]
	&& $lines( ".a { color: red; }\n.b {\n  color: red;\n" ) === [ 'braces@3' ] && $lines( ".a { color: red; }\n}\n" ) === [ 'braces@2' ]
	&& $lines( ".a { color: red; }\n\n.b { content: 'open;\n}" ) === [ 'unreadable@3' ] && $lines( ".a { color: red; }\n/* open\n\n" ) === [ 'unreadable@2' ] );
check( '...the same thing wrong in several places is a finding for each, with its line - the theme panel is told the lines one by one - and a sentence of themeProblems for each line',
	$lines( ".a { src: x; }\n.b { src: y; }\n.c { color: red; }\n.d { src: z; }" ) === [ 'src-property@1', 'src-property@2', 'src-property@4' ]
	&& \Nino\Components::themeProblems( ".a { src: x; }\n.b { src: y; }" ) === [ 'sets src, which loads a file or a font from outside: a theme has no use for it (line 1)', 'sets src, which loads a file or a font from outside: a theme has no use for it (line 2)' ] );

// A big input with many findings is told right, and the lines are found in a table made once: the helper that finds them does not count from the top for each finding
$big = '';
for( $i = 1; $i <= 3000; $i++ )
	$big .= ( $i % 3 === 0 ? ".r$i { src: x; }\n" : ".r$i { color: red; }\n" );
$bigFound = \Nino\Components::themeFindings( $big );
check( 'a stylesheet with a thousand lines wrong is told up to the limit of findings, each with its right line, and the lines come from a table that is made once for the text',
	count( $bigFound ) === \Nino\Components::FINDINGS && $bigFound[0]['line'] === 3 && $bigFound[1]['line'] === 6 && $bigFound[\Nino\Components::FINDINGS - 1]['line'] === 3 * \Nino\Components::FINDINGS
	&& ( static function(): bool {
		$method = new \ReflectionMethod( \Nino\Components::class, '_tag' );
		$body = implode( '', array_slice( (array) file( (string) $method->getFileName() ), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
		return str_contains( $body, 'substr_count' ) === false && str_contains( $body, '_lineOf( $starts' ) === true;
	} )() );

// The at-rules are a list of what may stand
$wrong = [];
foreach( [ '@media (min-width: 1px) { .a { color: red; } }', '@supports (display: grid) { .a { display: grid; } }', '@container (min-width: 1px) { .a { color: red; } }', '@keyframes k { from { opacity: 0; } to { opacity: 1; } }', '@-webkit-keyframes k { from { opacity: 0; } }' ] as $text )
	if( \Nino\Components::themeProblems( $text ) !== [] || \Nino\Components::partProblems( $text, [ 'a' ] ) !== [] )
		$wrong[] = $text;
foreach( [ '@view-transition { navigation: auto; }', '@counter-style x { symbols: "a"; }', '@font-feature-values x { }', '@position-try --x { }', '@scope (.a) { .b { color: red; } }', '@starting-style { .a { opacity: 0; } }', '@layer x { .a { color: red; } }', '@import "x";', '@FONT-FACE { }', '@ { }', '@unknown-rule { }' ] as $text )
	if( \Nino\Components::themeProblems( $text ) === [] )
		$wrong[] = $text;
check( 'a theme.css has the conditions of a rule and the steps of an animation among its at-rules, and any other at-rule - @view-transition, which acts on the whole website, as much as one that is not yet thought of - is refused'. ( $wrong === [] ? '' : ' - taken wrong: '. implode( ' | ', $wrong ) ), $wrong === [] );
check( '...a part keeps the list of what it has none of - @font-face and @view-transition stand in it as they did - and the line of an at-rule is the line it stands on', \Nino\Components::partProblems( '@view-transition { navigation: auto; } @font-face { font-family: "O"; src: local("O"); }', [ 'a' ] ) === [] && \Nino\Components::partProblems( '@import "x";', [ 'a' ] ) === [ 'uses @import' ]
	&& $lines( ".a { color: red; }\n\n@view-transition { navigation: auto; }" ) === [ 'at@3' ] && $lines( ".a { color: red; }\n@media print {\n  @page { }\n}" ) === [ 'page@3' ] && $lines( "@import 'x';\n.a { color: red; }\n@layer y;" ) === [ 'at@1', 'at@3' ] );

check( 'a part.css is not held to what only a theme.css is: src and attr() stand in a part as they did', \Nino\Components::partProblems( '.probe::after { content: attr(data-x); }', [ 'probe' ] ) === [] && \Nino\Components::partProblems( '.probe { x: y; }', [ 'probe' ] ) === [] );

// part.css: the same list of what loads, and no @property; a part keeps its own rule over the classes of its group
$wrong = [];

foreach( [ '@property --probe-x { syntax: "*"; inherits: false; }', '.probe { background: image("x.png"); }', '.probe { background: element(#x); }', '.probe { background: cross-fade(red, blue, 50%); }', '.probe { background: -webkit-cross-fade(red, blue, 50%); }' ] as $text )
	if( \Nino\Components::partProblems( $text, [ 'probe' ] ) === [] )
		$wrong[] = $text;

check( 'a part.css refuses @property, image(), element() and cross-fade() as it does image-set() and src()'. ( $wrong === [] ? '' : ' - taken: '. implode( ', ', $wrong ) ), $wrong === []
	&& \Nino\Components::partProblems( '.probe-x :is(th, td) > :first-child { color: red; } .probe:not(:last-child)::after { content: ""; }', [ 'probe' ] ) === [] );

$long = \Nino\Packages::check( $app, 'theme', $css( str_repeat( ' ', \Nino\Packages::MAX_CSS + 1 ) ) );
$problem = \Nino\Packages::check( $app, 'theme', $css( ".lever { color: red; }\n.lever { color: red; }\n</style>" ) );
check( 'a theme.css above the limit of a part.css is too long, and what is wrong in one is said with the line it stands on',
	( $long['code'] ?? '' ) === 'long' && ( $long['path'] ?? '' ) === 'theme.css' && ( $problem['path'] ?? '' ) === 'theme.css' && str_contains( implode( ' ', $problem['params'] ?? [] ), 'line 3' ) === true && str_contains( \Nino\Packages::why( $problem ), 'theme.css' ) === true );
check( 'a theme.css may be as long as a part.css: 40 KB of rules are taken - the limit of a json is not its limit - and a rule found wrong below a comment of several lines says its line',
	\Nino\Packages::check( $app, 'theme', $css( str_repeat( ".lever { color: red; }\n", 1600 ) ) ) === null
	&& str_contains( implode( ' ', \Nino\Packages::check( $app, 'theme', $css( "/* one\ntwo\nthree */\n.lever { color: red; }\n@font-face { font-family: X; }" ) )['params'] ?? [] ), 'line 5' ) === true );
check( 'a text that is not utf-8 or holds a null byte is no theme.css', ( \Nino\Packages::check( $app, 'theme', $css( "a\0b" ) )['code'] ?? '' ) === 'text' && ( \Nino\Packages::check( $app, 'theme', $css( "\xff\xfe" ) )['code'] ?? '' ) === 'text' );
check( 'theme.css is a file of a theme and of nothing else: a theme has the one at its root and none in a folder',
	( \Nino\Packages::check( $app, 'theme', [ 'parts/lever/theme.css' => $fine ] + $good )['code'] ?? '' ) === 'not-allowed' && ( \Nino\Packages::check( $app, 'theme', [ 'blocks/probe/theme.css' => $fine ] + $good )['code'] ?? '' ) === 'not-allowed'
	&& ( \Nino\Packages::check( $app, 'theme', [ 'Theme.css' => $fine ] + $good )['code'] ?? '' ) !== null );
$placeApp = packagesSite();
$placed = \Nino\Packages::place( $placeApp, 'theme', 'craft-probe', $css( $fine ) );
check( 'place() puts the file with the others and a theme that has it is installed as the theme it is', $placed === true && file_get_contents( ninoSandboxDir( $placeApp ). '/private/packages/themes/craft-probe/theme.css' ) === $fine && \Nino\Packages::installed( $placeApp, 'theme' ) === [ 'craft-probe' => '1.0.0' ] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $placeApp ) );

// A frame may read the texts of the project, a block of the pages may not: the package follows the rule of \Nino\Blocks by itself
$frameJson = json_encode( [ 'name' => [ 'de_DE' => 'Fuss', 'en_US' => 'Foot' ], 'description' => [ 'de_DE' => 'Ein Fuss', 'en_US' => 'A foot' ], 'category' => 'footer', 'rank' => 20, 'images' => (object) [] ] );
$frameFiles = static fn( string $tpl, string $json ): array => [ 'block.json' => $json, 'block.tpl' => $tpl, 'text/de_DE.json' => '{}', 'text/en_US.json' => '{}' ];
$footerTpl = "[foot-wrap id=\"footer\"]\n\t[foot-col size=\"100\"]\n\t\t[foot-logo /logo]\n\t\t[prose /project/company/general/description format=\"inline\"]\n\t[/foot-col]\n[/foot-wrap]";
$withFrame = array_merge( $good, [ 'blocks/footer/block.json' => $frameJson, 'blocks/footer/block.tpl' => $footerTpl, 'blocks/footer/text/de_DE.json' => '{}', 'blocks/footer/text/en_US.json' => '{}' ] );
$inPage = array_merge( $good, [ 'blocks/footer/block.json' => json_encode( [ 'category' => 'content' ] + json_decode( $frameJson, true ) ), 'blocks/footer/block.tpl' => "[band-wrap id=\"footer\"]\n\t[band-row]\n\t\t[band-col]\n\t\t\t[prose /project/company/general/description]\n\t\t[/band-col]\n\t[/band-row]\n[/band-wrap]", 'blocks/footer/text/de_DE.json' => '{}', 'blocks/footer/text/en_US.json' => '{}' ] );
check( 'a theme with a frame that reads a text of the project and the logo is taken, the same source in a block of the pages is refused with the folder of the block',
	\Nino\Packages::check( $app, 'theme', $withFrame ) === null && ( \Nino\Packages::check( $app, 'theme', $inPage )['code'] ?? '' ) === 'block' && ( \Nino\Packages::check( $app, 'theme', $inPage )['path'] ?? '' ) === 'blocks/footer' );

// The feature of the test is off: a theme whose block has a band as its root needs it and is no refusal
$kitOff = ninoSandbox( 'packages-kit-off' );
$kitOff['./nino/filesystem/path'] = dirname( __DIR__ );
$GLOBALS['packagesSandboxes'][] = ninoSandboxDir( $kitOff );
$bandTheme = [ 'theme.json' => $good['theme.json'], 'blocks/footer/block.json' => json_encode( [ 'category' => 'content' ] + json_decode( $frameJson, true ) ), 'blocks/footer/block.tpl' => "[band-wrap id=\"footer\"][band-row][band-col][/band-col][/band-row][/band-wrap]", 'blocks/footer/text/de_DE.json' => '{}', 'blocks/footer/text/en_US.json' => '{}' ];
check( 'a theme with a block of a band is taken where the feature of the band is off, as it is where it is on',
	\Nino\Blocks::wraps( $kitOff ) === [] && \Nino\Packages::check( $kitOff, 'theme', $bandTheme ) === null && \Nino\Packages::check( $app, 'theme', $bandTheme ) === null );

$problem = \Nino\Packages::check( $app, 'feature', [ 'Alpha.php' => '<?php class Alpha {}', 'feature.php' => '<?php return [];' ] );
check( 'a feature is code, and the rules of the archive are all', $problem === null );

$problem = \Nino\Packages::check( $app, 'feature', [ 'a/../b.php' => '<?php' ] );
check( 'a feature has no path that climbs', $problem !== null && $problem['code'] === 'path' );

$refused = [];

foreach( $faults as $label => [ $change ] )
	$refused[] = \Nino\Packages::place( $app, 'theme', 'craft-probe', array_merge( $good, $change ) ) !== true;

$ignored = ninoWarnings();
check( 'place() refuses every one of them as check() does, and nothing lies on the disk - no folder of a package, no staging folder', array_unique( $refused ) === [ true ] && packagesTree( $private. '/packages' ) === [] && packagesTree( $private. '/data/.packages' ) === [] );

// A svg that has a shape and a script is taken and written as the drawing without the script: what cleanSvg() does not take is refused, the rest is rebuilt
$live = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="10" height="10" fill="#f00" onclick="alert(3)"/></svg>';
$withLive = array_merge( $good, [ 'blocks/probe/images/background.svg' => $live ] );
check( 'a svg with a shape, a script and an onload passes the check', \Nino\Packages::check( $app, 'theme', $withLive ) === null );
$written = \Nino\Packages::place( $app, 'theme', 'craft-probe', $withLive ) === true ? (string) file_get_contents( $private. '/packages/themes/craft-probe/blocks/probe/images/background.svg' ) : 'not placed';
check( 'the file that was written has the shape and neither the script nor the onload', str_contains( $written, '<rect' ) === true && str_contains( $written, 'script' ) === false && str_contains( $written, 'onload' ) === false && str_contains( $written, 'onclick' ) === false );
\Nino\Packages::remove( $app, 'theme', 'craft-probe' );
$ignored = ninoWarnings();

$many = $good;

for( $i = 0; $i < 41; $i++ )
	$many['parts/group-'. $i. '/part.json'] = json_encode( [ 'contract' => 'nowhere@^1.0' ] );

$problem = \Nino\Packages::check( $app, 'theme', $many );
check( 'a theme of more parts than the reader of themes takes is refused', $problem !== null && $problem['code'] === 'parts-many' );

$problem = \Nino\Packages::check( $app, 'feature', [ 'x' => 'a', 'x/y' => 'b' ] );
check( 'a name that is a file and a folder is refused, whatever the kind', $problem !== null && $problem['code'] === 'path' && $problem['path'] === 'x/y' );

$problem = \Nino\Packages::place( $app, 'theme', 'other-key', $good );
$ignored = ninoWarnings();
check( 'a theme that says it is another key than it is installed as is refused', $problem !== true && $problem['code'] === 'identity' && packagesTree( $private. '/packages' ) === [ 'themes' ] );

check( 'the folder of a kind is the folder of its key, and a key that is no name of a folder has none, nor has a kind that is none',
	\Nino\Packages::dir( $app, 'theme', 'craft' ) === $private. '/packages/themes/craft' && \Nino\Packages::dir( $app, 'blocks', 'x-y' ) === ''
	&& \Nino\Packages::dir( $app, 'theme', '../x' ) === '' && \Nino\Packages::dir( $app, 'theme', 'Craft' ) === '' && \Nino\Packages::dir( $app, 'feature', 'Alpha' ) === \Nino\Features::dir(). '/Alpha' && \Nino\Packages::dir( $app, 'run', 'x' ) === '' );

echo "\nPackages - the forms of a theme: the css of a look, a license and a source, a folder read as a theme\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$ignored = ninoWarnings();
$block = packagesBlock( $svg, $png );
$good = packagesTheme( '1.0.0', $block, $webp );
$words = static fn( string $de, string $en ): array => [ 'de_DE' => $de, 'en_US' => $en ];
$source = [ 'theme' => 'nino', 'name' => $words( 'Nino', 'Nino' ), 'version' => '1.2.0' ];
$withJson = static function( array $files, string $path, array $change ): array {

	$json = json_decode( $files[$path], true );

	return [ $path => json_encode( $change + $json ) ] + $files;
};

// Every form of a theme at once: the license and the source of the theme, of a part, of a look and of a block, a look with its css, a variant, a text, a picture, a preview
$full = $withJson( $good, 'theme.json', [ 'license' => 'Apache-2.0', 'source' => $source ] );
$full = $withJson( $full, 'parts/crown/part.json', [ 'source' => $source, 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => $words( 'Gestapelt', 'Stacked' ), 'source' => $source ], 'plain' => [ 'label' => 'Plain' ] ] ] ] );
$full['parts/crown/looks/crown-wrap.plain.css'] = ".crown-wrap--look-plain { gap: 1rem; }\n";
$full['theme.css'] = ".lever { opacity: .9; }\n";
$full['blocks/probe/block.json'] = json_encode( [ 'source' => $source, 'label' => $words( 'Ganz', 'Whole' ), 'variants' => [ 'wide' => [ 'label' => $words( 'Weit', 'Wide' ) ] ] ] + json_decode( $good['blocks/probe/block.json'], true ) );
$full['blocks/probe/variants/wide.tpl'] = str_replace( 'id="probe"', 'id="probe" height="100"', $block['block.tpl'] );

check( 'a theme with every form there is - theme.css, preview.webp, LICENSE.txt, README.md, the parts and the css of their looks, blocks with a variant, a text and a picture, a license and a source in theme.json, a part, a look and a block - is taken',
	\Nino\Packages::check( $app, 'theme', $full ) === null && \Nino\Packages::identity( 'theme', $full ) === [ 'key' => 'craft-probe', 'version' => '1.0.0' ] );

$roles = [];

foreach( array_keys( $full ) as $path )
	$roles[$path] = \Nino\Packages::shape( 'theme', $path );

ksort( $roles, SORT_STRING );

check( 'shape() says the role of each of them by its path alone, and the css of a look is a look',
	$roles === [ 'LICENSE.txt' => 'LICENSE.txt', 'README.md' => 'README.md', 'blocks/probe/block.json' => 'block-json', 'blocks/probe/block.tpl' => 'block-tpl', 'blocks/probe/images/1-photo.png' => 'block-image',
		'blocks/probe/images/background.svg' => 'block-image', 'blocks/probe/text/de_DE.json' => 'block-text', 'blocks/probe/text/en_US.json' => 'block-text', 'blocks/probe/variants/wide.tpl' => 'block-variant',
		'parts/crown/looks/crown-wrap.plain.css' => 'part-look', 'parts/crown/looks/crown-wrap.stacked.css' => 'part-look', 'parts/crown/part.css' => 'part-css', 'parts/crown/part.json' => 'part-json',
		'parts/lever/part.css' => 'part-css', 'parts/lever/part.json' => 'part-json', 'parts/page/part.json' => 'part-json', 'preview.webp' => 'preview.webp', 'theme.css' => 'theme-css', 'theme.json' => 'theme.json' ] );

$nowhere = [ 'notes.md', '.git/HEAD', '.gitignore', 'LICENSE', 'preview.png', 'theme.php', 'parts/crown/extra.css', 'parts/crown/looks/crown-wrap.css', 'parts/crown/looks/crown-wrap.stacked.scss',
	'parts/crown/looks/crown-wrap.a.b.css', 'parts/crown/looks/Crown-wrap.stacked.css', 'parts/crown/looks/-wrap.stacked.css', 'parts/crown/looks/sub/crown-wrap.stacked.css', 'parts/crown/looks/.stacked.css',
	'parts/looks/crown-wrap.stacked.css', 'looks/crown-wrap.stacked.css', 'blocks/probe/looks/crown-wrap.stacked.css', 'parts/'. str_repeat( 'a', 41 ). '/looks/a.b.css',
	'parts/crown/looks/'. str_repeat( 'a', 41 ). '.b.css', 'parts/crown/looks/a.'. str_repeat( 'b', 41 ). '.css', '', 'a/../b', 'blocks/probe/variants/wide.tpl.bak' ];
$answered = [];

foreach( $nowhere as $path )
	if( \Nino\Packages::shape( 'theme', $path ) !== null )
		$answered[] = $path;

check( 'a path that is none of the forms has no role - a file of a look with no component or no look, a third dot, a capital, a folder below looks/, a name longer than a name, another ending'. ( $answered === [] ? '' : ' - has one: '. implode( ', ', $answered ) ), $answered === [] );
check( 'a feature has a role for every path of plain segments and none for any other, and a kind that is none has none',
	\Nino\Packages::shape( 'feature', 'Cards/Cards.php' ) === 'file' && \Nino\Packages::shape( 'feature', '../x.php' ) === null && \Nino\Packages::shape( 'feature', '' ) === null && \Nino\Packages::shape( 'blocks', 'theme.json' ) === null );

// A look: the css belongs to a look that part.json declares, and keeps the rule of a part
$lookFaults = [
	'a look file of a look that part.json does not declare'		=> [ [ 'parts/crown/looks/crown-wrap.nope.css' => ".crown-wrap--look-nope { gap: 0; }\n" ], 'look-file', 'parts/crown/looks/crown-wrap.nope.css' ],
	'a look file of a component that part.json has no looks for'	=> [ [ 'parts/crown/looks/crown-hero.stacked.css' => ".crown-hero { gap: 0; }\n" ], 'look-file', 'parts/crown/looks/crown-hero.stacked.css' ],
	'a look file in a part that has none declared'					=> [ [ 'parts/lever/looks/lever.soft.css' => ".lever--look-soft { gap: 0; }\n" ], 'look-file', 'parts/lever/looks/lever.soft.css' ],
	'a look file without part.json of its group'						=> [ [ 'parts/cards/looks/card-wrap.soft.css' => ".card-wrap--look-soft { gap: 0; }\n" ], 'part-json', 'parts/cards' ],
	'a look file with an @import'												=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => "@import 'x.css';\n.crown-wrap { color: red; }" ], 'css', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file with a url()'													=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => '.crown-wrap { background: url(x.png); }' ], 'css', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file with a class of another component'			=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => '.lever { color: red; }' ], 'css', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file with a token of another group, read'		=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => '.crown-wrap { color: var(--lever-ink); }' ], 'css', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file with an !important'										=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => '.crown-wrap { color: red !important; }' ], 'css', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file with a null byte'											=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => ".crown-wrap { gap: 0; }\0" ], 'text', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'a look file longer than a part.css'								=> [ [ 'parts/crown/looks/crown-wrap.stacked.css' => str_repeat( ' ', \Nino\Packages::MAX_CSS + 1 ) ], 'long', 'parts/crown/looks/crown-wrap.stacked.css' ],
	'the old form of a look, a label alone'							=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => $words( 'Gestapelt', 'Stacked' ) ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with a key that is no key of a look'				=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'css' => 'x' ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with no label'															=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'source' => $source ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with a source that is none'									=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'source' => 'nino' ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look of a component that is hidden (only a look of the page is)'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'hidden' => true ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'nine looks of a component'													=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => array_combine( array_map( static fn( int $at ): string => 'look-'. $at, range( 1, 9 ) ), array_fill( 0, 9, [ 'label' => 'x' ] ) ) ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with a ground that is no option of the attribute'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'ground' => 'counter' ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with a ground that is no word'							=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'ground' => [ 'primary' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with the ground none'											=> [ [ 'parts/band/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'band-col' => [ 'soft' => [ 'label' => 'x', 'ground' => 'none' ] ] ] ] ) ], 'looks', 'parts/band/part.json' ],
	'a look of a component that has no attribute ground, with a ground'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-nav' => [ 'soft' => [ 'label' => 'x', 'ground' => 'primary' ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look of a group the project does not have, with a ground that is no word of the grounds'	=> [ [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'x', 'ground' => 'counter' ] ] ] ] ) ], 'looks', 'parts/strange/part.json' ],
	'a look of a group the project does not have, with the ground none'	=> [ [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'x', 'ground' => 'none' ] ] ] ] ) ], 'looks', 'parts/strange/part.json' ],
	'a look with a label that is marked'								=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => $words( 'Ge<b>stapelt', 'Stacked' ) ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with the token of another component of the group'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with the token of a component that merely starts with the component of the look'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap-inner.gap' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with the token of another group'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'lever.radius' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token name that has no dot'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'space' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token name of the wrong form'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.Space' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token value with a semicolon'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px; color: red' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token value with a brace'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px } a { x: y' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token value with a url()'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => 'url(x.png)' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a token value with a comment'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px /* x */' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with tokens that are a list'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with tokens that are a string'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => 'crown-wrap.space' ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with tokens that are null'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => null ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a good token next to a bad one'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px', 'crown-nav.gap' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'nine looks of a component, five of them tokens alone'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => array_combine( array_map( static fn( int $at ): string => 'look-'. $at, range( 1, 9 ) ), array_map( static fn( int $at ): array => $at > 4 ? [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px' ] ] : [ 'label' => 'x' ], range( 1, 9 ) ) ) ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look of a group the project does not have, with the token of another component'	=> [ [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'x', 'tokens' => [ 'strange-nav.gap' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/strange/part.json' ],
	'a look of a group the project does not have, with a token value that is no form of a value'	=> [ [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'x', 'tokens' => [ 'strange-wrap.gap' => '1px; x: y' ] ] ] ] ] ) ], 'look-token', 'parts/strange/part.json' ],
	'a look with a token whose name is longer than a name'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.'. str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'a look with a direction that is no word of the list'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [ 'bold' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with an empty list of directions'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with four directions'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [ 'clear', 'soft', 'sharp', 'editorial' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with a direction twice'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [ 'soft', 'soft' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with directions out of the order of the list'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [ 'modern', 'clear' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with directions that are a string'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => 'soft' ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'a look with directions that are a map'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'directions' => [ 'a' => 'soft' ] ] ] ] ] ) ], 'looks', 'parts/crown/part.json' ],
	'tokens at the look regular, which has no class'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'regular' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '1px' ] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
	'an empty map of tokens at the look regular'	=> [ [ 'parts/crown/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'regular' => [ 'label' => 'x', 'tokens' => [] ] ] ] ] ) ], 'look-token', 'parts/crown/part.json' ],
];
$lookWrong = [];

foreach( $lookFaults as $label => [ $change, $code, $path ] ) {

	$problem = \Nino\Packages::check( $app, 'theme', array_merge( $good, $change ) );

	if( $problem === null || $problem['code'] !== $code || $problem['path'] !== $path )
		$lookWrong[] = $label. ' ('. json_encode( $problem ). ')';
}

check( 'a look file of a look that is not declared, of a component the part has no looks for, without its part.json, or a look file that breaks the rule of a part, and a look that is no { label, ground, tokens, directions, source } are refused with the code and the file'
	. ( $lookWrong === [] ? '' : ' - wrong: '. implode( ' | ', $lookWrong ) ), $lookWrong === [] );

// The tokens of a look: values for tokens of its component, held to the form of a token of a part; a look of tokens alone needs no file
$tokenLook = static fn( array $entry, string $name = 'stacked' ): array => $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ $name => $entry + [ 'label' => 'x' ] ] ] ] );
$tokenOnly = $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x' ], 'flat' => [ 'label' => 'x', 'tokens' => [ 'crown-wrap.space' => '120%' ] ] ] ] ] );
$tokenWrong = [];

foreach( [
	'a look with tokens'											=> $tokenLook( [ 'tokens' => [ 'crown-wrap.space' => '1.25rem', 'crown-wrap.gap' => '200%', 'crown-wrap.nothing' => 'quiet' ] ] ),
	'a look with an empty map of tokens'			=> $tokenLook( [ 'tokens' => [] ] ),
	'a look with tokens and a ground'					=> $tokenLook( [ 'ground' => 'primary', 'tokens' => [ 'crown-wrap.space' => '0' ] ] ),
	'a look with tokens and no css file'			=> $tokenOnly,
	'a look with one direction'					=> $tokenLook( [ 'directions' => [ 'clear' ] ] ),
	'a look with three directions, ground and tokens'	=> $tokenLook( [ 'ground' => 'primary', 'tokens' => [ 'crown-wrap.space' => '0' ], 'directions' => [ 'soft', 'technical', 'modern' ] ] ),
] as $label => $files )
	if( \Nino\Packages::check( $app, 'theme', $files ) !== null )
		$tokenWrong[] = $label;

check( 'a look may carry tokens of its component - also an empty map, and a look of tokens alone has no file - and the check asks the form only: a token the group has not or a value of a kind it does not take is taken'
	. ( $tokenWrong === [] ? '' : ' - refused: '. implode( ', ', $tokenWrong ) ), $tokenWrong === [] && isset( $tokenOnly['parts/crown/looks/crown-wrap.flat.css'] ) === false );


// The additions of a part: mods.<component>.<word> = { tokens } - a word of \Nino\Components::MODS, token values of the component, no file, no ground
$modPart = static fn( array $mods, array $extra = [], string $part = 'crown' ): array => $withJson( $good + $extra, 'parts/'. $part. '/part.json', [ 'mods' => $mods ] );
$modTokens = [ 'tokens' => [ 'crown-wrap.space' => '1px' ] ];
$modGood = [
	'an addition with tokens'														=> $modPart( [ 'crown-wrap' => [ 'pill' => $modTokens ] ] ),
	'additions of two components, one of each axis'			=> $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens, 'dense' => [ 'tokens' => [ 'crown-wrap.gap' => '50%', 'crown-wrap.space' => '2px' ] ] ], 'crown-nav' => [ 'small' => [ 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ] ] ),
	'an addition that is a look of another component'		=> $modPart( [ 'crown-nav' => [ 'stacked' => [ 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ] ] ),
	'additions of a group the project does not have'		=> [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'mods' => [ 'strange-wrap' => [ 'caps' => [ 'tokens' => [ 'strange-wrap.gap' => '1px' ] ] ] ] ] ) ] + $good,
	'a part whose css names a class of an addition'			=> [ 'parts/crown/part.css' => $good['parts/crown/part.css']. ".crown-wrap--mod-caps { gap: 0; }\n.crown-wrap--look-stacked.crown-wrap--mod-pill .crown-wrap-inner { gap: 0; }\n" ] + $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens ] ] ),
];
$modWrong = [];

foreach( $modGood as $label => $files )
	if( \Nino\Packages::check( $app, 'theme', $files ) !== null )
		$modWrong[] = $label;

check( 'a part.json may carry mods: additions of its components, a word of the axes with tokens of the component, also in a group the project does not have, and the css of the part may name their classes'
	. ( $modWrong === [] ? '' : ' - refused: '. implode( ', ', $modWrong ) ), $modWrong === [] );

$modPlaced = packagesSite();
$modTaken = \Nino\Packages::place( $modPlaced, 'theme', 'craft-probe', $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'crown-wrap.space' => '120%' ] ] ] ] ) );
check( 'a theme with additions is placed with the mods in the part.json of its part, and no file for an addition is written',
	$modTaken === true && ( json_decode( (string) file_get_contents( ninoSandboxDir( $modPlaced ). '/private/packages/themes/craft-probe/parts/crown/part.json' ), true )['mods']['crown-wrap']['caps']['tokens'] ?? [] ) === [ 'crown-wrap.space' => '120%' ]
	&& glob( ninoSandboxDir( $modPlaced ). '/private/packages/themes/craft-probe/parts/crown/looks/*.caps.css' ) === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $modPlaced ) );
$ignored = ninoWarnings();

$lookCaps = [ 'looks' => [ 'crown-wrap' => [ 'caps' => [ 'label' => 'C', 'tokens' => [ 'crown-wrap.space' => '2px' ] ] ] ] ];
$modRefused = [
	'mods that are a list'														=> [ $modPart( [ 'caps' ] ), 'mod' ],
	'a component that the group has not'							=> [ $modPart( [ 'lever' => [ 'caps' => [ 'tokens' => [ 'lever.size' => '1px' ] ] ] ] ), 'mod' ],
	'a component with a list of additions'						=> [ $modPart( [ 'crown-wrap' => [ $modTokens ] ] ), 'mod' ],
	'a word that is no word of the axes'							=> [ $modPart( [ 'crown-wrap' => [ 'sideways' => $modTokens ] ] ), 'mod' ],
	'a word of the axes written in capitals'					=> [ $modPart( [ 'crown-wrap' => [ 'Caps' => $modTokens ] ] ), 'mod' ],
	'an addition that is no map'											=> [ $modPart( [ 'crown-wrap' => [ 'caps' => 'x' ] ] ), 'mod' ],
	'an addition with a ground'												=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'ground' => 'primary' ] ] ] ), 'mod' ],
	'an addition with a standard'											=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'standard' => true ] ] ] ), 'mod' ],
	'an addition with directions'											=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'directions' => [ 'clear' ] ] ] ] ), 'mod' ],
	'an addition with a css'													=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'css' => 'x' ] ] ] ), 'mod' ],
	'a label that is a text'													=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'label' => 'Caps' ] ] ] ), 'mod' ],
	'a label that is a locale map'										=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'label' => $words( 'Versalien', 'Caps' ) ] ] ] ), 'mod' ],
	'a label that is empty'														=> [ $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens + [ 'label' => '' ] ] ] ), 'mod' ],
	'a label and no tokens'														=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'label' => 'Caps' ] ] ] ), 'mod' ],
	'an addition with no tokens'											=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [] ] ] ), 'mod-tokens' ],
	'an addition with an empty map of tokens'					=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [] ] ] ] ), 'mod-tokens' ],
	'an addition with tokens that are null'						=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => null ] ] ] ), 'mod-tokens' ],
	'an addition with tokens that are a string'				=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => 'crown-wrap.space' ] ] ] ), 'mod-tokens' ],
	'an addition with a token of another component'		=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ] ] ), 'mod-tokens' ],
	'an addition with a token of another group'				=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'lever.size' => '1px' ] ] ] ] ), 'mod-tokens' ],
	'an addition with a value that is a rule'					=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'crown-wrap.space' => '1px; color: red' ] ] ] ] ), 'mod-tokens' ],
	'an addition with a value that is a url()'				=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'crown-wrap.space' => 'url(x.png)' ] ] ] ] ), 'mod-tokens' ],
	'an addition with a good token next to a bad one'	=> [ $modPart( [ 'crown-wrap' => [ 'caps' => [ 'tokens' => [ 'crown-wrap.space' => '1px', 'crown-nav.gap' => '1px' ] ] ] ] ), 'mod-tokens' ],
	'a word that is a look of the component, with tokens only'	=> [ $withJson( $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens ] ] ), 'parts/crown/part.json', $lookCaps ), 'mod-look' ],
	'a word that is a look of the component, with a css file'		=> [ [ 'parts/crown/looks/crown-wrap.caps.css' => ".crown-wrap--look-caps { gap: 0; }\n" ] + $withJson( $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens ] ] ), 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'caps' => [ 'label' => 'C' ] ] ] ] ), 'mod-look' ],
	'a css file of a look for a word that is an addition'			=> [ [ 'parts/crown/looks/crown-wrap.caps.css' => ".crown-wrap--look-caps { gap: 0; }\n" ] + $modPart( [ 'crown-wrap' => [ 'caps' => $modTokens ] ] ), 'mod-look' ],
	'additions of a group the project does not have that name a component of the register'	=> [ [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'mods' => [ 'crown-wrap' => [ 'caps' => $modTokens ] ] ] ) ] + $good, 'part-claims' ],
];
$modWrong = [];

foreach( $modRefused as $label => [ $files, $code ] ) {

	$problem = \Nino\Packages::check( $app, 'theme', $files );
	$ignored = ninoWarnings();

	if( $problem === null || $problem['code'] !== $code || $problem['path'] !== 'parts/'. ( $code === 'part-claims' ? 'strange' : 'crown' ). '/part.json' )
		$modWrong[] = $label. ' ('. json_encode( $problem ). ')';
}

check( 'additions that break the rule are refused with one code each and the path of the part.json: mod for a component of another group, a word that is none of the axes and an entry that is no { tokens }, a label among them, mod-tokens for tokens that are missing, empty or not of the component, mod-look for a word that is a look of the component, part-claims for a group that is not the project\'s and names a component the register holds'
	. ( $modWrong === [] ? '' : ' - wrong: '. implode( ' | ', $modWrong ) ), $modWrong === [] );

$modSaid = \Nino\Packages::check( $app, 'theme', $modRefused['an addition with no tokens'][0] );
$modLookSaid = \Nino\Packages::check( $app, 'theme', $modRefused['a word that is a look of the component, with tokens only'][0] );
check( 'the sentences of mod-tokens and mod-look name the component and the word',
	( $modSaid['params'] ?? [] ) === [ 'crown-wrap', 'caps' ] && str_contains( \Nino\Packages::why( $modSaid ), '"caps" of "crown-wrap"' ) === true
	&& ( $modLookSaid['params'] ?? [] ) === [ 'crown-wrap', 'caps' ] && str_contains( \Nino\Packages::why( $modLookSaid ), '"caps" of "crown-wrap"' ) === true );

// A mods that is no map is file-map, as tokens, looks and standard are; an entry of a component that is no map is mod, and nothing throws
$scalarWrong = [];

foreach( [ 'a string' => 'x', 'a number' => 5, 'true' => true ] as $label => $scalar )
	if( ( \Nino\Packages::check( $app, 'theme', $withJson( $good, 'parts/crown/part.json', [ 'mods' => $scalar ] ) )['code'] ?? '' ) !== 'file-map' )
		$scalarWrong[] = $label;

foreach( [ 'a string' => 'caps', 'null' => null, 'a number' => 5 ] as $label => $entry ) {

	try {
		$problem = \Nino\Packages::check( $app, 'theme', $modPart( [ 'crown-wrap' => $entry ] ) );
	}
	catch( \TypeError ) {
		$problem = [ 'code' => 'thrown' ];
	}

	if( ( $problem['code'] ?? '' ) !== 'mod' || ( $problem['path'] ?? '' ) !== 'parts/crown/part.json' )
		$scalarWrong[] = 'a component with '. $label;
}

check( 'mods that is a string, a number or true is refused as file-map, and a component whose additions are a string, null or a number as mod'
	. ( $scalarWrong === [] ? '' : ' - wrong: '. implode( ', ', $scalarWrong ) ), $scalarWrong === [] );

$modShape = \Nino\Packages::check( $app, 'theme', $modPart( [ 'crown-wrap' => [ 'sideways' => $modTokens ] ] ) );
check( 'the sentence of mod names the component and the words of the axes',
	( $modShape['code'] ?? '' ) === 'mod' && ( $modShape['params'][0] ?? '' ) === 'crown-wrap' && str_contains( (string) ( $modShape['params'][1] ?? '' ), 'caps' ) === true
	&& str_contains( \Nino\Packages::why( $modShape ), 'mods of "crown-wrap": ' ) === true && str_contains( \Nino\Packages::why( $modShape ), 'caps, italic' ) === true );

// A look of the schema of a component is a look of it: part.json does not show it, the register does, for a group the project has
$modSchema = $app;
$modSchema[\Nino\Components::REGISTRY]['band-col']['looks'][] = 'pill';
$modSchemaFiles = [ 'parts/band/part.json' => json_encode( [ 'contract' => 'kit@^1.0', 'mods' => [ 'band-col' => [ 'pill' => [ 'tokens' => [ 'band-col.gap' => '1px' ] ] ] ] ] ) ] + $good;
check( 'a word that is a look of the schema of a component of the project is refused as mod-look, and the same part is taken where the component has no such look',
	( \Nino\Packages::check( $modSchema, 'theme', $modSchemaFiles )['code'] ?? '' ) === 'mod-look' && \Nino\Packages::check( $app, 'theme', $modSchemaFiles ) === null );

// A css that names an addition belongs to the group like any class of it
check( 'the css of a part may name .<component>--mod-<word>, alone or with the class of a look, and the class of an addition of a component of another group is refused as css',
	( \Nino\Packages::check( $app, 'theme', [ 'parts/crown/part.css' => ".lever--mod-caps { gap: 0; }\n" ] + $good )['code'] ?? '' ) === 'css'
	&& \Nino\Packages::check( $app, 'theme', [ 'parts/crown/part.css' => ".crown-wrap--mod-caps { gap: 0; }\n.crown-wrap--look-stacked.crown-wrap--mod-pill { gap: 0; }\n" ] + $good ) === null );

// The part of the page has no additions
$pageMod = $withJson( $good, 'parts/page/part.json', [ 'mods' => [ 'page' => [ 'caps' => [ 'tokens' => [ 'width' => '70%' ] ] ] ] ] );
check( 'the part of the page takes no mods: page-keys with the path of its part.json',
	( \Nino\Packages::check( $app, 'theme', $pageMod )['code'] ?? '' ) === 'page-keys' && ( \Nino\Packages::check( $app, 'theme', $pageMod )['path'] ?? '' ) === 'parts/page/part.json' );

check( 'the sentence of part-key lists mods last, in the order of PART_KEYS',
	str_contains( \Nino\Packages::why( \Nino\Packages::check( $app, 'theme', $withJson( $good, 'parts/lever/part.json', [ 'nope' => [] ] ) ) ?? [] ), 'there are contract, tokens, looks, standard, source, mods' ) === true );

// The directions of a look are one to three words of \Nino\Components::DIRECTIONS in their order; a theme that carries them is placed whole, a look without them is as good
$directionsApp = packagesSite();
$directionsPlaced = [];

foreach( [ 'one' => [ 'clear' ], 'three' => [ 'soft', 'technical', 'modern' ] ] as $label => $directionWords ) {

	$withDirections = $tokenLook( [ 'directions' => $directionWords ] );
	$checked = \Nino\Packages::check( $directionsApp, 'theme', $withDirections );
	$placedOk = \Nino\Packages::place( $directionsApp, 'theme', 'craft-probe', $withDirections );
	$written = json_decode( (string) @file_get_contents( ninoSandboxDir( $directionsApp ). '/private/packages/themes/craft-probe/parts/crown/part.json' ), true );

	if( $checked !== null || $placedOk !== true || ( $written['looks']['crown-wrap']['stacked']['directions'] ?? null ) !== $directionWords )
		$directionsPlaced[] = $label;

	\Nino\Filesystem::removeDir( ninoSandboxDir( $directionsApp ). '/private/packages/themes/craft-probe' );
}

check( 'a look with one direction and a look with three are good, check() has no fault and place() writes the part.json with the directions as they are'
	. ( $directionsPlaced === [] ? '' : ' - wrong: '. implode( ', ', $directionsPlaced ) ), $directionsPlaced === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $directionsApp ) );

// Every word of the list and the order of the list, from a literal list of the words: each word alone is good, each neighbouring pair is good in the order of the list and refused reversed
$directionList = [ 'clear', 'soft', 'sharp', 'editorial', 'fine', 'poster', 'playful', 'technical', 'classic', 'modern' ];
$directionWrong = [];

foreach( $directionList as $at => $word ) {

	if( \Nino\Packages::check( $app, 'theme', $tokenLook( [ 'directions' => [ $word ] ] ) ) !== null )
		$directionWrong[] = 'refused: '. $word;

	if( isset( $directionList[$at + 1] ) === false )
		continue;

	$pair = [ $word, $directionList[$at + 1] ];

	if( \Nino\Packages::check( $app, 'theme', $tokenLook( [ 'directions' => $pair ] ) ) !== null )
		$directionWrong[] = 'refused: '. implode( ' ', $pair );

	if( ( \Nino\Packages::check( $app, 'theme', $tokenLook( [ 'directions' => array_reverse( $pair ) ] ) )['code'] ?? '' ) !== 'looks' )
		$directionWrong[] = 'taken reversed: '. implode( ' ', $pair );
}

$ignored = ninoWarnings();
check( 'each of the ten directions is good alone, each neighbouring pair of the list is good in its order and refused as looks reversed'
	. ( $directionWrong === [] ? '' : ' - wrong: '. implode( ' | ', $directionWrong ) ), $directionWrong === [] && count( $directionList ) === 10 && \Nino\Components::DIRECTIONS === $directionList );

$ignored = ninoWarnings();
$tokenSaid = \Nino\Packages::check( $app, 'theme', $tokenLook( [ 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ) );
check( 'a look with a bad token is refused as look-token with the component and the look in its sentence, a bad key of the look stays looks',
	( $tokenSaid['code'] ?? '' ) === 'look-token' && ( $tokenSaid['params'] ?? [] ) === [ 'crown-wrap', 'stacked' ] && str_contains( \Nino\Packages::why( $tokenSaid ), '"stacked" of "crown-wrap"' ) === true
	&& ( \Nino\Packages::check( $app, 'theme', $tokenLook( [ 'css' => 'x', 'tokens' => [ 'crown-nav.gap' => '1px' ] ] ) )['code'] ?? '' ) === 'looks' );

// The ground of a look: a word of the attribute ground of its component but none, or, for a group the project does not have, a word of the grounds but none
$grounded = $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => $words( 'Gestapelt', 'Stacked' ), 'ground' => 'primary' ] ] ] ] );
$grounded['parts/band/part.json'] = json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'band-col' => [ 'soft' => [ 'label' => 'Soft', 'ground' => 'alt' ] ] ] ] );
$grounded['parts/strange/part.json'] = json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'Soft', 'ground' => 'dark' ] ] ] ] );
check( 'a look may name the ground it stands on: a word that is an option of the attribute ground of its component, and, in a group the project does not have, a word of the grounds - none apart',
	\Nino\Packages::check( $app, 'theme', $grounded ) === null );
$narrow = $app;
$narrow[\Nino\Components::REGISTRY]['crown-wrap']['attributes']['ground']['options'] = [ 'base', 'alt' ];
check( 'a ground that is a word of the grounds but no option of the attribute of the component is refused, and the same part is taken where the component has it',
	( \Nino\Packages::check( $narrow, 'theme', $grounded )['code'] ?? '' ) === 'looks' && \Nino\Packages::check( $app, 'theme', $grounded ) === null );

// The part of the page has no looks: a file of one is refused, whatever it holds and whether or not part.json says a look
$pageLook = [ 'parts/page/looks/crown-wrap.stacked.css' => ".crown-wrap--look-stacked { gap: 0; }\n" ] + $good;
$pageLookDeclared = $withJson( $pageLook, 'parts/page/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'S' ] ] ] ] );
$pageLooks = [ 'a look file in the part of the page' => $pageLook, 'a look file and a part.json of the page that names the look' => $pageLookDeclared,
	'a look file of the page with nothing in it' => [ 'parts/page/looks/crown-wrap.stacked.css' => '' ] + $good ];
$pageWrong = [];

foreach( $pageLooks as $label => $files ) {

	$problem = \Nino\Packages::check( $app, 'theme', $files );
	$ignored = ninoWarnings();

	if( $problem === null || ( $problem['code'] !== 'look-file' && $problem['code'] !== 'page-keys' ) || ( $problem['code'] === 'look-file' && $problem['path'] !== 'parts/page/looks/crown-wrap.stacked.css' )
		|| \Nino\Packages::place( $app, 'theme', 'craft-probe', $files ) === true )
		$pageWrong[] = $label. ' ('. json_encode( $problem ). ')';
}

$ignored = ninoWarnings();
check( 'the part of the page has no looks: a look file below parts/page/looks/ is refused as look-file with its path, with or without a look named in part.json, and place() writes nothing'. ( $pageWrong === [] ? '' : ' - wrong: '. implode( ' | ', $pageWrong ) ),
	$pageWrong === [] && ( \Nino\Packages::check( $app, 'theme', $pageLook )['code'] ?? '' ) === 'look-file' && is_dir( $private. '/packages/themes/craft-probe' ) === false );

// A look file may be as long as a part.css and not longer
$fits = ".crown-wrap--look-stacked { gap: 0; }\n";
$sized = static fn( int $size ): array => [ 'parts/crown/looks/crown-wrap.stacked.css' => $fits. str_repeat( ' ', $size - strlen( $fits ) ) ] + $good;
check( 'the css of a look may be 64 KB, as a part.css may, and a byte more is refused as long', \Nino\Packages::MAX_CSS === 65536 && \Nino\Packages::check( $app, 'theme', $sized( 65536 ) ) === null
	&& ( \Nino\Packages::check( $app, 'theme', $sized( 65537 ) )['code'] ?? '' ) === 'long' );

$declaredOnly = $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'S' ], 'solo' => [ 'label' => 'Solo' ] ] ] ] );
check( 'a look that part.json declares and that has no file is taken: a look is the css it brings and a name, and the class may be one the part.css styles', \Nino\Packages::check( $app, 'theme', $declaredOnly ) === null );

// A part of a group the project has not: the looks are the part's own, and the file of a look is read against the components it names
$strangeLook = [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'looks' => [ 'strange-wrap' => [ 'soft' => [ 'label' => 'Soft' ] ] ] ] ),
	'parts/strange/looks/strange-wrap.soft.css' => ".strange-wrap--look-soft { gap: 0; }\n" ] + $good;
check( 'a part of a group the project does not have takes the css of its look, and refuses a class of a component it does not name',
	\Nino\Packages::check( $app, 'theme', $strangeLook ) === null
	&& ( \Nino\Packages::check( $app, 'theme', [ 'parts/strange/looks/strange-wrap.soft.css' => ".lever { gap: 0; }\n" ] + $strangeLook )['code'] ?? '' ) === 'css' );

// license and source
$licenseWrong = [];

foreach( [ 'MIT', 'Apache-2.0', 'GPL-3.0+', 'CC-BY-4.0', str_repeat( 'a', 32 ) ] as $license )
	if( \Nino\Packages::check( $app, 'theme', $withJson( $good, 'theme.json', [ 'license' => $license ] ) ) !== null )
		$licenseWrong[] = 'taken: '. $license;

foreach( [ '', 'two words', 'MIT/X', str_repeat( 'a', 33 ), 'MIT<', 5, null, [ 'MIT' ], "MIT\n" ] as $license )
	if( ( \Nino\Packages::check( $app, 'theme', $withJson( $good, 'theme.json', [ 'license' => $license ] ) )['code'] ?? '' ) !== 'file-license' )
		$licenseWrong[] = 'refused: '. json_encode( $license );

check( 'the license of theme.json is a short word of letters, digits and . + - and not a sentence, a path or a list'. ( $licenseWrong === [] ? '' : ' - wrong: '. implode( ' | ', $licenseWrong ) ), $licenseWrong === [] );
check( 'a theme.json without a description is refused whatever else it says', ( \Nino\Packages::check( $app, 'theme', [ 'theme.json' => json_encode( [ 'key' => 'craft-probe', 'version' => '1.0.0', 'name' => 'Craft', 'license' => 'MIT' ] ) ] + $good )['code'] ?? '' ) === 'file-words' );

$sources = [
	'text as the name'								=> [ 'theme' => 'nino', 'name' => 'Nino', 'version' => '1.2.0' ],
	'a name in two languages'					=> $source,
	'a version with a suffix'					=> [ 'theme' => 'nino', 'name' => 'Nino', 'version' => '1.2.0-beta.1' ],
];
$sourceWrong = [];

foreach( $sources as $label => $value )
	foreach( [ 'theme.json' => $withJson( $good, 'theme.json', [ 'source' => $value ] ), 'part.json' => $withJson( $good, 'parts/crown/part.json', [ 'source' => $value ] ),
		'look' => $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'source' => $value ] ] ] ] ),
		'block.json' => [ 'blocks/probe/block.json' => json_encode( [ 'source' => $value ] + json_decode( $good['blocks/probe/block.json'], true ) ) ] + $good ] as $where => $files )
		if( \Nino\Packages::check( $app, 'theme', $files ) !== null )
			$sourceWrong[] = 'taken: '. $label. ' in '. $where;

$badSources = [
	'a text'													=> 'nino',
	'a list'													=> [ 'nino', 'Nino', '1.0.0' ],
	'an empty map'										=> [],
	'no theme'												=> [ 'name' => 'Nino', 'version' => '1.0.0' ],
	'no name'													=> [ 'theme' => 'nino', 'version' => '1.0.0' ],
	'no version'											=> [ 'theme' => 'nino', 'name' => 'Nino' ],
	'a fourth key'										=> [ 'theme' => 'nino', 'name' => 'Nino', 'version' => '1.0.0', 'url' => 'x' ],
	'a theme that is no key'					=> [ 'theme' => 'Nino', 'name' => 'Nino', 'version' => '1.0.0' ],
	'a theme longer than a key'				=> [ 'theme' => str_repeat( 'a', 41 ), 'name' => 'Nino', 'version' => '1.0.0' ],
	'a version that is no version'		=> [ 'theme' => 'nino', 'name' => 'Nino', 'version' => '1.0' ],
	'a version that is a number'			=> [ 'theme' => 'nino', 'name' => 'Nino', 'version' => 1 ],
	'a name that is empty'						=> [ 'theme' => 'nino', 'name' => '', 'version' => '1.0.0' ],
	'a name with a tag'								=> [ 'theme' => 'nino', 'name' => 'a <b>b</b>', 'version' => '1.0.0' ],
	'a name with a call in one language'	=> [ 'theme' => 'nino', 'name' => $words( 'Gut', 'a [[/project/company/name]]' ), 'version' => '1.0.0' ],
	'a name that is a number'					=> [ 'theme' => 'nino', 'name' => 5, 'version' => '1.0.0' ],
];

foreach( $badSources as $label => $value ) {

	$expect = [ 'theme.json' => [ $withJson( $good, 'theme.json', [ 'source' => $value ] ), 'file-source', 'theme.json' ],
		'part.json' => [ $withJson( $good, 'parts/crown/part.json', [ 'source' => $value ] ), 'file-source', 'parts/crown/part.json' ],
		'look' => [ $withJson( $good, 'parts/crown/part.json', [ 'looks' => [ 'crown-wrap' => [ 'stacked' => [ 'label' => 'x', 'source' => $value ] ] ] ] ), 'looks', 'parts/crown/part.json' ],
		'block.json' => [ [ 'blocks/probe/block.json' => json_encode( [ 'source' => $value ] + json_decode( $good['blocks/probe/block.json'], true ) ) ] + $good, 'block', 'blocks/probe' ] ];

	foreach( $expect as $where => [ $files, $code, $path ] ) {

		$problem = \Nino\Packages::check( $app, 'theme', $files );

		if( $problem === null || $problem['code'] !== $code || $problem['path'] !== $path )
			$sourceWrong[] = 'refused: '. $label. ' in '. $where. ' ('. json_encode( $problem ). ')';
	}
}

check( 'a source is { theme, name, version } - all three, the key of a theme, a name that is text with no markup, a version - and nothing else: taken in theme.json, a part, a look and a block, refused in each by its own code'
	. ( $sourceWrong === [] ? '' : ' - wrong: '. implode( ' | ', $sourceWrong ) ), $sourceWrong === [] );

$placed = \Nino\Packages::place( $app, 'theme', 'craft-probe', $full );
$folder = $private. '/packages/themes/craft-probe';
$onDisk = $placed === true ? array_map( static fn( string $path ): string => (string) file_get_contents( $folder. '/'. $path ), array_combine( array_keys( $full ), array_keys( $full ) ) ) : [];
check( 'place() writes every file of the theme with every form: the same bytes for all but the svg', $placed === true && array_diff_key( $onDisk, [ 'blocks/probe/images/background.svg' => 1 ] ) === array_diff_key( $full, [ 'blocks/probe/images/background.svg' => 1 ] ) );

// A block folder of a project that a tool keeps files beside (.git, .DS_Store) is read as the block it is, and a file that is not a dot is still no part of one
$dots = $private. '/blocks/dots';
mkdir( $dots, 0755, true );

foreach( $block as $file => $bytes ) {

	if( is_dir( dirname( $dots. '/'. $file ) ) === false )
		mkdir( dirname( $dots. '/'. $file ), 0755, true );

	file_put_contents( $dots. '/'. $file, $bytes );
}

foreach( [ '', 'text/', 'images/' ] as $inside ) {

	file_put_contents( $dots. '/'. $inside. '.DS_Store', 'x' );
	mkdir( $dots. '/'. $inside. '.git', 0755 );
	file_put_contents( $dots. '/'. $inside. '.git/HEAD', 'x' );
}

mkdir( $dots. '/variants' );
file_put_contents( $dots. '/variants/.DS_Store', 'x' );
\Nino\Blocks::forget( $app );
$ignored = ninoWarnings();
check( 'a block folder with a .git and a .DS_Store in it, in its text/ and its images/ and a variants/, is the block it is: the files that begin with a dot are not read and are no reason to refuse it',
	isset( \Nino\Blocks::all( $app )['dots'] ) === true && \Nino\Blocks::rejected( $app ) === [] );

file_put_contents( $dots. '/notes.md', 'x' );
\Nino\Blocks::forget( $app );
$ignored = ninoWarnings();
check( '...and a file that has no dot in front is still refused with the block', isset( \Nino\Blocks::all( $app )['dots'] ) === false );
unlink( $dots. '/notes.md' );
\Nino\Blocks::forget( $app );

// The limits of a theme: what is over is refused with its sentence, never cut
$tiny = [ 'blocks/b0/block.json' => '{}' ];
$many = static function( int $count ) use ( $good ): array {

	$files = $good;

	for( $at = 0; $at < $count - count( $good ); $at++ )
		$files['blocks/b'. $at. '/block.json'] = '{}';

	return $files;
};
check( 'a theme may have 1000 files and 16 MiB: the 1001st is refused as files-many, 1000 are refused for what they are and not for their number',
	\Nino\Packages::LIMITS['theme'] === [ 'files' => 1000, 'bytes' => 16777216 ] && count( $many( 1000 ) ) === 1000 && ( \Nino\Packages::check( $app, 'theme', $many( 1001 ) )['code'] ?? '' ) === 'files-many'
	&& ( \Nino\Packages::check( $app, 'theme', $many( 1000 ) )['code'] ?? 'taken' ) === 'missing' && \Nino\Packages::why( \Nino\Packages::check( $app, 'theme', $many( 1001 ) ) ) === 'the package holds more than 1000 files' );

$picture = str_repeat( 'x', \Nino\Blocks::MAX_PICTURE );
$heavy = static function( int $count ) use ( $picture ): array {

	$files = [];

	for( $at = 0; $at < $count; $at++ )
		$files['blocks/b'. $at. '/images/a.png'] = $picture;

	return $files;
};
check( 'the bytes of a theme are counted together: 32 files of the size of a picture are 16 MiB and are refused for what they are, the 33rd for the bytes',
	16777216 === 32 * \Nino\Blocks::MAX_PICTURE && ( \Nino\Packages::check( $app, 'theme', $heavy( 32 ) )['code'] ?? '' ) !== 'bytes-many' && ( \Nino\Packages::check( $app, 'theme', $heavy( 33 ) )['code'] ?? '' ) === 'bytes-many' );

// read(): a folder on a disk, as a package, without placing it
$write = static function( string $dir, array $files ): void {

	foreach( $files as $path => $bytes ) {

		if( is_dir( dirname( $dir. '/'. $path ) ) === false )
			mkdir( dirname( $dir. '/'. $path ), 0755, true );

		file_put_contents( $dir. '/'. $path, $bytes );
	}
};
$read = ninoSandboxDir( $app ). '/read';
mkdir( $read );
$write( $read, $full );
$write( $read, [ '.git/HEAD' => "ref: refs/heads/main\n", '.git/objects/aa/bb' => 'x', '.gitignore' => "x\n", 'notes.md' => "x\n", 'parts/x/extra.css' => ".x{}\n", 'parts/crown/.hidden' => 'x',
	'parts/crown/looks/notes.txt' => 'x', 'blocks/probe/images/.DS_Store' => 'x', 'blocks/probe/notes.md' => 'x', 'node_modules/a/b.js' => 'x', 'parts/crown/sub/deep/file.css' => 'x', 'LICENSE' => 'x' ] );
symlink( $read. '/README.md', $read. '/link.md' );
symlink( $read. '/parts', $read. '/linked-parts' );
symlink( $read. '/README.md', $read. '/parts/crown/looks/crown-wrap.linked.css' );
symlink( $read. '/nowhere', $read. '/broken.json' );

$answer = \Nino\Packages::read( 'theme', $read );
ksort( $full, SORT_STRING );

check( 'read() answers the files that have a form, byte for byte, sorted by path, and no problem', $answer['problem'] === null && $answer['files'] === $full && array_keys( $answer['files'] ) === array_keys( $full ) );
check( '...and names what it left out, sorted: a dot at any depth by the path of the dot, a folder that no form is below with a / and not entered, a path that has no form, a link whatever it points at',
	$answer['skipped'] === [ '.git', '.gitignore', 'LICENSE', 'blocks/probe/images/.DS_Store', 'blocks/probe/notes.md', 'broken.json', 'link.md', 'linked-parts', 'node_modules/', 'notes.md',
		'parts/crown/.hidden', 'parts/crown/looks/crown-wrap.linked.css', 'parts/crown/looks/notes.txt', 'parts/crown/sub/', 'parts/x/extra.css' ] );
check( '...and what it answers is what check() takes, and a package that was placed from it', \Nino\Packages::check( $app, 'theme', $answer['files'] ) === null );

$placedAgain = \Nino\Packages::read( 'theme', $folder );
$placedFiles = $placedAgain['files'];
check( 'a folder that place() wrote is read as the files that were placed, with nothing left out', $placedAgain['problem'] === null && $placedAgain['skipped'] === [] && array_diff_key( $placedFiles, [ 'blocks/probe/images/background.svg' => 1 ] ) === array_diff_key( $full, [ 'blocks/probe/images/background.svg' => 1 ] )
	&& \Nino\Packages::check( $app, 'theme', $placedFiles ) === null );

// What reading finds wrong is a problem and no files: never a cut
$limitDir = ninoSandboxDir( $app ). '/read-many';
mkdir( $limitDir );
$files = [ 'theme.json' => $full['theme.json'] ];

for( $at = 0; $at < 999; $at++ )
	$files['blocks/probe/images/f'. $at. '.png'] = 'x';

$write( $limitDir, $files );
$thousand = \Nino\Packages::read( 'theme', $limitDir );
$write( $limitDir, [ 'blocks/probe/images/f999.png' => 'x' ] );
$over = \Nino\Packages::read( 'theme', $limitDir );
check( 'read() takes 1000 files, and the 1001st gives the problem files-many with the sentence of check() and no files at all - not the first 1000',
	$thousand['problem'] === null && count( $thousand['files'] ) === 1000 && ( $over['problem']['code'] ?? '' ) === 'files-many' && $over['files'] === []
	&& \Nino\Packages::why( (array) $over['problem'] ) === 'the package holds more than 1000 files' );

// What is not read does not count: a thousand files of notes beside a theme are no reason to refuse it
$notesDir = ninoSandboxDir( $app ). '/read-notes';
mkdir( $notesDir );
$notes = [ 'theme.json' => $full['theme.json'] ];

for( $at = 0; $at < 1200; $at++ )
	$notes['notes/n'. $at. '.md'] = 'x';

$write( $notesDir, $notes );
$write( $notesDir, array_combine( array_map( static fn( int $at ): string => '.cache/c'. $at, range( 0, 99 ) ), array_fill( 0, 100, 'x' ) ) );
$noted = \Nino\Packages::read( 'theme', $notesDir );
check( 'folders and files that have no form are not counted against the limits: 1200 notes and 100 files of a dot folder beside the theme.json are left out, named by their folder, and the theme.json is read',
	$noted['problem'] === null && array_keys( $noted['files'] ) === [ 'theme.json' ] && $noted['skipped'] === [ '.cache', 'notes/' ] );

// The order is the order of the paths as strings, not the order of the folders as they are walked: blocks/b-c/ stands before blocks/b/ there, and n-x.md before n/
$orderDir = ninoSandboxDir( $app ). '/read-order';
mkdir( $orderDir );
$write( $orderDir, [ 'theme.json' => $full['theme.json'], 'blocks/b/block.json' => '{}', 'blocks/b-c/block.json' => '{}', 'n/x.md' => 'x', 'n-x.md' => 'x', 'a.md' => 'x', 'a/b.md' => 'x' ] );
$ordered = \Nino\Packages::read( 'theme', $orderDir );
check( 'the files and the paths that were left out are sorted as strings, whatever the order the folders are walked in', array_keys( $ordered['files'] ) === [ 'blocks/b-c/block.json', 'blocks/b/block.json', 'theme.json' ] && $ordered['skipped'] === [ 'a.md', 'a/', 'n-x.md', 'n/' ] );

$heavyDir = ninoSandboxDir( $app ). '/read-heavy';
mkdir( $heavyDir );
$write( $heavyDir, $heavy( 33 ) );
$bytes = \Nino\Packages::read( 'theme', $heavyDir );
check( 'read() counts the bytes it reads: 33 pictures of the largest size are more than 16 MiB, the problem is bytes-many and there are no files',
	( $bytes['problem']['code'] ?? '' ) === 'bytes-many' && $bytes['files'] === [] && \Nino\Packages::why( (array) $bytes['problem'] ) === 'the files of the package are more than 16777216 bytes together' );

$longDir = ninoSandboxDir( $app ). '/read-long';
mkdir( $longDir );
$write( $longDir, [ 'theme.json' => $full['theme.json'], 'README.md' => str_repeat( 'x', \Nino\Packages::MAX_TEXT + 1 ) ] );
$long = \Nino\Packages::read( 'theme', $longDir );
check( 'a file that is longer than its form allows is the problem long with its path, and is not read into the answer', ( $long['problem']['code'] ?? '' ) === 'long' && ( $long['problem']['path'] ?? '' ) === 'README.md' && $long['files'] === [] );

$missing = \Nino\Packages::read( 'theme', $read. '/nowhere' );
$notDir = \Nino\Packages::read( 'theme', $read. '/README.md' );
$kind = \Nino\Packages::read( 'blocks', $read );
check( 'a folder that is none is the problem unreadable, a kind that is none is the problem kind, and both answer no files',
	( $missing['problem']['code'] ?? '' ) === 'unreadable' && ( $notDir['problem']['code'] ?? '' ) === 'unreadable' && ( $kind['problem']['code'] ?? '' ) === 'kind' && $missing['files'] === [] && $kind['files'] === [] && $kind['skipped'] === [] );

symlink( $read, $read. '-link' );
check( 'a link to the folder is opened as the folder, and nothing is placed by read(): there is no package folder and no staging folder', \Nino\Packages::read( 'theme', $read. '-link' ) === $answer
	&& packagesTree( $private. '/data/.packages' ) === [] && is_dir( $private. '/packages/themes/craft-probe' ) === true && \Nino\Packages::installed( $app, 'theme' ) === [ 'craft-probe' => '1.0.0' ]
	&& \Nino\Packages::read( 'theme', $read ) === $answer );

$featureDir = ninoSandboxDir( $app ). '/read-feature';
mkdir( $featureDir );
$write( $featureDir, [ 'Cards/Cards.php' => '<?php', 'Cards/feature.php' => '<?php', 'Cards/text/de_DE.json' => '{}', 'Cards/.hidden' => 'x', '.git/HEAD' => 'x', 'Cards/has space.txt' => 'x' ] );
$feature = \Nino\Packages::read( 'feature', $featureDir );
check( 'a feature folder is read the same way: every file of plain segments, what has a dot or a name no path has is left out and named',
	$feature['problem'] === null && array_keys( $feature['files'] ) === [ 'Cards/Cards.php', 'Cards/feature.php', 'Cards/text/de_DE.json' ] && $feature['skipped'] === [ '.git', 'Cards/.hidden', 'Cards/has space.txt' ]
	&& \Nino\Packages::check( $app, 'feature', $feature['files'] ) === null );

foreach( $GLOBALS['packagesSandboxes'] as $sandbox )
	\Nino\Filesystem::removeDir( $sandbox );

$GLOBALS['packagesSandboxes'] = [];

echo "\nPackages - the exchange, one change at a time, what a cut run left, removal\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$folder = $private. '/packages/themes/craft-probe';
$first = packagesTheme( '1.0.0', $block, $webp );
$second = packagesTheme( '1.1.0', $block, $webp );
$ignored = ninoWarnings();

\Nino\Packages::place( $app, 'theme', 'craft-probe', $first );
$app['./nino/packages/move'] = static fn( string $from, string $to ): bool => false;
$answer = \Nino\Packages::place( $app, 'theme', 'craft-probe', $second );
unset( $app['./nino/packages/move'] );
$ignored = ninoWarnings();
check( 'an exchange that fails puts the old folder back: the version is the old one, nothing is left aside and the staging folder is gone',
	$answer !== true && $answer['code'] === 'swap' && str_contains( (string) file_get_contents( $folder. '/theme.json' ), '"1.0.0"' ) === true
	&& array_diff( scandir( dirname( $folder ) ) ?: [], [ '.', '..', 'craft-probe' ] ) === [] && packagesTree( $private. '/data/.packages' ) === [] );

check( 'an exchange that works replaces the folder, and nothing is left of the old one', \Nino\Packages::place( $app, 'theme', 'craft-probe', $second ) === true
	&& str_contains( (string) file_get_contents( $folder. '/theme.json' ), '"1.1.0"' ) === true && array_diff( scandir( dirname( $folder ) ) ?: [], [ '.', '..', 'craft-probe' ] ) === [] );

$holder = $app;
$holder['./nino/filesystem/locks'] = [];
unset( $holder['./nino/features/lock'], $holder['./nino/features/all'] );
$before = packagesTree( $private. '/packages' );
check( 'another holder takes the lock', \Nino\Features::lock( $holder ) === true );
$busy = [ \Nino\Packages::place( $app, 'theme', 'craft-probe', $first ), \Nino\Packages::remove( $app, 'theme', 'craft-probe' ), \Nino\Packages::sweep( $app ) ];
check( 'a change that finds the lock taken is not made - place(), remove() and sweep() answer busy and nothing changed',
	array_column( $busy, 'code' ) === [ 'busy', 'busy', 'busy' ] && packagesTree( $private. '/packages' ) === $before && str_contains( (string) file_get_contents( $folder. '/theme.json' ), '"1.1.0"' ) === true );
\Nino\Features::unlock( $holder );

$ignored = ninoWarnings();

// What a run that was cut off left: a staging folder that is old and one that is young, a folder put aside whose package is gone and one whose package
// is there (the old one of a finished exchange), and what a removal put aside
$stage = $private. '/data/.packages';
$left = [
	$stage. '/theme-old-aaaaaaaaaaaa'												=> 'old',
	$stage. '/theme-young-bbbbbbbbbbbb'											=> 'young',
	dirname( $folder ). '/.previous-lost-cccccccccccc'			=> 'old',
	dirname( $folder ). '/.previous-craft-probe-dddddddddddd'	=> 'old',
	dirname( $folder ). '/.removing-gone-eeeeeeeeeeee'			=> 'old',
	dirname( $folder ). '/.incoming-craft-probe-ffffffffffff'	=> 'old',
	$stage. '/theme-ahead-aaaaaaaaaaab'											=> 'ahead',
];

foreach( $left as $path => $age ) {

	mkdir( $path, 0755, true );
	file_put_contents( $path. '/marker.txt', $path );
	touch( $path, $age === 'old' ? time() - 2 * \Nino\Packages::WORK_AGE : ( $age === 'ahead' ? time() + 2 * \Nino\Packages::WORK_AGE : time() ) );
}

check( 'sweep() takes the lock and gives it back', \Nino\Packages::sweep( $app ) === true && \Nino\Features::lock( $holder ) === true );
\Nino\Features::unlock( $holder );
check( 'sweep() removes a staging folder that is old, not one that is young, and what was put aside by a removal',
	is_dir( $stage. '/theme-old-aaaaaaaaaaaa' ) === false && is_dir( $stage. '/theme-young-bbbbbbbbbbbb' ) === true && is_dir( dirname( $folder ). '/.removing-gone-eeeeeeeeeeee' ) === false );
check( 'sweep() never puts back what a removal put aside - it may be half deleted - and removes a copy that was never moved in, and a staging folder from the future',
	is_dir( dirname( $folder ). '/gone' ) === false && is_dir( dirname( $folder ). '/.incoming-craft-probe-ffffffffffff' ) === false && is_dir( $stage. '/theme-ahead-aaaaaaaaaaab' ) === false );
check( 'sweep() puts a folder back whose package is gone, and removes the one of a package that is there',
	is_file( dirname( $folder ). '/lost/marker.txt' ) === true && is_dir( dirname( $folder ). '/.previous-lost-cccccccccccc' ) === false && is_dir( dirname( $folder ). '/.previous-craft-probe-dddddddddddd' ) === false
	&& str_contains( (string) file_get_contents( $folder. '/theme.json' ), '"1.1.0"' ) === true );

mkdir( dirname( $folder ). '/.previous-craft-probe-999999999999' );
touch( dirname( $folder ). '/.previous-craft-probe-999999999999', time() );
$gone = \Nino\Packages::remove( $app, 'theme', 'craft-probe' ) === true;
\Nino\Packages::sweep( $app );
check( 'a folder an exchange put aside is taken away with the package and does not come back', $gone === true && array_diff( scandir( dirname( $folder ) ) ?: [], [ '.', '..', 'lost' ] ) === [] );
\Nino\Packages::place( $app, 'theme', 'craft-probe', $second );

check( 'a theme is taken away, whatever uses it, and nothing is left aside; a second time it is not there', \Nino\Packages::remove( $app, 'theme', 'craft-probe' ) === true && is_dir( $folder ) === false
	&& array_filter( scandir( dirname( $folder ) ) ?: [], static fn( string $name ): bool => str_starts_with( $name, '.removing' ) ) === [] && ( \Nino\Packages::remove( $app, 'theme', 'craft-probe' )['code'] ?? '' ) === 'absent' );
check( 'only a theme is taken away by remove(): a feature and a package of blocks are no kind of it', ( \Nino\Packages::remove( $app, 'feature', 'Alpha' )['code'] ?? '' ) === 'kind' && ( \Nino\Packages::remove( $app, 'blocks', 'probe-pack' )['code'] ?? '' ) === 'kind' );
$ignored = ninoWarnings();

echo "\nPackages - the places\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$hooked = packagesSite();
$hookedPrivate = ninoSandboxDir( $hooked ). '/private';

// What the hook of the blocks adds is what a theme brings: the folder blocks/ of the theme that is installed. The kernel reads none of it by itself, and forgets what it read
// where a theme is put in place or taken away
\Nino\Callbacks::registerCallback( $hooked, '/nino/blocks', static function( array &$appData, array &$roots ) use ( $hookedPrivate ): array {

	$roots[] = [ 'dir' => $hookedPrivate. '/packages/themes/craft-probe/blocks', 'origin' => 'theme-probe' ];

	return $roots;
} );
$before = isset( \Nino\Blocks::all( $hooked )['probe'] );
\Nino\Packages::place( $hooked, 'theme', 'craft-probe', packagesTheme( '1.0.0', $block, $webp ) );
check( 'a theme put in place is among the blocks in the same request, by what the hook adds, and gone from them when it is removed', $before === false && ( \Nino\Blocks::all( $hooked )['probe']['origin'] ?? '' ) === 'theme-probe'
	&& \Nino\Packages::remove( $hooked, 'theme', 'craft-probe' ) === true && isset( \Nino\Blocks::all( $hooked )['probe'] ) === false );
$ignored = ninoWarnings();

// A folder of blocks below private/packages/blocks/ is read by no one: no root, no block, nothing refused
$other = packagesSite();
foreach( packagesPack( $block, $webp ) as $file => $bytes ) {
	is_dir( dirname( ninoSandboxDir( $other ). '/private/packages/blocks/kit/'. $file ) ) === true || mkdir( dirname( ninoSandboxDir( $other ). '/private/packages/blocks/kit/'. $file ), 0755, true );
	file_put_contents( ninoSandboxDir( $other ). '/private/packages/blocks/kit/'. $file, $bytes );
}

$origins = array_column( \Nino\Blocks::roots( $other ), 'origin' );
check( 'a folder private/packages/blocks/<key>/ is no root of the blocks, adds no block of its own and takes nothing from the feature of that name', $origins === [ 'project', 'kit' ] && isset( \Nino\Blocks::all( $other )['probe'] ) === false
	&& isset( \Nino\Blocks::all( $other )['hero'] ) === true && \Nino\Blocks::all( $other )['hero']['origin'] === 'kit' && array_filter( array_keys( \Nino\Blocks::rejected( $other ) ), static fn( string $where ): bool => str_contains( $where, 'kit/probe' ) || str_starts_with( $where, 'pack' ) ) === [] );

// A link in the place of a package is neither followed nor replaced; removing drops the link and leaves what it points at
mkdir( $private. '/elsewhere' );
file_put_contents( $private. '/elsewhere/keep.txt', 'x' );
symlink( $private. '/elsewhere', $private. '/packages/themes-link' );
@mkdir( $private. '/packages/themes', 0755, true );
symlink( $private. '/elsewhere', $private. '/packages/themes/craft-probe' );
$answer = \Nino\Packages::place( $app, 'theme', 'craft-probe', packagesTheme( '1.0.0', $block, $webp ) );
$ignored = ninoWarnings();
check( 'a link in the place of a theme is not exchanged and what it points at is left', $answer !== true && $answer['code'] === 'swap' && is_link( $private. '/packages/themes/craft-probe' ) === true && packagesTree( $private. '/elsewhere' ) === [ 'keep.txt' ] );
check( 'removing it drops the link only', \Nino\Packages::remove( $app, 'theme', 'craft-probe' ) === true && is_link( $private. '/packages/themes/craft-probe' ) === false && is_file( $private. '/elsewhere/keep.txt' ) === true );
unlink( $private. '/packages/themes-link' );

// A block of the project's own is in a backup; a theme beside it is not, and neither is a folder private/themes/
mkdir( $private. '/blocks/own/images', 0755, true );
file_put_contents( $private. '/blocks/own/block.json', '{}' );
file_put_contents( $private. '/blocks/own/images/background.png', $png );
\Nino\Packages::place( $app, 'theme', 'craft-probe', packagesTheme( '1.0.0', $block, $webp ) );
mkdir( $private. '/themes/mine', 0755, true );
file_put_contents( $private. '/themes/mine/theme.json', json_encode( [ 'key' => 'mine', 'version' => '1.0.0', 'name' => 'Mine', 'description' => 'Mine' ] ) );
$files = \Nino\Backup::manifest( $app );
check( 'a backup carries the blocks of the project, the pictures of their slots among them, and neither the packages nor a folder private/themes/', in_array( 'blocks/own/block.json', $files, true ) === true && in_array( 'blocks/own/images/background.png', $files, true ) === true
	&& array_filter( $files, static fn( string $name ): bool => str_contains( $name, 'packages' ) || str_contains( $name, 'probe' ) || str_contains( $name, 'theme' ) ) === [] );

// A block whose images/ holds a php file, put there by hand, is not listed: the block beside it is, before the file is there
foreach( $block as $file => $bytes ) {
	is_dir( dirname( $private. '/blocks/probe/'. $file ) ) === true || mkdir( dirname( $private. '/blocks/probe/'. $file ), 0755, true );
	file_put_contents( $private. '/blocks/probe/'. $file, $bytes );
}

unset( $app['./nino/blocks/state'] );
$listed = isset( \Nino\Blocks::all( $app )['probe'] ) === true && \Nino\Blocks::all( $app )['probe']['origin'] === 'project';
file_put_contents( $private. '/blocks/probe/images/payload.php', '<?php echo 1;' );
unset( $app['./nino/blocks/state'], $app['./nino/blocks/said'] );
$rejected = \Nino\Blocks::rejected( $app );
$ignored = ninoWarnings();
check( 'a block whose images/ holds a php file, put there by hand, is not listed', $listed === true && isset( \Nino\Blocks::all( $app )['probe'] ) === false && isset( $rejected['project/probe'] ) === true );

echo "\nPackages - what the catalogue asks of it: what is installed, and a check of the files that only a disk can make\n";

$app = packagesSite();
$private = ninoSandboxDir( $app ). '/private';
$ignored = ninoWarnings();
$block = packagesBlock( $svg, $png );

check( 'nothing is installed where nothing was placed', \Nino\Packages::installed( $app, 'theme' ) === [] && \Nino\Packages::installed( $app, 'feature' ) === [] );
\Nino\Packages::place( $app, 'theme', 'craft-probe', packagesTheme( '1.2.0', $block, $webp ) );
mkdir( $private. '/packages/themes/stray', 0755, true );
file_put_contents( $private. '/packages/themes/stray/theme.json', json_encode( [ 'key' => 'other', 'version' => '1.0.0' ] ) );
mkdir( $private. '/packages/themes/empty', 0755, true );
check( 'the installed ones are the folders whose theme.json says the key of the folder and a version - a folder that says another key, or nothing, is not one',
	\Nino\Packages::installed( $app, 'theme' ) === [ 'craft-probe' => '1.2.0' ] );

// The closure is asked of the folder with the files written, named as the folder is to be, and what it answers stops the change
$asked = new \ArrayObject();
$answer = \Nino\Packages::place( $app, 'theme', 'later', [ 'theme.json' => json_encode( [ 'key' => 'later', 'version' => '1.0.0', 'name' => 'Later', 'description' => 'Later' ] ) ] + packagesTheme( '1.0.0', $block, $webp ),
	static function( string $folder ) use ( $asked ): ?array {
		$asked[] = [ basename( $folder ), is_file( $folder. '/theme.json' ), is_file( $folder. '/parts/page/part.json' ) ];
		return [ 'code' => 'manifest', 'path' => '', 'params' => [] ];
	} );
$ignored = ninoWarnings();
check( 'a closure is asked of the staging folder, which has the files and the name of the folder of the package, and its answer is the answer of place() with nothing exchanged',
	$asked->getArrayCopy() === [ [ 'later', true, true ] ] && $answer['code'] === 'manifest' && is_dir( $private. '/packages/themes/later' ) === false && packagesTree( $private. '/data/.packages' ) === [] );
$answer = \Nino\Packages::place( $app, 'theme', 'later', [ 'theme.json' => json_encode( [ 'key' => 'later', 'version' => '1.0.0', 'name' => 'Later', 'description' => 'Later' ] ) ] + packagesTheme( '1.0.0', $block, $webp ), static fn( string $folder ): ?array => null );
check( '...and a closure that finds nothing wrong lets it through', $answer === true && is_file( $private. '/packages/themes/later/theme.json' ) === true );

// The block of the header and the block of the footer of a site, which a theme names with frames
$headFiles = [ 'block.json' => json_encode( [ 'name' => [ 'de_DE' => 'Kopf', 'en_US' => 'Head' ], 'description' => [ 'de_DE' => 'Ein Kopf', 'en_US' => 'A head' ], 'category' => 'header', 'rank' => 1, 'images' => (object) [] ] ),
	'block.tpl' => "[crown-wrap id=\"head\"]\n\t[crown-logo]\n[/crown-wrap]", 'text/de_DE.json' => '{}', 'text/en_US.json' => '{}' ];
$withFrames = static function( mixed $frames, array $blocks = [] ) use ( $good ): array {

	$json = json_decode( $good['theme.json'], true );
	$json['frames'] = $frames;
	$files = [ 'theme.json' => json_encode( $json ) ] + $good;

	foreach( $blocks as $name => $block )
		foreach( $block as $file => $bytes )
			$files['blocks/'. $name. '/'. $file] = $bytes;

	return $files;
};
$framed = static fn( mixed $frames, array $blocks = [] ): ?array => \Nino\Packages::check( $app, 'theme', $withFrames( $frames, $blocks ) );
$footFiles = [ 'block.json' => json_encode( [ 'category' => 'footer' ] + json_decode( $headFiles['block.json'], true ) ), 'block.tpl' => "[foot-wrap id=\"foot\"]\n\t[foot-col size=\"100\"]\n\t\t[foot-logo /logo]\n\t[/foot-col]\n[/foot-wrap]" ] + $headFiles;
$twoBlocks = [ 'head' => $headFiles, 'foot' => $footFiles ];

check( 'a theme names the block of its header and the block of its footer with frames, and is taken: both, one of them, none, and a theme with no frames',
	$framed( [ 'header' => 'head', 'footer' => 'foot' ], $twoBlocks ) === null && $framed( [ 'header' => 'head' ], $twoBlocks ) === null && $framed( [ 'footer' => 'foot' ], $twoBlocks ) === null
	&& $framed( [] ) === null && $framed( (object) [] ) === null && \Nino\Packages::check( $app, 'theme', $good ) === null );
$badFrames = [];

foreach( [
	'a key that is none of the sides'				=> [ 'sidebar' => 'head' ],
	'a list'																=> [ 'head' ],
	'a string'															=> 'head',
	'a name that is no string'							=> [ 'header' => 7 ],
	'a name that is a list'									=> [ 'header' => [ 'head' ] ],
	'a name with a capital'									=> [ 'header' => 'Head' ],
	'a name with a slash'										=> [ 'header' => '../head' ],
	'an empty name'													=> [ 'header' => '' ],
	'a name longer than a name'							=> [ 'footer' => str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) ],
] as $label => $frames )
	if( ( $framed( $frames, $twoBlocks )['code'] ?? '' ) !== 'file-frames' || ( $framed( $frames, $twoBlocks )['path'] ?? '' ) !== 'theme.json' )
		$badFrames[] = $label;

check( 'frames that are no map of header and footer to the name of a block - another key, a list, a string, a name that is no slug or is too long - are refused as file-frames with the path theme.json'. ( $badFrames === [] ? '' : ' - taken: '. implode( ', ', $badFrames ) ), $badFrames === [] );

$crossed = $framed( [ 'header' => 'foot' ], $twoBlocks );
$crossedFooter = $framed( [ 'footer' => 'head' ], $twoBlocks );
$pageBlock = $framed( [ 'header' => 'probe' ] );
check( 'a block of the theme that is named for a side of another category - the footer as the header, the header as the footer, a block of the page as either - is refused as frames-side, with the path theme.json and a sentence that says which',
	$crossed !== null && $crossed['code'] === 'frames-side' && $crossed['path'] === 'theme.json' && $crossedFooter !== null && $crossedFooter['code'] === 'frames-side' && $pageBlock !== null && $pageBlock['code'] === 'frames-side'
	&& str_contains( \Nino\Packages::why( $crossed ), '"frames.header" names the block "foot", whose category is "footer"' ) === true );
$said = static function( ?array $problem ): string {

	try {
		return $problem === null ? '' : \Nino\Packages::why( $problem );
	}
	catch( \Throwable ) {
		return '';
	}
};
check( 'the sentence of file-frames says the form and the length: at most 40 characters, header and footer, nothing else',
	str_contains( $said( $framed( [ 'sidebar' => 'head' ], $twoBlocks ) ), '"frames" is { header: the name of a block, footer: the name of a block }, with a slug of lower case letters, digits and hyphens, at most '. \Nino\Components::NAME_LENGTH. ' characters, for each, and nothing else' ) === true && str_contains( $said( $framed( [ 'header' => 'Head' ], $twoBlocks ) ), 'at most '. \Nino\Components::NAME_LENGTH. ' characters' ) === true && \Nino\Components::NAME_LENGTH === 40 );
check( 'the sentence of frames-side names the side, the block, its category and the category the side asks, each in its place',
	$said( $crossed ) === 'theme.json: "frames.header" names the block "foot", whose category is "footer": the block of the header of the site is of the category "header"'
	&& $said( $crossedFooter ) === 'theme.json: "frames.footer" names the block "head", whose category is "header": the block of the footer of the site is of the category "footer"' );

check( 'a name of a block the theme does not have is no fault, so that deleting a block does not make the theme one that is refused: the site has no header then',
	$framed( [ 'header' => 'gone', 'footer' => 'gone-too' ], $twoBlocks ) === null && $framed( [ 'header' => 'head' ] ) === null );

// A part of a group the project does not have says which components are its own: not one that the register holds, of whichever group
$held = \Nino\Components::groups( $app )['crown']['components'][0] ?? 'crown-wrap';
$borrow = static fn( string $name ): array => [ 'parts/cards/part.json' => json_encode( [ 'contract' => 'cards@^1.0', 'looks' => [ $name => [ 'soft' => [ 'label' => 'Soft' ] ] ] ] ),
	'parts/cards/part.css' => '.'. $name. ' { color: var(--'. $name. '-ink); }' ] + packagesTheme( '1.0.0', $block, $webp );
$ignored = ninoWarnings();
$answer = \Nino\Packages::check( $app, 'theme', $borrow( $held ) );
check( 'a part of a group the project has not, that names a component of the crown as its own, is refused with the name', $answer !== null && $answer['code'] === 'part-claims' && $answer['path'] === 'parts/cards/part.json' && $answer['params'] === [ $held ] );
check( '...and one that names a component that nobody has is not', \Nino\Packages::check( $app, 'theme', $borrow( 'card-soft' ) ) === null );

foreach( $GLOBALS['packagesSandboxes'] as $sandbox )
	\Nino\Filesystem::removeDir( $sandbox );

ninoDone( $app );
