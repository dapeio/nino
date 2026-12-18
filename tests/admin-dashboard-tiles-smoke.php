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

/** A panel whose first tile has a series */
class TilesSmokeChartPanel {
	public static function actions(): array { return [ 'tileschart/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tileschart', 'Chart panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [ [ 'key' => 'visits', 'label' => 'Visits', 'count' => 120, 'series' => [ 1, 3, 2, 5 ] ], [ 'key' => 'other', 'label' => 'Other', 'series' => [ 9, 9 ] ] ] ];
	}
}

/** A panel that answers both forms, a label with a value and a list of tiles: the tile of the Dashboard is the first of the list */
class TilesSmokeBothPanel {
	public static function actions(): array { return [ 'tilesboth/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesboth', 'Both panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return [ 'label' => 'Both', 'value' => 99, 'tiles' => [ [ 'key' => 'rich', 'label' => 'Rich', 'count' => 3, 'kind' => 'todo' ] ] ]; }
}

/** A panel that answers both forms, its tile with a series */
class TilesSmokeBothChartPanel {
	public static function actions(): array { return [ 'tilesbothchart/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesbothchart', 'Both chart panel' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { return [ 'label' => 'Plain', 'value' => 5, 'tiles' => [ [ 'key' => 'course', 'label' => 'Course', 'count' => 30, 'series' => [ 4, 8 ] ] ] ]; }
}

/** A panel every account may use whose first tile needs a right of its own, then one that does not */
class TilesSmokeSecretPanel {
	public static function actions(): array { return [ 'tilessecret/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilessecret', 'Secret panel', 41 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [
			[ 'key' => 'inner', 'label' => 'SECRET', 'count' => 4242, 'perm' => '/_admin/tilessecret/inner' ],
			[ 'key' => 'open', 'label' => 'Open', 'count' => 7 ],
		] ];
	}
}

/** A panel whose only tile needs a right */
class TilesSmokeSealedPanel {
	public static function actions(): array { return [ 'tilessealed/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilessealed', 'Sealed panel', 42 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [ [ 'key' => 'inner', 'label' => 'SEALED', 'count' => 1, 'perm' => '/_admin/tilessecret/inner' ] ] ];
	}
}

/** The module that brings them */
class TilesSmokeModule {
	public static function adminPanels( array &$appData ): array { return [ 'TilesSmokePlainPanel', 'TilesSmokeBarePanel', 'TilesSmokeRichPanel', 'TilesSmokeCountlessPanel', 'TilesSmokeChartPanel', 'TilesSmokeBothPanel', 'TilesSmokeBothChartPanel', 'TilesSmokeSecretPanel', 'TilesSmokeSealedPanel' ]; }
}

/** A panel with a right of its own, that counts how often its summary() is asked and offers two tiles, one with a perm */
class TilesSmokeGuardedPanel {
	public static int $asked = 0;
	public static function actions(): array { return [ 'tilesguarded/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesguarded', 'Guarded panel', 40 ]; }
	public static function perm(): string { return '/_admin/tilesguarded/view'; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		self::$asked++;
		return [ 'tiles' => [
			[ 'key' => 'open', 'label' => 'Open', 'count' => 1 ],
			[ 'key' => 'inner', 'label' => 'Inner', 'count' => 2, 'perm' => '/_admin/tilesguarded/inner' ],
		] ];
	}
}

/** A panel every account may use, three tiles, a count of the asks, and links to panels that an account may not open */
class TilesSmokeCountedPanel {
	public static int $asked = 0;
	public static function actions(): array { return [ 'tilescounted/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilescounted', 'Counted panel', 30 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		self::$asked++;
		return [ 'tiles' => [
			[ 'key' => 'a', 'label' => 'A', 'count' => 1 ],
			[ 'key' => 'b', 'label' => 'B', 'action' => [ 'label' => 'Go', 'address' => '#tilesguarded' ], 'more' => [ 'label' => 'All', 'address' => '#tilescounted' ],
				'rows' => [ [ 'label' => 'closed', 'address' => '#tilesguarded/x' ], [ 'label' => 'open', 'address' => '#tilescounted/x' ] ] ],
			[ 'key' => 'c', 'label' => 'C' ],
		] ];
	}
}

/** A panel whose tile declares an option, which summary() has no way to be handed */
class TilesSmokeOptionPanel {
	public static function actions(): array { return [ 'tilesoption/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesoption', 'Option panel', 43 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [ [ 'key' => 'opt', 'label' => 'Opt', 'count' => 3, 'options' => [ 'names' => [ 'label' => 'Names', 'kind' => 'bool', 'default' => true ] ] ] ] ];
	}
}

/** A panel whose summary() throws */
class TilesSmokeThrowingPanel {
	public static function actions(): array { return [ 'tilesthrowing/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesthrowing', 'Throwing panel', 35 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array { throw new \RuntimeException( 'boom' ); }
}

/** A tab whose right lies in the area of its panel: an account with the door and no description in the area may use it without holding its perm */
class TilesSmokeDoorTab {
	public static function actions(): array { return [ 'tilesdoortab/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'tilesdoortab', 'Door tab', 50 ]; }
	public static function perm(): string { return '/_admin/tilesdoor/part'; }
	public static function scope(): string { return '/_admin/tilesdoor/'; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
	public static function summary( array &$appData ): ?array {
		return [ 'tiles' => [
			[ 'key' => 'summary', 'label' => 'Door tab', 'count' => 5 ],
			[ 'key' => 'gated', 'label' => 'Gated', 'perm' => '/_admin/tilesdoor/part' ],
		] ];
	}
}

class TilesSmokeDoorHost {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'tilesdoor', 'Door host', 51 ]; }
	public static function perm(): string { return '/_admin/tilesdoor/manage'; }
	public static function tabs(): array { return [ 'TilesSmokeDoorTab' ]; }
}

/** A panel whose summary() ends the request */
class TilesSmokeFailingPanel {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'tilesfailing', 'Failing panel', 36 ]; }
	public static function summary( array &$appData ): ?array { \Nino\Runtime::fail( 'ends the request' ); }
}

class TilesSmokeFailModule {
	public static function adminPanels( array &$appData ): array { return [ 'TilesSmokeFailingPanel' ]; }
}

/** The module that brings the panels the collector is probed with */
class TilesSmokeOfferModule {
	public static function adminPanels( array &$appData ): array { return [ 'TilesSmokePlainPanel', 'TilesSmokeCountedPanel', 'TilesSmokeGuardedPanel', 'TilesSmokeOptionPanel', 'TilesSmokeThrowingPanel', 'TilesSmokeDoorHost' ]; }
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
[ $tile ] = tileOf( [ 'key' => 'k', 'label' => 'T', 'options' => [ 'as-key' => [ 'label' => '/looks/like/a/key', 'kind' => 'bool', 'default' => true ], 'as-text' => [ 'label' => 'A word', 'kind' => 'bool', 'default' => false ] ] ] );
check( 'the label of an option is a word of the feature: a fill key or text, kept as it was given', ( $tile['options']['as-key']['label'] ?? '' ) === '/looks/like/a/key' && ( $tile['options']['as-text']['label'] ?? '' ) === 'A word' );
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
check( 'the plain answer is sent as { panel, value as text, label, kind stock }, in this order of keys; a plain answer without value or label gets the label of the panel and an empty value',
	json_encode( $plain ) === '[{"panel":"tilesplain","value":"7","label":"\/_admin\/nav\/dashboard","kind":"stock"},{"panel":"tilesbare","value":"","label":"Bare panel","kind":"stock"}]' );

$rich = array_values( array_filter( $tiles, static fn( array $tile ): bool => in_array( $tile['panel'], [ 'tilesrich', 'tilescountless' ], true ) ) );
check( 'a panel that answers only tiles is sent once, as its first tile: { panel, value: its count, label, kind }, the kind the tile declares and stock where it declares none', json_encode( $rich ) === '[{"panel":"tilesrich","value":"12","label":"First","kind":"todo"},{"panel":"tilescountless","value":"","label":"Only","kind":"stock"}]' );
$both = array_values( array_filter( $tiles, static fn( array $tile ): bool => $tile['panel'] === 'tilesboth' ) );
check( 'an answer with a label, a value and tiles is sent as its first tile, not as the plain form: the count, the label and the kind of the tile', json_encode( $both ) === '[{"panel":"tilesboth","value":"3","label":"Rich","kind":"todo"}]' );
$bothChart = array_values( array_filter( $tiles, static fn( array $tile ): bool => $tile['panel'] === 'tilesbothchart' ) );
check( '...and the series of that tile goes with it', json_encode( $bothChart ) === '[{"panel":"tilesbothchart","value":"30","label":"Course","kind":"stock","series":[4,8]}]' );
check( 'every tile of the panels has exactly the keys panel, value, label and kind, and a series where it has one', array_reduce( $tiles, static fn( bool $all, array $tile ): bool => $all && in_array( array_keys( $tile ), [ [ 'panel', 'value', 'label', 'kind' ], [ 'panel', 'value', 'label', 'kind', 'series' ] ], true ), true )
	&& in_array( 'tileschart', array_column( $tiles, 'panel' ), true ) );
$chart = array_values( array_filter( $tiles, static fn( array $tile ): bool => $tile['panel'] === 'tileschart' ) );
check( 'a tile with a series is sent with it, after its kind: the numbers as the tile keeps them', json_encode( $chart ) === '[{"panel":"tileschart","value":"120","label":"Visits","kind":"stock","series":[1,3,2,5]}]' );
check( '...and a tile with none carries no series, not an empty one', array_values( array_column( array_filter( $tiles, static fn( array $tile ): bool => array_key_exists( 'series', $tile ) ), 'panel' ) ) === [ 'tileschart', 'tilesbothchart' ] );

// A panel answering only tiles is sent as its first tile the account may see; one with none it may see has no entry
ninoUser( $withPanels, 'holder@example.com', [ '/*' ] );
ninoUser( $withPanels, 'lacking@example.com', [ '/_admin/something/else' ] );
$sentFor = static function( string $mail ) use ( &$withPanels ): array {
	\Nino\Auth::loginUser( $withPanels, $mail, 'correct horse battery staple' );
	[ , $body ] = ninoCall( $withPanels, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
	return array_values( array_filter( $body['tiles'] ?? [], static fn( array $tile ): bool => str_starts_with( $tile['panel'], 'tilessecret' ) || str_starts_with( $tile['panel'], 'tilessealed' ) ) );
};
check( 'an account that holds the right of the first tile is sent that tile', json_encode( $sentFor( 'holder@example.com' ) ) === '[{"panel":"tilessecret","value":"4242","label":"SECRET","kind":"stock"},{"panel":"tilessealed","value":"1","label":"SEALED","kind":"stock"}]' );
check( 'an account that lacks it is sent the first tile it may see, and no entry for a panel whose tiles it may see none of', json_encode( $sentFor( 'lacking@example.com' ) ) === '[{"panel":"tilessecret","value":"7","label":"Open","kind":"stock"}]' );

echo "\nThe collector - the hook, the right before the data, offer() and tiles()\n";

check( 'the callback features answer to is named /nino/admin/dashboard/tiles', Dashboard::TILES === '/nino/admin/dashboard/tiles' );
check( 'one call reads at most 24 names and spends at most a second', Dashboard::ASKED === 24 && Dashboard::BUDGET === 1.0 );

$work = $appData;
$work['/nino/modules'] = [ 'TilesSmokeOfferModule' ];

$password = 'correct horse battery staple';
ninoUser( $work, 'full@example.com', [ '/*' ] );
ninoUser( $work, 'seer@example.com', [ '/_admin/hook/seen', '/_admin/tilesguarded/view' ] );
ninoUser( $work, 'inner@example.com', [ '/_admin/hook/seen', '/_admin/tilesguarded/view', '/_admin/tilesguarded/inner' ] );
ninoUser( $work, 'blind@example.com', [ '/_admin/something/else' ] );
ninoUser( $work, 'door@example.com', [ '/_admin/tilesdoor/manage' ] );

/** Signs in as $mail and answers tiles() for $names (or asked entries) and the warnings it raised */
function tilesAs( array &$work, string $mail, array $asked ): array {

	global $password;
	\Nino\Auth::loginUser( $work, $mail, $password );
	ninoWarnings();
	$answer = Dashboard::tiles( $work, array_map( static fn( mixed $entry ): mixed => is_string( $entry ) === true ? [ 'name' => $entry ] : $entry, $asked ) );

	return [ $answer, ninoWarnings() ];
}

/** Signs in as $mail and answers offer(): the names, in order */
function offerAs( array &$work, string $mail ): array {

	global $password;
	\Nino\Auth::loginUser( $work, $mail, $password );
	ninoWarnings();

	return array_column( Dashboard::offer( $work ), 'name' );
}

$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];

$declare = static function() use ( &$work, &$calls ): void {

	\Nino\Callbacks::removeCallbacks( $work, Dashboard::TILES );
	\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, static function( array &$appData, array $offered ) use ( &$calls ): array {
		return $offered + [
			'hook:seen' => [ 'label' => 'Seen', 'perm' => '/_admin/hook/seen', 'kind' => 'todo', 'ignored' => 1,
				'options' => [ 'rows' => [ 'label' => 'Rows', 'kind' => 'int', 'default' => 3, 'min' => 1, 'max' => 5 ], 'names' => [ 'label' => 'Names', 'kind' => 'bool', 'default' => true ] ],
				'data' => static function( array &$appData, array $options ) use ( &$calls ): array {
					$calls['seen'][] = $options;
					return [ 'count' => 4, 'rows' => [ [ 'label' => 'Row' ] ], 'key' => 'other', 'label' => 'Other', 'kind' => 'stock', 'perm' => '/x', 'options' => [], 'name' => 'x', 'junk' => 1 ];
				} ],
			'hook:secret' => [ 'label' => 'Secret', 'perm' => '/_admin/hook/secret', 'data' => static function( array &$appData, array $options ) use ( &$calls ): array { $calls['secret']++; return [ 'count' => 9 ]; } ],
			'hook:links' => [ 'label' => 'Links', 'perm' => '/_admin/hook/seen', 'data' => static function( array &$appData, array $options ) use ( &$calls ): array {
				$calls['links']++;
				return [ 'action' => [ 'label' => 'Go', 'address' => '#tilesguarded' ], 'more' => [ 'label' => 'All', 'address' => '#tilescounted' ],
					'rows' => [ [ 'label' => 'closed', 'address' => '#tilesguarded/x' ], [ 'label' => 'open', 'address' => '#tilescounted/x' ], [ 'label' => 'unknown', 'address' => '#nopanel' ], [ 'label' => 'none' ] ] ];
			} ],
			'hook:door' => [ 'label' => 'Door', 'perm' => '/_admin/tilesdoor/part', 'data' => static function( array &$appData, array $options ) use ( &$calls ): array { $calls['door']++; return [ 'count' => 1 ]; } ],
			'hook:empty' => [ 'label' => 'Empty', 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): ?array => null ],
		];
	} );
};
$declare();

echo "\nthe right is checked before the data is read\n";

$full = offerAs( $work, 'full@example.com' );
check( 'an account with every right is offered the tiles of the panels, then the tiles of the hook, in the order they were registered', array_slice( $full, -5 ) === [ 'hook:seen', 'hook:secret', 'hook:links', 'hook:door', 'hook:empty' ]
	&& in_array( 'tilescounted:a', $full, true ) === true && in_array( 'tilesguarded:inner', $full, true ) === true );
$panelNames = array_slice( $full, 0, -5 );
$uris = array_keys( \Nino\Admin\Admin::allPanels( $work ) );
$order = array_map( static fn( string $name ): int => (int) array_search( substr( $name, 0, (int) strrpos( $name, ':' ) ), $uris, true ), $panelNames );
$sorted = $order;
sort( $sorted );
check( '...the tiles of the panels in the order of allPanels(), the tiles of one panel in the order it answers them', $order === $sorted && array_search( 'tilescounted:a', $full, true ) < array_search( 'tilescounted:b', $full, true )
	&& array_search( 'tilescounted:b', $full, true ) < array_search( 'tilescounted:c', $full, true ) );

$offer = Dashboard::offer( $work );
check( '...each entry is { name, label, kind, options, perm, replaces } and no more: no data of a tile', array_reduce( $offer, static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options', 'perm', 'replaces' ], true ) );
$permOf = static fn( array $entries ): array => array_column( $entries, 'perm', 'name' );
$permsOffered = $permOf( $offer );
check( '...the perm of a declared tile is the one it declares, the perm of a tile of a panel is its own, else the perm of the panel, and \'\' where neither names one',
	$permsOffered['hook:seen'] === '/_admin/hook/seen' && $permsOffered['hook:secret'] === '/_admin/hook/secret' && $permsOffered['tilesguarded:inner'] === '/_admin/tilesguarded/inner'
	&& $permsOffered['tilesguarded:open'] === TilesSmokeGuardedPanel::perm() && $permsOffered['tilescounted:a'] === '' && $permsOffered['tilescounted:b'] === ''
	&& $permsOffered['tilesdoortab:summary'] === TilesSmokeDoorTab::perm() && $permsOffered['tilesdoortab:gated'] === '/_admin/tilesdoor/part' );
check( '...none of them replaces a tile', array_unique( array_column( $offer, 'replaces' ) ) === [ '' ] );
check( '...the perm of an entry is the right the offer checked: an account that holds it is offered the tile', array_reduce( array_keys( $permsOffered ), static fn( bool $all, string $name ): bool => $all && ( $permsOffered[$name] === '' || \Nino\Admin\Admin::permitted( $work, $permsOffered[$name] ) === true ), true ) );
$seenEntry = array_values( array_filter( $offer, static fn( array $entry ): bool => $entry['name'] === 'hook:seen' ) )[0] ?? [];
check( '...a declared tile has the label, the kind and the options as tile() keeps them', ( $seenEntry['label'] ?? '' ) === 'Seen' && ( $seenEntry['kind'] ?? '' ) === 'todo' && array_keys( $seenEntry['options'] ?? [] ) === [ 'rows', 'names' ] );
check( 'offer() reads no data of a declared tile', $calls['seen'] === [] && $calls['secret'] === 0 && $calls['links'] === 0 );

$seer = offerAs( $work, 'seer@example.com' );
check( 'an account without the right of a tile is not offered it: the right of hook:seen gives hook:seen, hook:links and hook:empty and not hook:secret nor hook:door', array_slice( $seer, -3 ) === [ 'hook:seen', 'hook:links', 'hook:empty' ] && in_array( 'hook:secret', $seer, true ) === false && in_array( 'hook:door', $seer, true ) === false );
check( '...a panel tile that names a perm needs it as well: without it only the tile with no perm of the panel', in_array( 'tilesguarded:open', $seer, true ) === true && in_array( 'tilesguarded:inner', $seer, true ) === false );
check( '...and with it, that tile too', in_array( 'tilesguarded:inner', offerAs( $work, 'inner@example.com' ), true ) === true );
$blind = offerAs( $work, 'blind@example.com' );
check( 'an account with no right of the tiles is offered the tiles of the panels everybody may use, and of nothing else: not a panel it may not use, not a hook tile', in_array( 'tilescounted:a', $blind, true ) === true
	&& array_filter( $blind, static fn( string $name ): bool => str_starts_with( $name, 'hook:' ) || str_starts_with( $name, 'tilesguarded:' ) ) === [] );

[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'hook:seen', 'tilescounted:a' ] );
check( 'tiles() answers name => the tile as tile() keeps it, with its name first, in the order asked, and raises no warning', array_keys( $answer ) === [ 'hook:seen', 'tilescounted:a' ] && $warnings === []
	&& array_keys( $answer['hook:seen'] ) === array_merge( [ 'name' ], [ 'key', 'label', 'count', 'kind', 'action', 'more', 'figures', 'rows', 'series', 'options', 'perm' ] ) );
check( '...the declaration wins for key, label, kind, options and perm; the data gives the count and the rows and nothing it was not asked for', $answer['hook:seen']['key'] === 'seen' && $answer['hook:seen']['label'] === 'Seen' && $answer['hook:seen']['kind'] === 'todo'
	&& $answer['hook:seen']['perm'] === '/_admin/hook/seen' && array_keys( $answer['hook:seen']['options'] ) === [ 'rows', 'names' ] && $answer['hook:seen']['count'] === '4' && count( $answer['hook:seen']['rows'] ) === 1 );
check( '...a panel tile is the tile its summary() offers', $answer['tilescounted:a']['count'] === '1' && $answer['tilescounted:a']['label'] === 'A' );

// summary() takes no options, so the options a panel's tile declares can never reach it: they are not offered and not read
$optionTile = array_values( array_filter( Dashboard::offer( $work ), static fn( array $entry ): bool => $entry['name'] === 'tilesoption:opt' ) );
check( 'a panel tile is offered with no options, whatever its summary() declares', count( $optionTile ) === 1 && $optionTile[0]['options'] === [] );
[ $answer ] = tilesAs( $work, 'full@example.com', [ [ 'name' => 'tilesoption:opt', 'options' => [ 'names' => false ] ] ] );
check( '...and tiles() answers it with no options, the ones asked ignored', array_keys( $answer ) === [ 'tilesoption:opt' ] && $answer['tilesoption:opt']['options'] === [] && $answer['tilesoption:opt']['count'] === '3' );
check( '...answerTiles() keeps what the answer declares: the collector leaves them out', count( Dashboard::answerTiles( TilesSmokeOptionPanel::summary( $work ), 'tilesoption' )[0]['options'] ) === 1 );

$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];
$asked = [ 'hook:seen', 'hook:secret', 'hook:links', 'hook:door', 'hook:empty', 'tilesguarded:inner', 'tilesguarded:open' ];
[ $answer, $warnings ] = tilesAs( $work, 'seer@example.com', $asked );
check( 'an account answers only the tiles it may see: hook:seen and hook:links, the open tile of the panel it may use, and not hook:secret, hook:door nor the inner tile', array_keys( $answer ) === [ 'hook:seen', 'hook:links', 'tilesguarded:open' ] && $warnings === [] );
check( '...the data of a tile it may not see is never called, the data of the others once each; nothing to show (null) is no tile and no warning', $calls['secret'] === 0 && $calls['door'] === 0 && $calls['links'] === 1 && count( $calls['seen'] ) === 1 );

$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];
[ $answer ] = tilesAs( $work, 'blind@example.com', $asked );
check( 'an account without any right of them is answered nothing of them and no data is called', array_diff_key( $answer, [ 'tilescounted:a' => 1 ] ) === [] && $calls === [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ] );

echo "\nthe right is the one the workbench checks\n";

// The account holds the door of the area and nothing more: the Door tab opens for it (mayUse()) although it does not hold the perm of the tab
\Nino\Auth::loginUser( $work, 'door@example.com', $password );
check( 'the account with the door only does not hold the perm of the tab and does hold the door', \Nino\Auth::checkPermission( $work, '/_admin/tilesdoor/part' ) === false && \Nino\Auth::checkPermission( $work, '/_admin/tilesdoor/manage' ) === true );
$calls['door'] = 0;
[ $answer ] = tilesAs( $work, 'door@example.com', [ 'hook:door', 'tilesdoortab:summary' ] );
check( 'a tile whose perm is the perm of a screen is asked as that screen is: the door opens it where checkPermission() alone would refuse', array_keys( $answer ) === [ 'hook:door', 'tilesdoortab:summary' ] && $calls['door'] === 1 );
check( '...and offer() has both', array_intersect( [ 'hook:door', 'tilesdoortab:summary' ], offerAs( $work, 'door@example.com' ) ) === [ 'hook:door', 'tilesdoortab:summary' ] );
[ $answer ] = tilesAs( $work, 'door@example.com', [ 'tilesdoortab:gated' ] );
check( 'a tile of a panel that names the perm of a screen is asked as that screen is, in tiles() and in offer(): the door opens it', array_keys( $answer ) === [ 'tilesdoortab:gated' ] && in_array( 'tilesdoortab:gated', offerAs( $work, 'door@example.com' ), true ) === true );
[ $answer ] = tilesAs( $work, 'blind@example.com', [ 'tilesdoortab:gated' ] );
check( '...and an account without the door gets it in neither', $answer === [] && in_array( 'tilesdoortab:gated', offerAs( $work, 'blind@example.com' ), true ) === false );
[ $answer ] = tilesAs( $work, 'blind@example.com', [ 'hook:door', 'tilesdoortab:summary' ] );
check( '...an account without the door gets neither', $answer === [] );

echo "\na name the account may not see answers as a name that does not exist\n";

foreach( [ 'seer@example.com' => [ 'hook:secret', 'hook:door', 'tilesguarded:inner' ], 'blind@example.com' => [ 'hook:seen', 'tilesguarded:open', 'tilesguarded:inner', 'tilesdoortab:summary' ] ] as $mail => $unseen ) {

	$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];
	$counted = TilesSmokeGuardedPanel::$asked;
	$names = [ 'unseen' => $unseen, 'unknown' => [ 'hook:nosuch', 'nosuch:nothing', 'tilesguarded:nosuch', 'tilescounted:nosuch', 'nocolon', 'tiles-guarded:open', ':', '::', 'hook:' ] ];
	$answers = [];

	foreach( $names as $kind => $list )
		foreach( $list as $name ) {
			[ $answer, $warnings ] = tilesAs( $work, $mail, [ $name ] );
			$answers[$kind][] = json_encode( [ $answer, $warnings ] );
		}

	check( $mail. ': a name it may not see answers like an unknown one - the same empty answer, the same absence of a warning - and none of their data is read', count( array_unique( array_merge( $answers['unseen'], $answers['unknown'] ) ) ) === 1
		&& $answers['unseen'][0] === '[[],[]]' && $calls === [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ] );
}

$counted = TilesSmokeGuardedPanel::$asked;
tilesAs( $work, 'blind@example.com', [ 'tilesguarded:open', 'tilesguarded:inner', 'tilesguarded:nosuch' ] );
check( 'the summary() of a panel the account may not use is not asked, whatever name is asked of it', TilesSmokeGuardedPanel::$asked === $counted );

[ $answer, $warnings ] = tilesAs( $work, 'seer@example.com', [ 'tilesguarded:nosuch', 'hook:secret' ] );
check( 'a name that does not exist in a panel the account may use and one it may not see give the same answer too', $answer === [] && $warnings === [] );

echo "\nthe catalogue - every tile the website has, whatever the account may see\n";

/** What the workbench asked of a panel before the permissions were a list: the account's own, as it was */
function oldMayUse( array &$appData, array $panel ): bool {

	if( $panel['perm'] === '' )
		return true;

	if( \Nino\Auth::checkPermission( $appData, $panel['perm'] ) === true )
		return true;

	$scope = (string) ( $panel['scope'] ?? '' );
	$door = (string) ( $panel['door'] ?? '' );

	if( $scope === '' || $door === '' )
		return false;

	$sole = true;

	foreach( \Nino\Admin\Admin::allPanels( $appData ) as $other )
		if( $other['perm'] === $panel['perm'] && ( (string) ( $other['scope'] ?? '' ) !== (string) $panel['scope'] || $other['parent'] !== $panel['parent'] ) )
			$sole = false;

	return \Nino\Auth::checkPermission( $appData, $door ) === true && \Nino\Auth::isScoped( $appData, $scope ) === false && $sole === true;
}

function oldPermitted( array &$appData, string $perm ): bool {

	foreach( $perm === '' ? [] : \Nino\Admin\Admin::allPanels( $appData ) as $panel )
		if( $panel['perm'] === $perm )
			return oldMayUse( $appData, $panel );

	return \Nino\Auth::checkPermission( $appData, $perm ) === true;
}

ninoUser( $work, 'described@example.com', [ '/_admin/tilesdoor/manage', '/_admin/tilesdoor/other/insert' ] );

$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];
$asked = [ 'counted' => TilesSmokeCountedPanel::$asked, 'guarded' => TilesSmokeGuardedPanel::$asked ];
$catalogues = [];

foreach( [ 'full', 'seer', 'blind', 'door' ] as $who ) {
	\Nino\Auth::loginUser( $work, $who. '@example.com', $password );
	ninoWarnings();
	$catalogues[$who] = Dashboard::catalogue( $work );
	ninoWarnings();
}
\Nino\Auth::logoutUser( $work );
$catalogues['visitor'] = Dashboard::catalogue( $work );
ninoWarnings();
$asks = [ 'counted' => TilesSmokeCountedPanel::$asked - $asked['counted'], 'guarded' => TilesSmokeGuardedPanel::$asked - $asked['guarded'] ];

$noUsers = static fn( array $list ): array => array_values( array_filter( $list, static fn( array $entry ): bool => str_starts_with( $entry['name'], 'users:' ) === false ) );
$declaredOnly = static fn( array $list ): array => array_values( array_filter( $list, static fn( array $entry ): bool => $entry['panel'] === '' ) );
check( 'the tiles of a panel are those its summary() gives the account: users:* is there for the account that may manage accounts and missing for one that may not, a visitor included',
	in_array( 'users:summary', array_column( $catalogues['full'], 'name' ), true ) === true && array_reduce( [ 'seer', 'blind', 'door', 'visitor' ], static fn( bool $all, string $who ): bool => $all && in_array( 'users:summary', array_column( $catalogues[$who], 'name' ), true ) === false, true ) );
check( '...everything else, the declared tiles with no filter by right among it, is the same for every account and for one that is not signed in', count( array_unique( array_map( static fn( array $list ): string => json_encode( $noUsers( $list ) ), $catalogues ) ) ) === 1
	&& count( $declaredOnly( $catalogues['blind'] ) ) >= 5 && json_encode( $declaredOnly( $catalogues['blind'] ) ) === json_encode( $declaredOnly( $catalogues['full'] ) ) );
$catalogue = $catalogues['blind'];
$names = array_column( $catalogue, 'name' );
check( 'each entry is { name, label, kind, options, perm, panel, replaces } and no more', count( $catalogue ) > 5 && array_reduce( $catalogue, static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options', 'perm', 'panel', 'replaces' ], true ) );
check( '...an account that holds no right of the tiles is given the title of the tiles of a panel it may not use and of a tile whose right it lacks: the offer leaves them out', in_array( 'tilesguarded:inner', $names, true ) === true
	&& in_array( 'hook:secret', $names, true ) === true && in_array( 'hook:door', $names, true ) === true && in_array( 'tilesguarded:inner', offerAs( $work, 'blind@example.com' ), true ) === false );
check( '...and every tile any account is offered is in it, in the order of the offer: the panels as allPanels() has them, then the declarations', array_values( array_intersect( array_column( $catalogues['full'], 'name' ), offerAs( $work, 'full@example.com' ) ) ) === offerAs( $work, 'full@example.com' ) );
check( '...a tile of a panel names the uri of its panel and a declared tile none', array_column( $catalogue, 'panel', 'name' )['tilescounted:b'] === 'tilescounted' && array_column( $catalogue, 'panel', 'name' )['tilesdoortab:gated'] === 'tilesdoortab'
	&& array_column( $catalogue, 'panel', 'name' )['hook:seen'] === '' && array_column( $catalogue, 'panel', 'name' )['hook:door'] === '' );
check( '...the perm is the offer\'s: a declared tile\'s own, a panel tile\'s own else its panel\'s', array_column( $catalogue, 'perm', 'name' )['hook:secret'] === '/_admin/hook/secret' && array_column( $catalogue, 'perm', 'name' )['tilesguarded:inner'] === '/_admin/tilesguarded/inner'
	&& array_column( $catalogue, 'perm', 'name' )['tilesguarded:open'] === TilesSmokeGuardedPanel::perm() && array_column( $catalogue, 'perm', 'name' )['tilescounted:a'] === '' );
$catalogue = $catalogues['full'];
check( '...and the label, the kind and the options are those of the offer', array_reduce( ( offerAs( $work, 'full@example.com' ) !== [] ? Dashboard::offer( $work ) : [] ), static fn( bool $all, array $entry ): bool => $all && ( function() use ( $entry, $catalogue ): bool {
	$found = array_values( array_filter( $catalogue, static fn( array $one ): bool => $one['name'] === $entry['name'] ) )[0] ?? [];
	return ( $found['label'] ?? null ) === $entry['label'] && ( $found['kind'] ?? null ) === $entry['kind'] && ( $found['options'] ?? null ) === $entry['options'];
} )(), true ) );
check( '...no data of a declared tile is read', $calls === [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ] );
check( 'the summary() of a panel is asked once for each call of the catalogue, of a panel an account may not use as well: five calls, five asks', $asks === [ 'counted' => 5, 'guarded' => 5 ] );
check( '...a panel without a summary() has no tile in it, a summary() that throws offers none and is named in a warning', count( array_filter( $names, static fn( string $name ): bool => str_starts_with( $name, 'tilesthrowing:' ) ) ) === 0 && ( function() use ( &$work ): bool {
	ninoWarnings();
	Dashboard::catalogue( $work );
	$warnings = ninoWarnings();
	return count( array_filter( $warnings, static fn( string $line ): bool => str_contains( $line, 'tilesthrowing' ) ) ) === 1;
} )() === true );

// The catalogue asks every panel as the signed-in account and changes nothing of it: the account is the same afterwards, a visitor stays a visitor
\Nino\Auth::loginUser( $work, 'seer@example.com', $password );
$before = $work['./nino/auth/current'] ?? null;
Dashboard::catalogue( $work );
ninoWarnings();
check( 'the signed-in account is the same after the catalogue, and its rights are not those the catalogue asked with', ( $work['./nino/auth/current'] ?? null ) === $before && \Nino\Auth::checkPermission( $work, '/_admin/hook/secret' ) === false && \Nino\Auth::checkPermission( $work, '/_admin/hook/seen' ) === true );
\Nino\Auth::logoutUser( $work );
$kept = array_key_exists( './nino/auth/current', $work );
Dashboard::catalogue( $work );
ninoWarnings();
check( '...a visitor is a visitor after it: no account is left in the session', array_key_exists( './nino/auth/current', $work ) === $kept && \Nino\Auth::getCurrentUser( $work ) === false );
$ending = $work;
$ending['/nino/modules'] = [ 'TilesSmokeOfferModule', 'TilesSmokeFailModule' ];
\Nino\Auth::loginUser( $ending, 'seer@example.com', $password );
$before = $ending['./nino/auth/current'] ?? null;
$failure = null;
ninoErrors( static function() use ( &$ending ): void { Dashboard::catalogue( $ending ); }, $failure );
check( '...and so is one after a summary() that ends the request: the Failure comes through and the account is back', $failure instanceof \Nino\Failure && ( $ending['./nino/auth/current'] ?? null ) === $before );

echo "\nthe permissions of a role are asked as the permissions of an account are\n";

$panelsNow = \Nino\Admin\Admin::allPanels( $work );
$roles = [
	'everything'		=> [ '/*' ],
	'workbench'			=> [ '/_admin/*' ],
	'editor'				=> [ '/_admin/tilesguarded/view', '/_admin/hook/seen' ],
	'nothing'				=> [ '/_admin/something/else' ],
	'empty'					=> [],
	'door'					=> [ '/_admin/tilesdoor/manage' ],
	'door described'	=> [ '/_admin/tilesdoor/manage', '/_admin/tilesdoor/other/insert' ],
	'the tab itself'	=> [ '/_admin/tilesdoor/part' ],
	'the area'			=> [ '/_admin/tilesdoor/*' ],
	'a different one'	=> [ '/_admin/hook/*' ],
];
$expect = static fn( array $granted ): array => $granted;
$mayUse = static fn( string $role, string $uri ): bool => \Nino\Admin\Admin::mayUseWith( $work, $roles[$role], $panelsNow[$uri] );

check( 'a role with /* may use every panel, a role with /_admin/* every panel of the workbench', array_reduce( array_keys( $panelsNow ), static fn( bool $all, string $uri ): bool => $all && $mayUse( 'everything', $uri ) === true && $mayUse( 'workbench', $uri ) === true, true ) );
check( 'a role that holds the right of a panel may use it, one that holds another may not, and a panel with no right is everybody\'s, an empty list of rights included',
	$mayUse( 'editor', 'tilesguarded' ) === true && $mayUse( 'nothing', 'tilesguarded' ) === false && $mayUse( 'empty', 'tilesguarded' ) === false
	&& $mayUse( 'empty', 'tilescounted' ) === true && $mayUse( 'nothing', 'tilescounted' ) === true && $mayUse( 'a different one', 'tilesguarded' ) === false );
check( 'a tab with a scope opens for the role that holds the door and was not described in the area, as it does for an account', $mayUse( 'door', 'tilesdoortab' ) === true && $mayUse( 'the tab itself', 'tilesdoortab' ) === true && $mayUse( 'the area', 'tilesdoortab' ) === true );
check( '...and not for the role that was described in the area without the right of the tab, nor for one with neither', $mayUse( 'door described', 'tilesdoortab' ) === false && $mayUse( 'nothing', 'tilesdoortab' ) === false && $mayUse( 'empty', 'tilesdoortab' ) === false && $mayUse( 'editor', 'tilesdoortab' ) === false );
check( '...the door itself is the right of the panel the tab sits on', $mayUse( 'door', 'tilesdoor' ) === true && $mayUse( 'the tab itself', 'tilesdoor' ) === false );

$permitted = static fn( string $role, string $perm ): bool => \Nino\Admin\Admin::permittedWith( $work, $roles[$role], $perm );
check( 'a permission that a screen names is asked as the screen asks it: a perm of a tab opens for the door, and not for a role described in the area', $permitted( 'door', '/_admin/tilesdoor/part' ) === true && $permitted( 'door described', '/_admin/tilesdoor/part' ) === false
	&& $permitted( 'editor', '/_admin/tilesguarded/view' ) === true && $permitted( 'nothing', '/_admin/tilesguarded/view' ) === false );
check( '...one that no screen names is held as holds() says: the exact string, or a /* of any ancestor', $permitted( 'editor', '/_admin/hook/seen' ) === true && $permitted( 'a different one', '/_admin/hook/seen' ) === true && $permitted( 'workbench', '/_admin/hook/seen' ) === true
	&& $permitted( 'everything', '/_admin/hook/seen' ) === true && $permitted( 'nothing', '/_admin/hook/seen' ) === false && $permitted( 'empty', '/_admin/hook/seen' ) === false );
check( '...and no permission at all is nobody\'s', array_reduce( array_keys( $roles ), static fn( bool $none, string $role ): bool => $none && $permitted( $role, '' ) === false, true ) );

// The two questions about the signed-in account are the ones about its permissions, and answer as they did for every account and every panel
$perms = [];

foreach( $panelsNow as $panel )
	$perms[] = $panel['perm'];

$perms = array_values( array_unique( array_merge( $perms, [ '', '/_admin/hook/seen', '/_admin/hook/nothing', '/_admin/tilesdoor/part', '/_admin/tilesdoor/manage', '/_admin/tilesguarded/inner', '/_nowhere' ] ) ) );
$differ = [];

foreach( [ 'full', 'seer', 'inner', 'blind', 'door', 'described' ] as $who ) {

	\Nino\Auth::loginUser( $work, $who. '@example.com', $password );
	$held = \Nino\Auth::permissions( $work, \Nino\Auth::getCurrentUser( $work ) );

	foreach( $panelsNow as $uri => $panel ) {

		if( \Nino\Admin\Admin::mayUse( $work, $panel ) !== oldMayUse( $work, $panel ) || \Nino\Admin\Admin::mayUse( $work, $panel ) !== \Nino\Admin\Admin::mayUseWith( $work, $held, $panel ) )
			$differ[] = $who. ' mayUse '. $uri;
	}

	foreach( $perms as $perm )
		if( \Nino\Admin\Admin::permitted( $work, $perm ) !== oldPermitted( $work, $perm ) || \Nino\Admin\Admin::permitted( $work, $perm ) !== \Nino\Admin\Admin::permittedWith( $work, $held, $perm ) )
			$differ[] = $who. ' permitted '. $perm;
}

\Nino\Auth::logoutUser( $work );

foreach( $panelsNow as $uri => $panel )
	if( \Nino\Admin\Admin::mayUse( $work, $panel ) !== oldMayUse( $work, $panel ) || \Nino\Admin\Admin::mayUse( $work, $panel ) !== \Nino\Admin\Admin::mayUseWith( $work, [], $panel ) )
		$differ[] = 'visitor mayUse '. $uri;

foreach( $perms as $perm )
	if( \Nino\Admin\Admin::permitted( $work, $perm ) !== oldPermitted( $work, $perm ) || \Nino\Admin\Admin::permitted( $work, $perm ) !== \Nino\Admin\Admin::permittedWith( $work, [], $perm ) )
		$differ[] = 'visitor permitted '. $perm;

check( 'mayUse() and permitted() answer for each of six accounts and for a visitor, for every panel and every permission, as the rule that asked the account did, and as the question of the list of its permissions: '. count( $panelsNow ). ' panels, '. count( $perms ). ' permissions',
	$differ === [] && count( $panelsNow ) > 6 );
$mayDoor = [];

foreach( [ 'door', 'described', 'blind' ] as $who ) {
	\Nino\Auth::loginUser( $work, $who. '@example.com', $password );
	$mayDoor[$who] = \Nino\Admin\Admin::mayUse( $work, $panelsNow['tilesdoortab'] );
}

check( '...and the tab with a scope: the account with the door only is let in, the one described in the area and the one with no right are not', $mayDoor === [ 'door' => true, 'described' => false, 'blind' => false ] );

echo "\noptions\n";

$calls['seen'] = [];
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen' ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 5, 'names' => false ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 1, 'names' => true ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 6, 'names' => 0 ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 0, 'names' => 'false' ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => '4', 'names' => null, 'other' => 7 ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 4.0, 'names' => [ true ] ] ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => 'rows' ] ] );
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => true ] ] ] );
check( 'with no options given the data gets the defaults, in the order of the declaration', $calls['seen'][0] === [ 'rows' => 3, 'names' => true ] );
check( 'an int within min and max and a bool as it is given are passed', $calls['seen'][1] === [ 'rows' => 5, 'names' => false ] && $calls['seen'][2] === [ 'rows' => 1, 'names' => true ] );
check( 'an int over the max or under the min, and a bool that is no bool, are the default', $calls['seen'][3] === [ 'rows' => 3, 'names' => true ] && $calls['seen'][4] === [ 'rows' => 3, 'names' => true ] );
check( 'a string, a float, a bool or an array for an int, null for a bool, an option that is not declared and options that are no list: the default, and what is not declared never reaches the data', $calls['seen'][5] === [ 'rows' => 3, 'names' => true ]
	&& $calls['seen'][6] === [ 'rows' => 3, 'names' => true ] && $calls['seen'][7] === [ 'rows' => 3, 'names' => true ] && $calls['seen'][8] === [ 'rows' => 3, 'names' => true ] );

echo "\nthe names asked\n";

$declareMany = static function( int $count ) use ( &$work, &$calls ): void {

	\Nino\Callbacks::removeCallbacks( $work, Dashboard::TILES );
	\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, static function( array &$appData, array $offered ) use ( $count, &$calls ): array {
		for( $number = 1; $number <= $count; $number++ )
			$offered['many:t'. $number] = [ 'label' => 'T'. $number, 'perm' => '/_admin/hook/seen', 'data' => static function( array &$appData, array $options ) use ( &$calls, $number ): array { $calls['many'][] = $number; return [ 'count' => $number ]; } ];
		return $offered;
	} );
};
$declareMany( 30 );
$names = [];
for( $number = 1; $number <= 30; $number++ )
	$names[] = 'many:t'. $number;

