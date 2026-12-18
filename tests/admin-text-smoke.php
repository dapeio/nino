<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-text-smoke.php	Dependency-free smoke test for the Text and Images panels of the
 *											workbench: the image slot definitions, the text key schema, a key's
 *											format and limit, the closed vocabulary of the words that name a part
 *											of a key, the scanners for missing keys and for hardcoded images, where
 *											a slot is used, and the Dashboard tiles that count them. Runs against
 *											an isolated sandbox directory, never touches the real project data.
 *
 *	Usage: php tests/admin-text-smoke.php
 */

// The one feature of the run is the test feature of the kernel, which the scans read the components of
define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/kit' );

require __DIR__. '/harness.php';
require __DIR__. '/fixtures/faultfs.php';
require __DIR__. '/fixtures/keysworld.php';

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

$appData = ninoSandbox( 'admin-text' );
$sandbox = ninoSandboxDir( $appData );

$appData['/nino/dir']		= '';

// A set-up project with one developer account, logged in - the shell serves
// the workbench, every panel action runs against this session
ninoUser( $appData, 'dev@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- Dev\Images -----------------------------------------------------------

echo "Images - image slot definitions (label/width/height only)\n";

// Three active languages: the Dashboard's legal notices follow each one
callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ],
	'/nino/locales/native' 		=> 'de_DE',
] ] );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/hero', 'label' => 'Hero', 'width' => '1200', 'height' => '600' ] );
check( 'apiCreate creates a slot', $status === 200 );
check( 'the slot starts with no filename', array_key_exists( 'filename', $appData['/nino/html/images']['/home/hero'] ) === true && $appData['/nino/html/images']['/home/hero']['filename'] === null );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => 'not valid', 'label' => 'x', 'width' => '10', 'height' => '10' ] );
check( 'apiCreate rejects an invalid uri', $status === 400 );

/*	A slot is made with a size: it is the canvas every upload is cut to. A width or a height
	under 1 was raised to 1 and made a slot of one pixel - the scan proposes slots with no size
	to propose - and is refused now, at the field that has none	*/
$noSizes = [ 'a width of 0' => [ [ 'width' => '0', 'height' => '100' ], 'width' ], 'a height of 0' => [ [ 'width' => '100', 'height' => '0' ], 'height' ],
	'both blank' => [ [ 'width' => '', 'height' => '' ], 'width' ], 'a negative width' => [ [ 'width' => '-5', 'height' => '10' ], 'width' ],
	'a height that is no number' => [ [ 'width' => '100', 'height' => 'tall' ], 'height' ], 'no size at all' => [ [], 'width' ] ];
foreach( $noSizes as $noSize => [ $size, $field ] ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/nosize', 'label' => 'No size' ] + $size );
	check( 'apiCreate refuses '. $noSize. ' with 400 and the code invalid_value on the field '. $field. ', and makes nothing',
		$status === 400 && ( $body['code'] ?? '' ) === 'invalid_value' && ( $body['field'] ?? '' ) === $field && isset( $appData['/nino/html/images']['/home/nosize'] ) === false );
}

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/hero', 'label' => 'x', 'width' => '10', 'height' => '10' ] );
check( 'apiCreate rejects a uri that already exists', $status === 409 );

/*	A slot's width and height are the exact canvas \Nino\Images::process()
	renders onto, and the kernel holds no more than MAX_SOURCE_PIXELS of one
	picture in memory. Saved above that the slot cannot be filled by anything:
	measured against the old panel, apiCreate took 20000x20000 with a 200 and
	the upload meant to fill it came back "invalid or oversized image" - which
	sends the person looking at their photograph instead of at the size they
	typed.	*/
[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/wall', 'label' => 'Wall', 'width' => '20000', 'height' => '20000' ] );
check( 'apiCreate refuses a slot no upload could ever fill, with a reason', $status === 400 && ( $body['error'] ?? '' ) !== '' );
check( '...and stores nothing of it', isset( $appData['/nino/html/images']['/home/wall'] ) === false );

// The cap is the kernel's own budget, so the largest slot it can still
// render has to go through - one pixel more is where it stops
$edge = (int) floor( sqrt( \Nino\Images::MAX_SOURCE_PIXELS ) );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/large', 'label' => 'Large', 'width' => (string) $edge, 'height' => (string) $edge ] );
check( 'the largest slot the kernel can still render is accepted', $status === 200 && ( $appData['/nino/html/images']['/home/large']['width'] ?? 0 ) === $edge );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/large', 'label' => 'Large', 'width' => (string) \Nino\Images::MAX_SOURCE_PIXELS, 'height' => '2' ] );
check( 'apiSave refuses to grow an existing slot past the same budget, with the code of it, the size in million pixels and the field the size is in', $status === 400 && ( $body['code'] ?? null ) === 'slots_size_large' && ( $body['params'] ?? null ) === [ 20.0 ] && ( $body['field'] ?? null ) === 'width' );
check( '...and leaves the size it had', ( $appData['/nino/html/images']['/home/large']['width'] ?? 0 ) === $edge );

callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/home/large' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
check( 'apiList succeeds', $status === 200 );
check( 'apiList finds the new slot', in_array( '/home/hero', array_column( $body['slots'], 'uri' ), true ) === true );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero neu', 'width' => '0', 'height' => '400' ] );
check( 'apiSave refuses a width under 1 as it refuses it on a new slot, at the field, and leaves the size the slot had',
	$status === 400 && ( $body['code'] ?? '' ) === 'invalid_value' && ( $body['field'] ?? '' ) === 'width' && ( $appData['/nino/html/images']['/home/hero']['width'] ?? 0 ) === 1200 && ( $appData['/nino/html/images']['/home/hero']['height'] ?? 0 ) === 600 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero neu', 'width' => '800' ] );
check( '...and a height that is missing, at its field', $status === 400 && ( $body['field'] ?? '' ) === 'height' && ( $appData['/nino/html/images']['/home/hero']['height'] ?? 0 ) === 600 );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero neu', 'width' => '800', 'height' => '400' ] );
check( 'apiSave edits an existing slot', $status === 200 );
check( 'the slot metadata actually changed', $appData['/nino/html/images']['/home/hero']['label'] === 'Hero neu' && $appData['/nino/html/images']['/home/hero']['width'] === 800 );

\Nino\Images::setSlotFilename( $appData, '/home/hero', 'elements/home/hero.800x400.jpg' );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero neu 2', 'width' => '800', 'height' => '400' ] );
check( 'apiSave never touches an existing filename', $appData['/nino/html/images']['/home/hero']['filename'] === 'elements/home/hero.800x400.jpg'
	&& ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images']['/home/hero']['filename'] ?? null ) === 'elements/home/hero.800x400.jpg' );

// The alt texts live on the slot and are the Images panel's: saving the slot's label and size keeps them
\Nino\Images::setSlotAlt( $appData, '/home/hero', [ 'de_DE' => 'Ein Bild' ] );
callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero neu 2', 'width' => '800', 'height' => '400' ] );
check( 'apiSave keeps the slot\'s alt texts', ( $appData['/nino/html/images']['/home/hero']['alt'] ?? null ) === [ 'de_DE' => 'Ein Bild' ]
	&& ( ( include \Nino\Filesystem::path( $appData, '/config.php' ) )['/nino/html/images']['/home/hero']['alt'] ?? null ) === [ 'de_DE' => 'Ein Bild' ] );
\Nino\Images::setSlotAlt( $appData, '/home/hero', [ 'de_DE' => '' ] );

/*	A slot is written alone, not the whole key from the copy this request
	booted with. Another request - the Images panel - saves an alt text and a
	new file after this one booted: $appData still has the slot as it was, and
	the old code wrote that copy over config.php, so the alt text and the file
	were gone again and the slot was filled by a file nobody referenced. Here
	the other request is played by a write straight to config.php, which
	leaves $appData as it booted	*/
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array {
	$config['/nino/html/images']['/home/hero']['alt'] = [ 'de_DE' => 'Gespeichert dazwischen' ];
	$config['/nino/html/images']['/home/hero']['filename'] = 'home/hero.other.jpg';
	$config['/nino/html/images']['/home/other'] = [ 'label' => 'Added meanwhile', 'width' => 10, 'height' => 10, 'filename' => null ];
	return $config;
} );
check( 'the other request left this one\'s copy as it booted', isset( $appData['/nino/html/images']['/home/hero']['alt'] ) === false && isset( $appData['/nino/html/images']['/home/other'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/hero', 'label' => 'Hero raced', 'width' => '800', 'height' => '400' ] );
$racedSlot = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images'];
check( 'apiSave changes the three fields and nothing else: the alt text, the file and a slot saved since boot survive', $status === 200 && ( $racedSlot['/home/hero']['label'] ?? null ) === 'Hero raced'
	&& ( $racedSlot['/home/hero']['alt'] ?? null ) === [ 'de_DE' => 'Gespeichert dazwischen' ] && ( $racedSlot['/home/hero']['filename'] ?? null ) === 'home/hero.other.jpg' && isset( $racedSlot['/home/other'] ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/created', 'label' => 'Created', 'width' => '10', 'height' => '10' ] );
check( 'apiCreate adds its slot alone: the one saved since boot is still there, and the new one has no file', $status === 200
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images']['/home/other'] ) === true && array_key_exists( 'filename', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images']['/home/created'] ?? [] ) === true );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array {
	$config['/nino/html/images']['/home/late'] = [ 'label' => 'Late', 'width' => 10, 'height' => 10, 'filename' => null ];
	return $config;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/late', 'label' => 'Late again', 'width' => '10', 'height' => '10' ] );
check( 'apiCreate does not replace a slot another request created since boot: 409', $status === 409 && ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images']['/home/late']['label'] ?? null ) === 'Late' );
callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/home/created' ] );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array {
	unset( $config['/nino/html/images']['/home/other'], $config['/nino/html/images']['/home/late'] );
	$config['/nino/html/images']['/home/hero']['filename'] = 'elements/home/hero.800x400.jpg';
	unset( $config['/nino/html/images']['/home/hero']['alt'] );
	return $config;
} );
unset( $appData['/nino/html/images']['/home/other'], $appData['/nino/html/images']['/home/late'], $appData['/nino/html/images']['/home/hero']['alt'] );
$appData['/nino/html/images']['/home/hero']['filename'] = 'elements/home/hero.800x400.jpg';
$appData['/nino/html/images']['/home/hero']['label'] = 'Hero neu 2';

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/does/not/exist', 'label' => 'x', 'width' => '10', 'height' => '10' ] );
check( 'apiSave 404s for an unknown slot', $status === 404 );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/does/not/exist' ] );
check( 'apiDelete 404s for an unknown slot', $status === 404 );

/*	Deleting a slot deletes its uploaded file with it, and the order of those
	two is the whole of it. The file used to go first: a write that does not
	happen - a config.php that cannot be locked, a disk with nothing left -
	then left the slot standing in config.php pointing at a file that is gone,
	the public page rendering a broken <img>, and the panel with nothing to
	re-upload over. Measured against the old code with the sidecar lock of
	config.php made impossible to open: apiDelete answered 200, the file was
	gone, the slot was still in config.php, and the retry 404'd because the
	only copy that had lost it was the one in memory.	*/
\Nino\Filesystem::putFileContent( $appData, '/images/home/hero.800x400.jpg', 'stand-in for the uploaded bytes' );
$heroFile = \Nino\Filesystem::path( $appData, '/images' ). '/home/hero.800x400.jpg';
check( 'the slot has a file to lose', is_file( $heroFile ) === true
	&& $appData['/nino/html/images']['/home/hero']['filename'] === 'elements/home/hero.800x400.jpg' );
\Nino\Images::setSlotFilename( $appData, '/home/hero', 'home/hero.800x400.jpg' );

// A directory where config.php's sidecar lock file goes: lockFile() cannot
// open it, so writeContentData() refuses to write - the same answer a
// read-only or full disk gives, without needing either
$configLock = $sandbox. '/private/data/.locks/'. sha1( '/config.php' ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $configLock );
@mkdir( $configLock );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/home/hero' ] );
check( 'a delete that could not be persisted says so rather than reporting success', $status === 500 );
check( '...and leaves the uploaded file exactly where it was', is_file( $heroFile ) === true );
check( '...and leaves the slot itself, so the delete can simply be repeated', isset( $appData['/nino/html/images']['/home/hero'] ) === true
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images']['/home/hero'] ) === true );

@rmdir( $configLock );
unset( $appData['./nino/filesystem/locks'], $appData['./nino/filesystem/cache'] );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/home/hero' ] );
check( 'apiDelete succeeds', $status === 200 );
check( 'the slot is gone from appData', isset( $appData['/nino/html/images']['/home/hero'] ) === false );
$imagesAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images'] ?? [];
check( 'the slot is gone from config.php too', isset( $imagesAfterDelete['/home/hero'] ) === false );
check( '...and now that the record is persisted, the file went with it', is_file( $heroFile ) === false );

echo "\n";

// --- the Image Slots tab: who may call its five actions, and a save with nothing changed -----------------------------

/*	The tab is the directory of the slots with the record of one slot over it: it calls the five actions of \Nino\Modules\Images\Slots and no other,
	and what stands in front of them is the dispatch of the workbench (a session, the token the csrf guard has checked) and guardPerm() (the right
	/_admin/slots/manage). Each action is called through Admin::handlePost(), as the page calls it: with no session, with a token the csrf guard
	refused, with an account that holds the right of the Images panel and not this one, and with the right	*/
echo "Image Slots - who may call the five actions, and a save with nothing changed\n";

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/home/keep', 'label' => 'Keep', 'width' => '100', 'height' => '50' ] );
check( 'a slot to ask about is made', $status === 200 );

$slotsFile = \Nino\Filesystem::path( $appData, '/config.php' );
$slotsBytes = static fn(): string => (string) file_get_contents( $slotsFile );
$kept = $slotsBytes();

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/keep', 'label' => 'Keep', 'width' => '100', 'height' => '50' ] );
check( 'a slot saved with the values it has leaves config.php byte for byte as it was', $status === 200 && $slotsBytes() === $kept );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiSave', [ 'uri' => '/home/keep', 'label' => '  Keep ', 'width' => 100, 'height' => ' 50' ] );
check( '...whether the sizes are numbers or texts and the label has spaces around it: they are trimmed and read as numbers before they are stored', $status === 200 && $slotsBytes() === $kept );

$slotActions = [
	'slots/list'		=> [],
	'slots/save'		=> [ 'uri' => '/home/keep', 'label' => 'Changed', 'width' => '101', 'height' => '51' ],
	'slots/create'	=> [ 'uri' => '/home/made', 'label' => 'Made', 'width' => '10', 'height' => '10' ],
	'slots/delete'	=> [ 'uri' => '/home/keep' ],
	'slots/scan'		=> [],
];
// The slots as the file and the request hold them: the account that is made for the test is written to config.php as well, so the file is not compared whole here
$slotsHeld = static fn(): array => [ serialize( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/images'] ), serialize( $appData['/nino/html/images'] ) ];
$held = $slotsHeld();
$answers = [ 'session' => [], 'token' => [], 'right' => [] ];

\Nino\Auth::logoutUser( $appData );

foreach( $slotActions as $action => $data ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	$answers['session'][$action] = [ $status, $body['code'] ?? '', $slotsHeld() === $held ];
}

ninoUser( $appData, 'slotsright@example.com', [ \Nino\Modules\Images\Admin::MANAGE_PERM ] );

foreach( $slotActions as $action => $data ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	$answers['right'][$action] = [ $status, $body['error'] ?? '', $slotsHeld() === $held ];
}

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

foreach( $slotActions as $action => $data ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action, 403 );
	$answers['token'][$action] = [ $status, $body['code'] ?? '', $slotsHeld() === $held ];
}

\Nino\Auth::deleteUser( $appData, 'slotsright@example.com' );

check( 'with no session every one of the five actions is a 401 with the code "session", and nothing is read or written', array_map( static fn( array $answer ): array => [ $answer[0], $answer[1], $answer[2] ], $answers['session'] ) === array_fill_keys( array_keys( $slotActions ), [ 401, 'session', true ] ) );
check( '...with the right of the Images panel and not the right to manage the slots every one is a 403, "not allowed", and nothing is read or written', $answers['right'] === array_fill_keys( array_keys( $slotActions ), [ 403, 'not allowed', true ] ) );
check( '...with a token the csrf guard refused every one is a 403 and is not looked at', $answers['token'] === array_fill_keys( array_keys( $slotActions ), [ 403, '', true ] ) );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'slots/list' );
check( 'with the right the list answers its slots, each with whether it has an image and where it is used - no more than the tab shows', $status === 200 && array_column( $body['slots'], 'uri' ) === array_keys( $appData['/nino/html/images'] ) && array_keys( $body['slots'][0] ) === [ 'uri', 'label', 'width', 'height', 'hasImage', 'usage' ] );
[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'slots/scan' );
check( '...the scan its findings, and writes nothing', $status === 200 && isset( $body['missing'] ) === true && $slotsHeld() === $held );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $slotActions['slots/create'], 'slots/create' );
check( '...a create makes the slot, a save changes it, a delete takes it away', $status === 200 && ( $appData['/nino/html/images']['/home/made']['label'] ?? '' ) === 'Made'
	&& ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $slotActions['slots/save'], 'slots/save' )[0] === 200 && ( $appData['/nino/html/images']['/home/keep']['width'] ?? 0 ) === 101
	&& ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $slotActions['slots/delete'], 'slots/delete' )[0] === 200 && isset( $appData['/nino/html/images']['/home/keep'] ) === false );
callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/home/made' ] );

echo "\n";


// --- Dev\Text ---------------------------------------------------------------

echo "Text - text key schema (existence, global/per-locale, blacklist)\n";

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-home/welcome/subtitle', 'global' => false, 'value' => 'Start' ] );
check( 'apiCreate creates a per-locale key', $status === 200 );

$deDE = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$enUS = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
check( 'the initial value is written into the working language, and every other available language holds the key empty', $deDE['[[/template/page-home/welcome/subtitle]]'] === 'Start' && $enUS['[[/template/page-home/welcome/subtitle]]'] === ''
	&& \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] )['[[/template/page-home/welcome/subtitle]]'] === '' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/company/general/tagline', 'global' => true, 'value' => 'Immer' ] );
check( 'apiCreate creates a global key', $status === 200 );

$global = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'the initial value is written into global.php, not any locale file', $global['[[/project/company/general/tagline]]'] === 'Immer' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => 'not-a-valid-key', 'global' => true, 'value' => 'x' ] );
check( 'apiCreate rejects an invalid key', $status === 400 );

// The server decides what a key made by hand looks like - /<namespace>/<category>/<part>/<name>,
// whatever the form sent - and says so in a sentence that names the shape
$textBefore = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
foreach( [ '/foo/bar', '/template/page-home/title', '/_nino/webpage/x/title', '/_admin/x/y/z', '/Template/x/y/z', '/template/page_home/x/y', '/project/a/b/c/d' ] as $badKey ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $badKey, 'global' => true, 'value' => 'x' ] );
	check( "apiCreate refuses $badKey with the code and the field", $status === 400 && ( $body['code'] ?? '' ) === 'keys_invalid' && ( $body['params'] ?? [] ) === [ $badKey ] && ( $body['field'] ?? '' ) === 'key' );
}
check( '...and writes nothing for any of them', \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] ) === $textBefore );
foreach( [ 'en_US', 'de_DE' ] as $grammarLocale )
	check( "$grammarLocale: the sentence of the refusal names the form", str_contains( (string) ( include __DIR__. '/../_admin/Nino/Modules/Text/text/'. $grammarLocale. '.php' )['[[/_admin/error/keys_invalid]]'], '/<'. ( $grammarLocale === 'en_US' ? 'namespace' : 'namensraum' ). '>/<'. ( $grammarLocale === 'en_US' ? 'category' : 'kategorie' ). '>/<'. ( $grammarLocale === 'en_US' ? 'part' : 'teil' ). '>/<name>' ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/catalog/list/title', 'global' => false, 'value' => 'Katalog' ] );
check( 'a key that follows the grammar is created', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/catalog/list/title]]'] ?? null ) === 'Katalog' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/catalog/list/title' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/company/general/tagline', 'global' => true, 'value' => 'x' ] );
check( 'apiCreate rejects a key that already exists', $status === 409 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
check( 'apiList succeeds', $status === 200 );
$subtitleEntry = null;
foreach( $body['keys'] as $entry ) if( $entry['key'] === '/template/page-home/welcome/subtitle' ) $subtitleEntry = $entry;
check( 'apiList finds the new per-locale key, not blacklisted by default', $subtitleEntry !== null && $subtitleEntry['global'] === false && $subtitleEntry['blacklisted'] === false );

// What the form that creates or renames a key offers to choose from, per namespace
$templatesDir = $sandbox. '/private/templates';
$madeTemplatesDir = is_dir( $templatesDir ) === false && mkdir( $templatesDir, 0777, true );
foreach( [ 'page-extra', 'frame-header', 'page-Foo', 'page-legal.de_DE' ] as $categoryFile )
	file_put_contents( $templatesDir. '/'. $categoryFile. '.tpl', '' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/shop/list/title', 'global' => false, 'value' => 'Shop' ] );
$appData['./nino/features/all'] = [ 'sample' => [ 'key' => 'sample', 'dir' => $sandbox. '/sample-feature', 'name' => 'Sample' ], 'shop' => [ 'key' => 'shop', 'dir' => $sandbox. '/shop-feature', 'name' => 'Shop' ] ];
[ , $listBody ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
unset( $appData['./nino/features/all'] );
check( 'apiList names the working language of the session, which the tab opens in', ( $listBody['selectedLocale'] ?? '' ) === \Nino\Admin\Admin::contentLocale( $appData ) );
\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', 'en_US' );
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'de_DE' );
[ , $workingBody ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
[ , $textBody ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
\Nino\Runtime::unsetSessionValue( $appData, './admin/content-locale' );
\Nino\Runtime::unsetSessionValue( $appData, './admin/locale' );
check( '...and both tabs open on the one a select chose, whatever language the workbench speaks', ( $workingBody['selectedLocale'] ?? '' ) === 'en_US' && ( $textBody['selectedLocale'] ?? '' ) === 'en_US' );
check( 'apiList offers /template the templates directly in templates/ whose name is a category, and "common" first',
	array_slice( $listBody['categories']['template'] ?? [], 0, 1 ) === [ 'common' ] && array_intersect( [ 'frame-header', 'page-extra' ], $listBody['categories']['template'] ?? [] ) === [ 'frame-header', 'page-extra' ] );
check( '...none whose name is no word of a key', in_array( 'page-Foo', $listBody['categories']['template'] ?? [], true ) === false && in_array( 'page-legal.de_DE', $listBody['categories']['template'] ?? [], true ) === false );
check( '/module is the kernel\'s modules, by their directory in lower case', in_array( 'form', $listBody['categories']['module'] ?? [], true ) === true && in_array( 'maintenance', $listBody['categories']['module'] ?? [], true ) === true
	&& in_array( 'Form', $listBody['categories']['module'] ?? [], true ) === false && in_array( 'modules.php', $listBody['categories']['module'] ?? [], true ) === false );
check( '/project is company, website and mail, then the categories keys already use', array_slice( $listBody['categories']['project'] ?? [], 0, 3 ) === [ 'company', 'website', 'mail' ] && in_array( 'shop', $listBody['categories']['project'] ?? [], true ) === true );
check( '/feature is the features that are installed, by their key', ( $listBody['categories']['feature'] ?? null ) === [ 'sample', 'shop' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/shop/list/title' ] );
foreach( [ 'page-extra', 'frame-header', 'page-Foo', 'page-legal.de_DE' ] as $categoryFile )
	unlink( $templatesDir. '/'. $categoryFile. '.tpl' );
if( $madeTemplatesDir === true )
	rmdir( $templatesDir );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/subtitle', 'global' => true, 'blacklisted' => false ] );
check( 'apiSave converts a per-locale key to global', $status === 200 );

$deDEAfter = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$globalAfter = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'converting to global removes it from every locale file', isset( $deDEAfter['[[/template/page-home/welcome/subtitle]]'] ) === false );
check( 'converting to global migrates the value instead of discarding it', $globalAfter['[[/template/page-home/welcome/subtitle]]'] === 'Start' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/subtitle', 'global' => false, 'blacklisted' => true ] );
check( 'apiSave converts back to per-locale and blacklists it in the same call', $status === 200 );

$deDEAfter2 = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$globalAfter2 = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
$blacklist = \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] );
check( 'converting back to per-locale migrates the value into every locale', $deDEAfter2['[[/template/page-home/welcome/subtitle]]'] === 'Start' );
check( 'converting back to per-locale removes it from global.php', isset( $globalAfter2['[[/template/page-home/welcome/subtitle]]'] ) === false );
check( 'the key is now blacklisted', in_array( '/template/page-home/welcome/subtitle', $blacklist, true ) === true );

/*	Per-locale -> global keeps the native locale's value and, says apiSave()'s
	docblock, falls back to the first non-empty one. '??' only steps aside for
	a null, and a locale file carrying the key with an empty string is not
	null (see \Nino\Text::entries()) - so a key nobody has written in the
	project's own language yet, which is what a fresh translation looks like
	until somebody gets to it, converted to global as '' and took the one
	language that did have text with it.	*/
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-home/welcome/claim', 'global' => false, 'value' => '' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/claim', 'locale' => 'en_US', 'value' => 'Nothing but the truth' ],
] ] );

$claimLocales = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'the native locale carries the key with an empty value, which is not the same as not carrying it',
	array_key_exists( '[[/template/page-home/welcome/claim]]', $claimLocales ) === true && $claimLocales['[[/template/page-home/welcome/claim]]'] === '' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/claim', 'global' => true, 'blacklisted' => false ] );
check( 'an empty native value falls back to the first locale that has one, as the docblock says', $status === 200
	&& ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/template/page-home/welcome/claim]]'] ?? null ) === 'Nothing but the truth' );

callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/claim', 'global' => false, 'blacklisted' => false ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/claim', 'locale' => 'de_DE', 'value' => 'Nichts als die Wahrheit' ],
] ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/claim', 'global' => true, 'blacklisted' => false ] );
check( '...while a native locale that does have a value still wins over every other one',
	( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/template/page-home/welcome/claim]]'] ?? null ) === 'Nichts als die Wahrheit' );

// Empty in every language is the one case where '' really is the value: the
// key still exists, and converting it must not invent text for it
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/claim', 'global' => false, 'blacklisted' => false ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => array_map(
	static fn( string $locale ): array => [ 'key' => '/template/page-home/welcome/claim', 'locale' => $locale, 'value' => '' ],
	\Nino\Locales::getAvailableLocales( $appData )
) ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-home/welcome/claim', 'global' => true, 'blacklisted' => false ] );
$claimEmpty = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'a key that is empty everywhere converts to an empty global value, not to no key at all',
	array_key_exists( '[[/template/page-home/welcome/claim]]', $claimEmpty ) === true && $claimEmpty['[[/template/page-home/welcome/claim]]'] === '' );

callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-home/welcome/claim' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/does/not/exist', 'global' => true, 'blacklisted' => false ] );
check( 'apiSave 404s for an unknown key', $status === 404 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Immer und ewig' ],
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'Neuer Start' ],
] ] );
check( 'apiSaveBatch succeeds', $status === 200 );
check( 'apiSaveBatch saves a global value', $body['results']['/project/company/general/tagline']['ok'] === true );
check( 'apiSaveBatch saves a blacklisted key\'s value too - blacklist only hides it from _editor', $body['results']['/template/page-home/welcome/subtitle']['ok'] === true );

$globalAfterBatch = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
$deDEAfterBatch 	= \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'the global value actually landed in global.php', $globalAfterBatch['[[/project/company/general/tagline]]'] === 'Immer und ewig' );
check( 'the per-locale value actually landed in the right locale file', $deDEAfterBatch['[[/template/page-home/welcome/subtitle]]'] === 'Neuer Start' );

// A save that carries the text its editor read does not write over a text another tab wrote since: that key is turned down as changed and
// stays as the other tab left it, the keys beside it are written, and the same save with 'force' writes it over once
$deBefore = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'Mein Stand', 'was' => 'Der Text, den dieser Tab gelesen hat' ],
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Zusammen geschrieben', 'was' => 'Immer und ewig' ],
] ] );
$globalNow = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'a key whose stored text is not the text its editor read is turned down as changed and keeps what is stored, a key beside it whose text is as it was read is written', $status === 200
	&& ( $body['results']['/template/page-home/welcome/subtitle']['ok'] ?? null ) === false && ( $body['results']['/template/page-home/welcome/subtitle']['error'] ?? null ) === 'changed'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) === $deBefore && ( $body['results']['/project/company/general/tagline']['ok'] ?? null ) === true && $globalNow['[[/project/company/general/tagline]]'] === 'Zusammen geschrieben' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'Mein Stand', 'was' => 'Der Text, den dieser Tab gelesen hat', 'force' => true ],
] ] );
check( '...and the same item forced is written over what is there', ( $body['results']['/template/page-home/welcome/subtitle']['ok'] ?? null ) === true && \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/template/page-home/welcome/subtitle]]'] === 'Mein Stand' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Dritter Stand', 'was' => 'Nicht mehr der Stand' ],
] ] );
check( 'the Text panel asks the same: a text read as something other than what is stored is not written', ( $body['results']['/project/company/general/tagline']['error'] ?? null ) === 'changed'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/company/general/tagline]]'] === 'Zusammen geschrieben' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Dritter Stand', 'was' => 'Zusammen geschrieben' ],
] ] );
check( '...and one read as what is stored is', ( $body['results']['/project/company/general/tagline']['ok'] ?? null ) === true && \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/company/general/tagline]]'] === 'Dritter Stand' );

// An entry whose stamp is no text, or whose force is no bool, is a faulty entry: refused by its code - no error of the server - and written as little as
// the others that are sent with it; an empty stamp is a stamp, "there was none", and holds the key to that
$deFile = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
foreach( [ [ 'a' ], [ 'a' => 1 ], 7, null ] as $faulty ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'X', 'was' => $faulty ] ] ] );
	if( $status !== 200 || ( $body['results']['/template/page-home/welcome/subtitle']['code'] ?? '' ) !== 'text_invalid' || \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) !== $deFile )
		break;
	$faulty = '__ok__';
}
check( 'a stamp that is an array, an object, a number or null is refused by its code, with no 500, and nothing is written', $faulty === '__ok__' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'X', 'was' => 'Mein Stand', 'force' => 'yes' ], [ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Zugleich', 'was' => 'Dritter Stand' ] ] ] );
check( 'a force that is no bool is refused the same way, and the entry beside it is written', ( $body['results']['/template/page-home/welcome/subtitle']['code'] ?? '' ) === 'text_invalid' && ( $body['results']['/project/company/general/tagline']['ok'] ?? null ) === true
	&& \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) === $deFile );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'Y', 'was' => '' ] ] ] );
check( 'an empty stamp holds a key with a text to "there was none": it is changed', ( $body['results']['/template/page-home/welcome/subtitle']['error'] ?? '' ) === 'changed' && \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) === $deFile );
// One key in two languages, one of the two stamps stale: the key says changed, the language that was as it was read is written
$enNow = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$enStored = (string) ( $enNow['[[/template/page-home/welcome/subtitle]]'] ?? '' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'en_US', 'value' => 'EN neu', 'was' => $enStored ],
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'de_DE', 'value' => 'DE neu', 'was' => 'veraltet' ],
] ] );
check( 'one key in two languages, one of them read as something else: the key says changed, that language is not written and the other is', ( $body['results']['/template/page-home/welcome/subtitle']['error'] ?? '' ) === 'changed'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) === $deFile && ( \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[[/template/page-home/welcome/subtitle]]'] ?? null ) === 'EN neu' );

// html is auto-detected from a key's *current* value (see _entries()) - create one
// that already holds a whitelisted tag, so this save actually exercises sanitizeHtml()
// rather than the plain strip_tags() path a fresh/plain-text key would get
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/company/general/note', 'global' => true, 'value' => '<strong>Wichtig</strong>' ] );
check( 'apiCreate creates the html-flagged fixture key', $status === 200 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/note', 'locale' => '*', 'value' => '<script>alert(1)</script><strong>Wichtig</strong><em>auch</em><code>x()</code>' ],
] ] );
check( 'apiSaveBatch sanitizes html and preserves inline code', $body['results']['/project/company/general/note']['value'] === '<strong>Wichtig</strong><em>auch</em><code>x()</code>' );

// An unbalanced closing tag is what pasting from a web page looks like, and
// the sanitizer parsed the value inside a <div> of its own - so the first
// stray </div> closed that wrapper and everything after it was read as
// standing outside the value and dropped, silently, on save
check( 'a stray closing div does not cut the rest of the value off',
	\Nino\Html::sanitizeHtml( 'pasted <strong>one</strong></div> and the rest' ) === 'pasted <strong>one</strong> and the rest' );
check( '...wherever it stands', \Nino\Html::sanitizeHtml( 'a</div>b <em>c</em>' ) === 'ab <em>c</em>' );
check( 'a balanced block still contributes its text', \Nino\Html::sanitizeHtml( 'before <div>inside</div> after' ) === 'before inside after' );

// A value a developer wrote as something other than a string - an int year,
// a list - used to reach strlen() under strict_types, which is a TypeError,
// which the error handler answers with a 500: the Text panel, the Keys panel
// and the Language panel all stopped opening until somebody found the line
\Nino\Filesystem::putFileContent( $appData, '/text/global.php', \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] ) + [
	'[[/company/founded]]'	=> 2024,
	'[[/project/company/general/list]]'			=> [ 'a', 'b' ],
] );
unset( $appData['./nino/filesystem/cache'] );

$oddEntries = \Nino\Text::entries( $appData, true );
$oddKeys		= array_column( $oddEntries, 'key' );
check( 'a text value that is not a string does not stop the panel opening', in_array( '/company/founded', $oddKeys, true ) === true );
check( '...and a number is shown as the text it stands for', ( $oddEntries[ array_search( '/company/founded', $oddKeys, true ) ]['values']['*'] ?? null ) === '2024' );
check( '...while a value that is no text at all is left out rather than rendered as one', in_array( '/project/company/general/list', $oddKeys, true ) === false );

// A plain-text value is substituted raw by Html::_renderFills(), attribute
// values included ('<meta name="author" content="[[/project/website/general/author]]">'), so
// a stored quote is an attribute break-out that strip_tags() never sees.
// Entities render as the character itself in both contexts, and re-encode to
// themselves on a re-save
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'x" onmouseover="alert(1)' ],
] ] );
check( 'apiSaveBatch entity-encodes quotes in a plain-text value', $body['results']['/project/company/general/tagline']['value'] === 'x&quot; onmouseover=&quot;alert(1)' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'x&quot; onmouseover=&quot;alert(1)' ],
] ] );
check( '...and saving that value again does not escape it a second time', $body['results']['/project/company/general/tagline']['value'] === 'x&quot; onmouseover=&quot;alert(1)' );

// What the field of a text shows is what was typed: a plain text is stored with its quotes and brackets as entities, and the answers
// carry the typed form beside the stored one. Whatever the field shows, saved with the stored text as the one it was read as, leaves
// the file as it was - for every input, in every format, however often
$typedInputs = [ '"', "'", '&', '<', '>', 'a < b', 'Tom <3 Jerry', '&quot;', '&amp;quot;', '[x]', 'ä ö ü ß € 日本語 😀', '<script>alert(1)</script>', '&#91;&#91;/template/common/a/b&#93;&#93;' ];
$typedFile = static fn(): string => (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/de_DE.php' ) );
$typedHeld = static function( string $key ) use ( &$appData ): ?array {
	[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
	return array_column( $listed['keys'], null, 'key' )[$key] ?? null;
};
$typedRounds = [];
$typedShown = [];

foreach( [ 'plain', 'inline', 'lines', 'blocks' ] as $typedFormat )
	foreach( $typedInputs as $typedAt => $typedInput ) {

		$typedKey = '/project/typed/'. $typedFormat. '/in'. $typedAt;

		callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $typedKey, 'global' => false, 'value' => '', 'format' => $typedFormat ] );
		[ $typedStatus, $typedBody ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $typedKey, 'locale' => 'de_DE', 'value' => $typedInput ] ] ] );
		$typedFirst = $typedFile();
		$typedOk = $typedStatus === 200 && ( $typedBody['results'][$typedKey]['ok'] ?? false ) === true;

		for( $typedRound = 1; $typedRound <= 3; $typedRound++ ) {

			$typedEntry = $typedHeld( $typedKey );
			$typedStored = (string) $typedEntry['values']['de_DE'];
			$typedField = $typedEntry['typed']['de_DE'] ?? $typedStored;

			if( $typedRound === 1 )
				$typedShown[$typedFormat][$typedAt] = [ $typedStored, $typedField, isset( $typedEntry['typed'] ) ];

			[ $typedStatus, $typedBody ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $typedKey, 'locale' => 'de_DE', 'value' => $typedField, 'was' => $typedStored ] ] ] );
			$typedOk = $typedOk && $typedStatus === 200 && ( $typedBody['results'][$typedKey]['ok'] ?? false ) === true && $typedFile() === $typedFirst
				&& ( $typedBody['results'][$typedKey]['value'] ?? null ) === $typedStored;
		}

		$typedRounds[$typedFormat][$typedAt] = $typedOk;
	}

foreach( $typedRounds as $typedFormat => $typedResults )
	check( 'the format '. $typedFormat. ': what the field shows, saved with the stored text as the one it was read as, is no conflict and leaves the language file byte for byte as the first save wrote it - three rounds, '. count( $typedInputs ). ' inputs', in_array( false, $typedResults, true ) === false );

