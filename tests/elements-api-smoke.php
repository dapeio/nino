<?php
declare(strict_types=1);
/**
 *	Nino
 *	elements-api-smoke.php	The public functions of \Nino\Elements - read(), save(), remove(), rights(), readTypes() and readList() - in a process that loads
 *								_nino/Nino.php and never the shell of the workbench, as a feature outside the workbench calls them: every
 *								check the panel makes, each refusal with its status, sentence, code, params and field, the scoped rights
 *								of the account that is signed in, the callbacks of a write, and no notice of a writer that reaches the caller.
 *
 *	Usage: php tests/elements-api-smoke.php
 */

$root = dirname( __DIR__ );

defined( 'NINO_FEATURES_DIR' ) === true || define( 'NINO_FEATURES_DIR', $root. '/features' );
require_once $root. '/_nino/Nino.php';

const PW = 'correct horse battery staple';

$ninoChecks		= 0;
$ninoFailures	= 0;
$ninoStarted	= microtime( true );

function check( string $label, bool $condition ): void {

	$GLOBALS['ninoChecks']++;

	if( $condition === true ) {
		echo "  ok  - $label\n";
		return;
	}

	$GLOBALS['ninoFailures']++;
	echo "FAIL  - $label\n";
}

/** a refusal as the functions answer it, every key */
function refusal( int $status, string $error, string $code, array $params = [], string $field = '', array $fields = [] ): array {
	return [ 'ok' => false, 'status' => $status, 'error' => $error, 'code' => $code, 'params' => $params, 'field' => $field, 'fields' => $fields ];
}

/** one account is signed in, and nobody for ''. What the sign-in itself says to the error handler is the account's, not a function's: left out of $leaked */
function signIn( array &$app, string $local ): void {

	$seen = count( $GLOBALS['leaked'] );

	\Nino\Auth::logoutUser( $app );

	if( $local !== '' && \Nino\Auth::loginUser( $app, $local. '@example.com', PW ) === false )
		throw new \RuntimeException( 'sign in failed for '. $local );

	array_splice( $GLOBALS['leaked'], $seen );
}

function veto( array &$appData, mixed &$data ): bool {
	return false;
}

function refuseOne( array &$appData, mixed &$data ): bool {
	return \Nino\Elements::refuse( $appData, 'title', 'the title is taken', 'news_title_taken' );
}

function refuseTwo( array &$appData, mixed &$data ): bool {
	\Nino\Elements::refuse( $appData, 'title', 'one', 'some_code' );
	return \Nino\Elements::refuse( $appData, 'nofield', 'general sentence', '' );
}

function refuseNamed( array &$appData, mixed &$data ): bool {
	\Nino\Elements::refuse( $appData, 'title', 'first sentence', '' );
	return \Nino\Elements::refuse( $appData, 'count', 'second sentence', '' );
}

function refuseGuard( array &$appData, mixed &$data ): bool {
	return false;
}

function noticing( array &$appData, mixed &$data ): void {
	trigger_error( 'a callback that talks', E_USER_NOTICE );
}

/** A listener that says why it refuses in a notice of its own */
function listening( array &$appData, mixed &$data ): bool {
	trigger_error( 'the listener says no', E_USER_WARNING );
	return false;
}

/** A veto that has php's warning silenced with @, as code that reads a file that may be missing does */
function silenced( array &$appData, mixed &$data ): bool {
	@file_get_contents( '/nonexistent-directory/never.json' );
	return false;
}

function warning( array &$appData, mixed &$data ): void {
	trigger_error( 'a callback that warns', E_USER_WARNING );
}

/** A veto whose notice is worded like the sentence of a writer: the sentence a callback gives is its own, whatever it says */
function sayingLocked( array &$appData, mixed &$data ): bool {
	trigger_error( 'Element type \'/news\' could not be locked for writing.', E_USER_WARNING );
	return false;
}

function sayingMissing( array &$appData, mixed &$data ): bool {
	trigger_error( 'Missing required element key \'title\' in \'/news/first\'.', E_USER_WARNING );
	return false;
}

function sayingWritten( array &$appData, mixed &$data ): bool {
	trigger_error( 'Element \'/news/first\' could not be written.', E_USER_WARNING );
	return false;
}

/** The refusal of a save that found fields changed since they were read: the seven keys and, on this refusal alone, what the fields hold in the file */
function changedRefusal( array $stored ): array {

	$names = implode( ', ', array_keys( $stored ) );

	return refusal( 409, 'changed since it was read: '. $names, 'elements_changed', [ $names ], (string) array_key_first( $stored ), array_map( static fn( string|int $key ): array => [ 'field' => (string) $key, 'error' => 'changed since it was read', 'code' => 'elements_changed' ], array_keys( $stored ) ) ) + [ 'stored' => $stored ];
}

/** A field callback that changes the value it is handed: it answers nothing, since what a callback answers replaces what the next one is handed */
function stampUpper( array &$appData, mixed &$data ): void {
	$data['cb'] = strtoupper( (string) $data['cb'] );
}

/** A field callback that moves the element it is handed to another uri */
function stampMove( array &$appData, mixed &$data ): void {
	if( $data['mv'] === 'move' )
		$data['.uri'] = $data['.uri']. '-moved';
}

/** A field callback that moves the element it is handed to the uri a global (set in $GLOBALS['moveTo']) names */
function moveElsewhere( array &$appData, mixed &$data ): void {
	$data['.uri'] = $GLOBALS['moveTo'];
}

/** Everything a project holds that a write could have changed - the type files, the logs, the texts, the config - and nothing of the locks, which a lock leaves behind as empty files */
function projectBytes( string $sandbox ): string {

	$hash = [];

	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $sandbox, \FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true && str_contains( $file->getPathname(), '/.locks/' ) === false )
			$hash[ substr( $file->getPathname(), strlen( $sandbox ) ) ] = md5_file( $file->getPathname() );

	ksort( $hash );

	return json_encode( $hash, JSON_THROW_ON_ERROR );
}

/** A callback of the update of the type that writes a field nobody sent, where $stampBump says so */
function stampBump( array &$appData, mixed &$data ): void {

	if( ( $GLOBALS['stampBump'] ?? false ) === true )
		$data['*'][ basename( (string) \Nino\Elements::writing( $appData )['uri'] ) ]['count'] = 99;
}

function stampCommitted( array &$appData, mixed &$data ): void {
	$GLOBALS['stampCommitted'] = ( $GLOBALS['stampCommitted'] ?? 0 ) + 1;
}

/** An app data as another request finds it: what this one read of the elements and of the type files is not in it */
function stampWindow( array $app ): array {

	unset( $app['./nino/elements/cache'], $app['./nino/filesystem/cache'] );

	return $app;
}

/** Puts a directory in the place of the type file while the write that is called for runs: the write is then refused by the file system whoever the process is */
function swapTypeFile( array &$appData, mixed &$data ): void {

	$file = $GLOBALS['swapFile'];

	if( is_file( $file ) === true ) {
		unlink( $file );
		mkdir( $file );
	}
}

/** What a call answers and the notices it raised, caught here so that none reaches the handler of the suite */
function caught( callable $call ): array {

	$notices = [];
	set_error_handler( static function( int $errno, string $errstr ) use ( &$notices ): bool { $notices[] = $errstr; return true; } );

	try {
		$result = $call();
	}
	finally {
		restore_error_handler();
	}

	return [ $result, $notices ];
}

/** The app data of a second process on the sandbox of the suite: another request, with nothing of what this one read */
function peerApp( string $sandbox ): array {

	$app = [ './nino/uid' => $sandbox, './nino/test/dir' => $sandbox ];
	\Nino\AppData::prepare( $app );

	$app['./nino/filesystem/path']				= $sandbox;
	$app['./nino/filesystem/configpath']	= $sandbox. '/private';
	$app['./nino/filesystem/contentpath']	= $sandbox. '/private';
	$app['./nino/filesystem/publicpath']	= $sandbox. '/public';
	$app['./nino/locales/current']				= 'de_DE';
	$app['/nino/locales/native']					= 'de_DE';
	$app['/nino/locales/available']				= [ 'de_DE', 'en_US' ];
	$app['/nino/dir']											= '';
	$app['/nino/modules']									= [];
	$app['/nino/install/texts']						= \Nino\VERSION;

	return $app;
}

/** Whether a process waits for the lock of a path of the sandbox: /proc/locks lists a waiter with "->" on the inode of its lock file */
function lockWaits( array &$app, string $virtual ): bool {

	clearstatcache();
	$inode = @fileinode( \Nino\Filesystem::path( $app, '/data' ). '/.locks/'. sha1( \Nino\Filesystem::lockKey( $app, $virtual ) ). '.lock' );

	if( $inode === false )
		return false;

	foreach( file( '/proc/locks' ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/:'. $inode. ' /', $line ) === 1 )
			return true;

	return false;
}

/** A second process: php elements-api-smoke.php peer <mode> <sandbox> <json>. Start it, then end it for what it printed */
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

// The second process of a race. 'save' is a save() of a feature with nobody signed in; 'hold' takes the lock of a type file, says so by the
// file it is given, waits for the file that says go and then, where asked, empties an image field and deletes its file under that lock
if( ( $argv[1] ?? '' ) === 'peer' ) {

	[ , , $mode, $sandbox, $json ] = $argv;
	$args	= json_decode( $json, true );
	$peer	= peerApp( $sandbox );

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

		if( isset( $args['clear'] ) === true ) {
			$name = (string) ( \Nino\Elements::getElement( $peer, '/'. $args['type']. '/'. $args['uri'], '*' )[ $args['clear'] ] ?? '' );
			$written = \Nino\Elements::updateElement( $peer, '/'. $args['type']. '/'. $args['uri'], [ $args['clear'] => '' ], 'de_DE' );
			\Nino\Images::delete( $peer, $name );
			echo is_array( $written ) === true ? 'cleared' : 'not cleared';
		}

		\Nino\Filesystem::unlockFile( $peer, $file );
	}

	exit( 0 );
}

// ---------------------------------------------------------------------------------------------------------------------------------
// the project
// ---------------------------------------------------------------------------------------------------------------------------------

check( 'the shell of the workbench is not loaded', class_exists( '\Nino\Admin\Admin', false ) === false );

do {
	$sandbox = sys_get_temp_dir(). '/nino-elements-api-smoke-'. bin2hex( random_bytes( 6 ) );
} while( @mkdir( $sandbox, 0755, true ) === false && is_dir( $sandbox ) === true );

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = [];

$app = [ './nino/uid' => $sandbox, './nino/test/dir' => $sandbox ];
\Nino\AppData::prepare( $app );

$app['./nino/filesystem/path']				= $sandbox;
$app['./nino/filesystem/configpath']	= $sandbox. '/private';
$app['./nino/filesystem/contentpath']	= $sandbox. '/private';
$app['./nino/filesystem/publicpath']	= $sandbox. '/public';
$app['./nino/locales/current']				= 'de_DE';
$app['/nino/locales/native']					= 'de_DE';
$app['/nino/locales/available']				= [ 'de_DE', 'en_US' ];
$app['/nino/dir']											= '';
$app['/nino/modules']									= [];
$app['/nino/install/completed']				= true;
$app['/nino/install/texts']						= \Nino\VERSION;
$app['/nino/auth/user']								= [];
$app['/nino/auth/roles']							= [];

\Nino\AppData::writeContentData( $app, [ '/nino/install/completed', '/nino/install/texts', '/nino/modules' ] );

// admin: every right. door: the door of the panel alone - not described in detail, so every action. described: the door and one field of one
// type - described in detail, so nothing else. blanket: the door and the blanket over the elements - not described in detail either
foreach( [
	'admin'			=> [ '/*' ],
	'door'			=> [ '/_admin/elements/manage' ],
	'described'	=> [ '/_admin/elements/manage', '/_admin/elements/news/update/title' ],
	'blanket'		=> [ '/_admin/elements/manage', '/_admin/elements/*' ],
	'onetype'		=> [ '/_admin/elements/manage', '/_admin/elements/news/*' ],
	'stamper'		=> [ '/_admin/elements/manage', '/_admin/elements/stamp/update/title' ],
	'inserter'	=> [ '/_admin/elements/manage', '/_admin/elements/shots/insert' ],
	'deleter'		=> [ '/_admin/elements/manage', '/_admin/elements/shots/delete' ],
] as $local => $perms )
	\Nino\Auth::insertUser( $app, $local. '@example.com', PW, $perms );

$model = [
	'title'		=> [ 'type' => 'string', 'required' => true ],
	'body'		=> [ 'type' => 'string', 'locale' => true ],
	'count'		=> [ 'type' => 'integer' ],
	'flag'		=> [ 'type' => 'boolean' ],
	'kind'		=> [ 'type' => 'string', 'whitelist' => [ 'a', 'b' ] ],
	'ref'			=> [ 'type' => 'element', 'elementType' => 'news' ],
	'refs'		=> [ 'type' => 'element', 'elementType' => 'news', 'multiple' => 2 ],
	'pic'			=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'html'		=> [ 'type' => 'string', 'html' => true ],
	'guarded'	=> [ 'type' => 'string', 'callbacks' => [ '/probe/guard' ] ],
];

\Nino\Elements::insertElementType( $app, '/news', $model );
\Nino\Elements::insertElementType( $app, '/gallery', [ 'title' => [ 'type' => 'string' ] ], true );
\Nino\Elements::insertElement( $app, '/news/first', [ 'title' => 'First', 'body' => 'Erster', 'count' => 1 ], 'de_DE' );
\Nino\Elements::updateElement( $app, '/news/first', [ 'body' => 'First body' ], 'en_US' );

$typeFile = $sandbox. '/private/elements/news.php';

// What reaches this handler is a notice that a function let through
$leaked = [];
set_error_handler( static function( int $errno, string $errstr ): bool { $GLOBALS['leaked'][] = $errstr; return true; } );

signIn( $app, 'admin' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "read() - the element as a form reads it, and its refusals\n";
// ---------------------------------------------------------------------------------------------------------------------------------

$read = \Nino\Elements::read( $app, 'news', 'first' );
check( 'an element is read as the panel answers it, with ok in front', array_keys( $read ) === [ 'ok', 'global', 'locales', 'raw' ] && $read['ok'] === true );
check( '...the global fields with every field of the model, a field that holds nothing as null', $read['global'] === [ 'title' => 'First', 'count' => 1, 'flag' => null, 'kind' => null, 'ref' => null, 'refs' => null, 'pic' => null, 'html' => null, 'guarded' => null ] );
check( '...each language of the site with the fields it writes', $read['locales'] === [ 'de_DE' => [ 'body' => 'Erster' ], 'en_US' => [ 'body' => 'First body' ] ] );
check( '...and every bucket of the type file that holds it', $read['raw'] === [ '*' => [ 'title' => 'First', 'count' => 1 ], 'de_DE' => [ 'body' => 'Erster' ], 'en_US' => [ 'body' => 'First body' ] ] );

check( 'a type that is none is 404 elements_type_unknown', \Nino\Elements::read( $app, 'nope', 'first' ) === refusal( 404, 'unknown type or element', 'elements_type_unknown' ) );
check( 'an empty uri is 404 elements_uri_invalid', \Nino\Elements::read( $app, 'news', '' ) === refusal( 404, 'unknown type or element', 'elements_uri_invalid' ) );
check( 'a uri with a slash is 404 elements_uri_invalid', \Nino\Elements::read( $app, 'news', 'a/b' ) === refusal( 404, 'unknown type or element', 'elements_uri_invalid' ) );
check( 'a type that is none and an empty uri: the type is the reason, the order of the panel\'s condition', \Nino\Elements::read( $app, 'nope', '' ) === refusal( 404, 'unknown type or element', 'elements_type_unknown' ) );
check( 'an element no language of the site holds is 404 elements_unknown', \Nino\Elements::read( $app, 'news', 'ghost' ) === refusal( 404, 'element not found', 'elements_unknown' ) );
check( 'reading asks no right: an account described in detail reads', ( static function() use ( &$app ): bool { signIn( $app, 'described' ); $ok = \Nino\Elements::read( $app, 'news', 'first' )['ok'] === true; signIn( $app, 'admin' ); return $ok; } )() );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() - a write with every check of the panel\n";
// ---------------------------------------------------------------------------------------------------------------------------------

$saved = \Nino\Elements::save( $app, 'news', 'second', 'de_DE', [ 'title' => 'Second', 'body' => 'Zweiter', 'count' => 2 ], [ 'new' => true ] );
check( 'a new element is saved: ok, the element as it reads, nextUri empty for a type that names its elements', array_keys( $saved ) === [ 'ok', 'element', 'nextUri' ] && $saved['ok'] === true && $saved['nextUri'] === '' && $saved['element']['title'] === 'Second' && $saved['element']['.uri'] === '/news/second' && $saved['element']['.locale'] === 'de_DE' );
check( '...and it is in the type file', ( \Nino\Elements::getElement( $app, '/news/second', 'de_DE' )['body'] ?? null ) === 'Zweiter' );

$saved = \Nino\Elements::save( $app, 'news', 'second', 'de_DE', [ 'title' => 'Second changed', 'count' => 3 ] );
check( 'an update writes the keys it names alone', $saved['ok'] === true && $saved['element']['title'] === 'Second changed' && $saved['element']['count'] === 3 && $saved['element']['body'] === 'Zweiter' );

$saved = \Nino\Elements::save( $app, 'news', 'second', 'en_US', [ 'body' => 'Second body' ] );
check( 'a language field is written in its language alone', $saved['ok'] === true && ( \Nino\Elements::getElement( $app, '/news/second', 'en_US' )['body'] ?? null ) === 'Second body' && ( \Nino\Elements::getElement( $app, '/news/second', 'de_DE' )['body'] ?? null ) === 'Zweiter' );

$numbered = \Nino\Elements::save( $app, 'gallery', '', 'de_DE', [ 'title' => 'One' ], [ 'new' => true ] );
check( 'an insert into a numbered type needs no uri: the kernel assigns it and says the number that is next', $numbered['ok'] === true && $numbered['element']['.uri'] === '/gallery/'. \Nino\Elements::autoincrementUri( 1 ) && $numbered['nextUri'] === \Nino\Elements::autoincrementUri( 2 ) );
check( '...an update of a numbered type names its element like any other', \Nino\Elements::save( $app, 'gallery', '', 'de_DE', [ 'title' => 'x' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );

$saved = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'html' => '<script>x</script><b>y</b><p onclick="z">p</p>' ] );
check( 'the html of a field with html is sanitised before it is written', $saved['ok'] === true && ( \Nino\Elements::getElement( $app, '/news/first', 'de_DE' )['html'] ?? null ) === 'y p' );

$saved = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [] );
check( 'a save with no field writes nothing new and is ok', $saved['ok'] === true );

$saved = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'pic' => '' ] );
check( 'an image field may be emptied', $saved['ok'] === true );

