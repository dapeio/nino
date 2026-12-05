<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	backup-names-smoke.php	Dependency-free smoke test for the files whose names the archive cannot carry: the rule of \Nino\Backup::carries() is
 *											the rule of PharData itself (every name of a table and of a seeded draw is made into a tar entry and read back); a file
 *											of such a name is left out of a backup and of the safety snapshot of a restore, named in the stamp byte for byte, in
 *											the answer of the panel as printable text and in one line of the log, and the backup is made; a file that is carried
 *											stays in the archive (umlauts, spaces, a name of 100 bytes, a path of 256); a write that fails ends the run with the
 *											code of a write and names no file; a restore leaves the files it was told of where they lie, in the panel and on the
 *											recovery page, whatever lies below a folder of such a name, and takes nothing of them away. Runs against isolated
 *											sandbox directories, never touches the real project data.
 *
 *	Usage: php tests/backup-names-smoke.php
 */

// Before the kernel loads: the autoloader and Features::dir() read the same constant
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/backup-sweep' );

require __DIR__. '/harness.php';

// The files a test makes a moment before it restores are older than the list the restore makes: the second of the list is one that no file has reached
\Nino\Backup::$second = PHP_INT_MAX;

register_shutdown_function( static function(): void {
	foreach( (array) ( $GLOBALS['namesSandboxes'] ?? [] ) as $folder )
		\Nino\Filesystem::removeDir( (string) $folder );
});

/** The files a project has when its archive is made and that the archive carries: name below the project => bytes */
const NAMES_FIT = [
	'private/templates/page-home.tpl'								=> 'home',
	'private/templates/a b.tpl'											=> 'a space inside',
	'private/templates/ lead.tpl'										=> 'a space at the start',
	'private/templates/trail .tpl'									=> 'a space before the suffix',
	'private/assets/dot.css.'												=> 'a dot at the end',
	'private/assets/colon:name.css'									=> 'a colon',
	'private/assets/q<>|"x.css'											=> 'angle brackets, a bar and a quotation mark',
	"private/assets/it's.css"												=> 'an apostrophe',
	"private/assets/umlaut \u{fc}.css"							=> 'a composed umlaut',
	"private/assets/umlaut u\u{308}.css"						=> 'a decomposed umlaut',
	"private/assets/rtl\u{202e}.css"								=> 'a mark of direction',
	"private/assets/emoji \u{1F600}.css"						=> 'a letter of four bytes',
	'private/assets/q%3Fx.css'											=> 'a question mark that is written as text',
	'private/assets/a$b#c;d.css'										=> 'a dollar, a hash and a semicolon',
	'private/elements/page.php'											=> '<?php return [];',
	'private/text/de_DE.php'												=> "<?php return [ '[[/x]]' => 'archived' ];",
	'private/data/sweep/old.txt'										=> 'a file of a feature',
	'private/data/sweep/spaced name.txt'						=> 'a file of a feature with a space',
];

/** The files whose names the archive cannot carry, with what is told of each: label => name below the project */
const NAMES_UNFIT = [
	'a line break in a template'								=> "private/templates/a\nb.tpl",
	'a carriage return in an asset'						=> "private/assets/a\rb.css",
	'a tab in an element file'								=> "private/elements/a\tb.php",
	'a star in a text file'										=> 'private/text/a*b.php',
	'a backslash in a file of a feature'			=> 'private/data/sweep/a\\b.txt',
	'a question mark in an asset'							=> 'private/assets/a?b.css',
	'an opening tag of php in a template'			=> 'private/templates/a<?php b.tpl',
	'bytes that are no utf-8 in an asset'			=> "private/assets/a\xffb.css",
	'a control byte in an asset'							=> "private/assets/a\x01b.css",
	'a name of 101 bytes'											=> 'private/assets/{101}',
	'a path that no header holds'							=> 'private/assets/{path}',
	'a path of 257 bytes'											=> 'private/assets/{257}',
	'a folder with a line break'							=> "private/assets/bad\nfolder/in.css",
	'a folder with a star, two levels up'			=> 'private/templates/s*r/deep/x.tpl',
	'an empty file'														=> "private/assets/e\nmpty.css",
];

/** The longest names the archive carries: label => name below the project */
const NAMES_LONG = [
	'a name of 100 bytes'											=> 'private/assets/{100}',
	'a path of 256 bytes'											=> 'private/assets/{256}',
];

/** The name below the project of a file whose length is a number: the placeholders of the two tables above */
function namesSpelled( string $file ): string {

	$archive = static fn( string $tail ): string => substr( $tail, strlen( 'assets/' ) );

	return match( $file ) {
		'private/assets/{101}'	=> 'private/assets/'. str_repeat( 'x', 97 ). '.css',
		'private/assets/{100}'	=> 'private/assets/'. str_repeat( 'x', 96 ). '.css',
		// The first slash that leaves 100 bytes for the name lies after the 155th byte
		'private/assets/{path}'	=> 'private/assets/'. str_repeat( 'd', 150 ). '/'. str_repeat( 'f', 60 ). '.css',
		// 7 bytes of 'assets/', a folder of 148, the slash at 155, a name of 100: 256 bytes, which the two fields of the header hold
		'private/assets/{256}'	=> 'private/assets/'. str_repeat( 'd', 148 ). '/'. str_repeat( 'f', 100 ),
		'private/assets/{257}'	=> 'private/assets/'. str_repeat( 'd', 148 ). '/'. str_repeat( 'f', 101 ),
		default									=> $file,
	};
}

/** The name an archive has of a file below the project: 'private/assets/a.css' is 'assets/a.css' */
function namesArchived( string $file ): string {
	return (string) preg_replace( '#^(?:private|public)/#', '', $file );
}

/** What the person is told of a name: printable ascii, cut to 80 characters with '...' as the last three where it is cut */
function namesTold( string $archive ): string {

	$clean = (string) preg_replace( '/[^\x20-\x7e]/', '?', $archive );

	return strlen( $clean ) > 80 ? substr( $clean, 0, 77 ). '...' : $clean;
}

/**
 *	The names of a list that this file system takes: each file is made under a folder of the suite and read back by its own name, and a name is usable where the file could be made,
 *	is listed by the bytes it was made under and holds what was written to it - two names that are one file here (a composed and a decomposed umlaut on a file system that does not tell
 *	them apart) are not both usable. What is not usable is said once and is not run: the answer is what the file system did, nothing is guessed from its name
 *
 *	@param		array 		$files				Names below the project (as namesSpelled() gives them)
 *
 *	@return 	array										The usable names
 */
function namesFs( array $files ): array {

	static $count = 0;

	$dir			= sys_get_temp_dir(). '/ninotest-names-fs-'. getmypid(). '-'. ++$count;
	$made			= [];
	$unusable	= [];

	mkdir( $dir, 0755, true );

	foreach( array_values( array_unique( $files ) ) as $file ) {

		$path = $dir. '/'. $file;

		if( ( is_dir( dirname( $path ) ) === false && @mkdir( dirname( $path ), 0755, true ) === false && is_dir( dirname( $path ) ) === false ) || @file_put_contents( $path, $file ) !== strlen( $file ) )
			$unusable[$file] = 'this file system does not take the name';
		else
			$made[] = $file;
	}

	clearstatcache();

	foreach( $made as $file ) {

		$path		= $dir. '/'. $file;
		$listed	= true;

		for( $folder = dirname( $path ), $name = basename( $path ); true; $name = basename( $folder ), $folder = dirname( $folder ) ) {

			if( in_array( $name, (array) @scandir( $folder ), true ) === false )
				$listed = false;

			if( $folder === $dir )
				break;
		}

		if( $listed === false || @file_get_contents( $path ) !== $file )
			$unusable[$file] = 'this file system takes the name for the name of another file, or lists it under other bytes';
	}

	foreach( $unusable as $file => $why )
		echo "  skip - not run: ". namesTold( $file ). ': '. $why. "\n";

	foreach( array_reverse( $made ) as $file )
		@unlink( $dir. '/'. $file );

	\Nino\Filesystem::removeDir( $dir );

	return array_values( array_diff( array_values( array_unique( $files ) ), array_keys( $unusable ) ) );
}

/** The files of NAMES_FIT that this file system takes */
function namesFit(): array {
	return array_filter( NAMES_FIT, static fn( string $file ): bool => in_array( namesSpelled( $file ), $GLOBALS['namesUsable'], true ), ARRAY_FILTER_USE_KEY );
}

/** The files of a table of labels that this file system takes: label => name */
function namesOf( array $table ): array {
	return array_filter( $table, static fn( string $file ): bool => in_array( namesSpelled( $file ), $GLOBALS['namesUsable'], true ) );
}

/** The name as the log writes it, spelled here on its own: every byte outside printable ascii and every backslash as \xNN */
function namesEscaped( string $name ): string {
	return (string) preg_replace_callback( '/[^\x20-\x5b\x5d-\x7e]/', static fn( array $match ): string => sprintf( '\\x%02x', ord( $match[0] ) ), $name );
}

