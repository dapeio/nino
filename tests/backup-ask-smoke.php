<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-ask-smoke.php		Dependency-free smoke test for what the Backups panel is told about the archive of the day and what a restore does to the
 *											files made after an archive: the note of the day names the files the archive lacks because it cannot carry their names (and,
 *											beside them, the files that the request held open), is read from the panel's list, is no reason for a second attempt, ends
 *											with the archive and with the day, and is read from the note an older version of the code wrote; and a restore of an archive
 *											that holds its trees whole removes the files made after it where one of an archive without that note removes none, which
 *											is what the question before a restore says of both. Runs against isolated sandbox directories, never touches the real
 *											project data.
 *
 *	Usage: php tests/backup-ask-smoke.php
 */

// Before the kernel loads: the autoloader and Features::dir() read the same constant
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/backup-source' );

require __DIR__. '/harness.php';

// The files a test makes a moment before it restores are older than the list the restore makes: the second of the list is one that no file has reached
\Nino\Backup::$second = PHP_INT_MAX;

register_shutdown_function( static function(): void {
	\Nino\Backup::$packing = null;
	foreach( (array) ( $GLOBALS['askSandboxes'] ?? [] ) as $folder )
		\Nino\Filesystem::removeDir( (string) $folder );
} );

/** The name of a file that the archive cannot carry: the tar cuts a name at a question mark */
const ASK_UNFIT = 'assets/q?x.css';

/** A project with the feature of the fixture, its files and an account; the day of the daily backup is fixed by $day */
function askProject( string $day = '2030-05-01' ): array {

	$appData = ninoSandbox( 'backup-ask' );
	$sandbox = ninoSandboxDir( $appData );

	$GLOBALS['askSandboxes'][] = $sandbox;

	mkdir( $sandbox. '/private', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Ledger' ];

	foreach( [
		'data/ledger.sqlite'	=> 'live ledger',
		'assets/style.css'		=> 'body { color: black }',
		'text/en_US.php'			=> "<?php return [ '[[_epoch]]' => 'A' ];",
	] as $file => $bytes ) {
		@mkdir( dirname( \Nino\Filesystem::path( $appData, '/'. $file ) ), 0755, true );
		file_put_contents( \Nino\Filesystem::path( $appData, '/'. $file ), $bytes );
	}

	\Nino\Modules::callModules( $appData, 'init' );
	ninoUser( $appData, 'dev@example.com' );

	$appData['./nino/backups/today'] = $day;

	return $appData;
}

/** A file of the project, with its folders */
function askPut( array &$appData, string $name, string $bytes ): void {

	$path = \Nino\Filesystem::path( $appData, '/'. $name );

	@mkdir( dirname( $path ), 0755, true );
	file_put_contents( $path, $bytes );
}

/** The note of the day as the file holds it, decoded: the json inside the stub of attempt.php */
function askNote( array &$appData ): ?array {

	$raw = (string) @file_get_contents( \Nino\Modules\Backups::dir( $appData ). '/attempt.php' );

	if( $raw === '' )
		return null;

	return json_decode( (string) base64_decode( substr( $raw, strlen( \Nino\Modules\Backups::STUB_PREFIX ), -strlen( \Nino\Modules\Backups::STUB_SUFFIX ) ), true ), true );
}

/** The note of the day written the way a version of the code that knew the code 'held' alone wrote it: no key for the names a name cannot carry */
function askWriteOld( array &$appData, string $date, string $code, string $file ): void {

	$raw = \Nino\Modules\Backups::STUB_PREFIX. base64_encode( (string) json_encode( [ 'date' => $date, 'reason' => 'the archive of the day lacks files that the request held open', 'code' => $code, 'file' => $file ] ) ). \Nino\Modules\Backups::STUB_SUFFIX;

	file_put_contents( \Nino\Modules\Backups::dir( $appData ). '/attempt.php', $raw );
}

/** What an archive holds: name => bytes */
function askFiles( array &$appData, string $id ): array {

	static $count = 0;

	$sandbox = ninoSandboxDir( $appData );
	$plain 	 = ninoUnsealed( (string) file_get_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) );
	$into 	 = $sandbox. '/read-'. ++$count;
	$files 	 = [];

	mkdir( $into, 0755, true );
	file_put_contents( $into. '.tar.gz', (string) $plain );

	if( \Nino\Backup::unpack( $into. '.tar.gz', $into ) !== null )
		return [];

	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $into, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file )
		$files[str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $into ) + 1 ) )] = (string) file_get_contents( $file->getPathname() );

	ksort( $files );

	return $files;
}

