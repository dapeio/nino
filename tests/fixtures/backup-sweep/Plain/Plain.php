<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php that registers no callback of the backup or of the restore: its manifest is what a restore asks
	class Plain {

		public static function init( array &$appData ): void {
		}
	}
}
