<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-smoke.php		Dependency-free smoke test for the workbench's shell and content panels
 *											(_admin/Admin.php) - the Text editor's blacklist
 *											filtering and html sanitizer in particular, since a
 *											mistake there could leak unsafe markup into the live
 *											site (values are inserted raw, unescaped, via [[key]]
 *											fills). Runs against an isolated sandbox directory,
 *											never touches the real project data.
 *
 *	Usage: php tests/admin-smoke.php
 */

require __DIR__. '/harness.php';

/** The app data of a second process on the sandbox of the suite: another request, with nothing of what this one read */
function peerApp( string $sandbox ): array {

	$peer = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $peer );

	$peer['./nino/filesystem/path']				= $sandbox;
	$peer['./nino/filesystem/configpath']	= $sandbox. '/private';
	$peer['./nino/filesystem/contentpath']	= $sandbox. '/private';
	$peer['./nino/filesystem/publicpath']	= $sandbox. '/public';
	$peer['./nino/locales/current']				= 'de_DE';
	$peer['/nino/locales/native']					= 'de_DE';
	$peer['/nino/locales/available']			= [ 'de_DE', 'en_US' ];
	$peer['/nino/dir']										= '';
	$peer['/nino/modules']								= [];
	$peer['/nino/install/texts']					= \Nino\VERSION;
	$peer['./nino/test/sandbox']					= $sandbox;
	$peer['/nino/images/webp']						= false;

	return $peer;
}

/** A second process: php admin-smoke.php peer <mode> <sandbox> <json>. Start it, then end it for what it printed */
function peerStart( string $mode, string $sandbox, array $args ): array {

	$process = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. sys_get_temp_dir(), __FILE__, 'peer', $mode, $sandbox, (string) json_encode( $args ) ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );

	return [ $process, $pipes ];
}

/** Whether the second process still runs: a wait for it ends when it has ended, so that a process that never gets as far as the signal fails the checks that follow and hangs nothing */
function peerRuns( array $peer ): bool {
	return (bool) ( proc_get_status( $peer[0] )['running'] ?? false );
}

function peerEnd( array $peer ): string {

	$out = stream_get_contents( $peer[1][1] ). stream_get_contents( $peer[1][2] );
	fclose( $peer[1][1] );
	fclose( $peer[1][2] );
	proc_close( $peer[0] );

	return trim( $out );
}

/** A second process from start to end: what it answered, decoded */
function peerRun( string $mode, string $sandbox, array $args ): array {
	return (array) json_decode( peerEnd( peerStart( $mode, $sandbox, $args ) ), true );
}

/** Whether a process waits for the lock of a path of the sandbox: /proc/locks lists a waiter with "->" on the inode of its lock file */
function lockWaits( array &$appData, string $virtual ): bool {

	clearstatcache();
	$inode = @fileinode( \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( \Nino\Filesystem::lockKey( $appData, $virtual ) ). '.lock' );

	if( $inode === false )
		return false;

	foreach( file( '/proc/locks' ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/:'. $inode. ' /', $line ) === 1 )
			return true;

	return false;
}

// The second process of a race: the panel's upload or removal of a picture for an account of its own, or the lock of a type file held until the
// file that says go is there
if( ( $argv[1] ?? '' ) === 'peer' ) {

	[ , , $mode, $sandbox, $json ] = $argv;
	$args	= json_decode( $json, true );
	$peer	= peerApp( $sandbox );

	// 'pauseField': the callback of a field of the model says so by a file and waits for another, under the lock of the type file;
	// 'pauseCommitted': the committed hook does, after the lock is let go
	// 'vetoPause': the callback of the update of the type says so by a file, waits for another and vetoes the write
	if( isset( $args['vetoPause'] ) === true ) {

		$wait = $args['vetoPause'];
		\Nino\Callbacks::registerCallback( $peer, '/nino/elements/'. $wait['type']. '/update', static function( array &$appData, mixed &$data ) use ( $wait ): bool {
			file_put_contents( $wait['paused'], 'paused' );
			while( is_file( $wait['go'] ) === false )
				usleep( 2000 );
			return false;
		} );
	}

	foreach( [ 'pauseField' => null, 'pauseCommitted' => '/nino/elements/committed' ] as $pause => $hook ) {

		if( isset( $args[$pause] ) === false )
			continue;

		$wait = $args[$pause];
		\Nino\Callbacks::registerCallback( $peer, $hook ?? $wait['uri'], static function( array &$appData, mixed &$data ) use ( $wait ): mixed {
			file_put_contents( $wait['paused'], 'paused' );
			while( is_file( $wait['go'] ) === false )
				usleep( 2000 );
			return null;
		} );
	}

	if( $mode === 'upload' || $mode === 'removeimage' ) {

		// The account of the suite, as config.php holds it: this request signs in and makes none
		ninoBoot( $peer );
		\Nino\Auth::loginUser( $peer, 'admin@example.com', 'correct horse battery staple' );

		[ $status, $body ] = $mode === 'upload'
			? callUploadImage( $peer, $args['data'], ( $args['alpha'] ?? false ) === true, (int) ( $args['variant'] ?? 0 ) )
			: ninoCall( $peer, [ \Nino\Modules\Elements\Admin::class, 'apiRemoveImage' ], $args['data'] );

		echo json_encode( [ 'status' => $status, 'body' => $body ] );
	}

	if( $mode === 'save' ) {
		$result = \Nino\Elements::save( $peer, $args['type'], $args['uri'], $args['locale'], $args['fields'], $args['options'] ?? [] );
		echo json_encode( [ 'ok' => $result['ok'], 'code' => $result['code'] ?? '' ] );
	}

	if( $mode === 'hold' ) {

		$file = '/elements/'. $args['type']. '.php';

		if( \Nino\Filesystem::lockFile( $peer, $file ) === false )
			exit( 1 );

		file_put_contents( $args['locked'], 'locked' );

		while( is_file( $args['go'] ) === false )
			usleep( 2000 );

		// 'replace': another picture under another name, written under the lock as the upload of another format would
		if( ( $args['then'] ?? '' ) === 'replace' ) {
			$new = 'elements/'. $args['type']. '/'. $args['uri']. '.40x40.png';
			\Nino\Images::restore( $peer, $new, 'png bytes of the holder' );
			\Nino\Elements::updateElement( $peer, '/'. $args['type']. '/'. $args['uri'], [ $args['key'] => $new ], 'de_DE' );
		}

		\Nino\Filesystem::unlockFile( $peer, $file );
	}

	exit( 0 );
}

$appData = ninoSandbox( 'admin' );
$sandbox = ninoSandboxDir( $appData );
mkdir( $sandbox. '/private/text', 0777, true );

// The day of the daily backup, taken once and fixed through the key the module reads it from: a suite that crosses midnight is a run of one day, and the checks
// below name this day, not date(), which moves under them
$suiteDay = date( 'Y-m-d' );
$appData['./nino/backups/today'] = $suiteDay;

// A key already longer than MAX_MAXLENGTH - MAXLENGTH_BUFFER, to prove the computed
// maxlength is capped at MAX_MAXLENGTH rather than growing past it
$longValue = str_repeat( 'x', 1900 );

file_put_contents( $sandbox. '/private/text/global.php', '<?php return [ \'[[/project/company/general/name]]\' => \'Acme\', \'[[/project/website/html/lang]]\' => \'de\' ];' );
file_put_contents( $sandbox. '/private/text/de_DE.php', '<?php return [ \'[[/home/h2]]\' => \'<span>Hallo</span> Welt.\', \'[[/home/plain]]\' => \'Ein Satz.\', \'[[/home/long]]\' => \''. $longValue. '\' ];' );
file_put_contents( $sandbox. '/private/text/en_US.php', '<?php return [ \'[[/home/h2]]\' => \'<span>Hi</span> World.\', \'[[/home/plain]]\' => \'A sentence.\' ];' );
file_put_contents( $sandbox. '/private/text/blacklist.php', '<?php return [ \'/project/website/html/lang\' ];' );

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$appData['/nino/dir']				= '';
$appData['/nino/auth/maxtries']					= 3;
$appData['/nino/auth/cooldown']					= 3600;
$appData['/nino/auth/user']							= [];
// A set-up project: the shell serves the workbench, not the wizard
$appData['/nino/install/completed']			= true;
// The optional kernel module whose /_admin panel the sections below
// exercise - a panel exists in the editor exactly while its module is
// active (see Admin::panels()), so it has to be switched on here the way a
// project's config.php would
$appData['/nino/modules'][]							= '\\Nino\\Modules\\Form';
// The two roles the wizard writes (see Roles::defaults()), read off this
// registry: the Editor role holds the module's content permission too
$appData['/nino/auth/roles']						= \Nino\Modules\Users\Roles::defaults( $appData );
// ...and as config.php holds them, which is what a role action decides against
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/roles' ] );

// '/*' - the main test account throughout this file exercises every module,
// same shape as config.php's real seeded admin (full access)
ninoUser( $appData, 'admin@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- Text::apiKeys ------------------------------------------------------

echo "Text::apiKeys\n";

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiKeys' ] );
$keys = $body['keys'] ?? [];

$byKey = [];
foreach( $keys as $entry )
	$byKey[$entry['key']] = $entry;

check( 'blacklisted key is excluded', isset( $byKey['/project/website/html/lang'] ) === false );
check( 'global key is included and flagged global', ( $byKey['/project/company/general/name']['global'] ?? null ) === true );
check( 'locale key is included and flagged non-global', ( $byKey['/home/h2']['global'] ?? null ) === false );
check( 'a key with existing markup is auto-flagged html', ( $byKey['/home/h2']['html'] ?? null ) === true );
check( 'a key without markup is not flagged html', ( $byKey['/home/plain']['html'] ?? null ) === false );
check( 'maxlength is at least the min floor', ( $byKey['/home/plain']['maxlength'] ?? 0 ) >= 150 );
check( 'maxlength is capped at 2000 for a key already longer than that, not grown past it', ( $byKey['/home/long']['maxlength'] ?? 0 ) === 2000 );
check( 'a derived limit is \Nino\Text::maxlength() of the longest value, the one formula', ( $byKey['/home/plain']['maxlength'] ?? 0 ) === \Nino\Text::maxlength( strlen( 'A sentence.' ) ) && ( $byKey['/home/long']['maxlength'] ?? 0 ) === \Nino\Text::maxlength( 1900 ) );
check( 'Text::apiKeys exposes the session-remembered locale, defaulting to native', ( $body['selectedLocale'] ?? null ) === 'de_DE' );

echo "\n";


// --- Text::apiKeys - what the form needs to arrange the keys -------------------

echo "Text::apiKeys - the order a template reads the keys in, the pages, the names of the templates\n";

$templatesDir = $sandbox. '/private/templates';
mkdir( $templatesDir, 0777, true );
file_put_contents( $templatesDir. '/page-home.tpl', "<!-- nino:template-name Start -->\n<h1>[[/template/page-home/welcome/title]]</h1>\n<p>[[/template/page-home/intro/text]]</p>\n<i>[[/project/company/general/name]]</i> [[/template/page-home/[[dynamic]]/x]] [[/template/common/label/name]] [[/template/common/label/email]]" );
file_put_contents( $templatesDir. '/page-legal.de_DE.tpl', '<p>[[/project/company/general/name]]</p>' );
file_put_contents( $templatesDir. '/.demo-catalogue.tpl', '<p>[[/project/company/general/name]]</p>' );
file_put_contents( $templatesDir. '/page-more.tpl', '<p>[[/feature/shop/cart/title]] [[/feature/shop/cart/text]] [[/feature/shop/own/note]] [[/module/form/info/success]] [[/module/form/info/error]]</p>' );
// A feature that reads some of its own keys in its own template, the rest in the project's
$featureDir = $sandbox. '/shop-feature';
mkdir( $featureDir. '/templates', 0777, true );
file_put_contents( $featureDir. '/templates/shop-cart.tpl', '<p>[[/feature/shop/cart/text]] [[/feature/shop/cart/title]]</p>' );
$appData['./nino/features/all'] = [ 'shop' => [ 'key' => 'shop', 'dir' => $featureDir, 'name' => [ 'en_US' => 'Shop', 'de_DE' => 'Laden' ] ] ];
file_put_contents( $templatesDir. '/page-Foo.tpl', '<p>[[/template/page-Foo/a/b]]</p>' );
file_put_contents( $templatesDir. '/frame-header.tpl', '<nav>[[/template/frame-header/navigation/label]]</nav>' );
$configFile = $sandbox. '/private/config.php';
$configBefore = is_file( $configFile ) === true ? file_get_contents( $configFile ) : null;
file_put_contents( $configFile, '<?php return [ \'/nino/http/routes\' => [
	\'GET://home\' => [ \'uri\' => \'/home\', \'body\' => \'[template /templates/page-home]\' ],
	\'GET://legal\' => [ \'uri\' => \'/legal\', \'body\' => \'[template /templates/page-legal.[[/nino/http/response/locale]]]\' ],
	\'GET://robots.txt\' => [ \'uri\' => \'/robots.txt\', \'body\' => \'[template /templates/robots]\' ],
	\'GET://.demo-catalogue\' => [ \'uri\' => \'/.demo-catalogue\', \'body\' => \'[template /templates/.demo-catalogue]\' ],
] ];' );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [
	'[[/template/page-home/welcome/title]]' => 'Willkommen', '[[/template/page-home/intro/text]]' => 'Los geht\'s', '[[/_nino/webpage/home/name]]' => 'Start', '[[/_admin/elements/field/x/y]]' => 'Hidden by being the workbench\'s',
	'[[/template/common/label/name]]' => 'Name', '[[/template/common/label/email]]' => 'E-Mail',
	'[[/feature/shop/cart/title]]' => 'Warenkorb', '[[/feature/shop/cart/text]]' => 'Dein Warenkorb', '[[/feature/shop/own/note]]' => 'Hinweis',
	'[[/module/form/info/success]]' => 'Gesendet', '[[/module/form/info/error]]' => 'Fehler',
] );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiKeys' ] );
$keysBody = array_column( $body['keys'], 'key' );

check( 'the words of the workbench are no text of the site: /_admin keys are not listed', in_array( '/_admin/elements/field/x/y', $keysBody, true ) === false && in_array( '/template/page-home/welcome/title', $keysBody, true ) === true );
check( 'order says where a template first reads a key - the title of the home page before its text, as the template has them',
	isset( $body['order']['/template/page-home/welcome/title'], $body['order']['/template/page-home/intro/text'] ) === true && $body['order']['/template/page-home/welcome/title'] < $body['order']['/template/page-home/intro/text'] );
check( '...a key no template reads literally has none', isset( $body['order']['/_nino/webpage/home/name'] ) === false );
check( '...a project key is looked up in the project\'s templates, in the order of their file names: the third file here, after frame-header.tpl and page-Foo.tpl', ( $body['order']['/project/company/general/name'] ?? 0 ) >= 20000000 && ( $body['order']['/project/company/general/name'] ?? 0 ) < 30000000 );
check( '/template/common is read by every template, so it has a position though no file is named common',
	isset( $body['order']['/template/common/label/name'], $body['order']['/template/common/label/email'] ) === true && $body['order']['/template/common/label/name'] < $body['order']['/template/common/label/email'] );
check( 'pages are the stored routes that are pages, with the template, its category and the name it gives itself',
	array_column( $body['pages'], 'uri' ) === [ '/home', '/legal', '/.demo-catalogue' ] && $body['pages'][0] === [ 'uri' => '/home', 'httpUri' => '/home', 'template' => 'page-home', 'category' => 'page-home', 'templateName' => 'Start' ] );
check( '...the legal page, which picks its file by language, has no template to name and no category', $body['pages'][1]['template'] === '' && $body['pages'][1]['category'] === null && $body['pages'][1]['templateName'] === null );
check( '...the demo catalogue, a route to a template that is no page-* and has no category, is a page too, with neither: its details are its own, not the system\'s',
	$body['pages'][2] === [ 'uri' => '/.demo-catalogue', 'httpUri' => '/.demo-catalogue', 'template' => '.demo-catalogue', 'category' => null, 'templateName' => null ] && in_array( '/robots.txt', array_column( $body['pages'], 'uri' ), true ) === false );
check( 'templates are the files directly in templates/ whose name is a category - with the name a template gives itself, null where it gives none',
	$body['templates']['page-home'] === [ 'file' => 'page-home.tpl', 'name' => 'Start' ] && $body['templates']['frame-header'] === [ 'file' => 'frame-header.tpl', 'name' => null ] && isset( $body['templates']['page-Foo'] ) === false && isset( $body['templates']['page-legal.de_DE'] ) === false );
check( 'a feature key is looked up in the templates of the feature first, then in the project\'s: what the feature reads itself comes first, in its order - the text of the cart before its title - and a key only the project\'s template reads after it',
	( $body['order']['/feature/shop/cart/text'] ?? 99999999 ) < 10000000 && $body['order']['/feature/shop/cart/text'] < $body['order']['/feature/shop/cart/title'] && ( $body['order']['/feature/shop/own/note'] ?? 0 ) >= 10000000 );
check( '...and a module key, which no template of the module reads here, in the project\'s, in the order they are read', isset( $body['order']['/module/form/info/success'], $body['order']['/module/form/info/error'] ) === true && $body['order']['/module/form/info/success'] < $body['order']['/module/form/info/error'] );
check( 'features says each installed feature\'s name, by its key, in the language of the workbench', $body['features'] === [ 'shop' => 'Laden' ] );

// ...and a config.php that holds the routes as null has no pages, as the reader took it before AppData::stored(): the list answers all the same
$routesStored = \Nino\AppData::stored( $appData, '/nino/http/routes' );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array { $config['/nino/http/routes'] = null; return $config; } );
[ $nullStatus, $nullBody ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiKeys' ] );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ) use ( $routesStored ): array { $config['/nino/http/routes'] = $routesStored; return $config; } );
check( 'a config.php that holds the routes as null has no pages, and the list of keys answers all the same', $nullStatus === 200 && ( $nullBody['pages'] ?? null ) === [] );

// What the log says of a batch: every group it touches, once, in the order the batch names them
check( 'the log names every group of a batch - a page\'s texts and its details together, a language\'s name, the project, a key somebody made up',
	\Nino\Modules\Text\Admin::log( 'text/savebatch', [ 'items' => [
		[ 'key' => '/template/page-home/welcome/title' ], [ 'key' => '/_nino/webpage/home/title' ], [ 'key' => '/template/page-home/intro/text' ], [ 'key' => '/_nino/webpage/about/team/name' ],
		[ 'key' => '/project/company/general/name' ], [ 'key' => '/_nino/locale/de_DE/name' ], [ 'key' => '/home/plain' ], [ 'key' => '' ],
	] ] ) === 'Edit Text /template/page-home, /_nino/webpage/home, /_nino/webpage/about/team, /project/company, /_nino/locale, /home, /-' );
check( '...and nothing for another action', \Nino\Modules\Text\Admin::log( 'text/keys', [] ) === '' );

foreach( [ 'page-home', 'page-legal.de_DE', 'page-Foo', 'frame-header', '.demo-catalogue', 'page-more' ] as $file )
	unlink( $templatesDir. '/'. $file. '.tpl' );
unlink( $featureDir. '/templates/shop-cart.tpl' );
rmdir( $featureDir. '/templates' );
rmdir( $featureDir );
unset( $appData['./nino/features/all'] );
rmdir( $templatesDir );
if( $configBefore === null )
	unlink( $configFile );
else
	file_put_contents( $configFile, $configBefore );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $texts ): array {
	foreach( [ '[[/template/page-home/welcome/title]]', '[[/template/page-home/intro/text]]', '[[/_nino/webpage/home/name]]', '[[/_admin/elements/field/x/y]]', '[[/template/common/label/name]]', '[[/template/common/label/email]]', '[[/feature/shop/cart/title]]', '[[/feature/shop/cart/text]]', '[[/feature/shop/own/note]]', '[[/module/form/info/success]]', '[[/module/form/info/error]]' ] as $key )
		unset( $texts[$key] );
	return $texts;
} );

echo "\n";


// --- Text::untranslatedCounts ------------------------------------------------

echo "Text::untranslatedCounts - what the Dashboard says is not translated yet\n";

/*	Counted per language of the site, the native one included: a key a language
	of the files has a text for and this one has none, an empty one or one of
	whitespace. Hidden keys and the language-independent ones are no
	translation work, and a key that is empty everywhere is nothing to translate	*/
check( 'one key of the sandbox lacks an English text, and that is all there is', \Nino\Modules\Text\Admin::untranslatedCounts( $appData ) === [ 'en_US' => 1 ] );

\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/gap/empty]]' => 'Leer', '[[/gap/blank]]' => '', '[[/gap/hidden]]' => 'Versteckt', '[[/gap/only-en]]' => '' ] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => $texts + [ '[[/gap/empty]]' => '', '[[/gap/only-en]]' => 'Only English' ] );
\Nino\Text::setBlacklisted( $appData, '/gap/hidden', true );
$gapAppData = $appData;
$gapAppData['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
$counts = \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData );
check( 'an empty value counts as untranslated, as an absent one does', ( $counts['en_US'] ?? 0 ) === 2 );
check( '...the native language is counted like the others: a key it has no text for that another language has is a gap there too, and only the languages of the site are counted', ( $counts['de_DE'] ?? 0 ) === 1
	&& array_diff( array_keys( $counts ), [ 'de_DE', 'en_US', 'fr_FR' ] ) === [] );
check( 'a configured language with no text file counts every text some language has - and not the hidden key, the global ones or a text that is empty everywhere', ( $counts['fr_FR'] ?? 0 ) === 5 );

\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => [ '[[/gap/empty]]' => 'Done' ] + $texts );
check( 'a text written into the language is no longer counted', ( \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData )['en_US'] ?? 0 ) === 1 );

// Whitespace is nothing, and a language that has a file and is not switched on holds texts that are work for the languages that are
$gapBase = \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/gap/space]]' => " \n\t " ] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => $texts + [ '[[/gap/space]]' => 'Only English too' ] );
$gapSpace = \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData );
check( 'a text of whitespace is an empty one: the native language lacks one, a language with no file lacks it too', $gapSpace['de_DE'] === $gapBase['de_DE'] + 1 && $gapSpace['fr_FR'] === $gapBase['fr_FR'] + 1 && ( $gapSpace['en_US'] ?? 0 ) === ( $gapBase['en_US'] ?? 0 ) );
// Markup with nothing in it says nothing: the Dashboard reads it as the panel does
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/gap/markup]]' => 'Mit Absatz' ] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => $texts + [ '[[/gap/markup]]' => '<p>&nbsp;</p><br>' ] );
$gapMarkup = \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData );
check( 'a text of markup with nothing in it - an empty paragraph, a non-breaking space, a break - is an empty one: counted as a gap in English, which a text of whitespace alone was and a markup one was not', $gapMarkup['en_US'] === ( $gapSpace['en_US'] ?? 0 ) + 1 && $gapMarkup['de_DE'] === $gapSpace['de_DE'] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => array_diff_key( $texts, [ '[[/gap/markup]]' => 1 ] ) );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => array_diff_key( $texts, [ '[[/gap/markup]]' => 1 ] ) );
\Nino\Filesystem::putFileContent( $gapAppData, '/text/it_IT.php', [ '[[/gap/switched-off]]' => 'Solo' ] );
$gapOff = \Nino\Modules\Text\Admin::untranslatedCounts( $gapAppData );
check( 'a text only a language that is switched off has is a gap in every language of the site, and that language is not counted itself', $gapOff['de_DE'] === $gapSpace['de_DE'] + 1 && $gapOff['en_US'] === ( $gapSpace['en_US'] ?? 0 ) + 1 && $gapOff['fr_FR'] === $gapSpace['fr_FR'] + 1
	&& array_key_exists( 'it_IT', $gapOff ) === false );
unlink( \Nino\Filesystem::path( $appData, '/text/it_IT.php' ) );
unset( $gapAppData['./nino/filesystem/cache'], $gapAppData['./nino/locales/text'], $gapAppData['./nino/html/filecache'] );

// Back to what the rest of this suite starts from
\Nino\Text::setBlacklisted( $appData, '/gap/hidden', false );
foreach( [ 'de_DE' => [ '[[/gap/empty]]', '[[/gap/blank]]', '[[/gap/hidden]]', '[[/gap/only-en]]', '[[/gap/space]]' ], 'en_US' => [ '[[/gap/empty]]', '[[/gap/only-en]]', '[[/gap/space]]' ] ] as $gapLocale => $gapKeys )
	\Nino\Filesystem::mutate( $appData, '/text/'. $gapLocale. '.php', fn( array $texts ): array => array_diff_key( $texts, array_flip( $gapKeys ) ) );

echo "\n";


// --- Admin::sessionLocale / contentLocale / apiSetLocale ------------------------

echo "Admin::sessionLocale / contentLocale / apiSetLocale\n";

check( 'the interface language and the working language default to the native locale before anything is chosen', \Nino\Admin\Admin::sessionLocale( $appData ) === 'de_DE' && \Nino\Admin\Admin::contentLocale( $appData ) === 'de_DE' );

[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'apiSetLocale' ], [ 'locale' => 'not-a-locale' ] );
check( 'apiSetLocale rejects a locale that is not available', $status === 400 );
check( 'the working language is unaffected by the rejected attempt', \Nino\Admin\Admin::contentLocale( $appData ) === 'de_DE' );

[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'apiSetLocale' ], [ 'locale' => 'en_US' ] );
check( 'apiSetLocale accepts an available locale', $status === 200 );
check( 'contentLocale now returns the newly chosen locale', \Nino\Admin\Admin::contentLocale( $appData ) === 'en_US' );
check( '...and nothing else moved: the select edits a translation, it does not switch the workbench to it, and the visitor\'s own locale is never written',
	\Nino\Admin\Admin::sessionLocale( $appData ) === 'de_DE' && \Nino\Runtime::getSessionValue( $appData, './admin/locale', 'unwritten' ) === 'unwritten'
	&& \Nino\Runtime::getSessionValue( $appData, './nino/locales/current', 'unwritten' ) === 'unwritten' );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiTypes' ] );
check( 'Elements::apiTypes also exposes the (now updated) working language, while the workbench speaks the other', ( $body['selectedLocale'] ?? null ) === 'en_US' && \Nino\Admin\Admin::sessionLocale( $appData ) === 'de_DE' );
check( 'a panel that works on the languages of the site asks for those: the working language of an available one is the same', \Nino\Admin\Admin::contentLocale( $appData, true ) === 'en_US' );

// A language that has a text file and is not switched on: the Text panel works in it, and the panels of the site's languages do not
\Nino\Filesystem::putFileContent( $appData, '/text/it_IT.php', [] );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'apiSetLocale' ], [ 'locale' => 'it_IT' ] );
check( 'apiSetLocale accepts a language that has a text file only - the Text panel offers it to translate into before it is switched on - and contentLocale() returns it', $status === 200 && \Nino\Admin\Admin::contentLocale( $appData ) === 'it_IT' );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiTypes' ] );
check( '...a panel that works on the languages of the site gets the native language then, and so does the Elements list', \Nino\Admin\Admin::contentLocale( $appData, true ) === 'de_DE' && ( $body['selectedLocale'] ?? null ) === 'de_DE' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'apiSetLocale' ], [ 'locale' => 'ja_JP' ] );
check( '...and a language with no file is still refused, the working language as it was', $status === 400 && \Nino\Admin\Admin::contentLocale( $appData ) === 'it_IT' );
unlink( \Nino\Filesystem::path( $appData, '/text/it_IT.php' ) );
unset( $appData['./nino/filesystem/cache'], $appData['./nino/locales/text'], $appData['./nino/html/filecache'] );
check( '...and a working language whose file is gone is the native language again', \Nino\Admin\Admin::contentLocale( $appData ) === 'de_DE' );
\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', 'en_US' );

echo "\n";


// --- Admin::postString --------------------------------------------------------

echo "Admin::postString - one posted value as a string, and never a cast\n";

$posted = [ 'text' => 'Hello', 'padded' => '  Hello  ', 'int' => 42, 'float' => 1.5, 'zero' => 0, 'empty' => '', 'array' => [ 'x' ], 'nested' => [ 'a' => [ 'b' ] ], 'yes' => true, 'no' => false, 'null' => null ];
check( 'a string comes as it is - not trimmed, which is the caller\'s to do', \Nino\Admin\Admin::postString( $posted, 'text' ) === 'Hello' && \Nino\Admin\Admin::postString( $posted, 'padded' ) === '  Hello  ' && \Nino\Admin\Admin::postString( $posted, 'empty', 'dflt' ) === '' );
check( '...a whole number or a decimal one as its text', \Nino\Admin\Admin::postString( $posted, 'int' ) === '42' && \Nino\Admin\Admin::postString( $posted, 'float' ) === '1.5' && \Nino\Admin\Admin::postString( $posted, 'zero' ) === '0' );
check( '...an array gets the default - nothing is cast, so nothing the runtime treats as fatal is raised', array_filter( [ 'array', 'nested' ], static function( string $key ) use ( $posted ): bool {
	$answer = null;
	$errors = ninoErrors( function() use ( $posted, $key, &$answer ) { $answer = \Nino\Admin\Admin::postString( $posted, $key, 'dflt' ); } );
	return $answer !== 'dflt' || $errors !== [];
} ) === [] && \Nino\Admin\Admin::postString( $posted, 'array' ) === '' );
check( '...and so do a bool, null and a key that is not there', array_filter( [ 'yes', 'no', 'null', 'absent' ], static fn( string $key ): bool => \Nino\Admin\Admin::postString( $posted, $key, 'dflt' ) !== 'dflt' && \Nino\Admin\Admin::postString( $posted, $key ) !== '' ) === [] );

// A panel reads what it is posted through it: a payload that is one line of json with an array where a
// string belongs is the panel's refusal of an empty value, where it used to be a 500
$arrayPost = static function( string $method, array $data ) use ( &$appData ): array {
	$status = null;
	$errors = ninoErrors( function() use ( &$appData, $method, $data, &$status ) { [ $status ] = ninoCall( $appData, [ \Nino\Modules\Users\Admin::class, $method ], $data ); } );
	return [ $status, $errors ];
};
[ $arrayStatus, $arrayErrors ] = $arrayPost( 'apiSave', [ 'username' => [ 'x' ], 'mail' => [ 'y' ], 'currentPassword' => [ 'z' ] ] );
check( 'a panel answers a field posted as an array with its refusal, and raises nothing', $arrayStatus === 400 && $arrayErrors === [] );

echo "\n";


// --- Text::apiSaveBatch: access control -----------------------------------

echo "Text::apiSaveBatch - access control\n";

/**
 *	Call Text::apiSaveBatch() with a single item, like the real POST /_admin dispatch does
 *
 *	@param		array 		&$appData
 *	@param		array 		$data					[ key, locale, value ]
 *
 *	@return		array										The item's result ( [ ok, value ] or [ ok, error ] )
 */
function saveText( array &$appData, array $data ): array {
	[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiSaveBatch' ], [ 'items' => [ $data ] ] );
	$results = $body['results'] ?? [];
	return $results[$data['key'] ?? ''] ?? [ 'ok' => false ];
}

// The same item as a feature writes it: \Nino\Text::saveBatch() without the limit of the editor, which the panel asks for
function saveTextUnlimited( array &$appData, array $data ): array {
	return \Nino\Text::saveBatch( $appData, [ $data ], false )[$data['key'] ?? ''] ?? [ 'ok' => false ];
}

$result = saveText( $appData, [ 'key' => '/project/website/html/lang', 'locale' => 'de_DE', 'value' => 'fr' ] );
check( 'saving a blacklisted key is rejected', $result['ok'] === false && $result['error'] === 'unknown key' );

$result = saveText( $appData, [ 'key' => '/does/not/exist', 'locale' => 'de_DE', 'value' => 'x' ] );
check( 'saving an unknown key is rejected', $result['ok'] === false );

$result = saveText( $appData, [ 'key' => '/home/plain', 'locale' => 'not-a-locale', 'value' => 'x' ] );
check( 'saving with an invalid locale is rejected', $result['ok'] === false && $result['error'] === 'invalid locale' );

echo "\n";


// --- Text::apiSaveBatch: batching -------------------------------------------

echo "Text::apiSaveBatch - batching multiple keys in one request\n";

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiSaveBatch' ], [ 'items' => [
	[ 'key' => '/home/h2', 	'locale' => 'de_DE', 'value' => 'Neu 1' ],
	[ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => 'Neu 2' ],
	[ 'key' => '/does/not/exist', 'locale' => 'de_DE', 'value' => 'x' ],
] ] );
$results = $body['results'] ?? [];

