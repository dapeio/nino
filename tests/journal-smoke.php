<?php
declare(strict_types=1);

/**
 *	Nino										A compact filesystembased php framework
 *	journal-smoke.php				\Nino\Journal: the order of the locks, the locks of several files taken all or none, the read that is a
 *													read of the disk, a write with the lock kept or let go, and a step given back - from its bytes where
 *													nobody wrote since, from its own changes alone where somebody did. Real files in a sandbox, a real
 *													second php process that asks for a lock, failures through FaultFs and through a directory in the place
 *													of a lock file.
 *
 *	Usage: php tests/journal-smoke.php
 */

// The second process: whether the lock file of a path can be had without waiting
if( ( $argv[1] ?? '' ) === '--probe' ) {

	$handle = fopen( $argv[2], 'c' );
	$free 	= $handle !== false && flock( $handle, LOCK_EX | LOCK_NB );

	echo $free === true ? 'free' : 'busy';
	exit( 0 );
}

require __DIR__. '/harness.php';
require __DIR__. '/fixtures/faultfs.php';

// The other processes of the suite, which work on the sandbox the way a request does: php journal-smoke.php --child <sandbox> <what> [arguments]
//   add <path> <key> <value>               a writer of the kernel: Filesystem::mutate() that adds a key and waits for the lock
//   order <flagdir> <name> <paths...>      takes the first lock of Journal::order(), says so, waits for the other process to do the same, then locks every path
//   opcache <mode>                         a hand edit of a file that OPcache has compiled: lock-read (seen after lock() and read()), read (read() alone), lock (lock() and an ordinary read), undo and undo-kept (survives undo())
if( ( $argv[1] ?? '' ) === '--child' ) {

	$childAppData = [ './nino/uid' => $argv[2] ];
	\Nino\AppData::prepare( $childAppData );

	foreach( [ 'path' => $argv[2], 'configpath' => $argv[2]. '/private', 'contentpath' => $argv[2]. '/private', 'publicpath' => $argv[2]. '/public' ] as $name => $path )
		$childAppData['./nino/filesystem/'. $name] = $path;

	$childAppData['/nino/locales/available'] = [ 'de_DE', 'en_US' ];

	if( $argv[3] === 'add' ) {
		echo \Nino\Filesystem::mutate( $childAppData, $argv[4], static fn( mixed $state ): array => ( is_array( $state ) === true ? $state : [] ) + [ $argv[5] => $argv[6] ] ) === true ? 'added' : 'failed';
		exit( 0 );
	}

	if( $argv[3] === 'order' ) {

		$flags 		= $argv[4];
		$name 		= $argv[5];
		$paths 		= array_slice( $argv, 6 );
		$ordered 	= \Nino\Journal::order( $childAppData, $paths );

		\Nino\Journal::lock( $childAppData, [ $ordered[0] ] );
		touch( $flags. '/'. $name );

		$started = microtime( true );

		while( is_file( $flags. '/'. ( $name === 'A' ? 'B' : 'A' ) ) === false && microtime( true ) - $started < 1.5 )
			usleep( 10000 );

		echo $name. ' got '. json_encode( \Nino\Journal::lock( $childAppData, $paths ) );
		exit( 0 );
	}

	if( $argv[3] === 'opcache' ) {

		$real = $argv[2]. '/private/text/de_DE.php';
		$mode = $argv[4] ?? 'lock-read';
		@mkdir( dirname( $real ), 0777, true );
		$keep = $mode === 'undo-kept';
		$taken = [];
		$journal = [];
		$old = [ '[[/a]]' => 'a', '[[/b]]' => 'b' ];

		file_put_contents( $real, '<?php return '. var_export( $mode === 'undo' || $mode === 'undo-kept' ? $old : [ 'k' => 'old' ], true ). ';' );

		if( $mode === 'undo' || $mode === 'undo-kept' ) {
			$taken = $keep === true ? \Nino\Journal::lock( $childAppData, [ '/text/de_DE.php' ] ) : [];
			\Nino\Journal::edit( $childAppData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a]]' => 'a' ], false, $keep );
		}

		// The file of the step, made old and compiled by an ordinary read
		touch( $real, time() - 100 );
		clearstatcache();
		unset( $childAppData['./nino/filesystem/cache'] );

		$first = \Nino\Filesystem::getFileContent( $childAppData, '/text/de_DE.php', [] );
		$cached = function_exists( 'opcache_is_script_cached' ) === true && opcache_is_script_cached( $real );

		// A hand edit: other bytes, no opcache_invalidate()
		file_put_contents( $real, '<?php return '. var_export( $mode === 'undo' || $mode === 'undo-kept' ? [ '[[/a]]' => 'a', '[[/hand]]' => 'edit' ] : [ 'k' => 'new', 'x' => 1 ], true ). ';' );
		clearstatcache();

		$answer = [ 'first' => $first, 'cached' => $cached ];

		if( $mode === 'lock-read' ) {
			$taken = \Nino\Journal::lock( $childAppData, [ '/text/de_DE.php' ] );
			$answer['read'] = \Nino\Journal::read( $childAppData, '/text/de_DE.php', [] );
		} else if( $mode === 'read' )
			$answer['read'] = \Nino\Journal::read( $childAppData, '/text/de_DE.php', [] );
		else if( $mode === 'lock' ) {
			$taken = \Nino\Journal::lock( $childAppData, [ '/text/de_DE.php' ] );
			$answer['read'] = \Nino\Filesystem::getFileContent( $childAppData, '/text/de_DE.php', [] );
		} else {
			$answer['lost'] = \Nino\Journal::undo( $childAppData, $journal );
			\Nino\Journal::unlock( $childAppData, $taken );
			opcache_invalidate( $real, true );
			$answer['read'] = include $real;
		}

		echo json_encode( $answer );
		exit( 0 );
	}

	exit( 1 );
}


$appData = ninoSandbox( 'journal' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";

$appData['/nino/locales/available'] = [ 'de_DE', 'en_US' ];

$real = static fn( string $path ): string => $sandbox. '/private'. $path;

/**
 *	A file with the content it is to have, written the way the kernel writes it, with no lock and nothing in the cache of the request
 */
$put = static function( string $path, array $content, ?int $mode = null ) use ( &$appData, $real ): void {

	@mkdir( dirname( $real( $path ) ), 0777, true );
	file_put_contents( $real( $path ), '<?php return '. var_export( $content, true ). ';' );

	if( $mode !== null )
		chmod( $real( $path ), $mode );

	unset( $appData['./nino/filesystem/cache'][$path] );
};

/**
 *	A writer that does not ask for the lock - a hand edit: what the file holds is changed by $change
 */
$foreign = static function( string $path, callable $change ) use ( &$appData, $real ): void {

	file_put_contents( $real( $path ), '<?php return '. var_export( $change( (array) include $real( $path ) ), true ). ';' );
	unset( $appData['./nino/filesystem/cache'][$path] );
};

$bytes = static fn( string $path ): ?string => is_file( $real( $path ) ) === true ? (string) file_get_contents( $real( $path ) ) : null;
$array = static fn( string $path ): ?array => is_file( $real( $path ) ) === true ? (array) include $real( $path ) : null;
$lockFile = static fn( string $path ): string => $sandbox. '/private/data/.locks/'. sha1( $path ). '.lock';

/**
 *	Whether a second php process can take the lock of a path at once
 */
$free = static function( string $path ) use ( $lockFile ): bool {

	@mkdir( dirname( $lockFile( $path ) ), 0777, true );

	$answer = shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' --probe '. escapeshellarg( $lockFile( $path ) ) );

	return $answer === 'free';
};

