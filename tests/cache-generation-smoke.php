<?php
declare(strict_types=1);

/**
 *	Nino										A compact filesystembased php framework
 *	cache-generation-smoke.php	Modules\Cache: a page that was rendered before the cache was dropped is not stored after the drop. Real php
 *														processes held by signal files: one renders and waits, another drops the cache, the first stores. The drop that
 *														comes while the page is being written (the lock of the page held, the writer inside putFileContent()) and
 *														many rounds of writers against a dropper that changes the data before each drop. A writer that loses
 *														to a drop raises nothing the handler of a request would end it for.
 *
 *	Usage: php tests/cache-generation-smoke.php
 */

// The renderer: what one request does around a page - the start of the render (_prepare()), the data it reads, the output callback - with
// the real handler of errors, so that a warning ends it. Arguments: render, the sandbox, the directory of the signal files, the label of the
// page, the way of the run: 'wait' (signal "rendered", wait for "go", store), 'stress' (rounds until "done" is signalled)
if( ( $argv[1] ?? '' ) === 'render' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $signals, $label, $way ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir']								= '';
	$appData['/nino/cache/status']			= true;
	$appData['/nino/cache/ttl']					= 600;
	$appData['/nino/cache/blacklist']		= [];
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	$request = static fn( string $body ): array => [
		'/nino/http/request'	=> [ 'method' => 'GET', 'rawMethod' => 'GET', 'uri' => '/home', 'query' => [] ],
		'/nino/http/response'	=> [ 'uri' => '/home', 'locale' => 'de_DE', 'statusCode' => 200, 'header' => [], 'body' => $body ],
	];
	$seen = static function( string $name ) use ( $signals ): bool { clearstatcache( true, $signals. '/'. $name ); return file_exists( $signals. '/'. $name ); };
	// A guard against a hang, not a verdict
	$await = static function( string $name ) use ( $seen ): void { for( $try = 0; $try < 30000 && $seen( $name ) === false; $try++ ) usleep( 1000 ); };

	if( $way === 'wait' || $way === 'init' ) {

		$page = $request( '<p>'. $label. '</p>' );

		// 'init': the way a request starts, through the init() of the module and no render step of its own
		if( $way === 'init' )
			\Nino\Modules\Cache::init( $appData );
		else
			\Nino\Modules\Cache::_begin( $appData );

		if( $way === 'wait' )
			\Nino\Modules\Cache::_prepare( $appData, $page );

		touch( $signals. '/rendered' );
		$await( 'go' );
		touch( $signals. '/storing' );
		\Nino\Modules\Cache::callbackOutput( $appData, $page );
		touch( $signals. '/stored' );
		echo 'stored';
		exit( 0 );
	}

	$rounds = 0;

	touch( $signals. '/ready-'. $label );

	while( $seen( 'done' ) === false && $rounds < 5000 ) {

		$page = $request( '' );
		\Nino\Modules\Cache::_begin( $appData );
		\Nino\Modules\Cache::_prepare( $appData, $page );
		$version = (string) file_get_contents( $sandbox. '/version' );
		usleep( random_int( 0, 300 ) );
		$page['/nino/http/response']['body'] = '<p>'. $version. '</p>';
		\Nino\Modules\Cache::callbackOutput( $appData, $page );
		unset( $appData['./nino/filesystem/cache'] );
		$rounds++;
	}

	echo $rounds;
	exit( 0 );
}

