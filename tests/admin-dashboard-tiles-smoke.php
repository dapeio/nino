<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-dashboard-tiles-smoke.php	Dependency-free smoke test for the rich tile a panel's summary() may answer
 *											(\Nino\Modules\Dashboard\Admin::tile() and answerTiles()): the shape the
 *											Dashboard keeps, its limits, the fields that may be a fill key, the warnings,
 *											and what dashboard/summary sends for the plain and for the rich answer.
 *											Runs against an isolated sandbox directory.
 *
 *	Usage: php tests/admin-dashboard-tiles-smoke.php
 */

require __DIR__. '/harness.php';

use Nino\Modules\Dashboard\Admin as Dashboard;

/** A panel that answers the plain tile { value, label } */
class TilesSmokePlainPanel {
	public static function actions(): array { return [ 'tilesplain/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesplain', 'Plain panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return [ 'value' => 7, 'label' => '/_admin/nav/dashboard' ]; }
}

/** A panel that answers a plain tile without a label: the label of the panel stands in */
class TilesSmokeBarePanel {
	public static function actions(): array { return [ 'tilesbare/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesbare', 'Bare panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return []; }
}

/** A panel that answers only tiles */
class TilesSmokeRichPanel {
	public static function actions(): array { return [ 'tilesrich/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesrich', 'Rich panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [
			[ 'key' => 'first', 'label' => 'First', 'count' => 12, 'kind' => 'todo', 'rows' => [ [ 'label' => '/looks/like/a/key', 'address' => '#tilesrich' ] ] ],
			[ 'key' => 'second', 'label' => 'Second' ],
		] ];
	}
}

/** A panel whose only tile has no count */
class TilesSmokeCountlessPanel {
	public static function actions(): array { return [ 'tilescountless/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilescountless', 'Countless panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return [ 'tiles' => [ [ 'key' => 'only', 'label' => 'Only' ] ] ]; }
}

/** A panel that answers a label and tiles: the plain form is what is sent */
class TilesSmokeBothPanel {
	public static function actions(): array { return [ 'tilesboth/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesboth', 'Both panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return [ 'label' => 'Both', 'tiles' => [ [ 'key' => 'rich', 'label' => 'Rich', 'count' => 3 ] ] ]; }
}

/** The module that brings them */
class TilesSmokeModule {
	public static function adminPanels( array &$appData ): array { return [ 'TilesSmokePlainPanel', 'TilesSmokeBarePanel', 'TilesSmokeRichPanel', 'TilesSmokeCountlessPanel', 'TilesSmokeBothPanel' ]; }
}

/** The tile of $raw, and the warnings it raised */
function tileOf( array $raw ): array {

	ninoWarnings();
	$tile = Dashboard::tile( $raw, 'probe' );

	return [ $tile, ninoWarnings() ];
}

$appData = ninoSandbox( 'admin-dashboard-tiles' );
$appData['/nino/dir']								= '';
$appData['/nino/install/completed']	= true;

echo "Dashboard::tile - the key and the label\n";

[ $tile, $warnings ] = tileOf( [ 'key' => 'a-1', 'label' => 'Title' ] );
check( 'a tile with a slug for a key and a label is kept, with every field of the canonical shape', $tile !== null && $warnings === []
	&& array_keys( $tile ) === [ 'key', 'label', 'count', 'kind', 'action', 'more', 'figures', 'rows', 'series', 'options', 'perm' ] );
check( '...with no count, no action, no more, no list and no perm', $tile['count'] === null && $tile['action'] === null && $tile['more'] === null
	&& $tile['figures'] === [] && $tile['rows'] === [] && $tile['series'] === [] && $tile['options'] === [] && $tile['perm'] === '' );

foreach( [ 'upper case' => 'Key', 'a digit first' => '1key', 'a space' => 'a b', 'an underscore' => 'a_b', 'a line feed behind it' => "key\n", 'empty' => '', 'a hyphen first' => '-a' ] as $kind => $key ) {
	[ $tile, $warnings ] = tileOf( [ 'key' => $key, 'label' => 'Title' ] );
	check( 'a key with '. $kind. ' leaves the tile out, named in a warning with the source', $tile === null && count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard tiles' ) && str_contains( $warnings[0], 'probe' ) );
}

[ $tile, $warnings ] = tileOf( [ 'label' => 'Title' ] );
check( 'a tile without a key is left out, named in a warning', $tile === null && count( $warnings ) === 1 );
[ $tile, $warnings ] = tileOf( [ 'key' => [ 'a' ], 'label' => 'Title' ] );
check( 'a key that is no string is left out', $tile === null && count( $warnings ) === 1 );

foreach( [ 'no label' => [], 'a number for a label' => [ 'label' => 5 ], 'an empty label' => [ 'label' => '' ], 'an array for a label' => [ 'label' => [ 'x' ] ] ] as $kind => $extra ) {
	[ $tile, $warnings ] = tileOf( [ 'key' => 'k' ] + $extra );
	check( 'a tile with '. $kind. ' is left out, named in a warning with its key', $tile === null && count( $warnings ) === 1 && str_contains( $warnings[0], "'k'" ) );
}

[ $tile ] = tileOf( [ 'key' => 'k', 'label' => str_repeat( 'ä', Dashboard::LABEL + 20 ), 'unknown' => 'x', 'extra' => [ 1 ] ] );
check( 'a label is cut at a character: as many characters as the limit, valid UTF-8', $tile !== null && mb_strlen( $tile['label'] ) === Dashboard::LABEL && mb_check_encoding( $tile['label'], 'UTF-8' ) === true );
check( 'a field that the contract does not name is dropped', array_key_exists( 'unknown', $tile ) === false && array_key_exists( 'extra', $tile ) === false );

[ $tile, $warnings ] = tileOf( [ 'key' => 'k', 'label' => "bad \xC3\x28 bytes" ] );
check( 'a label that is no valid UTF-8 is no label', $tile === null && count( $warnings ) === 1 );

echo "\nDashboard::tile - count and kind\n";

foreach( [ 'an int' => [ 5, '5' ], 'zero' => [ 0, '0' ], 'a float' => [ 1.5, '1.5' ], 'a string' => [ '12 new', '12 new' ] ] as $kind => [ $given, $text ] ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'count' => $given ] );
	check( 'a count that is '. $kind. ' is text', $tile !== null && $tile['count'] === $text );
}
foreach( [ 'a bool' => true, 'null' => null, 'an array' => [ 1 ], 'an empty string' => '', 'not a number' => NAN, 'infinite' => INF ] as $kind => $given ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'count' => $given ] );
	check( 'a count that is '. $kind. ' is dropped', $tile !== null && $tile['count'] === null );
}
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'count' => str_repeat( '9', Dashboard::VALUE + 10 ) ] );
check( 'a count is cut at the limit of a value', $tile !== null && strlen( (string) $tile['count'] ) === Dashboard::VALUE );

foreach( [ 'todo' => 'todo', 'stock' => 'stock', 'nothing' => null, 'another word' => 'urgent', 'a different case' => 'TODO', 'an array' => [ 'todo' ] ] as $kind => $given ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T' ] + ( $given === null ? [] : [ 'kind' => $given ] ) );
	check( 'the kind given as '. $kind. ' is '. ( $given === 'todo' ? 'todo' : 'stock' ), $tile !== null && $tile['kind'] === ( $given === 'todo' ? 'todo' : 'stock' ) );
}

echo "\nDashboard::tile - action, more and addresses\n";

[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'action' => [ 'label' => '/_admin/x/new', 'address' => '#posts/new', 'more' => 1 ], 'more' => [ 'label' => 'All', 'address' => '#posts' ] ] );
check( 'action and more are { label, address } and keep a label that is a fill key as it is', $tile['action'] === [ 'label' => '/_admin/x/new', 'address' => '#posts/new' ] && $tile['more'] === [ 'label' => 'All', 'address' => '#posts' ] );

foreach( [ 'an address that does not start with #' => [ 'label' => 'A', 'address' => 'posts' ], 'a url' => [ 'label' => 'A', 'address' => 'https://example.com/#x' ], 'a script' => [ 'label' => 'A', 'address' => 'javascript:alert(1)' ],
	'no address' => [ 'label' => 'A' ], 'an address that is no string' => [ 'label' => 'A', 'address' => [ '#a' ] ], 'no label' => [ 'address' => '#a' ] ] as $kind => $link ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'action' => $link, 'more' => $link ] );
	check( 'action and more with '. $kind. ' are dropped whole', $tile !== null && $tile['action'] === null && $tile['more'] === null );
}

