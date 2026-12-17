<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-dashboard-state-smoke.php	Dependency-free smoke test for the row of the state of the website at the top of Operations
 *											(\Nino\Modules\Dashboard\Admin, the key 'state' of dashboard/summary): which cell an account is sent -
 *											each one only with the right of the screen it leads to -, the value and the state of each cell for
 *											real states of the sandbox (a failing mail, a stopped cron job, maintenance, a catalogue with an
 *											upgrade, no backup), that the catalogue is never fetched, and the callback of STATE: its form, the
 *											warnings, the right, the keys the kernel keeps and the limit. Runs against an isolated sandbox
 *											directory and a features directory of its own.
 *
 *	Usage: php tests/admin-dashboard-state-smoke.php
 */

// A features directory of the run's own: the upgrade of a feature needs one that is installed
define( 'NINO_FEATURES_DIR', sys_get_temp_dir(). '/nino-features-state-'. bin2hex( random_bytes( 6 ) ) );
mkdir( NINO_FEATURES_DIR. '/Basis', 0755, true );
register_shutdown_function( static function(): void {
	\Nino\Filesystem::removeDir( NINO_FEATURES_DIR );
} );
file_put_contents( NINO_FEATURES_DIR. '/Basis/feature.php', '<?php return '. var_export( [ 'key' => 'basis', 'name' => 'Basis', 'category' => 'content', 'version' => '1.0.0' ], true ). ';' );
file_put_contents( NINO_FEATURES_DIR. '/Basis/Basis.php', '<?php namespace Nino\\Modules { class Basis {} }' );

require __DIR__. '/harness.php';

use Nino\Modules\Dashboard\Admin as Dashboard;

$appData = ninoSandbox( 'dashboard-state' );
ninoWarnings();

// The daily backup is made by a request of the workbench (see \Nino\Modules\Backups::maybeRun()); here the backups are what the suite puts in the folder
$appData['/nino/admin/backups'] = false;
// The module whose panel the maintenance cell leads to
$appData['/nino/modules'] = [ '\\Nino\\Modules\\Maintenance' ];

$today = '2026-12-10';
$appData['./nino/backups/today'] = $today;

$fetches = [];
$appData['./nino/fetch/stub'] = static function( string $url, array $options ) use ( &$fetches ): array {
	$fetches[] = $url;
	return [ 'ok' => false, 'status' => 404, 'error' => 'http 404' ];
};

// The roles of a project, for the Editor: the account that holds no right of its own
$appData['/nino/auth/roles'] = \Nino\Modules\Users\Roles::defaults( $appData );

$passwords = [];
$account = static function( string $who, array $perms ) use ( &$appData, &$passwords ): void {
	$passwords[$who] = $who. ' password';
	\Nino\Auth::insertUser( $appData, $who. '@example.com', $passwords[$who], $perms, $perms === [] ? 'editor' : '' );
};

$account( 'all', [ '/*' ] );
$account( 'plain', [] );
$account( 'backup', [ \Nino\Modules\Backups\Admin::MANAGE_PERM ] );
$account( 'config', [ \Nino\Modules\Config\Admin::MANAGE_PERM ] );
$account( 'features', [ \Nino\Modules\Features\Admin::MANAGE_PERM ] );
$account( 'maintenance', [ \Nino\Modules\Maintenance\Admin::MANAGE_PERM ] );

$ask = static function( string $who ) use ( &$appData, $passwords ): array {
	\Nino\Auth::loginUser( $appData, $who. '@example.com', $passwords[$who] );
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );

	foreach( $status === 200 ? ( $body['state'] ?? [] ) : [] as $cell )
		if( str_starts_with( $cell['label'], '/_admin/dashboard/state/' ) === true )
			$GLOBALS['stateSeen'][$cell['value']] = count( $cell['values'] ?? [] );

	return $status === 200 ? $body : [];
};
$GLOBALS['stateSeen'] = [];
$cells = static fn( array $body ): array => array_column( $body['state'] ?? [], null, 'key' );
$keys = static fn( array $body ): array => array_column( $body['state'] ?? [], 'key' );
$word = static fn( string $name ): string => '/_admin/dashboard/state/'. $name;

