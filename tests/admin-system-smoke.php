<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-system-smoke.php	Dependency-free smoke test for the system panels of the workbench
 *											(_admin/Admin.php): the recovery page - its secret, the account gate, a
 *											restore without the Backups module, the accounts it can make, an action
 *											that is no string -, Backups and Restore, Config and the Lockout tab,
 *											Language, the Recovery password, Maintenance, Users and Roles. The
 *											Restore checks count the temporary files a restore leaves in the
 *											system's temp directory by the mark of this suite's own project, so
 *											a backup of another project beside it does not move a count. Runs
 *											against an isolated sandbox directory, never touches the real
 *											project data.
 *
 *	Usage: php tests/admin-system-smoke.php
 */

// The checks of the backup count the files of the system's temp directory before and after - "nothing is left behind" - by the mark of this suite's project
// ($ownTemp below). The suite runs in a temp directory of its own as well: it starts itself once more with sys_temp_dir set to a directory that only it makes
// files in, and takes that directory away when it is done. What the run prints and its exit status are those of the run that does the work
if( getenv( 'NINO_SMOKE_OWN_TEMP' ) === false && ( $argv[1] ?? '' ) === '' ) {

	$own = sys_get_temp_dir(). '/nino-system-smoke-'. bin2hex( random_bytes( 6 ) );
	mkdir( $own, 0700 );
	$run = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. $own, __FILE__ ], [ 0 => STDIN, 1 => STDOUT, 2 => STDERR ], $none, null, array_merge( getenv(), [ 'NINO_SMOKE_OWN_TEMP' => $own ] ) );
	$code = is_resource( $run ) === true ? proc_close( $run ) : 1;

	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $own, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $left )
		$left->isDir() === true && $left->isLink() === false ? @rmdir( $left->getPathname() ) : @unlink( $left->getPathname() );

	@rmdir( $own );
	exit( $code );
}

// Run as a child of itself (see "Recovery::handlePost without a Backups
// module" below): a kernel whose autoloader refuses the Backups panel, which
// is the only way to be without that class once this suite has loaded it.
// Prints the status the restore answered, or the error it threw
if( ( $argv[1] ?? '' ) === 'restore-without-backups' ) {
	require __DIR__. '/harness.php';
	$appData = ninoSandbox( 'recovery-child' );
	foreach( spl_autoload_functions() as $loader ) {
		spl_autoload_unregister( $loader );
		spl_autoload_register( function( string $class ) use ( $loader ): void {
			if( $class !== 'Nino\\Modules\\Backups\\Admin' )
				$loader( $class );
		} );
	}
	\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
	try {
		[ $status ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => 'not-a-date' ], 'recovery/restore' );
		echo $status;
	} catch( \Throwable $e ) {
		echo get_class( $e ). ': '. $e->getMessage();
	}
	\Nino\Filesystem::removeDir( ninoSandboxDir( $appData ) );
	exit;
}

// Run as a child of itself (see "A counter file that cannot be read" below): the recovery check over a lockout.json that is there and that PHP cannot open, under
// the handler of errors of a request, where the process is the user nobody if it started as root. Prints the answers and the counter of each: [ right password,
// tries after it, wrong password, tries after it ]. Arguments: the mode, the project
if( ( $argv[1] ?? '' ) === 'recovery-unreadable' ) {

	require __DIR__. '/harness.php';
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	$appData = [ './nino/uid' => $argv[2] ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path']				= $argv[2];
	$appData['./nino/filesystem/configpath']	= $argv[2]. '/private';
	$appData['./nino/filesystem/contentpath']	= $argv[2]. '/private';
	$appData['./nino/filesystem/publicpath']	= $argv[2]. '/public';

	if( posix_geteuid() === 0 && ( posix_setgid( 65534 ) === false || posix_setuid( 65534 ) === false ) ) {
		echo 'cannot become nobody';
		exit( 3 );
	}

	$file		= \Nino\Filesystem::path( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json' );
	$tries	= static function() use ( $file ): mixed {
		chmod( $file, 0600 );
		clearstatcache( true, $file );
		return json_decode( (string) file_get_contents( $file ), true )['tries'] ?? null;
	};

	$answer = [ \Nino\Admin\Recovery::verify( $appData, 'the real password' ) ];
	$answer[] = $tries();

	// The file the answer wrote is the process's own: shut it the same way
	chmod( $file, 0 );
	clearstatcache( true, $file );
	unset( $appData['./nino/filesystem/cache'] );
	$answer[] = \Nino\Admin\Recovery::verify( $appData, 'not the password' );
	$answer[] = $tries();
	echo json_encode( $answer );
	exit;
}

// Run as a child of itself (see "The daily backup makes one attempt a day"
// below): the first authenticated request of the day over a project directory
// the parent made, with a memory limit one megabyte above what the process has
// when the run begins, which the run - a few chunks of its archive - does not stay
// under. Prints the limit it gave itself and "survived" when it comes back; the
// fatal error of the limit is what the parent expects of the first run
if( ( $argv[1] ?? '' ) === 'daily-backup' || ( $argv[1] ?? '' ) === 'daily-backup-burn' ) {

	// The second form has a feature in its project whose manifest never ends: the run is ended by the time limit the child was given, wherever the machine is
	// as fast as it may be (see "The same with the time limit" below)
	if( $argv[1] === 'daily-backup-burn' )
		define( 'NINO_FEATURES_DIR', $argv[3] );

	require __DIR__. '/harness.php';
	$appData = [ './nino/uid' => $argv[2] ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path']				= $argv[2];
	$appData['./nino/filesystem/configpath']	= $argv[2]. '/private';
	$appData['./nino/filesystem/contentpath']	= $argv[2]. '/private';
	$appData['./nino/filesystem/publicpath']	= $argv[2]. '/public';

	// The day the parent fixed for its backups: this process is a request of that day, whatever the clock says by the time it runs
	$appData['./nino/backups/today'] = (string) getenv( 'NINO_SMOKE_TODAY' );

	if( $argv[1] === 'daily-backup' ) {

		// The code of the run is read before the limit is taken, so that the megabyte is the run's to pack with and not what loading its classes costs:
		// a project with many features reads more of them, and the run has to come as far as counting what it packs
		foreach( [ \Nino\Backup::class, \Nino\Backup\Seal::class, \Nino\Modules\Backups::class, \Nino\Features::class, \Nino\Callbacks::class, \Nino\Filesystem::class, \Nino\Packages::class ] as $read )
			class_exists( $read );
		\Nino\Features::all( $appData );

		// The limit is taken where the packing begins - the run has made its note and counted what it packs by then - and it is what php holds at that moment: php
		// counts in blocks of two megabytes, and how much of the last block is free is a matter of how much code was read before, which differs with the features
		// of the project. So what is free of the blocks is taken first, down to a rest too small for a megabyte of the archive, and the first piece the packing
		// reads is the end of the request - on a project with no feature as on one with forty
		\Nino\Backup::$packing = static function() use ( &$filled ): void {

			if( $filled !== null )
				return;

			$filled = [];

			while( memory_get_usage( true ) - memory_get_usage() > 262144 && count( $filled ) < 4096 )
				$filled[] = str_repeat( ' ', 32768 );

			$squeeze = memory_get_usage( true );
			ini_set( 'memory_limit', (string) $squeeze );
			echo 'limit='. $squeeze. "\n";
		};
	}

	\Nino\Modules\Backups::maybeRun( $appData );
	echo 'survived';
	exit;
}

// Run as a child of itself (see "The daily backup from a request outside the workbench" below): the kernel alone, as index.php loads it for a
// surface outside the workbench, over a project directory the parent made. Arguments: the tree of the kernel, the project, whether the
// account signs in. Prints what the call of the daily backup did to the process: whether the shell was there before and after, and what was raised
if( ( $argv[1] ?? '' ) === 'daily-outside' ) {

	define( 'NINO_FEATURES_DIR', $argv[3]. '/features' );
	require $argv[2]. '/_nino/Nino.php';

	$raised = [];
	set_error_handler( static function( int $level, string $message ) use ( &$raised ): bool {
		if( ( error_reporting() & $level ) !== 0 )
			$raised[] = $level. ': '. $message;
		return true;
	} );

	$appData = [ './nino/uid' => $argv[3] ];
	\Nino\AppData::prepare( $appData );
	$appData['./nino/filesystem/path']				= $argv[3];
	$appData['./nino/filesystem/configpath']	= $argv[3]. '/private';
	$appData['./nino/filesystem/contentpath']	= $argv[3]. '/private';
	$appData['./nino/filesystem/publicpath']	= $argv[3]. '/public';
	\Nino\AppData::init( $appData );

	if( ( $argv[4] ?? '0' ) === '1' )
		\Nino\Auth::loginUser( $appData, 'outside@example.com', 'correct horse battery staple' );

	// Every file of the project with its size, its time and its bytes
	$state = static function() use ( $argv ): array {
		$files = [];
		clearstatcache();
		foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $argv[3], FilesystemIterator::SKIP_DOTS ) ) as $file )
			if( $file->isFile() === true )
				$files[$file->getPathname()] = [ $file->getSize(), $file->getMTime(), md5( (string) file_get_contents( $file->getPathname() ) ) ];
		ksort( $files );
		return $files;
	};

	$before	= class_exists( '\\Nino\\Admin\\Admin', false );
	$files	= $state();
	\Nino\Modules\Backups::maybeRun( $appData );

	// The fifth argument asks for a second call, with today's archive there already: the sign-in writes the account's own record, which is why the
	// files are taken after it, and what the two calls write is told by the files being the same afterwards
	if( ( $argv[5] ?? '0' ) === '1' ) {
		\Nino\Modules\Backups::maybeRun( $appData );
		$same = $state() === $files;
	}

	echo json_encode( [ 'before' => $before, 'after' => class_exists( '\\Nino\\Admin\\Admin', false ), 'raised' => $raised, 'same' => $same ?? null ] );
	exit( 0 );
}

require __DIR__. '/harness.php';

/*	A stream that a disk that is full or a file that cannot be written is made of, without a disk that is full: it keeps
	what it is given in memory and, past a limit, refuses it - loudly (a write that returns 0) or silently (a write that
	says it wrote and keeps nothing, which is what the last piece of a gzip stream does on a full disk). One wrapper, so the
	test needs neither root nor a mount	*/
class NinoFullStream {
	public static array $files = [];
	public static int $limit = PHP_INT_MAX;
	public static bool $silent = false;
	public $context;
	private string $key = '';
	private int $at = 0;
	public function stream_open( string $path, string $mode ): bool {
		$this->key = $path;
		if( str_contains( $mode, 'w' ) === true )
			self::$files[$path] = '';
		else if( isset( self::$files[$path] ) === false )
			return false;
		$this->at = 0;
		return true;
	}
	public function stream_write( string $data ): int|false {
		$room = max( 0, self::$limit - $this->at );
		if( $room < strlen( $data ) && self::$silent === false )
			return $room === 0 ? 0 : $room;
		$put = substr( $data, 0, $room );
		self::$files[$this->key] = substr( self::$files[$this->key], 0, $this->at ). $put. substr( self::$files[$this->key], $this->at + strlen( $put ) );
		$this->at += strlen( $data );
		return strlen( $data );
	}
	public function stream_read( int $count ): string|false {
		$out = substr( self::$files[$this->key], $this->at, $count );
		$this->at += strlen( $out );
		return $out;
	}
	public function stream_eof(): bool { return $this->at >= strlen( self::$files[$this->key] ); }
	public function stream_tell(): int { return $this->at; }
	public function stream_seek( int $offset, int $whence ): bool {
		$this->at = $whence === SEEK_CUR ? $this->at + $offset : ( $whence === SEEK_END ? strlen( self::$files[$this->key] ) + $offset : $offset );
		return $this->at >= 0;
	}
	public function stream_stat(): array { return [ 'size' => strlen( self::$files[$this->key] ) ]; }
	public function url_stat( string $path, int $flags ): array|false { return isset( self::$files[$path] ) ? [ 'size' => strlen( self::$files[$path] ), 'mode' => 0100644 ] : false; }
	public function stream_flush(): bool { return true; }
	public function stream_close(): void {}
}
stream_wrapper_register( 'ninofull', NinoFullStream::class );

$appData = ninoSandbox( 'admin-system' );
$sandbox = ninoSandboxDir( $appData );

// The day of the daily backup, taken once and fixed through the key the module reads it from (maybeRun(), missed() and lacking() all read it): a run that
// crosses midnight is a run of one day. The checks below name this day, not date(), which moves under them. Measured: with the clock passing midnight between
// the first backup check and the note checks, six checks went red from the missed() ones on
$today = date( 'Y-m-d' );
$appData['./nino/backups/today'] = $today;

// What the runs of THIS project leave in the system's temp directory, which is the mark of the project in the name (Backup::_tempId()): the directory is shared with
// whatever else runs on the machine, and a backup or a restore of another project beside this suite is none of its files
$tempMark = ( new ReflectionMethod( \Nino\Backup::class, '_tempId' ) )->invokeArgs( null, [ &$appData ] );
$ownTemp = static function( array $kinds = [ 'backup', 'restore', 'snapshot' ], string $end = '*' ) use ( $tempMark ): array {
	$found = [];
	foreach( $kinds as $kind )
		$found = array_merge( $found, glob( sys_get_temp_dir(). '/nino'. $kind. '-'. $tempMark. '-'. $end ) ?: [] );
	return $found;
};
mkdir( $sandbox. '/private/elements', 0777, true );

// A hand-authored-shaped type file (top-level 'title' key, real locale content) -
// apiSave must only ever touch 'title'/'model', never this real content
file_put_contents( $sandbox. '/private/elements/testtype.php', '<?php return [
	\'title\'	=> \'Test Type\',
	\'model\'	=> [ \'name\' => [ \'type\' => \'string\', \'locale\' => true ] ],
	\'*\'			=> [ \'*\' => [] ],
	\'de_DE\'	=> [ \'item1\' => [ \'name\' => \'Hallo\' ] ],
];' );

// Config::apiList() reads config.php fresh rather than $appData (see its
// docblock) - a real deployment always has $appData booted from this file
// in the first place, so mirror that here instead of only setting $appData
\Nino\Filesystem::putFileContent( $appData, '/config.php', [
	'/nino/error/display'			=> true,
	'/nino/auth/maxtries'			=> 5,
	'/nino/auth/cooldown'			=> 3600,
	'/nino/locales/native'		=> $appData['/nino/locales/native'],
	'/nino/locales/available'	=> $appData['/nino/locales/available'],
] );

// A set-up project with one developer account, logged in - the shell serves
// the workbench, every panel action runs against this session
$appData['/nino/auth/roles'] = \Nino\Modules\Users\Roles::defaults( $appData );
// ...and as config.php holds them, which is what a role action decides against
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/roles' ] );
ninoUser( $appData, 'dev@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- Recovery secret and the account gate ---------------------------------

echo "Recovery::verify / Admin::guard / guardPerm\n";

check( 'a fresh checkout has no recovery secret at all', \Nino\Admin\Recovery::hash( $appData ) === null );
check( 'so every attempt fails rather than matching anything', \Nino\Admin\Recovery::verify( $appData, '' ) === 401 );
check( 'storing a secret succeeds', \Nino\Admin\Recovery::set( $appData, 'the real password' ) === true );
check( 'a wrong secret is still rejected', \Nino\Admin\Recovery::verify( $appData, 'not the password' ) === 401 );
check( 'the right one verifies', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 200 );

// 5 wrong attempts trip the lockout
for( $i = 0; $i < 5; $i++ )
	\Nino\Admin\Recovery::verify( $appData, 'definitely-the-wrong-password' );
check( 'the 6th attempt is locked out (429), not just rejected as wrong', \Nino\Admin\Recovery::verify( $appData, 'definitely-the-wrong-password' ) === 429 );
check( 'the lockout applies regardless of the secret tried next', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 429 );
// Reset the lockout state for the rest of the file - a fresh cooldown window shouldn't leak into later checks
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );

// A counter file that is not the counter. getFileContent()'s $default
// answers for a file that is not there; a file that IS there answers with
// what it holds, and an empty, truncated or unreadable .json decodes to
// null. Under a callback typed `array $state` that was a TypeError, ie. a
// 500 on the one door left to somebody who is locked out of the workbench,
// until the file was repaired by hand. Nothing here can produce such a file
// - _writeFile() renames a temp file into place - but a partial deploy, a
// hand edit or a uid mismatch on the read can
$lockoutFile = \Nino\Filesystem::path( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json' );
foreach( [ 'an empty' => '', 'a truncated' => '{ "tries": ', 'a non-array' => '7' ] as $what => $bytes ) {

	file_put_contents( $lockoutFile, $bytes );
	clearstatcache( true, $lockoutFile );
	unset( $appData['./nino/filesystem/cache'][ \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json' ] );

	check( $what. ' lockout.json still lets recovery answer, rather than 500ing the door shut', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 200 );
}
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );

// A counter file that cannot be read: it is there, PHP is shut out (mode 0, and the process is the user nobody where it started as root). The counter starts over, as
// it does for a file that holds nothing, and the answer is the one a counter that was never there gives: the right secret opens the door, a wrong one is counted
$unreadable = $sandbox. '/unreadable-lockout';
mkdir( $unreadable. '/private/.auth', 0777, true );
mkdir( $unreadable. '/public', 0777, true );
// The user nobody has to be able to walk down to the project: the temp directory of this run is made for its owner alone
if( getenv( 'NINO_SMOKE_OWN_TEMP' ) !== false )
	chmod( (string) getenv( 'NINO_SMOKE_OWN_TEMP' ), 0711 );

chmod( $unreadable, 0777 );
chmod( $unreadable. '/private', 0777 );
chmod( $unreadable. '/private/.auth', 0777 );
$recoveryApp = [ './nino/uid' => $unreadable ];
\Nino\AppData::prepare( $recoveryApp );
foreach( [ 'path' => $unreadable, 'configpath' => $unreadable. '/private', 'contentpath' => $unreadable. '/private', 'publicpath' => $unreadable. '/public' ] as $name => $where )
	$recoveryApp['./nino/filesystem/'. $name] = $where;
\Nino\Admin\Recovery::set( $recoveryApp, 'the real password' );
chmod( \Nino\Admin\Recovery::path( $recoveryApp ), 0644 );
file_put_contents( $unreadable. '/private/.auth/lockout.json', json_encode( [ 'tries' => 4, 'until' => time() - 5 ] ) );
chmod( $unreadable. '/private/.auth/lockout.json', 0 );
$unreadableSaid = (string) shell_exec( 'timeout 120 '. escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' recovery-unreadable '. escapeshellarg( $unreadable ) );
check( 'a lockout.json that is there and cannot be read lets the right recovery secret in (200) and writes the counter afresh, and a wrong one is answered 401 and counted from the start', $unreadableSaid === '[200,0,401,1]' );

// How long an answer takes is itself an answer: an installation whose secret file went missing must not reject faster than one that has a secret to reject
// against - see \\Nino\\Auth::decoyHash(). A clock is no proof of that on a machine that does other things as well, so the protection is shown by what it is made of:
// the one attempt that is made leaves the same trace with and without a secret, it is one password_verify() whatever the file holds, and the decoy it verifies
// against is made as the hashes the secret is stored as are (below, once a secret has been stored again)
$attempt = static function() use ( &$appData ): array {
	// A fresh window each time, so neither attempt is cut short by the cooldown
	\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
	$status = \Nino\Admin\Recovery::verify( $appData, 'definitely-the-wrong-password' );
	clearstatcache();
	unset( $appData['./nino/filesystem/cache'][ \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json' ] );
	return [ $status, \Nino\Filesystem::getFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [] )['tries'] ?? null ];
};

$withSecret = $attempt();
@unlink( \Nino\Admin\Recovery::path( $appData ) );
$withoutSecret = $attempt();

// The decoy is \Nino\Auth::decoyHash(): the one call that verifies against it is in the source of the class
$adminSource = (string) @file_get_contents( __DIR__. '/../_admin/Admin.php' );
$recovery = '<?php '. substr( $adminSource, (int) strpos( $adminSource, 'class Recovery {' ) );
$verifyCalls = ninoCalls( $recovery, 'verify' );
$decoyFile = \Nino\Filesystem::path( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json' );
$decoy = (string) ( \Nino\Filesystem::getFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json', [] )['hash'] ?? '' );
check( 'the decoy is kept in a file of the private directory after the first attempts, and is a hash of the algorithm and the cost this php hashes with, on every php', is_file( $decoyFile ) === true && $decoy !== '' && password_needs_rehash( $decoy, PASSWORD_DEFAULT ) === false );
check( 'losing the secret file leaves no stored hash', \Nino\Admin\Recovery::hash( $appData ) === null );
check( 'so nothing authenticates, least of all against the decoy', \Nino\Admin\Recovery::verify( $appData, 'definitely-the-wrong-password' ) === 401 );
check( 'and that rejection is the same attempt as one against a real hash: the same answer and the same trace - one try counted - with a secret and without', $withSecret === [ 401, 1 ] && $withoutSecret === [ 401, 1 ] );
check( 'it is ONE password_verify() whatever the file holds - against the hash of the secret, or the decoy where there is none - read as php reads the source, and no other way of comparing a secret stands in verify()',
	count( array_keys( $verifyCalls, 'password_verify', true ) ) === 1 && array_intersect( $verifyCalls, [ 'crypt', 'hash_equals', 'md5', 'sha1', 'strcmp' ] ) === [] );

check( 'the secret can be stored again for the rest of the file', \Nino\Admin\Recovery::set( $appData, 'the real password' ) === true );
$stored = password_get_info( (string) \Nino\Admin\Recovery::hash( $appData ) );
$decoyInfo = password_get_info( $decoy );

// The decoy has the algorithm and the cost of the hash the secret is stored as - on every php, the one that Nino asks for and any below it: the decoy is made by the php that runs
check( 'the decoy is of the algorithm and the cost of the hash the secret is stored as: nothing is cheaper to reject, or dearer, for a missing secret', ( $stored['algo'] ?? null ) !== null && $stored['algo'] === $decoyInfo['algo'] && ( $stored['options']['cost'] ?? null ) === ( $decoyInfo['options']['cost'] ?? 0 ) );

// It is made once and kept: asked again it is the same hash, and no hash is made for a rejection that finds it
$again = \Nino\Auth::decoyHash( $appData );
check( 'the decoy is made once for the installation: the next attempts find it and are verified against it, a rejection makes no hash of its own', $again === $decoy && \Nino\Auth::decoyHash( $appData ) === $decoy );
check( '...verify() asks for the decoy once, before the lock of the counter, and its only password_hash() is the one that stores the secret again, after the lock was left',
	count( array_keys( $verifyCalls, 'decoyHash', true ) ) === 1 && array_search( 'decoyHash', $verifyCalls, true ) < array_search( 'mutate', $verifyCalls, true )
	&& count( array_keys( $verifyCalls, 'password_hash', true ) ) === 1 && array_search( 'password_hash', $verifyCalls, true ) > array_search( 'mutate', $verifyCalls, true ) );

// A kept decoy that this php would make otherwise - another algorithm or cost - is made again, and kept: the one request that makes it makes the next ones right
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json', [ 'hash' => password_hash( 'x', PASSWORD_BCRYPT, [ 'cost' => 4 ] ) ] );
$remade = \Nino\Auth::decoyHash( $appData );
$keptNow = (string) ( \Nino\Filesystem::getFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json', [] )['hash'] ?? '' );
check( 'a decoy that was made at another cost - the php was changed - is made again at the cost this php hashes with, and the new one is kept', password_needs_rehash( $remade, PASSWORD_DEFAULT ) === false && $keptNow === $remade && $remade !== $decoy );
foreach( [ '{ "hash": ', '[]', '{"hash":5}', '{"hash":""}', '{"hash":"not a hash"}' ] as $broken ) {
	file_put_contents( $decoyFile, $broken );
	unset( $appData['./nino/filesystem/cache'][ \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json' ] );
	clearstatcache();
	check( 'a decoy file that holds '. $broken. ' is no decoy: one is made, and kept', password_needs_rehash( \Nino\Auth::decoyHash( $appData ), PASSWORD_DEFAULT ) === false );
}

// A secret that was stored at another cost - the installation moved to a newer php - costs what its own hash costs to check, and is stored again at the cost of this php once it was proven
\Nino\Admin\Recovery::writeHash( $appData, password_hash( 'the real password', PASSWORD_BCRYPT, [ 'cost' => 4 ] ) );
$old = \Nino\Admin\Recovery::hash( $appData );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
$wrong = \Nino\Admin\Recovery::verify( $appData, 'a wrong password' );
check( 'a wrong guess leaves the secret as it was stored, whatever its cost', $wrong === 401 && \Nino\Admin\Recovery::hash( $appData ) === $old );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
check( 'the right secret is let in, and a hash of another cost is stored again at the cost this php hashes with, written whole and still the secret', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 200
	&& \Nino\Admin\Recovery::hash( $appData ) !== $old && password_needs_rehash( (string) \Nino\Admin\Recovery::hash( $appData ), PASSWORD_DEFAULT ) === false && password_verify( 'the real password', (string) \Nino\Admin\Recovery::hash( $appData ) ) === true );
$current = \Nino\Admin\Recovery::hash( $appData );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
check( '...and a hash that is as it should be is not written again', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 200 && \Nino\Admin\Recovery::hash( $appData ) === $current );

// The decoy is asked on the way with a secret as on the way without one - the behaviour, whatever the form of the source: with the secret set and the decoy file gone, one attempt makes it
@unlink( $decoyFile );
unset( $appData['./nino/filesystem/cache'][ \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json' ] );
clearstatcache();
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
\Nino\Admin\Recovery::verify( $appData, 'a wrong password' );
check( 'with a secret set an attempt asks for the decoy as well: the file that was gone is made by it, and a wrong guess is refused', is_file( $decoyFile ) === true && \Nino\Admin\Recovery::hash( $appData ) !== null && \Nino\Admin\Recovery::verify( $appData, 'a wrong password' ) === 401 );

// A decoy whose secret is known lets nobody in where there is no secret
$knownDecoy = password_hash( 'the known secret', PASSWORD_DEFAULT );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/decoy.json', [ 'hash' => $knownDecoy ] );
$kept = \Nino\Admin\Recovery::hash( $appData );
@unlink( \Nino\Admin\Recovery::path( $appData ) );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
check( 'a decoy whose secret is known lets nobody in where the secret is missing: the answer is 401', \Nino\Admin\Recovery::verify( $appData, 'the known secret' ) === 401 );
\Nino\Admin\Recovery::writeHash( $appData, (string) $kept );

// A secret that was changed while a request was proven against the old one stays changed: the storing again is made only where the file still holds the hash that was checked
$store = new ReflectionMethod( \Nino\Admin\Recovery::class, '_rehash' );
$checked = password_hash( 'the old secret', PASSWORD_BCRYPT, [ 'cost' => 4 ] );
\Nino\Admin\Recovery::writeHash( $appData, $checked );
$changed = password_hash( 'the new secret', PASSWORD_DEFAULT );
\Nino\Admin\Recovery::writeHash( $appData, $changed );
$refused = $store->invokeArgs( null, [ &$appData, $checked, password_hash( 'the old secret', PASSWORD_DEFAULT ) ] );
check( 'a secret that was changed between the check and the storing again stays: nothing is written where the file holds another hash than the one that was checked',
	$refused === false && \Nino\Admin\Recovery::hash( $appData ) === $changed && password_verify( 'the new secret', (string) \Nino\Admin\Recovery::hash( $appData ) ) === true );
$next = password_hash( 'the new secret', PASSWORD_DEFAULT );
check( '...and where the file holds the hash that was checked it is stored', $store->invokeArgs( null, [ &$appData, $changed, $next ] ) === true && \Nino\Admin\Recovery::hash( $appData ) === $next );

// The two writes of the hash - setting and storing again - are made under one lock: a writer waits for the holder of it. The holder writes a mark before it lets go; a writer that is not
// held back returns before that mark is there (a slow machine can only make the mark be there early, and the check green)
$lockPath = \Nino\Admin\Recovery::path( $appData ). '.lock';
$mark = $sandbox. '/lock-released.txt';
@unlink( $mark );
$holdCode = '$lock = fopen( $argv[1], "c" ); flock( $lock, LOCK_EX ); echo "held\n"; usleep( 300000 ); file_put_contents( $argv[2], "x" ); flock( $lock, LOCK_UN );';
$hold = proc_open( [ PHP_BINARY, '-r', $holdCode, $lockPath, $mark ], [ 1 => [ 'pipe', 'w' ] ], $holdPipes );
$holding = is_resource( $hold ) === true && trim( (string) fgets( $holdPipes[1] ) ) === 'held';
\Nino\Admin\Recovery::writeHash( $appData, password_hash( 'a secret set while held', PASSWORD_DEFAULT ) );
$waited = is_file( $mark ) === true;
$store->invokeArgs( null, [ &$appData, (string) \Nino\Admin\Recovery::hash( $appData ), password_hash( 'x', PASSWORD_DEFAULT ) ] );
fclose( $holdPipes[1] );
proc_close( $hold );
check( 'setting the secret waits for the lock the storing again is made under: the holder had let go when the write returned', $holding === true && $waited === true );

// And end to end: a request that is proven against the old secret while the secret is being changed - the change is written while the request waits for the lock - leaves the new one
$oldSecret = password_hash( 'the old secret', PASSWORD_BCRYPT, [ 'cost' => 4 ] );
$newSecret = password_hash( 'the changed secret', PASSWORD_DEFAULT );
\Nino\Admin\Recovery::writeHash( $appData, $oldSecret );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
$changeCode = '$lock = fopen( $argv[1], "c" ); flock( $lock, LOCK_EX ); echo "held\n"; usleep( 300000 ); file_put_contents( $argv[2], $argv[3] ); flock( $lock, LOCK_UN );';
$stub = \Nino\Admin\Recovery::STUB_PREFIX. $newSecret. \Nino\Admin\Recovery::STUB_SUFFIX;
$change = proc_open( [ PHP_BINARY, '-r', $changeCode, $lockPath, \Nino\Admin\Recovery::path( $appData ), $stub ], [ 1 => [ 'pipe', 'w' ] ], $changePipes );
$changing = is_resource( $change ) === true && trim( (string) fgets( $changePipes[1] ) ) === 'held';
$answered = \Nino\Admin\Recovery::verify( $appData, 'the old secret' );
fclose( $changePipes[1] );
proc_close( $change );
clearstatcache();
check( 'a secret that was changed while a request was proven against the old one stays: the request is let in, and its storing again finds another hash than the one it checked and writes nothing',
	$changing === true && $answered === 200 && \Nino\Admin\Recovery::hash( $appData ) === $newSecret );
\Nino\Admin\Recovery::set( $appData, 'the real password' );
\Nino\Admin\Recovery::set( $appData, 'the real password' );
\Nino\Filesystem::putFileContent( $appData, \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json', [ 'tries' => 0, 'until' => 0 ] );
$noMarker = $appData;
unset( $noMarker['/nino/install/completed'] );
check( 'the secret alone counts as installed - losing the marker must not reopen the wizard', \Nino\Admin\Admin::isInstalled( $noMarker ) === true );

// The gate every panel action stands behind: a session with an account, and
// for anything but the everyone-panels that account's permission
\Nino\Auth::logoutUser( $appData );
$guardRequest = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
check( 'guard rejects an unauthed request', \Nino\Admin\Admin::guard( $appData, $guardRequest ) === false );
check( 'guard sets a 401', $guardRequest['/nino/http/response']['statusCode'] === 401 );

[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'types/list' );
check( 'a panel action is rejected while unauthed', $status === 401 );

ninoUser( $appData, 'editor@example.com', [ '/_admin/text/manage' ] );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'types/list' );
check( 'a structure panel\'s action is 403 for an account without its permission', $status === 403 );
check( '...and that panel is not in the account\'s navigation either', isset( \Nino\Admin\Admin::visiblePanels( $appData )['types'] ) === false && isset( \Nino\Admin\Admin::visiblePanels( $appData )['text'] ) === true );
check( 'a tab the account lacks the permission for is left off its pane', \Nino\Admin\Admin::visiblePanels( $appData )['text']['tabs'] === [] );

// The other way round: an account holding only a tab's permission gets the
// pane for the tab alone - no strip, since there is nothing to switch to
ninoUser( $appData, 'typesonly@example.com', [ '/_admin/types/manage' ] );
$typesOnly = \Nino\Admin\Admin::visiblePanels( $appData );
check( 'an account holding only a tab\'s permission gets the pane without the panel\'s own screen', isset( $typesOnly['elements'] ) === true && $typesOnly['elements']['own'] === false && array_keys( $typesOnly['elements']['tabs'] ) === [ 'types' ] );
check( '...rendered as the tab pane alone under the panel\'s own head - one tab is no strip, but the name stays', str_contains( \Nino\Admin\Admin::panesHtml( $appData ), '<div id="admin-content-elements" data-panel="elements" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">[[/_admin/nav/elements]]</h2><div class="admin-panel-actions"></div><button type="button" class="admin-panel-manual" data-manual="elements" aria-haspopup="dialog" aria-label="[[/_admin/common/label/manual]]" title="[[/_admin/common/label/manual]]">?</button></div><div id="admin-tab-types" data-tab="types" data-address-tab="types" hidden><div id="types-list"></div><div id="types-form"></div></div></div>' ) === true );
ninoDeleteUser( $appData, 'typesonly@example.com' );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'types/list' );
check( 'and 200 for full access', $status === 200 );
ninoDeleteUser( $appData, 'editor@example.com' );

echo "\n";


// --- Recovery::handlePost without a Backups module -------------------

echo "Recovery::handlePost without a Backups module\n";

// A delivery may drop the Backups module; the recovery page then offers the
// password reset alone and a restore is answered 501 (see the 'recovery/list'
// case). The date check read \Nino\Modules\Backups\Admin::ID_PATTERN before
// the class_exists() guard, so without the module the constant read threw
// first: a 500 behind the one door that is open when nothing else is.
// Measured in a child process whose autoloader refuses that class (see the
// top of this file)
$childAnswer = trim( (string) shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' restore-without-backups 2>&1' ) );
check( 'a delivery without the Backups module answers recovery/restore with 501, not a 500'. ( $childAnswer !== '501' ? ' - child said: '. substr( $childAnswer, 0, 120 ) : '' ), $childAnswer === '501' );

echo "\n";


// --- Dev\Restore ----------------------------------------------------------

echo "Restore - reads Backup's output independently, doesn't call into _admin/Admin.php\n";

/**
 *	The archives that carry the current second - one by hand, a snapshot of a restore - are given the second before, and the ones that stand in the seconds before it move with them:
 *	the next archive of the kind finds its id free and does not wait for the next second (see \Nino\Modules\Backups::freeId()). What an archive keeps beside it (its mark) moves with it.
 *
 *	@param		array 		&$appData			A sandbox's app data
 *	@param		string		$kind					'manual' for the archives by hand, 'snapshot' for the snapshots of restores
 *
 *	@return 	array											The ids that moved: id before => id after
 */
function sysFreeSecond( array &$appData, string $kind ): array {

	$dir		= \Nino\Modules\Backups::dir( $appData );
	$moved	= [];

	[ $prefix, $suffix ] = $kind === 'snapshot' ? [ 'pre-restore-', '' ] : [ '', '-manual' ];

	$chain = [];

	for( $second = time(); is_file( $dir. '/'. $prefix. date( 'Y-m-d-His', $second ). $suffix. '.php' ) === true; $second-- )
		$chain[] = $second;

	// The oldest goes first, so that every id it moves to is free
	foreach( array_reverse( $chain ) as $second ) {

		$from = $prefix. date( 'Y-m-d-His', $second ). $suffix;
		$to		= $prefix. date( 'Y-m-d-His', $second - 1 ). $suffix;

		foreach( glob( $dir. '/'. $from. '.*' ) ?: [] as $file )
			rename( $file, $dir. '/'. $to. substr( $file, strlen( $dir. '/'. $from ) ) );

		$moved[$from] = $to;
	}

	return $moved;
}

/** The activity log's lines that hold all of the given pieces, newest first */
$logLines = static function( string ...$pieces ) use ( &$appData ): array {
	return array_values( array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 200 ), static function( string $line ) use ( $pieces ): bool {
		foreach( $pieces as $piece )
			if( str_contains( $line, $piece ) === false )
				return false;
		return true;
	} ) );
};

mkdir( $sandbox. '/_admin', 0777, true );
mkdir( $sandbox. '/_admin', 0777, true );

$appData['/nino/auth/maxtries'] 	= 5;
$appData['/nino/auth/cooldown'] 	= 3600;
$appData['/nino/auth/user'] 			= $appData['/nino/auth/user'] ?? [];
ninoUser( $appData, 'admin@example.com' );
// The guard checks above already ran today's backup, before this account
// existed - drop it so the one restored below carries the account
array_map( 'unlink', glob( $sandbox. '/private/.backups/*.php' ) ?: [] );

$guardOk = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Admin\Admin::guard( $appData, $guardOk ); // bootstraps + creates today's backup as a side effect

check( 'Backup::maybeRun (via Admin::guard) writes the archive key into the private directory', is_file( $sandbox. '/private/.auth/backup-key.php' ) === true );

check( 'the archives land under the private directory, not in a tool folder', is_dir( $sandbox. '/private/.backups' ) === true );

// Regression: an install that already had Backup running (key already in
// config.php) before this out-of-config copy existed must still get one
// written on the next admin request - not just on the very first bootstrap
unlink( $sandbox. '/private/.auth/backup-key.php' );
\Nino\Admin\Admin::guard( $appData, $guardOk );
check( 'Backup::maybeRun re-creates a missing key copy on an already-bootstrapped install', is_file( $sandbox. '/private/.auth/backup-key.php' ) === true );

// Restore has to find the archives on an installation that is nothing but a
// kernel and the workbench shell - a broken one is what reaches for it, and by
// this line the test process is the opposite of that: a sandbox full of
// fixtures, accounts, panels and an appData every check above has written to.
// Only a subprocess can say what a bare boot sees. The driver below requires
// \Nino.php and _admin/Admin.php and nothing else, and asks the panel for its
// list: what it answers, it found on disk under private/, not in anything this
// file put there. That is why the panel keeps its own copy of the archive
// directory and the key path instead of reaching for \Nino\Modules\Backups'
// private constants (see its _backupDir() and _key()).
$standaloneDriver = $sandbox. '/restore-standalone.php';
file_put_contents( $standaloneDriver, '<?php
declare(strict_types=1);
require '. var_export( __DIR__. '/../_nino/Nino.php', true ). ';
require '. var_export( __DIR__. '/../_admin/Admin.php', true ). ';
set_error_handler( function() { return true; } );
$appData = [ "./nino/uid" => '. var_export( $sandbox, true ). ' ];
\Nino\AppData::prepare( $appData );
$appData["./nino/filesystem/path"]				= '. var_export( $sandbox, true ). ';
$appData["./nino/filesystem/configpath"]	= '. var_export( $sandbox. '/private', true ). ';
$appData["./nino/filesystem/contentpath"] = '. var_export( $sandbox. '/private', true ). ';
$appData["./nino/filesystem/publicpath"]	= '. var_export( $sandbox. '/public', true ). ';
$appData["/nino/dir"] = "";
\Nino\AppData::init( $appData );
echo json_encode( [
	"dates" => \Nino\Modules\Backups\Admin::dates( $appData ),
] );
' );

$standalone = json_decode( (string) shell_exec( 'php '. escapeshellarg( $standaloneDriver ). ' 2>/dev/null' ), true ) ?? [];

check( '...and still finds the archives from there', in_array( $today, $standalone['dates'] ?? [], true ) === true );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
$dates = array_column( $body['archives'] ?? [], 'id' );
check( 'apiList finds today\'s backup without reading config.php\'s own copy of the dir/key', count( $dates ) === 1 && $dates[0] === $today );

/*	"Back up now": one more archive, named by date and time, beside the daily
	one. Today's Y-m-d.php is the state before the day's work - the first
	authenticated request wrote it - and a click in the afternoon must not
	replace it. Done before the restores below, which write snapshots of their
	own into the same directory and would change what the checks above count	*/
$nowDir			= $sandbox. '/private/.backups';
// Two patterns and no GLOB_BRACE: the constant is glibc's, and a php on musl has none
$timedFiles	= static function() use ( $nowDir ): array {

	$stamp = $nowDir. '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]';
	$found = array_map( 'basename', array_merge( glob( $stamp. '.php' ) ?: [], glob( $stamp. '-manual.php' ) ?: [] ) );
	sort( $found );

	return $found;
};
$dailyFile	= $nowDir. '/'. $today. '.php';
$dailyBytes	= (string) file_get_contents( $dailyFile );

$nowId = \Nino\Modules\Backups::now( $appData );
check( 'Backups::now writes an archive named by date and time', is_string( $nowId ) === true && preg_match( '/^\d{4}-\d{2}-\d{2}-\d{6}-manual$/', (string) $nowId ) === 1 && is_file( $nowDir. '/'. $nowId. '.php' ) === true );
check( '...behind the same stub a daily archive has, and no temporary file beside it', str_starts_with( (string) file_get_contents( $nowDir. '/'. $nowId. '.php' ), \Nino\Admin\Recovery::STUB_PREFIX ) && glob( $nowDir. '/*.tmp' ) === [] );
check( '...and leaves today\'s daily archive byte for byte as it was', (string) file_get_contents( $dailyFile ) === $dailyBytes );
check( 'dates() lists it before today\'s date, and an archive of its own is not a snapshot', \Nino\Modules\Backups\Admin::dates( $appData ) === [ $nowId, $today ] );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( 'apiList carries the archives with how they came to be and whether backups are on', array_column( $body['archives'] ?? [], 'id' ) === [ $nowId, $today ] && array_column( $body['archives'] ?? [], 'kind' ) === [ 'manual', 'daily' ] && ( $body['enabled'] ?? null ) === true );

$idPattern = \Nino\Modules\Backups\Admin::ID_PATTERN;
check( 'ID_PATTERN takes a date and time, and still turns away a time cut short and a path',
	preg_match( $idPattern, '2026-10-02-170512' ) === 1 && preg_match( $idPattern, '2026-10-02' ) === 1 && preg_match( $idPattern, 'pre-restore-2026-10-02-170512' ) === 1
	&& preg_match( $idPattern, '2026-10-02-1705' ) === 0 && preg_match( $idPattern, '../x' ) === 0 && preg_match( $idPattern, '2026-10-02-170512/../x' ) === 0 );

// Retention: the newest three daily archives and the newest three made by hand, as many as the
// project names. A snapshot is not touched by it
$dayName		= static fn( int $back ): string => date( 'Y-m-d', strtotime( "$today -$back days" ) );
$keptDaily	= $dayName( 1 );
$oldSnap		= 'pre-restore-'. $dayName( 20 ). '-120000';
foreach( [ $dayName( 1 ), $dayName( 2 ), $dayName( 3 ), $dayName( 4 ), $oldSnap ] as $name )
	file_put_contents( $nowDir. '/'. $name. '.php', 'x' );
for( $hour = 1; $hour <= 12; $hour++ )
	file_put_contents( $nowDir. '/'. $dayName( 1 ). '-'. sprintf( '%02d', $hour ). '0000.php', 'x' );
$dailyFiles = static fn(): array => array_map( 'basename', glob( $nowDir. '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9].php' ) ?: [] );

// Never the last usable archive: a run that fails prunes nothing
sysFreeSecond( $appData, 'manual' );
$daysBefore = $dailyFiles();
$handsBefore = $timedFiles();
$goodKey = $appData['/nino/backup/key'];
$config = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $config );
$appData['/nino/backup/key'] = 'not a key';
$failed = \Nino\Modules\Backups::now( $appData );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $goodKey ] + $config );
$appData['/nino/backup/key'] = $goodKey;
check( 'a backup that fails deletes no archive, whatever is over the limit', is_array( $failed ) === true && $dailyFiles() === $daysBefore && $timedFiles() === $handsBefore && count( $handsBefore ) > 3 );

// A feature that is switched on and whose manifest is refused owns data no archive can name: the run ends with
// the feature and the reason, writes no archive and prunes nothing. The features as the request read them are set by hand
$modulesBefore = $appData['/nino/modules'];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Probe';
$appData['./nino/features/all'] = [];
$appData['./nino/features/rejected'] = [ 'Probe' => 'cannot be included: RuntimeException: boom (line 1)' ];
$daysBefore = $dailyFiles();
$handsBefore = $timedFiles();
$refusedRun = \Nino\Modules\Backups::now( $appData );
check( 'a backup refuses to run while a feature that is switched on has a refused manifest, naming the feature and the reason',
	is_array( $refusedRun ) === true && $refusedRun[0] === 500 && str_contains( (string) $refusedRun[1], 'features/Probe' ) && str_contains( (string) $refusedRun[1], 'RuntimeException: boom' ) );
check( '...with the code of a refused feature and the directory of it as the one param', $refusedRun === [ 500, \Nino\Backup::featureRefusal( $appData ), 'backups_feature_refused', [ 'Probe' ] ] && \Nino\Backup::refusedFeature( $appData ) === 'Probe' );
check( '...and writes no archive, leaves no temporary file and removes none', $dailyFiles() === $daysBefore && $timedFiles() === $handsBefore && glob( $nowDir. '/*.tmp' ) === [] );
// ...nor does the stray directory of a kernel module's name, whose listed class is the kernel's own
$appData['/nino/modules'][] = '\\Nino\\Modules\\Elements';
$appData['./nino/features/rejected'] = [ 'Elements' => 'the directory name is taken' ];
$strayRun = \Nino\Modules\Backups::now( $appData );
check( '...a refused manifest in a directory named like a module of the kernel does not stop a backup either', is_string( $strayRun ) === true );
@unlink( $nowDir. '/'. $strayRun. '.php' );
// The restore of the panel takes a safety copy first and is refused with the backup's sentence, before anything is touched
$appData['./nino/features/rejected'] = [ 'Probe' => 'cannot be included: RuntimeException: boom (line 1)' ];
$snapshotsBefore = glob( $nowDir. '/pre-restore-*.php' ) ?: [];
$configBefore = (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) );
[ $restoreRefused, $restoreBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $today ] );
check( 'the restore of the panel is refused with the backup\'s reason while a feature that is on has a refused manifest, and touches nothing',
	$restoreRefused === 409 && str_contains( (string) ( $restoreBody['error'] ?? '' ), 'features/Probe' ) && $restoreBody['error'] === \Nino\Backup::featureRefusal( $appData )
	&& ( glob( $nowDir. '/pre-restore-*.php' ) ?: [] ) === $snapshotsBefore && (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) ) === $configBefore );
check( '...with the same code and the directory of the feature as its param', ( $restoreBody['code'] ?? '' ) === 'backups_feature_refused' && ( $restoreBody['params'] ?? [] ) === [ 'Probe' ] );
// The directory in the params is cleaned as a name of a log line is, for the backup and for the restore of the panel alike: the sentence holds it as it is
$appData['/nino/modules'][] = "\\Nino\\Modules\\Pro\nbe<b>%s";
$appData['./nino/features/rejected'] = [ "Pro\nbe<b>%s" => 'cannot be included: RuntimeException: boom (line 1)' ];
$oddRun = \Nino\Modules\Backups::now( $appData );
[ $oddStatus, $oddBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $today ] );
check( 'the directory of a refused feature is one printable ascii param for a backup by hand, and the sentence holds it as it is', is_array( $oddRun ) === true && $oddRun[2] === 'backups_feature_refused' && $oddRun[3] === [ 'Pro?be<b>%s' ]
	&& str_contains( (string) $oddRun[1], "features/Pro\nbe<b>%s" ) === true );
