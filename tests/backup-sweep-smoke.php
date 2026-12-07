<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-sweep-smoke.php	Dependency-free smoke test for what a restore does with the files that were made after the archive: in the trees the archive
 *											holds whole (the texts, the elements, the templates, the assets, the pictures, the blocks, the fonts, and the folders a
 *											feature names below data/) they are removed, each tree and each folder being a case of its own; in no other place
 *											(a file no backup carries, the folder of a feature that hands its data over or puts it back itself, a file below data/
 *											that a feature names itself, an archive without the note, an archive of another project). What is removed is in the safety
 *											snapshot, and a restore of the snapshot brings it back; a restore that stops halfway or that finds a file changed
 *											meanwhile removes nothing of it, and one whose callback fails removes only below the folders of the features that have none; a link is no file to remove and what it points to is not touched; a name with a
 *											line break or a mark of direction is told as printable text; a folder that nobody may write to leaves the file where it is and
 *											says so; and under open_basedir the request is not ended by a warning. Runs against isolated sandbox directories, never
 *											touches the real project data.
 *
 *	Usage: php tests/backup-sweep-smoke.php
 */

// Before the kernel loads: the autoloader and Features::dir() read the same constant
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/backup-sweep' );

require __DIR__. '/harness.php';
require_once __DIR__. '/fixtures/faultfs.php';

// The files a test makes a moment before it restores are older than the list the restore makes: the second of the list is one that no file has reached. The pin of a file that is
// written in the second of the list sets the clock's own
\Nino\Backup::$second = PHP_INT_MAX;

register_shutdown_function( static function(): void {
	foreach( (array) ( $GLOBALS['sweepSandboxes'] ?? [] ) as $folder )
		\Nino\Filesystem::removeDir( (string) $folder );
} );

/** The files a project has when its archive is made: name below the project => bytes */
const SWEEP_OLD = [
	'private/templates/page-home.tpl'		=> 'home, as archived',
	'private/templates/crm/a.tpl'				=> 'crm a, as archived',
	'private/text/de_DE.php'						=> "<?php return [ '[[/x]]' => 'archived' ];",
	'private/elements/x.php'						=> '<?php return [];',
	'private/assets/a.css'							=> '.a { color: #111111; }',
	'private/assets/nested/n.css'				=> '.n { color: #222222; }',
	'public/images/a.png'								=> 'png, as archived',
	'private/blocks/hero/block.json'		=> '{ "hero": 1 }',
	'public/fonts/inter/font.json'			=> '{ "family": "Inter" }',
	'private/data/sweep/old.txt'				=> 'sweep, as archived',
	'private/data/hooked/old.txt'				=> 'hooked, as archived',
	'private/data/called/old.txt'				=> 'called, as archived',
];

/** The files that are made after the archive and that a restore removes: one at least for every tree and for the folder of a feature that owns its files */
const SWEEP_GONE = [
	'private/templates/page-later.tpl'			=> 'later',
	'private/templates/crm/later.tpl'				=> 'later, in a folder the archive has',
	'private/templates/gone/deep.tpl'				=> 'later, in a folder the archive has not',
	"private/templates/rtl\u{202e}.tpl"				=> 'a mark of direction in the name of a template',
	"private/assets/evil\u{202e}fdp.css"		=> 'a mark of direction in the name of an asset',
	'private/text/fr_FR.php'								=> '<?php return [];',
	'private/elements/later.php'						=> '<?php return [];',
	'private/assets/later.css'							=> 'later',
	'private/assets/nested/later.css'				=> 'later, in a folder the archive has',
	'private/assets/sub/deeper/later.css'		=> 'later, two folders down that the archive has not',
	'public/images/later.png'								=> 'png, later',
	'private/blocks/later/block.json'				=> '{ "later": 1 }',
	'public/fonts/later/font.json'					=> '{ "family": "Later" }',
	'private/data/sweep/later.txt'					=> 'later, of a feature without a callback',
	'private/data/sweep/sub/deep.txt'				=> 'later, below a folder the archive has not',
];

/** The files that are made after the archive and that a restore leaves, with why */
const SWEEP_STAY = [
	'private/templates/notes.txt'				=> 'no template: no archive carries it',
	'private/text/readme.txt'						=> 'no text file: no archive carries it',
	'private/data/hooked/later.txt'			=> 'a feature that hands its data over for a backup owns it',
	'private/data/called/later.txt'			=> 'a feature that puts its data back itself owns it',
	'private/data/sweep-one.php'				=> 'a file that a feature names, not a folder',
	'private/data/other.bin'						=> 'a file of data/ that no feature names',
	'private/data/sweep/later.db-wal'		=> 'a file beside a database, which an archive leaves out by design',
	'private/assets/x.css.0123456789ab.tmp'	=> 'the copy a writer is making',
	'private/assets/.htaccess'					=> 'a hidden file is nobody\'s content',
	'private/assets/.git/config'				=> 'a hidden folder is none either',
	'public/images/.DS_Store'						=> 'a hidden file of a tree of pictures',
];

/** A class that is no feature's and has the key of one: its callback of the restore fails */
class sweep {

	public static function callbackRestore( array &$appData, array &$args ): void {
		throw new \RuntimeException( 'a class that is named like a feature fails' );
	}
}

/** A callback of the restore that is a plain function and fails */
function sweepFailingRestore( array &$appData, array &$args ): void {
	throw new \RuntimeException( 'a function fails' );
}

/** A project with the features of the fixture folder, the files of SWEEP_OLD, and an account that is signed in */
function sweepProject( string $name ): array {

	$appData = ninoSandbox( $name );
	$sandbox = ninoSandboxDir( $appData );

	$GLOBALS['sweepSandboxes'][] = $sandbox;

	mkdir( $sandbox. '/private', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep', '\\Nino\\Modules\\Hooked', '\\Nino\\Modules\\Called' ];

	ninoUser( $appData, 'dev@example.com' );
	\Nino\Modules::callModules( $appData, 'init' );

	foreach( SWEEP_OLD as $file => $bytes )
		sweepPut( $sandbox. '/'. $file, $bytes );

	return $appData;
}

/** The modules the project lists, in the app data and in its config.php; with $only, the features the request knows are those keys and no others (the features of the fixture folder that a case leaves out claim nothing) */
function sweepModules( array &$appData, array $classes, ?array $only = null ): void {

	$appData['/nino/modules'] = $classes;

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
		'/nino/modules'						=> $classes,
	] + ( isset( $appData['/nino/backup/key'] ) === true ? [ '/nino/backup/key' => $appData['/nino/backup/key'] ] : [] ) );

	unset( $appData['./nino/features/all'] );

	if( $only !== null )
		$appData['./nino/features/all'] = array_intersect_key( \Nino\Features::all( $appData ), array_flip( $only ) );
}

/** The classes of the project of sweepProject() and the features of the fixture folder named by their directories */
function sweepClasses( string ...$names ): array {
	return array_map( static fn( string $name ): string => '\\Nino\\Modules\\'. $name, [ 'Sweep', 'Hooked', 'Called', ...$names ] );
}

/** A file, with the folders it needs */
function sweepPut( string $path, string $bytes ): void {

	if( is_dir( dirname( $path ) ) === false )
		mkdir( dirname( $path ), 0755, true );

	file_put_contents( $path, $bytes );
}

/** The archive of the project's state: the id */
function sweepArchive( array &$appData ): string {

	$id = \Nino\Modules\Backups::now( $appData );

	return is_string( $id ) === true ? $id : '';
}

/** The files made after the archive, which the list names: all of them written */
function sweepLater( array &$appData, array $files ): void {

	$sandbox = ninoSandboxDir( $appData );

	foreach( $files as $file => $bytes )
		sweepPut( $sandbox. '/'. $file, $bytes );
}


/** Which of the files exist: name => bool */
function sweepThere( array &$appData, array $files ): array {

	$sandbox	= ninoSandboxDir( $appData );
	$there		= [];

	clearstatcache();

	foreach( array_keys( $files ) as $file )
		$there[$file] = is_file( $sandbox. '/'. $file );

	return $there;
}

/** What an archive of the list holds: name => bytes */
function sweepRead( array &$appData, string $id ): array {

	static $count = 0;

	$sandbox = ninoSandboxDir( $appData );
	$plain 	 = ninoUnsealed( (string) file_get_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) );
	$into 	 = $sandbox. '/read-'. ++$count;

	mkdir( $into, 0755, true );
	file_put_contents( $into. '.tar.gz', (string) $plain );

	if( $plain === false || \Nino\Backup::unpack( $into. '.tar.gz', $into ) !== null )
		return [];

	$files = [];

	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $into, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file )
		$files[str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $into ) + 1 ) )] = (string) file_get_contents( $file->getPathname() );

	ksort( $files );

	return $files;
}

/** The stamp of an archive, as the array it is */
function sweepStamp( array $files ): array {

	static $count = 0;

	$file = sys_get_temp_dir(). '/ninotest-sweep-stamp-'. getmypid(). '-'. ++$count. '.php';
	file_put_contents( $file, (string) ( $files['nino.php'] ?? '<?php return [];' ) );

	$stamp = (array) include $file;
	unlink( $file );

	return $stamp;
}

/** The snapshots of restores are named by the second: the ones there are, are taken away, so that the next one is made at once */
function sweepSnapshotsGone( array &$appData ): void {
	foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $file )
		unlink( $file );
}

/** The newest snapshot of a restore: the id */
function sweepSnapshot( array &$appData ): string {

	$snapshots = glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [];
	sort( $snapshots );

	return $snapshots === [] ? '' : basename( (string) end( $snapshots ), '.php' );
}

/** The activity log's lines that hold every piece */
function sweepLog( array &$appData, string ...$pieces ): array {

	return array_values( array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 200 ), static function( string $line ) use ( $pieces ): bool {

		foreach( $pieces as $piece )
			if( str_contains( $line, $piece ) === false )
				return false;

		return true;
	} ) );
}

// --- The process that rewrites a file in place is made ready first: the file is a second old when its restore comes ------------------------------------------

$inplace	= sweepProject( 'backup-sweep-inplace' );
$sandbox	= ninoSandboxDir( $inplace );
$inplaceId = sweepArchive( $inplace );

sweepLater( $inplace, SWEEP_GONE );

$inplaceMade = time();
$target		= $sandbox. '/private/templates/page-later.tpl';
$mtime		= (int) filemtime( $target );
$go				= $sandbox. '/go.signal';
$done			= $sandbox. '/done.signal';
$writer		= $sandbox. '/writer.php';

// The process writes the same number of bytes into the same file and puts the time of change back: size, mtime and inode are what they were, the ctime is the one thing it cannot set
file_put_contents( $writer, '<?php [ , $file, $go, $done, $time ] = $argv; $until = microtime( true ) + 120; while( is_file( $go ) === false && microtime( true ) < $until ) usleep( 5000 ); $handle = fopen( $file, "r+b" ); fwrite( $handle, "LATER" ); fclose( $handle ); touch( $file, (int) $time ); file_put_contents( $done, "1" );' );
$process	= proc_open( [ PHP_BINARY, $writer, $target, $go, $done, (string) $mtime ], [ 1 => [ 'file', '/dev/null', 'w' ] ], $pipes );


// --- A restore removes what was made after the archive, tree by tree ---------------------------------------------------------------------------

echo "A restore removes what was made after the archive, in every tree the archive holds whole\n";