/**
 *	A directory in the place of the lock file of a path: the lock cannot be had. Removed by $unblock
 */
$block = static function( string $path ) use ( $lockFile ): void {

	@mkdir( dirname( $lockFile( $path ) ), 0777, true );
	@unlink( $lockFile( $path ) );
	mkdir( $lockFile( $path ) );
};
$unblock = static function( string $path ) use ( $lockFile ): void {
	@rmdir( $lockFile( $path ) );
};

/**
 *	Every lock the request holds, as paths
 */
$held = static function() use ( &$appData ): array {
	return array_keys( array_filter( $appData['./nino/filesystem/locks'] ?? [], 'is_resource' ) );
};

/**
 *	Let go of everything and forget what was read
 */
$reset = static function() use ( &$appData ): void {

	foreach( array_keys( array_filter( $appData['./nino/filesystem/locks'] ?? [], 'is_resource' ) ) as $path )
		\Nino\Filesystem::unlockFile( $appData, (string) $path );

	unset( $appData['./nino/filesystem/cache'], $appData['./nino/html/filecache'], $appData['./nino/locales/text'] );
};

$dump = static fn( array $content ): string => '<?php return '. var_export( $content, true ). ';';

echo "The order of the locks\n";

check( 'config.php first, the text files of the languages and global.php by their paths, then the blacklist, then meta.php - whatever order they were named in, and none twice',
	\Nino\Journal::order( $appData, [ '/text/meta.php', '/text/zz_ZZ.php', '/text/de_DE.php', '/text/blacklist.php', '/config.php', '/text/global.php', '/text/de_DE.php', '/text/en_US.php' ] )
		=== [ '/config.php', '/text/de_DE.php', '/text/en_US.php', '/text/global.php', '/text/zz_ZZ.php', '/text/blacklist.php', '/text/meta.php' ] );
check( 'paths that are all text files come out as sort() puts them, and what is not named is not added',
	\Nino\Journal::order( $appData, [ '/text/global.php', '/text/fr_FR.php', '/text/de_DE.php' ] ) === [ '/text/de_DE.php', '/text/fr_FR.php', '/text/global.php' ] && \Nino\Journal::order( $appData, [] ) === [] );

echo "\nThe locks of several files\n";

$files = [ '/text/meta.php', '/text/global.php', '/text/de_DE.php', '/text/blacklist.php', '/text/en_US.php' ];
$reset();

$block( '/text/global.php' );
$answer = \Nino\Journal::lock( $appData, $files );
check( 'a lock that cannot be had answers its path, and every lock this call took is let go: the request holds none and a second process can take each of the files before it',
	$answer === '/text/global.php' && $held() === [] && $free( '/text/de_DE.php' ) === true && $free( '/text/en_US.php' ) === true );
$unblock( '/text/global.php' );

$block( '/text/meta.php' );
$answer = \Nino\Journal::lock( $appData, $files );
check( 'a lock that fails after all the others were taken lets all of them go', $answer === '/text/meta.php' && $held() === [] && $free( '/text/blacklist.php' ) === true && $free( '/text/global.php' ) === true );
$unblock( '/text/meta.php' );

$appData['./nino/html/filecache'] = [ 'x' ];
$appData['./nino/locales/text'] = [ 'x' ];
\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$taken = \Nino\Journal::lock( $appData, $files );
check( 'the paths come back in the order of order(), each held by the request and by nobody else, and the cache slots of the files, the fills and the texts of the languages are dropped',
	$taken === \Nino\Journal::order( $appData, $files ) && count( $held() ) === 5 && $free( '/text/de_DE.php' ) === false && $free( '/text/meta.php' ) === false
	&& isset( $appData['./nino/filesystem/cache']['/text/de_DE.php'] ) === false && isset( $appData['./nino/html/filecache'] ) === false && isset( $appData['./nino/locales/text'] ) === false );

$warnings = ninoWarnings();
\Nino\Journal::unlock( $appData, $taken );
\Nino\Journal::unlock( $appData, $taken );
check( 'unlock() lets each go, and a path that is let go already is no error', $held() === [] && $free( '/text/de_DE.php' ) === true && $free( '/text/meta.php' ) === true && ninoWarnings() === [] );

\Nino\Filesystem::lockFile( $appData, '/text/en_US.php' );
$taken = \Nino\Journal::lock( $appData, [ '/text/en_US.php', '/text/de_DE.php' ] );
\Nino\Journal::unlock( $appData, $taken );
check( 'a path the request held before is not taken, not listed and not let go by unlock()', $taken === [ '/text/de_DE.php' ] && $held() === [ '/text/en_US.php' ] && $free( '/text/en_US.php' ) === false );
$reset();

echo "\nA read that is a read of the disk\n";

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => 'aaaa' ] );
$time = (int) filemtime( $real( '/text/de_DE.php' ) );
$first = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
file_put_contents( $real( '/text/de_DE.php' ), $dump( [ '[[/a/b/c/one]]' => 'bbbb' ] ) );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
$stale = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$fresh = \Nino\Journal::read( $appData, '/text/de_DE.php', [] );
check( 'a file that a foreign writer rewrote with as many bytes in the same second is served stale by the cache - and read() answers what is on the disk',
	$first === [ '[[/a/b/c/one]]' => 'aaaa' ] && $stale === $first && $fresh === [ '[[/a/b/c/one]]' => 'bbbb' ] );
check( 'read() answers the default for a file that is not there', \Nino\Journal::read( $appData, '/text/fr_FR.php', [ 'none' ] ) === [ 'none' ] );
$reset();

echo "\nA write with the lock let go and a write with the lock kept\n";

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$journal = [];
$ok = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $state ): array => $state + [ '[[/a/b/c/two]]' => '2' ] );
check( 'a write that keeps no lock takes the lock itself and lets it go with the write: the file has the change, the request holds nothing and a second process can take the lock',
	$ok === true && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] && $held() === [] && $free( '/text/de_DE.php' ) === true && \Nino\Journal::paths( $journal ) === [ '/text/de_DE.php' ] );

$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php', '/text/en_US.php' ] );
$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'one' ] );
$journal = [];
$ok = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $state ): array => $state + [ '[[/a/b/c/three]]' => '3' ], false, true );
$ok2 = \Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $state ): array => $state + [ '[[/a/b/c/three]]' => 'three' ], false, true );
check( 'a write that keeps the lock writes the file beside and renames it over: both files have the change, and the request still holds both locks, which a second process cannot take',
	$ok === true && $ok2 === true && $array( '/text/de_DE.php' )['[[/a/b/c/three]]'] === '3' && $array( '/text/en_US.php' )['[[/a/b/c/three]]'] === 'three' && count( $held() ) === 2 && $free( '/text/de_DE.php' ) === false && $free( '/text/en_US.php' ) === false
	&& \Nino\Journal::paths( $journal ) === [ '/text/de_DE.php', '/text/en_US.php' ] );

