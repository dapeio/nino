<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-elements-smoke.php	Dependency-free smoke test for the element panels of the workbench:
 *											the element-type editor - apiSave must not clobber a type's content -,
 *											the content of an element, the Translations round trip of Text and
 *											Elements, and the activity log those writes go to. Runs against an
 *											isolated sandbox directory, never touches the real project data.
 *
 *	Usage: php tests/admin-elements-smoke.php
 */

require __DIR__. '/harness.php';

/**
 *	Dispatch one action directly against a Dev\* module class
 *
 *	A copy of the helper in admin-system-smoke.php, which the other admin suites
 *	carry as well: it is no helper the harness should hold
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

/** The app data of a second process on the sandbox of the suite: another request, with nothing of what this one read */
function peerApp( string $sandbox ): array {

	$peer = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $peer );

	$peer['./nino/filesystem/path']				= $sandbox;
	$peer['./nino/filesystem/configpath']	= $sandbox. '/private';
	$peer['./nino/filesystem/contentpath']	= $sandbox. '/private';
	$peer['./nino/filesystem/publicpath']	= $sandbox. '/public';
	$peer['./nino/locales/current']				= 'de_DE';
	$peer['/nino/locales/native']					= 'de_DE';
	$peer['/nino/locales/available']			= [ 'de_DE', 'en_US' ];
	$peer['/nino/dir']										= '';
	$peer['/nino/modules']								= [];
	$peer['/nino/install/texts']					= \Nino\VERSION;
	$peer['./nino/test/sandbox']					= $sandbox;

	return $peer;
}

/**
 *	The panel's upload of a small picture, as a request of its own: a real file for $_FILES, removed whatever the upload does
 *
 *	@param		array 		&$appData
 *	@param		array 		$data					type, uri, locale, key
 *	@param		bool			$alpha				A png with transparency, which a jpeg of the same name is not
 *	@param		int				$variant			0 or 1: two pictures of other bytes
 *
 *	@return		array										[ statusCode, body, request ]
 */
function uploadPicture( array &$appData, array $data, bool $alpha = false, int $variant = 0 ): array {

	$image = imagecreatetruecolor( 300, 150 );

	if( $alpha === true ) {
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, imagecolorallocatealpha( $image, $variant > 0 ? 200 : 0, $variant > 0 ? 0 : 200, 0, 64 ) );
	}
	else
		imagefill( $image, 0, 0, imagecolorallocate( $image, $variant > 0 ? 200 : 0, 0, $variant > 0 ? 0 : 200 ) );

	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	$alpha === true ? imagepng( $image, $path ) : imagejpeg( $image, $path, 90 );
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'probe', 'size' => (int) filesize( $path ) ];

	try {
		return ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiUploadImage' ], $data );
	}
	finally {
		@unlink( $path );
	}
}

/** Whether a process waits for the lock of a type file of the sandbox: /proc/locks lists a waiter with "->" on the inode of its lock file */
function lockWaits( array &$appData, string $virtual ): bool {

	clearstatcache();
	$inode = @fileinode( \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( \Nino\Filesystem::lockKey( $appData, $virtual ) ). '.lock' );

	if( $inode === false )
		return false;

	foreach( file( '/proc/locks' ) ?: [] as $line )
		if( str_contains( $line, '->' ) === true && preg_match( '/:'. $inode. ' /', $line ) === 1 )
			return true;

	return false;
}

// The second process of a race: php admin-elements-smoke.php peer <mode> <sandbox> <json> - 'save', a save() of another request on the same
// project; 'upload', the panel's upload of a picture; 'removeimage', the panel's removal of one; 'writeafter', a write of the type file the moment its lock is let go; 'hold', the lock of a type file held until the file that says go is there, and the
// element deleted under it
if( ( $argv[1] ?? '' ) === 'peer' ) {

	$args		= json_decode( $argv[4], true );
	$peer		= peerApp( $argv[3] );

	if( $argv[2] === 'upload' ) {

		$peer['/nino/images/webp'] = false;
		ninoBoot( $peer );
		\Nino\Auth::loginUser( $peer, 'api-admin@example.com', 'correct horse battery staple' );

		[ $status, $body ] = uploadPicture( $peer, $args['data'], ( $args['alpha'] ?? false ) === true, (int) ( $args['variant'] ?? 0 ) );
		echo json_encode( [ 'status' => $status, 'body' => $body ] );
		exit( 0 );
	}

	// 'removeimage': the panel's removal of a picture
	if( $argv[2] === 'removeimage' ) {

		ninoBoot( $peer );
		\Nino\Auth::loginUser( $peer, 'api-admin@example.com', 'correct horse battery staple' );

		[ $status, $body ] = ninoCall( $peer, [ \Nino\Modules\Elements\Admin::class, 'apiRemoveImage' ], $args['data'] );
		echo json_encode( [ 'status' => $status, 'body' => $body ] );
		exit( 0 );
	}

	// 'writeafter': waits for the lock file of a type file and changes the type file at once, as a writer that waited for the lock does
	if( $argv[2] === 'writeafter' ) {

		$handle = fopen( $args['lock'], 'c' );
		flock( $handle, LOCK_EX );
		file_put_contents( $args['file'], "\n", FILE_APPEND );
		flock( $handle, LOCK_UN );
		echo 'wrote';
		exit( 0 );
	}

	if( $argv[2] === 'hold' ) {

		$file = '/elements/'. $args['type']. '.php';

		if( \Nino\Filesystem::lockFile( $peer, $file ) === false )
			exit( 1 );

		file_put_contents( $args['locked'], 'locked' );

		while( is_file( $args['go'] ) === false )
			usleep( 2000 );

		echo json_encode( \Nino\Elements::remove( $peer, $args['type'], $args['uri'] ) );
		\Nino\Filesystem::unlockFile( $peer, $file );
		exit( 0 );
	}

	$result	= \Nino\Elements::save( $peer, $args['type'], $args['uri'], $args['locale'], $args['fields'], $args['options'] ?? [] );

	echo json_encode( [ 'ok' => $result['ok'], 'code' => $result['code'] ?? '' ] );
	exit( 0 );
}

$appData = ninoSandbox( 'admin-elements' );
$sandbox = ninoSandboxDir( $appData );
mkdir( $sandbox. '/private/elements', 0777, true );

// A hand-authored-shaped type file (top-level 'title' key, real locale content) -
// apiSave must only ever touch 'title'/'model', never this real content
file_put_contents( $sandbox. '/private/elements/testtype.php', '<?php return [
	\'title\'	=> \'Test Type\',
	\'model\'	=> [ \'name\' => [ \'type\' => \'string\', \'locale\' => true ] ],
	\'*\'			=> [ \'*\' => [] ],
	\'de_DE\'	=> [ \'item1\' => [ \'name\' => \'Hallo\' ] ],
];' );

// A set-up project with one developer account, logged in - the shell serves
// the workbench, every panel action runs against this session
ninoUser( $appData, 'dev@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- ElementTypes::apiList / apiGet / apiSave / apiCreate -----------

echo "ElementTypes::apiList / apiGet / apiSave / apiCreate\n";

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiList' ] );
$types = $body['types'] ?? [];
check( 'apiList finds the sandbox type', count( $types ) === 1 && $types[0]['uri'] === 'testtype' );
check( 'apiList reports the real title', $types[0]['title'] === 'Test Type' );
check( 'apiList reports the real field count', $types[0]['fieldCount'] === 1 );
check( 'apiList exposes the allowed field types', in_array( 'image', $body['fieldTypes'] ?? [], true ) === true );
check( '...and they are the kernel\'s own list, stated once', defined( '\\Nino\\Elements::FIELD_TYPES' ) === true && \Nino\Modules\Elements\Types::FIELD_TYPES === \Nino\Elements::FIELD_TYPES && ( $body['fieldTypes'] ?? null ) === \Nino\Elements::FIELD_TYPES );
// The one place the rule lives: the editor offers a unit for the types the
// server names, and the server keeps a unit for those alone
$suffixTypes = $body['suffixTypes'] ?? null;
check( 'apiList names the types a unit applies to: every field type that renders an input a unit can sit next to', $suffixTypes === array_values( array_diff( \Nino\Modules\Elements\Types::FIELD_TYPES, [ 'boolean', 'image', 'element' ] ) ) );

// A field key with a dot in front is the kernel's ('.uri', '.lang'): refused at the request, a type that holds one already can still be saved
$typeBytes = (string) file_get_contents( $sandbox. '/private/elements/testtype.php' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], '.lang' => [ 'type' => 'string' ] ] ] );
check( 'apiSave refuses a new field whose key starts with a dot, with a code and the key, and writes nothing', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_key' && ( $body['params'] ?? null ) === [ '.lang' ] && (string) file_get_contents( $sandbox. '/private/elements/testtype.php' ) === $typeBytes );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'dotted', 'title' => 'Dotted', 'model' => [ '.uri' => [ 'type' => 'string' ] ] ] );
check( 'apiCreate refuses it as well, and no type file is made', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_key' && is_file( $sandbox. '/private/elements/dotted.php' ) === false );
// A new key of another form is refused as well, by the same code, naming the field the request posted: a null byte, a blank, markup, a path
foreach( [ "x\0y" => 'a null byte', 'a b' => 'a blank', '<b>' => 'markup', 'a/../b' => 'a path', 'ä' => 'a letter beyond ascii', 'a.' => '' ] as $odd => $why ) {
	if( $why === '' ) {
		[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], $odd => [ 'type' => 'string' ] ] ] );
		check( 'a dot inside or at the end of a key is a key', $status === 200 );
		ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
		continue;
	}
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], $odd => [ 'type' => 'string' ] ] ] );
	check( 'a new field key with '. $why. ' is refused with the code, the key and the field of the request', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_key' && ( $body['field'] ?? null ) === 'model' && ( $body['params'] ?? null ) === [ trim( $odd ) ] );
}
// A key has a length: 64 characters are one, 65 are none, and the answer names the first 64 of it and no more
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], str_repeat( 'k', 65 ) => [ 'type' => 'string' ] ] ] );
check( 'a new field key of 65 characters is refused, and the answer carries 64 of them', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_key' && ( $body['params'] ?? null ) === [ str_repeat( 'k', 64 ) ] );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], str_repeat( 'k', 64 ) => [ 'type' => 'string' ] ] ] );
check( '...and one of 64 is a key', $status === 200 );
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
$typeAfter = (string) file_get_contents( $sandbox. '/private/elements/testtype.php' );
check( '...and nothing of them reached the type file', str_contains( $typeAfter, "\0" ) === false && str_contains( $typeAfter, 'a b' ) === false && str_contains( $typeAfter, '<b>' ) === false );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'a b' => [ 'type' => 'string', 'locale' => true ] ], 'renames' => [ 'name' => 'a b' ] ] );
check( 'a rename to a key of another form is refused as a new key is, and nothing is moved', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_key' && (string) file_get_contents( $sandbox. '/private/elements/testtype.php' ) === $typeAfter );
foreach( [ 'de_DE', 'en_US' ] as $lang )
	check( 'the refusal has its sentence in '. $lang, is_string( ( require __DIR__. '/../_admin/Nino/Modules/Elements/text/'. $lang. '.php' )['[[/_admin/error/types_invalid_key]]'] ?? null ) === true );
// A new key that is a whole number is refused: PHP makes an integer array key of it, and the form lists such keys first, so the field would move to the front of the type
$keyBytes = (string) file_get_contents( $sandbox. '/private/elements/testtype.php' );
foreach( [ '5', '0', '-1', '4294967295', '9223372036854775807', '-9223372036854775808', ' 5' ] as $whole ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], $whole => [ 'type' => 'string' ], 'zeta' => [ 'type' => 'string' ] ] ] );
	check( 'a new field key of "'. $whole. '" is refused with the code, the key and the field of the request, and nothing is written', $status === 400 && ( $body['code'] ?? null ) === 'types_numeric_key' && ( $body['field'] ?? null ) === 'model' && ( $body['params'] ?? null ) === [ trim( $whole ) ] && (string) file_get_contents( $sandbox. '/private/elements/testtype.php' ) === $keyBytes );
}
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'numbered', 'title' => 'Numbered', 'model' => [ '5' => [ 'type' => 'string' ] ] ] );
check( 'apiCreate refuses a key of a whole number as well, and no type file is made', $status === 400 && ( $body['code'] ?? null ) === 'types_numeric_key' && ( $body['params'] ?? null ) === [ '5' ] && is_file( $sandbox. '/private/elements/numbered.php' ) === false );
// What stays text in PHP and in the script keeps its place and is a key: a leading zero, a decimal point, a letter behind the digits, a sign alone, a number beyond 64 bits
foreach( [ '007', '1.5', '5a', '-0', '9223372036854775808', '1e3' ] as $text ) {
	[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ], $text => [ 'type' => 'string' ], 'zeta' => [ 'type' => 'string' ] ] ] );
	[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => 'testtype' ] );
	check( 'a new field key of "'. $text. '" is a key: it is saved, and the type reads it back in the place it was written', $status === 200 && array_map( 'strval', array_keys( $body['model'] ?? [] ) ) === [ 'name', $text, 'zeta' ] );
}
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
$keyBytes = (string) file_get_contents( $sandbox. '/private/elements/testtype.php' );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'testtype', 'title' => 'Test Type', 'model' => [ '5' => [ 'type' => 'string', 'locale' => true ] ], 'renames' => [ 'name' => '5' ] ] );
check( 'a rename to a key of a whole number is refused as a new key is, and nothing is moved', $status === 400 && ( $body['code'] ?? null ) === 'types_numeric_key' && ( $body['params'] ?? null ) === [ '5' ] && (string) file_get_contents( $sandbox. '/private/elements/testtype.php' ) === $keyBytes );
file_put_contents( $sandbox. '/private/elements/numeric.php', '<?php return [ \'title\' => \'Numeric\', \'model\' => [ \'a\' => [ \'type\' => \'string\' ], 5 => [ \'type\' => \'string\' ], \'z\' => [ \'type\' => \'string\' ] ], \'*\' => [ \'*\' => [] ] ];' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'numeric', 'title' => 'Numeric 2', 'model' => [ 'a' => [ 'type' => 'string' ], '5' => [ 'type' => 'string' ], 'z' => [ 'type' => 'string' ] ] ] );
check( 'a type that has the key 5 already can still be saved: only a new key is refused', $status === 200 && str_contains( (string) file_get_contents( $sandbox. '/private/elements/numeric.php' ), "'Numeric 2'" ) );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'numeric', 'title' => 'Numeric 2', 'model' => [ 'a' => [ 'type' => 'string' ], '5' => [ 'type' => 'string' ], '6' => [ 'type' => 'string' ], 'z' => [ 'type' => 'string' ] ] ] );
check( '...and gets no second one beside it', $status === 400 && ( $body['code'] ?? null ) === 'types_numeric_key' && ( $body['params'] ?? null ) === [ '6' ] );
foreach( [ 'de_DE', 'en_US' ] as $lang )
	check( 'the refusal of a key of a whole number has its sentence in '. $lang. ', with a place for the key', substr_count( (string) ( ( require __DIR__. '/../_admin/Nino/Modules/Elements/text/'. $lang. '.php' )['[[/_admin/error/types_numeric_key]]'] ?? '' ), '%s' ) === 1 );
file_put_contents( $sandbox. '/private/elements/handmade.php', '<?php return [ \'title\' => \'Hand\', \'model\' => [ \'.old\' => [ \'type\' => \'string\' ] ], \'*\' => [ \'*\' => [] ] ];' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'handmade', 'title' => 'Hand 2', 'model' => [ '.old' => [ 'type' => 'string' ] ] ] );
check( 'a type that holds such a field by hand can still be saved: only a new key is refused', $status === 200 );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => 'testtype' ] );
$got = $body ?? [];
check( 'apiGet returns the real title', $got['title'] === 'Test Type' );
check( 'apiGet returns the real model', ( $got['model']['name']['type'] ?? null ) === 'string' );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => 'not-a-real-type' ] );
check( 'apiGet 404s for an unknown type', $status === 404 );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => '../escape' ] );
check( 'apiGet rejects a non-slug type uri before ever touching the filesystem', $status === 400 );

// Save: rename the field, add an image field and a suffixed/maxlength'd one,
// and slip in a field with an invalid type - the invalid one must be
// silently dropped, not crash or persist
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [
	'uri' 		=> 'testtype',
	'title' 	=> 'Test Type Renamed',
	'model' 	=> [
		'name' 		=> [ 'type' => 'string', 'locale' => true, 'required' => true, 'maxlength' => 80, 'inputsize' => 8 ],
		'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'suffix' => 'ignored on image', 'required' => true ],
		'price' 	=> [ 'type' => 'double', 'suffix' => '€', 'inputsize' => 5 ],
		'active' 	=> [ 'type' => 'boolean', 'suffix' => 'ignored on boolean' ],
		'ref' 		=> [ 'type' => 'element', 'elementType' => 'testtype', 'suffix' => 'ignored on element' ],
		'bogus' 	=> [ 'type' => 'not-a-real-type' ],
	],
] );
check( 'apiSave succeeds', $status === 200 );

$afterSave = \Nino\Filesystem::getFileContent( $appData, '/elements/testtype.php', false );
check( 'apiSave updates the title', $afterSave['title'] === 'Test Type Renamed' );
check( 'apiSave keeps the valid field', ( $afterSave['model']['name']['required'] ?? null ) === true );
check( 'apiSave sets a string field\'s maxlength', ( $afterSave['model']['name']['maxlength'] ?? null ) === 80 );
// The rows a field's input opens with belong to a string field, plain or
// rich text - the only ones rendered as a text area
check( 'apiSave sets a string field\'s inputsize', ( $afterSave['model']['name']['inputsize'] ?? null ) === 8 );
check( 'apiSave drops inputsize on a non-string field', isset( $afterSave['model']['price']['inputsize'] ) === false );
check( 'apiSave adds the new field', ( $afterSave['model']['photo']['width'] ?? null ) === 40 );
check( 'apiSave drops suffix on an image field', isset( $afterSave['model']['photo']['suffix'] ) === false );
// An image's file is uploaded only after the element exists, so a required
// image would make the type impossible to add an element to - the flag is
// dropped whatever was posted, and only for image fields
check( 'apiSave drops "required" on an image field', isset( $afterSave['model']['photo']['required'] ) === false );
check( 'apiSave sets a suffix on a non-boolean/image field', $afterSave['model']['price']['suffix'] === '€' );
check( 'apiSave drops suffix on a boolean field', isset( $afterSave['model']['active']['suffix'] ) === false );
check( 'apiSave drops suffix on an element field, which renders a select and no input', ( $afterSave['model']['ref']['elementType'] ?? null ) === 'testtype' && isset( $afterSave['model']['ref']['suffix'] ) === false );
check( 'apiSave silently drops a field with an unknown type', isset( $afterSave['model']['bogus'] ) === false );
check( 'apiSave never touches the "*" bucket', $afterSave['*'] === [ '*' => [] ] );
check( 'apiSave never touches real locale content', ( $afterSave['de_DE']['item1']['name'] ?? null ) === 'Hallo' );

// The order fields are posted in is the order they are written in, and the
// order every element form then renders them in - that is exactly what the
// editor's new ↑/↓ buttons change (see assets/elementtypes.js's _move())
check( 'apiSave keeps the posted field order', array_keys( $afterSave['model'] ) === [ 'name', 'photo', 'price', 'active', 'ref' ] );

ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [
	'uri' 		=> 'testtype',
	'title' 	=> 'Test Type Renamed',
	'model' 	=> [
		'price' 	=> [ 'type' => 'double' ],
		'name' 		=> [ 'type' => 'string', 'locale' => true, 'required' => true, 'maxlength' => 80 ],
		'active' 	=> [ 'type' => 'boolean' ],
		'photo' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
	],
] );
$afterReorder = \Nino\Filesystem::getFileContent( $appData, '/elements/testtype.php', false );
check( 'apiSave rewrites the model in a reordered post\'s own order', array_keys( $afterReorder['model'] ) === [ 'price', 'name', 'active', 'photo' ] );
check( 'a reordered field keeps its own settings', ( $afterReorder['model']['name']['maxlength'] ?? null ) === 80 && ( $afterReorder['model']['photo']['width'] ?? null ) === 40 );
check( 'reordering never touches real locale content', ( $afterReorder['de_DE']['item1']['name'] ?? null ) === 'Hallo' );

// Switching a field's locale flag must migrate its stored value(s), not just
// the model - otherwise a stale per-locale value keeps shadowing the new
// '*' value forever (_cacheElement() merges locale data over '*' data)
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [
	'uri' 		=> 'testtype',
	'title' 	=> 'Test Type Renamed',
	'model' 	=> [ 'name' => [ 'type' => 'string' ] ],
] );
check( 'apiSave succeeds when switching a field to global', $status === 200 );

$afterGlobalize = \Nino\Filesystem::getFileContent( $appData, '/elements/testtype.php', false );
check( 'switching to global migrates the native locale\'s value into "*"', ( $afterGlobalize['*']['item1']['name'] ?? null ) === 'Hallo' );
check( 'switching to global removes the stale value from the locale bucket', isset( $afterGlobalize['de_DE']['item1']['name'] ) === false );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [
	'uri' 		=> 'testtype',
	'title' 	=> 'Test Type Renamed',
	'model' 	=> [ 'name' => [ 'type' => 'string', 'locale' => true ] ],
] );
check( 'apiSave succeeds when switching a field back to per-locale', $status === 200 );

$afterLocalize = \Nino\Filesystem::getFileContent( $appData, '/elements/testtype.php', false );
check( 'switching back to per-locale copies the value into every locale', $afterLocalize['de_DE']['item1']['name'] === 'Hallo' && $afterLocalize['en_US']['item1']['name'] === 'Hallo' );
check( 'switching back to per-locale removes the stale value from "*"', isset( $afterLocalize['*']['item1']['name'] ) === false );

$_POST['data'] = json_encode( [ 'uri' => 'testtype', 'title' => 'x', 'model' => [] ] );
foreach( [ '../escape', 'Has Uppercase', '1startswithdigit', '' ] as $badUri ) {
	[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => $badUri, 'title' => 'x', 'model' => [] ] );
	check( "apiSave rejects an invalid type uri ('$badUri')", $status === 400 );
}

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'brandnewtype', 'title' => 'Brand New', 'model' => [ 'headline' => [ 'type' => 'string' ] ] ] );
check( 'apiCreate succeeds', $status === 200 );

$created = \Nino\Filesystem::getFileContent( $appData, '/elements/brandnewtype.php', false );
check( 'apiCreate writes the title', $created['title'] === 'Brand New' );
check( 'apiCreate writes the model', ( $created['model']['headline']['type'] ?? null ) === 'string' );
check( 'apiCreate starts with an empty shell, no fabricated content', $created['*'] === [ '*' => [] ] );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'brandnewtype', 'title' => 'Brand New', 'model' => [ 'headline' => [ 'type' => 'string' ] ] ] );
check( 'apiCreate rejects an already-existing type', $status === 409 );
$kernelType = trim( (string) array_key_first( \Nino\Elements::PLACEHOLDERS ), '/' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => $kernelType, 'title' => 'Mine', 'model' => [ 'headline' => [ 'type' => 'string' ] ] ] );
check( 'apiCreate takes no type of the name the kernel\'s own type has, and writes no file for it', $status === 400 && file_exists( $sandbox. '/private/elements/'. $kernelType. '.php' ) === false && in_array( $kernelType, \Nino\Modules\Elements\Admin::types( $appData ), true ) === false );

// --- element reference fields ---
//
// The type a reference may point at is what the element form builds its
// select from. A reference nobody can satisfy would render as an empty,
// permanently unusable control - and look exactly like a type that simply has
// no elements yet - so the save is refused instead of the field being dropped

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' => [ 'type' => 'element', 'elementType' => 'nonexistenttype' ],
] ] );
check( 'apiCreate refuses a reference to a type that does not exist', $status === 400 );
check( '...and names the field and the missing type, so it can be fixed', str_contains( (string) ( $body['error'] ?? '' ), 'author' )
	&& str_contains( (string) ( $body['error'] ?? '' ), 'nonexistenttype' ) );
check( '...and writes no half-valid type file', \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', '' ) === '' );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' => [ 'type' => 'element', 'elementType' => '' ],
] ] );
check( 'apiCreate refuses a reference with no type at all', $status === 400 );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' 	=> [ 'type' => 'element', 'elementType' => 'brandnewtype', 'suffix' => 'ignored', 'options' => [ 'a', 'b' ], 'required' => true, 'locale' => true ],
] ] );
check( 'apiCreate accepts a reference to a real type', $status === 200 );

$refCreated = \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', false );
check( 'the referenced type is persisted on the field', ( $refCreated['model']['author']['elementType'] ?? null ) === 'brandnewtype' );
check( 'a reference can be required and per-translation like any other field', ( $refCreated['model']['author']['required'] ?? null ) === true && ( $refCreated['model']['author']['locale'] ?? null ) === true );
check( 'a reference gets no suffix - it renders as a select, not an input', isset( $refCreated['model']['author']['suffix'] ) === false );
// Two selects fighting over one value: the reference list is the choice
check( 'a reference gets no fixed options list either', isset( $refCreated['model']['author']['options'] ) === false );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' => [ 'type' => 'element', 'elementType' => 'gone-since' ],
] ] );
check( 'apiSave refuses the same dangling reference', $status === 400 );
check( '...leaving the stored model untouched', ( \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', false )['model']['author']['elementType'] ?? null ) === 'brandnewtype' );

// The type editor asks "several elements?" and "how many?" as two controls;
// the model carries one int, and its mere presence is what makes the field
// multi-valued. So the fold has to happen server-side too - a hand-written or
// api-posted model goes through exactly the same rule
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' 	=> [ 'type' => 'element', 'elementType' => 'brandnewtype' ],
	'tags' 		=> [ 'type' => 'element', 'elementType' => 'brandnewtype', 'multiple' => true, 'multipleMax' => '3' ],
	'crew' 		=> [ 'type' => 'element', 'elementType' => 'brandnewtype', 'multiple' => true, 'multipleMax' => '' ],
] ] );
check( 'apiSave accepts an element reference marked as a list', $status === 200 );

$multiSaved = \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', false );
check( 'the cap is folded onto the field as a plain int', ( $multiSaved['model']['tags']['multiple'] ?? null ) === 3 );
check( 'an unfilled cap becomes 0 - the list is wanted, the ceiling is not', ( $multiSaved['model']['crew']['multiple'] ?? null ) === 0 );
// Presence is the switch, so writing the key on a field nobody asked to be a
// list would silently turn every existing single reference into one
check( 'a reference nobody marked keeps no key at all', isset( $multiSaved['model']['author']['multiple'] ) === false );
check( '...which is exactly what the kernel reads it as',
	\Nino\Elements::isMultiElement( $multiSaved['model']['author'] ) === false
	&& \Nino\Elements::isMultiElement( $multiSaved['model']['tags'] ) === true );

// Only an element reference can be a list: the key on any other type would be
// a promise nothing enforces
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' 	=> [ 'type' => 'element', 'elementType' => 'brandnewtype' ],
	'headline' => [ 'type' => 'string', 'multiple' => true, 'multipleMax' => '2' ],
] ] );
check( 'a cap on a field that is not a reference is dropped',
	isset( \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', false )['model']['headline']['multiple'] ) === false );

/*	A hand-written type file may spell the referenced type with the leading
	slash the rest of the framework accepts: \Nino\Elements builds its
	reference prefix as '/'. trim( elementType, '/' ). '/', and
	Types::referencedBy() compares the same way, so '/brandnewtype' is a
	working model that the kernel reads and the site renders. The panel
	compared the raw value against the bare type uris on disk, so it refused
	every save of that type - including one that changed nothing but the
	title - and named the type it had just been given as unknown.	*/
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' 	=> [ 'type' => 'element', 'elementType' => '/brandnewtype' ],
	'editor' 	=> [ 'type' => 'element', 'elementType' => 'brandnewtype/' ],
] ] );
check( 'a reference spelled with the slashes the kernel accepts is accepted here too', $status === 200 );

$slashSaved = \Nino\Filesystem::getFileContent( $appData, '/elements/refholder.php', false );
check( '...and is stored in the one spelling everything downstream reads',
	( $slashSaved['model']['author']['elementType'] ?? null ) === 'brandnewtype'
	&& ( $slashSaved['model']['editor']['elementType'] ?? null ) === 'brandnewtype' );
check( '...so the type knows it is referenced, which is what stops it being deleted',
	\Nino\Modules\Elements\Types::referencedBy( $appData, 'brandnewtype' ) === [ 'refholder.author', 'refholder.editor' ] );

// A slash is not a type either: '/' trimmed to nothing is the same "no type
// to point at" an empty value is, and still refused
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' => [ 'type' => 'element', 'elementType' => '/' ],
] ] );
check( 'a reference of nothing but a slash is still no reference', $status === 400 );

// ...and the slashes do not smuggle an unknown type past the check
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'refholder', 'title' => 'Ref Holder', 'model' => [
	'author' => [ 'type' => 'element', 'elementType' => '/nonexistenttype/' ],
] ] );
check( 'an unknown type is unknown however it is spelled', $status === 400 );

check( '"element" is offered as a field type by apiList', in_array( 'element', \Nino\Modules\Elements\Types::FIELD_TYPES, true ) === true );

// An image field may name the string field that holds its alt text per
// language. The name is kept only where it can be satisfied: a field of the
// model other than the image itself, plain string, written per language
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'alttype', 'title' => 'Alt Type', 'model' => [
	'photo' 		=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'caption' ],
	'caption' 	=> [ 'type' => 'string', 'locale' => true ],
	'globalpic' => [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'globalcap' ],
	'globalcap' => [ 'type' => 'string' ],
	'richpic' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'richcap' ],
	'richcap' 	=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'lostpic' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'nothere' ],
	'selfpic' 	=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'selfpic' ],
	'imgpic' 		=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'photo' ],
	'note' 			=> [ 'type' => 'string', 'locale' => true, 'alt' => 'caption' ],
	'blank' 		=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => '  ' ],
] ] );
$altModel = \Nino\Filesystem::getFileContent( $appData, '/elements/alttype.php', false )['model'] ?? [];
check( 'an image field keeps its alt link to a plain string field written per language', $status === 200 && ( $altModel['photo']['alt'] ?? null ) === 'caption' );
check( '...and loses it to a global field, a rich-text field, a field that is not there, itself, another image and nothing at all',
	array_filter( [ 'globalpic', 'richpic', 'lostpic', 'selfpic', 'imgpic', 'blank' ], static fn( string $key ): bool => array_key_exists( 'alt', $altModel[$key] ?? [ 'alt' => 'missing field' ] ) ) === [] );
check( '...and a field that is no image never carries one', array_key_exists( 'alt', $altModel['note'] ?? [ 'alt' => 1 ] ) === false && array_key_exists( 'alt', $altModel['caption'] ?? [ 'alt' => 1 ] ) === false );

// Saving the type again with its field renamed away loses the link: the model is checked as a whole each time
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => 'alttype', 'title' => 'Alt Type', 'model' => [
	'photo' 		=> [ 'type' => 'image', 'width' => 40, 'height' => 40, 'alt' => 'caption' ],
	'caption' 	=> [ 'type' => 'string' ],
] ] );
check( 'a link whose target stopped being a per-language field is dropped on the next save', array_key_exists( 'alt', \Nino\Filesystem::getFileContent( $appData, '/elements/alttype.php', false )['model']['photo'] ?? [ 'alt' => 1 ] ) === false );

// An image field may be set into its box instead of cut to it. 'fit' is a boolean on an image
// and nothing else: whatever else is posted is dropped, and so is it from a field that is no image
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'fittype', 'title' => 'Fit Type', 'model' => [
	'logo' 		=> [ 'type' => 'image', 'width' => 200, 'height' => 100, 'fit' => true ],
	'plain' 	=> [ 'type' => 'image', 'width' => 200, 'height' => 100 ],
	'off' 		=> [ 'type' => 'image', 'width' => 200, 'height' => 100, 'fit' => false ],
	'text' 		=> [ 'type' => 'image', 'width' => 200, 'height' => 100, 'fit' => 'true' ],
	'number' 	=> [ 'type' => 'image', 'width' => 200, 'height' => 100, 'fit' => 1 ],
	'title' 	=> [ 'type' => 'string', 'fit' => true ],
] ] );
$fitModel = \Nino\Filesystem::getFileContent( $appData, '/elements/fittype.php', false )['model'] ?? [];
check( 'an image field keeps fit as a boolean true, next to its box', $status === 200 && ( $fitModel['logo'] ?? null ) === [ 'type' => 'image', 'width' => 200, 'height' => 100, 'fit' => true ] );
check( '...and writes nothing for a field without it, with false, or with anything that is not a boolean', array_filter( [ 'plain', 'off', 'text', 'number' ], static fn( string $key ): bool => array_key_exists( 'fit', $fitModel[$key] ?? [ 'fit' => 'missing field' ] ) ) === [] );
check( '...and a field that is no image never carries it', array_key_exists( 'fit', $fitModel['title'] ?? [ 'fit' => 1 ] ) === false );

