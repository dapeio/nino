<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	text-race-smoke.php	A writer of the Text Keys tab that creates, renames, deletes or reshapes a key holds the locks of every text file
 *											from its first decision to its last write, and a save of texts takes the same locks before it decides what
 *											to write: two real php processes, the one held at a lock by this one. A save with the text its editor read, one
 *											without a stamp and one that brings the first text of a language meet a key that was renamed, deleted or
 *											moved meanwhile and write none of them back; a name that is taken is taken whichever request came first;
 *											a save that has to give its writes back is given no foreign save to overwrite; and Pages::put() and the
 *											writers of the tab, which lock the same files, run side by side to the end.
 *
 *	Usage: php tests/text-race-smoke.php
 */

define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/kit' );

require __DIR__. '/harness.php';
require __DIR__. '/fixtures/faultfs.php';
require __DIR__. '/fixtures/keysworld.php';

/**
 *	The $appData of a process that works on the project in a sandbox, as a request of it has it
 *
 *	@param		string		$sandbox
 *
 *	@return 	array
 */
function raceBoot( string $sandbox ): array {

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['./nino/locales/current']	= 'de_DE';
	$appData['/nino/locales/native']		= 'de_DE';
	$appData['/nino/locales/available']	= KW_LOCALES;
	$appData['/nino/dir']								= '';
	$appData['/nino/modules']						= [ '\\Nino\\Modules\\Navigation' ];
	$appData['/nino/html/navs']					= [ 'main', 'footer' ];
	$appData['/nino/install/completed']	= true;
	$appData['/nino/install/texts']			= \Nino\VERSION;
	$appData['/nino/admin/backups']			= false;
	$appData['./nino/test/sandbox']			= $sandbox;

	return $appData;
}

