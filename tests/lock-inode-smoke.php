<?php
declare(strict_types=1);

/**
 *	Nino									A compact filesystembased php framework
 *	lock-inode-smoke.php	\Nino\Filesystem::lockFile(): a lock holds only while its lock file is the one that was locked. A lock file that is
 *												removed while one process holds the lock and another waits for it - by Cache::_invalidate(), a person or a restore -
 *												does not let the waiter in beside a process that came after the removal: the waiter finds that its handle is not
 *												the file at the path any more and takes the lock of the new one. Three real php processes, held at the lock by
 *												signal files and by the lock table of the kernel (/proc/locks), many rounds, no time limit as a verdict. $wait
 *												false answers at once, a lock file that is missing is made, and Cache::_invalidate() removes the lock files of
 *												the pages that nobody holds and keeps the one that is held.
 *
 *	Usage: php tests/lock-inode-smoke.php
 */

// Worker mode - the kernel alone, one role of the race. Arguments: worker, the sandbox, the role, the directory of the signal files, the round
if( ( $argv[1] ?? '' ) === 'worker' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $role, $signals, $round ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';

	$signal	= static fn( string $name ): bool => touch( $signals. '/'. $name );
	$seen		= static function( string $name ) use ( $signals ): bool { clearstatcache( true, $signals. '/'. $name ); return file_exists( $signals. '/'. $name ); };
	// A guard against a hang, not a verdict: a signal that never comes ends the worker
	$await	= static function( string $name ) use ( $seen ): void { for( $try = 0; $try < 30000 && $seen( $name ) === false; $try++ ) usleep( 1000 ); };
	$file		= '/data/race-'. $round. '.json';

	if( $role === 'nowait' ) {

		$started = microtime( true );
		$answer = \Nino\Filesystem::lockFile( $appData, $file, false );
		echo json_encode( [ 'answer' => $answer, 'seconds' => microtime( true ) - $started ] );
		exit( 0 );
	}

	$signal( $role. '-start' );

	if( \Nino\Filesystem::lockFile( $appData, $file ) === false ) {
		$signal( $role. '-failed' );
		exit( 1 );
	}

	$signal( $role. '-in' );
	$await( $role. '-go' );
	\Nino\Filesystem::unlockFile( $appData, $file );
	$signal( $role. '-out' );
	exit( 0 );
}

// Worker mode - holds the lock of one file until it is told to let go. Arguments: hold, the sandbox, the virtual path, the directory of the signal files
if( ( $argv[1] ?? '' ) === 'hold' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $file, $signals ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';

	if( \Nino\Filesystem::lockFile( $appData, $file ) === false )
		exit( 1 );

	touch( $signals. '/hold-in' );

	// A guard against a hang, not a verdict
	for( $try = 0; $try < 30000 && file_exists( $signals. '/hold-go' ) === false; $try++ ) {
		usleep( 1000 );
		clearstatcache( true, $signals. '/hold-go' );
	}

	exit( 0 );
}

// Worker mode - writers of one cache page and one that invalidates the cache, as the requests of a site are. Arguments: pages, the sandbox, the role, the rounds
if( ( $argv[1] ?? '' ) === 'pages' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $role, $rounds ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';
	$bad		= 0;
	$torn		= 0;

	for( $round = 0; $round < (int) $rounds; $round++ ) {

		if( $role === 'invalidate' ) {
			\Nino\Modules\Cache::_invalidate( $appData );
			continue;
		}

		$body = str_repeat( $role. chr( 97 + $round % 26 ), 5000 );

		if( \Nino\Filesystem::putFileContent( $appData, '/data/cache/page.php', [ 'body' => $body ] ) === false )
			$bad++;

		$read = @include $sandbox. '/private/data/cache/page.php';

		if( is_array( $read ) === true && $read !== [] && ( strlen( (string) ( $read['body'] ?? '' ) ) !== 10000 || $read['body'] !== str_repeat( substr( (string) $read['body'], 0, 2 ), 5000 ) ) )
			$torn++;

		unset( $appData['./nino/filesystem/cache'] );
	}

	echo $bad. ' '. $torn;
	exit( 0 );
}

