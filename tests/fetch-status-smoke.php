<?php
declare(strict_types=1);

/**
 *	Nino
 *	fetch-status-smoke.php	Contract test for the status \Nino\Fetch reads from
 *												an answer when it goes over php's own stream wrapper:
 *												the status line of the answer, an answer that is not ok
 *												for its status, a redirect that is not followed, and no
 *												warning or deprecation on the way.
 *
 *												Driven against a built-in php server in a process of
 *												its own.
 *
 *	Usage: php tests/fetch-status-smoke.php
 */

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'fetch-status' );
$sandbox = ninoSandboxDir( $appData );

echo "Fetch - the status of an answer over the stream wrapper\n";

$docroot = $sandbox. '/docroot';
mkdir( $docroot, 0755, true );

file_put_contents( $docroot. '/router.php', <<<'PHP'
<?php
$path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if( $path === '/moved' ) {
	header( 'Location: /found', true, 301 );
	echo 'MOVED';
	return;
}
if( $path === '/found' ) {
	echo 'FOUND';
	return;
}
http_response_code( 404 );
echo 'MISSING';
PHP );

/**
 *	Start a child and answer the address it listens on
 *
 *	@param		array			$command			The command line
 *	@param		mixed			&$process			(reference) The handle, for proc_terminate()
 *	@param		string		$address			The address the child listens on
 *
 *	@return 	string									The address, or '' where the child did not start
 */
function startServer( array $command, mixed &$process, string $address ): string {

	$pipes		= [];
	$process	= proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );

	if( is_resource( $process ) === false )
		return '';

	fclose( $pipes[1] );
	fclose( $pipes[2] );

	return $address;
}

function stopServer( mixed $process ): void {

	if( is_resource( $process ) === true ) {
		proc_terminate( $process );
		proc_close( $process );
	}
}

// A free port for the built-in server, which does not say which one it took
$probe = stream_socket_server( 'tcp://127.0.0.1:0' );
$port = ( $probe !== false ) ? (int) substr( (string) strrchr( (string) stream_socket_get_name( $probe, false ), ':' ), 1 ) : 0;
if( $probe !== false )
	fclose( $probe );

$streamClient = new ReflectionMethod( '\Nino\Fetch', '_stream' );
$streamClient->setAccessible( true );

$builtinProcess	= null;
$builtinAddress	= startServer( [ PHP_BINARY, '-S', '127.0.0.1:'. $port, '-t', $docroot, $docroot. '/router.php' ], $builtinProcess, '127.0.0.1:'. $port );

// The built-in server answers once it listens
for( $i = 0; $i < 50; $i++ ) {
	$socket = @stream_socket_client( 'tcp://'. $builtinAddress, $errno, $errstr, 1 );
	if( $socket !== false ) {
		fclose( $socket );
		break;
	}
	usleep( 100000 );
}

$get = static function( string $path ) use ( $streamClient, $builtinAddress ): array {
	ninoWarnings();
	return (array) $streamClient->invoke( null, 'http://'. $builtinAddress. $path, 5, \Nino\Fetch::DEFAULT_MAX_BYTES );
};

$found		= $get( '/found' );
$foundWarn	= ninoWarnings();
$moved		= $get( '/moved' );
$missing	= $get( '/missing' );
$missingWarn	= ninoWarnings();

stopServer( $builtinProcess );

check( 'a 200 answer is ok with its status and body', ( $found['ok'] ?? null ) === true && ( $found['status'] ?? null ) === 200 && ( $found['body'] ?? '' ) === 'FOUND' );
check( '...and raises nothing', $foundWarn === [] );
check( 'a 404 answer carries its status', ( $missing['status'] ?? null ) === 404 );
check( '...is not ok, with no body and the status as the reason', ( $missing['ok'] ?? null ) === false && ( $missing['body'] ?? 'unset' ) === '' && ( $missing['error'] ?? '' ) === 'http 404' );
check( '...and raises nothing', $missingWarn === [] );
check( 'a redirect is not followed: the answer is its 301', ( $moved['status'] ?? null ) === 301 && ( $moved['ok'] ?? null ) === false && ( $moved['error'] ?? '' ) === 'http 301' );

$unreachable = (array) $streamClient->invoke( null, 'http://127.0.0.1:1/', 2, \Nino\Fetch::DEFAULT_MAX_BYTES );
check( 'a server that is not there is a failed request with status 0', ( $unreachable['ok'] ?? null ) === false && ( $unreachable['status'] ?? null ) === 0 );

echo "\n";

ninoDone( $appData );