// A child process: one job, its answer as one line of json
if( ( $argv[1] ?? '' ) === 'child' ) {

	$sandbox = $argv[2];
	$_SESSION = json_decode( $argv[3], true );
	$job = json_decode( $argv[4], true );
	$app = raceBoot( $sandbox );

	fwrite( STDOUT, "booted\n" );
	fflush( STDOUT );

	// The k-th write of a text file that cannot be had, and every one after it - or one file alone
	if( isset( $job['fail'] ) === true )
		FaultFs::on( [ 'rename' => static fn( string $to ): bool => str_ends_with( $to, '/private'. $job['fail'] ) ] );

	if( $job['role'] === 'keys' ) {

		ninoBoot( $app );
		[ $status, $body ] = ninoCall( $app, [ \Nino\Modules\Text\Keys::class, $job['method'] ], $job['data'] );
		$answer = [ 'status' => $status, 'body' => $body ];
	}
	else if( $job['role'] === 'batch' )
		$answer = [ 'results' => \Nino\Text::saveBatch( $app, $job['items'], true, true ) ];
	else if( $job['role'] === 'renames' ) {

		ninoBoot( $app );
		$answer = [ 'statuses' => [] ];

		for( $round = 0; $round < $job['rounds']; $round++ ) {

			[ $status ] = ninoCall( $app, [ \Nino\Modules\Text\Keys::class, 'apiRename' ], $round % 2 === 0 ? [ 'key' => KW_NAME, 'newKey' => $job['other'] ] : [ 'key' => $job['other'], 'newKey' => KW_NAME ] );
			$answer['statuses'][] = $status;
		}
	}
	else {

		$answer = [ 'errors' => [] ];

		for( $round = 0; $round < $job['rounds']; $round++ ) {

			$text = [];

			foreach( KW_LOCALES as $locale )
				$text[$locale] = [ 'name' => 'Race '. $round, 'title' => 'Race '. $round. ' '. $locale ];

			$page = [ 'uri' => '/site-race', 'originalUri' => $round === 0 ? '' : '/site-race', 'httpUris' => [ '' => '/race' ], 'template' => 'page-race', 'text' => $text, 'navs' => [] ];

			if( $round === 0 )
				$page['source'] = '<p>[[/template/page-race/a/b]]</p>';

			$put = \Nino\Pages::put( $app, $page );

			if( isset( $put['error'] ) === true )
				$answer['errors'][] = $put['error'];
		}
	}

	echo json_encode( $answer, JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}

/**
 *	A child process with a job
 *
 *	@param		string		$sandbox
 *	@param		array 		$session			The session of the account that is signed in
 *	@param		array 		$job
 *
 *	@return 	array											[ the process, its pipes ]
 */
function raceStart( string $sandbox, array $session, array $job ): array {

	$process = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. sys_get_temp_dir(), __FILE__, 'child', $sandbox, json_encode( $session ), json_encode( $job ) ], [ 0 => [ 'file', '/dev/null', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );

	if( is_resource( $process ) === false || trim( (string) fgets( $pipes[1] ) ) !== 'booted' )
		throw new \RuntimeException( 'a child did not start' );

	return [ $process, $pipes, (int) proc_get_status( $process )['pid'] ];
}

/**
 *	What a child answered, and whether it ended well
 *
 *	@param		array 		$child				See raceStart()
 *
 *	@return 	array											[ the answer, whether the process ended with 0 and said nothing on stderr ]
 */
function raceFinish( array $child ): array {

	stream_set_blocking( $child[1][1], false );
	stream_set_blocking( $child[1][2], false );

	$out = '';
	$error = '';
	$deadline = microtime( true ) + 30;

	// A child that does not end - a lock it waits for that nobody lets go - is ended here and fails the check that asked
	while( proc_get_status( $child[0] )['running'] === true && microtime( true ) < $deadline ) {
		$out .= (string) stream_get_contents( $child[1][1] );
		$error .= (string) stream_get_contents( $child[1][2] );
		usleep( 2000 );
	}

	$ended = proc_get_status( $child[0] )['running'] === false;

	if( $ended === false )
		proc_terminate( $child[0] );

	$out .= (string) stream_get_contents( $child[1][1] );
	$error .= (string) stream_get_contents( $child[1][2] );
	$code = proc_close( $child[0] );

	return [ json_decode( trim( $out ), true ), $ended === true && $code === 0 && trim( $error ) === '' ];
}

/**
 *	The file whose flock is the lock of a path
 *
 *	@param		string		$sandbox
 *	@param		string		$path					A virtual path
 *
 *	@return 	string
 */
function raceLockFile( string $sandbox, string $path ): string {
	return $sandbox. '/private/data/.locks/'. sha1( $path ). '.lock';
}

/**
 *	Whether a process waits for the lock of a path: the kernel lists a lock that is asked for and not yet held
 *
 *	@param		int				$pid
 *	@param		string		$sandbox
 *	@param		string		$path
 *
 *	@return 	bool
 */
function raceWaits( int $pid, string $sandbox, string $path ): bool {

	clearstatcache( true, raceLockFile( $sandbox, $path ) );
	$inode = (int) @fileinode( raceLockFile( $sandbox, $path ) );

	foreach( (array) @file( '/proc/locks' ) as $line )
		if( preg_match( '/^\d+:\s+->\s+FLOCK\s+\S+\s+\S+\s+(\d+)\s+\S+:(\d+)\s/', $line, $match ) === 1 && (int) $match[1] === $pid && (int) $match[2] === $inode )
			return true;

	return false;
}

/**
 *	Wait for a condition, at most 20 seconds
 *
 *	@param		callable	$condition
 *
 *	@return 	bool
 */
function raceUntil( callable $condition ): bool {

	$start = microtime( true );

	while( $condition() === false ) {

		if( microtime( true ) - $start > 20 )
			return false;

		usleep( 2000 );
	}

	return true;
}

/**
 *	Two writers, the first held at meta.php - the last lock of every writer of the tab - after it took the others, the second waiting for the first
 *	of the files; then the lock is let go and both end
 *
 *	@param		array 		&$app
 *	@param		string		$snap
 *	@param		array 		$session
 *	@param		array 		$first				The job of the first writer
 *	@param		array 		$second				The job of the second
 *
 *	@return 	array											[ the answer of the first, the answer of the second, whether both waited where they were to, whether both ended well ]
 */
function raceTwo( array &$app, string $snap, array $session, array $first, array $second ): array {

	kwRestore( $app, $snap );

	$sandbox = ninoSandboxDir( $app );
	$hold = fopen( raceLockFile( $sandbox, \Nino\Text::META_PATH ), 'c' );
	flock( $hold, LOCK_EX );

	$one = raceStart( $sandbox, $session, $first );
	$waited = raceUntil( static fn(): bool => raceWaits( $one[2], $sandbox, \Nino\Text::META_PATH ) );
	$two = raceStart( $sandbox, $session, $second );
	$waited = raceUntil( static fn(): bool => raceWaits( $two[2], $sandbox, '/text/de_DE.php' ) ) && $waited;

	flock( $hold, LOCK_UN );
	fclose( $hold );

	[ $answerOne, $wellOne ] = raceFinish( $one );
	[ $answerTwo, $wellTwo ] = raceFinish( $two );

	return [ $answerOne, $answerTwo, $waited, $wellOne && $wellTwo ];
}

/**
 *	Whether every lock of the text files can be had within ten seconds: a lock that a child left held would stop a call of this process that waits for it, and
 *	the suite with it
 *
 *	@param		string		$sandbox
 *
 *	@return 	bool
 */
function raceIdle( string $sandbox ): bool {

	foreach( [ ...KW_FILES, '/text/it_IT.php' ] as $path ) {

		$file = raceLockFile( $sandbox, $path );

		if( is_file( $file ) === false )
			continue;

		$handle = fopen( $file, 'c' );
		$until = microtime( true ) + 10;

		while( ( $got = flock( $handle, LOCK_EX | LOCK_NB ) ) === false && microtime( true ) < $until )
			usleep( 2000 );

		if( $got === true )
			flock( $handle, LOCK_UN );

		fclose( $handle );

		if( $got === false )
			return false;
	}

	return true;
}

/** every text file, the value of a key in each: file => value, absent where the file lacks the key */
function raceHolders( array &$app, string $key ): array {

	$out = [];
	$dir = ninoSandboxDir( $app ). '/private';

	foreach( [ '/text/global.php', '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php' ] as $path ) {

		clearstatcache( true, $dir. $path );
		$content = (array) include $dir. $path;

		if( array_key_exists( '[['. $key. ']]', $content ) === true )
			$out[$path] = $content['[['. $key. ']]'];
	}

	return $out;
}

$app = kwWorld( 'text-race' );
$snap = kwSnapshot( $app );
$session = $_SESSION;
$sandbox = ninoSandboxDir( $app );
$new = '/project/company/general/';
$batch = static fn( string $key, string $locale, string $value, ?string $was = null ): array => [ 'role' => 'batch', 'items' => [ [ 'key' => $key, 'locale' => $locale, 'value' => $value ] + ( $was === null ? [] : [ 'was' => $was ] ) ] ];

// The waits of the scenarios below are seen in the list of locks the kernel keeps: where there is none the suite says so and ends
if( is_file( '/proc/locks' ) === false ) {

	echo "No /proc/locks here: the race suite needs the list of locks of the kernel, and is not run\n";
	\Nino\Filesystem::removeDir( $sandbox. '-snap' );
	ninoDone( $app );
}

echo "A rename holds every lock until its last write\n";

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ], $batch( KW_NAME, 'de_DE', 'Neu von B', 'Firma' ) );
$moved = raceHolders( $app, $new. 'title' );
check( 'a save with the text its editor read, made while a rename holds the locks, waits for them and is told the text changed: the rename ends clean', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_NAME]['error'] ?? '' ) === 'changed'
	&& $moved === [ '/text/de_DE.php' => 'Firma', '/text/en_US.php' => 'Company', '/text/fr_FR.php' => 'Societe' ] );
