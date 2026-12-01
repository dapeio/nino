<?php
declare(strict_types=1);

/**
 *	Nino
 *	http-after-smoke.php	Work asked for with \Nino\Http::afterResponse(): it runs once the response is out, and the
 *												response tells the length of the bytes that go out - counted after every callback of
 *												'/nino/http/output' and after the body was encoded - where no server ends the connection
 *												itself. A response without asked-for work is the response it always was. What cannot be
 *												let go does not run the work. The requests are child processes, since output() exit()s.
 *
 *	Usage: php tests/http-after-smoke.php
 */

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'http-after' );
$sandbox = ninoSandboxDir( $appData );

$child = $sandbox. '/child.php';
file_put_contents( $child, '<?php
declare(strict_types=1);
$root = $argv[1]; $sandbox = $argv[2]; $case = $argv[3]; $ask = $argv[4] === "1";
require $root . "/tests/harness.php";
if( str_starts_with( $case, "fpm-" ) ) { $case = substr( $case, 4 ); eval( "function fastcgi_finish_request(): bool { return true; }" ); }
$appData = [ "./nino/uid" => $sandbox ];
\Nino\AppData::prepare( $appData );
$appData["./nino/filesystem/path"] = $sandbox; $appData["./nino/filesystem/configpath"] = $sandbox . "/private"; $appData["./nino/filesystem/contentpath"] = $sandbox . "/private"; $appData["./nino/filesystem/publicpath"] = $sandbox . "/public";
$appData["/nino/dir"] = ""; $appData["/nino/install/texts"] = \Nino\VERSION; $appData["./nino/locales/current"] = "de_DE"; $appData["/nino/locales/native"] = "de_DE"; $appData["/nino/locales/available"] = [ "de_DE" ];
register_shutdown_function( static function(): void { foreach( ninoWarnings() as $warning ) echo "\nWARN: ", $warning; } );
$response = [ "statusCode" => 200, "header" => [ "Content-Type" => "text/html; charset=utf-8" ], "body" => "<p>Grüße</p>" ];
$method = "GET";
if( $case === "session" ) { ini_set( "session.save_path", $sandbox ); session_start(); }
if( $case === "handler" ) ob_start( static fn( string $buffer ): string => $buffer );
if( $case === "buffer" ) ob_start();
if( $case === "late" ) echo " ";
if( $case === "stray" ) { ob_start(); echo "abc"; }
if( $case === "json" ) $response["body"] = [ "a" => "ü" ];
if( $case === "head" ) $method = "HEAD";
if( $case === "banner" ) \Nino\Callbacks::registerCallback( $appData, "/nino/http/output", static function( array &$appData, array &$request ): void { $request["/nino/http/response"]["body"] .= "<div class=banner>Wartung</div>"; } );
if( $case === "length" ) $response["header"]["Content-Length"] = "5";
if( $case === "encoded" ) $response["header"]["Content-Encoding"] = "gzip";
if( $case === "chunked" ) $response["header"]["Transfer-Encoding"] = "chunked";
if( $case === "empty" ) { $response["statusCode"] = 304; $response["body"] = ""; }
$wanted = [];
if( str_starts_with( $case, "file" ) ) { $response["file"] = $sandbox . "/data.bin"; $response["body"] = ""; $response["header"]["Content-Type"] = "application/octet-stream"; }
if( $case === "filerange" ) $wanted = [ "Range" => "bytes=0-9" ];
if( $case === "file416" ) $wanted = [ "Range" => "bytes=999999-" ];
if( $case === "filehead" || $case === "fileheadbuffered" ) $method = "HEAD";
if( $case === "filegone" ) $response["file"] = $sandbox . "/gone.bin";
if( $case === "filehandler" ) ob_start( static fn( string $buffer ): string => $buffer, 0, 0 );
if( $case === "filenestedhandler" ) { ob_start( static fn( string $buffer ): string => $buffer . "X" ); ob_start( null, 0, 0 ); }
if( $case === "filenestedbytes" ) { ob_start(); echo "abc"; ob_start( null, 0, 0 ); }
if( $case === "fileremovable" || $case === "fileheadbuffered" ) ob_start( static fn( string $buffer ): string => $buffer );
if( $case === "filelate" ) echo " ";
$request = [ "/nino/http/request" => [ "method" => "GET", "rawMethod" => $method, "header" => $wanted ], "/nino/http/response" => $response ];
if( $case === "download" ) \Nino\Http::download( $request, "a;b\n1;2\n", "list.csv", "text/csv; charset=utf-8" );
if( $case === "downloadbody" ) { \Nino\Http::download( $request, "a;b\n1;2\n", "list.csv", "text/csv; charset=utf-8" ); \Nino\Callbacks::registerCallback( $appData, "/nino/http/output", static function( array &$appData, array &$request ): void { $request["/nino/http/response"]["body"] .= "3;4\n"; } ); }
if( $case === "plainlength" ) $request["/nino/http/response"]["header"]["Content-Length"] = "14";
if( $case === "downloadlength" ) { \Nino\Http::download( $request, "a;b\n1;2\n", "list.csv", "text/csv; charset=utf-8" ); $request["/nino/http/response"]["header"]["Content-Length"] = "3"; }
if( $case === "throw" )
	\Nino\Http::afterResponse( $appData, static function(): void { throw new \RuntimeException( "first work" ); } );
if( $case === "fail" )
	\Nino\Http::afterResponse( $appData, static function(): void { \Nino\Runtime::fail( "first work" ); } );
if( $ask )
	\Nino\Http::afterResponse( $appData, static function() use ( $sandbox, &$request ): void { file_put_contents( $sandbox . "/work.txt", json_encode( [ "Content-Length: " . ( $request["/nino/http/response"]["header"]["Content-Length"] ?? "none" ), "session: " . session_status(), "Connection: " . ( $request["/nino/http/response"]["header"]["Connection"] ?? "none" ) ] ) ); } );
file_put_contents( $sandbox . "/can.txt", \Nino\Http::canAfterResponse( $appData ) === true ? "1" : "0" );
\Nino\Callbacks::doCallbacks( $appData, "/nino/http/output", $request );
\Nino\Http::output( $appData, $request );
' );

/**
 *	One request in a child process, with the asked-for work or without
 *
 *	@return 	array										{ out, work (the headers the work saw, null where it did not run) }
 */
$run = static function( string $case, bool $ask, array $ini = [], bool $keep = false ) use ( $child, $sandbox ): array {

	@unlink( $sandbox. '/work.txt' );
	@unlink( $sandbox. '/can.txt' );

	// The warning of a dropped work is said once an hour: each request of the tests is the first, but where a test asks for the hour
	if( $keep === false )
		foreach( glob( $sandbox. '/private/data/.counters/after-response-dropped/*.php' ) ?: [] as $dropped )
			@unlink( $dropped );
	$command = array_merge( [ PHP_BINARY ], $ini, [ $child, dirname( __DIR__ ), $sandbox, $case, $ask === true ? '1' : '0' ] );
	$process = proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$out = stream_get_contents( $pipes[1] ). stream_get_contents( $pipes[2] );
	proc_close( $process );

	return [ 'can' => @file_get_contents( $sandbox. '/can.txt' ), 'out' => $out, 'work' => is_file( $sandbox. '/work.txt' ) === true ? json_decode( (string) file_get_contents( $sandbox. '/work.txt' ), true ) : null ];
};

// A file with bytes that tell where they are cut: every position has a value of its own
$bytes = '';
for( $at = 0; $at < 3000; $at++ )
	$bytes .= chr( ( $at * 7 + intdiv( $at, 251 ) ) % 256 );
file_put_contents( $sandbox. '/data.bin', $bytes );

$length = static fn( ?array $headers ): ?string => $headers === null ? null : ( array_values( array_filter( array_map( static fn( string $line ): ?string => stripos( $line, 'Content-Length: ' ) === 0 ? substr( $line, 16 ) : null, $headers ) ) )[0] ?? null );

echo "Work after the response\n";

$html = $run( 'html', true );
check( 'the work runs after the last byte is out, and the response tells the length of its body in bytes', $html['out'] === '<p>Grüße</p>' && $length( $html['work'] ) === '14' );

$banner = $run( 'banner', true );
$bannerBody = '<p>Grüße</p><div class=banner>Wartung</div>';
check( 'the length is that of the page after every callback of the output has written into it - a banner among them', $banner['out'] === $bannerBody && $length( $banner['work'] ) === '45' && strlen( $bannerBody ) === 45 );

$json = $run( 'json', true );
check( 'the length of a response whose body is encoded at the output is that of the encoded bytes', $length( $json['work'] ) === (string) strlen( $json['out'] ) && str_contains( $json['out'], '"a"' ) === true );

$head = $run( 'head', true );
check( 'a HEAD request sends no body, tells the length of the page a GET gets, and the work runs', $head['out'] === '' && $length( $head['work'] ) === (string) strlen( '<p>Grüße</p>' ) );

$session = $run( 'session', true );
check( 'the session of the visitor is closed before the work, so that the next request of the same browser does not queue behind it', ( $session['work'][1] ?? '' ) === 'session: '. PHP_SESSION_NONE );

foreach( [ 'length' => 'a length somebody else set', 'encoded' => 'an encoding somebody else set', 'chunked' => 'a chunking somebody else set', 'empty' => 'a status without a body' ] as $case => $what ) {

	$dropped = $run( $case, true );
	check( 'with '. $what. ' the response goes out as it is and the work does not run in this request', $dropped['work'] === null && str_contains( $dropped['out'], 'Fatal' ) === false );
	check( '...and the log says so, once: '. $what, substr_count( $dropped['out'], 'Work after the response is dropped for this request: '. $what ) === 1 && substr_count( $dropped['out'], 'WARN: ' ) === 1 );
}

$compressed = $run( 'html', true, [ '-d', 'zlib.output_compression=1' ] );
check( 'a page php compresses itself is not compressed for the response that carries work: the compression is off for it, and the length is its body\'s', $length( $compressed['work'] ) === '14' && $compressed['out'] === '<p>Grüße</p>' );
$late = $run( 'late', true, [ '-d', 'zlib.output_compression=1', '-d', 'display_errors=1' ] );
check( '...where it cannot be turned off - the output has begun - the work is dropped for this request and a warning says so, once', $late['work'] === null && substr_count( $late['out'], 'Work after the response is dropped' ) === 1 );

$handler = $run( 'handler', true );
check( 'an output buffer with a handler of its own gets no length and the work does not run: a handler may change what goes out', $handler['work'] === null && str_starts_with( $handler['out'], '<p>Grüße</p>' ) && substr_count( $handler['out'], 'Work after the response is dropped' ) === 1 );
$again = $run( 'handler', true, [], true );
check( '...and that is said once an hour: the next request that drops its work says nothing, and does not fill the log', $again['work'] === null && str_contains( $again['out'], 'Work after the response is dropped' ) === false );
check( 'the question whether work can follow the response is answered as the decision is that follows it: yes where it runs - a plain response, php\'s compression that can be turned off - and no where it is dropped - a buffer with a handler, output that has begun with the compression on', $html['can'] === '1' && $compressed['can'] === '1' && $handler['can'] === '0' && $late['can'] === '0' );
$stray = $run( 'stray', true );
check( 'bytes that stand in a buffer before the response would come before the body: the length of the body alone would be short of them, so the work is dropped and the question says no - never a length that is not the bytes that go out', $stray['work'] === null && $stray['can'] === '0' && str_starts_with( $stray['out'], 'abc<p>' ) === true );
$buffer = $run( 'buffer', true );
check( '...a buffer without one is flushed, and the length is the body\'s', $length( $buffer['work'] ) === '14' && $buffer['out'] === '<p>Grüße</p>' );
$throw = $run( 'throw', true );
check( 'work that throws does not end the work that comes after it, and says so in the log', $length( $throw['work'] ) === '14' && str_contains( $throw['out'], 'first work' ) === true );

// A file, and what is made of one: the work runs after the last byte, the bytes are whole and the length the work saw is that of the bytes
// that went out. No server ends the connection here (php cli), so the response says Connection: close for it
foreach( [
	'file'			=> [ 'a file, whole', $bytes, '3000' ],
	'filerange'	=> [ 'one range of a file (206)', substr( $bytes, 0, 10 ), '10' ],
	'filehead'	=> [ 'the answer to HEAD for a file', '', '3000' ],
	'file416'		=> [ 'the refusal of a range no byte satisfies (416)', '', '0' ],
	'filegone'	=> [ 'a file that is not there any more (404)', 'Not Found', '9' ],
	'download'	=> [ 'a download', "a;b\n1;2\n", '8' ],
] as $case => [ $what, $expected, $expectedLength ] ) {

	$answered = $run( $case, true );
	$sent = explode( "\nWARN: ", $answered['out'] )[0];
	check( $what. ': the work runs after the last byte, the bytes are whole and the length it saw is the length it told', $answered['work'] !== null && $sent === $expected && ( $answered['work'][0] ?? '' ) === 'Content-Length: '. $expectedLength );
	check( '...and the response says Connection: close, since nothing but the length lets the client go', ( $answered['work'][2] ?? '' ) === 'Connection: close' );
}

// A server that lets the client go itself: the length is not the response's business, and what the response is does not matter - a file, a
// stream behind a buffer that cannot be ended, a status without a body. A function php has only under php-fpm and LiteSpeed is stood in for
foreach( [ 'file', 'filerange', 'filehead', 'file416', 'filegone', 'download', 'filehandler', 'empty' ] as $case ) {

	$released = $run( 'fpm-'. $case, true );
	check( 'where the server lets the client go itself, "'. $case. '" keeps its work, and the response says no Connection of the kernel', $released['work'] !== null && ( $released['work'][2] ?? '' ) === 'Connection: none' && str_contains( $released['out'], 'Fatal' ) === false );
}

$gone = $run( 'filegone', true );
check( 'the 404 of a file that is not there says so once, in the log, and the work still runs', substr_count( $gone['out'], 'answered as a 404' ) === 1 && $gone['work'] !== null );

$mismatch = $run( 'downloadlength', true );
check( 'a download whose length was changed to one that is not its body\'s has a length somebody else set: the work does not run, and the log says so', $mismatch['work'] === null && substr_count( $mismatch['out'], 'Work after the response is dropped for this request: a length somebody else set' ) === 1 );

$changed = $run( 'downloadbody', true );
check( 'a download whose body a callback of the output changed does not tell the length of the download: the kernel tells the length of the body, and the work runs', ( $changed['work'][0] ?? '' ) === 'Content-Length: 12' && explode( "\nWARN: ", $changed['out'] )[0] === "a;b\n1;2\n3;4\n" );
$plain = $run( 'plainlength', true );
check( 'a length somebody set by hand drops the work even where it is exactly the length of the body: only the length of download() is the kernel\'s', $plain['work'] === null && strlen( explode( "\nWARN: ", $plain['out'] )[0] ) === 14 && substr_count( $plain['out'], 'a length somebody else set' ) === 1 );

$streamLate = $run( 'filelate', true, [ '-d', 'zlib.output_compression=1', '-d', 'display_errors=1' ] );
check( 'a file with php\'s compression on that cannot be turned off - the output has begun - is sent as it is, the work is dropped and the log says so', $streamLate['work'] === null && substr_count( $streamLate['out'], 'Work after the response is dropped' ) === 1 );
$streamHandler = $run( 'filehandler', true );
check( 'a file behind a buffer with a handler that cannot be ended is sent as it is, the work is dropped and the log says so', $streamHandler['work'] === null && substr_count( $streamHandler['out'], 'Work after the response is dropped' ) === 1 );
$streamRemovable = $run( 'fileremovable', true );
check( '...one that can be ended does not stand in the way: output() ends it before the file goes out, and the work runs - although the question before the response says no, which for a file is no promise', $streamRemovable['work'] !== null && str_starts_with( $streamRemovable['out'], $bytes ) === true && $streamRemovable['can'] === '0' );
foreach( [ 'filenestedhandler' => 'a handler', 'filenestedbytes' => 'bytes' ] as $case => $what ) {

	$nested = $run( $case, true );
	check( '...but one with '. $what. ' below a buffer that cannot be ended stays between the file and the client, whose length is then not the told one: the work is dropped and the log says so', $nested['work'] === null && substr_count( $nested['out'], 'Work after the response is dropped' ) === 1 );
}
$headBuffered = $run( 'fileheadbuffered', true );
check( '...but the answer to HEAD ends no buffer, so a buffer with a handler stands in its way as it does in the way of a body: the work is dropped and the log says so', $headBuffered['work'] === null && substr_count( $headBuffered['out'], 'Work after the response is dropped' ) === 1 );

$fail = $run( 'fail', true );
check( 'work that ends the request with Runtime::fail() ends it: the work after it does not run', $fail['work'] === null && str_contains( $fail['out'], 'first work' ) === true );

// A real server that compresses every page, and a client that takes what is compressed
$router = $sandbox. '/router.php';
file_put_contents( $router, '<?php
$root = getenv( "NINO_ROOT" ); $sb = getenv( "NINO_SANDBOX" );
require $root . "/_nino/Nino.php";
$appData = [ "./nino/uid" => $sb ];
\Nino\AppData::prepare( $appData );
foreach( [ "path" => $sb, "configpath" => $sb . "/private", "contentpath" => $sb . "/private", "publicpath" => $sb . "/public" ] as $n => $v ) $appData["./nino/filesystem/" . $n] = $v;
$appData["/nino/dir"] = "";
if( isset( $_GET["work"] ) ) \Nino\Http::afterResponse( $appData, static function() use ( $sb ): void { for( $wait = 0; $wait < 200 && is_file( $sb . "/gate" ) === false; $wait++ ) usleep( 50000 ); file_put_contents( $sb . "/served.txt", "x", FILE_APPEND ); } );
$response = [ "statusCode" => 200, "header" => [ "Content-Type" => "text/html" ], "body" => str_repeat( "<p>Grüße aus dem Test</p>", 200 ) ];
// A file, and the work that says whether the client had left by the time it ran
if( isset( $_GET["file"] ) ) {
	register_shutdown_function( static function() use ( $sb ): void { file_put_contents( $sb . "/iua.txt", ignore_user_abort() . "\n", FILE_APPEND ); } );
	$response = [ "statusCode" => 200, "header" => [ "Content-Type" => "application/octet-stream" ], "body" => "", "file" => $sb . "/" . $_GET["file"] ];
	if( isset( $_GET["nowork"] ) === false )
		\Nino\Http::afterResponse( $appData, static function() use ( $sb ): void { file_put_contents( $sb . "/aborted.txt", "aborted=" . connection_aborted() . "\n", FILE_APPEND ); } );
}
$request = [ "/nino/http/request" => [ "method" => "GET", "rawMethod" => "GET" ], "/nino/http/response" => $response ];
// A download, and another answer after it in the same request, without work
if( isset( $_GET["download"] ) ) \Nino\Http::download( $request, "a;b\n1;2\n", "list.csv", "text/csv; charset=utf-8" );
if( ( $_GET["download"] ?? "" ) === "fail" ) \Nino\Http::fail( $request, 400, "refused after all" );
if( ( $_GET["download"] ?? "" ) === "ok" ) \Nino\Http::ok( $request, [ "ok" => true, "note" => "longer than the download" ] );
if( ( $_GET["download"] ?? "" ) === "redirect" ) \Nino\Http::redirect( $appData, $request, "/elsewhere", 303 );
// A status without a body, with the work asked for that cannot go out with it
if( isset( $_GET["s304"] ) ) { ini_set( "display_errors", "1" ); $request["/nino/http/response"]["statusCode"] = 304; $request["/nino/http/response"]["body"] = ""; }
\Nino\Http::output( $appData, $request );
' );
$probe = stream_socket_server( 'tcp://127.0.0.1:0' );
$port = (int) substr( (string) stream_socket_get_name( $probe, false ), (int) strrpos( (string) stream_socket_get_name( $probe, false ), ':' ) + 1 );
fclose( $probe );
// The server gets the two names its router reads, and nothing else of this environment (the router starts no program, so it has no use of the PATH): the pins below rest on a server that answers one
// request at a time, and PHP_CLI_SERVER_WORKERS would make it answer several (measured with 4: the check that the work ran once and the next response is compressed is red). The
// variable is set here, so that a server that is handed it is seen at once
putenv( 'PHP_CLI_SERVER_WORKERS=4' );
$server = proc_open( [ PHP_BINARY, '-d', 'zlib.output_compression=1', '-S', '127.0.0.1:'. $port, $router ], [ 1 => [ 'file', '/dev/null', 'w' ], 2 => [ 'file', '/dev/null', 'w' ] ], $serverPipes, $sandbox, [ 'NINO_ROOT' => dirname( __DIR__ ), 'NINO_SANDBOX' => $sandbox ] );
putenv( 'PHP_CLI_SERVER_WORKERS' );
// The server is there when it takes a connection: asked until it does (a fuse of ten seconds, no verdict)
for( $ready = 0; $ready < 200; $ready++ ) {
	$try = @stream_socket_client( 'tcp://127.0.0.1:'. $port, $errno, $errstr, 1 );

	if( is_resource( $try ) === true ) {
		fclose( $try );
		break;
	}

	usleep( 50000 );
}
// A file of 64 MiB that takes no room on the disk: a client that leaves after the first of it leaves the server with a great deal still to write
$big = fopen( $sandbox. '/big.bin', 'wb' );
ftruncate( $big, 64 * 1024 * 1024 );
fclose( $big );
$fetch = static function( string $path ) use ( $port ): array {
	$socket = stream_socket_client( 'tcp://127.0.0.1:'. $port, $errno, $errstr, 5 );
	fwrite( $socket, "GET ". $path. " HTTP/1.1\r\nHost: x\r\nAccept-Encoding: gzip\r\nConnection: close\r\n\r\n" );
	$headers = '';
	while( ( $line = fgets( $socket ) ) !== false && $line !== "\r\n" )
		$headers .= $line;
	// A client that does what a browser does: stops at the length it was told
	preg_match( '/^Content-Length: (\d+)/mi', $headers, $length );
	$body = isset( $length[1] ) === true ? (string) stream_get_contents( $socket, (int) $length[1] ) : (string) stream_get_contents( $socket );
	// Whether the work had written its mark when the client had the whole body: told by the order of the two, and no clock
	clearstatcache();
	$worked = is_file( $sandbox. '/served.txt' );
	fclose( $socket );
	return [ 'headers' => $headers, 'body' => $body, 'length' => isset( $length[1] ) === true ? (int) $length[1] : null, 'worked' => $worked ];
};
@unlink( $sandbox. '/served.txt' );
@unlink( $sandbox. '/gate' );
$full = str_repeat( '<p>Grüße aus dem Test</p>', 200 );
// The work waits at a gate that the test opens once the client has the body: a response that was held back for the work would not be there before the gate, and the work would
// have run by the time it was (the wait at the gate is a fuse of ten seconds and no verdict). The server answers one request at a time, so the next one is served when the work is done
$withWork = $fetch( '/?work=1' );
file_put_contents( $sandbox. '/gate', '1' );
$plain = $fetch( '/' );
// The server answers one request at a time: a request made after a download is served when that download's script has ended, work included.
// The client leaves after a piece of the file, and the mark of the work says whether it ran and that the client had gone
@unlink( $sandbox. '/aborted.txt' );
$leave = static function( string $path, int $after ) use ( $port ): int {
	$socket = stream_socket_client( 'tcp://127.0.0.1:'. $port, $errno, $errstr, 5 );
	stream_set_timeout( $socket, 30 );
	fwrite( $socket, "GET ". $path. " HTTP/1.1\r\nHost: x\r\nConnection: close\r\n\r\n" );
	while( ( $line = fgets( $socket ) ) !== false && $line !== "\r\n" );
	$got = 0;
	while( $got < $after && feof( $socket ) === false && ( $piece = fread( $socket, 65536 ) ) !== false && $piece !== '' )
		$got += strlen( $piece );
	fclose( $socket );
	return $got;
};
$left = $leave( '/?file=big.bin', 1048576 );
$fetch( '/' );
$whole = $fetch( '/?file=data.bin' );
$fetch( '/' );
$marks = (string) @file_get_contents( $sandbox. '/aborted.txt' );
check( 'a download the client leaves after a piece of it: the script goes on to the work, which runs once and finds the client gone', $left >= 1048576 && $marks === "aborted=1\naborted=0\n" );
$ignored = (string) @file_get_contents( $sandbox. '/iua.txt' );
@unlink( $sandbox. '/iua.txt' );
$fetch( '/?file=data.bin&nowork=1' );
$fetch( '/' );
check( 'a client that goes away ends the script of a file only where no work waits: with asked-for work the script ignores it (and runs the work), without it the abort is left as it is', $ignored === "1\n1\n" && (string) @file_get_contents( $sandbox. '/iua.txt' ) === "0\n" );
check( '...and the download that is read to its end has the whole file, the length of it, and its work ran with the client still there', $whole['body'] === $bytes && $whole['length'] === strlen( $bytes ) && stripos( $whole['headers'], 'Content-Encoding' ) === false );

// The whole of a response, read to the end of the connection: what a server sent, whatever length it told
$whole = static function( string $path ) use ( $port ): array {
	$socket = stream_socket_client( 'tcp://127.0.0.1:'. $port, $errno, $errstr, 5 );
	stream_set_timeout( $socket, 30 );
	fwrite( $socket, "GET ". $path. " HTTP/1.1\r\nHost: x\r\nConnection: close\r\n\r\n" );
	[ $head, $body ] = explode( "\r\n\r\n", (string) stream_get_contents( $socket ), 2 ) + [ '', '' ];
	fclose( $socket );
	return [ 'head' => $head, 'body' => $body, 'length' => preg_match( '/^Content-Length: *(\d+)\r?$/mi', $head, $told ) === 1 ? (int) $told[1] : null ];
};
$download = $whole( '/?download=1' );
check( 'a download tells its own length, the length of its bytes', $download['body'] === "a;b\n1;2\n" && $download['length'] === 8 );
check( '...and says it is an attachment under its name, of the type it was given', stripos( $download['head'], 'Content-Disposition: attachment; filename="list.csv"' ) !== false && stripos( $download['head'], 'Content-Type: text/csv' ) !== false );
foreach( [ 'fail' => 'a fail()', 'ok' => 'an ok()', 'redirect' => 'a redirect()' ] as $then => $what ) {
	$after = $whole( '/?download='. $then );
	check( $what. ' after a download in the same request does not tell the length of the download: the length the client is told, if any, is that of the bytes it gets', $after['body'] !== "a;b\n1;2\n" && ( $after['length'] === null || $after['length'] === strlen( $after['body'] ) ) );
	check( '...and is not an attachment under the name of the download, nor of its type: a browser does not save it as the file', stripos( $after['head'], 'Content-Disposition' ) === false && stripos( $after['head'], 'text/csv' ) === false );
}
// A 304 whose asked-for work is dropped carries no body: the line about it goes to the log, and is not dumped into the response (the router turns the display of errors on for it, as a development install has it)
foreach( glob( $sandbox. '/private/data/.counters/after-response-dropped/*.php' ) ?: [] as $dropped )
	@unlink( $dropped );
$notModified = $whole( '/?s304=1&work=1' );
check( 'a 304 whose work is dropped is sent as a 304 with no body and no length', str_starts_with( $notModified['head'], 'HTTP/1.1 304' ) === true && $notModified['body'] === '' && $notModified['length'] === null );

fclose( $serverPipes[1] ?? STDIN );
proc_terminate( $server );
check( 'on a server that compresses every page, the response that carries work is whole and not compressed, as long as its body, and the client has it before the work is done', $withWork['body'] === $full && $withWork['length'] === strlen( $full ) && stripos( $withWork['headers'], 'Content-Encoding' ) === false && $withWork['worked'] === false );
check( '...the work ran, once, and the next response is compressed again', @file_get_contents( $sandbox. '/served.txt' ) === 'x' && stripos( $plain['headers'], 'Content-Encoding: gzip' ) !== false );

foreach( [ 'html', 'json', 'head', 'banner', 'length', 'encoded', 'chunked', 'empty' ] as $case ) {
	$plain = $run( $case, false );
	check( 'without asked-for work, "'. $case. '" is sent as it always was: no length of the kernel, no work', $plain['work'] === null && ( $case === 'length' || $case === 'encoded' || $case === 'chunked' || $case === 'empty' || str_contains( $plain['out'], 'Content-Length' ) === false ) );
	check( '...and nothing is dropped, so the log says nothing of it', str_contains( $plain['out'], 'Work after the response is dropped' ) === false );
}

// The decision alone, for what a child cannot make: a stream, and a server that ends the connection itself
$stream = static fn( string $method = 'GET' ): array => [ '/nino/http/request' => [ 'rawMethod' => $method ], '/nino/http/response' => [ 'statusCode' => 200, 'body' => '', 'header' => [ 'Content-Length' => '3000' ] ], './nino/http/stream' => [ 'path' => '/x', 'start' => 0, 'length' => 3000 ] ];
$request = $stream();
\Nino\Http::afterResponse( $appData, static function(): void {} );
check( 'a response that streams a file keeps its work, tells the length of the file and says Connection: close', count( \Nino\Http::prepareAfter( $appData, $request ) ) === 1 && $request['/nino/http/response']['header'] === [ 'Content-Length' => '3000', 'Connection' => 'close' ] && isset( $appData['./nino/http/after'] ) === false );
$request = $stream();
$request['/nino/http/response']['header']['Content-Encoding'] = 'gzip';
\Nino\Http::afterResponse( $appData, static function(): void {} );
check( '...but not one that somebody else said an encoding for', \Nino\Http::prepareAfter( $appData, $request ) === [] );
$request = $stream();
\Nino\Http::prepareAfter( $appData, $request );
check( 'a response that streams a file and asked for no work is not touched: no Connection, no length of the kernel', $request['/nino/http/response']['header'] === [ 'Content-Length' => '3000' ] );
$request = [ '/nino/http/request' => [ 'rawMethod' => 'GET' ], '/nino/http/response' => [ 'statusCode' => 304, 'body' => '', 'header' => [] ] ];
\Nino\Http::afterResponse( $appData, static function(): void {} );
check( 'a status without a body on a server that ends no connection still drops the work', \Nino\Http::prepareAfter( $appData, $request ) === [] && $request['/nino/http/response']['header'] === [] );
// A body that is no string never reaches prepareAfter() from output(), which encodes it first: asked directly - as a suite does that serves a request in its own process - the work is dropped all the same, and no line is written for it
foreach( glob( $sandbox. '/private/data/.counters/after-response-dropped/*.php' ) ?: [] as $dropped )
	@unlink( $dropped );
ninoWarnings();
$request = [ '/nino/http/request' => [ 'rawMethod' => 'GET' ], '/nino/http/response' => [ 'statusCode' => 200, 'body' => [ 'a' => 1 ], 'header' => [] ] ];
\Nino\Http::afterResponse( $appData, static function(): void {} );
check( 'a body that is no string drops the work and writes no line into the log', \Nino\Http::prepareAfter( $appData, $request ) === [] && $request['/nino/http/response']['header'] === [] && ninoWarnings() === [] );
$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => 'x', 'header' => [] ] ];
check( 'nothing asked for, nothing decided: the response is not touched', \Nino\Http::prepareAfter( $appData, $request ) === [] && $request['/nino/http/response']['header'] === [] );

