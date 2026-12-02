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
		'theme.json'								=> json_encode( [ 'key' => 'craft-probe', 'version' => $version, 'name' => $words( 'Craft', 'Craft' ), 'description' => $words( 'Weich', 'Soft' ), 'brand' => [] ] ),
		'parts/page/part.json'			=> json_encode( [ 'contract' => 'kernel@^2.0', 'tokens' => [ 'radius' => '150%' ] ] ),
		'parts/lever/part.json'		=> json_encode( [ 'contract' => 'kit@^1.0', 'tokens' => [ 'lever.radius' => '999px' ] ] ),
		'parts/lever/part.css'			=> "/*	levers - a soft shadow	*/\n.lever:not( .lever--tone-quiet ) { box-shadow: 0 2px 6px rgb( 0 0 0 / .15 ); }\n",
		'parts/crown/part.json'		=> json_encode( [ 'contract' => 'kit@^1.0', 'looks' => [ 'crown-wrap' => [ 'stacked' => $words( 'Gestapelt', 'Stacked' ) ] ], 'standard' => [ 'crown-wrap' => 'stacked' ] ] ),
		'parts/crown/part.css'			=> "@media (min-width: 768px) {\n\t.crown-wrap--look-stacked .crown-wrap-inner { flex-direction: column; }\n}\n",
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
	'a token the group has not'				=> [ 'lever.nope' => '120%' ],
	'a token of another group'				=> [ 'crown-wrap.space' => '120%' ],
	'a value of a kind that is another'	=> [ 'lever.radius' => '1s' ],
	'a share below 1%'								=> [ 'lever.radius' => '0%' ],
	'a share above 1000%'							=> [ 'lever.radius' => '1001%' ],
	'a length without a unit'					=> [ 'lever.radius' => '5' ],
	'a calc()'												=> [ 'lever.radius' => 'calc( 1px + 2px )' ],
	'a var()'													=> [ 'lever.radius' => 'var(--page-radius)' ],
	'a value that ends the rule'			=> [ 'lever.radius' => '1px; } body { display: none' ],
	'a value that is a number'				=> [ 'lever.radius' => 5 ],
	'a value that is a list'					=> [ 'lever.radius' => [ '1px' ] ],
	'a value that is null'						=> [ 'lever.radius' => null ],
	'a value that is true'						=> [ 'lever.radius' => true ],
	'a name with a semicolon'					=> [ 'lever.radius; color: red' => '1px' ],
	'a name that climbs'							=> [ '../lever.radius' => '1px' ],
	'a name with a control character'	=> [ "lever.radius\n" => '1px' ],
	'a name of digits'								=> [ '5' => '1px' ],
	'a list in place of a map'				=> [ '1px', '2px' ],
	'a thousand entries'							=> array_combine( array_map( static fn( int $at ): string => 'lever.k'. $at, range( 1, 1000 ) ), array_fill( 0, 1000, '1px' ) ),
] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withButton( $tokens ) )['code'] ?? '' ) !== 'part-token' )
		$badTokens[] = $label;

foreach( [ 'a number' => 3, 'a string' => 'lever.radius', 'null' => null ] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withButton( $tokens ) )['code'] ?? '' ) !== 'file-map' )
		$badTokens[] = $label;

check( 'tokens that name a token the group has not, a value that is not one of its kind, a name that is no name, a list or a thousand of them are refused as part-token, and tokens that are no map as file-map'. ( $badTokens === [] ? '' : ' - taken: '. implode( ', ', $badTokens ) ), $badTokens === [] );
check( '...a key that is none is no key of a part, and the sentence says which there are',
	( \Nino\Packages::check( $app, 'theme', [ 'parts/lever/part.json' => json_encode( json_decode( $good['parts/lever/part.json'], true ) + [ 'nope' => [] ] ) ] + $good )['code'] ?? '' ) === 'part-key'
	&& str_contains( \Nino\Packages::why( \Nino\Packages::check( $app, 'theme', [ 'parts/lever/part.json' => json_encode( json_decode( $good['parts/lever/part.json'], true ) + [ 'nope' => [] ] ) ] + $good ) ), 'there are contract, tokens, looks, standard' ) === true );

$badPage = [];

