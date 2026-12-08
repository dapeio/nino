<?php
declare(strict_types=1);

/**
 *	Nino										A compact filesystembased php framework
 *	filesystem-read-smoke.php		\Nino\Filesystem::mutate() over a file that is there and cannot be read writes nothing, a file that is not there is
 *													made from the default, and a write by a host that restricts the OPcache API goes on.
 *
 *	Usage: php tests/filesystem-read-smoke.php
 */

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