check( '...and for the restore of the panel', $oddStatus === 409 && ( $oddBody['params'] ?? [] ) === [ 'Pro?be<b>%s' ] && str_contains( (string) ( $oddBody['error'] ?? '' ), "features/Pro\nbe<b>%s" ) === true );

$appData['./nino/features/rejected'] = [ 'Idle' => 'a reason' ];
$idleRun = \Nino\Modules\Backups::now( $appData );
check( '...a refused manifest of a feature that is not switched on does not stop a backup', is_string( $idleRun ) === true );
@unlink( $nowDir. '/'. $idleRun. '.php' );
$appData['/nino/modules'] = $modulesBefore;
unset( $appData['./nino/features/all'], $appData['./nino/features/rejected'] );

$pruneId = \Nino\Modules\Backups::now( $appData );
$timedNow = $timedFiles();
check( 'by default the newest three archives made by hand are kept, the new one among them', count( $timedNow ) === 3 && in_array( $pruneId. '.php', $timedNow, true ) === true
	&& in_array( $dayName( 1 ). '-010000.php', $timedNow, true ) === false && in_array( $dayName( 1 ). '-120000.php', $timedNow, true ) === true );
check( '...and the newest three daily ones, by their dates', $dailyFiles() === [ $today. '.php', $dayName( 1 ). '.php', $dayName( 2 ). '.php' ] || $dailyFiles() === [ $dayName( 2 ). '.php', $dayName( 1 ). '.php', $today. '.php' ] );
check( '...the safety snapshots are left to their own sweep', is_file( $nowDir. '/'. $oldSnap. '.php' ) === true && is_file( $dailyFile ) === true );

// A clock that was ahead and was set back leaves names from the future. They never push out the
// archive that was just written - both ways of writing one - and they are the first to go
$futureDays = array_map( static fn( int $ahead ): string => date( 'Y-m-d', strtotime( "$today +$ahead days" ) ), [ 1, 2, 3, 4, 5 ] );
$futureFiles = static function() use ( $nowDir, $futureDays ): array {
	foreach( $futureDays as $day ) {
		file_put_contents( $nowDir. '/'. $day. '.php', 'x' );
		file_put_contents( $nowDir. '/'. $day. '-120000.php', 'x' );
	}
	return array_merge( array_map( static fn( string $day ): string => $nowDir. '/'. $day. '.php', $futureDays ), array_map( static fn( string $day ): string => $nowDir. '/'. $day. '-120000.php', $futureDays ) );
};
$aheadFiles = $futureFiles();
unlink( $dailyFile );
@unlink( $nowDir. '/attempt.php' );
\Nino\Modules\Backups::maybeRun( $appData );
check( 'the daily backup is there after its own sweep, whatever the names of the archives that are over the limit', is_file( $dailyFile ) === true
	&& count( array_filter( array_slice( $aheadFiles, 0, 5 ), 'is_file' ) ) === 0 && is_file( $nowDir. '/'. $dayName( 1 ). '.php' ) === true && is_file( $nowDir. '/'. $dayName( 2 ). '.php' ) === true );
$dailyInode = fileinode( $dailyFile );
ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
clearstatcache();
check( '...and the next actions of the day make no backup of their own', fileinode( $dailyFile ) === $dailyInode && is_file( $nowDir. '/attempt.php' ) === false );
$aheadFiles = $futureFiles();
sysFreeSecond( $appData, 'manual' );
$aheadId = \Nino\Modules\Backups::now( $appData );
check( 'Back up now leaves the archive it made, whatever the names of the others', is_string( $aheadId ) === true && is_file( $nowDir. '/'. $aheadId. '.php' ) === true && count( $timedFiles() ) === 3
	&& count( array_filter( array_slice( $aheadFiles, 5 ), 'is_file' ) ) === 0 );
foreach( $aheadFiles as $left )
	@unlink( $left );
foreach( $timedFiles() as $name )
	if( $name !== $aheadId. '.php' && $name !== $pruneId. '.php' )
		unlink( $nowDir. '/'. $name );

// Nothing is deleted by a run that fails: not by its sweep, not by what it does when it ends
foreach( [ $dayName( 3 ), $dayName( 4 ), $dayName( 5 ) ] as $day )
	file_put_contents( $nowDir. '/'. $day. '.php', 'x' );
unlink( $dailyFile );
@unlink( $nowDir. '/attempt.php' );
$daysBefore = $dailyFiles();
$handsBefore = $timedFiles();
$appData['/nino/backup/key'] = 'not a key';
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $config );
\Nino\Modules\Backups::maybeRun( $appData );
$failWarned = ninoWarnings();
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $goodKey ] + $config );
$appData['/nino/backup/key'] = $goodKey;
check( 'a daily backup that fails deletes no archive, whatever is over the limit', count( array_filter( $failWarned, static fn( string $warning ): bool => str_contains( $warning, 'Backup failed' ) ) ) === 1 && $dailyFiles() === $daysBefore && $timedFiles() === $handsBefore && is_file( $dailyFile ) === false );
@unlink( $nowDir. '/attempt.php' );
\Nino\Modules\Backups::maybeRun( $appData );
unlink( $nowDir. '/'. $dayName( 5 ). '.php' );

// Both numbers are the project's: whole numbers from 1 to 30, the default for anything else
$appData['/nino/admin/backups-manual'] = 1;
$appData['/nino/admin/backups-daily'] = 1;
sysFreeSecond( $appData, 'manual' );
\Nino\Modules\Backups::now( $appData );
check( 'a project that names one archive of each kind keeps one of each', count( $timedFiles() ) === 1 && $dailyFiles() === [ $today. '.php' ] );
$keepNumber = static function( mixed $value ) use ( &$appData, $nowDir, $dayName, $timedFiles, $dailyFiles ): array {
	$appData['/nino/admin/backups-manual'] = $value;
	$appData['/nino/admin/backups-daily'] = $value;
	foreach( $timedFiles() as $name )
		unlink( $nowDir. '/'. $name );
	foreach( $dailyFiles() as $name )
		unlink( $nowDir. '/'. $name );
	for( $hour = 1; $hour <= 33; $hour++ )
		file_put_contents( $nowDir. '/'. $dayName( 1 ). '-'. sprintf( '%02d', $hour ). '0000.php', 'x' );
	for( $back = 1; $back <= 33; $back++ )
		file_put_contents( $nowDir. '/'. $dayName( $back ). '.php', 'x' );
	\Nino\Modules\Backups::now( $appData );
	return [ count( $timedFiles() ), count( $dailyFiles() ) ];
};
check( 'a number that is none, or less than one, is three of each', array_reduce( [ 0, -2, '0', 'many', null, true, [], 0.4 ], static fn( bool $ok, mixed $odd ): bool => $ok && $keepNumber( $odd ) === [ 3, 3 ], true ) === true );
check( '...a number over 30 is 30, and a text that is a number is that number', $keepNumber( 31 ) === [ 30, 30 ] && $keepNumber( 9999 ) === [ 30, 30 ] && $keepNumber( '5' ) === [ 5, 5 ] && $keepNumber( 2.5 ) === [ 2, 2 ] );
// The checks below count archives: they keep all of them
$appData['/nino/admin/backups-manual'] = 30;
$appData['/nino/admin/backups-daily'] = 30;
file_put_contents( $nowDir. '/'. $keptDaily. '.php', 'x' );
check( 'the defaults of the project are three and three', \Nino\AppData::DEFAULTS['/nino/admin/backups-daily'] === 3 && \Nino\AppData::DEFAULTS['/nino/admin/backups-manual'] === 3 );

// The panel's door
$nowCall = static function( array &$appData ): array {
	sysFreeSecond( $appData, 'manual' );
	return ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
};
$countBefore = count( $timedFiles() );
[ $status, $body ] = $nowCall( $appData );
check( 'apiNow answers the id of the archive it wrote', $status === 200 && is_string( $body['id'] ?? null ) === true && is_file( $nowDir. '/'. $body['id']. '.php' ) === true );
check( '...and the activity log names the action without calling it twice', \Nino\Modules\Backups\Admin::log( 'backups/now', [] ) === 'Create Backup' && \Nino\Modules\Backups\Admin::log( 'backups/list', [] ) === '' );

$appData['/nino/admin/backups'] = false;
[ $status, $offBody ] = $nowCall( $appData );
$offFiles = count( $timedFiles() );
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( 'apiNow is 409 while backups are switched off, and writes nothing', $status === 409 && $offFiles === count( $timedFiles() ) && ( $listBody['enabled'] ?? null ) === false );
check( '...with the sentence it had and the code of backups that are off', $offBody === [ 'error' => 'backups are switched off', 'code' => 'backups_off' ] && \Nino\Modules\Backups::now( $appData ) === [ 409, 'backups are switched off', 'backups_off' ] );
unset( $appData['/nino/admin/backups'] );

// An archive that cannot be written: an encryption key that is none
$goodKey = $appData['/nino/backup/key'];
$config = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $config );
$timedBefore = $timedFiles();
$tempBefore = count( $ownTemp( [ 'backup' ] ) );
[ $status, $body ] = $nowCall( $appData );
check( 'a failing run is a 500 with its reason, writes no archive and leaves no temporary file', $status === 500 && is_string( $body['error'] ?? null ) === true && $timedFiles() === $timedBefore
	&& count( $ownTemp( [ 'backup' ] ) ) === $tempBefore && glob( $nowDir. '/*.tmp' ) === [] );
check( '...and the answer is the one of a key in config.php that is none: the sentence it had, the code of that, no params', $status === 500 && $body === [ 'error' => 'backup encryption key is invalid', 'code' => 'backups_key_config' ] );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $goodKey ] + $config );
$appData['/nino/backup/key'] = $goodKey;
[ $status ] = $nowCall( $appData );
check( '...and the next one, with the key back, is fine', $status === 200 );

/*	The daily backup makes one attempt a day. An archive the request cannot
	hold ends that request with a fatal error no catch sees, and every later
	request found today's archive missing and died the same way - the
	workbench was out of reach until somebody edited config.php. The attempt
	is on disk before it starts now. Today's archive is put aside for these
	checks and comes back after them	*/
rename( $dailyFile, $dailyFile. '.kept' );
$attemptFile	= $nowDir. '/attempt.php';
$attemptNote	= static function( string $date, string $reason ): void {
	global $attemptFile;
	file_put_contents( $attemptFile, \Nino\Admin\Recovery::STUB_PREFIX. base64_encode( (string) json_encode( [ 'date' => $date, 'reason' => $reason ] ) ). \Nino\Admin\Recovery::STUB_SUFFIX );
};
$yesterday		= date( 'Y-m-d', strtotime( "$today -1 day" ) );
@unlink( $attemptFile );
ninoWarnings();

// A run that fails leaves its note, with the reason it logged
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $config );
$appData['/nino/backup/key'] = 'not a key';
\Nino\Modules\Backups::maybeRun( $appData );
$failWarnings = ninoWarnings();
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $goodKey ] + $config );
$appData['/nino/backup/key'] = $goodKey;
check( 'a failing automatic run is logged and leaves a note of the attempt, but no archive', count( $failWarnings ) === 1 && str_contains( (string) $failWarnings[0], 'Backup failed' ) === true
	&& is_file( $attemptFile ) === true && is_file( $dailyFile ) === false );
check( '...the note says why, for the panel', ( \Nino\Modules\Backups::missed( $appData ) ?? [] ) === [ 'reason' => 'backup encryption key is invalid', 'code' => 'key' ] );
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( '...and apiList carries it', ( $listBody['missed'] ?? null ) === [ 'reason' => 'backup encryption key is invalid', 'code' => 'key' ] );

// The key is back, the next request is the same day: no second attempt
\Nino\Modules\Backups::maybeRun( $appData );
check( 'the next request of the day does not try again, though nothing is in its way any more', is_file( $dailyFile ) === false && ninoWarnings() === [] );

// A request that died in the attempt wrote the note before it began, without a reason
$attemptNote( $today, '' );
\Nino\Modules\Backups::maybeRun( $appData );
check( '...nor after a note that carries no reason, which is what a request that ended inside the attempt leaves', is_file( $dailyFile ) === false
	&& ( \Nino\Modules\Backups::missed( $appData ) ?? [] ) === [ 'reason' => '' ] );

// The next day it tries again
$attemptNote( $yesterday, 'backup encryption key is invalid' );
check( 'the note of an earlier day says nothing is missed today', \Nino\Modules\Backups::missed( $appData ) === null );
\Nino\Modules\Backups::maybeRun( $appData );
check( 'the next day the attempt is made, and with it done the note is gone', is_file( $dailyFile ) === true && is_file( $attemptFile ) === false && \Nino\Modules\Backups::missed( $appData ) === null );

// A run by hand always tries, and a success makes the state healthy again
unlink( $dailyFile );
$attemptNote( $today, 'backup encryption key is invalid' );
sysFreeSecond( $appData, 'manual' );
$handId = \Nino\Modules\Backups::now( $appData );
check( 'Backup now works while the day is marked, and clears the mark', is_string( $handId ) === true && is_file( $nowDir. '/'. $handId. '.php' ) === true && is_file( $attemptFile ) === false
	&& \Nino\Modules\Backups::missed( $appData ) === null );
\Nino\Modules\Backups::maybeRun( $appData );
check( '...after which the automatic one is tried again', is_file( $dailyFile ) === true );

// The note is no archive: not offered, not swept, not readable as php output
$attemptNote( $today, 'x' );
unlink( $dailyFile );
$listed = \Nino\Modules\Backups\Admin::dates( $appData );
( new ReflectionMethod( '\Nino\Modules\Backups', '_prune' ) )->invoke( null, $nowDir, 3, 3, '2000-01-01.php' );
$noteStub = (string) file_get_contents( $attemptFile );
check( 'the note of the attempt is not listed as an archive', in_array( 'attempt', $listed, true ) === false && \Nino\Modules\Backups::lastDate( $appData ) !== 'attempt'
	&& preg_match( \Nino\Modules\Backups\Admin::ID_PATTERN, 'attempt' ) === 0 );
check( '...is left alone by the sweep of the archives', is_file( $attemptFile ) === true && $noteStub !== '' );
check( '...and is behind the stub that ends a request for it', str_starts_with( $noteStub, \Nino\Admin\Recovery::STUB_PREFIX ) === true && str_ends_with( $noteStub, \Nino\Admin\Recovery::STUB_SUFFIX ) === true );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => 'attempt' ] );
check( '...nor can it be asked for as a restore', $status === 400 );
unlink( $attemptFile );

// What a run holds of memory does not follow the size of what it carries: the sources are packed in pieces and the archive is
// sealed in chunks while it is written. What can stop a run for its size is the disk, which the tar needs room on before anything
// is packed, and which is asked of the system - or of \Nino\Backup::$diskFree, which the test of the check sets as an int
$imageDir = $sandbox. '/public/images';
$formsDir = $sandbox. '/private/data';
@mkdir( $imageDir, 0777, true );
@mkdir( $formsDir, 0777, true );
$mb = 1048576;
$withDisk = static function( mixed $free ) use ( &$appData ): array|string {
	\Nino\Backup::$diskFree = is_int( $free ) === true ? $free : null;
	sysFreeSecond( $appData, 'manual' );
	$result = \Nino\Modules\Backups::now( $appData );
	\Nino\Backup::$diskFree = null;
	return $result;
};
$tempLeft = static fn(): int => count( $ownTemp( [ 'backup' ] ) );
$dropNew = static function( array $before ) use ( $timedFiles, $nowDir ): void {
	foreach( array_diff( $timedFiles(), $before ) as $name )
		unlink( $nowDir. '/'. $name );
};

// Pictures and other data that does not compress: the disk is what is asked, with the sizes and no path, before anything is made
$noise = [ $imageDir. '/noise-a.jpg', $imageDir. '/noise-b.jpg' ];
foreach( $noise as $file )
	file_put_contents( $file, random_bytes( 6 * $mb ) );
sysFreeSecond( $appData, 'manual' );
$timedBefore = $timedFiles();
$tempBefore = $tempLeft();
$refused = $withDisk( 8 * $mb );
check( 'a disk with less room than the run needs is refused at once, as the 507 now() answers, with the sizes, the code the panel words them by and the numbers it puts in the sentence', is_array( $refused ) === true && $refused[0] === 507
	&& preg_match( '/needs about \d+ MB of free space for its temporary files and \d+ MB are free/', (string) $refused[1] ) === 1 && ( $refused[2] ?? '' ) === 'backups_disk' && count( $refused[3] ?? [] ) === 2 && $refused[3][1] === 8 );
\Nino\Backup::$diskFree = 8 * $mb;
[ $diskStatus, $diskBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
\Nino\Backup::$diskFree = null;
check( '...and the panel is answered with that code and the two numbers its sentence has', $diskStatus === 507 && ( $diskBody['code'] ?? '' ) === 'backups_disk' && count( $diskBody['params'] ?? [] ) === 2 && $diskBody['params'][1] === 8 );
check( '...naming no path, writing no archive and leaving no temporary file or record of a run', str_contains( (string) $refused[1], $sandbox ) === false && str_contains( (string) $refused[1], sys_get_temp_dir() ) === false
	&& $timedFiles() === $timedBefore && $tempLeft() === $tempBefore && glob( $nowDir. '/*.tmp' ) === [] && is_file( $nowDir. '/run.php' ) === false );
check( '...and the same sources are archived where the disk has the room', is_string( $withDisk( 1 << 40 ) ) === true );
$dropNew( $timedBefore );
$planned = ( new ReflectionMethod( '\Nino\Modules\Backups', '_plan' ) )->invokeArgs( null, [ &$appData ] );
$least = \Nino\Backup::spaceNeed( $planned['bytes'], $planned['files'], true );
check( 'the room that is asked for is what the packing needs at the most - twice the bytes of the files, and with the archive on the same disk 7/3 of them - and a header of 512 bytes for each: one byte less is refused, that much is enough', is_array( $withDisk( $least - 1 ) ) === true && is_string( $withDisk( $least ) ) === true
	&& $least >= 2 * $planned['bytes'] + 512 * $planned['files'] && \Nino\Backup::spaceNeed( 10 * 1048576, 3, false ) >= 20 * 1048576 + 3 * 512 && \Nino\Backup::spaceNeed( 1048576, 1, false ) < \Nino\Backup::spaceNeed( 1048576, 1, true ) );
$dropNew( $timedBefore );
check( 'a system that says nothing of its disk is left to the writes: the archive is made', is_string( $withDisk( 'unknown' ) ) === true );
$dropNew( $timedBefore );

// A file larger than any piece is packed in pieces and read whole by nobody, and what does not compress is no more
foreach( $noise as $file )
	unlink( $file );
$huge = $formsDir. '/forms.huge.php';
$handle = fopen( $huge, 'wb' );
for( $i = 0; $i < 48; $i++ )
	fwrite( $handle, str_repeat( 'a submission, much alike the next one. ', (int) ( $mb / 39 ) ) );
fclose( $handle );
memory_reset_peak_usage();
$hugeBase = memory_get_usage();
$packed = \Nino\Modules\Backups::now( $appData );
$hugePeak = memory_get_peak_usage() - $hugeBase;
check( 'a file of 48 MB is archived with a peak of a few chunks: no file is read whole', is_string( $packed ) === true && $hugePeak < 16 * $mb );
$dropNew( $timedBefore );
unlink( $huge );
foreach( $noise as $file )
	file_put_contents( $file, random_bytes( 6 * $mb ) );
$noisy = $formsDir. '/forms.noise.php';
file_put_contents( $noisy, random_bytes( 24 * $mb ) );
memory_reset_peak_usage();
$noisyBase = memory_get_usage();
$packed = \Nino\Modules\Backups::now( $appData );
$noisyPeak = memory_get_peak_usage() - $noisyBase;
check( '36 MB that do not compress are archived with a peak of a few chunks as well: the archive is no more in memory than the sources are', is_string( $packed ) === true && $noisyPeak < 16 * $mb );
$dropNew( $timedBefore );
unlink( $noisy );

// An archive larger than one piece of the reader opens whole
$bigId = \Nino\Modules\Backups::now( $appData );
$noiseBytes = (string) file_get_contents( $noise[0] );
file_put_contents( $noise[0], 'replaced' );
$snapshotsHad = glob( $nowDir. '/pre-restore-*.php' ) ?: [];
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $bigId ] );
check( 'an archive of several pieces of the reader restores byte for byte', is_string( $bigId ) === true && filesize( $nowDir. '/'. $bigId. '.php' ) > 3 * 786432 && $status === 200 && (string) file_get_contents( $noise[0] ) === $noiseBytes );
foreach( array_diff( glob( $nowDir. '/pre-restore-*.php' ) ?: [], $snapshotsHad ) as $file )
	unlink( $file );
unlink( $nowDir. '/'. $bigId. '.php' );
array_map( 'unlink', $noise );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
// The request of the restore was one of the workbench: it made today's archive
@unlink( $dailyFile );
$dropNew( $timedBefore );

// The parked archive of a restore is the plain archive, config.php among it: only its owner reads it
if( DIRECTORY_SEPARATOR === '/' ) {
	$parkedId = \Nino\Modules\Backups::now( $appData );
	$parkedMode = null;
	$probe = new class( $parkedMode, $ownTemp ) implements ArrayAccess {
		public bool $armed = false;
		public function __construct( public ?int &$mode, private Closure $ownTemp ) {}
		public function offsetExists( mixed $key ): bool { return true; }
		public function offsetSet( mixed $key, mixed $value ): void {}
		public function offsetUnset( mixed $key ): void {}
		public function offsetGet( mixed $key ): mixed {
			$parked = ( $this->ownTemp )( [ 'restore' ], '*.tar.gz' );
			if( $this->armed === true && $parked !== [] ) {
				usort( $parked, static fn( string $a, string $b ): int => filemtime( $b ) <=> filemtime( $a ) );
				$this->mode = fileperms( $parked[0] ) & 0777;
				throw new \RuntimeException( 'probe' );
			}
			return $key === 'data' ? [] : ( $key === 'active' ? false : '' );
		}
	};
	$appData['./nino/features/all'] = [ 'probe' => $probe ];
	$probe->armed = true;
	[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $parkedId ] );
	unset( $appData['./nino/features/all'] );
	check( 'the archive a restore parks in the temp directory across the safety snapshot is readable by its owner alone', $status === 500 && $parkedMode === 0600 );
	unlink( $nowDir. '/'. $parkedId. '.php' );
	@unlink( $dailyFile );
}

// The note: what it reports, the day it names, what it is read as
$reason = new ReflectionMethod( '\Nino\Modules\Backups', '_reason' );
check( 'the reason in the note is the message of an exception of the class itself, and nothing of any other - a path never reaches it',
	$reason->invoke( null, new \RuntimeException( 'backup encryption key is invalid' ) ) === 'backup encryption key is invalid'
	&& $reason->invoke( null, new \UnexpectedValueException( 'internal corruption of phar "'. sys_get_temp_dir(). '/ninobackup1.tar"' ) ) === ''
	&& $reason->invoke( null, new \PharException( $sandbox ) ) === '' && $reason->invoke( null, new \LogicException( 'x' ) ) === '' );
// A run that fails notes the day it began - the pre-note and the note of its failure alike
$appData['./nino/backups/today'] = '2000-01-01';
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $config );
$appData['/nino/backup/key'] = 'not a key';
\Nino\Modules\Backups::maybeRun( $appData );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $goodKey ] + $config );
$appData['/nino/backup/key'] = $goodKey;
$appData['./nino/backups/today'] = $today;
ninoWarnings();
$began = ( new ReflectionMethod( '\Nino\Modules\Backups', '_readAttempt' ) )->invoke( null, $nowDir );
check( 'the note of a failed run carries the day the run began', $began === [ 'date' => '2000-01-01', 'reason' => 'backup encryption key is invalid', 'code' => 'key' ] );
unlink( $attemptFile );

// A feature that is on and whose manifest is refused ends the daily run as well: the note names it by its code and its directory (as a sentence cleans a name),
// and the reason stays the English sentence that the report of the catalogue reads
$modulesDaily = $appData['/nino/modules'];
$appData['/nino/modules'][] = "\\Nino\\Modules\\Probe\n<b>%s";
$appData['./nino/features/all'] = [];
$appData['./nino/features/rejected'] = [ "Probe\n<b>%s" => 'cannot be included: RuntimeException: boom (line 1)' ];
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
$refusedWarnings = ninoWarnings();
$refusedNote = \Nino\Modules\Backups::missed( $appData );
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( 'a daily run that a refused manifest ends is logged and leaves a note with the code of the feature and its directory, and the English sentence as its reason', count( $refusedWarnings ) === 1
	&& $refusedNote === [ 'reason' => \Nino\Backup::featureRefusal( $appData ), 'code' => 'feature', 'file' => 'Probe?<b>%s' ] && is_file( $dailyFile ) === false );
check( '...and apiList carries it', $refusedNote !== null && ( $listBody['missed'] ?? null ) === $refusedNote );
unlink( $attemptFile );
$appData['/nino/modules'] = $modulesDaily;
unset( $appData['./nino/features/all'], $appData['./nino/features/rejected'] );
( new ReflectionMethod( '\Nino\Modules\Backups', '_noteAttempt' ) )->invoke( null, $nowDir, $yesterday, 'late' );
$late = (string) file_get_contents( $attemptFile );
check( 'the note carries the day the attempt began, not the day it is written on', ( \Nino\Modules\Backups::missed( $appData ) ) === null
	&& str_contains( base64_decode( substr( $late, strlen( \Nino\Admin\Recovery::STUB_PREFIX ), -strlen( \Nino\Admin\Recovery::STUB_SUFFIX ) ), true ) ?: '', $yesterday ) === true );
$forged = str_repeat( 'X', strlen( \Nino\Admin\Recovery::STUB_PREFIX ) ). base64_encode( (string) json_encode( [ 'date' => $today, 'reason' => 'forged' ] ) ). \Nino\Admin\Recovery::STUB_SUFFIX;
file_put_contents( $attemptFile, $forged );
check( 'a file that is no stub is no note', \Nino\Modules\Backups::missed( $appData ) === null );
$attemptNote( $today, 'x' );
$appData['/nino/admin/backups'] = false;
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
unset( $appData['/nino/admin/backups'] );
check( 'apiList says nothing is missed while backups are switched off', array_key_exists( 'missed', $listBody ?? [] ) === true && $listBody['missed'] === null );
unlink( $attemptFile );

// The same, for real: a child whose memory limit the run does not fit in ends in
// the fatal error. The request after it comes back, and today's archive is not made
$dies = fopen( $imageDir. '/dies.bin', 'wb' );
for( $i = 0; $i < 40; $i++ )
	fwrite( $dies, random_bytes( 1048576 ) );
fclose( $dies );
@mkdir( $sandbox. '/tmp', 0777, true );
$childCommand = 'NINO_SMOKE_TODAY='. escapeshellarg( $today ). ' '. escapeshellarg( PHP_BINARY ). ' -d sys_temp_dir='. escapeshellarg( $sandbox. '/tmp' ). ' '. escapeshellarg( __FILE__ ). ' daily-backup '. escapeshellarg( $sandbox ). ' 2>&1';
$first = (string) shell_exec( $childCommand );
check( 'a request that runs out of memory in the daily backup ends, and leaves its note', str_contains( $first, 'survived' ) === false && is_file( $attemptFile ) === true
	&& is_file( $dailyFile ) === false && ( \Nino\Modules\Backups::missed( $appData ) ?? [] ) === [ 'reason' => '' ] );