check( 'a plain text typed as Sag "Hallo" & it\'s [x] is stored with its entities and listed in both forms: values stored, typed as it was typed',
	( static function() use ( $typedHeld, &$appData ): bool {
		callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/typed/shown/one', 'global' => false, 'value' => '' ] );
		callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/project/typed/shown/one', 'locale' => 'de_DE', 'value' => 'Sag "Hallo" & it\'s [x]' ] ] ] );
		$entry = $typedHeld( '/project/typed/shown/one' );
		return $entry['values']['de_DE'] === 'Sag &quot;Hallo&quot; & it&#039;s &#91;x&#93;' && $entry['typed'] === [ 'de_DE' => 'Sag "Hallo" & it\'s [x]' ];
	} )() );
check( '...a text that holds nothing a person typed differently has no typed form in the list', $typedShown['plain'][2][2] === false && $typedShown['plain'][2][1] === '&' );
check( '...every format but plain is shown as it is stored', array_reduce( [ 'inline', 'lines', 'blocks' ], static fn( bool $all, string $f ): bool => $all && array_reduce( $typedShown[$f], static fn( bool $one, array $row ): bool => $one && $row[2] === false && $row[0] === $row[1], true ), true ) );
check( '...the typed form of the table: " \' [x] and a lone & are shown as typed', $typedShown['plain'][0][1] === '"' && $typedShown['plain'][1][1] === "'" && $typedShown['plain'][9][1] === '[x]' && $typedShown['plain'][10][1] === 'ä ö ü ß € 日本語 😀' );
check( '...a text with a < that opens no tag is kept as typed, a literal &quot; is shown as the quote it stands for (both store the same), and a literal &amp;quot; is shown as it stands', $typedShown['plain'][6][1] === 'Tom <3 Jerry' && $typedShown['plain'][7][1] === '"' && $typedShown['plain'][8][1] === '&amp;quot;' );
check( '...the counterexample, two entities of a bracket around a fill, is shown as it is stored (it would be a live fill if decoded)', $typedShown['plain'][12] === [ '&#91;&#91;/template/common/a/b&#93;&#93;', '&#91;&#91;/template/common/a/b&#93;&#93;', false ] );

callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/typed/panel/one', 'global' => false, 'value' => '' ] );
[ , $typedBody ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/project/typed/panel/one', 'locale' => 'de_DE', 'value' => 'Er sagt "ja"' ] ] ] );
[ , $typedListed ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$typedPanel = array_column( $typedListed['keys'], null, 'key' )['/project/typed/panel/one'] ?? [];
check( 'the Text panel answers the same two forms: text/savebatch says the value stored, the value typed, whether the language has none and what it may hold, text/keys the stored ones as values and the typed ones as typed',
	( $typedBody['results']['/project/typed/panel/one'] ?? [] ) === [ 'ok' => true, 'value' => 'Er sagt &quot;ja&quot;', 'typed' => 'Er sagt "ja"', 'empty' => false, 'keyLimit' => 172, 'limit' => 172 ] && ( $typedPanel['limits']['de_DE'] ?? 0 ) === 172 && ( $typedPanel['values']['de_DE'] ?? '' ) === 'Er sagt &quot;ja&quot;' && ( $typedPanel['typed'] ?? [] ) === [ 'de_DE' => 'Er sagt "ja"' ] );

// The words of the site: a plain text printed in a page is the stored form, as it was, whatever the field shows
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/typed/site/script', 'global' => true, 'value' => '' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/typed/site/quote', 'global' => true, 'value' => '' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/typed/site/script', 'locale' => '*', 'value' => '<script>alert(1)</script>' ],
	[ 'key' => '/project/typed/site/quote', 'locale' => '*', 'value' => 'Sag "Hallo" & it\'s [x]' ],
] ] );
$typedPage = \Nino\Html::renderHtml( $appData, '<h1>[[/project/typed/site/script]]</h1><p title="[[/project/typed/site/quote]]">[[/project/typed/site/quote]]</p>' );
check( 'a page that prints a plain text holding a script and one holding quotes sends the stored form, and no script of the text',
	$typedPage === '<h1>alert(1)</h1><p title="Sag &quot;Hallo&quot; & it&#039;s &#91;x&#93;">Sag &quot;Hallo&quot; & it&#039;s &#91;x&#93;</p>' && str_contains( $typedPage, '<script' ) === false );

// Saving what the field shows leaves what the page sends as it was
$typedSite = $typedFile();
foreach( [ '/project/typed/site/script', '/project/typed/site/quote' ] as $typedKey ) {
	$typedEntry = $typedHeld( $typedKey );
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $typedKey, 'locale' => '*', 'value' => $typedEntry['typed']['*'] ?? $typedEntry['values']['*'], 'was' => $typedEntry['values']['*'] ] ] ] );
}
check( '...and a save of what the field shows changes neither the file nor the page', $typedFile() === $typedSite && \Nino\Html::renderHtml( $appData, '<h1>[[/project/typed/site/script]]</h1><p title="[[/project/typed/site/quote]]">[[/project/typed/site/quote]]</p>' ) === $typedPage );

// The keys of this block are taken away, with their format
foreach( array_column( \Nino\Text::entries( $appData, true ), 'key' ) as $typedKey )
	if( str_starts_with( $typedKey, '/project/typed/' ) === true )
		callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $typedKey ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/project/company/general/tagline', 'locale' => '*', 'value' => 'Immer und ewig' ],
] ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/does/not/exist', 'locale' => '*', 'value' => 'x' ],
] ] );
check( 'apiSaveBatch reports an unknown key without failing the whole request', $status === 200 && $body['results']['/does/not/exist']['ok'] === false );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-home/welcome/subtitle', 'locale' => 'xx_XX', 'value' => 'x' ],
] ] );
check( 'apiSaveBatch rejects an invalid locale for a per-locale key', $body['results']['/template/page-home/welcome/subtitle']['ok'] === false );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/company/general/tagline', 'newKey' => '/project/company/general/motto' ] );
check( 'apiRename succeeds for a global key', $status === 200 );

$globalAfterRename = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'the old key is gone from global.php', isset( $globalAfterRename['[[/project/company/general/tagline]]'] ) === false );
check( 'the value moved to the new key', $globalAfterRename['[[/project/company/general/motto]]'] === 'Immer und ewig' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/company/general/motto', 'newKey' => 'not-a-valid-key' ] );
check( 'apiRename rejects an invalid new key', $status === 400 );

// Renaming holds the new name to the grammar as well, and leaves a key of the
// system or the workbench where it is - its name is what the code that reads it asks for
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/_nino/webpage/legacy/name]]'] = 'Legacy';
	$global['[[/old/free/form]]'] = 'Frei';
	$global['[[/_admin/legacy/word/name]]'] = 'Wort';
	return $global;
} );
foreach( [ '/foo/bar', '/template/page-home/title', '/_nino/webpage/x/title', '/_admin/x/y/z' ] as $badKey ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/old/free/form', 'newKey' => $badKey ] );
	check( "apiRename refuses $badKey as the new name", $status === 400 && ( $body['code'] ?? '' ) === 'keys_invalid' && ( $body['field'] ?? '' ) === 'newKey' );
}
check( '...and the key is where it was', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/old/free/form]]'] ?? null ) === 'Frei' );
foreach( [ '/_nino/webpage/legacy/name', '/_admin/legacy/word/name' ] as $systemKey ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => $systemKey, 'newKey' => '/project/legacy/page/name' ] );
	check( "apiRename refuses to rename $systemKey, which is not a project's to name", $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && ( $body['params'] ?? [] ) === [ $systemKey ] );
}
check( '...and the value of a system key stays', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/webpage/legacy/name]]'] ?? null ) === 'Legacy' );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/legacy/name', 'global' => true, 'blacklisted' => false ] );
check( 'a key that does not follow the grammar stays saveable - what is there is not touched', $status === 200 );

// A key of the system keeps its name and its shape: it is not deleted, it is not made one text for each language or the other way round,
// and it is not given another format. Hiding it, its limit and its text stay the Text panel's to decide
$systemShape = static fn(): string => serialize( [ \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] ), \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ), \Nino\Filesystem::getFileContent( $appData, '/text/meta.php', [] ), \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ) ] );
$systemHeld = $systemShape();
foreach( [ '/_nino/webpage/legacy/name', '/_admin/legacy/word/name' ] as $systemKey ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $systemKey ] );
	check( "apiDelete refuses $systemKey as apiRename does: 400, keys_system, the key as the parameter, the field key - and writes nothing", $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && ( $body['params'] ?? [] ) === [ $systemKey ] && ( $body['field'] ?? '' ) === 'key' && $systemShape() === $systemHeld );
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $systemKey, 'global' => false, 'blacklisted' => false ] );
	check( "apiSave refuses to make $systemKey one text for each language: 400, keys_system, nothing written", $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && ( $body['params'] ?? [] ) === [ $systemKey ] && $systemShape() === $systemHeld );
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $systemKey, 'global' => true, 'blacklisted' => false, 'format' => 'blocks' ] );
	check( "...and to give $systemKey another format", $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && $systemShape() === $systemHeld );
	[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $systemKey, 'global' => true, 'blacklisted' => false, 'format' => 'plain', 'maxlength' => 80 ] );
	check( "...sending the shape it has passes, with its limit, and the key can be hidden and shown once more", $status === 200 && ( \Nino\Text::meta( $appData )[$systemKey]['maxlength'] ?? null ) === 80
		&& callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $systemKey, 'global' => true, 'blacklisted' => true ] )[0] === 200 && isset( \Nino\Text::blacklist( $appData )[$systemKey] ) === true
		&& callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $systemKey, 'global' => true, 'blacklisted' => false, 'maxlength' => null ] )[0] === 200 && isset( \Nino\Text::blacklist( $appData )[$systemKey] ) === false );
	\Nino\Text::setMeta( $appData, $systemKey, null, null );
}
// The format a key of the system is saved with is the one it has after the request: 'auto' on a key that holds blocks drops the choice and the
// texts are detected anew, which is a change; plain is the one way out for a page's detail; a key only the blacklist holds has no shape to write
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $content ): array {
	$content['[[/_nino/webpage/home/description]]'] = 'Hallo';
	$content['[[/_admin/legacy/word/blocks]]'] = 'Wort';
	return $content;
} );
\Nino\Text::setMeta( $appData, '/_nino/webpage/home/description', 'blocks', null );
\Nino\Text::setMeta( $appData, '/_admin/legacy/word/blocks', 'blocks', null );
\Nino\Text::setBlacklisted( $appData, '/_nino/webpage/later/title', true );
$systemMeta = static fn(): string => serialize( \Nino\Text::meta( $appData ) );
$metaHeld = $systemMeta();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/home/description', 'global' => false, 'blacklisted' => false, 'format' => 'auto' ] );
check( 'apiSave of a key of the system with auto, which would turn blocks into the plain text its texts are detected as, is refused: 400, keys_system, nothing written', $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && $systemMeta() === $metaHeld );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/home/description', 'global' => false, 'blacklisted' => false, 'format' => 'lines' ] );
check( '...another format than the one it has is refused', $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && $systemMeta() === $metaHeld );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_admin/legacy/word/blocks', 'global' => false, 'blacklisted' => false, 'format' => 'plain' ] );
check( '...plain is allowed for the detail of a page only: a key of the workbench that holds blocks is refused it', $status === 400 && $systemMeta() === $metaHeld );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/home/description', 'global' => false, 'blacklisted' => false, 'format' => 'blocks' ] );
check( '...the format it has passes, and it is blocks by choice', $status === 200 && $systemMeta() === $metaHeld && ( \Nino\Text::entry( $appData, '/_nino/webpage/home/description' )['format'] ?? '' ) === 'blocks' && ( \Nino\Text::entry( $appData, '/_nino/webpage/home/description' )['formatSet'] ?? false ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/home/description', 'global' => false, 'blacklisted' => false, 'format' => 'plain' ] );
check( '...and plain for a detail of a page that holds blocks is the way back: 200, the key is plain', $status === 200 && ( \Nino\Text::entry( $appData, '/_nino/webpage/home/description' )['format'] ?? '' ) === 'plain' );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/home/description', 'global' => false, 'blacklisted' => false, 'format' => 'auto' ] );
check( '...and auto on it, whose texts are detected as plain, changes nothing and passes', $status === 200 );
$metaHeld = $systemMeta();
foreach( [ [ [ 'global' => false, 'format' => 'blocks' ], 'a format' ], [ [ 'global' => true ], 'one text for all languages' ], [ [ 'global' => false, 'format' => 'plain' ], 'plain' ] ] as [ $later, $laterWhat ] ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/later/title', 'blacklisted' => true ] + $later );
	check( "a key of the system that only the blacklist holds is given no shape: $laterWhat is refused, nothing written", $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' && $systemMeta() === $metaHeld && ( \Nino\Text::blacklist( $appData )['/_nino/webpage/later/title'] ?? null ) !== null );
}
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/_nino/webpage/later/title', 'global' => false, 'blacklisted' => true, 'maxlength' => 60 ] );
check( '...hiding it and its limit are not refused', $status === 200 && ( \Nino\Text::meta( $appData )['/_nino/webpage/later/title']['maxlength'] ?? null ) === 60 );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $content ): array {
	unset( $content['[[/_nino/webpage/home/description]]'], $content['[[/_admin/legacy/word/blocks]]'] );
	return $content;
} );
foreach( [ '/_nino/webpage/home/description', '/_admin/legacy/word/blocks', '/_nino/webpage/later/title' ] as $laterKey ) {
	\Nino\Text::setMeta( $appData, $laterKey, null, null );
	\Nino\Text::setBlacklisted( $appData, $laterKey, false );
}

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/_nino/webpage/ghost/name' ] );
check( '...the refusal does not tell whether the key exists: an unknown key of the system is refused the same way', $status === 400 && ( $body['code'] ?? '' ) === 'keys_system' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/_nino/webpage/neu/name', 'global' => true, 'value' => 'x' ] );
check( 'apiCreate refuses a key of the system: 400, keys_invalid, nothing written', $status === 400 && ( $body['code'] ?? '' ) === 'keys_invalid' && $systemShape() === $systemHeld );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/_nino/webpage/legacy/name', 'locale' => '*', 'value' => 'Legacy neu' ] ] ] );
check( 'the text of a key of the system stays editable through text/savebatch', $status === 200 && ( $body['results']['/_nino/webpage/legacy/name']['ok'] ?? false ) === true && ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/webpage/legacy/name]]'] ?? '' ) === 'Legacy neu' );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/_nino/webpage/legacy/name]]'] = 'Legacy';
	return $global;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/old/free/form', 'global' => true, 'blacklisted' => true ] );
check( '...and can be hidden', $status === 200 && in_array( '/old/free/form', \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), true ) === true );
\Nino\Text::setBlacklisted( $appData, '/old/free/form', false );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/old/free/form', 'newKey' => '/project/old/free/form' ] );
check( '...and renamed to one that follows the grammar', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/old/free/form]]'] ?? null ) === 'Frei'
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/old/free/form]]'] ) === false );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/old/free/form]]'] = 'Frei';
	return $global;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/old/free/form' ] );
check( '...and deleted', $status === 200 && isset( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/old/free/form]]'] ) === false );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/old/free/form' ] );
// A key of the system is not deleted through the panel: the test takes its own out of the file
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	unset( $global['[[/_nino/webpage/legacy/name]]'], $global['[[/_admin/legacy/word/name]]'] );
	return $global;
} );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/company/general/motto', 'newKey' => '/project/company/general/note' ] );
check( 'apiRename rejects a new key that already exists', $status === 409 );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/does/not/exist', 'newKey' => '/project/also/not/new' ] );
check( 'apiRename 404s for an unknown key', $status === 404 );

// Renaming a key to the name it already has is a no-op, not a delete. The
// mutate pair below it ("write the new bracket, unset the old one") collapses
// into a plain unset when both are the same string, so this used to answer 200
// and drop the value - text.js guards it in the ui, the endpoint has to too
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/company/general/motto', 'newKey' => '/project/company/general/motto' ] );
check( 'apiRename accepts a rename to the key\'s own name', $status === 200 );
check( '...and leaves the value where it was instead of deleting it', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/company/general/motto]]'] ?? null ) === 'Immer und ewig' );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/company/general/note' ] );
check( 'apiDelete succeeds for a global key', $status === 200 );

$globalAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
check( 'the deleted global key is gone', isset( $globalAfterDelete['[[/project/company/general/note]]'] ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-home/welcome/subtitle' ] );
check( 'apiDelete succeeds for a blacklisted per-locale key', $status === 200 );

$deDEAfterDelete 	= \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$enUSAfterDelete 	= \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$blacklistAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] );
check( 'the deleted per-locale key is gone from every locale file', isset( $deDEAfterDelete['[[/template/page-home/welcome/subtitle]]'] ) === false && isset( $enUSAfterDelete['[[/template/page-home/welcome/subtitle]]'] ) === false );
check( 'the deleted key is also gone from the blacklist', in_array( '/template/page-home/welcome/subtitle', $blacklistAfterDelete, true ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/does/not/exist' ] );
check( 'apiDelete 404s for an unknown key', $status === 404 );

echo "\n";


// --- Text - a language that is only a text file, and where a key starts -------------

echo "Text - a language is translated before it is switched on, and a new key starts in the working language\n";

// Italian has a text file and is none of the site's languages: the panel offers it, the website does not serve it
\Nino\Filesystem::putFileContent( $appData, '/text/it_IT.php', [ '[[/template/page-lang/seed/heading]]' => 'Ciao' ] );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static function( array $texts ): array {
	$texts['[[/template/page-lang/seed/heading]]'] = 'Hallo';
	return $texts;
}, [] );
$langOffered = [ [ 'locale' => 'de_DE', 'active' => true ], [ 'locale' => 'en_US', 'active' => true ], [ 'locale' => 'fr_FR', 'active' => true ], [ 'locale' => 'it_IT', 'active' => false ] ];
[ , $langPanel ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
[ , $langKeys ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
check( 'the Text panel and the Keys tab offer every language that has a text file, each with whether the website serves it - the ones it serves first, in its order', ( $langPanel['locales'] ?? [] ) === $langOffered && ( $langKeys['locales'] ?? [] ) === $langOffered );
$langEntry = array_column( \Nino\Text::entries( $appData ), null, 'key' )['/template/page-lang/seed/heading'] ?? [];
check( '...and the keys carry what each of them has, null where a language has none', ( $langEntry['values']['it_IT'] ?? '' ) === 'Ciao' && ( $langEntry['values']['de_DE'] ?? '' ) === 'Hallo' && array_key_exists( 'en_US', $langEntry['values'] ?? [] ) === true
	&& $langEntry['values']['en_US'] === null );

[ $status, $langSaved ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/template/page-lang/seed/heading', 'locale' => 'it_IT', 'value' => 'Buongiorno' ],
	[ 'key' => '/template/page-home/welcome/title', 'locale' => 'ja_JP', 'value' => 'x' ],
] ] );
check( 'a text is saved into such a language, and into none that has no file', $status === 200 && ( $langSaved['results']['/template/page-lang/seed/heading']['ok'] ?? false ) === true
	&& \Nino\Filesystem::getFileContent( $appData, '/text/it_IT.php', [] )['[[/template/page-lang/seed/heading]]'] === 'Buongiorno' && ( $langSaved['results']['/template/page-home/welcome/title']['ok'] ?? true ) === false
	&& is_file( $sandbox. '/private/text/ja_JP.php' ) === false );

// A new key: its start value in the working language, an empty text in every other language of the site
$langKeyFill = static function( string $key ) use ( &$appData ): array {
	$files = [];
	foreach( [ 'de_DE', 'en_US', 'fr_FR', 'it_IT' ] as $locale )
		$files[$locale] = \Nino\Filesystem::getFileContent( $appData, '/text/'. $locale. '.php', [] )['[['. $key. ']]'] ?? null;
	return $files;
};
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/native', 'global' => false, 'value' => 'Anfang' ] );
check( 'a key made by hand holds its start value in the working language - the native one where none was picked - and nothing in every other language of the site, the key there all the same',
	$langKeyFill( '/template/page-lang/start/native' ) === [ 'de_DE' => 'Anfang', 'en_US' => '', 'fr_FR' => '', 'it_IT' => null ] );
\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', 'en_US' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/english', 'global' => false, 'value' => 'Start' ] );
check( '...in the language the person works in, whichever it is', $langKeyFill( '/template/page-lang/start/english' ) === [ 'de_DE' => '', 'en_US' => 'Start', 'fr_FR' => '', 'it_IT' => null ] );
\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', 'it_IT' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/italian', 'global' => false, 'value' => 'Inizio' ] );
check( '...one that is not switched on included: it is given the key and the text, and the languages of the site an empty one', $langKeyFill( '/template/page-lang/start/italian' ) === [ 'de_DE' => '', 'en_US' => '', 'fr_FR' => '', 'it_IT' => 'Inizio' ] );
\Nino\Runtime::unsetSessionValue( $appData, './admin/content-locale' );

callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/several', 'global' => false, 'value' => 'ignored', 'values' => [ 'de_DE' => 'Mehrere', 'it_IT' => 'Vari', 'en_US' => '' ] ] );
check( 'a caller that knows the languages hands them: each one named gets its text, one that is named empty an empty one, the others of the site none - the value beside is not read', $langKeyFill( '/template/page-lang/start/several' ) === [ 'de_DE' => 'Mehrere', 'en_US' => '', 'fr_FR' => '', 'it_IT' => 'Vari' ] );
$langBefore = array_map( static fn( string $locale ): array => \Nino\Filesystem::getFileContent( $appData, '/text/'. $locale. '.php', [] ), [ 'de_DE', 'en_US', 'fr_FR', 'it_IT' ] );
$langRefused = [];
foreach( [ 'a language no file has' => [ 'ja_JP' => 'x' ], 'a text that is none' => [ 'de_DE' => [ 'x' ] ], 'a list' => [ 'Mehrere' ], 'no array' => 'Mehrere' ] as $langWhy => $langValues ) {
	[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/refused', 'global' => false, 'value' => 'x', 'values' => $langValues ] );
	if( $status !== 400 )
		$langRefused[] = $langWhy;
}
check( '...and values that name a language no file exists of, hold no text or are no list of languages are refused with 400, writing nothing'. ( $langRefused === [] ? '' : ' - not: '. implode( ', ', $langRefused ) ),
	$langRefused === [] && $langBefore === array_map( static fn( string $locale ): array => \Nino\Filesystem::getFileContent( $appData, '/text/'. $locale. '.php', [] ), [ 'de_DE', 'en_US', 'fr_FR', 'it_IT' ] ) );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/template/page-lang/start/shared', 'global' => true, 'value' => 'Alle', 'values' => [ 'de_DE' => 'Nope' ] ] );
check( 'a global key is as it was: one text in global.php, and none in any language', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/template/page-lang/start/shared]]'] ?? null ) === 'Alle'
	&& $langKeyFill( '/template/page-lang/start/shared' ) === [ 'de_DE' => null, 'en_US' => null, 'fr_FR' => null, 'it_IT' => null ] );

// What the other writers of a key do with a language that is only a file
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/template/page-lang/start/several', 'newKey' => '/template/page-lang/start/many' ] );
check( 'a key is renamed in every language that has a file, the one that is switched off too', $langKeyFill( '/template/page-lang/start/many' ) === [ 'de_DE' => 'Mehrere', 'en_US' => '', 'fr_FR' => '', 'it_IT' => 'Vari' ] && $langKeyFill( '/template/page-lang/start/several' ) === [ 'de_DE' => null, 'en_US' => null, 'fr_FR' => null, 'it_IT' => null ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-lang/start/many' ] );
check( '...and deleted from every one of them', $langKeyFill( '/template/page-lang/start/many' ) === [ 'de_DE' => null, 'en_US' => null, 'fr_FR' => null, 'it_IT' => null ] );
foreach( [ 'native', 'english', 'italian', 'shared' ] as $langKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-lang/start/'. $langKey ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-lang/seed/heading' ] );
unlink( $sandbox. '/private/text/it_IT.php' );
unset( $appData['./nino/filesystem/cache'], $appData['./nino/locales/text'], $appData['./nino/html/filecache'] );

echo "\n";


// --- Text keys: format and limit ----------------------------------------------

echo "Text keys - format and limit, per key\n";

$keyEntry = static function( array &$appData, string $key ): ?array {
	[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
	foreach( $body['keys'] as $entry )
		if( $entry['key'] === $key )
			return $entry;
	return null;
};
$meta = static fn(): array => \Nino\Filesystem::getFileContent( $appData, \Nino\Text::META_PATH, [] );

// A key that holds paragraphs, in a global file and in both locale files
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/notes/page/body', 'global' => false, 'value' => '<p>Eins</p><ul><li>a</li></ul><p>Zwei<br>drei</p>' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/notes/page/note', 'global' => true, 'value' => "Zeile 1\nZeile 2" ] );

check( 'a key created with paragraphs is read as blocks, from its value', ( $keyEntry( $appData, '/project/notes/page/body' )['format'] ?? '' ) === 'blocks' && ( $keyEntry( $appData, '/project/notes/page/body' )['formatSet'] ?? true ) === false );
check( '...and a plain one is stored as it was written', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/notes/page/note]]'] ?? '' ) === "Zeile 1\nZeile 2" );

// An absent format or limit is "unchanged": the two checkboxes post without them
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false ] );
check( 'a save without a format or a limit writes no meta', $status === 200 && $meta() === [] );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'blocks', 'maxlength' => 900 ] );
check( 'a format and a limit are written to /text/meta.php, keyed by the key', $status === 200 && ( $meta()['/project/notes/page/body'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 900 ] );
$legal = $keyEntry( $appData, '/project/notes/page/body' );
check( '...and the list reports them, and that they were set', ( $legal['format'] ?? '' ) === 'blocks' && ( $legal['maxlength'] ?? 0 ) === 900 && ( $legal['formatSet'] ?? false ) === true && ( $legal['maxlengthSet'] ?? false ) === true );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => true ] );
check( 'a later save that leaves them out leaves them as they are', $status === 200 && ( $meta()['/project/notes/page/body'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 900 ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false ] );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'maxlength' => null ] );
check( 'a limit posted as null is automatic again; the format stays', $status === 200 && ( $meta()['/project/notes/page/body'] ?? null ) === [ 'format' => 'blocks' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'auto' ] );
check( '"auto" forgets the format, and the entry that is left with nothing is dropped', $status === 200 && array_key_exists( '/project/notes/page/body', $meta() ) === false );
check( '...without touching the values: they are paragraphs still', ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/notes/page/body]]'] ?? '' ) === '<p>Eins</p><ul><li>a</li></ul><p>Zwei<br>drei</p>' );

// Refusals
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'sideways' ] );
check( 'a format that does not exist is a 400 with a code', $status === 400 && ( $body['code'] ?? '' ) === 'keys_format' && ( $body['field'] ?? '' ) === 'format' );
foreach( [ 0, -3, \Nino\Text::MAX_LIMIT + 1, 'many', 2.5, [ 5 ] ] as $badLimit ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'maxlength' => $badLimit ] );
	check( 'a limit of '. json_encode( $badLimit ). ' is a 400 that names the range', $status === 400 && ( $body['code'] ?? '' ) === 'keys_limit' && ( $body['params'] ?? [] ) === [ \Nino\Text::MAX_LIMIT ] );
}
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'maxlength' => 6 ] );
check( 'a limit below the longest text the key holds is refused, with that length - the editor would cut the text at it', $status === 400 && ( $body['code'] ?? '' ) === 'keys_limit_short' && ( $body['params'] ?? [] ) === [ 13 ] );
check( '...and nothing was written', $meta() === [] );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'maxlength' => 13 ] );
check( 'a limit that is exactly as long as the text is fine', $status === 200 && ( $meta()['/project/notes/page/body'] ?? null ) === [ 'maxlength' => 13 ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'maxlength' => null ] );

// The text a limit is held to is counted as its field counts it, in UTF-16 code units (\Nino\Text::length()): three emoji are six, an entity of a plain text
// is the characters the field shows, a line break is one
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [
	'[[/project/notes/units/emoji]]' => "\u{1F600}\u{1F600}\u{1F600}", '[[/project/notes/units/amp]]' => 'a &amp; b', '[[/project/notes/units/crlf]]' => "ab\r\ncd" ] );
$unitsSaved = static function( string $key, int $limit ) use ( &$appData ): array {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $key, 'global' => false, 'blacklisted' => false, 'maxlength' => $limit ] );
	return [ $status, $body['params'] ?? null ];
};
check( 'a limit under the length the field counts is refused with that length: three emoji are six, so 3 and 5 are refused and 6 is taken',
	$unitsSaved( '/project/notes/units/emoji', 3 ) === [ 400, [ 6 ] ] && $unitsSaved( '/project/notes/units/emoji', 5 ) === [ 400, [ 6 ] ] && $unitsSaved( '/project/notes/units/emoji', 6 ) === [ 200, null ] );
check( '...a plain "a &amp; b" is the nine characters its field shows, and "ab", a line break and "cd" are five',
	$unitsSaved( '/project/notes/units/amp', 5 ) === [ 400, [ 9 ] ] && $unitsSaved( '/project/notes/units/crlf', 5 ) === [ 200, null ] );
\Nino\Text::setMeta( $appData, '/project/notes/units/emoji', null, 4 );
$unitsEntry = \Nino\Text::entry( $appData, '/project/notes/units/emoji' );
check( '...and a limit that was set under the text is lifted, in the answer, to the length the field counts', $unitsEntry['maxlength'] === 6 && $unitsEntry['keyLimit'] === 4 && $unitsEntry['limits']['de_DE'] === 6 );

// A key whose text is longer than the limit set for it - written by an import, or by the details of a page - keeps that limit through a save of its
// shape: the form of the key posts its limit with every save, and a save of the format or of a switch is no lowering of the limit
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/units/emoji', 'global' => false, 'blacklisted' => true, 'format' => 'plain', 'maxlength' => 4 ] );
check( 'a save of the shape of a key that posts the limit it has, under its text, is taken, and the limit stays', $status === 200 && ( $meta()['/project/notes/units/emoji'] ?? null ) === [ 'format' => 'plain', 'maxlength' => 4 ] );
check( '...a limit lowered under the text is refused as before', $unitsSaved( '/project/notes/units/emoji', 3 ) === [ 400, [ 6 ] ] && ( $meta()['/project/notes/units/emoji'] ?? null ) === [ 'format' => 'plain', 'maxlength' => 4 ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/units/emoji' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/units/amp' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/units/crlf' ] );

// A save that chooses another format converts the texts to it (see _reshaped()), and the limit is held to the texts as the save leaves them: a text that
// the conversion makes longer than the limit is refused, and one that it makes fit is taken
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [
	'[[/project/notes/units/lines]]' => 'ab<br>cd', '[[/project/notes/units/inline]]' => 'a &amp; b', '[[/project/notes/units/plain]]' => 'a &amp; b', '[[/project/notes/units/said]]' => 'say &quot;hi&quot; &#91;x&#93;' ] );
\Nino\Text::setMeta( $appData, '/project/notes/units/lines', 'lines', null );
\Nino\Text::setMeta( $appData, '/project/notes/units/inline', 'inline', null );
\Nino\Text::setMeta( $appData, '/project/notes/units/plain', 'plain', null );
\Nino\Text::setMeta( $appData, '/project/notes/units/said', 'plain', null );
$reshapedSaved = static function( string $key, string $format, int $limit ) use ( &$appData ): array {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $key, 'global' => false, 'blacklisted' => false, 'format' => $format, 'maxlength' => $limit ] );
	return [ $status, $body['params'] ?? null ];
};
check( 'a key of lines that is made plain counts its text as plain: "ab", a break and "cd" are four in lines and five in plain, so a limit of 4 is refused with 5 and 5 is taken',
	$reshapedSaved( '/project/notes/units/lines', 'plain', 4 ) === [ 400, [ 5 ] ] && $reshapedSaved( '/project/notes/units/lines', 'plain', 5 ) === [ 200, null ] );
check( '...an inline "a &amp; b" is five characters and the plain text it is made is nine, so a limit of 5 is refused with 9 and 9 is taken',
	$reshapedSaved( '/project/notes/units/inline', 'plain', 5 ) === [ 400, [ 9 ] ] && $reshapedSaved( '/project/notes/units/inline', 'plain', 9 ) === [ 200, null ] );
check( '...and a plain "a &amp; b" that is made inline is five, so a limit of 5 that is under its nine as plain is taken',
	$reshapedSaved( '/project/notes/units/plain', 'inline', 5 ) === [ 200, null ] );

// The text is counted as it is typed: a plain text keeps its quotes and brackets as entities in its file, and the field shows the characters
check( 'a plain text stored with entities is counted as the field shows it: twelve characters, so a limit of 11 is refused with 12 and 12 is taken',
	$unitsSaved( '/project/notes/units/said', 11 ) === [ 400, [ 12 ] ] && $unitsSaved( '/project/notes/units/said', 12 ) === [ 200, null ] );

// A limit that is not set is not a limit to keep: the limit a key has by its texts is derived, and a limit posted that equals it is a limit like any other
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [ '[[/project/notes/units/long]]' => str_repeat( 'y', 2300 ) ] );
$derived = \Nino\Text::entry( $appData, '/project/notes/units/long' );
check( 'the limit a key has by its texts, which is capped under a long text, is not kept: a save that posts it is refused with the length of the text',
	$derived['maxlengthSet'] === false && $derived['keyLimit'] === 2000 && $unitsSaved( '/project/notes/units/long', 2000 ) === [ 400, [ 2300 ] ] );

// The limit that is kept is the one the files hold under the lock: another request that raises it between the first look and the lock makes the limit posted
// a lowering under the text
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [ '[[/project/notes/units/race]]' => str_repeat( 'r', 20 ) ] );
\Nino\Text::setMeta( $appData, '/project/notes/units/race', 'plain', 10 );
$raised = false;
FaultFs::on( [ 'uid' => static function( string $path ) use ( &$raised, &$appData ): ?int {

	// The first lock file the step looks at: another request raises the limit to 25 there
	if( $raised === false && str_contains( $path, '.lock' ) === true ) {
		$raised = true;
		$fail = FaultFs::$fail;
		FaultFs::off();
		$other = $appData;
		\Nino\Text::setMeta( $other, '/project/notes/units/race', 'plain', 25 );
		FaultFs::on( $fail );
	}

	return null;
} ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/units/race', 'global' => false, 'blacklisted' => true, 'maxlength' => 10 ] );
FaultFs::off();
check( 'a limit that is kept is the one the files hold under the lock: posted as it was read after another request raised it, it is refused with the length of the text and the raised limit stays',
	$raised === true && $status === 400 && ( $body['params'] ?? null ) === [ 20 ] && ( $meta()['/project/notes/units/race'] ?? null ) === [ 'format' => 'plain', 'maxlength' => 25 ] );

// A limit that is refused on what the request read is refused before the step, which takes the locks of the files: the refusal opens no more lock files than a
// request that is refused for a key nobody holds, and a limit that is taken opens more
$locksOf = static fn(): int => count( array_filter( FaultFs::$log, static fn( array $line ): bool => str_contains( (string) ( $line[1] ?? '' ), '.lock' ) === true ) );
$locksOfSave = static function( string $key, int $limit ) use ( &$appData, $locksOf ): array {
	FaultFs::on( [] );
	[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => $key, 'global' => false, 'blacklisted' => false, 'maxlength' => $limit ] );
	$locks = $locksOf();
	FaultFs::off();
	return [ $status, $locks ];
};
[ , $lockedByUnknown ] = $locksOfSave( '/project/notes/units/nobody', 12 );
[ $refused, $lockedByRefusal ] = $locksOfSave( '/project/notes/units/said', 5 );
[ $taken, $lockedByWrite ] = $locksOfSave( '/project/notes/units/said', 12 );
check( 'a limit under the text is refused before the step takes any lock, as a key nobody holds is, where a limit that is taken locks the files of the step',
	$refused === 400 && $taken === 200 && $lockedByRefusal === $lockedByUnknown && $lockedByWrite > $lockedByRefusal );

foreach( [ 'lines', 'inline', 'plain', 'said', 'long', 'race' ] as $unitsKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/units/'. $unitsKey ] );

// Narrowing converts every stored value, in every locale file
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/project/notes/page/body', 'locale' => 'en_US', 'value' => '<p>One</p><ol><li>a</li><li>b</li></ol><p><strong>Two</strong></p>' ] ] ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'plain' ] );
$deConverted = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/notes/page/body]]'] ?? '';
$enConverted = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[[/project/notes/page/body]]'] ?? '';
check( 'blocks to plain keeps the words and makes lines of the paragraphs, the items and the breaks, in the first locale', $deConverted === "Eins\na\nZwei\ndrei" );
check( '...and in every other', $enConverted === "One\na\nb\nTwo" );
check( '...and the format is the one that was asked for', ( $meta()['/project/notes/page/body'] ?? null ) === [ 'format' => 'plain' ] && ( $keyEntry( $appData, '/project/notes/page/body' )['html'] ?? true ) === false );

// Widening: a newline becomes what the format makes of it
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'lines' ] );
check( 'plain to lines makes a <br> of every newline, in every locale file',
	( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/notes/page/body]]'] ?? '' ) === 'Eins<br>a<br>Zwei<br>drei'
	&& ( \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[[/project/notes/page/body]]'] ?? '' ) === 'One<br>a<br>b<br>Two' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'blocks' ] );
check( 'lines to blocks makes one paragraph of it', ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/notes/page/body]]'] ?? '' ) === '<p>Eins<br>a<br>Zwei<br>drei</p>' );