echo "\n";


// --- ElementTypes::apiDelete ----------------------------------------------
//
// The one action in this module that destroys content, so every guard around
// it is worth a check of its own: the typed confirmation, the reference that
// refuses the deletion outright, and the images that go with the elements.
// Removing the file by hand has none of these - which is the argument for
// having the action at all, not against it.

echo "ElementTypes::apiDelete\n";

ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'deletable', 'title' => 'Deletable', 'model' => [
	'title' => [ 'type' => 'string' ],
	'photo' => [ 'type' => 'image' ],
] ] );

\Nino\Elements::insertElement( $appData, '/deletable/one', [ 'title' => 'One', 'photo' => 'elements/deletable/one.jpg' ], '*' );
\Nino\Elements::insertElement( $appData, '/deletable/two', [ 'title' => 'Two', 'photo' => '' ], '*' );

$deletableImage = \Nino\Filesystem::path( $appData, '/images/elements/deletable/one.jpg' );
@mkdir( dirname( $deletableImage ), 0777, true );
file_put_contents( $deletableImage, 'jpeg-bytes' );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => 'deletable' ] );
// The form says what deleting costs before it is clicked, so the count has to
// travel with the type itself rather than being counted after the fact
check( 'apiGet reports how many elements the type holds', ( $body['elements'] ?? null ) === 2 );
check( '...and that nothing references it', ( $body['referencedBy'] ?? null ) === [] );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'deletable', 'confirm' => 'deletabel' ] );
check( 'apiDelete refuses a mistyped confirmation', $status === 400 );
check( '...and leaves the type file exactly where it was', \Nino\Filesystem::fileExists( $appData, '/elements/deletable.php' ) === true );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'no-such-type', 'confirm' => 'no-such-type' ] );
check( 'apiDelete 404s for a type that is not there', $status === 404 );

// refholder.author points at brandnewtype (created above), so deleting that
// type would leave the reference pointing at nothing - and no later save of
// refholder could tell the difference
[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'brandnewtype', 'confirm' => 'brandnewtype' ] );
check( 'apiDelete refuses a type another type references', $status === 409 );
check( '...naming the field that holds the reference', str_contains( (string) ( $body['error'] ?? '' ), 'refholder.author' ) );
check( '...and the referenced type survives it', \Nino\Filesystem::fileExists( $appData, '/elements/brandnewtype.php' ) === true );

// The most destructive action in the module stands behind the same permission
// as the rest of the tab, and through the dispatcher rather than only when
// called directly - the ui never reaches apiDelete() any other way
check( 'types/delete is in the action map at all', isset( \Nino\Modules\Elements\Types::actions()['types/delete'] ) === true );

ninoUser( $appData, 'nodelete@example.com', [ '/_admin/text/manage' ] );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'uri' => 'deletable', 'confirm' => 'deletable' ], 'types/delete' );
check( 'an account without the tab\'s permission is refused the deletion', $status === 403 );
check( '...and the type is still there afterwards', \Nino\Filesystem::fileExists( $appData, '/elements/deletable.php' ) === true );
\Nino\Auth::deleteUser( $appData, 'nodelete@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'deletable', 'confirm' => 'deletable' ] );
check( 'a confirmed deletion goes through', $status === 200 );
// The count is what makes this line worth keeping, and log() - handed the posted
// body - never sees it: uri and confirm are all that is posted
check( '...and the activity log names how much went with the type', str_contains( implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 20 ) ), 'Delete Element Type /deletable with 2 element(s) and 1 image(s)' ) );
check( '...removing the type file', \Nino\Filesystem::fileExists( $appData, '/elements/deletable.php' ) === false );
check( '...and says what went with it', ( $body['elements'] ?? null ) === 2 && ( $body['images'] ?? null ) === 1 );
// An orphaned upload is not a safety net - nothing in the workbench can reach
// it again, it just sits in /images taking up room
check( '...taking the images the elements held with it', is_file( $deletableImage ) === false );
check( 'the type is gone from the list too', in_array( 'deletable', \Nino\Modules\Elements\Admin::types( $appData ), true ) === false );

[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'deletable', 'confirm' => 'deletable' ] );
check( 'deleting it a second time is a plain 404, not a crash', $status === 404 );

// The files that go with a deleted type are the ones its uploads wrote and no element of any type names
// any more: a name an element holds by other means is not a file of the type
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'deletefar', 'title' => 'Deletefar', 'model' => [ 'photo' => [ 'type' => 'image' ] ] ] );
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'keepsit', 'title' => 'Keepsit', 'model' => [ 'photo' => [ 'type' => 'image' ] ] ] );
$farFiles = [ 'own' => 'elements/deletefar/own.jpg', 'foreign' => 'foreignpic.png', 'shared' => 'elements/deletefar/shared.jpg' ];
foreach( $farFiles as $farName => $farFile ) {
	\Nino\Filesystem::putFileContent( $appData, '/images/'. $farFile, 'bytes' );
	\Nino\Elements::insertElement( $appData, '/deletefar/'. $farName, [ 'photo' => $farFile ], '*' );
}
\Nino\Elements::insertElement( $appData, '/keepsit/one', [ 'photo' => $farFiles['shared'] ], '*' );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'deletefar', 'confirm' => 'deletefar' ] );
check( 'a type is deleted with the files its uploads wrote', $status === 200 && \Nino\Filesystem::fileExists( $appData, '/images/'. $farFiles['own'] ) === false );
check( '...and not with a file that is not in its place', \Nino\Filesystem::fileExists( $appData, '/images/'. $farFiles['foreign'] ) === true );
check( '...nor with one an element of another type names', \Nino\Filesystem::fileExists( $appData, '/images/'. $farFiles['shared'] ) === true );
pinTypeDeleteIsRemembered( $appData );

echo "\n";


// --- ElementTypes: blocks and breaks, rename ------------------------

echo "ElementTypes - paragraphs and line breaks, renaming a field\n";

// The two flags that go with html: paragraphs and lists for rich text, line
// breaks for plain text - each kept only where it can mean something
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'flagtype', 'title' => 'Flags', 'model' => [
	'rich'		=> [ 'type' => 'string', 'html' => true, 'blocks' => true, 'breaks' => true ],
	'inline'	=> [ 'type' => 'string', 'html' => true ],
	'plain'		=> [ 'type' => 'string', 'blocks' => true, 'breaks' => true ],
	'number'	=> [ 'type' => 'integer', 'blocks' => true, 'breaks' => true ],
] ] );
$flagModel = \Nino\Filesystem::getFileContent( $appData, '/elements/flagtype.php', false )['model'] ?? [];
check( 'blocks is kept on a rich text field, and breaks is dropped from it', ( $flagModel['rich'] ?? null ) === [ 'type' => 'string', 'html' => true, 'blocks' => true ] );
check( 'a rich field without blocks stays as it was', ( $flagModel['inline'] ?? null ) === [ 'type' => 'string', 'html' => true ] );
check( 'breaks is kept on a plain string field, blocks is dropped from it', ( $flagModel['plain'] ?? null ) === [ 'type' => 'string', 'breaks' => true ] );
check( 'neither means anything on any other type', ( $flagModel['number'] ?? null ) === [ 'type' => 'integer' ] );
unlink( \Nino\Filesystem::path( $appData, '/elements/flagtype.php' ) );

/*	A type with content in every bucket: the '*' defaults and an element, and
	a locale that is available, one that is not any more, and a default entry
	in a locale	*/
$typeFile = static fn( string $uri ): array|false => \Nino\Filesystem::getFileContent( $appData, '/elements/'. $uri. '.php', false );
$seedRenamer = static function() use ( &$appData ): void {
	\Nino\Filesystem::putFileContent( $appData, '/elements/renamer.php', [
		'title'	=> 'Renamer',
		'model'	=> [
			'title'	=> [ 'type' => 'string', 'locale' => true ],
			'tags'	=> [ 'type' => 'array' ],
			'photo'	=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
			'extra'	=> [ 'type' => 'string' ],
		],
		'*'			=> [ '*' => [ 'tags' => [ 'default' ] ], 'one' => [ 'tags' => [ 'a', 'b' ], 'photo' => 'one.jpg', 'extra' => 'kept' ] ],
		'de_DE'	=> [ '*' => [ 'title' => 'Vorgabe' ], 'one' => [ 'title' => 'Eins' ] ],
		'en_US'	=> [ 'one' => [ 'title' => 'One' ] ],
		'fr_FR'	=> [ 'one' => [ 'title' => 'Un' ] ],
	] );
};
$renamerModel = static fn( array $overrides = [] ): array => array_replace( [
	'title'	=> [ 'type' => 'string', 'locale' => true ],
	'tags'	=> [ 'type' => 'array' ],
	'photo'	=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'extra'	=> [ 'type' => 'string' ],
], $overrides );
$saveRenamer = static function( array $model, mixed $renames ) use ( &$appData ): array {
	return callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiSave', [ 'uri' => 'renamer', 'title' => 'Renamer', 'model' => $model, 'renames' => $renames ] );
};

$seedRenamer();
$renamed = [ 'headline' => [ 'type' => 'string', 'locale' => true ], 'tags' => [ 'type' => 'array' ], 'photo' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ], 'extra' => [ 'type' => 'string' ] ];
[ $status, $body ] = $saveRenamer( $renamed, [ 'title' => 'headline' ] );
$after = $typeFile( 'renamer' );
check( 'a rename is saved', $status === 200 && ( $body['renamed'] ?? null ) === [ 'title' => 'headline' ] && array_keys( $after['model'] ) === [ 'headline', 'tags', 'photo', 'extra' ] );
check( 'every value moves to the new key: the elements of every bucket, a locale that is not available any more among them',
	( $after['de_DE']['one'] ?? null ) === [ 'headline' => 'Eins' ] && ( $after['en_US']['one'] ?? null ) === [ 'headline' => 'One' ] && ( $after['fr_FR']['one'] ?? null ) === [ 'headline' => 'Un' ] );
check( '...and the defaults of a locale, which are an entry like any other', ( $after['de_DE']['*'] ?? null ) === [ 'headline' => 'Vorgabe' ] );
check( '...the fields that were not renamed stay where they were, in the order they were', ( $after['*']['one'] ?? null ) === [ 'tags' => [ 'a', 'b' ], 'photo' => 'one.jpg', 'extra' => 'kept' ] && ( $after['*']['*'] ?? null ) === [ 'tags' => [ 'default' ] ] );
check( 'the old key is gone from a fresh read, and the new one is there', array_key_exists( 'title', $after['de_DE']['one'] ) === false && array_key_exists( 'headline', $after['de_DE']['one'] ) === true );
check( 'the log names the rename', \Nino\Modules\Elements\Types::log( 'types/save', [ 'uri' => 'renamer', 'renames' => [ 'title' => 'headline', 'tags' => 'labels' ] ] ) === 'Edit Element Type /renamer (renamed title to headline, tags to labels)'
	&& \Nino\Modules\Elements\Types::log( 'types/save', [ 'uri' => 'renamer' ] ) === 'Edit Element Type /renamer' );

// A directory that is called x.tpl among the templates is no template: the rename looks for the old name in the real ones
$templatesPath = \Nino\Filesystem::path( $appData, '/templates' );
is_dir( $templatesPath ) === true || mkdir( $templatesPath, 0777, true );
file_put_contents( $templatesPath. '/uses-title.tpl', '<h1>[[title]]</h1>' );
mkdir( $templatesPath. '/dir-title.tpl' );
$seedRenamer();
ninoWarnings();
[ $status, $body ] = $saveRenamer( $renamed, [ 'title' => 'headline' ] );
$dirWarnings = ninoWarnings();
rmdir( $templatesPath. '/dir-title.tpl' );
unlink( $templatesPath. '/uses-title.tpl' );
check( 'a directory called x.tpl among the templates is no 500 for a rename, raises no warning, and the templates that are files are still searched',
	$status === 200 && $dirWarnings === [] && array_column( $body['references'] ?? [], 'name' ) === [ 'uses-title.tpl' ] );

// Renamed in the same save as its shape: the old model is read as it is now called
$seedRenamer();
[ $status ] = $saveRenamer( [ 'headline' => [ 'type' => 'string' ] ] + array_diff_key( $renamerModel(), [ 'title' => 1 ] ), [ 'title' => 'headline' ] );
$after = $typeFile( 'renamer' );
check( 'a rename and a switch to global in one save migrate the values under the new key',
	$status === 200 && ( $after['*']['one']['headline'] ?? null ) === 'Eins' && isset( $after['en_US']['one']['headline'] ) === false && isset( $after['de_DE']['one']['title'] ) === false );

// A swap and a chain are read against the type as it was
$seedRenamer();
[ $status ] = $saveRenamer( [ 'extra' => [ 'type' => 'array' ], 'tags' => [ 'type' => 'string' ] ], [ 'tags' => 'extra', 'extra' => 'tags' ] );
$after = $typeFile( 'renamer' );
check( 'two fields can swap their names', $status === 200 && ( $after['*']['one']['extra'] ?? null ) === [ 'a', 'b' ] && ( $after['*']['one']['tags'] ?? null ) === 'kept' );
$seedRenamer();
[ $status ] = $saveRenamer( [ 'tags' => [ 'type' => 'string' ], 'extra' => [ 'type' => 'array' ], 'last' => [ 'type' => 'string' ] ], [ 'extra' => 'last', 'tags' => 'extra' ] );
$after = $typeFile( 'renamer' );
check( 'a chain, a to b and b to c, moves each value once', $status === 200 && ( $after['*']['one']['last'] ?? null ) === 'kept' && ( $after['*']['one']['extra'] ?? null ) === [ 'a', 'b' ] && array_key_exists( 'tags', $after['*']['one'] ) === false );

// Refusals: nothing is written
$seedRenamer();
$before = $typeFile( 'renamer' );
[ $status, $body ] = $saveRenamer( $renamerModel(), [ 'extra' => 'tags' ] );
check( 'a name another field keeps is a 409 that names it', $status === 409 && ( $body['code'] ?? '' ) === 'types_rename_collision' && ( $body['params'] ?? [] ) === [ 'tags' ] );
[ $status, $body ] = $saveRenamer( [ 'both' => [ 'type' => 'string' ] ], [ 'extra' => 'both', 'tags' => 'both' ] );
check( 'two fields renamed to one name are a 409 too', $status === 409 && ( $body['code'] ?? '' ) === 'types_rename_collision' );
// Values a removed field left behind: the editor never deletes data
$left = $typeFile( 'renamer' );
$left['*']['one']['removed'] = 'stale';
\Nino\Filesystem::putFileContent( $appData, '/elements/renamer.php', $left );
[ $status, $body ] = $saveRenamer( [ 'removed' => [ 'type' => 'string' ] ] + array_diff_key( $renamerModel(), [ 'extra' => 1 ] ), [ 'extra' => 'removed' ] );
check( 'a name that still holds the values of a removed field is a 409: they would turn up in elements that never had them', $status === 409 && ( $body['code'] ?? '' ) === 'types_rename_values' && ( $body['params'] ?? [] ) === [ 'removed' ] );
$seedRenamer();
$twoImagesModel = $renamerModel( [ 'second' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ] ] );
\Nino\Filesystem::putFileContent( $appData, '/elements/renamer.php', [ 'model' => $twoImagesModel ] + $typeFile( 'renamer' ) );
[ $status, $body ] = $saveRenamer( $twoImagesModel, [ 'photo' => 'second', 'second' => 'photo' ] );
check( 'a swap of two image fields is a 409: an upload\'s file is named after the field, so they would overwrite each other', $status === 409 && ( $body['code'] ?? '' ) === 'types_rename_image' );
[ $status, $body ] = $saveRenamer( [ 'pic' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ] ] + array_diff_key( $twoImagesModel, [ 'photo' => 1 ] ), [ 'photo' => 'pic' ] );
check( '...a plain rename of an image field is fine, and the value - the file name - moves with it', $status === 200 && ( $typeFile( 'renamer' )['*']['one']['pic'] ?? null ) === 'one.jpg' );

$seedRenamer();
$before = $typeFile( 'renamer' );
[ $status, $body ] = $saveRenamer( $renamerModel(), [ 'nothere' => 'title' ] );
check( 'a rename of a field the type does not have is a 400', $status === 400 && ( $body['code'] ?? '' ) === 'types_rename_unknown' && ( $body['params'] ?? [] ) === [ 'nothere' ] );
[ $status, $body ] = $saveRenamer( $renamerModel(), [ 'title' => 'gone' ] );
check( '...so is a rename to a name the saved model does not have', $status === 400 && ( $body['code'] ?? '' ) === 'types_rename_missing' );
foreach( [ 'title', [ 'title' => 5 ], [ 'title' => '' ], [ 'title' => [ 'x' ] ], [ '' => 'x' ] ] as $malformed ) {
	[ $status, $body ] = $saveRenamer( $renamerModel(), $malformed );
	check( 'renames of '. json_encode( $malformed ). ' are a 400, not a guess', $status === 400 && ( $body['code'] ?? '' ) === 'types_renames' );
}
check( 'none of the refusals wrote anything', $typeFile( 'renamer' ) === $before );
[ $status, $body ] = $saveRenamer( $renamerModel(), [ 'title' => 'title' ] );
check( 'a rename to the name a field has is none', $status === 200 && ( $body['renamed'] ?? null ) === [] && $typeFile( 'renamer' )['de_DE']['one'] === [ 'title' => 'Eins' ] );

// An old client sends no renames
$seedRenamer();
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiSave', [ 'uri' => 'renamer', 'title' => 'Renamer', 'model' => $renamerModel() ] );
check( 'a save without renames behaves as before', $status === 200 && $typeFile( 'renamer' )['de_DE']['one'] === [ 'title' => 'Eins' ] );

// An image's alt link follows the rename of the field it points at: the form
// names it the way it was saved while that field is in the form
$altModel = [ 'photo' => [ 'type' => 'image', 'width' => 10, 'height' => 10, 'alt' => 'photoAlt' ], 'photoAlt' => [ 'type' => 'string', 'locale' => true ] ];
\Nino\Filesystem::putFileContent( $appData, '/elements/renamer.php', [ 'title' => 'Renamer', 'model' => $altModel, '*' => [ '*' => [] ], 'de_DE' => [ 'one' => [ 'photoAlt' => 'Ein Bild' ] ] ] );
[ $status ] = $saveRenamer( [ 'photo' => [ 'type' => 'image', 'width' => 10, 'height' => 10, 'alt' => 'photoAlt' ], 'altText' => [ 'type' => 'string', 'locale' => true ] ], [ 'photoAlt' => 'altText' ] );
$after = $typeFile( 'renamer' );
check( 'renaming the field that holds an image\'s alt text keeps the link, under the new name, and the values move', $status === 200 && ( $after['model']['photo']['alt'] ?? null ) === 'altText' && ( $after['de_DE']['one'] ?? null ) === [ 'altText' => 'Ein Bild' ] );
[ $status ] = $saveRenamer( [ 'photo' => [ 'type' => 'image', 'width' => 10, 'height' => 10, 'alt' => 'altText' ], 'altText' => [ 'type' => 'string', 'locale' => true ] ], [] );
check( '...and a link already at the new name is left alone', $status === 200 && ( $typeFile( 'renamer' )['model']['photo']['alt'] ?? null ) === 'altText' );

// What the rename cannot reach is reported, not changed
$seedRenamer();
mkdir( $sandbox. '/private/templates', 0777, true );
file_put_contents( $sandbox. '/private/templates/page-renamer.tpl', '[elements /renamer]<h1>[[title]]</h1>[/elements]' );
$appData['/nino/auth/roles']['renamer-editor'] = [ 'label' => 'Editor', 'perms' => [ '/_admin/elements/renamer/update/title' ] ];
\Nino\Html::addFills( $appData, [ '/_admin/elements/field/renamer/title' => 'Headline' ], '*' );
[ $status, $body ] = $saveRenamer( $renamed, [ 'title' => 'headline' ] );
$references = $body['references'] ?? [];
check( 'the save reports the template, the role and the label text that still use the old name',
	$status === 200
	&& in_array( [ 'kind' => 'template', 'name' => 'page-renamer.tpl', 'field' => 'title' ], $references, true ) === true
	&& in_array( [ 'kind' => 'role', 'name' => 'renamer-editor', 'field' => 'title' ], $references, true ) === true
	&& in_array( [ 'kind' => 'label', 'name' => '/_admin/elements/field/renamer/title', 'field' => 'title' ], $references, true ) === true );
check( '...and has changed none of them', str_contains( (string) file_get_contents( $sandbox. '/private/templates/page-renamer.tpl' ), '[[title]]' ) === true && $appData['/nino/auth/roles']['renamer-editor']['perms'] === [ '/_admin/elements/renamer/update/title' ] );
unlink( $sandbox. '/private/templates/page-renamer.tpl' );
rmdir( $sandbox. '/private/templates' );
unset( $appData['/nino/auth/roles']['renamer-editor'] );

// Permission
ninoUser( $appData, 'norename@example.com', [ '/_admin/text/manage' ] );
$seedRenamer();
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'uri' => 'renamer', 'title' => 'Renamer', 'model' => $renamed, 'renames' => [ 'title' => 'headline' ] ], 'types/save' );
check( 'an account without the tab\'s permission is refused a rename, and nothing moves', $status === 403 && ( $typeFile( 'renamer' )['de_DE']['one'] ?? null ) === [ 'title' => 'Eins' ] );
\Nino\Auth::deleteUser( $appData, 'norename@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

echo "\n";


// --- Elements: element *content* CRUD ------------------------------------

echo "Elements - element content CRUD\n";

// The three languages the checks below expect, each with the text file the Language panel makes of a language
callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ],
	'/nino/locales/native' 		=> 'de_DE',
] ] );
\Nino\Filesystem::putFileContent( $appData, '/text/fr_FR.php', [] );

// A second type alongside testtype, with both a global and a locale field, so
// the global/locale split and the raw-bucket view have something real to show
file_put_contents( $sandbox. '/private/elements/contenttype.php', '<?php return [
	\'title\'	=> \'Content Type\',
	\'model\'	=> [
		\'title\'	=> [ \'type\' => \'string\', \'locale\' => true ],
		\'views\'	=> [ \'type\' => \'integer\', \'default\' => 0 ],
	],
];' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
check( 'apiTypes succeeds', $status === 200 );
check( 'apiTypes lists every type on disk', in_array( 'contenttype', array_column( $body['types'], 'type' ), true ) === true );
check( 'apiTypes carries each type\'s model along', ( $body['types'][array_search( 'contenttype', array_column( $body['types'], 'type' ), true )]['model']['views']['type'] ?? null ) === 'integer' );
// Not a literal list: the setup at the top of this section adds fr_FR to the
// available locales, and this module must simply report whatever is configured
// at the time it runs
check( 'apiTypes reports the currently available locales', $body['locales'] === \Nino\Locales::getAvailableLocales( $appData ) );
check( 'apiTypes seeds the locale select with the native locale', $body['selectedLocale'] === 'de_DE' );

// The label a type gives a field - a string, or one per language - reaches the form as one string
// in the language of the workbench; what is no label is none, and nothing else of the model is touched
file_put_contents( $sandbox. '/private/elements/labelled.php', '<?php return [
	\'title\'	=> \'Labelled\',
	\'model\'	=> [
		\'title\'	=> [ \'type\' => \'string\', \'locale\' => true, \'label\' => [ \'en_US\' => \'Heading\', \'de_DE\' => \'Überschrift\' ], \'hint\' => [ \'en_US\' => \'About the heading\', \'de_DE\' => \'Zur Überschrift\' ] ],
		\'place\'	=> [ \'type\' => \'string\', \'label\' => [ \'en_US\' => \'Where\' ], \'hint\' => [ \'en_US\' => \'About the place\' ] ],
		\'seats\'	=> [ \'type\' => \'integer\', \'label\' => \'Seats\', \'hint\' => \'About the seats\' ],
		\'odd\'		=> [ \'type\' => \'string\', \'label\' => [ \'de_DE\' => \'\' ], \'hint\' => [ \'de_DE\' => \'\' ] ],
		\'plain\'	=> [ \'type\' => \'string\' ],
	],
];' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
$labelled = $body['types'][array_search( 'labelled', array_column( $body['types'], 'type' ), true )]['model'] ?? [];
check( 'apiTypes gives each field the label in the language of the workbench, else English, a plain string as it is', ( $labelled['title']['label'] ?? null ) === 'Überschrift' && ( $labelled['place']['label'] ?? null ) === 'Where' && ( $labelled['seats']['label'] ?? null ) === 'Seats' );
check( '...a label with nothing in it is none, a field without one stays without, the rest of the model is as it is', array_key_exists( 'label', $labelled['odd'] ) === false && array_key_exists( 'label', $labelled['plain'] ) === false
	&& $labelled['title']['locale'] === true && $labelled['seats']['type'] === 'integer' && array_keys( $labelled ) === [ 'title', 'place', 'seats', 'odd', 'plain' ] );
check( '...the hint of a field is one string in the same way, one with nothing in it is none, a field without one stays without', ( $labelled['title']['hint'] ?? null ) === 'Zur Überschrift' && ( $labelled['place']['hint'] ?? null ) === 'About the place' && ( $labelled['seats']['hint'] ?? null ) === 'About the seats' && array_key_exists( 'hint', $labelled['odd'] ) === false && array_key_exists( 'hint', $labelled['plain'] ) === false );
// The workbench speaks one language in a request: the session's is the request's (Admin::init())
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'en_US' );
\Nino\Locales::useLocale( $appData, 'en_US' );
[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
check( '...and in English where the workbench speaks it', ( $body['types'][array_search( 'labelled', array_column( $body['types'], 'type' ), true )]['model']['title']['label'] ?? null ) === 'Heading' && ( $body['types'][array_search( 'labelled', array_column( $body['types'], 'type' ), true )]['model']['title']['hint'] ?? null ) === 'About the heading' );
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'de_DE' );
\Nino\Locales::useLocale( $appData, 'de_DE' );

// The editor of the types has no control for a label: saving a type from it leaves the labels of the file where they are, a renamed field keeps its own
ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [
	'uri' 		=> 'labelled',
	'title' 	=> 'Labelled',
	'renames' => [ 'place' => 'venue' ],
	'model' 	=> [
		'title' 	=> [ 'type' => 'string', 'locale' => true ],
		'venue' 	=> [ 'type' => 'string' ],
		'seats' 	=> [ 'type' => 'integer' ],
		'extra' 	=> [ 'type' => 'string' ],
	],
] );
$kept = \Nino\Filesystem::getFileContent( $appData, '/elements/labelled.php', false )['model'] ?? [];
check( 'saving a type in the editor keeps the label of each field, one that is renamed with it, and gives none to a field that had none', ( $kept['title']['label']['de_DE'] ?? null ) === 'Überschrift' && ( $kept['venue']['label']['en_US'] ?? null ) === 'Where'
	&& ( $kept['seats']['label'] ?? null ) === 'Seats' && array_key_exists( 'label', $kept['extra'] ) === false && array_key_exists( 'odd', $kept ) === false );
check( '...and the hint of each field in the same way: kept in its language map or as a string, kept with a rename, none for a field that had none', ( $kept['title']['hint']['de_DE'] ?? null ) === 'Zur Überschrift' && ( $kept['venue']['hint']['en_US'] ?? null ) === 'About the place'
	&& ( $kept['seats']['hint'] ?? null ) === 'About the seats' && array_key_exists( 'hint', $kept['extra'] ) === false );

// A type says how many elements it holds - the second line of its row - and an element whose uri is long and not ascii
// is one of them: the answer is still text, so the panel's answer can be encoded at all
\Nino\Filesystem::putFileContent( $appData, '/elements/langtype.php', [
	'title'	=> 'Umlaute',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*'			=> [ '*' => [] ],
] );
\Nino\Elements::insertElement( $appData, '/langtype/'. str_repeat( 'a', 144 ). 'über-uns', [ 'title' => 'Ü' ], 'de_DE' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
$langRow = $body['types'][ array_search( 'langtype', array_column( $body['types'], 'type' ), true ) ] ?? [];
check( 'a type answers the number of its elements, whatever their names are', $status === 200 && ( $langRow['count'] ?? null ) === 1 && array_key_exists( 'descr', $langRow ) === false );
check( '...and the answer can be encoded at all', json_encode( $body ) !== false );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'nope' ] );
check( 'apiList 404s for an unknown type', $status === 404 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'first', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'title' => 'Erster', 'views' => 3 ],
] );
check( 'apiSave inserts a new element', $status === 200 );
check( 'apiSave returns the stored element', ( $body['element']['title'] ?? null ) === 'Erster' && ( $body['element']['views'] ?? null ) === 3 );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'not a slug', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'title' => 'x' ],
] );
check( 'apiSave rejects a new uri that is not a plain slug', $status === 400 );

// The second locale of the same element - what the frontend's _saveLocales()
// sends as a follow-up request, global fields omitted (position > 0)
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'first', 'locale' => 'en_US', 'isNew' => false,
	'fields' => [ 'title' => 'First' ],
] );
check( 'apiSave updates a second locale of the same element', $status === 200 );

// --- a veto that names the fields it refuses ---------------------------------
//
// The panel answers the callback's sentence at the field, for every way the
// panel writes: a new element, a change, a copy (a new element again) and
// another language. A veto that names nothing is answered as it ever was.

echo "Elements::apiSave - a veto that names fields\n";

\Nino\Filesystem::putFileContent( $appData, '/elements/vetotype.php', [
	'title'	=> 'Veto Type',
	'model'	=> [
		'title'	=> [ 'type' => 'string', 'locale' => true ],
		'start'	=> [ 'type' => 'integer' ],
		'stop'	=> [ 'type' => 'integer' ],
	],
	'*'			=> [ '*' => [] ],
] );

$vetoMode = 'fields';
$vetoSeen = [];
$veto = function( &$appData, &$typeData ) use ( &$vetoMode, &$vetoSeen ) {

	$write = \Nino\Elements::writing( $appData );
	$vetoSeen[] = [ $write['operation'], $write['uri'], $write['locale'] ];
	$new = $write['new'];

	// Refused only what ends before it starts
	if( $vetoMode === 'none' || ( $new['start'] ?? 0 ) <= ( $new['stop'] ?? PHP_INT_MAX ) )
		return $typeData;

	if( $vetoMode === 'plain' )
		return false;

	if( $vetoMode === 'unknown' )
		return \Nino\Elements::refuse( $appData, 'nothere', 'A field the type does not have.' );

	if( $vetoMode === 'unknown-first' ) {
		\Nino\Elements::refuse( $appData, 'nothere', 'A sentence for no field.', 'vetotype_general' );
		\Nino\Elements::refuse( $appData, 'also-nothere', 'And another for none.' );
		return \Nino\Elements::refuse( $appData, 'stop', 'The sentence of a field.', 'vetotype_order' );
	}

	if( $vetoMode === 'uri' )
		return \Nino\Elements::refuse( $appData, '.uri', 'The address is taken.' );

	if( $vetoMode === 'three' ) {
		\Nino\Elements::refuse( $appData, 'title', 'First of three.' );
		\Nino\Elements::refuse( $appData, 'stop', 'Second of three.' );
		return \Nino\Elements::refuse( $appData, 'start', 'Third of three.' );
	}

	\Nino\Elements::refuse( $appData, 'stop', 'The end lies before the start.', 'vetotype_order' );

	if( $vetoMode === 'two' )
		\Nino\Elements::refuse( $appData, 'start', 'The start lies after the end.' );

	return false;
};
foreach( [ 'insert', 'update' ] as $operation )
	\Nino\Callbacks::registerCallback( $appData, '/nino/elements/vetotype/'. $operation, $veto );

