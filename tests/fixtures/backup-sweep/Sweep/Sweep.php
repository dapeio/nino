<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature of tests/backup-sweep-smoke.php with no callback: what it keeps below data/ is carried and put back by the kernel alone
	class Sweep {

		public static function init( array &$appData ): void {
		}
	}
}