echo "\nDashboard::tile - figures\n";

$figures = [];
for( $number = 1; $number <= Dashboard::FIGURES + 3; $number++ )
	$figures[] = [ 'value' => $number, 'label' => 'F'. $number ];
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'figures' => $figures ] );
check( 'figures are cut to the limit, in order, each value as text', $tile !== null && count( $tile['figures'] ) === Dashboard::FIGURES && $tile['figures'][0] === [ 'value' => '1', 'label' => 'F1' ] );

[ $tile, $warnings ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'figures' => [ [ 'value' => 1 ], [ 'label' => 'L' ], [ 'value' => [ 1 ], 'label' => 'L' ], 'text', [ 'value' => '4', 'label' => '/a/fill/key/x' ] ] ] );
check( 'a figure without a value or without a label, or of a wrong type, is dropped and the others stay, with no warning', $tile !== null && $tile['figures'] === [ [ 'value' => '4', 'label' => '/a/fill/key/x' ] ] && $warnings === [] );

echo "\nDashboard::tile - rows\n";

$rows = [];
for( $number = 1; $number <= Dashboard::ROWS + 4; $number++ )
	$rows[] = [ 'label' => 'R'. $number ];
[ $tile, $warnings ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'rows' => $rows ] );
check( 'rows are cut to the limit, in order, and the cut is quiet', $tile !== null && count( $tile['rows'] ) === Dashboard::ROWS && $tile['rows'][Dashboard::ROWS - 1]['label'] === 'R'. Dashboard::ROWS && $warnings === [] );
check( 'a row has every field, the missing ones empty', $tile['rows'][0] === [ 'label' => 'R1', 'hint' => '', 'tail' => '', 'mark' => '', 'address' => '' ] );