$backups = \Nino\Modules\Backups::dir( $appData );
is_dir( $backups ) === true || mkdir( $backups, 0755, true );
$noteStub = static fn( array $note ): string => \Nino\Modules\Backups::STUB_PREFIX. base64_encode( (string) json_encode( $note ) ). \Nino\Modules\Backups::STUB_SUFFIX;

echo "The row of the state: which account is sent which cell\n";

$body = $ask( 'all' );
check( 'an account that holds every right is sent the cells of the kernel in a fixed order, the outbox left out where it was never used',
	$keys( $body ) === [ 'backup', 'mail', 'maintenance', 'mode', 'updates' ] );
check( '...each cell is { key, label, value, state, address } and holds no right', array_filter( $body['state'], static fn( array $cell ): bool => array_diff( array_keys( $cell ), [ 'key', 'label', 'value', 'state', 'address', 'values', 'moments' ] ) !== [] || isset( $cell['perm'] ) ) === []
	&& array_filter( $body['state'], static fn( array $cell ): bool => in_array( $cell['state'], [ 'ok', 'warn', 'none' ], true ) === false ) === [] );
check( '...each leads to the screen that deals with it, written as the workbench writes an address',
	array_column( $body['state'], 'address', 'key' ) === [ 'backup' => \Nino\AdminAddress::of( 'backups' ), 'mail' => \Nino\AdminAddress::of( 'config' ), 'maintenance' => \Nino\AdminAddress::of( 'maintenance' ),
		'mode' => \Nino\AdminAddress::of( 'config' ), 'updates' => \Nino\AdminAddress::of( 'features' ) ] );

foreach( [ 'backup' => [ 'backup' ], 'config' => [ 'mail', 'mode' ], 'features' => [ 'updates' ], 'maintenance' => [ 'maintenance' ] ] as $who => $expected )
	check( 'an account that holds only the right of '. $who. ' is sent '. implode( ' and ', $expected ). ' and no other cell', $keys( $ask( $who ) ) === $expected );

$body = $ask( 'plain' );
check( 'an Editor with no right of the system is sent no row at all, and its dashboard is as it was', array_key_exists( 'state', $body ) === false && array_key_exists( 'tiles', $body ) === true );

\Nino\Callbacks::registerCallback( $appData, Dashboard::VIEWS, static fn( array &$appData, array &$handed ): array => $handed + [ 'hello' => [ 'label' => 'Hello', 'data' => [] ] ] );
$body = $ask( 'plain' );
check( 'an account that has no Operations is sent no row either', array_key_exists( 'state', $body ) === false && array_diff( array_keys( $body ), [ 'views', 'viewData', 'head' ] ) === [] );
\Nino\Callbacks::removeCallbacks( $appData, Dashboard::VIEWS );

echo "\nThe value and the state of each cell\n";

// Backup: none, then the last one, then each thing that can be wrong with the one of the day
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'no backup at all: the word for none, and attention', $cell['value'] === $word( 'backup-none' ) && $cell['state'] === 'warn' && isset( $cell['values'] ) === false );

file_put_contents( $backups. '/2026-12-09.php', 'x' );
file_put_contents( $backups. '/'. $today. '.php', 'x' );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'a backup of the day: its date, calm, written as a moment of the workbench', $cell['value'] === $word( 'date' ) && $cell['values'] === [ $today ] && $cell['moments'] === true && $cell['state'] === 'ok' );

// A last backup that is old: the day of the Backups module is fixed, and the archive of the day is not there
$appData['./nino/backups/today'] = date( 'Y-m-d', strtotime( $today. ' +'. Dashboard::BACKUP_DAYS. ' days' ) );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'a last backup as old as the limit is still calm', $cell['value'] === $word( 'date' ) && $cell['state'] === 'ok' );
$appData['./nino/backups/today'] = date( 'Y-m-d', strtotime( $today. ' +'. ( Dashboard::BACKUP_DAYS + 1 ). ' days' ) );
unlink( $backups. '/'. $today. '.php' );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'one a day older is out of date: its own word with the date of the last, and attention', $cell['value'] === $word( 'backup-old' ) && $cell['values'] === [ '2026-12-09' ] && $cell['moments'] === true && $cell['state'] === 'warn' );
$appData['./nino/backups/today'] = $today;
file_put_contents( $backups. '/'. $today. '.php', 'x' );