check( 'an image field set to a name it does not hold is refused: elements_image_upload with the field and the param', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'pic' => 'elements/news/x.png' ] ) === refusal( 400, 'an image is set by uploading it: pic', 'elements_image_upload', [ 'pic' ], 'pic' ) );
check( '...and nothing is written of it', ( \Nino\Elements::getElement( $app, '/news/first', 'de_DE' )['pic'] ?? '' ) === '' );

// The checks of the panel, in the order of the panel's condition
check( 'a type that is none: 400 elements_type_unknown', \Nino\Elements::save( $app, 'nope', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_type_unknown' ) );
check( 'an empty uri of an update: elements_uri_invalid', \Nino\Elements::save( $app, 'news', '', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( 'an empty uri of an insert into a type that names its elements: elements_uri_invalid', \Nino\Elements::save( $app, 'news', '', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( 'a uri with a slash: elements_uri_invalid', \Nino\Elements::save( $app, 'news', 'a/b', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( 'a new uri that is no slug: elements_uri_invalid', \Nino\Elements::save( $app, 'news', 'Bad uri!', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( 'a uri that is no slug is no refusal of an update: reading and updating never re-validate a name written by hand', \Nino\Elements::save( $app, 'news', 'Bad uri!', 'de_DE', [ 'title' => 'X' ] ) === refusal( 404, 'Element \'/news/Bad uri!\' does not exist.', 'elements_unknown' ) );
check( 'a locale the site does not serve: elements_locale_invalid', \Nino\Elements::save( $app, 'news', 'first', 'fr_FR', [ 'title' => 'X' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_locale_invalid' ) );
check( 'no locale: elements_locale_invalid', \Nino\Elements::save( $app, 'news', 'first', '', [ 'title' => 'X' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_locale_invalid' ) );
check( 'a request with three mistakes is refused for the type: type, then uri, then locale', \Nino\Elements::save( $app, 'nope', '', 'fr_FR', [] ) === refusal( 400, 'invalid type, uri or locale', 'elements_type_unknown' ) );
check( '...with the uri and the locale wrong, for the uri', \Nino\Elements::save( $app, 'news', 'a/b', 'fr_FR', [] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( 'a type that is none is refused before any right is asked', ( static function() use ( &$app ): bool { signIn( $app, 'described' ); $r = \Nino\Elements::save( $app, 'nope', 'x', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ); signIn( $app, 'admin' ); return $r === refusal( 400, 'invalid type, uri or locale', 'elements_type_unknown' ); } )() );

check( 'a value of the wrong type: elements_wrong_type with the key as param and field', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'count' => 'abc' ] ) === refusal( 400, 'Wrong var type \'count\' in \'/news/first\'. \'integer\' required, \'string\' given.', 'elements_wrong_type', [ 'count' ], 'count' ) );
check( 'a required key that is missing: elements_missing_key', \Nino\Elements::save( $app, 'news', 'third', 'de_DE', [ 'body' => 'x' ], [ 'new' => true ] ) === refusal( 400, 'Missing required element key \'title\' in \'/news/third\'.', 'elements_missing_key', [ 'title' ], 'title' ) );
check( 'a required key that is emptied: elements_missing_key', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => '' ] ) === refusal( 400, 'Missing required element key \'title\' in \'/news/first\'.', 'elements_missing_key', [ 'title' ], 'title' ) );
check( 'a value that is not on the whitelist: elements_value_refused', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'kind' => 'z' ] ) === refusal( 400, 'Element value \'kind\' is not whitelisted.', 'elements_value_refused', [ 'kind' ], 'kind' ) );
check( 'a reference into another type: elements_reference', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'ref' => '/other/x' ] ) === refusal( 400, 'Element reference \'ref\' in \'/news/first\' must point into \'news\', got \'/other/x\'.', 'elements_reference', [ 'ref' ], 'ref' ) );
check( 'a list that names one element twice: elements_reference', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'refs' => [ '/news/first', '/news/first' ] ] ) === refusal( 400, 'Element reference \'refs\' in \'/news/first\' lists \'/news/first\' twice.', 'elements_reference', [ 'refs' ], 'refs' ) );
check( 'a list of more entries than the field takes: elements_reference', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'refs' => [ '/news/a', '/news/b', '/news/c' ] ] ) === refusal( 400, 'Element reference \'refs\' in \'/news/first\' holds 3 entries, at most 2 allowed.', 'elements_reference', [ 'refs' ], 'refs' ) );
check( 'an element made twice: elements_exists', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'Element \'/news/first\' already exists.', 'elements_exists' ) );
check( 'an element that is none updated: elements_unknown', \Nino\Elements::save( $app, 'news', 'ghost', 'de_DE', [ 'title' => 'X' ] ) === refusal( 404, 'Element \'/news/ghost\' does not exist.', 'elements_unknown' ) );
check( 'whether the element exists is decided before its values: an update of an element that is none with a value of the wrong type is elements_unknown', \Nino\Elements::save( $app, 'news', 'ghost', 'de_DE', [ 'count' => 'abc' ] ) === refusal( 404, 'Element \'/news/ghost\' does not exist.', 'elements_unknown' ) );
check( '...an insert of an element that exists with a required key missing is elements_exists', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'count' => 2 ], [ 'new' => true ] ) === refusal( 400, 'Element \'/news/first\' already exists.', 'elements_exists' ) );
check( 'the values are judged field by field in the order of the model: title (required, missing) is before count (wrong type)', \Nino\Elements::save( $app, 'news', 'orderly', 'de_DE', [ 'count' => 'abc' ], [ 'new' => true ] ) === refusal( 400, 'Missing required element key \'title\' in \'/news/orderly\'.', 'elements_missing_key', [ 'title' ], 'title' ) );
check( '...and a wrong type of title is before a value off the whitelist of kind', \Nino\Elements::save( $app, 'news', 'orderly', 'de_DE', [ 'title' => 5, 'kind' => 'z' ], [ 'new' => true ] ) === refusal( 400, 'Wrong var type \'title\' in \'/news/orderly\'. \'string\' required, \'integer\' given.', 'elements_wrong_type', [ 'title' ], 'title' ) );
check( 'a field the model does not have is left out, as the kernel leaves it', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'zzz' => 'x' ] )['ok'] === true );
check( 'fields with integer keys are no refusal of a right and no crash', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 0 => 'x' ] )['ok'] === true );
check( 'a save refused for a value writes none of the others: the file is as it was', ( static function() use ( &$app, $typeFile ): bool {
	$before = (string) file_get_contents( $typeFile );
	$r = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'Changed', 'count' => 'abc' ] );
	return $r['ok'] === false && (string) file_get_contents( $typeFile ) === $before;
} )() );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() - the callbacks of a write\n";
// ---------------------------------------------------------------------------------------------------------------------------------

\Nino\Callbacks::registerCallback( $app, '/probe/guard', 'refuseGuard' );

check( 'a field callback that says no is a veto with a notice of the kernel: 400 elements_vetoed with that sentence', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'guarded' => 'x' ] ) === refusal( 400, 'Callback \'/probe/guard\' returns an error.', 'elements_vetoed' ) );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'veto' );
check( 'a veto of the update callback that names nothing: 400 \'save failed\' elements_vetoed', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'save failed', 'elements_vetoed' ) );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'refuseOne' );
check( 'Elements::refuse() with one sentence: the sentence, its own code, the field, and the list of fields', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'the title is taken', 'news_title_taken', [], 'title', [ [ 'field' => 'title', 'error' => 'the title is taken', 'code' => 'news_title_taken' ] ] ) );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'refuseTwo' );
check( 'two sentences, one for a field and one for none: the general one is the sentence, no code (two sentences have none), the field of the first named', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'general sentence', '', [], 'title', [ [ 'field' => 'title', 'error' => 'one', 'code' => 'some_code' ] ] ) );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'refuseNamed' );
check( 'two sentences that both name a field: the first is the sentence and the field, both are listed in their order', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'first sentence', '', [], 'title', [ [ 'field' => 'title', 'error' => 'first sentence', 'code' => '' ], [ 'field' => 'count', 'error' => 'second sentence', 'code' => '' ] ] ) );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'noticing' );
$before = count( $leaked );
$saved = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'Noticed' ] );
check( 'a callback that raises a notice of its own is caught like the notices of the writer: the save goes through and the caller sees none', $saved['ok'] === true && count( $leaked ) === $before );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

// The code of a refusal comes from what the writer found itself; the notice of a callback is a sentence and no code, whatever it says
foreach( [ 'sayingLocked' => 'Element type \'/news\' could not be locked for writing.', 'sayingMissing' => 'Missing required element key \'title\' in \'/news/first\'.', 'sayingWritten' => 'Element \'/news/first\' could not be written.' ] as $callback => $sentence ) {
	\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', $callback );
	check( 'a veto of the update callback that says "'. $sentence. '": 400 elements_vetoed with that sentence', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, $sentence, 'elements_vetoed' ) );
	unset( $app['./nino/callbacks']['/nino/elements/news/update'] );

	\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/news', $callback );
	check( '...the veto of the delete callback: 409 elements_vetoed with that sentence, and the element stays', \Nino\Elements::remove( $app, 'news', 'first' ) === refusal( 409, $sentence, 'elements_vetoed' ) && \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) !== false );
	unset( $app['./nino/callbacks']['/nino/elements/delete/news'] );
}

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() and remove() - the scoped rights of the account that is signed in\n";
// ---------------------------------------------------------------------------------------------------------------------------------

signIn( $app, 'described' );
check( 'an account described in detail, with no right to insert: 403 elements_insert_not_allowed', \Nino\Elements::save( $app, 'news', 'fourth', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 403, 'not allowed to add elements of this type', 'elements_insert_not_allowed' ) );
check( '...the right to insert is asked before the fields', \Nino\Elements::save( $app, 'news', 'fourth', 'de_DE', [ 'count' => 5 ], [ 'new' => true ] ) === refusal( 403, 'not allowed to add elements of this type', 'elements_insert_not_allowed' ) );
check( '...a field it may not change: 403 elements_fields_not_allowed with the field as param and field', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X', 'count' => 2 ] ) === refusal( 403, 'not allowed to change the field(s) count', 'elements_fields_not_allowed', [ 'count' ], 'count' ) );
check( '...two fields it may not change are named at once, the first is the field', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'count' => 2, 'title' => 'X', 'flag' => true ] ) === refusal( 403, 'not allowed to change the field(s) count, flag', 'elements_fields_not_allowed', [ 'count, flag' ], 'count' ) );
check( '...nothing of a refused save is written', ( \Nino\Elements::getElement( $app, '/news/first', 'de_DE' )['count'] ?? null ) === 1 );
check( '...a field it may change is saved', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'By the described' ] )['ok'] === true );
check( '...remove is refused: 403 elements_delete_not_allowed', \Nino\Elements::remove( $app, 'news', 'first' ) === refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' ) );
check( '...and the element is still there', \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) !== false );
check( '...a request with a type that is none is refused for the type, not for the right', \Nino\Elements::remove( $app, 'nope', 'first' ) === refusal( 400, 'invalid type or uri', 'elements_type_unknown' ) );

foreach( [ 'door' => 'an account that holds the door alone', 'blanket' => 'an account with the blanket over the elements', 'onetype' => 'an account with the blanket over the type', 'admin' => 'an account with every right' ] as $local => $who ) {
	signIn( $app, $local );
	$id = 'by'. $local;
	check( $who. ' may insert, change any field and delete', \Nino\Elements::save( $app, 'news', $id, 'de_DE', [ 'title' => 'T', 'count' => 5 ], [ 'new' => true ] )['ok'] === true && \Nino\Elements::save( $app, 'news', $id, 'de_DE', [ 'count' => 6 ] )['ok'] === true && \Nino\Elements::remove( $app, 'news', $id ) === [ 'ok' => true ] && \Nino\Elements::getElement( $app, '/news/'. $id, 'de_DE' ) === false );
}