$calls['many'] = [];
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', $names );
check( 'at most 24 names are read, the first 24 in the order asked; the rest is ignored with no warning', count( $answer ) === Dashboard::ASKED && array_keys( $answer ) === array_slice( $names, 0, Dashboard::ASKED ) && $calls['many'] === range( 1, Dashboard::ASKED ) && $warnings === [] );

$calls['many'] = [];
[ $answer ] = tilesAs( $work, 'full@example.com', array_merge( [ 'many:t3', 'many:t3', [ 'name' => 'many:t3', 'options' => [] ] ], array_slice( $names, 0, 24 ) ) );
check( 'a name asked twice counts once, in its first place: it is read once and 24 different names are answered', $calls['many'][0] === 3 && count( $calls['many'] ) === 24 && count( $answer ) === 24 && array_keys( $answer )[0] === 'many:t3' );

$calls['seen'] = [];
$declare();
tilesAs( $work, 'full@example.com', [ [ 'name' => 'hook:seen', 'options' => [ 'rows' => 5 ] ], [ 'name' => 'hook:seen', 'options' => [ 'rows' => 1 ] ] ] );
check( 'a name asked twice is read once, with the options of its first place', count( $calls['seen'] ) === 1 && $calls['seen'][0]['rows'] === 5 );
$declareMany( 30 );