$appData	= sweepProject( 'backup-sweep' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$archive	= sweepRead( $appData, $id );
$stamp		= sweepStamp( $archive );

check( 'the archive holds the files of the project, and its stamp names the trees and the folders of the features that it holds whole', $id !== '' && ( $archive['templates/page-home.tpl'] ?? null ) === 'home, as archived'
	&& ( $archive['data/sweep/old.txt'] ?? null ) === 'sweep, as archived' && array_values( array_intersect( [ 'text', 'elements', 'templates', 'assets', 'images', 'blocks', 'fonts' ], (array) ( $stamp['whole'] ?? [] ) ) ) === [ 'text', 'elements', 'templates', 'assets', 'images', 'blocks', 'fonts' ]
	&& in_array( 'data/sweep', (array) $stamp['whole'], true ) === true && in_array( 'data/hooked', (array) $stamp['whole'], true ) === true && in_array( 'data', (array) $stamp['whole'], true ) === false );

sweepLater( $appData, SWEEP_GONE + SWEEP_STAY );
$laterTime	= filemtime( $sandbox. '/private/templates/page-later.tpl' );
$before			= sweepThere( $appData, SWEEP_GONE + SWEEP_STAY );

check( 'before the restore every file that was made after the archive is there', array_filter( $before ) === $before );

$actor = \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';
sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
$warnings	= ninoWarnings();
$there		= sweepThere( $appData, SWEEP_GONE + SWEEP_STAY );
$snapshot	= sweepSnapshot( $appData );

check( 'the restore is done, and its notice says how many files were removed, with the archive that holds them', $status === 200 && ( $body['ok'] ?? false ) === true
	&& ( $body['notice'] ?? null ) === [ 'code' => 'backups_restore_removed', 'params' => [ (string) count( SWEEP_GONE ), $snapshot ], 'removed' => count( SWEEP_GONE ), 'snapshot' => $snapshot ] && $warnings === [] );

foreach( [ 'the templates' => 'private/templates/', 'the texts' => 'private/text/', 'the elements' => 'private/elements/', 'the assets' => 'private/assets/', 'the pictures' => 'public/images/', 'the blocks' => 'private/blocks/', 'the fonts' => 'public/fonts/', 'the folder of a feature without a callback' => 'private/data/sweep/' ] as $tree => $prefix )
	check( '...the files made after the archive are gone from '. $tree, array_filter( array_intersect_key( $there, array_filter( SWEEP_GONE, static fn( string $bytes, string $file ): bool => str_starts_with( $file, $prefix ), ARRAY_FILTER_USE_BOTH ) ) ) === [] );

check( '...a name with a mark of direction as well', $there["private/templates/rtl\u{202e}.tpl"] === false && $there["private/assets/evil\u{202e}fdp.css"] === false );

foreach( SWEEP_STAY as $file => $why )
	check( '...and '. preg_replace( '#^(?:private|public)/#', '', $file ). ' stays: '. $why, $there[$file] === true && file_get_contents( $sandbox. '/'. $file ) === SWEEP_STAY[$file] );

check( '...the archive\'s own files are as it holds them', ( function() use ( $sandbox ): bool {
	foreach( SWEEP_OLD as $file => $bytes )
		if( file_get_contents( $sandbox. '/'. $file ) !== $bytes )
			return false;
	return true;
} )() === true );
check( '...a folder that the file left empty and the archive has not is gone, up to the tree; one the archive has, or one that holds something, stays',
	is_dir( $sandbox. '/private/templates/gone' ) === false && is_dir( $sandbox. '/private/assets/sub' ) === false && is_dir( $sandbox. '/private/data/sweep/sub' ) === false
	&& is_dir( $sandbox. '/private/templates/crm' ) === true && is_dir( $sandbox. '/private/assets/nested' ) === true && is_dir( $sandbox. '/private/templates' ) === true && is_dir( $sandbox. '/private/data/sweep' ) === true );
check( '...and the line of the activity log names the number, as the one of the restore itself does', count( sweepLog( $appData, $actor, 'Restore Backup '. $id. ' removed '. count( SWEEP_GONE ). ' files that were made after the archive' ) ) === 1
	&& count( sweepLog( $appData, $actor, 'Restore Backup '. $id ) ) === 2 );

$held = sweepRead( $appData, $snapshot );
$all	= true;

foreach( SWEEP_GONE + SWEEP_STAY as $file => $bytes )
	$all = $all && ( $held[substr( $file, str_starts_with( $file, 'public/' ) === true ? 7 : 8 )] ?? null ) === $bytes;

// The names in the archive: templates/..., text/..., images/... - the project's own folder names, not the folders they are in
$names	= [ 'private/templates/' => 'templates/', 'private/text/' => 'text/', 'private/elements/' => 'elements/', 'private/assets/' => 'assets/', 'public/images/' => 'images/', 'private/blocks/' => 'blocks/', 'public/fonts/' => 'fonts/', 'private/data/' => 'data/' ];
$inSnap	= true;

foreach( SWEEP_GONE as $file => $bytes ) {

	foreach( $names as $from => $to )
		if( str_starts_with( $file, $from ) === true )
			$inSnap = $inSnap && ( $held[$to. substr( $file, strlen( $from ) )] ?? null ) === $bytes;
}

check( 'the safety snapshot holds every file the restore removed, byte for byte', $inSnap === true && $held !== [] );

// The way back: a restore of the snapshot brings the files back. It removes nothing, since the snapshot has them all
$notice	= null;
$back		= \Nino\Modules\Backups\Admin::restore( $appData, $snapshot, $notice );
$there	= sweepThere( $appData, SWEEP_GONE + SWEEP_STAY );

check( 'a restore of that snapshot brings every file back, with its bytes, and removes nothing', $back === true && array_filter( $there ) === $there && $notice === null
	&& ( function() use ( $sandbox ): bool {
		foreach( SWEEP_GONE + SWEEP_STAY as $file => $bytes )
			if( file_get_contents( $sandbox. '/'. $file ) !== $bytes )
				return false;
		return true;
	} )() === true );
echo '  info - the time of change of a file that comes back: '. ( filemtime( $sandbox. '/private/templates/page-later.tpl' ) === $laterTime ? 'the archived one' : 'the time of the restore, as for every file a restore puts back' ). "\n";


// --- Nothing is removed where the archive does not say that it holds the tree -------------------------------------------------------------------

echo "\nNothing is removed where the archive does not say that it holds the tree whole\n";

/** An archive of the list written from entries: the id is the one given, the key the project's */
function sweepWrite( array &$appData, string $id, array $entries ): void {

	$base	= sys_get_temp_dir(). '/ninotest-sweep-pack-'. bin2hex( random_bytes( 6 ) );
	$tar	= new PharData( $base. '.tar' );

	foreach( $entries as $name => $bytes )
		if( str_ends_with( (string) $name, '/' ) === true )
			$tar->addEmptyDir( rtrim( (string) $name, '/' ) );
		else
			$tar->addFromString( $name, $bytes );

	$tar->compress( Phar::GZ );
	unset( $tar );

	file_put_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php', ninoSealed( (string) file_get_contents( $base. '.tar.gz' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) );
	unlink( $base. '.tar' );
	unlink( $base. '.tar.gz' );
}

/** The stamp of an archive as the php that is written to its entry */
function sweepStampOf( array $stamp ): string {
	return '<?php return '. var_export( $stamp, true ). ';';
}

$appData	= sweepProject( 'backup-sweep-notes' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$archive	= sweepRead( $appData, $id );
$stamp		= sweepStamp( $archive );
$today		= date( 'Y-m-d' );

sweepLater( $appData, SWEEP_GONE + SWEEP_STAY );

// The archive of a version that made no note of the trees: it says nothing about what the project may lose
$noNote		= $today. '-000001';
sweepWrite( $appData, $noNote, array_merge( $archive, [ 'nino.php' => sweepStampOf( array_diff_key( $stamp, [ 'whole' => true ] ) ) ] ) );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $noNote, $notice );

check( 'an archive whose stamp has no note of the trees is restored, and nothing that was made after it is removed', $result === true && $notice === null
	&& array_filter( sweepThere( $appData, SWEEP_GONE + SWEEP_STAY ) ) === sweepThere( $appData, SWEEP_GONE + SWEEP_STAY ) );

// The archive of the project that says it left a name out: the file of that name is not removed
$leftOut	= $today. '-000002';
sweepWrite( $appData, $leftOut, array_merge( $archive, [ 'nino.php' => sweepStampOf( $stamp + [ 'left' => [ 'assets/later.css' ], 'held' => [ 'templates/page-later.tpl' ] ] ) ] ) );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $leftOut, $notice );
$there		= sweepThere( $appData, SWEEP_GONE );

check( 'a file that the stamp says the archive left out, as gone or as held by a request, is not removed; the others are', $result === true && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) - 2
	&& $there['private/assets/later.css'] === true && $there['private/templates/page-later.tpl'] === true && count( array_filter( $there ) ) === 2 );

// A folder that the archive has, and that is empty in it, stays where the files made after the archive are removed from it
$withDir	= $today. '-000003';
sweepWrite( $appData, $withDir, array_merge( $archive, [ 'assets/emptydir/' => '' ] ) );
mkdir( $sandbox. '/private/assets/emptydir', 0755 );
file_put_contents( $sandbox. '/private/assets/emptydir/later.css', 'later, in a folder that the archive has, empty' );
mkdir( $sandbox. '/private/assets/otherdir', 0755 );
file_put_contents( $sandbox. '/private/assets/otherdir/later.css', 'later, in a folder that the archive has not' );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $withDir, $notice );

check( 'a folder that the archive has stays where the files made after the archive are removed from it, and one that it has not does not', $result === true && is_file( $sandbox. '/private/assets/emptydir/later.css' ) === false
	&& is_dir( $sandbox. '/private/assets/emptydir' ) === true && is_dir( $sandbox. '/private/assets/otherdir' ) === false );
sweepLater( $appData, SWEEP_GONE );

// The archive that is opened with a key somebody typed is of another project as far as the restore knows: nothing of this project is removed for it
sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice, (string) base64_decode( (string) $appData['/nino/backup/key'], true ) );

check( 'an archive that was opened with a typed key removes nothing, whatever its stamp says', $result === true && ( $notice['removed'] ?? 0 ) === 0 && array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) );

// The names that two spellings of a case share are one file for the file systems that take them for it
\Nino\Modules\Backups\Admin::restore( $appData, $id );
$stale = \Nino\Backup::stale( $appData, [ 'templates' ], [ 'templates/Page-Home.tpl' => [ '/x', 1, 1, 1 ], 'templates/other.tpl' => [ '/y', 1, 1, 1 ] ], [ 'templates/page-home.tpl' => true ], [] );

check( 'a name that is the archive\'s own in another case is no file to remove', array_keys( $stale ) === [ 'templates/other.tpl' ] );

// A file of a feature that is switched on and not installed has no manifest to name it, so no archive holds it and no restore removes it
mkdir( $sandbox. '/private/data/ghost', 0755, true );
file_put_contents( $sandbox. '/private/data/ghost/later.txt', 'a feature without a folder' );
sweepSnapshotsGone( $appData );
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id );

check( 'a file below data/ that no manifest names - a feature that has no folder below features/ has none - is not removed', $result === true && is_file( $sandbox. '/private/data/ghost/later.txt' ) === true );

// --- A restore that stops halfway removes nothing, and the next one that goes through does ----------------------------------------------------

echo "\nA restore that stops halfway removes nothing\n";

$appData	= sweepProject( 'backup-sweep-halfway' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$cutAt		= $sandbox. '/private/assets/a.css.';

sweepLater( $appData, SWEEP_GONE );
file_put_contents( $sandbox. '/private/assets/a.css', 'changed after the archive' );
$appData['./called/mode']		= 'faults';
$appData['./called/faults']	= [ 'cut' => static fn( string $path ): bool => str_starts_with( $path, $cutAt ) ];
sweepSnapshotsGone( $appData );
ninoWarnings();

try {
	$notice		= null;
	$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
}
finally {
	FaultFs::off();
}

unset( $appData['./called/mode'], $appData['./called/faults'] );
ninoWarnings();

check( 'a restore whose copy of a file is cut short is done in part, and nothing that was made after the archive is removed', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_partial'
	&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) && ( $notice['removed'] ?? 0 ) === 0 );

sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( '...and the restore that is done over it removes them, and puts the file back', $result === true && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) && array_filter( sweepThere( $appData, SWEEP_GONE ) ) === []
	&& file_get_contents( $sandbox. '/private/assets/a.css' ) === SWEEP_OLD['private/assets/a.css'] );

// A feature whose callback of the restore fails: the restore is done in part and answers its failure, and what was made after the archive in the folders below data/ of the
// features without a callback goes all the same (the theme has no callback and relies on it) - the folder of the feature that failed and the trees are what it does not sweep:
// a feature with a callback may keep files in a tree (the banner of an event that the database it kept names). Measured with the catalogue features, the CRM failing on a
// database that another process holds: the answer is a 500 'backups_restore_callback' that carries the number of the files removed, and the pictures of the workshops stayed
$thrownGone	= [ 'private/data/sweep/later.txt', 'private/data/sweep/sub/deep.txt' ];
$thrownLeft	= array_diff_key( SWEEP_GONE, array_flip( $thrownGone ) ) + [ 'public/images/called/banner.jpg' => 'a picture of the feature that failed, in a tree' ];

sweepLater( $appData, SWEEP_GONE + SWEEP_STAY + $thrownLeft );
$appData['./called/mode'] = 'throw';
sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
ninoWarnings();
unset( $appData['./called/mode'] );

check( 'a restore whose callback fails is done in part, names the feature, and removes what was made after the archive in the folders of the features without a callback', $status === 500
	&& ( $body['code'] ?? '' ) === 'backups_restore_callback' && ( $body['notice']['removed'] ?? 0 ) === count( $thrownGone ) && ( $body['features'] ?? null ) === [ 'called' ]
	&& array_filter( sweepThere( $appData, array_flip( $thrownGone ) ) ) === [] );
check( '...no file of a tree is removed, the picture of the feature that failed in the tree of the pictures with them', array_filter( sweepThere( $appData, $thrownLeft ) ) === sweepThere( $appData, $thrownLeft ) );
check( '...what was made after the archive in a place that is nobody\'s to remove stays, as does the folder of the feature that failed', array_filter( sweepThere( $appData, SWEEP_STAY ) ) === sweepThere( $appData, SWEEP_STAY ) );

// Repeated: the same restore a third time finds nothing more to remove
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
sweepSnapshotsGone( $appData );
$notice		= null;
$third		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a restore after the one that removed them removes nothing and has no notice', $result === true && $third === true && $notice === null );

// --- A file that is not the one the snapshot holds ----------------------------------------------------------------------------------------

echo "\nA file that is not the one the safety snapshot holds is left\n";

$appData	= sweepProject( 'backup-sweep-changed' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
mkdir( $sandbox. '/outside/folder/deeper', 0755, true );

// What another request does while the restore goes on, after the snapshot was made: it writes a file the snapshot holds, makes a file of its own, and puts a link
// in the place of a folder that holds a file of the snapshot - a link to a folder that holds the same file (a second name of its inode) at the same place
$appData['./called/mode'] = 'run';
$appData['./called/run']	= static function() use ( $sandbox ): void {

	file_put_contents( $sandbox. '/private/templates/page-later.tpl', 'written while the restore went on, which is longer than the file that the snapshot holds' );
	file_put_contents( $sandbox. '/private/assets/made-meanwhile.css', 'made after the snapshot' );

	rename( $sandbox. '/private/assets/sub', $sandbox. '/private/assets/sub-moved' );
	link( $sandbox. '/private/assets/sub-moved/deeper/later.css', $sandbox. '/outside/folder/deeper/later.css' );
	symlink( $sandbox. '/outside/folder', $sandbox. '/private/assets/sub' );
};

sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
$warned		= ninoWarnings();
unset( $appData['./called/mode'], $appData['./called/run'] );
$snapshot	= sweepSnapshot( $appData );
$there		= sweepThere( $appData, SWEEP_GONE + [ 'private/assets/made-meanwhile.css' => 0 ] );

check( 'a file that was written after the snapshot is left with what it holds, a file that was made after it is left, and the notice names what was left', $status === 200
	&& file_get_contents( $sandbox. '/private/templates/page-later.tpl' ) === 'written while the restore went on, which is longer than the file that the snapshot holds' && $there['private/assets/made-meanwhile.css'] === true
	&& ( $body['notice']['code'] ?? '' ) === 'backups_restore_stale' && ( $body['notice']['removed'] ?? 0 ) === count( SWEEP_GONE ) - 2
	&& str_contains( (string) ( $body['notice']['params'][0] ?? '' ), 'templates/page-later.tpl' ) === true && ( $body['notice']['params'][1] ?? '' ) === $snapshot );
check( '...a folder that was made a link after the snapshot is not followed: the file behind it is where it was', file_get_contents( $sandbox. '/outside/folder/deeper/later.css' ) === 'later, two folders down that the archive has not'
	&& is_link( $sandbox. '/private/assets/sub' ) === true && is_file( $sandbox. '/private/assets/sub-moved/deeper/later.css' ) === true );
check( '...and the log says it: a line for each file that was left, and the line of the activity log with the numbers', count( array_filter( $warned, static fn( string $warning ): bool => str_contains( $warning, 'was made after the archive and was not removed' ) === true ) ) === 2
	&& count( sweepLog( $appData, 'Restore Backup '. $id. ' removed '. ( count( SWEEP_GONE ) - 2 ). ' files that were made after the archive' ) ) === 1 && count( sweepLog( $appData, 'Files made after the archive were not removed: ' ) ) === 1 );

// --- A file whose writers' lock another request holds -------------------------------------------------------------------------------------------

echo "\nA file whose lock another request holds is left\n";

$appData	= sweepProject( 'backup-sweep-locked' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );

$holder		= $appData;
$holder['./nino/filesystem/locks'] = [];
$waited		= \Nino\Backup::$lockWait;
check( 'the lock of a template can be held by another request', \Nino\Filesystem::lockFile( $holder, '/templates/page-later.tpl' ) === true );

\Nino\Backup::$lockWait	= 0.2;
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
\Nino\Backup::$lockWait	= $waited;
$there		= sweepThere( $appData, SWEEP_GONE );

check( 'a file that another request is writing is not removed, whatever it holds: the restore says so and removes the others', $result === true && $there['private/templates/page-later.tpl'] === true && count( array_filter( $there ) ) === 1
	&& ( $notice['code'] ?? '' ) === 'backups_restore_stale' && str_contains( (string) ( $notice['params'][0] ?? '' ), 'templates/page-later.tpl' ) === true && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) - 1 );

