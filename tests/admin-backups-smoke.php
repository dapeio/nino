<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-backups-smoke.php	Dependency-free smoke test for the archives of the Backups panel as files:
 *											how an archive made by hand is named and how the name made before the suffix is
 *											still read, the download (what is answered, who may ask, an id that is no archive,
 *											a lock that is held), the upload (name, shape, key, memory, an archive that exists,
 *											a file that only looks like one, php that must never run) and what an uploaded
 *											archive means for the retention. Runs against isolated sandbox directories, never
 *											touches the real project data.
 *
 *	Usage: php tests/admin-backups-smoke.php
 */

require __DIR__. '/harness.php';

/** A project that is set up, with one developer account that is signed in and the archive of its first day */
function backupsProject( string $name, ?string $key = null ): array {

	$appData = ninoSandbox( $name );

	$sandbox = ninoSandboxDir( $appData );
	mkdir( $sandbox. '/private', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', ( $key === null ? [] : [ '/nino/backup/key' => $key ] ) + [
		'/nino/error/display'			=> true,
		'/nino/auth/maxtries'			=> 5,
		'/nino/auth/cooldown'			=> 3600,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	$appData['/nino/auth/roles'] = \Nino\Modules\Users\Roles::defaults( $appData );
	ninoUser( $appData, 'dev@example.com' );
	\Nino\Modules\Backups::maybeRun( $appData );

	return $appData;
}

/** What a browser hands php of a chosen file: the entry of $_FILES, over a file of the sandbox */
function backupsFile( array &$appData, string $name, string $bytes, int $error = UPLOAD_ERR_OK ): void {

	$path = ninoSandboxDir( $appData ). '/upload-'. bin2hex( random_bytes( 4 ) ). '.bin';
	file_put_contents( $path, $bytes );

	$_FILES['file'] = [ 'name' => $name, 'type' => 'application/octet-stream', 'tmp_name' => $path, 'error' => $error, 'size' => strlen( $bytes ) ];
}

/** The stub of an archive of the given key around the given plain bytes - what the project's own writer makes of them */
function backupsStub( string $plain, string $rawKey ): string {
	return ninoSealed( $plain, $rawKey );
}

// The children of the checks of the key's copy: one that is a user who may not search the folder of the copy, one that waits for the lock of config.php
if( ( $argv[1] ?? '' ) === 'doubt' ) {

	$own 		= backupsProject( 'backups-doubt' );
	$base 	= ninoSandboxDir( $own );
	$path 	= \Nino\Modules\Backups::keyPath( $own );
	$bytes 	= (string) file_get_contents( $path );
	$config = \Nino\Filesystem::getFileContent( $own, '/config.php', [] );
	unset( $config['/nino/backup/key'] );
	\Nino\Filesystem::putFileContent( $own, '/config.php', $config );
	unset( $own['/nino/backup/key'] );

	$configBefore = (string) file_get_contents( $base. '/private/config.php' );
	chmod( dirname( $path ), 0600 );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $own );
	$warnings = ninoWarnings();
	chmod( dirname( $path ), 0755 );

	echo json_encode( [ 'config' => (string) file_get_contents( $base. '/private/config.php' ) === $configBefore, 'copy' => (string) file_get_contents( $path ) === $bytes, 'key' => isset( $own['/nino/backup/key'] ), 'warnings' => $warnings ] );
	\Nino\Filesystem::removeDir( $base );
	exit;
}

// The child of the copy of the key that this user cannot read - the file has no permissions at all, or the folder of it cannot be searched, as after files were put back by SFTP -:
// every request that reads the copy, under the handler of errors the kernel runs with, where a warning ends the request
if( ( $argv[1] ?? '' ) === 'unreadable' ) {

	$own 		= backupsProject( 'backups-unreadable' );
	$base 	= ninoSandboxDir( $own );
	$path 	= \Nino\Modules\Backups::keyPath( $own );
	$bytes 	= (string) file_get_contents( $path );
	$raw 		= (string) base64_decode( (string) $own['/nino/backup/key'], true );
	$dates 	= \Nino\Modules\Backups\Admin::dates( $own );
	$archive = (string) file_get_contents( \Nino\Modules\Backups::dir( $own ). '/'. $dates[0]. '.php' );
	$config = (string) file_get_contents( $base. '/private/config.php' );

	error_reporting( E_ALL );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
	( new \ReflectionProperty( \Nino\Runtime::class, '_currentInstance' ) )->setValue( null, [ '/nino/error/display' => false, '/nino/error/log' => false ] + $own );

	$hide 	= $argv[2] === 'folder' ? dirname( $path ) : $path;
	$was 		= fileperms( $hide ) & 0777;
	chmod( $hide, $argv[2] === 'folder' ? 0600 : 0 );

	backupsFile( $own, '2025-03-05-050607-manual.php', $archive );
	[ $uploadStatus, $uploadBody ] = ninoCall( $own, [ \Nino\Modules\Backups\Admin::class, 'apiUpload' ] );
	@unlink( $_FILES['file']['tmp_name'] );
	[ $restoreStatus, $restoreBody ] = ninoCall( $own, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $dates[0] ] );
	$left = [ is_file( \Nino\Modules\Backups::dir( $own ). '/2025-03-05-050607-manual.php' ), glob( \Nino\Modules\Backups::dir( $own ). '/pre-restore-*' ) !== [] ];

	$typed = \Nino\Modules\Backups\Admin::restore( $own, $dates[0], $notice, $raw );
	chmod( $hide, $was );

	echo json_encode( [ 'upload' => [ $uploadStatus, $uploadBody ], 'restore' => [ $restoreStatus, $restoreBody ], 'left' => $left, 'copy' => (string) file_get_contents( $path ) === $bytes, 'config' => (string) file_get_contents( $base. '/private/config.php' ) === $config, 'typed' => $typed ] );
	\Nino\Filesystem::removeDir( $base );
	exit;
}

if( ( $argv[1] ?? '' ) === 'fifo' ) {

	$own 		= backupsProject( 'backups-fifo' );
	$base 	= ninoSandboxDir( $own );
	$path 	= \Nino\Modules\Backups::keyPath( $own );
	$config = \Nino\Filesystem::getFileContent( $own, '/config.php', [] );
	unset( $config['/nino/backup/key'] );
	\Nino\Filesystem::putFileContent( $own, '/config.php', $config );
	unset( $own['/nino/backup/key'] );
	unlink( $path );
	posix_mkfifo( $path, 0644 );

	$configBefore = (string) file_get_contents( $base. '/private/config.php' );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $own );

	echo json_encode( [ 'config' => (string) file_get_contents( $base. '/private/config.php' ) === $configBefore, 'fifo' => filetype( $path ) === 'fifo', 'key' => isset( $own['/nino/backup/key'] ), 'warnings' => ninoWarnings() ] );
	unlink( $path );
	\Nino\Filesystem::removeDir( $base );
	exit;
}

if( ( $argv[1] ?? '' ) === 'wait' ) {

	$own = [ './nino/uid' => $argv[2] ];
	\Nino\AppData::prepare( $own );

	foreach( [ 'path' => $argv[2], 'configpath' => $argv[2]. '/private', 'contentpath' => $argv[2]. '/private', 'publicpath' => $argv[2]. '/public' ] as $name => $place )
		$own['./nino/filesystem/'. $name] = $place;

	$own['/nino/dir'] 		= '';
	$own['/nino/modules'] = [];

	file_put_contents( $argv[3], 'ready' );

	$bootstrap = new ReflectionMethod( \Nino\Modules\Backups::class, '_bootstrap' );

	try {
		$bootstrap->invokeArgs( null, [ &$own ] );
		echo 'KEY ', $own['/nino/backup/key'] ?? '-';
	} catch( \Throwable $e ) {
		echo 'THROW ', $e->getMessage();
	}

	exit;
}

$upload		= [ \Nino\Modules\Backups\Admin::class, 'apiUpload' ];
$download	= [ \Nino\Modules\Backups\Admin::class, 'apiDownload' ];
$list			= [ \Nino\Modules\Backups\Admin::class, 'apiList' ];

$appData	= backupsProject( 'backups-files' );
$sandbox	= ninoSandboxDir( $appData );
$dir			= $sandbox. '/private/.backups';
$today		= date( 'Y-m-d' );

$tmpFiles	= static fn(): array => glob( $dir. '/*.tmp' ) ?: [];
$ids			= static fn(): array => array_map( static fn( string $file ): string => basename( $file, '.php' ), glob( $dir. '/*.php' ) ?: [] );
$logLines	= static fn( int $count = 40 ): string => implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, $count ) );

echo "Sandbox: $sandbox\n\n";


// --- The name of an archive made by hand -----------------------------------

echo "Naming\n";

$id = \Nino\Modules\Backups::now( $appData );

check( 'Back up now names its archive by date and time and marks it as made by hand', is_string( $id ) === true && preg_match( '/^\d{4}-\d{2}-\d{2}-\d{6}-manual$/', $id ) === 1 && is_file( $dir. '/'. $id. '.php' ) === true );
check( '...and the panel lists it as an archive made by hand, with its size, before the daily one', array_column( ninoCall( $appData, $list )[1]['archives'], 'kind', 'id' ) === [ $id => 'manual', $today => 'daily' ]
	&& array_column( ninoCall( $appData, $list )[1]['archives'], 'size', 'id' )[$id] === filesize( $dir. '/'. $id. '.php' ) );

$pattern = \Nino\Modules\Backups\Admin::ID_PATTERN;
check( 'an id is a date, a date and time, either of them marked as made by hand where it has a time, or a snapshot',
	preg_match( $pattern, '2026-10-02' ) === 1 && preg_match( $pattern, '2026-10-02-170512' ) === 1 && preg_match( $pattern, '2026-10-02-170512-manual' ) === 1 && preg_match( $pattern, 'pre-restore-2026-10-02-170512' ) === 1 );
check( '...and nothing else: a date marked without a time, another mark, a path, a suffix after a snapshot',
	preg_match( $pattern, '2026-10-02-manual' ) === 0 && preg_match( $pattern, '2026-10-02-170512-auto' ) === 0 && preg_match( $pattern, '2026-10-02-170512-manual-manual' ) === 0
	&& preg_match( $pattern, '../2026-10-02' ) === 0 && preg_match( $pattern, '2026-10-02-170512-manual/../x' ) === 0 && preg_match( $pattern, 'pre-restore-2026-10-02-170512-manual' ) === 0 && preg_match( $pattern, "2026-10-02\n" ) === 0 );
check( 'the kind of an id: a date is daily, a time is by hand with or without the mark, a snapshot is none of the two',
	\Nino\Modules\Backups\Admin::kind( '2026-10-02' ) === 'daily' && \Nino\Modules\Backups\Admin::kind( '2026-10-02-170512' ) === 'manual'
	&& \Nino\Modules\Backups\Admin::kind( '2026-10-02-170512-manual' ) === 'manual' && \Nino\Modules\Backups\Admin::kind( 'pre-restore-2026-10-02-170512' ) === 'snapshot' );

// An archive of the name made before the suffix, on a project that updated: listed, kept as one made by hand, restorable, and renamed by nothing
// An hour before, and in the first hour of a day the start of the day: the list is told by days, and this archive belongs to the day of the other
$legacy = date( 'Y-m-d-His', max( time() - 3600, strtotime( 'today' ) ) );
copy( $dir. '/'. $id. '.php', $dir. '/'. $legacy. '.php' );

check( 'an archive of the older name is listed as made by hand, after the newer one', ninoCall( $appData, $list )[1]['archives'][1] === [ 'id' => $legacy, 'kind' => 'manual', 'size' => filesize( $dir. '/'. $legacy. '.php' ) ] && \Nino\Modules\Backups\Admin::dates( $appData ) === [ $id, $legacy, $today ] );

$appData['/nino/admin/backups-manual'] = 1;
$second = \Nino\Modules\Backups::now( $appData );
$appData['/nino/admin/backups-manual'] = 3;

check( 'the retention counts it with the ones made by hand: with one kept, a new one deletes the older name and the older one with the mark', is_string( $second ) === true
	&& is_file( $dir. '/'. $legacy. '.php' ) === false && $second !== $id && is_file( $dir. '/'. $id. '.php' ) === false && is_file( $dir. '/'. $second. '.php' ) === true && is_file( $dir. '/'. $today. '.php' ) === true );

