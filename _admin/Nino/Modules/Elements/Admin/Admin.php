<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Elements\Admin	Elements panel: the entries of every element type
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Elements {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						The workbench's own screens
	 *	Elements					Elements editor: fills the POST /_admin response for its own
	 *											elements/* actions (see \Nino\Admin\Admin::handlePost()) - list
	 *											types, list/get/save/delete elements within a type. A type itself -
	 *											its title and its model - is the Types tab of this same pane (see
	 *											tabs() and \Nino\Modules\Elements\Types), which creates, saves and
	 *											deletes one behind a permission of its own: the shape is a
	 *											developer's business, the entries made of it are not, and they are
	 *											two screens rather than two tools.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/elements/manage';

		/**
		 *	Everything this panel can be told to allow or refuse in detail
		 *	lives under this prefix, one permission per action:
		 *
		 *	  /_admin/elements/services/insert
		 *	  /_admin/elements/services/update/title
		 *	  /_admin/elements/services/delete
		 *
		 *	Read with \Nino\Auth::checkPermission() like every other
		 *	permission, so a role is described as coarsely or as finely as it
		 *	needs to be: '/_admin/elements/services/*' is all of one type,
		 *	'/_admin/elements/services/update/*' every field of it, and the
		 *	single string above one field alone. Whether any of it applies at
		 *	all is \Nino\Admin\Admin::scoped()'s call - a role holding none
		 *	of these keeps what MANAGE_PERM has always meant.
		 */
		public const string SCOPE = \Nino\Elements::SCOPE;

		public static function actions(): array {
			return [
				'elements/types' 			=> [ self::class, 'apiTypes' ],
				'elements/list' 			=> [ self::class, 'apiList' ],
				'elements/get' 				=> [ self::class, 'apiGet' ],
				'elements/uploadimage' => [ self::class, 'apiUploadImage' ],
				'elements/removeimage' => [ self::class, 'apiRemoveImage' ],
				'elements/fills' 			=> [ self::class, 'apiFills' ],
				'elements/save' 			=> [ self::class, 'apiSave' ],
				'elements/delete' 		=> [ self::class, 'apiDelete' ],
			];
		}

		public static function nav(): array {
			return [ 'elements', '/_admin/nav/elements', 20, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'type', 'element', 'language', 'uri', 'save', 'duplicate', 'delete' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-component-icon lucide-component"><path d="M15.536 11.293a1 1 0 0 0 0 1.414l2.376 2.377a1 1 0 0 0 1.414 0l2.377-2.377a1 1 0 0 0 0-1.414l-2.377-2.377a1 1 0 0 0-1.414 0z"/><path d="M2.297 11.293a1 1 0 0 0 0 1.414l2.377 2.377a1 1 0 0 0 1.414 0l2.377-2.377a1 1 0 0 0 0-1.414L6.088 8.916a1 1 0 0 0-1.414 0z"/><path d="M8.916 17.912a1 1 0 0 0 0 1.415l2.377 2.376a1 1 0 0 0 1.414 0l2.377-2.376a1 1 0 0 0 0-1.415l-2.377-2.376a1 1 0 0 0-1.414 0z"/><path d="M8.916 4.674a1 1 0 0 0 0 1.414l2.377 2.376a1 1 0 0 0 1.414 0l2.377-2.376a1 1 0 0 0 0-1.414l-2.377-2.377a1 1 0 0 0-1.414 0z"/></svg>';
		}

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		// Drill-down: types -> the elements of a type. One element is the record that opens over the
		// elements of its type (see assets/admin.js)
		public static function panes(): array {
			return [ 'elements-types', 'elements-list' ];
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.css' ),
				'/_admin/assets/html-editor.js',
			];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		// The types these entries are made of are edited on a tab of this
		// same pane (see \Nino\Admin\Panels::collect()): the shape beside the content,
		// each screen with its own permission
		public static function tabs(): array {
			return [ Types::class ];
		}

		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'elements/save' 			=> ( ( $data['isNew'] ?? false ) === true ? 'Add Element /' : 'Edit Element /' ). \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ),
				'elements/uploadimage' => 'Upload Element Image /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ). ' '. \Nino\Admin\Admin::postString( $data, 'key' ),
				'elements/removeimage' => 'Remove Element Image /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ). ' '. \Nino\Admin\Admin::postString( $data, 'key' ),
				'elements/delete' 		=> 'Delete Element /'. \Nino\Admin\Admin::postString( $data, 'type' ). '/'. \Nino\Admin\Admin::postString( $data, 'uri' ),
				default 							=> '',
			};
		}

		/**
		 *	List all element types with their model
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiTypes( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$types = [];
			foreach( self::types( $appData ) as $type ) {
				$typeData = self::typeData( $appData, $type );
				$next 		= \Nino\Elements::readAutoincrement( $typeData );
				// A numbered type (set up in /_admin, see \Nino\Elements::AUTOINCREMENT_PAD)
				// has no uri to ask for - the form shows the number the next
				// element would get instead of a text field
				$types[] = [
					'type' 					=> $type,
					'title' 				=> \Nino\Elements::typeTitle( $appData, $type ),
					// How many elements the type holds: the second line of its row
					'count' 				=> count( \Nino\Elements::queryElements( $appData, '/'. $type, [], '*', [] ) ),
					'model' 				=> self::_labelled( $appData, $typeData['model'] ?? [] ),
					// What this account may do here - the form draws itself from
					// it rather than offering controls the save would refuse
					'rights' 				=> self::rights( $appData, $type ),
					// The fields that have a textfill icon for this account, with the notation each takes
					'fills' 				=> (object) self::fillFields( $appData, $type, $typeData['model'] ?? [] ),
					'autoincrement' => $next !== null,
					'nextUri' 			=> ( $next === null ) ? '' : \Nino\Elements::autoincrementUri( max( $next, \Nino\Elements::autoincrementSeed( $typeData ) ) ),
				];
			}

			\Nino\Http::ok( $request, [ 'types' => $types, 'locales' => \Nino\Locales::getAvailableLocales( $appData ), 'selectedLocale' => \Nino\Admin\Admin::contentLocale( $appData, true ) ] );
		}

		/**
		 *	A model as the form is drawn from it: the 'label' a type gives a field
		 *	- a string or a locale => string map - is the one string for the language
		 *	of the workbench (see \Nino\Features::localized()), and a label that is
		 *	neither is none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$model				The model of a type
		 *
		 *	@return 	array										The model, each label a string
		 */
		private static function _labelled( array &$appData, array $model ): array {

			$locale = null;

			foreach( $model as $key => $field ) {

				if( is_array( $field ) === false || array_key_exists( 'label', $field ) === false )
					continue;

				$locale ??= \Nino\Admin\Admin::sessionLocale( $appData );

				if( \Nino\Features::localizedValid( $field['label'] ) === true )
					$model[$key]['label'] = \Nino\Features::localized( $field['label'], $locale );
				else
					unset( $model[$key]['label'] );
			}

			return $model;
		}

		/**
		 *	Element count per type, title included - shared by
		 *	\Nino\Modules\Dashboard\Admin::apiSummary
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ [ 'type', 'title', 'count' ], ... ]
		 */
		public static function typeCounts( array &$appData ): array {

			$counts = [];
			foreach( self::types( $appData ) as $type ) {
				$counts[] = [
					'type' 	=> $type,
					'title' => \Nino\Elements::typeTitle( $appData, $type ),
					'count' => count( \Nino\Elements::queryElements( $appData, '/'. $type, [], '*', [] ) ),
				];
			}

			return $counts;
		}

		/**
		 *	List all elements of a type
		 *
		 *	The option 'full' (true) gives every row the values elements/get answers for its element as well - 'global' and
		 *	'locales' - so that the panel opens an element from its row and steps from one to the next with no request. The
		 *	buckets it is stored in ('raw') and the stamps of its pictures ('images') are left out: they are read with
		 *	elements/get when they are needed. Without 'full' the answer is what it always was. The option 'uri' (a text)
		 *	narrows the answer to the row of that element, as the whole list has it: what the panel asks for after it wrote
		 *	one. A uri nobody holds answers no row; one that is no text is elements_uri_invalid (400)
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$type = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'type' );

			if( in_array( $type, self::types( $appData ), true ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown type', 'elements_type_unknown' );
				return;
			}

			$typeData = self::typeData( $appData, $type );
			$model = $typeData['model'] ?? [];
			$locale = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'locale' );
			$full 	= ( \Nino\Admin\Admin::postData()['full'] ?? false ) === true;

			if( array_key_exists( 'uri', \Nino\Admin\Admin::postData() ) === true && is_string( \Nino\Admin\Admin::postData()['uri'] ) === false ) {
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_uri_invalid' );
				return;
			}

			$only 	= \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'uri' );

			// The table view reads one translation at a time: global fields plus
			// the picked locale's. Every element is listed, whichever languages
			// hold it: an element with nothing in the picked language shows the
			// text another language holds, and says for each field it took
			// which language it came from ('from', field => locale), so a cell
			// never reads as empty where the element has words. A field whose
			// text is empty counts as having none. 'from' is made over every
			// field of the language, the columns or not: the plain list takes
			// its label from the title whether it is a column or not
			$picked 	= $locale !== '' && \Nino\Locales::verifyLocale( $appData, $locale ) === true;
			$results 	= \Nino\Elements::queryElements( $appData, '/'. $type, [], '*', [] );

			$columns 	= self::displayableColumns( $model );

			// The languages the fallback reads, in its order (see \Nino\Elements::getElementWithFallback()):
			// the native one, the languages of the site, then every other bucket of the type file - a
			// language without a text file or switched off is read too, and so is named
			$order 		= array_merge( \Nino\Locales::verifyLocale( $appData, \Nino\Locales::getNativeLocale( $appData ) ) === true ? [ \Nino\Locales::getNativeLocale( $appData ) ] : [], \Nino\Locales::getAvailableLocales( $appData ) );
			foreach( array_keys( $typeData ) as $bucket )
				if( is_string( $bucket ) === true && preg_match( \Nino\Locales::PATTERN, $bucket ) === 1 && is_array( $typeData[$bucket] ) === true )
					$order[] = $bucket;
			$order 		= array_values( array_unique( $order ) );

			$elements = [];
			foreach( $results as $element ) {

				$uri 		= basename( $element['.uri'] ?? '' );
				$values = [];
				$from 	= [];

				if( $only !== '' && $uri !== $only )
					continue;

				if( $picked === true ) {

					$fallback = \Nino\Elements::getElementWithFallback( $appData, '/'. $type. '/'. $uri, $locale );

					if( $fallback !== false ) {

						$own = \Nino\Elements::getElement( $appData, '/'. $type. '/'. $uri, $locale );
						$own = is_array( $own ) === true ? $own : [];

						foreach( $model as $key => $field ) {

							if( ( $field['locale'] ?? false ) !== true || ( $fallback[$key] ?? null ) === ( $own[$key] ?? null ) )
								continue;

							// The first language, in the order the fallback reads them, that holds the very text
							foreach( $order as $other ) {

								if( $other === $locale )
									continue;

								if( ( $typeData[$other][$uri][$key] ?? null ) === $fallback[$key] ) {
									$from[(string) $key] = $other;
									break;
								}
							}
						}

						$element = $fallback;
					}
				}

				// Only the fields a cell can actually show, so a type with a
				// large rich-text or image field does not ship it to a list
				// that would never render it.
				//
				// Nested rather than merged into the row: a model is free to
				// name a field "label" or "uri", and flattening let such a field
				// overwrite the row's own identity
				foreach( $columns as $key )
					$values[$key] = $element[$key] ?? null;

				$row = [
					'uri' 		=> $uri,
					'label' 	=> self::label( $element, $uri ),
					'values' 	=> $values,
					'from' 		=> (object) $from,
				];

				if( $full === true ) {

					$read = \Nino\Elements::read( $appData, $type, $uri );

					if( $read['ok'] === true )
						$row += [ 'global' => $read['global'], 'locales' => $read['locales'] ];
				}

				$elements[] = $row;
			}

			\Nino\Http::ok( $request, [
				'columns' 	=> $columns,
				'elements' 	=> $elements,
			] );
		}

		/**
		 *	The fields of a type that take textfills and that this account may change, each with the form its text is
		 *	read in (a name of \Nino\Text::FILL_FORMS). What a field takes is the code's to say - the model a type
		 *	editor saves carries only what the editor knows - and a field nobody may change has no icon
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		array 		$model				That type's model
		 *
		 *	@return 	array										field => form
		 */
		public static function fillFields( array &$appData, string $type, array $model ): array {

			$fields = [];

			foreach( \Nino\Modules\Legal::PLACEHOLDER_FIELDS[$type] ?? [] as $field )
				if( isset( $model[$field] ) === true && self::mayUpdate( $appData, $type, $field ) === true )
					$fields[$field] = 'placeholder';

			return $fields;
		}

		/**
		 *	The textfills one field of a type takes, in the notation it reads, with what each says in the language
		 *	being edited. Asked for a field that takes none, or that this account may not change, it refuses
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiFills( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 	= \Nino\Admin\Admin::postData();
			$type 	= \Nino\Admin\Admin::postString( $data, 'type' );
			$field 	= \Nino\Admin\Admin::postString( $data, 'field' );

			if( in_array( $type, self::types( $appData ), true ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown type', 'elements_type_unknown' );
				return;
			}

			$forms = self::fillFields( $appData, $type, self::typeData( $appData, $type )['model'] ?? [] );

			if( isset( $forms[$field] ) === false ) {
				\Nino\Http::fail( $request, 403, 'forbidden', 'elements_fills_unavailable', [ $field ], $field );
				return;
			}

			\Nino\Http::ok( $request, [ 'fills' => \Nino\Text::fills( $appData, $forms[$field], \Nino\Admin\Admin::contentLocale( $appData, true ) ) ] );
		}

		/**
		 *	Get one element's global fields + per-locale field values, for editing, with the stamp of each of
		 *	its pictures as 'images' (see _imageStamp())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiGet( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$type = \Nino\Admin\Admin::postString( $data, 'type' );
			$uri	= \Nino\Admin\Admin::postString( $data, 'uri' );

			// The checks are \Nino\Elements::read()'s, which answers a result and no response
			$result = \Nino\Elements::read( $appData, $type, $uri );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			unset( $result['ok'] );

			// One stamp for each picture, which the image actions compare under the lock of the type file
			$result['images'] = self::_imageStamps( $appData, $type, $result );

			\Nino\Http::ok( $request, $result );
		}

		/**
		 *	The stamps of the pictures of an element as apiGet() answers them: one for each image field of the
		 *	model, for a field per language one for each language that holds the element
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		array 		$read					What \Nino\Elements::read() answered: 'global' and 'locales'
		 *
		 *	@return 	array										[ 'global' => key => stamp, 'locales' => locale => key => stamp ]
		 */
		private static function _imageStamps( array &$appData, string $type, array $read ): array {

			$stamps = [ 'global' => [], 'locales' => [] ];

			foreach( self::typeData( $appData, $type )['model'] ?? [] as $key => $field ) {

				if( ( $field['type'] ?? '' ) !== 'image' )
					continue;

				if( ( $field['locale'] ?? false ) !== true ) {
					$stamps['global'][$key] = self::_imageStamp( $appData, $read['global'][$key] ?? '' );
					continue;
				}

				foreach( $read['locales'] as $locale => $values )
					$stamps['locales'][$locale][$key] = self::_imageStamp( $appData, $values[$key] ?? '' );
			}

			return $stamps;
		}

		/**
		 *	The bytes of a picture as the disk holds them, read at once and not through the cache of the request, which
		 *	a write of another process does not reach
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A filename below /images/ that this panel wrote
		 *
		 *	@return 	string										'' for a file that is not there
		 */
		private static function _fileBytes( array &$appData, string $filename ): string {

			$bytes = @file_get_contents( \Nino\Filesystem::path( $appData, '/images/'. $filename ) );

			return $bytes === false ? '' : $bytes;
		}

		/**
		 *	The inode of a picture's file, read at once
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	int|false									False for a file that is not there
		 */
		private static function _fileInode( array &$appData, string $filename ): int|false {

			$path = \Nino\Filesystem::path( $appData, '/images/'. $filename );

			clearstatcache( true, $path );

			return @fileinode( $path );
		}

		/**
		 *	Delete a file an element let go of - the old picture of a changed name, the picture of a removal - under the
		 *	lock of the type file, where no element names it any more (\Nino\Elements::removable()). The lock is taken
		 *	afresh and the type file read afresh: a writer that uploaded the same name meanwhile has the field name it,
		 *	or holds the lock and is waited for. Where the lock cannot be had the file stays
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	void
		 */
		private static function _letGo( array &$appData, string $type, string $filename ): void {

			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false )
				return;

			try {
				unset( $appData['./nino/elements/cache'] );

				if( self::removable( $appData, $type, $filename ) === true )
					\Nino\Images::delete( $appData, $filename );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	Undo the file of an upload whose write of the element failed or was vetoed: put the old bytes back where the
		 *	name is the old one, delete the new file where it is a name of its own. Under the lock of the type file and
		 *	only while the file holds what this request wrote - another writer's picture under the same name stays
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$filename			The file this request wrote
		 *	@param		mixed			$oldFilename	What the field held when this request looked
		 *	@param		string|false	$oldBytes		The bytes of that file then
		 *	@param		string		$ours					The sha256 of the bytes this request wrote
		 *	@param		int|false	$inode				The inode of the file this request wrote
		 *
		 *	@return 	void
		 */
		private static function _undoUpload( array &$appData, string $type, string $filename, mixed $oldFilename, string|false $oldBytes, string $ours, int|false $inode ): void {

			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false )
				return;

			try {
				unset( $appData['./nino/elements/cache'] );

				// The bytes and the inode both: the same picture that another writer uploaded under the same name has the same bytes
				// and an inode of its own, and is that writer's file
				if( self::_fileInode( $appData, $filename ) !== $inode || hash( 'sha256', self::_fileBytes( $appData, $filename ) ) !== $ours )
					return;

				if( $filename === $oldFilename && is_string( $oldBytes ) === true )
					\Nino\Images::restore( $appData, $filename, $oldBytes );
				elseif( $filename === $oldFilename || self::removable( $appData, $type, $filename ) === true )
					\Nino\Images::delete( $appData, $filename );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	The stamp of one picture: '' for a field that holds none, else a hash of the name and the bytes of the
		 *	file. The name alone would not do - a picture is stored under a name that depends on the field, the
		 *	language and the format, so one uploaded over another has the same name
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		mixed			$filename			What the field holds
		 *
		 *	@return 	string
		 */
		private static function _imageStamp( array &$appData, mixed $filename ): string {

			if( is_string( $filename ) === false || $filename === '' )
				return '';

			return hash( 'sha256', $filename. "\0". ( \Nino\Images::read( $appData, $filename ) ?: '' ) );
		}

		/**
		 *	Answer an image action that found the picture of a field other than the one its stamp was taken of:
		 *	409, with the stamp of what the field holds as 'stored', the form's next stamp. The code stands here
		 *	in the call, as every code of the panel does
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$key					The image field
		 *	@param		string		$stored				The stamp of what the field holds
		 *
		 *	@return 	void
		 */
		private static function _imageChanged( array &$request, string $key, string $stored ): void {

			\Nino\Http::fail( $request, 409, 'changed since it was read: '. $key, 'elements_image_changed', [ $key ], $key );

			$request['/nino/http/response']['body']['fields'] = [ [ 'field' => $key, 'error' => 'changed since it was read', 'code' => 'elements_image_changed' ] ];
			$request['/nino/http/response']['body']['stored'] = [ $key => $stored ];
		}

		/**
		 *	Every storage bucket that holds this element, verbatim - \Nino\Elements::rawBuckets()
		 *
		 *	@param		array 		$typeData			The type file's content
		 *	@param		string		$uri					Element uri within the type
		 *
		 *	@return 	array										[ bucket => stored entry ]
		 */
		public static function rawBuckets( array $typeData, string $uri ): array {
			return \Nino\Elements::rawBuckets( $typeData, $uri );
		}

		/**
		 *	Upload, process and store a new image for one "image"-typed model
		 *	field of an already-saved element. Committed immediately (not tied
		 *	to the form's Save button, unlike every other field). Stored
		 *	at a deterministic path (elements/<type>/<uri>, disambiguated with
		 *	the key/locale only where a real collision is possible), so a
		 *	replace overwrites in place - the rare leftover (the output format
		 *	itself changed, eg. jpeg -> png) is cleaned up once the new file is
		 *	safely written and the element record actually updated. The answer
		 *	says how large the picture is as it is shown and whether that is
		 *	smaller than the field's target size, which crop mode scales up and
		 *	a field that fits does not.
		 *
		 *	A request may carry 'stamp', the one elements/get answered for the field. It is compared under the lock
		 *	of the type file, before any file is written, with the stamp of what the field holds then: another
		 *	one is 409 elements_image_changed, with the stamp of what the field holds as 'stored', and the field and
		 *	its file stay as they are. A request that carries one is answered with the 'stamp' of the new picture
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiUploadImage( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );

			if( self::_refusedTarget( $appData, $request, $type, $uri, $locale ) === true )
				return;

			if( self::_refusedStamp( $request, $data ) === true )
				return;

			$model = self::typeData( $appData, $type )['model'] ?? [];
			if( ( $model[$key]['type'] ?? '' ) !== 'image' ) {
				\Nino\Http::fail( $request, 400, 'not an image field', 'elements_image_field', [ $key ], $key );
				return;
			}

			// An upload is this field's value being changed, only over a
			// different route than apiSave() - the same permission decides it
			if( self::mayUpdate( $appData, $type, $key ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed to change the field(s) '. $key, 'elements_fields_not_allowed', [ $key ], $key );
				return;
			}

			$elementUri = '/'. $type. '/'. $uri;
			$isLocaleField = ( $model[$key]['locale'] ?? false ) === true;

			if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
				\Nino\Http::fail( $request, 404, 'element not found - save it once before uploading an image', 'elements_unknown' );
				return;
			}

			$failure = \Nino\Admin\Admin::uploadError( $_FILES['file'] ?? null );
			if( $failure !== null ) {
				\Nino\Http::fail( $request, $failure['status'], $failure['error'], $failure['code'], $failure['params'] );
				return;
			}

			$bytes = file_get_contents( $_FILES['file']['tmp_name'] );
			if( $bytes === false ) {
				\Nino\Http::fail( $request, 500, 'could not read upload', 'upload_server' );
				return;
			}

			$rejection = \Nino\Images::reject( $bytes );
			if( $rejection !== null ) {
				\Nino\Http::fail( $request, 400, 'the image was refused: '. $rejection['code'], $rejection['code'], $rejection['params'] );
				return;
			}

			// The lock of the type file is taken before the picture is written and held to the end of the write of
			// the element: the file of a picture has a deterministic name, so a process that uploads the same one
			// while this one has not locked yet would have its bytes overwritten on the disk and be told nothing.
			// Measured: a process that held the lock saw the bytes of the file change under it. The look at the
			// element the stamp is compared with is taken from the file as locked, not from the cache of the request
			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false ) {
				\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			try {
				self::_uploadLocked( $appData, $request, $data, $bytes, $type, $uri, $locale, $key, $model );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}
		}

		/**
		 *	The part of the image upload that runs under the lock of the type file: the stamp is compared, the
		 *	picture is written and the element is updated (see apiUploadImage())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The payload
		 *	@param		string		$bytes				The uploaded file, which the kernel accepts as an image
		 *	@param		string		$type					Element type
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$locale				Locale of the request
		 *	@param		string		$key					The image field
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	void
		 */
		private static function _uploadLocked( array &$appData, array &$request, array $data, string $bytes, string $type, string $uri, string $locale, string $key, array $model ): void {

			$elementUri 		= '/'. $type. '/'. $uri;
			$isLocaleField	= ( $model[$key]['locale'] ?? false ) === true;

			// What this request read of the element before the lock is not what the file holds when the lock is taken
			unset( $appData['./nino/elements/cache'] );

			// The value to overwrite, per the field's own scope (matches how
			// \Nino\Elements::_writeElementData() itself routes a save for this key)
			$oldElement 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
			$oldFilename 	= is_array( $oldElement ) ? ( $oldElement[$key] ?? null ) : null;

			if( is_string( $data['stamp'] ?? null ) === true ) {

				$held = self::_imageStamp( $appData, $oldFilename );

				if( hash_equals( $held, $data['stamp'] ) === false ) {
					self::_imageChanged( $request, $key, $held );
					return;
				}
			}

			$oldBytes 		= is_string( $oldFilename ) && $oldFilename !== '' ? \Nino\Images::read( $appData, $oldFilename ) : false;

			$width 		= (int) ( $model[$key]['width'] ?? 0 );
			$height 	= (int) ( $model[$key]['height'] ?? 0 );

			// Deterministic path - re-uploading the same slot overwrites in place,
			// so there's nothing to clean up beyond the case where the name itself
			// changes: the type's width or height for this field changed, or the
			// format did (webp switched on or off, or with webp off a png with
			// alpha replacing a jpeg) - handled below via the old/new filename diff.
			// Only disambiguated with "-key"/"-locale" where a collision is actually
			// possible (more than one image field on this type, or a per-locale one),
			// so the common case is exactly "elements/<type>/<uri>.<W>x<H>.<ext>"
			$imageFieldCount = 0;
			foreach( $model as $modelField )
				if( ( $modelField['type'] ?? '' ) === 'image' )
					$imageFieldCount++;

			$basePath = 'elements/'. $type. '/'. $uri;
			if( $imageFieldCount > 1 )
				$basePath .= '-'. $key;
			if( $isLocaleField === true )
				$basePath .= '-'. $locale;

			// A field that fits sets the whole picture into its box, a field that
			// does not cuts the picture to it
			$fit			= ( $model[$key]['fit'] ?? false ) === true;
			$filename = $fit === true
				? \Nino\Images::fit( $appData, $bytes, $width, $height, $basePath )
				: \Nino\Images::process( $appData, $bytes, $width, $height, $basePath );

			// The bytes are an image the kernel accepts, so this is gd or a
			// render callback giving up on one - or the file not being written,
			// which process() does not tell apart
			if( $filename === false ) {
				\Nino\Http::fail( $request, 400, 'the image could not be processed', 'image_unreadable' );
				return;
			}

			// What this request wrote, taken while the lock is held: the stamp the answer carries is the one of this
			// picture, never of what another writer puts under the same name once the lock is let go
			$written	= self::_fileBytes( $appData, $filename );
			$ours			= hash( 'sha256', $written );
			// Both are the mark of this write: a write is a temporary file renamed over the target, so every write has an inode of
			// its own, and the bytes alone are no mark - a second writer that uploads the same picture under the same name writes
			// the same bytes
			$inode		= self::_fileInode( $appData, $filename );

			$result = \Nino\Elements::updateElement( $appData, $elementUri, [ $key => $filename ], $locale );

			if( is_array( $result ) === false ) {
				// process() writes deterministic paths. A same-format replacement
				// therefore already overwrote the old file before the metadata update
				// above could be vetoed; restore that snapshot instead of deleting the
				// filename the element record still references - under the lock, and
				// only while the file still holds what this request wrote
				self::_undoUpload( $appData, $type, $filename, $oldFilename, $oldBytes, $ours, $inode );
				if( self::_refused( $appData, $request, $model ) === false )
					\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			// The write let go of the lock: the old file is deleted under it, where nobody names it any more. A writer
			// that uploaded the old name meanwhile has the field name it, or holds the lock and is waited for
			if( is_string( $oldFilename ) === true && $oldFilename !== '' && $oldFilename !== $filename )
				self::_letGo( $appData, $type, $oldFilename );

			$body = [ 'filename' => $filename, 'url' => \Nino\Images::getUrl( $appData, $filename ) ];

			// The stamp of the new picture is the next one of a form that sent one
			if( array_key_exists( 'stamp', $data ) === true )
				$body['stamp'] = hash( 'sha256', $filename. "\0". $written );

			$shown = \Nino\Images::size( $bytes );
			if( $shown !== false ) {
				$body['source']				= [ 'width' => $shown['width'], 'height' => $shown['height'] ];
				// Only a crop is scaled up; a fit keeps the size a small picture has
				$body['belowTarget']	= $fit === false && ( $shown['width'] < $width || $shown['height'] < $height );
			}

			\Nino\Http::ok( $request, $body );
		}

		/**
		 *	Take the image out of one "image"-typed field of a saved element,
		 *	committed immediately like the upload: the field is written empty,
		 *	and only then is the file deleted - and only if it is one this
		 *	element's own upload wrote (exactly the name apiUploadImage()
		 *	builds for this field and language) and no other image field or
		 *	language of the element still names it. Answering [ 'filename' => null ] for a field
		 *	that holds none makes the call safe to repeat. A request may carry a 'stamp' as the upload does: a
		 *	field that holds another picture than the one it was taken of is 409 elements_image_changed and
		 *	keeps it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiRemoveImage( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$key 			= \Nino\Admin\Admin::postString( $data, 'key' );

			if( self::_refusedTarget( $appData, $request, $type, $uri, $locale ) === true )
				return;

			if( self::_refusedStamp( $request, $data ) === true )
				return;

			$model = self::typeData( $appData, $type )['model'] ?? [];
			if( ( $model[$key]['type'] ?? '' ) !== 'image' ) {
				\Nino\Http::fail( $request, 400, 'not an image field', 'elements_image_field', [ $key ], $key );
				return;
			}

			if( self::mayUpdate( $appData, $type, $key ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed to change the field(s) '. $key, 'elements_fields_not_allowed', [ $key ], $key );
				return;
			}

			$elementUri 	= '/'. $type. '/'. $uri;
			$isLocaleField = ( $model[$key]['locale'] ?? false ) === true;

			if( \Nino\Elements::getElement( $appData, $elementUri, '*' ) === false ) {
				\Nino\Http::fail( $request, 404, 'element not found', 'elements_unknown' );
				return;
			}

			// The name is read from the file as the lock of the type file finds it: what this request read of the
			// element before is not what another request has uploaded or removed since. The lock is held to the
			// end of the write of the element
			if( \Nino\Filesystem::lockFile( $appData, '/elements/'. $type. '.php' ) === false ) {
				\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			try {

				unset( $appData['./nino/elements/cache'] );

				$element 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
				$old 			= is_array( $element ) ? ( $element[$key] ?? null ) : null;

				// A field that holds no picture has nothing to lose, whatever the stamp says
				if( is_string( $old ) === false || $old === '' ) {
					\Nino\Http::ok( $request, [ 'filename' => null ] );
					return;
				}

				if( is_string( $data['stamp'] ?? null ) === true ) {

					$held = self::_imageStamp( $appData, $old );

					if( hash_equals( $held, $data['stamp'] ) === false ) {
						self::_imageChanged( $request, $key, $held );
						return;
					}
				}

				if( is_array( \Nino\Elements::updateElement( $appData, $elementUri, [ $key => '' ], $locale ) ) === false ) {
					if( self::_refused( $appData, $request, $model ) === false )
						\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
					return;
				}
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/elements/'. $type. '.php' );
			}

			// The exact name apiUploadImage() writes, "-key" and "-locale" only
			// where it adds them: elements/<type>/<uri>[-<key>][-<locale>].<w>x<h>.<ext>,
			// or .fit<w>x<h>.<ext> for a picture set into its box - a picture
			// cut to the box, under a field that has no 'fit' or lost it, is as much its own
			$imageFieldCount = 0;
			foreach( $model as $modelField )
				if( ( $modelField['type'] ?? '' ) === 'image' )
					$imageFieldCount++;

			$basePath = 'elements/'. $type. '/'. $uri;
			if( $imageFieldCount > 1 )
				$basePath .= '-'. $key;
			if( $isLocaleField === true )
				$basePath .= '-'. $locale;

			$owned = preg_match( '#^'. preg_quote( $basePath, '#' ). '\.(?:fit)?\d+x\d+\.[a-z0-9]+$#', $old ) === 1;

			if( $owned === true )
				self::_letGo( $appData, $type, $old );

			\Nino\Http::ok( $request, [ 'filename' => null ] );
		}

		/**
		 *	Whether this account may add an element of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type (eg. "services")
		 *
		 *	@return 	bool
		 */
		public static function mayInsert( array &$appData, string $type ): bool {
			return \Nino\Elements::mayInsert( $appData, $type );
		}

		/**
		 *	Whether this account may change one field of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$field				A model field key
		 *
		 *	@return 	bool
		 */
		public static function mayUpdate( array &$appData, string $type, string $field ): bool {
			return \Nino\Elements::mayUpdate( $appData, $type, $field );
		}

		/**
		 *	Whether this account may delete an element of a type - see SCOPE
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *
		 *	@return 	bool
		 */
		public static function mayDelete( array &$appData, string $type ): bool {
			return \Nino\Elements::mayDelete( $appData, $type );
		}

		/**
		 *	The scoped permissions this panel knows, as the tree the roles
		 *	form picks from (see \Nino\Modules\Users\Admin::scopeOptions()): per
		 *	type - the area - "add", "change" with each of its fields, and
		 *	"delete". An area's own permission is the whole type. A field whose
		 *	name cannot be part of a permission (the model only trims a name,
		 *	so a space or an umlaut gets in) is left out: no check could ever
		 *	match it, and it stays under the type's blanket
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { scope, door, label, areas } ] - see docs/recipes/admin-panel.md
		 */
		public static function scopes( array &$appData ): array {

			$areas = [];

			foreach( self::types( $appData ) as $type ) {

				$typeData = self::typeData( $appData, $type );
				$fields 	= [];

				foreach( array_keys( is_array( $typeData['model'] ?? null ) === true ? $typeData['model'] : [] ) as $field ) {

					$field = (string) $field;

					if( preg_match( '/^[A-Za-z0-9_.-]+$/', $field ) === 1 )
						$fields[] = [ 'id' => $field, 'label' => $field, 'perm' => self::SCOPE. $type. '/update/'. $field ];
				}

				$areas[] = [
					'id' 			=> $type,
					'label' 	=> \Nino\Elements::typeTitle( $appData, $type ),
					'perm' 		=> self::SCOPE. $type. '/*',
					'actions' => [
						[ 'id' => 'insert', 'label' => '/_admin/elements/scope/insert', 'perm' => self::SCOPE. $type. '/insert' ],
						[ 'id' => 'update', 'label' => '/_admin/elements/scope/update', 'perm' => self::SCOPE. $type. '/update/*', 'fields' => $fields ],
						[ 'id' => 'delete', 'label' => '/_admin/elements/scope/delete', 'perm' => self::SCOPE. $type. '/delete' ],
					],
				];
			}

			return [ [ 'scope' => self::SCOPE, 'door' => self::MANAGE_PERM, 'label' => '/_admin/nav/elements', 'areas' => $areas ] ];
		}

		/**
		 *	What this account may do with one type, in the shape the form
		 *	renders itself from: whether it may add and delete elements at
		 *	all, and which fields it may change.
		 *
		 *	Sent with the types themselves (see apiTypes()) so the form can be
		 *	honest before anything is typed - a field nobody may change is
		 *	shown read-only rather than accepting edits the save would refuse.
		 *	The refusal itself stays server-side; this is only what the screen
		 *	needs to draw itself.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *
		 *	@return 	array										[ 'insert', 'delete', 'update' => [ field => bool ] ]
		 */
		public static function rights( array &$appData, string $type ): array {
			return \Nino\Elements::rights( $appData, $type );
		}

		/**
		 *	Insert or update an element
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSave( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data 		= \Nino\Admin\Admin::postData();
			$type 		= \Nino\Admin\Admin::postString( $data, 'type' );
			$uri 			= \Nino\Admin\Admin::postString( $data, 'uri' );
			$locale 	= \Nino\Admin\Admin::postString( $data, 'locale' );
			$isNew 		= ( $data['isNew'] ?? false ) === true;
			$fields 	= is_array( $data['fields'] ?? null ) ? $data['fields'] : [];

			// The values the form was drawn from and the one decision to write over what another window stored:
			// two keys beside 'fields', handed on as they came - the shape is \Nino\Elements::save()'s to judge
			$options = [ 'new' => $isNew ];

			foreach( [ 'was', 'force' ] as $option )
				if( array_key_exists( $option, $data ) === true )
					$options[$option] = $data[$option];

			// Every check, in its order, is \Nino\Elements::save()'s
			$result = \Nino\Elements::save( $appData, $type, $uri, $locale, $fields, $options );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			unset( $result['ok'] );
			\Nino\Http::ok( $request, $result );
		}

		/**
		 *	Refuse an image action whose type, element uri or language is none: the first of the three that fails
		 *	answers, in the order \Nino\Elements::save() checks them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$type					Element type, as the request names it
		 *	@param		string		$uri					Element uri within the type
		 *	@param		string		$locale				Locale of the request
		 *
		 *	@return 	bool										Whether the request was refused and the response is set
		 */
		private static function _refusedTarget( array &$appData, array &$request, string $type, string $uri, string $locale ): bool {

			if( in_array( $type, self::types( $appData ), true ) === false )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_type_unknown' );
			elseif( $uri === '' || str_contains( $uri, '/' ) === true )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_uri_invalid' );
			elseif( \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				\Nino\Http::fail( $request, 400, 'invalid type, uri or locale', 'elements_locale_invalid' );
			else
				return false;

			return true;
		}

		/**
		 *	Refuse an image action whose stamp is no text: the stamp is what elements/get answered for the
		 *	field, and a request without one is written as it is posted
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The payload
		 *
		 *	@return 	bool										Whether the request was refused and the response is set
		 */
		private static function _refusedStamp( array &$request, array $data ): bool {

			if( array_key_exists( 'stamp', $data ) === false || is_string( $data['stamp'] ) === true )
				return false;

			\Nino\Http::fail( $request, 400, 'the option stamp is the text the image was read with', 'elements_stamp_invalid' );

			return true;
		}

		/**
		 *	Answer a write of the panel that a callback vetoed and refused fields
		 *	for (see \Nino\Elements::refuse()), in the one form every write of the
		 *	panel uses: \Nino\Elements::refusal()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$model				The type's model
		 *
		 *	@return 	bool										Whether the write was refused for named reasons and the response is set
		 */
		private static function _refused( array &$appData, array &$request, array $model ): bool {

			$refusal = \Nino\Elements::refusal( $appData, $model );

			if( $refusal === null )
				return false;

			self::_fail( $request, $refusal );

			return true;
		}

		/**
		 *	Answer a refusal of \Nino\Elements (see \Nino\Elements::save()) with its status, its sentence,
		 *	its code, params and field, and the refusals of a callback that name a field of the type
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$refusal			The result of the function
		 *
		 *	@return 	void
		 */
		private static function _fail( array &$request, array $refusal ): void {

			\Nino\Http::fail( $request, $refusal['status'], $refusal['error'], $refusal['code'], $refusal['params'], $refusal['field'] );

			if( $refusal['fields'] !== [] )
				$request['/nino/http/response']['body']['fields'] = $refusal['fields'];

			// What the fields a save found changed hold in the file, or the element a delete found changed: the form's next stamp. Only those refusals have it
			if( isset( $refusal['stored'] ) === true )
				$request['/nino/http/response']['body']['stored'] = $refusal['stored'];
		}

		/**
		 *	Delete an element (all locales). A request may carry 'was', the 'global' and 'locales' that
		 *	elements/get answered: an element that holds other values is 409 elements_delete_changed with the element
		 *	as 'stored' (see \Nino\Elements::remove())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDelete( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$data = \Nino\Admin\Admin::postData();
			$type = \Nino\Admin\Admin::postString( $data, 'type' );
			$uri	= \Nino\Admin\Admin::postString( $data, 'uri' );

			// What the form was opened with, handed on as it came: the shape is \Nino\Elements::remove()'s to judge
			$options = array_key_exists( 'was', $data ) === true ? [ 'was' => $data['was'] ] : [];

			// Every check, in its order, is \Nino\Elements::remove()'s
			$result = \Nino\Elements::remove( $appData, $type, $uri, $options );

			if( $result['ok'] === false ) {
				self::_fail( $request, $result );
				return;
			}

			\Nino\Http::ok( $request );
		}

		/**
		 *	Every uploaded image filename currently stored on an element, in every
		 *	language - \Nino\Elements::imageFilenames()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type
		 *	@param		string		$elementUri		Full element uri (eg. "/portfolio/item1")
		 *
		 *	@return 	array										Distinct, non-empty filenames
		 */
		public static function imageFilenames( array &$appData, string $type, string $elementUri ): array {
			return \Nino\Elements::imageFilenames( $appData, $type, $elementUri );
		}

		/**
		 *	Whether a file below /images may be deleted for an element of a type -
		 *	\Nino\Elements::removable(). The image upload and the removal of an image ask it too
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Element type (eg. "services")
		 *	@param		string		$filename			A filename below /images/
		 *
		 *	@return 	bool
		 */
		public static function removable( array &$appData, string $type, string $filename ): bool {
			return \Nino\Elements::removable( $appData, $type, $filename );
		}

		/**
		 *	Return all element type uris (bare names, eg. "services") found on disk
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										List of type names
		 */
		public static function types( array &$appData ): array {
			return \Nino\Elements::types( $appData );
		}

		/**
		 *	Read a type's data
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$type					Type name (eg. "services")
		 *
		 *	@return 	array										Type data ('key' => [ 'type', 'locale', ... ])
		 */
		public static function typeData( array &$appData, string $type ): array {
			return \Nino\Elements::typeData( $appData, $type );
		}

		/**
		 *	The model field keys a table cell can show: everything except an
		 *	image (a file), an array (a structure) and a rich-text string (its
		 *	value is markup, and a cell renders text).
		 *
		 *	The one place the rule lives: apiList() answers these keys as its
		 *	columns, and the panel draws exactly those (see assets/admin.js's
		 *	_renderList()).
		 *
		 *	@param		array 		$model				Type model definition
		 *
		 *	@return 	array										Field keys, in model order
		 */
		public static function displayableColumns( array $model ): array {

			$keys = [];

			foreach( $model as $key => $field ) {

				$type = (string) ( $field['type'] ?? '' );

				if( in_array( $type, [ 'image', 'array' ], true ) === true )
					continue;

				if( $type === 'string' && ( $field['html'] ?? false ) === true )
					continue;

				$keys[] = (string) $key;
			}

			return $keys;
		}

		/**
		 *	Pick a human readable label for an element (for the list view):
		 *	its 'title' field, or its own uri.
		 *
		 *	Deliberately only 'title'. Guessing - 'label'/'name', then the
		 *	first string field in model order - meant the list showed whichever
		 *	field happened to come first, so two types with the same content
		 *	labelled their rows differently and reordering a model silently
		 *	relabelled every row in it. A uri is not as pretty, but it is the
		 *	thing the row actually is.
		 *
		 *	@param		array 		$element			Resolved element data
		 *	@param		string		$uri					Element uri, used when there is no title
		 *
		 *	@return 	string									Label
		 */
		private static function label( array $element, string $uri ): string {

			if( isset( $element['title'] ) === true && is_scalar( $element['title'] ) === true && (string) $element['title'] !== '' )
				return (string) $element['title'];

			return '/'. $uri;
		}
	}
}