/** One header of a tar (ustar, with its checksum; a name over 100 bytes is split over the prefix and the name) and the data of a file */
function namesTarEntry( string $name, string $bytes ): string {

	$prefix = '';

	if( strlen( $name ) > 100 ) {
		$cut		= (int) strpos( $name, '/', strlen( $name ) - 101 );
		$prefix	= substr( $name, 0, $cut );
		$name		= substr( $name, $cut + 1 );
	}

	$header = str_pad( $name, 100, "\0" ). sprintf( '%07o', 0644 ). "\0". sprintf( '%07o', 0 ). "\0". sprintf( '%07o', 0 ). "\0". sprintf( '%011o', strlen( $bytes ) ). "\0". sprintf( '%011o', 1796000000 ). "\0"
		. '        '. '0'. str_repeat( "\0", 100 ). "ustar\0". '00'. str_repeat( "\0", 80 ). str_pad( $prefix, 155, "\0" ). str_repeat( "\0", 12 );

	$header = substr_replace( $header, sprintf( '%06o', array_sum( array_map( 'ord', str_split( $header ) ) ) ). "\0 ", 148, 8 );

	return $header. $bytes. str_repeat( "\0", ( 512 - strlen( $bytes ) % 512 ) % 512 );
}

/** A .tar.gz made by hand of name => bytes */
function namesTarGz( array $entries ): string {

	$tar = '';

	foreach( $entries as $name => $bytes )
		$tar .= namesTarEntry( (string) $name, (string) $bytes );

	return (string) gzencode( $tar. str_repeat( "\0", 1024 ) );
}

/** The archive of the project's state, written over with an archive of the given plain .tar.gz under the key of the project: the id */
function namesPlant( array &$appData, string $plain ): string {

	$id = \Nino\Modules\Backups::now( $appData );

	if( is_string( $id ) === false )
		return '';

	file_put_contents( \Nino\Modules\Backups::dir( $appData ). '/'. $id. '.php', ninoSealed( $plain, (string) base64_decode( (string) $appData['/nino/backup/key'], true ) ) );

	return $id;
}

/** A project with the feature of the fixture folder, an account that is signed in, and the files of NAMES_FIT that this file system takes: the files given are put as well */
function namesProject( string $name, array $files = [] ): array {

	$appData = ninoSandbox( $name );
	$sandbox = ninoSandboxDir( $appData );

	$GLOBALS['namesSandboxes'][] = $sandbox;

	mkdir( $sandbox. '/private', 0755, true );
	mkdir( $sandbox. '/public', 0755, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $appData['/nino/locales/native'],
		'/nino/locales/available'	=> $appData['/nino/locales/available'],
	] );

	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Sweep' ];

	ninoUser( $appData, 'dev@example.com' );
	\Nino\Modules::callModules( $appData, 'init' );

	foreach( namesFit() + $files as $file => $bytes )
		if( in_array( namesSpelled( (string) $file ), $GLOBALS['namesAll'], true ) === false || in_array( namesSpelled( (string) $file ), $GLOBALS['namesUsable'], true ) === true )
			namesPut( $sandbox. '/'. namesSpelled( (string) $file ), (string) $bytes );

	return $appData;
}

/** A file, with the folders it needs */
function namesPut( string $path, string $bytes ): void {

	if( is_dir( dirname( $path ) ) === false )
		mkdir( dirname( $path ), 0755, true );

	file_put_contents( $path, $bytes );
}

