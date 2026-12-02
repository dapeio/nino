<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	elements-smoke.php		Dependency-free smoke test for \Nino\Elements: insert, update and
 *											delete of element types and elements, an element reference holding
 *											several elements, sequential uris, queryElementValues(), the sort,
 *											offset and limit of queryElements(), seed() and the 'elements' key
 *											of an install unit, the [element], [elements] and [elementvalues]
 *											shortcodes that draw them, an element that takes what it has no
 *											value for in a language from another, the element of a loop that a component
 *											of the register reads with .field, and the hook points of the accounts and
 *											of the elements. Runs against an isolated sandbox directory, never
 *											touches the real project data.
 *
 *	Usage: php tests/elements-smoke.php
 */

require __DIR__. '/harness.php';

/**
 *	Probe whether a Filesystem::lockFile()'d path's sidecar .lock file is
 *	currently free, via a second, independent file handle - flock() is per
 *	open-file-description, so this genuinely conflicts with a handle Nino
 *	itself is still holding open, the same way a second request would.
 *	Releases its own probe lock again before returning, so it never leaves
 *	the sidecar locked for whatever runs next.
 *
 *	The same probe is in runtime-smoke.php: two suites call it, and it is
 *	no helper the harness should carry.
 *
 *	@param		string		$sandbox			Sandbox root (./nino/filesystem/path)
 *	@param		string		$filename			Locked path as passed to lockFile(), eg. '/elements/foo.php'
 *
 *	@return		bool										True if the lock was free (and has now been released again)
 */
function probeLockFree( string $sandbox, string $filename ): bool {
	$lockPath	= $sandbox. '/private/data/.locks/'. sha1( $filename ). '.lock';
	$probe		= @fopen( $lockPath, 'c' );
	if( $probe === false )
		return false;
	$free = flock( $probe, LOCK_EX | LOCK_NB );
	if( $free === true )
		flock( $probe, LOCK_UN );
	fclose( $probe );
	return $free;
}