// The same for a global key, and the shape change that comes with it
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/note', 'global' => true, 'blacklisted' => false, 'format' => 'lines' ] );
check( 'a global key is converted in global.php', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/notes/page/note]]'] ?? '' ) === 'Zeile 1<br>Zeile 2' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/note', 'global' => false, 'blacklisted' => false, 'format' => 'plain' ] );
check( 'a key that changes its shape and its format in one save lands in the new shape, converted',
	( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/project/notes/page/note]]'] ?? '' ) === "Zeile 1\nZeile 2"
	&& array_key_exists( '[[/project/notes/page/note]]', \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] ) ) === false );

// The log line says what was posted
$logged = \Nino\Modules\Text\Keys::log( 'keys/save', [ 'key' => '/project/notes/page/body', 'format' => 'lines', 'maxlength' => 400 ] );
check( 'the log names the format and the limit of a save that carries them, and nothing for one that does not', $logged === 'Edit Text Key /project/notes/page/body (format lines, limit 400)' && \Nino\Modules\Text\Keys::log( 'keys/save', [ 'key' => '/project/notes/page/body', 'global' => true ] ) === '' );

// Rename: both branches move the meta; delete drops it
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/project/notes/page/body', 'global' => false, 'blacklisted' => false, 'format' => 'blocks', 'maxlength' => 700 ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/notes/page/body', 'newKey' => '/project/notes/page/text' ] );
check( 'a rename takes the format and the limit to the new name and leaves nothing behind', ( $meta()['/project/notes/page/text'] ?? null ) === [ 'format' => 'blocks', 'maxlength' => 700 ] && array_key_exists( '/project/notes/page/body', $meta() ) === false );

\Nino\Text::setBlacklisted( $appData, '/project/notes/page/retired', true );
\Nino\Text::setMeta( $appData, '/project/notes/page/retired', 'lines', null );
check( 'a retired key, which has no value anywhere, lists with the format it was given', ( $keyEntry( $appData, '/project/notes/page/retired' )['format'] ?? '' ) === 'lines' );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/project/notes/page/retired', 'newKey' => '/project/notes/page/gone' ] );
check( 'a rename of a retired key moves the meta too', ( $meta()['/project/notes/page/gone'] ?? null ) === [ 'format' => 'lines' ] && array_key_exists( '/project/notes/page/retired', $meta() ) === false );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/page/gone' ] );
check( 'deleting a retired key drops its meta', array_key_exists( '/project/notes/page/gone', $meta() ) === false );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/page/text' ] );
check( 'deleting a key drops its meta', array_key_exists( '/project/notes/page/text', $meta() ) === false );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/page/note' ] );

// Creating: through the format, like any value saved from the workbench
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/notes/page/made', 'global' => true, 'value' => "a\nb<script>x</script>", 'format' => 'lines' ] );
check( 'apiCreate sanitizes the initial value with the format that was asked for, and remembers the choice', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/notes/page/made]]'] ?? '' ) === 'a<br>b' && ( $meta()['/project/notes/page/made'] ?? null ) === [ 'format' => 'lines' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/notes/page/read', 'global' => true, 'value' => '<em>x</em><script>y</script> [template /templates/mail-owner]' ] );
check( '...and without one reads it from the value - shortcodes and scripts are not stored, the choice is not remembered', ( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/project/notes/page/read]]'] ?? '' ) === '<em>x</em> &#91;template /templates/mail-owner&#93;' && array_key_exists( '/project/notes/page/read', $meta() ) === false );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => '/project/notes/page/never', 'global' => true, 'value' => 'x', 'format' => 'sideways' ] );
check( 'apiCreate refuses a format that does not exist, and creates nothing', $status === 400 && ( $body['code'] ?? '' ) === 'keys_format' && \Nino\Text::entry( $appData, '/project/notes/page/never' ) === null );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/page/made' ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/project/notes/page/read' ] );
check( 'both are cleaned up again', $meta() === [] );

echo "\n";


// --- The vocabulary: the words that name a part of a key -----------------------------

echo "Text - the closed vocabulary of the words /_admin/common/word/*\n";

$wordFills = [];
foreach( [ 'en_US', 'de_DE' ] as $vocabLocale ) {
	$wordFills[$vocabLocale] = [];
	foreach( include __DIR__. '/../_admin/text/'. $vocabLocale. '.php' as $bracketKey => $wordText )
		if( str_starts_with( $bracketKey, '[[/_admin/common/word/' ) === true )
			$wordFills[$vocabLocale][substr( $bracketKey, strlen( '[[/_admin/common/word/' ), -2 )] = $wordText;
}
$words = array_keys( $wordFills['en_US'] );
check( 'a word is a slug: lower-case words joined by hyphens, one for each slug, in the alphabet', array_filter( $words, static fn( string $slug ): bool => preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) !== 1 ) === [] && $words === array_values( array_unique( $words ) ) && $words === ( static function( array $sorted ): array { sort( $sorted ); return $sorted; } )( $words ) );
// The segments the catalogue's keys are made of that a feature stores in a list: the months and the days of the Countdown, and the states of a signup and a picture
$featureWords = [ 'month', 'short', 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'expired', 'pending', 'requested', 'signup', 'unnamed', 'step' ];
check( 'the segments of the features\' keys are words in both languages: the months and days, month and short, expired, pending, requested, signup, step and unnamed',
	array_filter( $featureWords, static fn( string $slug ): bool => trim( $wordFills['en_US'][$slug] ?? '' ) === '' || trim( $wordFills['de_DE'][$slug] ?? '' ) === '' ) === [] );
// The head and the foot of a page are one word whether they are a place of a page (header, footer) or the frame of the whole site (frame-header, frame-footer): the same word
// in both, by decision, so these two slugs are the ones that may share a text - with the slug they name, and with no other
$aliases = [ 'frame-header' => 'header', 'frame-footer' => 'footer' ];
$apart = static fn( array $fills ): array => array_diff_key( $fills, $aliases );
check( 'no word is an alias of another: no two slugs share a text in a language, but frame-header and frame-footer, which are the word of the header and of the footer',
	count( array_unique( $apart( $wordFills['en_US'] ) ) ) === count( $apart( $wordFills['en_US'] ) ) && count( array_unique( $apart( $wordFills['de_DE'] ) ) ) === count( $apart( $wordFills['de_DE'] ) )
	&& array_filter( $aliases, static fn( string $base, string $alias ): bool => ( $wordFills['en_US'][$alias] ?? null ) !== ( $wordFills['en_US'][$base] ?? '' ) || ( $wordFills['de_DE'][$alias] ?? null ) !== ( $wordFills['de_DE'][$base] ?? '' ), ARRAY_FILTER_USE_BOTH ) === [] );
// A text that is a key begins with a slash or holds a fill: a slash inside a compound (Kopf-/Fußbereich, Header/footer) is a word's own
check( 'a word names no key and is no key: no fill, no slash at the start of a word in any of them', array_filter( array_merge( $wordFills['en_US'], $wordFills['de_DE'] ), static fn( string $text ): bool => preg_match( '/\[\[|(?<![\p{L}-])\//u', $text ) === 1 ) === [] );

// Every segment of every key the kernel ships is a word, or falls apart into words: a part, a name, the entry of a list,
// a category that names a group. Excepted are the categories of the page templates with a route - the row of a page is
// named after its route - the keys of a feature, whose row is named in its manifest, and the two parts of an image slot a
// page's template shares with its text keys
$slugCovered = static function( string $slug ) use ( $words, &$slugCovered ): bool {
	if( in_array( $slug, $words, true ) === true )
		return true;
	if( preg_match( '/^(.+)-\d+$/', $slug, $numbered ) === 1 )
		return $slugCovered( $numbered[1] );
	for( $dash = strpos( $slug, '-' ); $dash !== false; $dash = strpos( $slug, '-', $dash + 1 ) )
		if( $dash > 0 && in_array( substr( $slug, $dash + 1 ), $words, true ) === true && in_array( substr( $slug, 0, $dash ), $words, true ) === true )
			return true;
	return false;
};
$shippedKeys = [];
foreach( array_merge( glob( dirname( __DIR__ ). '/_admin/install/library/*/text/*.php' ) ?: [], glob( dirname( __DIR__ ). '/_admin/install/library/pages/*/text/*.php' ) ?: [], glob( dirname( __DIR__ ). '/_nino/Nino/Modules/*/install/text/*.php' ) ?: [] ) as $fragment )
	foreach( array_keys( (array) include $fragment ) as $bracketKey )
		$shippedKeys[trim( $bracketKey, '[]' )] = true;
$uncovered = [];
$counted = 0;
foreach( array_keys( $shippedKeys ) as $shippedKey ) {
	if( preg_match( '#^/(template|project|feature|module)/([^/]+)/([^/]+)/([^/]+)$#', $shippedKey, $segments ) !== 1 )
		continue;
	$counted++;
	foreach( [ 'category' => $segments[2], 'part' => $segments[3], 'name' => $segments[4] ] as $role => $slug ) {
		if( $role === 'category' && ( $segments[1] === 'feature' || ( $segments[1] === 'template' && str_starts_with( $slug, 'page-' ) === true ) ) )
			continue;
		if( $slugCovered( $slug ) === false )
			$uncovered[$role. ' '. $slug] = $shippedKey;
	}
}
check( 'every part, name and group of the '. $counted. ' keys the kernel ships is a word of the vocabulary or falls apart into words'. ( $uncovered === [] ? '' : ' - '. implode( '; ', array_slice( array_keys( $uncovered ), 0, 8 ) ) ), $uncovered === [] && $counted > 50 );

// --- The manuals the "?" of every panel opens -------------------------------------------

echo "Panel manuals - /_admin/<panel>/manual/<handle>, a line of each in both languages\n";

// Every panel the tool ships: the directories _admin/Nino/Modules/<Name>/Admin/ and the runtime modules' _nino/Nino/Modules/<Name>/Admin/
$manualPanels = [];
foreach( array_merge( glob( dirname( __DIR__ ). '/_admin/Nino/Modules/*/Admin/Admin.php' ) ?: [], glob( dirname( __DIR__ ). '/_nino/Nino/Modules/*/Admin/Admin.php' ) ?: [] ) as $panelFile )
	$manualPanels[] = '\\Nino\\Modules\\'. basename( dirname( $panelFile, 2 ) ). '\\Admin';

$manualProblems = [];
$manualLines		= 0;
foreach( $manualPanels as $manualPanel ) {

	$manualUri		= $manualPanel::nav()[0];
	$handles			= method_exists( $manualPanel, 'manual' ) === true ? $manualPanel::manual() : [];
	$manualFills	= [];
	foreach( [ 'en_US', 'de_DE' ] as $manualLocale )
		$manualFills[$manualLocale] = include dirname( __DIR__ ). $manualPanel::text(). '/'. $manualLocale. '.php';

	if( $handles === [] )
		$manualProblems[] = $manualUri. ' has no manual';
	else if( $handles[0] !== 'intro' || count( $handles ) > 8 )
		$manualProblems[] = $manualUri. ' does not open with what it is for, or holds more than eight entries';

	// What the panel says about itself first, then a line for each thing done in it - a word each, and in both languages
	foreach( $handles as $handle ) {
		$manualKey = '[[/_admin/'. $manualUri. '/manual/'. $handle. ']]';
		foreach( [ 'manual', $handle ] as $segment )
			if( $slugCovered( $segment ) === false )
				$manualProblems[] = $manualUri. ': '. $segment. ' is no word of the vocabulary';
		foreach( $manualFills as $manualLocale => $fills ) {
			$line = $fills[$manualKey] ?? '';
			$manualLines++;
			if( is_string( $line ) === false || trim( $line ) === '' )
				$manualProblems[] = $manualUri. '/'. $handle. ' has no line in '. $manualLocale;
			else if( preg_match( '/[<>&]|\\[\\[/', $line ) === 1 || strlen( $line ) > 400 )
				$manualProblems[] = $manualUri. '/'. $handle. ' in '. $manualLocale. ' holds markup, or is more than a line or two';
		}
		if( ( $manualFills['en_US'][$manualKey] ?? '' ) === ( $manualFills['de_DE'][$manualKey] ?? '' ) )
			$manualProblems[] = $manualUri. '/'. $handle. ' is the same in both languages';
	}

	// Nothing is written that no entry shows - the headings the Features panel gives the sections of a feature's manual are the one other thing under /manual/
	$kept = array_merge( array_map( static fn( string $handle ): string => '[[/_admin/'. $manualUri. '/manual/'. $handle. ']]', $handles ), $manualUri === 'features' ? array_map( static fn( string $section ): string => '[[/_admin/features/manual/'. $section. ']]', array_merge( \Nino\Features::MANUAL_SECTIONS, [ 'none' ] ) ) : [] );
	foreach( $manualFills as $manualLocale => $fills )
		foreach( array_keys( $fills ) as $manualKey )
			if( str_starts_with( $manualKey, '[[/_admin/'. $manualUri. '/manual/' ) === true && in_array( $manualKey, $kept, true ) === false )
				$manualProblems[] = $manualKey. ' in '. $manualLocale. ' is no entry of the manual';
}
check( 'every panel of the tool names its manual, opens it with what the panel is for, holds at most eight entries, and every entry has a line of a line or two in both languages - a word of the vocabulary for the entry and for "manual", no markup, nothing copied from one language into the other, nothing written that no entry shows'
	. ( $manualProblems === [] ? '' : ' - '. implode( '; ', array_slice( $manualProblems, 0, 6 ) ) ), $manualProblems === [] && count( $manualPanels ) >= 14 && $manualLines >= 2 * 14 );

echo "\n";

// --- Text::apiScan / Images::apiScan: template scanners ---------------------

// Both scans and the lists of where a slot is used read what a template names as
// the source of a component, which takes the components' registry: a project has
// the register of the components of the test feature, which the sandbox registers itself
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Kit' ];
\Nino\Features::registerComponents( $appData );

echo "Text::apiScan - missing [[/key]] placeholders in templates/*.tpl\n";

mkdir( $sandbox. '/private/templates', 0777, true );
file_put_contents( $sandbox. '/private/templates/scan-fixture.tpl', '<p>[[/template/page-scan-test/intro/heading]]</p><p>[[/template/page-scan-test/intro/heading]]</p><p>[[/project/company/general/name]]</p>' );
// A nested, dynamically-constructed fill (same shape as html-header.tpl's real
// [[/_nino/webpage[[/nino/http/response/uri]]/title]]) - only the inner, always-
// registered kernel fill should ever be visible to a static regex scan
file_put_contents( $sandbox. '/private/templates/scan-fixture-2.tpl', '<title>[[/_nino/webpage[[/nino/http/response/uri]]/title]]</title><img src="[[/nino/public]]/images/example.jpg">' );
// Every fill the kernel registers at runtime, as the kernel names them - the
// scan used to keep its own copy of that list, and the copy was one short:
// a template with the clean uri made the Dashboard report a missing key
$runtimeFillKeys = method_exists( '\\Nino\\Html', 'runtimeFillKeys' ) === true ? \Nino\Html::runtimeFillKeys( $appData ) : [];
file_put_contents( $sandbox. '/private/templates/scan-fixture-3.tpl', '<body class="p-[[/nino/http/response/uri/clean]]">'. implode( ' ', array_map( fn( string $key ): string => '[['. $key. ']]', $runtimeFillKeys ) ). '</body>' );

// /project/company/general/name is genuinely defined (unlike /template/page-scan-test/intro/heading) - proves
// a real key is correctly excluded, not just absent from the fixture by accident
$globalFixture = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
$globalFixture['[[/project/company/general/name]]'] = 'Acme';
\Nino\Filesystem::putFileContent( $appData, '/text/global.php', $globalFixture );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
check( 'apiScan succeeds', $status === 200 );

$missingKeys = array_column( $body['missing'], 'key' );
check( 'a genuinely undefined key is reported', in_array( '/template/page-scan-test/intro/heading', $missingKeys, true ) === true );
check( 'an undefined key found twice in the same file is only reported once', count( array_filter( $missingKeys, fn( $k ) => $k === '/template/page-scan-test/intro/heading' ) ) === 1 );
check( 'an already-defined key is not reported', in_array( '/project/company/general/name', $missingKeys, true ) === false );
check( 'the kernel-injected /nino/http/response/uri fill is never reported, despite appearing inside a nested [[...]] construct', in_array( '/nino/http/response/uri', $missingKeys, true ) === false );
check( 'the kernel-injected /nino/public fill is never reported as missing', in_array( '/nino/public', $missingKeys, true ) === false );
check( 'the clean uri the kernel fills at runtime is never reported as missing', in_array( '/nino/http/response/uri/clean', $missingKeys, true ) === false );
$reportedRuntimeFills = array_values( array_intersect( $runtimeFillKeys, $missingKeys ) );
check( 'no fill the kernel names as one it registers at runtime is reported - the scan reads that list, it keeps no copy'. ( $reportedRuntimeFills === [] ? '' : ' - reported: '. implode( ', ', $reportedRuntimeFills ) ), count( $runtimeFillKeys ) >= 8 && $reportedRuntimeFills === [] );

// A directory with the name of a template is no template: the scan skips it, where the read of it answered a warning and a 500
mkdir( $sandbox. '/private/templates/scan-dir.tpl' );
ninoWarnings();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
$dirWarnings = ninoWarnings();
check( 'a directory called x.tpl among the templates is no 500 for the key scan, raises no warning, and the real ones are still read', $status === 200 && $dirWarnings === [] && in_array( '/template/page-scan-test/intro/heading', array_column( $body['missing'], 'key' ), true ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
$dirWarnings = ninoWarnings();
check( '...nor for the Images panel\'s scan of them', $status === 200 && $dirWarnings === [] );
[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
$dirWarnings = ninoWarnings();
check( '...nor for the list of the slots and where they are used', $status === 200 && $dirWarnings === [] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$dirWarnings = ninoWarnings();
check( '...nor for the Text panel, which reads the templates for the order of its keys and the names of its pages - and offers the directory as no page', $status === 200 && $dirWarnings === [] && isset( $body['templates']['scan-dir'] ) === false );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
$dirWarnings = ninoWarnings();
check( '...nor for the Keys tab, which offers no category named after it', $status === 200 && $dirWarnings === [] && in_array( 'scan-dir', $body['categories']['template'] ?? [], true ) === false );
rmdir( $sandbox. '/private/templates/scan-dir.tpl' );

// What a module or a feature brings itself is read the same way: its templates/ and its install/templates/, without a directory that is named like one.
// The Text panel orders the keys of a /feature row by where those templates first read them
$ownDir = $sandbox. '/own-feature';
mkdir( $ownDir. '/templates/dir.tpl', 0777, true );
mkdir( $ownDir. '/install/templates', 0777, true );
file_put_contents( $ownDir. '/templates/b.tpl', '[[/feature/own/page/lead]]' );
file_put_contents( $ownDir. '/install/templates/a.tpl', '[[/feature/own/page/body]]' );
$enBefore = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', $enBefore + [ '[[/feature/own/page/lead]]' => 'Lead', '[[/feature/own/page/body]]' => 'Body' ] );
$appData['./nino/features/all'] = [ 'own' => [ 'key' => 'own', 'dir' => $ownDir, 'name' => 'Own' ] ];
ninoWarnings();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$dirWarnings = ninoWarnings();
unset( $appData['./nino/features/all'] );
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', $enBefore );
check( '...nor for the templates a feature brings itself: the key its templates/ reads is first, the one its install/templates/ reads comes after it, and the directory is neither', $status === 200 && $dirWarnings === []
	&& ( $body['order']['/feature/own/page/lead'] ?? -1 ) >= 0 && ( $body['order']['/feature/own/page/lead'] ?? -1 ) < 10000000
	&& ( $body['order']['/feature/own/page/body'] ?? -1 ) >= 10000000 && ( $body['order']['/feature/own/page/body'] ?? -1 ) < 20000000 );
unlink( $ownDir. '/templates/b.tpl' );
unlink( $ownDir. '/install/templates/a.tpl' );
rmdir( $ownDir. '/templates/dir.tpl' );
rmdir( $ownDir. '/templates' );
rmdir( $ownDir. '/install/templates' );
rmdir( $ownDir. '/install' );
rmdir( $ownDir );

unlink( $sandbox. '/private/templates/scan-fixture.tpl' );
unlink( $sandbox. '/private/templates/scan-fixture-2.tpl' );
unlink( $sandbox. '/private/templates/scan-fixture-3.tpl' );

// --- what the scan says about each key, and what it leaves alone ----------
//
// Every key a template reads and nothing defines is a row, whether it can be
// created here or not: three kinds - 'create' (it follows the grammar),
// 'system' (/_nino, written by a panel) and 'grammar' (anything else). A
// placeholder with no leading slash is the template's own shortcode's and no key.
\Nino\Filesystem::putFileContent( $appData, '/templates/scan-kinds.tpl', implode( "\n", [
	'[[/template/scan-kinds/intro/title]]',
	'[[/feature/consent/banner/title]]',
	'[[/module/form/info/scan-extra]]',
	'[[/foo/bar]]',
	'[[/_admin/scan/word/name]]',
	'[[/_nino/webpage/contact/uri]]',
	'[[/_nino/webpage/about/team/title]]',
	'[[/_nino/locale/fr_CA/name]]',
	'[[/_nino/webpage/.blog/uri]]',
	'[[/_nino/webpage/.blog/name]]',
	'[[/_nino/something/else/here]]',
	'[[name]] [[email]] [[message]] [[date]] [[subject]] [[.rel]] [[category]] [[section:id]]',
	'[[/feature/consent/category-[[category]]/name]]',
] ) );
// A feature's page, routed at runtime: its Element-URI is /.blog
$appData['/nino/http/routes']['GET://blog/*'] = [ 'uri' => '/.blog', 'body' => '[template /templates/page-posts]' ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
$kinds = array_column( $body['missing'], null, 'key' );
check( 'the scan reports a key that follows the grammar as one to create', $status === 200 && ( $kinds['/template/scan-kinds/intro/title']['kind'] ?? '' ) === 'create' && ( $kinds['/template/scan-kinds/intro/title']['files'] ?? [] ) === [ 'scan-kinds.tpl' ] );
check( '...a /feature key with the note where it normally comes from - and still to create', ( $kinds['/feature/consent/banner/title']['kind'] ?? '' ) === 'create' && ( $kinds['/feature/consent/banner/title']['hint'] ?? '' ) === 'feature' && ( $kinds['/feature/consent/banner/title']['owner'] ?? '' ) === 'consent' );
check( '...a /module key the same', ( $kinds['/module/form/info/scan-extra']['hint'] ?? '' ) === 'module' && ( $kinds['/module/form/info/scan-extra']['owner'] ?? '' ) === 'form' );
check( 'a key off the grammar is a "grammar" row, a key of the workbench too', ( $kinds['/foo/bar']['kind'] ?? '' ) === 'grammar' && ( $kinds['/_admin/scan/word/name']['kind'] ?? '' ) === 'grammar' && array_key_exists( 'hint', $kinds['/foo/bar'] ) === true && $kinds['/foo/bar']['hint'] === null );
check( 'a page\'s key is a "system" row whose writer is the Routes panel, however many slashes its Element-URI has', ( $kinds['/_nino/webpage/contact/uri']['kind'] ?? '' ) === 'system' && ( $kinds['/_nino/webpage/contact/uri']['writer'] ?? '' ) === 'routes'
	&& ( $kinds['/_nino/webpage/about/team/title']['writer'] ?? '' ) === 'routes' );
check( '...a language\'s name one whose writer is the Language panel', ( $kinds['/_nino/locale/fr_CA/name']['kind'] ?? '' ) === 'system' && ( $kinds['/_nino/locale/fr_CA/name']['writer'] ?? '' ) === 'language' );
check( '...the name of a feature\'s page one the Routes panel writes, but not its path, which the feature decides', ( $kinds['/_nino/webpage/.blog/name']['writer'] ?? '' ) === 'routes' && ( $kinds['/_nino/webpage/.blog/uri']['kind'] ?? '' ) === 'system' && array_key_exists( 'writer', $kinds['/_nino/webpage/.blog/uri'] ) === true && $kinds['/_nino/webpage/.blog/uri']['writer'] === null );
check( '...and another form of the system one nobody writes', ( $kinds['/_nino/something/else/here']['kind'] ?? '' ) === 'system' && array_key_exists( 'writer', $kinds['/_nino/something/else/here'] ) === true && $kinds['/_nino/something/else/here']['writer'] === null );
foreach( [ 'name', 'email', 'message', 'date', 'subject', '.rel', 'category', 'section:id', 'category-[[category' ] as $placeholder )
	check( "a placeholder of the template's own - [[$placeholder]] - is no key and is not reported", isset( $kinds[$placeholder] ) === false && isset( $kinds['/'. $placeholder] ) === false );
check( '...nor is the outer half of a key built from one', array_filter( array_keys( $kinds ), static fn( string $key ): bool => str_contains( $key, 'category-' ) ) === [] );
check( 'the Dashboard counts every row, the ones that cannot be created here as well', \Nino\Modules\Text\Keys::missingCount( $appData ) === count( $body['missing'] ) && count( $body['missing'] ) === 11 );

// What the apply does with each kind
[ $status, $applied ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'rows' => [
	[ 'key' => '/template/scan-kinds/intro/title', 'value' => 'Titel', 'ignore' => false ],
	[ 'key' => '/foo/bar', 'value' => 'Nein', 'ignore' => false ],
	[ 'key' => '/_admin/scan/word/name', 'value' => '', 'ignore' => true ],
	[ 'key' => '/_nino/webpage/contact/uri', 'value' => '/kontakt', 'ignore' => false ],
	[ 'key' => '/_nino/locale/fr_CA/name', 'value' => '', 'ignore' => true ],
] ] );
$deScan = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$blacklistScan = \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] );
check( 'apiScanApply creates only the keys that may be created here', $status === 200 && ( $deScan['[[/template/scan-kinds/intro/title]]'] ?? null ) === 'Titel' && isset( $deScan['[[/foo/bar]]'] ) === false
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/webpage/contact/uri]]'] ) === false );
check( '...retires a key off the grammar when asked, and leaves a key of the system out of the blacklist', in_array( '/_admin/scan/word/name', $blacklistScan, true ) === true && in_array( '/_nino/locale/fr_CA/name', $blacklistScan, true ) === false );
check( '...and counts what it did', ( $applied['created'] ?? null ) === 1 && ( $applied['ignored'] ?? null ) === 1 && ( $applied['skipped'] ?? null ) === 1 );
foreach( [ '/template/scan-kinds/intro/title' ] as $cleanKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $cleanKey ] );
\Nino\Text::setBlacklisted( $appData, '/_admin/scan/word/name', false );
unlink( $sandbox. '/private/templates/scan-kinds.tpl' );
unset( $appData['/nino/http/routes']['GET://blog/*'] );

// --- the note "also read by" -----------------------------------------------
//
// A word that one template carries and another reads as well is named, with
// the files - once, as a note: nothing is counted, offered or moved. By the
// rule a word several templates read lives in /template/common, which holds
// from the day the key is created and no day after
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/template/page-alpha/intro/title]]'] = 'Alpha';
	$global['[[/template/common/form/submit]]'] = 'Senden';
	return $global;
} );
\Nino\Filesystem::putFileContent( $appData, '/templates/page-alpha.tpl', '<h1>[[/template/page-alpha/intro/title]]</h1><button>[[/template/common/form/submit]]</button>' );
\Nino\Filesystem::putFileContent( $appData, '/templates/page-beta.tpl', '<h1>[[/template/page-alpha/intro/title]]</h1><button>[[/template/common/form/submit]]</button>' );
\Nino\Filesystem::putFileContent( $appData, '/templates/page-legal.de_DE.tpl', '<h1>[[/template/page-alpha/intro/title]]</h1>' );
\Nino\Filesystem::putFileContent( $appData, '/templates/page-gamma.tpl', '<h1>[[/project/company/general/name]]</h1>' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
check( 'apiScan names a key of one template that another reads as well, with the files that do', $status === 200 && ( $body['alsoUsed'] ?? [] ) === [ [ 'key' => '/template/page-alpha/intro/title', 'files' => [ 'page-beta.tpl', 'page-legal.de_DE.tpl' ] ] ] );
check( '...but not the template\'s own reading, a word of /template/common, or a key of another namespace', array_column( $body['alsoUsed'], 'key' ) === [ '/template/page-alpha/intro/title' ] );
check( '...and it is no row: the note changes no count', $body['missing'] === [] && \Nino\Modules\Text\Keys::missingCount( $appData ) === 0 );
foreach( [ 'page-alpha', 'page-beta', 'page-gamma', 'page-legal.de_DE' ] as $scratchTemplate )
	unlink( $sandbox. '/private/templates/'. $scratchTemplate. '.tpl' );
foreach( [ '/template/page-alpha/intro/title', '/template/common/form/submit' ] as $cleanKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $cleanKey ] );

// --- the texts a component names as its source -------------------------------
//
// A page of the components of the test feature names its texts as the source of a component,
// in no fill: [prose /template/page-delta/cards/one-text], or by ~name, which the
// template and the id of the section above the call make a key of. The scan reads
// those calls too, as the rendering finds them - the ones inside a card or a loop
// among them - and a source is a key where it begins with a slash or is ~name and
// the component takes a text. A name of a field of the element, a fixed text="..."
// and a loop's source have no key to look up
\Nino\Filesystem::putFileContent( $appData, '/templates/page-delta.tpl', implode( "\n", [
	'[band-wrap id="intro"][band-row][band-col]',
	'	[band-title ~title]',
	'	[band-subtitle ~sub-title]',
	'[/band-col][/band-row][/band-wrap]',
	'[band-wrap][band-row]',
	'[band-col look="card"]',
	'	[pic /template/page-delta/cards/one-picture]',
	'	[band-title /template/page-delta/cards/one-title]',
	'	[prose /template/page-omega/cards/one-text format="inline"]',
	'	[lever /template/common/button/more text="Fixed words" href="/more"]',
	'[/band-col]',
	'[elements /deltas sort="title"]',
	'	[band-col look="card"]',
	'		[band-title .title]',
	'		[prose .summary]',
	'		[prose /template/page-delta/stack/one-text]',
	'	[/band-col]',
	'[/elements]',
	'[prose /template/[[/nino/http/response/locale]]/dynamic/text]',
	'[/band-row][/band-wrap]',
] ) );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
$componentRows = array_column( $body['missing'], null, 'key' );
check( 'a key that a component names as its source and nobody has made is a row of the scan, with the template that names it', $status === 200
	&& ( $componentRows['/template/page-delta/intro/title']['files'] ?? [] ) === [ 'page-delta.tpl' ] && ( $componentRows['/template/page-delta/intro/title']['kind'] ?? '' ) === 'create' );
check( '...also one in a card, one in a loop and one of another template\'s category', isset( $componentRows['/template/page-delta/cards/one-title'] ) === true && isset( $componentRows['/template/page-delta/stack/one-text'] ) === true
	&& isset( $componentRows['/template/page-omega/cards/one-text'] ) === true && isset( $componentRows['/template/page-delta/intro/sub-title'] ) === true );
check( '...and nothing else of that template: no picture\'s slot, no field of the element, no stack\'s type, no label that has a fixed text and no source that holds a fill',
	array_keys( $componentRows ) === [ '/template/page-delta/cards/one-title', '/template/page-delta/intro/sub-title', '/template/page-delta/intro/title', '/template/page-delta/stack/one-text', '/template/page-omega/cards/one-text' ] );
check( 'the Dashboard counts them like any other row', \Nino\Modules\Text\Keys::missingCount( $appData ) === count( $body['missing'] ) && count( $body['missing'] ) === 5 );

// A key that exists is no row, and one of another template's category is the note
// "also read by" - the template that names it by a component, as one that has it as a fill
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/template/page-omega/cards/one-text]]'] = 'Omega';
	$global['[[/template/page-delta/intro/title]]'] = 'Delta';
	return $global;
} );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
check( 'once the key exists it is no row any more, and its template is named as one that reads it where the key belongs to another', ! in_array( '/template/page-omega/cards/one-text', array_column( $body['missing'], 'key' ), true )
	&& ( $body['alsoUsed'] ?? [] ) === [ [ 'key' => '/template/page-omega/cards/one-text', 'files' => [ 'page-delta.tpl' ] ] ] );
check( '...while a key of the template\'s own category is not noted', ! in_array( '/template/page-delta/intro/title', array_column( $body['alsoUsed'], 'key' ), true ) && count( $body['missing'] ) === 3 );

unlink( $sandbox. '/private/templates/page-delta.tpl' );
foreach( [ '/template/page-omega/cards/one-text', '/template/page-delta/intro/title' ] as $cleanKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $cleanKey ] );

// A link a component names by ~name is a text key as well - its value is an address the text files hold - and the scan lists it; a picture's
// slot is a place of the Images panel and none
\Nino\Filesystem::putFileContent( $appData, '/templates/page-link.tpl', implode( "\n", [
	'[band-wrap id="intro"][band-row][band-col]',
	'	[lever ~knopf href="~ziel"]',
	'	[band-title text="Fixed" href="~titel-ziel"]',
	'	[pic ~foto alt="~foto-alt"]',
	'[/band-col][/band-row][/band-wrap]',
] ) );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
check( 'a link that a component names by ~name is a row of the scan like its text, and a picture\'s slot is none', $status === 200
	&& array_values( array_filter( array_column( $body['missing'], 'key' ), static fn( string $key ): bool => str_starts_with( $key, '/template/page-link/' ) ) ) === [ '/template/page-link/intro/foto-alt', '/template/page-link/intro/knopf', '/template/page-link/intro/titel-ziel', '/template/page-link/intro/ziel' ] );
check( 'the Dashboard counts them as well', \Nino\Modules\Text\Keys::missingCount( $appData ) === count( $body['missing'] ) );
unlink( $sandbox. '/private/templates/page-link.tpl' );

// --- apiScanApply: the three answers a scanned key can get -----------------
//
// The scan is a list to work through, not an all-or-nothing pass: a row with
// a value becomes a key, a row left empty comes back next time, and a row
// ticked "ignore" is retired for good. All three in one request, so a long
// list can be answered in sittings.

file_put_contents( $sandbox. '/private/templates/scan-apply-fixture.tpl',
	'<h1>[[/template/page-apply/intro/heading]]</h1><p>[[/template/page-apply/intro/subtitle]]</p><small>[[/template/page-apply/intro/legal]]</small>' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'rows' => [
	[ 'key' => '/template/page-apply/intro/heading', 	'value' => '  Willkommen  ', 	'ignore' => false ],
	[ 'key' => '/template/page-apply/intro/subtitle', 'value' => '', 							'ignore' => false ],
	[ 'key' => '/template/page-apply/intro/legal', 		'value' => '', 							'ignore' => true 	],
	// Real and defined, so not part of this scan at all - the form's rows come
	// from apiScan() and nowhere else, and this endpoint is not a way to
	// blacklist a key the screen never offered
	[ 'key' => '/project/company/general/name', 				'value' => '', 							'ignore' => true 	],
] ] );
check( 'apiScanApply succeeds', $status === 200 );
check( 'a row with a value is counted as created', ( $body['created'] ?? null ) === 1 );
check( 'a row ticked "ignore" is counted as ignored', ( $body['ignored'] ?? null ) === 1 );
check( 'a row left empty is counted as left for later', ( $body['skipped'] ?? null ) === 1 );

$deApply = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$enApply = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
check( 'the created key holds its starting value in the working language, and the key empty in the others', ( $deApply['[[/template/page-apply/intro/heading]]'] ?? null ) === 'Willkommen' && ( $enApply['[[/template/page-apply/intro/heading]]'] ?? null ) === '' );
// The language of the values is the request's: another window of the same session may have moved the one the session holds
file_put_contents( $sandbox. '/private/templates/scan-locale-fixture.tpl', '<h1>[[/template/page-locale/intro/heading]]</h1><h2>[[/template/page-locale/intro/second]]</h2>' );
$sessionWas = \Nino\Admin\Admin::contentLocale( $appData );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'locale' => 'en_US', 'rows' => [
	[ 'key' => '/template/page-locale/intro/heading', 'value' => 'Welcome', 'ignore' => false ],
] ] );
$deLocale = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$enLocale = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
check( 'the scan writes its values in the language the request names, whichever the session holds',
	$status === 200 && $sessionWas === 'de_DE' && ( $enLocale['[[/template/page-locale/intro/heading]]'] ?? null ) === 'Welcome' && ( $deLocale['[[/template/page-locale/intro/heading]]'] ?? null ) === '' );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'locale' => '../x', 'rows' => [
	[ 'key' => '/template/page-locale/intro/second', 'value' => 'Never', 'ignore' => false ],
] ] );
check( '...and refuses a language that has no text file, writing nothing', $status === 400 && isset( \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[[/template/page-locale/intro/second]]'] ) === false );
unlink( $sandbox. '/private/templates/scan-locale-fixture.tpl' );

// A field holding nothing but spaces is the same "not decided yet" an empty
// one is, and a key created from it would look filled in without being it
check( 'the starting value is trimmed rather than stored as typed', str_contains( (string) ( $deApply['[[/template/page-apply/intro/heading]]'] ?? '' ), ' ' ) === false );
check( 'a row left empty writes nothing at all', isset( $deApply['[[/template/page-apply/intro/subtitle]]'] ) === false && isset( $enApply['[[/template/page-apply/intro/subtitle]]'] ) === false );

$blacklistAfterApply = \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] );
check( 'the retired key is in the blacklist', in_array( '/template/page-apply/intro/legal', $blacklistAfterApply, true ) === true );
check( '...and a key this scan never offered is not, whatever the request said', in_array( '/project/company/general/name', $blacklistAfterApply, true ) === false );