$save = static fn( array $data ): array => callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', $data + [ 'type' => 'vetotype', 'locale' => 'de_DE', 'isNew' => true ] );

[ $status ] = $save( [ 'uri' => 'good', 'fields' => [ 'title' => 'Gut', 'start' => 1, 'stop' => 2 ] ] );
check( 'a save the veto lets through is answered as ever', $status === 200 );

[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'title' => 'Schlecht', 'start' => 5, 'stop' => 2 ] ] );
check( 'a new element the veto refuses is a 400 that says the sentence, the field and the code', $status === 400 && $body['error'] === 'The end lies before the start.' && $body['field'] === 'stop' && $body['code'] === 'vetotype_order' );
check( '...with the field in a list of fields, each with its sentence and code', $body['fields'] === [ [ 'field' => 'stop', 'error' => 'The end lies before the start.', 'code' => 'vetotype_order' ] ] );
check( '...and nothing written', \Nino\Elements::getElement( $appData, '/vetotype/bad', 'de_DE' ) === false );

[ $status, $body ] = $save( [ 'uri' => 'good', 'isNew' => false, 'fields' => [ 'start' => 9 ] ] );
check( 'a change the veto refuses names the field too - judged against the element as it will stand', $status === 400 && $body['field'] === 'stop' && \Nino\Elements::getElement( $appData, '/vetotype/good', 'de_DE' )['start'] === 1 );

[ $status, $body ] = $save( [ 'uri' => 'copy-of-good', 'fields' => [ 'title' => 'Gut', 'start' => 9, 'stop' => 2 ] ] );
check( 'a copy, which the panel sends as a new element, is refused the same way', $status === 400 && $body['field'] === 'stop' && ( $vetoSeen[ array_key_last( $vetoSeen ) ][0] ?? '' ) === 'insert' );

[ $status, $body ] = $save( [ 'uri' => 'good', 'isNew' => false, 'locale' => 'en_US', 'fields' => [ 'title' => 'Good', 'start' => 9 ] ] );
check( 'the version in another language is refused the same way, and the veto is told the language', $status === 400 && $body['field'] === 'stop' && ( $vetoSeen[ array_key_last( $vetoSeen ) ][2] ?? '' ) === 'en_US' );

[ $status, $body ] = $save( [ 'uri' => 'good', 'fields' => [ 'title' => 'Gut', 'start' => 1, 'stop' => 2 ] ] );
check( 'a failure that is no veto is answered as itself, with the code of its kind - the refusals of the save before are not its answer', $status === 400 && array_keys( $body ) === [ 'error', 'code' ] && $body['code'] === 'elements_exists' && in_array( $body['error'], [ 'The end lies before the start.', 'The start lies after the end.' ], true ) === false );

$vetoMode = 'two';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'a veto that refuses two fields: the answer says the first as its sentence and field, and lists both in the order named',
	$status === 400 && $body['error'] === 'The end lies before the start.' && $body['field'] === 'stop' && array_column( $body['fields'], 'field' ) === [ 'stop', 'start' ] && $body['fields'][1]['error'] === 'The start lies after the end.' );

$vetoMode = 'unknown';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'a field the type does not have is a sentence without a field: nothing for the panel to mark', $status === 400 && $body['error'] === 'A field the type does not have.' && isset( $body['field'] ) === false && isset( $body['fields'] ) === false );

$vetoMode = 'unknown-first';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'a sentence for a field the type does not have is said in the status line, all of them in their order, whatever comes after it', $status === 400 && $body['error'] === 'A sentence for no field. And another for none.' && $body['field'] === 'stop' );
check( '...the list holds the field the type has - and the code is the code of one sentence only, so the sentences of two have none', $body['fields'] === [ [ 'field' => 'stop', 'error' => 'The sentence of a field.', 'code' => 'vetotype_order' ] ] && isset( $body['code'] ) === false );

$vetoMode = 'uri';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'the name of the element is a field a veto may refuse', $status === 400 && $body['field'] === '.uri' && $body['error'] === 'The address is taken.' && array_column( $body['fields'], 'field' ) === [ '.uri' ] );

$vetoMode = 'three';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'three refusals are three fields, the first of them the field and the sentence', $status === 400 && array_column( $body['fields'], 'field' ) === [ 'title', 'stop', 'start' ] && $body['field'] === 'title' && $body['error'] === 'First of three.' );

$vetoMode = 'plain';
[ $status, $body ] = $save( [ 'uri' => 'bad', 'fields' => [ 'start' => 5, 'stop' => 2 ] ] );
check( 'a veto that names no field is answered with a sentence of the kernel and the code of a veto - the body is the error and the code and nothing else', $status === 400 && array_keys( $body ) === [ 'error', 'code' ] && $body['code'] === 'elements_vetoed' && is_string( $body['error'] ) === true && $body['error'] !== '' );

$vetoMode = 'none';
[ $status, $body ] = $save( [ 'uri' => 'free', 'fields' => [ 'title' => 'Frei', 'start' => 5, 'stop' => 2 ] ] );
check( 'a save nobody refuses is answered without a trace of an earlier refusal', $status === 200 && array_keys( $body ) === [ 'element', 'nextUri' ] );

echo "\n";

// --- a number field left empty ----------------------------------------------
//
// The form sends null for an integer or a double with nothing in it. The element
// is then saved as if the field had never been set: no key in its bucket, no 0 -
// 0 is a position of its own and sorts before 10. 0 typed stays 0.

\Nino\Filesystem::putFileContent( $appData, '/elements/numbers.php', [
	'title'	=> 'Numbers',
	'model'	=> [
		'title'		=> [ 'type' => 'string', 'locale' => true ],
		'order'		=> [ 'type' => 'integer' ],
		'weight'	=> [ 'type' => 'double', 'locale' => true ],
		'count'		=> [ 'type' => 'integer', 'required' => true ],
		'views'		=> [ 'type' => 'integer', 'default' => 5 ],
	],
	'*'			=> [ '*' => [ 'views' => 5 ] ],
] );

$saveNumbers = static function( string $uri, array $fields, bool $isNew = true, string $locale = 'de_DE' ) use ( &$appData ): array {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'numbers', 'uri' => $uri, 'locale' => $locale, 'isNew' => $isNew, 'fields' => $fields ] );
	return [ $status, $body ];
};
$numbersOnDisk = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/elements/numbers.php', false );

[ $status, $body ] = $saveNumbers( 'blank', [ 'title' => 'Blank', 'order' => null, 'weight' => null, 'count' => 1 ] );
$disk = $numbersOnDisk();
check( 'a new element with its empty number fields sent as null is saved', $status === 200 );
check( '...without a value for them: no key in the global bucket, none in the translation', array_key_exists( 'order', $disk['*']['blank'] ) === false && array_key_exists( 'weight', $disk['de_DE']['blank'] ) === false );
check( '...and the element answered has no such field, so nothing reads as 0', array_key_exists( 'order', $body['element'] ) === false && array_key_exists( 'weight', $body['element'] ) === false );
[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiGet', [ 'type' => 'numbers', 'uri' => 'blank' ] );
check( '...and get answers the field without a value, not 0', array_key_exists( 'order', $body['global'] ) === true && $body['global']['order'] === null && array_key_exists( 'weight', $body['locales']['de_DE'] ) === true && $body['locales']['de_DE']['weight'] === null );

[ $status, $body ] = $saveNumbers( 'ten', [ 'title' => 'Ten', 'order' => 10, 'weight' => 2, 'count' => 1 ] );
check( 'a number is saved as that number, a whole double as a float', $status === 200 && ( $numbersOnDisk()['*']['ten']['order'] ?? null ) === 10 && ( $numbersOnDisk()['de_DE']['ten']['weight'] ?? null ) === 2.0 );
[ $status ] = $saveNumbers( 'zero', [ 'title' => 'Zero', 'order' => 0, 'weight' => 0, 'count' => 0 ] );
check( '0 typed stays 0, in both kinds of field and in a required one', $status === 200 && ( $numbersOnDisk()['*']['zero']['order'] ?? null ) === 0 && ( $numbersOnDisk()['de_DE']['zero']['weight'] ?? null ) === 0.0 && ( $numbersOnDisk()['*']['zero']['count'] ?? null ) === 0 );

[ $status ] = $saveNumbers( 'ten', [ 'order' => null, 'weight' => null ], false );
$disk = $numbersOnDisk();
check( 'emptying a field that held a number takes the value away', $status === 200 && array_key_exists( 'order', $disk['*']['ten'] ) === false && array_key_exists( 'weight', $disk['de_DE']['ten'] ) === false );
check( '...and leaves the element\'s other fields where they are', ( $disk['de_DE']['ten']['title'] ?? null ) === 'Ten' && ( $disk['*']['ten']['count'] ?? null ) === 1 );

[ $status ] = $saveNumbers( 'zero', [ 'order' => null ], false );
check( 'a stored 0 is emptied like any other number', $status === 200 && array_key_exists( 'order', $numbersOnDisk()['*']['zero'] ) === false && ( $numbersOnDisk()['de_DE']['zero']['weight'] ?? null ) === 0.0 );

$before = $numbersOnDisk();
[ $status, $body ] = $saveNumbers( 'zero', [ 'order' => '' ], false );
check( 'an empty text is no number: refused with the wrong type, and nothing is written', $status === 400 && str_contains( (string) ( $body['error'] ?? $body['message'] ?? '' ), 'Wrong var type' ) === true && $numbersOnDisk() === $before );
check( '...and the refusal has the code of it, the key it is about as its parameter and as its field, for the sentence in the interface language', ( $body['code'] ?? null ) === 'elements_wrong_type' && ( $body['params'] ?? null ) === [ 'order' ] && ( $body['field'] ?? null ) === 'order' );
[ $status ] = $saveNumbers( 'zero', [ 'order' => 'abc' ], false );
check( '...as is any other text', $status === 400 && $numbersOnDisk() === $before );

[ $status, $body ] = $saveNumbers( 'nocount', [ 'title' => 'x', 'count' => null ] );
check( 'a required number sent as null is a missing field on insert', $status === 400 && str_contains( (string) ( $body['error'] ?? $body['message'] ?? '' ), 'Missing required element key \'count\'' ) === true && isset( $numbersOnDisk()['*']['nocount'] ) === false
	&& ( $body['code'] ?? null ) === 'elements_missing_key' && ( $body['field'] ?? null ) === 'count' );
[ $status ] = $saveNumbers( 'ten', [ 'count' => null ], false );
check( '...and on update, where the number it held stays', $status === 400 && ( $numbersOnDisk()['*']['ten']['count'] ?? null ) === 1 );

[ $status ] = $saveNumbers( 'ten', [ 'views' => 9 ], false );
check( 'a field with a model default holds a number of its own', $status === 200 && ( $numbersOnDisk()['*']['ten']['views'] ?? null ) === 9 );
[ $status, $body ] = $saveNumbers( 'ten', [ 'views' => null ], false );
check( '...emptied, it has no value of its own again and the element shows the default', $status === 200 && array_key_exists( 'views', $numbersOnDisk()['*']['ten'] ) === false && ( $body['element']['views'] ?? null ) === 5 );

$saveNumbers( 'solo', [ 'count' => 1, 'weight' => 1.5 ], true, 'en_US' );
check( 'an element whose only field in a translation is a number has an entry there', ( $numbersOnDisk()['en_US']['solo']['weight'] ?? null ) === 1.5 );
[ $status ] = $saveNumbers( 'solo', [ 'weight' => null ], false, 'en_US' );
check( 'emptying that number leaves no empty entry in the translation\'s bucket', $status === 200 && array_key_exists( 'solo', $numbersOnDisk()['en_US'] ?? [] ) === false && ( $numbersOnDisk()['*']['solo']['count'] ?? null ) === 1 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'contenttype' ] );
check( 'apiList succeeds', $status === 200 );
check( 'apiList finds the element across locales', count( $body['elements'] ) === 1 && $body['elements'][0]['uri'] === 'first' );
check( 'apiList labels an element by its title', $body['elements'][0]['label'] === 'Erster' );
$fromOf = fn( array $row ): array => (array) $row['from'];
check( 'an element is listed with the words of the language that was asked for, and none of them is another one\'s', $fromOf( $body['elements'][0] ) === [] );

// The list is in the language the workbench is set to. An element that has no
// words there is still listed, with the words another language holds, and the
// answer says for each field it took which language the words are from - so
// the cell never reads as empty where the element has text
[ , $inEnglish ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'contenttype', 'locale' => 'en_US' ] );
check( 'the list in a language the element has words in shows them', ( $inEnglish['elements'][0]['values']['title'] ?? null ) === 'First' && $inEnglish['elements'][0]['label'] === 'First' && $fromOf( $inEnglish['elements'][0] ) === [] );

callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'only-german', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'title' => 'Nur Deutsch', 'views' => 7 ],
] );
[ , $inEnglish ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'contenttype', 'locale' => 'en_US' ] );
$rows = array_column( $inEnglish['elements'], null, 'uri' );
check( 'an element with no words in the language asked for is listed, not left out', isset( $rows['only-german'] ) === true && count( $inEnglish['elements'] ) === 2 );
check( '...with the title of the other language, in the label and in the cell', ( $rows['only-german']['label'] ?? null ) === 'Nur Deutsch' && ( $rows['only-german']['values']['title'] ?? null ) === 'Nur Deutsch' );
check( '...the field it took named with the locale the words are from, in the spelling of the switch', $fromOf( $rows['only-german'] ) === [ 'title' => 'de_DE' ] );
check( '...a field every language shares is not named', ( $rows['only-german']['values']['views'] ?? null ) === 7 && isset( $fromOf( $rows['only-german'] )['views'] ) === false );

[ , $inGerman ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'contenttype', 'locale' => 'de_DE' ] );
check( 'in the language the element is written in it is its own', $fromOf( array_column( $inGerman['elements'], null, 'uri' )['only-german'] ) === [] );
check( 'no language asked for: every element once', count( $body['elements'] ) === 1 );

// An empty text is no text: the other language's takes its place, and is named
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'contenttype', 'uri' => 'empty-en', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Leer in Englisch', 'views' => 1 ] ] );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'contenttype', 'uri' => 'empty-en', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => '' ] ] );
[ , $inEnglish ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'contenttype', 'locale' => 'en_US' ] );
$emptied = array_column( $inEnglish['elements'], null, 'uri' )['empty-en'] ?? [];
check( 'a text that is empty in the language asked for counts as none: the other language\'s is shown and named', ( $emptied['values']['title'] ?? null ) === 'Leer in Englisch' && $fromOf( $emptied ) === [ 'title' => 'de_DE' ] );


// A type that has nothing but fields per language: an element that exists in one
// language only is in no global bucket, and is still listed in the others
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'langonly', 'title' => 'Language only', 'model' => [
	'title' 	=> [ 'type' => 'string', 'locale' => true ],
	'subtitle' 	=> [ 'type' => 'string', 'locale' => true ],
] ] );
check( 'a type of fields per language only is created', $status === 200 );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'langonly', 'uri' => 'solo', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Allein' ] ] );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'langonly', 'uri' => 'solo', 'locale' => 'fr_FR', 'isNew' => false, 'fields' => [ 'subtitle' => 'Seul' ] ] );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'langonly', 'uri' => 'german', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Nur in Deutsch' ] ] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'langonly', 'locale' => 'en_US' ] );
$rows = array_column( $listed['elements'], null, 'uri' );
check( 'an element that exists in another language only is listed, though no global field holds its uri', count( $rows ) === 2 && isset( $rows['german'] ) === true && ( $rows['german']['values']['title'] ?? null ) === 'Nur in Deutsch' );
check( '...every field says the language it comes from: a field from one language and one from another each have their own', $fromOf( $rows['solo'] ) === [ 'title' => 'de_DE', 'subtitle' => 'fr_FR' ] );

// The element no global bucket knows: its uri stands in the bucket of one language only, which is what a
// type of fields per language holds once the entry of '*' is not there. A list that asks the language
// itself would not find it in another one
\Nino\Filesystem::putFileContent( $appData, '/elements/ghosttype.php', [
	'title'	=> 'Ghost Type',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*'			=> [ '*' => [] ],
	'de_DE'	=> [ 'ghost' => [ 'title' => 'Geist' ] ],
] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'ghosttype', 'locale' => 'en_US' ] );
check( 'an element with no global field, that exists in one other language only, is listed with that language\'s title', array_column( $listed['elements'] ?? [], 'label', 'uri' ) === [ 'ghost' => 'Geist' ] && $fromOf( $listed['elements'][0] ) === [ 'title' => 'de_DE' ] );

// Translating it: the element exists in German only, and saving the English text is what makes it
// exist in English as well. One no language holds is refused, as it is
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'ghosttype', 'uri' => 'ghost', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => 'Ghost' ] ] );
check( 'the text of a language an element has none in yet is saved, when it exists in another', $status === 200 );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'ghosttype', 'locale' => 'en_US' ] );
check( '...the list in that language shows the element\'s own text and names nothing', ( $listed['elements'][0]['label'] ?? null ) === 'Ghost' && $fromOf( $listed['elements'][0] ) === [] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'ghosttype', 'locale' => 'de_DE' ] );
check( '...and the other language is as it was', ( $listed['elements'][0]['label'] ?? null ) === 'Geist' );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'ghosttype', 'uri' => 'nobody', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => 'Nobody' ] ] );
check( 'an element no language has is refused all the same', $status === 404 );

// A text in a language the site does not serve - a bucket with no text file, or one switched off - is read by
// the fallback, so it is named as well
\Nino\Filesystem::putFileContent( $appData, '/elements/offtype.php', [
	'title'	=> 'Off Type',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*'			=> [ '*' => [], 'solo' => [] ],
	'it_IT'	=> [ 'solo' => [ 'title' => 'Solo' ] ],
] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'offtype', 'locale' => 'en_US' ] );
check( 'a text from a language the site does not serve is shown and named with that language', ( $listed['elements'][0]['label'] ?? null ) === 'Solo' && $fromOf( $listed['elements'][0] ) === [ 'title' => 'it_IT' ] );

// A deleted element does not come back by a save: the delete takes it out of every bucket of the type file,
// those of languages the site does not serve included, and what an older delete left in such a bucket is not
// an element that a write may revive
\Nino\Filesystem::putFileContent( $appData, '/elements/gonetype.php', [
	'title'	=> 'Gone Type',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*'			=> [ '*' => [], 'alive' => [] ],
	'de_DE'	=> [ 'alive' => [ 'title' => 'Lebt' ] ],
	'it_IT'	=> [ 'alive' => [ 'title' => 'Vivo' ], 'old' => [ 'title' => 'Rest' ] ],
] );
$gone = fn(): array => \Nino\Filesystem::getFileContent( $appData, '/elements/gonetype.php', [] );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'gonetype', 'uri' => 'alive', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => 'Alive' ] ] );
check( 'an element that exists in a language of the site is translated, though a language the site does not serve holds a text of it too', $status === 200 && ( $gone()['en_US']['alive']['title'] ?? null ) === 'Alive' );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'gonetype', 'uri' => 'old', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => 'Back' ] ] );
check( 'what only a language the site does not serve still holds is no element: a save does not write it again', $status === 404 && isset( $gone()['en_US']['old'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'gonetype', 'uri' => 'alive' ] );
$left = array_filter( $gone(), fn( $bucket, $name ) => is_array( $bucket ) === true && $name !== 'model' && isset( $bucket['alive'] ), ARRAY_FILTER_USE_BOTH );
check( 'deleting an element takes it out of every bucket, the one of a language the site does not serve among them', $status === 200 && $left === [] );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'gonetype', 'uri' => 'alive', 'locale' => 'en_US', 'isNew' => false, 'fields' => [ 'title' => 'Again' ] ] );
check( '...and a save from a tab that was open before it does not bring it back', $status === 404 && array_filter( $gone(), fn( $bucket, $name ) => is_array( $bucket ) === true && $name !== 'model' && isset( $bucket['alive'] ), ARRAY_FILTER_USE_BOTH ) === [] );

// A type none of whose fields fits a cell is listed as a plain list of labels: the label's origin is
// answered all the same, though the title is no column
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'plainlist', 'title' => 'Plain list', 'model' => [
	'title' 	=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'photo' 	=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
] ] );
check( 'a type with no field a cell can show is created', $status === 200 );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'plainlist', 'uri' => 'one', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'title' => 'Eins' ] ] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'plainlist', 'locale' => 'en_US' ] );
check( 'the plain list has no column, and its label is the other language\'s title', $listed['columns'] === [] && ( $listed['elements'][0]['label'] ?? null ) === 'Eins' );
check( '...and says whose it is', $fromOf( $listed['elements'][0] ) === [ 'title' => 'de_DE' ] );

// Only 'title', and the element's own uri otherwise. Guessing a label from
// 'label'/'name' or from whichever string field came first in the model meant
// the list showed a different field per type, and reordering a model silently
// relabelled every row in it
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'labeltype', 'title' => 'Label Type', 'model' => [
	'name' 	=> [ 'type' => 'string' ],
	'label' => [ 'type' => 'string' ],
	'title' => [ 'type' => 'string' ],
] ] );
check( 'a type for the label rules is created', $status === 200 );

callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'labeltype', 'uri' => 'titled', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'name' => 'A name', 'label' => 'A label', 'title' => 'A title' ] ] );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'labeltype', 'uri' => 'untitled', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'name' => 'A name', 'label' => 'A label' ] ] );
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => 'labeltype', 'uri' => 'blank-title', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'name' => 'A name', 'title' => '' ] ] );

[ , $labelBody ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'labeltype' ] );
$labels = array_column( $labelBody['elements'], 'label', 'uri' );

check( 'a title wins', ( $labels['titled'] ?? null ) === 'A title' );
check( 'no title falls back to the element\'s own uri, not to "label" or "name"', ( $labels['untitled'] ?? null ) === '/untitled' );
check( 'an empty title counts as no title', ( $labels['blank-title'] ?? null ) === '/blank-title' );

// --- a type that numbers its own elements --------------------------------
//
// Some types have entries with no name worth putting in a url - a gallery
// image, a price row. Asking for one anyway is how a project ends up with
// "bild-2", "bild-2-neu", "bild-2-final". Such a type is switched to numbering
// in this editor; the kernel then allocates the uri (see
// Elements::AUTOINCREMENT_PAD), and the element form stops asking.

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiCreate', [
	'uri' => 'gallery', 'title' => 'Gallery', 'autoincrement' => true,
	'model' => [ 'caption' => [ 'type' => 'string' ] ],
] );
check( 'a type can be created numbered', $status === 200 && ( $body['autoincrement'] ?? null ) === true );

[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiGet', [ 'uri' => 'gallery' ] );
check( 'apiGet reports that this type numbers its elements', ( $body['autoincrement'] ?? null ) === true );
check( '...and names the uri the next element would get', ( $body['next'] ?? null ) === '00001' );

// The element form posts no uri at all for such a type - that is the request
// to be numbered, and it is the kernel that decides which number
[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'gallery', 'uri' => '', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'caption' => 'One' ] ] );
check( 'saving with no uri allocates the first number', $status === 200 && ( $body['element']['.uri'] ?? null ) === '/gallery/00001' );
check( '...and reports the next one back, so the form\'s promise stays true', ( $body['nextUri'] ?? null ) === '00002' );

[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'gallery', 'uri' => '', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'caption' => 'Two' ] ] );
check( 'the next save gets the next number', ( $body['element']['.uri'] ?? null ) === '/gallery/00002' );

[ , $listBody ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'gallery' ] );
check( 'both numbered elements are listed', array_column( $listBody['elements'], 'uri' ) === [ '00001', '00002' ] );

[ , $typesBody ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
$galleryEntry = array_column( $typesBody['types'], null, 'type' )['gallery'] ?? [];
check( 'the element form is told which types are numbered', ( $galleryEntry['autoincrement'] ?? null ) === true );
check( '...and what the next uri would be, so it can show it', ( $galleryEntry['nextUri'] ?? null ) === '00003' );

// An update names its element like any other - only the insert is uri-less
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'gallery', 'uri' => '00001', 'locale' => 'de_DE', 'isNew' => false, 'fields' => [ 'caption' => 'Edited' ] ] );
check( 'a numbered element updates under the uri it was given', $status === 200 );
check( '...and the edit actually landed', ( \Nino\Elements::getElement( $appData, '/gallery/00001', 'de_DE' )['caption'] ?? null ) === 'Edited' );

// The same request against a type that names its own elements stays a 400 -
// numbering is a property of the type, not a way to skip validation
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'labeltype', 'uri' => '', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'name' => 'x' ] ] );
check( 'an empty uri is still rejected for a type that is not numbered', $status === 400 );

// Turning numbering on later must not be able to collide with an element the
// type already has - including one that happens to look like a number
callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'labeltype', 'uri' => '00007', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'name' => 'seven' ] ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiSave', [
	'uri' => 'labeltype', 'title' => 'Label Type', 'autoincrement' => true,
	'model' => [ 'name' => [ 'type' => 'string' ], 'label' => [ 'type' => 'string' ], 'title' => [ 'type' => 'string' ] ] ] );
check( 'numbering can be switched on for an existing type', ( $body['autoincrement'] ?? null ) === true );

[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'labeltype', 'uri' => '', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'name' => 'eight' ] ] );
$seeded = $body['element']['.uri'] ?? null;
check( 'the counter starts past the highest number already in the type', $seeded === '/labeltype/00008' );
check( 'the elements that were named by hand keep their uris',
	( \Nino\Elements::getElement( $appData, '/labeltype/titled', 'de_DE' )['title'] ?? null ) === 'A title' );

// Switching it back off returns the type to being named by hand
[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiSave', [
	'uri' => 'labeltype', 'title' => 'Label Type', 'autoincrement' => false,
	'model' => [ 'name' => [ 'type' => 'string' ], 'label' => [ 'type' => 'string' ], 'title' => [ 'type' => 'string' ] ] ] );
check( 'numbering can be switched off again', ( $body['autoincrement'] ?? null ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'labeltype', 'uri' => '', 'locale' => 'de_DE', 'isNew' => true, 'fields' => [ 'name' => 'x' ] ] );
check( '...and an uri-less save is refused again', $status === 400 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiGet', [ 'type' => 'contenttype', 'uri' => 'first' ] );
check( 'apiGet succeeds', $status === 200 );
check( 'apiGet splits global fields out of the locale buckets', $body['global'] === [ 'views' => 3 ] );
check( 'apiGet keeps each locale\'s own translation', $body['locales']['de_DE']['title'] === 'Erster' && $body['locales']['en_US']['title'] === 'First' );

// An untranslated locale still shows up in the form, with empty fields: the
// element exists there (getElement resolves the shared '*' bucket, which is
// not empty), it just has no translation of its own yet. Same behaviour as
// _editor's equivalent - the form is the resolved view, not the storage
check( 'a locale with no translation of its own is still offered, with empty fields', array_key_exists( 'fr_FR', $body['locales'] ) === true && $body['locales']['fr_FR']['title'] === null );

// ...and this is exactly what the raw view is for: it shows the storage, so
// the difference between "translated" and "only resolving through '*'" -
// invisible in the form above - becomes readable
check( 'apiGet exposes the raw per-bucket storage', isset( $body['raw'] ) === true );
check( 'the global field sits in the "*" bucket, not in a locale one', $body['raw']['*'] === [ 'views' => 3 ] );
check( 'each locale bucket holds only that locale\'s own fields', $body['raw']['de_DE'] === [ 'title' => 'Erster' ] && $body['raw']['en_US'] === [ 'title' => 'First' ] );
check( 'a locale that only resolves through "*" has no bucket of its own at all', array_key_exists( 'fr_FR', $body['raw'] ) === false );
check( 'the raw view never leaks the type\'s own non-bucket keys', isset( $body['raw']['model'] ) === false && isset( $body['raw']['title'] ) === false );


echo "\nTranslations - native Text + Elements JSON round-trip\n";

// Translation fixtures deliberately mix public/per-locale content with
// global, blacklisted and image values which must never enter the package.
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $content ): array {
	$content['[[/translation/title]]'] 		= '<code>Nino</code> Start';
	$content['[[/translation/plain]]'] 		= 'Willkommen';
	$content['[[/translation/technical]]'] = 'do-not-translate';
	return $content;
} );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', function( array $content ): array {
	$content['[[/translation/title]]'] 		= '<code>Nino</code> Old';
	$content['[[/translation/plain]]'] 		= 'Old';
	$content['[[/translation/technical]]'] = 'technical';
	return $content;
} );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $content ): array {
	$content['[[/translation/global]]'] = 'Shared';
	return $content;
} );
\Nino\Filesystem::mutate( $appData, '/text/blacklist.php', function( array $content ): array {
	$content[] = '/translation/technical';
	return array_values( array_unique( $content ) );
} );

\Nino\Filesystem::putFileContent( $appData, '/elements/translationtype.php', [
	'title' => 'Translation Type',
	'model' => [
		'title' 			=> [ 'type' => 'string', 'locale' => true ],
		'description' => [ 'type' => 'string', 'locale' => true, 'html' => true ],
		'features' 		=> [ 'type' => 'array', 'locale' => true ],
		'views' 			=> [ 'type' => 'integer' ],
		'image' 			=> [ 'type' => 'image', 'locale' => true ],
		'related' 		=> [ 'type' => 'element', 'elementType' => 'brandnewtype', 'locale' => true ],
		// A whitelisted translatable field: what the import lets through has
		// to be what the kernel takes, or one bad value fails the whole element
		'code' 				=> [ 'type' => 'string', 'locale' => true, 'whitelist' => [ '01', '02' ] ],
	],
	'*' => [
		'*' => [],
		'item' => [ 'views' => 7 ],
	],
	'de_DE' => [
		'item' => [
			'title' => 'Projekt',
			'description' => '<code>Native</code>',
			'features' => [ 'Schnell', 'Klein' ],
			'image' => 'native.webp',
			'related' => '/brandnewtype/de',
			'code' => '01',
		],
	],
	'en_US' => [
		'item' => [
			'title' => 'Old project',
			'description' => '<code>Old</code>',
			'features' => [ 'Old' ],
			'image' => 'english.webp',
			'related' => '/brandnewtype/en',
			'code' => '01',
		],
	],
] );
unset( $appData['./nino/elements/cache'] );