/** The stamp of an archive, as the array it is */
function askStamp( array $files ): array {

	$file = sys_get_temp_dir(). '/nino-ask-stamp-'. bin2hex( random_bytes( 4 ) ). '.php';
	file_put_contents( $file, (string) ( $files['nino.php'] ?? '<?php return [];' ) );
	$stamp = (array) include $file;
	unlink( $file );

	return $stamp;
}

/** An archive of the list written from entries, under the id, sealed with the project's key */
function askWrite( array &$appData, string $id, array $entries ): void {

	$base	= sys_get_temp_dir(). '/ninotest-ask-pack-'. bin2hex( random_bytes( 6 ) );
	$tar	= new PharData( $base. '.tar' );

	foreach( $entries as $name => $bytes )
		$tar->addFromString( (string) $name, $bytes );

	$tar->compress( Phar::GZ );
	unset( $tar );

	file_put_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php', ninoSealed( (string) file_get_contents( $base. '.tar.gz' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) );
	unlink( $base. '.tar' );
	unlink( $base. '.tar.gz' );
}

/** A database that this process holds a lock on: in a transaction */
function askHold( string $db ): PDO {

	$pdo = new PDO( 'sqlite:'. $db, null, null, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ] );
	$pdo->exec( 'PRAGMA journal_mode=delete' );
	$pdo->exec( 'CREATE TABLE IF NOT EXISTS t(x)' );
	$pdo->exec( 'BEGIN IMMEDIATE' );
	$pdo->exec( 'INSERT INTO t VALUES(randomblob(300))' );

	return $pdo;
}

$list = [ \Nino\Modules\Backups\Admin::class, 'apiList' ];


// --- The note of the day names the files whose names the archive cannot carry ---------------------------------------------------------------

echo "The archive of the day lacks files whose names it cannot carry\n";

$appData	= askProject();
$dir			= \Nino\Modules\Backups::dir( $appData );

askPut( $appData, ASK_UNFIT, 'a { color: red }' );
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
ninoWarnings();

$daily		= askFiles( $appData, '2030-05-01' );
$lacking	= \Nino\Modules\Backups::lacking( $appData );

check( 'the daily run makes the archive of the day, which does not hold the file, and its stamp says that it left it out', isset( $daily['nino.php'] ) === true && isset( $daily['assets/q'] ) === false && isset( $daily['assets/style.css'] ) === true && ( askStamp( $daily )['unfit'] ?? [] ) === [ ASK_UNFIT ] );
check( '...the note of the day names the file, as a note of its own kind: no failure, so missed() says nothing', $lacking === [ 'unfit' => ASK_UNFIT ] && \Nino\Modules\Backups::missed( $appData ) === null && ( askNote( $appData )['code'] ?? '' ) === 'unfit' );

[ $status, $body ] = ninoCall( $appData, $list );
check( '...the list of the panel carries it under the key of the lacking files, with the names, beside a missed that is null', $status === 200 && $body['missed'] === null && $body['lacking'] === [ 'unfit' => ASK_UNFIT ] );

// The next request of the day makes nothing: the archive is there, and the name stays what it is
$reads = 0;
\Nino\Backup::$packing = static function( string $phase ) use ( &$reads ): void {
	if( $phase === 'read' )
		$reads++;
};
\Nino\Modules\Backups::maybeRun( $appData );
check( '...the next request makes no second attempt, and the note stays', $reads === 0 && \Nino\Modules\Backups::lacking( $appData ) === [ 'unfit' => ASK_UNFIT ] );

// An archive made by hand leaves the note of the daily as it is: the day's archive is still the one
$id = \Nino\Modules\Backups::now( $appData );
check( '...an archive made by hand leaves the note of the day as it is', is_string( $id ) === true && \Nino\Modules\Backups::lacking( $appData ) === [ 'unfit' => ASK_UNFIT ] );