// Build an isolated sandbox appData, bypassing Nino\init()'s session/error-handler bootstrap
$appData = ninoSandbox( 'elements' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";


// --- Elements ------------------------------------------------------------

echo "Elements::insertElementType / insertElement / updateElement / deleteElement\n";

$model = [
	'title' => [ 'type' => 'string', 'locale' => true ],
	'views' => [ 'type' => 'integer', 'default' => 0 ],
	'price' => [ 'type' => 'double' ],
	'rating' => [ 'type' => 'double', 'default' => 5 ],
	'invalidDefault' => [ 'type' => 'integer', 'default' => 'not-an-integer' ],
];

check( 'insertElementType creates a new type', \Nino\Elements::insertElementType( $appData, '/testtype', $model ) !== false );
check( 'insertElementType rejects a duplicate type', \Nino\Elements::insertElementType( $appData, '/testtype', $model ) === false );
check( 'element type I/O uses one canonical cache path', isset( $appData['./nino/filesystem/cache']['/elements/testtype.php'] ) === true && isset( $appData['./nino/filesystem/cache']['/elements//testtype.php'] ) === false );
$storedModel = \Nino\Elements::getElementModel( $appData, '/testtype' );
check( 'a whole-number double default is normalized to a double', gettype( $storedModel['rating']['default'] ?? null ) === 'double' );
check( 'an invalid optional-field default is not persisted into the model', isset( $storedModel['invalidDefault'] ) === false );

$notADirectory = $sandbox. '/not-a-private-directory';
file_put_contents( $notADirectory, 'x' );
$typeWriteFailure = $appData;
$typeWriteFailure['./nino/filesystem/cache'] = [];
$typeWriteFailure['./nino/filesystem/contentpath'] = $notADirectory;
check( 'insertElementType reports a failed type-file write', \Nino\Elements::insertElementType( $typeWriteFailure, '/cannot-write', $model ) === false );
unlink( $notADirectory );

$inserted = \Nino\Elements::insertElement( $appData, '/testtype/item1', [ 'title' => 'Hello' ], 'de_DE' );
check( 'insertElement returns the new element', is_array( $inserted ) === true );
check( 'insertElement applies the locale field', ( $inserted['title'] ?? null ) === 'Hello' );
check( 'insertElement applies the type default', ( $inserted['views'] ?? null ) === 0 );
check( 'insertElement rejects a duplicate uri', \Nino\Elements::insertElement( $appData, '/testtype/item1', [ 'title' => 'Again' ], 'de_DE' ) === false );

// A whole-number 'double' round-trips through json_decode() as an 'integer' (json has no int/float
// distinction for a value without a decimal point) - must be accepted and coerced, not rejected
$wholeNumberDouble = \Nino\Elements::insertElement( $appData, '/testtype/item2', [ 'title' => 'Priced', 'price' => 5 ], 'de_DE' );
check( 'insertElement accepts a whole-number int for a double field', is_array( $wholeNumberDouble ) === true );
check( 'insertElement coerces the whole-number int into an actual double', gettype( $wholeNumberDouble['price'] ?? null ) === 'double' );
\Nino\Elements::deleteElement( $appData, '/testtype/item2', 'de_DE' );

// Required fields: presence is enough for boolean/integer/double (0/false are
// legitimate values, not "missing") - only string/array need an actual non-empty value
\Nino\Elements::insertElementType( $appData, '/reqtype', [
	'title' 	=> [ 'type' => 'string', 'required' => true ],
	'tags' 		=> [ 'type' => 'array', 'required' => true ],
	'count' 	=> [ 'type' => 'integer', 'required' => true ],
	'active' 	=> [ 'type' => 'boolean', 'required' => true ],
] );

check( 'insertElement rejects a missing required string field', \Nino\Elements::insertElement( $appData, '/reqtype/item1', [ 'title' => '', 'tags' => [ 'a' ], 'count' => 1, 'active' => true ], 'de_DE' ) === false );
check( 'insertElement rejects an empty required array field', \Nino\Elements::insertElement( $appData, '/reqtype/item1', [ 'title' => 'x', 'tags' => [], 'count' => 1, 'active' => true ], 'de_DE' ) === false );
check( 'insertElement accepts a legitimate 0 for a required integer field', \Nino\Elements::insertElement( $appData, '/reqtype/item1', [ 'title' => 'x', 'tags' => [ 'a' ], 'count' => 0, 'active' => true ], 'de_DE' ) !== false );
\Nino\Elements::deleteElement( $appData, '/reqtype/item1', '*' );
check( 'insertElement accepts a legitimate false for a required boolean field', \Nino\Elements::insertElement( $appData, '/reqtype/item2', [ 'title' => 'x', 'tags' => [ 'a' ], 'count' => 1, 'active' => false ], 'de_DE' ) !== false );
\Nino\Elements::deleteElement( $appData, '/reqtype/item2', '*' );

// An image is exempt from "required" on purpose: the element form uploads
// its file only once the element exists and has a uri to attach it to, so
// enforcing the flag here would reject the very insert that has to come
// first - the type could never get an element at all. A model carrying the
// flag from an older version or from hand-editing must not be that dead end
\Nino\Elements::insertElementType( $appData, '/reqimagetype', [
	'title' 	=> [ 'type' => 'string', 'required' => true ],
	'photo' 	=> [ 'type' => 'image', 'required' => true, 'width' => 40, 'height' => 40 ],
] );

check( 'insertElement accepts an element whose required image field has no file yet', \Nino\Elements::insertElement( $appData, '/reqimagetype/item1', [ 'title' => 'x', 'photo' => '' ], 'de_DE' ) !== false );
check( '...and one that omits the image field entirely', \Nino\Elements::insertElement( $appData, '/reqimagetype/item2', [ 'title' => 'x' ], 'de_DE' ) !== false );
check( 'the exemption is image-only - a required string alongside it is still enforced', \Nino\Elements::insertElement( $appData, '/reqimagetype/item3', [ 'title' => '', 'photo' => '' ], 'de_DE' ) === false );
check( 'a filename passed for an image field is still stored', ( \Nino\Elements::updateElement( $appData, '/reqimagetype/item1', [ 'photo' => 'reqimagetype/item1/photo.webp' ], 'de_DE' )['photo'] ?? null ) === 'reqimagetype/item1/photo.webp' );

\Nino\Elements::deleteElement( $appData, '/reqimagetype/item1', '*' );
\Nino\Elements::deleteElement( $appData, '/reqimagetype/item2', '*' );

// Regression: every early return between taking the type file's write lock
// and putFileContent() (which is the only place that used to release it)
// leaked that lock for the rest of the request - a required-field
// validation failure is one of them. Probed via a second, independent file
// handle on the sidecar .lock file, since Nino's own re-lock check inside
// the same $appData would otherwise mask a leak as "already holding it".
\Nino\Elements::insertElement( $appData, '/reqtype/leaktest', [ 'title' => '', 'tags' => [ 'a' ], 'count' => 1, 'active' => true ], 'de_DE' );
check( 'insertElement releases the type file lock after a required-field validation failure', probeLockFree( $sandbox, '/elements/reqtype.php' ) === true );

$fetched = \Nino\Elements::getElement( $appData, '/testtype/item1', 'de_DE' );
check( 'getElement finds the inserted element', is_array( $fetched ) === true && $fetched['title'] === 'Hello' );

$updated = \Nino\Elements::updateElement( $appData, '/testtype/item1', [ 'title' => 'Hello updated' ], 'de_DE' );
check( 'updateElement changes the field value', is_array( $updated ) === true && $updated['title'] === 'Hello updated' );
check( 'updateElement rejects an unknown uri', \Nino\Elements::updateElement( $appData, '/testtype/does-not-exist', [ 'title' => 'x' ], 'de_DE' ) === false );

// getElement( ..., '*' ) must resolve to the locale that actually has data,
// not just return the global defaults
$wildcard = \Nino\Elements::getElement( $appData, '/testtype/item1', '*' );
check( 'getElement( *, ) resolves to a locale with actual data', is_array( $wildcard ) === true && $wildcard['title'] === 'Hello updated' );

// updateElement without re-sending "title" must not lose the existing value
// (it depends on the same '*' fallback resolution internally)
$partialUpdate = \Nino\Elements::updateElement( $appData, '/testtype/item1', [], 'de_DE' );
check( 'updateElement preserves fields that are not re-sent', is_array( $partialUpdate ) === true && $partialUpdate['title'] === 'Hello updated' );

// A partial update must merge the locale it is actually targeting, and only
// persist the supplied keys. The old wildcard merge picked the first locale
// that happened to exist and then wrote every merged field into en_US - a
// global counter update could silently replace its English title with German.
\Nino\Elements::updateElement( $appData, '/testtype/item1', [ 'title' => 'Hello English' ], 'en_US' );
$partialGlobalUpdate = \Nino\Elements::updateElement( $appData, '/testtype/item1', [ 'views' => 7 ], 'en_US' );
$afterPartialDe = \Nino\Elements::getElement( $appData, '/testtype/item1', 'de_DE' );
$afterPartialEn = \Nino\Elements::getElement( $appData, '/testtype/item1', 'en_US' );
check( 'a partial global update returns the requested locale\'s complete element', is_array( $partialGlobalUpdate ) === true && $partialGlobalUpdate['title'] === 'Hello English' && $partialGlobalUpdate['views'] === 7 );
check( 'a partial global update does not overwrite the target locale from another locale', $afterPartialEn['title'] === 'Hello English' );
check( 'a partial global update leaves the other locale untouched', $afterPartialDe['title'] === 'Hello updated' && $afterPartialDe['views'] === 7 );

$resetDefault = \Nino\Elements::updateElement( $appData, '/testtype/item1', [ 'views' => 0 ], 'en_US' );
$typeOnDisk = include \Nino\Filesystem::path( $appData, '/elements/testtype.php' );
check( 'updating a field back to its model default returns that default', ( $resetDefault['views'] ?? null ) === 0 );
check( 'resetting to a default removes the stale explicit override on disk', isset( $typeOnDisk['*']['item1']['views'] ) === false );
check( 'the inherited default is visible in every locale', \Nino\Elements::getElement( $appData, '/testtype/item1', 'de_DE' )['views'] === 0 );
\Nino\Elements::updateElement( $appData, '/testtype/item1', [ 'views' => 7 ], 'en_US' );

// A field callback may normalize an element URI from a supplied slug. The
// triggering update is intentionally partial: all omitted localized/global
// fields must move with the URI instead of disappearing with the old key.
\Nino\Callbacks::registerCallback( $appData, '/tests/elements/slug-uri', function( array &$appData, array &$data ): array {
	$data['.uri'] = '/renametest/'. $data['slug'];
	return $data;
} );
\Nino\Elements::insertElementType( $appData, '/renametest', [
	'slug' 			=> [ 'type' => 'string', 'callbacks' => [ '/tests/elements/slug-uri' ] ],
	'title' 		=> [ 'type' => 'string', 'locale' => true ],
	'description' => [ 'type' => 'string', 'locale' => true ],
	'views' 			=> [ 'type' => 'integer' ],
] );
\Nino\Elements::insertElement( $appData, '/renametest/old', [ 'slug' => 'old', 'title' => 'Deutsch', 'description' => 'Beschreibung', 'views' => 4 ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/renametest/old', [ 'title' => 'English', 'description' => 'Description' ], 'en_US' );
$renamed = \Nino\Elements::updateElement( $appData, '/renametest/old', [ 'slug' => 'new' ], 'de_DE' );
check( 'a callback-driven partial URI rename succeeds at the destination', is_array( $renamed ) === true && ( $renamed['.uri'] ?? null ) === '/renametest/new' );
check( 'a URI rename preserves omitted localized fields in the updated locale', $renamed['title'] === 'Deutsch' && $renamed['description'] === 'Beschreibung' );
check( 'a URI rename preserves omitted fields in every other locale too', ( \Nino\Elements::getElement( $appData, '/renametest/new', 'en_US' )['description'] ?? null ) === 'Description' );
check( 'a URI rename preserves omitted global fields', ( $renamed['views'] ?? null ) === 4 );
check( 'a URI rename removes the old element key', \Nino\Elements::getElement( $appData, '/renametest/old', '*' ) === false );

$queried = \Nino\Elements::queryElements( $appData, '/testtype', [ 'title' => '%updated%' ], 'de_DE', [] );
check( 'queryElements finds the element via wildcard match', count( $queried ) === 1 );
check( 'queryElements returns no hits for a non-matching query', \Nino\Elements::queryElements( $appData, '/testtype', [ 'title' => 'nope' ], 'de_DE', [] ) === [] );

// Regression: locale '*' used to only ever look inside the '*' bucket itself
// (treating '*' as if it were just another locale key), silently missing any
// element that only exists under a locale-specific key - true for a
// hand-authored type with no global model fields at all (eg. portfolio.php),
// where an element inserted via insertElement() always gets a '*' shell entry,
// but hand-authored content can plainly omit it
// Note the top-level "title" key here (the type's own display name, a plain
// string - every real hand-authored type file has one) - a naive
// array_keys($typeData) to enumerate "every locale" would trip over it
\Nino\Filesystem::putFileContent( $appData, '/elements/wildcardtest.php', [
	'title' 	=> 'Wildcard Test',
	'model' 	=> [ 'title' => [ 'type' => 'string', 'locale' => true ] ],
	'*' 			=> [ '*' => [] ],
	'de_DE' 	=> [ 'a' => [ 'title' => 'Eins' ], 'b' => [ 'title' => 'Zwei' ] ],
	'en_US' 	=> [ 'a' => [ 'title' => 'One' ], 'b' => [ 'title' => 'Two' ] ],
] );

check( 'queryElements( locale: * ) finds elements that only exist under a locale key, not just the "*" bucket', count( \Nino\Elements::queryElements( $appData, '/wildcardtest', [], '*', [] ) ) === 2 );
check( 'queryElements( locale: * ) with a query matches across every locale, not just "*"\'s (empty) data', count( \Nino\Elements::queryElements( $appData, '/wildcardtest', [ 'title' => 'One' ], '*', [] ) ) === 1 );
check( 'queryElements( locale: de_DE ) is unaffected - still only searches that one locale', count( \Nino\Elements::queryElements( $appData, '/wildcardtest', [ 'title' => 'One' ], 'de_DE', [] ) ) === 0 );

// A type uri is written with or without its slashes wherever one is accepted
// (getElementFile() trims its own), but the hits were built by gluing the uri
// as given to the element's name - so '/wildcardtest/' asked for
// '/wildcardtest//a' and found nothing at all
$slashSpellings = [];
foreach( [ '/wildcardtest', '/wildcardtest/', 'wildcardtest', 'wildcardtest/' ] as $spelling )
	$slashSpellings[$spelling] = array_column( \Nino\Elements::queryElements( $appData, $spelling, [], 'de_DE', [] ), '.uri' );
check( 'a type uri is the same type however its slashes are written', $slashSpellings === array_fill_keys(
	[ '/wildcardtest', '/wildcardtest/', 'wildcardtest', 'wildcardtest/' ], [ '/wildcardtest/a', '/wildcardtest/b' ] ) );

// A boolean is stored as one, and '(string) false' is '' - so a query for the
// off state matched nothing, whatever it was written as, while the on state
// worked. The two spellings a query can use for a boolean are 1/0
\Nino\Filesystem::putFileContent( $appData, '/elements/flagtest.php', [
	'title' 	=> 'Flag Test',
	'model' 	=> [ 'live' => [ 'type' => 'boolean' ] ],
	'*' 			=> [ '*' => [], 'on' => [ 'live' => true ], 'off' => [ 'live' => false ] ],
] );
check( 'a query finds the elements whose boolean is off', array_column( \Nino\Elements::queryElements( $appData, '/flagtest', [ 'live' => '0' ], '*', [] ), '.uri' ) === [ '/flagtest/off' ] );
check( '...as well as the ones whose boolean is on', array_column( \Nino\Elements::queryElements( $appData, '/flagtest', [ 'live' => '1' ], '*', [] ), '.uri' ) === [ '/flagtest/on' ] );

// What a write refuses is one check, valueError(), and whoever validates
// ahead of a write asks it - the Translations import kept a copy that
// compared loosely, so '1' passed its whitelist of '01' and the kernel then
// refused the whole element. Strict lists, the (array) cast a hand-written
// model relies on, a whole number for a double, and a reference's rules
$refuses = fn( array $field, mixed $value ): bool => \Nino\Elements::valueError( $field, $value ) !== null;
check( 'a whitelist is a list of values: \'1\' is not \'01\', and \'01\' is', $refuses( [ 'type' => 'string', 'whitelist' => [ '01' ] ], '1' ) === true && $refuses( [ 'type' => 'string', 'whitelist' => [ '01' ] ], '01' ) === false );
check( 'a list written as one value is that one value', $refuses( [ 'type' => 'string', 'whitelist' => '01' ], '01' ) === false && $refuses( [ 'type' => 'string', 'blacklist' => 'x' ], 'x' ) === true );
check( 'a blacklist refuses strictly too', $refuses( [ 'type' => 'integer', 'blacklist' => [ 1 ] ], 1 ) === true && $refuses( [ 'type' => 'integer', 'blacklist' => [ '1' ] ], 1 ) === false );
check( 'the type is checked as the write checks it: a whole number is a double, a fraction is no integer', $refuses( [ 'type' => 'double' ], 5 ) === false && $refuses( [ 'type' => 'integer' ], 5.5 ) === true && $refuses( [ 'type' => 'date' ], '2026-01-01' ) === false );
check( 'a reference may only point into its type, and an empty one is no reference', $refuses( [ 'type' => 'element', 'elementType' => 'tags' ], '/tags/a' ) === false && $refuses( [ 'type' => 'element', 'elementType' => 'tags' ], '/people/a' ) === true && $refuses( [ 'type' => 'element', 'elementType' => 'tags' ], '' ) === false );
check( 'a list reference refuses a foreign uri, a duplicate and one entry too many', $refuses( [ 'type' => 'element', 'elementType' => 'tags', 'multiple' => 2 ], [ '/tags/a', '/tags/b' ] ) === false && $refuses( [ 'type' => 'element', 'elementType' => 'tags', 'multiple' => 2 ], [ '/tags/a', '/people/b' ] ) === true && $refuses( [ 'type' => 'element', 'elementType' => 'tags', 'multiple' => 2 ], [ '/tags/a', '/tags/a' ] ) === true && $refuses( [ 'type' => 'element', 'elementType' => 'tags', 'multiple' => 2 ], [ '/tags/a', '/tags/b', '/tags/c' ] ) === true );
check( 'the answer names what the write would say', str_contains( (string) \Nino\Elements::valueError( [ 'type' => 'string', 'whitelist' => [ '01' ] ], '1', 'code', '/t/x' ), 'not whitelisted' ) === true );
// The one list of field types: a model keeps every type in it and nothing else
$everyType = [];
foreach( \Nino\Elements::FIELD_TYPES as $fieldType )
	$everyType[ 'f_'. $fieldType ] = $fieldType === 'element' ? [ 'type' => 'element', 'elementType' => 'tags' ] : [ 'type' => $fieldType ];
$everyType['f_video'] = [ 'type' => 'video' ];
\Nino\Elements::insertElementType( $appData, '/typelisttest', $everyType );
check( 'a model keeps every field type the kernel names, and drops one it does not', array_keys( \Nino\Elements::getElementModel( $appData, '/typelisttest' ) ) === array_map( fn( string $t ): string => 'f_'. $t, \Nino\Elements::FIELD_TYPES ) );

// The type file and the elements read out of it shared one cache map, keyed
// by uri - so once a type had been read, asking for the type uri as if it
// were an element handed back that type's whole locale bucket, every element
// in it, as one element
\Nino\Elements::queryElements( $appData, '/wildcardtest', [], 'de_DE', [] );
check( 'a type uri is not an element, however often the type has been read', \Nino\Elements::getElement( $appData, '/wildcardtest', 'de_DE' ) === false );

// The existence check for an insert stood outside the lock the write takes,
// so two requests inserting the same uri both passed it and the second one
// merged its fields into the first one's element. Checked where the write
// happens now, which is the only place it can be checked
\Nino\Elements::insertElementType( $appData, '/racetest', [ 'title' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElement( $appData, '/racetest/one', [ 'title' => 'First' ], '*' );
// insertElement()'s own look happens before the lock, so the interleaving is
// what it cannot see: the write itself is driven directly here, which is
// exactly the state the second request arrives in
$writeElement = new ReflectionMethod( '\Nino\Elements', '_writeElementData' );
$writeElement->setAccessible( true );

ninoWarnings();
$secondInsert = $writeElement->invokeArgs( null, [ &$appData, '/racetest/one', [ 'title' => 'Second' ], '*', false ] );
$raceWarnings = ninoWarnings();
check( 'inserting an element that is already there is refused where the write happens, not only before it', $secondInsert === false
	&& str_contains( implode( ' ', $raceWarnings ), 'already exists' ) === true );
check( '...and leaves the one that is there as it was', ( \Nino\Elements::getElement( $appData, '/racetest/one', '*' )['title'] ?? null ) === 'First' );

// --- Elements::queryElementValues() - distinct values of one model key ---

\Nino\Elements::insertElementType( $appData, '/valuetest', [
	'title'		=> [ 'type' => 'string' ],
	'category'	=> [ 'type' => 'string', 'options' => [ 'Consulting', 'Design', 'Development' ] ],
	'tag'			=> [ 'type' => 'string' ], // no options - a free field
] );
\Nino\Elements::insertElement( $appData, '/valuetest/a', [ 'title' => 'A', 'category' => 'Design', 'tag' => 'red' ], '*' );
\Nino\Elements::insertElement( $appData, '/valuetest/b', [ 'title' => 'B', 'category' => 'Design', 'tag' => 'blue' ], '*' );
\Nino\Elements::insertElement( $appData, '/valuetest/c', [ 'title' => 'C', 'category' => 'Consulting', 'tag' => 'red' ], '*' );

$categoryValues = \Nino\Elements::queryElementValues( $appData, '/valuetest', 'category', [], '*', [] );
check( 'queryElementValues returns declared options in model order', array_column( $categoryValues, 'value' ) === [ 'Consulting', 'Design', 'Development' ] );
check( 'queryElementValues counts matching elements per declared value, including a count of 0', array_column( $categoryValues, 'count' ) === [ 1, 2, 0 ] );

$tagValues = \Nino\Elements::queryElementValues( $appData, '/valuetest', 'tag', [], '*', [] );
check( 'queryElementValues falls back to observed values for a field without options', array_column( $tagValues, 'value' ) === [ 'red', 'blue' ] );
check( '...with counts of how often each was actually used', array_column( $tagValues, 'count' ) === [ 2, 1 ] );

$redOnly = \Nino\Elements::queryElementValues( $appData, '/valuetest', 'category', [ 'tag' => 'red' ], '*', [] );
check( 'queryElementValues scopes its counts to the given query, exactly like queryElements()', array_column( $redOnly, 'count' ) === [ 1, 1, 0 ] );

check( 'queryElementValues returns the given default for an unknown key', \Nino\Elements::queryElementValues( $appData, '/valuetest', 'nope', [], '*', 'fallback' ) === 'fallback' );
check( 'queryElementValues returns the given default for an unknown type', \Nino\Elements::queryElementValues( $appData, '/no-such-type', 'category', [], '*', 'fallback' ) === 'fallback' );

\Nino\Elements::insertElementType( $appData, '/emptyvaluetest', [ 'category' => [ 'type' => 'string', 'options' => [ 'X', 'Y' ] ] ] );
check( 'queryElementValues returns every declared option at count 0 when no element exists yet',
	\Nino\Elements::queryElementValues( $appData, '/emptyvaluetest', 'category', [], '*', [] ) === [ [ 'value' => 'X', 'count' => 0 ], [ 'value' => 'Y', 'count' => 0 ] ] );

\Nino\Elements::insertElementType( $appData, '/novaluetest', [ 'free' => [ 'type' => 'string' ] ] );
check( 'queryElementValues returns the given default when a field has neither options nor any elements yet',
	\Nino\Elements::queryElementValues( $appData, '/novaluetest', 'free', [], '*', 'fallback' ) === 'fallback' );

// Regression: an observed value is collected as an array key, and php turns an
// integer-like key back into an int on the way out. A portfolio filtered by
// year ('2024') therefore used to leave here as int, which broke the
// documented [ 'value' => string ] shape and made the shortcode's own
// strnatcasecmp() sort fatal under strict_types - a 500 for the whole page
\Nino\Elements::insertElementType( $appData, '/numericvaluetest', [
	'year'	=> [ 'type' => 'string' ],
	'count'	=> [ 'type' => 'integer' ],
] );
\Nino\Elements::insertElement( $appData, '/numericvaluetest/a', [ 'year' => '2024', 'count' => 7 ], '*' );
\Nino\Elements::insertElement( $appData, '/numericvaluetest/b', [ 'year' => '2025', 'count' => 7 ], '*' );
\Nino\Elements::insertElement( $appData, '/numericvaluetest/c', [ 'year' => '2024', 'count' => 3 ], '*' );

$yearValues = \Nino\Elements::queryElementValues( $appData, '/numericvaluetest', 'year', [], '*', [] );
check( 'queryElementValues keeps a numeric observed value a string, not an int array key',
	array_column( $yearValues, 'value' ) === [ '2024', '2025' ] );
check( '...and still counts it correctly', array_column( $yearValues, 'count' ) === [ 2, 1 ] );
check( 'the same holds for a genuinely numeric field type',
	array_column( \Nino\Elements::queryElementValues( $appData, '/numericvaluetest', 'count', [], '*', [] ), 'value' ) === [ '7', '3' ] );

// Regression: deleteElement( ..., '*' ) used to crash with "Cannot unset
// string offsets" - like queryElements above, it iterated every top-level
// key of $typeData excluding only 'model', tripping over the type's own
// 'title' key (a plain string) as soon as a real hand-authored type (ie.
// any type with a 'title' key, which is every one of them) was deleted from
$deleted = \Nino\Elements::deleteElement( $appData, '/wildcardtest/a', '*' );
check( 'deleteElement( locale: * ) succeeds on a type with a "title" key', $deleted === true );
check( 'deleteElement( locale: * ) actually removes the element from every locale', \Nino\Elements::getElement( $appData, '/wildcardtest/a', '*' ) === false );
check( 'deleteElement( locale: * ) leaves other elements untouched', \Nino\Elements::getElement( $appData, '/wildcardtest/b', '*' ) !== false );

// item1 picked up an en_US entry in the partial-update checks above, so it now
// lives in two locales. A single-locale delete drops that locale's own data and
// nothing else: the element still exists for English, and with it the shared
// '*' bucket entry holding its global fields
\Nino\Elements::deleteElement( $appData, '/testtype/item1', 'de_DE' );
$afterDeDelete = \Nino\Elements::getElement( $appData, '/testtype/item1', 'de_DE' );
check( 'deleteElement drops the requested locale\'s own data', is_array( $afterDeDelete ) === true && isset( $afterDeDelete['title'] ) === false );
check( 'deleteElement keeps the shared global fields while another locale still references the element', ( $afterDeDelete['views'] ?? null ) === 7 );
check( 'deleteElement leaves the other locale fully intact', ( \Nino\Elements::getElement( $appData, '/testtype/item1', 'en_US' )['title'] ?? null ) === 'Hello English' );

// ...and once the last locale holding it goes, the '*' shell entry goes too
\Nino\Elements::deleteElement( $appData, '/testtype/item1', 'en_US' );
check( 'deleteElement removes the element (no leftover "*" shell entry)', \Nino\Elements::getElement( $appData, '/testtype/item1', 'en_US' ) === false );

/*	Deleting it again is still a success - "already gone" is what was asked
	for - and now it is a success that does nothing. It used to unset nothing,
	write the whole type file back regardless (a temp file, a rename, an
	opcache invalidation and a new mtime that invalidates every cached read of
	that file elsewhere), and then fire '/nino/elements/committed' with
	operation 'delete' - so a module keeping derived data was told about a
	deletion that had not happened	*/
$committed = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', static function( array &$appData, array &$change ) use ( &$committed ): void { $committed[] = $change['operation']. ' '. $change['uri']; } );

/*	Judged by the inode, not by the mtime or the bytes: a rewrite that puts
	the same content back is invisible in both (mtime has one-second
	resolution), while \Nino\Filesystem::_writeFile() replaces the file by
	rename()ing a temp file over it - which is a different inode every time	*/
$typeFilePath = \Nino\Filesystem::path( $appData, '/elements/testtype.php' );
clearstatcache( true, $typeFilePath );
$beforeDelete = (int) @fileinode( $typeFilePath );

$emptyDelete = \Nino\Elements::deleteElement( $appData, '/testtype/item1', 'en_US' );
clearstatcache( true, $typeFilePath );

check( 'deleting an element that is already gone still reports success', $emptyDelete === true );
check( '...without rewriting the type file', $beforeDelete > 0 && (int) @fileinode( $typeFilePath ) === $beforeDelete );
check( '...and without announcing a deletion that did not happen', $committed === [] );

// ...while a delete that does remove something still announces it
\Nino\Elements::insertElement( $appData, '/testtype/gone', [ 'title' => 'Here for a moment' ], 'de_DE' );
$committed = [];
check( 'a delete that removes something is announced as before', \Nino\Elements::deleteElement( $appData, '/testtype/gone', '*' ) === true && $committed === [ 'delete /testtype/gone' ] );

/*	A '*' read resolves to whichever locale actually holds the element, and
	that resolution is remembered: the read cache could not be hit by a '*'
	read at all, so every one of them went back to the type file, walked its
	locale buckets again and rebuilt the merged array. On a page rendering a
	collection that is once per element per render.

	The resolution is only ever written by a read that asked with '*'. Writing
	it for a named-locale read too - which is how this was first written - made
	the next '*' read answer with whichever locale happened to have been read
	last, and the workbench's own apiList then labelled an element with its
	English title on a German site	*/
\Nino\Elements::insertElement( $appData, '/testtype/both', [ 'title' => 'Beide' ], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/testtype/both', [ 'title' => 'Both' ], 'en_US' );

check( 'a star read finds the first locale that holds the element', ( \Nino\Elements::getElement( $appData, '/testtype/both', '*' )['title'] ?? null ) === 'Beide' );
check( '...and remembers what it resolved to, so the next one does not walk the file again', ( $appData['./nino/elements/cache']['resolved']['/testtype/both'] ?? null ) === 'de_DE' );

\Nino\Elements::getElement( $appData, '/testtype/both', 'en_US' );
check( 'a read of a named locale does not overwrite that resolution', ( $appData['./nino/elements/cache']['resolved']['/testtype/both'] ?? null ) === 'de_DE' );
check( '...so a later star read still answers with the first locale, not the last one read', ( \Nino\Elements::getElement( $appData, '/testtype/both', '*' )['title'] ?? null ) === 'Beide' );

\Nino\Elements::deleteElement( $appData, '/testtype/both', '*' );
check( 'a write drops the remembered resolution with the rest of the cache', isset( $appData['./nino/elements/cache']['resolved'] ) === false );
check( 'the element is gone from every other locale as well', \Nino\Elements::getElement( $appData, '/testtype/item1', '*' ) === false );

// Regression: 'date'/'datetime' model fields hold a plain string value (php has no
// native date type) - insertElement used to reject them outright, comparing
// gettype() of the string value against the literal type name 'date'/'datetime'
check( 'insertElementType accepts a datetime field', \Nino\Elements::insertElementType( $appData, '/datetesttype', [ 'when' => [ 'type' => 'date' ], 'at' => [ 'type' => 'datetime' ] ] ) !== false );

$dateInserted = \Nino\Elements::insertElement( $appData, '/datetesttype/item1', [ 'when' => '2026-07-14', 'at' => '2026-07-14T15:30' ], '*' );
check( 'insertElement accepts a date field value', is_array( $dateInserted ) === true && $dateInserted['when'] === '2026-07-14' );
check( 'insertElement accepts a datetime field value', is_array( $dateInserted ) === true && $dateInserted['at'] === '2026-07-14T15:30' );

// An 'element' field references another element by its full uri - the value is
// a plain string like every date/image value, and the type it may point at is
// part of the field
\Nino\Elements::insertElementType( $appData, '/author', [ 'name' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElement( $appData, '/author/ada', [ 'name' => 'Ada' ], '*' );

check( 'insertElementType accepts an element reference field', \Nino\Elements::insertElementType( $appData, '/article', [
	'headline' 	=> [ 'type' => 'string' ],
	'author' 		=> [ 'type' => 'element', 'elementType' => 'author' ],
] ) !== false );

check( 'the referenced type is kept on the field, not dropped as an unknown key',
	( \Nino\Elements::getElementModel( $appData, '/article' )['author']['elementType'] ?? null ) === 'author' );

// Without one there is nothing to choose from - the field would render as a
// permanently empty select, so it is not a field at all
\Nino\Elements::insertElementType( $appData, '/looseref', [ 'a' => [ 'type' => 'element' ], 'b' => [ 'type' => 'element', 'elementType' => '  ' ], 'keep' => [ 'type' => 'string' ] ] );
check( 'an element field without a referenced type is dropped from the model',
	array_keys( \Nino\Elements::getElementModel( $appData, '/looseref' ) ) === [ 'keep' ] );

$referencing = \Nino\Elements::insertElement( $appData, '/article/first', [ 'headline' => 'Hello', 'author' => '/author/ada' ], '*' );
check( 'insertElement stores the referenced element\'s full uri', is_array( $referencing ) === true && $referencing['author'] === '/author/ada' );
check( '...which is exactly what getElement() takes, with no re-joining',
	( \Nino\Elements::getElement( $appData, \Nino\Elements::getElement( $appData, '/article/first', '*' )['author'], '*' )['name'] ?? null ) === 'Ada' );

// The reference is checked against the model, not against the referenced file:
// pointing into another type would hand a reader an element of a shape the
// model never promised
check( 'a reference into a different type is rejected',
	\Nino\Elements::insertElement( $appData, '/article/wrong', [ 'headline' => 'x', 'author' => '/testtype/item1' ], '*' ) === false );
check( 'a bare slug without the type prefix is rejected too',
	\Nino\Elements::insertElement( $appData, '/article/bare', [ 'headline' => 'x', 'author' => 'ada' ], '*' ) === false );
check( 'an empty reference is accepted - "no reference" is a legitimate value',
	is_array( \Nino\Elements::insertElement( $appData, '/article/none', [ 'headline' => 'x', 'author' => '' ], '*' ) ) === true );

// A target deleted later stays readable rather than being scrubbed: the
// element form shows it as missing, which is recoverable - silently dropping
// it is not
\Nino\Elements::deleteElement( $appData, '/author/ada', '*' );
check( 'a reference whose target is gone keeps its value',
	( \Nino\Elements::getElement( $appData, '/article/first', '*' )['author'] ?? null ) === '/author/ada' );

echo "\n";

// --- An element reference holding several elements ----------------------

echo "Elements multi references - one field, an ordered list of elements\n";

\Nino\Elements::insertElementType( $appData, '/tag', [ 'name' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElement( $appData, '/tag/php', [ 'name' => 'PHP' ], '*' );
\Nino\Elements::insertElement( $appData, '/tag/css', [ 'name' => 'CSS' ], '*' );
\Nino\Elements::insertElement( $appData, '/tag/html', [ 'name' => 'HTML' ], '*' );

check( 'insertElementType keeps a multi reference\'s cap on the field',
	\Nino\Elements::insertElementType( $appData, '/post', [
		'title' => [ 'type' => 'string' ],
		'tags' 	=> [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => 2 ],
	] ) !== false
	&& ( \Nino\Elements::getElementModel( $appData, '/post' )['tags']['multiple'] ?? null ) === 2 );

// Presence of an int is the switch. Anything else is a mistake rather than a
// smaller cap, and dropping the key leaves the field the single reference it
// has always been - never a silently unlimited list
\Nino\Elements::insertElementType( $appData, '/loosemulti', [
	'a' => [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => 'many' ],
	'b' => [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => -1 ],
	'c' => [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => true ],
] );
$loose = \Nino\Elements::getElementModel( $appData, '/loosemulti' );
check( 'a cap that is not a whole number at least zero is dropped',
	isset( $loose['a']['multiple'] ) === false
	&& isset( $loose['b']['multiple'] ) === false
	&& isset( $loose['c']['multiple'] ) === false );
check( '...and isMultiElement() reads the model the writer just wrote',
	\Nino\Elements::isMultiElement( $loose['a'] ) === false
	&& \Nino\Elements::isMultiElement( \Nino\Elements::getElementModel( $appData, '/post' )['tags'] ) === true );

$multi = \Nino\Elements::insertElement( $appData, '/post/first', [ 'title' => 'Hi', 'tags' => [ '/tag/php', '/tag/css' ] ], '*' );
check( 'insertElement stores a multi reference as an ordered list',
	is_array( $multi ) === true && $multi['tags'] === [ '/tag/php', '/tag/css' ] );
check( '...and the order is what a read gives back',
	( \Nino\Elements::getElement( $appData, '/post/first', '*' )['tags'] ?? null ) === [ '/tag/php', '/tag/css' ] );
check( '...each entry being exactly what getElement() takes, as a single one is',
	( \Nino\Elements::getElement( $appData, \Nino\Elements::getElement( $appData, '/post/first', '*' )['tags'][1], '*' )['name'] ?? null ) === 'CSS' );

// The cap is the model's promise about the value, so the kernel is what keeps
// it - an api caller never went near the control that drew the list
check( 'a list longer than the cap is rejected',
	\Nino\Elements::insertElement( $appData, '/post/toomany', [ 'title' => 'x', 'tags' => [ '/tag/php', '/tag/css', '/tag/html' ] ], '*' ) === false );
check( 'the same element twice is rejected - the list is an ordered set',
	\Nino\Elements::insertElement( $appData, '/post/dupe', [ 'title' => 'x', 'tags' => [ '/tag/php', '/tag/php' ] ], '*' ) === false );
check( 'one entry pointing into another type rejects the whole list',
	\Nino\Elements::insertElement( $appData, '/post/wrong', [ 'title' => 'x', 'tags' => [ '/tag/php', '/author/ada' ] ], '*' ) === false );
check( 'a non-string entry is rejected',
	\Nino\Elements::insertElement( $appData, '/post/nonstring', [ 'title' => 'x', 'tags' => [ '/tag/php', 42 ] ], '*' ) === false );
check( 'a bare string is rejected where the model promises a list',
	\Nino\Elements::insertElement( $appData, '/post/scalar', [ 'title' => 'x', 'tags' => '/tag/php' ], '*' ) === false );
check( 'an empty list is accepted - "no references" is a legitimate value',
	is_array( \Nino\Elements::insertElement( $appData, '/post/none', [ 'title' => 'x', 'tags' => [] ], '*' ) ) === true );

// 0 is the honest way to say "no ceiling": an empty box meaning unlimited
// cannot be told apart from one nobody filled in
\Nino\Elements::insertElementType( $appData, '/unlimited', [ 'tags' => [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => 0 ] ] );
check( 'a cap of 0 takes as many as are offered',
	is_array( \Nino\Elements::insertElement( $appData, '/unlimited/all', [ 'tags' => [ '/tag/php', '/tag/css', '/tag/html' ] ], '*' ) ) === true );

// A removal in the form, or a json object, can arrive with gaps or string keys.
// A template iterating the value would see those keys instead of the order
$gapped = \Nino\Elements::insertElement( $appData, '/unlimited/gapped', [ 'tags' => [ 2 => '/tag/php', 5 => '/tag/css' ] ], '*' );
check( 'a gapped list is stored as a list, so its order is what iterates',
	is_array( $gapped ) === true
	&& ( \Nino\Elements::getElement( $appData, '/unlimited/gapped', '*' )['tags'] ?? null ) === [ '/tag/php', '/tag/css' ] );

\Nino\Elements::insertElementType( $appData, '/reqmulti', [ 'tags' => [ 'type' => 'element', 'elementType' => 'tag', 'multiple' => 0, 'required' => true ] ] );
check( 'a required multi reference is empty when its list is',
	\Nino\Elements::insertElement( $appData, '/reqmulti/none', [ 'tags' => [] ], '*' ) === false );

// The whole point of keying the behaviour off the key's presence: a type file
// written before any of this existed means exactly what it always meant
check( 'a field carrying no cap is still a single string reference',
	is_array( \Nino\Elements::insertElement( $appData, '/article/compat', [ 'headline' => 'x', 'author' => '/author/ada' ], '*' ) ) === true );
check( '...and a list posted into that single reference is rejected',
	\Nino\Elements::insertElement( $appData, '/article/listintosingle', [ 'headline' => 'x', 'author' => [ '/author/ada' ] ], '*' ) === false );

echo "\n";


// --- Sequential element uris (the type file's own AUTO_INCREMENT) --------

echo "Elements sequential uris - a type that numbers its own entries\n";

$numbered = [ 'title' => [ 'type' => 'string', 'locale' => true ] ];

check( 'insertElementType can start a type off numbered',
	\Nino\Elements::insertElementType( $appData, '/gallery', $numbered, true ) !== false );
check( '...with its counter on the first number',
	\Nino\Elements::getAutoincrement( $appData, '/gallery' ) === 1 );

// '/gallery/' - the type with an empty slug - is the request to be numbered
$first	= \Nino\Elements::insertElement( $appData, '/gallery/', [ 'title' => 'A' ], 'de_DE' );
$second = \Nino\Elements::insertElement( $appData, '/gallery/', [ 'title' => 'B' ], 'de_DE' );

check( 'an empty slug is allocated the first number, zero-padded',
	( $first['.uri'] ?? null ) === '/gallery/00001' );
check( '...and the next insert gets the one after it',
	( $second['.uri'] ?? null ) === '/gallery/00002' );
check( 'the returned element carries the uri it was given, so a caller can use it',
	( $second['title'] ?? null ) === 'B' );
check( 'the allocated element reads back under that uri',
	( \Nino\Elements::getElement( $appData, '/gallery/00001', 'de_DE' )['title'] ?? null ) === 'A' );
check( 'the counter has moved past both',
	\Nino\Elements::getAutoincrement( $appData, '/gallery' ) === 3 );

// A uri is a public address. Handing a deleted element's number to a different
// one would silently repoint every link that still uses it, so the counter is
// stored rather than derived from what is currently there.
\Nino\Elements::deleteElement( $appData, '/gallery/00002', '*' );
check( 'deleting the newest entry does not hand its number out again',
	( \Nino\Elements::insertElement( $appData, '/gallery/', [ 'title' => 'C' ], 'de_DE' )['.uri'] ?? null ) === '/gallery/00003' );

// Numbering is about what the tools offer, not a restriction on the kernel -
// an import or a migration can still name an entry
check( 'an explicit slug is still accepted on a numbered type',
	( \Nino\Elements::insertElement( $appData, '/gallery/named', [ 'title' => 'D' ], 'de_DE' )['.uri'] ?? null ) === '/gallery/named' );

// ...which is why the seed is re-checked on every allocation: a counter
// trailing behind an imported number would otherwise overwrite it
\Nino\Elements::insertElement( $appData, '/gallery/00042', [ 'title' => 'imported' ], 'de_DE' );
check( 'the counter jumps past an entry numbered higher by hand',
	( \Nino\Elements::insertElement( $appData, '/gallery/', [ 'title' => 'E' ], 'de_DE' )['.uri'] ?? null ) === '/gallery/00043' );
check( '...leaving that entry untouched',
	( \Nino\Elements::getElement( $appData, '/gallery/00042', 'de_DE' )['title'] ?? null ) === 'imported' );

check( 'every numbered entry is found by queryElements',
	count( \Nino\Elements::queryElements( $appData, '/gallery', [], 'de_DE' ) ?: [] ) === 5 );

// The counter shares the type file's top level with 'title', not with the
// locale buckets - nothing may read it as one
$galleryFile = \Nino\Filesystem::getFileContent( $appData, '/elements/gallery.php', [] );
check( 'the counter is stored as a plain int beside the data buckets',
	( $galleryFile['autoincrement'] ?? null ) === 44 );
check( 'no element was ever stored under an empty uri',
	array_key_exists( '', $galleryFile['*'] ?? [] ) === false && array_key_exists( '', $galleryFile['de_DE'] ?? [] ) === false );

check( 'a type that names its own elements has no counter',
	\Nino\Elements::getAutoincrement( $appData, '/testtype' ) === null );
check( '...so an empty slug there is still refused',
	\Nino\Elements::insertElement( $appData, '/testtype/', [ 'title' => 'x' ], 'de_DE' ) === false );

// Only an int is the switch. A hand-edited 'true' says nothing about which
// number is next, so it is not a counter and must not be treated as one.
\Nino\Elements::insertElementType( $appData, '/halfway', $numbered );
\Nino\Filesystem::mutate( $appData, '/elements/halfway.php', function( mixed $d ): array { $d['autoincrement'] = true; return $d; }, false );
check( 'a non-int autoincrement key is not read as a counter',
	\Nino\Elements::getAutoincrement( $appData, '/halfway' ) === null );

echo "\n";


// --- [elementvalues] - the companion shortcode to [elements], looping one
// model key's distinct values instead of records -------------------------

\Nino\Modules\Elements::init( $appData );

$categoryButtons = \Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" sort="value"]<b>[[.id]]:[[.value]]([[.count]])</b>[/elementvalues]' );
check( '[elementvalues] renders one iteration per value, hiding a 0-count option by default',
	$categoryButtons === '<b>0:Consulting(1)</b><b>1:Design(2)</b>' );

$withEmpty = \Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" sort="value" includeEmpty="1"]<b>[[.value]]</b>[/elementvalues]' );
check( '[elementvalues includeEmpty="1"] also renders a declared option with no matching element',
	$withEmpty === '<b>Consulting</b><b>Design</b><b>Development</b>' );

$byCount = \Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" sort="count"]<b>[[.value]]</b>[/elementvalues]' );
check( '[elementvalues sort="count"] orders the most-used value first', $byCount === '<b>Design</b><b>Consulting</b>' );

$declaredOrder = \Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" sort="declared" includeEmpty="1"]<b>[[.value]]</b>[/elementvalues]' );
check( '[elementvalues sort="declared"] keeps the model\'s own option order', $declaredOrder === '<b>Consulting</b><b>Design</b><b>Development</b>' );

check( '[elementvalues] respects "query", scoping counts like [elements] does',
	\Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" query="tag=red" sort="value"]<b>[[.value]]([[.count]])</b>[/elementvalues]' )
	=== '<b>Consulting(1)</b><b>Design(1)</b>' );

check( '[elementvalues] respects "limit"',
	\Nino\Html::renderHtml( $appData, '[elementvalues /valuetest key="category" sort="value" limit="1"]<b>[[.value]]</b>[/elementvalues]' ) === '<b>Consulting</b>' );

check( '[elementvalues] renders nothing without a "key" argument', \Nino\Html::renderHtml( $appData, '[elementvalues /valuetest]<b>[[.value]]</b>[/elementvalues]' ) === '' );
check( '[elementvalues] renders nothing for an unknown type', \Nino\Html::renderHtml( $appData, '[elementvalues /no-such-type key="category"]<b>[[.value]]</b>[/elementvalues]' ) === '' );

// A value is editor/import content, not developer-authored markup - it must
// survive the same escaping [[title]] etc. already get inside [elements]
\Nino\Elements::insertElementType( $appData, '/unsafevaluetest', [ 'label' => [ 'type' => 'string', 'options' => [ '<b>hi</b> & [[bye]]' ] ] ] );
\Nino\Elements::insertElement( $appData, '/unsafevaluetest/a', [ 'label' => '<b>hi</b> & [[bye]]' ], '*' );
check( '[elementvalues] escapes an unsafe value the same way [elements] escapes a field',
	\Nino\Html::renderHtml( $appData, '[elementvalues /unsafevaluetest key="label"]<b>[[.value]]</b>[/elementvalues]' )
	=== '<b>&lt;b&gt;hi&lt;/b&gt; &amp; &#91;&#91;bye]]</b>' );

// Regression: the default sort compares values with strnatcasecmp(), which is
// fatal under strict_types the moment a value arrives as an int - see the
// numeric-value checks against queryElementValues() above. A portfolio
// filtered by year is exactly this, and the error handler turns the TypeError
// into a 500 for the whole page rather than an empty section
check( '[elementvalues] sorts numeric values without a fatal, on every sort mode',
	\Nino\Html::renderHtml( $appData, '[elementvalues /numericvaluetest key="year" sort="value"]<b>[[.value]]</b>[/elementvalues]' ) === '<b>2024</b><b>2025</b>'
	&& \Nino\Html::renderHtml( $appData, '[elementvalues /numericvaluetest key="year" sort="count"]<b>[[.value]]([[.count]])</b>[/elementvalues]' ) === '<b>2024(2)</b><b>2025(1)</b>'
	&& \Nino\Html::renderHtml( $appData, '[elementvalues /numericvaluetest key="year" sort="declared"]<b>[[.value]]</b>[/elementvalues]' ) === '<b>2024</b><b>2025</b>' );

echo "\n";


// --- Elements::queryElements - sort, offset, limit - and [elements] ------

echo "Elements::queryElements / sortElements - order and window\n";

// Four elements, deliberately out of order in the file, with a localized
// title, a number that is missing on one and a string on another, and a
// group two of them share
\Nino\Filesystem::putFileContent( $appData, '/elements/sorttest.php', [
	'title'	=> 'Sort Test',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ], 'weight' => [ 'type' => 'integer' ], 'group' => [ 'type' => 'string' ] ],
	'*'			=> [ '*' => [], 'a' => [ 'weight' => 10, 'group' => 'b' ], 'b' => [ 'weight' => 9, 'group' => 'a' ], 'c' => [ 'group' => 'a' ], 'd' => [ 'weight' => '100', 'group' => 'b' ] ],
	'de_DE'	=> [ 'a' => [ 'title' => 'Item 10' ], 'b' => [ 'title' => 'item 9' ], 'c' => [ 'title' => 'Item 2' ], 'd' => [ 'title' => 'Item 1' ] ],
] );

function sortedUris( array &$appData, array $options ): string {
	return implode( ',', array_map( static fn( array $e ): string => basename( (string) $e['.uri'] ), \Nino\Elements::queryElements( $appData, '/sorttest', [], 'de_DE', [], $options ) ) );
}

check( 'without options the file order stands', sortedUris( $appData, [] ) === 'a,b,c,d' );
check( 'sort by a string field is natural and case-insensitive: Item 9 before Item 10', sortedUris( $appData, [ 'sort' => 'title' ] ) === 'd,c,b,a' );
check( 'a leading minus turns it around', sortedUris( $appData, [ 'sort' => '-title' ] ) === 'a,b,c,d' );
check( 'two numbers compare as numbers, even one stored as a string; an element without the field comes last', sortedUris( $appData, [ 'sort' => 'weight' ] ) === 'b,a,d,c' );
check( 'descending, the element without the field still comes last', sortedUris( $appData, [ 'sort' => '-weight' ] ) === 'd,a,b,c' );
check( 'a second field breaks ties of the first', sortedUris( $appData, [ 'sort' => 'group,-weight' ] ) === 'b,c,d,a' );
check( 'the sort is stable: equal values keep the file order', sortedUris( $appData, [ 'sort' => 'group' ] ) === 'b,c,a,d' );
check( 'an empty or meaningless sort leaves the order alone', sortedUris( $appData, [ 'sort' => '' ] ) === 'a,b,c,d' && sortedUris( $appData, [ 'sort' => ' , - ' ] ) === 'a,b,c,d' );
check( 'offset skips, limit cuts, both together page', sortedUris( $appData, [ 'offset' => 1 ] ) === 'b,c,d' && sortedUris( $appData, [ 'limit' => 2 ] ) === 'a,b'
	&& sortedUris( $appData, [ 'sort' => 'title', 'offset' => 1, 'limit' => 2 ] ) === 'c,b' && sortedUris( $appData, [ 'offset' => 9 ] ) === '' );
check( 'a negative offset or limit means none', sortedUris( $appData, [ 'offset' => -3, 'limit' => -1 ] ) === 'a,b,c,d' );
check( 'sort and query combine: filtered first, then ordered', sortedUris( $appData, [ 'sort' => '-weight' ] ) === 'd,a,b,c'
	&& implode( ',', array_map( static fn( array $e ): string => basename( (string) $e['.uri'] ), \Nino\Elements::queryElements( $appData, '/sorttest', [ 'group' => 'b' ], 'de_DE', [], [ 'sort' => '-weight' ] ) ) ) === 'd,a' );
$randomSix = [ 'a', 'b', 'c', 'd', 'e', 'f' ];
$randomList = array_map( static fn( string $t ): array => [ 'title' => $t, 'random' => 'z' ], $randomSix );
$randomOrders = [];
$randomKept = true;
for( $run = 0; $run < 30; $run++ ) {
	$shuffled = \Nino\Elements::sortElements( $randomList, 'random' );
	$titles = array_column( $shuffled, 'title' );
	$randomOrders[implode( '', $titles )] = true;
	$sortedTitles = $titles;
	sort( $sortedTitles );
	if( $sortedTitles !== $randomSix || count( $shuffled ) !== 6 )
		$randomKept = false;
}
check( "sort 'random' keeps every element and only reorders", $randomKept === true );
check( "sort 'random' gives at least two distinct orders over 30 runs of six", count( $randomOrders ) >= 2 );
check( "'random' among fields is a field name as ever: sorted by it, then by title", implode( '', array_column( \Nino\Elements::sortElements( [ [ 'title' => 'b', 'random' => 2 ], [ 'title' => 'c', 'random' => 1 ], [ 'title' => 'a', 'random' => 2 ] ], 'random,title' ), 'title' ) ) === 'cab'
	&& implode( '', array_column( \Nino\Elements::sortElements( [ [ 'title' => 'b' ], [ 'title' => 'a' ] ], 'title,random' ), 'title' ) ) === 'ab' );
check( "[elements sort=\"random\"] draws every element", substr_count( \Nino\Html::renderHtml( $appData, '[elements /sorttest sort="random"][[.id]];[/elements]' ), ';' ) === 4 );

check( 'sortElements() tolerates what is not an element: it sorts last', \Nino\Elements::sortElements( [ 'x', [ 'title' => 'b' ], [ 'title' => 'a' ] ], 'title' ) === [ [ 'title' => 'a' ], [ 'title' => 'b' ], 'x' ] );

check( 'sortElements() puts 0 before 10 and an element without the number, or with null, after both - in either direction',
	array_column( \Nino\Elements::sortElements( [ [ 'id' => 'ten', 'order' => 10 ], [ 'id' => 'none' ], [ 'id' => 'zero', 'order' => 0 ], [ 'id' => 'null', 'order' => null ] ], 'order' ), 'id' ) === [ 'zero', 'ten', 'none', 'null' ]
	&& array_column( \Nino\Elements::sortElements( [ [ 'id' => 'ten', 'order' => 10 ], [ 'id' => 'none' ], [ 'id' => 'zero', 'order' => 0 ], [ 'id' => 'null', 'order' => null ] ], '-order' ), 'id' ) === [ 'ten', 'zero', 'none', 'null' ] );

\Nino\Filesystem::putFileContent( $appData, '/elements/nulltype.php', [
	'title'	=> 'Null Type',
	'model'	=> [ 'weight' => [ 'type' => 'integer' ], 'ratio' => [ 'type' => 'double' ], 'level' => [ 'type' => 'integer', 'required' => true ], 'note' => [ 'type' => 'string' ] ],
	'*'			=> [ '*' => [] ],
] );
$nullInserted = \Nino\Elements::insertElement( $appData, '/nulltype/one', [ 'weight' => null, 'ratio' => null, 'level' => 0, 'note' => null ], '*' );
$nullDisk = \Nino\Filesystem::getFileContent( $appData, '/elements/nulltype.php', false );
check( 'a number field given null is inserted without a value: no key in the element, none on disk', is_array( $nullInserted ) === true
	&& array_key_exists( 'weight', $nullInserted ) === false && array_key_exists( 'ratio', $nullInserted ) === false && $nullDisk['*']['one'] === [ 'level' => 0 ] );
\Nino\Elements::updateElement( $appData, '/nulltype/one', [ 'weight' => 3, 'note' => 'n' ], '*' );
check( '...a number is then written', ( \Nino\Elements::getElement( $appData, '/nulltype/one', '*' )['weight'] ?? null ) === 3 );
$nullUpdated = \Nino\Elements::updateElement( $appData, '/nulltype/one', [ 'weight' => null, 'note' => null ], '*' );
check( '...null on update takes the number away, as a field that was never set', is_array( $nullUpdated ) === true && array_key_exists( 'weight', $nullUpdated ) === false
	&& array_key_exists( 'weight', \Nino\Filesystem::getFileContent( $appData, '/elements/nulltype.php', false )['*']['one'] ) === false );
check( '...while null for a field that is no number changes nothing', ( $nullUpdated['note'] ?? null ) === 'n' );
$nullRefused = null;
$nullErrors = ninoErrors( static function() use ( &$appData, &$nullRefused ): void { $nullRefused = \Nino\Elements::updateElement( $appData, '/nulltype/one', [ 'level' => null ], '*' ); } );
check( 'null for a required number is a missing field, and the number stays', $nullRefused === false && str_contains( $nullErrors[0][1] ?? '', 'Missing required element key \'level\'' ) === true
	&& ( \Nino\Elements::getElement( $appData, '/nulltype/one', '*' )['level'] ?? null ) === 0 );

check( '[elements] takes sort, offset and limit; ids count from 0 after the cut',
	\Nino\Html::renderHtml( $appData, '[elements /sorttest sort="-weight" offset="1" limit="2"][[.id]]:[[title]];[/elements]' ) === '0:Item 10;1:item 9;' );

// A callback that drops the first hit: the page has to be a page of what
// the callback let through, so offset and limit apply after it
\Nino\Callbacks::registerCallback( $appData, 'sorttest-drop-first', static function( array &$appData, array &$elements ): void {
	array_shift( $elements );
} );
check( '[elements] with a callback: sorted before it, offset and limit after it',
	\Nino\Html::renderHtml( $appData, '[elements /sorttest sort="-weight" callback="sorttest-drop-first" offset="1" limit="1"][[title]];[/elements]' ) === 'item 9;' );

// empty="<name>" is the project's template for a list with no element, as the empty of [search-results] is
\Nino\Filesystem::forceDir( $appData, '/templates' );
file_put_contents( \Nino\Filesystem::path( $appData, '/templates/none-here.tpl' ), '<p>none &amp; [meet-nobody]</p>' );
\Nino\Modules\Template::init( $appData );
\Nino\Html::addShortcode( $appData, 'meet-nobody', static fn( array &$appData, array $args ): string => 'rendered' );
$loop = '[elements /sorttest sort="weight" limit="2" empty="none-here"]<li>[[title]]</li>[/elements]';
check( '[elements empty=""] with elements renders its content as it does without the attribute', \Nino\Html::renderHtml( $appData, $loop ) === '<li>item 9</li><li>Item 10</li>'
	&& \Nino\Html::renderHtml( $appData, str_replace( ' empty="none-here"', '', $loop ) ) === '<li>item 9</li><li>Item 10</li>' );
check( '[elements] that finds nothing is the template empty names, rendered as the page is rendered', \Nino\Html::renderHtml( $appData, str_replace( '/sorttest ', '/sorttest query="group=nowhere" ', $loop ) ) === '<p>none &amp; rendered</p>' );
check( '...the same for a type that is not there', \Nino\Html::renderHtml( $appData, '[elements /no-such-type empty="none-here"]<li>[[title]]</li>[/elements]' ) === '<p>none &amp; rendered</p>' );
check( '[elements] without the attribute, or with an empty one, is nothing for a list with no element, as it was', \Nino\Html::renderHtml( $appData, '[elements /sorttest query="group=nowhere"]<li>[[title]]</li>[/elements]' ) === ''
	&& \Nino\Html::renderHtml( $appData, '[elements /sorttest query="group=nowhere" empty=""]<li>[[title]]</li>[/elements]' ) === '' );
ninoWarnings();
check( 'a value that names no template below /templates renders nothing and says so, a way out of the directory included', \Nino\Html::renderHtml( $appData, '[elements /sorttest query="group=nowhere" empty="../private/config"]x[/elements]' ) === ''
	&& \Nino\Html::renderHtml( $appData, '[elements /sorttest query="group=nowhere" empty="a b"]x[/elements]' ) === '' && count( ninoWarnings() ) === 2 );

/*	Fills are replaced until nothing changes, because a fill's value may name
	another fill (a mail subject carrying [[/project/website/general/url]], say). Proving that
	the pass just made was the final one meant running a whole further
	str_replace() over the document, once per fill key - so a project with a
	few hundred fills paid that many scans of the page to discover that nothing
	had been left. A document with no '[[' in it any more cannot have anything
	left, and that is one scan for two characters. The comparison still decides
	every other case	*/
\Nino\Html::addFills( $appData, [
	'[[/chain/outer]]'	=> 'outer sees [[/chain/middle]]',
	'[[/chain/middle]]'	=> 'middle sees [[/chain/inner]]',
	'[[/chain/inner]]'	=> 'the inner one',
], '*' );
check( 'a fill whose value names another fill still resolves all the way down', \Nino\Html::renderHtml( $appData, '<p>[[/chain/outer]]</p>' ) === '<p>outer sees middle sees the inner one</p>' );

// The cap that stops a value referencing itself - the Text panel can write one
\Nino\Html::addFills( $appData, [ '[[/chain/loop]]' => 'round [[/chain/loop]]' ], '*' );
check( 'a fill that names itself stops at the pass cap instead of running forever', str_starts_with( \Nino\Html::renderHtml( $appData, '[[/chain/loop]]' ), 'round round round' ) === true );

// A key nothing answers is left standing, and is exactly the case where the
// early exit must not fire - the document still holds '[[' after the pass
check( 'an unresolved key survives the render as itself', \Nino\Html::renderHtml( $appData, '<p>[[/chain/nobody]]</p>' ) === '<p>[[/chain/nobody]]</p>' );

// One byte that is not utf-8 - out of an import, a feed, a paste from a
// latin-1 source - used to take the whole value with it: htmlspecialchars()
// answers invalid input with '' unless ENT_SUBSTITUTE is among the flags, and
// spelling the flags out drops php's own default. The field rendered as
// nothing, silently, with no warning and no log line. \Nino\Form had the same
// defect (see the submission tests in form-mail-smoke.php); this is the render side
\Nino\Filesystem::putFileContent( $appData, '/elements/badbytes.php', [
	'title'	=> 'Bad Bytes',
	'model'	=> [ 'title' => [ 'type' => 'string' ], 'note' => [ 'type' => 'string' ] ],
	'*'			=> [ 'one' => [ 'title' => "Cafe\xE9 Munchen", 'note' => 'plain' ] ],
] );
$badByteRender = \Nino\Html::renderHtml( $appData, '[elements /badbytes][[title]]|[[note]];[/elements]' );
check( 'an element value with one invalid utf-8 byte still renders, replacement character and all', str_contains( $badByteRender, 'Munchen' )
	&& str_contains( $badByteRender, '|plain;' )
	&& $badByteRender !== '|plain;' );
// The rich branch takes the other road - sanitizeHtml(), whose serializer
// escapes every text node - and had the same hole one level down
check( '...and so does a rich field, whose text nodes go through the sanitizer instead', str_contains(
	\Nino\Html::sanitizeHtml( "<p>Cafe\xE9 Munchen</p>" ), 'Munchen'
) === true );

// An image field names the string field that holds its alt text per language.
// An element, or one language of it, that has no value there carries no key at
// all - and the template would show the field itself: alt="[[photoAlt]]"
\Nino\Filesystem::putFileContent( $appData, '/elements/alttest.php', [
	'title'	=> 'Alt Test',
	'model'	=> [
		'photo'			=> [ 'type' => 'image', 'width' => 40, 'height' => 30, 'alt' => 'photoAlt' ],
		'photoAlt'	=> [ 'type' => 'string', 'locale' => true ],
		'plain'			=> [ 'type' => 'image', 'width' => 40, 'height' => 30, 'alt' => 'globalAlt' ],
		'globalAlt'	=> [ 'type' => 'string' ],
	],
	'*'			=> [ '*' => [], 'one' => [ 'photo' => 'one.jpg' ], 'two' => [ 'photo' => 'two.jpg' ] ],
	'de_DE'	=> [ 'one' => [ 'photoAlt' => 'Ein Haus' ] ],
] );
$altLoop = '[elements /alttest locale="%s"]<img src="[[photo]]" alt="[[photoAlt]]" data-plain="[[globalAlt]]">|[/elements]';
check( '[elements] renders the stored alt text of an element, and alt="" for one that has none', \Nino\Html::renderHtml( $appData, sprintf( $altLoop, 'de_DE' ) )
	=== '<img src="one.jpg" alt="Ein Haus" data-plain="">|<img src="two.jpg" alt="" data-plain="">|' );
check( '...in a language nobody wrote one for it is the text of the language that did, and alt="" where no language has one', \Nino\Html::renderHtml( $appData, sprintf( $altLoop, 'en_US' ) )
	=== '<img src="one.jpg" alt="Ein Haus" data-plain="">|<img src="two.jpg" alt="" data-plain="">|' );
check( '[element] does the same, for a language with a value and for one without', \Nino\Html::renderHtml( $appData, '[element /alttest/one locale="de_DE"][[photoAlt]][/element]' ) === 'Ein Haus'
	&& \Nino\Html::renderHtml( $appData, '[element /alttest/one locale="en_US"]<[[photoAlt]]>[/element]' ) === '<>' );
check( 'a link to a field that is global is not read, and the field the element has no value for is nothing like any other of the model: no fill is left standing', str_contains( \Nino\Html::renderHtml( $appData, sprintf( $altLoop, 'de_DE' ) ), '[[globalAlt]]' ) === false
	&& str_contains( \Nino\Html::renderHtml( $appData, sprintf( $altLoop, 'de_DE' ) ), 'data-plain=""' ) === true );

// Elements::fills() is what [elements] fills one element with, and what the cell of a stack is filled with
$fillsModel = \Nino\Elements::getElementModel( $appData, '/alttest' );
// Compared as a map: the order of the keys is the order of the replacing, and no token holds another
$fillsOf = static function( array $element, array $model, int $id ): array {
	$fills = \Nino\Modules\Elements::fills( $element, $model, $id );
	ksort( $fills );
	return $fills;
};
$fillsWant = static function( array $fills ): array {
	ksort( $fills );
	return $fills;
};
check( 'Elements::fills() makes the fills of one element: the number in the loop, each scalar key of the element escaped by the type of its field, [[.uri]] among them, [[.slug]] the last segment of the uri, and [[.lang]] as the attribute',
	$fillsOf( [ 'photo' => 'one.jpg', 'photoAlt' => 'A "q" [x]', '.uri' => '/alttest/one', '.lang' => 'de-DE', 'list' => [ 1 ] ], $fillsModel, 3 )
	=== $fillsWant( [ '[[.id]]' => 3, '[[.lang]]' => ' lang="de-DE"', '[[.uri]]' => '/alttest/one', '[[.slug]]' => 'one', '[[globalAlt]]' => '', '[[photo]]' => 'one.jpg', '[[photoAlt]]' => 'A &quot;q&quot; &#91;x]', '[[plain]]' => '' ] ) );
check( '...an element with no value at all has a blank fill for every field of the model, the alt text of an image among them, and no language: nothing, never a leftover token',
	$fillsOf( [], $fillsModel, 0 ) === $fillsWant( [ '[[.id]]' => 0, '[[.lang]]' => '', '[[.slug]]' => '', '[[globalAlt]]' => '', '[[photo]]' => '', '[[photoAlt]]' => '', '[[plain]]' => '' ] )
	&& \Nino\Modules\Elements::fills( [ 'x' => 1 ], [], 2 )['[[x]]'] === '1' );
check( '...and what the element says of the language of each field, .langs, is no fill: the fills are the same with it as without', $fillsOf( [ '.uri' => '/alttest/one', '.lang' => 'de-DE', '.langs' => [ 'plain' => 'de-DE' ] ], $fillsModel, 1 ) === $fillsOf( [ '.uri' => '/alttest/one', '.lang' => 'de-DE' ], $fillsModel, 1 ) );
// The slug is the name alone: the part of the uri after its last slash, escaped as a plain text is
$slugOf = static fn( array $element ): string => \Nino\Modules\Elements::fills( $element, [], 0 )['[[.slug]]'];
check( 'Elements::fills() fills [[.slug]] with the part of the uri after its last slash, and [[.uri]] keeps the whole of it',
	$slugOf( [ '.uri' => '/alttest/one' ] ) === 'one' && $slugOf( [ '.uri' => '/a/b/c-d_e' ] ) === 'c-d_e' && $slugOf( [ '.uri' => '/one' ] ) === 'one'
	&& \Nino\Modules\Elements::fills( [ '.uri' => '/alttest/one' ], [], 0 )['[[.uri]]'] === '/alttest/one' );
check( '...escaped as a plain text is - the quotes, the ampersand and the opening bracket - and nothing where the element has no uri',
	$slugOf( [ '.uri' => '/t/a&b"c[x]' ] ) === 'a&amp;b&quot;c&#91;x]' && $slugOf( [] ) === '' && $slugOf( [ '.uri' => 7 ] ) === '' );

check( '[element] fills [[.slug]] as [elements] does - the name of the element, escaped - beside [[.uri]] and [[.id]]',
	\Nino\Html::renderHtml( $appData, '[element /alttest/one]<a href="/artikel/[[.slug]]">[[.slug]] [[.uri]] [[.id]]</a>[/element]' )
	=== '<a href="/artikel/one">one /alttest/one 0</a>' );
check( '[elements] fills [[.slug]] with the name of each element, in running text and in an attribute, beside [[.uri]] with its type',
	\Nino\Html::renderHtml( $appData, '[elements /alttest]<a href="/artikel/[[.slug]]">[[.slug]] [[.uri]]</a>[/elements]' )
	=== '<a href="/artikel/one">one /alttest/one</a><a href="/artikel/two">two /alttest/two</a>' );

// --- Elements::getElementWithFallback and [elements] - the language an element has none of ----

echo "Elements::getElementWithFallback and [elements] - a field the element has no value for in the language is the one of another language\n";

// de_DE is native and the site lists English before it; fr_FR has a text file and is off, and the type file holds a bucket of it
$fe = ninoSandbox( 'elements-fallback' );
$fe['/nino/dir'] = '';
$fe['/nino/locales/available'] = [ 'en_US', 'de_DE' ];
\Nino\Modules\Elements::init( $fe );
foreach( [ 'de_DE', 'en_US', 'fr_FR' ] as $feLocale )
	\Nino\Filesystem::putFileContent( $fe, '/text/'. $feLocale. '.php', [] );
\Nino\Filesystem::putFileContent( $fe, '/elements/notes.php', [
	'title'	=> 'Notes',
	'model'	=> [
		'title'		=> [ 'type' => 'string', 'locale' => true ],
		'summary'	=> [ 'type' => 'string', 'locale' => true ],
		'tags'		=> [ 'type' => 'array', 'locale' => true ],
		'rank'		=> [ 'type' => 'integer' ],
	],
	'*'			=> [ '*' => [], 'one' => [ 'rank' => 1 ], 'two' => [ 'rank' => 2 ], 'three' => [ 'rank' => 3 ], 'four' => [ 'rank' => 4 ], 'five' => [ 'rank' => 5 ], 'six' => [ 'rank' => 6 ], 'seven' => [ 'rank' => 7 ] ],
	'de_DE'	=> [
		'one'		=> [ 'title' => 'Eins', 'summary' => 'Zusammenfassung', 'tags' => [ 'a' ] ],
		'two'		=> [ 'title' => 'Zwei', 'summary' => 'Zwei text' ],
		'four'	=> [ 'title' => 'Vier' ],
		'six'		=> [ 'title' => 'Sechs', 'summary' => 'Sechs text' ],
	],
	'en_US'	=> [
		'one'		=> [ 'title' => 'One', 'summary' => '   ', 'tags' => [] ],
		'six'		=> [ 'title' => '0', 'summary' => 'Six text' ],
		'seven'	=> [ 'title' => 'Seven en' ],
	],
	'fr_FR'	=> [
		'three'	=> [ 'title' => 'Trois', 'summary' => 'Trois text' ],
		'four'	=> [ 'summary' => 'Quatre text' ],
		'seven'	=> [ 'title' => 'Sept fr' ],
	],
] );
$fe['./nino/locales/current'] = 'en_US';

$feOne = \Nino\Elements::getElementWithFallback( $fe, '/notes/one', 'en_US' );
check( 'an element takes each field it has no value for in the language - none, an empty one, whitespace, an empty list - from the native language, and keeps what it has',
	$feOne['title'] === 'One' && $feOne['summary'] === 'Zusammenfassung' && $feOne['tags'] === [ 'a' ] && $feOne['rank'] === 1 );
check( '...with the tag of the language it took from beside it, and the place and the language the way getElement() has them', $feOne['.lang'] === 'de-DE' && $feOne['.locale'] === 'en_US' && $feOne['.uri'] === '/notes/one'
	&& \Nino\Elements::getElement( $fe, '/notes/one', 'en_US' )['summary'] === '   ' );
$feOwn = \Nino\Elements::getElementWithFallback( $fe, '/notes/one', 'de_DE' );
check( '...and an element that has it all in the language is what getElement() answers, with no language taken from', $feOwn['.lang'] === '' && array_diff_key( $feOwn, [ '.lang' => '', '.langs' => [] ] ) === \Nino\Elements::getElement( $fe, '/notes/one', 'de_DE' ) );
$feSix = \Nino\Elements::getElementWithFallback( $fe, '/notes/six', 'en_US' );
check( 'a text of 0 is a text: it is kept, and nothing is taken for it', $feSix['title'] === '0' && $feSix['summary'] === 'Six text' && $feSix['.lang'] === '' );

$feTwo = \Nino\Elements::getElementWithFallback( $fe, '/notes/two', 'en_US' );
check( 'an element the language has no version of at all is answered with every field of another one: it exists, and getElement() has no text of it', $feTwo['title'] === 'Zwei' && $feTwo['summary'] === 'Zwei text' && $feTwo['.lang'] === 'de-DE'
	&& isset( \Nino\Elements::getElement( $fe, '/notes/two', 'en_US' )['title'] ) === false );
$feThree = \Nino\Elements::getElementWithFallback( $fe, '/notes/three', 'en_US' );
check( '...the others the type file holds a bucket of come last: an element that only a language the site has switched off wrote is answered, and says which', $feThree['title'] === 'Trois' && $feThree['.lang'] === 'fr-FR' );
$feFour = \Nino\Elements::getElementWithFallback( $fe, '/notes/four', 'en_US' );
check( '...every field from the first language that has it, and the tag is the one of the first field that was taken', $feFour['title'] === 'Vier' && $feFour['summary'] === 'Quatre text' && $feFour['.lang'] === 'de-DE'
	&& \Nino\Elements::getElementWithFallback( $fe, '/notes/four', 'de_DE' )['.lang'] === 'fr-FR' );
check( '.langs says for each field taken which language gave it - one language for the fields that came from the native one, each its own where they came from two - and nothing for a field the language had',
	$feOne['.langs'] === [ 'summary' => 'de-DE', 'tags' => 'de-DE' ] && $feFour['.langs'] === [ 'title' => 'de-DE', 'summary' => 'fr-FR' ] && $feSix['.langs'] === [] && $feOwn['.langs'] === [] && \Nino\Elements::getElementWithFallback( $fe, '/notes/five', 'en_US' )['.langs'] === []
	&& \Nino\Elements::getElementWithFallback( $fe, '/notes/three', 'en_US' )['.langs'] === [ 'title' => 'fr-FR', 'summary' => 'fr-FR' ]
	&& \Nino\Elements::getElementWithFallback( $fe, '/notes/four', 'de_DE' )['.langs'] === [ 'summary' => 'fr-FR' ] );
check( '...the native language first, then the other languages of the site, then the type file\'s own: asked in the language of a file only, the native text is taken before the English one, and the English before the French',
	\Nino\Elements::getElementWithFallback( $fe, '/notes/one', 'fr_FR' )['title'] === 'Eins' && \Nino\Elements::getElementWithFallback( $fe, '/notes/seven', 'de_DE' )['title'] === 'Seven en'
	&& \Nino\Elements::getElementWithFallback( $fe, '/notes/seven', 'de_DE' )['.lang'] === 'en-US' );
$feFive = \Nino\Elements::getElementWithFallback( $fe, '/notes/five', 'en_US' );
check( 'an element that has only its global fields is answered with them and nothing taken, and one no language has, in a type that is there or is not, is false',
	$feFive['rank'] === 5 && isset( $feFive['title'] ) === false && $feFive['.lang'] === '' && \Nino\Elements::getElementWithFallback( $fe, '/notes/ghost', 'en_US' ) === false
	&& \Nino\Elements::getElementWithFallback( $fe, '/nonesuch/one', 'en_US' ) === false );
$feStar = \Nino\Elements::getElementWithFallback( $fe, '/notes/one', '*' );
check( '...with no language taken from for any field: .lang is \'\' and .langs is []', $feStar['.lang'] === '' && $feStar['.langs'] === [] );
check( 'asked for *, which is no language, it is getElement()\'s answer for the first language that holds it, with no tag - and false where none does',
	$feStar['.lang'] === '' && array_diff_key( $feStar, [ '.lang' => '', '.langs' => [] ] ) === \Nino\Elements::getElement( $fe, '/notes/one', '*' ) && \Nino\Elements::getElementWithFallback( $fe, '/notes/ghost', '*' ) === false );
check( '...and \'\' or a name that is no language is the current language, as for getElement()', \Nino\Elements::getElementWithFallback( $fe, '/notes/one', '' ) === $feOne && \Nino\Elements::getElementWithFallback( $fe, '/notes/one', 'xx_XX' ) === $feOne );

// A language that has a text file but is not switched on is one an element is read, queried and written in
check( 'getElement() and queryElements() read the bucket of a language that is only a text file, and a name that is neither is the current language',
	\Nino\Elements::getElement( $fe, '/notes/three', 'fr_FR' )['title'] === 'Trois' && isset( \Nino\Elements::getElement( $fe, '/notes/three', 'xx_XX' )['title'] ) === false
	&& array_map( static fn( array $element ): string => basename( (string) $element['.uri'] ), \Nino\Elements::queryElements( $fe, '/notes', [ 'title' => 'Trois' ], 'fr_FR', [] ) ) === [ 'three' ] );
\Nino\Elements::insertElement( $fe, '/notes/eight', [ 'title' => 'Huit', 'rank' => 8 ], 'fr_FR' );
\Nino\Elements::insertElement( $fe, '/notes/nine', [ 'title' => 'Neun', 'rank' => 9 ], 'ja_JP' );
$feFile = \Nino\Filesystem::getFileContent( $fe, '/elements/notes.php', [] );
check( '...and writes into it: an element made in that language is in its bucket of the type file, in a name that is none it is in the current language\'s', ( $feFile['fr_FR']['eight']['title'] ?? '' ) === 'Huit'
	&& isset( $feFile['ja_JP'] ) === false && ( $feFile['en_US']['nine']['title'] ?? '' ) === 'Neun' );
\Nino\Elements::deleteElement( $fe, '/notes/eight', 'fr_FR' );
\Nino\Elements::deleteElement( $fe, '/notes/nine' );

// The loop: the element in the language of the page, the tag of the language it took from, no leftover
$feLoop = '[elements /notes sort="%s" locale="%s"]<li[[.lang]] data-rank="[[rank]]">[[title]]|[[summary]]</li>[/elements]';
$feEnglish = \Nino\Html::renderHtml( $fe, sprintf( $feLoop, 'rank', 'en_US' ) );
check( '[elements] draws every element the query lists, what it has no value for from another language, and says so with [[.lang]] - an attribute with its space in front, nothing where the page\'s language has it all',
	$feEnglish === '<li lang="de-DE" data-rank="1">One|Zusammenfassung</li><li lang="de-DE" data-rank="2">Zwei|Zwei text</li><li lang="fr-FR" data-rank="3">Trois|Trois text</li><li lang="de-DE" data-rank="4">Vier|Quatre text</li>'
	. '<li data-rank="5">|</li><li data-rank="6">0|Six text</li><li data-rank="7">Seven en|</li>' );
check( '...the same in the other language of the site, where the fallback is another one', \Nino\Html::renderHtml( $fe, sprintf( $feLoop, 'rank', 'de_DE' ) )
	=== '<li data-rank="1">Eins|Zusammenfassung</li><li data-rank="2">Zwei|Zwei text</li><li lang="fr-FR" data-rank="3">Trois|Trois text</li><li lang="fr-FR" data-rank="4">Vier|Quatre text</li>'
	. '<li data-rank="5">|</li><li data-rank="6">Sechs|Sechs text</li><li lang="en-US" data-rank="7">Seven en|</li>' );
check( '...and a field of the model that no language has a value for is nothing, never a leftover that the shortcode pass makes "[]" of', str_contains( $feEnglish, '[' ) === false && str_contains( $feEnglish, '<li data-rank="5">|</li>' ) === true );
check( 'the order of a sort is the order of what is drawn: a title taken from another language stands where it sorts, an element with none comes last', preg_match_all( '/data-rank="(\d)"/', \Nino\Html::renderHtml( $fe, sprintf( $feLoop, 'title', 'en_US' ) ), $feRanks ) === 7
	&& implode( ',', $feRanks[1] ) === '6,1,7,3,4,2,5' );

// Texts are sorted in the language of the page: by the collation of it where intl is there, by the bytes (naturally, without regard to case) where it is not
$feWords = [ 'a' => 'Zebra', 'b' => 'Ärzte', 'c' => 'apfel', 'd' => 'Öl', 'e' => 'Ofen', 'f' => 'Item 10', 'g' => 'Item 9', 'h' => 'Äpfel', 'i' => 'Apfel' ];
$feWordType = [ 'title' => 'Words', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ], 'rank' => [ 'type' => 'integer' ] ], '*' => [ '*' => [] ], 'de_DE' => [], 'sv_SE' => [] ];
foreach( array_keys( $feWords ) as $position => $name ) {

	$feWordType['*'][$name] = [ 'rank' => 10 - $position ];
	$feWordType['de_DE'][$name] = [ 'title' => $feWords[$name] ];
	$feWordType['sv_SE'][$name] = [ 'title' => $feWords[$name] ];
}
\Nino\Filesystem::putFileContent( $fe, '/elements/words.php', $feWordType );
\Nino\Filesystem::putFileContent( $fe, '/text/sv_SE.php', [] );
$feTitles = static fn( array $elements ): string => implode( ',', array_column( $elements, 'title' ) );
$feBytes = 'apfel,Apfel,Item 9,Item 10,Ofen,Zebra,Äpfel,Ärzte,Öl';
check( 'a sort without a language is the one by the bytes: naturally, without regard to case, a letter with an umlaut after every letter without', $feTitles( \Nino\Elements::sortElements( array_map( static fn( string $title ): array => [ 'title' => $title ], array_values( $feWords ) ), 'title' ) ) === $feBytes );
check( 'numbers stay numbers and the sort stays stable in every language: what is equal keeps its order, a number is no text', $feTitles( \Nino\Elements::sortElements( [ [ 'title' => 'x', 'rank' => '10' ], [ 'title' => 'y', 'rank' => '9' ], [ 'title' => 'z', 'rank' => '9' ] ], 'rank', 'de_DE' ) ) === 'y,z,x'
	&& $feTitles( \Nino\Elements::sortElements( [ [ 'title' => 'x', 'rank' => '10' ], [ 'title' => 'y', 'rank' => '9' ] ], '-rank', '' ) ) === 'x,y' );
check( 'numbers are compared as numbers whatever the language: a negative one, one with a fraction, one with more digits', $feTitles( \Nino\Elements::sortElements( array_map( static fn( string $rank ): array => [ 'title' => $rank, 'rank' => $rank ], [ '10', '3', '-5', '2.5', '-20' ] ), 'rank', 'de_DE' ) ) === '-20,-5,2.5,3,10' );
check( 'the language a list is sorted in is the one it is asked for, and the current one for the languages of the site together (*)', \Nino\Elements::sortLocale( $fe, 'de_DE' ) === 'de_DE' && \Nino\Elements::sortLocale( $fe, '*' ) === 'en_US' && \Nino\Elements::sortLocale( $fe, '' ) === 'en_US' && \Nino\Elements::sortLocale( $fe, 'xx_XX' ) === 'en_US' );

if( extension_loaded( 'intl' ) === true ) {

	$feGerman = $feTitles( \Nino\Modules\Elements::queryLoop( $fe, [ '/words', 'sort' => 'title', 'locale' => 'de_DE' ], true ) );
	check( 'with intl the texts of a loop are in the order of the language of the loop: Ärzte with Arzt, Öl with Ofen, the case of a letter no difference, "Item 9" before "Item 10"', $feGerman === 'apfel,Apfel,Äpfel,Ärzte,Item 9,Item 10,Ofen,Öl,Zebra' );
	// The sort keys are made once for each element and give the order compare() gives, for what a text is made of
	$feCollator = new \Collator( 'de_DE' );
	$feCollator->setStrength( \Collator::SECONDARY );
	$feCollator->setAttribute( \Collator::NUMERIC_COLLATION, \Collator::ON );
	$feMixed = [ 'Zebra', 'Ärzte', 'apfel', 'Apfel', 'Item 10', 'Item 9', 'éclair', 'Eclair', 'a-b', 'ab', ' b', 'Öl', 'Oz', 'ß', 'ss', 'Straße', 'Strasse', 'Item 9b', 'item 09', 'x1y', 'x10y', 'x2y', 'Ärzte 2', 'Ärzte 10' ];
	$feExpected = $feMixed;
	usort( $feExpected, static fn( string $a, string $b ): int => $feCollator->compare( $a, $b ) );
	$feMixedRows = array_map( static fn( string $title ): array => [ 'title' => $title ], $feMixed );
	check( 'the order of the sort keys is the order of compare(): umlauts, case, a hyphen, a blank, an sz, numbers inside a text - and what is equal stays where it was',
		$feTitles( \Nino\Elements::sortElements( $feMixedRows, 'title', 'de_DE' ) ) === implode( ',', $feExpected )
		&& implode( ',', $feExpected ) === ' b,a-b,ab,apfel,Apfel,Ärzte,Ärzte 2,Ärzte 10,Eclair,éclair,Item 9,item 09,Item 9b,Item 10,Öl,Oz,ss,ß,Strasse,Straße,x1y,x2y,x10y,Zebra'
		&& $feTitles( \Nino\Elements::sortElements( $feMixedRows, '-title', 'de_DE' ) ) === 'Zebra,x10y,x2y,x1y,Straße,Strasse,ß,ss,Oz,Öl,Item 10,Item 9b,Item 9,item 09,éclair,Eclair,Ärzte 10,Ärzte 2,Ärzte,apfel,Apfel,ab,a-b, b' );
	$feBroken = \Nino\Elements::sortElements( [ [ 'title' => 'b' ], [ 'title' => "a\xC3" ], [ 'title' => 'c' ], [ 'title' => 'a' ], [ 'title' => "\xFF" ] ], 'title', 'de_DE' );
	check( 'a text that is no UTF-8 is sorted by the key of its text with what is wrong replaced, as every other is, and does not stop the sort: no text of its kind is compared by its bytes against the keys of the others',
		array_column( $feBroken, 'title' ) === [ "\xFF", 'a', "a\xC3", 'b', 'c' ] );
	$feBars = [];

	foreach( [ 'sv_SE', 'de_DE' ] as $feBarLocale ) {

		preg_match_all( '/<b>([^<]*)<\/b>/', \Nino\Html::renderHtml( $fe, '[elementvalues /words key="title" sort="value" locale="'. $feBarLocale. '"]<b>[[.value]]</b>[/elementvalues]' ), $feBar );
		$feBars[$feBarLocale] = implode( ',', $feBar[1] );
	}

	check( '[elementvalues] sorts the values in the language of the loop as [elements] sorts what it draws: the bar of a filter and the cards beside it have one order, in each language',
		$feBars['sv_SE'] === 'apfel,Apfel,Item 9,Item 10,Ofen,Zebra,Äpfel,Ärzte,Öl' && $feBars['de_DE'] === $feGerman && $feBars['sv_SE'] === $feTitles( \Nino\Modules\Elements::queryLoop( $fe, [ '/words', 'sort' => 'title', 'locale' => 'sv_SE' ], true ) ) );
	check( '...another language of the same words is another order - Swedish puts Ä and Ö after Z - and the sort of a query that asks the elements itself is the same one',
		$feTitles( \Nino\Modules\Elements::queryLoop( $fe, [ '/words', 'sort' => 'title', 'locale' => 'sv_SE' ], true ) ) === 'apfel,Apfel,Item 9,Item 10,Ofen,Zebra,Äpfel,Ärzte,Öl'
		&& $feTitles( \Nino\Elements::queryElements( $fe, '/words', [], 'de_DE', [], [ 'sort' => 'title' ] ) ) === $feGerman );
	check( '...a descending sort turns the order round, what is equal staying as it was', $feTitles( \Nino\Modules\Elements::queryLoop( $fe, [ '/words', 'sort' => '-title', 'locale' => 'de_DE' ], true ) ) === 'Zebra,Öl,Ofen,Item 10,Item 9,Ärzte,Äpfel,apfel,Apfel' );
}
else
	echo "not run: the sort of texts by the collation of a language - intl is not loaded; only the sort by the bytes is checked\n";

$feSeen = [];
\Nino\Callbacks::registerCallback( $fe, '/test/notes/seen', static function( array &$appData, array &$elements ) use ( &$feSeen ): void {
	$feSeen = array_column( $elements, 'title' );
	$elements = array_slice( $elements, 1 );
} );
$feCut = \Nino\Html::renderHtml( $fe, '[elements /notes sort="rank" locale="en_US" callback="/test/notes/seen" offset="1" limit="2"]<i[[.lang]]>[[title]]</i>[/elements]' );
$feLoopLangs = array_column( \Nino\Modules\Elements::queryLoop( $fe, [ '/notes', 'sort' => 'rank', 'locale' => 'en_US' ], true ), '.langs', 'rank' );
check( 'the loop hands on .langs with each element: the field and the language it was taken from, and nothing for an element that has it all - while .lang says it for the element, as it did',
	$feLoopLangs[1] === [ 'summary' => 'de-DE', 'tags' => 'de-DE' ] && $feLoopLangs[4] === [ 'title' => 'de-DE', 'summary' => 'fr-FR' ] && $feLoopLangs[6] === [] && $feLoopLangs[5] === []
	&& array_column( \Nino\Modules\Elements::queryLoop( $fe, [ '/notes', 'sort' => 'rank', 'locale' => 'en_US' ], true ), '.lang', 'rank' )[4] === 'de-DE' );
check( 'a callback of the loop is handed what is drawn - the fallback, titles taken from another language among them - and offset and limit cut what it leaves',
	$feSeen === [ 'One', 'Zwei', 'Trois', 'Vier', '0', 'Seven en' ] && $feCut === '<i lang="fr-FR">Trois</i><i lang="de-DE">Vier</i>' );

// A component of the register reads the element of the round: [section-title .title] in a loop
\Nino\Filesystem::putFileContent( $fe, '/elements/cards.php', [
	'title'	=> 'Cards',
	'model'	=> [ 'title' => [ 'type' => 'string', 'locale' => true ], 'summary' => [ 'type' => 'string', 'locale' => true ], 'rank' => [ 'type' => 'integer' ] ],
	'*'			=> [ '*' => [], 'one' => [ 'rank' => 1 ], 'two' => [ 'rank' => 2 ], 'three' => [ 'rank' => 3 ] ],
	'de_DE'	=> [ 'one' => [ 'title' => 'Fenster & Türen', 'summary' => 'Aus [Holz] gebaut' ], 'two' => [ 'title' => 'Möbel' ], 'three' => [ 'title' => 'Drei' ] ],
	'en_US'	=> [ 'three' => [ 'title' => '"><script>alert(1)</script> [template /templates/x] [[content]] [Holz]', 'summary' => 'Three <b>x</b>' ] ],
] );
$feSeen = new \ArrayObject();
\Nino\Components::addComponent( $fe, 'loop-card', [ 'label' => 'Card', 'in' => [ 'page' ], 'offers' => [], 'template' => '<article class="[[class]]">[[content]]</article>' ] );
\Nino\Components::addComponent( $fe, 'loop-title', [ 'label' => 'Title', 'in' => [ 'loop-card' ], 'source' => 'text', 'attributes' => [ 'href' => [ 'type' => 'link', 'default' => '', 'class' => false ] ], 'template' => '<h3 class="[[class]]" data-href="[[href]]">[[value]]</h3>' ] );
\Nino\Components::addComponent( $fe, 'loop-text', [ 'label' => 'Text', 'in' => [ 'loop-card' ], 'source' => 'text', 'template' => '<p>[[value]]</p>' ] );
\Nino\Components::addComponent( $fe, 'loop-probe', [ 'label' => 'Probe', 'in' => [ 'loop-card' ] ], static function( array &$appData, array $args, string $content, array $context ) use ( $feSeen ): string {
	$feSeen[] = $context['element'];
	return '<probe>'. ( $args['value'] ?? '' ). '</probe>';
} );

ninoWarnings();
$feCards = \Nino\Html::renderHtml( $fe, '[elements /cards sort="rank" locale="en_US"][loop-card][loop-title .title href=".slug"][loop-text .summary]<i>[[title]]</i>[/loop-card][/elements]' );
$feCard = static fn( string $title, string $href, string $summary, string $token ): string => '<article class="loop-card"><h3 class="loop-title" data-href="'. $href. '">'. $title. '</h3>'. ( $summary === '' ? '' : '<p>'. $summary. '</p>' ). '<i>'. $token. '</i></article>';
check( 'a component of the register in [elements] reads the fields of the element of the round with a source of the form .field: [section-title .title] is the title, the fallback of another language where the language has none, and an address from .slug',
	str_starts_with( $feCards, $feCard( 'Fenster &amp; Türen', 'one', 'Aus [Holz] gebaut', 'Fenster &amp; Türen' ). $feCard( 'Möbel', 'two', '', 'Möbel' ) ) === true && ninoWarnings() === [] );
check( '...what the field holds is a text and nothing else: a quote and a tag in it are escaped, and a call, a placeholder and a [ stay the text they are - the token [[title]] next to it is the field as it always was, with its [ written as an entity',
	str_ends_with( $feCards, $feCard( '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt; [template /templates/x] [[content]] [Holz]', 'three', 'Three &lt;b&gt;x&lt;/b&gt;', '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt; &#91;template /templates/x] &#91;&#91;content]] &#91;Holz]' ) ) === true
	&& str_contains( $feCards, '<script' ) === false );
check( '[element] gives the element to the components of its content in the same way', \Nino\Html::renderHtml( $fe, '[element /cards/one locale="de_DE"][loop-title .title][loop-text .summary][/element]' ) === '<h3 class="loop-title" data-href="">Fenster &amp; Türen</h3><p>Aus [Holz] gebaut</p>' && ninoWarnings() === [] );
check( '...the innermost loop gives its element, and the loop round it has its own again where the inner one is done: the elements of the inner loop are not the ones of the outer round',
	\Nino\Html::renderHtml( $fe, '[elements /cards sort="rank" limit="1" locale="de_DE"][loop-title .title][elements /cards sort="rank" offset="1" limit="2" locale="de_DE"][loop-title .title][/elements][loop-title .title][/elements]' )
	=== '<h3 class="loop-title" data-href="">Fenster &amp; Türen</h3><h3 class="loop-title" data-href="">Möbel</h3><h3 class="loop-title" data-href="">Drei</h3><h3 class="loop-title" data-href="">Fenster &amp; Türen</h3>' );
check( 'the element does not outlive its loop, and a loop of the values of a field has none: .title there is nothing', \Nino\Html::renderHtml( $fe, '[elements /cards limit="1"][/elements][loop-title .title]' ) === ''
	&& \Nino\Html::renderHtml( $fe, '[elementvalues /cards key="rank"][loop-title .title][/elementvalues]' ) === '' );
$feSeen->exchangeArray( [] );
\Nino\Html::renderHtml( $fe, '[elements /cards sort="rank" limit="2" locale="en_US"][loop-probe][/elements][element /cards/one locale="de_DE"][loop-probe][/element]' );
check( 'the element of the context is the one the register reads, [ uri, id, element, model ]: the type and the number of the round for a loop, the uri of the element and 0 for [element]',
	count( $feSeen ) === 3 && array_map( static fn( array $element ): array => [ $element['uri'], $element['id'], $element['element']['.uri'], array_keys( $element['model'] ) ], $feSeen->getArrayCopy() )
	=== [ [ '/cards', 0, '/cards/one', [ 'title', 'summary', 'rank' ] ], [ '/cards', 1, '/cards/two', [ 'title', 'summary', 'rank' ] ], [ '/cards/one', 0, '/cards/one', [ 'title', 'summary', 'rank' ] ] ] );

// A native language the site does not list is no first choice either: the type file's buckets of languages the site does not serve are the last resort
$fe['/nino/locales/native'] = 'fr_FR';
$feNotListed = \Nino\Elements::getElementWithFallback( $fe, '/notes/seven', 'de_DE' );
check( 'a native language the site does not list comes with the other buckets of the type file, after the languages of the site', $feNotListed['title'] === 'Seven en' && $feNotListed['.lang'] === 'en-US' );

\Nino\Filesystem::removeDir( ninoSandboxDir( $fe ) );

echo "\n";

// --- Elements::seed ---------------------------------------------------------
//
// What an install unit brings to a type is added, and never replaces: a unit
// is applied again with every update of a feature, and by the wizard on every
// run until the setup is done, and what an editor wrote or deleted in between
// is not the unit's to take back

echo "Elements::seed - what an install unit adds to a type, and nothing else\n";

$seedUnit = [
	'title' => [ 'de_DE' => 'Abschnitte', 'en_US' => 'Sections' ],
	'model' => [
		'title' 	=> [ 'type' => 'string', 'locale' => true, 'required' => true ],
		'text' 		=> [ 'type' => 'string', 'locale' => true, 'html' => true, 'blocks' => true ],
		'order' 	=> [ 'type' => 'integer' ],
		'hidden' 	=> [ 'type' => 'boolean' ],
		'ghost' 	=> [ 'type' => 'hologram' ],
	],
	'*' => [
		'*' 	=> [ 'hidden' => false ],
		'one' => [ 'order' => 100 ],
		'two' => [ 'order' => 200 ],
	],
	'de_DE' => [
		'one' => [ 'title' => 'Eins', 'text' => '<p>a</p>' ],
		'two' => [ 'title' => 'Zwei', 'text' => '<p>b</p>' ],
	],
	'en_US' => [
		'one' => [ 'title' => 'One', 'text' => '<p>a</p>' ],
		'two' => [ 'title' => 'Two', 'text' => '<p>b</p>' ],
	],
];

$seedCommitted = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/committed', function( &$appData, &$change ) use ( &$seedCommitted ) { $seedCommitted[] = $change['operation']. ' '. $change['uri']. ' '. $change['locale']; } );

check( 'a type that is not there and a unit with no model: nothing, and no failure', \Nino\Elements::seed( $appData, '/seedtest', [ '*' => [ 'one' => [ 'order' => 1 ] ] ], [ 'de_DE' ] ) === true
	&& is_file( $sandbox. '/private/elements/seedtest.php' ) === false && $seedCommitted === [] );

check( 'a type name that is none is refused with the reason', is_string( \Nino\Elements::seed( $appData, '/Seed Test', $seedUnit, [ 'de_DE' ] ) ) === true
	&& is_string( \Nino\Elements::seed( $appData, '/../x', $seedUnit, [ 'de_DE' ] ) ) === true && is_file( $sandbox. '/private/elements/seedtest.php' ) === false );

$seedCounted = [ 9, 9 ];
check( 'with a model the type is created', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE' ], $seedCounted ) === true && is_file( $sandbox. '/private/elements/seedtest.php' ) === true );
check( '...and it counts what it made: two elements created, none there before', $seedCounted === [ 2, 0 ] );
$seedFile = \Nino\Filesystem::getFileContent( $appData, '/elements/seedtest.php', [] );
check( '...with its title in the native language, the model cut to the field types the kernel knows and the defaults of the unit in the bucket every element inherits',
	$seedFile['title'] === 'Abschnitte' && array_keys( $seedFile['model'] ) === [ 'title', 'text', 'order', 'hidden' ] && $seedFile['*']['*'] === [ 'hidden' => false ] );
check( '...its elements in * and in the languages asked for, no others', $seedFile['*']['one'] === [ 'order' => 100 ] && $seedFile['de_DE']['one']['title'] === 'Eins' && isset( $seedFile['en_US'] ) === false );
check( '...a value in the bucket its field says, a field with "locale" per language and the others global', isset( $seedFile['*']['one']['title'] ) === false && isset( $seedFile['de_DE']['one']['order'] ) === false );
check( '...seen in the same request: the element cache was dropped', ( \Nino\Elements::getElement( $appData, '/seedtest/two', 'de_DE' )['title'] ?? null ) === 'Zwei' );
check( '...each element is announced as inserted, as a save in the panel does', $seedCommitted === [ 'insert /seedtest/one *', 'insert /seedtest/two *' ] );

// Idempotent: a second run writes nothing, not even the file's time
$seedBefore = md5_file( $sandbox. '/private/elements/seedtest.php' );
$seedCommitted = [];
clearstatcache();
$seedTime = filemtime( $sandbox. '/private/elements/seedtest.php' );
check( 'a second run counts what is there, and nothing created', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE' ], $seedCounted ) === true && $seedCounted === [ 0, 2 ] );
check( 'a second run answers true and writes nothing', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE' ] ) === true
	&& md5_file( $sandbox. '/private/elements/seedtest.php' ) === $seedBefore && filemtime( $sandbox. '/private/elements/seedtest.php' ) === $seedTime && $seedCommitted === [] );

// What an editor wrote stays; what the unit says about the type does not come back
\Nino\Elements::updateElement( $appData, '/seedtest/one', [ 'title' => 'Mein Titel' ], 'de_DE' );
$seedChanged = $seedUnit;
$seedChanged['title'] = 'Anders';
$seedChanged['model']['title']['required'] = false;
$seedChanged['de_DE']['one']['title'] = 'Wieder Eins';
$seedChanged['*']['one']['order'] = 5;
$seedCommitted = [];
check( 'a value, a title and a model the project has are left as they are', \Nino\Elements::seed( $appData, '/seedtest', $seedChanged, [ 'de_DE' ] ) === true
	&& \Nino\Elements::getElement( $appData, '/seedtest/one', 'de_DE' )['title'] === 'Mein Titel' && \Nino\Elements::getElement( $appData, '/seedtest/one', 'de_DE' )['order'] === 100
	&& \Nino\Filesystem::getFileContent( $appData, '/elements/seedtest.php', [] )['title'] === 'Abschnitte' && \Nino\Elements::getElementModel( $appData, '/seedtest' )['title']['required'] === true && $seedCommitted === [] );

// A language that is new brings the unit's version for an element that is there
$seedCommitted = [];
check( 'a language that was not there is added to the elements that are', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE', 'en_US' ] ) === true
	&& \Nino\Elements::getElement( $appData, '/seedtest/one', 'en_US' )['title'] === 'One' && \Nino\Elements::getElement( $appData, '/seedtest/one', 'de_DE' )['title'] === 'Mein Titel' );
check( '...announced as an update with the language', $seedCommitted === [ 'update /seedtest/one en_US', 'update /seedtest/two en_US' ] );
check( '...and a language the unit has no version for is not made up', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'fr_FR' ] ) === true
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/elements/seedtest.php', [] )['fr_FR'] ) === false );

// Deleted for good, and remembered: the element does not come back
\Nino\Elements::deleteElement( $appData, '/seedtest/two', '*' );
check( 'an element somebody deleted comes back with the next run - unless it is on the list of what was removed',
	( \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE', 'en_US' ] ) === true && \Nino\Elements::getElement( $appData, '/seedtest/two', 'de_DE' ) !== false ) === true );
\Nino\Elements::deleteElement( $appData, '/seedtest/two', '*' );
$appData[ \Nino\Elements::REMOVED ] = [ 'seedtest' => [ 'two' ], 'another' => [ 'one' ] ];
check( '...which names it under its type', \Nino\Elements::seed( $appData, '/seedtest', $seedUnit, [ 'de_DE', 'en_US' ] ) === true
	&& \Nino\Elements::getElement( $appData, '/seedtest/two', 'de_DE' ) === false );
unset( $appData[ \Nino\Elements::REMOVED ] );

// Fields the project's model does not know, and values it refuses
ninoWarnings();
$seedOdd = $seedUnit;
$seedOdd['*']['three'] = [ 'order' => 'first', 'nofield' => 'x' ];
$seedOdd['de_DE']['three'] = [ 'title' => 'Drei', 'nofield' => 'y' ];
$seedOdd['*']['../four'] = [ 'order' => 4 ];
$seededOdd = \Nino\Elements::seed( $appData, '/seedtest', $seedOdd, [ 'de_DE' ] );
$seedWarnings = ninoWarnings();
$three = \Nino\Filesystem::getFileContent( $appData, '/elements/seedtest.php', [] );
check( 'a value the model refuses is left out with a warning, a field it does not have without one, an id that is no slug is skipped', $seededOdd === true
	&& isset( $three['*']['three']['order'] ) === false && isset( $three['*']['three']['nofield'] ) === false && isset( $three['de_DE']['three']['nofield'] ) === false && $three['de_DE']['three']['title'] === 'Drei'
	&& count( $seedWarnings ) === 1 && str_contains( $seedWarnings[0], 'order' ) === true && isset( $three['*']['../four'] ) === false );

// An element without its required field is still created: the panel marks it
$seedRequired = [ '*' => [ 'five' => [ 'order' => 5 ] ] ];
check( 'an element that lacks a required field is created all the same', \Nino\Elements::seed( $appData, '/seedtest', $seedRequired, [ 'de_DE' ] ) === true
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/elements/seedtest.php', [] )['*']['five'] ) === true );

// A file that is there but is no type is nobody's to overwrite
file_put_contents( $sandbox. '/private/elements/brokentype.php', '<?php return "not a type";' );
check( 'a file that does not read as a type is left alone', \Nino\Elements::seed( $appData, '/brokentype', $seedUnit, [ 'de_DE' ] ) === true && str_contains( (string) file_get_contents( $sandbox. '/private/elements/brokentype.php' ), 'not a type' ) === true );

// Failure: a lock or a write that fails is said, as a string
$seedUnwritable = $appData;
$seedUnwritable['./nino/filesystem/cache'] = [];
$seedUnwritable['./nino/filesystem/contentpath'] = $sandbox. '/not-a-private-directory-either';
file_put_contents( $sandbox. '/not-a-private-directory-either', 'x' );
check( 'a type file that cannot be written is a string, the way a unit says it could not copy a file', \Nino\Elements::seed( $seedUnwritable, '/seedfails', $seedUnit, [ 'de_DE' ] ) === 'could not write /elements/seedfails.php' );
unlink( $sandbox. '/not-a-private-directory-either' );
check( 'the lock is released after a run that wrote and after one that did not', probeLockFree( $sandbox, '/elements/seedtest.php' ) === true && probeLockFree( $sandbox, '/elements/brokentype.php' ) === true );

echo "\n";

// --- Features::applyUnit and the 'elements' key -------------------------------

echo "Features::applyUnit - 'elements', added whatever the unit's overwrite says\n";

$unitDir = $sandbox. '/unit-with-elements';
mkdir( $unitDir. '/elements', 0777, true );
file_put_contents( $unitDir. '/manifest.php', '<?php return [ "elements" => [ "unitseed" => "elements/unitseed.php" ] ];' );
file_put_contents( $unitDir. '/elements/unitseed.php', '<?php return '. var_export( $seedUnit, true ). ';' );
$unitRoutes = []; $unitBlacklist = []; $unitConfig = [];

check( 'a unit with "elements" creates the type and its elements', \Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE', 'en_US' ], $unitRoutes, $unitBlacklist, $unitConfig, true ) === true
	&& \Nino\Elements::getElement( $appData, '/unitseed/one', 'en_US' )['title'] === 'One' );
\Nino\Elements::updateElement( $appData, '/unitseed/one', [ 'title' => 'Mein Titel' ], 'de_DE' );
\Nino\Elements::deleteElement( $appData, '/unitseed/two', '*' );
$appData[ \Nino\Elements::REMOVED ] = [ 'unitseed' => [ 'two' ] ];
foreach( [ true, false ] as $overwrite )
	check( 'applied again with overwrite '. ( $overwrite === true ? 'on' : 'off' ). ': the edit stays, the element that was removed stays removed',
		\Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE', 'en_US' ], $unitRoutes, $unitBlacklist, $unitConfig, $overwrite ) === true
		&& \Nino\Elements::getElement( $appData, '/unitseed/one', 'de_DE' )['title'] === 'Mein Titel' && \Nino\Elements::getElement( $appData, '/unitseed/two', 'de_DE' ) === false );
unset( $appData[ \Nino\Elements::REMOVED ] );

foreach( [ '../outside.php', '/etc/passwd', 'elements/../../x.php', 'elements/missing.php', '' ] as $badFile ) {
	file_put_contents( $unitDir. '/manifest.php', '<?php return [ "elements" => [ "unitseed" => '. var_export( $badFile, true ). ' ] ];' );
	check( 'a file named '. var_export( $badFile, true ). ' is a failure of the unit, not a read of whatever is there', is_string( \Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE' ], $unitRoutes, $unitBlacklist, $unitConfig, true ) ) === true );
}
file_put_contents( $unitDir. '/manifest.php', '<?php return [ "elements" => [ "Bad Type" => "elements/unitseed.php" ] ];' );
check( 'a type name that is none is a failure of the unit too', is_string( \Nino\Features::applyUnit( $appData, $unitDir, [ 'de_DE' ], $unitRoutes, $unitBlacklist, $unitConfig, true ) ) === true );

echo "\n";


// --- Callback points: /nino/auth/login|logout|user/insert|update|delete, /nino/elements<type>/insert|update ---

echo "Module hook points: Auth login/logout/user CRUD, Elements insert/update\n";

$seen = [];
foreach( [ '/nino/auth/login', '/nino/auth/logout', '/nino/auth/user/insert', '/nino/auth/user/update', '/nino/auth/user/delete' ] as $hook )
	\Nino\Callbacks::registerCallback( $appData, $hook, function( &$appData, &$args ) use ( &$seen, $hook ) { $seen[$hook][] = $args; return $args; } );

\Nino\Auth::insertUser( $appData, 'hooktest@example.com', 'correct horse battery staple' );
check( '/nino/auth/user/insert fires with the new user\'s data', ( $seen['/nino/auth/user/insert'][0]['mail'] ?? null ) === 'hooktest@example.com' );

\Nino\Auth::loginUser( $appData, 'hooktest@example.com', 'correct horse battery staple' );
check( '/nino/auth/login fires on a successful login', ( $seen['/nino/auth/login'][0]['mail'] ?? null ) === 'hooktest@example.com' );

\Nino\Auth::updateUser( $appData, 'hooktest@example.com', 'hooktest@example.com', 'a new password' );
check( '/nino/auth/user/update fires with the updated user\'s data', ( $seen['/nino/auth/user/update'][0]['mail'] ?? null ) === 'hooktest@example.com' );

\Nino\Auth::logoutUser( $appData );
check( '/nino/auth/logout fires with the logged-out user\'s data', ( $seen['/nino/auth/logout'][0]['mail'] ?? null ) === 'hooktest@example.com' );

\Nino\Auth::deleteUser( $appData, 'hooktest@example.com' );
check( '/nino/auth/user/delete fires with the deleted user\'s data', ( $seen['/nino/auth/user/delete'][0]['mail'] ?? null ) === 'hooktest@example.com' );

\Nino\Elements::insertElementType( $appData, '/hooktest', [ 'name' => [ 'type' => 'string', 'locale' => true ] ] );

$elementSeen = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/hooktest/insert', function( &$appData, &$args ) use ( &$elementSeen ) { $elementSeen['insert'][] = $args; return $args; } );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/hooktest/update', function( &$appData, &$args ) use ( &$elementSeen ) { $elementSeen['update'][] = $args; return $args; } );

\Nino\Elements::insertElement( $appData, '/hooktest/item1', [ 'name' => 'Item 1' ], 'de_DE' );
check( '/nino/elements<type>/insert fires on insertElement, not on update', count( $elementSeen['insert'] ?? [] ) === 1 && empty( $elementSeen['update'] ?? [] ) === true );

\Nino\Elements::updateElement( $appData, '/hooktest/item1', [ 'name' => 'Item 1 renamed' ], 'de_DE' );
check( '/nino/elements<type>/update fires on updateElement, not again on insert', count( $elementSeen['update'] ?? [] ) === 1 && count( $elementSeen['insert'] ?? [] ) === 1 );

// Regression: same lock-leak as the insertElement one above, but on
// deleteElement()'s own early return - a callback veto used to skip
// putFileContent(), the only place that released the lock
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/delete/hooktest', function( &$appData, &$args ) { return false; } );

$vetoed = \Nino\Elements::deleteElement( $appData, '/hooktest/item1', 'de_DE' );
check( 'deleteElement returns null when the delete callback vetoes', $vetoed === null );
check( 'deleteElement releases the type file lock after a callback veto', probeLockFree( $sandbox, '/elements/hooktest.php' ) === true );

echo "\n";

// --- What a callback of a write is told, and how it refuses a field ------

echo "The write a callback is told about, and a refusal that names a field\n";

\Nino\Elements::insertElementType( $appData, '/refusable', [
	'name'	=> [ 'type' => 'string', 'locale' => true ],
	'size'	=> [ 'type' => 'integer' ],
	'note'	=> [ 'type' => 'string', 'default' => 'plain' ],
] );

$told = [];
$legacy = [];

// A listener written for the type file alone: its two arguments, nothing else
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/insert', function( &$appData, &$typeData ) use ( &$legacy ) { $legacy[] = array_keys( $typeData ); return $typeData; } );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/insert', function( &$appData, &$typeData ) use ( &$told ) { $told[] = \Nino\Elements::writing( $appData ); return $typeData; } );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/update', function( &$appData, &$typeData ) use ( &$told ) { $told[] = \Nino\Elements::writing( $appData ); return $typeData; } );

check( 'outside a write there is nothing to be told', \Nino\Elements::writing( $appData ) === null );

\Nino\Elements::insertElement( $appData, '/refusable/one', [ 'name' => 'Eins', 'size' => 3 ], 'de_DE' );
$insert = $told[0] ?? [];
check( 'a callback of an insert is told which write it is', ( $insert['operation'] ?? null ) === 'insert' && ( $insert['type'] ?? null ) === '/refusable' && ( $insert['uri'] ?? null ) === '/refusable/one' && ( $insert['locale'] ?? null ) === 'de_DE' && array_key_exists( 'previousUri', $insert ) && $insert['previousUri'] === null );
check( '...the fields the caller wrote', $insert['fields'] === [ 'name', 'size' ] );
check( '...no old element for an insert, the new one as it will read - the model\'s default among it', $insert['old'] === null && ( $insert['new']['name'] ?? null ) === 'Eins' && ( $insert['new']['size'] ?? null ) === 3 && ( $insert['new']['.uri'] ?? null ) === '/refusable/one' && ( $insert['new']['.locale'] ?? null ) === 'de_DE' );
check( '...and nothing is told once the write is over', \Nino\Elements::writing( $appData ) === null );
check( 'a listener that takes the type file alone is called as it always was', count( $legacy ) === 1 && in_array( 'model', $legacy[0], true ) === true );

\Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 5 ], 'de_DE' );
$update = $told[1] ?? [];
check( 'a callback of an update is told the keys the update names only', ( $update['operation'] ?? null ) === 'update' && $update['fields'] === [ 'size' ] );
check( '...the element as it stood and as it will stand', ( $update['old']['size'] ?? null ) === 3 && ( $update['old']['name'] ?? null ) === 'Eins' && ( $update['new']['size'] ?? null ) === 5 && ( $update['new']['name'] ?? null ) === 'Eins' );

\Nino\Elements::updateElement( $appData, '/refusable/one', [ 'name' => 'One' ], 'en_US' );
$other = $told[2] ?? [];
check( 'a write of another language is told in that language, the old element being what that language held', ( $other['locale'] ?? null ) === 'en_US' && ( $other['old']['size'] ?? null ) === 5 && ( $other['new']['name'] ?? null ) === 'One' );

// A field callback that renames the element: the callback of the write is told where it came from
\Nino\Elements::insertElementType( $appData, '/renaming', [ 'name' => [ 'type' => 'string', 'callbacks' => [ '/test/renaming' ] ] ] );
\Nino\Callbacks::registerCallback( $appData, '/test/renaming', function( &$appData, &$data ) { if( $data['name'] === 'move' ) $data['.uri'] = '/renaming/moved'; return $data; } );
$renamed = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/renaming/update', function( &$appData, &$typeData ) use ( &$renamed ) { $renamed = \Nino\Elements::writing( $appData ); return $typeData; } );
\Nino\Elements::insertElement( $appData, '/renaming/first', [ 'name' => 'stay' ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/renaming/first', [ 'name' => 'move' ], 'de_DE' );
check( 'a write that renames the element tells the callback the uri it had and the uri it has', ( $renamed['previousUri'] ?? null ) === '/renaming/first' && ( $renamed['uri'] ?? null ) === '/renaming/moved' && ( $renamed['new']['.uri'] ?? null ) === '/renaming/moved' && ( $renamed['old']['.uri'] ?? null ) === '/renaming/first' );

// A veto that names the fields
$named = [];
$refuser = function( &$appData, &$typeData ) use ( &$named ) {
	$write = \Nino\Elements::writing( $appData );
	if( ( $write['new']['size'] ?? 0 ) < 10 )
		return $typeData;
	\Nino\Elements::refuse( $appData, 'size', 'Size must stay below ten.' );
	\Nino\Elements::refuse( $appData, 'name', 'The name is taken.', 'taken_name' );
	\Nino\Elements::refuse( $appData, 'stock', 'Not in stock.', 'out-of_stock' );
	foreach( [ 'a/b', 'a.b', '../x', 'a[[b', "ok\n", '-a' ] as $evil )
		\Nino\Elements::refuse( $appData, 'evil', 'A sentence.', $evil );
	\Nino\Elements::refuse( $appData, "bad\nfield", 'dropped for its name' );
	\Nino\Elements::refuse( $appData, 'note', '   ' );
	return \Nino\Elements::refuse( $appData, '.uri', 'No such address.', 'Bad Code' );
};
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/insert', $refuser, 9 );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/update', $refuser, 9 );

$refused = \Nino\Elements::insertElement( $appData, '/refusable/two', [ 'name' => 'Zwei', 'size' => 11 ], 'de_DE' );
check( 'an insert whose callback refuses is vetoed: null, and nothing is written', $refused === null && \Nino\Elements::getElement( $appData, '/refusable/two', 'de_DE' ) === false );
check( '...the fields it named are kept in the order it named them, with the sentence and a code of lower-case words', \Nino\Elements::refusals( $appData ) === [
	[ 'field' => 'size', 'error' => 'Size must stay below ten.', 'code' => '' ],
	[ 'field' => 'name', 'error' => 'The name is taken.', 'code' => 'taken_name' ],
	[ 'field' => 'stock', 'error' => 'Not in stock.', 'code' => 'out-of_stock' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => 'evil', 'error' => 'A sentence.', 'code' => '' ],
	[ 'field' => '.uri', 'error' => 'No such address.', 'code' => '' ],
] );
check( '...a refusal outside a write is recorded nowhere', ( static function() use ( &$appData ): bool { $before = \Nino\Elements::refusals( $appData ); $answer = \Nino\Elements::refuse( $appData, 'size', 'nope' ); return $answer === false && \Nino\Elements::refusals( $appData ) === $before; } )() );
check( '...and the type file is not left locked', probeLockFree( $sandbox, '/elements/refusable.php' ) === true );

$refused = \Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 12 ], 'de_DE' );
check( 'an update is refused the same way', $refused === null && count( \Nino\Elements::refusals( $appData ) ) === 10 && \Nino\Elements::getElement( $appData, '/refusable/one', 'de_DE' )['size'] === 5 );

\Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 12 ], 'de_DE' );
\Nino\Elements::updateElement( $appData, '/refusable/nothing', [ 'size' => 1 ], 'de_DE' );
check( 'a write that fails before its callbacks are asked carries no refusal of the write before', \Nino\Elements::refusals( $appData ) === [] );
\Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 12 ], 'de_DE' );
\Nino\Elements::insertElement( $appData, '/refusable/one', [ 'name' => 'again' ], 'de_DE' );
check( '...an insert that finds the element there included', \Nino\Elements::refusals( $appData ) === [] );

$written = \Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 6 ], 'de_DE' );
check( 'a write that is let through carries no refusal of the one before', is_array( $written ) === true && \Nino\Elements::refusals( $appData ) === [] );

// A callback that names a field and lets the write through refuses nothing
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/refusable/update', function( &$appData, &$typeData ) { \Nino\Elements::refuse( $appData, 'name', 'only a remark' ); return $typeData; }, 8 );
$written = \Nino\Elements::updateElement( $appData, '/refusable/one', [ 'size' => 7 ], 'de_DE' );
check( 'a callback that names a field and does not veto leaves the write standing, and nothing refused', is_array( $written ) === true && $written['size'] === 7 && \Nino\Elements::refusals( $appData ) === [] );

// --- refusals belong to one write; the write belongs to its callbacks ---------

\Nino\Elements::insertElementType( $appData, '/inner', [ 'name' => [ 'type' => 'string' ], 'size' => [ 'type' => 'integer' ], 'Öff nung' => [ 'type' => 'string' ] ] );
\Nino\Elements::insertElementType( $appData, '/outer', [ 'name' => [ 'type' => 'string', 'locale' => true ], 'size' => [ 'type' => 'integer' ], 'Öff nung' => [ 'type' => 'string' ] ] );
$mode = '';
$kept = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/inner/insert', function( &$appData, &$typeData ) {
	$write = \Nino\Elements::writing( $appData );
	return ( $write['new']['size'] ?? 0 ) === 99 ? \Nino\Elements::refuse( $appData, 'size', 'The sentence of the inner type.' ) : $typeData;
} );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/outer/insert', function( &$appData, &$typeData ) use ( &$mode, &$kept ) {
	if( $mode === 'throw' )
		throw new RuntimeException( 'a callback that throws' );
	if( $mode === 'writes-then-refuses' ) {
		\Nino\Elements::refuse( $appData, 'size', 'The outer sentence.' );
		\Nino\Elements::insertElement( $appData, '/inner/fine-'. uniqid(), [ 'name' => 'fine' ], 'de_DE' );
		$kept = [ \Nino\Elements::writing( $appData )['uri'], \Nino\Elements::writing( $appData )['type'], \Nino\Elements::refusals( $appData ) ];
		return false;
	}
	if( $mode === 'foreign-veto' ) {
		\Nino\Elements::insertElement( $appData, '/inner/vetoed', [ 'size' => 99 ], 'de_DE' );
		$kept = [ \Nino\Elements::refusals( $appData ) ];
		return false;
	}
	if( $mode === 'normalizes' ) {
		$kept = [ \Nino\Elements::writing( $appData )['new']['name'] ?? null ];
		foreach( $typeData['de_DE'] as $key => $element )
			if( isset( $element['name'] ) === true )
				$typeData['de_DE'][$key]['name'] = strtoupper( $element['name'] );
		return $typeData;
	}
	if( $mode === 'names' )
		return \Nino\Elements::refuse( $appData, 'Öff nung', 'A field the model spells with a space and an umlaut.' );
	return $typeData;
} );
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/outer/insert', function( &$appData, &$typeData ) use ( &$mode, &$kept ) {
	if( $mode === 'normalizes' )
		$kept[] = \Nino\Elements::writing( $appData )['new']['name'] ?? null;
	return $typeData;
}, 7 );

