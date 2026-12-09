<?php
declare(strict_types=1);

/**
 *	Nino
 *	elements-unit-removed-smoke.php		Test of what \Nino\Elements keeps of an element of a feature's install unit that is deleted
 *										for good: its name goes on the list '/nino/elements/removed' whether the feature is on or off,
 *										so that no switching on, update or re-apply of the unit makes it, and an element made
 *										under the name takes it off. Run with the real kernel: the features are switched on and off
 *										with Features::activate() and deactivate(), the elements deleted with deleteElement(), and
 *										two deletions are made by two processes of their own.
 *
 *	Usage: php tests/elements-unit-removed-smoke.php
 */

define( 'NINO_FEATURES_DIR', __DIR__. '/fixtures/features-unit' );

require __DIR__. '/harness.php';

$appData = ninoSandbox( 'elements-unit-removed' );
$sandbox = ninoSandboxDir( $appData );

foreach( [ 'private/templates', 'private/text', 'private/assets', 'public/images' ] as $directory )
	mkdir( $sandbox. '/'. $directory, 0777, true );

\Nino\Filesystem::putFileContent( $appData, '/config.php', [
	'/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ], '/nino/modules' => [],
	'/nino/html/assets' => [], '/nino/http/routes' => [],
] );
\Nino\AppData::init( $appData );

/** What config.php holds as the list, read from the file */
$stored = static function() use ( &$appData ): array {
	return \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )[ \Nino\Elements::REMOVED ] ?? [];
};
/** The ids of a type, in any bucket of its file */
$ids = static function( string $type ) use ( &$appData ): array {
	$file = \Nino\Filesystem::getFileContent( $appData, '/elements/'. $type. '.php', [] );
	$found = [];
	foreach( $file as $bucket => $elements )
		if( $bucket !== 'model' && $bucket !== 'title' && is_array( $elements ) === true )
			foreach( array_keys( $elements ) as $id )
				if( $id !== '*' )
					$found[$id] = true;
	ksort( $found );
	return array_keys( $found );
};

// --- The reader ----------------------------------------------------------------------

echo "Features::unitElementIds\n";

check( 'a feature that was never switched on has no record, and its unit is not read', \Nino\Features::unitElementIds( $appData, 'shelf' ) === [] && \Nino\Features::unitElementIds( $appData, 'stock' ) === [] );
check( 'the first activation brings the elements', \Nino\Features::activate( $appData, 'shelf' ) === true && $ids( 'shelf' ) === [ 'a', 'b', 'c', 'd', 'e', 'f' ] && $ids( 'privacy' ) === [ 'shelf' ] );
check( 'a switched on feature names the elements its unit brings, the type with or without the slash', \Nino\Features::unitElementIds( $appData, 'shelf' ) === [ 'a', 'b', 'c', 'd', 'e', 'f' ] && \Nino\Features::unitElementIds( $appData, '/shelf' ) === [ 'a', 'b', 'c', 'd', 'e', 'f' ] );
check( 'a type no unit brings has no names', \Nino\Features::unitElementIds( $appData, 'notes' ) === [] && \Nino\Features::unitElementIds( $appData, '' ) === [] );
check( 'a feature that is off keeps its names, and $on asks for the ones that are on', \Nino\Features::deactivate( $appData, 'shelf' ) === true && \Nino\Features::unitElementIds( $appData, 'shelf' ) === [ 'a', 'b', 'c', 'd', 'e', 'f' ] && \Nino\Features::unitElementIds( $appData, 'shelf', true ) === [] );
\Nino\Features::activate( $appData, 'shelf' );
echo "\n";

// --- Deleted while the feature is on -----------------------------------------------------

echo "An element of a unit deleted for good, the feature on\n";