file_put_contents( $backups. '/'. \Nino\Modules\Backups::ATTEMPT_FILE, $noteStub( [ 'date' => $today, 'reason' => 'x', 'code' => 'held', 'file' => 'a.txt' ] ) );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'an archive of the day that lacks files: a word of its own, and attention', $cell['value'] === $word( 'backup-lacking' ) && $cell['state'] === 'warn' );

unlink( $backups. '/'. $today. '.php' );
file_put_contents( $backups. '/'. \Nino\Modules\Backups::ATTEMPT_FILE, $noteStub( [ 'date' => $today, 'reason' => 'the disk is full', 'code' => 'write' ] ) );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'a daily backup that failed: a word of its own, and attention', $cell['value'] === $word( 'backup-missed' ) && $cell['state'] === 'warn' );

file_put_contents( $backups. '/run.php', $noteStub( [ 'kind' => 'daily', 'started' => time() - 60, 'files' => 3, 'bytes' => 100, 'cause' => 'time', 'limit' => 30 ] ) );
$cell = $cells( $ask( 'all' ) )['backup'];
check( 'a run that php ended: a third word, and attention', $cell['value'] === $word( 'backup-stopped' ) && $cell['state'] === 'warn' );
$words = [ $word( 'backup-none' ), $word( 'backup-lacking' ), $word( 'backup-missed' ), $word( 'backup-stopped' ), $word( 'backup-old' ), $word( 'date' ) ];
check( '...the six words of the cell are six different texts', count( array_unique( $words ) ) === 6 );

@unlink( $backups. '/run.php' );
@unlink( $backups. '/'. \Nino\Modules\Backups::ATTEMPT_FILE );

// Mail
$cell = $cells( $ask( 'config' ) )['mail'];
check( 'mail that goes out: running, calm', $cell['value'] === $word( 'running' ) && $cell['state'] === 'ok' && isset( $cell['values'] ) === false );
\Nino\Filesystem::putFileContent( $appData, '/data/mail-status.php', [ 'since' => '2026-12-01 06:02', 'last' => '2026-12-02 07:00', 'count' => 4 ] );
$cell = $cells( $ask( 'config' ) )['mail'];
check( 'mail that fails: its own word with the minute it began, and attention', $cell['value'] === $word( 'mail-failing' ) && $cell['values'] === [ '2026-12-01 06:02' ] && $cell['moments'] === true && $cell['state'] === 'warn' );
\Nino\Filesystem::putFileContent( $appData, '/data/mail-status.php', [] );

// The outbox: only where it is used, with the rule of the notice
$cellOfOutbox = static fn( string $who ): array => $cells( $ask( $who ) )['outbox'] ?? [];
check( 'no secret of the outbox, no cell', $cellOfOutbox( 'config' ) === [] );
\Nino\MailQueue::secret( $appData );
$now = 1900000000;
$appData['./nino/mail/now'] = $now;
check( 'an outbox that is used: the cell stands after the one of the mail, for the account that holds the right of the configuration', $keys( $ask( 'config' ) ) === [ 'mail', 'outbox', 'mode' ] );
$cell = $cellOfOutbox( 'config' );
check( 'a cron job that never ran: its own word, and attention', $cell['value'] === $word( 'outbox-never' ) && $cell['state'] === 'warn' && isset( $cell['values'] ) === false );
\Nino\MailQueue::ran( $appData );
$appData['./nino/mail/now'] = $now + \Nino\Mail::CRON_STALE;
$cell = $cellOfOutbox( 'config' );
check( 'a cron job that ran within the time it may stay away: running, calm - the same word as the mail', $cell['value'] === $word( 'running' ) && $cell['state'] === 'ok' );
$appData['./nino/mail/now'] = $now + \Nino\Mail::CRON_STALE + 1;
$cell = $cellOfOutbox( 'config' );
check( 'one that stayed away longer: its own word with the minute of the last run, and attention', $cell['value'] === $word( 'outbox-stale' ) && $cell['values'] === [ date( 'Y-m-d H:i', $now ) ] && $cell['moments'] === true && $cell['state'] === 'warn' );
check( '...the outbox is told to no account that does not hold the right of the configuration', $cellOfOutbox( 'backup' ) === [] && $cellOfOutbox( 'features' ) === [] );
unset( $appData['./nino/mail/now'] );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::CRON ) );