[ $status, $info ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiInfo' );
check( 'apiInfo succeeds and fixes the source to the native locale', $status === 200 && $info['nativeLocale'] === 'de_DE' );
check( 'apiInfo offers every language that has a text file as an import target, each with whether the website serves it', $info['locales'] === [ [ 'locale' => 'de_DE', 'active' => true ], [ 'locale' => 'en_US', 'active' => true ], [ 'locale' => 'fr_FR', 'active' => true ] ] );

[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'translations/info' );
check( 'Translations is registered in Admin\'s central action dispatcher', $status === 200 );

[ $status, $translation ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiExport' );
check( 'apiExport returns a versioned translation document', $status === 200 && $translation['format'] === 'nino.translation' && $translation['version'] === 1 );
check( 'apiExport includes public native text without [[ ]] around its key', ( $translation['text']['/translation/title'] ?? null ) === '<code>Nino</code> Start' );
check( 'apiExport excludes global and blacklisted text', isset( $translation['text']['/translation/global'] ) === false && isset( $translation['text']['/translation/technical'] ) === false );
check( 'apiExport includes locale-scoped element content', ( $translation['elements']['translationtype']['item']['features'] ?? null ) === [ 'Schnell', 'Klein' ] );
check( 'apiExport excludes global and image element fields', isset( $translation['elements']['translationtype']['item']['views'] ) === false && isset( $translation['elements']['translationtype']['item']['image'] ) === false );
// A reference is per-locale content, but a uri is not translatable text - it
// is picked in the element form, where it shows as the element it points at
check( 'apiExport excludes element reference fields too', isset( $translation['elements']['translationtype']['item']['related'] ) === false );

// Post only a small translated subset: import is allowed to be partial and
// must count every invalid path while still applying valid siblings.
$translation['text'] = [
	'/translation/title' 		=> 'Home <code>Nino</code>',
	'/translation/plain' 		=> '<b>Welcome</b>',
	'/translation/global' 		=> 'HACKED',
	'/translation/technical' => 'HACKED',
	'/translation/unknown' 		=> 'HACKED',
];
$translation['elements'] = [
	'translationtype' => [
		'item' => [
			'title' => '<b>Project</b>',
			'description' => '<code>Translated</code><img src=x onerror=alert(1)>',
			'features' => [ 'One <b>x</b>', [ 'Deep <em>y</em>' ] ],
			'views' => 99,
			'image' => 'hacked.webp',
			'related' => '/brandnewtype/hacked',
			// '1' == '01' loosely, and the kernel compares strictly: a
			// pre-check that let it through made the whole element fail
			'code' => '1',
			'unknown' => 'HACKED',
		],
		'ghost' => [ 'title' => 'HACKED' ],
	],
	'unknown-type' => [ 'ghost' => [ 'title' => 'HACKED' ] ],
];

[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [
	'targetLocale' => 'en_US',
	'translation' => $translation,
] );
check( 'apiImport succeeds for a configured target locale', $status === 200 && $result['targetLocale'] === 'en_US' );
check( 'apiImport reports Text values and rejected keys separately', $result['text'] === [ 'imported' => 2, 'skipped' => 3 ] );
check( 'apiImport reports Element fields and rejected paths separately', $result['elements'] === [ 'imported' => 3, 'skipped' => 7 ] );

$translatedText = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$nativeText = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'Text import preserves allowed code markup and sanitizes plain text', $translatedText['[[/translation/title]]'] === 'Home <code>Nino</code>' && $translatedText['[[/translation/plain]]'] === 'Welcome' );
check( 'Text import leaves native source, global and technical values untouched', $nativeText['[[/translation/title]]'] === '<code>Nino</code> Start' && $translatedText['[[/translation/technical]]'] === 'technical' );

$translatedElements = \Nino\Filesystem::getFileContent( $appData, '/elements/translationtype.php', [] );
check( 'Element import sanitizes plain, HTML and nested array strings', $translatedElements['en_US']['item']['title'] === 'Project' && $translatedElements['en_US']['item']['description'] === '<code>Translated</code>' && $translatedElements['en_US']['item']['features'] === [ 'One x', [ 'Deep y' ] ] );
check( 'Element import cannot overwrite global or image fields', $translatedElements['*']['item']['views'] === 7 && $translatedElements['en_US']['item']['image'] === 'english.webp' );
check( '...nor an element reference, which is a choice rather than a translation', $translatedElements['en_US']['item']['related'] === '/brandnewtype/en' );
check( 'Element import leaves the native bucket untouched', $translatedElements['de_DE']['item']['title'] === 'Projekt' );
check( 'a value the kernel would refuse is skipped on its own, and its siblings are imported', $translatedElements['en_US']['item']['code'] === '01' && $translatedElements['en_US']['item']['title'] === 'Project' );

// A key that holds a line break and a field that keeps paragraphs: what comes
// back from a translator is held to the format, not to the inline tags alone
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $content ): array => $content + [ '[[/translation/closing]]' => 'Danke.<br>Grüße' ] );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $content ): array => $content + [ '[[/translation/closing]]' => 'Thanks.<br>Regards' ] );
\Nino\Filesystem::putFileContent( $appData, '/elements/translationformats.php', [
	'title' => 'Translation Formats',
	'model' => [
		'body' => [ 'type' => 'string', 'locale' => true, 'html' => true, 'blocks' => true ],
		'note' => [ 'type' => 'string', 'locale' => true, 'breaks' => true ],
	],
	'*'			=> [ '*' => [] ],
	'de_DE'	=> [ 'item' => [ 'body' => '<p>Eins</p>', 'note' => "Zeile 1\nZeile 2" ] ],
	'en_US'	=> [ 'item' => [ 'body' => '<p>One</p>', 'note' => 'Line' ] ],
] );
unset( $appData['./nino/elements/cache'] );

$formatsTranslation = $translation;
$formatsTranslation['text'] = [ '/translation/closing' => "Thanks.\nBest regards,<script>x</script>" ];
$formatsTranslation['elements'] = [ 'translationformats' => [ 'item' => [
	'body' => '<p>One</p><ul><li>a</li><li>b</li></ul><script>x</script>',
	'note' => "L1\nL2 <b>x</b>",
] ] ];
[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'en_US', 'translation' => $formatsTranslation ] );
$formatsText 			= \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$formatsElements 	= \Nino\Filesystem::getFileContent( $appData, '/elements/translationformats.php', [] );
check( 'a text key that holds a line break takes the newlines of its translation as breaks', $status === 200 && ( $formatsText['[[/translation/closing]]'] ?? '' ) === 'Thanks.<br>Best regards,' );
check( 'a blocks field keeps the paragraphs and the list of its translation', ( $formatsElements['en_US']['item']['body'] ?? '' ) === '<p>One</p><ul><li>a</li><li>b</li></ul>' );
check( 'a breaks field keeps its newlines, and loses its tags like any plain field', ( $formatsElements['en_US']['item']['note'] ?? '' ) === "L1\nL2 x" );

// An element stored by hand under a name that is no slug - '..' - is translated like any other: the import writes its fields through
// updateElement(), which refuses a name that names no element ('' and '*') and takes every other one
\Nino\Filesystem::putFileContent( $appData, '/elements/translationhand.php', [
	'title'	=> 'Translation by hand',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*'			=> [ '*' => [], '..' => [] ],
	'de_DE'	=> [ '..' => [ 'title' => 'Von Hand' ] ],
	'en_US'	=> [ '..' => [ 'title' => 'By hand' ] ],
] );
unset( $appData['./nino/elements/cache'] );

$handTranslation = $translation;
$handTranslation['text'] = [];
$handTranslation['elements'] = [ 'translationhand' => [ '..' => [ 'title' => 'Translated by hand' ] ] ];
[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'en_US', 'translation' => $handTranslation ] );
check( 'the import of the translation of an element stored under the name \'..\': its field is imported, none is skipped', $status === 200 && $result['elements'] === [ 'imported' => 1, 'skipped' => 0 ] && ( \Nino\Filesystem::getFileContent( $appData, '/elements/translationhand.php', [] )['en_US']['..']['title'] ?? '' ) === 'Translated by hand' );

$badTranslation = $translation;
$badTranslation['version'] = 99;
[ $status ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'en_US', 'translation' => $badTranslation ] );
check( 'apiImport rejects an incompatible format version', $status === 400 );
[ $status ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'xx_XX', 'translation' => $translation ] );
check( 'apiImport rejects an unknown target locale', $status === 400 );

// An empty value is no translation: it never blanks a text the language has, for a text and for an element field alike
$emptyTranslation = $translation;
$emptyTranslation['text'] = [ '/translation/title' => '', '/translation/plain' => '   ' ];
$emptyTranslation['elements'] = [ 'translationtype' => [ 'item' => [ 'title' => '', 'description' => ' ' ] ] ];
$translatedBefore = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$elementsBefore = \Nino\Filesystem::getFileContent( $appData, '/elements/translationtype.php', [] )['en_US']['item'];
[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'en_US', 'translation' => $emptyTranslation ] );
check( 'an empty value of the document - none, empty or whitespace - is skipped where the language has a text, and counted as skipped, for the texts and for the element fields',
	$status === 200 && $result['text'] === [ 'imported' => 0, 'skipped' => 2 ] && $result['elements'] === [ 'imported' => 0, 'skipped' => 2 ] );
check( '...and the texts and the fields stay as they were', \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] ) === $translatedBefore && \Nino\Filesystem::getFileContent( $appData, '/elements/translationtype.php', [] )['en_US']['item'] === $elementsBefore );
[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'fr_FR', 'translation' => $emptyTranslation ] );
check( '...where the language has none there is nothing to protect: the empty value is written as the empty text it is', $status === 200 && $result['text'] === [ 'imported' => 2, 'skipped' => 0 ] && $result['elements'] === [ 'imported' => 2, 'skipped' => 0 ]
	&& \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] )['[[/translation/title]]'] === '' );

// A language with a text file that the website does not serve is one a document is imported into: translated before it is switched on
\Nino\Filesystem::putFileContent( $appData, '/text/it_IT.php', [] );
[ , $infoOff ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiInfo' );
$offTranslation = $translation;
$offTranslation['text'] = [ '/translation/title' => 'Casa <code>Nino</code>' ];
$offTranslation['elements'] = [ 'translationtype' => [ 'item' => [ 'title' => 'Progetto' ] ] ];
[ $status, $result ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'it_IT', 'translation' => $offTranslation ] );
check( 'a language that has a text file and is not one of the site\'s is offered as a target, flagged as not served, and imported into: its text file and its element bucket hold the translation',
	end( $infoOff['locales'] ) === [ 'locale' => 'it_IT', 'active' => false ] && $status === 200 && $result['text'] === [ 'imported' => 1, 'skipped' => 0 ] && $result['elements'] === [ 'imported' => 1, 'skipped' => 0 ]
	&& \Nino\Filesystem::getFileContent( $appData, '/text/it_IT.php', [] )['[[/translation/title]]'] === 'Casa <code>Nino</code>' && \Nino\Filesystem::getFileContent( $appData, '/elements/translationtype.php', [] )['it_IT']['item']['title'] === 'Progetto'
	&& in_array( 'it_IT', \Nino\Locales::getAvailableLocales( $appData ), true ) === false );
unlink( \Nino\Filesystem::path( $appData, '/text/it_IT.php' ) );
unset( $appData['./nino/filesystem/cache'], $appData['./nino/locales/text'], $appData['./nino/html/filecache'], $appData['./nino/elements/cache'] );
[ $status ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'it_IT', 'translation' => $offTranslation ] );
check( '...and once its file is gone it is no target again', $status === 400 );

// A type file that does not parse, or returns no array, is a type that is not there for the translations too: info and export answer
// without it and with every other type whole, and an import that names it skips its fields. Never a ParseError out of the request
$translationOf = static function( array &$appData, string $action, array $data = [] ): array {
	try {
		return ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	} catch( \Throwable $e ) {
		return [ get_class( $e ), null ];
	}
};
[ , $healthyInfo ] = $translationOf( $appData, 'translations/info' );
[ , $healthyExport ] = $translationOf( $appData, 'translations/export' );
$brokenForms = [
	'a syntax error' => "<?php return [ 'title' => 'Broken', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ], '*' => [ 'a' => [] ], 'de_DE' => [ 'a' => [ 'title' => 'Alt' ] ] ;\n",
	'no array' => "<?php return 5;\n",
];
foreach( $brokenForms as $form => $code ) {
	$brokenFile = \Nino\Filesystem::path( $appData, '/elements/translationbroken.php' );
	file_put_contents( $brokenFile, $code );
	unset( $appData['./nino/filesystem/cache'], $appData['./nino/elements/cache'] );

	$notices = [];
	set_error_handler( static function( int $level, string $message ) use ( &$notices ): bool {
		$notices[] = $message;
		return true;
	} );
	[ $infoStatus, $info ] = $translationOf( $appData, 'translations/info' );
	[ $exportStatus, $export ] = $translationOf( $appData, 'translations/export' );
	$document = $healthyExport;
	$document['text'] = [];
	$document['elements'] = [ 'translationbroken' => [ 'a' => [ 'title' => 'Neu' ] ], 'translationtype' => [ 'item' => [ 'title' => 'Project X' ] ] ];
	[ $importStatus, $import ] = $translationOf( $appData, 'translations/import', [ 'targetLocale' => 'en_US', 'translation' => $document ] );
	restore_error_handler();

	check( 'a type file with '. $form. ': translations/info answers with the counts of the other types', $infoStatus === 200 && $info === $healthyInfo );
	check( '...translations/export answers with every other type whole and none of the broken one', $exportStatus === 200 && $export === $healthyExport && isset( $export['elements']['translationbroken'] ) === false );
	check( '...translations/import skips the fields of the broken type, counts them, and imports the healthy type beside it', $importStatus === 200 && $import['elements'] === [ 'imported' => 1, 'skipped' => 1 ]
		&& \Nino\Filesystem::getFileContent( $appData, '/elements/translationtype.php', [] )['en_US']['item']['title'] === 'Project X' );
	check( '...each read leaves the notice of a type that is not there, and the file is as it was', count( array_filter( $notices, static fn( string $message ): bool => str_contains( $message, 'Invalid element php file' ) && str_contains( $message, 'translationbroken' ) ) ) >= 3
		&& file_get_contents( $brokenFile ) === $code );

	unlink( $brokenFile );
	unset( $appData['./nino/filesystem/cache'], $appData['./nino/elements/cache'] );
	\Nino\Filesystem::mutate( $appData, '/elements/translationtype.php', function( array $fresh ): array {
		unset( $fresh['en_US']['item']['title'] );
		return $fresh;
	} );
}
unset( $appData['./nino/filesystem/cache'], $appData['./nino/elements/cache'] );
[ , $afterExport ] = $translationOf( $appData, 'translations/export' );
check( 'a type file that is not there is the same: the export of the others is the one it was', $afterExport === $healthyExport );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiExport' );
check( 'Translations actions require an authed _admin session', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

check( 'Routes says where it sits: the structure group, right after Element Types, under a fill', \Nino\Modules\Routes\Admin::nav() === [ 'routes', '/_admin/nav/routes', 20, 'structure' ] );


[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiGet', [ 'type' => 'contenttype', 'uri' => 'nope' ] );
check( 'apiGet 404s for an unknown element', $status === 404 );

// Regression guard for the exact shape that used to crash the kernel's own
// deleteElement()/queryElements(): a hand-authored type file's top-level
// 'title' is a plain string, not a bucket of entries. Fed in literally rather
// than read off disk - this is a pure function, and the fixture files earlier
// checks in this file mutate would make it a moving target
$handAuthored = [
	'title' => 'Hand Authored',
	'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ],
	'*' 		=> [ '*' => [], 'item1' => [ 'sort' => 1 ] ],
	'de_DE' => [ 'item1' => [ 'name' => 'Hallo' ], 'item2' => [ 'name' => 'Zwei' ] ],
];
check( 'rawBuckets survives a type file whose top-level "title" is a plain string', \Nino\Modules\Elements\Admin::rawBuckets( $handAuthored, 'item1' ) === [ '*' => [ 'sort' => 1 ], 'de_DE' => [ 'name' => 'Hallo' ] ] );
check( 'rawBuckets never returns another element\'s buckets', \Nino\Modules\Elements\Admin::rawBuckets( $handAuthored, 'item2' ) === [ 'de_DE' => [ 'name' => 'Zwei' ] ] );
check( 'rawBuckets returns nothing for an element that does not exist', \Nino\Modules\Elements\Admin::rawBuckets( $handAuthored, 'nope' ) === [] );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'contenttype', 'uri' => 'first' ] );
check( 'apiDelete succeeds', $status === 200 );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiGet', [ 'type' => 'contenttype', 'uri' => 'first' ] );
check( 'the deleted element is gone from every locale', $status === 404 );

// Deleting again is a no-op that still reports success: the kernel's
// deleteElement() unsets whatever is there and reports the write, it does not
// treat "already gone" as an error. Identical to _editor's own apiDelete -
// asserted here so a future change to either side has to be deliberate
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'contenttype', 'uri' => 'first' ] );
check( 'deleting an already-deleted element is an idempotent no-op, not an error', $status === 200 );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'nope', 'uri' => 'first' ] );
check( 'apiDelete 400s for an unknown type', $status === 400 );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
check( 'Elements actions require an authed _admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// Every action this module registers must actually resolve through the
// dispatcher - a typo in the action map would otherwise only surface in the ui
$dispatchable = true;
foreach( array_keys( \Nino\Modules\Elements\Admin::actions() ) as $actionName ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'type' => 'contenttype', 'uri' => 'first' ], $actionName );
	if( $status === 404 && ( $body['error'] ?? '' ) === 'unknown action' )
		$dispatchable = false;
}
check( 'every develements/* action is reachable through Admin::handlePost', $dispatchable === true );

echo "\n";


// --- Activity log: one entry is one line, and every write describes itself ---

echo "Activity log - one entry is one line, every write describes itself\n";

$appData['/nino/admin/logs'] = true;
$before = count( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) );
// What a posted template name could carry: a line break, then a second
// line shaped exactly like a real one
\Nino\Modules\Logs\Admin::record( $appData, 'editor@example.com', "Saved template \"x\"\n". date( 'Y-m-d H:i' ). "  root@example.com  Deleted every account" );
$lines = \Nino\Modules\Logs\Admin::recentLines( $appData, 500 );
check( 'a line break in a recorded value writes no second line', count( $lines ) === $before + 1 );
check( '...the whole value stays on the one line, attributed to who wrote it', count( array_filter( $lines, static fn( $l ): bool => str_starts_with( is_array( $l ) ? implode( ' ', $l ) : (string) $l, date( 'Y-m-d H:i' ). '  root@example.com' ) ) ) === 0 );

/*	...and one byte that is not valid utf-8, which is the reachable half of
	Http::_finalizeResponse()'s encoding contract (see http-smoke.php). A
	recorded line is built from what a panel posted (Admin::_logAction()),
	and a post is bytes: one latin-1 byte in an element name went into the
	log, json_encode() then refused the whole logs/list body, and false
	written into the body echoed as the empty string. The panel read that
	empty 200 as a success with nothing in it, showed a blank list, and said
	nothing - for every later opening too, until somebody edited the file by
	hand. The writer (\Nino\Activity) writes no line for a value that is not
	valid utf-8	*/
ninoWarnings();
\Nino\Modules\Logs\Admin::record( $appData, 'editor@example.com', "Saved element \"Gru\xdfe\"" );
check( 'a value with one malformed byte writes no line, and says so as a notice', count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ), static fn( $l ): bool => str_contains( is_array( $l ) ? implode( ' ', $l ) : (string) $l, 'Saved element "Gru' ) ) ) === 0
	&& count( array_filter( ninoWarnings(), static fn( string $w ): bool => str_starts_with( $w, 'Activity log write failed: ' ) ) ) === 1 );

// What a file written by an older kernel holds: the line with the malformed byte is in the day's file, in the file's own format
$plantedPath	= \Nino\Filesystem::path( $appData, \Nino\Activity::LOGS_DIR. '/'. date( 'Y-m-d' ). '.php' );
$plantedRaw		= is_file( $plantedPath ) === true ? (string) file_get_contents( $plantedPath ) : '';
$plantedLines	= $plantedRaw === '' ? [] : explode( "\n", (string) base64_decode( substr( $plantedRaw, strlen( \Nino\Backup\Seal::STUB_PREFIX ), -strlen( \Nino\Backup\Seal::STUB_SUFFIX ) ) ) );
$plantedLines[] = date( 'Y-m-d H:i' ). "  editor@example.com  Saved element \"Gru\xdfe\"";
file_put_contents( $plantedPath, \Nino\Backup\Seal::STUB_PREFIX. base64_encode( implode( "\n", $plantedLines ) ). \Nino\Backup\Seal::STUB_SUFFIX );
check( 'the planted line is in the file, malformed byte and all', str_contains( implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) ), "Saved element \"Gru\xdfe\"" ) );

$finalizeLogResponse = new ReflectionMethod( '\Nino\Http', '_finalizeResponse' );
$finalizeLogResponse->setAccessible( true );

$logListRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'header' => [], 'body' => '' ] ];
\Nino\Modules\Logs\Admin::apiList( $appData, $logListRequest );
check( 'logs/list answers with the lines', is_array( $logListRequest['/nino/http/response']['body']['lines'] ?? null ) === true );

$finalizeLogResponse->invokeArgs( null, [ &$logListRequest ] );
$logListBody = json_decode( (string) $logListRequest['/nino/http/response']['body'], true );
check( 'one malformed byte in a logged value does not blank the whole panel', is_array( $logListBody ) === true && $logListRequest['/nino/http/response']['statusCode'] === 200 );
check( '...and every other line is still there to read', count( array_filter( $logListBody['lines'] ?? [], static fn( $l ): bool => str_contains( is_array( $l ) ? implode( ' ', $l ) : (string) $l, 'Delete Element Type /deletable' ) === true ) ) === 1 );

/*	The write itself, where the day's file cannot be written: a directory
	standing in its place here, which is what a permission or a full disk
	does, provoked without either. Reading it and writing it both raised php's
	own warning, which the framework's handler ends the request on - so the
	action being logged died in its log line, and a panel listing the log died
	on the same file. And the lock taken for the write was released only on
	the way that succeeds	*/
$logsDir		= (string) ( new ReflectionClassConstant( '\Nino\Modules\Logs\Admin', 'LOGS_DIR' ) )->getValue();
$todayLog		= $logsDir. '/'. date( 'Y-m-d' ). '.php';
$todayPath	= \Nino\Filesystem::path( $appData, $todayLog );
$todayAside	= $todayPath. '.aside';

if( is_file( $todayPath ) === true )
	rename( $todayPath, $todayAside );
mkdir( $todayPath, 0755, true );

// What the code silenced with @ is not a warning anyone sees - the framework's
// handler and the harness's read error_reporting() the same way
ninoWarnings();
\Nino\Modules\Logs\Admin::record( $appData, 'editor@example.com', 'Blocked write' );
$blockedList = \Nino\Modules\Logs\Admin::recentLines( $appData, 5 );
$logWarnings = ninoWarnings();

check( 'a day\'s file that cannot be written or read raises no engine warning - the action being logged goes on', array_filter( $logWarnings, static fn( string $w ): bool => str_contains( $w, 'file_put_contents' ) || str_contains( $w, 'file_get_contents' ) ) === [] );
check( '...the failure is reported through the framework\'s own channel instead', count( array_filter( $logWarnings, static fn( string $w ): bool => str_starts_with( $w, 'Activity log write failed' ) ) ) === 1 );
// A guard rather than a regression: without a throw the old code released
// the lock too - what it did not do was release it past one
check( '...with the lock released whichever way the write went', \Nino\Filesystem::unlockFile( $appData, $todayLog ) === false );
check( '...and the listing past that file still answers', is_array( $blockedList ) === true );

rmdir( $todayPath );
if( is_file( $todayAside ) === true )
	rename( $todayAside, $todayPath );

\Nino\Modules\Logs\Admin::record( $appData, 'editor@example.com', 'After the block' );
check( 'the next line is written once the file can be again', str_contains( implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 5 ) ), 'After the block' ) === true );

// The shell asks the class that ran an action for its line (see
// Admin::_logAction()): a line on any other class is one nobody reads, which
// is how the whole Templates panel logged nothing. So: the handler of every
// one of these actions is the class asked, and it answers
$described = [
	[ \Nino\Modules\Routes\Admin::class,						'routes/save',				[ 'uri' => '/x' ],								'/x' ],
	[ \Nino\Modules\Routes\Admin::class,						'routes/delete',			[ 'uri' => '/x' ],								'/x' ],
	[ \Nino\Modules\Routes\Admin::class,						'routes/savetexts',		[ 'uri' => '/.newsletter' ],				'/.newsletter' ],
	[ \Nino\Modules\Config\Admin::class,						'config/save',				[ 'fields' => [ '/nino/cache/ttl' => 1 ] ],	'/nino/cache/ttl' ],
	[ \Nino\Modules\Images\Slots::class,						'slots/delete',				[ 'uri' => '/home/hero' ],					'/home/hero' ],
	[ \Nino\Modules\Language\Translations::class,	'translations/import',	[ 'targetLocale' => 'fr_FR' ],			'fr_FR' ],
	[ \Nino\Modules\Backups\Admin::class,					'backups/restore',		[ 'date' => '2026-09-05' ],				'2026-09-05' ],
	[ \Nino\Modules\Backups\Admin::class,					'backups/now',				[],																	'Backup' ],
	[ \Nino\Modules\Users\RecoveryPassword::class,		'recoverypw/save',		[],																	'Recovery Password' ],
	[ \Nino\Modules\Navigation\Admin::class,				'navs/delete',				[ 'key' => 'main' ],								'main' ],
	[ \Nino\Modules\Features\Admin::class,					'features/activate',	[ 'key' => 'sample' ],							'sample' ],
];
$silent = [];
foreach( $described as [ $class, $action, $data, $needle ] ) {
	$handler = $class::actions()[$action][0] ?? '';
	if( $handler !== $class || method_exists( $class, 'log' ) === false || str_contains( (string) $class::log( $action, $data ), $needle ) === false )
		$silent[] = $action;
}
check( 'every one of these writes is described by the class that runs it'. ( $silent === [] ? '' : ' - silent: '. implode( ', ', $silent ) ), $silent === [] );

// --- A type and an element saved as the form sends them leave their file as it is --------------------------

echo "Saved without a change\n";

/*	tests/fixtures/admin/elements-roundtrip.json is what the two scripts of the panels - the Element Types tab and the Elements
	form - read and send for one type and one element: the suites of both (tests/admin-elementtypes-js-smoke.js,
	tests/admin-elements-js-smoke.js) pin that the form sends exactly that for what it was given, and this one that the server
	keeps exactly that, byte for byte	*/
$roundtrip = json_decode( (string) file_get_contents( __DIR__. '/fixtures/admin/elements-roundtrip.json' ), true );

ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'roundmaker', 'title' => 'Makers', 'model' => [ 'name' => [ 'type' => 'string' ] ] ] );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => $roundtrip['type'], 'title' => $roundtrip['typePayload']['title'], 'model' => $roundtrip['typePayload']['model'], 'autoincrement' => $roundtrip['typePayload']['autoincrement'] ] );
check( 'the type the form sends is created', $status === 200 );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiGet' ], [ 'uri' => $roundtrip['type'] ] );
check( 'what the server keeps of it is the model the fixture says the form is given: one is the other read back', ( $body['model'] ?? null ) == $roundtrip['model'] && array_keys( $body['model'] ?? [] ) === array_keys( $roundtrip['model'] ) );

$typeFile = $sandbox. '/private/elements/'. $roundtrip['type']. '.php';
$typeBytes = (string) file_get_contents( $typeFile );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiSave' ], [ 'uri' => $roundtrip['type'], 'title' => $roundtrip['typePayload']['title'], 'model' => $roundtrip['typePayload']['model'], 'autoincrement' => $roundtrip['typePayload']['autoincrement'], 'renames' => [] ] );
check( 'a type saved without a change leaves its file byte for byte as it was', $status === 200 && (string) file_get_contents( $typeFile ) === $typeBytes );

foreach( [ 'ada', 'ben' ] as $maker )
	\Nino\Elements::insertElement( $appData, '/roundmaker/'. $maker, [ 'name' => ucfirst( $maker ) ], 'de_DE' );

\Nino\Elements::insertElement( $appData, '/'. $roundtrip['type']. '/hammer', array_merge( $roundtrip['stored']['global'], $roundtrip['stored']['locales']['de_DE'] ), 'de_DE' );

[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiGet' ], [ 'type' => $roundtrip['type'], 'uri' => 'hammer' ] );
check( 'the element the form is given is the one the fixture says: what the server answers for it - every language of the site, null where the element has no text', ( $body['global'] ?? null ) == $roundtrip['stored']['global']
	&& array_intersect_key( $body['locales'] ?? [], $roundtrip['stored']['locales'] ) == $roundtrip['stored']['locales'] );

$elementFile = $sandbox. '/private/elements/'. $roundtrip['type']. '.php';
$elementBytes = (string) file_get_contents( $elementFile );

foreach( $roundtrip['same'] as $locale => $fields ) {
	[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => $roundtrip['type'], 'uri' => 'hammer', 'locale' => $locale, 'isNew' => false, 'fields' => $fields ] );
	check( 'the fields a form in '. $locale. ' sends for what was changed, with the values the element holds, leave its file byte for byte as it was - the order of its keys, a switch that is off, a language it has no text in', $status === 200 && (string) file_get_contents( $elementFile ) === $elementBytes );
}

// An element written by hand: a save sends the fields that were changed, and the odd values and the missing fields of the rest stay as they are
$raw = [ 'active' => 1, 'stock' => '7', 'price' => 3 ];
\Nino\Filesystem::mutate( $appData, '/elements/'. $roundtrip['type']. '.php', static function( mixed $state ) use ( $raw ): array { $state = (array) $state; $state['*']['legacy'] = $raw; $state['de_DE']['legacy'] = [ 'title' => 'Alt', 'unknownfield' => 'x' ]; return $state; }, [] );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => $roundtrip['type'], 'uri' => 'legacy', 'locale' => 'de_DE', 'isNew' => false, 'fields' => [ 'title' => 'Neu' ] ] );
$after = \Nino\Filesystem::getFileContent( $appData, '/elements/'. $roundtrip['type']. '.php', [] );
check( 'a save of one field of an element written by hand writes that field and no other: what is stored as 1, as \'7\' or not at all stays as it is', $status === 200 && ( $after['*']['legacy'] ?? null ) === $raw && ( $after['de_DE']['legacy']['title'] ?? null ) === 'Neu' && ( $after['de_DE']['legacy']['unknownfield'] ?? null ) === 'x' && array_keys( $after['*']['legacy'] ) === array_keys( $raw ) );

// ...and the switch of a yes or no shows what the kernel delivers of it: the 1 of a hand-written file is on, as true is; 0 and a missing value are off
foreach( [ 'legacy' => 1, 'zero' => 0, 'word' => 'yes' ] as $handUri => $handValue )
	\Nino\Filesystem::mutate( $appData, '/elements/'. $roundtrip['type']. '.php', static function( mixed $state ) use ( $handUri, $handValue ): array { $state = (array) $state; $state['*'][$handUri]['active'] = $handValue; return $state; }, [] );
$handBytes = (string) file_get_contents( $elementFile );
$shown = [];
foreach( [ 'legacy', 'zero', 'word', 'hammer' ] as $handUri ) {
	[ , $body ] = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiGet' ], [ 'type' => $roundtrip['type'], 'uri' => $handUri ] );
	$shown[$handUri] = $body['global']['active'] ?? 'missing';
}
check( 'a yes or no is shown as the kernel delivers it: 1 is on, 0 and any other word are off, and a boolean stays what it is', $shown['legacy'] === true && $shown['zero'] === false && $shown['word'] === false && $shown['hammer'] === ( $roundtrip['stored']['global']['active'] ?? null ) );
check( 'reading the element for the form does not write its file', (string) file_get_contents( $elementFile ) === $handBytes );

// A copy of a type carries the words its fields are called in the element form
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'labelcopy', 'title' => 'L', 'model' => [ 'a' => [ 'type' => 'string', 'label' => [ 'de_DE' => 'Eins', 'en_US' => 'One' ] ], 'b' => [ 'type' => 'string', 'label' => '' ], 'c' => [ 'type' => 'string', 'label' => [ 'de_DE' => 5 ] ] ] ] );
$labelled = \Nino\Filesystem::getFileContent( $appData, '/elements/labelcopy.php', [] )['model'] ?? [];
check( 'a type created with labels keeps those that are words in a language or in many, and drops what is none', $status === 200 && ( $labelled['a']['label'] ?? null ) === [ 'de_DE' => 'Eins', 'en_US' => 'One' ] && isset( $labelled['b']['label'] ) === false && isset( $labelled['c']['label'] ) === false );
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiCreate' ], [ 'uri' => 'hintcopy', 'title' => 'H', 'model' => [ 'a' => [ 'type' => 'string', 'hint' => [ 'de_DE' => 'Eins', 'en_US' => 'One' ] ], 'b' => [ 'type' => 'string', 'hint' => '' ], 'c' => [ 'type' => 'string', 'hint' => [ 'de_DE' => 5 ] ], 'd' => [ 'type' => 'string', 'hint' => 'Text' ] ] ] );
$hinted = \Nino\Filesystem::getFileContent( $appData, '/elements/hintcopy.php', [] )['model'] ?? [];
check( 'a type created with hints keeps those that are words in a language or in many, as the labels, and drops what is none', $status === 200 && ( $hinted['a']['hint'] ?? null ) === [ 'de_DE' => 'Eins', 'en_US' => 'One' ] && ( $hinted['d']['hint'] ?? null ) === 'Text' && isset( $hinted['b']['hint'] ) === false && isset( $hinted['c']['hint'] ) === false );

echo "\n";


// --- The public functions of \Nino\Elements, and the panel's actions on them -------

echo "Elements API - POST /_admin answers what \\Nino\\Elements answers, byte for byte, every refusal with its code\n";