// Where the kernel tells the length and nothing ends the connection but the client, the connection is closed with the response, so that the next request
// of the browser is not served on it behind the work
\Nino\Http::afterResponse( $appData, static function(): void {} );
$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => 'x', 'header' => [] ] ];
$decided = \Nino\Http::prepareAfter( $appData, $request );
check( 'a response that carries work says Connection: close, and the length', count( $decided ) === 1 && ( $request['/nino/http/response']['header']['Connection'] ?? '' ) === 'close' && ( $request['/nino/http/response']['header']['Content-Length'] ?? '' ) === '1' );
\Nino\Http::afterResponse( $appData, static function(): void {} );
$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => 'x', 'header' => [ 'CONNECTION' => 'keep-alive' ] ] ];
\Nino\Http::prepareAfter( $appData, $request );
check( '...but what somebody else said about the connection, in any spelling of the name, is left as it is', $request['/nino/http/response']['header'] === [ 'CONNECTION' => 'keep-alive', 'Content-Length' => '1' ] );

check( 'the question whether work can follow the response is yes where nothing stands in the way', \Nino\Http::canAfterResponse( $appData ) === true );
ob_start( static fn( string $buffer ): string => $buffer );
$withHandler = \Nino\Http::canAfterResponse( $appData );
ob_end_clean();
check( '...and no where an output buffer has a handler of its own, which is where the work is dropped', $withHandler === false );

echo "\n";

ninoDone( $appData );
