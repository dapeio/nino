<?php
declare(strict_types=1);

/**
 *	Nino
 *	keysread-child.php	Child process of admin-text-smoke.php: one rename or delete of a text key in a sandbox, under the error handler of the
 *											runtime itself (\Nino\Runtime::handleError(), which ends the request on any error php raises) and with a template
 *											that cannot be read once a text file was written. Prints the answer as one line of json; a request the handler
 *											ended prints nothing.
 *
 *	Usage: php keysread-child.php <sandbox> <session as json> <job as json>
 */

define( 'NINO_FEATURES_DIR', __DIR__. '/kit' );

require dirname( __DIR__ ). '/harness.php';
require __DIR__. '/faultfs.php';
require __DIR__. '/keysworld.php';

$sandbox 	= $argv[1];
$_SESSION = json_decode( $argv[2], true );
$job 			= json_decode( $argv[3], true );

$appData = [ './nino/uid' => $sandbox ];
\Nino\AppData::prepare( $appData );

foreach( [ 'path' => $sandbox, 'configpath' => $sandbox. '/private', 'contentpath' => $sandbox. '/private', 'publicpath' => $sandbox. '/public' ] as $name => $path )
	$appData['./nino/filesystem/'. $name] = $path;

$appData['./nino/locales/current']	= 'de_DE';
$appData['/nino/locales/native']		= 'de_DE';
$appData['/nino/locales/available']	= KW_LOCALES;
$appData['/nino/dir']								= '';
$appData['/nino/modules']						= [ '\\Nino\\Modules\\Navigation' ];
$appData['/nino/html/navs']					= [ 'main', 'footer' ];
$appData['/nino/install/completed']	= true;
$appData['/nino/install/texts']			= \Nino\VERSION;
$appData['/nino/admin/backups']			= false;
$appData['./nino/test/sandbox']			= $sandbox;

ninoBoot( $appData );

$written = false;

FaultFs::on( [ 'rename' => static function( string $to ) use ( &$written ): bool {

	if( str_contains( $to, '/private/text/' ) === true )
		$written = true;

	return false;
}, 'read' => static function( string $path ) use ( &$written, $job ): bool {
	return $written === true && str_ends_with( $path, '/templates/'. $job['template'] );
} ] );

// What the runtime does with an error: the user levels are logged and go on, everything else ends the request
set_error_handler( [ \Nino\Runtime::class, 'handleError' ] );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Modules\Text\Keys::class, $job['method'] ], $job['data'] );

FaultFs::off();

echo json_encode( [ 'status' => $status, 'body' => $body ], JSON_UNESCAPED_SLASHES ), "\n";
exit( 0 );