$ended = \Nino\Modules\Backups::stopped( $appData );
preg_match( '/^limit=(\d+)$/m', $first, $given );
check( '...and the record of the run says that it was the daily one, what ended it and how much it had to pack', ( $ended['kind'] ?? null ) === 'daily' && ( $ended['cause'] ?? null ) === 'memory' && ( $ended['limit'] ?? null ) === (int) ( $given[1] ?? -1 )
	&& ( $ended['bytes'] ?? 0 ) >= 40 * 1048576 && ( $ended['files'] ?? 0 ) >= 2 && ( $ended['started'] ?? 0 ) >= time() - 600 );
check( '...and the temporary files of the run are gone from where it made them, and the file of the archive it was writing', glob( $sandbox. '/tmp/ninobackup*' ) === [] && glob( $nowDir. '/*.tmp' ) === [] );
$second = (string) shell_exec( $childCommand );
check( 'the request after it is answered - the workbench is not out of reach - and does not make the attempt again', str_contains( $second, 'survived' ) === true && is_file( $dailyFile ) === false );
unlink( $imageDir. '/dies.bin' );
// What the child left in its own temp directory goes with the sandbox, not into the system's
@unlink( $attemptFile );
@unlink( $nowDir. '/run.php' );

// The same with the time limit: the request that is ended by it says so in its record, whatever it was doing. How long a run takes is a matter of the machine, so the run
// is not left to be slow: the project has a feature whose manifest is a loop that never ends, which the run reads while it runs, and the limit of one second the request has is the
// end of it - on a machine that packs a gigabyte in a blink as on one that takes a minute for a megabyte
$burnDir = $sandbox. '/features';
@mkdir( $burnDir. '/Burn', 0777, true );
file_put_contents( $burnDir. '/Burn/feature.php', '<?php while( true ) { $spin = ( $spin ?? 0 ) + 1; }' );
file_put_contents( $burnDir. '/Burn/Burn.php', '<?php namespace Nino\\Modules { class Burn {} }' );
@unlink( $attemptFile );
$timeCommand = 'NINO_SMOKE_TODAY='. escapeshellarg( $today ). ' '. escapeshellarg( PHP_BINARY ). ' -d max_execution_time=1 -d sys_temp_dir='. escapeshellarg( $sandbox. '/tmp' ). ' '. escapeshellarg( __FILE__ ). ' daily-backup-burn '. escapeshellarg( $sandbox ). ' '. escapeshellarg( $burnDir ). ' 2>&1';
$timed = (string) shell_exec( $timeCommand );
$ended = \Nino\Modules\Backups::stopped( $appData );
check( 'a request ended by the time limit in the backup leaves a record that names the limit', str_contains( $timed, 'survived' ) === false && ( $ended['cause'] ?? null ) === 'time' && ( $ended['limit'] ?? null ) === 1 && ( $ended['kind'] ?? null ) === 'daily' );
check( '...and its temporary files are gone too', glob( $sandbox. '/tmp/ninobackup*' ) === [] && is_file( $dailyFile ) === false );
@unlink( $attemptFile );
@unlink( $nowDir. '/run.php' );
rename( $dailyFile. '.kept', $dailyFile );

/*	What a run that php ended leaves in the system's temp directory, which is the
	server's and shared with every other site on it: the next run removes what is
	this project's and nothing else, and not what a run that is going on holds.
	A run holds the lock of its file for as long as it lives, and the system
	takes it away with the process however that ends	*/
$tempDir = sys_get_temp_dir();
[ $leaseFile, $leaseHandle ] = \Nino\Backup::tempFile( $appData, 'backup' );
preg_match( '/^ninobackup-([0-9a-f]{8})-[A-Za-z0-9]+$/', basename( $leaseFile ), $markMatch );
$mark = $markMatch[1] ?? '';
check( 'a run\'s temporary file carries the mark of its project and its kind, and is locked while the run lives', $mark !== '' && is_file( $leaseFile ) === true
	&& flock( $probe = fopen( $leaseFile, 'r+b' ), LOCK_EX | LOCK_NB ) === false );
fclose( $probe );
$foreignMark = $mark === 'ffffffff' ? '00000000' : 'ffffffff';

$leftovers = [];
$leave = static function( string $name, string $kind = 'file', int $age = 0 ) use ( $tempDir, &$leftovers ): string {
	$path = $tempDir. '/'. $name;
	if( $kind === 'dir' ) {
		mkdir( $path, 0700 );
		file_put_contents( $path. '/staged.php', 'x' );
	}
	else
		file_put_contents( $path, 'x' );
	if( $age > 0 )
		touch( $path, time() - $age );
	$leftovers[] = $path;
	return $path;
};
$dead = [
	$leave( 'ninobackup-'. $mark. '-Dead01' ), $leave( 'ninobackup-'. $mark. '-Dead01.tar' ), $leave( 'ninobackup-'. $mark. '-Dead01.tar.gz' ),
	$leave( 'ninosnapshot-'. $mark. '-Dead02' ), $leave( 'ninosnapshot-'. $mark. '-Dead02.tar' ),
	$leave( 'ninorestore-'. $mark. '-Dead03' ), $leave( 'ninorestore-'. $mark. '-Dead03.tar.gz' ), $leave( 'ninorestore-'. $mark. '-Dead03.staging', 'dir' ),
	$leave( 'ninobackup-'. $mark. '-Dead04.tar', 'file', 2 * 86400 ),
	// the end of a name as a php that names the file itself makes it: longer than the six characters of the system's
	$leave( 'ninobackup-'. $mark. '-Dead08uudmh6vqp8ip9eWErKw' ), $leave( 'ninobackup-'. $mark. '-Dead08uudmh6vqp8ip9eWErKw.tar' ),
];
$kept = [
	$leave( 'ninobackup-'. $foreignMark. '-Other1' ), $leave( 'ninobackup-'. $foreignMark. '-Other1.tar' ),
	$leave( 'ninobackupLegacy' ), $leave( 'ninobackupLegacy.tar' ), $leave( 'ninorestore-'. $foreignMark. '-Other2.staging', 'dir' ),
	$leave( 'something-'. $mark. '-Else01.tar' ), $leave( 'ninobackup-'. $mark. '-Young01.tar' ),
];
$linkTarget = $leave( 'ninotest-'. $mark. '-target.txt', 'file', 2 * 86400 );
$linkPath = $tempDir. '/ninobackup-'. $mark. '-Link01.tar';
symlink( $linkTarget, $linkPath );
$leftovers[] = $linkPath;
$kept[] = $linkPath;
$kept[] = $linkTarget;
$kept[] = $leave( 'ninobackup-'. $mark. '-Odd001.tmp', 'file', 2 * 86400 );
$ownedElsewhere = $leave( 'ninobackup-'. $mark. '-Owner1.tar', 'file', 2 * 86400 );
if( function_exists( 'posix_geteuid' ) === true && posix_geteuid() === 0 && @chown( $ownedElsewhere, 65534 ) === true )
	$kept[] = $ownedElsewhere;
else
	unlink( $ownedElsewhere );
file_put_contents( $leaseFile. '.tar', 'x' );
$leftovers[] = $leaseFile. '.tar';

\Nino\Backup::sweepTemp( $appData );
check( 'what runs of this project left behind is removed: files and directories, of all three kinds', count( array_filter( $dead, 'file_exists' ) ) === 0 );
check( '...and nothing else: the files of other projects, of the old names, of other owners, links, other endings and of no run at all stay, as does a leftover whose file is gone and that is not a day old', count( array_filter( $kept, 'file_exists' ) ) === count( $kept ) );
check( '...and nothing of a run that is going on, whose temporary file is locked', is_file( $leaseFile ) === true && is_file( $leaseFile. '.tar' ) === true );
fclose( $leaseHandle );
\Nino\Backup::sweepTemp( $appData );
check( '...which is removed as soon as that run is over', file_exists( $leaseFile ) === false && file_exists( $leaseFile. '.tar' ) === false );

// A run that is killed leaves its file locked to nobody: the system lets go of the lock
$childCode = '$appData = [ "./nino/uid" => '. var_export( $sandbox, true ). ' ]; require '. var_export( __DIR__. '/../_nino/Nino.php', true ). '; \Nino\AppData::prepare( $appData ); '
	. '$appData["./nino/filesystem/contentpath"] = '. var_export( $sandbox. '/private', true ). '; '
	. '[ $path, $handle ] = \Nino\Backup::tempFile( $appData, "backup" ); file_put_contents( $path. ".tar", "x" ); echo $path, "\n"; sleep( 60 );';
$pipes = [];
$child = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. sys_get_temp_dir(), '-r', $childCode ], [ 1 => [ 'pipe', 'w' ] ], $pipes );
$childPath = trim( (string) fgets( $pipes[1] ) );
\Nino\Backup::sweepTemp( $appData );
$aliveKept = is_file( $childPath ) === true && is_file( $childPath. '.tar' ) === true;
proc_terminate( $child, 9 );
proc_close( $child );
\Nino\Backup::sweepTemp( $appData );
check( 'the files of a second run that is going on stay, and those of one that was killed are removed by the next', $childPath !== '' && $aliveKept === true && file_exists( $childPath ) === false && file_exists( $childPath. '.tar' ) === false );

// The next backup does the sweeping
$leftBehind = [ $leave( 'ninobackup-'. $mark. '-Dead05.tar' ), $leave( 'ninobackup-'. $mark. '-Dead05' ), $leave( 'ninorestore-'. $mark. '-Dead06' ), $leave( 'ninorestore-'. $mark. '-Dead06.staging', 'dir' ), $leave( 'ninosnapshot-'. $mark. '-Dead07' ) ];
$timedBefore = $timedFiles();
$sweepId = \Nino\Modules\Backups::now( $appData );
check( 'a backup removes what an earlier one left in the temp directory', is_string( $sweepId ) === true && count( array_filter( $leftBehind, 'file_exists' ) ) === 0 );
$dropNew( $timedBefore );
foreach( array_filter( $leftovers, 'file_exists' ) as $left )
	\Nino\Filesystem::removeDir( $left );

/*	The archive is one pass over the files and is the archive the entry by entry
	writer made: the same names in the same order - umlauts and spaces in them,
	an empty file, a hidden file, a deep path, a name too long for one field of a
	tar header - with the same bytes, and nino.php last. What a restore reads of
	it is what it read of the other	*/
$packDir = $sandbox. '/pack-source';
mkdir( $packDir, 0777, true );
$packEntries = [
	'config.php' => '<?php return [ 1 ];', 'text/de_DE.php' => '<?php return [];', 'text/Übergrößen mit Leerzeichen.php' => 'ä ö ü ß',
	'elements/leer.php' => '', 'data/.versteckt' => 'x', 'images/elements/'. str_repeat( 'tief/', 14 ). 'bild.webp' => random_bytes( 70000 ),
	'images/ünï cödé/ö ö.jpg' => random_bytes( 1500 ), 'templates/'. str_repeat( 'a', 90 ). '/'. str_repeat( 'b', 90 ). '.tpl' => '<p>x</p>', 'assets/theme.css' => 'a{}',
];
$packManifest = [];
foreach( array_keys( $packEntries ) as $index => $name ) {
	$packManifest[$packDir. '/'. $index. '.dat'] = $name;
	file_put_contents( $packDir. '/'. $index. '.dat', $packEntries[$name] );
}
$tarEntries = static function( string $tarGz ): array {
	$entries = [];
	$handle = gzopen( $tarGz, 'rb' );
	while( ( $block = gzread( $handle, 512 ) ) !== false && strlen( $block ) === 512 && trim( $block, "\0" ) !== '' ) {
		$size = (int) octdec( trim( substr( $block, 124, 12 ), "\0 " ) );
		$name = rtrim( substr( $block, 345, 155 ), "\0" );
		$name = ( $name === '' ? '' : $name. '/' ). rtrim( substr( $block, 0, 100 ), "\0" );
		$entries[] = [ $name, $block[156], trim( substr( $block, 100, 8 ), "\0 " ), $size > 0 ? substr( (string) gzread( $handle, (int) ceil( $size / 512 ) * 512 ), 0, $size ) : '' ];
	}
	gzclose( $handle );
	return $entries;
};
chmod( $packDir. '/2.dat', 0444 );
chmod( $packDir. '/6.dat', 0600 );
$oneTar = $packDir. '/one.tar';
\Nino\Backup::pack( $appData, $packManifest, $oneTar );
$byOne = new PharData( $packDir. '/each.tar' );
foreach( $packManifest as $absolute => $name )
	$byOne->addFromString( $name, (string) file_get_contents( $absolute ) );
$byOne->addFromString( 'nino.php', \Nino\Backup::stamp( $appData ) );
$byOne->compress( Phar::GZ );
unset( $byOne );
$packed 		= $tarEntries( $oneTar. '.gz' );
$reference 	= $tarEntries( $packDir. '/each.tar.gz' );
check( 'the archive holds the same entries in the same order with the same bytes as one made entry by entry, nino.php last', count( $packed ) === count( $packEntries ) + 1 && $packed === $reference
	&& $packed[count( $packed ) - 1][0] === 'nino.php' && array_unique( array_column( $packed, 1 ) ) === [ '0' ] && array_unique( array_column( $packed, 2 ) ) === [ sprintf( '%07o', 0666 & ~umask() ) ] );
check( '...and the plain tar is gone as soon as the compressed one exists', is_file( $oneTar ) === false && is_file( $oneTar. '.gz' ) === true );
unlink( $packDir. '/3.dat' );
$failure = null;
try {
	\Nino\Backup::pack( $appData, $packManifest, $packDir. '/two.tar' );
}
catch( \RuntimeException $e ) {
	$failure = $e->getMessage();
}
check( 'a file that cannot be read ends the packing with a sentence that names it in the archive and no path', $failure !== null && str_contains( $failure, 'elements/leer.php' ) === true && str_contains( $failure, $sandbox ) === false );
\Nino\Filesystem::removeDir( $packDir );

/*	A write that fails ends the run, whatever step it fails at: no archive, no archive deleted, no temporary file, and the
	reason. The failures are made by a stream that refuses what it is given (NinoFullStream above) and so need no root and no
	mount; php's own answers when a disk is full are what the checks read: fwrite() false, gzwrite() 0 for a piece it cannot
	pass on but the length for one it keeps, gzclose() true for a stream whose last piece did not reach the disk	*/
$wrap = static function( callable $run ): ?\RuntimeException {
	try {
		$run();
	}
	catch( \RuntimeException $e ) {
		return $e;
	}
	return null;
};
$gzipMethod		= new ReflectionMethod( '\Nino\Backup', '_gzip' );
$modesMethod	= new ReflectionMethod( '\Nino\Backup', '_modes' );
$rawMethod		= new ReflectionMethod( '\Nino\Modules\Backups', '_writeRawAtomic' );
$tarFile			= $sandbox. '/write-fail.tar';
$failTar			= new PharData( $tarFile );
$failTar->addFromString( 'text/a.php', random_bytes( 300000 ) );
$failTar->addFromString( 'nino.php', '<?php return 1;' );
unset( $failTar );
$tarBytes			= (string) file_get_contents( $tarFile );
NinoFullStream::$files = [];

$gzOk = $sandbox. '/write-ok.tar.gz';
$gzipMethod->invoke( null, $tarFile, $gzOk );
check( 'compressing a tar into a file that takes it ends with the whole of it, which reads back as the tar', gzdecode( (string) file_get_contents( $gzOk ) ) === $tarBytes );

/*	php's own full disk, which needs no disk: /dev/full takes the open and refuses every write with ENOSPC. A link to it in
	the place of the file does the same to the compressed copy, as root or not. Where the system has no /dev/full the
	two checks below are not made	*/
$fullDevice = is_writable( '/dev/full' ) === true;
if( $fullDevice === true ) {
	$smallTar = $sandbox. '/write-small.tar';
	$small = new PharData( $smallTar );
	$small->addFromString( 'a', 'x' );
	unset( $small );
	$gzFull = $sandbox. '/write-full.tar.gz';
	symlink( '/dev/full', $gzFull );
	$loud = $wrap( static fn() => $gzipMethod->invoke( null, $tarFile, $gzFull ) );
	$quiet = $wrap( static fn() => $gzipMethod->invoke( null, $smallTar, $gzFull ) );
	check( 'compressing into a file that has no room ends with the write code and no path in the message, where php refuses a piece', $loud !== null && $loud->getCode() === \Nino\Backup::WRITE_FAILED && str_contains( $loud->getMessage(), $sandbox ) === false );
	check( '...and where it takes the last piece into its buffer, closes without a word, and the file is none: only the read back to its end says so', $quiet !== null && $quiet->getCode() === \Nino\Backup::WRITE_FAILED );
	unlink( $gzFull );
	unlink( $smallTar );
}
else
	echo "  --  - /dev/full is not there: the full-disk writes of the compressed copy are not made\n";

// The headers of a tar are set in place: a write that fails there ends the run too
$modeNow = sprintf( '%07o', 0666 & ~umask() );
NinoFullStream::$files['ninofull://tar'] = str_replace( $modeNow, '0000600', $tarBytes );
NinoFullStream::$limit = PHP_INT_MAX;
$modesMethod->invoke( null, 'ninofull://tar' );
check( 'the modes of a tar are set through a stream that takes the write', substr( NinoFullStream::$files['ninofull://tar'], 100, 7 ) === $modeNow && strlen( NinoFullStream::$files['ninofull://tar'] ) === strlen( $tarBytes ) );
NinoFullStream::$files['ninofull://tar'] = str_replace( $modeNow, '0000600', $tarBytes );
NinoFullStream::$limit = 0;
$failed = $wrap( static fn() => $modesMethod->invoke( null, 'ninofull://tar' ) );
check( '...and a write of a header that fails ends it with the write code', $failed !== null && $failed->getCode() === \Nino\Backup::WRITE_FAILED );
NinoFullStream::$limit = PHP_INT_MAX;
NinoFullStream::$files['ninofull://tar'] = substr( $tarBytes, 0, -1024 );
$failed = $wrap( static fn() => $modesMethod->invoke( null, 'ninofull://tar' ) );
check( '...and so does a tar that does not end with its end', $failed !== null && $failed->getCode() === \Nino\Backup::WRITE_FAILED );
NinoFullStream::$files['ninofull://tar'] = substr( $tarBytes, 0, 20000 );
$failed = $wrap( static fn() => $modesMethod->invoke( null, 'ninofull://tar' ) );
check( '...or one whose last entry is longer than the file', $failed !== null && $failed->getCode() === \Nino\Backup::WRITE_FAILED );

// The file the archive is written to
NinoFullStream::$files = [];
NinoFullStream::$limit = 1000;
NinoFullStream::$silent = false;
$failed = $wrap( static fn() => $rawMethod->invoke( null, 'ninofull://dir/archive.php', [ str_repeat( 'a', 800 ), str_repeat( 'b', 800 ) ] ) );
check( 'an archive that cannot be written to its end is none: the write code, said as a file that could not be written', $failed !== null && $failed->getCode() === \Nino\Backup::WRITE_FAILED && str_starts_with( $failed->getMessage(), 'file could not be written' ) === true );
NinoFullStream::$silent = true;
$failed = $wrap( static fn() => $rawMethod->invoke( null, 'ninofull://dir/archive.php', str_repeat( 'a', 1600 ) ) );
check( '...also where the write says it was whole and the file is shorter', $failed !== null && $failed->getCode() === \Nino\Backup::WRITE_FAILED && str_starts_with( $failed->getMessage(), 'file could not be written' ) === true );
NinoFullStream::$limit = PHP_INT_MAX;
NinoFullStream::$files = [];

// ...and the run as a whole: the archive cannot be put in its place. Nothing is deleted, nothing is left, and the panel is told
$writeDays = [ $dayName( 1 ), $dayName( 2 ), $dayName( 3 ) ];
foreach( $writeDays as $day )
	file_put_contents( $nowDir. '/'. $day. '.php', 'x' );
foreach( $timedFiles() as $name )
	unlink( $nowDir. '/'. $name );
for( $hour = 1; $hour <= 4; $hour++ )
	file_put_contents( $nowDir. '/'. $dayName( 1 ). '-'. sprintf( '%02d', $hour ). '0000.php', 'x' );
unlink( $dailyFile );
@unlink( $nowDir. '/attempt.php' );
$appData['/nino/admin/backups-daily'] = 1;
$appData['/nino/admin/backups-manual'] = 1;
$blocked = $nowDir. '/'. $today. '.php';
mkdir( $blocked );
file_put_contents( $blocked. '/in-the-way', 'x' );
$daysBefore = $dailyFiles();
$handsBefore = $timedFiles();
$tempBefore = count( $ownTemp( [ 'backup' ] ) );
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
$writeWarned = ninoWarnings();
check( 'an archive that cannot be put in its place leaves every archive that exists, and no temporary file', $dailyFiles() === $daysBefore && $timedFiles() === $handsBefore && is_file( $blocked ) === false
	&& count( $ownTemp( [ 'backup' ] ) ) === $tempBefore && glob( $nowDir. '/*.tmp' ) === [] && count( $writeWarned ) > 0 );
check( '...and the panel is told it was a write that failed: the record of the run says the disk ended it, and the run is not said to have ended without a word', ( ( \Nino\Modules\Backups::missed( $appData ) ?? [] )['code'] ?? null ) === 'write' && ( \Nino\Modules\Backups::stopped( $appData )['cause'] ?? null ) === 'disk' );
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( '...in apiList too', ( $listBody['missed']['code'] ?? null ) === 'write' && is_string( $listBody['missed']['reason'] ?? null ) === true );
unlink( $blocked. '/in-the-way' );
rmdir( $blocked );
@unlink( $nowDir. '/attempt.php' );
file_put_contents( $dailyFile, 'x' );
$daysBefore = $dailyFiles();
$handBlocked = [];
for( $second = 0; $second <= 5; $second++ ) {
	$handBlocked[] = $nowDir. '/'. date( 'Y-m-d-His', time() + $second ). '-manual.php';
	mkdir( end( $handBlocked ) );
	file_put_contents( end( $handBlocked ). '/in-the-way', 'x' );
}
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
check( 'Back up now that cannot put its archive in its place is a 500 with the code of a write that failed, and deletes nothing', $status === 500 && ( $body['code'] ?? null ) === 'backups_write' && $dailyFiles() === $daysBefore && array_values( array_filter( $timedFiles(), static fn( string $name ): bool => is_file( $nowDir. '/'. $name ) ) ) === $handsBefore );
foreach( $handBlocked as $dir ) {
	@unlink( $dir. '/in-the-way' );
	@rmdir( $dir );
}
$appData['/nino/admin/backups-daily'] = 30;
$appData['/nino/admin/backups-manual'] = 30;
unlink( $dailyFile );
foreach( $writeDays as $day )
	@unlink( $nowDir. '/'. $day. '.php' );
foreach( $timedFiles() as $name )
	unlink( $nowDir. '/'. $name );
@unlink( $nowDir. '/attempt.php' );
\Nino\Modules\Backups::maybeRun( $appData );
file_put_contents( $nowDir. '/'. $keptDaily. '.php', 'x' );

/*	The record of a run: the panel asks for it, and says what it holds	*/
$runFile = $nowDir. '/run.php';
$runNote = static function( array $note ) use ( $runFile ): void {
	file_put_contents( $runFile, \Nino\Admin\Recovery::STUB_PREFIX. base64_encode( (string) json_encode( $note ) ). \Nino\Admin\Recovery::STUB_SUFFIX );
};
@unlink( $runFile );
check( 'no record, no run that ended without an end of its own', \Nino\Modules\Backups::stopped( $appData ) === null );
$runNote( [ 'kind' => 'manual', 'started' => 1700000000, 'files' => 541, 'bytes' => 44000000, 'cause' => 'time', 'limit' => 30 ] );
check( 'a record that nobody holds is a run that ended without an end of its own, with what it had to pack and what ended it', \Nino\Modules\Backups::stopped( $appData ) === [ 'kind' => 'manual', 'started' => 1700000000, 'files' => 541, 'bytes' => 44000000, 'cause' => 'time', 'limit' => 30, 'feature' => '' ] );
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( '...and apiList carries it', ( $listBody['stopped']['cause'] ?? null ) === 'time' && ( $listBody['stopped']['kind'] ?? null ) === 'manual' );
$holder = fopen( $runFile, 'r+b' );
flock( $holder, LOCK_EX | LOCK_NB );
check( 'a record that a run holds is a run that is going on, and says nothing', \Nino\Modules\Backups::stopped( $appData ) === null );
flock( $holder, LOCK_UN );
fclose( $holder );
$runNote( [ 'kind' => 'daily', 'started' => 1700000000 ] );
check( 'a run that left no word of the cause or the work says only that it did not end', \Nino\Modules\Backups::stopped( $appData ) === [ 'kind' => 'daily', 'started' => 1700000000, 'files' => 0, 'bytes' => 0, 'cause' => '', 'limit' => 0, 'feature' => '' ] );
$runNote( [ 'kind' => 'nobody', 'started' => 1700000000 ] );
check( 'a record of no kind a run has, or without a time, is none', \Nino\Modules\Backups::stopped( $appData ) === null );
$runNote( [ 'kind' => 'daily', 'started' => '1700000000' ] );
check( '...nor is one whose time is not a number', \Nino\Modules\Backups::stopped( $appData ) === null );
file_put_contents( $runFile, 'forged' );
check( '...nor a file that is no stub', \Nino\Modules\Backups::stopped( $appData ) === null );
$runNote( [ 'kind' => 'manual', 'started' => 1700000000 ] );
$appData['/nino/admin/backups'] = false;
[ , $listBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
unset( $appData['/nino/admin/backups'] );
check( 'apiList says nothing ended while backups are switched off', array_key_exists( 'stopped', $listBody ?? [] ) === true && $listBody['stopped'] === null );
$timedBefore = $timedFiles();
$endedId = \Nino\Modules\Backups::now( $appData );
check( 'a run that ends by itself leaves no record, and a record of an earlier one goes with it', is_string( $endedId ) === true && is_file( $runFile ) === false && \Nino\Modules\Backups::stopped( $appData ) === null );
$dropNew( $timedBefore );
\Nino\Backup::$diskFree = 1;
$refusedNow = \Nino\Modules\Backups::now( $appData );
\Nino\Backup::$diskFree = null;
check( 'a run that is refused ends by itself too: nothing is left of it', is_array( $refusedNow ) === true && is_file( $runFile ) === false && \Nino\Modules\Backups::stopped( $appData ) === null );

\Nino\Auth::logoutUser( $appData );
$timedBefore = $timedFiles();
[ $status ] = $nowCall( $appData );
check( 'apiNow is 401 logged out', $status === 401 && $timedFiles() === $timedBefore );
ninoUser( $appData, 'usersmanageonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $status ] = $nowCall( $appData );
check( '...403 without the backups permission', $status === 403 && $timedFiles() === $timedBefore );
ninoDeleteUser( $appData, 'usersmanageonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

/*	What an archive holds besides the texts and the elements: the pages and
	the look the Builder and Design write - templates/*.tpl and assets/ - and a
	note of the state it comes from, nino.php. Read back from the outside, as
	somebody with the key reads one: the stub spelled out here and not taken
	from the class that writes it, the payload decrypted with the key the
	project keeps, the tar.gz opened with PharData. Names are the suite's own;
	no file of the product is pinned	*/
$stubPrefix	= "<?php http_response_code(403); exit; return '";
$stubSuffix	= "';\n";
$archiveKey	= base64_decode( substr( (string) file_get_contents( $sandbox. '/private/.auth/backup-key.php' ), strlen( $stubPrefix ), -strlen( $stubSuffix ) ), true );

$readArchive = static function( string $id ) use ( $nowDir, $stubPrefix, $stubSuffix, $archiveKey ): array {

	$gz				= ninoUnsealed( (string) file_get_contents( $nowDir. '/'. $id. '.php' ), (string) $archiveKey );
	$tmp			= sys_get_temp_dir(). '/ninotest-archive-'. bin2hex( random_bytes( 6 ) ). '.tar.gz';
	$entries	= [];

	file_put_contents( $tmp, (string) $gz );
	foreach( new RecursiveIteratorIterator( new PharData( $tmp ) ) as $file )
		$entries[ substr( $file->getPathname(), strlen( 'phar://'. $tmp. '/' ) ) ] = $file->getContent();
	unlink( $tmp );

	return $entries;
};

$writeArchive = static function( string $id, array $entries ) use ( $nowDir, $stubPrefix, $stubSuffix, $archiveKey ): void {

	$base	= sys_get_temp_dir(). '/ninotest-pack-'. bin2hex( random_bytes( 6 ) );
	$tar	= new PharData( $base. '.tar' );
	foreach( $entries as $name => $bytes )
		$tar->addFromString( $name, $bytes );
	$tar->compress( Phar::GZ );
	unset( $tar );

	file_put_contents( $nowDir. '/'. $id. '.php', ninoSealed( (string) file_get_contents( $base. '.tar.gz' ), (string) $archiveKey ) );
	unlink( $base. '.tar' );
	unlink( $base. '.tar.gz' );
};

$pagesDir		= $sandbox. '/private/templates';
$assetsDir	= $sandbox. '/private/assets';
$snapshotsBefore = glob( $nowDir. '/pre-restore-*.php' ) ?: [];

\Nino\Filesystem::putFileContent( $appData, '/templates/page-probe.tpl', 'probe page, as archived' );
\Nino\Filesystem::putFileContent( $appData, '/assets/probe.css', '.probe { color: #123456; }' );
\Nino\Filesystem::putFileContent( $appData, '/assets/nested/deep.css', '.deep { color: #654321; }' );
// What is not a template: a directory with the name of one, a file with another
// extension and a link, which is not followed out of the directory
mkdir( $pagesDir. '/folder.tpl' );
file_put_contents( $pagesDir. '/notes.txt', 'not a template' );
$linked = @symlink( 'page-probe.tpl', $pagesDir. '/link.tpl' );

// Two features, one on: only the one that is on is in the note
$appData['./nino/features/all'] = [
	'stamped'	=> [ 'key' => 'stamped', 'dir' => '', 'data' => [], 'active' => true, 'problems' => [], 'version' => '2.3.4', 'installed' => '2.3.4', 'module' => '' ],
	'resting'	=> [ 'key' => 'resting', 'dir' => '', 'data' => [], 'active' => false, 'problems' => [], 'version' => '1.0.0', 'installed' => null, 'module' => '' ],
];

$pagesId		= \Nino\Modules\Backups::now( $appData );
$entries		= is_string( $pagesId ) === true ? $readArchive( $pagesId ) : [];
$stampFile	= $sandbox. '/stamp-probe.php';
file_put_contents( $stampFile, $entries['nino.php'] ?? '' );
$stamped		= include $stampFile;
unlink( $stampFile );
unset( $appData['./nino/features/all'] );

check( 'an archive carries the templates of the project, each as templates/<name>', ( $entries['templates/page-probe.tpl'] ?? null ) === 'probe page, as archived' );
check( '...and every file below assets/, nested ones at their relative path', ( $entries['assets/probe.css'] ?? null ) === '.probe { color: #123456; }' && ( $entries['assets/nested/deep.css'] ?? null ) === '.deep { color: #654321; }' );
check( '...but not a directory that is called x.tpl, a file that is no .tpl or a link'. ( $linked === true ? '' : ' (no link could be made here)' ),
	isset( $entries['templates/folder.tpl'] ) === false && isset( $entries['templates/notes.txt'] ) === false && isset( $entries['templates/link.tpl'] ) === false );
check( 'the archive names the state it comes from: nino.php holds the version that runs, the features that are on, by their key, and the trees the archive holds whole - the folders that were there and the ones that were not', $stamped === [ 'nino' => \Nino\VERSION, 'features' => [ 'stamped' => '2.3.4' ], 'copies' => [], 'raw' => [], 'links' => [], 'whole' => [ 'text', 'elements', 'templates', 'assets', 'images', 'blocks', 'fonts' ] ] );
check( '...and no file of the manifest is called that, since the note is no file of the project', in_array( 'nino.php', \Nino\Backup::manifest( $appData ), true ) === false && is_string( $pagesId ) === true );

// Changed after the archive, and one more written after it: the archive's own
// come back as they were, the one it has not is removed
\Nino\Filesystem::putFileContent( $appData, '/templates/page-probe.tpl', 'probe page, changed after the archive' );
\Nino\Filesystem::putFileContent( $appData, '/assets/probe.css', '.probe { color: #abcdef; }' );
\Nino\Filesystem::putFileContent( $appData, '/assets/nested/deep.css', '.deep { color: #fedcba; }' );
\Nino\Filesystem::putFileContent( $appData, '/templates/page-late.tpl', 'probe page, written after the archive' );
\Nino\Filesystem::putFileContent( $appData, '/assets/late.css', '.late { color: #111111; }' );

// A restore leaves a file that was written in the second its list was made in (see \Nino\Backup::sweep()): the second of the list is one that no file of this test has reached
\Nino\Backup::$second = PHP_INT_MAX;

$restoreActor = \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $pagesId ] );
$pageSnapshots = array_values( array_diff( glob( $nowDir. '/pre-restore-*.php' ) ?: [], $snapshotsBefore ) );
check( 'a restore brings the templates and the assets back as they were archived, nested ones too', $status === 200 && ( $body['ok'] ?? false ) === true
	&& file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'probe page, as archived' && file_get_contents( $assetsDir. '/probe.css' ) === '.probe { color: #123456; }'
	&& file_get_contents( $assetsDir. '/nested/deep.css' ) === '.deep { color: #654321; }' );
check( '...and removes a template and an asset that were written after the archive, and says how many files it removed', is_file( $pagesDir. '/page-late.tpl' ) === false && is_file( $assetsDir. '/late.css' ) === false
	&& ( $body['notice']['code'] ?? '' ) === 'backups_restore_removed' && ( $body['notice']['removed'] ?? 0 ) === 2 );
check( '...and the note of where the archive comes from is none of the files it puts back: nothing named nino.php is left in the project\'s root', is_file( $sandbox. '/nino.php' ) === false );
check( '...an archive of the version that runs carries no notice of another version, in the answer or in the activity log', ( $body['notice']['code'] ?? '' ) !== 'backups_restored_other_version'
	&& str_contains( implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 20 ) ), 'comes from Nino' ) === false );

// The most powerful action of the workbench leaves its line, with who did it and
// which archive: the session it ends is the one the shell would ask for the
// actor, and the activity log is none of what an archive holds
check( 'a restore writes its line to the activity log - the account that ran it, the archive - and it is there after the files were put back',
	$restoreActor !== '' && count( $logLines( $restoreActor, 'Restore Backup '. $pagesId ) ) === 2 && count( $logLines( $restoreActor, 'Restore Backup '. $pagesId. ' removed 2 files that were made after the archive' ) ) === 1
	&& str_contains( implode( "\n", $logLines( 'Restore Backup '. $pagesId ) ), 'failed' ) === false );

// The safety snapshot a restore makes holds what an archive holds: the state it
// replaced, templates and assets with it, and the note
$snapshot = count( $pageSnapshots ) === 1 ? $readArchive( basename( $pageSnapshots[0], '.php' ) ) : [];
check( 'the safety snapshot before the restore carries the templates and the assets of the state it replaces, and the note', ( $snapshot['templates/page-probe.tpl'] ?? null ) === 'probe page, changed after the archive'
	&& ( $snapshot['assets/probe.css'] ?? null ) === '.probe { color: #abcdef; }' && ( $snapshot['templates/page-late.tpl'] ?? null ) === 'probe page, written after the archive'
	&& is_string( $snapshot['nino.php'] ?? null ) === true && str_contains( $snapshot['nino.php'], \Nino\VERSION ) === true );

// The same archive with its note rewritten to another version, one with the same
// version and one made before there was a note
$otherId		= $today. '-000001';
$sameId			= $today. '-000002';
$noNoteId		= $today. '-000003';
$writeArchive( $otherId, array_merge( $entries, [ 'nino.php' => '<?php return '. var_export( [ 'nino' => '0.9.1', 'features' => [] ], true ). ';' ] ) );
$writeArchive( $sameId, array_merge( $entries, [ 'nino.php' => '<?php return '. var_export( [ 'nino' => \Nino\VERSION, 'features' => [ 'other' => '9.9.9' ] ], true ). ';' ] ) );
$writeArchive( $noNoteId, array_diff_key( $entries, [ 'nino.php' => true ] ) );

// A restore ends the session of the account that ran it (see apiRestore()):
// signed in again before each one that follows another
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $otherId ] );
check( 'a restore of an archive from another version of Nino answers with a notice: the code, and the version it comes from and the one that runs', $status === 200 && ( $body['ok'] ?? false ) === true
	&& ( $body['notice'] ?? null ) === [ 'code' => 'backups_restored_other_version', 'params' => [ '0.9.1', \Nino\VERSION ] ] );
check( '...restores it all the same, nothing is planted in the root for the note, and the activity log says it in a line of its own',
	file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'probe page, as archived' && is_file( $sandbox. '/nino.php' ) === false
	&& str_contains( implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 20 ) ), 'Backup '. $otherId. ' comes from Nino 0.9.1, this is '. \Nino\VERSION. ' (backups_restored_other_version)' ) === true );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $sameId ] );
check( 'an archive whose note names the version that runs has no notice, whatever its features were', $status === 200 && ( $body['ok'] ?? false ) === true && isset( $body['notice'] ) === false );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $noNoteId ] );
check( '...and an archive with no note at all restores as it always did, with nothing to say', $status === 200 && ( $body['ok'] ?? false ) === true && isset( $body['notice'] ) === false && is_file( $sandbox. '/nino.php' ) === false );