$mode = 'writes-then-refuses';
$answer = \Nino\Elements::insertElement( $appData, '/outer/one', [ 'name' => 'x' ], 'de_DE' );
check( 'a callback that refuses and then writes another element successfully keeps its own refusals', $answer === null && \Nino\Elements::refusals( $appData ) === [ [ 'field' => 'size', 'error' => 'The outer sentence.', 'code' => '' ] ] && $kept[2] === \Nino\Elements::refusals( $appData ) );
check( '...and is told its own write again once the other is over, not the other\'s', $kept[0] === '/outer/one' && $kept[1] === '/outer' );

$mode = 'foreign-veto';
$answer = \Nino\Elements::insertElement( $appData, '/outer/two', [ 'name' => 'x' ], 'de_DE' );
check( 'what the callback of another write refuses is the answer of that write: the write that wrote it and vetoed without a field has none', $answer === null && \Nino\Elements::refusals( $appData ) === [] && $kept[0] === [] );
check( '...the other write was refused, whoever asked', \Nino\Elements::getElement( $appData, '/inner/vetoed', 'de_DE' ) === false );

$mode = 'throw';
try {
	\Nino\Elements::insertElement( $appData, '/outer/three', [ 'name' => 'x' ], 'de_DE' );
	$thrown = false;
} catch( RuntimeException ) {
	$thrown = true;
}
check( 'a callback that throws leaves no write running: nothing is told, nothing is recorded outside one', $thrown === true && \Nino\Elements::writing( $appData ) === null && \Nino\Elements::refuse( $appData, 'size', 'outside' ) === false && \Nino\Elements::refusals( $appData ) === [] );
check( '...the type file is not left locked', probeLockFree( $sandbox, '/elements/outer.php' ) === true );
$mode = '';
$answer = \Nino\Elements::insertElement( $appData, '/outer/four', [ 'name' => 'x' ], 'de_DE' );
check( '...and the next write is clean', is_array( $answer ) === true && \Nino\Elements::writing( $appData ) === null && \Nino\Elements::refusals( $appData ) === [] );

