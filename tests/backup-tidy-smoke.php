<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-tidy-smoke.php		Dependency-free smoke test for what a restore leaves behind. The lock file of a file the restore removes stays where it is: a process
 *											that waits for it and a process that comes after it are not both let in (two processes, signal files, the lock of the file taken by the
 *											sweep itself). The copy a restore that was killed left beside a file is taken away by the next restore, and only that: the copy of a
 *											writer that is at work, a file of that name in a folder the restore does not write, a file that no file of the archive is the copy of
 *											stay, and the restore does not stop where a leftover cannot be removed - as a user who may not remove it, and under open_basedir.
 *											Runs against isolated sandbox directories, never touches the real project data.
 *
 *	Usage: php tests/backup-tidy-smoke.php
 */

// A feature with a callback of the restore, which turns the faults of a test on after the archive is unpacked
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/backup-sweep' );

require __DIR__. '/harness.php';
require_once __DIR__. '/fixtures/faultfs.php';

// The files a test makes a moment before it restores are older than the list the restore makes: the second of the list is one that no file has reached
\Nino\Backup::$second = PHP_INT_MAX;

register_shutdown_function( static function(): void {
	foreach( (array) ( $GLOBALS['tidySandboxes'] ?? [] ) as $folder )
		\Nino\Filesystem::removeDir( (string) $folder );
} );

/** A project with one text file and one asset, and the archive of it: [ app data, id ] */
function tidyProject( string $name ): array {

	$appData = ninoSandbox( $name );
	$sandbox = ninoSandboxDir( $appData );

	$GLOBALS['tidySandboxes'][] = $sandbox;

	mkdir( $sandbox. '/private/assets', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	ninoUser( $appData, 'dev@example.com' );
	\Nino\Modules::callModules( $appData, 'init' );

	\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/x]]' => 'archived' ] );
	file_put_contents( $sandbox. '/private/assets/a.css', 'archived a' );
	file_put_contents( $sandbox. '/private/assets/b.css', 'archived b' );

	$id = \Nino\Modules\Backups::now( $appData );

	return [ $appData, is_string( $id ) === true ? $id : '' ];
}

/** The snapshots of restores are named by the second: the ones there are, are taken away, so that the next one is made at once */
function tidySnapshotsGone( array &$appData ): void {
	foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $file )
		unlink( $file );
}

/** Wait for a file that another process makes: true where it is there */
function tidyWait( string $file, float $seconds = 60.0 ): bool {

	$until = microtime( true ) + $seconds;

	while( is_file( $file ) === false && microtime( true ) < $until )
		usleep( 2000 );

	return is_file( $file );
}

/** Whether a process waits for the lock of a file that has this inode: /proc/locks lists a waiter as a line that begins with '->' */
function tidyBlocked( int $inode, float $seconds = 60.0 ): bool {

	$until = microtime( true ) + $seconds;

	while( microtime( true ) < $until ) {

		foreach( (array) @file( '/proc/locks' ) as $line )
			if( str_contains( (string) $line, '-> ' ) === true && preg_match( '/:'. $inode. ' /', (string) $line ) === 1 )
				return true;

		usleep( 2000 );
	}

	return false;
}

/** The count of the lock files of a project */
function tidyLocks( string $sandbox ): int {
	return count( glob( $sandbox. '/private/data/.locks/*' ) ?: [] );
}

// The one script the other processes of this suite run, in the sandbox of the suite: argument 1 is the folder of the repository, 2 the role, 3 the settings as json
$base		= ninoSandbox( 'backup-tidy-base' );
$home		= ninoSandboxDir( $base );
$script	= $home. '/tidy-child.php';

$GLOBALS['tidySandboxes'][] = $home;