// A restore that fails writes its line as well, and one that cannot start
// because another is running answers 409 and copies nothing
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$failActor = \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2001-02-03' ] );
check( 'a restore of a date that has no archive is 404 and its line is in the activity log, marked as failed', $status === 404
	&& count( $logLines( $failActor, 'Restore Backup 2001-02-03', 'failed (404)' ) ) === 1 );

\Nino\Filesystem::putFileContent( $appData, '/templates/page-probe.tpl', 'changed while a restore runs' );
$snapshotsHeld	= glob( $nowDir. '/pre-restore-*.php' ) ?: [];
$holder					= $appData;
$holder['./nino/filesystem/locks'] = [];
check( 'the lock of the restore can be held by another process', \Nino\Filesystem::lockFile( $holder, \Nino\Modules\Backups::LOCK_PATH ) === true );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $pagesId ] );
check( 'a restore while another runs is 409 with a code, and copies nothing and makes no snapshot', $status === 409 && ( $body['code'] ?? '' ) === 'backups_busy'
	&& file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'changed while a restore runs' && ( glob( $nowDir. '/pre-restore-*.php' ) ?: [] ) === $snapshotsHeld );
check( '...the session of the account stays, and the line says it failed', \Nino\Auth::getCurrentUser( $appData ) !== false && count( $logLines( $failActor, 'Restore Backup '. $pagesId, 'failed (409)' ) ) === 1 );
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $pagesId ], 'recovery/restore' );
check( 'the recovery page takes the same lock: 409, and nothing copied', $status === 409 && ( $body['code'] ?? '' ) === 'backups_busy'
	&& file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'changed while a restore runs' );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );
// The daily run does not start in the middle of a restore: the same lock, and it
// is not waited for (a request that waited would restore a second time)
$appData['./nino/backups/today'] = '2099-01-01';
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
check( 'the daily backup does not start while a restore holds the lock', is_file( $nowDir. '/2099-01-01.php' ) === false );
check( '...and a lock that is merely taken is nothing to log', ninoWarnings() === [] );
\Nino\Filesystem::unlockFile( $holder, \Nino\Modules\Backups::LOCK_PATH );
sysFreeSecond( $appData, 'snapshot' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $pagesId ] );
\Nino\Modules\Backups::maybeRun( $appData );
check( '...and makes the day\'s archive as soon as it is free', is_file( $nowDir. '/2099-01-01.php' ) === true );
unlink( $nowDir. '/2099-01-01.php' );

// A lock that cannot be had at all is not "taken": the directory of the locks is
// a file, the run fails and says so in the log
$locksDir = \Nino\Filesystem::path( $appData, '/data/.locks' );
rename( $locksDir, $locksDir. '-aside' );
file_put_contents( $locksDir, 'not a directory' );
$unlockable = $appData;
unset( $unlockable['./nino/filesystem/locks'] );
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $unlockable );
$lockWarnings = ninoWarnings();
unlink( $locksDir );
rename( $locksDir. '-aside', $locksDir );
check( 'a lock the daily backup cannot have at all is a failure in the log, and no archive', count( $lockWarnings ) === 1 && str_contains( $lockWarnings[0], 'daily backup could not be locked' ) === true && is_file( $nowDir. '/2099-01-01.php' ) === false );
$appData['./nino/backups/today'] = $today;
check( '...and with the lock free again the restore runs', $status === 200 && file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'probe page, as archived' );
check( '...and gives the lock back, so the next one is not turned away', \Nino\Filesystem::lockFile( $holder, \Nino\Modules\Backups::LOCK_PATH, false ) === true );
\Nino\Filesystem::unlockFile( $holder, \Nino\Modules\Backups::LOCK_PATH );

// The recovery page restores through the same function and answers the same way
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $otherId ], 'recovery/restore' );
check( 'the recovery page carries the notice in its answer too', $status === 200 && ( $body['restoredDate'] ?? null ) === $otherId
	&& ( $body['notice'] ?? null ) === [ 'code' => 'backups_restored_other_version', 'params' => [ '0.9.1', \Nino\VERSION ] ] );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $sameId ], 'recovery/restore' );
check( '...and none for an archive of the version that runs', $status === 200 && ( $body['restoredDate'] ?? null ) === $sameId && isset( $body['notice'] ) === false );
check( 'the recovery page writes the line of its restore too, with the door as the actor', count( $logLines( 'recovery.php', 'Restore Backup '. $otherId ) ) === 1
	&& count( $logLines( 'recovery.php', 'Restore Backup '. $pagesId, 'failed (409)' ) ) === 1 );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );

// --- The daily backup from a request outside the workbench ----------------------------------------------------------------------------------

echo "\nThe daily backup from a request outside the workbench\n";

// A process that loads _nino/Nino.php only - what a surface of a feature is when its owner never opens the workbench - calls the daily backup
// after its own guard let the request in
$outside			= ninoSandbox( 'daily-outside' );
$outsideDir		= ninoSandboxDir( $outside );
mkdir( $outsideDir. '/private', 0755, true );
mkdir( $outsideDir. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $outside, '/config.php', [
	'/nino/locales/native'		=> $outside['/nino/locales/native'],
	'/nino/locales/available'	=> $outside['/nino/locales/available'],
] );
// Two accounts in config.php, the one that signs in is the second: the line carries the mail of the account that is signed in
\Nino\Auth::insertUser( $outside, 'first@example.com', 'correct horse battery staple', [ '/*' ] );
\Nino\Auth::insertUser( $outside, 'outside@example.com', 'correct horse battery staple', [ '/*' ] );

$outsideRoot	= dirname( __DIR__ );
$outsideDay		= $outsideDir. '/private/.backups/'. date( 'Y-m-d' ). '.php';
$outsideKey		= $outsideDir. '/private/.auth/backup-key.php';
$outsideLog		= $outsideDir. '/private/.logs/'. date( 'Y-m-d' ). '.php';

/** One call of the daily backup in a process of its own: what it reports of itself */
$callOutside = static function( string $tree, bool $signedIn, bool $twice = false ) use ( $outsideDir ): array {
	$answer = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' daily-outside '. escapeshellarg( $tree ). ' '. escapeshellarg( $outsideDir ). ' '. ( $signedIn === true ? '1' : '0' ). ' '. ( $twice === true ? '1' : '0' ). ' 2>/dev/null' ), true );
	return is_array( $answer ) === true ? $answer : [ 'raised' => [ 'the process did not answer' ] ];
};

/** The lines of the day's log, as a reader decodes them */
$outsideLines = static function() use ( $outsideLog ): array {
	$raw = is_file( $outsideLog ) === true ? (string) file_get_contents( $outsideLog ) : '';
	if( str_starts_with( $raw, \Nino\Backup\Seal::STUB_PREFIX ) === false || str_ends_with( $raw, \Nino\Backup\Seal::STUB_SUFFIX ) === false )
		return [];
	$decoded = (string) base64_decode( substr( $raw, strlen( \Nino\Backup\Seal::STUB_PREFIX ), -strlen( \Nino\Backup\Seal::STUB_SUFFIX ) ) );
	return $decoded === '' ? [] : explode( "\n", $decoded );
};

$reply = $callOutside( $outsideRoot, true );
check( 'a process that loads _nino/Nino.php only, with an account signed in, makes today\'s archive and the copy of the key', is_file( $outsideDay ) === true && is_file( $outsideKey ) === true );
check( '...raises no notice - the line of the log needs nothing of the workbench\'s shell - and the shell is not there before the call nor after it',
	( $reply['raised'] ?? [ 'x' ] ) === [] && ( $reply['before'] ?? null ) === false && ( $reply['after'] ?? null ) === false );
check( '...and the log holds the line "Backup created" by the account that is signed in, not by another account of config.php', count( $outsideLines() ) === 1 && str_ends_with( $outsideLines()[0], '  outside@example.com  Backup created' ) === true );

$reply = $callOutside( $outsideRoot, true, true );
check( 'the calls of a day after the first raise nothing and write nothing: no file of the project changes, none is added', ( $reply['raised'] ?? [ 'x' ] ) === [] && ( $reply['same'] ?? null ) === true );

unlink( $outsideDay );
if( is_file( $outsideDir. '/private/.backups/attempt.php' ) === true )
	unlink( $outsideDir. '/private/.backups/attempt.php' );
unlink( $outsideLog );
$reply = $callOutside( $outsideRoot, false );
check( 'a request with no account makes the archive and writes no line, and raises nothing', is_file( $outsideDay ) === true && $outsideLines() === [] && ( $reply['raised'] ?? [ 'x' ] ) === [] );

unlink( $outsideDay );
if( is_file( $outsideDir. '/private/.backups/attempt.php' ) === true )
	unlink( $outsideDir. '/private/.backups/attempt.php' );
$offConfig = (array) include $outsideDir. '/private/config.php';
\Nino\Filesystem::putFileContent( $outside, '/config.php', [ '/nino/admin/backups' => false ] + $offConfig );
$reply = $callOutside( $outsideRoot, true );
check( 'a project that switched the daily backup off gets none from such a call, and nothing is raised', is_file( $outsideDay ) === false && $outsideLines() === [] && ( $reply['raised'] ?? [ 'x' ] ) === [] );
\Nino\Filesystem::putFileContent( $outside, '/config.php', $offConfig );

// A delivery without the Logs module: the kernel and the Backups module, nothing else of the workbench
$noLogs = $outsideDir. '/no-logs';
mkdir( $noLogs. '/_admin/Nino/Modules', 0755, true );
exec( 'cp -a '. escapeshellarg( $outsideRoot. '/_nino' ). ' '. escapeshellarg( $noLogs. '/_nino' ) );
exec( 'cp -a '. escapeshellarg( $outsideRoot. '/_admin/Nino/Modules/Backups' ). ' '. escapeshellarg( $noLogs. '/_admin/Nino/Modules/Backups' ) );
$reply = $callOutside( $noLogs, true );
check( 'in a tree without the Logs module the archive is made, no line is written and no notice is raised', is_file( $outsideDay ) === true && $outsideLines() === [] && is_file( $outsideLog ) === false && ( $reply['raised'] ?? [ 'x' ] ) === [] );

// A restore holds the lock as long as it runs: the call returns at once, makes nothing and raises nothing
unlink( $outsideDay );
if( is_file( $outsideDir. '/private/.backups/attempt.php' ) === true )
	unlink( $outsideDir. '/private/.backups/attempt.php' );
$restoring = $outside;
check( 'the lock a restore holds is taken here', \Nino\Filesystem::lockFile( $restoring, \Nino\Modules\Backups::LOCK_PATH, false ) === true );
$reply = $callOutside( $outsideRoot, true );
\Nino\Filesystem::unlockFile( $restoring, \Nino\Modules\Backups::LOCK_PATH );
check( '...a call of another process that finds it taken returns, makes no archive, writes no line and raises nothing', is_file( $outsideDay ) === false && $outsideLines() === [] && ( $reply['raised'] ?? [ 'x' ] ) === [] && isset( $reply['after'] ) === true );
$reply = $callOutside( $outsideRoot, true );
check( '...and the next call, with the lock let go, makes the day\'s archive', is_file( $outsideDay ) === true && ( $reply['raised'] ?? [ 'x' ] ) === [] );

\Nino\Filesystem::removeDir( $outsideDir );

// --- Templates in the folders of templates/ -------------------------------
//
// A module or a feature keeps its templates in a folder of its own
// (templates/<folder>/<name>.tpl). The archive carries them at their relative
// path, a restore makes the folder where it is missing and puts the bytes back,
// and the rules of the top level - a directory called x.tpl, a link, a file
// that is no template - hold in every depth. What a restore refuses is read
// from the tar itself: the unpacking would turn 'templates/../x.tpl' into a
// plain 'x.tpl' and copy that into the project
echo "Templates in folders of templates/\n";

$tarEntry = static function( string $name, string $content = '', string $type = '0', string $link = '', ?int $size = null, string $prefix = '', string $magic = "ustar\0". '00' ): string {

	$header = str_pad( $name, 100, "\0" ). sprintf( '%07o', 0644 ). "\0". sprintf( '%07o', 0 ). "\0". sprintf( '%07o', 0 ). "\0"
		. sprintf( '%011o', $size ?? strlen( $content ) ). "\0". sprintf( '%011o', 0 ). "\0". '        '. $type. str_pad( $link, 100, "\0" )
		. $magic. str_repeat( "\0", 32 + 32 + 16 ). str_pad( $prefix, 155, "\0" ). str_repeat( "\0", 12 );
	$sum = array_sum( array_map( 'ord', str_split( $header ) ) );

	return substr( $header, 0, 148 ). sprintf( '%06o', $sum ). "\0 ". substr( $header, 156 ). $content. str_repeat( "\0", ( 512 - strlen( $content ) % 512 ) % 512 );
};
$tarLong = static fn( string $name ): string => $tarEntry( '././@LongLink', $name. "\0", 'L' );

$writeTar = static function( string $id, string $tar ) use ( $nowDir, $stubPrefix, $stubSuffix, $archiveKey ): void {

	file_put_contents( $nowDir. '/'. $id. '.php', ninoSealed( gzencode( $tar. str_repeat( "\0", 1024 ) ), (string) $archiveKey ) );
};

/** Every file below the sandbox, by relative path, without what a restore writes in passing: the archives, the log and the locks */
$projectFiles = static function() use ( $sandbox ): array {

	$names = [];
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$relative = substr( $file->getPathname(), strlen( $sandbox ) + 1 );
		if( preg_match( '#^private/(\.backups|\.logs|data/\.locks)/#', $relative ) !== 1 )
			$names[] = $relative;
	}
	sort( $names );

	return $names;
};

$folderTemplates = [
	'crm-portal/list.tpl'						=> "list \xff\xfe bytes\r\n<p>[[/template/crm-portal/list/title]]</p>\n",
	'crm-portal/deep/card.tpl'			=> "card, two levels down\0with a NUL byte\n",
	'crm-portal/'. str_repeat( 'long-', 19 ). '.tpl'	=> 'a name of a hundred characters with its folder, which the tar splits into two fields',
	'crm-portal/page.tpl'						=> str_repeat( "five thousand bytes, so that the entry after this one is found past its blocks\n", 64 ),
	'crm-mail/mail.tpl'							=> "mail body\n",
];

foreach( $folderTemplates as $name => $bytes ) {
	mkdir( dirname( $pagesDir. '/'. $name ), 0755, true );
	file_put_contents( $pagesDir. '/'. $name, $bytes );
}

// What is none of them, in a folder: a link, a directory called x.tpl with a
// template in it, a file with another extension, a hidden one, and a link to
// the folder itself
mkdir( $pagesDir. '/crm-portal/folder.tpl' );
file_put_contents( $pagesDir. '/crm-portal/folder.tpl/inner.tpl', 'below a directory that is called like a template' );
file_put_contents( $pagesDir. '/crm-portal/notes.txt', 'not a template' );
file_put_contents( $pagesDir. '/crm-portal/.hidden.tpl', 'hidden' );
$folderLink = @symlink( '../page-probe.tpl', $pagesDir. '/crm-portal/link.tpl' );
$folderDirLink = @symlink( 'crm-portal', $pagesDir. '/linked-folder' );

$folderId		= \Nino\Modules\Backups::now( $appData );
$entries		= is_string( $folderId ) === true ? $readArchive( $folderId ) : [];
$templateEntries = array_values( array_filter( array_keys( $entries ), static fn( string $name ): bool => str_starts_with( $name, 'templates/' ) ) );
sort( $templateEntries );
$expected		= array_merge( [ 'templates/page-probe.tpl' ], array_map( static fn( string $name ): string => 'templates/'. $name, array_keys( $folderTemplates ) ) );
sort( $expected );

check( 'an archive carries the templates of a folder of templates/ at their relative path, in one and in two levels of depth', $templateEntries === $expected
	&& ( $entries['templates/crm-portal/list.tpl'] ?? null ) === $folderTemplates['crm-portal/list.tpl'] && ( $entries['templates/crm-portal/deep/card.tpl'] ?? null ) === $folderTemplates['crm-portal/deep/card.tpl'] );
check( '...a path longer than a hundred characters, and a template that fills several blocks of the tar, with the entry after it',
	( $entries['templates/crm-portal/'. str_repeat( 'long-', 19 ). '.tpl'] ?? null ) === $folderTemplates['crm-portal/'. str_repeat( 'long-', 19 ). '.tpl']
	&& ( $entries['templates/crm-portal/page.tpl'] ?? null ) === $folderTemplates['crm-portal/page.tpl'] && ( $entries['templates/crm-mail/mail.tpl'] ?? null ) === $folderTemplates['crm-mail/mail.tpl'] );
check( '...but not, in a folder, a link, a directory that is called x.tpl and what is in it, a file that is no .tpl, a hidden one, or the folder through a link'. ( $folderLink === true && $folderDirLink === true ? '' : ' (no link could be made here)' ),
	count( array_filter( array_keys( $entries ), static fn( string $name ): bool => preg_match( '#(link\.tpl|folder\.tpl|inner\.tpl|notes\.txt|hidden|linked-folder)#', $name ) === 1 ) ) === 0 );
check( 'what is a template is one rule for a collection and a restore: a file called *.tpl, in a folder that is not called like one, and not a hidden one',
	\Nino\Backup::template( 'page-home.tpl' ) === true && \Nino\Backup::template( 'crm-portal/deep/card.tpl' ) === true
	&& \Nino\Backup::template( 'notes.txt' ) === false && \Nino\Backup::template( 'folder.tpl/inner.tpl' ) === false && \Nino\Backup::template( 'crm-portal/.hidden.tpl' ) === false
	&& \Nino\Backup::template( '.tpl' ) === false && \Nino\Backup::template( 'crm-portal/' ) === false && \Nino\Backup::template( '' ) === false );

// The state after the archive: a template changed, a folder gone altogether,
// and one more written into a folder that stays: the restore removes it
file_put_contents( $pagesDir. '/crm-portal/list.tpl', 'changed after the archive' );
file_put_contents( $pagesDir. '/crm-portal/deep/card.tpl', 'changed after the archive' );
\Nino\Filesystem::removeDir( $pagesDir. '/crm-mail' );
file_put_contents( $pagesDir. '/crm-portal/late.tpl', 'written after the archive' );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $folderId ] );
$identical = true;
foreach( $folderTemplates as $name => $bytes )
	if( @file_get_contents( $pagesDir. '/'. $name ) !== $bytes )
		$identical = false;
check( 'a restore puts the templates of the folders back byte for byte, in one and in two levels of depth', $status === 200 && ( $body['ok'] ?? false ) === true && $identical === true );
check( '...makes the folder where it is gone', is_dir( $pagesDir. '/crm-mail' ) === true && file_get_contents( $pagesDir. '/crm-mail/mail.tpl' ) === $folderTemplates['crm-mail/mail.tpl'] );
check( '...and removes a template of a folder that was written after the archive, as it removes one directly in templates/, and leaves the folder, which holds the archive\'s own', is_file( $pagesDir. '/crm-portal/late.tpl' ) === false && is_dir( $pagesDir. '/crm-portal' ) === true );

// The recovery page runs the same restore
file_put_contents( $pagesDir. '/crm-portal/list.tpl', 'changed again' );
\Nino\Filesystem::removeDir( $pagesDir. '/crm-portal/deep' );
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $folderId ], 'recovery/restore' );
check( 'the recovery page restores the templates of the folders the same way, a missing folder made', $status === 200 && ( $body['restoredDate'] ?? null ) === $folderId
	&& file_get_contents( $pagesDir. '/crm-portal/list.tpl' ) === $folderTemplates['crm-portal/list.tpl'] && file_get_contents( $pagesDir. '/crm-portal/deep/card.tpl' ) === $folderTemplates['crm-portal/deep/card.tpl'] );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );

// An archive made before there were folders in it: the same format with fewer
// entries
$flatId = date( 'Y-m-d' ). '-100001';
// The stamp of such an archive has no note of the trees it holds whole: a restore of it removes nothing that it does not have
$olderStamp = '<?php return '. var_export( [ 'nino' => \Nino\VERSION, 'features' => [], 'copies' => [], 'raw' => [], 'links' => [] ], true ). ';';
$writeArchive( $flatId, [ 'nino.php' => $olderStamp ] + array_filter( $entries, static fn( string $name ): bool => $name !== 'nino.php' && preg_match( '#^templates/[^/]+$|^assets/#', $name ) === 1, ARRAY_FILTER_USE_KEY ) );
file_put_contents( $pagesDir. '/page-probe.tpl', 'changed after the flat archive' );
file_put_contents( $pagesDir. '/crm-portal/list.tpl', 'a folder the flat archive knows nothing of' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $flatId ] );
check( 'an archive that has no folder in it restores as it did, and touches no template of a folder', $status === 200 && ( $body['ok'] ?? false ) === true
	&& file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'probe page, as archived' && file_get_contents( $pagesDir. '/crm-portal/list.tpl' ) === 'a folder the flat archive knows nothing of' );

// --- The blocks of the project and the installed fonts ------------------------
//
// private/blocks/ is where the project keeps the blocks it wrote itself and public/fonts/ where the fonts it installed stand: an
// archive carries each as blocks/ and fonts/, and a restore puts them where they were. What an install of a font leaves beside its
// target, the work folder, and what is no file of a block or of a font are none of the archive
echo "Blocks and fonts in an archive\n";

$blocksDir	= $sandbox. '/private/blocks';
$fontsDir		= $sandbox. '/public/fonts';
$ownBlocks	= [
	'hero/block.json'				=> '{"category":"intro","rank":10}',
	'hero/block.tpl'				=> "[section-wrap id=\"hero\"]\n",
	'hero/text/en_US.json'	=> '{"title":"Hero \u00e4"}',
];
$ownFonts		= [
	'inter/font.json'				=> '{"family":"Inter","version":"1.0"}',
	'inter/400.woff2'				=> "wOF2". random_bytes( 300 ),
	'inter/LICENSE.txt'			=> "SIL Open Font License\n",
];
$noise			= [
	$blocksDir. '/hero/README.md'							=> 'not a file of a block',
	$fontsDir. '/.work-abc123/400.woff2'			=> 'the work of an install that is not done',
	$fontsDir. '/inter/shell.php'							=> '<?php echo 1;',
];

foreach( $ownBlocks as $name => $bytes ) {
	@mkdir( dirname( $blocksDir. '/'. $name ), 0755, true );
	file_put_contents( $blocksDir. '/'. $name, $bytes );
}

foreach( $ownFonts as $name => $bytes ) {
	@mkdir( dirname( $fontsDir. '/'. $name ), 0755, true );
	file_put_contents( $fontsDir. '/'. $name, $bytes );
}

foreach( $noise as $path => $bytes ) {
	@mkdir( dirname( $path ), 0755, true );
	file_put_contents( $path, $bytes );
}

sysFreeSecond( $appData, 'manual' );
$ownId			= \Nino\Modules\Backups::now( $appData );
$ownEntries	= is_string( $ownId ) === true ? $readArchive( $ownId ) : [];
$carried		= array_filter( $ownEntries, static fn( string $name ): bool => str_starts_with( $name, 'blocks/' ) === true || str_starts_with( $name, 'fonts/' ) === true, ARRAY_FILTER_USE_KEY );
$expected		= array_merge( array_combine( array_map( static fn( string $name ): string => 'blocks/'. $name, array_keys( $ownBlocks ) ), $ownBlocks ), array_combine( array_map( static fn( string $name ): string => 'fonts/'. $name, array_keys( $ownFonts ) ), $ownFonts ) );
ksort( $carried );
ksort( $expected );
check( 'an archive carries the blocks of the project as blocks/<block>/..., and the installed fonts as fonts/<family>/..., byte for byte - and not the work folder of an install, a file that is no part of a block or of a font, or a script among the fonts', $carried === $expected );

// Changed after the archive, a family gone, and one block written after it
file_put_contents( $blocksDir. '/hero/block.json', 'changed after the archive' );
\Nino\Filesystem::removeDir( $fontsDir. '/inter' );
@mkdir( $blocksDir. '/late', 0755, true );
file_put_contents( $blocksDir. '/late/block.json', 'written after the archive' );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $ownId ] );
$same = true;

foreach( $ownBlocks as $name => $bytes )
	if( @file_get_contents( $blocksDir. '/'. $name ) !== $bytes )
		$same = false;

foreach( $ownFonts as $name => $bytes )
	if( @file_get_contents( $fontsDir. '/'. $name ) !== $bytes )
		$same = false;

check( 'a restore puts the blocks and the fonts back where the project keeps them - private/blocks/ and public/fonts/, the folder made where it is gone - byte for byte, and no blocks/ or fonts/ appears in the root', $status === 200 && ( $body['ok'] ?? false ) === true && $same === true
	&& is_dir( $sandbox. '/blocks' ) === false && is_dir( $sandbox. '/fonts' ) === false && is_dir( $sandbox. '/private/fonts' ) === false );
check( '...and removes a block that was written after the archive, with the folder it leaves empty', is_file( $blocksDir. '/late/block.json' ) === false && is_dir( $blocksDir. '/late' ) === false );

// An archive made before the blocks and the fonts were in it - or of a project that had none: the same format with fewer entries
$olderId = date( 'Y-m-d' ). '-100002';
$writeArchive( $olderId, [ 'nino.php' => $olderStamp ] + array_diff_key( $ownEntries, $carried, [ 'nino.php' => true ] ) );
file_put_contents( $blocksDir. '/hero/block.json', 'kept on disk' );
@mkdir( $blocksDir. '/late', 0755, true );
file_put_contents( $blocksDir. '/late/block.json', 'written after the archive' );
file_put_contents( $fontsDir. '/inter/font.json', 'kept on disk as well' );
file_put_contents( $pagesDir. '/page-probe.tpl', 'changed after the older archive' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $olderId ] );
check( 'an archive that has no blocks and no fonts restores as it did and takes nothing away: the blocks and the fonts on disk are as they were', $status === 200 && ( $body['ok'] ?? false ) === true
	&& file_get_contents( $pagesDir. '/page-probe.tpl' ) === 'probe page, as archived' && file_get_contents( $blocksDir. '/hero/block.json' ) === 'kept on disk'
	&& file_get_contents( $blocksDir. '/late/block.json' ) === 'written after the archive' && file_get_contents( $fontsDir. '/inter/font.json' ) === 'kept on disk as well'
	&& file_get_contents( $fontsDir. '/inter/400.woff2' ) === $ownFonts['inter/400.woff2'] );

// What is no file of a font is refused whatever key the archive was made with
$scriptId = date( 'Y-m-d' ). '-100003';
$writeArchive( $scriptId, array_merge( $ownEntries, [ 'fonts/inter/shell.php' => '<?php echo 1;', 'blocks/hero/x.php.json' => '{}' ] ) );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $scriptId ] );
check( 'an archive made with the key of the project that holds a script among the fonts or the blocks is refused as well - 422, nothing of it written', $status === 422
	&& is_file( $fontsDir. '/inter/shell.php' ) === false && is_file( $blocksDir. '/hero/x.php.json' ) === false );

// A project that has no blocks of its own and no fonts makes an archive with none of them
\Nino\Filesystem::removeDir( $blocksDir );
\Nino\Filesystem::removeDir( $fontsDir );
sysFreeSecond( $appData, 'manual' );
$emptyId = \Nino\Modules\Backups::now( $appData );
$empty = is_string( $emptyId ) === true ? $readArchive( $emptyId ) : [ 'blocks/' => 1 ];
check( 'a project without blocks of its own and without fonts has an archive without them, and the backup does not fail for the folders that are not there',
	array_filter( array_keys( $empty ), static fn( string $name ): bool => str_starts_with( $name, 'blocks/' ) === true || str_starts_with( $name, 'fonts/' ) === true ) === [] && isset( $empty['templates/page-probe.tpl'] ) === true );

// --- Themes in an archive --------------------------------------------------
//
// The backup holds no theme: private/themes/ is not collected, and an archive that holds a themes/ folder, whatever is in it, is refused as a whole
echo "Themes in an archive\n";

$themesDir	= $sandbox. '/private/themes';
$ownThemes	= [
	'mine/theme.json'							=> '{"key":"mine","name":"Mine","version":"1.0.0"}',
	'mine/theme.css'							=> ":root { --c: #123; }\n",
	'mine/parts/colors/part.json'	=> '{"id":"colors"}',
	'mine/blocks/hero/block.tpl'	=> "[section-wrap id=\"hero\"]\n",
];

foreach( $ownThemes as $name => $bytes ) {
	@mkdir( dirname( $themesDir. '/'. $name ), 0755, true );
	file_put_contents( $themesDir. '/'. $name, $bytes );
}

sysFreeSecond( $appData, 'manual' );
$themeId		= \Nino\Modules\Backups::now( $appData );
$themeEntries = is_string( $themeId ) === true ? $readArchive( $themeId ) : [ 'themes/' => 1 ];
check( 'a project with themes of its own has an archive without them: the folder private/themes/ is not collected, and the backup is made', is_string( $themeId ) === true
	&& array_filter( array_keys( $themeEntries ), static fn( string $name ): bool => str_starts_with( $name, 'themes' ) === true ) === [] && isset( $themeEntries['templates/page-probe.tpl'] ) === true );

// A good archive with a theme in it: refused as a whole, with the sentence the kernel has for a path that is none of the project's, nothing of it written
$withThemeId = date( 'Y-m-d' ). '-100004';
$writeArchive( $withThemeId, array_merge( $themeEntries, array_combine( array_map( static fn( string $name ): string => 'themes/'. $name, array_keys( $ownThemes ) ), $ownThemes ) ) );
\Nino\Filesystem::removeDir( $themesDir );
$filesBefore = $projectFiles();
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $withThemeId ] );
check( 'an archive that holds themes/ is refused as a whole - 422, the sentence of a path that is none of the project\'s, and neither the themes nor anything else of it is written', $status === 422
	&& str_contains( (string) ( $body['error'] ?? '' ), 'a path that is none of the project\'s: themes/mine/' ) === true && is_dir( $themesDir ) === false && is_dir( $sandbox. '/themes' ) === false && $projectFiles() === $filesBefore );
unlink( $nowDir. '/'. $withThemeId. '.php' );

// An archive somebody with the key made by hand. Each one carries a good
// template before the entry that is refused: it is refused as a whole, nothing
// of it is written, and no snapshot is made for it
$good = $tarEntry( 'templates/crm-portal/list.tpl', 'from the archive that is refused' );
$flawed = $tarEntry( 'templates/crm-portal/flawed.tpl', 'flawed' );
$flawed = substr_replace( $flawed, '0000000', 148, 7 );
// A directory carries no data, whatever its size field says: PharData reads the
// next block as the next header. An entry hidden in the "data" of a directory
$dirHiding = static fn( string $hidden ): string => $tarEntry( 'images', '', '5', '', strlen( $hidden ) ). $hidden;
$hostile = [
	'a path with .. in a folder'					=> $good. $tarEntry( 'templates/crm-portal/../../x.tpl', 'x' ),
	'a path with .. at the top'						=> $good. $tarEntry( 'templates/../x.tpl', 'x' ),
	'an absolute path'										=> $good. $tarEntry( $sandbox. '/private/templates/abs-probe.tpl', 'x' ),
	'an absolute path in a long name'			=> $good. $tarLong( $sandbox. '/private/templates/abs-probe.tpl' ). $tarEntry( 'x', 'x' ),
	'a .. in a long name'									=> $good. $tarLong( 'templates/crm-portal/../../x.tpl' ). $tarEntry( 'x', 'x' ),
	'a NUL byte in a name, a template before it'	=> $good. $tarEntry( "templates/crm-portal/ok.tpl\0evil", 'x' ),
	'a NUL byte in a long name'						=> $good. $tarLong( "templates/crm-portal/n\0ul.tpl" ). $tarEntry( 'x', 'x' ),
	'a symbolic link'											=> $good. $tarEntry( 'templates/crm-portal/sym.tpl', '', '2', '/etc/hostname' ),
	'a hard link'													=> $good. $tarEntry( 'templates/crm-portal/hard.tpl', '', '1', 'templates/crm-portal/list.tpl' ),
	'a file that is no template in a folder'	=> $good. $tarEntry( 'templates/crm-portal/evil.php', '<?php' ),
	'a file that is no template at the top'		=> $good. $tarEntry( 'templates/evil.php', '<?php' ),
	'a hidden file'												=> $good. $tarEntry( 'templates/crm-portal/.hidden.tpl', 'x' ),
	'a directory called like a template'	=> $good. $tarEntry( 'templates/crm-portal/dir.tpl/', '', '5' ),
	'a template below such a directory'		=> $good. $tarEntry( 'templates/crm-portal/dir.tpl/inner.tpl', 'x' ),
	'a path with .. below themes/'				=> $good. $tarEntry( 'themes/../x', 'x' ),
	'a path with .. below a folder of themes/'	=> $good. $tarEntry( 'themes/mine/../../x.json', 'x' ),
	'a symbolic link below themes/'				=> $good. $tarEntry( 'themes/mine/sym.json', '', '2', '/etc/hostname' ),
	'a script in a block'									=> $good. $tarEntry( 'blocks/mine/evil.php', '<?php' ),
	'a page in a block'										=> $good. $tarEntry( 'blocks/mine/a.html', '<p>x</p>' ),
	'a script file in a block'						=> $good. $tarEntry( 'blocks/mine/a.js', 'alert(1)' ),
	'a user.ini in a block'								=> $good. $tarEntry( 'blocks/mine/user.ini', 'x=1' ),
	'a hidden file in a block'						=> $good. $tarEntry( 'blocks/mine/.hidden.json', 'x' ),
	'an entry beside the project\'s own'	=> $good. $tarEntry( 'index.php', '<?php' ),
	'a file where a directory belongs'		=> $good. $tarEntry( 'templates', 'x' ),
	'a header that is none'								=> $good. $flawed,
	'a directory whose size hides index.php'			=> $dirHiding( $tarEntry( 'index.php', '<?php' ) ),
	'a directory whose size hides templates/evil.php'	=> $dirHiding( $tarEntry( 'templates/evil.php', '<?php' ) ),
	'a directory whose size hides a link'				=> $dirHiding( $tarEntry( 'templates/crm-portal/hid.tpl', '', '2', '/etc/hostname' ) ),
	'a directory whose size hides an absolute path'		=> $dirHiding( $tarEntry( $sandbox. '/private/templates/abs-probe.tpl', 'x' ) ),
	'a directory whose size hides it behind a template'	=> $good. $dirHiding( $tarEntry( 'index.php', '<?php' ) ),
	'a name prefix in a header with no ustar magic'		=> $good. $tarEntry( 'templates/crm-portal/pre.tpl', 'x', '0', '', null, 'zz', str_repeat( "\0", 8 ) ),
	'a name prefix that leaves the project'				=> $good. $tarEntry( 'x.tpl', 'x', '0', '', null, '../..' ),
	'data after the end of the tar'						=> $good. str_repeat( "\0", 1024 ). $tarEntry( 'index.php', '<?php' ),
];

$hostileN = 0;
foreach( $hostile as $what => $tar ) {

	$id = date( 'Y-m-d' ). '-1001'. sprintf( '%02d', ++$hostileN );
	$writeTar( $id, $tar );

	$filesBefore		= $projectFiles();
	$snapshotsNow		= glob( $nowDir. '/pre-restore-*.php' ) ?: [];
	$listBefore			= file_get_contents( $pagesDir. '/crm-portal/list.tpl' );
	$tempBefore			= count( $ownTemp( [ 'restore' ] ) );

	\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );

	check( 'an archive with '. $what. ' is refused with 422, as a whole: nothing is written, no snapshot is made, no temporary file is left',
		$status === 422 && is_string( $body['error'] ?? null ) === true && $projectFiles() === $filesBefore && file_get_contents( $pagesDir. '/crm-portal/list.tpl' ) === $listBefore
		&& ( glob( $nowDir. '/pre-restore-*.php' ) ?: [] ) === $snapshotsNow && count( $ownTemp( [ 'restore' ] ) ) === $tempBefore );
	unlink( $nowDir. '/'. $id. '.php' );
}

check( '...and the answer names what is wrong without the bytes of the name', is_string( $body['error'] ?? null ) === true && preg_match( '/^[\x20-\x7e]+$/', (string) $body['error'] ) === 1 );
check( '...nothing a hostile archive named is on disk', is_file( $sandbox. '/x.tpl' ) === false && is_file( $pagesDir. '/abs-probe.tpl' ) === false && is_file( $sandbox. '/private/x.tpl' ) === false
	&& is_file( $sandbox. '/index.php' ) === false && is_file( $pagesDir. '/crm-portal/evil.php' ) === false && is_file( $pagesDir. '/evil.php' ) === false );

