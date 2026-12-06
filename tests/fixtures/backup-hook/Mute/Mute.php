<?php
declare(strict_types=1);

namespace Nino\Modules {

	// A feature whose callbacks the test registers by hand, to see which of them the kernel takes
	class Mute {

		public static function init( array &$appData ): void {
		}

		public static function callback( array &$appData, array &$args ): void {
		}
	}
}