\Nino\Filesystem::unlockFile( $holder, '/templates/page-later.tpl' );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( '...and the restore that follows, when the lock is let go, removes it', $result === true && array_filter( sweepThere( $appData, SWEEP_GONE ) ) === [] && ( $notice['removed'] ?? 0 ) === 1 );

// A project whose blocks folder was missing when the archive was made: the archive holds the blocks, none, whole, so a block made since is removed
$appData	= sweepProject( 'backup-sweep-blocks' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/private/blocks' );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'private/blocks/later/block.json' => '{ "later": 1 }', 'private/assets/later.css' => 'later' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a tree whose folder was missing when the archive was made is named whole, and a file made in it since is removed with the others', $result === true && in_array( 'blocks', (array) $stamp['whole'], true ) === true
	&& in_array( 'assets', (array) $stamp['whole'], true ) === true && is_file( $sandbox. '/private/blocks/later/block.json' ) === false && is_file( $sandbox. '/private/assets/later.css' ) === false && ( $notice['removed'] ?? 0 ) === 2 );

// A blocks folder that was there and empty: the blocks made since go - under the lock of the features, which the restore takes for itself here and lets go of
\Nino\Filesystem::removeDir( $sandbox. '/private/blocks' );
mkdir( $sandbox. '/private/blocks', 0755 );

$id				= sweepArchive( $appData );
$holder		= $appData;
$holder['./nino/filesystem/locks'] = [];