// The two readings on their own. The header reader alone: the archives above that
// hide an entry in a directory are refused from the headers, and a link entry is
// only to be seen there, since PharData unpacks it as a plain file. The staged
// copy alone: the unpacking of an archive the header reader would refuse is read
// for what it made, through the step of the restore that does it
$tmpTar = sys_get_temp_dir(). '/ninotest-reader-'. bin2hex( random_bytes( 6 ) ). '.tar.gz';
$readers = [];
foreach( [ 'a directory whose size hides index.php', 'a directory whose size hides a link', 'a directory whose size hides it behind a template', 'data after the end of the tar', 'a name prefix in a header with no ustar magic' ] as $what ) {
	file_put_contents( $tmpTar, gzencode( $hostile[$what]. str_repeat( "\0", 1024 ) ) );
	$readers[$what] = \Nino\Backup::refusal( $tmpTar );
}
file_put_contents( $tmpTar, gzencode( $good. $tarEntry( 'templates/crm-portal/ok.tpl', 'ok' ). str_repeat( "\0", 1024 ) ) );
$readers['good'] = \Nino\Backup::refusal( $tmpTar );
unlink( $tmpTar );
$readerEntries = [];
foreach( [ 'a directory whose size hides index.php', 'a directory whose size hides a link', 'a directory whose size hides it behind a template', 'data after the end of the tar', 'a name prefix in a header with no ustar magic' ] as $what ) {
	file_put_contents( $tmpTar, gzencode( $hostile[$what]. str_repeat( "\0", 1024 ) ) );
	$named = 'untouched';
	$sentence = \Nino\Backup::refusal( $tmpTar, $named );
	$readerEntries[$what] = [ $named, $sentence ];
}
unlink( $tmpTar );
check( 'the header reader hands back the name of the entry it refuses, and the sentence is the same with and without it', array_filter( $readerEntries, static fn( array $one, string $what ): bool => $one[1] !== $readers[$what], ARRAY_FILTER_USE_BOTH ) === []
	&& $readerEntries['data after the end of the tar'][0] === 'untouched' && is_string( $readerEntries['a directory whose size hides index.php'][0] ) === true
	&& str_ends_with( (string) $readers['a directory whose size hides index.php'], ': '. $readerEntries['a directory whose size hides index.php'][0] ) === true );
check( 'the header reader alone refuses an entry hidden in the size of a directory, a link hidden there, data after the end of the tar and a name prefix that has no magic to go with it, and passes a good archive',
	count( array_filter( array_diff_key( $readers, [ 'good' => 1 ] ), 'is_string' ) ) === 5 && $readers['good'] === null );

$unpack = new ReflectionMethod( '\Nino\Modules\Backups\Admin', '_unpack' );
$unpackOf = static function( string $tar ) use ( $unpack ): array {
	// A name of its own each time: PharData keeps the tar it makes of a .tar.gz beside it
	$base		= sys_get_temp_dir(). '/ninotest-unpack-'. bin2hex( random_bytes( 6 ) );
	$staging = $base. '-staging';
	file_put_contents( $base. '.tar.gz', gzencode( $tar. str_repeat( "\0", 1024 ) ) );
	$result = $unpack->invoke( null, $base. '.tar.gz', $staging );
	$left = is_dir( $staging );
	\Nino\Filesystem::removeDir( $staging );
	array_map( 'unlink', glob( $base. '.*' ) ?: [] );
	return [ $result, $left ];
};
[ $stagedIndex ] = $unpackOf( $hostile['a directory whose size hides index.php'] );
[ $stagedEvil ] = $unpackOf( $hostile['a directory whose size hides templates/evil.php'] );
[ $stagedOk, $stagedLeft ] = $unpackOf( $good. $tarEntry( 'templates/crm-portal/ok.tpl', 'ok' ) );
check( 'the staged copy alone refuses what was really unpacked - a top-level entry outside the project\'s, a file below templates/ that is no template - with 422, and passes a good one',
	is_array( $stagedIndex ) === true && $stagedIndex[0] === 422 && is_array( $stagedEvil ) === true && $stagedEvil[0] === 422 && $stagedOk === true && $stagedLeft === true );

// A tree of its own for each case: one with a link in it is not removed by removeDir()
$stageRoot = sys_get_temp_dir(). '/ninotest-stage-'. bin2hex( random_bytes( 6 ) );
$stageN = 0;
$stageTree = static function( callable $make ) use ( $stageRoot, &$stageN ): string {
	$stage = $stageRoot. '/'. ++$stageN;
	mkdir( $stage. '/templates/crm-portal', 0755, true );
	file_put_contents( $stage. '/templates/crm-portal/ok.tpl', 'ok' );
	$make( $stage );
	return $stage;
};
// Asked as it was asked before the reader could name the entry: with the tree alone
$stageCase = static fn( callable $make ): ?string => \Nino\Backup::staged( $stageTree( $make ) );
// ...and with the parameter that takes the name
$stageNamed = static fn( callable $make, ?string &$entry ): ?string => \Nino\Backup::staged( $stageTree( $make ), $entry );
$fifo = function_exists( 'posix_mkfifo' ) === true;
check( 'the rule of the staged copy: a good tree passes; a link, a fifo, a top-level file or directory outside the project\'s, a file that is no template, a directory called x.tpl and a template in one are refused',
	$stageCase( static function( string $dir ): void {} ) === null
	&& $stageCase( static function( string $dir ): void { file_put_contents( $dir. '/config.php', '<?php return [];' ); mkdir( $dir. '/data/a', 0755, true ); file_put_contents( $dir. '/data/a/b.php', 'x' ); } ) === null
	&& is_string( $stageCase( static function( string $dir ): void { file_put_contents( $dir. '/index.php', 'x' ); } ) )
	&& is_string( $stageCase( static function( string $dir ): void { mkdir( $dir. '/app' ); } ) )
	&& is_string( $stageCase( static function( string $dir ): void { mkdir( $dir. '/templates/crm-portal/d.tpl' ); } ) )
	&& is_string( $stageCase( static function( string $dir ): void { file_put_contents( $dir. '/templates/crm-portal/evil.php', 'x' ); } ) )
	&& is_string( $stageCase( static function( string $dir ): void { @symlink( '/etc/hostname', $dir. '/templates/crm-portal/l.tpl' ); } ) )
	&& is_string( $stageCase( static function( string $dir ): void { @symlink( '/etc', $dir. '/text' ); } ) )
	&& ( $fifo === false || is_string( $stageCase( static function( string $dir ): void { posix_mkfifo( $dir. '/templates/f.tpl', 0600 ); } ) ) ) );

// The name that the readers hand back beside their sentence decides nothing: a tree answers the same sentence with and without it, and a sentence that is about an entry
// has that entry as printable ascii, cut, as the sentence holds it
$namedTop		= static function( string $dir ): void { file_put_contents( $dir. '/index.php', 'x' ); };
$namedOdd		= static function( string $dir ): void { file_put_contents( $dir. "/templates/crm-portal/ev<i>l\"%s[[x]]\x01.php", 'x' ); };
$namedLong	= static function( string $dir ): void { file_put_contents( $dir. '/templates/crm-portal/'. str_repeat( 'b', 90 ). '.php', 'x' ); };
$entryTop = $entryOdd = $entryLong = $entryGood = 'untouched';
$plainTop = $stageCase( $namedTop );
$plainOdd = $stageCase( $namedOdd );
$sayTop		= $stageNamed( $namedTop, $entryTop );
$sayOdd		= $stageNamed( $namedOdd, $entryOdd );
$sayLong	= $stageNamed( $namedLong, $entryLong );
$sayGood	= $stageNamed( static function( string $dir ): void {}, $entryGood );
check( 'the staged copy hands back the name of the entry it refuses beside its sentence: printable ascii, the sentence the same with and without it', is_string( $plainTop ) === true && is_string( $plainOdd ) === true && $sayTop === $plainTop && $sayOdd === $plainOdd
	&& $entryTop === 'index.php' && $entryOdd === 'templates/crm-portal/ev<i>l"%s[[x]]?.php' && str_ends_with( (string) $sayOdd, ': '. $entryOdd ) === true
	&& strlen( (string) $entryLong ) === 80 && str_starts_with( (string) $entryLong, 'templates/crm-portal/bbb' ) === true && str_ends_with( (string) $sayLong, ': '. $entryLong ) === true );
check( '...and leaves it as it was where nothing is refused', $sayGood === null && $entryGood === 'untouched' );
shell_exec( 'rm -rf '. escapeshellarg( $stageRoot ) );

// The recovery page has no way of its own: the same refusal, the line marked as failed
$id = date( 'Y-m-d' ). '-100199';
$writeTar( $id, $good. $tarEntry( 'templates/../x.tpl', 'x' ) );
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $id ], 'recovery/restore' );
check( 'the recovery page refuses it the same way, writes nothing and marks its line as failed', $status === 422 && is_file( $sandbox. '/x.tpl' ) === false
	&& file_get_contents( $pagesDir. '/crm-portal/list.tpl' ) === $listBefore && count( $logLines( 'recovery.php', 'Restore Backup '. $id, 'failed (422)' ) ) === 1 );
unlink( $nowDir. '/'. $id. '.php' );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );

// What this block wrote is taken away again
unlink( $nowDir. '/'. $folderId. '.php' );
unlink( $nowDir. '/'. $flatId. '.php' );
foreach( [ 'crm-portal', 'crm-mail' ] as $name )
	\Nino\Filesystem::removeDir( $pagesDir. '/'. $name );
if( $folderDirLink === true )
	unlink( $pagesDir. '/linked-folder' );

// What this block wrote is taken away again: the archives, the snapshots its
// restores made, the files and the directories
foreach( [ $pagesId, $otherId, $sameId, $noNoteId ] as $name )
	unlink( $nowDir. '/'. $name. '.php' );
foreach( array_diff( glob( $nowDir. '/pre-restore-*.php' ) ?: [], $snapshotsBefore ) as $name )
	unlink( $name );
foreach( [ $pagesDir. '/page-probe.tpl', $pagesDir. '/notes.txt', $assetsDir. '/probe.css', $assetsDir. '/nested/deep.css' ] as $name )
	unlink( $name );
if( $linked === true )
	unlink( $pagesDir. '/link.tpl' );
rmdir( $pagesDir. '/folder.tpl' );
rmdir( $assetsDir. '/nested' );
foreach( [ $pagesDir, $assetsDir ] as $name )
	if( ( scandir( $name ) ?: [] ) === [ '.', '..' ] )
		rmdir( $name );

// The restores below count the archives; theirs are the ones to count
foreach( $timedFiles() as $name )
	unlink( $nowDir. '/'. $name );
foreach( [ $keptDaily, $oldSnap ] as $name )
	unlink( $nowDir. '/'. $name. '.php' );

// In again after the last restore - before the corruption below, since the login
// writes the account record and the file the restore is to put back must stay the
// wiped one
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// Simulate config.php DATA corruption (not a syntax error) - eg. a wrecked user record -
// the scenario Restore exists for. A genuine syntax error is out of scope (see Admin.php docblock).
$beforeCorruption = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$corrupted = $beforeCorruption;
$corrupted['/nino/auth/user'] = [];
\Nino\Filesystem::putFileContent( $appData, '/config.php', $corrupted );
check( 'the simulated corruption actually wiped the user record', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/user'] === [] );

// What a restore leaves in the system's temp directory: tempnam() creates the
// file it names, and both the restore and its safety snapshot went on to work
// on that name plus a suffix - the file tempnam() made was never removed, two
// per restore, for the life of the server
$tempFiles	= static fn(): int => count( $ownTemp( [ 'restore' ] ) ) + count( $ownTemp( [ 'snapshot' ] ) );
$restoreLeft = [ $leave( 'ninorestore-'. $mark. '-Dead08' ), $leave( 'ninorestore-'. $mark. '-Dead08.tar.gz' ), $leave( 'ninosnapshot-'. $mark. '-Dead09' ) ];
$tempBefore	= $tempFiles() - count( $restoreLeft );

$csrfBefore = \Nino\Csrf::getToken( $appData );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $dates[0] ] );
check( 'a restore removes what an earlier one left in the temp directory', count( array_filter( $restoreLeft, 'file_exists' ) ) === 0 );
check( 'apiRestore reports success', ( $body['ok'] ?? false ) === true );
check( '...and ends the session of the account that ran it: no account on the request, no session values, a new csrf token, and the next action is 401 until the login', \Nino\Auth::getCurrentUser( $appData ) === false
	&& \Nino\Runtime::getSessionValue( $appData, './nino/auth/current' ) === null && \Nino\Runtime::getSessionValue( $appData, './nino/auth/token' ) === null
	&& \Nino\Csrf::getToken( $appData ) !== $csrfBefore && ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] )[0] === 401 );

$afterRestore = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'the wrecked user record is back after restore', isset( $afterRestore['/nino/auth/user']['admin@example.com'] ) === true );

$backupDir = $sandbox. '/private/.backups';
check( 'a pre-restore safety snapshot of the (corrupted) state was made first', count( glob( $backupDir. '/pre-restore-*.php' ) ?: [] ) === 1 );

/*	...and that snapshot is a way back out, which is what the panel's confirm
	text promises. It used to match nothing: not the list,
	not apiRestore(), not recovery.php - so "a wrong pick can itself be
	undone" was true of a file only ssh could reach. It is also the one
	archive nothing ever pruned, so every restore a project did stayed on
	disk as a full encrypted copy, for good	*/
$snapshotId = basename( ( glob( $backupDir. '/pre-restore-*.php' ) ?: [] )[0], '.php' );
check( 'the snapshot is offered, after the dated backups rather than among them', in_array( $snapshotId, \Nino\Modules\Backups\Admin::dates( $appData ), true ) === true
	&& array_key_last( \Nino\Modules\Backups\Admin::dates( $appData ) ) === array_search( $snapshotId, \Nino\Modules\Backups\Admin::dates( $appData ), true ) );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$snapshotId = sysFreeSecond( $appData, 'snapshot' )[$snapshotId] ?? $snapshotId;
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $snapshotId ] );
check( 'restoring it undoes the restore', ( $body['ok'] ?? false ) === true
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/user']['admin@example.com'] ) === false );

// Undoing wrote one of its own, so there are two now - and the bound is what
// keeps that from growing with every restore the project ever does
for( $i = 0; $i < 4; $i++ ) {
	touch( $backupDir. '/pre-restore-2020-01-0'. $i. '-120000.php' );
}
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$snapshotId = sysFreeSecond( $appData, 'snapshot' )[$snapshotId] ?? $snapshotId;
ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $snapshotId ] );
check( 'a restore keeps the newest three snapshots and drops the rest', count( glob( $backupDir. '/pre-restore-*.php' ) ?: [] ) === 3 );

check( 'three restores left nothing behind in the temp directory - neither their own file nor the snapshot\'s', $tempFiles() === $tempBefore );

// The restore writes to disk behind the filesystem. What a page of the same request has made of the text files - the fills of a language and the list of
// the languages that have a file, once per request - goes with the cache of the filesystem, so that the next fill is the text the archive put back
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/restore/probe/text]]' => 'in the archive' ] );
file_put_contents( \Nino\Filesystem::path( $appData, '/text' ). '/ja_JP.php', '<?php return [];' );
[ , $textArchive ] = $nowCall( $appData );
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/restore/probe/text]]' => 'written after the archive' ] );
$restoreSeen = \Nino\Html::getFills( $appData )['[[/restore/probe/text]]'] ?? null;
unlink( \Nino\Filesystem::path( $appData, '/text' ). '/ja_JP.php' );
unset( $appData['./nino/locales/text'] );
$restoreListed = \Nino\Locales::getTextLocales( $appData );
sysFreeSecond( $appData, 'snapshot' );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $textArchive['id'] ?? '' ] );
check( 'a restore is seen by the fills of its own request: the text the archive put back, not the one a page made of the file before', ( $body['ok'] ?? false ) === true && $restoreSeen === 'written after the archive'
	&& ( \Nino\Html::getFills( $appData )['[[/restore/probe/text]]'] ?? null ) === 'in the archive' );
check( '...and by the list of the languages that have a file, which is as long as the directory is: the file of a language the archive holds is back', in_array( 'ja_JP', $restoreListed, true ) === false && in_array( 'ja_JP', \Nino\Locales::getTextLocales( $appData ), true ) === true );
unlink( \Nino\Filesystem::path( $appData, '/text' ). '/ja_JP.php' );
unset( $appData['./nino/locales/text'] );

/*	An archive that decrypts but is not one: a backup file somebody truncated
	or replaced, encrypted with the project's own key so that it passes the
	one check before unpacking. PharData threw out of restore(), which the
	panel answered as a 500 with nothing said - and the staging directory and
	the archive it had written stayed in the temp directory as well. Through
	a try/catch so the old answer is a failed check rather than the end of
	this suite	*/
$backupKey = base64_decode( substr( (string) file_get_contents( $sandbox. '/private/.auth/backup-key.php' ), strlen( "<?php http_response_code(403); exit; return '" ), -strlen( "';\n" ) ), true );
file_put_contents( $backupDir. '/2020-01-01.php', ninoSealed( 'this is not a tar.gz', (string) $backupKey ) );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$garbageRequest = [];
$garbageOutcome = ( static function() use ( &$appData, &$garbageRequest ): string {
	try {
		[ , , $garbageRequest ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2020-01-01' ] );
		return 'answered';
	}
	catch( \Throwable $e ) {
		return $e::class;
	}
} )();

check( 'a backup that opens and is no gzip is answered, not thrown: 422 and the code of a file that is no backup', $garbageOutcome === 'answered' && $garbageRequest['/nino/http/response']['statusCode'] === 422
	&& ( $garbageRequest['/nino/http/response']['body']['code'] ?? '' ) === 'backups_upload_format' );

/*	And one that is gzip and no tar: it passes the checks that come before the unpacking, and the unpacking says so	*/
file_put_contents( $backupDir. '/2020-01-01.php', ninoSealed( gzencode( 'this is no tar either, though it is gzip' ), (string) $backupKey ) );
[ $untarStatus, $untarBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2020-01-01' ] );
check( 'a gzip that is no tar is answered with a 500 that says it could not be unpacked, and no path', $untarStatus === 500 && str_contains( (string) ( $untarBody['error'] ?? '' ), 'could not be unpacked' ) === true && str_contains( (string) ( $untarBody['error'] ?? '' ), sys_get_temp_dir() ) === false );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( '...and leaves nothing behind either - the staging directory included', $tempFiles() === $tempBefore );

unlink( $backupDir. '/2020-01-01.php' );

/*	config.php is the one file every request reads at boot, and a restore
	replaces it. Written in place, a request booting mid-write read a
	half-written file - an include of a truncated var_export either fatals or
	returns something that is not an array, and AppData::init() answers that
	with "config.php exists but did not return an array" for everybody until
	the write finished. Written beside it and renamed over it, under the lock
	every other writer of that file takes, a reader sees one file or the
	other. Three things, each measured on the files rather than read off the
	source: the file that stands there afterwards is another file (a new
	inode, nothing temporary left beside it), the file does not change while
	somebody else holds the lock, and the module callback below runs with
	the extracted backup in hand	*/
// A source that is read-only is staged writable: the module that merges into the staged copy writes to it
$readOnly = $sandbox. '/private/data/forms.readonly.php';
file_put_contents( $readOnly, '<?php return [];' );
chmod( $readOnly, 0444 );
sysFreeSecond( $appData, 'manual' );
$readOnlyId = \Nino\Modules\Backups::now( $appData );
$stagedMode = null;
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function( array &$appData, array &$args ) use ( &$stagedMode ): void {
	$staged = (string) ( $args['staging'] ?? '' ). '/data/forms.readonly.php';
	if( is_file( $staged ) === true )
		$stagedMode = fileperms( $staged ) & 0777;
} );
sysFreeSecond( $appData, 'snapshot' );
[ $roStatus ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $readOnlyId ] );
check( 'a source that is read-only is staged by a restore with a mode its owner can write', $roStatus === 200 && $stagedMode !== null && ( $stagedMode & 0200 ) !== 0 );
chmod( $readOnly, 0644 );
unlink( $readOnly );
unlink( $nowDir. '/'. $readOnlyId. '.php' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

$restoreSeen = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function( array &$appData, array &$args ) use ( &$restoreSeen ): void {
	// The first restore is the one under test; the lock experiment below
	// runs the write step once more, with an archive of one file
	if( $restoreSeen !== [] )
		return;
	$staging = (string) ( $args['staging'] ?? '' );
	$restoreSeen = [
		'dataDir'		=> $args['dataDir'] ?? null,
		'staged'		=> $staging !== '' && is_dir( $staging ) ? count( glob( $staging. '/*' ) ?: [] ) : 0,
	];
} );

$configFile		= \Nino\Filesystem::getConfigPath( $appData ). '/config.php';
$inodeBefore	= fileinode( $configFile );

// Back to the state the checks below read
sysFreeSecond( $appData, 'snapshot' );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $dates[0] ] );
clearstatcache();

check( 'a restore replaces config.php with another file rather than writing into it, and leaves nothing temporary beside it',
	( $body['ok'] ?? false ) === true
	&& fileinode( $configFile ) !== $inodeBefore
	&& glob( $configFile. '.*.tmp' ) === [] );

/*	The lock. Held from a child process, because flock() is per handle and a
	lock this process already holds is re-entered rather than waited for (see
	Filesystem::lockFile()); the child watches config.php's inode for the
	0.6 s it holds the lock and says afterwards whether the file
	changed under it. Driven at the write step itself - _restoreFrom(), with
	an archive of one file - because the safety snapshot a whole restore
	takes first waits for the same lock on its own account, and would hide a
	write step that does not. The lock file's name is what lockFile()
	derives it from	*/
$lockKey		= (string) ( new ReflectionMethod( '\Nino\Filesystem', '_canonicalPath' ) )->invokeArgs( null, [ &$appData, '/config.php' ] );
$lockPath		= \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( $lockKey ). '.lock';
\Nino\Filesystem::lockFile( $appData, '/config.php' );
\Nino\Filesystem::unlockFile( $appData, '/config.php' );

$configBefore	= \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$configMarked	= $configBefore + [ '/nino/restore/marker' => 'written after the lock was released' ];
$archiveBase	= sys_get_temp_dir(). '/ninotest-lock-'. bin2hex( random_bytes( 6 ) );
$archive			= new PharData( $archiveBase. '.tar' );
$archive->addFromString( 'config.php', "<?php\nreturn ". var_export( $configMarked, true ). ";\n" );
$archive->compress( Phar::GZ );
unset( $archive );
$gz = (string) file_get_contents( $archiveBase. '.tar.gz' );
@unlink( $archiveBase. '.tar' );
@unlink( $archiveBase. '.tar.gz' );

$watcher = 'set_error_handler( function() { return true; } ); $lock = fopen( $argv[1], "c" ); flock( $lock, LOCK_EX ); $was = fileinode( $argv[2] ); $changed = false; echo "held\n";'
	. ' for( $i = 0; $i < 30; $i++ ) { usleep( 20000 ); clearstatcache( true, $argv[2] ); if( fileinode( $argv[2] ) !== $was ) $changed = true; }'
	. ' flock( $lock, LOCK_UN ); echo $changed === true ? "changed\n" : "unchanged\n";';
$holder = proc_open( [ PHP_BINARY, '-r', $watcher, $lockPath, $configFile ], [ 1 => [ 'pipe', 'w' ] ], $holderPipes );
$held		= is_resource( $holder ) === true && trim( (string) fgets( $holderPipes[1] ) ) === 'held';

$tmpBase	= (string) tempnam( sys_get_temp_dir(), 'ninotest' );
$tmpGz		= $tmpBase. '.tar.gz';
$staging	= sys_get_temp_dir(). '/ninotest-staging-'. bin2hex( random_bytes( 6 ) );
$written	= ( new ReflectionMethod( '\Nino\Modules\Backups\Admin', '_restoreFrom' ) )->invokeArgs( null, [ &$appData, $gz, $tmpGz, $staging ] );
$underLock = is_resource( $holder ) === true ? trim( (string) stream_get_contents( $holderPipes[1] ) ) : '';
if( is_resource( $holder ) === true ) { fclose( $holderPipes[1] ); proc_close( $holder ); }
@unlink( $tmpBase );
@unlink( $tmpGz );
if( is_dir( $staging ) === true )
	\Nino\Filesystem::removeDir( $staging );
clearstatcache();

check( '...and under the lock every other writer of that file takes: while another process holds it the file does not change, and once the lock is gone the restored file is what stands there',
	$held === true && $written === true && $underLock === 'unchanged'
	&& ( ( include $configFile )['/nino/restore/marker'] ?? null ) === 'written after the lock was released' );

// The marker was the experiment's, not the project's
\Nino\Filesystem::putFileContent( $appData, '/config.php', $configBefore );

// And the restored file is the one a reader gets afterwards - the check
// above is about how it is written, this one that it was
check( 'the restored config.php is a readable array', is_array( ( static function() use ( $appData ): mixed {
	return include \Nino\Filesystem::getConfigPath( $appData ). '/config.php';
} )() ) === true );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2020-01-01' ] );
check( 'restoring a date with no matching backup 404s', $status === 404 );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => 'not-a-date' ] );
check( 'restoring a malformed date is rejected before touching the filesystem', $status === 400 );

/*	An archive made on request is one to restore like any other, and it holds
	the state of its own moment: the daily one the state before the day's work
	- which is what a click in the afternoon must not have replaced	*/
$stateKey = '/nino/restore/state';
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ $stateKey => 'afternoon' ] + \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) );
$afternoonId = \Nino\Modules\Backups::now( $appData );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ $stateKey => 'evening' ] + \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) );

sysFreeSecond( $appData, 'snapshot' );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $afternoonId ] );
check( 'restoring an archive made on request gives the state of that moment', ( $body['ok'] ?? false ) === true
	&& ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )[$stateKey] ?? null ) === 'afternoon' );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
sysFreeSecond( $appData, 'snapshot' );
[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $today ] );
check( '...and the daily archive of today still gives the state before it', ( $body['ok'] ?? false ) === true
	&& array_key_exists( $stateKey, \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) ) === false );
unlink( $backupDir. '/'. $afternoonId. '.php' );

// The last restore of this block signed the account out, and what follows acts as it
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

echo "\n";


// --- Restore - a module merges its own files through the callback ----------

echo "Restore - a module merges its own data files through /nino/admin/restore\n";

// Restore itself carries no knowledge of any module's data: a module that
// keeps files under data/ registers '/nino/admin/restore' in its init() and
// merges its own (the Newsletter feature in dapeio/nino-features is the
// reference, tested in its own suite), so a project without the module has
// nothing to merge and Restore has nothing to know. What it hands every
// callback is the live data directory and the directory the backup was
// extracted to - the one registered before the restore above saw both
check( 'Restore hands the module callback the live data directory and the extracted backup',
	( $restoreSeen['dataDir'] ?? null ) === \Nino\Filesystem::path( $appData, '/data' )
	&& ( $restoreSeen['staged'] ?? 0 ) > 0 );

echo "\n";


// --- Backup/Restore with config.php outside the project root --------------

echo "Backup/Restore - config.php resolves via configPath, not root (NINO_CONFIG_DIR)\n";

$outSandbox 	= sys_get_temp_dir(). '/nino-dev-smoke-outofweb-'. bin2hex( random_bytes( 6 ) );
$outConfigDir = $outSandbox. '/secret-config';

mkdir( $outSandbox. '/_admin', 0777, true );
mkdir( $outSandbox. '/_admin', 0777, true );
mkdir( $outConfigDir, 0777, true );

$outAppData = [ './nino/uid' => $outSandbox ];
\Nino\AppData::prepare( $outAppData );
$outAppData['./nino/filesystem/path']			= $outSandbox;
$outAppData['./nino/filesystem/configpath']	= $outConfigDir; // simulates NINO_CONFIG_DIR
$outAppData['./nino/filesystem/contentpath']	= $outSandbox. '/private';
$outAppData['./nino/filesystem/publicpath']	= $outSandbox. '/public';
$outAppData['/nino/dir']										= '';
$outAppData['/nino/locales/native']				= 'de_DE';
$outAppData['/nino/locales/available']			= [ 'de_DE' ];
$outAppData['/nino/auth/maxtries']					= 5;
$outAppData['/nino/auth/cooldown']					= 3600;

\Nino\Filesystem::putFileContent( $outAppData, '/config.php', [
	'/nino/error/log'					=> false,
	'/nino/error/display'			=> true,
	'/nino/locales/native'		=> 'de_DE',
	'/nino/locales/available'	=> [ 'de_DE' ],
	'/nino/html/assets'				=> [],
	'/nino/http/routes'				=> [],
] );

check( 'config.php was written under configPath, not under the project root', is_file( $outConfigDir. '/config.php' ) === true && is_file( $outSandbox. '/config.php' ) === false );

ninoUser( $outAppData, 'admin@example.com' );

$outGuard = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Admin\Admin::guard( $outAppData, $outGuard ); // bootstraps + creates today's backup as a side effect

$outBackupDir = $outSandbox. '/private/.backups';
$outToday 		= $outBackupDir. '/'. date( 'Y-m-d' ). '.php';

check( 'a backup was created for the out-of-webroot setup', is_file( $outToday ) === true );

$outKey 		= base64_decode( $outAppData['/nino/backup/key'] );
$outGz 			= ninoUnsealed( (string) file_get_contents( $outToday ), $outKey );

$outTmpGz 		= $outSandbox. '/verify.tar.gz';
$outExtractDir = $outSandbox. '/verify-extracted';
file_put_contents( $outTmpGz, $outGz );
mkdir( $outExtractDir );
( new \PharData( $outTmpGz ) )->extractTo( $outExtractDir );

check( 'the out-of-webroot config.php made it into the backup archive', is_file( $outExtractDir. '/config.php' ) === true );

// Corrupt config.php (still under configPath) and restore it
$outCorrupted = \Nino\Filesystem::getFileContent( $outAppData, '/config.php', [] );
$outCorrupted['/nino/auth/user'] = [];
\Nino\Filesystem::putFileContent( $outAppData, '/config.php', $outCorrupted );

// Dev's own session gate, not Auth's - same shortcut the rest of this file
// uses instead of driving the (placeholder-hashed) real login flow
\Nino\Runtime::setSessionValue( $outAppData, './nino/admin/authed', true );

[ , $body ] = ninoCall( $outAppData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => date( 'Y-m-d' ) ] );
check( 'apiRestore succeeds for the out-of-webroot setup', ( $body['ok'] ?? false ) === true );

$outAfterRestore = \Nino\Filesystem::getFileContent( $outAppData, '/config.php', [] );
check( 'the restored config.php landed back under configPath, with the user record restored', isset( $outAfterRestore['/nino/auth/user']['admin@example.com'] ) === true );
check( 'restore did not leak a stray config.php copy into the webroot root', is_file( $outSandbox. '/config.php' ) === false );

\Nino\Filesystem::removeDir( $outSandbox );

echo "\n";


// --- Dev\Config ---------------------------------------------------------

echo "Config - soft-value json editor\n";

/**
 *	Dispatch one action directly against a Dev\* module class
 *
 *	@param		array 		&$appData
 *	@param		string		$class				eg. "\Nino\Modules\Config\Admin"
 *	@param		string		$method				eg. "apiList"
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body, request ]
 */
function callDev( array &$appData, string $class, string $method, array $data = [] ): array {
	return ninoCall( $appData, [ $class, $method ], $data );
}

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiList' );
check( 'apiList succeeds', $status === 200 );
check( 'apiList returns the field schema in render order', array_column( $body['fields'], 'key' ) === [
	'/nino/mode',
	'/nino/error/log', '/nino/error/display', '/nino/session/force-secure-cookie', '/nino/http/proxies', '/nino/mail/cap',
	'/nino/admin/backups', '/nino/admin/backups-daily', '/nino/admin/backups-manual', '/nino/admin/logs',
	'/nino/cache/status', '/nino/cache/ttl', '/nino/cache/blacklist',
] );
check( 'every field carries the type its editor renders from', array_column( $body['fields'], 'type' ) === [
	'select', 'bool', 'bool', 'bool', 'lines', 'int', 'bool', 'int', 'int', 'bool', 'bool', 'int', 'lines',
] );
check( 'apiList returns the group headings, the mode before the rest', array_keys( $body['groups'] ) === [ 'mode', 'diagnostics', 'editor', 'cache' ] );
check( 'every field belongs to a declared group', array_diff( array_unique( array_column( $body['fields'], 'group' ) ), array_keys( $body['groups'] ) ) === [] );

$byKey = array_column( $body['fields'], null, 'key' );
check( 'a stored value comes back typed, not as json text', $byKey['/nino/error/display']['value'] === true );
check( 'an int comes back as an int', $byKey['/nino/cache/ttl']['value'] === 3600 );
check( 'the number of archives kept, daily and by hand, are int fields of the editor group from 1 to 30 that report the default three', array_reduce( [ '/nino/admin/backups-daily', '/nino/admin/backups-manual' ], static fn( bool $ok, string $key ): bool => $ok && $byKey[$key]['type'] === 'int' && $byKey[$key]['group'] === 'editor' && $byKey[$key]['min'] === 1 && $byKey[$key]['max'] === 30 && $byKey[$key]['value'] === 3, true ) );
check( 'an int field carries the bounds its editor and apiSave share', $byKey['/nino/cache/ttl']['min'] === 10 && $byKey['/nino/cache/ttl']['max'] === 2592000 );
check( 'the mail cap is an int field of the diagnostics group, bounded 0 to 1000, in calls per hour', $byKey['/nino/mail/cap']['group'] === 'diagnostics'
	&& $byKey['/nino/mail/cap']['min'] === 0 && $byKey['/nino/mail/cap']['max'] === 1000 && $byKey['/nino/mail/cap']['unit'] === 'per-hour' );
check( '...and a key absent from config.php reports its default, the 5 the mail cap runs with', $byKey['/nino/mail/cap']['value'] === 5 && $byKey['/nino/mail/cap']['value'] === \Nino\AppData::DEFAULTS['/nino/mail/cap'] );

// A missing key must report the same default the runtime itself applies, or the
// form shows a value the site is not actually running with
check( 'a key absent from config.php reports the runtime default', $byKey['/nino/admin/backups']['value'] === true );
check( 'the mode of a config.php that does not name one is production, and the field offers both modes, each with the fill key of its word', $byKey['/nino/mode']['value'] === 'production'
	&& array_column( $byKey['/nino/mode']['options'], 'value' ) === [ 'production', 'development' ]
	&& array_filter( array_column( $byKey['/nino/mode']['options'], 'label' ), static fn( string $label ): bool => str_starts_with( $label, '/_admin/config/option/' ) === false ) === [] );

echo "\n";
echo "Language - the site's languages, and the Translations tab beside them\n";

[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiList' );
check( 'apiList returns the two locale settings and the stored native language', $status === 200 && array_column( $body['fields'], 'key' ) === [ '/nino/locales/available', '/nino/locales/native' ] && $body['fields'][1]['value'] === 'de_DE' && $body['intro'] !== '' );

// The locale inventory is the union of what config.php lists and what has a
// text file on disk - a translated language that is merely switched off should
// be one checkbox away from being back on, and a configured language without a
// text file has none of its own: its pages show the native language's texts and
// it is in neither the Text panel nor the Translations tab
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/a]]' => 'a', '[[/b]]' => 'b' ] );
\Nino\Filesystem::putFileContent( $appData, '/text/fr_FR.php', [ '[[/a]]' => 'a' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiList' );
$inventory = array_column( $body['locales'], null, 'code' );
check( 'the inventory lists a configured locale', isset( $inventory['de_DE'] ) === true && $inventory['de_DE']['active'] === true );
check( 'the inventory also lists a translated but unconfigured locale', isset( $inventory['fr_FR'] ) === true && $inventory['fr_FR']['active'] === false );
check( 'a locale with a text file reports its key count', $inventory['de_DE']['hasText'] === true && $inventory['de_DE']['keys'] === 2 );
check( 'a configured locale without a text file is flagged as such', $inventory['en_US']['hasText'] === false && $inventory['en_US']['active'] === true );
check( 'a known locale gets a readable name', $inventory['de_DE']['name'] === 'German (Germany)' );

// The name the site's language switch shows is another one, the language's own: the kernel's table, for the codes this panel names
$endonyms 		= \Nino\Locales::ENDONYMS;
$panelCodes 	= array_keys( ( new ReflectionClassConstant( \Nino\Modules\Language\Admin::class, 'LOCALE_NAMES' ) )->getValue() );
$endonymCodes = array_keys( $endonyms );
sort( $panelCodes ); sort( $endonymCodes );
check( 'the table of the languages\' own names has a language id for each name, a name that is a text of its own and no two languages with the same one', $endonyms !== []
	&& array_filter( array_keys( $endonyms ), static fn( string $code ): bool => preg_match( \Nino\Locales::PATTERN, $code ) !== 1 ) === []
	&& array_filter( $endonyms, static fn( string $name, string $code ): bool => $name === '' || $name !== trim( $name ) || $name === $code, ARRAY_FILTER_USE_BOTH ) === []
	&& count( array_unique( $endonyms ) ) === count( $endonyms ) );
check( '...and it names the languages this panel names, no more and no fewer', $endonymCodes === $panelCodes );
check( '...and the languages added below are two it knows and one it does not', isset( $endonyms['it_IT'], $endonyms['fr_FR'] ) === true && isset( $endonyms['pt_BR'] ) === false );

// --- apiAddLocale -------------------------------------------------------
//
// Adding a language used to leave a configured locale with no text file of its
// own, one that is in neither the Text panel nor the Translations tab and whose
// pages show the native language's texts. Text::saveBatch() cannot bootstrap
// one either - it validates against keys that already exist.

[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'it_IT' ] );
check( 'apiAddLocale creates a text file for a new language', $status === 200 && ( $body['created'] ?? null ) === true );
check( '...copying the key count of the native language', ( $body['keys'] ?? 0 ) === 2 && ( $body['from'] ?? '' ) === 'de_DE' );
check( '...and answering the name it has in global.php, which the workbench names the language by from then on', ( $body['name'] ?? null ) === $endonyms['it_IT'] );
check( '...and names the language, in its own tongue, in global.php: /_nino/locale/<code>/name is the system\'s to write, no editor creates it', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/it_IT/name]]'] ?? null ) === $endonyms['it_IT'] );