$mode = 'normalizes';
\Nino\Elements::insertElement( $appData, '/outer/five', [ 'name' => 'lower' ], 'de_DE' );
check( 'a callback that normalizes a value in the type file is seen by the callbacks after it - what one asked before is not what the other is told', $kept === [ 'lower', 'LOWER' ] );

$mode = 'names';
\Nino\Elements::insertElement( $appData, '/outer/six', [ 'name' => 'x' ], 'de_DE' );
check( 'a field the model spells with a space and an umlaut is a field to refuse', \Nino\Elements::refusals( $appData ) === [ [ 'field' => 'Öff nung', 'error' => 'A field the model spells with a space and an umlaut.', 'code' => '' ] ] );

$mode = '';
$fieldsSeen = null;
\Nino\Callbacks::registerCallback( $appData, '/nino/elements/outer/update', function( &$appData, &$typeData ) use ( &$fieldsSeen ) { $fieldsSeen = \Nino\Elements::writing( $appData )['fields']; return $typeData; } );
\Nino\Elements::updateElement( $appData, '/outer/four', [ 'size' => 2, 'not-in-the-model' => 'x' ], 'de_DE' );
check( 'the keys a write is told it wrote are the keys of the model: not the uri, not the language, not a key the model does not have', $fieldsSeen === [ 'size' ] );