/** What an archive of the list holds: name => bytes */
function namesRead( array &$appData, string $id ): array {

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

/** The stamp of an archive, as the array it is: the file is included as the restore includes it */
function namesStamp( array $files ): array {

	static $count = 0;

	$file = sys_get_temp_dir(). '/ninotest-names-stamp-'. getmypid(). '-'. ++$count. '.php';
	file_put_contents( $file, (string) ( $files['nino.php'] ?? '<?php return [];' ) );

	$stamp = (array) include $file;
	unlink( $file );

	return $stamp;
}

/** The snapshots of restores are named by the second: the ones there are, are taken away, so that the next one is made at once */
function namesSnapshotsGone( array &$appData ): void {
	foreach( glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [] as $file )
		unlink( $file );
}

/** The newest snapshot of a restore: the id */
function namesSnapshot( array &$appData ): string {

	$snapshots = glob( \Nino\Modules\Backups::dir( $appData ). '/pre-restore-*.php' ) ?: [];
	sort( $snapshots );

	return $snapshots === [] ? '' : basename( (string) end( $snapshots ), '.php' );
}

/** One entry of the name made into a tar by PharData and read back from the header: 'carries', 'cut' (an entry of another name) or 'throws' */
function namesOracle( string $name ): string {

	static $count = 0;

	$tar = sys_get_temp_dir(). '/ninotest-names-oracle-'. getmypid(). '-'. ++$count. '.tar';

	try {
		\Nino\Backup::raising( static function() use ( $tar, $name ): void {
			$phar = new \PharData( $tar );
			$phar->addFromString( $name, 'x' );
		} );
	}
	catch( \Throwable ) {
		@unlink( $tar );
		return 'throws';
	}

	$header = (string) file_get_contents( $tar, false, null, 0, 512 );
	@unlink( $tar );

	$entry	= rtrim( substr( $header, 0, 100 ), "\0" );
	$prefix	= rtrim( substr( $header, 345, 155 ), "\0" );

	return ( $prefix === '' ? $entry : $prefix. '/'. $entry ) === $name ? 'carries' : 'cut';
}

/** The answer of a call of the panel as the browser reads it: json that is valid, or false */
function namesJson( mixed $body ): string|false {
	return json_encode( $body );
}

// --- The names this file system takes -------------------------------------------------------------------------------------------------------

echo "The names this file system takes\n";

$GLOBALS['namesAll']			= array_map( 'namesSpelled', array_merge( array_keys( NAMES_FIT ), array_values( NAMES_UNFIT ), array_values( NAMES_LONG ) ) );
$GLOBALS['namesUsable']		= namesFs( $GLOBALS['namesAll'] );
$bytesOk									= namesFs( [ "private/assets/bytes\xff.css" ] ) !== [];

check( 'the file system takes the names the suite makes, or says so for each it does not take and the cases of those are not run', count( $GLOBALS['namesUsable'] ) > 20 );

// --- The rule is the rule of PharData ---------------------------------------------------------------------------------------------------------

echo "The rule of carries() is the one PharData has\n";

/** What the rule says of a name, and what PharData does: [ name => whether the tar carries it ] */
$rule = [
	'assets/plain.css'														=> true,
	'assets/a b.css'															=> true,
	'assets/ lead.css'														=> true,
	'assets/trail .css'														=> true,
	'assets/dot.'																	=> true,
	'assets/colon:name.css'												=> true,
	'assets/a<b>c|d"e.css'												=> true,
	"assets/it's.css"															=> true,
	"assets/umlaut \u{fc}.css"										=> true,
	"assets/umlaut u\u{308}.css"									=> true,
	"assets/rtl\u{202e}.css"											=> true,
	"assets/emoji \u{1F600}.css"									=> true,
	"assets/del\x7f.css"													=> true,
	"assets/\u{80}\u{fffe}\u{ffff}\u{10ffff}.css"	=> true,
	'assets/a$b#c;d%e&f=g@h,i+j!k^l~m[n]o{p}.css'	=> true,
	'assets/a..b.css'															=> true,
	'assets/.hidden'															=> true,
	'assets/'. str_repeat( 'x', 100 )							=> true,
	'a/'. str_repeat( 'x', 98 )										=> true,
	str_repeat( 'd', 148 ). '/'. str_repeat( 'f', 100 )		=> true,
	str_repeat( 'd', 155 ). '/'. str_repeat( 'f', 100 )		=> true,
	"assets/a\nb.css"															=> false,
	"assets/a\rb.css"															=> false,
	"assets/a\tb.css"															=> false,
	"assets/a\x00b.css"														=> false,
	"assets/a\x01b.css"														=> false,
	"assets/a\x19b.css"														=> false,
	"assets/a\x1ab.css"														=> true,
	"assets/a\x1bb.css"														=> true,
	"assets/a\x1cb.css"														=> true,
	"assets/a\x1db.css"														=> true,
	"assets/a\x1eb.css"														=> true,
	"assets/a\x1fb.css"														=> true,
	'assets/a*b.css'															=> false,
	'assets/a\\b.css'															=> false,
	'assets/a?b.css'															=> false,
	'assets/a<?php b.css'													=> false,
	"assets/a\xffb.css"														=> false,
	"assets/a\xe4b.css"														=> false,
	"assets/a\x80b.css"														=> false,
	"assets/a\xc0\xafb.css"												=> false,
	"assets/a\xed\xa0\x80b.css"										=> false,
	"assets/a\xf4\x90\x80\x80b.css"								=> false,
	"assets/a\xe2\x82b.css"												=> false,
	'assets//a.css'																=> false,
	'assets/./a.css'															=> false,
	'assets/../a.css'															=> false,
	'/assets/a.css'																=> false,
	'assets/a.css/'																=> false,
	''																						=> false,
	'assets/'. str_repeat( 'x', 101 )							=> false,
	str_repeat( 'x', 200 )												=> false,
	str_repeat( 'd', 148 ). '/'. str_repeat( 'f', 101 )		=> false,
	str_repeat( 'd', 156 ). '/'. str_repeat( 'f', 100 )		=> false,
	str_repeat( 'd', 150 ). '/'. str_repeat( 'e', 60 ). '/'. str_repeat( 'f', 60 )	=> false,
];

$differs = [];

foreach( $rule as $name => $carries )
	if( \Nino\Backup::carries( (string) $name ) !== $carries || ( $name !== '' && namesOracle( (string) $name ) === 'carries' ) !== $carries )
		$differs[] = namesTold( (string) $name );

check( 'the rule says of every name of the table what PharData does with it: a name it carries is carried, one it throws for or cuts is not', $differs === [] );
check( '...the table holds both: names that are carried and names that are not', count( array_filter( $rule ) ) > 15 && count( array_filter( $rule, static fn( bool $carries ): bool => $carries === false ) ) > 25 );

// A seeded draw of paths of one to six folders of every length that matters, and the sweep of the folder length against the name length
mt_srand( 20261202 );
$drawn = 0;
$wrong = [];

for( $count = 0; $count < 1500; $count++ ) {

	$parts = [];
	$depth = mt_rand( 1, 6 );

	for( $part = 0; $part < $depth; $part++ )
		$parts[] = str_repeat( chr( mt_rand( 97, 122 ) ), mt_rand( 1, $part === $depth - 1 ? 130 : 90 ) );

	$name = implode( '/', $parts );

	$drawn++;

	if( \Nino\Backup::carries( $name ) !== ( namesOracle( $name ) === 'carries' ) )
		$wrong[] = strlen( $name ). ':'. implode( ',', array_map( 'strlen', $parts ) );
}

foreach( range( 1, 160 ) as $folder )
	foreach( [ 1, 100, 101 ] as $length ) {

		$name = str_repeat( 'p', $folder ). '/'. str_repeat( 'n', $length );

		$drawn++;

		if( \Nino\Backup::carries( $name ) !== ( namesOracle( $name ) === 'carries' ) )
			$wrong[] = $folder. '/'. $length;
	}

check( 'for '. $drawn. ' paths drawn at random and swept by the length of the folder and of the name, the rule and PharData agree on every one', $wrong === [] && $drawn === 1980 );

// --- A backup with such names ----------------------------------------------------------------------------------------------------------------------

echo "\nA backup with files whose names the archive cannot carry\n";

$files		= [];

foreach( namesOf( NAMES_UNFIT ) + namesOf( NAMES_LONG ) as $label => $file )
	$files[$file] = $file === "private/assets/e\nmpty.css" ? '' : 'unfit: '. $label;

$appData	= namesProject( 'backup-names', $files );
$sandbox	= ninoSandboxDir( $appData );
$archives	= [];

foreach( namesOf( NAMES_UNFIT ) as $file )
	$archives[] = namesArchived( namesSpelled( $file ) );

ninoWarnings();
$id				= \Nino\Modules\Backups::now( $appData );
$warned		= ninoWarnings();
$archive	= is_string( $id ) === true ? namesRead( $appData, $id ) : [];
$stamp		= namesStamp( $archive );
$told			= $stamp['unfit'] ?? [];
$kept			= array_diff( array_keys( $archive ), [ 'nino.php', 'config.php' ] );
$expected	= array_map( static fn( string $file ): string => namesArchived( namesSpelled( $file ) ), array_merge( array_keys( namesFit() ), array_values( namesOf( NAMES_LONG ) ) ) );

sort( $kept );
sort( $expected );

check( 'a backup of a project with '. count( namesOf( NAMES_UNFIT ) ). ' files of such names is made', is_string( $id ) === true && $archive !== [] );
check( '...it holds every file that the tar carries, byte for byte - umlauts, spaces, quotation marks, a name of 100 bytes, a path of 256 bytes among them - and nothing else', $kept === $expected
	&& ( function() use ( $archive ): bool {
		foreach( namesFit() as $file => $bytes )
			if( ( $archive[namesArchived( $file )] ?? null ) !== $bytes )
				return false;
		return true;
	} )() === true );

$sorted = $archives;
sort( $sorted );
$named	= array_values( $told );
sort( $named );

check( '...the stamp names every file it left out, byte for byte as the file is called - a line break, a quotation mark, a backslash, bytes that are no utf-8 - and no other', $named === $sorted );
check( '...no entry of another name stands in the archive for any of them', ( function() use ( $archive ): bool {
	foreach( array_keys( $archive ) as $entry )
		if( preg_match( '#^(?:assets/a$|assets/a<|templates/a$|templates/a<|elements/a$|text/a$|data/sweep/a$|assets/bad|templates/s$)#', (string) $entry ) === 1 )
			return false;
	return true;
} )() === true );
$lines		= array_values( array_filter( $warned, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );

check( '...the log has one entry about them, which says how many there are and names each file whole - a path of 257 bytes, bytes that are no utf-8 as \\xNN - in one line of printable characters',
	count( $lines ) === 1 && str_starts_with( $lines[0], 'Backup: '. count( $sorted ). ' file(s) have a name the archive cannot carry and are left out of the archive: ' ) === true
	&& array_filter( $sorted, static fn( string $name ): bool => str_contains( $lines[0], namesEscaped( $name ) ) === false ) === [] && str_contains( $lines[0], ' more' ) === false && array_filter( $warned, static fn( string $line ): bool => preg_match( '/^[\x20-\x7e]*$/D', $line ) !== 1 ) === [] );
check( '...and the trees it holds whole are the ones a backup names', array_intersect( [ 'templates', 'assets', 'elements', 'text' ], (array) ( $stamp['whole'] ?? [] ) ) === [ 'templates', 'assets', 'elements', 'text' ] );

// The file of the stamp is data: the restore reads it back from the staging as php
check( 'the stamp is read back as it was written: a file whose name holds a quotation mark, a backslash and the opening tag of php is one name, not two', in_array( "templates/a<?php b.tpl", $told, true ) === true && in_array( 'data/sweep/a\\b.txt', $told, true ) === true );

// --- Each kind through the panel ---------------------------------------------------------------------------------------------------------------

echo "\nThe answers of the panel\n";

foreach( namesOf( NAMES_UNFIT ) as $label => $file ) {

	$file		= namesSpelled( $file );
	$web		= namesProject( 'backup-names-one', [ $file => $file === "private/assets/e\nmpty.css" ? '' : 'as archived' ] );
	$root		= ninoSandboxDir( $web );
	$name		= namesArchived( $file );

	ninoWarnings();
	[ $status, $body ] = ninoCall( $web, [ \Nino\Modules\Backups\Admin::class, 'apiNow' ] );
	$lines		= ninoWarnings();
	$made			= (string) ( $body['id'] ?? '' );
	$made			= $made === '' ? '' : $made;
	$text			= (string) ( $body['notice']['params'][0] ?? '' );

	check( 'A backup by hand with '. $label. ' is a 200 with the archive, and the answer is valid json that names the file in printable characters', $status === 200 && $made !== '' && ( $body['notice']['code'] ?? '' ) === 'backups_unfit' && namesJson( $body ) !== false
		&& str_contains( $text, namesTold( $name ) ) === true && preg_match( '/^[\x20-\x7e]*$/D', $text ) === 1 && ( $body['notice']['unfit'] ?? '' ) === $text );
	check( '...the archive lacks the file and the stamp has its name', $made !== '' && isset( namesRead( $web, $made )[$name] ) === false && ( namesStamp( namesRead( $web, $made ) )['unfit'] ?? [] ) === [ $name ] );
	// The guard of the panel has made the daily archive of the day, which says the same of the file: every line there is one line of printable characters, and the file is named whole
	check( '...the log names the file whole, in lines of printable characters', $lines !== [] && array_filter( $lines, static fn( string $line ): bool => preg_match( '/^[\x20-\x7e]*$/D', $line ) !== 1 ) === []
		&& in_array( 'Backup: 1 file(s) have a name the archive cannot carry and are left out of the archive: '. namesEscaped( $name ), $lines, true ) === true );

	// A restore in the panel and on the recovery page: the file is where it lies, changed, and the answer names it
	foreach( [ 'the panel' => 'panel', 'the recovery page' => 'recovery' ] as $where => $way ) {

		file_put_contents( $root. '/'. $file, 'changed after the archive' );
		namesSnapshotsGone( $web );
		ninoWarnings();

		if( $way === 'panel' )
			[ $status, $body ] = ninoCall( $web, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $made ] );
		else {
			\Nino\Runtime::setSessionValue( $web, \Nino\Admin\Recovery::SESSION_KEY, true );
			[ $status, $body ] = ninoCall( $web, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'date' => $made ], 'recovery/restore' );
			\Nino\Runtime::unsetSessionValue( $web, \Nino\Admin\Recovery::SESSION_KEY );
		}

		$lines	= ninoWarnings();
		$told		= (string) ( $body['notice']['unfit'] ?? '' );

		check( 'a restore on '. $where. ' with '. $label. ' is done, the file is where it lies as it was changed, and the answer is valid json that names it', $status === 200 && ( $body['ok'] ?? $body['restoredDate'] ?? false ) !== false && is_file( $root. '/'. $file ) === true
			&& file_get_contents( $root. '/'. $file ) === 'changed after the archive' && namesJson( $body ) !== false && str_contains( $told, namesTold( $name ) ) === true && preg_match( '/^[\x20-\x7e]*$/D', $told ) === 1 );
	}

	\Nino\Filesystem::removeDir( $root );
}

