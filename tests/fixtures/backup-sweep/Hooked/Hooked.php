<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php with a callback of the backup that hands over what the test names, and nothing otherwise: the other files are packed as they lie
	class Hooked {

		public static function init( array &$appData ): void {
			\Nino\Callbacks::registerCallback( $appData, '/nino/admin/backup', [ self::class, 'callbackBackup' ] );
		}

		// What it hands over, set by the test in $appData['./hooked/hand'] (name below its staging => bytes): nothing where the test sets none
		public static function callbackBackup( array &$appData, array &$args ): void {

			foreach( (array) ( $appData['./hooked/hand'] ?? [] ) as $name => $bytes ) {

				@mkdir( dirname( $args['staging']. '/'. $name ), 0700, true );
				file_put_contents( $args['staging']. '/'. $name, $bytes );
			}
		}
	}
}