echo "\n";

// --- The type of elements the kernel brings ---------------------------------

echo "The placeholder type: read from the constant, written by nothing\n";

$bare = ninoSandbox( 'elements-placeholder' );
$bareDir = ninoSandboxDir( $bare );
\Nino\Modules\Elements::init( $bare );
$placeholderType = array_key_first( \Nino\Elements::PLACEHOLDERS );
$placeholderFile = $bareDir. '/private/elements/'. trim( $placeholderType, '/' ). '.php';
$placeholderTitles = static fn( array $elements ): array => array_column( $elements, 'title' );
ninoWarnings();

check( 'the constant is one type file: a model of valid fields, six elements below the global bucket, every value a value its field accepts',
	count( \Nino\Elements::PLACEHOLDERS ) === 1 && preg_match( '#^/[A-Za-z_][A-Za-z0-9_-]*$#', $placeholderType ) === 1
	&& is_array( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'] ?? null ) === true && count( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'] ) >= 4
	&& array_filter( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'], static fn( array $field ): bool => in_array( $field['type'], \Nino\Elements::FIELD_TYPES, true ) === false || ( $field['locale'] ?? false ) !== false ) === []
	&& count( array_diff_key( \Nino\Elements::PLACEHOLDERS[$placeholderType]['*'], [ '*' => true ] ) ) === 6
	&& ( static function() use ( $placeholderType ): bool {

		foreach( array_diff_key( \Nino\Elements::PLACEHOLDERS[$placeholderType]['*'], [ '*' => true ] ) as $id => $values ) {

			if( array_keys( $values ) !== array_keys( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'] ) || preg_match( '/^[a-z0-9-]+$/', (string) $id ) !== 1 )
				return false;

			foreach( $values as $key => $value )
				if( \Nino\Elements::valueError( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'][$key], $value, (string) $key, $placeholderType. '/'. $id ) !== null )
					return false;
		}

		return true;
	} )() );

check( 'a project with no type at all reads it: the model, six elements, each by its uri, in the language of the page and in every other',
	( is_dir( $bareDir. '/private/elements' ) === false || glob( $bareDir. '/private/elements/*.php' ) === [] )
	&& array_keys( \Nino\Elements::getElementModel( $bare, $placeholderType ) ) === array_keys( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'] )
	&& count( \Nino\Elements::queryElements( $bare, $placeholderType, [] ) ) === 6
	&& ( \Nino\Elements::getElement( $bare, $placeholderType. '/one' )['.uri'] ?? '' ) === $placeholderType. '/one'
	&& \Nino\Elements::getElement( $bare, $placeholderType. '/one', 'de_DE' )['title'] === \Nino\Elements::getElement( $bare, $placeholderType. '/one', 'en_US' )['title']
	&& \Nino\Elements::getElement( $bare, $placeholderType. '/nothing' ) === false && ninoWarnings() === [] );

$allTitles = $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType ], true ) );
$byTitle = $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => 'title' ], true ) );
$byTitleDown = $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => '-title' ], true ) );
$byPrice = array_column( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => 'price' ], true ), 'price' );
$byDate = array_column( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => '-date' ], true ), 'date' );
$expectedTitles = $allTitles;
usort( $expectedTitles, 'strnatcasecmp' );
$expectedPrices = $byPrice;
sort( $expectedPrices );
$expectedDates = $byDate;
rsort( $expectedDates );
check( 'the loop of a call reads it: sort puts the titles in order and the prices and the dates in theirs, and the three orders differ',
	count( $allTitles ) === 6 && $byTitle === $expectedTitles && array_reverse( $byTitle ) === $byTitleDown && $byPrice === $expectedPrices && $byDate === $expectedDates
	&& $byTitle !== $allTitles && count( array_unique( [ implode( '|', $byTitle ), implode( '|', $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => 'price' ], true ) ) ), implode( '|', $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => '-date' ], true ) ) ) ] ) ) === 3 );