require __DIR__. '/harness.php';

/**
 *	The file protocol of php for a moment, with one seam: the lock of a file that was opened for reading is preceded by what a test names - the moment between
 *	the opening of a lock file and the lock on it, in which another process can remove the file and make a new one. Everything else is what php does itself
 */
final class LockSeamFs {

	public $context;

	// function( string $path ): void, called once before the first lock of a file whose name ends in .lock and holds $only
	public static ?\Closure $beforeLock = null;
	public static string $only = '';

	private $handle	= null;
	private $dir		= null;
	private string $path = '';

	public static function on( \Closure $beforeLock, string $only = '' ): void {
		self::$beforeLock = $beforeLock;
		self::$only = $only;
		stream_wrapper_unregister( 'file' );
		stream_wrapper_register( 'file', self::class );
	}

	public static function off(): void {
		stream_wrapper_restore( 'file' );
	}

	private static function real( callable $call ): mixed {
		stream_wrapper_restore( 'file' );

		try {
			return $call();
		}
		finally {
			stream_wrapper_unregister( 'file' );
			stream_wrapper_register( 'file', self::class );
		}
	}

	public function stream_open( string $path, string $mode, int $options, ?string &$opened ): bool {
		$this->path		= $path;
		$this->handle	= self::real( static fn(): mixed => @fopen( $path, $mode ) );

		return $this->handle !== false;
	}

	public function stream_read( int $count ): string|false { return fread( $this->handle, $count ); }
	public function stream_write( string $data ): int { return (int) fwrite( $this->handle, $data ); }
	public function stream_eof(): bool { return feof( $this->handle ); }
	public function stream_tell(): int { return (int) ftell( $this->handle ); }
	public function stream_seek( int $offset, int $whence ): bool { return fseek( $this->handle, $offset, $whence ) === 0; }
	public function stream_flush(): bool { return fflush( $this->handle ); }
	public function stream_close(): void { fclose( $this->handle ); }
	public function stream_stat(): array|false { return fstat( $this->handle ); }
	public function stream_set_option( int $option, int $arg1, ?int $arg2 ): bool { return false; }

	public function stream_lock( int $operation ): bool {

		if( self::$beforeLock !== null && str_ends_with( $this->path, '.lock' ) === true && str_contains( $this->path, self::$only ) === true ) {

			$seam = self::$beforeLock;
			$path = $this->path;
			self::$beforeLock = null;
			self::real( static fn(): mixed => $seam( $path ) );
		}

		return flock( $this->handle, $operation );
	}

	public function url_stat( string $path, int $flags ): array|false {
		return self::real( static fn(): mixed => ( $flags & STREAM_URL_STAT_LINK ) !== 0 ? @lstat( $path ) : @stat( $path ) );
	}

	public function dir_opendir( string $path, int $options ): bool {
		$this->dir = self::real( static fn(): mixed => @opendir( $path ) );

		return $this->dir !== false;
	}

	public function dir_readdir(): string|false { return readdir( $this->dir ); }
	public function dir_rewinddir(): bool { rewinddir( $this->dir ); return true; }
	public function dir_closedir(): bool { closedir( $this->dir ); return true; }
	public function unlink( string $path ): bool { return self::real( static fn(): mixed => @unlink( $path ) ); }
	public function rename( string $from, string $to ): bool { return self::real( static fn(): mixed => @rename( $from, $to ) ); }
	public function mkdir( string $path, int $mode, int $options ): bool { return self::real( static fn(): mixed => @mkdir( $path, $mode, ( $options & STREAM_MKDIR_RECURSIVE ) !== 0 ) ); }
	public function rmdir( string $path, int $options ): bool { return self::real( static fn(): mixed => @rmdir( $path ) ); }
	public function stream_metadata( string $path, int $option, mixed $value ): bool {
		return $option === STREAM_META_ACCESS ? self::real( static fn(): mixed => @chmod( $path, (int) $value ) ) : false;
	}
}

$appData	= ninoSandbox( 'lock-inode' );
$sandbox	= ninoSandboxDir( $appData );
$locks		= $sandbox. '/private/data/.locks';