$skeleton = \Nino\Filesystem::getFileContent( $appData, '/text/it_IT.php', false );
check( '...the file really is on disk', is_array( $skeleton ) === true );
check( '...with exactly the native language\'s keys, in its order', array_keys( $skeleton ) === array_keys( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) ) );
check( '...and every value empty, so an untranslated key reads as untranslated', array_values( array_unique( $skeleton ) ) === [ '' ] );

// The new language is a translation skeleton, not yet a language of the site -
// activating it is the form's Save, together with the native language it has
// to agree with
$afterAdd = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'apiAddLocale does not activate the language on its own', in_array( 'it_IT', $afterAdd['/nino/locales/available'] ?? [], true ) === false );

[ , $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiList' );
$inventoryAfterAdd = array_column( $body['locales'], null, 'code' );
check( '...but the inventory now offers it as a translated, inactive language', ( $inventoryAfterAdd['it_IT']['hasText'] ?? null ) === true && ( $inventoryAfterAdd['it_IT']['active'] ?? null ) === false );

// Reachable from a button, so it must never be one click away from emptying a
// finished translation
\Nino\Filesystem::putFileContent( $appData, '/text/it_IT.php', [ '[[/a]]' => 'tradotto', '[[/b]]' => 'anche' ] );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/_nino/locale/it_IT/name]]'] = 'Lingua italiana';
	return $global;
} );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'it_IT' ] );
check( 'apiAddLocale refuses to overwrite an existing translation', $status === 200 && ( $body['created'] ?? null ) === false && ( $body['name'] ?? null ) === 'Lingua italiana' );
check( '...and keeps the name an editor gave the language since', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/it_IT/name]]'] ?? null ) === 'Lingua italiana' );
// A file made by hand or imported has no name: the existing file's answer adds it, and nothing else
\Nino\Filesystem::putFileContent( $appData, '/text/fr_FR.php', [ '[[/a]]' => 'traduit' ] );
check( 'a hand-made language file has no name to begin with', isset( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/fr_FR/name]]'] ) === false );
[ $handStatus, $handBody ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'fr_FR' ] );
check( '...so apiAddLocale names its language when it answers "exists", the one thing it adds - and in its own tongue', $handStatus === 200 && ( $handBody['created'] ?? null ) === false
	&& ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/fr_FR/name]]'] ?? null ) === $endonyms['fr_FR'] && \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] ) === [ '[[/a]]' => 'traduit' ] );
unlink( \Nino\Filesystem::path( $appData, '/text/fr_FR.php' ) );
// A name somebody already wrote - the installer's, or an editor's - is left alone
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/_nino/locale/es_ES/name]]'] = 'Español';
	return $global;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'es_ES' ] );
check( 'a language that has a name already keeps it when its file is created', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/es_ES/name]]'] ?? null ) === 'Español' );
unlink( \Nino\Filesystem::path( $appData, '/text/es_ES.php' ) );
check( '...reporting what that file actually holds', ( $body['keys'] ?? 0 ) === 2 );
check( '...and leaving its values untouched', \Nino\Filesystem::getFileContent( $appData, '/text/it_IT.php', [] )['[[/a]]'] === 'tradotto' );

// The tag of the pages of a language: the one text of the skeleton that is not empty - the language subtag of the new language - where the native
// language has the key; no key is made up where it has not
$tagKey = '[[/project/website/html/lang]]';
check( 'a skeleton made where the native language has no key for the tag of its pages has none', isset( \Nino\Filesystem::getFileContent( $appData, '/text/it_IT.php', [] )[$tagKey] ) === false );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ $tagKey => 'de' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'pt_BR' ] );
$tagSkeleton = \Nino\Filesystem::getFileContent( $appData, '/text/pt_BR.php', [] );
check( 'the skeleton of a language says the language subtag in the key of the tag of its pages, not the native one\'s and not a tag of both parts, and every other text of it is empty', $status === 200 && ( $tagSkeleton[$tagKey] ?? null ) === 'pt'
	&& array_values( array_unique( array_diff_key( $tagSkeleton, [ $tagKey => 1 ] ) ) ) === [ '' ] );
check( 'a language the table of own names does not know is named by its code', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/locale/pt_BR/name]]'] ?? null ) === 'pt_BR' );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $texts ) use ( $tagKey ): array {
	unset( $texts[$tagKey] );
	return $texts;
} );
unlink( \Nino\Filesystem::path( $appData, '/text/pt_BR.php' ) );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	unset( $global['[[/_nino/locale/pt_BR/name]]'] );
	return $global;
} );

[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'notalocale' ] );
check( 'apiAddLocale rejects a malformed language id', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'de_DE' ] );
check( 'apiAddLocale answers the native language from its own existing file', $status === 200 );

// A locale whose native has nothing to copy from cannot produce a skeleton -
// better a clear refusal than an empty file that looks like one
$noNative = $appData;
$noNativeConfig = \Nino\Filesystem::getFileContent( $noNative, '/config.php', [] );
$noNativeConfig['/nino/locales/native'] = 'pt_PT';
\Nino\Filesystem::putFileContent( $noNative, '/config.php', $noNativeConfig );
[ $status, $body ] = callDev( $noNative, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'sv_SE' ] );
check( 'apiAddLocale refuses when the native language has no text file', $status === 400 && str_contains( (string) ( $body['error'] ?? '' ), 'pt_PT' ) === true );
check( '...and writes nothing', \Nino\Filesystem::fileExists( $noNative, '/text/sv_SE.php' ) === false );
$noNativeConfig['/nino/locales/native'] = 'de_DE';
\Nino\Filesystem::putFileContent( $appData, '/config.php', $noNativeConfig );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'nl_NL' ] );
check( 'apiAddLocale requires an authed _admin session', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// --- Config::apiSave ------------------------------------------------------

echo "\n";
echo "Config::apiSave and the Lockout tab's - typed writes into config.php\n";

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/error/display' => false ] ] );
check( 'apiSave accepts a bool', $status === 200 );
check( 'the saved bool lands in appData', $appData['/nino/error/display'] === false );

// A form posts strings; config.php has to receive the real types
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => '600', '/nino/admin/logs' => 'true' ] ] );
check( 'apiSave coerces a posted numeric string', $status === 200 && $appData['/nino/cache/ttl'] === 600 );
check( 'apiSave coerces a posted "true"', $appData['/nino/admin/logs'] === true );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => '5.5' ] ] );
check( 'apiSave rejects a non-integer rather than casting it', $status === 400 && $appData['/nino/cache/ttl'] === 600 );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => 1 ] ] );
check( 'apiSave rejects an int below its minimum', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => 999999999 ] ] );
check( 'apiSave rejects an int above its maximum', $status === 400 );

// The refusal says what it is in a way a client can word: the code of the type,
// the limits that belong in the sentence, and the field it was posted for
[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => 1 ] ] );
check( 'a refused int carries the code "int_range", its bounds as params and the field',
	$status === 400 && ( $body['code'] ?? '' ) === 'int_range' && is_int( $body['params'][0] ?? null ) === true && is_int( $body['params'][1] ?? null ) === true
	&& $body['params'][0] < $body['params'][1] && ( $body['field'] ?? '' ) === '/nino/cache/ttl'
	&& str_starts_with( (string) ( $body['error'] ?? '' ), '/nino/cache/ttl: expected a whole number between ' ) );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/error/log' => 'yes please' ] ] );
check( 'apiSave rejects a bool that is neither', $status === 400 );
check( '...with the code "bool" and the field', ( $body['code'] ?? '' ) === 'bool' && ( $body['field'] ?? '' ) === '/nino/error/log' && array_key_exists( 'params', $body ) === false );

/*	The proxy list decides which address every per-ip rule in the site counts
	a visitor as, so a line that is not an address at all is refused rather
	than stored: it would match nothing while the form reads as configured */
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/http/proxies' => "198.51.100.7\n10.0.0.0/8\n2001:db8::/32" ] ] );
check( 'apiSave takes addresses and cidr ranges as the proxy list', $status === 200 && $appData['/nino/http/proxies'] === [ '198.51.100.7', '10.0.0.0/8', '2001:db8::/32' ] );
check( '...and writes them to config.php', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/proxies'] === [ '198.51.100.7', '10.0.0.0/8', '2001:db8::/32' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/http/proxies' => 'cloudflare' ] ] );
check( 'apiSave refuses a proxy entry that is no address', $status === 400 && $appData['/nino/http/proxies'] === [ '198.51.100.7', '10.0.0.0/8', '2001:db8::/32' ] );
check( '...with the code "lines_ip" and the field', ( $body['code'] ?? '' ) === 'lines_ip' && ( $body['field'] ?? '' ) === '/nino/http/proxies' );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/http/proxies' => '10.0.0.0/64' ] ] );
check( '...and a cidr prefix the address it belongs to cannot have', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/http/proxies' => '' ] ] );
check( 'an emptied proxy list saves as the empty list that trusts nothing', $status === 200 && $appData['/nino/http/proxies'] === [] );

// The mail cap: a count of calls an hour, 0 for none
foreach( [ 0, 50 ] as $capValue ) {
	[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mail/cap' => $capValue ] ] );
	check( "apiSave writes the mail cap $capValue as an int", $status === 200 && $appData['/nino/mail/cap'] === $capValue
		&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/mail/cap'] === $capValue );
}
foreach( [ -1, 1001, '5.5', 'many' ] as $capValue ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mail/cap' => $capValue ] ] );
	check( 'apiSave refuses the mail cap '. var_export( $capValue, true ). ' and leaves the 50', $status === 400 && ( $body['field'] ?? '' ) === '/nino/mail/cap' && $appData['/nino/mail/cap'] === 50 );
}
foreach( [ '/nino/admin/backups-daily', '/nino/admin/backups-manual' ] as $keepKey ) {
	foreach( [ 0, 31, '2.5', 'many' ] as $keepValue ) {
		[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ $keepKey => $keepValue ] ] );
		check( "apiSave refuses $keepKey as ". var_export( $keepValue, true ), $status === 400 && ( $body['field'] ?? '' ) === $keepKey );
	}
	[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ $keepKey => 7 ] ] );
	check( "apiSave writes $keepKey as an int", $status === 200 && $appData[$keepKey] === 7 && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )[$keepKey] === 7 );
}
foreach( [ 'en_US', 'de_DE' ] as $keepLocale ) {
	$keepText = include __DIR__. '/../_admin/Nino/Modules/Config/text/'. $keepLocale. '.php';
	check( "both numbers of kept archives have their label and hint in $keepLocale", array_reduce( [ 'label/backupsdaily', 'hint/backupsdaily', 'label/backupsmanual', 'hint/backupsmanual', 'hint/backupson' ], static fn( bool $ok, string $key ): bool => $ok && trim( (string) ( $keepText['[[/_admin/config/'. $key. ']]'] ?? '' ) ) !== '', true ) );
}
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mail/cap' => '1000' ] ] );
check( 'apiSave takes the upper bound 1000 from a posted string', $status === 200 && $appData['/nino/mail/cap'] === 1000 );

// Label and hint in both interface languages, and the unit the field names
foreach( [ 'en_US', 'de_DE' ] as $locale ) {
	$configText = require dirname( __DIR__ ). '/_admin/Nino/Modules/Config/text/'. $locale. '.php';
	$commonText = require dirname( __DIR__ ). '/_admin/text/'. $locale. '.php';
	check( "the mail cap has its label, its hint and its unit in $locale", trim( (string) ( $configText['[[/_admin/config/label/mailcap]]'] ?? '' ) ) !== ''
		&& trim( (string) ( $configText['[[/_admin/config/hint/mailcap]]'] ?? '' ) ) !== '' && trim( (string) ( $commonText['[[/_admin/common/unit/per-hour]]'] ?? '' ) ) !== '' );
}

// Nothing is written until every field validates, so one bad value cannot leave
// half a form saved
$beforePartial = $appData['/nino/error/display'];
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/error/display' => true, '/nino/cache/ttl' => 'nope' ] ] );
check( 'a rejected field leaves the valid ones in the same request unwritten', $status === 400 && $appData['/nino/error/display'] === $beforePartial );

/*	The mode. Switching it writes the four keys a site in that mode wants,
	over what the form sent for them; saving the mode as it is writes what
	the form sent and nothing else */
$modeKeys = [ '/nino/error/display', '/nino/error/log', '/nino/cache/status', '/nino/cache/ttl' ];
$modeStored = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );

callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/admin/logs' => false ] ] );
$formSent = [ '/nino/error/display' => false, '/nino/error/log' => false, '/nino/cache/status' => true, '/nino/cache/ttl' => '7200' ];

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mode' => 'development' ] + $formSent ] );
$written = $modeStored();
check( 'saving the mode development answers with the mode held now', $status === 200 && ( $body['mode'] ?? '' ) === 'development' && $written['/nino/mode'] === 'development' );
check( '...and writes the four keys of that mode into config.php, with the types it needs, though the form sent others for them',
	$written['/nino/error/display'] === true && $written['/nino/error/log'] === true && $written['/nino/cache/status'] === false && $written['/nino/cache/ttl'] === 60
	&& $appData['/nino/error/display'] === true && $appData['/nino/cache/ttl'] === 60 );
check( '...and names all five as saved', $status === 200 && array_diff( array_merge( $modeKeys, [ '/nino/mode' ] ), $body['saved'] ?? [] ) === [] );
check( '...and leaves what a switch has no business with: the audit trail stays as it was', $written['/nino/admin/logs'] === false );

[ , $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiList' );
$byKey = array_column( $body['fields'], null, 'key' );
check( 'the form read again shows the mode and the four values the switch wrote', $byKey['/nino/mode']['value'] === 'development' && $byKey['/nino/error/display']['value'] === true && $byKey['/nino/cache/status']['value'] === false && $byKey['/nino/cache/ttl']['value'] === 60 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mode' => 'development', '/nino/error/display' => false, '/nino/cache/ttl' => '900' ] ] );
$written = $modeStored();
check( 'saving the mode as it is writes what the form sent and does not write the mode\'s four keys again', $status === 200 && ( $body['mode'] ?? '' ) === 'development'
	&& $written['/nino/error/display'] === false && $written['/nino/cache/ttl'] === 900 && $written['/nino/cache/status'] === false && $written['/nino/mode'] === 'development' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => '1200' ] ] );
check( 'a form that does not send the mode leaves it alone, and the answer still names it', $status === 200 && ( $body['mode'] ?? '' ) === 'development' && $modeStored()['/nino/mode'] === 'development' && $modeStored()['/nino/cache/ttl'] === 1200 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mode' => 'production', '/nino/error/display' => true, '/nino/cache/status' => false, '/nino/cache/ttl' => '120' ] ] );
$written = $modeStored();
check( 'switching back to production writes its four keys again, over the form\'s', $status === 200 && ( $body['mode'] ?? '' ) === 'production' && $written['/nino/mode'] === 'production'
	&& $written['/nino/error/display'] === false && $written['/nino/error/log'] === true && $written['/nino/cache/status'] === true && $written['/nino/cache/ttl'] === 3600 );

// Refused whole: config.php is as it was, the valid fields of the same request included
$beforeRefusal = $modeStored();
foreach( [ 'staging', '', 'Development', [ 'development' ], true, null ] as $refused ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mode' => $refused, '/nino/cache/ttl' => '777' ] ] );
	check( 'a mode that is none of the two ('. json_encode( $refused ). ') is a 400 with the code and the field, and writes nothing', $status === 400 && ( $body['code'] ?? '' ) === 'invalid_value' && ( $body['field'] ?? '' ) === '/nino/mode'
		&& $modeStored() === $beforeRefusal );
}

// A mode nobody can have chosen in the form is a production site: saving production is no switch
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ): array { $content['/nino/mode'] = 'staging'; $content['/nino/error/display'] = true; return $content; } );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/mode' => 'production' ] ] );
check( 'a hand-edited mode reads as production: saving production over it is not a switch, and the answer says production', $status === 200 && ( $body['mode'] ?? '' ) === 'production' && $modeStored()['/nino/mode'] === 'production' && $modeStored()['/nino/error/display'] === true );

/*	The line a save leaves in the activity log, read back from the log after a real request through the shell. The form is
	sent as apiList() shows it, so nothing changes in config.php */
$configLine = static function( array $fields ) use ( &$appData ): string {
	$before = count( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) );
	[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'fields' => $fields ], 'config/save' );
	$lines = \Nino\Modules\Logs\Admin::recentLines( $appData, 500 );
	return $status === 200 && count( $lines ) === $before + 1 ? (string) preg_replace( '/^.*?  .*?  /', '', $lines[0] ) : 'no line, status '. $status;
};
$logsWere = $modeStored()['/nino/admin/logs'] ?? true;
callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/admin/logs' => true ] ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiList' );
$wholeForm = array_column( $body['fields'], 'value', 'key' );

check( 'a save names the settings it was sent, in the form\'s order', $configLine( array_slice( $wholeForm, 3, 2, true ) ) === 'Edit Config /nino/session/force-secure-cookie, /nino/http/proxies' );
check( '...and a key that is no setting of the form is left out of the line', $configLine( [ '/nino/cache/ttl' => $wholeForm['/nino/cache/ttl'], '/nino/not/a/field' => 'x', 'fields' => 1 ] ) === 'Edit Config /nino/cache/ttl' );
$wholeLine = $configLine( array_reverse( $wholeForm, true ) );
check( 'a save of the whole form names every setting, ends with a whole key and holds the log\'s length', $wholeLine === 'Edit Config '. implode( ', ', array_keys( $wholeForm ) ) && mb_strlen( $wholeLine ) <= \Nino\Activity::MESSAGE_LENGTH );

$saveLine = new ReflectionMethod( \Nino\Modules\Config\Admin::class, '_saveLine' );
$sentAll = array_keys( $wholeForm );
// A line that does not fit names the keys that do, whole, and counts the rest
$short = $saveLine->invoke( null, $sentAll, 80 );
check( 'a line that does not fit names whole keys and counts the others', $short === 'Edit Config /nino/mode, /nino/error/log, /nino/error/display +10' && mb_strlen( $short ) <= 80 );
check( '...the count is part of what has to fit', mb_strlen( $saveLine->invoke( null, $sentAll, 63 ) ) <= 63 && $saveLine->invoke( null, $sentAll, 63 ) === 'Edit Config /nino/mode, /nino/error/log +11' );
check( '...and a line with no room for one name is the count alone', $saveLine->invoke( null, $sentAll, 16 ) === 'Edit Config +13' && $saveLine->invoke( null, [], 300 ) === 'Edit Config' && $saveLine->invoke( null, [ '/nope' ], 300 ) === 'Edit Config' );
callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/admin/logs' => $logsWere ] ] );

// The login throttle: two ints on a tab of the Users panel, validated the
// way Config validates - a maxtries of 0 would lock every account out, a
// cooldown of 0 removes the throttle
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiList' );
check( 'Lockout::apiList returns both numbers as config.php holds them, with their bounds', $status === 200 && array_column( $body['fields'], 'key' ) === [ '/nino/auth/maxtries', '/nino/auth/cooldown' ] && $body['fields'][0]['value'] === 5 && $body['fields'][1]['value'] === 3600 && $body['fields'][0]['min'] === 1 && $body['fields'][1]['max'] === 604800 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/auth/maxtries' => '8' ] ] );
check( 'Lockout::apiSave coerces a posted numeric string', $status === 200 && $appData['/nino/auth/maxtries'] === 8 );
check( '...and writes it to config.php', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/maxtries'] === 8 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/auth/maxtries' => '5.5' ] ] );
check( 'Lockout::apiSave rejects a non-integer rather than casting it', $status === 400 && $appData['/nino/auth/maxtries'] === 8 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/auth/maxtries' => 0 ] ] );
check( 'Lockout::apiSave rejects an int below its minimum', $status === 400 );
check( '...with the code "int_range", the bounds 1 and 100 and the field', ( $body['code'] ?? '' ) === 'int_range' && ( $body['params'] ?? [] ) === [ 1, 100 ] && ( $body['field'] ?? '' ) === '/nino/auth/maxtries' );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/auth/cooldown' => 999999999 ] ] );
check( 'Lockout::apiSave rejects an int above its maximum', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/cache/ttl' => 60 ] ] );
check( 'Lockout::apiSave knows its two keys and nothing else', $status === 400 );

// The accounts locked out right now, and lifting one lock. The ip buckets are
// not accounts: they stay out of the list and untouched by the lift
$lockTries = static function( array $seed ) use ( &$appData ): void {
	\Nino\Filesystem::mutate( $appData, '/data/auth-tries.php', static function( mixed $state ) use ( $seed ): array {
		$state = is_array( $state ) ? $state : [];
		foreach( $seed as $key => $value )
			if( $value === null )
				unset( $state[$key] );
			else
				$state[$key] = $value;
		return $state;
	} );
};
\Nino\Auth::insertUser( $appData, 'lockedone@example.com', 'correct horse battery staple' );
\Nino\Auth::insertUser( $appData, 'lockedtwo@example.com', 'correct horse battery staple' );
$lockTries( [ 'lockedtwo@example.com' => 0 - time() - 3600, 'lockedone@example.com' => 0 - time() - 7200, 'ip:203.0.113.9' => 0 - time() - 3600 ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiList' );
check( 'Lockout::apiList carries the locked accounts, by mail, with the time the lock ends', $status === 200 && array_column( $body['locked'], 'mail' ) === [ 'lockedone@example.com', 'lockedtwo@example.com' ]
	&& preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $body['locked'][0]['until'] ) === 1 && $body['locked'][0]['until'] > $body['locked'][1]['until'] );
check( '...and no ip', str_contains( json_encode( $body['locked'] ), '203.0.113.9' ) === false );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => 'lockedone@example.com' ] );
check( 'apiUnlock lifts the lock and answers with the accounts still locked', $status === 200 && array_column( $body['locked'], 'mail' ) === [ 'lockedtwo@example.com' ] );
check( '...the right password logs the account in again, and the locked ip stays locked', ( \Nino\Filesystem::getFileContent( $appData, '/data/auth-tries.php', [] )['ip:203.0.113.9'] ?? 0 ) < 0
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/data/auth-tries.php', [] )['lockedone@example.com'] ) === false );
check( '...and the activity log says so', \Nino\Modules\Users\Lockout::log( 'lockout/unlock', [ 'username' => 'lockedone@example.com' ] ) === 'Lift Lock lockedone@example.com'
	&& \Nino\Modules\Users\Lockout::log( 'lockout/save', [] ) === 'Edit Login Protection' && \Nino\Modules\Users\Lockout::log( 'lockout/list', [] ) === '' );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => 'nobody-at-all@example.com' ] );
check( 'apiUnlock 404s for an unknown mail', $status === 404 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => [ 'lockedtwo@example.com' ] ] );
check( '...and for a name that is not a string', $status === 404 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [] );
check( '...and for none', $status === 404 );

// A tries file that cannot be written: the lock is still there and the answer says so
$lockKey	= (string) ( new ReflectionMethod( '\Nino\Filesystem', '_canonicalPath' ) )->invokeArgs( null, [ &$appData, '/data/auth-tries.php' ] );
$lockFile	= \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( $lockKey ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $lockFile );
@mkdir( $lockFile );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => 'lockedtwo@example.com' ] );
@rmdir( $lockFile );
unset( $appData['./nino/filesystem/locks'], $appData['./nino/filesystem/cache'] );
check( 'apiUnlock answers 500 when the lock could not be lifted', $status === 500 && isset( \Nino\Auth::lockedAccounts( $appData )['lockedtwo@example.com'] ) === true );

ninoUser( $appData, 'usersmanageonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => 'lockedtwo@example.com' ] );
check( 'apiUnlock is 403 for an account that holds users/manage but not the login protection permission', $status === 403 && isset( \Nino\Auth::lockedAccounts( $appData )['lockedtwo@example.com'] ) === true );
ninoDeleteUser( $appData, 'usersmanageonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

$lockTries( [ 'ip:203.0.113.9' => null ] );
ninoDeleteUser( $appData, 'lockedone@example.com' );
ninoDeleteUser( $appData, 'lockedtwo@example.com' );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiSave', [ 'fields' => [ '/nino/auth/maxtries' => 3 ] ] );
check( 'Lockout actions require an authed _admin session too', $status === 401 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Lockout::class, 'apiUnlock', [ 'username' => 'dev@example.com' ] );
check( '...apiUnlock too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/modules' => [] ] ] );
check( 'apiSave ignores a key outside the schema', $status === 400 );

// --- the two locale keys constrain each other ---------------------------

[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ],
	'/nino/locales/native' 		=> 'en_US',
] ] );
check( 'apiSave accepts a language list with a native language inside it', $status === 200 );
check( 'the language list round-trips', $appData['/nino/locales/available'] === [ 'de_DE', 'en_US', 'fr_FR' ] );

[ $status, $errorBody ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE' ],
	'/nino/locales/native' 		=> 'en_US',
] ] );
check( 'apiSave refuses a native language outside the list being saved', $status === 400 );
check( '...and says which rule was broken', str_contains( (string) ( $errorBody['error'] ?? '' ), 'native' ) === true );
check( '...leaving the previous list untouched', $appData['/nino/locales/available'] === [ 'de_DE', 'en_US', 'fr_FR' ] );

// Dropping the currently native language without naming a new one is the same
// contradiction, just arrived at from the other side
[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'fr_FR' ] ] ] );
check( 'apiSave refuses a list that drops the current native language, with the code of it', $status === 400 && ( $body['code'] ?? null ) === 'language_native' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [] ] ] );
check( 'apiSave refuses an empty language list, with the code of it', $status === 400 && ( $body['code'] ?? null ) === 'language_none' );

[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'notalocale' ] ] ] );
check( 'apiSave refuses a malformed locale id', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'de_DE', 'en_US' ],
	'/nino/locales/native' 		=> 'de_DE',
] ] );
check( 'apiSave deduplicates a repeated locale', $status === 200 && $appData['/nino/locales/available'] === [ 'de_DE', 'en_US' ] );

// A 'lines' field is typed as a textarea and stored as a list - the split and
// the trim live in the backend, so the two cannot disagree about what a blank
// line means
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/blacklist' => "/contact\n\n  /blog/*  \n/contact\n" ] ] );
check( 'apiSave splits a posted textarea into a list', $status === 200 && $appData['/nino/cache/blacklist'] === [ '/contact', '/blog/*' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/blacklist' => [ '/a', '/b' ] ] ] );
check( '...and accepts an already-split list too', $status === 200 && $appData['/nino/cache/blacklist'] === [ '/a', '/b' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/blacklist' => [ [ 'not', 'a', 'string' ] ] ] ] );
check( '...but refuses a list that is not of strings', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/cache/blacklist' => '' ] ] );
check( '...and an emptied textarea clears the list', $status === 200 && $appData['/nino/cache/blacklist'] === [] );

[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [] ] );
check( 'apiSave rejects an empty form rather than writing nothing quietly', $status === 400 );

// Put the language list back the way the blocks below expect to find it -
// Translations asserts against all three. Saved through apiSave rather than
// assigned, so this also lands in config.php, which is where its own apiInfo
// reads the list from
[ $status ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ],
	'/nino/locales/native' 		=> 'de_DE',
] ] );
check( 'the language list is restored for the blocks below', $status === 200 && $appData['/nino/locales/available'] === [ 'de_DE', 'en_US', 'fr_FR' ] );

// Regression: init() used to merge its own routes with '+=', which does NOT
// overwrite a key that already exists - so a persisted 'GET://_admin' (from a
// hand-written config.php, or from Pages) shadowed the dashboard and left no ui
// path back to the route that did it. Same fix Install::init() already carries.
$shadowed = $appData;
$shadowed['/nino/http/routes']['GET://_admin'] 	= [ 'uri' => '/_admin', 'body' => 'hijacked' ];
$shadowed['/nino/http/routes']['POST://_admin'] = [ 'uri' => '/_admin', 'body' => 'hijacked' ];
$shadowed['/nino/http/routes']['GET://custom'] 	= [ 'uri' => '/custom', 'body' => 'hand-written route' ];
\Nino\Admin\Admin::init( $shadowed );
check( 'init always restores the tool-owned GET route over a stale/hand-written collision', $shadowed['/nino/http/routes']['GET://_admin']['body'] === '[template /_admin/templates/page-index]' );
check( 'init always restores the tool-owned POST route too', ( $shadowed['/nino/http/routes']['POST://_admin']['body'] ?? null ) === null );
check( 'a route the tool does not own is left untouched', $shadowed['/nino/http/routes']['GET://custom']['body'] === 'hand-written route' );

// Admin::init() may be called more than once in a composed request - the
// bundles and fills it registers have to come out the same, not doubled
\Nino\Admin\Admin::init( $shadowed );
check( 'repeated Admin init keeps the bundles free of duplicates', count( $shadowed['/nino/html/assets']['/_admin/.cache/script.js'] ) === count( array_unique( $shadowed['/nino/html/assets']['/_admin/.cache/script.js'] ) ) );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiList' );
check( 'Config actions require an authed _admin session too', $status === 401 );
[ $status ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiSave', [ 'fields' => [ '/nino/error/log' => true ] ] );
check( '...apiSave too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// --- The Recovery password tab --------------------------------------------
//
// The secret recovery.php asks for, changed from the workbench with the old
// one. The checks that matter: a malformed request costs no attempt, a wrong
// old password counts on recovery.php's own five, and what is stored stays
// behind its stub

echo "Users\\RecoveryPassword - changing the recovery password\n";

$lockoutPath	= \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json';
$resetLockout	= static function() use ( &$appData, $lockoutPath ): void {
	\Nino\Filesystem::putFileContent( $appData, $lockoutPath, [ 'tries' => 0, 'until' => 0 ] );
	unset( $appData['./nino/filesystem/cache'][$lockoutPath] );
};
$tries 				= static function() use ( &$appData, $lockoutPath ): int {
	unset( $appData['./nino/filesystem/cache'][$lockoutPath] );
	return (int) ( \Nino\Filesystem::getFileContent( $appData, $lockoutPath, [ 'tries' => 0 ] )['tries'] ?? 0 );
};
$resetLockout();
$secretBefore	= \Nino\Admin\Recovery::hash( $appData );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] );
check( 'RecoveryPassword::apiSave is 401 logged out', $status === 401 && \Nino\Admin\Recovery::hash( $appData ) === $secretBefore );

ninoUser( $appData, 'usersmanageonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] );
check( '...403 for an account that manages users but does not hold the recovery password permission', $status === 403 && \Nino\Admin\Recovery::hash( $appData ) === $secretBefore );
ninoDeleteUser( $appData, 'usersmanageonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

check( 'the tab\'s permission is its own, under /_admin/<uri>/manage', \Nino\Modules\Users\RecoveryPassword::MANAGE_PERM === '/_admin/recoverypw/manage' && \Nino\Modules\Users\RecoveryPassword::perm() === '/_admin/recoverypw/manage' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'not the password', 'pw' => 'short' ] );
check( 'a new password under the minimum is 400, before the old one is looked at - no attempt is used up', $status === 400 && $tries() === 0 && \Nino\Admin\Recovery::hash( $appData ) === $secretBefore );
check( '...named "recoverypw_password_short" with the minimum, for the field "pw"', ( $body['code'] ?? '' ) === 'recoverypw_password_short' && ( $body['params'] ?? [] ) === [ \Nino\Admin\Recovery::MIN_PW_LENGTH ] && ( $body['field'] ?? '' ) === 'pw' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => [ 'a brand new secret' ] ] );
check( '...and so is one that is no string', $status === 400 && $tries() === 0 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'not the password', 'pw' => 'a brand new secret' ] );
check( 'a wrong current password is 401, the secret is unchanged and the attempt counts', $status === 401 && \Nino\Admin\Recovery::hash( $appData ) === $secretBefore && $tries() === 1
	&& str_contains( json_encode( $body ), 'a brand new secret' ) === false && str_contains( json_encode( $body ), 'not the password' ) === false );
check( '...named "recoverypw_wrong" for the field "current"', ( $body['code'] ?? '' ) === 'recoverypw_wrong' && ( $body['field'] ?? '' ) === 'current' );

$resetLockout();
for( $i = 0; $i < 5; $i++ )
	callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'not the password', 'pw' => 'a brand new secret' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] );
check( 'five wrong attempts lock it - the right password is then 429 too, and nothing is stored', $status === 429 && \Nino\Admin\Recovery::hash( $appData ) === $secretBefore );
check( '...named "recoverypw_locked"', ( $body['code'] ?? '' ) === 'recoverypw_locked' );
check( '...the same lock recovery.php meets', \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 429 );
$resetLockout();

$secretFile	= \Nino\Admin\Recovery::path( $appData );
$secretRaw	= (string) file_get_contents( $secretFile );
unlink( $secretFile );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] );
check( 'a project without a recovery password is refused, 409 - there is no old one to compare with', $status === 409 && is_file( $secretFile ) === false && $tries() === 0 );
check( '...named "recoverypw_unset"', ( $body['code'] ?? '' ) === 'recoverypw_unset' );
file_put_contents( $secretFile, $secretRaw );

[ $status ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] );
check( 'the right current password changes it, 200', $status === 200 );
check( '...the new one verifies and the old one does not', \Nino\Admin\Recovery::verify( $appData, 'a brand new secret' ) === 200 && \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 401 );
$secretNow = (string) file_get_contents( $secretFile );
check( '...and the file is still behind its stub', str_starts_with( $secretNow, \Nino\Admin\Recovery::STUB_PREFIX ) && str_ends_with( $secretNow, \Nino\Admin\Recovery::STUB_SUFFIX )
	&& str_contains( $secretNow, 'a brand new secret' ) === false );
check( '...the activity log names the action and nothing of the data', \Nino\Modules\Users\RecoveryPassword::log( 'recoverypw/save', [ 'current' => 'the real password', 'pw' => 'a brand new secret' ] ) === 'Change Recovery Password'
	&& \Nino\Modules\Users\RecoveryPassword::log( 'recoverypw/other', [] ) === '' );

\Nino\Auth::logoutUser( $appData );
$secretRaw = (string) file_get_contents( $secretFile );
[ $status ] = callDev( $appData, \Nino\Modules\Users\RecoveryPassword::class, 'apiSave', [ 'current' => 'a brand new secret', 'pw' => 'yet another secret' ] );
check( 'logged out it changes nothing, even with the right current password', $status === 401 && (string) file_get_contents( $secretFile ) === $secretRaw );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// The suite's own secret again, for everything after this
check( 'the suite\'s secret is back for the rest of the file', \Nino\Admin\Recovery::set( $appData, 'the real password' ) === true && \Nino\Admin\Recovery::verify( $appData, 'the real password' ) === 200 );
$resetLockout();

echo "\n";

// --- Recovery::handlePost - accounts ---------------------------------------
//
// recovery.php's two account actions, in-process with the session flag the
// login sets (the child above does the same for restore): setting a password
// is for an account that exists, and a typo must not make one - making one is
// its own action and asks for a confirmation the page sends

echo "Recovery::handlePost - set a password, create an account\n";

$recoveryCall = static function( string $action, array $data, bool $open = true ) use ( &$appData ): array {
	if( $open === true )
		\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
	else
		\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );
	return ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], $data, $action );
};

// The Config checks above switched the activity log off: it is what these read
$logSwitch = $appData['/nino/admin/logs'] ?? true;
$appData['/nino/admin/logs'] = true;
ninoUser( $appData, 'resetme@example.com', [ '/_admin/text/manage' ], 'the old password' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$accountsBefore = array_keys( $appData['/nino/auth/user'] );

check( 'the account to reset has a session of its own', count( \Nino\Auth::getUser( $appData, 'resetme@example.com' )['sessions'] ) === 1 );

[ $status, $body ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'typo@example.com', 'pw' => 'a new password' ] );
check( 'reset for an address that has no account is 404 and creates nothing', $status === 404 && array_keys( $appData['/nino/auth/user'] ) === $accountsBefore );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'not a mail', 'pw' => 'a new password' ] );
check( '...400 for a bad address', $status === 400 );
/*	What the recovery page refuses it refuses with a code of a fixed few, which the page words in the language it speaks: the code carries nothing of what was typed
	- not the address, not a markup, not a length - and the English beside it is for a log	*/
$hostileMail = '"><script>alert(1)</script>';
[ $status, $body ] = $recoveryCall( 'recovery/reset', [ 'mail' => $hostileMail, 'pw' => 'a new password' ] );
check( 'a refusal of the page is a code of the fixed few and nothing the person typed is in it: an address that is none', $status === 400 && ( $body['code'] ?? '' ) === 'recovery_mail' && str_contains( json_encode( $body ), 'script' ) === false );
[ $status, $body ] = $recoveryCall( 'recovery/create', [ 'mail' => 'x'. $hostileMail. '@example.com', 'pw' => '<b>x', 'confirm' => true ] );
check( '...the same where an account is to be created: the code is that of an address that is none, with nothing in it', $status === 400 && ( $body['code'] ?? '' ) === 'recovery_mail' && ( $body['params'] ?? [] ) === [] );
[ $status, $body ] = $recoveryCall( 'recovery/<b>nope', [] );
check( '...an action that is none, whatever its name, is "recovery_action" and its name is not in the answer', $status === 404 && ( $body['code'] ?? '' ) === 'recovery_action' && str_contains( json_encode( $body ), 'nope' ) === false );
[ $status, $body ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => '<b>x' ] );
check( '...a password under the minimum is "recovery_password_short" with no params: the page knows the length', $status === 400 && ( $body['code'] ?? '' ) === 'recovery_password_short' && ( $body['params'] ?? [] ) === [] && str_contains( (string) ( $body['error'] ?? '' ), '<b>' ) === false );
[ $status, $body ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'x' ], false );
check( '...and an answer to a page whose gate is shut is "recovery_closed"', $status === 401 && ( $body['code'] ?? '' ) === 'recovery_closed' );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'short' ] );
check( '...400 for a password under the minimum, and the account keeps its own', $status === 400 && password_verify( 'the old password', $appData['/nino/auth/user']['resetme@example.com']['pw'] ) === true );