foreach( [
	'a token that is no token of the page'	=> [ 'nope' => '1' ],
	'a token of a component'								=> [ 'lever.radius' => '1px' ],
	'a name with the prefix of the page'		=> [ '--page-radius' => '150%' ],
	'a value of another kind'								=> [ 'radius' => '1s' ],
	'a number outside the range'						=> [ 'weight-title' => '1000' ],
	'a number off its step'									=> [ 'weight-title' => '650' ],
	'a time with no unit'										=> [ 'motion' => '2' ],
	'a calc()'															=> [ 'radius' => 'calc( 1px + 2px )' ],
	'a number that is a JSON number'				=> [ 'leading' => 1.5 ],
] as $label => $tokens )
	if( ( \Nino\Packages::check( $app, 'theme', $withPage( $tokens ) )['code'] ?? '' ) !== 'page-token' || ( \Nino\Packages::check( $app, 'theme', $withPage( $tokens ) )['path'] ?? '' ) !== 'parts/page/part.json' )
		$badPage[] = $label;

$pageJson = json_decode( $good['parts/page/part.json'], true );
$pageWith = static fn( array $more ): array => [ 'parts/page/part.json' => json_encode( $pageJson + $more ) ] + $good;

foreach( [ 'nope' => 'part-key', 'looks' => 'page-keys', 'standard' => 'page-keys' ] as $key => $code )
	if( ( \Nino\Packages::check( $app, 'theme', $pageWith( [ $key => [] ] ) )['code'] ?? '' ) !== $code )
		$badPage[] = 'the key '. $key;

if( ( \Nino\Packages::check( $app, 'theme', $withPage( 3 ) )['code'] ?? '' ) !== 'page-keys' )
	$badPage[] = 'tokens that are a number';

check( 'the part of the page takes the tokens of the list of the kernel with a value of their kind, and nothing else - no looks, no standard'. ( $badPage === [] ? '' : ' - taken: '. implode( ', ', $badPage ) ), $badPage === [] );
check( '...a group the project does not have is held to the form of its tokens, <component>.<name> with a text, and its part may carry them',
	\Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => '120%' ] ] ) ] + $good ) === null
	&& ( \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'glow' => '120%' ] ] ) ] + $good )['code'] ?? '' ) === 'part-token'
	&& ( \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => 120 ] ] ) ] + $good )['code'] ?? '' ) === 'part-token' );

$strange = static fn( string $value ): ?array => \Nino\Packages::check( $app, 'theme', [ 'parts/strange/part.json' => json_encode( [ 'contract' => 'strange@^1.0', 'tokens' => [ 'strange.glow' => $value ] ] ) ] + $good );
$badStrange = [];

foreach( [ '1px; } body { display: none } </style><script>x</script>', 'url(https://x/y)', 'calc( 1px + 2px )', 'var(--page-radius)', '', 'Upper', '0%', '1001%' ] as $value )
	if( ( $strange( $value )['code'] ?? '' ) !== 'part-token' )
		$badStrange[] = $value;

foreach( [ '120%', '2rem', '0', '1.5', '200ms', '.15s', 'uppercase' ] as $value )
	if( $strange( $value ) !== null )
		$badStrange[] = $value;

check( '...and a value for a group the project does not have is one of the forms of a value - a share, a length, a number, a time, a word - and nothing that could end a rule or load a file'. ( $badStrange === [] ? '' : ' - taken: '. implode( ' | ', $badStrange ) ), $badStrange === [] );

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

// A part of a group the project does not have says which components are its own: not one that the register holds, of whichever group
$held = \Nino\Components::groups( $app )['crown']['components'][0] ?? 'crown-wrap';
$borrow = static fn( string $name ): array => [ 'parts/cards/part.json' => json_encode( [ 'contract' => 'cards@^1.0', 'looks' => [ $name => [ 'soft' => 'Soft' ] ] ] ),
	'parts/cards/part.css' => '.'. $name. ' { color: var(--'. $name. '-ink); }' ] + packagesTheme( '1.0.0', $block, $webp );
$ignored = ninoWarnings();
$answer = \Nino\Packages::check( $app, 'theme', $borrow( $held ) );
check( 'a part of a group the project has not, that names a component of the crown as its own, is refused with the name', $answer !== null && $answer['code'] === 'part-claims' && $answer['path'] === 'parts/cards/part.json' && $answer['params'] === [ $held ] );
check( '...and one that names a component that nobody has is not', \Nino\Packages::check( $app, 'theme', $borrow( 'card-soft' ) ) === null );

foreach( $GLOBALS['packagesSandboxes'] as $sandbox )
	\Nino\Filesystem::removeDir( $sandbox );

ninoDone( $app );
