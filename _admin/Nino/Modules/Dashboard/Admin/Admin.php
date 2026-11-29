<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Dashboard\Admin	Dashboard panel: one overview of every module
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Dashboard {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						The workbench's own screens
	 *	Dashboard					Landing panel: a handful of read-only numbers
	 *											already available from the other panels (element
	 *											counts, the last backup, recent activity, and one
	 *											tile per panel that reports a number through its
	 *											summary() - see \Nino\Admin\Panels), pulled together into
	 *											one overview instead of having to open each tab in
	 *											turn, under whatever areas a feature puts at its head
	 *											(see HEAD). Doesn't add any storage of its own
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		// The callback a feature answers to put an area at the head of the
		// dashboard, above the notices (see apiSummary())
		public const string HEAD = '/nino/admin/dashboard/head';

		public static function actions(): array {
			return [ 'dashboard/summary' => [ self::class, 'apiSummary' ] ];
		}

		public static function nav(): array {
			return [ 'dashboard', '/_admin/nav/dashboard', 0, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'notice', 'tile', 'element', 'activity' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-chart-column-icon lucide-chart-column"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.css' ),
			];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		/**
		 *	Gather the overview numbers. Being reachable by any authenticated
		 *	admin (\Nino\Admin\Admin::guard(), not guardPerm()) only covers the panel
		 *	itself - elements/lastBackup are basic operational info nobody's
		 *	gated behind a specific permission, but every tile a panel
		 *	contributes (see summary() in the panel contract) surfaces that
		 *	panel's own data and is included only for an admin who actually
		 *	holds its permission, same as opening the panel directly would
		 *	require.
		 *
		 *	'notices' are what needs somebody's attention, shown above the
		 *	tiles (worked out by notices(), which a caller without an account asks as
		 *	well): each is { text, values, link } - a fill key, what fills its
		 *	%s in order, and the #panel it leads to ('' for none). Mail that
		 *	fails is one for everybody who opens the dashboard, like
		 *	lastBackup: the record holds no address and no word a transport
		 *	said. Texts still to translate are the Text panel's business and
		 *	only an account allowed to open it is told. What is wrong with the
		 *	legal texts is told to one that may edit elements.
		 *
		 *	'head' is what the areas above the notices are drawn from: name =>
		 *	data, each name registered by a script of the same feature (see
		 *	assets/admin.js, head). The kernel knows none of them: a feature
		 *	adds its entry in a callback of HEAD, which is handed the entries
		 *	so far and answers them with its own; an entry whose name is no
		 *	lower-case slug or whose data is no array is named in a warning and left out, and there is no
		 *	'head' in the answer where nothing is left
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSummary( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guard( $appData, $request ) === false )
				return;

			// The two numbers this panel fetches itself rather than through
			// summary() come from two other modules, and a module is a
			// directory a delivery may not have brought: asked for, never
			// assumed. What is missing is left out of the answer, and the
			// script draws the card it has data for (see assets/admin.js)
			//
			// The notices are notices()'s, as the account that asks may see them; the
			// key that names one for other callers is not the script's business
			$body = [ 'tiles' => [], 'notices' => array_map( static fn( array $notice ): array => array_diff_key( $notice, [ 'key' => true ] ), self::notices( $appData ) ) ];

			if( class_exists( '\\Nino\\Modules\\Backups' ) === true )
				$body['lastBackup'] = \Nino\Modules\Backups::lastDate( $appData );

			// Before the types are counted: what a callback puts in place - a
			// type of elements, say - is one of them
			$head = self::_head( $appData );

			if( $head !== [] )
				$body['head'] = $head;

			if( class_exists( '\\Nino\\Modules\\Elements\\Admin' ) === true )
				$body['elements'] = \Nino\Modules\Elements\Admin::typeCounts( $appData );

			foreach( \Nino\Admin\Admin::allPanels( $appData ) as $panel ) {

				if( method_exists( $panel['class'], 'summary' ) === false )
					continue;

				if( \Nino\Admin\Admin::mayUse( $appData, $panel ) === false )
					continue;

				$tile = $panel['class']::summary( $appData );

				if( is_array( $tile ) === true )
					$body['tiles'][] = [ 'panel' => $panel['uri'], 'value' => (string) ( $tile['value'] ?? '' ), 'label' => (string) ( $tile['label'] ?? $panel['label'] ) ];
			}

			if( class_exists( '\\Nino\\Modules\\Logs\\Admin' ) === true
				&& \Nino\Auth::checkPermission( $appData, \Nino\Modules\Logs\Admin::VIEW_PERM ) === true )
				$body['recentActivity'] = \Nino\Modules\Logs\Admin::recentLines( $appData, 8 );

			$request['/nino/http/response']['body'] = $body;
		}

		/**
		 *	What needs attention, as data: the notices the Dashboard draws above its tiles, in
		 *	their order, each { key, text, values, link } - the fill key of its sentence, what
		 *	fills its %s in order, the #panel it leads to ('' for none) and a key that names it
		 *	for as long as it is the same finding ('mail', 'untranslated:<locale>', 'legal-<kind>:<hash of its values>'):
		 *	the numbers a notice counts are no part of it, so a count that moves is the one finding.
		 *	apiSummary() answers these, and nothing else in the kernel works notices out.
		 *
		 *	By default what the account that is signed in may see: mail that fails is for everybody,
		 *	a cron job of the outbox that does not run for one that may change the configuration,
		 *	texts still to translate for one that may open the Text panel, what is wrong with the
		 *	legal texts for one that may edit elements. $everyone leaves those questions out,
		 *	for a caller that answers to no account - a feature that reports to the owner of the
		 *	site - and has decided on its own who may read the answer. Reads only, writes nothing
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$everyone			Every notice, whatever the signed-in account may open
		 *
		 *	@return 	array										[ [ 'key', 'text', 'values', 'link' ], ... ]
		 */
		public static function notices( array &$appData, bool $everyone = false ): array {

			$notices	= [];
			$failure	= \Nino\Mail::failure( $appData );

			// A feature that is switched on and not installed - the project had it when the kernel delivered it - draws nothing and is said first,
			// before the notices it causes (the pages of the legal texts that no menu draws): the Features panel has the same sentence
			if( class_exists( '\\Nino\\Modules\\Features\\Admin' ) === true && ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Features\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Features::missing( $appData ) as $name )
					$notices[] = [ 'key' => 'feature-missing:'. $name, 'text' => '/_admin/dashboard/notice/feature-missing', 'values' => [ $name ], 'link' => \Nino\AdminAddress::of( 'features' ) ];

			if( $failure !== null )
				$notices[] = [ 'key' => 'mail', 'text' => '/_admin/dashboard/notice/mail', 'values' => [ $failure['since'], (string) $failure['count'] ], 'link' => '' ];

			// The outbox has been used and the command of the cron job has not been seen for a while (or ever): mails wait for a visitor, and a
			// round mail goes out only with the command. The line to put in the crontab names a path of the server, which is the business of
			// whoever may change the configuration. The outbox counts as used from the secret it makes with its first mail
			if( class_exists( '\\Nino\\Modules\\Config\\Admin' ) === true && ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Config\Admin::MANAGE_PERM ) === true )
				&& is_file( \Nino\Filesystem::path( $appData, \Nino\MailQueue::SECRET ) ) === true ) {

				$last = \Nino\Mail::cron( $appData );

				if( $last === null )
					$notices[] = [ 'key' => 'mail-cron', 'text' => '/_admin/dashboard/notice/mail-cron-never', 'values' => [ self::_cronEntry() ], 'link' => '' ];
				else if( \Nino\MailQueue::now( $appData ) - $last > \Nino\Mail::CRON_STALE )
					$notices[] = [ 'key' => 'mail-cron', 'text' => '/_admin/dashboard/notice/mail-cron', 'values' => [ date( 'Y-m-d H:i', $last ), self::_cronEntry() ], 'link' => '' ];
			}

			if( class_exists( '\\Nino\\Modules\\Text\\Admin' ) === true
				&& ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Text\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Modules\Text\Admin::untranslatedCounts( $appData ) as $locale => $count )
					$notices[] = [ 'key' => 'untranslated:'. $locale, 'text' => '/_admin/dashboard/notice/untranslated', 'values' => [ (string) $count, (string) $locale ], 'link' => \Nino\AdminAddress::of( 'text' ) ];

			// What is wrong with the imprint and the privacy policy - a placeholder
			// with no value, a language without a path, a page in no menu - is the
			// business of whoever may edit elements, and only the module knows. At
			// most eight lines (see \Nino\Modules\Legal::notices(), which has
			// none where the module is not active). Read for the dashboard, and
			// for a feature that reports them after a page request - never by
			// the page request itself
			if( class_exists( '\\Nino\\Modules\\Legal' ) === true && class_exists( '\\Nino\\Modules\\Elements\\Admin' ) === true
				&& ( $everyone === true || \Nino\Auth::checkPermission( $appData, \Nino\Modules\Elements\Admin::MANAGE_PERM ) === true ) )
				foreach( \Nino\Modules\Legal::notices( $appData ) as $notice ) {

					$kind = basename( (string) $notice['text'] );

					// "and n more" counts, and a count is no part of a name
					$notices[] = [ 'key' => $kind === 'legal-more' ? $kind : $kind. ':'. substr( sha1( (string) json_encode( $notice['values'] ) ), 0, 10 ) ] + $notice;
				}

			return $notices;
		}

		/**
		 *	The line of the crontab that runs the command of the outbox of this installation: every minute, with the directories that the
		 *	entry point of the project names (they are defined from the environment of the command, see deliver.php) and the command of the
		 *	kernel that is running. 'php' stands for the binary - under php-fpm PHP_BINARY is no command line binary. A crontab reads a
		 *	percent sign as a line feed, whatever the quotes round it, so each one is written \% ; a path with a control character or a
		 *	backslash in it cannot be written in one line, and the line of the manual stands in its place
		 *
		 *	@return 	string
		 */
		private static function _cronEntry(): string {

			$command		= dirname( __DIR__, 5 ). '/_nino/Nino/MailQueue/deliver.php';
			$directories	= [];

			foreach( [ 'NINO_PRIVATE_DIR', 'NINO_CONFIG_DIR', 'NINO_APP_DIR', 'NINO_FEATURES_DIR' ] as $name )
				if( defined( $name ) === true && is_string( constant( $name ) ) === true && constant( $name ) !== '' )
					$directories[$name] = (string) constant( $name );

			if( preg_match( '/[\x00-\x1F\x7F\\\\]/', implode( ' ', array_merge( [ $command ], $directories ) ) ) === 1 )
				return '* * * * * php /path/to/site/_nino/Nino/MailQueue/deliver.php';

			$quote	= static fn( string $value ): string => preg_match( '~^[A-Za-z0-9_./@:+-]+$~D', $value ) === 1 ? $value : escapeshellarg( $value );
			$line		= '* * * * * ';

			foreach( $directories as $name => $value )
				$line .= $name. '='. $quote( $value ). ' ';

			return str_replace( '%', '\\%', $line. 'php '. $quote( $command ) );
		}

		/**
		 *	One notice as a sentence in a language - the words of this module's own text/<locale>.php
		 *	with the values in place of the %s, in order, as the Dashboard's script sets them.
		 *	For a caller that has no workbench session to read the words from: a mail, say. A language
		 *	the module has no file for is said in English, and so is a notice whose text the file lacks;
		 *	one that no file has is the empty string. Plain text, never markup
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$notice				One of notices()
		 *	@param		string		$locale				A language of the site, eg. 'de_DE'
		 *
		 *	@return 	string
		 */
		public static function sentence( array &$appData, array $notice, string $locale ): string {

			$key = '[['. (string) ( $notice['text'] ?? '' ). ']]';
			$sentence = '';

			foreach( preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $locale ) === 1 ? [ $locale, 'en_US' ] : [ 'en_US' ] as $language ) {

				$file = dirname( __DIR__ ). '/text/'. $language. '.php';
				$words = is_file( $file ) === true ? include $file : [];

				if( is_array( $words ) === true && is_string( $words[$key] ?? null ) === true && $words[$key] !== '' ) {
					$sentence = $words[$key];
					break;
				}
			}

			// From where the last value ended: a value that holds a %s is text, not a place
			$from = 0;

			foreach( (array) ( $notice['values'] ?? [] ) as $value ) {

				$at = strpos( $sentence, '%s', $from );

				if( $at === false )
					break;

				$sentence	= substr_replace( $sentence, (string) $value, $at, 2 );
				$from			= $at + strlen( (string) $value );
			}

			return $sentence;
		}

		/**
		 *	The areas of the head: every callback of HEAD is handed the areas so far and
		 *	asked on its own, and what it answers is taken area by area. A callback is a
		 *	feature's code and must not take the Dashboard down: one that throws, or
		 *	answers no list, is named and its answer dropped, the areas of the others stay;
		 *	an entry whose name is no lower-case slug or whose data is no array is named
		 *	and left out; a name that is taken stays with the callback that had it first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										name => data
		 */
		private static function _head( array &$appData ): array {

			$head = [];

			foreach( \Nino\Callbacks::registered( $appData, self::HEAD ) as $callback ) {

				$handed = $head;

				try {
					$answer = call_user_func_array( $callback, [ &$appData, &$handed ] ) ?? $handed;
				}
				// What ends a request ends this one: a callback that drops its areas is no callback that ends it
				catch( \Nino\Failure $failure ) {
					throw $failure;
				}
				catch( \Throwable $error ) {
					trigger_error( 'Dashboard head: a callback threw '. get_class( $error ). ' and its areas are dropped', E_USER_WARNING );
					continue;
				}

				if( is_array( $answer ) === false ) {
					trigger_error( 'Dashboard head: a callback answered '. gettype( $answer ). ', not a list of areas, and its answer is dropped', E_USER_WARNING );
					continue;
				}

				foreach( $answer as $name => $data ) {

					if( array_key_exists( $name, $head ) === true ) {

						if( $head[$name] !== $data )
							trigger_error( 'Dashboard head: the area \''. $name. '\' is taken, the first one stays', E_USER_WARNING );

						continue;
					}

					if( is_string( $name ) === false || preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) !== 1 ) {
						trigger_error( 'Dashboard head: an area needs a lower-case slug for a name, \''. ( is_string( $name ) === true ? $name : gettype( $name ) ). '\' is left out', E_USER_WARNING );
						continue;
					}

					if( is_array( $data ) === false ) {
						trigger_error( 'Dashboard head: the area \''. $name. '\' needs an array for data and is left out', E_USER_WARNING );
						continue;
					}

					$head[$name] = $data;
				}
			}

			return $head;
		}
	}
}
