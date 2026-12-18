<?php
declare(strict_types=1);

/**
 *	Nino
 *	features-smoke.php	Contract test for \Nino\Features: discovery below
 *											NINO_FEATURES_DIR, manifest validation, version
 *											constraints, settings with every type, activation with
 *											the install unit applied without overwriting, updates
 *											through the upgrade hook, deactivation, and that whatever
 *											feature directory the checkout carries validates (it ships
 *											none). Runs against tests/fixtures/features; of the
 *											checkout's own features/ it only checks the deny rule
 *											and that any directory there validates.
 *
 *	Usage: php tests/features-smoke.php
 */

// Before the kernel loads: the autoloader and Features::dir() read the
// same constant, so the fixture directory serves the fixture classes too
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/features' );

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'features' );
$sandbox = ninoSandboxDir( $appData );

// The wizard writes the first config.php; here it is written by hand, with
// the two routes a project always has, so the activation's route merge has
// something to keep
$appData['/nino/http/routes'] = [
	'GET://' 				=> [ 'uri' => '/home', 'body' => '[template /templates/page-home]' ],
	'GET://sample'	=> [ 'uri' => '/sample-mine', 'body' => 'the project\'s own' ],
];
\Nino\AppData::writeContentData( $appData, [ '/nino/modules', '/nino/locales/available', '/nino/locales/native', '/nino/http/routes' ] );
ninoWarnings();


function Features_dir_of( string $name ): string { return \Nino\Features::dir(). '/'. $name; }

/** A panel of some module that happens to use the uri a Settings tab would ask for */
class FeaturesSmokeCollider {
	public static function adminPanels( array &$appData ): array { return [ self::class ]; }
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'sample-settings', 'Collider', 90, 'content' ]; }
}

/** A module answering the three feature panels that name a group of their own */
class FeaturesSmokePlacedModule {
	public static function adminPanels( array &$appData ): array { return [ \Nino\Modules\Sample\PlacedStructure::class, \Nino\Modules\Sample\PlacedNowhere::class, \Nino\Modules\Sample\PlacedContent::class ]; }
}

// --- Discovery ---------------------------------------------------------------

echo "Features::all - discovery below NINO_FEATURES_DIR\n";

$all = \Nino\Features::all( $appData );
$warnings = ninoWarnings();

check( 'dir() is the constant', \Nino\Features::dir() === __DIR__. '/fixtures/features' );
check( 'a virtual /features path resolves there too, so a feature can name its own files', \Nino\Filesystem::path( $appData, '/features/Sample/feature.php' ) === __DIR__. '/fixtures/features/Sample/feature.php' );
$listed = [ 'boxy', 'helper', 'old', 'sample' ];
check( 'every readable manifest is listed, sorted by key - the ones below features/, and no module of the kernel is a feature, whether it has a feature.php or not',
	array_keys( $all ) === $listed && glob( dirname( __DIR__ ). '/_nino/Nino/Modules/*/feature.php' ) === [] );
check( 'a directory whose manifest does not validate is skipped with a warning naming it', isset( $all['broken'] ) === false
	&& count( array_filter( $warnings, static fn( string $w ): bool => str_contains( $w, '/Broken/feature.php' ) && str_contains( $w, 'version' ) ) ) === 1 );
check( 'the module class is derived from the directory', $all['sample']['module'] === '\\Nino\\Modules\\Sample' && $all['helper']['module'] === '\\Nino\\Modules\\Helper' );
check( 'the manifest is normalized: every key present', array_keys( $all['helper'] ) === [ 'key', 'dir', 'module', 'name', 'description', 'manual', 'category', 'maturity', 'version', 'nino', 'php', 'requires', 'answers', 'data', 'assets', 'settings', 'page', 'unread', 'active', 'installed', 'update', 'problems' ]
	&& $all['helper']['nino'] === '*' && $all['helper']['requires'] === [] && $all['helper']['settings'] === [] );
check( 'all() carries answers for every feature, the one that is switched off and names its hooks and the ones that name none',
	$all['helper']['active'] === false && $all['helper']['answers'] === [ \Nino\Backup::HOOK, \Nino\Backup::RESTORE_HOOK ] && $all['sample']['answers'] === [] && $all['old']['answers'] === [] );
check( 'nothing is active or recorded on a fresh project', $all['sample']['active'] === false && $all['sample']['installed'] === null && $all['sample']['update'] === false );
check( 'a compatible feature has no problems', $all['sample']['problems'] === [] && $all['helper']['problems'] === [] );
check( 'an incompatible one names every problem: kernel version, extension, missing requirement', count( $all['old']['problems'] ) === 3
	&& str_contains( $all['old']['problems'][0], 'requires Nino ^0.9' ) && str_contains( $all['old']['problems'][1], 'no_such_extension' ) && str_contains( $all['old']['problems'][2], '"nowhere"' ) );
check( 'get() answers one by key, null for an unknown one', \Nino\Features::get( $appData, 'sample' )['key'] === 'sample' && \Nino\Features::get( $appData, 'nope' ) === null );
check( 'all() is read once per request', \Nino\Features::all( $appData ) === $all && ninoWarnings() === [] );

// The reason of a refusal is a sentence of its own, not only a line of the log: the panel lists the directory with it
$rejected = \Nino\Features::rejected( $appData );
check( 'rejected() names the directories whose manifest was refused, in the order of the directory, with the reason and no path', array_keys( $rejected ) === [ 'Broken', 'Elements', 'Twin' ]
	&& $rejected['Broken'] === '"version" must be major.minor.patch' );
check( '...a second directory that claims the key of an earlier one is among them, naming the directory that holds the key', $rejected['Twin'] === 'claims the key "sample" that the directory Sample already holds'
	&& isset( $all['sample'] ) === true && $all['sample']['dir'] === \Nino\Features::dir(). '/Sample' );
check( '...and a directory that is a feature is not among them', isset( $rejected['Sample'] ) === false && ninoWarnings() === [] );
$reason = 'unset';
check( 'manifest() hands the reason back where it refuses, and null where it does not', \Nino\Features::manifest( Features_dir_of( 'Broken' ), $reason ) === null && $reason === '"version" must be major.minor.patch'
	&& is_array( \Nino\Features::manifest( Features_dir_of( 'Sample' ), $reason ) ) && $reason === null );
ninoWarnings();

$active = $appData;
$active['/nino/modules'] = [ 'Nino\\Modules\\Helper' ];
unset( $active['./nino/features/all'] );
check( 'a class listed without its leading separator still counts as active', \Nino\Features::get( $active, 'helper' )['active'] === true );

echo "\n";


// --- Manifest validation -----------------------------------------------------

echo "Features::manifest - what a manifest must say\n";

// The sandbox is a project served from the root of its domain: what a feature test does with an address
// (a redirect) needs no more than ninoSandbox() set up
$redirected = [ '/nino/http/response' => [] ];
\Nino\Http::redirect( $appData, $redirected, '/thanks' );
check( 'a redirect in the sandbox answers its Location with no setup of the test\'s own', $redirected['/nino/http/response']['header']['Location'] === '/thanks' && ( $appData['/nino/dir'] ?? null ) === '' );

// Every rescan of the fixture directory warns about Broken again - drained
// here so the checks below see only their own warnings
ninoWarnings();

$manifestDir = $sandbox. '/manifests';
function writeManifest( string $dir, string $name, mixed $manifest, bool $withClass = true ): string {
	$path = $dir. '/'. $name;
	@mkdir( $path, 0755, true );
	file_put_contents( $path. '/feature.php', '<?php return '. var_export( $manifest, true ). ';' );
	if( $withClass === true )
		file_put_contents( $path. '/'. $name. '.php', '<?php namespace Nino\\Modules { class '. $name. ' {} }' );
	return $path;
}
function manifestFails( string $dir, string $name, mixed $manifest, string $why, bool $withClass = true ): bool {
	$path = writeManifest( $dir, $name, $manifest, $withClass );
	$result = \Nino\Features::manifest( $path );
	$warnings = ninoWarnings();
	return $result === null && count( $warnings ) === 1 && str_contains( $warnings[0], $why );
}

check( 'a minimal manifest is name and version', is_array( \Nino\Features::manifest( writeManifest( $manifestDir, 'Mini', [ 'name' => 'Mini', 'version' => '0.1.0' ] ) ) ) && ninoWarnings() === [] );
check( 'the key defaults to the lowercased directory name', \Nino\Features::manifest( $manifestDir. '/Mini' )['key'] === 'mini' );
check( 'a directory named like a module of the kernel or of the workbench is refused: the autoloader serves that class before a feature\'s, so the name is taken',
	manifestFails( $manifestDir, 'Cache', [ 'name' => 'x', 'version' => '1.0.0' ], 'the directory name is taken: \\Nino\\Modules\\Cache is a module of the kernel' )
	&& manifestFails( $manifestDir, 'Users', [ 'name' => 'x', 'version' => '1.0.0' ], 'the directory name is taken: \\Nino\\Modules\\Users is a module of the workbench' )
	&& is_array( \Nino\Features::manifest( writeManifest( $manifestDir, 'Cachex', [ 'name' => 'x', 'version' => '1.0.0' ] ) ) ) && ninoWarnings() === [] );
check( 'the name of a module of the kernel or of the workbench is taken in every spelling: php does not tell the classes apart, whatever the file system does',
	manifestFails( $manifestDir, 'CACHE', [ 'name' => 'x', 'version' => '1.0.0' ], 'the directory name is taken: \\Nino\\Modules\\CACHE is a module of the kernel' )
	&& manifestFails( $manifestDir, 'USERS', [ 'name' => 'x', 'version' => '1.0.0' ], 'the directory name is taken: \\Nino\\Modules\\USERS is a module of the workbench' )
	&& \Nino\Features::moduleOwner( 'LeGaL' ) === 'the kernel' && \Nino\Features::moduleOwner( 'Basis' ) === null );
check( 'a lowercase directory is refused - it cannot serve a class', manifestFails( $manifestDir, 'lower', [ 'name' => 'x', 'version' => '1.0.0' ], 'directory name' ) );
check( 'a missing class file is refused', manifestFails( $manifestDir, 'NoClass', [ 'name' => 'x', 'version' => '1.0.0' ], 'NoClass.php is missing', false ) );
check( 'a manifest that is not an array is refused', ( static function() use ( $manifestDir ): bool {
	@mkdir( $manifestDir. '/Scalar', 0755, true );
	file_put_contents( $manifestDir. '/Scalar/feature.php', '<?php return "no";' );
	file_put_contents( $manifestDir. '/Scalar/Scalar.php', '<?php' );
	$r = \Nino\Features::manifest( $manifestDir. '/Scalar' );
	return $r === null && str_contains( ninoWarnings()[0] ?? '', 'must return an array' );
} )() );
// A manifest is a php file: one that does not parse or throws is a refusal with its reason, not a fatal of the request
foreach( [ 'Parsing' => [ '<?php return [ \'name\' => ;', 'ParseError', 'with a syntax error' ], 'Throwing' => [ '<?php throw new \\RuntimeException( \'boom\' );', 'RuntimeException: boom (line 1)', 'that throws' ] ] as $name => [ $source, $expected, $kind ] ) {
	@mkdir( $manifestDir. '/'. $name, 0755, true );
	file_put_contents( $manifestDir. '/'. $name. '/feature.php', $source );
	file_put_contents( $manifestDir. '/'. $name. '/'. $name. '.php', '<?php namespace Nino\\Modules { class '. $name. ' {} }' );
	$reason = null;
	$result = \Nino\Features::manifest( $manifestDir. '/'. $name, $reason );
	$warnings = ninoWarnings();
	check( 'a manifest '. $kind. ' when it is included is refused with the kind of error, the message and the line, and warned about once',
		$result === null && str_starts_with( (string) $reason, 'cannot be included: '. $expected ) === true && count( $warnings ) === 1 && str_contains( $warnings[0], $reason ) );
}
check( 'a key that is not a slug is refused', manifestFails( $manifestDir, 'BadKey', [ 'key' => 'Bad Key', 'name' => 'x', 'version' => '1.0.0' ], '"key"' ) );
check( 'a key with a line break at its end is no slug: the warning names the file and "key"', manifestFails( $manifestDir, 'NewlineKey', [ 'key' => "helper\n", 'name' => 'x', 'version' => '1.0.0' ], 'NewlineKey/feature.php: "key"' ) );
check( '...and neither is a version or a category with one', manifestFails( $manifestDir, 'NewlineVersion', [ 'name' => 'x', 'version' => "1.0.0\n" ], 'NewlineVersion/feature.php: "version"' )
	&& manifestFails( $manifestDir, 'NewlineCategory', [ 'name' => 'x', 'version' => '1.0.0', 'category' => "content\n" ], 'NewlineCategory/feature.php: "category"' ) );
check( 'a name is required', manifestFails( $manifestDir, 'NoName', [ 'version' => '1.0.0' ], '"name"' ) );
check( 'a version is major.minor.patch', manifestFails( $manifestDir, 'BadVersion', [ 'name' => 'x', 'version' => '1.0' ], '"version"' ) );
check( 'a pre-release suffix is a version too', \Nino\Features::manifest( writeManifest( $manifestDir, 'Pre', [ 'name' => 'x', 'version' => '1.0.0-beta.2' ] ) )['version'] === '1.0.0-beta.2' );
check( 'a constraint has to be one satisfies() reads', manifestFails( $manifestDir, 'BadNino', [ 'name' => 'x', 'version' => '1.0.0', 'nino' => 'latest' ], '"nino"' ) );
check( 'a module entry may only name the class the directory serves', manifestFails( $manifestDir, 'WrongModule', [ 'name' => 'x', 'version' => '1.0.0', 'module' => '\\Acme\\Other' ], '"module"' )
	&& is_array( \Nino\Features::manifest( writeManifest( $manifestDir, 'RightModule', [ 'name' => 'x', 'version' => '1.0.0', 'module' => 'Nino\\Modules\\RightModule' ] ) ) ) );
/*	Nothing says a manifest's fields are strings - it is a php file
	somebody put in features/. A (string) cast of an array raises "Array to
	string conversion", a level \Nino\Runtime treats as fatal, so the
	reader whose whole job is refusing a bad manifest with a sentence took
	the request down one line before saying what was wrong. manifestFails()
	asserts exactly one warning, which is what makes these fail otherwise	*/
check( 'a field that is an array is refused like any other wrong value, and raises nothing on the way',
	manifestFails( $manifestDir, 'ArrayKey', [ 'key' => [ 'x' ], 'name' => 'x', 'version' => '1.0.0' ], '"key"' )
	&& manifestFails( $manifestDir, 'ArrayVersion', [ 'name' => 'x', 'version' => [ '1.0.0' ] ], '"version"' )
	&& manifestFails( $manifestDir, 'ArrayNino', [ 'name' => 'x', 'version' => '1.0.0', 'nino' => [ '^1.0' ] ], '"nino"' )
	&& manifestFails( $manifestDir, 'ArrayModule', [ 'name' => 'x', 'version' => '1.0.0', 'module' => [ 'x' ] ], '"module"' ) );

check( 'requires lists feature keys, itself left out', manifestFails( $manifestDir, 'BadReq', [ 'name' => 'x', 'version' => '1.0.0', 'requires' => [ 'Not Slug' ] ], '"requires"' )
	&& \Nino\Features::manifest( writeManifest( $manifestDir, 'SelfReq', [ 'name' => 'x', 'version' => '1.0.0', 'requires' => [ 'selfreq', 'a', 'a', 'b' ] ] ) )['requires'] === [ 'a', 'b' ] );
$answersOf = static fn( string $name, mixed $answers ): array|null => \Nino\Features::manifest( writeManifest( $manifestDir, $name, [ 'name' => 'x', 'version' => '1.0.0', 'answers' => $answers ] ) );
check( 'answers lists the hook of the backup and of the restore, each once and in the order written',
	$answersOf( 'Answering', [ \Nino\Backup::RESTORE_HOOK, \Nino\Backup::HOOK, \Nino\Backup::RESTORE_HOOK, \Nino\Backup::HOOK ] )['answers'] === [ \Nino\Backup::RESTORE_HOOK, \Nino\Backup::HOOK ]
	&& $answersOf( 'AnsweringOne', [ \Nino\Backup::HOOK ] )['answers'] === [ \Nino\Backup::HOOK ] && $answersOf( 'AnsweringNone', [] )['answers'] === [] && ninoWarnings() === [] );
check( 'a manifest without answers has none', \Nino\Features::manifest( $manifestDir. '/Mini' )['answers'] === [] );
check( 'answers refuses another hook, a value that is no string and a value that is no list - a single string too, which requires would read as a list of one',
	manifestFails( $manifestDir, 'AnswersOther', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => [ '/nino/admin/other' ] ], '"answers" may list only /nino/admin/backup and /nino/admin/restore' )
	&& manifestFails( $manifestDir, 'AnswersGood', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => [ \Nino\Backup::HOOK, '/nino/admin/other' ] ], '"answers"' )
	&& manifestFails( $manifestDir, 'AnswersInt', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => [ 5 ] ], '"answers"' )
	&& manifestFails( $manifestDir, 'AnswersArray', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => [ [ \Nino\Backup::HOOK ] ] ], '"answers"' )
	&& manifestFails( $manifestDir, 'AnswersString', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => \Nino\Backup::HOOK ], '"answers"' )
	&& manifestFails( $manifestDir, 'AnswersMap', [ 'name' => 'x', 'version' => '1.0.0', 'answers' => [ 'a' => \Nino\Backup::HOOK ] ], '"answers"' ) );
check( 'data paths stay below /data/', manifestFails( $manifestDir, 'BadData', [ 'name' => 'x', 'version' => '1.0.0', 'data' => [ '/config.php' ] ], '"data"' )
	&& manifestFails( $manifestDir, 'DotData', [ 'name' => 'x', 'version' => '1.0.0', 'data' => [ '/data/../config.php' ] ], '"data"' ) );
/*	...and something has to follow it. '/data/' does start with '/data/' and is
	not a path below it - it is the directory itself, and a manifest naming it
	claimed every file this framework keeps there: the throttling counters, the
	catalogue cache, the lock directory. All of them then travelled in every
	backup, and a restore wrote them back	*/
check( '...and the data directory itself is not a path below itself', manifestFails( $manifestDir, 'RootData', [ 'name' => 'x', 'version' => '1.0.0', 'data' => [ '/data/' ] ], '"data"' )
	&& manifestFails( $manifestDir, 'RootData2', [ 'name' => 'x', 'version' => '1.0.0', 'data' => [ '/data//' ] ], '"data"' ) );

// The tokens of the page a feature names are read as the manifest says them; what is wrong with one is for registerPage() to leave out, so that the manifest is
// read and the feature runs without that token. A page that is no map is no manifest
$pageToken = [ 'kind' => 'number', 'label' => [ 'de_DE' => 'Tempo', 'en_US' => 'Pace' ], 'value' => '1', 'min' => 1, 'max' => 8, 'step' => .5 ];
check( 'page keeps the map the manifest names; a manifest that names none has none, and one token that is wrong does not refuse the manifest',
	\Nino\Features::manifest( writeManifest( $manifestDir, 'WithPage', [ 'name' => 'x', 'version' => '1.0.0', 'page' => [ 'pace' => $pageToken, 'wrong' => 'nope' ] ] ) )['page'] === [ 'pace' => $pageToken, 'wrong' => 'nope' ]
	&& \Nino\Features::manifest( $manifestDir. '/Mini' )['page'] === [] && ninoWarnings() === [] );
check( '...but a page that is no map refuses the manifest, with the key in the reason',
	manifestFails( $manifestDir, 'StringPage', [ 'name' => 'x', 'version' => '1.0.0', 'page' => 'pace' ], '"page"' ) );

// The files a manifest puts into the bundles of the site are those of its own
// assets/ directory, and style sheets or scripts: the directory is the
// manifest's own, so that no manifest can name a file of another feature
check( 'assets name the feature\'s own css and js files, in the order listed - a manifest that names none has none', \Nino\Features::manifest( writeManifest( $manifestDir, 'WithAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/WithAssets/assets/b.js', '/features/WithAssets/assets/css/a.css' ] ] ) )['assets'] === [ '/features/WithAssets/assets/b.js', '/features/WithAssets/assets/css/a.css' ]
	&& \Nino\Features::manifest( $manifestDir. '/Mini' )['assets'] === [] && ninoWarnings() === [] );
check( '...a file of another feature is refused, whatever the case of the directory', manifestFails( $manifestDir, 'OtherAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/Sample/assets/sample.css' ] ], '"assets"' )
	&& manifestFails( $manifestDir, 'CaseAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/caseassets/assets/a.css' ] ], '"assets"' ) );
check( '...so is a file that is neither css nor js', manifestFails( $manifestDir, 'PhpAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/PhpAssets/assets/shell.php' ] ], '"assets"' )
	&& manifestFails( $manifestDir, 'BareAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/BareAssets/assets/style' ] ], '"assets"' ) );
check( '...one that climbs out of the directory, or hides', manifestFails( $manifestDir, 'DotAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/DotAssets/assets/sub/../../feature.js' ] ], '"assets"' )
	&& manifestFails( $manifestDir, 'UpAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/UpAssets/assets/../x.js' ] ], '"assets"' )
	&& manifestFails( $manifestDir, 'HiddenAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ '/features/HiddenAssets/assets/.hidden.css' ] ], '"assets"' ) );
check( '...and an entry that is no path at all', manifestFails( $manifestDir, 'ArrayAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ [ '/features/ArrayAssets/assets/a.css' ] ] ], '"assets"' )
	&& manifestFails( $manifestDir, 'TextAssets', [ 'name' => 'x', 'version' => '1.0.0', 'assets' => [ 'a.css' ] ], '"assets"' ) );

// The keys 'components' and 'stacks' of a manifest are not read: the components of a feature are the files of its folder
// components/ (see tests/register-features-smoke.php). A manifest that still has one of them is a manifest all the same, whatever
// the keys hold, and it says so: 'unread', a flag of the manifest as it is read, which the Features panel turns into one sentence
$legacy = static fn( array $keys ): array => [ 'name' => 'x', 'version' => '1.0.0' ] + $keys;
check( 'a manifest with the key components, with the key stacks, with both - whatever they hold, a list or a word or nothing - is read, with no warning, and is marked unread; one without them is not',
	array_filter( [
		[ 'components' => [ 'probe' => [ 'label' => 'Probe', 'source' => 'weird' ] ] ],
		[ 'stacks' => [ 'rows' => [ 'label' => 'Rows', 'grid' => 'yes' ] ] ],
		[ 'components' => [ 'probe' => [ 'label' => 'Probe' ] ], 'stacks' => [ 'rows' => [ 'label' => 'Rows' ] ] ],
		[ 'components' => 'title' ],
		[ 'stacks' => null ],
		[ 'components' => [] ],
	], static function( array $keys ) use ( $manifestDir, $legacy ): bool {
		$read = \Nino\Features::manifest( writeManifest( $manifestDir, 'WithLegacyKeys', $legacy( $keys ) ) );
		return is_array( $read ) === false || $read['unread'] !== true || ninoWarnings() !== [];
	} ) === []
	&& \Nino\Features::manifest( $manifestDir. '/Mini' )['unread'] === false && array_key_exists( 'components', \Nino\Features::manifest( $manifestDir. '/Mini' ) ) === false
	&& array_key_exists( 'stacks', \Nino\Features::manifest( $manifestDir. '/Mini' ) ) === false && ninoWarnings() === [] );
check( 'extensions are names', manifestFails( $manifestDir, 'BadExt', [ 'name' => 'x', 'version' => '1.0.0', 'php' => [ 'ext' => [ 'g d' ] ] ], '"php"' ) );

// The vocabulary is CATEGORIES, the rule is a slug. A feature written for a
// catalogue this kernel predates is filed under a category this kernel has
// never heard of, and has to install anyway - so an unknown slug is kept, and
// only something that is not a slug at all is refused
check( 'a category is optional and defaults to none', \Nino\Features::manifest( $manifestDir. '/Mini' )['category'] === '' );
check( 'one of the published categories is kept', \Nino\Features::manifest( writeManifest( $manifestDir, 'Filed', [ 'name' => 'x', 'version' => '1.0.0', 'category' => 'security' ] ) )['category'] === 'security'
	&& \Nino\Features::CATEGORIES === [ 'content', 'design', 'ui', 'communication', 'marketing', 'security', 'business', 'system' ] );
check( 'and so is one this kernel does not publish - a later catalogue files features under names this one cannot know', \Nino\Features::manifest( writeManifest( $manifestDir, 'Later', [ 'name' => 'x', 'version' => '1.0.0', 'category' => 'commerce' ] ) )['category'] === 'commerce'
	&& ninoWarnings() === [] );
check( 'a category that is not a slug is refused, and the message names the vocabulary', manifestFails( $manifestDir, 'BadCategory', [ 'name' => 'x', 'version' => '1.0.0', 'category' => 'UI Effects' ], '"category"' )
	&& manifestFails( $manifestDir, 'ArrayCategory', [ 'name' => 'x', 'version' => '1.0.0', 'category' => [ 'security' ] ], 'content, design, ui, communication, marketing, security, business, system' ) );
// The panel words every published category in both languages of the workbench: a category without its line is shown as its slug
$categoryWords = [ 'de_DE' => include __DIR__. '/../_admin/Nino/Modules/Features/text/de_DE.php', 'en_US' => include __DIR__. '/../_admin/Nino/Modules/Features/text/en_US.php' ];
check( 'every published category has its line in the two languages of the Features panel, and a word of its own in each', array_filter( $categoryWords, static function( array $words ): bool {
	$lines = array_map( static fn( string $slug ): string => (string) ( $words[ '[[/_admin/features/category/'. $slug. ']]' ] ?? '' ), \Nino\Features::CATEGORIES );
	return in_array( '', $lines, true ) === true || count( array_unique( $lines ) ) !== count( $lines );
} ) === [] );
check( 'design is filed before ui, and the two are two words in each language', array_search( 'design', \Nino\Features::CATEGORIES, true ) !== false
	&& array_search( 'design', \Nino\Features::CATEGORIES, true ) < array_search( 'ui', \Nino\Features::CATEGORIES, true )
	&& array_filter( $categoryWords, static fn( array $words ): bool => trim( (string) ( $words[ '[[/_admin/features/category/design]]' ] ?? '' ) ) === '' || $words[ '[[/_admin/features/category/design]]' ] === ( $words[ '[[/_admin/features/category/ui]]' ] ?? '' ) ) === [] );
// The maturity is free text, a word beside the name: one string or one per
// locale, short, and optional
check( 'a maturity is optional and defaults to none', \Nino\Features::manifest( $manifestDir. '/Mini' )['maturity'] === '' );
check( 'one string is kept, and so is a locale => string map', \Nino\Features::manifest( writeManifest( $manifestDir, 'Tagged', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => 'Beta' ] ) )['maturity'] === 'Beta'
	&& \Nino\Features::manifest( writeManifest( $manifestDir, 'TaggedMap', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => [ 'en_US' => 'Example', 'de_DE' => 'Beispiel' ] ] ) )['maturity'] === [ 'en_US' => 'Example', 'de_DE' => 'Beispiel' ] );
check( 'twenty-four characters are allowed, counted as characters and not as bytes, and not counting the space around them', \Nino\Features::manifest( writeManifest( $manifestDir, 'Long24', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => str_repeat( 'ä', 24 ) ] ) )['maturity'] === str_repeat( 'ä', 24 )
	&& \Nino\Features::manifest( writeManifest( $manifestDir, 'Padded', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => '  '. str_repeat( 'a', 24 ). '  ' ] ) ) !== null );