check( 'the request itself succeeds even with one invalid item', $status === 200 );
check( 'the first valid item in the batch is saved', ( $results['/home/h2']['ok'] ?? false ) === true );
check( 'the second valid item in the same file is also saved', ( $results['/home/plain']['ok'] ?? false ) === true );
check( 'the invalid item in the batch is reported, not silently dropped', ( $results['/does/not/exist']['ok'] ?? true ) === false );

$stored = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'both batched keys landed in the same file write', ( $stored['[[/home/h2]]'] ?? '' ) === 'Neu 1' && ( $stored['[[/home/plain]]'] ?? '' ) === 'Neu 2' );

echo "\n";


// --- Text::apiSaveBatch: sanitizing ------------------------------------------

echo "Text::apiSaveBatch - sanitizing\n";

$result = saveText( $appData, [
	'key' 		=> '/home/h2',
	'locale' 	=> 'de_DE',
	'value' 	=> '<strong><em>Bold Italic</em></strong> <code>const x = 1;</code> <script>alert(1)</script> <a href="javascript:alert(2)">bad</a> <a href="/ok">good</a> <img src=x onerror=alert(3)>',
] );

check( 'save succeeds', $result['ok'] === true );
check( 'nested tags collapse to a single level and inline code survives', ( $result['value'] ?? '' ) === '<strong>Bold Italic</strong> <code>const x = 1;</code>  bad <a href="/ok">good</a> ' );
check( 'script tag never reaches the stored value', str_contains( $result['value'] ?? '', '<script' ) === false );
check( 'javascript: href never reaches the stored value', str_contains( $result['value'] ?? '', 'javascript:' ) === false );
check( 'img tag never reaches the stored value', str_contains( $result['value'] ?? '', '<img' ) === false );

$stored = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'the sanitized value is actually persisted to disk', ( $stored['[[/home/h2]]'] ?? '' ) === $result['value'] );

$result = saveText( $appData, [
	'key' 		=> '/home/plain',
	'locale' 	=> 'de_DE',
	'value' 	=> 'Acme <b>Corp</b> <script>x</script>',
] );

check( 'a non-html key has all tags stripped, not sanitized-and-kept', ( $result['value'] ?? '' ) === 'Acme Corp x' );

/*	A word is a word. \Nino\Html renders fills first and shortcodes after them,
	over the finished document, so whatever a stored value carries is read
	again as markup of the page: '[template /templates/mail-owner]' typed into
	a heading put a private template - its copy, the owner's address - onto a
	public page, and the Text panel is an editor's. Naming another fill stays
	allowed; it is deliberate and the renderer resolves it	*/
$result = saveText( $appData, [
	'key'			=> '/home/plain',
	'locale'	=> 'de_DE',
	'value'		=> 'Lies [template /templates/mail-owner] und [elements /people] - siehe [[/project/company/general/name]]',
] );
check( 'a shortcode typed into a textfill is stored as an entity, not as a shortcode', ( $result['value'] ?? '' ) === 'Lies &#91;template /templates/mail-owner&#93; und &#91;elements /people&#93; - siehe [[/project/company/general/name]]' );
// The saved value, registered the way a page's fills are - the render pass
// runs shortcodes over what a fill puts in, so a stored entity has to stay one
\Nino\Html::addFills( $appData, [ '/home/plain' => (string) ( $result['value'] ?? '' ) ], '*' );
$renderedPlain = \Nino\Html::renderHtml( $appData, '[[/home/plain]]' );
check( '...so rendering the page shows the words instead of running them', str_contains( $renderedPlain, '&#91;template /templates/mail-owner&#93;' ) === true
	&& str_contains( $renderedPlain, '[template /templates/mail-owner]' ) === false );
$result = saveText( $appData, [ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => (string) ( $result['value'] ?? '' ) ] );
check( '...and saving that value again changes nothing - the entities carry no bracket', ( $result['value'] ?? '' ) === 'Lies &#91;template /templates/mail-owner&#93; und &#91;elements /people&#93; - siehe [[/project/company/general/name]]' );

$result = saveText( $appData, [
	'key'			=> '/home/h2',
	'locale'	=> 'de_DE',
	'value'		=> '<strong>Fett</strong> und [template /templates/mail-owner]',
] );
check( 'a rich field is held to the same line, after its own sanitizer ran', str_contains( (string) ( $result['value'] ?? '' ), '&#91;template' ) === true
	&& str_contains( (string) ( $result['value'] ?? '' ), '<strong>Fett</strong>' ) === true );

$result = saveText( $appData, [ 'key' => '/project/company/general/name', 'locale' => '*', 'value' => 'New Co' ] );
check( 'saving a global key succeeds', $result['ok'] === true );
$storedGlobal = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'a global key is written to global.php, not a locale file', ( $storedGlobal['[[/project/company/general/name]]'] ?? '' ) === 'New Co' );

/*	The hard limit is a byte count - what the file on disk has to stay under -
	and the cut used to be substr()'s, which lands inside a multibyte character
	as readily as between two. Measured with 19999 ascii bytes and one 'ä'
	across the boundary: the stored value ended on a lone 0xC3, ie. a text file
	that is not utf-8 any more, and every reader of it substitutes U+FFFD for
	that byte - the panel's own json, htmlspecialchars() on the page, an export
	- so the word came back broken and saving it again made the replacement
	permanent	*/
$hardLimit 	= (int) ( new ReflectionClassConstant( '\Nino\Text', 'HARD_MAXLENGTH' ) )->getValue();
$acrossTheCut	= str_repeat( 'a', $hardLimit - 1 ). 'ä'. str_repeat( 'b', 50 );

$result = saveTextUnlimited( $appData, [ 'key' => '/home/long', 'locale' => 'de_DE', 'value' => $acrossTheCut ] );

check( 'an over-long value is still cut down to the hard byte limit', strlen( (string) ( $result['value'] ?? '' ) ) <= $hardLimit );
check( '...at a character boundary, so the value stays utf-8', mb_check_encoding( (string) ( $result['value'] ?? '' ), 'UTF-8' ) === true
	&& str_ends_with( (string) ( $result['value'] ?? '' ), 'a' ) === true );

$stored = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( '...and so does the text file it was written into', mb_check_encoding( (string) ( $stored['[[/home/long]]'] ?? '' ), 'UTF-8' ) === true
	&& json_encode( $stored ) !== false );

// The same boundary with a four-byte character, which has three ways to be
// split rather than one
$emojiCut = saveTextUnlimited( $appData, [ 'key' => '/home/long', 'locale' => 'de_DE', 'value' => str_repeat( 'a', $hardLimit - 2 ). "\u{1F600}" ] );
check( 'a four-byte character across the limit is dropped whole, not halved', mb_check_encoding( (string) ( $emojiCut['value'] ?? '' ), 'UTF-8' ) === true );

// ...and nothing that fits is touched, multibyte or not
$underTheCut = saveText( $appData, [ 'key' => '/home/long', 'locale' => 'de_DE', 'value' => 'Grüße, Welt' ] );
check( 'a value under the limit is not cut at all', ( $underTheCut['value'] ?? '' ) === 'Grüße, Welt' );

echo "\n";


// --- Text formats: line breaks, paragraphs and lists, per key ----------------

echo "Text - a key's format and limit\n";

// Two keys that hold a <br> and are in no blacklist: the closing of a mail
// ships that way. containsHtml() never saw a break, so the panel showed a
// plain textarea with a literal <br> in it, and the next save stripped it
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [
	'[[/mail/closing]]'	=> 'Vielen Dank.<br>Freundliche Grüße,',
	'[[/mail/plain]]'		=> "Eine Zeile\nund noch eine",
] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => $texts + [
	'[[/mail/closing]]'	=> 'Thank you.<br>Kind regards,',
	'[[/mail/plain]]'		=> "One line\nand another",
] );

function textEntry( array &$appData, string $key ): array {
	[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiKeys' ] );
	foreach( $body['keys'] ?? [] as $entry )
		if( $entry['key'] === $key )
			return $entry;
	return [];
}

$closing = textEntry( $appData, '/mail/closing' );
check( 'a key whose value holds a <br> is read as line breaks, and offered the editor', ( $closing['format'] ?? '' ) === 'lines' && ( $closing['html'] ?? false ) === true && ( $closing['formatSet'] ?? true ) === false );
check( '...a plain one as plain text, a key with inline markup as inline', ( textEntry( $appData, '/mail/plain' )['format'] ?? '' ) === 'plain' && ( textEntry( $appData, '/home/h2' )['format'] ?? '' ) === 'inline' );

$result = saveText( $appData, [ 'key' => '/mail/closing', 'locale' => 'de_DE', 'value' => 'Vielen Dank.<br>Freundliche Grüße,<script>x</script>' ] );
check( 'saving a key that holds a <br> keeps it - it used to be stripped to "Dank.Freundliche"', ( $result['value'] ?? '' ) === 'Vielen Dank.<br>Freundliche Grüße,' );
$result = saveText( $appData, [ 'key' => '/mail/closing', 'locale' => 'en_US', 'value' => "Thank you.\nKind regards," ] );
check( '...and a newline typed into it becomes one', ( $result['value'] ?? '' ) === 'Thank you.<br>Kind regards,' );

// A format somebody chose
check( 'setMeta stores a format and a limit', \Nino\Text::setMeta( $appData, '/home/plain', 'blocks', 400 ) === true
	&& ( \Nino\Filesystem::getFileContent( $appData, \Nino\Text::META_PATH, [] )['/home/plain'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 400 ] );
$plain = textEntry( $appData, '/home/plain' );
check( 'the key reports the format and the limit that were set, and says they were', ( $plain['format'] ?? '' ) === 'blocks' && ( $plain['html'] ?? false ) === true && ( $plain['maxlength'] ?? 0 ) === 400 && ( $plain['formatSet'] ?? false ) === true && ( $plain['maxlengthSet'] ?? false ) === true );
check( '...and a key without an entry says its limit is derived', ( textEntry( $appData, '/home/long' )['maxlengthSet'] ?? true ) === false );

$result = saveText( $appData, [ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => "<p>Eins</p><ul><li>a</li></ul><script>x</script>\n\nZwei" ] );
check( 'saving into a blocks key keeps paragraphs and lists, and makes a paragraph of loose text', ( $result['value'] ?? '' ) === '<p>Eins</p><ul><li>a</li></ul><p>Zwei</p>' );
check( '...and a shortcode in it is made an entity like in any other', ( saveText( $appData, [ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => '<p>[template /templates/mail-owner]</p>' ] )['value'] ?? '' ) === '<p>&#91;template /templates/mail-owner&#93;</p>' );

check( 'setMeta takes a setting away with null, and drops an entry that is left with none', \Nino\Text::setMeta( $appData, '/home/plain', null, 400 ) === true
	&& ( \Nino\Filesystem::getFileContent( $appData, \Nino\Text::META_PATH, [] )['/home/plain'] ?? null ) === [ 'maxlength' => 400 ]
	&& \Nino\Text::setMeta( $appData, '/home/plain', null, null ) === true
	&& array_key_exists( '/home/plain', \Nino\Filesystem::getFileContent( $appData, \Nino\Text::META_PATH, [] ) ) === false );
check( '...answers true when there was nothing to change, false for a format or a limit it cannot keep', \Nino\Text::setMeta( $appData, '/home/plain', null, null ) === true
	&& \Nino\Text::setMeta( $appData, '/home/plain', 'wide', null ) === false
	&& \Nino\Text::setMeta( $appData, '/home/plain', null, 0 ) === false
	&& \Nino\Text::setMeta( $appData, '/home/plain', null, \Nino\Text::MAX_LIMIT + 1 ) === false );
// A limit that is set is never shorter than what the key holds: a longer text written later is not cut by the editor
\Nino\Text::setMeta( $appData, '/home/long', null, 5 );
$limited = textEntry( $appData, '/home/long' );
$longestValue = max( array_map( fn( $value ) => \Nino\Text::visibleLength( (string) $value ), array_filter( $limited['values'], 'is_string' ) ) );
check( 'a limit that was set and is below what the key already holds reports the longer one, and still says it was set', $longestValue > 5 && ( $limited['maxlength'] ?? 0 ) === $longestValue && ( $limited['maxlengthSet'] ?? false ) === true );
\Nino\Text::setMeta( $appData, '/home/long', null, null );

// A request that changes one setting leaves the other as the file has it, decided under the lock
\Nino\Text::setMeta( $appData, '/home/plain', 'lines', 300 );
check( 'updateMeta changes only the settings it is given',
	\Nino\Text::updateMeta( $appData, '/home/plain', [ 'format' => 'blocks' ] ) === true
	&& ( \Nino\Text::meta( $appData )['/home/plain'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 300 ]
	&& \Nino\Text::updateMeta( $appData, '/home/plain', [ 'maxlength' => 500 ] ) === true
	&& ( \Nino\Text::meta( $appData )['/home/plain'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 500 ] );
check( '...null takes one away, and a value it cannot keep is refused without a write',
	\Nino\Text::updateMeta( $appData, '/home/plain', [ 'format' => null ] ) === true
	&& ( \Nino\Text::meta( $appData )['/home/plain'] ?? null ) === [ 'maxlength' => 500 ]
	&& \Nino\Text::updateMeta( $appData, '/home/plain', [ 'maxlength' => 0 ] ) === false
	&& ( \Nino\Text::meta( $appData )['/home/plain'] ?? null ) === [ 'maxlength' => 500 ] );
check( 'moveMeta gives the settings to the new name and leaves nothing under the old one, and a key without any is nothing to move',
	\Nino\Text::moveMeta( $appData, '/home/plain', '/home/moved' ) === true
	&& \Nino\Text::meta( $appData ) === [ '/home/moved' => [ 'maxlength' => 500 ] ]
	&& \Nino\Text::moveMeta( $appData, '/home/plain', '/home/other' ) === true
	&& \Nino\Text::meta( $appData ) === [ '/home/moved' => [ 'maxlength' => 500 ] ] );
\Nino\Text::setMeta( $appData, '/home/moved', null, null );
\Nino\Filesystem::putFileContent( $appData, \Nino\Text::META_PATH, [ '/a/b' => [ 'format' => 'sideways', 'maxlength' => '12' ], '/c/d' => 'x', '/e/f' => [ 'format' => 'lines', 'maxlength' => 0 ] ] );
check( 'meta() leaves out what is not a format or a limit, whatever the file says', \Nino\Text::meta( $appData ) === [ '/e/f' => [ 'format' => 'lines' ] ] );
\Nino\Filesystem::putFileContent( $appData, \Nino\Text::META_PATH, [] );

check( 'sanitizeValue still takes a bool: true is inline, false is plain', \Nino\Text::sanitizeValue( 'a<br>b <em>c</em>', true ) === 'a b <em>c</em>' && \Nino\Text::sanitizeValue( 'a<em>b</em>', false ) === 'ab' );
check( '...and a plain value keeps the lines the tags were: a break and the end of a block are a newline', \Nino\Text::sanitizeValue( 'Amtsgericht<br>Musterstadt', 'plain' ) === "Amtsgericht\nMusterstadt" && \Nino\Text::sanitizeValue( '<p>a</p><p>b</p>', 'plain' ) === "a\nb" );
check( '...and a name that is no format is read as plain, the narrowest', \Nino\Text::sanitizeValue( '<strong>a</strong>', 'sideways' ) === 'a' );
check( 'visibleLength counts what is seen: no tag, one character for an entity', \Nino\Text::visibleLength( '<p>a&amp;b</p><ul><li>c</li></ul>' ) === 4 );

echo "\n";


// --- The Elements pane - the mounts its script renders into ------------------

echo "Admin::panesHtml - the Elements pane holds its head, its tabs and the mounts of its script\n";

check( 'a pane with tabs holds its head - the name, the strip beside it - and one tab pane per tab, its own screen first', str_contains( \Nino\Admin\Admin::panesHtml( $appData ), '<div id="admin-content-elements" data-panel="elements" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">[[/_admin/nav/elements]]</h2><div class="nino-admin-tabs nino-admin-tabs--bar nino-admin-tabs--panel admin-panel-tabs" role="tablist"><button type="button" role="tab" id="admin-tabbutton-elements" class="nino-admin-tab" data-tab="elements" aria-controls="admin-tab-elements" aria-selected="false">[[/_admin/nav/elements]]</button><button type="button" role="tab" id="admin-tabbutton-types" class="nino-admin-tab" data-tab="types" aria-controls="admin-tab-types" aria-selected="false">[[/_admin/nav/types]]</button></div><div class="admin-panel-actions"></div><button type="button" class="admin-panel-manual" data-manual="elements" aria-haspopup="dialog" aria-label="[[/_admin/common/label/manual]]" title="[[/_admin/common/label/manual]]">?</button></div><div id="admin-tab-elements" role="tabpanel" aria-labelledby="admin-tabbutton-elements" data-tab="elements" data-address-tab="elements" hidden><div id="elements-types"></div><div id="elements-list"></div></div><div id="admin-tab-types" role="tabpanel" aria-labelledby="admin-tabbutton-types" data-tab="types" data-address-tab="types" hidden><div id="types-list"></div><div id="types-form"></div></div></div>' ) === true );

echo "\n";


// --- Elements::apiSave: html field sanitizing -------------------------------

echo "Elements::apiSave - html field sanitizing\n";

\Nino\Elements::insertElementType( $appData, '/demo', [
	'body' 	=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'plain' => [ 'type' => 'string', 'locale' => true ],
] );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [
	'type' 		=> 'demo',
	'uri' 		=> 'item1',
	'locale' 	=> 'de_DE',
	'isNew' 	=> true,
	'fields' 	=> [
		'body' 	=> '<strong><em>Bold Italic</em></strong> <script>alert(1)</script>',
		'plain' => 'Acme <b>Corp</b>',
	],
] );
$element = $body['element'] ?? [];

check( 'element save succeeds', $status === 200 );
check( 'an html-flagged field is sanitized like a Text html key', ( $element['body'] ?? '' ) === '<strong>Bold Italic</strong> ' );
check( 'a plain field is left as-is (Elements never sanitized these before either)', ( $element['plain'] ?? '' ) === 'Acme <b>Corp</b>' );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [
	'type' => 'demo', 'uri' => 'not a slug', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'body' => 'x', 'plain' => 'x' ],
] );
check( 'a new element uri outside the documented slug syntax is rejected', $status === 400 );

echo "\n";


// --- Elements::apiSave: blocks and breaks ---------------------------------------

echo "Elements::apiSave - a blocks field keeps paragraphs and lists, a breaks field its newlines\n";

\Nino\Elements::insertElementType( $appData, '/demoformats', [
	'blocks'	=> [ 'type' => 'string', 'locale' => true, 'html' => true, 'blocks' => true ],
	'rich'		=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'breaks'	=> [ 'type' => 'string', 'locale' => true, 'breaks' => true ],
] );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [
	'type' 		=> 'demoformats',
	'uri' 		=> 'item1',
	'locale' 	=> 'de_DE',
	'isNew' 	=> true,
	'fields' 	=> [
		'blocks'	=> '<p>Eins</p><ul><li>a</li><li>b</li></ul><script>x</script>',
		'rich'		=> '<p>Eins</p><strong>zwei</strong>',
		'breaks'	=> "Zeile 1\nZeile 2",
	],
] );
$element = $body['element'] ?? [];

check( 'a blocks field keeps p and ul', ( $element['blocks'] ?? '' ) === '<p>Eins</p><ul><li>a</li><li>b</li></ul>' );
check( '...a field with html alone still only the inline tags', ( $element['rich'] ?? '' ) === 'Eins <strong>zwei</strong>' );
check( '...and a breaks field its newline, as text', ( $element['breaks'] ?? '' ) === "Zeile 1\nZeile 2" );

echo "\n";


// --- Elements::apiList: the table view -------------------------------------

echo "Elements::apiList - the table view's columns and one translation's values\n";

// The list answers the fields a table cell can show, in model order - not an
// image, not a rich-text string - and every element's values for the
// translation asked. An element that has no data in that translation yet is
// still listed, with the text another language holds in its translated cells
// and the names of those cells: the table is where an editor finds what is
// left to translate, so it cannot be the place it vanishes from, and the
// cell that is not yet translated says whose words it shows
\Nino\Elements::insertElementType( $appData, '/demotable', [
	'title' 	=> [ 'type' => 'string', 'locale' => true ],
	'body' 		=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'price' 	=> [ 'type' => 'double' ],
	'photo' 	=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
] );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'demotable', 'uri' => 'one', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Eins', 'body' => '<p>x</p>', 'price' => 9.5 ] ] );
check( 'the table\'s element is saved in one translation', $status === 200 );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiList' ], [ 'type' => 'demotable', 'locale' => 'de_DE' ] );
$listed = $body ?? [];
check( 'apiList names the columns a cell can show, in model order', ( $listed['columns'] ?? null ) === [ 'title', 'price' ] );
check( 'apiList answers the translation asked, global fields included', ( $listed['elements'][0]['values'] ?? null ) === [ 'title' => 'Eins', 'price' => 9.5 ] );
// The model is the type's and reaches the panel with the type (elements/types);
// the list answers what the table draws and nothing it would carry for nobody
check( 'apiList answers the columns and the rows, not the type\'s model or a count', array_keys( $listed ) === [ 'columns', 'elements' ] );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiList' ], [ 'type' => 'demotable', 'locale' => 'en_US' ] );
$listed = $body ?? [];
check( 'a translation the element does not have yet still lists it', count( $listed['elements'] ?? [] ) === 1 && ( $listed['elements'][0]['uri'] ?? '' ) === 'one' );
check( '...with the translated cell showing the other language\'s text, named with its locale, and the global one filled', ( $listed['elements'][0]['values'] ?? null ) === [ 'title' => 'Eins', 'price' => 9.5 ]
	&& ( (array) ( $listed['elements'][0]['from'] ?? [] ) )['title'] === 'de_DE' );

echo "\n";


// --- Elements::apiSave: required fields ---------------------------------------

echo "Elements::apiSave - required fields\n";

// Required-field enforcement itself lives in the kernel (Elements::insertElement(),
// via _writeElementData()) - this just confirms apiSave() surfaces its rejection
\Nino\Elements::insertElementType( $appData, '/demoreq', [
	'title' 	=> [ 'type' => 'string', 'required' => true ],
	'tags' 		=> [ 'type' => 'array', 'required' => true ],
	'count' 	=> [ 'type' => 'integer', 'required' => true ],
	'active' 	=> [ 'type' => 'boolean', 'required' => true ],
] );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [
	'type' 		=> 'demoreq',
	'uri' 		=> 'item1',
	'locale' 	=> 'de_DE',
	'isNew' 	=> true,
	'fields' 	=> [ 'title' => '', 'tags' => [ 'a' ], 'count' => 0, 'active' => false ],
] );
check( 'apiSave rejects a missing required string field', $status === 400 );
check( 'the error names the missing field', str_contains( $body['error'] ?? '', 'title' ) === true );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [
	'type' 		=> 'demoreq',
	'uri' 		=> 'item1',
	'locale' 	=> 'de_DE',
	'isNew' 	=> true,
	'fields' 	=> [ 'title' => 'Hallo', 'tags' => [ 'a' ], 'count' => 0, 'active' => false ],
] );
check( 'apiSave succeeds once every required field actually has a value', $status === 200 );

echo "\n";


// --- Elements::apiUploadImage ------------------------------------------------

echo "Elements::apiUploadImage\n";

/*	Both upload sections below run with '/nino/images/webp' off. The panel
	logic under test is the part that deletes the previous file when a re-upload
	lands under a different name, and that only ever happens on the png/jpeg
	fallback - with webp on, both branches write .webp and a replacement
	overwrites in place. The one webp case each section needs is checked
	explicitly at its end	*/
$appData['/nino/images/webp'] = false;

/**
 *	Write a small solid-color image to a real temp file and populate $_FILES['file']
 *	as if it had actually been uploaded - apiUploadImage() reads it via
 *	file_get_contents(), not move_uploaded_file(), specifically so it stays testable
 *	outside a real http upload context
 *
 *	@param		bool	$alpha		Encode as png (with transparency) instead of jpeg
 *	@param		int		$width		The picture's size, 300 x 150 unless said
 *	@param		int		$height
 *
 *	@return		string	The temp file path
 */
function fakeUploadedFile( bool $alpha = false, int $variant = 0, int $width = 300, int $height = 150 ): string {
	$img = imagecreatetruecolor( $width, $height );
	if( $alpha === true ) {
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, $variant > 0 ? 200 : 0, $variant > 0 ? 0 : 200, 0, 64 ) );
	} else {
		imagefill( $img, 0, 0, imagecolorallocate( $img, $variant > 0 ? 200 : 0, 0, $variant > 0 ? 0 : 200 ) );
	}
	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	$alpha === true ? imagepng( $img, $path ) : imagejpeg( $img, $path, 90 );
	imagedestroy( $img );
	return $path;
}

/**
 *	Call Elements::apiUploadImage with a fake uploaded file
 *
 *	@param		array 		&$appData
 *	@param		array 		$data
 *	@param		bool			$alpha		Upload a png-with-alpha source instead of a jpeg
 *
 *	@return		array			[ statusCode, body, request ]
 */
function callUploadImage( array &$appData, array $data, bool $alpha = false, int $variant = 0, int $width = 300, int $height = 150 ): array {
	$path = fakeUploadedFile( $alpha, $variant, $width, $height );
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'test.jpg', 'size' => filesize( $path ) ];

	// Gone on a throw as well, as php takes the file of an upload away at the end of the request: a callback of the suite throws through the call
	try {
		return ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiUploadImage' ], $data );
	}
	finally {
		@unlink( $path );
	}
}

\Nino\Elements::insertElementType( $appData, '/imagedemo', [
	'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	'plain' => [ 'type' => 'string', 'locale' => true ],
] );
\Nino\Elements::insertElement( $appData, '/imagedemo/item1', [ 'plain' => 'x' ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/imagedemo/item1', [ 'plain' => 'English' ], 'en_US' );

[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'en_US', 'key' => 'photo' ] );
check( 'a valid upload for an image field succeeds', $status === 200 && is_string( $body['filename'] ?? null ) === true );

$firstFilename = $body['filename'];
check( 'the name of a picture is made of the element and the field, also where the type has no other image field', $firstFilename === 'elements/imagedemo/item1/photo.40x40.jpg' );

$uploadPath = \Nino\Filesystem::path( $appData, '/images/'. $firstFilename );
check( 'the processed file actually exists on disk', is_file( $uploadPath ) === true );

$stored = \Nino\Elements::getElement( $appData, '/imagedemo/item1', '*' );
check( 'the uploaded filename is committed to the element immediately (no Speichern needed)', ( $stored['photo'] ?? null ) === $firstFilename );
check( 'an immediate image update does not copy another locale\'s text into its target locale', \Nino\Elements::getElement( $appData, '/imagedemo/item1', 'en_US' )['plain'] === 'English' );
check( 'an immediate image update leaves the source locale text untouched too', \Nino\Elements::getElement( $appData, '/imagedemo/item1', 'de_DE' )['plain'] === 'x' );

[ $status2, $body2 ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'uploading a replacement succeeds', $status2 === 200 );
check( 'a same-format replacement overwrites the same deterministic path, not a new file', ( $body2['filename'] ?? null ) === $firstFilename && is_file( $uploadPath ) === true );

// When the output format itself changes (a png-with-alpha source this time), the path
// changes with it (different extension) - the old, now-orphaned .jpg must be cleaned up
[ $status3, $body3 ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ], true );
check( 'switching output format succeeds and yields a differently-named file', $status3 === 200 && ( $body3['filename'] ?? null ) === 'elements/imagedemo/item1/photo.40x40.png' );
check( 'the old .jpg is deleted once the new .png is committed (no orphan across a format change)', is_file( $uploadPath ) === false );

// A veto of the element write that names a field answers the image routes of the
// panel in the form of a save: the field, the sentence, the list
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/imagedemo/update', static fn( array &$appData, mixed &$typeData ): bool => \Nino\Elements::refuse( $appData, 'plain', 'The image veto sentence.' ) );
$before = \Nino\Elements::getElement( $appData, '/imagedemo/item1', '*' )['photo'] ?? null;
[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'an upload whose write is refused for a field is answered with the field, the sentence and the list', $status === 400 && $body['field'] === 'plain' && $body['error'] === 'The image veto sentence.' && $body['fields'] === [ [ 'field' => 'plain', 'error' => 'The image veto sentence.', 'code' => '' ] ] );
check( '...and the element keeps its picture', ( \Nino\Elements::getElement( $appData, '/imagedemo/item1', '*' )['photo'] ?? null ) === $before );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiRemoveImage' ], [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'removing the picture is answered the same way when its write is refused', $status === 400 && $body['field'] === 'plain' && count( $body['fields'] ) === 1 );
\Nino\Callbacks::removeCallbacks( $appData, '/nino/elements/imagedemo/update' );

/*	With webp on there is no format change left to orphan anything: the branch
	that used to pick between png and jpeg now picks between two webp encodings
	under one name, so a replacement always overwrites in place	*/
if( function_exists( 'imagewebp' ) === true && ( imagetypes() & IMG_WEBP ) !== 0 ) {
	$appData['/nino/images/webp'] = true;
	[ $statusWebp, $bodyWebp ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
	check( 'with webp on the upload is a webp', $statusWebp === 200 && ( $bodyWebp['filename'] ?? null ) === 'elements/imagedemo/item1/photo.40x40.webp' );
	[ $statusWebp2, $bodyWebp2 ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ], true );
	check( '...and a source that would have changed the format keeps the same name, so nothing is orphaned', $statusWebp2 === 200 && ( $bodyWebp2['filename'] ?? null ) === ( $bodyWebp['filename'] ?? '' ) );
	$appData['/nino/images/webp'] = false;
}

// process() overwrites the deterministic path before updateElement() gets a
// chance to run its veto callback. A rejected same-format update must restore
// the old bytes the unchanged element record still references. Keep this on a
// dedicated type so its deliberate update veto cannot affect later cases.
\Nino\Elements::insertElementType( $appData, '/imageveto', [
	'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
] );
\Nino\Elements::insertElement( $appData, '/imageveto/item1', [], 'de_DE' );
[ , $imageVetoInitial ] = callUploadImage( $appData, [ 'type' => 'imageveto', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ], true );
$pngFilename = $imageVetoInitial['filename'];
$pngPath = \Nino\Filesystem::path( $appData, '/images/'. $pngFilename );
$pngBeforeVeto = file_get_contents( $pngPath );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/imageveto/update', function(): bool { return false; } );
[ $vetoStatus ] = callUploadImage( $appData, [ 'type' => 'imageveto', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ], true, 1 );
check( 'a vetoed image metadata update reports failure', $vetoStatus === 400 );
check( 'a vetoed same-format replacement restores the original processed image bytes', file_get_contents( $pngPath ) === $pngBeforeVeto );
check( 'a vetoed image update leaves the element filename unchanged', \Nino\Elements::getElement( $appData, '/imageveto/item1', '*' )['photo'] === $pngFilename );

[ $statusMissing ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'does-not-exist', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'uploading for an element that was never saved is rejected', $statusMissing === 404 );