$calls['many'] = [];
[ $answer ] = tilesAs( $work, 'full@example.com', [ 5, null, [ 'options' => [] ], [ 'name' => 7 ], [ 'name' => [ 'many:t1' ] ], [ 'name' => '' ], 'text-without-colon', [ 'name' => str_repeat( 'x', 300 ) ], 'many:t2' ] );
check( 'what is no entry with a name is passed over; the others are answered', array_keys( $answer ) === [ 'many:t2' ] && $calls['many'] === [ 2 ] );
check( 'asked nothing answers nothing', Dashboard::tiles( $work, [] ) === [] );

echo "\nthe hook is as robust as the head\n";

$declareFailing = static function( array $callbacks ) use ( &$work ): void {

	\Nino\Callbacks::removeCallbacks( $work, Dashboard::TILES );

	foreach( $callbacks as $prio => $callback )
		\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, $callback, $prio );
};
$good = static fn( string $name ): callable => static fn( array &$appData, array $offered ): array => $offered + [ $name => [ 'label' => 'Good '. $name, 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [ 'count' => 1 ] ] ];

foreach( [
	'throws'							=> static function( array &$appData, array $offered ): array { throw new \RuntimeException( 'boom' ); },
	'answers no list'			=> static fn( array &$appData, array $offered ): string => 'broken',
] as $kind => $callback ) {
	$declareFailing( [ 4 => $good( 'good:first' ), 5 => $callback, 6 => $good( 'good:last' ) ] );
	$ignored = offerAs( $work, 'full@example.com' );
	[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'good:first', 'good:last' ] );
	check( 'a callback that '. $kind. ' is named in one warning and its answer dropped; the tiles of the others stand', count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard tiles' ) && array_keys( $answer ) === [ 'good:first', 'good:last' ] );
}

