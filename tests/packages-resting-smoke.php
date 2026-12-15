<?php
declare(strict_types=1);

/**
 *	Nino
 *	packages-resting-smoke.php	Contract test for the part of a theme whose feature is installed and switched off, \Nino\Packages::check():
 *
 *											A. the feature is switched on: a style of the part that meets the sister of the component it styles passes, and a class of
 *											   a component of another group is foreign
 *											B. the feature is switched off: the same style passes, a class of a component of another group is foreign, and so is a
 *											   class that no feature brings
 *											C. the feature is not installed: the part rests - a class or a token that no component of the register holds is no fault, one
 *											   that a component of another group holds, the page, the brand, url() and a claim of a component of the register stay refused,
 *											   and a part that names no component is held to the group as before
 *											D. the feature is removed: the part rests like the one of a feature that is not installed; the names of its components that its
 *											   record keeps rest as well, and a name the register holds stays foreign
 *
 *	Usage: php tests/packages-resting-smoke.php
 */

// Before the kernel loads: the features of this run are a feature with two components of one group and one of another group
define( 'NINO_FEATURES_DIR', sys_get_temp_dir(). '/nino-resting-features-'. bin2hex( random_bytes( 6 ) ) );
mkdir( NINO_FEATURES_DIR, 0755, true );

require __DIR__. '/harness.php';

register_shutdown_function( static fn() => \Nino\Filesystem::removeDir( NINO_FEATURES_DIR ) );

$ignored = ninoWarnings();

/**
 *	A feature of the run: its manifest, its class and a component for each name, each in the group of the feature
 *
 *	@param		string		$key
 *	@param		array			$components		The names of its components
 *
 *	@return 	void
 */
function restingFeature( string $key, array $components ): void {

	$directory = NINO_FEATURES_DIR. '/'. ucfirst( $key );
	$words = static fn( string $word ): string => '[ \'de_DE\' => \''. $word. '\', \'en_US\' => \''. $word. '\' ]';

	mkdir( $directory. '/groups/'. $key, 0755, true );
	file_put_contents( $directory. '/feature.php', '<?php return [ \'key\' => \''. $key. '\', \'name\' => \''. ucfirst( $key ). '\', \'version\' => \'1.0.0\', \'category\' => \'content\', \'description\' => '. $words( 'Probe' ). ' ];' );
	file_put_contents( $directory. '/'. ucfirst( $key ). '.php', '<?php namespace Nino\\Modules { class '. ucfirst( $key ). ' { } }' );
	file_put_contents( $directory. '/groups/'. $key. '/group.php', '<?php return [ \'label\' => '. $words( ucfirst( $key ) ). ', \'tokens\' => [] ];' );

	foreach( $components as $name ) {

		mkdir( $directory. '/components/'. $name, 0755, true );
		file_put_contents( $directory. '/components/'. $name. '/component.php', '<?php return [ \'group\' => \''. $key. '\', \'label\' => '. $words( $name ). ', \'icon\' => \'square\', \'in\' => [ \'flow\' ], \'attributes\' => [ \'id\' => [ \'type\' => \'id\', \'default\' => \'\', \'label\' => \'Id\' ] ] ];' );
		file_put_contents( $directory. '/components/'. $name. '/template.tpl', '<div[[id]] class="[[class]]">[[content]]</div>' );
	}
}

restingFeature( 'duo', [ 'duo-wrap', 'duo-col' ] );
restingFeature( 'solo', [ 'solo-wrap' ] );

// Features that are removed in the run: the record that remove() keeps is what is left of them
restingFeature( 'gone', [ 'gone-wrap', 'gone-col' ] );
restingFeature( 'dupe', [ 'dupe-wrap', 'solo-wrap' ] );

// A feature that is off and has a folder of a name that the feature solo, which is on, holds
restingFeature( 'dup', [ 'dup-wrap', 'solo-wrap' ] );