[ $statusWrongKey ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'plain' ] );
check( 'uploading to a key that is not an image field is rejected', $statusWrongKey === 400 );

// Deleting an element with an image field must also clean up the file it points
// to - an "image" field's value is just a filename reference, so deleteElement()
// itself has no way of knowing to touch it
\Nino\Elements::insertElement( $appData, '/imagedemo/item2', [ 'plain' => 'y' ], 'de_DE' );
[ , $bodyForDelete ] = callUploadImage( $appData, [ 'type' => 'imagedemo', 'uri' => 'item2', 'locale' => 'de_DE', 'key' => 'photo' ] );
$deletePath = \Nino\Filesystem::path( $appData, '/images/'. $bodyForDelete['filename'] );
check( 'the image exists before the element is deleted', is_file( $deletePath ) === true );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'imagedemo', 'uri' => 'item2' ] );
check( 'deleting the element succeeds', $status === 200 );
check( 'deleting the element also deletes its uploaded image (no orphan)', is_file( $deletePath ) === false );

// A module may veto deleteElement(). The editor must keep image files until
// the element deletion itself has really committed.
\Nino\Elements::insertElementType( $appData, '/deleteveto', [
	'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
] );
\Nino\Elements::insertElement( $appData, '/deleteveto/item1', [], 'de_DE' );
[ , $deleteVetoUpload ] = callUploadImage( $appData, [ 'type' => 'deleteveto', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
$deleteVetoPath = \Nino\Filesystem::path( $appData, '/images/'. $deleteVetoUpload['filename'] );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/delete/deleteveto', function(): bool { return false; } );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'deleteveto', 'uri' => 'item1' ] );
check( 'a vetoed element deletion is surfaced as a conflict', $status === 409 );
check( 'a vetoed deletion leaves the element record in place', \Nino\Elements::getElement( $appData, '/deleteveto/item1', '*' ) !== false );
check( 'a vetoed deletion also leaves its referenced image in place', is_file( $deleteVetoPath ) === true );

// Regression: apiDelete always calls deleteElement( ..., '*' ), which used to
// crash with "Cannot unset string offsets" on any type file with a top-level
// 'title' key - ie. every hand-authored type, but NOT one created via
// insertElementType() like 'imagedemo' above, which is why that never caught it
\Nino\Filesystem::putFileContent( $appData, '/elements/titleddemo.php', [
	'title' 	=> 'Titled Demo',
	'model' 	=> [ 'plain' => [ 'type' => 'string', 'locale' => true ] ],
	'*' 			=> [ '*' => [] ],
	'de_DE' 	=> [ 'item1' => [ 'plain' => 'x' ] ],
] );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'titleddemo', 'uri' => 'item1' ] );
check( 'deleting an element on a type with a "title" key succeeds (no crash)', $status === 200 );
check( 'the element is actually gone', \Nino\Elements::getElement( $appData, '/titleddemo/item1', '*' ) === false );

// An image field says, like a slot, when the upload was scaled up - and can
// have its image taken away: the field is written empty, and only a file this
// element's own upload wrote is deleted
/**
 *	Call Elements::apiRemoveImage
 *
 *	@param		array 		&$appData
 *	@param		array 		$data
 *	@param		int				$statusBefore
 *
 *	@return		array			[ statusCode, body, request ]
 */
function callRemoveImage( array &$appData, array $data, int $statusBefore = 200 ): array {
	return ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiRemoveImage' ], $data, null, $statusBefore );
}

\Nino\Elements::insertElementType( $appData, '/imageremove', [
	'photo' 		=> [ 'type' => 'image', 'width' => 400, 'height' => 400 ],
	'photoAlt' 	=> [ 'type' => 'string', 'locale' => true ],
	'label' 		=> [ 'type' => 'string' ],
] );
\Nino\Elements::insertElement( $appData, '/imageremove/item1', [ 'label' => 'x' ], 'de_DE' );

[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'an upload below the field\'s target size is saved and says so, with the size it has', $status === 200 && ( $body['belowTarget'] ?? null ) === true && ( $body['source'] ?? null ) === [ 'width' => 300, 'height' => 150 ] );
$removePath = \Nino\Filesystem::path( $appData, '/images/'. $body['filename'] );

[ $status ] = callRemoveImage( $appData, [ 'type' => 'nosuchtype', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'removing from an unknown type is a 400', $status === 400 );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'label' ] );
check( '...and from a field that is not an image field', $status === 400 );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'nope', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( '...and for an element that does not exist a 404', $status === 404 );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ], 403 );
check( 'a request whose status is already 403 (csrf) removes nothing', $status === 403 && is_file( $removePath ) === true );

[ $status, $removeBody ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'removing writes the field empty, deletes the element\'s own file and answers no filename', $status === 200 && array_key_exists( 'filename', $removeBody ) === true && $removeBody['filename'] === null
	&& ( \Nino\Elements::getElement( $appData, '/imageremove/item1', '*' )['photo'] ?? 'x' ) === '' && is_file( $removePath ) === false
	&& \Nino\Elements::getElement( $appData, '/imageremove/item1', 'de_DE' )['label'] === 'x' );
[ $status, $removeBody ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'a field without an image answers 200 with no filename, so the call can be repeated', $status === 200 && $removeBody['filename'] === null );

// A name written by hand is not this element's file
\Nino\Filesystem::putFileContent( $appData, '/images/shared-logo.png', 'a picture other pages use' );
\Nino\Elements::updateElement( $appData, '/imageremove/item1', [ 'photo' => 'shared-logo.png' ], 'de_DE' );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'a hand-set filename is cleared from the field, but its file stays', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/shared-logo.png' ) === true
	&& ( \Nino\Elements::getElement( $appData, '/imageremove/item1', '*' )['photo'] ?? 'x' ) === '' );

// ...and neither is a name that only looks like it: this type has one image field and
// no per-language one, so its own uploads are never "<uri>-<something>"
\Nino\Filesystem::putFileContent( $appData, '/images/elements/imageremove/item1-lead.400x400.jpg', 'the picture of another element' );
\Nino\Elements::updateElement( $appData, '/imageremove/item1', [ 'photo' => 'elements/imageremove/item1-lead.400x400.jpg' ], 'de_DE' );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'a hand-set name that starts like the element\'s own, with a suffix its uploads never carry here, is cleared but its file stays', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/elements/imageremove/item1-lead.400x400.jpg' ) === true
	&& ( \Nino\Elements::getElement( $appData, '/imageremove/item1', '*' )['photo'] ?? 'x' ) === '' );