sweepLater( $appData, [ 'private/blocks/later/block.json' => '{ "later": 1 }', 'private/blocks/later/block.tpl' => 'later' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$freed		= \Nino\Filesystem::lockFile( $holder, \Nino\Features::LOCK_PATH, false );

check( 'the blocks that were made after an archive that had an empty blocks folder are removed, with the folder, and the lock of the features that the restore took for them is let go', $result === true && ( $notice['removed'] ?? 0 ) === 2
	&& is_dir( $sandbox. '/private/blocks/later' ) === false && $freed === true );

// --- A tree or a folder that the archive did not find ---------------------------------------------------------------------------------------------

echo "\nA tree or a folder that the archive did not find\n";

// The assets are not there when the archive is made; a file made in them after it is a file the archive never had, and the safety snapshot holds it
$appData	= sweepProject( 'backup-sweep-notree' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/private/assets' );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'private/assets/brand.css' => 'made after the archive', 'private/templates/page-later.tpl' => 'later' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$snapshot	= sweepRead( $appData, sweepSnapshot( $appData ) );

check( 'a tree that was not there when the archive was made is in the note, and a restore removes the file made in it since, which the safety snapshot holds', $result === true && in_array( 'assets', (array) $stamp['whole'], true ) === true
	&& is_file( $sandbox. '/private/assets/brand.css' ) === false && is_file( $sandbox. '/private/templates/page-later.tpl' ) === false && ( $notice['removed'] ?? 0 ) === 2
	&& ( $snapshot['assets/brand.css'] ?? null ) === 'made after the archive' );
check( '...and the tree it leaves is an empty folder', is_dir( $sandbox. '/private/assets' ) === true && ( scandir( $sandbox. '/private/assets' ) ?: [] ) === [ '.', '..' ] );

// The same archive restored a second time, with a file made after the first restore: the tree is still the archive's, and the file goes
sweepLater( $appData, [ 'private/assets/second.css' => 'made after the restore' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( '...and a second restore of it does the same', $result === true && is_file( $sandbox. '/private/assets/second.css' ) === false && ( $notice['removed'] ?? 0 ) === 1 );

// A folder below data/ that a feature names and that is not there: the feature has no callback, so what is made in it since goes; of a feature that owns its files, nothing does
$appData	= sweepProject( 'backup-sweep-nofolder' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/private/data/sweep' );
\Nino\Filesystem::removeDir( $sandbox. '/private/data/hooked' );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'private/data/sweep/later.txt' => 'later, in a folder that was not there', 'private/data/hooked/later.txt' => 'later, of a feature that hands its data over' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a folder of a feature below data/ that was not there when the archive was made is in the note: the file made in it since is removed, and the folder of a feature that hands its data over is left as it is', $result === true
	&& in_array( 'data/sweep', (array) $stamp['whole'], true ) === true && is_file( $sandbox. '/private/data/sweep/later.txt' ) === false
	&& is_file( $sandbox. '/private/data/hooked/later.txt' ) === true && ( $notice['removed'] ?? 0 ) === 1 );

// A folder of a feature that is installed and switched off and whose manifest answers a hook: what is made in its folder since the archive is not taken away, where the folder of a
// feature that answers none is swept. Measured with the catalogue features, the one for documents of the CRM switched off: the file made in its folder went with the restore
$appData	= sweepProject( 'backup-sweep-idle' );
$sandbox	= ninoSandboxDir( $appData );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'private/data/idle/later.txt' => 'later, of a feature that is switched off', 'private/data/sweep/later.txt' => 'later, of a feature without a callback' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'the folder of a feature that is switched off is in the note, and a restore leaves the file made in it since; the file in the folder of a feature without a callback goes', $result === true
	&& in_array( 'data/idle', (array) $stamp['whole'], true ) === true && is_file( $sandbox. '/private/data/idle/later.txt' ) === true
	&& is_file( $sandbox. '/private/data/sweep/later.txt' ) === false && ( $notice['removed'] ?? 0 ) === 1 );

// A feature that is switched off in this request, that the config.php of the archive switches on and whose manifest answers a hook: its folder is not swept, and the answer names the
// folder where it holds files that the archive does not have. A feature that answers none is swept (see Bare below)
echo "\nA feature that the archive switches on\n";

$keep			= [ 'sweep', 'hooked', 'called', 'idle', 'plain' ];
$appData	= sweepProject( 'backup-sweep-switch-on' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );
sweepLater( $appData, [ 'private/data/plain/old.txt' => 'plain, as archived' ] );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/later.txt' => 'a part, made after the archive', 'private/data/plain/own/x/theme.json' => 'a theme, made after the archive', 'private/data/sweep/later.txt' => 'later, of a feature without a callback' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$config		= (array) include $sandbox. '/private/config.php';

check( 'a feature that is switched off in the request and on in the archive: the files made in its folder after the archive stay, and the notice names the folder and carries its key', $result === true
	&& in_array( '\\Nino\\Modules\\Plain', (array) ( $config['/nino/modules'] ?? [] ), true ) === true
	&& is_file( $sandbox. '/private/data/plain/later.txt' ) === true && is_file( $sandbox. '/private/data/plain/own/x/theme.json' ) === true && is_file( $sandbox. '/private/data/plain/old.txt' ) === true
	&& ( $notice['switched'] ?? '' ) === 'data/plain' && ( $notice['removed'] ?? 0 ) === 1 && is_file( $sandbox. '/private/data/sweep/later.txt' ) === false );

// Where the restore removes nothing else, the notice is the one of the folder
$appData	= sweepProject( 'backup-sweep-switch-on-alone' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/working.json' => 'a working theme, made after the archive' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'an archive without the folder of such a feature: the file made in it since stays and the notice is the code of the folder, with its name as the param', $result === true && in_array( 'data/plain', (array) $stamp['whole'], true ) === true
	&& is_file( $sandbox. '/private/data/plain/working.json' ) === true && ( $notice['code'] ?? '' ) === 'backups_restore_switched' && ( $notice['params'] ?? [] ) === [ 'data/plain' ] );

// A folder that holds nothing the archive does not have is not named
$appData	= sweepProject( 'backup-sweep-switch-on-same' );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );
sweepLater( $appData, [ 'private/data/plain/old.txt' => 'plain, as archived', 'private/data/plain/.hidden' => 'a hidden file', 'private/data/plain/x.sqlite-wal' => 'beside a database' ] );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keep );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a folder of such a feature that holds nothing the archive does not have is not named', $result === true && ( $notice['switched'] ?? null ) === null && ( $notice['code'] ?? '' ) !== 'backups_restore_switched' );

// A feature whose manifest answers only the hook of the restore, switched off in the request and on in the archive: its folder stays and the notice names it, as for one that answers the
// hook of the backup
$appData	= sweepProject( 'backup-sweep-switch-on-restore-hook' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Idle' ), $keep );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/idle/later.txt' => 'later, of a feature that answers the hook of the restore only' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a feature that answers only the hook of the restore, switched off in the request and on in the archive: the file made in its folder since stays, and the notice names the folder', $result === true
	&& is_file( $sandbox. '/private/data/idle/later.txt' ) === true && ( $notice['switched'] ?? '' ) === 'data/idle' && ( $notice['code'] ?? '' ) === 'backups_restore_switched' && ( $notice['params'] ?? [] ) === [ 'data/idle' ] );

// A feature that answers a hook in its manifest and is switched off in the request and in the archive owns its folder: nothing is removed and nothing is named
$appData	= sweepProject( 'backup-sweep-stays-off' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/old.txt' => 'plain, as archived' ] );

$id				= sweepArchive( $appData );

sweepLater( $appData, [ 'private/data/plain/later.txt' => 'later, of a feature that is off and stays off' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a feature that is switched off in the request and in the archive: the file made in its folder since stays, and the notice names nothing', $result === true
	&& is_file( $sandbox. '/private/data/plain/later.txt' ) === true && ( $notice['switched'] ?? null ) === null && ( $notice['code'] ?? '' ) !== 'backups_restore_switched' );

// A feature that answers no hook is swept whether it is on or off. On in the request and in the archive: the file made in its folder since goes, and nothing is named
$keepBare	= [ ...$keep, 'bare' ];
$appData	= sweepProject( 'backup-sweep-stays-on' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Bare' ), $keepBare );
sweepLater( $appData, [ 'private/data/bare/old.txt' => 'bare, as archived' ] );

$id				= sweepArchive( $appData );

sweepLater( $appData, [ 'private/data/bare/later.txt' => 'later, of a feature that is on and answers none' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a feature that answers no hook and is switched on in the request and in the archive: the file made in its folder since is removed, and nothing is named', $result === true
	&& is_file( $sandbox. '/private/data/bare/later.txt' ) === false && is_file( $sandbox. '/private/data/bare/old.txt' ) === true && ( $notice['removed'] ?? 0 ) === 1 && ( $notice['switched'] ?? null ) === null );

// A feature that answers no hook, switched off in the request and on in the archive, as the theme is: its folder is the one of the archive afterwards. The file that came after the archive,
// a working theme in a folder the archive has not, and the file of the archive that was changed since are as the archive had them, and the restore names no folder as left
$appData	= sweepProject( 'backup-sweep-bare-switch-on' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Bare' ), $keepBare );
sweepLater( $appData, [ 'private/data/bare/old.txt' => 'bare, as archived', 'private/data/bare/own/theme.json' => 'a theme, as archived' ] );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keepBare );
sweepLater( $appData, [ 'private/data/bare/old.txt' => 'bare, changed since', 'private/data/bare/later.txt' => 'a part, made after the archive', 'private/data/bare/working/theme.json' => 'a working theme, made after the archive' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$config		= (array) include $sandbox. '/private/config.php';

check( 'a feature that answers no hook, switched off in the request and on in the archive: its folder holds what the archive holds and nothing made after it, and no folder is named as left', $result === true
	&& in_array( '\\Nino\\Modules\\Bare', (array) ( $config['/nino/modules'] ?? [] ), true ) === true
	&& file_get_contents( $sandbox. '/private/data/bare/old.txt' ) === 'bare, as archived' && file_get_contents( $sandbox. '/private/data/bare/own/theme.json' ) === 'a theme, as archived'
	&& is_file( $sandbox. '/private/data/bare/later.txt' ) === false && is_file( $sandbox. '/private/data/bare/working/theme.json' ) === false
	&& ( $notice['removed'] ?? 0 ) === 2 && ( $notice['switched'] ?? null ) === null && ( $notice['code'] ?? '' ) !== 'backups_restore_switched' );

// The same through the panel's answer: the notice is the one of the removal and carries no key of a folder
$appData	= sweepProject( 'backup-sweep-bare-switch-on-panel' );

sweepModules( $appData, sweepClasses( 'Bare' ), $keepBare );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keepBare );
sweepLater( $appData, [ 'private/data/bare/later.txt' => 'later' ] );
sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
ninoWarnings();

check( 'the answer of the panel for such a restore says the file was removed and names no folder of features the archive switches on', $status === 200 && ( $body['notice']['code'] ?? '' ) === 'backups_restore_removed_one' && ( $body['notice']['switched'] ?? null ) === null );

// A feature that answers no hook, switched off in the request and in the archive, is swept as well: switching it off does not make its folder the one of a feature that owns its files
$appData	= sweepProject( 'backup-sweep-bare-off' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses(), $keepBare );
sweepLater( $appData, [ 'private/data/bare/old.txt' => 'bare, as archived' ] );

$id				= sweepArchive( $appData );

sweepLater( $appData, [ 'private/data/bare/later.txt' => 'later, of a feature that is off and answers none' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a feature that answers no hook and is switched off in the request and in the archive: the file made in its folder since is removed', $result === true
	&& is_file( $sandbox. '/private/data/bare/later.txt' ) === false && is_file( $sandbox. '/private/data/bare/old.txt' ) === true && ( $notice['removed'] ?? 0 ) === 1 );

// The list that names the folders is the list of what would be swept: a hidden file, the copy a writer is making, a file beside a database, a name the archive holds or says it left out,
// and a name that is the archive's own in another case do not make a folder named
$appData	= sweepProject( 'backup-sweep-switch-on-rules' );
$entry		= static fn( string $path ): array => [ $path, 1, 1, 1, 1, 1 ];

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );
$appData['/nino/modules'] = sweepClasses();

unset( $appData['./nino/features/all'] );

$appData['./nino/features/all'] = array_intersect_key( \Nino\Features::all( $appData ), array_flip( $keep ) );
$switched	= \Nino\Backup::switched( $appData, [ 'data/plain' ], [
	'data/plain/.hidden' => $entry( '/a' ), 'data/plain/x.0123456789ab.tmp' => $entry( '/b' ), 'data/plain/y.sqlite-wal' => $entry( '/c' ),
	'data/plain/kept.txt' => $entry( '/d' ), 'data/plain/left.txt' => $entry( '/e' ), 'data/plain/Case.txt' => $entry( '/f' ),
], [ 'data/plain/kept.txt' => true, 'data/plain/case.txt' => true ], [ 'data/plain/left.txt' => true ] );

check( 'no hidden file, copy of a writer, file beside a database, name of the archive, name it left out or name of another case makes a folder of such a feature named', $switched === [] );

$switched	= \Nino\Backup::switched( $appData, [ 'data/plain' ], [ 'data/plain/later.txt' => $entry( '/g' ) ], [], [] );

check( '...and a file the archive does not have does', $switched === [ 'data/plain' ] );

$switched	= \Nino\Backup::switched( $appData, [ 'data/other', 'templates' ], [ 'data/plain/later.txt' => $entry( '/g' ) ], [], [] );

check( '...and only where the archive holds the folder whole: of an archive that does not say so, a folder is not named', $switched === [] );

// A restore that is done in part sweeps nothing, and names the folder all the same: naming only reads. What it did not do is in the fields of its answer
$appData	= sweepProject( 'backup-sweep-switch-on-took' );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );
file_put_contents( ninoSandboxDir( $appData ). '/private/data/hooked/handed.bin', 'handed over' );
$appData['./hooked/hand']	= [ 'hooked/handed.bin' => 'handed over' ];
$id				= sweepArchive( $appData );
unset( $appData['./hooked/hand'] );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/later.txt' => 'later', 'private/assets/later.css' => 'later, in a tree' ] );
$appData['./called/mode'] = 'took';
$appData['./called/took']	= 'data/hooked/handed.bin';
sweepSnapshotsGone( $appData );
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
ninoWarnings();
unset( $appData['./called/mode'], $appData['./called/took'] );

check( 'a restore whose callback took a file out and failed names the folder of a feature that the archive switches on, and removes nothing', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_callback'
	&& ( $notice['switched'] ?? null ) === 'data/plain' && is_file( ninoSandboxDir( $appData ). '/private/data/plain/later.txt' ) === true && is_file( ninoSandboxDir( $appData ). '/private/assets/later.css' ) === true );

// The same where the copy of a file is cut short: the restore is done in part
$appData	= sweepProject( 'backup-sweep-switch-on-cut' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );

$id				= sweepArchive( $appData );
$cutAt		= $sandbox. '/private/assets/a.css.';

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/later.txt' => 'later', 'private/assets/later.css' => 'later, in a tree' ] );
file_put_contents( $sandbox. '/private/assets/a.css', 'changed after the archive' );
$appData['./called/mode']		= 'faults';
$appData['./called/faults']	= [ 'cut' => static fn( string $path ): bool => str_starts_with( $path, $cutAt ) ];
sweepSnapshotsGone( $appData );
ninoWarnings();

try {
	$notice		= null;
	$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
}
finally {
	FaultFs::off();
}

unset( $appData['./called/mode'], $appData['./called/faults'] );
ninoWarnings();

check( 'a restore whose copy of a file is cut short names the folder of a feature that the archive switches on, and removes nothing', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_partial'
	&& ( $notice['switched'] ?? null ) === 'data/plain' && is_file( $sandbox. '/private/data/plain/later.txt' ) === true && is_file( $sandbox. '/private/assets/later.css' ) === true );

// What the panel answers and the activity log says: the folder is the notice where nothing else is to be said, and a sentence of its own, with a line of its own, beside another
$appData	= sweepProject( 'backup-sweep-switch-on-log' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );

$id				= sweepArchive( $appData );
$actor		= \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/later.txt' => 'later' ] );
sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
$warnings	= ninoWarnings();

check( 'the answer of the panel carries the notice of the folder, and the activity log has the line of it, once', $status === 200 && ( $body['notice'] ?? null ) === [ 'code' => 'backups_restore_switched', 'params' => [ 'data/plain' ], 'switched' => 'data/plain' ] && $warnings === []
	&& count( sweepLog( $appData, $actor, 'Files made after the archive were not removed from the folders of features the archive switches on: data/plain (backups_restore_switched)' ) ) === 1 );

$appData	= sweepProject( 'backup-sweep-switch-on-log-beside' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, sweepClasses( 'Plain' ), $keep );

$id				= sweepArchive( $appData );
$actor		= \Nino\Auth::getCurrentUser( $appData )['mail'] ?? '';

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/plain/later.txt' => 'later', 'private/assets/later.css' => 'later, in a tree' ] );
sweepSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
ninoWarnings();

check( 'beside the notice of the removal the folder is a key of the notice and has a line of its own in the activity log', $status === 200 && ( $body['notice']['code'] ?? '' ) === 'backups_restore_removed_one' && ( $body['notice']['switched'] ?? '' ) === 'data/plain'
	&& count( sweepLog( $appData, $actor, 'Files made after the archive were not removed from the folders of features the archive switches on: data/plain (backups_restore_switched)' ) ) === 1 );

// An archive whose config.php lists a feature that is not installed: nothing of it is known, and what the project has is swept as it was
$appData	= sweepProject( 'backup-sweep-not-installed' );
$sandbox	= ninoSandboxDir( $appData );

sweepModules( $appData, [ ...sweepClasses(), '\\Nino\\Modules\\Gone' ], $keep );

$id				= sweepArchive( $appData );

sweepModules( $appData, sweepClasses(), $keep );
sweepLater( $appData, [ 'private/data/sweep/later.txt' => 'later, of a feature without a callback' ] );
sweepSnapshotsGone( $appData );
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
ninoWarnings();

check( 'an archive that switches on a feature that is not installed: the restore is done, sweeps the folders of the features that are installed and names nothing', $result === true
	&& is_file( $sandbox. '/private/data/sweep/later.txt' ) === false && ( $notice['removed'] ?? 0 ) === 1 && ( $notice['switched'] ?? null ) === null );

// A callback that no feature owns fails: what it left is not known, so nothing is swept. A closure is one, and so is a class of the kernel or of app/ - also one whose name is
// the key of a feature
foreach( [
	'a closure'																		=> static function( array &$appData, array &$args ): void { throw new \RuntimeException( 'a callback of no feature fails' ); },
	'a class that is named like the key of a feature'		=> [ 'sweep', 'callbackRestore' ],
	'a function'																	=> 'sweepFailingRestore',
] as $what => $callback ) {

	$appData	= sweepProject( 'backup-sweep-stray' );
	$sandbox	= ninoSandboxDir( $appData );
	$id				= sweepArchive( $appData );

	\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', $callback );
	sweepLater( $appData, SWEEP_GONE );
	sweepSnapshotsGone( $appData );
	ninoWarnings();
	$notice		= null;
	$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
	ninoWarnings();

	check( 'a restore whose callback is '. $what. ', that no feature owns, fails: it is done in part, and removes nothing', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_callback'
		&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) && ( $notice['removed'] ?? 0 ) === 0 );
}

// A callback of a feature and a callback that no feature owns fail in the same restore: the second leaves nothing known, so nothing is swept, whatever the first allows
$appData	= sweepProject( 'backup-sweep-both' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

$appData['./called/mode'] = 'throw';
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', static function( array &$appData, array &$args ): void { throw new \RuntimeException( 'a callback of no feature fails' ); } );
sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
ninoWarnings();
unset( $appData['./called/mode'] );

check( 'a restore whose callback of a feature and whose callback of no feature fail both is done in part, and removes nothing', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_callback' && count( (array) ( $result[4]['features'] ?? [] ) ) === 2
	&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) && ( $notice['removed'] ?? 0 ) === 0 );

// A tree that is a link to nothing, or a link to a folder: not missing. What lies behind a link is no file of the project, and nothing of it is removed
$appData	= sweepProject( 'backup-sweep-linktree' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/private/assets' );
\Nino\Filesystem::removeDir( $sandbox. '/private/blocks' );
mkdir( $sandbox. '/outside', 0755 );
symlink( $sandbox. '/nowhere', $sandbox. '/private/assets' );
symlink( $sandbox. '/outside', $sandbox. '/private/blocks' );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'outside/later.json' => 'later, behind a link', 'private/templates/page-later.tpl' => 'later' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a tree that is a link to nothing is not said to be missing: it is not in the note', in_array( 'assets', (array) $stamp['whole'], true ) === false );
check( '...a tree that is a link to a folder keeps what lies behind the link, and the other trees are swept', $result === true && is_file( $sandbox. '/outside/later.json' ) === true && is_link( $sandbox. '/private/blocks' ) === true
	&& is_file( $sandbox. '/private/templates/page-later.tpl' ) === false );

// A tree in the place of which there is a file is no folder that is not there
$appData	= sweepProject( 'backup-sweep-filetree' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/private/assets' );
file_put_contents( $sandbox. '/private/assets', 'a file where the tree belongs' );

$stamp		= sweepStamp( sweepRead( $appData, sweepArchive( $appData ) ) );

check( 'a file where a tree belongs is not said to be a tree that is missing', in_array( 'assets', (array) $stamp['whole'], true ) === false && in_array( 'templates', (array) $stamp['whole'], true ) === true );

// A tree below a folder that the run may not list is not said to be missing: it may be there, with files in it that a backup does not carry. Measured as the user nobody:
// a folder nobody may enter makes a path below it answer as one that is not there, and one that nobody may list does not say which names it has
echo "\nA tree below a folder that the run could not look into\n";

if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	foreach( [ 0700 => 'could not be entered', 0711 => 'could be entered and not listed', 0744 => 'could be listed and not entered' ] as $mode => $what ) {

		$appData	= sweepProject( 'backup-sweep-shut-'. decoct( $mode ) );
		$sandbox	= ninoSandboxDir( $appData );
		$nobody		= posix_getpwnam( 'nobody' );

		// Where the folder can be listed, the names in it are known: the pictures are not among them, the fonts are, and the fonts cannot be asked for
		\Nino\Filesystem::removeDir( $sandbox. '/public/images' );

		if( $mode !== 0744 )
			\Nino\Filesystem::removeDir( $sandbox. '/public/fonts' );

		foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
			if( $one->isLink() === false )
				chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

		chmod( $sandbox. '/public', $mode );

		$became = false;

		try {
			$became	= posix_seteuid( (int) $nobody['uid'] );
			$id			= $became === true ? sweepArchive( $appData ) : '';
		}
		finally {
			if( $became === true )
				posix_seteuid( 0 );
		}

		$stamp		= sweepStamp( sweepRead( $appData, $id ) );

		chmod( $sandbox. '/public', 0755 );
		sweepLater( $appData, [ 'public/images/later.png' => 'png, later', 'public/fonts/later/font.json' => '{ "family": "Later" }', 'private/assets/later.css' => 'later' ] );
		sweepSnapshotsGone( $appData );
		$notice		= null;
		$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

		if( $mode === 0744 ) {

			check( 'an archive that was made where the folder above the pictures and the fonts '. $what. ' names the pictures, which are not there, and not the fonts, which are', $id !== '' && in_array( 'images', (array) $stamp['whole'], true ) === true
				&& in_array( 'fonts', (array) $stamp['whole'], true ) === false && in_array( 'assets', (array) $stamp['whole'], true ) === true );
			check( '...so a restore of it ('. $what. ') removes the picture made after it and leaves the fonts, the one that was there and the one made after it', $result === true && is_file( $sandbox. '/public/images/later.png' ) === false
				&& is_file( $sandbox. '/public/fonts/later/font.json' ) === true && is_file( $sandbox. '/public/fonts/inter/font.json' ) === true && ( $notice['removed'] ?? 0 ) === 2 );

			continue;
		}

		check( 'an archive that was made where the folder above the pictures and the fonts '. $what. ' names neither whole, and the assets it does', $id !== '' && in_array( 'images', (array) $stamp['whole'], true ) === false
			&& in_array( 'fonts', (array) $stamp['whole'], true ) === false && in_array( 'assets', (array) $stamp['whole'], true ) === true );
		check( '...so a restore of it ('. $what. ') removes the file made after it from the assets and leaves the picture and the font', $result === true && is_file( $sandbox. '/public/images/later.png' ) === true
			&& is_file( $sandbox. '/public/fonts/later/font.json' ) === true && is_file( $sandbox. '/private/assets/later.css' ) === false && ( $notice['removed'] ?? 0 ) === 1 );
	}
}
else
	echo "  skip - the run as the user nobody needs root and a temporary directory that every user may write to\n";

// Under open_basedir a path outside the folders it allows answers as one that is not there: no tree that lies outside them is said to be missing
$appData	= sweepProject( 'backup-sweep-shut-basedir' );
$sandbox	= ninoSandboxDir( $appData );
$child		= $sandbox. '/basedir-note-child.php';

\Nino\Filesystem::removeDir( $sandbox. '/private/assets' );
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
$appData = ninoSandbox( 'sweep-open-basedir-note' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private/templates', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
// Only the templates and the code are in the folders that are allowed from here on
ini_set( 'open_basedir', $argv[1]. ':'. $sandbox. '/private/templates' );
echo "\nRESULT ". json_encode( \Nino\Backup::whole( $appData ) ). "\n";
PHP );

$out		= [];
exec( escapeshellarg( PHP_BINARY ). ' '. escapeshellarg( $child ). ' '. escapeshellarg( dirname( __DIR__ ) ). ' '. escapeshellarg( NINO_FEATURES_DIR ). ' 2>&1', $out );
$said = implode( "\n", $out );
preg_match( '/^RESULT (.*)$/m', $said, $found );
preg_match( '/^SANDBOX (.*)$/m', $said, $made );

if( isset( $made[1] ) === true && str_starts_with( $made[1], sys_get_temp_dir(). '/' ) === true )
	\Nino\Filesystem::removeDir( $made[1] );

check( 'under open_basedir the trees that lie outside the allowed folders are not in the note, and the templates that lie inside are', isset( $found[1] ) === true && json_decode( $found[1], true ) === [ 'templates' ] );

// --- A database that this request holds is no file of the snapshot, and so none to remove ----------------------------------------------------

echo "\nA database that this request holds open is not removed\n";

if( extension_loaded( 'pdo_sqlite' ) === true && is_readable( '/proc/locks' ) === true ) {

	$appData	= sweepProject( 'backup-sweep-held' );
	$sandbox	= ninoSandboxDir( $appData );
	$id				= sweepArchive( $appData );

	sweepLater( $appData, SWEEP_GONE );

	// Made after the archive, and open in a transaction that has written: the safety snapshot does not read it (see \Nino\Backup::pack())
	$held			= new PDO( 'sqlite:'. $sandbox. '/private/data/sweep/held.db', null, null, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ] );
	$held->exec( 'CREATE TABLE t ( v TEXT )' );
	$held->exec( 'BEGIN IMMEDIATE' );
	$held->exec( "INSERT INTO t ( v ) VALUES ( 'in the transaction' )" );

	sweepSnapshotsGone( $appData );
	ninoWarnings();
	$notice		= null;
	$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
	$warned		= ninoWarnings();
	$snap			= sweepRead( $appData, sweepSnapshot( $appData ) );
	$held->exec( 'COMMIT' );
	$rows			= (int) $held->query( 'SELECT COUNT(*) FROM t' )->fetchColumn();
	$held			= null;

	check( 'a database that was made after the archive and that this request holds in a transaction is not in the snapshot, and the restore does not remove it: it is there, with what was written to it', $result === true
		&& isset( $snap['data/sweep/held.db'] ) === false && is_file( $sandbox. '/private/data/sweep/held.db' ) === true && $rows === 1
		&& ( $notice['code'] ?? '' ) === 'backups_snapshot_held' && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) && array_filter( sweepThere( $appData, SWEEP_GONE ) ) === [] );
}
else
	echo "  skip - a database that this request holds needs sqlite and the list of the locks of the system\n";

// --- Links are no files of the project -------------------------------------------------------------------------------------------------------

echo "\nA link is not followed, and not removed\n";

$appData	= sweepProject( 'backup-sweep-links' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

mkdir( $sandbox. '/outside/dir', 0755, true );
file_put_contents( $sandbox. '/outside/secret.tpl', 'outside, a file' );
file_put_contents( $sandbox. '/outside/dir/inside.css', 'outside, in a folder' );
touch( $sandbox. '/outside/secret.tpl', 1000000000 );
touch( $sandbox. '/outside/dir/inside.css', 1000000000 );
symlink( $sandbox. '/outside/secret.tpl', $sandbox. '/private/templates/link.tpl' );
symlink( $sandbox. '/outside/dir', $sandbox. '/private/assets/linked' );
symlink( $sandbox. '/outside/nothing', $sandbox. '/private/assets/dangling.css' );
sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
clearstatcache();

check( 'a link to a file and a link to a folder, which no archive holds, are not followed or removed, and the file and the folder they point to are as they were', $result === true && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE )
	&& is_link( $sandbox. '/private/templates/link.tpl' ) === true && is_link( $sandbox. '/private/assets/linked' ) === true && is_link( $sandbox. '/private/assets/dangling.css' ) === true
	&& file_get_contents( $sandbox. '/outside/secret.tpl' ) === 'outside, a file' && file_get_contents( $sandbox. '/outside/dir/inside.css' ) === 'outside, in a folder'
	&& filemtime( $sandbox. '/outside/secret.tpl' ) === 1000000000 && filemtime( $sandbox. '/outside/dir/inside.css' ) === 1000000000 );

// A list that names a link - which stale() never does: no manifest holds one - is not obeyed either: the link and what it points to stay
$linkStat = lstat( $sandbox. '/private/templates/link.tpl' );
$linkList = [ 'templates/link.tpl' => [ $sandbox. '/private/templates/link.tpl', (int) $linkStat['size'], (int) $linkStat['mtime'], (int) $linkStat['ino'], (int) $linkStat['ctime'], PHP_INT_MAX, 'templates' ] ];
[ $removed, $kept ] = \Nino\Backup::sweep( $appData, $linkList, sys_get_temp_dir(), false );

check( 'a list that names a link removes nothing: the link is left, and so is the file it points to', $removed === 0 && $kept === [ 'templates/link.tpl' ] && is_link( $sandbox. '/private/templates/link.tpl' ) === true && is_file( $sandbox. '/outside/secret.tpl' ) === true );

// --- A name with a line break: no archive carries the file, so the restore leaves it where it is and names it -------------------------------------

echo "\nA file whose name no archive can carry stays in place and is named\n";

$appData	= sweepProject( 'backup-sweep-newline' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
file_put_contents( $sandbox. "/private/templates/odd\nname.tpl", 'a line break in the name' );
sweepSnapshotsGone( $appData );
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
ninoWarnings();

check( 'a project with a template that has a line break in its name is restored: the safety snapshot is made without it, the files made after the archive are removed, the file stays and the notice names it', $result === true
	&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === [] && is_file( $sandbox. "/private/templates/odd\nname.tpl" ) === true && str_contains( (string) ( $notice['unfit'] ?? '' ), 'templates/odd?name.tpl' ) === true );

// --- A folder that nobody may write to ------------------------------------------------------------------------------------------------------

echo "\nA folder that cannot be written to leaves the file where it is, and the restore says so\n";

if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	$appData	= sweepProject( 'backup-sweep-readonly' );
	$sandbox	= ninoSandboxDir( $appData );
	$id				= sweepArchive( $appData );
	$nobody		= posix_getpwnam( 'nobody' );

	sweepLater( $appData, SWEEP_GONE );
	mkdir( $sandbox. '/private/templates/closed', 0755 );
	file_put_contents( $sandbox. "/private/templates/closed/rtl\u{202e}\u{202e}.tpl", 'in a folder that is closed' );
	file_put_contents( $sandbox. '/private/templates/closed/plain.tpl', 'in a folder that is closed, with a plain name' );

	// The project is open to the user nobody, but for the folder that is closed
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
		if( $one->isLink() === false )
			chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

	chmod( $sandbox. '/private/templates/closed', 0555 );
	sweepSnapshotsGone( $appData );

	$became		= false;
	$notice		= null;
	ninoWarnings();

	try {
		$became = posix_seteuid( (int) $nobody['uid'] );
		$result = $became === true ? \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice ) : [ 0 ];
	}
	finally {
		if( $became === true )
			posix_seteuid( 0 );
	}

	$warned		= ninoWarnings();
	$there		= sweepThere( $appData, SWEEP_GONE );
	$closed		= [ "private/templates/closed/rtl\u{202e}\u{202e}.tpl", 'private/templates/closed/plain.tpl' ];
	$notes		= (array) ( $notice['params'] ?? [] );

	check( 'a restore as a user that may not write to the folder of two files made after the archive is done: the two files are where they were, and all the others are removed', $became === true && $result === true
		&& array_filter( $there ) === [] && file_get_contents( $sandbox. '/'. $closed[1] ) === 'in a folder that is closed, with a plain name' && is_file( $sandbox. '/'. $closed[0] ) === true );
	check( '...the notice says how many were removed and how many were left, names the files with printable characters only, and names the archive that holds them', ( $notice['code'] ?? '' ) === 'backups_restore_stale'
		&& ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) && preg_match( '/^[\x20-\x7e]*$/D', (string) ( $notes[0] ?? "\n" ) ) === 1
		&& str_contains( (string) $notes[0], 'templates/closed/plain.tpl' ) === true && str_contains( (string) $notes[0], 'templates/closed/rtl' ) === true && ( $notes[1] ?? '' ) === sweepSnapshot( $appData ) );
	check( '...the log has a line for each of the two, in printable characters, and none is lost: the archive of the list holds both', count( array_filter( $warned, static fn( string $warning ): bool => str_contains( $warning, 'was made after the archive and was not removed' ) === true && preg_match( '/^[\x20-\x7e]*$/D', $warning ) === 1 ) ) === 2
		&& ( sweepRead( $appData, sweepSnapshot( $appData ) )["templates/closed/plain.tpl"] ?? null ) === 'in a folder that is closed, with a plain name' );

	chmod( $sandbox. '/private/templates/closed', 0755 );
}
else
	echo "  skip - the restore as the user nobody needs root and a temporary directory that every user may write to\n";


// --- A name that PharData does not keep ------------------------------------------------------------------------------------------------------

echo "\nA name that the tar does not carry as it is\n";

$appData	= sweepProject( 'backup-sweep-question' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE + [ 'private/assets/q?x.css' => 'a question mark in the name' ] );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
ninoWarnings();
$made			= (string) ( $body['id'] ?? '' );
$stamp		= $made === '' ? [] : sweepStamp( sweepRead( $appData, $made ) );
$carried	= $made === '' ? [] : sweepRead( $appData, $made );

check( 'Back up now with a file whose name the tar cannot carry (a question mark, which PharData cuts) is a 200 with the archive and a notice that names the file', $status === 200 && $made !== '' && ( $body['notice']['code'] ?? '' ) === 'backups_unfit'
	&& str_contains( (string) ( $body['notice']['params'][0] ?? '' ), 'assets/q?x.css' ) === true );
check( '...the archive lacks the file, under its own name and under the cut one, the stamp says so, and the other files are in it', ( $stamp['unfit'] ?? [] ) === [ 'assets/q?x.css' ] && isset( $carried['assets/q?x.css'] ) === false && isset( $carried['assets/q'] ) === false
	&& ( $carried['templates/page-later.tpl'] ?? null ) === 'later' );

sweepSnapshotsGone( $appData );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
$there		= sweepThere( $appData, SWEEP_GONE + [ 'private/assets/q?x.css' => '' ] );

check( 'a restore in the panel goes through with the file there: it removes the others, leaves the file, and says in a sentence of its own that the archive cannot carry its name', $status === 200 && ( $body['ok'] ?? false ) === true
	&& $there['private/assets/q?x.css'] === true && count( array_filter( $there ) ) === 1 && ( $body['notice']['removed'] ?? 0 ) === count( SWEEP_GONE ) && str_contains( (string) ( $body['notice']['unfit'] ?? '' ), 'assets/q?x.css' ) === true );

// The archive that cannot hold the name is restored as well: its stamp says it left the file out, and the file is not removed for lacking
sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $made, $notice );

check( 'a restore of the archive that was made without the file leaves the file where it is', $result === true && is_file( $sandbox. '/private/assets/q?x.css' ) === true );

sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $id ], 'recovery/restore' );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );

