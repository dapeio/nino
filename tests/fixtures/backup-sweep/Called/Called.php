<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php with a callback of the restore, which leaves what the archive holds to the copy. What it does besides is set by the
	// test in $appData['./called/mode']: 'throw' fails, 'took' takes the file $appData['./called/took'] (below the staging) out of it and fails, 'run' calls $appData['./called/run'] with the app data and the arguments - what another request does to the project while a restore goes on -,
	// 'faults' turns FaultFs on for the copy that follows with the faults $appData['./called/faults'] names
	class Called {

		public static function init( array &$appData ): void {
			\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', [ self::class, 'callbackRestore' ] );
		}

		public static function callbackRestore( array &$appData, array &$args ): void {

			switch( $appData['./called/mode'] ?? '' ) {

				case 'throw':
					throw new \RuntimeException( 'called could not restore its data' );

				case 'took':
					unlink( $args['staging']. '/'. $appData['./called/took'] );
					throw new \RuntimeException( 'called broke after it took a file out of the staging' );

				case 'run':
					( $appData['./called/run'] )( $appData, $args );
					break;

				case 'faults':
					\FaultFs::on( $appData['./called/faults'] );
					break;
			}
		}
	}
}