// The archive of the day that was taken away ends the note, and is made on the next request, which says so too
unlink( $dir. '/2030-05-01.php' );
$gone = [ \Nino\Modules\Backups::lacking( $appData ), \Nino\Modules\Backups::missed( $appData ) ];
$reads = 0;
\Nino\Modules\Backups::maybeRun( $appData );
\Nino\Backup::$packing = null;
check( '...an archive of the day that was taken away ends the note and is no failure; the run of the next request makes it and says so', $gone === [ null, null ] && $reads > 0 && is_file( $dir. '/2030-05-01.php' ) === true && \Nino\Modules\Backups::lacking( $appData ) === [ 'unfit' => ASK_UNFIT ] );

// The note of an earlier day is no word about today, whatever archive of today is there
$appData['./nino/backups/today'] = '2030-05-02';
copy( $dir. '/2030-05-01.php', $dir. '/2030-05-02.php' );
check( 'the note of an earlier day is not shown as today\'s, though the archive of today is there', \Nino\Modules\Backups::lacking( $appData ) === null && \Nino\Modules\Backups::missed( $appData ) === null );
\Nino\Modules\Backups::maybeRun( $appData );
check( '...and the run of that day leaves it alone: the archive is there', \Nino\Modules\Backups::lacking( $appData ) === null && ( askNote( $appData )['date'] ?? '' ) === '2030-05-01' );
unlink( $dir. '/2030-05-02.php' );

// A daily that is whole takes the note away
unlink( \Nino\Filesystem::path( $appData, '/'. ASK_UNFIT ) );
\Nino\Modules\Backups::maybeRun( $appData );
check( 'the daily of a later day whose files are all carried is whole, takes the note of the day before away and says nothing', is_file( $dir. '/2030-05-02.php' ) === true && is_file( $dir. '/attempt.php' ) === false && \Nino\Modules\Backups::lacking( $appData ) === null );

// The note a version of the code wrote that knew the 'held' alone is read as it was
$appData['./nino/backups/today'] = '2030-05-03';
copy( $dir. '/2030-05-02.php', $dir. '/2030-05-03.php' );
askWriteOld( $appData, '2030-05-03', 'held', 'data/ledger.sqlite' );
check( 'a note of the code \'held\' that has no names of the second kind is read as it is written: the files that were held open, and nothing else', \Nino\Modules\Backups::lacking( $appData ) === [ 'file' => 'data/ledger.sqlite' ] );

[ , $body ] = ninoCall( $appData, $list );
check( '...and the list carries just that', $body['lacking'] === [ 'file' => 'data/ledger.sqlite' ] );


// --- Held and unfit at once: both are said --------------------------------------------------------------------------------------------------

echo "\nFiles held open and files that the archive cannot carry, in one note\n";

if( is_readable( '/proc/locks' ) === false )
	echo "  not run  - a request that holds a lock: this system does not list the locks of its processes\n";
else {

	$appData	= askProject();
	$dir			= \Nino\Modules\Backups::dir( $appData );
	$db				= \Nino\Filesystem::path( $appData, '/data/ledger.sqlite' );

	unlink( $db );
	askPut( $appData, ASK_UNFIT, 'a { color: red }' );

	$own = askHold( $db );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $appData );
	ninoWarnings();

	$lacking	= \Nino\Modules\Backups::lacking( $appData );
	$note			= askNote( $appData );

	check( 'the archive of the day lacks the database that the request held open and the file whose name it cannot carry: the note says the first by its code and the second beside it', ( $note['code'] ?? '' ) === 'held' && str_contains( (string) ( $note['file'] ?? '' ), 'data/ledger.sqlite' ) === true && ( $note['unfit'] ?? '' ) === ASK_UNFIT );
	check( '...lacking() names both, neither in the place of the other, and missed() says nothing', str_contains( (string) ( $lacking['file'] ?? '' ), 'data/ledger.sqlite' ) === true && ( $lacking['unfit'] ?? '' ) === ASK_UNFIT && count( $lacking ) === 2 && \Nino\Modules\Backups::missed( $appData ) === null );

	[ , $body ] = ninoCall( $appData, $list );
	check( '...and so does the list of the panel', $body['lacking'] === $lacking );

	$own->exec( 'COMMIT' );
	$own = null;

	// The held files alone: no key for the second kind
	$appData['./nino/backups/today'] = '2030-05-09';
	unlink( \Nino\Filesystem::path( $appData, '/'. ASK_UNFIT ) );
	$own = askHold( $db );
	\Nino\Modules\Backups::maybeRun( $appData );
	ninoWarnings();
	check( 'the files that were held open alone are said as they were: no names of the second kind', array_keys( (array) \Nino\Modules\Backups::lacking( $appData ) ) === [ 'file' ] && isset( askNote( $appData )['unfit'] ) === false );
	$own->exec( 'COMMIT' );
	$own = null;
}