signIn( $app, '' );
check( 'with no account signed in no scoped right narrows anything: the functions check what they check and the caller guards', \Nino\Elements::save( $app, 'news', 'visitor', 'de_DE', [ 'title' => 'V', 'count' => 1 ], [ 'new' => true ] )['ok'] === true && \Nino\Elements::remove( $app, 'news', 'visitor' ) === [ 'ok' => true ] );
signIn( $app, 'admin' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "remove() - the checks of the panel and what a delete takes with it\n";
// ---------------------------------------------------------------------------------------------------------------------------------

check( 'a type that is none: 400 elements_type_unknown', \Nino\Elements::remove( $app, 'nope', 'first' ) === refusal( 400, 'invalid type or uri', 'elements_type_unknown' ) );
check( 'an empty uri: 400 elements_uri_invalid', \Nino\Elements::remove( $app, 'news', '' ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );
check( 'a uri with a slash: 400 elements_uri_invalid', \Nino\Elements::remove( $app, 'news', 'a/b' ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );
check( 'an element that does not exist is deleted all the same: ok, the kernel\'s delete is idempotent', \Nino\Elements::remove( $app, 'news', 'ghost' ) === [ 'ok' => true ] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/news', 'veto' );
check( 'a veto of the delete callback: 409 \'delete vetoed\' elements_vetoed, and the element stays', \Nino\Elements::remove( $app, 'news', 'first' ) === refusal( 409, 'delete vetoed', 'elements_vetoed' ) && \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) !== false );
unset( $app['./nino/callbacks']['/nino/elements/delete/news'] );

// The pictures of the element: the file of the type's own upload goes with it, a name that lies elsewhere stays, and so does a file another element names
$images = $sandbox. '/public/images';
mkdir( $images. '/elements/news', 0755, true );
mkdir( $images. '/elsewhere', 0755, true );
foreach( [ 'elements/news/owned.10x10.png', 'elements/news/shared.10x10.png', 'elsewhere/own.png' ] as $file )
	file_put_contents( $images. '/'. $file, 'x' );
\Nino\Elements::insertElement( $app, '/news/pictured', [ 'title' => 'P', 'pic' => 'elements/news/owned.10x10.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/news/holder', [ 'title' => 'H', 'pic' => 'elements/news/shared.10x10.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/news/pictured2', [ 'title' => 'P2', 'pic' => 'elements/news/shared.10x10.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/news/pictured3', [ 'title' => 'P3', 'pic' => 'elsewhere/own.png' ], 'de_DE' );
check( 'a removed element takes the picture of its own upload with it', \Nino\Elements::remove( $app, 'news', 'pictured' ) === [ 'ok' => true ] && is_file( $images. '/elements/news/owned.10x10.png' ) === false );
check( '...not a picture another element still names', \Nino\Elements::remove( $app, 'news', 'pictured2' ) === [ 'ok' => true ] && is_file( $images. '/elements/news/shared.10x10.png' ) === true );
check( '...and not a file outside the folder of the type\'s uploads', \Nino\Elements::remove( $app, 'news', 'pictured3' ) === [ 'ok' => true ] && is_file( $images. '/elsewhere/own.png' ) === true );

$removed = \Nino\Elements::remove( $app, 'news', 'second' );
check( 'an element is removed in every language: ok, and nothing of it is left', $removed === [ 'ok' => true ] && \Nino\Elements::getElement( $app, '/news/second', 'de_DE' ) === false && \Nino\Elements::getElement( $app, '/news/second', 'en_US' ) === false && \Nino\Elements::read( $app, 'news', 'second' )['code'] === 'elements_unknown' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "rights() - what the account may do with a type\n";
// ---------------------------------------------------------------------------------------------------------------------------------

$fields = array_keys( $model );
$all = array_fill_keys( $fields, true );

signIn( $app, 'admin' );
check( 'an account with every right may everything', \Nino\Elements::rights( $app, 'news' ) === [ 'insert' => true, 'delete' => true, 'update' => $all ] );
signIn( $app, 'door' );
check( 'an account that holds the door alone is not described in detail: it may everything', \Nino\Elements::rights( $app, 'news' ) === [ 'insert' => true, 'delete' => true, 'update' => $all ] );
signIn( $app, 'blanket' );
check( 'an account with the blanket may everything', \Nino\Elements::rights( $app, 'news' ) === [ 'insert' => true, 'delete' => true, 'update' => $all ] );
signIn( $app, 'described' );
check( 'an account described in detail may what it names: one field, no insert, no delete', \Nino\Elements::rights( $app, 'news' ) === [ 'insert' => false, 'delete' => false, 'update' => array_replace( array_fill_keys( $fields, false ), [ 'title' => true ] ) ] );
check( '...and nothing of a type it does not name', \Nino\Elements::rights( $app, 'gallery' ) === [ 'insert' => false, 'delete' => false, 'update' => [ 'title' => false ] ] );
signIn( $app, '' );
check( 'with no account signed in no scoped right narrows anything', \Nino\Elements::rights( $app, 'news' ) === [ 'insert' => true, 'delete' => true, 'update' => $all ] );
signIn( $app, 'admin' );
check( 'a type that is none has nothing to allow', \Nino\Elements::rights( $app, 'nope' ) === [ 'insert' => false, 'delete' => false, 'update' => [] ] );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() and remove() - the return value of the write decides, not the notices that fall while it runs\n";
// ---------------------------------------------------------------------------------------------------------------------------------

foreach( [ 'a callback of the write that raises a warning' => [ '/nino/elements/news/update', '/nino/elements/delete/news' ], 'a hook of /nino/elements/committed that raises a warning' => [ '/nino/elements/committed', '/nino/elements/committed' ] ] as $what => [ $onSave, $onDelete ] ) {

	\Nino\Callbacks::registerCallback( $app, $onSave, 'warning' );
	$before = count( $leaked );
	$saved = \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'count' => 7 ] );
	check( 'save with '. $what. ': ok, and the element is written', $saved['ok'] === true && $saved['element']['count'] === 7 && ( \Nino\Elements::getElement( $app, '/news/first', 'de_DE' )['count'] ?? null ) === 7 && count( $leaked ) === $before );
	unset( $app['./nino/callbacks'][$onSave] );

	\Nino\Elements::insertElement( $app, '/news/warned', [ 'title' => 'W', 'pic' => 'elements/news/warned.10x10.png' ], 'de_DE' );
	file_put_contents( $images. '/elements/news/warned.10x10.png', 'x' );
	\Nino\Callbacks::registerCallback( $app, $onDelete, 'warning' );
	$removed = \Nino\Elements::remove( $app, 'news', 'warned' );
	check( 'remove with '. $what. ': ok, the element is gone in every language and its picture with it', $removed === [ 'ok' => true ] && \Nino\Elements::getElement( $app, '/news/warned', 'de_DE' ) === false && is_file( $images. '/elements/news/warned.10x10.png' ) === false && count( $leaked ) === $before );
	unset( $app['./nino/callbacks'][$onDelete] );
}
\Nino\Elements::updateElement( $app, '/news/first', [ 'count' => 1 ], 'de_DE' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() and remove() - a type file that cannot be locked or written is elements_save_failed\n";
// ---------------------------------------------------------------------------------------------------------------------------------

caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/locked', [ 'title' => [ 'type' => 'string' ] ] ); } );
\Nino\Elements::insertElement( $app, '/locked/one', [ 'title' => 'One' ], 'de_DE' );
$lockedFile = $sandbox. '/private/elements/locked.php';
$lockedWhole = (string) file_get_contents( $lockedFile );
$GLOBALS['swapFile'] = $lockedFile;

$mend = static function() use ( &$app, $lockedFile, $lockedWhole ): void {
	if( is_dir( $lockedFile ) === true )
		rmdir( $lockedFile );
	file_put_contents( $lockedFile, $lockedWhole );
	unset( $app['./nino/elements/cache'] );
};

\Nino\Callbacks::registerCallback( $app, '/nino/elements/locked/insert', 'swapTypeFile' );
check( 'save of a new element when the write fails: 400 elements_save_failed with the sentence of the kernel', \Nino\Elements::save( $app, 'locked', 'two', 'de_DE', [ 'title' => 'Two' ], [ 'new' => true ] ) === refusal( 400, 'Element \'/locked/two\' could not be written.', 'elements_save_failed' ) );
$mend();
unset( $app['./nino/callbacks']['/nino/elements/locked/insert'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/locked/update', 'swapTypeFile' );
check( 'save of an update when the write fails: 400 elements_save_failed', \Nino\Elements::save( $app, 'locked', 'one', 'de_DE', [ 'title' => 'Changed' ] ) === refusal( 400, 'Element \'/locked/one\' could not be written.', 'elements_save_failed' ) );
$mend();
unset( $app['./nino/callbacks']['/nino/elements/locked/update'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/locked', 'swapTypeFile' );
check( 'remove when the write fails: 409 elements_save_failed', \Nino\Elements::remove( $app, 'locked', 'one' ) === refusal( 409, 'Element \'/locked/one\' could not be written.', 'elements_save_failed' ) );
$mend();
unset( $app['./nino/callbacks']['/nino/elements/delete/locked'] );
check( '...and the element is there once the file is back', ( \Nino\Elements::getElement( $app, '/locked/one', 'de_DE' )['title'] ?? null ) === 'One' );

// A directory in the place of the lock file: it cannot be opened, whoever the process is
$known = glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [];
caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/locky', [ 'title' => [ 'type' => 'string' ] ] ); } );
\Nino\Elements::insertElement( $app, '/locky/one', [ 'title' => 'One' ], 'de_DE' );
$lockFiles = array_values( array_diff( glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [], $known ) );
check( 'the type file has a lock file of its own', $lockFiles !== [] );
$app['./nino/filesystem/locks'] = [];
foreach( $lockFiles as $lockFile ) {
	unlink( $lockFile );
	mkdir( $lockFile );
}
check( 'save of a new element when the type file cannot be locked: 400 elements_save_failed', \Nino\Elements::save( $app, 'locky', 'two', 'de_DE', [ 'title' => 'Two' ], [ 'new' => true ] ) === refusal( 400, 'Element type \'/locky\' could not be locked for writing.', 'elements_save_failed' ) );
check( 'save of an update when the type file cannot be locked: 400 elements_save_failed', \Nino\Elements::save( $app, 'locky', 'one', 'de_DE', [ 'title' => 'Changed' ] ) === refusal( 400, 'Element type \'/locky\' could not be locked for writing.', 'elements_save_failed' ) );
check( 'remove when the type file cannot be locked: 409 elements_save_failed', \Nino\Elements::remove( $app, 'locky', 'one' ) === refusal( 409, 'Element type \'/locky\' could not be locked for writing.', 'elements_save_failed' ) );
foreach( $lockFiles as $lockFile )
	rmdir( $lockFile );
check( '...and nothing of it was written: the element is as it was, and it can be changed once the lock can be had', ( \Nino\Elements::getElement( $app, '/locky/one', 'de_DE' )['title'] ?? null ) === 'One' && \Nino\Elements::save( $app, 'locky', 'one', 'de_DE', [ 'title' => 'Changed' ] )['ok'] === true );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() and remove() - the order of the checks and the rights, as the panel always had them\n";
// ---------------------------------------------------------------------------------------------------------------------------------

signIn( $app, 'described' );
$numberedUri = basename( (string) ( $numbered['element']['.uri'] ?? '' ) );
check( 'an element of a numbered type, an account described in detail without the right to delete: 403 elements_delete_not_allowed', $numberedUri !== '' && \Nino\Elements::remove( $app, 'gallery', $numberedUri ) === refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' ) );
check( '...and the element is still there', \Nino\Elements::getElement( $app, '/gallery/'. $numberedUri, 'de_DE' ) !== false );
check( 'a field the model does not have, from an account described in detail: 403 elements_fields_not_allowed with the field as param and field', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'nosuchfield' => 'x' ] ) === refusal( 403, 'not allowed to change the field(s) nosuchfield', 'elements_fields_not_allowed', [ 'nosuchfield' ], 'nosuchfield' ) );
check( '...beside a field it may change: the unknown one is named alone', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'Y', 'nosuchfield' => 'x' ] ) === refusal( 403, 'not allowed to change the field(s) nosuchfield', 'elements_fields_not_allowed', [ 'nosuchfield' ], 'nosuchfield' ) );
check( 'a new element in a language the site does not serve, from an account without the right to insert: the language is the reason, the code of the order of the checks', \Nino\Elements::save( $app, 'news', 'fifth', 'fr_FR', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_locale_invalid' ) );
signIn( $app, 'admin' );

caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/shots', [ 'title' => [ 'type' => 'string' ], 'cover' => [ 'type' => 'image', 'locale' => true, 'width' => 10, 'height' => 10 ] ] ); } );
\Nino\Elements::insertElement( $app, '/shots/one', [ 'title' => 'One', 'cover' => 'elements/shots/a.10x10.png' ], 'de_DE' );
check( 'an image field of a language, set by a name it does not hold: 400 elements_image_upload with the field', \Nino\Elements::save( $app, 'shots', 'one', 'de_DE', [ 'cover' => 'elements/shots/other.10x10.png' ] ) === refusal( 400, 'an image is set by uploading it: cover', 'elements_image_upload', [ 'cover' ], 'cover' ) );
check( '...the name the language holds may be saved as it is', \Nino\Elements::save( $app, 'shots', 'one', 'de_DE', [ 'cover' => 'elements/shots/a.10x10.png' ] )['ok'] === true );
check( '...in another language that holds none it is a name that is not held: refused', \Nino\Elements::save( $app, 'shots', 'one', 'en_US', [ 'cover' => 'elements/shots/a.10x10.png' ] ) === refusal( 400, 'an image is set by uploading it: cover', 'elements_image_upload', [ 'cover' ], 'cover' ) );
check( '...and the field may be emptied in its language', \Nino\Elements::save( $app, 'shots', 'one', 'de_DE', [ 'cover' => '' ] )['ok'] === true && ( \Nino\Elements::getElement( $app, '/shots/one', 'de_DE' )['cover'] ?? '' ) === '' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() and remove() - the exact rights, what stays where the element stays, and the order of the checks\n";
// ---------------------------------------------------------------------------------------------------------------------------------

signIn( $app, 'inserter' );
check( 'rights() of an account that holds exactly the insert right of a type: it may add, may not delete and changes no field', \Nino\Elements::rights( $app, 'shots' ) === [ 'insert' => true, 'delete' => false, 'update' => [ 'title' => false, 'cover' => false ] ] );
check( '...it adds an element that has no field to write', \Nino\Elements::save( $app, 'shots', 'by-inserter', 'de_DE', [], [ 'new' => true ] )['ok'] === true && \Nino\Elements::getElement( $app, '/shots/by-inserter', 'de_DE' ) !== false );
check( '...and may not delete it: 403 elements_delete_not_allowed, the element stays', \Nino\Elements::remove( $app, 'shots', 'by-inserter' ) === refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' ) && \Nino\Elements::getElement( $app, '/shots/by-inserter', 'de_DE' ) !== false );
signIn( $app, 'deleter' );
check( 'rights() of an account that holds exactly the delete right of a type: it may delete, may not add and changes no field', \Nino\Elements::rights( $app, 'shots' ) === [ 'insert' => false, 'delete' => true, 'update' => [ 'title' => false, 'cover' => false ] ] );
check( '...it may not add: 403 elements_insert_not_allowed', \Nino\Elements::save( $app, 'shots', 'by-deleter', 'de_DE', [], [ 'new' => true ] ) === refusal( 403, 'not allowed to add elements of this type', 'elements_insert_not_allowed' ) && \Nino\Elements::getElement( $app, '/shots/by-deleter', 'de_DE' ) === false );
check( '...and deletes the element the other account added', \Nino\Elements::remove( $app, 'shots', 'by-inserter' ) === [ 'ok' => true ] && \Nino\Elements::getElement( $app, '/shots/by-inserter', 'de_DE' ) === false );
signIn( $app, 'admin' );

// An element with a picture stays with its picture wherever the delete is refused or fails
caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/snaps', [ 'title' => [ 'type' => 'string' ], 'pic' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ] ] ); } );
mkdir( $images. '/elements/snaps', 0755, true );
$snapsFile = $sandbox. '/private/elements/snaps.php';
$snapPicture = $images. '/elements/snaps/one.10x10.png';
$snap = static function() use ( &$app, $snapPicture ): void {
	if( \Nino\Elements::getElement( $app, '/snaps/one', 'de_DE' ) === false )
		\Nino\Elements::insertElement( $app, '/snaps/one', [ 'title' => 'S', 'pic' => 'elements/snaps/one.10x10.png' ], 'de_DE' );
	file_put_contents( $snapPicture, 'x' );
};
$snapStands = static fn(): bool => \Nino\Elements::getElement( $app, '/snaps/one', 'de_DE' ) !== false && is_file( $snapPicture ) === true;

$snap();
\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/snaps', 'veto' );
check( 'a delete that a callback vetoes: 409 \'delete vetoed\', and the element and its picture stay', \Nino\Elements::remove( $app, 'snaps', 'one' ) === refusal( 409, 'delete vetoed', 'elements_vetoed' ) && $snapStands() === true );
unset( $app['./nino/callbacks']['/nino/elements/delete/snaps'] );

\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/snaps', 'listening' );
check( 'a delete that a listener vetoes with a notice of its own: 409, the listener\'s sentence, elements_vetoed - and the element and its picture stay', \Nino\Elements::remove( $app, 'snaps', 'one' ) === refusal( 409, 'the listener says no', 'elements_vetoed' ) && $snapStands() === true );
unset( $app['./nino/callbacks']['/nino/elements/delete/snaps'] );

$snapsWhole = (string) file_get_contents( $snapsFile );
$GLOBALS['swapFile'] = $snapsFile;
\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/snaps', 'swapTypeFile' );
$failed = \Nino\Elements::remove( $app, 'snaps', 'one' );
rmdir( $snapsFile );
file_put_contents( $snapsFile, $snapsWhole );
unset( $app['./nino/elements/cache'], $app['./nino/callbacks']['/nino/elements/delete/snaps'] );
check( 'a delete whose write fails: 409 elements_save_failed, and the element and its picture stay', $failed === refusal( 409, 'Element \'/snaps/one\' could not be written.', 'elements_save_failed' ) && $snapStands() === true );

// A hook of /nino/elements/committed that throws runs after the type file is written: the pictures that the file does not name are deleted
// all the same, the exception reaches the caller, and a picture another element names stays
$throwing = static function( array &$appData, mixed &$data ): void { throw new \RuntimeException( 'the hook throws' ); };

/** what a call throws, and nothing of what it answers */
$thrown = static function( callable $call ): ?string {
	try {
		$call();
	}
	catch( \Throwable $e ) {
		return $e->getMessage();
	}
	return null;
};

$snap();
\Nino\Callbacks::registerCallback( $app, '/nino/elements/committed', $throwing );
$exception = $thrown( static function() use ( &$app ): array { return \Nino\Elements::save( $app, 'snaps', 'one', 'de_DE', [ 'pic' => '' ] ); } );
unset( $app['./nino/callbacks']['/nino/elements/committed'], $app['./nino/elements/cache'] );
check( 'a save that empties an image field, and a committed hook that throws: the exception reaches the caller, the field is empty in the file, and the picture is gone', $exception === 'the hook throws' && str_contains( (string) file_get_contents( $snapsFile ), 'one.10x10.png' ) === false && is_file( $snapPicture ) === false );

\Nino\Elements::deleteElement( $app, '/snaps/one' );
$snap();
\Nino\Callbacks::registerCallback( $app, '/nino/elements/committed', $throwing );
$exception = $thrown( static function() use ( &$app ): array { return \Nino\Elements::remove( $app, 'snaps', 'one' ); } );
unset( $app['./nino/callbacks']['/nino/elements/committed'] );
check( 'a remove, and a committed hook that throws: the exception reaches the caller, the element is gone from the file, and its picture is gone', $exception === 'the hook throws' && str_contains( (string) file_get_contents( $snapsFile ), "'one'" ) === false && is_file( $snapPicture ) === false );
$measured = \Nino\Elements::getElement( $app, '/snaps/one', 'de_DE' );
check( '...and the next read in the same request shows the element gone', $measured === false );

$snap();
\Nino\Elements::insertElement( $app, '/snaps/two', [ 'title' => 'T', 'pic' => 'elements/snaps/one.10x10.png' ], 'de_DE' );
\Nino\Callbacks::registerCallback( $app, '/nino/elements/committed', $throwing );
$exception = $thrown( static function() use ( &$app ): array { return \Nino\Elements::remove( $app, 'snaps', 'one' ); } );
unset( $app['./nino/callbacks']['/nino/elements/committed'] );
check( 'a remove whose hook throws, of an element whose picture another element names: the picture stays', $exception === 'the hook throws' && is_file( $snapPicture ) === true );
\Nino\Elements::deleteElement( $app, '/snaps/two' );
@unlink( $snapPicture );
$snap();

// A callback of the write that reads the element fills the cache of the request with what the file holds before the write: the next
// read of the same request shows what the write left
$reading = static function( array &$appData, mixed &$data ): void { \Nino\Elements::getElement( $appData, '/snaps/one', 'de_DE' ); };
\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/snaps', $reading );
$removed = \Nino\Elements::remove( $app, 'snaps', 'one' );
unset( $app['./nino/callbacks']['/nino/elements/delete/snaps'] );
check( 'a delete callback that reads the element: after remove() the element is gone for getElement() as well', $removed === [ 'ok' => true ] && \Nino\Elements::getElement( $app, '/snaps/one', 'de_DE' ) === false );
$snap();

\Nino\Callbacks::registerCallback( $app, '/nino/elements/snaps/update', $reading );
$saved = \Nino\Elements::save( $app, 'snaps', 'one', 'de_DE', [ 'title' => 'Read before the write' ] );
unset( $app['./nino/callbacks']['/nino/elements/snaps/update'] );
check( 'an update callback that reads the element: the answer of save() and the next read hold the new value', $saved['ok'] === true && $saved['element']['title'] === 'Read before the write' && ( \Nino\Elements::getElement( $app, '/snaps/one', 'de_DE' )['title'] ?? null ) === 'Read before the write' );

signIn( $app, 'described' );
check( 'a delete by an account without the right: 403, and the element and its picture stay', \Nino\Elements::remove( $app, 'snaps', 'one' ) === refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' ) && $snapStands() === true );

// The order of the checks of remove(): the type, the uri, the right - each request has two mistakes
check( 'remove, a type that is none and an empty uri: the type', \Nino\Elements::remove( $app, 'nope', '' ) === refusal( 400, 'invalid type or uri', 'elements_type_unknown' ) );
check( '...a type that is none and no right to delete (the account is described in detail): the type', \Nino\Elements::remove( $app, 'nope', 'first' ) === refusal( 400, 'invalid type or uri', 'elements_type_unknown' ) );
check( '...an empty uri and no right to delete: the uri', \Nino\Elements::remove( $app, 'news', '' ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );
check( '...a uri with a slash and no right to delete: the uri', \Nino\Elements::remove( $app, 'news', 'a/b' ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );

// The image rule is asked after the rights of the fields
check( 'an image field set by a name, by an account that may not change the field: 403 elements_fields_not_allowed, not the image rule', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'pic' => 'elements/news/x.10x10.png' ] ) === refusal( 403, 'not allowed to change the field(s) pic', 'elements_fields_not_allowed', [ 'pic' ], 'pic' ) );
signIn( $app, 'admin' );

// A new uri begins with a letter or a digit, and the option 'new' is a boolean true and nothing that reads like one
check( 'a new uri that begins with a hyphen: elements_uri_invalid', \Nino\Elements::save( $app, 'news', '-third', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( '...one that begins with an underscore: elements_uri_invalid', \Nino\Elements::save( $app, 'news', '_third', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( '...one with a letter that is no a-z: elements_uri_invalid', \Nino\Elements::save( $app, 'news', 'dr' . "\xc3\xbc", 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
foreach( [ 'the string \'true\'' => 'true', 'the number 1' => 1, 'a list' => [ true ] ] as $what => $flag )
	check( 'the option new as '. $what. ' is no insert: an update of an element that is none, 404 elements_unknown, and nothing is made', \Nino\Elements::save( $app, 'news', 'strict-flag', 'de_DE', [ 'title' => 'X' ], [ 'new' => $flag ] ) === refusal( 404, 'Element \'/news/strict-flag\' does not exist.', 'elements_unknown' ) && \Nino\Elements::getElement( $app, '/news/strict-flag', 'de_DE' ) === false );

// php's own warning under an @ is no sentence of the write: the answer is what it is without it
\Nino\Callbacks::registerCallback( $app, '/nino/elements/news/update', 'silenced' );
check( 'a veto callback that silences a warning with @: save answers \'save failed\', not php\'s sentence with its path', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'title' => 'X' ] ) === refusal( 400, 'save failed', 'elements_vetoed' ) );
unset( $app['./nino/callbacks']['/nino/elements/news/update'] );
\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/news', 'silenced' );
check( '...and remove answers \'delete vetoed\'; the element stays', \Nino\Elements::remove( $app, 'news', 'first' ) === refusal( 409, 'delete vetoed', 'elements_vetoed' ) && \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) !== false );
unset( $app['./nino/callbacks']['/nino/elements/delete/news'] );

// The order inside the writer: the lock of the type file, then the callbacks of the fields, then the values
\Nino\Callbacks::registerCallback( $app, '/probe/guard', 'refuseGuard' );
check( 'a callback of a field that says no comes before the value of another field: elements_vetoed, not elements_wrong_type', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'guarded' => 'x', 'count' => 'abc' ] ) === refusal( 400, 'Callback \'/probe/guard\' returns an error.', 'elements_vetoed' ) );
check( '...and before a required key that is emptied', \Nino\Elements::save( $app, 'news', 'first', 'de_DE', [ 'guarded' => 'x', 'title' => '' ] ) === refusal( 400, 'Callback \'/probe/guard\' returns an error.', 'elements_vetoed' ) );
check( '...an element that is none is judged before the callbacks: elements_unknown', \Nino\Elements::save( $app, 'news', 'ghost', 'de_DE', [ 'guarded' => 'x' ] ) === refusal( 404, 'Element \'/news/ghost\' does not exist.', 'elements_unknown' ) );
unset( $app['./nino/callbacks']['/probe/guard'] );

$known = glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [];
caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/lockorder', [ 'count' => [ 'type' => 'integer' ] ] ); } );
\Nino\Elements::insertElement( $app, '/lockorder/one', [ 'count' => 1 ], 'de_DE' );
$lockFiles = array_values( array_diff( glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [], $known ) );
$app['./nino/filesystem/locks'] = [];
foreach( $lockFiles as $lockFile ) {
	unlink( $lockFile );
	mkdir( $lockFile );
}
check( 'a type file that cannot be locked comes before the value of a field: elements_save_failed, not elements_wrong_type', $lockFiles !== [] && \Nino\Elements::save( $app, 'lockorder', 'one', 'de_DE', [ 'count' => 'abc' ] ) === refusal( 400, 'Element type \'/lockorder\' could not be locked for writing.', 'elements_save_failed' ) );
check( '...an element that is none is judged before the lock: elements_unknown', \Nino\Elements::save( $app, 'lockorder', 'ghost', 'de_DE', [ 'count' => 1 ] ) === refusal( 404, 'Element \'/lockorder/ghost\' does not exist.', 'elements_unknown' ) );
foreach( $lockFiles as $lockFile )
	rmdir( $lockFile );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "the older writers refuse a uri that has no leading slash before anything is locked or written\n";
// ---------------------------------------------------------------------------------------------------------------------------------

// 'news/first' reads as the type 'news' with no slash: the hooks asked would be those of another name, and the veto of the type never asked
$asked = [];
$spy = static function( array &$appData, mixed &$data ) use ( &$asked ): bool { $asked[] = 'asked'; return false; };
foreach( [ '/nino/elements/delete/news', '/nino/elements/news/insert', '/nino/elements/news/update' ] as $hook )
	\Nino\Callbacks::registerCallback( $app, $hook, $spy );

$newsBefore = (string) file_get_contents( $typeFile );
$noSlash = "Element uri 'news/first' has no leading slash (expected '/type/slug').";

[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::deleteElement( $app, 'news/first', '*' ); } );
check( 'deleteElement() with no leading slash: false and the notice that says so, once', $result === false && $notices === [ $noSlash ] );
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElement( $app, 'news/fresh', [ 'title' => 'F' ], 'de_DE' ); } );
check( 'insertElement() with no leading slash: false and the notice, once', $result === false && $notices === [ "Element uri 'news/fresh' has no leading slash (expected '/type/slug')." ] );
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::updateElement( $app, 'news/first', [ 'title' => 'U' ], 'de_DE' ); } );
check( 'updateElement() with no leading slash: false and the notice, once', $result === false && $notices === [ $noSlash ] );
check( '...the type file is as it was byte for byte, the element is there and no veto was asked', (string) file_get_contents( $typeFile ) === $newsBefore && \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) !== false && $asked === [] );
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::deleteElement( $app, '/news/first', '*' ); } );
check( 'with the slash the veto of the type is asked and holds', $result === null && $asked === [ 'asked' ] && (string) file_get_contents( $typeFile ) === $newsBefore );
foreach( [ '/nino/elements/delete/news', '/nino/elements/news/insert', '/nino/elements/news/update' ] as $hook )
	unset( $app['./nino/callbacks'][$hook] );

// A type that is spelled otherwise than its file is spelled: a disk that does not tell the cases apart opens news.php for it, so the
// veto asked and the lock taken would be those of another spelling. The writers refuse it before they lock anything
$locksBefore = glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [];
$newsBefore = (string) file_get_contents( $typeFile );
$spelled = "Element type '/NEWS' does not exist.";
foreach( [ '/nino/elements/delete/NEWS', '/nino/elements/NEWS/insert', '/nino/elements/NEWS/update' ] as $hook )
	\Nino\Callbacks::registerCallback( $app, $hook, $spy );
$asked = [];
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::deleteElement( $app, '/NEWS/first', '*' ); } );
check( 'deleteElement() of a type spelled otherwise than its file: false and one notice', $result === false && $notices === [ $spelled ] );
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElement( $app, '/NEWS/fresh', [ 'title' => 'F' ], 'de_DE' ); } );
check( 'insertElement() of such a type: false and one notice', $result === false && $notices === [ $spelled ] );
[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::updateElement( $app, '/NEWS/first', [ 'title' => 'U' ], 'de_DE' ); } );
check( 'updateElement() of such a type: false and one notice', $result === false && $notices === [ $spelled ] );
check( '...no veto was asked, no lock file was made and the type file is as it was', $asked === [] && ( glob( $sandbox. '/private/data/.locks/*.lock' ) ?: [] ) === $locksBefore && (string) file_get_contents( $typeFile ) === $newsBefore );
foreach( [ '/nino/elements/delete/NEWS', '/nino/elements/NEWS/insert', '/nino/elements/NEWS/update' ] as $hook )
	unset( $app['./nino/callbacks'][$hook] );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "every writer refuses an address that cannot be an element: nothing is written, no hook is asked, no lock is made\n";
