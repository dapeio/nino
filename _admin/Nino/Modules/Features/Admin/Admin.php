<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Features\Admin	Features panel: the installed features, switched on and off, and their settings
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Features {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Features					Every feature installed below features/ (see
	 *												\Nino\Features), one block each: what it is, whether
	 *												it is switched on, what stands in the way of switching
	 *												it on, and - behind a button of its own, on a screen of
	 *												its own - the settings its manifest declares, as a
	 *												form. The kernel class does the work - discovery,
	 *												validation, the install unit, the module list, the
	 *												record in config.php - and this panel only drives it
	 *												and phrases the answers for the browser: names,
	 *												descriptions, labels and option labels are localized
	 *												here, once, in the interface language, so the script
	 *												renders what it gets.
	 *
	 *												A feature that has a panel of its own and declares
	 *												settings gets them there, as a Settings tab (see
	 *												Settings) - the entry says which, in settingsTab,
	 *												and this panel's screen then draws no form for it.
	 *
	 *												Two panes and one script-built tab strip: Available (what
	 *												the catalogue offers that is not already current -
	 *												install or update), Inactive, Active and Applications
	 *												(the named sets of features the catalogue offers, set up
	 *												as a whole by \Nino\Applications - the one code the setup
	 *												wizard sets them up with, here for the catalogue this
	 *												project reads and with no page, route or start page of
	 *												the project touched). apiList()
	 *												answers the installed features and, alongside them,
	 *												the catalogue as \Nino\Catalogue::cached() last left
	 *												it on disk - so the Available tab fills without a
	 *												request the moment the panel opens. Only the panel's
	 *												own Refresh action (apiCatalogue()) ever fetches; the
	 *												offers themselves are always recomputed against the
	 *												features on disk now, so an install since the last
	 *												fetch is reflected without a new one.
	 *
	 *												A secret never travels to the browser. The list says
	 *												whether one is stored, the form shows an empty
	 *												password input, and posting it empty keeps the value
	 *												(the kernel's rule, see Features::validateSettings()).
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/features/manage';

		// How many places of one shortcode the answer to a deactivation names
		private const int FOUND_PLACES = 10;

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		/**
		 *	This module's action map, merged into \Nino\Admin\Admin::handlePost()'s dispatch
		 *
		 *	@return 	array
		 */
		public static function actions(): array {
			return [
				'features/list' 			=> [ self::class, 'apiList' ],
				'features/activate' 	=> [ self::class, 'apiActivate' ],
				'features/deactivate'	=> [ self::class, 'apiDeactivate' ],
				'features/deactivate-refused'	=> [ self::class, 'apiDeactivateRefused' ],
				'features/reapply'		=> [ self::class, 'apiReapply' ],
				'features/settings' 	=> [ self::class, 'apiSettings' ],
				'features/remove'			=> [ self::class, 'apiRemove' ],
				'features/catalogue' 	=> [ self::class, 'apiCatalogue' ],
				'features/install' 		=> [ self::class, 'apiInstall' ],
				'features/application-plan' 	=> [ self::class, 'apiApplicationPlan' ],
				'features/application-apply' 	=> [ self::class, 'apiApplicationApply' ],
				'features/catalogue-offers'		=> [ self::class, 'apiPackages' ],
				'features/package-install'		=> [ self::class, 'apiPackageInstall' ],
				'features/package-update'			=> [ self::class, 'apiPackageUpdate' ],
				'features/package-remove'			=> [ self::class, 'apiPackageRemove' ],
				'features/package-preview'		=> [ self::class, 'apiPackagePreview' ],
			];
		}

		/**
		 *	Nav entry for this module - a system panel between Backups (10)
		 *	and Config (20)
		 *
		 *	@return 	array										[ uri, label, weight, group ]
		 */
		public static function nav(): array {
			return [ 'features', '/_admin/nav/features', 15, 'system' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual()).
		// Their lines are /_admin/features/manual/<handle>, where the headings of a feature's manual stand too
		// (\Nino\Features::MANUAL_SECTIONS and 'none'): a handle is never named like one of them
		public static function manual(): array {
			return [ 'intro', 'available', 'inactive', 'active', 'application' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-blocks-icon lucide-blocks"><path d="M10 22V7a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v11a3 3 0 0 0 3 3h15a1 1 0 0 0 1-1v-5a1 1 0 0 0-1-1H10"/><rect x="14" y="2" width="8" height="8" rx="1"/></svg>';
		}

		// Two panes, the levels the script steps through: the list - a head
		// with the tab strip and the two filters, an action bar, then the rows
		// of whichever tab is current - and one active feature's own screen
		public static function panes(): array {
			return [ 'features-list', 'features-detail' ];
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
				// The form of every Settings tab (see Settings), which the
				// registry builds without a script of its own
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/settings.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.css' ),
			];
		}

		// The module's own words, one <locale>.php per interface language
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		/**
		 *	The dashboard tile: how many features are switched on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										{ value, label }
		 */
		public static function summary( array &$appData ): array {

			$active = 0;

			foreach( \Nino\Features::all( $appData ) as $feature )
				if( $feature['active'] === true )
					$active++;

			return [ 'value' => $active, 'label' => '/_admin/features/label/active' ];
		}

		public static function log( string $action, array $data ): string {

			$key 		 = \Nino\Admin\Admin::postString( $data, 'key' );
			$version = \Nino\Admin\Admin::postString( $data, 'version' );
			$application = \Nino\Admin\Admin::postString( $data, 'application' );
			$feature = \Nino\Admin\Admin::postString( $data, 'feature' );
			$dir		 = \Nino\Admin\Admin::postString( $data, 'dir' );
			$kind		 = in_array( $data['kind'] ?? null, \Nino\Packages::KINDS, true ) === true ? $data['kind'] : 'package';

			return match( $action ) {
				'features/activate' 	=> 'Activate feature "'. $key. '"',
				'features/deactivate'	=> 'Deactivate feature "'. $key. '"',
				'features/deactivate-refused'	=> 'Deactivate refused feature directory "'. $dir. '"',
				'features/reapply'		=> 'Apply the unit of feature "'. $key. '" again',
				'features/settings' 	=> 'Edit settings of feature "'. $key. '"',
				'features/remove'			=> 'Remove the directory of feature "'. $key. '"',
				'features/install' 		=> 'Install feature "'. $key. '" '. $version,
				'features/package-install'	=> 'Install '. $kind. ' "'. $key. '" '. $version,
				'features/package-update'		=> 'Update '. $kind. ' "'. $key. '" to '. $version,
				'features/package-remove'		=> 'Remove '. $kind. ' "'. $key. '"',
				'features/application-apply' 	=> 'Set up application "'. $application. '": feature "'. $feature. '"',
				default 							=> '',
			};
		}

		/**
		 *	Every installed feature with its state and its settings form, the
		 *	directory they are read from, the configured catalogue url ('' when
		 *	switched off - the Available tab's own empty state, and the reason
		 *	the panel offers no Refresh button) and whether the features
		 *	directory is writable, and the last cached catalogue, if there is
		 *	one - so the Available tab fills without a request of its own,
		 *	see \Nino\Catalogue::cached(), and the directories whose manifest
		 *	was refused with the reason ('rejected', see \Nino\Features::rejected()) - and the features that are switched on and have no directory
		 *	('missing' of an entry, see \Nino\Features::missing())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$locale 	= \Nino\Admin\Admin::sessionLocale( $appData );
			$features	= [];

			foreach( \Nino\Features::all( $appData ) as $feature )
				$features[] = self::_entry( $appData, $feature, $locale );

			self::_byName( $features );

			// The directories whose manifest the kernel refused: not features, but listed with the
			// reason, which the log holds too - a feature that vanishes without a word is the worst answer
			// 'active' where the class of the directory is listed in the modules all the same: that feature
			// runs unfinished, and the panel says so under Active
			$rejected = [];
			$running	= \Nino\Features::rejectedActive( $appData );
			$missing	= \Nino\Features::missing( $appData );
			foreach( \Nino\Features::rejected( $appData ) as $directory => $reason )
				$rejected[] = [ 'dir' => (string) $directory, 'reason' => $reason, 'active' => isset( $running[$directory] ), 'missing' => in_array( (string) $directory, $missing, true ) ];

			\Nino\Http::ok( $request, [
				'dir'					=> self::_dir(),
				'rejected'		=> $rejected,
				'catalogueUrl'	=> \Nino\Catalogue::url( $appData ),
				'writable'		=> \Nino\Catalogue::writable(),
				'catalogue'		=> self::_cachedCatalogue( $appData, $locale ),
				'features'		=> $features,
			] );
		}

		/**
		 *	Switch a feature on - or, for an active one whose manifest moved
		 *	ahead of the recorded version, apply the update (the kernel's one
		 *	step for both, see Features::activate()). Answers the feature's
		 *	entry and 'switchedOn': what is on now that was not before, the
		 *	requirements among it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiActivate( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_switch( $appData, $request, true );
		}

		/**
		 *	Switch a feature off - its class leaves the module list, everything
		 *	it keeps stays. Answers the feature's entry, 'found': where its
		 *	shortcodes still stand in the project's templates, texts and elements,
		 *	and 'privacy': the titles of the sections of the privacy policy that
		 *	still describe it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDeactivate( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_switch( $appData, $request, false );
		}

		/**
		 *	Switch off a feature whose manifest is refused and whose class is still
		 *	listed in the modules - the one the list shows under Active with the
		 *	reason, and which apiDeactivate() does not know by any key. Its class
		 *	leaves '/nino/modules' and nothing else happens: what a feature's
		 *	deactivation reads from its manifest - the shortcodes it leaves in pages, the sections of
		 *	the privacy policy that still describe it, whether another one requires it - is not known of a manifest
		 *	nobody can read, so the answer carries none of it. Nothing is deleted. Asked for by directory name, and only for one
		 *	that \Nino\Features::rejectedActive() lists
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDeactivateRefused( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_changing( $appData, $request, static function( array &$appData, array &$request ): void {

				$directory = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'dir' );

				if( isset( \Nino\Features::rejectedActive( $appData )[$directory] ) === false ) {
					self::_unknown( $request );
					return;
				}

				$result = \Nino\Features::deactivateRefused( $appData, $directory );

				if( $result !== true ) {
					\Nino\Http::fail( $request, 400, $result, 'features_deactivate_failed', [ $result ] );
					return;
				}

				\Nino\Http::ok( $request, [ 'deactivated' => $directory ] );
			} );
		}

		/**
		 *	Apply the install unit of an active feature again, which is what an
		 *	activation does and an update with it (see \Nino\Features::activate()):
		 *	add-only, so a route, a file, a template, an element type, a text or an
		 *	element the project has stays as it is and only what is missing is
		 *	placed. Answers 'applied', for each kind of thing what was added and
		 *	what was there already. Refused for a feature that is off - Activate is
		 *	its way - for one that brings no unit, for one that has an update waiting,
		 *	which the update applies with the migration its new version may bring, and
		 *	for one that cannot run or whose requirement is off, has an update waiting
		 *	or cannot run: an activation would switch it on or update it, which this
		 *	does not say. Elements the project deleted from a type it has do not come
		 *	back; a type it does not have comes with its elements
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiReapply( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_changing( $appData, $request, static function( array &$appData, array &$request ): void {

				$key			= self::_key( \Nino\Admin\Admin::postData() );
				$feature	= $key === null ? null : \Nino\Features::get( $appData, $key );

				if( $feature === null ) {
					self::_unknown( $request );
					return;
				}

				if( $feature['active'] === false ) {
					\Nino\Http::fail( $request, 400, 'feature "'. $key. '" is off - switch it on instead', 'features_reapply_inactive' );
					return;
				}

				if( is_dir( $feature['dir']. '/install' ) === false ) {
					\Nino\Http::fail( $request, 400, 'feature "'. $key. '" brings no install unit', 'features_reapply_unit' );
					return;
				}

				if( $feature['update'] === true ) {
					\Nino\Http::fail( $request, 400, 'feature "'. $key. '" has an update waiting - apply it first', 'features_reapply_update' );
					return;
				}

				if( $feature['problems'] !== [] ) {
					$reason = implode( '; ', $feature['problems'] );
					\Nino\Http::fail( $request, 400, 'feature "'. $key. '" cannot be activated: '. $reason, 'features_reapply_problems', [ $reason ] );
					return;
				}

				// The unit is applied as an activation applies it, and an activation switches on a requirement that is off and applies the
				// update that waits for one: neither is what this asks for, so it is not asked while one of them would happen
				$blocking = [];
				foreach( $feature['requires'] as $required ) {
					$have = \Nino\Features::get( $appData, $required );
					if( $have === null || $have['active'] === false || $have['update'] === true || $have['problems'] !== [] )
						$blocking[] = $have === null ? $required : \Nino\Features::localized( $have['name'], \Nino\Admin\Admin::sessionLocale( $appData ) );
				}

				if( $blocking !== [] ) {
					\Nino\Http::fail( $request, 400, 'feature "'. $key. '" requires '. implode( ', ', $blocking ). ', which is off, has an update waiting or cannot run', 'features_reapply_requires', [ implode( ', ', $blocking ) ] );
					return;
				}

				$report	= [];
				$result	= \Nino\Features::activate( $appData, $key, [], $report, true );

				if( $result !== true ) {
					\Nino\Http::fail( $request, 400, $result, 'features_activate_failed', [ $result ] );
					return;
				}

				self::_answer( $appData, $request, $key, [ 'applied' => $report ] );
			} );
		}

		/**
		 *	Delete an inactive feature's directory - the one step deactivating
		 *	deliberately leaves out, and the one this panel could not do at
		 *	all. What the feature kept stays: its settings, its files under
		 *	data/, the templates and texts its unit copied once. Putting the
		 *	same feature back therefore finds its settings where it left them.
		 *	Answers 'privacy' as the deactivation does - asked before the
		 *	directory goes, because the sections it brought are read from there
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiRemove( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			// Under the lock of the features from the first look at the directory
			// to the last: see _changing()
			self::_changing( $appData, $request, [ self::class, '_remove' ] );
		}

		/**
		 *	The step of apiRemove(), under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		private static function _remove( array &$appData, array &$request ): void {

			$key = self::_key( \Nino\Admin\Admin::postData() );

			$feature = $key === null ? null : \Nino\Features::get( $appData, $key );

			if( $feature === null ) {
				self::_unknown( $request );
				return;
			}

			// An active feature is not a directory that cannot be removed: its own code
			if( $feature['active'] === true ) {
				\Nino\Http::fail( $request, 400, 'feature "'. $key. '" is active - switch it off before removing it', 'features_remove_active' );
				return;
			}

			// Before the directory is gone: the sections are read from its unit
			$privacy = self::_privacy( $appData, $key );

			$result = \Nino\Features::remove( $appData, $key );

			if( $result !== true ) {
				\Nino\Http::fail( $request, 400, $result, 'features_remove_failed', [ $result ] );
				return;
			}

			\Nino\Http::ok( $request, [ 'removed' => $key, 'privacy' => $privacy ] );
		}

		/**
		 *	The refusal of a change that did not get the lock: 409 and
		 *	'features_busy' while another change holds it, 500 and
		 *	'features_lock_failed' where the lock file cannot be opened
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$reason				What \Nino\Features::lock() answered
		 *
		 *	@return 	void
		 */
		private static function _notLocked( array &$request, string $reason ): void {

			if( $reason === \Nino\Features::BUSY )
				\Nino\Http::fail( $request, 409, $reason, 'features_busy' );
			else
				\Nino\Http::fail( $request, 500, $reason, 'features_lock_failed' );
		}

		/**
		 *	The refusal for a key that names no feature that is there
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		private static function _unknown( array &$request ): void {

			\Nino\Http::fail( $request, 400, 'unknown feature', 'features_unknown' );
		}

		/**
		 *	Run one change of a feature's state under the lock of the features
		 *	(\Nino\Features::lock()): the look at what is there and the
		 *	write that follows it are one step, whichever other change - from
		 *	another session, another request - is under way. One that finds
		 *	the lock taken is answered 409, 'features_busy', and does nothing
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		callable	$change				function( array &$appData, array &$request ): void
		 *
		 *	@return 	void
		 */
		private static function _changing( array &$appData, array &$request, callable $change ): void {

			$locked = \Nino\Features::lock( $appData );

			if( $locked !== true ) {
				self::_notLocked( $request, $locked );
				return;
			}

			try {
				$change( $appData, $request );
			}
			finally {
				\Nino\Features::unlock( $appData );
			}
		}

		/**
		 *	Save one feature's settings form in one write. The kernel checks
		 *	every field before it accepts any, so a single bad value leaves
		 *	config.php as it was - and every rejected field is named in the
		 *	answer, so the form can be fixed in one go
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSettings( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			// The record of the versions is written on the file under the lock
			self::_changing( $appData, $request, [ self::class, '_settings' ] );
		}

		/**
		 *	The step of apiSettings(), under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		private static function _settings( array &$appData, array &$request ): void {

			$data 	= \Nino\Admin\Admin::postData();
			$key 		= self::_key( $data );
			$fields	= $data['fields'] ?? null;

			if( $key === null || \Nino\Features::get( $appData, $key ) === null ) {
				self::_unknown( $request );
				return;
			}

			if( is_array( $fields ) === false ) {
				\Nino\Http::fail( $request, 400, 'no fields posted' );
				return;
			}

			$problems = [];
			$errors 	= \Nino\Features::saveSettings( $appData, $key, $fields, $problems );

			if( $errors !== [] ) {

				// A whole-form error (the kernel's key '') is its message
				// alone; a field's is named, so the form can point at it:
				// the first one that is named is the field of the answer
				$messages = [];
				$field		= '';
				foreach( $errors as $name => $message ) {
					$messages[] = (string) $name === '' ? (string) $message : $name. ': '. $message;
					if( $field === '' )
						$field = (string) $name;
				}

				// What is wrong with each setting as a code and its limits, for the form to say beside the field in the interface language;
				// a refusal of the whole form (the lock, an unknown feature) has none and is said by its own sentence
				if( $problems === [] )
					\Nino\Http::fail( $request, 400, implode( '; ', $messages ), '', [], $field );
				else {
					\Nino\Http::fail( $request, 400, implode( '; ', $messages ), 'features_settings', [], $field );
					$request['/nino/http/response']['body']['problems'] = $problems;
				}

				return;
			}

			self::_answer( $appData, $request, $key );
		}

		/**
		 *	Refresh the catalogue - two requests to its url, believed only
		 *	with the signature (see Catalogue::fetch()) - and answer what it
		 *	offers this installation, phrased for the browser. Only ever on
		 *	request: the panel opens from \Nino\Catalogue::cached() alone (see
		 *	apiList()), and the script posts this when Refresh catalogue is
		 *	pressed. A successful fetch leaves the cache fresh on disk too, so
		 *	the next apiList() needs no request of its own.
		 *
		 *	A catalogue switched off is said in the interface language; every
		 *	other reason is the kernel's own English sentence, behind a phrase
		 *	of ours
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiCatalogue( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			if( \Nino\Catalogue::url( $appData ) === '' ) {
				\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/catalogue-off', 'the catalogue is switched off' ) );
				return;
			}

			$catalogue = \Nino\Catalogue::fetch( $appData );

			if( is_string( $catalogue ) === true ) {
				\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/catalogue-reason', $catalogue ) );
				return;
			}

			$locale	= \Nino\Admin\Admin::sessionLocale( $appData );
			$cached	= \Nino\Catalogue::cached( $appData );

			\Nino\Http::ok( $request, [
				'fetched'				=> self::_fetched( $cached['fetched'] ?? time() ),
				'writable'			=> \Nino\Catalogue::writable(),
				'offers'				=> self::_offers( $appData, $catalogue, $locale ),
				'applications'	=> self::_applications( $appData, $catalogue, $locale ),
			] );
		}

		/**
		 *	Install one catalogue entry and the requirements it brings: the kernel
		 *	downloads, verifies and places them (see Catalogue::install()), and this switches
		 *	the feature on unless the project has said otherwise. Answers the
		 *	feature's entry as the list would show it now, whether it was switched
		 *	on ('activated'), whether an update is pending ('pending'), what was
		 *	placed besides it ('required') and what is on now that was not before
		 *	('switchedOn', empty unless it was switched on)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiInstall( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			// What is placed and what is switched on after it are one change
			self::_changing( $appData, $request, [ self::class, '_install' ] );
		}

		/**
		 *	The step of apiInstall(), under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		private static function _install( array &$appData, array &$request ): void {

			$data 		= \Nino\Admin\Admin::postData();
			$key 			= self::_key( $data );
			$version	= self::_version( $data );

			if( $key === null || $version === null ) {
				\Nino\Http::fail( $request, 400, 'no feature key and version posted', 'features_invalid' );
				return;
			}

			// Read before the directory changes: whether it is on now decides
			// what happens after the files are in place
			$before 		= \Nino\Features::get( $appData, $key );
			$wasActive	= $before !== null && $before['active'] === true;
			$isNew			= $before === null;

			// Taken here, not after: install() forgets the features it read, and
			// what it placed counts as not on before - which is what names the
			// ones this switches on
			$wasOn			= $isNew === true ? self::_activeKeys( $appData ) : [];

			$result = \Nino\Catalogue::install( $appData, \Nino\Packages::FEATURE, $key, $version );

			if( $result !== true ) {
				\Nino\Http::fail( $request, 400, $result, 'features_install_failed', [ $result ] );
				return;
			}

			/*	Switched on, unless the project has already said otherwise. Three
				cases, and only the last is a decision this must not make:

				  - it was active: activating again is how the update is applied,
				    which is one step for both in the kernel (Features::activate())
				    - but not in this request. This one booted with the previous
				    version's class, and the hook the new version brought can only
				    run in a request that loads the new one; activate() refuses
				    here (see there). So the answer says the update is pending,
				    and the panel activates again in a request of its own;
				  - it was not in the directory at all: pressing Install is a
				    project saying it wants the feature, and leaving it in the
				    Inactive tab made that take two presses for the one intention;
				  - it is there and switched off: somebody switched it off. A newer
				    version of it is not them changing their mind, so it stays off
				    and keeps its Activate.

				What it requires comes with it either way - activate() walks the
				requirements itself, so a feature that pulled two others in with it
				is switched on together with them	*/
			$report = [];

			if( $isNew === true ) {

				$result = \Nino\Features::activate( $appData, $key, [], $report );

				// The directory is already the new one, and that is the half a
				// failure here must still report: the list would otherwise show a
				// feature waiting with no word on why it is not on
				if( $result !== true ) {

					// ...and the log has to carry that half too. The shell
					// records an action only where it answered 200 (see
					// \Nino\Admin\Admin::handlePost()), so the placement -
					// files written into the project, by somebody, at a time -
					// went unrecorded whenever the activation behind it failed.
					// An audit trail that drops what happened because what
					// followed it did not is not one
					$actor = \Nino\Auth::getCurrentUser( $appData );
					if( $actor !== false )
						\Nino\Admin\Admin::record( $appData, $actor['mail'], self::log( 'features/install', [ 'key' => $key, 'version' => $version ] ). ' (not activated: '. $result. ')' );

					\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/activate-after-install', $result ), 'features_install_inactive', [ $result ] );
					return;
				}
			}

			$feature = \Nino\Features::get( $appData, $key );

			if( $feature === null ) {
				\Nino\Http::fail( $request, 500, 'feature "'. $key. '" disappeared', 'features_unknown' );
				return;
			}

			// Everything the install placed, in the order it did - the feature
			// asked for, and the requirements it pulled in ahead of itself.
			// The panel names them, because a project that pressed Install on
			// one feature and got three has to be told which three
			$installed = array_values( array_filter(
				array_map( static fn( array $placed ): string => $placed['key'], (array) ( $appData['./nino/catalogue/placed'] ?? [] ) ),
				static fn( string $installedKey ): bool => $installedKey !== $key
			) );

			\Nino\Http::ok( $request, [
				'feature'		=> self::_entry( $appData, $feature, \Nino\Admin\Admin::sessionLocale( $appData ) ),
				'activated'	=> $isNew,
				'pending'		=> $wasActive,
				'required'	=> $installed,
				// What is on now that was not before, the requirements among it -
				// 'required' says what was placed, which is not the same: a
				// requirement already in the directory but switched off is not
				// placed and is switched on all the same
				'switchedOn'	=> $isNew === true ? self::_switchedOn( $appData, $wasOn, $key ) : [],
				'skipped'		=> $isNew === true ? self::_skipped( $appData, $key, $report ) : [],
			] + ( $isNew === true ? self::_menusAnswer( self::_menus( $appData, $key, $report ) ) : [] ) );
		}

		/**
		 *	What the catalogue offers of one kind - features or themes -, for a panel that shows them: from the catalogue that is kept on
		 *	disk, or, where 'refresh' is true, from the one fetched now (two requests, believed with the signature, see \Nino\Catalogue::fetch()). The offers
		 *	are recomputed against what is on disk now, so an install since the last fetch is reflected without a new one. The answer is
		 *	{ kind, catalogue: null } where nothing is kept, else
		 *	{ kind, fetched, writable, catalogueUrl, offers: [ ... ], unreadable: [ { key, reason } ] }: an offer has key, name, description, version,
		 *	nino, ext, requires (the keys of the features it asks for), released, size, state ('available', 'current', 'upgrade', 'incompatible'), local,
		 *	needs ({ features, fonts }: what it asks for that is not there), blocked (the features that cannot be had), preview (whether it has a picture to
		 *	ask for with features/package-preview), blocks ({ key, category }) and, of a theme, fonts and parts ({ group, feature, contract }), of a feature
		 *	category and maturity. 'unreadable' are the entries of the kind that were left out, with the reason
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiPackages( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$kind = self::_kind( $data, \Nino\Packages::KINDS );

			if( $kind === null ) {
				\Nino\Http::fail( $request, 400, 'no kind of package posted', 'features_package_invalid' );
				return;
			}

			if( ( $data['refresh'] ?? false ) === true ) {

				if( \Nino\Catalogue::url( $appData ) === '' ) {
					\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/catalogue-off', 'the catalogue is switched off' ) );
					return;
				}

				$catalogue = \Nino\Catalogue::fetch( $appData );

				if( is_string( $catalogue ) === true ) {
					\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/catalogue-reason', $catalogue ) );
					return;
				}
			}

			$catalogue = \Nino\Catalogue::cached( $appData );

			if( $catalogue === null ) {
				\Nino\Http::ok( $request, [ 'kind' => $kind, 'catalogue' => null, 'catalogueUrl' => \Nino\Catalogue::url( $appData ) ] );
				return;
			}

			$locale = \Nino\Admin\Admin::sessionLocale( $appData );
			$offers = [];

			foreach( \Nino\Catalogue::offers( $appData, $catalogue, $kind ) as $offer )
				$offers[] = self::_package( $offer, $locale );

			self::_byName( $offers );

			\Nino\Http::ok( $request, [
				'kind'					=> $kind,
				'catalogue'			=> true,
				'catalogueUrl'	=> \Nino\Catalogue::url( $appData ),
				'fetched'				=> self::_fetched( $catalogue['fetched'] ),
				'writable'			=> \Nino\Catalogue::writable(),
				'offers'				=> $offers,
				'unreadable'		=> array_values( array_map(
					static fn( array $left ): array => [ 'key' => $left['key'], 'reason' => $left['reason'] ],
					array_filter( (array) $catalogue['unreadable'], static fn( array $left ): bool => $left['kind'] === $kind )
				) ),
			] );
		}

		/**
		 *	Install a theme of the catalogue, with the features it asks for that the project does not have: the kernel downloads,
		 *	verifies, checks that no code is in it and places it (see \Nino\Catalogue::install()), and this switches the features it placed on, as an
		 *	install of a feature does. A package that is there is refused: that is an update. Answers the package as the list would show it now, what was
		 *	placed - { kind, key, version } in the order it was - and what is on now that was not before
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiPackageInstall( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_changing( $appData, $request, static function( array &$appData, array &$request ): void {
				self::_packagePlace( $appData, $request, false );
			} );
		}

		/**
		 *	Update a theme to the version the catalogue offers; what is installed in the version is replaced whole. A package that is not
		 *	there is refused: that is an install. Answers as apiPackageInstall() does
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiPackageUpdate( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_changing( $appData, $request, static function( array &$appData, array &$request ): void {
				self::_packagePlace( $appData, $request, true );
			} );
		}

		/**
		 *	The step of apiPackageInstall() and apiPackageUpdate(), under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		bool			$update				Whether the package has to be there
		 *
		 *	@return 	void
		 */
		private static function _packagePlace( array &$appData, array &$request, bool $update ): void {

			$data		= \Nino\Admin\Admin::postData();
			$kind		= self::_kind( $data, [ \Nino\Packages::THEME ] );
			$key		= self::_packageKey( $data );
			$version	= self::_version( $data );

			if( $kind === null || $key === null || $version === null ) {
				\Nino\Http::fail( $request, 400, 'no kind, key and version of a package posted', 'features_package_invalid' );
				return;
			}

			$local = \Nino\Packages::installed( $appData, $kind )[$key] ?? null;

			if( $update === false && $local !== null ) {
				\Nino\Http::fail( $request, 400, 'the package is installed already', 'features_package_installed' );
				return;
			}

			if( $update === true && $local === null ) {
				\Nino\Http::fail( $request, 400, 'the package is not installed', 'features_package_absent' );
				return;
			}

			// What is on now, and which features are there: what the install places that was not is switched on after it, the way the install of a feature does
			$wasOn	= self::_activeKeys( $appData );
			$had		= array_keys( \Nino\Features::all( $appData ) );

			$result = \Nino\Catalogue::install( $appData, $kind, $key, $version );

			if( $result !== true ) {
				\Nino\Http::fail( $request, 400, $result, 'features_package_failed', [ $result ] );
				return;
			}

			$skipped = [];
			$menus = [ 'added' => [], 'refused' => [], 'unnamed' => [] ];

			foreach( (array) ( $appData['./nino/catalogue/placed'] ?? [] ) as $placed ) {

				if( $placed['kind'] !== \Nino\Packages::FEATURE || in_array( $placed['key'], $had, true ) === true )
					continue;

				$unitReport = [];
				$activated = \Nino\Features::activate( $appData, $placed['key'], [], $unitReport );
				$skipped = array_merge( $skipped, self::_skipped( $appData, $placed['key'], $unitReport ) );
				$offered = self::_menus( $appData, $placed['key'], $unitReport );
				$menus = [ 'added' => array_merge( $menus['added'], $offered['added'] ), 'refused' => array_merge( $menus['refused'], $offered['refused'] ), 'unnamed' => array_merge( $menus['unnamed'], $offered['unnamed'] ) ];

				if( $activated !== true ) {

					$actor = \Nino\Auth::getCurrentUser( $appData );
					if( $actor !== false )
						\Nino\Admin\Admin::record( $appData, $actor['mail'], self::log( $update === true ? 'features/package-update' : 'features/package-install', [ 'kind' => $kind, 'key' => $key, 'version' => $version ] ). ' (feature "'. $placed['key']. '" not activated: '. $activated. ')' );

					\Nino\Http::fail( $request, 400, self::_say( $appData, '/_admin/features/error/activate-after-install', $activated ), 'features_install_inactive', [ $activated ] );
					return;
				}
			}

			$offer = \Nino\Catalogue::offers( $appData, \Nino\Catalogue::fetch( $appData ), $kind )[$key] ?? null;

			\Nino\Http::ok( $request, [
				'package'		=> $offer === null ? null : self::_package( $offer, \Nino\Admin\Admin::sessionLocale( $appData ) ),
				'placed'		=> array_values( (array) ( $appData['./nino/catalogue/placed'] ?? [] ) ),
				'switchedOn'	=> self::_switchedOn( $appData, $wasOn, $key ),
				'skipped'		=> $skipped,
			] + self::_menusAnswer( $menus ) );
		}

		/**
		 *	Take a theme away. What uses it is no reason to keep it - a site never hangs on a package -, and a panel that asks the
		 *	person says what uses it before it posts this. Under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiPackageRemove( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			self::_changing( $appData, $request, static function( array &$appData, array &$request ): void {

				$data		= \Nino\Admin\Admin::postData();
				$kind		= self::_kind( $data, [ \Nino\Packages::THEME ] );
				$key		= self::_packageKey( $data );

				if( $kind === null || $key === null ) {
					\Nino\Http::fail( $request, 400, 'no kind and key of a package posted', 'features_package_invalid' );
					return;
				}

				if( ( \Nino\Packages::installed( $appData, $kind )[$key] ?? null ) === null ) {
					\Nino\Http::fail( $request, 400, 'the package is not installed', 'features_package_absent' );
					return;
				}

				$result = \Nino\Catalogue::remove( $appData, $kind, $key );

				if( $result !== true ) {
					\Nino\Http::fail( $request, 400, $result, 'features_package_remove_failed', [ $result ] );
					return;
				}

				\Nino\Http::ok( $request, [ 'removed' => $key, 'kind' => $kind ] );
			} );
		}

		/**
		 *	The picture of a package, answered as a file: webp, kept below data/ by the kernel (see \Nino\Catalogue::preview(), which fetches it where it is
		 *	not kept yet). The name of the file is the digest the signed catalogue names, and no part of the request is a path
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiPackagePreview( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data		= \Nino\Admin\Admin::postData();
			$kind		= self::_kind( $data, \Nino\Packages::KINDS );
			$key		= self::_packageKey( $data );

			if( $kind === null || $key === null ) {
				\Nino\Http::fail( $request, 400, 'no kind and key of a package posted', 'features_package_invalid' );
				return;
			}

			$picture = \Nino\Catalogue::preview( $appData, $kind, $key );

			if( is_string( $picture ) === true ) {
				\Nino\Http::fail( $request, 400, $picture, 'features_preview_failed', [ $picture ] );
				return;
			}

			$request['/nino/http/response']['body']		= '';
			$request['/nino/http/response']['file']		= $picture['path'];
			$request['/nino/http/response']['header']['Content-Type']		= 'image/webp';
			$request['/nino/http/response']['header']['Content-Disposition']	= 'inline; filename="preview.webp"';
			$request['/nino/http/response']['header']['Cache-Control']	= 'private, max-age=3600';
			$request['/nino/http/response']['header']['X-Content-Type-Options']	= 'nosniff';
		}

		/**
		 *	The posted kind of package, or null when it is none of the ones given
		 *
		 *	@param		array 		$data					The posted payload
		 *	@param		array 		$allowed			Kinds
		 *
		 *	@return 	string|null
		 */
		private static function _kind( array $data, array $allowed ): ?string {

			$kind = $data['kind'] ?? null;

			return is_string( $kind ) === true && in_array( $kind, $allowed, true ) === true ? $kind : null;
		}

		/**
		 *	The posted key of a theme, or null when it is not one
		 *
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	string|null
		 */
		private static function _packageKey( array $data ): ?string {

			$key = $data['key'] ?? null;

			return is_string( $key ) === true && strlen( $key ) <= \Nino\Components::NAME_LENGTH && preg_match( \Nino\Components::NAME, $key ) === 1 ? $key : null;
		}

		/**
		 *	An offer of the catalogue as the browser gets it: names and descriptions in the language of the interface, and not the addresses of the archive
		 *	and of the picture
		 *
		 *	@param		array 		$offer				As \Nino\Catalogue::offers() answers it
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array
		 */
		private static function _package( array $offer, string $locale ): array {

			$package = [
				'kind'				=> $offer['kind'],
				'key'					=> $offer['key'],
				'name'				=> \Nino\Features::localized( $offer['name'], $locale ),
				'description'	=> \Nino\Features::localized( $offer['description'], $locale ),
				'version'			=> $offer['version'],
				'nino'				=> $offer['nino'],
				'ext'					=> $offer['php']['ext'],
				'requires'		=> $offer['requires'],
				'released'		=> $offer['released'],
				'size'				=> $offer['size'],
				'state'				=> $offer['state'],
				'local'				=> $offer['local'],
				'needs'				=> $offer['needs'],
				'blocked'			=> $offer['blocked'],
				'preview'			=> $offer['preview'] !== null,
			];

			if( $offer['kind'] === \Nino\Packages::FEATURE ) {

				$package['category'] = $offer['category'];
				$package['maturity'] = \Nino\Features::localized( $offer['maturity'] ?? '', $locale );

				return $package;
			}

			$package['blocks'] = $offer['blocks'];
			$package['fonts'] = $offer['fonts'];
			$package['parts'] = [];

			foreach( $offer['parts'] as $group => $part )
				$package['parts'][] = [ 'group' => $group, 'feature' => $part['feature'], 'contract' => $part['contract'] ];

			return $package;
		}


		/**
		 *	What setting an application up comes to, before anything is loaded:
		 *	the application as the catalogue lists it, and which of its features
		 *	are not on - in the order they are applied. Refuses what loading
		 *	needs and this server lacks, a catalogue that is off, unreadable or
		 *	not signed with the key config.php names, and an application that
		 *	catalogue does not list for this kernel. Answers nothing about the
		 *	project's pages, routes or start page: setting an application up
		 *	changes none of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiApplicationPlan( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$context = self::_application( $appData, $request );

			if( $context === null )
				return;

			\Nino\Http::ok( $request, [
				'application'	=> self::_applicationEntry( $appData, $context['catalogue'], $context['application'], \Nino\Admin\Admin::sessionLocale( $appData ) ),
				'todo'				=> \Nino\Applications::notOn( $appData, $context['application'] ),
			] );
		}

		/**
		 *	Set up one feature of an application: the one step the setup wizard
		 *	takes as well (\Nino\Applications::place()) - placed below features/
		 *	where it is not there, switched on where it is not on, with what it
		 *	requires. One feature to a request, so the script can show every one
		 *	as it happens and, where one fails, say which and go on from there:
		 *	what is on stays on, and a second round skips it. Only a feature the
		 *	application lists, from the catalogue config.php names, believed
		 *	after its signature; the key of anything else is a 400 before any
		 *	archive is downloaded (the signed index and its signature are read
		 *	first, for a key that is a slug). Answers the application as the list would show
		 *	it now and whether it is set up
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiApplicationApply( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$context = self::_application( $appData, $request );

			if( $context === null )
				return;

			$key = self::_slug( \Nino\Admin\Admin::postData(), 'feature' );

			// Only a feature of this application - not one the request made up,
			// and not one of another application of the catalogue
			if( $key === null || in_array( $key, $context['application']['features'], true ) === false ) {
				\Nino\Http::fail( $request, 400, 'not a feature of this application', 'features_application_feature' );
				return;
			}

			$result = \Nino\Applications::place( $appData, $context['catalogue'], $key );

			// Another change of the features holds the lock: nothing was touched
			if( $result['status'] === 409 || $result['reason'] === \Nino\Features::UNLOCKABLE ) {
				self::_notLocked( $request, $result['reason'] );
				return;
			}

			if( $result['status'] !== 200 ) {

				// The files are in the project, and the shell records an action
				// only where it answered 200 (see apiInstall())
				if( $result['placed'] === true ) {
					$actor = \Nino\Auth::getCurrentUser( $appData );
					if( $actor !== false )
						\Nino\Admin\Admin::record( $appData, $actor['mail'], self::log( 'features/application-apply', [ 'application' => $context['application']['key'], 'feature' => $key ] ). ' (not activated: '. $result['reason']. ')' );
				}

				\Nino\Http::fail( $request, $result['status'], $result['reason'], 'features_application_failed', [ $result['reason'] ] );
				return;
			}

			\Nino\Http::ok( $request, [
				'feature'			=> $key,
				'placed'			=> $result['placed'],
				'activated'		=> $result['activated'],
				'application'	=> self::_applicationEntry( $appData, $context['catalogue'], $context['application'], \Nino\Admin\Admin::sessionLocale( $appData ) ),
			] );
		}

		/**
		 *	What a request about an application has to hold before it changes
		 *	anything: what loading needs, the catalogue config.php names read and
		 *	believed (its signature, with the key config.php names), and an
		 *	application of it that fits this kernel. Answers the refusal itself
		 *	where one of them does not hold
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	array|null							{ catalogue, application }, null where the request was answered
		 */
		private static function _application( array &$appData, array &$request ): ?array {

			$key = self::_slug( \Nino\Admin\Admin::postData(), 'application' );

			if( $key === null ) {
				\Nino\Http::fail( $request, 400, 'unknown application', 'features_application_unknown' );
				return null;
			}

			if( \Nino\Catalogue::url( $appData ) === '' ) {
				\Nino\Http::fail( $request, 400, 'the catalogue is switched off', 'features_application_off' );
				return null;
			}

			$missing = \Nino\Applications::missing();

			if( $missing !== [] ) {

				$phrases = [];
				foreach( $missing as $name => $phrase )
					$phrases[] = self::_say( $appData, '/_admin/features/missing/'. $name, $phrase );

				\Nino\Http::fail( $request, 409, 'setting up an application needs what this server lacks: '. implode( ', ', array_values( $missing ) ), 'features_application_missing', [ implode( ', ', $phrases ) ] );
				return null;
			}

			$catalogue = \Nino\Catalogue::fetch( $appData );

			if( is_string( $catalogue ) === true ) {
				\Nino\Http::fail( $request, 400, $catalogue, 'features_application_catalogue', [ $catalogue ] );
				return null;
			}

			foreach( \Nino\Catalogue::applications( $appData, $catalogue ) as $application )
				if( $application['key'] === $key )
					return [ 'catalogue' => $catalogue, 'application' => $application ];

			\Nino\Http::fail( $request, 400, 'unknown application', 'features_application_unknown' );

			return null;
		}

		/**
		 *	The applications of a parsed catalogue this kernel can offer, phrased
		 *	for the browser: names and descriptions localized, each feature with
		 *	whether it is on, and the state of the whole - 'applied' when every
		 *	feature is on, 'partial' when some are, 'none'. Recomputed against
		 *	the features on disk every time, like the offers: an application is
		 *	no state that is stored
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$catalogue		A parsed catalogue
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array										[ { key, name, description, start, next, features: [ { key, name, on, state } ], state } ]
		 */
		private static function _applications( array &$appData, array $catalogue, string $locale ): array {

			$list = [];

			foreach( \Nino\Catalogue::applications( $appData, $catalogue ) as $application )
				$list[] = self::_applicationEntry( $appData, $catalogue, $application, $locale );

			return $list;
		}

		/**
		 *	One application the way the script renders it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$catalogue		A parsed catalogue
		 *	@param		array 		$application	One application of it
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array
		 */
		private static function _applicationEntry( array &$appData, array $catalogue, array $application, string $locale ): array {

			$offers		= \Nino\Catalogue::offers( $appData, $catalogue, \Nino\Packages::FEATURE );
			$features	= [];
			$on				= 0;

			foreach( $application['features'] as $key ) {

				$have	= \Nino\Features::get( $appData, $key );
				$isOn	= \Nino\Applications::isOn( $have );
				$on		+= $isOn === true ? 1 : 0;

				// 'update': switched on, and its directory carries a version the record
				// does not - setting up applies that update, which is not the same as
				// loading and switching on what is off
				$state = $isOn === true ? 'on' : ( $have !== null && $have['active'] === true && $have['problems'] === [] ? 'update' : 'off' );

				$features[] = [ 'key' => $key, 'name' => \Nino\Features::localized( $offers[$key]['name'], $locale ), 'on' => $isOn, 'state' => $state ];
			}

			return [
				'key'					=> $application['key'],
				'name'				=> \Nino\Features::localized( $application['name'], $locale ),
				'description'	=> \Nino\Features::localized( $application['description'], $locale ),
				'start'				=> $application['start'],
				// A path of this project or nothing: the script links to it as it is
				'next'				=> \Nino\Applications::entry( $application ),
				'features'		=> $features,
				'state'				=> $on === count( $features ) ? 'applied' : ( $on === 0 ? 'none' : 'partial' ),
			];
		}

		/**
		 *	The shared half of activate/deactivate: a known key, the kernel's
		 *	verdict as a 400 when it refuses, else the refreshed entry - with
		 *	'switchedOn' after an activation, 'found' after a deactivation
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		bool			$on						Activate (true) or deactivate
		 *
		 *	@return 	void
		 */
		private static function _switch( array &$appData, array &$request, bool $on ): void {

			self::_changing( $appData, $request, static function( array &$appData, array &$request ) use ( $on ): void {
				self::_switchLocked( $appData, $request, $on );
			} );
		}

		/**
		 *	The step of _switch(), under the lock of the features
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		bool			$on						Activate (true) or deactivate
		 *
		 *	@return 	void
		 */
		private static function _switchLocked( array &$appData, array &$request, bool $on ): void {

			$key = self::_key( \Nino\Admin\Admin::postData() );

			if( $key === null || \Nino\Features::get( $appData, $key ) === null ) {
				self::_unknown( $request );
				return;
			}

			// Read before the switch: the shortcodes only stand registered while
			// it is on, and what was on decides what this switched on
			$wasOn	= $on === true ? self::_activeKeys( $appData ) : [];
			$names	= $on === false ? self::_calls( $appData, $key ) : [];

			// Another active feature that requires this one is what keeps it on: said before the kernel is asked, in the interface language, with
			// the names the panel shows - the kernel's refusal for it is the same rule, and the one it gives is then never another reason
			// (the lock is held here already, see _changing())
			$holders = $on === false ? self::_requiredBy( $appData, $key ) : [];

			if( $holders !== [] ) {
				\Nino\Http::fail( $request, 400, 'feature "'. $key. '" is required by "'. implode( '", "', array_keys( $holders ) ). '"', 'features_required_by', [ \Nino\Features::localized( \Nino\Features::get( $appData, $key )['name'] ?? $key, \Nino\Admin\Admin::sessionLocale( $appData ) ), implode( ', ', $holders ) ] );
				return;
			}

			$report = [];
			$result = $on === true ? \Nino\Features::activate( $appData, $key, [], $report ) : \Nino\Features::deactivate( $appData, $key );

			if( $result !== true ) {
				\Nino\Http::fail( $request, 400, $result, $on === true ? 'features_activate_failed' : 'features_deactivate_failed', [ $result ] );
				return;
			}

			// An update is activating again, and can switch on a requirement the
			// new version added - so this is not empty only for a first Activate
			$switchedOn = $on === true ? self::_switchedOn( $appData, $wasOn, $key ) : [];

			self::_answer( $appData, $request, $key, $on === true
				? [ 'switchedOn' => $switchedOn, 'skipped' => self::_skipped( $appData, $key, $report ) ] + self::_menusAnswer( self::_menus( $appData, $key, $report ) ) + self::_editorAnswer( $appData, $key, $wasOn, $switchedOn )
				: [ 'found' => $names === [] ? [] : self::_occurrences( $appData, $names ), 'privacy' => self::_privacy( $appData, $key ) ] );
		}

		/**
		 *	The offer to give the Editor role the panels of a content feature that was just switched on: the field 'editor' of the answer of
		 *	an activation, { label, perms } with the permissions the role lacks - or nothing. It stands only when the feature was off before
		 *	(an update posts the same action), is of the category 'content', the project has the role 'editor' and it lacks one of the
		 *	permissions, and the signed-in account may save that role with them: holding Roles::MANAGE_PERM is not enough, roles/save also
		 *	refuses a role that holds more than the account (beyond(), heldBeyond()) and a permission the account does not hold (notHeld()),
		 *	so the offer is made only where the save would be accepted. The Users module may be absent, and then there is no offer. The
		 *	answer carries no role the account may not read: a session that only switches features never gets the field
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The feature that was switched on
		 *	@param		array 		$wasOn				The keys of the features that were on before
		 *	@param		array 		$switchedOn		What _switchedOn() lists: [ { key, name } ]
		 *
		 *	@return 	array										[ 'editor' => [ label, perms ] ], [] for no offer
		 */
		private static function _editorAnswer( array &$appData, string $key, array $wasOn, array $switchedOn ): array {

			if( in_array( $key, $wasOn, true ) === true || class_exists( '\\Nino\\Modules\\Users\\Roles' ) === false )
				return [];

			$role = \Nino\Modules\Users\Roles::all( $appData )['editor'] ?? null;

			if( $role === null )
				return [];

			$all			= \Nino\Features::all( $appData );
			$perms		= [];
			$pressed	= false;

			foreach( $all as $feature ) {

				if( $feature['category'] !== 'content' || in_array( $feature['key'], array_column( $switchedOn, 'key' ), true ) === false )
					continue;

				$pressed = $pressed || $feature['key'] === $key;
				$perms = array_merge( $perms, self::_panelPerms( $appData, $feature['module'] ) );
			}

			// The pressed feature decides: one that is switched on as a requirement of another does not ask by itself
			if( $pressed === false )
				return [];

			$missing = [];

			foreach( array_unique( $perms ) as $perm )
				if( \Nino\Auth::holds( $role['perms'], $perm ) === false )
					$missing[] = $perm;

			if( $missing === [] )
				return [];

			// The same bounds as roles/save, asked before the offer is made
			if( \Nino\Auth::checkPermission( $appData, \Nino\Modules\Users\Roles::MANAGE_PERM ) === false
				|| \Nino\Modules\Users\Roles::beyond( $appData, 'editor' ) !== ''
				|| \Nino\Modules\Users\Roles::heldBeyond( $appData, 'editor' ) !== ''
				|| \Nino\Modules\Users\Roles::notHeld( $appData, array_merge( $role['perms'], $missing ), $role['perms'] ) !== '' )
				return [];

			return [ 'editor' => [ 'label' => $role['label'], 'perms' => $missing ] ];
		}

		/**
		 *	The permissions of the panels and tabs a feature's module brings, asked of the classes: a feature that is off has no panel in the
		 *	registry, but adminPanels(), perm() and tabs() answer all the same. Left out: the empty permission, anything under
		 *	/_admin/features/ (the Settings tab the registry adds to a panel carries /_admin/features/manage, and no other account than one
		 *	that switches features may hold it), a string that is no permission (Roles::isPermShape()) and a wildcard
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$module				The feature's module class
		 *
		 *	@return 	array										Permission strings, [] for none
		 */
		private static function _panelPerms( array &$appData, string $module ): array {

			if( class_exists( $module ) === false || method_exists( $module, 'adminPanels' ) === false )
				return [];

			$perms = [];

			foreach( (array) $module::adminPanels( $appData ) as $panel ) {

				if( is_string( $panel ) === false || class_exists( $panel ) === false )
					continue;

				$classes = [ $panel ];

				if( method_exists( $panel, 'tabs' ) === true )
					foreach( (array) $panel::tabs() as $tab )
						if( is_string( $tab ) === true && class_exists( $tab ) === true && $tab !== \Nino\Modules\Features\Settings::class )
							$classes[] = $tab;

				foreach( $classes as $class ) {

					$perm = method_exists( $class, 'perm' ) === true ? $class::perm() : '';

					if( is_string( $perm ) === true && $perm !== '' && str_starts_with( $perm, '/_admin/features/' ) === false && str_ends_with( $perm, '*' ) === false && \Nino\Modules\Users\Roles::isPermShape( $perm ) === true )
						$perms[] = $perm;
				}
			}

			return array_values( array_unique( $perms ) );
		}

		/**
		 *	The names of the active features that require a feature: what keeps it from being switched off
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The feature's key
		 *
		 *	@return 	array										key => name in the language of the workbench, [] for none
		 */
		private static function _requiredBy( array &$appData, string $key ): array {

			$locale = \Nino\Admin\Admin::sessionLocale( $appData );
			$names = [];

			foreach( \Nino\Features::all( $appData ) as $other )
				if( $other['active'] === true && in_array( $key, $other['requires'], true ) === true )
					$names[ $other['key'] ] = \Nino\Features::localized( $other['name'], $locale );

			return $names;
		}

		/**
		 *	The sections of the privacy policy that still describe a feature -
		 *	the ones it brought and nobody hid or deleted - by their titles in the
		 *	language of the workbench. Switching a feature off, or removing it,
		 *	deletes none of them, so this is what the answer reminds of. Nothing
		 *	where the Legal module is not there or not on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The feature's key
		 *
		 *	@return 	array										Titles, [] for none
		 */
		private static function _privacy( array &$appData, string $key ): array {

			if( class_exists( '\\Nino\\Modules\\Legal' ) === false )
				return [];

			return array_column( \Nino\Modules\Legal::contributions( $appData, $key, \Nino\Admin\Admin::sessionLocale( $appData ) ), 'title' );
		}

		/**
		 *	The keys of the features that are switched on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										Feature keys
		 */
		private static function _activeKeys( array &$appData ): array {

			$keys = [];

			foreach( \Nino\Features::all( $appData ) as $feature )
				if( $feature['active'] === true )
					$keys[] = $feature['key'];

			return $keys;
		}

		/**
		 *	The feature whose unit was left out because the project has pages ('whenNoPages', see \Nino\Features::applyUnit()): said in the answer, so that the panel tells
		 *	that the activation placed nothing, and held in the log of the actions, where the feature's own words are not read
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The feature
		 *	@param		array|null	$report				The report of the application of the unit
		 *
		 *	@return 	array										[ { key, name } ] - empty where the unit was applied
		 */
		private static function _skipped( array &$appData, string $key, ?array $report ): array {

			if( ( $report['skipped'] ?? '' ) !== 'pages' )
				return [];

			$actor = \Nino\Auth::getCurrentUser( $appData );
			if( $actor !== false )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], 'The unit of feature "'. $key. '" was left out: the project has pages' );

			return [ [ 'key' => $key, 'name' => \Nino\Features::localized( \Nino\Features::get( $appData, $key )['name'] ?? $key, \Nino\Admin\Admin::sessionLocale( $appData ) ) ] ];
		}

		/**
		 *	The pages the unit of a feature put into a menu of the project ('menus', see \Nino\Features::unitMenus()): said in the answer, so that the panel names
		 *	the page and the menu, and held in the log of the actions. A feature whose first application could not offer them, because the account may not change
		 *	menus (the permission of the Navigations panel), is in 'refused': nothing was put anywhere, and nothing will be put later - the page is entered in the Navigations panel
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					The feature
		 *	@param		array|null	$report				The report of the application of the unit
		 *
		 *	@return 	array										{ added: [ { key, name, page, menu } ], unnamed: [ the same, for a page that has no name: it is entered, and the menu draws it once it has one ], refused: [ { key, name } ] } - both empty where the unit offered nothing; the features that were switched on with this one are in it
		 */
		private static function _menus( array &$appData, string $key, ?array $report ): array {

			$answer = [ 'added' => [], 'refused' => [], 'unnamed' => [] ];

			// The feature and the ones it switched on with it, which its report carries
			foreach( array_merge( is_array( $report['menus'] ?? null ) === true ? [ $key => $report['menus'] ] : [], (array) ( $report['required'] ?? [] ) ) as $featureKey => $menus ) {

				if( is_array( $menus ) === false )
					continue;

				$featureKey	= (string) $featureKey;
				$locale			= \Nino\Admin\Admin::sessionLocale( $appData );
				$name 			= \Nino\Features::localized( \Nino\Features::get( $appData, $featureKey )['name'] ?? $featureKey, $locale );
				$actor 			= \Nino\Auth::getCurrentUser( $appData );

				if( ( $menus['denied'] ?? false ) === true ) {

					if( $actor !== false )
						\Nino\Admin\Admin::record( $appData, $actor['mail'], 'The unit of feature "'. $featureKey. '" offered pages to menus and was not allowed to: the account may not change menus' );

					$answer['refused'][] = [ 'key' => $featureKey, 'name' => $name ];
					continue;
				}

				$names = is_array( $appData['/nino/html/navnames'] ?? null ) === true ? $appData['/nino/html/navnames'] : [];

				foreach( (array) ( $menus['in'] ?? [] ) as $nav => $uris )
					foreach( (array) $uris as $uri ) {

						$page = html_entity_decode( \Nino\Html::renderTextfill( $appData, '/_nino/webpage'. $uri. '/name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						$menu = is_string( $names[$nav] ?? null ) === true && $names[$nav] !== '' ? $names[$nav] : (string) $nav;

						if( $actor !== false )
							\Nino\Admin\Admin::record( $appData, $actor['mail'], 'The unit of feature "'. $featureKey. '" put "'. $uri. '" into the menu "'. $nav. '"' );

						// Only a page that has a name is one the menu draws; one that has none is entered, and the sentence says it is waiting for its name
						$answer[ $page !== '' ? 'added' : 'unnamed' ][] = [ 'key' => $featureKey, 'name' => $name, 'page' => $page !== '' ? $page : $uri, 'menu' => $menu ];
					}
			}

			return $answer;
		}

		/**
		 *	The two fields of an answer that say what the units put into menus: 'menus' and 'menusRefused', and neither where there is nothing to say
		 *
		 *	@param		array 		$menus				See _menus()
		 *
		 *	@return 	array
		 */
		private static function _menusAnswer( array $menus ): array {

			return ( $menus['added'] === [] ? [] : [ 'menus' => $menus['added'] ] ) + ( $menus['refused'] === [] ? [] : [ 'menusRefused' => $menus['refused'] ] ) + ( $menus['unnamed'] === [] ? [] : [ 'menusUnnamed' => $menus['unnamed'] ] );
		}

		/**
		 *	The features that are on now and were not in $before: the one asked
		 *	for first, the rest by the name a person reads (see _byName())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$before				Keys that were on before, see _activeKeys()
		 *	@param		string		$key					The feature the request was about
		 *
		 *	@return 	array										[ { key, name } ]
		 */
		private static function _switchedOn( array &$appData, array $before, string $key ): array {

			$locale	= \Nino\Admin\Admin::sessionLocale( $appData );
			$first	= [];
			$rest		= [];

			foreach( \Nino\Features::all( $appData ) as $feature ) {

				if( $feature['active'] === false || in_array( $feature['key'], $before, true ) === true )
					continue;

				$entry = [ 'key' => $feature['key'], 'name' => \Nino\Features::localized( $feature['name'], $locale ) ];

				if( $feature['key'] === $key )
					$first[] = $entry;
				else
					$rest[] = $entry;
			}

			self::_byName( $rest );

			return array_merge( $first, $rest );
		}

		/**
		 *	What a feature is called by in a template: its shortcodes and its components, by name. Only what the register
		 *	of this request holds, so a feature that is off has none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					Feature key
		 *
		 *	@return 	array										The names, sorted and each once
		 */
		private static function _calls( array &$appData, string $key ): array {

			$names = array_values( array_unique( array_merge( \Nino\Features::shortcodes( $appData, $key ), \Nino\Features::components( $appData, $key ) ) ) );
			sort( $names );

			return $names;
		}

		/**
		 *	The templates that call a component of a feature, for the question before it is switched off: a template
		 *	that calls one has a page that draws nothing once the feature is off. Read only; the opening tags, as
		 *	_occurrences() reads them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					Feature key
		 *
		 *	@return 	array										[ 'total' => how many templates, 'templates' => the first FOUND_PLACES of them, by file name ]
		 */
		private static function _calledIn( array &$appData, string $key ): array {

			$names = \Nino\Features::components( $appData, $key );
			$files = [];

			if( $names !== [] ) {

				$pattern = '/\[(?:'. implode( '|', array_map( static fn( string $name ): string => preg_quote( $name, '/' ), $names ) ). ')(?: [^\]]*)?\]/';

				foreach( glob( \Nino\Filesystem::path( $appData, '/templates' ). '/*.tpl' ) ?: [] as $file )
					if( is_file( $file ) === true && is_readable( $file ) === true && preg_match( $pattern, (string) file_get_contents( $file ) ) === 1 )
						$files[] = basename( $file );
			}

			sort( $files );

			return [ 'total' => count( $files ), 'templates' => array_slice( $files, 0, self::FOUND_PLACES ) ];
		}

		/**
		 *	Where the given shortcodes still stand in the project's own files:
		 *	templates, texts and elements. Read only, and a report - what a
		 *	shortcode does once its feature is off is the renderer's business
		 *	(a name nobody registered draws nothing, and the log says so once),
		 *	and the scan only says where that will be seen.
		 *	Opening tags only, the shape the reader matches
		 *	(\Nino\Markup), so an enclosing pair counts once;
		 *	raw brackets only, so a shortcode the Text panel neutralized
		 *	(&#91;...&#93;) is not reported - it never rendered. A shortcode
		 *	typed into an element is neutralized when the page is drawn and
		 *	is reported all the same: it is in the file, and the sentence this
		 *	feeds says "still contain"
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$names				Shortcode names
		 *
		 *	@return 	array										[ { shortcode, total, places: [ { kind, where } ] } ], the places capped at FOUND_PLACES, only shortcodes with a hit
		 */
		private static function _occurrences( array &$appData, array $names ): array {

			$pattern	= '/\[('. implode( '|', array_map( static fn( string $name ): string => preg_quote( $name, '/' ), $names ) ). ')(?: [^\]]*)?\]/';
			$places		= [];
			$scan			= null;

			$scan = static function( mixed $content, string $kind, string $where ) use ( $pattern, &$places, &$scan ): void {

				if( is_array( $content ) === true ) {
					foreach( $content as $part )
						$scan( $part, $kind, $where );
					return;
				}

				if( is_string( $content ) === false || preg_match_all( $pattern, $content, $matches ) === false )
					return;

				foreach( array_unique( $matches[1] ) as $name )
					$places[$name][$kind. "\0". $where] = [ 'kind' => $kind, 'where' => $where ];
			};

			foreach( glob( \Nino\Filesystem::path( $appData, '/templates' ). '/*.tpl' ) ?: [] as $file )
				// Past the switch, which is already written: a file that cannot
				// be read is left out of the report rather than raising a warning
				// the request would answer with a 500
				if( is_file( $file ) === true && is_readable( $file ) === true )
					$scan( file_get_contents( $file ), 'template', basename( $file ) );

			// A global value is shown by its key alone, a locale's with the locale
			foreach( \Nino\Text::entries( $appData, true ) as $entry )
				foreach( $entry['values'] as $locale => $value )
					$scan( $value, 'text', $locale === '*' ? $entry['key'] : $entry['key']. ' ('. $locale. ')' );

			// A type file holds title, model and perhaps autoincrement beside the
			// buckets - '*' and one per locale - which hold id => field => value
			foreach( glob( \Nino\Filesystem::path( $appData, '/elements' ). '/*.php' ) ?: [] as $file ) {

				$type = basename( $file, '.php' );

				// The switch is already written when this runs: a type file that does not parse, or returns no array, is a type
				// that is not there and is left out of the report, as the request must not answer a 500. Measured with a type file
				// that ends in '] ;' (a ParseError out of the request) and one that returns 5
				$data = \Nino\Elements::typeData( $appData, $type );

				foreach( $data as $bucket => $elements ) {

					if( in_array( $bucket, [ 'title', 'model', 'autoincrement' ], true ) === true || is_array( $elements ) === false )
						continue;

					foreach( $elements as $id => $fields )
						foreach( is_array( $fields ) === true ? $fields : [] as $field => $value )
							$scan( $value, 'element', $type. '/'. $id. ' '. $field. ( $bucket === '*' ? '' : ' ('. $bucket. ')' ) );
				}
			}

			$found = [];

			foreach( $names as $name ) {

				if( isset( $places[$name] ) === false )
					continue;

				$found[] = [
					'shortcode'	=> $name,
					'total'			=> count( $places[$name] ),
					'places'		=> array_slice( array_values( $places[$name] ), 0, self::FOUND_PLACES ),
				];
			}

			return $found;
		}

		/**
		 *	Answer with one feature's entry as it reads now - after an
		 *	activation the registry was re-read, after a settings save the
		 *	values are read live
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$key					Feature key
		 *	@param		array 		$extra				Further answer fields, after 'feature'
		 *
		 *	@return 	void
		 */
		private static function _answer( array &$appData, array &$request, string $key, array $extra = [] ): void {

			$feature = \Nino\Features::get( $appData, $key );

			if( $feature === null ) {
				\Nino\Http::fail( $request, 500, 'feature "'. $key. '" disappeared', 'features_unknown' );
				return;
			}

			\Nino\Http::ok( $request, [ 'feature' => self::_entry( $appData, $feature, \Nino\Admin\Admin::sessionLocale( $appData ) ) ] + $extra );
		}

		/**
		 *	The catalogue as \Nino\Catalogue::cached() last left it on disk,
		 *	phrased the way apiCatalogue() phrases a fresh one - so the
		 *	Available tab renders identically whether it filled from the
		 *	cache on open or from a Refresh just now
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array|null							{ fetched, offers } or null when nothing is cached
		 */
		private static function _cachedCatalogue( array &$appData, string $locale ): ?array {

			$cached = \Nino\Catalogue::cached( $appData );

			if( $cached === null )
				return null;

			return [
				'fetched'				=> self::_fetched( $cached['fetched'] ),
				'offers'				=> self::_offers( $appData, $cached, $locale ),
				'applications'	=> self::_applications( $appData, $cached, $locale ),
			];
		}

		/**
		 *	The offers of a parsed catalogue (Catalogue::fetch()'s or
		 *	Catalogue::cached()'s - both carry 'features'), phrased for the
		 *	browser: names and descriptions localized, the extension list
		 *	flattened to 'ext', and only what the panel's script reads - the
		 *	directory, the size and 'fits' are the kernel's business (see
		 *	Catalogue::offers()), and an installed feature's switch is the
		 *	feature list's. Recomputed against Features::all() every time,
		 *	so an install or activation since the catalogue was last fetched
		 *	is reflected without a new request
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$catalogue		A parsed catalogue
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array
		 */
		private static function _offers( array &$appData, array $catalogue, string $locale ): array {

			$offers = [];

			foreach( \Nino\Catalogue::offers( $appData, $catalogue, \Nino\Packages::FEATURE ) as $offer )
				$offers[] = [
					'key'					=> $offer['key'],
					'name'				=> \Nino\Features::localized( $offer['name'], $locale ),
					'description'	=> \Nino\Features::localized( $offer['description'], $locale ),
					'category'		=> $offer['category'],
					// '' where the cached catalogue predates the field: that file
					// is read back as it was written, and is not rewritten until a Refresh
					'maturity'		=> \Nino\Features::localized( $offer['maturity'] ?? '', $locale ),
					'version'			=> $offer['version'],
					'nino'				=> $offer['nino'],
					'ext'					=> $offer['php']['ext'],
					'requires'		=> $offer['requires'],
					'archive'			=> $offer['archive'],
					'released'		=> $offer['released'],
					'state'				=> $offer['state'],
					'local'				=> $offer['local'],
				];

			self::_byName( $offers );

			return $offers;
		}

		/**
		 *	Sort a list of features or offers by the name a person reads,
		 *	naturally and case-insensitively - the rule the element lists
		 *	sort by (see \Nino\Elements::queryElements()). Here rather than
		 *	in the script: the names were localized here, so this is where
		 *	the order they read in is known. The kernel sorts by key, which
		 *	is the identity, not the word on the card
		 *
		 *	@param		array 		&$list				(reference) Entries carrying 'name'
		 *
		 *	@return 	void
		 */
		private static function _byName( array &$list ): void {
			usort( $list, static fn( array $a, array $b ): int => strnatcasecmp( (string) $a['name'], (string) $b['name'] ) );
		}

		/**
		 *	A unix time as the panel shows it - the "Catalogue as of %s" line,
		 *	same rule as a backup date: formatted once here, in the interface
		 *	the browser gets a string to display, not a timestamp to format
		 *
		 *	@param		int				$timestamp
		 *
		 *	@return 	string
		 */
		private static function _fetched( int $timestamp ): string {

			return date( 'Y-m-d H:i', $timestamp );
		}

		/**
		 *	One feature the way the script renders it: the manifest's words in
		 *	the interface language, the state, and the settings schema as a
		 *	list of fields with their current values
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$feature			An entry of Features::all()
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array
		 */
		private static function _entry( array &$appData, array $feature, string $locale ): array {

			$values 	= \Nino\Features::settings( $appData, $feature['key'] );
			$settings	= [];

			// Where the settings are edited when the feature's own panel
			// holds them: the uri of the Settings tab the registry gave it
			// (see Settings), '' when there is none and the form is this
			// panel's to draw
			$settingsTab = '';

			foreach( \Nino\Admin\Admin::panels( $appData ) as $panel )
				foreach( $panel['tabs'] as $tab )
					if( ( $tab['feature'] ?? null ) === $feature['key'] )
						$settingsTab = $tab['uri'];

			foreach( $feature['settings'] as $name => $schema ) {

				$field = [
					'name'			=> $name,
					'type'			=> $schema['type'],
					'label'			=> \Nino\Features::localized( $schema['label'], $locale ),
					'hint'			=> \Nino\Features::localized( $schema['hint'], $locale ),
					'required'	=> $schema['required'],
					'min'				=> $schema['min'] ?? null,
					'max'				=> $schema['max'] ?? null,
					'maxlength'	=> $schema['maxlength'] ?? null,
					'unit'			=> $schema['unit'] ?? '',
					'options'		=> [],
				];

				foreach( $schema['options'] ?? [] as $value => $label )
					$field['options'][] = [ 'value' => $value, 'label' => \Nino\Features::localized( $label, $locale ) ];

				// A secret stays on the server: the form learns whether one
				// is stored and nothing more
				if( $schema['type'] === 'secret' )
					$field['set'] = is_string( $values[$name] ?? null ) === true && $values[$name] !== '';
				else
					$field['value'] = $values[$name] ?? null;

				$settings[] = $field;
			}

			return [
				'key'					=> $feature['key'],
				'name'				=> \Nino\Features::localized( $feature['name'], $locale ),
				'description'	=> \Nino\Features::localized( $feature['description'], $locale ),
				/*	Either shape, as it was written: a sectioned manual arrives as
					an object of sections, the older prose one as a string, and the
					script draws whichever it got. One field rather than two,
					because a feature has one manual	*/
				'manual'			=> \Nino\Features::manualSections( $feature['manual'] ?? '', $locale )
										?? \Nino\Features::localized( $feature['manual'] ?? '', $locale ),
				// ...and the vocabulary to draw it with, so the script carries no
				// copy of a list that lives in php
				'manualSections'	=> \Nino\Features::MANUAL_SECTIONS,
				// The slug, not a label: the script has the fills, and the one
				// category it may meet without a fill - a feature filed under
				// something this workbench predates - it shows as it stands
				'category'		=> $feature['category'],
				// How far along it is, in the interface language: a badge beside
				// the name, drawn as it stands
				'maturity'		=> \Nino\Features::localized( $feature['maturity'], $locale ),
				'version'			=> $feature['version'],
				'installed'		=> $feature['installed'],
				'active'			=> $feature['active'],
				'update'			=> $feature['update'],
				'requires'		=> $feature['requires'],
				// The features that require it, by their names: what cannot be switched on once it is removed - the question before a removal says them
				'dependents'	=> array_values( array_map( static fn( array $other ): string => \Nino\Features::localized( $other['name'], $locale ), array_filter( \Nino\Features::all( $appData ), static fn( array $other ): bool => in_array( $feature['key'], $other['requires'], true ) === true && $other['key'] !== $feature['key'] ) ) ),
				// Its requirements lead back to it: a hint of its own, no problem - it can be switched off and removed all the same
				'circle'			=> \Nino\Features::inCircle( $appData, $feature['key'] ),
				'problems'		=> $feature['problems'],
				// Why a component or a group of a feature that is on is not registered - nothing that keeps it from running, so no problem of the ones above
				'components'	=> \Nino\Features::componentProblems( $appData, $feature['key'] ),
				// Its blocks that the project or the theme puts out with a block of the same key: meant, so a hint and no problem
				'covered'			=> \Nino\Features::coveredBlocks( $appData, $feature['key'], $locale ),
				// The templates that call its components: what the question before a switch-off names, since a page of them draws nothing while it is off
				'calledIn'		=> self::_calledIn( $appData, $feature['key'] ),
				// Whether it brings an install unit, which is what the Apply again action works on
				'unit'				=> is_dir( $feature['dir']. '/install' ),
				// Whether it owns files under data/, which an uninstall leaves where they are
				'data'				=> array_values( $feature['data'] ?? [] ),
				'settings'		=> $settings,
				'settingsTab'	=> $settingsTab,
			];
		}

		/**
		 *	The posted feature key, or null when it is not one
		 *
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	string|null
		 */
		private static function _key( array $data ): ?string {

			$key = $data['key'] ?? null;

			// Checked here before the kernel is asked, so a stray value never
			// reaches an error message
			return is_string( $key ) === true && preg_match( \Nino\Features::KEY_PATTERN, $key ) === 1 ? $key : null;
		}

		/**
		 *	A posted key that is a slug - the shape of a feature's or an
		 *	application's key - or null when it is not one
		 *
		 *	@param		array 		$data					The posted payload
		 *	@param		string		$name					The field
		 *
		 *	@return 	string|null
		 */
		private static function _slug( array $data, string $name ): ?string {

			$key = $data[$name] ?? null;

			return is_string( $key ) === true && preg_match( \Nino\Features::KEY_PATTERN, $key ) === 1 ? $key : null;
		}

		/**
		 *	The posted version, or null when it is not one
		 *
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	string|null
		 */
		private static function _version( array $data ): ?string {

			$version = $data['version'] ?? null;

			return is_string( $version ) === true && preg_match( \Nino\Features::VERSION_PATTERN, $version ) === 1 ? $version : null;
		}

		/**
		 *	A message this panel phrases itself, in the interface language:
		 *	the fill's text, with the kernel's reason in its %s where it has
		 *	one. The panel's words are read the way the shell reads them for
		 *	the browser (Admin::textFills()); where they cannot be read, the
		 *	reason alone is the answer, so it is never empty
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$fill					A key of the panel's text files, eg. '/_admin/features/error/catalogue-off'
		 *	@param		string		$reason				The kernel's own sentence
		 *
		 *	@return 	string
		 */
		private static function _say( array &$appData, string $fill, string $reason ): string {

			$fills = \Nino\Admin\Admin::textFills( $appData, self::text(), \Nino\Admin\Admin::sessionLocale( $appData ) );
			$text	 = $fills['[['. $fill. ']]'] ?? '';

			if( is_string( $text ) === false || $text === '' )
				return $reason;

			return str_replace( '%s', $reason, $text );
		}

		/**
		 *	The features directory as the panel names it: project-relative
		 *	where it is inside the project, the absolute path where
		 *	NINO_FEATURES_DIR moved it out
		 *
		 *	@return 	string
		 */
		private static function _dir(): string {

			$dir = \Nino\Features::dir();
			$relative = \Nino\Admin\Panels::relative( $dir );

			return $relative !== '' ? $relative : $dir;
		}
	}
}