file_put_contents( $script, <<<'PHP'
<?php
declare(strict_types=1);

[ , $repository, $role, $json ] = $argv;
$set = (array) json_decode( $json, true );

// Before the harness loads: a role that restores as another user gives up the rights of root before anything is read
if( ( $set['user'] ?? null ) !== null ) {
	posix_setgid( (int) $set['user'] );
	posix_setuid( (int) $set['user'] );
}

define( 'NINO_FEATURES_DIR', $repository. '/tests/fixtures/backup-sweep' );

require $repository. '/tests/harness.php';
require_once $repository. '/tests/fixtures/faultfs.php';

\Nino\Backup::$second = PHP_INT_MAX;

$appData = ninoSandbox( 'backup-tidy-child' );

foreach( [ 'path' => $set['sandbox'], 'configpath' => $set['sandbox']. '/private', 'contentpath' => $set['sandbox']. '/private', 'publicpath' => $set['sandbox']. '/public' ] as $key => $value )
	$appData['./nino/filesystem/'. $key] = $value;

$appData['/nino/backup/key']	= $set['key'];
$sig													= $set['signal'];

// A restore that is stopped by SIGKILL after the copy beside a file is made and before it is renamed over the file
if( $role === 'stuck' ) {

	$appData['/nino/modules']			= [ '\\Nino\\Modules\\Called' ];
	$appData['./called/mode']			= 'faults';
	$appData['./called/faults']		= [ 'rename' => static function( string $to ) use ( $sig ): bool {

		if( str_ends_with( $to, '/private/assets/a.css' ) === true ) {
			file_put_contents( $sig. '.copied', '1' );
			$until = microtime( true ) + 120;
			while( microtime( true ) < $until )
				usleep( 5000 );
		}

		return false;
	} ];

	\Nino\Modules::callModules( $appData, 'init' );

	echo json_encode( \Nino\Modules\Backups\Admin::restore( $appData, $set['id'] ) );
	exit( 0 );
}

// The writer of a file of the kernel that is at work: its copy lies beside the file until it renames it over the file
if( $role === 'writer' ) {

	$file = $set['sandbox']. '/private/assets/a.css';
	$temp = $file. '.'. $set['hex']. '.tmp';

	file_put_contents( $temp, 'the writer' );
	file_put_contents( $sig. '.ready', '1' );

	if( tidyWait( $sig. '.go' ) === false )
		exit( 1 );

	tidyPut( $sig. '.done', rename( $temp, $file ) === true ? 'renamed' : 'failed' );
	exit( 0 );
}

// A process that takes the lock of a file, with or without waiting for it, and says what it got
if( $role === 'lock' ) {

	file_put_contents( $sig. '.ready', '1' );

	$got = \Nino\Filesystem::lockFile( $appData, $set['path'], $set['wait'] === true );

	tidyPut( $sig. '.result', $got === true ? 'HELD' : 'REFUSED' );

	if( tidyWait( $sig. '.release' ) === false )
		exit( 1 );

	exit( 0 );
}

// A restore, with the handler of the kernel: the warnings it was ended by are told
if( $role === 'restore' ) {

	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	$result = \Nino\Modules\Backups\Admin::restore( $appData, $set['id'] );

	echo "\nRESULT ". json_encode( [ $result, file_get_contents( $set['sandbox']. '/private/assets/a.css' ) ] ). "\n";
	exit( 0 );
}

// An answer the test reads as soon as the file is there: written beside it and renamed, so it is never read half written (with
// file_put_contents() the parent read an empty file in about 1 of 30 runs when the child was held 3 ms between open and write)
function tidyPut( string $file, string $answer ): void {

	file_put_contents( $file. '.tmp', $answer );
	rename( $file. '.tmp', $file );
}

function tidyWait( string $file ): bool {

	$until = microtime( true ) + 60;

	while( is_file( $file ) === false && microtime( true ) < $until )
		usleep( 2000 );

	return is_file( $file );
}
PHP );