check( 'the delete of every language puts the name on the list, in config.php', \Nino\Elements::deleteElement( $appData, '/shelf/a', '*' ) === true && $stored() === [ 'shelf' => [ 'a' ] ] );
check( '...and the element is gone from every language', ! in_array( 'a', $ids( 'shelf' ), true ) );
check( 'switching off and on does not bring it back', \Nino\Features::deactivate( $appData, 'shelf' ) === true && \Nino\Features::activate( $appData, 'shelf' ) === true && ! in_array( 'a', $ids( 'shelf' ), true ) && $stored() === [ 'shelf' => [ 'a' ] ] );
echo "\n";

// --- Deleted while the feature is off ------------------------------------------------------

echo "An element of a unit deleted for good, the feature off\n";

\Nino\Features::deactivate( $appData, 'shelf' );
check( 'the delete puts the name on the list', \Nino\Elements::deleteElement( $appData, '/shelf/b', '*' ) === true && $stored() === [ 'shelf' => [ 'a', 'b' ] ] );
check( 'switching on does not bring it back', \Nino\Features::activate( $appData, 'shelf' ) === true && ! in_array( 'b', $ids( 'shelf' ), true ) && in_array( 'c', $ids( 'shelf' ), true ) );
\Nino\Features::deactivate( $appData, 'shelf' );
$report = [];
\Nino\Features::activate( $appData, 'shelf', [], $report, false );
check( '...nor does the next update or activation', ! in_array( 'b', $ids( 'shelf' ), true ) );
\Nino\Features::activate( $appData, 'shelf', [], $report, true );
check( '...nor the re-apply of the unit (the reapply flag of activate())', ! in_array( 'b', $ids( 'shelf' ), true ) && ! in_array( 'a', $ids( 'shelf' ), true ) );

\Nino\Features::deactivate( $appData, 'shelf' );
check( 'making the element anew, the feature off, takes the name off the list', \Nino\Elements::insertElement( $appData, '/shelf/b', [ 'title' => 'Neu' ], 'de_DE' ) !== false && $stored() === [ 'shelf' => [ 'a' ] ] );
check( '...and an element the editor made is not touched by the next activation', \Nino\Features::activate( $appData, 'shelf' ) === true && ( \Nino\Filesystem::getFileContent( $appData, '/elements/shelf.php', [] )['de_DE']['b']['title'] ?? '' ) === 'Neu' );
echo "\n";

// --- What is no business of the kernel's list --------------------------------------------------

echo "Elements that are not kept\n";

\Nino\Features::deactivate( $appData, 'shelf' );
$before = $stored();

check( 'the delete of one language is no delete for good: nothing is written', \Nino\Elements::deleteElement( $appData, '/shelf/d', 'de_DE' ) === true && $stored() === $before && in_array( 'd', $ids( 'shelf' ), true ) );
check( 'an element of the project\'s own in the type of a unit is nothing the unit brings', ( function() use ( &$appData, $stored, $before ) {
	\Nino\Elements::insertElement( $appData, '/shelf/mine', [ 'title' => 'Mein' ], 'de_DE' );
	\Nino\Elements::deleteElement( $appData, '/shelf/mine', '*' );
	return $stored() === $before;
} )() );
check( 'a type no unit brings: nothing is written', ( function() use ( &$appData, $stored, $before ) {
	\Nino\Elements::insertElementType( $appData, '/notes', [ 'title' => [ 'type' => 'string', 'locale' => true ] ] );
	\Nino\Elements::insertElement( $appData, '/notes/a', [ 'title' => 'x' ], 'de_DE' );
	\Nino\Elements::deleteElement( $appData, '/notes/a', '*' );
	return $stored() === $before;
} )() );
// The module of the legal texts listens as it does in a project: it keeps the sections of its own unit and of the features that are on
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', [ \Nino\Modules\Legal::class, 'callbackCommitted' ] );
check( 'a section of the privacy policy of a feature that is off is left to the module of the legal texts, as it has been: nothing is written, and the next activation brings it back', ( function() use ( &$appData, $stored, $before, $ids ) {
	$deleted = \Nino\Elements::deleteElement( $appData, '/privacy/shelf', '*' ) === true && $stored() === $before && ! in_array( 'shelf', $ids( 'privacy' ), true );
	return $deleted === true && \Nino\Features::activate( $appData, 'shelf' ) === true && in_array( 'shelf', $ids( 'privacy' ), true );
} )() );

