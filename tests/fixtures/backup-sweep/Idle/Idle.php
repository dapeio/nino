<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php that no test switches on: it registers a callback of the restore in the code of init() and nowhere else
	class Idle {

		public static function init( array &$appData ): void {
			\Nino\Callbacks::registerCallback( $appData, '/nino/admin/restore', [ self::class, 'callbackRestore' ] );
		}

		public static function callbackRestore( array &$appData, array &$args ): void {}
	}
}