// ---------------------------------------------------------------------------------------------------------------------------------

// The row '*' of a type file holds what every element inherits. Measured on a type file with one element: update of '/news/*' wrote
// into the row, delete took it out, insert of '/news//slug', '/news/slug/', '/news/..' and '/news/a<NUL>b' wrote an element of that
// name, and so did save() and remove() for '*'. A new element or a move gets a name that is none of those; an element that is stored
// is changed and deleted under any name but '' and '*'
$asked = [];
$spy = static function( array &$appData, mixed &$data ) use ( &$asked ): void { $asked[] = 'asked'; };
foreach( [ '/nino/elements/delete/fresh', '/nino/elements/fresh/insert', '/nino/elements/fresh/update', '/nino/elements/committed' ] as $hook )
	\Nino\Callbacks::registerCallback( $app, $hook, $spy );

// A type file nobody has locked: a refused write that took the lock would make its lock file
file_put_contents( $sandbox. '/private/elements/fresh.php', "<?php return [ 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ '*' => [], 'one' => [ 'title' => 'One' ] ] ];\n" );
$freshLock = $sandbox. '/private/data/.locks/'. sha1( \Nino\Filesystem::lockKey( $app, '/elements/fresh.php' ) ). '.lock';
$projectBefore = projectBytes( $sandbox );
// The notice writes out what would unsettle a log line: control characters and bytes that are no UTF-8 in octal, U+0085 and U+202E as \u{85} and \u{202E}
$notAnElement = static fn( string $uri ): string => "Element uri '". ( preg_match( '//u', $uri ) === 1 ? str_replace( [ "\u{85}", "\u{202E}" ], [ '\\u{85}', '\\u{202E}' ], addcslashes( $uri, "\0..\37\177" ) ) : addcslashes( $uri, "\0..\37\177..\377" ) ). "' is no element name (expected '/type/slug').";

foreach( [ '*' => '/fresh/*', '//slug' => '/fresh//slug', 'slug/' => '/fresh/slug/', '..' => '/fresh/..', '.' => '/fresh/.', 'NUL' => "/fresh/a\0b", '../x' => '/fresh/../x', 'tab' => "/fresh/a\tb", 'LF' => "/fresh/a\nb", 'CR' => "/fresh/a\rb", 'U+202E' => "/fresh/a\u{202E}b", 'U+0085' => "/fresh/a\u{85}b", 'bytes that are no UTF-8' => "/fresh/a\xffb" ] as $name => $uri ) {

	[ $result, $notices ] = caught( static function() use ( &$app, $uri ): mixed { return \Nino\Elements::insertElement( $app, $uri, [ 'title' => 'F' ], 'de_DE' ); } );
	check( 'insertElement() of '. $name. ': false and the one notice that says it names no element', $result === false && $notices === [ $notAnElement( $uri ) ] );
}

[ , $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElement( $app, "/fresh/a\u{202E}b\u{85}c", [ 'title' => 'F' ], 'de_DE' ); } );
check( 'the notice of a name with U+202E and U+0085 holds them as \\u{202E} and \\u{85}', $notices === [ "Element uri '/fresh/a\\u{202E}b\\u{85}c' is no element name (expected '/type/slug')." ] );
[ , $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElement( $app, "/fresh/a\xffb\0", [ 'title' => 'F' ], 'de_DE' ); } );
check( 'the notice of a name of bytes that are no UTF-8 holds them in octal', $notices === [ "Element uri '/fresh/a\\377b\\000' is no element name (expected '/type/slug')." ] );

foreach( [ '/fresh/*', '/fresh/' ] as $uri ) {

	[ $result, $notices ] = caught( static function() use ( &$app, $uri ): mixed { return \Nino\Elements::updateElement( $app, $uri, [ 'title' => 'U' ], 'de_DE' ); } );
	check( 'updateElement() of \''. $uri. '\': false and the one notice', $result === false && $notices === [ $notAnElement( $uri ) ] );
	[ $result, $notices ] = caught( static function() use ( &$app, $uri ): mixed { return \Nino\Elements::deleteElement( $app, $uri, '*' ); } );
	check( 'deleteElement() of \''. $uri. '\': false and the one notice', $result === false && $notices === [ $notAnElement( $uri ) ] );
}
check( '...nothing was written anywhere (type files, logs, texts, config), no hook was asked and no lock file was made', projectBytes( $sandbox ) === $projectBefore && $asked === [] && file_exists( $freshLock ) === false );