$declareFailing( [ 4 => $good( 'good:first' ), 5 => static fn( array &$appData, array $offered ): ?array => null, 6 => $good( 'good:last' ) ] );
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'good:first', 'good:last' ] );
check( 'a callback that answers nothing (null) leaves the declarations as they were, with no warning', array_keys( $answer ) === [ 'good:first', 'good:last' ] && $warnings === [] );

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array { \Nino\Runtime::fail( 'ends the request' ); } ] );
$failure = null;
ninoErrors( static function() use ( &$work ): void { Dashboard::offer( $work ); }, $failure );
check( 'a callback that ends the request with Runtime::fail() is not one that is named in a warning: the Failure comes through', $failure instanceof \Nino\Failure );

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array {
	return $offered + [
		'good:one' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [] ],
		'Bad:one' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'bad:One' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'bad_one:x' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'nocolon' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'a:b:c' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'tilescounted:own' => [ 'label' => 'Of a panel', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'bad:noperm' => [ 'label' => 'No perm', 'data' => static fn(): array => [] ],
		'bad:emptyperm' => [ 'label' => 'Empty perm', 'perm' => '', 'data' => static fn(): array => [] ],
		'bad:arrayperm' => [ 'label' => 'Perm', 'perm' => [ '/x' ], 'data' => static fn(): array => [] ],
		'bad:nodata' => [ 'label' => 'No data', 'perm' => '/_admin/hook/seen' ],
		'bad:notcallable' => [ 'label' => 'No data', 'perm' => '/_admin/hook/seen', 'data' => 'no::such' ],
		'bad:nolabel' => [ 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
		'bad:text' => 'no array',
		3 => [ 'label' => 'Numbered', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [] ],
	];
} ] );
ninoWarnings();
$names = offerAs( $work, 'full@example.com' );
$warnings = array_values( array_filter( ninoWarnings(), static fn( string $line ): bool => str_contains( $line, 'tilesthrowing' ) === false ) );
$hooked = array_values( array_filter( $names, static fn( string $name ): bool => str_contains( $name, ':' ) && in_array( explode( ':', $name )[0], [ 'good', 'bad', 'bad_one', 'tilescounted', 'a' ], true ) ) );
check( 'a declaration is left out where its name is no <source>:<key> of two lower-case slugs, its source is the uri of a panel, it has no perm (missing, empty, no string), no callable data, no label, or is no array', $hooked === [ 'tilescounted:a', 'tilescounted:b', 'tilescounted:c', 'good:one' ] );
check( '...each is named in a warning: all the ones left out, and none for the one that is kept', count( $warnings ) === 14 && array_reduce( $warnings, static fn( bool $all, string $line ): bool => $all && str_starts_with( $line, 'Dashboard tiles' ), true ) );

echo "\na name that is taken stays with the first\n";

$taken = static fn( string $label ): callable => static fn( array &$appData, array $offered ): array => [ 'same:one' => [ 'label' => $label, 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [ 'count' => $label === 'First' ? 1 : 2 ] ] ];
$declareFailing( [ 4 => $taken( 'First' ), 5 => $taken( 'Second' ) ] );
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'same:one' ] );
check( 'two callbacks declare one name differently: the first stays, the second is named in one warning', $answer['same:one']['label'] === 'First' && $answer['same:one']['count'] === '1' && count( $warnings ) === 1 );
$declareFailing( [ 4 => $taken( 'First' ), 5 => static fn( array &$appData, array $offered ): array => $offered ] );
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'same:one' ] );
check( '...a callback that hands back what it was handed has no warning to raise', $answer['same:one']['label'] === 'First' && $warnings === [] );

echo "\nwhat a callback of the data does\n";

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array {
	$perm = '/_admin/hook/seen';
	return $offered + [
		'data:good' => [ 'label' => 'Good', 'perm' => $perm, 'data' => static fn( array &$appData, array $options ): array => [ 'count' => 3 ] ],
		'data:throws' => [ 'label' => 'Throws', 'perm' => $perm, 'data' => static function( array &$appData, array $options ): array { throw new \RuntimeException( 'boom' ); } ],
		'data:text' => [ 'label' => 'Text', 'perm' => $perm, 'data' => static fn( array &$appData, array $options ): string => 'not a list' ],
		'data:false' => [ 'label' => 'False', 'perm' => $perm, 'data' => static fn( array &$appData, array $options ): bool => false ],
		'data:null' => [ 'label' => 'Null', 'perm' => $perm, 'data' => static fn( array &$appData, array $options ): ?array => null ],
		'data:last' => [ 'label' => 'Last', 'perm' => $perm, 'data' => static fn( array &$appData, array $options ): array => [ 'count' => 4 ] ],
	];
} ] );
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'data:good', 'data:throws', 'data:text', 'data:false', 'data:null', 'data:last' ] );
check( 'a tile whose data throws, or answers no list, is left out with a warning each; null is nothing to show and says nothing; the others stand', array_keys( $answer ) === [ 'data:good', 'data:last' ] && count( $warnings ) === 3
	&& array_reduce( $warnings, static fn( bool $all, string $line ): bool => $all && str_starts_with( $line, 'Dashboard tiles' ), true ) );

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array {
	return $offered + [ 'data:fails' => [ 'label' => 'Fails', 'perm' => '/_admin/hook/seen', 'data' => static function( array &$appData, array $options ): array { \Nino\Runtime::fail( 'ends the request' ); } ] ];
} ] );
$failure = null;
ninoErrors( static function() use ( &$work ): void { Dashboard::tiles( $work, [ [ 'name' => 'data:fails' ] ] ); }, $failure );
check( 'a data that ends the request with Runtime::fail() is not one that is named in a warning: the Failure comes through', $failure instanceof \Nino\Failure );

echo "\nthe budget\n";

$slept = [];
$declareFailing( [ 5 => static function( array &$appData, array $offered ) use ( &$slept ): array {
	foreach( [ 'slow:a', 'slow:b', 'slow:c' ] as $name )
		$offered[$name] = [ 'label' => $name, 'perm' => '/_admin/hook/seen', 'data' => static function( array &$appData, array $options ) use ( &$slept, $name ): array {
			$slept[] = $name;
			if( $name === 'slow:a' )
				usleep( (int) ( ( Dashboard::BUDGET + 0.2 ) * 1000000 ) );
			return [ 'count' => 1 ];
		} ];
	return $offered;
} ] );
$began = hrtime( true );
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'slow:a', 'slow:b', 'slow:c', 'nosuch:name' ] );
$took = ( hrtime( true ) - $began ) / 1e9;
check( 'once the time of a call is spent the tiles not yet read are left out and never read: only the tile that took too long is answered', array_keys( $answer ) === [ 'slow:a' ] && $slept === [ 'slow:a' ] );
check( '...with one warning that names the tiles left out', count( $warnings ) === 1 && str_contains( $warnings[0], 'slow:b' ) && str_contains( $warnings[0], 'slow:c' ) && str_contains( $warnings[0], 'nosuch:name' ) && str_starts_with( $warnings[0], 'Dashboard tiles' ) );
check( '...and the call took the time of the first tile and no more', $took < 5.0 );

$slept = [];
[ $answer, $warnings ] = tilesAs( $work, 'full@example.com', [ 'slow:b', 'slow:c' ] );
check( 'a call within its time reads every tile and has no warning', array_keys( $answer ) === [ 'slow:b', 'slow:c' ] && $slept === [ 'slow:b', 'slow:c' ] && $warnings === [] );

echo "\npanel tiles\n";

$declareFailing( [] );
$counted = [ TilesSmokeCountedPanel::$asked, TilesSmokeGuardedPanel::$asked ];
[ $answer, $warnings ] = tilesAs( $work, 'inner@example.com', [ 'tilescounted:a', 'tilescounted:b', 'tilescounted:c', 'tilesguarded:open', 'tilesguarded:inner', 'tilescounted:a' ] );
check( 'the tiles of a panel the account may use are answered, those with a perm too when it is held', array_keys( $answer ) === [ 'tilescounted:a', 'tilescounted:b', 'tilescounted:c', 'tilesguarded:open', 'tilesguarded:inner' ] && $warnings === [] );
check( '...the summary() of a panel is asked once for each call, however many of its tiles are asked', TilesSmokeCountedPanel::$asked === $counted[0] + 1 && TilesSmokeGuardedPanel::$asked === $counted[1] + 1 );
$counted = [ TilesSmokeCountedPanel::$asked, TilesSmokeGuardedPanel::$asked ];
offerAs( $work, 'inner@example.com' );
check( '...and once for each call of offer()', TilesSmokeCountedPanel::$asked === $counted[0] + 1 && TilesSmokeGuardedPanel::$asked === $counted[1] + 1 );

[ $answer, $warnings ] = tilesAs( $work, 'seer@example.com', [ 'tilesthrowing:summary', 'tilescounted:a' ] );
check( 'a panel whose summary() throws offers none, named in one warning; the tiles of the others stand', array_keys( $answer ) === [ 'tilescounted:a' ] && count( $warnings ) === 1 && str_contains( $warnings[0], 'tilesthrowing' ) );

echo "\naddresses to a panel the account may not open\n";

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array { return $offered + [ 'hook:links' => [ 'label' => 'Links', 'perm' => '/_admin/hook/seen', 'data' => static function( array &$appData, array $options ): array {
	return [ 'action' => [ 'label' => 'Go', 'address' => '#tilesguarded' ], 'more' => [ 'label' => 'All', 'address' => '#tilescounted' ],
		'rows' => [ [ 'label' => 'closed', 'address' => '#tilesguarded/x' ], [ 'label' => 'open', 'address' => '#tilescounted/x' ], [ 'label' => 'unknown', 'address' => '#nopanel' ], [ 'label' => 'none' ] ] ];
} ] ]; } ] );
[ $answer ] = tilesAs( $work, 'full@example.com', [ 'hook:links' ] );
check( 'an account that may open the panels keeps the addresses to them; one to a panel there is none of is dropped, a row without an address has none', $answer['hook:links']['action']['address'] === '#tilesguarded' && $answer['hook:links']['more']['address'] === '#tilescounted'
	&& array_column( $answer['hook:links']['rows'], 'address' ) === [ '#tilesguarded/x', '#tilescounted/x', '', '' ] && count( $answer['hook:links']['rows'] ) === 4 );

ninoUser( $work, 'links-only@example.com', [ '/_admin/hook/seen' ] );
[ $answer ] = tilesAs( $work, 'links-only@example.com', [ 'hook:links' ] );
check( 'an account that may not open a panel loses the address to it: the action goes whole, a row stays without its address', $answer['hook:links']['action'] === null && count( $answer['hook:links']['rows'] ) === 4
	&& array_column( $answer['hook:links']['rows'], 'address' ) === [ '', '#tilescounted/x', '', '' ] && array_column( $answer['hook:links']['rows'], 'label' ) === [ 'closed', 'open', 'unknown', 'none' ] );
check( '...an address to a panel it may open stays: the more', $answer['hook:links']['more'] === [ 'label' => 'All', 'address' => '#tilescounted' ] );