[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'rows' => [
	[ 'label' => str_repeat( 'x', Dashboard::ROW_LABEL + 9 ), 'hint' => str_repeat( 'ö', Dashboard::HINT + 9 ), 'tail' => str_repeat( 'x', Dashboard::TAIL + 9 ), 'mark' => str_repeat( 'x', Dashboard::MARK + 9 ), 'address' => '#a' ],
	[ 'hint' => 'no label' ], [ 'label' => 4 ], [ 'label' => '' ], 'text',
	[ 'label' => 'L', 'hint' => 5, 'tail' => [ 'x' ], 'mark' => true, 'address' => 'nope', 'unknown' => 1 ],
] ] );
check( 'a row text is cut at its own limit: label, hint, tail and mark', $tile !== null && mb_strlen( $tile['rows'][0]['label'] ) === Dashboard::ROW_LABEL && mb_strlen( $tile['rows'][0]['hint'] ) === Dashboard::HINT
	&& mb_strlen( $tile['rows'][0]['tail'] ) === Dashboard::TAIL && mb_strlen( $tile['rows'][0]['mark'] ) === Dashboard::MARK && $tile['rows'][0]['address'] === '#a' );
check( 'a row without a label, or with a label that is no string, is dropped; the others stay', $tile !== null && count( $tile['rows'] ) === 2 && $tile['rows'][1]['label'] === 'L' );
check( 'the optional fields of a row that are no strings are dropped, a number is not cast, an address without # is dropped', $tile['rows'][1] === [ 'label' => 'L', 'hint' => '', 'tail' => '', 'mark' => '', 'address' => '' ] );

echo "\nDashboard::tile - text and key are told apart by the field\n";

// The tile, the action, the more and a figure keep a fill key as the string it is, for the script to resolve; the contract does not
// let anything else be one, and the answer never rewrites a string: a title that starts with / is a row, and the script sets a row as text
$slashed = '/looks/like/a/key';
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => $slashed, 'count' => '/x', 'action' => [ 'label' => $slashed, 'address' => '#a' ], 'more' => [ 'label' => $slashed, 'address' => '#a' ],
	'figures' => [ [ 'value' => $slashed, 'label' => $slashed ] ], 'rows' => [ [ 'label' => $slashed, 'hint' => $slashed, 'tail' => $slashed, 'mark' => $slashed ] ] ] );