check( 'the recovery page restores through it too: 200, the file is where it was, the notice names it', $status === 200 && is_file( $sandbox. '/private/assets/q?x.css' ) === true && str_contains( (string) ( $body['notice']['unfit'] ?? '' ), 'assets/q?x.css' ) === true );

// --- A folder that the run could not look into ----------------------------------------------------------------------------------------------

echo "\nA folder that the run could not look into\n";

if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	// The folder that nobody may list, and the folder that nobody may enter but that can be listed: its names are there and none of them can be asked about
	foreach( [ 0700 => 'could not be listed', 0744 => 'could be listed and not entered' ] as $mode => $what ) {

		$appData	= sweepProject( 'backup-sweep-unlooked-'. decoct( $mode ) );
		$sandbox	= ninoSandboxDir( $appData );
		$nobody		= posix_getpwnam( 'nobody' );

		mkdir( $sandbox. '/private/templates/secret', 0755 );
		file_put_contents( $sandbox. '/private/templates/secret/hidden.tpl', 'in a folder that nobody may look into' );

		foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
			if( $one->isLink() === false )
				chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

		chmod( $sandbox. '/private/templates/secret', $mode );

		$became = false;

		try {
			$became	= posix_seteuid( (int) $nobody['uid'] );
			$id			= $became === true ? sweepArchive( $appData ) : '';
		}
		finally {
			if( $became === true )
				posix_seteuid( 0 );
		}

		$stamp		= sweepStamp( sweepRead( $appData, $id ) );

		chmod( $sandbox. '/private/templates/secret', 0755 );
		sweepLater( $appData, [ 'private/templates/page-later.tpl' => 'later, in a tree the run could not look into', 'private/assets/later.css' => 'later' ] );
		sweepSnapshotsGone( $appData );
		$notice		= null;
		$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

		check( 'an archive that was made where a folder of the templates '. $what. ' does not name the templates whole, and the others it does', $id !== '' && in_array( 'templates', (array) $stamp['whole'], true ) === false && in_array( 'assets', (array) $stamp['whole'], true ) === true );
		check( '...so a restore of it ('. $what. ') removes a file made after it from the others and leaves the one in the templates, and the one in the folder that was not looked into', $result === true && is_file( $sandbox. '/private/templates/page-later.tpl' ) === true
			&& is_file( $sandbox. '/private/templates/secret/hidden.tpl' ) === true && is_file( $sandbox. '/private/assets/later.css' ) === false && ( $notice['removed'] ?? 0 ) === 1 );
	}
}
else
	echo "  skip - the run as the user nobody needs root and a temporary directory that every user may write to\n";

// --- A tree whose folder above is not there ---------------------------------------------------------------------------------------------------

echo "\nA tree whose folder above is not there\n";

// Where the folder that holds the pictures and the fonts is not there, the nearest folder that is there lists no name of it: both trees are certainly not there, and are in the note
$appData	= sweepProject( 'backup-sweep-nopublic' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Filesystem::removeDir( $sandbox. '/public' );

$named		= \Nino\Backup::whole( $appData );

check( 'a tree whose folder above is not there either is in the note: the pictures and the fonts of a project without public/, and the templates that are there', in_array( 'images', $named, true ) === true
	&& in_array( 'fonts', $named, true ) === true && in_array( 'templates', $named, true ) === true );

// The same for a folder of a feature below data/ whose parent folder is not there
$appData	= sweepProject( 'backup-sweep-nonest' );
$sandbox	= ninoSandboxDir( $appData );

$mock = static fn( string $key, array $data, string $module, array $answers = [], bool $active = true ): array => [ 'key' => $key, 'dir' => '', 'data' => $data, 'answers' => $answers, 'active' => $active, 'problems' => [], 'version' => '1.0.0', 'installed' => '1.0.0', 'module' => $module ];

$appData['./nino/features/all'] = [ 'nest' => $mock( 'nest', [ '/data/nest/deep' ], '' ) ];
$named		= \Nino\Backup::whole( $appData );

check( 'a folder of a feature below data/ whose parent folder is not there either is in the note', in_array( 'data/nest/deep', $named, true ) === true );

// The listing that is asked is the one of the nearest folder that is there, for the name of the folder below it that leads to the tree. Measured as the user nobody: a folder nobody may enter
// makes data/nest and data/nest/deep answer as paths that are not there, and the listing of data names nest. The tree is not in the note: it is there, with a file in it that a backup does not carry
if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	$appData	= sweepProject( 'backup-sweep-deep' );
	$sandbox	= ninoSandboxDir( $appData );
	$nobody		= posix_getpwnam( 'nobody' );

	sweepPut( $sandbox. '/private/data/nest/deep/x.txt', 'in a folder below one that nobody may enter' );

	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
		if( $one->isLink() === false )
			chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

	chmod( $sandbox. '/private/data', 0744 );

	$appData['./nino/features/all'] = [ 'nest' => $mock( 'nest', [ '/data/nest/deep' ], '' ) ];
	$named		= [];
	$became		= false;

	try {
		$became	= posix_seteuid( (int) $nobody['uid'] );
		$named	= $became === true ? \Nino\Backup::whole( $appData ) : [];
	}
	finally {
		if( $became === true )
			posix_seteuid( 0 );
	}

	chmod( $sandbox. '/private/data', 0755 );

	check( 'a folder of a feature below a folder that could be listed and not entered is not in the note, though the name of the folder in between is the one the listing has', $became === true && in_array( 'data/nest/deep', $named, true ) === false
		&& in_array( 'templates', $named, true ) === true );
}
else
	echo "  skip - the run as the user nobody needs root and a temporary directory that every user may write to\n";

// --- The snapshot that holds what a restore removed is kept ----------------------------------------------------------------------------------

echo "\nThe snapshot of a restore that removed files is kept\n";

