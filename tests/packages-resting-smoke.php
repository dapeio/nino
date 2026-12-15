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
 *											C. the feature is not installed: the part is held to the components it names
 *											D. the feature is removed: the names of its components that its record keeps rest like the ones of a feature that is off; a
 *											   name the register holds stays foreign, and a record without names, or with entries that are none, brings nothing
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

/**
 *	A project with the feature solo on, and the feature duo on or off, as \Nino\init() registers them
 *
 *	@param		bool			$duo					Whether duo is switched on
 *
 *	@return 	array										$appData
 */
function restingSite( bool $duo ): array {

	$appData = ninoSandbox( 'resting' );
	$appData['/nino/modules'] = $duo === true ? [ '\\Nino\\Modules\\Duo', '\\Nino\\Modules\\Solo' ] : [ '\\Nino\\Modules\\Solo' ];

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

check( 'a part of a feature the project does not have is held to the components it names: the sister is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $sister, 'trio@^1.0' ) ) ) === 'css' );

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
check( 'a look that meets a class no feature brings is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $goneNobody, 'gone@^1.0', 'gone' ) ) ) === 'css' );
check( 'a look of the part of dupe that meets .solo-wrap, which the record names and the register holds for solo, is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $dupeTaken, 'dupe@^1.0', 'dupe' ) ) ) === 'css' );

// A record that says nothing of components, or has entries that are no names, brings nothing: the part is held to the components it names
$ghostSister = ".ghost-wrap--look-cards .ghost-col { gap: 0; }\n";
$version = [ 'version' => '1.0.0', 'settings' => [] ];

foreach( [
	'no names'								=> $version,
	'names that are no list'		=> $version + [ 'components' => 'ghost-col' ],
	'entries that are no names'	=> $version + [ 'components' => [ 7, null, [ 'ghost-col' ], 'Ghost-Col', '../ghost-col', '' ] ],
] as $what => $record ) {

	$app['/nino/features']['ghost'] = $record;
	check( 'a record with '. $what. ' brings nothing: the sister is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( $ghostSister, 'ghost@^1.0', 'ghost' ) ) ) === 'css' );
}

// A string that is no name of a component is no class of one, though a class is written with an underscore as well
$app['/nino/features']['ghost'] = $version + [ 'components' => [ 'ghost_col', 'Ghost-Col' ] ];
check( 'a record with a string that is no name of a component brings no class: .ghost_col is foreign', $code( \Nino\Packages::check( $app, 'theme', restingTheme( ".ghost-wrap--look-cards .ghost_col { gap: 0; }\n", 'ghost@^1.0', 'ghost' ) ) ) === 'css' );

$app['/nino/features']['ghost'] = $version + [ 'components' => [ 7, 'ghost-col' ] ];
check( 'a record with a name among entries that are none brings the name', \Nino\Packages::check( $app, 'theme', restingTheme( $ghostSister, 'ghost@^1.0', 'ghost' ) ) === null );

ninoDone( $app );