check( 'one longer, empty or of another type is refused, and the message names the field', manifestFails( $manifestDir, 'LongMaturity', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => str_repeat( 'a', 25 ) ], '"maturity"' )
	&& manifestFails( $manifestDir, 'LongMaturityMap', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => [ 'en_US' => 'ok', 'de_DE' => str_repeat( 'a', 25 ) ] ], '"maturity"' )
	&& manifestFails( $manifestDir, 'IntMaturity', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => 3 ], '"maturity"' )
	&& manifestFails( $manifestDir, 'BlankMaturity', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => '   ' ], '"maturity"' )
	&& manifestFails( $manifestDir, 'MapMaturity', [ 'name' => 'x', 'version' => '1.0.0', 'maturity' => [ 'en_US' => [ 'Beta' ] ] ], '"maturity"' ) );
// The manual: the prose the panel puts at the top of a feature's screen,
// localized like the name and the description, and capped so that what does
// not fit a box in a panel stays a README
check( 'a manual is optional and defaults to nothing', \Nino\Features::manifest( $manifestDir. '/Mini' )['manual'] === '' );
check( 'one string is the manual in every language, a map is one per language', \Nino\Features::manifest( writeManifest( $manifestDir, 'Told', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => 'Put `[told]` where it goes.' ] ) )['manual'] === 'Put `[told]` where it goes.'
	&& \Nino\Features::manifest( writeManifest( $manifestDir, 'Both', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => [ 'en_US' => 'Use it.', 'de_DE' => 'So geht es.' ] ] ) )['manual'] === [ 'en_US' => 'Use it.', 'de_DE' => 'So geht es.' ]
	&& \Nino\Features::localized( \Nino\Features::manifest( $manifestDir. '/Both' )['manual'], 'de_DE' ) === 'So geht es.' );
check( 'a manual that is not a string or a map of them is refused', manifestFails( $manifestDir, 'BadManual', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => [ 'en_US' => 5 ] ], '"manual"' ) );
check( 'and one that would not fit a box in a panel is refused as the README it is', manifestFails( $manifestDir, 'LongManual', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => str_repeat( 'a', 10001 ) ], 'at most 10000 characters' ) );

/*	...and the shape a manual is written in now: a section per kind of thing a
	feature adds, each a handle and one line about it. Prose reads well and is
	the wrong thing here - what a developer does with a feature's manual is
	look something up in it, and every feature answering the same questions in
	the same order is worth more than any one of them answering them well	*/
$sectioned = \Nino\Features::manifest( writeManifest( $manifestDir, 'Carded', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => [
	'shortcodes'	=> [ '[carded]' => [ 'en_US' => 'Draws the card.', 'de_DE' => 'Zeichnet die Karte.' ] ],
	'markup'			=> [ 'data-carded' => 'On anything that should carry one.' ],
	'routes'			=> [],
	'panel'				=> [],
	'callbacks'		=> [],
	'install'			=> [ 'templates/page-carded.tpl' => 'The page it renders.' ],
] ] ) );

check( 'a sectioned manual is read as one', is_array( $sectioned['manual'] ) === true
	&& isset( $sectioned['manual']['shortcodes']['[carded]'] ) === true );

$cards = \Nino\Features::manualSections( $sectioned['manual'], 'de_DE' );

check( 'it resolves into one locale, in the order the panel draws them', array_keys( (array) $cards ) === \Nino\Features::MANUAL_SECTIONS );
check( '...with the handle kept and only the line translated', ( $cards['shortcodes'][0] ?? [] ) === [ 'handle' => '[carded]', 'text' => 'Zeichnet die Karte.' ] );
check( '...a line written as one string being that line in every language', ( $cards['markup'][0]['text'] ?? '' ) === 'On anything that should carry one.' );
check( 'an empty section stays, so the panel can say there is nothing', $cards['routes'] === [] && $cards['panel'] === [] );

/*	An entry written as a plain list item has an integer key and no handle -
	a line that stands on its own, which is what a section like 'markup'
	sometimes needs	*/
$bare = \Nino\Features::manifest( writeManifest( $manifestDir, 'Bare', [ 'name' => 'x', 'version' => '1.0.0', 'manual' => [
	'markup' => [ 'The feature ships no form - build one in the Builder.' ],
] ] ) );

check( 'an entry with no handle is a line of its own', ( \Nino\Features::manualSections( $bare['manual'], 'en_US' )['markup'][0] ?? [] )
	=== [ 'handle' => '', 'text' => 'The feature ships no form - build one in the Builder.' ] );

check( 'a section that is not one is refused, and named', manifestFails( $manifestDir, 'BadSection', [ 'name' => 'x', 'version' => '1.0.0',
	'manual' => [ 'shortcode' => [ '[x]' => 'y' ] ] ], 'not "shortcode"' ) );
check( 'a line that is not a string or a map of them is refused', manifestFails( $manifestDir, 'BadLine', [ 'name' => 'x', 'version' => '1.0.0',
	'manual' => [ 'shortcodes' => [ '[x]' => 5 ] ] ], 'the line must be a string' ) );
check( 'a paragraph where a line belongs is refused', manifestFails( $manifestDir, 'LongLine', [ 'name' => 'x', 'version' => '1.0.0',
	'manual' => [ 'shortcodes' => [ '[x]' => str_repeat( 'a', 1001 ) ] ] ], 'one line, not a paragraph' ) );
check( 'a handle nobody could type is refused', manifestFails( $manifestDir, 'LongHandle', [ 'name' => 'x', 'version' => '1.0.0',
	'manual' => [ 'shortcodes' => [ str_repeat( 'a', 121 ) => 'y' ] ] ], 'a handle is' ) );

// The prose form still reads, so a catalogue written before the sections
// existed keeps working - it is the panel that draws whichever it got
check( 'the older prose form is still a manual', \Nino\Features::manualSections( 'Put `[told]` where it goes.', 'en_US' ) === null
	&& \Nino\Features::manualSections( [ 'en_US' => 'Use it.' ], 'en_US' ) === null );

// Whether a manual says anything at all - what decides if the panel of a feature gets a "?"
check( 'a text with a word in it is something to read, in either form: one string, or a map of them', \Nino\Features::hasManual( 'Put `[told]` where it goes.' ) === true
	&& \Nino\Features::hasManual( [ 'en_US' => 'Use it.', 'de_DE' => '' ] ) === true );
check( 'a sectioned manual with an entry in one section is too, however empty the other five are', \Nino\Features::hasManual( [ 'shortcodes' => [], 'routes' => [ '/x' => 'Serves it.' ] ] ) === true
	&& \Nino\Features::hasManual( [ 'markup' => [ 'A line that stands on its own.' ] ] ) === true );
check( 'nothing is not: no text, blanks, no section with an entry - a feature saying it adds nothing - and no manual at all', \Nino\Features::hasManual( '' ) === false && \Nino\Features::hasManual( " \n " ) === false
	&& \Nino\Features::hasManual( [ 'en_US' => ' ' ] ) === false && \Nino\Features::hasManual( [ 'shortcodes' => [], 'markup' => [] ] ) === false
	&& \Nino\Features::hasManual( [] ) === false && \Nino\Features::hasManual( null ) === false && \Nino\Features::hasManual( 5 ) === false );

/*	Every shipped feature carries the sectioned shape. A schema half a
	catalogue follows is not a schema, and this is the check that keeps it
	from becoming one	*/
$prose = [];

foreach( (array) glob( __DIR__. '/../features/*', GLOB_ONLYDIR ) as $dir ) {

	$feature = \Nino\Features::manifest( $dir );

	if( $feature !== null && ( $feature['manual'] ?? '' ) !== '' && \Nino\Features::manualSections( $feature['manual'], 'en_US' ) === null )
		$prose[] = basename( $dir );
}

if( $prose !== [] )
	echo '        still prose: ', implode( ', ', $prose ), "\n";

check( 'every feature in this checkout writes its manual in sections', $prose === [] );

check( 'a setting needs a known type', manifestFails( $manifestDir, 'BadType', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'color' ] ] ], 'unknown type' ) );
check( 'a setting name is a lowerCamel identifier', manifestFails( $manifestDir, 'BadSetting', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'api-key' => [ 'type' => 'string' ] ] ], 'setting name' ) );
check( 'a select needs options', manifestFails( $manifestDir, 'NoOptions', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'select' ] ] ], '"options"' ) );

// A select whose values are numbers - a page size, a column count - is
// written '12' => '12' like every other option. Php stores a numeric string
// key as an int, so the check for a string key refused the whole manifest
// and the feature vanished from the panel with a message that contradicted
// what its author had written
$numericOptions = \Nino\Features::manifest( writeManifest( $manifestDir, 'NumericOptions', [
	'name' => 'x', 'version' => '1.0.0',
	'settings' => [ 'pageSize' => [ 'type' => 'select', 'options' => [ '12' => 'Zwölf', '24' => 'Vierundzwanzig' ], 'default' => '12' ] ],
] ) );
// The keys come back as ints, because that is what php makes of a numeric
// string key and no amount of casting changes it - what matters is that the
// manifest is read at all and the values are the ones the author wrote
check( 'a select may offer numbers as its values', is_array( $numericOptions ) === true && ninoWarnings() === []
	&& array_map( 'strval', array_keys( $numericOptions['settings']['pageSize']['options'] ?? [] ) ) === [ '12', '24' ] );
check( '...and one of them as its default', ( $numericOptions['settings']['pageSize']['default'] ?? null ) === '12' );
check( 'an option value that is nothing at all is still refused', manifestFails( $manifestDir, 'EmptyOption',
	[ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'select', 'options' => [ '' => 'Nichts' ] ] ] ], '"options"' ) );
check( 'an int bound is an int, and min stays below max', manifestFails( $manifestDir, 'BadMin', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'int', 'min' => '1' ] ] ], '"min"' )
	&& manifestFails( $manifestDir, 'Crossed', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'int', 'min' => 5, 'max' => 1 ] ] ], 'above' ) );
check( 'a pattern is a valid regular expression', manifestFails( $manifestDir, 'BadPattern', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'string', 'pattern' => '/[' ] ] ], '"pattern"' ) );
check( 'a default has to validate against its own schema', manifestFails( $manifestDir, 'BadDefault', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'int', 'max' => 3, 'default' => 9 ] ] ], 'default' ) );
check( 'a secret cannot have a default', manifestFails( $manifestDir, 'SecretDefault', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'secret', 'default' => 'x' ] ] ], 'secret' ) );
check( 'maxlength is bounded by the type', manifestFails( $manifestDir, 'LongMax', [ 'name' => 'x', 'version' => '1.0.0', 'settings' => [ 'a' => [ 'type' => 'string', 'maxlength' => 5000 ] ] ], '"maxlength"' ) );
check( 'a schema comes back normalized', ( static function() use ( $all ): bool {
	$s = $all['sample']['settings'];
	return $s['limit'] === [ 'type' => 'int', 'label' => 'Limit', 'hint' => 'Items per page', 'required' => false, 'min' => 1, 'max' => 50, 'unit' => 'items', 'default' => 10 ]
		&& $s['apiKey'] === [ 'type' => 'secret', 'label' => 'API key', 'hint' => '', 'required' => false, 'maxlength' => 1000 ]
		&& $s['mode']['options']['fast'] === 'Fast' && $s['title']['required'] === true && $s['notes']['maxlength'] === 10000;
} )() );

// The Features panel puts a unit behind the value of a setting, and says it in
// the words of the workbench: Nino.content.getText( '/_admin/common/unit/<unit>' ).
// A unit the workbench has no word for is shown as the manifest wrote it
foreach( [ 'en_US', 'de_DE' ] as $unitLanguage ) {

	$unitFills = (array) require __DIR__. '/../_admin/text/'. $unitLanguage. '.php';

	check( 'the workbench has a word in '. $unitLanguage. ' for each unit a manifest may name', array_filter( [ 'seconds', 'minutes', 'hours', 'days', 'weeks', 'months', 'items', 'uris', 'per-hour', 'percent', 'characters', 'mm' ],
		static fn( string $unit ): bool => is_string( $unitFills[ '[[/_admin/common/unit/'. $unit. ']]'] ?? null ) === false || $unitFills[ '[[/_admin/common/unit/'. $unit. ']]'] === '' ) === [] );
}

echo "\n";


// --- Version constraints -----------------------------------------------------

echo "Features::satisfies - the constraint vocabulary\n";

foreach( [
	[ '^1.0', '1.0.0-beta', true ], [ '^1.0', '1.9.3', true ], [ '^1.0', '2.0.0', false ], [ '^1.2', '1.1.0', false ],
	[ '^0.13', '0.13.5', true ], [ '^0.13', '0.14.0', false ], [ '^0', '0.9.0', true ],
	[ '~1.2', '1.9.0', true ], [ '~1.2', '2.0.0', false ], [ '~1.2.3', '1.2.9', true ], [ '~1.2.3', '1.3.0', false ],
	[ '>=1.0 <2.0', '1.5.0', true ], [ '>=1.0, <2.0', '2.0.0', false ], [ '>1.0.0', '1.0.0', false ], [ '<=1.0', '1.0.0', true ], [ '!=1.0.0', '1.0.0', false ],
	[ '1.0.0', '1.0.0-beta', true ], [ '1.0.0', '1.0.1', false ], [ '1', '1.7.2', true ], [ '1.7', '1.7.2', true ], [ '1.7', '1.8.0', false ],
	[ '2.0 || ^1.0', '1.0.0', true ], [ '2.0 || ^1.0', '3.0.0', false ], [ '*', '9.9.9', true ],
	[ '^1.0', 'nope', false ],
	// An alternative that says nothing used to hold for everything: the
	// parts loop skipped its one empty part and left $holds at the true it
	// started on, so a feature written for a Nino nobody has installed on
	// 1.x without a word
	[ '^9.0 ||', '1.2.0', false ], [ '||', '1.2.0', false ], [ '^9.0 || || ^8.0', '1.2.0', false ],
] as [ $constraint, $version, $expected ] )
	check( str_pad( $constraint, 12 ). ' '. str_pad( $version, 11 ). ' -> '. ( $expected ? 'yes' : 'no' ), \Nino\Features::satisfies( $constraint, $version ) === $expected );
check( 'the default version is the running kernel', \Nino\Features::satisfies( '^'. explode( '.', \Nino\VERSION )[0] ) === true );

// ...and the same shape is refused where a manifest declares it, so it never
// reaches satisfies() from a feature directory at all
check( 'an alternative with nothing in it is not a constraint', \Nino\Features::constraintValid( '^9.0 ||' ) === false
	&& \Nino\Features::constraintValid( '||' ) === false
	&& \Nino\Features::constraintValid( '' ) === false
	&& \Nino\Features::constraintValid( '2.0 || ^1.0' ) === true );
check( 'a manifest declaring one is refused', manifestFails( $manifestDir, 'EmptyAlt', [ 'name' => 'x', 'version' => '1.0.0', 'nino' => '^9.0 ||' ], '"nino"' ) );

echo "\n";


// --- Localized values --------------------------------------------------------

echo "Features::localized\n";

check( 'a string is itself', \Nino\Features::localized( 'Plain', 'de_DE' ) === 'Plain' );
check( 'a map answers the locale asked for', \Nino\Features::localized( [ 'en_US' => 'Sample', 'de_DE' => 'Beispiel' ], 'de_DE' ) === 'Beispiel' );
check( '...falls back to en_US', \Nino\Features::localized( [ 'en_US' => 'Sample', 'de_DE' => 'Beispiel' ], 'fr_FR' ) === 'Sample' );
check( '...then to the first', \Nino\Features::localized( [ 'de_DE' => 'Beispiel' ], 'fr_FR' ) === 'Beispiel' );
check( 'anything else is empty', \Nino\Features::localized( 42, 'de_DE' ) === '' && \Nino\Features::localized( [], 'de_DE' ) === '' );

echo "\n";


// --- Settings ----------------------------------------------------------------

echo "Features::settings / validateSettings / saveSettings\n";

$defaults = \Nino\Features::settings( $appData, 'sample' );
check( 'every declared setting is answered - the default, else the type\'s zero', $defaults === [
	'enabled' => true, 'limit' => 10, 'title' => 'Hello', 'slug' => '', 'notes' => '', 'contact' => '', 'site' => '', 'mode' => 'fast', 'apiKey' => '', 'hosts' => [],
] );
check( 'setting() answers one, with a default for one the schema does not declare', \Nino\Features::setting( $appData, 'sample', 'limit' ) === 10
	&& \Nino\Features::setting( $appData, 'sample', 'nope', 'dflt' ) === 'dflt' && \Nino\Features::setting( $appData, 'unknown', 'x', 7 ) === 7 );
check( 'an unknown feature has no settings', \Nino\Features::settings( $appData, 'nope' ) === [] );

$schema = $all['sample']['settings'];
$v = static fn( array $posted, array $current = [] ): array => \Nino\Features::validateSettings( $schema, $posted, $current );

check( 'a form posts strings and gets the real types back', $v( [ 'enabled' => 'false', 'limit' => '25' ] )['values'] === [ 'enabled' => false, 'limit' => 25 ] );
check( 'a bool takes only its own spellings', $v( [ 'enabled' => 'yes' ] )['errors'] === [ 'enabled' => 'must be true or false' ] && $v( [ 'enabled' => 1 ] )['values']['enabled'] === true );
check( 'an int is a whole number within its bounds', $v( [ 'limit' => '5.5' ] )['errors']['limit'] === 'must be a whole number'
	&& $v( [ 'limit' => 0 ] )['errors']['limit'] === 'must be at least 1' && $v( [ 'limit' => '51' ] )['errors']['limit'] === 'must be at most 50' );
// (int) saturates rather than failing, so a digit string wider than an int
// became PHP_INT_MAX and was stored as if that was what had been asked for.
// A setting without a 'max' kept it; 'limit' has one, so it was refused -
// but named a bound the value had never been anywhere near. An unbounded
// field is the one that showed it, so this asks both
$wide = static fn( string $n ): array => \Nino\Features::validateSettings( [ 'n' => [ 'type' => 'int' ] ], [ 'n' => $n ] );
check( 'a digit string wider than an int is refused, not saturated', $wide( '99999999999999999999999' )['errors'] === [ 'n' => 'must be a whole number' ]
	&& $wide( (string) PHP_INT_MAX. '0' )['errors'] === [ 'n' => 'must be a whole number' ] );
check( '...at the boundary exactly, either way', $wide( (string) PHP_INT_MAX )['values'] === [ 'n' => PHP_INT_MAX ] && $wide( (string) PHP_INT_MIN )['values'] === [ 'n' => PHP_INT_MIN ]
	&& $wide( '9223372036854775808' )['errors'] !== [] && $wide( '-9223372036854775809' )['errors'] !== [] );
check( '...and leading zeros and a signed zero still pass', $wide( '007' )['values'] === [ 'n' => 7 ] && $wide( '-0' )['values'] === [ 'n' => 0 ] );

check( 'a string is trimmed, capped and, when required, not empty', $v( [ 'title' => '  Hi  ' ] )['values']['title'] === 'Hi'
	&& $v( [ 'title' => str_repeat( 'x', 41 ) ] )['errors']['title'] === 'must be at most 40 characters' && $v( [ 'title' => ' ' ] )['errors']['title'] === 'is required' );
check( 'a pattern is enforced, an empty optional value passes it by', $v( [ 'slug' => 'my-slug' ] )['values']['slug'] === 'my-slug'
	&& $v( [ 'slug' => 'My Slug' ] )['errors']['slug'] === 'does not match the required form' && $v( [ 'slug' => '' ] )['values']['slug'] === '' );
check( 'text keeps its lines', $v( [ 'notes' => " a\nb " ] )['values']['notes'] === "a\nb" && $v( [ 'notes' => 5 ] )['errors']['notes'] === 'must be a string' );
check( 'an email is an email', $v( [ 'contact' => 'o\'brien@example.com' ] )['values']['contact'] === 'o\'brien@example.com' && $v( [ 'contact' => 'nope' ] )['errors']['contact'] === 'must be an email address' );
check( 'a url is http(s)', $v( [ 'site' => 'https://example.com/x?y=1' ] )['values']['site'] === 'https://example.com/x?y=1'
	&& $v( [ 'site' => 'ftp://example.com' ] )['errors']['site'] === 'must be an http(s) url' && $v( [ 'site' => 'javascript:alert(1)' ] )['errors']['site'] === 'must be an http(s) url' );
check( 'a select takes one of its options', $v( [ 'mode' => 'safe' ] )['values']['mode'] === 'safe' && $v( [ 'mode' => 'turbo' ] )['errors']['mode'] === 'must be one of the options' && $v( [ 'mode' => 3 ] )['errors']['mode'] === 'must be one of the options' );
check( 'a secret posted empty keeps the current one, posted null clears it', $v( [ 'apiKey' => '' ], [ 'apiKey' => 'old' ] )['values']['apiKey'] === 'old'
	&& $v( [ 'apiKey' => null ], [ 'apiKey' => 'old' ] )['values']['apiKey'] === '' && $v( [ 'apiKey' => 'new' ], [ 'apiKey' => 'old' ] )['values']['apiKey'] === 'new' );
check( 'lines come as a textarea or a list, trimmed and unique', $v( [ 'hosts' => " a.example \n\n b.example \n a.example " ] )['values']['hosts'] === [ 'a.example', 'b.example' ]
	&& $v( [ 'hosts' => [ 'x', 'y' ] ] )['values']['hosts'] === [ 'x', 'y' ] && $v( [ 'hosts' => [ 'x', 3 ] ] )['errors']['hosts'] === 'must be a list of strings' );

/*	A list longer than the cap is refused - and refused without having been
	de-duplicated first. The de-duplication was an in_array() over the list
	built so far, so it walked that list once per posted line, and the cap was
	only looked at once the whole post had been through it: 20 000 lines took
	883 ms of cpu for an answer that was "too long" either way.

	How far the validator walked is told by what it finds on the way: behind the
	line that goes over the cap the list holds what the validator refuses for
	another reason - a thing that is no string, a line longer than a line may be.
	A validator that stops at the cap never meets them and says "too long"; one that
	walks the whole post meets the first of them and says that instead. No clock	*/
$manyLines = [];
for( $i = 0; $i < 20000; $i++ )
	$manyLines[] = 'line number '. $i;

$manyResult	= $v( [ 'hosts' => $manyLines ] );
$behind = $manyLines;
$behind[250] = 5;
$behind[300] = str_repeat( 'x', 100000 );
$behindResult = $v( [ 'hosts' => $behind ] );
$before = $manyLines;
$before[100] = 5;
$beforeResult = $v( [ 'hosts' => $before ] );

check( 'a list longer than the cap is refused', ( $manyResult['errors']['hosts'] ?? '' ) === 'must be at most 200 lines' );
check( '...as soon as it is too long, not after the whole post has been walked and de-duplicated: what stands behind the line that goes over the cap is never met - the answer is "too long", whatever it holds',
	( $behindResult['errors']['hosts'] ?? '' ) === 'must be at most 200 lines' );
check( '...and what stands before it is met: the same list with a thing that is no string among the first hundred lines is refused for that', ( $beforeResult['errors']['hosts'] ?? '' ) === 'must be a list of strings' );
check( 'and a list at the cap is still accepted whole', count( $v( [ 'hosts' => array_slice( $manyLines, 0, 200 ) ] )['values']['hosts'] ?? [] ) === 200 );
check( 'a setting the form did not send keeps its current value, and a stray key is ignored', $v( [ 'limit' => 3, 'stray' => 1 ], [ 'title' => 'Kept', 'stray' => 2 ] )['values'] === [ 'limit' => 3, 'title' => 'Kept' ] );
check( 'every setting is checked before any is accepted', count( $v( [ 'limit' => 'x', 'title' => '', 'mode' => 'z' ] )['errors'] ) === 3 );

$errors = \Nino\Features::saveSettings( $appData, 'sample', [ 'limit' => '7', 'title' => 'Saved', 'apiKey' => 'k-1', 'hosts' => "one\ntwo" ] );
$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'saveSettings validates, then writes the state key once', $errors === [] && $stored['/nino/features']['sample']['settings'] === [ 'limit' => 7, 'title' => 'Saved', 'apiKey' => 'k-1', 'hosts' => [ 'one', 'two' ] ] );
check( 'settings() now answers what was saved, defaults for the rest', \Nino\Features::settings( $appData, 'sample' )['limit'] === 7 && \Nino\Features::settings( $appData, 'sample' )['enabled'] === true );
check( 'a rejected form writes nothing', \Nino\Features::saveSettings( $appData, 'sample', [ 'limit' => '99', 'title' => 'Not' ] ) === [ 'limit' => 'must be at most 50' ]
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['settings']['title'] === 'Saved' );
check( 'a second save keeps the secret when the form sends it empty', \Nino\Features::saveSettings( $appData, 'sample', [ 'apiKey' => '', 'title' => 'Again' ] ) === []
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['settings']['apiKey'] === 'k-1' );
check( 'saving for an unknown feature is refused', \Nino\Features::saveSettings( $appData, 'nope', [] ) === [ '' => 'unknown feature "nope"' ] );
check( 'a stored value that no longer validates falls back to the default', ( static function() use ( $appData ): bool {
	$appData['/nino/features']['sample']['settings']['limit'] = 'corrupt';
	unset( $appData['./nino/features/all'] );
	return \Nino\Features::settings( $appData, 'sample' )['limit'] === 10;
} )() );

// A one-line value holds no control character and no line break; a multi-line type keeps its breaks
$lined = [ "a\nb", "a\rb", "a\tb", "a\0b", "a\u{2028}b", "a\u{0085}b", "a\x80b" ];
$refused = array_filter( $lined, static fn( string $value ): bool => isset( $v( [ 'title' => $value ] )['errors']['title'] ) );
check( 'a string setting refuses a line break and a control character - and bytes that are no text', count( $refused ) === count( $lined ) );
check( '...a text setting keeps its breaks', $v( [ 'notes' => "a\nb\tc" ] )['values']['notes'] === "a\nb\tc" );
check( 'a stored string with a line break is read as an invalid value: the default is answered', ( static function() use ( $appData ): bool {
	$appData['/nino/features']['sample']['settings']['title'] = "two\nlines";
	unset( $appData['./nino/features/all'] );
	return \Nino\Features::settings( $appData, 'sample' )['title'] === 'Hello';
} )() );

echo "\n";


// --- Activation --------------------------------------------------------------

echo "Features::activate - requirements, the unit, the module list, the record\n";

// The project already has a template and a text key the unit also ships
\Nino\Filesystem::forceDir( $appData, '/templates' );
file_put_contents( \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' ), 'mine' );
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/feature/sample/intro/text]]' => 'Meins' ] );

check( 'an unknown feature cannot be activated', \Nino\Features::activate( $appData, 'nope' ) === 'unknown feature "nope"' );
check( 'an incompatible feature is refused with its problems', str_starts_with( (string) \Nino\Features::activate( $appData, 'old' ), 'feature "old" cannot be activated: requires Nino ^0.9' ) );

// ...and a picture place of its own, under a uri the unit names as well
$appData['/nino/html/images'] = [ '/logo' => [ 'label' => 'Logo', 'width' => 300, 'height' => 100, 'filename' => 'logo.png' ] ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );

$result = \Nino\Features::activate( $appData, 'sample' );
$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'activation succeeds', $result === true );
check( 'the required feature was activated first, then the feature itself', $stored['/nino/modules'] === [ '\\Nino\\Modules\\Helper', '\\Nino\\Modules\\Sample' ] && $appData['/nino/modules'] === $stored['/nino/modules'] );
check( 'both versions are recorded, the earlier settings kept', $stored['/nino/features']['helper'] === [ 'version' => '0.1.0', 'settings' => [] ]
	&& $stored['/nino/features']['sample']['version'] === '1.2.0' && $stored['/nino/features']['sample']['settings']['title'] === 'Again' );
check( 'the unit\'s routes are added for the available locales, a key the project holds is left alone', isset( $stored['/nino/http/routes']['GET://sample-de'] ) === true
	&& isset( $stored['/nino/http/routes']['GET://sample-fr'] ) === false && $stored['/nino/http/routes']['GET://sample']['body'] === 'the project\'s own' && isset( $stored['/nino/http/routes']['GET://'] ) === true );
check( 'the live routes go on with the new ones added', $appData['/nino/http/routes']['GET://sample-de']['uri'] === '/beispiel' );
check( 'the unit\'s template is copied only where the project has none', file_get_contents( \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' ) ) === 'mine' );
check( 'the unit\'s text keys are added, an existing key kept', \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/feature/sample/intro/text]]'] === 'Meins'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[[/feature/sample/intro/text]]'] === 'Welcome to the sample.'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/feature/sample/intro/label]]'] === 'Sample label' );
check( 'the unit\'s blacklist and config default are applied', in_array( '/feature/sample/intro/hidden', \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), true ) === true && $stored['/sample/config'] === 'unit-default' );
check( 'the unit\'s picture places are added to the project\'s, one it has under the uri kept, and written to config.php with the rest', $stored['/nino/html/images']['/sample/banner'] === [ 'label' => 'Beispielbanner', 'width' => 800, 'height' => 300, 'filename' => null ]
	&& $stored['/nino/html/images']['/logo']['label'] === 'Logo' && $appData['/nino/html/images'] === $stored['/nino/html/images'] );
check( 'the unit\'s "elements" are added: the type is created, its title in the native language, its sections in both available languages', ( static function() use ( $appData ): bool {
	$privacy = \Nino\Filesystem::getFileContent( $appData, '/elements/privacy.php', [] );
	return ( $privacy['title'] ?? '' ) === 'Datenschutzerklärung' && array_keys( $privacy['*'] ?? [] ) === [ '*', 'sample', 'sample-more' ] && ( $privacy['de_DE']['sample']['title'] ?? '' ) === 'Beispiel' && ( $privacy['en_US']['sample']['title'] ?? '' ) === 'Sample';
} )() );
$privacyAfterActivation = file_get_contents( \Nino\Filesystem::path( $appData, '/elements/privacy.php' ) );
check( 'the registry now knows it as active and current', \Nino\Features::get( $appData, 'sample' )['active'] === true && \Nino\Features::get( $appData, 'sample' )['installed'] === '1.2.0' && \Nino\Features::get( $appData, 'sample' )['update'] === false );
check( 'the module boots on the next request and its shortcode reads its settings', ( static function() use ( $appData ): bool {
	\Nino\Modules::callModules( $appData, 'init' );
	return ( $appData['./helper/booted'] ?? false ) === true && \Nino\Html::renderHtml( $appData, '[sample]' ) === 'Again';
} )() );
check( 'the workbench lists its panel while it is active', isset( \Nino\Admin\Admin::panels( $appData )['sample'] ) === true );

// Whose a shortcode is: read from the class that answers it, so a feature
// that registers its own - from its class or from one below its namespace -
// is found without anybody keeping a list. A closure has the class it was
// written in, and one written outside any class has none
check( 'a shortcode belongs to the feature whose class answers it, a closure included where it was written in that class; a feature that registered none, and an unknown key, have none', ( static function() use ( $appData ): bool {
	\Nino\Modules::callModules( $appData, 'init' );
	\Nino\Html::addShortcode( $appData, 'sample-below', [ \Nino\Modules\Sample\Admin::class, 'perm' ] );
	\Nino\Html::addShortcode( $appData, 'sample-closure', static fn( array &$appData, array $args ): string => '' );
	\Nino\Modules\Sample::addClosureShortcode( $appData );
	\Nino\Html::addShortcode( $appData, 'sample-function', 'strtoupper' );
	\Nino\Html::addShortcode( $appData, 'sample-string', \Nino\Modules\Sample::class. '::doShortcode' );
	\Nino\Html::addShortcode( $appData, 'other', [ new \Nino\Modules\Helper(), 'init' ] );
	return \Nino\Features::shortcodes( $appData, 'sample' ) === [ 'sample', 'sample-below', 'sample-scoped', 'sample-string' ]
		&& \Nino\Features::shortcodes( $appData, 'helper' ) === [ 'other' ] && \Nino\Features::shortcodes( $appData, 'nope' ) === [];
} )() );

// The keys 'components' and 'stacks' of a manifest are not read: a feature that has them goes on as it is, registers nothing
// of them and says so once, as the reason the Features panel shows at its card
echo "Features::componentProblems - the keys components and stacks of a manifest are not read\n";

check( 'the reference feature has neither key and is not marked; the feature whose manifest has both is', $all['sample']['unread'] === false && $all['helper']['unread'] === false && $all['boxy']['unread'] === true
	&& array_key_exists( 'components', $all['boxy'] ) === false && array_key_exists( 'stacks', $all['boxy'] ) === false );

ninoWarnings();
$declared = ninoSandbox( 'components' );
$declared['/nino/dir'] = '';
\Nino\Html::init( $declared );
$declared['/nino/modules'] = [ '\\Nino\\Modules\\Assets', '\\Nino\\Modules\\Sample', '\\Nino\\Modules\\Boxy' ];
\Nino\Features::registerComponents( $declared );
\Nino\Features::registerAssets( $declared );
$declaredSaid = ninoWarnings();
check( 'a listed feature whose manifest has the keys registers nothing of them: no component, no group, nothing said, and the rest of it is as it was - its files are in the bundle',
	\Nino\Components::components( $declared ) === [] && \Nino\Components::groups( $declared ) === [] && $declaredSaid === []
	&& ( $declared['/nino/html/assets']['/.cache/style.css'] ?? [] ) === [ '/features/Sample/assets/sample.css', '/features/Boxy/assets/boxy.css' ] );
check( '...and the Features panel is told once, in one sentence, why - however many of the two keys the manifest has - and nothing for a feature that has neither', count( \Nino\Features::componentProblems( $declared, 'boxy' ) ) === 1
	&& \Nino\Features::componentProblems( $declared, 'sample' ) === [] && \Nino\Features::componentProblems( $declared, 'helper' ) === [] && \Nino\Features::componentProblems( $declared, 'nope' ) === [] );
ninoWarnings();
check( '...the same sentence on every ask, and none for the feature when it is off', \Nino\Features::componentProblems( $declared, 'boxy' ) === \Nino\Features::componentProblems( $declared, 'boxy' )
	&& ( static function() use ( $declared ): bool { $declared['/nino/modules'] = [ '\\Nino\\Modules\\Assets' ]; unset( $declared['./nino/features/all'], $declared['./nino/features/listed'] ); return \Nino\Features::componentProblems( $declared, 'boxy' ) === []; } )() );
check( '...and a feature whose manifest has a key and is switched on boots: the module is called, the features are listed with the key in none of them', ( static function() use ( &$declared ): bool {
	ninoWarnings();
	\Nino\Modules::callModules( $declared, 'init' );
	$said = ninoWarnings();
	return count( array_filter( \Nino\Features::all( $declared ), static fn( array $feature ): bool => array_key_exists( 'components', $feature ) === true || array_key_exists( 'stacks', $feature ) === true ) ) === 0 && $said === [];
} )() );

echo "\n";


// --- The files of a manifest in the two bundles -------------------------------

echo "Features::registerAssets - the files a manifest names go into the two bundles\n";

$bundled = ninoSandbox( 'assets' );
$bundled['/nino/dir'] = '';

\Nino\Features::registerAssets( $bundled );
$bundled['/nino/modules'] = [ '\\Nino\\Modules\\Helper' ];
\Nino\Features::registerAssets( $bundled );
check( 'a feature that is not listed, and one that names no assets, add nothing to the bundles', ( $bundled['/nino/html/assets'] ?? [] ) === [] );

$bundled['/nino/modules'] = [ '\\Nino\\Modules\\Assets', '\\Nino\\Modules\\Sample' ];
\Nino\Features::registerAssets( $bundled );
\Nino\Features::registerAssets( $bundled );
check( 'the css a listed feature names lands in the style bundle and its js in the script bundle, once each however often it is asked', $bundled['/nino/html/assets'] === [
	'/.cache/style.css'	=> [ '/features/Sample/assets/sample.css' ],
	'/.cache/script.js'	=> [ '/features/Sample/assets/sample.js' ],
] );
check( '...and each of them is a file of the feature, below the features directory', array_filter( array_merge( ...array_values( $bundled['/nino/html/assets'] ) ),
	static fn( string $path ): bool => is_file( \Nino\Filesystem::path( $bundled, $path ) ) === false || str_starts_with( \Nino\Filesystem::path( $bundled, $path ), \Nino\Features::dir(). '/Sample/assets/' ) === false ) === [] );

\Nino\Modules\Assets::doShortcode( $bundled, [ '/.cache/style.css' ] );
\Nino\Modules\Assets::doShortcode( $bundled, [ '/.cache/script.js' ] );
check( 'the bundles the Assets module builds carry them: the style bundle the css of the feature, the script bundle its js',
	str_contains( (string) file_get_contents( \Nino\Filesystem::path( $bundled, '/.cache/style.css' ) ), trim( (string) file_get_contents( __DIR__. '/fixtures/features/Sample/assets/sample.css' ) ) ) === true
	&& str_contains( (string) file_get_contents( \Nino\Filesystem::path( $bundled, '/.cache/script.js' ) ), trim( (string) file_get_contents( __DIR__. '/fixtures/features/Sample/assets/sample.js' ) ) ) === true );
\Nino\Filesystem::removeDir( ninoSandboxDir( $bundled ) );

// A boot asks for the listed features twice - the files of the bundles, then the
// components - and a manifest that does not validate is said once, as it was when
// only the components asked
$asked = ninoSandbox( 'assets-asked' );
$asked['/nino/dir'] = '';
\Nino\Html::init( $asked );
$asked['/nino/modules'] = [ '\\Nino\\Modules\\Broken', '\\Nino\\Modules\\Sample' ];
$askedErrors = ninoErrors( function() use ( &$asked ) { \Nino\Features::registerAssets( $asked ); \Nino\Features::registerComponents( $asked ); } );
check( 'a listed manifest that does not validate is said once per boot, though the bundles and the components both ask for it - and the features after it are read all the same', count( $askedErrors ) === 1 && $askedErrors[0][0] === E_USER_WARNING
	&& str_contains( $askedErrors[0][1], '/Broken/feature.php' ) === true && ( $asked['/nino/html/assets']['/.cache/style.css'] ?? [] ) === [ '/features/Sample/assets/sample.css' ] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $asked ) );

