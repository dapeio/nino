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
	public static function adminPanels( array &$appData ): array { return [ 'TilesSmokePlainPanel', 'TilesSmokeCountedPanel', 'TilesSmokeGuardedPanel', 'TilesSmokeThrowingPanel', 'TilesSmokeDoorHost' ]; }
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
check( 'the plain answer is sent as { panel, value as text, label }, in this order of keys; a plain answer without value or label gets the label of the panel and an empty value',
	json_encode( $plain ) === '[{"panel":"tilesplain","value":"7","label":"\/_admin\/nav\/dashboard"},{"panel":"tilesbare","value":"","label":"Bare panel"}]' );

$rich = array_values( array_filter( $tiles, static fn( array $tile ): bool => in_array( $tile['panel'], [ 'tilesrich', 'tilescountless' ], true ) ) );
check( 'a panel that answers only tiles is sent once, as its first tile: { panel, value: its count, label }', json_encode( $rich ) === '[{"panel":"tilesrich","value":"12","label":"First"},{"panel":"tilescountless","value":"","label":"Only"}]' );
$both = array_values( array_filter( $tiles, static fn( array $tile ): bool => $tile['panel'] === 'tilesboth' ) );
check( 'an answer with a label and tiles is sent as the plain form: the label, an empty value', json_encode( $both ) === '[{"panel":"tilesboth","value":"","label":"Both"}]' );
check( 'every tile of the panels has exactly the keys panel, value and label', array_reduce( $tiles, static fn( bool $all, array $tile ): bool => $all && array_keys( $tile ) === [ 'panel', 'value', 'label' ], true ) );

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
check( '...each entry is { name, label, kind, options } and no more: no data of a tile, no perm', array_reduce( $offer, static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options' ], true ) );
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
check( '...the tiles are what offer() answers for the account, as { name, label, kind, options }', json_encode( $body['tiles'] ) === json_encode( Dashboard::offer( $work ) ) && count( $body['tiles'] ) > 5
	&& array_reduce( $body['tiles'], static fn( bool $all, array $entry ): bool => $all && array_keys( $entry ) === [ 'name', 'label', 'kind', 'options' ], true ) );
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

echo "\n";
ninoDone( $appData );