// An element whose uri starts with another's does not lose that one's picture
\Nino\Elements::insertElement( $appData, '/imageremove/item10', [], 'de_DE' );
[ , $otherBody ] = callUploadImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item10', 'locale' => 'de_DE', 'key' => 'photo' ] );
\Nino\Elements::updateElement( $appData, '/imageremove/item1', [ 'photo' => $otherBody['filename'] ], 'de_DE' );
callRemoveImage( $appData, [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'a file named like another element\'s upload is not taken for this element\'s own', is_file( \Nino\Filesystem::path( $appData, '/images/'. $otherBody['filename'] ) ) === true );

// An image field that fits sets the whole picture into its box: the file keeps the
// proportions of the source, stays inside the box, and has a name of its own
\Nino\Elements::insertElementType( $appData, '/imagefit', [
	'logo' 	=> [ 'type' => 'image', 'width' => 100, 'height' => 60, 'fit' => true ],
	'crop' 	=> [ 'type' => 'image', 'width' => 100, 'height' => 60 ],
] );
\Nino\Elements::insertElement( $appData, '/imagefit/item1', [], 'de_DE' );
$fitData = [ 'type' => 'imagefit', 'uri' => 'item1', 'locale' => 'de_DE' ];

[ $status, $body ] = callUploadImage( $appData, $fitData + [ 'key' => 'logo' ], false, 0, 800, 100 );
$wideFile = \Nino\Filesystem::path( $appData, '/images/'. ( $body['filename'] ?? '-' ) );
check( 'an upload to a field that fits is named for the box it fits - ".fit<W>x<H>" - and sits in the box with the proportions of its source', $status === 200
	&& ( $body['filename'] ?? null ) === 'elements/imagefit/item1/logo.fit100x60.jpg' && is_file( $wideFile ) === true
	&& array_slice( getimagesize( $wideFile ), 0, 2 ) === [ 100, 13 ] );
check( '...and it says nothing of a size below the target, which a fit never scales up', ( $body['belowTarget'] ?? null ) === false && ( $body['source'] ?? null ) === [ 'width' => 800, 'height' => 100 ] );

[ $status, $body ] = callUploadImage( $appData, $fitData + [ 'key' => 'logo' ], false, 0, 200, 300 );
check( 'a tall source of the same field is as high as the box and as wide as its proportions say, and replaces the first file', $status === 200 && ( $body['filename'] ?? null ) === 'elements/imagefit/item1/logo.fit100x60.jpg'
	&& array_slice( getimagesize( $wideFile ), 0, 2 ) === [ 40, 60 ] );

[ $status, $body ] = callUploadImage( $appData, $fitData + [ 'key' => 'logo' ], false, 0, 40, 20 );
check( 'a source smaller than the box keeps its own size, and the upload does not call that scaled up', $status === 200 && array_slice( getimagesize( $wideFile ), 0, 2 ) === [ 40, 20 ] && ( $body['belowTarget'] ?? null ) === false );

[ $status, $body ] = callUploadImage( $appData, $fitData + [ 'key' => 'crop' ], false, 0, 800, 100 );
$cropFile = \Nino\Filesystem::path( $appData, '/images/'. ( $body['filename'] ?? '-' ) );
check( 'a field without fit is cut to its box: the exact size, and the name without fit', $status === 200 && ( $body['filename'] ?? null ) === 'elements/imagefit/item1/crop.100x60.jpg'
	&& array_slice( getimagesize( $cropFile ), 0, 2 ) === [ 100, 60 ] && ( $body['belowTarget'] ?? null ) === false );

[ $status, $body ] = callRemoveImage( $appData, $fitData + [ 'key' => 'logo' ] );
check( 'removing the image of a field that fits deletes its file and no other of the element', $status === 200 && is_file( $wideFile ) === false && is_file( $cropFile ) === true
	&& ( \Nino\Elements::getElement( $appData, '/imagefit/item1', '*' )['logo'] ?? 'x' ) === '' );

// A picture the field cut before it was given fit is the field's own as well, and goes with its removal
\Nino\Filesystem::putFileContent( $appData, '/images/elements/imagefit/item1-logo.100x60.jpg', 'a picture cut before' );
\Nino\Elements::updateElement( $appData, '/imagefit/item1', [ 'logo' => 'elements/imagefit/item1-logo.100x60.jpg' ], 'de_DE' );
callRemoveImage( $appData, $fitData + [ 'key' => 'logo' ] );
check( 'a picture cut before the field fitted is deleted by its removal', \Nino\Filesystem::fileExists( $appData, '/images/elements/imagefit/item1-logo.100x60.jpg' ) === false );

// ...and the name of another element, or of the other field, is not the field's own
\Nino\Elements::updateElement( $appData, '/imagefit/item1', [ 'logo' => 'elements/imagefit/item1/crop.100x60.jpg' ], 'de_DE' );
callRemoveImage( $appData, $fitData + [ 'key' => 'logo' ] );
check( 'a fit field whose value names the other field\'s file clears the value but leaves the file', is_file( $cropFile ) === true );

// The name of a picture is made of the element, the field and the language in a form no other triple has (joined with "-", element a with
// field b-c and element a-b with field c both gave the file a-b-c, and the later upload replaced the picture of the other)
\Nino\Elements::insertElementType( $appData, '/imagenames', [
	'b-c' 		=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'c' 			=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'x-de_DE'	=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'x' 			=> [ 'type' => 'image', 'width' => 20, 'height' => 20, 'locale' => true ],
	'Photo'		=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'photo'		=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'a.b'			=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
] );
foreach( [ 'a', 'a-b', 'A', 'Ab', 'ab', 'ä', 'a.b', '-a', '_a' ] as $nameUri )
	\Nino\Elements::insertElement( $appData, '/imagenames/'. $nameUri, [], 'de_DE' );

$nameOf = static function( string $uri, string $key, string $locale = 'de_DE', int $variant = 0 ) use ( &$appData ): string {
	[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imagenames', 'uri' => $uri, 'locale' => $locale, 'key' => $key ], false, $variant, 80, 40 );
	return $status === 200 ? (string) $body['filename'] : 'status '. $status;
};
$bytesOf = static fn( string $name ): string => (string) @file_get_contents( \Nino\Filesystem::path( $appData, '/images/'. $name ) );

$first = $nameOf( 'a', 'b-c', 'de_DE', 0 );
$firstBytes = $bytesOf( $first );
$second = $nameOf( 'a-b', 'c', 'de_DE', 1 );
check( 'element a with field b-c and element a-b with field c write two files, and the second upload leaves the first picture as it was', $first !== $second
	&& str_starts_with( $first, 'elements/imagenames/' ) === true && is_file( \Nino\Filesystem::path( $appData, '/images/'. $first ) ) === true
	&& $bytesOf( $first ) === $firstBytes && $bytesOf( $second ) !== '' && $bytesOf( $second ) !== $firstBytes );

// ...and the other way round: the element that has the longer name uploads first
foreach( [ 'd', 'd-b' ] as $nameUri )
	\Nino\Elements::insertElement( $appData, '/imagenames/'. $nameUri, [], 'de_DE' );
$third = $nameOf( 'd-b', 'c', 'de_DE', 0 );
$thirdBytes = $bytesOf( $third );
$fourth = $nameOf( 'd', 'b-c', 'de_DE', 1 );
check( '...and the same the other way round: a/b-c uploaded after a-b/c leaves the picture of a-b/c as it was', $third !== $fourth && $bytesOf( $third ) === $thirdBytes && $thirdBytes !== '' && $bytesOf( $fourth ) !== $thirdBytes );

$global = $nameOf( 'a', 'x-de_DE' );
$perLocale = $nameOf( 'a', 'x', 'de_DE', 1 );
$globalBytes = $bytesOf( $global );
$perLocaleOther = $nameOf( 'a', 'x', 'en_US', 2 );
check( 'a field called x-de_DE and the field x of the language de_DE write two files, and so do x in two languages', count( array_unique( [ $global, $perLocale, $perLocaleOther ] ) ) === 3
	&& $bytesOf( $global ) === $globalBytes && is_file( \Nino\Filesystem::path( $appData, '/images/'. $perLocale ) ) === true );

$names = [ $nameOf( 'A', 'photo' ), $nameOf( 'Ab', 'photo' ), $nameOf( 'ab', 'photo' ), $nameOf( 'a', 'Photo' ), $nameOf( 'a', 'photo' ), $nameOf( 'ä', 'photo' ), $nameOf( 'a.b', 'photo' ), $nameOf( 'a', 'a.b' ), $nameOf( '-a', 'photo' ), $nameOf( '_a', 'photo' ) ];
check( 'names that differ in the case of a letter, in a dot or in a letter beyond ASCII are two files, also for a disk that does not tell upper from lower case', count( array_unique( array_map( 'strtolower', $names ) ) ) === count( $names )
	&& count( array_filter( $names, static fn( string $name ): bool => is_file( \Nino\Filesystem::path( $appData, '/images/'. $name ) ) === false ) ) === 0 );
check( '...and each is a name a url takes as it is and a restore with a typed key takes: a folder for the element, a file that starts with a letter, a digit or "_", letters of one case, digits, "-" and "_"', count( array_filter( $names, static fn( string $name ): bool => preg_match( '#^elements/imagenames/[a-z0-9_][a-z0-9_-]*/[a-z0-9_][a-z0-9_-]*\.20x20\.(?:jpg|png|webp)$#D', $name ) !== 1 ) ) === 0 );

// An element called a~~b or a__b, with a picture of an earlier name, keeps it when the element a uploads to its field b
\Nino\Elements::insertElementType( $appData, '/imageclash', [ 'b' => [ 'type' => 'image', 'width' => 20, 'height' => 20 ] ] );
foreach( [ 'a~~b', 'a__b', 'a' ] as $clashUri ) {
	\Nino\Elements::insertElement( $appData, '/imageclash/'. $clashUri, [], 'de_DE' );
	if( $clashUri !== 'a' ) {
		\Nino\Filesystem::putFileContent( $appData, '/images/elements/imageclash/'. $clashUri. '.20x20.jpg', 'earlier picture of '. $clashUri );
		\Nino\Elements::updateElement( $appData, '/imageclash/'. $clashUri, [ 'b' => 'elements/imageclash/'. $clashUri. '.20x20.jpg' ], 'de_DE' );
	}
}
[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imageclash', 'uri' => 'a', 'locale' => 'de_DE', 'key' => 'b' ], false, 0, 80, 40 );
check( 'an element named like the escape of another (a~~b, a__b) keeps its earlier picture when a uploads to its field b', $status === 200
	&& \Nino\Filesystem::getFileContent( $appData, '/images/elements/imageclash/a~~b.20x20.jpg', '' ) === 'earlier picture of a~~b'
	&& \Nino\Filesystem::getFileContent( $appData, '/images/elements/imageclash/a__b.20x20.jpg', '' ) === 'earlier picture of a__b'
	&& ( $body['filename'] ?? '' ) !== 'elements/imageclash/a~~b.20x20.jpg' && ( $body['filename'] ?? '' ) !== 'elements/imageclash/a__b.20x20.jpg' );

// The folder of an element goes with its last picture, and stays while another field of the element has one
$folder = \Nino\Filesystem::path( $appData, '/images/elements/imagenames/d' );
[ $status, $body ] = callRemoveImage( $appData, [ 'type' => 'imagenames', 'uri' => 'd', 'locale' => 'de_DE', 'key' => 'b-c' ] );
check( 'removing the last picture of an element takes its folder away', $status === 200 && is_dir( $folder ) === false );
$keepFolder = \Nino\Filesystem::path( $appData, '/images/elements/imagenames/a' );
callRemoveImage( $appData, [ 'type' => 'imagenames', 'uri' => 'a', 'locale' => 'de_DE', 'key' => 'b-c' ] );
check( '...and not while a picture of another field of the element is in it', is_dir( $keepFolder ) === true && count( glob( $keepFolder. '/*' ) ?: [] ) > 0 );

// An element name and a field name that are long give a name the disk takes, and two long names that differ at the end two names
$longUri = str_repeat( 'long-element-name-', 20 );
foreach( [ 'one', 'two' ] as $longEnd )
	\Nino\Elements::insertElement( $appData, '/imagenames/'. $longUri. $longEnd, [], 'de_DE' );
$longOne = $nameOf( $longUri. 'one', 'a.b' );
$longTwo = $nameOf( $longUri. 'two', 'a.b' );
check( 'a long element name and a long field give a folder and a file name of at most 255 bytes, and two that differ at their end are two files', strlen( basename( $longOne ) ) <= 255 && strlen( basename( $longTwo ) ) <= 255 && strlen( basename( dirname( $longOne ) ) ) <= 255 && strlen( basename( dirname( $longTwo ) ) ) <= 255
	&& $longOne !== $longTwo && is_file( \Nino\Filesystem::path( $appData, '/images/'. $longOne ) ) === true && is_file( \Nino\Filesystem::path( $appData, '/images/'. $longTwo ) ) === true );

// A picture an earlier upload stored stays where it is, names the element's field and goes with it: a replaced picture is
// the old file's to delete only where no element names it, a removed one where it is the field's own
\Nino\Elements::insertElementType( $appData, '/imageearlier', [
	'photo' 	=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
	'lead' 		=> [ 'type' => 'image', 'width' => 20, 'height' => 20 ],
] );
foreach( [ 'a', 'a-photo' ] as $earlierUri )
	\Nino\Elements::insertElement( $appData, '/imageearlier/'. $earlierUri, [], 'de_DE' );
foreach( [ 'a-photo', 'a-photo-lead' ] as $earlierFile )
	\Nino\Filesystem::putFileContent( $appData, '/images/elements/imageearlier/'. $earlierFile. '.20x20.jpg', 'an earlier picture' );
\Nino\Elements::updateElement( $appData, '/imageearlier/a', [ 'photo' => 'elements/imageearlier/a-photo.20x20.jpg' ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/imageearlier/a-photo', [ 'lead' => 'elements/imageearlier/a-photo-lead.20x20.jpg' ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/imageearlier/a-photo', [ 'photo' => 'elements/imageearlier/a-photo.20x20.jpg' ], 'de_DE' );

[ $status, $body ] = callRemoveImage( $appData, [ 'type' => 'imageearlier', 'uri' => 'a-photo', 'locale' => 'de_DE', 'key' => 'lead' ] );
check( 'a picture an earlier upload stored under the field\'s own name goes with its removal', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/elements/imageearlier/a-photo-lead.20x20.jpg' ) === false );

[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imageearlier', 'uri' => 'a', 'locale' => 'de_DE', 'key' => 'photo' ], false, 0, 80, 40 );
check( 'a new upload to a field that held an earlier name makes a file of the new name; the earlier file stays while another element names it', $status === 200 && ( $body['filename'] ?? '' ) === 'elements/imageearlier/a/photo.20x20.jpg'
	&& \Nino\Filesystem::fileExists( $appData, '/images/elements/imageearlier/a-photo.20x20.jpg' ) === true );

[ $status, $body ] = callUploadImage( $appData, [ 'type' => 'imageearlier', 'uri' => 'a-photo', 'locale' => 'de_DE', 'key' => 'photo' ], false, 0, 80, 40 );
check( '...and once the last element that names it takes a new name, the earlier file is gone', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/elements/imageearlier/a-photo.20x20.jpg' ) === false
	&& \Nino\Filesystem::fileExists( $appData, '/images/elements/imageearlier/a/photo.20x20.jpg' ) === true && \Nino\Filesystem::fileExists( $appData, '/images/elements/imageearlier/a-photo/photo.20x20.jpg' ) === true );

// The earlier forms of the name - a type with one image field names the file after the element alone, a field per language adds the
// language - are the field's own and are deleted with its picture
\Nino\Elements::insertElementType( $appData, '/imageone', [ 'photo' => [ 'type' => 'image', 'width' => 20, 'height' => 20 ] ] );
\Nino\Elements::insertElementType( $appData, '/imagelang', [ 'photo' => [ 'type' => 'image', 'width' => 20, 'height' => 20, 'locale' => true ] ] );
\Nino\Elements::insertElement( $appData, '/imageone/a', [], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/imagelang/a', [], 'de_DE' );
\Nino\Filesystem::putFileContent( $appData, '/images/elements/imageone/a.20x20.jpg', 'earlier picture' );
\Nino\Filesystem::putFileContent( $appData, '/images/elements/imagelang/a-en_US.20x20.jpg', 'earlier picture' );
\Nino\Elements::updateElement( $appData, '/imageone/a', [ 'photo' => 'elements/imageone/a.20x20.jpg' ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/imagelang/a', [ 'photo' => 'elements/imagelang/a-en_US.20x20.jpg' ], 'en_US' );
callRemoveImage( $appData, [ 'type' => 'imageone', 'uri' => 'a', 'locale' => 'de_DE', 'key' => 'photo' ] );
callRemoveImage( $appData, [ 'type' => 'imagelang', 'uri' => 'a', 'locale' => 'en_US', 'key' => 'photo' ] );
check( 'the picture of an earlier upload to the only image field of a type, named after the element alone, is deleted with its removal', \Nino\Filesystem::fileExists( $appData, '/images/elements/imageone/a.20x20.jpg' ) === false );
check( 'the picture of an earlier upload to a field per language, named after the element and the language, is deleted with its removal', \Nino\Filesystem::fileExists( $appData, '/images/elements/imagelang/a-en_US.20x20.jpg' ) === false );

// A save gives an image field no value of its own: the name is written by the upload, shown on
// public pages and the file that is deleted with the picture. The field keeps what it holds,
// or is emptied; every other value is refused with the field named, and nothing is written
\Nino\Elements::insertElementType( $appData, '/imagesave', [
	'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	'local' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'locale' => true ],
	'label' 	=> [ 'type' => 'string' ],
] );
\Nino\Elements::insertElement( $appData, '/imagesave/item1', [ 'label' => 'x' ], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/imagesave/item2', [ 'label' => 'y' ], 'de_DE' );
[ , $savedUpload ] = callUploadImage( $appData, [ 'type' => 'imagesave', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
$saveFile = $savedUpload['filename'];

$saveImage = static function( array $fields, array $more = [] ) use ( &$appData ): array {
	return ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], $more + [ 'type' => 'imagesave', 'uri' => 'item1', 'locale' => 'de_DE', 'fields' => $fields ] );
};

[ $status, $body ] = $saveImage( [ 'photo' => 'a [template /templates/page-intern] b' ] );
check( 'a save that sets an image field to a name of its own is refused with the field and its code', $status === 400 && ( $body['field'] ?? null ) === 'photo' && ( $body['code'] ?? null ) === 'elements_image_upload' );
check( '...and writes nothing, not even the other fields of the save', ( \Nino\Elements::getElement( $appData, '/imagesave/item1', '*' )['photo'] ?? null ) === $saveFile );
[ $status ] = $saveImage( [ 'photo' => 'template/page-home/hero/background.svg', 'label' => 'changed' ] );
check( 'a name of a file of another place is refused as well, and the field next to it is not written', $status === 400 && ( \Nino\Elements::getElement( $appData, '/imagesave/item1', '*' )['label'] ?? null ) === 'x' );
[ $status ] = $saveImage( [ 'photo' => $savedUpload['filename'] ], [ 'uri' => 'item2' ] );
check( 'the name of the picture of another element is refused', $status === 400 && ( \Nino\Elements::getElement( $appData, '/imagesave/item2', '*' )['photo'] ?? '' ) === '' );
[ $status ] = $saveImage( [ 'photo' => [ 'x' ] ] );
check( 'a value that is no string is refused too', $status === 400 );
[ $status ] = $saveImage( [ 'photo' => $saveFile, 'label' => 'kept' ] );
check( 'the name the element holds is accepted, as a form that sends the whole element sends it', $status === 200 && ( \Nino\Elements::getElement( $appData, '/imagesave/item1', '*' )['photo'] ?? null ) === $saveFile
	&& ( \Nino\Elements::getElement( $appData, '/imagesave/item1', '*' )['label'] ?? null ) === 'kept' );
[ $status ] = $saveImage( [ 'photo' => '', 'label' => 'kept' ] );
check( 'an empty value takes the picture out of the field and deletes the file of the type\'s own upload', $status === 200 && ( \Nino\Elements::getElement( $appData, '/imagesave/item1', '*' )['photo'] ?? 'x' ) === ''
	&& \Nino\Filesystem::fileExists( $appData, '/images/'. $saveFile ) === false );
[ $status ] = $saveImage( [ 'photo' => $saveFile ] );
check( 'a name the field no longer holds is refused', $status === 400 );

[ $status, $body ] = $saveImage( [ 'photo' => 'elements/imagesave/new.40x40.jpg' ], [ 'uri' => 'item3', 'isNew' => true ] );
check( 'a new element takes no image name either, and is not created', $status === 400 && ( $body['field'] ?? null ) === 'photo' && \Nino\Elements::getElement( $appData, '/imagesave/item3', '*' ) === false );
[ $status ] = $saveImage( [ 'photo' => '', 'label' => 'new' ], [ 'uri' => 'item3', 'isNew' => true ] );
check( 'a new element with the field empty is created', $status === 200 && ( \Nino\Elements::getElement( $appData, '/imagesave/item3', '*' )['label'] ?? null ) === 'new' );

// A field per language holds one name per language: what another language holds is no value of this one
[ , $localUpload ] = callUploadImage( $appData, [ 'type' => 'imagesave', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'local' ] );
[ $status ] = $saveImage( [ 'local' => $localUpload['filename'] ], [ 'locale' => 'en_US' ] );
check( 'the name a field holds in one language is refused for another language', $status === 400 && ( \Nino\Elements::getElement( $appData, '/imagesave/item1', 'en_US' )['local'] ?? '' ) !== $localUpload['filename'] );
[ $status ] = $saveImage( [ 'local' => $localUpload['filename'] ] );
check( '...and accepted for the language that holds it', $status === 200 );

// A name that only the language bucket of an element holds is held all the same, and so is one of another field of the element
$localPath = \Nino\Filesystem::path( $appData, '/images/'. $localUpload['filename'] );
\Nino\Elements::updateElement( $appData, '/imagesave/item1', [ 'local' => $localUpload['filename'] ], 'en_US' );
[ $status ] = callRemoveImage( $appData, [ 'type' => 'imagesave', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'local' ] );
check( 'removing the picture of one language keeps the file another language still names', $status === 200 && ( \Nino\Elements::getElement( $appData, '/imagesave/item1', 'de_DE' )['local'] ?? 'x' ) === '' && is_file( $localPath ) === true );
\Nino\Elements::insertElement( $appData, '/imagesave/item4', [ 'photo' => $localUpload['filename'] ], '*' );
ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'imagesave', 'uri' => 'item4' ] );
check( 'deleting an element leaves a file the language bucket of another element names', is_file( $localPath ) === true );

// A file is deleted only when it is one this type's uploads wrote and no element names it any more:
// a name that is in an element by other means - written by hand, kept over a model that changed -
// names whatever it likes
\Nino\Elements::insertElementType( $appData, '/imagegone', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
$kept = [
	'outside'	=> 'template/page-home/hero/background.svg',
	'other'		=> 'elements/imageremove/neighbour.40x40.jpg',
	'climbing'	=> 'elements/imagegone/../../outside.40x40.jpg',
];
foreach( [ 'template/page-home/hero/background.svg', 'elements/imageremove/neighbour.40x40.jpg', 'outside.40x40.jpg' ] as $file )
	\Nino\Filesystem::putFileContent( $appData, '/images/'. $file, 'a picture of somebody else' );

foreach( $kept as $name => $file ) {

	\Nino\Elements::insertElement( $appData, '/imagegone/'. $name, [ 'photo' => $file ], 'de_DE' );
	$target = \Nino\Filesystem::path( $appData, '/images/'. ( $name === 'climbing' ? 'outside.40x40.jpg' : $file ) );

	[ $status ] = callUploadImage( $appData, [ 'type' => 'imagegone', 'uri' => $name, 'locale' => 'de_DE', 'key' => 'photo' ] );
	check( 'replacing a picture by upload leaves the file of a name that is not this type\'s own ('. $name. ')', $status === 200 && is_file( $target ) === true && ( \Nino\Elements::getElement( $appData, '/imagegone/'. $name, '*' )['photo'] ?? '' ) !== $file );

	\Nino\Elements::updateElement( $appData, '/imagegone/'. $name, [ 'photo' => $file ], 'de_DE' );
	[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'imagegone', 'uri' => $name ] );
	check( 'deleting the element leaves the file of a name that is not this type\'s own ('. $name. ')', $status === 200 && is_file( $target ) === true && \Nino\Elements::getElement( $appData, '/imagegone/'. $name, '*' ) === false );
}

check( 'the folder of the type is no file of it', \Nino\Modules\Elements\Admin::removable( $appData, 'imagegone', 'elements/imagegone/' ) === false );
check( 'a name that climbs out of the type\'s folder is no file of it', \Nino\Modules\Elements\Admin::removable( $appData, 'imagegone', 'elements/imagegone/../outside.40x40.jpg' ) === false );

// ...and the file this type's upload wrote goes with the picture, unless another element names it
\Nino\Elements::insertElement( $appData, '/imagegone/first', [], 'de_DE' );
[ , $ownUpload ] = callUploadImage( $appData, [ 'type' => 'imagegone', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'photo' ] );
$ownPath = \Nino\Filesystem::path( $appData, '/images/'. $ownUpload['filename'] );
\Nino\Elements::insertElement( $appData, '/imagegone/second', [ 'photo' => $ownUpload['filename'] ], 'de_DE' );
ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'imagegone', 'uri' => 'first' ] );
check( 'a picture two elements name stays when one of them is deleted', is_file( $ownPath ) === true );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiDelete' ], [ 'type' => 'imagegone', 'uri' => 'second' ] );
check( '...and goes with the last element that names it', $status === 200 && is_file( $ownPath ) === false );

\Nino\Elements::insertElement( $appData, '/imagegone/third', [], 'de_DE' );
[ , $thirdUpload ] = callUploadImage( $appData, [ 'type' => 'imagegone', 'uri' => 'third', 'locale' => 'de_DE', 'key' => 'photo' ], true );
$thirdPath = \Nino\Filesystem::path( $appData, '/images/'. $thirdUpload['filename'] );
\Nino\Elements::insertElement( $appData, '/imagegone/fourth', [ 'photo' => $thirdUpload['filename'] ], 'de_DE' );
callUploadImage( $appData, [ 'type' => 'imagegone', 'uri' => 'third', 'locale' => 'de_DE', 'key' => 'photo' ], false );
check( 'a replaced picture that another element names is not deleted by the replacement', is_file( $thirdPath ) === true );

// A save that empties a field deletes the file of the type's own upload by the rule of the deletion of an element: not one another language or
// element names, not one outside the folder of the type's uploads - and nothing where the save is refused
\Nino\Elements::insertElementType( $appData, '/imagefree', [
	'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	'local' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'locale' => true ],
	'label' 	=> [ 'type' => 'string' ],
] );
foreach( [ 'one', 'two', 'three', 'four' ] as $uri )
	\Nino\Elements::insertElement( $appData, '/imagefree/'. $uri, [ 'label' => $uri ], 'de_DE' );
$freeSave = static function( string $uri, array $fields, array $more = [], string $locale = 'de_DE' ) use ( &$appData ): array {
	return ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], $more + [ 'type' => 'imagefree', 'uri' => $uri, 'locale' => $locale, 'fields' => $fields ] );
};
$freeFile = static fn( string $name ): string => \Nino\Filesystem::path( $GLOBALS['appData'], '/images/'. $name );

[ , $freeUpload ] = callUploadImage( $appData, [ 'type' => 'imagefree', 'uri' => 'one', 'locale' => 'de_DE', 'key' => 'photo' ] );
[ $status ] = $freeSave( 'one', [ 'label' => 'saved' ] );
check( 'a save that does not touch the image field deletes no file', $status === 200 && is_file( $freeFile( $freeUpload['filename'] ) ) === true );
[ $status ] = $freeSave( 'one', [ 'photo' => '', 'label' => 'other' ], [ 'was' => [ 'label' => 'stale' ] ] );
check( 'a save that is refused as changed since it was read empties no field and deletes no file', $status === 409 && is_file( $freeFile( $freeUpload['filename'] ) ) === true && ( \Nino\Elements::getElement( $appData, '/imagefree/one', '*' )['photo'] ?? '' ) === $freeUpload['filename'] );
[ $status ] = $freeSave( 'one', [ 'photo' => '', 'label' => 'other' ], [ 'was' => [ 'label' => 'saved' ] ] );
check( 'an empty value with the stamp of a form nobody else changed: the field is empty and the file is deleted', $status === 200 && is_file( $freeFile( $freeUpload['filename'] ) ) === false && ( \Nino\Elements::getElement( $appData, '/imagefree/one', '*' )['photo'] ?? 'x' ) === '' );

[ , $localDe ] = callUploadImage( $appData, [ 'type' => 'imagefree', 'uri' => 'two', 'locale' => 'de_DE', 'key' => 'local' ] );
\Nino\Elements::updateElement( $appData, '/imagefree/two', [ 'local' => $localDe['filename'] ], 'en_US' );
[ $status ] = $freeSave( 'two', [ 'local' => '' ] );
check( 'a field of a language emptied in one language keeps the file the other language names', $status === 200 && is_file( $freeFile( $localDe['filename'] ) ) === true && ( \Nino\Elements::getElement( $appData, '/imagefree/two', 'de_DE' )['local'] ?? 'x' ) === '' );
[ $status ] = $freeSave( 'two', [ 'local' => '' ], [], 'en_US' );
check( '...and the last language that names it deletes it when it is emptied', $status === 200 && is_file( $freeFile( $localDe['filename'] ) ) === false );

\Nino\Filesystem::putFileContent( $appData, '/images/shared-logo.png', 'a picture other pages use' );
\Nino\Filesystem::putFileContent( $appData, '/images/elements/imageremove/neighbour.40x40.jpg', 'a picture of another type' );
\Nino\Elements::updateElement( $appData, '/imagefree/three', [ 'photo' => 'shared-logo.png' ], 'de_DE' );
$freeSave( 'three', [ 'photo' => '' ] );
check( 'a name set by hand that lies outside the folder of the type\'s uploads is emptied from the field and its file stays', ( \Nino\Elements::getElement( $appData, '/imagefree/three', '*' )['photo'] ?? 'x' ) === '' && \Nino\Filesystem::fileExists( $appData, '/images/shared-logo.png' ) === true );
\Nino\Elements::updateElement( $appData, '/imagefree/three', [ 'photo' => 'elements/imageremove/neighbour.40x40.jpg' ], 'de_DE' );
$freeSave( 'three', [ 'photo' => '' ] );
check( '...so does a name in the folder of another type', \Nino\Filesystem::fileExists( $appData, '/images/elements/imageremove/neighbour.40x40.jpg' ) === true );

[ , $freeShared ] = callUploadImage( $appData, [ 'type' => 'imagefree', 'uri' => 'three', 'locale' => 'de_DE', 'key' => 'photo' ] );
\Nino\Elements::updateElement( $appData, '/imagefree/four', [ 'photo' => $freeShared['filename'] ], 'de_DE' );
$freeSave( 'three', [ 'photo' => '' ] );
check( 'a picture another element names stays when one element empties its field', is_file( $freeFile( $freeShared['filename'] ) ) === true );
$freeSave( 'four', [ 'photo' => '' ] );
check( '...and goes when the last one does', is_file( $freeFile( $freeShared['filename'] ) ) === false );

echo "\n";

// --- Elements image actions - two windows ------------------------------------

echo "Elements::apiGet, apiUploadImage and apiRemoveImage - the stamp of a picture that was read\n";

\Nino\Elements::insertElementType( $appData, '/imagetwo', [
	'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	'local' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'locale' => true ],
	'label' 	=> [ 'type' => 'string' ],
] );
\Nino\Elements::insertElementType( $appData, '/imageless', [ 'label' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElement( $appData, '/imageless/one', [ 'label' => 'one' ], 'de_DE' );
foreach( [ 'a', 'b', 'c', 'd', 'e', 'f' ] as $uri )
	\Nino\Elements::insertElement( $appData, '/imagetwo/'. $uri, [ 'label' => $uri ], 'de_DE' );

/** A request of its own: what the others read and wrote is not in its cache */
$window = static function() use ( &$appData ): array {
	$copy = $appData;
	unset( $copy['./nino/elements/cache'], $copy['./nino/filesystem/cache'] );
	return $copy;
};
$twoGet 		= static function( string $uri ) use ( $window ): array { $copy = $window(); return ninoCall( $copy, [ \Nino\Modules\Elements\Admin::class, 'apiGet' ], [ 'type' => 'imagetwo', 'uri' => $uri ] ); };
$twoUpload	= static function( array $data, int $variant = 0 ) use ( $window ): array { $copy = $window(); return callUploadImage( $copy, $data, false, $variant ); };
$twoRemove	= static function( array $data ) use ( $window ): array { $copy = $window(); return callRemoveImage( $copy, $data ); };
$twoField		= static function( string $uri, string $key = 'photo', string $locale = '*' ) use ( $window ): mixed { $copy = $window(); return \Nino\Elements::getElement( $copy, '/imagetwo/'. $uri, $locale )[$key] ?? null; };
$stampOf		= static fn( string $name ): string => $name === '' ? '' : hash( 'sha256', $name. "\0". (string) file_get_contents( \Nino\Filesystem::path( $GLOBALS['appData'], '/images/'. $name ) ) );
$bytesOf		= static fn( string $name ): string => is_file( \Nino\Filesystem::path( $GLOBALS['appData'], '/images/'. $name ) ) === true ? (string) sha1_file( \Nino\Filesystem::path( $GLOBALS['appData'], '/images/'. $name ) ) : '(none)';
$target			= static fn( string $uri, string $key = 'photo', string $locale = 'de_DE' ): array => [ 'type' => 'imagetwo', 'uri' => $uri, 'locale' => $locale, 'key' => $key ];
$changed		= static fn( string $key, string $stored ): array => [
	'error' => 'changed since it was read: '. $key, 'code' => 'elements_image_changed', 'params' => [ $key ], 'field' => $key,
	'fields' => [ [ 'field' => $key, 'error' => 'changed since it was read', 'code' => 'elements_image_changed' ] ], 'stored' => [ $key => $stored ],
];

[ , $body ] = $twoGet( 'a' );
check( 'get answers the stamps of the pictures beside global, locales and raw: one for each image field, \'\' for a field with no picture', array_keys( $body ) === [ 'global', 'locales', 'raw', 'images' ] && $body['images'] === [ 'global' => [ 'photo' => '' ], 'locales' => [ 'de_DE' => [ 'local' => '' ], 'en_US' => [ 'local' => '' ] ] ] );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiGet' ], [ 'type' => 'imageless', 'uri' => 'one' ] );
check( '...a type with no image field has none: both lists are empty', $body['images'] === [ 'global' => [], 'locales' => [] ] );

// an upload over a picture another window uploaded under the same name
[ $status, $body ] = $twoUpload( $target( 'a' ) );
$name = $body['filename'];
check( 'an upload that sends no stamp is answered as it always was: no stamp in the answer', $status === 200 && array_key_exists( 'stamp', $body ) === false );
[ , $got ] = $twoGet( 'a' );
$stamp0 = $got['images']['global']['photo'];
check( 'the stamp of a picture is made of its name and its bytes', $stamp0 === $stampOf( $name ) && $stamp0 !== '' );
$peerBody = peerRun( 'upload', $sandbox, [ 'data' => $target( 'a' ), 'variant' => 1 ] );
check( 'another process uploads a picture of other bytes under the same name', $peerBody['status'] === 200 && $peerBody['body']['filename'] === $name && $stampOf( $name ) !== $stamp0 );
$theirs = $bytesOf( $name );
[ $status, $body ] = $twoUpload( $target( 'a' ) + [ 'stamp' => $stamp0 ] );
check( 'an upload with the stamp it read: 409 elements_image_changed, the key, the field, the stamp of what the field holds then as stored', $status === 409 && $body === $changed( 'photo', $stampOf( $name ) ) );
check( '...the file has the bytes of the other process, byte for byte, and the field holds its name', $bytesOf( $name ) === $theirs && $twoField( 'a' ) === $name );
[ $status, $body ] = $twoUpload( $target( 'a' ) + [ 'stamp' => $body['stored']['photo'] ] );
[ , $got ] = $twoGet( 'a' );
check( '...the upload with what the refusal said: 200, the file has its bytes, and the answer carries the stamp the next get answers', $status === 200 && $bytesOf( $name ) !== $theirs && $body['stamp'] === $got['images']['global']['photo'] && $body['stamp'] === $stampOf( $name ) );
[ $status, $body ] = $twoUpload( $target( 'a' ) + [ 'stamp' => $body['stamp'] ], 1 );
check( '...and the next one with that stamp: 200 once more, with another stamp', $status === 200 && $body['stamp'] === $stampOf( $name ) );

// a removal of a picture another window uploaded into an empty field
$stampEmpty = ( $twoGet( 'b' )[1] )['images']['global']['photo'];
$peerBody = peerRun( 'upload', $sandbox, [ 'data' => $target( 'b' ), 'variant' => 1 ] );
$nameB = $peerBody['body']['filename'];
$theirs = $bytesOf( $nameB );
[ $status, $body ] = $twoRemove( $target( 'b' ) + [ 'stamp' => $stampEmpty ] );
check( 'a removal of a field that held no picture when it was read and holds one since: 409 elements_image_changed, the stamp of that picture as stored', $stampEmpty === '' && $status === 409 && $body === $changed( 'photo', $stampOf( $nameB ) ) );
check( '...the field and the file are as the other process left them', $twoField( 'b' ) === $nameB && $bytesOf( $nameB ) === $theirs );
[ $status, $body ] = $twoRemove( $target( 'b' ) + [ 'stamp' => $stampOf( $nameB ) ] );
check( '...the removal with what the refusal said: 200, the field is empty and the file is deleted', $status === 200 && $body === [ 'filename' => null ] && $twoField( 'b' ) === '' && is_file( \Nino\Filesystem::path( $appData, '/images/'. $nameB ) ) === false );
[ $status, $body ] = $twoRemove( $target( 'b' ) + [ 'stamp' => 'a stamp that is long out of date' ] );
check( 'the removal of a field that holds no picture answers 200 with no filename, whatever the stamp says', $status === 200 && $body === [ 'filename' => null ] );

// an upload over a picture another window removed
$twoUpload( $target( 'c' ) );
[ , $got ] = $twoGet( 'c' );
$stampC = $got['images']['global']['photo'];
$peerBody = peerRun( 'removeimage', $sandbox, [ 'data' => $target( 'c' ) ] );
check( 'another process removes the picture', $peerBody['status'] === 200 && $twoField( 'c' ) === '' );
[ $status, $body ] = $twoUpload( $target( 'c' ) + [ 'stamp' => $stampC ] );
check( 'an upload with the stamp of a picture that is gone: 409 elements_image_changed, stored is \'\'', $status === 409 && $body === $changed( 'photo', '' ) && $twoField( 'c' ) === '' );
[ $status, $body ] = $twoUpload( $target( 'c' ) + [ 'stamp' => '' ] );
check( '...with what the refusal said: 200', $status === 200 && $twoField( 'c' ) !== '' );

// a removal of a picture another window replaced
[ $status, $body ] = $twoUpload( $target( 'd' ) );
$nameD = $body['filename'];
[ , $got ] = $twoGet( 'd' );
$stampD = $got['images']['global']['photo'];
peerRun( 'upload', $sandbox, [ 'data' => $target( 'd' ), 'variant' => 1 ] );
[ $status, $body ] = $twoRemove( $target( 'd' ) + [ 'stamp' => $stampD ] );
check( 'a removal of a picture another window replaced under the same name: 409, and the picture stays', $status === 409 && ( $body['code'] ?? '' ) === 'elements_image_changed' && $twoField( 'd' ) === $nameD && is_file( \Nino\Filesystem::path( $appData, '/images/'. $nameD ) ) === true );
[ $status ] = $twoRemove( $target( 'd' ) );
check( '...and with no stamp it is removed as it always was', $status === 200 && $twoField( 'd' ) === '' );

// a field of a language: the stamp is the language's own
$twoUpload( $target( 'e', 'local', 'de_DE' ) );
$twoUpload( $target( 'e', 'local', 'en_US' ) );
[ , $got ] = $twoGet( 'e' );
check( 'a field per language has a stamp for each language', $got['images']['global'] === [ 'photo' => '' ] && array_keys( $got['images']['locales'] ) === [ 'de_DE', 'en_US' ] && $got['images']['locales']['de_DE']['local'] !== '' && $got['images']['locales']['en_US']['local'] !== '' && $got['images']['locales']['de_DE']['local'] !== $got['images']['locales']['en_US']['local'] );
peerRun( 'upload', $sandbox, [ 'data' => $target( 'e', 'local', 'de_DE' ), 'variant' => 1 ] );
[ $status ] = $twoUpload( $target( 'e', 'local', 'en_US' ) + [ 'stamp' => $got['images']['locales']['en_US']['local'] ] );
check( 'an upload to one language is no conflict with a picture another process put in the other language', $status === 200 );
[ $status, $body ] = $twoUpload( $target( 'e', 'local', 'de_DE' ) + [ 'stamp' => $got['images']['locales']['de_DE']['local'] ] );
check( '...in the language it was put in it is, and the stamp is that language\'s', $status === 409 && $body['field'] === 'local' && $body['stored'] === [ 'local' => $stampOf( $twoField( 'e', 'local', 'de_DE' ) ) ] );

// the shape of the stamp, before the rights and before the field is looked at
ninoUser( $appData, 'described@example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM, '/_admin/elements/imagetwo/update/label' ], 'described password' );
foreach( [ 'a number' => 5, 'a list' => [ 'x' ], 'null' => null, 'a flag' => true ] as $what => $odd ) {
	foreach( [ 'upload' => $twoUpload, 'removal' => $twoRemove ] as $action => $call ) {
		[ $status, $body ] = $call( $target( 'f' ) + [ 'stamp' => $odd ] );
		check( 'the '. $action. ' with a stamp that is '. $what. ': 400 elements_stamp_invalid, before the right to change the field is asked', $status === 400 && $body === [ 'error' => 'the option stamp is the text the image was read with', 'code' => 'elements_stamp_invalid' ] );
	}
}
[ $status, $body ] = $twoUpload( $target( 'f' ) + [ 'stamp' => '' ] );
check( 'a stamp that is a text is asked after that: the account that may not change the field is 403', $status === 403 && $body['code'] === 'elements_fields_not_allowed' );
[ $status, $body ] = $twoUpload( [ 'type' => 'imagetwo', 'uri' => 'f', 'locale' => 'zz_ZZ', 'key' => 'photo', 'stamp' => 5 ] );
check( '...and the type, the uri and the language are told before it', $status === 400 && $body['code'] === 'elements_locale_invalid' );
ninoUser( $appData, 'admin@example.com' );
ninoDeleteUser( $appData, 'described@example.com' );

// The lock of the type file is held while the picture is written: a process that holds it keeps the file as it is until it lets go
if( is_readable( '/proc/locks' ) === false )
	echo "  skip - an upload that waits for the lock of the type file leaves the file of the picture as it is: /proc/locks is not there, and it is what tells that the upload waits\n";
else {
	$twoUpload( $target( 'f' ) );
	$nameF = $twoField( 'f' );
	$before = $bytesOf( $nameF );
	$locked	= $sandbox. '/peer-locked';
	$go			= $sandbox. '/peer-go';
	$holder	= peerStart( 'hold', $sandbox, [ 'type' => 'imagetwo', 'locked' => $locked, 'go' => $go ] );

	while( is_file( $locked ) === false && peerRuns( $holder ) === true )
		usleep( 2000 );

	$uploader = peerStart( 'upload', $sandbox, [ 'data' => $target( 'f' ), 'variant' => 1 ] );

	while( lockWaits( $appData, '/elements/imagetwo.php' ) === false && peerRuns( $uploader ) === true )
		usleep( 2000 );

	$during = $bytesOf( $nameF );
	file_put_contents( $go, 'go' );
	peerEnd( $holder );
	$answered = json_decode( peerEnd( $uploader ), true );
	check( 'an upload that waits for the lock another process holds has not touched the file of the picture: its bytes are as they were', $during === $before );
	check( '...and when the lock is let go it writes its picture: 200 and other bytes', ( $answered['status'] ?? 0 ) === 200 && $bytesOf( $nameF ) !== $before );
	unlink( $locked );
	unlink( $go );
}

// What happens after the write of the element has let go of the lock of the type file, and the ways out of the locked region. A second
// process writes in the gap; a callback of the model's field in that process says by a file that it holds the lock, and the committed hook of
// this one that it has let go of it
\Nino\Elements::insertElementType( $appData, '/imagerace', [
	'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'callbacks' => [ '/rp/b' ] ],
	'label' 	=> [ 'type' => 'string' ],
] );
foreach( [ 'r1', 'r2', 'r3', 'u', 'r', 'x1', 'x2', 'x3', 'x4' ] as $uri )
	\Nino\Elements::insertElement( $appData, '/imagerace/'. $uri, [ 'label' => $uri ], 'de_DE' );
$raceTarget	= static fn( string $uri ): array => [ 'type' => 'imagerace', 'uri' => $uri, 'locale' => 'de_DE', 'key' => 'photo' ];
$raceUpload	= static function( string $uri, array $more = [], int $variant = 1, bool $alpha = false ) use ( $window, $raceTarget ): array { $copy = $window(); return callUploadImage( $copy, $raceTarget( $uri ) + $more, $alpha, $variant ); };
$raceRemove	= static function( string $uri, array $more = [] ) use ( $window, $raceTarget ): array { $copy = $window(); return callRemoveImage( $copy, $raceTarget( $uri ) + $more ); };
$raceStamp	= static function( string $uri ) use ( $window ): string { $copy = $window(); return ninoCall( $copy, [ \Nino\Modules\Elements\Admin::class, 'apiGet' ], [ 'type' => 'imagerace', 'uri' => $uri ] )[1]['images']['global']['photo']; };
$raceField	= static function( string $uri ) use ( $window ): mixed { $copy = $window(); return \Nino\Elements::getElement( $copy, '/imagerace/'. $uri, '*' )['photo'] ?? null; };
$raceFile		= static fn( string $name ): string => \Nino\Filesystem::path( $GLOBALS['appData'], '/images/'. $name );
$signal			= static fn( string $name ): string => $GLOBALS['sandbox']. '/race-'. $name;
$raceDone		= static function( array $names ) use ( $signal ): void { foreach( $names as $name ) @unlink( $signal( $name ) ); };
$waitFor		= static function( callable $condition, array $peers ): void { while( $condition() !== true && count( array_filter( $peers, 'peerRuns' ) ) > 0 ) usleep( 2000 ); };

{

	// R1: the answer of an upload carries the stamp of the picture this request wrote, not of one another writer put under the same name
	$raceUpload( 'r1' );
	$A = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( 'r1' ) + [ 'stamp' => $raceStamp( 'r1' ) ], 'variant' => 2, 'pauseCommitted' => [ 'paused' => $signal( 'r1a' ), 'go' => $signal( 'r1go' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 'r1a' ) ), [ $A ] );
	$peerB = peerRun( 'upload', $sandbox, [ 'data' => $raceTarget( 'r1' ), 'variant' => 0 ] );
	file_put_contents( $signal( 'r1go' ), 'go' );
	$answerA = json_decode( peerEnd( $A ), true );
	check( 'two uploads of one name with the lock let go between the write and the answer of the first: both are 200', ( $answerA['status'] ?? 0 ) === 200 && $peerB['status'] === 200 );
	check( '...the stamp the first is answered is the one of its own picture: not the stamp of the second\'s picture, which the field holds', is_string( $answerA['body']['stamp'] ?? null ) === true && $answerA['body']['stamp'] !== $raceStamp( 'r1' ) );
	[ $status, $body ] = $raceRemove( 'r1', [ 'stamp' => $answerA['body']['stamp'] ] );
	check( '...and a removal with it is the conflict it is: 409, and the second\'s picture stays', $status === 409 && $body['code'] === 'elements_image_changed' && $raceField( 'r1' ) !== '' && is_file( $raceFile( $peerB['body']['filename'] ) ) === true );
	$raceDone( [ 'r1a', 'r1go' ] );
}

if( is_readable( '/proc/locks' ) === false )
	echo "  skip - the pins of a process that waits for the lock of the type file (the old file of a changed name, the file of a removal, a refused upload, a save, an undo that is taken back): /proc/locks is not there, and it is what tells that a process waits for the lock\n";
else {

	// R2: the old file of an upload that changed the name is deleted where no element names it, under the lock: the writer that has written the
	// old name and holds the lock is waited for, and its file stays
	[ , $first ] = $raceUpload( 'r2' );
	$jpg = $first['filename'];
	$A = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( 'r2' ), 'variant' => 2, 'alpha' => true, 'pauseCommitted' => [ 'paused' => $signal( 'r2a' ), 'go' => $signal( 'r2go' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 'r2a' ) ), [ $A ] );
	$B = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( 'r2' ), 'variant' => 0, 'pauseField' => [ 'uri' => '/rp/b', 'paused' => $signal( 'r2b' ), 'go' => $signal( 'r2bgo' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 'r2b' ) ), [ $B ] );
	$theirs = $bytesOf( $jpg );
	file_put_contents( $signal( 'r2go' ), 'go' );
	$waitFor( static fn(): bool => lockWaits( $appData, '/elements/imagerace.php' ), [ $A ] );
	$aWaited = lockWaits( $appData, '/elements/imagerace.php' );
	$during = $bytesOf( $jpg );
	file_put_contents( $signal( 'r2bgo' ), 'go' );
	peerEnd( $A );
	peerEnd( $B );
	check( 'an upload that changed the format, whose deletion of the old file waits for the lock of a writer who has written the old name: it waits, and the old file is the writer\'s bytes while it waits and after it, and the field names it', $aWaited === true && $theirs !== '(none)' && $during === $theirs && $bytesOf( $jpg ) === $theirs && $raceField( 'r2' ) === $jpg );
	$raceDone( [ 'r2a', 'r2go', 'r2b', 'r2bgo' ] );

	// R3: the file of a removal is deleted where no element names it: not one another writer is writing under the lock this removal waits for
	[ , $first ] = $raceUpload( 'r3' );
	$name = $first['filename'];
	$A = peerStart( 'removeimage', $sandbox, [ 'data' => $raceTarget( 'r3' ), 'pauseCommitted' => [ 'paused' => $signal( 'r3a' ), 'go' => $signal( 'r3go' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 'r3a' ) ), [ $A ] );
	$B = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( 'r3' ), 'variant' => 0, 'pauseField' => [ 'uri' => '/rp/b', 'paused' => $signal( 'r3b' ), 'go' => $signal( 'r3bgo' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 'r3b' ) ), [ $B ] );
	$theirs = $bytesOf( $name );
	file_put_contents( $signal( 'r3go' ), 'go' );
	$waitFor( static fn(): bool => lockWaits( $appData, '/elements/imagerace.php' ), [ $A ] );
	$during = $bytesOf( $name );
	file_put_contents( $signal( 'r3bgo' ), 'go' );
	peerEnd( $A );
	peerEnd( $B );
	check( 'a removal that waits for the lock of a writer who has written the same name leaves the file: it is the writer\'s bytes while it waits and after it, and the field names it', $theirs !== '(none)' && $during === $theirs && $bytesOf( $name ) === $theirs && $raceField( 'r3' ) === $name );
	$raceDone( [ 'r3a', 'r3go', 'r3b', 'r3bgo' ] );

	// a writer replaces the picture under the lock while an upload or a removal that read the old stamp waits for it
	foreach( [ 'u' => 'upload', 'r' => 'removeimage' ] as $uri => $mode ) {

		$raceUpload( $uri );
		$stamp = $raceStamp( $uri );
		$holder = peerStart( 'hold', $sandbox, [ 'type' => 'imagerace', 'locked' => $signal( 'l'. $uri ), 'go' => $signal( 'g'. $uri ), 'then' => 'replace', 'uri' => $uri, 'key' => 'photo' ] );
		$waitFor( static fn(): bool => is_file( $signal( 'l'. $uri ) ), [ $holder ] );
		$A = peerStart( $mode, $sandbox, [ 'data' => $raceTarget( $uri ) + [ 'stamp' => $stamp ], 'variant' => 3 ] );
		$waitFor( static fn(): bool => lockWaits( $appData, '/elements/imagerace.php' ), [ $A ] );
		file_put_contents( $signal( 'g'. $uri ), 'go' );
		peerEnd( $holder );
		$answerA = json_decode( peerEnd( $A ), true );
		check( ( $mode === 'upload' ? 'an upload' : 'a removal' ). ' with the stamp it read that waited for the lock while another writer replaced the picture: 409 elements_image_changed, the other\'s picture is the field\'s and its file stays', ( $answerA['status'] ?? 0 ) === 409 && ( $answerA['body']['code'] ?? '' ) === 'elements_image_changed'
			&& $raceField( $uri ) === 'elements/imagerace/'. $uri. '.40x40.png' && (string) @file_get_contents( $raceFile( 'elements/imagerace/'. $uri. '.40x40.png' ) ) === 'png bytes of the holder' );
		$raceDone( [ 'l'. $uri, 'g'. $uri ] );
	}

	// R4: an upload is vetoed while a second upload of the same picture under the same name queues on the lock: the second one's file has the
	// bytes of the first one's and is not its file, so that taking the first one back leaves it. Which of the two gets the lock first when the first lets
	// go of it is the kernel's to decide: the pin holds in either order and tells the one it is about in about every second round, so there are twenty
	foreach( range( 1, 20 ) as $round ) {

		$uri = 'q'. $round;
		\Nino\Elements::insertElement( $appData, '/imagerace/'. $uri, [ 'label' => $uri ], 'de_DE' );
		[ , $first ] = $raceUpload( $uri, [], 0 );
		$name = $first['filename'];
		$old = $bytesOf( $name );
		$A = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( $uri ), 'variant' => 2, 'vetoPause' => [ 'type' => 'imagerace', 'paused' => $signal( 'q'. $round. 'a' ), 'go' => $signal( 'q'. $round. 'go' ) ] ] );
		$waitFor( static fn(): bool => is_file( $signal( 'q'. $round. 'a' ) ), [ $A ] );
		$B = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( $uri ), 'variant' => 2 ] );
		$waitFor( static fn(): bool => lockWaits( $appData, '/elements/imagerace.php' ), [ $B ] );
		file_put_contents( $signal( 'q'. $round. 'go' ), 'go' );
		$answerA = json_decode( peerEnd( $A ), true );
		$answerB = json_decode( peerEnd( $B ), true );
		check( 'a vetoed upload and a second upload of the same picture under the same name that queued for the lock (round '. $round. '): the veto is 400, the second is 200, and after both the file is the second\'s - not the old bytes put back over it - and the field names it', ( $answerA['status'] ?? 0 ) === 400 && ( $answerB['status'] ?? 0 ) === 200
			&& $bytesOf( $name ) !== $old && $bytesOf( $name ) !== '(none)' && $raceField( $uri ) === $name );
		$raceDone( [ 'q'. $round. 'a', 'q'. $round. 'go' ] );
	}

	// a save that empties the field lets go of the file under the lock: a writer that has written the same name and waits in a callback is not deleted under
	\Nino\Elements::insertElement( $appData, '/imagerace/s1', [ 'label' => 's1' ], 'de_DE' );
	[ , $first ] = $raceUpload( 's1' );
	$name = $first['filename'];
	$saver = peerStart( 'save', $sandbox, [ 'type' => 'imagerace', 'uri' => 's1', 'locale' => 'de_DE', 'fields' => [ 'photo' => '' ], 'pauseCommitted' => [ 'paused' => $signal( 's1a' ), 'go' => $signal( 's1go' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 's1a' ) ), [ $saver ] );
	$B = peerStart( 'upload', $sandbox, [ 'data' => $raceTarget( 's1' ), 'variant' => 0, 'pauseField' => [ 'uri' => '/rp/b', 'paused' => $signal( 's1b' ), 'go' => $signal( 's1bgo' ) ] ] );
	$waitFor( static fn(): bool => is_file( $signal( 's1b' ) ), [ $B ] );
	$theirs = $bytesOf( $name );
	file_put_contents( $signal( 's1go' ), 'go' );
	$waitFor( static fn(): bool => lockWaits( $appData, '/elements/imagerace.php' ), [ $saver ] );
	$during = $bytesOf( $name );
	file_put_contents( $signal( 's1bgo' ), 'go' );
	$saved = json_decode( peerEnd( $saver ), true );
	peerEnd( $B );
	check( 'a save that empties the field, waiting for the lock of a writer who has written the same name, leaves the file: the writer\'s bytes while it waits and after it', ( $saved['ok'] ?? false ) === true && $theirs !== '(none)' && $during === $theirs && $bytesOf( $name ) === $theirs && $raceField( 's1' ) === $name );
	$raceDone( [ 's1a', 's1go', 's1b', 's1bgo' ] );
}

// A refused write puts the old bytes back only while the file holds what the request wrote: a picture another writer has put under the name
// meanwhile (the veto callback does, in this process, what that writer does between the refusal and the undo) stays
\Nino\Elements::insertElement( $appData, '/imagerace/v1', [ 'label' => 'v1' ], 'de_DE' );
[ , $first ] = $raceUpload( 'v1' );
$name = $first['filename'];
$copy = $window();
\Nino\Callbacks::registerCallback( $copy, '/nino/elements/imagerace/update', static function( array &$appData, mixed &$data ) use ( $name ): bool {
	\Nino\Images::restore( $appData, $name, 'the picture of another writer' );
	return false;
} );
[ $status ] = callUploadImage( $copy, $raceTarget( 'v1' ), false, 0 );
check( 'an upload whose write is vetoed takes back no file whose bytes are not the ones it wrote: what is there stays', $status === 400 && (string) file_get_contents( $raceFile( $name ) ) === 'the picture of another writer' );
check( '...and the undo of a refused write, which takes the lock of the type file, lets go of it', \Nino\Filesystem::isLocked( $copy, '/elements/imagerace.php' ) === false );
$raceUpload( 'x4' );
$copy = $window();
callRemoveImage( $copy, $raceTarget( 'x4' ) );
check( 'a removal that deletes its file under the lock of the type file lets go of it', \Nino\Filesystem::isLocked( $copy, '/elements/imagerace.php' ) === false && $raceField( 'x4' ) === '' );

// every way out of the locked region lets go of the lock of the type file
$freeOf = static function( array &$copy ): bool { return \Nino\Filesystem::isLocked( $copy, '/elements/imagerace.php' ) === false; };
$raceUpload( 'x1' );
$copy = $window();
callUploadImage( $copy, $raceTarget( 'x1' ) + [ 'stamp' => 'wrong' ] );
check( 'an upload refused as changed since it was read does not hold the lock of the type file', $freeOf( $copy ) === true );
$copy = $window();
\Nino\Callbacks::registerCallback( $copy, \Nino\Images::RENDER, static function( array &$appData, mixed &$image ): mixed { throw new \RuntimeException( 'render threw' ); } );
try { callUploadImage( $copy, $raceTarget( 'x1' ) ); } catch( \RuntimeException $e ) { }
check( '...nor does one whose picture cannot be drawn, by a throw in the callback', $freeOf( $copy ) === true );
$copy = $window();
\Nino\Callbacks::registerCallback( $copy, \Nino\Images::RENDER, static function( array &$appData, mixed &$image ): mixed { $image['filename'] = false; return null; } );
callUploadImage( $copy, $raceTarget( 'x1' ) );
check( '...nor one that cannot be processed', $freeOf( $copy ) === true );
$copy = $window();
callRemoveImage( $copy, $raceTarget( 'x1' ) + [ 'stamp' => 'wrong' ] );
check( 'a removal refused as changed since it was read does not hold it', $freeOf( $copy ) === true );
$copy = $window();
callRemoveImage( $copy, $raceTarget( 'x2' ) );
check( '...nor one of a field that holds no picture', $freeOf( $copy ) === true );
$copy = $window();
\Nino\Callbacks::registerCallback( $copy, '/nino/elements/imagerace/update', static function( array &$appData, mixed &$data ): mixed { throw new \RuntimeException( 'update threw' ); } );
try { callRemoveImage( $copy, $raceTarget( 'x1' ) ); } catch( \RuntimeException $e ) { }
check( '...nor one whose write throws', $freeOf( $copy ) === true );
$raceUpload( 'x3' );
$copy = $window();
\Nino\Elements::save( $copy, 'imagerace', 'x3', 'de_DE', [ 'photo' => '' ] );
check( 'a save that emptied an image field and deleted its file does not hold the lock of the type file', $freeOf( $copy ) === true && $raceField( 'x3' ) === '' );

echo "\n";


// --- Admin\Images::apiList / apiUpload --------------------------------------

echo "Admin\\Images::apiList / apiUpload\n";

$appData['/nino/html/images'] = [
	'/hero' => [ 'label' => 'Hero-Banner', 'width' => 60, 'height' => 40, 'filename' => null ],
];
// The slots live in config.php: an upload writes its record there, not into this request's copy
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );

/**
 *	Call Admin\Images::apiUpload with a fake uploaded file
 *
 *	@param		array 		&$appData
 *	@param		string		$uri
 *
 *	@return		array			[ statusCode, body, request ]
 */
function callUploadSlotImage( array &$appData, string $uri ): array {
	$path = fakeUploadedFile();
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'test.jpg', 'size' => filesize( $path ) ];
	$response = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiUpload' ], [ 'uri' => $uri ] );
	@unlink( $path );
	return $response;
}

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$slots = $body['slots'] ?? [];
check( 'apiList returns every developer-fixed slot', count( $slots ) === 1 && $slots[0]['uri'] === '/hero' );
check( 'apiList reports no url for a slot with no image yet', $slots[0]['url'] === null );

[ $slotStatus, $slotBody ] = callUploadSlotImage( $appData, '/hero' );
check( 'a valid upload for a known slot succeeds', $slotStatus === 200 && is_string( $slotBody['filename'] ?? null ) === true );
check( 'the slot uri\'s leading slash is stripped for the deterministic path', $slotBody['filename'] === 'hero.60x40.jpg' );

$slotUploadPath = \Nino\Filesystem::path( $appData, '/images/'. $slotBody['filename'] );
check( 'the processed file exists on disk', is_file( $slotUploadPath ) === true );
check( 'the answer of an upload carries the weight of the stored file', ( $slotBody['bytes'] ?? null ) === filesize( $slotUploadPath ) );

// The directory of the panel shows the file, its weight and the size it really has in the same answer as the slots: nothing is asked for one by one
[ , $filedBody ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$filedRow = $filedBody['slots'][0];
check( 'apiList names the file of a slot that has a picture, its weight and the size it is stored at', $filedRow['file'] === $slotBody['filename'] && $filedRow['bytes'] === filesize( $slotUploadPath ) && $filedRow['shown'] === [ 'width' => 60, 'height' => 40 ] );
$appData['/nino/html/images']['/handwritten'] = [ 'label' => 'Hand written', 'width' => 60, 'height' => 40, 'filename' => '../hero.60x40.jpg' ];
[ , $handBody ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$handRow = array_values( array_filter( $handBody['slots'], static fn( array $slot ): bool => $slot['uri'] === '/handwritten' ) )[0];
check( 'a name that climbs out of the folder of the pictures is no picture here: no file, no address, no weight, no size - the answer names no file outside it', $handRow['file'] === null && $handRow['url'] === null && $handRow['bytes'] === 0 && $handRow['shown'] === null );
$appData['/nino/html/images']['/handwritten']['filename'] = '/'. $slotBody['filename'];
[ , $handBody ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$handRow = array_values( array_filter( $handBody['slots'], static fn( array $slot ): bool => $slot['uri'] === '/handwritten' ) )[0];
check( '...as does an absolute one, though it would name the same file below the folder', $handRow['file'] === null && $handRow['url'] === null && $handRow['bytes'] === 0 && $handRow['shown'] === null );
$appData['/nino/html/images']['/handwritten']['filename'] = "hero\x01.60x40.jpg";
[ , $handBody ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$handRow = array_values( array_filter( $handBody['slots'], static fn( array $slot ): bool => $slot['uri'] === '/handwritten' ) )[0];
check( '...and so does a name with a control character in it', $handRow['file'] === null && $handRow['url'] === null && \Nino\Modules\Images\Admin::named( "a\x7Fb" ) === false && \Nino\Modules\Images\Admin::named( 'a/b.webp' ) === true );
unset( $appData['/nino/html/images']['/handwritten'] );
check( 'the filename is committed to the slot immediately', ( \Nino\Images::getSlot( $appData, '/hero' )['filename'] ?? null ) === $slotBody['filename'] );

[ $slotStatus2, $slotBody2 ] = callUploadSlotImage( $appData, '/hero' );
check( 'uploading a replacement succeeds and overwrites the same path', $slotStatus2 === 200 && $slotBody2['filename'] === $slotBody['filename'] && is_file( $slotUploadPath ) === true );

[ $slotStatusUnknown ] = callUploadSlotImage( $appData, 'does-not-exist' );
check( 'uploading to an unknown slot is rejected', $slotStatusUnknown === 404 );

// The admin now groups slots by the uri's first path segment (eg. "/home/hero" ->
// category "home") - a slot uri is just a free-form array key, so this needs no
// kernel/admin support of its own, but is worth locking in as a real upload
$appData['/nino/html/images']['/home/hero'] = [ 'label' => 'Hero', 'width' => 60, 'height' => 40, 'filename' => null ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
[ $categoryStatus, $categoryBody ] = callUploadSlotImage( $appData, '/home/hero' );
check( 'uploading to a category-style ("/<category>/<identifier>") slot uri succeeds', $categoryStatus === 200 && $categoryBody['filename'] === 'home/hero.60x40.jpg' );
check( 'the file lands at the nested deterministic path', is_file( \Nino\Filesystem::path( $appData, '/images/'. $categoryBody['filename'] ) ) === true );

// The answer says how large the picture is as it is shown, and whether that is
// below what the slot asks for - crop mode scales such a picture up
/**
 *	A jpeg of a given size with an Exif orientation of its own
 *
 *	@param		int				$width				Stored width
 *	@param		int				$height				Stored height
 *	@param		int				$orientation	1-8, 1 writes no Exif block
 *	@param		int				$red					Red of the plain colour it is filled with, blue is the rest
 *
 *	@return		string
 */
function orientedJpeg( int $width, int $height, int $orientation, int $red = 0 ): string {
	$img = imagecreatetruecolor( $width, $height );
	imagefill( $img, 0, 0, imagecolorallocate( $img, $red, 0, 200 - $red ) );
	ob_start();
	imagejpeg( $img, null, 90 );
	$bytes = ob_get_clean();
	imagedestroy( $img );
	if( $orientation === 1 )
		return $bytes;
	$tiff = 'MM'. pack( 'n', 42 ). pack( 'N', 8 ). pack( 'n', 1 ). pack( 'n', 0x0112 ). pack( 'n', 3 ). pack( 'N', 1 ). pack( 'n', $orientation ). "\0\0". pack( 'N', 0 );
	$payload = "Exif\0\0". $tiff;
	return substr( $bytes, 0, 2 ). "\xFF\xE1". pack( 'n', strlen( $payload ) + 2 ). $payload. substr( $bytes, 2 );
}

/**
 *	Call Admin\Images::apiUpload with the given bytes
 *
 *	@param		array 		&$appData
 *	@param		string		$uri
 *	@param		string		$bytes
 *
 *	@return		array			[ statusCode, body, request ]
 */
function callUploadSlotBytes( array &$appData, string $uri, string $bytes ): array {
	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	file_put_contents( $path, $bytes );
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'test.jpg', 'size' => filesize( $path ) ];
	$response = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiUpload' ], [ 'uri' => $uri ] );
	@unlink( $path );
	return $response;
}

$appData['/nino/html/images']['/big'] 	= [ 'label' => 'Big', 'width' => 800, 'height' => 600, 'filename' => null ];
$appData['/nino/html/images']['/small'] = [ 'label' => 'Small', 'width' => 200, 'height' => 150, 'filename' => null ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );

[ , $belowBody ] = callUploadSlotImage( $appData, '/big' );
check( 'a 300x150 upload into an 800x600 slot is saved and says it is below the target, with its own size', ( $belowBody['belowTarget'] ?? null ) === true
	&& ( $belowBody['source'] ?? null ) === [ 'width' => 300, 'height' => 150 ] && is_string( $belowBody['filename'] ?? null ) === true );
[ , $aboveBody ] = callUploadSlotImage( $appData, '/hero' );
check( 'the same upload into the 60x40 slot is not below it', ( $aboveBody['belowTarget'] ?? null ) === false );
[ , $upright ] = callUploadSlotBytes( $appData, '/small', orientedJpeg( 300, 160, 1 ) );
[ , $turned ] = callUploadSlotBytes( $appData, '/small', orientedJpeg( 300, 160, 6 ) );
check( 'it is decided on the size as shown: 300x160 is large enough for 200x150, the same pixels with Orientation 6 are 160x300 and are not', ( $upright['belowTarget'] ?? null ) === false
	&& ( $turned['belowTarget'] ?? null ) === true && ( $turned['source'] ?? null ) === [ 'width' => 160, 'height' => 300 ] );

// A write that does not happen leaves the old record and the old file - the old one's
// bytes, not only a file of that name: a re-upload is stored under the same name and
// has overwritten it by the time the record is written
$smallFile = \Nino\Filesystem::path( $appData, '/images/small.200x150.jpg' );
check( 'the slot\'s file stands before the failing write', $appData['/nino/html/images']['/small']['filename'] === 'small.200x150.jpg' && is_file( $smallFile ) === true );
$smallBytes = (string) file_get_contents( $smallFile );
$smallBefore = $appData['/nino/html/images']['/small']['filename'];
$configLock = $sandbox. '/private/data/.locks/'. sha1( '/config.php' ). '.lock';
@unlink( $configLock );
mkdir( $configLock, 0755, true );
[ $failedStatus ] = callUploadSlotBytes( $appData, '/small', orientedJpeg( 300, 200, 1, 200 ) );
$persistedSmall = ( include \Nino\Filesystem::path( $appData, '/config.php' ) )['/nino/html/images']['/small']['filename'] ?? null;
check( 'an upload whose record cannot be written is a 500 that changes nothing: the filename in memory and in config.php, and the old picture\'s bytes, stay', $failedStatus === 500
	&& $appData['/nino/html/images']['/small']['filename'] === $smallBefore && $persistedSmall === $smallBefore && is_file( $smallFile ) === true && (string) file_get_contents( $smallFile ) === $smallBytes );
rmdir( $configLock );

// A first upload has no old picture to put back: the file it wrote is nobody's and goes
$appData['/nino/html/images']['/fresh'] = [ 'label' => 'Fresh', 'width' => 200, 'height' => 150, 'filename' => null ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
@unlink( $configLock );
mkdir( $configLock, 0755, true );
[ $freshStatus ] = callUploadSlotBytes( $appData, '/fresh', orientedJpeg( 300, 200, 1 ) );
rmdir( $configLock );
check( 'a first upload whose record cannot be written is a 500 and leaves no file behind', $freshStatus === 500 && $appData['/nino/html/images']['/fresh']['filename'] === null
	&& glob( \Nino\Filesystem::path( $appData, '/images' ). '/fresh.*' ) === [] );

// --- apiRemove: the image goes, the slot stays -----------------------------

/**
 *	Call Admin\Images::apiRemove, or any other action of its map, directly
 *
 *	@param		array 		&$appData
 *	@param		string		$method
 *	@param		array			$data
 *	@param		int				$statusBefore			The status the request already carries
 *
 *	@return		array			[ statusCode, body, request ]
 */
function callImagesAdmin( array &$appData, string $method, array $data, int $statusBefore = 200 ): array {
	return ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, $method ], $data, null, $statusBefore );
}

\Nino\Html::init( $appData );

[ $status ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/nope' ] );
check( 'removing the image of an unknown slot is a 404', $status === 404 );

$appData['/nino/html/images']['/empty'] = [ 'label' => 'Empty', 'width' => 60, 'height' => 40, 'filename' => null ];
$slotsBeforeEmpty = $appData['/nino/html/images'];
[ $status, $body ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/empty' ] );
check( 'a slot without an image answers 200 with no filename and changes nothing - the call can be repeated', $status === 200 && array_key_exists( 'filename', $body ) === true && $body['filename'] === null && $appData['/nino/html/images'] === $slotsBeforeEmpty );

\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
check( 'the slot to remove from shows its image', str_contains( \Nino\Html::renderHtml( $appData, '[imagevalues /hero]<img src="[[src]]">[/imagevalues]' ), '<img src=' ) === true && is_file( $slotUploadPath ) === true );
[ $status, $body ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/hero' ] );
$persistedSlots = ( include \Nino\Filesystem::path( $appData, '/config.php' ) )['/nino/html/images'];
check( 'removing answers 200 with no filename; the record is null in memory and in config.php', $status === 200 && array_key_exists( 'filename', $body ) === true && $body['filename'] === null
	&& $appData['/nino/html/images']['/hero']['filename'] === null && array_key_exists( 'filename', $persistedSlots['/hero'] ) === true && $persistedSlots['/hero']['filename'] === null );
check( '...the file is deleted, the slot stays with its size, and [imagevalues] renders nothing', is_file( $slotUploadPath ) === false
	&& ( $appData['/nino/html/images']['/hero']['width'] ?? null ) === 60 && \Nino\Html::renderHtml( $appData, '[imagevalues /hero]<img src="[[src]]">[/imagevalues]' ) === '' );

// A name an editor wrote into config.php by hand - a logo a template includes literally - is cleared from the slot, and its file is not the slot's to delete
\Nino\Filesystem::putFileContent( $appData, '/images/logo.png', 'a logo a template includes literally' );
$appData['/nino/html/images']['/handset'] = [ 'label' => 'Hand set', 'width' => 60, 'height' => 40, 'filename' => 'logo.png' ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
[ $status ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/handset' ] );
check( 'a hand-set name is cleared from the slot, but its file stays', $status === 200 && $appData['/nino/html/images']['/handset']['filename'] === null && \Nino\Filesystem::fileExists( $appData, '/images/logo.png' ) === true );

// Two slots naming one file: the one that is removed from does not take it away from the other
\Nino\Filesystem::putFileContent( $appData, '/images/twin.60x40.jpg', 'shared bytes' );
$appData['/nino/html/images']['/twin'] 		= [ 'label' => 'Twin', 'width' => 60, 'height' => 40, 'filename' => 'twin.60x40.jpg' ];
$appData['/nino/html/images']['/twin2'] 	= [ 'label' => 'Twin 2', 'width' => 60, 'height' => 40, 'filename' => 'twin.60x40.jpg' ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
[ $status ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/twin' ] );
check( 'a file another slot still names stays', $status === 200 && $appData['/nino/html/images']['/twin']['filename'] === null && \Nino\Filesystem::fileExists( $appData, '/images/twin.60x40.jpg' ) === true
	&& $appData['/nino/html/images']['/twin2']['filename'] === 'twin.60x40.jpg' );

// A new picture for a slot, and the deletion of a slot, take the old file away only where no other slot reads it
\Nino\Filesystem::putFileContent( $appData, '/images/kept.60x40.jpg', 'bytes two slots name' );
\Nino\Filesystem::putFileContent( $appData, '/images/lone.60x40.jpg', 'bytes one slot names' );
$appData['/nino/html/images']['/swap'] 		= [ 'label' => 'Swap', 'width' => 60, 'height' => 40, 'filename' => 'kept.60x40.jpg' ];
$appData['/nino/html/images']['/swap2'] 	= [ 'label' => 'Swap 2', 'width' => 60, 'height' => 40, 'filename' => 'kept.60x40.jpg' ];
$appData['/nino/html/images']['/swap3'] 	= [ 'label' => 'Swap 3', 'width' => 60, 'height' => 40, 'filename' => 'lone.60x40.jpg' ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
[ $status ] = callUploadSlotImage( $appData, '/swap' );
check( 'a new picture for a slot leaves the file another slot still names', $status === 200 && $appData['/nino/html/images']['/swap']['filename'] !== 'kept.60x40.jpg'
	&& \Nino\Filesystem::fileExists( $appData, '/images/kept.60x40.jpg' ) === true );
[ $status ] = callUploadSlotImage( $appData, '/swap3' );
check( '...and takes away the file nobody names any more', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/lone.60x40.jpg' ) === false );

$appData['/nino/html/images']['/swap4'] = [ 'label' => 'Swap 4', 'width' => 60, 'height' => 40, 'filename' => 'kept.60x40.jpg' ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Images\Slots::class, 'apiDelete' ], [ 'uri' => '/swap4' ] );
check( 'deleting a slot leaves the file another slot still names', $status === 200 && isset( $appData['/nino/html/images']['/swap4'] ) === false
	&& \Nino\Filesystem::fileExists( $appData, '/images/kept.60x40.jpg' ) === true );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Images\Slots::class, 'apiDelete' ], [ 'uri' => '/swap2' ] );
check( '...and takes away the file of the last slot that names it', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/kept.60x40.jpg' ) === false );

// A write that cannot happen: the file and the filename are what they were
\Nino\Filesystem::putFileContent( $appData, '/images/failing.60x40.jpg', 'bytes' );
$appData['/nino/html/images']['/failing'] = [ 'label' => 'Failing', 'width' => 60, 'height' => 40, 'filename' => 'failing.60x40.jpg' ];
\Nino\AppData::writeContentData( $appData, [ '/nino/html/images' ] );
@unlink( $configLock );
mkdir( $configLock, 0755, true );
[ $status ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/failing' ] );
check( 'a record that cannot be written is a 500, and both the file and the filename stay', $status === 500 && $appData['/nino/html/images']['/failing']['filename'] === 'failing.60x40.jpg'
	&& \Nino\Filesystem::fileExists( $appData, '/images/failing.60x40.jpg' ) === true );
rmdir( $configLock );

// A request that already failed its csrf check changes nothing
[ $status ] = callImagesAdmin( $appData, 'apiRemove', [ 'uri' => '/failing' ], 403 );
check( 'a request whose status is already 403 (csrf) removes nothing', $status === 403 && $appData['/nino/html/images']['/failing']['filename'] === 'failing.60x40.jpg' && \Nino\Filesystem::fileExists( $appData, '/images/failing.60x40.jpg' ) === true );
unset( $appData['./nino/html/cache'] );

// --- apiAlt: the alt text per language ---------------------------------------

[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/nope', 'alt' => [ 'de_DE' => 'x' ] ] );
check( 'saving alt texts for an unknown slot is a 404', $status === 404 );
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => 'x' ] );
check( 'alt that is no list of texts by language is a 400', $status === 400 );
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'xx_XX' => 'x' ] ] );
check( 'a language the site does not have is a 400', $status === 400 );
[ $status, $body ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => [ 'x' ] ] ] );
check( 'a value that is no string is a 400, with the code of an alt text that is plain text', $status === 400 && ( $body['code'] ?? null ) === 'images_alt_plain' );
[ $status, $body ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => str_repeat( 'ä', 251 ) ] ] );
check( '251 characters are a 400, with the code and the limit that belongs in its sentence', $status === 400 && ( $body['code'] ?? null ) === 'images_alt_long' && ( $body['params'] ?? null ) === [ 250 ] );
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => str_repeat( 'ä', 250 ). "\n" ] ] );
check( '...and 250 characters, the trailing line break cleaned away first, are not', $status === 200 );
check( 'nothing of the refused calls was stored', array_keys( \Nino\Images::getSlot( $appData, '/small' )['alt'] ?? [] ) === [ 'de_DE' ] );

// The record saves what it changed in ONE call: the languages are taken all or none, and what is the same as it was writes the same bytes
$configBefore = (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) );
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => 'Gut', 'en_US' => str_repeat( 'x', 251 ) ] ] );
check( 'two languages in one call of which one is refused: the answer is 400 and the good one is not written either', $status === 400 && (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) ) === $configBefore );
$storedAlt = \Nino\Images::getSlot( $appData, '/small' )['alt'];
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => $storedAlt ] );
check( 'a call with the texts the slot has leaves config.php byte for byte as it was', $status === 200 && (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) ) === $configBefore );

[ $status, $body ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => ' Ein Haus ', 'en_US' => 'A house' ] ] );
$persistedAlt = ( include \Nino\Filesystem::path( $appData, '/config.php' ) )['/nino/html/images']['/small']['alt'] ?? null;
check( 'a valid call answers 200 with the stored map, trimmed, and persists it to config.php', $status === 200 && $body['alt'] === [ 'de_DE' => 'Ein Haus', 'en_US' => 'A house' ] && $persistedAlt === $body['alt'] );
[ $status, $body ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'en_US' => '' ] ] );
check( 'an empty text removes that language, and another one is left as it was', $status === 200 && $body['alt'] === [ 'de_DE' => 'Ein Haus' ] );
[ $status ] = callImagesAdmin( $appData, 'apiAlt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => 'x' ] ], 403 );
check( 'a request whose status is already 403 (csrf) saves nothing', $status === 403 && $appData['/nino/html/images']['/small']['alt'] === [ 'de_DE' => 'Ein Haus' ] );

[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiList' ] );
$smallRow = array_values( array_filter( $listBody['slots'], static fn( array $s ): bool => $s['uri'] === '/small' ) )[0];
check( 'apiList carries every slot\'s alt texts and the languages an alt text can be written in', $smallRow['alt'] === [ 'de_DE' => 'Ein Haus' ] && $listBody['locales'] === [ 'de_DE', 'en_US' ] );
check( '...and where each slot is used: every slot carries usage, a slot no template mentions an empty one', count( array_filter( $listBody['slots'], static fn( array $s ): bool => isset( $s['usage']['pages'], $s['usage']['templates'] ) ) ) === count( $listBody['slots'] )
	&& $smallRow['usage'] === [ 'templates' => [], 'pages' => [] ] );

echo "\n";


// --- Users::apiList / apiSave / apiLogoutAll --------------------------------

echo "Users::apiList / apiSave / apiLogoutAll\n";

/**
 *	Call a Users::api* method as whichever user is currently logged in
 *
 *	@param		array 		&$appData
 *	@param		string		$method				apiList | apiSave | apiLogoutAll
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body, request ]
 */
function callUsers( array &$appData, string $method, array $data = [] ): array {
	return ninoCall( $appData, [ \Nino\Modules\Users\Admin::class, $method ], $data );
}

// '/*' rather than just users/manage - later sections reuse this session for
// unrelated module actions (Elements/Text/Logs via handlePost), same as any
// real "full admin" account would have
\Nino\Auth::insertUser( $appData, 'manager@example.com', 'manager password', [ '/*' ] );
ninoUser( $appData, 'plain@example.com', [], 'plain password' );
[ , $body ] = callUsers( $appData, 'apiList' );
check( 'a plain user only sees themselves in the list', count( $body['users'] ) === 1 && $body['users'][0]['mail'] === 'plain@example.com' );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain2@example.com', 'currentPassword' => 'wrong password' ] );
check( 'a plain user editing themselves needs the right current password', $status === 401 );

// The guesses at the current password are counted against the account, the counter of the sign-in - one of them was made above
$triesOf = static function( string $mail ) use ( &$appData ): mixed {
	clearstatcache();
	unset( $appData['./nino/filesystem/cache']['/data/auth-tries.php'] );
	return \Nino\Filesystem::getFileContent( $appData, '/data/auth-tries.php', [] )[$mail] ?? null;
};
$max = (int) $appData['/nino/auth/maxtries'];
$one = static fn( mixed $entry ): int => is_array( $entry ) === true ? (int) ( $entry['tries'] ?? 0 ) : (int) $entry;
check( 'a wrong current password is a failed attempt of the confirmation: a bucket of its own beside those of the sign-in holds it', $one( $triesOf( 'confirm:plain@example.com' ) ) === 1 && $triesOf( 'plain@example.com' ) === null );

for( $guess = 2; $guess < $max; $guess++ )
	callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'currentPassword' => 'wrong '. $guess ] );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'currentPassword' => 'plain password' ] );
check( 'the right current password before the limit is let through and clears the counter', $status === 200 && $triesOf( 'confirm:plain@example.com' ) === null );

$answers = [];
for( $guess = 0; $guess < $max; $guess++ )
	[ $answers[] ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'currentPassword' => 'wrong '. $guess ] );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain-locked@example.com', 'currentPassword' => 'plain password' ] );
check( 'maxtries wrong guesses lock the changing of the own account: every one of them is the one same refusal - 401, wrong password - and then the right password is refused with that answer too, and changes nothing',
	count( array_unique( $answers ) ) === 1 && $answers[0] === 401 && $status === 401 && ( $body['code'] ?? '' ) === 'wrong_password' && \Nino\Auth::getUser( $appData, 'plain-locked@example.com' ) === false && \Nino\Auth::getUser( $appData, 'plain@example.com' ) !== false );
check( '...the sign-in of the account is not locked by it, and the session that is there stays', $triesOf( 'plain@example.com' ) === null && \Nino\Auth::getCurrentUser( $appData ) !== false && \Nino\Auth::getCurrentUser( $appData )['mail'] === 'plain@example.com' );
check( '...another account is not touched by it', $triesOf( 'confirm:manager@example.com' ) === null && $triesOf( 'manager@example.com' ) === null && $triesOf( 'admin@example.com' ) === null );

// The lock runs out - seeded as the end of the cooldown has left the counter - and the right password is let through
\Nino\Filesystem::mutate( $appData, '/data/auth-tries.php', static function( array $state ): array {
	$state['confirm:plain@example.com'] = 0 - ( time() - 10 );
	return $state;
} );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'currentPassword' => 'plain password' ] );
check( 'a lock that has run out lets the right current password through again', $status === 200 && $triesOf( 'confirm:plain@example.com' ) === null );

// Failed sign-ins of strangers lock the sign-in of the account and not the changing of its own account: the owner, signed in, goes on
$signedIn = \Nino\Auth::getCurrentUser( $appData );
for( $guess = 0; $guess < $max; $guess++ )
	\Nino\Auth::loginUser( $appData, 'plain@example.com', 'a stranger\'s guess '. $guess );
$outside = $triesOf( 'plain@example.com' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'currentPassword' => 'plain password' ] );
check( 'maxtries failed sign-ins from outside lock the sign-in and not the changing of the own account: the right current password goes through', $outside < 0 && $status === 200 && $triesOf( 'plain@example.com' ) === $outside );
\Nino\Filesystem::mutate( $appData, '/data/auth-tries.php', static function( array $state ): array {
	unset( $state['plain@example.com'], $state['ip:127.0.0.1'] );
	return $state;
} );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain@example.com', 'pw' => 'short', 'currentPassword' => 'plain password' ] );
check( 'a new password shorter than eight characters is rejected', $status === 400 );

[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain@example.com', 'mail' => 'plain2@example.com', 'currentPassword' => 'plain password' ] );
check( 'a plain user can rename themselves with the right current password', $status === 200 && $body['mail'] === 'plain2@example.com' );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'manager@example.com', 'mail' => 'manager2@example.com', 'currentPassword' => '' ] );
check( 'a plain user cannot edit another user at all', $status === 403 );

[ $status ] = callUsers( $appData, 'apiLogoutAll', [ 'username' => 'manager@example.com' ] );
check( 'a plain user cannot log out another user', $status === 403 );

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );
[ , $body ] = callUsers( $appData, 'apiList' );
// admin@example.com (from the earlier sections) + manager@example.com + plain2@example.com
check( 'a manager sees every user in the list', count( $body['users'] ) === 3 );
check( 'the signed-in account is marked on its own row, and only there', count( array_filter( $body['users'], fn( array $user ): bool => $user['isSelf'] === true && $user['mail'] === 'manager@example.com' ) ) === 1
	&& count( array_filter( $body['users'], fn( array $user ): bool => $user['isSelf'] === true ) ) === 1
	&& array_key_exists( 'self', $body ) === false );

$beforeTries = [ $triesOf( 'confirm:manager@example.com' ), $triesOf( 'confirm:plain2@example.com' ) ];
callUsers( $appData, 'apiSave', [ 'username' => 'plain2@example.com', 'mail' => 'plain2@example.com', 'currentPassword' => 'a password nobody has' ] );
check( 'changing another account asks for no current password and counts nothing: neither the manager nor the account has a counter for it', $beforeTries === [ null, null ] && $triesOf( 'confirm:manager@example.com' ) === null && $triesOf( 'confirm:plain2@example.com' ) === null );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain2@example.com', 'mail' => 'plain3@example.com' ] );
check( 'a manager can rename another user without knowing their password', $status === 200 && $body['mail'] === 'plain3@example.com' );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'plain3@example.com', 'mail' => 'manager@example.com' ] );
check( 'renaming to a mail already in use is rejected', $status === 400 );

