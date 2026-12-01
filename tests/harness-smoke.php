<?php
declare(strict_types=1);
/**
 *	Nino
 *	harness-smoke.php		The end of a suite of the PHP tests: what tests/harness.php leaves of the sandboxes a process made when the process ends -
 *								with ninoDone(), with an exit() of its own, with an exception nothing catches, in a fatal error (with the log of the
 *								request on, which writes into the sandbox as the process ends), with a sandbox the suite took away itself, as a
 *								child of pcntl_fork() that makes one and as one that is left alone, and where pcntl is there, when the process is
 *								sent SIGTERM or SIGINT, also while a shutdown function of the suite runs; a process that ignores SIGHUP is left running
 *								by it. Each case is a child of this file in a temporary directory of its own (sys_temp_dir), which makes two
 *								sandboxes and ends one way or another; what is read is its status, its output and what is left in the directory.
 *
 *	Usage: php tests/harness-smoke.php
 */

// A child of this file: two sandboxes, then the end that the mode names
if( ( $argv[1] ?? '' ) === 'child' ) {

	require __DIR__. '/harness.php';

	// A shutdown function of the suite that is registered after the harness is included and before the first sandbox: the signal comes
	// while it runs, and is read there
	if( ( $argv[2] ?? '' ) === 'shutdownterm' )
		register_shutdown_function( static function(): void {

			echo "ready\n";
			fgets( STDIN );
			pcntl_signal_dispatch();
			echo "the shutdown function ended\n";
		} );

	$one = ninoSandbox( 'harness-one' );
	$two = ninoSandbox( 'harness-two' );
	file_put_contents( ninoSandboxDir( $two ). '/file', 'x' );

	// A child that waits for the signal it is sent. The time is the end of a child that no signal reaches, not what a check rests on
	$wait = static function( bool $say = true ): never {

		if( $say === true )
			echo "ready\n";

		$until = microtime( true ) + 30;

		while( microtime( true ) < $until )
			usleep( 1000 );

		exit( 99 );
	};

	switch( $argv[2] ?? '' ) {

		case 'done':
			ninoDone( $one );

		case 'throw':
			throw new \RuntimeException( 'the child ends with an exception nothing catches' );

		case 'fatal':
			ini_set( 'memory_limit', '16M' );
			$grown = [];

			while( true )
				$grown[] = str_repeat( 'x', 1 << 20 );

		case 'exit':
			exit( 3 );

		// The log of the request is on: Runtime::handleShutdown() writes the fatal error into the sandbox as the process ends
		case 'logfatal':
			$one['/nino/error/log'] = true;
			$one['/nino/error/display'] = false;
			\Nino\Runtime::init( $one );
			ini_set( 'memory_limit', '16M' );
			$grown = [];

			while( true )
				$grown[] = str_repeat( 'y', 1 << 20 );

		case 'removed':
			\Nino\Filesystem::removeDir( ninoSandboxDir( $one ) );
			ninoDone( $one );

		case 'fork':
			$pid = pcntl_fork();

			if( $pid === 0 ) {
				ninoSandbox( 'harness-forked' );
				exit( 0 );
			}

			pcntl_waitpid( $pid, $status );
			echo is_dir( ninoSandboxDir( $one ) ) === true && is_dir( ninoSandboxDir( $two ) ) === true ? "kept\n" : "gone\n";
			echo glob( sys_get_temp_dir(). '/nino-harness-forked-smoke-*' ) === [] ? "child removed its own\n" : "child left its own\n";
			ninoDone( $one );

		// A shutdown function of the suite that takes a sandbox away, as a suite with a list of its own does: a child of pcntl_fork() inherits it
		case 'forkterm':
			register_shutdown_function( static function() use ( &$one ): void { \Nino\Filesystem::removeDir( ninoSandboxDir( $one ) ); } );
			$pid = pcntl_fork();

			if( $pid === 0 )
				$wait( false );

			posix_kill( $pid, SIGTERM );
			pcntl_waitpid( $pid, $status );
			echo pcntl_wifsignaled( $status ) === true ? 'signalled '. pcntl_wtermsig( $status ) : 'exited '. pcntl_wexitstatus( $status ), ' ', is_dir( ninoSandboxDir( $one ) ) === true ? "kept\n" : "gone\n";
			ninoDone( $one );

		case 'term':
			$wait();

		case 'shutdownterm':
			exit( 0 );

		// The process was started with SIGHUP ignored, as nohup starts it, and is sent SIGHUP: it goes on, and ends with a status of its own
		case 'hup':
			echo "ready\n";
			fgets( STDIN );
			pcntl_signal_dispatch();
			echo "still running\n";
			exit( 7 );

		// Out of memory before anything loaded the class the removal needs, in steps small enough that nothing is left for it
		case 'earlyfatal':
			mkdir( ninoSandboxDir( $two ). '/many' );

			for( $i = 0; $i < 3000; $i++ )
				touch( ninoSandboxDir( $two ). '/many/entry-with-a-rather-long-name-'. $i );

			ini_set( 'memory_limit', '32M' );
			$grown = [];

			while( true )
				$grown[] = str_repeat( 'z', 64 );

		// A shutdown function of the suite registers another at the end of the process, and that one writes into a sandbox
		case 'latewrite':
			register_shutdown_function( static function() use ( &$two ): void {

				register_shutdown_function( static function() use ( &$two ): void {

					mkdir( ninoSandboxDir( $two ). '/late', 0777, true );
					file_put_contents( ninoSandboxDir( $two ). '/late/file', 'x' );
				} );
			} );
			ninoDone( $one );

		// A child of pcntl_fork() that makes a sandbox of its own and is sent SIGTERM: it ends by the signal, the sandboxes of its parent stay
		case 'forkown':
			register_shutdown_function( static function() use ( &$one ): void { \Nino\Filesystem::removeDir( ninoSandboxDir( $one ) ); } );
			$pid = pcntl_fork();

			if( $pid === 0 ) {
				ninoSandbox( 'harness-forked' );
				$wait( false );
			}

			// The child is told before it has made the sandbox, or after: the answer is the same, so it is waited for in the directory
			while( glob( sys_get_temp_dir(). '/nino-harness-forked-smoke-*' ) === [] )
				usleep( 1000 );

			posix_kill( $pid, SIGTERM );
			pcntl_waitpid( $pid, $status );
			echo pcntl_wifsignaled( $status ) === true ? 'signalled '. pcntl_wtermsig( $status ) : 'exited '. pcntl_wexitstatus( $status ), ' ', is_dir( ninoSandboxDir( $one ) ) === true && is_dir( ninoSandboxDir( $two ) ) === true ? 'kept' : 'lost', ' ';
			$own = glob( sys_get_temp_dir(). '/nino-harness-forked-smoke-*' );
			echo $own === [] ? "gone\n" : "left\n";

			foreach( $own as $directory )
				\Nino\Filesystem::removeDir( $directory );

			ninoDone( $one );
	}

	exit( 99 );
}

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'harness' );
$runs = 0;

