<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-log-smoke.php		Dependency-free smoke test for a restore that is told of something while it holds the locks of the files it puts back: the log of
 *											errors of the month (data/logs.<year>-<month>.php) is appended to under a lock of its own, which the restore does not hold - the
 *											runtime of a request keeps another array of app data than the restore, and the register of the locks held is kept for each array,
 *											so the same process would wait for itself - which a notice of php itself, raised by a callback of a feature while the locks are held, would
 *											do were the log among them. What the restore tells of the files it leaves out stands in that log after the restore, whichever way the restore
 *											ends: done, in part, by a failure that ends the request, by an exit; a callback that leaves a handler of its own standing does not swallow the
 *											notices that follow. The restore runs in a child process with a time limit, so that a hang is a line that fails and not a suite that hangs;
 *											every other php file below data/ that the archive holds stays among the locks the restore takes.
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

// The child is the project of a request: the log of errors is on, the handler of the kernel is bound, and the runtime keeps another array of app data than the restore has, as the workbench does.
// It runs the scenario that its third argument names and says what it did in lines that begin with a word of their own
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
error_reporting( E_ALL );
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
/** The entries of the log of errors of the month as the file holds them, oldest first */
$entries = static function() use ( $sandbox ): array {

	clearstatcache();
	$found = glob( $sandbox. '/private/data/logs.*' ) ?: [];

	return $found === [] ? [] : array_values( (array) include $found[0] );
};
/** What the log holds behind its first $from entries: [ message, file ] each */
$behind = static function( int $from ) use ( $entries ): array {
	return array_map( static fn( array $entry ): array => [ (string) $entry['message'], (string) $entry['file'] ], array_slice( $entries(), $from ) );
};
$archived = $entries();
$id = \Nino\Modules\Backups::now( $appData );
file_put_contents( $sandbox. '/private/assets/a.css', 'changed a' );
// The log as it is when the restore begins: the line of the backup that was just made is in it, written after the archive was packed
$before = count( $entries() );
$notice = null;

switch( $argv[3] ) {

	case 'done':

		$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
		$after = $entries();
		echo "\nDONE ". json_encode( [ $result, $notice, file_get_contents( $sandbox. '/private/assets/a.css' ), $archived !== [], array_slice( $after, 0, count( $archived ) ) === $archived, $behind( count( $archived ) ) ] ). "\n";

		// The archive of the list, handed in as the recovery page takes it, with the key it was made with
		$upload = $sandbox. '/upload.php';
		copy( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php', $upload );
		file_put_contents( $sandbox. '/private/assets/a.css', 'changed a twice' );
		$notice = null;
		$result = \Nino\Modules\Backups\Admin::restoreFile( $appData, $upload, (string) base64_decode( (string) $appData['/nino/backup/key'], true ), $notice );
		$after = $entries();
		echo "\nFILE ". json_encode( [ $result, array_slice( $after, 0, count( $archived ) ) === $archived, $behind( count( $archived ) ) ] ). "\n";
		break;

	case 'partial':

		// A restore that ends in part has put the files back, the log of the month among them. The callback raises a notice of its own, and one of php that no hold keeps back: that one is recorded
		// at once, while the restore holds the locks of its files
		\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function(): void {
			trigger_error( 'a notice of a feature', E_USER_WARNING );
			// php's own deprecation: a float as the key of an array
			$list = [];
			$list[1.5] = true;
			throw new \RuntimeException( 'a feature that cannot put its data back' );
		} );
		$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
		$after = $entries();
		echo "\nPARTIAL ". json_encode( [ $result[2] ?? $result, array_slice( $after, 0, count( $archived ) ) === $archived, $behind( count( $archived ) ) ] ). "\n";
		break;

	case 'failure':

		// A failure that ends the request, thrown out of a callback: the restore does not answer, and tells what it holds all the same
		\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function(): void {
			throw new \Nino\Failure( 'the request ends', __FILE__, __LINE__ );
		} );
		$caught = false;
		try {
			\Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
		}
		catch( \Nino\Failure ) {
			$caught = true;
		}
		echo "\nFAILURE ". json_encode( [ $caught, $behind( $before ) ] ). "\n";
		break;

	case 'exit':

		// The request ends in the middle of the restore. What reports is registered here, after the restore has registered the function it tells with, and so runs after it
		\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function() use ( $behind, $before ): void {
			register_shutdown_function( static function() use ( $behind, $before ): void {
				echo "\nEXIT ". json_encode( $behind( $before ) ). "\n";
			} );
			exit( 0 );
		} );
		\Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
		break;

	case 'handler':

		// A callback that sets a handler of its own and does not take it away
		\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function(): void {
			set_error_handler( static fn(): bool => false );
		} );
		$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
		trigger_error( 'a notice after the restore', E_USER_NOTICE );
		echo "\nHANDLER ". json_encode( [ $result, array_column( $behind( count( $archived ) ), 0 ) ] ). "\n";
		break;
}
PHP );

$leftBefore	= count( glob( sys_get_temp_dir(). '/nino-backup-log-child-smoke-*' ) ?: [] );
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

/**
 *	One scenario of the child, with a time limit
 *
 *	@return 	array										[ what it said, whether it was ended for the limit, the sandbox it made that the suite removed, its exit status ]
 */
