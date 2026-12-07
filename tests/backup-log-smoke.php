<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-log-smoke.php		Dependency-free smoke test for a restore that is told of something while it holds the locks of the files it puts back: the log of
 *											errors of the month (data/logs.<year>-<month>.php) is appended to under a lock of its own, which the restore does not hold - the
 *											runtime of a request keeps another array of app data than the restore, and the register of the locks held is kept for each array,
 *											so the same process would wait for itself. The restore runs in a child process with a time limit, so that a hang is a line that
 *											fails and not a suite that hangs; every other php file below data/ that the archive holds stays among the locks the restore takes.
 *											Runs against isolated sandbox directories, never touches the real project data.
 *
 *	Usage: php tests/backup-log-smoke.php
 */

define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/backup-sweep' );

require __DIR__. '/harness.php';

/** How long the child may take, in seconds: a restore of a few files is done in a fraction of it, a hang is not */
const LOG_LIMIT = 30;

$appData	= ninoSandbox( 'backup-log' );
$sandbox	= ninoSandboxDir( $appData );

// --- The locks a restore takes -----------------------------------------------------------------------------------------------------------------

echo "The locks a restore takes\n";

$staging	= $sandbox. '/staging';
$files		= [ 'config.php', 'text/de_DE.php', 'data/logs.2026-12.php', 'data/logs.2026-1.php', 'data/logs.php', 'data/forms.2026-12.php', 'data/other.php', 'data/sub/x.php', 'data/sub/logs.2026-12.php', 'data/data.txt' ];

foreach( $files as $file ) {

	if( is_dir( dirname( $staging. '/'. $file ) ) === false )
		mkdir( dirname( $staging. '/'. $file ), 0755, true );

	file_put_contents( $staging. '/'. $file, '<?php return [];' );
}

$locks = \Nino\Backup::lockPaths( $staging );

check( 'a restore takes no lock of the log of errors of a month, and takes the lock of every other php file below data/ that the archive holds, the log of another name and the log in a folder among them',
	in_array( '/data/logs.2026-12.php', $locks, true ) === false && array_diff( [ '/config.php', '/text/de_DE.php', '/data/logs.2026-1.php', '/data/logs.php', '/data/forms.2026-12.php', '/data/other.php', '/data/sub/x.php', '/data/sub/logs.2026-12.php' ], $locks ) === []
	&& in_array( '/data/data.txt', $locks, true ) === false );

// --- A restore that is told of a file, with the log of errors on -----------------------------------------------------------------------------------

echo "\nA restore with the log of errors on\n";

$child = $sandbox. '/child.php';

// The child is the project of a request: the log of errors is on, the handler of the kernel is bound, and the runtime keeps another array of app data than the restore has, as the workbench does
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
\Nino\Backup::$second = PHP_INT_MAX;
$appData = ninoSandbox( 'backup-log-child' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private/assets', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/error/display' => false, '/nino/error/log' => true, '/nino/locales/native' => $appData['/nino/locales/native'], '/nino/locales/available' => $appData['/nino/locales/available'] ] );
$appData['/nino/error/log'] = true;
$appData['/nino/error/display'] = false;
ninoUser( $appData, 'dev@example.com' );
\Nino\Modules::callModules( $appData, 'init' );
file_put_contents( $sandbox. '/private/assets/a.css', 'archived a' );
file_put_contents( $sandbox. '/private/assets/q?x.css', 'a name the archive cannot carry' );
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$copy = $appData;
( new \ReflectionProperty( \Nino\Runtime::class, '_currentInstance' ) )->setValue( null, $copy );
trigger_error( 'a notice before the backup, so that the log of the month is in the archive', E_USER_NOTICE );
$logs = glob( $sandbox. '/private/data/logs.*' ) ?: [];
$archived = $logs === [] ? '' : (string) file_get_contents( $logs[0] );
$id = \Nino\Modules\Backups::now( $appData );
file_put_contents( $sandbox. '/private/assets/a.css', 'changed a' );
$notice = null;
$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
clearstatcache();
echo "\nRESULT ". json_encode( [ $result, $notice, file_get_contents( $sandbox. '/private/assets/a.css' ), $logs !== [], $logs !== [] && is_file( $logs[0] ) === true && file_get_contents( $logs[0] ) === $archived ] ). "\n";
PHP );