// The same second, the two names: the mark decides nothing about age
copy( $dir. '/'. $second. '.php', $dir. '/'. substr( $second, 0, 17 ). '.php' );
$names = [ substr( $second, 0, 17 ). '.php', $second. '.php' ];
$prune = new ReflectionMethod( '\Nino\Modules\Backups', '_prune' );
$prune->invoke( null, $dir, 3, 3, $second. '.php' );
check( 'an archive of the older name made in the second of the new one is not later than it, and neither is deleted while there is room', is_file( $dir. '/'. $names[0] ) === true && is_file( $dir. '/'. $names[1] ) === true );
unlink( $dir. '/'. $names[0] );

$restored = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $second ] );
check( 'an archive made by hand with the mark is restored', $restored[0] === 200 );

// A restore ends the session of the account: in again for what follows
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

copy( $dir. '/'. $second. '.php', $dir. '/'. $legacy. '.php' );
$restored = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $legacy ] );
check( '...and one of the older name', $restored[0] === 200 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
unlink( $dir. '/'. $legacy. '.php' );

// Daily and made by hand are told apart by the shape of the name
copy( $dir. '/'. $second. '.php', $dir. '/2001-02-03.php' );
copy( $dir. '/'. $second. '.php', $dir. '/2001-02-03-040506.php' );
$kinds = array_column( ninoCall( $appData, $list )[1]['archives'], 'kind', 'id' );
check( 'a file that is named as no archive is not listed, whatever it holds', ( file_put_contents( $dir. '/2001-02-03-manual.php', 'x' ) === 1 ) && ( file_put_contents( $dir. '/notes.php', 'x' ) === 1 ) && ! array_key_exists( '2001-02-03-manual', $kinds ) && ! array_key_exists( 'notes', $kinds ) );
check( '...and the two shapes of the others are told apart', ( $kinds['2001-02-03'] ?? '' ) === 'daily' && ( $kinds['2001-02-03-040506'] ?? '' ) === 'manual' );
unlink( $dir. '/2001-02-03-manual.php' );
unlink( $dir. '/notes.php' );
unlink( $dir. '/2001-02-03.php' );
unlink( $dir. '/2001-02-03-040506.php' );


// --- Download ---------------------------------------------------------------

echo "\nDownload\n";

$server	= [ 'Host' => 'Example.COM:8443' ];
$ask		= static function( array &$appData, string $date, array $header = [] ) use ( $download ): array {

	$_POST['data'] = json_encode( [ 'date' => $date ] );
	$request = [ '/nino/http/response' => [ 'statusCode' => 200 ], '/nino/http/request' => [ 'header' => $header ] ];
	$download( $appData, $request );

	return [ $request['/nino/http/response']['statusCode'], $request['/nino/http/response'] ];
};

[ $status, $response ] = $ask( $appData, $second, $server );
check( 'a download answers 200 with the file of the archive, as it lies', $status === 200 && ( $response['file'] ?? '' ) === $dir. '/'. $second. '.php' && ! array_key_exists( 'error', (array) ( $response['body'] ?? [] ) ) );
check( '...as an attachment, named by the host of the request, the date and the kind', ( $response['header']['Content-Disposition'] ?? '' ) === 'attachment; filename="backup-example.com-'. $second. '.php"' && ( $response['header']['Content-Type'] ?? '' ) === 'application/octet-stream' );
check( '...never cached, and with no body of its own', ( $response['header']['Cache-Control'] ?? '' ) === 'private, no-store' && ( $response['body'] ?? null ) === '' );

[ , $response ] = $ask( $appData, $second, [ 'Host' => "evil\r\nSet-Cookie: x=1" ] );
check( 'a host that is no host name is not in the name of the file', ( $response['header']['Content-Disposition'] ?? '' ) === 'attachment; filename="backup-nino-'. $second. '.php"' );
[ , $response ] = $ask( $appData, $today );
check( 'a request without a host gets a name of its own, and a daily archive is the date', ( $response['header']['Content-Disposition'] ?? '' ) === 'attachment; filename="backup-nino-'. $today. '.php"' );

foreach( [ '', '../'. $today, $today. '/../'. $today, $today. '.php', 'config', '2026-10-02-170512-manual/', '/etc/passwd', "$today\0", 'attempt', 'run', '2026-10-02-manual' ] as $bad ) {
	[ $status, $response ] = $ask( $appData, $bad );
	if( $status !== 400 || array_key_exists( 'file', $response ) === true )
		$badAnswered = $bad;
}
check( 'an id that is no archive is a 400 and names no file', ! isset( $badAnswered ) );

[ $status, $response ] = $ask( $appData, '2001-02-03' );
check( 'an archive that does not exist is a 404 with a code of its own, and names no file', $status === 404 && ( $response['body']['code'] ?? '' ) === 'backups_gone' && array_key_exists( 'file', $response ) === false );

// The note of the attempt and the record of a run are in the directory, behind the same stub, and are no archives
file_put_contents( $dir. '/attempt.php', \Nino\Admin\Recovery::STUB_PREFIX. \Nino\Admin\Recovery::STUB_SUFFIX );
[ $status ] = $ask( $appData, 'attempt' );
check( 'the files of the directory that are no archives are not to be had', $status === 400 );
unlink( $dir. '/attempt.php' );

// A link out of the directory is no archive
symlink( $sandbox. '/private/config.php', $dir. '/2002-02-02.php' );
[ $status, $response ] = $ask( $appData, '2002-02-02' );
check( 'a link in the place of an archive is a 404, whatever it points at', $status === 404 && array_key_exists( 'file', $response ) === false );
unlink( $dir. '/2002-02-02.php' );

// A snapshot is an archive too
$snapshot = 'pre-restore-'. date( 'Y-m-d-His' );
copy( $dir. '/'. $second. '.php', $dir. '/'. $snapshot. '.php' );
[ $status, $response ] = $ask( $appData, $snapshot );
check( 'a safety snapshot is downloaded like the rest', $status === 200 && ( $response['file'] ?? '' ) === $dir. '/'. $snapshot. '.php' );
unlink( $dir. '/'. $snapshot. '.php' );

// The lock of a backup or a restore
$holder = $appData;
$holder['./nino/filesystem/locks'] = [];
check( 'the lock of a run can be held by another process', \Nino\Filesystem::lockFile( $holder, \Nino\Modules\Backups::LOCK_PATH ) === true );
[ $status, $response ] = $ask( $appData, $second );
check( 'a download while a backup or a restore runs is harmless: the archive is whole or it is not there', $status === 200 && ( $response['file'] ?? '' ) === $dir. '/'. $second. '.php' && hash_file( 'sha256', $response['file'] ) === hash_file( 'sha256', $dir. '/'. $second. '.php' ) );
\Nino\Filesystem::unlockFile( $holder, \Nino\Modules\Backups::LOCK_PATH );

// Who may ask
$before = $ids();
$_POST['action'] = 'backups/download';
[ $status, $body, $answered ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'date' => $second ], 'backups/download', 403 );
check( 'the dispatcher stops a request the csrf guard refused before the action is looked at', $status === 403 && array_key_exists( 'file', $answered['/nino/http/response'] ) === false );

[ $status, $body, $answered ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'date' => $second ], 'backups/download' );
check( 'the action is part of the dispatch of the workbench, which answers it with the file and writes it to the activity log', $status === 200 && ( $answered['/nino/http/response']['file'] ?? '' ) === $dir. '/'. $second. '.php'
	&& str_contains( $logLines(), 'Download Backup '. $second ) === true );

\Nino\Auth::logoutUser( $appData );
[ $status, $response ] = $ask( $appData, $second );
check( 'logged out it is a 401 and names no file', $status === 401 && array_key_exists( 'file', $response ) === false );
[ $status, $body, $answered ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'date' => $second ], 'backups/download' );
check( '...also through the dispatch of the workbench', $status === 401 && array_key_exists( 'file', $answered['/nino/http/response'] ) === false );

ninoUser( $appData, 'usersonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $status, $response ] = $ask( $appData, $second );
check( 'an account without the permission of the Backups panel gets a 403 and no file', $status === 403 && array_key_exists( 'file', $response ) === false );
[ $status, $body, $answered ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'date' => $second ], 'backups/download' );
check( '...also through the dispatch of the workbench', $status === 403 && array_key_exists( 'file', $answered['/nino/http/response'] ) === false );
\Nino\Auth::deleteUser( $appData, 'usersonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );


// --- Upload -------------------------------------------------------------------

echo "\nUpload\n";

$put = static function( array &$appData, string $name, string $bytes, int $error = UPLOAD_ERR_OK ) use ( $upload ): array {

	backupsFile( $appData, $name, $bytes, $error );
	[ $status, $body ] = ninoCall( $appData, $upload );
	@unlink( $_FILES['file']['tmp_name'] );

	return [ $status, $body ];
};

$rawKey 	= (string) base64_decode( (string) $appData['/nino/backup/key'], true );
$archive 	= (string) file_get_contents( $dir. '/'. $second. '.php' );
$old			= '2025-03-04-050607-manual';

// An archive of this project that is not in the list: the one that was downloaded, brought back
[ $status, $body ] = $put( $appData, 'backup-example.com-'. $old. '.php', $archive );
check( 'an archive of this project, under the name of the download, is put in the list as it was: 200 with its id, its kind and its size', $status === 200 && ( $body['id'] ?? '' ) === $old && ( $body['kind'] ?? '' ) === 'manual' && ( $body['size'] ?? 0 ) === strlen( $archive ) );
check( '...byte for byte what was downloaded, and no temporary file beside it', is_file( $dir. '/'. $old. '.php' ) === true && (string) file_get_contents( $dir. '/'. $old. '.php' ) === $archive && $tmpFiles() === [] );
check( '...in the list and in the activity log', in_array( $old, array_column( ninoCall( $appData, $list )[1]['archives'], 'id' ), true ) === true && str_contains( $logLines(), 'Upload Backup '. $old ) === true );
check( '...and the answer says what the retention will do with it: it is older than the newest three of its kind', ( $body['drops'] ?? null ) === false && ( $body['keep'] ?? 0 ) === 3 );

// Whatever name it came with without the part the download puts before the id
unlink( $dir. '/'. $old. '.php' );
[ $status, $body ] = $put( $appData, $old. '.php', $archive );
check( 'the bare id is a name too', $status === 200 && ( $body['id'] ?? '' ) === $old );
unlink( $dir. '/'. $old. '.php' );

// A bytes-for-bytes round: downloaded, deleted, uploaded, restored, the project as it was
$round = $appData['/nino/backup/key'];
\Nino\Filesystem::putFileContent( $appData, '/text/probe.php', [ 'a' => 'before' ] );
$made = \Nino\Modules\Backups::now( $appData );
$bytes = (string) file_get_contents( $dir. '/'. $made. '.php' );
\Nino\Filesystem::putFileContent( $appData, '/text/probe.php', [ 'a' => 'after' ] );
unlink( $dir. '/'. $made. '.php' );
$_FILES = [];
[ $status ] = $put( $appData, 'backup-example.com-'. $made. '.php', $bytes );
$restored = $status === 200 ? ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $made ] ) : [ 0 ];
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
unset( $appData['./nino/filesystem/cache'] );
check( 'an archive that was downloaded, deleted and uploaded restores the project as it was', $status === 200 && $restored[0] === 200 && \Nino\Filesystem::getFileContent( $appData, '/text/probe.php', [] ) === [ 'a' => 'before' ] && $appData['/nino/backup/key'] === $round );