// Maintenance and the mode
$cell = $cells( $ask( 'maintenance' ) )['maintenance'];
check( 'maintenance off: its word, no judgement', $cell['value'] === $word( 'off' ) && $cell['state'] === 'none' );
$appData['/nino/maintenance/status'] = true;
$cell = $cells( $ask( 'maintenance' ) )['maintenance'];
check( 'maintenance on: another word, and attention', $cell['value'] === $word( 'on' ) && $cell['state'] === 'warn' );
$appData['/nino/maintenance/status'] = false;

$cell = $cells( $ask( 'config' ) )['mode'];
check( 'the mode of the website: production, no judgement', $cell['value'] === $word( 'production' ) && $cell['state'] === 'none' );
$appData['/nino/mode'] = 'development';
$cell = $cells( $ask( 'config' ) )['mode'];
check( '...development, no judgement either, and another word', $cell['value'] === $word( 'development' ) && $cell['state'] === 'none' );
$appData['/nino/mode'] = 'something a hand wrote';
check( '...a mode that is neither is production, as the shell reads it', $cells( $ask( 'config' ) )['mode']['value'] === $word( 'production' ) );
$appData['/nino/mode'] = 'production';

// The updates: never fetched
$fetches = [];
$cell = $cells( $ask( 'features' ) )['updates'];
check( 'no catalogue was ever fetched: not checked, no judgement - and nothing was fetched to say so', $cell['value'] === $word( 'unchecked' ) && $cell['state'] === 'none' && $fetches === [] );

$entry = static fn( string $version ): array => [ 'key' => 'basis', 'name' => 'Basis', 'description' => [ 'en_US' => 'Basis', 'de_DE' => 'Basis' ], 'version' => $version, 'nino' => '*', 'php' => [ 'ext' => [] ], 'requires' => [],
	'directory' => 'Basis', 'archive' => 'https://catalogue.test/basis-'. $version. '.tar.gz', 'sha256' => hash( 'sha256', 'x' ), 'size' => 1, 'released' => '2026-09-07' ];
$cache = static function( string $version ) use ( &$appData, $entry ): void {
	\Nino\Filesystem::putFileContent( $appData, '/data/catalogue.php', [ 'fetched' => time(), 'url' => \Nino\Catalogue::url( $appData ), 'catalogue' => \Nino\Catalogue::parse( ninoCatalogue( [ $entry( $version ) ] ) ) ] );
};
$cache( '1.0.0' );
$cell = $cells( $ask( 'features' ) )['updates'];
check( 'a cached catalogue with nothing newer: up to date, calm', $cell['value'] === $word( 'current' ) && $cell['state'] === 'ok' && $fetches === [] );
$cache( '1.1.0' );
$cell = $cells( $ask( 'features' ) )['updates'];
check( 'a cached catalogue with a newer feature: the number of them, and attention', $cell['value'] === $word( 'upgrades' ) && $cell['values'] === [ '1' ] && ( $cell['moments'] ?? false ) === false && $cell['state'] === 'warn' && $fetches === [] );
check( '...nothing was fetched for any of the three', $fetches === [] );

echo "\nThe callback of a feature\n";

$state = Dashboard::STATE;
check( 'the callback features answer to give a cell is named /nino/admin/dashboard/state, and a row holds at most eight of theirs', $state === '/nino/admin/dashboard/state' && Dashboard::CELLS === 8 );

$good = [ 'label' => 'Errors', 'value' => '3', 'state' => 'warn', 'address' => '#logs', 'perm' => \Nino\Modules\Backups\Admin::MANAGE_PERM ];
$feature = static fn( array $raw ): Closure => static fn( array &$appData, array &$handed ): array => $handed + $raw;

$handedSeen = null;
\Nino\Callbacks::registerCallback( $appData, $state, static function( array &$appData, array &$handed ) use ( &$handedSeen, $good ): array {
	$handedSeen = $handed;
	return $handed + [ 'errors' => $good ];
} );
ninoWarnings();
$body = $ask( 'all' );
check( 'a cell of a feature stands after those of the kernel, as { key, label, value, state, address } and holds no right',
	$keys( $body ) === [ 'backup', 'mail', 'maintenance', 'mode', 'updates', 'errors' ] && $cells( $body )['errors'] === [ 'key' => 'errors', 'label' => 'Errors', 'value' => '3', 'state' => 'warn', 'address' => '#logs' ] && ninoWarnings() === [] );