// Whoever sets a password signs in with it - so a manager may set one only
// on an account no wider than their own, the same bound as handing out a
// role (see Roles::notHeld()). Every other change of such an account is
// refused the same way (see Users\Admin::beyond())
\Nino\Auth::insertUser( $appData, 'wide@example.com', 'wide password', [ '/*' ] );
\Nino\Auth::insertUser( $appData, 'narrow@example.com', 'narrow password', [ \Nino\Modules\Text\Admin::MANAGE_PERM ] );
ninoUser( $appData, 'usersonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM, \Nino\Modules\Text\Admin::MANAGE_PERM ], 'users only password' );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'wide@example.com', 'mail' => 'wide@example.com', 'pw' => 'a password of my choosing' ] );
check( 'a manager cannot set the password of an account holding a permission their own does not', $status === 403 );
check( '...and that account\'s stored password is untouched', password_verify( 'wide password', \Nino\Auth::getUser( $appData, 'wide@example.com' )['pw'] ) === true );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'wide@example.com', 'mail' => 'wide2@example.com' ] );
check( 'nor rename it', $status === 403 && \Nino\Auth::getUser( $appData, 'wide@example.com' ) !== false && \Nino\Auth::getUser( $appData, 'wide2@example.com' ) === false );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'narrow@example.com', 'mail' => 'narrow@example.com', 'pw' => 'a password of my choosing' ] );
check( 'a manager can set the password of an account no wider than their own', $status === 200 && password_verify( 'a password of my choosing', \Nino\Auth::getUser( $appData, 'narrow@example.com' )['pw'] ) === true );

ninoDeleteUser( $appData, 'wide@example.com' );
ninoDeleteUser( $appData, 'narrow@example.com' );
ninoDeleteUser( $appData, 'usersonly@example.com' );

// An account written by hand has a hash, a status and permissions and no
// 'role' key (see auth-smoke.php). Changing its own password must answer
// ok: reading the missing key would raise a warning the framework makes fatal
// on a real request - after the password was already stored. The harness
// records warnings, so the ones of this call are read
$appData['/nino/auth/user']['hand@example.com'] = [ 'pw' => password_hash( 'hand password', PASSWORD_DEFAULT ), 'status' => \Nino\Auth::STATUS_ACTIVE, 'perms' => [ '/*' ] ];
\Nino\Auth::loginUser( $appData, 'hand@example.com', 'hand password' );
ninoWarnings();
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'hand@example.com', 'mail' => 'hand@example.com', 'pw' => 'a password of my choosing', 'currentPassword' => 'hand password' ] );
$handWarnings = ninoWarnings();
check( 'a hand-written account without a role key changes its own password without a warning', $status === 200 && $body['mail'] === 'hand@example.com' && $body['role'] === '' && $handWarnings === [] );
check( '...and the new password is the stored one', password_verify( 'a password of my choosing', \Nino\Auth::getUser( $appData, 'hand@example.com' )['pw'] ) === true );
ninoDeleteUser( $appData, 'hand@example.com' );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

$appData['/nino/auth/user']['plain3@example.com']['sessions'] = [ '127.0.0.1' => time(), '10.0.0.1' => time() ];
[ $status, $body ] = callUsers( $appData, 'apiLogoutAll', [ 'username' => 'plain3@example.com' ] );
check( 'a manager can log out another user everywhere', $status === 200 && $body['ok'] === true && $body['loggedOutSelf'] === false );
check( 'that user\'s sessions are actually cleared', \Nino\Auth::getUser( $appData, 'plain3@example.com' )['sessions'] === [] );

// --- Users: status, lock and last login in the list; deactivating; one save ---

[ , $body ] = callUsers( $appData, 'apiList' );
$managerRow = $body['users'][ array_search( 'manager@example.com', array_column( $body['users'], 'mail' ), true ) ];
$plainRow 	= $body['users'][ array_search( 'plain3@example.com', array_column( $body['users'], 'mail' ), true ) ];
check( 'apiList says per account whether it is active, locked and when it logged in', $managerRow['status'] === 'active' && $managerRow['locked'] === ''
	&& preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $managerRow['lastLogin'] ) === 1 );
check( '...an account that never logged in has no login, and an account that was not locked no lock', $plainRow['locked'] === '' && is_string( $plainRow['lastLogin'] ) === true );

\Nino\Filesystem::mutate( $appData, '/data/auth-tries.php', static fn( mixed $state ): array => ( is_array( $state ) ? $state : [] ) + [ 'plain3@example.com' => 0 - time() - 3600 ] );
[ , $body ] = callUsers( $appData, 'apiList' );
$plainRow = $body['users'][ array_search( 'plain3@example.com', array_column( $body['users'], 'mail' ), true ) ];
check( '...an account locked out shows until when', preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $plainRow['locked'] ) === 1 && $plainRow['locked'] > date( 'Y-m-d H:i' ) );
\Nino\Auth::unlock( $appData, 'plain3@example.com' );

// Deactivating: a manager's, never one's own, never the last active full access
ninoUser( $appData, 'toggle@example.com', [], 'toggle password' );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'manager@example.com', 'active' => false ] );
check( 'apiStatus refuses your own account', $status === 400 && \Nino\Auth::getUser( $appData, 'manager@example.com' )['status'] === \Nino\Auth::STATUS_ACTIVE );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'nobody-here@example.com', 'active' => false ] );
check( '...404s for an unknown account', $status === 404 );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'toggle@example.com' ] );
check( '...and wants to be told which way', $status === 400 );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'toggle@example.com', 'active' => 'no' ] );
check( '...a word is not a bool', $status === 400 && \Nino\Auth::getUser( $appData, 'toggle@example.com' )['status'] === \Nino\Auth::STATUS_ACTIVE );

[ $status, $body ] = callUsers( $appData, 'apiStatus', [ 'username' => 'toggle@example.com', 'active' => false ] );
check( 'a manager deactivates another account', $status === 200 && $body['status'] === 'disabled' && \Nino\Auth::getUser( $appData, 'toggle@example.com' )['status'] === \Nino\Auth::STATUS_DISABLED );
check( '...which ends its sessions and refuses its login', \Nino\Auth::getUser( $appData, 'toggle@example.com' )['sessions'] === [] && \Nino\Auth::loginUser( $appData, 'toggle@example.com', 'toggle password' ) === false );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );
[ , $body ] = callUsers( $appData, 'apiList' );
check( '...and the list says so', $body['users'][ array_search( 'toggle@example.com', array_column( $body['users'], 'mail' ), true ) ]['status'] === 'disabled' );
[ $status, $body ] = callUsers( $appData, 'apiStatus', [ 'username' => 'toggle@example.com', 'active' => true ] );
check( 'and activates it again', $status === 200 && $body['status'] === 'active' && is_array( \Nino\Auth::loginUser( $appData, 'toggle@example.com', 'toggle password' ) ) === true );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

// The last active account with full access. Every other account is switched
// off, in memory and in config.php, for the length of the check - the manager
// doing it among them: a manager holds what the account it changes holds, so it
// is an account with full access itself, and one that config.php holds as off
// is no caller (the session of the request, kept in memory, is not what decides)
\Nino\Auth::insertUser( $appData, 'lastadmin@example.com', 'last admin password', [ '/*' ] );
$statuses = [];
foreach( $appData['/nino/auth/user'] as $mail => $record )
	if( $mail !== 'lastadmin@example.com' ) {
		$statuses[$mail] = $record['status'] ?? null;
		$appData['/nino/auth/user'][$mail]['status'] = \Nino\Auth::STATUS_DISABLED;
	}
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/user' ] );
[ $status, $body ] = callUsers( $appData, 'apiStatus', [ 'username' => 'lastadmin@example.com', 'active' => false ] );
check( 'a manager that config.php holds as off cannot deactivate the last active account with full access: 401 "session", and the account stays active', $status === 401 && ( $body['code'] ?? '' ) === 'session'
	&& \Nino\Auth::getUser( $appData, 'lastadmin@example.com' )['status'] === \Nino\Auth::STATUS_ACTIVE );
check( '...fullAccessExists() counts active accounts only', \Nino\Modules\Users\Roles::fullAccessExists( $appData ) === true && \Nino\Modules\Users\Roles::fullAccessExists( $appData, 'lastadmin@example.com' ) === false );
[ $status, $body ] = callUsers( $appData, 'apiDelete', [ 'username' => 'lastadmin@example.com' ] );
check( '...nor deleted', $status === 401 && ( $body['code'] ?? '' ) === 'session' && \Nino\Auth::getUser( $appData, 'lastadmin@example.com' ) !== false );
foreach( $statuses as $mail => $was )
	$appData['/nino/auth/user'][$mail]['status'] = $was;
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/user' ] );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'lastadmin@example.com', 'active' => false ] );
check( 'with another active full access in place it can be', $status === 200 );
ninoDeleteUser( $appData, 'lastadmin@example.com' );

check( 'log() names the direction of the switch', \Nino\Modules\Users\Admin::log( 'users/status', [ 'username' => 'x@example.com', 'active' => false ] ) === 'Deactivate User x@example.com'
	&& \Nino\Modules\Users\Admin::log( 'users/status', [ 'username' => 'x@example.com', 'active' => true ] ) === 'Activate User x@example.com' );

// One save: address, password and role. Nothing is written unless all of it is allowed
\Nino\Auth::insertUser( $appData, 'onesave@example.com', 'one save password', [] );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave@example.com', 'mail' => 'onesave2@example.com', 'pw' => 'a changed password', 'role' => 'editor' ] );
check( 'a manager changes address, password and role in one save, and the answer names the stamp of the account as it was written', $status === 200 && array_diff_key( $body, [ 'stamp' => 1 ] ) === [ 'mail' => 'onesave2@example.com', 'role' => 'editor' ] && is_string( $body['stamp'] ?? null ) === true && $body['stamp'] === \Nino\Modules\Users\Admin::stamp( $appData, 'onesave2@example.com' ) );
$saved = \Nino\Auth::getUser( $appData, 'onesave2@example.com' );
check( '...and all three are stored', $saved !== false && $saved['role'] === 'editor' && password_verify( 'a changed password', $saved['pw'] ) === true && \Nino\Auth::getUser( $appData, 'onesave@example.com' ) === false );
check( 'log() puts the role into the line', \Nino\Modules\Users\Admin::log( 'users/save', [ 'username' => 'a@example.com', 'mail' => 'b@example.com', 'role' => 'editor' ] ) === 'Edit User a@example.com -> b@example.com Role editor' );

[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave2@example.com', 'mail' => 'onesave3@example.com', 'role' => 'editor' ] );
check( 'a role posted unchanged is not a role change', $status === 200 && \Nino\Auth::getUser( $appData, 'onesave3@example.com' )['role'] === 'editor' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave3@example.com', 'mail' => 'onesave3@example.com', 'role' => 'no-such-role' ] );
check( 'an unknown role is refused', $status === 400 && \Nino\Auth::getUser( $appData, 'onesave3@example.com' )['role'] === 'editor' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave3@example.com', 'mail' => 'onesave4@example.com', 'role' => [ 'editor' ] ] );
check( '...and so is a role that is not a string, with nothing written', $status === 400 && \Nino\Auth::getUser( $appData, 'onesave3@example.com' ) !== false );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'manager@example.com', 'mail' => 'manager@example.com', 'currentPassword' => 'manager password', 'role' => 'editor' ] );
check( 'changing your own role is refused', $status === 400 && ( \Nino\Auth::getUser( $appData, 'manager@example.com' )['role'] ?? '' ) === '' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave3@example.com', 'mail' => 'manager@example.com', 'role' => 'developer' ] );
check( 'a refused address writes no role either: the checks come before the write', $status === 400 && \Nino\Auth::getUser( $appData, 'onesave3@example.com' )['role'] === 'editor' );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave3@example.com', 'mail' => 'onesave3@example.com', 'role' => '' ] );
check( 'a role can be taken away in the same call', $status === 200 && $body['role'] === '' && \Nino\Auth::getUser( $appData, 'onesave3@example.com' )['role'] === '' );

// A manager who is no developer: neither the address of a wider account nor
// its role is theirs to change
\Nino\Auth::insertUser( $appData, 'devacct@example.com', 'dev account password', [], 'developer' );
ninoUser( $appData, 'usersonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM, \Nino\Modules\Text\Admin::MANAGE_PERM ], 'users only password' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'devacct@example.com', 'mail' => 'devacct2@example.com', 'role' => 'developer' ] );
check( 'a manager without full access does not rename a Developer account, with the role as it is or not', $status === 403 && \Nino\Auth::getUser( $appData, 'devacct@example.com' ) !== false && \Nino\Auth::getUser( $appData, 'devacct2@example.com' ) === false );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'onesave3@example.com', 'mail' => 'onesave5@example.com', 'role' => 'developer' ] );
check( '...but may not hand out a role wider than their own - and nothing of that save is written', $status === 403
	&& \Nino\Auth::getUser( $appData, 'onesave3@example.com' ) !== false && \Nino\Auth::getUser( $appData, 'onesave5@example.com' ) === false && \Nino\Auth::getUser( $appData, 'onesave3@example.com' )['role'] === '' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'usersonly@example.com', 'mail' => 'usersonly@example.com', 'currentPassword' => 'users only password', 'role' => 'developer' ] );
check( 'nor their own role', $status === 400 );

ninoDeleteUser( $appData, 'devacct@example.com' );
ninoDeleteUser( $appData, 'usersonly@example.com' );
ninoDeleteUser( $appData, 'onesave3@example.com' );
ninoDeleteUser( $appData, 'toggle@example.com' );

// A plain user: no manager, so no role of their own either, and no status
ninoUser( $appData, 'selfsave@example.com', [], 'self save password' );
[ $status ] = callUsers( $appData, 'apiSave', [ 'username' => 'selfsave@example.com', 'mail' => 'selfsave@example.com', 'currentPassword' => 'self save password', 'role' => 'developer' ] );
check( 'an account that is no manager cannot post itself a role', $status === 403 && ( \Nino\Auth::getUser( $appData, 'selfsave@example.com' )['role'] ?? '' ) === '' );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'plain3@example.com', 'active' => false ] );
check( '...nor deactivate an account', $status === 403 );
\Nino\Auth::logoutUser( $appData );
[ $status ] = callUsers( $appData, 'apiStatus', [ 'username' => 'plain3@example.com', 'active' => false ] );
check( 'and apiStatus wants a session at all', $status === 401 );
ninoDeleteUser( $appData, 'selfsave@example.com' );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

// --- Users::apiSetRole / Roles ---

/**
 *	Call a Roles::api* method as whichever user is currently logged in
 *
 *	@param		array 		&$appData
 *	@param		string		$method				apiList | apiSave | apiDelete
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body, request ]
 */
function callRoles( array &$appData, string $method, array $data = [] ): array {
	return ninoCall( $appData, [ \Nino\Modules\Users\Roles::class, $method ], $data );
}

// Its own dedicated account - plain3@example.com's empty perms are relied on
// by the "Admin::guardPerm" section below, so this must not touch it
ninoUser( $appData, 'permtest@example.com', [], 'perm test password' );
[ $status ] = callUsers( $appData, 'apiSetRole', [ 'username' => 'permtest@example.com', 'role' => 'developer' ] );
check( 'a non-manager cannot set anyone\'s role, not even their own', $status === 403 );
check( 'a non-manager cannot read or write the roles either', callRoles( $appData, 'apiList' )[0] === 403 && callRoles( $appData, 'apiSave', [ 'id' => 'x', 'label' => 'X', 'perms' => [] ] )[0] === 403 );

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

[ $status ] = callUsers( $appData, 'apiSetRole', [ 'username' => 'manager@example.com', 'role' => 'editor' ] );
check( 'apiSetRole refuses your own account - log out and ask another manager', $status === 400 );

[ $status, $body ] = callRoles( $appData, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ \Nino\Modules\Text\Admin::MANAGE_PERM ], 'create' => true ] );
check( 'apiSave creates the role once every permission is one', $status === 200 && $body['perms'] === [ \Nino\Modules\Text\Admin::MANAGE_PERM ] && $appData['/nino/auth/roles']['reviewer']['label'] === 'Reviewer' );

[ $status ] = callUsers( $appData, 'apiSetRole', [ 'username' => 'permtest@example.com', 'role' => 'reviewer' ] );
check( 'the new role can be handed out at once', $status === 200 && \Nino\Auth::checkPermission( $appData, \Nino\Modules\Text\Admin::MANAGE_PERM, 'permtest@example.com' ) === true && \Nino\Auth::checkPermission( $appData, \Nino\Modules\Elements\Admin::MANAGE_PERM, 'permtest@example.com' ) === false );

[ $status ] = callUsers( $appData, 'apiSetRole', [ 'username' => 'permtest@example.com', 'role' => '' ] );
check( 'an account may hold no role at all', $status === 200 && \Nino\Auth::checkPermission( $appData, \Nino\Modules\Text\Admin::MANAGE_PERM, 'permtest@example.com' ) === false );

// Back to the two roles every section after this one starts from
callRoles( $appData, 'apiDelete', [ 'id' => 'reviewer' ] );

echo "\n";


[ $status, $body ] = callUsers( $appData, 'apiLogoutAll', [ 'username' => 'manager@example.com' ] );
check( 'logging out yourself everywhere reports loggedOutSelf', $status === 200 && $body['loggedOutSelf'] === true );
check( 'logging out yourself everywhere actually ends the current session', \Nino\Auth::getCurrentUser( $appData ) === false );

echo "\n";


// --- Admin::guardPerm - per-module permissions ------------------------------

echo "Admin::guardPerm - per-module permissions (Elements/Text/Images/Submissions/Features/Logs)\n";

// plain3@example.com (renamed from plain2/plain earlier) has no perms at all
\Nino\Auth::loginUser( $appData, 'plain3@example.com', 'plain password' );

[ $status ] = callAdminPost( $appData, 'elements/types' );
check( 'a user with no perms is rejected from elements/types', $status === 403 );

[ $status ] = callAdminPost( $appData, 'text/keys' );
check( 'a user with no perms is rejected from text/keys', $status === 403 );

[ $status, $body ] = callAdminPost( $appData, 'text/fills' );
check( '...and from text/fills, which lists the texts a field may take, and from keys/fills', $status === 403 && isset( $body['fills'] ) === false && callAdminPost( $appData, 'keys/fills' )[0] === 403 );

[ $status ] = callAdminPost( $appData, 'images/list' );
check( 'a user with no perms is rejected from images/list', $status === 403 );