$appData	= sweepProject( 'backup-sweep-kept' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, [ 'private/assets/later.css' => 'later, only the snapshot of the first restore holds it' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$first		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$holds		= sweepSnapshot( $appData );
$codes		= [ $notice['code'] ?? '' ];

for( $more = 0; $more < 3; $more++ )
	\Nino\Modules\Backups\Admin::restore( $appData, $id );

check( 'a restore that removed one file answers with the sentence for one file', $first === true && $codes === [ 'backups_restore_removed_one' ] && ( $notice['removed'] ?? 0 ) === 1 );
check( 'after three more restores the snapshot of the one that removed the file is still in the list and holds the file, and the newest three of the others are kept besides', is_file( \Nino\Modules\Backups::dir( $appData ). '/'. $holds. '.php' ) === true
	&& ( sweepRead( $appData, $holds )['assets/later.css'] ?? null ) === 'later, only the snapshot of the first restore holds it' && count( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] ) === 4 );

// --- A file that a second process writes in place ---------------------------------------------------------------------------------------------

echo "\nA file that another process rewrites in place after the list was made\n";

$appData	= $inplace;
$sandbox	= ninoSandboxDir( $appData );
$id				= $inplaceId;
$target		= $sandbox. '/private/templates/page-later.tpl';

// The target was made at the start of the suite, so that the clock has gone on since: the list of the restore is made in a second that the file is older than
while( time() <= $inplaceMade )
	usleep( 20000 );

// The clock's own second, for this one restore: the file that the other process writes is as new as the list is
\Nino\Backup::$second = null;

$appData['./called/mode']	= 'run';
$appData['./called/run']	= static function() use ( $go, $done ): void {

	touch( $go );

	$until = microtime( true ) + 20;

	while( is_file( $done ) === false && microtime( true ) < $until )
		usleep( 5000 );
};

sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
\Nino\Backup::$second = PHP_INT_MAX;
proc_close( $process );
unset( $appData['./called/mode'], $appData['./called/run'] );
clearstatcache();

check( 'a file that another process rewrote in place after the list was made - same size, same time of change, same inode - is left with what it holds, and the notice names it', $result === true && file_get_contents( $target ) === 'LATER'
	&& (int) filemtime( $target ) === $mtime && str_contains( (string) ( $notice['params'][0] ?? '' ), 'templates/page-later.tpl' ) === true && ( $notice['code'] ?? '' ) === 'backups_restore_stale' && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) - 1 );

sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( '...and the restore a moment later, when the file is older than its list, removes it', $result === true && is_file( $target ) === false && ( $notice['removed'] ?? 0 ) === 1 );

// --- What the archive holds is read before a callback can change the staging ---------------------------------------------------------------------

echo "\nThe files of the archive, read before the callbacks\n";

$appData	= sweepProject( 'backup-sweep-staging' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
file_put_contents( $sandbox. '/private/assets/a.css', 'the file of a feature that took it over itself' );

// A callback that puts a file of the archive back itself takes it out of the staging, as the callback of a feature that has a database does
$appData['./called/mode']	= 'run';
$appData['./called/run']	= static function( array &$appData, array $args ): void {
	unlink( $args['staging']. '/assets/a.css' );
};

sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
unset( $appData['./called/mode'], $appData['./called/run'] );

check( 'a file of the archive that a callback took out of the staging is not taken for a file the archive does not have', $result === true && file_get_contents( $sandbox. '/private/assets/a.css' ) === 'the file of a feature that took it over itself'
	&& ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) );

// --- A restore that is not clean removes nothing: a lock another request holds on a file of the archive ---------------------------------------------

echo "\nA restore that left a file of the archive as it was removes nothing\n";

$appData	= sweepProject( 'backup-sweep-waiting' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );

$holder		= $appData;
$holder['./nino/filesystem/locks'] = [];
$waited		= \Nino\Backup::$lockWait;
\Nino\Filesystem::lockFile( $holder, '/text/de_DE.php' );

// The restore holds the locks of the first file of the archive before it begins and takes each of the others as it puts it back, where it waits for it
\Nino\Backup::$lockWait		= 0.2;
\Nino\Backup::$locksHeld	= 1;
sweepSnapshotsGone( $appData );
ninoWarnings();
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id );
ninoWarnings();
\Nino\Backup::$lockWait		= $waited;
\Nino\Backup::$locksHeld	= null;
\Nino\Filesystem::unlockFile( $holder, '/text/de_DE.php' );

check( 'a restore that left a file of the archive as it was, because another request held its lock, is done in part and removes nothing', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_waiting'
	&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) );

// --- The stronger notice stays, the number is said beside it ---------------------------------------------------------------------------------------

echo "\nThe number of the removed files beside a stronger notice\n";

$appData	= sweepProject( 'backup-sweep-other' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$archive	= sweepRead( $appData, $id );
$stamp		= sweepStamp( $archive );
$other		= date( 'Y-m-d' ). '-000007';

sweepWrite( $appData, $other, array_merge( $archive, [ 'nino.php' => sweepStampOf( [ 'nino' => '0.9.1' ] + $stamp ) ] ) );
sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $other, $notice );

check( 'the notice of an archive of another version is the notice, and the number of the files removed is in it beside the code', $result === true && ( $notice['code'] ?? '' ) === 'backups_restored_other_version' && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) );

// --- The restore page: the number in the log, and the notice in the answer ---------------------------------------------------------------------

echo "\nThe recovery page\n";

$appData	= sweepProject( 'backup-sweep-recovery' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );
\Nino\Runtime::setSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $id ], 'recovery/restore' );
\Nino\Runtime::unsetSessionValue( $appData, \Nino\Admin\Recovery::SESSION_KEY );

check( 'the recovery page answers with the notice and the number of the files removed, and writes the number into the log', $status === 200 && ( $body['notice']['removed'] ?? 0 ) === count( SWEEP_GONE )
	&& count( sweepLog( $appData, 'Restore Backup '. $id. ' removed '. count( SWEEP_GONE ). ' files that were made after the archive' ) ) === 1 );

// --- A tree or a folder that is a link ---------------------------------------------------------------------------------------------------------------

echo "\nA tree or a folder of a feature that is a link\n";

$appData	= sweepProject( 'backup-sweep-linked' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
mkdir( $sandbox. '/outside', 0755 );
rename( $sandbox. '/private/assets', $sandbox. '/outside/assets' );
rename( $sandbox. '/private/data/sweep', $sandbox. '/outside/sweep' );
symlink( $sandbox. '/outside/assets', $sandbox. '/private/assets' );
symlink( $sandbox. '/outside/sweep', $sandbox. '/private/data/sweep' );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$stays		= array_filter( SWEEP_GONE, static fn( string $file ): bool => str_starts_with( $file, 'private/assets/' ) === true || str_starts_with( $file, 'private/data/sweep/' ) === true, ARRAY_FILTER_USE_KEY );

check( 'where the assets and the folder of a feature are links, nothing is removed below them, the other trees are as they are, and the notice names what was left', $result === true
	&& array_filter( sweepThere( $appData, $stays ) ) === sweepThere( $appData, $stays ) && is_file( $sandbox. '/private/templates/page-later.tpl' ) === false
	&& ( $notice['code'] ?? '' ) === 'backups_restore_stale' && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) - count( $stays ) );

// --- What guards the note and the list ----------------------------------------------------------------------------------------------------------------

echo "\nWhat the note names, and what the list takes\n";

$appData	= sweepProject( 'backup-sweep-guards' );
$sandbox	= ninoSandboxDir( $appData );

mkdir( $sandbox. '/private/data/real', 0755 );
mkdir( $sandbox. '/private/data/cache', 0755 );
mkdir( $sandbox. '/outside', 0755 );
symlink( $sandbox. '/outside', $sandbox. '/private/data/linkdir' );

$mock = static fn( string $key, array $data, string $module, array $answers = [], bool $active = true ): array => [ 'key' => $key, 'dir' => '', 'data' => $data, 'answers' => $answers, 'active' => $active, 'problems' => [], 'version' => '1.0.0', 'installed' => '1.0.0', 'module' => $module ];

$appData['./nino/features/all'] = [ 'guards' => $mock( 'guards', [ '/data/real', '/data/linkdir', '/data/cache', '/data/missing' ], '' ) ];
$named		= \Nino\Backup::whole( $appData );

check( 'a folder below data/ that a feature names is in the note where it is there and where it is not there, and not where it is a link or where it is one of the names a backup leaves out', in_array( 'data/real', $named, true ) === true
	&& in_array( 'data/linkdir', $named, true ) === false && in_array( 'data/cache', $named, true ) === false && in_array( 'data/missing', $named, true ) === true );

$entry = static fn( string $file ): array => [ $file, 1, 1, 1, 1, PHP_INT_MAX ];
$none	 = \Nino\Backup::stale( $appData, [ 'data/../templates', 'data/real/' ], [ 'data/../templates/a.tpl' => $entry( '/x' ), 'data/real//b.txt' => $entry( '/y' ) ], [], [] );

check( 'a note that names a folder with two dots in it, or a folder with a slash at its end, gives no file to remove', $none === [] );

$appData['./nino/features/all'] = [
	'hooked'	=> $mock( 'hooked', [ '/data/hooked/deep' ], '\\Nino\\Modules\\Hooked', [ \Nino\Backup::HOOK ] ),
	'called'	=> $mock( 'called', [ '/data/called' ], '\\Nino\\Modules\\Called', [ \Nino\Backup::RESTORE_HOOK ] ),
	'above'		=> $mock( 'above', [ '/data/hooked' ], '' ),
	'below'		=> $mock( 'below', [ '/data/called/sub' ], '' ),
	'free'		=> $mock( 'free', [ '/data/free' ], '' ),
];
$taken	= \Nino\Backup::stale( $appData, [ 'data/hooked', 'data/called/sub', 'data/free' ], [ 'data/hooked/y.txt' => $entry( '/a' ), 'data/called/sub/z.txt' => $entry( '/b' ), 'data/free/f.txt' => $entry( '/c' ) ], [], [] );

check( 'a folder that holds the folder of a feature whose manifest answers a hook, and a folder that lies in it, are not swept either; the folder of a feature that answers none is', array_keys( $taken ) === [ 'data/free/f.txt' ] );

// The manifest decides, not the callbacks that the request registered: the class of 'hooked' has a callback of the backup in this request, and a manifest that answers nothing does not keep its folder;
// a feature that is switched off with a manifest that answers keeps it
$appData['./nino/features/all'] = [
	'hooked'	=> $mock( 'hooked', [ '/data/hooked' ], '\\Nino\\Modules\\Hooked' ),
	'off'			=> $mock( 'off', [ '/data/off' ], '', [ \Nino\Backup::RESTORE_HOOK ], false ),
	'offfree'	=> $mock( 'offfree', [ '/data/offfree' ], '', [], false ),
];
$taken	= \Nino\Backup::stale( $appData, [ 'data/hooked', 'data/off', 'data/offfree' ], [ 'data/hooked/y.txt' => $entry( '/a' ), 'data/off/z.txt' => $entry( '/b' ), 'data/offfree/f.txt' => $entry( '/c' ) ], [], [] );

check( 'the manifest decides: a folder of a feature with a callback in this request and no answer is swept, and so is one of a feature that is switched off and answers none; the folder of one that is switched off and answers stays', array_keys( $taken ) === [ 'data/hooked/y.txt', 'data/offfree/f.txt' ] );
unset( $appData['./nino/features/all'] );

// --- The mark of the snapshot that holds what is removed --------------------------------------------------------------------------------------------

echo "\nThe snapshot is marked before the first file is removed\n";

$appData	= sweepProject( 'backup-sweep-mark' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );

sweepLater( $appData, SWEEP_GONE );
sweepSnapshotsGone( $appData );

// A restore that stops after the first file it removed: the hook of the class throws
\Nino\Backup::$sweeping = static function( string $what, string $name ): void {
	throw new \RuntimeException( 'the request ended after '. $name );
};

try {
	\Nino\Modules\Backups\Admin::restore( $appData, $id );
	$stopped = false;
}
catch( \RuntimeException $stop ) {
	$stopped = true;
}
finally {
	\Nino\Backup::$sweeping = null;
}

$snapshot	= sweepSnapshot( $appData );

check( 'a restore that is ended after the first file it removed leaves the mark beside its snapshot, which holds the file', $stopped === true && $snapshot !== '' && is_file( \Nino\Modules\Backups::dir( $appData ). '/'. $snapshot. '.kept' ) === true
	&& count( array_filter( sweepThere( $appData, SWEEP_GONE ) ) ) === count( SWEEP_GONE ) - 1 );

// Where nothing was removed there is no mark: the one file is in a folder nobody may write to
if( function_exists( 'posix_seteuid' ) === true && posix_geteuid() === 0 && is_array( posix_getpwnam( 'nobody' ) ) === true && ( fileperms( sys_get_temp_dir() ) & 0002 ) !== 0 ) {

	$appData	= sweepProject( 'backup-sweep-nomark' );
	$sandbox	= ninoSandboxDir( $appData );
	$id				= sweepArchive( $appData );
	$nobody		= posix_getpwnam( 'nobody' );

	mkdir( $sandbox. '/private/templates/closed', 0755 );
	file_put_contents( $sandbox. '/private/templates/closed/plain.tpl', 'in a folder that is closed' );

	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $one )
		if( $one->isLink() === false )
			chmod( $one->getPathname(), $one->isDir() === true ? 0777 : 0666 );

	chmod( $sandbox. '/private/templates/closed', 0555 );
	sweepSnapshotsGone( $appData );

	$became		= false;
	$notice		= null;

	try {
		$became = posix_seteuid( (int) $nobody['uid'] );
		$result = $became === true ? \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice ) : [ 0 ];
	}
	finally {
		if( $became === true )
			posix_seteuid( 0 );
	}

	check( 'a restore that could remove no file leaves no mark beside its snapshot, and says which file it left', $became === true && $result === true && is_file( $sandbox. '/private/templates/closed/plain.tpl' ) === true
		&& is_file( \Nino\Modules\Backups::dir( $appData ). '/'. sweepSnapshot( $appData ). '.kept' ) === false && ( $notice['code'] ?? '' ) === 'backups_restore_stale' && ( $notice['removed'] ?? 0 ) === 0 );

	chmod( $sandbox. '/private/templates/closed', 0755 );
}

// --- The snapshots that hold what restores removed are not pushed out by the next ones ---------------------------------------------------------------

echo "\nThe newest snapshots of restores that removed files stay\n";