[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
$missingAfterApply = array_column( $body['missing'], 'key' );
check( 'the created key is no longer missing', in_array( '/template/page-apply/intro/heading', $missingAfterApply, true ) === false );
// The whole point of "permanently": before this, an ignored key was simply
// skipped client-side and came straight back on the next scan
check( 'the retired key is no longer asked about', in_array( '/template/page-apply/intro/legal', $missingAfterApply, true ) === false );
check( 'the key left for later comes back', in_array( '/template/page-apply/intro/subtitle', $missingAfterApply, true ) === true );

// Retiring has to be reversible, or "permanently" is a one-way door with the
// filesystem as its only way out. The key has no value anywhere, so
// \Nino\Text::entries() cannot see it - the Text Keys list merges it back in
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
$listedKeys = array_column( $body['keys'], 'key' );
check( 'a retired key with no value is still listed by the Text Keys tab', in_array( '/template/page-apply/intro/legal', $listedKeys, true ) === true );
check( '...flagged as hidden, so the checkbox that brings it back is ticked', ( array_column( $body['keys'], 'blacklisted', 'key' )['/template/page-apply/intro/legal'] ?? null ) === true );
check( '...with the limit \Nino\Text gives a key that holds nothing, so bringing it back does not change its counter', ( array_column( $body['keys'], 'maxlength', 'key' )['/template/page-apply/intro/legal'] ?? null ) === \Nino\Text::maxlength() );

[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', [ 'key' => '/template/page-apply/intro/legal', 'global' => false, 'blacklisted' => false ] );
check( 'un-ticking "hidden" on it is a valid save, not a 404', $status === 200 );

[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScan' );
check( '...and the scan offers it again afterwards', in_array( '/template/page-apply/intro/legal', array_column( $body['missing'], 'key' ), true ) === true );

// Same key, deleted rather than un-ignored: there is nothing but the
// blacklist line to remove, and removing it is the whole deletion
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'rows' => [ [ 'key' => '/template/page-apply/intro/legal', 'value' => '', 'ignore' => true ] ] ] );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => '/template/page-apply/intro/legal' ] );
check( 'a retired key can be deleted outright too', $status === 200 );
check( '...which only removes its blacklist line', in_array( '/template/page-apply/intro/legal', \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), true ) === false );

// Renaming one must move the blacklist line, not write the empty key into
// every locale file - which is what the value-carrying path below it would do
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiScanApply', [ 'rows' => [ [ 'key' => '/template/page-apply/intro/legal', 'value' => '', 'ignore' => true ] ] ] );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiRename', [ 'key' => '/template/page-apply/intro/legal', 'newKey' => '/template/page-apply/intro/imprint' ] );
$blacklistAfterRename = \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] );
check( 'renaming a retired key moves its blacklist line', $status === 200 && in_array( '/template/page-apply/intro/imprint', $blacklistAfterRename, true ) === true && in_array( '/template/page-apply/intro/legal', $blacklistAfterRename, true ) === false );
check( '...without creating the empty key in any locale file', isset( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/template/page-apply/intro/imprint]]'] ) === false );

// The Dashboard tile counts the same scan (see missingCount()), so a retired
// key has to leave the tile along with the list
\Nino\Text::setBlacklisted( $appData, '/template/page-apply/intro/imprint', false );
$countBeforeRetiring = \Nino\Modules\Text\Keys::missingCount( $appData );
\Nino\Text::setBlacklisted( $appData, '/template/page-apply/intro/legal', true );
check( 'retiring a key takes it out of the Dashboard count too', \Nino\Modules\Text\Keys::missingCount( $appData ) === $countBeforeRetiring - 1 );
\Nino\Text::setBlacklisted( $appData, '/template/page-apply/intro/legal', false );

unlink( $sandbox. '/private/templates/scan-apply-fixture.tpl' );

echo "\n";


echo "Images::apiScan - hardcoded <img> tags in templates/*.tpl, not backed by a slot\n";

// A real, tiny (3x2px) PNG so getimagesize() has something genuine to probe
$probeImg = imagecreatetruecolor( 3, 2 );
ob_start();
imagepng( $probeImg );
\Nino\Filesystem::forceDir( $appData, '/images' );
file_put_contents( \Nino\Filesystem::path( $appData, '/images/probe.png' ), ob_get_clean() );
imagedestroy( $probeImg );

file_put_contents( $sandbox. '/private/templates/scan-fixture-img.tpl', '<img src="[[/nino/public]]/images/probe.png"><img src="[[/nino/public]]/images/probe.png"><img src="https://example.com/x.jpg"><img src="data:image/svg+xml,%3Csvg/%3E">' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
check( 'apiScan succeeds', $status === 200 );
check( 'exactly one missing image is reported (deduped, external/data-uri skipped)', count( $body['missing'] ) === 1 );
check( 'the reported filename is the local one, relative to /images/', ( $body['missing'][0]['filename'] ?? null ) === 'probe.png' );
check( 'width/height were probed from the real file since the <img> tag had none', ( $body['missing'][0]['width'] ?? null ) === 3 && ( $body['missing'][0]['height'] ?? null ) === 2 );
check( 'a suggested uri was derived from the filename', ( $body['missing'][0]['suggestedUri'] ?? null ) === '/probe' );
check( 'the place it was found in is the template that holds it, once however often the tag stands there', ( $body['missing'][0]['files'] ?? null ) === [ 'scan-fixture-img.tpl' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/probe', 'label' => 'Probe', 'width' => '3', 'height' => '2' ] );
check( 'the suggested slot can actually be created', $status === 200 );

// Once a slot's filename actually tracks it (the manual step _editor's upload
// flow would do next), the same <img> must disappear from the scan
$appData['/nino/html/images']['/probe']['filename'] = 'probe.png';
[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
check( 'once a slot tracks the file, it no longer shows up as missing', count( $body['missing'] ) === 0 );

unlink( $sandbox. '/private/templates/scan-fixture-img.tpl' );

// --- Slots::usage - where a slot is used -------------------------------------
//
// The pages whose templates show a slot, through [template] includes however
// deep, and the templates that name it - or nothing, which is what the Images
// panel warns about: an image uploaded to a slot no page shows never appears

$usageTemplates = [
	'usage-page' 	=> '<section>[pic /use/hero alt=""]</section>[template /templates/usage-part][band-wrap image="/use/viauri"][/band-wrap][band-wrap id="band" image="~photo"][/band-wrap]',
	'usage-part' 	=> '<p>[pic /use/inner alt="[[/use/alt]]"]</p>[template /templates/usage-deeper][band-wrap id="deep" image="~picture"][/band-wrap]',
	'usage-deeper' => '[pic /use/deep][imagevalues /use/values]<img src="[[src]]">[else]none[/imagevalues]',
	'usage-orphan' => '[pic /use/orphan]',
	'usage-loop' 	=> '[pic /use/loop][template /templates/usage-loop][template /templates/usage-loop2]',
	'usage-loop2' => '[template /templates/usage-loop]',
	'usage-de_DE' => '[pic /use/german]',
	'usage-en_US' => '[pic /use/english]',
];
foreach( $usageTemplates as $usageName => $usageSource )
	file_put_contents( $sandbox. '/private/templates/'. $usageName. '.tpl', $usageSource );

$usageRoutesBefore = $appData['/nino/http/routes'] ?? [];
$appData['/nino/http/routes']['GET://usage'] 	= [ 'uri' => '/usage-page', 'body' => '[template /templates/usage-page]' ];
$appData['/nino/http/routes']['GET://looped'] = [ 'uri' => '/looped', 'body' => '[template /templates/usage-loop]' ];
$appData['/nino/http/routes']['GET://lang'] 	= [ 'uri' => '/lang', 'body' => '[template /templates/usage-[[/nino/http/response/locale]]]' ];
$appData['/nino/http/routes']['POST://usage'] = [ 'uri' => '/usage-post', 'body' => '[pic /use/post]' ];

$usageText = \Nino\Filesystem::getFileContent( $appData, '/text/'. \Nino\Admin\Admin::sessionLocale( $appData ). '.php', [] );
$usageText['[[/_nino/webpage/usage-page/name]]'] = 'Nutzung';
\Nino\Filesystem::putFileContent( $appData, '/text/'. \Nino\Admin\Admin::sessionLocale( $appData ). '.php', $usageText );

foreach( [ 'hero', 'viauri', 'inner', 'deep', 'values', 'orphan', 'loop', 'german', 'english', 'post', 'unused' ] as $usageSlot )
	$appData['/nino/html/images']['/use/'. $usageSlot] = [ 'label' => 'Use '. $usageSlot, 'width' => 10, 'height' => 10, 'filename' => null ];

$usage = \Nino\Modules\Images\Slots::usage( $appData );
$usagePage = [ 'httpUri' => '/usage', 'name' => 'Nutzung' ];
check( 'a slot in the template a route renders: the template, and the page by its name and http uri', ( $usage['/use/hero'] ?? null ) === [ 'templates' => [ 'usage-page' ], 'pages' => [ $usagePage ] ] );
check( '...the image attribute of a section is read like the source of an image', ( $usage['/use/viauri']['pages'] ?? null ) === [ $usagePage ] );
check( 'a slot reached through a [template] include, and one further down that include\'s own', ( $usage['/use/inner'] ?? null ) === [ 'templates' => [ 'usage-part' ], 'pages' => [ $usagePage ] ]
	&& ( $usage['/use/deep'] ?? null ) === [ 'templates' => [ 'usage-deeper' ], 'pages' => [ $usagePage ] ] );
check( '...and one that a template names by ~name under the id of its section: its key is made of the template it stands in - the template of the page and the template it includes each their own',
	( $usage['/template/usage-page/band/photo'] ?? null ) === [ 'templates' => [ 'usage-page' ], 'pages' => [ $usagePage ] ] && ( $usage['/template/usage-part/deep/picture'] ?? null ) === [ 'templates' => [ 'usage-part' ], 'pages' => [ $usagePage ] ] );
// The danger: a picture behind a section that is named by ~name and defined as a slot must be used, or an editor deletes the slot of the hero as one nobody shows
$appData['/nino/html/images']['/template/usage-page/band/photo'] = [ 'label' => 'Band', 'width' => 10, 'height' => 10, 'filename' => null ];
[ , $bandBody ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
$bandRow = array_column( $bandBody['slots'], null, 'uri' )['/template/usage-page/band/photo'] ?? [];
check( '...and a slot that exists and is shown only by image="~name" under the id of a section is used - by the template and by the page - and is not the slot nothing shows',
	( $bandRow['usage'] ?? null ) === [ 'templates' => [ 'usage-page' ], 'pages' => [ $usagePage ] ] && ( $bandRow['usage'] ?? null ) !== \Nino\Modules\Images\Slots::NO_USAGE );
unset( $appData['/nino/html/images']['/template/usage-page/band/photo'] );
check( 'a slot drawn by [imagevalues] - the shortcode of the kernel that logo and hero of the starter pages are - is used like one drawn by a component: by the template and by the page', ( $usage['/use/values'] ?? null ) === [ 'templates' => [ 'usage-deeper' ], 'pages' => [ $usagePage ] ] );
check( 'a template no route renders is listed with its templates and no pages', ( $usage['/use/orphan'] ?? null ) === [ 'templates' => [ 'usage-orphan' ], 'pages' => [] ] );
check( 'templates that include themselves, directly or through another, are read once and do not run away', ( $usage['/use/loop']['pages'] ?? null ) === [ [ 'httpUri' => '/looped', 'name' => '/looped' ] ] );
check( 'a body that names its template by language is read for every available language, and a page without a name of its own is named by its http uri',
	( $usage['/use/german']['pages'] ?? null ) === [ [ 'httpUri' => '/lang', 'name' => '/lang' ] ] && ( $usage['/use/english']['pages'] ?? null ) === [ [ 'httpUri' => '/lang', 'name' => '/lang' ] ] );
check( 'only what is served counts: a POST route is no page', ( $usage['/use/post'] ?? null ) === null );
check( 'a slot nothing mentions is not in the answer at all', array_key_exists( '/use/unused', $usage ) === false );

[ , $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
$usageRows = array_column( $body['slots'], null, 'uri' );
check( 'apiList carries usage on every slot: the used one with its page, the unused one empty', ( $usageRows['/use/hero']['usage']['pages'] ?? null ) === [ $usagePage ] && ( $usageRows['/use/unused']['usage'] ?? null ) === [ 'templates' => [], 'pages' => [] ] );

foreach( array_keys( $usageTemplates ) as $usageName )
	unlink( $sandbox. '/private/templates/'. $usageName. '.tpl' );
// What the kernel puts round a page - the frame of the head and of the foot, drawn in the scaffold - is on every page that has it, found by the same rules that draw the page
$frameFiles = [
	'html-header' 					=> '<head></head><body>[[header]]',
	'html-footer' 					=> '[[footer]]</body>',
	'frame-header' 					=> '<header>[imagevalues /use/frame]<img src="[[src]]">[/imagevalues]</header>',
	'frame-header-landing' 	=> '<header>[imagevalues /use/landing]<img src="[[src]]">[/imagevalues]</header>',
	'frame-footer' 					=> '<footer>[imagevalues /use/footer]<img src="[[src]]">[/imagevalues]</footer>',
];
$frameFilesBefore = [];
foreach( $frameFiles as $frameName => $frameSource ) {
	$frameFilesBefore[$frameName] = is_file( $sandbox. '/private/templates/'. $frameName. '.tpl' ) === true ? (string) file_get_contents( $sandbox. '/private/templates/'. $frameName. '.tpl' ) : null;
	file_put_contents( $sandbox. '/private/templates/'. $frameName. '.tpl', $frameSource );
}
$frameRoutesBefore = $appData['/nino/http/routes'];
$appData['/nino/http/routes'] = [
	'GET://p1' => [ 'uri' => '/p1', 'body' => '[template /templates/html-header]<main></main>[template /templates/html-footer]' ],
	'GET://p2' => [ 'uri' => '/p2', 'body' => '[frame /templates/frame-header-landing]<main></main>[frame /templates/frame-footer]' ],
	'GET://p3' => [ 'uri' => '/p3', 'body' => '[frame /templates/frame-header-none]<main>no frame</main>' ],
	'GET://p4' => [ 'uri' => '/p4', 'body' => '<main>a page with no frame at all</main>' ],
];
foreach( [ '/use/frame', '/use/landing', '/use/footer' ] as $frameSlot )
	$appData['/nino/html/images'][$frameSlot] = [ 'label' => 'F '. $frameSlot, 'width' => 10, 'height' => 10, 'filename' => null ];
$frameUsage = \Nino\Modules\Images\Slots::usage( $appData );
$frameOf = static fn( string $slot ): array => array_column( $frameUsage[$slot]['pages'] ?? [], 'httpUri' );
check( 'a picture of the standard frame of the head is on every page that calls the scaffold of the head - and on no page that has no frame', $frameOf( '/use/frame' ) === [ '/p1' ] );
check( 'a page that chooses a frame has that frame: the file of its word, and the standard foot', $frameOf( '/use/landing' ) === [ '/p2' ] && $frameOf( '/use/footer' ) === [ '/p1', '/p2' ] );
check( '...a page that chooses no frame at all (the word none) and a page that calls neither the scaffold nor a frame have none', in_array( '/p3', $frameOf( '/use/landing' ), true ) === false && in_array( '/p4', $frameOf( '/use/frame' ), true ) === false && in_array( '/p3', $frameOf( '/use/frame' ), true ) === false );
// A draft of a preview takes the place of the file of the scaffold: one with no place for the frame
$appData['./nino/template/swapped']['html-header'] = '<head></head><body>no place for the frame';
$noPlace = \Nino\Modules\Images\Slots::usage( $appData );
unset( $appData['./nino/template/swapped']['html-header'] );
check( '...and a scaffold that has no place for the frame draws none, so the picture of the standard frame is on no page', ( $noPlace['/use/frame']['pages'] ?? [] ) === [] );
$appData['/nino/http/routes'] = $frameRoutesBefore;
foreach( $frameFilesBefore as $frameName => $frameBefore )
	if( $frameBefore === null )
		unlink( $sandbox. '/private/templates/'. $frameName. '.tpl' );
	else
		file_put_contents( $sandbox. '/private/templates/'. $frameName. '.tpl', $frameBefore );
foreach( [ '/use/frame', '/use/landing', '/use/footer' ] as $frameSlot )
	unset( $appData['/nino/html/images'][$frameSlot] );

// The starter site's own head and foot: the logo and the dark logo are drawn by the frame, and every page that calls the scaffold has the frame
$starterFiles = [ 'html-header' => '/_admin/install/library/base/templates/html-header.tpl', 'html-footer' => '/_admin/install/library/base/templates/html-footer.tpl', 'frame-header' => '/_admin/install/library/frame/templates/frame-header.tpl', 'frame-footer' => '/_admin/install/library/frame/templates/frame-footer.tpl' ];
$starterBefore = [];
foreach( $starterFiles as $starterName => $starterFile ) {
	$starterBefore[$starterName] = is_file( $sandbox. '/private/templates/'. $starterName. '.tpl' ) === true ? (string) file_get_contents( $sandbox. '/private/templates/'. $starterName. '.tpl' ) : null;
	copy( __DIR__. '/..'. $starterFile, $sandbox. '/private/templates/'. $starterName. '.tpl' );
}
$starterRoutesBefore = $appData['/nino/http/routes'];
$appData['/nino/http/routes'] = [
	'GET://' 				=> [ 'uri' => '/home', 'body' => '[template /templates/html-header]<main>home</main>[template /templates/html-footer]' ],
	'GET://contact' => [ 'uri' => '/contact', 'body' => '[template /templates/html-header]<main>contact</main>[template /templates/html-footer]' ],
];
foreach( [ '/logo', '/logo/dark' ] as $starterSlot )
	$appData['/nino/html/images'][$starterSlot] = [ 'label' => 'S '. $starterSlot, 'width' => 10, 'height' => 10, 'filename' => null ];
$starterUsage = \Nino\Modules\Images\Slots::usage( $appData );
check( 'the dark logo of the starter site is on every page: the frame of its head draws it, and every page that calls the scaffold of the head has that frame', array_column( $starterUsage['/logo/dark']['pages'] ?? [], 'httpUri' ) === [ '/', '/contact' ] );
check( '...and the logo, which the scaffold itself reads for the address of its picture too, is on both pages once', array_column( $starterUsage['/logo']['pages'] ?? [], 'httpUri' ) === [ '/', '/contact' ] );
$appData['/nino/http/routes'] = $starterRoutesBefore;
foreach( [ '/logo', '/logo/dark' ] as $starterSlot )
	unset( $appData['/nino/html/images'][$starterSlot] );
foreach( $starterBefore as $starterName => $starterContent )
	if( $starterContent === null )
		unlink( $sandbox. '/private/templates/'. $starterName. '.tpl' );
	else
		file_put_contents( $sandbox. '/private/templates/'. $starterName. '.tpl', $starterContent );

// The directory of the Images panel: the group each slot stands under, and whether every page shows it
file_put_contents( $sandbox. '/private/templates/page-gruppe.tpl', '[pic /template/page-gruppe/hero/image]' );
$groupText = \Nino\Filesystem::getFileContent( $appData, '/text/'. \Nino\Admin\Admin::sessionLocale( $appData ). '.php', [] );
$groupText['[[/_nino/webpage/gruppe/name]]'] = 'Die Gruppe';
\Nino\Filesystem::putFileContent( $appData, '/text/'. \Nino\Admin\Admin::sessionLocale( $appData ). '.php', $groupText );
$groupRoutesBefore = $appData['/nino/http/routes'];
$appData['/nino/http/routes'] = [
	'GET://a' 					=> [ 'uri' => '/a', 'body' => '[pic /every/x][pic /some/y]' ],
	'GET://gruppe'			=> [ 'uri' => '/gruppe', 'body' => '[template /templates/page-gruppe][pic /every/x]' ],
	'GET://robots.txt'	=> [ 'uri' => '/robots.txt', 'body' => '[pic /every/x]' ],
	'GET://b' 					=> [ 'uri' => '/b', 'body' => '[pic /every/x][pic /some/y]' ],
	'GET://_admin'			=> [ 'uri' => '/_admin', 'body' => '[nothing]' ],
];
foreach( [ '/every/x', '/some/y', '/template/page-gruppe/hero/image', '/template/frame-header/logo/image', '/template/page-lose/hero/image', '/logo', '/odd/thing/image' ] as $groupSlot )
	$appData['/nino/html/images'][$groupSlot] = [ 'label' => 'G '. $groupSlot, 'width' => 10, 'height' => 10, 'filename' => null ];

[ , $groupBody ] = callDev( $appData, \Nino\Modules\Images\Admin::class, 'apiList' );
$groupRows = array_column( $groupBody['slots'], null, 'uri' );
check( 'a slot of the template of a page stands under the name of that page, in the language of the workbench', ( $groupRows['/template/page-gruppe/hero/image']['group'] ?? null ) === [ 'key' => 'page:page-gruppe', 'type' => 'page', 'name' => 'Die Gruppe', 'address' => '/gruppe' ] );
check( '...the slots of the head, the foot and the other shared templates, and those with no place of their own, stand under the group that has no name of its own - the client says "General"',
	( $groupRows['/template/frame-header/logo/image']['group'] ?? null ) === [ 'key' => 'general', 'type' => 'general', 'name' => '', 'address' => '' ] && ( $groupRows['/logo']['group'] ?? null ) === [ 'key' => 'general', 'type' => 'general', 'name' => '', 'address' => '' ] );
check( '...a template no route renders is spelled out by its name, and a slot that is named after no place - however many words its uri has - is general, so that /logo and /logo/dark are not a group each', ( $groupRows['/template/page-lose/hero/image']['group'] ?? null ) === [ 'key' => 'other:page-lose', 'type' => 'other', 'name' => 'Lose', 'address' => '' ] && ( $groupRows['/odd/thing/image']['group'] ?? null ) === [ 'key' => 'general', 'type' => 'general', 'name' => '', 'address' => '' ] );
check( 'a slot that every page shows is told so: the pages of the website are its routes for GET that are no file, and neither is robots.txt nor the address of the workbench', \Nino\Modules\Images\Admin::pageUris( $appData ) === [ '/a', '/gruppe', '/b' ]
	&& ( $groupRows['/every/x']['everywhere'] ?? null ) === true && ( $groupRows['/some/y']['everywhere'] ?? null ) === false );
// The mail templates are the site's and no page's; the first route that renders a template names its page; a feature that is off names nothing; the language is the one the names are shown in; one word under a feature's key is no slot of the feature
file_put_contents( $sandbox. '/private/templates/page-viele.tpl', '[pic /template/page-viele/hero/image]' );
$groupText = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$groupDe = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
foreach( [ 'eins' => 'First', 'zwei' => 'Second', 'viele' => 'Many' ] as $groupPage => $groupName ) {
	$groupText['[[/_nino/webpage/'. $groupPage. '/name]]'] = $groupName;
	$groupDe['[[/_nino/webpage/'. $groupPage. '/name]]'] = $groupName. ' de';
}
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', $groupText );
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', $groupDe );
$appData['/nino/http/routes'] = [
	'GET://eins' => [ 'uri' => '/eins', 'body' => '[template /templates/page-viele]' ],
	'GET://zwei' => [ 'uri' => '/zwei', 'body' => '[template /templates/page-viele]' ],
];
$appData['./nino/features/all'] = [
	'gallery' => [ 'key' => 'gallery', 'name' => [ 'en_US' => 'Gallery', 'de_DE' => 'Galerie' ], 'active' => true ],
	'quiet' 	=> [ 'key' => 'quiet', 'name' => [ 'en_US' => 'Quiet', 'de_DE' => 'Leise' ], 'active' => false ],
];
$groupUris = [ '/template/mail-owner/logo/image', '/template/page-viele/hero/image', '/gallery/one', '/quiet/one', '/gallery' ];
$sessionBefore = \Nino\Runtime::getSessionValue( $appData, './admin/locale', '' );
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'en_US' );
$englishGroups = \Nino\Modules\Images\Admin::groups( $appData, $groupUris );
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'de_DE' );
$germanGroups = \Nino\Modules\Images\Admin::groups( $appData, $groupUris );
$sessionBefore === '' ? \Nino\Runtime::unsetSessionValue( $appData, './admin/locale' ) : \Nino\Runtime::setSessionValue( $appData, './admin/locale', $sessionBefore );
check( 'the pictures of a mail template are general: the mail is the site\'s and no page\'s', $englishGroups['/template/mail-owner/logo/image']['key'] === 'general' );
check( 'where two routes render one template the first names the page - and its address is the group\'s', $englishGroups['/template/page-viele/hero/image'] === [ 'key' => 'page:page-viele', 'type' => 'page', 'name' => 'First', 'address' => '/eins' ] );
check( 'a slot under the key of a feature that is on is the feature\'s, named in the language of the workbench; one under a key of a feature that is off is general', $englishGroups['/gallery/one']['name'] === 'Gallery' && $germanGroups['/gallery/one']['name'] === 'Galerie' && $englishGroups['/quiet/one']['key'] === 'general' );
check( '...and the names of the pages are those of that language too, not of the native one', $germanGroups['/template/page-viele/hero/image']['name'] === 'First de' && $englishGroups['/template/page-viele/hero/image']['name'] === 'First' );
check( '...a slot of ONE word that is the key of a feature is no slot of the feature', $englishGroups['/gallery']['key'] === 'general' );
unset( $appData['./nino/features/all'] );
unlink( $sandbox. '/private/templates/page-viele.tpl' );

// A website of ONE page has no "every page": the slot stands on that page and is said to by its name
$appData['/nino/http/routes'] = [ 'GET://only' => [ 'uri' => '/only', 'body' => '[pic /every/x]' ] ];
[ , $oneBody ] = callDev( $appData, \Nino\Modules\Images\Admin::class, 'apiList' );
$oneRow = array_column( $oneBody['slots'], null, 'uri' )['/every/x'];
check( 'on a website of one page the slot that stands on it is not "on every page": it names the page, which is what a person asks about', $oneRow['everywhere'] === false && array_column( $oneRow['usage']['pages'], 'httpUri' ) === [ '/only' ] );
$appData['/nino/http/routes'] = $groupRoutesBefore;
foreach( [ '/every/x', '/some/y', '/template/page-gruppe/hero/image', '/template/frame-header/logo/image', '/template/page-lose/hero/image', '/logo', '/odd/thing/image' ] as $groupSlot )
	unset( $appData['/nino/html/images'][$groupSlot] );
unlink( $sandbox. '/private/templates/page-gruppe.tpl' );

$appData['/nino/http/routes'] = $usageRoutesBefore;
foreach( [ 'hero', 'viauri', 'inner', 'deep', 'values', 'orphan', 'loop', 'german', 'english', 'post', 'unused' ] as $usageSlot )
	unset( $appData['/nino/html/images']['/use/'. $usageSlot] );

// --- the slots a component names as its source ---------------------------------
//
// The other way a page asks for a picture, and the way a page of the components is written:
// [pic /template/page-delta/cards/one-picture]. A slot that is named and
// not defined is a row of the scan, like a picture hardcoded in the markup; one
// that exists and is shown only so is used, for the list of where it is - and
// not "included nowhere", which an image uploaded to it would then wrongly warn of
\Nino\Filesystem::putFileContent( $appData, '/templates/page-delta.tpl', implode( "\n", [
	'[band-wrap id="hero" image="~background"][/band-wrap]',
	'[band-wrap][band-row]',
	'[band-col look="card"]',
	'	[pic /template/page-delta/cards/one-picture]',
	'[/band-col]',
	'[band-wrap image="/template/page-delta/viauri/picture"][/band-wrap]',
	'[elements /deltas]',
	'	[pic image focus="top"]',
	'	[pic /template/page-delta/stack/one-picture]',
	'[/elements]',
	'[pic /template/[[/nino/http/response/locale]]/dynamic/picture]',
	'[/band-row][/band-wrap]',
] ) );
$namedRoutesBefore = $appData['/nino/http/routes'] ?? [];
$appData['/nino/http/routes']['GET://delta'] = [ 'uri' => '/delta', 'body' => '[template /templates/page-delta]' ];

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
$namedRows = array_column( $body['missing'], null, 'src' );
check( 'a slot that a component names as its source and nobody has made is a row of the scan: its uri is the src and the uri proposed, the template that names it is the file, and there is no file or size to propose',
	$status === 200 && ( $namedRows['/template/page-delta/cards/one-picture'] ?? null ) === [ 'filename' => '', 'src' => '/template/page-delta/cards/one-picture', 'suggestedUri' => '/template/page-delta/cards/one-picture', 'width' => 0, 'height' => 0, 'files' => [ 'page-delta.tpl' ] ] );
check( '...also the picture behind a section by ~name and by its slot, and one in a loop - and nothing else of that template: no field of the element, no source that holds a fill',
	array_keys( $namedRows ) === [ '/template/page-delta/cards/one-picture', '/template/page-delta/hero/background', '/template/page-delta/stack/one-picture', '/template/page-delta/viauri/picture' ] );
check( 'the Dashboard counts them as it counts the pictures hardcoded in a template', \Nino\Modules\Images\Slots::missingCount( $appData ) === 4 );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/template/page-delta/cards/one-picture', 'label' => 'One picture', 'width' => '20', 'height' => '10' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
check( 'the slot the scan proposed can be created, and is no row once it is', $status === 200 && ! in_array( '/template/page-delta/cards/one-picture', array_column( $body['missing'], 'src' ), true ) && count( $body['missing'] ) === 3 );

$namedUsage = \Nino\Modules\Images\Slots::usage( $appData );
check( 'a slot that exists and is shown only by a component call is used: by the template, and by the page that renders it',
	( $namedUsage['/template/page-delta/cards/one-picture'] ?? null ) === [ 'templates' => [ 'page-delta' ], 'pages' => [ [ 'httpUri' => '/delta', 'name' => '/delta' ] ] ] && isset( $namedUsage['image'] ) === false );
[ , $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
$namedList = array_column( $body['slots'], null, 'uri' );
check( '...and the list says so with its usage, not as a slot no template mentions', ( $namedList['/template/page-delta/cards/one-picture']['usage']['pages'] ?? [] ) !== [] && ( $namedList['/template/page-delta/cards/one-picture']['usage'] ?? null ) !== \Nino\Modules\Images\Slots::NO_USAGE );

callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/template/page-delta/cards/one-picture' ] );
unlink( $sandbox. '/private/templates/page-delta.tpl' );
$appData['/nino/http/routes'] = $namedRoutesBefore;

// A slot an attribute names is as much a picture of the page: the picture behind a section. Not the image field of the
// element in a loop, which is no slot
\Nino\Filesystem::putFileContent( $appData, '/templates/page-echo.tpl', implode( "\n", [
	'[band-wrap image="/template/page-echo/cards/one-background" dim]',
	'	[band-row][band-col][prose /template/page-echo/cards/one-text][/band-col][/band-row]',
	'[/band-wrap]',
	'[elements /deltas]',
	'	[band-col look="card"]',
	'		[pic image]',
	'	[/band-col]',
	'[/elements]',
] ) );
$appData['/nino/http/routes']['GET://echo'] = [ 'uri' => '/echo', 'body' => '[template /templates/page-echo]' ];

[ $status, $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
$backgroundRows = array_column( $body['missing'], null, 'src' );
check( 'a slot a section names as its picture and nobody has made is a row of the scan, as one a component names as its source is - and the image field of the element in a loop is none',
	$status === 200 && array_keys( $backgroundRows ) === [ '/template/page-echo/cards/one-background' ] && ( $backgroundRows['/template/page-echo/cards/one-background']['files'] ?? null ) === [ 'page-echo.tpl' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiCreate', [ 'uri' => '/template/page-echo/cards/one-background', 'label' => 'One background', 'width' => '30', 'height' => '20' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiScan' );
$backgroundUsage = \Nino\Modules\Images\Slots::usage( $appData );
check( 'once the slot exists the scan lists nothing of it, and the usage names the page of the background picture - it is not "included nowhere"',
	$status === 200 && $body['missing'] === [] && ( $backgroundUsage['/template/page-echo/cards/one-background'] ?? null ) === [ 'templates' => [ 'page-echo' ], 'pages' => [ [ 'httpUri' => '/echo', 'name' => '/echo' ] ] ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiList' );
check( '...and so does the list', ( array_column( $body['slots'], null, 'uri' )['/template/page-echo/cards/one-background']['usage']['pages'] ?? [] ) !== [] );

callDev( $appData, \Nino\Modules\Images\Slots::class, 'apiDelete', [ 'uri' => '/template/page-echo/cards/one-background' ] );
unlink( $sandbox. '/private/templates/page-echo.tpl' );
$appData['/nino/http/routes'] = $namedRoutesBefore;

echo "\n";


// --- Dashboard::apiSummary - the Text Keys and Image Slots tiles ----------

echo "Dashboard::apiSummary\n";

[ $status, $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'apiSummary succeeds', $status === 200 );
$tile = static function( array $body, string $panel ): ?string {
	foreach( $body['tiles'] ?? [] as $entry )
		if( $entry['panel'] === $panel )
			return (string) $entry['value'];
	return null;
};
check( 'the Text Keys tile reports 0 missing - both scan fixtures above were already cleaned up', $tile( $body, 'keys' ) === '0' );
check( 'the Image Slots tile reports 0 missing - the scan fixture above was already cleaned up', $tile( $body, 'slots' ) === '0' );
check( 'the structure panels report their counts as tiles too', $tile( $body, 'types' ) !== null && $tile( $body, 'routes' ) !== null && $tile( $body, 'users' ) !== null );

// A fresh, self-contained fixture (one undefined key, one untracked image) to
// prove the two counts actually reflect Text/Images::_scanMissing(), not just
// always 0 - a new filename, since probe.png is already tracked by the slot
// created in the Images::apiScan section above
file_put_contents( $sandbox. '/private/templates/dashboard-fixture.tpl', '<p>[[/dashboard-scan-test/heading]]</p><img src="[[/nino/public]]/images/probe2.png">' );

[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'the Text Keys tile picks up the fresh undefined key', $tile( $body, 'keys' ) === '1' );
check( 'the Image Slots tile picks up the fresh untracked image (a new filename, not tracked by any slot)', $tile( $body, 'slots' ) === '1' );

unlink( $sandbox. '/private/templates/dashboard-fixture.tpl' );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'apiSummary requires an authed dev session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// Notices: what needs attention, above the tiles. Mail that failed is shown to
// every account that opens the dashboard - the record holds no address - and
// the texts still to translate to the one that may open the Text panel
$noticesOf = static function( array $body, string $text ): array {
	return array_values( array_filter( $body['notices'] ?? [], static fn( array $notice ): bool => $notice['text'] === $text ) );
};
@unlink( \Nino\Filesystem::path( $appData, '/data/mail-status.php' ) );
ninoCounterSet( $appData, 'ratelimit', [] );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'notices is an array, and carries no mail notice while nothing failed', is_array( $body['notices'] ?? null ) === true && $noticesOf( $body, '/_admin/dashboard/notice/mail' ) === [] );

\Nino\Callbacks::registerCallback( $appData, \Nino\Mail::TRANSPORT, static function( array &$appData, array &$mail ): void { $mail['sent'] = false; } );
$minuteBefore = date( 'Y-m-d H:i' );
\Nino\Mail::send( $appData, 'owner@example.com', 'a', 'b', '' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$mailNotice = $noticesOf( $body, '/_admin/dashboard/notice/mail' );
check( 'a failed mail raises one notice: since when, and how many calls failed - no link', count( $mailNotice ) === 1
	&& in_array( $mailNotice[0]['values'], [ [ $minuteBefore, '1' ], [ date( 'Y-m-d H:i' ), '1' ] ], true ) && $mailNotice[0]['link'] === '' );
check( 'the key of the mail notice is the one word, whatever the count says', array_column( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData ), static fn( array $notice ): bool => $notice['text'] === '/_admin/dashboard/notice/mail' ), 'key' ) === [ 'mail' ] );
check( '...which holds no address', str_contains( json_encode( $body['notices'] ), 'example.com' ) === false );

ninoUser( $appData, 'nopanels@example.com', [] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'an account with no panel permission sees the mail notice as well', $status === 200 && count( $noticesOf( $body, '/_admin/dashboard/notice/mail' ) ) === 1 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

unset( $appData['./nino/callbacks'][ \Nino\Mail::TRANSPORT ] );
\Nino\Callbacks::registerCallback( $appData, \Nino\Mail::TRANSPORT, static function( array &$appData, array &$mail ): void { $mail['sent'] = true; } );
ninoCounterSet( $appData, 'ratelimit', [] );
\Nino\Mail::send( $appData, 'owner@example.com', 'a', 'b', '' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'the next send that delivered everything takes the notice away', $noticesOf( $body, '/_admin/dashboard/notice/mail' ) === [] );
unset( $appData['./nino/callbacks'][ \Nino\Mail::TRANSPORT ] );

// The cron job of the outbox: told once the outbox has been used and the command of the outbox has not run for a while, to an account that may change
// the configuration. The clock is the test clock of the outbox, and the note is the one deliver.php writes (\Nino\MailQueue::ran())
$cronNotices = static fn( array $notices ): array => array_values( array_filter( $notices, static fn( array $notice ): bool => $notice['key'] === 'mail-cron' ) );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::CRON ) );
check( 'no notice about the cron job where the outbox was never used - no secret, no mail was ever queued', $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) ) === [] );

\Nino\MailQueue::secret( $appData );
$cronNow = 1900000000;
$appData['./nino/mail/now'] = $cronNow;
$never = $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) );
check( 'an outbox that was used and a command that never ran: one notice with the line for the crontab - every minute, the command of this kernel - and no link',
	count( $never ) === 1 && $never[0]['text'] === '/_admin/dashboard/notice/mail-cron-never' && count( $never[0]['values'] ) === 1 && $never[0]['link'] === ''
	&& str_starts_with( $never[0]['values'][0], '* * * * * ' ) === true && str_ends_with( $never[0]['values'][0], '/_nino/Nino/MailQueue/deliver.php' ) === true );

\Nino\MailQueue::ran( $appData );
check( 'the notice is gone once the command has run', $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) ) === [] );