foreach( [ '*', '', 'a/b' ] as $name ) {

	$label = $name === '' ? 'an empty name' : '\''. $name. '\'';
	check( 'save() as an update of '. $label. ': 400 elements_uri_invalid', \Nino\Elements::save( $app, 'fresh', $name, 'de_DE', [ 'title' => 'T' ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
	check( 'save() as an insert of '. $label. ': 400 elements_uri_invalid', \Nino\Elements::save( $app, 'fresh', $name, 'de_DE', [ 'title' => 'T' ], [ 'new' => true ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
	check( 'remove() of '. $label. ': 400 elements_uri_invalid', \Nino\Elements::remove( $app, 'fresh', $name ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );
}
check( '...they leave the project as it was, ask no hook and make no lock file', projectBytes( $sandbox ) === $projectBefore && $asked === [] && file_exists( $freshLock ) === false );
foreach( [ '/nino/elements/delete/fresh', '/nino/elements/fresh/insert', '/nino/elements/fresh/update', '/nino/elements/committed' ] as $hook )
	unset( $app['./nino/callbacks'][$hook] );

// An element stored by hand - or by a writer that took any name - under a name that would be refused for a new one is read, changed and
// deleted: the writers refuse '' and '*' for it and nothing else, since nobody builds a path from the name of a stored element. save()
// and remove() take one segment of the uri, so a name with a '/' stays out of their reach
$firstBefore = \Nino\Elements::getElement( $app, '/news/first', 'de_DE' );
$handNames = [ '..' => true, '.' => true, "a\0b" => true, "a\tb" => true, "a\nb" => true, '/x' => false, 'slug/' => false, 'a/b' => false, "a\u{202E}b" => true ];
$byHand = \Nino\Filesystem::getFileContent( $app, '/elements/news.php', [] );
foreach( array_keys( $handNames ) as $name )
	$byHand['*'][(string) $name] = [ 'title' => 'By hand' ];
\Nino\Filesystem::putFileContent( $app, '/elements/news.php', $byHand );
unset( $app['./nino/elements/cache'] );
$handNote = static fn( string $name ): string => addcslashes( $name, "\0..\37\177" );

foreach( $handNames as $name => $segment ) {

	$name = (string) $name;
	$uri = '/news/'. $name;
	check( 'an element stored as \''. $handNote( $name ). '\' is read', ( \Nino\Elements::getElement( $app, $uri, 'de_DE' )['title'] ?? null ) === 'By hand' );
	check( '...changed by updateElement(), in the language of the site and in another one', is_array( \Nino\Elements::updateElement( $app, $uri, [ 'title' => 'Edited' ], 'de_DE' ) ) && is_array( \Nino\Elements::updateElement( $app, $uri, [ 'body' => 'English' ], 'en_US' ) ) && \Nino\Elements::getElement( $app, $uri, 'en_US' )['body'] === 'English' );

	if( $segment === true ) {
		check( '...changed by save()', ( \Nino\Elements::save( $app, 'news', $name, 'de_DE', [ 'title' => 'Saved' ] )['ok'] ?? false ) === true && \Nino\Elements::getElement( $app, $uri, 'de_DE' )['title'] === 'Saved' );
		check( '...and deleted by remove()', ( \Nino\Elements::remove( $app, 'news', $name )['ok'] ?? false ) === true && \Nino\Elements::getElement( $app, $uri, 'de_DE' ) === false );
	}
	else {
		check( '...save() and remove() take one segment of the uri: elements_uri_invalid', \Nino\Elements::save( $app, 'news', $name, 'de_DE', [ 'title' => 'Saved' ] )['code'] === 'elements_uri_invalid' && \Nino\Elements::remove( $app, 'news', $name )['code'] === 'elements_uri_invalid' );
		check( '...and deleted by deleteElement()', \Nino\Elements::deleteElement( $app, $uri, '*' ) === true && \Nino\Elements::getElement( $app, $uri, 'de_DE' ) === false );
	}
}
check( 'the element \'first\' and the type file\'s row \'*\' are what they were', \Nino\Elements::getElement( $app, '/news/first', 'de_DE' ) === $firstBefore && array_key_exists( '*', \Nino\Filesystem::getFileContent( $app, '/elements/news.php', [] )['*'] ) === true );

// A callback that moves the element to a name that cannot be one is a refusal as well: the write is vetoed with a notice and nothing is
// moved. An element stored as '..' and left where it is by that callback is no move: its name is not judged
\Nino\Callbacks::registerCallback( $app, '/probe/moveelsewhere', 'moveElsewhere' );
caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/moving', [ 'title' => [ 'type' => 'string' ], 'mv' => [ 'type' => 'string', 'callbacks' => [ '/probe/moveelsewhere' ] ] ] ); } );
caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElement( $app, '/moving/m1', [ 'title' => 'Stays' ], 'de_DE' ); } );
$movingFile = \Nino\Filesystem::getFileContent( $app, '/elements/moving.php', [] );
$movingFile['*']['..'] = [ 'title' => 'Dots' ];
\Nino\Filesystem::putFileContent( $app, '/elements/moving.php', $movingFile );
unset( $app['./nino/elements/cache'] );
$movingBefore = projectBytes( $sandbox );
foreach( [ '/moving/*', '/moving/a/b', '/moving/..', '/moving/a'. "\0". 'b', "/moving/a\u{202E}b" ] as $target ) {
	$GLOBALS['moveTo'] = $target;
	[ $result, $notices ] = caught( static function() use ( &$app ): mixed { return \Nino\Elements::updateElement( $app, '/moving/m1', [ 'mv' => 'go' ], 'de_DE' ); } );
	check( 'a field callback that moves an element to \''. addcslashes( $target, "\0..\37\177" ). '\' is refused: false, and the type files are as they were', $result === false && count( $notices ) === 1 && str_starts_with( $notices[0], 'Callback returned an invalid element URI' ) && projectBytes( $sandbox ) === $movingBefore );
	$saved = \Nino\Elements::save( $app, 'moving', 'm1', 'de_DE', [ 'mv' => 'go' ] );
	check( '...save() answers it as a veto, 400 elements_vetoed', $saved['ok'] === false && $saved['code'] === 'elements_vetoed' && projectBytes( $sandbox ) === $movingBefore );
}
$GLOBALS['moveTo'] = '/moving/..';
check( 'a callback that leaves the element stored as \'..\' where it is lets the update through', is_array( \Nino\Elements::updateElement( $app, '/moving/..', [ 'mv' => 'go' ], 'de_DE' ) ) && \Nino\Elements::getElement( $app, '/moving/..', 'de_DE' )['mv'] === 'go' );
$GLOBALS['moveTo'] = '/moving/m1-moved';
check( 'a move to a name that can be one goes through', is_array( \Nino\Elements::updateElement( $app, '/moving/m1', [ 'mv' => 'go' ], 'de_DE' ) ) && \Nino\Elements::getElement( $app, '/moving/m1-moved', 'de_DE' ) !== false && \Nino\Elements::getElement( $app, '/moving/m1', 'de_DE' ) === false );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() - two windows: the stamp of what was read, compared under the lock of the type file\n";
// ---------------------------------------------------------------------------------------------------------------------------------

\Nino\Callbacks::registerCallback( $app, '/probe/stampcb', 'stampUpper' );
\Nino\Callbacks::registerCallback( $app, '/probe/stampmove', 'stampMove' );
\Nino\Callbacks::registerCallback( $app, '/nino/elements/stamp/update', 'stampBump' );
\Nino\Callbacks::registerCallback( $app, '/nino/elements/committed', 'stampCommitted' );

caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/stamp', [
	'title'	=> [ 'type' => 'string', 'required' => true ],
	'count'	=> [ 'type' => 'integer' ],
	'price'	=> [ 'type' => 'double' ],
	'flag'	=> [ 'type' => 'boolean' ],
	'tags'	=> [ 'type' => 'array' ],
	'str'		=> [ 'type' => 'string' ],
	'refs'	=> [ 'type' => 'element', 'elementType' => 'stamp', 'multiple' => 3 ],
	'rich'	=> [ 'type' => 'string', 'html' => true ],
	'level'	=> [ 'type' => 'integer', 'default' => 5 ],
	'note'	=> [ 'type' => 'string', 'locale' => true ],
	'cb'		=> [ 'type' => 'string', 'callbacks' => [ '/probe/stampcb' ] ],
	'mv'		=> [ 'type' => 'string', 'callbacks' => [ '/probe/stampmove' ] ],
] ); } );
$stampFile = $sandbox. '/private/elements/stamp.php';
$typeBytes = static fn(): string => (string) file_get_contents( $GLOBALS['stampFile'] );
$stampGet = static function( string $uri, string $locale ) use ( &$app ): mixed {
	$window = stampWindow( $app );
	return \Nino\Elements::getElement( $window, '/stamp/'. $uri, $locale );
};
$stampRead = static function( string $uri ) use ( &$app ): array {
	$window = stampWindow( $app );
	return \Nino\Elements::read( $window, 'stamp', $uri );
};
$stampSave = static fn( array $window, string $uri, array $fields, array $options, string $locale = 'de_DE' ): array => \Nino\Elements::save( $window, 'stamp', $uri, $locale, $fields, $options );

// Each pin has an element of its own. Two windows are two app data that each read it: what one writes is not in the cache of the other
$made = [];
foreach( [ 'e1', 'e2', 'e3', 'e4', 'e5', 'e6', 'e7' ] as $uri )
	$made[$uri] = \Nino\Elements::insertElement( $app, '/stamp/'. $uri, [ 'title' => 'T '. $uri, 'count' => 1, 'note' => 'N '. $uri ], 'de_DE' ) !== false;
check( 'the elements of the pins are there', in_array( false, $made, true ) === false );

$a = $app;
$b = $app;
$readA = \Nino\Elements::read( $a, 'stamp', 'e1' );
$readB = \Nino\Elements::read( $b, 'stamp', 'e1' );
check( 'two windows read the same element', $readA['global']['title'] === 'T e1' && $readB === $readA );

$GLOBALS['stampCommitted'] = 0;
$first = $stampSave( $a, 'e1', [ 'title' => 'By A' ], [ 'was' => [ 'title' => 'T e1' ] ] );
$afterFirst = $typeBytes();
check( 'the first window saves a field with the stamp it read: ok, the element as saved, committed fired once', $first['ok'] === true && $first['element']['title'] === 'By A' && $GLOBALS['stampCommitted'] === 1 );

$second = $stampSave( $b, 'e1', [ 'title' => 'By B' ], [ 'was' => [ 'title' => 'T e1' ] ] );
check( 'the second window saves the same field with the stamp it read: 409 elements_changed, the field named in the sentence and params, the first one\'s value as stored', $second === changedRefusal( [ 'title' => 'By A' ] ) );
check( '...the type file is as the first save left it, byte for byte, and committed did not fire', $typeBytes() === $afterFirst && $GLOBALS['stampCommitted'] === 1 );
check( '...the refusal has the seven keys of every refusal and stored besides; the answer of a save has no stored', array_keys( $second ) === [ 'ok', 'status', 'error', 'code', 'params', 'field', 'fields', 'stored' ] && array_key_exists( 'stored', $first ) === false );

$bothA = $stampSave( $a, 'e2', [ 'title' => 'A2', 'count' => 7 ], [ 'was' => [ 'title' => 'T e2', 'count' => 1 ] ] );
$bothB = \Nino\Elements::save( $b, 'stamp', 'e2', 'de_DE', [ 'count' => 8, 'note' => 'n8', 'title' => 'B2' ], [ 'was' => [ 'title' => 'T e2', 'count' => 1, 'note' => 'N e2', 'ignored' => 'x' ] ] );
check( 'two fields changed: both are named, in the order of the fields of the save, with params as one string; a field that is as it was read is not named', $bothA['ok'] === true && $bothB === changedRefusal( [ 'count' => 7, 'title' => 'A2' ] ) && ( $stampGet( 'e2', 'de_DE' )['note'] ?? null ) === 'N e2' );

// the same field of a language, and the global field from two language screens
$a = stampWindow( $app );
$b = stampWindow( $app );
$stampSave( $a, 'e3', [ 'note' => 'Notiz A' ], [ 'was' => [ 'note' => 'N e3' ] ] );
check( 'the same field of one language from two windows: 409, the value of the first window as stored', $stampSave( $b, 'e3', [ 'note' => 'Notiz B' ], [ 'was' => [ 'note' => 'N e3' ] ] ) === changedRefusal( [ 'note' => 'Notiz A' ] ) );
$stampSave( $a, 'e3', [ 'title' => 'From de' ], [ 'was' => [ 'title' => 'T e3' ] ] );
check( 'a global field saved from the screens of two languages: 409 - the stamp is of the element, not of the language', $stampSave( $b, 'e3', [ 'title' => 'From en' ], [ 'was' => [ 'title' => 'T e3' ] ], 'en_US' ) === changedRefusal( [ 'title' => 'From de' ] ) );

// what does not clash, clashes with nothing
$a = stampWindow( $app );
$b = stampWindow( $app );
$one = $stampSave( $a, 'e4', [ 'title' => 'A4' ], [ 'was' => [ 'title' => 'T e4' ] ] );
$two = $stampSave( $b, 'e4', [ 'count' => 4 ], [ 'was' => [ 'count' => 1 ] ] );
$seen = $stampGet( 'e4', 'de_DE' );
check( 'two windows write two global fields: both are stored', $one['ok'] === true && $two['ok'] === true && $seen['title'] === 'A4' && $seen['count'] === 4 );
$three = $stampSave( $a, 'e4', [ 'count' => 5 ], [ 'was' => [ 'count' => 4 ] ] );
$four = $stampSave( $b, 'e4', [ 'note' => 'B4' ], [ 'was' => [ 'note' => 'N e4' ] ] );
$seen = $stampGet( 'e4', 'de_DE' );
check( '...a global field and a field of a language: both are stored', $three['ok'] === true && $four['ok'] === true && $seen['count'] === 5 && $seen['note'] === 'B4' );
$a = stampWindow( $app );
$b = stampWindow( $app );
$five = $stampSave( $a, 'e4', [ 'note' => 'Note de' ], [ 'was' => [ 'note' => 'B4' ] ] );
$six = $stampSave( $b, 'e4', [ 'note' => 'Note en' ], [ 'was' => [ 'note' => null ] ], 'en_US' );
check( '...the same field in two languages: both are stored, the language that has no bucket yet is stamped with null', $five['ok'] === true && $six['ok'] === true && ( $stampGet( 'e4', 'en_US' )['note'] ?? null ) === 'Note en' && ( $stampGet( 'e4', 'de_DE' )['note'] ?? null ) === 'Note de' );

// force leaves the comparison out of one save, and nothing else
$a = stampWindow( $app );
$b = stampWindow( $app );
$stampSave( $a, 'e5', [ 'title' => 'A5' ], [ 'was' => [ 'title' => 'T e5' ] ] );
$GLOBALS['stampCommitted'] = 0;
$forced = $stampSave( $b, 'e5', [ 'title' => 'B5' ], [ 'was' => [ 'title' => 'T e5' ], 'force' => true ] );
check( 'a stale stamp with force: written, committed fires', $forced['ok'] === true && $forced['element']['title'] === 'B5' && $GLOBALS['stampCommitted'] === 1 );
$bare = $stampSave( stampWindow( $app ), 'e5', [ 'title' => 'C5' ], [ 'force' => true ] );
check( 'force with no stamp: written', $bare['ok'] === true && $bare['element']['title'] === 'C5' );
check( 'force leaves out the comparison and no other check: a value of the wrong type is refused', $stampSave( stampWindow( $app ), 'e5', [ 'count' => 'abc' ], [ 'was' => [ 'count' => 99 ], 'force' => true ] ) === refusal( 400, 'Wrong var type \'count\' in \'/stamp/e5\'. \'integer\' required, \'string\' given.', 'elements_wrong_type', [ 'count' ], 'count' ) );
signIn( $app, 'stamper' );
check( '...and so is a field the account may not write', $stampSave( stampWindow( $app ), 'e5', [ 'count' => 3 ], [ 'was' => [ 'count' => 99 ], 'force' => true ] ) === refusal( 403, 'not allowed to change the field(s) count', 'elements_fields_not_allowed', [ 'count' ], 'count' ) );
check( '...and an element that is none', $stampSave( stampWindow( $app ), 'nobody', [ 'title' => 'X' ], [ 'force' => true ] ) === refusal( 404, 'Element \'/stamp/nobody\' does not exist.', 'elements_unknown' ) );

// an account described for one field: the stamp of that field works, a field it may not write is refused as it was, and shows nothing
$a = stampWindow( $app );
$b = stampWindow( $app );
$stampSave( $a, 'e5', [ 'title' => 'A5b' ], [ 'was' => [ 'title' => 'C5' ] ] );
check( 'an account described for one field: the stamp of that field is compared', $stampSave( $b, 'e5', [ 'title' => 'B5b' ], [ 'was' => [ 'title' => 'C5' ] ] ) === changedRefusal( [ 'title' => 'A5b' ] ) );
$denied = $stampSave( $b, 'e5', [ 'title' => 'B5c', 'count' => 3 ], [ 'was' => [ 'title' => 'C5', 'count' => 1 ] ] );
check( '...a field it may not write is 403 as it is with no stamp, the rights are asked first, and nothing of the other field is said: no stored', $denied === refusal( 403, 'not allowed to change the field(s) count', 'elements_fields_not_allowed', [ 'count' ], 'count' ) && array_key_exists( 'stored', $denied ) === false );
signIn( $app, 'admin' );

// the element was deleted meanwhile: a write must not make a partial element of what is left
\Nino\Elements::insertElement( $app, '/stamp/gone1', [ 'title' => 'G1', 'count' => 1 ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/stamp/gone2', [ 'title' => 'G2', 'count' => 1 ], 'de_DE' );
$a = stampWindow( $app );
$b = stampWindow( $app );
\Nino\Elements::read( $a, 'stamp', 'gone1' );
\Nino\Elements::read( $a, 'stamp', 'gone2' );
\Nino\Elements::remove( $b, 'stamp', 'gone1' );
\Nino\Elements::remove( $b, 'stamp', 'gone2' );
$goneBytes = $typeBytes();
$GLOBALS['stampCommitted'] = 0;
check( 'the element was deleted by another window, this one has read it: a save with a stamp is elements_unknown', $stampSave( $a, 'gone1', [ 'count' => 3 ], [ 'was' => [ 'count' => 1 ] ] ) === refusal( 404, 'Element \'/stamp/gone1\' does not exist.', 'elements_unknown' ) );
check( '...and one with no stamp', $stampSave( $a, 'gone2', [ 'count' => 3 ], [] ) === refusal( 404, 'Element \'/stamp/gone2\' does not exist.', 'elements_unknown' ) );
check( '...nothing is made of what is left: the type file is as it was, byte for byte, no element is there and committed did not fire', $typeBytes() === $goneBytes && $stampGet( 'gone1', 'de_DE' ) === false && $stampGet( 'gone2', 'de_DE' ) === false && $GLOBALS['stampCommitted'] === 0 );

// the element was moved by a field callback of the other window's save
$a = stampWindow( $app );
$b = stampWindow( $app );
\Nino\Elements::read( $b, 'stamp', 'e6' );
$moved = $stampSave( $a, 'e6', [ 'mv' => 'move' ], [ 'was' => [ 'mv' => null ] ] );
$movedBytes = $typeBytes();
check( 'a field callback of one save moves the element', $moved['ok'] === true && $moved['element']['.uri'] === '/stamp/e6-moved' );
check( '...the other window, which has read it, is told it does not exist - with a stamp and with none - and nothing is written', $stampSave( $b, 'e6', [ 'title' => 'X' ], [ 'was' => [ 'title' => 'T e6' ] ] ) === refusal( 404, 'Element \'/stamp/e6\' does not exist.', 'elements_unknown' ) && $stampSave( $b, 'e6', [ 'title' => 'X' ], [] ) === refusal( 404, 'Element \'/stamp/e6\' does not exist.', 'elements_unknown' ) && $typeBytes() === $movedBytes );

// no false conflict: each with the stamp read() gave and nothing changed in between
$hand = \Nino\Filesystem::getFileContent( $app, '/elements/stamp.php', [] );
$hand['*']['hand']  = [ 'title' => 'Hand', 'flag' => 1, 'price' => 5.0, 'count' => '7', 'tags' => [], 'refs' => [ 1 => '/stamp/e1' ], 'rich' => 'Plain' ];
$hand['de_DE']['hand'] = [ 'note' => '' ];
$hand['*']['hand2'] = [ 'title' => 'Hand 2', 'flag' => 1 ];
$hand['*']['hand3'] = [ 'title' => 'Hand 3', 'price' => 5.0 ];
\Nino\Filesystem::putFileContent( $app, '/elements/stamp.php', $hand );
$readHand = $stampRead( 'hand' );
// what the workbench's tab holds: the bytes of the read, as json, decoded
$tab = json_decode( (string) json_encode( $readHand ), true );
check( 'an element written by hand reads as the kernel shows it: a yes of 1 is true, a double stored whole, a number as text, an empty list', $readHand['global']['flag'] === true && $readHand['global']['price'] === 5.0 && $readHand['global']['count'] === '7' && $readHand['global']['tags'] === [] && $readHand['global']['level'] === 5 && $readHand['locales']['en_US']['note'] === null );
foreach( [
	'a double stored whole (the tab holds 5)'												=> [ 'hand', 'price', 5, 6.5, 'de_DE' ],
	'a double stored whole (the tab holds 5.0)'											=> [ 'hand3', 'price', 5.0, 7.5, 'de_DE' ],
	'a yes written by hand as 1 (the read says true)'								=> [ 'hand', 'flag', $tab['global']['flag'], false, 'de_DE' ],
	'a number written by hand as text'															=> [ 'hand', 'count', $tab['global']['count'], 8, 'de_DE' ],
	'a value stored as the empty text, stamped with null'						=> [ 'hand', 'note', null, 'Da', 'de_DE' ],
	'a value that is absent, stamped with the empty text'						=> [ 'e2', 'note', '', 'Da', 'en_US' ],
	'a language that has no bucket yet, stamped with null'					=> [ 'e3', 'note', $tab['locales']['en_US']['note'], 'Da2', 'en_US' ],
	'a default value (the tab holds 5)'															=> [ 'hand', 'level', $tab['global']['level'], 6, 'de_DE' ],
	'an empty list that is stored as one, stamped with null'				=> [ 'hand', 'tags', null, [ 'a' ], 'de_DE' ],
	'a list of references with a gap in its keys'										=> [ 'hand', 'refs', $tab['global']['refs'], [ '/stamp/e1', '/stamp/e2' ], 'de_DE' ],
	'a text that is the same as it is stored'												=> [ 'hand', 'rich', 'Plain', 'Other', 'de_DE' ],
] as $what => [ $uri, $field, $was, $value, $locale ] ) {
	$answer = $stampSave( stampWindow( $app ), $uri, [ $field => $value ], [ 'was' => [ $field => $was ] ], $locale );
	check( 'no false conflict: '. $what, $answer['ok'] === true );
}
$hand2 = $stampSave( stampWindow( $app ), 'hand2', [ 'title' => 'Hand 2b' ], [ 'was' => [ 'title' => 'Hand 2' ] ] );
check( 'the stamp taken from the answer of the own save before, a yes of 1 in it: the next save of that field is no conflict', $hand2['ok'] === true && $hand2['element']['flag'] === 1 && $stampSave( stampWindow( $app ), 'hand2', [ 'flag' => false ], [ 'was' => [ 'flag' => $hand2['element']['flag'] ] ] )['ok'] === true );

// html is sanitised on save: the stamp is the stored form, which the answer gives
$typed = '<script>x</script><b>y</b>';
$html = $stampSave( stampWindow( $app ), 'e7', [ 'rich' => $typed ], [ 'was' => [ 'rich' => null ] ] );
check( 'html: the first save is no conflict, the answer holds the sanitised form', $html['ok'] === true && $html['element']['rich'] !== $typed );
check( '...the stamp of the next save is that form: no conflict; the typed form is the stamp of nobody', $stampSave( stampWindow( $app ), 'e7', [ 'rich' => '<b>z</b>' ], [ 'was' => [ 'rich' => $html['element']['rich'] ] ] )['ok'] === true && ( $stampSave( stampWindow( $app ), 'e7', [ 'rich' => 'w' ], [ 'was' => [ 'rich' => $typed ] ] )['code'] ?? '' ) === 'elements_changed' );

// a callback of a field changed the value on the first save; one of the update wrote a field nobody sent
\Nino\Elements::insertElement( $app, '/stamp/cb1', [ 'title' => 'Cb', 'count' => 1 ], 'de_DE' );
$saved = $stampSave( stampWindow( $app ), 'cb1', [ 'cb' => 'abc' ], [ 'was' => [ 'cb' => null ] ] );
check( 'a callback of a field changes the value on the first save: the answer holds the changed value', $saved['ok'] === true && $saved['element']['cb'] === 'ABC' );
check( '...the next save, stamped with the answer\'s value: ok', $stampSave( stampWindow( $app ), 'cb1', [ 'cb' => 'def' ], [ 'was' => [ 'cb' => 'ABC' ] ] )['ok'] === true );
check( '...stamped with the value that was typed: 409, the stored one named', $stampSave( stampWindow( $app ), 'cb1', [ 'cb' => 'ghi' ], [ 'was' => [ 'cb' => 'def' ] ] ) === changedRefusal( [ 'cb' => 'DEF' ] ) );

$a = stampWindow( $app );
$b = stampWindow( $app );
\Nino\Elements::read( $b, 'stamp', 'cb1' );
$GLOBALS['stampBump'] = true;
$bumped = $stampSave( $a, 'cb1', [ 'title' => 'Cb2' ], [ 'was' => [ 'title' => 'Cb' ] ] );
$GLOBALS['stampBump'] = false;
check( 'a callback of the update writes a field the save did not send', $bumped['ok'] === true && $bumped['element']['count'] === 99 );
check( '...a later save of that field with the stamp read before: 409 with what the callback wrote', $stampSave( $b, 'cb1', [ 'count' => 2 ], [ 'was' => [ 'count' => 1 ] ] ) === changedRefusal( [ 'count' => 99 ] ) );

// the shape of the options, before anything is locked
$shape = refusal( 400, 'the option was is a list of the values that were read and the option force is true or false', 'elements_stamp_invalid' );
$typeBefore = $typeBytes();
$GLOBALS['stampCommitted'] = 0;
foreach( [ 'was as a string' => [ 'was' => 'title' ], 'was as null' => [ 'was' => null ], 'force as 1' => [ 'force' => 1 ], 'force as the string true' => [ 'force' => 'true' ], 'force as null' => [ 'force' => null ], 'a good was and a force that is no boolean' => [ 'was' => [ 'title' => 'x' ], 'force' => 'yes' ] ] as $what => $options )
	check( 'the options with '. $what. ': 400 elements_stamp_invalid, nothing is written', $stampSave( stampWindow( $app ), 'e1', [ 'title' => 'Z' ], $options ) === $shape && $typeBytes() === $typeBefore && $GLOBALS['stampCommitted'] === 0 );
check( '...it is a check of the shape and comes after the type, the uri and the language', $stampSave( stampWindow( $app ), 'e1', [ 'title' => 'Z' ], [ 'was' => 'x' ], 'fr_FR' ) === refusal( 400, 'invalid type, uri or locale', 'elements_locale_invalid' ) );
$window = stampWindow( $app );
check( 'a was with a new element is ignored: the twin is elements_exists', \Nino\Elements::save( $window, 'stamp', 'e1', 'de_DE', [ 'title' => 'Twin' ], [ 'new' => true, 'was' => [ 'title' => 'nothing it was' ] ] ) === refusal( 400, 'Element \'/stamp/e1\' already exists.', 'elements_exists' ) );
check( '...and a new element with one is made', \Nino\Elements::save( $window, 'stamp', 'brandnew', 'de_DE', [ 'title' => 'New' ], [ 'new' => true, 'was' => [ 'title' => 'whatever' ] ] )['ok'] === true );

// no stamp: every caller of today, the last one wins
$a = stampWindow( $app );
$b = stampWindow( $app );
$stampSave( $a, 'e1', [ 'title' => 'Last A' ], [] );
$last = $stampSave( $b, 'e1', [ 'title' => 'Last B' ], [] );
check( 'with no stamp the two windows are as they were: the last save is stored, nobody is told', $last['ok'] === true && ( $stampGet( 'e1', 'de_DE' )['title'] ?? null ) === 'Last B' );
check( '...a field of the save without an entry in was is not compared: only the count is named, and the title is not written', $stampSave( stampWindow( $app ), 'e1', [ 'title' => 'Open', 'count' => 3 ], [ 'was' => [ 'count' => 5 ] ] ) === changedRefusal( [ 'count' => 1 ] ) && $stampGet( 'e1', 'de_DE' )['title'] === 'Last B' );
check( '...an entry of was that is no field of the save is ignored', $stampSave( stampWindow( $app ), 'e1', [ 'title' => 'Open' ], [ 'was' => [ 'note' => 'never read' ] ] )['ok'] === true );

// the stamp through the panel: what is answered goes through json and a browser and comes back as the next stamp
/** What a browser makes of a value the panel answered: json with the bytes that are no UTF-8 replaced, the keys of an object that are whole numbers ascending and first, a whole number of 2^53 or more a float */
function viaBrowser( mixed $value ): mixed {

	$value = json_decode( (string) json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE ), true );

	$walk = static function( mixed $item ) use ( &$walk ): mixed {

		if( is_int( $item ) === true && abs( $item ) >= 9007199254740992 )
			return (float) $item;

		if( is_array( $item ) === false )
			return $item;

		$item = array_map( $walk, $item );

		if( array_is_list( $item ) === true )
			return $item;

		$whole = [];
		$other = [];
		foreach( $item as $key => $entry )
			if( is_int( $key ) === true && $key >= 0 )
				$whole[$key] = $entry;
			else
				$other[$key] = $entry;
		ksort( $whole );

		return $whole + $other;
	};

	return $walk( $value );
}

$putShape = static function( string $uri, string $field, mixed $value ) use ( &$app ): void {

	$file = \Nino\Filesystem::getFileContent( $app, '/elements/stamp.php', [] );
	$file['*'][$uri] = [ 'title' => 'Shape' ] + ( $value === null ? [] : [ $field => $value ] );
	\Nino\Filesystem::putFileContent( $app, '/elements/stamp.php', $file );
};
$shapes = [
	'a text with a byte that is no UTF-8'													=> [ 'str', "caf\xe9", 'neu', 'anders' ],
	'a whole number of 2^53 + 1'																	=> [ 'count', 9007199254740993, 8, 9 ],
	'the largest whole number'																		=> [ 'count', PHP_INT_MAX, 8, 9 ],
	'an array whose keys are not ascending'												=> [ 'tags', [ 2 => 'c', 0 => 'a' ], [ 'z' ], [ 'y' ] ],
	'an array whose whole-number keys come after a text key'			=> [ 'tags', [ 'b' => 1, '1' => 2 ], [ 'z' ], [ 'y' ] ],
	'a list of references whose keys are not ascending'						=> [ 'refs', [ 1 => '/stamp/e2', 0 => '/stamp/e1' ], [ '/stamp/e3' ], [ '/stamp/e2' ] ],
	'a list of references with a gap in its keys'									=> [ 'refs', [ 1 => '/stamp/e2' ], [ '/stamp/e3' ], [ '/stamp/e2', '/stamp/e3' ] ],
	'an array that holds a whole number of 2^53 + 1'								=> [ 'tags', [ 9007199254740993 ], [ 'z' ], [ 'y' ] ],
	'a map that holds the largest whole number'										=> [ 'tags', [ 'id' => PHP_INT_MAX ], [ 'z' ], [ 'y' ] ],
	'a list that holds a map whose keys are not ascending'				=> [ 'tags', [ 'x', [ 2 => 'c', 0 => 'a' ] ], [ 'z' ], [ 'y' ] ],
	'an array that holds a byte that is no UTF-8'									=> [ 'tags', [ 'one', "caf\xe9" ], [ 'z' ], [ 'y' ] ],
];
foreach( $shapes as $what => [ $field, $stored, $new, $other ] ) {

	$putShape( 'shape', $field, $stored );
	$read = $stampRead( 'shape' )['global'][$field];
	$saved = $stampSave( stampWindow( $app ), 'shape', [ $field => $new ], [ 'was' => [ $field => viaBrowser( $read ) ] ] );
	check( 'the panel\'s round trip, '. $what. ': the stamp of read() is no conflict when nothing changed', $saved['ok'] === true );

	$putShape( 'shape', $field, $stored );
	$stale = stampWindow( $app );
	$stampSave( stampWindow( $app ), 'shape', [ $field => $other ], [] );
	$refused = $stampSave( $stale, 'shape', [ $field => $new ], [ 'was' => [ $field => viaBrowser( $read ) ] ] );
	check( '...it is a conflict when another window changed the field', ( $refused['code'] ?? '' ) === 'elements_changed' && $refused['field'] === $field );
	check( '...the stored of that refusal, through the panel, is a stamp that is no conflict', $stampSave( stampWindow( $app ), 'shape', [ $field => $new ], [ 'was' => [ $field => viaBrowser( $refused['stored'][$field] ) ] ] )['ok'] === true );

	$putShape( 'shape', $field, $stored );
	$answer = $stampSave( stampWindow( $app ), 'shape', [ $field => $new ], [] );
	check( '...the answer of a save, through the panel, is a stamp that is no conflict', $answer['ok'] === true && $stampSave( stampWindow( $app ), 'shape', [ $field => $other ], [ 'was' => [ $field => viaBrowser( $answer['element'][$field] ) ] ] )['ok'] === true );
}

// values json cannot carry are compared as what they are: one that is the same is no conflict, one that differs is
$nan = [ 'inf' => [ [ INF ], [ -INF ], [ INF ] ], 'depth' => [ array_reduce( range( 1, 600 ), static fn( $inner ) => [ $inner ], 'a' ), array_reduce( range( 1, 600 ), static fn( $inner ) => [ $inner ], 'b' ), array_reduce( range( 1, 600 ), static fn( $inner ) => [ $inner ], 'a' ) ] ];
foreach( $nan as $what => [ $stored, $other, $same ] ) {
	$putShape( 'nojson', 'tags', $stored );
	check( 'a value json fails on ('. $what. '): the same value as the stamp is no conflict', $stampSave( stampWindow( $app ), 'nojson', [ 'tags' => [ 'z' ] ], [ 'was' => [ 'tags' => $same ] ] )['ok'] === true );
	$putShape( 'nojson', 'tags', $stored );
	check( '...another such value is a conflict', ( $stampSave( stampWindow( $app ), 'nojson', [ 'tags' => [ 'z' ] ], [ 'was' => [ 'tags' => $other ] ] )['code'] ?? '' ) === 'elements_changed' );
}

// a refusal under the lock leaves no stale element in the cache of the request
$putShape( 'cached', 'str', 'Held' );
$window = stampWindow( $app );
\Nino\Elements::read( $window, 'stamp', 'cached' );
$stampSave( stampWindow( $app ), 'cached', [ 'str' => 'Other' ], [] );
$refused = \Nino\Elements::save( $window, 'stamp', 'cached', 'de_DE', [ 'str' => 'Mine' ], [ 'was' => [ 'str' => 'Held' ] ] );
check( 'after a 409 a read() of the same request shows what the file holds, as the refusal said', $refused === changedRefusal( [ 'str' => 'Other' ] ) && \Nino\Elements::read( $window, 'stamp', 'cached' )['global']['str'] === 'Other' );
check( '...and a save stamped with it is ok', \Nino\Elements::save( $window, 'stamp', 'cached', 'de_DE', [ 'str' => 'Mine' ], [ 'was' => [ 'str' => 'Other' ] ] )['ok'] === true );
$window = stampWindow( $app );
\Nino\Elements::read( $window, 'stamp', 'cached' );
$remover = stampWindow( $app );
\Nino\Elements::remove( $remover, 'stamp', 'cached' );
check( 'after elements_unknown found under the lock a read() of the same request says the element is not there', \Nino\Elements::save( $window, 'stamp', 'cached', 'de_DE', [ 'str' => 'Late' ], [] ) === refusal( 404, 'Element \'/stamp/cached\' does not exist.', 'elements_unknown' ) && \Nino\Elements::read( $window, 'stamp', 'cached' )['code'] === 'elements_unknown' );

// whether the element is there: one rule before the lock and under it, the one the plain writers always had
@mkdir( $sandbox. '/private/text', 0777, true );
file_put_contents( $sandbox. '/private/text/fr_FR.php', '<?php return [];' );
$file = \Nino\Filesystem::getFileContent( $app, '/elements/stamp.php', [] );
$file['*']['nul'] = null;
$file['fr_FR']['frOnly'] = [ 'note' => 'fr' ];
$file['de_DE']['m2'] = [ 'note' => 'de' ];
$file['fr_FR']['m2'] = [ 'note' => 'fr' ];
\Nino\Filesystem::putFileContent( $app, '/elements/stamp.php', $file );
[ $written ] = caught( static function() use ( $app ): mixed { $window = stampWindow( $app ); return \Nino\Elements::updateElement( $window, '/stamp/nul', [ 'title' => 'N' ], 'de_DE' ); } );
check( 'an element whose entry is null is an element for updateElement(), as it is for the older writers: written', is_array( $written ) === true && $written['title'] === 'N' );
[ $written ] = caught( static function() use ( $app ): mixed { $window = stampWindow( $app ); return \Nino\Elements::updateElement( $window, '/stamp/frOnly', [ 'note' => 'N' ], 'fr_FR' ); } );
check( 'an element held only in the bucket of a language the site does not serve is one for the language it is held in: written', is_array( $written ) === true && $written['note'] === 'N' );
check( 'the save of the element whose entry is null: ok, with a stamp as well', $stampSave( stampWindow( $app ), 'nul', [ 'title' => 'N2' ], [ 'was' => [ 'title' => 'N' ] ] )['ok'] === true );
$window = stampWindow( $app );
\Nino\Elements::read( $window, 'stamp', 'm2' );
$remover = stampWindow( $app );
\Nino\Elements::deleteElement( $remover, '/stamp/m2', 'de_DE' );
$m2Bytes = $typeBytes();
check( 'a language of an element is deleted and another is left that the site does not serve: the window that read it saves, and is told the element is not there - the rule of the older writers answers the same for a fresh request - and nothing is made of it', $stampSave( $window, 'm2', [ 'title' => 'Late' ], [] ) === refusal( 404, 'Element \'/stamp/m2\' does not exist.', 'elements_unknown' ) && $typeBytes() === $m2Bytes );

// a stamp of a key the model lacks, the value a global field is read with, and a stamp of another shape than the field
check( 'a stamp for a key the model does not have is no comparison: ok', $stampSave( stampWindow( $app ), 'e1', [ 'nosuch' => 'x' ], [ 'was' => [ 'nosuch' => 'a' ] ] )['ok'] === true );
$file = \Nino\Filesystem::getFileContent( $app, '/elements/stamp.php', [] );
$file['*']['holders'] = [ 'title' => 'Global' ];
$file['en_US']['holders'] = [ 'title' => 'From en' ];
\Nino\Filesystem::putFileContent( $app, '/elements/stamp.php', $file );
check( 'a global value is the one read() shows: the last language of the site that holds the element wins, whatever language the save is for', $stampRead( 'holders' )['global']['title'] === 'From en' && $stampSave( stampWindow( $app ), 'holders', [ 'count' => 1 ], [ 'was' => [ 'title' => 'From en' ] ] )['ok'] === true
	&& $stampSave( stampWindow( $app ), 'holders', [ 'title' => 'X' ], [ 'was' => [ 'title' => 'Global' ] ] ) === changedRefusal( [ 'title' => 'From en' ] ) );
check( 'a stamp of another shape than its field is a conflict, not a failure: a list for a text, a text for a number', ( $stampSave( stampWindow( $app ), 'e1', [ 'title' => 'X' ], [ 'was' => [ 'title' => [ 'a' ] ] ] )['code'] ?? '' ) === 'elements_changed'
	&& ( $stampSave( stampWindow( $app ), 'e1', [ 'count' => 2 ], [ 'was' => [ 'count' => 'abc' ] ] )['code'] ?? '' ) === 'elements_changed' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() - an image field that is emptied takes the file of its own upload with it\n";
// ---------------------------------------------------------------------------------------------------------------------------------

// One call in a request of its own: what the others read and wrote is not in its cache
$oneSave		= static function( string $type, string $uri, string $locale, array $fields, array $options = [] ) use ( &$app ): array { $window = stampWindow( $app ); return \Nino\Elements::save( $window, $type, $uri, $locale, $fields, $options ); };
$oneRemove	= static function( string $type, string $uri, array $options = [] ) use ( &$app ): array { $window = stampWindow( $app ); return \Nino\Elements::remove( $window, $type, $uri, $options ); };
$oneRead		= static function( string $type, string $uri ) use ( &$app ): array { $window = stampWindow( $app ); return \Nino\Elements::read( $window, $type, $uri ); };
$oneGet			= static function( string $uri, string $locale ) use ( &$app ): mixed { $window = stampWindow( $app ); return \Nino\Elements::getElement( $window, $uri, $locale ); };
$oneUpdate	= static function( string $uri, array $fields, string $locale ) use ( &$app ): mixed { $window = stampWindow( $app ); return \Nino\Elements::updateElement( $window, $uri, $fields, $locale ); };

caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/gal', [
	'title'	=> [ 'type' => 'string' ],
	'pic'		=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'lpic'	=> [ 'type' => 'image', 'width' => 10, 'height' => 10, 'locale' => true ],
] ); } );
$galBytes = static fn(): string => (string) file_get_contents( $GLOBALS['sandbox']. '/private/elements/gal.php' );
$galFiles = [
	'elements/gal/g1.10x10.png', 'elements/gal/g2-lpic.10x10.png', 'elements/gal/shared.10x10.png', 'elements/gal/g6.10x10.png', 'elements/gal/g7.10x10.png',
	'elements/gal/g8.10x10.png', 'elements/gal/g9-lpic.10x10.png', 'elements/gal/g10.10x10.png', 'shared-logo.png', 'elements/other/x.10x10.png',
];
mkdir( $images. '/elements/gal', 0755, true );
mkdir( $images. '/elements/other', 0755, true );
foreach( $galFiles as $file )
	file_put_contents( $images. '/'. $file, 'x' );
