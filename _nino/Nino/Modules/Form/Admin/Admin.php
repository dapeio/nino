<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Nino\Modules\Form\Admin		The /_admin panel of the Form module - see docs/development.md, "Panels of the Workbench"
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino\Modules\Form {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Modules						Optional modules
	 *	Submissions				Read-only view of the submissions every form leaves -
	 *												\Nino\Form records them and \Nino\Form::entries() reads
	 *												them back, so this panel and the endpoint never disagree
	 *												about what is on disk or where. Project-root /data,
	 *												plain array files - not a workbench concern, see
	 *												\Nino\Form's own docblock.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string VIEW_PERM = '/_admin/submissions/view';

		// The id the last delete of this request found nothing to remove for. The shell asks log() after the action with the
		// payload alone, and a line says who deleted a submission: the one who deleted nothing, because a colleague was first, wrote none
		private static ?string $_gone = null;

		public static function actions(): array {
			return [
				'submissions/list' 		=> [ self::class, 'apiList' ],
				'submissions/delete'	=> [ self::class, 'apiDelete' ],
			];
		}

		public static function nav(): array {
			return [ 'submissions', '/_admin/nav/submissions', 60, 'content' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'form', 'search', 'export', 'delete' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-form-icon lucide-form"><path d="M4 14h6"/><path d="M4 2h10"/><rect x="4" y="18" width="16" height="4" rx="1"/><rect x="4" y="6" width="16" height="4" rx="1"/></svg>';
		}

		public static function perm(): string {
			return self::VIEW_PERM;
		}

		public static function assets(): array {
			return [ \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ) ];
		}

		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		// What the activity log writes for this panel's one destructive
		// action - the id alone, since the entry it named is gone by the time
		// anyone reads the line
		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'submissions/delete'	=> self::_wasGone( \Nino\Admin\Admin::postString( $data, 'id' ) ) === true ? '' : 'Delete submission '. \Nino\Admin\Admin::postString( $data, 'id' ),
				default								=> '',
			};
		}

		public static function summary( array &$appData ): array {
			return [ 'value' => self::count( $appData ), 'label' => '/_admin/dashboard/label/submissions' ];
		}

		/**
		 *	The tile this panel offers the Dashboard, 'submissions:latest', as the callback of
		 *	\Nino\Modules\Dashboard\Admin::TILES answers it (the Dashboard asks this method itself, see its KERNEL). Its right
		 *	is VIEW_PERM, the right of the list: the panel has one right and no scope of a form
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$handed				The declarations so far
		 *
		 *	@return 	array										$handed and 'submissions:latest' => { label, perm, kind, options, data }
		 */
		public static function dashboardTiles( array &$appData, array $handed ): array {

			return $handed + [ 'submissions:latest' => [
				'label'		=> '/_admin/dashboard/label/submissions',
				'perm'		=> self::VIEW_PERM,
				'kind'		=> 'todo',
				'options'	=> [ 'names' => [ 'label' => '/_admin/dashboard/option/names', 'kind' => 'bool', 'default' => true ] ],
				'data'		=> static fn( array &$appData, array $options ): array => self::_latest( $appData, ( $options['names'] ?? true ) === true ),
			] ];
		}

		/**
		 *	The data of the tile: how many submissions came in since the login before this one - none where there is no such
		 *	login (the account's first, or a session that holds none: no count then, not "all") - and the newest ones, each as
		 *	the panel's table shows it: the sender, a snippet of the text, the moment and the link to the submission. With
		 *	$names false the tile has no row at all and no field of a submission is read: the count asks the date alone
		 *
		 *	Nothing a person wrote goes anywhere but the answer: no line of the log is written for reading it, and nothing is kept
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$names				Whether the rows are answered
		 *
		 *	@return 	array										count, rows, more
		 */
		private static function _latest( array &$appData, bool $names ): array {

			$entries	= \Nino\Form::entries( $appData );
			$previous	= \Nino\Runtime::getSessionValue( $appData, './nino/auth/previous' );
			$tile			= [ 'rows' => [], 'more' => [ 'label' => '/_admin/dashboard/label/all', 'address' => \Nino\AdminAddress::of( 'submissions' ) ] ];

			// The date is the site's local time as record() wrote it, the login a unix time: strtotime() reads it in the time zone the site runs in
			if( is_int( $previous ) === true && $previous > 0 )
				$tile['count'] = count( array_filter( $entries, static fn( array $entry ): bool => ( strtotime( (string) ( $entry['date'] ?? '' ) ) ?: 0 ) > $previous ) );

			if( $names === false )
				return $tile;

			$fields = [];

			foreach( \Nino\Form::forms( $appData ) as $form )
				$fields[$form['key']] = $form['fields'];

			foreach( array_reverse( array_slice( $entries, -\Nino\Modules\Dashboard\Admin::ROWS ) ) as $entry ) {

				[ $sender, $mail, $text ] = self::_who( $entry, $fields[$entry['form'] ?? ''] ?? [] );

				$date		= (string) ( $entry['date'] ?? '' );
				$id			= is_string( $entry['id'] ?? null ) === true ? $entry['id'] : '';
				$moment	= \Nino\Format::datetime( $appData, $date ) ?? $date;

				$tile['rows'][] = [
					'label'		=> $sender !== '' ? $sender : ( $mail !== '' ? $mail : $moment ),
					'hint'		=> $text,
					'tail'		=> $moment,
					'address'	=> $id === '' ? '' : \Nino\AdminAddress::of( 'submissions', [ $id ] ),
				];
			}

			return $tile;
		}

		/**
		 *	Who wrote a submission and what, as the panel's table works it out in the browser (assets/admin.js, _row()): the
		 *	first field of type email that holds a value is the mail, the first textarea with one the text, and the sender is
		 *	the first other field with one - the fields in the order the form declares them, then those it does not declare. The
		 *	values are stored escaped (see \Nino\Form::record()): they are decoded once and kept as the visitor typed them - a text
		 *	that spells <b> or a lone < stays that text, the block draws it as text - then freed of line breaks and runs of
		 *	white space and cut at a character to what a row of the tile holds. The slice of text that is read is cut before it is decoded, so a long message
		 *	costs no more than a short one
		 *
		 *	@param		array 		$entry				One submission as \Nino\Form::entries() has it
		 *	@param		array 		$fields				The fields of its form, [ { name, label, type } ]
		 *
		 *	@return 	array											[ sender, mail, text ], each plain text, '' for none
		 */
		private static function _who( array $entry, array $fields ): array {

			$values	= [];
			$seen		= [];

			foreach( $fields as $field )
				if( array_key_exists( $field['name'], $entry ) === true ) {
					$seen[]		= $field['name'];
					$values[]	= [ $field['type'], self::_decoded( $entry[$field['name']] ) ];
				}

			foreach( $entry as $name => $value )
				if( in_array( $name, [ 'id', 'date', 'ip', 'form' ], true ) === false && in_array( $name, $seen, true ) === false )
					$values[] = [ 'text', self::_decoded( $value ) ];

			$mail = $text = $sender = null;

			foreach( $values as $at => [ $type, $value ] )
				if( $value !== '' && $type === 'email' && $mail === null )
					$mail = $at;
				elseif( $value !== '' && $type === 'textarea' && $text === null )
					$text = $at;

			foreach( $values as $at => [ $type, $value ] )
				if( $value !== '' && $type !== 'textarea' && $at !== $mail && $sender === null )
					$sender = $at;

			$plain = static fn( ?int $at, int $length ): string => self::_plain( $at === null ? null : $values[$at][1], $length );

			return [ $plain( $sender, \Nino\Modules\Dashboard\Admin::ROW_LABEL ), $plain( $mail, \Nino\Modules\Dashboard\Admin::ROW_LABEL ), $plain( $text, \Nino\Modules\Dashboard\Admin::HINT ) ];
		}

		/** What a stored value says: the text it was escaped from, as a person typed it; a value that is no text is none */
		private static function _decoded( mixed $value ): string {
			return is_scalar( $value ) === true ? html_entity_decode( mb_substr( (string) $value, 0, 4000, 'UTF-8' ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' ) : '';
		}

		/** Text a row of the tile can say: no break or run of white space, at most $length characters; markup is no concern, the block sets it as text */
		private static function _plain( ?string $value, int $length ): string {
			return rtrim( mb_substr( trim( preg_replace( '/[\p{Z}\p{Cc}]+/u', ' ', ( $value ?? '' ) ) ?? '' ), 0, $length, 'UTF-8' ) );
		}

		/**
		 *	List every recorded submission within the retention window
		 *	(see \Nino\Form::retention()), most recent first, the forms
		 *	they belong to, and which cap is reached, if one is - 'month',
		 *	'hour' or '' (see \Nino\Form::capped()): the submissions a full
		 *	cap refuses leave no trace, so this is where the owner learns of it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::VIEW_PERM ) === false )
				return;

			\Nino\Http::ok( $request, [
				'entries'	=> array_reverse( \Nino\Form::entries( $appData ) ),
				'forms'		=> self::_forms( $appData ),
				'capped'	=> \Nino\Form::capped( $appData ),
			] );
		}

		/**
		 *	Delete one recorded submission - or none, where nothing carries the id: gone is gone, and the answer is
		 *	{ deleted: false } then. What is no text at all is no id and is refused
		 *
		 *	Guarded by the panel's own permission rather than a second one:
		 *	whoever may read these inquiries is whoever answers them, and a
		 *	person asking for theirs to be removed asks the same someone. A
		 *	permission of its own would have to be granted to the Editor role
		 *	by hand on every project that already exists, which is a fair
		 *	price for a destructive action - but not for one that removes a
		 *	single row a reader could copy out beforehand
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDelete( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::VIEW_PERM ) === false )
				return;

			$id = \Nino\Admin\Admin::postData()['id'] ?? null;

			if( is_string( $id ) === false ) {
				\Nino\Http::fail( $request, 404, 'no such submission' );
				return;
			}

			// An id that nothing carries is gone, which is what was asked for: a colleague who deleted it first (or the same
			// run of several, asked twice) is no failure. The answer says whether this call removed it, and the log says so
			// by writing no line (see log())
			$removed = \Nino\Form::remove( $appData, $id );

			self::$_gone = $removed === true ? null : $id;

			\Nino\Http::ok( $request, [ 'deleted' => $removed ] );
		}

		/** Whether the delete just made found nothing to remove for $id; read once */
		private static function _wasGone( string $id ): bool {

			$gone				= self::$_gone === $id;
			self::$_gone = null;

			return $gone;
		}

		/**
		 *	The forms a project defines, as the panel needs them: the name a
		 *	person reads, and every field with the label it was rendered
		 *	under. A submission carries names, not labels - it is the form
		 *	definition that turns 'cat' back into "Subject", and the fills in
		 *	a label are resolved here, where the interface language is known
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										key => { name, fields: [ { name, label, type } ] }
		 */
		private static function _forms( array &$appData ): array {

			$forms = [];

			foreach( \Nino\Form::forms( $appData ) as $form ) {

				$fields = [];

				foreach( $form['fields'] as $field )
					$fields[] = [
						'name'	=> $field['name'],
						'label'	=> \Nino\Html::putFills( $appData, $field['label'], [] ),
						'type'	=> $field['type'],
					];

				$forms[ $form['key'] ] = [ 'name' => $form['name'], 'fields' => $fields ];
			}

			return $forms;
		}

		/**
		 *	How many submissions are currently on file (retention window) -
		 *	the Dashboard tile, see summary()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	int
		 */
		public static function count( array &$appData ): int {
			return count( \Nino\Form::entries( $appData ) );
		}

	}

}
