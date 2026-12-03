<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-gzip-smoke.php		Dependency-free smoke test for the end of the compressed archive: a gzip that lacks any of its last 1 to 16 bytes, or a byte of its
 *											stream, is a write that failed - the backup ends with the code of a write, no archive is made and no file is left in the
 *											folder of the archives or of the packing - and a gzip that is whole is a backup that is made and restores.
 *											Runs against isolated sandbox directories, never touches the real project data.
 *
 *	Usage: php tests/backup-gzip-smoke.php
 */

require __DIR__. '/harness.php';

register_shutdown_function( static function(): void {
	foreach( (array) ( $GLOBALS['gzipSandboxes'] ?? [] ) as $folder )
		\Nino\Filesystem::removeDir( (string) $folder );
});

/** A project with a few files */
function gzipProject( string $name ): array {

	$appData = ninoSandbox( $name );
	$sandbox = ninoSandboxDir( $appData );

	$GLOBALS['gzipSandboxes'][] = $sandbox;

	mkdir( $sandbox. '/private/assets', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	ninoUser( $appData, 'dev@example.com' );
	\Nino\Modules::callModules( $appData, 'init' );

	file_put_contents( $sandbox. '/private/assets/a.css', 'archived' );
	file_put_contents( $sandbox. '/private/assets/noise.bin', random_bytes( 20000 ) );

	return $appData;
}

/** The archives that lie in the folder of the archives and what the runs of this project leave in the temporary directory (the mark is the one tempFile() puts in the name): the names */
function gzipLeft( array &$appData ): array {

	$mark		= ( new ReflectionMethod( \Nino\Backup::class, '_tempId' ) )->invokeArgs( null, [ &$appData ] );
	$names	= array_merge( glob( \Nino\Modules\Backups::dir( $appData ). '/{[0-9],pre-restore-}*.php', GLOB_BRACE ) ?: [], glob( sys_get_temp_dir(). '/nino{backup,restore,snapshot}-'. $mark. '-*', GLOB_BRACE ) ?: [] );

	sort( $names );

	return $names;
}

echo "\nA gzip that ends short is a write that failed\n";

$appData	= gzipProject( 'backup-gzip' );
$sandbox	= ninoSandboxDir( $appData );
$damages	= [];

foreach( range( 1, 16 ) as $cut )
	$damages[ 'its last '. $cut. ' byte'. ( $cut === 1 ? '' : 's' ). ' cut' ] = static function( string $gz ) use ( $cut ): void { $bytes = (string) file_get_contents( $gz ); file_put_contents( $gz, substr( $bytes, 0, strlen( $bytes ) - $cut ) ); };

$damages['a byte from the middle of the stream cut'] = static function( string $gz ): void { $bytes = (string) file_get_contents( $gz ); $at = intdiv( strlen( $bytes ), 2 ); file_put_contents( $gz, substr( $bytes, 0, $at ). substr( $bytes, $at + 1 ) ); };
$damages['a byte of the middle of the stream changed']	= static function( string $gz ): void { $bytes = (string) file_get_contents( $gz ); $at = intdiv( strlen( $bytes ), 2 ); $bytes[$at] = chr( ord( $bytes[$at] ) ^ 0xFF ); file_put_contents( $gz, $bytes ); };
$damages['the trailer changed, the length kept']				= static function( string $gz ): void { $bytes = (string) file_get_contents( $gz ); $bytes[strlen( $bytes ) - 8] = chr( ord( $bytes[strlen( $bytes ) - 8] ) ^ 0x01 ); file_put_contents( $gz, $bytes ); };
$damages['only a header, no stream and no trailer']			= static function( string $gz ): void { file_put_contents( $gz, substr( (string) file_get_contents( $gz ), 0, 10 ) ); };

foreach( $damages as $label => $damage ) {

	$seen		= null;
	$before	= gzipLeft( $appData );

	\Nino\Backup::$packing = static function( string $phase, int $try, string $path = '' ) use ( $damage, &$seen ): void {

		if( $phase === 'compressed' && $seen === null ) {
			$seen = $path;
			$damage( $path );
		}
	};

	ninoWarnings();
	$result	= \Nino\Modules\Backups::now( $appData );
	ninoWarnings();
	\Nino\Backup::$packing = null;

	check( 'a backup whose gzip has '. $label. ' ends with the code of a write: no archive is made and no file is left', $seen !== null && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write'
		&& gzipLeft( $appData ) === $before && is_file( (string) $seen ) === false );

	// Each case is measured against what lies there when it starts, whatever the one before left
	foreach( array_diff( gzipLeft( $appData ), $before ) as $left )
		@unlink( $left );
}

echo "\nA gzip that is whole is a backup\n";

$result	= \Nino\Modules\Backups::now( $appData );
$plain	= is_string( $result ) === true ? ninoUnsealed( (string) file_get_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $result. '.php' ), (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) : false;

check( 'the same project is backed up when the gzip is whole, and the archive is a gzip of one stream that unpacks', is_string( $result ) === true && is_string( $plain ) === true
	&& file_put_contents( $sandbox. '/whole.tar.gz', $plain ) > 0 && \Nino\Backup::gzipOnly( $sandbox. '/whole.tar.gz' ) === true && \Nino\Backup::unpack( $sandbox. '/whole.tar.gz', $sandbox. '/whole' ) === null
	&& is_file( $sandbox. '/whole/assets/a.css' ) === true && file_get_contents( $sandbox. '/whole/assets/a.css' ) === 'archived' );

echo "\nThe safety snapshot of a restore\n";

$id	= (string) $result;

foreach( [ 1, 9, 16 ] as $cut ) {

	file_put_contents( $sandbox. '/private/assets/a.css', 'LIVE' );
	file_put_contents( $sandbox. '/private/assets/later.css', 'made after the archive' );

	foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $file )
		unlink( $file );

	$seen		= 0;
	$before	= gzipLeft( $appData );

	\Nino\Backup::$packing = static function( string $phase, int $try, string $path = '' ) use ( $cut, &$seen ): void {

		if( $phase === 'compressed' && ++$seen === 1 ) {
			$bytes = (string) file_get_contents( $path );
			file_put_contents( $path, substr( $bytes, 0, strlen( $bytes ) - $cut ) );
		}
	};

	ninoWarnings();
	$notice	= null;
	$answer	= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
	ninoWarnings();
	\Nino\Backup::$packing = null;

	check( 'a restore whose safety snapshot has its last '. $cut. ' byte(s) cut is refused with the code of a write before it touches anything: the files stay as they lie and no snapshot is made',
		$seen === 1 && is_array( $answer ) === true && ( $answer[2] ?? '' ) === 'backups_write' && file_get_contents( $sandbox. '/private/assets/a.css' ) === 'LIVE'
		&& file_get_contents( $sandbox. '/private/assets/later.css' ) === 'made after the archive' && ( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] ) === [] && gzipLeft( $appData ) === $before );
}

// A tar of no entries and of one piece: the empty file is the smallest the trailer is read from (18 bytes at the least)
$tar = $sandbox. '/empty.tar';
file_put_contents( $tar, '' );
$gz	= new ReflectionMethod( \Nino\Backup::class, '_gzip' );
$gz->invoke( null, $tar, $tar. '.gz' );

check( 'an empty tar is compressed into a gzip that is whole', is_file( $tar. '.gz' ) === true && filesize( $tar. '.gz' ) >= 18 && gzdecode( (string) file_get_contents( $tar. '.gz' ) ) === '' );

ninoDone( $appData );
