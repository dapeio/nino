<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Callbacks				Any code registers itself under a string key, any other code fires that key deliberately
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	// Callbacks - any code registers itself under a string key, any other
	// code fires that key deliberately
	class Callbacks {

		/**
		 *	Register a callable under a hook name. doCallbacks() calls it whenever
		 *	that hook fires, in the order of the priority and then of the
		 *	registration. The callable is handed the app data and the hook's
		 *	argument by reference, then whatever more the hook is fired with,
		 *	by value (a callable that declares fewer parameters is handed
		 *	fewer), and what it answers - unless that is null - takes the place
		 *	of the argument for the callbacks after it.
		 *
		 *	What is not callable is said in a warning and not registered. A
		 *	priority is 0 to 9, lower first; any other number is 5, the middle.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name				The hook, eg. '/nino/http/response/GET://about' or '/nino/admin/restore'
		 *	@param		mixed		$callback			A callable: [ Class::class, 'method' ], a function name, a closure
		 *	@param		int			$prio				0 to 9
		 *
		 *	@return 	void
		 */
		public static function registerCallback( array &$appData, string $name, mixed $callback, int $prio = 5 ): void {

			/*	Said out loud rather than dropped in silence. A hook is a string
				and a callable, and both are easy to get slightly wrong - a
				method renamed and one registration left behind, a typo in
				'callbackRespones'. The registration then did nothing, the hook
				never fired, and there was no line anywhere saying why: the
				symptom is a feature that quietly does not work.
				E_USER_WARNING is the kernel's "record this and carry on"
				channel (see \Nino\Runtime::NON_FATAL_LEVELS), so the request
				still finishes - a bad callback must not take the page down	*/
			if( is_callable( $callback ) === false ) {
				trigger_error( 'Nino: the callback registered for \''. $name. '\' is not callable and was not registered.', E_USER_WARNING );
				return;
			}

			/*	A callback of the backup or of the restore is registered only by a
				feature whose manifest names that hook under 'answers'. The
				manifest tells, without loading the feature, which features
				answer the backup and the restore; a callback that the manifest
				does not name would be there in the code and missing from what
				the manifest tells. It is refused where it is registered, and
				said, so the mismatch shows up as a warning.
				Only a feature that is switched on owns a callback, as
				\Nino\Backup asks it, and only these two names ask \Nino\Features::all()
				- the one calculation that the request makes anyway; every other
				registration, and any callback that no feature owns (the kernel, the
				workbench, a function, a closure outside a class), goes through	*/
			if( $name === \Nino\Backup::HOOK || $name === \Nino\Backup::RESTORE_HOOK ) {

				$feature = self::_featureOf( $appData, $callback );

				if( $feature !== null && in_array( $name, $feature['answers'], true ) === false ) {
					trigger_error( 'Nino: the callback of the feature \''. $feature['key']. '\' registered for \''. $name. '\' was not registered: the manifest of the feature has to name the hook under \'answers\'.', E_USER_WARNING );
					return;
				}
			}

			$appData['./nino/callbacks'][$name] = $appData['./nino/callbacks'][$name] ?? [[],[],[],[],[],[],[],[],[],[]];

			if( isset( $appData['./nino/callbacks'][$name][$prio] ) === false )
				$prio = 5;

			$appData['./nino/callbacks'][$name][$prio][] = $callback;
		}

		public static function doCallbacks( array &$appData, string $name, mixed &$args = null, mixed ...$more ): mixed {

			// Check registered callback
			if( isset( $appData['./nino/callbacks'][$name] ) === false )
				return $args;

			// call_user_func_array() handles every callable shape
			// registerCallback() accepts (function name, [object, method],
			// [class, method], closure) uniformly - no per-shape branching
			// needed
			foreach( $appData['./nino/callbacks'][$name] AS $prioArray )
				foreach( $prioArray as $callback )
					$args = call_user_func_array( $callback, [ &$appData, &$args, ...$more ] ) ?? $args;

			return $args;
		}

		/**
		 *	The callables registered under a name, in the order doCallbacks()
		 *	calls them - read only, nothing fires. For code that has to ask
		 *	who answers a hook (see \Nino\Features::shortcodes()), not for
		 *	calling them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The hook name
		 *
		 *	@return 	array										The callables by priority, then registration; [] for a name nobody registered
		 */
		public static function registered( array &$appData, string $name ): array {

			$callbacks = [];

			foreach( $appData['./nino/callbacks'][$name] ?? [] as $prioArray )
				foreach( $prioArray as $callback )
					$callbacks[] = $callback;

			return $callbacks;
		}

		/**
		 *	The class a callable belongs to: [class|object, method],
		 *	'Class::method', or the scope of a Closure - what says which module
		 *	or feature registered it (see \Nino\Features::shortcodes())
		 *
		 *	@param		mixed			$callback
		 *
		 *	@return 	string|null							The class name without a leading backslash, null for a plain function
		 */
		public static function owner( mixed $callback ): ?string {

			if( is_array( $callback ) === true && isset( $callback[0] ) === true ) {

				if( is_object( $callback[0] ) === true )
					return $callback[0]::class;

				return is_string( $callback[0] ) === true ? ltrim( $callback[0], '\\' ) : null;
			}

			if( is_string( $callback ) === true && str_contains( $callback, '::' ) === true )
				return ltrim( explode( '::', $callback, 2 )[0], '\\' );

			if( $callback instanceof \Closure )
				return ( new \ReflectionFunction( $callback ) )->getClosureScopeClass()?->getName();

			return null;
		}

		/**
		 *	The feature that is switched on and owns a callback: the feature whose class - or a class below its namespace - owns it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		mixed			$callback			A callable
		 *
		 *	@return 	array|null							The feature as \Nino\Features::all() answers it, null for a callback that no feature owns
		 */
		private static function _featureOf( array &$appData, mixed $callback ): ?array {

			$owner = self::owner( $callback );

			if( $owner === null )
				return null;

			foreach( \Nino\Features::all( $appData ) as $feature ) {

				$module = ltrim( (string) $feature['module'], '\\' );

				if( $feature['active'] === true && ( $owner === $module || str_starts_with( $owner, $module. '\\' ) === true ) )
					return $feature;
			}

			return null;
		}

		/**
		 *	Who registered what is registered under a name, for a sentence: the
		 *	classes of the callables, in the order they are called
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The hook name
		 *
		 *	@return 	string									Eg. 'Nino\Modules\Meetups', 'an unknown registrant' where no class says
		 */
		public static function owners( array &$appData, string $name ): string {

			$owners = [];

			foreach( self::registered( $appData, $name ) as $callback )
				$owners[] = self::owner( $callback ) ?? 'a function';

			return $owners === [] ? 'an unknown registrant' : implode( ', ', array_unique( $owners ) );
		}

		/**
		 *	Take every callable registered under a name away - what a
		 *	registration that replaces its predecessor rather than joining it
		 *	does first, since a second callback under a name is not an
		 *	alternative to the first but its successor: it would be handed the
		 *	first one's output as its arguments
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The hook name
		 *
		 *	@return 	void
		 */
		public static function removeCallbacks( array &$appData, string $name ): void {

			unset( $appData['./nino/callbacks'][$name] );
		}
	}
}
