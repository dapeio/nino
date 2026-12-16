<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	run-smoke.php				What tests/run.sh does with the suites it is given, run as a person runs it, over
 *											suites of this run's own in a directory of its own:
 *
 *												A. as many suites run at once as NINO_TEST_JOBS says, one at a time with 1, and what
 *													 each said is shown whole, under its name, in the order they were named
 *												B. a red suite ends no run: the ones after it run, the red ones are named on stderr at
 *													 the end, the run ends with 1 - and under GitHub Actions each is an error of its file
 *												C. a signal ends the suites that run, shows what they said and ends the run with a
 *													 status of its own
 *												D. where node is not on the path the JavaScript suites are left out with one sentence
 *													 and the status does not depend on them
 *												E. a number of jobs that is none ends the run with 2 before a suite starts
 *
 *	Usage: php tests/run-smoke.php
 */

require __DIR__. '/harness.php';

$work = sys_get_temp_dir(). '/nino-run-smoke-'. bin2hex( random_bytes( 6 ) );
mkdir( $work. '/suites', 0700, true );
register_shutdown_function( static fn() => \Nino\Filesystem::removeDir( $work ) );

$script = __DIR__. '/run.sh';

/**
 *	A suite of the run: it writes when it began and when it ended into a file of its name, says a line, waits and ends with the status
 */
$suite = static function( string $name, int $milliseconds = 0, int $status = 0 ) use ( $work ): string {

	$file = $work. '/suites/'. $name. '-smoke.php';
	file_put_contents( $file, '<?php $at = microtime( true ); echo "said by '. $name. '\n"; fwrite( STDERR, "warned by '. $name. '\n" ); file_put_contents( __DIR__. "/'. $name. '.began", (string) $at ); usleep( '. $milliseconds * 1000
		. ' ); file_put_contents( __DIR__. "/'. $name. '.ended", (string) microtime( true ) ); exit( '. $status. ' );' );

	return 'suites/'. $name. '-smoke.php';
};

/**
 *	The script over suites, started in the directory of the run, which is its temporary directory as well: the process and its pipes
 */