$there = static fn( string $file ): bool => is_file( $GLOBALS['images']. '/'. $file );
$galPic = static fn( string $uri ): mixed => $GLOBALS['oneGet']( '/gal/'. $uri, 'de_DE' )['pic'] ?? null;

\Nino\Elements::insertElement( $app, '/gal/g1', [ 'title' => 'G1', 'pic' => 'elements/gal/g1.10x10.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/gal/g7', [ 'title' => 'G7', 'pic' => 'elements/gal/g7.10x10.png' ], 'de_DE' );
check( 'a save that leaves an image field as it is deletes no file', \Nino\Elements::save( $app, 'gal', 'g7', 'de_DE', [ 'title' => 'G7b', 'pic' => 'elements/gal/g7.10x10.png' ] )['ok'] === true && $there( 'elements/gal/g7.10x10.png' ) === true );
check( 'a save that empties an image field: ok, the field is empty and the file of the type\'s own upload is deleted', \Nino\Elements::save( $app, 'gal', 'g1', 'de_DE', [ 'pic' => '' ] )['ok'] === true && $galPic( 'g1' ) === '' && $there( 'elements/gal/g1.10x10.png' ) === false );

\Nino\Elements::insertElement( $app, '/gal/g2', [ 'title' => 'G2', 'lpic' => 'elements/gal/g2-lpic.10x10.png' ], 'de_DE' );
\Nino\Elements::updateElement( $app, '/gal/g2', [ 'lpic' => 'elements/gal/g2-lpic.10x10.png' ], 'en_US' );
check( 'a field of a language emptied in one language keeps the file the other language names', \Nino\Elements::save( $app, 'gal', 'g2', 'de_DE', [ 'lpic' => '' ] )['ok'] === true && $there( 'elements/gal/g2-lpic.10x10.png' ) === true );
check( '...and the last language that names it takes it away when it is emptied', \Nino\Elements::save( $app, 'gal', 'g2', 'en_US', [ 'lpic' => '' ] )['ok'] === true && $there( 'elements/gal/g2-lpic.10x10.png' ) === false );

\Nino\Elements::insertElement( $app, '/gal/g4', [ 'title' => 'G4', 'pic' => 'elements/gal/shared.10x10.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/gal/g5', [ 'title' => 'G5', 'pic' => 'elements/gal/shared.10x10.png' ], 'de_DE' );
check( 'a picture another element names stays when one element empties its field', \Nino\Elements::save( $app, 'gal', 'g4', 'de_DE', [ 'pic' => '' ] )['ok'] === true && $there( 'elements/gal/shared.10x10.png' ) === true );
check( '...and goes when the last one does', \Nino\Elements::save( $app, 'gal', 'g5', 'de_DE', [ 'pic' => '' ] )['ok'] === true && $there( 'elements/gal/shared.10x10.png' ) === false );

\Nino\Elements::insertElement( $app, '/gal/g3', [ 'title' => 'G3', 'pic' => 'shared-logo.png' ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/gal/g3b', [ 'title' => 'G3b', 'pic' => 'elements/other/x.10x10.png' ], 'de_DE' );
check( 'a name set by hand that lies outside the folder of the type\'s uploads is emptied from the field and its file stays', \Nino\Elements::save( $app, 'gal', 'g3', 'de_DE', [ 'pic' => '' ] )['ok'] === true && $galPic( 'g3' ) === '' && $there( 'shared-logo.png' ) === true );
check( '...so does one in the folder of another type', \Nino\Elements::save( $app, 'gal', 'g3b', 'de_DE', [ 'pic' => '' ] )['ok'] === true && $there( 'elements/other/x.10x10.png' ) === true );

\Nino\Elements::insertElement( $app, '/gal/g6', [ 'title' => 'G6', 'pic' => 'elements/gal/g6.10x10.png' ], 'de_DE' );
$a = stampWindow( $app );
\Nino\Elements::read( $a, 'gal', 'g6' );
$oneSave( 'gal', 'g6', 'de_DE', [ 'title' => 'G6 by B' ] );
$galBefore = $galBytes();
check( 'a save refused as changed since it was read takes nothing out of the field and deletes no file', \Nino\Elements::save( $a, 'gal', 'g6', 'de_DE', [ 'title' => 'G6 by A', 'pic' => '' ], [ 'was' => [ 'title' => 'G6' ] ] )['code'] === 'elements_changed' && $galBytes() === $galBefore && $there( 'elements/gal/g6.10x10.png' ) === true );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "save() - the image rule is judged on the type file as the lock of the write finds it\n";
// ---------------------------------------------------------------------------------------------------------------------------------

\Nino\Elements::insertElement( $app, '/gal/g9', [ 'title' => 'G9', 'lpic' => 'elements/gal/g9-lpic.10x10.png' ], 'de_DE' );
$a = stampWindow( $app );
$a2 = stampWindow( $app );
\Nino\Elements::read( $a2, 'gal', 'g9' );
$read = \Nino\Elements::read( $a, 'gal', 'g9' );
check( 'a window has read a picture of a field of a language, which is in the cache of its request', $read['locales']['de_DE']['lpic'] === 'elements/gal/g9-lpic.10x10.png' );
$b = stampWindow( $app );
\Nino\Elements::updateElement( $b, '/gal/g9', [ 'lpic' => '' ], 'de_DE' );
\Nino\Images::delete( $b, 'elements/gal/g9-lpic.10x10.png' );
$galBefore = $galBytes();
$dead = refusal( 400, 'an image is set by uploading it: lpic', 'elements_image_upload', [ 'lpic' ], 'lpic' );
check( 'another request removed the picture meanwhile: a save of that name is refused, as the name of a file that is gone is none the field holds', \Nino\Elements::save( $a, 'gal', 'g9', 'de_DE', [ 'title' => 'G9b', 'lpic' => 'elements/gal/g9-lpic.10x10.png' ] ) === $dead && $galBytes() === $galBefore );
check( '...with a stamp for another field of the save as well', \Nino\Elements::save( $a, 'gal', 'g9', 'de_DE', [ 'title' => 'G9b', 'lpic' => 'elements/gal/g9-lpic.10x10.png' ], [ 'was' => [ 'title' => 'G9' ] ] ) === $dead && $galBytes() === $galBefore );
check( '...and with a stamp for the image field itself it is the stamp that is refused: 409 elements_changed with what the file holds', \Nino\Elements::save( $a2, 'gal', 'g9', 'de_DE', [ 'lpic' => 'elements/gal/g9-lpic.10x10.png' ], [ 'was' => [ 'lpic' => 'elements/gal/g9-lpic.10x10.png' ] ] ) === changedRefusal( [ 'lpic' => '' ] ) && $galBytes() === $galBefore );
check( '...nothing of it is in the cache of the request that was refused', ( \Nino\Elements::getElement( $a, '/gal/g9', 'de_DE' )['lpic'] ?? null ) === '' );
check( '...the name the field holds is no new name: saved with it, ok', \Nino\Elements::save( $a, 'gal', 'g9', 'de_DE', [ 'title' => 'G9c', 'lpic' => '' ] )['ok'] === true );

// A second process holds the lock of the type file; the third saves the name of the picture it holds - judged before the lock, it waits for it -
// and the second one takes the picture away under the lock. The signal is the third waiting for the lock in /proc/locks, not a time
\Nino\Elements::insertElement( $app, '/gal/g10', [ 'title' => 'G10', 'pic' => 'elements/gal/g10.10x10.png' ], 'de_DE' );
if( is_readable( '/proc/locks' ) === false )
	echo "  skip - a save whose image rule was judged before the lock while another process takes the picture away under it: /proc/locks is not there, and it is what tells that the save waits for the lock\n";
else {
	$locked	= $sandbox. '/peer-locked';
	$go			= $sandbox. '/peer-go';
	$holder	= peerStart( 'hold', $sandbox, [ 'type' => 'gal', 'locked' => $locked, 'go' => $go, 'uri' => 'g10', 'clear' => 'pic' ] );

	while( is_file( $locked ) === false && peerRuns( $holder ) === true )
		usleep( 2000 );

	$saver = peerStart( 'save', $sandbox, [ 'type' => 'gal', 'uri' => 'g10', 'locale' => 'de_DE', 'fields' => [ 'title' => 'G10 by C', 'pic' => 'elements/gal/g10.10x10.png' ] ] );

	while( lockWaits( $app, '/elements/gal.php' ) === false && peerRuns( $saver ) === true )
		usleep( 2000 );

	file_put_contents( $go, 'go' );
	$said = peerEnd( $holder );
	$answer = json_decode( peerEnd( $saver ), true );
	check( 'the save that waited for the lock, whose image rule had passed before it: refused as the name of a picture that is gone', $said === 'cleared' && $answer === [ 'ok' => false, 'code' => 'elements_image_upload' ] );
	check( '...the field holds none and the title of the refused save is not written', $galPic( 'g10' ) === '' && ( $oneGet( '/gal/g10', 'de_DE' )['title'] ?? null ) === 'G10' && $there( 'elements/gal/g10.10x10.png' ) === false );
	unlink( $locked );
	unlink( $go );
}

// ---------------------------------------------------------------------------------------------------------------------------------
echo "remove() - the element as it was read, compared under the lock of the type file\n";
// ---------------------------------------------------------------------------------------------------------------------------------

caught( static function() use ( &$app ): mixed { return \Nino\Elements::insertElementType( $app, '/del', [
	'title'	=> [ 'type' => 'string', 'required' => true ],
	'count'	=> [ 'type' => 'integer' ],
	'flag'	=> [ 'type' => 'boolean' ],
	'price'	=> [ 'type' => 'double' ],
	'note'	=> [ 'type' => 'string', 'locale' => true ],
	'pic'		=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
] ); } );
$delBytes = static fn(): string => (string) file_get_contents( $GLOBALS['sandbox']. '/private/elements/del.php' );
$delMade = [];
foreach( [ 'd1', 'd2', 'd3', 'd4', 'd5', 'd6', 'd7' ] as $uri )
	$delMade[$uri] = \Nino\Elements::insertElement( $app, '/del/'. $uri, [ 'title' => 'T '. $uri, 'count' => 1, 'note' => 'N '. $uri ], 'de_DE' ) !== false;
check( 'the elements of the pins are there', in_array( false, $delMade, true ) === false );

/** What read() shows of an element in a request of its own: global and locales */
$delView = static fn( string $uri ): array => array_intersect_key( $GLOBALS['oneRead']( 'del', $uri ), [ 'global' => 1, 'locales' => 1 ] );
$delAsked = 0;
\Nino\Callbacks::registerCallback( $app, '/nino/elements/delete/del', static function( array &$appData, mixed &$data ) use ( &$delAsked ): void { $delAsked++; } );

$a = stampWindow( $app );
$readA = \Nino\Elements::read( $a, 'del', 'd1' );
$oneSave( 'del', 'd1', 'de_DE', [ 'title' => 'By B' ] );
$delBefore = $delBytes();
$committed = $GLOBALS['stampCommitted'];
$refused = \Nino\Elements::remove( $a, 'del', 'd1', [ 'was' => $readA ] );
check( 'a delete of an element another window changed since it was read: 409 elements_delete_changed with the element as the file holds it', $refused === refusal( 409, 'changed since it was read', 'elements_delete_changed' ) + [ 'stored' => $delView( 'd1' ) ] && $refused['stored']['global']['title'] === 'By B' );
check( '...the type file is as it was, byte for byte, no callback of the delete was asked and committed did not fire', $delBytes() === $delBefore && $delAsked === 0 && $GLOBALS['stampCommitted'] === $committed );
check( '...the refusal has the seven keys and stored; the element is still there', array_keys( $refused ) === [ 'ok', 'status', 'error', 'code', 'params', 'field', 'fields', 'stored' ] && $delView( 'd1' )['global']['title'] === 'By B' );
check( '...a read() of the request that was refused shows what the file holds', \Nino\Elements::read( $a, 'del', 'd1' )['global']['title'] === 'By B' );
check( '...a delete with what the refusal said is ok: the element is gone in every language', \Nino\Elements::remove( $a, 'del', 'd1', [ 'was' => $refused['stored'] ] ) === [ 'ok' => true ] && $oneGet( '/del/d1', 'de_DE' ) === false && $delAsked === 1 );

$readC = $oneRead( 'del', 'd2' );
check( 'a delete of an element nobody changed: ok, with the whole answer of read() as the stamp - its ok and its raw buckets are ignored', $oneRemove( 'del', 'd2', [ 'was' => $readC ] ) === [ 'ok' => true ] && $oneGet( '/del/d2', 'de_DE' ) === false );

$a = stampWindow( $app );
$readD = \Nino\Elements::read( $a, 'del', 'd3' );
$oneSave( 'del', 'd3', 'en_US', [ 'note' => 'N d3 en' ] );
check( 'another window translated the element: a field of another language is another value, 409', ( \Nino\Elements::remove( $a, 'del', 'd3', [ 'was' => $readD ] )['code'] ?? '' ) === 'elements_delete_changed' && $oneGet( '/del/d3', 'de_DE' ) !== false );

// An element held by one language alone, translated by hand: the set of languages is another, with no field that differs
$file = \Nino\Filesystem::getFileContent( $app, '/elements/del.php', [] );
unset( $file['*']['d4'], $file['de_DE']['d4'] );
$file['de_DE']['d4'] = [ 'title' => 'T d4', 'note' => 'N d4' ];
\Nino\Filesystem::putFileContent( $app, '/elements/del.php', $file );
$a = stampWindow( $app );
$readE = \Nino\Elements::read( $a, 'del', 'd4' );
check( 'an element held by one language reads as that language alone', array_keys( $readE['locales'] ) === [ 'de_DE' ] );
$file = \Nino\Filesystem::getFileContent( $app, '/elements/del.php', [] );
$file['en_US']['d4'] = [ 'title' => 'T d4' ];
\Nino\Filesystem::putFileContent( $app, '/elements/del.php', $file );
check( 'another language holds it since, with no value of its own: the set of languages is another, 409', ( \Nino\Elements::remove( $a, 'del', 'd4', [ 'was' => $readE ] )['code'] ?? '' ) === 'elements_delete_changed' && $oneGet( '/del/d4', 'de_DE' ) !== false );

$a = stampWindow( $app );
$readF = \Nino\Elements::read( $a, 'del', 'd5' );
$oneRemove( 'del', 'd5' );
check( 'an element that is gone is deleted all the same, with a stamp as well: ok', \Nino\Elements::remove( $a, 'del', 'd5', [ 'was' => $readF ] ) === [ 'ok' => true ] );

// The shape of the stamp: before the lock and before the rights
$shape = refusal( 400, 'the option was is the element as read() answered it', 'elements_stamp_invalid' );
$delBefore = $delBytes();
foreach( [
	'a text'								=> 'title',
	'null'									=> null,
	'a list with no locales'	=> [ 'global' => [] ],
	'a list with no global'		=> [ 'locales' => [] ],
	'a global that is a text'	=> [ 'global' => 'x', 'locales' => [] ],
	'a language that is a text' => [ 'global' => [], 'locales' => [ 'de_DE' => 'x' ] ],
] as $what => $was )
	check( 'was as '. $what. ': 400 elements_stamp_invalid, nothing is deleted', $oneRemove( 'del', 'd6', [ 'was' => $was ] ) === $shape && $delBytes() === $delBefore );
signIn( $app, 'described' );
check( '...an account that may not delete is told the shape first: the right is asked after it', \Nino\Elements::remove( $app, 'del', 'd6', [ 'was' => 'x' ] ) === $shape );
check( '...with a good stamp it is told its right', \Nino\Elements::remove( $app, 'del', 'd6', [ 'was' => [ 'global' => [], 'locales' => [] ] ] ) === refusal( 403, 'not allowed to delete elements of this type', 'elements_delete_not_allowed' ) );
signIn( $app, 'admin' );
check( '...and a type that is none or a uri that is none are told before the shape', \Nino\Elements::remove( $app, 'nope', 'd6', [ 'was' => 'x' ] ) === refusal( 400, 'invalid type or uri', 'elements_type_unknown' ) && \Nino\Elements::remove( $app, 'del', '', [ 'was' => 'x' ] ) === refusal( 400, 'invalid type or uri', 'elements_uri_invalid' ) );

// no false conflict: a yes written by hand as 1 reads true
$file = \Nino\Filesystem::getFileContent( $app, '/elements/del.php', [] );
$file['*']['d7'] = [ 'title' => 'T d7', 'flag' => 1, 'count' => '7', 'price' => 5.0 ];
\Nino\Filesystem::putFileContent( $app, '/elements/del.php', $file );
$readG = $oneRead( 'del', 'd7' );
check( 'an element written by hand reads a yes of 1 as true, a number as its text and a double stored whole as it is', $readG['global']['flag'] === true && $readG['global']['count'] === '7' && $readG['global']['price'] === 5.0 );
check( 'no false conflict: what read() answered, through json as the panel holds it - the double is a whole number there -, is the stamp of an element nobody changed', $oneRemove( 'del', 'd7', [ 'was' => json_decode( (string) json_encode( $readG ), true ) ] ) === [ 'ok' => true ] );

// the names of the pictures are taken from the file as the lock finds it
@mkdir( $images. '/elements/del', 0755, true );
foreach( [ 'elements/del/p1.10x10.png', 'elements/del/p2.10x10.png' ] as $file )
	file_put_contents( $images. '/'. $file, 'x' );
\Nino\Elements::insertElement( $app, '/del/d8', [ 'title' => 'T d8', 'pic' => 'elements/del/p1.10x10.png' ], 'de_DE' );
$a = stampWindow( $app );
\Nino\Elements::getElement( $a, '/del/d8', '*' );
$oneUpdate( '/del/d8', [ 'pic' => 'elements/del/p2.10x10.png' ], 'de_DE' );
check( 'a delete of an element whose picture another request replaced meanwhile: ok', \Nino\Elements::remove( $a, 'del', 'd8' ) === [ 'ok' => true ] );
check( '...the picture the file held under the lock is deleted, and not the one the cache of the request held', $there( 'elements/del/p2.10x10.png' ) === false && $there( 'elements/del/p1.10x10.png' ) === true );

\Nino\Elements::insertElement( $app, '/del/d9', [ 'title' => 'T d9', 'pic' => 'elements/del/p1.10x10.png' ], 'de_DE' );
check( 'the picture of the type\'s own upload that no other element names goes with the element', \Nino\Elements::remove( $app, 'del', 'd9' ) === [ 'ok' => true ] && $there( 'elements/del/p1.10x10.png' ) === false );
unset( $app['./nino/callbacks']['/nino/elements/delete/del'] );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "typeTitle(), readTypes() and readList() - the types and the elements of a type for a surface of a feature, in the language it names\n";
// ---------------------------------------------------------------------------------------------------------------------------------

signIn( $app, 'admin' );

// The project of this block is made here; a file that is new answers php's silenced stat with a notice this handler records, which is the setup's and no function's
$seenBefore = count( $leaked );

\Nino\Elements::insertElementType( $app, '/lt-a', [
	'title'	=> [ 'type' => 'string', 'locale' => true, 'label' => [ 'de_DE' => 'Titel', 'en_US' => 'Heading' ] ],
	'note'	=> [ 'type' => 'string', 'locale' => true, 'label' => 42 ],
	'count'	=> [ 'type' => 'integer', 'label' => 'Count' ],
	'body'	=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'pic'		=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'tags'	=> [ 'type' => 'array' ],
] );
\Nino\Elements::insertElementType( $app, '/lt-b', [ 'title' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElementType( $app, '/lt-num', [ 'title' => [ 'type' => 'string' ] ], true );
\Nino\Elements::insertElementType( $app, '/lt-none', [] );
\Nino\Elements::insertElementType( $app, '/legal', [ 'text' => [ 'type' => 'string', 'locale' => true ] ] );
\Nino\Elements::insertElement( $app, '/lt-a/one', [ 'title' => 'Eins', 'note' => 'Notiz', 'count' => 1 ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/lt-a/two', [ 'title' => 'Two', 'count' => 2 ], 'en_US' );
\Nino\Elements::insertElement( $app, '/lt-a/three', [ 'note' => 'Drei', 'count' => 3 ], 'de_DE' );
\Nino\Elements::insertElement( $app, '/lt-num/', [ 'title' => 'N' ], 'de_DE' );
\Nino\Filesystem::putFileContent( $app, '/elements/lt-b.php', [ 'title' => 'Stored' ] + \Nino\Filesystem::getFileContent( $app, '/elements/lt-b.php', [] ) );

foreach( [
	'de_DE' => [ '[[/_admin/elements/type/lt-a/title]]' => 'Dienste', '[[/_admin/elements/type/lt-b/title]]' => '   ' ],
	'en_US' => [ '[[/_admin/elements/type/lt-a/title]]' => 'Services', '[[/_admin/elements/type/lt-num/title]]' => 'Only English' ],
] as $textLocale => $texts )
	\Nino\Filesystem::putFileContent( $app, '/text/'. $textLocale. '.php', array_merge( \Nino\Filesystem::getFileContent( $app, '/text/'. $textLocale. '.php', [] ), $texts ) );

array_splice( $leaked, $seenBefore );

/** What a request keeps of the texts and the files is forgotten, the language of the request is set, and the session of the workbench says another one, where a function might read it wrongly */
$inRequest = static function( string $request, string $session ) use ( &$app ): void {

	unset( $app['./nino/elements/cache'], $app['./nino/filesystem/cache'], $app['./nino/locales/text'], $app['./nino/html/filecache'] );
	\Nino\Locales::useLocale( $app, $request );
	\Nino\Runtime::setSessionValue( $app, './admin/locale', $session );
	\Nino\Runtime::setSessionValue( $app, './admin/content-locale', $session );
};

/** One row of readTypes() */
$typeRow = static function( array $answer, string $type ): array {

	foreach( $answer['types'] ?? [] as $row )
		if( $row['type'] === $type )
			return $row;

	return [];
};

$inRequest( 'de_DE', 'en_US' );
check( 'typeTitle() without a language is the title in the language of the request, the session of the workbench is not read', \Nino\Elements::typeTitle( $app, 'lt-a' ) === 'Dienste' && \Nino\Elements::typeTitle( $app, 'lt-a', '' ) === 'Dienste' );
check( '...with a language it is the title in that one, whatever the request speaks', \Nino\Elements::typeTitle( $app, 'lt-a', 'en_US' ) === 'Services' && \Nino\Elements::typeTitle( $app, 'lt-a', 'de_DE' ) === 'Dienste' );
check( '...a language without a text takes the text of another, as the hint of a type is read', \Nino\Elements::typeTitle( $app, 'lt-num', 'de_DE' ) === 'Only English' );
check( '...a text of blanks, and a language the site does not serve, give the stored title, and without one the name', \Nino\Elements::typeTitle( $app, 'lt-b', 'de_DE' ) === 'Stored' && \Nino\Elements::typeTitle( $app, 'lt-a', 'xx_XX' ) === 'lt-a' && \Nino\Elements::typeTitle( $app, 'lt-b', 'xx_XX' ) === 'Stored' && \Nino\Elements::typeTitle( $app, 'lt-none', 'xx_XX' ) === 'lt-none' );

// the form
$types = \Nino\Elements::readTypes( $app );
check( 'readTypes() answers ok and a list of rows, one for each type, in the order of types()', $types['ok'] === true && array_keys( $types ) === [ 'ok', 'types' ] && array_column( $types['types'], 'type' ) === \Nino\Elements::types( $app ) );
$row = $typeRow( $types, 'lt-a' );
check( '...a row has the eight keys in this order', array_keys( $row ) === [ 'type', 'title', 'count', 'model', 'rights', 'fills', 'autoincrement', 'nextUri' ] );
check( '...the title, the number of elements and the rights are those of typeTitle(), queryElements() and rights()', $row['title'] === 'Dienste' && $row['count'] === 3 && $row['rights'] === \Nino\Elements::rights( $app, 'lt-a' ) );
check( '...a type that is not numbered has no number to say; its fills are a list, and so is the model of a type with none', $row['autoincrement'] === false && $row['nextUri'] === '' && $row['fills'] === [] && $typeRow( $types, 'lt-none' )['model'] === [] );
$numbered = $typeRow( $types, 'lt-num' );
check( '...a numbered type says so and the uri its next element gets', $numbered['autoincrement'] === true && $numbered['nextUri'] === \Nino\Elements::autoincrementUri( 2 ) );
check( '...the label of a field is one string, a label that is none is removed, the rest of the model is as it is stored', $row['model']['title']['label'] === 'Titel' && $row['model']['count']['label'] === 'Count' && array_key_exists( 'label', $row['model']['note'] ) === false && $row['model']['title']['locale'] === true && array_keys( $row['model'] ) === [ 'title', 'note', 'count', 'body', 'pic', 'tags' ] );
check( '...a type that takes placeholders has them as fills for the account that may change the field', $typeRow( $types, 'legal' )['fills'] === [ 'text' => 'placeholder' ] );
signIn( $app, 'described' );
check( '...and none for an account that may not', $typeRow( \Nino\Elements::readTypes( $app ), 'legal' )['fills'] === [] && $typeRow( \Nino\Elements::readTypes( $app ), 'legal' )['rights']['insert'] === false );
signIn( $app, '' );
check( '...with nobody signed in nothing narrows the rights, and the answer is the same shape', $typeRow( \Nino\Elements::readTypes( $app ), 'lt-a' )['rights']['insert'] === true );
signIn( $app, 'admin' );

// the language of the title and of the labels
foreach( [
	'the language named, the request the other one'		=> [ 'de_DE', 'en_US', [ 'locale' => 'en_US' ], 'Services', 'Heading' ],
	'...the language named, the request the same'			=> [ 'en_US', 'de_DE', [ 'locale' => 'en_US' ], 'Services', 'Heading' ],
	'...the other language named'										=> [ 'en_US', 'en_US', [ 'locale' => 'de_DE' ], 'Dienste', 'Titel' ],
	'...no language: the request, not the session'		=> [ 'de_DE', 'en_US', [], 'Dienste', 'Titel' ],
	'...no language, the request English'						=> [ 'en_US', 'de_DE', [], 'Services', 'Heading' ],
	'...an empty language'													=> [ 'de_DE', 'en_US', [ 'locale' => '' ], 'Dienste', 'Titel' ],
	'...a language the site does not serve'					=> [ 'de_DE', 'en_US', [ 'locale' => 'xx_XX' ], 'Dienste', 'Titel' ],
	'...a language that is no text'									=> [ 'de_DE', 'en_US', [ 'locale' => 5 ], 'Dienste', 'Titel' ],
] as $what => [ $requestLanguage, $sessionLanguage, $options, $title, $label ] ) {
	$inRequest( $requestLanguage, $sessionLanguage );
	$row = $typeRow( \Nino\Elements::readTypes( $app, $options ), 'lt-a' );
	check( 'readTypes(): the title and the labels are in one language - '. $what, ( $row['title'] ?? null ) === $title && ( $row['model']['title']['label'] ?? null ) === $label );
}
$inRequest( 'de_DE', 'de_DE' );

// the elements of a type
$listing = \Nino\Elements::readList( $app, 'lt-a' );
check( 'readList() answers ok, the columns of the model that a cell can show and a row for each element', array_keys( $listing ) === [ 'ok', 'columns', 'elements' ] && $listing['ok'] === true && $listing['columns'] === [ 'title', 'note', 'count' ] && array_column( $listing['elements'], 'uri' ) === [ 'one', 'two', 'three' ] );
check( '...a row has a uri, a label, the cells and where a cell was taken from; the cells are of no language asked for, the label is the title or the uri', array_unique( array_map( static fn( array $one ): string => implode( ',', array_keys( $one ) ), $listing['elements'] ) ) === [ 'uri,label,values,from' ] && $listing['elements'][0]['label'] === 'Eins' && $listing['elements'][1]['label'] === 'Two' && $listing['elements'][2]['label'] === '/three' && $listing['elements'][0]['values'] === [ 'title' => 'Eins', 'note' => 'Notiz', 'count' => 1 ] && $listing['elements'][0]['from'] === [] );
$english = \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'en_US' ] );
check( '...in a language the cell takes the text of another where the element has none, and says which', $english['elements'][0]['values']['title'] === 'Eins' && $english['elements'][0]['from'] === [ 'title' => 'de_DE', 'note' => 'de_DE' ] && $english['elements'][1]['values']['title'] === 'Two' && $english['elements'][1]['from'] === [] && $english['elements'][2]['from'] === [ 'note' => 'de_DE' ] && $english['elements'][2]['label'] === '/three' );
check( '...a language the site does not serve, an empty one and one that is no text are no language', \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'xx_XX' ] ) === $listing && \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => '' ] ) === $listing && \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 5 ] ) === $listing );
$full = \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'de_DE', 'full' => true ] );
$oneRead = \Nino\Elements::read( $app, 'lt-a', 'one' );
check( 'full adds the global values and the values of every language of the row, those of read() and nothing of its buckets', array_keys( $full['elements'][0] ) === [ 'uri', 'label', 'values', 'from', 'global', 'locales' ] && $full['elements'][0]['global'] === $oneRead['global'] && $full['elements'][0]['locales'] === $oneRead['locales'] && $full['columns'] === $listing['columns'] );
foreach( [ 'a word' => 'yes', 'the number 1' => 1, 'false' => false, 'a list' => [ true ] ] as $what => $value )
	check( '...only the boolean true is full, '. $what. ' is none', \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'de_DE', 'full' => $value ] ) === \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'de_DE' ] ) );