// The outbox of the mail is brought back from no archive: one that carries it - an older Nino's, one somebody put together - restores everything else
// and leaves the outbox of the project as it is
$outboxFile = \Nino\Filesystem::path( $appData, '/data/mail-queue.php' );
@mkdir( dirname( $outboxFile ), 0755, true );
file_put_contents( $outboxFile, 'LIVE' );
$foreign = ninoSandboxDir( $appData ). '/foreign-outbox.json';
file_put_contents( $foreign, 'ARCHIVE' );
// The texts of the mails of the owner: the project has one of its own, and the archive carries one with the same id and one more
$bodiesDir = \Nino\Filesystem::path( $appData, \Nino\MailQueue::BODIES );
@mkdir( $bodiesDir, 0755, true );
$liveBody = $bodiesDir. '/aaaaaaaaaaaaaaaa.php';
file_put_contents( $liveBody, 'LIVE' );
$foreignBody = ninoSandboxDir( $appData ). '/foreign-body.json';
file_put_contents( $foreignBody, 'ARCHIVE' );
file_put_contents( $foreignBody. '2', 'ARCHIVE' );
$foreignTar = ninoSandboxDir( $appData ). '/foreign.tar';
\Nino\Filesystem::putFileContent( $appData, '/text/probe.php', [ 'a' => 'archived' ] );
\Nino\Backup::pack( $appData, \Nino\Backup::manifest( $appData ) + [ $foreign => 'data/mail-queue.php', $foreignBody => 'data/.mail-bodies/aaaaaaaaaaaaaaaa.php', $foreignBody. '2' => 'data/.mail-bodies/bbbbbbbbbbbbbbbb.php' ], $foreignTar );
$forgedId = '2026-01-02-030405-manual';
\Nino\Filesystem::putFileContent( $appData, '/text/probe.php', [ 'a' => 'live' ] );
$_FILES = [];
[ $status ] = $put( $appData, 'backup-example.com-'. $forgedId. '.php', backupsStub( (string) file_get_contents( $foreignTar. '.gz' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) );
$restored = $status === 200 ? ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $forgedId ] ) : [ 0 ];
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
unset( $appData['./nino/filesystem/cache'] );
check( 'an archive that carries the outbox of the mail is restored without it: the rest comes back, the outbox of the project is as it was', $restored[0] === 200 && \Nino\Filesystem::getFileContent( $appData, '/text/probe.php', [] ) === [ 'a' => 'archived' ] && (string) file_get_contents( $outboxFile ) === 'LIVE' );
check( '...and so does the folder of the texts of the mails of the owner, which a backup never carries and an archive that was put together may: the text of the project stays as it was and the ones of the archive are not brought in', (string) file_get_contents( $liveBody ) === 'LIVE' && is_file( $bodiesDir. '/bbbbbbbbbbbbbbbb.php' ) === false );
unlink( $outboxFile );
unlink( $liveBody );

// Names
$beforeIds = $ids();
foreach( [
	'notes.php', 'backup.php', 'x-2025-03-04-050607.php', '2025-03-04.txt', '2025-03-04.php.txt', '2025-03-04.PHP', '2025-03-04-0506.php', '2025-03-04-050607-auto.php', '2025-03-04-manual.php',
	'backup-example.com-pre-restore-2025-03-04-050607.php', 'pre-restore-2025-03-04-050607.php', 'backup-example.com-2025-03-04-050607-manual (1).php', '2025-13-04.php', '2025-02-30.php', '2025-03-04-250000.php', '2025-03-04-006100.php',
	'.2025-03-04.php', '-2025-03-04.php', '', "2025-03-04.php\0.txt",
] as $badName ) {
	[ $status, $body ] = $put( $appData, $badName, $archive );
	if( $status !== 400 || ( $body['code'] ?? '' ) !== 'backups_upload_name' )
		$badNamed = $badName. ' ('. $status. ')';
}
check( 'a name that is no id of a backup - a snapshot, a date that is none, a time that is none, another extension, another mark - is refused with a 400 and a code', ! isset( $badNamed ) && $ids() === $beforeIds && $tmpFiles() === [] );

[ $status ] = $put( $appData, '../../../'. $old. '.php', $archive );
check( 'a path in front of a good name is taken off it, and the archive lands in the directory of the archives and nowhere else', $status === 200 && is_file( $dir. '/'. $old. '.php' ) === true && is_file( $sandbox. '/'. $old. '.php' ) === false );
unlink( $dir. '/'. $old. '.php' );
[ $status ] = $put( $appData, '..\\..\\'. $old. '.php', $archive );
check( '...a path with the backslashes of another system too', $status === 200 && is_file( $dir. '/'. $old. '.php' ) === true );
unlink( $dir. '/'. $old. '.php' );

// Nothing is overwritten
$existing = (string) file_get_contents( $dir. '/'. $second. '.php' );
$other 		= backupsStub( 'x', $rawKey );
[ $status, $body ] = $put( $appData, $second. '.php', $other );
check( 'an archive that exists is not overwritten: 409 with a code and its id, and the file is as it was', $status === 409 && ( $body['code'] ?? '' ) === 'backups_upload_exists' && ( $body['params'] ?? [] ) === [ $second ] && (string) file_get_contents( $dir. '/'. $second. '.php' ) === $existing );
[ $status ] = $put( $appData, 'backup-other.example-'. $today. '.php', $archive );
check( '...whatever the host in front of the name says, and a daily one the same', $status === 409 && $tmpFiles() === [] );

// What php says of the upload
foreach( [ UPLOAD_ERR_INI_SIZE => [ 413, 'backups_too_large' ], UPLOAD_ERR_FORM_SIZE => [ 413, 'backups_too_large' ], UPLOAD_ERR_PARTIAL => [ 400, 'upload_partial' ], UPLOAD_ERR_NO_FILE => [ 400, 'upload_missing' ], UPLOAD_ERR_NO_TMP_DIR => [ 500, 'upload_server' ], UPLOAD_ERR_CANT_WRITE => [ 500, 'upload_server' ] ] as $error => $expected ) {
	[ $status, $body ] = $put( $appData, $old. '.php', $archive, $error );
	if( [ $status, $body['code'] ?? '' ] !== $expected )
		$errorWrong = $error. ' ('. $status. ' '. ( $body['code'] ?? '' ). ')';
}
check( 'what php says of an upload that did not arrive is said: too large is the way round it, the rest as the other upload panels say it, and nothing is written', ! isset( $errorWrong ) && is_file( $dir. '/'. $old. '.php' ) === false );
[ , $body ] = $put( $appData, $old. '.php', $archive, UPLOAD_ERR_INI_SIZE );
check( '...with the limit of the server in megabytes', is_array( $body['params'] ?? null ) === true && count( $body['params'] ) === 1 && is_numeric( $body['params'][0] ) === true );
unset( $_FILES['file'] );
[ $status, $body ] = ninoCall( $appData, $upload );
check( 'no file at all is a 400 as well', $status === 400 && ( $body['code'] ?? '' ) === 'upload_missing' );
$_FILES['file'] = [ 'name' => [ $old. '.php' ], 'tmp_name' => [ '/etc/passwd' ], 'error' => [ 0 ], 'size' => [ 1 ], 'type' => [ '' ] ];
[ $status ] = ninoCall( $appData, $upload );
check( 'a file entry that is a list, as a crafted request makes it, is no file', $status === 400 && $ids() === array_values( array_intersect( $ids(), $beforeIds ) ) );
unset( $_FILES['file'] );

// What is no archive
$notArchives = [
	'a program of php'							=> "<?php echo 'x'; system( \$_GET['c'] );\n",
	'an empty file'									=> '',
	'a stub without a payload'			=> \Nino\Admin\Recovery::STUB_PREFIX. \Nino\Admin\Recovery::STUB_SUFFIX,
	'a stub with a text in it'			=> \Nino\Admin\Recovery::STUB_PREFIX. 'this is not base64 at all, it is a sentence of some length.'. \Nino\Admin\Recovery::STUB_SUFFIX,
	'a stub that is not closed'			=> substr( $archive, 0, -3 ),
	'a stub with code after it'			=> $archive. "<?php system( 'id' );\n",
	'a stub with code before it'		=> "<?php system( 'id' ); ?>\n". $archive,
	'a stub that runs on after it'	=> substr( $archive, 0, -3 ). "'; system( 'id' ); //\n",
	'a stub with a quote in it'			=> substr_replace( $archive, "';system('id');//", strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 100, 0 ),
	'a stub with a line break in it'	=> substr_replace( $archive, "\n", strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 100, 0 ),
	'a stub with a space in it'			=> substr_replace( $archive, '    ', strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 100, 0 ),
	'a stub with padding in the middle' => substr_replace( $archive, '====', strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 100, 0 ),
	'a stub with a part cut off'		=> substr( $archive, 0, strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 137 ). \Nino\Admin\Recovery::STUB_SUFFIX,
	'the prefix of a stub of php'		=> "<?php exit; return '". substr( $archive, strlen( \Nino\Admin\Recovery::STUB_PREFIX ) ),
	'a gzip'												=> gzencode( 'hello' ),
	'a zip'													=> "PK\x03\x04". str_repeat( "\0", 200 ),
];

foreach( $notArchives as $what => $bytes ) {
	[ $status, $body ] = $put( $appData, $old. '.php', $bytes );
	if( $status !== 400 || ( $body['code'] ?? '' ) !== 'backups_upload_format' )
		$notWrong[] = $what. ' ('. $status. ' '. ( $body['code'] ?? '' ). ')';
}
check( 'what is not the stub of an archive - php, nothing, text, a stub opened or closed wrongly, code around it, a gzip - is refused with a 400 and the code of a format that is none', ! isset( $notWrong ) );
check( '...and nothing of it is in the directory, not even a temporary file', $ids() === $beforeIds && $tmpFiles() === [] && glob( $sandbox. '/*.php' ) === [] );

// An archive of the project's key that holds what is no archive
[ $status, $body ] = $put( $appData, $old. '.php', backupsStub( 'this is not gzip, whoever made it', $rawKey ) );
check( 'what the key opens to something that is no gzip is refused: 422, and not in the list', $status === 422 && ( $body['code'] ?? '' ) === 'backups_upload_format' && is_file( $dir. '/'. $old. '.php' ) === false && $tmpFiles() === [] );

// A change of one bit
$flipped = $archive;
$at = strlen( \Nino\Admin\Recovery::STUB_PREFIX ) + 400;
$flipped[$at] = $flipped[$at] === 'A' ? 'B' : 'A';
[ $status, $body ] = $put( $appData, $old. '.php', $flipped );
check( 'an archive that was changed after the download is refused, as it cannot be opened: 422 with the code of the key', $status === 422 && ( $body['code'] ?? '' ) === 'backups_upload_key' && is_file( $dir. '/'. $old. '.php' ) === false );

// Another project's archive
$foreign 			= backupsProject( 'backups-foreign' );
$foreignDir		= ninoSandboxDir( $foreign ). '/private/.backups';
$foreignArchive = (string) file_get_contents( $foreignDir. '/'. $today. '.php' );
check( 'the other project has a key of its own', $foreign['/nino/backup/key'] !== $appData['/nino/backup/key'] );
[ $status, $body ] = $put( $appData, 'backup-example.com-2025-05-05.php', $foreignArchive );
check( 'an archive of another project is refused with a clear code and is not in the list', $status === 422 && ( $body['code'] ?? '' ) === 'backups_upload_key' && is_file( $dir. '/2025-05-05.php' ) === false && $tmpFiles() === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $foreign ) );

// A new project that was given the key of the old one - where the key is kept, in config.php, the copy beside the archives follows it - takes the old archives
$fresh = backupsProject( 'backups-fresh', (string) $appData['/nino/backup/key'] );
$freshDir = ninoSandboxDir( $fresh ). '/private/.backups';
[ $status, $body ] = $put( $fresh, 'backup-example.com-'. $second. '.php', $archive );
check( 'a new project that was given the key of this one takes its archive, and restores it', $status === 200 && ( $body['id'] ?? '' ) === $second && is_file( $freshDir. '/'. $second. '.php' ) === true
	&& ninoCall( $fresh, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $second ] )[0] === 200 );
\Nino\Filesystem::removeDir( ninoSandboxDir( $fresh ) );