$leftBefore	= count( glob( sys_get_temp_dir(). '/nino-backup-log-child-smoke-*' ) ?: [] );
$pipes		= [];
$process	= null;
$said			= '';

/** The sandbox of the child, which it said first: a child that was ended removes none, so the suite does - the folder of that name in the temporary directory and nothing else */
$removeSandbox = static function() use ( &$said ): ?string {

	if( preg_match( '/^SANDBOX (.*)$/m', $said, $made ) !== 1 || preg_match( '#^'. preg_quote( sys_get_temp_dir(), '#' ). '/nino-backup-log-child-smoke-[0-9a-f]+$#D', $made[1] ) !== 1 || is_dir( $made[1] ) === false )
		return null;

	\Nino\Filesystem::removeDir( $made[1] );

	return $made[1];
};

// Where the suite ends - at the end, by a fault, or by the signal the harness turns into an exit - a child that is still running is ended by its PID: it is the suite's child and nobody else's
register_shutdown_function( static function() use ( &$process, $removeSandbox ): void {

	if( is_resource( $process ) === true && ( proc_get_status( $process )['running'] ?? false ) === true ) {
		proc_terminate( $process, 9 );
		proc_close( $process );
		$removeSandbox();
	}
} );

$process	= proc_open( [ PHP_BINARY, $child, dirname( __DIR__ ), NINO_FEATURES_DIR ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
$status		= is_resource( $process ) === true ? proc_get_status( $process ) : [ 'pid' => 0 ];
$pid			= (int) $status['pid'];
$hung			= false;

if( is_resource( $process ) === true ) {

	stream_set_blocking( $pipes[1], false );

	// The limit is the time the child may take: what it said by then is what it did, and a child that has not ended is ended by its PID
	$until = microtime( true ) + LOG_LIMIT;

	while( feof( $pipes[1] ) === false ) {

		$read		= [ $pipes[1] ];
		$write	= null;
		$except	= null;
		$left		= $until - microtime( true );

		if( $left <= 0 || stream_select( $read, $write, $except, (int) ceil( $left ) ) === false ) {
			$hung = true;
			break;
		}

		if( $read !== [] )
			$said .= (string) fread( $pipes[1], 8192 );
	}

	if( $hung === true )
		proc_terminate( $process, 9 );

	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );
}

$made = [ 1 => $removeSandbox() ];

preg_match( '/^RESULT (.*)$/m', $said, $found );
$ran = isset( $found[1] ) === true ? (array) json_decode( $found[1], true ) : [];

check( 'a restore with the log of errors on, in a process whose runtime keeps another array of app data, is told of a file the archive cannot carry and does not wait for the log of the month: it ends within '. LOG_LIMIT. ' seconds', $hung === false && isset( $found[1] ) === true );
check( '...it is done, the notice names the file, and the file of the archive is back', ( $ran[0] ?? null ) === true && ( $ran[1]['code'] ?? '' ) === 'backups_unfit' && str_contains( (string) ( $ran[1]['unfit'] ?? '' ), 'assets/q?x.css' ) === true && ( $ran[2] ?? '' ) === 'archived a' );
check( '...and the log of the month is the one of the archive, put back whole', ( $ran[3] ?? false ) === true && ( $ran[4] ?? false ) === true );
check( '...and the sandbox of the child is gone when the suite goes on', ( $hung === true ? $made[1] !== null : true ) && count( glob( sys_get_temp_dir(). '/nino-backup-log-child-smoke-*' ) ?: [] ) === $leftBefore );

ninoDone( $appData );