/** One POST /_admin through the token check and the dispatcher: the status and the bytes the client gets */
function liveBytes( array &$appData, string $action, array $data ): array {

	$_POST = [ 'action' => $action, 'data' => json_encode( $data ), '_csrf' => \Nino\Csrf::getToken( $appData ) ];
	$request = [ 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/_admin', 'REMOTE_ADDR' => '127.0.0.1' ];

	ninoBoot( $appData );
	\Nino\Http::request( $appData, $request );
	\Nino\Http::response( $appData, $request );

	$final = $request;
	( new \ReflectionMethod( \Nino\Http::class, '_finalizeResponse' ) )->invokeArgs( null, [ &$final ] );
	unset( $_POST['_csrf'], $_POST['action'], $_POST['data'] );

	return [ (int) $request['/nino/http/response']['statusCode'], (string) ( $final['/nino/http/response']['body'] ?? '' ) ];
}

/** The bytes of a body as the response writes them */
function bytesOf( array $body ): string {
	return (string) json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
}

ninoWireLive( $appData );

\Nino\Elements::insertElementType( $appData, '/apitype', [
	'title'	=> [ 'type' => 'string', 'required' => true ],
	'body'	=> [ 'type' => 'string', 'locale' => true ],
	'count'	=> [ 'type' => 'integer' ],
	'kind'	=> [ 'type' => 'string', 'whitelist' => [ 'a', 'b' ] ],
	'ref'		=> [ 'type' => 'element', 'elementType' => 'apitype' ],
	'pic'		=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'html'	=> [ 'type' => 'string', 'html' => true ],
] );
\Nino\Elements::insertElement( $appData, '/apitype/first', [ 'title' => 'First', 'body' => 'Erster', 'count' => 1 ], 'de_DE' );

foreach( [
	'api-door'			=> [ '/_admin/elements/manage' ],
	'api-described'	=> [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ],
	'api-blanket'		=> [ '/_admin/elements/manage', '/_admin/elements/*' ],
] as $local => $perms )
	\Nino\Auth::insertUser( $appData, $local. '@example.com', 'correct horse battery staple', $perms );

$apiVeto = false;
$apiRefuse = '';
$apiWarn = '';
$apiGuard = static function( array &$appData, mixed &$data ) use ( &$apiVeto, &$apiRefuse, &$apiWarn ): mixed {
	if( $apiWarn === 'callback' )
		trigger_error( 'a callback that talks', E_USER_WARNING );
	if( $apiWarn === 'listener' ) {
		trigger_error( 'the listener says no', E_USER_WARNING );
		return false;
	}
	if( $apiWarn === 'silenced' ) {
		@file_get_contents( '/nonexistent-directory/never.json' );
		return false;
	}
	if( $apiRefuse === 'one' )
		return \Nino\Elements::refuse( $appData, 'title', 'the title is taken', 'apitype_taken' );
	if( $apiRefuse === 'two' ) {
		\Nino\Elements::refuse( $appData, 'title', 'one', 'some_code' );
		return \Nino\Elements::refuse( $appData, 'nofield', 'general sentence', '' );
	}
	return $apiVeto === true ? false : null;
};
foreach( [ '/nino/elements/apitype/update', '/nino/elements/apitype/insert', '/nino/elements/delete/apitype' ] as $callbackName )
	\Nino\Callbacks::registerCallback( $appData, $callbackName, $apiGuard );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, mixed &$data ) use ( &$apiWarn ): void {
	if( $apiWarn === 'committed' )
		trigger_error( 'a hook that talks', E_USER_WARNING );
} );

ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );

// The status and the bytes of every refusal of the panel's actions that answer one without a write failure: the sentence and the line of its code, in the order of the body
$refusals = [
	[ 'get, a type that is none', 'elements/get', [ 'type' => 'nope', 'uri' => 'first' ], 404, [ 'error' => 'unknown type or element', 'code' => 'elements_type_unknown' ] ],
	[ 'get, an empty uri', 'elements/get', [ 'type' => 'apitype', 'uri' => '' ], 404, [ 'error' => 'unknown type or element', 'code' => 'elements_uri_invalid' ] ],
	[ 'get, a uri with a slash', 'elements/get', [ 'type' => 'apitype', 'uri' => 'a/b' ], 404, [ 'error' => 'unknown type or element', 'code' => 'elements_uri_invalid' ] ],
	[ 'get, an element nobody holds', 'elements/get', [ 'type' => 'apitype', 'uri' => 'ghost' ], 404, [ 'error' => 'element not found', 'code' => 'elements_unknown' ] ],
	[ 'save, a type that is none', 'elements/save', [ 'type' => 'nope', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'save, an empty uri', 'elements/save', [ 'type' => 'apitype', 'uri' => '', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'save, a uri with a slash', 'elements/save', [ 'type' => 'apitype', 'uri' => 'a/b', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'save, a new uri that is no slug', 'elements/save', [ 'type' => 'apitype', 'uri' => 'Bad uri!', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'save, a locale the site does not serve', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'zz_ZZ', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_locale_invalid' ] ],
	[ 'save, a uri with a slash in a locale the site does not serve: the uri is the reason', 'elements/save', [ 'type' => 'apitype', 'uri' => 'a/b', 'locale' => 'zz_ZZ', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'save, a type that is none with a uri and a locale that are none either: the type is the reason', 'elements/save', [ 'type' => 'nope', 'uri' => '', 'locale' => 'zz_ZZ', 'fields' => [] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'save, no locale', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_locale_invalid' ] ],
	[ 'save, an image set by its name', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'pic' => 'elements/apitype/x.png' ] ], 400, [ 'error' => 'an image is set by uploading it: pic', 'code' => 'elements_image_upload', 'params' => [ 'pic' ], 'field' => 'pic' ] ],
	[ 'save, a value of the wrong type', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'count' => 'abc' ] ], 400, [ 'error' => 'Wrong var type \'count\' in \'/apitype/first\'. \'integer\' required, \'string\' given.', 'code' => 'elements_wrong_type', 'params' => [ 'count' ], 'field' => 'count' ] ],
	[ 'save, a required key emptied', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => '' ] ], 400, [ 'error' => 'Missing required element key \'title\' in \'/apitype/first\'.', 'code' => 'elements_missing_key', 'params' => [ 'title' ], 'field' => 'title' ] ],
	[ 'save, a value that is not on the whitelist', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'kind' => 'z' ] ], 400, [ 'error' => 'Element value \'kind\' is not whitelisted.', 'code' => 'elements_value_refused', 'params' => [ 'kind' ], 'field' => 'kind' ] ],
	[ 'save, a reference into another type', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'ref' => '/other/x' ] ], 400, [ 'error' => 'Element reference \'ref\' in \'/apitype/first\' must point into \'apitype\', got \'/other/x\'.', 'code' => 'elements_reference', 'params' => [ 'ref' ], 'field' => 'ref' ] ],
	[ 'save, an element made twice', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'Element \'/apitype/first\' already exists.', 'code' => 'elements_exists' ] ],
	[ 'save, an element that is none', 'elements/save', [ 'type' => 'apitype', 'uri' => 'ghost', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 404, [ 'error' => 'Element \'/apitype/ghost\' does not exist.', 'code' => 'elements_unknown' ] ],
	[ 'delete, a type that is none', 'elements/delete', [ 'type' => 'nope', 'uri' => 'first' ], 400, [ 'error' => 'invalid type or uri', 'code' => 'elements_type_unknown' ] ],
	[ 'delete, a was that is a text', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first', 'was' => 'First' ], 400, [ 'error' => 'the option was is the element as read() answered it', 'code' => 'elements_stamp_invalid' ] ],
	[ 'delete, a was that is null', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first', 'was' => null ], 400, [ 'error' => 'the option was is the element as read() answered it', 'code' => 'elements_stamp_invalid' ] ],
	[ 'delete, a was with no locales', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first', 'was' => [ 'global' => [] ] ], 400, [ 'error' => 'the option was is the element as read() answered it', 'code' => 'elements_stamp_invalid' ] ],
	[ 'delete, a was whose language is a text', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first', 'was' => [ 'global' => [], 'locales' => [ 'de_DE' => 'x' ] ] ], 400, [ 'error' => 'the option was is the element as read() answered it', 'code' => 'elements_stamp_invalid' ] ],
	[ 'delete, an empty uri', 'elements/delete', [ 'type' => 'apitype', 'uri' => '' ], 400, [ 'error' => 'invalid type or uri', 'code' => 'elements_uri_invalid' ] ],
	[ 'delete, a uri with a slash', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'a/b' ], 400, [ 'error' => 'invalid type or uri', 'code' => 'elements_uri_invalid' ] ],
	[ 'list, a type that is none', 'elements/list', [ 'type' => 'nope' ], 404, [ 'error' => 'unknown type', 'code' => 'elements_type_unknown' ] ],
	[ 'fills, a type that is none', 'elements/fills', [ 'type' => 'nope', 'field' => 'title' ], 404, [ 'error' => 'unknown type', 'code' => 'elements_type_unknown' ] ],
	[ 'fills, a field that takes no placeholders', 'elements/fills', [ 'type' => 'apitype', 'field' => 'title' ], 403, [ 'error' => 'forbidden', 'code' => 'elements_fills_unavailable', 'params' => [ 'title' ], 'field' => 'title' ] ],
	[ 'fills, a field the model does not have', 'elements/fills', [ 'type' => 'apitype', 'field' => 'nosuchfield' ], 403, [ 'error' => 'forbidden', 'code' => 'elements_fills_unavailable', 'params' => [ 'nosuchfield' ], 'field' => 'nosuchfield' ] ],
	[ 'uploadimage, a type that is none', 'elements/uploadimage', [ 'type' => 'nope', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'uploadimage, a type that is none with an empty uri: the type is the reason', 'elements/uploadimage', [ 'type' => 'nope', 'uri' => '', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'uploadimage, an empty uri', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => '', 'locale' => 'de_DE', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'uploadimage, a uri with a slash in a locale the site does not serve: the uri is the reason', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'a/b', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'uploadimage, a locale the site does not serve', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_locale_invalid' ] ],
	[ 'uploadimage, a key that is no image field', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'title' ], 400, [ 'error' => 'not an image field', 'code' => 'elements_image_field', 'params' => [ 'title' ], 'field' => 'title' ] ],
	[ 'uploadimage, an element nobody holds', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'ghost', 'locale' => 'de_DE', 'key' => 'pic' ], 404, [ 'error' => 'element not found - save it once before uploading an image', 'code' => 'elements_unknown' ] ],
	[ 'uploadimage, a stamp that is a number', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'pic', 'stamp' => 5 ], 400, [ 'error' => 'the option stamp is the text the image was read with', 'code' => 'elements_stamp_invalid' ] ],
	[ 'uploadimage, a stamp that is a number for a key that is no image field: the stamp is told first', 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'title', 'stamp' => 5 ], 400, [ 'error' => 'the option stamp is the text the image was read with', 'code' => 'elements_stamp_invalid' ] ],
	[ 'removeimage, a stamp that is a list', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'pic', 'stamp' => [ 'x' ] ], 400, [ 'error' => 'the option stamp is the text the image was read with', 'code' => 'elements_stamp_invalid' ] ],
	[ 'removeimage, a stamp that is null', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'pic', 'stamp' => null ], 400, [ 'error' => 'the option stamp is the text the image was read with', 'code' => 'elements_stamp_invalid' ] ],
	[ 'removeimage, a type that is none', 'elements/removeimage', [ 'type' => 'nope', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'removeimage, a type that is none with an empty uri: the type is the reason', 'elements/removeimage', [ 'type' => 'nope', 'uri' => '', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_type_unknown' ] ],
	[ 'removeimage, an empty uri', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => '', 'locale' => 'de_DE', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'removeimage, a uri with a slash in a locale the site does not serve: the uri is the reason', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'a/b', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ],
	[ 'removeimage, a locale the site does not serve', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'zz_ZZ', 'key' => 'pic' ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_locale_invalid' ] ],
	[ 'removeimage, a key that is no image field', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'key' => 'title' ], 400, [ 'error' => 'not an image field', 'code' => 'elements_image_field', 'params' => [ 'title' ], 'field' => 'title' ] ],
	[ 'removeimage, an element nobody holds', 'elements/removeimage', [ 'type' => 'apitype', 'uri' => 'ghost', 'locale' => 'de_DE', 'key' => 'pic' ], 404, [ 'error' => 'element not found', 'code' => 'elements_unknown' ] ],
	[ 'types/get, a type that is none', 'types/get', [ 'uri' => 'nope' ], 404, [ 'error' => 'unknown type', 'code' => 'elements_type_unknown' ] ],
	[ 'types/save, a type that is none', 'types/save', [ 'uri' => 'nope', 'title' => 'Nope', 'model' => [ 'title' => [ 'type' => 'string' ] ] ], 404, [ 'error' => 'unknown type', 'code' => 'elements_type_unknown' ] ],
	[ 'types/save, a reference field with no type to point at', 'types/save', [ 'uri' => 'apitype', 'title' => 'Api', 'model' => [ 'link' => [ 'type' => 'element' ] ] ], 400, [ 'error' => 'field "link" is an element reference without a type to point at', 'code' => 'types_reference_missing', 'params' => [ 'link' ], 'field' => 'model' ] ],
	[ 'types/save, a reference field that points at a type that is none', 'types/save', [ 'uri' => 'apitype', 'title' => 'Api', 'model' => [ 'link' => [ 'type' => 'element', 'elementType' => 'nope' ] ] ], 400, [ 'error' => 'field "link" references the unknown element type "nope"', 'code' => 'types_reference_unknown', 'params' => [ 'link', 'nope' ], 'field' => 'model' ] ],
	[ 'types/create, a reference field with no type to point at', 'types/create', [ 'uri' => 'apinew', 'title' => 'New', 'model' => [ 'link' => [ 'type' => 'element' ] ] ], 400, [ 'error' => 'field "link" is an element reference without a type to point at', 'code' => 'types_reference_missing', 'params' => [ 'link' ], 'field' => 'model' ] ],
	[ 'types/create, a reference field that points at a type that is none', 'types/create', [ 'uri' => 'apinew', 'title' => 'New', 'model' => [ 'link' => [ 'type' => 'element', 'elementType' => 'nope' ] ] ], 400, [ 'error' => 'field "link" references the unknown element type "nope"', 'code' => 'types_reference_unknown', 'params' => [ 'link', 'nope' ], 'field' => 'model' ] ],
	[ 'types/delete, a type that is none', 'types/delete', [ 'uri' => 'nope', 'confirm' => 'nope' ], 404, [ 'error' => 'unknown element type', 'code' => 'elements_type_unknown' ] ],
];

foreach( $refusals as [ $label, $action, $data, $expectedStatus, $expectedBody ] ) {
	[ $status, $bytes ] = liveBytes( $appData, $action, $data );
	check( 'POST '. $label. ': '. $expectedStatus. ' and the bytes of the sentence with its code', $status === $expectedStatus && $bytes === bytesOf( $expectedBody ) );
}

// The image actions of the panel on the row '*' of a type file, which is no element: the upload of a picture for it wrote the file, took it
// back after the refusal of the write and answered 400 elements_save_failed (measured). Refused before anything is written, with the
// code of every other uri that names no element. A picture's file is named after the element, so the upload refuses a name that cannot be
// part of a path as well; the removal of a picture reads the file from the field and refuses '*' and '' only, so an element stored as '..'
// gets its picture removed
$typeBytesOf = static fn( string $uri ): string|false => @file_get_contents( $sandbox. '/private/elements/'. $uri. '.php' );
$imagesBelow = static function() use ( $sandbox ): array {
	$found = [];
	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $sandbox. '/public', \FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true && str_contains( $file->getPathname(), '/.cache/' ) === false )
			$found[] = substr( $file->getPathname(), strlen( $sandbox ) );
	sort( $found );
	return $found;
};
$uploadPng = $sandbox. '/upload-probe.png';
$gd = imagecreatetruecolor( 10, 10 );
imagepng( $gd, $uploadPng );
$_FILES['file'] = [ 'name' => 'probe.png', 'type' => 'image/png', 'tmp_name' => $uploadPng, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize( $uploadPng ) ];
$imagesBefore = $imagesBelow();
$typeBefore = $typeBytesOf( 'apitype' );
$uriInvalid = bytesOf( [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] );
foreach( [ 'uploadimage' => [ '*', '..', "a\0b" ], 'removeimage' => [ '*' ] ] as $action => $names )
	foreach( $names as $name ) {
		[ $status, $bytes ] = liveBytes( $appData, 'elements/'. $action, [ 'type' => 'apitype', 'uri' => $name, 'locale' => 'de_DE', 'key' => 'pic' ] );
		check( 'POST '. $action. ' with the bytes of a picture for the name \''. addcslashes( $name, "\0..\37\177" ). '\': 400 elements_uri_invalid', $status === 400 && $bytes === $uriInvalid );
	}
check( '...no file is written below public/ (the picture is not made and not taken back) and the type file is as it was', $imagesBelow() === $imagesBefore && $typeBytesOf( 'apitype' ) === $typeBefore );

$dots = \Nino\Filesystem::getFileContent( $appData, '/elements/apitype.php', [] );
$dots['*']['..'] = [ 'title' => 'Dots', 'pic' => 'elements/apitype/dots.10x10.png' ];
\Nino\Filesystem::putFileContent( $appData, '/elements/apitype.php', $dots );
\Nino\Filesystem::putFileContent( $appData, '/images/elements/apitype/dots.10x10.png', 'bytes' );
unset( $appData['./nino/elements/cache'] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/removeimage', [ 'type' => 'apitype', 'uri' => '..', 'locale' => 'de_DE', 'key' => 'pic' ] );
check( 'POST removeimage of an element stored as \'..\': 200 and the field is empty - the file is no upload of the element\'s own, so it stays', $status === 200 && ( \Nino\Elements::getElement( $appData, '/apitype/..', 'de_DE' )['pic'] ?? null ) === '' && \Nino\Filesystem::fileExists( $appData, '/images/elements/apitype/dots.10x10.png' ) === true );
check( '...and the picture of that element is uploaded to no path: the upload is refused', liveBytes( $appData, 'elements/uploadimage', [ 'type' => 'apitype', 'uri' => '..', 'locale' => 'de_DE', 'key' => 'pic' ] ) === [ 400, $uriInvalid ] );
\Nino\Elements::deleteElement( $appData, '/apitype/..', '*' );
@unlink( $sandbox. '/public/images/elements/apitype/dots.10x10.png' );
unset( $_FILES['file'] );
unlink( $uploadPng );

// The write failures of the type editor: a 500 with its code and nothing written. A save and a create fail where the lock of the
// type file cannot be taken - a directory stands in the place of the lock file, which no account, root included, can open as a file.
// A delete fails where the file cannot be unlinked, which only a directory without write access does and which root is never refused:
// run as root, the request runs as the user nobody for that one call: the effective user is changed and given back, as admin-backups-smoke.php does
// (filesystem-atomic-smoke.php becomes nobody for good, in a process of its own)
$lockOf = static fn( string $virtual ): string => $sandbox. '/private/data/.locks/'. sha1( $virtual ). '.lock';
// The lock file a write left there is taken away first: a directory cannot be made over it
$blockLock = static function( string $virtual ) use ( $lockOf ): void {
	@unlink( $lockOf( $virtual ) );
	mkdir( $lockOf( $virtual ), 0777, true );
};
$typeBytes = static fn( string $uri ): string|false => @file_get_contents( $sandbox. '/private/elements/'. $uri. '.php' );

\Nino\Elements::insertElementType( $appData, '/apitrash', [ 'title' => [ 'type' => 'string' ] ] );
$trashBefore = $typeBytes( 'apitrash' );
$saveModel = [ 'uri' => 'apitrash', 'title' => 'Trash', 'model' => [ 'title' => [ 'type' => 'string' ], 'more' => [ 'type' => 'string' ] ] ];

$blockLock( '/elements/apitrash.php' );
[ $status, $bytes ] = liveBytes( $appData, 'types/save', $saveModel );
rmdir( $lockOf( '/elements/apitrash.php' ) );
check( 'POST types/save of a type file that cannot be locked: 500, the sentence with types_save_failed, and the file is as it was', $status === 500 && $bytes === bytesOf( [ 'error' => 'could not save the type file', 'code' => 'types_save_failed' ] ) && $typeBytes( 'apitrash' ) === $trashBefore );

$blockLock( '/elements/apifresh.php' );
[ $status, $bytes ] = liveBytes( $appData, 'types/create', [ 'uri' => 'apifresh', 'title' => 'Fresh', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
rmdir( $lockOf( '/elements/apifresh.php' ) );
check( 'POST types/create of a type file that cannot be locked: 500, the sentence with types_save_failed, and no type file is made', $status === 500 && $bytes === bytesOf( [ 'error' => 'could not save the type file', 'code' => 'types_save_failed' ] ) && $typeBytes( 'apifresh' ) === false );

$nobody = function_exists( 'posix_geteuid' ) === true && posix_geteuid() === 0 ? posix_getpwnam( 'nobody' ) : null;
if( function_exists( 'posix_geteuid' ) === false || ( posix_geteuid() === 0 && $nobody === false ) )
	echo "  skip  - POST types/delete of a type file that cannot be unlinked: no user to run the request as that may not write the folder\n";
else {
	chmod( $sandbox. '/private/elements', 0555 );
	$became = false;

	// The user and the mode are given back whatever the request does: a throw between the two changes would end the run as nobody, with the folder closed and the sandbox left behind
	try {
		$became = $nobody !== null && posix_seteuid( $nobody['uid'] ) === true;
		[ $status, $bytes ] = liveBytes( $appData, 'types/delete', [ 'uri' => 'apitrash', 'confirm' => 'apitrash' ] );
	}
	finally {
		if( $became === true )
			posix_seteuid( 0 );
		chmod( $sandbox. '/private/elements', 0755 );
	}
	check( 'POST types/delete of a type file that cannot be unlinked: 500, the sentence with types_remove_failed, and the file stands', $status === 500 && $bytes === bytesOf( [ 'error' => 'could not remove the type file', 'code' => 'types_remove_failed' ] ) && $typeBytes( 'apitrash' ) === $trashBefore );
}

check( 'the bytes of a refusal that gained its code: the sentence, then the code line, in the writing of the response', liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'ghost' ] ) === [ 404, "{\n    \"error\": \"element not found\",\n    \"code\": \"elements_unknown\"\n}" ] );

// The same answers come out of the function, whose result the panel's body is made from
foreach( [
	[ 'get of an element nobody holds', 'elements/get', [ 'type' => 'apitype', 'uri' => 'ghost' ], \Nino\Elements::read( $appData, 'apitype', 'ghost' ) ],
	[ 'save of an element made twice', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], \Nino\Elements::save( $appData, 'apitype', 'first', 'de_DE', [ 'title' => 'X' ], [ 'new' => true ] ) ],
	[ 'delete in a type that is none', 'elements/delete', [ 'type' => 'nope', 'uri' => 'first' ], \Nino\Elements::remove( $appData, 'nope', 'first' ) ],
] as [ $label, $action, $data, $result ] ) {
	[ $status, $bytes ] = liveBytes( $appData, $action, $data );
	check( 'the function and the panel answer a '. $label. ' alike: the status, and the sentence and code of the body', $result['ok'] === false && $status === $result['status'] && $bytes === bytesOf( [ 'error' => $result['error'], 'code' => $result['code'] ] ) );
}

// A veto of a callback, a refusal of one with a field and with two sentences
$apiVeto = true;
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ] );
check( 'POST save, an update that a callback vetoes without a word: 400 \'save failed\' with elements_vetoed', $status === 400 && $bytes === bytesOf( [ 'error' => 'save failed', 'code' => 'elements_vetoed' ] ) );
$apiVeto = false;
$apiRefuse = 'one';
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ] );
check( 'POST save, a callback that refuses a field with a code: its sentence, its own code, the field and the list of fields', $status === 400 && $bytes === bytesOf( [ 'error' => 'the title is taken', 'code' => 'apitype_taken', 'field' => 'title', 'fields' => [ [ 'field' => 'title', 'error' => 'the title is taken', 'code' => 'apitype_taken' ] ] ] ) );
$apiRefuse = 'two';
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ] );
check( 'POST save, a callback that refuses with two sentences: the general one, no code, the field of the first and the list', $status === 400 && $bytes === bytesOf( [ 'error' => 'general sentence', 'field' => 'title', 'fields' => [ [ 'field' => 'title', 'error' => 'one', 'code' => 'some_code' ] ] ] ) );
$apiRefuse = '';
$apiVeto = true;
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first' ] );
check( 'POST delete, a callback that vetoes: 409 \'delete vetoed\' with elements_vetoed', $status === 409 && $bytes === bytesOf( [ 'error' => 'delete vetoed', 'code' => 'elements_vetoed' ] ) );
$apiVeto = false;

// The return value of the delete decides, not the notices that fall while it runs: an element that is gone is gone, its pictures with it,
// and the answer is 200 - through the function and through the panel's action alike
$warnedPicture = 'elements/apitype/warned.10x10.png';
foreach( [ 'callback' => 'a callback of the delete that raises a warning', 'committed' => 'a hook of /nino/elements/committed that raises a warning' ] as $mode => $what ) {
	foreach( [ 'function', 'POST' ] as $through ) {
		$apiWarn = '';
		\Nino\Elements::insertElement( $appData, '/apitype/warned', [ 'title' => 'Warned', 'pic' => $warnedPicture ], 'de_DE' );
		\Nino\Filesystem::putFileContent( $appData, '/images/'. $warnedPicture, 'bytes' );
		$apiWarn = $mode;
		ninoWarnings();
		if( $through === 'function' ) {
			$result = \Nino\Elements::remove( $appData, 'apitype', 'warned' );
			$answered = $result === [ 'ok' => true ];
		}
		else {
			[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'warned' ] );
			$answered = $status === 200 && $bytes === "{\n    \"ok\": true\n}";
		}
		$apiWarn = '';
		check( ucfirst( $through ). ' delete with '. $what. ': ok, the element is gone and so is its picture', $answered === true
			&& \Nino\Elements::getElement( $appData, '/apitype/warned', 'de_DE' ) === false && \Nino\Elements::getElement( $appData, '/apitype/warned', 'en_US' ) === false
			&& \Nino\Filesystem::fileExists( $appData, '/images/'. $warnedPicture ) === false && ninoWarnings() === [] );
	}
}

// The same for a save: a warning on the way is no refusal of a write that went through
foreach( [ 'callback' => 'a callback of the update that raises a warning', 'committed' => 'a hook of /nino/elements/committed that raises a warning' ] as $mode => $what ) {
	ninoWarnings();
	$apiWarn = $mode;
	[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Warned '. $mode ] ] );
	$apiWarn = '';
	$saved = json_decode( $bytes, true );
	check( 'POST save with '. $what. ': 200, and the element is written', $status === 200 && ( $saved['element']['title'] ?? null ) === 'Warned '. $mode && ( \Nino\Elements::getElement( $appData, '/apitype/first', 'de_DE' )['title'] ?? null ) === 'Warned '. $mode && ninoWarnings() === [] );
}
\Nino\Elements::updateElement( $appData, '/apitype/first', [ 'title' => 'First' ], 'de_DE' );

// The answers of success are the ones the panel always gave
[ $status, $bytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'first' ] );
check( 'POST get: 200 and global, locales, raw and the stamps of the pictures, with no ok in the body', $status === 200 && $bytes === bytesOf( [ 'global' => [ 'title' => 'First', 'count' => 1, 'kind' => null, 'ref' => null, 'pic' => null, 'html' => null ], 'locales' => array_replace( array_fill_keys( \Nino\Locales::getAvailableLocales( $appData ), [ 'body' => null ] ), [ 'de_DE' => [ 'body' => 'Erster' ] ] ), 'raw' => [ '*' => [ 'title' => 'First', 'count' => 1 ], 'de_DE' => [ 'body' => 'Erster' ] ], 'images' => [ 'global' => [ 'pic' => '' ], 'locales' => [] ] ] ) );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'second', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [ 'title' => 'Second' ] ] );
$saved = json_decode( $bytes, true );
check( 'POST save: 200 and element and nextUri, with no ok in the body', $status === 200 && array_keys( $saved ) === [ 'element', 'nextUri' ] && $saved['nextUri'] === '' && $saved['element']['.uri'] === '/apitype/second' );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'second' ] );
check( 'POST delete: 200 and {"ok": true}', $status === 200 && $bytes === "{\n    \"ok\": true\n}" );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'second' ] );
check( 'POST delete of an element that is gone: 200 all the same', $status === 200 && $bytes === "{\n    \"ok\": true\n}" );

// The list of a type: what it always answered, and with 'full' what elements/get answers for each element as well - so that the record of the
// panel opens from the row and steps from one element to the next without a request
\Nino\Elements::insertElement( $appData, '/apitype/listed', [ 'title' => 'Listed', 'body' => 'Gelistet', 'count' => 2 ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/apitype/listed', [ 'body' => 'Listed body' ], 'en_US' );

[ $status, $bytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'de_DE' ] );
$plainList = json_decode( $bytes, true );
check( 'POST list without full: 200, the columns and the rows of the panel - a uri, a label, the cells and where a cell was taken from - and nothing else', $status === 200 && array_keys( $plainList ) === [ 'columns', 'elements' ] && count( $plainList['elements'] ) === 2
	&& array_unique( array_map( static fn( array $row ): string => implode( ',', array_keys( $row ) ), $plainList['elements'] ) ) === [ 'uri,label,values,from' ] );

foreach( [ [ 'full set to a word' => 'yes' ], [ 'full set to 1' => 1 ], [ 'full set to false' => false ] ] as $odd ) {
	[ $status, $oddBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'de_DE', 'full' => reset( $odd ) ] );
	check( 'POST list with '. key( $odd ). ': the answer without full, byte for byte', $status === 200 && $oddBytes === $bytes );
}

[ $status, $fullBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'de_DE', 'full' => true ] );
$fullList = json_decode( $fullBytes, true );
check( 'POST list with full: 200, the same columns and rows, and each row adds its global values and the values of every language - no buckets and no stamps of pictures, which elements/get reads when they are needed', $status === 200 && $fullList['columns'] === $plainList['columns'] && count( $fullList['elements'] ) === 2
	&& array_unique( array_map( static fn( array $row ): string => implode( ',', array_keys( $row ) ), $fullList['elements'] ) ) === [ 'uri,label,values,from,global,locales' ] );
check( '...and every row without those two is the row of the answer without full', array_map( static fn( array $row ): array => array_intersect_key( $row, array_flip( [ 'uri', 'label', 'values', 'from' ] ) ), $fullList['elements'] ) === $plainList['elements'] );

foreach( $fullList['elements'] as $row ) {
	[ , $getBytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => $row['uri'] ] );
	$got = json_decode( $getBytes, true );
	check( '...and the two of '. $row['uri']. ' are what elements/get answers for it: the same values', array_intersect_key( $row, array_flip( [ 'global', 'locales' ] ) ) === array_intersect_key( $got, array_flip( [ 'global', 'locales' ] ) ) && isset( $got['raw'], $got['images'] ) );
}