// --- What a restore leaves --------------------------------------------------------------------------------------------------------------------

echo "\nA restore leaves what the archive cannot hold\n";

$files		= [
	"private/assets/line\nbreak.css"						=> 'unfit, as archived',
	"private/assets/bad\nfolder/in.css"				=> 'in a folder that is unfit, as archived',
	"private/assets/fit/in.css"								=> 'fit, as archived',
	'private/data/sweep/star*.txt'						=> 'unfit, of a feature',
];
$appData	= namesProject( 'backup-names-restore', $files );
$sandbox	= ninoSandboxDir( $appData );
$id				= (string) \Nino\Modules\Backups::now( $appData );

// After the archive: a file of a fit name and one of an unfit name in the same folder, a file below the folder of an unfit name, a file below a folder that is new and has an unfit name, and the files that changed
$later		= [
	'private/assets/later.css'											=> 'fit, made after the archive: a restore removes it',
	"private/assets/later\nbreak.css"								=> 'unfit, made after the archive',
	"private/assets/bad\nfolder/later.css"					=> 'below the folder of an unfit name, made after the archive',
	"private/assets/new\tfolder/deep/later.css"			=> 'below a folder that is new and unfit',
	'private/data/sweep/later*.txt'									=> 'unfit, of a feature, made after the archive',
	'private/assets/fit/later.css'									=> 'fit, below a folder with fit files: a restore removes it',
	"private/assets/line\nbreak.css"								=> 'unfit, changed after the archive',
	"private/assets/bad\nfolder/in.css"							=> 'below the folder of an unfit name, changed after the archive',
	'private/data/sweep/star*.txt'									=> 'unfit, of a feature, changed after the archive',
	'private/assets/fit/in.css'											=> 'fit, changed after the archive: a restore puts it back',
];

foreach( $later as $file => $bytes )
	namesPut( $sandbox. '/'. $file, $bytes );

namesSnapshotsGone( $appData );
ninoWarnings();
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Backups\Admin::class, 'apiRestore' ], [ 'date' => $id ] );
ninoWarnings();
clearstatcache();

$stay			= [ "private/assets/line\nbreak.css", "private/assets/later\nbreak.css", "private/assets/bad\nfolder/in.css", "private/assets/bad\nfolder/later.css", "private/assets/new\tfolder/deep/later.css", 'private/data/sweep/star*.txt', 'private/data/sweep/later*.txt' ];
$intact		= true;

foreach( $stay as $file )
	$intact = $intact && is_file( $sandbox. '/'. $file ) === true && file_get_contents( $sandbox. '/'. $file ) === $later[$file === "private/assets/later\nbreak.css" ? "private/assets/later\nbreak.css" : $file];

check( 'a restore of an archive whose stamp names files of such names is done', $status === 200 && ( $body['ok'] ?? false ) === true && namesJson( $body ) !== false );
check( '...every file of such a name lies where it lay with the bytes it had - the ones that existed when the archive was made, the ones that were made after it, the ones below a folder of such a name and below a folder that is new', $intact === true );
check( '...a file of a fit name that was made after the archive is removed, in the folder that has files of such names beside it, and the file that changed is put back',
	is_file( $sandbox. '/private/assets/later.css' ) === false && is_file( $sandbox. '/private/assets/fit/later.css' ) === false && file_get_contents( $sandbox. '/private/assets/fit/in.css' ) === 'fit, as archived' && ( $body['notice']['removed'] ?? 0 ) === 2 );
check( '...the notice names the files the archive left out, as a sentence of its own', str_contains( (string) ( $body['notice']['unfit'] ?? '' ), 'line?break.css' ) === true || str_contains( (string) ( $body['notice']['params'][0] ?? '' ), 'line?break.css' ) === true );

// The safety snapshot of that restore was made with the files in the project: it holds the fit files, names the others in its stamp, and a restore of it takes nothing of them away
$snapshot	= namesSnapshot( $appData );
$held			= $snapshot === '' ? [] : namesRead( $appData, $snapshot );
$snapStamp	= namesStamp( $held );

check( 'the safety snapshot of the restore is made although files of such names lie in the project: it holds the fit files as they were and names the others, and no entry of another name stands in it',
	$snapshot !== '' && ( $held['assets/later.css'] ?? null ) === 'fit, made after the archive: a restore removes it' && ( $held['assets/fit/in.css'] ?? null ) === 'fit, changed after the archive: a restore puts it back'
	&& in_array( "assets/line\nbreak.css", (array) ( $snapStamp['unfit'] ?? [] ), true ) === true && in_array( "assets/new\tfolder/deep/later.css", (array) ( $snapStamp['unfit'] ?? [] ), true ) === true
	&& array_filter( array_keys( $held ), static fn( string $entry ): bool => str_contains( $entry, 'break' ) === true || str_contains( $entry, 'folder' ) === true ) === [] );

namesPut( $sandbox. '/private/assets/after-snapshot.css', 'made after the snapshot' );
namesPut( $sandbox. "/private/assets/line\nbreak.css", 'changed once more' );
$notice		= null;
$back			= $snapshot === '' ? false : \Nino\Modules\Backups\Admin::restore( $appData, $snapshot, $notice );

check( 'a restore of that snapshot puts the fit files back, removes the file that was made after it, and leaves the files of such names where they lie, as they lie', $back === true && file_get_contents( $sandbox. '/private/assets/later.css' ) === 'fit, made after the archive: a restore removes it'
	&& is_file( $sandbox. '/private/assets/after-snapshot.css' ) === false && file_get_contents( $sandbox. "/private/assets/line\nbreak.css" ) === 'changed once more'
	&& file_get_contents( $sandbox. "/private/assets/bad\nfolder/later.css" ) === $later["private/assets/bad\nfolder/later.css"] && is_file( $sandbox. '/private/data/sweep/later*.txt' ) === true );

// --- A write that fails -------------------------------------------------------------------------------------------------------------------------

echo "\nA write that fails is never a name\n";

$appData	= namesProject( 'backup-names-write' );
$sandbox	= ninoSandboxDir( $appData );
$cases		= [
	'files that the tar carries'												=> [ 'assets/a.css' => $sandbox. '/private/assets/dot.css.', 'templates/page-home.tpl' => $sandbox. '/private/templates/page-home.tpl' ],
	'files that the tar carries and one that it cannot'	=> [ 'assets/a.css' => $sandbox. '/private/assets/dot.css.', "assets/a\nb.css" => $sandbox. '/private/assets/dot.css.', 'templates/page-home.tpl' => $sandbox. '/private/templates/page-home.tpl' ],
];

foreach( $cases as $label => $named ) {

	$manifest	= array_flip( $named );
	$unfit		= [ 'left over from the caller' ];
	$held			= [];
	$packed		= [];
	$tar			= $sandbox. '/nowhere/run.tar';
	$thrown		= null;

	ninoWarnings();

	try {
		\Nino\Backup::pack( $appData, array_combine( array_values( $named ), array_keys( $named ) ), $tar, [], $held, $packed, $unfit );
	}
	catch( \RuntimeException $caught ) {
		$thrown = $caught;
	}

	$lines = ninoWarnings();

	check( 'a tar that cannot be written, with '. $label. ', ends the run with the code of a write: no archive, no file named as one that was left out, and no notice', $thrown !== null && $thrown->getCode() === \Nino\Backup::WRITE_FAILED && $unfit === []
		&& is_file( $tar ) === false && is_file( $tar. '.gz' ) === false && is_file( $tar. '.second.gz' ) === false && array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );
}

// The real way: a backup of a project with a file of such a name beside, whose tar cannot be made - the tar is a folder by the time php opens it
$files		= [ "private/assets/line\nbreak.css" => 'unfit', 'private/assets/fit.css' => 'fit' ];
$appData	= namesProject( 'backup-names-write-real', $files );
$sandbox	= ninoSandboxDir( $appData );
$made			= [];

\Nino\Backup::$packing = static function( string $phase, int $try, string $tar = '' ) use ( &$made ): void {

	if( $phase === 'read' && $tar !== '' && @mkdir( $tar ) === true )
		$made[] = $tar;
};

ninoWarnings();
$result		= \Nino\Modules\Backups::now( $appData );
$lines		= ninoWarnings();
\Nino\Backup::$packing = null;

foreach( $made as $folder )
	@rmdir( $folder );