$content = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'what a kept write wrote is what the next read of the request answers', $content['[[/a/b/c/three]]'] === '3' );
\Nino\Journal::unlock( $appData, $taken );
check( 'unlock() lets the locks of the kept writes go', $held() === [] && $free( '/text/de_DE.php' ) === true && $free( '/text/en_US.php' ) === true );

$journal = [];
$called = false;
$ok = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static function( array $state ) use ( &$called ): ?array {
	$called = true;
	return null;
} );
check( 'a change that answers null changes nothing: true, nothing journaled, nothing held', $ok === true && $called === true && $journal === [] && $held() === [] );

$bytesBefore = $bytes( '/text/de_DE.php' );
$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
$ok = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $state ): ?array => null, false, true );
check( 'a kept write with nothing to change keeps the lock and the file as it is', $ok === true && $journal === [] && $held() === [ '/text/de_DE.php' ] && $bytes( '/text/de_DE.php' ) === $bytesBefore );
\Nino\Journal::unlock( $appData, $taken );

$put( '/text/global.php', [ '[[/a/b/c/one]]' => '1' ] );
$journal = [];
$ok = \Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $state ): array => [], true );
check( 'a file that is empty after the change and is asked to go is no file, and the journal says it is gone', $ok === true && is_file( $real( '/text/global.php' ) ) === false && $journal['/text/global.php']['after'] === null );
$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => '1' ] );
// unwind() stops where undo() goes on: the files written before the one that cannot be given back stay as the step wrote them
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'one' ] );
$put( '/text/blacklist.php', [ '/a/b/c/x' ] );
$was = [ '/text/de_DE.php' => $bytes( '/text/de_DE.php' ), '/text/en_US.php' => $bytes( '/text/en_US.php' ), '/text/blacklist.php' => $bytes( '/text/blacklist.php' ) ];
$journal = [];

foreach( array_keys( $was ) as $path )
	\Nino\Journal::edit( $appData, $journal, $path, static fn( array $s ): array => $path === '/text/blacklist.php' ? [ '/a/b/c/y' ] : [ '[[/a/b/c/two]]' => '2' ] );

$written = [ '/text/de_DE.php' => $bytes( '/text/de_DE.php' ), '/text/en_US.php' => $bytes( '/text/en_US.php' ) ];
$block( '/text/en_US.php' );
$lost = \Nino\Journal::unwind( $appData, $journal );
$unblock( '/text/en_US.php' );
check( 'unwind() gives back the last write, stops at the file whose lock cannot be had and leaves the ones written before it as the step wrote them: it answers that path and the paths before it, in the order they were written',
	$lost === [ '/text/de_DE.php', '/text/en_US.php' ] && $bytes( '/text/blacklist.php' ) === $was['/text/blacklist.php'] && $bytes( '/text/en_US.php' ) === $written['/text/en_US.php'] && $bytes( '/text/de_DE.php' ) === $written['/text/de_DE.php'] && $held() === [] );
$lost = \Nino\Journal::unwind( $appData, $journal );
check( '...and with every lock to be had it gives back all of it and answers nothing', $lost === [] && $bytes( '/text/de_DE.php' ) === $was['/text/de_DE.php'] && $bytes( '/text/en_US.php' ) === $was['/text/en_US.php'] );
$journal = [];
foreach( array_keys( $was ) as $path )
	\Nino\Journal::edit( $appData, $journal, $path, static fn( array $s ): array => $path === '/text/blacklist.php' ? [ '/a/b/c/y' ] : [ '[[/a/b/c/two]]' => '2' ] );
$block( '/text/blacklist.php' );
$lost = \Nino\Journal::unwind( $appData, $journal );
$unblock( '/text/blacklist.php' );
check( '...where the last write cannot be given back none is: every path stays as written', $lost === [ '/text/de_DE.php', '/text/en_US.php', '/text/blacklist.php' ] && $bytes( '/text/de_DE.php' ) !== $was['/text/de_DE.php'] && $bytes( '/text/en_US.php' ) !== $was['/text/en_US.php'] );
$reset();

$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $state ): array => [] );
check( 'a file that is empty after the change and is not asked to go stays, empty', $bytes( '/text/en_US.php' ) === $dump( [] ) );

$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $state ): array => $state + [ '[[/a/b/c/x]]' => 'x' ] );
$bytesAfterFirst = $bytes( '/text/de_DE.php' );
$failure = null;
ninoErrors( static function() use ( &$appData, &$journal ): void {
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $state ): array => $state + [ '[[/a/b/c/y]]' => 'y' ] );
}, $failure );
check( 'a second edit of one path in one journal ends the request with Runtime::fail(), and writes nothing', $failure instanceof \Nino\Failure && $bytes( '/text/de_DE.php' ) === $bytesAfterFirst );
$failure = null;
ninoErrors( static function() use ( &$appData, &$journal ): void {
	\Nino\Journal::remove( $appData, $journal, '/text/de_DE.php' );
}, $failure );
check( 'so does a removal of a path the journal holds', $failure instanceof \Nino\Failure && $bytes( '/text/de_DE.php' ) === $bytesAfterFirst );
$reset();

echo "\nA step given back\n";

// What the base's Pages gave back where the other writer came in: recorded from the base before the step moved here, pinned as bytes
$expected = [
	'map' => "<?php return array (\n  '[[/a/b/c/one]]' => 'theirs',\n  '[[/a/b/c/two]]' => '2',\n  '[[/a/b/c/four]]' => '4',\n  '[[/a/b/c/five]]' => '5',\n);",
	'list' => "<?php return array (\n  0 => '/a/b/c/y',\n  1 => '/a/b/c/z',\n  2 => '/a/b/c/w',\n  3 => '/a/b/c/new',\n);",
	'config' => "<?php return array (\n  '/nino/http/routes' => \n  array (\n    'GET://a' => \n    array (\n      'uri' => '/a-theirs',\n    ),\n    'GET://b' => \n    array (\n      'uri' => '/b',\n    ),\n    'GET://c' => \n    array (\n      'uri' => '/c',\n    ),\n    'GET://d' => \n    array (\n      'uri' => '/d',\n    ),\n  ),\n  '/nino/html/images' => \n  array (\n    '/s/one' => \n    array (\n      'filename' => 'one.webp',\n    ),\n    '/s/two' => \n    array (\n      'filename' => 'two.webp',\n    ),\n  ),\n  '/nino/html/navroutes' => \n  array (\n    '/b' => \n    array (\n      0 => 'main',\n    ),\n  ),\n  '/project/other' => 'x',\n);",
];

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2', '[[/a/b/c/three]]' => '3', '[[/a/b/c/four]]' => '4' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1, '[[/a/b/c/four]]' => 1 ] ) );
$foreign( '/text/de_DE.php', static fn( array $s ): array => array_diff_key( [ '[[/a/b/c/one]]' => 'theirs' ] + $s + [ '[[/a/b/c/five]]' => '5' ], [ '[[/a/b/c/three]]' => 1 ] ) );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a journal that only removes gives a map file back as the base gave it: the keys it took out in the places they stood, the other writer\'s change, deletion and new key as they are', $lost === [] && $bytes( '/text/de_DE.php' ) === $expected['map'] );