[ $status, $oneBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'de_DE', 'full' => true, 'uri' => 'listed' ] );
$one = json_decode( $oneBytes, true );
check( 'POST list with a uri: the row of that element alone, as the whole list has it', $status === 200 && $one['columns'] === $fullList['columns'] && $one['elements'] === [ $fullList['elements'][1] ] && $fullList['elements'][1]['uri'] === 'listed' );
[ , $oneBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'de_DE', 'uri' => 'listed' ] );
check( '...and without full the row without the two', json_decode( $oneBytes, true )['elements'] === [ $plainList['elements'][1] ] );
[ $status, $noneBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'full' => true, 'uri' => 'ghost' ] );
check( 'POST list with the uri of an element nobody holds: 200 and no row', $status === 200 && json_decode( $noneBytes, true )['elements'] === [] );
$listedCells = $fullList['elements'][1];
check( '...the cells of a row are of the language asked for, the stored values of every language are in the row all the same', $listedCells['values']['body'] === 'Gelistet' && ( $listedCells['locales']['en_US']['body'] ?? null ) === 'Listed body' && ( $listedCells['locales']['de_DE']['body'] ?? null ) === 'Gelistet' );
[ , $enBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'locale' => 'en_US', 'full' => true ] );
check( '...and the cells follow the language, the values of the row do not', json_decode( $enBytes, true )['elements'][1]['values']['body'] === 'Listed body' && json_decode( $enBytes, true )['elements'][1]['locales'] === $listedCells['locales'] );
foreach( [ [ 'a list' => [ 'x' ] ], [ 'a number' => 5 ], [ 'an object' => [ 'a' => 1 ] ], [ 'null' => null ] ] as $odd ) {
	[ $status, $oddBytes ] = liveBytes( $appData, 'elements/list', [ 'type' => 'apitype', 'full' => true, 'uri' => reset( $odd ) ] );
	check( 'POST list with a uri that is '. key( $odd ). ': 400 with elements_uri_invalid, and no rows', $status === 400 && $oddBytes === bytesOf( [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_uri_invalid' ] ) );
}

// The list answers what the panel's door lets through: an account without the permission is refused, plain, with full and with a uri
ninoUser( $appData, 'api-nodoor@example.com', [ '/_admin/text/manage' ] );
foreach( [ 'plain' => [ 'type' => 'apitype' ], 'full' => [ 'type' => 'apitype', 'full' => true ], 'with a uri' => [ 'type' => 'apitype', 'full' => true, 'uri' => 'listed' ] ] as $what => $data ) {
	[ $status, $refusedBytes ] = liveBytes( $appData, 'elements/list', $data );
	check( 'POST list ('. $what. ') by an account without the door of the panel: 403, and no element in the answer', $status === 403 && str_contains( $refusedBytes, '"elements"' ) === false );
}
ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );
\Nino\Elements::remove( $appData, 'apitype', 'listed' );

// The scoped rights refuse in the function, and the panel says what it says
ninoUser( $appData, 'api-described@example.com', [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ] );
foreach( [
	[ 'insert', 'elements/save', [ 'type' => 'apitype', 'uri' => 'third', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [ 'title' => 'X' ] ], 403, [ 'error' => 'not allowed to add elements of this type', 'code' => 'elements_insert_not_allowed' ] ],
	[ 'a field', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'count' => 2 ] ], 403, [ 'error' => 'not allowed to change the field(s) count', 'code' => 'elements_fields_not_allowed', 'params' => [ 'count' ], 'field' => 'count' ] ],
	[ 'delete', 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first' ], 403, [ 'error' => 'not allowed to delete elements of this type', 'code' => 'elements_delete_not_allowed' ] ],
] as [ $label, $action, $data, $expectedStatus, $expectedBody ] ) {
	[ $status, $bytes ] = liveBytes( $appData, $action, $data );
	check( 'POST '. $label. ' of an account described in detail: 403 and the bytes of the sentence with its code', $status === $expectedStatus && $bytes === bytesOf( $expectedBody ) );
}

// What the panel answered before the functions, kept: an unknown field is asked like the others, the right to delete a numbered type's
// element is asked, the language is checked before the right to insert, and only a real true is a new element
\Nino\Elements::insertElementType( $appData, '/apinum', [ 'title' => [ 'type' => 'string' ] ], true );
$numbered = \Nino\Elements::insertElement( $appData, '/apinum/', [ 'title' => 'Numbered' ], 'de_DE' );
foreach( [
	[ 'a field the model does not have', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'nosuchfield' => 'X' ] ], 403, [ 'error' => 'not allowed to change the field(s) nosuchfield', 'code' => 'elements_fields_not_allowed', 'params' => [ 'nosuchfield' ], 'field' => 'nosuchfield' ] ],
	[ 'a field the model does not have beside one it may change', 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Y', 'nosuchfield' => 'X' ] ], 403, [ 'error' => 'not allowed to change the field(s) nosuchfield', 'code' => 'elements_fields_not_allowed', 'params' => [ 'nosuchfield' ], 'field' => 'nosuchfield' ] ],
	[ 'delete of an element of a numbered type', 'elements/delete', [ 'type' => 'apinum', 'uri' => basename( (string) ( $numbered['.uri'] ?? '' ) ) ], 403, [ 'error' => 'not allowed to delete elements of this type', 'code' => 'elements_delete_not_allowed' ] ],
	[ 'a new element in a language the site does not serve: the language is the reason, not the right to insert', 'elements/save', [ 'type' => 'apitype', 'uri' => 'zz1', 'isNew' => true, 'locale' => 'zz_ZZ', 'fields' => [ 'title' => 'X' ] ], 400, [ 'error' => 'invalid type, uri or locale', 'code' => 'elements_locale_invalid' ] ],
] as [ $label, $action, $data, $expectedStatus, $expectedBody ] ) {
	[ $status, $bytes ] = liveBytes( $appData, $action, $data );
	check( 'POST '. $label. ' of an account described in detail: '. $expectedStatus. ' and the bytes of the sentence with its code', $status === $expectedStatus && $bytes === bytesOf( $expectedBody ) );
}
check( '...the numbered element is still there', $numbered !== false && \Nino\Elements::getElement( $appData, (string) $numbered['.uri'], 'de_DE' ) !== false );
check( '...and nothing of the refused saves was written', ( \Nino\Elements::getElement( $appData, '/apitype/first', 'de_DE' )['title'] ?? null ) === 'First' && \Nino\Elements::getElement( $appData, '/apitype/zz1', 'de_DE' ) === false );

// isNew is a new element only as a boolean true: "true" and 1 are an update, as they were
\Nino\Auth::logoutUser( $appData );
ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );
foreach( [ 'the string "true"' => 'true', 'the number 1' => 1, 'a missing key' => null ] as $what => $isNew ) {
	$post = [ 'type' => 'apitype', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Flag' ] ] + ( $isNew === null ? [] : [ 'isNew' => $isNew ] );
	[ $status, $bytes ] = liveBytes( $appData, 'elements/save', $post + [ 'uri' => 'isnew-flag' ] );
	check( 'POST save with isNew as '. $what. ' of an element that is none: an update, so 404 \'does not exist\' and nothing is made', $status === 404 && $bytes === bytesOf( [ 'error' => 'Element \'/apitype/isnew-flag\' does not exist.', 'code' => 'elements_unknown' ] ) && \Nino\Elements::getElement( $appData, '/apitype/isnew-flag', 'de_DE' ) === false );
	[ $status, $bytes ] = liveBytes( $appData, 'elements/save', $post + [ 'uri' => 'first' ] );
	check( '...of one that is there: an update, 200', $status === 200 && ( json_decode( $bytes, true )['element']['title'] ?? null ) === 'Flag' );
}
\Nino\Elements::updateElement( $appData, '/apitype/first', [ 'title' => 'First' ], 'de_DE' );

// Two windows of the form: each read the element, each saves the field it changed with the value it read it with (the key 'was' beside
// 'fields'), and the second is told when the first has written the same field. The windows are two posts that go on from what the first
// get answered; the file is what both of them share
$stampCommitted = 0;
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, mixed &$data ) use ( &$stampCommitted ): void {
	$stampCommitted++;
} );
$typeFileBytes = static fn(): string => (string) file_get_contents( ninoSandboxDir( $appData ). '/private/elements/apitype.php' );
$logLines = static fn(): int => count( \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) );
\Nino\Elements::insertElement( $appData, '/apitype/win', [ 'title' => 'Read', 'count' => 1 ], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/apitype/win2', [ 'title' => 'Read 2', 'count' => 1 ], 'de_DE' );

[ $status, $bytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'win' ] );
$tabA = json_decode( $bytes, true );
$tabB = json_decode( $bytes, true );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By A' ], 'was' => [ 'title' => $tabA['global']['title'] ] ] );
$afterA = $typeFileBytes();
$committedAfterA = $stampCommitted;
$linesAfterA = $logLines();
check( 'POST save of the first window, with the value it read the field with: 200, the element, no stored', $status === 200 && array_keys( json_decode( $bytes, true ) ) === [ 'element', 'nextUri' ] && $committedAfterA > 0 );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By B' ], 'was' => [ 'title' => $tabB['global']['title'] ] ] );
check( 'POST save of the second window with the value it read: 409, the sentence, the code, the field and the fields, and what the first window stored', $status === 409 && $bytes === bytesOf( [ 'error' => 'changed since it was read: title', 'code' => 'elements_changed', 'params' => [ 'title' ], 'field' => 'title', 'fields' => [ [ 'field' => 'title', 'error' => 'changed since it was read', 'code' => 'elements_changed' ] ], 'stored' => [ 'title' => 'By A' ] ] ) );
check( '...the type file is as the first save left it, byte for byte, committed did not fire and the activity log has no line for the refused save', $typeFileBytes() === $afterA && $stampCommitted === $committedAfterA && $logLines() === $linesAfterA );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By B' ], 'was' => [ 'title' => 'By A' ] ] );
check( '...the second save with what the refusal said is stored: 200', $status === 200 && ( json_decode( $bytes, true )['element']['title'] ?? null ) === 'By B' && $stampCommitted > $committedAfterA && $logLines() > $linesAfterA );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By C' ], 'was' => [ 'title' => $tabA['global']['title'] ], 'force' => true ] );
check( 'POST save with an old value and force: 200, written over', $status === 200 && ( json_decode( $bytes, true )['element']['title'] ?? null ) === 'By C' );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By D' ] ] );
check( 'POST save with no was: 200, the last one wins as every caller of today has it', $status === 200 && ( json_decode( $bytes, true )['element']['title'] ?? null ) === 'By D' );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By E', 'count' => 3 ], 'was' => [ 'title' => 'By D' ] ] );
check( 'POST save with a was for one of its two fields: the other is not compared, 200', $status === 200 && ( json_decode( $bytes, true )['element']['count'] ?? null ) === 3 );
$invalid = bytesOf( [ 'error' => 'the option was is a list of the values that were read and the option force is true or false', 'code' => 'elements_stamp_invalid' ] );
$beforeInvalid = $typeFileBytes();
foreach( [ 'was as a string' => [ 'was' => 'By D' ], 'force as a string' => [ 'was' => [ 'title' => 'x' ], 'force' => 'true' ], 'force as a number' => [ 'force' => 1 ] ] as $what => $extra ) {
	[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Never' ] ] + $extra );
	check( 'POST save with '. $what. ': 400 elements_stamp_invalid and nothing is written', $status === 400 && $bytes === $invalid && $typeFileBytes() === $beforeInvalid );
}

// The element was deleted by another request, and this one has read it: nothing is made of what is left
[ $status, $bytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'win2' ] );
$other = $appData;
\Nino\Elements::remove( $other, 'apitype', 'win2' );
$goneBytes = $typeFileBytes();
foreach( [ 'a stamp' => [ 'was' => [ 'count' => 1 ] ], 'no stamp' => [] ] as $what => $extra ) {
	[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win2', 'locale' => 'de_DE', 'fields' => [ 'count' => 5 ] ] + $extra );
	check( 'POST save of an element another request deleted, with '. $what. ': 404 elements_unknown, nothing is made, the file is as it was', $status === 404 && $bytes === bytesOf( [ 'error' => 'Element \'/apitype/win2\' does not exist.', 'code' => 'elements_unknown' ] ) && $typeFileBytes() === $goneBytes && \Nino\Elements::getElement( $other, '/apitype/win2', 'de_DE' ) === false );
}

// An account described for one field: the stamp of that field works, and a field it may not write is 403 with no word of what it holds
\Nino\Elements::insertElement( $appData, '/apitype/win3', [ 'title' => 'Read 3', 'count' => 1 ], 'de_DE' );
ninoUser( $appData, 'api-described@example.com', [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win3', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Other window' ], 'was' => [ 'title' => 'Read 3' ] ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win3', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Mine' ], 'was' => [ 'title' => 'Read 3' ] ] );
check( 'POST save of an account described for the field, with a stale stamp of it: 409 with the value stored', $status === 409 && ( json_decode( $bytes, true )['stored'] ?? null ) === [ 'title' => 'Other window' ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'win3', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Mine', 'count' => 9 ], 'was' => [ 'title' => 'Read 3', 'count' => 1 ] ] );
check( '...a field it may not write beside it: 403 as with no stamp, and no stored in the answer', $status === 403 && $bytes === bytesOf( [ 'error' => 'not allowed to change the field(s) count', 'code' => 'elements_fields_not_allowed', 'params' => [ 'count' ], 'field' => 'count' ] ) );
ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );
ninoUser( $appData, 'api-described@example.com', [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ] );

// A delete of an element another process changed between the get and the delete: the second process is a php process of its own, and it writes
// under the lock of the type file as another request does
ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );
\Nino\Elements::insertElement( $appData, '/apitype/del1', [ 'title' => 'Read', 'count' => 1 ], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/apitype/del2', [ 'title' => 'Read', 'count' => 1 ], 'de_DE' );
[ $status, $bytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'del1' ] );
$tab = json_decode( $bytes, true );
$was = [ 'global' => $tab['global'], 'locales' => $tab['locales'] ];
$peerRun = static function( array $args ) use ( $sandbox ): array {
	$process = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. sys_get_temp_dir(), __FILE__, 'peer', 'save', $sandbox, (string) json_encode( $args ) ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	$out = stream_get_contents( $pipes[1] ). stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );
	return (array) json_decode( trim( $out ), true );
};
$saved = $peerRun( [ 'type' => 'apitype', 'uri' => 'del1', 'locale' => 'de_DE', 'fields' => [ 'title' => 'By the other process' ] ] );
check( 'a second php process saves the element between the get and the delete', $saved === [ 'ok' => true, 'code' => '' ] );
$delFile = $typeFileBytes();
$committedBefore = $stampCommitted;
$linesBefore = $logLines();
$fresh = $appData;
unset( $fresh['./nino/elements/cache'], $fresh['./nino/filesystem/cache'] );
$held = \Nino\Elements::read( $fresh, 'apitype', 'del1' );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'del1', 'was' => $was ] );
check( 'POST delete with what the get answered: 409, the sentence, the code and the element as the file holds it as stored', $status === 409 && $bytes === bytesOf( [ 'error' => 'changed since it was read', 'code' => 'elements_delete_changed', 'stored' => [ 'global' => $held['global'], 'locales' => $held['locales'] ] ] ) && $held['global']['title'] === 'By the other process' );
check( '...the element is there, the type file is as the other process left it, committed did not fire and the activity log has no line for the refused delete', $typeFileBytes() === $delFile && $stampCommitted === $committedBefore && $logLines() === $linesBefore && \Nino\Elements::getElement( $appData, '/apitype/del1', 'de_DE' ) !== false );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'del1', 'was' => json_decode( $bytes, true )['stored'] ] );
check( '...the delete with what the refusal said: 200 and {"ok": true}, the element is gone, committed fired and the log has its line', $status === 200 && $bytes === "{\n    \"ok\": true\n}" && \Nino\Elements::getElement( $appData, '/apitype/del1', 'de_DE' ) === false && $stampCommitted > $committedBefore && $logLines() > $linesBefore );
[ $status, $bytes ] = liveBytes( $appData, 'elements/get', [ 'type' => 'apitype', 'uri' => 'del2' ] );
$tab = json_decode( $bytes, true );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'del2', 'was' => [ 'global' => $tab['global'], 'locales' => $tab['locales'], 'raw' => $tab['raw'], 'images' => $tab['images'] ] ] );
check( 'POST delete of an element nobody changed, with the whole answer of the get: 200 and {"ok": true}', $status === 200 && $bytes === "{\n    \"ok\": true\n}" && \Nino\Elements::getElement( $appData, '/apitype/del2', 'de_DE' ) === false );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'del2', 'was' => $was ] );
check( 'POST delete of an element that is gone, with a was: 200 all the same', $status === 200 && $bytes === "{\n    \"ok\": true\n}" );
ninoUser( $appData, 'api-described@example.com', [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ] );

// An image upload is whole or it is none: what an upload leaves is the picture the element names, or what was there before it
echo "apiUploadImage - an upload that fails leaves the element and its image as they were\n";

ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );

\Nino\Elements::insertElementType( $appData, '/apiup', [ 'title' => [ 'type' => 'string' ], 'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ], 'local' => [ 'type' => 'image', 'width' => 40, 'height' => 40, 'locale' => true ] ] );
$upWindow = static function() use ( &$appData ): array {
	$copy = $appData;
	unset( $copy['./nino/elements/cache'], $copy['./nino/filesystem/cache'] );
	$copy['/nino/images/webp'] = false;
	return $copy;
};
$upTarget	= static fn( string $uri ): array => [ 'type' => 'apiup', 'uri' => $uri, 'locale' => 'de_DE', 'key' => 'photo' ];
$upName		= static function( string $uri ) use ( $upWindow ): mixed { $copy = $upWindow(); return \Nino\Elements::getElement( $copy, '/apiup/'. $uri, '*' )['photo'] ?? null; };
$upFiles	= static fn( string $uri ): array => array_map( 'basename', glob( $sandbox. '/public/images/elements/apiup/'. $uri. '/*' ) ?: [] );
$upBytes	= static fn( string $name ): string => (string) @file_get_contents( $sandbox. '/public/images/'. $name );
$upThrows	= static function( string $callback, array &$copy, array $data, bool $alpha ): string {
	\Nino\Callbacks::registerCallback( $copy, $callback, static function( array &$appData, mixed &$data ): mixed { throw new \RuntimeException( 'callback threw' ); } );
	try {
		uploadPicture( $copy, $data, $alpha, 1 );
		return 'returned';
	}
	catch( \RuntimeException $e ) {
		return $e->getMessage();
	}
};

foreach( [ 'same' => false, 'other' => true ] as $kind => $alpha ) {

	$uri = 'throw-'. $kind;
	\Nino\Elements::insertElement( $appData, '/apiup/'. $uri, [ 'title' => 'T' ], 'de_DE' );
	$copy = $upWindow();
	[ , $first ] = uploadPicture( $copy, $upTarget( $uri ) );
	$held = $first['filename'];
	$heldBytes = $upBytes( $held );
	$filesBefore = $upFiles( $uri );

	$copy = $upWindow();
	$said = $upThrows( '/nino/elements/apiup/update', $copy, $upTarget( $uri ), $alpha );
	check( 'an upload of '. ( $alpha ? 'another format' : 'the same format' ). ' whose update callback throws: the exception goes on', $said === 'callback threw' );
	check( '...the element names the picture it named, with the bytes it had, and no other file of the element is on the disk', $upName( $uri ) === $held && $upBytes( $held ) === $heldBytes && $upFiles( $uri ) === $filesBefore );
	check( '...and the lock of the type file is let go', \Nino\Filesystem::isLocked( $copy, '/elements/apiup.php' ) === false );

	$copy = $upWindow();
	[ $status, $body ] = uploadPicture( $copy, $upTarget( $uri ), $alpha, 1 );
	check( '...the next upload succeeds, and the element and the disk name the same picture', $status === 200 && $upName( $uri ) === $body['filename'] && $upBytes( $body['filename'] ) !== '' && $upFiles( $uri ) === [ basename( $body['filename'] ) ] );
}

// A hook of /nino/elements/committed runs once the type file is written: the element names the new picture, so that is the picture kept
\Nino\Elements::insertElement( $appData, '/apiup/throw-late', [ 'title' => 'T' ], 'de_DE' );
$copy = $upWindow();
[ , $first ] = uploadPicture( $copy, $upTarget( 'throw-late' ) );
$copy = $upWindow();
$said = $upThrows( '/nino/elements/committed', $copy, $upTarget( 'throw-late' ), true );
check( 'an upload whose committed hook throws once the element is written: the exception goes on, the element names the new picture, it is on the disk and the old one is gone', $said === 'callback threw' && $upName( 'throw-late' ) === 'elements/apiup/throw-late/photo.40x40.png' && $upBytes( 'elements/apiup/throw-late/photo.40x40.png' ) !== '' && $upFiles( 'throw-late' ) === [ 'photo.40x40.png' ] );

// An element deleted while an upload waits for the lock of its type file: the process that holds the lock deletes it and lets go
$signal = static fn( string $name ): string => $sandbox. '/signal-'. $name;
$peerStart = static function( string $mode, array $args ) use ( $sandbox ): array {
	$process = proc_open( [ PHP_BINARY, '-d', 'sys_temp_dir='. sys_get_temp_dir(), __FILE__, 'peer', $mode, $sandbox, (string) json_encode( $args ) ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	return [ $process, $pipes ];
};
$peerEnd = static function( array $peer ): string {
	$out = stream_get_contents( $peer[1][1] ). stream_get_contents( $peer[1][2] );
	fclose( $peer[1][1] );
	fclose( $peer[1][2] );
	proc_close( $peer[0] );
	return trim( $out );
};
$peerRuns = static fn( array $peer ): bool => (bool) ( proc_get_status( $peer[0] )['running'] ?? false );
$waitFor = static function( callable $condition, array $peers ) use ( $peerRuns ): void { while( $condition() !== true && count( array_filter( $peers, $peerRuns ) ) > 0 ) usleep( 2000 ); };

\Nino\Elements::insertElement( $appData, '/apiup/gone', [ 'title' => 'T' ], 'de_DE' );
// An update callback that throws while a second process waits for the lock of the type file and writes it the moment the lock is let go:
// the upload undoes its own picture and nothing else, whichever format it had. The lock of a write is let go on the way out of a throw
// (measured), so the type file is no witness of whether the write happened
if( is_readable( '/proc/locks' ) === false )
	echo "  skip - an upload whose callback throws while another writer waits for the lock of the type file leaves the old picture as it was: /proc/locks is not there, and it is what tells that the writer waits\n";
else {
	$typeFilePath = $sandbox. '/private/elements/apiup.php';
	$lockPath = \Nino\Filesystem::path( $appData, '/data' ). '/.locks/'. sha1( \Nino\Filesystem::lockKey( $appData, '/elements/apiup.php' ) ). '.lock';
	$lost = [];

	foreach( [ 'the same format' => false, 'another format' => true ] as $kind => $alpha ) {

		$lost[$kind] = [];

		for( $round = 0; $round < 5; $round++ ) {

			$uri = 'race-'. ( $alpha ? 'o' : 's' ). $round;
			\Nino\Elements::insertElement( $appData, '/apiup/'. $uri, [ 'title' => 'T' ], 'de_DE' );
			$copy = $upWindow();
			[ , $first ] = uploadPicture( $copy, $upTarget( $uri ) );
			$held = $first['filename'];
			$heldSha = sha1( $upBytes( $held ) );
			$writer = null;

			$copy = $upWindow();
			\Nino\Callbacks::registerCallback( $copy, '/nino/elements/apiup/update', static function( array &$appData, mixed &$data ) use ( &$writer, $lockPath, $typeFilePath, $peerStart ): mixed {
				$writer = $peerStart( 'writeafter', [ 'lock' => $lockPath, 'file' => $typeFilePath ] );
				while( lockWaits( $appData, '/elements/apiup.php' ) === false && proc_get_status( $writer[0] )['running'] === true )
					usleep( 200 );
				throw new \RuntimeException( 'callback threw' );
			} );

			try {
				uploadPicture( $copy, $upTarget( $uri ), $alpha, 1 );
			}
			catch( \RuntimeException $e ) {
			}

			$wrote = $peerEnd( $writer );
			$kept = $wrote === 'wrote' && $upName( $uri ) === $held && sha1( $upBytes( $held ) ) === $heldSha && $upFiles( $uri ) === [ basename( $held ) ];
			$lost[$kind][] = $kept;
		}
	}

	check( 'an upload whose update callback throws while a second process waits for the lock and writes the type file at once: the old picture is kept, with its bytes, and no file of the upload is left - the same format and another one, five times each', array_unique( array_merge( $lost['the same format'], $lost['another format'] ) ) === [ true ] );
}

if( is_readable( '/proc/locks' ) === false )
	echo "  skip - an upload that waits for the lock of the type file and finds its element deleted is 404 elements_unknown and leaves no file: /proc/locks is not there, and it is what tells that the upload waits\n";
else {
	$holder = $peerStart( 'hold', [ 'type' => 'apiup', 'uri' => 'gone', 'locked' => $signal( 'locked' ), 'go' => $signal( 'go' ) ] );
	$waitFor( static fn(): bool => is_file( $signal( 'locked' ) ), [ $holder ] );
	$uploader = $peerStart( 'upload', [ 'data' => $upTarget( 'gone' ) ] );
	$waitFor( static function() use ( &$appData ): bool { return lockWaits( $appData, '/elements/apiup.php' ); }, [ $uploader ] );
	file_put_contents( $signal( 'go' ), 'go' );
	$removed = json_decode( $peerEnd( $holder ), true );
	$answer = json_decode( $peerEnd( $uploader ), true );
	check( 'a second process deletes the element while the upload waits for the lock', $removed === [ 'ok' => true ] && \Nino\Elements::getElement( $upWindow(), '/apiup/gone', '*' ) === false );
	check( '...the upload is 404 elements_unknown, the code the panel sends for an element that is none, and not elements_save_failed', ( $answer['status'] ?? 0 ) === 404 && ( $answer['body']['code'] ?? '' ) === 'elements_unknown' );
	check( '...and no picture of the deleted element is left on the disk', $upFiles( 'gone' ) === [] );
}

// The same for the removal of a picture: an element deleted while the removal waits for the lock is a missing element, 404, and not a field that holds no picture
if( is_readable( '/proc/locks' ) === false )
	echo "  skip - a removal of a picture that waits for the lock of the type file and finds its element deleted is 404 elements_unknown and writes nothing: /proc/locks is not there, and it is what tells that the removal waits\n";
else {
	\Nino\Elements::insertElement( $appData, '/apiup/gone-rm', [ 'title' => 'T' ], 'de_DE' );
	[ $status, $body ] = uploadPicture( $upWindow(), $upTarget( 'gone-rm' ) );
	$pictureName = $body['filename'] ?? '';
	// A second element names the same picture, so that the deletion of the first leaves the file where it is
	\Nino\Elements::insertElement( $appData, '/apiup/keeper', [ 'title' => 'K', 'photo' => $pictureName ], 'de_DE' );
	check( 'a picture is uploaded to an element and a second element names the same file', $status === 200 && $pictureName !== '' && $upBytes( $pictureName ) !== '' );
	$typeBefore = (string) file_get_contents( $sandbox. '/private/elements/apiup.php' );
	@unlink( $signal( 'locked' ) );
	@unlink( $signal( 'go' ) );
	$holder = $peerStart( 'hold', [ 'type' => 'apiup', 'uri' => 'gone-rm', 'locked' => $signal( 'locked' ), 'go' => $signal( 'go' ) ] );
	$waitFor( static fn(): bool => is_file( $signal( 'locked' ) ), [ $holder ] );
	$remover = $peerStart( 'removeimage', [ 'data' => $upTarget( 'gone-rm' ) ] );
	$waitFor( static function() use ( &$appData ): bool { return lockWaits( $appData, '/elements/apiup.php' ); }, [ $remover ] );
	file_put_contents( $signal( 'go' ), 'go' );
	$removed = json_decode( $peerEnd( $holder ), true );
	$typeAfterDelete = (string) file_get_contents( $sandbox. '/private/elements/apiup.php' );
	$answer = json_decode( $peerEnd( $remover ), true );
	check( 'a second process deletes the element while the removal of its picture waits for the lock', $removed === [ 'ok' => true ] && \Nino\Elements::getElement( $upWindow(), '/apiup/gone-rm', '*' ) === false && $typeAfterDelete !== $typeBefore );
	check( '...the removal is 404 elements_unknown, as the upload of the same case is, and not 200 with no filename', ( $answer['status'] ?? 0 ) === 404 && ( $answer['body']['code'] ?? '' ) === 'elements_unknown' );
	check( '...nothing is written and the file that the other element names is still on the disk', (string) file_get_contents( $sandbox. '/private/elements/apiup.php' ) === $typeAfterDelete && $upName( 'keeper' ) === $pictureName && $upBytes( $pictureName ) !== '' );
}

// A save that carries the stamp of an image field: a picture another request uploaded since is the conflict, whatever the cache of this one holds
\Nino\Elements::insertElement( $appData, '/apiup/stamped', [ 'title' => 'Read' ], 'de_DE' );
$copy = $upWindow();
[ , $first ] = uploadPicture( $copy, $upTarget( 'stamped' ) );
$read = $first['filename'];
$stale = $upWindow();
\Nino\Elements::getElement( $stale, '/apiup/stamped', 'de_DE' );
$other = $upWindow();
[ $status, $body ] = uploadPicture( $other, $upTarget( 'stamped' ), true );
check( 'another request uploads a picture of another format into the field', $status === 200 && $body['filename'] !== $read );
$fresh = $upWindow();
\Nino\Elements::getElement( $fresh, '/apiup/stamped', 'de_DE' );
$conflicts = [];
foreach( [ 'a cache from before the upload' => $stale, 'a cache from after it' => $fresh ] as $what => $window ) {
	[ $status, $body ] = ninoCall( $window, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'apiup', 'uri' => 'stamped', 'locale' => 'de_DE', 'fields' => [ 'photo' => $read, 'title' => 'Mine' ], 'was' => [ 'photo' => $read, 'title' => 'Read' ] ] );
	$conflicts[$what] = [ $status, $body['code'] ?? '', $body['field'] ?? '' ];
}
check( 'a save with the stamp of an image field after another request uploaded into it: 409 elements_changed with a cache from before the upload and with one from after, never elements_image_upload', $conflicts === [ 'a cache from before the upload' => [ 409, 'elements_changed', 'photo' ], 'a cache from after it' => [ 409, 'elements_changed', 'photo' ] ] );
check( '...and nothing of the save is written', ( \Nino\Elements::getElement( $upWindow(), '/apiup/stamped', 'de_DE' )['title'] ?? null ) === 'Read' );

// A save that forces leaves the stamp out: a name that is none the field holds is the image rule's, 400 elements_image_upload, with either cache
// and for a field of every language as for a global one
foreach( [ 'photo' => '*', 'local' => 'de_DE' ] as $field => $bucket ) {

	$uri = 'forced-'. $field;
	\Nino\Elements::insertElement( $appData, '/apiup/'. $uri, [ 'title' => 'Read' ], 'de_DE' );
	$copy = $upWindow();
	[ , $first ] = uploadPicture( $copy, [ 'type' => 'apiup', 'uri' => $uri, 'locale' => 'de_DE', 'key' => $field ] );
	$read = $first['filename'];
	$stale = $upWindow();
	\Nino\Elements::getElement( $stale, '/apiup/'. $uri, 'de_DE' );
	$other = $upWindow();
	uploadPicture( $other, [ 'type' => 'apiup', 'uri' => $uri, 'locale' => 'de_DE', 'key' => $field ], true );
	$fresh = $upWindow();
	\Nino\Elements::getElement( $fresh, '/apiup/'. $uri, 'de_DE' );
	$answers = [];

	foreach( [ 'a cache from before the upload' => $stale, 'a cache from after it' => $fresh ] as $what => $window ) {
		[ $status, $body ] = ninoCall( $window, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'apiup', 'uri' => $uri, 'locale' => 'de_DE', 'fields' => [ $field => $read, 'title' => 'Mine' ], 'was' => [ $field => $read, 'title' => 'Read' ], 'force' => true ] );
		$answers[$what] = [ $status, $body['code'] ?? '' ];
	}

	check( 'a forced save of the name an image field held when it was read, after another upload changed it ('. ( $bucket === '*' ? 'a global field' : 'a field of every language' ). '): 400 elements_image_upload with either cache, nothing written', $answers === [ 'a cache from before the upload' => [ 400, 'elements_image_upload' ], 'a cache from after it' => [ 400, 'elements_image_upload' ] ] && ( \Nino\Elements::getElement( $upWindow(), '/apiup/'. $uri, 'de_DE' )['title'] ?? null ) === 'Read' );
}

// A name that is none the field holds is no field the form left alone, whatever the stamp says: the image rule refuses it and nothing is written
\Nino\Elements::insertElement( $appData, '/apiup/named', [ 'title' => 'Read' ], 'de_DE' );
$copy = $upWindow();
[ , $first ] = uploadPicture( $copy, $upTarget( 'named' ) );
$read = $first['filename'];
$copy = $upWindow();
[ $status, $body ] = ninoCall( $copy, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'apiup', 'uri' => 'named', 'locale' => 'de_DE', 'fields' => [ 'photo' => 'elements/apiup/other.40x40.png', 'title' => 'Mine' ], 'was' => [ 'photo' => $read, 'title' => 'Read' ] ] );
check( 'a save that posts another name than the one it read for an image field: 400 elements_image_upload, and nothing is written', $status === 400 && ( $body['code'] ?? '' ) === 'elements_image_upload' && $upName( 'named' ) === $read && ( \Nino\Elements::getElement( $upWindow(), '/apiup/named', 'de_DE' )['title'] ?? null ) === 'Read' );

// A field of every language holds a name for each: a save in one language of what it read is no conflict
\Nino\Elements::insertElement( $appData, '/apiup/tongues', [ 'title' => 'Read' ], 'de_DE' );
$names = [];
foreach( [ 'de_DE', 'en_US' ] as $tongue ) {
	$copy = $upWindow();
	[ , $first ] = uploadPicture( $copy, [ 'type' => 'apiup', 'uri' => 'tongues', 'locale' => $tongue, 'key' => 'local' ] );
	$names[$tongue] = $first['filename'];
}
$copy = $upWindow();
[ $status, $body ] = ninoCall( $copy, [ \Nino\Modules\Elements\Admin::class, 'apiSave' ], [ 'type' => 'apiup', 'uri' => 'tongues', 'locale' => 'en_US', 'fields' => [ 'local' => $names['en_US'], 'title' => 'Mine' ], 'was' => [ 'local' => $names['en_US'], 'title' => 'Read' ] ] );
check( 'a field of every language holds one name for each: the two names differ, and a save in en_US of what it read there is 200', $names['de_DE'] !== $names['en_US'] && $status === 200 && ( \Nino\Elements::getElement( $upWindow(), '/apiup/tongues', 'en_US' )['local'] ?? null ) === $names['en_US'] );

// Accounts that hold exactly one of the rights of a type: the one that adds may not delete, the one that deletes may not add
\Nino\Elements::insertElementType( $appData, '/apishots', [ 'title' => [ 'type' => 'string' ], 'pic' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ] ] );
foreach( [ 'api-inserter' => '/_admin/elements/apishots/insert', 'api-deleter' => '/_admin/elements/apishots/delete' ] as $local => $perm )
	\Nino\Auth::insertUser( $appData, $local. '@example.com', 'correct horse battery staple', [ '/_admin/elements/manage', $perm ] );