[ $status, $body ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'a new password' ] );
check( 'reset for an account that exists is 200, created false', $status === 200 && ( $body['created'] ?? null ) === false && ( $body['mail'] ?? '' ) === 'resetme@example.com' );
check( '...every session of it is gone', \Nino\Auth::getUser( $appData, 'resetme@example.com' )['sessions'] === [] );
check( '...the new password logs in and the old one does not', \Nino\Auth::loginUser( $appData, 'resetme@example.com', 'the old password' ) === false
	&& is_array( \Nino\Auth::loginUser( $appData, 'resetme@example.com', 'a new password' ) ) === true );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// What a recovered password is for: the developer who cannot get in. A lock
// or a deactivation would leave the new password as useless as the old one
$lockTries( [ 'resetme@example.com' => 0 - time() - 3600 ] );
\Nino\Auth::setStatus( $appData, 'resetme@example.com', false );
check( 'an account that is locked and deactivated gets in with no password at all', isset( \Nino\Auth::lockedAccounts( $appData )['resetme@example.com'] ) === true
	&& \Nino\Auth::getUser( $appData, 'resetme@example.com' )['status'] === \Nino\Auth::STATUS_DISABLED
	&& \Nino\Auth::loginUser( $appData, 'resetme@example.com', 'a new password' ) === false );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'a second password' ] );
check( 'reset lifts the lock and activates it again', $status === 200 && isset( \Nino\Auth::lockedAccounts( $appData )['resetme@example.com'] ) === false
	&& \Nino\Auth::getUser( $appData, 'resetme@example.com' )['status'] === \Nino\Auth::STATUS_ACTIVE );
check( '...and the new password logs in', is_array( \Nino\Auth::loginUser( $appData, 'resetme@example.com', 'a second password' ) ) === true );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'fresh@example.com', 'pw' => 'a fresh password' ] );
check( 'create without the confirmation is 400 and writes nothing', $status === 400 && \Nino\Auth::getUser( $appData, 'fresh@example.com' ) === false );
[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'fresh@example.com', 'pw' => 'a fresh password', 'confirm' => 'yes' ] );
check( '...and so is anything but true for it', $status === 400 && \Nino\Auth::getUser( $appData, 'fresh@example.com' ) === false );
[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'not a mail', 'pw' => 'a fresh password', 'confirm' => true ] );
check( 'a bad address is 400', $status === 400 && array_keys( $appData['/nino/auth/user'] ) === $accountsBefore );
[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'fresh@example.com', 'pw' => 'short', 'confirm' => true ] );
check( '...so is a password under the minimum', $status === 400 && \Nino\Auth::getUser( $appData, 'fresh@example.com' ) === false );
[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'resetme@example.com', 'pw' => 'another password', 'confirm' => true ] );
check( 'an address that has an account is 409 - and its password is untouched', $status === 409
	&& password_verify( 'a second password', $appData['/nino/auth/user']['resetme@example.com']['pw'] ) === true );

[ $status, $body ] = $recoveryCall( 'recovery/create', [ 'mail' => 'fresh@example.com', 'pw' => 'a fresh password', 'confirm' => true ] );
$fresh = \Nino\Auth::getUser( $appData, 'fresh@example.com' );
check( 'create with the confirmation is 200, created true', $status === 200 && ( $body['created'] ?? null ) === true && $fresh !== false );
check( '...an account with full access and the Developer role', $fresh !== false && $fresh['perms'] === [ '/*' ] && $fresh['role'] === 'developer' && $fresh['status'] === \Nino\Auth::STATUS_ACTIVE );
check( '...that can log in', is_array( \Nino\Auth::loginUser( $appData, 'fresh@example.com', 'a fresh password' ) ) === true );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// Each of the two leaves one line, with the door as the actor - and no password in it;
// the ones that were refused above left none
check( 'a reset writes one line to the activity log, naming the account', count( $logLines( 'recovery.php', 'Reset Password resetme@example.com' ) ) === 2 );
check( '...and a create one', count( $logLines( 'recovery.php', 'Create User fresh@example.com' ) ) === 1 );
check( '...nothing about an address the door refused, and no password in the log', $logLines( 'typo@example.com' ) === []
	&& array_filter( [ 'a new password', 'a second password', 'a fresh password', 'the old password' ], static fn( string $secret ): bool => $logLines( $secret ) !== [] ) === [] );

/*	Recovery decides and writes against the accounts config.php holds, under its lock. A request that booted before another one acted has the accounts of the
	file as they were then: the other request is played on a copy booted from the file, and the stale one acts afterwards. What the other did to an account stays,
	and the action's own change stands on it; an account that is gone is not made anew by a reset, and an address that got an account is not made over by a create	*/
echo "\nRecovery: a request that booted before another one acted decides and writes against what config.php holds\n";

$staleFile = ninoSandboxDir( $appData ). '/private/config.php';

// A request as it boots from the file: the accounts as the file holds them, which are its baseline as well, no marker of an earlier request
$staleBoot = static function() use ( &$appData, $staleFile ): array {

	$request = $appData;
	$file = include $staleFile;

	$request['/nino/auth/user']				= (array) ( $file['/nino/auth/user'] ?? [] );
	$request['./nino/auth/baseline']	= $request['/nino/auth/user'];
	unset( $request['./nino/auth/revoked'], $request['./nino/auth/rehashed'], $request['./nino/auth/current'] );

	return $request;
};

// An account made by a request of its own: the copy this suite holds is not what the file holds any more once another request has acted
$staleMake		= static function( string $mail, bool $active = true ) use ( $staleBoot ): void {

	$request = $staleBoot();
	\Nino\Auth::insertUser( $request, $mail, 'the old password', [], 'editor' );

	if( $active === false )
		\Nino\Auth::setStatus( $request, $mail, false );
};
$staleDelete	= static function( string $mail ) use ( $staleBoot ): void {

	$request = $staleBoot();
	\Nino\Auth::deleteUser( $request, $mail );
};
$staleStored	= static fn( string $mail ): array => (array) ( ( include $staleFile )['/nino/auth/user'][$mail] ?? [] );
$staleLockFree = static function() use ( &$appData ): bool {

	$method = new ReflectionMethod( \Nino\Filesystem::class, '_canonicalPath' );
	$path		= ninoSandboxDir( $appData ). '/private/data/.locks/'. sha1( (string) $method->invokeArgs( null, [ &$appData, '/config.php' ] ) ). '.lock';

	if( is_file( $path ) === false )
		return true;

	$handle	= fopen( $path, 'c' );
	$free		= flock( $handle, LOCK_EX | LOCK_NB );

	if( $free === true )
		flock( $handle, LOCK_UN );

	fclose( $handle );

	return $free;
};

$staleFree		= null;
$staleAsk			= static function( array &$request, string $action, array $data ) use ( $staleLockFree, &$staleFree ): array {

	\Nino\Runtime::setSessionValue( $request, \Nino\Admin\Recovery::SESSION_KEY, true );
	[ $status, $body ] = ninoCall( $request, [ \Nino\Admin\Recovery::class, 'handlePost' ], $data, $action );

	// Asked while the request that answered is alive: a lock that it still holds is held, and let go here so that nothing after it waits for it
	$staleFree = $staleLockFree();
	\Nino\Filesystem::unlockFile( $request, '/config.php' );

	return [ $status, $body['code'] ?? null ];
};
$staleReset = static function( string $mail, callable $meanwhile ) use ( $staleMake, $staleBoot, $staleAsk ): array {

	$staleMake( $mail );
	$booted	= $staleBoot();
	$other	= $staleBoot();
	$meanwhile( $other, $mail );

	return $staleAsk( $booted, 'recovery/reset', [ 'mail' => $mail, 'pw' => 'the recovered password' ] );
};
$staleOk = static fn( array $record, array $keep ): bool => password_verify( 'the recovered password', (string) ( $record['pw'] ?? '' ) ) === true && ( $record['sessions'] ?? null ) === [] && ( $record['status'] ?? null ) === \Nino\Auth::STATUS_ACTIVE
	&& array_intersect_key( $record, $keep ) == $keep;

$answer = $staleReset( 'stale1@example.com', static fn( array &$other, string $mail ) => \Nino\Auth::setRole( $other, $mail, 'developer' ) );
check( 'a reset by a request that booted before a role was given: 200, and the account holds the role that was given, the recovered password, no session and is active', $answer === [ 200, null ] && $staleOk( $staleStored( 'stale1@example.com' ), [ 'role' => 'developer' ] ) );

$answer = $staleReset( 'stale2@example.com', static fn( array &$other, string $mail ) => \Nino\Auth::setName( $other, $mail, 'Set Meanwhile' ) );
check( '...before a name was set: the name stays', $answer === [ 200, null ] && $staleOk( $staleStored( 'stale2@example.com' ), [ 'name' => 'Set Meanwhile', 'role' => 'editor' ] ) );

$answer = $staleReset( 'stale3@example.com', static function( array &$other, string $mail ): void {
	\Nino\Auth::setRole( $other, $mail, 'developer' );
	\Nino\Auth::setStatus( $other, $mail, false );
} );
check( '...before the account was given a role and deactivated: the account is active, as a reset makes it, with the role that was given', $answer === [ 200, null ] && $staleOk( $staleStored( 'stale3@example.com' ), [ 'role' => 'developer' ] ) );

$answer = $staleReset( 'stale4@example.com', static fn( array &$other, string $mail ) => \Nino\Auth::updateUser( $other, $mail, $mail, 'a password set meanwhile' ) );
check( '...before another password was set: the recovered one is the account\'s', $answer === [ 200, null ] && $staleOk( $staleStored( 'stale4@example.com' ), [ 'role' => 'editor' ] ) );

$answer = $staleReset( 'stale5@example.com', static function( array &$other, string $mail ): void {
	\Nino\Auth::loginUser( $other, $mail, 'the old password' );
} );
check( '...before the account signed in: the session ends with the reset, and the role is the one it was', $answer === [ 200, null ] && $staleOk( $staleStored( 'stale5@example.com' ), [ 'role' => 'editor' ] ) );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

$logged = count( $logLines( 'recovery.php', 'Reset Password stale6@example.com' ) );
$answer = $staleReset( 'stale6@example.com', static fn( array &$other, string $mail ) => \Nino\Auth::deleteUser( $other, $mail ) );
check( 'a reset by a request that booted before the account was deleted: 404 "recovery_unknown_account", the account is not made anew, nothing is logged, and the lock is let go',
	$answer === [ 404, 'recovery_unknown_account' ] && $staleStored( 'stale6@example.com' ) === [] && count( $logLines( 'recovery.php', 'Reset Password stale6@example.com' ) ) === $logged && $staleFree === true );

$answer = $staleReset( 'stale7@example.com', static fn( array &$other, string $mail ) => \Nino\Auth::updateUser( $other, $mail, 'stale7.moved@example.com' ) );
check( '...before it was renamed: 404 as well, nothing is made at the old address, and the account at the new one is as it was', $answer === [ 404, 'recovery_unknown_account' ] && $staleStored( 'stale7@example.com' ) === []
	&& password_verify( 'the old password', (string) ( $staleStored( 'stale7.moved@example.com' )['pw'] ?? '' ) ) === true && $staleFree === true );

/*	A write lets the lock go, so a reset that goes on after its first write asks the file anew, and goes on only where the account at the address still holds the
	password the first write set. The other request is the callback that runs after the first write: it deletes the account, makes another one at the address,
	renames one into it or sets a password	*/
$staleTries	= static fn(): array => (array) ( is_file( ninoSandboxDir( $appData ). '/private/data/auth-tries.php' ) === true ? include ninoSandboxDir( $appData ). '/private/data/auth-tries.php' : [] );
$staleStops	= static function( string $mail, callable $meanwhile ) use ( $staleMake, $staleBoot, $staleAsk ): array {

	$staleMake( $mail );
	$booted	= $staleBoot();
	$done		= false;
	\Nino\Callbacks::registerCallback( $booted, '/nino/auth/user/update', static function() use ( &$done, $staleBoot, $meanwhile, $mail ): void {

		if( $done === true )
			return;

		$done		= true;
		$other	= $staleBoot();
		$meanwhile( $other, $mail );
	} );

	return $staleAsk( $booted, 'recovery/reset', [ 'mail' => $mail, 'pw' => 'the recovered password' ] );
};
$staleChanged	= [ 409, 'recovery_changed' ];
$staleLines		= static fn( string $mail ): int => count( $logLines( 'recovery.php', 'Reset Password '. $mail ) );

$mail		= 'stale8@example.com';
$logged	= $staleLines( $mail );
$answer	= $staleStops( $mail, static fn( array &$other, string $mail ) => \Nino\Auth::deleteUser( $other, $mail ) );
check( 'a reset whose account is deleted after its first write answers 409 "recovery_changed", the account stays deleted, the line of the password is logged, and the lock is let go',
	$answer === $staleChanged && $staleStored( $mail ) === [] && $staleLines( $mail ) === $logged + 1 && $staleFree === true );

$mail		= 'stale11@example.com';
$logged	= $staleLines( $mail );
$answer	= $staleStops( $mail, static function( array &$other, string $mail ) use ( $lockTries ): void {
	\Nino\Auth::deleteUser( $other, $mail );
	\Nino\Auth::insertUser( $other, $mail, 'the password of the new one', [], 'editor' );
	\Nino\Auth::loginUser( $other, $mail, 'the password of the new one' );
	$lockTries( [ $mail => 0 - time() - 3600 ] );
} );
$record	= $staleStored( $mail );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( '...deleted and made anew at the address: 409, and the new account keeps its password, its session and its lock', $answer === $staleChanged && password_verify( 'the password of the new one', (string) ( $record['pw'] ?? '' ) ) === true && count( (array) ( $record['sessions'] ?? [] ) ) === 1
	&& ( $record['status'] ?? null ) === \Nino\Auth::STATUS_ACTIVE && ( $staleTries()[$mail] ?? 0 ) < 0 && $staleLines( $mail ) === $logged + 1 );
$lockTries( [ $mail => null ] );

$mail		= 'stale12@example.com';
$answer	= $staleStops( $mail, static function( array &$other, string $mail ) use ( $lockTries ): void {
	\Nino\Auth::deleteUser( $other, $mail );
	\Nino\Auth::insertUser( $other, $mail, 'the password of the new one', [], 'editor' );
	\Nino\Auth::setStatus( $other, $mail, false );
	$lockTries( [ $mail => 0 - time() - 3600 ] );
} );
$record	= $staleStored( $mail );
check( '...the new account that an administrator deactivated stays deactivated, and its lock is not lifted', $answer === $staleChanged && ( $record['status'] ?? null ) === \Nino\Auth::STATUS_DISABLED && password_verify( 'the password of the new one', (string) ( $record['pw'] ?? '' ) ) === true
	&& ( $staleTries()[$mail] ?? 0 ) < 0 );
$lockTries( [ $mail => null ] );

$mail		= 'stale13@example.com';
$logged	= $staleLines( $mail );
$answer	= $staleStops( $mail, static function( array &$other, string $mail ) use ( $staleBoot ): void {
	\Nino\Auth::deleteUser( $other, $mail );
	\Nino\Auth::insertUser( $other, 'stale13.other@example.com', 'the password of the other', [], 'editor' );
	\Nino\Auth::loginUser( $other, 'stale13.other@example.com', 'the password of the other' );
	$later = $staleBoot();
	\Nino\Auth::updateUser( $later, 'stale13.other@example.com', $mail );
} );
$record	= $staleStored( $mail );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( '...another account renamed into the address: 409, and it keeps its password and its session', $answer === $staleChanged && $staleStored( 'stale13.other@example.com' ) === [] && password_verify( 'the password of the other', (string) ( $record['pw'] ?? '' ) ) === true
	&& count( (array) ( $record['sessions'] ?? [] ) ) === 1 && $staleLines( $mail ) === $logged + 1 );

$mail		= 'stale14@example.com';
$logged	= $staleLines( $mail );
$answer	= $staleStops( $mail, static fn( array &$other, string $mail ) => \Nino\Auth::updateUser( $other, $mail, $mail, 'a password set by someone else' ) );
$record	= $staleStored( $mail );
check( '...a password that someone else set: 409, and the account holds that password and was not activated or unlocked further', $answer === $staleChanged && password_verify( 'a password set by someone else', (string) ( $record['pw'] ?? '' ) ) === true && $staleLines( $mail ) === $logged + 1 );

$mail		= 'stale15@example.com';
$logged	= $staleLines( $mail );
$answer	= $staleStops( $mail, static fn( array &$other, string $mail ) => \Nino\Auth::updateUser( $other, $mail, 'stale15.moved@example.com' ) );
check( '...the account renamed: 409, nothing is made at the address, and the account at the new one holds the password that was set', $answer === $staleChanged && $staleStored( $mail ) === []
	&& password_verify( 'the recovered password', (string) ( $staleStored( 'stale15.moved@example.com' )['pw'] ?? '' ) ) === true && $staleLines( $mail ) === $logged + 1 );

/*	The third step takes the lock and the accounts the file holds, and goes on where the account at the address still holds the password the first step set. The other
	request acts at the one point in between that nothing of the product offers: FaultFs counts the replaces of config.php, and after the second - the write of the
	second step - the next look at the directory of the locks, which is the lock of the third step before it is taken, is where the other request acts	*/
require_once __DIR__. '/fixtures/faultfs.php';
$staleAtThird = static function( string $mail, callable $meanwhile ) use ( $staleMake, $staleBoot, $staleAsk ): array {

	$staleMake( $mail, false );
	$booted	= $staleBoot();
	$writes	= 0;
	$armed	= false;
	$acted	= false;
	FaultFs::on( [
		'rename'	=> static function( string $to ) use ( &$writes, &$armed ): bool {

			if( str_ends_with( $to, '/private/config.php' ) === true && ++$writes === 2 )
				$armed = true;

			return false;
		},
		'uid'			=> static function( string $path ) use ( &$armed, &$acted, $staleBoot, $meanwhile, $mail ): ?int {

			if( $armed === true && str_ends_with( rtrim( $path, '/' ), '/.locks' ) === true ) {
				$armed	= false;
				$acted	= true;
				$meanwhile( $staleBoot, $mail );
			}

			return null;
		},
	] );
	$answer = $staleAsk( $booted, 'recovery/reset', [ 'mail' => $mail, 'pw' => 'the recovered password' ] );
	FaultFs::off();

	return [ $acted, $answer ];
};

$mail		= 'stale16@example.com';
$logged	= $staleLines( $mail );
[ $acted, $answer ] = $staleAtThird( $mail, static function( callable $boot, string $mail ): void {
	$request = $boot();
	\Nino\Auth::deleteUser( $request, $mail );
	$request = $boot();
	\Nino\Auth::insertUser( $request, $mail, 'the password of the new one', [], 'editor' );
	\Nino\Auth::setStatus( $request, $mail, false );
} );
$record	= $staleStored( $mail );
check( 'a reset whose account is deleted and made anew, and deactivated, while its third step takes the lock: 409 "recovery_changed", the new account stays deactivated and keeps its password, and the lock is let go',
	$acted === true && $answer === $staleChanged && ( $record['status'] ?? null ) === \Nino\Auth::STATUS_DISABLED && password_verify( 'the password of the new one', (string) ( $record['pw'] ?? '' ) ) === true && $staleFree === true && $staleLines( $mail ) === $logged + 1 );

$mail		= 'stale17@example.com';
[ $acted, $answer ] = $staleAtThird( $mail, static function( callable $boot, string $mail ): void {
	$request = $boot();
	\Nino\Auth::setRole( $request, $mail, 'developer' );
	$request = $boot();
	\Nino\Auth::setName( $request, $mail, 'Set At The Third Step' );
} );
$record	= $staleStored( $mail );
check( '...a role and a name given to the account at that point: 200, the account holds both, the recovered password, and is activated', $acted === true && $answer === [ 200, null ] && $staleOk( $record, [ 'role' => 'developer', 'name' => 'Set At The Third Step' ] ) && $staleFree === true );

// A role given between the first write and the last, with the account deactivated: the last one is the activation, and it is made on the account as the file holds it
$staleMake( 'stale9@example.com', false );
$booted	= $staleBoot();
$given	= false;
\Nino\Callbacks::registerCallback( $booted, '/nino/auth/user/update', static function() use ( &$given, $staleBoot ): void {

	if( $given === true )
		return;

	$given	= true;
	$other	= $staleBoot();
	\Nino\Auth::setRole( $other, 'stale9@example.com', 'developer' );
} );
$answer = $staleAsk( $booted, 'recovery/reset', [ 'mail' => 'stale9@example.com', 'pw' => 'the recovered password' ] );
check( 'a reset whose account is given a role after its first write: 200, and the account holds the role, the recovered password, no session and is active', $given === true && $answer === [ 200, null ] && $staleOk( $staleStored( 'stale9@example.com' ), [ 'role' => 'developer' ] ) );

// A role given while the reset writes its line, between the end of the sessions and the lift of the lock: the account is activated as the file holds it then
require_once __DIR__. '/fixtures/faultfs.php';
$staleMake( 'stale10@example.com', false );
$booted	= $staleBoot();
$given	= false;
FaultFs::on( [ 'rename' => static function( string $to ) use ( &$given, $staleBoot ): bool {

	if( $given === true || str_contains( $to, '/.logs/' ) === false )
		return false;

	$given	= true;
	$other	= $staleBoot();
	\Nino\Auth::setRole( $other, 'stale10@example.com', 'developer' );

	return false;
} ] );
$answer = $staleAsk( $booted, 'recovery/reset', [ 'mail' => 'stale10@example.com', 'pw' => 'the recovered password' ] );
FaultFs::off();
check( 'a reset whose account is given a role while its line is written: 200, and the account holds the role, the recovered password, no session and is active', $given === true && $answer === [ 200, null ] && $staleOk( $staleStored( 'stale10@example.com' ), [ 'role' => 'developer' ] ) );

foreach( [ 'stale1', 'stale2', 'stale3', 'stale4', 'stale5', 'stale9', 'stale10', 'stale11', 'stale12', 'stale13', 'stale14', 'stale15', 'stale15.moved', 'stale16', 'stale17', 'stale7.moved' ] as $stale )
	$staleDelete( $stale. '@example.com' );

// Two creates of one address, and an address that got an account meanwhile
$first	= $staleBoot();
$second	= $staleBoot();
$one		= $staleAsk( $first, 'recovery/create', [ 'mail' => 'made@example.com', 'pw' => 'the first password', 'confirm' => true ] );
$two		= $staleAsk( $second, 'recovery/create', [ 'mail' => 'made@example.com', 'pw' => 'the second password', 'confirm' => true ] );
check( 'two creates of one address from requests that booted before either: the first is 200, the second 409 "recovery_exists", and the account is the first\'s', $one === [ 200, null ] && $two === [ 409, 'recovery_exists' ]
	&& password_verify( 'the first password', (string) ( $staleStored( 'made@example.com' )['pw'] ?? '' ) ) === true && $staleFree === true );
$staleDelete( 'made@example.com' );

$booted	= $staleBoot();
$other	= $staleBoot();
\Nino\Auth::insertUser( $other, 'made@example.com', 'the password of the panel', [], 'editor' );
$answer	= $staleAsk( $booted, 'recovery/create', [ 'mail' => 'made@example.com', 'pw' => 'the second password', 'confirm' => true ] );
check( 'a create for an address that got an account meanwhile is 409 "recovery_exists", and the account is the one that was made: its role, its password', $answer === [ 409, 'recovery_exists' ]
	&& ( $staleStored( 'made@example.com' )['role'] ?? '' ) === 'editor' && password_verify( 'the password of the panel', (string) ( $staleStored( 'made@example.com' )['pw'] ?? '' ) ) === true && $staleFree === true );
$staleDelete( 'made@example.com' );

// The role of the new account is the one config.php holds when the lock is taken: a role that was deleted meanwhile is not handed out
$other = $staleBoot();
\Nino\AppData::writeContentData( $other, [ '/nino/auth/roles' ] );
$booted	= $staleBoot();
$other	= $staleBoot();
unset( $other['/nino/auth/roles']['developer'] );
\Nino\AppData::writeContentData( $other, [ '/nino/auth/roles' ] );
$answer	= $staleAsk( $booted, 'recovery/create', [ 'mail' => 'rolled@example.com', 'pw' => 'the first password', 'confirm' => true ] );
$record	= $staleStored( 'rolled@example.com' );
$other	= $staleBoot();
\Nino\AppData::writeContentData( $other, [ '/nino/auth/roles' ] );
check( 'a create by a request that booted before the Developer role was deleted: 200, and the account holds full access of its own and no role that is not there', $answer === [ 200, null ] && ( $record['role'] ?? null ) === '' && ( $record['perms'] ?? [] ) === [ '/*' ] );
$staleDelete( 'rolled@example.com' );

// The address is compared as it is typed here: two spellings of one address are two accounts, as they were
$first	= $staleBoot();
$second	= $staleBoot();
$one		= $staleAsk( $first, 'recovery/create', [ 'mail' => 'Twin@example.com', 'pw' => 'the first password', 'confirm' => true ] );
$two		= $staleAsk( $second, 'recovery/create', [ 'mail' => 'twin@example.com', 'pw' => 'the second password', 'confirm' => true ] );
check( 'the address is compared exactly by create: two spellings of one address from requests that booted together are two accounts, both 200', $one === [ 200, null ] && $two === [ 200, null ]
	&& $staleStored( 'Twin@example.com' ) !== [] && $staleStored( 'twin@example.com' ) !== [] );
$staleDelete( 'Twin@example.com' );
$staleDelete( 'twin@example.com' );

// The accounts this request holds are the file's: the other requests above changed the file and not this copy
$appData['/nino/auth/user'] = $staleBoot()['/nino/auth/user'];

// A reset that set the password and could not lift the lock answers 500 and has
// left its line: the account is changed, and the log says who changed it
$lockKey	= (string) ( new ReflectionMethod( '\Nino\Filesystem', '_canonicalPath' ) )->invokeArgs( null, [ &$appData, '/data/auth-tries.php' ] );
$lockFile	= \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( $lockKey ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $lockFile );
@mkdir( $lockFile );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'fresh@example.com', 'pw' => 'a fresh password' ] );
@rmdir( $lockFile );
unset( $appData['./nino/filesystem/locks'], $appData['./nino/filesystem/cache'] );
check( 'a reset that could not lift the lock is 500 and has written its line', $status === 500 && count( $logLines( 'recovery.php', 'Reset Password fresh@example.com' ) ) === 1 );

$appData['/nino/admin/logs'] = $logSwitch;

/*	The rule for a password that is set - Auth::passwordRefusal() - holds at this door as well, for a password that is set to an account and for the one of an account that is made. A refusal is 400 with the code
	of the door, the maximum as its param, and nothing is written: the accounts, the recovery password and the counters are as they were. A body that is JSON cannot carry bytes that are no text, so a null byte
	stands for what 'invalid' is (the bytes themselves are asked of the rule in admin-users-server-smoke.php)	*/
$doorWorld = static fn(): array => [ $appData['/nino/auth/user'], (string) @file_get_contents( \Nino\Admin\Recovery::path( $appData ) ), \Nino\Filesystem::getFileContent( $appData, '/data/auth-tries.php', [] ) ];
$wrong = [];

foreach( [ 'äöüß, four units' => [ 'äöüß', 'short', [] ], '73 bytes' => [ str_repeat( 'a', 73 ), 'long', [ 72 ] ], 'a null byte' => [ "abcdefgh\0ijkl", 'invalid', [] ], 'nothing' => [ '', 'short', [] ] ] as $label => [ $pw, $reason, $params ] )
	foreach( [ 'recovery/reset' => [ 'mail' => 'resetme@example.com' ], 'recovery/create' => [ 'mail' => 'pwnew@example.com', 'confirm' => true ] ] as $action => $data ) {

		$before = $doorWorld();
		[ $status, $body ] = $recoveryCall( $action, $data + [ 'pw' => $pw ] );

		if( $status !== 400 || ( $body['code'] ?? '' ) !== 'recovery_password_'. $reason || ( $body['params'] ?? [] ) !== $params || $doorWorld() !== $before || \Nino\Auth::getUser( $appData, 'pwnew@example.com' ) !== false )
			$wrong[] = $label. ', '. $action. ': '. $status. ' '. ( $body['code'] ?? '-' );
	}

check( 'a password of four units, of 73 bytes, with a null byte or of none is refused 400 by reset and by create - "recovery_password_short", "..._long" with the 72 as param, "..._invalid" - and nothing is written'. ( $wrong === [] ? '' : ' - '. implode( '; ', $wrong ) ), $wrong === [] );

$wrong = [];

foreach( [ '72 bytes' => str_repeat( 'a', 72 ), 'four emoji, eight units' => '😀😀😀😀' ] as $label => $pw ) {

	[ $reset ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => $pw ] );
	$resetIn = is_array( \Nino\Auth::loginUser( $appData, 'resetme@example.com', $pw ) );
	[ $created ] = $recoveryCall( 'recovery/create', [ 'mail' => 'pwnew@example.com', 'pw' => $pw, 'confirm' => true ] );
	$createdIn = is_array( \Nino\Auth::loginUser( $appData, 'pwnew@example.com', $pw ) );
	ninoDeleteUser( $appData, 'pwnew@example.com' );

	if( $reset !== 200 || $resetIn === false || $created !== 200 || $createdIn === false )
		$wrong[] = $label;
}

check( '72 bytes and four emoji of two units are taken by reset and by create, and the password signs in'. ( $wrong === [] ? '' : ' - '. implode( '; ', $wrong ) ), $wrong === [] );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'a second password' ] );
check( '...and the account is given the password the later checks know', $status === 200 && password_verify( 'a second password', $appData['/nino/auth/user']['resetme@example.com']['pw'] ) === true );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// What exists is not measured: the recovery password of 100 bytes, set before the rule, opens the door
$hundred = str_repeat( 'R', 100 );
\Nino\Admin\Recovery::set( $appData, $hundred );
check( 'a recovery password of 100 bytes that is stored is verified by the door, as it was', \Nino\Admin\Recovery::verify( $appData, $hundred ) === 200 );
\Nino\Admin\Recovery::set( $appData, 'the real password' );
$resetLockout();

$accountsAfter = array_keys( $appData['/nino/auth/user'] );
[ $status ] = $recoveryCall( 'recovery/reset', [ 'mail' => 'resetme@example.com', 'pw' => 'yet another password' ], false );
check( 'with the session flag unset, reset is 401', $status === 401 && password_verify( 'a second password', $appData['/nino/auth/user']['resetme@example.com']['pw'] ) === true );
[ $status ] = $recoveryCall( 'recovery/create', [ 'mail' => 'unlocked@example.com', 'pw' => 'yet another password', 'confirm' => true ], false );
check( '...and so is create', $status === 401 && array_keys( $appData['/nino/auth/user'] ) === $accountsAfter );

/*	Nothing says a request carries strings, and this is the door that is open when
	nothing else is: its action was cast to a string, and 'action[]=x' is an "Array to
	string conversion" - a level the runtime treats as fatal, so a 500 for anybody who
	has fetched the page and its token. The workbench and the wizard read the action as
	a string or as none, and so does this page now: a posted array is no action. The
	harness records the warning and carries on where a request would have died, so the
	warnings are what is read back	*/
ninoWarnings();
$_POST['action'] = [ 'recovery/list' ];
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ] );
check( 'an array-shaped action is an unknown action to a recovery session that is open, not a 500', $status === 404 && ( $body['error'] ?? '' ) === 'unknown action' );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ] );
check( '...and to one that has not passed the secret, which is turned away like any other action', $status === 401 );
unset( $_POST['action'] );
check( '...with no "Array to string conversion" raised on the way', array_filter( ninoWarnings(), static fn( string $message ): bool => str_contains( $message, 'Array to string conversion' ) ) === [] );

\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );
ninoDeleteUser( $appData, 'resetme@example.com' );
ninoDeleteUser( $appData, 'fresh@example.com' );
$lockTries( [ 'resetme@example.com' => null ] );

echo "\n";


// --- Modules\Maintenance\Admin ---------------------------------------------

echo "Modules\\Maintenance\\Admin - the one switch, from the workbench\n";

[ $status, $body ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiStatus' );
check( 'apiStatus answers the current, unconfigured state', $status === 200 && $body['status'] === false && $body['retry'] === 3600 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => true, 'retry' => 120 ] );
check( 'apiSet accepts a valid switch', $status === 200 && $body['status'] === true && $body['retry'] === 120 );
check( '...and writes both keys to config.php', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/status'] === true
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/retry'] === 120 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiStatus' );
check( 'apiStatus reflects the just-saved state', $status === 200 && $body['status'] === true && $body['retry'] === 120 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => 'yes', 'retry' => 120 ] );
check( 'apiSet rejects a status that is not a bool', $status === 400 && ( $body['code'] ?? '' ) === 'bool' && ( $body['field'] ?? '' ) === 'status' && $body['error'] === 'status: expected true or false' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => false, 'retry' => 30 ] );
check( 'apiSet rejects a retry below its minimum', $status === 400 && ( $body['code'] ?? '' ) === 'int_range' && ( $body['field'] ?? '' ) === 'retry' && count( $body['params'] ?? [] ) === 2 && str_starts_with( $body['error'], 'retry: expected a whole number between ' ) );

[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => false, 'retry' => 999999999 ] );
check( 'apiSet rejects a retry above its maximum', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => false, 'retry' => 'nope' ] );
check( 'apiSet rejects a non-integer retry rather than casting it', $status === 400 );

check( 'a rejected field leaves config.php exactly as it was', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/status'] === true
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/retry'] === 120 );

// A real request through the shell: the switch writes through \Nino\Modules\Maintenance::set(), and the one line of the activity log is the function's
$maintenanceLogWas = $appData['/nino/admin/logs'] ?? true;
$maintenanceModulesWere = $appData['/nino/modules'];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Maintenance';
$appData['/nino/admin/logs'] = true;
$maintenanceLines = static fn( string $message ): int => count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ), static fn( string $line ): bool => str_ends_with( $line, '  '. $message ) ) );
$maintenanceOnBefore = $maintenanceLines( 'Switch maintenance on' );
$maintenanceOffBefore = $maintenanceLines( 'Switch maintenance off' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'status' => false, 'retry' => 600 ], 'maintenance/set' );
check( 'a switch through the shell is answered 200 and writes the status and the retry in one write', $status === 200 && \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/status'] === false
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/maintenance/retry'] === 600 );
check( '...and leaves exactly one line in the activity log, from the function and not a second one from the shell', $maintenanceLines( 'Switch maintenance off' ) === $maintenanceOffBefore + 1 );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'status' => true, 'retry' => 600 ], 'maintenance/set' );
check( '...the switch on leaves one line too, and no line of the other direction', $status === 200 && $maintenanceLines( 'Switch maintenance on' ) === $maintenanceOnBefore + 1 && $maintenanceLines( 'Switch maintenance off' ) === $maintenanceOffBefore + 1 );
$appData['/nino/admin/logs'] = $maintenanceLogWas;
$appData['/nino/modules'] = $maintenanceModulesWere;

// The panel draws its retry field from the answer, so the bounds the answer
// names are the ones apiSet holds a value to: both edges are taken, a second
// beyond either is refused
[ , $retryBounds ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiStatus' );
$retryTaken = function( int $retry ) use ( &$appData ): bool {
	return callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => true, 'retry' => $retry ] )[0] === 200;
};
check( 'the state names the retry bounds apiSet enforces', is_int( $retryBounds['min'] ?? null ) && is_int( $retryBounds['max'] ?? null )
	&& $retryTaken( $retryBounds['min'] ) && $retryTaken( $retryBounds['max'] )
	&& $retryTaken( $retryBounds['min'] - 1 ) === false && $retryTaken( $retryBounds['max'] + 1 ) === false );

// Back off, so the rest of the suite runs against a normal site
[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => false, 'retry' => 3600 ] );
check( 'switched back off for the rest of the suite', $status === 200 && $appData['/nino/maintenance/status'] === false );