// A feature that was never switched on: what is in its type is the project's
\Nino\Elements::insertElementType( $appData, '/stock', [ 'title' => [ 'type' => 'string', 'locale' => true ] ] );
\Nino\Elements::insertElement( $appData, '/stock/z', [ 'title' => 'Mein Z' ], 'de_DE' );
check( 'the delete of a name a feature never switched on brings writes nothing', \Nino\Elements::deleteElement( $appData, '/stock/z', '*' ) === true && $stored() === $before );
check( '...and its first activation brings the element', \Nino\Features::activate( $appData, 'idle' ) === true && $ids( 'stock' ) === [ 'z' ] );
echo "\n";

// --- A listener of a package that keeps the same entry --------------------------------------------

echo "A listener that keeps the same list\n";

\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, array &$change ): void {
	if( ( $change['type'] ?? '' ) !== '/shelf' || $change['operation'] !== 'delete' || $change['locale'] !== '*' )
		return;
	$id = \Nino\Elements::getElementUriFromUri( $change['uri'] );
	$removed = \Nino\AppData::stored( $appData, \Nino\Elements::REMOVED, [] );
	if( in_array( $id, (array) ( $removed['shelf'] ?? [] ), true ) === true )
		return;
	$removed['shelf'][] = $id;
	\Nino\Filesystem::lockFile( $appData, '/config.php' );
	$appData[ \Nino\Elements::REMOVED ] = $removed;
	\Nino\AppData::writeContentData( $appData, [ \Nino\Elements::REMOVED ] );
	\Nino\Filesystem::unlockFile( $appData, '/config.php' );
} );
\Nino\Elements::deleteElement( $appData, '/shelf/c', '*' );
check( 'an entry the package would write is there once', array_count_values( $stored()['shelf'] ?? [] )['c'] === 1 );
echo "\n";

// --- Two processes ------------------------------------------------------------------------------------

echo "Two deletions, in two processes\n";

\Nino\Features::deactivate( $appData, 'shelf' );
$stale = $appData;

$script = $sandbox. '/delete.php';
file_put_contents( $script, "<?php\ndefine( 'NINO_FEATURES_DIR', \$argv[1] );\nrequire \$argv[2];\n"
	. "\$app = [ './nino/uid' => \$argv[3] ];\n\\Nino\\AppData::prepare( \$app );\n"
	. "\$app['./nino/filesystem/path'] = \$argv[3];\n\$app['./nino/filesystem/configpath'] = \$argv[3]. '/private';\n\$app['./nino/filesystem/contentpath'] = \$argv[3]. '/private';\n\$app['./nino/filesystem/publicpath'] = \$argv[3]. '/public';\n"
	. "\$app['./nino/locales/current'] = 'de_DE';\n\\Nino\\AppData::init( \$app );\n"
	. "echo \\Nino\\Elements::deleteElement( \$app, '/shelf/e', '*' ) === true ? \"deleted\\n\" : \"failed\\n\";\nflush();\n" );