[ $status ] = callAdminPost( $appData, 'elements/removeimage', [ 'type' => 'imageremove', 'uri' => 'item1', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'elements/removeimage is the Elements panel\'s: no perms, no removal', $status === 403 );

[ $status ] = callAdminPost( $appData, 'images/remove', [ 'uri' => '/failing' ] );
check( '...and from images/remove, which would delete a file', $status === 403 && \Nino\Filesystem::fileExists( $appData, '/images/failing.60x40.jpg' ) === true );

[ $status ] = callAdminPost( $appData, 'images/alt', [ 'uri' => '/small', 'alt' => [ 'de_DE' => 'x' ] ] );
check( '...and from images/alt', $status === 403 && $appData['/nino/html/images']['/small']['alt'] === [ 'de_DE' => 'Ein Haus' ] );

[ $status ] = callAdminPost( $appData, 'submissions/list' );
check( 'a user with no perms is rejected from submissions/list', $status === 403 );

[ $status ] = callAdminPost( $appData, 'features/list' );
check( 'a user with no perms is rejected from features/list', $status === 403 );

[ $status ] = callAdminPost( $appData, 'logs/list' );
check( 'a user with no perms is rejected from logs/list', $status === 403 );

// A narrowly-scoped account: only Elements::MANAGE_PERM, nothing else
ninoUser( $appData, 'contenteditor@example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM ], 'editor password' );

[ $status ] = callAdminPost( $appData, 'elements/types' );
check( 'a user with only Elements::MANAGE_PERM can reach elements/types', $status === 200 );

[ $status ] = callAdminPost( $appData, 'text/keys' );
check( 'that same user still can\'t reach text/keys - perms don\'t leak across modules', $status === 403 );
check( '...nor text/fills, nor keys/fills', callAdminPost( $appData, 'text/fills' )[0] === 403 && callAdminPost( $appData, 'keys/fills' )[0] === 403 );

// The dashboard summary panel itself stays reachable to any logged-in admin
// regardless of perms, but each module-specific field within it is only
// included for an admin who actually holds that module's own permission
// (see Admin\Dashboard::apiSummary) - contenteditor@example.com holds only
// Elements::MANAGE_PERM here
[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
check( 'dashboard/summary needs no specific perm, just to be logged in', $status === 200 );
check( 'the element counts are in the body of an account that holds Elements::MANAGE_PERM', array_key_exists( 'elements', $body ) === true && count( $body['elements'] ) > 0 );
$withElements = $body['elements'];
// A panel's tile is contributed by the panel itself (summary() in the
// panel contract) and only for an admin holding that panel's perm - so the
// tile list is where a withheld number shows as absent
$tilePanels = array_column( $body['tiles'] ?? [], 'panel' );
check( 'the submissions tile is withheld without Submissions::VIEW_PERM', in_array( 'submissions', $tilePanels, true ) === false );
check( 'the features tile is withheld without Features::MANAGE_PERM', in_array( 'features', $tilePanels, true ) === false );
check( 'recentActivity is withheld without Logs::VIEW_PERM - the exact leak the field-level gate closes', array_key_exists( 'recentActivity', $body ) === false );

// The element counts name and number every type: an account with a right that has nothing to do with elements is sent none of them
// (elements/list and types/list refuse it as well), and the script of the Dashboard draws what it is sent
ninoUser( $appData, 'logreader@example.com', [ \Nino\Modules\Logs\Admin::VIEW_PERM ], 'logreader password' );
[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
check( 'an account with the right to read the log and none of elements is sent no element counts', $status === 200 && array_key_exists( 'elements', $body ) === false && array_key_exists( 'recentActivity', $body ) === true );
check( '...nor an account with no right at all, and the elements it may not list stay refused', ( function() use ( &$appData ): bool {
	ninoUser( $appData, 'norights@example.com', [], 'norights password' );
	[ $none, $summary ] = callAdminPost( $appData, 'dashboard/summary' );
	return $none === 200 && array_key_exists( 'elements', $summary ) === false && callAdminPost( $appData, 'elements/types' )[0] === 403;
} )() === true );
\Nino\Auth::loginUser( $appData, 'contenteditor@example.com', 'editor password' );
check( '...and the counts the account of Elements is sent are those of every type it can list', array_column( callAdminPost( $appData, 'dashboard/summary' )[1]['elements'] ?? [], 'count', 'type' ) === array_column( $withElements, 'count', 'type' ) );

$getRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $appData, $getRequest );
$visiblePanels = array_keys( \Nino\Admin\Admin::visiblePanels( $appData ) );
check( 'GET navigation exposes dashboard, the permitted Elements panel and the user\'s own profile', $visiblePanels === [ 'dashboard', 'elements', 'users' ] );
check( 'GET navigation does not advertise endpoints this account cannot use', in_array( 'text', $visiblePanels, true ) === false && in_array( 'logs', $visiblePanels, true ) === false && in_array( 'config', $visiblePanels, true ) === false );
check( 'the rendered nav carries only those links, under the two group headings they span - content, and the own profile under system', substr_count( \Nino\Html::renderTextfill( $appData, '/_admin/nav' ), 'data-panel=' ) === 3 && substr_count( \Nino\Html::renderTextfill( $appData, '/_admin/nav' ), 'nino-admin-nav-group' ) === 2 );
check( 'the Elements pane opens without its Element Types tab for this account', \Nino\Admin\Admin::visiblePanels( $appData )['elements']['tabs'] === [] && str_contains( \Nino\Html::renderTextfill( $appData, '/_admin/panes' ), 'admin-panel-tabs' ) === false );

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

$getRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $appData, $getRequest );
$visiblePanels = array_keys( \Nino\Admin\Admin::visiblePanels( $appData ) );
check( 'a full-access account gets every panel in its navigation, content first, then structure, then system', $visiblePanels === [ 'dashboard', 'elements', 'text', 'images', 'submissions', 'logs', 'routes', 'users', 'language', 'backups', 'features', 'config' ] );
check( '...with every tab on its pane', array_keys( \Nino\Admin\Admin::visiblePanels( $appData )['users']['tabs'] ) === [ 'roles', 'lockout', 'recoverypw' ] && substr_count( \Nino\Html::renderTextfill( $appData, '/_admin/panes' ), 'admin-panel-tabs' ) === 5 );
/*	Every tab the shell renders is announced as a tab of a tablist, so every
	one of them has to name the pane it opens and every pane has to be the
	tabpanel that names it back. Counted rather than spot-checked: a strip
	where one button carries the pair and the next does not is exactly the
	shape a fragment edited by hand takes	*/
$renderedPanes = \Nino\Html::renderTextfill( $appData, '/_admin/panes' );
check( 'every rendered tab names the pane it opens, and every pane is the tabpanel that names it back',
	substr_count( $renderedPanes, 'role="tab"' ) > 0
	&& substr_count( $renderedPanes, 'role="tab"' ) === substr_count( $renderedPanes, 'aria-controls="admin-tab-' )
	&& substr_count( $renderedPanes, 'role="tabpanel"' ) === substr_count( $renderedPanes, 'aria-labelledby="admin-tabbutton-' )
	&& substr_count( $renderedPanes, 'role="tabpanel"' ) === substr_count( $renderedPanes, 'id="admin-tab-' ) );
$firstTab = \Nino\Admin\Admin::visiblePanels( $appData )['users']['uri'];
check( '...and the two ids a tab and its pane point at are really each other\'s',
	str_contains( $renderedPanes, 'id="admin-tabbutton-roles" class="nino-admin-tab" data-tab="roles" aria-controls="admin-tab-roles"' ) === true
	&& str_contains( $renderedPanes, 'id="admin-tab-roles" role="tabpanel" aria-labelledby="admin-tabbutton-roles"' ) === true
	&& $firstTab === 'users' );
check( 'the rendered nav then carries the three group headings', substr_count( \Nino\Html::renderTextfill( $appData, '/_admin/nav' ), 'nino-admin-nav-group' ) === 3 );

echo "\n";


// --- Backup ------------------------------------------------------------

echo "Backup::maybeRun (triggered from Admin::guard on every authenticated request)\n";

// Every earlier guarded call in this whole file (Text::apiSaveBatch etc., way
// above) already ran Backup::maybeRun() at least once, since Admin::guard()
// is the hook point - so the dir/key already exist and today's backup already
// exists too, from whatever state existed back then. Remove it so the checks
// below observe a fresh backup of *this* section's actual current state,
// rather than a stale one made from a much earlier, mostly-empty config.php.
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );
callUsers( $appData, 'apiList' ); // ensures the backup key exists even on a from-scratch run

check( 'the backup key exists in config.php', isset( $appData['/nino/backup/key'] ) === true );

$backupDir 	= $sandbox. '/private/.backups';
$today 			= $backupDir. '/'. $suiteDay. '.php';
$nestedBackupImage = '/images/elements/backup/nested.jpg';
$nestedBackupBytes = 'nested-image-bytes';
\Nino\Filesystem::putFileContent( $appData, $nestedBackupImage, $nestedBackupBytes );

if( is_file( $today ) === true )
	unlink( $today );

$logLinesBeforeBackup = readTodayLogLines( $appData, $sandbox );

callUsers( $appData, 'apiList' ); // this call's Backup::maybeRun() creates today's backup fresh

check( 'today\'s backup file is created', is_file( $today ) === true );

$logLinesAfterBackup = readTodayLogLines( $appData, $sandbox );
check( 'creating a backup is recorded to the activity log', count( $logLinesAfterBackup ) === count( $logLinesBeforeBackup ) + 1 && str_ends_with( end( $logLinesAfterBackup ), '  Backup created' ) === true );

$raw 		= file_get_contents( $today );
$prefix = "<?php http_response_code(403); exit; return '";
check( 'the backup file starts with the self-terminating stub, not raw bytes', str_starts_with( $raw, $prefix ) === true );

$suffix 	= "';\n";
$key 			= base64_decode( $appData['/nino/backup/key'] );
$gz 			= ninoUnsealed( $raw, $key );

check( 'the payload decrypts with the stored key', $gz !== false );

$tmpGz = $sandbox. '/verify.tar.gz';
file_put_contents( $tmpGz, $gz );
$extractDir = $sandbox. '/verify-extracted';
mkdir( $extractDir );
( new \PharData( $tmpGz ) )->extractTo( $extractDir );

check( 'the decrypted archive contains a byte-identical config.php', file_get_contents( $sandbox. '/private/config.php' ) === file_get_contents( $extractDir. '/config.php' ) );
check( 'the decrypted archive preserves nested element images', file_get_contents( $extractDir. '/images/elements/backup/nested.jpg' ) === $nestedBackupBytes );

$mtimeBefore = filemtime( $today );
clearstatcache();
callUsers( $appData, 'apiList' );
clearstatcache();
check( 'a second authenticated request the same day doesn\'t touch an already-existing backup', filemtime( $today ) === $mtimeBefore );

// The restore key is a second, independent copy. It is reconciled on every
// authenticated request, not only on the first bootstrap, so a stale/corrupt
// copy cannot make otherwise-valid backups undecryptable from _admin.
mkdir( $sandbox. '/_admin', 0777, true );
$restoreKeyPath = $sandbox. '/private/.auth/backup-key.php';
file_put_contents( $restoreKeyPath, 'stale' );
callUsers( $appData, 'apiList' );
check( 'a stale restore-key copy is repaired from the locked config value', file_get_contents( $restoreKeyPath ) === $prefix. $appData['/nino/backup/key']. $suffix );

$staleFile = $backupDir. '/2020-01-01.php';
file_put_contents( $staleFile, $prefix. 'x'. $suffix );
$recentDays = array_map( static fn( int $back ): string => $backupDir. '/'. date( 'Y-m-d', strtotime( "$suiteDay -$back days" ) ). '.php', [ 1, 2, 3 ] );
foreach( $recentDays as $recent )
	file_put_contents( $recent, $prefix. 'x'. $suffix );
unlink( $today ); // force a fresh create+prune cycle, same as a new calendar day would
callUsers( $appData, 'apiList' );

check( 'a backup beyond the newest three daily ones gets pruned on the next create, the newer ones stay', is_file( $staleFile ) === false && is_file( $today ) === true
	&& is_file( $recentDays[0] ) === true && is_file( $recentDays[1] ) === true && is_file( $recentDays[2] ) === false );
unlink( $recentDays[0] );
unlink( $recentDays[1] );
check( 'a fresh backup for today exists after the prune cycle', is_file( $today ) === true );

// The cleanup counts an archive of the other kind that is dated later than the present as older than the rest, and the present is the day the run wrote under: with
// that day set to one far behind the clock, the archive of the clock's day is the later one and goes first, the oldest of the others stays
$seamDay	= '2000-01-01';
$handKept	= [ $backupDir. '/1999-12-31-120000.php', $backupDir. '/1999-12-30-120000.php', $backupDir. '/1999-12-29-120000.php' ];
$handLate	= $backupDir. '/'. $suiteDay. '-000001.php';
foreach( [ ...$handKept, $handLate ] as $hand )
	file_put_contents( $hand, $prefix. 'x'. $suffix );
$appData['./nino/backups/today'] = $seamDay;
callUsers( $appData, 'apiList' );
check( 'the cleanup of the archives dates the present by the day the run wrote under, not by the clock: the archive dated after it goes, the oldest one before it stays',
	is_file( $backupDir. '/'. $seamDay. '.php' ) === true && is_file( $handLate ) === false && is_file( $handKept[0] ) === true && is_file( $handKept[1] ) === true && is_file( $handKept[2] ) === true );
$appData['./nino/backups/today'] = $suiteDay;
foreach( [ ...$handKept, $handLate, $backupDir. '/'. $seamDay. '.php' ] as $hand )
	if( is_file( $hand ) === true )
		unlink( $hand );
callUsers( $appData, 'apiList' );
check( 'the archive of the suite\'s day is made once the seam is put back to it', is_file( $today ) === true );

// The answer of the panel to "does the next backup delete this archive" counts the same present: with it behind the clock, the archive of the clock's day is the later
// one and the one that drops
foreach( [ ...$handKept, $handLate ] as $hand )
	file_put_contents( $hand, $prefix. 'x'. $suffix );
$appData['./nino/backups/today'] = $seamDay;
$dropsLate = \Nino\Modules\Backups::retention( $appData, basename( $handLate, '.php' ) );
$dropsOld = \Nino\Modules\Backups::retention( $appData, basename( $handKept[2], '.php' ) );
$appData['./nino/backups/today'] = $suiteDay;
foreach( [ ...$handKept, $handLate ] as $hand )
	unlink( $hand );
check( 'retention() dates the present by the same day: the archive dated after it drops, the oldest one before it does not', $dropsLate['drops'] === true && $dropsOld['drops'] === false && $dropsLate['keep'] === 3 );

echo "\n";


// --- Logs::record via Admin::handlePost()'s per-action hook + login hook ---

echo "Admin activity log (Logs::record via handlePost()'s per-action hook + login hook)\n";

/**
 *	Dispatch one POST /_admin action through the real Admin::handlePost()
 *	entry point (not the domain class directly) - the activity log only
 *	hooks in at that level, so exercising it needs the real dispatch path
 *
 *	@param		array 		&$appData
 *	@param		string		$action				eg. "elements/save"
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body, request ]
 */
function callAdminPost( array &$appData, string $action, array $data = [] ): array {
	return ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
}

/**
 *	Read today's log file back into its lines, decoding the same stub +
 *	base64 wrapping Logs::record() writes
 *
 *	@param		array 		&$appData
 *	@param		string		$sandbox
 *
 *	@return		string[]
 */
function readTodayLogLines( array &$appData, string $sandbox ): array {
	$path = $sandbox. '/private/.logs/'. date( 'Y-m-d' ). '.php';
	if( is_file( $path ) === false )
		return [];
	$prefix 	= "<?php http_response_code(403); exit; return '";
	$suffix 	= "';\n";
	$decoded 	= base64_decode( substr( file_get_contents( $path ), strlen( $prefix ), -strlen( $suffix ) ) );
	return $decoded === '' ? [] : explode( "\n", $decoded );
}

// Admin::guard() has already been called many times by earlier sections
// (every domain action calls it), so the activity log already has entries
// (including "Login" lines from _logLoginOnce()) by this point - every check
// below compares against a fresh baseline instead of assuming an empty log

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

\Nino\Elements::insertElementType( $appData, '/logtestdemo', [ 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );

$before = readTodayLogLines( $appData, $sandbox );

[ $status ] = callAdminPost( $appData, 'elements/save', [ 'type' => 'logtestdemo', 'uri' => 'entry1', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Hi' ] ] );
check( 'elements/save via handlePost succeeds', $status === 200 );

$lines = readTodayLogLines( $appData, $sandbox );
check( 'elements/save is recorded to the activity log', count( $lines ) === count( $before ) + 1 && str_ends_with( end( $lines ), 'Add Element /logtestdemo/entry1' ) === true );
check( 'the log line records the acting admin', str_contains( end( $lines ), 'manager@example.com' ) === true );

// The logs no longer need an unguessable directory name: they sit under the
// private directory, which is denied by its own .htaccess, and every file in
// there carries the same 403 stub it always did
check( 'the logs live under the private directory, not in a tool folder', is_file( $sandbox. '/private/.logs/'. date( 'Y-m-d' ). '.php' ) === true );
check( 'each log file still carries its own 403 stub', str_starts_with( (string) file_get_contents( $sandbox. '/private/.logs/'. date( 'Y-m-d' ). '.php' ), '<?php http_response_code(403); exit;' ) === true );

callAdminPost( $appData, 'elements/list', [ 'type' => 'logtestdemo' ] );
check( 'a read-only action (elements/list) does not add a log entry', count( readTodayLogLines( $appData, $sandbox ) ) === count( $lines ) );

[ $status ] = callAdminPost( $appData, 'elements/save', [ 'type' => 'logtestdemo', 'uri' => '', 'locale' => 'de_DE', 'fields' => [] ] );
check( 'an invalid elements/save is rejected', $status === 400 );
check( 'a failed action does not add a log entry', count( readTodayLogLines( $appData, $sandbox ) ) === count( $lines ) );

[ $status ] = callAdminPost( $appData, 'elements/delete', [ 'type' => 'logtestdemo', 'uri' => 'entry1' ] );
check( 'elements/delete via handlePost succeeds', $status === 200 );

$linesAfterDelete = readTodayLogLines( $appData, $sandbox );
check( 'elements/delete is recorded to the activity log', count( $linesAfterDelete ) === count( $lines ) + 1 && str_ends_with( end( $linesAfterDelete ), 'Delete Element /logtestdemo/entry1' ) === true );

[ $status ] = callAdminPost( $appData, 'text/savebatch', [ 'items' => [ [ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => 'Neuer Text' ] ] ] );
check( 'text/savebatch via handlePost succeeds', $status === 200 );

$linesAfterText = readTodayLogLines( $appData, $sandbox );
check( 'text/savebatch is recorded with the key\'s category, not the locale', count( $linesAfterText ) === count( $linesAfterDelete ) + 1 && str_ends_with( end( $linesAfterText ), 'Edit Text /home' ) === true );

// A page's form saves its template's texts and its route's details in one request: the line names both groups
[ $status ] = callAdminPost( $appData, 'text/savebatch', [ 'items' => [
	[ 'key' => '/home/plain', 'locale' => 'de_DE', 'value' => 'Noch ein Text' ],
	[ 'key' => '/_nino/webpage/home/title', 'locale' => 'de_DE', 'value' => 'Startseite' ],
] ] );
$linesAfterPage = readTodayLogLines( $appData, $sandbox );
check( 'a batch over two namespaces is recorded with both groups', $status === 200 && count( $linesAfterPage ) === count( $linesAfterText ) + 1 && str_ends_with( end( $linesAfterPage ), 'Edit Text /home, /_nino/webpage/home' ) === true );

// --- Login hook: Admin::guard()/handleGet() log "Login" the first time a
// newly-authenticated session touches _editor - not a direct Auth hook, since
// the real login POST (/.nino/auth/login) isn't guaranteed to be routed
// through _admin/index.php at all (see Admin::_logLoginOnce()'s docblock)

unset( $appData['./nino/auth/current'] );
\Nino\Runtime::unsetSessionValue( $appData, './admin/loginLoggedFor' );

[ $status ] = callAdminPost( $appData, 'elements/list', [ 'type' => 'logtestdemo' ] );
check( 'a logged-out request is rejected', $status === 401 );
check( 'a logged-out request adds no log entry', count( readTodayLogLines( $appData, $sandbox ) ) === count( $linesAfterPage ) );

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

[ $status ] = callAdminPost( $appData, 'elements/list', [ 'type' => 'logtestdemo' ] );
check( 'the first request after a fresh login still succeeds', $status === 200 );

$linesAfterLogin = readTodayLogLines( $appData, $sandbox );
check( 'a fresh login is recorded exactly once', count( $linesAfterLogin ) === count( $linesAfterPage ) + 1 );
check( 'the login line names the newly-authenticated user', str_ends_with( end( $linesAfterLogin ), '  Login' ) === true && str_contains( end( $linesAfterLogin ), 'manager@example.com' ) === true );

callAdminPost( $appData, 'elements/list', [ 'type' => 'logtestdemo' ] );
check( 'a second request in the same login does not log another Login line', count( readTodayLogLines( $appData, $sandbox ) ) === count( $linesAfterLogin ) );

[ $status, $body ] = callAdminPost( $appData, 'logs/list' );
$linesSoFar = readTodayLogLines( $appData, $sandbox );
check( 'logs/list succeeds', $status === 200 );
check( 'logs/list returns lines most-recent-first', $body['lines'][0] === end( $linesSoFar ) );
check( 'logs/list returns every recorded line so far', count( $body['lines'] ) === count( $linesSoFar ) );

$logsDir = $sandbox. '/private/.logs';
$staleLogFile = $logsDir. '/2020-01-01.php';
file_put_contents( $staleLogFile, "<?php http_response_code(403); exit; return '". base64_encode( '2020-01-01 00:00  x  y' ). "';\n" );

callAdminPost( $appData, 'elements/save', [ 'type' => 'logtestdemo', 'uri' => 'entry2', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Hi2' ] ] );
check( 'a stale log file past the retention window gets pruned on the next write', is_file( $staleLogFile ) === false );

echo "\n";


// --- Submissions: Modules\Form writes, its own Editor panel reads independently ---

echo "Submissions (Modules\\Form writes, Modules\\Form\\Editor::apiList reads)\n";

\Nino\Html::addFills( $appData, [
	'[[/project/mail/address/owner]]' 	=> 'owner@example.com',
	'[[/module/form/subject/owner]]' => 'New inquiry',
	'[[/module/form/subject/user]]' 	=> 'Thanks for reaching out',
	// The labels the contact form's own install unit writes. A definition
	// carries the fill, not the word, so the panel is what resolves it -
	// in the interface language of whoever is looking
	'[[/template/common/form/name]]'		=> 'Name',
	'[[/template/common/form/email]]'		=> 'E-Mail',
	'[[/template/common/form/reason]]'			=> 'Subject',
	'[[/template/common/form/message]]'	=> 'Message',
], '*' );

// A transport that takes the mails: a submission whose owner mail did not go
// out is a 500, and whether this machine has a sendmail is not what is tested
\Nino\Callbacks::registerCallback( $appData, \Nino\Mail::TRANSPORT, static function( array &$appData, array &$mail ): void { $mail['sent'] = true; } );

$_POST = [ 'name' => 'Jo Client', 'email' => 'jo@example.com', 'message' => 'Hallo!', 'location' => '', 'cat' => 'General' ];
$formRequest = [ '/nino/http/request' => [ 'header' => [ \Nino\Form::SCRIPT_HEADER => '1' ] ], '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Form::callbackResponse( $appData, $formRequest );
check( 'a valid contact submission succeeds', $formRequest['/nino/http/response']['statusCode'] === 200 );

[ $status, $body ] = callAdminPost( $appData, 'submissions/list' );
check( 'submissions/list succeeds', $status === 200 );
check( 'submissions/list finds the submission just sent', count( $body['entries'] ) === 1 && $body['entries'][0]['email'] === 'jo@example.com' );
// The panel knows no field names of its own - a project may define any
// form. What turns a stored 'cat' back into "Subject" is the definition
// listed beside the entries, with its labels' fills already resolved in
// the interface language
check( 'and the forms beside them, each with the fields and labels the panel renders a card from', array_keys( $body['forms'] ) === [ 'contact' ]
	&& $body['forms']['contact']['name'] === 'Contact'
	&& array_column( $body['forms']['contact']['fields'], 'name' ) === [ 'name', 'email', 'cat', 'message' ]
	&& array_column( $body['forms']['contact']['fields'], 'type' ) === [ 'text', 'email', 'text', 'textarea' ]
	&& array_column( $body['forms']['contact']['fields'], 'label' ) === [ 'Name', 'E-Mail', 'Subject', 'Message' ] );

// A cap that refuses submissions is something the owner reads here - what
// is refused leaves no trace of its own
check( 'the list says no cap is reached while both have room', $body['capped'] === '' );
$appData[ \Nino\Form::MONTH_CAP ] = 1;
[ , $cappedBody ] = callAdminPost( $appData, 'submissions/list' );
check( '...and that the month is full when it is', $cappedBody['capped'] === 'month' );
unset( $appData[ \Nino\Form::MONTH_CAP ] );
$appData[ \Nino\Form::HOUR_CAP ] = 1;
\Nino\Feature::count( $appData, 'form-hour', 'site', 1, 3600 );
[ , $cappedBody ] = callAdminPost( $appData, 'submissions/list' );
check( '...or the hour', $cappedBody['capped'] === 'hour' );
unset( $appData[ \Nino\Form::HOUR_CAP ] );
ninoCounterSet( $appData, 'form-hour', [] );

// Deleting one - the request a person makes about their own inquiry, and
// the one write this panel does
// An id nothing carries is gone, and gone is what was asked for: no error, and the answer says this call removed nothing
[ $status, $gone ] = callAdminPost( $appData, 'submissions/delete', [ 'id' => str_repeat( 'f', 16 ) ] );
check( 'submissions/delete of an id nothing carries is no error: 200, { deleted: false }', $status === 200 && $gone === [ 'deleted' => false ] );

[ $status, $gone ] = callAdminPost( $appData, 'submissions/delete', [ 'id' => 'no id at all' ] );
check( '...whatever the text is: one that can be no id is gone too', $status === 200 && $gone === [ 'deleted' => false ] );

[ $status ] = callAdminPost( $appData, 'submissions/delete', [ 'id' => [ 'not', 'a', 'string' ] ] );
check( '...but something that is not text at all is no id: 404, without raising anything', $status === 404 );

[ , $before ] = callAdminPost( $appData, 'submissions/list' );
[ $status, $body ] = callAdminPost( $appData, 'submissions/delete', [ 'id' => $before['entries'][0]['id'] ] );
check( 'submissions/delete removes the one it names', $status === 200 && $body['deleted'] === true );

[ $status, $body ] = callAdminPost( $appData, 'submissions/delete', [ 'id' => $before['entries'][0]['id'] ] );
check( '...and the same id asked a second time, as by the colleague who was second, is no error: 200, { deleted: false }', $status === 200 && $body === [ 'deleted' => false ] );

// Two editors delete the same submission one after the other: the log says who deleted it, once
$logged = static fn(): int => count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ), static fn( string $line ): bool => str_contains( $line, 'Delete submission '. $before['entries'][0]['id'] ) ) );
check( 'the delete that removed the submission is a line of the log, and the one that found it gone is none', $logged() === 1 );
callAdminPost( $appData, 'submissions/delete', [ 'id' => $before['entries'][0]['id'] ] );
check( '...whatever the number of times it is asked', $logged() === 1 );

[ $status, $body ] = callAdminPost( $appData, 'submissions/list' );
check( '...and the list is empty afterwards', $status === 200 && $body['entries'] === [] );

check( 'the deletion is what the activity log writes for it', \Nino\Modules\Form\Admin::log( 'submissions/delete', [ 'id' => 'abc' ] ) === 'Delete submission abc'
	&& \Nino\Modules\Form\Admin::log( 'submissions/list', [] ) === '' );

// Sent again, so what follows sees the same one submission it did before
$_POST = [ 'name' => 'Jo Client', 'email' => 'jo@example.com', 'message' => 'Hallo!', 'location' => '', 'cat' => 'General' ];
$formRequest = [ '/nino/http/request' => [ 'header' => [ \Nino\Form::SCRIPT_HEADER => '1' ] ], '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Form::callbackResponse( $appData, $formRequest );
unset( $appData['./nino/callbacks'][ \Nino\Mail::TRANSPORT ] );

check( 'forms data lives on the private root, not under _editor', is_file( \Nino\Filesystem::path( $appData, '/data/forms.'. date( 'Y-m' ). '.php' ) ) === true && is_dir( \Nino\Filesystem::getPath( $appData ). '/_admin/data' ) === false );

unset( $appData['./nino/auth/current'] );
[ $status ] = callAdminPost( $appData, 'submissions/list' );
check( 'submissions/list requires an authed admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

echo "\n";


// --- A module's panel comes and goes with the module -----------------------

echo "Admin::panels - a module's panel, actions, permission and script leave with the module\n";

// The panel is the module's: switch the module off and the screen, its
// actions and its permission are gone from the workbench - which is what
// makes a project without a contact form carry no Submissions panel either.
// Modules\Form is the example here; a feature's panel behaves the same way
// (see tests/features-smoke.php)
$withoutForm = $appData;
$withoutForm['/nino/modules'] = array_values( array_diff( $withoutForm['/nino/modules'], [ '\\Nino\\Modules\\Form' ] ) );
check( 'with the Form module off, its panel is not in the registry', isset( \Nino\Admin\Admin::panels( $withoutForm )['submissions'] ) === false );
[ $status ] = ninoCall( $withoutForm, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'submissions/list' );
check( 'with the Form module off, submissions/list is an unknown action', $status === 404 );
// ...but a permission the module declared does not vanish from the list while
// a role still holds it. It cannot: permOptions() is the whitelist apiSave()
// filters against and the only thing the Roles picker can send back, so a
// permission missing from here is one the next save of that role drops. The
// Editor role the wizard wrote holds this one, so it stays - marked as offered
// by nothing, which is what the picker shows it as
$offForm = \Nino\Modules\Users\Admin::permOptions( $withoutForm );
check( 'with the Form module off, no panel offers its permission any more', in_array( \Nino\Modules\Form\Admin::VIEW_PERM, array_column( array_filter( $offForm, fn( array $o ): bool => $o['offered'] === true ), 'perm' ), true ) === false );
check( '...but the Editor role still holds it, so it stays assignable rather than being dropped on the next save', in_array( [ 'perm' => \Nino\Modules\Form\Admin::VIEW_PERM, 'label' => \Nino\Modules\Form\Admin::VIEW_PERM, 'group' => 'other', 'offered' => false ], $offForm, true ) === true );
$roundTrip = $withoutForm;
[ $rtStatus, $rtBody ] = callAdminPost( $roundTrip, 'roles/save', [ 'id' => 'editor', 'label' => 'Editor', 'perms' => $roundTrip['/nino/auth/roles']['editor']['perms'] ] );
check( '...and saving that role back unchanged keeps it', $rtStatus === 200 && in_array( \Nino\Modules\Form\Admin::VIEW_PERM, $rtBody['perms'], true ) === true );
check( 'a permission nothing holds and no panel offers is still refused', in_array( '/_admin/nowhere/manage', array_column( $offForm, 'perm' ), true ) === false );
check( 'with the Form module off, its script leaves the bundle', ( static function() use ( $withoutForm ): bool { \Nino\Admin\Admin::init( $withoutForm ); return in_array( '/_nino/Nino/Modules/Form/assets/admin.js', $withoutForm['/nino/html/assets']['/_admin/.cache/script.js'], true ) === false; } )() );

echo "\n";


// --- Dashboard::apiSummary - aggregates numbers the other panels already compute ---

echo "Dashboard::apiSummary\n";

[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
check( 'dashboard/summary succeeds', $status === 200 );
$tilesByPanel = array_column( $body['tiles'] ?? [], null, 'panel' );
check( 'the submissions tile matches Submissions::count (1 sent above, none deleted)', ( $tilesByPanel['submissions']['value'] ?? null ) === '1' );
// The Features panel's tile counts the active features - none in a checkout,
// which ships no feature of its own
check( 'the features tile counts the active features', (string) ( $tilesByPanel['features']['value'] ?? '' ) === '0' );
check( 'a tile carries the fill key its panel labels it with', ( $tilesByPanel['features']['label'] ?? null ) === '/_admin/features/label/active' );

$imagedemo = array_values( array_filter( $body['elements'], fn( $e ) => $e['type'] === 'imagedemo' ) )[0] ?? null;
check( 'elements includes imagedemo with its final count (item1 remains, item2 was deleted above)', $imagedemo !== null && $imagedemo['count'] === 1 );

check( 'the answer has no lastBackup: the state row of Operations says when the last backup was', array_key_exists( 'lastBackup', $body ) === false );
check( 'recentActivity is non-empty (at least the Login line from earlier)', is_array( $body['recentActivity'] ) && count( $body['recentActivity'] ) > 0 );
check( '...and holds six lines where the log holds more, the newest', count( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) ) > 6 && count( $body['recentActivity'] ) === 6 && $body['recentActivity'] === \Nino\Modules\Logs\Admin::recentLines( $appData, 6 ) );

unset( $appData['./nino/auth/current'] );
[ $status ] = callAdminPost( $appData, 'dashboard/summary' );
check( 'dashboard/summary requires an authed admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );

echo "\n";


// --- What a failure says: codes, params, the field - and the session ---------

echo "Failure answers - a code the client can say in its own language, and the end of a session told from a refusal\n";

\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );
$failBody = fn( array $request ): mixed => $request['/nino/http/response']['body'];

// Http::fail() adds nothing a caller did not give
$plain = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Http::fail( $plain, 400, 'nope' );
check( 'Http::fail() with three arguments answers exactly what it always did', $plain['/nino/http/response']['statusCode'] === 400 && $failBody( $plain ) === [ 'error' => 'nope' ] );
\Nino\Http::fail( $plain, 400, 'nope', 'some_code', [ 3, 'x' ], 'title' );
check( '...and code, params and field are added when given', $failBody( $plain ) === [ 'error' => 'nope', 'code' => 'some_code', 'params' => [ 3, 'x' ], 'field' => 'title' ] );

// The csrf guard answers a bare 403; the workbench says what it was
$blocked = [ '/nino/http/response' => [ 'statusCode' => 403, 'body' => false ], './nino/csrf/blocked' => true ];
\Nino\Admin\Admin::handlePost( $appData, $blocked );
check( 'a request the csrf guard refused is answered 403 with the code "csrf" and a readable message', $blocked['/nino/http/response']['statusCode'] === 403
	&& is_string( $failBody( $blocked )['error'] ?? null ) === true && ( $failBody( $blocked )['code'] ?? null ) === 'csrf' && array_key_exists( 'params', $failBody( $blocked ) ) === false );

$post = \Nino\Images::limits()['post'];
if( $post > 0 ) {
	$tooBig = [ '/nino/http/response' => [ 'statusCode' => 403, 'body' => false ], './nino/csrf/blocked' => true, '/nino/http/request' => [ 'header' => [ 'Content-Length' => (string) ( $post + 1 ) ] ] ];
	\Nino\Admin\Admin::handlePost( $appData, $tooBig );
	check( 'a refused request whose Content-Length is above post_max_size is 413 "post_too_large" with the limit in MB - php dropped its token with the rest of the body', $tooBig['/nino/http/response']['statusCode'] === 413
		&& ( $failBody( $tooBig )['code'] ?? null ) === 'post_too_large' && $failBody( $tooBig )['params'] === [ \Nino\Admin\Admin::megabytes( $post ) ] );

	$within = [ '/nino/http/response' => [ 'statusCode' => 403, 'body' => false ], './nino/csrf/blocked' => true, '/nino/http/request' => [ 'header' => [ 'Content-Length' => (string) $post ] ] ];
	\Nino\Admin\Admin::handlePost( $appData, $within );
	check( '...one within the limit is a stale token, not a size', ( $failBody( $within )['code'] ?? null ) === 'csrf' );
}

$vetoed = [ '/nino/http/response' => [ 'statusCode' => 409, 'body' => [ 'error' => 'earlier callback' ] ] ];
\Nino\Admin\Admin::handlePost( $appData, $vetoed );
check( 'any other refusal of an earlier callback is left as it was', $vetoed['/nino/http/response']['statusCode'] === 409 && $failBody( $vetoed ) === [ 'error' => 'earlier callback' ] );

// The end of a session carries a code of its own; a refusal does not
$loggedOut = $appData;
unset( $loggedOut['./nino/auth/current'] );
[ $status, $body ] = callAdminPost( $loggedOut, 'elements/types' );
check( 'a logged-out request is 401 with the code "session"', $status === 401 && $body === [ 'error' => 'not logged in', 'code' => 'session' ] );

\Nino\Auth::loginUser( $appData, 'plain3@example.com', 'plain password' );
[ $status, $body ] = callAdminPost( $appData, 'elements/types' );
check( 'a permission refusal carries the code not_allowed, which is no end of a session, so no re-login is offered for it', $status === 403 && $body === [ 'error' => 'not allowed', 'code' => 'not_allowed' ] );

ninoUser( $appData, 'wrongpw@example.com', [], 'a long enough password' );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'wrongpw@example.com', 'mail' => 'wrongpw@example.com', 'currentPassword' => 'not it' ] );
check( 'a wrong current password is 401 with the code "wrong_password" and the field - not the code of a lost session', $status === 401 && $body === [ 'error' => 'wrong current password', 'code' => 'wrong_password', 'field' => 'currentPassword' ] );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'wrongpw@example.com', 'mail' => 'not a mail', 'currentPassword' => 'a long enough password' ] );
check( 'an invalid mail names its code and field', $status === 400 && ( $body['code'] ?? '' ) === 'users_invalid_mail' && ( $body['field'] ?? '' ) === 'mail' );
[ $status, $body ] = callUsers( $appData, 'apiSave', [ 'username' => 'wrongpw@example.com', 'mail' => 'wrongpw@example.com', 'pw' => 'short', 'currentPassword' => 'a long enough password' ] );
check( 'a short password names its code, the minimum as param and the field', $status === 400 && ( $body['code'] ?? '' ) === 'users_password_short' && ( $body['params'] ?? [] ) === [ 8 ] && ( $body['field'] ?? '' ) === 'pw' );

// GET ?session=1 - whose session is this, and the token it holds
\Nino\Auth::loginUser( $appData, 'manager@example.com', 'manager password' );
$_GET['session'] = '1';
$sessionRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $appData, $sessionRequest );
check( 'GET ?session=1 answers the account and the session\'s token as json, not the page', $failBody( $sessionRequest ) === [ 'user' => 'manager@example.com', 'csrf' => \Nino\Csrf::getToken( $appData ) ] );

$sessionOut = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $loggedOut, $sessionOut );
check( '...logged out it answers no account and the anonymous session\'s token - the login that follows needs it, and it comes before the login page', $failBody( $sessionOut ) === [ 'user' => '', 'csrf' => \Nino\Csrf::getToken( $loggedOut ) ] && \Nino\Csrf::getToken( $loggedOut ) !== '' );
check( '...and neither answer is left to a cache', ( $sessionRequest['/nino/http/response']['header']['Cache-Control'] ?? '' ) === 'no-store' && ( $sessionOut['/nino/http/response']['header']['Cache-Control'] ?? '' ) === 'no-store' );
unset( $_GET['session'] );

$pageRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $appData, $pageRequest );
$limits = \Nino\Images::limits();
check( 'the page carries the upload limits for the browser to check a file against', \Nino\Html::renderTextfill( $appData, '/_admin/upload/bytes' ) === (string) $limits['bytes'] && \Nino\Html::renderTextfill( $appData, '/_admin/upload/pixels' ) === (string) \Nino\Images::MAX_SOURCE_PIXELS );

// What php says about an upload that did not arrive
$_POST['data'] = json_encode( [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'en_US', 'key' => 'photo' ] );
$uploadWith = function( array|null $file, string $target ) use ( &$appData ): array {
	if( $file === null )
		unset( $_FILES['file'] );
	else
		$_FILES['file'] = $file;
	return $target === 'slot'
		? ninoCall( $appData, [ \Nino\Modules\Images\Admin::class, 'apiUpload' ], [ 'uri' => '/hero' ] )
		: ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiUploadImage' ], [ 'type' => 'imagedemo', 'uri' => 'item1', 'locale' => 'en_US', 'key' => 'photo' ] );
};

foreach( [ 'element', 'slot' ] as $target ) {
	[ $status, $body ] = $uploadWith( [ 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE ], $target );
	check( $target. ' upload above upload_max_filesize is 413 "upload_too_large" with the PHP limit in MB', $status === 413 && ( $body['code'] ?? '' ) === 'upload_too_large' && $body['params'] === [ \Nino\Admin\Admin::megabytes( $limits['php'] > 0 ? $limits['php'] : $limits['bytes'] ) ] );
	[ $status, $body ] = $uploadWith( [ 'tmp_name' => '', 'error' => UPLOAD_ERR_FORM_SIZE ], $target );
	check( '...so is one above the form\'s own limit', $status === 413 && ( $body['code'] ?? '' ) === 'upload_too_large' );
	[ $status, $body ] = $uploadWith( [ 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL ], $target );
	check( '...a partial upload is 400 "upload_partial"', $status === 400 && ( $body['code'] ?? '' ) === 'upload_partial' );
	[ $status, $body ] = $uploadWith( [ 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE ], $target );
	check( '...no file is 400 "upload_missing"', $status === 400 && ( $body['code'] ?? '' ) === 'upload_missing' );
	[ $status, $body ] = $uploadWith( null, $target );
	check( '...and so is no file field at all', $status === 400 && ( $body['code'] ?? '' ) === 'upload_missing' );
	foreach( [ UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION ] as $serverFault ) {
		[ $status, $body ] = $uploadWith( [ 'tmp_name' => '', 'error' => $serverFault ], $target );
		check( '...a fault of the server\'s own ('. $serverFault. ') is a 500 "upload_server", not the person\'s doing', $status === 500 && ( $body['code'] ?? '' ) === 'upload_server' );
	}
}

// What the kernel says about the picture itself
$pngHeader = function( int $width, int $height ): string {
	$ihdr = pack( 'NN', $width, $height ). "\x08\x02\x00\x00\x00";
	return "\x89PNG\r\n\x1a\n". pack( 'N', 13 ). 'IHDR'. $ihdr. pack( 'N', crc32( 'IHDR'. $ihdr ) );
};
$uploadBytes = function( string $bytes, string $target ) use ( $uploadWith ): array {
	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	file_put_contents( $path, $bytes );
	$result = $uploadWith( [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'x', 'size' => strlen( $bytes ) ], $target );
	@unlink( $path );
	return $result;
};

foreach( [ 'element', 'slot' ] as $target ) {
	[ $status, $body ] = $uploadBytes( str_repeat( 'a', \Nino\Images::MAX_UPLOAD_BYTES + 1 ), $target );
	check( $target. ' upload above the kernel\'s byte cap says "image_too_large" with the limit in MB', $status === 400 && ( $body['code'] ?? '' ) === 'image_too_large' && $body['params'] === [ 8 ] );
	[ $status, $body ] = $uploadBytes( 'not an image at all', $target );
	check( '...a file that is no image says "image_type"', $status === 400 && ( $body['code'] ?? '' ) === 'image_type' && array_key_exists( 'params', $body ) === false );
	[ $status, $body ] = $uploadBytes( $pngHeader( 5000, 5000 ), $target );
	check( '...a picture of more pixels than the kernel decodes says "image_too_many_pixels" with the megapixels', $status === 400 && ( $body['code'] ?? '' ) === 'image_too_many_pixels' && $body['params'] === [ 20 ] );
	[ $status, $body ] = $uploadBytes( $pngHeader( 40, 40 ), $target );
	check( '...and one gd cannot decode after all says "image_unreadable", not that it is oversized', $status === 400 && ( $body['code'] ?? '' ) === 'image_unreadable' );
}
unset( $_FILES['file'] );

echo "\n";


// --- The shell's own text ---------------------------------------------------

/*	The words the workbench shell renders, in both shipped locales. A value left
	empty renders as an empty string rather than as an error - a login form with
	a blank message where the reason should be is exactly the failure that is
	hardest to report */
$shellText = [];
foreach( [ 'de_DE', 'en_US' ] as $locale )
	$shellText[$locale] = (array) require __DIR__. '/../_admin/text/'. $locale. '.php';

check( 'no key is left with an empty value', array_filter( $shellText['de_DE'], fn( $v ) => trim( (string) $v ) === '' ) === []
	&& array_filter( $shellText['en_US'], fn( $v ) => trim( (string) $v ) === '' ) === [] );

/*	The login form tells a refused pair apart from an endpoint that never got to
	read one - see _admin/assets/login.js and tests/admin-login-js-smoke.js. The
	second message carries the status code, so it needs its placeholder */
foreach( [ 'de_DE', 'en_US' ] as $locale ) {
	check( $locale. ' carries the endpoint message the login falls back to',
		isset( $shellText[$locale]['[[/_admin/login/error/endpoint]]'] ) === true );
	check( '...with the place the status code goes',
		str_contains( (string) ( $shellText[$locale]['[[/_admin/login/error/endpoint]]'] ?? '' ), '%s' ) === true );
}

/*	The question asked before unsaved input is lost (Nino.admin.dirty, see
	_admin/assets/script.js) is spoken in the interface language */
