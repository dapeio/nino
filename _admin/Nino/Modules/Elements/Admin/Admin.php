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

		// Drill-down: types -> element list -> edit form, each level hiding
		// its parent (see assets/admin.js)
		public static function panes(): array {
			return [ 'elements-types', 'elements-list', 'elements-form' ];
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
					'title' 				=> $typeData['title'] ?? $type,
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
				$typeData = self::typeData( $appData, $type );
				$counts[] = [
					'type' 	=> $type,
					'title' => $typeData['title'] ?? $type,
					'count' => count( \Nino\Elements::queryElements( $appData, '/'. $type, [], '*', [] ) ),
				];
			}

			return $counts;
		}

		/**
		 *	List all elements of a type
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

				$elements[] = [
					'uri' 		=> $uri,
					'label' 	=> self::label( $element, $uri ),
					'values' 	=> $values,
					'from' 		=> (object) $from,
				];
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
		 *	Get one element's global fields + per-locale field values, for editing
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
			\Nino\Http::ok( $request, $result );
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
		 *	a field that fits does not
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

			// The value to overwrite, per the field's own scope (matches how
			// \Nino\Elements::_writeElementData() itself routes a save for this key)
			$oldElement 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
			$oldFilename 	= is_array( $oldElement ) ? ( $oldElement[$key] ?? null ) : null;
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

			$result = \Nino\Elements::updateElement( $appData, $elementUri, [ $key => $filename ], $locale );

			if( is_array( $result ) === false ) {
				// process() writes deterministic paths. A same-format replacement
				// therefore already overwrote the old file before the metadata update
				// above could be vetoed; restore that snapshot instead of deleting the
				// filename the unchanged element record still references.
				if( $filename === $oldFilename && is_string( $oldBytes ) === true )
					\Nino\Images::restore( $appData, $filename, $oldBytes );
				else
					\Nino\Images::delete( $appData, $filename );
				if( self::_refused( $appData, $request, $model ) === false )
					\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
			}

			if( is_string( $oldFilename ) === true && $oldFilename !== '' && $oldFilename !== $filename && self::removable( $appData, $type, $oldFilename ) === true )
				\Nino\Images::delete( $appData, $oldFilename );

			$body = [ 'filename' => $filename, 'url' => \Nino\Images::getUrl( $appData, $filename ) ];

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
		 *	that holds none makes the call safe to repeat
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

			$element 	= \Nino\Elements::getElement( $appData, $elementUri, $isLocaleField ? $locale : '*' );
			$old 			= is_array( $element ) ? ( $element[$key] ?? null ) : null;

			if( is_string( $old ) === false || $old === '' ) {
				\Nino\Http::ok( $request, [ 'filename' => null ] );
				return;
			}

			if( is_array( \Nino\Elements::updateElement( $appData, $elementUri, [ $key => '' ], $locale ) ) === false ) {
				if( self::_refused( $appData, $request, $model ) === false )
					\Nino\Http::fail( $request, 400, 'save failed', 'elements_save_failed' );
				return;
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

			if( $owned === true && self::removable( $appData, $type, $old ) === true )
				\Nino\Images::delete( $appData, $old );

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
					'label' 	=> (string) ( $typeData['title'] ?? $type ),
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

			// What the fields a save found changed hold in the file: the form's next stamp. Only that refusal has it
			if( isset( $refusal['stored'] ) === true )
				$request['/nino/http/response']['body']['stored'] = $refusal['stored'];
		}

		/**
		 *	Delete an element (all locales)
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

			// Every check, in its order, is \Nino\Elements::remove()'s
			$result = \Nino\Elements::remove( $appData, $type, $uri );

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