$put( '/text/blacklist.php', [ '/a/b/c/x', '/a/b/c/y', '/a/b/c/z', '/a/b/c/w' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/blacklist.php', static fn( array $s ): array => array_values( array_diff( $s, [ '/a/b/c/y', '/a/b/c/w' ] ) ), true );
$foreign( '/text/blacklist.php', static fn( array $s ): array => array_values( array_merge( array_diff( $s, [ '/a/b/c/x' ] ), [ '/a/b/c/new' ] ) ) );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a journal that only removes gives a list file back as the base gave it', $lost === [] && $bytes( '/text/blacklist.php' ) === $expected['list'] );

$put( '/config.php', [
	'/nino/http/routes' => [ 'GET://a' => [ 'uri' => '/a' ], 'GET://b' => [ 'uri' => '/b' ], 'GET://c' => [ 'uri' => '/c' ] ],
	'/nino/html/images' => [ '/s/one' => [ 'filename' => 'one.webp' ], '/s/two' => [ 'filename' => 'two.webp' ] ],
	'/nino/html/navroutes' => [ '/b' => [ 'main' ], '/c' => [ 'main' ] ],
	'/project/other' => 'x',
] );
\Nino\Filesystem::lockFile( $appData, '/config.php' );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/config.php', static function( array $s ): array {
	unset( $s['/nino/http/routes']['GET://b'], $s['/nino/html/images']['/s/two'], $s['/nino/html/navroutes']['/b'] );
	return $s;
}, false, true );
$foreign( '/config.php', static function( array $s ): array {
	$s['/nino/http/routes']['GET://a'] = [ 'uri' => '/a-theirs' ];
	$s['/nino/http/routes']['GET://d'] = [ 'uri' => '/d' ];
	unset( $s['/nino/html/navroutes']['/c'] );
	return $s;
} );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a journal that only removes gives a config file back as the base gave it: the three maps, each key where it stood', $lost === [] && $bytes( '/config.php' ) === $expected['config'] );
check( 'and the lock of config.php, which the caller holds, is still the caller\'s', $held() === [ '/config.php' ] && $free( '/config.php' ) === false );
$reset();
check( 'and let go by the caller it is free', $free( '/config.php' ) === true );

// The bytes it had, where nobody wrote since
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], 0600 );
$was = $bytes( '/text/de_DE.php' );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/two]]' => 'changed', '[[/a/b/c/new]]' => 'n' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file that holds what the step wrote is given back byte for byte, with its mode, and the request holds no lock', $lost === [] && $bytes( '/text/de_DE.php' ) === $was && ( fileperms( $real( '/text/de_DE.php' ) ) & 0777 ) === 0600 && $held() === [] && $free( '/text/de_DE.php' ) === true );

// Where the other writer put in what the step wrote
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/new]]' => 'ours' ] );
$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a key the step put in is taken out where it still holds what the step wrote, and what the other writer put in stays', $lost === [] && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2', '[[/a/b/c/other]]' => 'o' ] );

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/new]]' => 'ours' ] );
$foreign( '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/new]]' => 'theirs' ] + $s );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a key the step put in stays where the other writer has given it a value of its own since', $lost === [] && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/new]]' => 'theirs' ] );

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => 'ours' ] + $s );
$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a key the step changed is set back to what it was where it still holds what the step wrote', $lost === [] && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2', '[[/a/b/c/other]]' => 'o' ] );

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => 'ours' ] + $s );
$foreign( '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => 'theirs' ] + $s );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a key the step changed stays where the other writer has changed it since', $lost === [] && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => 'theirs', '[[/a/b/c/two]]' => '2' ] );

$put( '/text/blacklist.php', [ '/a/b/c/x', '/a/b/c/y' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/blacklist.php', static fn( array $s ): array => [ '/a/b/c/y', '/a/b/c/added' ], true );
$foreign( '/text/blacklist.php', static fn( array $s ): array => array_merge( $s, [ '/a/b/c/other' ] ) );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a list gets back what the step took out and loses what the step put in, and keeps the other writer\'s entry', $lost === [] && $array( '/text/blacklist.php' ) === [ '/a/b/c/x', '/a/b/c/y', '/a/b/c/other' ] );

$put( '/config.php', [ '/nino/http/routes' => [ 'GET://a' => [ 'uri' => '/a' ] ], '/nino/html/images' => [ '/s/one' => [ 'filename' => 'one.webp' ] ] ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/config.php', static function( array $s ): array {
	$s['/nino/http/routes']['GET://new'] = [ 'uri' => '/new' ];
	$s['/nino/html/images']['/s/one']['filename'] = 'two.webp';
	return $s;
} );
$foreign( '/config.php', static function( array $s ): array {
	$s['/nino/http/routes']['GET://other'] = [ 'uri' => '/other' ];
	return $s;
} );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a config file loses the route the step added and gets the picture of a slot back, and keeps the other writer\'s route', $lost === [] && ( $array( '/config.php' )['/nino/http/routes'] ?? [] ) === [ 'GET://a' => [ 'uri' => '/a' ], 'GET://other' => [ 'uri' => '/other' ] ]
	&& ( $array( '/config.php' )['/nino/html/images']['/s/one']['filename'] ?? '' ) === 'one.webp' );
$reset();

// A file the step made
@unlink( $real( '/text/global.php' ) );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1' ], true );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file the step made is taken away where it holds what the step wrote', $lost === [] && is_file( $real( '/text/global.php' ) ) === false );

$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], true );
$foreign( '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/theirs]]' => 't' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file the step made that holds a key of another writer stays, with that key and without the step\'s own', $lost === [] && $array( '/text/global.php' ) === [ '[[/a/b/c/theirs]]' => 't' ] );
unlink( $real( '/text/global.php' ) );

$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], true );
$foreign( '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file the step made that the other writer has left with nothing but the step\'s own is taken away', $lost === [] && is_file( $real( '/text/global.php' ) ) === false );

$taken = \Nino\Journal::lock( $appData, [ '/text/global.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], true, true );
$foreign( '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/theirs]]' => 't' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'the same holds for a file written with the lock kept', $lost === [] && $array( '/text/global.php' ) === [ '[[/a/b/c/theirs]]' => 't' ] );
\Nino\Journal::unlock( $appData, $taken );
unlink( $real( '/text/global.php' ) );
$reset();

// What is taken away whole
@mkdir( $real( '/templates' ), 0777, true );
file_put_contents( $real( '/templates/page-x.tpl' ), '<h1>x</h1>' );
chmod( $real( '/templates/page-x.tpl' ), 0640 );
$journal = [];
$done = \Nino\Journal::remove( $appData, $journal, '/templates/page-x.tpl' );
$gone = is_file( $real( '/templates/page-x.tpl' ) ) === false;
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file taken away whole is given back from its bytes with its mode', $done === true && $gone === true && $lost === [] && $bytes( '/templates/page-x.tpl' ) === '<h1>x</h1>' && ( fileperms( $real( '/templates/page-x.tpl' ) ) & 0777 ) === 0640 && \Nino\Journal::paths( [ '/templates/page-x.tpl' => 1 ] ) === [ '/templates/page-x.tpl' ] );

$journal = [];
$done = \Nino\Journal::remove( $appData, $journal, '/templates/page-nothing.tpl' );
check( 'a file that is not there is no removal: true, nothing journaled', $done === true && $journal === [] );

mkdir( $real( '/templates/page-dir.tpl' ) );
file_put_contents( $real( '/templates/page-dir.tpl/inside' ), 'x' );
$journal = [];
$done = \Nino\Journal::remove( $appData, $journal, '/templates/page-dir.tpl' );
check( 'a file that cannot be removed answers false and journals nothing', $done === false && $journal === [] && is_file( $real( '/templates/page-dir.tpl/inside' ) ) === true );
unlink( $real( '/templates/page-dir.tpl/inside' ) );
rmdir( $real( '/templates/page-dir.tpl' ) );

$journal = [];
\Nino\Journal::remove( $appData, $journal, '/templates/page-x.tpl' );
file_put_contents( $real( '/templates/page-x.tpl' ), '<h1>theirs</h1>' );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file that was taken away whole and re-created by another writer is theirs and is listed as not given back', $lost === [ '/templates/page-x.tpl' ] && $bytes( '/templates/page-x.tpl' ) === '<h1>theirs</h1>' );

// Several files, the last first, and the one that cannot be given back is listed while the others are
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'one' ] );
$put( '/text/blacklist.php', [ '/a/b/c/x' ] );
$was = [ '/text/de_DE.php' => $bytes( '/text/de_DE.php' ), '/text/en_US.php' => $bytes( '/text/en_US.php' ), '/text/blacklist.php' => $bytes( '/text/blacklist.php' ) ];
$journal = [];