$rights = [ 'backup' => \Nino\Modules\Backups\Admin::MANAGE_PERM, 'mail' => \Nino\Modules\Config\Admin::MANAGE_PERM, 'outbox' => \Nino\Modules\Config\Admin::MANAGE_PERM, 'maintenance' => \Nino\Modules\Maintenance\Admin::MANAGE_PERM,
	'mode' => \Nino\Modules\Config\Admin::MANAGE_PERM, 'updates' => \Nino\Modules\Features\Admin::MANAGE_PERM ];
check( '...the callback was handed the cells of the kernel, in their order', array_keys( $handedSeen ) === [ 'backup', 'mail', 'maintenance', 'mode', 'updates' ] );
\Nino\MailQueue::secret( $appData );
$ask( 'all' );
check( '...each with the right it needs - the outbox too, where it is used', array_keys( $handedSeen ) === [ 'backup', 'mail', 'outbox', 'maintenance', 'mode', 'updates' ]
	&& array_map( static fn( array $cell ): string => $cell['perm'], $handedSeen ) === $rights );
@unlink( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) );

$handedSeen = null;
$body = $ask( 'backup' );
check( '...and of an account that may see fewer, only those it may see - and the cell of the feature is its own, as the right says', array_keys( $handedSeen ) === [ 'backup' ] && $keys( $body ) === [ 'backup', 'errors' ] );
check( '...an account of the system that does not hold the right of the cell is sent none of it, and an Editor with no right is sent no row', $keys( $ask( 'config' ) ) === [ 'mail', 'mode' ] && array_key_exists( 'state', $ask( 'plain' ) ) === false );

\Nino\Callbacks::removeCallbacks( $appData, $state );

// The row belongs to Operations: an account that has none is sent no row, whichever cell a feature would give it
$logs = \Nino\Modules\Logs\Admin::VIEW_PERM;
\Nino\Callbacks::registerCallback( $appData, $state, $feature( [ 'readers' => [ 'label' => 'Readers', 'perm' => $logs ] + $good ] ) );
$body = $ask( 'plain' );
check( 'an Editor that may read the log is sent the cell of a feature that asks for that right, and nothing else', $keys( $body ) === [ 'readers' ] );
\Nino\Callbacks::registerCallback( $appData, Dashboard::VIEWS, static fn( array &$appData, array &$handed ): array => $handed + [ 'hello' => [ 'label' => 'Hello', 'data' => [] ] ] );
$body = $ask( 'plain' );
check( '...and no row once a view of a feature leaves it with no Operations: the server sends it none of the data of Operations', array_key_exists( 'state', $body ) === false && array_diff( array_keys( $body ), [ 'views', 'viewData', 'head' ] ) === [] );
\Nino\Callbacks::removeCallbacks( $appData, Dashboard::VIEWS );
\Nino\Callbacks::removeCallbacks( $appData, $state );

// What is no cell of a feature: named in one warning, the others stay
$wrong = [
	'a key that is no slug'						=> [ 'Not a slug', $good ],
	'no label'												=> [ 'errors', array_diff_key( $good, [ 'label' => 1 ] ) ],
	'a label that is no text'					=> [ 'errors', [ 'label' => 5 ] + $good ],
	'no value'												=> [ 'errors', array_diff_key( $good, [ 'value' => 1 ] ) ],
	'a state that is none of the three'	=> [ 'errors', [ 'state' => 'error' ] + $good ],
	'no state'												=> [ 'errors', array_diff_key( $good, [ 'state' => 1 ] ) ],
	'an address that does not start with #'	=> [ 'errors', [ 'address' => '/_admin/logs' ] + $good ],
	'no address'											=> [ 'errors', array_diff_key( $good, [ 'address' => 1 ] ) ],
	'no perm'													=> [ 'errors', array_diff_key( $good, [ 'perm' => 1 ] ) ],
	'an empty perm'										=> [ 'errors', [ 'perm' => '' ] + $good ],
	'no array at all'									=> [ 'errors', 'text' ],
	'a key of the kernel'							=> [ 'mode', $good ],
	'a key of the kernel the account does not see'	=> [ 'backup', $good ],
];
foreach( $wrong as $kind => [ $key, $raw ] ) {
	\Nino\Callbacks::registerCallback( $appData, $state, static fn( array &$appData, array &$handed ): array => [ $key => $raw ] + $handed + [ 'fine' => [ 'label' => 'Fine', 'perm' => \Nino\Modules\Config\Admin::MANAGE_PERM ] + $good ] );
	ninoWarnings();
	$who = $key === 'backup' ? 'config' : 'all';
	$body = $ask( $who );
	$warnings = ninoWarnings();
	$mine = $cells( $body );
	check( 'a cell with '. $kind. ' is named in one warning and left out, the cell beside it stays', count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard state' ) && isset( $mine['fine'] ) === true
		&& ( $key === 'errors' ? isset( $mine['errors'] ) === false : true ) && ( $key === 'mode' ? $mine['mode']['value'] === $word( 'production' ) : true ) && ( $key === 'backup' ? isset( $mine['backup'] ) === false : true )
		&& ( $key === 'Not a slug' ? array_diff( $keys( $body ), [ 'mail', 'mode', 'fine', 'backup', 'maintenance', 'updates', 'outbox' ] ) === [] : true ) );
	\Nino\Callbacks::removeCallbacks( $appData, $state );
}