$one = \Nino\Elements::readList( $app, 'lt-a', [ 'locale' => 'de_DE', 'uri' => 'one', 'full' => true ] );
check( 'the option uri is the row of that element alone, as the whole list has it', $one['elements'] === [ $full['elements'][0] ] && $one['columns'] === $full['columns'] );
check( '...a uri nobody holds is no row, and an empty one is every row', \Nino\Elements::readList( $app, 'lt-a', [ 'uri' => 'ghost' ] ) === [ 'ok' => true, 'columns' => $listing['columns'], 'elements' => [] ] && \Nino\Elements::readList( $app, 'lt-a', [ 'uri' => '' ] ) === $listing );
check( 'a type with no model has no column, and a row of no values', \Nino\Elements::readList( $app, 'lt-none' ) === [ 'ok' => true, 'columns' => [], 'elements' => [] ] );
\Nino\Elements::insertElement( $app, '/lt-none/one', [], 'de_DE' );
check( '...an element of it is a row of no values, with its uri as its label', \Nino\Elements::readList( $app, 'lt-none' )['elements'] === [ [ 'uri' => 'one', 'label' => '/one', 'values' => [], 'from' => [] ] ] );

// the refusals, in the shape of read()
check( 'a type that is none is 404 unknown type, with the code and the seven keys', \Nino\Elements::readList( $app, 'nope' ) === refusal( 404, 'unknown type', 'elements_type_unknown' ) && \Nino\Elements::readList( $app, '' ) === refusal( 404, 'unknown type', 'elements_type_unknown' ) );
foreach( [ 'a number' => 5, 'a list' => [ 'x' ], 'null' => null, 'true' => true ] as $what => $value )
	check( '...a uri that is '. $what. ' is 400 invalid type, uri or locale with elements_uri_invalid', \Nino\Elements::readList( $app, 'lt-a', [ 'uri' => $value ] ) === refusal( 400, 'invalid type, uri or locale', 'elements_uri_invalid' ) );