foreach( array_keys( $was ) as $path )
	\Nino\Journal::edit( $appData, $journal, $path, static fn( array $s ): array => $path === '/text/blacklist.php' ? [ '/a/b/c/y' ] : [ '[[/a/b/c/two]]' => '2' ] );

$block( '/text/en_US.php' );
$lost = \Nino\Journal::undo( $appData, $journal );
$unblock( '/text/en_US.php' );
check( 'a path whose lock cannot be had is listed and the others are given back', $lost === [ '/text/en_US.php' ] && $bytes( '/text/de_DE.php' ) === $was['/text/de_DE.php'] && $bytes( '/text/blacklist.php' ) === $was['/text/blacklist.php'] && $bytes( '/text/en_US.php' ) !== $was['/text/en_US.php']
	&& $held() === [] );
$reset();

// A write that fails, and a step given back where its own undo fails as well
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'one' ] );
$was = [ '/text/de_DE.php' => $bytes( '/text/de_DE.php' ), '/text/en_US.php' => $bytes( '/text/en_US.php' ) ];

foreach( [ false, true ] as $keep ) {

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/de_DE.php', '/text/en_US.php' ] ) : [];
	$journal = [];
	$first = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => '2' ], false, $keep );
	FaultFs::on( [ 'rename' => static fn( string $to ): bool => str_ends_with( $to, '/private/text/en_US.php' ) ] );
	$second = \Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => 'two' ], false, $keep );
	FaultFs::off();
	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'a write that fails answers false and journals nothing, and the step before it is given back byte for byte'. ( $keep === true ? ' - the locks kept' : '' ),
		$first === true && $second === false && \Nino\Journal::paths( $journal ) === [ '/text/de_DE.php' ] && $lost === [] && $bytes( '/text/de_DE.php' ) === $was['/text/de_DE.php'] && $bytes( '/text/en_US.php' ) === $was['/text/en_US.php']
		&& ( $keep === false ? $held() === [] : count( $held() ) === 2 ) );
	\Nino\Journal::unlock( $appData, $taken );
	$reset();

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/de_DE.php', '/text/en_US.php' ] ) : [];
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => '2' ], false, $keep );
	FaultFs::on( [ 'rename' => static fn( string $to ): bool => str_ends_with( $to, '/private/text/de_DE.php' ) || str_ends_with( $to, '/private/text/en_US.php' ) ] );
	$second = \Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => 'two' ], false, $keep );
	$lost = \Nino\Journal::undo( $appData, $journal );
	FaultFs::off();
	check( 'where the undo fails as well, the path it could not give back is listed, with the file as it was written'. ( $keep === true ? ' - the locks kept' : '' ),
		$second === false && $lost === [ '/text/de_DE.php' ] && ( $array( '/text/de_DE.php' )['[[/a/b/c/two]]'] ?? '' ) === '2' && ( $keep === false ? $held() === [] : count( $held() ) === 2 ) );
	\Nino\Journal::unlock( $appData, $taken );
	$reset();
	$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
	$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'one' ] );
}

// The locks an undo lets go and the ones it keeps
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );

foreach( [ 'equal' => false, 'merged' => true ] as $which => $other ) {

	$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ), false, true );

	if( $other === true )
		$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );

	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'an undo of a path whose lock is kept never lets the lock go - '. $which. ': the request holds it and a second process cannot take it', $lost === [] && $held() === [ '/text/de_DE.php' ] && $free( '/text/de_DE.php' ) === false
		&& isset( $array( '/text/de_DE.php' )['[[/a/b/c/two]]'] ) === true );
	\Nino\Journal::unlock( $appData, $taken );
	$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
}

$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ) );
$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'an undo of a path whose lock is not kept takes the lock and lets it go - also where it has to merge', $lost === [] && $held() === [] && $free( '/text/de_DE.php' ) === true && isset( $array( '/text/de_DE.php' )['[[/a/b/c/two]]'] ) === true );

$taken = \Nino\Journal::lock( $appData, [ '/text/en_US.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $s ): array => [], false );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a lock the request held before a write that keeps none is let go by the write and the undo does not leave it taken', $held() === [] && $free( '/text/en_US.php' ) === true );
\Nino\Journal::unlock( $appData, $taken );

$child = static function( string ...$args ) use ( $sandbox ): string {
	return (string) shell_exec( 'timeout 30 '. escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' --child '. escapeshellarg( $sandbox ). ' '. implode( ' ', array_map( 'escapeshellarg', $args ) ) );
};

echo "\nA file the step made\n";

// The other writer is a real process that gets the lock in the moment the undo lets it go: a file taken away after that would take its key
$reset();
@unlink( $real( '/text/global.php' ) );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], true );
$foreign( '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1' ] );
$fired = '';
FaultFs::on( [ 'closed' => static function( string $path ) use ( &$fired, $child, $lockFile ): void {

	if( $fired === '' && $path === $lockFile( '/text/global.php' ) ) {
		$fired = 'running';
		$fired = $child( 'add', '/text/global.php', '[[/a/b/c/theirs]]', 'theirs' );
	}
} ] );
$lost = \Nino\Journal::undo( $appData, $journal );
FaultFs::off();
check( 'a file the step made that nothing else is left in is taken away under the lock: a second process that writes it the moment the lock is let go keeps its key, and nothing is lost',
	$fired === 'added' && $lost === [] && $array( '/text/global.php' ) === [ '[[/a/b/c/theirs]]' => 'theirs' ] );
unlink( $real( '/text/global.php' ) );
$reset();