// The boot itself, in a process of its own: \Nino\init() over a project whose config.php lists the feature.
// The files of the manifest come after the ones the kernel puts in the bundles and before whatever a module
// adds in its init() - Sample adds one
$bootDir = $sandbox. '/boot';
mkdir( $bootDir. '/private', 0755, true );
file_put_contents( $bootDir. '/private/config.php', '<?php return '. var_export( [
	'/nino/modules'							=> [ '\\Nino\\Modules\\Sample' ],
	'/nino/locales/available'		=> [ 'de_DE', 'en_US' ],
	'/nino/locales/native'			=> 'de_DE',
	'/nino/install/completed'		=> true,
], true ). ';' );
file_put_contents( $bootDir. '/boot.php', '<?php declare(strict_types=1);
define( \'NINO_FEATURES_DIR\', '. var_export( __DIR__. '/fixtures/features', true ). ' );
define( \'NINO_PRIVATE_DIR\', '. var_export( $bootDir. '/private', true ). ' );
require '. var_export( dirname( __DIR__ ). '/_nino/Nino.php', true ). ';
$appData = \\Nino\\init();
echo json_encode( [ $appData[\'/nino/html/assets\'], \\Nino\\Html::shortcodes( $appData ) ] );' );
$booted = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( $bootDir. '/boot.php' ). ' 2>/dev/null' ), true ) ?? [];
check( 'a boot lists the files of an active feature in the two bundles - behind the kernel\'s own, ahead of what its class adds itself, once each - and has its components registered', ( $booted[0]['/.cache/style.css'] ?? [] ) === [ '/_nino/Nino.css', '/features/Sample/assets/sample.css', '/features/Sample/assets/late.css' ]
	&& ( $booted[0]['/.cache/script.js'] ?? [] ) === [ '/_nino/Nino.js', '/features/Sample/assets/sample.js', '/features/Sample/assets/late.js' ] && array_diff( [ 'sample' ], $booted[1] ?? [] ) === [] );

echo "\n";

// --- The order of a bundle ---------------------------------------------------

echo "Html::addAsset - the kernel's files first, what features and modules add next, the project's own last\n";

/*	One order for every bundle of the site, kept by addAsset() wherever a file comes from. The files of the project are
	the ones below /assets/ (private/assets/): theme.css and style.css, and what else a project lists there	*/
$ordered = ninoSandbox( 'assets-order' );
$ordered['/nino/dir'] = '';
$ordered['/nino/html/assets'] = [
	'/.cache/style.css'	=> [ '/_nino/Nino.css', '/assets/theme.css', '/assets/style.css' ],
	'/.cache/script.js'	=> [ '/_nino/Nino.js', '/assets/site.js' ],
	'/.cache/plain.css'	=> [ '/_nino/Nino.css' ],
];
\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/features/First/assets/first.css' );
\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/features/Second/assets/second.css' );
\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/features/First/assets/first.css' );
check( 'a file that is not the project\'s goes in front of the first file of the project, after the files added before it, and a second registration adds nothing',
	$ordered['/nino/html/assets']['/.cache/style.css'] === [ '/_nino/Nino.css', '/features/First/assets/first.css', '/features/Second/assets/second.css', '/assets/theme.css', '/assets/style.css' ] );

\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/assets/extra.css' );
\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/assets/extra.css' );
\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/assets/theme.css' );
check( 'a file of the project is added at the end, once, and one the list holds already keeps its place',
	$ordered['/nino/html/assets']['/.cache/style.css'] === [ '/_nino/Nino.css', '/features/First/assets/first.css', '/features/Second/assets/second.css', '/assets/theme.css', '/assets/style.css', '/assets/extra.css' ] );

\Nino\Html::addAsset( $ordered, '/.cache/style.css', '/features/Third/assets/third.css' );
check( '...and a file added after it still goes in front of all of the project\'s',
	array_slice( $ordered['/nino/html/assets']['/.cache/style.css'], 3, 2 ) === [ '/features/Third/assets/third.css', '/assets/theme.css' ] );

\Nino\Html::addAsset( $ordered, '/.cache/script.js', '/features/First/assets/first.js' );
\Nino\Html::addAsset( $ordered, '/.cache/plain.css', '/features/First/assets/first.css' );
\Nino\Html::addAsset( $ordered, '/.cache/plain.css', '/features/Second/assets/second.css' );
\Nino\Html::addAsset( $ordered, '/.cache/new.css', '/features/First/assets/first.css' );
check( 'the script bundle follows the same rule as the style bundle',
	$ordered['/nino/html/assets']['/.cache/script.js'] === [ '/_nino/Nino.js', '/features/First/assets/first.js', '/assets/site.js' ] );
check( 'a bundle with no file of the project gets what is added at the end, in the order of the calls, and a bundle that was not there starts with it',
	$ordered['/nino/html/assets']['/.cache/plain.css'] === [ '/_nino/Nino.css', '/features/First/assets/first.css', '/features/Second/assets/second.css' ]
	&& $ordered['/nino/html/assets']['/.cache/new.css'] === [ '/features/First/assets/first.css' ] );

// The list a project wrote itself is read as it is: a file of a feature that config.php lists behind the project's own stays there
$ordered['/nino/html/assets']['/.cache/mixed.css'] = [ '/assets/a.css', '/features/Own/assets/own.css' ];
\Nino\Html::addAsset( $ordered, '/.cache/mixed.css', '/features/Other/assets/other.css' );
check( 'a list that config.php wrote is never reordered: the new file goes in front of the first file of the project and the rest stays where it was',
	$ordered['/nino/html/assets']['/.cache/mixed.css'] === [ '/features/Other/assets/other.css', '/assets/a.css', '/features/Own/assets/own.css' ] );

// A file of the project in front of the kernel's own: the features go behind the last file of the kernel, not in front of everything
$ordered['/nino/html/assets']['/.cache/lead.css'] = [ '/assets/fonts.css', '/_nino/Nino.css', '/assets/theme.css', '/assets/style.css' ];
\Nino\Html::addAsset( $ordered, '/.cache/lead.css', '/features/First/assets/first.css' );
\Nino\Html::addAsset( $ordered, '/.cache/lead.css', '/features/Second/assets/second.css' );
check( 'a file of the project in front of the kernel\'s own stays there, and what is added goes behind the last file of the kernel, in front of the first file of the project after it',
	$ordered['/nino/html/assets']['/.cache/lead.css'] === [ '/assets/fonts.css', '/_nino/Nino.css', '/features/First/assets/first.css', '/features/Second/assets/second.css', '/assets/theme.css', '/assets/style.css' ] );
$ordered['/nino/html/assets']['/.cache/lead-only.css'] = [ '/assets/fonts.css', '/_nino/Nino.css' ];
\Nino\Html::addAsset( $ordered, '/.cache/lead-only.css', '/features/First/assets/first.css' );
check( '...and with no file of the project behind the kernel\'s it goes to the end',
	$ordered['/nino/html/assets']['/.cache/lead-only.css'] === [ '/assets/fonts.css', '/_nino/Nino.css', '/features/First/assets/first.css' ] );

// The spellings of one file of the project, and the names that only look like its directory
$ordered['/nino/html/assets']['/.cache/spell.css'] = [ '/_nino/Nino.css', '/assets/theme.css' ];
foreach( [ '/private/assets/theme.css', 'assets/theme.css', '//assets/theme.css' ] as $spelling )
	\Nino\Html::addAsset( $ordered, '/.cache/spell.css', $spelling );
check( 'a file of the project under another spelling is the file the list holds already, and stands once',
	$ordered['/nino/html/assets']['/.cache/spell.css'] === [ '/_nino/Nino.css', '/assets/theme.css' ] );
foreach( [ '/private/assets/own.css', 'assets/own2.css', '//assets/own3.css' ] as $spelling )
	\Nino\Html::addAsset( $ordered, '/.cache/spell.css', $spelling );
\Nino\Html::addAsset( $ordered, '/.cache/spell.css', '/features/First/assets/first.css' );
check( '...and under each spelling it is a file of the project: added at the end, with a file of a feature in front of it',
	$ordered['/nino/html/assets']['/.cache/spell.css'] === [ '/_nino/Nino.css', '/features/First/assets/first.css', '/assets/theme.css', '/private/assets/own.css', 'assets/own2.css', '//assets/own3.css' ] );
foreach( [ '/private/assetsx/x.css', '/Assets/y.css' ] as $lookalike )
	\Nino\Html::addAsset( $ordered, '/.cache/spell.css', $lookalike );
check( 'a path that only starts like the directory (a folder assetsx beside it, another case) is no file of the project: it goes in front of the project\'s, not behind',
	array_slice( $ordered['/nino/html/assets']['/.cache/spell.css'], 2, 2 ) === [ '/private/assetsx/x.css', '/Assets/y.css' ] );
$ordered['/nino/html/assets']['/.cache/odd.css'] = [ '/_nino/Nino.css', [ 'nested' ], 7, null, '/assets/theme.css' ];
$odd = ninoErrors( static function() use ( &$ordered ): void { \Nino\Html::addAsset( $ordered, '/.cache/odd.css', '/features/First/assets/first.css' ); } );
check( 'what is no string in a list a person wrote is left out and raises nothing: the file goes between the kernel\'s and the project\'s',
	$ordered['/nino/html/assets']['/.cache/odd.css'] === [ '/_nino/Nino.css', '/features/First/assets/first.css', '/assets/theme.css' ] && $odd === [] );
$ordered['/nino/html/assets']['/.cache/two.css'] = [ '/_nino/Nino.css', '/assets/theme.css', '/_nino/Other.css', '/assets/style.css' ];
\Nino\Html::addAsset( $ordered, '/.cache/two.css', '/features/First/assets/first.css' );
check( '...and with files of the kernel at two places it is the last of them the file goes behind',
	$ordered['/nino/html/assets']['/.cache/two.css'] === [ '/_nino/Nino.css', '/assets/theme.css', '/_nino/Other.css', '/features/First/assets/first.css', '/assets/style.css' ] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $ordered ) );

/*	The boot itself, in a process of its own, over a project whose config.php lists both bundles with the files of the
	project in them, the feature Sample on and its module adding a style sheet and a script in init(). The cascade of the
	site is the bundle that is built, so the check reads the file under .cache: the contents stand in the order of the list	*/
$orderDir = $sandbox. '/order';
mkdir( $orderDir. '/private/assets', 0755, true );
file_put_contents( $orderDir. '/private/assets/theme.css', '/* theme */ .sample-greeting { font-weight: 300; }' );
file_put_contents( $orderDir. '/private/assets/style.css', '/* project */ .sample-greeting { font-weight: 200; }' );
file_put_contents( $orderDir. '/private/assets/site.js', '/* project script */' );
file_put_contents( $orderDir. '/private/config.php', '<?php return '. var_export( [
	'/nino/modules'							=> [ '\\Nino\\Modules\\Assets', '\\Nino\\Modules\\Sample', '\\Nino\\Modules\\Boxy' ],
	'/nino/locales/available'		=> [ 'de_DE', 'en_US' ],
	'/nino/locales/native'			=> 'de_DE',
	'/nino/install/completed'		=> true,
	'/nino/html/assets'					=> [
		'/.cache/style.css'	=> [ '/_nino/Nino.css', '/assets/theme.css', '/assets/style.css' ],
		'/.cache/script.js'	=> [ '/_nino/Nino.js', '/assets/site.js' ],
	],
], true ). ';' );
file_put_contents( $orderDir. '/boot.php', '<?php declare(strict_types=1);
define( \'NINO_FEATURES_DIR\', '. var_export( __DIR__. '/fixtures/features', true ). ' );
define( \'NINO_PRIVATE_DIR\', '. var_export( $orderDir. '/private', true ). ' );
require '. var_export( dirname( __DIR__ ). '/_nino/Nino.php', true ). ';
$appData = \\Nino\\init();
echo json_encode( $appData[\'/nino/html/assets\'] );' );
$ordered = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( $orderDir. '/boot.php' ). ' 2>/dev/null' ), true ) ?? [];
check( 'a boot with the project\'s files in config.php lists the kernel\'s files, then the feature\'s and the module\'s in the order they were added, then the project\'s own in the order of the list - in both bundles, with two features listed in the order of the list',
	( $ordered['/.cache/style.css'] ?? [] ) === [ '/_nino/Nino.css', '/features/Sample/assets/sample.css', '/features/Boxy/assets/boxy.css', '/features/Sample/assets/late.css', '/assets/theme.css', '/assets/style.css' ]
	&& ( $ordered['/.cache/script.js'] ?? [] ) === [ '/_nino/Nino.js', '/features/Sample/assets/sample.js', '/features/Sample/assets/late.js', '/assets/site.js' ] );

// The bundle on disk holds the files in that order: the lists the boot answered, built by the Assets module in a project of its own
$built = ninoSandbox( 'assets-built' );
$built['/nino/dir'] = '';
$built['/nino/html/assets'] = $ordered;
foreach( [ 'theme.css', 'style.css', 'site.js' ] as $projectFile )
	\Nino\Filesystem::putFileContent( $built, '/assets/'. $projectFile, (string) file_get_contents( $orderDir. '/private/assets/'. $projectFile ) );
\Nino\Modules\Assets::doShortcode( $built, [ '/.cache/style.css' ] );
\Nino\Modules\Assets::doShortcode( $built, [ '/.cache/script.js' ] );
$builtStyle	= (string) @file_get_contents( \Nino\Filesystem::path( $built, '/.cache/style.css' ) );
$builtShort	= (string) @file_get_contents( \Nino\Filesystem::path( $built, '/.cache/script.js' ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $built ) );
$where			= static fn( string $bundle, array $needles ): array => array_map( static fn( string $needle ): int|false => strpos( $bundle, $needle ), $needles );
$styleAt		= $where( $builtStyle, [ '.sample-greeting { font-weight: 600; }', '.sample-greeting { font-weight: 700; }', '/* theme */', '/* project */' ] );
$scriptAt		= $where( $builtShort, [ 'data-sample', '// Added to the script bundle', '/* project script */' ] );
check( 'the style bundle built under .cache has the content of the files in that order: the feature, the module, the theme, the project\'s stylesheet',
	in_array( false, $styleAt, true ) === false && $styleAt === array_values( $styleAt ) && $styleAt[0] < $styleAt[1] && $styleAt[1] < $styleAt[2] && $styleAt[2] < $styleAt[3] );
check( '...and the script bundle the feature\'s script, the module\'s, the project\'s',
	in_array( false, $scriptAt, true ) === false && $scriptAt[0] < $scriptAt[1] && $scriptAt[1] < $scriptAt[2] );

/*	A rule of the project with the weight of a rule of a feature wins: the same selector, the same specificity, and the one
	that comes later in the bundle is the one the browser takes. The last declaration of the property for the selector, read
	off the built bundle, is the project's	*/
preg_match_all( '/\.sample-greeting\s*\{\s*font-weight:\s*(\d+)\s*;?\s*\}/', $builtStyle, $greetingWeights );
check( 'of the rules of the same weight for one selector in the built bundle the last is the project\'s own, after the feature\'s and the module\'s and after the theme\'s',
	( $greetingWeights[1] ?? [] ) === [ '600', '700', '300', '200' ] );

echo "\n";

// --- The toolset of a feature ------------------------------------------------

echo "\\Nino\\Feature - the toolset of a feature\n";

$toolset = ninoSandbox( 'toolset' );
$toolset['/nino/dir'] = '';
\Nino\Html::init( $toolset );

/**
 *	One call of the toolset and the errors it raised: [ answer, [ [ level, message ], ... ] ]
 *	- a helper that refuses says so in a warning, and the checks read both
 */
function toolsetCall( array &$appData, callable $run ): array {
	$answer = null;
	$errors = ninoErrors( function() use ( &$appData, $run, &$answer ) { $answer = $run( $appData ); } );
	return [ $answer, $errors ];
}

// template(): the markup a feature keeps in a file of its own
$toolNotice = (string) file_get_contents( __DIR__. '/fixtures/features/Sample/templates/notice.tpl' );
[ $toolMarkup, $toolErrors ] = toolsetCall( $toolset, static fn( array &$appData ): string => \Nino\Feature::template( $appData, '/features/Sample/templates', 'notice' ) );
check( 'template() reads <name>.tpl from the directory it is given, through the virtual path - the final newline gone, every other byte kept', str_ends_with( $toolNotice, "\n" ) === true
	&& $toolMarkup === substr( $toolNotice, 0, -1 ) && $toolMarkup !== '' && $toolErrors === [] );

\Nino\Filesystem::putFileContent( $toolset, '/templates/multi.tpl', "<ul>\n\t<li>[[text]]</li>\n</ul>\n\n" );
\Nino\Filesystem::putFileContent( $toolset, '/templates/empty.tpl', '' );
// Files a name that is no slug would find: one in another directory, one in capitals, one with an underscore
\Nino\Filesystem::putFileContent( $toolset, '/templates/deep/inner.tpl', '<p>inner</p>' );
\Nino\Filesystem::putFileContent( $toolset, '/templates/Page.tpl', '<p>page</p>' );
\Nino\Filesystem::putFileContent( $toolset, '/templates/a_b.tpl', '<p>a_b</p>' );
check( '...only the newlines at the end go: those inside the markup, and its tabs, are the markup', \Nino\Feature::template( $toolset, '/templates', 'multi' ) === "<ul>\n\t<li>[[text]]</li>\n</ul>" );
\Nino\Filesystem::putFileContent( $toolset, '/templates/edges.tpl', "\n  <p>x</p>\t \n" );
check( '...and nothing else: a newline or an indent in front of the markup, a tab or a space in front of the last newline, are the markup too', \Nino\Feature::template( $toolset, '/templates', 'edges' ) === "\n  <p>x</p>\t " );

[ $toolMarkup, $toolErrors ] = toolsetCall( $toolset, static fn( array &$appData ): string => \Nino\Feature::template( $appData, '/features/Sample/templates', 'missing' ) );
check( 'a template that is not there is an empty string and a warning that names its path', $toolMarkup === '' && count( $toolErrors ) === 1 && $toolErrors[0][0] === E_USER_WARNING
	&& str_contains( $toolErrors[0][1], '/features/Sample/templates/missing.tpl' ) === true );
[ $toolMarkup, $toolErrors ] = toolsetCall( $toolset, static fn( array &$appData ): string => \Nino\Feature::template( $appData, '/templates', 'empty' ) );
check( '...as is one that is empty', $toolMarkup === '' && count( $toolErrors ) === 1 && $toolErrors[0][0] === E_USER_WARNING && str_contains( $toolErrors[0][1], '/templates/empty.tpl' ) === true );

$toolRefused = [];
foreach( [ 'deep/inner', 'Page', 'a_b', '../x', 'multi.tpl', '', "multi\n" ] as $toolName ) {
	[ $toolMarkup, $toolErrors ] = toolsetCall( $toolset, static fn( array &$appData ): string => \Nino\Feature::template( $appData, '/templates', $toolName ) );
	if( $toolMarkup !== '' || count( $toolErrors ) !== 1 || $toolErrors[0][0] !== E_USER_WARNING )
		$toolRefused[] = $toolName;
}
check( 'a name that is no slug - a path, a capital, an underscore, an extension, nothing, a trailing newline - is a warning and an empty string, though the file it names is there', $toolRefused === []
	&& \Nino\Filesystem::getFileContent( $toolset, '/templates/deep/inner.tpl', '' ) === '<p>inner</p>' && \Nino\Filesystem::getFileContent( $toolset, '/templates/Page.tpl', '' ) === '<p>page</p>' );
[ $toolMarkup, $toolErrors ] = toolsetCall( $toolset, static fn( array &$appData ): string => \Nino\Feature::template( $appData, '/features/Sample/../Helper', 'notice' ) );
check( 'a directory that climbs out of the features is read as getFileContent() reads it: not at all', $toolMarkup === '' && $toolErrors !== [] );

// classes(): the value of a class attribute, as the arguments of a shortcode give it
check( 'classes() is nothing where there is no class argument, or a blank one', \Nino\Feature::classes( [] ) === '' && \Nino\Feature::classes( [ 'class' => '' ] ) === '' && \Nino\Feature::classes( [ 'class' => " \t " ] ) === '' );
check( '...a space and the classes otherwise, trimmed - the space is what a template\'s attribute is written to take', \Nino\Feature::classes( [ 'class' => '  wide dark ' ] ) === ' wide dark' );
check( '...escaped as the register escapes: a [ is written as &#91;, so that the next pass cannot read a fill or a shortcode in it', \Nino\Feature::classes( [ 'class' => 'a[b' ] ) === ' a&#91;b'
	&& \Nino\Feature::classes( [ 'class' => 'x"y<z' ] ) === ' '. \Nino\Components::escape( 'x"y<z' ) && str_contains( \Nino\Feature::classes( [ 'class' => 'x"y<z' ] ), '"' ) === false );

// flag(): a bare word and a named value, read through the shortcode parser
\Nino\Html::addShortcode( $toolset, 'flagprobe', static fn( array &$appData, array $args ): string => \Nino\Feature::flag( $args, 'block' ) === true ? 'on' : 'off' );
\Nino\Html::addShortcode( $toolset, 'flagdefault', static fn( array &$appData, array $args ): string => \Nino\Feature::flag( $args, 'block', true ) === true ? 'on' : 'off' );
check( 'flag() takes a bare word as on', \Nino\Html::renderHtml( $toolset, '[flagprobe block]' ) === 'on' && \Nino\Html::renderHtml( $toolset, '[flagprobe wide block]' ) === 'on' && \Nino\Html::renderHtml( $toolset, '[flagprobe wide]' ) === 'off' );
check( '...a named value by the words of a bool attribute: yes, on, true and 1 are on, no, off, false and 0 are off',
	array_filter( \Nino\Components::ON, static fn( string $word ): bool => \Nino\Html::renderHtml( $toolset, '[flagprobe block="'. $word. '"]' ) !== 'on' ) === []
	&& array_filter( \Nino\Components::OFF, static fn( string $word ): bool => \Nino\Html::renderHtml( $toolset, '[flagdefault block="'. $word. '"]' ) !== 'off' ) === [] );
check( '...whatever the case of the letters, and with a space around the word', \Nino\Html::renderHtml( $toolset, '[flagdefault block="OFF"]' ) === 'off' && \Nino\Html::renderHtml( $toolset, '[flagprobe block=" Yes "]' ) === 'on' && \Nino\Html::renderHtml( $toolset, '[flagdefault block=" no "]' ) === 'off' );
check( '...any other word, and an argument that is not there, give the default - which is off unless it is asked to be on', \Nino\Html::renderHtml( $toolset, '[flagprobe block="maybe"]' ) === 'off' && \Nino\Html::renderHtml( $toolset, '[flagdefault block="maybe"]' ) === 'on'
	&& \Nino\Html::renderHtml( $toolset, '[flagprobe]' ) === 'off' && \Nino\Html::renderHtml( $toolset, '[flagdefault]' ) === 'on' );
check( '...a value that is no string, too', \Nino\Feature::flag( [ 'block' => [ 'yes' ] ], 'block' ) === false && \Nino\Feature::flag( [ 'block' => [ 'no' ] ], 'block', true ) === true && \Nino\Feature::flag( [ 'block' => true ], 'block' ) === false );

// origin(): the https origin of an address, or nothing a policy could be widened by
check( 'origin() is the scheme and host of an https address, the port kept - and lower case, the scheme read in any case', \Nino\Feature::origin( 'https://player.example.com/embed/7?x=1#t' ) === 'https://player.example.com'
	&& \Nino\Feature::origin( 'https://Player.Example.COM:8443/x' ) === 'https://player.example.com:8443' && \Nino\Feature::origin( 'HTTPS://CDN.Example.com/fonts.css' ) === 'https://cdn.example.com' );
check( '...none for anything but https, an address with credentials, or a host that is not a plain name', array_filter( [
	'http://player.example.com/', 'ftp://player.example.com/', '//player.example.com/', 'player.example.com', 'javascript:alert(1)', '',
	'https://user@player.example.com/', 'https://user:pw@player.example.com/',
	'https://127.0.0.1/', 'https://[::1]/', 'https://0x7f000001/', 'https://example.123/', 'https://*.example.com/', 'https://exa mple.com/',
	'https://-a.example.com/', 'https://a-.example.com/', 'https://bücher.example/', 'https://a.example.com;b.example.com/', "https://player.example.com\n",
], static fn( string $address ): bool => \Nino\Feature::origin( $address ) !== '' ) === [] );

// allowSource() and allowOrigin(): widening the Content-Security-Policy of one response
$toolPolicy = static fn( array $request ): string => (string) ( $request['/nino/http/response']['header']['Content-Security-Policy'] ?? '' );
$toolWith 	= static fn( mixed $policy ): array => [ '/nino/http/response' => [ 'header' => [ 'Content-Security-Policy' => $policy ] ] ];
$toolKernel = $toolPolicy( ninoVisit( $toolset, '/' ) );

$toolOrigin = $toolWith( $toolKernel );
check( 'allowOrigin() widens by the origin of an address - not by the address', \Nino\Feature::allowOrigin( $toolOrigin, 'frame-src', 'https://Player.example.com:8443/embed/7?x=1#t' ) === true
	&& $toolPolicy( $toolOrigin ) === $toolKernel. "; frame-src 'self' https://player.example.com:8443" );
check( '...and an address that is no origin changes nothing, and is not a warning', array_filter( [ 'http://player.example.com/', 'https://user@player.example.com/', 'https://127.0.0.1/', 'not an address', '' ], static function( string $address ) use ( $toolWith, $toolKernel, $toolPolicy ): bool {
	$request = $toolWith( $toolKernel );
	[ $changed, $errors ] = toolsetCall( $request, static fn( array &$request ): bool => \Nino\Feature::allowOrigin( $request, 'frame-src', $address ) );
	return $changed !== false || $errors !== [] || $toolPolicy( $request ) !== $toolKernel;
} ) === [] );

// ...and the way a feature does it: a callback of the response, which has the request in hand
$toolServed = $toolset;
$toolServed['/nino/http/routes'] = [ 'GET://' => [ 'uri' => '/home', 'body' => '' ] ];
\Nino\Callbacks::registerCallback( $toolServed, '/nino/http/response', static function( array &$appData, array &$request ): void {
	\Nino\Feature::allowOrigin( $request, 'frame-src', 'https://player.example.com/embed/7' );
}, 5 );
$toolPage = ninoVisit( $toolServed, '/' );
\Nino\Http::response( $toolServed, $toolPage );
check( 'a callback of the response that widens the policy changes the policy the response goes out with', $toolPolicy( $toolPage ) === $toolKernel. "; frame-src 'self' https://player.example.com" && $toolPage['/nino/http/response']['statusCode'] === 200 );

// count(), spent() and forget(): a counter per client, in a window
$toolClient = '203.0.113.7';
$toolHash = hash( 'sha256', $toolClient );

// A counter is a folder of files, one for each part of the clients (see \Nino\Feature::count()): what a test reads is all of them, and where it writes it
// writes the file of the client it means
$toolEntries = static function( array &$appData, string $name ): array {
	$all = [];
	foreach( glob( \Nino\Filesystem::path( $appData, '/data/.counters/'. $name ). '/*.php' ) ?: [] as $shard )
		$all += (array) include $shard;
	return $all;
};
$toolShard = static function( array &$appData, string $name, string $key ): string {
	$seed = (string) \Nino\Filesystem::getFileContent( $appData, '/data/.counters/seed.php', [] )['seed'];
	return (string) ( new ReflectionMethod( '\Nino\Feature', '_shardPath' ) )->invoke( null, $name, hash( 'sha256', \Nino\Http::clientBucket( $key ) ), $seed );
};
$toolFile = null;

$toolAlong = [];
foreach( [ 'spent', 'count', 'spent', 'count', 'spent', 'count' ] as $toolStep )
	$toolAlong[] = $toolStep === 'count' ? \Nino\Feature::count( $toolset, 'tries', $toolClient, 2, 3600 ) : \Nino\Feature::spent( $toolset, 'tries', $toolClient, 2 );
check( 'at a limit of 2 count() answers true, true, false - and spent(), which counts nothing, false, false, true in between', $toolAlong === [ false, true, false, true, true, false ] );

$toolState = $toolEntries( $toolset, 'tries' );
$toolFile = $toolShard( $toolset, 'tries', $toolClient );
check( 'every try is counted, the refused one too - and the counter holds nothing but the client, under the sha256 of its key', array_keys( $toolState ) === [ $toolHash ] && $toolState[$toolHash]['tries'] === 3 );
check( '...a key of 64 hex characters, and the key itself is in no byte of the file', preg_match( '/^[0-9a-f]{64}$/D', (string) array_key_first( $toolState ) ) === 1 && str_contains( (string) file_get_contents( \Nino\Filesystem::path( $toolset, $toolFile ) ), $toolClient ) === false );
check( '...whose window the first try opened, for the seconds asked', $toolState[$toolHash]['reset'] - time() > 3590 && $toolState[$toolHash]['reset'] - time() <= 3600 );
$toolSoon = time() + 100;
\Nino\Feature::count( $toolset, 'fixed', 'c', 5, 3600 );
\Nino\Filesystem::putFileContent( $toolset, $toolShard( $toolset, 'fixed', 'c' ), [ hash( 'sha256', 'c' ) => [ 'tries' => 1, 'reset' => $toolSoon ] ] );
\Nino\Feature::count( $toolset, 'fixed', 'c', 5, 3600 );
check( '...and a later try inside an open window counts without moving its end', $toolEntries( $toolset, 'fixed' )[ hash( 'sha256', 'c' ) ] === [ 'tries' => 2, 'reset' => $toolSoon ] );
check( 'another client has a budget of its own', \Nino\Feature::count( $toolset, 'tries', '203.0.113.8', 2, 3600 ) === true && \Nino\Feature::spent( $toolset, 'tries', '203.0.113.8', 2 ) === false && \Nino\Feature::spent( $toolset, 'tries', $toolClient, 2 ) === true );
check( 'spent() of a limit of 0 or less is false, whatever has been tried', \Nino\Feature::spent( $toolset, 'tries', $toolClient, 0 ) === false && \Nino\Feature::spent( $toolset, 'tries', $toolClient, -1 ) === false );

// An address is counted as its network: eight addresses of one IPv6 /64 are one client, another /64 and an IPv4 address are others
$toolFolded = [];
foreach( [ 'first', 'second', 'third' ] as $toolStep )
	$toolFolded[] = \Nino\Feature::count( $toolset, 'folded', '2001:db8:1:1::'. dechex( count( $toolFolded ) + 1 ), 2, 3600 );
check( 'the addresses of one /64 share a budget: count() answers true, true, false', $toolFolded === [ true, true, false ] );
check( '...spent() reads it for any other address of the /64', \Nino\Feature::spent( $toolset, 'folded', '2001:db8:1:1:aaaa::1', 2 ) === true && \Nino\Feature::spent( $toolset, 'folded', '2001:db8:1:2::1', 2 ) === false );
check( '...the counter holds one entry for them, under the hash of the /64 key', array_keys( $toolEntries( $toolset, 'folded' ) ) === [ hash( 'sha256', \Nino\Http::clientBucket( '2001:db8:1:1::1' ) ) ] );
$toolOtherNet = \Nino\Feature::count( $toolset, 'folded', '2001:db8:1:2::1', 2, 3600 );
$toolOtherV4 = \Nino\Feature::count( $toolset, 'folded', '198.51.100.7', 2, 3600 );
check( 'another /64 and an IPv4 address have a budget of their own', $toolOtherNet === true && $toolOtherV4 === true );
\Nino\Feature::forget( $toolset, 'folded', '2001:db8:1:1::99' );
$toolSpentAfter = \Nino\Feature::spent( $toolset, 'folded', '2001:db8:1:1::1', 2 );
$toolCountAfter = \Nino\Feature::count( $toolset, 'folded', '2001:db8:1:1::5', 2, 3600 );
check( 'forget() lets the whole /64 go', $toolSpentAfter === false && $toolCountAfter === true );

$toolState = $toolEntries( $toolset, 'tries' );
$toolState[$toolHash]['reset'] = time() - 1;
// Written back is every entry of the client's file and no other: the seed is drawn anew in every run, and in one of 256 the other client
// (203.0.113.8) shares the file - kept to the client alone, that entry went and the check of forget() below was red
\Nino\Filesystem::putFileContent( $toolset, $toolFile, array_intersect_key( $toolState, (array) include \Nino\Filesystem::path( $toolset, $toolFile ) ) );
check( 'a client whose window is over has spent nothing, and its next try opens a new window with a count of one', \Nino\Feature::spent( $toolset, 'tries', $toolClient, 2 ) === false && \Nino\Feature::count( $toolset, 'tries', $toolClient, 2, 3600 ) === true
	&& $toolEntries( $toolset, 'tries' )[$toolHash]['tries'] === 1 );

\Nino\Feature::forget( $toolset, 'tries', $toolClient );
$toolState = $toolEntries( $toolset, 'tries' );
check( 'forget() lets a client go: its entry leaves the counter, the others stay, and its next try opens a window of its own', isset( $toolState[$toolHash] ) === false && isset( $toolState[ hash( 'sha256', '203.0.113.8' ) ] ) === true
	&& \Nino\Feature::count( $toolset, 'tries', $toolClient, 2, 3600 ) === true && $toolEntries( $toolset, 'tries' )[$toolHash]['tries'] === 1 );

$toolPath = \Nino\Filesystem::path( $toolset, $toolFile );
touch( $toolPath, time() - 500 );
clearstatcache();
$toolMtime = filemtime( $toolPath );
\Nino\Feature::forget( $toolset, 'tries', 'nobody-counted-this' );
clearstatcache();
check( 'forget() of a client that has no entry writes nothing', filemtime( $toolPath ) === $toolMtime );
\Nino\Feature::forget( $toolset, 'never-written', $toolClient );
check( '...and makes no file of a counter that was never written', is_dir( \Nino\Filesystem::path( $toolset, '/data/.counters/never-written' ) ) === false );

// Keys that fall into the same file of a counter as another key: what the tests of the files that hold more than one client need
$toolSame = static function( array &$appData, string $name, string $key, int $number ) use ( $toolShard ): array {
	$found = [];
	for( $i = 0; count( $found ) < $number; $i++ )
		if( $toolShard( $appData, $name, 'same-'. $i ) === $toolShard( $appData, $name, $key ) )
			$found[] = 'same-'. $i;
	return $found;
};

\Nino\Feature::count( $toolset, 'prune', 'fresh', 5, 60 );
[ $toolStale, $toolOpen, $toolGone ] = $toolSame( $toolset, 'prune', 'fresh', 3 );
\Nino\Filesystem::putFileContent( $toolset, $toolShard( $toolset, 'prune', 'fresh' ), [
	hash( 'sha256', $toolStale )	=> [ 'tries' => 9, 'reset' => time() - 10 ],
	'junk'												=> 'not an entry',
	hash( 'sha256', $toolOpen )		=> [ 'tries' => 1, 'reset' => time() + 600 ],
	hash( 'sha256', 'fresh' )			=> [ 'tries' => 1, 'reset' => time() + 60 ],
] );
\Nino\Feature::count( $toolset, 'prune', 'fresh', 5, 60 );
check( 'the next write of a file drops every entry whose window is over and whatever is no entry, and keeps those still open', array_keys( $toolEntries( $toolset, 'prune' ) ) === [ hash( 'sha256', $toolOpen ), hash( 'sha256', 'fresh' ) ] );
\Nino\Filesystem::putFileContent( $toolset, $toolShard( $toolset, 'prune', 'fresh' ), [
	hash( 'sha256', $toolStale )	=> [ 'tries' => 9, 'reset' => time() - 10 ],
	hash( 'sha256', $toolOpen )		=> [ 'tries' => 1, 'reset' => time() + 600 ],
	hash( 'sha256', $toolGone )		=> [ 'tries' => 1, 'reset' => time() + 600 ],
] );
\Nino\Feature::forget( $toolset, 'prune', $toolGone );
check( '...and so does forget(), where it writes', array_keys( $toolEntries( $toolset, 'prune' ) ) === [ hash( 'sha256', $toolOpen ) ] );

\Nino\Feature::count( $toolset, 'corrupt', $toolClient, 1, 60 );
\Nino\Filesystem::putFileContent( $toolset, $toolShard( $toolset, 'corrupt', $toolClient ), 'not an array' );
check( 'a counter file that holds anything but an array counts from zero instead of taking the request down', \Nino\Feature::spent( $toolset, 'corrupt', $toolClient, 1 ) === false
	&& \Nino\Feature::count( $toolset, 'corrupt', $toolClient, 1, 60 ) === true && \Nino\Feature::count( $toolset, 'corrupt', $toolClient, 1, 60 ) === false );
check( 'a limit of 0 or less is no limit: always true, and nothing is written', \Nino\Feature::count( $toolset, 'unlimited', $toolClient, 0, 60 ) === true && \Nino\Feature::count( $toolset, 'unlimited', $toolClient, -3, 60 ) === true
	&& \Nino\Feature::spent( $toolset, 'unlimited', $toolClient, 0 ) === false && is_dir( \Nino\Filesystem::path( $toolset, '/data/.counters/unlimited' ) ) === false );

// A directory where the sidecar lock goes: lockFile() cannot open it, which is what a counter on a disk that cannot be written looks like
\Nino\Feature::count( $toolset, 'unlocked-once', $toolClient, 5, 60 );
$toolLock = \Nino\Filesystem::path( $toolset, '/data/.locks' ). '/'. sha1( (string) ( new ReflectionMethod( '\Nino\Filesystem', '_canonicalPath' ) )->invokeArgs( null, [ &$toolset, $toolShard( $toolset, 'locked', $toolClient ) ] ) ). '.lock';
\Nino\Filesystem::forceDir( $toolset, '/data/.locks' );
@mkdir( $toolLock );
check( 'a counter whose lock cannot be taken has no budget to give: false, and nothing is written', \Nino\Feature::count( $toolset, 'locked', $toolClient, 5, 60 ) === false && is_file( \Nino\Filesystem::path( $toolset, $toolShard( $toolset, 'locked', $toolClient ) ) ) === false );
@rmdir( $toolLock );
unset( $toolset['./nino/filesystem/locks'], $toolset['./nino/filesystem/cache'] );
check( '...and counts again once it can', \Nino\Feature::count( $toolset, 'locked', $toolClient, 5, 60 ) === true );

$toolBad = [];
foreach( [ 'Bad Name', '../x', 'a_b', 'x.php', '' ] as $toolName ) {
	[ $toolCounted, $toolCountErrors ] = toolsetCall( $toolset, static fn( array &$appData ): bool => \Nino\Feature::count( $appData, $toolName, 'k', 5, 60 ) );
	[ $toolSpent, $toolSpentErrors ] = toolsetCall( $toolset, static fn( array &$appData ): bool => \Nino\Feature::spent( $appData, $toolName, 'k', 5 ) );
	[ , $toolForgetErrors ] = toolsetCall( $toolset, static function( array &$appData ) use ( $toolName ): void { \Nino\Feature::forget( $appData, $toolName, 'k' ); } );
	if( $toolCounted !== false || $toolSpent !== false || count( $toolCountErrors ) !== 1 || count( $toolSpentErrors ) !== 1 || count( $toolForgetErrors ) !== 1 )
		$toolBad[] = $toolName;
}
check( 'a name that is no slug is no counter: a warning for each of the three, nothing counted - false from count() and spent()', $toolBad === [] );

// shortcode(): register one, unless the register of the components owns the name
$toolPlain = static fn( array &$appData, array $args ): string => 'by the feature';
check( 'shortcode() registers the shortcode where the register owns no such name, and says so', \Nino\Feature::shortcode( $toolset, 'note', $toolPlain ) === true && \Nino\Html::renderHtml( $toolset, '[note]' ) === 'by the feature' );
\Nino\Components::addComponent( $toolset, 'owned', [ 'label' => 'Owned', 'in' => [ 'page' ], 'source' => 'none', 'template' => '<b>by the component</b>' ] );
check( '...and registers nothing where a component of that name is in the register: it says so, and the component renders as it did', \Nino\Feature::shortcode( $toolset, 'owned', $toolPlain ) === false
	&& \Nino\Callbacks::registered( $toolset, '/nino/html/shortcode/owned' ) === [] && \Nino\Html::renderHtml( $toolset, '[owned]' ) === '<b>by the component</b>' );

// slug(): a name made into a word of a url or a file
check( 'slug() lower-cases, writes the letters ascii lacks as its table says, and turns every run of anything else into one hyphen', \Nino\Feature::slug( 'Äpfel & Öl, groß!' ) === 'aepfel-oel-gross'
	&& \Nino\Feature::slug( 'ÄÖÜ Straße É' ) === 'aeoeue-strasse-e' && \Nino\Feature::slug( 'Crème brûlée à la Française' ) === 'creme-brulee-a-la-francaise'
	&& \Nino\Feature::slug( 'Ærøskøbing' ) === 'aeroskobing' && \Nino\Feature::slug( 'Crème brûlée' ) === 'creme-brulee' );
check( '...no hyphen at either end', \Nino\Feature::slug( '  --Hello,  World--  ' ) === 'hello-world' );
check( '...cut at the longest asked for, and never with a hyphen at the end of the cut', \Nino\Feature::slug( 'alpha beta gamma', 6 ) === 'alpha' && \Nino\Feature::slug( 'alpha beta', 10 ) === 'alpha-beta' && \Nino\Feature::slug( 'abcdef', 3 ) === 'abc'
	&& \Nino\Feature::slug( 'abc', 0 ) === '' && strlen( \Nino\Feature::slug( str_repeat( 'wort ', 40 ) ) ) <= 60
	&& \Nino\Feature::slug( str_repeat( 'a', 59 ). ' b' ) === str_repeat( 'a', 59 ) && strlen( \Nino\Feature::slug( str_repeat( 'a', 100 ) ) ) === 60 );
check( '...nothing for a text that holds no letter or digit', \Nino\Feature::slug( '' ) === '' && \Nino\Feature::slug( ' -- !? ' ) === '' && \Nino\Feature::slug( '---' ) === '' );

\Nino\Filesystem::removeDir( ninoSandboxDir( $toolset ) );

echo "\n";


// The manifest key 'data' is documented as "what a backup carries", and until
// Backup::manifest() read it, it was not: only two hardcoded literals for the
// one feature that predates the catalogue were ever carried, so a directory a
// feature owns was silently absent from every backup
\Nino\Filesystem::putFileContent( $appData, '/data/sample.php', [ 'kept' => true ] );
\Nino\Filesystem::putFileContent( $appData, '/data/sample-dir/one.php', [ 1 ] );
\Nino\Filesystem::putFileContent( $appData, '/data/sample-dir/deeper/two.php', [ 2 ] );
$carried = \Nino\Backup::manifest( $appData );
check( 'a backup carries the file an active feature\'s manifest declares under data', in_array( 'data/sample.php', $carried, true ) === true );
check( '...and every file below a directory it declares, at its own relative path', in_array( 'data/sample-dir/one.php', $carried, true ) === true
	&& in_array( 'data/sample-dir/deeper/two.php', $carried, true ) === true );
// Present, not active: deactivation keeps data by contract, so a backup taken
// while the feature is off has to keep it too. It did not, and a restore from
// such a backup left config.php recording an installed version whose data was
// gone - the one state deactivation exists to make impossible
check( '...and carries them just the same while the feature is switched off, because deactivating keeps its data', ( static function( array $appData ): bool {
	\Nino\Features::deactivate( $appData, 'sample' );
	$carried = \Nino\Backup::manifest( $appData );
	return in_array( 'data/sample.php', $carried, true ) === true
		&& in_array( 'data/sample-dir/deeper/two.php', $carried, true ) === true;
} )( $appData ) );

// The trees kept of the templates are tidied away where a feature is switched on, updated or off: they
// are never wrong for being old (the time, the size and the stand of the register are compared), but the
// templates of a feature come and go with it
$treeFile = static fn(): string => \Nino\Filesystem::path( $appData, '/data/cache/trees' ). '/probe.php';
\Nino\Filesystem::putFileContent( $appData, '/data/cache/trees/probe.php', [ 'kept' => true ] );
$treeApp = $appData;
$treeOn = \Nino\Features::activate( $treeApp, 'sample' );
check( 'switching a feature on empties the folder of the trees', $treeOn === true && is_file( $treeFile() ) === false );
\Nino\Filesystem::putFileContent( $appData, '/data/cache/trees/probe.php', [ 'kept' => true ] );
$treeAgain = \Nino\Features::activate( $treeApp, 'sample', [], $treeReport, true );
check( '...and so does the update of one that is on', $treeAgain === true && is_file( $treeFile() ) === false );
\Nino\Filesystem::putFileContent( $appData, '/data/cache/trees/probe.php', [ 'kept' => true ] );
$treeOff = \Nino\Features::deactivate( $treeApp, 'sample' );
check( '...and switching it off', $treeOff === true && is_file( $treeFile() ) === false );
unset( $treeReport, $treeApp );
/*	And what a backup never carries, whatever asks for it. Backup's own
	docblock calls auth-tries.php a transient throttling
	counter rather than data, and they were left out by not being listed -
	which held while the list was literals and stopped holding the moment a
	manifest became a source of paths. A restore is what makes it matter:
	restored auth-tries.php re-locks an account somebody already waited out,
	and restored .locks plants lock files for requests that ended weeks ago.

	Driven with a feature claiming the directory itself, which is what the
	validator above now refuses - so this is the second answer to the same
	question, and the one that does not depend on a manifest being well-formed	*/
\Nino\Filesystem::putFileContent( $appData, '/data/auth-tries.php', [ 'x' => 1 ] );
\Nino\Feature::count( $appData, 'ratelimit', '203.0.113.9', 5, 3600 );
\Nino\Filesystem::putFileContent( $appData, '/data/catalogue.php', [ 'x' => 1 ] );
\Nino\Filesystem::putFileContent( $appData, '/data/mail-status.php', [ 'since' => '2026-01-02 03:04', 'last' => '2026-01-02 03:04', 'count' => 1 ] );
\Nino\Filesystem::forceDir( $appData, '/data/.locks' );
file_put_contents( \Nino\Filesystem::path( $appData, '/data/.locks' ). '/probe.lock', '' );

$greedyAppData = $appData;
$greedyAppData['./nino/features/all'] = [ 'greedy' => [
	'key' => 'greedy', 'dir' => \Nino\Features::dir(). '/Greedy', 'data' => [ '/data/' ],
	'active' => false, 'problems' => [], 'version' => '1.0.0', 'installed' => null, 'module' => '',
] ];
/*	Compared with the slashes collapsed: the old walk spelled these
	'data//auth-tries.php', one slash per trailing one in the claim, so a plain
	in_array() would have passed against it for the spelling rather than for
	the file not being there	*/
$greedy = array_map( static fn( string $name ): string => (string) preg_replace( '#/+#', '/', $name ), \Nino\Backup::manifest( $greedyAppData ) );

check( 'a backup carries no throttling counter, whatever a manifest claims', in_array( 'data/auth-tries.php', $greedy, true ) === false
	&& preg_grep( '#\.counters#', $greedy ) === [] && ninoCounter( $appData, 'ratelimit' ) !== [] );
check( '...nor the catalogue cache, which is fetched again when it is wanted', in_array( 'data/catalogue.php', $greedy, true ) === false );
check( '...nor the record of the last failed mail, which a restore would bring back long after it was fixed', in_array( 'data/mail-status.php', $greedy, true ) === false );
check( '...nor anything hidden, so a restore plants no lock files', array_values( array_filter( $greedy, static fn( string $name ): bool => str_contains( $name, '/.' ) === true ) ) === [] );
check( '...and no entry has a doubled slash from a trailing one somebody wrote', array_values( array_filter( \Nino\Backup::manifest( $greedyAppData ), static fn( string $name ): bool => str_contains( $name, '//' ) === true ) ) === [] );

// ...while what a feature really owns is still carried, which is the half
// this must not break
$ownedAppData = $appData;
$ownedAppData['./nino/features/all'] = [ 'tidy' => [
	'key' => 'tidy', 'dir' => \Nino\Features::dir(). '/Tidy', 'data' => [ '/data/sample-dir/' ],
	'active' => false, 'problems' => [], 'version' => '1.0.0', 'installed' => null, 'module' => '',
] ];
$owned = \Nino\Backup::manifest( $ownedAppData );
check( 'a directory a feature declares is still carried, trailing slash and all', in_array( 'data/sample-dir/one.php', $owned, true ) === true
	&& in_array( 'data/sample-dir/deeper/two.php', $owned, true ) === true );

check( 'its class file sits below NINO_FEATURES_DIR, so the registry puts it into the features group', \Nino\Admin\Admin::panels( $appData )['sample']['group'] === 'features' );
require_once __DIR__. '/fixtures/features/Sample/Admin/Placed.php';
$placed = $appData;
// Asked before the reference feature's own module, so that the order of the
// rail is the weights' and not the order the modules were asked in
array_unshift( $placed['/nino/modules'], 'FeaturesSmokePlacedModule' );

check( 'a feature panel sits in features whatever its nav() names - one of the four groups or a word that is no group - without a warning, and the weights order them there', ( static function() use ( $placed ): bool {
	ninoWarnings();
	$panels = \Nino\Admin\Admin::panels( $placed );
	return ( $panels['sample-placed']['group'] ?? null ) === 'features'
		&& ( $panels['sample-nowhere']['group'] ?? null ) === 'features'
		&& ( $panels['sample-content']['group'] ?? null ) === 'features'
		&& $panels['sample']['group'] === 'features'
		&& array_values( array_intersect( array_keys( $panels ), [ 'sample', 'sample-placed', 'sample-nowhere', 'sample-content' ] ) ) === [ 'sample', 'sample-placed', 'sample-nowhere', 'sample-content' ]
		&& ninoWarnings() === [];
} )() );
check( 'the registry sits it in the rail between the structure and the system panels, in GROUPS order', ( static function() use ( $appData ): bool {
	$order = array_keys( \Nino\Admin\Admin::panels( $appData ) );
	return array_search( 'routes', $order, true ) < array_search( 'sample', $order, true )
		&& array_search( 'sample', $order, true ) < array_search( 'users', $order, true );
} )() );
check( 'the Roles tab offers the panel\'s permission under the features group, the same way it offers a content panel\'s', in_array(
	[ 'perm' => \Nino\Modules\Sample\Admin::MANAGE_PERM, 'label' => '/_admin/nav/sample', 'group' => 'features', 'offered' => true ],
	\Nino\Modules\Users\Admin::permOptions( $appData ),
	true
) === true );
check( 'the Roles tab offers the permission of a feature panel under features, whatever its nav() names - structure here', in_array(
	[ 'perm' => \Nino\Modules\Sample\PlacedStructure::MANAGE_PERM, 'label' => 'Placed', 'group' => 'features', 'offered' => true ],
	\Nino\Modules\Users\Admin::permOptions( $placed ),
	true
) === true );
// The Editor role the wizard writes is every content panel's permission - a
// feature's panel that names 'content' is not one of them, it sits in features
check( '...and one naming content is offered under features too, and is not among the permissions the Editor role starts with', in_array(
	[ 'perm' => \Nino\Modules\Sample\PlacedContent::MANAGE_PERM, 'label' => 'Placed content', 'group' => 'features', 'offered' => true ],
	\Nino\Modules\Users\Admin::permOptions( $placed ),
	true
) === true && in_array( \Nino\Modules\Sample\PlacedContent::MANAGE_PERM, \Nino\Modules\Users\Roles::defaults( $placed )['editor']['perms'], true ) === false );

$again = \Nino\Features::activate( $appData, 'sample' );
check( 'activating again is harmless: nothing changes', $again === true && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === $stored['/nino/modules'] && isset( $appData['./sample/upgraded-from'] ) === false );
check( '...not even in the elements the unit adds: the file is the one the first activation wrote', file_get_contents( \Nino\Filesystem::path( $appData, '/elements/privacy.php' ) ) === $privacyAfterActivation );

/*	...and "nothing changes" now means nothing is done either. Activating
	sample re-applied helper's whole unit every time - every file copied or
	skipped, every text key walked, config.php written - although helper was
	already on and already at the version its own directory carries, which is a
	state an activation has nothing left to do anything about.

	Observable because helper's unit carries a config default: take it away and
	only something that really applies that unit puts it back	*/
unset( $appData['/helper/config'] );
\Nino\AppData::writeContentData( $appData, [ '/helper/config' ] );
check( 'the default helper\'s unit brings is out of the way', isset( $appData['/helper/config'] ) === false );

check( 'activating sample does not re-apply the unit of a requirement that is already on and current', \Nino\Features::activate( $appData, 'sample' ) === true
	&& isset( $appData['/helper/config'] ) === false );

check( '...while activating helper itself applies it, as it always did', \Nino\Features::activate( $appData, 'helper' ) === true
	&& ( $appData['/helper/config'] ?? null ) === 'unit-default' );

/*	A requirement whose record is older than its directory is an update, and
	that one must not be skipped: the activation of anything requiring it is
	exactly where the update gets carried through	*/
$olderRecord = $appData[ \Nino\Features::STATE_KEY ];
$olderRecord['helper']['version'] = '0.0.9';
$appData[ \Nino\Features::STATE_KEY ] = $olderRecord;
unset( $appData['/helper/config'], $appData['./nino/features/all'] );
\Nino\AppData::writeContentData( $appData, [ \Nino\Features::STATE_KEY, '/helper/config' ] );

check( 'a requirement whose record is older than its directory is activated, not skipped', \Nino\Features::activate( $appData, 'sample' ) === true
	&& ( $appData['/helper/config'] ?? null ) === 'unit-default'
	&& ( $appData[ \Nino\Features::STATE_KEY ]['helper']['version'] ?? null ) === '0.1.0' );

echo "\n";


// --- Updates -----------------------------------------------------------------

echo "Features::activate - an update through the upgrade hook\n";

$appData['/nino/features']['sample']['version'] = '0.5.0';
\Nino\AppData::writeContentData( $appData, [ '/nino/features' ] );
unset( $appData['./nino/features/all'] );
check( 'a recorded version behind the manifest reads as an update', \Nino\Features::get( $appData, 'sample' )['update'] === true );

file_put_contents( \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' ), 'edited since' );
$upgraded = \Nino\Features::activate( $appData, 'sample' );
check( 'the module is asked to upgrade from the recorded version, then the new one is recorded', $upgraded === true && $appData['./sample/upgraded-from'] === '0.5.0'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'] === '1.2.0' && \Nino\Features::get( $appData, 'sample' )['update'] === false );
check( 'an update never overwrites what the project edited', file_get_contents( \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' ) ) === 'edited since' );

// ...and neither the elements: an edited section stays, and a section somebody
// deleted for good - which the module that owns the type writes down under
// '/nino/elements/removed' - does not come back with the next update
\Nino\Elements::updateElement( $appData, '/privacy/sample', [ 'title' => 'Mein Beispiel' ], 'de_DE' );
\Nino\Elements::deleteElement( $appData, '/privacy/sample-more', '*' );
$appData[ \Nino\Elements::REMOVED ] = [ 'privacy' => [ 'sample-more' ] ];
$appData['/nino/features']['sample']['version'] = '0.5.0';
\Nino\AppData::writeContentData( $appData, [ '/nino/features' ] );
unset( $appData['./nino/features/all'] );
check( 'an update leaves an edited section and does not bring back a deleted one that was written down', \Nino\Features::activate( $appData, 'sample' ) === true
	&& \Nino\Elements::getElement( $appData, '/privacy/sample', 'de_DE' )['title'] === 'Mein Beispiel' && \Nino\Elements::getElement( $appData, '/privacy/sample-more', 'de_DE' ) === false );
unset( $appData[ \Nino\Elements::REMOVED ] );

$appData['/nino/features']['sample']['version'] = '0.0.1';
\Nino\AppData::writeContentData( $appData, [ '/nino/features' ] );
unset( $appData['./nino/features/all'] );
$refused = \Nino\Features::activate( $appData, 'sample' );
check( 'a refused upgrade leaves the record as it was', $refused === 'feature "sample" refused to upgrade from 0.0.1' && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'] === '0.0.1' );

/*	And an update the request cannot apply at all: the directory was replaced
	while the class was already loaded - Catalogue::install() notes that under
	'./nino/features/replaced' - so the class in memory is the previous
	version's, and the hook activate() would call is the old one. Measured on
	the panel's update of a running feature: the new version was recorded with
	its upgrade() never called, and never to be called	*/
$appData['./nino/features/replaced']['sample'] = true;
$deferred = \Nino\Features::activate( $appData, 'sample' );
check( 'an update of a feature whose previous class is loaded is deferred to a new request, the record untouched', $deferred === 'feature "sample" was replaced in this request while its previous version is loaded - the update is applied by activating it in a new request'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'] === '0.0.1' );
unset( $appData['./nino/features/replaced'] );
$appData['/nino/features']['sample']['version'] = '1.2.0';
\Nino\AppData::writeContentData( $appData, [ '/nino/features' ] );
unset( $appData['./nino/features/all'] );

// The same update arriving while the feature is off. deactivate() keeps
// the recorded version on purpose, and a newer directory placed in the
// meantime leaves a switched-off feature off (the panel's install does).
// activate() used to run the hook only for a feature already on - so on
// exactly this path the record jumped to the new version with the
// migration never run, and no later activation could run it either, the
// old version being gone from the record
check( '(switched off for the next check)', \Nino\Features::deactivate( $appData, 'sample' ) === true );
$appData['/nino/features']['sample']['version'] = '0.5.0';
\Nino\AppData::writeContentData( $appData, [ '/nino/features' ] );
unset( $appData['./nino/features/all'], $appData['./sample/upgraded-from'] );
$fromOff = \Nino\Features::activate( $appData, 'sample' );
check( 'activating a switched-off feature whose directory is newer than its record runs the upgrade hook too', $fromOff === true && ( $appData['./sample/upgraded-from'] ?? null ) === '0.5.0'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'] === '1.2.0' && \Nino\Features::get( $appData, 'sample' )['active'] === true );

/*	And what the hook writes to config.php is still there afterwards.
	activate() read the routes before applyUnit() and before the hook, and
	persisted that copy - so a hook doing an ordinary migration with the
	kernel's own mutate() had its work reverted by the activation that called
	it, in one process, with no second request involved. It needed the unit to
	have a route to add for the write to happen at all, which is why one of
	the unit's own is taken back out first.	*/
$appData['./sample/migrate-routes'] = true;
$appData['/nino/features']['sample']['version'] = '0.5.0';

$strippedRoutes = (array) \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
unset( $strippedRoutes['GET://sample-de'] );
$appData['/nino/http/routes'] = $strippedRoutes;

\Nino\AppData::writeContentData( $appData, [ '/nino/features', '/nino/http/routes' ] );
unset( $appData['./nino/features/all'] );

$migrated			= \Nino\Features::activate( $appData, 'sample' );
$routesAfter	= (array) \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];

check( 'what the upgrade hook wrote to config.php survives the activation that called it', $migrated === true && isset( $routesAfter['GET://sample-migrated'] ) === true );
check( '...and the unit\'s own route arrives in the same write', isset( $routesAfter['GET://sample-de'] ) === true );
check( '...and the project\'s own route is untouched by either', ( $routesAfter['GET://sample']['body'] ?? null ) === 'the project\'s own' );

unset( $appData['./sample/migrate-routes'] );

echo "\n";


// --- Deactivation ------------------------------------------------------------

echo "Features::deactivate\n";

check( 'a feature another active one requires stays on', \Nino\Features::deactivate( $appData, 'helper' ) === 'feature "helper" is required by "sample"' );
check( 'an unknown feature cannot be deactivated', \Nino\Features::deactivate( $appData, 'nope' ) === 'unknown feature "nope"' );

$privacyBeforeOff = file_get_contents( \Nino\Filesystem::path( $appData, '/elements/privacy.php' ) );
$off = \Nino\Features::deactivate( $appData, 'sample' );
$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'deactivation removes the class and nothing else', $off === true && $stored['/nino/modules'] === [ '\\Nino\\Modules\\Helper' ]
	&& $stored['/nino/features']['sample']['settings']['title'] === 'Again' && isset( $stored['/nino/http/routes']['GET://sample-de'] ) === true
	&& is_file( \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' ) ) === true );
check( 'deactivation deletes none of the sections the unit added', file_get_contents( \Nino\Filesystem::path( $appData, '/elements/privacy.php' ) ) === $privacyBeforeOff );
check( 'the registry reads it as inactive, its record kept', \Nino\Features::get( $appData, 'sample' )['active'] === false && \Nino\Features::get( $appData, 'sample' )['installed'] === '1.2.0' );
check( 'the panel is gone with it', isset( \Nino\Admin\Admin::panels( $appData )['sample'] ) === false );
check( 'now the requirement may go too', \Nino\Features::deactivate( $appData, 'helper' ) === true && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === [] );
check( 'deactivating an inactive feature is harmless', \Nino\Features::deactivate( $appData, 'helper' ) === true );
check( 'reactivation finds the settings as they were', \Nino\Features::activate( $appData, 'sample' ) === true && \Nino\Features::settings( $appData, 'sample' )['title'] === 'Again' );

/*	A route that names a feature - one key, or a list of keys - is a page while the feature is on, or every one of the list,
	and no page while one is off or gone: the request is answered as one to an address the project does not have - a
	placeholder above it, the 404 route, the bare 404 - and never with the template of the feature drawn without its
	components	*/
$gatedVisit = static function( array &$appData, string $uri ): array {
	$request = ninoVisit( $appData, $uri );
	\Nino\Http::response( $appData, $request );
	return [ (int) $request['/nino/http/response']['statusCode'], (string) ( $request['/nino/http/response']['body'] ?? '' ), (string) $request['/nino/http/response']['uri'] ];
};
$liveBeforeGate = $appData['/nino/http/routes'];
$modulesBeforeGate = $appData['/nino/modules'];
$appData['/nino/http/routes']['GET://plain'] = [ 'uri' => '/plain', 'body' => 'a page of the project' ];
$appData['/nino/http/routes']['GET://gated'] = [ 'uri' => '/gated', 'body' => 'the page of the feature', 'feature' => 'sample' ];
$appData['/nino/http/routes']['GET://gated/unknown'] = [ 'uri' => '/gated/unknown', 'body' => 'a page of a feature that is not there', 'feature' => 'nope' ];
$appData['/nino/http/routes']['GET://gated/removed'] = [ 'uri' => '/gated/removed', 'body' => 'a page of a feature that was taken away', 'feature' => 'gone' ];
$appData['/nino/http/routes']['GET://gated/both'] = [ 'uri' => '/gated/both', 'body' => 'a page of two features', 'feature' => [ 'sample', 'helper' ] ];
$appData['/nino/http/routes']['GET://gated/one'] = [ 'uri' => '/gated/one', 'body' => 'a page of one feature in a list', 'feature' => [ 'sample' ] ];
$appData['/nino/http/routes']['GET://gated/*'] = [ 'uri' => '/gated-any', 'body' => 'the project\'s own' ];
$appData['/nino/http/routes']['GET://odd-number'] = [ 'uri' => '/odd-number', 'body' => 'a feature that is no key', 'feature' => 7 ];
$appData['/nino/http/routes']['GET://odd-empty'] = [ 'uri' => '/odd-empty', 'body' => 'a feature that is an empty list', 'feature' => [] ];
$appData['/nino/http/routes']['GET://odd-list'] = [ 'uri' => '/odd-list', 'body' => 'a list that holds no string', 'feature' => [ 'sample', 7 ] ];
$appData['/nino/http/routes']['GET://odd-null'] = [ 'uri' => '/odd-null', 'body' => 'a feature that is null', 'feature' => null ];
$appData['/nino/http/routes']['GET://shop/*'] = [ 'uri' => '/shop-any', 'body' => 'the placeholder of the feature', 'feature' => 'sample' ];
$appData['/nino/http/routes']['GET://404'] = [ 'uri' => '/404', 'body' => 'not here', 'statusCode' => 404 ];
unset( $appData['./nino/features/all'] );
check( 'a route with no feature reads no registry', $gatedVisit( $appData, '/plain' ) === [ 200, 'a page of the project', '/plain' ] && isset( $appData['./nino/features/all'] ) === false );
check( 'a route that names a feature that is on is the page', $gatedVisit( $appData, '/gated' ) === [ 200, 'the page of the feature', '/gated' ] );
check( '...a placeholder route that names a feature that is on answers for the paths below it', $gatedVisit( $appData, '/shop/a' ) === [ 200, 'the placeholder of the feature', '/shop-any' ] );
check( '...so is one that names a list of features that are all on', $gatedVisit( $appData, '/gated/both' ) === [ 200, 'a page of two features', '/gated/both' ] && $gatedVisit( $appData, '/gated/one' ) === [ 200, 'a page of one feature in a list', '/gated/one' ] );
check( '...one that names a feature nobody has is no page, and the wildcard above it answers', $gatedVisit( $appData, '/gated/unknown' ) === [ 200, 'the project\'s own', '/gated-any' ] );
$appData['/nino/features']['gone'] = [ 'version' => '1.0.0', 'settings' => [] ];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Gone';
unset( $appData['./nino/features/all'] );
check( '...so is one whose feature was taken away: its record and its class stay, its directory is gone', \Nino\Features::get( $appData, 'gone' ) === null && $gatedVisit( $appData, '/gated/removed' ) === [ 200, 'the project\'s own', '/gated-any' ] );
check( '...and one whose feature is no string is none either: the 404 of the project', $gatedVisit( $appData, '/odd-number' ) === [ 404, 'not here', '/404' ] && $gatedVisit( $appData, '/odd-null' ) === [ 404, 'not here', '/404' ] );
check( '...nor is one whose list is empty or holds a value that is no string', $gatedVisit( $appData, '/odd-empty' ) === [ 404, 'not here', '/404' ] && $gatedVisit( $appData, '/odd-list' ) === [ 404, 'not here', '/404' ] );
$appData['/nino/modules'] = $modulesBeforeGate;
unset( $appData['/nino/features']['gone'], $appData['./nino/features/all'] );
check( '(switched off for the next checks)', \Nino\Features::deactivate( $appData, 'sample' ) === true );
check( 'the page of a feature that is off is the 404 of the project', $gatedVisit( $appData, '/gated' ) === [ 404, 'not here', '/404' ] && \Nino\Http::requestRoute( $appData, '/gated', 'GET' ) === null );
check( '...and a placeholder route of a feature that is off is none: the 404 of the project', $gatedVisit( $appData, '/shop/a' ) === [ 404, 'not here', '/404' ] );
check( '...also in a list: one that is off closes the page while the other is on', \Nino\Features::get( $appData, 'helper' )['active'] === true
	&& $gatedVisit( $appData, '/gated/both' ) === [ 200, 'the project\'s own', '/gated-any' ] && $gatedVisit( $appData, '/gated/one' ) === [ 200, 'the project\'s own', '/gated-any' ] );
unset( $appData['/nino/http/routes']['GET://gated/*'] );
check( '...with no placeholder above it, the 404 of the project', $gatedVisit( $appData, '/gated/both' ) === [ 404, 'not here', '/404' ] );
$appData['/nino/http/routes']['GET://404']['feature'] = 'sample';
check( '...and a 404 route of a feature that is off is none: the 404 of the kernel, with no body', $gatedVisit( $appData, '/gated' ) === [ 404, '', '/404' ] );
$appData['/nino/http/routes'] = $liveBeforeGate;
check( '(switched on for the checks below)', \Nino\Features::activate( $appData, 'sample' ) === true );

echo "\n";


// --- A unit file that cannot be copied ----------------------------------------

echo "Features::activate - a unit file that cannot be copied is a refusal\n";

/*	copyFile() wrote a unit's template with an unchecked file_put_contents(),
	and applyUnit() answered nothing to activate() either way. A target that
	could not be written raised php's own warning - fatal under the framework's
	handler, a 500 with half the unit copied - and under a handler that carries
	on (a project's own, this suite's) the activation went on to list the class
	and record the version: a success with the template missing. The target
	here is a directory where the template has to go, which is what a
	permission or a full disk does, provoked without either	*/
$blockedAppData = ninoSandbox( 'features-blocked' );
$blockedAppData['/nino/http/routes'] = [ 'GET://' => [ 'uri' => '/home', 'body' => '' ] ];
\Nino\AppData::writeContentData( $blockedAppData, [ '/nino/modules', '/nino/locales/available', '/nino/locales/native', '/nino/http/routes' ] );
\Nino\Filesystem::forceDir( $blockedAppData, '/templates/page-sample.tpl' );
ninoWarnings();

$blocked			= \Nino\Features::activate( $blockedAppData, 'sample' );
$blockedStored	= \Nino\Filesystem::getFileContent( $blockedAppData, '/config.php', [] );

check( 'a unit file that cannot be copied refuses the activation, naming the file', $blocked === 'feature "sample" could not be activated: could not copy /templates/page-sample.tpl' );
check( '...and nothing is listed or recorded for it', in_array( '\\Nino\\Modules\\Sample', (array) ( $blockedStored['/nino/modules'] ?? [] ), true ) === false
	&& isset( $blockedStored['/nino/features']['sample'] ) === false );
// The rescan of the fixture directory warns about Broken as always; what
// must not be among the warnings is php's own, which the handler this
// framework runs under ends the request on
check( '...and no engine warning is raised on the way', array_filter( ninoWarnings(), static fn( string $w ): bool => str_contains( $w, 'file_put_contents' ) ) === [] );

\Nino\Filesystem::removeDir( ninoSandboxDir( $blockedAppData ) );

echo "\n";


// --- The unit application both callers share ----------------------------------

echo "Features::applyUnit - overwrite for the wizard, add-only for a feature\n";

$unitDir = $sandbox. '/unit';
@mkdir( $unitDir. '/templates', 0755, true );
@mkdir( $unitDir. '/text', 0755, true );
@mkdir( $unitDir. '/images', 0755, true );
file_put_contents( $unitDir. '/manifest.php', '<?php return '. var_export( [
	'routes'		=> [ 'GET://u' => [ 'uri' => '/u' ] ],
	'templates'	=> [ 'page-u.tpl', 'de_DE' => 'page-u.de_DE.tpl', 'fr_FR' => 'page-u.fr_FR.tpl' ],
	'files'			=> [ 'images' ],
	'blacklist'	=> [ '/u/x' ],
], true ). ';' );
file_put_contents( $unitDir. '/templates/page-u.tpl', 'unit' );
file_put_contents( $unitDir. '/templates/page-u.de_DE.tpl', 'unit de' );
file_put_contents( $unitDir. '/templates/page-u.fr_FR.tpl', 'unit fr' );
file_put_contents( $unitDir. '/images/u.txt', 'unit image' );
file_put_contents( $unitDir. '/text/global.php', '<?php return [ "[[/u/g]]" => "unit" ];' );

file_put_contents( \Nino\Filesystem::path( $appData, '/templates/page-u.tpl' ), 'project' );
\Nino\Filesystem::forceDir( $appData, '/images' );
file_put_contents( \Nino\Filesystem::path( $appData, '/images/u.txt' ), 'project image' );
\Nino\Filesystem::putFileContent( $appData, '/text/global.php', [ '[[/u/g]]' => 'project' ] );

$routes = [ 'GET://u' => [ 'uri' => '/project-u' ] ];
$blacklist = [];
$unitConfig = [];
\Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE' ], $routes, $blacklist, $unitConfig, false );
check( 'add-only: an existing route, template, file and text key stay, what is missing arrives', $routes['GET://u']['uri'] === '/project-u'
	&& file_get_contents( \Nino\Filesystem::path( $appData, '/templates/page-u.tpl' ) ) === 'project' && file_get_contents( \Nino\Filesystem::path( $appData, '/templates/page-u.de_DE.tpl' ) ) === 'unit de'
	&& file_get_contents( \Nino\Filesystem::path( $appData, '/images/u.txt' ) ) === 'project image' && \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/u/g]]'] === 'project' && $blacklist === [ '/u/x' ] );
check( 'a locale-gated template for a locale not asked for is never copied', is_file( \Nino\Filesystem::path( $appData, '/templates/page-u.fr_FR.tpl' ) ) === false );

\Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE' ], $routes, $blacklist, $unitConfig, true );
check( 'overwrite: the unit replaces all of it', $routes['GET://u']['uri'] === '/u'
	&& file_get_contents( \Nino\Filesystem::path( $appData, '/templates/page-u.tpl' ) ) === 'unit' && file_get_contents( \Nino\Filesystem::path( $appData, '/images/u.txt' ) ) === 'unit image'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/u/g]]'] === 'unit' && $blacklist === [ '/u/x', '/u/x' ] );
check( 'a unit without a manifest applies nothing', ( static function() use ( $appData, $sandbox ): bool {
	$r = [ 'a' => 1 ]; $b = []; $c = [];
	\Nino\Features::applyUnit( $appData, $sandbox. '/no-unit', [ 'de_DE' ], $r, $b, $c );
	return $r === [ 'a' => 1 ] && $b === [] && $c === [] && \Nino\Features::readUnitManifest( $sandbox. '/no-unit' ) === null;
} )() );

// The words of a page and the picture places of a unit: read as the manifest says, refused where it is wrong, added where the project has none
// The picture places of a unit: read as the manifest says, refused where it is wrong, added where the project has none
$pu = ninoSandbox( 'unit-pages' );
$puUnit = static function( string $name, array $manifest ) use ( $pu ): string {
	$dir = ninoSandboxDir( $pu ). '/'. $name;
	mkdir( $dir, 0755, true );
	file_put_contents( $dir. '/manifest.php', '<?php return '. var_export( $manifest, true ). ';' );
	return $dir;
};
$puApply = static function( string $name, array $manifest ) use ( &$pu, $puUnit ): string|true {
	$routes = []; $blacklist = []; $config = [];
	return \Nino\Features::applyUnit( $pu, $puUnit( $name, $manifest ), [ 'de_DE', 'en_US' ], $routes, $blacklist, $config, false );
};

$slot = [ 'label' => 'Banner', 'width' => 200, 'height' => 100 ];
$pu['/nino/html/images'] = [ '/mine' => [ 'label' => 'Mine', 'width' => 10, 'height' => 10, 'filename' => null ] ];
$slotRoutes = []; $slotBlacklist = []; $slotConfig = [];
check( 'the picture places of a unit are added to the live ones and handed back as what is new, one the project has under the uri left as it is',
	\Nino\Features::applyUnit( $pu, $puUnit( 'slots', [ 'imageSlots' => [ '/banner' => $slot, '/mine' => $slot ] ] ), [ 'de_DE' ], $slotRoutes, $slotBlacklist, $slotConfig, false ) === true
	&& array_keys( $pu['/nino/html/images'] ) === [ '/mine', '/banner' ] && $pu['/nino/html/images']['/mine']['label'] === 'Mine'
	&& $slotConfig === [ '/nino/html/images' => [ '/banner' => $slot + [ 'filename' => null ] ] ] );
check( '...a place that names a picture the unit did not bring, a place without a size or with a uri that is no uri is refused, each with its uri, and nothing of the unit is added',
	$puApply( 'slot-file', [ 'imageSlots' => [ '/shot' => $slot + [ 'filename' => 'missing.png' ] ] ] ) === 'could not seed image slot /shot'
	&& $puApply( 'slot-size', [ 'imageSlots' => [ '/flat' => [ 'label' => 'x', 'width' => 0, 'height' => 5 ] ] ] ) === 'could not seed image slot /flat'
	&& $puApply( 'slot-uri', [ 'imageSlots' => [ '/Bad Uri' => $slot ] ] ) === 'could not seed image slot /Bad Uri'
	&& $puApply( 'slot-list', [ 'imageSlots' => [ '/odd' => 'x' ] ] ) === 'could not seed image slot /odd'
	&& array_keys( $pu['/nino/html/images'] ) === [ '/mine', '/banner' ] );

// A language the unit has no words of gets its keys - empty - from one it has: the native language's, else English, else the first by its code
$ut = ninoSandbox( 'unit-texts' );
$utUnit = static function( string $name, array $fragments ) use ( $ut ): string {
	$dir = ninoSandboxDir( $ut ). '/'. $name;
	mkdir( $dir. '/text', 0755, true );
	foreach( $fragments as $fragmentName => $fragment )
		file_put_contents( $dir. '/text/'. $fragmentName. '.php', '<?php return '. var_export( $fragment, true ). ';' );
	return $dir;
};
$utRead = static fn( string $locale ): array => \Nino\Filesystem::getFileContent( $ut, '/text/'. $locale. '.php', [] );
$utNative = $utUnit( 'native', [ 'global' => [ '[[/u/g]]' => 'g' ], 'de_DE' => [ '[[/u/a]]' => 'a de', '[[/u/b]]' => 'b de' ], 'en_US' => [ '[[/u/a]]' => 'a en', '[[/u/c]]' => 'c en' ] ] );
\Nino\Filesystem::putFileContent( $ut, '/text/it_IT.php', [ '[[/u/a]]' => 'mine' ] );
$utAdded = \Nino\Features::applyUnitTexts( $ut, $utNative, [ 'de_DE', 'en_US', 'it_IT', 'fr_FR' ], true );
check( 'a language the unit has no words of gets the keys of the native language\'s words, each empty, and keeps a text it has - the unit overwrites nothing of it, whatever it is asked',
	$utRead( 'it_IT' ) === [ '[[/u/a]]' => 'mine', '[[/u/b]]' => '' ] && $utRead( 'fr_FR' ) === [ '[[/u/a]]' => '', '[[/u/b]]' => '' ] );
check( '...a language it has words of gets them as it always did, and the global ones are as they were', $utRead( 'de_DE' ) === [ '[[/u/a]]' => 'a de', '[[/u/b]]' => 'b de' ] && $utRead( 'en_US' ) === [ '[[/u/a]]' => 'a en', '[[/u/c]]' => 'c en' ]
	&& $utRead( 'global' ) === [ '[[/u/g]]' => 'g' ] );
check( '...and the answer is how many keys were new to the files, the empty ones included', $utAdded === 1 + 2 + 2 + 1 + 2 );
check( 'applied again, it adds nothing: the keys are there, and an empty one is not filled in by a second run', \Nino\Features::applyUnitTexts( $ut, $utNative, [ 'de_DE', 'en_US', 'it_IT', 'fr_FR' ], false ) === 0 );

$utEnglish = $utUnit( 'english', [ 'en_US' => [ '[[/u/e]]' => 'e en' ], 'ar_EG' => [ '[[/u/r]]' => 'r ar' ] ] );
\Nino\Features::applyUnitTexts( $ut, $utEnglish, [ 'pt_PT' ], false );
check( '...with no words of the native language it is the English ones the keys are taken from', $utRead( 'pt_PT' ) === [ '[[/u/e]]' => '' ] );
$utOther = $utUnit( 'other', [ 'fr_FR' => [ '[[/u/f]]' => 'f fr' ], 'es_ES' => [ '[[/u/s]]' => 's es' ], 'a_notes' => [ '[[/u/n]]' => 'no language' ] ] );
\Nino\Features::applyUnitTexts( $ut, $utOther, [ 'ja_JP' ], false );
check( '...and with neither, the first fragment by its code - a file that is no language is none', $utRead( 'ja_JP' ) === [ '[[/u/s]]' => '' ] );
$utNone = $utUnit( 'none', [] );
check( 'a unit with no words creates no file and adds no key', \Nino\Features::applyUnitTexts( $ut, $utNone, [ 'ko_KR' ], false ) === 0 && is_file( \Nino\Filesystem::path( $ut, '/text/ko_KR.php' ) ) === false );

mkdir( \Nino\Filesystem::path( $ut, '/text' ). '/zh_CN.php' );
$utFailed = ninoErrors( function() use ( $ut, $utNative, &$utFailure ) {
	$utFailure = \Nino\Features::applyUnitTexts( $ut, $utNative, [ 'zh_CN' ], false );
} );
check( 'a file that cannot be written is the answer, and applyUnit() says so in its words', $utFailure === '/text/zh_CN.php' && ( static function() use ( $ut, $utNative ): bool {
	$routes = []; $blacklist = []; $config = [];
	file_put_contents( $utNative. '/manifest.php', '<?php return [];' );
	return \Nino\Features::applyUnit( $ut, $utNative, [ 'zh_CN' ], $routes, $blacklist, $config, false ) === 'could not write /text/zh_CN.php';
} )() );
ninoWarnings();
\Nino\Filesystem::removeDir( ninoSandboxDir( $ut ) );

echo "\n";


// --- The words of the base unit at the update -----------------------------------

echo "Admin::guard - the base unit's words reach a site that exists, once for each kernel version\n";

// A site that was set up before the key existed: three languages, the words it has of its own, and a language the base unit has no words of
$bt = ninoSandbox( 'base-texts' );
$bt['/nino/dir'] = '';
$bt['/nino/locales/available'] = [ 'de_DE', 'en_US', 'it_IT' ];
unset( $bt['/nino/install/texts'] );
$btUnit = dirname( __DIR__ ). '/_admin/install/library/base/text';
$btGlobal = (array) include $btUnit. '/global.php';
$btNative = (array) include $btUnit. '/de_DE.php';
$btEnglish = (array) include $btUnit. '/en_US.php';
$btMine = array_key_first( $btNative );
\Nino\Filesystem::putFileContent( $bt, '/text/de_DE.php', [ $btMine => 'mine' ] );
\Nino\Filesystem::putFileContent( $bt, '/text/en_US.php', [] );
$btLines = static function() use ( $bt ): array {
	$path = ninoSandboxDir( $bt ). '/private/.logs/'. date( 'Y-m-d' ). '.php';
	$prefix = "<?php http_response_code(403); exit; return '";
	return is_file( $path ) === false ? [] : array_values( array_filter( explode( "\n", (string) base64_decode( substr( (string) file_get_contents( $path ), strlen( $prefix ), -strlen( "';\n" ) ) ) ), static fn( string $line ): bool => str_contains( $line, 'Base Texts' ) ) );
};
$btRequest = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];

check( 'a request nobody is signed in for runs nothing: the words are for a site whose workbench somebody uses', \Nino\Admin\Admin::guard( $bt, $btRequest ) === false && isset( $bt['/nino/install/texts'] ) === false
	&& \Nino\Filesystem::getFileContent( $bt, '/text/global.php', [] ) === [] );

ninoUser( $bt, 'admin@example.com' );
$btRequest = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
check( 'the first request of a workbench after the update lets the guard through', \Nino\Admin\Admin::guard( $bt, $btRequest ) === true );
$btDe = \Nino\Filesystem::getFileContent( $bt, '/text/de_DE.php', [] );
$btEn = \Nino\Filesystem::getFileContent( $bt, '/text/en_US.php', [] );
$btIt = \Nino\Filesystem::getFileContent( $bt, '/text/it_IT.php', [] );
check( '...and every word of the base unit is in the text files: the global ones, those of each language it has words of - a text the site had kept - and for a language it has none of the keys of the native ones, empty',
	\Nino\Filesystem::getFileContent( $bt, '/text/global.php', [] ) === $btGlobal && $btDe === array_merge( $btNative, [ $btMine => 'mine' ] ) && $btEn === $btEnglish
	&& array_keys( $btIt ) === array_keys( $btNative ) && array_filter( $btIt, static fn( mixed $text ): bool => $text !== '' ) === [] );
check( '...the version it ran for is kept in config.php, and the activity log says how many keys it added', $bt['/nino/install/texts'] === \Nino\VERSION
	&& ( \Nino\Filesystem::getFileContent( $bt, '/config.php', [] )['/nino/install/texts'] ?? '' ) === \Nino\VERSION
	&& count( $btLines() ) === 1 && str_ends_with( $btLines()[0], 'Add Base Texts '. ( count( $btGlobal ) + count( $btNative ) - 1 + count( $btEnglish ) + count( $btNative ) ) ) === true
	&& str_contains( $btLines()[0], 'admin@example.com' ) === true );
check( '...and nothing else of the unit: no template, no file', glob( \Nino\Filesystem::path( $bt, '/templates' ). '/*' ) === [] && glob( \Nino\Filesystem::path( $bt, '/assets' ). '/*' ) === [] );

// Once for each version: what the site deleted afterwards is not brought back by the next request, a newer kernel brings it
\Nino\Filesystem::mutate( $bt, '/text/global.php', static function( array $texts ) use ( $btGlobal ): array {
	unset( $texts[array_key_first( $btGlobal )] );
	return $texts;
}, [] );
\Nino\Admin\Admin::guard( $bt, $btRequest );
check( 'a request later in the same version brings back nothing, and says nothing', isset( \Nino\Filesystem::getFileContent( $bt, '/text/global.php', [] )[array_key_first( $btGlobal )] ) === false && count( $btLines() ) === 1 );
$bt['/nino/install/texts'] = '0.0.1';
\Nino\Admin\Admin::guard( $bt, $btRequest );
check( 'a new version of the kernel runs it again: the key is back, the line says one, and the version is the new one', ( \Nino\Filesystem::getFileContent( $bt, '/text/global.php', [] )[array_key_first( $btGlobal )] ?? null ) === $btGlobal[array_key_first( $btGlobal )]
	&& count( $btLines() ) === 2 && str_ends_with( $btLines()[1], 'Add Base Texts 1' ) === true && $bt['/nino/install/texts'] === \Nino\VERSION );
$bt['/nino/install/texts'] = '0.0.1';
\Nino\Admin\Admin::guard( $bt, $btRequest );
check( '...and where it finds nothing to add it says nothing at all, and still keeps the version', count( $btLines() ) === 2 && $bt['/nino/install/texts'] === \Nino\VERSION );
\Nino\Filesystem::removeDir( ninoSandboxDir( $bt ) );

echo "\n";


// --- The page cache after the words of the base unit ----------------------------

echo "Admin::guard - the merge of the base texts drops the page cache where it adds words\n";

/**
 *	The endpoint of a feature outside the workbench, behind the guard of the workbench: POST /probe/guarded
 *
 *	@param		array 		&$appData			(reference) Array with current app data
 *	@param		array 		&$request			(reference) Current server request
 *
 *	@return 	void
 */
function baseTextsGuarded( array &$appData, array &$request ): void {

	if( \Nino\Admin\Admin::guardPerm( $appData, $request, '/_admin/elements/manage' ) === false )
		return;

	\Nino\Http::ok( $request, [ 'read' => true ] );
}

$bc = ninoSandbox( 'base-texts-cache' );
$bc['/nino/cache/status'] = true;
$bc['/nino/http/routes']['POST://probe/guarded'] = [ 'uri' => '/probe/guarded', 'csrf' => false ];
\Nino\Callbacks::registerCallback( $bc, '/nino/http/response/POST://probe/guarded', 'baseTextsGuarded' );
\Nino\Filesystem::putFileContent( $bc, '/text/de_DE.php', [] );
\Nino\Filesystem::putFileContent( $bc, '/text/en_US.php', [] );
ninoUser( $bc, 'admin@example.com' );
ninoUser( $bc, 'editor@example.com', [] );
$bcPage = ninoSandboxDir( $bc ). '/private/data/cache/'. sha1( '/|de_DE' ). '.php';
// The state an update leaves: an older version of the texts and a page that the cache holds
$bcOlder = static function() use ( &$bc ): void {
	$bc['/nino/install/texts'] = '0.0.1';
	\Nino\Filesystem::putFileContent( $bc, '/data/cache/'. sha1( '/|de_DE' ). '.php', [ 'expires' => time() + 600, 'locale' => 'de_DE', 'assets' => '', 'body' => '<p>old</p>', 'csp' => '' ] );
};
$bcPost = static function( string $mail ) use ( &$bc ): int {
	\Nino\Auth::loginUser( $bc, $mail, 'correct horse battery staple' );
	$request = ninoVisit( $bc, '/probe/guarded', 'POST' );
	\Nino\Http::response( $bc, $request );
	return (int) $request['/nino/http/response']['statusCode'];
};

$bcOlder();
check( 'a feature endpoint behind guardPerm() answers 200 on the request that merges the words, and the cache holds no page then',
	$bcPost( 'admin@example.com' ) === 200 && is_file( $bcPage ) === false );

$bcOlder();
\Nino\Filesystem::putFileContent( $bc, '/text/de_DE.php', [] );
check( 'the same request of an account that lacks the right answers 403, and the merge it ran has dropped the pages as well',
	$bcPost( 'editor@example.com' ) === 403 && is_file( $bcPage ) === false );

$bcOlder();
check( 'a merge that finds no word to add leaves the page as it is',
	$bcPost( 'admin@example.com' ) === 200 && is_file( $bcPage ) === true );
\Nino\Filesystem::removeDir( ninoSandboxDir( $bc ) );

echo "\n";


// --- The checkout's features directory -----------------------------------------

echo "The checkout's features/\n";

ninoWarnings();

// A checkout ships the directory and its deny rule, and no feature of its own:
// the features come from dapeio/nino-features, one directory each, and
// whatever a checkout does carry has to validate
$checkout = dirname( __DIR__ ). '/features';
check( 'features/ exists and carries its deny rule', is_dir( $checkout ) === true && str_contains( (string) file_get_contents( $checkout. '/.htaccess' ), 'Require all denied' ) === true );
check( 'every feature directory the checkout carries validates', array_filter( glob( $checkout. '/*', GLOB_ONLYDIR ) ?: [], static fn( string $d ): bool => \Nino\Features::manifest( $d ) === null ) === [] && ninoWarnings() === [] );

echo "\n";


// --- The Features panel ------------------------------------------------------

echo "Features panel - the workbench's actions over the same kernel\n";

/**
 *	Dispatch one action directly against the panel class through the
 *	harness's ninoCall(): the payload as the json "data" post field, the
 *	answer sliced to [ statusCode, body ], since the checks compare it whole
 *
 *	@param		array 		&$appData
 *	@param		string		$method				eg. "apiList"
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body ]
 */
function callFeatures( array &$appData, string $method, array $data = [] ): array {
	return array_slice( ninoCall( $appData, [ \Nino\Modules\Features\Admin::class, $method ], $data ), 0, 2 );
}

// The state the sections above left behind: sample and helper active,
// sample's settings saved (limit 7, title "Again", the secret "k-1", two
// hosts), old inactive with its three problems
$panelActions = [
	'apiList' 			=> [],
	'apiActivate' 	=> [ 'key' => 'helper' ],
	'apiDeactivate'	=> [ 'key' => 'helper' ],
	'apiDeactivateRefused'	=> [ 'dir' => 'Broken' ],
	'apiReapply'		=> [ 'key' => 'sample' ],
	'apiSettings' 	=> [ 'key' => 'sample', 'fields' => [] ],
	'apiCatalogue'	=> [],
	'apiInstall' 		=> [ 'key' => 'helper', 'version' => '1.0.0' ],
	'apiApplicationPlan' 	=> [ 'application' => 'site' ],
	'apiApplicationApply' => [ 'application' => 'site', 'feature' => 'helper' ],
	'apiPackages'			=> [ 'kind' => 'theme' ],
	'apiPackageInstall'	=> [ 'kind' => 'theme', 'key' => 'craft', 'version' => '1.0.0' ],
	'apiPackageUpdate'	=> [ 'kind' => 'theme', 'key' => 'craft', 'version' => '1.0.0' ],
	'apiPackageRemove'	=> [ 'kind' => 'theme', 'key' => 'craft' ],
	'apiPackagePreview'	=> [ 'kind' => 'theme', 'key' => 'craft' ],
];

check( 'the panel is a system entry between Backups (10) and Config (20), with its two mount points and its permission', \Nino\Modules\Features\Admin::nav() === [ 'features', '/_admin/nav/features', 15, 'system' ]
	&& \Nino\Modules\Features\Admin::panes() === [ 'features-list', 'features-detail' ] && \Nino\Modules\Features\Admin::perm() === '/_admin/features/manage' );
check( 'it offers exactly the sixteen actions', array_keys( \Nino\Modules\Features\Admin::actions() ) === [ 'features/list', 'features/activate', 'features/deactivate', 'features/deactivate-refused', 'features/reapply', 'features/settings', 'features/remove', 'features/catalogue', 'features/install', 'features/application-plan', 'features/application-apply', 'features/catalogue-offers', 'features/package-install', 'features/package-update', 'features/package-remove', 'features/package-preview' ] );
check( 'the workbench finds it by reading the directory, nothing registered', in_array( \Nino\Modules\Features\Admin::class, \Nino\Admin\Admin::modules(), true ) === true && isset( \Nino\Admin\Admin::panels( $appData )['features'] ) === true );

// Nobody is signed in: every action is a 401
foreach( $panelActions as $method => $data )
	check( $method. ' is 401 without an account', callFeatures( $appData, $method, $data ) === [ 401, [ 'error' => 'not logged in', 'code' => 'session' ] ] );

// The minimum of the set-up project the tests/admin-*-smoke.php suites seed: an
// account without the permission and one with it. The daily backup and the
// activity log the gate would otherwise run are off - not what this tests
$appData['/nino/admin/backups']	= false;
$appData['/nino/admin/logs']		= false;
$appData['/nino/auth/user']			= [];
$appData['/nino/auth/roles']		= [];
\Nino\Auth::insertUser( $appData, 'editor@example.com', 'correct horse battery staple', [ '/_admin/text/manage' ] );
\Nino\Auth::insertUser( $appData, 'dev@example.com', 'correct horse battery staple', [ \Nino\Modules\Features\Admin::MANAGE_PERM ] );

\Nino\Auth::loginUser( $appData, 'editor@example.com', 'correct horse battery staple' );
foreach( $panelActions as $method => $data )
	check( $method. ' is 403 without the permission', callFeatures( $appData, $method, $data ) === [ 403, [ 'error' => 'not allowed', 'code' => 'not_allowed' ] ] );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status, $body ] = callFeatures( $appData, 'apiList' );
// Sorted by the name a person reads, not by the key: in this session's
// locale the sample feature is "Beispiel-Feature", so it comes first here
// and would come last if the panel still answered in key order
check( 'apiList answers the directory the panel reads from, the catalogue url, whether it is writable, no cached catalogue yet, and every feature, sorted by the localized name', $status === 200 && $body['dir'] === '/tests/fixtures/features'
	&& $body['catalogueUrl'] === \Nino\Catalogue::DEFAULT_URL && $body['writable'] === true && $body['catalogue'] === null
	&& array_keys( $body ) === [ 'dir', 'rejected', 'catalogueUrl', 'writable', 'catalogue', 'features' ]
	&& array_column( $body['features'], 'key' ) === [ 'sample', 'boxy', 'helper', 'old' ]
	&& array_column( $body['features'], 'name' ) === [ 'Beispiel-Feature', 'Boxy', 'Helper', 'Old' ]
	&& array_column( $body['features'], 'name' ) === ( static function() use ( $body ): array { $names = array_column( $body['features'], 'name' ); sort( $names, SORT_STRING ); return $names; } )() );
check( 'apiList lists the directory whose manifest was refused, with the reason, apart from the features', $body['rejected'] === [ [ 'dir' => 'Broken', 'reason' => '"version" must be major.minor.patch', 'active' => false, 'missing' => false ], [ 'dir' => 'Elements', 'reason' => $rejected['Elements'], 'active' => false, 'missing' => false ], [ 'dir' => 'Twin', 'reason' => 'claims the key "sample" that the directory Sample already holds', 'active' => false, 'missing' => false ] ]
	&& in_array( 'broken', array_column( $body['features'], 'key' ), true ) === false );
// A feature that is switched on and whose manifest is refused is the one that runs unfinished: the answer says so
$modulesBefore = $appData['/nino/modules'];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Broken';
$appData['/nino/modules'][] = '\\Nino\\Modules\\Elements';
check( 'rejectedActive() is the refused directories whose class is listed in the modules, listed with or without the leading separator', array_keys( \Nino\Features::rejectedActive( $appData ) ) === [ 'Broken' ] );
[ , $running ] = callFeatures( $appData, 'apiList' );
check( 'apiList says of a refused manifest whether its feature is switched on all the same', array_column( $running['rejected'], 'active', 'dir' ) === [ 'Broken' => true, 'Elements' => false, 'Twin' => false ] );
check( 'a directory named like a module of the kernel is not a feature that runs unfinished, though the kernel\'s module of that name is listed', isset( $rejected['Elements'] ) === true && str_contains( $rejected['Elements'], 'is a module of the kernel' )
	&& array_keys( \Nino\Features::rejectedActive( $appData ) ) === [ 'Broken' ] && \Nino\Features::moduleOwner( 'Elements' ) === 'the kernel' && \Nino\Features::moduleOwner( 'Users' ) === 'the workbench' && \Nino\Features::moduleOwner( 'Broken' ) === null );
$appData['/nino/modules'] = [ 'Nino\\Modules\\Broken' ];
check( '...a class written without the separator counts as well', array_keys( \Nino\Features::rejectedActive( $appData ) ) === [ 'Broken' ] );
$appData['/nino/modules'] = $modulesBefore;
check( '...and with none listed there is none', \Nino\Features::rejectedActive( $appData ) === [] );

// Switching off one that runs although its manifest is refused: its class leaves the modules, and nothing else happens
echo "\nfeatures/deactivate-refused - the way out of a feature nobody can read\n";

$listedBefore = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'];
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ): array { $content['/nino/modules'][] = '\\Nino\\Modules\\Broken'; $content['/nino/modules'][] = '\\Nino\\Modules\\Elements'; return $content; } );
$appData['/nino/modules'] = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'];
unset( $appData['./nino/features/all'] );
$listedWith = $appData['/nino/modules'];

check( 'a backup is refused while it runs, which is the state the action is for', array_keys( \Nino\Features::rejectedActive( $appData ) ) === [ 'Broken' ] && is_string( \Nino\Backup::featureRefusal( $appData ) ) === true );
check( 'only a directory the list names as running is accepted: not one that is off, not one named like a module of the kernel, not a feature that is on, no path, no list, no key at all',
	callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'Twin' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'Elements' ] )[1]['code'] === 'features_unknown' && callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'Sample' ] )[1]['code'] === 'features_unknown'
	&& callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => '../Broken' ] )[1]['code'] === 'features_unknown' && callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => [ 'Broken' ] ] )[1]['code'] === 'features_unknown'
	&& callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'broken' ] )[1]['code'] === 'features_unknown' && callFeatures( $appData, 'apiDeactivateRefused', [] )[1]['code'] === 'features_unknown'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === $listedWith );