$runChild = static function( string $scenario ) use ( $child, &$process, &$said, $removeSandbox ): array {

	$pipes		= [];
	$said			= '';
	$process	= proc_open( [ PHP_BINARY, $child, dirname( __DIR__ ), NINO_FEATURES_DIR, $scenario ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$hung			= false;
	$exit			= -1;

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
		$exit = proc_close( $process );
	}

	return [ $said, $hung, $removeSandbox(), $exit ];
};

/** What a child said after a word, as the data it is */
$said_ = static function( string $said, string $word ): array {

	preg_match( '/^'. $word. ' (.*)$/m', $said, $found );

	return isset( $found[1] ) === true ? (array) json_decode( $found[1], true ) : [];
};

/** The messages of the entries of what the child said was behind the log of the archive */
$messages = static fn( array $entries ): array => array_column( $entries, 0 );

$cannot = 'Backup: 1 file(s) have a name the archive cannot carry and are left out of the archive: assets/q?x.css';

// The restore in the panel, then the one with the archive handed in
[ $said, $hung, $made, ] = $runChild( 'done' );
$ran		= $said_( $said, 'DONE' );
$filed	= $said_( $said, 'FILE' );

check( 'a restore with the log of errors on, in a process whose runtime keeps another array of app data, is told of a file the archive cannot carry and does not wait for the log of the month: it ends within '. LOG_LIMIT. ' seconds', $hung === false && $ran !== [] && $filed !== [] );
check( '...it is done, the notice names the file, and the file of the archive is back', ( $ran[0] ?? null ) === true && ( $ran[1]['code'] ?? '' ) === 'backups_unfit' && str_contains( (string) ( $ran[1]['unfit'] ?? '' ), 'assets/q?x.css' ) === true && ( $ran[2] ?? '' ) === 'archived a' );
check( '...and the log of the month is the one of the archive, put back whole', ( $ran[3] ?? false ) === true && ( $ran[4] ?? false ) === true );

// What the restore tells of the files it leaves out stands in the log after it, behind what the archive's log held: the line is written once the file is back, and it is the only one -
// the line of the backup that was made a moment before the restore went with the log it was written to
check( '...and what stands behind the entries of the archive is the one line about the file the safety snapshot leaves out, from the restore', $messages( (array) ( $ran[5] ?? [] ) ) === [ $cannot ] );
check( 'a restore of the archive handed in, with the key it was made with, is done, puts the log of the archive back and tells the same line behind it', ( $filed[0] ?? null ) === true && ( $filed[1] ?? false ) === true && $messages( (array) ( $filed[2] ?? [] ) ) === [ $cannot ] );

// A restore that ends in part, for a callback that throws
[ $said, $hung, $made, ] = $runChild( 'partial' );
$ended	= $said_( $said, 'PARTIAL' );
$told		= $messages( (array) ( $ended[2] ?? [] ) );

check( 'a restore whose callback raises a notice of php itself while the locks are held does not wait for the log either: it ends within '. LOG_LIMIT. ' seconds', $hung === false && $ended !== [] );
check( '...it ends in part with the code of that and puts the log of the archive back', ( $ended[0] ?? '' ) === 'backups_restore_callback' && ( $ended[1] ?? false ) === true );
check( '...and behind it stand the line of the callback, with the file and line of the notice where it was raised, the line about the feature, and the one about the file left out of the snapshot - once each, and nothing of php\'s own notice, which went with the log it was written to',
	count( $told ) === 3 && in_array( 'a notice of a feature', $told, true ) === true && in_array( $cannot, $told, true ) === true
	&& count( array_filter( $told, static fn( string $line ): bool => str_starts_with( $line, 'Backup: the feature "' ) === true && str_ends_with( $line, ' while it restored its data: a feature that cannot put its data back' ) === true ) ) === 1
	&& array_values( array_filter( (array) ( $ended[2] ?? [] ), static fn( array $entry ): bool => $entry[0] === 'a notice of a feature' ) )[0][1] === $child );

// A failure that ends the request
[ $said, $hung, $made, ] = $runChild( 'failure' );
$ended	= $said_( $said, 'FAILURE' );

check( 'a restore that a failure ends in the middle tells the line about the file the safety snapshot leaves out all the same, once', $hung === false && ( $ended[0] ?? false ) === true && $messages( (array) ( $ended[1] ?? [] ) ) === [ $cannot ] );

// An exit
[ $said, $hung, $made, $exit ] = $runChild( 'exit' );
$ended	= $said_( $said, 'EXIT' );

check( 'a restore that the request ends in the middle of, by an exit, tells the line about the file the safety snapshot leaves out as the request shuts down, once', $hung === false && $exit === 0 && $messages( $ended ) === [ $cannot ] );

// A handler that a callback leaves standing
[ $said, $hung, $made, ] = $runChild( 'handler' );
$ended	= $said_( $said, 'HANDLER' );

check( 'a callback that sets a handler of its own and leaves it standing does not make the restore swallow what the request raises after it: the line of the restore and the one raised after are in the log',
	$hung === false && ( $ended[0] ?? null ) === true && ( $ended[1] ?? [] ) === [ $cannot, 'a notice after the restore' ] );
check( '...and the sandbox of the child is gone when the suite goes on', ( $hung === true ? $made !== null : true ) && count( glob( sys_get_temp_dir(). '/nino-backup-log-child-smoke-*' ) ?: [] ) === $leftBefore );

ninoDone( $appData );