check( 'a backup whose tar cannot be written, with a file of such a name beside the others, ends with the code of a write: no archive is made and no file is named as one that cannot be carried',
	count( $made ) === 1 && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write' && glob( \Nino\Modules\Backups::dir( $appData ). '/[0-9]*.php' ) === [] && array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );

$result		= \Nino\Modules\Backups::now( $appData );

check( 'the same project is backed up when the write goes through: the file that cannot be carried is the one named, and the fit file is in the archive', is_string( $result ) === true && ( namesStamp( namesRead( $appData, $result ) )['unfit'] ?? [] ) === [ "assets/line\nbreak.css" ] && ( namesRead( $appData, $result )['assets/fit.css'] ?? null ) === 'fit' );

// --- A tar that cannot be read back ---------------------------------------------------------------------------------------------------------------

echo "\nA tar that cannot be read back is a write that failed, and never a name\n";

/** The entries of a plain tar, each as its header and its data: [ raw entry, ... ], the end blocks left off */
function namesTarEntries( string $tar ): array {

	$bytes		= (string) file_get_contents( $tar );
	$entries	= [];

	for( $at = 0; $at + 512 <= strlen( $bytes ) && substr( $bytes, $at, 512 ) !== str_repeat( "\0", 512 ); ) {

		$size			= (int) octdec( trim( substr( $bytes, $at + 124, 12 ), "\0 " ) ?: '0' );
		$length		= 512 + (int) ( ceil( $size / 512 ) * 512 );
		$entries[]	= substr( $bytes, $at, $length );
		$at				+= $length;
	}

	return $entries;
}

$appData	= namesProject( 'backup-names-readback', [ 'private/assets/fit.css' => 'archived' ] );
$sandbox	= ninoSandboxDir( $appData );
$archived	= (string) \Nino\Modules\Backups::now( $appData );
$damages	= [
	'removed'																							=> static function( string $tar ): void { unlink( $tar ); },
	'emptied'																							=> static function( string $tar ): void { file_put_contents( $tar, '' ); },
	'cut inside a header'																	=> static function( string $tar ): void { file_put_contents( $tar, substr( (string) file_get_contents( $tar ), 0, 700 ) ); },
	'cut after its entries, without its end blocks'				=> static function( string $tar ): void { file_put_contents( $tar, implode( '', namesTarEntries( $tar ) ) ); },
	'whole, with its first entry and nino.php only'				=> static function( string $tar ): void { $entries = namesTarEntries( $tar ); file_put_contents( $tar, $entries[0]. end( $entries ). str_repeat( "\0", 1024 ) ); },
	'whole, with one end block only'											=> static function( string $tar ): void { file_put_contents( $tar, implode( '', namesTarEntries( $tar ) ). str_repeat( "\0", 512 ) ); },
	'whole, with an entry of another name in place of nino.php'	=> static function( string $tar ): void { $entries = namesTarEntries( $tar ); array_pop( $entries ); file_put_contents( $tar, implode( '', $entries ). namesTarEntry( 'assets/q', 'cut' ). str_repeat( "\0", 1024 ) ); },
	'whole, with its first entry only, no nino.php'				=> static function( string $tar ): void { file_put_contents( $tar, namesTarEntries( $tar )[0]. str_repeat( "\0", 1024 ) ); },
];

foreach( $damages as $label => $damage ) {

	$done	= false;

	\Nino\Backup::$packing = static function( string $phase, int $try, string $tar = '' ) use ( $damage, &$done ): void {

		if( $phase === 'written' && $done === false ) {
			$done = true;
			$damage( $tar );
		}
	};

	// A backup by hand
	namesPut( $sandbox. '/private/assets/other.css', 'other' );
	ninoWarnings();
	$result	= \Nino\Modules\Backups::now( $appData );
	$lines	= ninoWarnings();

	check( 'a tar that is '. $label. ' before it is read back ends a backup with the code of a write: no archive, and no file is told as one that cannot be carried',
		$done === true && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write' && glob( \Nino\Modules\Backups::dir( $appData ). '/[0-9]*.php' ) === [ \Nino\Modules\Backups::dir( $appData ). '/'. $archived. '.php' ]
		&& array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );

	// The packing itself
	$done		= false;
	$unfit	= [ 'left over' ];
	$held		= [];
	$packed	= [];
	$tar		= $sandbox. '/readback.tar';
	$thrown	= null;

	try {
		\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/fit.css' => 'assets/fit.css', $sandbox. '/private/assets/other.css' => 'assets/other.css' ], $tar, [], $held, $packed, $unfit );
	}
	catch( \RuntimeException $caught ) {
		$thrown = $caught;
	}

	check( '...the packing says a write failed, hands back no file as one that was left out and leaves neither the tar nor the archive', $thrown !== null && $thrown->getCode() === \Nino\Backup::WRITE_FAILED && $unfit === [] && is_file( $tar ) === false && is_file( $tar. '.gz' ) === false && is_file( $tar. '.second.gz' ) === false );

	// A restore: the safety snapshot cannot be made, so the restore is refused before it touches anything
	$done		= false;
	file_put_contents( $sandbox. '/private/assets/fit.css', 'LIVE' );
	file_put_contents( $sandbox. '/private/assets/later.css', 'made after the archive' );
	namesSnapshotsGone( $appData );
	ninoWarnings();
	$notice	= null;
	$result	= \Nino\Modules\Backups\Admin::restore( $appData, $archived, $notice );
	ninoWarnings();

	check( '...a restore whose safety snapshot has such a tar is refused with the code of a write before it touches anything: the files stay as they lie, and no snapshot is made', $done === true && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write'
		&& file_get_contents( $sandbox. '/private/assets/fit.css' ) === 'LIVE' && file_get_contents( $sandbox. '/private/assets/later.css' ) === 'made after the archive' && namesSnapshot( $appData ) === '' );

	\Nino\Backup::$packing = null;
	file_put_contents( $sandbox. '/private/assets/fit.css', 'archived' );
	@unlink( $sandbox. '/private/assets/later.css' );
}

// --- A name the rule takes for one that is carried, which the tar cuts -------------------------------------------------------------------------

echo "\nA name that the tar cuts and the rule does not know\n";

$appData	= namesProject( 'backup-names-cut', [ 'private/assets/cut.css' => 'cut' ] );
$sandbox	= ninoSandboxDir( $appData );

/** The files a plain tar.gz holds: name => bytes, and the stamp of it */
function namesOpened( string $gz ): array {

	static $count = 0;

	$into = dirname( $gz ). '/opened-'. ++$count;

	mkdir( $into, 0755, true );

	if( \Nino\Backup::unpack( $gz, $into ) !== null )
		return [ [], [] ];

	$files = [];

	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $into, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file )
		$files[str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $into ) + 1 ) )] = (string) file_get_contents( $file->getPathname() );

	return [ $files, namesStamp( $files ) ];
}

// The rule is told that a name with a question mark is carried: the tar cuts it, the run is made once more without it, and it is told
\Nino\Backup::$carrying = static fn( string $name ): bool => true;

$unfit		= [];
$held			= [];
$packed		= [];
$tar			= $sandbox. '/cut.tar';

try {
	\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/cut.css' => 'assets/q?cut.css', $sandbox. '/private/assets/dot.css.' => 'assets/dot.css.' ], $tar, [], $held, $packed, $unfit );
}
catch( \RuntimeException ) {
}

\Nino\Backup::$carrying = null;

check( 'a name that the tar cuts, which the rule took for one it carries, is left out all the same: the archive has neither the name nor the cut one, the file beside it is in it, and the file is named', $unfit === [ 'assets/q?cut.css' ]
	&& in_array( 'assets/q', $packed, true ) === false && in_array( 'assets/q?cut.css', $packed, true ) === false && in_array( 'assets/dot.css.', $packed, true ) === true && is_file( $tar. '.gz' ) === true );

// A name the rule counts out and one the tar cuts, in one project: the run that is made once more keeps both, in the stamp and in what is told
\Nino\Backup::$carrying = static fn( string $name ): bool => $name !== "assets/line\nbreak.css";

$unfit		= [];
$tar			= $sandbox. '/both.tar';

ninoWarnings();
try {
	\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/cut.css' => 'assets/q?cut.css', $sandbox. '/private/assets/dot.css.' => 'assets/dot.css.', $sandbox. '/private/assets/fit.css' => "assets/line\nbreak.css" ], $tar, [], $held, $packed, $unfit );
}
catch( \RuntimeException ) {
}
$lines		= ninoWarnings();
\Nino\Backup::$carrying = null;

[ $files, $stamp ] = namesOpened( $tar. '.gz' );

$both			= [ "assets/line\nbreak.css", 'assets/q?cut.css' ];
$unfitSorted = $unfit;
sort( $unfitSorted );
sort( $both );