/** A process of the script: [ process, pipes ] */
function tidyStart( string $script, string $role, array $set, array $php = [] ): array {

	$pipes		= [];
	$process	= proc_open( [ PHP_BINARY, ...$php, $script, dirname( __DIR__ ), $role, json_encode( $set ) ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );

	return [ $process, $pipes ];
}

/** What a process printed, once it ended */
function tidyEnd( array $started ): string {

	[ $process, $pipes ] = $started;

	$out = (string) stream_get_contents( $pipes[1] ). (string) stream_get_contents( $pipes[2] );

	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );

	return $out;
}

// --- The lock file of a file the restore removes -------------------------------------------------------------------------------------------

echo "The lock file of a file that a restore removes stays\n";

[ $appData, $id ] = tidyProject( 'backup-tidy-locks' );
$sandbox	= ninoSandboxDir( $appData );

check( 'the project has an archive', $id !== '' );

$later = 12;

for( $number = 0; $number < $later; $number++ )
	\Nino\Filesystem::putFileContent( $appData, '/text/later'. $number. '.php', [ '[[/x]]' => 'later' ] );

foreach( glob( $sandbox. '/private/text/*.php' ) ?: [] as $file )
	touch( $file, time() - 100 );

$locksBefore	= tidyLocks( $sandbox );
$notice				= null;

tidySnapshotsGone( $appData );
ninoWarnings();

$result				= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a restore removes the '. $later. ' text files made after the archive, and keeps the one the archive holds', $result === true && ( $notice['removed'] ?? 0 ) === $later
	&& count( glob( $sandbox. '/private/text/*.php' ) ?: [] ) === 1 && is_file( $sandbox. '/private/text/de_DE.php' ) === true && ninoWarnings() === [] );
check( '...and the lock file of each of them is where it was: the files are one lock file a file, neither more nor fewer than before the restore',
	$locksBefore >= $later && tidyLocks( $sandbox ) === $locksBefore && is_file( $sandbox. '/private/data/.locks/'. sha1( '/text/later0.php' ). '.lock' ) === true );

// What the lock file's staying keeps: a process that waits for the lock while the restore removes the file, and a process that comes after the restore, are not both let in.
// The lock of a file is a lock on the inode of its file (see \Nino\Filesystem::lockFile(): nothing asks, after the lock is had, whether the path is still that inode), so a
// lock file that is removed and made anew is a second lock on the same file. The sweep itself is run, with the file's own lock held by it while the process waits
echo "\nA process that waits for the lock of a file the sweep removes and one that comes after it\n";

[ $appData, $id ] = tidyProject( 'backup-tidy-race' );
$sandbox	= ninoSandboxDir( $appData );

file_put_contents( $sandbox. '/private/text/fr_FR.php', '<?php return [];' );
touch( $sandbox. '/private/text/fr_FR.php', time() - 100 );

$stat			= lstat( $sandbox. '/private/text/fr_FR.php' );
$stale		= [ 'text/fr_FR.php' => [ $sandbox. '/private/text/fr_FR.php', (int) $stat['size'], (int) $stat['mtime'], (int) $stat['ino'], (int) $stat['ctime'], PHP_INT_MAX, 'text' ] ];
$lockFile	= $sandbox. '/private/data/.locks/'. sha1( '/text/fr_FR.php' ). '.lock';
$spawn		= static fn( string $name, bool $wait ): array => tidyStart( $script, 'lock', [ 'sandbox' => $sandbox, 'key' => (string) $appData['/nino/backup/key'], 'signal' => $sandbox. '/'. $name, 'path' => '/text/fr_FR.php', 'wait' => $wait ] );
$waiter		= null;
$blocked	= false;

// The marker is called by the sweep with the lock of the file held, before the file is removed: the process is started there and is waiting for the lock when the sweep goes on
$marker		= static function( bool $before ) use ( &$waiter, &$blocked, $spawn, $sandbox, $lockFile ): void {

	if( $before === false )
		return;

	// The lock file is made by the lock the sweep holds; its inode is the one the process waits on
	$inode		= (int) @fileinode( $lockFile );
	$waiter		= $spawn( 'waiter', true );
	$blocked	= tidyWait( $sandbox. '/waiter.ready' ) === true && tidyBlocked( $inode ) === true;
};