check( '...its titles differ in length, so that a list and a table have a short row and a long one',
	max( array_map( 'strlen', $allTitles ) ) >= 2 * min( array_map( 'strlen', $allTitles ) ) && count( array_unique( array_map( 'strlen', array_column( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType ], true ), 'text' ) ) ) ) === 6 );

$page = $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => 'title', 'offset' => 1, 'limit' => 2 ], true ) );
check( 'limit and offset cut what is sorted, as they cut a type of the project', $page === array_slice( $byTitle, 1, 2 ) && count( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'limit' => 4 ], true ) ) === 4 && count( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'offset' => 5 ], true ) ) === 1 );
check( 'a query keeps what matches: a start of a text, a whole number, and nothing for a value no element has',
	count( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'query' => 'title=Item%' ], true ) ) === 2 && count( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'query' => 'price=3' ], true ) ) === 1
	&& \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'query' => 'title=nobody' ], true ) === [] && ninoWarnings() === [] );
check( 'the shortcode that draws a loop draws one round for each element it is given',
	substr_count( \Nino\Html::renderHtml( $bare, '['. 'elements '. $placeholderType. ' sort="title" limit="4"]<i>[[title]]</i>[/elements]' ), '<i>' ) === 4 && ninoWarnings() === [] );

$counted = [];
$beforeSeed = glob( $bareDir. '/private/elements/*.php' ) ?: [];
check( 'values of a field are read of it: the distinct prices of the elements are those of the constant', count( \Nino\Elements::queryElementValues( $bare, $placeholderType, 'price' ) ) === 6 && \Nino\Elements::queryElementValues( $bare, $placeholderType, 'nothing', [], '', false ) === false );