check( 'a project with a name that the rule counts out and one that the tar cuts is backed up with both left out: the caller is told of both, the stamp names both, and the file beside them is in the archive', $unfitSorted === $both
	&& ( function() use ( $stamp, $both ): bool { $named = (array) ( $stamp['unfit'] ?? [] ); sort( $named ); return $named === $both; } )() === true && array_keys( $files ) === [ 'assets/dot.css.', 'nino.php' ]
	&& count( $lines ) === 1 && str_contains( $lines[0], namesEscaped( "assets/line\nbreak.css" ) ) === true && str_contains( $lines[0], 'assets/q?cut.css' ) === true );

// The run that is made once more cannot be put into its place: the packing says a write failed, names no file, and leaves neither of its two files
\Nino\Backup::$carrying = static fn( string $name ): bool => true;

$unfit		= [ 'left over' ];
$tar			= $sandbox. '/rename.tar';
$thrown		= null;

mkdir( $tar. '.gz' );

try {
	\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/cut.css' => 'assets/q?cut.css', $sandbox. '/private/assets/dot.css.' => 'assets/dot.css.' ], $tar, [], $held, $packed, $unfit );
}
catch( \RuntimeException $caught ) {
	$thrown = $caught;
}

\Nino\Backup::$carrying = null;
rmdir( $tar. '.gz' );

check( 'a run that is made once more and cannot be put into its place ends with the code of a write, hands back no file as one that was left out, and leaves neither the tar nor the compressed archive of the second run', $thrown !== null && $thrown->getCode() === \Nino\Backup::WRITE_FAILED && $unfit === []
	&& glob( $tar. '*' ) === [] );

// ...and so does one whose archive cannot be compressed: the tar of the project's files, in the clear, does not stay
\Nino\Backup::$carrying = static fn( string $name ): bool => true;
\Nino\Backup::$packing = static function( string $phase, int $try, string $name = '' ): void {

	if( $phase === 'written' && str_ends_with( $name, '.second' ) === true )
		mkdir( $name. '.gz' );
};

$unfit		= [];
$tar			= $sandbox. '/second.tar';
$thrown		= null;

try {
	\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/cut.css' => 'assets/q?cut.css', $sandbox. '/private/assets/dot.css.' => 'assets/dot.css.' ], $tar, [], $held, $packed, $unfit );
}
catch( \Throwable $caught ) {
	$thrown = $caught;
}

\Nino\Backup::$carrying = null;
\Nino\Backup::$packing = null;
$left			= glob( $tar. '*' ) ?: [];

foreach( $left as $one )
	is_dir( $one ) === true ? @rmdir( $one ) : @unlink( $one );

check( 'a run that is made once more and whose archive cannot be compressed ends in an exception and leaves no plain tar of the project in the folder it was made in', $thrown !== null && $left === [ $tar. '.second.gz' ] );

// What a run that ended left in the temporary directory: the tar of the second run goes with the rest of that run's files
$mark			= (string) ( new \ReflectionMethod( \Nino\Backup::class, '_tempId' ) )->invoke( null, $appData );
$stale		= [ sys_get_temp_dir(). '/ninobackup-'. $mark. '-Zz9Qq1.tar.second', sys_get_temp_dir(). '/ninobackup-'. $mark. '-Zz9Qq1.tar.second.gz' ];

foreach( $stale as $one ) {
	file_put_contents( $one, 'the files of the project in the clear' );
	touch( $one, time() - 172800 );
}

\Nino\Backup::sweepTemp( $appData );
clearstatcache();

check( 'the files that the second run of a packing leaves, a day old, are taken away with the other temporary files of the project', array_filter( $stale, 'file_exists' ) === [] );

// --- A restore does not put back what the snapshot cannot hold --------------------------------------------------------------------------------

echo "\nA restore of an archive that holds a name this kernel does not carry\n";

// An archive of another version of php or of Nino: the rule here says that a name is not carried which the archive holds
$appData	= namesProject( 'backup-names-foreign', [ 'private/assets/zz-reject.css' => 'archived: rejected', 'private/assets/fit.css' => 'archived: fit' ] );
$sandbox	= ninoSandboxDir( $appData );
$id				= (string) \Nino\Modules\Backups::now( $appData );

file_put_contents( $sandbox. '/private/assets/zz-reject.css', 'LIVE: rejected' );
file_put_contents( $sandbox. '/private/assets/fit.css', 'LIVE: fit' );
namesSnapshotsGone( $appData );
\Nino\Backup::$carrying = static fn( string $name ): bool => $name !== 'assets/zz-reject.css';
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$lines		= ninoWarnings();
\Nino\Backup::$carrying = null;
$held			= namesRead( $appData, namesSnapshot( $appData ) );

check( 'a restore of an archive that holds a file whose name this kernel does not carry is done: the live file stays as it lies, the files of the archive that are carried are put back, and the notice names the file',
	$result === true && file_get_contents( $sandbox. '/private/assets/zz-reject.css' ) === 'LIVE: rejected' && file_get_contents( $sandbox. '/private/assets/fit.css' ) === 'archived: fit'
	&& str_contains( (string) ( $notice['unfit'] ?? '' ), 'assets/zz-reject.css' ) === true && in_array( 'Restore: 1 file(s) have a name the archive cannot carry and are not put back (a file of the project of that name stays as it lies): assets/zz-reject.css', $lines, true ) === true );
check( '...the safety snapshot holds what the restore overwrote and has no entry of that name', ( $held['assets/fit.css'] ?? null ) === 'LIVE: fit' && isset( $held['assets/zz-reject.css'] ) === false );

// An archive put together by hand under the key of the project, with names that PharData would not write
if( $bytesOk === true ) {

	$live			= [
		'private/assets/star*.css'					=> 'LIVE: star',
		"private/assets/line\nbreak.css"		=> 'LIVE: line break',
		"private/assets/latin\xe4.css"			=> 'LIVE: latin-1 umlaut',
		'private/assets/back\\slash.css'		=> 'LIVE: backslash',
		'private/assets/fit.css'						=> 'LIVE: fit',
		'private/templates/page-home.tpl'		=> 'LIVE: home',
	];
	$appData	= namesProject( 'backup-names-hand', $live );
	$sandbox	= ninoSandboxDir( $appData );
	$stamp		= '<?php return '. var_export( [ 'nino' => \Nino\VERSION, 'features' => [], 'copies' => [], 'raw' => [], 'links' => [], 'whole' => [ 'templates', 'assets' ] ], true ). ';';
	$id				= namesPlant( $appData, namesTarGz( [
		'assets/star*.css'					=> 'ARCHIVED: star',
		"assets/line\nbreak.css"		=> 'ARCHIVED: line break',
		"assets/latin\xe4.css"			=> 'ARCHIVED: latin-1 umlaut',
		'assets/back\\slash.css'		=> 'ARCHIVED: backslash',
		'assets/fit.css'						=> 'ARCHIVED: fit',
		'templates/page-home.tpl'		=> 'ARCHIVED: home',
		'nino.php'									=> $stamp,
	] ) );

	foreach( $live as $file => $bytes )
		file_put_contents( $sandbox. '/'. $file, $bytes );

	namesSnapshotsGone( $appData );
	ninoWarnings();
	$notice		= null;
	$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
	ninoWarnings();
	$held			= namesRead( $appData, namesSnapshot( $appData ) );
	$stays		= true;

	foreach( [ 'private/assets/star*.css' => 'star', "private/assets/line\nbreak.css" => 'line break', "private/assets/latin\xe4.css" => 'latin-1 umlaut', 'private/assets/back\\slash.css' => 'backslash' ] as $file => $what )
		$stays = $stays && file_get_contents( $sandbox. '/'. $file ) === 'LIVE: '. $what;

	check( 'a restore of an archive made by hand, with a star, a line break, a latin-1 letter and a backslash in four names, is done: the four live files stay as they lie, the two files with plain names are put back, and the notice names the four',
		$id !== '' && $result === true && $stays === true && file_get_contents( $sandbox. '/private/assets/fit.css' ) === 'ARCHIVED: fit' && file_get_contents( $sandbox. '/private/templates/page-home.tpl' ) === 'ARCHIVED: home'
		&& substr_count( (string) ( $notice['unfit'] ?? '' ), '.css' ) === 4 && namesJson( $notice ) !== false );
	check( '...the safety snapshot holds the two files of plain names as they were, which the restore overwrote', ( $held['assets/fit.css'] ?? null ) === 'LIVE: fit' && ( $held['templates/page-home.tpl'] ?? null ) === 'LIVE: home' );
}
else
	echo "  skip - not run: the archive made by hand with names of bytes that are no utf-8: this file system does not take them\n";

// --- One entry of the log for a run, whatever the project holds --------------------------------------------------------------------------------

echo "\nOne entry of the log for a run\n";

$files		= [];

for( $number = 0; $number < 500; $number++ )
	$files['private/assets/star*'. $number. '.css'] = 'unfit '. $number;

$appData	= namesProject( 'backup-names-many', $files );
ninoWarnings();
$unfit		= [];
$held			= [];
$id				= \Nino\Modules\Backups::now( $appData, $held, $unfit );
$lines		= array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );
$said			= \Nino\Backup::nameList( $unfit );
$named		= isset( $lines[0] ) === true ? substr_count( $lines[0], 'assets/star' ) : 0;