/** The lock files there are, by name */
$lockFiles = static fn(): array => array_map( 'basename', glob( $locks. '/*.lock' ) ?: [] );

/** The processes a probe started: killed and reaped at the end of it, whatever came of it */
$children = [];

$start = static function( string $role, string $signals, int $round ) use ( $sandbox, &$children ): void {

	$children[$role] = proc_open( [ PHP_BINARY, __FILE__, 'worker', $sandbox, $role, $signals, (string) $round ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$children[$role] = [ 'process' => $children[$role], 'pipes' => $pipes ];
};

$reap = static function() use ( &$children ): void {

	foreach( $children as $child ) {
		foreach( $child['pipes'] as $pipe )
			fclose( $pipe );
		proc_terminate( $child['process'] );
		proc_close( $child['process'] );
	}

	$children = [];
};

/** Wait for a signal file; the number of tries only keeps a hang from lasting, it is no verdict */
$wait = static function( string $signals, string $name ): bool {

	for( $try = 0; $try < 30000; $try++ ) {

		clearstatcache( true, $signals. '/'. $name );

		if( file_exists( $signals. '/'. $name ) === true )
			return true;

		usleep( 1000 );
	}

	return false;
};

/** How many processes the kernel lists as blocked on the file of an inode (a line "-> FLOCK" of /proc/locks) */
$blocked = static function( int $inode ): int {

	$count = 0;

	foreach( file( '/proc/locks', FILE_IGNORE_NEW_LINES ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/:'. $inode. ' /', $line ) === 1 )
			$count++;

	return $count;
};

echo "A waiter and a process that comes after the removal of the lock file are never in together\n";

if( is_readable( '/proc/locks' ) === false ) {
	check( 'the lock table of the kernel (/proc/locks) can be read', false );
	ninoDone( $appData );
}

$rounds		= 25;
$overlaps	= 0;

/** A step of the race that did not come: a worker that failed to lock, or a signal that did not arrive. Says so with a FAIL line and ends the suite */
$broken = static function( string $what ) use ( $reap, &$appData ): never {

	check( $what, false );
	$reap();
	ninoDone( $appData );
};

/** Wait until a condition holds; ends the suite at once when a worker says that it failed to lock, and when the signals do not come */
$until = static function( callable $condition, string $signals, string $what, int $round ) use ( $broken ): void {

	for( $try = 0; $try < 30000; $try++ ) {

		if( $condition() === true )
			return;

		foreach( [ 'B', 'C', 'D' ] as $role ) {

			clearstatcache( true, $signals. '/'. $role. '-failed' );

			if( file_exists( $signals. '/'. $role. '-failed' ) === true )
				$broken( "round $round: $role failed to lock while the test waited for $what" );
		}

		usleep( 1000 );
	}

	$broken( "round $round: $what did not come" );
};

$seen = static function( string $signals, string $name ): callable {

	return static function() use ( $signals, $name ): bool {

		clearstatcache( true, $signals. '/'. $name );

		return file_exists( $signals. '/'. $name );
	};
};

for( $round = 0; $round < $rounds; $round++ ) {

	$signals = $sandbox. '/signals-'. $round;
	mkdir( $signals );
	$before = $lockFiles();

	// A holds the lock
	$start( 'A', $signals, $round );
	$until( $seen( $signals, 'A-in' ), $signals, 'A holding the lock', $round );

	$new = array_values( array_diff( $lockFiles(), $before ) );

	if( count( $new ) !== 1 )
		$broken( "round $round: A made ". count( $new ). ' lock files, not one' );

	$lockPath	= $locks. '/'. $new[0];
	$inode1		= (int) fileinode( $lockPath );

	// B waits for it - on the file that is there
	$start( 'B', $signals, $round );
	$until( static fn(): bool => $blocked( $inode1 ) > 0, $signals, 'B waiting for the lock file of A', $round );

	// The lock file goes while A holds it and B waits; C comes after it and holds the new file
	unlink( $lockPath );
	$start( 'C', $signals, $round );
	$until( $seen( $signals, 'C-in' ), $signals, 'C holding the lock', $round );

	clearstatcache( true, $lockPath );
	$inode2 = (int) @fileinode( $lockPath );

	// A lets go: B wakes on the file that was removed, and is blocked on the new one - or is in beside C
	touch( $signals. '/A-go' );
	$until( static fn(): bool => file_exists( $signals. '/B-in' ) === true || $blocked( $inode2 ) > 0, $signals, 'B waiting for the lock file of C', $round );

	clearstatcache( true, $signals. '/B-in' );
	$both = file_exists( $signals. '/B-in' );

	// The lock file goes a second time, while C holds it and B waits; D comes after it and holds the newer file
	unlink( $lockPath );
	$start( 'D', $signals, $round );
	$until( $seen( $signals, 'D-in' ), $signals, 'D holding the lock', $round );

	clearstatcache( true, $lockPath );
	$inode3 = (int) @fileinode( $lockPath );

	// C lets go: B wakes on the second file that was removed, and is blocked on the newest one - or is in beside D
	touch( $signals. '/C-go' );
	$until( static fn(): bool => file_exists( $signals. '/B-in' ) === true || $blocked( $inode3 ) > 0, $signals, 'B waiting for the lock file of D', $round );

	clearstatcache( true, $signals. '/B-in' );

	if( $both === true || file_exists( $signals. '/B-in' ) === true )
		$overlaps++;

	// D lets go; B is in after it, and lets go
	touch( $signals. '/D-go' );
	$until( $seen( $signals, 'B-in' ), $signals, 'B in after D', $round );
	touch( $signals. '/B-go' );
	$until( $seen( $signals, 'B-out' ), $signals, 'B letting go', $round );

	$reap();
}

check( "$rounds rounds of A holds, B waits, the lock file is removed, C holds, A lets go, the lock file is removed, D holds, C lets go: B is never in beside C or D ($overlaps rounds with both in)", $overlaps === 0 );

echo "\nA lock file that is gone is made, and the waiting is the caller's\n";

$signals = $sandbox. '/signals-missing';
mkdir( $signals );
$before = $lockFiles();
$start( 'A', $signals, 900 );
$wait( $signals, 'A-in' );
check( 'guard: a lock on a file whose lock file is not there makes the lock file and holds it', count( array_diff( $lockFiles(), $before ) ) === 1 );

$run = proc_open( [ PHP_BINARY, __FILE__, 'worker', $sandbox, 'nowait', $signals, '900' ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
$said = json_decode( (string) stream_get_contents( $pipes[1] ), true );
proc_close( $run );
check( '$wait false answers false while another process holds the lock', is_array( $said ) === true && $said['answer'] === false );

touch( $signals. '/A-go' );
$wait( $signals, 'A-out' );
$reap();

$run = proc_open( [ PHP_BINARY, __FILE__, 'worker', $sandbox, 'nowait', $signals, '900' ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
$said = json_decode( (string) stream_get_contents( $pipes[1] ), true );
proc_close( $run );
check( 'guard: ...and true once it is let go', is_array( $said ) === true && $said['answer'] === true );

echo "\nA lock that this process holds\n";

$app = $appData;
$answer = \Nino\Filesystem::lockFile( $app, '/data/own.json' );
$path = $locks. '/'. sha1( \Nino\Filesystem::lockKey( $app, '/data/own.json' ) ). '.lock';
clearstatcache( true, $path );
$handle = $app['./nino/filesystem/locks'][\Nino\Filesystem::lockKey( $app, '/data/own.json' )] ?? null;
check( 'guard: the handle it holds is the file at the path of the lock file (device and inode)', $answer === true && is_resource( $handle ) === true && fstat( $handle )['ino'] === stat( $path )['ino'] && fstat( $handle )['dev'] === stat( $path )['dev'] );
check( 'guard: ...and a second call for the same file answers true and keeps the handle', \Nino\Filesystem::lockFile( $app, '/data/own.json' ) === true && $app['./nino/filesystem/locks'][\Nino\Filesystem::lockKey( $app, '/data/own.json' )] === $handle );
\Nino\Filesystem::unlockFile( $app, '/data/own.json' );
check( 'guard: ...and the lock is let go', \Nino\Filesystem::isLocked( $app, '/data/own.json' ) === false );

echo "\nCache::_invalidate() and the lock files of the pages\n";

$cache = $appData;
\Nino\Filesystem::putFileContent( $cache, '/data/cache/free.php', [ 'body' => 'one' ] );
\Nino\Filesystem::putFileContent( $cache, '/data/cache/held.php', [ 'body' => 'two' ] );
$freeLock = $locks. '/'. sha1( '/data/cache/free.php' ). '.lock';
$heldLock = $locks. '/'. sha1( '/data/cache/held.php' ). '.lock';
check( 'guard: a page that is written leaves its lock file', is_file( $freeLock ) === true && is_file( $heldLock ) === true );

$signals = $sandbox. '/signals-held';
mkdir( $signals );
$holder = proc_open( [ PHP_BINARY, __FILE__, 'hold', $sandbox, '/data/cache/held.php', $signals ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $holderPipes );
$children['hold'] = [ 'process' => $holder, 'pipes' => $holderPipes ];
$wait( $signals, 'hold-in' );
\Nino\Modules\Cache::_invalidate( $cache );
check( 'the pages are dropped, the lock file of a page nobody holds is removed and the one of a page that is held stays', is_dir( $sandbox. '/private/data/cache' ) === false && is_file( $freeLock ) === false && is_file( $heldLock ) === true );
touch( $signals. '/hold-go' );
$reap();

// Two invalidations meet: the one has opened the lock file of a page and not locked it, the other has removed it and a writer has made a new one and holds it.
// The seam is that moment (the file protocol of php, before the lock). The lock file at the path is the writer's and stays
$cache2		= $appData;
\Nino\Filesystem::putFileContent( $cache2, '/data/cache/seam.php', [ 'body' => 'three' ] );
$seamLock	= $locks. '/'. sha1( '/data/cache/seam.php' ). '.lock';
$writer		= null;

// Only the lock file of that page: the drop writes its mark under a lock of its own first
LockSeamFs::on( static function( string $path ) use ( &$writer ): void {

	// Another invalidation removed the lock file, and a writer made a new one and locked it
	unlink( $path );
	$writer = fopen( $path, 'c' );
	flock( $writer, LOCK_EX );
}, sha1( '/data/cache/seam.php' ) );

\Nino\Modules\Cache::_invalidate( $cache2 );
LockSeamFs::off();
clearstatcache( true, $seamLock );
check( 'a lock file that was replaced between its opening and its lock by an invalidation is not removed by the other: the new file stays, the writer\'s',
	is_resource( $writer ) === true && is_file( $seamLock ) === true && fstat( $writer )['ino'] === stat( $seamLock )['ino'] );

if( is_resource( $writer ) === true ) {
	flock( $writer, LOCK_UN );
	fclose( $writer );
}

echo "\nTwo writers of a cache page, and the cache dropped meanwhile\n";

// What the writers of a page do: each answer is "false-writes torn-reads". A page is replaced whole, so a read is one writer's content or the page is not there;
// a write answers false where the directory of the pages was removed under it, which is the page not stored, and nothing else
$run = static function( array $roles ) use ( $sandbox ): array {

	$procs = [];
	foreach( $roles as $role ) {
		$process = proc_open( [ PHP_BINARY, __FILE__, 'pages', $sandbox, $role, '60' ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
		$procs[$role] = [ $process, $pipes ];
	}

	$answers = [];
	foreach( $procs as $role => [ $process, $pipes ] ) {
		$answers[$role] = trim( stream_get_contents( $pipes[1] ) );
		proc_close( $process );
	}

	return $answers;
};

$answers = $run( [ 'W', 'X' ] );
check( 'measurement: two processes that write one page 60 times each: every write answers true and every read is one writer\'s page whole ('. json_encode( $answers ). ')', $answers === [ 'W' => '0 0', 'X' => '0 0' ] );

$answers = $run( [ 'Y', 'Z', 'invalidate' ] );
check( 'measurement: ...with a third that drops the cache all the while: no read is a page that is not one writer\'s whole', str_ends_with( $answers['Y'], ' 0' ) && str_ends_with( $answers['Z'], ' 0' ) );

ninoDone( $appData );