// An archive that this server cannot open: one of format 1, which is read whole. One in chunks is opened with the memory of a chunk, whatever the limit says
$oldFormat = ninoSealedOld( (string) ninoUnsealed( $archive, $rawKey ), $rawKey );
$appData['./nino/backups/memory'] = memory_get_usage() + 1048576;
[ $status, $body ] = $put( $appData, $old. '.php', $oldFormat );
$chunked = $put( $appData, $old. '.php', $archive );
unset( $appData['./nino/backups/memory'] );
check( 'an archive of format 1 that the memory limit does not carry opening is refused before it is opened: 413 with the sizes, nothing in the directory', $status === 413 && ( $body['code'] ?? '' ) === 'backups_upload_memory' && count( $body['params'] ?? [] ) === 2 && $tmpFiles() === [] );
check( '...and an archive in chunks is taken under the same limit', $chunked[0] === 200 && is_file( $dir. '/'. $old. '.php' ) === true );
unlink( $dir. '/'. $old. '.php' );
file_put_contents( $dir. '/'. $old. '.php', $oldFormat );
$snapshotsBefore = glob( $dir. '/pre-restore-*' ) ?: [];
$appData['./nino/backups/memory'] = memory_get_usage() + 1048576;
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $old ] );
unset( $appData['./nino/backups/memory'] );
check( 'the restore of an archive of format 1 from the list is refused the same way where the limit does not carry it, and nothing is restored or made', $status === 413 && ( $body['code'] ?? '' ) === 'backups_upload_memory' && ( glob( $dir. '/pre-restore-*' ) ?: [] ) === $snapshotsBefore );
unlink( $dir. '/'. $old. '.php' );
[ $status ] = $put( $appData, $old. '.php', $oldFormat );
check( 'an archive of format 1 is taken where the limit carries it, and is listed like any other', $status === 200 && is_file( $dir. '/'. $old. '.php' ) === true );
unlink( $dir. '/'. $old. '.php' );

// A project that has no key: the workbench makes one with the first request, so the copy is gone only where backups are off
$keyPath = $sandbox. '/private/.auth/backup-key.php';
$keyCopy = (string) file_get_contents( $keyPath );
unlink( $keyPath );
$appData['/nino/admin/backups'] = false;
[ $status, $body ] = $put( $appData, $old. '.php', $archive );
unset( $appData['/nino/admin/backups'] );
file_put_contents( $keyPath, $keyCopy );
check( 'a project without the copy of its key cannot check an archive, and says so: 409', $status === 409 && ( $body['code'] ?? '' ) === 'backups_upload_nokey' && is_file( $dir. '/'. $old. '.php' ) === false );

// A backup or a restore that runs
$holder = $appData;
$holder['./nino/filesystem/locks'] = [];
\Nino\Filesystem::lockFile( $holder, \Nino\Modules\Backups::LOCK_PATH );
[ $status, $body ] = $put( $appData, $old. '.php', $archive );
check( 'an upload while a backup or a restore runs is turned away: 409 busy, and nothing is written', $status === 409 && ( $body['code'] ?? '' ) === 'backups_busy' && is_file( $dir. '/'. $old. '.php' ) === false && $tmpFiles() === [] );
\Nino\Filesystem::unlockFile( $holder, \Nino\Modules\Backups::LOCK_PATH );
[ $status ] = $put( $appData, $old. '.php', $archive );
check( '...and the lock is given back by every upload: the next one goes through', $status === 200 );
unlink( $dir. '/'. $old. '.php' );

// Who may upload
$beforeIds = $ids();
\Nino\Auth::logoutUser( $appData );
backupsFile( $appData, $old. '.php', $archive );
[ $status ] = ninoCall( $appData, $upload );
check( 'logged out an upload is a 401', $status === 401 && $ids() === $beforeIds );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'backups/upload' );
check( '...also through the dispatch of the workbench', $status === 401 && $ids() === $beforeIds );
ninoUser( $appData, 'usersonly@example.com', [ \Nino\Modules\Users\Admin::MANAGE_PERM ] );
[ $status ] = ninoCall( $appData, $upload );
check( 'an account without the permission of the Backups panel gets a 403, and nothing is written', $status === 403 && $ids() === $beforeIds && $tmpFiles() === [] );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'backups/upload' );
check( '...also through the dispatch of the workbench', $status === 403 && $ids() === $beforeIds );
\Nino\Auth::deleteUser( $appData, 'usersonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'backups/upload', 403 );
check( 'a request the csrf guard refused is not looked at', $status === 403 && $ids() === $beforeIds );
@unlink( $_FILES['file']['tmp_name'] );

// An account with the permission of the panel alone: the list, Back up now and a restore as before, no download and no upload
ninoUser( $appData, 'backupsonly@example.com', [ \Nino\Modules\Backups\Admin::MANAGE_PERM ] );
$beforeIds = $ids();
[ $status, $response ] = $ask( $appData, $second );
check( 'an account with the panel\'s permission and no full access is refused the download with a 403, and no file is named', $status === 403 && array_key_exists( 'file', $response ) === false );
check( '...with the sentence it had and the code of full access', ( $response['body'] ?? null ) === [ 'error' => 'not allowed', 'code' => 'backups_full_access' ] );
[ $status, $body, $answered ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'date' => $second ], 'backups/download' );
check( '...also through the dispatch of the workbench', $status === 403 && array_key_exists( 'file', $answered['/nino/http/response'] ) === false );
[ $status, $body ] = $put( $appData, $old. '.php', $archive );
check( '...and the upload with a 403, nothing written', $status === 403 && $ids() === $beforeIds && $tmpFiles() === [] );
check( '...with the same sentence and code', $body === [ 'error' => 'not allowed', 'code' => 'backups_full_access' ] );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'backups/upload' );
check( '...also through the dispatch of the workbench', $status === 403 );
[ $status, $body ] = ninoCall( $appData, $list );
check( 'the list tells it is for an account without full access', $status === 200 && $body['full'] === false && count( $body['archives'] ) > 0 );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => '2001-02-03' ] );
check( '...a restore is answered as before: it is asked for the archive, not for full access', $status === 404 );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
check( '...and Back up now goes through', $status === 200 );
\Nino\Auth::deleteUser( $appData, 'backupsonly@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( 'an account with full access is told so', ninoCall( $appData, $list )[1]['full'] === true );

// Backups switched off: the upload changes no project, and puts an archive where a restore can use it
$appData['/nino/admin/backups'] = false;
[ $status ] = $put( $appData, $old. '.php', $archive );
unset( $appData['/nino/admin/backups'] );
check( 'while backups are switched off an archive can still be put back: a restore is what it is for', $status === 200 );
unlink( $dir. '/'. $old. '.php' );

// A feature that is on and whose manifest is refused stops a backup and a restore, which would lack its data: the download and the upload change nothing of the project
$modulesBefore = $appData['/nino/modules'];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Probe';
$appData['./nino/features/all'] = [];
$appData['./nino/features/rejected'] = [ 'Probe' => 'cannot be included: RuntimeException: boom (line 1)' ];
$refusal = \Nino\Backup::featureRefusal( $appData );
[ $status ] = $put( $appData, $old. '.php', $archive );
check( 'while a feature that is on has a refused manifest the upload goes through', $refusal !== null && $status === 200 );
[ $status, $response ] = $ask( $appData, $second );
check( '...and so does the download', $status === 200 && ( $response['file'] ?? '' ) === $dir. '/'. $second. '.php' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $old ] );
check( '...and the restore of the panel stays refused, with the reason of the backup', $status === 409 && is_file( $dir. '/'. $old. '.php' ) === true );
unset( $appData['./nino/features/rejected'], $appData['./nino/features/all'] );
$appData['/nino/modules'] = $modulesBefore;
unlink( $dir. '/'. $old. '.php' );


// --- Retention ----------------------------------------------------------------

echo "\nRetention\n";

// Three of each are kept; an upload does not delete, whatever it brings
foreach( [ '2020-01-01', '2020-01-02', '2020-01-03', '2020-01-04' ] as $day ) {
	[ $status, $body ] = $put( $appData, 'backup-example.com-'. $day. '.php', $archive );
	if( $status !== 200 )
		$dayFailed = $day;
}
$dailyNow = array_values( array_filter( $ids(), static fn( string $id ): bool => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $id ) === 1 ) );
check( 'an upload deletes nothing: of the daily kind there are more than the project keeps now', ! isset( $dayFailed ) && count( $dailyNow ) === 5 );
[ , $body ] = $put( $appData, '2019-12-31.php', $archive );
check( 'the answer says that an archive older than the newest of its kind the project keeps is the first to go, and how many that is', ( $body['drops'] ?? null ) === true && ( $body['keep'] ?? 0 ) === 3 );
$appData['/nino/admin/backups-daily'] = 10;
[ , $body ] = $put( $appData, '2019-12-30.php', $archive );
check( '...and that one that is among them is not', ( $body['drops'] ?? null ) === false && ( $body['keep'] ?? 0 ) === 10 );
$appData['/nino/admin/backups-daily'] = 3;

foreach( [ '2019-12-30-000001-manual', '2019-12-30-000002-manual', '2019-12-30-000003-manual' ] as $newer )
	$put( $appData, $newer. '.php', $archive );
[ , $body ] = $put( $appData, '2019-12-29-120000-manual.php', $archive );
check( 'an archive made by hand is counted among those of its own kind: with three newer ones it is over the limit', ( $body['kind'] ?? '' ) === 'manual' && ( $body['drops'] ?? null ) === true && ( $body['keep'] ?? 0 ) === 3 );
$appData['/nino/admin/backups-manual'] = 30;
[ , $body ] = $put( $appData, '2019-12-29-120001.php', $archive );
check( '...and with room for more it is not, and the older name is a time of day like the other', ( $body['drops'] ?? null ) === false && ( $body['keep'] ?? 0 ) === 30 && ( $body['kind'] ?? '' ) === 'manual' );
$appData['/nino/admin/backups-manual'] = 3;

$isHand = static fn( string $id ): bool => preg_match( '/^\d{4}-\d{2}-\d{2}-\d{6}/', $id ) === 1;
$handsBefore = array_values( array_filter( $ids(), $isHand ) );
$made = \Nino\Modules\Backups::now( $appData );
$hands = array_values( array_filter( $ids(), $isHand ) );
$days = array_values( array_filter( $ids(), static fn( string $id ): bool => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $id ) === 1 ) );
sort( $days );

// The newest three by date and time of those there were and the new one, whichever names they have: what a backup in the same second as an earlier one replaces is one archive
$expected = array_values( array_unique( array_merge( $handsBefore, [ (string) $made ] ) ) );
usort( $expected, static fn( string $a, string $b ): int => strcmp( substr( $b, 0, 17 ), substr( $a, 0, 17 ) ) ?: strcmp( $b, $a ) );
$expected = array_slice( $expected, 0, 3 );
sort( $expected );
sort( $hands );
check( 'the next backup that succeeds deletes what is over the limit of each kind, the uploaded archives with the others', is_string( $made ) === true && $hands === $expected && in_array( $made, $hands, true ) === true
	&& count( $handsBefore ) > 3 && $days === [ '2020-01-03', '2020-01-04', $today ] );

$uploadLimit = ninoCall( $appData, $list )[1]['uploadLimit'] ?? null;
check( 'the list says how large an upload can be: the limit of php, 0 where it names none', $uploadLimit === \Nino\Images::limits()['php'] );

// A feature that is on and has no directory is another case: it has no manifest and owns nothing a run could name. The backup and the restore of the panel go through, and each answers a note - a code and the directory as its param, which the panel words - that the feature is switched on and not installed
$appData['/nino/modules'][] = '\\Nino\\Modules\\Gone';
unset( $appData['./nino/features/all'], $appData['./nino/features/missing'], $appData['./nino/features/rejected'] );
ninoWarnings();
[ $status ] = $put( $appData, $old. '.php', $archive );
[ $nowStatus, $nowBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
check( 'while a feature is on and its directory is not there, Back up now goes through and the answer carries the note of it: the code and the directory', $status === 200 && $nowStatus === 200 && is_string( $nowBody['id'] ?? null ) === true
	&& \Nino\Backup::featureRefusal( $appData ) === null && ( $nowBody['note'] ?? null ) === [ 'code' => 'backups_feature_missing', 'params' => [ 'features/Gone' ] ] );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $nowBody['id'] ] );
check( '...and so does the restore, with the same note', $status === 200 && ( $body['note'] ?? null ) === [ 'code' => 'backups_feature_missing', 'params' => [ 'features/Gone' ] ] );
// Several features that are on and not installed: the note names each as its directory, the first ten of them, as the names of a sentence are
foreach( range( 1, 11 ) as $number )
	$appData['/nino/modules'][] = '\\Nino\\Modules\\Gone'. $number;