check( 'where 500 files cannot be carried the log has one entry for the run, a few KiB long, which says how many there are, names a part of them whole and says how many are not named; the stamp names all 500 and the sentence of an answer names ten',
	is_string( $id ) === true && count( $unfit ) === 500 && count( $lines ) === 1 && strlen( $lines[0] ) < 4096 + 200 && $named > 100 && $named < 500
	&& str_starts_with( $lines[0], 'Backup: 500 file(s) have a name the archive cannot carry and are left out of the archive: ' ) === true && str_ends_with( $lines[0], ', and '. ( 500 - $named ). ' more' ) === true
	&& count( (array) ( namesStamp( namesRead( $appData, $id ) )['unfit'] ?? [] ) ) === 500 && substr_count( $said, ',' ) === 10 && str_ends_with( $said, ', ... (+490)' ) === true );

// A name of 3600 bytes that are no utf-8, each written as four: given up to the budget and marked as cut
$segments	= [];

for( $level = 0; $level < 15; $level++ )
	$segments[] = str_repeat( "\xff", 240 ). $level;

$long			= 'private/assets/'. implode( '/', $segments ). '.css';

if( $bytesOk === true ) {

	$appData	= namesProject( 'backup-names-long', [ $long => 'a name that is long once it is written' ] );
	ninoWarnings();
	$unfit		= [];
	$id				= \Nino\Modules\Backups::now( $appData, $held, $unfit );
	$lines		= array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );

	check( 'a name that is longer in the log than the budget is given up to it and marked as cut, in one entry of one line of printable characters',
		is_string( $id ) === true && count( $lines ) === 1 && strlen( $lines[0] ) > 4096 && strlen( $lines[0] ) < 4096 + 200 && str_ends_with( $lines[0], '...(cut)' ) === true && preg_match( '/^[\x20-\x7e]*$/D', $lines[0] ) === 1
		&& str_starts_with( $lines[0], 'Backup: 1 file(s) have a name the archive cannot carry and are left out of the archive: assets/\\xff' ) === true && count( (array) ( namesStamp( namesRead( $appData, $id ) )['unfit'] ?? [] ) ) === 1 );
}
else
	echo "  skip - not run: the name of bytes that are no utf-8: this file system does not take them\n";

// Names that look like an entry of the log, or hold a line break, make no second entry
$hostile	= [ "private/assets/a\n<?php exit; ?>', 'type' => 1 ], [ 'message' => 'x.css" => 'a', "private/assets/b\r\nBackup: 1 file(s) have a name the archive cannot carry.css" => 'b' ];
$appData	= namesProject( 'backup-names-hostile', $hostile );
ninoWarnings();
$unfit		= [];
$id				= \Nino\Modules\Backups::now( $appData, $held, $unfit );
$warned		= ninoWarnings();
$lines		= array_values( array_filter( $warned, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );

check( 'names that look like an entry of the log and hold line breaks make no second entry: the run has one entry, one line of printable characters, and the stamp holds both names as they are',
	is_string( $id ) === true && count( $warned ) === 1 && count( $lines ) === 1 && preg_match( '/^[\x20-\x7e]*$/D', $lines[0] ) === 1 && count( (array) ( namesStamp( namesRead( $appData, $id ) )['unfit'] ?? [] ) ) === 2 );

// A run whose archive cannot be compressed says nothing of names: the entry is raised where the archive is made
$appData	= namesProject( 'backup-names-gz' );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Backup::$packing = static function( string $phase, int $try, string $name = '' ): void {

	if( $phase === 'written' )
		mkdir( $name. '.gz' );
};

$unfit		= [ 'left over' ];
$tar			= $sandbox. '/gz.tar';
$thrown		= null;
ninoWarnings();

try {
	\Nino\Backup::pack( $appData, [ $sandbox. '/private/assets/dot.css.' => 'assets/dot.css.', $sandbox. '/private/assets/dot.css.' => "assets/a\nb.css" ], $tar, [], $held, $packed, $unfit );
}
catch( \Throwable $caught ) {
	$thrown = $caught;
}

$lines		= ninoWarnings();
\Nino\Backup::$packing = null;
@rmdir( $tar. '.gz' );

check( 'a run whose archive cannot be compressed ends in an exception, hands back no file as one that was left out and says nothing of names in the log', $thrown !== null && $unfit === [] && array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );

// --- A tar that holds fewer entries than it was given, because names were cut to one ----------------------------------------------------------

echo "\nNames that the tar cuts to one name\n";

$cases		= [
	'one name that the tar cuts'													=> [ 'private/assets/q?x.css' => 'cut', 'private/assets/fit.css' => 'fit' ],
	'two names cut to two names'													=> [ 'private/assets/q?x.css' => 'cut 1', 'private/assets/r?y.css' => 'cut 2', 'private/assets/fit.css' => 'fit' ],
	'two names cut to one name'														=> [ 'private/assets/q?x.css' => 'cut 1', 'private/assets/q?y.css' => 'cut 2', 'private/assets/fit.css' => 'fit' ],
	'a name cut to the name of a file that is there'			=> [ 'private/assets/q?x.css' => 'cut', 'private/assets/q' => 'the file of that name', 'private/assets/fit.css' => 'fit' ],
	'a folder cut, with two files below it'								=> [ 'private/assets/d?r/a.css' => 'cut 1', 'private/assets/d?r/b.css' => 'cut 2', 'private/assets/fit.css' => 'fit' ],
];

foreach( $cases as $label => $case ) {

	// The rule is told that every name is carried, as the rule of another version of php would be: the tar cuts the names with a question mark
	$appData	= namesProject( 'backup-names-cuts', $case );
	\Nino\Backup::$carrying = static fn( string $name ): bool => true;

	ninoWarnings();
	$unfit		= [];
	$held			= [];
	$id				= \Nino\Modules\Backups::now( $appData, $held, $unfit );
	$lines		= array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );
	\Nino\Backup::$carrying = null;

	$archive	= is_string( $id ) === true ? namesRead( $appData, $id ) : [];
	$stamp		= namesStamp( $archive );
	$cut			= array_values( array_filter( array_keys( $case ), static fn( string $file ): bool => str_contains( $file, '?' ) === true ) );
	$cut			= array_map( 'namesArchived', $cut );
	$fit			= array_filter( $case, static fn( string $file ): bool => str_contains( $file, '?' ) === false, ARRAY_FILTER_USE_KEY );
	$told			= $unfit;
	$stamped	= (array) ( $stamp['unfit'] ?? [] );

	sort( $cut );
	sort( $told );
	sort( $stamped );

	check( 'with the rule told that every name is carried, a backup with '. $label. ' is made, each file that the tar cannot carry is named in the answer and the stamp, and no entry of a cut name stands in the archive',
		is_string( $id ) === true && $told === $cut && $stamped === $cut && count( $lines ) === 1 && array_diff( array_keys( $archive ), array_merge( [ 'nino.php', 'config.php' ], array_map( 'namesArchived', array_keys( $fit ) ), array_map( 'namesArchived', array_keys( namesFit() ) ) ) ) === [] );
	$bytes = true;

	foreach( $fit as $file => $content )
		$bytes = $bytes && ( $archive[namesArchived( $file )] ?? null ) === $content;

	check( '...and every file that the tar carries is in the archive with its own bytes - the file that a cut name fell onto among them -, and nothing else of the project is missing',
		is_string( $id ) === true && $bytes === true && array_diff( array_map( 'namesArchived', array_keys( namesFit() ) ), array_keys( $archive ) ) === [] && isset( $archive['assets/q?x.css'] ) === false && isset( $archive['assets/q?y.css'] ) === false && isset( $archive['assets/d'] ) === false );
}

// The damages of the tar of a run, as the read-back finds them with the seam in place: the entries it lacks come back whole when they are asked, so the tar lost them, and the run is a write that failed
$appData	= namesProject( 'backup-names-cuts-damaged', [ 'private/assets/fit.css' => 'archived' ] );
\Nino\Backup::$carrying = static fn( string $name ): bool => true;

foreach( [ 'cut inside a header' => static function( string $tar ): void { file_put_contents( $tar, substr( (string) file_get_contents( $tar ), 0, 700 ) ); },
		'whole, with its first entry only' => static function( string $tar ): void { file_put_contents( $tar, namesTarEntries( $tar )[0]. str_repeat( "\0", 1024 ) ); },
		'emptied' => static function( string $tar ): void { file_put_contents( $tar, '' ); } ] as $label => $damage ) {

	$done	= false;

	\Nino\Backup::$packing = static function( string $phase, int $try, string $tar = '' ) use ( $damage, &$done ): void {

		if( $phase === 'written' && $done === false ) {
			$done = true;
			$damage( $tar );
		}
	};

	ninoWarnings();
	$unfit	= [];
	$result	= \Nino\Modules\Backups::now( $appData, $held, $unfit );
	$lines	= ninoWarnings();

	check( 'a tar that is '. $label. ', with the rule told that every name is carried, is a write that failed: no archive and no file named', $done === true && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write' && $unfit === []
		&& array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );
}