// A callback that fails does not take the row down
foreach( [
	'answers no list'	=> static fn( array &$appData, array &$handed ): string => 'broken',
	'throws'					=> static function( array &$appData, array &$handed ): array { throw new \RuntimeException( 'boom' ); },
	'throws an Error'	=> static function( array &$appData, array &$handed ): array { throw new \TypeError( 'boom' ); },
] as $kind => $failing ) {
	\Nino\Callbacks::registerCallback( $appData, $state, $failing, 4 );
	\Nino\Callbacks::registerCallback( $appData, $state, $feature( [ 'errors' => $good ] ), 6 );
	ninoWarnings();
	$escaped = null;
	$body = [];
	try {
		$body = $ask( 'all' );
	} catch( \Throwable $error ) {
		$escaped = $error;
	}
	$warnings = ninoWarnings();
	check( 'a callback that '. $kind. ' does not end the request, is named in one warning, and the cell of the next one is given', $escaped === null && count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard state' )
		&& in_array( 'errors', $keys( $body ), true ) === true && in_array( 'mode', $keys( $body ), true ) === true );
	\Nino\Callbacks::removeCallbacks( $appData, $state );
}

// A key that is taken stays with the first; a callback that hands back what it was handed says nothing
\Nino\Callbacks::registerCallback( $appData, $state, $feature( [ 'errors' => $good ] ), 4 );
\Nino\Callbacks::registerCallback( $appData, $state, static fn( array &$appData, array &$handed ): array => [ 'errors' => [ 'label' => 'Other' ] + $good ] + $handed, 6 );
ninoWarnings();
$body = $ask( 'all' );
$warnings = ninoWarnings();
check( 'a key that two callbacks answer stays with the first, and the second is named in one warning', $cells( $body )['errors']['label'] === 'Errors' && count( $warnings ) === 1 && str_contains( $warnings[0], "'errors'" ) );
\Nino\Callbacks::removeCallbacks( $appData, $state );

// The limit
$many = [];
for( $at = 1; $at <= Dashboard::CELLS + 3; $at++ )
	$many['cell-'. $at] = [ 'label' => 'Cell '. $at ] + $good;
\Nino\Callbacks::registerCallback( $appData, $state, static fn( array &$appData, array &$handed ): array => $handed + $many );
ninoWarnings();
$body = $ask( 'all' );
$warnings = ninoWarnings();
check( 'a feature that offers more cells than the row takes has the first of them, and the rest is cut in one warning',
	count( array_filter( $keys( $body ), static fn( string $key ): bool => str_starts_with( $key, 'cell-' ) ) ) === Dashboard::CELLS && in_array( 'cell-'. Dashboard::CELLS, $keys( $body ), true ) === true
	&& in_array( 'cell-'. ( Dashboard::CELLS + 1 ), $keys( $body ), true ) === false && count( $warnings ) === 1 && str_starts_with( $warnings[0], 'Dashboard state' ) );
\Nino\Callbacks::removeCallbacks( $appData, $state );