// 401/403, the same way every other panel is checked
\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiStatus' );
check( 'apiStatus requires an authed _admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

ninoUser( $appData, 'noswitch@example.com', [ '/_admin/text/manage' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiStatus' );
check( 'apiStatus is 403 for an account without the permission', $status === 403 );
[ $status ] = callDev( $appData, \Nino\Modules\Maintenance\Admin::class, 'apiSet', [ 'status' => true, 'retry' => 120 ] );
check( '...apiSet too', $status === 403 );
ninoDeleteUser( $appData, 'noswitch@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

echo "\n";


// --- Dev\Users ------------------------------------------------------------

echo "Users - accounts with a role, deletion and the role change\n";

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'newdev@example.com', 'pw' => 'a-long-enough-password', 'role' => 'developer' ] );
check( 'apiCreate creates a user', $status === 200 );
check( 'the new user has the manage permission', \Nino\Auth::checkPermission( $appData, '/_admin/users/manage', 'newdev@example.com' ) === true );

// A non-manager account still gets full content access (elements/text/...),
// same as any admin account had before per-module permissions existed - only
// /_admin/users/manage is gated by the isManager checkbox
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'newcontenteditor@example.com', 'pw' => 'a-long-enough-password', 'role' => 'editor' ] );
check( 'apiCreate creates a non-manager user', $status === 200 );
check( 'a non-manager still has content-module access', \Nino\Auth::checkPermission( $appData, '/_admin/elements/manage', 'newcontenteditor@example.com' ) === true );
check( 'a non-manager does not have the manage permission', \Nino\Auth::checkPermission( $appData, '/_admin/users/manage', 'newcontenteditor@example.com' ) === false );
check( '...nor any structure or system panel', \Nino\Auth::checkPermission( $appData, '/_admin/config/manage', 'newcontenteditor@example.com' ) === false && \Nino\Auth::checkPermission( $appData, '/_admin/types/manage', 'newcontenteditor@example.com' ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'norole@example.com', 'pw' => 'a-long-enough-password', 'role' => 'wizard' ] );
check( 'apiCreate rejects an unknown role', $status === 400 );
ninoDeleteUser( $appData, 'newcontenteditor@example.com' );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'not-an-email', 'pw' => 'a-long-enough-password' ] );
check( 'apiCreate rejects an invalid mail', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'short@example.com', 'pw' => 'short' ] );
check( 'apiCreate rejects a too-short password', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'newdev@example.com', 'pw' => 'a-long-enough-password' ] );
check( 'apiCreate rejects a mail that already exists', $status === 409 );

[ , $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiList' );
check( 'the new user shows up in apiList, never a password hash', in_array( 'newdev@example.com', array_column( $body['users'], 'mail' ), true ) === true && isset( $body['users'][0]['pw'] ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiDelete', [ 'username' => 'dev@example.com' ] );
check( 'apiDelete refuses your own account', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiDelete', [ 'username' => 'newdev@example.com' ] );
check( 'apiDelete removes the user', $status === 200 );
check( 'the user is actually gone', isset( $appData['/nino/auth/user']['newdev@example.com'] ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiDelete', [ 'username' => 'newdev@example.com' ] );
check( 'apiDelete 404s for an already-gone user', $status === 404 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'permsdev@example.com', 'pw' => 'a-long-enough-password' ] );
check( 'apiCreate creates an account without a role - one that may only edit its own profile', $status === 200 && \Nino\Auth::getUser( $appData, 'permsdev@example.com' )['role'] === '' && \Nino\Auth::checkPermission( $appData, '/_admin/elements/manage', 'permsdev@example.com' ) === false );

// A name that is no string is a refusal, not a 500: the activity log asked for the
// raw value and concatenated an array
ninoWarnings();
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiLogoutAll', [ 'username' => [ 'dev@example.com' ] ] );
check( 'users/logoutall with an array for the name is 400', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiLogoutAll', [ 'username' => [ 'a' => [ 'b' ] ] ] );
check( '...whatever the array holds', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiLogoutAll', [ 'username' => 5 ] );
check( '...and a number for the name', $status === 400 );
$conversions = static fn( array $posted ): array => array_filter( ninoWarnings(), static fn( string $message ): bool => str_contains( $message, 'Array to string conversion' ) );
\Nino\Modules\Users\Admin::log( 'users/logoutall', [ 'username' => [ 'x' ] ] );
check( '...and the line the log asks for is made of it without a conversion', $conversions( [] ) === [] );
$logged = [];
$bait = [ 'username' => [ 'x' ], 'role' => [ 'x' ], 'type' => [ 'x' ], 'uri' => [ 'x' ], 'key' => [ 'x' ], 'newKey' => [ 'x' ], 'id' => [ 'x' ], 'originalKey' => [ 'x' ], 'locale' => [ 'x' ], 'targetLocale' => [ 'x' ], 'renames' => [ 'x' ] ];
foreach( [
	\Nino\Modules\Users\Admin::class 							=> [ 'users/create', 'users/delete', 'users/save', 'users/status', 'users/role' ],
	\Nino\Modules\Users\Lockout::class 						=> [ 'lockout/unlock' ],
	\Nino\Modules\Users\Roles::class 							=> [ 'roles/save', 'roles/delete' ],
	\Nino\Modules\Elements\Admin::class 						=> [ 'elements/save', 'elements/uploadimage', 'elements/removeimage', 'elements/delete' ],
	\Nino\Modules\Elements\Types::class 						=> [ 'types/save', 'types/create' ],
	\Nino\Modules\Images\Admin::class 							=> [ 'images/upload', 'images/remove', 'images/alt' ],
	\Nino\Modules\Images\Slots::class 							=> [ 'slots/create', 'slots/save', 'slots/delete' ],
	\Nino\Modules\Language\Admin::class 						=> [ 'language/addlocale' ],
	\Nino\Modules\Language\Translations::class 			=> [ 'translations/import' ],
	\Nino\Modules\Routes\Admin::class 							=> [ 'routes/savetexts' ],
	\Nino\Modules\Text\Keys::class 								=> [ 'keys/create', 'keys/save', 'keys/rename', 'keys/delete' ],
	\Nino\Modules\Navigation\Admin::class 					=> [ 'navs/save', 'navs/delete' ],
] as $class => $actions )
	foreach( $actions as $action )
		$logged[] = $class::log( $action, $bait + ( $action === 'keys/save' ? [ 'format' => 'x' ] : [] ) );
check( '...as is that of every other panel that names a posted value in it', $conversions( [] ) === [] && count( $logged ) === 29 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'unknown@example.com', 'role' => 'editor' ] );
check( 'apiSetRole 404s for an unknown user', $status === 404 );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'permsdev@example.com', 'role' => 'wizard' ] );
check( 'apiSetRole rejects a role the config does not have', $status === 400 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'permsdev@example.com', 'role' => 'editor' ] );
check( 'apiSetRole hands out a role', $status === 200 && $body['role'] === 'editor' && \Nino\Auth::getUser( $appData, 'permsdev@example.com' )['role'] === 'editor' );
check( 'the role\'s permissions took effect', \Nino\Auth::checkPermission( $appData, '/_admin/elements/manage', 'permsdev@example.com' ) === true );
check( 'a permission the role lacks stays denied', \Nino\Auth::checkPermission( $appData, '/_admin/types/manage', 'permsdev@example.com' ) === false );

[ , $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiList' );
$listed = $body['users'][ array_search( 'permsdev@example.com', array_column( $body['users'], 'mail' ), true ) ];
check( 'apiList exposes the role and the roles there are, never a password hash', $listed['role'] === 'editor' && isset( $listed['pw'] ) === false && array_column( $body['roles'], 'id' ) === [ 'editor', 'developer' ] && array_column( $body['roles'], 'label' ) === [ 'Editor', 'Developer' ] );

echo "\n";


// --- Roles ----------------------------------------------------------------

echo "Roles - named permission sets, edited on a tab of the Users panel\n";

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiList' );
check( 'apiList lists the two default roles with how many accounts hold each', $status === 200 && array_column( $body['roles'], 'id' ) === [ 'editor', 'developer' ] && $body['roles'][0]['users'] === 1 && $body['roles'][1]['users'] === 0 );
check( 'apiList offers every declared permission, grouped like the navigation - tabs included, the manage permission once', in_array( [ 'perm' => '/_admin/types/manage', 'label' => '/_admin/nav/types', 'group' => 'structure', 'offered' => true ], $body['permOptions'], true ) === true
	&& in_array( [ 'perm' => '/_admin/users/manage', 'label' => '/_admin/users/label/permissions-manage', 'group' => 'system', 'offered' => true ], $body['permOptions'], true ) === true
	&& in_array( [ 'perm' => '/_admin/lockout/manage', 'label' => '/_admin/nav/lockout', 'group' => 'system', 'offered' => true ], $body['permOptions'], true ) === true
	&& in_array( [ 'perm' => '/_admin/translations/manage', 'label' => '/_admin/nav/translations', 'group' => 'system', 'offered' => true ], $body['permOptions'], true ) === true
	&& count( array_filter( $body['permOptions'], fn( array $o ): bool => $o['perm'] === '/_admin/users/manage' ) ) === 1
	&& array_values( array_filter( $body['permOptions'], fn( array $o ): bool => $o['perm'] === '/_admin/recoverypw/manage' ) ) === [ [ 'perm' => '/_admin/recoverypw/manage', 'label' => '/_admin/nav/recoverypw', 'group' => 'system', 'offered' => true ] ] );
check( 'apiList names the groups in the rail\'s order with \'other\' last, and every offered permission sits in one of them', ( $body['groups'] ?? null ) === [ ...\Nino\Admin\Panels::GROUPS, 'other' ]
	&& array_diff( array_column( $body['permOptions'], 'group' ), $body['groups'] ?? [] ) === [] );

// A permission an account carries directly, with no panel and no role behind
// it, is in force just the same - so it is on the list, marked as offered by
// nothing, and a role save cannot quietly wash it out of the installation
$strayAppData = $appData;
$strayAppData['/nino/auth/user']['stray@example.com'] = [ 'perms' => [ '/_admin/legacy/manage' ] ];
check( 'a permission held by an account alone is listed too, as offered by nothing', in_array( [ 'perm' => '/_admin/legacy/manage', 'label' => '/_admin/legacy/manage', 'group' => 'other', 'offered' => false ], \Nino\Modules\Users\Admin::permOptions( $strayAppData ), true ) === true );
check( 'full access is never one of them - it is its own control', in_array( '/*', \Nino\Modules\Users\Admin::permsInUse( $strayAppData ), true ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'Not A Slug', 'label' => 'X', 'perms' => [] ] );
check( 'apiSave rejects an id that is not a slug', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => '', 'perms' => [] ] );
check( 'apiSave rejects an empty name', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => 'not-an-array' ] );
check( 'apiSave rejects a non-array perms value', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', 42 ] ] );
check( 'apiSave rejects a perms array with a non-string entry', $status === 400 );

// Checked for shape rather than against a list: the scoped permissions (see
// \Nino\Admin\Admin::scoped()) are one string per action, field and text key,
// so there is nothing to enumerate. A string no permission check could ever
// match is still refused, and by name - dropping it silently is how a role
// comes back missing what was just typed into it
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', 'not a perm' ] ] );
check( 'apiSave refuses a string that is not shaped like a permission', $status === 400 );
check( '...naming it, so the typo can be found', str_contains( (string) ( $body['error'] ?? '' ), 'not a perm' ) );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', '/_admin/elements/services/update/title' ], 'create' => true ] );
check( 'apiSave keeps a well-formed permission no panel offers', $status === 200 && $body['perms'] === [ '/_admin/elements/manage', '/_admin/elements/services/update/title' ] && $body['users'] === 0 );
check( 'the role landed in config.php', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles']['reviewer'] === [ 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', '/_admin/elements/services/update/title' ] ] );
// A role saved as the form sends it without a change - what it holds, in the order it holds it - stays as it is, byte for byte
$rolesBefore = serialize( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles'] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', '/_admin/elements/services/update/title' ] ] );
check( 'a role saved without a change is byte-equal to what it was', $status === 200 && serialize( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles'] ) === $rolesBefore );
// The form that makes a new role marks its request: an id that is taken is refused, and the role that holds it is as it was, byte for byte
$rolesBefore = serialize( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles'] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Overwritten', 'perms' => [], 'create' => true ] );
check( 'apiSave of a new role with an id that is taken is a 409 with its code, for the field "id"', $status === 409 && ( $body['code'] ?? '' ) === 'roles_id_taken' && ( $body['field'] ?? '' ) === 'id' );
check( '...and the role that holds the id, and every other, is byte-equal to what it was', serialize( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles'] ) === $rolesBefore );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'brandnew', 'label' => 'Brand new', 'perms' => [], 'create' => true ] );
check( '...a free id with the mark is created', $status === 200 && isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles']['brandnew'] ) );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage' ] ] );
check( '...and the same request without the mark changes the role, as it always did', $status === 200 );
check( 'a wildcard segment is a permission too', callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/text/update/page-home/*' ] ] )[0] === 200 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/elements/manage', '/*' ] ] );
check( 'full access stands alone - it covers everything else already', $status === 200 && $body['perms'] === [ '/*' ] );

// The two refusals: the account making the change keeps the manage
// permission, and some account keeps full access. dev@example.com relies on
// the Developer role alone for this, the way the wizard's root account does -
// and has to be the last full access there is, so the Backup section's
// account above goes first
ninoDeleteUser( $appData, 'admin@example.com' );
$appData['/nino/auth/user']['dev@example.com']['perms'] = [];
\Nino\Auth::setRole( $appData, 'dev@example.com', 'developer' );
check( 'the signed-in account now holds full access through its role only', \Nino\Auth::checkPermission( $appData, '/_admin/users/manage' ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'developer', 'label' => 'Developer', 'perms' => [ '/_admin/elements/manage' ] ] );
check( 'a change that would take the manage permission from your own account is refused', $status === 409 && $appData['/nino/auth/roles']['developer']['perms'] === [ '/*' ] );

callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/text/manage' ] ] );
ninoUser( $appData, 'mgr@example.com', [ '/_admin/users/manage', '/_admin/text/manage' ], 'a-long-enough-password' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'developer', 'label' => 'Developer', 'perms' => [ '/_admin/elements/manage', '/_admin/users/manage' ] ] );
check( 'a change that would leave no account with full access is refused - to a manager without full access as the change of a role beyond it', $status === 403 && $appData['/nino/auth/roles']['developer']['perms'] === [ '/*' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'dev@example.com', 'role' => 'editor' ] );
check( 'nor may the last full access be handed away through a role change - it is an account beyond the manager', $status === 403 && \Nino\Auth::getUser( $appData, 'dev@example.com' )['role'] === 'developer' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiDelete', [ 'username' => 'dev@example.com' ] );
check( 'nor deleted - the role counts, not just the account\'s own permissions: an account beyond the manager', $status === 403 && \Nino\Auth::getUser( $appData, 'dev@example.com' ) !== false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/text/manage' ] ] );
check( 'a manager without full access still edits a role it holds in full', $status === 200 );

// Granting is bounded by holding (see Roles::notHeld()). The detour a manager
// could take to full access - write a full-access role, create an account
// holding it with a password of its choosing, sign in as that - is refused
// at every step, and so is the narrower version of the same move with any
// permission the manager does not hold itself
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'super', 'label' => 'Super', 'perms' => [ '/*' ], 'create' => true ] );
check( 'a manager may not write a role holding a permission it does not hold itself', $status === 403 && isset( $appData['/nino/auth/roles']['super'] ) === false );
check( '...and the refusal names the permission', str_contains( (string) ( $body['error'] ?? '' ), '/*' ) );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'reviewer', 'label' => 'Reviewer', 'perms' => [ '/_admin/text/manage', '/_admin/elements/manage' ] ] );
check( 'nor add one to a role that exists', $status === 403 && $appData['/nino/auth/roles']['reviewer']['perms'] === [ '/_admin/text/manage' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'detour@example.com', 'pw' => 'a-long-enough-password', 'role' => 'developer' ] );
check( 'nor create an account with a role wider than its own', $status === 403 && \Nino\Auth::getUser( $appData, 'detour@example.com' ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'detour@example.com', 'pw' => 'a-long-enough-password', 'role' => 'reviewer' ] );
check( '...while one holding only what the manager holds is created', $status === 200 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'detour@example.com', 'role' => 'developer' ] );
check( 'nor move an account onto such a role', $status === 403 && \Nino\Auth::getUser( $appData, 'detour@example.com' )['role'] === 'reviewer' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'developer', 'label' => 'Developers', 'perms' => [ '/*' ] ] );
check( 'a role it may not widen it may not rename either - it holds what the manager does not', $status === 403 && $appData['/nino/auth/roles']['developer']['label'] === 'Developer' && $appData['/nino/auth/roles']['developer']['perms'] === [ '/*' ] );
ninoDeleteUser( $appData, 'detour@example.com' );

// Holding fewer permissions is not always holding less: a panel permission
// with no scoped one beside it allows the whole panel, one with a scoped
// one only what that names (see \Nino\Admin\Admin::isScoped()). So a set
// that opens a panel without describing it in detail may not come into
// being at the hands of an account that is described in detail for it -
// as a role, as an account's role, or as an account's password
$elementsDoor = '/_admin/elements/manage';
$elementsOne 	= '/_admin/elements/testtype/insert';
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'lead', 'label' => 'Lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $elementsDoor, $elementsOne ], 'create' => true ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'plainlead', 'label' => 'Plain lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $elementsDoor ], 'create' => true ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'wide', 'label' => 'Wide', 'perms' => [ $elementsDoor ], 'create' => true ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'described', 'label' => 'Described', 'perms' => [ $elementsDoor, $elementsOne ], 'create' => true ] );
\Nino\Auth::insertUser( $appData, 'lead@example.com', 'lead password', [], 'lead' );
\Nino\Auth::insertUser( $appData, 'plainlead@example.com', 'plainlead password', [], 'plainlead' );
\Nino\Auth::insertUser( $appData, 'widehold@example.com', 'widehold password', [], 'wide' );
\Nino\Auth::insertUser( $appData, 'describedhold@example.com', 'describedhold password', [], 'described' );
$storedRoles = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles'] ?? [];
$rolesBefore = $storedRoles();

\Nino\Auth::loginUser( $appData, 'lead@example.com', 'lead password' );
check( 'the fixture: the lead is described in detail for the elements panel, the plain lead is not', \Nino\Admin\Admin::isScoped( $appData, '/_admin/elements/' ) === true
	&& \Nino\Auth::checkPermission( $appData, '/_admin/elements/other/insert' ) === false );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'lead', 'label' => 'Lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $elementsDoor ] ] );
check( 'a role may not drop its own scoped entry - the door alone allows the whole panel', $status === 403 && ( $body['code'] ?? '' ) === 'roles_grant_too_wide_scoped' );
check( '...and the stored roles are as they were', $storedRoles() === $rolesBefore );
check( '...the refusal names the panel', str_contains( (string) ( $body['error'] ?? '' ), '/_admin/elements/' ) );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor ], 'create' => true ] );
check( 'nor write a new role holding only the door it holds', $status === 403 && ( $body['code'] ?? '' ) === 'roles_grant_too_wide_scoped' && isset( $storedRoles()['door'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor, '/_admin/elements/*' ], 'create' => true ] );
check( '...nor with a blanket the lead does not hold', $status === 403 && isset( $storedRoles()['door'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ '/*' ], 'create' => true ] );
check( '...nor full access', $status === 403 && isset( $storedRoles()['door'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor, $elementsOne ], 'create' => true ] );
check( 'a role described in detail within what the lead holds is written', $status === 200 && $storedRoles()['door']['perms'] === [ $elementsDoor, $elementsOne ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiDelete', [ 'id' => 'door' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'wide', 'label' => 'Wide, relabelled', 'perms' => [ $elementsDoor ] ] );
check( 'a role that is wide for a panel the lead holds in detail only is not the lead\'s to relabel', $status === 403 && $storedRoles()['wide']['label'] === 'Wide' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'described', 'label' => 'Described', 'perms' => [ $elementsDoor ] ] );
check( 'a described role is not widened by the lead, whoever holds it', $status === 403 && $storedRoles()['described']['perms'] === [ $elementsDoor, $elementsOne ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'viawide@example.com', 'pw' => 'a-long-enough-password', 'role' => 'wide' ] );
check( 'the lead creates no account with a role that allows the whole panel', $status === 403 && ( $body['code'] ?? '' ) === 'users_role_too_wide_scoped' && \Nino\Auth::getUser( $appData, 'viawide@example.com' ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'viadescribed@example.com', 'pw' => 'a-long-enough-password', 'role' => 'described' ] );
check( '...while a role described within its own is handed out', $status === 200 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'viadescribed@example.com', 'role' => 'wide' ] );
check( 'nor sets such a role on an account', $status === 403 && ( $body['code'] ?? '' ) === 'users_role_too_wide_scoped' && \Nino\Auth::getUser( $appData, 'viadescribed@example.com' )['role'] === 'described' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSave', [ 'username' => 'widehold@example.com', 'mail' => 'widehold@example.com', 'pw' => 'a password of my choosing' ] );
check( 'nor sets the password of an account that holds it - the account is beyond the lead', $status === 403 && ( $body['code'] ?? '' ) === 'users_account_beyond_scoped' && password_verify( 'widehold password', \Nino\Auth::getUser( $appData, 'widehold@example.com' )['pw'] ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSave', [ 'username' => 'describedhold@example.com', 'mail' => 'describedhold@example.com', 'pw' => 'a password of my choosing' ] );
check( '...while the password of an account described within its own is set', $status === 200 );

// A role is not the account's only source of permissions: taking it away
// leaves what the account holds of its own
$appData['/nino/auth/user']['viadescribed@example.com']['perms'] = [ $elementsDoor ];
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/user' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'viadescribed@example.com', 'role' => '' ] );
check( 'a role is not taken from an account whose own permissions are then wide', $status === 403 && ( $body['code'] ?? '' ) === 'users_role_too_wide_scoped' && \Nino\Auth::getUser( $appData, 'viadescribed@example.com' )['role'] === 'described' );
$appData['/nino/auth/user']['viadescribed@example.com']['perms'] = [];
\Nino\AppData::writeContentData( $appData, [ '/nino/auth/user' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiSetRole', [ 'username' => 'viadescribed@example.com', 'role' => '' ] );
check( '...and is taken from one that is then holding nothing', $status === 200 );

// A door and a blanket describe nothing in detail; a scoped entry does
check( 'isDescribed asks the definition of a list: the door and a blanket do not describe a panel, a scoped entry does', \Nino\Admin\Admin::isDescribed( [ $elementsDoor, '/_admin/elements/*' ], '/_admin/elements/' ) === false
	&& \Nino\Admin\Admin::isDescribed( [ $elementsDoor, $elementsOne ], '/_admin/elements/' ) === true );

// Only an account that holds the whole panel widens a role for it: not one
// that lost the door (a lead narrowed to managing users), nor a manager who
// never had it
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock', 'perms' => [ $elementsDoor, $elementsOne ], 'create' => true ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'lead', 'label' => 'Lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM ] ] );
\Nino\Auth::loginUser( $appData, 'lead@example.com', 'lead password' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock', 'perms' => [ $elementsDoor ] ] );
check( 'a manager without the panel turns a described role into the whole panel - refused, as a role beyond it (it holds the door and an entry the manager lacks)', $status === 403 && ( $body['code'] ?? '' ) === 'roles_role_beyond' && $storedRoles()['sock']['perms'] === [ $elementsDoor, $elementsOne ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock, relabelled', 'perms' => [ $elementsDoor, $elementsOne ] ] );
check( '...nor is relabelling it, with a panel that is not the lead\'s', $status === 403 && $storedRoles()['sock']['label'] === 'Sock' );

// A blanket lifts the limit: the account holds the whole panel
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'lead', 'label' => 'Lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $elementsDoor, '/_admin/elements/*', $elementsOne ] ] );
\Nino\Auth::loginUser( $appData, 'lead@example.com', 'lead password' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock', 'perms' => [ $elementsDoor ] ] );
check( 'an account holding a blanket of the panel beside a scoped entry writes the door-only role', $status === 200 && $storedRoles()['sock']['perms'] === [ $elementsDoor ] );

// A panel with nothing to offer right now is a panel all the same: the
// guards read its prefix, not its list
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'lead', 'label' => 'Lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $elementsDoor, $elementsOne ] ] );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock', 'perms' => [ $elementsDoor, $elementsOne ] ] );
rename( $sandbox. '/private/elements/testtype.php', $sandbox. '/private/elements/testtype.off' );
check( 'the fixture: the elements panel offers no scope without a type, and the guards\' list keeps it', in_array( '/_admin/elements/', array_column( \Nino\Modules\Users\Admin::scopeOptions( $appData ), 'scope' ), true ) === false
	&& in_array( '/_admin/elements/', array_column( \Nino\Modules\Users\Admin::scopeOptions( $appData, true ), 'scope' ), true ) === true );
\Nino\Auth::loginUser( $appData, 'lead@example.com', 'lead password' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'sock', 'label' => 'Sock', 'perms' => [ $elementsDoor ] ] );
check( 'a door-only role is refused although the panel has no type to name', $status === 403 && ( $body['code'] ?? '' ) === 'roles_grant_too_wide_scoped' && $storedRoles()['sock']['perms'] === [ $elementsDoor, $elementsOne ] );
rename( $sandbox. '/private/elements/testtype.off', $sandbox. '/private/elements/testtype.php' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// The same for the text panel: another scope, the same behaviour
$textDoor = \Nino\Modules\Text\Admin::MANAGE_PERM;
$textOne 	= '/_admin/text/update/template/page-home/*';
$scopes 	= array_column( \Nino\Modules\Users\Admin::scopeOptions( $appData ), 'scope' );
check( 'the scopes there are come from the panels, and the text panel is one of them', in_array( '/_admin/text/', $scopes, true ) === true && in_array( '/_admin/elements/', $scopes, true ) === true );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'textlead', 'label' => 'Text lead', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $textDoor, $textOne ], 'create' => true ] );
\Nino\Auth::insertUser( $appData, 'textlead@example.com', 'textlead password', [], 'textlead' );
\Nino\Auth::loginUser( $appData, 'textlead@example.com', 'textlead password' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'textdoor', 'label' => 'Text door', 'perms' => [ $textDoor ], 'create' => true ] );
check( 'a role holding only the door of the text panel is refused the same way, naming that panel', $status === 403 && ( $body['code'] ?? '' ) === 'roles_grant_too_wide_scoped' && str_contains( (string) ( $body['error'] ?? '' ), '/_admin/text/' ) );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'textdoor', 'label' => 'Text door', 'perms' => [ \Nino\Modules\Users\Admin::MANAGE_PERM, $textDoor, $textOne ], 'create' => true ] );
check( '...and one described within what it holds is written', $status === 200 );

// An account that is not described in detail for a panel holds all of it,
// and may hand out all of it; full access is never limited
\Nino\Auth::loginUser( $appData, 'plainlead@example.com', 'plainlead password' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor ], 'create' => true ] );
check( 'a manager with no scoped permission writes the door-only role', $status === 200 && $storedRoles()['door']['perms'] === [ $elementsDoor ] );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Admin::class, 'apiCreate', [ 'mail' => 'viadoor@example.com', 'pw' => 'a-long-enough-password', 'role' => 'door' ] );
check( '...creates an account with it', $status === 200 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor, $elementsOne ] ] );
check( '...but describes none in detail, which is a permission it does not hold', $status === 403 && ( $body['code'] ?? '' ) === 'roles_grant_too_wide' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'door', 'label' => 'Door', 'perms' => [ $elementsDoor ] ] );
check( 'full access widens any role, as before', $status === 200 && $storedRoles()['door']['perms'] === [ $elementsDoor ] );
foreach( [ 'viadoor@example.com', 'viadescribed@example.com', 'lead@example.com', 'plainlead@example.com', 'widehold@example.com', 'describedhold@example.com', 'textlead@example.com' ] as $mail )
	ninoDeleteUser( $appData, $mail );
foreach( [ 'door', 'sock', 'lead', 'plainlead', 'wide', 'described', 'textlead', 'textdoor' ] as $role )
	callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiDelete', [ 'id' => $role ] );

[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiDelete', [ 'id' => 'nope' ] );
check( 'apiDelete 404s for an unknown role', $status === 404 );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiDelete', [ 'id' => 'editor' ] );
check( 'apiDelete refuses a role an account holds', $status === 409 && isset( $appData['/nino/auth/roles']['editor'] ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiDelete', [ 'id' => 'reviewer' ] );
check( 'apiDelete removes a role nobody holds', $status === 200 && isset( $appData['/nino/auth/roles']['reviewer'] ) === false && isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/auth/roles']['reviewer'] ) === false );

ninoDeleteUser( $appData, 'mgr@example.com' );
ninoDeleteUser( $appData, 'permsdev@example.com' );
$appData['/nino/auth/user']['dev@example.com']['perms'] = [ '/*' ];
\Nino\Auth::setRole( $appData, 'dev@example.com', '' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

echo "\n";


// --- Log: the key of a line, and who may read the lines -----------------

echo "Log - the key of a line is the day and its place in that day's file, and who may call logs/list\n";

$appData['/nino/admin/logs'] = true;
$logsDirKey	= (string) ( new ReflectionClassConstant( '\Nino\Modules\Logs\Admin', 'LOGS_DIR' ) )->getValue();
$logsDir		= \Nino\Filesystem::path( $appData, $logsDirKey );

// A directory of its own for these checks: the lines the sections before this one recorded are not the ones asked about
\Nino\Filesystem::removeDir( $logsDir );
mkdir( $logsDir, 0755, true );

$logDay = static fn( int $ago ): string => date( 'Y-m-d', strtotime( '-'. $ago. ' days' ) );
$logToday = date( 'Y-m-d' );
$logDayA = $logDay( 3 );
$logDayB = $logDay( 2 );

// A day's file as record() leaves it: the stub, then the lines joined by a line break, in base64
$writeDay = static function( string $day, array $lines ) use ( $logsDir ): void {
	file_put_contents( $logsDir. '/'. $day. '.php', \Nino\Admin\Recovery::STUB_PREFIX. base64_encode( implode( "\n", $lines ) ). \Nino\Admin\Recovery::STUB_SUFFIX );
};

// What the files hold, read by hand: every line of every day's file, the oldest day first, and the key each one has
$readDays = static function() use ( $logsDir ): array {
	$files = glob( $logsDir. '/*.php' ) ?: [];
	sort( $files );
	$stored = [];
	foreach( $files as $file )
		if( preg_match( '/^\d{4}-\d{2}-\d{2}$/', basename( $file, '.php' ) ) === 1 ) {
			$raw = base64_decode( substr( (string) file_get_contents( $file ), strlen( \Nino\Admin\Recovery::STUB_PREFIX ), -strlen( \Nino\Admin\Recovery::STUB_SUFFIX ) ) );
			foreach( $raw === '' ? [] : explode( "\n", $raw ) as $at => $line )
				$stored[] = [ basename( $file, '.php' ). '.'. ( $at + 1 ), $line ];
		}
	return $stored;
};

$logList = static function() use ( &$appData ): array {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'logs/list' );
	return [ $status, is_array( $body ) === true ? $body : [] ];
};

$writeDay( $logDayA, [ $logDayA. ' 08:00  a@example.com  Login', $logDayA. ' 09:30  b@example.com  Save Text /one', $logDayA. ' 17:45  a@example.com  Save Text /two' ] );
$writeDay( $logDayB, [ $logDayB. ' 07:15  b@example.com  Login', $logDayB. ' 07:20  b@example.com  Save Text /one' ] );
// What is no day's file is not read: a file with another name
file_put_contents( $logsDir. '/notes.php', \Nino\Admin\Recovery::STUB_PREFIX. base64_encode( 'a line of a file that is no day' ). \Nino\Admin\Recovery::STUB_SUFFIX );

\Nino\Modules\Logs\Admin::record( $appData, 'c@example.com', 'First of today' );
\Nino\Modules\Logs\Admin::record( $appData, 'c@example.com', 'Second of today' );

[ $status, $body ] = $logList();
$stored = $readDays();

check( 'logs/list answers 200 with the lines and, beside them, the keys', $status === 200 && is_array( $body['lines'] ?? null ) === true && is_array( $body['keys'] ?? null ) === true && array_keys( $body ) === [ 'lines', 'keys' ] );
check( '...the keys have the length of the lines, and the key of a line is the day of its file and its place in that file, counted from 1: the most recent first, as the lines are',
	count( $body['keys'] ) === count( $body['lines'] ) && count( $body['lines'] ) === 7
	&& $body['keys'] === [ $logToday. '.2', $logToday. '.1', $logDayB. '.2', $logDayB. '.1', $logDayA. '.3', $logDayA. '.2', $logDayA. '.1' ]
	&& $body['lines'][0] === date( 'Y-m-d H:i' ). '  c@example.com  Second of today' && $body['lines'][2] === $logDayB. ' 07:20  b@example.com  Save Text /one' && $body['lines'][6] === $logDayA. ' 08:00  a@example.com  Login' );
check( '...a file that is no day\'s is not read: none of its lines and none of its keys are there', in_array( 'a line of a file that is no day', $body['lines'], true ) === false && count( array_filter( $body['keys'], static fn( string $key ): bool => str_starts_with( $key, 'notes' ) ) ) === 0 );
check( '...every key has the form day.number, and no two lines have the same one', count( array_filter( $body['keys'], static fn( mixed $key ): bool => is_string( $key ) === true && preg_match( '/^\d{4}-\d{2}-\d{2}\.\d+$/', $key ) === 1 ) ) === 7 && count( array_unique( $body['keys'] ) ) === 7 );
check( '...the numbering of every day starts at 1, whatever the days before it hold', in_array( $logDayA. '.1', $body['keys'], true ) === true && in_array( $logDayB. '.1', $body['keys'], true ) === true && in_array( $logToday. '.1', $body['keys'], true ) === true && in_array( $logDayB. '.3', $body['keys'], true ) === false );
check( '...and the keys name the lines the files hold: the pairs are the ones read from the files by hand', array_map( null, array_reverse( array_column( $stored, 0 ) ), array_reverse( array_column( $stored, 1 ) ) ) === array_map( null, $body['keys'], $body['lines'] ) );
check( 'the lines themselves are what the files hold, most recent first, byte for byte: keys are an addition', json_encode( $body['lines'] ) === json_encode( array_reverse( array_column( $stored, 1 ) ) )
	&& $body['lines'] === \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) );

// A line recorded afterwards changes no earlier key
$before = array_combine( $body['keys'], $body['lines'] );
\Nino\Modules\Logs\Admin::record( $appData, 'c@example.com', 'Third of today' );
[ $status, $after ] = $logList();
$afterPairs = array_combine( $after['keys'], $after['lines'] );
check( 'a line recorded afterwards changes no earlier key: every key names the line of the text it named, and the new line has the next place of today', $status === 200 && count( $after['keys'] ) === 8
	&& array_intersect_key( $afterPairs, $before ) === $before && $after['keys'][0] === $logToday. '.3' && str_ends_with( $after['lines'][0], '  c@example.com  Third of today' ) );

// A day that expires takes its own keys with it and renumbers nothing else
unlink( $logsDir. '/'. $logDayA. '.php' );
[ , $expired ] = $logList();
check( 'a day that is dropped takes its own keys with it, and no key of another day moves', array_combine( $expired['keys'], $expired['lines'] ) === array_diff_key( $afterPairs, array_flip( [ $logDayA. '.1', $logDayA. '.2', $logDayA. '.3' ] ) ) );

// No line, no key; a file that holds none is no day
$writeDay( $logDayA, [] );
unlink( $logsDir. '/'. $logToday. '.php' );
unlink( $logsDir. '/'. $logDayB. '.php' );
[ $status, $empty ] = $logList();
check( 'a log with no line answers lines and keys as two empty lists', $status === 200 && $empty === [ 'lines' => [], 'keys' => [] ] );

// Who may call it: the same four questions as for the slots, with real requests through the dispatcher
$writeDay( $logDayB, [ $logDayB. ' 07:15  b@example.com  Login' ] );
ninoUser( $appData, 'logsright@example.com', [ \Nino\Modules\Logs\Admin::VIEW_PERM ] );
\Nino\Auth::logoutUser( $appData );
[ $sessionStatus, $sessionBody ] = $logList();
ninoUser( $appData, 'logswrong@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $rightStatus, $rightBody ] = $logList();
\Nino\Auth::loginUser( $appData, 'logsright@example.com', 'correct horse battery staple' );
[ $tokenStatus, $tokenBody ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'logs/list', 403 );
[ $viewStatus, $viewBody ] = $logList();
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $fullStatus, $fullBody ] = $logList();

check( 'logs/list with no session is a 401 with the code "session", and answers no line and no key', $sessionStatus === 401 && ( $sessionBody['code'] ?? '' ) === 'session' && isset( $sessionBody['lines'] ) === false && isset( $sessionBody['keys'] ) === false );
check( '...with an account that does not hold the right to read the log it is a 403, "not allowed", and answers no line and no key', $rightStatus === 403 && ( $rightBody['error'] ?? '' ) === 'not allowed' && isset( $rightBody['lines'] ) === false && isset( $rightBody['keys'] ) === false );
check( '...with a token the csrf guard refused it is a 403 and is not looked at', $tokenStatus === 403 && isset( $tokenBody['lines'] ) === false && isset( $tokenBody['keys'] ) === false );
// The sign-ins of the accounts made here are lines of today, before the one of the day written by hand
$readable = static fn( array $answer ): bool => count( $answer['lines'] ) === count( $answer['keys'] ) && count( $answer['lines'] ) >= 1 && end( $answer['lines'] ) === $logDayB. ' 07:15  b@example.com  Login' && end( $answer['keys'] ) === $logDayB. '.1'
	&& array_values( array_unique( array_map( static fn( string $key ): string => substr( $key, 0, 10 ), array_slice( $answer['keys'], 0, -1 ) ) ) ) === [ $logToday ];
check( '...with the right to read the log it is a 200 with the lines and the keys, and so it is with full access', $viewStatus === 200 && $readable( $viewBody ) === true && $fullStatus === 200 && $readable( $fullBody ) === true && count( $fullBody['lines'] ) === count( $viewBody['lines'] ) + 1 );

ninoDeleteUser( $appData, 'logsright@example.com' );
ninoDeleteUser( $appData, 'logswrong@example.com' );

echo "\n";


// --- Final: unauthed guard sanity check across every module -------------

echo "Every module rejects an unauthed request\n";

\Nino\Auth::logoutUser( $appData );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiList' ] );
check( 'apiList requires an authed _admin session, same as every other module', $status === 401 );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
check( '...apiNow too', $status === 401 );

ninoDone( $appData );