check( 'the labels of the tile, the action, the more and a figure are kept as given', $tile['label'] === $slashed && $tile['action']['label'] === $slashed && $tile['more']['label'] === $slashed && $tile['figures'][0]['label'] === $slashed );
check( 'a count, a value and every field of a row are kept as given too: literal text', $tile['count'] === '/x' && $tile['figures'][0]['value'] === $slashed
	&& $tile['rows'][0] === [ 'label' => $slashed, 'hint' => $slashed, 'tail' => $slashed, 'mark' => $slashed, 'address' => '' ] );
check( 'an address is never a fill key: a row address with a slash first is dropped', ( Dashboard::tile( [ 'key' => 'k', 'label' => 'T', 'rows' => [ [ 'label' => 'R', 'address' => '/x/y/z/w' ] ] ], 'probe' )['rows'][0]['address'] ?? 'kept' ) === '' );

echo "\nDashboard::tile - series\n";

[ $tile, $warnings ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'series' => [ 1, 2.5, 0, -3 ] ] );
check( 'a series of numbers is kept as numbers, in order', $tile !== null && $tile['series'] === [ 1, 2.5, 0, -3 ] && $warnings === [] );
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'series' => array_fill( 0, Dashboard::SERIES + 10, 1 ) ] );
check( 'a series is cut to the limit', $tile !== null && count( $tile['series'] ) === Dashboard::SERIES );
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'series' => [ 'a' => 4, 'b' => 5 ] ] );
check( 'a series is a list: the keys it came with are gone', $tile !== null && $tile['series'] === [ 4, 5 ] );
foreach( [ 'a string' => [ 1, '2', 3 ], 'a numeric string' => [ '5' ], 'a bool' => [ 1, true ], 'null' => [ 1, null ], 'an array' => [ [ 1 ] ], 'not a number' => [ 1, NAN ], 'infinite' => [ INF ] ] as $kind => $series ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'series' => $series ] );
	check( 'a series with '. $kind. ' in it is dropped whole', $tile !== null && $tile['series'] === [] );
}
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'series' => array_merge( array_fill( 0, Dashboard::SERIES, 1 ), [ 'x' ] ) ] );
check( 'what lies beyond the limit is cut before it is read', $tile !== null && count( $tile['series'] ) === Dashboard::SERIES );

echo "\nDashboard::tile - options and perm\n";

[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'perm' => '/_admin/posts/view', 'options' => [
	'names'		=> [ 'label' => 'Names', 'kind' => 'bool', 'default' => true, 'min' => 1, 'max' => 2 ],
	'rows'		=> [ 'label' => 'Rows', 'kind' => 'int', 'default' => 5, 'min' => 1, 'max' => 10, 'other' => 1 ],
	'open'		=> [ 'label' => 'Open', 'kind' => 'int', 'default' => 0 ],
	'top'			=> [ 'label' => 'Top', 'kind' => 'int', 'default' => 3, 'max' => 3 ],
] ] );
check( 'the perm is kept as a string', $tile['perm'] === '/_admin/posts/view' );
check( 'a bool option has kind and default and no min or max; an int has min and max only where it names them; the order is kept', $tile['options'] === [
	'names'	=> [ 'label' => 'Names', 'kind' => 'bool', 'default' => true ],
	'rows'	=> [ 'label' => 'Rows', 'kind' => 'int', 'default' => 5, 'min' => 1, 'max' => 10 ],
	'open'	=> [ 'label' => 'Open', 'kind' => 'int', 'default' => 0 ],
	'top'		=> [ 'label' => 'Top', 'kind' => 'int', 'default' => 3, 'max' => 3 ],
] );