$appData['./nino/mail/now'] = $cronNow + \Nino\Mail::CRON_STALE;
check( '...and stays gone for as long as the run is not older than the time it may stay away', $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) ) === [] );

$appData['./nino/mail/now'] = $cronNow + \Nino\Mail::CRON_STALE + 1;
$stale = $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) );
check( 'a run that is older than that is told with the minute of the last one, and the line',
	count( $stale ) === 1 && $stale[0]['text'] === '/_admin/dashboard/notice/mail-cron' && count( $stale[0]['values'] ) === 2 && $stale[0]['values'][0] === date( 'Y-m-d H:i', $cronNow )
	&& $stale[0]['values'][1] === $never[0]['values'][0] && $stale[0]['link'] === '' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( '...the summary of the dashboard carries it, with no key', count( $noticesOf( $body, '/_admin/dashboard/notice/mail-cron' ) ) === 1 && array_filter( $body['notices'], static fn( array $notice ): bool => isset( $notice['key'] ) ) === [] );

foreach( [ 'de_DE', 'en_US' ] as $language ) {

	$told = \Nino\Modules\Dashboard\Admin::sentence( $appData, $stale[0], $language );
	$toldNever = \Nino\Modules\Dashboard\Admin::sentence( $appData, $never[0], $language );
	check( 'the sentence of the notice is said in '. $language. ' with both values in place, the one of a command that never ran with its line',
		str_contains( $told, '%s' ) === false && str_contains( $told, $stale[0]['values'][0] ) === true && str_contains( $told, $stale[0]['values'][1] ) === true
		&& str_contains( $toldNever, '%s' ) === false && str_contains( $toldNever, $never[0]['values'][0] ) === true && $told !== '' && $toldNever !== '' );
}

$appData['./nino/mail/now'] = $cronNow - 1000;
check( 'a note that lies ahead of the clock counts as a run that is fresh', $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) ) === [] );
$appData['./nino/mail/now'] = $cronNow + \Nino\Mail::CRON_STALE + 1;

\Nino\Auth::loginUser( $appData, 'nopanels@example.com', 'correct horse battery staple' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( 'an account that may not change the configuration is told nothing of it, and a caller that answers to no account is told', $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData ) ) === []
	&& $noticesOf( $body, '/_admin/dashboard/notice/mail-cron' ) === [] && count( $cronNotices( \Nino\Modules\Dashboard\Admin::notices( $appData, true ) ) ) === 1 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// The line is worked out for the directories the entry point of the project names, which are constants and stay for the process: a command
// of its own boots the kernel with a private directory whose name holds a blank and a percent sign, as deliver.php does from its environment
$entryOf = static function( string $directory ) use ( $sandbox ): mixed {

	mkdir( $directory. '/data', 0755, true );
	file_put_contents( $directory. '/config.php', '<?php return [];' );
	file_put_contents( $directory. '/data/mail-secret.php', '<?php return '. var_export( json_encode( [ 'format' => 1, 'secret' => str_repeat( 'a', 64 ) ] ), true ). ';' );
	file_put_contents( $sandbox. '/cron-entry.php', '<?php
define( "NINO_PRIVATE_DIR", getenv( "NINO_PRIVATE_DIR" ) );
require $argv[1]. "/_nino/Nino.php";
$appData = \Nino\init();
$one = array_values( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData, true ), static fn( array $notice ): bool => $notice["key"] === "mail-cron" ) );
echo json_encode( $one[0]["values"][0] ?? null );' );
	$entry = proc_open( [ PHP_BINARY, $sandbox. '/cron-entry.php', dirname( __DIR__ ) ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $entryPipes, null, [ 'NINO_PRIVATE_DIR' => $directory, 'PATH' => (string) getenv( 'PATH' ) ] );
	$line = json_decode( (string) stream_get_contents( $entryPipes[1] ), true );
	stream_get_contents( $entryPipes[2] );
	proc_close( $entry );

	return $line;
};
$line = $entryOf( $sandbox. '/odd dir%c' );
check( 'the line for the crontab writes a directory with a blank in quotes and every percent sign as \%, which a crontab reads as a line feed otherwise',
	is_string( $line ) === true && str_contains( $line, "NINO_PRIVATE_DIR='". str_replace( '%', '\%', $sandbox ). "/odd dir\%c' " ) === true && substr_count( $line, '%' ) === substr_count( $line, '\%' ) && str_contains( $line, '%' ) === true );
check( '...and a directory with a backslash in it cannot be written in one line: the line of the manual stands in its place', $entryOf( $sandbox. '/back\slash' ) === '* * * * * php /path/to/site/_nino/Nino/MailQueue/deliver.php' );

unset( $appData['./nino/mail/now'] );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::CRON ) );

// A text the native language has and English does not
$english = static fn( array $body ): array => array_values( array_filter( $noticesOf( $body, '/_admin/dashboard/notice/untranslated' ), static fn( array $notice ): bool => $notice['values'][1] === 'en_US' ) );
$untranslatedBefore = $english( callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' )[1] );
$countBefore = (int) ( \Nino\Modules\Text\Admin::untranslatedCounts( $appData )['en_US'] ?? 0 );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/notice-test/gap]]' => 'Eine Lücke' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$untranslated = $english( $body );
check( 'an account that may open the Text panel is told, per language, how many texts it still lacks, with a link to the panel', count( $untranslated ) === 1
	&& $untranslated[0]['values'] === [ (string) ( $countBefore + 1 ), 'en_US' ] && $untranslated[0]['link'] === '#text' );

\Nino\Auth::loginUser( $appData, 'nopanels@example.com', 'correct horse battery staple' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( '...and an account that may not is told nothing of it', $noticesOf( $body, '/_admin/dashboard/notice/untranslated' ) === [] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => '/notice-test/gap', 'locale' => 'en_US', 'value' => 'A gap' ] ] ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$after = $english( $body );
check( '...and the notice follows the text being saved in that language', ( $after[0]['values'][0] ?? '0' ) === (string) $countBefore );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => array_diff_key( $texts, [ '[[/notice-test/gap]]' => 1 ] ) );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => array_diff_key( $texts, [ '[[/notice-test/gap]]' => 1 ] ) );

// The notices as data, for a caller that has no workbench session: the Dashboard's own list,
// by key, and every notice for a caller that answers to no account
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/notice-test/gap]]' => 'Eine Lücke' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$asked = \Nino\Modules\Dashboard\Admin::notices( $appData );
check( 'notices() is what the summary answers, each with a key more, and the summary carries no key', array_map( static fn( array $notice ): array => array_diff_key( $notice, [ 'key' => 1 ] ), $asked ) === $body['notices']
	&& $asked !== [] && array_filter( $body['notices'], static fn( array $notice ): bool => isset( $notice['key'] ) ) === [] );
$gap = array_values( array_filter( $asked, static fn( array $notice ): bool => $notice['key'] === 'untranslated:en_US' ) );
check( 'the key of a count names the finding, not the number: the language it is about', count( $gap ) === 1 && $gap[0]['values'][1] === 'en_US' );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/notice-test/gap2]]' => 'Noch eine Lücke' ] );
$more = array_values( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData ), static fn( array $notice ): bool => $notice['key'] === 'untranslated:en_US' ) );
check( '...so one text more is the same finding with another count', count( $more ) === 1 && $more[0]['values'][0] === (string) ( (int) $gap[0]['values'][0] + 1 ) );

\Nino\Auth::loginUser( $appData, 'nopanels@example.com', 'correct horse battery staple' );
check( 'an account that may not open the Text panel gets none of its notices from notices()...', array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData ), static fn( array $notice ): bool => str_starts_with( $notice['key'], 'untranslated:' ) ) === [] );
check( '...and a caller that answers to no account gets every one, the same whoever is signed in', \Nino\Modules\Dashboard\Admin::notices( $appData, true ) === \Nino\Modules\Dashboard\Admin::notices( $appData, true )
	&& count( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData, true ), static fn( array $notice ): bool => $notice['key'] === 'untranslated:en_US' ) ) === 1 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( '...which is the full account\'s own view as well', \Nino\Modules\Dashboard\Admin::notices( $appData, true ) === \Nino\Modules\Dashboard\Admin::notices( $appData ) );

$notice = [ 'text' => '/_admin/dashboard/notice/untranslated', 'values' => [ '7', 'fr_FR' ] ];
$german = \Nino\Modules\Dashboard\Admin::sentence( $appData, $notice, 'de_DE' );
$english = \Nino\Modules\Dashboard\Admin::sentence( $appData, $notice, 'en_US' );
check( 'sentence() fills the values in place of the %s, in order, in the language asked', str_contains( $german, '7' ) && str_contains( $german, 'fr_FR' ) && str_contains( $english, '7' ) && str_contains( $english, 'fr_FR' )
	&& $german !== $english && str_contains( $german, '%s' ) === false && str_contains( $english, '%s' ) === false && strpos( $english, '7' ) < strpos( $english, 'fr_FR' ) );
check( '...a language the module has no file for is said in English, and a locale that is none cannot reach a file', \Nino\Modules\Dashboard\Admin::sentence( $appData, $notice, 'xx_XX' ) === $english
	&& \Nino\Modules\Dashboard\Admin::sentence( $appData, $notice, '../text/de_DE' ) === $english );
check( '...and a notice no file has a text for is the empty string', \Nino\Modules\Dashboard\Admin::sentence( $appData, [ 'text' => '/_admin/dashboard/notice/none', 'values' => [ 'x' ] ], 'en_US' ) === ''
	&& \Nino\Modules\Dashboard\Admin::sentence( $appData, [], 'en_US' ) === '' );
check( '...a value that holds a %s itself is set as it stands, never read as a place', str_contains( \Nino\Modules\Dashboard\Admin::sentence( $appData, [ 'text' => '/_admin/dashboard/notice/untranslated', 'values' => [ '%s', '100%' ] ], 'en_US' ), ': %s in 100%.' ) );

\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => array_diff_key( $texts, [ '[[/notice-test/gap]]' => 1, '[[/notice-test/gap2]]' => 1 ] ) );

// What is wrong with the legal texts: told to an account that may edit elements,
// while the module is active - and to nobody else. What is told, and how much
// of it, is the module's (\Nino\Modules\Legal::notices()); the summary carries it
$legalModulesBefore = $appData['/nino/modules'] ?? [];
$appData['/nino/modules'] = array_merge( $legalModulesBefore, [ '\\Nino\\Modules\\Legal' ] );
$legalRoutes = $appData['/nino/http/routes'] ?? [];
$legalNotices = static fn( array $body ): array => array_values( array_filter( $body['notices'] ?? [], static fn( array $notice ): bool => str_starts_with( $notice['text'], '/_admin/dashboard/notice/legal-' ) ) );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$missingTypes = $legalNotices( $body );
check( 'the module is active and its types are not there: the dashboard says so, once per type, with the file of the unit to copy back and a link to the type', count( array_filter( $missingTypes, static fn( array $notice ): bool => $notice['text'] === '/_admin/dashboard/notice/legal-nothing' ) ) === 2
	&& $missingTypes[0]['values'][0] === 'legal' && str_ends_with( $missingTypes[0]['values'][1], 'install/elements/legal.php' ) && $missingTypes[0]['link'] === '#elements/elements/legal' );

$legalKeys = array_column( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData ), static fn( array $notice ): bool => str_starts_with( $notice['text'], '/_admin/dashboard/notice/legal-' ) ), 'key' );
check( 'a notice about the legal texts has a key of its own - its kind and a hash of what names it, and for the count of the rest the kind alone - so that two notices of a kind are two keys', count( $legalKeys ) >= 2 && count( array_unique( $legalKeys ) ) === count( $legalKeys )
	&& count( array_filter( $legalKeys, static fn( string $key ): bool => preg_match( '/^legal-[a-z-]+:[0-9a-f]{10}$/D', $key ) === 1 || $key === 'legal-more' ) ) === count( $legalKeys )
	&& \Nino\Modules\Dashboard\Admin::notices( $appData ) === \Nino\Modules\Dashboard\Admin::notices( $appData ) );

\Nino\Auth::loginUser( $appData, 'nopanels@example.com', 'correct horse battery staple' );
check( 'notices() holds back the legal texts from an account that may not edit elements, and $everyone does not', array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData ), static fn( array $notice ): bool => str_starts_with( $notice['text'], '/_admin/dashboard/notice/legal-' ) ) === []
	&& count( array_filter( \Nino\Modules\Dashboard\Admin::notices( $appData, true ), static fn( array $notice ): bool => str_starts_with( $notice['text'], '/_admin/dashboard/notice/legal-' ) ) ) === count( $legalKeys ) );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( '...and an account that may not edit elements is told nothing of it', $legalNotices( $body ) === [] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// A feature that is switched on and not installed: one notice for it, the first of all, with the link to the Features panel, and before the notices of the legal texts that the missing feature causes
$appData['/nino/modules'] = array_merge( $legalModulesBefore, [ '\\Nino\\Modules\\Legal', '\\Nino\\Modules\\Vanished' ] );
unset( $appData['./nino/features/all'], $appData['./nino/features/missing'], $appData['./nino/features/rejected'] );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
$missingFirst = array_values( array_filter( $body['notices'] ?? [], static fn( array $notice ): bool => $notice['text'] === '/_admin/dashboard/notice/feature-missing' ) );
check( 'a feature that is on and has no directory is the first notice of the dashboard, once, naming it and linking the Features panel - before every notice of the legal texts',
	count( $missingFirst ) === 1 && ( $body['notices'][0]['text'] ?? '' ) === '/_admin/dashboard/notice/feature-missing' && $missingFirst[0]['values'] === [ 'Vanished' ] && $missingFirst[0]['link'] === '#features'
	&& count( $legalNotices( $body ) ) > 0 && array_search( $missingFirst[0], $body['notices'], true ) < array_search( $legalNotices( $body )[0], $body['notices'], true ) );
\Nino\Auth::loginUser( $appData, 'nopanels@example.com', 'correct horse battery staple' );
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( '...and an account that may not manage the features is not told of it',
	array_filter( $body['notices'] ?? [], static fn( array $notice ): bool => $notice['text'] === '/_admin/dashboard/notice/feature-missing' ) === [] );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
unset( $appData['./nino/features/all'], $appData['./nino/features/missing'], $appData['./nino/features/rejected'] );
ninoWarnings();

$appData['/nino/modules'] = $legalModulesBefore;
[ , $body ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
check( '...nor is anybody, once the module is off', $legalNotices( $body ) === [] );

// A language added later gets what the module brings for it - once the module
// is active, and the types it brings are there to get their sections
$appData['/nino/modules'] = array_merge( $legalModulesBefore, [ '\\Nino\\Modules\\Legal' ] );
$legalRoutesOut = []; $legalBlacklistOut = []; $legalConfigOut = [];
\Nino\Features::applyUnit( $appData, __DIR__. '/../_nino/Nino/Modules/Legal/install', [ 'de_DE' ], $legalRoutesOut, $legalBlacklistOut, $legalConfigOut, true );
$englishFile = \Nino\Filesystem::path( $appData, '/text/en_US.php' );
$englishBefore = is_file( $englishFile ) === true ? (string) file_get_contents( $englishFile ) : null;
@unlink( $englishFile );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiAddLocale', [ 'locale' => 'en_US' ] );
$englishTexts = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
// What the unit of Legal says is read from its files: no wording is compared here
$legalUnitEnglish = include __DIR__. '/../_nino/Nino/Modules/Legal/install/text/en_US.php';
$legalUnitSections = include __DIR__. '/../_nino/Nino/Modules/Legal/install/elements/privacy.php';
check( 'a language the Legal unit has texts for gets its page details and its versions of the sections with the new file', $status === 200 && ( $body['created'] ?? null ) === true
	&& ( $englishTexts['[[/_nino/webpage/legal/privacy/name]]'] ?? null ) === $legalUnitEnglish['[[/_nino/webpage/legal/privacy/name]]'] && ( $englishTexts['[[/_nino/webpage/legal/privacy/title]]'] ?? null ) === $legalUnitEnglish['[[/_nino/webpage/legal/privacy/title]]']
	&& trim( (string) $legalUnitEnglish['[[/_nino/webpage/legal/privacy/title]]'] ) !== '' && trim( (string) $legalUnitEnglish['[[/_nino/webpage/legal/privacy/name]]'] ) !== ''
	&& $legalUnitEnglish['[[/_nino/webpage/legal/privacy/name]]'] !== ( ( include __DIR__. '/../_nino/Nino/Modules/Legal/install/text/de_DE.php' )['[[/_nino/webpage/legal/privacy/name]]'] ?? '' )
	&& trim( (string) ( $legalUnitSections['en_US']['hosting']['title'] ?? '' ) ) !== ''
	&& ( \Nino\Filesystem::getFileContent( $appData, '/elements/privacy.php', [] )['en_US']['hosting']['title'] ?? null ) === ( $legalUnitSections['en_US']['hosting']['title'] ?? false ) );
$appData['/nino/modules'] = $legalModulesBefore;
if( $englishBefore !== null )
	file_put_contents( $englishFile, $englishBefore );
else
	@unlink( $englishFile );
@unlink( \Nino\Filesystem::path( $appData, '/elements/legal.php' ) );
@unlink( \Nino\Filesystem::path( $appData, '/elements/privacy.php' ) );
@unlink( \Nino\Filesystem::path( $appData, '/templates/page-legal-imprint.tpl' ) );
@unlink( \Nino\Filesystem::path( $appData, '/templates/page-legal-privacy.tpl' ) );
unset( $appData['./nino/elements/cache'] );
$appData['/nino/http/routes'] = $legalRoutes;

// --- the Keys tab names its rows as the Text panel does, and both offer the textfills a field may take ---------------------

echo "Text and Keys - one name for a row, the textfills of a field, a row saved unchanged\n";

\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => $texts + [ '[[/project/company/fillsdemo/name]]' => 'Acme AG', '[[/project/company/fillsdemo/secret]]' => 'Geheim', '[[/project/mail/fillsdemo/sender]]' => 'mail@acme.test' ] );
\Nino\Text::setBlacklisted( $appData, '/project/company/fillsdemo/secret', true );

[ $status, $textBody ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
[ , $keysBody ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
check( 'the Keys tab answers what the rows are named and arranged by - the pages, the names of the templates and of the features, the order the templates read the keys in - and it is what the Text panel answers',
	$status === 200 && isset( $keysBody['pages'], $keysBody['templates'], $keysBody['features'], $keysBody['order'] ) === true
	&& $keysBody['pages'] === $textBody['pages'] && $keysBody['templates'] === $textBody['templates'] && $keysBody['features'] === $textBody['features'] );
check( '...which is one function of the panel, asked for the keys of the answer', array_keys( \Nino\Modules\Text\Admin::naming( $appData, [] ) ) === [ 'order', 'pages', 'templates', 'features' ] );

[ $status, $fillsBody ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiFills' );
$notations = array_column( $fillsBody['fills'] ?? [], 'notation', 'key' );
check( 'text/fills lists the texts a field may take: the keys of the namespaces a text may name, each in the notation of a template with what it says', $status === 200 && ( $notations['/project/company/fillsdemo/name'] ?? '' ) === '[[/project/company/fillsdemo/name]]'
	&& array_column( $fillsBody['fills'], 'value', 'key' )['/project/company/fillsdemo/name'] === 'Acme AG' );
check( '...and no key that is hidden from the workbench, and none outside the namespaces', isset( $notations['/project/company/fillsdemo/secret'] ) === false && isset( $notations['/project/mail/fillsdemo/sender'] ) === false );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', fn( array $texts ): array => $texts + [ '[[/project/company/fillsdemo/name]]' => 'Acme Inc' ] );
[ $status, $inEnglish ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiFills', [ 'locale' => 'en_US' ] );
check( 'the textfills say what each text says in the language of the form that asks - the one it was drawn in - and not in the one the session happens to be in', $status === 200 && array_column( $inEnglish['fills'] ?? [], 'value', 'key' )['/project/company/fillsdemo/name'] === 'Acme Inc' );
[ , $inOther ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiFills', [ 'locale' => 'xx_XX' ] );
[ , $inKeys ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiFills', [ 'locale' => 'en_US' ] );
check( '...a language the site does not have is the language of the session, and the Keys tab takes the language too', $inOther['fills'] === $fillsBody['fills'] && $inKeys['fills'] === $inEnglish['fills'] );
[ $status, $keysFills ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiFills' );
check( 'keys/fills answers the same list under the tab\'s own permission', $status === 200 && $keysFills['fills'] === $fillsBody['fills'] );
[ $status, $none ] = ninoCall( $appData, [ \Nino\Modules\Text\Admin::class, 'apiFills' ], [], null, 403 );
check( 'a request whose status is already 403 (csrf) is answered with nothing', $status === 403 && isset( $none['fills'] ) === false );

// A row saved without a change leaves what is stored as it is: the files of the texts and of the formats, byte for byte
$formatted = \Nino\Text::entry( $appData, '/project/company/fillsdemo/name' );
\Nino\Text::updateMeta( $appData, '/project/company/fillsdemo/name', [ 'format' => 'inline', 'maxlength' => 400 ] );
$stored = static fn( string $file ): string => (string) @file_get_contents( \Nino\Filesystem::path( $appData, $file ) );
$before = [ $stored( '/text/de_DE.php' ), $stored( '/text/global.php' ), $stored( '/text/meta.php' ), $stored( '/text/blacklist.php' ) ];
$group = array_values( array_filter( \Nino\Text::entries( $appData, false ), static fn( array $entry ): bool => str_starts_with( $entry['key'], '/project/company/' ) ) );
$items = array_map( static fn( array $entry ): array => [ 'key' => $entry['key'], 'locale' => $entry['global'] === true ? '*' : 'de_DE', 'value' => $entry['global'] === true ? $entry['values']['*'] : (string) $entry['values']['de_DE'] ], $group );
[ $status ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => $items ] );
check( 'a row sent back as it is stored leaves the files of the texts, the formats and the hidden keys byte for byte as they were', $status === 200 && count( $items ) >= 2
	&& $before === [ $stored( '/text/de_DE.php' ), $stored( '/text/global.php' ), $stored( '/text/meta.php' ), $stored( '/text/blacklist.php' ) ] && $formatted !== null );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $texts ): array => array_diff_key( $texts, array_flip( [ '[[/project/company/fillsdemo/name]]', '[[/project/company/fillsdemo/secret]]', '[[/project/mail/fillsdemo/sender]]' ] ) ) );
\Nino\Text::setBlacklisted( $appData, '/project/company/fillsdemo/secret', false );
\Nino\Text::setMeta( $appData, '/project/company/fillsdemo/name', null, null );

echo "\n";

echo "Text - who may call the three actions of the panel through the dispatcher, and a write of one language leaves the others\n";

/*	What was pinned before: the answers of apiKeys, apiSaveBatch and apiFills called directly (above), a save sent back as it is stored leaving the files byte for byte,
	and in admin-smoke.php an account with no permission at all, and one with the permission of another panel only, turned away from text/keys and text/fills
	(403). What no suite held is the entry the browser calls - Admin::handlePost() - for each of the three actions the Text panel reads and writes through: with no
	session, with a token the guard refused, with a role that does not hold /_admin/text/manage and with one that does; and that a savebatch of ONE item for ONE
	language changes that language's file and no other (the panel saves one request for each language it changed, and relies on it)	*/
$post = static function( string $action, array $data = [] ) use ( &$appData ): array {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	return [ $status, $body ];
};
$stored = static fn( string $file ): string => (string) @file_get_contents( \Nino\Filesystem::path( $appData, $file ) );
$files = static fn(): array => [ '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php', '/text/global.php', '/text/meta.php', '/text/blacklist.php' ];
$snapshot = static function() use ( $stored, $files ): array { return array_map( $stored, $files() ); };

$KEY = '/project/company/onelang/title';
$asks = [
	'text/keys'				=> [],
	'text/fills'			=> [ 'locale' => 'de_DE' ],
	'text/savebatch'	=> [ 'items' => [ [ 'key' => $KEY, 'locale' => 'de_DE', 'value' => 'Titel' ] ] ],
];

foreach( [ 'de_DE' => 'Titel', 'en_US' => 'Title', 'fr_FR' => 'Titre' ] as $locale => $value )
	\Nino\Filesystem::mutate( $appData, '/text/'. $locale. '.php', fn( array $texts ): array => $texts + [ '[['. $KEY. ']]' => $value ] );

// No session: 401, the code "session", nothing written
$signedOut = $appData;
unset( $signedOut['./nino/auth/current'] );
$bad = [];
foreach( $asks as $action => $data ) {
	$was = $snapshot();
	[ $status, $body ] = ninoCall( $signedOut, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	if( $status !== 401 || ( $body['code'] ?? '' ) !== 'session' || $snapshot() !== $was )
		$bad[] = $action. ': '. $status;
}
check( 'with no session every one of the three actions is 401 with the code "session", and writes nothing'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] );

// A token the guard refused: 403, the code "csrf", the action is not called
$bad = [];
foreach( $asks as $action => $data ) {
	$was = $snapshot();
	$_POST['action'] = $action;
	$_POST['data'] = json_encode( $data );
	$refused = [ '/nino/http/response' => [ 'statusCode' => 403, 'body' => false ], './nino/csrf/blocked' => true ];
	\Nino\Admin\Admin::handlePost( $appData, $refused );
	if( $refused['/nino/http/response']['statusCode'] !== 403 || ( $refused['/nino/http/response']['body']['code'] ?? '' ) !== 'csrf' || $snapshot() !== $was )
		$bad[] = $action. ': '. $refused['/nino/http/response']['statusCode'];
}
check( 'the dispatcher respects a request the token guard refused (it arrives marked blocked): 403 with the code "csrf" for the three actions, even for full access, and the action is not called'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] );

// An account whose role does not hold the door of the panel
ninoUser( $appData, 'plain@example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM ], 'plain password' );
$bad = [];
foreach( $asks as $action => $data ) {
	$was = $snapshot();
	[ $status, $body ] = $post( $action, $data );
	if( $status !== 403 || isset( $body['keys'] ) === true || isset( $body['fills'] ) === true || isset( $body['results'] ) === true || $snapshot() !== $was )
		$bad[] = $action. ': '. $status;
}
check( 'without /_admin/text/manage every one of the three actions is 403 - no keys, no fills, no results - and nothing is written'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] );

// An account whose role holds it
ninoUser( $appData, 'texter@example.com', [ \Nino\Modules\Text\Admin::MANAGE_PERM ], 'texter password' );
[ $status, $keys ] = $post( 'text/keys' );
check( 'with /_admin/text/manage text/keys is 200 and answers the keys, the languages and what the rows are named by', $status === 200 && is_array( $keys['keys'] ?? null ) === true && in_array( $KEY, array_column( $keys['keys'], 'key' ), true ) === true && isset( $keys['locales'], $keys['order'], $keys['templates'] ) === true );
[ $status, $fills ] = $post( 'text/fills', [ 'locale' => 'en_US' ] );
check( '...text/fills is 200 and lists the texts a field may take, in the language that is asked', $status === 200 && is_array( $fills['fills'] ?? null ) === true && array_column( $fills['fills'], 'value', 'key' )[$KEY] === 'Title' );

// A savebatch of one item for one language writes that language's file and no other
$before = $snapshot();
[ $status, $body ] = $post( 'text/savebatch', [ 'items' => [ [ 'key' => $KEY, 'locale' => 'de_DE', 'value' => 'Neuer Titel', 'was' => 'Titel' ] ] ] );
$after = $snapshot();
check( '...text/savebatch is 200 and answers by key: the item written, with the value it kept', $status === 200 && ( $body['results'][$KEY]['ok'] ?? false ) === true && ( $body['results'][$KEY]['value'] ?? '' ) === 'Neuer Titel' );
check( 'a savebatch of ONE item for ONE language writes that language: its file holds the new text', \Nino\Text::entry( $appData, $KEY )['values']['de_DE'] === 'Neuer Titel' && $after[0] !== $before[0] );
check( '...and leaves the files of the other languages, the common texts, the formats and the hidden keys byte for byte as they were', array_slice( $after, 1 ) === array_slice( $before, 1 ) );

$before = $snapshot();
[ $status ] = $post( 'text/savebatch', [ 'items' => [ [ 'key' => $KEY, 'locale' => 'en_US', 'value' => 'New title', 'was' => 'Title' ] ] ] );
$after = $snapshot();
check( 'the next language, in a request of its own, is written the same way: its file changes, the one written before and the rest stay', $status === 200 && $after[1] !== $before[1] && $after[0] === $before[0] && array_slice( $after, 2 ) === array_slice( $before, 2 )
	&& \Nino\Text::entry( $appData, $KEY )['values']['en_US'] === 'New title' && \Nino\Text::entry( $appData, $KEY )['values']['de_DE'] === 'Neuer Titel' );

// Two items of one key in one request are one answer: the reason the panel sends one request for each language
[ $status, $body ] = $post( 'text/savebatch', [ 'items' => [ [ 'key' => $KEY, 'locale' => 'de_DE', 'value' => 'A' ], [ 'key' => $KEY, 'locale' => 'fr_FR', 'value' => 'B' ] ] ] );
check( 'the answer is keyed by the key: two items of one key in one request are ONE result, which is why a language is a request of its own', $status === 200 && count( $body['results'] ?? [] ) === 1 );

foreach( [ 'de_DE', 'en_US', 'fr_FR' ] as $locale )
	\Nino\Filesystem::mutate( $appData, '/text/'. $locale. '.php', fn( array $texts ): array => array_diff_key( $texts, [ '[['. $KEY. ']]' => 1 ] ) );

echo "\n";

echo "Text Keys - who may call the nine actions through the dispatcher, and a save with the values a key has leaves every file byte for byte\n";

/*	What was pinned before: each of the nine actions of \Nino\Modules\Text\Keys called directly (above), their answers and refusals, the format and the limit of a key,
	and in admin-smoke.php an account with no permission at all and one with the permission of another panel only turned away from keys/list. What no suite held is the
	entry the browser calls - Admin::handlePost() - for each of the nine: with no session, with a token the guard refused, with a role that holds /_admin/text/manage and
	not /_admin/keys/manage (the Text panel's door is not the tab's), and with the right of the tab; and that keys/save, posted with the five values a key already
	has - which the record of a key does for a key whose shape was not changed, and the panel is built never to do - writes no file at all	*/
$keyPost = static function( string $action, array $data = [] ) use ( &$appData ): array {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	return [ $status, $body ];
};
$keyFiles = static fn(): array => [ '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php', '/text/global.php', '/text/meta.php', '/text/blacklist.php' ];
$keySnapshot = static function() use ( &$appData, $keyFiles ): array { return array_map( static fn( string $file ): string => (string) @file_get_contents( \Nino\Filesystem::path( $appData, $file ) ), $keyFiles() ); };

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status ] = $keyPost( 'keys/create', [ 'key' => '/project/company/keysdemo/title', 'global' => false, 'value' => 'Titel', 'values' => [ 'de_DE' => 'Titel', 'en_US' => 'Title', 'fr_FR' => 'Titre' ] ] );
check( 'a key to ask about is made, with a text in each of the three languages', $status === 200 && \Nino\Text::entry( $appData, '/project/company/keysdemo/title' ) !== null );

$KK = '/project/company/keysdemo/title';
$keyActions = [
	'keys/list'				=> [],
	'keys/fills'			=> [ 'locale' => 'de_DE' ],
	'keys/create'			=> [ 'key' => '/project/company/keysdemo/made', 'global' => false, 'value' => 'Made', 'values' => [ 'de_DE' => 'Made' ] ],
	'keys/save'				=> [ 'key' => $KK, 'global' => false, 'blacklisted' => true, 'format' => 'inline', 'maxlength' => 300 ],
	'keys/savebatch'	=> [ 'items' => [ [ 'key' => $KK, 'locale' => 'de_DE', 'value' => 'Neu' ] ] ],
	'keys/rename'			=> [ 'key' => $KK, 'newKey' => '/project/company/keysdemo/renamed' ],
	'keys/delete'			=> [ 'key' => $KK ],
	'keys/scan'				=> [],
	'keys/scanapply'	=> [ 'rows' => [ [ 'key' => '/project/company/keysdemo/ignored', 'value' => 'x', 'ignore' => false ] ], 'locale' => 'de_DE' ],
];

// No session: 401, the code "session", nothing written
$signedOut = $appData;
unset( $signedOut['./nino/auth/current'] );
$bad = [];
foreach( $keyActions as $action => $data ) {
	$was = $keySnapshot();
	[ $status, $body ] = ninoCall( $signedOut, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	if( $status !== 401 || ( $body['code'] ?? '' ) !== 'session' || $keySnapshot() !== $was )
		$bad[] = $action. ': '. $status;
}
check( 'with no session every one of the nine actions is 401 with the code "session", and writes nothing'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] && count( $keyActions ) === 9 );

// A token the guard refused: 403, the code "csrf", the action is not called
$bad = [];
foreach( $keyActions as $action => $data ) {
	$was = $keySnapshot();
	$_POST['action'] = $action;
	$_POST['data'] = json_encode( $data );
	$refused = [ '/nino/http/response' => [ 'statusCode' => 403, 'body' => false ], './nino/csrf/blocked' => true ];
	\Nino\Admin\Admin::handlePost( $appData, $refused );
	if( $refused['/nino/http/response']['statusCode'] !== 403 || ( $refused['/nino/http/response']['body']['code'] ?? '' ) !== 'csrf' || $keySnapshot() !== $was )
		$bad[] = $action. ': '. $refused['/nino/http/response']['statusCode'];
}
check( 'the dispatcher respects a request the token guard refused: 403 with the code "csrf" for the nine actions, even for full access, and the action is not called'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] );

// An account that holds the door of the Text panel and not the right of the tab
ninoUser( $appData, 'textonly@example.com', [ \Nino\Modules\Text\Admin::MANAGE_PERM ], 'textonly password' );
$bad = [];
foreach( $keyActions as $action => $data ) {
	$was = $keySnapshot();
	[ $status, $body ] = $keyPost( $action, $data );
	if( $status !== 403 || isset( $body['keys'] ) === true || isset( $body['fills'] ) === true || isset( $body['missing'] ) === true || isset( $body['results'] ) === true || $keySnapshot() !== $was )
		$bad[] = $action. ': '. $status;
}
check( 'with /_admin/text/manage and not /_admin/keys/manage every one of the nine actions is 403 - no keys, no fills, no scan, no results - and nothing is written'. ( $bad === [] ? '' : ' - '. implode( ', ', $bad ) ), $bad === [] );
$keysRefused = [];
foreach( [ '/_nino/webpage/contact/name', '/_admin/legacy/word/name', $KK ] as $keysTarget ) {
	$was = $keySnapshot();
	[ $status, $body ] = $keyPost( 'keys/delete', [ 'key' => $keysTarget ] );
	$keysRefused[] = [ $status, $body, $keySnapshot() === $was ];
}
check( 'without the right of the tab keys/delete of a key of the system is answered as the delete of any other key is: 403, the code not_allowed, nothing of the target in it, nothing written', $keysRefused[0][0] === 403 && ( $keysRefused[0][1]['code'] ?? '' ) === 'not_allowed' && $keysRefused[0] === $keysRefused[1] && $keysRefused[0] === $keysRefused[2] && $keysRefused[0][2] === true );
check( '...the right of the tab is the one of \Nino\Modules\Text\Keys, and it is not the right of the Text panel', \Nino\Modules\Text\Keys::MANAGE_PERM === '/_admin/keys/manage' && \Nino\Modules\Text\Keys::MANAGE_PERM !== \Nino\Modules\Text\Admin::MANAGE_PERM );

// An account that holds the right of the tab: every action answers, and does what it is for
ninoUser( $appData, 'keysright@example.com', [ \Nino\Modules\Text\Keys::MANAGE_PERM ], 'keys right password' );
[ $status, $body ] = $keyPost( 'keys/list' );
check( 'with /_admin/keys/manage keys/list is 200 and answers the keys - the hidden ones too -, the languages, the categories a key can be made in and what the rows are named by',
	$status === 200 && in_array( $KK, array_column( $body['keys'], 'key' ), true ) === true && isset( $body['locales'], $body['categories'], $body['order'], $body['templates'], $body['selectedLocale'] ) === true );
[ $status, $body ] = $keyPost( 'keys/fills', [ 'locale' => 'en_US' ] );
check( '...keys/fills is 200 and lists the texts a field may take, in the language that is asked', $status === 200 && is_array( $body['fills'] ?? null ) === true && array_column( $body['fills'], 'value', 'key' )[$KK] === 'Title' );
[ $status ] = $keyPost( 'keys/create', $keyActions['keys/create'] );
check( '...keys/create makes the key, with its text in the language it was given', $status === 200 && ( \Nino\Text::entry( $appData, '/project/company/keysdemo/made' )['values']['de_DE'] ?? '' ) === 'Made' );
[ $status ] = $keyPost( 'keys/save', $keyActions['keys/save'] );
$entry = \Nino\Text::entry( $appData, $KK );
check( '...keys/save writes the shape of the key: hidden, the format, the limit', $status === 200 && $entry['blacklisted'] === true && $entry['format'] === 'inline' && $entry['formatSet'] === true && $entry['maxlength'] === 300 && $entry['maxlengthSet'] === true );
[ $status, $body ] = $keyPost( 'keys/savebatch', $keyActions['keys/savebatch'] );
check( '...keys/savebatch writes the text of one language and answers by key', $status === 200 && ( $body['results'][$KK]['ok'] ?? false ) === true && \Nino\Text::entry( $appData, $KK )['values']['de_DE'] === 'Neu' && \Nino\Text::entry( $appData, $KK )['values']['en_US'] === 'Title' );
[ $status ] = $keyPost( 'keys/rename', $keyActions['keys/rename'] );
check( '...keys/rename moves the key with its texts', $status === 200 && \Nino\Text::entry( $appData, $KK ) === null && ( \Nino\Text::entry( $appData, '/project/company/keysdemo/renamed' )['values']['de_DE'] ?? '' ) === 'Neu' );
[ $status ] = $keyPost( 'keys/delete', [ 'key' => '/project/company/keysdemo/renamed' ] );
check( '...keys/delete takes the key away in every language', $status === 200 && \Nino\Text::entry( $appData, '/project/company/keysdemo/renamed' ) === null );
[ $status, $body ] = $keyPost( 'keys/scan' );
check( '...keys/scan answers what the templates read and nobody has written yet, and writes nothing', $status === 200 && is_array( $body['missing'] ?? null ) === true );
[ $status, $body ] = $keyPost( 'keys/scanapply', [ 'rows' => [], 'locale' => 'de_DE' ] );
check( '...keys/scanapply answers what it did: created, ignored, left for later', $status === 200 && isset( $body['created'], $body['ignored'], $body['skipped'] ) === true && $body['created'] === 0 );

// keys/save with the five values a key has
$shapes = [
	'a key as it was made'						=> [ '/project/company/keysdemo/plain', false, null, null, false ],
	'a key with a format and a limit set'		=> [ '/project/company/keysdemo/set', false, 'inline', 400, false ],
	'a key that is hidden'						=> [ '/project/company/keysdemo/hidden', false, null, null, true ],
	'a key that is one text for all languages'	=> [ '/project/company/keysdemo/global', true, null, null, false ],
	'a global key that is hidden, with both set'	=> [ '/project/company/keysdemo/globalset', true, 'lines', 120, true ],
];
$kept = [];
foreach( $shapes as $label => [ $key, $global, $format, $limit, $hidden ] ) {
	$text = 'Text of '. basename( $key );
	[ $status ] = $keyPost( 'keys/create', [ 'key' => $key, 'global' => $global, 'value' => $text, 'values' => $global === true ? [] : [ 'de_DE' => $text, 'en_US' => $text. ' en', 'fr_FR' => $text. ' fr' ] ] );
	if( $format !== null || $limit !== null || $hidden === true )
		[ $status ] = $keyPost( 'keys/save', [ 'key' => $key, 'global' => $global, 'blacklisted' => $hidden, 'format' => $format ?? 'auto', 'maxlength' => $limit ] );

	$entry = \Nino\Text::entry( $appData, $key );
	$was = $keySnapshot();
	[ $status ] = $keyPost( 'keys/save', [ 'key' => $key, 'global' => $entry['global'], 'blacklisted' => $entry['blacklisted'], 'format' => $entry['formatSet'] === true ? $entry['format'] : 'auto', 'maxlength' => $entry['maxlengthSet'] === true ? $entry['maxlength'] : null ] );
	$kept[$label] = [ $status, $keySnapshot() === $was, $entry['blacklisted'] === $hidden && $entry['global'] === $global ];
}
check( 'keys/save posted with the five values a key already has - global, hidden, format as it is set or "auto", limit as it is set or null - leaves global.php, every language file, meta.php and blacklist.php byte for byte, for every shape a key can have'.
	( array_filter( $kept, static fn( array $answer ): bool => $answer !== [ 200, true, true ] ) === [] ? '' : ' - '. implode( ', ', array_keys( array_filter( $kept, static fn( array $answer ): bool => $answer !== [ 200, true, true ] ) ) ) ), array_filter( $kept, static fn( array $answer ): bool => $answer !== [ 200, true, true ] ) === [] && count( $kept ) === count( $shapes ) );

foreach( array_column( $shapes, 0 ) as $key )
	$keyPost( 'keys/delete', [ 'key' => $key ] );

echo "A text longer than its limit - counted as the field counts it, refused, and never cut\n";

\Nino\Auth::logoutUser( $appData );
ninoUser( $appData, 'limits@example.com' );

$rules = json_decode( (string) file_get_contents( __DIR__. '/fixtures/text-rules.json' ), true );
$lengths = is_array( $rules['lengths'] ?? null ) === true ? $rules['lengths'] : [];
$wrongLength = array_filter( $lengths, static fn( array $row ): bool => \Nino\Text::length( $row['text'], $row['format'] ) !== $row['count'] );
check( 'Text::length() counts every text of the table the script counts, in the unit of the browser: an emoji is two, a family of emoji eight, a line break one, the tags of a text with markup none'. ( $wrongLength === [] ? '' : ' - not '. implode( ', ', array_map( static fn( array $row ): string => json_encode( $row['text'] ), $wrongLength ) ) ),
	count( $lengths ) > 25 && $wrongLength === [] && \Nino\Text::length( 'x', true ) === 1 && \Nino\Text::visibleLength( "\u{1F600}" ) === 1 );

$limitKeys = [ 'plain' => '/project/company/limits/plain', 'inline' => '/project/company/limits/inline', 'lines' => '/project/company/limits/lines', 'blocks' => '/project/company/limits/blocks' ];
foreach( $limitKeys as $format => $limitKey ) {
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $limitKey, 'global' => false, 'value' => 'x' ] );
	\Nino\Text::setMeta( $appData, $limitKey, $format, 150 );
	\Nino\Text::saveBatch( $appData, array_map( static fn( string $locale ): array => [ 'key' => $limitKey, 'locale' => $locale, 'value' => 'x' ], [ 'de_DE', 'en_US', 'fr_FR' ] ), false );
}