foreach( [ false, true ] as $keep ) {

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/global.php' ] ) : [];
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ], false, $keep );
	$foreign( '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1' ] );
	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'a file the step made that the other writer has left with nothing but the step\'s own is taken away'. ( $keep === true ? ' - the lock kept' : '' ), $lost === [] && is_file( $real( '/text/global.php' ) ) === false && ( $keep === false ? $held() === [] : count( $held() ) === 1 ) );
	\Nino\Journal::unlock( $appData, $taken );

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/global.php' ] ) : [];
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [ '[[/a/b/c/one]]' => '1' ], false, $keep );
	unlink( $real( '/text/global.php' ) );
	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'a file the step made that the other writer took away is as it was before the step, and is not listed'. ( $keep === true ? ' - the lock kept' : '' ), $lost === [] && is_file( $real( '/text/global.php' ) ) === false );
	\Nino\Journal::unlock( $appData, $taken );

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/global.php' ] ) : [];
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [], true, $keep );
	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'a file the step made and left empty is no file, and nothing is listed'. ( $keep === true ? ' - the lock kept' : '' ), $lost === [] && is_file( $real( '/text/global.php' ) ) === false );
	\Nino\Journal::unlock( $appData, $taken );
	$reset();
}

$put( '/text/global.php', [ '[[/a/b/c/one]]' => '1' ] );
$taken = \Nino\Journal::lock( $appData, [ '/text/global.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/global.php', static fn( array $s ): array => [], true, true );
$gone = is_file( $real( '/text/global.php' ) ) === false;
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file that is empty after a kept change and is asked to go is no file, and its undo gives the bytes back', $gone === true && $journal['/text/global.php']['after'] === null && $lost === [] && $array( '/text/global.php' ) === [ '[[/a/b/c/one]]' => '1' ] && $held() === [ '/text/global.php' ] );
\Nino\Journal::unlock( $appData, $taken );
unlink( $real( '/text/global.php' ) );
$reset();

echo "\nA write that is not a write of the journal\n";

$put( '/config.php', [ '/nino/http/routes' => [ 'GET://a' => [ 'uri' => '/a' ] ], '/project/x' => 'old' ] );
$was = $bytes( '/config.php' );

foreach( [ false, true ] as $keep ) {

	$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/config.php' ] ) : [];
	$journal = [];
	$failure = null;
	ninoErrors( static function() use ( &$appData, &$journal, $keep ): void {
		\Nino\Journal::edit( $appData, $journal, '/config.php', static function( array $s ): array {
			$s['/project/x'] = 'ours';
			unset( $s['/nino/http/routes']['GET://a'] );
			return $s;
		}, false, $keep );
	}, $failure );
	check( 'a change of config.php that touches a key besides the three maps ends the request with Runtime::fail(), writes nothing and keeps no lock it did not hold'. ( $keep === true ? ' - the lock kept' : '' ),
		$failure instanceof \Nino\Failure && $bytes( '/config.php' ) === $was && $journal === [] && ( $keep === false ? $held() === [] : $held() === [ '/config.php' ] ) );
	\Nino\Journal::unlock( $appData, $taken );
	$reset();
}

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$was = $bytes( '/text/de_DE.php' );
$journal = [];
$failure = null;
ninoErrors( static function() use ( &$appData, &$journal ): void {
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => '2' ], false, true );
}, $failure );
check( 'a write that keeps a lock the request does not hold ends the request with Runtime::fail() and writes nothing', $failure instanceof \Nino\Failure && $bytes( '/text/de_DE.php' ) === $was && $journal === [] && $held() === [] );

// A kept path whose lock the request holds no more: the lock is taken for the entry, the file is given back by the usual rule and the lock is let go
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$was = $bytes( '/text/de_DE.php' );

foreach( [ 'a write of mutate() let it go' => 'mutate', 'the caller let it go before it undid' => 'unlock', 'a write of another writer in between' => 'foreign' ] as $why => $how ) {

	$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
	$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
	$journal = [];
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ), false, true );

	if( $how === 'mutate' )
		\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( mixed $s ): ?array => null );
	else
		\Nino\Journal::unlock( $appData, $taken );

	if( $how === 'foreign' )
		$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );

	$lost = \Nino\Journal::undo( $appData, $journal );
	check( 'an undo of a kept path whose lock the request holds no more ('. $why. ') gives the file back, lists nothing and leaves no lock taken',
		$lost === [] && $held() === [] && $free( '/text/de_DE.php' ) === true && ( $how === 'foreign' ? $array( '/text/de_DE.php' ) === [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2', '[[/a/b/c/other]]' => 'o' ] : $bytes( '/text/de_DE.php' ) === $was ) );
	$reset();
}

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ), false, true );
\Nino\Journal::unlock( $appData, $taken );
$block( '/text/de_DE.php' );
$lost = \Nino\Journal::undo( $appData, $journal );
$unblock( '/text/de_DE.php' );
check( 'an undo of a kept path whose lock is gone and cannot be had lists the path and leaves the file as it is', $lost === [ '/text/de_DE.php' ] && isset( $array( '/text/de_DE.php' )['[[/a/b/c/two]]'] ) === false );
$reset();

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$journal = [];
$failure = null;
ninoErrors( static function() use ( &$appData, &$journal ): void {
	\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => '2' ] );
	\Nino\Journal::edit( $appData, $journal, 'text//de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/three]]' => '3' ] );
}, $failure );
check( 'a second edit of one path under another spelling of it ends the request with Runtime::fail()', $failure instanceof \Nino\Failure && ( $array( '/text/de_DE.php' )['[[/a/b/c/three]]'] ?? null ) === null );
check( 'the journal names a path by its canonical spelling', array_keys( $journal ) === [ '/text/de_DE.php' ] );

$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): ?array => null );
$ok = \Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/two]]' => '2' ] );
check( 'a first edit that had nothing to change is no edit: a second one of the path is written', $ok === true && \Nino\Journal::paths( $journal ) === [ '/text/de_DE.php' ] );
$reset();

echo "\nThe spelling of a path\n";

check( 'one order for every spelling of the files: config.php first, the others by their canonical paths, the blacklist, meta.php, none twice',
	\Nino\Journal::order( $appData, [ 'text/meta.php', '//text/de_DE.php', 'config.php', '/private/text/blacklist.php', '/text/de_DE.php', '/private/text/en_US.php', '/text/blacklist.php' ] )
		=== [ '/config.php', '/text/de_DE.php', '/text/en_US.php', '/text/blacklist.php', '/text/meta.php' ] );

$taken = \Nino\Journal::lock( $appData, [ 'text//en_US.php', '/private/text/de_DE.php' ] );
check( 'lock() takes and answers the canonical paths', $taken === [ '/text/de_DE.php', '/text/en_US.php' ] && $free( '/text/de_DE.php' ) === false );
\Nino\Journal::unlock( $appData, $taken );

// Two real processes with mixed spellings of two files: each takes the first lock of its own order and asks for the other
$flags = $sandbox. '/flags';
@mkdir( $flags );
$procs = [];
$pipes = [];

foreach( [ 'A' => [ '/text/de_DE.php', 'text/en_US.php' ], 'B' => [ 'text/de_DE.php', '/text/en_US.php' ] ] as $name => $paths )
	$procs[$name] = proc_open( 'timeout 6 '. escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' --child '. escapeshellarg( $sandbox ). ' order '. escapeshellarg( $flags ). ' '. $name. ' '. implode( ' ', array_map( 'escapeshellarg', $paths ) ). '; echo " exit=$?"', [ 1 => [ 'pipe', 'w' ], 2 => [ 'file', '/dev/null', 'w' ] ], $pipes[$name] );

$said = [];

foreach( $procs as $name => $process ) {
	$said[$name] = stream_get_contents( $pipes[$name][1] );
	proc_close( $process );
}