// --- What a restore does to the files made after an archive, as the question before it says --------------------------------------------------

echo "\nThe question before a restore is true of an archive that holds its trees whole and of one that does not\n";

$appData	= askProject();
$sandbox	= ninoSandboxDir( $appData );

askPut( $appData, 'assets/old.css', 'old' );
$id				= \Nino\Modules\Backups::now( $appData );
$entries	= askFiles( $appData, (string) $id );
$stamp		= askStamp( $entries );

check( 'an archive of this code holds the trees whole: its stamp says so', in_array( 'assets', (array) ( $stamp['whole'] ?? [] ), true ) === true );

// The archive of the other kind: the same files, a stamp that has no note of the trees - what an older version of the code wrote, and what another project's archive may be
unset( $stamp['whole'] );
askWrite( $appData, '2030-04-01', array_merge( $entries, [ 'nino.php' => '<?php return '. var_export( $stamp, true ). ';' ] ) );

askPut( $appData, 'assets/later.css', 'made after the archives' );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2030-04-01' ] );
check( 'a restore of the archive without the note of the trees removes nothing, and says nothing of removal', $status === 200 && is_file( $sandbox. '/private/assets/later.css' ) === true && isset( $body['notice']['removed'] ) === false && ( $body['notice']['code'] ?? '' ) !== 'backups_restore_removed' && ( $body['notice']['code'] ?? '' ) !== 'backups_restore_removed_one' );

// A restore ends the session: the next one needs a sign-in, and its snapshot is made in a second of its own
foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => (string) $id ] );
check( 'a restore of the archive that holds the trees whole removes the file made after it and says how many', $status === 200 && is_file( $sandbox. '/private/assets/later.css' ) === false && is_file( $sandbox. '/private/assets/old.css' ) === true && ( $body['notice']['removed'] ?? 0 ) === 1 );

// The version that made an archive plays no part: an archive of the project's own key whose stamp names an older version and holds its trees whole removes as well
$older = $stamp + [ 'whole' => [ 'assets' ] ];
$older['nino'] = '1.0.0';
askWrite( $appData, '2030-04-02', array_merge( $entries, [ 'nino.php' => '<?php return '. var_export( $older, true ). ';' ] ) );
askPut( $appData, 'assets/later.css', 'made after the archives' );
$snapshotsGone = static function() use ( &$appData ): void {
	foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $snapshot )
		unlink( $snapshot );
};
$snapshotsGone();
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2030-04-02' ] );
check( 'a restore of an archive of an older version that holds its trees whole removes the file made after it', $status === 200 && is_file( $sandbox. '/private/assets/later.css' ) === false && ( $body['notice']['removed'] ?? 0 ) === 1 );

// The recovery page: the archive of the list, opened with the project's own key, removes; the same archive with a key typed is opened as one of another project and removes nothing
$recover = static function( array $data ) use ( &$appData, $snapshotsGone ): array {
	$snapshotsGone();
	\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
	return ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], $data, 'recovery/restore' );
};

askPut( $appData, 'assets/later.css', 'made after the archives' );
[ $status, $body ] = $recover( [ 'date' => (string) $id, 'key' => (string) $appData['/nino/backup/key'] ] );
check( 'the recovery page restores the archive with a key typed: the file made after it stays, and nothing is said of removal', $status === 200 && is_file( $sandbox. '/private/assets/later.css' ) === true && isset( $body['notice']['removed'] ) === false );

[ $status, $body ] = $recover( [ 'date' => (string) $id ] );
check( 'the recovery page restores the same archive with no key typed: the file made after it is removed, and the answer says so', $status === 200 && is_file( $sandbox. '/private/assets/later.css' ) === false && ( $body['notice']['removed'] ?? 0 ) === 1 );

ninoDone( $appData );