// Each text of the table, at one under, at and one over its count as the limit: the first two are written, the third is refused with the limit and the length, and the files are as they were
$wrongSave = [];
$limitFiles = static fn(): string => md5( (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/de_DE.php' ) ) ). md5( (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/en_US.php' ) ) );
foreach( array_filter( $lengths, static fn( array $row ): bool => $row['kept'] === true ) as $row ) {

	$limitKey = $limitKeys[$row['format']];

	foreach( [ 1, 0, -1 ] as $room ) {

		\Nino\Text::setMeta( $appData, $limitKey, $row['format'], max( 1, $row['count'] + $room ) );
		$before = $limitFiles();
		[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $limitKey, 'locale' => 'de_DE', 'value' => $row['text'] ] ] ] );
		$result = $body['results'][$limitKey] ?? [];

		$right = $room >= 0
			? ( $result['ok'] ?? false ) === true && ( $result['limit'] ?? 0 ) === max( 1, $row['count'] + $room )
			: ( $result['ok'] ?? true ) === false && ( $result['code'] ?? '' ) === 'text_too_long' && ( $result['params'] ?? [] ) === [ $row['count'] - 1, $row['count'] ] && ( $result['locale'] ?? '' ) === 'de_DE' && $limitFiles() === $before;

		if( $right === false )
			$wrongSave[] = $row['format']. ' '. json_encode( $row['text'] ). ' '. $room;

		callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $limitKey, 'locale' => 'de_DE', 'value' => 'x' ] ] ] );
	}
}
check( 'every text of the table is written at its limit and one under it, and refused one over it with text_too_long, the limit and the length it has and the language - in the four formats, the files as they were'. ( $wrongSave === [] ? '' : ' - not '. implode( ', ', array_slice( $wrongSave, 0, 6 ) ) ), $wrongSave === [] );

// What is counted is what the field shows after the save: a text with markup in a plain field is its words, the quotes are the characters they are
\Nino\Text::setMeta( $appData, $limitKeys['plain'], 'plain', 8 );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $limitKeys['plain'], 'locale' => 'de_DE', 'value' => '<b>123456</b> "' ] ] ] );
[ , $over ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $limitKeys['plain'], 'locale' => 'de_DE', 'value' => '<b>1234567</b> "' ] ] ] );
check( 'a plain text is counted as it is stored and typed: what strip_tags takes away and a quote written as an entity are counted as the field will show them after the save', ( $body['results'][$limitKeys['plain']]['ok'] ?? false ) === true
	&& ( $over['results'][$limitKeys['plain']]['params'] ?? [] ) === [ 8, 9 ] );

// A text that is longer than its limit already: written as long as it does not get longer, in the language that holds it only
$overKey = $limitKeys['plain'];
\Nino\Text::setMeta( $appData, $overKey, 'plain', 10 );
\Nino\Text::saveBatch( $appData, [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => str_repeat( 'x', 30 ) ] ], false );
$entry = \Nino\Text::entry( $appData, $overKey );
check( 'the entry names, for each language, what it may hold: the limit, and the text it already has where that is longer - and the limit of the key is what it was', $entry['limits'] === [ 'de_DE' => 30, 'en_US' => 10, 'fr_FR' => 10 ] && $entry['keyLimit'] === 10 && $entry['maxlength'] === 30 && $entry['maxlengthSet'] === true );
$ask = static function( string $locale, string $value, string $class = \Nino\Modules\Text\Admin::class ) use ( &$appData, $overKey ): array {
	[ , $body ] = callDev( $appData, $class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $overKey, 'locale' => $locale, 'value' => $value ] ] ] );
	return $body['results'][$overKey] ?? [];
};
check( 'a text that is over its limit is written as it is, and one character shorter', $ask( 'de_DE', str_repeat( 'y', 30 ) )['ok'] === true && ( $answer = $ask( 'de_DE', str_repeat( 'z', 29 ) ) )['ok'] === true && $answer['limit'] === 29 );
$answer = $ask( 'de_DE', str_repeat( 'z', 30 ) );
check( '...and not longer than it was: once shortened, the limit of the language is the shorter one', $answer['ok'] === false && $answer['code'] === 'text_too_long' && $answer['params'] === [ 29, 30 ] && \Nino\Text::entry( $appData, $overKey )['limits']['de_DE'] === 29 );
$answer = $ask( 'en_US', str_repeat( 'q', 11 ) );
check( 'another language of the key has the limit of the key, whatever the first holds', $answer['ok'] === false && $answer['params'] === [ 10, 11 ] && $ask( 'en_US', str_repeat( 'q', 10 ) )['ok'] === true );
$answer = $ask( 'de_DE', str_repeat( 'z', 29 ), \Nino\Modules\Text\Keys::class );
check( 'the Text Keys tab asks the same: written as it is, and refused one longer', $answer['ok'] === true && $ask( 'de_DE', str_repeat( 'z', 31 ), \Nino\Modules\Text\Keys::class )['code'] === 'text_too_long' );

// A batch: the item that is refused writes nothing and the others are written as the batch writes them; one key in two languages says it where either was refused
\Nino\Text::setMeta( $appData, $overKey, 'plain', 10 );
$otherKey = $limitKeys['inline'];
\Nino\Text::setMeta( $appData, $otherKey, 'inline', 20 );
$globalKey = '/project/company/limits/global';
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $globalKey, 'global' => true, 'value' => 'g' ] );
\Nino\Text::setMeta( $appData, $globalKey, 'plain', 5 );
$beforeFiles = [ $limitFiles(), md5( (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/global.php' ) ) ) ];
callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $otherKey, 'locale' => 'de_DE', 'value' => 'This one is much too long for it' ], [ 'key' => $globalKey, 'locale' => '*', 'value' => 'abcdef' ] ] ] );
check( 'a batch of refused items leaves every text file byte for byte as it was', [ $limitFiles(), md5( (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/global.php' ) ) ) ] === $beforeFiles );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => $overKey, 'locale' => 'en_US', 'value' => 'ok' ],
	[ 'key' => $otherKey, 'locale' => 'de_DE', 'value' => 'This one is much too long for it' ],
	[ 'key' => $globalKey, 'locale' => '*', 'value' => 'abcdef' ],
] ] );
$enNow = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
$deNow = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'a batch with two refused items writes the one that is within its limit and nothing of the others', $status === 200 && ( $body['results'][$overKey]['ok'] ?? false ) === true && $enNow['[['. $overKey. ']]'] === 'ok'
	&& ( $body['results'][$otherKey]['code'] ?? '' ) === 'text_too_long' && ( $body['results'][$otherKey]['params'] ?? [] ) === [ 20, 32 ] && $deNow['[['. $otherKey. ']]'] === 'x'
	&& ( $body['results'][$globalKey]['code'] ?? '' ) === 'text_too_long' && ( $body['results'][$globalKey]['params'] ?? [] ) === [ 5, 6 ] && ( $body['results'][$globalKey]['locale'] ?? '' ) === '*'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[['. $globalKey. ']]'] === 'g' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'fine' ],
	[ 'key' => $overKey, 'locale' => 'fr_FR', 'value' => 'this is longer than ten' ],
] ] );
check( 'one key in two languages, one of them too long: the key says so, with the language, and the other language is written', ( $body['results'][$overKey]['code'] ?? '' ) === 'text_too_long' && ( $body['results'][$overKey]['locale'] ?? '' ) === 'fr_FR'
	&& \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $overKey. ']]'] === 'fine' );

// The ones that do not ask for it - a feature that writes through the public API, the import of a translation - write what they always wrote
\Nino\Text::setMeta( $appData, $overKey, 'plain', 10 );
$bare = \Nino\Text::saveBatch( $appData, [ [ 'key' => $overKey, 'locale' => 'en_US', 'value' => str_repeat( 'w', 300 ) ] ], false );
$put = \Nino\Text::put( $appData, [ $overKey => [ 'fr_FR' => str_repeat( 'v', 300 ) ] ] );
$enNow = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] )['[['. $overKey. ']]'];
$frNow = \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] )['[['. $overKey. ']]'];
check( 'Text::saveBatch() without the limit asked for and Text::put() write a text over the limit of its key, as a feature that calls them always has', ( $bare[$overKey]['ok'] ?? false ) === true && strlen( $enNow ) === 300 && is_array( $put ) === true && strlen( $frNow ) === 300 );
[ , $exported ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiExport' );
$exported['text'][$overKey] = str_repeat( 'u', 60 );
[ $status, $imported ] = callDev( $appData, \Nino\Modules\Language\Translations::class, 'apiImport', [ 'targetLocale' => 'de_DE', 'translation' => $exported ] );
check( 'the import of a translation writes a text over the limit of its key too', $status === 200 && strlen( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $overKey. ']]'] ) === 60 );

// What is not cut: a text the hard byte limit would cut is refused as too long by the panel
\Nino\Text::setMeta( $appData, $overKey, 'plain', 10 );
\Nino\Text::saveBatch( $appData, [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'short' ], [ 'key' => $overKey, 'locale' => 'en_US', 'value' => 'short' ], [ 'key' => $overKey, 'locale' => 'fr_FR', 'value' => 'short' ] ], false );
$answer = $ask( 'de_DE', str_repeat( 'a', 25000 ) );
check( 'a text of 25000 characters is refused as it is, with its length: nothing is cut to the hard limit of the file', $answer['ok'] === false && $answer['code'] === 'text_too_long' && $answer['params'] === [ 10, 25000 ]
	&& \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $overKey. ']]'] === 'short' );

// One key in two languages, the refused one first: the answer is the refusal, with its language, and the language that fits is written all the same
\Nino\Text::setMeta( $appData, $overKey, 'plain', 10 );
\Nino\Text::saveBatch( $appData, [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'alt' ], [ 'key' => $overKey, 'locale' => 'fr_FR', 'value' => 'alt' ] ], false );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => $overKey, 'locale' => 'fr_FR', 'value' => 'this is longer than ten' ],
	[ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'neu' ],
] ] );
check( 'one key in two languages, the one that is too long named first: the key answers with the refusal and its language, and the language named second is written', ( $body['results'][$overKey]['code'] ?? '' ) === 'text_too_long'
	&& ( $body['results'][$overKey]['locale'] ?? '' ) === 'fr_FR' && \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $overKey. ']]'] === 'neu' && \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] )['[['. $overKey. ']]'] === 'alt' );

// A text that was written by another since its editor read it is the conflict of that, whatever its length
$deBeforeStale = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'much too long for the key', 'was' => 'not what is stored' ] ] ] );
check( 'a text that is too long and read as something else than what is stored is answered as changed, with no limit in the answer, and the length is asked after the conflict is settled', ( $body['results'][$overKey]['error'] ?? '' ) === 'changed' && array_key_exists( 'limit', $body['results'][$overKey] ) === false && array_key_exists( 'keyLimit', $body['results'][$overKey] ) === false && \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) === $deBeforeStale );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'much too long for the key', 'was' => 'neu' ] ] ] );
check( '...and read as what is stored it is refused as too long', ( $body['results'][$overKey]['code'] ?? '' ) === 'text_too_long' );

// A global key is read by its star: its limit, an emoji counted as two, and what a written one answers
$starKey = '/project/company/limits/star';
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $starKey, 'global' => true, 'value' => 'g' ] );
\Nino\Text::setMeta( $appData, $starKey, 'plain', 4 );
$star = \Nino\Text::entry( $appData, $starKey );
[ , $ok ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $starKey, 'locale' => '*', 'value' => "\u{1F600}\u{1F600}" ] ] ] );
[ , $no ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $starKey, 'locale' => '*', 'value' => "\u{1F600}\u{1F600}\u{1F600}" ] ] ] );
check( 'a global key is read by its star: two emoji fit its limit of 4, three are refused with their 6, and a written one answers its limit and the limit of the key', array_keys( $star['limits'] ) === [ '*' ] && ( $star['limits']['*'] ?? 0 ) === 4
	&& ( $ok['results'][$starKey]['ok'] ?? false ) === true && ( $ok['results'][$starKey]['limit'] ?? 0 ) === 4 && ( $ok['results'][$starKey]['keyLimit'] ?? 0 ) === 4
	&& ( $no['results'][$starKey]['params'] ?? [] ) === [ 4, 6 ] && ( $no['results'][$starKey]['locale'] ?? '' ) === '*' && array_key_exists( 'limit', $no['results'][$starKey] ) === false && array_key_exists( 'keyLimit', $no['results'][$starKey] ) === false );

// ...whichever language the item names for it: a global key has the one limit, which counts an emoji as two, and so does maxlength
\Nino\Text::setMeta( $appData, $starKey, 'plain', 2 );
\Nino\Text::saveBatch( $appData, [ [ 'key' => $starKey, 'locale' => '*', 'value' => "\u{1F600}\u{1F600}\u{1F600}" ] ], false );
$starAfter = \Nino\Text::entry( $appData, $starKey );
[ , $named ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $starKey, 'locale' => 'de_DE', 'value' => "\u{1F600}\u{1F600}\u{1F600}" ] ] ] );
check( 'the limit of a global key is the one of its star, named whichever language the item carries: three emoji over a limit of 2 are written as long as they do not grow, and maxlength counts them as six, as the field does',
	$starAfter['limits'] === [ '*' => 6 ] && $starAfter['maxlength'] === 6 && ( $named['results'][$starKey]['ok'] ?? false ) === true && ( $named['results'][$starKey]['limit'] ?? 0 ) === 6 && ( $named['results'][$starKey]['keyLimit'] ?? 0 ) === 2 );
\Nino\Text::setMeta( $appData, $starKey, 'plain', 4 );

// The limit a written text answers is the one entries() gives afterwards - a set limit, a derived one that rises, one that falls with the longest text, a global key - without a second read
$answered = [];
$autoKey = '/project/company/limits/auto';
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $autoKey, 'global' => false, 'value' => 'x' ] );
\Nino\Text::saveBatch( $appData, array_map( static fn( string $locale ): array => [ 'key' => $autoKey, 'locale' => $locale, 'value' => 'x' ], [ 'de_DE', 'en_US', 'fr_FR' ] ), false );
foreach( [ [ $autoKey, 'de_DE', str_repeat( 'a', 140 ), 'derived limit rises' ], [ $autoKey, 'de_DE', str_repeat( 'b', 280 ), 'derived limit rises a second time' ], [ $autoKey, 'de_DE', str_repeat( 'c', 40 ), 'derived limit falls with the longest text' ], [ $autoKey, 'en_US', 'short', 'derived limit is the other language\'s longest text' ], [ $autoKey, 'de_DE', str_repeat( 'ä', 100 ), 'derived limit counts bytes' ], [ $limitKeys['plain'], 'en_US', 'short', 'set limit' ], [ $starKey, '*', "\u{1F600}", 'global key' ] ] as [ $answerKey, $answerLocale, $answerText, $answerLabel ] ) {
	[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $answerKey, 'locale' => $answerLocale, 'value' => $answerText ] ] ] );
	$result = $body['results'][$answerKey] ?? [];
	$afterwards = \Nino\Text::entry( $appData, $answerKey );
	if( ( $result['ok'] ?? false ) !== true || ( $result['limit'] ?? -1 ) !== $afterwards['limits'][$answerLocale] || ( $result['keyLimit'] ?? -1 ) !== $afterwards['keyLimit'] )
		$answered[] = $answerLabel. ' '. json_encode( [ $result['limit'] ?? null, $result['keyLimit'] ?? null, $afterwards['limits'][$answerLocale], $afterwards['keyLimit'] ] );
}
check( 'what a written text answers as the limit of its language and of its key is what entries() says of the files afterwards, for a set limit, a derived one that rises and one that falls, and a global key'. ( $answered === [] ? '' : ' - not '. implode( ', ', $answered ) ), $answered === [] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $autoKey ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $starKey ] );

// A text with markup that does not fit the file: refused whole and never half stored; one that fits once sanitised is written whole
$sanitiseWhole = new ReflectionMethod( \Nino\Text::class, '_sanitize' );
$hardBytes = (int) ( new ReflectionClassConstant( '\Nino\Text', 'HARD_MAXLENGTH' ) )->getValue();
$blocksKey = $limitKeys['blocks'];
\Nino\Text::setMeta( $appData, $blocksKey, 'blocks', 5000 );
$links = static fn( int $count ): string => implode( '', array_map( static fn( int $at ): string => '<p><a href="https://example.com/a/very/long/path/of/a/page/that/goes/on/and/on/'. $at. '">word</a></p>', range( 1, $count ) ) );
$fits = 1;
while( strlen( $sanitiseWhole->invoke( null, $links( $fits + 1 ), 'blocks', null ) ) <= $hardBytes )
	$fits++;
$bigFile = static fn(): string => (string) file_get_contents( \Nino\Filesystem::path( $appData, '/text/de_DE.php' ) );
$beforeBig = $bigFile();
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $links( $fits ) ] ] ] );
$storedBig = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $blocksKey. ']]'];
check( 'a text with markup whose stored form is just within the 20000 bytes of the file is written whole, byte for byte: every link is kept', ( $body['results'][$blocksKey]['ok'] ?? false ) === true && $storedBig === $sanitiseWhole->invoke( null, $links( $fits ), 'blocks', null )
	&& substr_count( $storedBig, '<a ' ) === $fits && strlen( $storedBig ) <= $hardBytes && strlen( $storedBig ) > $hardBytes - 200 );
$beforeBig = $bigFile();
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $links( $fits + 1 ) ] ] ] );
$refusal = $body['results'][$blocksKey] ?? [];
check( 'one link more and the text does not fit: it is refused with text_too_large, its size and the limit of the file and its language, and nothing of it is written - the file is as it was and no link is lost', ( $refusal['code'] ?? '' ) === 'text_too_large'
	&& ( $refusal['params'][1] ?? 0 ) === $hardBytes && ( $refusal['params'][0] ?? 0 ) > $hardBytes && ( $refusal['locale'] ?? '' ) === 'de_DE' && $bigFile() === $beforeBig );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $links( $fits + 1 ) ] ] ] );
check( '...in the Text Keys tab as well', ( $body['results'][$blocksKey]['code'] ?? '' ) === 'text_too_large' && $bigFile() === $beforeBig );

// What the editor sends: a non-breaking space is &nbsp;, six bytes where it is stored as two - more than the file holds goes out, a text that fits comes back
$nbspTail = static fn( string $space ): string => '<p>'. str_repeat( $space, 2000 ). '!</p>';
$nbspFits = 1;
while( strlen( $sanitiseWhole->invoke( null, $links( $nbspFits + 1 ). $nbspTail( '&nbsp;' ), 'blocks', null ) ) <= $hardBytes )
	$nbspFits++;
$posted = $links( $nbspFits ). $nbspTail( '&nbsp;' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $posted ] ] ] );
$storedNbsp = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $blocksKey. ']]'];
check( 'a text of links and 2000 non-breaking spaces whose editor sends more than 20000 bytes and whose stored form fits is written whole: every link, the spaces and the closing paragraph are there',
	strlen( $posted ) > $hardBytes && ( $body['results'][$blocksKey]['ok'] ?? false ) === true && $storedNbsp === $sanitiseWhole->invoke( null, $posted, 'blocks', null ) && strlen( $storedNbsp ) <= $hardBytes
	&& substr_count( $storedNbsp, '<a ' ) === $nbspFits && str_ends_with( $storedNbsp, '!</p>' ) && \Nino\Text::sanitizeValue( $posted, 'blocks' ) !== $storedNbsp );

// The file takes 20000 bytes and not one more, byte for byte: a text of exactly that stored size is written whole, one byte more is refused
$padded = static fn( int $pad ): string => $links( 150 ). '<p><a href="https://example.com/'. str_repeat( 'p', $pad ). '">word</a></p>';
$base = strlen( $sanitiseWhole->invoke( null, $padded( 0 ), 'blocks', null ) );
$exact = $padded( $hardBytes - $base );
$one = $padded( $hardBytes - $base + 1 );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $exact ] ] ] );
$storedExact = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $blocksKey. ']]'];
$beforeOne = $bigFile();
[ , $over ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $one ] ] ] );
check( 'a text whose stored form is exactly the 20000 bytes of the file is written whole, and one byte more is refused with its size, the file as it was', strlen( $storedExact ) === $hardBytes && ( $body['results'][$blocksKey]['ok'] ?? false ) === true
	&& ( $over['results'][$blocksKey]['code'] ?? '' ) === 'text_too_large' && ( $over['results'][$blocksKey]['params'] ?? [] ) === [ $hardBytes + 1, $hardBytes ] && $bigFile() === $beforeOne && array_key_exists( 'limit', $over['results'][$blocksKey] ) === false && array_key_exists( 'keyLimit', $over['results'][$blocksKey] ) === false );

// A text that is stored above the 20000 bytes - written by hand, or by a writer that did not hold it to the file - is written as long as it does not grow: the same size, one byte less, one byte more
$hand = static fn( string $word ): string => $links( $fits + 2 ). '<p><a href="https://example.com/end">'. $word. '</a></p>';
$handStored = $sanitiseWhole->invoke( null, $hand( 'word' ), 'blocks', null );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => [ '[['. $blocksKey. ']]' => $handStored ] + $content );
$ratchet = [];
foreach( [ 'word' => true, 'wor' => true, 'wordd' => false ] as $word => $allowed ) {
	[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $hand( $word ) ] ] ] );
	$result = $body['results'][$blocksKey] ?? [];
	$held = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[['. $blocksKey. ']]'];
	$ratchet[] = $allowed === true ? ( ( $result['ok'] ?? false ) === true && $held === $sanitiseWhole->invoke( null, $hand( $word ), 'blocks', null ) ) : ( ( $result['code'] ?? '' ) === 'text_too_large' && $held === $handStored );
	\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => [ '[['. $blocksKey. ']]' => $handStored ] + $content );
}
check( 'a text stored above the 20000 bytes of the file is written at the same size and one byte smaller, and refused one byte larger - nothing is cut', strlen( $handStored ) > $hardBytes && $ratchet === [ true, true, true ] );

// ...a global key's stored text is read by its star, whichever language the item names
$bigGlobal = '/project/company/limits/bigstar';
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $bigGlobal, 'global' => true, 'value' => 'g' ] );
\Nino\Text::setMeta( $appData, $bigGlobal, 'blocks', 5000 );
\Nino\Filesystem::mutate( $appData, '/text/global.php', static fn( array $content ): array => [ '[['. $bigGlobal. ']]' => $handStored ] + $content );
$starRatchet = [];
foreach( [ 'word' => true, 'wordd' => false ] as $word => $allowed ) {
	[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $bigGlobal, 'locale' => 'de_DE', 'value' => $hand( $word ) ] ] ] );
	$starRatchet[] = ( ( $body['results'][$bigGlobal]['ok'] ?? false ) === $allowed );
}
check( 'a global key that is stored above the 20000 bytes is held to its own stored text, read by the star: the same size is written, one byte more is refused', $starRatchet === [ true, true ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $bigGlobal ] );

// What cannot fit whatever the sanitiser drops is refused without being read: the bound is 12 times what the file takes, both sides of it
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => [ '[['. $blocksKey. ']]' => 'short' ] + $content );
$dropped = static fn( int $size ): string => '<p>ok</p>'. str_repeat( '<x>', intdiv( $size - 9, 3 ) ). str_repeat( ' ', ( $size - 9 ) % 3 );
$reach = 12 * $hardBytes;
[ , $atBound ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $dropped( $reach ) ] ] ] );
$beforeBound = $bigFile();
[ , $pastBound ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $dropped( $reach + 1 ) ] ] ] );
check( 'a text sent at 12 times the 20000 bytes whose markup the sanitiser drops is written as what is left of it, and one byte more is refused as too large with the size that was sent, the file as it was',
	( $atBound['results'][$blocksKey]['ok'] ?? false ) === true && ( $atBound['results'][$blocksKey]['value'] ?? '' ) === '<p>ok</p>' && ( $pastBound['results'][$blocksKey]['code'] ?? '' ) === 'text_too_large'
	&& ( $pastBound['results'][$blocksKey]['params'] ?? [] ) === [ $reach + 1, $hardBytes ] && $bigFile() === $beforeBound );
$tooBig = str_repeat( '<p>text with a <strong>word</strong> and more of it</p>', 110000 );
$clock = microtime( true );
$peak = memory_get_peak_usage();
[ , $huge ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $blocksKey, 'locale' => 'de_DE', 'value' => $tooBig ] ] ] );
$spent = microtime( true ) - $clock;
check( 'a post of 5 megabytes is answered as too large with the size that was sent, at once and without being sanitised: no second, no tens of megabytes', strlen( $tooBig ) > 5000000 && ( $huge['results'][$blocksKey]['params'] ?? [] ) === [ strlen( $tooBig ), $hardBytes ] && $spent < 0.5 && memory_get_peak_usage() - $peak < 30000000 && $bigFile() === $beforeBound );
unset( $tooBig );

// The conflict is answered where it is found, never queued; a forced item has no stamp, and every check is made for it
$deStale = $bigFile();
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'much too long for the key', 'was' => 'not what is stored', 'force' => true ] ] ] );
check( 'a forced text that is too long is refused as too long, whatever stamp it carries: the conflict does not stand in for the checks', ( $body['results'][$overKey]['code'] ?? '' ) === 'text_too_long' );
[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $overKey, 'locale' => 'de_DE', 'value' => 'fine', 'was' => 'not what is stored' ], [ 'key' => $overKey, 'locale' => 'fr_FR', 'value' => 'too long for the limit of ten' ] ] ] );
check( 'one key in two languages, one of them the conflict and the other too long: the key answers changed, and nothing of it is written', ( $body['results'][$overKey]['error'] ?? '' ) === 'changed' && $bigFile() === $deStale );

// The order of the Text Keys tab's two requests: what the counter allowed - a limit that is emptied, a text that is longer - is written before the shape, or the limit that is derived refuses it
$orderKey = '/project/company/limits/order';
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $orderKey, 'global' => false, 'value' => 'x' ] );
$shapeOf = static fn( ?int $limit ): array => [ 'key' => $orderKey, 'global' => false, 'blacklisted' => false, 'format' => 'plain', 'maxlength' => $limit ];
$resetOrder = static function() use ( &$appData, $orderKey, $shapeOf ): void {
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', $shapeOf( 1000 ) );
	\Nino\Text::saveBatch( $appData, [ [ 'key' => $orderKey, 'locale' => 'de_DE', 'value' => str_repeat( 'o', 200 ) ] ], false );
};
$resetOrder();
[ , $first ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $orderKey, 'locale' => 'de_DE', 'value' => str_repeat( 'n', 900 ) ] ] ] );
[ $shapeStatus ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', $shapeOf( null ) );
check( 'the text of 900 characters that a limit of 1000 allows is written first, and the limit is then emptied: both are taken', ( $first['results'][$orderKey]['ok'] ?? false ) === true && $shapeStatus === 200 && \Nino\Text::entry( $appData, $orderKey )['maxlengthSet'] === false );
$resetOrder();
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSave', $shapeOf( null ) );
[ , $second ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $orderKey, 'locale' => 'de_DE', 'value' => str_repeat( 'n', 900 ) ] ] ] );
check( '...the other way round the limit that is derived from the 200 characters stored refuses it, which is why the text goes first', ( $second['results'][$orderKey]['code'] ?? '' ) === 'text_too_long' && ( $second['results'][$orderKey]['params'] ?? [] ) === [ 350, 900 ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $orderKey ] );

foreach( $limitKeys as $limitKey )
	callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $limitKey ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $globalKey ] );

echo "One rule for an empty text - the panel's lists, counts and filter and the number of the Dashboard read it from one place\n";

$emptyRows = is_array( $rules['empty'] ?? null ) === true ? $rules['empty'] : [];
$wrongEmpty = array_filter( $emptyRows, static fn( array $row ): bool => \Nino\Text::isEmpty( $row['text'] ) !== $row['empty'] );
check( 'Text::isEmpty() holds for every text of the table the script reads with its own text(): none, white space of every script, a break, an empty paragraph, a tag with nothing in it, an entity of white space - and not for a shortcode, a fill, a zero, a zero-width space, a reference that spells another one'
	. ( $wrongEmpty === [] ? '' : ' - not '. implode( ', ', array_map( static fn( array $row ): string => json_encode( $row['text'] ), $wrongEmpty ) ) ), count( $emptyRows ) > 30 && $wrongEmpty === [] && \Nino\Text::isEmpty( null ) === true );

$emptyKey = '/project/company/empty/probe';
$emptyBracket = '[['. $emptyKey. ']]';
$dashboardEnglish = static function() use ( &$appData ): int {
	[ , $summary ] = callDev( $appData, \Nino\Modules\Dashboard\Admin::class, 'apiSummary' );
	foreach( $summary['notices'] ?? [] as $notice )
		if( ( $notice['text'] ?? '' ) === '/_admin/dashboard/notice/untranslated' && ( $notice['values'][1] ?? '' ) === 'en_US' )
			return (int) $notice['values'][0];
	return 0;
};
$writeTexts = static function( array $texts ) use ( &$appData, $emptyBracket ): void {
	foreach( [ 'de_DE', 'en_US', 'fr_FR' ] as $locale )
		\Nino\Filesystem::mutate( $appData, '/text/'. $locale. '.php', static function( array $content ) use ( $locale, $texts, $emptyBracket ): array {
			if( array_key_exists( $locale, $texts ) === true )
				$content[$emptyBracket] = $texts[$locale];
			else
				unset( $content[$emptyBracket] );
			return $content;
		} );
};
$writeTexts( [] );
$dashboardBase = $dashboardEnglish();
$countsBase = (int) ( \Nino\Modules\Text\Admin::untranslatedCounts( $appData )['en_US'] ?? 0 );