check( '...the type is judged before the uri', \Nino\Elements::readList( $app, 'nope', [ 'uri' => 5 ] ) === refusal( 404, 'unknown type', 'elements_type_unknown' ) );

// a language the site does not serve: typeTitle() has no text for it, and the session of a panel that names one gets the language of the request
$seenBefore = count( $leaked );
\Nino\Filesystem::putFileContent( $app, '/text/global.php', array_merge( \Nino\Filesystem::getFileContent( $app, '/text/global.php', [] ), [ '[[/_admin/elements/type/lt-g/title]]' => 'Global' ] ) );
\Nino\Elements::insertElementType( $app, '/lt-g', [ 'title' => [ 'type' => 'string' ] ] );
array_splice( $leaked, $seenBefore );
$inRequest( 'de_DE', 'de_DE' );
check( 'typeTitle() of \'*\', the fills that belong to no language, and of a language the site does not serve is the stored title, else the name', \Nino\Elements::typeTitle( $app, 'lt-g', '*' ) === 'lt-g' && \Nino\Elements::typeTitle( $app, 'lt-g', 'xx_XX' ) === 'lt-g' && \Nino\Elements::typeTitle( $app, 'lt-b', '*' ) === 'Stored' && \Nino\Elements::typeTitle( $app, 'lt-g' ) === 'Global' );
$available = $app['/nino/locales/available'];
$app['/nino/locales/available'] = [ 'en_US' ];
$inRequest( 'en_US', 'de_DE' );
$row = $typeRow( \Nino\Elements::readTypes( $app, [ 'locale' => 'de_DE' ] ), 'lt-a' );
check( 'readTypes() of a language the site does not serve - the native language left out of the available ones - answers the title and the labels together in the language of the request', ( $row['title'] ?? null ) === 'Services' && ( $row['model']['title']['label'] ?? null ) === 'Heading' );
$app['/nino/locales/available'] = $available;
$inRequest( 'de_DE', 'de_DE' );

// the number a numbered type assigns next lies above a number written by hand
$seenBefore = count( $leaked );
\Nino\Elements::insertElementType( $app, '/lt-seed', [ 'title' => [ 'type' => 'string' ] ], true );
\Nino\Elements::insertElement( $app, '/lt-seed/00042', [ 'title' => 'imported' ], 'de_DE' );
array_splice( $leaked, $seenBefore );
check( 'nextUri of a numbered type with an element written by hand above the counter is the number after it', $typeRow( \Nino\Elements::readTypes( $app ), 'lt-seed' )['nextUri'] === '00043' && $typeRow( \Nino\Elements::readTypes( $app ), 'lt-seed' )['autoincrement'] === true );

// no door and no session
signIn( $app, '' );
check( 'neither function asks a door: with nobody signed in they answer', \Nino\Elements::readTypes( $app )['ok'] === true && \Nino\Elements::readList( $app, 'lt-a' )['ok'] === true );
signIn( $app, 'admin' );

// ---------------------------------------------------------------------------------------------------------------------------------
echo "no writer's notice reaches the caller, and the shell stays out\n";
// ---------------------------------------------------------------------------------------------------------------------------------

check( 'not one notice reached this process\'s error handler: the refusals above all came as results'. ( $leaked === [] ? '' : ' - '. implode( ' | ', $leaked ) ), $leaked === [] );
check( 'the shell of the workbench was not loaded by any of it', class_exists( '\Nino\Admin\Admin', false ) === false );
check( '...no file of the workbench was read by readTypes(), readList() and typeTitle() or by anything above, and no class of the Elements panel is loaded', array_filter( get_included_files(), static fn( string $file ): bool => str_contains( $file, '/_admin/' ) ) === [] && class_exists( '\Nino\Modules\Elements\Admin', false ) === false && class_exists( '\Nino\Modules\Elements\Types', false ) === false );

restore_error_handler();
\Nino\Filesystem::removeDir( $sandbox );

$seconds = number_format( microtime( true ) - $ninoStarted, 1 );
echo "\n{$GLOBALS['ninoChecks']} checks, {$GLOBALS['ninoFailures']} failed, {$seconds}s\n";
exit( $GLOBALS['ninoFailures'] === 0 ? 0 : 1 );