check( '...and the old key is in no file: the save did not bring it back', raceHolders( $app, KW_NAME ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NATIVE0, 'newKey' => $new. 'origin' ] ], $batch( KW_NATIVE0, 'de_DE', 'Text von B', '' ) );
check( 'a text with an empty stamp - the editor read none - is told the same where the key was renamed meanwhile, and the key is in no file under its old name', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_NATIVE0]['error'] ?? '' ) === 'changed'
	&& raceHolders( $app, KW_NATIVE0 ) === [] && ( raceHolders( $app, $new. 'origin' )['/text/de_DE.php'] ?? null ) === '' );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ], $batch( KW_NAME, 'de_DE', 'Import von B' ) );
check( 'a save without a stamp - an import - is told the same, and writes no copy of the old key', $waited && $well && ( $two['results'][KW_NAME]['error'] ?? '' ) === 'changed' && raceHolders( $app, KW_NAME ) === [] && ( raceHolders( $app, $new. 'title' )['/text/de_DE.php'] ?? null ) === 'Firma' );

echo "\nA key that was deleted meanwhile is not brought back\n";

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_SOME ] ], $batch( KW_SOME, 'en_US', 'Some von B' ) );
check( 'the first text of a language, saved while the key is deleted, is told the key is unknown, and no file holds the key afterwards', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_SOME]['error'] ?? '' ) === 'unknown key' && raceHolders( $app, KW_SOME ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_LOC ] ], $batch( KW_LOC, 'en_US', 'Back von B' ) );
check( 'a text saved without a stamp in a language that had one, while the key is deleted, is told the text changed, and nothing of the key comes back', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_LOC]['error'] ?? '' ) === 'changed' && raceHolders( $app, KW_LOC ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ], [ 'role' => 'batch', 'items' => [ [ 'key' => KW_NAME, 'locale' => 'de_DE', 'value' => 'Erzwungen', 'force' => true ] ] ] );
check( 'a text that is forced - written over what is there - is told the text changed where the key was renamed meanwhile: a key that is gone is not forced back', $waited && $well && ( $two['results'][KW_NAME]['error'] ?? '' ) === 'changed' && raceHolders( $app, KW_NAME ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiSave', 'data' => [ 'key' => KW_SOME, 'global' => true ] ], $batch( KW_SOME, 'en_US', 'Some von B' ) );
check( 'the first text of a language, saved while the key is made one text for all languages, is told the text changed, and no copy that would shadow the one text is written', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_SOME]['error'] ?? '' ) === 'changed' && array_keys( raceHolders( $app, KW_SOME ) ) === [ '/text/global.php' ] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_NAME ] ], [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ] );
check( 'a rename of a key that is deleted while it waits is a 404, and writes nothing', $waited && $well && $one['status'] === 200 && $two['status'] === 404 && raceHolders( $app, $new. 'title' ) === [] && raceHolders( $app, KW_NAME ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_NAME ] ], [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_NAME ] ] );
check( 'a delete of a key that is deleted while it waits is a 404', $waited && $well && $one['status'] === 200 && $two['status'] === 404 );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiDelete', 'data' => [ 'key' => KW_NAME ] ], [ 'role' => 'keys', 'method' => 'apiSave', 'data' => [ 'key' => KW_NAME, 'global' => true ] ] );
check( 'a save of the shape of a key that is deleted while it waits is a 404, and no text of it is written to global.php', $waited && $well && $two['status'] === 404 && raceHolders( $app, KW_NAME ) === [] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiCreate', 'data' => [ 'key' => '/template/page-home/hero/missing', 'value' => 'Von A' ] ], [ 'role' => 'keys', 'method' => 'apiScanApply', 'data' => [ 'rows' => [ [ 'key' => '/template/page-home/hero/missing', 'value' => 'Von B' ] ] ] ] );
check( 'a scan that waits for the locks of a create of a key it was to make finds the key made and writes none of its text over it', $waited && $well && $one['status'] === 200 && $two['status'] === 200 && ( $two['body']['created'] ?? null ) === 0 && ( raceHolders( $app, '/template/page-home/hero/missing' )['/text/de_DE.php'] ?? null ) === 'Von A' );

echo "\nA language file that is made while the locks are asked for is locked as well\n";

kwRestore( $app, $snap );
$hold = fopen( raceLockFile( $sandbox, \Nino\Text::META_PATH ), 'c' );
flock( $hold, LOCK_EX );
$one = raceStart( $sandbox, $session, [ 'role' => 'keys', 'method' => 'apiCreate', 'data' => [ 'key' => $new. 'fresh', 'value' => 'Neu' ] ] );
$atMeta = raceUntil( static fn(): bool => raceWaits( $one[2], $sandbox, \Nino\Text::META_PATH ) );
\Nino\Filesystem::putFileContent( $app, '/text/it_IT.php', [ '[[/a/b/c/d]]' => 'x' ] );
$hold2 = fopen( raceLockFile( $sandbox, '/text/it_IT.php' ), 'c' );
flock( $hold2, LOCK_EX );
flock( $hold, LOCK_UN );
fclose( $hold );
$atNew = raceUntil( static fn(): bool => raceWaits( $one[2], $sandbox, '/text/it_IT.php' ) );
flock( $hold2, LOCK_UN );
fclose( $hold2 );
[ $answer, $well ] = raceFinish( $one );
check( 'a create that waits for its locks while a language file is made asks for the lock of that file as well, and ends when it is let go', $atMeta && $atNew && $well && ( $answer['status'] ?? 0 ) === 200 );
@unlink( $sandbox. '/private/text/it_IT.php' );

echo "\nA name is taken by the request that came first\n";

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ], [ 'role' => 'keys', 'method' => 'apiCreate', 'data' => [ 'key' => $new. 'title', 'value' => 'Neu' ] ] );
check( 'a key that is created while a rename holds the locks, to the name the rename takes, is a 409 and does not write over the texts the rename moved', $waited && $well && $one['status'] === 200 && $two['status'] === 409 && ( $two['body']['code'] ?? '' ) === 'keys_exists'
	&& raceHolders( $app, $new. 'title' ) === [ '/text/de_DE.php' => 'Firma', '/text/en_US.php' => 'Company', '/text/fr_FR.php' => 'Societe' ] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiCreate', 'data' => [ 'key' => $new. 'title', 'value' => 'Neu', 'values' => [ 'de_DE' => 'Neu', 'en_US' => 'New' ] ] ], [ 'role' => 'keys', 'method' => 'apiRename', 'data' => [ 'key' => KW_NAME, 'newKey' => $new. 'title' ] ] );
check( 'a rename to the name that a create that came first takes is a 409, the old key stays where it was and the texts of the create are as it wrote them', $waited && $well && $one['status'] === 200 && $two['status'] === 409 && ( $two['body']['code'] ?? '' ) === 'keys_exists'
	&& raceHolders( $app, KW_NAME ) === [ '/text/de_DE.php' => 'Firma', '/text/en_US.php' => 'Company', '/text/fr_FR.php' => 'Societe' ]
	&& raceHolders( $app, $new. 'title' ) === [ '/text/de_DE.php' => 'Neu', '/text/en_US.php' => 'New', '/text/fr_FR.php' => '' ] );

echo "\nA save whose writes are given back meets no save it could overwrite\n";

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiSave', 'fail' => '/text/fr_FR.php', 'data' => [ 'key' => KW_NAME, 'global' => true ] ], $batch( KW_NAME, 'de_DE', 'Neu von B', 'Firma' ) );
check( 'a shape change that fails at its last file and gives its writes back is no window for a save: the save that waited is written on the key as it was, and is not overwritten', $waited && $well && $one['status'] === 500 && ( $one['body']['code'] ?? '' ) === 'keys_incomplete'
	&& ( $two['results'][KW_NAME]['ok'] ?? false ) === true && raceHolders( $app, KW_NAME ) === [ '/text/de_DE.php' => 'Neu von B', '/text/en_US.php' => 'Company', '/text/fr_FR.php' => 'Societe' ] );

[ $one, $two, $waited, $well ] = raceTwo( $app, $snap, $session, [ 'role' => 'keys', 'method' => 'apiSave', 'data' => [ 'key' => KW_GLO, 'global' => false ] ], $batch( KW_GLO, 'de_DE', 'Neu von B', '+49 1' ) );
check( 'a save of the text of a key that is made one text for each language meanwhile is told the text changed, and writes no copy that would shadow the one text', $waited && $well && $one['status'] === 200 && ( $two['results'][KW_GLO]['error'] ?? '' ) === 'changed'
	&& raceHolders( $app, KW_GLO ) === [ '/text/de_DE.php' => '+49 1', '/text/en_US.php' => '+49 1', '/text/fr_FR.php' => '+49 1' ] );

echo "\nA rename in the same second, with as many bytes, is read from the disk\n";

if( raceIdle( $sandbox ) === false ) {
	check( 'every lock that a child held is let go before this process asks for locks', false );
	ninoDone( $app );
}

kwRestore( $app, $snap );
$reader = $app;
\Nino\Text::entries( $reader );
$dir = $sandbox. '/private';
$times = [];

foreach( [ '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php' ] as $file )
	$times[$file] = filemtime( $dir. $file );

[ $status ] = ninoCall( $app, [ \Nino\Modules\Text\Keys::class, 'apiRename' ], [ 'key' => KW_NAME, 'newKey' => '/project/company/general/nome' ] );

foreach( $times as $file => $time ) {
	touch( $dir. $file, $time );
	clearstatcache( true, $dir. $file );
}

$results = \Nino\Text::saveBatch( $reader, [ [ 'key' => KW_NAME, 'locale' => 'de_DE', 'value' => 'Import' ] ], true );
// The read tells the files by their inode and ctime as well, which a rename and a touch change: the save reads the entries the rename left and does not
// find the key. A save that read them before the change and meets it under the locks is told the text changed (the shape change above, two processes)
check( 'a save in a process that read the keys before a rename of the same size in the same second reads the files anew: the key is unknown, and the old key is in no file', $status === 200 && ( $results[KW_NAME]['error'] ?? '' ) === 'unknown key' && raceHolders( $app, KW_NAME ) === [] );

echo "\nA language that the site does not serve and that has a file holds a key as another does\n";

if( raceIdle( $sandbox ) === false ) {
	check( 'every lock that a child held is let go before this process asks for locks', false );
	ninoDone( $app );
}

kwRestore( $app, $snap );
\Nino\Filesystem::putFileContent( $app, '/text/it_IT.php', [ '[['. KW_SOME. ']]' => 'Alcuni' ] );
foreach( [ '/text/de_DE.php', '/text/fr_FR.php' ] as $file )
	\Nino\Filesystem::mutate( $app, $file, static fn( array $content ): array => array_diff_key( $content, [ '[['. KW_SOME. ']]' => 1 ] ) );
$results = \Nino\Text::saveBatch( $app, [ [ 'key' => KW_SOME, 'locale' => 'en_US', 'value' => 'Some' ] ], true );
check( 'the first text of a language is written where a language that has a file and is not served holds the key', ( $results[KW_SOME]['ok'] ?? false ) === true && ( raceHolders( $app, KW_SOME )['/text/en_US.php'] ?? null ) === 'Some' );
@unlink( $sandbox. '/private/text/it_IT.php' );

echo "\nA file that does not parse where a save reads it under the locks lets them go\n";

if( raceIdle( $sandbox ) === false ) {
	check( 'every lock that a child held is let go before this process asks for locks', false );
	ninoDone( $app );
}

kwRestore( $app, $snap );
unset( $app['./nino/filesystem/locks'] );
\Nino\Text::entries( $app );
$broken = $sandbox. '/private/text/fr_FR.php';
$time = filemtime( $broken );
$good = (string) file_get_contents( $broken );

// The same size and the same second: what the save read before it held the locks is served from the cache, and the file is broken where it reads it once more
file_put_contents( $broken, str_replace( 'array (', 'array [', $good ) );
touch( $broken, $time );
clearstatcache( true, $broken );
$thrown = null;

try {
	\Nino\Text::saveBatch( $app, [ [ 'key' => KW_NAME, 'locale' => 'de_DE', 'value' => 'Eins' ] ], true );
}
catch( \Throwable $thrown ) {
}

check( 'a language file that does not parse as the save reads what the files hold under the locks ends the request with the error and holds no lock', $thrown instanceof \ParseError && array_filter( KW_FILES, static fn( string $path ): bool => \Nino\Filesystem::isLocked( $app, $path ) === true ) === [] );

echo "\nOne lock that cannot be had fails every text of a save\n";

if( raceIdle( $sandbox ) === false ) {
	check( 'every lock that a child held is let go before this process asks for locks', false );
	ninoDone( $app );
}

kwRestore( $app, $snap );
$lockFile = raceLockFile( $sandbox, '/text/fr_FR.php' );
@unlink( $lockFile );
mkdir( $lockFile, 0755, true );
unset( $app['./nino/filesystem/locks'] );
$before = kwBytes( $app );
$results = \Nino\Text::saveBatch( $app, [ [ 'key' => KW_NAME, 'locale' => 'de_DE', 'value' => 'Eins' ], [ 'key' => KW_LOC, 'locale' => 'en_US', 'value' => 'Two' ] ], true );
rmdir( $lockFile );
check( 'a save whose lock of one language cannot be had - one the save writes nothing in - writes none of its texts and says so of each, and holds no lock', array_column( $results, 'error' ) === [ 'could not be written', 'could not be written' ] && kwBytes( $app ) === $before
	&& array_filter( KW_FILES, static fn( string $path ): bool => \Nino\Filesystem::isLocked( $app, $path ) === true ) === [] );

echo "\nThe writers of the tab and Pages::put() lock the same files side by side to the end\n";

kwRestore( $app, $snap );
$one = raceStart( $sandbox, $session, [ 'role' => 'renames', 'rounds' => 24, 'other' => $new. 'title' ] );
$two = raceStart( $sandbox, $session, [ 'role' => 'pages', 'rounds' => 24 ] );
$deadline = microtime( true ) + 90;

while( ( proc_get_status( $one[0] )['running'] || proc_get_status( $two[0] )['running'] ) && microtime( true ) < $deadline )
	usleep( 5000 );

$ended = proc_get_status( $one[0] )['running'] === false && proc_get_status( $two[0] )['running'] === false;

foreach( [ $one, $two ] as $child )
	if( proc_get_status( $child[0] )['running'] === true )
		proc_terminate( $child[0] );

[ $renames, $wellOne ] = raceFinish( $one );
[ $pages, $wellTwo ] = raceFinish( $two );

check( 'a loop of renames and a loop of saves of a page, which locks config.php and then the text files, both end within the time and say nothing on stderr', $ended && $wellOne && $wellTwo );
check( '...every rename is answered 200 and every save of the page is written', ( $renames['statuses'] ?? [] ) === array_fill( 0, 24, 200 ) && ( $pages['errors'] ?? null ) === [] );
check( '...and the key stands under one name, in the three languages, as it did', count( raceHolders( $app, KW_NAME ) ) + count( raceHolders( $app, $new. 'title' ) ) === 3 );

\Nino\Filesystem::removeDir( $sandbox. '-snap' );

echo "\n";

ninoDone( $app );