check( 'the kernel\'s step asks the same question for itself: only a refused directory that runs, and a module of the kernel listed under the name of a directory is not taken out',
	is_string( \Nino\Features::deactivateRefused( $appData, 'Elements' ) ) === true && is_string( \Nino\Features::deactivateRefused( $appData, 'Sample' ) ) === true && is_string( \Nino\Features::deactivateRefused( $appData, 'Twin' ) ) === true
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === $listedWith );
[ $refStatus, $refBody ] = callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'Broken' ] );
$listedAfter = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'];
check( 'the directory it is asked for is taken out of the modules, in the file, and the rest stays as it was, in its order', $refStatus === 200 && $refBody === [ 'deactivated' => 'Broken' ]
	&& $listedAfter === array_values( array_diff( $listedWith, [ '\\Nino\\Modules\\Broken' ] ) ) && in_array( '\\Nino\\Modules\\Elements', $listedAfter, true ) === true && $appData['/nino/modules'] === $listedAfter );
check( '...nothing is deleted: the directory and its manifest are where they were', is_file( \Nino\Features::dir(). '/Broken/feature.php' ) === true );
[ , $afterList ] = callFeatures( $appData, 'apiList' );
check( '...the list names it as one that is off now, with its reason, and the backup runs again', array_column( $afterList['rejected'], 'active', 'dir' )['Broken'] === false && \Nino\Features::rejectedActive( $appData ) === [] && \Nino\Backup::featureRefusal( $appData ) === null );
check( 'asked again it is no longer running, and the answer says so the way every unknown key is answered', callFeatures( $appData, 'apiDeactivateRefused', [ 'dir' => 'Broken' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ] );
// Left as the sections after it found it - the lock, for which see admin-features-change-smoke
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ) use ( $listedBefore ): array { $content['/nino/modules'] = $listedBefore; return $content; } );
$appData['/nino/modules'] = $listedBefore;
unset( $appData['./nino/features/all'] );
$byKey = array_column( $body['features'], null, 'key' );
check( 'every entry has the same keys', array_keys( $byKey['sample'] ) === [ 'key', 'name', 'description', 'manual', 'manualSections', 'category', 'maturity', 'version', 'installed', 'active', 'update', 'requires', 'dependents', 'circle', 'problems', 'components', 'covered', 'calledIn', 'unit', 'data', 'settings', 'settingsTab' ] );
$units = array_column( $body['features'], 'unit', 'key' );
ksort( $units );
check( 'every entry says whether the feature brings an install unit - the two below features/ that have a directory of it do, the others do not', $units === [ 'boxy' => false, 'helper' => true, 'old' => false, 'sample' => true ] && array_keys( $units ) === $listed );
check( 'names and descriptions arrive in the session locale - de_DE, the native language, since none was chosen', $byKey['sample']['name'] === 'Beispiel-Feature' && $byKey['sample']['description'] === 'Prüft den ganzen Feature-Vertrag.'
	&& $byKey['helper']['name'] === 'Helper' && $byKey['helper']['description'] === '' );