unset( $appData['./nino/features/all'], $appData['./nino/features/missing'], $appData['./nino/features/rejected'] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ , $manyBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
check( '...and the note of several names every directory as features/<name>, ten at the most and "... (+2)" behind them', ( $manyBody['note']['code'] ?? null ) === 'backups_feature_missing'
	&& ( $manyBody['note']['params'] ?? null ) === [ 'features/Gone, features/Gone1, features/Gone2, features/Gone3, features/Gone4, features/Gone5, features/Gone6, features/Gone7, features/Gone8, features/Gone9, ... (+2)' ] );
$appData['/nino/modules'] = $modulesBefore;
unset( $appData['./nino/features/rejected'], $appData['./nino/features/all'], $appData['./nino/features/missing'] );
@unlink( $dir. '/'. $old. '.php' );

// --- The code of every refusal --------------------------------------------------

echo "\nRefusals\n";

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
$restore	= [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ];
$now			= [ \Nino\Modules\Backups\Admin::class, 'apiNow' ];
$keyCopy	= $sandbox. '/private/.auth/backup-key.php';

/** What a refusal sent, as the bytes of its body: sentence, code and params - nothing else */
$refused = static function( string $label, array $answer, int $status, string $error, string $code, array $params = [] ): void {
	check( $label, $answer[0] === $status && $answer[1] === [ 'error' => $error, 'code' => $code ] + ( $params === [] ? [] : [ 'params' => $params ] ) );
};

/** The tar of the entries, headers written by hand: a name with a control character or a quote is one that a library refuses to write and a tar can hold */
$tarOf = static function( array $entries ): string {

	$tar = '';

	foreach( $entries as $name => $bytes ) {

		$header = str_pad( (string) $name, 100, "\0" ). sprintf( '%07o', 0644 ). "\0". sprintf( '%07o', 0 ). "\0". sprintf( '%07o', 0 ). "\0". sprintf( '%011o', strlen( $bytes ) ). "\0". sprintf( '%011o', 0 ). "\0"
			. '        '. ( str_ends_with( (string) $name, '/' ) === true ? '5' : '0' ). str_repeat( "\0", 100 ). "ustar\0". '00'. str_repeat( "\0", 247 );
		$header = substr( $header, 0, 148 ). sprintf( '%06o', array_sum( array_map( 'ord', str_split( $header ) ) ) ). "\0 ". substr( $header, 156 );
		$tar		.= str_pad( $header, 512, "\0" ). str_pad( $bytes, (int) ( ceil( strlen( $bytes ) / 512 ) * 512 ), "\0" );
	}

	return $tar. str_repeat( "\0", 1024 );
};

/** An archive of the project's own key: the entries as they are written, or the bytes of a tar; cut short at $cut bytes, or with $after behind it */
$ownArchive = static function( string $id, array|string $entries, int $cut = 0, string $after = '' ) use ( $dir, $rawKey, $tarOf ): void {

	$tar = is_array( $entries ) === true ? $tarOf( $entries ) : $entries;

	file_put_contents( $dir. '/'. $id. '.php', ninoSealed( (string) gzencode( ( $cut > 0 ? substr( $tar, 0, $cut ) : $tar ). $after ), $rawKey ) );
};

// An id that is no id, for the restore and for the download
$refused( 'a restore of an id that is none is 400 with the code of a name that is no archive\'s', ninoCall( $appData, $restore, [ 'date' => 'not a date' ] ), 400, 'invalid date', 'backups_id_invalid' );
[ $status, $response ] = $ask( $appData, '../config' );
check( '...and so is the download, which is read in the hidden frame by its code', $status === 400 && ( $response['body'] ?? null ) === [ 'error' => 'invalid date', 'code' => 'backups_id_invalid' ] && array_key_exists( 'file', $response ) === false );

// An id that has the shape of one and no archive, with the key there and without the archive directory
$refused( 'a restore of an archive that is not there is 404 with the code the download has for it', ninoCall( $appData, $restore, [ 'date' => '2001-02-03' ] ), 404, 'unknown backup date', 'backups_gone' );
// The guard of the panel makes the directory and the copy of the key anew for every request while backups are on, so these are the cases of a project that has them switched off
$appData['/nino/admin/backups'] = false;
rename( $dir, $dir. '.away' );
$refused( '...and so is one where there is no directory of archives', ninoCall( $appData, $restore, [ 'date' => '2001-02-03' ] ), 404, 'no backup available', 'backups_gone' );
rename( $dir. '.away', $dir );

// Without the key of the project that opens an archive: the copy is gone, or it holds no key
$keyBytes = (string) file_get_contents( $keyCopy );
unlink( $keyCopy );
$refused( 'a restore where the copy of the key is gone is 404 with the code of a key that is missing', ninoCall( $appData, $restore, [ 'date' => $second ] ), 404, 'no backup available', 'backups_upload_nokey' );
file_put_contents( $keyCopy, \Nino\Admin\Recovery::STUB_PREFIX. base64_encode( 'not a key' ). \Nino\Admin\Recovery::STUB_SUFFIX );
$ownArchive( '2002-03-03', [ 'text/de_DE.php' => '<?php return [];' ] );
$refused( '...and so is one where the copy holds no key of 32 bytes, with the status and the sentence the archive of another project has', ninoCall( $appData, $restore, [ 'date' => '2002-03-03' ] ), 422, 'the archive cannot be opened with this project\'s key', 'backups_upload_nokey' );

// What the copy holds is read as strictly as it is written: a character that is no base64 inside the value makes it no key, which a lenient decoder would pass over and open the archive with. A
// copy that a person left in another spelling - a line ending of another kind, an extra final newline, the value over two lines - is the key all the same
$rawB64 = (string) $appData['/nino/backup/key'];
$ownArchive( '2002-03-04', [ 'evil/x.txt' => 'x' ] );
file_put_contents( $keyCopy, \Nino\Admin\Recovery::STUB_PREFIX. substr( $rawB64, 0, 20 ). '!'. substr( $rawB64, 20 ). \Nino\Admin\Recovery::STUB_SUFFIX );
$refused( '...and so is one where the value has a character that is no base64 in it, though without it the value is the key', ninoCall( $appData, $restore, [ 'date' => '2002-03-04' ] ), 422, 'the archive cannot be opened with this project\'s key', 'backups_upload_nokey' );

foreach( [ 'a line ending of CRLF' => \Nino\Admin\Recovery::STUB_PREFIX. $rawB64. "';\r\n", 'an extra final newline' => \Nino\Admin\Recovery::STUB_PREFIX. $rawB64. \Nino\Admin\Recovery::STUB_SUFFIX. "\n",
	'the value over two lines' => \Nino\Admin\Recovery::STUB_PREFIX. substr( $rawB64, 0, 20 ). "\n". substr( $rawB64, 20 ). \Nino\Admin\Recovery::STUB_SUFFIX ] as $spelling => $bytes ) {
	file_put_contents( $keyCopy, $bytes );
	$opened = \Nino\Modules\Backups\Admin::restore( $appData, '2002-03-04' );
	check( 'a copy with '. $spelling. ' opens the archive of the project: the restore goes on to what the archive holds', ( $opened[2] ?? '' ) === 'backups_archive_entry' );
}

file_put_contents( $keyCopy, $keyBytes );
unlink( $dir. '/2002-03-04.php' );
unlink( $dir. '/2002-03-03.php' );
unset( $appData['/nino/admin/backups'] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// A key in config.php that is none, while a good copy of the key is there: a request of the workbench (see \Nino\Admin\Admin::guard()) reconciles the copy with config.php
// and leaves it as it is, so that the archives the project made are still opened with it: the project's own archive is taken by an upload, and not answered as one of another key
$configKept	= \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$keyKept		= $appData['/nino/backup/key'];
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => 'not a key' ] + $configKept );
$appData['/nino/backup/key'] = 'not a key';
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
ninoWarnings();
check( 'a key in config.php that is none is not copied over the copy of the key by a request of the workbench: the copy holds the bytes it held', (string) file_get_contents( $keyCopy ) === $keyBytes );
[ $keptStatus, $keptBody ] = $put( $appData, '2025-03-05-050607-manual.php', $archive );
check( '...and the archive the project made is taken by an upload, not answered as the archive of another key', $keptStatus === 200 && ( $keptBody['code'] ?? null ) !== 'backups_upload_nokey' );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $keyKept ] + $configKept );
$appData['/nino/backup/key'] = $keyKept;
@unlink( $dir. '/2025-03-05-050607-manual.php' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// A key that config.php has lost - the entry gone, or a value that is no text - while a good copy of the key is there: the key of the copy is taken into config.php and the copy stays
// as it is, so that the archives the project made are still opened; a request of the workbench reaches it through maybeRun()
$configAfter = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$lostKey		 = static function( mixed $value ) use ( &$appData, $configKept ): void {

	\Nino\Filesystem::putFileContent( $appData, '/config.php', array_diff_key( $configKept, [ '/nino/backup/key' => 1 ] ) + ( $value === null ? [] : [ '/nino/backup/key' => $value ] ) );
	unset( $appData['/nino/backup/key'] );
};
$stubbed		 = static fn( string $key ): string => \Nino\Modules\Backups::STUB_PREFIX. $key. \Nino\Modules\Backups::STUB_SUFFIX;

foreach( [ 'missing from config.php' => null, 'an integer in config.php' => 123, 'an empty text in config.php' => '' ] as $kind => $value ) {

	file_put_contents( $keyCopy, $keyBytes );
	$lostKey( $value );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $appData );
	$warnings = ninoWarnings();
	if( $value === '' ) {
		// An empty text is a text: it stays and is not copied, as any text that is no key
		check( 'a key that is '. $kind. ' is a text that is no key: it stays, and the copy is the bytes it was', $configAfter()['/nino/backup/key'] === '' && (string) file_get_contents( $keyCopy ) === $keyBytes );
		continue;
	}
	check( 'a key that is '. $kind. ' is taken from the copy: config.php holds it and the copy is the bytes it was', $configAfter()['/nino/backup/key'] === $keyKept && $appData['/nino/backup/key'] === $keyKept && (string) file_get_contents( $keyCopy ) === $keyBytes && $warnings === [] );
	[ $keptStatus ] = $put( $appData, '2025-03-06-050607-manual.php', $archive );
	check( '...and the archive the project made is opened with it', $keptStatus === 200 );
	@unlink( $dir. '/2025-03-06-050607-manual.php' );
	\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
}

// A good key in config.php that differs from the copy is the key the project is changed to: the copy follows it
$otherKey = base64_encode( random_bytes( 32 ) );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $otherKey ] + $configKept );
$appData['/nino/backup/key'] = $otherKey;
\Nino\Modules\Backups::maybeRun( $appData );
check( 'a good key in config.php that is not the key of the copy is the key of the project: the copy follows it', $configAfter()['/nino/backup/key'] === $otherKey && (string) file_get_contents( $keyCopy ) === $stubbed( $otherKey ) );
file_put_contents( $keyCopy, $keyBytes );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $keyKept ] + $configKept );
$appData['/nino/backup/key'] = $keyKept;

// Where there is no copy - none at all, or an empty file - a new key is made and goes into both
foreach( [ 'no copy' => null, 'an empty copy' => '' ] as $kind => $bytes ) {

	$bytes === null ? unlink( $keyCopy ) : file_put_contents( $keyCopy, $bytes );
	$lostKey( null );
	\Nino\Modules\Backups::maybeRun( $appData );
	$made = $configAfter()['/nino/backup/key'] ?? null;
	check( 'a key missing from config.php with '. $kind. ' is made anew: a key of 32 bytes in config.php and in the copy', is_string( $made ) === true && $made !== $keyKept && strlen( (string) base64_decode( $made, true ) ) === 32
		&& (string) file_get_contents( $keyCopy ) === $stubbed( $made ) );
}

// ...and so is a folder of the copy that is not there: it is proven absent by the listing of its parent, and the folder is made with the new key
$authDir = dirname( $keyCopy );
rename( $authDir, $authDir. '.away' );
$lostKey( null );
\Nino\Modules\Backups::maybeRun( $appData );
$made = $configAfter()['/nino/backup/key'] ?? null;
check( 'a key missing from config.php with no folder of the copy is made anew: a key of 32 bytes in config.php and in the copy', is_string( $made ) === true && $made !== $keyKept && strlen( (string) base64_decode( $made, true ) ) === 32
	&& (string) file_get_contents( $keyCopy ) === $stubbed( $made ) );