\Nino\Backup::$packing = null;

// A name that the tar lacks and that cannot be asked of PharData - the scratch tar cannot be made - is a write that failed as well, and no file is named
$appData	= namesProject( 'backup-names-probe', [ 'private/assets/q?x.css' => 'cut', 'private/assets/fit.css' => 'fit' ] );
$sandbox	= ninoSandboxDir( $appData );
$folders	= [];

\Nino\Backup::$carrying = static fn( string $name ): bool => true;
\Nino\Backup::$packing = static function( string $phase, int $try, string $probe = '' ) use ( &$folders ): void {

	if( $phase === 'probe' && @mkdir( $probe ) === true )
		$folders[] = $probe;
};

ninoWarnings();
$unfit		= [];
$result		= \Nino\Modules\Backups::now( $appData, $held, $unfit );
$lines		= ninoWarnings();
\Nino\Backup::$carrying = null;
\Nino\Backup::$packing = null;

foreach( $folders as $folder )
	@rmdir( $folder );

check( 'a name that cannot be asked of PharData is a write that failed: backups_write, no archive, no file named', count( $folders ) === 1 && is_array( $result ) === true && ( $result[2] ?? '' ) === 'backups_write' && $unfit === []
	&& glob( \Nino\Modules\Backups::dir( $appData ). '/[0-9]*.php' ) === [] && array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) === [] );

// --- An archive that cannot be published ---------------------------------------------------------------------------------------------------------

echo "\nAn archive that is not published\n";

/** Folders where an archive of the id of the second of the run may be put - from the second the test read before it started the run to the one after this: its name is a folder and the archive cannot be published. The paths, for namesUnblock() */
function namesBlock( array &$appData, string $prefix, string $suffix, int $from ): array {

	$made = [];

	for( $second = $from; $second <= time() + 1; $second++ ) {

		$path = \Nino\Modules\Backups::dir( $appData ). '/'. $prefix. date( 'Y-m-d-His', $second ). $suffix. '.php';

		if( file_exists( $path ) === false && @mkdir( $path ) === true )
			$made[] = $path;
	}

	return $made;
}

function namesUnblock( array $made ): void {
	foreach( $made as $path )
		@rmdir( $path );
}

/** The lines about files an archive cannot carry among what a run raised */
function namesCannot( array $lines ): array {
	return array_values( array_filter( $lines, static fn( string $line ): bool => str_contains( $line, 'cannot carry' ) === true ) );
}

$appData	= namesProject( 'backup-names-publish', [ 'private/assets/a?b.css' => 'unfit' ] );
$sandbox	= ninoSandboxDir( $appData );
$blocked	= [];

// The daily archive: a name that is a folder where it goes is a failure of the run, which is logged, and no archive is there to say what it lacks
$appData['./nino/backups/today'] = '2026-01-02';
$path		= \Nino\Modules\Backups::dir( $appData ). '/2026-01-02.php';
$packing = static function( string $phase ) use ( &$appData, $path, &$blocked ): void {

	if( $phase === 'written' && is_dir( $path ) === false )
		$blocked[] = @mkdir( $path ) === true ? $path : '';
};

\Nino\Modules\Backups::dir( $appData );
\Nino\Backup::$packing = $packing;
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
$lines	= ninoWarnings();
\Nino\Backup::$packing = null;

check( 'a daily run that cannot publish its archive is a failure of the run, and says nothing of the files the archive would have lacked',
	$blocked === [ $path ] && is_dir( $path ) === true && array_filter( $lines, static fn( string $line ): bool => str_starts_with( $line, 'Backup failed: ' ) === true ) !== [] && namesCannot( $lines ) === [] );

@rmdir( $path );
unset( $appData['./nino/backups/today'] );
ninoWarnings();
\Nino\Modules\Backups::maybeRun( $appData );
$lines	= namesCannot( ninoWarnings() );

check( '...and the run that does publish it says so in one line', count( $lines ) === 1 && str_contains( $lines[0], 'assets/a?b.css' ) === true );

// The archive made by hand
$made		= [];
$from		= time();
\Nino\Backup::$packing = static function( string $phase ) use ( &$appData, &$made, $from ): void {

	if( $phase === 'written' && $made === [] )
		$made = namesBlock( $appData, '', \Nino\Modules\Backups::MANUAL_SUFFIX, $from );
};

ninoWarnings();
$result	= \Nino\Modules\Backups::now( $appData );
$lines	= ninoWarnings();
\Nino\Backup::$packing = null;
namesUnblock( $made );

check( 'an archive made by hand that cannot be published is a failure that names no file, and the log has no line of the files it would have lacked', $made !== [] && is_array( $result ) === true && namesCannot( $lines ) === [] );

// The safety snapshot of a restore
$id			= (string) \Nino\Modules\Backups::now( $appData );
$made		= [];
namesSnapshotsGone( $appData );
$from		= time();
\Nino\Backup::$packing = static function( string $phase ) use ( &$appData, &$made, $from ): void {

	if( $phase === 'written' && $made === [] )
		$made = namesBlock( $appData, 'pre-restore-', '', $from );
};

ninoWarnings();
$notice	= null;
$result	= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$lines	= ninoWarnings();
\Nino\Backup::$packing = null;
namesUnblock( $made );

check( 'a restore whose safety snapshot cannot be published does not begin, and the log has no line of the files the snapshot would have lacked', $made !== [] && is_array( $result ) === true && $result[0] === 500 && namesCannot( $lines ) === [] );

namesSnapshotsGone( $appData );
ninoWarnings();
$result	= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$lines	= namesCannot( ninoWarnings() );

check( '...and the one whose snapshot is published says so in one line', $result === true && count( $lines ) === 1 && str_contains( $lines[0], 'assets/a?b.css' ) === true );

// --- A file that the archive left out for its name, and the project has --------------------------------------------------------------------------

echo "\nA file that the archive left out for its name\n";

// An archive of a kernel that carried fewer names leaves a file out that this kernel packs into the safety snapshot: the stamp says so, and the restore takes nothing away
// that the archive only left out. What was made after the archive and is no part of it is removed, which shows the removal ran
$appData	= namesProject( 'backup-names-stamped', [ 'private/assets/zz-old.css' => 'archived: left out', 'private/assets/fit.css' => 'archived: fit' ] );
$sandbox	= ninoSandboxDir( $appData );

\Nino\Backup::$carrying = static fn( string $name ): bool => $name !== 'assets/zz-old.css';
$id				= (string) \Nino\Modules\Backups::now( $appData );
\Nino\Backup::$carrying = null;

file_put_contents( $sandbox. '/private/assets/zz-old.css', 'LIVE: left out' );
file_put_contents( $sandbox. '/private/assets/fit.css', 'LIVE: fit' );
file_put_contents( $sandbox. '/private/assets/made-after.css', 'LIVE: made after the archive' );
namesSnapshotsGone( $appData );

$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );

check( 'a restore of an archive whose stamp says it left a file out for its name, where this kernel carries the name, leaves that file as it lies and puts back the others',
	$result === true && file_get_contents( $sandbox. '/private/assets/zz-old.css' ) === 'LIVE: left out' && file_get_contents( $sandbox. '/private/assets/fit.css' ) === 'archived: fit' );
check( '...and removes the file that was made after the archive and is no part of it', is_file( $sandbox. '/private/assets/made-after.css' ) === false && ( $notice['removed'] ?? 0 ) === 1 );

// --- An entry of the archive without a file of the project --------------------------------------------------------------------------------------

echo "\nAn entry of the archive that the project has no file of\n";

$appData	= namesProject( 'backup-names-nolive', [ 'private/assets/zz-reject.css' => 'archived: rejected', 'private/assets/fit.css' => 'archived: fit' ] );
$sandbox	= ninoSandboxDir( $appData );
$id				= (string) \Nino\Modules\Backups::now( $appData );

unlink( $sandbox. '/private/assets/zz-reject.css' );
file_put_contents( $sandbox. '/private/assets/fit.css', 'LIVE: fit' );
namesSnapshotsGone( $appData );
\Nino\Backup::$carrying = static fn( string $name ): bool => $name !== 'assets/zz-reject.css';
ninoWarnings();
$notice		= null;
$result		= \Nino\Modules\Backups\Admin::restore( $appData, $id, $notice );
$lines		= ninoWarnings();
\Nino\Backup::$carrying = null;

check( 'an entry of the archive whose name this kernel does not carry, where the project has no such file, is not put back and the answer names it, as the log does', $result === true && is_file( $sandbox. '/private/assets/zz-reject.css' ) === false
	&& file_get_contents( $sandbox. '/private/assets/fit.css' ) === 'archived: fit' && ( $notice['code'] ?? '' ) === 'backups_unfit' && str_contains( (string) ( $notice['unfit'] ?? '' ), 'assets/zz-reject.css' ) === true
	&& in_array( 'Restore: 1 file(s) have a name the archive cannot carry and are not put back (a file of the project of that name stays as it lies): assets/zz-reject.css', $lines, true ) === true );

ninoDone( $appData );