check( 'two processes that lock the same two files under other spellings do not wait for each other for ever: both get both locks and end', str_contains( $said['A'], 'A got ' ) === true && str_contains( $said['B'], 'B got ' ) === true && str_contains( $said['A']. $said['B'], 'exit=0' ) === true && str_contains( $said['A']. $said['B'], 'exit=124' ) === false );

echo "\nOPcache\n";

if( extension_loaded( 'Zend OPcache' ) === false )
	echo "  skip - the extension Zend OPcache is not loaded: a hand edit of a file that OPcache has compiled is not tried\n";
else {

	$opcache = static function( string $mode ) use ( $sandbox ): array {
		return (array) json_decode( (string) shell_exec( 'timeout 30 '. escapeshellarg( PHP_BINARY ). ' -d opcache.enable_cli=1 -d opcache.revalidate_freq=60 '. escapeshellarg( __FILE__ ). ' --child '. escapeshellarg( $sandbox ). ' opcache '. $mode ), true );
	};

	$said = $opcache( 'lock-read' );
	check( 'a hand edit of a file that OPcache has compiled is seen by read() after lock()', ( $said['cached'] ?? null ) === true && ( $said['first'] ?? null ) === [ 'k' => 'old' ] && ( $said['read'] ?? null ) === [ 'k' => 'new', 'x' => 1 ] );
	$said = $opcache( 'read' );
	check( 'a hand edit of a file that OPcache has compiled is seen by read() alone', ( $said['cached'] ?? null ) === true && ( $said['read'] ?? null ) === [ 'k' => 'new', 'x' => 1 ] );
	$said = $opcache( 'lock' );
	check( 'a hand edit of a file that OPcache has compiled is seen by an ordinary read after lock()', ( $said['cached'] ?? null ) === true && ( $said['read'] ?? null ) === [ 'k' => 'new', 'x' => 1 ] );

	foreach( [ 'undo' => 'the lock let go with the write', 'undo-kept' => 'the lock kept' ] as $mode => $label ) {
		$said = $opcache( $mode );
		check( 'a hand edit of a file that OPcache has compiled between the write of the step and its undo is merged into and survives - '. $label, ( $said['cached'] ?? null ) === true && ( $said['lost'] ?? null ) === [] && ( $said['read'] ?? null ) === [ '[[/a]]' => 'a', '[[/b]]' => 'b', '[[/hand]]' => 'edit' ] );
	}
}

echo "\nA file that cannot be given back\n";

$bad = [
	'does not parse' => '<?php return [',
	'holds no array' => '<?php return 5;',
	'is empty' => '',
	'holds a list where the step wrote a map' => [ 'x', 'y' ],
];

foreach( $bad as $label => $content ) {

	foreach( [ false, true ] as $keep ) {

		$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => 'a', '[[/a/b/c/two]]' => 'b' ] );
		$put( '/text/en_US.php', [ '[[/a/b/c/one]]' => 'a', '[[/a/b/c/two]]' => 'b' ] );
		$taken = $keep === true ? \Nino\Journal::lock( $appData, [ '/text/de_DE.php', '/text/en_US.php' ] ) : [];
		$journal = [];
		\Nino\Journal::edit( $appData, $journal, '/text/en_US.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ), false, $keep );
		\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ), false, $keep );
		is_array( $content ) === true ? $foreign( '/text/de_DE.php', static fn( array $s ): array => $content ) : file_put_contents( $real( '/text/de_DE.php' ), $content );
		$theirs = $bytes( '/text/de_DE.php' );
		$lost = null;
		$thrown = '';

		try {
			$lost = \Nino\Journal::undo( $appData, $journal );
		} catch( \Throwable $e ) {
			$thrown = get_class( $e );
		}

		check( 'a file that '. $label. ' is left as the other writer left it and named, the entries before it are given back'. ( $keep === true ? ' - the locks kept' : '' ),
			$thrown === '' && $lost === [ '/text/de_DE.php' ] && $bytes( '/text/de_DE.php' ) === $theirs && ( $array( '/text/en_US.php' )['[[/a/b/c/two]]'] ?? '' ) === 'b' && ( $keep === false ? $held() === [] : count( $held() ) === 2 ) );
		\Nino\Journal::unlock( $appData, $taken );
		$reset();
	}
}

$put( '/text/blacklist.php', [ '/a/b/c/x', '/a/b/c/y' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/blacklist.php', static fn( array $s ): array => [ '/a/b/c/y' ], true );
$foreign( '/text/blacklist.php', static fn( array $s ): array => [ '/a/b/c/key' => 'map' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a file that holds a map where the step wrote a list is not mixed into: it is named', $lost === [ '/text/blacklist.php' ] && $array( '/text/blacklist.php' ) === [ '/a/b/c/key' => 'map' ] );

$put( '/config.php', [ '/nino/http/routes' => [ 'GET://a' => [ 'uri' => '/a' ], 'GET://b' => [ 'uri' => '/b' ] ] ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/config.php', static function( array $s ): array {
	unset( $s['/nino/http/routes']['GET://b'] );
	return $s;
} );
$foreign( '/config.php', static fn( array $s ): array => [ '/nino/http/routes' => 'theirs' ] );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a config file whose routes are no array any more is not mixed into: it is named', $lost === [ '/config.php' ] && $array( '/config.php' ) === [ '/nino/http/routes' => 'theirs' ] );
$reset();

echo "\nWhat a kept write and a kept undo leave behind\n";

// The other writer changes the file with as many bytes in the same second: the merge must read the disk and not the slot of the request
$put( '/text/de_DE.php', [ '[[/a/b/c/a]]' => 'a', '[[/a/b/c/b]]' => 'b', '[[/a/b/c/c]]' => '1111' ] );
$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/b]]' => 1 ] ), false, true );
\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$time = (int) filemtime( $real( '/text/de_DE.php' ) );
file_put_contents( $real( '/text/de_DE.php' ), $dump( [ '[[/a/b/c/a]]' => 'a', '[[/a/b/c/c]]' => '2222' ] ) );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a merge of a kept path reads the disk: a write of another writer of as many bytes in the same second is merged into and not written over', $lost === [] && $array( '/text/de_DE.php' ) === [ '[[/a/b/c/a]]' => 'a', '[[/a/b/c/b]]' => 'b', '[[/a/b/c/c]]' => '2222' ] );
\Nino\Journal::unlock( $appData, $taken );
$reset();

// What the request reads after a kept write is that write, in the same second and with as many bytes
$put( '/text/de_DE.php', [ '[[/a/b/c/a]]' => 'aaaa', '[[/a/b/c/b]]' => 'b' ] );
$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
$time = (int) filemtime( $real( '/text/de_DE.php' ) );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/a]]' => 'bbbb', '[[/a/b/c/b]]' => 'b' ], false, true );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
$mid = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'what the request reads after a kept write is what was written, though the file has the mtime and the size it had', ( $mid['[[/a/b/c/a]]'] ?? '' ) === 'bbbb' );

// ... and what it reads after the undo of a kept path
$time = (int) filemtime( $real( '/text/de_DE.php' ) );
$foreign( '/text/de_DE.php', static fn( array $s ): array => [ '[[/a/b/c/a]]' => 'bbbb', '[[/a/b/c/b]]' => 'c' ] );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$lost = \Nino\Journal::undo( $appData, $journal );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
$after = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'what the request reads after the undo of a kept path is what the undo wrote', $lost === [] && $after === [ '[[/a/b/c/a]]' => 'aaaa', '[[/a/b/c/b]]' => 'c' ] );
\Nino\Journal::unlock( $appData, $taken );
$reset();