// A feature that is on with a component whose name is as long as a name can be: the finding of a class or a token shows it cut
$wide = str_repeat( 'w', \Nino\Components::NAME_LENGTH );
restingFeature( 'wide', [ $wide ] );

/**
 *	A project with the feature solo on, and the feature duo on or off, as \Nino\init() registers them
 *
 *	@param		bool			$duo					Whether duo is switched on
 *
 *	@return 	array										$appData
 */
function restingSite( bool $duo ): array {

	$appData = ninoSandbox( 'resting' );
	$appData['/nino/modules'] = $duo === true ? [ '\\Nino\\Modules\\Duo', '\\Nino\\Modules\\Solo', '\\Nino\\Modules\\Wide' ] : [ '\\Nino\\Modules\\Solo', '\\Nino\\Modules\\Wide' ];

	\Nino\Features::registerComponents( $appData );

	return $appData;
}

/**
 *	A theme of one part of the group duo, with the css of one look and the contract the part names
 *
 *	@param		string		$css					The css of the look duo-wrap.cards
 *	@param		string		$contract
 *	@param		string		$group					The group of the part, the name of its one component is <group>-wrap
 *
 *	@return 	array										path => bytes
 */
function restingTheme( string $css, string $contract = 'duo@^1.0', string $group = 'duo' ): array {

	$words = [ 'de_DE' => 'Karten', 'en_US' => 'Cards' ];

	return [
		'theme.json'														=> json_encode( [ 'key' => 'resting-probe', 'version' => '1.0.0', 'name' => $words, 'description' => $words, 'license' => 'MIT', 'brand' => [] ] ),
		'parts/page/part.json'									=> json_encode( [ 'contract' => 'kernel@^2.0', 'tokens' => [ 'radius' => '150%' ] ] ),
		'parts/'. $group. '/part.json'					=> json_encode( [ 'contract' => $contract, 'looks' => [ $group. '-wrap' => [ 'cards' => [ 'label' => $words ] ] ] ] ),
		'parts/'. $group. '/looks/'. $group. '-wrap.cards.css'	=> $css,
		'preview.webp'													=> (string) base64_decode( 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==' ),
		'LICENSE.txt'														=> "Probe licence\n",
	];
}

// The css of a look that meets the sister of its component, the component of another group, and a class that nobody brings
$sister = ".duo-wrap--look-cards .duo-col { gap: 0; }\n";
$foreign = ".duo-wrap--look-cards .solo-wrap { gap: 0; }\n";
$nobody = ".duo-wrap--look-cards .nobody-wrap { gap: 0; }\n";

$code = static fn( ?array $problem ): string => (string) ( $problem['code'] ?? '' );

echo "Packages - the feature of the part is switched on\n";

$app = restingSite( true );

check( 'the feature is on and the register holds its components', array_intersect( [ 'duo-wrap', 'duo-col' ], array_keys( \Nino\Components::components( $app ) ) ) === [ 'duo-wrap', 'duo-col' ] );
check( 'a look that meets a sister of its component passes', \Nino\Packages::check( $app, 'theme', restingTheme( $sister ) ) === null );
check( 'a look that meets the class of a component of another group is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $foreign ) ) ) === 'css' );
check( 'a look that meets a class no feature brings is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $nobody ) ) ) === 'css' );

echo "\nPackages - the feature of the part is switched off\n";

$app = restingSite( false );
$feature = \Nino\Features::get( $app, 'duo' );

check( 'the feature is installed, is off and the register holds none of its components', ( $feature['active'] ?? null ) === false && array_intersect( [ 'duo-wrap', 'duo-col' ], array_keys( \Nino\Components::components( $app ) ) ) === [] );
check( 'a look that meets a sister of its component passes', \Nino\Packages::check( $app, 'theme', restingTheme( $sister ) ) === null );
check( 'a look that meets the class of a component of another group is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $foreign ) ) ) === 'css' );
check( 'a look that meets a class no feature brings is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $nobody ) ) ) === 'css' );
check( 'the problem names the class that is foreign', str_contains( (string) ( \Nino\Packages::check( $app, 'theme', restingTheme( $foreign ) )['params'][0] ?? '' ), '.solo-wrap' ) === true );

echo "\nPackages - the feature of the part is not installed\n";

$app = restingSite( false );

check( 'a part of a feature the project does not have rests: a class that no component of the register holds, the sister, passes', \Nino\Packages::check( $app, 'theme', restingTheme( $sister, 'trio@^1.0' ) ) === null );
check( 'the feature trio is not installed', \Nino\Features::get( $app, 'trio' ) === null );
check( 'a class that no feature brings passes as well', \Nino\Packages::check( $app, 'theme', restingTheme( $nobody, 'trio@^1.0' ) ) === null );
check( 'a class a component of another group holds is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $foreign, 'trio@^1.0' ) ) ) === 'css' );
check( 'a class with the prefix of a component of another group is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards .solo-wrap-x { gap: 0; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token no component of the register holds, read and set, passes', \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --trio-gap: 1px; gap: var( --trio-pad ); }\n", 'trio@^1.0', 'trio' ) ) === null );
check( 'a token of a component of another group, read, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { gap: var( --solo-wrap-space ); }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token of a component of another group, set, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --solo-wrap-pad: 1px; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token of the brand, set, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --brand-ink: red; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token of the page, set, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --page-space-4: 1px; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a class of the page is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards .page--look-x { gap: 0; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'url() is refused though the class rests', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards .trio-col { background: url( x.png ); }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );

check( 'a class of the register with a letter behind its name is no class of it and rests: .solo-wrapx passes', \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards .solo-wrapx { gap: 0; }\n", 'trio@^1.0', 'trio' ) ) === null );
check( 'a token of the register with a letter behind its name rests: --solo-wrapx-pad passes', \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --solo-wrapx-pad: 1px; }\n", 'trio@^1.0', 'trio' ) ) === null );

// The sister in part.css, not in a look file
$cssPart = restingTheme( $sister, 'trio@^1.0', 'trio' );
unset( $cssPart['parts/trio/looks/trio-wrap.cards.css'] );
$cssPart['parts/trio/part.json'] = json_encode( [ 'contract' => 'trio@^1.0', 'tokens' => [ 'trio-wrap.gap' => '1px' ] ] );
$cssPart['parts/trio/part.css'] = ".trio-wrap--look-cards .trio-col { gap: 0; }\n";
check( 'a part.css that meets the sister of its component passes while the part rests', \Nino\Packages::check( $app, 'theme', $cssPart ) === null );
$cssPart['parts/trio/part.css'] = ".trio-wrap--look-cards .solo-wrap { gap: 0; }\n";
check( 'a part.css that meets a class of the register is foreign', $code( \Nino\Packages::check( $app, 'theme', $cssPart ) ) === 'css' );

// A stylesheet that is wrong in more places than a list of findings holds does not rest: what is behind the cut is not seen
$flood = '';

for( $at = 0; $at < \Nino\Components::FINDINGS + 20; $at++ )
	$flood .= ".trio-wrap--look-cards .nobody-". $at. " { gap: 0; }\n";

check( 'a stylesheet with more unheld classes than the list holds is refused on its own', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $flood, 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a class of the register behind a flood of unheld classes is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $flood. ".trio-wrap--look-cards .solo-wrap { gap: 0; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'url() behind a flood of unheld classes is refused', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $flood. ".trio-wrap--look-cards { background: url( x.png ); }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token of the brand behind a flood of unheld classes is refused', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $flood. ".trio-wrap--look-cards { --brand-ink: red; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );

// A name as long as a name can be is shown cut in the finding, and is held by what is written
check( 'the feature wide is on and holds a component of '. strlen( $wide ). ' characters', isset( \Nino\Components::components( $app )[$wide] ) === true );
check( 'a class that goes on a long name of the register with a hyphen is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards .". $wide. "-x { gap: 0; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token set that goes on a long name of the register with a hyphen is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { --". $wide. "-gap: 1px; }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );
check( 'a token read that goes on a long name of the register with a hyphen is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".trio-wrap--look-cards { gap: var( --". $wide. "-gap ); }\n", 'trio@^1.0', 'trio' ) ) ) === 'css' );

$claims = restingTheme( $sister, 'trio@^1.0', 'trio' );
$claims['parts/trio/part.json'] = json_encode( [ 'contract' => 'trio@^1.0', 'looks' => [ 'solo-wrap' => [ 'cards' => [ 'label' => [ 'de_DE' => 'Karten', 'en_US' => 'Cards' ] ] ] ] ] );
$claims['parts/trio/looks/solo-wrap.cards.css'] = $sister;
unset( $claims['parts/trio/looks/trio-wrap.cards.css'] );
check( 'a part that claims a component of the register is refused', $code( \Nino\Packages::check( $app, 'theme', $claims ) ) === 'part-claims' );

$bare = restingTheme( $sister, 'trio@^1.0', 'trio' );
$bare['parts/trio/part.json'] = json_encode( [ 'contract' => 'trio@^1.0' ] );
unset( $bare['parts/trio/looks/trio-wrap.cards.css'] );
$bare['parts/trio/part.css'] = ".nobody-wrap { gap: 0; }\n";
check( 'a part that names no component is held to its group: .nobody-wrap is foreign', $code( \Nino\Packages::check( $app, 'theme', $bare ) ) === 'css' );

echo "\nPackages - the feature of the part is off and has a folder of a name that a feature that is on holds\n";

$app = restingSite( false );
$dupSister = ".dup-wrap--look-cards .dup-wrap { gap: 0; }\n";
$dupTaken = ".dup-wrap--look-cards .solo-wrap { gap: 0; }\n";

check( 'the feature dup is off, and solo, which is on, holds the name solo-wrap', ( \Nino\Features::get( $app, 'dup' )['active'] ?? null ) === false && ( \Nino\Components::components( $app )['solo-wrap']['group'] ?? '' ) === 'solo' );
check( 'a look of the part of dup that meets its own component passes', \Nino\Packages::check( $app, 'theme', restingTheme( $dupSister, 'dup@^1.0', 'dup' ) ) === null );
check( 'a look of the part of dup that meets .solo-wrap, a name the register holds, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $dupTaken, 'dup@^1.0', 'dup' ) ) ) === 'css' );

echo "\nPackages - the feature of the part is removed\n";

$app = restingSite( false );
$removed = [];

foreach( [ 'gone', 'dupe' ] as $key )
	$removed[$key] = \Nino\Features::activate( $app, $key ) === true && \Nino\Features::deactivate( $app, $key ) === true && \Nino\Features::remove( $app, $key ) === true;

unset( $app['./nino/features/all'] );

check( 'the features are removed, their folders are gone and their records keep the names of their components', $removed === [ 'gone' => true, 'dupe' => true ] && \Nino\Features::get( $app, 'gone' ) === null
	&& ( $app['/nino/features']['gone']['components'] ?? null ) === [ 'gone-col', 'gone-wrap' ] && ( $app['/nino/features']['dupe']['components'] ?? null ) === [ 'dupe-wrap', 'solo-wrap' ] );

$goneSister = ".gone-wrap--look-cards .gone-col { gap: 0; }\n";
$goneForeign = ".gone-wrap--look-cards .solo-wrap { gap: 0; }\n";
$goneNobody = ".gone-wrap--look-cards .nobody-wrap { gap: 0; }\n";
$dupeTaken = ".dupe-wrap--look-cards .solo-wrap { gap: 0; }\n";

check( 'a look that meets a sister of its component, which the record names, passes', \Nino\Packages::check( $app, 'theme', restingTheme( $goneSister, 'gone@^1.0', 'gone' ) ) === null );
check( 'a look that meets the class of a component of another group is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $goneForeign, 'gone@^1.0', 'gone' ) ) ) === 'css' );
check( 'a look that meets a class no component holds passes: the removed feature rests', \Nino\Packages::check( $app, 'theme', restingTheme( $goneNobody, 'gone@^1.0', 'gone' ) ) === null );
check( 'a look of the part of dupe that meets .solo-wrap, which the record names and the register holds for solo, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $dupeTaken, 'dupe@^1.0', 'dupe' ) ) ) === 'css' );

// A record that says nothing of components, or has entries that are no names, brings no name; the part rests all the same, and what the register holds stays foreign
$ghostSister = ".ghost-wrap--look-cards .ghost-col { gap: 0; }\n";
$version = [ 'version' => '1.0.0', 'settings' => [] ];

foreach( [
	'no names'								=> $version,
	'names that are no list'		=> $version + [ 'components' => 'ghost-col' ],
	'entries that are no names'	=> $version + [ 'components' => [ 7, null, [ 'ghost-col' ], 'Ghost-Col', '../ghost-col', '' ] ],
] as $what => $record ) {

	$app['/nino/features']['ghost'] = $record;
	check( 'a record with '. $what. ' brings no name: the sister rests', \Nino\Packages::check( $app, 'theme', restingTheme( $ghostSister, 'ghost@^1.0', 'ghost' ) ) === null );
	check( 'a record with '. $what. ' brings no name: .solo-wrap, which the register holds, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".ghost-wrap--look-cards .solo-wrap { gap: 0; }\n", 'ghost@^1.0', 'ghost' ) ) ) === 'css' );
}

// A string that is no name of a component is no class of one, though a class is written with an underscore as well
$app['/nino/features']['ghost'] = $version + [ 'components' => [ 'ghost_col', 'Ghost-Col' ] ];
check( 'a record with a string that is no name of a component brings no class: .solo-wrap, which the register holds, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".ghost-wrap--look-cards .solo-wrap { gap: 0; }\n", 'ghost@^1.0', 'ghost' ) ) ) === 'css' );

// A part that names no component, of a feature that is removed: the names its record keeps stand for its group, so a sister the record names rests; the part of a
// feature the project never had has no record, and the group itself is its one component
$bareTheme = static function( string $css, string $key ): array {

	$files = restingTheme( $css, $key. '@^1.0', $key );
	unset( $files['parts/'. $key. '/looks/'. $key. '-wrap.cards.css'] );
	$files['parts/'. $key. '/part.json'] = json_encode( [ 'contract' => $key. '@^1.0' ] );
	$files['parts/'. $key. '/part.css'] = $css;

	return $files;
};

$app['/nino/features']['ghost'] = $version + [ 'components' => [ 'other-col' ] ];
check( 'a part that names no component, of a removed feature, meets a sister its record names: it passes', \Nino\Packages::check( $app, 'theme', $bareTheme( ".other-col { gap: 0; }\n", 'ghost' ) ) === null );
check( 'the same part of a feature the project never had is refused', $code( \Nino\Packages::check( $app, 'theme', $bareTheme( ".other-col { gap: 0; }\n", 'phantom' ) ) ) === 'css' );

$app['/nino/features']['ghost'] = $version + [ 'components' => [ 'other_col' ] ];
check( 'a record entry that is no name of a component brings nothing to a part that names no component', $code( \Nino\Packages::check( $app, 'theme', $bareTheme( ".other_col { gap: 0; }\n", 'ghost' ) ) ) === 'css' );

$app['/nino/features']['ghost'] = $version + [ 'components' => [ 7, 'ghost-col' ] ];
check( 'a record with a name among entries that are none brings the name', \Nino\Packages::check( $app, 'theme', restingTheme( $ghostSister, 'ghost@^1.0', 'ghost' ) ) === null );

ninoDone( $app );