$declareFailing( [ 5 => static function( array &$appData, array $offered ): array { return $offered + [ 'hook:more' => [ 'label' => 'More', 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [ 'more' => [ 'label' => 'All', 'address' => '#tilesguarded' ] ] ] ]; } ] );
[ $answer ] = tilesAs( $work, 'links-only@example.com', [ 'hook:more' ] );
check( 'a more to a panel the account may not open goes whole', array_key_exists( 'more', $answer['hook:more'] ) === true && $answer['hook:more']['more'] === null );

[ $answer ] = tilesAs( $work, 'links-only@example.com', [ 'tilescounted:b' ] );
check( 'the tile of a panel is cleaned the same way: for an account that may not open the guarded panel its action and its row address are gone, the address of the panel it may open stays', $answer['tilescounted:b']['action'] === null
	&& $answer['tilescounted:b']['rows'][0]['address'] === '' && $answer['tilescounted:b']['rows'][1]['address'] === '#tilescounted/x' && $answer['tilescounted:b']['more']['address'] === '#tilescounted' );

echo "\nfurther pins of the collector\n";

// A summary() that ends the request is no panel that is named in a warning
$failing = $work;
$failing['/nino/modules'] = [ 'TilesSmokeFailModule' ];
\Nino\Auth::loginUser( $failing, 'full@example.com', $password );
foreach( [ 'offer' => static function() use ( &$failing ): void { Dashboard::offer( $failing ); }, 'tiles' => static function() use ( &$failing ): void { Dashboard::tiles( $failing, [ [ 'name' => 'tilesfailing:summary' ] ] ); } ] as $call => $run ) {
	$failure = null;
	ninoErrors( $run, $failure );
	check( 'a summary() that ends the request with Runtime::fail() comes through '. $call. '(), as a Failure', $failure instanceof \Nino\Failure );
}

// A callback is handed what the callbacks before it declared
$handed = [];
\Nino\Callbacks::removeCallbacks( $work, Dashboard::TILES );
\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, static fn( array &$appData, array $offered ): array => $offered + [ 'first:one' => [ 'label' => 'One', 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [] ] ], 4 );
\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, static function( array &$appData, array $offered ) use ( &$handed ): array { $handed[] = array_keys( $offered ); return $offered; }, 5 );
offerAs( $work, 'full@example.com' );
check( 'a second callback is handed the declarations of the first, the first is handed none', $handed === [ [ 'first:one' ] ] );

// The length of a name asked
$long = str_repeat( 'a', 99 ). ':'. str_repeat( 'b', Dashboard::NAME - 100 );
$over = str_repeat( 'a', 99 ). ':'. str_repeat( 'b', Dashboard::NAME - 99 );
\Nino\Callbacks::removeCallbacks( $work, Dashboard::TILES );
\Nino\Callbacks::registerCallback( $work, Dashboard::TILES, static function( array &$appData, array $offered ) use ( $long, $over ): array {
	foreach( [ $long, $over ] as $name )
		$offered[$name] = [ 'label' => 'Long', 'perm' => '/_admin/hook/seen', 'data' => static fn( array &$appData, array $options ): array => [ 'count' => 1 ] ];
	return $offered;
} );
check( 'the fixture names are one at the limit and one over it', strlen( $long ) === Dashboard::NAME && strlen( $over ) === Dashboard::NAME + 1 );
[ $answer ] = tilesAs( $work, 'full@example.com', [ $over, $long ] );
check( 'a name at the limit is read; a declared tile whose name is one byte over it is left out of tiles()', array_keys( $answer ) === [ $long ] );

$declareMany( 30 );
$names = [];
for( $number = 1; $number <= Dashboard::ASKED; $number++ )
	$names[] = 'many:t'. $number;
[ $answer ] = tilesAs( $work, 'full@example.com', array_merge( [ '', [ 'name' => '' ], $over ], $names ) );
check( 'an empty name and a name over the limit count toward nothing: 24 names that are valid are all answered', array_keys( $answer ) === $names );

echo "\nthe actions dashboard/offer and dashboard/tiles - real requests through handlePost()\n";

$declare();
$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];

/** One request through the real dispatch as $mail (signed out for null): [ status, body ]; the warnings of it are in $actionWarnings */
function actionAs( array &$work, ?string $mail, string $action, array $data = [] ): array {

	global $password, $actionWarnings;

	if( $mail === null )
		\Nino\Auth::logoutUser( $work );
	else
		\Nino\Auth::loginUser( $work, $mail, $password );

	ninoWarnings();
	[ $status, $body ] = ninoCall( $work, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, $action );
	$actionWarnings = ninoWarnings();

	return [ $status, $body ];
}

/** The names of the tiles an answer carries, in order */
function namesOf( mixed $body ): array {
	return array_column( is_array( $body ) === true && is_array( $body['tiles'] ?? null ) === true ? $body['tiles'] : [], 'name' );
}

check( 'the module answers both actions', array_keys( Dashboard::actions() ) === [ 'dashboard/summary', 'dashboard/offer', 'dashboard/tiles' ] );

// The first request after a sign-in writes the login line: this one is made before the lines are counted below
actionAs( $work, 'full@example.com', 'dashboard/offer' );

[ $status, $body ] = actionAs( $work, 'full@example.com', 'dashboard/offer' );
check( 'dashboard/offer answers 200 with { tiles } and nothing else', $status === 200 && is_array( $body ) === true && array_keys( $body ) === [ 'tiles' ] && array_is_list( $body['tiles'] ) === true );
check( '...the tiles are what offer() answers for the account, as { name, label, kind, options, perm, replaces }', json_encode( $body['tiles'] ) === json_encode( Dashboard::offer( $work ) ) && count( $body['tiles'] ) > 5
	&& array_reduce( $body['tiles'], static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options', 'perm', 'replaces' ], true ) );
check( '...with no data of a tile read: the panels are asked for what they offer, the declarations are not asked for data', $calls === [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ] );

$seerOffer = namesOf( actionAs( $work, 'seer@example.com', 'dashboard/offer' )[1] );
$blindOffer = namesOf( actionAs( $work, 'blind@example.com', 'dashboard/offer' )[1] );
check( 'an account with the right of a tile is offered it, one without is not: the right of the hook tiles, the panels it may use', in_array( 'hook:seen', $seerOffer, true ) === true && in_array( 'hook:secret', $seerOffer, true ) === false
	&& in_array( 'tilesguarded:open', $seerOffer, true ) === true && in_array( 'tilesguarded:inner', $seerOffer, true ) === false );
check( '...and one with no right of them is offered none of the hook and none of the guarded panel', array_filter( $blindOffer, static fn( string $name ): bool => str_starts_with( $name, 'hook:' ) || str_starts_with( $name, 'tilesguarded:' ) ) === []
	&& in_array( 'tilescounted:a', $blindOffer, true ) === true );
check( 'the answer does not depend on what the request holds: a payload is ignored', json_encode( actionAs( $work, 'seer@example.com', 'dashboard/offer', [ 'tiles' => [ [ 'name' => 'hook:secret' ] ], 'x' => 1 ] )[1] ) === json_encode( [ 'tiles' => Dashboard::offer( $work ) ] ) );

echo "\ndashboard/tiles - what is answered\n";

[ $status, $body ] = actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'tilescounted:a' ], [ 'name' => 'hook:seen', 'options' => [ 'rows' => 5 ] ], [ 'name' => 'hook:links' ] ] ] );
check( 'dashboard/tiles answers 200 with { tiles }, a list of tiles with their name first, in the order asked', $status === 200 && array_keys( $body ) === [ 'tiles' ] && array_is_list( $body['tiles'] ) === true && namesOf( $body ) === [ 'tilescounted:a', 'hook:seen', 'hook:links' ]
	&& array_reduce( $body['tiles'], static fn( bool $all, array $tile ): bool => $all && array_keys( $tile ) === [ 'name', 'key', 'label', 'count', 'kind', 'action', 'more', 'figures', 'rows', 'series', 'options', 'perm' ], true ) );
check( '...the tiles are those tiles() answers, the options given reach the data', $body['tiles'][1]['count'] === '4' && $body['tiles'][1]['kind'] === 'todo' && $calls['seen'] === [ [ 'rows' => 5, 'names' => true ] ] && $actionWarnings === [] );
[ , $reversed ] = actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'hook:links' ], [ 'name' => 'hook:seen' ], [ 'name' => 'tilescounted:a' ] ] ] );
check( '...in the order asked, whichever it is', namesOf( $reversed ) === [ 'hook:links', 'hook:seen', 'tilescounted:a' ] );

[ , $body ] = actionAs( $work, 'links-only@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'hook:links' ] ] ] );
check( 'the addresses of a tile to a panel the account may not open are gone in the answer as they are in tiles()', $body['tiles'][0]['action'] === null && array_column( $body['tiles'][0]['rows'], 'address' ) === [ '', '#tilescounted/x', '', '' ] );

$asked = [];
for( $number = 1; $number <= Dashboard::ASKED + 6; $number++ )
	$asked[] = [ 'name' => 'tilescounted:a', 'options' => [ 'n' => $number ] ];
[ , $body ] = actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => $asked ] );
check( 'a name asked a second time is one tile', namesOf( $body ) === [ 'tilescounted:a' ] );

echo "\ndashboard/tiles - an unseen name, an unknown one and a malformed one are answered alike\n";

foreach( [ 'seer@example.com' => 'hook:secret', 'blind@example.com' => 'hook:seen' ] as $mail => $unseen ) {

	$calls = [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ];
	$sent = [];

	foreach( [
		'unseen'					=> [ [ 'name' => $unseen ] ],
		'unknown'					=> [ [ 'name' => 'hook:nosuch' ] ],
		'unknown panel'		=> [ [ 'name' => 'nosuch:nothing' ] ],
		'no colon'				=> [ [ 'name' => 'nocolon' ] ],
		'empty'						=> [ [ 'name' => '' ] ],
		'a number'				=> [ [ 'name' => 7 ] ],
		'a list'					=> [ [ 'name' => [ $unseen ] ] ],
		'no name'					=> [ [ 'options' => [] ] ],
		'too long'				=> [ [ 'name' => str_repeat( 'x', 300 ) ] ],
		'not an object'		=> [ $unseen ],
		'a list of names'	=> [ [ $unseen ] ],
		'null'						=> [ null ],
		'no entries'			=> [],
	] as $kind => $entries ) {
		[ $status, $body ] = actionAs( $work, $mail, 'dashboard/tiles', [ 'tiles' => $entries ] );
		$sent[$kind] = json_encode( [ $status, $body, $actionWarnings ] );
	}

	foreach( [ 'a string' => 'x', 'a number' => 5, 'null' => null, 'an object of tiles' => [ 'a' => [ 'name' => $unseen ] ], 'true' => true ] as $kind => $payload )
		$sent['tiles as '. $kind] = json_encode( [ ...actionAs( $work, $mail, 'dashboard/tiles', [ 'tiles' => $payload ] ), $actionWarnings ] );

	$sent['no tiles'] = json_encode( [ ...actionAs( $work, $mail, 'dashboard/tiles', [] ), $actionWarnings ] );
	$sent['a list as the payload'] = json_encode( [ ...actionAs( $work, $mail, 'dashboard/tiles', [ [ 'name' => $unseen ] ] ), $actionWarnings ] );

	check( $mail. ': a name it may not see, one that does not exist and a malformed payload of every kind answer the same bytes - 200, an empty list, no warning', count( array_unique( $sent ) ) === 1 && $sent['unseen'] === '[200,{"tiles":[]},[]]' );
	check( '...and no data of a tile it may not see is read', $calls === [ 'seen' => [], 'secret' => 0, 'links' => 0, 'door' => 0 ] );
}

[ $status, $body ] = actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ 'x', 5, null, [ 'name' => 'tilescounted:a' ], [ 'tilescounted:b' ], [ 'name' => 'nosuch:x' ], [ 'name' => 'tilescounted:c' ] ] ] );
check( 'entries that are no objects are passed over and the others answered', $status === 200 && namesOf( $body ) === [ 'tilescounted:a', 'tilescounted:c' ] );
[ $status, $body ] = actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ 'k' => [ 'name' => 'tilescounted:a' ] ] ] );
check( 'a payload whose tiles are not a list is no list of tiles: an empty answer', $status === 200 && $body === [ 'tiles' => [] ] );

echo "\nthe two actions are no event of the log and keep nothing\n";

actionAs( $work, 'full@example.com', 'dashboard/offer' );
$before = \Nino\Modules\Logs\Admin::recentLines( $work, 500 );
check( 'the module has no log() of its own: a read is no line', method_exists( Dashboard::class, 'log' ) === false );
actionAs( $work, 'full@example.com', 'dashboard/offer' );
actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'hook:seen' ], [ 'name' => 'hook:nosuch' ] ] ] );
check( '...the activity log holds the same lines after both actions', \Nino\Modules\Logs\Admin::recentLines( $work, 500 ) === $before );
actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'hook:seen' ] ] ] );
$calls['seen'] = [];
actionAs( $work, 'full@example.com', 'dashboard/tiles', [ 'tiles' => [ [ 'name' => 'hook:seen' ] ] ] );
check( '...and an answer is not kept: the data of a tile is read for each request', count( $calls['seen'] ) === 1 );

echo "\nnot signed in\n";

$refused = [];
foreach( [ 'dashboard/summary', 'dashboard/offer', 'dashboard/tiles' ] as $action ) {
	$refused[$action] = actionAs( $work, null, $action, [ 'tiles' => [ [ 'name' => 'tilescounted:a' ] ] ] );
	check( $action. ' with no session is refused, and no data is read', $refused[$action][0] !== 200 && ( $refused[$action][1]['tiles'] ?? null ) === null );
}
check( 'dashboard/offer and dashboard/tiles refuse as dashboard/summary does: the same status and body', json_encode( $refused['dashboard/offer'] ) === json_encode( $refused['dashboard/summary'] ) && json_encode( $refused['dashboard/tiles'] ) === json_encode( $refused['dashboard/summary'] ) );

// handlePost() asks for a session before it calls an action; the guard of the action itself is what holds where an earlier callback (the csrf guard) has refused the request
foreach( [ 'apiOffer', 'apiTiles' ] as $method ) {
	\Nino\Auth::loginUser( $work, 'full@example.com', $password );
	[ $status, $body ] = ninoCall( $work, [ Dashboard::class, $method ], [ 'tiles' => [ [ 'name' => 'tilescounted:a' ] ] ], null, 403 );
	check( $method. '() of a request an earlier callback has refused answers nothing: the status stays, there is no body', $status === 403 && $body === null );
	\Nino\Auth::logoutUser( $work );
	[ $status, $body ] = ninoCall( $work, [ Dashboard::class, $method ], [ 'tiles' => [ [ 'name' => 'tilescounted:a' ] ] ] );
	check( $method. '() called with no session is refused with the answer of summary(), and sends no tile', $status !== 200 && ( $body['tiles'] ?? null ) === null );
}