$start = static function( array $suites, array $env = [] ) use ( $work, $script ): array {

	$process = proc_open( array_merge( [ 'sh', $script ], $suites ), [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes, $work, $env + [ 'PATH' => (string) getenv( 'PATH' ), 'TMPDIR' => $work ] );

	return [ $process, $pipes ];
};

$finish = static function( array $started ): array {

	[ $process, $pipes ] = $started;
	$out = (string) stream_get_contents( $pipes[1] );
	$err = (string) stream_get_contents( $pipes[2] );

	return [ proc_close( $process ), $out, $err ];
};

$run = static fn( array $suites, array $env = [] ): array => $finish( $start( $suites, $env ) );

/**	When a suite began and ended	*/
$times = static fn( string $name ): array => [ (float) @file_get_contents( $work. '/suites/'. $name. '.began' ), (float) @file_get_contents( $work. '/suites/'. $name. '.ended' ) ];

echo "A. Suites side by side\n";

$three = [ $suite( 'one', 600 ), $suite( 'two', 300 ), $suite( 'three', 50 ) ];

[ $status, $out, $err ] = $run( $three, [ 'NINO_TEST_JOBS' => '3' ] );

check( 'three suites and three jobs: the run ends with 0 and says nothing on stderr', $status === 0 && $err === '' );
check( '...all three ran at once: each began before another ended', max( $times( 'one' )[0], $times( 'two' )[0], $times( 'three' )[0] ) < min( $times( 'one' )[1], $times( 'two' )[1], $times( 'three' )[1] ) );
check( '...and what each said - its warnings among it - is shown whole under its name, in the order the suites were named, though the last one ended first',
	$out === "=== suites/one-smoke.php\nsaid by one\nwarned by one\n=== suites/two-smoke.php\nsaid by two\nwarned by two\n=== suites/three-smoke.php\nsaid by three\nwarned by three\n" );

[ $status, $outOne ] = $run( $three, [ 'NINO_TEST_JOBS' => '1' ] );

check( 'with one job each suite begins when the one before it has ended, and the run shows the same', $status === 0 && $outOne === $out && $times( 'two' )[0] >= $times( 'one' )[1] && $times( 'three' )[0] >= $times( 'two' )[1] );

[ $status, $outTwo ] = $run( $three, [ 'NINO_TEST_JOBS' => '2' ] );

check( 'with two jobs the third begins once one of the first two has ended, and not before', $status === 0 && $outTwo === $out && $times( 'two' )[0] < $times( 'one' )[1] && $times( 'three' )[0] >= $times( 'two' )[1] && $times( 'three' )[0] < $times( 'one' )[1] );

[ $status, $outNone, $err ] = $run( [ 'suites/nothing-smoke.php' ] );

check( 'a name that is no file is no suite: nothing runs and the run ends with 0', $status === 0 && $outNone === '' && $err === '' );

echo "\nB. A red suite\n";

$mixed = [ $suite( 'red', 0, 1 ), $suite( 'green', 0 ), $suite( 'crimson', 0, 3 ) ];

[ $status, $out, $err ] = $run( $mixed, [ 'NINO_TEST_JOBS' => '1' ] );

check( 'the run ends with 1 and the suites after a red one ran', $status === 1 && str_contains( $out, 'said by green' ) === true && str_contains( $out, 'said by crimson' ) === true );
check( '...and at its end it names the red suites on stderr, in the order they were named, and says how many of how many', $err === "2 suites of 3 were red:\n  suites/red-smoke.php\n  suites/crimson-smoke.php\n" );
check( '...with no line for GitHub where the run is no action', str_contains( $out, '::error' ) === false );

[ $status, $out ] = $run( $mixed, [ 'NINO_TEST_JOBS' => '3', 'GITHUB_ACTIONS' => 'true' ] );

check( 'under GitHub Actions each red suite is an error of its file, and a green one is none', $status === 1 && substr_count( $out, '::error file=' ) === 2
	&& str_contains( $out, '::error file=suites/red-smoke.php::' ) === true && str_contains( $out, '::error file=suites/crimson-smoke.php::' ) === true );

[ $status, , $err ] = $run( [ $mixed[0], $mixed[1] ] );

check( 'one red suite is named in a sentence of one', $status === 1 && $err === "1 suite of 2 was red:\n  suites/red-smoke.php\n" );

echo "\nC. A signal\n";

if( function_exists( 'posix_kill' ) === false )
	echo "  --  - posix_kill() is not available here: the signals were NOT sent\n";
else
	foreach( [ 'INT' => [ 2, 130 ], 'TERM' => [ 15, 143 ], 'HUP' => [ 1, 129 ] ] as $signal => [ $number, $expected ] ) {

		$long = [ $suite( 'long', 30000 ), $suite( 'longer', 30000 ), $suite( 'waiting', 0 ) ];
		array_map( 'unlink', glob( $work. '/suites/*.began' ) ?: [] );
		array_map( 'unlink', glob( $work. '/suites/*.ended' ) ?: [] );
		$began = microtime( true );
		$started = $start( $long, [ 'NINO_TEST_JOBS' => '2' ] );

		for( $try = 0; $try < 300 && ( is_file( $work. '/suites/long.began' ) === false || is_file( $work. '/suites/longer.began' ) === false ); $try++ )
			usleep( 20000 );

		posix_kill( proc_get_status( $started[0] )['pid'], $number );
		[ $status, $out ] = $finish( $started );

		check( 'SIG'. $signal. ' while two suites run: the status is '. $expected. ', what the two said is shown, neither went on to its end, and the suite that waited for a place never began',
			$status === $expected && str_contains( $out, "=== suites/long-smoke.php\nsaid by long\n" ) === true && str_contains( $out, "=== suites/longer-smoke.php\nsaid by longer\n" ) === true && microtime( true ) - $began < 20
			&& is_file( $work. '/suites/long.ended' ) === false && is_file( $work. '/suites/longer.ended' ) === false && is_file( $work. '/suites/waiting.began' ) === false );
	}

echo "\nD. No node on the path\n";

file_put_contents( $work. '/suites/script-js-smoke.js', "console.log( 'said by script' );\n" );
file_put_contents( $work. '/suites/second-js-smoke.js', "console.log( 'said by second' );\n" );
$withScripts = [ $three[2], 'suites/script-js-smoke.js', 'suites/second-js-smoke.js' ];
$node = trim( (string) @shell_exec( 'command -v node 2>/dev/null' ) );

if( $node === '' )
	echo "  --  - node is not available here: the JavaScript suites were NOT run\n";
else {
	[ $status, $out, $err ] = $run( $withScripts );

	check( 'a suite of JavaScript runs with node, beside the PHP suites', $status === 0 && $err === '' && str_contains( $out, "=== suites/script-js-smoke.js\nsaid by script\n" ) === true && str_contains( $out, 'said by three' ) === true );
}

// A path of its own: a folder with the tools the script calls and with php, then the folders of the path of this run that hold no node
$bare = $work. '/bare';
mkdir( $bare, 0755 );
$directories = array_values( array_filter( explode( ':', (string) getenv( 'PATH' ) ), static fn( string $directory ): bool => $directory !== '' ) );

foreach( [ 'sh', 'cat', 'rm', 'mktemp', 'getconf', 'sleep', 'dirname' ] as $tool )
	foreach( $directories as $directory )
		if( is_file( $directory. '/'. $tool ) === true && is_executable( $directory. '/'. $tool ) === true ) {
			symlink( $directory. '/'. $tool, $bare. '/'. $tool );
			break;
		}

symlink( PHP_BINARY, $bare. '/php' );
$without = implode( ':', array_merge( [ $bare ], array_filter( $directories, static fn( string $directory ): bool => is_executable( $directory. '/node' ) === false ) ) );

[ $status, $out, $err ] = $run( $withScripts, [ 'PATH' => $without ] );

check( 'a run without node ends with 0, says on stderr that 2 JavaScript suites were left out, and ran the PHP suite',
	$status === 0 && trim( $err ) === 'node is not on the path: 2 JavaScript suites were left out' && str_contains( $out, 'said by three' ) === true && str_contains( $out, 'said by script' ) === false );

[ $status, , $err ] = $run( [ $three[2], 'suites/script-js-smoke.js' ], [ 'PATH' => $without ] );

check( 'one suite that is left out is said in a sentence of one', $status === 0 && trim( $err ) === 'node is not on the path: 1 JavaScript suite was left out' );

echo "\nE. A number of jobs that is none\n";

array_map( 'unlink', glob( $work. '/suites/*.began' ) ?: [] );

foreach( [ '0', 'many', '-1', '' ] as $jobs ) {

	[ $status, $out, $err ] = $run( $three, [ 'NINO_TEST_JOBS' => $jobs ] );

	// An empty value is none named: the processors of the machine are taken
	if( $jobs === '' )
		check( 'an empty NINO_TEST_JOBS names none: the run takes the processors of the machine and ends with 0', $status === 0 && str_contains( $out, 'said by one' ) === true );
	else
		check( 'NINO_TEST_JOBS='. $jobs. ' ends the run with 2 and a sentence, and no suite began', $status === 2 && str_contains( $err, 'NINO_TEST_JOBS' ) === true && $out === '' && glob( $work. '/suites/*.began' ) === [] );
}

check( 'no run left its directory of what the suites said behind', glob( $work. '/nino-run.*' ) === [] );

$empty = [];
ninoDone( $empty );
