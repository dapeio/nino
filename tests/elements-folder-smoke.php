<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	elements-folder-smoke.php	Dependency-free smoke test for the folder of an element's pictures
 *											(images/elements/<type>/<uri>/): deleting an element or an element type takes
 *											the folder with its last picture, and never a folder that holds anything else.
 *											Runs against an isolated sandbox directory, never touches the real project data.
 *
 *	Usage: php tests/elements-folder-smoke.php
 */

require __DIR__. '/harness.php';

/**
 *	The panel's upload of a small picture, as a request of its own
 *
 *	@param		array 		&$appData
 *	@param		array 		$data					type, uri, locale, key
 *
 *	@return		string										The filename below /images/ the upload answered
 */
function uploadFor( array &$appData, array $data ): string {

	$image = imagecreatetruecolor( 300, 150 );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 0, 0, 200 ) );

	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	imagejpeg( $image, $path, 90 );
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'probe', 'size' => (int) filesize( $path ) ];

	try {
		[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiUploadImage' ], $data );
	}
	finally {
		@unlink( $path );
	}

	return $status === 200 ? (string) ( $body['filename'] ?? '' ) : '';
}

// The second process: the delete of an element whose folder keeps a file, under the handler of errors a request has
// (\Nino\Runtime::handleError(), which ends the request on a warning php raised itself). The line "survived" is not printed by a
// process that ended in the delete
if( ( $argv[1] ?? '' ) === 'child' ) {

	$appData = ninoSandbox( 'elements-folder-child' );
	set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

	\Nino\Elements::insertElementType( $appData, '/kept', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
	\Nino\Elements::insertElement( $appData, '/kept/one', [ 'photo' => 'elements/kept/one/photo.40x40.jpg' ], '*' );
	\Nino\Filesystem::putFileContent( $appData, '/images/elements/kept/one/photo.40x40.jpg', 'bytes' );
	\Nino\Filesystem::putFileContent( $appData, '/images/elements/kept/one/notes.txt', 'mine' );

	echo "before\n";
	echo 'removed:'. json_encode( \Nino\Elements::remove( $appData, 'kept', 'one' ) ). "\n";
	echo 'survived:'. json_encode( [ is_file( ninoSandboxDir( $appData ). '/public/images/elements/kept/one/notes.txt' ), is_file( ninoSandboxDir( $appData ). '/public/images/elements/kept/one/photo.40x40.jpg' ) ] ). "\n";
	exit( 0 );
}

// The second process of a race: the upload of a picture for an element that is created anew while a delete of the element has written
// its type file and not yet taken its pictures. It holds the lock of the type file, writes the bytes of the picture, waits until the
// delete waits for the lock (a blocked flock of its pid in /proc/locks) or has taken the file already - at most 30 seconds -, names the
// picture in the type file and lets the lock go. Arguments: racer, the sandbox, the pid of the delete, the type, the picture
if( ( $argv[1] ?? '' ) === 'racer' ) {

	[ , , $project, $parent, $type, $file ] = $argv;
	$appData = [ './nino/uid' => $project ];
	\Nino\AppData::prepare( $appData );

	foreach( [ 'path' => $project, 'configpath' => $project. '/private', 'contentpath' => $project. '/private', 'publicpath' => $project. '/public' ] as $name => $path )
		$appData['./nino/filesystem/'. $name] = $path;

	$appData['/nino/locales/native']		= 'de_DE';
	$appData['/nino/locales/available']	= [ 'de_DE', 'en_US' ];
	$appData['/nino/dir']								= '';
	$appData['/nino/modules']						= [];

	$locked	= \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' );
	$path		= $project. '/public/images/'. $file;
	file_put_contents( $path, 'new upload' );
	echo ( $locked === true ? 'held' : 'nolock' ). "\n";
	fflush( STDOUT );

	$until	= microtime( true ) + 30;
	$seen		= 'timeout';

	while( microtime( true ) < $until ) {

		clearstatcache();

		if( is_file( $path ) === false ) {
			$seen = 'deleted';
			break;
		}

		foreach( file( '/proc/locks' ) ?: [] as $line )
			if( str_contains( $line, '->' ) === true && preg_match( '/\s'. $parent. '\s/', $line ) === 1 ) {
				$seen = 'waiting';
				break 2;
			}

		usleep( 1000 );
	}

	$typeData = \Nino\Filesystem::getFileContent( $appData, '/elements/'. $type. '.php' );
	$typeData['*']['x'] = [ 'photo' => $file ];
	\Nino\Filesystem::putFileContent( $appData, '/elements/'. $type. '.php', $typeData, true );
	\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
	echo $seen. "\n";
	exit( 0 );
}

$appData = ninoSandbox( 'elements-folder' );
$sandbox = ninoSandboxDir( $appData );
$appData['/nino/images/webp'] = false;

echo "Sandbox: $sandbox\n\n";

ninoUser( $appData, 'dev@example.com' );

$images		= $sandbox. '/public/images';
$folder		= static fn( string $type, string $uri = '' ): string => $images. '/elements/'. $type. ( $uri === '' ? '' : '/'. $uri );
$list			= static fn( string $dir ): array => is_dir( $dir ) === true ? array_values( array_diff( scandir( $dir ), [ '.', '..' ] ) ) : [];

\Nino\Elements::insertElementType( $appData, '/folders', [
	'title'	=> [ 'type' => 'string' ],
	'photo'	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	'banner'	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
] );
$target = static fn( string $uri, string $key = 'photo' ): array => [ 'type' => 'folders', 'uri' => $uri, 'locale' => 'de_DE', 'key' => $key ];

/**	An element with a picture in each of its two image fields, stored by the panel's own upload */
$pictured = static function( string $uri ) use ( &$appData, $target ): array {

	\Nino\Elements::insertElement( $appData, '/folders/'. $uri, [ 'title' => 'T' ], '*' );
	$names = [ uploadFor( $appData, $target( $uri, 'photo' ) ), uploadFor( $appData, $target( $uri, 'banner' ) ) ];

	return $names;
};

// --- Element delete -------------------------------------------------------

echo "Elements::remove - the folder of the pictures\n";

[ $photo, $banner ] = $pictured( 'gone' );
check( 'an upload stores the pictures of an element in a folder of the element', $photo !== '' && $banner !== '' && dirname( $photo ) === 'elements/folders/gone' && dirname( $banner ) === 'elements/folders/gone' && count( $list( $folder( 'folders', 'gone' ) ) ) === 2 );

[ $keepPhoto, $keepBanner ] = $pictured( 'kept' );
$removed = \Nino\Elements::remove( $appData, 'folders', 'gone' );
check( 'deleting the element: ok, and its pictures are gone', $removed === [ 'ok' => true ] && is_file( $images. '/'. $photo ) === false && is_file( $images. '/'. $banner ) === false );
check( '...and so is the folder of the element', is_dir( $folder( 'folders', 'gone' ) ) === false );
check( '...while the folder of another element and the folder of the type stay with their pictures', is_file( $images. '/'. $keepPhoto ) === true && is_file( $images. '/'. $keepBanner ) === true && is_dir( $folder( 'folders' ) ) === true );

// A file nobody owns lies in the folder: the pictures go, the folder and the file stay
[ $photo, $banner ] = $pictured( 'strange' );
file_put_contents( $folder( 'folders', 'strange' ). '/notes.txt', 'mine' );
ninoWarnings();
\Nino\Elements::remove( $appData, 'folders', 'strange' );
$strangeWarnings = ninoWarnings();
check( 'deleting an element whose folder holds a file of its own: the pictures are gone, the folder stays with the file', is_file( $images. '/'. $photo ) === false && $list( $folder( 'folders', 'strange' ) ) === [ 'notes.txt' ] && (string) file_get_contents( $folder( 'folders', 'strange' ). '/notes.txt' ) === 'mine' );
check( '...and the refused removal of the folder raises no warning, which the handler of a request ends the request on', $strangeWarnings === [] );

foreach( [ 'a hidden file' => '.hidden', 'a folder' => 'inner', 'a link to a folder' => 'link' ] as $what => $entry ) {

	$uri = 'holds-'. preg_replace( '/[^a-z]/', '', $what );
	[ $photo ] = $pictured( $uri );
	$elsewhere = $sandbox. '/elsewhere-'. $uri;
	mkdir( $elsewhere );

	if( $entry === '.hidden' )
		file_put_contents( $folder( 'folders', $uri ). '/'. $entry, 'x' );
	elseif( $entry === 'inner' )
		mkdir( $folder( 'folders', $uri ). '/'. $entry );
	else
		symlink( $elsewhere, $folder( 'folders', $uri ). '/'. $entry );

	\Nino\Elements::remove( $appData, 'folders', $uri );
	check( 'deleting an element whose folder holds '. $what. ': the picture is gone and the folder stays with it', is_file( $images. '/'. $photo ) === false && $list( $folder( 'folders', $uri ) ) === [ $entry ] && is_dir( $elsewhere ) === true );
}

// An upload of the same name for an element that is created anew, while the delete waits: the delete takes its pictures under the lock of
// the type file, so an upload that holds the lock and names the picture keeps it. A real second process holds the lock from the hook
// of the delete, which runs once the element is gone from its file, and lets it go once the delete waits for it
if( is_readable( '/proc/locks' ) === false )
	echo "  skip - a delete while a second process uploads the same name: /proc/locks is not there, and it is what tells that the delete waits\n";
else
	foreach( [ 'raced' => false, 'raced-throw' => true ] as $raceType => $raceThrows ) {

		$racePicture = 'elements/'. $raceType. '/x/photo.40x40.jpg';
		\Nino\Elements::insertElementType( $appData, '/'. $raceType, [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
		\Nino\Elements::insertElement( $appData, '/'. $raceType. '/x', [ 'photo' => $racePicture ], '*' );
		mkdir( $folder( $raceType, 'x' ), 0777, true );
		file_put_contents( $images. '/'. $racePicture, 'old upload' );

		$racer = null;
		$racerPipes = [];
		\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, mixed &$data ) use ( $raceType, $raceThrows, $sandbox, $racePicture, &$racer, &$racerPipes ): mixed {

			if( ( $data['operation'] ?? '' ) !== 'delete' || ( $data['type'] ?? '' ) !== '/'. $raceType )
				return $data;

			$racer = proc_open( [ PHP_BINARY, __FILE__, 'racer', $sandbox, (string) getmypid(), $raceType, $racePicture ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $racerPipes );
			fgets( $racerPipes[1] );

			if( $raceThrows === true )
				throw new \RuntimeException( 'hook threw' );

			return $data;
		} );

		try {
			$removed = \Nino\Elements::remove( $appData, $raceType, 'x' );
		}
		catch( \RuntimeException $e ) {
			$removed = [ 'ok' => true ];
		}

		$racerSaid = is_resource( $racer ) === true ? stream_get_contents( $racerPipes[1] ) : '';
		is_resource( $racer ) === true && proc_close( $racer );
		unset( $appData['./nino/elements/cache'] );
		$racerElement = \Nino\Elements::getElement( $appData, '/'. $raceType. '/x', '*' );
		check( 'a delete'. ( $raceThrows === true ? ' whose committed hook throws' : '' ). ' while a second process uploads the same name for the element created anew: the second process saw the delete wait, the new upload stays and is named', $removed === [ 'ok' => true ] && trim( $racerSaid ) === 'waiting' && is_array( $racerElement ) === true && ( $racerElement['photo'] ?? '' ) === $racePicture && @file_get_contents( $images. '/'. $racePicture ) === 'new upload' );
	}

// A file that arrives between the delete of the picture and the removal of the folder - an upload of a second request - is not lost: the
// hook of the delete runs once the element is gone from its file and before the pictures are taken out
\Nino\Elements::insertElementType( $appData, '/late', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
\Nino\Elements::insertElement( $appData, '/late/one', [ 'photo' => '' ], '*' );
$latePhoto = uploadFor( $appData, [ 'type' => 'late', 'uri' => 'one', 'locale' => 'de_DE', 'key' => 'photo' ] );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, mixed &$data ) use ( $folder ): mixed {
	file_put_contents( $folder( 'late', 'one' ). '/arrived.jpg', 'new' );
	return $data;
} );
$removed = \Nino\Elements::remove( $appData, 'late', 'one' );
check( 'deleting an element while a file arrives in its folder: ok, the picture is gone and the file that arrived stays', $removed === [ 'ok' => true ] && is_file( $images. '/'. $latePhoto ) === false && $list( $folder( 'late', 'one' ) ) === [ 'arrived.jpg' ] );

// A save that empties an image field takes its picture, and the folder with the last one
\Nino\Elements::insertElement( $appData, '/folders/emptied', [ 'title' => 'T' ], '*' );
$emptied = [ uploadFor( $appData, $target( 'emptied', 'photo' ) ), uploadFor( $appData, $target( 'emptied', 'banner' ) ) ];
$saved = \Nino\Elements::save( $appData, 'folders', 'emptied', 'de_DE', [ 'photo' => '' ] );
check( 'a save that empties one of two image fields: ok, its picture is gone, the other picture and the folder stay', ( $saved['ok'] ?? false ) === true && is_file( $images. '/'. $emptied[0] ) === false && $list( $folder( 'folders', 'emptied' ) ) === [ basename( $emptied[1] ) ] );
$saved = \Nino\Elements::save( $appData, 'folders', 'emptied', 'de_DE', [ 'banner' => '' ] );
check( '...a save that empties the other: ok, the picture is gone and so is the folder', ( $saved['ok'] ?? false ) === true && is_dir( $folder( 'folders', 'emptied' ) ) === false );
\Nino\Elements::insertElement( $appData, '/folders/emptied2', [ 'title' => 'T' ], '*' );
$emptied = [ uploadFor( $appData, $target( 'emptied2', 'photo' ) ), uploadFor( $appData, $target( 'emptied2', 'banner' ) ) ];
file_put_contents( $folder( 'folders', 'emptied2' ). '/notes.txt', 'mine' );
ninoWarnings();
$saved = \Nino\Elements::save( $appData, 'folders', 'emptied2', 'de_DE', [ 'photo' => '', 'banner' => '' ] );
check( 'a save that empties both fields of an element whose folder holds a file of its own: ok, the pictures are gone, the folder stays with the file, no warning', ( $saved['ok'] ?? false ) === true && $list( $folder( 'folders', 'emptied2' ) ) === [ 'notes.txt' ] && ninoWarnings() === [] );

// A picture another element names stays with its folder
[ $sharedPhoto ] = $pictured( 'owner' );
\Nino\Elements::insertElement( $appData, '/folders/borrower', [ 'photo' => $sharedPhoto ], '*' );
\Nino\Elements::remove( $appData, 'folders', 'owner' );
check( 'deleting an element whose picture another element names: the picture and its folder stay', is_file( $images. '/'. $sharedPhoto ) === true && is_dir( $folder( 'folders', 'owner' ) ) === true );

// Names that are not of the folder of an element
\Nino\Elements::insertElementType( $appData, '/olds', [ 'photo' => [ 'type' => 'image' ] ] );
mkdir( $folder( 'olds' ), 0777, true );
mkdir( $folder( 'olds', 'deep/er' ), 0777, true );
file_put_contents( $folder( 'olds' ). '/old.jpg', 'old' );
file_put_contents( $folder( 'olds', 'deep/er' ). '/two.jpg', 'two' );
file_put_contents( $images. '/foreign.png', 'foreign' );
\Nino\Elements::insertElement( $appData, '/olds/a', [ 'photo' => 'elements/olds/old.jpg' ], '*' );
\Nino\Elements::insertElement( $appData, '/olds/b', [ 'photo' => 'elements/olds/deep/er/two.jpg' ], '*' );
\Nino\Elements::insertElement( $appData, '/olds/c', [ 'photo' => 'foreign.png' ], '*' );
foreach( [ 'a', 'b', 'c' ] as $uri )
	\Nino\Elements::remove( $appData, 'olds', $uri );
check( 'deleting an element with a picture of an earlier name: the picture goes, the folder of the type stays', is_file( $folder( 'olds' ). '/old.jpg' ) === false && is_dir( $folder( 'olds' ) ) === true );
check( '...a picture two levels below the type goes with no folder taken: both folders stay', is_file( $folder( 'olds', 'deep/er' ). '/two.jpg' ) === false && is_dir( $folder( 'olds', 'deep/er' ) ) === true );
check( '...and a picture outside the folder of the type is not the type\'s to remove: it stays', is_file( $images. '/foreign.png' ) === true && is_dir( $images ) === true );

// --- Type delete ----------------------------------------------------------

echo "Types::apiDelete - the folders of the pictures\n";

\Nino\Elements::insertElementType( $appData, '/typed', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
\Nino\Elements::insertElementType( $appData, '/neighbour', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
$typedFiles = [];
foreach( [ 'one', 'two' ] as $uri ) {
	\Nino\Elements::insertElement( $appData, '/typed/'. $uri, [ 'photo' => '' ], '*' );
	$typedFiles[] = uploadFor( $appData, [ 'type' => 'typed', 'uri' => $uri, 'locale' => 'de_DE', 'key' => 'photo' ] );
}
\Nino\Elements::insertElement( $appData, '/neighbour/one', [ 'photo' => '' ], '*' );
$neighbourFile = uploadFor( $appData, [ 'type' => 'neighbour', 'uri' => 'one', 'locale' => 'de_DE', 'key' => 'photo' ] );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'typed', 'confirm' => 'typed' ] );
check( 'deleting a type: 200, and its pictures are gone', $status === 200 && is_file( $images. '/'. $typedFiles[0] ) === false && is_file( $images. '/'. $typedFiles[1] ) === false );
check( '...with the folder of each element and the folder of the type', is_dir( $folder( 'typed', 'one' ) ) === false && is_dir( $folder( 'typed', 'two' ) ) === false && is_dir( $folder( 'typed' ) ) === false );
check( '...while the folder of another type and its picture stay, and so does images/elements', is_file( $images. '/'. $neighbourFile ) === true && is_dir( $folder( 'neighbour', 'one' ) ) === true && is_dir( $images. '/elements' ) === true );

// Anything else in a folder keeps it and the folders above it
\Nino\Elements::insertElementType( $appData, '/typed2', [ 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ] ] );
$typed2 = [];
foreach( [ 'one', 'two' ] as $uri ) {
	\Nino\Elements::insertElement( $appData, '/typed2/'. $uri, [ 'photo' => '' ], '*' );
	$typed2[$uri] = uploadFor( $appData, [ 'type' => 'typed2', 'uri' => $uri, 'locale' => 'de_DE', 'key' => 'photo' ] );
}
file_put_contents( $folder( 'typed2', 'one' ). '/notes.txt', 'mine' );
file_put_contents( $folder( 'typed2' ). '/old-name.jpg', 'old' );
mkdir( $folder( 'typed2', 'a/b' ), 0777, true );
file_put_contents( $folder( 'typed2', 'a/b' ). '/p.jpg', 'deep' );
\Nino\Elements::insertElement( $appData, '/typed2/three', [ 'photo' => 'elements/typed2/a/b/p.jpg' ], '*' );
ninoWarnings();
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'typed2', 'confirm' => 'typed2' ] );
check( 'deleting a type whose element folder holds a file of its own: 200, the pictures are gone, the folder stays with the file', $status === 200 && is_file( $images. '/'. $typed2['one'] ) === false && $list( $folder( 'typed2', 'one' ) ) === [ 'notes.txt' ] );
check( '...the folder of the element that holds nothing else is gone', is_dir( $folder( 'typed2', 'two' ) ) === false );
check( '...a picture two levels below the type goes with no folder taken: both stay', is_file( $folder( 'typed2', 'a/b' ). '/p.jpg' ) === false && is_dir( $folder( 'typed2', 'a/b' ) ) === true );
check( '...and the folder of the type stays with the file of an earlier name and the folders with a file or a folder in them', $list( $folder( 'typed2' ) ) === [ 'a', 'old-name.jpg', 'one' ] );
check( '...none of these removals raised a warning', ninoWarnings() === [] );

// A type with no picture stored under the folder scheme
\Nino\Elements::insertElementType( $appData, '/bare', [ 'title' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElement( $appData, '/bare/one', [ 'title' => 'T' ], '*' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'bare', 'confirm' => 'bare' ] );
check( 'deleting a type with no pictures: 200, and nothing is made or taken below images', $status === 200 && is_dir( $folder( 'bare' ) ) === false && is_file( $images. '/foreign.png' ) === true );

// The process of a request, with its own handler of errors: a refused removal of a folder that is not empty is no error
$child = proc_open( [ PHP_BINARY, __FILE__, 'child' ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
$said = stream_get_contents( $pipes[1] );
stream_get_contents( $pipes[2] );
fclose( $pipes[1] );
fclose( $pipes[2] );
proc_close( $child );
check( 'deleting an element whose folder keeps a file, in a process with the handler of errors of a request: the delete is ok, the process survives, the file stays and the picture is gone', str_contains( $said, "removed:{\"ok\":true}\n" ) && str_contains( $said, "survived:[true,false]\n" ) );

echo "\n";

ninoDone( $appData );