$child = proc_open( [ PHP_BINARY, $script, NINO_FEATURES_DIR, __DIR__. '/harness.php', $sandbox ], [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
stream_set_timeout( $pipes[1], 30 );
$said = trim( (string) fgets( $pipes[1] ) );
fclose( $pipes[1] );
fclose( $pipes[2] );
proc_close( $child );

check( 'a process of its own deletes an element and the name is on the list', $said === 'deleted' && in_array( 'e', $stored()['shelf'] ?? [], true ) );

$appData = $stale;
check( 'the process that booted before it deletes another: both names are on the list', \Nino\Elements::deleteElement( $appData, '/shelf/f', '*' ) === true
	&& in_array( 'e', $stored()['shelf'] ?? [], true ) === true && in_array( 'f', $stored()['shelf'] ?? [], true ) === true );
\Nino\Features::activate( $appData, 'shelf' );
check( '...and neither comes back with the switching on', ! in_array( 'e', $ids( 'shelf' ), true ) && ! in_array( 'f', $ids( 'shelf' ), true ) );
echo "\n";

// --- A delete that waits for the lock ----------------------------------------------------------

echo "A delete while another process holds the lock of config.php\n";

\Nino\Features::deactivate( $appData, 'shelf' );
$boot = "<?php\ndefine( 'NINO_FEATURES_DIR', \$argv[1] );\nrequire \$argv[2];\n"
	. "\$app = [ './nino/uid' => \$argv[3] ];\n\\Nino\\AppData::prepare( \$app );\n"
	. "\$app['./nino/filesystem/path'] = \$argv[3];\n\$app['./nino/filesystem/configpath'] = \$argv[3]. '/private';\n\$app['./nino/filesystem/contentpath'] = \$argv[3]. '/private';\n\$app['./nino/filesystem/publicpath'] = \$argv[3]. '/public';\n"
	. "\$app['./nino/locales/current'] = 'de_DE';\n\\Nino\\AppData::init( \$app );\n";
$signal = $sandbox. '/go';
file_put_contents( $sandbox. '/holder.php', $boot
	. "\\Nino\\Filesystem::lockFile( \$app, '/config.php' );\n"
	. "\$removed = \\Nino\\AppData::stored( \$app, \\Nino\\Elements::REMOVED, [] );\necho \"locked\\n\";\nflush();\n"
	. "while( is_file( \$argv[4] ) === false )\n\tusleep( 10000 );\n"
	. "\$removed['shelf'][] = 'held';\n\$app[ \\Nino\\Elements::REMOVED ] = \$removed;\n\\Nino\\AppData::writeContentData( \$app, [ \\Nino\\Elements::REMOVED ] );\n"
	. "\\Nino\\Filesystem::unlockFile( \$app, '/config.php' );\necho \"released\\n\";\n" );
file_put_contents( $sandbox. '/waiter.php', $boot
	. "echo \"booted\\n\";\nflush();\necho \\Nino\\Elements::deleteElement( \$app, '/shelf/d', '*' ) === true ? \"deleted\\n\" : \"failed\\n\";\nflush();\n" );

$spec = [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ];
$holder = proc_open( [ PHP_BINARY, $sandbox. '/holder.php', NINO_FEATURES_DIR, __DIR__. '/harness.php', $sandbox, $signal ], $spec, $holderPipes );
stream_set_timeout( $holderPipes[1], 30 );
$held = trim( (string) fgets( $holderPipes[1] ) );
$waiter = proc_open( [ PHP_BINARY, $sandbox. '/waiter.php', NINO_FEATURES_DIR, __DIR__. '/harness.php', $sandbox ], $spec, $waiterPipes );
stream_set_timeout( $waiterPipes[1], 30 );
$booted = trim( (string) fgets( $waiterPipes[1] ) );

// The deleter has booted and deletes: while the other process holds the lock it has no answer (it waits for the lock); that both names end on the list is what shows the lock of the list
$read = [ $waiterPipes[1] ]; $write = $except = null;
$early = stream_select( $read, $write, $except, 2 );
check( 'a process of its own holds the lock of config.php and another one boots', $held === 'locked' && $booted === 'booted' );
check( 'the delete waits for the lock: no answer while it is held', $early === 0 );

file_put_contents( $signal, 'go' );
$deleted = trim( (string) fgets( $waiterPipes[1] ) );
$releasedLine = trim( (string) fgets( $holderPipes[1] ) );
foreach( [ $holderPipes, $waiterPipes ] as $pipes )
	foreach( $pipes as $pipe )
		fclose( $pipe );
proc_close( $holder );
proc_close( $waiter );

check( 'once the lock is let go the delete goes through', $deleted === 'deleted' && $releasedLine === 'released' );
check( 'both names are on the list: the one the holder wrote and the one deleted while it held the lock', in_array( 'held', $stored()['shelf'] ?? [], true ) === true && in_array( 'd', $stored()['shelf'] ?? [], true ) === true );
echo "\n";

ninoDone( $appData );