// The mode of a kept give-back by merge is the one the file has then, as mutate() leaves it
$put( '/text/de_DE.php', [ '[[/a/b/c/a]]' => '1', '[[/a/b/c/b]]' => '2' ], 0644 );
$taken = \Nino\Journal::lock( $appData, [ '/text/de_DE.php' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/b]]' => 1 ] ), false, true );
$foreign( '/text/de_DE.php', static fn( array $s ): array => $s + [ '[[/a/b/c/other]]' => 'o' ] );
chmod( $real( '/text/de_DE.php' ), 0600 );
$lost = \Nino\Journal::undo( $appData, $journal );
clearstatcache();
check( 'a kept path given back by merge keeps the mode the file has by then', $lost === [] && ( fileperms( $real( '/text/de_DE.php' ) ) & 0777 ) === 0600 && isset( $array( '/text/de_DE.php' )['[[/a/b/c/b]]'] ) === true );
\Nino\Journal::unlock( $appData, $taken );
$reset();

echo "\nA file taken away whole\n";

file_put_contents( $real( '/templates/page-x.tpl' ), '<h1>x</h1>' );
\Nino\Filesystem::getFileContent( $appData, '/templates/page-x.tpl', '' );
$appData['./nino/html/filecache'] = [ 'x' ];
$journal = [];
\Nino\Journal::remove( $appData, $journal, '/templates/page-x.tpl' );
check( 'what the request had read of a file that was taken away is forgotten', isset( $appData['./nino/filesystem/cache']['/templates/page-x.tpl'] ) === false && isset( $appData['./nino/html/filecache'] ) === false );
\Nino\Journal::undo( $appData, $journal );

@unlink( $real( '/templates/page-l.tpl' ) );
symlink( $real( '/templates/nothing.tpl' ), $real( '/templates/page-l.tpl' ) );
$journal = [];
$done = \Nino\Journal::remove( $appData, $journal, '/templates/page-l.tpl' );
$linkGone = is_link( $real( '/templates/page-l.tpl' ) ) === false;
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a link that leads nowhere is taken away like a file, and an undo that cannot re-create a link names it', $done === true && $linkGone === true && $lost === [ '/templates/page-l.tpl' ] );

file_put_contents( $real( '/templates/target.tpl' ), 'T' );
symlink( $real( '/templates/target.tpl' ), $real( '/templates/page-l.tpl' ) );
$journal = [];
$done = \Nino\Journal::remove( $appData, $journal, '/templates/page-l.tpl' );
$lost = \Nino\Journal::undo( $appData, $journal );
check( 'a link to a file is taken away and given back as the file it led to', $done === true && $lost === [] && is_file( $real( '/templates/page-l.tpl' ) ) === true && $bytes( '/templates/page-l.tpl' ) === 'T' );
unlink( $real( '/templates/page-l.tpl' ) );

echo "\nWhat comes out of an undo\n";

// A file that does not parse is left as it is; a file that ends the request is no such file
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => '1', '[[/a/b/c/two]]' => '2' ] );
$journal = [];
\Nino\Journal::edit( $appData, $journal, '/text/de_DE.php', static fn( array $s ): array => array_diff_key( $s, [ '[[/a/b/c/two]]' => 1 ] ) );
file_put_contents( $real( '/text/de_DE.php' ), '<?php \\Nino\\Runtime::fail( "planted" );' );
$failure = null;
ninoErrors( static function() use ( &$appData, $journal ): void {
	\Nino\Journal::undo( $appData, $journal );
}, $failure );
check( 'a Failure that ends the request while the file of another writer is read comes out of undo(), and the lock it took is let go', $failure instanceof \Nino\Failure && $held() === [] );
$reset();

// Both spellings of a path are one slot of the cache: read() under one drops the other
$put( '/text/de_DE.php', [ '[[/a/b/c/one]]' => 'aaaa' ] );
$time = (int) filemtime( $real( '/text/de_DE.php' ) );
\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
file_put_contents( $real( '/text/de_DE.php' ), $dump( [ '[[/a/b/c/one]]' => 'bbbb' ] ) );
touch( $real( '/text/de_DE.php' ), $time );
clearstatcache();
\Nino\Journal::read( $appData, 'text//de_DE.php', [] );
check( 'read() under another spelling of a path drops the slot of its canonical spelling as well', ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/a/b/c/one]]'] ?? '' ) === 'bbbb' );
$reset();

file_put_contents( $real( '/templates/page-x.tpl' ), '<h1>x</h1>' );
$journal = [];
\Nino\Journal::remove( $appData, $journal, 'templates//page-x.tpl' );
$failure = null;
ninoErrors( static function() use ( &$appData, &$journal ): void {
	\Nino\Journal::remove( $appData, $journal, '/templates/page-x.tpl' );
}, $failure );
check( 'remove() names a path by its canonical spelling: a second removal of it under another spelling ends the request', array_keys( $journal ) === [ '/templates/page-x.tpl' ] && $failure instanceof \Nino\Failure );
\Nino\Journal::undo( $appData, $journal );

echo "\nWhether the request holds a lock\n";

$reset();
$file = '/text/de_DE.php';
$spells = [ '/text/de_DE.php', 'text//de_DE.php', '/private/text/de_DE.php' ];
$ask = static function() use ( &$appData, $spells ): array {
	return array_map( static fn( string $spelling ): bool => \Nino\Filesystem::isLocked( $appData, $spelling ), $spells );
};

$before = $ask();
\Nino\Filesystem::lockFile( $appData, $file );
$locked = $ask();
\Nino\Filesystem::unlockFile( $appData, 'text//de_DE.php' );
$unlocked = $ask();
check( 'isLocked() is false for a path nobody locked, true for every spelling of one lockFile() locked, and false after unlockFile() under another spelling', $before === [ false, false, false ] && $locked === [ true, true, true ] && $unlocked === [ false, false, false ]
	&& \Nino\Filesystem::isLocked( $appData, '/text/en_US.php' ) === false );

$seen = [];
$seen['before'] = $ask();
\Nino\Filesystem::mutate( $appData, $file, static function( mixed $state ) use ( &$seen, $ask ): array {
	$seen['inside'] = $ask();
	return [ 'k' => 'v' ];
} );
$seen['after'] = $ask();
\Nino\Filesystem::mutate( $appData, $file, static fn( mixed $state ): ?array => null );
$seen['aborted'] = $ask();
check( 'isLocked() is false before mutate(), true inside its callback, false after the write and false after a callback that answered null',
	$seen === [ 'before' => [ false, false, false ], 'inside' => [ true, true, true ], 'after' => [ false, false, false ], 'aborted' => [ false, false, false ] ] );

\Nino\Filesystem::lockFile( $appData, $file );
\Nino\Filesystem::putFileContent( $appData, $file, [ 'k' => 'w' ], true );
check( 'isLocked() is false after a write that lets the lock go', $ask() === [ false, false, false ] );

\Nino\Filesystem::removeDir( $sandbox );
ninoDone( $appData );
