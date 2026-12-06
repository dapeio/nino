<?php
declare(strict_types=1);

/**
 *	Nino										A compact filesystembased php framework
 *	filesystem-read-smoke.php		\Nino\Filesystem::getFileContent(): a file that is removed between the stat and the read answers
 *													$default and raises no warning (a second process removes and links three files in a loop, the reader
 *													runs under \Nino\Runtime::handleError()), a file that is not there stays $default, a parse error still
 *													throws, and a file rewritten with the same length in the same second is read anew - by a foreign
 *													writer and by a second appData of the same process, for .php, .json and other files.
 *
 *	Usage: php tests/filesystem-read-smoke.php
 */

// Worker mode - the second process of the race: removes three files and renames a finished one with an inode of its own into their place, round after
// round, until the reader says it is done (a signal file), at most 120 seconds. Arguments: racer, the directory, the signal file of the reader
if( ( $argv[1] ?? '' ) === 'racer' ) {

	[ , , $dir, $done ] = $argv;
	$until	= microtime( true ) + 120;
	$files	= [ 'race.php' => '<?php return [ \'round\' => 1 ];', 'race.json' => '{"round":1}', 'race.txt' => 'round 1' ];

	// The reader starts reading when this file is there
	file_put_contents( $done. '.racing', 'racing' );

	// The next file of each name is made before the name is removed, so that the stretch where the file is absent is a unlink() and a rename(), and
	// every round is a new inode: the reader meets a changed fingerprint and really reads, where the same inode would let it answer from its slot
	while( is_file( $done ) === false && microtime( true ) < $until ) {

		foreach( $files as $name => $content ) {

			file_put_contents( $dir. '/'. $name. '.next', $content );
			@unlink( $dir. '/'. $name );
			rename( $dir. '/'. $name. '.next', $dir. '/'. $name );
		}

		clearstatcache();
	}

	exit( 0 );
}