[ $removed, $kept ] = \Nino\Backup::sweep( $appData, $stale, sys_get_temp_dir(), false, $marker );

check( 'the sweep removes the file while a process waits for its lock', $removed === 1 && $kept === [] && is_file( $sandbox. '/private/text/fr_FR.php' ) === false && $blocked === true );
check( '...the process that waited has the lock when the sweep lets go of it', tidyWait( $sandbox. '/waiter.result' ) === true && file_get_contents( $sandbox. '/waiter.result' ) === 'HELD' );

$comer = $spawn( 'comer', false );

check( '...and a process that comes after it, and does not wait, is told the lock is held: the two are not both let in', tidyWait( $sandbox. '/comer.result' ) === true && file_get_contents( $sandbox. '/comer.result' ) === 'REFUSED' );

touch( $sandbox. '/waiter.release' );
touch( $sandbox. '/comer.release' );

if( $waiter !== null )
	tidyEnd( $waiter );

tidyEnd( $comer );

// --- The copies of a restore that was ended -----------------------------------------------------------------------------------------------

echo "\nThe copy beside a file that a restore killed left\n";

[ $appData, $id ] = tidyProject( 'backup-tidy-killed' );
$sandbox	= ninoSandboxDir( $appData );

file_put_contents( $sandbox. '/private/assets/a.css', 'changed a' );
file_put_contents( $sandbox. '/private/assets/b.css', 'changed b' );

tidySnapshotsGone( $appData );

$set			= [ 'sandbox' => $sandbox, 'key' => (string) $appData['/nino/backup/key'], 'signal' => $sandbox. '/stuck', 'id' => $id ];
$stuck		= tidyStart( $script, 'stuck', $set );

check( 'a restore in a process of its own has made the copy beside a file when it is stopped by SIGKILL, where no php code can run any more', tidyWait( $sandbox. '/stuck.copied' ) === true && proc_terminate( $stuck[0], 9 ) === true );

tidyEnd( $stuck );

$left		= glob( $sandbox. '/private/assets/a.css.*.tmp' ) ?: [];

check( '...it leaves the copy beside the file, and the file as it was', count( $left ) === 1 && preg_match( '/\.[0-9a-f]{12}\.tmp$/D', $left[0] ) === 1 && file_get_contents( $sandbox. '/private/assets/a.css' ) === 'changed a' );

// The copy of a writer of the kernel that is at work, in the same folder and of the same file: a second process
$hex				= 'abcdef012345';
$writer			= tidyStart( $script, 'writer', [ 'sandbox' => $sandbox, 'key' => (string) $appData['/nino/backup/key'], 'signal' => $sandbox. '/writer', 'hex' => $hex ] );

check( 'a writer of the kernel is at work beside the same file', tidyWait( $sandbox. '/writer.ready' ) === true && is_file( $sandbox. '/private/assets/a.css.'. $hex. '.tmp' ) === true );

// What lies in a folder that the restore does not write, or is a copy of no file of the archive, or is a file that is no copy
mkdir( $sandbox. '/private/other', 0755, true );
mkdir( $sandbox. '/public/uploads', 0755, true );

$stays	= [ 'private/other/a.css.0123456789ab.tmp', 'public/uploads/a.css.0123456789ab.tmp', 'private/assets/c.css.0123456789ab.tmp' ];

foreach( $stays as $one )
	file_put_contents( $sandbox. '/'. $one, 'stays' );

// The copy a restore that was killed made is older than a minute by the time a later restore begins
touch( $left[0], time() - 600 );

foreach( $stays as $one )
	touch( $sandbox. '/'. $one, time() - 600 );

tidySnapshotsGone( $appData );
ninoWarnings();

$result = \Nino\Modules\Backups\Admin::restore( $appData, $id );