// The slug, not a word: the categories are named in the panel's own fills, so
// the script labels the ones this workbench knows and shows the rest as they
// are - see tests/admin-features-js-smoke.js
// The word is localized here like the name: the badge is drawn as it stands
check( 'the maturity arrives in the session locale, empty for a feature that names none', $byKey['sample']['maturity'] === 'Beispiel' && $byKey['helper']['maturity'] === '' );
check( 'the category travels as the slug it is, empty for a feature that names none', $byKey['sample']['category'] === 'content' && $byKey['helper']['category'] === '' );
check( 'the state travels with each entry', $byKey['sample']['active'] === true && $byKey['sample']['installed'] === '1.2.0' && $byKey['sample']['update'] === false && $byKey['sample']['requires'] === [ 'helper' ]
	&& $byKey['old']['active'] === false && $byKey['old']['installed'] === null );
check( 'an incompatible feature lists its problems, a compatible one none', count( $byKey['old']['problems'] ) === 3 && str_contains( $byKey['old']['problems'][0], 'requires Nino ^0.9' ) && $byKey['sample']['problems'] === [] && $byKey['helper']['settings'] === [] );

$fields = array_column( $byKey['sample']['settings'], null, 'name' );
check( 'the settings schema is a list in manifest order', array_keys( $fields ) === [ 'enabled', 'limit', 'title', 'slug', 'notes', 'contact', 'site', 'mode', 'apiKey', 'hosts' ] );
check( 'every field carries the same keys - a value for all but a secret', array_keys( $fields['limit'] ) === [ 'name', 'type', 'label', 'hint', 'required', 'min', 'max', 'maxlength', 'unit', 'options', 'value' ]
	&& array_keys( $fields['apiKey'] ) === [ 'name', 'type', 'label', 'hint', 'required', 'min', 'max', 'maxlength', 'unit', 'options', 'set' ] );