echo "\nThe tiles of the kernel - one for each type of elements, and the latest submissions\n";

// The kernel's own panels: the Elements panel is one of the workbench, the Submissions panel is there while the Form module is on
$kernel = $appData;
$kernel['/nino/modules'] = [ '\\Nino\\Modules\\Form' ];
$sandbox = ninoSandboxDir( $kernel );

@mkdir( $sandbox. '/private/elements', 0777, true );
@mkdir( $sandbox. '/private/data', 0777, true );

/** A type file of the shape the Types tab writes: its title, a model with one field that has a text per language, the uris of the elements and the title each has in de_DE */
$typeFile = static function( string $title, array $titles ): string {

	$uris = [ '*' => [] ];
	foreach( array_keys( $titles ) as $uri )
		$uris[(string) $uri] = [];

	$de = [];
	foreach( $titles as $uri => $text )
		if( $text !== null )
			$de[(string) $uri] = [ 'title' => $text ];

	return '<?php return '. var_export( [ 'title' => $title, 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ], '*' => $uris, 'de_DE' => $de ], true ). ';';
};

// p6 has no title (the list shows its uri), p7 spells markup and an entity, p8 starts with a slash: all of it is text
$posts = [ 'p1' => 'Post 1', 'p2' => 'Post 2', 'p3' => 'Post 3', 'p4' => 'Post 4', 'p5' => 'Post 5', 'p6' => null, 'p7' => '<b>Bold</b> &amp; "Co"', 'p8' => '/not/a/key' ];
file_put_contents( $sandbox. '/private/elements/posts.php', $typeFile( 'Posts stored', $posts ) );
// events holds one element that only the German bucket knows (an element needs data in one language to exist), blank holds none
file_put_contents( $sandbox. '/private/elements/events.php', '<?php return '. var_export( [ 'title' => 'Events stored', 'model' => [ 'title' => [ 'type' => 'string', 'locale' => true ] ], '*' => [ '*' => [] ], 'de_DE' => [ 'e1' => [ 'title' => 'Only German' ] ] ], true ). ';' );
file_put_contents( $sandbox. '/private/elements/blank.php', $typeFile( 'Blank stored', [] ) );
file_put_contents( $sandbox. '/private/elements/under_score.php', $typeFile( 'Under', [ 'u1' => 'U' ] ) );

// The title of a type in the interface language is a fill of the workbench: posts has one (so its file is not opened for the title), events has none and shows its stored title
\Nino\Html::addFills( $kernel, [ '[[/_admin/elements/type/posts/title]]' => 'Posts (fill)' ], 'de_DE' );

// The submissions of the contact form, as \Nino\Form::record() stores them: every value escaped, the oldest first. s5 is an entry from before ids
$escape = static fn( string $text ): string => htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE );
$long = str_repeat( 'äöü ', 120 );
$entry = static fn( string $id, string $date, array $values ): array => [ 'id' => $id, 'date' => $date, 'form' => 'contact' ] + array_map( $escape, $values ) + [ 'ip' => '203.0.113.9' ];
$submissions = [
	$entry( '1000000000000001', '2026-11-20 09:00:00', [ 'name' => 'Old Olga', 'email' => 'olga@example.com', 'cat' => 'General', 'message' => 'Oldest' ] ),
	$entry( '1000000000000002', '2026-12-01 09:00:00', [ 'name' => 'Second', 'email' => 'second@example.com', 'cat' => 'General', 'message' => 'Second text' ] ),
	$entry( '1000000000000003', '2026-12-05 09:00:00', [ 'name' => 'Third', 'email' => 'third@example.com', 'cat' => 'General', 'message' => 'Third text' ] ),
	$entry( '1000000000000004', '2026-12-09 09:00:00', [ 'name' => 'Fourth', 'email' => 'fourth@example.com', 'cat' => 'General', 'message' => $long ] ),
	[ 'date' => '2026-12-10 09:00:00', 'name' => $escape( '/slash sender' ), 'email' => $escape( 'fifth@example.com' ), 'cat' => 'General', 'message' => $escape( 'Fifth text' ), 'ip' => '203.0.113.9' ],
	$entry( '1000000000000006', '2026-12-11 09:00:00', [ 'name' => '', 'email' => 'only-mail@example.com', 'cat' => '', 'message' => 'Sixth text' ] ),
	$entry( '1000000000000007', '2026-12-12 09:00:00', [ 'name' => 'Ann <b>Bold</b> & Co', 'email' => 'ann@example.com', 'cat' => 'General', 'message' => "Line one\n\n  Line  <i>two</i> &amp; more\t<script>alert(1)</script>end" ] ),
];
file_put_contents( $sandbox. '/private/data/forms.2026-11.php', '<?php return '. var_export( [ $submissions[0] ], true ). ';' );
file_put_contents( $sandbox. '/private/data/forms.2026-12.php', '<?php return '. var_export( array_slice( $submissions, 1 ), true ). ';' );

$accounts = [
	'full'			=> [ '/*' ],
	'door'			=> [ \Nino\Modules\Elements\Admin::MANAGE_PERM ],
	'updater'		=> [ \Nino\Modules\Elements\Admin::MANAGE_PERM, '/_admin/elements/posts/update/*' ],
	'poster'		=> [ \Nino\Modules\Elements\Admin::MANAGE_PERM, '/_admin/elements/posts/*' ],
	'nodoor'		=> [ '/_admin/elements/posts/*' ],
	'viewer'		=> [ \Nino\Modules\Form\Admin::VIEW_PERM ],
	'nobody'		=> [ '/_admin/something/else' ],
];
foreach( $accounts as $mail => $perms )
	ninoUser( $kernel, $mail. '@kernel.example.com', $perms );

/** Signs in as $mail and answers the data of $asked ( name => options ), the previous login as given (null for a session that holds none) */
function kernelTiles( array &$kernel, string $mail, array $asked, int|null $previous = null ): array {

	global $password;
	\Nino\Auth::loginUser( $kernel, $mail. '@kernel.example.com', $password );
	\Nino\Runtime::setSessionValue( $kernel, './nino/auth/previous', $previous );
	unset( $kernel['./nino/filesystem/cache'], $kernel['./nino/elements/cache'] );
	ninoWarnings();

	$answer = Dashboard::tiles( $kernel, array_map( static fn( string $name, array $options ): array => [ 'name' => $name, 'options' => $options ], array_keys( $asked ), $asked ) );

	return [ $answer, ninoWarnings() ];
}

/** The names the account is offered of the kernel's own tiles */
function kernelOffer( array &$kernel, string $mail ): array {

	global $password;
	\Nino\Auth::loginUser( $kernel, $mail. '@kernel.example.com', $password );
	ninoWarnings();

	return array_values( array_filter( array_column( Dashboard::offer( $kernel ), 'name' ), static fn( string $name ): bool => str_starts_with( $name, 'elements:' ) || $name === 'submissions:latest' ) );
}

$allKernel = [ 'elements:blank', 'elements:events', 'elements:posts', 'submissions:latest' ];

echo "\nthe right of each tile is the right of its list - the smallest right sees exactly its tiles\n";

foreach( [
	'full'		=> $allKernel,
	'door'		=> [ 'elements:blank', 'elements:events', 'elements:posts' ],
	'updater'	=> [ 'elements:blank', 'elements:events', 'elements:posts' ],
	'poster'	=> [ 'elements:blank', 'elements:events', 'elements:posts' ],
	'viewer'	=> [ 'submissions:latest' ],
	'nodoor'	=> [],
	'nobody'	=> [],
] as $mail => $expected ) {
	$offered = kernelOffer( $kernel, $mail );
	sort( $offered );
	check( $mail. ': is offered '. ( $expected === [] ? 'none of the kernel\'s tiles' : implode( ', ', $expected ) ), $offered === $expected );
}
check( 'the title of a type is the offer\'s label, in the language of the interface: the fill where a type has one, the title it stores where it has none, and never a key', ( function() use ( &$kernel ): bool {
	\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $GLOBALS['password'] );
	$labels = array_column( array_filter( Dashboard::offer( $kernel ), static fn( array $entry ): bool => str_starts_with( $entry['name'], 'elements:' ) ), 'label', 'name' );
	return $labels === [ 'elements:blank' => 'Blank stored', 'elements:events' => 'Events stored', 'elements:posts' => 'Posts (fill)' ];
} )() );
check( 'a type whose name is no slug (an underscore) is offered no tile, and the offer raises no warning for it', ( function() use ( &$kernel ): bool {
	\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $GLOBALS['password'] );
	ninoWarnings();
	$names = array_column( Dashboard::offer( $kernel ), 'name' );
	return in_array( 'elements:under_score', $names, true ) === false && in_array( 'elements:under-score', $names, true ) === false && ninoWarnings() === [];
} )() );

$offer = ( function() use ( &$kernel ): array {
	\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $GLOBALS['password'] );
	return array_column( Dashboard::offer( $kernel ), null, 'name' );
} )();
check( 'a tile of a type offers the option rows, an int from 0 to the most a tile shows, that shows the most by default', ( $offer['elements:posts']['options']['rows'] ?? [] )['kind'] === 'int' && $offer['elements:posts']['options']['rows']['min'] === 0
	&& $offer['elements:posts']['options']['rows']['max'] === Dashboard::ROWS && $offer['elements:posts']['options']['rows']['default'] === Dashboard::ROWS && $offer['elements:posts']['kind'] === 'stock' );
check( '...the latest submissions are a todo tile with the option names, a bool that is on by default', $offer['submissions:latest']['kind'] === 'todo' && array_keys( $offer['submissions:latest']['options'] ) === [ 'names' ]
	&& $offer['submissions:latest']['options']['names']['kind'] === 'bool' && $offer['submissions:latest']['options']['names']['default'] === true );
check( '...the missing text keys and the missing image slots are todo tiles, under the name their plain tile had', ( $offer['keys:summary']['kind'] ?? '' ) === 'todo' && ( $offer['slots:summary']['kind'] ?? '' ) === 'todo' );
check( '...and the summary of the dashboard still draws each of them as the tile of its panel, with the count', ( function() use ( &$kernel ): bool {
	\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $GLOBALS['password'] );
	$tiles = array_column( Dashboard::tiles( $kernel, [ [ 'name' => 'keys:summary' ], [ 'name' => 'slots:summary' ] ] ), null, 'name' );
	return ( $tiles['keys:summary']['count'] ?? null ) !== null && ( $tiles['slots:summary']['count'] ?? null ) !== null && $tiles['keys:summary']['kind'] === 'todo';
} )() );

// A tile that is not allowed answers as a name that does not exist, and its data is not read: the files of the data are not opened (the cache of the
// filesystem holds each file a request read)
foreach( [ 'nodoor', 'nobody', 'viewer' ] as $mail ) {
	[ $answer, $warnings ] = kernelTiles( $kernel, $mail, [ 'elements:posts' => [], 'elements:events' => [] ] );
	[ $unknown ] = kernelTiles( $kernel, $mail, [ 'elements:nosuch' => [] ] );
	check( $mail. ': the tiles of the types are left out of tiles(), like a name that does not exist, with no warning, and their files are not read', $answer === [] && $unknown === [] && $warnings === []
		&& isset( $kernel['./nino/filesystem/cache']['/elements/posts.php'] ) === false );
}
foreach( [ 'nodoor', 'nobody', 'door' ] as $mail ) {
	[ $answer, $warnings ] = kernelTiles( $kernel, $mail, [ 'submissions:latest' => [] ], 1 );
	check( $mail. ': the latest submissions are left out of tiles() with no warning, and no month file is read', $answer === [] && $warnings === [] && array_filter( array_keys( $kernel['./nino/filesystem/cache'] ?? [] ), static fn( string $file ): bool => str_starts_with( $file, '/data/forms.' ) ) === [] );
}
[ $answer ] = kernelTiles( $kernel, 'door', [ 'elements:posts' => [] ] );
check( 'with the right the files are read: the same probe sees the type file in the cache', isset( $kernel['./nino/filesystem/cache']['/elements/posts.php'] ) === true && array_keys( $answer ) === [ 'elements:posts' ] );

echo "\nelements:<type> - the number, the last five, the links\n";

[ $answer, $warnings ] = kernelTiles( $kernel, 'full', [ 'elements:posts' => [], 'elements:events' => [], 'elements:blank' => [] ] );
$posts = $answer['elements:posts'] ?? [];
check( 'the tile of a type answers its key, its label, the count and the rows, in the shape of tile(), and raises no warning', $warnings === [] && ( $posts['key'] ?? '' ) === 'posts' && ( $posts['perm'] ?? '' ) === \Nino\Modules\Elements\Admin::MANAGE_PERM
	&& array_keys( $posts ) === [ 'name', 'key', 'label', 'count', 'kind', 'action', 'more', 'figures', 'rows', 'series', 'options', 'perm' ] );
check( '...the count is the number of elements of the type, 0 for a type with none, and an element that only a language holds counts and is a row', $posts['count'] === '8' && $answer['elements:blank']['count'] === '0' && $answer['elements:blank']['rows'] === []
	&& $answer['elements:events']['count'] === '1' && array_column( $answer['elements:events']['rows'], 'label' ) === [ 'Only German' ] );
check( '...the rows are the last made, the newest first, at most as many as the tile shows: the end of the file in reverse', array_column( $posts['rows'], 'address' ) === array_map( static fn( string $uri ): string => \Nino\AdminAddress::of( 'elements', [ 'posts', $uri ] ), [ 'p8', 'p7', 'p6', 'p5', 'p4' ] ) );
check( '...each row is a title as the list shows it - a title that spells markup, an entity or a slash is that text, an element with no title shows its uri with a slash first', array_column( $posts['rows'], 'label' ) === [ '/not/a/key', '<b>Bold</b> &amp; "Co"', '/p6', 'Post 5', 'Post 4' ] );
check( '...the row has no hint, tail or mark', array_reduce( $posts['rows'], static fn( bool $all, array $row ): bool => $all && $row['hint'] === '' && $row['tail'] === '' && $row['mark'] === '', true ) );
check( '...more is the list of the type, new the blank form of it - addresses AdminAddress builds', $posts['more']['address'] === \Nino\AdminAddress::of( 'elements', [ 'posts' ] ) && $posts['action']['address'] === \Nino\AdminAddress::of( 'elements', [ 'posts', \Nino\AdminAddress::word( 'new' ) ] )
	&& str_ends_with( $posts['action']['address'], '/@new' ) );