$appData	= sweepProject( 'backup-sweep-kept-many' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$dir			= \Nino\Modules\Backups::dir( $appData );
$marked		= static fn(): array => array_values( array_filter( glob( $dir. '/pre-restore-*.php' ) ?: [], static fn( string $file ): bool => is_file( substr( $file, 0, -4 ). '.kept' ) ) );

// Fewer daily archives are kept than three: three snapshots stay, the two older are gone with their marks
$appData['/nino/admin/backups-daily'] = 2;

for( $round = 0; $round < 4; $round++ ) {
	sweepLater( $appData, [ 'private/assets/later-'. $round. '.css' => 'later' ] );
	\Nino\Modules\Backups\Admin::restore( $appData, $id );
}

check( 'after four restores that each removed a file, the newest three snapshots stay, each with its mark, and the oldest is gone with its mark', count( $marked() ) === 3 && count( glob( $dir. '/pre-restore-*.php' ) ?: [] ) === 3 && count( glob( $dir. '/pre-restore-*.kept' ) ?: [] ) === 3
	&& ( sweepRead( $appData, basename( (string) ( $marked()[0] ?? '' ), '.php' ) )['assets/later-3.css'] ?? null ) === null );

// More daily archives are kept than three: that many stay
$appData['/nino/admin/backups-daily'] = 5;

for( $round = 4; $round < 6; $round++ ) {
	sweepLater( $appData, [ 'private/assets/later-'. $round. '.css' => 'later' ] );
	\Nino\Modules\Backups\Admin::restore( $appData, $id );
}

check( '...and as many as daily archives are kept where that is more than three: five after two more', count( $marked() ) === 5 && count( glob( $dir. '/pre-restore-*.kept' ) ?: [] ) === 5 );

// --- A file that is left where the notice is another one ------------------------------------------------------------------------------------------

echo "\nThe files that were left, beside the notice of another version\n";

$appData	= sweepProject( 'backup-sweep-beside' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$archive	= sweepRead( $appData, $id );
$other		= date( 'Y-m-d' ). '-000008';

sweepWrite( $appData, $other, array_merge( $archive, [ 'nino.php' => sweepStampOf( [ 'nino' => '0.9.1' ] + sweepStamp( $archive ) ) ] ) );
sweepLater( $appData, SWEEP_GONE );
$appData['./called/mode']	= 'run';
$appData['./called/run']	= static function() use ( $sandbox ): void {
	file_put_contents( $sandbox. '/private/templates/page-later.tpl', 'written while the restore went on, which is longer than the file that the snapshot holds' );
};
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $other, $notice );
unset( $appData['./called/mode'], $appData['./called/run'] );

check( 'the notice of another version stays where files were left, and the names of the files that were left are said beside it', $result === true && ( $notice['code'] ?? '' ) === 'backups_restored_other_version'
	&& str_contains( (string) ( $notice['kept'] ?? '' ), 'templates/page-later.tpl' ) === true && ( $notice['removed'] ?? 0 ) === count( SWEEP_GONE ) - 1 && ( $notice['snapshot'] ?? '' ) === sweepSnapshot( $appData ) );

// --- A folder above the folder of a feature is a link ------------------------------------------------------------------------------------------

echo "\nA folder above the folder of a feature that is a link\n";

$appData	= sweepProject( 'backup-sweep-nest' );
$sandbox	= ninoSandboxDir( $appData );

mkdir( $sandbox. '/outside/nest/deep', 0755, true );
file_put_contents( $sandbox. '/outside/nest/deep/old.txt', 'archived' );
symlink( $sandbox. '/outside/nest', $sandbox. '/private/data/nest' );

$id				= sweepArchive( $appData );
$stamp		= sweepStamp( sweepRead( $appData, $id ) );

sweepLater( $appData, [ 'private/data/nest/deep/later.txt' => 'later, below a folder that is a link', 'private/assets/later.css' => 'later' ] );
sweepSnapshotsGone( $appData );
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'where the folder above the folder of a feature is a link, nothing is removed below it: the file stays, the notice names it, and the other trees are swept', in_array( 'data/nest/deep', (array) $stamp['whole'], true ) === true && $result === true
	&& is_file( $sandbox. '/outside/nest/deep/later.txt' ) === true && is_file( $sandbox. '/private/assets/later.css' ) === false && str_contains( (string) ( $notice['kept'] ?? $notice['params'][0] ?? '' ), 'data/nest/deep/later.txt' ) === true );

// --- A restore that is not clean: a callback that took a file out and failed, and a database that another process holds ----------------------------------

echo "\nA restore that left something out removes nothing\n";

$appData	= sweepProject( 'backup-sweep-took' );
$sandbox	= ninoSandboxDir( $appData );

// A feature hands a file over and another takes it out of the staging in its callback of the restore, and then fails
file_put_contents( $sandbox. '/private/data/hooked/handed.bin', 'handed over' );
$appData['./hooked/hand']	= [ 'hooked/handed.bin' => 'handed over' ];
$id				= sweepArchive( $appData );
unset( $appData['./hooked/hand'] );

sweepLater( $appData, SWEEP_GONE );
$appData['./called/mode'] = 'took';
$appData['./called/took']	= 'data/hooked/handed.bin';
sweepSnapshotsGone( $appData );
ninoWarnings();
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id );
ninoWarnings();
unset( $appData['./called/mode'], $appData['./called/took'] );

check( 'a restore whose callback took a file out of the staging and failed is done in part: the file is named, nothing that was made after the archive is removed', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_callback'
	&& ( $result[4]['taken'] ?? [] ) === [ 'data/hooked/handed.bin' ] && array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) );

if( extension_loaded( 'pdo_sqlite' ) === true && is_readable( '/proc/locks' ) === true ) {

	$appData	= sweepProject( 'backup-sweep-inuse' );
	$sandbox	= ninoSandboxDir( $appData );
	$base		= $sandbox. '/private/data/hooked/db.sqlite';

	mkdir( dirname( $base ), 0755, true );
	$made		= new PDO( 'sqlite:'. $base, null, null, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ] );
	$made->exec( 'CREATE TABLE t ( v TEXT )' );
	$made		= null;

	// The feature hands a copy of its database over, which a restore puts back where nobody holds the live file
	$appData['./hooked/hand']	= [ 'hooked/db.sqlite' => (string) file_get_contents( $base ) ];
	$id				= sweepArchive( $appData );
	unset( $appData['./hooked/hand'] );

	sweepLater( $appData, SWEEP_GONE );

	$ready		= $sandbox. '/ready.signal';
	$release	= $sandbox. '/release.signal';
	$holder		= $sandbox. '/holder.php';

	// Another process with a transaction on the live database: its lock is the one the restore looks for
	file_put_contents( $holder, '<?php [ , $file, $ready, $release ] = $argv; $pdo = new PDO( "sqlite:". $file ); $pdo->exec( "BEGIN IMMEDIATE" ); $pdo->exec( "INSERT INTO t ( v ) VALUES ( \'x\' )" ); file_put_contents( $ready, "1" ); $until = microtime( true ) + 60; while( is_file( $release ) === false && microtime( true ) < $until ) usleep( 5000 );' );
	$process	= proc_open( [ PHP_BINARY, $holder, $base, $ready, $release ], [ 1 => [ 'file', '/dev/null', 'w' ] ], $pipes );
	$until		= microtime( true ) + 20;

	while( is_file( $ready ) === false && microtime( true ) < $until )
		usleep( 5000 );

	sweepSnapshotsGone( $appData );
	ninoWarnings();
	$result		= is_file( $ready ) === true ? \Nino\Modules\Backups\Admin::restore( $appData, $id ) : [ 0 ];
	ninoWarnings();
	touch( $release );
	proc_close( $process );

	check( 'a restore that left a database as it is because another process holds it is done in part, and nothing that was made after the archive is removed', is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_restore_inuse'
		&& array_filter( sweepThere( $appData, SWEEP_GONE ) ) === sweepThere( $appData, SWEEP_GONE ) );
}
else
	echo "  skip - a database that another process holds needs sqlite and the list of the locks of the system\n";

// --- Under open_basedir ---------------------------------------------------------------------------------------------------------------------------

echo "\nUnder open_basedir\n";

$appData	= sweepProject( 'backup-sweep-basedir' );
$sandbox	= ninoSandboxDir( $appData );
$id				= sweepArchive( $appData );
$child		= $sandbox. '/basedir-child.php';

// The child reads the project the parent made and restores it, with the handler of the kernel: every call on a path outside the folders that open_basedir allows that is not silent is a warning, which ends the request
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
$appData = ninoSandbox( 'sweep-open-basedir' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/error/display' => true, '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ] ] );
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep', '\\Nino\\Modules\\Hooked', '\\Nino\\Modules\\Called' ];
\Nino\Modules::callModules( $appData, 'init' );
ninoUser( $appData, 'dev@example.com' );
mkdir( $sandbox. '/private/templates', 0755, true );
mkdir( $sandbox. '/private/data/sweep', 0755, true );
file_put_contents( $sandbox. '/private/templates/page-home.tpl', 'home' );
file_put_contents( $sandbox. '/private/data/sweep/old.txt', 'old' );
$id = \Nino\Modules\Backups::now( $appData );
file_put_contents( $sandbox. '/private/templates/page-later.tpl', 'later' );
file_put_contents( $sandbox. '/private/data/sweep/later.txt', 'later' );
file_put_contents( $sandbox. '/private/templates/page-home.tpl', 'changed' );
mkdir( $sandbox. '/private/assets/swapped', 0755, true );
file_put_contents( $sandbox. '/private/assets/swapped/x.css', 'later' );
$appData['./called/mode'] = 'run';
$appData['./called/run']	= static function() use ( $sandbox ): void {
	rename( $sandbox. '/private/assets/swapped', $sandbox. '/private/assets/swapped-moved' );
	// symlink() itself is a warning under open_basedir for a target outside the folders it allows
	exec( 'ln -s /usr '. escapeshellarg( $sandbox. '/private/assets/swapped' ) );
};
$second = time();
while( time() === $second )
	usleep( 20000 );
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$notice = null;
$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
echo "\nRESULT ". json_encode( [ $result, $notice, file_get_contents( $sandbox. '/private/templates/page-home.tpl' ), is_file( $sandbox. '/private/templates/page-later.tpl' ), is_file( $sandbox. '/private/data/sweep/later.txt' ), is_file( $sandbox. '/private/assets/swapped-moved/x.css' ) ] ). "\n";
PHP );

$out		= [];
$before	= glob( sys_get_temp_dir(). '/nino-sweep-open-basedir-smoke-*' ) ?: [];
exec( escapeshellarg( PHP_BINARY ). ' -d '. escapeshellarg( 'open_basedir='. dirname( __DIR__ ). ':'. sys_get_temp_dir() ). ' '. escapeshellarg( $child ). ' '. escapeshellarg( dirname( __DIR__ ) ). ' '. escapeshellarg( NINO_FEATURES_DIR ). ' 2>&1', $out );
$said = implode( "\n", $out );
preg_match( '/^RESULT (.*)$/m', $said, $found );
$ran	= isset( $found[1] ) === true ? (array) json_decode( $found[1], true ) : [];

// The sandbox of the child holds a link to /usr, which its own removal does not get through: this process takes the link away and the folder with it
// Exactly the folder the process says it made, and only where it is one of its name in the temporary directory
if( preg_match( '/^SANDBOX (.*)$/m', $said, $made ) === 1 && preg_match( '#^'. preg_quote( sys_get_temp_dir(), '#' ). '/nino-sweep-open-basedir-smoke-[0-9a-f]+$#D', $made[1] ) === 1 ) {
	@unlink( $made[1]. '/private/assets/swapped' );
	\Nino\Filesystem::removeDir( $made[1] );
}

check( 'the sandbox of the process under open_basedir is gone when the suite goes on: the folders of its name are the ones there were before', ( glob( sys_get_temp_dir(). '/nino-sweep-open-basedir-smoke-*' ) ?: [] ) === $before && isset( $made[1] ) === true );

check( 'under open_basedir, with the handler of the kernel, a restore removes the files made after the archive: no warning ends the request, and the archive\'s own file is its own', ( $ran[0] ?? null ) === true
	&& ( $ran[1]['code'] ?? '' ) === 'backups_restore_removed' && ( $ran[1]['removed'] ?? 0 ) === 2 && ( $ran[2] ?? '' ) === 'home' && ( $ran[3] ?? true ) === false && ( $ran[4] ?? true ) === false );
check( '...and a folder that became a link to a place outside the allowed folders after the snapshot is not looked into: the restore is done, the file that lies behind the folder\'s new name is not touched', ( $ran[5] ?? false ) === true );

// --- A link out of the project, with and without open_basedir -------------------------------------------------------------------------------------

echo "\nA link out of the project\n";

$appData	= sweepProject( 'backup-sweep-link' );
$sandbox	= ninoSandboxDir( $appData );
$child		= $sandbox. '/link-child.php';
$sweepHome	= $sandbox;

// The child makes a project with a link to a folder and one to a file that lie outside it, in the trees of the pictures, the templates, the assets and the data of a feature, backs
// it up and restores the archive, with the handler of the kernel: under open_basedir every call on such a link that is not silent is a warning, which ends the request. It says
// what the archive holds and what the restore did
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
$appData = ninoSandbox( 'sweep-link' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/error/display' => true, '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ] ] );
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep', '\\Nino\\Modules\\Hooked', '\\Nino\\Modules\\Called' ];
\Nino\Modules::callModules( $appData, 'init' );
ninoUser( $appData, 'dev@example.com' );
foreach( [ 'private/templates' => 'page-home.tpl', 'private/assets' => 'a.css', 'public/images' => 'a.png', 'private/data/sweep' => 'old.txt', 'private/data/sweep/deeper' => 'deep.txt' ] as $folder => $file ) {
	mkdir( $sandbox. '/'. $folder, 0755, true );
	file_put_contents( $sandbox. '/'. $folder. '/'. $file, 'archived' );
	// symlink() itself is a warning under open_basedir for a target outside the folders it allows
	exec( 'ln -s '. escapeshellarg( $argv[4]. '/folder' ). ' '. escapeshellarg( $sandbox. '/'. $folder. '/out-folder' ) );
	exec( 'ln -s '. escapeshellarg( $argv[4]. '/file.txt' ). ' '. escapeshellarg( $sandbox. '/'. $folder. '/out-file.txt' ) );
}
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$id = \Nino\Modules\Backups::now( $appData );
$names = [];
if( is_string( $id ) === true ) {
	$into = $sandbox. '/read';
	mkdir( $into, 0755, true );
	file_put_contents( $into. '.tar.gz', (string) ninoUnsealed( (string) file_get_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) );
	\Nino\Backup::unpack( $into. '.tar.gz', $into );
	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $into, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file )
		$names[] = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $into ) + 1 ) );
	sort( $names );
	echo "\nBACKUP ". json_encode( $names ). "\n";
	file_put_contents( $sandbox. '/public/images/later.png', 'later' );
	file_put_contents( $sandbox. '/private/data/sweep/later.txt', 'later' );
	$second = time();
	while( time() === $second )
		usleep( 20000 );
	$notice = null;
	$result = \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
	echo "\nRESULT ". json_encode( [ $result, $notice['code'] ?? null, $notice['removed'] ?? null, is_file( $sandbox. '/public/images/later.png' ), is_file( $sandbox. '/private/data/sweep/later.txt' ), is_file( $sandbox. '/public/images/a.png' ) ] ). "\n";
}
PHP );