// Every text of the table in English, German holding a text: the entry says English is empty where the rule says so, the Dashboard counts it, and the two agree
$disagree = [];
$siteDisagrees = [];
foreach( $emptyRows as $row ) {
	$writeTexts( [ 'de_DE' => 'Text', 'en_US' => $row['text'], 'fr_FR' => 'Texte' ] );

	// The site asks the same question of the same text: the language that is empty here shows the native language's text there, and one that is not keeps its own
	if( ( \Nino\Html::getFills( $appData, 'en_US' )[$emptyBracket] ?? null ) !== ( $row['empty'] === true ? 'Text' : $row['text'] ) )
		$siteDisagrees[] = json_encode( $row['text'] );

	[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
	$entryOf = array_column( $listed['keys'] ?? [], null, 'key' )[$emptyKey] ?? [];
	$inList = in_array( 'en_US', $entryOf['empty'] ?? [], true );
	$fromDashboard = $dashboardEnglish() - $dashboardBase;
	$fromCounts = (int) ( \Nino\Modules\Text\Admin::untranslatedCounts( $appData )['en_US'] ?? 0 ) - $countsBase;
	$expected = $row['empty'] === true ? 1 : 0;
	if( $inList !== $row['empty'] || $fromDashboard !== $expected || $fromCounts !== $expected || in_array( 'de_DE', $entryOf['empty'] ?? [], true ) === true || in_array( 'fr_FR', $entryOf['empty'] ?? [], true ) === true )
		$disagree[] = json_encode( $row['text'] ). ' list '. json_encode( $inList ). ' dashboard '. $fromDashboard;
}
check( 'for every text of the table the entry of the panel says the language is empty exactly where the rule does, and the Dashboard counts exactly that text as one still to translate'. ( $disagree === [] ? '' : ' - disagree: '. implode( '; ', array_slice( $disagree, 0, 5 ) ) ), $disagree === [] && count( $emptyRows ) > 30 );
check( '...and the site shows the text of the native language for exactly the texts the panel counts as empty, and keeps the language\'s own text for every other'. ( $siteDisagrees === [] ? '' : ' - disagree: '. implode( '; ', array_slice( $siteDisagrees, 0, 5 ) ) ), $siteDisagrees === [] && count( $emptyRows ) > 30 );

// A language that has a file with no line for the key, a key only another language has, a key empty in every language, a key that is one text for all
$writeTexts( [ 'de_DE' => 'Text' ] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$entryOf = array_column( $listed['keys'] ?? [], null, 'key' )[$emptyKey] ?? [];
check( 'a language whose file has no line for the key is empty in the list and counted by the Dashboard: the key is the work of that language', in_array( 'en_US', $entryOf['empty'] ?? [], true ) === true && $dashboardEnglish() === $dashboardBase + 1 );
$writeTexts( [ 'de_DE' => '<p></p>', 'en_US' => ' ', 'fr_FR' => '&nbsp;' ] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$entryOf = array_column( $listed['keys'] ?? [], null, 'key' )[$emptyKey] ?? [];
check( 'the one place where the panel and the Dashboard differ: a key that is empty in every language is empty in each of them in the list, and the Dashboard does not count it, since there is nothing in it to translate', array_diff( [ 'de_DE', 'en_US', 'fr_FR' ], $entryOf['empty'] ?? [] ) === [] && $dashboardEnglish() === $dashboardBase );
$writeTexts( [] );
\Nino\Filesystem::mutate( $appData, '/text/global.php', fn( array $content ): array => $content + [ $emptyBracket => '' ] );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', fn( array $content ): array => $content + [ $emptyBracket => 'Text' ] );
[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$entryOf = array_column( $listed['keys'] ?? [], null, 'key' )[$emptyKey] ?? [];
check( 'a key that is one text for every language is never empty in one, whatever the language files hold', ( $entryOf['global'] ?? false ) === true && ( $entryOf['empty'] ?? null ) === [] && $dashboardEnglish() === $dashboardBase );
\Nino\Filesystem::mutate( $appData, '/text/global.php', fn( array $content ): array => array_diff_key( $content, [ $emptyBracket => 1 ] ) );
$writeTexts( [] );

// A save says whether the language has a text afterwards, for the panel's counts
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => $emptyKey, 'global' => false, 'value' => 'x' ] );
\Nino\Text::setMeta( $appData, $emptyKey, 'blocks', null );
$saves = [];
foreach( [ '<p></p>' => true, '<p>Words</p>' => false, '<p>&nbsp;</p>' => true ] as $sent => $isEmpty ) {
	[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [ [ 'key' => $emptyKey, 'locale' => 'en_US', 'value' => $sent ] ] ] );
	$saves[] = ( $body['results'][$emptyKey]['ok'] ?? false ) === true && ( $body['results'][$emptyKey]['empty'] ?? null ) === $isEmpty;
}
check( 'a written text says whether its language has none after the save: an empty paragraph, words, a paragraph of a non-breaking space', $saves === [ true, true, true ] );
callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiDelete', [ 'key' => $emptyKey ] );

// A key that is hidden and has no text anywhere is empty in every language of the Text Keys tab
\Nino\Text::setBlacklisted( $appData, '/project/company/empty/hidden', true );
[ , $listed ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiList' );
$hiddenOnly = array_column( $listed['keys'] ?? [], null, 'key' )['/project/company/empty/hidden'] ?? [];
check( 'a hidden key without a text anywhere is listed as empty in every language, as the entries of the others are shaped', $hiddenOnly !== [] && $hiddenOnly['empty'] === array_column( $listed['locales'] ?? [], 'locale' ) && array_keys( $hiddenOnly['limits'] ) === $hiddenOnly['empty'] );
\Nino\Text::setBlacklisted( $appData, '/project/company/empty/hidden', false );

\Nino\Auth::deleteUser( $appData, 'textonly@example.com' );
\Nino\Auth::deleteUser( $appData, 'keysright@example.com' );
\Nino\Auth::deleteUser( $appData, 'limits@example.com' );

// --- Text Keys: every writer, every step of it failing -------------------------------

/** one request of a case; $mode '' clean, 'lock' the k-th lock of the step cannot be had, 'write' the k-th file cannot be written, 'beyond' the k-th and every later one, 'first' the k-th and the first write of the give-back */
function kwRequest( array &$app, string $method, array $data, string $mode = '', int $k = 0 ): array {

	$dir 		= ninoSandboxDir( $app ). '/private';
	$locks 	= '';
	$order 	= [];
	$count 	= 0;

	unset( $app['./nino/filesystem/locks'] );
	ninoWarnings();

	if( $mode === 'lock' ) {

		$locks = $dir. '/data/.locks/'. sha1( \Nino\Journal::order( $app, KW_FILES )[$k - 1] ). '.lock';
		@unlink( $locks );
		mkdir( $locks, 0755, true );
	}

	FaultFs::on( [ 'rename' => static function( string $to ) use ( &$order, &$count, $mode, $k ): bool {

		if( preg_match( '#/private(/text/[A-Za-z_]+\.php)$#', $to, $path ) !== 1 )
			return false;

		$order[] = $path[1];
		$count++;

		return ( $mode === 'write' && $count === $k ) || ( $mode === 'beyond' && $count >= $k ) || ( $mode === 'first' && ( $count === $k || $count === $k + 1 ) );
	} ] );

	try {
		[ $status, $body ] = ninoCall( $app, [ \Nino\Modules\Text\Keys::class, $method ], $data );
	}
	finally {
		FaultFs::off();

		if( $locks !== '' )
			@rmdir( $locks );
	}

	$held = [];

	foreach( KW_FILES as $path )
		if( \Nino\Filesystem::isLocked( $app, $path ) === true )
			$held[] = $path;

	return [ 'status' => $status, 'body' => $body, 'order' => $order, 'warnings' => ninoWarnings(), 'held' => $held ];
}

/** the lines of the activity log, without their dates */
function kwLog( array &$app ): array {

	$path = ninoSandboxDir( $app ). '/private/.logs/'. date( 'Y-m-d' ). '.php';

	if( is_file( $path ) === false )
		return [];

	$raw = (string) file_get_contents( $path );
	$decoded = base64_decode( substr( $raw, strlen( \Nino\Admin\Recovery::STUB_PREFIX ), -strlen( \Nino\Admin\Recovery::STUB_SUFFIX ) ), true );

	return $decoded === false || $decoded === '' ? [] : array_map( static fn( string $line ): string => (string) preg_replace( '/^\d{4}-\d\d-\d\d \d\d:\d\d  /', '', $line ), explode( "\n", trim( $decoded ) ) );
}

/** the text the site shows for each group of names of a key in each language, read from the disk: the first of a group that has one */
function kwFills( array &$app, array $groups ): array {

	$copy = $app;
	$out = [];

	unset( $copy['./nino/filesystem/cache'], $copy['./nino/locales/text'] );

	foreach( KW_LOCALES as $locale ) {

		unset( $copy['./nino/html/filecache'] );
		$fills = \Nino\Html::getFills( $copy, $locale );

		foreach( $groups as $at => $names ) {

			$out[$locale][$at] = '';

			foreach( $names as $name )
				if( $out[$locale][$at] === '' )
					$out[$locale][$at] = trim( (string) ( $fills['[['. $name. ']]'] ?? '' ) );
		}
	}

	return $out;
}

/** the answer a failure of a step has to give, from the order of the writes of the clean run */
function kwExpected( array &$app, string $mode, int $k, array $order ): array {

	if( $mode === 'lock' )
		return [ 'code' => 'keys_incomplete', 'params' => [ \Nino\Journal::order( $app, KW_FILES )[$k - 1] ], 'written' => [], 'unwritten' => [ \Nino\Journal::order( $app, KW_FILES )[$k - 1] ] ];

	// What stays is a prefix of the writes, in the order they were written: the give-back stops at the first file it cannot give back
	$lost = $mode === 'beyond' || $mode === 'first' ? array_slice( $order, 0, $k - 1 ) : [];

	if( $lost === [] )
		return [ 'code' => 'keys_incomplete', 'params' => [ $order[$k - 1] ], 'written' => [], 'unwritten' => $order ];

	return [ 'code' => 'keys_unrestored', 'params' => [ implode( ', ', $lost ) ], 'written' => $lost, 'unwritten' => array_values( array_diff( $order, $lost ) ) ];
}

/**
 *	One request of the matrix through every step of it failing: the request that works first, against what the writer answered and wrote
 *	before a step could fail, then each lock and each file of its write order failing in four ways
 *
 *	@param		array 		&$app
 *	@param		string		$snap					The project as it starts
 *	@param		string		$label
 *	@param		string		$method				The method of \Nino\Modules\Text\Keys
 *	@param		array 		$data					What is posted
 *	@param		array 		$base					What the writer answered and wrote when no step could fail: status, body, changed
 *	@param		callable	$after				function( int $k, array $lost ): string - what a second request does where the failure was not given back: 'finishes', 'is 409', 'is 404' or 'answers 200 and does not repair the rest'
 *	@param		array 		$watch				Groups of names of a key: the site shows a text for each group in each language where it showed one
 *	@param		array 		$planned			The files the request writes, in the order it writes them
 *	@param		array|null	$opposite			What is posted to undo the request where it was left half done: answered 200, and the key has the other shape
 *
 *	@return 	void
 */
function kwMatrix( array &$app, string $snap, string $label, string $method, array $data, array $base, callable $after, array $watch, array $planned, ?array $opposite = null ): void {

	kwRestore( $app, $snap );
	$before = kwBytes( $app );
	$logged = kwLog( $app );
	$clean = kwRequest( $app, $method, $data );
	$end = kwBytes( $app );
	$changed = [];

	foreach( $end as $path => $bytes )
		if( $bytes !== $before[$path] )
			$changed[$path] = $bytes;

	// A rename and a delete answer the list of what still names the key, here none: the rest of the answer is what it always was
	$answer = $clean['body'];
	if( in_array( $method, [ 'apiRename', 'apiDelete' ], true ) === true && is_array( $answer ) === true && ( $answer['references'] ?? null ) === [] )
		unset( $answer['references'] );

	check( $label. ': a request that works answers and writes what it always did', $clean['status'] === $base['status'] && $answer === $base['body'] && $changed === $base['changed'] && $clean['warnings'] === [] && $clean['held'] === [] );

	$order = $clean['order'];
	$modes = [];

	check( $label. ': the files are written in the order the writer names, and none that holds what it is to hold', $order === $planned );

	for( $k = 1; $k <= count( KW_FILES ); $k++ )
		$modes[] = [ 'lock', $k ];

	for( $k = 1; $k <= count( $order ); $k++ ) {
		$modes[] = [ 'write', $k ];
		$modes[] = [ 'beyond', $k ];
		$modes[] = [ 'first', $k ];
	}

	foreach( $modes as [ $mode, $k ] ) {

		kwRestore( $app, $snap );
		$fillsBefore = kwFills( $app, $watch );
		$logBefore = kwLog( $app );
		$failed = kwRequest( $app, $method, $data, $mode, $k );
		$bytes = kwBytes( $app );
		$expect = kwExpected( $app, $mode, $k, $order );
		$body = (array) $failed['body'];
		$name = $label. ': '. ( $mode === 'beyond' ? 'write '. $k. ' and every later one' : ( $mode === 'first' ? 'write '. $k. ' and the first write of the give-back' : $mode. ' '. $k ) ). ' ('. ( $mode === 'lock' ? basename( \Nino\Journal::order( $app, KW_FILES )[$k - 1] ) : basename( $order[$k - 1] ) ). ')';

		$answer = $failed['status'] === 500 && ( $body['code'] ?? '' ) === $expect['code'] && ( $body['params'] ?? [] ) === $expect['params'] && ( $body['written'] ?? null ) === $expect['written'] && ( $body['unwritten'] ?? null ) === $expect['unwritten'];
		$logs = array_slice( kwLog( $app ), count( $logBefore ) );

		if( $expect['code'] === 'keys_incomplete' ) {

			$ok = $answer && $bytes === $before && $logs === [] && $failed['warnings'] === [] && $failed['held'] === [];

			check( $name. ': 500 keys_incomplete naming the file, nothing written, no line of the log, no lock held', $ok );

			$retry = kwRequest( $app, $method, $data );
			check( $name. ': the same request once more is the clean run, byte for byte', $retry['status'] === $clean['status'] && $retry['body'] === $clean['body'] && kwBytes( $app ) === $end );
		}
		else {

			$names = implode( ', ', $expect['written'] );
			$stays = array_diff_key( $before, array_flip( $expect['written'] ) ) === array_diff_key( $bytes, array_flip( $expect['written'] ) );
			$empty = false;

			foreach( kwFills( $app, $watch ) as $locale => $fills )
				foreach( $fills as $key => $text )
					if( $text === '' && $fillsBefore[$locale][$key] !== '' )
						$empty = true;

			check( $name. ': 500 keys_unrestored naming the files that hold part of it, one warning, one line of the log, no lock held, no text of a language gone',
				$answer && $stays && count( $failed['warnings'] ) === 1 && count( $logs ) === 1 && str_ends_with( $logs[0], '(incomplete: '. $names. ')' ) && $failed['held'] === [] && $empty === false );

			$retry = kwRequest( $app, $method, $data );
			$result = $after( $k, $expect['written'] );
			$same = $retry['status'] === $clean['status'] && $retry['body'] === $clean['body'] && kwBytes( $app ) === $end;

			// What finishes writes the files that are left and no other: a file that holds what it is to hold is not written once more
			$left = $retry['order'] === array_values( array_diff( $planned, $expect['written'] ) );

			check( $name. ': the same request once more '. $result, match( $result ) {
				'finishes' 		=> $same && $left,
				'is 409' 			=> $retry['status'] === 409,
				'is 404' 			=> $retry['status'] === 404,
				'answers 200 and does not repair the rest' => $retry['status'] === 200 && $same === false,
			} );

			// The request that turns the other way is not stuck by what is left
			if( $opposite !== null ) {

				kwRestore( $app, $snap );
				kwRequest( $app, $method, $data, $mode, $k );
				[ $status ] = ninoCall( $app, [ \Nino\Modules\Text\Keys::class, $method ], $opposite );
				$entry = \Nino\Text::entry( $app, $data['key'] );

				check( $name. ': the request that turns the key the other way is answered 200 and the key has that shape, with its text in every language', $status === 200 && $entry !== null && $entry['global'] === $opposite['global'] && ( $opposite['global'] === true || count( array_filter( $entry['values'], static fn( mixed $value ): bool => $value !== null ) ) === 3 ) );
			}
		}
	}
}

/**
 *	The matrix of a request of several rows, each a step of its own: the first of two rows creates a key in every language, the second hides one
 *
 *	@param		int				$first				How many of the files of the clean run's order the first row writes
 */
function kwMatrixRows( array &$app, string $snap, string $label, string $method, array $data, array $base, int $first ): void {

	kwRestore( $app, $snap );
	$before = kwBytes( $app );
	$clean = kwRequest( $app, $method, $data );
	$end = kwBytes( $app );
	$changed = [];

	foreach( $end as $path => $bytes )
		if( $bytes !== $before[$path] )
			$changed[$path] = $bytes;

	check( $label. ': a request that works answers and writes what it always did', $clean['status'] === $base['status'] && $clean['body'] === $base['body'] && $changed === $base['changed'] && $clean['warnings'] === [] && $clean['held'] === [] );

	$order = $clean['order'];
	$rows = [ array_slice( $order, 0, $first ), array_slice( $order, $first ) ];
	$modes = [];

	for( $k = 1; $k <= count( KW_FILES ); $k++ )
		$modes[] = [ 'lock', $k ];

	for( $k = 1; $k <= count( $order ); $k++ ) {
		$modes[] = [ 'write', $k ];
		$modes[] = [ 'beyond', $k ];
		$modes[] = [ 'first', $k ];
	}

	foreach( $modes as [ $mode, $k ] ) {

		kwRestore( $app, $snap );
		$logBefore = kwLog( $app );
		$failed = kwRequest( $app, $method, $data, $mode, $k );
		$bytes = kwBytes( $app );
		$body = (array) $failed['body'];
		$logs = array_slice( kwLog( $app ), count( $logBefore ) );
		$name = $label. ': '. ( $mode === 'beyond' ? 'write '. $k. ' and every later one' : ( $mode === 'first' ? 'write '. $k. ' and the first write of the give-back' : $mode. ' '. $k ) ). ' ('. ( $mode === 'lock' ? basename( \Nino\Journal::order( $app, KW_FILES )[$k - 1] ) : basename( $order[$k - 1] ) ). ')';

		if( $mode === 'lock' ) {

			$path = \Nino\Journal::order( $app, KW_FILES )[$k - 1];

			// meta.php is not written by a scan, and not locked by it
			if( $path === \Nino\Text::META_PATH ) {
				check( $name. ': a scan does not lock meta.php, which it never writes: a lock of it that cannot be had fails nothing', $failed['status'] === $clean['status'] && $failed['body'] === $clean['body'] && $bytes === $end && $failed['held'] === [] );
				continue;
			}

			check( $name. ': 500 keys_incomplete naming the file, no row done, nothing written, no line of the log, no lock held',
				$failed['status'] === 500 && ( $body['code'] ?? '' ) === 'keys_incomplete' && ( $body['params'] ?? [] ) === [ $path ] && ( $body['written'] ?? null ) === [] && ( $body['unwritten'] ?? null ) === [ $path ]
				&& ( $body['created'] ?? null ) === 0 && ( $body['ignored'] ?? null ) === 0 && $bytes === $before && $logs === [] && $failed['held'] === [] );
			continue;
		}

		// The rows before the failing one stand, and what stays of the failing one is a prefix of its writes
		$row = $k <= $first ? 0 : 1;
		$done = $row === 0 ? [] : $rows[0];
		$lost = $mode === 'beyond' || $mode === 'first' ? array_slice( $rows[$row], 0, $k - 1 - ( $row === 0 ? 0 : $first ) ) : [];
		$written = array_values( array_unique( array_merge( $done, $lost ) ) );
		$code = $written === [] ? 'keys_incomplete' : 'keys_unrestored';
		$params = $written === [] ? [ $order[$k - 1] ] : [ implode( ', ', $written ) ];
		$reviewed = $row === 0 ? 0 : 1;

		$answer = $failed['status'] === 500 && ( $body['code'] ?? '' ) === $code && ( $body['params'] ?? [] ) === $params && ( $body['written'] ?? null ) === $written && ( $body['unwritten'] ?? null ) === array_values( array_diff( $rows[$row], $lost ) )
			&& ( $body['created'] ?? null ) === $row && ( $body['ignored'] ?? null ) === 0 && ( $body['skipped'] ?? null ) === 0;

		// The files that hold part of the request are as the rows wrote them, every other file is as it was
		$left = $bytes == array_intersect_key( $end, array_flip( $written ) ) + $before;

		if( $written === [] ) {

			check( $name. ': 500 keys_incomplete naming the file, no row stands and the row itself is given back, no line of the log, no lock held',
				$answer && $failed['warnings'] === [] && $failed['held'] === [] && $logs === [] && $bytes === $before );

			$retry = kwRequest( $app, $method, $data );

			check( $name. ': the same request once more is the clean run, byte for byte', $retry['status'] === $clean['status'] && $retry['body'] === $clean['body'] && kwBytes( $app ) === $end );

			continue;
		}

		check( $name. ': 500 keys_unrestored naming the files that hold part of it - the rows that stand and what could not be given back -, '. ( $lost === [] ? 'no warning' : 'one warning' ). ', one line of the log with the rows that stand, no lock held, the later rows not tried',
			$answer && count( $failed['warnings'] ) === ( $lost === [] ? 0 : 1 ) && count( $logs ) === 1 && str_ends_with( $logs[0], 'Apply Text Scan: '. $reviewed. ' key(s) reviewed (incomplete: '. implode( ', ', $written ). ')' ) && $failed['held'] === [] && $left );

		if( $row === 1 ) {

			$retry = kwRequest( $app, $method, $data );

			check( $name. ': the same request once more does what the row that failed was to do, and the rows that stand are not asked twice', $retry['status'] === 200 && $retry['body'] === [ 'created' => 0, 'ignored' => 1, 'skipped' => 0 ] && kwBytes( $app ) === $end );
		}
	}
}

echo "Text Keys - a request that creates, renames, deletes or reshapes a key is all of it or none of it\n";

$kwApp = kwWorld( 'text-keys-steps' );
$kwSnap = kwSnapshot( $kwApp );
$kwBase = kwBase();
$kwFinish = static fn( int $k, array $lost ): string => 'finishes';
$kwNew = '/project/company/general/';
$kwKeep = static fn( int $k, array $lost ): string => 'answers 200 and does not repair the rest';

// What a second request does after a failure that the give back did not undo, by the case and the file that failed: a key that is created
// or deleted is finished; a rename is finished while texts are left to move and is a 409 where only the lines of the blacklist and of meta.php
// are left under the old name; a key made one text for all languages keeps the copies in the languages that were not reached; the format
// of a key is not brought into the languages that were not reached
$kwDe = [ '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php' ];
$kwSpecs = [
	'create in every language with a format' => [ static fn( int $k, array $lost ): string => $k <= 3 ? 'finishes' : 'is 409', [], [ ...$kwDe, '/text/meta.php' ] ],
	'create in every language with one value' => [ $kwFinish, [], $kwDe ],
	'create one text for all languages with a format' => [ static fn( int $k, array $lost ): string => 'is 409', [], [ '/text/global.php', '/text/meta.php' ] ],
	'rename a key that is hidden and has a format' => [ static fn( int $k, array $lost ): string => $k <= 3 ? 'finishes' : 'is 409', [ [ KW_LOC, $kwNew. 'motto-new' ] ], [ ...$kwDe, '/text/blacklist.php', '/text/meta.php' ] ],
	'rename a key that is one text for all languages' => [ static fn( int $k, array $lost ): string => 'is 409', [ [ KW_GLO, $kwNew. 'phone-new' ] ], [ '/text/global.php', '/text/meta.php' ] ],
	'rename a key that only the blacklist and meta.php hold' => [ static fn( int $k, array $lost ): string => 'is 409', [], [ '/text/blacklist.php', '/text/meta.php' ] ],
	'delete a key that is hidden and has a format' => [ $kwFinish, [], [ ...$kwDe, '/text/blacklist.php', '/text/meta.php' ] ],
	'delete a key that is one text for all languages' => [ $kwFinish, [], [ '/text/global.php', '/text/meta.php' ] ],
	'delete a key that only the blacklist and meta.php hold' => [ $kwFinish, [], [ '/text/blacklist.php', '/text/meta.php' ] ],
	'make a key one text for all languages, hidden, with a format and a limit' => [ static fn( int $k, array $lost ): string => $k === 5 ? 'finishes' : 'answers 200 and does not repair the rest', [ [ KW_LOC ] ], [ '/text/global.php', ...$kwDe, '/text/meta.php' ], [ 'global' => false ] ],
	'make a key one text for all languages that has no text in the native language' => [ $kwKeep, [ [ KW_NATIVE0 ] ], [ '/text/global.php', ...$kwDe ], [ 'global' => false ] ],
	'make a key one text for all languages that one language lacks' => [ $kwKeep, [ [ KW_SOME ] ], [ '/text/global.php', '/text/fr_FR.php', '/text/de_DE.php' ], [ 'global' => false ] ],
	'make a key one text for each language' => [ $kwFinish, [ [ KW_GLO ] ], [ ...$kwDe, '/text/global.php' ], [ 'global' => true ] ],
	'make a key with an empty text one text for each language' => [ $kwFinish, [ [ KW_GLO2 ] ], [ ...$kwDe, '/text/global.php' ], [ 'global' => true ] ],
	'make a key that is held in both shapes one text for each language' => [ $kwFinish, [ [ KW_DUP ] ], [ ...$kwDe, '/text/global.php' ], [ 'global' => true ] ],
	'set the limit of a key that is held in both shapes' => [ $kwFinish, [ [ KW_DUP ] ], [ '/text/meta.php' ] ],
	'show the address of a page' => [ $kwFinish, [ [ KW_PAGE ] ], [ '/text/meta.php', '/text/blacklist.php' ] ],
	'set the limit of the address of a page, hidden' => [ $kwFinish, [ [ KW_PAGE ] ], [ '/text/meta.php' ] ],
	'set the limit of a key that is one text for all languages' => [ $kwFinish, [ [ KW_GLO ] ], [ '/text/meta.php' ] ],
	'change the format of a key' => [ static fn( int $k, array $lost ): string => $k === 4 ? 'finishes' : 'answers 200 and does not repair the rest', [ [ KW_FMT ] ], [ ...$kwDe, '/text/meta.php' ] ],
	'hide a key' => [ $kwFinish, [ [ KW_NAME ] ], [ '/text/blacklist.php' ] ],
	'set the limit of a key' => [ $kwFinish, [ [ KW_NAME ] ], [ '/text/meta.php' ] ],
];

foreach( kwCases() as $kwLabel => [ $kwMethod, $kwData ] ) {

	if( $kwLabel === 'scan: create one key and ignore another' )
		kwMatrixRows( $kwApp, $kwSnap, $kwLabel, $kwMethod, $kwData, $kwBase[$kwLabel], 3 );
	else
		kwMatrix( $kwApp, $kwSnap, $kwLabel, $kwMethod, $kwData, $kwBase[$kwLabel], $kwSpecs[$kwLabel][0], $kwSpecs[$kwLabel][1], $kwSpecs[$kwLabel][2], isset( $kwSpecs[$kwLabel][3] ) === true ? [ 'key' => $kwData['key'] ] + $kwSpecs[$kwLabel][3] : null );
}

// The order of the keys of a language file is what it was after a save that was given back: the key that was taken out of the middle of the file stands
// in the middle once more, not at its end
kwRestore( $kwApp, $kwSnap );
$kwOrder = static fn(): array => array_keys( (array) ( include ninoSandboxDir( $GLOBALS['kwApp'] ). '/private/text/de_DE.php' ) );
$kwWas = $kwOrder();
FaultFs::on( [ 'rename' => static fn( string $to ): bool => str_ends_with( $to, '/private/text/en_US.php' ) ] );
[ $status ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiSave' ], [ 'key' => KW_NAME, 'global' => true ] );
FaultFs::off();
clearstatcache();
check( 'a save that makes a key one text for all languages and fails at the second language is given back with the key where it stood in the file of the first', $status === 500 && array_search( '[['. KW_NAME. ']]', $kwWas, true ) < count( $kwWas ) - 2 && $kwOrder() === $kwWas );

// A name that is taken is taken: a rename is finished only where the new name stands in the files that come first and the old name in the rest. Here
// the new name stands in the first file, where the old name is not, and in the last, where the old name stands as well
kwRestore( $kwApp, $kwSnap );
\Nino\Filesystem::mutate( $kwApp, '/text/de_DE.php', static fn( array $content ): array => array_diff_key( $content, [ '[['. KW_SOME. ']]' => 1 ] ) + [ '[['. $kwNew. 'taken]]' => 'Vergeben' ] );
\Nino\Filesystem::mutate( $kwApp, '/text/fr_FR.php', static fn( array $content ): array => $content + [ '[['. $kwNew. 'taken]]' => 'Pris' ] );
$kwTaken = kwBytes( $kwApp );
[ $status, $body ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiRename' ], [ 'key' => KW_SOME, 'newKey' => $kwNew. 'taken' ] );
check( 'a rename to a name that stands in a file that holds the old name as well is a 409, and no file is written - the texts under the name are not merged with the old key\'s', $status === 409 && ( $body['code'] ?? '' ) === 'keys_exists' && kwBytes( $kwApp ) === $kwTaken );

// States that no failure of a request leaves are a name that is taken, and are answered 409 with nothing written
$kwKx = $kwNew. 'kx';
$kwAdd = static function( string $file, array $pairs ) use ( &$kwApp ): void {
	\Nino\Filesystem::mutate( $kwApp, $file, static fn( array $content ): array => $content + $pairs );
};
$kwCollides = static function( string $what, callable $setup, string $method, array $data ) use ( &$kwApp, $kwSnap ): void {

	kwRestore( $kwApp, $kwSnap );
	$setup();
	$was = kwBytes( $kwApp );
	[ $status, $body ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, $method ], $data );
	check( $what. ' is a 409, and no file is written', $status === 409 && ( $body['code'] ?? '' ) === 'keys_exists' && kwBytes( $kwApp ) === $was );
};
$kwCollides( 'a rename to a name that has a line of the blacklist and a format of its own, which a rename that failed never leaves', static function() use ( $kwAdd, $kwKx, $kwNew ): void {
	$kwAdd( '/text/en_US.php', [ '[['. $kwKx. ']]' => 'X-en' ] );
	$kwAdd( '/text/fr_FR.php', [ '[['. $kwKx. ']]' => 'X-fr' ] );
	$kwAdd( '/text/de_DE.php', [ '[['. $kwNew. 'taken]]' => '<p>Eigen</p>' ] );
	\Nino\Filesystem::mutate( $GLOBALS['kwApp'], '/text/meta.php', static fn( array $meta ): array => $meta + [ $kwNew. 'taken' => [ 'format' => 'blocks' ] ] );
}, 'apiRename', [ 'key' => $kwKx, 'newKey' => $kwNew. 'taken' ] );
$kwCollides( 'a rename to a name that stands in a file after one that still has the old name only', static function() use ( $kwAdd, $kwKx, $kwNew ): void {
	$kwAdd( '/text/de_DE.php', [ '[['. $kwKx. ']]' => 'X-de' ] );
	$kwAdd( '/text/en_US.php', [ '[['. $kwNew. 'taken]]' => 'Eigen' ] );
	$kwAdd( '/text/fr_FR.php', [ '[['. $kwKx. ']]' => 'X-fr' ] );
}, 'apiRename', [ 'key' => $kwKx, 'newKey' => $kwNew. 'taken' ] );
$kwCollides( 'a rename of a key that is one text for each language to a name that is one text for all languages and stands in a language as well', static function() use ( $kwAdd, $kwKx, $kwNew ): void {
	$kwAdd( '/text/en_US.php', [ '[['. $kwKx. ']]' => 'X-en' ] );
	$kwAdd( '/text/fr_FR.php', [ '[['. $kwKx. ']]' => 'X-fr' ] );
	$kwAdd( '/text/de_DE.php', [ '[['. $kwNew. 'taken]]' => 'Eigen' ] );
	$kwAdd( '/text/global.php', [ '[['. $kwNew. 'taken]]' => 'Global' ] );
}, 'apiRename', [ 'key' => $kwKx, 'newKey' => $kwNew. 'taken' ] );
$kwCollides( 'a create of a key that stands in every language, with a format posted - the format of a key that exists is not written -', static function() use ( $kwAdd, $kwNew ): void {
	$kwAdd( '/text/de_DE.php', [ '[['. $kwNew. 'taken]]' => 'Neu' ] );
	$kwAdd( '/text/en_US.php', [ '[['. $kwNew. 'taken]]' => '' ] );
	$kwAdd( '/text/fr_FR.php', [ '[['. $kwNew. 'taken]]' => '' ] );
}, 'apiCreate', [ 'key' => $kwNew. 'taken', 'value' => 'Neu', 'format' => 'plain' ] );
$kwCollides( 'a create of a key that stands in a language with another text', static function() use ( $kwAdd, $kwNew ): void {
	$kwAdd( '/text/de_DE.php', [ '[['. $kwNew. 'taken]]' => 'Anderes' ] );
}, 'apiCreate', [ 'key' => $kwNew. 'taken', 'value' => 'Neu' ] );
$kwCollides( 'a create of a key for every language that stands in global.php', static function() use ( $kwAdd, $kwNew ): void {
	$kwAdd( '/text/global.php', [ '[['. $kwNew. 'taken]]' => 'Neu' ] );
}, 'apiCreate', [ 'key' => $kwNew. 'taken', 'value' => 'Neu' ] );

// A name that has a line of the blacklist or an entry of meta.php is taken, with no text holding it: a retired key and a left-over entry
$kwRetire = static function( bool $listed ) use ( $kwNew ): void {
	\Nino\Filesystem::mutate( $GLOBALS['kwApp'], '/text/meta.php', static fn( array $meta ): array => $meta + [ $kwNew. 'taken' => [ 'format' => 'blocks' ] ] );

	if( $listed === true )
		\Nino\Filesystem::mutate( $GLOBALS['kwApp'], '/text/blacklist.php', static fn( array $list ): array => array_merge( $list, [ $kwNew. 'taken' ] ) );
};
$kwCollides( 'a rename onto a retired name - a line of the blacklist and an entry of meta.php, no text', static fn() => $kwRetire( true ), 'apiRename', [ 'key' => KW_NAME, 'newKey' => $kwNew. 'taken' ] );
$kwCollides( 'a rename onto a name that only meta.php has an entry of', static fn() => $kwRetire( false ), 'apiRename', [ 'key' => KW_NAME, 'newKey' => $kwNew. 'taken' ] );
kwRestore( $kwApp, $kwSnap );
$kwRetire( true );
[ $deleted ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiDelete' ], [ 'key' => $kwNew. 'taken' ] );
[ $renamed ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiRename' ], [ 'key' => KW_NAME, 'newKey' => $kwNew. 'taken' ] );
check( 'the retired key is deleted - its line and its entry go - and the rename onto the name is then written', $deleted === 200 && $renamed === 200 && ( \Nino\Text::entry( $kwApp, $kwNew. 'taken' )['values']['de_DE'] ?? null ) === 'Firma' );

// A scan whose third row fails with the give-back failing names the files of the row that stands first, then the one it could not give back, and counts the rows that stand - the one that was left empty is not one of them
kwRestore( $kwApp, $kwSnap );
$kwLogs = count( kwLog( $kwApp ) );
$kwScan = kwRequest( $kwApp, 'apiScanApply', [ 'rows' => [ [ 'key' => '/template/page-home/hero/other', 'ignore' => true ], [ 'key' => '/template/page-home/hero/missing', 'value' => '' ], [ 'key' => '/template/page-home/hero/third', 'value' => 'Dritte' ] ] ], 'first', 3 );
check( 'a scan whose third row fails at its second file and cannot give back its first names the files of the row that stands, then the one that was not given back, and counts one row that stands',
	( $kwScan['body']['written'] ?? null ) === [ '/text/blacklist.php', '/text/de_DE.php' ] && ( $kwScan['body']['params'] ?? null ) === [ '/text/blacklist.php, /text/de_DE.php' ]
	&& str_ends_with( kwLog( $kwApp )[$kwLogs] ?? '', 'Apply Text Scan: 1 key(s) reviewed (incomplete: /text/blacklist.php, /text/de_DE.php)' ) );

// A callback of the step that throws - a language file that does not parse where the step reads it to write it - lets every lock go, and the files written before it are given back as far as they can be: the give-back stops at the first that cannot
kwRestore( $kwApp, $kwSnap );
$kwBroken = ninoSandboxDir( $kwApp ). '/private/text/fr_FR.php';
$kwWrites = 0;
$kwBefore = kwBytes( $kwApp );
FaultFs::on( [ 'rename' => static function( string $to ) use ( &$kwWrites, $kwBroken ): bool {

	if( preg_match( '#/private/text/[A-Za-z_]+\.php$#', $to ) !== 1 )
		return false;

	// global.php, de_DE.php, en_US.php are written; the file of the language after them is broken as the third lands, and the first give-back fails
	if( ++$kwWrites === 3 )
		file_put_contents( $kwBroken, '<?php return [ ' );

	return $kwWrites === 4;
} ] );
$kwThrown = null;

try {
	ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiSave' ], [ 'key' => KW_LOC, 'global' => true, 'blacklisted' => true, 'format' => 'plain', 'maxlength' => 90 ] );
}
catch( \Throwable $kwThrown ) {
}

FaultFs::off();
clearstatcache();
$kwNow = kwBytes( $kwApp );
check( 'a step whose callback throws gives its writes back from the last and stops at the first that cannot be given back - the files before it stay as written - and holds no lock',
	$kwThrown instanceof \ParseError && $kwNow['/text/global.php'] !== $kwBefore['/text/global.php'] && $kwNow['/text/de_DE.php'] !== $kwBefore['/text/de_DE.php'] && array_filter( KW_FILES, static fn( string $path ): bool => \Nino\Filesystem::isLocked( $kwApp, $path ) === true ) === [] );

// A language file in a form of its own that does not hold the key is left as it is: a delete does not rewrite it
kwRestore( $kwApp, $kwSnap );
$kwOdd = ninoSandboxDir( $kwApp ). '/private/text/en_US.php';
$kwEn = (array) ( include $kwOdd );
file_put_contents( $kwOdd, "<?php\nreturn [ ". implode( ', ', array_map( static fn( string $key, string $text ): string => var_export( $key, true ). '=>'. var_export( $text, true ), array_keys( $kwEn ), $kwEn ) ). " ];\n" );
$kwOddBytes = (string) file_get_contents( $kwOdd );
[ $status ] = ninoCall( $kwApp, [ \Nino\Modules\Text\Keys::class, 'apiDelete' ], [ 'key' => KW_SOME ] );
clearstatcache();
check( 'a delete leaves a language file that does not hold the key as it is, in whatever form it is written in', $status === 200 && (string) file_get_contents( $kwOdd ) === $kwOddBytes && isset( \Nino\Text::entry( $kwApp, KW_SOME )['values'] ) === false );

\Nino\Filesystem::removeDir( ninoSandboxDir( $kwApp ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $kwApp ). '-snap' );

// --- Text Keys: what still names a key that was renamed or deleted -----------------------------------------------

echo "Text Keys - a rename and a delete name the templates, roles and accounts that still name the key, and change none of them\n";

$rfApp = kwWorld( 'text-keys-references' );

// The templates name texts as the source of the components of the test feature, which the register knows
$rfApp['/nino/modules'] = [ '\\Nino\\Modules\\Kit' ];
\Nino\Features::registerComponents( $rfApp );
$rfOld = KW_NAME;
$rfNew = '/project/company/other/name';
$rfRight = \Nino\Modules\Text\Admin::UPDATE_PERM;
$rfKey = \Nino\Modules\Text\Keys::MANAGE_PERM;

// What is named, as one line each: the kind and the name
$rfNames = static fn( mixed $body ): array => array_map( static fn( array $reference ): string => $reference['kind']. ':'. $reference['name'], is_array( $body ) === true ? ( $body['references'] ?? [] ) : [] );
$rfCall = static function( string $mail, string $method, array $data ) use ( &$rfApp ): array {

	if( ( \Nino\Auth::getCurrentUser( $rfApp )['mail'] ?? '' ) !== $mail )
		\Nino\Auth::loginUser( $rfApp, $mail, 'correct horse battery staple' );

	return ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, $method ], $data );
};
// The sign-in writes the account's record: what a request is held to is the file after it
$rfAs = static function( string $mail ) use ( &$rfApp ): void {
	if( ( \Nino\Auth::getCurrentUser( $rfApp )['mail'] ?? '' ) !== $mail )
		\Nino\Auth::loginUser( $rfApp, $mail, 'correct horse battery staple' );
};
$rfConfig = static fn(): string => (string) file_get_contents( ninoSandboxDir( $rfApp ). '/private/config.php' );

// Roles: one that holds the old key exactly, a wildcard that reaches the old and the new key, one that reaches the old only, one that is described
// for another key, the door of the panel, full access, the whole scope of the panel, and a right of another panel
$rfApp['/nino/auth/roles'] = [
	'zeta-exact' 	=> [ 'label' => 'Zeta', 'perms' => [ $rfRight. $rfOld ] ],
	'exact' 		=> [ 'label' => 'Exact', 'perms' => [ $rfRight. $rfOld ] ],
	'both' 			=> [ 'label' => 'Both', 'perms' => [ $rfRight. '/project/company/*' ] ],
	'oldonly' 	=> [ 'label' => 'Old only', 'perms' => [ $rfRight. '/project/company/general/*' ] ],
	'sibling' 	=> [ 'label' => 'Sibling', 'perms' => [ $rfRight. KW_LOC ] ],
	'door' 			=> [ 'label' => 'Door', 'perms' => [ \Nino\Modules\Text\Admin::MANAGE_PERM ] ],
	'all' 			=> [ 'label' => 'All', 'perms' => [ '/*' ] ],
	'scope' 		=> [ 'label' => 'Scope', 'perms' => [ '/_admin/text/*' ] ],
	'other' 		=> [ 'label' => 'Other', 'perms' => [ '/_admin/images/manage' ] ],
	'alpha-exact' => [ 'label' => 'Alpha', 'perms' => [ $rfRight. $rfOld ] ],
];
\Nino\AppData::writeContentData( $rfApp, [ '/nino/auth/roles' ] );

ninoUser( $rfApp, 'keysonly@example.com', [ $rfKey ] );
\Nino\Auth::insertUser( $rfApp, 'exact2@example.com', 'correct horse battery staple', [ $rfRight. $rfOld, '/_admin/images/manage' ] );
\Nino\Auth::insertUser( $rfApp, 'exact1@example.com', 'correct horse battery staple', [ $rfRight. $rfOld ] );
\Nino\Auth::insertUser( $rfApp, '12345', 'correct horse battery staple', [ $rfRight. $rfOld ] );
\Nino\Auth::insertUser( $rfApp, 'member@example.com', 'correct horse battery staple', [], 'exact' );
\Nino\Auth::insertUser( $rfApp, 'wild@example.com', 'correct horse battery staple', [ $rfRight. '/project/company/general/*' ] );
\Nino\Auth::insertUser( $rfApp, 'users@example.com', 'correct horse battery staple', [ $rfKey, \Nino\Modules\Users\Admin::MANAGE_PERM ] );

check( 'the world has the roles and the accounts it is asked about in config.php', ( ( include ninoSandboxDir( $rfApp ). '/private/config.php' )['/nino/auth/roles'] ?? [] ) === $rfApp['/nino/auth/roles']
	&& isset( ( include ninoSandboxDir( $rfApp ). '/private/config.php' )['/nino/auth/user']['exact2@example.com'] ) === true );

// The templates: a fill, the source of a component by ~name and a component that is given the key
\Nino\Filesystem::putFileContent( $rfApp, '/templates/page-reffill.tpl', "<p>[[/template/page-refcomp/intro/title]]</p>\n<p>[[/template/page-reffill/own/line]]</p>\n" );
\Nino\Filesystem::putFileContent( $rfApp, '/templates/page-refcomp.tpl', "[band-wrap id=\"intro\"][band-row][band-col]\n	[band-title ~title]\n[/band-col][/band-row][/band-wrap]\n" );
\Nino\Filesystem::putFileContent( $rfApp, '/templates/page-reftext.tpl', "[prose /template/page-refcomp/intro/title]\n" );
$rfTemplateKey = '/template/page-refcomp/intro/title';

// What keys/scan answers for these templates is what it answers on the base, byte for byte
[ $status, $body ] = ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, 'apiScan' ] );
check( 'keys/scan answers for these templates what it answered before the report was added, byte for byte', $status === 200 && json_encode( $body ) === '{"missing":[{"key":"\/template\/page-home\/hero\/missing","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/other","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/third","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-news\/a\/b","files":["page-news.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-refcomp\/intro\/title","files":["page-refcomp.tpl","page-reffill.tpl","page-reftext.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-reffill\/own\/line","files":["page-reffill.tpl"],"kind":"create","writer":null,"hint":null,"owner":null}],"alsoUsed":[]}' );

// Two more worlds of templates: one that reads a key twice - as a fill twice and as the source of a component -, and one with a comment, a placeholder
// that is no key, a component source by name and an escaped mark
\Nino\Filesystem::putFileContent( $rfApp, '/templates/page-refmulti.tpl', "[[/template/page-refcomp/intro/title]] [[/template/page-refcomp/intro/title]]\n[prose /template/page-refcomp/intro/title]\n" );
[ $status, $body ] = ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, 'apiScan' ] );
check( 'keys/scan answers for a template that reads one key three times what it answered before the report was added, byte for byte, with the template once', $status === 200 && json_encode( $body ) === '{"missing":[{"key":"\/template\/page-home\/hero\/missing","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/other","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/third","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-news\/a\/b","files":["page-news.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-refcomp\/intro\/title","files":["page-refcomp.tpl","page-reffill.tpl","page-refmulti.tpl","page-reftext.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-reffill\/own\/line","files":["page-reffill.tpl"],"kind":"create","writer":null,"hint":null,"owner":null}],"alsoUsed":[]}' );
\Nino\Filesystem::putFileContent( $rfApp, '/templates/page-refnote.tpl', "<!-- nino:template-name Note -->\n<p>[[placeholder]]</p>\n[band-wrap id=\"intro\"][band-row][band-col][prose ~intro-text][/band-col][/band-row][/band-wrap]\n<p>\\[[/template/page-refnote/escaped/line]]</p>\n" );
[ $status, $body ] = ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, 'apiScan' ] );
check( 'keys/scan answers for a template with a comment, a placeholder, a source by name and an escaped mark what it answered before the report was added, byte for byte', $status === 200 && json_encode( $body ) === '{"missing":[{"key":"\/template\/page-home\/hero\/missing","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/other","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-home\/hero\/third","files":["page-home.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-news\/a\/b","files":["page-news.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-refcomp\/intro\/title","files":["page-refcomp.tpl","page-reffill.tpl","page-refmulti.tpl","page-reftext.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-reffill\/own\/line","files":["page-reffill.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-refnote\/escaped\/line","files":["page-refnote.tpl"],"kind":"create","writer":null,"hint":null,"owner":null},{"key":"\/template\/page-refnote\/intro\/intro-text","files":["page-refnote.tpl"],"kind":"create","writer":null,"hint":null,"owner":null}],"alsoUsed":[]}' );