\Nino\Filesystem::removeDir( $authDir );
rename( $authDir. '.away', $authDir );

// A copy that a person left in another spelling - a line ending of another kind, no final newline or an extra one, the value over two lines, padding bits that are not zero - holds the key all the same:
// it goes into config.php, the archives are opened, and the copy is put in its canonical form
$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
$spelled	= [
	'a line ending of CRLF' 				=> \Nino\Modules\Backups::STUB_PREFIX. $keyKept. "';\r\n",
	'no final newline' 							=> \Nino\Modules\Backups::STUB_PREFIX. $keyKept. "';",
	'an extra final newline' 				=> $stubbed( $keyKept ). "\n",
	'the value over two lines' 			=> \Nino\Modules\Backups::STUB_PREFIX. substr( $keyKept, 0, 20 ). "\n". substr( $keyKept, 20 ). \Nino\Modules\Backups::STUB_SUFFIX,
	'padding bits that are not zero' => \Nino\Modules\Backups::STUB_PREFIX. substr( $keyKept, 0, 42 ). $alphabet[ strpos( $alphabet, $keyKept[42] ) ^ 1 ]. '='. \Nino\Modules\Backups::STUB_SUFFIX,
];

foreach( $spelled as $kind => $bytes ) {

	file_put_contents( $keyCopy, $bytes );
	$lostKey( null );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $appData );
	$warnings = ninoWarnings();
	$taken 		= $configAfter()['/nino/backup/key'] ?? null;
	check( 'a copy with '. $kind. ' holds the key: config.php takes it'. ( $kind === 'padding bits that are not zero' ? ' in its canonical spelling' : '' ), is_string( $taken ) === true && strlen( (string) base64_decode( $taken, true ) ) === 32 && $warnings === []
		&& ( $kind === 'padding bits that are not zero' ? $taken === base64_encode( (string) base64_decode( substr( $bytes, strlen( \Nino\Modules\Backups::STUB_PREFIX ), -strlen( \Nino\Modules\Backups::STUB_SUFFIX ) ), true ) ) : $taken === $keyKept ) );
	check( '...and the copy is the stub of that key', (string) file_get_contents( $keyCopy ) === $stubbed( (string) $taken ) );

	if( $kind !== 'padding bits that are not zero' ) {
		[ $keptStatus ] = $put( $appData, '2025-03-07-050607-manual.php', $archive );
		check( '...and the archive the project made is opened with it', $keptStatus === 200 );
		@unlink( $dir. '/2025-03-07-050607-manual.php' );
		\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
	}
}

file_put_contents( $keyCopy, $keyBytes );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $keyKept ] + $configKept );
$appData['/nino/backup/key'] = $keyKept;

// A copy in doubt - content that is no key in any spelling, a directory at its place - makes no key: the run fails with the notice of the copy, config.php is not written and nothing is put over the copy
$doubt = [
	'a stub around a text that is no key' 	=> $stubbed( base64_encode( 'not a key' ) ),
	'text that is no stub' 									=> 'garbage',
	'another stub' 													=> "<?php return '". $keyKept. "';\n",
	'a stub that ends early' 								=> substr( $stubbed( $keyKept ), 0, 60 ),
	'a key of the wrong length' 						=> $stubbed( base64_encode( random_bytes( 31 ) ) ),
	'a directory' 													=> null,
	'a link to nothing' 										=> false,
];

$manualBefore = glob( $dir. '/*-manual.php' ) ?: [];