$noFields = [ 'title' => false, 'pic' => false ];
$rightsOfShots = static function( array &$appData ): array {
	[ $status, $bytes ] = liveBytes( $appData, 'elements/types', [] );
	foreach( $status === 200 ? ( json_decode( $bytes, true )['types'] ?? [] ) : [] as $type )
		if( $type['type'] === 'apishots' )
			return $type['rights'];
	return [];
};
ninoUser( $appData, 'api-inserter@example.com', [ '/_admin/elements/manage', '/_admin/elements/apishots/insert' ] );
check( 'an account that holds exactly the insert right of a type: rights() and the panel\'s types say it may add, may not delete and changes no field', \Nino\Elements::rights( $appData, 'apishots' ) === [ 'insert' => true, 'delete' => false, 'update' => $noFields ] && $rightsOfShots( $appData ) === [ 'insert' => true, 'delete' => false, 'update' => $noFields ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apishots', 'uri' => 'shot', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [] ] );
check( '...POST save of a new element with no field: 200', $status === 200 && \Nino\Elements::getElement( $appData, '/apishots/shot', 'de_DE' ) !== false );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apishots', 'uri' => 'shot' ] );
check( '...POST delete: 403 and the bytes of the sentence with its code, the element stays', $status === 403 && $bytes === bytesOf( [ 'error' => 'not allowed to delete elements of this type', 'code' => 'elements_delete_not_allowed' ] ) && \Nino\Elements::getElement( $appData, '/apishots/shot', 'de_DE' ) !== false );
ninoUser( $appData, 'api-deleter@example.com', [ '/_admin/elements/manage', '/_admin/elements/apishots/delete' ] );
check( 'an account that holds exactly the delete right of a type: rights() and the panel\'s types say it may delete, may not add and changes no field', \Nino\Elements::rights( $appData, 'apishots' ) === [ 'insert' => false, 'delete' => true, 'update' => $noFields ] && $rightsOfShots( $appData ) === [ 'insert' => false, 'delete' => true, 'update' => $noFields ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apishots', 'uri' => 'shot2', 'isNew' => true, 'locale' => 'de_DE', 'fields' => [] ] );
check( '...POST save of a new element: 403 and the bytes of the sentence with its code, nothing is made', $status === 403 && $bytes === bytesOf( [ 'error' => 'not allowed to add elements of this type', 'code' => 'elements_insert_not_allowed' ] ) && \Nino\Elements::getElement( $appData, '/apishots/shot2', 'de_DE' ) === false );

// An element with a picture stays with its picture where the delete is refused: POST, by an account without the right and by a listener
\Nino\Elements::insertElement( $appData, '/apishots/pictured', [ 'title' => 'P', 'pic' => 'elements/apishots/pictured.10x10.png' ], 'de_DE' );
\Nino\Filesystem::putFileContent( $appData, '/images/elements/apishots/pictured.10x10.png', 'bytes' );
$shotStands = static fn(): bool => \Nino\Elements::getElement( $appData, '/apishots/pictured', 'de_DE' ) !== false && \Nino\Filesystem::fileExists( $appData, '/images/elements/apishots/pictured.10x10.png' ) === true;
ninoUser( $appData, 'api-inserter@example.com', [ '/_admin/elements/manage', '/_admin/elements/apishots/insert' ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apishots', 'uri' => 'pictured' ] );
check( 'POST delete by an account without the right: 403, and the element and its picture stay', $status === 403 && $shotStands() === true );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/delete/apishots', $apiGuard );
ninoUser( $appData, 'api-deleter@example.com', [ '/_admin/elements/manage', '/_admin/elements/apishots/delete' ] );
$apiWarn = 'listener';
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apishots', 'uri' => 'pictured' ] );
$apiWarn = '';
check( 'POST delete that a listener vetoes with a notice of its own: 409, its sentence, elements_vetoed, and the element and its picture stay', $status === 409 && $bytes === bytesOf( [ 'error' => 'the listener says no', 'code' => 'elements_vetoed' ] ) && $shotStands() === true );
$apiVeto = true;
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apishots', 'uri' => 'pictured' ] );
$apiVeto = false;
check( 'POST delete that a listener vetoes without a word: 409 \'delete vetoed\', and the element and its picture stay', $status === 409 && $bytes === bytesOf( [ 'error' => 'delete vetoed', 'code' => 'elements_vetoed' ] ) && $shotStands() === true );
\Nino\Callbacks::removeCallbacks( $appData, '/nino/elements/delete/apishots' );

// The order of the checks of the delete, each request with two mistakes
foreach( [
	[ 'a type that is none and an empty uri: the type', [ 'type' => 'nope', 'uri' => '' ], [ 'error' => 'invalid type or uri', 'code' => 'elements_type_unknown' ], 400 ],
	[ 'an empty uri and no right to delete: the uri', [ 'type' => 'apitype', 'uri' => '' ], [ 'error' => 'invalid type or uri', 'code' => 'elements_uri_invalid' ], 400 ],
	[ 'a uri with a slash and no right to delete: the uri', [ 'type' => 'apitype', 'uri' => 'a/b' ], [ 'error' => 'invalid type or uri', 'code' => 'elements_uri_invalid' ], 400 ],
] as [ $label, $data, $expectedBody, $expectedStatus ] ) {
	[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', $data );
	check( 'POST delete, '. $label, $status === $expectedStatus && $bytes === bytesOf( $expectedBody ) );
}

// A write that php's own warning under an @ is part of is judged by what the write answers
ninoUser( $appData, 'api-admin@example.com', [ '/*' ] );
$apiWarn = 'silenced';
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'title' => 'Silenced' ] ] );
check( 'POST save, a veto callback that silences a warning with @: 400 \'save failed\' with elements_vetoed - php\'s sentence is not the answer', $status === 400 && $bytes === bytesOf( [ 'error' => 'save failed', 'code' => 'elements_vetoed' ] ) );
[ $status, $bytes ] = liveBytes( $appData, 'elements/delete', [ 'type' => 'apitype', 'uri' => 'first' ] );
$apiWarn = '';
check( 'POST delete, the same: 409 \'delete vetoed\' with elements_vetoed, and the element stays', $status === 409 && $bytes === bytesOf( [ 'error' => 'delete vetoed', 'code' => 'elements_vetoed' ] ) && \Nino\Elements::getElement( $appData, '/apitype/first', 'de_DE' ) !== false );

// The rule of the image field is asked after the rights of the fields
ninoUser( $appData, 'api-described@example.com', [ '/_admin/elements/manage', '/_admin/elements/apitype/update/title' ] );
[ $status, $bytes ] = liveBytes( $appData, 'elements/save', [ 'type' => 'apitype', 'uri' => 'first', 'locale' => 'de_DE', 'fields' => [ 'pic' => 'elements/apitype/x.10x10.png' ] ] );
check( 'POST save of an image field by a name, by an account that may not change the field: 403 elements_fields_not_allowed, not the image rule', $status === 403 && $bytes === bytesOf( [ 'error' => 'not allowed to change the field(s) pic', 'code' => 'elements_fields_not_allowed', 'params' => [ 'pic' ], 'field' => 'pic' ] ) );

// rights() is what the types answer says for the same account
$rightsOf = static function( array &$appData ): array {
	[ $status, $bytes ] = liveBytes( $appData, 'elements/types', [] );
	$types = $status === 200 ? ( json_decode( $bytes, true )['types'] ?? [] ) : [];
	foreach( $types as $type )
		if( $type['type'] === 'apitype' )
			return $type['rights'];
	return [];
};

foreach( [ 'api-admin' => 'an account with every right', 'api-door' => 'an account that holds the door alone, not described in detail', 'api-described' => 'an account described in detail', 'api-blanket' => 'an account with the blanket over the elements' ] as $local => $who ) {
	ninoUser( $appData, $local. '@example.com', [ '/*' ] );
	$fromPanel = $rightsOf( $appData );
	check( 'rights() is what the panel\'s types answer says of '. $who, $fromPanel !== [] && \Nino\Elements::rights( $appData, 'apitype' ) === $fromPanel && array_keys( $fromPanel ) === [ 'insert', 'delete', 'update' ] && array_keys( $fromPanel['update'] ) === [ 'title', 'body', 'count', 'kind', 'ref', 'pic', 'html' ] );
}
check( '...the account described in detail has the one field, and no insert, no delete', ( static function() use ( &$appData ): bool {
	ninoUser( $appData, 'api-described@example.com', [ '/*' ] );
	return \Nino\Elements::rights( $appData, 'apitype' ) === [ 'insert' => false, 'delete' => false, 'update' => [ 'title' => true, 'body' => false, 'count' => false, 'kind' => false, 'ref' => false, 'pic' => false, 'html' => false ] ];
} )() );
\Nino\Auth::logoutUser( $appData );
check( 'with no account signed in the panel refuses the types and the function narrows nothing', liveBytes( $appData, 'elements/types', [] )[0] === 401 && \Nino\Elements::rights( $appData, 'apitype' )['insert'] === true && \Nino\Elements::rights( $appData, 'apitype' )['delete'] === true && in_array( false, \Nino\Elements::rights( $appData, 'apitype' )['update'], true ) === false );

// --- The title of an element type: the project's text in the language of the request, else the stored title, else the name -------

echo "\nTitle of an element type - /_admin/elements/type/<type>/title in the language of the request\n";

ninoUser( $appData, 'titles@example.com', [ '/*' ] );

$titleTypes = [
	'tt-both' 			=> [ 'title' => 'Leistungen' ],
	'tt-stored' 		=> [ 'title' => 'Nur gespeichert' ],
	'tt-name' 			=> [],
	'tt-en' 				=> [ 'title' => 'Nur Englisch gespeichert' ],
	'tt-blank' 			=> [ 'title' => 'Gespeichert' ],
	'tt-empty' 			=> [ 'title' => ' ' ],
	'tt-array' 			=> [ 'title' => [ 'de_DE' => 'Von Hand' ] ],
	'tt-array-text' => [ 'title' => [ 'de_DE' => 'Von Hand' ] ],
];

foreach( $titleTypes as $titleType => $titleFile )
	\Nino\Filesystem::putFileContent( $appData, '/elements/'. $titleType. '.php', $titleFile + [ 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ], '*' => [ '*' => [] ] ] );

$titleTexts = [
	'en_US' => [
		'[[/_admin/elements/type/tt-both/title]]' 			=> 'Services',
		'[[/_admin/elements/type/tt-en/title]]' 				=> 'Only English',
		'[[/_admin/elements/type/tt-blank/title]]' 			=> '   ',
		'[[/_admin/elements/type/tt-array-text/title]]' => 'Array text',
	],
	'de_DE' => [
		'[[/_admin/elements/type/tt-both/title]]' => 'Dienste',
	],
];

foreach( $titleTexts as $titleLocale => $titleText )
	\Nino\Filesystem::putFileContent( $appData, '/text/'. $titleLocale. '.php', array_merge( \Nino\Filesystem::getFileContent( $appData, '/text/'. $titleLocale. '.php', [] ), $titleText ) );

/** One POST /_admin as a request of its own in a language, the one of the request and of the session: what a request keeps of the texts and files is forgotten, the answer decoded */
$askTitles = static function( string $locale, string $action, array $data = [] ) use ( &$appData ): array {

	unset( $appData['./nino/elements/cache'], $appData['./nino/filesystem/cache'], $appData['./nino/locales/text'], $appData['./nino/html/filecache'] );
	\Nino\Locales::useLocale( $appData, $locale );
	// A request of the workbench has the language of the session for its own (Admin::init() sets it before anything else): the titles of the types are read in it
	\Nino\Runtime::setSessionValue( $appData, './admin/locale', $locale );

	[ $status, $bytes ] = liveBytes( $appData, $action, $data );

	return [ $status, json_decode( $bytes, true ) ?? [] ];
};

/** The titles an answer gives the types of this block: type => title */
$pickTitles = static function( array $rows, string $key, string $label ): array {

	$picked = [];

	foreach( $rows as $row )
		if( is_array( $row ) === true && str_starts_with( (string) ( $row[$key] ?? '' ), 'tt-' ) === true )
			$picked[$row[$key]] = $row[$label] ?? null;

	ksort( $picked );

	return $picked;
};

$expectedTitles = [
	'en_US' => [ 'tt-array' => 'tt-array', 'tt-array-text' => 'Array text', 'tt-blank' => 'Gespeichert', 'tt-both' => 'Services', 'tt-empty' => 'tt-empty', 'tt-en' => 'Only English', 'tt-name' => 'tt-name', 'tt-stored' => 'Nur gespeichert' ],
	// A text of English alone is shown in German as well (the fallback of the languages), not the stored title: the way the hint is read
	'de_DE' => [ 'tt-array' => 'tt-array', 'tt-array-text' => 'Array text', 'tt-blank' => 'Gespeichert', 'tt-both' => 'Dienste', 'tt-empty' => 'tt-empty', 'tt-en' => 'Only English', 'tt-name' => 'tt-name', 'tt-stored' => 'Nur gespeichert' ],
];

ninoWarnings();

foreach( $expectedTitles as $titleLocale => $expectedTitle ) {

	[ $status, $body ] = $askTitles( $titleLocale, 'elements/types' );
	check( 'elements/types names a type by its text in '. $titleLocale. ', else its stored title, else its name; a stored title that is no text or only blanks and a text of blanks count as none', $status === 200 && $pickTitles( $body['types'] ?? [], 'type', 'title' ) === $expectedTitle );

	[ $status, $body ] = $askTitles( $titleLocale, 'dashboard/summary' );
	check( 'the Dashboard counts a type under that title in '. $titleLocale, $status === 200 && $pickTitles( $body['elements'] ?? [], 'type', 'title' ) === $expectedTitle );

	[ $status, $body ] = $askTitles( $titleLocale, 'roles/list' );
	$areas = [];
	foreach( $body['scopes'] ?? [] as $scope )
		foreach( $scope['areas'] ?? [] as $area )
			$areas[] = $area;
	check( 'the scopes of a role name a type by it in '. $titleLocale, $status === 200 && $pickTitles( $areas, 'id', 'label' ) === $expectedTitle );

	[ $status, $body ] = $askTitles( $titleLocale, 'types/list' );
	check( 'the list of the Element Types tab shows it in '. $titleLocale, $status === 200 && $pickTitles( $body['types'] ?? [], 'uri', 'title' ) === $expectedTitle );
}

check( 'no reader of the title raised a warning, a stored title that is an array included', ninoWarnings() === [] );

// The form edits the file: the stored title comes back whatever the text says, a stored title that is no text as the name of the type
[ $status, $body ] = $askTitles( 'en_US', 'types/get', [ 'uri' => 'tt-both' ] );
check( 'types/get answers the stored title, not the text', $status === 200 && ( $body['title'] ?? null ) === 'Leistungen' );
[ $status, $body ] = $askTitles( 'en_US', 'types/get', [ 'uri' => 'tt-array' ] );
check( 'types/get answers the name of the type for a stored title that is no text, and no warning', $status === 200 && ( $body['title'] ?? null ) === 'tt-array' && ninoWarnings() === [] );

// A save writes the title the form sends to the file and touches no text
$titleFile = \Nino\Filesystem::path( $appData, '/elements/tt-both.php' );
$titleTextBytes = [ (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/en_US.php' ) ), (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/de_DE.php' ) ) ];
$titleBefore = \Nino\Filesystem::getFileContent( $appData, '/elements/tt-both.php', [] );
[ $status, $body ] = $askTitles( 'en_US', 'types/save', [ 'uri' => 'tt-both', 'title' => 'Geschrieben', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
$titleAfter = \Nino\Filesystem::getFileContent( $appData, '/elements/tt-both.php', [] );
check( 'types/save writes the title the form sent and answers it, and the type file changes in its title alone', $status === 200 && ( $body['title'] ?? null ) === 'Geschrieben' && ( $titleAfter['title'] ?? null ) === 'Geschrieben' && array_diff_key( $titleAfter, [ 'title' => 1 ] ) === array_diff_key( $titleBefore, [ 'title' => 1 ] ) );
check( '...the texts of the project are as they were, byte for byte', $titleTextBytes === [ (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/en_US.php' ) ), (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/de_DE.php' ) ) ] );
[ , $body ] = $askTitles( 'en_US', 'elements/types' );
check( '...and the text still goes before the saved title', ( $pickTitles( $body['types'] ?? [], 'type', 'title' )['tt-both'] ?? null ) === 'Services' );
[ $status, $body ] = $askTitles( 'en_US', 'types/save', [ 'uri' => 'tt-array', 'title' => '', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
check( 'types/save of a type whose stored title is no text answers a text, and no warning', $status === 200 && is_string( $body['title'] ?? null ) === true && ninoWarnings() === [] );
check( '...and the file holds a title that is a text: the name of the type, the array is gone', ( \Nino\Filesystem::getFileContent( $appData, '/elements/tt-array.php', [] )['title'] ?? null ) === 'tt-array' );
$keptBefore = \Nino\Filesystem::getFileContent( $appData, '/elements/tt-both.php', [] );
[ $status, $body ] = $askTitles( 'en_US', 'types/save', [ 'uri' => 'tt-both', 'title' => '', 'model' => [ 'name' => [ 'type' => 'string', 'locale' => true ] ] ] );
check( 'types/save with an empty title keeps the title the file stores where that is a text', $status === 200 && ( $keptBefore['title'] ?? null ) === 'Geschrieben' && ( \Nino\Filesystem::getFileContent( $appData, '/elements/tt-both.php', [] )['title'] ?? null ) === $keptBefore['title'] );

echo "\n";

// A type whose name is no slug - a unit or a hand wrote the file - is listed by the tab, so the tab opens, saves, reorders and deletes it.
// A new type must still be a slug. A name reaches a path only where it is a slug or exactly one of the types the project has, so every
// other name is refused by the tab's own code and nothing outside the type folder is read, written or removed
\Nino\Filesystem::putFileContent( $appData, '/elements/2024.php', [ 'title' => 'Year', 'model' => [ 'title' => [ 'type' => 'string' ], 'note' => [ 'type' => 'string' ] ], '*' => [ '*' => [] ] ] );
\Nino\Elements::insertElement( $appData, '/2024/first', [ 'title' => 'Eins' ], '*' );

$numeric = static function( string $action, array $data ) use ( &$appData ): array {
	[ $status, $bytes ] = liveBytes( $appData, $action, $data );
	return [ $status, json_decode( $bytes, true ) ?? [] ];
};

[ $status, $body ] = $numeric( 'types/list', [] );
check( 'the list of the tab holds the type 2024', $status === 200 && in_array( '2024', array_map( static fn( array $row ): string => (string) $row['uri'], $body['types'] ?? [] ), true ) === true );

// Names of digits sort as text in every list of types, the one of the tab and the one of the panel alike: '10' before '9' before 'a'
foreach( [ '9', '10', 'a' ] as $orderName )
	\Nino\Filesystem::putFileContent( $appData, '/elements/'. $orderName. '.php', [ 'title' => 'Order '. $orderName, 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ '*' => [] ] ] );

[ $listStatus, $listBody ] = $numeric( 'types/list', [] );
[ $panelStatus, $panelBody ] = $numeric( 'elements/types', [] );
$listOrder = array_map( static fn( array $row ): string => (string) $row['uri'], $listBody['types'] ?? [] );
$panelOrder = array_map( static fn( array $row ): string => (string) $row['type'], $panelBody['types'] ?? [] );
$textOrder = $listOrder;
sort( $textOrder, SORT_STRING );
check( 'types/list and elements/types answer the types in the same order, ordered as text', $listStatus === 200 && $panelStatus === 200 && $listOrder === $panelOrder && $listOrder === $textOrder );
check( '...the names 10, 9 and a stand in that order in both', array_values( array_intersect( $listOrder, [ '9', '10', 'a' ] ) ) === [ '10', '9', 'a' ] && array_values( array_intersect( $panelOrder, [ '9', '10', 'a' ] ) ) === [ '10', '9', 'a' ] );

foreach( [ '9', '10', 'a' ] as $orderName )
	unlink( $sandbox. '/private/elements/'. $orderName. '.php' );

// A title of blanks is none: the name of the type, in the tab's list, in the form and in what a save without a title writes
\Nino\Filesystem::putFileContent( $appData, '/elements/blanks.php', [ 'title' => " \t ", 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ '*' => [] ] ] );
[ , $body ] = $numeric( 'types/list', [] );
check( 'a type whose stored title is blanks is listed by its name', ( array_column( $body['types'] ?? [], 'title', 'uri' )['blanks'] ?? null ) === 'blanks' );
[ , $body ] = $numeric( 'types/get', [ 'uri' => 'blanks' ] );
check( '...types/get answers its name as the title', ( $body['title'] ?? null ) === 'blanks' );
[ $status, $body ] = $numeric( 'types/save', [ 'uri' => 'blanks', 'title' => '', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
check( '...and types/save with no title writes the name, not the blanks', $status === 200 && ( $body['title'] ?? null ) === 'blanks' && ( \Nino\Filesystem::getFileContent( $appData, '/elements/blanks.php', [] )['title'] ?? null ) === 'blanks' );
unlink( $sandbox. '/private/elements/blanks.php' );

[ $status, $body ] = $numeric( 'types/get', [ 'uri' => '2024' ] );
check( 'types/get opens a type whose name is no slug: its name, title and model', $status === 200 && ( $body['uri'] ?? null ) === '2024' && ( $body['title'] ?? null ) === 'Year' && array_keys( $body['model'] ?? [] ) === [ 'title', 'note' ] );
check( '...and counts its elements', ( $body['elements'] ?? null ) === 1 );

[ $status, $body ] = $numeric( 'types/save', [ 'uri' => '2024', 'title' => 'Years', 'model' => [ 'note' => [ 'type' => 'string' ], 'title' => [ 'type' => 'string' ], 'more' => [ 'type' => 'string' ] ] ] );
$yearFile = \Nino\Filesystem::getFileContent( $appData, '/elements/2024.php', [] );
check( 'types/save writes a type whose name is no slug: the title and the model, reordered, with a field more', $status === 200 && ( $yearFile['title'] ?? null ) === 'Years' && array_keys( $yearFile['model'] ?? [] ) === [ 'note', 'title', 'more' ] );
check( '...and no other type file is made', in_array( '2024', \Nino\Modules\Elements\Admin::types( $appData ), true ) === true && \Nino\Filesystem::fileExists( $appData, '/elements/2024.php.php' ) === false );

[ $status, $body ] = $numeric( 'types/create', [ 'uri' => '2027', 'title' => 'New', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
check( 'types/create still takes a slug alone: 2027 is refused', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_uri' && \Nino\Filesystem::fileExists( $appData, '/elements/2027.php' ) === false );

// Outside the type folder: a file the names below would reach, and one that a nested name would
\Nino\Filesystem::putFileContent( $appData, '/outside.php', [ 'title' => 'Outside', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
\Nino\Filesystem::putFileContent( $appData, '/elements/a/b.php', [ 'title' => 'Nested', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
$guarded = [ 'outside' => \Nino\Filesystem::path( $appData, '/outside.php' ), 'nested' => $sandbox. '/private/elements/a/b.php', 'year' => $sandbox. '/private/elements/2024.php' ];
$guardedBytes = static fn(): array => array_map( static fn( string $file ): string|false => @file_get_contents( $file ), $guarded );
$guardedBefore = $guardedBytes();
check( '...the files guarded below are there to be compared', in_array( false, $guardedBefore, true ) === false );
$typesBefore = \Nino\Modules\Elements\Admin::types( $appData );

foreach( [ '../outside' => '../outside', 'a/b' => 'a/b', 'a\\b' => 'a\\b', 'NUL' => "a\0b", 'dot' => '.', 'dotdot' => '..', 'empty' => '', '.php' => 'x.php', 'unknown' => '2025', 'up and in' => '2024/../2024', 'padded' => ' 2024', 'number as text with a sign' => '+2024', 'float' => '2024.0' ] as $label => $name ) {

	[ $status, $body ] = $numeric( 'types/get', [ 'uri' => $name ] );
	check( 'types/get of the name "'. $label. '" is refused with types_invalid_uri', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_uri' && isset( $body['model'] ) === false );

	[ $status, $body ] = $numeric( 'types/save', [ 'uri' => $name, 'title' => 'Hijack', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
	check( 'types/save of the name "'. $label. '" is refused with types_invalid_uri', $status === 400 && ( $body['code'] ?? null ) === 'types_invalid_uri' );

	[ $status, $body ] = $numeric( 'types/delete', [ 'uri' => $name, 'confirm' => $name ] );
	check( 'types/delete of the name "'. $label. '" is refused', $status === 404 && ( $body['code'] ?? null ) === 'elements_type_unknown' );
}

check( '...and nothing was read into an answer, written or removed outside or beside the types: the files and the list of types are as they were', $guardedBytes() === $guardedBefore && \Nino\Modules\Elements\Admin::types( $appData ) === $typesBefore && is_file( $sandbox. '/private/elements/a/b.php' ) === true );
check( '...and no warning was raised', ninoWarnings() === [] );

[ $status, $body ] = $numeric( 'types/delete', [ 'uri' => '2024', 'confirm' => '2024' ] );
check( 'types/delete removes a type whose name is no slug, with its elements', $status === 200 && ( $body['uri'] ?? null ) === '2024' && ( $body['elements'] ?? null ) === 1 && \Nino\Filesystem::fileExists( $appData, '/elements/2024.php' ) === false && in_array( '2024', \Nino\Modules\Elements\Admin::types( $appData ), true ) === false );

// A file whose name holds a dot and ends in .php twice is the type of the name before the last .php, read and written in its own file:
// the file of that name outside the type folder (in the public root, where a virtual path outside the private folders lands) stays as it was
\Nino\Filesystem::putFileContent( $appData, '/elements/x.php.php', [ 'title' => 'Dotted', 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ '*' => [] ] ] );
\Nino\Filesystem::putFileContent( $appData, '/x.php', [ 'title' => 'Outside', 'model' => [] ] );
$outsideDotted = (string) file_get_contents( \Nino\Filesystem::path( $appData, '/x.php' ) );
[ $status, $body ] = $numeric( 'types/get', [ 'uri' => 'x.php' ] );
check( 'types/get of the type x.php opens the file x.php.php of the type folder', $status === 200 && ( $body['title'] ?? null ) === 'Dotted' );
[ $status ] = $numeric( 'types/save', [ 'uri' => 'x.php', 'title' => 'Dotted saved', 'model' => [ 'title' => [ 'type' => 'string' ] ] ] );
$dottedSaved = \Nino\Filesystem::getFileContent( $appData, '/elements/x.php.php', [] )['title'] ?? null;
[ $deleted ] = $numeric( 'types/delete', [ 'uri' => 'x.php', 'confirm' => 'x.php' ] );
check( '...types/save writes it and types/delete removes it, and the file x.php beside the type folder is as it was', $status === 200 && $dottedSaved === 'Dotted saved' && $deleted === 200 && is_file( $sandbox. '/private/elements/x.php.php' ) === false && (string) file_get_contents( \Nino\Filesystem::path( $appData, '/x.php' ) ) === $outsideDotted );

// --- The answers of elements/types and elements/list, byte for byte ---------------------------

echo "\nelements/types and elements/list - the bytes of every answer, as recorded\n";

// The whole answers, raw: tests/fixtures/elements-answers/<name>.json holds the bytes the client gets for each request below. A project of its
// own, so that the answers hold nothing of the rest of this suite. php tests/admin-elements-smoke.php --record=DIR writes them
$answerSet = getopt( '', [ 'record:' ] )['record'] ?? null;
$answerDir = __DIR__. '/fixtures/elements-answers';
$answers = ninoSandbox( 'admin-elements-answers' );
mkdir( ninoSandboxDir( $answers ). '/private/elements', 0777, true );
ninoWireLive( $answers );

foreach( [
	'ans-full'		=> [ '/_admin/elements/manage' ],
	'ans-narrow'	=> [ '/_admin/elements/manage', '/_admin/elements/bt-news/update/title' ],
	'ans-nodoor'	=> [ '/_admin/text/manage' ],
] as $local => $perms )
	\Nino\Auth::insertUser( $answers, $local. '@example.com', 'correct horse battery staple', $perms );

// A type with every kind of field the list leaves out or keeps, a field per language and a global one, a label in two languages, fields called
// 'label' and 'uri', and a title in the texts of both languages
\Nino\Elements::insertElementType( $answers, '/bt-news', [
	'title'		=> [ 'type' => 'string', 'locale' => true, 'label' => [ 'de_DE' => 'Überschrift', 'en_US' => 'Heading' ] ],
	'summary'	=> [ 'type' => 'string', 'locale' => true ],
	'label'		=> [ 'type' => 'string', 'locale' => true ],
	'uri'			=> [ 'type' => 'string' ],
	'count'		=> [ 'type' => 'integer' ],
	'flag'		=> [ 'type' => 'boolean' ],
	'body'		=> [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'pic'			=> [ 'type' => 'image', 'width' => 10, 'height' => 10 ],
	'tags'		=> [ 'type' => 'array' ],
] );
\Nino\Elements::insertElement( $answers, '/bt-news/alpha', [ 'title' => 'Alpha', 'summary' => 'Kurz', 'label' => 'L', 'uri' => 'u', 'count' => 3, 'flag' => true ], 'de_DE' );
\Nino\Elements::updateElement( $answers, '/bt-news/alpha', [ 'title' => 'Alpha EN', 'summary' => '' ], 'en_US' );
\Nino\Elements::insertElement( $answers, '/bt-news/beta', [ 'title' => 'Beta', 'summary' => 'Short', 'count' => 5 ], 'en_US' );
\Nino\Elements::insertElement( $answers, '/bt-news/gamma', [ 'summary' => 'Nur', 'count' => 7 ], 'de_DE' );
\Nino\Elements::insertElementType( $answers, '/legal', [ 'title' => [ 'type' => 'string', 'locale' => true ], 'text' => [ 'type' => 'string', 'locale' => true, 'html' => true ] ] );
\Nino\Elements::insertElement( $answers, '/legal/imprint', [ 'title' => 'Impressum', 'text' => '<p>Text</p>' ], 'de_DE' );
\Nino\Elements::insertElementType( $answers, '/bt-invoices', [ 'title' => [ 'type' => 'string' ], 'sum' => [ 'type' => 'double' ] ], true );
\Nino\Elements::insertElement( $answers, '/bt-invoices/', [ 'title' => 'First', 'sum' => 9.5 ], 'de_DE' );
\Nino\Elements::insertElementType( $answers, '/bt-local', [ 'title' => [ 'type' => 'string', 'locale' => true ] ] );
\Nino\Elements::insertElement( $answers, '/bt-local/one', [ 'title' => 'Eins' ], 'de_DE' );
\Nino\Elements::insertElementType( $answers, '/bt-empty', [] );
\Nino\Elements::insertElement( $answers, '/bt-empty/one', [], 'de_DE' );
\Nino\Elements::insertElementType( $answers, '/2024', [ 'title' => [ 'type' => 'string', 'locale' => true ] ] );
\Nino\Elements::insertElement( $answers, '/2024/year', [ 'title' => 'Jahr' ], 'de_DE' );
\Nino\Filesystem::putFileContent( $answers, '/elements/bt-news.php', [ 'title' => 'Meldungen' ] + \Nino\Filesystem::getFileContent( $answers, '/elements/bt-news.php', [] ) );
\Nino\Filesystem::putFileContent( $answers, '/elements/bt-empty.php', [ 'title' => 'Leer' ] + \Nino\Filesystem::getFileContent( $answers, '/elements/bt-empty.php', [] ) );
\Nino\Filesystem::putFileContent( $answers, '/elements/bt-local.php', [ 'title' => [ 'de_DE' => 'Von Hand' ] ] + \Nino\Filesystem::getFileContent( $answers, '/elements/bt-local.php', [] ) );
foreach( [
	'de_DE' => [ '[[/_admin/elements/type/bt-news/title]]' => 'Nachrichten', '[[/_admin/elements/type/bt-invoices/title]]' => 'Rechnungen' ],
	'en_US' => [ '[[/_admin/elements/type/bt-news/title]]' => 'News' ],
] as $textLocale => $texts )
	\Nino\Filesystem::putFileContent( $answers, '/text/'. $textLocale. '.php', array_merge( \Nino\Filesystem::getFileContent( $answers, '/text/'. $textLocale. '.php', [] ), $texts ) );

/** One POST /_admin of an account in the languages of the workbench: the interface language is the language of the request there, the working language is its own */
$askBytes = static function( string $who, string $locale, string $content, string $action, array $data ) use ( &$answers ): array {

	if( $who === '' )
		\Nino\Auth::logoutUser( $answers );
	else
		\Nino\Auth::loginUser( $answers, $who. '@example.com', 'correct horse battery staple' );

	unset( $answers['./nino/elements/cache'], $answers['./nino/filesystem/cache'], $answers['./nino/locales/text'], $answers['./nino/html/filecache'] );
	\Nino\Locales::useLocale( $answers, $locale );
	\Nino\Runtime::setSessionValue( $answers, './admin/locale', $locale );
	\Nino\Runtime::setSessionValue( $answers, './admin/content-locale', $content );

	return liveBytes( $answers, $action, $data );
};

$list = static fn( string $type, array $more = [] ): array => [ 'elements/list', [ 'type' => $type ] + $more ];
// name => [ who, request language and interface language, working language, action, data, status ]
$asked = [];
foreach( [ 'de_DE' => 'de_DE', 'en_US' => 'en_US' ] as $language => $content )
	$asked['types-full-'. $language] = [ 'ans-full', $language, $content, 'elements/types', [], 200 ];
$asked['types-full-en-working-de'] = [ 'ans-full', 'en_US', 'de_DE', 'elements/types', [], 200 ];
$asked['types-narrow-de'] = [ 'ans-narrow', 'de_DE', 'de_DE', 'elements/types', [], 200 ];
$asked['types-narrow-en'] = [ 'ans-narrow', 'en_US', 'en_US', 'elements/types', [], 200 ];
$asked['types-nodoor'] = [ 'ans-nodoor', 'de_DE', 'de_DE', 'elements/types', [], 403 ];
$asked['types-signed-out'] = [ '', 'de_DE', 'de_DE', 'elements/types', [], 401 ];

foreach( [
	'list-no-locale'				=> $list( 'bt-news' ),
	'list-de'								=> $list( 'bt-news', [ 'locale' => 'de_DE' ] ),
	'list-en'								=> $list( 'bt-news', [ 'locale' => 'en_US' ] ),
	'list-empty-locale'			=> $list( 'bt-news', [ 'locale' => '' ] ),
	'list-locale-unknown'		=> $list( 'bt-news', [ 'locale' => 'xx_XX' ] ),
	'list-locale-number'		=> $list( 'bt-news', [ 'locale' => 5 ] ),
	'list-full-de'					=> $list( 'bt-news', [ 'locale' => 'de_DE', 'full' => true ] ),
	'list-full-en'					=> $list( 'bt-news', [ 'locale' => 'en_US', 'full' => true ] ),
	'list-full-yes'					=> $list( 'bt-news', [ 'locale' => 'de_DE', 'full' => 'yes' ] ),
	'list-full-1'						=> $list( 'bt-news', [ 'locale' => 'de_DE', 'full' => 1 ] ),
	'list-full-false'				=> $list( 'bt-news', [ 'locale' => 'de_DE', 'full' => false ] ),
	'list-uri'							=> $list( 'bt-news', [ 'locale' => 'en_US', 'uri' => 'beta' ] ),
	'list-uri-full'					=> $list( 'bt-news', [ 'locale' => 'de_DE', 'uri' => 'alpha', 'full' => true ] ),
	'list-uri-empty'				=> $list( 'bt-news', [ 'uri' => '' ] ),
	'list-uri-ghost'				=> $list( 'bt-news', [ 'uri' => 'ghost', 'full' => true ] ),
	'list-uri-list'					=> $list( 'bt-news', [ 'uri' => [ 'x' ] ] ),
	'list-uri-number'				=> $list( 'bt-news', [ 'uri' => 5 ] ),
	'list-uri-object'				=> $list( 'bt-news', [ 'uri' => [ 'a' => 1 ] ] ),
	'list-uri-null'					=> $list( 'bt-news', [ 'uri' => null ] ),
	'list-type-unknown'			=> $list( 'nope' ),
	'list-type-number'			=> $list( '5' ),
	'list-type-none'				=> [ 'elements/list', [] ],
	'list-type-before-uri'	=> $list( 'nope', [ 'uri' => 5 ] ),
	'list-numeric-name'			=> $list( '2024', [ 'locale' => 'de_DE', 'full' => true ] ),
	'list-numeric-number'		=> [ 'elements/list', [ 'type' => 2024, 'locale' => 'de_DE' ] ],
	'list-empty-model'			=> $list( 'bt-empty', [ 'locale' => 'de_DE', 'full' => true ] ),
	'list-no-global'				=> $list( 'bt-local', [ 'locale' => 'de_DE', 'full' => true ] ),
	'list-numbered'					=> $list( 'bt-invoices', [ 'locale' => 'de_DE' ] ),
	'list-legal'						=> $list( 'legal', [ 'locale' => 'en_US' ] ),
] as $name => [ $action, $data ] )
	$asked[$name] = [ 'ans-full', 'de_DE', 'de_DE', $action, $data, str_starts_with( $name, 'list-type-' ) === true ? 404 : ( in_array( $name, [ 'list-uri-list', 'list-uri-number', 'list-uri-object', 'list-uri-null' ], true ) === true ? 400 : 200 ) ];
$asked['list-narrow']				= [ 'ans-narrow', 'en_US', 'en_US', 'elements/list', [ 'type' => 'bt-news', 'locale' => 'en_US', 'full' => true ], 200 ];
$asked['list-nodoor']				= [ 'ans-nodoor', 'de_DE', 'de_DE', 'elements/list', [ 'type' => 'bt-news' ], 403 ];
$asked['list-nodoor-uri']		= [ 'ans-nodoor', 'de_DE', 'de_DE', 'elements/list', [ 'type' => 'bt-news', 'uri' => 5 ], 403 ];
$asked['list-signed-out']		= [ '', 'de_DE', 'de_DE', 'elements/list', [ 'type' => 'bt-news' ], 401 ];

$gotBytes = [];
foreach( $asked as $name => [ $who, $locale, $content, $action, $data, $expectedStatus ] ) {

	[ $status, $bytes ] = $askBytes( $who, $locale, $content, $action, $data );
	$gotBytes[$name] = $bytes;

	if( is_string( $answerSet ) === true ) {
		is_dir( $answerSet ) === true || mkdir( $answerSet, 0755, true );
		file_put_contents( $answerSet. '/'. $name. '.json', $bytes );
		check( 'recorded '. $name. ' ('. $status. ', '. strlen( $bytes ). ' bytes)', $status === $expectedStatus );
		continue;
	}

	$golden = is_file( $answerDir. '/'. $name. '.json' ) === true ? (string) file_get_contents( $answerDir. '/'. $name. '.json' ) : null;
	check( 'POST '. $action. ' '. $name. ': '. $expectedStatus. ' and the bytes that were recorded', $status === $expectedStatus && $golden !== null && $bytes === $golden );
}

// The panel's answer is the public answer and the keys of its own: readTypes() and readList() for the account signed in, in the language of the
// workbench, with the languages of the site and the working language beside the types, and the fills and the fields a row took from another
// language as objects, which the public answers hold as lists
$askBytes( 'ans-full', 'en_US', 'de_DE', 'elements/types', [] );
$public = \Nino\Elements::readTypes( $answers, [ 'locale' => 'en_US' ] );
$panel = json_decode( $gotBytes['types-full-en-working-de'], true );
check( 'elements/types is readTypes() and the keys of the panel: the languages of the site and the working language, after the types', $public['ok'] === true && array_keys( $panel ) === [ 'types', 'locales', 'selectedLocale' ] && $panel['types'] === $public['types'] && $panel['locales'] === \Nino\Locales::getAvailableLocales( $answers ) && $panel['selectedLocale'] === 'de_DE' );
check( '...readTypes() holds the keys of a row in the order of the answer, and the fills of a type that takes none as a list', array_keys( $public['types'][0] ) === [ 'type', 'title', 'count', 'model', 'rights', 'fills', 'autoincrement', 'nextUri' ] && $public['types'][0]['fills'] === [] && $public['types'][5]['fills'] === [ 'text' => 'placeholder' ] );
check( '...the panel writes those fills as an object', str_contains( $gotBytes['types-full-en-working-de'], '"fills": {}' ) === true && str_contains( $gotBytes['types-full-en-working-de'], '"fills": []' ) === false );

foreach( $asked as $name => [ $who, $locale, $content, $action, $data, $expectedStatus ] ) {

	if( $action !== 'elements/list' || $who !== 'ans-full' )
		continue;

	$askBytes( $who, $locale, $content, $action, $data );
	$result = \Nino\Elements::readList( $answers, (string) ( $data['type'] ?? '' ), array_diff_key( $data, [ 'type' => 1 ] ) );
	$panel = json_decode( $gotBytes[$name], true );

	check( 'elements/list '. $name. ' is readList() and the keys of the panel: '. ( $expectedStatus === 200 ? 'the columns and the rows' : 'the refusal, with its sentence and its code' ),
		$expectedStatus === 200 ? ( $result['ok'] === true && $panel === [ 'columns' => $result['columns'], 'elements' => $result['elements'] ] ) : ( $result['ok'] === false && $result['status'] === $expectedStatus && $panel === [ 'error' => $result['error'], 'code' => $result['code'] ] && $result['params'] === [] && $result['field'] === '' && $result['fields'] === [] ) );
}

// An account that may change one field of one type: the panel's types are readTypes() for that account, in the language of the session
foreach( [ 'types-narrow-de' => 'de_DE', 'types-narrow-en' => 'en_US' ] as $name => $language ) {
	$askBytes( 'ans-narrow', $language, $language, 'elements/types', [] );
	$public = \Nino\Elements::readTypes( $answers, [ 'locale' => $language ] );
	$panel = json_decode( $gotBytes[$name], true );
	check( 'elements/types '. $name. ' is readTypes() for the account signed in, which may change one field', $public['ok'] === true && $panel['types'] === $public['types'] );
}

// A type whose next number lies above an element written by hand: the panel says the number after it
\Nino\Elements::insertElementType( $answers, '/bt-seed', [ 'title' => [ 'type' => 'string' ] ], true );
\Nino\Elements::insertElement( $answers, '/bt-seed/00042', [ 'title' => 'imported' ], 'de_DE' );
[ , $seedBytes ] = $askBytes( 'ans-full', 'de_DE', 'de_DE', 'elements/types', [] );
$seed = array_values( array_filter( json_decode( $seedBytes, true )['types'] ?? [], static fn( array $row ): bool => $row['type'] === 'bt-seed' ) )[0] ?? [];
check( 'elements/types of a numbered type with an element written by hand above the counter: nextUri is the number after it', ( $seed['autoincrement'] ?? null ) === true && ( $seed['nextUri'] ?? null ) === '00043' );

// A session in a language the site does not serve - the native language left out of the available ones - gets title and labels together in the language of the request
$available = $answers['/nino/locales/available'];
$answers['/nino/locales/available'] = [ 'en_US' ];
\Nino\Auth::loginUser( $answers, 'ans-full@example.com', 'correct horse battery staple' );
\Nino\Locales::useLocale( $answers, 'en_US' );
\Nino\Runtime::setSessionValue( $answers, './admin/locale', 'xx_XX' );
unset( $answers['./nino/elements/cache'], $answers['./nino/filesystem/cache'], $answers['./nino/locales/text'], $answers['./nino/html/filecache'] );
[ $status, $oddBody ] = ninoCall( $answers, [ \Nino\Modules\Elements\Admin::class, 'apiTypes' ] );
$news = array_values( array_filter( $oddBody['types'] ?? [], static fn( array $row ): bool => $row['type'] === 'bt-news' ) )[0] ?? [];
check( 'elements/types of a session in a language the site does not serve: the title and the labels are in the language of the request, together', $status === 200 && ( $news['title'] ?? null ) === 'News' && ( $news['model']['title']['label'] ?? null ) === 'Heading' );
$answers['/nino/locales/available'] = $available;

// A request that is none of the workbench's - a route of a site that calls the panel's action - has the language of the visitor for its own, and the panel
// answers in the language of the workbench all the same: the title and the labels are the session's
\Nino\Auth::loginUser( $answers, 'ans-full@example.com', 'correct horse battery staple' );
unset( $answers['./nino/elements/cache'], $answers['./nino/filesystem/cache'], $answers['./nino/locales/text'], $answers['./nino/html/filecache'] );
\Nino\Locales::useLocale( $answers, 'de_DE' );
\Nino\Runtime::setSessionValue( $answers, './admin/locale', 'en_US' );
[ $status, $body ] = ninoCall( $answers, [ \Nino\Modules\Elements\Admin::class, 'apiTypes' ] );
$news = array_values( array_filter( $body['types'] ?? [], static fn( array $row ): bool => $row['type'] === 'bt-news' ) )[0] ?? [];
check( 'elements/types of a request in one language and a session in another: the title and the labels are the session\'s, together', $status === 200 && ( $news['title'] ?? null ) === 'News' && ( $news['model']['title']['label'] ?? null ) === 'Heading' );

\Nino\Filesystem::removeDir( ninoSandboxDir( $answers ) );

echo "\n";

// A picture uploaded through the panel is in an archive that a restore with a typed key takes: what that restore holds a file below
// images/ to is its name (\Nino\Backup::codeRefusal()), and the name an upload writes is one it takes
$restoreProject = static function( string $name, string $mail ): array {

	$project = ninoSandbox( $name );
	$dir = ninoSandboxDir( $project );
	mkdir( $dir. '/private/.backups', 0755, true );
	mkdir( $dir. '/public', 0755, true );
	\Nino\Filesystem::putFileContent( $project, '/config.php', [
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> $project['/nino/locales/native'],
		'/nino/locales/available'	=> $project['/nino/locales/available'],
	] );
	$project['/nino/auth/roles'] = \Nino\Modules\Users\Roles::defaults( $project );
	ninoUser( $project, $mail, [ '/*' ], 'pw of '. $name );
	\Nino\Admin\Recovery::set( $project, 'recovery password of '. $name );
	\Nino\Modules\Backups::recoveryKey( $project );
	$project['/nino/images/webp'] = false;

	return $project;
};

$lost = $restoreProject( 'names-restore-old', 'owner@old.example' );
$lostDir = ninoSandboxDir( $lost );
\Nino\Elements::insertElementType( $lost, '/team', [ 'photo' => [ 'type' => 'image', 'width' => 20, 'height' => 20 ], 'Lead.x' => [ 'type' => 'image', 'width' => 20, 'height' => 20, 'locale' => true ] ] );
\Nino\Elements::insertElement( $lost, '/team/Anna_B', [], 'de_DE' );
$restored = [];
foreach( [ 'photo', 'Lead.x' ] as $restoreKey ) {
	[ , $restoredBody ] = uploadPicture( $lost, [ 'type' => 'team', 'uri' => 'Anna_B', 'locale' => 'de_DE', 'key' => $restoreKey ] );
	$restored[] = (string) ( $restoredBody['filename'] ?? '' );
}
\Nino\Modules\Backups::now( $lost );
$archives = array_values( array_filter( glob( $lostDir. '/private/.backups/*.php' ) ?: [], static fn( string $file ): bool => preg_match( '#/\d{4}-\d{2}-\d{2}-\d{6}(-manual)?\.php$#', $file ) === 1 ) );

$found = $restoreProject( 'names-restore-new', 'owner@new.example' );
$foundDir = ninoSandboxDir( $found );
$upload = $foundDir. '/upload.bin';
copy( (string) ( $archives[0] ?? '' ), $upload );
$_FILES['file'] = [ 'name' => 'backup.php', 'type' => 'application/octet-stream', 'tmp_name' => $upload, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize( $upload ) ];
\Nino\Runtime::setSessionValue( $found, \Nino\Admin\Recovery::SESSION_KEY, true );
[ $status, $body ] = ninoCall( $found, [ \Nino\Admin\Recovery::class, 'handlePost' ], [ 'key' => (string) $lost['/nino/backup/key'] ], 'recovery/restore-file' );
check( 'an archive with pictures uploaded through the panel is restored with the key typed, and the pictures are where the elements name them', count( $archives ) === 1 && $status === 200 && count( array_filter( $restored ) ) === 2
	&& count( array_filter( $restored, static fn( string $file ): bool => is_file( $foundDir. '/public/images/'. $file ) === true ) ) === 2 );


/*	The search of the workbench: every type, the values the type file stores - the rich texts without their tags -, the working
	language first, by the door of the panel as its list, and what was deleted is gone. Asked as the palette asks it	*/
echo "\nadmin/find - elements\n";

$fnApp = ninoSandbox( 'elements-find' );
ninoUser( $fnApp, 'dev@example.com' );
callDev( $fnApp, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ], '/nino/locales/native' => 'de_DE' ] ] );

$fnModel = [ 'title' => [ 'type' => 'string', 'locale' => true ], 'summary' => [ 'type' => 'string', 'locale' => true ], 'body' => [ 'type' => 'string', 'locale' => true, 'html' => true ],
	'code' => [ 'type' => 'string' ], 'tags' => [ 'type' => 'array' ], 'photo' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ], 'views' => [ 'type' => 'integer' ] ];
[ $status ] = callDev( $fnApp, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'news', 'title' => 'News', 'model' => $fnModel ] );
check( 'the type of the search is made', $status === 200 );
callDev( $fnApp, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'team', 'title' => 'Team', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ], 'role' => [ 'type' => 'string' ] ] ] );
callDev( $fnApp, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'many', 'title' => 'Many', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ] ] );

$fnSave = static function( string $type, string $uri, string $locale, array $fields ) use ( &$fnApp ): void {
	$isNew = \Nino\Elements::getElement( $fnApp, '/'. $type. '/'. $uri, '*' ) === false && \Nino\Elements::getElement( $fnApp, '/'. $type. '/'. $uri, 'de_DE' ) === false && \Nino\Elements::getElement( $fnApp, '/'. $type. '/'. $uri, 'en_US' ) === false;
	[ $status ] = callDev( $fnApp, \Nino\Modules\Elements\Admin::class, 'apiSave', [ 'type' => $type, 'uri' => $uri, 'locale' => $locale, 'isNew' => $isNew, 'fields' => $fields ] );
	check( 'saved '. $type. '/'. $uri. ' in '. $locale, $status === 200 );
};
$fnSave( 'news', 'first', 'de_DE', [ 'title' => 'Brot Garten', 'summary' => 'Frisch gebacken', 'body' => '<p>Der <b>backnadel</b> Teig</p>', 'code' => 'N-1', 'views' => 5, 'tags' => [ 'alpha', 'tagnadel' ] ] );
$fnSave( 'news', 'first', 'en_US', [ 'title' => 'Bread Garden' ] );
$fnSave( 'news', 'second', 'de_DE', [ 'title' => 'Zweiter Beitrag', 'summary' => '<script>alert(1)</script> [[/project/x/y/z]] [gallery id=1] scriptnadel' ] );
$fnSave( 'news', 'third', 'de_DE', [ 'summary' => 'nur nadelkind' ] );
$fnSave( 'news', 'z1', 'en_US', [ 'title' => 'Zebra story' ] );
$fnSave( 'news', 'a-quartz', 'en_US', [ 'title' => 'Quarznadel englisch' ] );
$fnSave( 'news', 'b-quartz', 'de_DE', [ 'title' => 'Quarznadel deutsch' ] );
$fnSave( 'news', 'c-quartz', 'en_US', [ 'title' => 'Quarznadel drei' ] );
$fnSave( 'news', 'gone', 'de_DE', [ 'title' => 'Verschwindet gonenadel' ] );
$fnSave( 'team', 'anna', 'de_DE', [ 'title' => 'Anna Beispiel', 'role' => 'Leitung' ] );
for( $i = 1; $i <= 12; $i++ )
	$fnSave( 'many', 'o'. $i, 'en_US', [ 'title' => 'othernadel '. $i ] );
for( $i = 1; $i <= 10; $i++ )
	$fnSave( 'many', 'm'. $i, 'de_DE', [ 'title' => 'manynadel '. $i ] );

\Nino\Elements::updateElement( $fnApp, '/news/first', [ 'photo' => 'elements/news/first/photonadel.jpg' ], '*' );
// A rich text as an import or a developer stores it: with its markup, which the form of the panel would have taken out
$fnType = \Nino\Elements::typeData( $fnApp, 'news' );
$fnType['de_DE']['first']['body'] = '<p>Der <b>backnadel</b> Teig &amp; mehr</p>';
\Nino\Filesystem::putFileContent( $fnApp, '/elements/news.php', $fnType );
unset( $fnApp['./nino/filesystem/cache'], $fnApp['./nino/elements/cache'] );
[ $status ] = callDev( $fnApp, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'news', 'uri' => 'gone' ] );
check( 'an element is deleted', $status === 200 );

$fnFind = static function( array &$app, string $query, string $locale = 'de_DE' ): array {
	[ $status, $body ] = ninoCall( $app, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'q' => $query, 'locale' => $locale ], 'admin/find' );
	return [ $status, array_column( $body['groups'] ?? [], null, 'screen' ) ];
};
$fnOf = static fn( array $groups ): array => $groups['elements']['hits'] ?? [];

[ , $groups ] = $fnFind( $fnApp, 'brot' );
check( 'a word in the name finds the element: the label is the name the list gives it, the hint its address, the tab the Elements panel, the parts the type and the uri', $fnOf( $groups ) === [ [ 'label' => 'Brot Garten', 'hint' => '/news/first', 'tab' => 'elements', 'parts' => [ 'news', 'first' ], 'locale' => '' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'frisch' );
check( 'a word in a field the name does not hold finds it, and the hint is the piece of that field', array_column( $fnOf( $groups ), 'label' ) === [ 'Brot Garten' ] && array_column( $fnOf( $groups ), 'hint' ) === [ 'Frisch gebacken' ] );
[ , $groups ] = $fnFind( $fnApp, 'backnadel' );
check( 'a rich text is read without its tags: its words are found, and the hint has none', array_column( $fnOf( $groups ), 'hint' ) === [ 'Der backnadel Teig & mehr' ] );
[ , $groups ] = $fnFind( $fnApp, 'n-1' );
check( 'a field of no language is found, in the working language', array_column( $fnOf( $groups ), 'hint' ) === [ 'N-1' ] && array_column( $fnOf( $groups ), 'locale' ) === [ '' ] );
[ , $groups ] = $fnFind( $fnApp, 'tagnadel' );
check( 'the values of a list are found', array_column( $fnOf( $groups ), 'label' ) === [ 'Brot Garten' ] );
check( 'the entry of no element a bucket of no language holds is no element: every address of a type is asked for and none is the star', in_array( [ 'news', '*' ], array_column( \Nino\Modules\Elements\Admin::find( $fnApp, 'news', 100 ), 'parts' ), true ) === false
	&& count( \Nino\Modules\Elements\Admin::find( $fnApp, 'news', 100 ) ) === 7 );
[ , $groups ] = $fnFind( $fnApp, 'photonadel' );
check( 'the file of a picture is no text of the element', $fnOf( $groups ) === [] );
[ , $groups ] = $fnFind( $fnApp, 'news first' );
check( 'the words may be in the address: type and name together find it, the hint being the address', array_column( $fnOf( $groups ), 'hint' ) === [ '/news/first' ] );
[ , $groups ] = $fnFind( $fnApp, 'nadelkind' );
check( 'an element with no title is named by its uri, with a slash', array_column( $fnOf( $groups ), 'label' ) === [ '/third' ] );
[ , $groups ] = $fnFind( $fnApp, 'anna leitung' );
check( 'every type is looked in: the parts name the type of the element', array_column( $fnOf( $groups ), 'parts' ) === [ [ 'team', 'anna' ] ] );

[ , $groups ] = $fnFind( $fnApp, 'gonenadel' );
check( 'an element that was deleted is not found', $fnOf( $groups ) === [] );

// The working language first
[ , $groups ] = $fnFind( $fnApp, 'quarznadel' );
check( 'an element found in the working language comes before the ones that only another language holds, whatever the order of the uris', array_column( $fnOf( $groups ), 'parts' ) === [ [ 'news', 'b-quartz' ], [ 'news', 'a-quartz' ], [ 'news', 'c-quartz' ] ] && array_column( $fnOf( $groups ), 'locale' ) === [ '', 'en_US', 'en_US' ] );
check( '...and the ones of the working language and then the others make up the most asked for and no more', array_column( \Nino\Modules\Elements\Admin::find( $fnApp, 'quarznadel', 2 ), 'parts' ) === [ [ 'news', 'b-quartz' ], [ 'news', 'a-quartz' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'quarznadel', 'en_US' );
check( '...the working language being the one posted', array_column( $fnOf( $groups ), 'parts' ) === [ [ 'news', 'a-quartz' ], [ 'news', 'c-quartz' ], [ 'news', 'b-quartz' ] ] && array_column( $fnOf( $groups ), 'locale' ) === [ '', '', 'de_DE' ] );
[ , $groups ] = $fnFind( $fnApp, 'zebra' );
check( 'an element that has words in English only is found with that code, and named as the list names it - with the words another language holds', array_column( $fnOf( $groups ), 'locale' ) === [ 'en_US' ] && array_column( $fnOf( $groups ), 'label' ) === [ 'Zebra story' ] );
[ , $listed ] = callDev( $fnApp, \Nino\Modules\Elements\Admin::class, 'apiList', [ 'type' => 'news', 'locale' => 'de_DE' ] );
$fnNames = array_column( $listed['elements'], 'label', 'uri' );
$fnAbout = array_values( array_filter( \Nino\Modules\Elements\Admin::find( $fnApp, 'nadel', 100 ), static fn( array $hit ): bool => $hit['parts'][0] === 'news' ) );
check( '...every label is the one the list shows for that element in the working language', count( $fnAbout ) === 6 && array_column( $fnAbout, 'label' ) === array_map( static fn( array $hit ): string => $fnNames[$hit['parts'][1]] ?? '?', $fnAbout ) );

// A text is text
[ , $groups ] = $fnFind( $fnApp, 'scriptnadel' );
check( 'a text with a tag, a reference and a shortcode in it goes out as the characters it is', array_column( $fnOf( $groups ), 'hint' ) === [ '<script>alert(1)</script> [[/project/x/y/z]] [gallery id=1] scriptnadel' ] && json_encode( $groups ) !== false );

// The most a group shows
[ , $groups ] = $fnFind( $fnApp, 'manynadel' );
check( 'more than eight elements are eight hits and "more"', count( $fnOf( $groups ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['elements']['more'] ?? false ) === true );
check( '...and the panel is asked for one more than is shown, and for no more', count( \Nino\Modules\Elements\Admin::find( $fnApp, 'manynadel', 9 ) ) === 9 && count( \Nino\Modules\Elements\Admin::find( $fnApp, 'manynadel', 2 ) ) === 2 );
$fnTime = new ReflectionProperty( \Nino\Admin\Admin::class, '_findDeadline' );
$fnTime->setValue( null, hrtime( true ) - 1 );
check( 'a panel whose time is up gives back what it has found so far - nothing, where it has not begun', \Nino\Modules\Elements\Admin::find( $fnApp, 'manynadel', 9 ) === [] );
$fnTime->setValue( null, null );
check( '...and the same asked within its time finds them', count( \Nino\Modules\Elements\Admin::find( $fnApp, 'manynadel', 9 ) ) === 9 );

// Hits that only another language holds are no more than the list shows, and are not read beyond that
[ , $groups ] = $fnFind( $fnApp, 'othernadel' );
check( 'twelve elements that only English holds are eight hits with the code of that language and "more"', count( $fnOf( $groups ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['elements']['more'] ?? false ) === true && array_unique( array_column( $fnOf( $groups ), 'locale' ) ) === [ 'en_US' ] );
unset( $fnApp['./nino/elements/cache'] );
check( '...and the panel gives no more than it is asked for, and reads no more elements than that', count( \Nino\Modules\Elements\Admin::find( $fnApp, 'othernadel', 9 ) ) === 9 && count( $fnApp['./nino/elements/cache']['elements'] ?? [] ) <= 9 );

// The door of the panel is the whole check, as for the list: a right to one type narrows nothing
$fnFinder = static function( array $app, string $mail, array $perms ): array {
	\Nino\Auth::logoutUser( $app );
	ninoUser( $app, $mail, $perms );
	return $app;
};
$fnNews = $fnFinder( $fnApp, 'newsfind@example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM, '/_admin/elements/news/*' ] );
$fnNone = $fnFinder( $fnApp, 'nonefind@example.com', [ '/_admin/text/manage' ] );
[ , $withNews ] = $fnFind( $fnNews, 'anna' );
[ , $withNone ] = $fnFind( $fnNone, 'anna' );
check( 'an account with the door and the right to one type finds what the list shows it: the elements of the other types too', array_column( $fnOf( $withNews ), 'parts' ) === [ [ 'team', 'anna' ] ] );
check( '...one without the door gets no group of elements, and the panel is not asked', $withNone === [] );

// Nothing is written, nothing is logged
$fnFind( $fnApp, 'brot' );
$fnTree = static function( array &$app ): string {
	$hash = [];
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ninoSandboxDir( $app ). '/private', FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			$hash[$file->getPathname()] = md5_file( $file->getPathname() ). filemtime( $file->getPathname() );
	ksort( $hash );
	return md5( (string) json_encode( $hash ) );
};
$fnLogged = count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) );
$fnBefore = $fnTree( $fnApp );
$fnFind( $fnApp, 'brot' );
$fnFind( $fnApp, 'manynadel' );
check( 'a search writes nothing: not a file of the project, not a line of the log', $fnTree( $fnApp ) === $fnBefore && count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) ) === $fnLogged && $fnLogged > 0 );


ninoDone( $appData );

/** A type the editors delete is on the list of what was removed - with no element named - in config.php, once, and that list is what a module that puts a type in place when it is missing reads */
function pinTypeDeleteIsRemembered( array &$appData ): void {

	$removed = static fn(): array => (array) ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )[\Nino\Elements::REMOVED] ?? [] );

	check( 'the deleted type is on the list of what was removed, with no element named', ( $removed()['deletable'] ?? null ) === [] );
	check( '...and what was removed of another type stays', ( static function() use ( &$appData, $removed ): bool {
		\Nino\Elements::insertElementType( $appData, '/memorable', [ 'title' => [ 'type' => 'string' ] ] );
		\Nino\Filesystem::mutate( $appData, '/config.php', static function( mixed $config ): array { $config = is_array( $config ) === true ? $config : []; $config[\Nino\Elements::REMOVED]['other'] = [ 'one' ]; return $config; }, [] );
		ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'memorable', 'confirm' => 'memorable' ] );
		return ( $removed()['other'] ?? null ) === [ 'one' ] && ( $removed()['memorable'] ?? null ) === [] && ( $removed()['deletable'] ?? null ) === [];
	} )() );
	check( 'a refused deletion leaves no mark', ( static function() use ( &$appData, $removed ): bool {
		ninoCall( $appData, [ \Nino\Modules\Elements\Types::class, 'apiDelete' ], [ 'uri' => 'refholder', 'confirm' => 'wrong' ] );
		return isset( $removed()['refholder'] ) === false;
	} )() );
}