check( 'the next restore is done, and puts the files of the archive back', $result === true && file_get_contents( $sandbox. '/private/assets/a.css' ) === 'archived a' && file_get_contents( $sandbox. '/private/assets/b.css' ) === 'archived b' && ninoWarnings() === [] );
check( '...the copy the killed restore left beside the file is gone', file_exists( $left[0] ) === false );
check( '...the copy of the writer that is at work, a copy of no file of the archive and a file of that name in a folder the restore does not write stay',
	file_exists( $sandbox. '/private/assets/a.css.'. $hex. '.tmp' ) === true && array_filter( $stays, static fn( string $one ): bool => file_exists( $sandbox. '/'. $one ) === false ) === [] );

touch( $sandbox. '/writer.go' );

check( '...and the writer renames its copy over the file, as it began to', tidyWait( $sandbox. '/writer.done' ) === true && file_get_contents( $sandbox. '/writer.done' ) === 'renamed' && file_get_contents( $sandbox. '/private/assets/a.css' ) === 'the writer' );

tidyEnd( $writer );

// --- A leftover that cannot be removed ------------------------------------------------------------------------------------------------------

echo "\nA leftover that cannot be removed, and a restore under open_basedir\n";

$leave = static function( array &$appData, string $id ): array {

	$sandbox = ninoSandboxDir( $appData );

	file_put_contents( $sandbox. '/private/assets/a.css', 'changed a' );
	file_put_contents( $sandbox. '/private/assets/a.css.0123456789ab.tmp', 'left' );
	touch( $sandbox. '/private/assets/a.css.0123456789ab.tmp', time() - 600 );
	tidySnapshotsGone( $appData );

	return [ $sandbox, [ 'sandbox' => $sandbox, 'key' => (string) $appData['/nino/backup/key'], 'signal' => $sandbox. '/x', 'id' => $id ] ];
};

$answer = static function( string $out ): ?array {
	return preg_match( '/^RESULT (.*)$/m', $out, $found ) === 1 ? json_decode( $found[1], true ) : null;
};

[ $appData, $id ] = tidyProject( 'backup-tidy-basedir' );
[ $sandbox, $set ] = $leave( $appData, $id );

// Under open_basedir every call on a path outside the project that is not silent is a warning, and the handler of the kernel ends the request on one
$out = tidyEnd( tidyStart( $script, 'restore', $set, [ '-d', 'open_basedir='. dirname( __DIR__ ). ':'. sys_get_temp_dir() ] ) );

check( 'under open_basedir, with the handler of the kernel, a restore is done, puts the file back and takes the leftover away: no warning ends it', $answer( $out ) === [ true, 'archived a' ] && file_exists( $sandbox. '/private/assets/a.css.0123456789ab.tmp' ) === false );

if( function_exists( 'posix_setuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	$nobody = posix_getpwnam( 'nobody' );

	[ $appData, $id ] = tidyProject( 'backup-tidy-nobody' );
	[ $sandbox, $set ] = $leave( $appData, $id );

	// The project belongs to nobody but for the folder of the assets, which has the sticky bit and belongs to root, and the leftover in it, which belongs to root: nobody may replace the file it owns there, and may not remove that
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
		if( $one->isLink() === false )
			chown( $one->getPathname(), (int) $nobody['uid'] );

	chown( $sandbox, (int) $nobody['uid'] );
	chown( $sandbox. '/private/assets/a.css.0123456789ab.tmp', 0 );
	chown( $sandbox. '/private/assets', 0 );
	chmod( $sandbox. '/private/assets', 01777 );
	chmod( $script, 0644 );

	$set['user'] = (int) $nobody['uid'];
	$out = tidyEnd( tidyStart( $script, 'restore', $set ) );

	check( 'as a user who may not remove the leftover, a restore is done all the same and puts the file back; the leftover is where it was, and no warning ends the request',
		$answer( $out ) === [ true, 'archived a' ] && is_file( $sandbox. '/private/assets/a.css.0123456789ab.tmp' ) === true );
}
else
	echo "(the restore as nobody is not driven: it needs root, the user nobody and an open temporary directory)\n";

ninoDone( $base );
