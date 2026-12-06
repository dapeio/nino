<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php with no callback of the backup or of the restore and no entry for one in its manifest
	class Bare {

		public static function init( array &$appData ): void {
		}
	}
}