check( 'labels, hints and option labels are localized', $fields['enabled']['label'] === 'Aktiv' && $fields['limit']['hint'] === 'Items per page'
	&& $fields['mode']['options'] === [ [ 'value' => 'fast', 'label' => 'Fast' ], [ 'value' => 'safe', 'label' => 'Sicher' ] ] );
check( 'an int carries its bounds and unit, a string its maxlength and whether it is required', $fields['limit']['min'] === 1 && $fields['limit']['max'] === 50 && $fields['limit']['unit'] === 'items'
	&& $fields['title']['maxlength'] === 40 && $fields['title']['required'] === true && $fields['slug']['min'] === null && $fields['slug']['required'] === false );
check( 'values are the effective ones - saved, else the default, else the type\'s zero', $fields['limit']['value'] === 7 && $fields['title']['value'] === 'Again' && $fields['enabled']['value'] === true
	&& $fields['hosts']['value'] === [ 'one', 'two' ] && $fields['mode']['value'] === 'fast' && $fields['notes']['value'] === '' );
check( 'a secret never travels - only whether one is stored', array_key_exists( 'value', $fields['apiKey'] ) === false && $fields['apiKey']['set'] === true );

/*	The settings of a feature with a panel live in a tab of that panel: the
	registry builds the tab, the Features panel's entry says which, and
	nothing else about the form changes - the fields above are the same	*/
check( 'the entry says where the settings are edited: the tab of the feature\'s own panel, nothing for one without a panel', $byKey['sample']['settingsTab'] === 'sample-settings'
	&& $byKey['helper']['settingsTab'] === '' && $byKey['old']['settingsTab'] === '' );
$tab = \Nino\Admin\Admin::panels( $appData )['sample']['tabs']['sample-settings'] ?? null;
check( 'a tab joins the feature\'s panel: the Features permission, the system group and label so the Roles list is unchanged, the mount named by the key', $tab !== null
	&& $tab['perm'] === '/_admin/features/manage' && $tab['group'] === 'system' && $tab['label'] === '/_admin/nav/features'
	&& $tab['tab'] === '/_admin/features/tab/settings' && $tab['panes'] === [ 'feature-settings-sample' ] && $tab['parent'] === 'sample'
	&& $tab['class'] === \Nino\Modules\Features\Settings::class && $tab['feature'] === 'sample' && $tab['assets'] === [] && $tab['template'] === '' && $tab['tabs'] === [] );
check( 'the tab is the panel\'s \'settings\' in an address, whatever the panel is called: #sample/settings', $tab['addressTab'] === 'settings' && \Nino\AdminAddress::of( 'sample', [], 'sample-settings' ) === '#sample/settings'
	&& str_contains( \Nino\Admin\Admin::panesHtml( $appData ), 'data-tab="sample-settings" data-address-tab="settings"' ) );
check( 'it follows the panel\'s own screen, and carries the Features panel\'s words', array_keys( \Nino\Admin\Admin::panels( $appData )['sample']['tabs'] ) === [ 'sample-settings' ]
	&& $tab['text'] === \Nino\Modules\Features\Admin::text() && \Nino\Modules\Features\Settings::actions() === [] );
check( 'a feature without a panel gets no tab, and neither does the Features panel itself', ( static function() use ( $appData ): bool {
	foreach( \Nino\Admin\Admin::panels( $appData ) as $uri => $panel )
		if( $uri !== 'sample' && array_filter( $panel['tabs'], static fn( array $t ): bool => isset( $t['feature'] ) ) !== [] )
			return false;
	return \Nino\Admin\Admin::panels( $appData )['features']['tabs'] === [];
} )() );
check( 'a feature panel without settings gets none either', ( static function() use ( $appData ): bool {
	$bare = $appData;
	unset( $bare['./_admin/panels'] );
	$bare['./nino/features/all']['sample']['settings'] = [];
	return \Nino\Admin\Admin::panels( $bare )['sample']['tabs'] === [];
} )() );
/*	A panel that already holds the tab's uri: the tab is not attached, and the
	warning names the feature and who holds the uri - a module cannot be made to
	lose a screen to it	*/
check( 'a Settings tab whose uri is taken is left out with a warning naming the feature and the holder', ( static function() use ( $appData ): bool {
	$taken = $appData;
	unset( $taken['./_admin/panels'] );
	$taken['/nino/modules'][] = 'FeaturesSmokeCollider';
	ninoWarnings();
	$panels = \Nino\Admin\Admin::panels( $taken );
	$warnings = ninoWarnings();
	return $panels['sample']['tabs'] === [] && isset( $panels['sample-settings'] ) === true && $panels['sample-settings']['class'] === 'FeaturesSmokeCollider'
		&& count( $warnings ) === 1 && str_contains( $warnings[0], 'Settings tab of feature \'sample\'' ) && str_contains( $warnings[0], 'sample-settings' ) && str_contains( $warnings[0], 'FeaturesSmokeCollider' );
} )() );
check( 'a registry without a feature\'s panel does not read the manifests at all, so a broken one cannot take the workbench down', ( static function() use ( $appData ): bool {
	$none = $appData;
	unset( $none['./_admin/panels'], $none['./nino/features/all'] );
	$none['/nino/modules'] = [];
	ninoWarnings();
	$panels = \Nino\Admin\Admin::panels( $none );
	return isset( $panels['sample'] ) === false && isset( $none['./nino/features/all'] ) === false && ninoWarnings() === [];
} )() );
check( 'an inactive feature\'s panel is gone, and its tab with it', ( static function() use ( $appData ): bool {
	$off = $appData;
	unset( $off['./_admin/panels'] );
	$off['/nino/modules'] = [ '\\Nino\\Modules\\Helper' ];
	unset( $off['./nino/features/all'] );
	return isset( \Nino\Admin\Admin::panels( $off )['sample'] ) === false;
} )() );
check( 'the roles list offers the Features permission once, as it always did', ( static function() use ( $appData ): bool {
	$offers = array_filter( \Nino\Modules\Users\Admin::permOptions( $appData ), static fn( array $o ): bool => $o['perm'] === '/_admin/features/manage' );
	return count( $offers ) === 1 && array_values( $offers )[0] === [ 'perm' => '/_admin/features/manage', 'label' => '/_admin/nav/features', 'group' => 'system', 'offered' => true ];
} )() );
check( 'every tab of the registry has its action map: the Settings tab brings none, so the sixteen actions stay the Features panel\'s', ( static function() use ( $appData ): bool {
	// The tab's entry is built by hand, and a key actions() reads that it lacks
	// is a warning of php's - only recorded here, fatal in the runtime
	ninoWarnings();
	$actions = \Nino\Admin\Admin::actions( $appData );
	return $actions['features/settings'] === [ \Nino\Modules\Features\Admin::class, 'apiSettings' ] && count( array_filter( array_keys( $actions ), static fn( string $a ): bool => str_starts_with( $a, 'features/' ) ) ) === 16 && ninoWarnings() === [];
} )() );
check( 'the dashboard shows one Features tile, not one per tab', ( static function() use ( $appData ): bool {
	[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Dashboard\Admin::class, 'apiSummary' ] );
	return count( array_filter( $body['tiles'], static fn( array $t ): bool => $t['panel'] === 'features' ) ) === 1;
} )() );

// Whose it is to see: the tab is on the Features permission, so somebody who
// holds the feature's own permission alone still does not see the settings
ninoUser( $appData, 'sample@example.com', [ \Nino\Modules\Sample\Admin::MANAGE_PERM ] );
$visible = \Nino\Admin\Admin::visiblePanels( $appData );
check( 'an account holding only the feature\'s permission gets the panel, no tab, no strip and no mount', $visible['sample']['own'] === true && $visible['sample']['tabs'] === []
	&& str_contains( \Nino\Admin\Admin::panesHtml( $appData ), 'admin-tabbutton-sample-settings' ) === false
	&& str_contains( \Nino\Admin\Admin::panesHtml( $appData ), 'feature-settings-sample' ) === false );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$visible = \Nino\Admin\Admin::visiblePanels( $appData );
$html = \Nino\Admin\Admin::panesHtml( $appData );
check( 'a developer holding the Features permission only gets the tab alone, as a pane with its mount', array_keys( $visible['sample']['tabs'] ) === [ 'sample-settings' ] && $visible['sample']['own'] === false
	&& str_contains( $html, 'id="feature-settings-sample"' ) === true && str_contains( $html, 'data-tab="sample-settings"' ) === true );
ninoUser( $appData, 'both@example.com', [ \Nino\Modules\Features\Admin::MANAGE_PERM, \Nino\Modules\Sample\Admin::MANAGE_PERM ] );
$html = \Nino\Admin\Admin::panesHtml( $appData );
check( 'an account holding both gets a strip with both tabs', array_keys( \Nino\Admin\Admin::visiblePanels( $appData )['sample']['tabs'] ) === [ 'sample-settings' ]
	&& str_contains( $html, 'id="admin-tabbutton-sample"' ) === true && str_contains( $html, 'id="admin-tabbutton-sample-settings"' ) === true
	&& strpos( $html, 'id="admin-tabbutton-sample"' ) < strpos( $html, 'id="admin-tabbutton-sample-settings"' ) );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

/*	The panel of a feature shows the feature's manual behind its "?": the one its manifest carries, which the
	Features panel draws for the people who develop with the feature. A feature that says nothing about its use
	has no "?" - there would be nothing behind it	*/
$manualAsked = static function( array $appData, mixed $manual, string $locale = '' ): array {
	unset( $appData['./_admin/panels'] );
	$appData['./nino/features/all']['sample']['manual'] = $manual;
	\Nino\Html::addFills( $appData, include __DIR__. '/../_admin/Nino/Modules/Features/text/en_US.php', '*' );
	foreach( $locale === '' ? [] : [ $locale ] as $chosen )
		\Nino\Runtime::setSessionValue( $appData, './admin/locale', $chosen );
	$entry	= \Nino\Admin\Admin::panels( $appData )['sample'];
	$asked	= [ $entry, \Nino\Admin\Admin::panesHtml( $appData ), ninoCall( $appData, [ \Nino\Admin\Admin::class, 'apiManual' ], [ 'panel' => 'sample' ] ) ];
	\Nino\Runtime::unsetSessionValue( $appData, './admin/locale' );
	return $asked;
};
[ $entry, $html, [ $status, $body ] ] = $manualAsked( $appData, [ 'shortcodes' => [ '[sample]' => 'Draws it.' ], 'markup' => [ 'A line on its own.' ] ] );
check( 'a feature with a manual lends it to its panel, which gets the "?" at the end of its head', $entry['manualFeature'] === 'sample' && $entry['manual'] === []
	&& str_contains( $html, '<div class="admin-panel-actions"></div><button type="button" class="admin-panel-manual" data-manual="sample"' ) === true );
$featureWords = include __DIR__. '/../_admin/Nino/Modules/Features/text/en_US.php';
check( '...and asking for it answers the sections the Features panel draws, in its order, each under the heading that panel gives it - the empty ones too, saying so', $status === 200
	&& array_column( $body['sections'], 'heading' ) === array_map( static fn( string $section ): string => $featureWords['[[/_admin/features/manual/'. $section. ']]'], \Nino\Features::MANUAL_SECTIONS )
	&& $body['sections'][0]['entries'] === [ [ 'handle' => '[sample]', 'text' => 'Draws it.' ] ]
	&& $body['sections'][1]['entries'] === [ [ 'handle' => '', 'text' => 'A line on its own.' ] ] && $body['sections'][2]['entries'] === [] );
check( '...with the sentence an empty section says, the handles as code and not as words, and no running text', $body['none'] === $featureWords['[[/_admin/features/manual/none]]'] && $body['none'] !== ''
	&& $body['words'] === false && $body['text'] === '' && $body['title'] === $entry['label'] );
[ $entry, $html, [ $status, $body ] ] = $manualAsked( $appData, 'Put `[sample]` where it goes.' );
check( 'a manual written before the sections existed is running text, asked for as it is, and gets its "?" too', $entry['manualFeature'] === 'sample' && $status === 200 && $body['sections'] === [] && $body['text'] === 'Put `[sample]` where it goes.'
	&& str_contains( $html, 'data-manual="sample"' ) === true );
$perLanguage = [ 'en_US' => 'Use it.', 'de_DE' => 'So geht es.' ];
$spoken = [];
foreach( array_keys( $perLanguage ) as $language )
	$spoken[$language] = $manualAsked( $appData, $perLanguage, $language )[2][1]['text'] ?? null;
check( 'one in a map of languages is the one of the interface language', $spoken === $perLanguage );
foreach( [ 'no manual' => '', 'a manual with nothing in it' => [ 'shortcodes' => [], 'routes' => [] ] ] as $label => $empty ) {
	[ $entry, $html, [ $status ] ] = $manualAsked( $appData, $empty );
	check( 'a feature with '. $label. ' gives its panel no "?", and asking for one is refused', $entry['manualFeature'] === '' && str_contains( $html, 'data-manual="sample"' ) === false && $status === 404 );
}

// Activation through the action
[ $status, $body ] = callFeatures( $appData, 'apiActivate', [ 'key' => 'old' ] );
check( 'activating an incompatible feature is a 400 carrying the kernel\'s reason', $status === 400 && str_starts_with( $body['error'], 'feature "old" cannot be activated: requires Nino ^0.9' ) );
check( 'an unknown, a malformed or a missing key is a 400 before the kernel is asked', callFeatures( $appData, 'apiActivate', [ 'key' => 'nope' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiActivate', [ 'key' => [ 'sample' ] ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiActivate', [ 'key' => '../etc' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiDeactivate', [] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ] );
check( 'none of that wrote anything', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === [ '\\Nino\\Modules\\Helper', '\\Nino\\Modules\\Sample' ] );

[ $status, $body ] = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'helper' ] );
check( 'deactivating a feature another active one requires is refused with the kernel\'s reason, and says nothing about shortcodes', $status === 400 && $body['error'] === 'feature "helper" is required by "sample"' && isset( $body['found'] ) === false );

/*	What a deactivation leaves behind: the shortcodes of the feature, in the
	templates, the texts and the elements of the project. Registered on the
	request first - the panel answers for a request that booted the module	*/
\Nino\Modules::callModules( $appData, 'init' );
file_put_contents( \Nino\Filesystem::path( $appData, '/templates/page-x.tpl' ), '<p>[sample]</p><p>[sample-other]</p>' );
$de = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$de['[[/found/raw]]']				= 'Vorher [sample x="1"]Mitte[/sample] nachher';
$de['[[/found/neutralized]]']	= 'Nur &#91;sample&#93; als Text';
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', $de );
\Nino\Filesystem::putFileContent( $appData, '/elements/found.php', [
	'title'				=> 'Found [sample]',
	'model'				=> [ 'body' => [ 'type' => 'string', 'locale' => true ], 'list' => [ 'type' => 'string' ] ],
	'*'						=> [ 'one' => [ 'list' => [ 'x', '[sample]' ] ] ],
	'de_DE'				=> [ 'one' => [ 'body' => 'Mit [sample] drin' ], 'two' => [ 'body' => 'Ohne' ] ],
] );

[ $status, $body ] = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] );
$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$found = $body['found'] ?? [];
check( 'deactivating answers, besides the entry, where its shortcodes still stand: opening tags only, one entry per shortcode, a total and the places',
	$status === 200 && count( $found ) === 1 && $found[0]['shortcode'] === 'sample' && $found[0]['total'] === 4 && array_keys( $found[0] ) === [ 'shortcode', 'total', 'places' ] );
check( '...a template (the one that has the neighbouring shortcode too), a text with raw brackets, and the element in both its buckets - nothing else', $found[0]['places'] === [
	[ 'kind' => 'template', 'where' => 'page-x.tpl' ],
	[ 'kind' => 'text', 'where' => '/found/raw (de_DE)' ],
	[ 'kind' => 'element', 'where' => 'found/one list' ],
	[ 'kind' => 'element', 'where' => 'found/one body (de_DE)' ],
] );
check( 'deactivating answers the refreshed entry, and only the class left config.php', $status === 200 && $body['feature']['key'] === 'sample' && $body['feature']['active'] === false && $body['feature']['installed'] === '1.2.0'
	&& $stored['/nino/modules'] === [ '\\Nino\\Modules\\Helper' ] && $stored['/nino/features']['sample']['settings']['title'] === 'Again' );
check( 'the dashboard tile counts what is active now', \Nino\Modules\Features\Admin::summary( $appData ) === [ 'value' => 1, 'label' => '/_admin/features/label/active' ] );
[ $status, $body ] = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'helper' ] );
check( 'a feature that registered no shortcode answers found as an empty list', $status === 200 && $body['found'] === [] );
check( '...and privacy as an empty list: it brought no section', $body['privacy'] === [] );
\Nino\Features::activate( $appData, 'helper' );

[ $status, $body ] = callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] );
check( 'activating a valid key answers the refreshed entry, localized like the list', $status === 200 && $body['feature']['active'] === true && $body['feature']['update'] === false && $body['feature']['name'] === 'Beispiel-Feature'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'] === [ '\\Nino\\Modules\\Helper', '\\Nino\\Modules\\Sample' ] );
check( '...and names what it switched on: itself, as the requirement was on already', $body['switchedOn'] === [ [ 'key' => 'sample', 'name' => 'Beispiel-Feature' ] ] && isset( $body['found'] ) === false );
check( '...and the tile follows', \Nino\Modules\Features\Admin::summary( $appData )['value'] === 2 );
check( 'activating one that is on already switches nothing on', callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] )[1]['switchedOn'] === [] );
// A type file that does not parse, or returns no array, is a type that is not there for the report of the shortcodes that still stand:
// the switch is already written, so the request answers, never a ParseError. The broken type sorts before `found`, the one that holds [sample],
// so a scan that stops at it is seen
foreach( [ 'a syntax error' => "<?php return [ 'model' => [], '*' => [ 'a' => [ 'body' => '[sample]' ] ] ;\n", 'no array' => "<?php return 5;\n" ] as $form => $code ) {
	file_put_contents( \Nino\Filesystem::path( $appData, '/elements/brokenfound.php' ), $code );
	unset( $appData['./nino/filesystem/cache'], $appData['./nino/elements/cache'] );
	$notices = [];
	set_error_handler( static function( int $level, string $message ) use ( &$notices ): bool {
		$notices[] = $message;
		return true;
	} );
	try {
		[ $status, $body ] = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] );
	} catch( \Throwable $e ) {
		[ $status, $body ] = [ get_class( $e ), [] ];
	}
	restore_error_handler();
	check( 'deactivating with a type file with '. $form. ' in the project: 200, the places of the other files, none of the broken one, and the switch is written', $status === 200
		&& ( $body['found'][0]['total'] ?? null ) === 4 && in_array( 'brokenfound', array_map( static fn( array $place ): string => explode( '/', $place['where'] )[0], array_filter( $body['found'][0]['places'] ?? [], static fn( array $place ): bool => $place['kind'] === 'element' ) ), true ) === false
		&& in_array( '\\Nino\\Modules\\Sample', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'], true ) === false );
	check( '...and the notice of a type that is not there is in the log', in_array( "Invalid element php file '/elements/brokenfound.php'", $notices, true ) );
	unlink( \Nino\Filesystem::path( $appData, '/elements/brokenfound.php' ) );
	unset( $appData['./nino/filesystem/cache'], $appData['./nino/elements/cache'] );
	\Nino\Features::activate( $appData, 'sample' );
}
callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] );
callFeatures( $appData, 'apiDeactivate', [ 'key' => 'helper' ] );
check( 'with the requirement off too, both are named: the one asked for first, the requirement after it', callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] )[1]['switchedOn'] === [ [ 'key' => 'sample', 'name' => 'Beispiel-Feature' ], [ 'key' => 'helper', 'name' => 'Helper' ] ] );
check( 'a refused activation is a 400 without switchedOn', ( static function() use ( $appData ): bool {
	[ $status, $body ] = callFeatures( $appData, 'apiActivate', [ 'key' => 'old' ] );
	return $status === 400 && isset( $body['switchedOn'] ) === false;
} )() );

// Apply the content of an active feature again: what an activation does - the unit, add-only - said kind by kind
echo "\nfeatures/reapply - the unit once more, add-only, and what it did\n";

$unitTemplate = \Nino\Filesystem::path( $appData, '/templates/page-sample.tpl' );
$unitSource		= file_get_contents( __DIR__. '/fixtures/features/Sample/install/templates/page-sample.tpl' );
$ownSource		= file_get_contents( $unitTemplate );
$kinds 				= [ 'routes', 'files', 'templates', 'types', 'slots', 'elements', 'texts' ];

[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'it answers the feature as the list shows it, and for every kind of thing of a unit what was added and what was there', $status === 200 && array_keys( $body ) === [ 'feature', 'applied' ] && $body['feature']['key'] === 'sample'
	&& array_keys( $body['applied'] ) === $kinds && array_values( array_unique( array_map( static fn( array $kind ): array => array_keys( $kind ), $body['applied'] ), SORT_REGULAR ) ) === [ [ 'added', 'present' ] ] );
check( '...a unit that was placed adds nothing: the template, the texts and the routes it names are counted as there, the elements of a type the project has are not looked at', array_sum( array_column( $body['applied'], 'added' ) ) === 0
	&& $body['applied']['templates'] === [ 'added' => 0, 'present' => 1 ] && $body['applied']['elements'] === [ 'added' => 0, 'present' => 0 ] && $body['applied']['texts']['present'] > 0 && $body['applied']['routes']['present'] >= 1 );

unlink( $unitTemplate );
$textBefore = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$textKey		= '[[/feature/sample/intro/text]]';
$withoutKey = $textBefore;
unset( $withoutKey[$textKey] );
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', $withoutKey );
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'a template the project deleted is placed again, and a text key it deleted with it: both are said as added, the rest as there', $status === 200 && is_file( $unitTemplate ) === true && file_get_contents( $unitTemplate ) === $unitSource
	&& $body['applied']['templates'] === [ 'added' => 1, 'present' => 0 ] && $body['applied']['texts']['added'] === 1
	&& ( \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )[$textKey] ?? null ) === 'Welcome to the sample.' );

$privacyFile = \Nino\Filesystem::path( $appData, '/elements/privacy.php' );
$privacyOwn = file_get_contents( $privacyFile );
unlink( $privacyFile );
unset( $appData['./nino/elements/cache'] );
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'elements the project does not have are placed and counted, as the sections of the policy a unit brings', $status === 200 && $body['applied']['elements'] === [ 'added' => 2, 'present' => 0 ] && is_file( $privacyFile ) === true );
file_put_contents( $privacyFile, $privacyOwn );
unset( $appData['./nino/elements/cache'] );