// Before a file of the project has the name: the type is not made, and nothing is left on the disk for it
ninoWarnings();
$madeType = \Nino\Elements::insertElementType( $bare, $placeholderType, [ 'title' => [ 'type' => 'string' ] ] );
check( 'the type is not inserted where nothing of the name is on the disk, and no file is written for it, said once in the log', $madeType === false && file_exists( $placeholderFile ) === false && count( ninoWarnings() ) === 1 && count( \Nino\Elements::queryElements( $bare, $placeholderType, [] ) ) === 6 );

// A file of the project with the same name is nobody's: it is not read, and nothing writes it
mkdir( dirname( $placeholderFile ), 0777, true );
file_put_contents( $placeholderFile, '<?php return '. var_export( [ 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ '*' => [], 'mine' => [ 'title' => 'Mine' ] ] ], true ). ';' );
$placeholderHash = md5_file( $placeholderFile );
$bare['./nino/elements/cache'] = [];
check( 'a file of the project that has the name of the type is never read: the type answers as it did, and its element is none of the file',
	count( \Nino\Elements::queryElements( $bare, $placeholderType, [] ) ) === 6 && \Nino\Elements::getElement( $bare, $placeholderType. '/mine' ) === false && count( \Nino\Elements::getElementModel( $bare, $placeholderType ) ) === count( \Nino\Elements::PLACEHOLDERS[$placeholderType]['model'] ) );