foreach( $doubt as $kind => $bytes ) {

	unlink( $keyCopy );
	$bytes === null ? mkdir( $keyCopy ) : ( $bytes === false ? symlink( $keyCopy. '.nowhere', $keyCopy ) : file_put_contents( $keyCopy, $bytes ) );
	$lostKey( null );
	$configBefore = (string) file_get_contents( $sandbox. '/private/config.php' );
	ninoWarnings();
	\Nino\Modules\Backups::maybeRun( $appData );
	$warnings = ninoWarnings();
	[ $nowStatus, $nowBody ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
	$left = [ $bytes === null ? is_dir( $keyCopy ) : ( $bytes === false ? is_link( $keyCopy ) : (string) file_get_contents( $keyCopy ) === $bytes ), (string) file_get_contents( $sandbox. '/private/config.php' ) === $configBefore, isset( $appData['/nino/backup/key'] ) ];
	$bytes === null ? rmdir( $keyCopy ) : unlink( $keyCopy );
	check( 'a copy that is '. $kind. ' makes no key: config.php is not written and the copy is as it was', $left === [ true, true, false ] );
	check( '...and the run says so, in the words of the copy', $warnings === [ 'Backup failed: the copy of the backup key could not be read' ] );
	check( '...and a backup by hand answers 500 with the code of the copy, and no archive is made', $nowStatus === 500 && ( $nowBody['code'] ?? '' ) === 'backups_key_copy' && glob( $dir. '/*-manual.php' ) === ( $manualBefore ) );
	file_put_contents( $keyCopy, $keyBytes );
}

\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/backup/key' => $keyKept ] + $configKept );
$appData['/nino/backup/key'] = $keyKept;
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// A copy that the user of php cannot reach - the folder it lies in cannot be searched, as it is after files were put back by SFTP - is not "no copy": the file_exists() of it says no, and a new key
// put into config.php would be put over the copy once the permissions are right. The suites run as root, who searches any folder, so the check is a child that runs as another user
if( posix_geteuid() !== 0 || is_executable( '/usr/bin/setpriv' ) === false )
	echo "SKIP  - a folder of the copy that cannot be searched (needs root and setpriv)\n";
else {
	exec( implode( ' ', array_map( 'escapeshellarg', [ '/usr/bin/setpriv', '--reuid=65534', '--regid=65534', '--clear-groups', 'env', '-u', 'TMPDIR', PHP_BINARY, __FILE__, 'doubt' ] ) ). ' 2>&1', $doubtOut, $doubtStatus );
	$doubtAnswer = json_decode( implode( "\n", $doubtOut ), true );
	check( 'a folder of the copy that cannot be searched makes no key: config.php is not written, the copy is as it was and the run says it could not read it',
		$doubtStatus === 0 && is_array( $doubtAnswer ) === true && $doubtAnswer['config'] === true && $doubtAnswer['copy'] === true && $doubtAnswer['key'] === false && $doubtAnswer['warnings'] === [ 'Backup failed: the copy of the backup key could not be read' ] );
}

// A copy that this user may not read - the file has no permissions, or the folder of it cannot be searched - is a copy in doubt, whichever request reads it: an upload and a restore of the list answer with the
// code of the copy (500), never a crash and never "no key"; a restore with the key somebody typed goes on, and nothing of the copy is changed. The child runs under the handler of errors of the kernel, where
// a warning of the read ends the request, so an answer that is there is one the read did not warn for
if( posix_geteuid() !== 0 || is_executable( '/usr/bin/setpriv' ) === false )
	echo "SKIP  - a copy of the key that cannot be read (needs root and setpriv)\n";
else
	foreach( [ 'file' => 'a file without permissions', 'folder' => 'a folder that cannot be searched' ] as $where => $what ) {

		$unreadableOut = [];
		exec( implode( ' ', array_map( 'escapeshellarg', [ '/usr/bin/setpriv', '--reuid=65534', '--regid=65534', '--clear-groups', 'env', '-u', 'TMPDIR', PHP_BINARY, __FILE__, 'unreadable', $where ] ) ). ' 2>&1', $unreadableOut, $unreadableStatus );
		$unreadable = json_decode( implode( "\n", $unreadableOut ), true );
		$inDoubt 		= [ 500, [ 'error' => 'the copy of the backup key could not be read', 'code' => 'backups_key_copy' ] ];
		check( 'with '. $what. ' as the copy of the key an upload answers 500 with the code of the copy and keeps nothing', $unreadableStatus === 0 && is_array( $unreadable ) === true && $unreadable['upload'] === $inDoubt && ( $unreadable['left'][0] ?? null ) === false );
		check( '...and so does a restore of the list, which is not "no backup available": nothing is restored and no safety snapshot is made', is_array( $unreadable ) === true && $unreadable['restore'] === $inDoubt && ( $unreadable['left'][1] ?? null ) === false );
		check( '...and a restore with a typed key goes on without the copy, and the copy and config.php are as they were', is_array( $unreadable ) === true && $unreadable['typed'] === true && $unreadable['copy'] === true && $unreadable['config'] === true );
	}

// A pipe at the place of the copy is never opened - the open of it would hold the request, and the lock of config.php with it: the child ends by itself, or the limit ends it
exec( 'timeout 20 '. escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( __FILE__ ). ' fifo 2>&1', $fifoOut, $fifoStatus );
$fifoAnswer = json_decode( implode( "\n", $fifoOut ), true );
check( 'a pipe at the place of the copy is a copy in doubt, and is not opened: no key, config.php is not written, the pipe is where it was, and the request ends',
	$fifoStatus === 0 && is_array( $fifoAnswer ) === true && $fifoAnswer['config'] === true && $fifoAnswer['fifo'] === true && $fifoAnswer['key'] === false && $fifoAnswer['warnings'] === [ 'Backup failed: the copy of the backup key could not be read' ] );

// Two requests that find the key missing while another holds the lock of config.php: the copy that is put there in the meantime is what both take, which is only so where the copy is read under the lock.
// The children are seen to wait in the table of the locks, no time is waited for
$race 		= backupsProject( 'backups-race' );
$raceBase = ninoSandboxDir( $race );
$raceCopy = \Nino\Modules\Backups::keyPath( $race );
$raceKey 	= $race['/nino/backup/key'];
$raceBytes = (string) file_get_contents( $raceCopy );
$config 	= \Nino\Filesystem::getFileContent( $race, '/config.php', [] );
unset( $config['/nino/backup/key'] );
\Nino\Filesystem::putFileContent( $race, '/config.php', $config );
unlink( $raceCopy );
$raceHeld = \Nino\Filesystem::lockFile( $race, '/config.php' );
$kids 		= [];

foreach( [ 1, 2 ] as $number )
	$kids[ $number ] = [ proc_open( [ PHP_BINARY, __FILE__, 'wait', $raceBase, $raceBase. '/ready'. $number ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes ), $pipes ];

$pids 		= array_map( static fn( array $kid ): int => (int) ( proc_get_status( $kid[0] )['pid'] ?? 0 ), $kids );
$waiting 	= 0;
$until 		= microtime( true ) + 60;

while( $raceHeld === true && $waiting < 2 && microtime( true ) < $until ) {

	$waiting = 0;

	foreach( explode( "\n", (string) file_get_contents( '/proc/locks' ) ) as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/\s(\d+)\s+[0-9a-f]+:[0-9a-f]+:\d+\s/', $line, $found ) === 1 && in_array( (int) $found[1], $pids, true ) === true )
			$waiting++;
}

check( 'two requests wait for the lock of config.php, which this one holds', $raceHeld === true && $waiting === 2 );
file_put_contents( $raceCopy, $raceBytes );
\Nino\Filesystem::unlockFile( $race, '/config.php' );

$answers = [];
foreach( $kids as $number => [ $process, $pipes ] ) {
	$answers[ $number ] = trim( (string) stream_get_contents( $pipes[1] ) ). trim( (string) stream_get_contents( $pipes[2] ) );
	proc_close( $process );
}

clearstatcache();
check( 'both take the key of the copy that was put there while they waited: one key, the one of config.php, and the copy is as it was',
	$answers === [ 1 => 'KEY '. $raceKey, 2 => 'KEY '. $raceKey ] && ( \Nino\Filesystem::getFileContent( $race, '/config.php', [], true )['/nino/backup/key'] ?? null ) === $raceKey && (string) file_get_contents( $raceCopy ) === $raceBytes );

// An archive of the project's own key that holds what a restore does not take: the entry is a param of the code, cleaned as a name of a log line is
$ownArchive( '2002-01-01', [ 'evil/x.txt' => 'x' ] );
$refused( 'a restore of an archive that holds a path that is none of the project\'s is 422, with the sentence and the entry as the one param', ninoCall( $appData, $restore, [ 'date' => '2002-01-01' ] ), 422, 'the backup holds a path that is none of the project\'s: evil/x.txt', 'backups_archive_entry', [ 'evil/x.txt' ] );

$odd = "evil/<b>\"%s\" [[/_admin/x]]\x01\xc3\xa9.txt";
$ownArchive( '2002-01-02', [ $odd => 'x' ] );
$answer = ninoCall( $appData, $restore, [ 'date' => '2002-01-02' ] );
$refused( '...a name that spells markup, a place of a sentence, a fill, a control character and a letter is one printable ascii entry: the same in the sentence and in the param', $answer, 422, 'the backup holds a path that is none of the project\'s: evil/<b>"%s" [[/_admin/x]]???.txt', 'backups_archive_entry', [ 'evil/<b>"%s" [[/_admin/x]]???.txt' ] );

$ownArchive( '2002-01-03', [ 'evil/'. str_repeat( 'a', 90 ). '.txt' => 'x' ] );
$answer = ninoCall( $appData, $restore, [ 'date' => '2002-01-03' ] );
check( '...cut at 80 characters, the last three of them dots', $answer[0] === 422 && ( $answer[1]['params'] ?? [] ) === [ 'evil/'. str_repeat( 'a', 72 ). '...' ] && $answer[1]['error'] === 'the backup holds a path that is none of the project\'s: evil/'. str_repeat( 'a', 72 ). '...' );

// A name with a line break and a mark of direction is cleaned in the sentence and in the param of the answer, as it is for the entry of a staging
$ownArchive( '2002-02-01', [ "evil/a\nb\u{202E}c.txt" => 'x' ] );
$answer = ninoCall( $appData, $restore, [ 'date' => '2002-02-01' ] );
check( '...a line break and a mark of direction in the name of an entry are question marks in the sentence and in the param, which hold no control character',
	$answer[0] === 422 && ( $answer[1]['params'] ?? [] ) === [ 'evil/a?b???c.txt' ] && $answer[1]['error'] === 'the backup holds a path that is none of the project\'s: evil/a?b???c.txt'
	&& preg_match( '/^[\x20-\x7e]*$/D', $answer[1]['error'] ) === 1 && preg_match( '/^[\x20-\x7e]*$/D', (string) ( $answer[1]['params'][0] ?? '' ) ) === 1 );
$stagedRoot = ninoSandboxDir( $appData ). '/staged-names';
mkdir( $stagedRoot. "/a\nb\u{202E}c", 0777, true );
file_put_contents( $stagedRoot. "/a\nb\u{202E}c/f.txt", 'x' );
$stagedEntry = null;
$stagedSaid = \Nino\Backup::staged( $stagedRoot, $stagedEntry );
check( '...and a staging that holds such a name says it as printable characters, in the sentence and in the entry', is_string( $stagedSaid ) === true && is_string( $stagedEntry ) === true && $stagedEntry !== ''
	&& preg_match( '/^[\x20-\x7e]*$/D', $stagedSaid ) === 1 && preg_match( '/^[\x20-\x7e]*$/D', $stagedEntry ) === 1 && str_contains( $stagedEntry, 'a?b???c' ) === true );
\Nino\Filesystem::removeDir( $stagedRoot );
// A list of names that is cut says how many names it leaves out, and a name that is cut ends in dots within its length
check( '...twelve names are ten and the number of the two that are left out, and a name of 120 characters is 77 of them and three dots',
	\Nino\Backup::nameList( array_map( static fn( int $number ): string => 'f'. $number, range( 1, 12 ) ) ) === 'f1, f2, f3, f4, f5, f6, f7, f8, f9, f10, ... (+2)'
	&& \Nino\Backup::nameList( array_map( static fn( int $number ): string => 'f'. $number, range( 1, 10 ) ) ) === 'f1, f2, f3, f4, f5, f6, f7, f8, f9, f10'
	&& \Nino\Backup::nameList( [ str_repeat( 'x', 120 ) ] ) === str_repeat( 'x', 77 ). '...' && \Nino\Backup::nameList( [ str_repeat( 'x', 80 ) ] ) === str_repeat( 'x', 80 ) );

// A file below fonts/ that is no part of a font reaches the staged copy: the reader of the unpacked files names it as well
$ownArchive( '2002-01-04', [ 'fonts/a b/"<i>".php' => 'x', 'text/de_DE.php' => '<?php return [];' ] );
$refused( '...and so does a file below fonts/ that is no part of a font', ninoCall( $appData, $restore, [ 'date' => '2002-01-04' ] ), 422, 'the backup holds a file that is no part of a font: fonts/a b/"<i>".php', 'backups_archive_entry', [ 'fonts/a b/"<i>".php' ] );

// What an archive that is cut, or followed by data, or not unpacked names no entry of: the code is the one of a file that is none of ours
$plainTar = $tarOf( [ 'text/de_DE.php' => str_repeat( 'x', 4000 ) ] );
$ownArchive( '2002-01-05', $plainTar, 0, 'junk' );
$refused( 'an archive with data behind the end of its tar is 422 with the code of a file that is no backup of ours', ninoCall( $appData, $restore, [ 'date' => '2002-01-05' ] ), 422, 'the backup holds data after its end', 'backups_upload_format' );
$ownArchive( '2002-01-06', $plainTar, 1500 );
$refused( '...and so is one whose tar ends inside a file, which is a 500 that is not a write', ninoCall( $appData, $restore, [ 'date' => '2002-01-06' ] ), 500, 'the backup could not be unpacked: the backup ends inside a file', 'backups_upload_format' );
$ownArchive( '2002-01-07', str_repeat( 'x', 2048 ) );
// An archive that cannot be unpacked because of the way it is built - a file and then a file below it, a file and then a folder of its name, a folder and then a file of its name -
// is the shape of the archive, and no write that failed
$shapes = [
	'2002-01-08' => [ [ 'text/a' => 'x', 'text/a/b.php' => 'y' ], 'a directory could not be made' ],
	'2002-01-09' => [ [ 'text/a' => 'x', 'text/a/' => '' ], 'a directory could not be made' ],
	'2002-01-10' => [ [ 'text/d/' => '', 'text/d' => 'x' ], 'a file could not be made' ],
];
foreach( $shapes as $id => [ $entries, $says ] ) {
	$ownArchive( $id, $tarOf( $entries ) );
	$refused( 'an archive that makes a '. ( $says === 'a file could not be made' ? 'file where a folder is' : 'folder where a file is, or a file below one' ). ' ('. $id. ') is a 500 of the unpacking with the code of an archive that is no backup of ours: nothing is wrong with the disk',
		ninoCall( $appData, $restore, [ 'date' => $id ] ), 500, 'the backup could not be unpacked: '. $says, 'backups_upload_format' );
	unlink( $dir. '/'. $id. '.php' );
}
$refused( '...and an archive that is no tar', ninoCall( $appData, $restore, [ 'date' => '2002-01-07' ] ), 422, 'the backup is not a tar archive', 'backups_upload_format' );

foreach( [ '2002-01-01', '2002-01-02', '2002-01-03', '2002-01-04', '2002-01-05', '2002-01-06', '2002-01-07' ] as $made )
	unlink( $dir. '/'. $made. '.php' );

// What ends a backup or the safety copy of a restore with no cause the module knows: one code, and the sentence of the server as its param. A failure that the packing
// reports through the seam of the tests stands for it
$ownArchive( '2004-01-01', [ 'text/de_DE.php' => '<?php return [];' ] );
\Nino\Backup::$packing = static function( string $event ): void {
	if( $event === 'looked' )
		throw new RuntimeException( "probe: the files said no \xc3\xa9" );
};
try {
	$failedNow			= ninoCall( $appData, $now );
	$failedRestore	= ninoCall( $appData, $restore, [ 'date' => '2004-01-01' ] );
}
finally {
	\Nino\Backup::$packing = null;
}
$refused( 'a backup that ends for no cause the module knows is a 500 with the code of a failure and the sentence of the server as its param, cleaned as a name is', $failedNow, 500, "probe: the files said no \xc3\xa9", 'backups_failed', [ 'probe: the files said no ??' ] );
$longSentence = 'the files said no: '. str_repeat( 'long ', 100 );
\Nino\Backup::$packing = static function( string $event ) use ( $longSentence ): void {
	if( $event === 'looked' )
		throw new RuntimeException( $longSentence );
};
try {
	$failedLong = ninoCall( $appData, $now );
}
finally {
	\Nino\Backup::$packing = null;
}
check( '...and the sentence of the server is cut at 240 characters in the param, while the sentence of the answer is whole', $failedLong[0] === 500 && $failedLong[1]['error'] === $longSentence && ( $failedLong[1]['params'] ?? [] ) === [ substr( $longSentence, 0, 237 ). '...' ] && strlen( $longSentence ) > 240 );
$refused( '...and so is the safety copy of a restore', $failedRestore, 500, "the safety snapshot could not be made: probe: the files said no \xc3\xa9", 'backups_failed', [ 'the safety snapshot could not be made: probe: the files said no ??' ] );
\Nino\Backup::$packing = static function( string $event ) use ( $longSentence ): void {
	if( $event === 'looked' )
		throw new RuntimeException( $longSentence );
};
try {
	$failedLongRestore = ninoCall( $appData, $restore, [ 'date' => '2004-01-01' ] );
}
finally {
	\Nino\Backup::$packing = null;
}
check( '...and the safety copy of a restore cuts it at 240 characters in the param as well, while the sentence of the answer is whole', $failedLongRestore[0] === 500 && ( $failedLongRestore[1]['code'] ?? '' ) === 'backups_failed'
	&& $failedLongRestore[1]['error'] === 'the safety snapshot could not be made: '. $longSentence && ( $failedLongRestore[1]['params'] ?? [] ) === [ substr( 'the safety snapshot could not be made: '. $longSentence, 0, 237 ). '...' ] );
unlink( $dir. '/2004-01-01.php' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

// A lock of config.php that cannot be taken: the write that failed
$lock = $sandbox. '/private/data/.locks/'. sha1( '/config.php' ). '.lock';
@unlink( $lock );
mkdir( $lock, 0777, true );
$refused( 'a backup by hand where the lock of config.php cannot be taken is the 500 of a write that failed', ninoCall( $appData, $now ), 500, 'config.php could not be locked', 'backups_write' );
rmdir( $lock );

// An archive that this process cannot open for reading: the user nobody does not own the file, and the folders and the lock files of the project are open to it. Where the
// temporary directory is not open to every user, the restore cannot start as nobody and the case is not driven
if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	$unreadable = '2002-02-02';
	$ownArchive( $unreadable, [ 'text/de_DE.php' => '<?php return [];' ] );
	$nobody = posix_getpwnam( 'nobody' );

	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
		if( $one->isLink() === false )
			chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

	chmod( $dir. '/'. $unreadable. '.php', 0600 );

	$became = false;

	try {
		$became = posix_seteuid( (int) $nobody['uid'] );
		$answer = $became === true ? ninoCall( $appData, $restore, [ 'date' => $unreadable ] ) : [ 0, [] ];
	}
	finally {
		if( $became === true )
			posix_seteuid( 0 );
	}

	$refused( 'a restore of an archive that the server cannot read is the 500 it was, with the code of an archive that cannot be read and its id as the param', $answer, 500, 'the backup could not be written for unpacking', 'backups_unreadable', [ $unreadable ] );
	unlink( $dir. '/'. $unreadable. '.php' );

	// A write that fails with nothing of the wrong kind in the way: the unpacking into a folder that nobody may write to - for a folder entry, for a file below a folder that is to
	// be made, and for a file at the top - says it is a write, by the call the restore takes
	$stage = $sandbox. '/stage-closed';
	mkdir( $stage, 0755 );
	$writes = [];

	foreach( [ 'a folder entry' => [ [ 'newdir/' => '' ], 'a directory could not be made' ], 'a file below a folder' => [ [ 'sub/f.txt' => 'x' ], 'a directory could not be made' ], 'a file at the top' => [ [ 'top.txt' => 'x' ], 'a file could not be made' ] ] as $what => [ $entries, $says ] ) {

		$gz = $sandbox. '/unpack-'. count( $writes ). '.tar.gz';
		file_put_contents( $gz, gzencode( $tarOf( $entries ) ) );
		chmod( $gz, 0644 );
		$wrote = false;
		$failure = null;
		$became = false;

		try {
			$became = posix_seteuid( (int) $nobody['uid'] );
			$failure = $became === true ? \Nino\Backup::unpack( $gz, $stage, $wrote ) : null;
		}
		finally {
			if( $became === true )
				posix_seteuid( 0 );
		}

		$writes[$what] = [ $failure, $wrote ];
		check( 'unpacking '. $what. ' where nobody may write is a write that failed, in the sentence it had', $failure === $says && $wrote === true );
		unlink( $gz );
	}

	rmdir( $stage );
}
else
	echo "  --  the restore of an archive that cannot be read and the three writes of an unpacking that fail are not driven: they need root and a temporary directory that every user may write to\n";

// --- The names a restore that is done in part gives ---------------------------------

echo "\nThe names of a restore that is done in part\n";

// Twelve files that cannot be put back - a folder stands where each of them goes - with names that hold a place of a sentence, a fill and a letter that is no ascii
// (the safety snapshot packs the folders, which a name with markup or a control character in it would stop): the answer of the panel names ten of them as a log
// line does, and says how many there are
$odd	= static fn( int $number ): string => sprintf( '%02d', $number ). " %s [[x]] \xc3\xa9.css";
$shown	= static fn( int $number ): string => 'assets/'. sprintf( '%02d', $number ). ' %s [[x]] ??.css';
$entries = [];
foreach( range( 1, 12 ) as $number ) {
	$entries['assets/'. $odd( $number )] = '.a { color: red; }';
	mkdir( $sandbox. '/private/assets/'. $odd( $number ), 0755, true );
	file_put_contents( $sandbox. '/private/assets/'. $odd( $number ). '/inner.txt', 'live inner' );
}
$ownArchive( '2003-01-01', $entries );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = ninoCall( $appData, $restore, [ 'date' => '2003-01-01' ] );
$cutShown = array_map( $shown, range( 1, 12 ) );
check( 'a restore that could not put twelve files back stopped halfway: 500 with the code of that and the archive that holds the state before', $status === 500 && ( $body['code'] ?? '' ) === 'backups_restore_partial' && count( $body['params'] ?? [] ) === 1
	&& str_starts_with( (string) $body['params'][0], 'pre-restore-' ) === true && ( $body['error'] ?? '' ) === 'the restore is done in part: a file could not be written, the disk may be full' );
check( '...the answer names ten of them, the entry of the archive first, each as printable ascii and none as the bytes it has on the disk', is_array( $body['cut'] ?? null ) === true && count( $body['cut'] ) === 10 && $body['cut'][0] === 'assets'
	&& array_diff( array_slice( $body['cut'], 1 ), $cutShown ) === [] && count( array_unique( $body['cut'] ) ) === 10 && preg_match( '/^[\x20-\x7e]+$/', implode( '', $body['cut'] ) ) === 1 );
check( '...and how many there are in all: the entry and the twelve files, which the restore itself and the answer cut short', ( $body['totals'] ?? null ) === [ 'cut' => 13 ] && array_keys( array_intersect_key( $body, array_flip( [ 'features', 'files', 'taken', 'written', 'waiting' ] ) ) ) === [] );
$logged = $logLines( 80 );
check( '...and the log line keeps the names the restore cut it to as the bytes they have - the entry first, the letters that are no ascii as they are, none cleaned: the activity log cuts the line by its own length', preg_match( '/Restore Backup 2003-01-01 failed \(500\) in part, the state before is the archive pre-restore-[0-9-]+, the copy of assets, assets\/\d\d %s \[\[x\]\] \xc3\xa9\.css, assets\/\d\d %s/', $logged ) === 1
	&& str_contains( $logged, '??.css' ) === false );

foreach( range( 1, 12 ) as $number ) {
	unlink( $sandbox. '/private/assets/'. $odd( $number ). '/inner.txt' );
	rmdir( $sandbox. '/private/assets/'. $odd( $number ) );
}
unlink( $dir. '/2003-01-01.php' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

// A name with an escape byte and a mark of direction in it, which the reader of the archive takes (and which the tar carries, as a line break it does not): the file cannot be put back - a file of the project stands where its
// folder goes - and the log of errors names it as printable ascii, in one line
file_put_contents( $sandbox. '/private/assets/sub', 'a file where the archive has a folder' );
$ownArchive( '2003-01-02', [ "assets/sub/x\x1by\u{202E}gpj.css" => '.a { color: red; }' ] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, $restore, [ 'date' => '2003-01-02' ] );
$warned = array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_starts_with( $line, 'Restore: ' ) === true ) );
check( 'the warning of a file that could not be put back names it as printable ascii: an escape byte and a mark of direction in the name are no part of the log of errors',
	$status === 500 && ( $body['cut'] ?? [] ) === [ 'assets/sub/x?y???gpj.css' ] && $warned === [ 'Restore: the copy of assets/sub/x?y???gpj.css is not whole: a file could not be written, the disk may be full' ] );
// A name of more than 80 characters, with an escape byte and a mark of direction in it: the log of errors names the file whole - the answer's field cuts it at 80 - and cleaned
$longName = 'assets/sub/'. str_repeat( 'p', 60 ). "\x1b". "\u{202E}". str_repeat( 'q', 20 ). '.css';
$ownArchive( '2003-01-03', [ $longName => '.a { color: red; }' ] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, $restore, [ 'date' => '2003-01-03' ] );
$warned = array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_starts_with( $line, 'Restore: ' ) === true ) );
$whole = 'assets/sub/'. str_repeat( 'p', 60 ). '?'. '???'. str_repeat( 'q', 20 ). '.css';
check( 'the warning names a file whole where its name is longer than 80 characters, cleaned, while the field of the answer holds the first 80',
	strlen( $whole ) > 80 && $status === 500 && ( $body['cut'] ?? [] ) === [ substr( $whole, 0, 77 ). '...' ] && $warned === [ 'Restore: the copy of '. $whole. ' is not whole: a file could not be written, the disk may be full' ] );