/**
 *	One child in a temporary directory of its own
 *
 *	@param		string		$mode					What the child does at its end
 *	@param		int				$signal				The signal to send it once it says it is ready, 0 for none
 *	@param		bool			$inShutdown		Whether it is ready inside a shutdown function and goes on when it is told to
 *	@param		bool			$hangupIgnored	Whether it is started with SIGHUP ignored, as nohup starts a process
 *
 *	@return 	array										[ exit status, output, errors, what is left in the directory ]
 */
function harnessChild( string $mode, int $signal = 0, bool $inShutdown = false, bool $hangupIgnored = false ): array {

	global $appData, $runs;

	$own = ninoSandboxDir( $appData ). '/run-'. ++$runs;
	mkdir( $own, 0777, true );

	// A disposition that is ignored is inherited by a process that is started: the way nohup hands it over
	if( $hangupIgnored === true )
		pcntl_signal( SIGHUP, SIG_IGN );

	$process = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. $own, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', __FILE__, 'child', $mode ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$out = '';

	if( $hangupIgnored === true )
		pcntl_signal( SIGHUP, SIG_DFL );

	if( $signal !== 0 ) {

		$out = (string) fgets( $pipes[1] );
		proc_terminate( $process, $signal );

		// The signal is sent before the child is told to go on, so that it is there when the child looks for it
		if( $inShutdown === true )
			fwrite( $pipes[0], "go\n" );
	}

	fclose( $pipes[0] );
	$out .= (string) stream_get_contents( $pipes[1] );
	$errors = (string) stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$status = proc_close( $process );
	$left = array_values( array_diff( (array) scandir( $own ), [ '.', '..' ] ) );

	return [ $status, $out, $errors, $left ];
}