foreach( [ 'de_DE', 'en_US' ] as $locale )
	foreach( [ 'confirm/unsaved', 'label/discard', 'label/cancel', 'msg/dirty' ] as $key )
		check( $locale. ' carries /_admin/common/'. $key, trim( (string) ( $shellText[$locale]['[[/_admin/common/'. $key. ']]'] ?? '' ) ) !== '' );


// --- The head of the dashboard and the name of an account --------------------

echo "Dashboard head and the name of an account\n";

pinDashboardHead( $appData );
pinDashboardViews( $appData );
pinPreviousLoginOfSession( $appData );
pinLogLinesSince( $appData );
pinAccountName( $appData );
pinAccountNameNotLogged( $appData );

echo "\n";

// --- The search: every panel that answers it -----------------------------------

echo "admin/find - the panels of the workbench\n";

pinFindEveryPanel();

echo "\n";


// --- Cleanup ---------------------------------------------------------------

ninoDone( $appData );

/** The search asks the four panels of the workbench that answer it - texts, elements, pages, image slots - in the order of the rail, by the rights of the account, and reads and writes nothing */
function pinFindEveryPanel(): void {

	$app = ninoSandbox( 'admin-find-all' );
	ninoUser( $app, 'dev@example.com' );
	ninoCall( $app, [ \Nino\Modules\Language\Admin::class, 'apiSave' ], [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'en_US' ], '/nino/locales/native' => 'de_DE' ] ] );
	mkdir( ninoSandboxDir( $app ). '/private/templates', 0777, true );
	file_put_contents( ninoSandboxDir( $app ). '/private/templates/page-plain.tpl', '<h1>Plain</h1>' );

	$find = static function( array &$app, string $query ): array {
		[ $status, $body ] = ninoCall( $app, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'q' => $query, 'locale' => 'de_DE' ], 'admin/find' );
		return $status === 200 ? $body['groups'] : [];
	};

	\Nino\Filesystem::mutate( $app, '/text/de_DE.php', static fn( array $content ): array => $content + [ '[[/project/find/all/one]]' => 'Gemeinsam im Text' ] );
	ninoCall( $app, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'items', 'title' => 'Items', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ] ] );
	ninoCall( $app, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'items', 'uri' => 'one', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Gemeinsam im Element' ] ] );
	\Nino\Pages::put( $app, [ 'uri' => '/seite', 'httpUris' => [ '' => '/seite' ], 'template' => 'page-plain', 'navs' => [], 'text' => [ 'de_DE' => [ 'name' => 'Gemeinsam auf der Seite', 'title' => 'T' ], 'en_US' => [ 'name' => 'Together', 'title' => 'T' ] ] ] );
	ninoCall( $app, [ \Nino\Modules\Images\Slots::class, 'apiCreate' ], [ 'uri' => '/home/shared', 'label' => 'Gemeinsam im Bild', 'width' => '100', 'height' => '100' ] );
	unset( $app['./nino/filesystem/cache'], $app['./nino/html/filecache'], $app['./nino/locales/text'] );

	$groups = $find( $app, 'gemeinsam' );
	$railed = array_keys( \Nino\Admin\Admin::allPanels( $app ) );
	$screens = array_column( $groups, 'screen' );
	$ordered = array_values( array_intersect( $railed, $screens ) );

	check( 'an account with every right gets a group of each of the four panels that has something, and no other', $screens !== [] && array_diff( $screens, [ 'text', 'elements', 'routes', 'images' ] ) === [] && count( $screens ) === 4 );
	check( '...in the order of the rail', $screens === $ordered );
	check( '...each with its hit, which opens the panel it comes from', array_map( static fn( array $group ): string => $group['hits'][0]['tab'], $groups ) === array_column( $groups, 'screen' ) );

	$tree = static function( array &$app ): string {
		$hash = [];
		foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ninoSandboxDir( $app ). '/private', FilesystemIterator::SKIP_DOTS ) ) as $file )
			if( $file->isFile() === true )
				$hash[$file->getPathname()] = md5_file( $file->getPathname() ). filemtime( $file->getPathname() );
		ksort( $hash );
		return md5( (string) json_encode( $hash ) );
	};
	$logged = count( \Nino\Modules\Logs\Admin::recentLines( $app, 500 ) );
	$before = $tree( $app );
	$find( $app, 'gemeinsam' );
	check( 'a search of all four writes nothing and logs nothing', $tree( $app ) === $before && count( \Nino\Modules\Logs\Admin::recentLines( $app, 500 ) ) === $logged && $logged > 0 );

	$editor = $app;
	\Nino\Auth::logoutUser( $editor );
	ninoUser( $editor, 'editor@example.com', \Nino\Modules\Users\Roles::defaults( $app )['editor']['perms'] );
	$screens = array_column( $find( $editor, 'gemeinsam' ), 'screen' );
	check( 'the shipped role of an editor gets the groups of the content panels it holds and none of the Routes panel, which it does not', in_array( 'routes', $screens, true ) === false && $screens !== [] && array_diff( $screens, [ 'text', 'elements', 'images' ] ) === [] );

	$none = $app;
	\Nino\Auth::logoutUser( $none );
	ninoUser( $none, 'none@example.com', [ \Nino\Modules\Logs\Admin::VIEW_PERM ] );
	check( 'an account with the right of none of the four gets no group', array_intersect( array_column( $find( $none, 'gemeinsam' ), 'screen' ), [ 'text', 'elements', 'routes', 'images' ] ) === [] );
}

/** The head of the summary: what the callbacks of the dashboard answered, or null where the answer has none */
function headOf( array &$appData ): ?array {
	[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
	return $status === 200 && is_array( $body['head'] ?? null ) === true ? $body['head'] : null;
}

/** The areas at the head of the dashboard are a feature's: the kernel brings none, asks the callbacks of \Nino\Modules\Dashboard\Admin::HEAD for them and keeps what is well formed */
function pinDashboardHead( array &$appData ): void {

	\Nino\Auth::insertUser( $appData, 'visits@example.com', 'visits password', [ '/*' ], '', 'Vera' );
	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );

	[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
	check( 'with no callback the answer has no head, and tiles and notices all the same', $status === 200 && array_key_exists( 'head', $body ) === false
		&& array_key_exists( 'tiles', $body ) === true && array_key_exists( 'notices', $body ) === true );

	check( 'the callback features answer to is named /nino/admin/dashboard/head', \Nino\Modules\Dashboard\Admin::HEAD === '/nino/admin/dashboard/head' );

	$seen = [];
	\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static function( array &$appData, array &$head ) use ( &$seen ): array {
		$seen[] = $head;
		return $head + [ 'first' => [ 'value' => 1 ], 'Not a slug' => [ 'value' => 2 ], 'not_a_slug' => [ 'value' => 3 ], 'text' => 'no array', 'empty' => [] ];
	} );
	\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static function( array &$appData, array &$head ) use ( &$seen ): array {
		$seen[] = $head;
		return $head + [ 'second-area' => [ 'name' => \Nino\Auth::getCurrentUser( $appData )['name'] ] ];
	}, 6 );

	$ignored = ninoWarnings();
	$head = headOf( $appData );
	$warnings = ninoWarnings();
	check( 'a callback adds its area, handed the areas so far: the first starts with none, the next sees what the first kept', $head !== null && $seen[0] === [] && array_keys( $seen[1] ) === [ 'first', 'empty' ] );
	check( '...each entry that is left out is named in a warning: the two names that are no slug and the data that is no array', count( $warnings ) === 3
		&& str_contains( $warnings[0], 'Not a slug' ) && str_contains( $warnings[1], 'not_a_slug' ) && str_contains( $warnings[2], "'text'" ) );
	check( '...and what is kept is the entries with a lower-case slug for a name and an array for data, in the order they were added', array_keys( $head ?? [] ) === [ 'first', 'empty', 'second-area' ]
		&& $head['first'] === [ 'value' => 1 ] && $head['empty'] === [] );
	check( '...the callback runs for the account that asks and the data is the area\'s alone', ( $head['second-area']['name'] ?? '' ) === 'Vera' );

	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
	check( 'the head is one more key of the answer, beside the notices and the tiles', $status === 200 && array_keys( $body['head'] ) === [ 'first', 'empty', 'second-area' ] && array_key_exists( 'tiles', $body ) === true );

	// Every account that opens the dashboard is asked for the areas: the callbacks decide what an account sees
	$probed = [];
	\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static function( array &$appData, array &$head ) use ( &$probed ): array {
		$probed[] = \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';
		return $head;
	}, 9 );
	ninoUser( $appData, 'nopermission@example.com', [], 'nopermission password' );
	[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
	check( 'the callbacks run for an account that holds no permission at all, and its answer has the areas', $status === 200 && $probed === [ 'nopermission@example.com' ] && array_keys( $body['head'] ?? [] ) === [ 'first', 'empty', 'second-area' ] );
	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );

	$count = count( $seen );
	$signedIn = $appData['./nino/auth/current'] ?? null;
	unset( $appData['./nino/auth/current'] );
	\Nino\Runtime::unsetSessionValue( $appData, './nino/auth/current' );
	[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
	check( 'nobody signed in is refused, and no callback is asked for the area', $status === 401 && count( $seen ) === $count );
	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );
	check( '...the account is back', is_array( $appData['./nino/auth/current'] ?? $signedIn ) === true );

	// A callback that fails must not take the dashboard down or the areas of the others away
	\Nino\Callbacks::removeCallbacks( $appData, \Nino\Modules\Dashboard\Admin::HEAD );
	$ignored = ninoWarnings();
	foreach( [
		'answers no list' 			=> static fn( array &$appData, array &$head ): string => 'broken',
		'throws' 								=> static function( array &$appData, array &$head ): array { throw new \RuntimeException( 'boom' ); },
		'takes a name that is taken' => static fn( array &$appData, array &$head ): array => [ 'good' => [ 'by' => 'second' ] ],
	] as $kind => $callback ) {
		\Nino\Callbacks::removeCallbacks( $appData, \Nino\Modules\Dashboard\Admin::HEAD );
		\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static fn( array &$appData, array &$head ): array => $head + [ 'good' => [ 'by' => 'first' ] ], 4 );
		\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, $callback, 5 );
		\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static fn( array &$appData, array &$head ): array => $head + [ 'last' => [ 'by' => 'third' ] ], 6 );
		ninoWarnings();
		[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
		$warnings = ninoWarnings();
		check( 'a callback that '. $kind. ' is named in one warning, the dashboard answers 200 with the areas of the others and the rest of its answer',
			$status === 200 && count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard head' ) && ( $body['head']['good'] ?? null ) === [ 'by' => 'first' ]
			&& ( $body['head']['last'] ?? null ) === [ 'by' => 'third' ] && array_key_exists( 'tiles', $body ) === true );
	}
	\Nino\Callbacks::removeCallbacks( $appData, \Nino\Modules\Dashboard\Admin::HEAD );

	// ...but one that ends the request with Runtime::fail() ends it, and does not lose its areas
	\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static function( array &$appData, array &$head ): array { \Nino\Runtime::fail( 'ends the request' ); }, 5 );
	$failure = null;
	ninoErrors( static function() use ( &$appData ): void { callAdminPost( $appData, 'dashboard/summary' ); }, $failure );
	check( 'a callback that ends the request with Runtime::fail() is not one that is named in a warning: the Failure comes through', $failure instanceof \Nino\Failure );
	\Nino\Callbacks::removeCallbacks( $appData, \Nino\Modules\Dashboard\Admin::HEAD );
}

/** What of Operations an answer holds: the keys the views Operations draws from */
function operationsKeys( array $body ): array {
	return array_values( array_intersect( [ 'tiles', 'notices', 'elements', 'recentActivity' ], array_keys( $body ) ) );
}

/** The names of the views an answer lists, in the order of its tabs */
function viewNames( array $body ): array {
	return array_column( $body['views'] ?? [], 'name' );
}

/**
 *	The dashboard has views: Operations is the kernel's and an account that runs the website has it; a feature gives a first one in a callback of
 *	\Nino\Modules\Dashboard\Admin::VIEWS. An account that has no right to run the website has Operations only where it has no view of a feature, and is
 *	sent none of its data where it has one: the server leaves it out, not the browser
 */
function pinDashboardViews( array &$appData ): void {

	$views = \Nino\Modules\Dashboard\Admin::VIEWS;
	check( 'the callback features answer to give a view is named /nino/admin/dashboard/views', $views === '/nino/admin/dashboard/views' );

	// The accounts: full access, an Editor, and an Editor that holds the right of one screen of the structure
	$structure = '';
	foreach( \Nino\Admin\Admin::allPanels( $appData ) as $panel )
		if( $structure === '' && $panel['group'] === 'structure' && $panel['perm'] !== '' )
			$structure = $panel['perm'];
	check( 'the kernel has a screen of the structure that asks a right, for the Editor that has it', $structure !== '' );

	\Nino\Auth::insertUser( $appData, 'vall@example.com', 'vall password', [ '/*' ] );
	\Nino\Auth::insertUser( $appData, 'vplain@example.com', 'vplain password', [], 'editor' );
	\Nino\Auth::insertUser( $appData, 'vfeature@example.com', 'vfeature password', [], 'editor' );
	\Nino\Auth::insertUser( $appData, 'vstructure@example.com', 'vstructure password', [ $structure ], 'editor' );
	// ...and Editors whose only right is the one of a screen of the group system: the backups, and the settings of a feature
	\Nino\Auth::insertUser( $appData, 'vbackup@example.com', 'vbackup password', [ \Nino\Modules\Backups\Admin::MANAGE_PERM ], 'editor' );
	\Nino\Auth::insertUser( $appData, 'vsettings@example.com', 'vsettings password', [ \Nino\Modules\Features\Admin::MANAGE_PERM ], 'editor' );
	$passwords = [ 'vall' => 'vall password', 'vplain' => 'vplain password', 'vfeature' => 'vfeature password', 'vstructure' => 'vstructure password', 'vbackup' => 'vbackup password', 'vsettings' => 'vsettings password' ];

	$ask = static function( string $who ) use ( &$appData, $passwords ): array {
		\Nino\Auth::loginUser( $appData, $who. '@example.com', $passwords[$who] );
		[ $status, $body ] = callAdminPost( $appData, 'dashboard/summary' );
		return $status === 200 ? $body : [];
	};

	// A feature's callback decides which account has its page: it answers nothing for the account that has none
	$gives = [ 'vall', 'vfeature', 'vstructure', 'vbackup', 'vsettings' ];
	$given = [];
	$callback = static function( array &$appData, array &$handed ) use ( &$gives, &$given ): array {
		$given[] = array_keys( $handed );
		$who = explode( '@', \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '' )[0];
		return in_array( $who, $gives, true ) === true ? $handed + [ 'hello' => [ 'label' => '/hello/view', 'data' => [ 'for' => $who ] ] ] : $handed;
	};

	// No view of a feature: Operations alone, for every account, with the data it has had
	foreach( array_keys( $passwords ) as $who ) {
		$body = $ask( $who );
		check( 'with no view of a feature '. $who. ' has Operations alone, under the name betrieb', viewNames( $body ) === [ 'betrieb' ] && array_key_exists( 'viewData', $body ) === false
			&& ( $body['views'][0]['label'] ?? '' ) === '/_admin/dashboard/view/operations' );
		check( '...and the data of it: tiles, notices, the types and the activity as the account may see them', array_diff( [ 'tiles', 'notices', 'elements' ], operationsKeys( $body ) ) === [] );
	}
	check( '...the Editor sees the tiles it may see, not those of the structure', in_array( 'routes', array_column( $ask( 'vplain' )['tiles'] ?? [], 'panel' ), true ) === false && in_array( 'routes', array_column( $ask( 'vall' )['tiles'] ?? [], 'panel' ), true ) === true );

	\Nino\Callbacks::registerCallback( $appData, $views, $callback );

	$body = $ask( 'vall' );
	check( 'an account that runs the website has the view of the feature first and Operations after it', viewNames( $body ) === [ 'hello', 'betrieb' ] && $body['views'][0]['label'] === '/hello/view'
		&& array_diff( [ 'tiles', 'notices', 'elements', 'recentActivity' ], operationsKeys( $body ) ) === [] );
	check( '...the data of the feature\'s view is sent under its name', ( $body['viewData'] ?? null ) === [ 'hello' => [ 'for' => 'vall' ] ] );

	$body = $ask( 'vfeature' );
	check( 'an Editor with a view of a feature has that view alone', viewNames( $body ) === [ 'hello' ] && ( $body['viewData'] ?? null ) === [ 'hello' => [ 'for' => 'vfeature' ] ] );
	check( '...and is sent no data of Operations at all - no tiles, notices, types or activity', operationsKeys( $body ) === [] );
	check( '...the answer holds its views, the data of its view and the head, nothing else', array_diff( array_keys( $body ), [ 'views', 'viewData', 'head' ] ) === [] );

	$body = $ask( 'vplain' );
	check( 'an Editor the callback gives nothing has Operations, filtered by its rights, as the dashboard of an Editor is', viewNames( $body ) === [ 'betrieb' ] && array_key_exists( 'viewData', $body ) === false
		&& array_diff( [ 'tiles', 'notices', 'elements' ], operationsKeys( $body ) ) === [] );

	$body = $ask( 'vstructure' );
	check( 'an Editor that holds the right of a screen of the structure has Operations behind its view', viewNames( $body ) === [ 'hello', 'betrieb' ] && array_diff( [ 'tiles', 'notices', 'elements' ], operationsKeys( $body ) ) === [] );

	foreach( [ 'vbackup' => 'a screen of the system that asks a right (the backups)', 'vsettings' => 'the settings of a feature' ] as $who => $what ) {
		$body = $ask( $who );
		check( 'an Editor whose only right is '. $what. ' has Operations behind its view', viewNames( $body ) === [ 'hello', 'betrieb' ] && array_diff( [ 'tiles', 'notices', 'elements' ], operationsKeys( $body ) ) === [] );
	}

	// The head is every account's: what stands over the views
	\Nino\Callbacks::registerCallback( $appData, \Nino\Modules\Dashboard\Admin::HEAD, static fn( array &$appData, array &$head ): array => $head + [ 'over' => [ 'x' => 1 ] ] );
	check( 'the head stays for an account that has no Operations', ( $ask( 'vfeature' )['head'] ?? null ) === [ 'over' => [ 'x' => 1 ] ] && ( $ask( 'vplain' )['head'] ?? null ) === [ 'over' => [ 'x' => 1 ] ] );
	\Nino\Callbacks::removeCallbacks( $appData, \Nino\Modules\Dashboard\Admin::HEAD );

	// A second callback: it is handed the view so far and is not given a second view - the first stays
	$handedSecond = null;
	\Nino\Callbacks::registerCallback( $appData, $views, static function( array &$appData, array &$handed ) use ( &$handedSecond ): array {
		$handedSecond = array_keys( $handed );
		return $handed + [ 'other' => [ 'label' => 'Other', 'data' => [] ] ];
	}, 6 );
	ninoWarnings();
	$body = $ask( 'vall' );
	$warnings = ninoWarnings();
	check( 'a second view of a feature is named in one warning and left out, the first stays', viewNames( $body ) === [ 'hello', 'betrieb' ] && array_keys( $body['viewData'] ?? [] ) === [ 'hello' ]
		&& count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard views' ) && str_contains( $warnings[0], "'other'" ) );
	check( '...the second callback is handed the view the first gave', $handedSecond === [ 'hello' ] );
	\Nino\Callbacks::removeCallbacks( $appData, $views );

	// What is no view: a name that is no slug or is Operations', no label, a label that is no text or too long or no UTF-8, data that is no array
	$wrong = [
		'a name that is no slug'			=> [ 'Not a slug', [ 'label' => 'L', 'data' => [] ] ],
		'the name of Operations'			=> [ 'betrieb', [ 'label' => 'L', 'data' => [] ] ],
		'no label'										=> [ 'fine', [ 'data' => [] ] ],
		'an empty label'							=> [ 'fine', [ 'label' => '', 'data' => [] ] ],
		'a label that is no text'			=> [ 'fine', [ 'label' => 5, 'data' => [] ] ],
		'a label that is too long'		=> [ 'fine', [ 'label' => str_repeat( 'a', \Nino\Modules\Dashboard\Admin::LABEL + 1 ), 'data' => [] ] ],
		'a label that is no UTF-8'		=> [ 'fine', [ 'label' => "\xC3\x28", 'data' => [] ] ],
		'data that is no array'				=> [ 'fine', [ 'label' => 'L', 'data' => 'text' ] ],
		'no data'											=> [ 'fine', [ 'label' => 'L' ] ],
		'no array at all'							=> [ 'fine', 'text' ],
	];
	foreach( $wrong as $kind => [ $name, $view ] ) {
		\Nino\Callbacks::registerCallback( $appData, $views, static fn( array &$appData, array &$handed ): array => [ $name => $view ] );
		ninoWarnings();
		$body = $ask( 'vfeature' );
		$warnings = ninoWarnings();
		check( 'a view with '. $kind. ' is named in one warning and left out: the account has Operations, as with no view', viewNames( $body ) === [ 'betrieb' ] && array_key_exists( 'viewData', $body ) === false
			&& count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard views' ) );
		\Nino\Callbacks::removeCallbacks( $appData, $views );
	}

	// A callback that fails must not take the Dashboard down
	foreach( [
		'answers no list'	=> static fn( array &$appData, array &$handed ): string => 'broken',
		'throws'					=> static function( array &$appData, array &$handed ): array { throw new \RuntimeException( 'boom' ); },
		'throws an Error'	=> static function( array &$appData, array &$handed ): array { throw new \TypeError( 'boom' ); },
	] as $kind => $failing ) {
		\Nino\Callbacks::registerCallback( $appData, $views, $failing, 4 );
		\Nino\Callbacks::registerCallback( $appData, $views, $callback, 6 );
		ninoWarnings();
		$body = [];
		$escaped = null;
		try {
			$body = $ask( 'vfeature' );
		} catch( \Throwable $error ) {
			$escaped = $error;
		}
		$warnings = ninoWarnings();
		check( 'a callback that '. $kind. ' does not end the request', $escaped === null );
		check( 'a callback that '. $kind. ' is named in one warning, the view of the next one is given', viewNames( $body ) === [ 'hello' ] && count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard views' ) );
		\Nino\Callbacks::removeCallbacks( $appData, $views );
	}

	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );
}

/** The login before this one is kept for the session that opens now, and stays what it was for the whole session: 0 for the first login of an account */
function pinPreviousLoginOfSession( array &$appData ): void {

	\Nino\Auth::insertUser( $appData, 'previous@example.com', 'previous password', [ '/*' ] );
	\Nino\Auth::loginUser( $appData, 'previous@example.com', 'previous password' );
	check( 'for the first login of an account the login before it is 0', \Nino\Runtime::getSessionValue( $appData, './nino/auth/previous', null ) === 0 );

	$first = \Nino\Auth::lastLogin( \Nino\Auth::getUser( $appData, 'previous@example.com' ) );
	$appData['/nino/auth/user']['previous@example.com']['lastLogin'] = $first - 5000;
	foreach( $appData['/nino/auth/user']['previous@example.com']['sessions'] ?? [] as $token => $session )
		$appData['/nino/auth/user']['previous@example.com']['sessions'][$token]['time'] = $session['time'] - 5000;
	\Nino\Auth::loginUser( $appData, 'previous@example.com', 'previous password' );
	check( 'a second login keeps the time of the one before it', \Nino\Runtime::getSessionValue( $appData, './nino/auth/previous', null ) === $first - 5000 );
	check( '...the same in the next request of the session', \Nino\Runtime::getSessionValue( $appData, './nino/auth/previous', null ) === $first - 5000 );

	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );
}

/** The lines of the activity log since a visit are counted, the minute of the visit and the sign-in of the account itself left out */
function pinLogLinesSince( array &$appData ): void {

	$count = static fn(): int => \Nino\Modules\Logs\Admin::countSince( $appData, time() - 5000, 'visits@example.com', time() );
	$before = $count();

	\Nino\Modules\Logs\Admin::record( $appData, 'other@example.com', 'Edit Something' );
	\Nino\Modules\Logs\Admin::record( $appData, 'other@example.com', 'Edit Something else' );
	check( 'two lines more are two more', $count() === $before + 2 );

	\Nino\Modules\Logs\Admin::record( $appData, 'visits@example.com', 'Login' );
	check( '...the sign-in of the account itself is the visit and is not counted', $count() === $before + 2 );
	check( 'nothing after a time that has not come yet', \Nino\Modules\Logs\Admin::countSince( $appData, time() + 7200 ) === 0 );
	check( 'the minute of the earlier visit is over: a line of that minute is not counted, one of the minute before it is', \Nino\Modules\Logs\Admin::countSince( $appData, time() ) === 0
		&& \Nino\Modules\Logs\Admin::countSince( $appData, time() - 60 ) >= 1 );

	\Nino\Modules\Logs\Admin::record( $appData, 'other@example.com', "Edit\nLogin" );
	check( 'a line with a break in it is one line', $count() === $before + 3 );
}

/** The name of an account: optional, one line of at most 60 characters, never cut and never in the log */
function pinAccountName( array &$appData ): void {

	$call = static function( string $method, array $data ) use ( &$appData ): array {
		return callUsers( $appData, $method, $data );
	};

	[ $status, $body ] = $call( 'apiCreate', [ 'mail' => 'named@example.com', 'pw' => 'named password', 'role' => '', 'name' => '  Nele <b>N</b> [[/nino/dir]]  ' ] );
	check( 'an account is created with a name, trimmed, the rest as typed', $status === 200 && $body['name'] === 'Nele <b>N</b> [[/nino/dir]]'
		&& \Nino\Auth::getUser( $appData, 'named@example.com' )['name'] === 'Nele <b>N</b> [[/nino/dir]]' );
	[ , $list ] = $call( 'apiList', [] );
	check( '...and the list says it', array_column( array_column( $list['users'], null, 'mail' ), 'name', 'mail' )['named@example.com'] === 'Nele <b>N</b> [[/nino/dir]]' );

	[ $status ] = $call( 'apiCreate', [ 'mail' => 'unnamed@example.com', 'pw' => 'unnamed password', 'role' => '' ] );
	check( 'an account without a name has no name field in its record', $status === 200 && array_key_exists( 'name', $appData['/nino/auth/user']['unnamed@example.com'] ) === false );
	[ , $list ] = $call( 'apiList', [] );
	check( '...and is listed with an empty name', array_column( array_column( $list['users'], null, 'mail' ), 'name', 'mail' )['unnamed@example.com'] === '' );
	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed@example.com', 'mail' => 'unnamed2@example.com' ] );
	check( 'an account the record of which has no name stays valid: it is saved without one, and the answer does not mention it', $status === 200 && array_key_exists( 'name', $body ) === false
		&& array_key_exists( 'name', $appData['/nino/auth/user']['unnamed2@example.com'] ) === false );

	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => 'Uli' ] );
	check( 'a save sets a name', $status === 200 && $body['name'] === 'Uli' && \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === 'Uli' );
	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'pw' => 'another password' ] );
	check( '...a save that does not mention it leaves it', $status === 200 && \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === 'Uli' );
	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => '' ] );
	check( '...and an empty one takes it away, the field with it', $status === 200 && $body['name'] === '' && array_key_exists( 'name', $appData['/nino/auth/user']['unnamed2@example.com'] ) === false );

	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => "\u{A0}\u{A0}" ] );
	check( 'a name of two no-break spaces is no name: it takes the field away', $status === 200 && $body['name'] === '' && array_key_exists( 'name', $appData['/nino/auth/user']['unnamed2@example.com'] ) === false );
	[ , $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => "\u{A0} Uli\u{2003}" ] );
	check( '...and one around a name is taken off', $body['name'] === 'Uli' );

	$sixty = str_repeat( 'ä', 60 );
	[ $status ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => $sixty ] );
	check( 'sixty characters are allowed, bytes are not counted', $status === 200 && \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === $sixty );
	[ $status, $body, $request ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => $sixty. 'x' ] );
	check( 'sixty-one are refused with 400, a code with words and the field - and nothing is cut', $status === 400 && ( $body['code'] ?? '' ) === 'users_name_long' && ( $body['field'] ?? '' ) === 'name' && ( $body['params'] ?? [] ) === [ 60 ]
		&& \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === $sixty );
	[ $status, $body ] = $call( 'apiCreate', [ 'mail' => 'toolong@example.com', 'pw' => 'toolong password', 'role' => '', 'name' => $sixty. 'x' ] );
	check( '...on creating as well, and no account is made', $status === 400 && ( $body['code'] ?? '' ) === 'users_name_long' && \Nino\Auth::getUser( $appData, 'toolong@example.com' ) === false );

	foreach( [ "Nele\0", "Ne\0le", "Ne\nle", "Ne\tle", "\x7fNele", "Ne\u{202E}le", "Ne\u{200B}le", "Ne\u{2028}le" ] as $bad ) {
		[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => $bad ] );
		check( 'a name with a control, format or line character - '. bin2hex( $bad ). ' - is refused with 400 and is not stored', $status === 400 && ( $body['code'] ?? '' ) === 'users_name_invalid'
			&& \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === $sixty );
	}
	foreach( [ [ 'a' ], 7, true ] as $bad ) {
		[ $status, $body ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => $bad ] );
		check( 'a name that is no string - '. json_encode( $bad ). ' - is refused as well', $status === 400 && ( $body['code'] ?? '' ) === 'users_name_invalid' );
	}
	[ $status ] = $call( 'apiCreate', [ 'mail' => 'ctl@example.com', 'pw' => 'ctl password', 'role' => '', 'name' => "A\nB" ] );
	check( 'creating with a control character is refused too', $status === 400 && \Nino\Auth::getUser( $appData, 'ctl@example.com' ) === false );

	// Only the account itself or a manager: a plain account cannot name another
	ninoUser( $appData, 'plainname@example.com', [], 'plainname password' );
	[ $status ] = $call( 'apiSave', [ 'username' => 'unnamed2@example.com', 'mail' => 'unnamed2@example.com', 'name' => 'Mallory' ] );
	check( 'an account without the permission cannot name another account', $status === 403 && \Nino\Auth::getUser( $appData, 'unnamed2@example.com' )['name'] === $sixty );
	[ $status, $body ] = $call( 'apiSave', [ 'username' => 'plainname@example.com', 'mail' => 'plainname@example.com', 'name' => 'Pia', 'currentPassword' => 'plainname password' ] );
	check( 'it names itself, and the session sees the name at once', $status === 200 && $body['name'] === 'Pia' && ( $appData['./nino/auth/current']['name'] ?? '' ) === 'Pia' );

	\Nino\Auth::loginUser( $appData, 'visits@example.com', 'visits password' );
}

/** The log names who did what - and never the name an account carries */
function pinAccountNameNotLogged( array &$appData ): void {

	check( 'the log line of creating and of saving an account names the address and the role, not the name',
		\Nino\Modules\Users\Admin::log( 'users/create', [ 'mail' => 'a@example.com', 'name' => 'Geheimname', 'pw' => 'x', 'role' => 'editor' ] ) === 'Create User a@example.com'
		&& \Nino\Modules\Users\Admin::log( 'users/save', [ 'username' => 'a@example.com', 'mail' => 'a@example.com', 'name' => 'Geheimname' ] ) === 'Edit User a@example.com' );

	callUsers( $appData, 'apiCreate', [ 'mail' => 'logged@example.com', 'pw' => 'logged password', 'role' => '', 'name' => 'Geheimname' ] );
	\Nino\Admin\Admin::record( $appData, 'visits@example.com', \Nino\Modules\Users\Admin::log( 'users/create', [ 'mail' => 'logged@example.com', 'name' => 'Geheimname' ] ) );
	check( 'no line of the log holds the name', array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ), static fn( string $line ): bool => str_contains( $line, 'Geheimname' ) ) === [] );
}