foreach( [
	'a default under min'				=> [ 'label' => 'O', 'kind' => 'int', 'default' => 0, 'min' => 1, 'max' => 5 ],
	'a default over max'				=> [ 'label' => 'O', 'kind' => 'int', 'default' => 9, 'min' => 1, 'max' => 5 ],
	'a min above the max'				=> [ 'label' => 'O', 'kind' => 'int', 'default' => 3, 'min' => 5, 'max' => 1 ],
	'a min that is no int'			=> [ 'label' => 'O', 'kind' => 'int', 'default' => 3, 'min' => '1' ],
	'a float default'						=> [ 'label' => 'O', 'kind' => 'int', 'default' => 3.0 ],
	'a bool default for an int'	=> [ 'label' => 'O', 'kind' => 'int', 'default' => true ],
	'an int default for a bool'	=> [ 'label' => 'O', 'kind' => 'bool', 'default' => 1 ],
	'no default'								=> [ 'label' => 'O', 'kind' => 'bool' ],
	'another kind'							=> [ 'label' => 'O', 'kind' => 'string', 'default' => 3 ],
	'no kind'										=> [ 'label' => 'O', 'default' => 3 ],
	'no label'									=> [ 'kind' => 'bool', 'default' => true ],
] as $kind => $option ) {
	[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'options' => [ 'good' => [ 'label' => 'G', 'kind' => 'bool', 'default' => false ], 'bad' => $option ] ] );
	check( 'an option with '. $kind. ' is dropped, the others stay', $tile !== null && array_keys( $tile['options'] ) === [ 'good' ] );
}
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'options' => [ 'Not-A-Slug' => [ 'label' => 'O', 'kind' => 'bool', 'default' => true ], 3 => [ 'label' => 'O', 'kind' => 'bool', 'default' => true ] ] ] );
check( 'an option whose name is no slug is dropped', $tile !== null && $tile['options'] === [] );
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'perm' => 5 ] );
check( 'a perm that is a number is dropped: nothing but a string is a permission', $tile !== null && $tile['perm'] === '' );

echo "\nDashboard::answerTiles\n";

ninoWarnings();
$tiles = Dashboard::answerTiles( [ 'value' => 4, 'label' => 'Things' ], 'p' );
check( 'the plain answer is one tile: key summary, the label, the value as the count, kind stock', count( $tiles ) === 1 && $tiles[0]['key'] === 'summary' && $tiles[0]['label'] === 'Things' && $tiles[0]['count'] === '4' && $tiles[0]['kind'] === 'stock' && ninoWarnings() === [] );
$tiles = Dashboard::answerTiles( [ 'value' => '9' ], 'p' );
check( 'a plain answer without a label has no tile to offer, named in a warning', $tiles === [] && count( ninoWarnings() ) === 1 );
check( 'an answer that holds neither the plain form nor tiles offers none, with no warning', Dashboard::answerTiles( [], 'p' ) === [] && Dashboard::answerTiles( [ 'other' => 1 ], 'p' ) === [] && ninoWarnings() === [] );

$tiles = Dashboard::answerTiles( [ 'value' => 4, 'label' => 'Things', 'tiles' => [ [ 'key' => 'a', 'label' => 'A' ] ] ], 'p' );
check( 'an answer that holds tiles offers those and not the plain form', count( $tiles ) === 1 && $tiles[0]['key'] === 'a' );
$tiles = Dashboard::answerTiles( [ 'value' => 4, 'label' => 'Things', 'tiles' => [] ], 'p' );
check( '...also where the list is empty', $tiles === [] );
$tiles = Dashboard::answerTiles( [ 'value' => 4, 'label' => 'Things', 'tiles' => 'x' ], 'p' );
$warnings = ninoWarnings();
check( 'tiles that are no list are named in a warning and the plain form is what is offered', count( $tiles ) === 1 && $tiles[0]['key'] === 'summary' && count( $warnings ) === 1 );

$tiles = Dashboard::answerTiles( [ 'tiles' => [ [ 'key' => 'b', 'label' => 'B' ], [ 'key' => 'a', 'label' => 'A' ], [ 'key' => 'c', 'label' => 'C' ] ] ], 'p' );
check( 'tiles come in the order the answer has them, as a list', array_keys( $tiles ) === [ 0, 1, 2 ] && array_column( $tiles, 'key' ) === [ 'b', 'a', 'c' ] );
$tiles = Dashboard::answerTiles( [ 'tiles' => [ 'x' => [ 'key' => 'b', 'label' => 'B' ], 'y' => [ 'key' => 'a', 'label' => 'A' ] ] ], 'p' );
check( '...whatever the keys of the list were', array_keys( $tiles ) === [ 0, 1 ] && array_column( $tiles, 'key' ) === [ 'b', 'a' ] );