unlink( $dir. '/2003-01-03.php' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );
unlink( $sandbox. '/private/assets/sub' );
unlink( $dir. '/2003-01-02.php' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

// Twelve files with short names: the log line holds every name the restore cut it to, the last among them
$shortNames = [];
foreach( range( 1, 12 ) as $number ) {
	$shortNames['assets/a'. $number. '.css'] = '.a{}';
	mkdir( $sandbox. '/private/assets/a'. $number. '.css', 0755, true );
	file_put_contents( $sandbox. '/private/assets/a'. $number. '.css/in.txt', 'x' );
}
$ownArchive( '2005-01-01', $shortNames );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = ninoCall( $appData, $restore, [ 'date' => '2005-01-01' ] );
$logged = $logLines( 80 );
$names = preg_match( '/Restore Backup 2005-01-01 failed \(500\) in part, .*?the copy of (.+?) was not whole/', $logged, $match ) === 1 ? explode( ', ', $match[1] ) : [];
check( 'the log line of a restore that lost twelve files with short names has every name the restore cut it to - the entry and ten files, the last of them too - and not the key that carries the true total', count( $names ) === 11 && $names[0] === 'assets'
	&& count( array_unique( $names ) ) === 11 && array_filter( array_slice( $names, 1 ), static fn( string $name ): bool => preg_match( '/^assets\/a\d+\.css$/', $name ) !== 1 ) === [] && str_contains( $logged, 'cutTotal' ) === false );
check( '...and the answer carries the true total beside its ten names, and not the key it is made from', $status === 500 && count( $body['cut'] ?? [] ) === 10 && ( $body['totals'] ?? null ) === [ 'cut' => 13 ] && array_key_exists( 'cutTotal', $body ) === false );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

// The true total travels in the result of the restore itself: a restore that nobody answers for leaves nothing behind that another answer could read
$direct = \Nino\Modules\Backups\Admin::restore( $appData, '2005-01-01' );
check( 'a restore called directly has the number in a key of its own beside the fields, and the field is cut as it always was', is_array( $direct ) === true && ( $direct[2] ?? '' ) === 'backups_restore_partial' && ( $direct[4]['cutTotal'] ?? 0 ) === 13 && count( $direct[4]['cut'] ?? [] ) === 11 );
$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Backups\Admin::fail( $request, [ 500, 'x', 'backups_restore_partial', [ 'pre-restore-2005-01-01-000000' ], [ 'cut' => [ 'text' ] ] ] );
check( '...and an answer of another result that follows it counts its own names', ( $request['/nino/http/response']['body']['totals'] ?? null ) === [ 'cut' => 1 ] );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );
// ...a second one that nobody answers for, then the restore of an upload
\Nino\Modules\Backups\Admin::restore( $appData, '2005-01-01' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );
foreach( range( 1, 12 ) as $number ) {
	unlink( $sandbox. '/private/assets/a'. $number. '.css/in.txt' );
	rmdir( $sandbox. '/private/assets/a'. $number. '.css' );
}
mkdir( $sandbox. '/private/assets/b1.css', 0755, true );
file_put_contents( $sandbox. '/private/assets/b1.css/in.txt', 'x' );
$upload = $sandbox. '/upload-one.bin';
file_put_contents( $upload, ninoSealed( (string) gzencode( $tarOf( [ 'assets/b1.css' => '.a{}' ] ) ), $rawKey ) );
$file = \Nino\Modules\Backups\Admin::restoreFile( $appData, $upload, $rawKey );
$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Backups\Admin::fail( $request, is_array( $file ) === true ? $file : [ 200, '' ] );
check( 'the restore of an uploaded archive that lost one file says one, whatever restore went before it in the process', is_array( $file ) === true && ( $file[4]['cut'] ?? [] ) === [ 'assets/b1.css' ] && array_key_exists( 'cutTotal', $file[4] ) === false && ( $request['/nino/http/response']['body']['totals'] ?? null ) === [ 'cut' => 1 ] );
unlink( $sandbox. '/private/assets/b1.css/in.txt' );
rmdir( $sandbox. '/private/assets/b1.css' );
unlink( $upload );
unlink( $dir. '/2005-01-01.php' );
foreach( glob( $dir. '/pre-restore-*.php' ) ?: [] as $snapshot )
	unlink( $snapshot );

// Every field of the answer is cleaned and cut by the same rule: the names of the six fields a restore names
$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
foreach( [ 'features', 'files', 'taken', 'written', 'cut', 'waiting' ] as $field ) {

	$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
	$long		 = 'data/'. str_repeat( 'n', 120 ). '.sqlite';
	\Nino\Modules\Backups\Admin::fail( $request, [ 500, 'the restore is done in part', 'backups_restore_partial', [ 'pre-restore-2003-01-02-030405' ], [ $field => array_merge( array_map( static fn( int $number ): string => $field. $number. "<b>\"%s[[x]]\x01\xc3\xa9", range( 1, 11 ) ), [ $long ] ) ] ] );
	$answer	 = $request['/nino/http/response']['body'];

	check( 'the field "'. $field. '" of the answer holds ten names, each cleaned and cut at 80 characters, and its total of twelve beside it',
		$request['/nino/http/response']['statusCode'] === 500 && count( $answer[$field] ?? [] ) === 10
		&& $answer[$field] === array_map( static fn( int $number ): string => $field. $number. '<b>"%s[[x]]???', range( 1, 10 ) )
		&& ( $answer['totals'] ?? null ) === [ $field => 12 ] && $answer['params'] === [ 'pre-restore-2003-01-02-030405' ] && $answer['code'] === 'backups_restore_partial' );
}

$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Backups\Admin::fail( $request, [ 500, 'x', 'backups_restore_inuse', [ 1, 'pre-restore-2003-01-02-030405' ], [ 'files' => [ 'data/a.sqlite', 'data/'. str_repeat( 'n', 120 ). '.sqlite' ] ] ] );
check( '...a name is cut at 80 characters, and a field with no more than ten says the number it has', $request['/nino/http/response']['body']['files'] === [ 'data/a.sqlite', 'data/'. str_repeat( 'n', 72 ). '...' ] && $request['/nino/http/response']['body']['totals'] === [ 'files' => 2 ] );
$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
\Nino\Modules\Backups\Admin::fail( $request, [ 404, 'unknown backup date', 'backups_gone' ] );
check( '...an answer that names nothing has no fields and no totals', $request['/nino/http/response']['body'] === [ 'error' => 'unknown backup date', 'code' => 'backups_gone' ] );

ninoDone( $appData );