$signals = function_exists( 'pcntl_fork' ) === true && function_exists( 'posix_kill' ) === true;

if( $signals === false )
	echo "  not run: pcntl and posix are not both loaded in this php, so the cases of a fork and of a signal are left out\n";

[ $status, , , $left ] = harnessChild( 'done' );
check( '(a) a child that ends with ninoDone() leaves neither of its two sandboxes, with status 0', $status === 0 && $left === [] );

[ $status, , , $left ] = harnessChild( 'throw' );
check( '(b) a child that ends with an exception nothing catches leaves no sandbox, with status 255', $status === 255 && $left === [] );

[ $status, , , $left ] = harnessChild( 'fatal' );
check( '(c) a child that ends in a fatal error leaves no sandbox, with status 255', $status === 255 && $left === [] );

[ $status, , , $left ] = harnessChild( 'exit' );
check( '(d) a child that ends with exit( 3 ) and no ninoDone() leaves no sandbox, with status 3', $status === 3 && $left === [] );

if( $signals === true ) {

	[ $status, $out, , $left ] = harnessChild( 'fork' );
	check( '(e) a child of pcntl_fork() that makes a sandbox takes it away when it ends, and leaves the two of its parent, which takes them at its end', $status === 0 && str_starts_with( $out, "kept\nchild removed its own\n" ) === true && $left === [] );

	foreach( [ 'SIGTERM' => [ 15, 143 ], 'SIGINT' => [ 2, 130 ] ] as $name => [ $signal, $expected ] ) {

		[ $status, $out, , $left ] = harnessChild( 'term', $signal );
		check( "(f) a child that is sent $name leaves no sandbox, with status $expected", $out === "ready\n" && $status === $expected && $left === [] );
	}
}

[ $status, , , $left ] = harnessChild( 'logfatal' );
check( '(g) a child that ends in a fatal error with the log of the request on leaves no sandbox: the log is written into it before it is taken away', $status === 255 && $left === [] );

[ $status, $out, $errors, $left ] = harnessChild( 'removed' );
check( '(h) a sandbox the suite took away itself is no warning at the end of the process, and the other one is gone', $status === 0 && $left === [] && $errors === '' && preg_match( '/Warning|Notice|Deprecated|Fatal/', $out ) !== 1 );

[ $status, , $errors, $left ] = harnessChild( 'earlyfatal' );
$fatals = array_unique( preg_grep( '/Allowed memory size/', array_map( static fn( string $line ): string => (string) preg_replace( '/^(PHP )?Fatal error:\s*/', '', trim( $line ) ), explode( "\n", $errors ) ) ) ?: [] );
check( '(l) a child that runs out of memory before the class that removes a sandbox is loaded leaves no sandbox, with status 255 and the one fatal error', $status === 255 && $left === [] && count( $fatals ) === 1 );

[ $status, , , $left ] = harnessChild( 'latewrite' );
check( '(m) a shutdown function that a shutdown function of the suite registers, and that writes into a sandbox, leaves no sandbox, with status 0', $status === 0 && $left === [] );

if( $signals === true ) {

	[ $status, $out, , $left ] = harnessChild( 'hup', 1, true, true );
	check( '(k) a child that was started with SIGHUP ignored and is sent SIGHUP goes on and ends with its own status 7', $out === "ready\nstill running\n" && $status === 7 && $left === [] );

	[ $status, $out, , $left ] = harnessChild( 'shutdownterm', 15, true );
	check( '(i) a child that is sent SIGTERM while a shutdown function of the suite runs lets it end, leaves no sandbox, and ends with status 143', $out === "ready\nthe shutdown function ended\n" && $status === 143 && $left === [] );

	[ $status, $out, , $left ] = harnessChild( 'forkterm' );
	check( '(j) a child of pcntl_fork() that is sent SIGTERM ends by the signal, and the shutdown functions it inherited do not take the sandbox of its parent away', str_starts_with( $out, "signalled 15 kept\n" ) === true && $status === 0 && $left === [] );

	[ $status, $out, , $left ] = harnessChild( 'forkown' );
	check( '(n) a child of pcntl_fork() that makes a sandbox of its own and is sent SIGTERM ends by the signal and leaves its own sandbox, and the sandboxes of its parent stay', str_starts_with( $out, "signalled 15 kept left\n" ) === true && $status === 0 && $left === [] );
}

ninoDone( $appData );