// A reader with OPcache on: stores a page, ages it past the protection of OPcache so that it is compiled, reads it (a hit), and after another process
// dropped the cache asks once more. Arguments: opcache, the sandbox, the directory of the signal files
if( ( $argv[1] ?? '' ) === 'opcache' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $signals ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir']								= '';
	$appData['/nino/cache/status']			= true;
	$appData['/nino/cache/ttl']					= 600;
	$appData['/nino/cache/blacklist']		= [];
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	$request = static fn( string $body ): array => [
		'/nino/http/request'	=> [ 'method' => 'GET', 'rawMethod' => 'GET', 'uri' => '/home', 'query' => [] ],
		'/nino/http/response'	=> [ 'uri' => '/home', 'locale' => 'de_DE', 'statusCode' => 200, 'header' => [], 'body' => $body ],
	];

	// Where OPcache is not loaded or not on, there is nothing to test
	if( function_exists( 'opcache_get_status' ) === false || ( @opcache_get_status( false )['opcache_enabled'] ?? false ) !== true ) {
		touch( $signals. '/hit' );
		echo 'skip';
		exit( 0 );
	}

	$page = $request( '<p>old</p>' );
	\Nino\Modules\Cache::_prepare( $appData, $page );
	\Nino\Modules\Cache::callbackOutput( $appData, $page );

	foreach( glob( $sandbox. '/private/data/cache/*.php' ) ?: [] as $file )
		touch( $file, time() - 60 );

	clearstatcache();
	$hit = $request( '' );
	echo \Nino\Modules\Cache::_prepare( $appData, $hit ) === true ? 'hit ' : 'miss ';
	fflush( STDOUT );
	touch( $signals. '/hit' );

	for( $try = 0; $try < 30000 && file_exists( $signals. '/dropped' ) === false; $try++ ) {
		usleep( 1000 );
		clearstatcache( true, $signals. '/dropped' );
	}

	$after = $request( '' );
	echo \Nino\Modules\Cache::_prepare( $appData, $after ) === true ? 'hit' : 'miss';

	// A page of this very path is made by something that does not tell OPcache (another process, a restore of files), while this process has the page
	// before compiled and revalidates only every minute: the drop this process made itself told OPcache, so the page that is there is the one read
	$key		= sha1( '/home|de_DE' );
	$file		= $sandbox. '/private/data/cache/'. $key. '.php';
	$new		= $request( '<p>new</p>' );
	\Nino\Modules\Cache::_invalidate( $appData );
	\Nino\Modules\Cache::_prepare( $appData, $new );
	\Nino\Modules\Cache::callbackOutput( $appData, $new );
	touch( $file, time() - 60 );
	clearstatcache();
	$compiled = $request( '' );
	\Nino\Modules\Cache::_prepare( $appData, $compiled );
	$entry = include $file;
	\Nino\Modules\Cache::_invalidate( $appData );
	mkdir( dirname( $file ), 0777, true );
	$entry['body'] = '<p>other</p>';
	file_put_contents( $file, '<?php return '. var_export( $entry, true ). ';' );
	touch( $file, time() - 30 );
	clearstatcache();
	$last = $request( '' );
	\Nino\Modules\Cache::_prepare( $appData, $last );
	echo ' '. ( $last['/nino/http/response']['body'] ?? '' );
	exit( 0 );
}

// A reader of the rule that a failed mark is no failed request: the file of the mark is a directory, the drop is a write of the workbench that
// answers 200, and the handler of a request is the real one. Arguments: markfail, the sandbox
if( ( $argv[1] ?? '' ) === 'markfail' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
	mkdir( $sandbox. '/private/data/.cache-generation', 0777, true );

	$tool = [
		'/nino/http/request'	=> [ 'method' => 'POST', 'rawMethod' => 'POST', 'uri' => '/_admin/elements', 'query' => [] ],
		'/nino/http/response'	=> [ 'statusCode' => 200, 'header' => [], 'body' => '{}' ],
	];
	\Nino\Modules\Cache::callbackOutput( $appData, $tool );
	echo 'survived '. $tool['/nino/http/response']['statusCode'];
	exit( 0 );
}

// The drop of the order pin: signals when the drop is through. Arguments: dropsignal, the sandbox, the directory of the signal files
if( ( $argv[1] ?? '' ) === 'dropsignal' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $signals ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
	\Nino\Modules\Cache::_invalidate( $appData );
	touch( $signals. '/dropped' );
	exit( 0 );
}