// The cap counts the cells the account may see: eight that it cannot see, ahead of one it can, take nothing from it
$hidden = [];
for( $at = 1; $at <= Dashboard::CELLS; $at++ )
	$hidden['hidden-'. $at] = [ 'label' => 'Hidden '. $at, 'perm' => \Nino\Modules\Features\Admin::MANAGE_PERM ] + $good;
\Nino\Callbacks::registerCallback( $appData, $state, static fn( array &$appData, array &$handed ): array => $handed + $hidden + [ 'seen' => [ 'label' => 'Seen', 'perm' => \Nino\Modules\Config\Admin::MANAGE_PERM ] + $good ] );
ninoWarnings();
$body = $ask( 'config' );
check( 'cells a feature offers that the account may not see do not push out the one it may see, and nothing is said', in_array( 'seen', $keys( $body ), true ) === true && count( array_filter( $keys( $body ), static fn( string $key ): bool => str_starts_with( $key, 'hidden-' ) ) ) === 0 && ninoWarnings() === [] );
\Nino\Callbacks::removeCallbacks( $appData, $state );

// A module that is off has no screen, and so no cell, whatever the account holds: the right alone is not the screen. The panels of the tool itself (the backups,
// the configuration, the features) are always there; the maintenance is a module of the project
$all = $ask( 'all' );
$without = $appData;
$without['/nino/modules'] = array_values( array_diff( $appData['/nino/modules'], [ '\\Nino\\Modules\\Maintenance' ] ) );
\Nino\Auth::loginUser( $without, 'all@example.com', $passwords['all'] );
[ , $answer ] = ninoCall( $without, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
check( 'with the module of the maintenance off its screen is gone, and the cell is gone for an account that holds every right - the right alone makes none',
	array_key_exists( 'maintenance', \Nino\Admin\Admin::allPanels( $without ) ) === false && array_key_exists( 'maintenance', \Nino\Admin\Admin::allPanels( $appData ) ) === true
	&& $keys( $answer ) === [ 'backup', 'mail', 'mode', 'updates' ] && in_array( 'maintenance', $keys( $all ), true ) === true );
$gone = $appData;
$gone['/nino/modules'] = $without['/nino/modules'];
\Nino\Auth::loginUser( $gone, 'maintenance@example.com', $passwords['maintenance'] );
[ , $answer ] = ninoCall( $gone, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
check( '...and for an account whose only right is the one of that screen', array_key_exists( 'state', $answer ) === false );
\Nino\Auth::loginUser( $appData, 'all@example.com', $passwords['all'] );

// Text and fill keys: the kernel passes them on as they are, for the script to set as text
\Nino\Callbacks::registerCallback( $appData, $state, $feature( [ 'markup' => [ 'label' => '<b>Label</b>', 'value' => '/some/key', 'state' => 'ok', 'address' => '#logs', 'perm' => \Nino\Modules\Backups\Admin::MANAGE_PERM ] ] ) );
check( 'the text and the fill key of a feature are passed on as they are', $cells( $ask( 'all' ) )['markup']['label'] === '<b>Label</b>' && $cells( $ask( 'all' ) )['markup']['value'] === '/some/key' );
\Nino\Callbacks::removeCallbacks( $appData, $state );

check( 'none of this fetched the catalogue', $fetches === [] );

// The words of the cells: each one the kernel sent has a text in both languages, with as many places as it has values, and the word of the attention is there
$seen = $GLOBALS['stateSeen'];
$texts = [];
foreach( [ 'de_DE', 'en_US' ] as $locale )
	$texts[$locale] = include dirname( __DIR__ ). '/_admin/Nino/Modules/Dashboard/text/'. $locale. '.php';
$bad = [];
foreach( $seen + [ $word( 'warn' ) => 0, $word( 'backup' ) => 0, $word( 'mail' ) => 0, $word( 'outbox' ) => 0, $word( 'maintenance' ) => 0, $word( 'mode' ) => 0, $word( 'updates' ) => 0 ] as $key => $places )
	foreach( $texts as $locale => $words )
		if( is_string( $words['[['. $key. ']]'] ?? null ) === false || $words['[['. $key. ']]'] === '' || substr_count( $words['[['. $key. ']]'], '%s' ) !== $places )
			$bad[] = $key. ' in '. $locale;
check( 'every word a cell of the kernel sends has its text in German and in English, and as many places for the values as it has values', $bad === [] && count( $seen ) >= 16 );

ninoDone( $appData );