ninoWarnings();
$writes = [
	\Nino\Elements::insertElement( $bare, $placeholderType. '/seven', [ 'title' => 'Seven' ] ),
	\Nino\Elements::updateElement( $bare, $placeholderType. '/one', [ 'title' => 'Changed' ] ),
	\Nino\Elements::updateElement( $bare, $placeholderType. '/one', [ 'title' => 'Changed' ], 'de_DE' ),
	\Nino\Elements::deleteElement( $bare, $placeholderType. '/one' ),
	\Nino\Elements::insertElementType( $bare, $placeholderType, [ 'title' => [ 'type' => 'string' ] ] ),
];
$writeWarnings = ninoWarnings();
check( 'no way of writing knows the type: an element is neither inserted, updated nor deleted, the type is not inserted, each said once in the log',
	$writes === [ false, false, false, false, false ] && count( $writeWarnings ) === 5 && md5_file( $placeholderFile ) === $placeholderHash );
check( '...nor does the seed of a feature: it refuses the name and writes nothing', is_string( \Nino\Elements::seed( $bare, $placeholderType, [ 'model' => [ 'title' => [ 'type' => 'string' ] ] ], [ 'en_US' ] ) ) && md5_file( $placeholderFile ) === $placeholderHash && count( \Nino\Elements::queryElements( $bare, $placeholderType, [] ) ) === 6 );
check( '...and what it holds is what it held', $placeholderTitles( \Nino\Modules\Elements::queryLoop( $bare, [ $placeholderType, 'sort' => 'title' ], true ) ) === $byTitle );

unlink( $placeholderFile );
check( 'it is no type of the project: the types the workbench lists are the files of the project, and the type is among none of them',
	in_array( trim( $placeholderType, '/' ), \Nino\Modules\Elements\Admin::types( $bare ), true ) === false && \Nino\Modules\Elements\Admin::types( $bare ) === [] && \Nino\Modules\Elements\Admin::types( $appData ) !== []
	&& in_array( trim( $placeholderType, '/' ), \Nino\Modules\Elements\Admin::types( $appData ), true ) === false );
$validTypeName = new ReflectionMethod( \Nino\Modules\Elements\Types::class, 'isValidTypeUri' );
check( '...and no project can have one of its name: the workbench takes no type with it, its name is none of the form of a type of a project',
	$validTypeName->invoke( null, trim( $placeholderType, '/' ) ) === false && $validTypeName->invoke( null, 'services' ) === true );

\Nino\Filesystem::removeDir( $bareDir );

// A type file that is there and returns no array answers as a type file that is not there: false, and the log says so once
$typeForms = [
	'missing'	=> null,
	'integer'	=> '<?php return 5;',
	'string'	=> '<?php return "text";',
	'null'		=> '<?php return null;',
	'true'		=> '<?php return true;',
	'object'	=> '<?php return new stdClass;',
	'no return'	=> '<?php $x = 1;',
	'syntax error'	=> '<?php return [ \'model\' => [], \'*\' => [ \'a\' => [ \'title\' => \'A\' ] ] ;',
];
foreach( $typeForms as $form => $code ) {
	$formApp	= ninoSandbox( 'elements-typeform' );
	$formFile	= \Nino\Filesystem::path( $formApp, '/elements/formtype.php' );
	if( $code !== null ) {
		@mkdir( dirname( $formFile ), 0777, true );
		file_put_contents( $formFile, $code );
	}
	ninoWarnings();
	try {
		$formAnswers = [ \Nino\Elements::queryElements( $formApp, '/formtype', [] ), \Nino\Elements::getElement( $formApp, '/formtype/a', 'en_US' ) ];
	} catch( \Throwable $e ) {
		$formAnswers = [ get_class( $e ) ];
	}
	check( 'a type file that is '. $form. ' answers false to a query and a read, each with one entry in the log', $formAnswers === [ false, false ] && count( ninoWarnings() ) === 2 );
}

// ...and every writer answers it as it answers one that returns no array: a type that does not exist, the file as it was, no lock left, nothing thrown.
// A file that does not parse throws a ParseError where it is included, which a writer let through
foreach( [ 'a syntax error' => '<?php return [ \'model\' => [ \'title\' => [ \'type\' => \'string\' ] ] ;', 'no array' => '<?php return 5;' ] as $form => $code ) {

	$formApp	= ninoSandbox( 'elements-typeform' );
	$formFile	= \Nino\Filesystem::path( $formApp, '/elements/formtype.php' );
	@mkdir( dirname( $formFile ), 0777, true );
	file_put_contents( $formFile, $code );
	ninoWarnings();

	$formWrites = [];
	foreach( [
		'insertElement'			=> static fn(): mixed => \Nino\Elements::insertElement( $formApp, '/formtype/b', [ 'title' => 'B' ], 'en_US' ),
		'updateElement'			=> static fn(): mixed => \Nino\Elements::updateElement( $formApp, '/formtype/a', [ 'title' => 'U' ], 'en_US' ),
		'deleteElement'			=> static fn(): mixed => \Nino\Elements::deleteElement( $formApp, '/formtype/a', '*' ),
		'insertElementType'	=> static fn(): mixed => \Nino\Elements::insertElementType( $formApp, '/formtype', [ 'title' => [ 'type' => 'string' ] ] ),
	] as $writer => $call ) {
		try {
			$formWrites[$writer] = $call();
		} catch( \Throwable $e ) {
			$formWrites[$writer] = get_class( $e );
		}
	}
	check( 'every writer answers a type file with '. $form. ' false, and throws nothing', array_values( $formWrites ) === [ false, false, false, false ] );
	check( '...the file is as it was and no lock is held on it', (string) file_get_contents( $formFile ) === $code && \Nino\Filesystem::isLocked( $formApp, '/elements/formtype.php' ) === false );
	try {
		$formSeed = \Nino\Elements::seed( $formApp, '/formtype', [ 'model' => [ 'title' => [ 'type' => 'string' ] ], '*' => [ 'z' => [ 'title' => 'Z' ] ] ], [ 'en_US' ] );
	} catch( \Throwable $e ) {
		$formSeed = get_class( $e );
	}
	check( 'the seed of a unit leaves it to be repaired: true, the file as it was, nothing thrown', $formSeed === true && (string) file_get_contents( $formFile ) === $code );

	// The readers and the functions of the panel answer it as a type that is not there, and say so in the log: none throws, the model is none
	$goodPicture = 'elements/goodtype/g.10x10.png';
	\Nino\Elements::insertElementType( $formApp, '/goodtype', [ 'title' => [ 'type' => 'string' ], 'pic' => [ 'type' => 'image', 'width' => 10, 'height' => 10 ] ] );
	\Nino\Elements::insertElement( $formApp, '/goodtype/g', [ 'title' => 'G', 'pic' => $goodPicture ], 'en_US' );
	\Nino\Filesystem::putFileContent( $formApp, '/images/'. $goodPicture, 'bytes' );
	$formThrown = [];
	foreach( [
		'typeData'					=> static fn(): mixed => \Nino\Elements::typeData( $formApp, 'formtype' ) === [],
		'typeTitle'					=> static fn(): mixed => \Nino\Elements::typeTitle( $formApp, 'formtype' ) === 'formtype',
		'rights'						=> static fn(): mixed => is_array( \Nino\Elements::rights( $formApp, 'formtype' ) ),
		'readTypes'					=> static fn(): mixed => ( \Nino\Elements::readTypes( $formApp )['ok'] ?? false ) === true,
		'readList'					=> static fn(): mixed => is_array( \Nino\Elements::readList( $formApp, 'formtype' ) ),
		'read'							=> static fn(): mixed => \Nino\Elements::read( $formApp, 'formtype', 'a' )['ok'] === false,
		'save'							=> static fn(): mixed => \Nino\Elements::save( $formApp, 'formtype', 'a', 'en_US', [ 'title' => 'S' ] )['ok'] === false,
		'save as an insert'	=> static fn(): mixed => \Nino\Elements::save( $formApp, 'formtype', 'b', 'en_US', [ 'title' => 'S' ], [ 'new' => true ] )['ok'] === false,
		'remove'						=> static fn(): mixed => \Nino\Elements::remove( $formApp, 'formtype', 'a' )['ok'] === false,
		'imageFilenames'		=> static fn(): mixed => \Nino\Elements::imageFilenames( $formApp, 'formtype', '/a' ) === [],
		'removable'					=> static fn(): mixed => \Nino\Elements::removable( $formApp, 'goodtype', $goodPicture ) === false,
	] as $reader => $call ) {
		try {
			$formThrown[$reader] = $call();
		} catch( \Throwable $e ) {
			$formThrown[$reader] = get_class( $e );
		}
	}
	check( 'every reader and function of the panel answers a type file with '. $form. ' as a type that is not there, and none throws', array_keys( array_filter( $formThrown, static fn( mixed $answer ): bool => $answer !== true ) ) === [] );

	// What a type file that cannot be read may name is not known: the picture of a good type stays where it is, as it does while the file is
	// unreadable, whatever the file names. The picture is the good type's own upload and no element of a readable type names it
	try {
		$removed = \Nino\Elements::remove( $formApp, 'goodtype', 'g' );
	} catch( \Throwable $e ) {
		$removed = get_class( $e );
	}
	check( 'removing an element of a good type while a type file with '. $form. ' cannot be read: ok, the element is gone and its picture stays', is_array( $removed ) === true && $removed['ok'] === true && \Nino\Elements::getElement( $formApp, '/goodtype/g', 'en_US' ) === false && \Nino\Filesystem::fileExists( $formApp, '/images/'. $goodPicture ) === true );
	unlink( $formFile );
	check( '...and once the file is repaired - here gone - the picture is the type\'s to remove', \Nino\Elements::removable( $formApp, 'goodtype', $goodPicture ) === true );
	ninoWarnings();
}



echo "\n";

// --- Cleanup ------------------------------------------------------------

ninoDone( $appData );