[ $status ] = ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, 'apiCreate' ], [ 'key' => $rfTemplateKey, 'value' => 'Title' ] );
check( 'the key the templates read is made', $status === 200 );
$rfSnap = kwSnapshot( $rfApp );

echo "...rights\n";

$rfAs( 'dev@example.com' );
$was = $rfConfig();
[ $status, $body ] = $rfCall( 'dev@example.com', 'apiRename', [ 'key' => $rfOld, 'newKey' => $rfNew ] );
check( 'a rename answers by a holder of the right to manage users: the roles that hold the old key exactly, the accounts that hold it exactly with their mails - one made of digits is a mail like the others -, each kind sorted by name though they were made in another order, and the roles whose wildcard stops short of the new key - and no other role',
	$status === 200 && ( $body['ok'] ?? false ) === true && ( $body['key'] ?? '' ) === $rfNew && $rfNames( $body ) === [ 'account:12345', 'account:exact1@example.com', 'account:exact2@example.com', 'role:alpha-exact', 'role:exact', 'role:zeta-exact', 'uncovered:oldonly' ] );
check( '...each entry names the old key as its field, and the answer has nothing besides ok, key and references', array_unique( array_column( $body['references'], 'field' ) ) === [ $rfOld ] && array_keys( $body ) === [ 'ok', 'key', 'references' ] );
check( '...a role that reaches both keys, one described for another key, the door of the panel, full access, the scope of the panel and a right of another panel are not named, nor an account that holds the right through a role', array_intersect( $rfNames( $body ), [ 'role:both', 'uncovered:both', 'role:sibling', 'uncovered:sibling', 'role:door', 'uncovered:door', 'role:all', 'role:scope', 'uncovered:other', 'account:member@example.com', 'account:wild@example.com' ] ) === [] );
check( '...and no role and no account is written: config.php is as it was', $rfConfig() === $was );

kwRestore( $rfApp, $rfSnap );
[ $status, $body ] = $rfCall( 'keysonly@example.com', 'apiRename', [ 'key' => $rfOld, 'newKey' => $rfNew ] );
check( 'a holder of the right to manage keys who may not manage users is told the roles by their ids, sorted by name within their kind, and how many accounts there are, as one entry of the kind accounts, and no mail anywhere in the answer',
	$status === 200 && $rfNames( $body ) === [ 'accounts:3', 'role:alpha-exact', 'role:exact', 'role:zeta-exact', 'uncovered:oldonly' ] && str_contains( json_encode( $body ), '@example.com' ) === false );
check( '...a count is a number of accounts that is above zero, and the entry names the old key as its field like every other', $body['references'][0]['kind'] === 'accounts' && $body['references'][0]['name'] === '3' && array_unique( array_column( $body['references'], 'field' ) ) === [ $rfOld ] );

kwRestore( $rfApp, $rfSnap );
$rfAs( 'users@example.com' );
$was = $rfConfig();
[ $status, $body ] = $rfCall( 'users@example.com', 'apiDelete', [ 'key' => $rfOld ] );
check( 'a delete names the roles and the accounts that hold the key exactly, and no role whose wildcard stops short of anything', $status === 200 && ( $body['ok'] ?? false ) === true && array_keys( $body ) === [ 'ok', 'references' ]
	&& $rfNames( $body ) === [ 'account:12345', 'account:exact1@example.com', 'account:exact2@example.com', 'role:alpha-exact', 'role:exact', 'role:zeta-exact' ] );
check( '...with no change of config.php', $rfConfig() === $was );

[ $status ] = $rfCall( 'users@example.com', 'apiCreate', [ 'key' => $rfOld, 'value' => 'Firma' ] );
[ $status, $body ] = $rfCall( 'keysonly@example.com', 'apiDelete', [ 'key' => $rfOld ] );
check( 'the same name made anew after a delete is named on its next delete, too: the right was left behind and attaches to it', $status === 200 && $rfNames( $body ) === [ 'accounts:3', 'role:alpha-exact', 'role:exact', 'role:zeta-exact' ] );

kwRestore( $rfApp, $rfSnap );
[ $status, $body ] = $rfCall( 'dev@example.com', 'apiRename', [ 'key' => KW_LOC, 'newKey' => '/project/company/general/motto-new' ] );
check( 'a rename inside the wildcard of a role leaves that role out, and names the role that holds the key exactly', $status === 200 && $rfNames( $body ) === [ 'role:sibling' ] );

[ $status, $body ] = $rfCall( 'dev@example.com', 'apiDelete', [ 'key' => KW_SOME ] );
check( 'a key that nothing names answers an empty list, and the field is there', $status === 200 && array_key_exists( 'references', $body ) === true && $body['references'] === [] );

[ $status, $body ] = $rfCall( 'dev@example.com', 'apiRename', [ 'key' => KW_GLO, 'newKey' => KW_GLO ] );
check( 'a rename to the name the key has answers an empty list', $status === 200 && ( $body['references'] ?? null ) === [] );

echo "...a report that cannot fail a write that stands\n";

// A record of an account that is no array, as one written by hand: the rest is named, the write stands and has its line of the log
$rfPost = static function( string $action, array $data ) use ( &$rfApp ): array {
	[ $status, $body ] = ninoCall( $rfApp, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	return [ $status, $body ];
};
foreach( [ 'keys/rename' => [ 'key' => $rfOld, 'newKey' => $rfNew ], 'keys/delete' => [ 'key' => $rfOld ] ] as $action => $data ) {
	kwRestore( $rfApp, $rfSnap );
	$rfAs( 'dev@example.com' );
	$rfApp['/nino/auth/user']['junk@example.com'] = 'x';
	$logged = count( kwLog( $rfApp ) );
	[ $status, $body ] = $rfPost( $action, $data );
	check( $action. ' with a record of an account that is no array is 200, names the others, and has its line of the log', $status === 200 && in_array( 'role:exact', $rfNames( $body ), true ) === true && in_array( 'account:exact1@example.com', $rfNames( $body ), true ) === true
		&& str_contains( json_encode( $body ), 'junk' ) === false && count( kwLog( $rfApp ) ) === $logged + 1 );
	unset( $rfApp['/nino/auth/user']['junk@example.com'] );
}

// Whatever a reader throws while the report is gathered, the write that stands is answered as a success, with nothing named, and has its line of the log
$rfRoles = $rfApp['/nino/auth/roles'];
foreach( [ 'keys/rename' => [ 'key' => $rfOld, 'newKey' => $rfNew ], 'keys/delete' => [ 'key' => $rfOld ] ] as $action => $data ) {
	kwRestore( $rfApp, $rfSnap );
	$rfAs( 'dev@example.com' );
	$logged = count( kwLog( $rfApp ) );
	$rfApp['/nino/auth/roles'] = new class implements \IteratorAggregate { public function getIterator(): \Iterator { throw new \RuntimeException( 'a reader that throws' ); } };
	[ $status, $body ] = $rfPost( $action, $data );
	$rfApp['/nino/auth/roles'] = $rfRoles;
	check( $action. ' whose report throws is 200 with an empty list, the texts are written and the log has its line', $status === 200 && ( $body['references'] ?? null ) === [] && \Nino\Text::entry( $rfApp, $rfOld ) === null && count( kwLog( $rfApp ) ) === $logged + 1 );
}

echo "...templates\n";

kwRestore( $rfApp, $rfSnap );
[ $status, $body ] = $rfCall( 'dev@example.com', 'apiRename', [ 'key' => $rfTemplateKey, 'newKey' => '/template/page-refcomp/intro/heading' ] );
check( 'a rename names every template that reads the old key: as a fill, as the source ~name of a component and as the source of a component - once each, though one reads it three times, and with the old key as the field of each', $status === 200 && array_unique( array_column( $body['references'], 'field' ) ) === [ $rfTemplateKey ]
	&& $rfNames( $body ) === [ 'template:page-refcomp.tpl', 'template:page-reffill.tpl', 'template:page-refmulti.tpl', 'template:page-reftext.tpl' ] );

kwRestore( $rfApp, $rfSnap );
[ $status, $body ] = $rfCall( 'dev@example.com', 'apiDelete', [ 'key' => $rfTemplateKey ] );
$rfTemplates = array_column( $body['references'] ?? [], 'name' );
[ , $scan ] = ninoCall( $rfApp, [ \Nino\Modules\Text\Keys::class, 'apiScan' ] );
check( 'a delete names exactly the templates that keys/scan lists for the key it left without a text', $status === 200 && $rfTemplates !== [] && array_column( $scan['missing'], 'files', 'key' )[$rfTemplateKey] === $rfTemplates
	&& array_unique( array_column( $body['references'], 'kind' ) ) === [ 'template' ] );

echo "...a refusal\n";

kwRestore( $rfApp, $rfSnap );
$was = kwBytes( $rfApp );
foreach( [ 'a key that is not there' => [ 'apiDelete', [ 'key' => '/project/company/general/nowhere' ], 404 ], 'a name that is taken' => [ 'apiRename', [ 'key' => $rfOld, 'newKey' => KW_LOC ], 409 ],
	'a key of the system' => [ 'apiDelete', [ 'key' => KW_PAGE ], 400 ], 'a new name that is no key' => [ 'apiRename', [ 'key' => $rfOld, 'newKey' => 'no key' ], 400 ] ] as $what => [ $method, $data, $code ] ) {
	[ $status, $body ] = $rfCall( 'dev@example.com', $method, $data );
	check( $what. ' is refused with '. $code. ' and no references', $status === $code && is_array( $body ) === true && array_key_exists( 'references', $body ) === false && kwBytes( $rfApp ) === $was );
}

foreach( [ 'apiRename' => [ 'key' => $rfOld, 'newKey' => $rfNew ], 'apiDelete' => [ 'key' => $rfOld ] ] as $method => $data ) {
	$failed = kwRequest( $rfApp, $method, $data, 'write', 1 );
	check( $method. ' that could not write is a 500 with the code of it and no references, and nothing is written', $failed['status'] === 500 && ( $failed['body']['code'] ?? '' ) === 'keys_incomplete' && array_key_exists( 'references', $failed['body'] ) === false && kwBytes( $rfApp ) === $was );
}

foreach( [ 'apiRename' => [ 'key' => $rfOld, 'newKey' => $rfNew ], 'apiDelete' => [ 'key' => $rfOld ] ] as $method => $data ) {
	[ $status, $body ] = $rfCall( 'exact1@example.com', $method, $data );
	check( $method. ' by an account that holds a right to this key and not the right to manage keys is 403, and says nothing of what names the key', $status === 403 && array_key_exists( 'references', is_array( $body ) === true ? $body : [] ) === false && kwBytes( $rfApp ) === $was );
}

\Nino\Filesystem::removeDir( ninoSandboxDir( $rfApp ) );
\Nino\Filesystem::removeDir( ninoSandboxDir( $rfApp ). '-snap' );

echo "\n";

/*	The search of the workbench: what the Text panel finds is the keys of its own list, in the working language first, each
	with the address that opens its row and its key; what the Images panel finds is the slots its list holds. Asked as the
	palette asks it, through admin/find, by the rights of the account	*/
echo "admin/find - texts and image slots\n";

$fnApp = kwWorld( 'text-find' );
$fnPut = static function( array &$app, string $path, array $add ): void {
	\Nino\Filesystem::putFileContent( $app, $path, $add + \Nino\Filesystem::getFileContent( $app, $path, [] ) );
};

// Keys of every kind the panel sorts into rows, each with a word that only the checks use
$fnKeys = [ '/template/page-home/hero/lead', '/template/common/footer/text', '/project/company/general/city', '/feature/consent/category-necessary/name', '/module/legal/imprint/title',
	'/_nino/webpage/site-news/name', '/_nino/webpage/ghost/name', '/_nino/webpage/a/b/name', '/_nino/webpage/plainpage/name', '/_nino/locale/de_DE/name', '/notes/n1', '/lone', '/0/zero/x', '/a/b/c', '/project/a/b', '/project/a/b/c/d', '/template/a/b' ];
$fnRows = [];
foreach( $fnKeys as $fnKey )
	$fnRows['[['. $fnKey. ']]'] = 'parityword '. $fnKey;

$fnMany = [];
for( $i = 1; $i <= 10; $i++ )
	$fnMany['[[/project/many/item/k'. $i. ']]'] = 'manynadel '. $i;

$fnOther = [];
for( $i = 1; $i <= 12; $i++ )
	$fnOther['[[/project/other/item/k'. $i. ']]'] = 'othernadel '. $i;
$fnPut( $fnApp, '/text/en_US.php', $fnOther );
$fnPut( $fnApp, '/text/de_DE.php', $fnRows + $fnMany + [
	'[[/project/find/order/second]]'	=> 'Quartz zwei',
	'[[/project/find/html/body]]'			=> '<p>Hallo <b>htmlnadel</b> Welt</p>',
	'[[/project/find/markup/plain]]'	=> '&lt;script&gt;alert(1)&lt;/script&gt; &#91;&#91;/project/company/general/fax&#93;&#93; markupnadel',
	'[[/project/find/markup/raw]]'		=> 'Sag [[/project/company/general/fax]] rohnadel',
	'[[/project/find/split/part]]'		=> 'Beginn und dann mehr Text bis zum Fund splitnadel am Ende dieses langen Textes, der lang genug ist, um ihn zu kuerzen, damit er nicht ganz ausgegeben wird',
	'[[/_admin/find/hidden]]'					=> 'adminnadel',
] );
$fnPut( $fnApp, '/text/en_US.php', [ '[[/project/find/order/first]]' => 'Quartz first', '[[/project/find/order/third]]' => 'Quartz third', '[[/project/find/only/english]]' => 'englishnadel', '[[/project/find/split/part]]' => 'English split' ] );
$fnPut( $fnApp, '/text/fr_FR.php', [ '[[/project/find/only/french]]' => 'frenchnadel' ] );

// A page of a template with no category: the Routes panel does not list it, and the Text panel has a row of its own for its details
\Nino\Filesystem::mutate( $fnApp, '/config.php', static function( array $config ): array {
	$config['/nino/http/routes']['GET://plainpage'] = [ 'uri' => '/plainpage', 'body' => '[template /templates/plain.v2]' ];
	return $config;
} );
unset( $fnApp['./nino/filesystem/cache'], $fnApp['./nino/html/filecache'], $fnApp['./nino/locales/text'] );

$fnFind = static function( array &$app, string $query, string $locale = 'de_DE' ): array {
	[ $status, $body ] = ninoCall( $app, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'q' => $query, 'locale' => $locale ], 'admin/find' );
	return [ $status, array_column( $body['groups'] ?? [], null, 'screen' ) ];
};
$fnOf = static fn( array $groups, string $screen ): array => $groups[$screen]['hits'] ?? [];

[ , $fnListed ] = ninoCall( $fnApp, [ \Nino\Modules\Text\Admin::class, 'apiKeys' ] );
$fnTexts = array_column( $fnListed['keys'], 'key' );
check( 'the sandbox lists the keys of every kind, and the page that has no category', count( array_intersect( $fnKeys, $fnTexts ) ) === count( $fnKeys ) && in_array( '/plainpage', array_column( $fnListed['pages'], 'uri' ), true ) === true );
check( 'listed() is the selection of keys/list: the same keys in the same order, with no hidden key and no key of the workbench', array_column( \Nino\Modules\Text\Admin::listed( $fnApp ), 'key' ) === $fnTexts
	&& in_array( KW_LOC, $fnTexts, true ) === false && in_array( '/_admin/find/hidden', $fnTexts, true ) === false );

// The row of every kind of key is the one the panel's own script puts it in: the script is run on the keys and pages the list answers
$fnNode = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if( $fnNode === '' )
	echo "  --  node is not there: the rows of the keys are not held to textkeys.js\n";
else {
	$process = proc_open( [ $fnNode, __DIR__. '/fixtures/admin/text-rows.js' ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
	fwrite( $pipes[0], (string) json_encode( [ 'keys' => $fnTexts, 'pages' => $fnListed['pages'] ] ) );
	fclose( $pipes[0] );
	$scripted = json_decode( (string) stream_get_contents( $pipes[1] ), true );
	stream_get_contents( $pipes[2] );
	proc_close( $process );

	$fnWhere = [];
	foreach( \Nino\Modules\Text\Admin::find( $fnApp, 'parityword', 1000 ) as $hit )
		$fnWhere[$hit['hint']] = $hit['parts'];

	$wrong = [];
	foreach( $fnKeys as $fnKey )
		if( ( $fnWhere[$fnKey] ?? null ) !== ( $scripted[$fnKey] ?? 0 ) )
			$wrong[] = $fnKey;

	check( 'the parts of a hit are those textKeys.hashParts() gives the key, for a key of a template, of the common template, of a project, a feature and a module, the details of a page, of a page with no category, of one the project has no route of, of a language, and the keys a project made up', $wrong === [] && count( $fnWhere ) >= count( $fnKeys ) );
}

$fnTree = static function( array &$app ): string {
	$hash = [];
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ninoSandboxDir( $app ). '/private', FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			$hash[$file->getPathname()] = md5_file( $file->getPathname() ). filemtime( $file->getPathname() );
	ksort( $hash );
	return md5( (string) json_encode( $hash ) );
};
[ $status, $groups ] = $fnFind( $fnApp, 'quartz' );
check( 'a text found in the working language comes before the ones that only another language holds, whatever the order of the keys', $status === 200 && array_column( $fnOf( $groups, 'text' ), 'hint' ) === [ '/project/find/order/second', '/project/find/order/first', '/project/find/order/third' ]
	&& array_column( $fnOf( $groups, 'text' ), 'locale' ) === [ '', 'en_US', 'en_US' ] && $fnOf( $groups, 'text' )[1]['label'] === 'Quartz first' );
[ , $groups ] = $fnFind( $fnApp, 'quartz', 'en_US' );
check( '...and the working language is the one posted: in English the English texts are first and the German one carries its code', array_column( $fnOf( $groups, 'text' ), 'hint' ) === [ '/project/find/order/first', '/project/find/order/third', '/project/find/order/second' ]
	&& array_column( $fnOf( $groups, 'text' ), 'locale' ) === [ '', '', 'de_DE' ] );
check( '...and the ones of the working language and then the others make up the most asked for and no more', array_column( \Nino\Modules\Text\Admin::find( $fnApp, 'quartz', 2 ), 'hint' ) === [ '/project/find/order/second', '/project/find/order/first' ] );

[ , $groups ] = $fnFind( $fnApp, 'willkommen' );
check( 'a word in the text finds its key: the label is the text, the hint the key, the tab the Text panel, the parts the row and the key', $fnOf( $groups, 'text' ) === [ [ 'label' => 'Willkommen', 'hint' => '/template/page-home/hero/title', 'tab' => 'text', 'parts' => [ 'template/page-home', '/template/page-home/hero/title' ], 'locale' => '' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'bienvenue' );
check( 'a word that only the French text has finds it with the code of that language, and the text of that language as the label', array_column( $fnOf( $groups, 'text' ), 'locale' ) === [ 'fr_FR' ] && array_column( $fnOf( $groups, 'text' ), 'label' ) === [ 'Bienvenue' ] );
[ , $groups ] = $fnFind( $fnApp, 'frenchnadel englishnadel' );
check( 'every word has to be in one language: two words that two languages hold each find nothing', $fnOf( $groups, 'text' ) === [] );
[ , $groups ] = $fnFind( $fnApp, 'FRENCHNADEL' );
check( 'a key that is only in one language other than the working one is found there, in capitals and folded alike', array_column( $fnOf( $groups, 'text' ), 'hint' ) === [ '/project/find/only/french' ] );

[ , $groups ] = $fnFind( $fnApp, 'company general name' );
check( 'the words may be in the key: the label is then the beginning of the text', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ 'Firma' ] && array_column( $fnOf( $groups, 'text' ), 'hint' ) === [ KW_NAME ] );
[ , $groups ] = $fnFind( $fnApp, 'company general native' );
check( '...where the working language has no text of it the label is the key - the text of another language is not shown for a find in the key', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ KW_NATIVE0 ] && array_column( $fnOf( $groups, 'text' ), 'locale' ) === [ '' ] );
[ , $groups ] = $fnFind( $fnApp, 'splitnadel' );
$piece = $fnOf( $groups, 'text' )[0]['label'] ?? '';
check( 'a long text is cut around the find, at both ends if need be, and holds the word', str_contains( $piece, 'splitnadel' ) === true && str_ends_with( $piece, '…' ) === true && mb_strlen( $piece, 'UTF-8' ) <= 82 && mb_strlen( $piece, 'UTF-8' ) < mb_strlen( 'Beginn und dann mehr Text bis zum Fund splitnadel am Ende dieses langen Textes', 'UTF-8' ) + 20 );
[ , $groups ] = $fnFind( $fnApp, 'phone' );
check( 'a key that is one text for every language is found in the working language, with its text', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ '+49 1' ] && array_column( $fnOf( $groups, 'text' ), 'locale' ) === [ '' ] );

[ , $groups ] = $fnFind( $fnApp, 'immer' );
check( 'a hidden key is not found - the panel lists none, and could not open it', $fnOf( $groups, 'text' ) === [] );
[ , $groups ] = $fnFind( $fnApp, 'adminnadel' );
check( '...nor a key of the workbench', $fnOf( $groups, 'text' ) === [] );

// A text is text
[ , $groups ] = $fnFind( $fnApp, 'htmlnadel' );
check( 'the tags of a text with markup are not in what is found', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ 'Hallo htmlnadel Welt' ] );
[ , $groups ] = $fnFind( $fnApp, 'markupnadel' );
check( 'a plain text that holds a tag and a shortcode goes out as the characters it is', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ '<script>alert(1)</script> [[/project/company/general/fax]] markupnadel' ] );
[ , $groups ] = $fnFind( $fnApp, 'rohnadel' );
check( '...and a reference to another text is not resolved', array_column( $fnOf( $groups, 'text' ), 'label' ) === [ 'Sag [[/project/company/general/fax]] rohnadel' ] );

// The most a group shows, and that there are more
[ , $groups ] = $fnFind( $fnApp, 'manynadel' );
check( 'more than eight texts are eight hits and "more"', count( $fnOf( $groups, 'text' ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['text']['more'] ?? false ) === true );
check( '...and a panel is asked for no more than one over what is shown', count( \Nino\Modules\Text\Admin::find( $fnApp, 'manynadel', \Nino\Admin\Admin::FIND_MOST + 1 ) ) === \Nino\Admin\Admin::FIND_MOST + 1 && count( \Nino\Modules\Text\Admin::find( $fnApp, 'manynadel', 3 ) ) === 3 );
// PHP does not interrupt a panel: its loop asks whether its time is up, and gives back what it has
$fnTime = new ReflectionProperty( \Nino\Admin\Admin::class, '_findDeadline' );
$fnTime->setValue( null, hrtime( true ) - 1 );
check( 'a panel whose time is up gives back what it has found so far - nothing, where it has not begun', \Nino\Modules\Text\Admin::find( $fnApp, 'manynadel', 9 ) === [] );
$fnTime->setValue( null, null );
check( '...and the same asked within its time finds them', count( \Nino\Modules\Text\Admin::find( $fnApp, 'manynadel', 9 ) ) === 9 );

// Hits that only another language holds are no more than the list shows
[ , $groups ] = $fnFind( $fnApp, 'othernadel' );
check( 'twelve texts that only English holds are eight hits with the code of that language and "more"', count( $fnOf( $groups, 'text' ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['text']['more'] ?? false ) === true && array_unique( array_column( $fnOf( $groups, 'text' ), 'locale' ) ) === [ 'en_US' ] );
check( '...and the panel gives no more than it is asked for', count( \Nino\Modules\Text\Admin::find( $fnApp, 'othernadel', 9 ) ) === 9 );

// The slots
[ $status ] = ninoCall( $fnApp, [ \Nino\Modules\Images\Slots::class, 'apiCreate' ], [ 'uri' => '/home/stage', 'label' => "B\u{fc}hne", 'width' => '1200', 'height' => '600' ] );
check( 'a slot is made', $status === 200 );
ninoCall( $fnApp, [ \Nino\Modules\Images\Slots::class, 'apiCreate' ], [ 'uri' => '/home/footer-logo', 'label' => "Fu\u{df}zeile Logo", 'width' => '300', 'height' => '100' ] );
[ , $groups ] = $fnFind( $fnApp, 'buhne' );
check( 'a slot is found by its name, folded: the label is the name, the hint the key, the parts the key - one part, the slashes in it', $fnOf( $groups, 'images' ) === [ [ 'label' => "B\u{fc}hne", 'hint' => '/home/stage', 'tab' => 'images', 'parts' => [ '/home/stage' ], 'locale' => '' ] ] );
for( $i = 1; $i <= 10; $i++ )
	ninoCall( $fnApp, [ \Nino\Modules\Images\Slots::class, 'apiCreate' ], [ 'uri' => '/many/slot-'. $i, 'label' => 'Slotnadel '. $i, 'width' => '10', 'height' => '10' ] );
[ , $groups ] = $fnFind( $fnApp, 'slotnadel' );
check( 'more than eight slots are eight hits and "more", and a panel of slots gives no more than it is asked for', count( $fnOf( $groups, 'images' ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['images']['more'] ?? false ) === true && count( \Nino\Modules\Images\Admin::find( $fnApp, 'slotnadel', 3 ) ) === 3 );
\Nino\Filesystem::mutate( $fnApp, '/config.php', static function( array $config ): array { $config['/nino/html/images']['/home/nameless'] = [ 'label' => '', 'width' => 10, 'height' => 10, 'filename' => null ]; return $config; } );
$fnApp['/nino/html/images']['/home/nameless'] = [ 'label' => '', 'width' => 10, 'height' => 10, 'filename' => null ];
unset( $fnApp['./nino/filesystem/cache'] );
[ , $groups ] = $fnFind( $fnApp, 'nameless' );
check( 'a slot with no name is found by its key and is named by it', array_column( $fnOf( $groups, 'images' ), 'label' ) === [ '/home/nameless' ] && array_column( $fnOf( $groups, 'images' ), 'hint' ) === [ '/home/nameless' ] );
[ , $groups ] = $fnFind( $fnApp, 'fusszeile footer' );
check( '...by name and key together, folded', array_column( $fnOf( $groups, 'images' ), 'hint' ) === [ '/home/footer-logo' ] && array_column( $fnOf( $groups, 'images' ), 'label' ) === [ "Fu\u{df}zeile Logo" ] );
[ , $groups ] = $fnFind( $fnApp, 'zzzzz' );
check( '...and nothing for a word nobody holds', $groups === [] );
$fnTime->setValue( null, hrtime( true ) - 1 );
check( '...and a panel of slots whose time is up gives back what it has: nothing, where it has not begun', \Nino\Modules\Images\Admin::find( $fnApp, 'buhne', 9 ) === [] );
$fnTime->setValue( null, null );

// By the rights of the account: the door of the panel is the whole check, as for its list
$fnFinder = static function( array $app, string $mail, array $perms ): array {
	\Nino\Auth::logoutUser( $app );
	ninoUser( $app, $mail, $perms );
	return $app;
};
$fnAs = static function( array $app, string $query ) use ( $fnFind ): array {
	return array_keys( $fnFind( $app, $query )[1] );
};
$fnBoth = $fnFinder( $fnApp, 'bothfind@example.com', [ \Nino\Modules\Text\Admin::MANAGE_PERM, \Nino\Modules\Images\Admin::MANAGE_PERM ] );
$fnEditor = $fnFinder( $fnApp, 'editorfind@example.com', \Nino\Modules\Users\Roles::defaults( $fnApp )['editor']['perms'] );
$fnImagesOnly = $fnFinder( $fnApp, 'imagesfind@example.com', [ \Nino\Modules\Images\Admin::MANAGE_PERM ] );
$fnScoped = $fnFinder( $fnApp, 'scopedfind@example.com', [ \Nino\Modules\Text\Admin::MANAGE_PERM, '/_admin/text/update/project/company/*' ] );
$fnOther = $fnFinder( $fnApp, 'otherfind@example.com', [ '/_admin/elements/manage' ] );
check( 'an account with the right of the Text panel gets a group of texts and none of slots, one with the right of the Images panel the reverse', $fnAs( $fnBoth, 'buhne' ) === [ 'images' ] && $fnAs( $fnBoth, 'willkommen' ) === [ 'text' ]
	&& $fnAs( $fnImagesOnly, 'buhne' ) === [ 'images' ] && $fnAs( $fnImagesOnly, 'willkommen' ) === [] );
check( '...the role of an editor, which holds the content panels, gets both', $fnAs( $fnEditor, 'buhne' ) === [ 'images' ] && $fnAs( $fnEditor, 'willkommen' ) === [ 'text' ] );
check( '...an account with the right of neither gets no group of them', $fnAs( $fnOther, 'buhne' ) === [] && $fnAs( $fnOther, 'willkommen' ) === [] );
check( '...a right to write some keys only narrows no list: the account finds what the list lists, the keys it may not write too', $fnAs( $fnScoped, 'willkommen' ) === [ 'text' ] && $fnAs( $fnScoped, 'firma' ) === [ 'text' ] );

// Nothing is written, nothing is logged: the first request of a session logs the sign-in, which is no search
$fnFind( $fnApp, 'willkommen' );
$fnLogged = count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) );
$fnBefore = $fnTree( $fnApp );
$fnFind( $fnApp, 'willkommen' );
$fnFind( $fnApp, 'buhne' );
$fnFind( $fnApp, 'manynadel' );
check( 'a search writes nothing: not a file of the project, not a line of the log', $fnTree( $fnApp ) === $fnBefore && count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) ) === $fnLogged && $fnLogged > 0 );

echo "\n";

ninoDone( $appData );