file_put_contents( $unitTemplate, 'the project\'s own' );
$ownText = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$ownText[$textKey] = 'Mine';
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', $ownText );
$routesBefore = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'a template and a text the project changed stay as it changed them - nothing is replaced, and nothing is added', $status === 200 && file_get_contents( $unitTemplate ) === 'the project\'s own'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )[$textKey] === 'Mine' && array_sum( array_column( $body['applied'], 'added' ) ) === 0
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'] === $routesBefore );
check( '...and the project\'s own route under a key of the unit is left, said as there', $routesBefore['GET://sample']['uri'] === '/sample-mine' && $body['applied']['routes']['present'] >= 1 );
file_put_contents( $unitTemplate, $ownSource );

check( 'it is logged by the name of the feature, and reads as a change', \Nino\Modules\Features\Admin::log( 'features/reapply', [ 'key' => 'sample' ] ) === 'Apply the unit of feature "sample" again'
	&& \Nino\Modules\Features\Admin::log( 'features/deactivate-refused', [ 'dir' => 'Broken' ] ) === 'Deactivate refused feature directory "Broken"' );

$modulesWithSample = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'];
$versionBefore = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'];
check( 'it changes neither the module list nor the recorded version', $modulesWithSample === [ '\\Nino\\Modules\\Helper', '\\Nino\\Modules\\Sample' ] && $versionBefore === '1.2.0' );

check( 'a feature that is off is refused, in a code of its own - Activate is its way', ( static function() use ( &$appData ): bool {
	callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] );
	[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
	callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] );
	return $status === 400 && $body['code'] === 'features_reapply_inactive' && isset( $body['applied'] ) === false;
} )() );
check( 'an unknown, a malformed or a missing key is the refusal every action of the panel gives', callFeatures( $appData, 'apiReapply', [ 'key' => 'nope' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiReapply', [ 'key' => '../etc' ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ] && callFeatures( $appData, 'apiReapply', [] )[1]['code'] === 'features_unknown' );

// Elements are content: those of a type the project has do not come back, a type it lacks comes with its elements
$privacyData = \Nino\Filesystem::getFileContent( $appData, '/elements/privacy.php', [] );
$privacyCut = $privacyData;
unset( $privacyCut['*']['sample'], $privacyCut['de_DE']['sample'], $privacyCut['en_US']['sample'] );
\Nino\Filesystem::putFileContent( $appData, '/elements/privacy.php', $privacyCut );
unset( $appData['./nino/elements/cache'] );
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'an element of a type the project has, which it lacks, is not brought back - and the report says nothing was added of them', $status === 200 && $body['applied']['elements'] === [ 'added' => 0, 'present' => 0 ]
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/elements/privacy.php', [] )['*']['sample'] ) === false );
\Nino\Filesystem::putFileContent( $appData, '/elements/privacy.php', $privacyData );
unset( $appData['./nino/elements/cache'] );
check( 'an activation, which an update and a first switch-on are, still seeds the elements of a type the project has', ( static function() use ( &$appData, $privacyCut ): bool {
	\Nino\Filesystem::putFileContent( $appData, '/elements/privacy.php', $privacyCut );
	unset( $appData['./nino/elements/cache'] );
	\Nino\Features::activate( $appData, 'sample' );
	return isset( \Nino\Filesystem::getFileContent( $appData, '/elements/privacy.php', [] )['*']['sample'] ) === true;
} )() );
\Nino\Filesystem::putFileContent( $appData, '/elements/privacy.php', $privacyData );
unset( $appData['./nino/elements/cache'] );

// A unit that brings a type by 'elementTypes' and elements of it by 'elements': with the type file gone from the project the type is missing, and
// it comes with both elements - whether the type is there is read before the unit's own copy of its file puts it there
$zzUnit = $sandbox. '/zz-unit';
mkdir( $zzUnit. '/elements', 0755, true );
file_put_contents( $zzUnit. '/zz.php', "<?php return [ 'title' => 'Zz', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ], '*' => [], 'de_DE' => [] ];" );
file_put_contents( $zzUnit. '/manifest.php', "<?php return [ 'elementTypes' => [ 'zz.php' ], 'elements' => [ 'zz' => 'elements/zz.php' ] ];" );
file_put_contents( $zzUnit. '/elements/zz.php', "<?php return [ '*' => [ 'a' => [], 'b' => [] ], 'de_DE' => [ 'a' => [ 'title' => 'A' ], 'b' => [ 'title' => 'B' ] ] ];" );
$zzRoutes = [];
$zzBlacklist = [];
$zzConfig = [];
$zzReport = [];
$zzLocales = [ 'de_DE' ];
$zzTypeFile = \Nino\Filesystem::path( $appData, '/elements/zz.php' );
@unlink( $zzTypeFile );
unset( $appData['./nino/elements/cache'] );
$zzApplied = \Nino\Features::applyUnit( $appData, $zzUnit, $zzLocales, $zzRoutes, $zzBlacklist, $zzConfig, false, $zzReport, true );
$zzData = \Nino\Filesystem::getFileContent( $appData, '/elements/zz.php', [] );
check( 'a type the unit brings with elements, gone from the project, is back with both elements after applying the unit once more', $zzApplied === true && is_file( $zzTypeFile ) === true
	&& isset( $zzData['*']['a'], $zzData['*']['b'] ) === true && $zzReport['elements']['added'] === 2 );
\Nino\Filesystem::removeDir( $zzUnit );
@unlink( $zzTypeFile );
unset( $appData['./nino/elements/cache'] );

// What an activation would do besides placing the unit is not what this asks for: it is refused, in a code of its own
check( 'a feature without a unit is refused in a code of its own, not answered with an empty report', ( static function() use ( &$appData ): bool {
	callFeatures( $appData, 'apiActivate', [ 'key' => 'boxy' ] );
	[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'boxy' ] );
	callFeatures( $appData, 'apiDeactivate', [ 'key' => 'boxy' ] );
	return $status === 400 && $body['code'] === 'features_reapply_unit' && isset( $body['applied'] ) === false;
} )() );
$modulesNow = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/modules'];
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ): array { $content['/nino/modules'] = array_values( array_diff( $content['/nino/modules'], [ '\\Nino\\Modules\\Helper' ] ) ); return $content; } );
$appData['/nino/modules'] = array_values( array_diff( $modulesNow, [ '\\Nino\\Modules\\Helper' ] ) );
unset( $appData['./nino/features/all'] );
$treeBefore = [ \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ), \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] ) ];
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'a requirement that is off is refused with its name, and nothing is switched on, placed or recorded', $status === 400 && $body['code'] === 'features_reapply_requires' && $body['params'] === [ 'Helper' ]
	&& $treeBefore === [ \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ), \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] ) ]
	&& \Nino\Features::get( $appData, 'helper' )['active'] === false );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ) use ( $modulesNow ): array { $content['/nino/modules'] = $modulesNow; return $content; } );
$appData['/nino/modules'] = $modulesNow;
unset( $appData['./nino/features/all'] );
$helperState = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['helper'];
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ): array { $content['/nino/features']['helper']['version'] = '0.0.1'; return $content; } );
$appData['/nino/features']['helper']['version'] = '0.0.1';
unset( $appData['./nino/features/all'] );
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'a requirement with an update waiting is refused the same way, and its migration does not run', $status === 400 && $body['code'] === 'features_reapply_requires' && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['helper']['version'] === '0.0.1' );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ) use ( $helperState ): array { $content['/nino/features']['helper'] = $helperState; return $content; } );
$appData['/nino/features']['helper'] = $helperState;
unset( $appData['./nino/features/all'] );
$helperDir = \Nino\Features::dir(). '/Helper';
rename( $helperDir, $helperDir. '.away' );
unset( $appData['./nino/features/all'] );
try {
	[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
}
finally {
	rename( $helperDir. '.away', $helperDir );
	unset( $appData['./nino/features/all'] );
}
check( 'a feature that cannot run here - its requirement is gone from the directory - is refused with the reason, and nothing is placed', $status === 400 && $body['code'] === 'features_reapply_problems' && str_contains( $body['params'][0] ?? '', 'helper' ) === true );
check( '...and the codes have a sentence in both interface languages, with the names in it', ( static function(): bool {
	foreach( [ 'en_US', 'de_DE' ] as $locale ) {
		$words = require dirname( __DIR__ ). '/_admin/Nino/Modules/Features/text/'. $locale. '.php';
		foreach( [ 'features_reapply_unit', 'features_reapply_problems', 'features_reapply_requires' ] as $code )
			if( ( $words['[[/_admin/error/'. $code. ']]'] ?? '' ) === '' )
				return false;
		if( str_contains( $words['[[/_admin/error/features_reapply_requires]]'], '%s' ) === false || str_contains( $words['[[/_admin/error/features_reapply_problems]]'], '%s' ) === false )
			return false;
	}
	return true;
} )() );

// An update that waits is applied by the update, which runs the new version's migration: this must not take its place
$stateFile = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$stateWas = $stateFile['/nino/features']['sample'];
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ): array { $content['/nino/features']['sample']['version'] = '1.1.0'; return $content; } );
$appData['/nino/features']['sample']['version'] = '1.1.0';
unset( $appData['./nino/features/all'] );
[ $status, $body ] = callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] );
check( 'a feature with an update waiting is refused, and nothing is placed or recorded', $status === 400 && $body['code'] === 'features_reapply_update'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['version'] === '1.1.0' );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ) use ( $stateWas ): array { $content['/nino/features']['sample'] = $stateWas; return $content; } );
$appData['/nino/features']['sample'] = $stateWas;
unset( $appData['./nino/features/all'] );
check( '...and with the version recorded again it is not an update any more', callFeatures( $appData, 'apiReapply', [ 'key' => 'sample' ] )[0] === 200 );

// A shortcode used everywhere is a list nobody reads to the end: ten places are
// named and the total says how many there are
for( $n = 1; $n <= 12; $n++ )
	file_put_contents( \Nino\Filesystem::path( $appData, '/templates/page-cap-'. sprintf( '%02d', $n ). '.tpl' ), '[sample]' );
$found = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] )[1]['found'];
check( 'at most ten places are named for one shortcode, the total counts all of them', count( $found ) === 1 && $found[0]['total'] === 16 && count( $found[0]['places'] ) === 10 );
callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] );

// What the privacy policy still says about a feature that is switched off - or
// removed, for which see catalogue-smoke - is named when the Legal module is on:
// the sections the unit brought that nobody hid or deleted, by their titles in
// the language of the workbench. Nothing is deleted by switching off
check( 'while the Legal module is not on, nothing is said about the privacy policy', callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] )[1]['privacy'] === [] );
callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] );
$appData['/nino/modules'][] = '\\Nino\\Modules\\Legal';
\Nino\AppData::writeContentData( $appData, [ '/nino/modules' ] );
\Nino\Elements::updateElement( $appData, '/privacy/sample-more', [ 'hidden' => true ], '*' );
[ $status, $body ] = callFeatures( $appData, 'apiDeactivate', [ 'key' => 'sample' ] );
check( 'with it on, switching a feature off names the sections of the policy that still describe it - not the hidden one', $status === 200 && $body['privacy'] === [ 'Mein Beispiel' ] );
check( '...and the sections are all still there', ( \Nino\Elements::getElement( $appData, '/privacy/sample', 'de_DE' )['title'] ?? '' ) === 'Mein Beispiel' && ( \Nino\Elements::getElement( $appData, '/privacy/sample-more', 'de_DE' )['hidden'] ?? false ) === true );
callFeatures( $appData, 'apiActivate', [ 'key' => 'sample' ] );
$appData['/nino/modules'] = array_values( array_diff( $appData['/nino/modules'], [ '\\Nino\\Modules\\Legal' ] ) );

// Settings through the action
[ $status, $body ] = callFeatures( $appData, 'apiSettings', [ 'key' => 'sample', 'fields' => [ 'limit' => '99', 'contact' => 'nope', 'title' => 'Not' ] ] );
check( 'a bad form is a 400 naming every rejected field, the first of them as the field the answer points at, and nothing is written', $status === 400 && $body['error'] === 'limit: must be at most 50; contact: must be an email address' && ( $body['field'] ?? null ) === 'limit'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['settings']['title'] === 'Again' );
check( '...and says each refusal as a code with the limit that belongs in its sentence, for every field it names, beside the English for a log, in the words of the workbench for the line', ( $body['code'] ?? null ) === 'features_settings'
	&& ( $body['problems'] ?? null ) === [ 'limit' => [ 'code' => 'max', 'params' => [ 50 ] ], 'contact' => [ 'code' => 'email', 'params' => [] ] ] );

[ $status, $body ] = callFeatures( $appData, 'apiSettings', [ 'key' => 'sample', 'fields' => [ 'enabled' => false, 'limit' => '12', 'contact' => 'a@example.com', 'mode' => 'safe', 'apiKey' => '', 'hosts' => "x.example\n\ny.example" ] ] );
$fields = array_column( $body['feature']['settings'] ?? [], null, 'name' );
$stored = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['sample']['settings'];
check( 'a good form is persisted in one write and echoed back typed', $status === 200 && $fields['limit']['value'] === 12 && $fields['enabled']['value'] === false && $fields['contact']['value'] === 'a@example.com'
	&& $fields['mode']['value'] === 'safe' && $fields['hosts']['value'] === [ 'x.example', 'y.example' ] && $stored['limit'] === 12 && $stored['enabled'] === false && $stored['hosts'] === [ 'x.example', 'y.example' ] );
check( 'a field the form did not send keeps its value', $fields['title']['value'] === 'Again' && $stored['title'] === 'Again' );
check( 'the secret posted empty is kept, and still never echoed', $fields['apiKey']['set'] === true && array_key_exists( 'value', $fields['apiKey'] ) === false && $stored['apiKey'] === 'k-1' );
// A listener of '/nino/admin/action' sees that a secret was posted, never which: the
// fields the manifest types 'secret' reach it blank, the others as they were
$announced = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/action', static function( array &$appData, array &$event ) use ( &$announced ): void {
	$announced[] = $event;
} );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'key' => 'sample', 'fields' => [ 'limit' => '13', 'apiKey' => 'k-secret-2', 'title' => 'Seen' ] ], 'features/settings' );
check( 'features/settings reaches a listener with the manifest\'s secret blank and the other fields as posted', count( $announced ) === 1 && $status === 200
	&& ( $announced[0]['data']['fields'] ?? null ) === [ 'limit' => '13', 'apiKey' => '', 'title' => 'Seen' ] && ( $announced[0]['data']['key'] ?? null ) === 'sample' && str_contains( json_encode( $announced ), 'k-secret-2' ) === false );
check( '...while the secret itself was stored', \Nino\Features::setting( $appData, 'sample', 'apiKey' ) === 'k-secret-2' );
ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'key' => 'sample', 'fields' => [ 'apiKey' => 'k-1', 'limit' => '12' ] ], 'features/settings' );
check( '...and the same for the next post, the order of the fields being the poster\'s', ( $announced[1]['data']['fields'] ?? null ) === [ 'apiKey' => '', 'limit' => '12' ] && \Nino\Features::setting( $appData, 'sample', 'apiKey' ) === 'k-1' );
unset( $appData['./nino/callbacks']['/nino/admin/action'], $_POST['action'] );

check( 'fields has to be an array, the key a known feature', callFeatures( $appData, 'apiSettings', [ 'key' => 'sample', 'fields' => 'limit=1' ] ) === [ 400, [ 'error' => 'no fields posted' ] ]
	&& callFeatures( $appData, 'apiSettings', [ 'key' => 'nope', 'fields' => [] ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ]
	&& callFeatures( $appData, 'apiSettings', [ 'fields' => [] ] ) === [ 400, [ 'error' => 'unknown feature', 'code' => 'features_unknown' ] ] );
check( 'the activity log names the feature, and a read logs nothing', \Nino\Modules\Features\Admin::log( 'features/activate', [ 'key' => 'sample' ] ) === 'Activate feature "sample"'
	&& \Nino\Modules\Features\Admin::log( 'features/settings', [ 'key' => 'sample' ] ) === 'Edit settings of feature "sample"' && \Nino\Modules\Features\Admin::log( 'features/list', [] ) === ''
	&& \Nino\Modules\Features\Admin::log( 'features/install', [ 'key' => 'sample', 'version' => '1.3.0' ] ) === 'Install feature "sample" 1.3.0' && \Nino\Modules\Features\Admin::log( 'features/catalogue', [] ) === '' );

// The catalogue, switched off: the one catalogue answer that reads no
// catalogue and installs nothing - this run's features directory is the
// checkout's fixtures. The panel phrases it itself, in the session locale,
// reading its words through the project path (Admin::textFills()), which
// here has to be the checkout's; the rest of the catalogue half is
// tests/catalogue-smoke.php's, over a features directory of its own
$off = $appData;
$off['/nino/catalogue/url']			= '';
$off['./nino/filesystem/path']	= dirname( __DIR__ );
$offWords = (array) include dirname( __DIR__ ). '/_admin/Nino/Modules/Features/text/de_DE.php';
check( 'apiCatalogue with the catalogue switched off is a 400 in the panel\'s own words, in the session locale, and apiList says the same with an empty catalogueUrl and no cached catalogue',
	callFeatures( $off, 'apiCatalogue' ) === [ 400, [ 'error' => $offWords['[[/_admin/features/error/catalogue-off]]'] ] ]
	&& callFeatures( $off, 'apiList' )[1]['catalogueUrl'] === '' && callFeatures( $off, 'apiList' )[1]['catalogue'] === null );


// --- The record of a feature that is removed keeps the names of its components ---------------------------------

echo "Features::remove - the record keeps the names of the components\n";

// A feature of this run's own below the fixtures: it is made here and goes with the run, and a removal takes nothing of the fixtures
$cardsDir = \Nino\Features::dir(). '/Cards';
register_shutdown_function( static fn() => \Nino\Filesystem::removeDir( $cardsDir ) );
$cards = static function() use ( $cardsDir ): void {

	foreach( [ 'cards-box', 'cards-row', '.cards-hidden', 'Not A Name' ] as $folder )
		mkdir( $cardsDir. '/components/'. $folder, 0755, true );

	file_put_contents( $cardsDir. '/components/readme.txt', 'a file is no component' );
	file_put_contents( $cardsDir. '/Cards.php', "<?php\nnamespace Nino\\Modules { class Cards {} }\n" );
	file_put_contents( $cardsDir. '/feature.php', "<?php\nreturn [ 'key' => 'cards', 'name' => 'Cards', 'version' => '1.0.0' ];\n" );
};
$cardsRecord = static fn() => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/features']['cards'] ?? null;

$cards();
unset( $appData['./nino/features/all'] );
$on = \Nino\Features::activate( $appData, 'cards' );
check( 'a feature that is switched on has its version and its settings in the record and no names of components', $on === true && $cardsRecord() === [ 'version' => '1.0.0', 'settings' => [] ] );
$off = \Nino\Features::deactivate( $appData, 'cards' );
$gone = \Nino\Features::remove( $appData, 'cards' );
check( 'removed, it leaves the record with its version and its settings and the names of the folders of components/ that are names of components, each once, sorted: no hidden folder, no file, no name that is none',
	$off === true && $gone === true && is_dir( $cardsDir ) === false && $cardsRecord() === [ 'version' => '1.0.0', 'settings' => [], 'components' => [ 'cards-box', 'cards-row' ] ]
	&& ( $appData['/nino/features']['cards']['components'] ?? null ) === [ 'cards-box', 'cards-row' ] );

// Put back: the directory is the feature, the names are the ones it has; switched on, the record is the one of a feature that is on
$cards();
unset( $appData['./nino/features/all'] );
check( 'put back and off, the feature is listed and the record still carries the names it was left with',
	\Nino\Features::get( $appData, 'cards' )['active'] === false && $cardsRecord()['components'] === [ 'cards-box', 'cards-row' ] );
check( '...switched on, the record has no names of components: the directory is what says which a feature brings', \Nino\Features::activate( $appData, 'cards' ) === true && $cardsRecord() === [ 'version' => '1.0.0', 'settings' => [] ] );
\Nino\Features::deactivate( $appData, 'cards' );
\Nino\Features::remove( $appData, 'cards' );
check( '...and removed once more it has them', $cardsRecord()['components'] === [ 'cards-box', 'cards-row' ] );

// A feature without a folder components/ leaves none
$cards();
\Nino\Filesystem::removeDir( $cardsDir. '/components' );
unset( $appData['./nino/features/all'] );
\Nino\Features::activate( $appData, 'cards' );
\Nino\Features::deactivate( $appData, 'cards' );
\Nino\Features::remove( $appData, 'cards' );
check( 'a feature that brings no component leaves no key of names in its record', $cardsRecord() === [ 'version' => '1.0.0', 'settings' => [] ] );
unset( $appData['/nino/features']['cards'] );
ninoWarnings();

// --- A block that the project or the theme puts out ---------------------------------------------------------

echo "Features::componentProblems and coveredBlocks - a block that the project or the theme has the key of\n";

// Three features of this run's own below the fixtures, made here and gone with the run: one that brings the component the blocks stand on, the theme (the feature of the key 'theme'), and a second feature
$coverFeatures = [ 'Covbase' => 'cov-base', 'Theme' => 'theme', 'Covmore' => 'cov-more' ];
register_shutdown_function( static function() use ( $coverFeatures ): void {

	foreach( array_keys( $coverFeatures ) as $directory )
		\Nino\Filesystem::removeDir( \Nino\Features::dir(). '/'. $directory );
} );

$coverBlock = static function( string $dir, string $key ): void {

	mkdir( $dir. '/'. $key. '/text', 0755, true );
	file_put_contents( $dir. '/'. $key. '/block.json', json_encode( [ 'name' => [ 'de_DE' => 'Probe', 'en_US' => 'Probe' ], 'description' => [ 'de_DE' => 'Eine Probe', 'en_US' => 'A probe' ], 'category' => 'content', 'rank' => 5, 'images' => [] ] ) );
	file_put_contents( $dir. '/'. $key. '/block.tpl', '[cov-wrap id="probe"][/cov-wrap]' );
	file_put_contents( $dir. '/'. $key. '/text/de_DE.json', '{}' );
	file_put_contents( $dir. '/'. $key. '/text/en_US.json', '{}' );
};

foreach( $coverFeatures as $directory => $key ) {

	$dir = \Nino\Features::dir(). '/'. $directory;
	mkdir( $dir. '/components', 0755, true );
	file_put_contents( $dir. '/'. $directory. '.php', "<?php\nnamespace Nino\\Modules { class ". $directory. " {} }\n" );
	file_put_contents( $dir. '/feature.php', "<?php\nreturn [ 'key' => '". $key. "', 'name' => [ 'en_US' => '". $directory. " feature', 'de_DE' => '". $directory. "-Feature' ], 'version' => '1.0.0' ];\n" );
}

$dir = \Nino\Features::dir(). '/Covbase';
mkdir( $dir. '/components/cov-wrap', 0755, true );
mkdir( $dir. '/groups/cov', 0755, true );
file_put_contents( $dir. '/components/cov-wrap/component.php', "<?php\nreturn [ 'group' => 'cov', 'label' => [ 'de_DE' => 'Rahmen', 'en_US' => 'Frame' ], 'in' => [ 'page' ], 'offers' => [], 'block' => 'page', 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '', 'label' => 'Id' ] ] ];\n" );
file_put_contents( $dir. '/components/cov-wrap/template.tpl', '<section>[[content]]</section>' );
file_put_contents( $dir. '/groups/cov/group.php', "<?php\nreturn [ 'label' => [ 'de_DE' => 'Rahmen', 'en_US' => 'Frame' ], 'tokens' => [] ];\n" );

foreach( [ 'theme-key' => [ 'cov-more', 'theme' ], 'feature-key' => [ 'cov-base', 'cov-more' ], 'project-key' => [ 'cov-more' ] ] as $blockKey => $owners )
	foreach( $owners as $owner )
		$coverBlock( \Nino\Features::dir(). '/'. array_search( $owner, $coverFeatures, true ). '/blocks', $blockKey );

$coverSite = ninoSandbox( 'covered' );
$coverSite['./nino/filesystem/path'] = dirname( __DIR__ );
$coverSite['/nino/modules'] = [ '\\Nino\\Modules\\Theme', '\\Nino\\Modules\\Covbase', '\\Nino\\Modules\\Covmore' ];
$coverBlock( ninoSandboxDir( $coverSite ). '/private/blocks', 'project-key' );
ninoWarnings();
unset( $coverSite['./nino/features/all'], $coverSite['./nino/features/listed'] );
\Nino\Features::registerComponents( $coverSite );
$coverWhy = static fn( string $origin ): string => 'the key is the one of the block of "'. $origin. '" already';
$coverProblems = static fn( string $key ): array => array_values( array_filter( \Nino\Features::componentProblems( $coverSite, $key ), static fn( string $problem ): bool => str_starts_with( $problem, 'block "' ) ) );

$coverRejected = \Nino\Blocks::rejected( $coverSite );
ksort( $coverRejected );
check( 'the blocks of the fixtures are read: the theme, and the project, have the key of a block of a feature - and of the other feature the one that stands first in the modules has it',
	$coverRejected === [ 'cov-more/feature-key' => $coverWhy( 'cov-base' ), 'cov-more/project-key' => $coverWhy( 'project' ), 'cov-more/theme-key' => $coverWhy( 'theme' ) ] );
check( 'componentProblems() has no sentence for a block that the theme puts out or the project puts out, and the sentence for one that another feature puts out',
	$coverProblems( 'cov-more' ) === [ 'block "feature-key": '. $coverWhy( 'cov-base' ) ] && $coverProblems( 'cov-base' ) === [] && $coverProblems( 'theme' ) === [] );
check( 'coveredBlocks() has the blocks that the project or the theme puts out, with the name of the one that has the key in the language asked for, and none for the block another feature puts out, for the feature that has no such block, for one that is off and for one that is none',
	\Nino\Features::coveredBlocks( $coverSite, 'cov-more', 'de_DE' ) === [ [ 'block' => 'project-key', 'of' => 'project', 'by' => 'Projekt' ], [ 'block' => 'theme-key', 'of' => 'theme', 'by' => 'Theme-Feature' ] ]
	&& \Nino\Features::coveredBlocks( $coverSite, 'cov-more', 'en_US' ) === [ [ 'block' => 'project-key', 'of' => 'project', 'by' => 'Project' ], [ 'block' => 'theme-key', 'of' => 'theme', 'by' => 'Theme feature' ] ]
	&& \Nino\Features::coveredBlocks( $coverSite, 'cov-base', 'en_US' ) === [] && \Nino\Features::coveredBlocks( $coverSite, 'theme', 'en_US' ) === [] && \Nino\Features::coveredBlocks( $coverSite, 'nope', 'en_US' ) === []
	&& ( static function() use ( $coverSite ): bool { $coverSite['/nino/modules'] = [ '\\Nino\\Modules\\Theme', '\\Nino\\Modules\\Covbase' ]; unset( $coverSite['./nino/features/all'], $coverSite['./nino/features/listed'], $coverSite['./nino/blocks/state'] ); return \Nino\Features::coveredBlocks( $coverSite, 'cov-more', 'en_US' ) === []; } )() );
ninoWarnings();

ninoDone( $appData );