ninoWarnings();
$tiles = Dashboard::answerTiles( [ 'tiles' => [ [ 'key' => 'a', 'label' => 'First' ], [ 'key' => 'b', 'label' => 'B' ], [ 'key' => 'a', 'label' => 'Second' ] ] ], 'p' );
$warnings = ninoWarnings();
check( 'a key taken twice: the first stays, the second is named in one warning', array_column( $tiles, 'label' ) === [ 'First', 'B' ] && count( $warnings ) === 1 && str_contains( $warnings[0], "'a'" ) && str_contains( $warnings[0], 'p' ) );

$tiles = Dashboard::answerTiles( [ 'tiles' => [ [ 'key' => 'Bad', 'label' => 'X' ], [ 'key' => 'ok', 'label' => 'Y' ], [ 'key' => 'nolabel' ], 'text', 5 ] ], 'p' );
$warnings = ninoWarnings();
check( 'a tile without a valid key or label, or that is no array, is left out with a warning each; the others stay', array_column( $tiles, 'key' ) === [ 'ok' ] && count( $warnings ) === 4
	&& array_reduce( $warnings, static fn( bool $all, string $line ): bool => $all && str_starts_with( $line, 'Dashboard tiles' ) && str_contains( $line, 'p' ), true ) );

$many = [];
for( $number = 1; $number <= Dashboard::PER_SOURCE + 3; $number++ )
	$many[] = [ 'key' => 't'. $number, 'label' => 'T'. $number ];
$tiles = Dashboard::answerTiles( [ 'tiles' => $many ], 'p' );
$warnings = ninoWarnings();
check( 'a source offers at most the limit of tiles; the rest is cut with one warning', count( $tiles ) === Dashboard::PER_SOURCE && end( $tiles )['key'] === 't'. Dashboard::PER_SOURCE && count( $warnings ) === 1 );
$tiles = Dashboard::answerTiles( [ 'tiles' => array_slice( $many, 0, Dashboard::PER_SOURCE ) ], 'p' );
check( '...and exactly the limit is no cause for a warning', count( $tiles ) === Dashboard::PER_SOURCE && ninoWarnings() === [] );

echo "\ndashboard/summary - the plain answer is sent as it always was, the rich one as its first tile\n";

ninoUser( $appData, 'tiles@example.com' );
$withPanels = $appData;
$withPanels['/nino/modules'] = [ 'TilesSmokeModule' ];

[ $status, $body ] = ninoCall( $withPanels, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
$tiles = array_values( array_filter( $body['tiles'] ?? [], static fn( array $tile ): bool => str_starts_with( $tile['panel'], 'tiles' ) ) );
check( 'dashboard/summary answers 200', $status === 200 );

// Byte pin of the plain form: the wire bytes of the tiles of the two panels that answer the plain form, written out by hand
$plain = array_values( array_filter( $tiles, static fn( array $tile ): bool => in_array( $tile['panel'], [ 'tilesplain', 'tilesbare' ], true ) ) );
check( 'the plain answer is sent as { panel, value as text, label }, in this order of keys; a plain answer without value or label gets the label of the panel and an empty value',
	json_encode( $plain ) === '[{"panel":"tilesplain","value":"7","label":"\/_admin\/nav\/dashboard"},{"panel":"tilesbare","value":"","label":"Bare panel"}]' );

$rich = array_values( array_filter( $tiles, static fn( array $tile ): bool => in_array( $tile['panel'], [ 'tilesrich', 'tilescountless' ], true ) ) );
check( 'a panel that answers only tiles is sent once, as its first tile: { panel, value: its count, label }', json_encode( $rich ) === '[{"panel":"tilesrich","value":"12","label":"First"},{"panel":"tilescountless","value":"","label":"Only"}]' );
$both = array_values( array_filter( $tiles, static fn( array $tile ): bool => $tile['panel'] === 'tilesboth' ) );
check( 'an answer with a label and tiles is sent as the plain form: the label, an empty value', json_encode( $both ) === '[{"panel":"tilesboth","value":"","label":"Both"}]' );
check( 'every tile of the panels has exactly the keys panel, value and label', array_reduce( $tiles, static fn( bool $all, array $tile ): bool => $all && array_keys( $tile ) === [ 'panel', 'value', 'label' ], true ) );

echo "\n";
ninoDone( $appData );