$ran = [];

foreach( [ 'with' => true, 'without' => false ] as $which => $basedir ) {

	$ran[$which] = sweepChild( $child, 'both', $basedir );
	$ran[$which]['names'] = isset( $ran[$which]['BACKUP'] ) === true ? (array) $ran[$which]['BACKUP'] : null;

	check( 'the sandbox of the process '. $which. ' open_basedir is gone when the suite goes on: the folders of its name are the ones there were before', $ran[$which]['gone'] === true );
	check( '...and what the links point to is as it was', $ran[$which]['outside'] === true );
}

$names = (array) ( $ran['without']['names'] ?? [] );

check( 'without open_basedir the archive holds the files of every tree and no link', in_array( 'images/a.png', $names, true ) === true && in_array( 'templates/page-home.tpl', $names, true ) === true && in_array( 'assets/a.css', $names, true ) === true
	&& in_array( 'data/sweep/old.txt', $names, true ) === true && in_array( 'data/sweep/deeper/deep.txt', $names, true ) === true
	&& array_filter( $names, static fn( string $name ): bool => str_contains( $name, 'out-' ) === true ) === [] );
check( 'under open_basedir, with the handler of the kernel, a backup of a project with a link to a folder and to a file that lie outside it is made: no warning ends the request, and the archive holds what it holds without open_basedir', $names !== [] && ( $ran['with']['names'] ?? null ) === $names );
check( '...and the restore of that archive is done: it removes the files made after it in the pictures and in the data of the feature, as without open_basedir, and puts nothing of the links back',
	( $ran['with']['RESULT'][0] ?? null ) === true && ( $ran['with']['RESULT'][1] ?? null ) === ( $ran['without']['RESULT'][1] ?? 'none' ) && ( $ran['with']['RESULT'][2] ?? null ) === ( $ran['without']['RESULT'][2] ?? 'none' ) && ( $ran['with']['RESULT'][2] ?? 0 ) === 2
	&& ( $ran['with']['RESULT'][3] ?? true ) === false && ( $ran['with']['RESULT'][4] ?? true ) === false && ( $ran['with']['RESULT'][5] ?? false ) === true );
check( '...and without open_basedir the restore does the same', ( $ran['without']['RESULT'][0] ?? null ) === true && ( $ran['without']['RESULT'][2] ?? 0 ) === 2 && ( $ran['without']['RESULT'][3] ?? true ) === false && ( $ran['without']['RESULT'][4] ?? true ) === false );


// --- What the check for a link out says of a name that holds its words ----------------------------------------------------------------------------

echo "\nA path that holds the words of the refusal\n";

$appData	= sweepProject( 'backup-sweep-words' );
$sandbox	= ninoSandboxDir( $appData );

file_put_contents( $sandbox. '/private/not-a-folder', 'file' );
symlink( 'loop-b', $sandbox. '/private/loop-a' );
symlink( 'loop-a', $sandbox. '/private/loop-b' );

// lstat() of a name below links that lead round in a circle fails for a reason that php says in a warning with the path in it: a path that says "open_basedir restriction in effect" is no refusal of open_basedir
$said = $sandbox. '/private/loop-a/open_basedir restriction in effect. File(x';

// Under the handler of the kernel, which lets a warning that is silenced fall through to php as it does in a request; the handler of the harness keeps it away from error_get_last()
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$refused	= \Nino\Backup::refused( $said );
$linked		= \Nino\Backup::linked( $said );
$warned		= (string) ( error_get_last()['message'] ?? '' );
restore_error_handler();

check( 'the name is one that lstat() fails on with a warning that holds the words', str_contains( $warned, 'open_basedir restriction in effect' ) === true && str_starts_with( $warned, 'lstat(): Lstat failed' ) === true );
check( 'a name that cannot be asked for and whose path holds the words of the refusal of open_basedir is no link', $linked === false && $refused === false );
check( '...nor is one that is gone, and a file is none', \Nino\Backup::linked( $sandbox. '/private/gone' ) === false && \Nino\Backup::linked( $sandbox. '/private/not-a-folder' ) === false );

// --- A link out as a tree, a folder of a feature, a file of a feature -------------------------------------------------------------------------------

echo "\nA link out of the project as the root of a tree or of the data of a feature\n";

/** Takes away every link of a sandbox a child made, so that the removal of the folder never gets to a place outside it */
function sweepLinksOff( string $folder ): void {

	foreach( scandir( $folder ) ?: [] as $entry ) {

		if( $entry === '.' || $entry === '..' )
			continue;

		if( is_link( $folder. '/'. $entry ) === true )
			@unlink( $folder. '/'. $entry );
		elseif( is_dir( $folder. '/'. $entry ) === true )
			sweepLinksOff( $folder. '/'. $entry );
	}
}

/**
 *	Runs a script of a child with the handler of the kernel and takes its sandbox away. The child's temporary folder is one in the sandbox of this process, and what its links point to is
 *	another folder of that sandbox, outside the folders open_basedir allows: a follow of a link writes there and nowhere else, whatever machine the suite runs on
 *
 *	@param		string		$script				The script of the child
 *	@param		string		$mode					What the script is asked to make
 *	@param		bool			$basedir			Whether the child runs under open_basedir
 *
 *	@return 	array											What the child said by its keys (MADE, WHOLE, BACKUP, RESULT), 'gone' whether its sandbox is gone, 'outside' whether the folder its links point to is as it was
 */
function sweepChild( string $script, string $mode, bool $basedir = true ): array {

	static $count = 0;

	global $sweepHome;

	$home			= $sweepHome. '/child-'. ++$count;
	$outside	= $home. '/outside';
	$temp			= $home. '/tmp';

	mkdir( $outside. '/folder', 0755, true );
	mkdir( $temp, 0755, true );
	file_put_contents( $outside. '/file.txt', 'outside' );

	$out		= [];
	$flags	= $basedir === true ? ' -d '. escapeshellarg( 'open_basedir='. dirname( __DIR__ ). ':'. $temp ) : '';
	exec( 'TMPDIR='. escapeshellarg( $temp ). ' '. escapeshellarg( PHP_BINARY ). $flags. ' '. escapeshellarg( $script ). ' '. escapeshellarg( dirname( __DIR__ ) ). ' '. escapeshellarg( NINO_FEATURES_DIR ). ' '. escapeshellarg( $mode ). ' '. escapeshellarg( $outside ). ' 2>&1', $out );
	$said		= implode( "\n", $out );
	$lines	= [];

	if( preg_match_all( '/^(MADE|WHOLE|BACKUP|RESULT) (.*)$/m', $said, $found, PREG_SET_ORDER ) > 0 )
		foreach( $found as $line )
			$lines[$line[1]] = json_decode( $line[2], true );

	if( preg_match( '/^SANDBOX (.*)$/m', $said, $made ) === 1 && preg_match( '#^'. preg_quote( $temp, '#' ). '/nino-sweep-link-smoke-[0-9a-f]+$#D', $made[1] ) === 1 ) {
		sweepLinksOff( $made[1] );
		\Nino\Filesystem::removeDir( $made[1] );
	}

	$lines['gone']		= ( glob( $temp. '/*' ) ?: [] ) === [] && isset( $made[1] ) === true;
	$lines['outside']	= ( glob( $outside. '/folder/*' ) ?: [] ) === [] && ( glob( $outside. '/*' ) ?: [] ) === [ $outside. '/file.txt', $outside. '/folder' ] && file_get_contents( $outside. '/file.txt' ) === 'outside';
	$lines['said']		= $said;

	return $lines;
}

$appData	= sweepProject( 'backup-sweep-link-roots' );
$sandbox	= ninoSandboxDir( $appData );
$child		= $sandbox. '/roots-child.php';

// Every link points into the folder the parent made for it (see sweepChild()). The folder of the assets holds a file that is archived and one that is made after the archive
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
$what = $argv[3];
$appData = ninoSandbox( 'sweep-link' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/error/display' => true, '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ] ] );
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep', '\\Nino\\Modules\\Hooked', '\\Nino\\Modules\\Called' ];
\Nino\Modules::callModules( $appData, 'init' );
ninoUser( $appData, 'dev@example.com' );
mkdir( $sandbox. '/private/assets', 0755, true );
file_put_contents( $sandbox. '/private/assets/a.css', 'archived' );
mkdir( $sandbox. '/private/data', 0755, true );
if( $what === 'images' )
	exec( 'ln -s '. escapeshellarg( $argv[4]. '/folder' ). ' '. escapeshellarg( $sandbox. '/public/images' ) );
else {
	mkdir( $sandbox. '/public/images', 0755, true );
	file_put_contents( $sandbox. '/public/images/a.png', 'archived' );
}
if( $what === 'folder' )
	exec( 'ln -s '. escapeshellarg( $argv[4]. '/folder' ). ' '. escapeshellarg( $sandbox. '/private/data/sweep' ) );
if( $what === 'file' )
	exec( 'ln -s '. escapeshellarg( $argv[4]. '/file.txt' ). ' '. escapeshellarg( $sandbox. '/private/data/sweep-one.php' ) );
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$id = \Nino\Modules\Backups::now( $appData );
echo "\nMADE ". json_encode( is_string( $id ) === true ) . "\n";
echo "\nWHOLE ". json_encode( \Nino\Backup::whole( $appData ) ). "\n";
file_put_contents( $sandbox. '/private/assets/later.css', 'later' );
$second = time();
while( time() === $second )
	usleep( 20000 );
$notice = null;
$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
echo "\nRESULT ". json_encode( [ $result, $notice['removed'] ?? null, is_file( $sandbox. '/private/assets/later.css' ), is_file( $sandbox. '/private/assets/a.css' ) ] ). "\n";
PHP );

foreach( [ 'images' => 'images', 'folder' => 'data/sweep', 'file' => 'data/sweep-one.php' ] as $mode => $name ) {

	$ran = sweepChild( $child, $mode );

	check( 'under open_basedir, with the handler of the kernel, a backup is made where '. ( $mode === 'images' ? 'the folder of the pictures' : ( $mode === 'folder' ? 'the folder a feature owns' : 'the file a feature owns' ) ). ' is a link to a place outside the allowed folders', ( $ran['MADE'] ?? null ) === true );
	check( '...the tree or the name is not one the archive holds whole, and every other is', is_array( $ran['WHOLE'] ?? null ) === true && in_array( $name, $ran['WHOLE'], true ) === false && in_array( 'assets', $ran['WHOLE'], true ) === true && in_array( $mode === 'images' ? 'data/sweep' : 'images', $ran['WHOLE'], true ) === true );
	check( '...and the restore is done: the file made after the archive is removed from the tree that is whole, and the archive\'s own file is its own', ( $ran['RESULT'][0] ?? null ) === true && ( $ran['RESULT'][1] ?? null ) === 1 && ( $ran['RESULT'][2] ?? true ) === false && ( $ran['RESULT'][3] ?? false ) === true );
	check( '...and the sandbox of the process is gone, and what the links point to is as it was', $ran['gone'] === true && $ran['outside'] === true );
}

// --- A restore where the project has a link out in place of what the archive holds -------------------------------------------------------------------

echo "\nA restore over a link out of the project\n";

$appData	= sweepProject( 'backup-sweep-link-over' );
$sandbox	= ninoSandboxDir( $appData );
$child		= $sandbox. '/over-child.php';

// A folder of the assets and a file of the pictures that the archive holds are a link to a place outside the allowed folders when the restore runs, and so are a folder and a file of the data of a feature.
// A file of the assets that is no link is changed and has to come back
file_put_contents( $child, <<<'PHP'
<?php
declare(strict_types=1);
define( 'NINO_FEATURES_DIR', $argv[2] );
require $argv[1]. '/tests/harness.php';
$appData = ninoSandbox( 'sweep-link' );
$sandbox = ninoSandboxDir( $appData );
echo "\nSANDBOX ". $sandbox. "\n";
mkdir( $sandbox. '/private', 0755, true );
mkdir( $sandbox. '/public', 0755, true );
\Nino\Filesystem::putFileContent( $appData, '/config.php', [ '/nino/error/display' => true, '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ] ] );
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep', '\\Nino\\Modules\\Hooked', '\\Nino\\Modules\\Called' ];
\Nino\Modules::callModules( $appData, 'init' );
ninoUser( $appData, 'dev@example.com' );
mkdir( $sandbox. '/private/assets/sub', 0755, true );
mkdir( $sandbox. '/public/images', 0755, true );
mkdir( $sandbox. '/private/data/sweep/d', 0755, true );
file_put_contents( $sandbox. '/private/assets/sub/a.css', 'archived' );
file_put_contents( $sandbox. '/private/assets/b.css', 'archived' );
file_put_contents( $sandbox. '/public/images/a.png', 'archived' );
file_put_contents( $sandbox. '/private/data/sweep/d/o.txt', 'archived' );
$id = \Nino\Modules\Backups::now( $appData );
echo "\nMADE ". json_encode( is_string( $id ) === true ) . "\n";
file_put_contents( $sandbox. '/private/assets/b.css', 'changed' );
rename( $sandbox. '/private/assets/sub', $sandbox. '/private/assets/sub-moved' );
exec( 'ln -s '. escapeshellarg( $argv[4]. '/folder' ). ' '. escapeshellarg( $sandbox. '/private/assets/sub' ) );
unlink( $sandbox. '/public/images/a.png' );
exec( 'ln -s '. escapeshellarg( $argv[4]. '/file.txt' ). ' '. escapeshellarg( $sandbox. '/public/images/a.png' ) );
rename( $sandbox. '/private/data/sweep/d', $sandbox. '/private/data/sweep/d-moved' );
exec( 'ln -s '. escapeshellarg( $argv[4]. '/folder' ). ' '. escapeshellarg( $sandbox. '/private/data/sweep/d' ) );
$second = time();
while( time() === $second )
	usleep( 20000 );
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );
$notice = null;
$result = \Nino\Modules\Backups\Admin::restore( $appData, (string) $id, $notice );
echo "\nRESULT ". json_encode( [ $result[2] ?? $result, $result[4]['cut'] ?? null, file_get_contents( $sandbox. '/private/assets/b.css' ) ] ). "\n";
PHP );

$ran = sweepChild( $child, 'over' );
$cut = (array) ( $ran['RESULT'][1] ?? [] );
sort( $cut );

check( 'under open_basedir, with the handler of the kernel, a restore where a folder and a file the archive holds are a link out of the allowed folders is done: it answers that a part of it is not put back, and names what', ( $ran['MADE'] ?? null ) === true
	&& ( $ran['RESULT'][0] ?? null ) === 'backups_restore_partial' && $cut === [ 'assets/sub/a.css', 'data', 'images/a.png' ] );
check( '...and the file that is no link is put back', ( $ran['RESULT'][2] ?? null ) === 'archived' );
check( '...and the sandbox of the process is gone, and what the links point to is as it was', $ran['gone'] === true && $ran['outside'] === true );


ninoDone( $appData );