// Worker mode - the reader of the race, with the kernel alone and the handler of errors a request has (\Nino\Runtime::handleError(), which ends the request on
// a warning php raised itself). The line "survived" is not printed by a process that ended in a read. Arguments: reader, the directory, the signal file
if( ( $argv[1] ?? '' ) === 'reader' ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	[ , , $dir, $done ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;

	$gone	= 0;
	$bad	= 0;
	$until	= microtime( true ) + 60;

	while( is_file( $done. '.racing' ) === false && microtime( true ) < $until )
		clearstatcache();

	for( $read = 0; $read < 1500000; $read++ )
		foreach( [ '/race.php', '/race.json', '/race.txt' ] as $name ) {

			$content = \Nino\Filesystem::getFileContent( $appData, $name, 'GONE' );

			if( $content === 'GONE' )
				$gone++;
			elseif( is_array( $content ) === false && ( is_string( $content ) === false || preg_match( '/^round \d+$/', $content ) !== 1 ) )
				$bad++;
		}

	file_put_contents( $done, 'done' );
	echo "survived:". json_encode( [ $bad ] ). "\n";
	exit( 0 );
}

// Worker mode - the window between the stat() and the read, held open on purpose: a wrapper for the file protocol answers the second stat() of the
// file as the file system does and removes the file right after, so the read that follows finds it gone, under the handler of errors of a request. One line per
// file: the answer, or nothing from a process that ended in the read. With 'swallow' the handler of errors answers true to every error, which leaves no error for
// error_get_last() to name. Arguments: window, the directory, 'swallow' or nothing
if( ( $argv[1] ?? '' ) === 'window' ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );
	set_error_handler( ( $argv[3] ?? '' ) === 'swallow' ? static fn(): bool => true : [ \Nino\Runtime::class, 'handleError' ] );

	class ReadWindow {

		public static string $target	= '';
		public static int $stats			= 0;
		public $context;
		private $handle;

		public static function open( string $path ): void {

			self::$target	= $path;
			self::$stats	= 0;
			stream_wrapper_unregister( 'file' );
			stream_wrapper_register( 'file', self::class );
		}

		public static function close(): void {

			@stream_wrapper_restore( 'file' );
		}

		public function url_stat( string $path, int $flags ): array|false {

			stream_wrapper_restore( 'file' );
			$stat = ( $flags & STREAM_URL_STAT_QUIET ) !== 0 ? @stat( $path ) : stat( $path );

			if( $path === self::$target && ++self::$stats === 2 )
				unlink( $path );

			stream_wrapper_unregister( 'file' );
			stream_wrapper_register( 'file', self::class );

			return $stat;
		}

		public function stream_open( string $path, string $mode, int $options, ?string &$opened ): bool {

			stream_wrapper_restore( 'file' );
			// No fopen() of a file that is gone: its warning would name the errno, and the open of the wrapper has none to name
			clearstatcache( true, $path );
			$this->handle = is_file( $path ) === true ? fopen( $path, $mode ) : false;
			stream_wrapper_unregister( 'file' );
			stream_wrapper_register( 'file', self::class );

			return $this->handle !== false;
		}

		public function stream_read( int $count ): string|false { return fread( $this->handle, $count ); }
		public function stream_eof(): bool { return feof( $this->handle ); }
		public function stream_stat(): array|false { return fstat( $this->handle ); }
		public function stream_close(): void { fclose( $this->handle ); }
		public function stream_set_option( int $option, int $arg1, ?int $arg2 ): bool { return false; }
	}

	[ , , $dir ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;

	foreach( [ '/window.php' => '<?php return [ 1 ];', '/window.json' => '{"a":1}', '/window.txt' => 'text' ] as $name => $content ) {

		file_put_contents( $dir. $name, $content );
		ReadWindow::open( $dir. $name );
		$answer = \Nino\Filesystem::getFileContent( $appData, $name, 'GONE' );
		ReadWindow::close();
		echo $name. ':'. json_encode( $answer ). "\n";
	}

	echo "survived\n";
	exit( 0 );
}

// Worker mode - reads that must behave as they did: a file that is there and cannot be opened (the files have the mode 0, and the process is the user nobody where it started as root),
// and a file whose own code raises a warning. Text and json first, php last: the line "survived" is not printed by a process that ended in a read, which is what the
// handler of a request does with a warning. Arguments: unreadable|inner, the directory
if( in_array( $argv[1] ?? '', [ 'unreadable', 'inner' ], true ) ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	[ , $mode, $dir ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;

	// As root a mode 0 file can be opened all the same: the process becomes nobody. Another user cannot open it to begin with
	if( $mode === 'unreadable' && posix_geteuid() === 0 && ( posix_setgid( 65534 ) === false || posix_setuid( 65534 ) === false ) ) {
		echo "cannot become nobody\n";
		exit( 3 );
	}

	if( $mode === 'unreadable' )
		foreach( [ '/closed.txt', '/closed.json' ] as $name )
			echo $name. ':'. json_encode( \Nino\Filesystem::getFileContent( $appData, $name, 'GONE' ) ). "\n";

	echo "before\n";
	echo 'php:'. json_encode( \Nino\Filesystem::getFileContent( $appData, $mode === 'inner' ? '/inner.php' : '/closed.php', 'GONE' ) ). "\n";
	echo "survived\n";
	exit( 0 );
}

// Worker mode - a .php file that another writer renamed over with the same length and the same mtime, read by a process that has OPcache on (the parent
// starts it with opcache.enable_cli=1) and read the file before. The writer does not tell OPcache. One line: the three answers. Arguments: opcache, the directory
if( ( $argv[1] ?? '' ) === 'opcache' ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );

	[ , , $dir ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;
	$old = time() - 100;
	$answers = [ ini_get( 'opcache.enable_cli' ) ];

	foreach( [ '<?php return "aaaa";', '<?php return "bbbb";', '<?php return "cccc";' ] as $content ) {

		file_put_contents( $dir. '/opcache.php.new', $content );
		touch( $dir. '/opcache.php.new', $old );
		rename( $dir. '/opcache.php.new', $dir. '/opcache.php' );
		clearstatcache();
		$answers[] = \Nino\Filesystem::getFileContent( $appData, '/opcache.php' );
	}

	echo json_encode( $answers ). "\n";
	exit( 0 );
}

// Worker mode - mutate() over a file that is there and cannot be read (the files have the mode 0, and the process is the user nobody where it started as root),
// and over a file that is not there. One line per call: the answer and the number of times the callback ran, then whether the lock of the first file is free.
// Arguments: mutate, the directory, and 'php' for a .php file that cannot be opened
if( ( $argv[1] ?? '' ) === 'mutate' ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	[ , , $dir ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;

	if( posix_geteuid() === 0 && ( posix_setgid( 65534 ) === false || posix_setuid( 65534 ) === false ) ) {
		echo "cannot become nobody\n";
		exit( 3 );
	}

	// A .php file that cannot be opened ends the request in the include, as getFileContent() always did: the line "survived" is not printed, and the file is kept
	if( ( $argv[3] ?? '' ) === 'php' ) {
		echo "before\n";
		echo 'php:'. json_encode( \Nino\Filesystem::mutate( $appData, '/shut.php', static fn( mixed $state ): array => [ 'replaced' => true ], [] ) ). "\n";
		echo "survived\n";
		exit( 0 );
	}

	$ran = 0;

	foreach( [ '/shut.json' => [], '/shut.txt' => '', '/fresh.json' => [ 'start' => true ] ] as $name => $default ) {

		$ran = 0;
		$answer = \Nino\Filesystem::mutate( $appData, $name, static function( mixed $state ) use ( &$ran ): mixed {
			$ran++;
			return is_array( $state ) === true ? $state + [ 'added' => 1 ] : $state. 'added';
		}, $default );
		echo $name. ':'. json_encode( [ $answer, $ran ] ). "\n";
	}

	// The lock of a file that was not written is free: a second appData of this process takes it without waiting
	$second = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $second );
	$second['./nino/filesystem/path'] = $dir;
	echo 'lock:'. json_encode( [ \Nino\Filesystem::lockFile( $second, '/shut.json', false ), \Nino\Filesystem::lockFile( $second, '/shut.txt', false ) ] ). "\n";
	echo "survived\n";
	exit( 0 );
}

// Worker mode - a write by a host that restricts the OPcache API (the parent starts it with opcache.enable_cli=1 and opcache.restrict_api set to another path), under the
// handler of errors of a request. One line per write, then "survived", which a process that ended in a warning does not print. Arguments: restricted, the directory
if( ( $argv[1] ?? '' ) === 'restricted' ) {

	require __DIR__. '/../_nino/Nino.php';
	class_exists( \Nino\Runtime::class );
	class_exists( \Nino\Filesystem::class );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	[ , , $dir ] = $argv;
	$appData = [ './nino/uid' => $dir ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path'] = $dir;

	echo 'restrict_api:'. ini_get( 'opcache.restrict_api' ). "\n";
	echo 'put:'. json_encode( \Nino\Filesystem::putFileContent( $appData, '/restricted.php', [ 'a' => 1 ] ) ). "\n";
	echo 'mutate:'. json_encode( \Nino\Filesystem::mutate( $appData, '/restricted.json', static fn( mixed $state ): array => $state + [ 'b' => 2 ], [] ) ). "\n";
	echo 'atomic:'. json_encode( \Nino\Filesystem::writeAtomic( $dir. '/restricted.txt', 'text' ) ). "\n";
	mkdir( $dir. '/tree' );
	file_put_contents( $dir. '/tree/one.php', '<?php return 1;' );
	echo 'invalidate:'. json_encode( \Nino\Features::invalidateOpcache( $dir ) ). "\n";
	echo "survived\n";
	exit( 0 );
}

require __DIR__. '/harness.php';

$appData	= ninoSandbox( 'filesystem-read' );
$sandbox	= ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";

$old = 1700000000;

// A file that is not there, and one that is gone after it was read
check( 'a file that is not there answers $default', \Nino\Filesystem::getFileContent( $appData, '/absent.php', 'D' ) === 'D' );

foreach( [ '/gone.php' => [ 'a' => 1 ], '/gone.json' => [ 'a' => 1 ], '/gone.txt' => 'text' ] as $name => $content ) {

	\Nino\Filesystem::putFileContent( $appData, $name, $content );
	$first = \Nino\Filesystem::getFileContent( $appData, $name, 'D' );
	unlink( \Nino\Filesystem::path( $appData, $name ) );
	check( 'a '. substr( $name, -4 ). ' file read and then removed answers $default', $first === $content && \Nino\Filesystem::getFileContent( $appData, $name, 'D' ) === 'D' );
}

// A file that is there and cannot be opened, and a warning of the file's own code, are not a file that is gone
file_put_contents( $sandbox. '/closed.php', '<?php return [ "a" => 1 ];' );
file_put_contents( $sandbox. '/closed.txt', 'text' );
file_put_contents( $sandbox. '/closed.json', '{"a":1}' );
file_put_contents( $sandbox. '/inner.php', '<?php return [ "a" => $notDefined ];' );

foreach( [ 'closed.php', 'closed.txt', 'closed.json' ] as $closed )
	chmod( $sandbox. '/'. $closed, 0 );

chmod( $sandbox, 0755 );

$run = static function( string $mode ) use ( $sandbox ): array {

	$process = proc_open( [ PHP_BINARY, __FILE__, $mode, $sandbox ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$said = stream_get_contents( $pipes[1] );
	stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );

	return [ $said ];
};
[ $unreadable ] = $run( 'unreadable' );
check( 'a text file that is there and cannot be opened answers an empty text, as a read that fails always did, and a .json answers $default', str_contains( $unreadable, "/closed.txt:\"\"\n" ) && str_contains( $unreadable, "/closed.json:\"GONE\"\n" ) );
check( 'a .php file that is there and cannot be opened ends the request through the handler of errors: no answer of $default that a writer would build on', str_contains( $unreadable, "before\n" ) === true && str_contains( $unreadable, "php:" ) === false && str_contains( $unreadable, "survived" ) === false );
[ $inner ] = $run( 'inner' );
check( 'a warning raised by the code of an included file ends the request through the handler of errors and is not taken for a file that is gone', str_contains( $inner, "before\n" ) === true && str_contains( $inner, "php:" ) === false && str_contains( $inner, "survived" ) === false );

// A .php file whose content is false is content, and what putFileContent() stores as the fingerprint is what the next read computes
$other = $appData;
unset( $other['./nino/filesystem/cache'] );
\Nino\Filesystem::putFileContent( $appData, '/falsy.php', false );
$stat = stat( \Nino\Filesystem::path( $appData, '/falsy.php' ) );
check( 'putFileContent() stores the modification time, change time, size and inode of the file it wrote', $appData['./nino/filesystem/cache']['/falsy.php']['fstat'] === [ 'mtime' => $stat['mtime'], 'ctime' => $stat['ctime'], 'size' => $stat['size'], 'ino' => $stat['ino'] ] );
check( 'a .php file that returns false answers false, not $default, from the slot and from disk', \Nino\Filesystem::getFileContent( $appData, '/falsy.php', 'D' ) === false && \Nino\Filesystem::getFileContent( $other, '/falsy.php', 'D' ) === false );

// A file whose own code fails to open a path that starts with its own: not a file that is gone, and no state to build a write on
file_put_contents( $sandbox. '/sibling.php', '<?php $local = @include __FILE__. ".local"; $cache = @file_get_contents( __FILE__. ".cache" ); return [ "a" => 1, "b" => 2 ];' );
$sibling = \Nino\Filesystem::mutate( $appData, '/sibling.php', static fn( mixed $state ): array => $state + [ 'c' => 3 ] );
check( 'a .php file whose own code opens a missing sibling path answers its content, so that a mutate() keeps what it holds', $sibling === true && ( include $sandbox. '/sibling.php' ) === [ 'a' => 1, 'b' => 2, 'c' => 3 ] );

// A file removed between the stat and the read
$window = static function( string $handler ) use ( $sandbox ): array {

	$process = proc_open( [ PHP_BINARY, __FILE__, 'window', $sandbox, $handler ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$said = stream_get_contents( $pipes[1] );
	$err = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );

	return [ $said, $err ];
};
[ $windowSaid, $windowErr ] = $window( '' );
check( 'a .php file removed between the stat and the include answers $default, and the process under the handler of errors of a request survives', str_contains( $windowSaid, "/window.php:\"GONE\"\n" ) && str_contains( $windowSaid, "survived\n" ) );
check( 'a .json file removed between the stat and the read answers $default', str_contains( $windowSaid, "/window.json:\"GONE\"\n" ) );
check( 'a .txt file removed between the stat and the read answers $default', str_contains( $windowSaid, "/window.txt:\"GONE\"\n" ) );
check( '...and the process said nothing on its error stream', $windowErr === '' );
[ $windowSaid ] = $window( 'swallow' );
check( 'the three answer $default also where the handler of errors swallows every error', $windowSaid === "/window.php:\"GONE\"\n/window.json:\"GONE\"\n/window.txt:\"GONE\"\nsurvived\n" );

// The race, with a second process
$racerDir = $sandbox. '/race';
mkdir( $racerDir );
$signal		= $sandbox. '/reader-done';
$racer		= proc_open( [ PHP_BINARY, __FILE__, 'racer', $racerDir, $signal ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $racerPipes );
$reader		= proc_open( [ PHP_BINARY, __FILE__, 'reader', $racerDir, $signal ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $readerPipes );
$said			= stream_get_contents( $readerPipes[1] );
$readerErr	= stream_get_contents( $readerPipes[2] );
file_put_contents( $signal, 'done' );
stream_get_contents( $racerPipes[1] );
stream_get_contents( $racerPipes[2] );
fclose( $readerPipes[1] );
fclose( $readerPipes[2] );
fclose( $racerPipes[1] );
fclose( $racerPipes[2] );
proc_close( $reader );
proc_close( $racer );
check( 'a reader under the handler of errors of a request, against a process that keeps removing and renaming the three files: no warning ends it, every answer is content or $default', $said === "survived:[0]\n" );
check( '...and it said nothing on its error stream', $readerErr === '' );

// The same length in the same second
$write = static function( array &$appData, string $name, string $content ) use ( $old ): void {

	$path = \Nino\Filesystem::path( $appData, $name );
	\Nino\Filesystem::writeAtomic( $path, $content );
	touch( $path, $old );
	clearstatcache( true, $path );
};

foreach( [ '/same.php' => [ '<?php return "aaaa";', '<?php return "bbbb";', 'aaaa', 'bbbb' ], '/same.json' => [ '"aaaa"', '"bbbb"', 'aaaa', 'bbbb' ], '/same.txt' => [ 'aaaa', 'bbbb', 'aaaa', 'bbbb' ] ] as $name => [ $one, $two, $readOne, $readTwo ] ) {

	$write( $appData, $name, $one );
	$first = \Nino\Filesystem::getFileContent( $appData, $name );
	$write( $appData, $name, $two );
	$second = \Nino\Filesystem::getFileContent( $appData, $name );
	check( 'a '. substr( $name, -4 ). ' file rewritten by another writer with the same length in the same second is read anew by the process that read it', $first === $readOne && $second === $readTwo );

	// Written by this process through a second appData (two writers), read by the first
	$other = $appData;
	unset( $other['./nino/filesystem/cache'] );
	\Nino\Filesystem::putFileContent( $other, $name, 'cccc' );
	touch( \Nino\Filesystem::path( $appData, $name ), $old );
	clearstatcache( true );
	check( '...and one made through a second appData of the same process', \Nino\Filesystem::getFileContent( $appData, $name ) === 'cccc' );
}

// OPcache
$opcache = proc_open( [ PHP_BINARY, '-d', 'opcache.enable_cli=1', __FILE__, 'opcache', $sandbox ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $opcachePipes );
$opcacheSaid = stream_get_contents( $opcachePipes[1] );
stream_get_contents( $opcachePipes[2] );
fclose( $opcachePipes[1] );
fclose( $opcachePipes[2] );
proc_close( $opcache );
check( 'a .php file renamed over by a writer that does not tell OPcache, with the same length and the same mtime, is read anew with OPcache on', $opcacheSaid === "[\"1\",\"aaaa\",\"bbbb\",\"cccc\"]\n" );

// A parse error still throws, and the broken file is not cached as read
\Nino\Filesystem::putFileContent( $appData, '/broken.php', [ 'ok' => true ] );
\Nino\Filesystem::getFileContent( $appData, '/broken.php' );
\Nino\Filesystem::writeAtomic( \Nino\Filesystem::path( $appData, '/broken.php' ), '<?php return [ ;' );
$threw = false;

try {
	\Nino\Filesystem::getFileContent( $appData, '/broken.php' );
}
catch( \ParseError $e ) {
	$threw = true;
}

check( 'a .php file with a parse error still throws', $threw === true );

// mutate() over a file that is there and cannot be read writes nothing; a file that is not there is made from the default
$shut = $sandbox. '/shut';
mkdir( $shut. '/data', 0777, true );
chmod( $shut, 0777 );
chmod( $shut. '/data', 0777 );
file_put_contents( $shut. '/shut.json', '{"keep":"json"}' );
file_put_contents( $shut. '/shut.txt', 'keep text' );
file_put_contents( $shut. '/shut.php', '<?php return [ "keep" => "php" ];' );
chmod( $shut. '/shut.json', 0 );
chmod( $shut. '/shut.txt', 0 );
chmod( $shut. '/shut.php', 0 );
$mutate = proc_open( [ PHP_BINARY, __FILE__, 'mutate', $shut ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $mutatePipes );
$mutateSaid = stream_get_contents( $mutatePipes[1] );
stream_get_contents( $mutatePipes[2] );
fclose( $mutatePipes[1] );
fclose( $mutatePipes[2] );
proc_close( $mutate );
chmod( $shut. '/shut.json', 0600 );
chmod( $shut. '/shut.txt', 0600 );
check( 'mutate() of a .json file and of a text file that are there and cannot be read answers false and does not run the callback', str_contains( $mutateSaid, "/shut.json:[false,0]\n" ) && str_contains( $mutateSaid, "/shut.txt:[false,0]\n" ) );
check( '...the bytes of both files are as they were', file_get_contents( $shut. '/shut.json' ) === '{"keep":"json"}' && file_get_contents( $shut. '/shut.txt' ) === 'keep text' );
check( '...and their locks are free', str_contains( $mutateSaid, "lock:[true,true]\n" ) && str_contains( $mutateSaid, "survived\n" ) );
$mutatePhp = proc_open( [ PHP_BINARY, __FILE__, 'mutate', $shut, 'php' ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $mutatePhpPipes );
$mutatePhpSaid = stream_get_contents( $mutatePhpPipes[1] );
stream_get_contents( $mutatePhpPipes[2] );
fclose( $mutatePhpPipes[1] );
fclose( $mutatePhpPipes[2] );
proc_close( $mutatePhp );
chmod( $shut. '/shut.php', 0600 );
check( 'mutate() of a .php file that is there and cannot be opened ends the request through the handler of errors, as the read does, and keeps the file', $mutatePhpSaid === "before\n" && ( include $shut. '/shut.php' ) === [ 'keep' => 'php' ] );
check( 'mutate() of a file that is not there runs the callback on the default and writes it', str_contains( $mutateSaid, "/fresh.json:[true,1]\n" ) && json_decode( (string) file_get_contents( $shut. '/fresh.json' ), true ) === [ 'start' => true, 'added' => 1 ] );

// A write by a host that restricts the OPcache API
$restricted = $sandbox. '/restricted';
mkdir( $restricted );
$run = proc_open( [ PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.restrict_api='. $sandbox. '/nowhere', __FILE__, 'restricted', $restricted ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $runPipes );
$restrictedSaid = stream_get_contents( $runPipes[1] );
stream_get_contents( $runPipes[2] );
fclose( $runPipes[1] );
fclose( $runPipes[2] );
proc_close( $run );
check( 'with opcache.restrict_api set to another path, putFileContent(), mutate() and writeAtomic() write and the request under the handler of errors goes on', str_contains( $restrictedSaid, "restrict_api:". $sandbox. "/nowhere\n" ) && str_contains( $restrictedSaid, "put:true\nmutate:true\natomic:true\ninvalidate:null\nsurvived\n" ) );
check( 'with opcache.restrict_api set to another path, Features::invalidateOpcache() of a directory with a php file ends without a warning and the request goes on', str_contains( $restrictedSaid, "invalidate:null\nsurvived\n" ) && str_contains( $restrictedSaid, "restrict_api:". $sandbox. "/nowhere\n" ) );
check( '...the three files are on disk', ( include $restricted. '/restricted.php' ) === [ 'a' => 1 ] && json_decode( (string) file_get_contents( $restricted. '/restricted.json' ), true ) === [ 'b' => 2 ] && file_get_contents( $restricted. '/restricted.txt' ) === 'text' );

ninoDone( $appData );