check( '...a label of the tile\'s links is a key of the workbench that has a text', ( function() use ( $posts ): bool {
	$fills = array_merge( include __DIR__. '/../_admin/Nino/Modules/Elements/text/de_DE.php', include __DIR__. '/../_admin/Nino/Modules/Dashboard/text/de_DE.php' );
	foreach( [ $posts['action']['label'], $posts['more']['label'], $posts['options']['rows']['label'] ] as $key )
		if( str_starts_with( $key, '/' ) === false || trim( (string) ( $fills['[['. $key. ']]'] ?? '' ) ) === '' )
			return false;
	return true;
} )() );

foreach( [ 0 => [], 1 => [ 'p8' ], 3 => [ 'p8', 'p7', 'p6' ], 5 => [ 'p8', 'p7', 'p6', 'p5', 'p4' ] ] as $rows => $uris ) {
	[ $answer ] = kernelTiles( $kernel, 'full', [ 'elements:posts' => [ 'rows' => $rows ] ] );
	check( 'the option rows = '. $rows. ' shows '. $rows. ' rows, the newest first', count( $answer['elements:posts']['rows'] ) === $rows && array_map( static fn( array $row ): string => basename( $row['address'] ), $answer['elements:posts']['rows'] ) === $uris
		&& $answer['elements:posts']['count'] === '8' );
}
foreach( [ 'over the most' => 9, 'under zero' => -1, 'a string' => '2', 'a float' => 2.0, 'a bool' => true, 'null' => null, 'an array' => [ 2 ] ] as $kind => $value ) {
	[ $answer ] = kernelTiles( $kernel, 'full', [ 'elements:posts' => [ 'rows' => $value ] ] );
	check( 'the option rows as '. $kind. ' is the default: the most a tile shows', count( $answer['elements:posts']['rows'] ) === Dashboard::ROWS );
}

echo "\nelements:<type> - the link to a new element only where the account may add one\n";

foreach( [ 'full' => [ true, true ], 'door' => [ true, true ], 'poster' => [ true, false ], 'updater' => [ false, false ] ] as $mail => [ $mayPosts, $mayEvents ] ) {
	[ $answer ] = kernelTiles( $kernel, $mail, [ 'elements:posts' => [], 'elements:events' => [] ] );
	check( $mail. ': new is there for posts '. ( $mayPosts ? 'and' : 'not' ). ' for events '. ( $mayEvents ? 'and' : 'not' ), ( $answer['elements:posts']['action'] !== null ) === $mayPosts && ( $answer['elements:events']['action'] !== null ) === $mayEvents
		&& $answer['elements:posts']['more'] !== null );
}
[ $answer ] = kernelTiles( $kernel, 'nodoor', [ 'elements:posts' => [] ] );
check( 'an account that may add elements of a type and has no door has no tile of it: the right to add is no right to read', $answer === [] && \Nino\Elements::mayInsert( $kernel, 'posts' ) === true );
// The collector checks the door before it calls data(); data() asks it once more, since mayInsert() alone is true for an account that has no door
$direct = \Nino\Modules\Elements\Admin::dashboardTiles( $kernel, [] )['elements:posts']['data']( $kernel, [ 'rows' => 1 ] );
check( '...and the data of the tile, asked for by that account directly, offers no link to a new element', is_array( $direct ) === true && array_key_exists( 'action', $direct ) === false );

echo "\nsubmissions:latest - the count since the login before, the rows, the names\n";

$since = static fn( string $date ): int => (int) strtotime( $date );

[ $answer, $warnings ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], $since( '2026-12-09 12:00:00' ) );
$latest = $answer['submissions:latest'] ?? [];
check( 'the tile answers its key, label, kind todo, perm, a count and rows, and raises no warning', $warnings === [] && ( $latest['key'] ?? '' ) === 'latest' && $latest['kind'] === 'todo' && $latest['perm'] === \Nino\Modules\Form\Admin::VIEW_PERM && $latest['action'] === null
	&& array_keys( $latest ) === [ 'name', 'key', 'label', 'count', 'kind', 'action', 'more', 'figures', 'rows', 'series', 'options', 'perm' ] );
check( '...the count is the submissions that came in after the login before this one', $latest['count'] === '3' );
check( '...the rows are the five newest, the newest first, each with an address to the submission the panel opens', array_column( $latest['rows'], 'address' ) === [
	\Nino\AdminAddress::of( 'submissions', [ '1000000000000007' ] ), \Nino\AdminAddress::of( 'submissions', [ '1000000000000006' ] ), '', \Nino\AdminAddress::of( 'submissions', [ '1000000000000004' ] ), \Nino\AdminAddress::of( 'submissions', [ '1000000000000003' ] ) ] );
check( '...more is the submissions panel', $latest['more']['address'] === \Nino\AdminAddress::of( 'submissions' ) );

[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], $since( '2026-12-10 09:00:00' ) );
check( 'a submission of the very second of the login before is not new', $answer['submissions:latest']['count'] === '2' );
[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], $since( '2027-01-01 00:00:00' ) );
check( 'a login after every submission counts none: "0", still a count', $answer['submissions:latest']['count'] === '0' );
[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], 1 );
check( 'a login long before counts them all', $answer['submissions:latest']['count'] === (string) count( $submissions ) );
foreach( [ 'the first login of an account (0)' => 0, 'a session that holds none (null)' => null ] as $kind => $previous ) {
	[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], $previous );
	check( 'with '. $kind. ' the tile has no count at all - not "all of them" - and still its rows', $answer['submissions:latest']['count'] === null && count( $answer['submissions:latest']['rows'] ) === 5 );
}

[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [] ], 1 );
$rows = $answer['submissions:latest']['rows'];
check( 'a sender is the first field with a value that is neither the mail nor the text: the text as typed - markup is that text, an entity is read once (a text that spells &amp; says it) - with the white space collapsed', $rows[0]['label'] === 'Ann <b>Bold</b> & Co'
	&& $rows[0]['hint'] === 'Line one Line <i>two</i> &amp; more <script>alert(1)</script>end' );
check( '...one that has none shows the mail (the table takes the next field with a value, here none)', $rows[1]['label'] === 'only-mail@example.com' && $rows[1]['hint'] === 'Sixth text' );
check( '...a sender that starts with a slash is that text, an entry before ids has no address', $rows[2]['label'] === '/slash sender' && $rows[2]['hint'] === 'Fifth text' && $rows[2]['address'] === '' );
check( '...no row holds a line break, a tab or a run of white space', array_reduce( $rows, static fn( bool $all, array $row ): bool => $all && preg_match( '/[\r\n\t]|  /', $row['label']. $row['hint'] ) !== 1, true ) );
check( '...a text longer than a hint is cut at a character and stays valid text', mb_strlen( $rows[3]['hint'] ) <= Dashboard::HINT && mb_strlen( $rows[3]['hint'] ) > Dashboard::HINT - 4 && mb_check_encoding( $rows[3]['hint'], 'UTF-8' ) === true
	&& str_starts_with( $rows[3]['hint'], 'äöü äöü' ) );
check( '...the tail is the moment as the workbench writes it, in the language of the interface', $rows[0]['tail'] === \Nino\Format::datetime( $kernel, '2026-12-12 09:00:00' ) && $rows[0]['tail'] !== '' && $rows[0]['tail'] !== '2026-12-12 09:00:00' );
$english = $kernel;
$english['./nino/locales/current'] = 'en_US';
\Nino\Auth::loginUser( $english, 'viewer@kernel.example.com', $password );
$englishRows = Dashboard::tiles( $english, [ [ 'name' => 'submissions:latest' ] ] )['submissions:latest']['rows'];
check( '...and that language is the one of the session: English gives another text than German', $englishRows[0]['tail'] === \Nino\Format::datetime( $english, '2026-12-12 09:00:00' ) && $englishRows[0]['tail'] !== $rows[0]['tail'] );

echo "\nsubmissions:latest - the option names is decided by the server\n";

foreach( [ 'false' => false ] as $kind => $value ) {
	[ $answer, $warnings ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [ 'names' => $value ] ], $since( '2026-12-09 12:00:00' ) );
	$body = json_encode( $answer );
	check( 'names '. $kind. ': no row, and the count and the link to the panel are there', $answer['submissions:latest']['rows'] === [] && $answer['submissions:latest']['count'] === '3' && $answer['submissions:latest']['more'] !== null && $warnings === [] );
	check( '...nothing a person wrote is anywhere in the answer: no sender, no mail, no text, no id', array_reduce( [ 'Ann', 'Bold', 'only-mail', 'example.com', 'Line', 'slash', 'Fifth', 'Sixth', 'äöü', '100000000000000' ], static fn( bool $all, string $needle ): bool => $all && str_contains( $body, $needle ) === false, true ) );
}
foreach( [ 'a string' => 'no', 'a number' => 0, 'null' => null, 'an array' => [ false ] ] as $kind => $value ) {
	[ $answer ] = kernelTiles( $kernel, 'viewer', [ 'submissions:latest' => [ 'names' => $value ] ], null );
	check( 'names as '. $kind. ' is the default, which shows the rows', count( $answer['submissions:latest']['rows'] ) === 5 );
}

echo "\nthe tiles of the kernel and the other ways to a tile\n";

$withoutForm = $kernel;
$withoutForm['/nino/modules'] = [];
\Nino\Auth::loginUser( $withoutForm, 'full@kernel.example.com', $password );
$offeredWithout = array_column( Dashboard::offer( $withoutForm ), 'name' );
check( 'with the Form module off its panel is gone and so is its tile, the tiles of the types stay', in_array( 'submissions:latest', $offeredWithout, true ) === false && in_array( 'elements:posts', $offeredWithout, true ) === true
	&& array_key_exists( 'submissions', \Nino\Admin\Admin::allPanels( $withoutForm ) ) === false );
[ $gone ] = ( function() use ( &$withoutForm ): array { ninoWarnings(); return [ Dashboard::tiles( $withoutForm, [ [ 'name' => 'submissions:latest' ] ] ) ]; } )();
check( '...and asking for it answers as for a name that does not exist', $gone === [] );

// A feature's callback may not name a panel as its source, a panel of the kernel included: the tiles of a panel are the panel's. The kernel's own are the one exception, and
// a name of the kernel's own stays with the kernel where a callback declares it after
\Nino\Callbacks::removeCallbacks( $kernel, Dashboard::TILES );
\Nino\Callbacks::registerCallback( $kernel, Dashboard::TILES, static fn( array &$appData, array $offered ): array => array_replace( $offered, [
	'elements:fake' => [ 'label' => 'Fake', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [ 'count' => 1 ] ],
	'submissions:fake' => [ 'label' => 'Fake', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [ 'count' => 1 ] ],
	'elements:posts' => [ 'label' => 'Taken', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [ 'count' => 99 ] ],
	'feature:own' => [ 'label' => 'Own', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [ 'count' => 5 ] ],
] ) );
ninoUser( $kernel, 'seer@kernel.example.com', [ '/_admin/hook/seen', \Nino\Modules\Elements\Admin::MANAGE_PERM ] );
\Nino\Auth::loginUser( $kernel, 'seer@kernel.example.com', $password );
ninoWarnings();
$names = array_column( Dashboard::offer( $kernel ), 'name' );
$warnings = ninoWarnings();
check( 'a callback of a feature that names the panel of the kernel as its source is left out, named in a warning each; one of another source stays', in_array( 'elements:fake', $names, true ) === false && in_array( 'submissions:fake', $names, true ) === false
	&& in_array( 'feature:own', $names, true ) === true && count( array_filter( $warnings, static fn( string $line ): bool => str_contains( $line, 'fake' ) ) ) === 2 );
[ $answer, $warnings ] = kernelTiles( $kernel, 'seer', [ 'elements:posts' => [] ] );
check( '...the name of a tile of the kernel is the kernel\'s: a callback that declares it too is named in a warning, and the tile is the one it was', $answer['elements:posts']['label'] === 'Posts (fill)' && $answer['elements:posts']['count'] === '8'
	&& count( array_filter( $warnings, static fn( string $line ): bool => str_contains( $line, "'elements:posts'" ) ) ) === 1 );
\Nino\Callbacks::removeCallbacks( $kernel, Dashboard::TILES );

echo "\nsubmissions:latest - who wrote it, for any order of fields and for fields a form does not declare\n";