// The dropper of the stress run: what a write in the workbench does - the data changes, then the cache is dropped. Arguments: drop, the sandbox, the signals, the rounds
if( ( $argv[1] ?? '' ) === 'drop' ) {

	require __DIR__. '/../_nino/Nino.php';

	[ , , $sandbox, $signals, $rounds ] = $argv;

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/dir'] = '';
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	for( $round = 1; $round <= (int) $rounds; $round++ ) {
		file_put_contents( $sandbox. '/version', (string) $round );
		\Nino\Modules\Cache::_invalidate( $appData );
		usleep( random_int( 0, 500 ) );
	}

	touch( $signals. '/done' );
	exit( 0 );
}

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'cache-generation' );
$sandbox = ninoSandboxDir( $appData );

$appData['/nino/cache/status']		= true;
$appData['/nino/cache/ttl']				= 600;
$appData['/nino/cache/blacklist']	= [];

echo "Sandbox: $sandbox\n\n";

$spawn = static function( array $arguments ): array {
	$process = proc_open( [ PHP_BINARY, __FILE__, ...$arguments ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	return [ $process, $pipes ];
};
$finish = static function( array $child ): array {
	[ $process, $pipes ] = $child;
	$out	= stream_get_contents( $pipes[1] );
	$err	= stream_get_contents( $pipes[2] );
	return [ proc_close( $process ), trim( $out ), trim( $err ) ];
};
// Whether the signal came: a guard against a hang, not a verdict, and it ends at once where the child that is to give the signal has ended - a child
// that died on a warning (the handler of a request ends the process with status 0 and says nothing) gives none
$wait = static function( string $signals, string $name, ?array $child = null ): bool {

	for( $try = 0; $try < 30000 && file_exists( $signals. '/'. $name ) === false; $try++ ) {

		if( $child !== null && proc_get_status( $child[0] )['running'] === false ) {
			clearstatcache( true, $signals. '/'. $name );
			break;
		}

		usleep( 1000 );
		clearstatcache( true, $signals. '/'. $name );
	}

	return file_exists( $signals. '/'. $name );
};
$entries = static fn(): array => glob( $sandbox. '/private/data/cache/*.php' ) ?: [];
$page = static fn( string $body ): array => [
	'/nino/http/request'	=> [ 'method' => 'GET', 'rawMethod' => 'GET', 'uri' => '/home', 'query' => [] ],
	'/nino/http/response'	=> [ 'uri' => '/home', 'locale' => 'de_DE', 'statusCode' => 200, 'header' => [], 'body' => $body ],
];

echo "A render that began before a drop\n";

$signals = $sandbox. '/signals-one';
mkdir( $signals );
$renderer = $spawn( [ 'render', $sandbox, $signals, 'old', 'wait' ] );
$began = $wait( $signals, 'rendered', $renderer );
\Nino\Modules\Cache::_invalidate( $appData );
touch( $signals. '/go' );
$ended = $wait( $signals, 'stored', $renderer );
[ $status, $out, $errors ] = $finish( $renderer );
check( 'the renderer began, went through its store and ends without an error', $began === true && $ended === true && $out === 'stored' && $status === 0 && $errors === '' );
check( 'a page rendered before the drop is not stored after it', $entries() === [] );
// The comparison before the write is what spares the write: the page was not even begun, so its lock file was never made
check( '...and was not even written: its lock side-car is not there', file_exists( $sandbox. '/private/data/.locks/'. sha1( '/data/cache/'. sha1( '/home|de_DE' ). '.php' ). '.lock' ) === false );

$next = $page( '<p>new</p>' );
check( 'the next request is a miss', \Nino\Modules\Cache::_prepare( $appData, $next ) === false );
\Nino\Modules\Cache::callbackOutput( $appData, $next );
check( '...and its page is stored', count( $entries() ) === 1 && ( include $entries()[0] )['body'] === '<p>new</p>' );
$hit = $page( '' );
check( '...and answered on the one after', \Nino\Modules\Cache::_prepare( $appData, $hit ) === true && $hit['/nino/http/response']['body'] === '<p>new</p>' );

echo "\nA render that began at the start of the request (init)\n";

\Nino\Modules\Cache::_invalidate( $appData );
$signals = $sandbox. '/signals-init';
mkdir( $signals );
$renderer = $spawn( [ 'render', $sandbox, $signals, 'early', 'init' ] );
$began = $wait( $signals, 'rendered', $renderer );
\Nino\Modules\Cache::_invalidate( $appData );
touch( $signals. '/go' );
$ended = $wait( $signals, 'stored', $renderer );
[ $status, $out, $errors ] = $finish( $renderer );
check( 'a page of a request whose init() ran before the drop is not stored after it', $began === true && $ended === true && $out === 'stored' && $status === 0 && $errors === '' && $entries() === [] );

echo "\nA render with no drop meanwhile\n";

\Nino\Modules\Cache::_invalidate( $appData );
$signals = $sandbox. '/signals-two';
mkdir( $signals );
$renderer = $spawn( [ 'render', $sandbox, $signals, 'fresh', 'wait' ] );
$began = $wait( $signals, 'rendered', $renderer );
touch( $signals. '/go' );
$ended = $wait( $signals, 'stored', $renderer );
[ $status, $out, $errors ] = $finish( $renderer );
check( 'a page rendered after the last drop is stored', $began === true && $ended === true && $out === 'stored' && $status === 0 && $errors === '' && count( $entries() ) === 1 && ( include $entries()[0] )['body'] === '<p>fresh</p>' );

echo "\nA request that drops the cache itself\n";

// A request of its own (its own copy of the data of the request): the mark it took at init() and the drops it makes
\Nino\Modules\Cache::_invalidate( $appData );
$own = $appData;
\Nino\Modules\Cache::_begin( $own );
\Nino\Modules\Cache::_invalidate( $own );
$mine = $page( '<p>mine</p>' );
\Nino\Modules\Cache::callbackOutput( $own, $mine );
check( 'a request that dropped the cache after its init() stores a page it renders after its own drop', count( $entries() ) === 1 && ( include $entries()[0] )['body'] === '<p>mine</p>' );

$own = $appData;
\Nino\Modules\Cache::_begin( $own );
// Another request drops the cache between the init() of this one and its own drop
\Nino\Modules\Cache::_invalidate( $appData );
\Nino\Modules\Cache::_invalidate( $own );
$late = $page( '<p>late</p>' );
\Nino\Modules\Cache::callbackOutput( $own, $late );
check( '...and where another drop came between its init() and its own, its page is not stored', $entries() === [] );

echo "\nA drop that comes while the page is being written\n";

// The lock of the page is held here, so the writer has compared the marks and is waiting in putFileContent(): the drop runs, the lock is let go
// and the page is written across it. The writer reads the mark once more and takes its page away
\Nino\Modules\Cache::_invalidate( $appData );
$key		= sha1( '/home|de_DE' );
$held		= \Nino\Filesystem::lockFile( $appData, '/data/cache/'. $key. '.php' );
$signals = $sandbox. '/signals-three';
mkdir( $signals );
$renderer = $spawn( [ 'render', $sandbox, $signals, 'across', 'wait' ] );
$pid		= (int) proc_get_status( $renderer[0] )['pid'];
$began = $wait( $signals, 'rendered', $renderer );
touch( $signals. '/go' );
$wait( $signals, 'storing', $renderer );

$blocked = false;
for( $try = 0; $try < 30000 && $blocked === false; $try++ ) {
	foreach( file( '/proc/locks' ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/\s'. $pid. '\s/', $line ) === 1 )
			$blocked = true;
	$blocked === true || usleep( 1000 );
}
check( 'guard: the writer waits for the lock of its page', $began === true && $held === true && $blocked === true );

\Nino\Modules\Cache::_invalidate( $appData );
// The folder is made anew, as another writer's forceDir() makes it: the page is then written into it and nothing removes it but the writer
mkdir( $sandbox. '/private/data/cache', 0777, true );
\Nino\Filesystem::unlockFile( $appData, '/data/cache/'. $key. '.php' );
$ended = $wait( $signals, 'stored', $renderer );
[ $status, $out, $errors ] = $finish( $renderer );
check( 'the writer went through its store and ends without an error', $ended === true && $out === 'stored' && $status === 0 && $errors === '' );
check( 'a page that was written across a drop is not left behind', $entries() === [] );

echo "\nThe mark is written before anything is removed\n";

// The lock of the mark is held here, so the drop (a process of its own) waits at the write of its mark, before it has removed anything. A render that
// began before the drop stores meanwhile: the drop has not marked yet, so the page is written - and the drop that follows must take it
\Nino\Modules\Cache::_invalidate( $appData );
$signals = $sandbox. '/signals-order';
mkdir( $signals );
$old = $page( '<p>old</p>' );
$render = $appData;
\Nino\Modules\Cache::_begin( $render );
$holder = $appData;
$held = \Nino\Filesystem::lockFile( $holder, '/data/.cache-generation' );
$dropper = $spawn( [ 'dropsignal', $sandbox, $signals ] );
$pid = (int) proc_get_status( $dropper[0] )['pid'];
$blocked = false;
for( $try = 0; $try < 30000 && $blocked === false; $try++ ) {
	foreach( file( '/proc/locks' ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/\s'. $pid. '\s/', $line ) === 1 )
			$blocked = true;
	$blocked === true || usleep( 1000 );
}
check( 'guard: the drop waits for the lock of the mark', $held === true && $blocked === true );
\Nino\Modules\Cache::callbackOutput( $render, $old );
$stored = count( $entries() );
\Nino\Filesystem::unlockFile( $holder, '/data/.cache-generation' );
$dropped = $wait( $signals, 'dropped', $dropper );
[ $status, , $errors ] = $finish( $dropper );
check( 'guard: the page of the old render is written while the drop has not marked yet', $stored === 1 );
check( 'a page stored while a drop is under way is not left after it', $dropped === true && $status === 0 && $errors === '' && $entries() === [] );

echo "\nOPcache keeps a compiled copy of a page\n";

\Nino\Modules\Cache::_invalidate( $appData );
$signals = $sandbox. '/signals-opcache';
mkdir( $signals );
$reader = proc_open( [ PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0', '-d', 'opcache.revalidate_freq=60', __FILE__, 'opcache', $sandbox, $signals ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $readerPipes );
$read = $wait( $signals, 'hit', [ $reader ] );
\Nino\Modules\Cache::_invalidate( $appData );
touch( $signals. '/dropped' );
[ $status, $out, $errors ] = $finish( [ $reader, $readerPipes ] );
if( $out === 'skip' )
	echo "  SKIP  - OPcache is not loaded or not enabled for the cli here: the compiled copy of a page is not tested\n";
else {

	// Where php is run with a JIT configured next to an extension that overrides zend_execute_ex() (xdebug), a process that starts OPcache says
	// so on its error output, once, before it runs a line (seen in the CI of php 8.4, where the reader above is the one process that turns OPcache
	// on by -d: "JIT is incompatible with third party extensions that override zend_execute_ex(). JIT disabled."). It is the engine and no code
	// of ours: exactly that line is taken from the error output, any other line stays and fails the check
	$startup	= 'PHP Warning:  JIT is incompatible with third party extensions that override zend_execute_ex(). JIT disabled. in Unknown on line 0';
	$errors		= trim( implode( "\n", array_filter( explode( "\n", $errors ), static fn( string $line ): bool => trim( $line ) !== $startup ) ) );
	$passed		= $read === true && $out === 'hit miss <p>other</p>' && $status === 0 && $errors === '';
	check( 'a reader that has the page compiled answers a hit before a drop by another process and a miss after it, and after its own drop reads the page that is there ('. $out. ')', $passed );

	if( $passed === false )
		echo '        the reader signalled its hit: '. var_export( $read, true ). ', ended with status '. var_export( $status, true ). ', error output: '. var_export( implode( ' | ', array_slice( explode( "\n", $errors ), 0, 5 ) ), true ). "\n";
}

echo "\nA mark that cannot be written\n";

$failing = ninoSandbox( 'cache-generation-mark' );
mkdir( ninoSandboxDir( $failing ). '/private/data/.cache-generation', 0777, true );
$failing['/nino/cache/status'] = true;
ninoWarnings();
$errors = ninoErrors( static function() use ( &$failing ): void { \Nino\Modules\Cache::_invalidate( $failing ); } );
check( 'a drop whose mark cannot be written says so with a user warning and removes the pages all the same', count( $errors ) === 1 && $errors[0][0] === E_USER_WARNING && is_dir( ninoSandboxDir( $failing ). '/private/data/cache' ) === false );
$quiet = ninoSandbox( 'cache-generation-mark-off' );
mkdir( ninoSandboxDir( $quiet ). '/private/data/.cache-generation', 0777, true );
$quiet['/nino/cache/status'] = false;
$errors = ninoErrors( static function() use ( &$quiet ): void { \Nino\Modules\Cache::_invalidate( $quiet ); } );
check( '...and says nothing where the cache is off', $errors === [] );
$markfail = ninoSandbox( 'cache-generation-mark-child' );
$child = $spawn( [ 'markfail', ninoSandboxDir( $markfail ) ] );
[ $status, $out, $errors ] = $finish( $child );
check( 'under the handler of a request a write of the workbench that drops the cache still ends 200 ('. $out. ')', $status === 0 && str_ends_with( $out, 'survived 200' ) );

echo "\nA backup leaves the mark out\n";

// The mark is a dot segment below data/, which a backup takes for transient (\Nino\Backup::_transient())
$mark = ( new \ReflectionClassConstant( \Nino\Modules\Cache::class, 'GENERATION' ) )->getValue();
$transient = new \ReflectionMethod( \Nino\Backup::class, '_transient' );
check( 'the mark ('. $mark. ') is no content of a backup', str_starts_with( $mark, '/data/' ) === true && $transient->invoke( null, substr( $mark, 6 ) ) === true );

echo "\nWriters of one page against a dropper that changes the data before each drop\n";

\Nino\Modules\Cache::_invalidate( $appData );
$signals = $sandbox. '/signals-stress';
mkdir( $signals );
file_put_contents( $sandbox. '/version', '0' );
$rounds		= 150;
$writers	= [ $spawn( [ 'render', $sandbox, $signals, 'w1', 'stress' ] ), $spawn( [ 'render', $sandbox, $signals, 'w2', 'stress' ] ), $spawn( [ 'render', $sandbox, $signals, 'w3', 'stress' ] ) ];
// The dropper starts when every writer is in its loop
foreach( [ 'w1', 'w2', 'w3' ] as $label )
	$wait( $signals, 'ready-'. $label, $writers[ (int) substr( $label, 1 ) - 1 ] );

$dropper	= $spawn( [ 'drop', $sandbox, $signals, (string) $rounds ] );
$ended		= [ $finish( $dropper ) ];

foreach( $writers as $writer )
	$ended[] = $finish( $writer );

$failed = array_filter( $ended, static fn( array $end ): bool => $end[0] !== 0 || $end[2] !== '' );
check( 'no process of the run ends with an error or says anything on its error output ('. json_encode( array_column( $ended, 2 ) ). ')', $failed === [] );
check( 'every writer went through many rounds, each of them a read of the page and a render ('. implode( '/', array_column( array_slice( $ended, 1 ), 1 ) ). ')', min( array_map( 'intval', array_column( array_slice( $ended, 1 ), 1 ) ) ) >= 20 );
$stored = $entries() === [] ? null : ( include $entries()[0] )['body'];
check( 'the data was written '. $rounds. ' times; what is stored after the last drop is nothing or the page of the last data ('. json_encode( $stored ). ')', $stored === null || $stored === '<p>'. $rounds. '</p>' );

ninoDone( $appData );