// A form that asks the mail first, and one entry of the contact form that holds a field the form does not declare (an entry of an older form)
$ordered = $kernel;
$ordered[ \Nino\Form::FORMS ] = [ \Nino\Form::DEFAULT_FORM, [ 'key' => 'ordered', 'name' => 'Ordered', 'to' => '', 'subject' => '', 'confirm' => false, 'ownerTemplate' => '/templates/mail-owner', 'userTemplate' => '/templates/mail-user',
	'fields' => [ [ 'name' => 'email', 'label' => 'Mail', 'type' => 'email', 'required' => true, 'options' => [] ], [ 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'options' => [] ],
	[ 'name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'options' => [] ] ] ] ];
$extra = [
	[ 'id' => '3000000000000001', 'date' => '2030-01-01 09:00:00', 'form' => 'ordered' ] + array_map( $escape, [ 'email' => 'order@example.com', 'name' => 'Orla', 'message' => 'Preis <100 Euro, wir sind 12 Leute' ] ) + [ 'ip' => '203.0.113.9' ],
	[ 'id' => '3000000000000002', 'date' => '2030-01-02 09:00:00', 'form' => 'contact' ] + array_map( $escape, [ 'name' => '', 'email' => 'x@example.com', 'cat' => '', 'message' => 'I <3 it', 'nick' => 'Nick' ] ) + [ 'ip' => '203.0.113.9' ],
	[ 'id' => '3000000000000003', 'date' => '2030-01-03 09:00:00', 'form' => 'contact' ] + array_map( $escape, [ 'name' => '<b>Bold</b>', 'email' => 'y@example.com', 'cat' => '', 'message' => '&lt;i&gt; typed as it is' ] ) + [ 'ip' => '203.0.113.9' ],
];
file_put_contents( $sandbox. '/private/data/forms.2030-01.php', '<?php return '. var_export( $extra, true ). ';' );
[ $answer ] = kernelTiles( $ordered, 'viewer', [ 'submissions:latest' => [] ], null );
$rows = $answer['submissions:latest']['rows'];
check( 'a form that asks for the mail first: the sender is the name, never the mail, and the text is the text', $rows[2]['label'] === 'Orla' && $rows[2]['hint'] === 'Preis <100 Euro, wir sind 12 Leute' );
check( 'a field that the form does not declare is read too: where every declared field is empty it is the sender', $rows[1]['label'] === 'Nick' && $rows[1]['hint'] === 'I <3 it' );
check( 'a text that spells markup or an entity is that text: nothing is cut at a <, nothing is read twice', $rows[0]['label'] === '<b>Bold</b>' && $rows[0]['hint'] === '&lt;i&gt; typed as it is' );
unlink( $sandbox. '/private/data/forms.2030-01.php' );
unset( $kernel['./nino/filesystem/cache'] );

echo "\nthe tiles of the kernel are declared before the callbacks of features\n";

\Nino\Callbacks::removeCallbacks( $kernel, Dashboard::TILES );
\Nino\Callbacks::registerCallback( $kernel, Dashboard::TILES, static fn( array &$appData, array $offered ): array => $offered + [ 'early:one' => [ 'label' => 'Early', 'perm' => '/_admin/hook/seen', 'data' => static fn(): array => [ 'count' => 1 ] ] ] );
\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $password );
$names = array_column( Dashboard::offer( $kernel ), 'name' );
check( 'in the offer the declarations of the kernel stand in front of those of a feature, whichever way they sort', array_search( 'elements:posts', $names, true ) !== false && array_search( 'submissions:latest', $names, true ) !== false
	&& array_search( 'early:one', $names, true ) !== false && max( array_search( 'elements:posts', $names, true ), array_search( 'submissions:latest', $names, true ) ) < array_search( 'early:one', $names, true ) );
\Nino\Callbacks::removeCallbacks( $kernel, Dashboard::TILES );

echo "\ndashboard/summary - the tiles of the kernel add nothing to it\n";

\Nino\Auth::loginUser( $kernel, 'full@kernel.example.com', $password );
[ $status, $body ] = ninoCall( $kernel, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
$panels = array_column( $body['tiles'] ?? [], 'panel' );
check( 'dashboard/summary answers 200 and the tile of every panel with a summary(), as before: no panel is added for a tile of the kernel, and none of its tiles is in the list', $status === 200
	&& in_array( 'elements', $panels, true ) === false && count( array_filter( $body['tiles'], static fn( array $tile ): bool => array_keys( $tile ) !== [ 'panel', 'value', 'label', 'kind' ] ) ) === 0
	&& json_encode( array_values( array_filter( $body['tiles'], static fn( array $tile ): bool => $tile['panel'] === 'submissions' ) ) ) === json_encode( [ [ 'panel' => 'submissions', 'value' => '7', 'label' => '/_admin/dashboard/label/submissions', 'kind' => 'stock' ] ] ) );
$kinds = array_column( $body['tiles'], 'kind', 'panel' );
check( '...the missing text keys and the missing image slots are sent as things to do, every other panel of the kernel as stock', ( $kinds['keys'] ?? '' ) === 'todo' && ( $kinds['slots'] ?? '' ) === 'todo'
	&& array_keys( array_filter( $kinds, static fn( string $kind ): bool => $kind === 'todo' ) ) === [ 'keys', 'slots' ] && count( $kinds ) === count( $body['tiles'] ) );
check( '...and the answer carries nothing of the new tiles: no row, no name of a tile, no sender anywhere', str_contains( json_encode( $body ), 'Ann' ) === false && str_contains( json_encode( $body ), 'submissions:latest' ) === false && str_contains( json_encode( $body ), 'elements:posts' ) === false );

echo "\nthe tiles of the kernel through the actions\n";

\Nino\Auth::loginUser( $kernel, 'viewer@kernel.example.com', $password );
\Nino\Runtime::setSessionValue( $kernel, './nino/auth/previous', $since( '2026-12-09 12:00:00' ) );
ninoWarnings();
[ $status, $body ] = ninoCall( $kernel, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'tiles' => [ [ 'name' => 'submissions:latest', 'options' => [ 'names' => false ] ], [ 'name' => 'elements:posts' ] ] ], 'dashboard/tiles' );
check( 'dashboard/tiles for the account that holds only the right to read submissions answers the one tile, with no sender in the body, and not the tile of the type', $status === 200 && array_column( $body['tiles'], 'name' ) === [ 'submissions:latest' ]
	&& $body['tiles'][0]['rows'] === [] && $body['tiles'][0]['count'] === '3' && str_contains( json_encode( $body ), 'Ann' ) === false && ninoWarnings() === [] );
[ $status, $body ] = ninoCall( $kernel, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'tiles' => [ [ 'name' => 'submissions:latest' ] ] ], 'dashboard/tiles' );
check( '...and with the option on the sender is the one the table shows', $status === 200 && $body['tiles'][0]['rows'][0]['label'] === 'Ann <b>Bold</b> & Co' );

\Nino\Auth::loginUser( $kernel, 'door@kernel.example.com', $password );
[ $status, $body ] = ninoCall( $kernel, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/offer' );
check( 'dashboard/offer for the account that holds only the door lists the tiles of the types and not the submissions', $status === 200 && in_array( 'elements:posts', array_column( $body['tiles'], 'name' ), true ) === true && in_array( 'submissions:latest', array_column( $body['tiles'], 'name' ), true ) === false );

echo "\na declared tile may replace a tile of the kernel, for the accounts that see it\n";

$replacerPerm = '/_admin/hook/replacer';
ninoUser( $kernel, 'both@kernel.example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM, $replacerPerm ] );
ninoUser( $kernel, 'rep@kernel.example.com', [ $replacerPerm ] );
$reads = new ArrayObject( [ 'rep' => 0, 'second' => 0 ] );
$replacing = static function( array $declarations ) use ( &$kernel ): void {
	\Nino\Callbacks::removeCallbacks( $kernel, Dashboard::TILES );
	foreach( $declarations as $declare )
		\Nino\Callbacks::registerCallback( $kernel, Dashboard::TILES, static function( array &$appData, array $offered ) use ( $declare ): array { return $offered + $declare; } );
};
$declaration = fn( string $count, mixed $replaces = 'elements:events', string $perm = '/_admin/hook/replacer' ): array => [ 'label' => 'Replacer', 'perm' => $perm ] + ( $replaces === null ? [] : [ 'replaces' => $replaces ] ) + [
	'data' => static function( array &$appData, array $options ) use ( $count, $reads ): array { $reads[$count]++; return [ 'count' => 9 ]; } ];

$replacing( [ [ 'rep:events' => $declaration( 'rep' ) ] ] );
$offered = kernelOffer( $kernel, 'both' );
check( 'an account that sees both the replacing tile and the tile of the kernel is offered the replacing one and not the tile it replaces', in_array( 'elements:events', $offered, true ) === false && in_array( 'elements:posts', $offered, true ) === true
	&& in_array( 'rep:events', array_column( Dashboard::offer( $kernel ), 'name' ), true ) === true );
check( '...and its offer entries have the keys name, label, kind, options, perm and replaces', array_reduce( Dashboard::offer( $kernel ), static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options', 'perm', 'replaces' ], true ) );
$replacingEntries = array_column( Dashboard::offer( $kernel ), 'replaces', 'name' );
check( '...the replacing tile names the tile it replaces and the tiles of the kernel name none', ( $replacingEntries['rep:events'] ?? null ) === 'elements:events' && array_diff_key( array_filter( $replacingEntries, static fn( string $replaces ): bool => $replaces !== '' ), [ 'rep:events' => 1 ] ) === []
	&& array_column( Dashboard::offer( $kernel ), 'perm', 'name' )['rep:events'] === $replacerPerm && array_column( Dashboard::offer( $kernel ), 'perm', 'name' )['elements:posts'] === \Nino\Modules\Elements\Admin::MANAGE_PERM );
$reads['rep'] = 0;
[ $answer, $warnings ] = kernelTiles( $kernel, 'both', [ 'elements:events' => [], 'rep:events' => [], 'elements:posts' => [] ] );
check( 'tiles() answers the replacing tile, the name that is replaced as one that does not exist, and the rest', array_keys( $answer ) === [ 'rep:events', 'elements:posts' ] && $reads['rep'] === 1 && $warnings === [] );
[ $unknown ] = kernelTiles( $kernel, 'both', [ 'elements:nothing' => [] ] );
[ $replacedOnly ] = kernelTiles( $kernel, 'both', [ 'elements:events' => [] ] );
check( '...a replaced name answers as an unknown one', json_encode( $replacedOnly ) === json_encode( $unknown ) );

check( 'an account that holds the right of the tile of the kernel and not of the replacing one keeps the tile of the kernel', in_array( 'elements:events', kernelOffer( $kernel, 'door' ), true ) === true && in_array( 'rep:events', array_column( Dashboard::offer( $kernel ), 'name' ), true ) === false );
$reads['rep'] = 0;
[ $answer ] = kernelTiles( $kernel, 'door', [ 'elements:events' => [], 'rep:events' => [] ] );
check( '...its tiles() has the tile of the kernel only, and the data of the replacing tile is never read for it', array_keys( $answer ) === [ 'elements:events' ] && $reads['rep'] === 0 );
[ $answer ] = kernelTiles( $kernel, 'rep', [ 'elements:events' => [], 'rep:events' => [] ] );
check( 'an account that holds only the right of the replacing tile has it and not the tile of the kernel', array_keys( $answer ) === [ 'rep:events' ] );

foreach( [ 'a tile of a feature' => 'other:thing', 'a tile of a panel' => 'tilescounted:a', 'a name that is unknown' => 'nothing:here', 'a name that is no text' => 5 ] as $what => $target ) {

	$replacing( [ [ 'other:thing' => $declaration( 'second', null ) ], [ 'rep:events' => $declaration( 'rep', $target ) ] ] );
	ninoWarnings();
	\Nino\Auth::loginUser( $kernel, 'both@kernel.example.com', $password );
	$names = array_column( Dashboard::offer( $kernel ), 'name' );
	$warnings = ninoWarnings();
	check( 'a tile that replaces '. $what. ' is named in a warning, the field is ignored and the tile stays', in_array( 'rep:events', $names, true ) === true && in_array( 'elements:events', $names, true ) === true && count( array_filter( $warnings, static fn( string $line ): bool => str_contains( $line, 'rep:events' ) ) ) === 1 );
}

$replacing( [ [ 'rep:events' => $declaration( 'rep' ) ], [ 'second:events' => $declaration( 'second' ) ] ] );
ninoWarnings();
\Nino\Auth::loginUser( $kernel, 'both@kernel.example.com', $password );
$names = array_column( Dashboard::offer( $kernel ), 'name' );
$warnings = ninoWarnings();
check( 'two tiles that replace the same tile: the first wins, the second is named in a warning and stays as a tile of its own', in_array( 'elements:events', $names, true ) === false && in_array( 'rep:events', $names, true ) === true && in_array( 'second:events', $names, true ) === true
	&& count( $warnings ) === 1 && str_contains( $warnings[0], 'second:events' ) );
$replacing( [] );

echo "\nreplacements - which tile stands in for which, asked of no panel\n";

check( 'with no declaration that replaces a tile there is no replacement', Dashboard::replacements( $kernel ) === [] );

$replacing( [ [ 'rep:events' => $declaration( 'rep' ) ], [ 'second:posts' => $declaration( 'second', 'elements:posts' ) ] ] );
$counting = $kernel;
$counting['/nino/modules'] = [ '\\Nino\\Modules\\Form', 'TilesSmokeOfferModule' ];
$summaries = [ TilesSmokeCountedPanel::$asked, TilesSmokeGuardedPanel::$asked ];
$maps = [];

foreach( [ 'both', 'rep', 'door' ] as $who ) {
	\Nino\Auth::loginUser( $counting, $who. '@kernel.example.com', $password );
	$maps[$who] = Dashboard::replacements( $counting );
}
\Nino\Auth::logoutUser( $counting );
$maps['visitor'] = Dashboard::replacements( $counting );

check( 'replacements() answers replaced name => replacing name, for each declaration that names one', $maps['both'] === [ 'elements:events' => 'rep:events', 'elements:posts' => 'second:posts' ] );
check( '...whatever the account may see: the account that holds the right of the replacing tile, the one that holds only the tile of the kernel and a visitor get the same map', count( array_unique( array_map( 'json_encode', $maps ) ) ) === 1 );
check( '...and no summary() of a panel is asked for it, of the panels the account may use or of those it may not', [ TilesSmokeCountedPanel::$asked, TilesSmokeGuardedPanel::$asked ] === $summaries );
Dashboard::offer( $counting );
check( '...where offer() asks the summary() of the panels it may use', TilesSmokeCountedPanel::$asked > $summaries[0] );

$replacing( [ [ 'rep:events' => $declaration( 'rep' ) ] ] );
\Nino\Auth::loginUser( $kernel, 'door@kernel.example.com', $password );
$all = array_column( Dashboard::catalogue( $kernel ), null, 'name' );
check( 'the catalogue holds the replaced tile as well as the replacing one, whoever may see which, and the replacing one names it', isset( $all['elements:events'], $all['rep:events'] ) === true && $all['rep:events']['replaces'] === 'elements:events'
	&& $all['elements:events']['replaces'] === '' && $all['rep:events']['panel'] === '' && $all['elements:events']['panel'] === '' && in_array( 'elements:events', array_column( Dashboard::offer( $kernel ), 'name' ), true ) === true
	&& in_array( 'rep:events', array_column( Dashboard::offer( $kernel ), 'name' ), true ) === false );
\Nino\Auth::loginUser( $kernel, 'rep@kernel.example.com', $password );
$all = array_column( Dashboard::catalogue( $kernel ), null, 'name' );
check( '...and for the account that holds the right of the replacing tile, whose offer leaves the replaced one out', isset( $all['elements:events'], $all['rep:events'] ) === true && $all['rep:events']['replaces'] === 'elements:events'
	&& in_array( 'elements:events', array_column( Dashboard::offer( $kernel ), 'name' ), true ) === false );
\Nino\Auth::logoutUser( $kernel );

$replacing( [ [ 'rep:events' => $declaration( 'rep' ) ], [ 'second:events' => $declaration( 'second' ) ], [ 'other:thing' => $declaration( 'second', 'tilescounted:a' ) ] ] );
ninoWarnings();
check( 'a replacement that is named twice or names no tile of the kernel is no entry: the first stays, the others are named in a warning and ignored', Dashboard::replacements( $kernel ) === [ 'elements:events' => 'rep:events' ] && count( ninoWarnings() ) === 2 );
$replacing( [] );

echo "\n";
ninoDone( $appData );
